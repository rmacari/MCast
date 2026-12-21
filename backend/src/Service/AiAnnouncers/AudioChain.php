<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Shared ffmpeg audio processing chain for AI announcer voices.
 * Ensures preview samples, manual voice breaks, and live broadcast interventions
 * use the EXACT same vocal chain (subtle FM studio reverb + anti-clipping limiter).
 */
final class AudioChain
{
    public const bool DEFAULT_REVERB_ENABLED = true;
    public const int DEFAULT_REVERB_INTENSITY = 25; // Subtle studio room by default (0..100)

    /**
     * Build the ffmpeg -af filtergraph string for a given reverb and gain (dB) setting.
     */
    public static function buildFilterGraph(bool $reverbEnabled, int $reverbIntensity, float $gainDb = 0.0): string
    {
        $intensity = max(0, min(100, $reverbIntensity));
        $safeGainDb = round(max(-12.0, min(12.0, $gainDb)), 1);
        $filters = [];

        if ($reverbEnabled && $intensity > 0) {
            // Subtle, intelligible FM vocal ambience: short early reflections (38ms & 76ms),
            // scaled gently by intensity (0..100 -> decay 0.00..0.32), keeping dry signal clear.
            $d1 = round(0.06 + ($intensity / 100.0) * 0.24, 3);
            $d2 = round(0.03 + ($intensity / 100.0) * 0.14, 3);
            $inGain = 0.88;
            $outGain = 0.92;
            $filters[] = sprintf('aecho=%.2f:%.2f:38|76:%.3f|%.3f', $inGain, $outGain, $d1, $d2);
        }

        if (abs($safeGainDb) >= 0.05) {
            $filters[] = sprintf('volume=%.1fdB', $safeGainDb);
        }

        // Gentle broadcast peak limiter to preserve intelligibility and prevent digital clipping.
        $filters[] = 'alimiter=limit=0.95:attack=5:release=50';
        // Add a clean 250ms trailing silence pad to prevent abrupt cutoff on the final phoneme.
        $filters[] = 'apad=pad_dur=0.25';

        return implode(',', $filters);
    }

    /**
     * Process an input audio file into a broadcast-ready 44.1kHz stereo WAV using the shared vocal chain.
     *
     * @return float Duration in seconds
     */
    public static function processToWav(
        string $inputPath,
        string $outputPath,
        bool $reverbEnabled = self::DEFAULT_REVERB_ENABLED,
        int $reverbIntensity = self::DEFAULT_REVERB_INTENSITY,
        int $maxSeconds = 61,
        float $gainDb = 0.0,
    ): float {
        $af = self::buildFilterGraph($reverbEnabled, $reverbIntensity, $gainDb);

        $convert = new Process([
            'ffmpeg', '-nostdin', '-y', '-v', 'error', '-protocol_whitelist', 'file,pipe',
            '-i', $inputPath, '-t', (string)$maxSeconds, '-vn', '-map_metadata', '-1',
            '-af', $af,
            '-c:a', 'pcm_s16le', '-ar', '44100', '-ac', '2', '-f', 'wav', $outputPath,
        ]);
        $convert->setTimeout(20);
        $convert->run();
        if (!$convert->isSuccessful()) {
            throw new RuntimeException('The voice service returned invalid audio.');
        }

        $probe = new Process([
            'ffprobe', '-v', 'error', '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $outputPath,
        ]);
        $probe->setTimeout(5);
        $probe->run();
        $info = json_decode($probe->getOutput(), true);
        $duration = is_array($info) ? (float)($info['format']['duration'] ?? 0) : 0.0;
        $hasAudio = is_array($info['streams'] ?? null)
            && array_any($info['streams'], static fn(mixed $s): bool => is_array($s) && 'audio' === ($s['codec_type'] ?? null));
        if (!$probe->isSuccessful() || !$hasAudio || $duration <= 0.1 || $duration > ($maxSeconds + 1)) {
            throw new RuntimeException('The voice service returned invalid audio.');
        }

        return round((float)$duration, 2);
    }

    /**
     * Render an audible preview combining a real station music file + processed AI voice WAV.
     * - When $isMixed is true: music starts at $cueIn, waits $mixDelaySeconds, smoothly ducks to
     *   $duckGain (0.4s ramp) for the full voice duration, then smoothly returns to 1.0 (0.4s ramp).
     * - When $isMixed is false: plays voice followed by 0.35s gap and 8s of the music from $cueIn.
     *
     * @return float Output preview duration in seconds
     */
    public static function renderMixedPreview(
        string $musicPath,
        string $voiceWavPath,
        string $outputWavPath,
        float $cueIn,
        float $mixDelaySeconds,
        float $voiceDuration,
        float $duckGain,
        bool $isMixed,
    ): float {
        $safeCue = max(0.0, $cueIn);
        $safeDelay = max(0.0, min(30.0, $mixDelaySeconds));
        $safeDuck = max(0.05, min(0.50, $duckGain));
        $ramp = 0.4;

        if ($isMixed) {
            $t1 = round($safeDelay, 3);
            $t2 = round($safeDelay + $ramp, 3);
            $t3 = round($safeDelay + $voiceDuration, 3);
            $t4 = round($safeDelay + $voiceDuration + $ramp, 3);
            $totalMusic = min(35.0, round($t4 + 4.0, 2));
            $delayMs = (int)round($safeDelay * 1000);
            $drop = round(1.0 - $safeDuck, 3);

            if ($delayMs <= 0) {
                // Voice enters at t=0 (start of audible track after cue-in): music starts ducked and rises smoothly at voice end.
                $volExpr = sprintf(
                    "if(lt(t,%.3f),%.3f,if(lt(t,%.3f),%.3f+%.3f*(t-%.3f)/%.3f,1))",
                    $t3, $safeDuck, $t4, $safeDuck, $drop, $t3, $ramp
                );
                $voiceFilter = '[1:a]aresample=44100,aformat=channel_layouts=stereo[v];';
            } else {
                $volExpr = sprintf(
                    "if(lt(t,%.3f),1,if(lt(t,%.3f),1-%.3f*(t-%.3f)/%.3f,if(lt(t,%.3f),%.3f,if(lt(t,%.3f),%.3f+%.3f*(t-%.3f)/%.3f,1))))",
                    $t1, $t2, $drop, $t1, $ramp, $t3, $safeDuck, $t4, $safeDuck, $drop, $t3, $ramp
                );
                $voiceFilter = sprintf(
                    '[1:a]aresample=44100,aformat=channel_layouts=stereo,adelay=%d|%d[v];',
                    $delayMs, $delayMs
                );
            }

            $filter = sprintf(
                "[0:a]atrim=start=%.3f:duration=%.2f,asetpts=PTS-STARTPTS,aresample=44100,aformat=channel_layouts=stereo,volume='%s':eval=frame[m];"
                . '%s'
                . '[m][v]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95:attack=5:release=50[out]',
                $safeCue, $totalMusic, $volExpr, $voiceFilter
            );
        } else {
            $filter = sprintf(
                "[1:a]aresample=44100,aformat=channel_layouts=stereo[v];"
                . "anullsrc=r=44100:cl=stereo,atrim=duration=0.35[gap];"
                . "[0:a]atrim=start=%.3f:duration=8.0,asetpts=PTS-STARTPTS,aresample=44100,aformat=channel_layouts=stereo[m];"
                . "[v][gap][m]concat=n=3:v=0:a=1,alimiter=limit=0.95:attack=5:release=50[out]",
                $safeCue
            );
        }

        $proc = new Process([
            'ffmpeg', '-nostdin', '-y', '-v', 'error', '-protocol_whitelist', 'file,pipe',
            '-i', $musicPath, '-i', $voiceWavPath,
            '-filter_complex', $filter,
            '-map', '[out]', '-vn', '-map_metadata', '-1',
            '-c:a', 'pcm_s16le', '-ar', '44100', '-ac', '2', '-f', 'wav', $outputWavPath,
        ]);
        $proc->setTimeout(25);
        $proc->run();
        if (!$proc->isSuccessful()) {
            throw new RuntimeException('Could not render mixed audio preview.');
        }

        $probe = new Process(['ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'json', $outputWavPath]);
        $probe->setTimeout(5);
        $probe->run();
        $info = json_decode($probe->getOutput(), true);
        $dur = is_array($info) ? (float)($info['format']['duration'] ?? 0) : 0.0;
        if (!$probe->isSuccessful() || $dur <= 0.1) {
            throw new RuntimeException('Rendered mixed preview audio is invalid.');
        }

        return round((float)$dur, 2);
    }

    /**
     * Mix a processed AI voice WAV over a background music bed with lead-in, fade-in/out, and stereo normalization.
     * Writes atomically via temp file in the same directory; returns false on any failure (caller keeps clean voice).
     */
    /**
     * @return float|null Total output duration in seconds, or null on failure.
     */
    public static function mixVoiceOverBed(
        string $voiceFile,
        string $bedFile,
        string $outputFile,
        array $bedCfg = [],
    ): ?float {
        if (!is_file($voiceFile) || !is_file($bedFile)) {
            return null;
        }
        $probeVoice = new Process([
            'ffprobe', '-v', 'error', '-show_entries', 'format=duration', '-of', 'json', $voiceFile,
        ]);
        $probeVoice->setTimeout(5);
        $probeVoice->run();
        $vInfo = json_decode($probeVoice->getOutput(), true);
        $voiceDur = is_array($vInfo) ? (float)($vInfo['format']['duration'] ?? 0) : 0.0;
        if (!$probeVoice->isSuccessful() || $voiceDur <= 0.1) {
            return null;
        }

        $leadIn = round(max(0.0, min(5.0, (float)($bedCfg['lead_in_seconds'] ?? 1.5))), 3);
        $tailOut = round(max(0.5, min(6.0, (float)($bedCfg['tail_out_seconds'] ?? 2.5))), 3);
        $vol = round(max(5, min(60, (int)($bedCfg['bed_volume_pct'] ?? 25))) / 100.0, 3);
        $total = round($leadIn + $voiceDur + $tailOut, 3);
        $fadeInDur = round(min(1.5, max(0.1, $leadIn > 0.0 ? $leadIn : 0.5)), 3);
        $fadeOutStart = round(max(0.0, $total - $tailOut), 3);
        $delayMs = (int)round($leadIn * 1000);

        $bedChain = sprintf(
            '[0:a]atrim=0:%s,asetpts=PTS-STARTPTS,afade=t=in:st=0:d=%s,afade=t=out:st=%s:d=%s,volume=%s,aformat=sample_rates=44100:channel_layouts=stereo[bed]',
            number_format($total, 3, '.', ''),
            number_format($fadeInDur, 3, '.', ''),
            number_format($fadeOutStart, 3, '.', ''),
            number_format($tailOut, 3, '.', ''),
            number_format($vol, 3, '.', ''),
        );
        $voiceChain = $delayMs > 0
            ? sprintf('[1:a]adelay=%d:all=1,aformat=sample_rates=44100:channel_layouts=stereo[voz]', $delayMs)
            : '[1:a]aformat=sample_rates=44100:channel_layouts=stereo[voz]';
        $filterComplex = $bedChain . ';' . $voiceChain
            . ';[bed][voz]amix=inputs=2:duration=first:normalize=0,alimiter=limit=0.95:level=false[out]';

        $tmpFile = $outputFile . '.bedtmp.' . getmypid() . '.wav';
        $proc = new Process([
            'ffmpeg', '-nostdin', '-y', '-v', 'error', '-protocol_whitelist', 'file,pipe',
            '-stream_loop', '-1', '-i', $bedFile,
            '-i', $voiceFile,
            '-filter_complex', $filterComplex,
            '-map', '[out]',
            '-t', number_format($total, 3, '.', ''),
            '-vn', '-map_metadata', '-1',
            '-ar', '44100', '-ac', '2', '-c:a', 'pcm_s16le', '-f', 'wav',
            $tmpFile,
        ]);
        $proc->setTimeout(90);
        $proc->run();
        if (!$proc->isSuccessful() || !is_file($tmpFile) || filesize($tmpFile) < 1000) {
            @unlink($tmpFile);
            return null;
        }

        $check = new Process([
            'ffprobe', '-v', 'error', '-show_entries', 'format=duration:stream=codec_type,sample_rate,channels', '-of', 'json', $tmpFile,
        ]);
        $check->setTimeout(5);
        $check->run();
        $cInfo = json_decode($check->getOutput(), true);
        $outDur = is_array($cInfo) ? (float)($cInfo['format']['duration'] ?? 0) : 0.0;
        $streams = is_array($cInfo['streams'] ?? null) ? $cInfo['streams'] : [];
        $hasVideo = false;
        $validAudio = false;
        foreach ($streams as $st) {
            if (!is_array($st)) {
                continue;
            }
            if (($st['codec_type'] ?? '') === 'video') {
                $hasVideo = true;
            }
            if (($st['codec_type'] ?? '') === 'audio' && (int)($st['channels'] ?? 0) === 2 && (int)($st['sample_rate'] ?? 0) === 44100) {
                $validAudio = true;
            }
        }
        if (!$check->isSuccessful() || $hasVideo || !$validAudio || abs($outDur - $total) > 0.15) {
            @unlink($tmpFile);
            return null;
        }

        @chmod($tmpFile, 0600);
        if (!@rename($tmpFile, $outputFile)) {
            @unlink($tmpFile);
            return null;
        }

        return $total;
    }
}
