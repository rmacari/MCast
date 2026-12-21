<?php

declare(strict_types=1);

namespace App\Media\Online;

/**
 * Minimum quality contract applied before an imported file reaches the station
 * media library. The rest of the pipeline (tags, AutoCue, processing) is
 * handled by the system itself.
 */
final class QualityGate
{
    public const int MIN_DURATION_SECONDS = 15;
    public const int MAX_DURATION_SECONDS = 1800;
    public const int MIN_LOSSY_BITRATE_KBPS = 192;
    public const int PREFERRED_LOSSY_BITRATE_KBPS = 320;

    /**
     * The Spotify link resolver (yt-dlp) usually has 130-160 kbps sources.
     * 160 kbps and above are accepted with an explicit warning and converted to
     * 320 kbps; 128 kbps sources are rejected. Every other source keeps the
     * 192 kbps floor.
     */
    public const int MIN_RESOLVER_BITRATE_KBPS = 160;
    public const int MIN_SAMPLE_RATE_HZ = 44100;
    public const int MAX_FILE_BYTES = 157286400; // 150 MB

    /**
     * @param array{
     *     audio_streams: int,
     *     video_streams: int,
     *     duration: float,
     *     bitrate_kbps: int,
     *     sample_rate: int,
     *     lossless: bool
     * } $probe
     *
     * @return array{
     *     ok: bool,
     *     code?: string,
     *     detail?: string,
     *     bitrate_kbps?: int,
     *     preferred?: bool,
     *     source_below_standard?: bool
     * }
     */
    public function check(array $probe, int $sizeBytes, ?int $minBitrateKbps = null): array
    {
        $minBitrateKbps ??= self::MIN_LOSSY_BITRATE_KBPS;

        if ($probe['audio_streams'] < 1) {
            return $this->fail('no_audio_stream');
        }

        if ($probe['video_streams'] > 0) {
            return $this->fail('video_stream');
        }

        if ($probe['duration'] < self::MIN_DURATION_SECONDS) {
            return $this->fail('duration_short', sprintf('%d s', (int)$probe['duration']));
        }

        if ($probe['duration'] > self::MAX_DURATION_SECONDS) {
            return $this->fail('duration_long', sprintf('%d min', (int)round($probe['duration'] / 60)));
        }

        if (!$probe['lossless'] && $probe['bitrate_kbps'] < $minBitrateKbps) {
            return $this->fail('bitrate_low', sprintf('%d kbps', $probe['bitrate_kbps']));
        }

        if ($probe['sample_rate'] > 0 && $probe['sample_rate'] < self::MIN_SAMPLE_RATE_HZ) {
            return $this->fail('sample_rate_low', sprintf('%d Hz', $probe['sample_rate']));
        }

        if ($sizeBytes > self::MAX_FILE_BYTES) {
            return $this->fail('file_too_large', sprintf('%d MB', (int)round($sizeBytes / 1048576)));
        }

        return [
            'ok' => true,
            'bitrate_kbps' => $probe['bitrate_kbps'],
            'preferred' => $probe['lossless']
                || $probe['bitrate_kbps'] >= self::PREFERRED_LOSSY_BITRATE_KBPS,
            'source_below_standard' => !$probe['lossless']
                && $probe['bitrate_kbps'] < self::MIN_LOSSY_BITRATE_KBPS,
        ];
    }

    /**
     * @return array{ok: bool, code: string, detail: string}
     */
    private function fail(string $code, string $detail = ''): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'detail' => $detail,
        ];
    }
}
