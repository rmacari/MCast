<?php

declare(strict_types=1);

namespace App\Media\Online;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Converts a validated source file into the format used by the media library
 * (MP3), removing embedded pictures and inherited metadata. Tags and artwork
 * are written afterwards by the media metadata writer.
 */
final class AudioConverter
{
    private const int TIMEOUT_SECONDS = 300;
    private const int MIN_BITRATE = 192;
    private const int MAX_BITRATE = 320;

    public function isMp3(string $path): bool
    {
        return 'mp3' === strtolower((string)pathinfo($path, PATHINFO_EXTENSION));
    }

    public function toMp3(string $sourcePath, string $targetPath, int $bitrateKbps = self::MAX_BITRATE): void
    {
        $bitrateKbps = max(self::MIN_BITRATE, min(self::MAX_BITRATE, $bitrateKbps));

        $process = new Process([
            'ffmpeg',
            '-y',
            '-v',
            'error',
            '-i',
            $sourcePath,
            '-vn',
            '-map_metadata',
            '-1',
            '-c:a',
            'libmp3lame',
            '-b:a',
            $bitrateKbps . 'k',
            '-ar',
            '44100',
            $targetPath,
        ]);
        $process->setTimeout(self::TIMEOUT_SECONDS);
        $process->run();

        if (!$process->isSuccessful() || !is_file($targetPath) || 0 === filesize($targetPath)) {
            throw new RuntimeException('convert_failed');
        }
    }
}
