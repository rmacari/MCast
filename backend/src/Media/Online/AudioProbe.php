<?php

declare(strict_types=1);

namespace App\Media\Online;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Reads real audio properties (bitrate, sample rate, streams) with ffprobe.
 */
final readonly class AudioProbe
{
    private const int TIMEOUT_SECONDS = 60;

    /**
     * @return array{
     *     audio_streams: int,
     *     video_streams: int,
     *     duration: float,
     *     bitrate_kbps: int,
     *     sample_rate: int,
     *     lossless: bool
     * }
     */
    public function probe(string $localPath): array
    {
        $process = new Process([
            'ffprobe',
            '-v',
            'error',
            '-print_format',
            'json',
            '-show_format',
            '-show_streams',
            $localPath,
        ]);
        $process->setTimeout(self::TIMEOUT_SECONDS);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('probe_failed');
        }

        $json = json_decode($process->getOutput(), true);
        if (!is_array($json)) {
            throw new RuntimeException('probe_failed');
        }

        $streams = is_array($json['streams'] ?? null) ? $json['streams'] : [];
        $format = is_array($json['format'] ?? null) ? $json['format'] : [];

        $audioStreams = 0;
        $videoStreams = 0;
        $sampleRate = 0;
        $isLossless = false;

        foreach ($streams as $stream) {
            if (!is_array($stream)) {
                continue;
            }

            $codecType = (string)($stream['codec_type'] ?? '');
            $codecName = strtolower((string)($stream['codec_name'] ?? ''));
            $isCoverArt = 1 === (int)($stream['disposition']['attached_pic'] ?? 0);

            if ('audio' === $codecType) {
                $audioStreams++;
                if (0 === $sampleRate) {
                    $sampleRate = (int)($stream['sample_rate'] ?? 0);
                }

                if (in_array($codecName, ['flac', 'alac'], true) || str_starts_with($codecName, 'pcm_')) {
                    $isLossless = true;
                }
            } elseif ('video' === $codecType && !$isCoverArt) {
                $videoStreams++;
            }
        }

        $formatName = strtolower((string)($format['format_name'] ?? ''));
        if (str_contains($formatName, 'flac') || str_contains($formatName, 'wav')) {
            $isLossless = true;
        }

        $duration = (float)($format['duration'] ?? 0.0);
        if ($duration <= 0.0) {
            foreach ($streams as $stream) {
                if (is_array($stream) && (float)($stream['duration'] ?? 0.0) > $duration) {
                    $duration = (float)$stream['duration'];
                }
            }
        }

        $bitrateKbps = 0;
        if (is_numeric($format['bit_rate'] ?? null)) {
            $bitrateKbps = (int)round(((float)$format['bit_rate']) / 1000);
        }

        $size = (int)($format['size'] ?? 0);
        if ($bitrateKbps <= 0 && $size > 0 && $duration > 0) {
            $bitrateKbps = (int)round(($size * 8) / $duration / 1000);
        }

        return [
            'audio_streams' => $audioStreams,
            'video_streams' => $videoStreams,
            'duration' => $duration,
            'bitrate_kbps' => $bitrateKbps,
            'sample_rate' => $sampleRate,
            'lossless' => $isLossless,
        ];
    }
}
