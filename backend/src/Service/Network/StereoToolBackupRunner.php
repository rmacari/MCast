<?php

declare(strict_types=1);

namespace App\Service\Network;

use App\Radio\StereoTool;

/**
 * MCast: Isolated on-demand Stereo Tool backup process.
 * Reads from local /_processor_in, processes via Stereo Tool (.sts, license optional),
 * and pushes to local Icecast mount /_st_backup. Zero Liquidsoap clock impact, zero restart!
 */
final class StereoToolBackupRunner
{
    private const string PID_FILE = 'mcast-st-backup.pid';
    private const string AUTH_FILE = 'mcast-st-backup-auth.cfg';

    public static function mountUrl(int $icecastPort): string
    {
        return sprintf('http://127.0.0.1:%d/_st_backup', $icecastPort);
    }

    public static function resolveBinaryPath(): ?string
    {
        $candidates = [];
        try {
            $candidates[] = StereoTool::getLibraryPath() . '/stereo_tool';
        } catch (\Throwable) {
        }
        $candidates[] = '/var/azuracast/storage/stereo_tool/stereo_tool';
        foreach ($candidates as $bin) {
            if (is_file($bin) && is_executable($bin)) {
                return $bin;
            }
        }
        return null;
    }

    public static function isAvailable(string $configDir, ?string $stsRelPath = null): bool
    {
        return null !== self::resolveBinaryPath() && null !== self::resolveStsPath($configDir, $stsRelPath);
    }

    public static function resolveStsPath(string $configDir, ?string $stsRelPath = null): ?string
    {
        $rel = trim((string)($stsRelPath ?? ''));
        $candidates = [];
        if ('' !== $rel) {
            $candidates[] = rtrim($configDir, '/') . '/' . ltrim($rel, '/');
        }
        $candidates[] = rtrim($configDir, '/') . '/stereo-tool.sts';
        foreach ($candidates as $p) {
            if (is_file($p)) {
                return $p;
            }
        }
        return null;
    }

    public static function isRunning(string $configDir): bool
    {
        $pidFile = rtrim($configDir, '/') . '/' . self::PID_FILE;
        if (!is_file($pidFile)) {
            return false;
        }
        $pid = (int)trim((string)@file_get_contents($pidFile));
        if ($pid <= 0) {
            return false;
        }
        return file_exists('/proc/' . $pid);
    }

    public static function start(
        string $configDir,
        int $icecastPort,
        string $sourcePw,
        ?string $stsRelPath = null,
        ?string $licenseKey = null,
        int $bitrate = 192
    ): bool {
        $bin = self::resolveBinaryPath();
        $sts = self::resolveStsPath($configDir, $stsRelPath);
        if (null === $bin || null === $sts || '' === $sourcePw) {
            return false;
        }

        $lockPath = rtrim($configDir, '/') . '/mcast-st-backup.lock';
        $lockFp = @fopen($lockPath, 'c');
        if (is_resource($lockFp)) {
            @flock($lockFp, LOCK_EX);
        }
        try {
            if (self::isRunning($configDir)) {
                return true;
            }

            $inUrl = sprintf('http://127.0.0.1:%d/_processor_in', $icecastPort);
            $outUrl = self::mountUrl($icecastPort);
            $pidFile = rtrim($configDir, '/') . '/' . self::PID_FILE;
            $authFile = rtrim($configDir, '/') . '/' . self::AUTH_FILE;
            $logFile = '/tmp/mcast-st-backup-' . (function_exists('posix_geteuid') ? posix_geteuid() : getmyuid()) . '.log';

            // Store Icecast source credentials in a 0600 curl config file so the password never appears in argv/ps/logs.
            $escapedPw = str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $sourcePw);
            @file_put_contents($authFile, 'user = "source:' . $escapedPw . '"' . "\n");
            @chmod($authFile, 0600);

            $stCmd = sprintf('%s --silent -l 2048 - - -s %s', escapeshellarg($bin), escapeshellarg($sts));
            if (null !== $licenseKey && '' !== trim($licenseKey)) {
                $stCmd .= ' -k ' . escapeshellarg(trim($licenseKey));
            }

            $pipeline = sprintf(
                'ffmpeg -nostdin -v error -fflags nobuffer -flags low_delay -reconnect 1 -reconnect_streamed 1 -reconnect_delay_max 2 -i %s -ar 44100 -ac 2 -f wav - '
                . '| %s '
                . '| ffmpeg -nostdin -v error -fflags nobuffer -f wav -i - -c:a libmp3lame -b:a %dk -flush_packets 1 -f mp3 pipe:1 '
                . '| curl -sS --no-buffer -K %s -T - -H "Content-Type: audio/mpeg" -H "Ice-Public: 0" %s',
                escapeshellarg($inUrl),
                $stCmd,
                max(128, min(320, $bitrate)),
                escapeshellarg($authFile),
                escapeshellarg($outUrl)
            );

        // Start in its own process group so stop() cleanly kills all 3 pipeline stages
        $launch = sprintf(
            'setsid bash -c %s > %s 2>&1 < /dev/null & echo $! > %s',
            escapeshellarg($pipeline),
            escapeshellarg($logFile),
            escapeshellarg($pidFile)
        );
        @exec($launch);

        // Wait up to 4 seconds for /_st_backup mount to come online
        $checkUrl = self::mountUrl($icecastPort);
        for ($i = 0; $i < 8; $i++) {
            usleep(500000);
            $ch = curl_init($checkUrl);
            if (false !== $ch) {
                curl_setopt_array($ch, [
                    CURLOPT_NOBODY => true,
                    CURLOPT_CONNECTTIMEOUT => 1,
                    CURLOPT_TIMEOUT => 1,
                ]);
                curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                if ($code >= 200 && $code < 300) {
                    return true;
                }
            }
        }

            return self::isRunning($configDir);
        } finally {
            if (is_resource($lockFp)) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
        }
    }

    public static function stop(string $configDir): void
    {
        $pidFile = rtrim($configDir, '/') . '/' . self::PID_FILE;
        if (!is_file($pidFile)) {
            return;
        }
        $pid = (int)trim((string)@file_get_contents($pidFile));
        if ($pid > 0) {
            // Kill the entire process group (-PID) so ffmpeg + stereo_tool + ffmpeg all terminate cleanly
            @exec(sprintf('kill -TERM -%d 2>/dev/null || kill -TERM %d 2>/dev/null', $pid, $pid));
        }
        @unlink($pidFile);
        @unlink(rtrim($configDir, '/') . '/' . self::AUTH_FILE);
    }
}
