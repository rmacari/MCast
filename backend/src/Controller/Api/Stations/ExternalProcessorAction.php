<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\SettingsRepository;
use App\Entity\Station;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\Adapters;
use App\Radio\Configuration;
use App\Radio\Backend\Liquidsoap;
use App\Radio\Enums\AudioProcessingMethods;
use App\Radio\StereoTool;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * MCast: Zero-downtime External Audio Processor control endpoint.
 */
final class ExternalProcessorAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly Adapters $adapters,
        private readonly SettingsRepository $settingsRepo,
        private readonly Configuration $radioConfiguration
    ) {
    }

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $backendConfig = $station->backend_config;

        $vuHb = $request->getQueryParams()['vu_heartbeat'] ?? null;
        if (null !== $vuHb) {
            $clientIp = trim((string)($request->getServerParams()['HTTP_X_FORWARDED_FOR'] ?? $request->getServerParams()['REMOTE_ADDR'] ?? ''));
            if (str_contains($clientIp, ',')) {
                $clientIp = trim(explode(',', $clientIp)[0]);
            }
            $vuFile = $station->getRadioConfigDir() . '/mcast-vu-clients.json';
            $now = time();
            $clients = is_file($vuFile) ? (json_decode((string)@file_get_contents($vuFile), true) ?: []) : [];
            if (!is_array($clients)) {
                $clients = [];
            }
            foreach ($clients as $k => $exp) {
                if ((int)$exp < $now) {
                    unset($clients[$k]);
                }
            }
            if ('' !== $clientIp) {
                if ('1' === (string)$vuHb) {
                    $clients[$clientIp] = $now + 90;
                } else {
                    unset($clients[$clientIp]);
                }
            }
            @file_put_contents($vuFile, json_encode($clients));
            return $response->withJson(['ok' => true])
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate');
        }

        if ('1' === (string)($request->getQueryParams()['vu'] ?? '')) {
            $l = 0.0;
            $r = 0.0;
            $ready = false;
            try {
                $backend = $this->adapters->getBackendAdapter($station);
                if ($backend instanceof Liquidsoap) {
                    $res = $backend->command($station, 'mcast_vu.rms');
                    $line = trim(implode(' ', $res));
                    if (preg_match('/^([0-9.eE+-]+)\s+([0-9.eE+-]+)$/', $line, $m)) {
                        $l = max(0.0, min(1.0, (float)$m[1]));
                        $r = max(0.0, min(1.0, (float)$m[2]));
                        $ready = true;
                    }
                }
            } catch (\Throwable) {
                // ignore when station is restarting or before restart
            }
            return $response->withJson(['l' => $l, 'r' => $r, 'ready' => $ready])
                ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate')
                ->withHeader('Pragma', 'no-cache');
        }
        $method = strtoupper($request->getMethod());

        $liveApplied = false;
        $needsRestart = false;

        if ('PUT' === $method || 'POST' === $method) {
            $body = (array)$request->getParsedBody();

            $wasConfigured = $backendConfig->hasExternalProcessorConfigured();
            $oldUrl = $backendConfig->external_processor_return_url;
            $oldBitrate = $backendConfig->external_processor_bitrate;
            $oldFeedMode = $backendConfig->external_processor_feed_mode;

            if (array_key_exists('enabled', $body)) {
                $backendConfig->external_processor_enabled = (bool)$body['enabled'];
            }
            if (array_key_exists('return_url', $body)) {
                $url = trim((string)($body['return_url'] ?? ''));
                $backendConfig->external_processor_return_url = ('' !== $url) ? $url : null;
            }
            if (array_key_exists('bitrate', $body)) {
                $backendConfig->external_processor_bitrate = (int)$body['bitrate'];
            }
            if (array_key_exists('feed_mode', $body)) {
                $backendConfig->external_processor_feed_mode = (string)$body['feed_mode'];
            }

            $station->backend_config = $backendConfig;
            $this->em->persist($station);
            $this->em->flush();

            $isNowConfigured = $backendConfig->hasExternalProcessorConfigured();

            $urlClearedWhileEnabled = $backendConfig->external_processor_enabled
                && null === $backendConfig->external_processor_return_url;

            // Apply live via Liquidsoap Telnet without dropping listeners if already wired!
            if (
                $wasConfigured
                && $isNowConfigured
                && !$urlClearedWhileEnabled
                && $oldBitrate === $backendConfig->external_processor_bitrate
                && $oldFeedMode === $backendConfig->external_processor_feed_mode
            ) {
                $backend = $this->adapters->getBackendAdapter($station);
                if ($backend instanceof Liquidsoap) {
                    try {
                        if ($oldUrl !== $backendConfig->external_processor_return_url && null !== $backendConfig->external_processor_return_url) {
                            $backend->command($station, 'mcast_ext.set_url ' . $backendConfig->external_processor_return_url);
                        }
                        $cmd = $backendConfig->external_processor_enabled ? 'mcast_ext.enable' : 'mcast_ext.disable';
                        $res = $backend->command($station, $cmd);
                        $joined = implode(' ', $res);
                        if (str_contains($joined, 'OK:')) {
                            $liveApplied = true;

                            // Persist the same state into liquidsoap.liq so a crash/restart
                            // does not silently revert to the old URL/state.
                            try {
                                $this->radioConfiguration->writeConfiguration($station, false, false, false);
                                $station->needs_restart = false;
                                $this->em->persist($station);
                                $this->em->flush();
                            } catch (Throwable) {
                                $needsRestart = true;
                            }
                        } else {
                            $needsRestart = true;
                        }
                    } catch (Throwable) {
                        $needsRestart = true;
                    }
                }
            } elseif (
                $urlClearedWhileEnabled
                || $wasConfigured !== $isNowConfigured
                || $oldBitrate !== $backendConfig->external_processor_bitrate
                || $oldFeedMode !== $backendConfig->external_processor_feed_mode
            ) {
                $station->needs_restart = true;
                $this->em->persist($station);
                $this->em->flush();
                $needsRestart = true;
            }
        }

        [$liveStatus, $statusDetail] = $this->queryLiveStatus($station);
        $rawFeedUrl = $this->buildRawFeedUrl($station, $request);
        $parsedFeed = parse_url($rawFeedUrl);
        $host = (string)($parsedFeed['host'] ?? '');
        $ip = ('' !== $host) ? gethostbyname($host) : '';
        $stationPort = (int)($station->frontend_config->port ?? 8000);
        $processorPort = ($stationPort >= 8500) ? $stationPort : ($stationPort + 500);
        $rawFeedIpUrl = ('' !== $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4))
            ? sprintf('http://%s:%d/_processor_in', $ip, $processorPort)
            : '';

        $inAutoBypass = false;
        $failoverOkCount = 0;
        $failoverOkTarget = 10;
        $statePath = $station->getRadioConfigDir() . '/mcast-ext-failover.json';
        if (is_file($statePath)) {
            $rawState = @file_get_contents($statePath);
            $decodedState = is_string($rawState) ? json_decode($rawState, true) : null;
            if (is_array($decodedState)) {
                $st = is_array($decodedState['state'] ?? null) ? $decodedState['state'] : [];
                $cf = is_array($decodedState['config'] ?? null) ? $decodedState['config'] : [];
                $inAutoBypass = (bool)($st['auto_bypassed'] ?? false);
                $failoverOkCount = (int)($st['consecutive_successes'] ?? 0);
                $failoverOkTarget = max(1, (int)($cf['recovery_threshold'] ?? 10));
            }
        }

        $aiAlert = ['active' => false];
        $aiFile = $station->getRadioConfigDir() . '/mcast-ai-announcers.json';
        if (is_file($aiFile)) {
            $rawAi = @file_get_contents($aiFile);
            $decodedAi = is_string($rawAi) ? json_decode($rawAi, true) : null;
            if (is_array($decodedAi) && !empty($decodedAi['automation']['enabled'])) {
                $hist = is_array($decodedAi['history'] ?? null) ? $decodedAi['history'] : [];
                $errCount = 0;
                $latestErr = null;
                foreach (array_slice($hist, 0, 15) as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $st = (string)($item['status'] ?? '');
                    if ('error' === $st) {
                        $errCount++;
                        if (null === $latestErr) {
                            $latestErr = $item;
                        }
                    } elseif (in_array($st, ['queued', 'played'], true)) {
                        break;
                    }
                }
                if ($errCount >= 2 && is_array($latestErr)) {
                    $aiAlert = [
                        'active' => true,
                        'count' => $errCount,
                        'announcer' => (string)($latestErr['announcer_name'] ?? 'Locutor IA'),
                        'error' => (string)($latestErr['error'] ?? 'Erro no provedor de voz.'),
                        'created_at' => (string)($latestErr['created_at'] ?? ''),
                    ];
                }
            }
        }

        $stInstalled = StereoTool::isInstalled();
        $stStsPath = trim((string)($backendConfig->stereo_tool_configuration_path ?? ''));
        $stPresetApplied = ('' !== $stStsPath)
            && is_file($station->getRadioConfigDir() . '/' . $stStsPath);
        $stEnabled = AudioProcessingMethods::StereoTool === $backendConfig->getAudioProcessingMethodEnum();
        $liqConfigPath = $station->getRadioConfigDir() . '/liquidsoap.liq';
        $stLoadedInLiquidsoap = false;
        if (is_file($liqConfigPath)) {
            $liqContents = (string)@file_get_contents($liqConfigPath);
            $stLoadedInLiquidsoap = str_contains($liqContents, 'stereotool(')
                || str_contains($liqContents, 'stereo_tool --silent');
        }
        $stNeedsRestart = $stEnabled && $stInstalled && $stPresetApplied
            && ($station->needs_restart || !$stLoadedInLiquidsoap);
        $stActive = $stEnabled && $stInstalled && $stPresetApplied
            && $stLoadedInLiquidsoap && !$station->needs_restart;

        return $response->withJson([
            'enabled' => $backendConfig->external_processor_enabled,
            'return_url' => $backendConfig->external_processor_return_url ?? '',
            'bitrate' => $backendConfig->external_processor_bitrate,
            'feed_mode' => $backendConfig->external_processor_feed_mode,
            'raw_feed_url' => $rawFeedUrl,
            'raw_feed_ip_url' => $rawFeedIpUrl,
            'live_status' => $liveStatus,
            'status_detail' => $statusDetail,
            'live_applied' => $liveApplied,
            'needs_restart' => $needsRestart || ('needs_restart' === $liveStatus),
            'in_auto_bypass' => $inAutoBypass,
            'failover_ok_count' => $failoverOkCount,
            'failover_ok_target' => $failoverOkTarget,
            'ai_alert' => $aiAlert,
            'stereo_tool' => [
                'installed' => $stInstalled,
                'preset_applied' => $stPresetApplied,
                'enabled' => $stEnabled,
                'loaded_in_liquidsoap' => $stLoadedInLiquidsoap,
                'needs_restart' => $stNeedsRestart,
                'active' => $stActive,
                'version' => StereoTool::getVersion(),
            ],
        ]);
    }

    /** @return array{0: string, 1: ?string} */
    private function queryLiveStatus(Station $station): array
    {
        if (!$station->backend_config->hasExternalProcessorConfigured()) {
            return ['unconfigured', null];
        }

        $backend = $this->adapters->getBackendAdapter($station);
        if (!$backend instanceof Liquidsoap) {
            return ['unsupported', 'Backend Liquidsoap não está ativo nesta estação.'];
        }

        try {
            $res = $backend->command($station, 'mcast_ext.status');
            $val = trim(implode('', $res));
            if (in_array($val, ['active_processed', 'fallback_direct', 'disabled', 'waiting_return_url'], true)) {
                return [$val, null];
            }
            return ['needs_restart', 'Comando mcast_ext ainda não carregado no Liquidsoap. Clique em Reiniciar Estação Agora.'];
        } catch (Throwable $e) {
            return ['needs_restart', 'Liquidsoap indisponível ou reiniciando: ' . $e->getMessage()];
        }
    }

    private function buildRawFeedUrl(Station $station, ServerRequest $request): string
    {
        $frontend = $this->adapters->getFrontendAdapter($station);
        if (null !== $frontend) {
            $publicUrl = $frontend->getPublicUrl($station);
            $reqScheme = strtolower($request->getHeaderLine('X-Forwarded-Proto') ?: $request->getUri()->getScheme());
            if ('https' === $reqScheme && 'https' !== strtolower($publicUrl->getScheme())) {
                $publicUrl = $publicUrl->withScheme('https');
            }
            return (string)$publicUrl->withPath(
                rtrim($publicUrl->getPath(), '/') . '/_processor_in'
            );
        }

        $baseUrl = $this->settingsRepo->readSettings()->getBaseUrlAsUri();
        $host = $baseUrl?->getHost() ?: 'localhost';
        $port = (int)($station->frontend_config->port ?? 8000);

        return sprintf('http://%s:%d/_processor_in', $host, $port);
    }
}
