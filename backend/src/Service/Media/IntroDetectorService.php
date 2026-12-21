<?php

declare(strict_types=1);

namespace App\Service\Media;

use Symfony\Component\Process\Process;

/**
 * Lightweight acoustic instrumental-intro detector using ffmpeg + pure python3.
 * Analyzes the first 45s of a track in the vocal band (280–3400 Hz) using
 * stereo mid/side energy and zero-crossing rate to estimate vocal onset.
 */
final class IntroDetectorService
{
    private const int MAX_ANALYZE_SECONDS = 45;
    private const float SAFETY_MARGIN_SECONDS = 0.8;

    public function detectFromFile(string $filePath, ?float $cueIn = null): ?float
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return null;
        }

        $startOffset = max(0.0, (float)($cueIn ?? 0.0));

        $pythonScript = <<<'PY'
import math
import struct
import subprocess
import sys

file_path = sys.argv[1]
start_sec = float(sys.argv[2])
max_sec = int(sys.argv[3])
margin = float(sys.argv[4])

cmd = [
    "ffmpeg", "-v", "error",
    "-ss", f"{start_sec:.2f}",
    "-t", str(max_sec),
    "-i", file_path,
    "-af", "highpass=f=280,lowpass=f=3400",
    "-ac", "2",
    "-ar", "16000",
    "-f", "s16le",
    "-"
]

proc = subprocess.Popen(cmd, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL)
raw = proc.stdout.read()
proc.wait()

if not raw or len(raw) < 16000:
    sys.exit(1)

sr = 16000
win_samples = int(sr * 0.25)  # 0.25s windows
win_bytes = win_samples * 4   # 2 channels * 2 bytes
n_wins = len(raw) // win_bytes
if n_wins < 8:
    sys.exit(1)

mids = []
sides = []
zcrs = []

for i in range(n_wins):
    chunk = raw[i * win_bytes:(i + 1) * win_bytes]
    samples = struct.unpack(f"<{win_samples * 2}h", chunk)
    sum_m = 0.0
    sum_s = 0.0
    zc = 0
    prev_sign = 0
    for j in range(0, len(samples), 2):
        l = samples[j] / 32768.0
        r = samples[j + 1] / 32768.0
        m = 0.5 * (l + r)
        s = 0.5 * (l - r)
        sum_m += m * m
        sum_s += s * s
        sign = 1 if m >= 0.0 else -1
        if prev_sign != 0 and sign != prev_sign:
            zc += 1
        prev_sign = sign
    mids.append(math.sqrt(sum_m / win_samples))
    sides.append(math.sqrt(sum_s / win_samples))
    zcrs.append(zc / win_samples)

peak_mid = max(mids) if mids else 0.0
if peak_mid < 0.01:
    print("0.0")
    sys.exit(0)

# Find real audio start (skip leading silence)
audio_start_idx = 0
for i, val in enumerate(mids):
    if val >= peak_mid * 0.06:
        audio_start_idx = i
        break

# Estimate vocal-like score per window:
# Vocal band RMS in center channel weighted by center dominance and vocal ZCR range (0.04..0.28)
scores = []
for i in range(n_wins):
    m = mids[i]
    s = sides[i]
    z = zcrs[i]
    center_ratio = m / (m + s + 1e-6)
    zcr_weight = 1.0 if (0.04 <= z <= 0.28) else 0.45
    scores.append((m / peak_mid) * (0.5 + 0.5 * center_ratio) * zcr_weight)

# Baseline from first 1.5s of audio
base_end = min(n_wins, audio_start_idx + 6)
base_slice = sorted(scores[audio_start_idx:base_end])
baseline = base_slice[len(base_slice) // 2] if base_slice else 0.0

# Threshold: sustained vocal energy well above silence and above intro floor
sorted_scores = sorted(scores[audio_start_idx:])
p75 = sorted_scores[int(len(sorted_scores) * 0.75)] if sorted_scores else 0.35
threshold = max(0.28, min(0.55, max(p75 * 0.72, baseline * 1.45)))

# If track already starts strongly with vocal right after audio_start
if baseline >= max(0.42, p75 * 0.85):
    onset_sec = audio_start_idx * 0.25
else:
    onset_sec = None
    consec = 0
    for i in range(audio_start_idx, n_wins):
        if scores[i] >= threshold:
            consec += 1
            if consec >= 4:  # 1.0s sustained
                onset_sec = (i - 3) * 0.25
                break
        else:
            consec = 0

if onset_sec is None:
    # Instrumental or very long intro: cap safely at 20.0s
    result = 20.0
else:
    result = max(0.0, onset_sec - margin)
    result = min(40.0, result)

# Round to nearest 0.5s
result = round(result * 2.0) / 2.0
print(f"{result:.1f}")
PY;

        $process = new Process([
            'python3',
            '-c',
            $pythonScript,
            $filePath,
            (string)$startOffset,
            (string)self::MAX_ANALYZE_SECONDS,
            (string)self::SAFETY_MARGIN_SECONDS,
        ]);
        $process->setTimeout(20);
        $process->run();

        if (!$process->isSuccessful()) {
            return null;
        }

        $out = trim($process->getOutput());
        if (!is_numeric($out)) {
            return null;
        }

        $seconds = (float)$out;
        return ($seconds >= 0.0 && $seconds <= 120.0) ? round($seconds, 1) : null;
    }
}
