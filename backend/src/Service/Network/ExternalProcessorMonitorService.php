<?php

declare(strict_types=1);

namespace App\Service\Network;

use App\Entity\Station;
use Throwable;

/**
 * MCast: Configurable External Processor Auto-Failover & Network Diagnostics Service.
 * Zero hardcoded thresholds — every parameter is configurable per station.
 */
final class ExternalProcessorMonitorService
{
    private const string STATE_FILE = 'mcast-ext-failover.json';
    private const int MAX_EVENTS = 30;

    /**
     * @return array<string, mixed>
     */
    public static function defaultConfig(): array
    {
        return [
            'enabled' => true,
            'check_interval_seconds' => 30,
            'failure_threshold' => 3,
            'recovery_threshold' => 4,
            'probe_timeout_seconds' => 5,
            'min_stream_bytes' => 4096,
            'stereo_tool_backup_enabled' => false,
            'stereo_tool_delay_seconds' => 60,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalizeConfig(array $input): array
    {
        $def = self::defaultConfig();
        return [
            'enabled' => array_key_exists('enabled', $input) ? (bool)$input['enabled'] : (bool)$def['enabled'],
            'check_interval_seconds' => max(15, min(300, (int)($input['check_interval_seconds'] ?? $def['check_interval_seconds']))),
            'failure_threshold' => max(1, min(10, (int)($input['failure_threshold'] ?? $def['failure_threshold']))),
            'recovery_threshold' => max(1, min(15, (int)($input['recovery_threshold'] ?? $def['recovery_threshold']))),
            'probe_timeout_seconds' => max(2, min(15, (int)($input['probe_timeout_seconds'] ?? $def['probe_timeout_seconds']))),
            'min_stream_bytes' => max(512, min(65536, (int)($input['min_stream_bytes'] ?? $def['min_stream_bytes']))),
            'stereo_tool_backup_enabled' => array_key_exists('stereo_tool_backup_enabled', $input)
                ? (bool)$input['stereo_tool_backup_enabled']
                : (bool)$def['stereo_tool_backup_enabled'],
            'stereo_tool_delay_seconds' => max(0, min(600, (int)($input['stereo_tool_delay_seconds'] ?? $def['stereo_tool_delay_seconds']))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function readStore(string $configDir): array
    {
        $path = rtrim($configDir, '/') . '/' . self::STATE_FILE;
        $raw = is_file($path) ? @file_get_contents($path) : false;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            $decoded = [];
        }

        $cfg = self::normalizeConfig(is_array($decoded['config'] ?? null) ? $decoded['config'] : []);
        $state = is_array($decoded['state'] ?? null) ? $decoded['state'] : [];

        return [
            'config' => $cfg,
            'state' => [
                'auto_bypassed' => (bool)($state['auto_bypassed'] ?? false),
                'bypassed_since' => (int)($state['bypassed_since'] ?? 0),
                'cooldown_until' => (int)($state['cooldown_until'] ?? 0),
                'last_recovered_at' => (int)($state['last_recovered_at'] ?? 0),
                'stereo_tool_active' => (bool)($state['stereo_tool_active'] ?? false),
                'consecutive_failures' => max(0, (int)($state['consecutive_failures'] ?? 0)),
                'consecutive_successes' => max(0, (int)($state['consecutive_successes'] ?? 0)),
                'last_check_at' => (int)($state['last_check_at'] ?? 0),
                'last_status' => (string)($state['last_status'] ?? 'idle'),
                'last_probe' => is_array($state['last_probe'] ?? null) ? $state['last_probe'] : null,
                'events' => is_array($state['events'] ?? null) ? array_slice($state['events'], 0, self::MAX_EVENTS) : [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $store
     */
    public function writeStore(string $configDir, array $store): void
    {
        $dir = rtrim($configDir, '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $path = $dir . '/' . self::STATE_FILE;
        $tmp = $path . '.tmp.' . getmypid();
        $json = json_encode($store, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (is_string($json) && false !== @file_put_contents($tmp, $json)) {
            @rename($tmp, $path);
        }
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function withStateLock(string $configDir, callable $fn): mixed
    {
        $dir = rtrim($configDir, '/');
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lockFp = @fopen($dir . '/' . self::STATE_FILE . '.lock', 'c');
        if (is_resource($lockFp)) {
            @flock($lockFp, LOCK_EX);
        }
        try {
            return $fn();
        } finally {
            if (is_resource($lockFp)) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    /**
     * @param array<string, mixed> $configInput
     * @return array<string, mixed>
     */
    public function saveConfig(string $configDir, array $configInput): array
    {
        return $this->withStateLock($configDir, function () use ($configDir, $configInput): array {
            $store = $this->readStore($configDir);
            $store['config'] = self::normalizeConfig(array_merge($store['config'], $configInput));
            $this->writeStore($configDir, $store);
            return $store;
        });
    }

    /**
     * @param callable(string): array<int, string> $sendCommand
     * @param ?callable(string, int, int): array<string, mixed> $probeFn
     * @return array<string, mixed>
     */
    public function tick(
        string $configDir,
        bool $processorEnabled,
        ?string $returnUrl,
        callable $sendCommand,
        ?callable $probeFn = null,
        ?int $now = null,
        bool $force = false,
        ?array $stBackupCtx = null
    ): array {
        return $this->withStateLock($configDir, function () use (
            $configDir,
            $processorEnabled,
            $returnUrl,
            $sendCommand,
            $probeFn,
            $now,
            $force,
            $stBackupCtx
        ): array {
            return $this->tickUnlocked(
                $configDir,
                $processorEnabled,
                $returnUrl,
                $sendCommand,
                $probeFn,
                $now,
                $force,
                $stBackupCtx
            );
        });
    }

    /**
     * @param callable(string): array<int, string> $sendCommand
     * @param ?callable(string, int, int): array<string, mixed> $probeFn
     * @return array<string, mixed>
     */
    private function tickUnlocked(
        string $configDir,
        bool $processorEnabled,
        ?string $returnUrl,
        callable $sendCommand,
        ?callable $probeFn = null,
        ?int $now = null,
        bool $force = false,
        ?array $stBackupCtx = null
    ): array {
        $ts = $now ?? time();
        $store = $this->readStore($configDir);
        $cfg = $store['config'];
        $state = $store['state'];

        $startStBackup = static function () use ($configDir, $stBackupCtx, $sendCommand): bool {
            if (is_array($stBackupCtx) && isset($stBackupCtx['start_fn']) && is_callable($stBackupCtx['start_fn'])) {
                $url = ($stBackupCtx['start_fn'])();
                if (!is_string($url) || '' === $url) {
                    return false;
                }
                $sendCommand('mcast_ext.set_url ' . $url);
                $res = $sendCommand('mcast_ext.enable');
                return str_contains(implode(' ', $res), 'OK:') || '' === implode(' ', $res);
            }
            $port = (int)($stBackupCtx['icecast_port'] ?? 8500);
            $pw = (string)($stBackupCtx['source_pw'] ?? '');
            if ('' === $pw) {
                return false;
            }
            $started = StereoToolBackupRunner::start(
                $configDir,
                $port,
                $pw,
                $stBackupCtx['sts_path'] ?? null,
                $stBackupCtx['license_key'] ?? null,
                (int)($stBackupCtx['bitrate'] ?? 192)
            );
            if (!$started) {
                return false;
            }
            $sendCommand('mcast_ext.set_url ' . StereoToolBackupRunner::mountUrl($port));
            $res = $sendCommand('mcast_ext.enable');
            return str_contains(implode(' ', $res), 'OK:') || '' === implode(' ', $res);
        };

        $stopStBackup = static function () use ($configDir, $stBackupCtx): void {
            if (is_array($stBackupCtx) && isset($stBackupCtx['stop_fn']) && is_callable($stBackupCtx['stop_fn'])) {
                ($stBackupCtx['stop_fn'])();
                return;
            }
            StereoToolBackupRunner::stop($configDir);
        };

        // If user manually disabled external processor or cleared URL, respect it completely.
        if (!$processorEnabled || null === $returnUrl || '' === trim($returnUrl)) {
            if ($state['stereo_tool_active']) {
                $sendCommand('mcast_ext.disable');
                $stopStBackup();
            }
            if ($state['auto_bypassed'] || $state['stereo_tool_active'] || $state['consecutive_failures'] > 0 || $state['consecutive_successes'] > 0) {
                $state['auto_bypassed'] = false;
                $state['bypassed_since'] = 0;
                $state['stereo_tool_active'] = false;
                $state['consecutive_failures'] = 0;
                $state['consecutive_successes'] = 0;
                $state['last_status'] = 'disabled';
                $store['state'] = $state;
                $this->writeStore($configDir, $store);
            }
            return ['action' => 'noop_disabled', 'store' => $store];
        }

        if (!$cfg['enabled']) {
            return ['action' => 'noop_failover_off', 'store' => $store];
        }

        if (!$force && ($ts - (int)$state['last_check_at']) < (int)$cfg['check_interval_seconds']) {
            return ['action' => 'noop_interval', 'store' => $store];
        }

        // Anti-ping-pong: if Clive is active, check Liquidsoap log for recent Buffer emptied events.
        if (!$state['auto_bypassed'] && $this->hasRecentBufferUnderrun($configDir, $ts, (int)$state['last_recovered_at'])) {
            $res = $sendCommand('mcast_ext.disable');
            $joined = implode(' ', $res);
            if (str_contains($joined, 'OK:') || '' === $joined) {
                $state['auto_bypassed'] = true;
                $state['bypassed_since'] = $ts;
                $state['cooldown_until'] = $ts + 300;
                $state['consecutive_successes'] = 0;
                $state['consecutive_failures'] = (int)$cfg['failure_threshold'];
                $state['last_check_at'] = $ts;
                $state['last_status'] = 'bypassed';
                $state['events'] = self::prependEvent(
                    $state['events'],
                    $ts,
                    'bypassed',
                    'Clive instável (Buffer emptied detectado no Liquidsoap). Auto-Bypass ativado com espera de 5 min.'
                );
                $store['state'] = $state;
                $this->writeStore($configDir, $store);
                return ['action' => 'bypassed_underrun', 'store' => $store];
            }
        }

        // Respect post-instability cooldown before counting recovery successes.
        if ($state['auto_bypassed'] && !$force && (int)$state['cooldown_until'] > $ts) {
            $state['last_check_at'] = $ts;
            $state['last_status'] = 'bypassed';
            $store['state'] = $state;
            $this->writeStore($configDir, $store);
            return ['action' => 'cooldown', 'store' => $store];
        }

        // When recovering from Auto-Bypass, run a 6-second sustained stability probe (no stalls + real throughput).
        $sustainedSeconds = $state['auto_bypassed'] ? 6 : 0;
        $probeTimeout = $sustainedSeconds > 0
            ? max(12, (int)$cfg['probe_timeout_seconds'] + $sustainedSeconds)
            : (int)$cfg['probe_timeout_seconds'];

        $probe = null !== $probeFn
            ? $probeFn($returnUrl, $probeTimeout, (int)$cfg['min_stream_bytes'])
            : $this->probeStream($returnUrl, $probeTimeout, (int)$cfg['min_stream_bytes'], $sustainedSeconds);

        $state['last_check_at'] = $ts;
        $state['last_probe'] = $probe;
        $action = 'checked';

        if (!empty($probe['ok'])) {
            $state['consecutive_failures'] = 0;
            $state['consecutive_successes'] = (int)$state['consecutive_successes'] + 1;

            if ($state['auto_bypassed']) {
                if ($force || $state['consecutive_successes'] >= (int)$cfg['recovery_threshold']) {
                    if ($state['stereo_tool_active']) {
                        $sendCommand('mcast_ext.set_url ' . $returnUrl);
                    }
                    $res = $sendCommand('mcast_ext.enable');
                    $joined = implode(' ', $res);
                    if (str_contains($joined, 'OK:') || '' === $joined) {
                        if ($state['stereo_tool_active']) {
                            $stopStBackup();
                            $state['stereo_tool_active'] = false;
                        }
                        $state['auto_bypassed'] = false;
                        $state['bypassed_since'] = 0;
                        $state['cooldown_until'] = 0;
                        $state['last_recovered_at'] = $ts;
                        $state['last_status'] = 'ok';
                        $state['events'] = self::prependEvent(
                            $state['events'],
                            $ts,
                            'recovered',
                            $force
                                ? sprintf(
                                    'Teste manual OK (%dms). Retorno do processador reativado imediatamente.',
                                    (int)($probe['ttfb_ms'] ?? 0)
                                )
                                : sprintf(
                                    'Processador externo estabilizado (%d/%d testes OK, %dms). Retorno reativado automaticamente.',
                                    $state['consecutive_successes'],
                                    $cfg['recovery_threshold'],
                                    (int)($probe['ttfb_ms'] ?? 0)
                                )
                        );
                        $action = 'recovered';
                    }
                } else {
                    $state['last_status'] = 'bypassed';
                    $action = 'recovering';
                }
            } else {
                $state['last_status'] = 'ok';
            }
        } else {
            $state['consecutive_successes'] = 0;
            $state['consecutive_failures'] = (int)$state['consecutive_failures'] + 1;
            $errDesc = (string)($probe['error'] ?? ('HTTP ' . ($probe['http_code'] ?? 0)));

            if (!$state['auto_bypassed']) {
                if ($state['consecutive_failures'] >= (int)$cfg['failure_threshold']) {
                    $res = $sendCommand('mcast_ext.disable');
                    $joined = implode(' ', $res);
                    if (str_contains($joined, 'OK:') || '' === $joined) {
                        $state['auto_bypassed'] = true;
                        $state['bypassed_since'] = $ts;
                        $state['last_status'] = 'bypassed';
                        $state['events'] = self::prependEvent(
                            $state['events'],
                            $ts,
                            'bypassed',
                            sprintf(
                                'Auto-Bypass ativado após %d falhas seguidas (%s). Monitorando recuperação em segundo plano.',
                                $state['consecutive_failures'],
                                $errDesc
                            )
                        );
                        $action = 'bypassed';

                        if (!empty($cfg['stereo_tool_backup_enabled']) && 0 === (int)$cfg['stereo_tool_delay_seconds']) {
                            if ($startStBackup()) {
                                $state['stereo_tool_active'] = true;
                                $state['events'] = self::prependEvent(
                                    $state['events'],
                                    $ts,
                                    'stereo_tool_on',
                                    'Stereo Tool ativado automaticamente como backup ao vivo (/_st_backup).'
                                );
                                $action = 'bypassed_stereo_tool';
                            }
                        }
                    }
                } else {
                    $state['last_status'] = 'degraded';
                    $action = 'degraded';
                }
            } else {
                $state['last_status'] = 'bypassed';
                $action = 'still_bypassed';

                if (
                    !empty($cfg['stereo_tool_backup_enabled'])
                    && !$state['stereo_tool_active']
                    && $state['bypassed_since'] > 0
                    && ($ts - (int)$state['bypassed_since']) >= (int)$cfg['stereo_tool_delay_seconds']
                ) {
                    if ($startStBackup()) {
                        $state['stereo_tool_active'] = true;
                        $state['events'] = self::prependEvent(
                            $state['events'],
                            $ts,
                            'stereo_tool_on',
                            sprintf(
                                'Clive offline há %ds — Stereo Tool ativado automaticamente como backup ao vivo (/_st_backup).',
                                $ts - (int)$state['bypassed_since']
                            )
                        );
                        $action = 'stereo_tool_activated';
                    }
                }
            }
        }

        $store['state'] = $state;
        $this->writeStore($configDir, $store);

        return ['action' => $action, 'probe' => $probe, 'store' => $store];
    }

    /**
     * Probes an HTTP/Icecast live stream for up to $timeoutSeconds, reading up to $minBytes
     * to verify both HTTP 200 and active audio byte delivery.
     *
     * @return array<string, mixed>
     */
    public function probeStream(
        string $url,
        int $timeoutSeconds = 5,
        int $minBytes = 4096,
        int $sustainedSeconds = 0
    ): array {
        $ch = curl_init($url);
        if (false === $ch) {
            return ['ok' => false, 'http_code' => 0, 'error' => 'curl_init failed'];
        }

        $bytesRead = 0;
        $targetBytes = max(512, $minBytes);
        $startedAt = microtime(true);
        $firstByteAt = 0.0;
        $lastChunkAt = 0.0;
        $maxGapMs = 0;
        $sustainedDone = false;

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => max(2, min(10, $timeoutSeconds)),
            CURLOPT_TIMEOUT => max(2, min(20, $timeoutSeconds)),
            CURLOPT_USERAGENT => 'MCast-NetDiag/1.0',
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (
                &$bytesRead,
                &$firstByteAt,
                &$lastChunkAt,
                &$maxGapMs,
                &$sustainedDone,
                $targetBytes,
                $sustainedSeconds
            ): int {
                $now = microtime(true);
                $len = strlen($chunk);
                if ($len > 0) {
                    if (0.0 === $firstByteAt) {
                        $firstByteAt = $now;
                    } elseif ($lastChunkAt > 0.0) {
                        $gapMs = (int)round(($now - $lastChunkAt) * 1000);
                        if ($gapMs > $maxGapMs) {
                            $maxGapMs = $gapMs;
                        }
                    }
                    $lastChunkAt = $now;
                    $bytesRead += $len;
                }

                if ($sustainedSeconds > 0) {
                    if ($firstByteAt > 0.0 && ($now - $firstByteAt) >= $sustainedSeconds) {
                        $sustainedDone = true;
                        return 0; // Abort cleanly after sustained window
                    }
                    return $len;
                }

                if ($bytesRead >= $targetBytes) {
                    return 0; // Abort cleanly once we received enough stream bytes
                }
                return $len;
            },
        ]);

        curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $dnsMs = (int)round(((float)curl_getinfo($ch, CURLINFO_NAMELOOKUP_TIME)) * 1000);
        $connectMs = (int)round(((float)curl_getinfo($ch, CURLINFO_CONNECT_TIME)) * 1000);
        $ttfbMs = (int)round(((float)curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME)) * 1000);
        $totalMs = (int)round((microtime(true) - $startedAt) * 1000);

        // CURLE_WRITE_ERROR (23) is expected when WRITEFUNCTION aborts cleanly
        $cleanAbort = (23 === $errno) && ($sustainedSeconds > 0 ? $sustainedDone : ($bytesRead >= $targetBytes));
        $streamSecs = $firstByteAt > 0.0
            ? max(0.05, ($lastChunkAt - $firstByteAt))
            : max(0.05, ($totalMs - $ttfbMs) / 1000.0);
        $kbps = $bytesRead > 0 ? (int)round(($bytesRead * 8) / 1000.0 / $streamSecs) : 0;

        $ok = ($httpCode >= 200 && $httpCode < 300) && ($bytesRead >= $targetBytes) && (0 === $errno || $cleanAbort);
        $sustainedError = null;
        if ($ok && $sustainedSeconds > 0) {
            if (!$sustainedDone) {
                $ok = false;
                $sustainedError = sprintf('Stream encerrou antes de %ds', $sustainedSeconds);
            } elseif ($maxGapMs > 1500) {
                $ok = false;
                $sustainedError = sprintf('Stream instável (pausa de %dms)', $maxGapMs);
            } elseif ($kbps < 96) {
                $ok = false;
                $sustainedError = sprintf('Taxa real baixa (%d kbps em %ds)', $kbps, $sustainedSeconds);
            }
        }

        $errorMsg = $sustainedError;
        if (!$ok && null === $errorMsg) {
            if ($httpCode >= 400) {
                $errorMsg = 'HTTP ' . $httpCode;
            } elseif (0 !== $errno && !$cleanAbort) {
                $errorMsg = $err ?: ('cURL error #' . $errno);
            } elseif ($bytesRead < $targetBytes) {
                $errorMsg = sprintf('Stream sem dados suficientes (%d/%d bytes)', $bytesRead, $targetBytes);
            } else {
                $errorMsg = 'Falha desconhecida';
            }
        }

        return [
            'ok' => $ok,
            'http_code' => $httpCode,
            'dns_ms' => $dnsMs,
            'connect_ms' => $connectMs,
            'ttfb_ms' => $ttfbMs,
            'total_ms' => $totalMs,
            'bytes_read' => $bytesRead,
            'kbps' => $kbps,
            'max_gap_ms' => $maxGapMs,
            'sustained_seconds' => $sustainedSeconds,
            'error' => $errorMsg,
        ];
    }

    /**
     * Checks the tail of liquidsoap.log for recent mcast_ext_buffer underruns ("Buffer emptied").
     */
    private function hasRecentBufferUnderrun(string $configDir, int $nowTs, int $ignoreBeforeTs = 0): bool
    {
        $logPath = rtrim($configDir, '/') . '/liquidsoap.log';
        if (!is_file($logPath)) {
            return false;
        }
        $size = @filesize($logPath);
        if (!is_int($size) || $size <= 0) {
            return false;
        }
        $readBytes = min($size, 16384);
        $fp = @fopen($logPath, 'rb');
        if (false === $fp) {
            return false;
        }
        if ($size > $readBytes) {
            fseek($fp, -$readBytes, SEEK_END);
        }
        $tail = (string)fread($fp, $readBytes);
        fclose($fp);

        if (!str_contains($tail, 'mcast_ext_buffer') || !str_contains($tail, 'Buffer emptied')) {
            return false;
        }

        $cutoff = max($nowTs - 45, $ignoreBeforeTs + 5);
        foreach (explode("\n", $tail) as $line) {
            if (!str_contains($line, 'mcast_ext_buffer') || !str_contains($line, 'Buffer emptied')) {
                continue;
            }
            if (preg_match('/^(\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2})/', $line, $m)) {
                $lineTs = strtotime(str_replace('/', '-', $m[1]));
                if (false !== $lineTs && $lineTs >= $cutoff) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function probeHttp(string $url, int $timeoutSeconds = 4): array
    {
        $ch = curl_init($url);
        if (false === $ch) {
            return ['ok' => false, 'http_code' => 0, 'ttfb_ms' => 0, 'error' => 'curl_init failed'];
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_NOBODY => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_USERAGENT => 'MCast-NetDiag/1.0',
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $ttfbMs = (int)round(((float)curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME)) * 1000);

        $ok = (0 === $errno && $httpCode >= 200 && $httpCode < 400);
        return [
            'ok' => $ok,
            'http_code' => $httpCode,
            'ttfb_ms' => $ttfbMs,
            'error' => $ok ? null : ($httpCode >= 400 ? 'HTTP ' . $httpCode : ($err ?: 'cURL #' . $errno)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function runFullDiagnostics(Station $station): array
    {
        $configDir = $station->getRadioConfigDir();
        $store = $this->readStore($configDir);
        $cfg = $store['config'];
        $returnUrl = $station->backend_config->external_processor_return_url;

        $extProbe = (null !== $returnUrl && '' !== trim($returnUrl))
            ? $this->probeStream($returnUrl, (int)$cfg['probe_timeout_seconds'], (int)$cfg['min_stream_bytes'])
            : null;

        $internetProbe = $this->probeHttp('https://1.1.1.1/cdn-cgi/trace', 4);
        $frontendPort = (int)($station->frontend_config->port ?? 8000);
        $icecastProbe = $this->probeHttp('http://127.0.0.1:' . $frontendPort . '/status-json.xsl', 3);

        $load = function_exists('sys_getloadavg') ? (sys_getloadavg() ?: [0, 0, 0]) : [0, 0, 0];
        $memInfo = self::readMemoryInfo();

        return [
            'checked_at' => date('Y-m-d H:i:s'),
            'external_processor' => [
                'configured' => null !== $returnUrl && '' !== trim($returnUrl),
                'enabled' => (bool)$station->backend_config->external_processor_enabled,
                'return_url' => $returnUrl,
                'probe' => $extProbe,
            ],
            'internet' => $internetProbe,
            'icecast_local' => $icecastProbe,
            'system' => [
                'load_1m' => round((float)($load[0] ?? 0), 2),
                'load_5m' => round((float)($load[1] ?? 0), 2),
                'load_15m' => round((float)($load[2] ?? 0), 2),
                'mem_total_mb' => $memInfo['total_mb'],
                'mem_available_mb' => $memInfo['available_mb'],
            ],
            'failover' => $store,
        ];
    }

    /**
     * @return array{total_mb: int, available_mb: int}
     */
    private static function readMemoryInfo(): array
    {
        $raw = @file_get_contents('/proc/meminfo');
        if (!is_string($raw)) {
            return ['total_mb' => 0, 'available_mb' => 0];
        }
        $total = 0;
        $avail = 0;
        if (preg_match('/MemTotal:\s+(\d+)\s+kB/', $raw, $m)) {
            $total = (int)round(((int)$m[1]) / 1024);
        }
        if (preg_match('/MemAvailable:\s+(\d+)\s+kB/', $raw, $m)) {
            $avail = (int)round(((int)$m[1]) / 1024);
        }
        return ['total_mb' => $total, 'available_mb' => $avail];
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<array<string, mixed>>
     */
    private static function prependEvent(array $events, int $ts, string $type, string $message): array
    {
        array_unshift($events, [
            'at' => $ts,
            'iso' => date('Y-m-d H:i:s', $ts),
            'type' => $type,
            'message' => $message,
        ]);
        return array_slice($events, 0, self::MAX_EVENTS);
    }
}
