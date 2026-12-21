<?php

declare(strict_types=1);

namespace App\Sync\Task;

use App\Entity\Station;
use App\Flysystem\StationFilesystems;
use App\Radio\Adapters;
use App\Radio\Backend\Liquidsoap;
use App\Service\AiAnnouncers\InterventionService;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Pre-generates the opt-in top-of-the-hour overlay at :58/:59 so the scheduled
 * time announcement does not pay LLM/TTS latency at the track boundary.
 *
 * Default is OFF (time_announcement.overlay_enabled = false).
 */
final class TopOfHourOverlayTask extends AbstractTask
{
    public function __construct(
        private readonly InterventionService $interventions,
        private readonly Adapters $adapters,
        private readonly StationFilesystems $stationFilesystems
    ) {
    }

    public static function getSchedulePattern(): string
    {
        return self::SCHEDULE_EVERY_MINUTE;
    }

    public function run(bool $force = false): void
    {
        foreach ($this->iterateStations() as $station) {
            if (!$station instanceof Station || !$station->is_enabled || !$station->has_started) {
                continue;
            }

            $configDir = $station->getRadioConfigDir();

            // Station-level signal: deliberately outside the AI try/catch so a broken
            // AI config, missing key or TTS failure can never silence the beep.
            try {
                $this->pushHourSignal($station, $configDir);
            } catch (Throwable $e) {
                $this->logger->error(
                    'Hourly signal task failed.',
                    [
                        'station' => $station->id,
                        'exception' => $e,
                    ]
                );
            }

            try {
                $overlay = $this->interventions->triggerTopOfHourOverlay(
                    $configDir,
                    ($station->timezone ?? '') ?: 'UTC',
                    [],
                    null,
                    $station
                );

                if (is_array($overlay) && 'deliver' === ($overlay['action'] ?? '')) {
                    $backend = $this->adapters->getBackendAdapter($station);
                    if ($backend instanceof Liquidsoap) {
                        $result = $backend->command($station, 'mcast_ai.toh ' . (string)($overlay['path'] ?? ''));
                        if (str_contains(implode(' ', $result), 'OK')) {
                            $this->interventions->confirmTopOfHourDelivered($configDir, $overlay);
                        }
                        // On failure keep the cached WAV for the track-boundary fallback.
                    }
                }
            } catch (Throwable $e) {
                $this->logger->error(
                    'Top-of-hour overlay task failed.',
                    [
                        'station' => $station->id,
                        'exception' => $e,
                    ]
                );
            }
        }
    }

    private function pushHourSignal(Station $station, string $configDir): void
    {
        $tz = new DateTimeZone(($station->timezone ?? '') ?: 'UTC');
        $now = new DateTimeImmutable('now', $tz);
        $minute = (int)$now->format('i');

        if (0 !== $minute && 1 !== $minute) {
            return;
        }

        $cfg = $station->backend_config;
        $signal = [
            'enabled' => $cfg->hour_signal_enabled,
            'media_path' => $cfg->hour_signal_media_path,
            'days' => [1, 2, 3, 4, 5, 6, 7],
            'start_time' => $cfg->hour_signal_start_time,
            'end_time' => $cfg->hour_signal_end_time,
            'volume_db' => $cfg->hour_signal_volume_db,
        ];
        if (empty($signal['enabled'])) {
            return;
        }

        if (!$this->isSignalDueNow($signal, $now)) {
            return;
        }

        $hourKey = $now->format('Y-m-d H:00');
        if ($this->readSignalLastKey($configDir) === $hourKey) {
            return;
        }

        $audioPath = $this->prepareSignalAudio($station, $configDir, $signal);
        if (null === $audioPath) {
            return;
        }

        $backend = $this->adapters->getBackendAdapter($station);
        if (!$backend instanceof Liquidsoap) {
            return;
        }

        $result = $backend->command($station, 'mcast_ai.toh ' . $audioPath);
        if (str_contains(implode(' ', $result), 'OK')) {
            $this->writeSignalLastKey($configDir, $hourKey);
        }
    }

    private function readSignalLastKey(string $configDir): string
    {
        $path = $configDir . '/mcast-hour-signal-state.json';
        if (!is_file($path)) {
            return '';
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        if (!is_array($decoded)) {
            return '';
        }

        // Accept flat, one-level nested, and the legacy double-nested write.
        $candidates = [
            $decoded['last_key'] ?? null,
            $decoded['runtime']['last_key'] ?? null,
            $decoded['runtime']['runtime']['last_key'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            if (is_string($candidate) && '' !== $candidate) {
                return $candidate;
            }
        }
        return '';
    }

    private function writeSignalLastKey(string $configDir, string $hourKey): void
    {
        $path = $configDir . '/mcast-hour-signal-state.json';
        $payload = ['last_key' => $hourKey];
        $tmp = $path . '.tmp.' . getmypid();
        if (false === @file_put_contents($tmp, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX)) {
            return;
        }
        @chmod($tmp, 0600);
        @rename($tmp, $path);
    }

    private function isSignalDueNow(array $signal, DateTimeImmutable $now): bool
    {
        $days = array_map('intval', (array)($signal['days'] ?? [1, 2, 3, 4, 5, 6, 7]));
        if (!in_array((int)$now->format('N'), $days, true)) {
            return false;
        }

        $startMin = $this->parseMinutes((string)($signal['start_time'] ?? '00:00'), 0);
        $endMin = $this->parseMinutes((string)($signal['end_time'] ?? '23:59'), 1439);
        if (0 === $endMin) {
            $endMin = 1440;
        }

        $nowMin = ((int)$now->format('H') * 60) + (int)$now->format('i');

        return ($startMin < $endMin)
            ? ($nowMin >= $startMin && $nowMin < $endMin)
            : ($nowMin >= $startMin || $nowMin < $endMin);
    }

    private function parseMinutes(string $value, int $default): int
    {
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            return $default;
        }

        return ((int)$m[1] * 60) + (int)$m[2];
    }

    /**
     * @param array<string, mixed> $signal
     */
    private function prepareSignalAudio(Station $station, string $configDir, array $signal): ?string
    {
        $gain = round(max(-24.0, min(6.0, (float)($signal['volume_db'] ?? 0.0))), 1);
        $mediaPath = trim((string)($signal['media_path'] ?? ''));
        $dir = $configDir . '/mcast-hour-signal';

        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return null;
        }

        $source = null;
        $key = '';

        if ('' === $mediaPath) {
            $source = dirname(__DIR__, 4) . '/resources/hora-certa.wav';
            if (!is_file($source)) {
                $this->logger->error('Bundled hourly signal WAV is missing.', ['path' => $source]);

                return null;
            }
            $key = 'bundled:' . @filemtime($source);
        } else {
            $tmp = $dir . '/.signal-src-' . bin2hex(random_bytes(4)) . '.audio';

            try {
                $fs = $this->stationFilesystems->getMediaFilesystem($station);
                $fs->withLocalFile($mediaPath, static function (string $localPath) use ($tmp): void {
                    if (!@copy($localPath, $tmp)) {
                        throw new RuntimeException('Could not copy the hourly signal source.');
                    }
                });
            } catch (Throwable $e) {
                @unlink($tmp);
                $this->logger->warning('Hourly signal media is unavailable.', ['path' => $mediaPath, 'exception' => $e]);

                return null;
            }

            $source = $tmp;
            $key = 'media:' . $mediaPath . ':' . @filemtime($tmp);
        }

        $target = $dir . '/hora-certa-' . substr(md5($key . '|' . $gain), 0, 10) . '.wav';
        if (is_file($target) && filesize($target) > 0) {
            if ('' !== $mediaPath) {
                @unlink($source);
            }

            return $target;
        }

        $process = new Process([
            'ffmpeg', '-y', '-v', 'error', '-i', $source,
            '-vn', '-map_metadata', '-1',
            '-af', 'volume=' . $gain . 'dB',
            '-ar', '44100', '-ac', '2', '-c:a', 'pcm_s16le',
            $target,
        ]);
        $process->setTimeout(60);
        $process->run();

        if ('' !== $mediaPath) {
            @unlink($source);
        }

        if (!$process->isSuccessful() || !is_file($target) || filesize($target) < 1) {
            return null;
        }

        @chmod($target, 0600);

        return $target;
    }
}
