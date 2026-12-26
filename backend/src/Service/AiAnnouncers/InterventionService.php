<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use Doctrine\ORM\EntityManagerInterface;
use App\Entity\Station;
use App\Flysystem\StationFilesystems;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use League\Flysystem\FileAttributes;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/** Orchestrates AI announcer interventions: eligibility, text+voice generation, queue coherence & history. */
final readonly class InterventionService
{
    public function __construct(
        private Store $store,
        private TextGenerator $textGenerator,
        private VoiceGenerator $voiceGenerator,
        private EntityManagerInterface $em,
        private ?StationFilesystems $stationFilesystems = null,
    ) {
    }

    /**
     * Pure eligibility check for automatic intervention before a target track.
     *
     * @param array{
     *     is_live?: bool,
     *     is_recorded_program?: bool,
     *     is_auxiliary?: bool,
     *     active_programs?: list<array{id: int, name: string, is_enabled?: bool}>
     * } $context
     * @return array{eligible: bool, reason: string, announcer: ?array, source: string, program: ?array}
     */
    public function evaluate(array $data, string $timezone, array $context, DateTimeImmutable $now): array
    {
        $automation = $data['automation'] ?? Store::defaultAutomation();
        $ta = $automation['time_announcement'] ?? Store::defaultTimeAnnouncement();

        $frequencyResolved = ScheduleResolver::resolve(
            $timezone,
            $now,
            $context['active_programs'] ?? [],
            $data['schedules'] ?? [],
            $data['program_assignments'] ?? [],
            $data['announcers'] ?? [],
        );
        $frequencyProgramId = (int)($frequencyResolved['program']['id'] ?? 0);
        if ($frequencyProgramId > 0) {
            $frequencySettings = $data['program_settings'][(string)$frequencyProgramId]
                ?? $data['program_settings'][$frequencyProgramId]
                ?? null;
            if (is_array($frequencySettings) && in_array((string)($frequencySettings['interaction_mode'] ?? 'inherit'), ['songs', 'minutes'], true)) {
                $automation['frequency_mode'] = (string)$frequencySettings['interaction_mode'];
                $automation['frequency_value'] = max(1, min(240, (int)($frequencySettings['interaction_value'] ?? 4)));
            }
        }
        $musicEnabled = (bool)($automation['enabled'] ?? false);
        $timeEnabled = (bool)($ta['enabled'] ?? false);
        if (!$musicEnabled && !$timeEnabled) {
            return ['eligible' => false, 'reason' => 'disabled', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false];
        }
        if ($context['is_live'] ?? false) {
            return ['eligible' => false, 'reason' => 'live_broadcast', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false];
        }
        if ($context['is_recorded_program'] ?? false) {
            return ['eligible' => false, 'reason' => 'recorded_program', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false];
        }
        if ($context['is_auxiliary'] ?? false) {
            return ['eligible' => false, 'reason' => 'auxiliary_track', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false];
        }

        $tz = new DateTimeZone($timezone ?: 'UTC');
        $localNow = $now->setTimezone($tz);
        $today = $localNow->format('Y-m-d');
        $runtime = $data['runtime'] ?? [];
        $dailyCount = (($runtime['daily_date'] ?? '') === $today) ? (int)($runtime['daily_count'] ?? 0) : 0;
        if ($dailyCount >= (int)($automation['daily_limit'] ?? 50)) {
            return ['eligible' => false, 'reason' => 'daily_limit', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false];
        }

        $musicDue = false;
        $musicSkipReason = 'disabled';
        if ($musicEnabled) {
            $mode = (string)($automation['frequency_mode'] ?? 'songs');
            $freq = max(1, (int)($automation['frequency_value'] ?? 4));
            if ('songs' === $mode) {
                $songsSince = (int)($runtime['songs_since_last'] ?? 0);
                if (($songsSince + 1) >= $freq) {
                    $musicDue = true;
                } else {
                    $musicSkipReason = 'frequency_songs';
                }
            } else {
                $lastTs = (int)($runtime['last_generated_at'] ?? 0);
                if (0 === $lastTs || ($now->getTimestamp() - $lastTs) >= ($freq * 60)) {
                    $musicDue = true;
                } else {
                    $musicSkipReason = 'frequency_minutes';
                }
            }
        }

        $timeDue = $timeEnabled && self::isTimeAnnouncementDue($ta, $runtime, $localNow, $now->getTimestamp());

        $resolved = ScheduleResolver::resolve(
            $timezone,
            $now,
            $context['active_programs'] ?? [],
            $data['schedules'] ?? [],
            $data['program_assignments'] ?? [],
            $data['announcers'] ?? [],
        );
        if (null === $resolved['announcer']) {
            return ['eligible' => false, 'reason' => 'no_announcer', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false, 'is_shift_intro' => false, 'is_farewell' => false, 'shift' => null];
        }

        $shift = ScheduleResolver::resolveShiftContext(
            $timezone,
            $now,
            $context['active_programs'] ?? [],
            $data['schedules'] ?? [],
            $data['program_assignments'] ?? [],
            $data['announcers'] ?? [],
        );
        $occKey = $shift['occurrence_key'];
        $minsSinceStart = $shift['minutes_since_start'];
        $minsUntilEnd = $shift['minutes_until_end'];

        // Programs inherently open and close with their assigned announcer, regardless of global shift toggles.
        $isProgram = ('program' === $resolved['source']);
        $shiftFarewellEnabled = $isProgram || !isset($automation['shift_farewell_enabled']) || (bool)$automation['shift_farewell_enabled'];
        $shiftIntroEnabled = $isProgram || !isset($automation['shift_intro_enabled']) || (bool)$automation['shift_intro_enabled'];

        $trackDurSec = max(0, (int)round((float)($context['duration'] ?? 0)));
        $trackDurMin = $trackDurSec > 0 ? ($trackDurSec / 60.0) : 3.5;
        $minsLeftAfterTrack = null !== $minsUntilEnd ? ($minsUntilEnd - $trackDurMin) : null;

        $shiftFarewellDue = $shiftFarewellEnabled
            && '' !== $occKey
            && ($runtime['last_farewell_occurrence_key'] ?? '') !== $occKey
            && null !== $minsUntilEnd && $minsUntilEnd >= 0
            && null !== $minsLeftAfterTrack && $minsLeftAfterTrack <= 5.0;

        $shiftIntroDue = !$shiftFarewellDue
            && $shiftIntroEnabled
            && '' !== $occKey
            && ($runtime['last_intro_occurrence_key'] ?? '') !== $occKey
            && (null === $minsSinceStart || ($minsSinceStart >= 0 && $minsSinceStart <= 12))
            && (null === $minsUntilEnd || $minsUntilEnd > 5);

        if (!$musicDue && !$timeDue && !$shiftIntroDue && !$shiftFarewellDue) {
            return ['eligible' => false, 'reason' => $musicEnabled ? $musicSkipReason : 'time_not_due', 'announcer' => null, 'source' => 'none', 'program' => null, 'include_time' => false, 'time_only' => false, 'is_shift_intro' => false, 'is_farewell' => false, 'shift' => $shift];
        }

        $deepseekKey = (string)($data['keys']['deepseek'] ?? '');
        $voiceKey = (string)($data['keys'][$resolved['announcer']['provider']] ?? '');
        if ('' === $deepseekKey || '' === $voiceKey) {
            return ['eligible' => false, 'reason' => 'missing_key', 'announcer' => $resolved['announcer'], 'source' => $resolved['source'], 'program' => $resolved['program'], 'include_time' => false, 'time_only' => false, 'is_shift_intro' => false, 'is_farewell' => false, 'shift' => $shift];
        }

        $combine = (bool)($ta['combine_with_music'] ?? true);
        $includeTime = $timeDue;
        $timeOnly = $timeDue && (!$musicDue && !$shiftIntroDue && !$shiftFarewellDue && !$combine);

        return [
            'eligible' => true,
            'reason' => 'ok',
            'announcer' => $resolved['announcer'],
            'source' => $resolved['source'],
            'program' => $resolved['program'],
            'include_time' => $includeTime,
            'time_only' => $timeOnly,
            'is_shift_intro' => $shiftIntroDue,
            'is_farewell' => $shiftFarewellDue,
            'shift' => $shift,
        ];
    }

    /**
     * Generate an on-demand preview (text + WAV) so the user can listen and approve before enabling automation.
     *
     * @param list<array{id: int, name: string, is_enabled?: bool}> $activePrograms
     * @param array{artist: string, title: string} $nextTrack
     */
    public function generatePreview(
        string $directory,
        string $timezone,
        array $activePrograms,
        array $nextTrack,
        ?DateTimeImmutable $moment = null,
        bool $includeTime = true,
        bool $timeOnly = false,
        ?string $previewPath = null,
        ?Station $station = null,
    ): array {
        $data = $this->store->read($directory);
        $now = $moment ?? new DateTimeImmutable('now', new DateTimeZone($timezone ?: 'UTC'));
        $resolved = ScheduleResolver::resolve(
            $timezone,
            $now,
            $activePrograms,
            $data['schedules'],
            $data['program_assignments'],
            $data['announcers'],
        );
        if (null === $resolved['announcer']) {
            throw new InvalidArgumentException('No announcer is scheduled for this moment.');
        }

        $effectivePreviewProgram = self::resolveActiveProgram(
            is_array($resolved['program'] ?? null) ? $resolved['program'] : null,
            $activePrograms
        );
        $announcer = self::applyProgramSettings($resolved['announcer'], $data, $effectivePreviewProgram);
        $deepseekKey = (string)($data['keys']['deepseek'] ?? '');
        $voiceKey = (string)($data['keys'][$announcer['provider']] ?? '');
        if ('' === $deepseekKey) {
            throw new InvalidArgumentException('Configure the DeepSeek API key before generating a preview.');
        }
        if ('' === $voiceKey) {
            throw new InvalidArgumentException('Configure this voice service before generating a preview.');
        }

        $localNow = $now->setTimezone(new DateTimeZone($timezone ?: 'UTC'));
        $cliveDelay = (int)($data['automation']['clive_delay_seconds'] ?? 4);
        $spokenMoment = $localNow->modify("+{$cliveDelay} seconds");
        $greetingPeriod = self::greetingPeriod($data['automation'], $spokenMoment);
        $targetPath = $previewPath ?? ($directory . '/mcast-ai-samples/preview.wav');
        $result = $this->synthesizeLocked(
            $directory,
            $targetPath,
            $announcer,
            $data['automation'],
            [
                'artist' => $nextTrack['artist'],
                'title' => $nextTrack['title'],
                'program_name' => $resolved['program']['name'] ?? null,
                'station_time' => $spokenMoment->format('H:i'),
                ...self::timeContext($spokenMoment, $announcer),
                ...self::resolveInviteContext($data, $station, $spokenMoment),
                'include_time' => $includeTime,
                'time_only' => $timeOnly,
                'include_name' => (bool)($data['automation']['announce_name_enabled'] ?? true),
                'include_greeting' => (bool)($data['automation']['greeting_enabled'] ?? true),
                'greeting_period' => $greetingPeriod,
                'recent_scripts' => self::recentScripts($data['history'] ?? []),
            ],
            $deepseekKey,
            $voiceKey,
        );

        $bedFile = null;
        $bedFallback = false;
        $bedCfg = Store::normalizeMusicBed(
            is_array($announcer['music_bed'] ?? null) ? $announcer['music_bed'] : []
        );
        if ($bedCfg['enabled'] && '' !== $bedCfg['source_path'] && is_file($targetPath)) {
            $announcerId = (string)$announcer['id'];
            $lastBed = (string)($data['runtime']['last_bed_file'][$announcerId] ?? '');
            $bedSource = $this->resolveBedSource($station, $directory, $bedCfg, $lastBed);

            if (null !== $bedSource) {
                $mixedDuration = AudioChain::mixVoiceOverBed($targetPath, $bedSource['path'], $targetPath, $bedCfg);
                if (null !== $mixedDuration) {
                    $result['duration'] = round((float)$mixedDuration, 2);
                    $bedFile = (string)$bedSource['name'];
                } else {
                    $bedFallback = true;
                }

                if (!empty($bedSource['temp'])) {
                    @unlink((string)$bedSource['path']);
                }
            } else {
                $bedFallback = true;
            }
        }

        $this->store->appendHistory($directory, [
            'id' => bin2hex(random_bytes(8)),
            'created_at' => $now->setTimezone(new DateTimeZone($timezone ?: 'UTC'))->format('Y-m-d H:i:s'),
            'type' => 'preview',
            'announcer_name' => $announcer['name'],
            'source' => $resolved['source'],
            'track' => trim($nextTrack['artist'] . ' - ' . $nextTrack['title'], ' -'),
            'text' => $result['text'],
            'status' => 'ok',
            'error' => null,
            'bed_file' => $bedFile,
            'bed_fallback' => $bedFallback,
            'validation_fallback' => (bool)($result['validation_fallback'] ?? false),
        ]);

        return [
            'announcer' => $announcer,
            'source' => $resolved['source'],
            'program' => $resolved['program'],
            'text' => $result['text'],
            'spoken_text' => $result['spoken_text'],
            'duration' => $result['duration'],
            'bed_file' => $bedFile,
            'bed_fallback' => $bedFallback,
            'has_preview' => true,
        ];
    }

    /**
     * Prepare an automatic intervention ahead of time for an upcoming target track.
     * Never throws on upstream failure — logs error to history and returns null so radio continues without silence.
     *
     * @param array{
     *     target_song_id: string,
     *     artist: string,
     *     title: string,
     *     is_live?: bool,
     *     is_recorded_program?: bool,
     *     is_auxiliary?: bool,
     *     active_programs?: list<array{id: int, name: string, is_enabled?: bool}>
     * } $context
     * @return ?array{id: string, path: string, duration: float, text: string, announcer_name: string, target_song_id: string}
     */
    /**
     * Fast read-only lookup for an already-generated AI speech WAV bound to a target song_id.
     * Safe for the critical Queue path: performs zero HTTP, DeepSeek, TTS, or ffmpeg work.
     */
    public function getReadyPendingForTrack(string $directory, string $targetSongId, ?int $targetQueueId = null): ?array
    {
        if ('' === $targetSongId) {
            return null;
        }
        $pendingMap = $this->readPendingMap($directory);
        foreach ($pendingMap as $existing) {
            if (
                ($existing['target_song_id'] ?? '') !== $targetSongId
                || '' === (string)($existing['path'] ?? '')
                || !is_file((string)$existing['path'])
            ) {
                continue;
            }
            $mode = (string)($existing['effective_mode'] ?? 'separated');
            if ('separated' === $mode) {
                if (null === $targetQueueId || $targetQueueId <= 0) {
                    continue;
                }
                if ((int)($existing['target_queue_id'] ?? 0) !== $targetQueueId) {
                    continue;
                }
            }
            return $existing;
        }
        return null;
    }

    /**
     * Enqueues a lightweight track context for asynchronous preparation by AiAnnouncersPrepareTask.
     * Uses a short-lived queue-file lock (never held across HTTP/TTS/ffmpeg) to prevent lost writes.
     *
     * @param array<string, mixed> $context
     */
    public function enqueuePrepareRequest(string $directory, array $context, int $playTimeTs): void
    {
        $targetSongId = (string)($context['target_song_id'] ?? '');
        $targetQueueId = (int)($context['target_queue_id'] ?? 0);
        if ('' === $targetSongId || $targetQueueId <= 0) {
            return;
        }
        $dir = rtrim($directory, '/');
        $queueFile = $dir . '/mcast-ai-prepare-queue.json';
        $queueLock = @fopen($dir . '/mcast-ai-prepare-queue.lock', 'c');
        if (is_resource($queueLock)) {
            @flock($queueLock, LOCK_EX);
        }
        try {
            $items = is_file($queueFile) ? json_decode((string)@file_get_contents($queueFile), true) : [];
            $items = is_array($items) ? $items : [];

            $now = time();
            $items = array_values(array_filter($items, static fn($it): bool => is_array($it) && (($now - (int)($it['queued_at'] ?? 0)) < 1800)));
            foreach ($items as $it) {
                if ((int)($it['context']['target_queue_id'] ?? 0) === $targetQueueId) {
                    return;
                }
            }
            $items[] = [
                'queued_at' => $now,
                'play_time_ts' => $playTimeTs,
                'context' => $context,
            ];
            if (count($items) > 6) {
                $items = array_slice($items, -6);
            }
            $tmpFile = $queueFile . '.tmp.' . getmypid();
            if (false !== @file_put_contents($tmpFile, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
                @rename($tmpFile, $queueFile);
            }
        } finally {
            if (is_resource($queueLock)) {
                @flock($queueLock, LOCK_UN);
                @fclose($queueLock);
            }
        }
    }

    /**
     * Drains queued AI track preparations under a short-lived queue lock, releases the queue lock
     * BEFORE any HTTP/TTS/ffmpeg work, and prepares tracks under a separate worker lock.
     *
     * @return list<array<string, mixed>> Ready 'separated'-mode interventions to insert into StationQueue.
     */
    public function processPrepareQueue(Station $station, string $timezone): array
    {
        $dir = rtrim($station->getRadioConfigDir(), '/');
        $queueFile = $dir . '/mcast-ai-prepare-queue.json';
        if (!is_file($queueFile)) {
            return [];
        }

        // Separate worker execution lock so only one Sync worker prepares audio per station at a time
        // without ever blocking Queue::enqueuePrepareRequest().
        $workerLock = @fopen($dir . '/mcast-ai-prepare.lock', 'c');
        if (false === $workerLock || !flock($workerLock, LOCK_EX | LOCK_NB)) {
            if (is_resource($workerLock)) {
                fclose($workerLock);
            }
            return [];
        }

        $readySeparated = [];
        try {
            // Short-lived queue-file lock: snapshot pending items WITHOUT deleting the file,
            // then release immediately BEFORE any HTTP/TTS/ffmpeg work.
            $items = [];
            $queueLock = @fopen($dir . '/mcast-ai-prepare-queue.lock', 'c');
            if (is_resource($queueLock)) {
                @flock($queueLock, LOCK_EX);
            }
            try {
                if (is_file($queueFile)) {
                    $decoded = json_decode((string)@file_get_contents($queueFile), true);
                    $items = is_array($decoded) ? $decoded : [];
                }
            } finally {
                if (is_resource($queueLock)) {
                    @flock($queueLock, LOCK_UN);
                    @fclose($queueLock);
                }
            }

            if (empty($items)) {
                return [];
            }

            $tz = new DateTimeZone($timezone ?: 'UTC');
            $now = time();
            foreach ($items as $item) {
                if (!is_array($item) || !is_array($item['context'] ?? null)) {
                    continue;
                }
                $targetSongId = (string)($item['context']['target_song_id'] ?? '');
                $targetQueueId = (int)($item['context']['target_queue_id'] ?? 0);
                if (($now - (int)($item['queued_at'] ?? 0)) > 1800 || $targetQueueId <= 0) {
                    $this->removePrepareQueueItem($dir, $targetQueueId, $targetSongId);
                    continue;
                }
                $playTs = (int)($item['play_time_ts'] ?? $now);
                $moment = (new DateTimeImmutable('@' . $playTs))->setTimezone($tz);
                // If prepareForTrack throws or times out, the item stays in mcast-ai-prepare-queue.json for retry.
                $prepared = $this->prepareForTrack($dir, $timezone, $item['context'], $moment, null, $station);
                $this->removePrepareQueueItem($dir, $targetQueueId, $targetSongId);
                if (
                    is_array($prepared)
                    && ($prepared['effective_mode'] ?? 'separated') !== 'mixed_over_music'
                    && '' !== (string)($prepared['path'] ?? '')
                ) {
                    $prepared['target_song_id'] = $targetSongId;
                    $prepared['target_queue_id'] = $targetQueueId;
                    $readySeparated[] = $prepared;
                }
            }
        } finally {
            flock($workerLock, LOCK_UN);
            fclose($workerLock);
        }

        return $readySeparated;
    }

    private function removePrepareQueueItem(string $dir, int $targetQueueId, string $targetSongId = ''): void
    {
        $queueFile = $dir . '/mcast-ai-prepare-queue.json';
        $queueLock = @fopen($dir . '/mcast-ai-prepare-queue.lock', 'c');
        if (is_resource($queueLock)) {
            @flock($queueLock, LOCK_EX);
        }
        try {
            if (!is_file($queueFile)) {
                return;
            }
            $decoded = json_decode((string)@file_get_contents($queueFile), true);
            $items = is_array($decoded) ? $decoded : [];
            $now = time();
            $remaining = array_values(array_filter(
                $items,
                static function ($it) use ($now, $targetQueueId, $targetSongId): bool {
                    if (!is_array($it) || (($now - (int)($it['queued_at'] ?? 0)) >= 1800)) {
                        return false;
                    }
                    $qId = (int)($it['context']['target_queue_id'] ?? 0);
                    if ($targetQueueId > 0) {
                        return $qId !== $targetQueueId;
                    }
                    return (string)($it['context']['target_song_id'] ?? '') !== $targetSongId;
                }
            ));
            if (empty($remaining)) {
                @unlink($queueFile);
            } else {
                $tmpFile = $queueFile . '.tmp.' . getmypid();
                if (false !== @file_put_contents($tmpFile, json_encode($remaining, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))) {
                    @rename($tmpFile, $queueFile);
                }
            }
        } finally {
            if (is_resource($queueLock)) {
                @flock($queueLock, LOCK_UN);
                @fclose($queueLock);
            }
        }
    }

    public function prepareForTrack(
        string $directory,
        string $timezone,
        array $context,
        ?DateTimeImmutable $now = null,
        ?callable $isVersionStillValid = null,
        ?Station $station = null,
    ): ?array {
        $moment = $now ?? new DateTimeImmutable('now', new DateTimeZone($timezone ?: 'UTC'));

        try {
        $this->pruneOldAudioFiles($directory);
        $targetSongId = (string)($context['target_song_id'] ?? '');
        $targetQueueId = isset($context['target_queue_id']) ? (int)$context['target_queue_id'] : null;
        $queueVersion = (string)($context['queue_version'] ?? '');
        if ('' === $targetSongId) {
            return null;
        }

        // Deduplication: for separated mode with target_queue_id, deduplicate strictly by occurrence (target_queue_id)
        // so two occurrences of the same song_id do not collide; preserve mixed_over_music behavior.
        $pendingMap = $this->readPendingMap($directory);
        foreach ($pendingMap as $existing) {
            if (!is_file((string)($existing['path'] ?? ''))) {
                continue;
            }
            $existingMode = (string)($existing['effective_mode'] ?? 'separated');
            if ('separated' === $existingMode && null !== $targetQueueId && $targetQueueId > 0) {
                if ((int)($existing['target_queue_id'] ?? 0) === $targetQueueId) {
                    return null;
                }
                continue;
            }
            if (($existing['target_song_id'] ?? '') === $targetSongId) {
                return null;
            }
        }

        $data = $this->store->read($directory);

        // If this track is a listener song request, handle personalized request announcement exclusively
        // (avoiding any duplicate automatic announcement on the same requested track).
        $requestId = isset($context['request_id']) ? (int)$context['request_id'] : 0;
        if ($requestId > 0) {
            return $this->prepareForRequestTrack(
                $directory,
                $timezone,
                $data,
                $context,
                $requestId,
                $moment,
                $pendingMap,
                $isVersionStillValid
            );
        }

        $eval = $this->evaluate($data, $timezone, $context, $moment);
        if (!$eval['eligible']) {
            if ('frequency_songs' === $eval['reason']) {
                // Deduplicate song counting so queue rebuilds never double-count the same song_id.
                $recentCounted = is_array($data['runtime']['recent_counted_song_ids'] ?? null)
                    ? $data['runtime']['recent_counted_song_ids']
                    : [];
                if (!in_array($targetSongId, $recentCounted, true)) {
                    $songsSince = (int)($data['runtime']['songs_since_last'] ?? 0);
                    $recentCounted[] = $targetSongId;
                    if (count($recentCounted) > 12) {
                        $recentCounted = array_slice($recentCounted, -12);
                    }
                    $this->store->updateRuntime($directory, [
                        'songs_since_last' => $songsSince + 1,
                        'recent_counted_song_ids' => $recentCounted,
                    ]);
                }
            }
            return null;
        }

        $effectiveProgramForSettings = self::resolveActiveProgram(
            is_array($eval['program'] ?? null) ? $eval['program'] : null,
            is_array($context['active_programs'] ?? null) ? $context['active_programs'] : []
        );
        $announcer = self::applyProgramSettings($eval['announcer'], $data, $effectiveProgramForSettings);
        $id = bin2hex(random_bytes(8));
        $targetPath = $directory . '/mcast-ai-interventions/' . $id . '.wav';
        $tz = new DateTimeZone($timezone ?: 'UTC');
        $localNow = $moment->setTimezone($tz);
        $cliveDelay = (int)($data['automation']['clive_delay_seconds'] ?? 4);
        $spokenMoment = $localNow->modify("+{$cliveDelay} seconds");
        $greetingPeriod = self::greetingPeriod($data['automation'], $spokenMoment);
        $today = $localNow->format('Y-m-d');
        $prevDaily = (($data['runtime']['daily_date'] ?? '') === $today) ? (int)($data['runtime']['daily_count'] ?? 0) : 0;
        $trackLabel = trim(($context['artist'] ?? '') . ' - ' . ($context['title'] ?? ''), ' -');

        $runtime = $data['runtime'] ?? [];
        $announcerChanged = ((string)($runtime['last_played_announcer_id'] ?? '') !== $announcer['id']);
        $nameEnabled = (bool)($data['automation']['announce_name_enabled'] ?? true);
        $nameEvery = max(1, (int)($data['automation']['announce_name_every'] ?? 3));
        $includeName = $nameEnabled && ($announcerChanged || ((int)($runtime['played_since_name'] ?? 0) + 1) >= $nameEvery);

        $greetEnabled = (bool)($data['automation']['greeting_enabled'] ?? true);
        $greetEvery = max(1, (int)($data['automation']['greeting_every'] ?? 3));
        $includeGreeting = $greetEnabled && ($announcerChanged || ((int)($runtime['played_since_greeting'] ?? 0) + 1) >= $greetEvery);

        $shift = is_array($eval['shift'] ?? null) ? $eval['shift'] : [];
        $occurrenceKey = (string)($shift['occurrence_key'] ?? '');
        $isShiftIntro = (bool)($eval['is_shift_intro'] ?? false);
        $isFarewell = (bool)($eval['is_farewell'] ?? false);

        // Deduplicate pending shift intro/farewell for the same occurrence.
        // If a pending intro/farewell belongs to a DIFFERENT track (e.g. queue changed at program start),
        // discard the orphan so the actual first/last track of the program still gets its intro/farewell.
        if ('' !== $occurrenceKey && ($isShiftIntro || $isFarewell)) {
            $orphansRemoved = false;
            foreach ($pendingMap as $existKey => $existing) {
                if (
                    ($existing['occurrence_key'] ?? '') === $occurrenceKey
                    && (
                        ($isShiftIntro && ($existing['is_shift_intro'] ?? false))
                        || ($isFarewell && ($existing['is_farewell'] ?? false))
                    )
                ) {
                    $oldPath = (string)($existing['path'] ?? '');
                    if ('' !== $oldPath && is_file($oldPath)) {
                        // A valid pending intervention for this same occurrence_key is already
                        // queued on an earlier track; never unlink it while building later tracks.
                        return null;
                    }
                    unset($pendingMap[$existKey]);
                    $orphansRemoved = true;
                }
            }
            if ($orphansRemoved) {
                $this->store->updateRuntime($directory, ['pending_interventions' => $pendingMap]);
            }
        }

        $nextAnnouncerName = is_string($shift['next_announcer_name'] ?? null) ? $shift['next_announcer_name'] : null;
        $announceReturn = !isset($data['automation']['shift_farewell_announce_return']) || (bool)$data['automation']['shift_farewell_announce_return'];
        $nextReturnText = ($isFarewell && $announceReturn)
            ? ScheduleResolver::formatReturnNatural($shift['next_return'] ?? null, (string)($announcer['language'] ?? 'pt-BR'))
            : '';

        if ($isShiftIntro) {
            $includeName = true;
            $includeGreeting = true;
        }

        $hubItem = (!$isShiftIntro && !$isFarewell && !($eval['time_only'] ?? false))
            ? $this->resolveContentHubSnippet($directory, $data, $context, $localNow, $announcer, $station)
            : null;
        $chatOnAir = (!$isShiftIntro && !$isFarewell && !($eval['time_only'] ?? false))
            ? (new \App\Service\PublicChat\PublicChatStore())->consumeNextOnAirMessage($directory)
            : null;
        } catch (Throwable $e) {
            // Upstream/state failures must never abort the AutoDJ queue build.
            error_log('MCast AI intervention preparation failed before generation: ' . $e->getMessage());

            return null;
        }

        try {
            $activeProgram = self::resolveActiveProgram($eval['program'] ?? null, $context['active_programs'] ?? []);
            $activeProgramName = trim((string)($activeProgram['name'] ?? ''));
            $includeProgramName = (
                '' !== $activeProgramName
                && (
                    $isShiftIntro
                    || $isFarewell
                    || (
                        (!isset($data['automation']['program_mention_enabled']) || (bool)$data['automation']['program_mention_enabled'])
                        && ($spokenMoment->getTimestamp() - (int)($data['runtime']['last_program_mention_ts'] ?? 0))
                            >= intdiv(3600, max(1, min(12, (int)($data['automation']['program_mentions_per_hour'] ?? 3))))
                    )
                )
            );
            $activeSched = is_array($activeProgram['schedules'][0] ?? null) ? $activeProgram['schedules'][0] : [];
            $programStartTime = $eval['shift']['program_start_time'] ?? ($activeSched['start_time'] ?? null);
            $programEndTime = $eval['shift']['program_end_time'] ?? ($activeSched['end_time'] ?? null);

            $interactionType = $isShiftIntro
                ? 'shift_intro'
                : ($isFarewell
                    ? 'shift_farewell'
                    : (($eval['time_only'] ?? false)
                        ? 'time'
                        : (is_array($chatOnAir)
                            ? 'chat'
                            : (is_array($hubItem) && !empty($hubItem['module']) ? (string)$hubItem['module'] : 'music'))));
            $requestedMode = self::resolveRequestedDeliveryMode($data['automation'], $interactionType);
            $resolvedLength = self::resolveSpeechLength($announcer, is_array($data['runtime'] ?? null) ? $data['runtime'] : []);
            $useBed = self::shouldUseMusicBed($announcer, $resolvedLength);
            $deliveryOverride = null;
            $bedFileUsed = null;
            $bedFallback = false;
            if ($useBed && !($eval['time_only'] ?? false)) {
                $requestedMode = 'separated';
                $deliveryOverride = 'music_bed';
            }
            $emotionalAngle = self::EMOTIONAL_ANGLES[array_rand(self::EMOTIONAL_ANGLES)];
            $inviteContext = (!$isShiftIntro && !$isFarewell && !($eval['time_only'] ?? false))
                ? self::resolveInviteContext($data, $station, $moment)
                : [];

            $dialogueSecondary = null;
            $bedAnnouncer = $announcer;
            if (
                !$isShiftIntro
                && !$isFarewell
                && !($eval['time_only'] ?? false)
                && null === $hubItem
                && !is_array($chatOnAir)
                && 0 === $requestId
            ) {
                $dialogueProgramId = (int)($eval['program']['id'] ?? 0);
                $dialogueSettings = $dialogueProgramId > 0
                    ? ($data['program_settings'][(string)$dialogueProgramId] ?? $data['program_settings'][$dialogueProgramId] ?? null)
                    : null;
                $secondId = is_array($dialogueSettings) ? trim((string)($dialogueSettings['second_announcer_id'] ?? '')) : '';
                if ('' !== $secondId && $secondId !== (string)$announcer['id'] && isset($data['announcers'][$secondId])) {
                    $counter = (int)($data['runtime']['dialogue_break_counter'] ?? 0) + 1;
                    $this->store->updateRuntime($directory, ['dialogue_break_counter' => $counter]);
                    $every = max(1, min(20, (int)($dialogueSettings['dialogue_every'] ?? 4)));
                    if (0 === ($counter % $every)) {
                        $dialogueSecondary = $data['announcers'][$secondId];
                    }
                }
            }

            $cachedTopOfHour = null;
            $timeAnnouncement = $data['automation']['time_announcement'] ?? Store::defaultTimeAnnouncement();
            if (
                ($eval['time_only'] ?? false)
                && !empty($timeAnnouncement['overlay_enabled'])
                && 'top_of_hour' === (string)($timeAnnouncement['mode'] ?? 'top_of_hour')
            ) {
                $cachedTopOfHour = $this->loadCachedTopOfHourOverlay($directory, $localNow);
            }

            if (null !== $cachedTopOfHour) {
                if (!@copy((string)$cachedTopOfHour['path'], $targetPath)) {
                    throw new RuntimeException('Could not use the cached top-of-hour audio.');
                }
                @chmod($targetPath, 0600);
                $result = [
                    'text' => (string)($cachedTopOfHour['text'] ?? ''),
                    'spoken_text' => (string)($cachedTopOfHour['text'] ?? ''),
                    'duration' => (float)($cachedTopOfHour['duration'] ?? 0.0),
                ];
                $this->store->updateRuntime($directory, [
                    'last_top_of_hour_key' => (string)($cachedTopOfHour['hour_key'] ?? ''),
                    'last_time_announcement_at' => $moment->getTimestamp(),
                ]);
            } else {
                $dialogueResult = null;
                if (null !== $dialogueSecondary && '' !== (string)($data['keys'][$dialogueSecondary['provider']] ?? '')) {
                    try {
                        $dialogueResult = $this->synthesizeDialogueLocked(
                            $directory,
                            $targetPath,
                            $announcer,
                            $dialogueSecondary,
                            $data['automation'],
                            [
                                'artist' => (string)($context['artist'] ?? ''),
                                'title' => (string)($context['title'] ?? ''),
                                'previous_artist' => (string)($context['previous_artist'] ?? ''),
                                'previous_title' => (string)($context['previous_title'] ?? ''),
                                'program_name' => $activeProgramName ?: null,
                                'station_time' => $spokenMoment->format('H:i'),
                                'delivery_mode' => $requestedMode,
                                'resolved_speech_length' => 'short',
                                'recent_scripts' => self::recentScripts($data['history'] ?? []),
                            ],
                            (string)$data['keys']['deepseek'],
                            (string)$data['keys'][$announcer['provider']],
                            (string)$data['keys'][$dialogueSecondary['provider']],
                        );
                    } catch (Throwable $e) {
                        error_log('MCast two-announcer dialogue failed; using primary announcer: ' . $e->getMessage());
                    }
                    if (null !== $dialogueResult && self::hasMusicBed($announcer)) {
                        // The program's bed is applied to the announcer profile before this
                        // point; a short dialogue still uses it instead of skipping the bed.
                        $bedAnnouncer = $announcer;
                        $useBed = true;
                        $requestedMode = 'separated';
                        $deliveryOverride = 'music_bed';
                    }
                }
                $result = $dialogueResult ?? $this->synthesizeLocked(
                $directory,
                $targetPath,
                $announcer,
                $data['automation'],
                [
                    'artist' => (string)($context['artist'] ?? ''),
                    'title' => (string)($context['title'] ?? ''),
                    'previous_artist' => (!isset($data['automation']['backsell_enabled']) || (bool)$data['automation']['backsell_enabled'])
                        ? (string)($context['previous_artist'] ?? '')
                        : '',
                    'previous_title' => (!isset($data['automation']['backsell_enabled']) || (bool)$data['automation']['backsell_enabled'])
                        ? (string)($context['previous_title'] ?? '')
                        : '',
                    'weekday_name' => (!isset($data['automation']['weekday_awareness_enabled']) || (bool)$data['automation']['weekday_awareness_enabled'])
                        ? self::weekdayName((int)$spokenMoment->format('N'), (string)($announcer['language'] ?? 'pt-BR'))
                        : '',
                    'short_break' => 'auto' === $resolvedLength
                        && (!$isShiftIntro && !$isFarewell && null === $hubItem && !($eval['time_only'] ?? false))
                        && (!isset($data['automation']['vary_length_enabled']) || (bool)$data['automation']['vary_length_enabled'])
                        && (random_int(1, 100) <= 35),
                    'resolved_speech_length' => $resolvedLength,
                    'emotional_angle' => $emotionalAngle,
                    'intro_ramp_seconds' => (!isset($data['automation']['respect_intro_ramp_enabled']) || (bool)$data['automation']['respect_intro_ramp_enabled'])
                        && isset($context['intro_seconds']) && (float)$context['intro_seconds'] >= 4.0
                        ? max(3, (int)floor((float)$context['intro_seconds'] - (float)($data['automation']['mix_delay_seconds'] ?? 0) - 1.0))
                        : null,
                    'minimal_phrasing' => !isset($data['automation']['natural_minimal_phrasing_enabled']) || (bool)$data['automation']['natural_minimal_phrasing_enabled'],
                    'title_hook' => (!$isShiftIntro && !$isFarewell && null === $hubItem && !($eval['time_only'] ?? false))
                        && '' !== trim((string)($context['title'] ?? ''))
                        && (!isset($data['automation']['title_hook_enabled']) || (bool)$data['automation']['title_hook_enabled'])
                        && (random_int(1, 100) <= 38),
                    'program_name' => '' !== $activeProgramName ? $activeProgramName : null,
                    'include_program_name' => $includeProgramName,
                    'program_start_time' => $programStartTime,
                    'program_end_time' => $programEndTime,
                    'station_time' => $spokenMoment->format('H:i'),
                    ...self::timeContext($spokenMoment, $announcer),
                    ...$inviteContext,
                    'include_time' => $eval['include_time'],
                    'time_only' => $eval['time_only'],
                    'include_name' => $includeName,
                    'include_greeting' => $includeGreeting,
                    'greeting_period' => $greetingPeriod,
                    'is_shift_intro' => $isShiftIntro,
                    'is_program_shift' => ('program' === ($eval['source'] ?? '')),
                    'include_lunch_greeting' => $isShiftIntro
                        && (!isset($data['automation']['lunch_greeting_enabled']) || (bool)$data['automation']['lunch_greeting_enabled'])
                        && ($spokenMoment->format('H:i') >= (string)($data['automation']['lunch_greeting_start'] ?? '11:30'))
                        && ($spokenMoment->format('H:i') <= (string)($data['automation']['lunch_greeting_end'] ?? '13:30')),
                    'is_farewell' => $isFarewell,
                    'announcer_stays_on_air' => $isFarewell && ('program' === ($eval['source'] ?? '')) && (function () use ($timezone, $shift, $data, $announcer): bool {
                        $endTs = (int)($shift['slot_end_ts'] ?? 0);
                        if ($endTs <= 0) {
                            return false;
                        }
                        $afterEnd = (new DateTimeImmutable('@' . ($endTs + 120)))->setTimezone(new DateTimeZone($timezone ?: 'UTC'));
                        $nextRes = ScheduleResolver::resolve(
                            $timezone,
                            $afterEnd,
                            [],
                            $data['schedules'] ?? [],
                            $data['program_assignments'] ?? [],
                            $data['announcers'] ?? [],
                        );
                        return is_array($nextRes['announcer'] ?? null)
                            && (string)($nextRes['announcer']['id'] ?? '') === (string)($announcer['id'] ?? '');
                    })(),
                    'next_announcer_name' => $nextAnnouncerName,
                    'next_return_text' => $nextReturnText,
                    'content_hub_item' => $hubItem,
                    'chat_on_air_message' => is_array($chatOnAir)
                        ? ['author' => (string)($chatOnAir['author'] ?? ''), 'text' => (string)($chatOnAir['text'] ?? '')]
                        : null,
                    // Per-interaction delivery mode (global + type override), so the
                    // prompt never claims the song is already playing in separated mode.
                    'delivery_mode' => $requestedMode,
                    'recent_scripts' => self::recentScripts($data['history'] ?? []),
                ],
                (string)$data['keys']['deepseek'],
                (string)$data['keys'][$announcer['provider']],
                'mixed_over_music' === $requestedMode ? self::mixedVoiceCompensationDb($data['automation']) : 0.0,
                );
            }

            // Guard against queue mutations that occurred while the AI was generating.
            if (null !== $isVersionStillValid && !$isVersionStillValid()) {
                if (is_file($targetPath)) {
                    @unlink($targetPath);
                }
                $this->store->appendHistory($directory, [
                    'id' => $id,
                    'created_at' => $localNow->format('Y-m-d H:i:s'),
                    'created_ts' => $localNow->getTimestamp(),
                    'type' => 'auto',
                    'announcer_name' => $announcer['name'],
                    'source' => 'queue_changed_during_generation',
                    'track' => $trackLabel,
                    'text' => $result['text'],
                    'status' => 'discarded',
                    'error' => 'Queue changed while generating; obsolete audio discarded.',
                ]);
                $this->restoreChatOnAir($directory, $chatOnAir);

                return null;
            }

            if (!empty($inviteContext['invite_due'])) {
                $this->store->updateRuntime($directory, ['last_invite_at' => $moment->getTimestamp()]);
            }

            $ta = $data['automation']['time_announcement'] ?? Store::defaultTimeAnnouncement();
            $mixDelaySeconds = round(max(0.0, min(30.0, (float)($data['automation']['mix_delay_seconds'] ?? 1.0))), 2);
            $respectIntro = !isset($data['automation']['respect_intro_ramp_enabled']) || (bool)$data['automation']['respect_intro_ramp_enabled'];
            $mixDecision = self::resolveDeliveryMode(
                $requestedMode,
                $respectIntro && isset($context['intro_seconds']) && is_numeric($context['intro_seconds']) ? (float)$context['intro_seconds'] : null,
                (float)$result['duration'],
                false,
                $mixDelaySeconds
            );

            // If voice didn't fit in track intro and fell back to separated, automatically use Music Bed when configured
            if (!$useBed && 'intro_shorter_than_voice' === ($mixDecision['fallback_reason'] ?? '') && self::hasMusicBed($bedAnnouncer)) {
                $useBed = true;
            }

            if ($useBed && is_file($targetPath)) {
                $bedCfg = Store::normalizeMusicBed(
                    is_array($bedAnnouncer['music_bed'] ?? null) ? $bedAnnouncer['music_bed'] : []
                );
                $aid = (string)($bedAnnouncer['id'] ?? '');
                $lastBed = (string)($data['runtime']['last_bed_file'][$aid] ?? '');
                $bedSource = $this->resolveBedSource($station, $directory, $bedCfg, $lastBed);

                if (null !== $bedSource) {
                    $mixedDuration = AudioChain::mixVoiceOverBed(
                        $targetPath,
                        $bedSource['path'],
                        $targetPath,
                        $bedCfg
                    );

                    if (null !== $mixedDuration) {
                        $result['duration'] = round((float)$mixedDuration, 2);
                        $bedFileUsed = (string)$bedSource['name'];
                        $lastBedMap = is_array($data['runtime']['last_bed_file'] ?? null) ? $data['runtime']['last_bed_file'] : [];
                        $lastBedMap[$aid] = $bedFileUsed;
                        $this->store->updateRuntime($directory, ['last_bed_file' => $lastBedMap]);
                    } else {
                        $bedFallback = true;
                    }

                    if (!empty($bedSource['temp'])) {
                        @unlink((string)$bedSource['path']);
                    }
                } else {
                    $bedFallback = true;
                }
            }

            if ('auto' !== $resolvedLength) {
                $aid = (string)($announcer['id'] ?? '');
                $counters = is_array($data['runtime']['announcer_speech_counters'] ?? null) ? $data['runtime']['announcer_speech_counters'] : [];
                $counters[$aid][$resolvedLength] = (int)($counters[$aid][$resolvedLength] ?? 0) + 1;
                $recentLens = is_array($data['runtime']['announcer_recent_lengths'] ?? null) ? $data['runtime']['announcer_recent_lengths'] : [];
                $list = is_array($recentLens[$aid] ?? null) ? $recentLens[$aid] : [];
                $list[] = $resolvedLength;
                $recentLens[$aid] = array_slice($list, -5);
                $this->store->updateRuntime($directory, [
                    'announcer_speech_counters' => $counters,
                    'announcer_recent_lengths' => $recentLens,
                ]);
            }

            $duckGain = round(max(0.05, min(0.50, ((int)($data['automation']['mix_duck_percent'] ?? 20)) / 100.0)), 2);

            $backsellActive = !$isShiftIntro
                && !$isFarewell
                && !($eval['time_only'] ?? false)
                && (!isset($data['automation']['backsell_enabled']) || (bool)$data['automation']['backsell_enabled']);

            $record = [
                'id' => $id,
                'path' => $targetPath,
                'duration' => $result['duration'],
                'text' => $result['text'],
                'announcer_id' => $announcer['id'],
                'announcer_name' => $announcer['name'],
                'target_queue_id' => $targetQueueId,
                'target_song_id' => $targetSongId,
                'expected_prev_song_id' => ($backsellActive && '' !== trim((string)($context['previous_artist'] ?? '')))
                    ? (string)($context['previous_song_id'] ?? '')
                    : '',
                'queue_version' => $queueVersion,
                'requested_mode' => $requestedMode,
                'effective_mode' => $mixDecision['effective_mode'],
                'fallback_reason' => $mixDecision['fallback_reason'],
                'duck_gain' => $duckGain,
                'mix_delay_seconds' => $mixDelaySeconds,
                'speech_length' => $resolvedLength,
                'delivery_override' => $deliveryOverride,
                'bed_file' => $bedFileUsed,
                'bed_fallback' => $bedFallback,
                'validation_fallback' => (bool)($result['validation_fallback'] ?? false),
                'include_time' => $eval['include_time'],
                'include_name' => $includeName,
                'include_greeting' => $includeGreeting,
                'is_shift_intro' => $isShiftIntro,
                'is_farewell' => $isFarewell,
                'content_module' => is_array($hubItem) ? (string)($hubItem['module'] ?? '') : '',
                'occurrence_key' => $occurrenceKey,
                'slot_end_ts' => $shift['slot_end_ts'] ?? null,
                'greeting_period' => $greetingPeriod,
                'chat_on_air' => is_array($chatOnAir)
                    ? [
                        'author' => (string)($chatOnAir['author'] ?? ''),
                        'text' => (string)($chatOnAir['text'] ?? ''),
                        'queued_at' => (int)($chatOnAir['queued_at'] ?? $moment->getTimestamp()),
                    ]
                    : null,
                'expected_play_ts' => $moment->getTimestamp(),
                'tolerance_seconds' => (int)($ta['tolerance_seconds'] ?? 120),
            ];
            $this->putPending($directory, $record);

            // Note: last_time_announced_at, last_played_announcer_id and last_farewell_announcer_id
            // are updated ONLY in verifyOrDiscard() once playback is actually confirmed.
            // Counters are computed from the FRESH runtime inside Store::appendHistory's lock to
            // avoid lost updates when two generations overlap.
            $runtimePatch = static function (array $runtime) use (
                $today,
                $hubItem,
                $moment,
                $includeProgramName,
                $spokenMoment
            ): array {
                $prevDaily = (($runtime['daily_date'] ?? '') === $today) ? (int)($runtime['daily_count'] ?? 0) : 0;
                $prevGen = (($runtime['daily_date'] ?? '') === $today) ? (int)($runtime['daily_generated'] ?? 0) : 0;

                $moduleLastUsed = is_array($runtime['module_last_used'] ?? null) ? $runtime['module_last_used'] : [];
                if (is_array($hubItem) && !empty($hubItem['module'])) {
                    $moduleLastUsed[(string)$hubItem['module']] = $moment->getTimestamp();
                }

                $patch = [
                    'songs_since_last' => 0,
                    'last_generated_at' => $moment->getTimestamp(),
                    'daily_date' => $today,
                    'daily_count' => $prevDaily + 1,
                    'daily_generated' => $prevGen + 1,
                    'module_last_used' => $moduleLastUsed,
                ];

                if (is_array($hubItem) && ($hubItem['module'] ?? '') === 'news') {
                    $patch['last_news_source'] = (string)($hubItem['source_key'] ?? '');
                }

                if (is_array($hubItem) && !empty($hubItem['source_url'])) {
                    $usedMap = is_array($runtime['used_content_urls'] ?? null) ? $runtime['used_content_urls'] : [];
                    $cutoff7d = time() - (168 * 3600);
                    $usedMap = array_filter($usedMap, static fn(mixed $ts): bool => (int)$ts >= $cutoff7d);
                    $normUrl = NewsService::normalizeUrl((string)$hubItem['source_url']);
                    if ('' !== $normUrl) {
                        $usedMap[$normUrl] = time();
                    }
                    $usedMap[(string)$hubItem['source_url']] = time();
                    $patch['used_content_urls'] = $usedMap;
                }

                if (is_array($hubItem) && ($hubItem['module'] ?? '') === 'news' && !empty($hubItem['fingerprint'])) {
                    $fpMap = is_array($runtime['used_news_fingerprints'] ?? null) ? $runtime['used_news_fingerprints'] : [];
                    $cutoffFp = time() - (168 * 3600);
                    $fpMap = array_filter($fpMap, static fn(mixed $ts): bool => (int)$ts >= $cutoffFp);
                    $fpMap[(string)$hubItem['fingerprint']] = time();
                    $patch['used_news_fingerprints'] = $fpMap;
                }

                if ($includeProgramName) {
                    $patch['last_program_mention_ts'] = $spokenMoment->getTimestamp();
                }

                return $patch;
            };

            $prevTrackLabel = trim(
                ((string)($context['previous_artist'] ?? '')) . ' - ' . ((string)($context['previous_title'] ?? '')),
                ' -'
            );
            $this->store->appendHistory($directory, [
                'id' => $id,
                'created_at' => $localNow->format('Y-m-d H:i:s'),
                'created_ts' => $localNow->getTimestamp(),
                'scheduled_at' => $spokenMoment->format('Y-m-d H:i:s'),
                'played_at' => null,
                'type' => $eval['time_only'] ? 'time' : 'auto',
                'interaction_type' => $interactionType,
                'announcer_name' => $announcer['name'],
                'source' => $eval['source'],
                'decision_reason' => (string)($eval['reason'] ?? $eval['source'] ?? ''),
                'program_name' => '' !== $activeProgramName ? $activeProgramName : null,
                'included_program_name' => $includeProgramName,
                'content_module' => is_array($hubItem) ? (string)($hubItem['module'] ?? '') : '',
                'content_source' => is_array($hubItem) ? (string)($hubItem['source_name'] ?? '') : '',
                'content_url' => is_array($hubItem) ? (string)($hubItem['source_url'] ?? '') : '',
                'content_summary' => is_array($chatOnAir)
                    ? ('Chat (' . (string)($chatOnAir['author'] ?? '') . '): ' . (string)($chatOnAir['text'] ?? ''))
                    : (is_array($hubItem) ? (string)($hubItem['summary'] ?? '') : ''),
                'requested_mode' => $requestedMode,
                'effective_mode' => $mixDecision['effective_mode'],
                'fallback_reason' => $mixDecision['fallback_reason'],
                'speech_length' => $resolvedLength,
                'delivery_override' => $deliveryOverride,
                'bed_file' => $bedFileUsed,
                'bed_fallback' => $bedFallback,
                'validation_fallback' => (bool)($result['validation_fallback'] ?? false),
                'prev_track' => $prevTrackLabel,
                'track' => $trackLabel,
                'duration' => round((float)($result['duration'] ?? 0.0), 1),
                'text' => $result['text'],
                'spoken_text' => (string)($result['spoken_text'] ?? $result['text'] ?? ''),
                'status' => 'queued',
                'error' => null,
            ], $runtimePatch);

            if (($mixDecision['effective_mode'] ?? 'separated') === 'separated') {
                $this->rememberInterventionMeta($directory, [
                    'id' => $id,
                    'file' => $targetPath,
                    'announcer_name' => (string)($announcer['name'] ?? ''),
                    'text' => (string)($result['text'] ?? ''),
                ]);
            }

            return $record;
        } catch (Throwable $e) {
            $this->store->appendHistory($directory, [
                'id' => $id,
                'created_at' => $localNow->format('Y-m-d H:i:s'),
                'created_ts' => $localNow->getTimestamp(),
                'type' => 'auto',
                'announcer_name' => $announcer['name'],
                'source' => $eval['source'],
                'track' => $trackLabel,
                'text' => '',
                'status' => 'error',
                'error' => $e->getMessage(),
            ]);
            $this->restoreChatOnAir($directory, $chatOnAir);

            return null;
        }
    }

    private function restoreChatOnAir(string $directory, mixed $chatOnAir): void
    {
        if (!is_array($chatOnAir)) {
            return;
        }

        try {
            (new \App\Service\PublicChat\PublicChatStore())->restoreOnAirMessage($directory, $chatOnAir);
        } catch (Throwable) {
            // Restoring a chat message must never break the queue build.
        }
    }

    /**
     * @return array{invite_due?: bool, invite_chat?: bool, invite_site_domain?: string, invite_site_url?: string}
     */
    private static function resolveInviteContext(array $data, ?Station $station, DateTimeInterface $moment): array
    {
        $automation = $data['automation'] ?? [];
        if (empty($automation['invite_chat_enabled'])) {
            return [];
        }

        $cooldown = max(0, (int)($automation['invite_cooldown_minutes'] ?? 60));
        $lastInvite = (int)($data['runtime']['last_invite_at'] ?? 0);
        if ($cooldown > 0 && $lastInvite > 0 && $moment->getTimestamp() < ($lastInvite + ($cooldown * 60))) {
            return [];
        }

        $chatAvailable = false;
        if (null !== $station) {
            $cfg = $station->backend_config;
            if ($cfg->public_chat_enabled) {
                $schedule = (new \App\Service\PublicChat\ChatAiService())->isChatOpenNow(
                    $cfg,
                    $station->getTimezoneObject(),
                    DateTimeImmutable::createFromInterface($moment)
                );
                $chatAvailable = (bool)($schedule['open'] ?? false);
            }
        }

        $siteUrl = trim((string)($automation['invite_site_url'] ?? ''));
        if ('' === $siteUrl && null !== $station) {
            $siteUrl = trim((string)$station->url);
        }
        if ('' !== $siteUrl && !preg_match('#^https?://#i', $siteUrl)) {
            $siteUrl = 'https://' . $siteUrl;
        }
        $domain = '';
        if ('' !== $siteUrl) {
            $host = parse_url($siteUrl, PHP_URL_HOST);
            if (is_string($host) && '' !== $host) {
                $domain = $host;
            }
        }

        if (!$chatAvailable && '' === $domain) {
            return [];
        }

        return [
            'invite_due' => true,
            'invite_chat' => $chatAvailable,
            'invite_site_domain' => $domain,
            'invite_site_url' => $siteUrl,
        ];
    }

    /**
     * Prepare a personalized listener song-request announcement (with optional dedication).
     * Never throws — returns null on any failure so the requested song always plays normally.
     */
    private function prepareForRequestTrack(
        string $directory,
        string $timezone,
        array $data,
        array $context,
        int $requestId,
        DateTimeImmutable $moment,
        array $pendingMap,
        ?callable $isVersionStillValid = null,
    ): ?array {
        $automation = $data['automation'] ?? Store::defaultAutomation();
        if (!(bool)($automation['request_announcements_enabled'] ?? true)) {
            return null;
        }
        if (($context['is_live'] ?? false) || ($context['is_recorded_program'] ?? false)) {
            return null;
        }

        $reqMeta = $data['request_meta'][(string)$requestId] ?? null;
        $modStatus = is_array($reqMeta) ? (string)($reqMeta['moderation_status'] ?? '') : '';
        $isGenericFallback = ('generic_no_names' === $modStatus);
        if (
            !is_array($reqMeta)
            || (!$isGenericFallback && (!($reqMeta['announce_enabled'] ?? false) || 'approved' !== $modStatus))
        ) {
            return null;
        }

        foreach ($pendingMap as $existing) {
            if ((int)($existing['request_id'] ?? 0) === $requestId && is_file((string)($existing['path'] ?? ''))) {
                return null;
            }
        }

        $tz = new DateTimeZone($timezone ?: 'UTC');
        $localNow = $moment->setTimezone($tz);
        $today = $localNow->format('Y-m-d');
        $runtime = $data['runtime'] ?? [];
        $reqDailyCount = (($runtime['request_daily_date'] ?? '') === $today) ? (int)($runtime['request_daily_count'] ?? 0) : 0;
        $reqDailyLimit = max(1, (int)($automation['request_announcements_daily_limit'] ?? 30));
        if ($reqDailyCount >= $reqDailyLimit) {
            return null;
        }

        $resolved = ScheduleResolver::resolve(
            $timezone,
            $moment,
            $context['active_programs'] ?? [],
            $data['schedules'] ?? [],
            $data['program_assignments'] ?? [],
            $data['announcers'] ?? [],
        );
        $announcer = $resolved['announcer'];
        if (!is_array($announcer)) {
            return null;
        }

        $deepseekKey = (string)($data['keys']['deepseek'] ?? '');
        $voiceKey = (string)($data['keys'][$announcer['provider']] ?? '');
        if ('' === $deepseekKey || '' === $voiceKey) {
            return null;
        }

        $targetSongId = (string)($context['target_song_id'] ?? '');
        $id = 'req_' . $requestId . '_' . bin2hex(random_bytes(4));
        $targetPath = $directory . '/mcast-ai-interventions/' . $id . '.wav';
        $trackLabel = trim(($context['artist'] ?? '') . ' - ' . ($context['title'] ?? ''), ' -');
        $moderation = new RequestModerationService();

        try {
            $activeReqProgram = self::resolveActiveProgram($resolved['program'] ?? null, $context['active_programs'] ?? []);
            $result = $this->synthesizeLocked(
                $directory,
                $targetPath,
                $announcer,
                $automation,
                [
                    'radio_name' => (string)($automation['radio_name'] ?? ''),
                    'guidelines' => (string)($automation['guidelines'] ?? ''),
                    'target_seconds' => (int)($automation['target_seconds'] ?? 12),
                    'artist' => (string)($context['artist'] ?? ''),
                    'title' => (string)($context['title'] ?? ''),
                    'program_name' => (string)($activeReqProgram['name'] ?? ''),
                    'include_time' => false,
                    'time_only' => false,
                    'include_name' => false,
                    'include_greeting' => false,
                    'station_time' => $moment->format('H:i'),
                    ...self::timeContext($moment, $announcer),
                    'recent_scripts' => self::recentScripts($data['history'] ?? []),
                    'request_announcement' => $isGenericFallback
                        ? ['requester_name' => 'um ouvinte', 'has_dedication' => false, 'dedicatee_name' => '', 'generic' => true, 'special' => false]
                        : [
                            'requester_name' => (string)($reqMeta['requester_name'] ?? ''),
                            'has_dedication' => (bool)($reqMeta['has_dedication'] ?? false),
                            'dedicatee_name' => (string)($reqMeta['dedicatee_name'] ?? ''),
                            'special' => (bool)($reqMeta['special_request'] ?? false),
                        ],
                ],
                $deepseekKey,
                $voiceKey,
                'mixed_over_music' === self::resolveRequestedDeliveryMode($automation, 'request')
                    ? self::mixedVoiceCompensationDb($automation)
                    : 0.0,
            );

            if (null !== $isVersionStillValid && !$isVersionStillValid()) {
                @unlink($targetPath);
                return null;
            }

            $requestedMode = self::resolveRequestedDeliveryMode($automation, 'request');
            $mixDelaySeconds = round(max(0.0, min(30.0, (float)($automation['mix_delay_seconds'] ?? 1.0))), 2);
            $mixDecision = self::resolveDeliveryMode(
                $requestedMode,
                isset($context['intro_seconds']) && is_numeric($context['intro_seconds']) ? (float)$context['intro_seconds'] : null,
                (float)$result['duration'],
                false,
                $mixDelaySeconds
            );
            $duckGain = round(max(0.05, min(0.50, ((int)($automation['mix_duck_percent'] ?? 20)) / 100.0)), 2);

            $record = [
                'id' => $id,
                'path' => $targetPath,
                'duration' => $result['duration'],
                'text' => $result['text'],
                'announcer_id' => $announcer['id'],
                'announcer_name' => $announcer['name'],
                'target_queue_id' => isset($context['target_queue_id']) ? (int)$context['target_queue_id'] : null,
                'target_song_id' => $targetSongId,
                'type' => 'request',
                'request_id' => $requestId,
                'requester_name' => $isGenericFallback ? '' : (string)($reqMeta['requester_name'] ?? ''),
                'special_request' => (bool)($reqMeta['special_request'] ?? false),
                'requested_mode' => $requestedMode,
                'effective_mode' => $mixDecision['effective_mode'],
                'fallback_reason' => $mixDecision['fallback_reason'],
                'duck_gain' => $duckGain,
                'mix_delay_seconds' => $mixDelaySeconds,
                'speech_length' => null,
                'delivery_override' => null,
                'bed_file' => null,
                'bed_fallback' => false,
                'validation_fallback' => (bool)($result['validation_fallback'] ?? false),
                'include_time' => false,
                'time_only' => false,
                'include_name' => false,
                'include_greeting' => false,
                'is_farewell' => false,
                'greeting_period' => '',
                'expected_play_ts' => $moment->getTimestamp(),
                'tolerance_seconds' => 300,
            ];
            $this->putPending($directory, $record);

            $this->store->appendHistory($directory, [
                'id' => $id,
                'created_at' => $localNow->format('Y-m-d H:i:s'),
                'created_ts' => $localNow->getTimestamp(),
                'type' => 'request',
                'announcer_name' => $announcer['name'],
                'source' => $resolved['source'],
                'special_request' => (bool)($reqMeta['special_request'] ?? false),
                'requester_name' => $isGenericFallback ? '' : (string)($reqMeta['requester_name'] ?? ''),
                'track' => $trackLabel,
                'text' => $result['text'],
                'status' => 'queued',
                'error' => null,
                'speech_length' => null,
                'delivery_override' => null,
                'bed_file' => null,
                'bed_fallback' => false,
                'validation_fallback' => (bool)($result['validation_fallback'] ?? false),
            ], [
                'request_daily_date' => $today,
                'request_daily_count' => $reqDailyCount + 1,
                'songs_since_last' => 0,
            ]);

            return $record;
        } catch (Throwable $e) {
            @unlink($targetPath);
            $this->store->appendHistory($directory, [
                'id' => $id,
                'created_at' => $localNow->format('Y-m-d H:i:s'),
                'created_ts' => $localNow->getTimestamp(),
                'type' => 'request',
                'announcer_name' => $announcer['name'],
                'source' => $resolved['source'],
                'track' => $trackLabel,
                'text' => '',
                'status' => 'error',
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Validate that a queued intervention still matches the actual next song in the queue.
     * If the queue changed, discard the intervention WAV and log the discard.
     */
    public function verifyOrDiscard(
        string $directory,
        string $timezone,
        string $interventionPath,
        string $actualNextSongId,
        ?DateTimeImmutable $now = null,
        ?int $actualNextQueueId = null,
        array $activePrograms = [],
        ?string $actualPrevSongId = null,
    ): bool {
        $pendingMap = $this->readPendingMap($directory);
        $pending = $pendingMap[$interventionPath] ?? null;
        if (null === $pending) {
            return is_file($interventionPath);
        }

        $tz = new DateTimeZone($timezone ?: 'UTC');
        $moment = $now ?? new DateTimeImmutable('now', $tz);
        $localNow = $moment->setTimezone($tz);
        $data = $this->store->read($directory);
        $discardSource = null;
        $discardMsg = null;

        $queueMatch = (($pending['target_song_id'] ?? '') === $actualNextSongId)
            && (null === $actualNextQueueId || null === ($pending['target_queue_id'] ?? null) || (int)$pending['target_queue_id'] === $actualNextQueueId);
        if (!$queueMatch) {
            $discardSource = 'queue_changed';
            $discardMsg = 'Queue changed before playback; intervention discarded.';
        }

        if (
            null === $discardSource
            && '' !== ($pending['expected_prev_song_id'] ?? '')
            && null !== $actualPrevSongId
            && '' !== $actualPrevSongId
            && $actualPrevSongId !== $pending['expected_prev_song_id']
        ) {
            $discardSource = 'previous_track_changed';
            $discardMsg = 'Previous track changed before playback; intervention discarded.';
        }

        if (null === $discardSource && ($pending['include_time'] ?? false) && isset($pending['expected_play_ts'])) {
            $tolerance = max(15, (int)($pending['tolerance_seconds'] ?? 120));
            // Only expire if playback is LATE past tolerance; Liquidsoap pre-buffers 3-5 min early!
            if (($moment->getTimestamp() - (int)$pending['expected_play_ts']) > $tolerance) {
                $discardSource = 'time_expired';
                $discardMsg = 'Time announcement expired past tolerance; discarded.';
            }
        }

        $effectiveMoment = $moment;
        if (isset($pending['expected_play_ts'])) {
            $expTs = (int)$pending['expected_play_ts'];
            $nowTs = $moment->getTimestamp();
            if ($expTs > $nowTs && ($expTs - $nowTs) <= 600) {
                $effectiveMoment = (new DateTimeImmutable('@' . $expTs))->setTimezone($tz);
            }
        }

        if (null === $discardSource && ($pending['include_greeting'] ?? false) && isset($pending['greeting_period'])) {
            $cliveDelay = (int)($data['automation']['clive_delay_seconds'] ?? 4);
            $currentPeriod = self::greetingPeriod($data['automation'], $effectiveMoment->modify("+{$cliveDelay} seconds"));
            if ($currentPeriod !== $pending['greeting_period']) {
                $discardSource = 'greeting_period_changed';
                $discardMsg = 'Greeting period changed before playback; intervention discarded.';
            }
        }

        if (null === $discardSource && ($pending['is_farewell'] ?? false) && isset($pending['slot_end_ts'])) {
            if ($moment->getTimestamp() > (int)$pending['slot_end_ts']) {
                $discardSource = 'farewell_past_shift_end';
                $discardMsg = 'Shift ended before farewell playback; discarded.';
            }
        }

        $isProtectedType = in_array((string)($pending['type'] ?? 'auto'), ['request', 'manual'], true)
            || !empty($pending['is_manual']);

        if (null === $discardSource && !$isProtectedType && isset($pending['announcer_id'])) {
            $resolvedNow = ScheduleResolver::resolve(
                $timezone,
                $moment,
                $activePrograms,
                $data['schedules'],
                $data['program_assignments'],
                $data['announcers'],
            );
            $matchesNow = ($resolvedNow['announcer']['id'] ?? null) === $pending['announcer_id'];
            $matchesExpected = $matchesNow;
            if (!$matchesNow && $effectiveMoment->getTimestamp() !== $moment->getTimestamp()) {
                $resolvedExpected = ScheduleResolver::resolve(
                    $timezone,
                    $effectiveMoment,
                    $activePrograms,
                    $data['schedules'],
                    $data['program_assignments'],
                    $data['announcers'],
                );
                $matchesExpected = ($resolvedExpected['announcer']['id'] ?? null) === $pending['announcer_id'];
                if (!$matchesExpected && [] !== $activePrograms) {
                    $resolvedExpectedByTime = ScheduleResolver::resolve(
                        $timezone,
                        $effectiveMoment,
                        [],
                        $data['schedules'],
                        $data['program_assignments'],
                        $data['announcers'],
                    );
                    $matchesExpected = ($resolvedExpectedByTime['announcer']['id'] ?? null) === $pending['announcer_id'];
                }
            }
            if (!$matchesNow && !$matchesExpected) {
                $discardSource = 'announcer_changed';
                $discardMsg = 'Scheduled announcer changed before playback; intervention discarded.';
            }
        }

        if (null === $discardSource && is_file($interventionPath)) {
            $this->removePending($directory, $interventionPath);
            $rt = $data['runtime'] ?? [];
            $todayPlay = $localNow->format('Y-m-d');
            $prevPlayed = (($rt['daily_date'] ?? '') === $todayPlay) ? (int)($rt['daily_played'] ?? 0) : 0;
            $patch = [
                'last_played_announcer_id' => (string)($pending['announcer_id'] ?? ''),
                'played_since_name' => ($pending['include_name'] ?? false) ? 0 : ((int)($rt['played_since_name'] ?? 0) + 1),
                'played_since_greeting' => ($pending['include_greeting'] ?? false) ? 0 : ((int)($rt['played_since_greeting'] ?? 0) + 1),
                'daily_played' => $prevPlayed + 1,
            ];
            if ($pending['include_time'] ?? false) {
                $patch['last_time_announced_at'] = $moment->getTimestamp();
            }
            if ($pending['is_shift_intro'] ?? false) {
                $patch['last_intro_occurrence_key'] = (string)($pending['occurrence_key'] ?? '');
            }
            if ($pending['is_farewell'] ?? false) {
                $patch['last_farewell_announcer_id'] = (string)($pending['announcer_id'] ?? '');
                $patch['last_farewell_occurrence_key'] = (string)($pending['occurrence_key'] ?? '');
            } elseif (($rt['last_farewell_announcer_id'] ?? '') === ($pending['announcer_id'] ?? '')) {
                // Reset farewell marker when this announcer starts a new shift.
                $patch['last_farewell_announcer_id'] = '';
            }
            $this->store->markHistoryPlayed(
                $directory,
                (string)($pending['id'] ?? ''),
                $patch,
                $localNow->format('Y-m-d H:i:s')
            );
            return true;
        }

        if (is_file($interventionPath)) {
            @unlink($interventionPath);
        }
        $this->removePending($directory, $interventionPath);
        $this->restoreChatOnAir($directory, $pending['chat_on_air'] ?? null);

        $rtDisc = $data['runtime'] ?? [];
        $todayDisc = $localNow->format('Y-m-d');
        $prevDisc = (($rtDisc['daily_date'] ?? '') === $todayDisc) ? (int)($rtDisc['daily_discarded'] ?? 0) : 0;

        $this->store->appendHistory($directory, [
            'id' => (string)($pending['id'] ?? bin2hex(random_bytes(8))),
            'created_at' => $localNow->format('Y-m-d H:i:s'),
            'created_ts' => $localNow->getTimestamp(),
            'type' => (string)($pending['type'] ?? 'auto'),
            'announcer_name' => (string)($pending['announcer_name'] ?? ''),
            'source' => $discardSource ?? 'missing_file',
            'track' => '',
            'text' => (string)($pending['text'] ?? ''),
            'status' => 'discarded',
            'error' => $discardMsg ?? 'Intervention audio file was unavailable.',
        ], ['daily_discarded' => $prevDisc + 1]);

        return false;
    }

    /**
     * Resolve at most ONE verified Content Hub item (by priority, active window, and min interval)
     * from enabled modules: music_facts, weather, news, sports, events, station_campaigns, cultural_trivia.
     *
     * @return ?array{module: string, text: string, source_name: string, source_url: string}
     */
    /**
     * @param array<string, mixed> $cfg
     */
    private static function musicFactAvoidRule(array $cfg): string
    {
        $parts = [];
        if (!empty($cfg['ignore_album'])) {
            $parts[] = 'album titles';
        }
        if (!empty($cfg['ignore_release_year'])) {
            $parts[] = 'release years';
        }
        if (!empty($cfg['ignore_label'])) {
            $parts[] = 'record labels';
        }
        if (!empty($cfg['ignore_producer'])) {
            $parts[] = 'producers';
        }
        if (!empty($cfg['ignore_chart_position'])) {
            $parts[] = 'chart positions';
        }

        return [] === $parts
            ? ''
            : 'FACT STYLE: Do NOT mention ' . implode(', ', $parts) . ' in this break.';
    }

    private function resolveContentHubSnippet(
        string $directory,
        array $data,
        array $context,
        DateTimeImmutable $localNow,
        array $announcer = [],
        ?Station $station = null,
    ): ?array {
        $modules = is_array($data['content_modules'] ?? null) ? $data['content_modules'] : [];
        $annTone = trim((string)($announcer['tone_profile'] ?? ''));
        $blockedModules = Store::normalizeBlockedModules(
            is_array($announcer['blocked_modules'] ?? null) ? $announcer['blocked_modules'] : [],
            $annTone
        );
        if ('romantic_narrative' === $annTone) {
            $blockedModules = array_values(array_unique(array_merge($blockedModules, Store::ROMANTIC_MANDATORY_BLOCKED_MODULES)));
        }
        $sources = array_replace_recursive(
            Store::defaultContentSources(),
            is_array($data['content_sources'] ?? null) ? $data['content_sources'] : []
        );
        $editorial = is_array($data['editorial_items'] ?? null) ? $data['editorial_items'] : [];
        $lastUsed = is_array($data['runtime']['module_last_used'] ?? null) ? $data['runtime']['module_last_used'] : [];
        $nowTs = $localNow->getTimestamp();
        $noRepeatHours = max(1, min(168, (int)($sources['news']['no_repeat_hours'] ?? 24)));
        $repeatCutoff = $nowTs - ($noRepeatHours * 3600);
        $usedUrls = [];
        foreach (is_array($data['runtime']['used_content_urls'] ?? null) ? $data['runtime']['used_content_urls'] : [] as $uKey => $ts) {
            if ((int)$ts >= $repeatCutoff && '' !== (string)$uKey) {
                $usedUrls[] = (string)$uKey;
            }
        }
        foreach ($data['history'] ?? [] as $previous) {
            if (!is_array($previous) || empty($previous['content_url'])) {
                continue;
            }
            $prevTs = isset($previous['created_ts'])
                ? (int)$previous['created_ts']
                : (isset($previous['created_at']) ? (int)strtotime((string)$previous['created_at']) : 0);
            if ($prevTs > 0 && $prevTs < $repeatCutoff) {
                continue;
            }
            $rawUrl = (string)$previous['content_url'];
            $usedUrls[] = $rawUrl;
            $norm = NewsService::normalizeUrl($rawUrl);
            if ('' !== $norm) {
                $usedUrls[] = $norm;
            }
        }
        $usedUrls = array_values(array_unique($usedUrls));

        $nowTs = $localNow->getTimestamp();
        $nowMin = ((int)$localNow->format('G') * 60) + (int)$localNow->format('i');

        $candidates = [];
        foreach (['music_facts', 'weather', 'news', 'sports', 'events', 'station_campaigns', 'cultural_trivia'] as $key) {
            if (in_array($key, $blockedModules, true)) {
                continue;
            }
            $m = is_array($modules[$key] ?? null) ? $modules[$key] : null;
            if (null === $m || !($m['enabled'] ?? false)) {
                continue;
            }
            try {
                $sMin = ScheduleResolver::parseMinutes((string)($m['start_time'] ?? '00:00'));
                $eMin = ScheduleResolver::parseMinutes((string)($m['end_time'] ?? '23:59'));
                $inWindow = ($sMin <= $eMin) ? ($nowMin >= $sMin && $nowMin <= $eMin) : ($nowMin >= $sMin || $nowMin <= $eMin);
                if (!$inWindow) {
                    continue;
                }
            } catch (Throwable) {
                continue;
            }
            $minGapSec = max(60, (int)($m['min_interval_minutes'] ?? 20) * 60);
            $prevTs = (int)($lastUsed[$key] ?? 0);
            if ($prevTs > 0 && ($nowTs - $prevTs) < $minGapSec) {
                continue;
            }
            $candidates[] = ['key' => $key, 'priority' => (int)($m['priority'] ?? 5)];
        }

        usort($candidates, static fn(array $a, array $b): int => $b['priority'] <=> $a['priority']);

        foreach ($candidates as $cand) {
            $key = $cand['key'];
            try {
                if ('music_facts' === $key) {
                    $mfConfig = is_array($modules['music_facts'] ?? null) ? $modules['music_facts'] : [];
                    $mf = new MusicFactsService();
                    $hit = $mf->resolveForTrack(
                        (string)($context['artist'] ?? ''),
                        (string)($context['title'] ?? ''),
                        $editorial,
                        is_array($sources['music_facts'] ?? null) ? $sources['music_facts'] : [],
                        null,
                        $mfConfig
                    );
                    if (null !== $hit) {
                        return [
                            'module' => $key,
                            'text' => $hit['fact'],
                            'source_name' => $hit['source_name'],
                            'source_url' => $hit['source_url'],
                            'avoid_rule' => self::musicFactAvoidRule($mfConfig),
                        ];
                    }
                } elseif ('weather' === $key) {
                    $ext = new ExternalContentService();
                    $wxCfg = is_array($sources['weather'] ?? null) ? $sources['weather'] : [];
                    $wx = $ext->fetchWeather($directory, $wxCfg);
                    if (null !== $wx) {
                        $balance = (string)($wxCfg['forecast_balance'] ?? 'both');
                        $hasTomorrow = isset($wx['tomorrow_min_c'], $wx['tomorrow_max_c']) && null !== $wx['tomorrow_min_c'] && null !== $wx['tomorrow_max_c'];
                        $nowPart = sprintf('Tempo agora em %s: %.0f graus Celsius (%s).', $wx['city'], $wx['temperature_c'], $wx['symbol']);
                        $tmrPart = $hasTomorrow
                            ? sprintf('Previsão para amanhã em %s: mínima de %.0f e máxima de %.0f graus Celsius (%s).', $wx['city'], $wx['tomorrow_min_c'], $wx['tomorrow_max_c'], (string)($wx['tomorrow_symbol'] ?? 'estável'))
                            : '';
                        $wxText = match ($balance) {
                            'current_only' => $nowPart,
                            'forecast_only' => '' !== $tmrPart ? $tmrPart : $nowPart,
                            'mix' => ('' !== $tmrPart && 1 === random_int(0, 1)) ? $tmrPart : $nowPart,
                            default => '' !== $tmrPart ? ($nowPart . ' ' . $tmrPart) : $nowPart,
                        };
                        $usedListenerCities = false;
                        if (!empty($wxCfg['listener_cities_enabled']) && null !== $this->em && null !== $station) {
                            $maxListeners = max(1, min(3, (int)($wxCfg['listener_cities_max'] ?? 2)));
                            $sameCountry = (bool)($wxCfg['listener_cities_same_country'] ?? true);
                            $stationCountry = strtoupper(trim((string)($station->country ?? '')));
if (strlen($stationCountry) !== 2 && !empty($station->timezone)) {
    try {
        $tzLoc = (new \DateTimeZone((string)$station->timezone))->getLocation();
        $stationCountry = strtoupper(trim((string)($tzLoc['country_code'] ?? '')));
    } catch (\Throwable) {
    }
}
                            $sql = "SELECT location_city, location_region, location_country, AVG(location_lat) AS lat, AVG(location_lon) AS lon, COUNT(*) AS cnt "
                                . "FROM listener WHERE station_id = :sid AND timestamp_end IS NULL "
                                . "AND location_city IS NOT NULL AND location_city != '' AND location_lat IS NOT NULL AND location_lon IS NOT NULL ";
                            $params = ['sid' => $station->id];
                            if ($sameCountry && strlen($stationCountry) === 2) {
                                $sql .= "AND UPPER(location_country) = :cc ";
                                $params['cc'] = $stationCountry;
                            }
                            $sql .= "GROUP BY location_city, location_region, location_country ORDER BY cnt DESC LIMIT 10";
                            try {
                                $rows = $this->em->getConnection()->fetchAllAssociative($sql, $params);
                            } catch (\Throwable) {
                                $rows = [];
                            }
                            $baseCityNorm = mb_strtolower(trim((string)$wx['city']));
                            $lParts = [];
                            foreach ($rows as $row) {
                                if (count($lParts) >= $maxListeners) {
                                    break;
                                }
                                $cName = trim((string)($row['location_city'] ?? ''));
                                if ($cName === '' || ($baseCityNorm !== '' && str_contains($baseCityNorm, mb_strtolower($cName)))) {
                                    continue;
                                }
                                $cLabel = !empty($row['location_region']) ? ($cName . ', ' . trim((string)$row['location_region'])) : $cName;
                                $lWx = $ext->fetchWeather($directory, [
                                    'provider' => $wxCfg['provider'] ?? 'met_norway',
                                    'terms_accepted' => $wxCfg['terms_accepted'] ?? false,
                                    'city' => $cLabel,
                                    'latitude' => (float)$row['lat'],
                                    'longitude' => (float)$row['lon'],
                                ]);
                                if (null !== $lWx) {
                                    $lParts[] = sprintf('%s %.0f°C (%s)', $lWx['city'], $lWx['temperature_c'], $lWx['symbol']);
                                }
                            }
                            if ([] !== $lParts) {
                                $wxText .= ' Ouvintes sintonizados agora em: ' . implode(', ', $lParts) . '.';
                                $usedListenerCities = true;
                            }
                        }
                        if (!$usedListenerCities && !empty($wxCfg['neighbor_cities_enabled']) && is_array($wxCfg['neighbor_cities'] ?? null)) {
                            $nParts = [];
                            foreach (array_slice($wxCfg['neighbor_cities'], 0, 3) as $nc) {
                                if (!is_array($nc) || empty($nc['city']) || !isset($nc['latitude'], $nc['longitude'])) {
                                    continue;
                                }
                                $nWx = $ext->fetchWeather($directory, [
                                    'provider' => $wxCfg['provider'] ?? 'met_norway',
                                    'terms_accepted' => $wxCfg['terms_accepted'] ?? false,
                                    'city' => (string)$nc['city'],
                                    'latitude' => $nc['latitude'],
                                    'longitude' => $nc['longitude'],
                                ]);
                                if (null !== $nWx) {
                                    $nParts[] = sprintf('%s %.0f°C (%s)', $nWx['city'], $nWx['temperature_c'], $nWx['symbol']);
                                }
                            }
                            if ([] !== $nParts) {
                                $wxText .= ' Cidades vizinhas: ' . implode(', ', $nParts) . '.';
                            }
                        }
                        return [
                            'module' => $key,
                            'text' => $wxText,
                            'source_name' => $wx['source_name'],
                            'source_url' => $wx['source_url'],
                        ];
                    }
                } elseif ('traffic' === $key) {
                    $ext = new ExternalContentService();
                    $trCfg = (array)($sources['traffic'] ?? []);
                    $wxCfg = (array)($sources['weather'] ?? []);
                    $trParts = [];
                    if (!empty($trCfg['listener_cities_enabled']) && null !== $this->em && null !== $station) {
                        $maxListeners = max(1, min(3, (int)($trCfg['listener_cities_max'] ?? 2)));
                        $sameCountry = (bool)($trCfg['listener_cities_same_country'] ?? true);
                        $stationCountry = strtoupper(trim((string)($station->country ?? '')));
if (strlen($stationCountry) !== 2 && !empty($station->timezone)) {
    try {
        $tzLoc = (new \DateTimeZone((string)$station->timezone))->getLocation();
        $stationCountry = strtoupper(trim((string)($tzLoc['country_code'] ?? '')));
    } catch (\Throwable) {
    }
}
                        $sql = "SELECT location_city, location_region, location_country, AVG(location_lat) AS lat, AVG(location_lon) AS lon, COUNT(*) AS cnt "
                            . "FROM listener WHERE station_id = :sid AND timestamp_end IS NULL "
                            . "AND location_city IS NOT NULL AND location_city != '' AND location_lat IS NOT NULL AND location_lon IS NOT NULL ";
                        $params = ['sid' => $station->id];
                        if ($sameCountry && strlen($stationCountry) === 2) {
                            $sql .= "AND UPPER(location_country) = :cc ";
                            $params['cc'] = $stationCountry;
                        }
                        $sql .= "GROUP BY location_city, location_region, location_country ORDER BY cnt DESC LIMIT 10";
                        try {
                            $rows = $this->em->getConnection()->fetchAllAssociative($sql, $params);
                        } catch (\Throwable) {
                            $rows = [];
                        }
                        foreach ($rows as $row) {
                            if (count($trParts) >= $maxListeners) {
                                break;
                            }
                            $cName = trim((string)($row['location_city'] ?? ''));
                            if ($cName === '') {
                                continue;
                            }
                            $cLabel = !empty($row['location_region']) ? ($cName . ', ' . trim((string)$row['location_region'])) : $cName;
                            $lTr = $ext->fetchTraffic(array_merge($trCfg, [
                                'city' => $cLabel,
                                'latitude' => (float)$row['lat'],
                                'longitude' => (float)$row['lon'],
                            ]), $directory, $wxCfg);
                            if (null !== $lTr && !empty($lTr['text'])) {
                                $trParts[] = (string)$lTr['text'];
                            }
                        }
                    }
                    if ([] !== $trParts) {
                        return [
                            'module' => $key,
                            'text' => 'Ouvintes conectados agora — ' . implode(' ', $trParts),
                            'source_name' => 'TomTom Traffic',
                            'source_url' => 'https://www.tomtom.com/traffic-index/',
                        ];
                    }
                    $tr = $ext->fetchTraffic($trCfg, $directory, $wxCfg);
                    if (null !== $tr && !empty($tr['text'])) {
                        return [
                            'module' => $key,
                            'text' => (string)$tr['text'],
                            'source_name' => (string)($tr['source_name'] ?? 'TomTom Traffic'),
                            'source_url' => (string)($tr['source_url'] ?? ''),
                        ];
                    }
                } elseif ('cultural_trivia' === $key) {
                    foreach ($editorial as $it) {
                        if (!is_array($it) || ($it['type'] ?? '') !== 'cultural_trivia' || !($it['enabled'] ?? true)) {
                            continue;
                        }
                        $validUntil = trim((string)($it['valid_until'] ?? ''));
                        $url = (string)($it['source_url'] ?? '');
                        if (('' !== $validUntil && false !== ($exp = strtotime($validUntil)) && $exp < $nowTs)
                            || ('' !== $url && in_array($url, $usedUrls, true))) {
                            continue;
                        }
                        return ['module' => $key, 'text' => trim((string)$it['title'] . ': ' . (string)$it['content']),
                            'source_name' => (string)($it['source_name'] ?: 'Editorial MCast'), 'source_url' => $url];
                    }
                    $triviaMode = (string)($sources['cultural_trivia']['mode'] ?? 'events_only');
                    $fact = (new CulturalTriviaService())->fetch($directory, $localNow, $usedUrls, $triviaMode);
                    if (null !== $fact) {
                        return ['module' => $key, ...$fact];
                    }
                } elseif (in_array($key, ['events', 'station_campaigns'], true)) {
                    $edType = match ($key) {
                        'events' => 'event',
                        'station_campaigns' => 'campaign',
                    };
                    foreach ($editorial as $it) {
                        if (!is_array($it) || ($it['type'] ?? '') !== $edType || !($it['enabled'] ?? true)) {
                            continue;
                        }
                        $validUntil = trim((string)($it['valid_until'] ?? ''));
                        if ('' !== $validUntil && false !== ($exp = strtotime($validUntil)) && $exp < $nowTs) {
                            continue;
                        }
                        return [
                            'module' => $key,
                            'text' => trim((string)$it['title'] . ': ' . (string)$it['content']),
                            'source_name' => (string)($it['source_name'] ?: 'Editorial MCast'),
                            'source_url' => (string)($it['source_url'] ?? ''),
                        ];
                    }
                } elseif ('news' === $key) {
                    $newsCfg = is_array($sources['news'] ?? null) ? $sources['news'] : [];
                    $dedupeEnabled = !isset($newsCfg['topic_dedupe_enabled']) || (bool)$newsCfg['topic_dedupe_enabled'];
                    $noRepeatHours = max(1, min(168, (int)($newsCfg['no_repeat_hours'] ?? 24)));
                    $fingerprints = [];
                    if ($dedupeEnabled) {
                        $cutoff = $nowTs - ($noRepeatHours * 3600);
                        foreach ((array)($data['runtime']['used_news_fingerprints'] ?? []) as $fp => $ts) {
                            if ((int)$ts >= $cutoff && is_string($fp) && '' !== $fp) {
                                $fingerprints[] = $fp;
                            }
                        }
                    }
                    $item = (new NewsService())->fetchForBroadcast(
                        $directory,
                        $newsCfg,
                        $usedUrls,
                        (string)($data['runtime']['last_news_source'] ?? ''),
                        $fingerprints
                    );
                    if (null !== $item) {
                        return ['module' => $key, ...$item];
                    }
                } elseif ('sports' === $key) {
                    $ns = new NewsService();
                    $feedUrl = ($sources['sports']['agencia_brasil_enabled'] ?? true)
                        ? NewsService::RSS_FEEDS['agencia_brasil']['sports'][0] : '';
                    if ('' !== $feedUrl) {
                        $ctx = stream_context_create(['http' => ['timeout' => 4, 'user_agent' => NewsService::USER_AGENT]]);
                        $xml = @file_get_contents($feedUrl, false, $ctx);
                        if (is_string($xml) && '' !== $xml) {
                            foreach ($ns->deduplicate($ns->parseRssXml($xml, 'agencia_brasil', 'national')) as $item) {
                                if ($ns->isBroadcastable($item)) {
                                    return [
                                        'module' => $key,
                                        'text' => (string)$item['title'],
                                        'source_name' => 'Agência Brasil',
                                        'source_url' => (string)$item['url'],
                                    ];
                                }
                            }
                        }
                    }
                }
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * Resolve the station's requested delivery mode for a specific interaction type.
     * Defaults to 'mixed_over_music' for all types (including future/new types) unless explicitly overridden.
     */
    public static function resolveRequestedDeliveryMode(array $automation, string $interactionType): string
    {
        $byType = is_array($automation['delivery_mode_by_type'] ?? null) ? $automation['delivery_mode_by_type'] : [];
        if (isset($byType[$interactionType]) && in_array($byType[$interactionType], Store::DELIVERY_MODES, true)) {
            return (string)$byType[$interactionType];
        }
        $global = (string)($automation['delivery_mode'] ?? 'mixed_over_music');
        return in_array($global, Store::DELIVERY_MODES, true) ? $global : 'mixed_over_music';
    }

    /**
     * smooth_add scales the special (voice) source by (1 - p), where p is the music
     * duck level. Pre-compensate the voice by the inverse so it stays at the station
     * voice gain instead of being attenuated by 0.45..6 dB.
     */
    public static function mixedVoiceCompensationDb(array $automation): float
    {
        $duck = max(0.05, min(0.50, ((int)($automation['mix_duck_percent'] ?? 20)) / 100.0));

        return round(-20.0 * log10(1.0 - $duck), 2);
    }

    /**
     * Pure decision helper for separated vs mixed_over_music delivery.
     * All interaction types honor the station's requested mode with no silent hardcoded fallback to separated.
     *
     * @return array{effective_mode: 'separated'|'mixed_over_music', fallback_reason: string, warning?: string}
     */
    public static function resolveDeliveryMode(
        string $requestedMode,
        ?float $introSeconds,
        float $voiceDurationSeconds,
        bool $excludedByType = false,
        float $mixDelaySeconds = 1.0,
    ): array {
        if ('mixed_over_music' !== $requestedMode) {
            return ['effective_mode' => 'separated', 'fallback_reason' => '', 'warning' => ''];
        }
        $delay = max(0.0, min(30.0, $mixDelaySeconds));
        if (null !== $introSeconds && $introSeconds >= 0.0 && $introSeconds < ($delay + $voiceDurationSeconds + 0.5)) {
            return [
                'effective_mode' => 'separated',
                'fallback_reason' => 'intro_shorter_than_voice',
                'warning' => 'intro_shorter_than_voice',
            ];
        }
        return ['effective_mode' => 'mixed_over_music', 'fallback_reason' => '', 'warning' => ''];
    }

    /**
     * Pre-generate and cache the upcoming top-of-hour (:00) WAV at minute :58/:59 so delivery at :00
     * has zero LLM/TTS/ffmpeg latency. At :00/:01, returns the cached (or fallback-generated) overlay
     * ready for Liquidsoap push, WITHOUT marking delivered/played until Liquidsoap confirms.
     *
     * @return ?array{action: 'cached'|'deliver', id: string, path: string, duck_gain: float, hour_key: string, announcer_id: string, announcer_name: string, station_time: string, timestamp: int, iso: string, text: string, duration: float}
     */
    public function triggerTopOfHourOverlay(
        string $directory,
        string $timezone,
        array $activePrograms = [],
        ?DateTimeImmutable $now = null,
        ?Station $station = null,
    ): ?array {
        $data = $this->store->read($directory);
        $automation = $data['automation'];
        $ta = $automation['time_announcement'] ?? [];
        if (
            empty($automation['enabled'])
            || empty($ta['enabled'])
            || empty($ta['overlay_enabled'])
            || ($ta['mode'] ?? '') !== 'top_of_hour'
        ) {
            return null;
        }
        $tz = new DateTimeZone($timezone ?: 'UTC');
        $moment = ($now ?? new DateTimeImmutable('now', $tz))->setTimezone($tz);
        $minute = (int)$moment->format('i');
        $isPreGen = ($minute === 58 || $minute === 59);
        $isDeliver = ($minute === 0 || $minute === 1);
        if (!$isPreGen && !$isDeliver) {
            return null;
        }

        $targetMoment = $isPreGen
            ? $moment->modify('+1 hour')->setTime((int)$moment->modify('+1 hour')->format('H'), 0, 0)
            : $moment->setTime((int)$moment->format('H'), 0, 0);

        $dayOfWeek = (int)$targetMoment->format('N');
        $days = array_map('intval', (array)($ta['days'] ?? [1, 2, 3, 4, 5, 6, 7]));
        if (!in_array($dayOfWeek, $days, true)) {
            return null;
        }
        $hhmm = $targetMoment->format('H:i');
        $start = (string)($ta['start_time'] ?? '00:00');
        $end = (string)($ta['end_time'] ?? '23:59');
        if ($hhmm < $start || $hhmm > $end) {
            return null;
        }
        $hourKey = $targetMoment->format('Y-m-d H:00');
        $runtime = $data['runtime'] ?? [];
        if (($runtime['last_top_of_hour_key'] ?? '') === $hourKey) {
            return null;
        }

        $dirOut = $directory . '/mcast-ai-interventions';
        $id = 'toh_' . $targetMoment->format('Ymd_H');
        $wavPath = $dirOut . '/' . $id . '.wav';
        $metaPath = $dirOut . '/' . $id . '.json';

        if (is_file($wavPath) && is_file($metaPath)) {
            $cached = json_decode((string)file_get_contents($metaPath), true);
            if (is_array($cached) && ($cached['hour_key'] ?? '') === $hourKey) {
                $cached['action'] = $isDeliver ? 'deliver' : 'cached';
                return $cached;
            }
        }

        $resolved = ScheduleResolver::resolve(
            $timezone,
            $targetMoment,
            $activePrograms,
            $data['schedules'] ?? [],
            $data['program_assignments'] ?? [],
            $data['announcers'] ?? [],
        );
        if (null === $resolved['announcer']) {
            return null;
        }
        $announcer = $resolved['announcer'];
        $deepseekKey = (string)($data['keys']['deepseek'] ?? '');
        $voiceKey = (string)($data['keys'][$announcer['provider']] ?? '');
        if ('' === $deepseekKey || '' === $voiceKey) {
            return null;
        }
        $stationTime = $targetMoment->format('H:00');
        $script = $this->textGenerator->generate($announcer, $automation, [
            'radio_name' => (string)($automation['radio_name'] ?? ''),
            'guidelines' => (string)($automation['guidelines'] ?? ''),
            'target_seconds' => 8,
            'include_time' => true,
            'time_only' => true,
            'station_time' => $stationTime,
            ...self::timeContext($targetMoment, $announcer),
            'include_name' => true,
            'include_greeting' => false,
        ], $deepseekKey);

        $spoken = PronunciationApplier::apply($script, $data['pronunciations'] ?? [], $announcer['id']);
        $audio = $this->voiceGenerator->generate($announcer, $spoken, $voiceKey);
        if (!is_dir($dirOut) && !mkdir($dirOut, 0700, true) && !is_dir($dirOut)) {
            throw new RuntimeException('Could not create interventions directory.');
        }
        $tmpIn = tempnam($dirOut, '.toh-in-');
        $tmpOut = tempnam($dirOut, '.toh-out-');
        if (false === $tmpIn || false === $tmpOut || false === file_put_contents($tmpIn, $audio['bytes'])) {
            @unlink((string)$tmpIn);
            @unlink((string)$tmpOut);
            throw new RuntimeException('Could not save top-of-hour audio.');
        }
        try {
            $revOn = !isset($announcer['reverb_enabled']) || (bool)$announcer['reverb_enabled'];
            $revInt = isset($announcer['reverb_intensity']) ? (int)$announcer['reverb_intensity'] : AudioChain::DEFAULT_REVERB_INTENSITY;
            $duckPercent = max(5, min(50, (int)($automation['mix_duck_percent'] ?? 20)));
            $voiceGainDb = max(
                -12.0,
                min(18.0, (float)($announcer['voice_gain_db'] ?? 0.0) + self::mixedVoiceCompensationDb($automation))
            );
            $duration = AudioChain::processToWav($tmpIn, $tmpOut, $revOn, $revInt, 25, $voiceGainDb);
            chmod($tmpOut, 0600);
            rename($tmpOut, $wavPath);
        } finally {
            @unlink($tmpIn);
            @unlink($tmpOut);
        }
        $bedFile = null;
        $bedFallback = false;
        $bedCfg = Store::normalizeMusicBed(
            is_array($announcer['music_bed'] ?? null) ? $announcer['music_bed'] : []
        );
        if ($bedCfg['enabled'] && '' !== $bedCfg['source_path']) {
            $announcerId = (string)$announcer['id'];
            $lastBed = (string)($data['runtime']['last_bed_file'][$announcerId] ?? '');
            $bedSource = $this->resolveBedSource($station, $directory, $bedCfg, $lastBed);

            if (null !== $bedSource) {
                $mixedDuration = AudioChain::mixVoiceOverBed($wavPath, $bedSource['path'], $wavPath, $bedCfg);
                if (null !== $mixedDuration) {
                    $duration = round((float)$mixedDuration, 2);
                    $bedFile = (string)$bedSource['name'];
                    $lastBedMap = is_array($data['runtime']['last_bed_file'] ?? null)
                        ? $data['runtime']['last_bed_file']
                        : [];
                    $lastBedMap[$announcerId] = $bedFile;
                    $this->store->updateRuntime($directory, ['last_bed_file' => $lastBedMap]);
                } else {
                    $bedFallback = true;
                }

                if (!empty($bedSource['temp'])) {
                    @unlink((string)$bedSource['path']);
                }
            } else {
                $bedFallback = true;
            }
        }

        $payload = [
            'action' => $isDeliver ? 'deliver' : 'cached',
            'id' => $id,
            'path' => $wavPath,
            'duck_gain' => $duckPercent / 100.0,
            'hour_key' => $hourKey,
            'announcer_id' => $announcer['id'],
            'announcer_name' => $announcer['name'],
            'station_time' => $stationTime,
            'timestamp' => $targetMoment->getTimestamp(),
            'iso' => $targetMoment->format('c'),
            'text' => $script,
            'duration' => $duration,
            'bed_file' => $bedFile,
            'bed_fallback' => $bedFallback,
        ];
        file_put_contents($metaPath, json_encode($payload, JSON_THROW_ON_ERROR));
        @chmod($metaPath, 0600);
        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadCachedTopOfHourOverlay(string $directory, DateTimeImmutable $localNow): ?array
    {
        $hourKey = $localNow->format('Y-m-d H:00');
        $id = 'toh_' . $localNow->format('Ymd_H');
        $dir = $directory . '/mcast-ai-interventions';
        $wavPath = $dir . '/' . $id . '.wav';
        $metaPath = $dir . '/' . $id . '.json';

        if (!is_file($wavPath) || !is_file($metaPath)) {
            return null;
        }

        $decoded = json_decode((string)file_get_contents($metaPath), true);
        if (
            !is_array($decoded)
            || (string)($decoded['hour_key'] ?? '') !== $hourKey
            || (string)($decoded['path'] ?? '') !== $wavPath
            || !is_file((string)($decoded['path'] ?? ''))
        ) {
            return null;
        }

        return $decoded;
    }

    /**
     * Mark a top-of-hour overlay as delivered ONLY after Liquidsoap confirms command execution.
     */
    public function confirmTopOfHourDelivered(string $directory, array $overlay): void
    {
        $this->store->updateRuntime($directory, [
            'last_top_of_hour_key' => (string)($overlay['hour_key'] ?? ''),
            'last_time_announcement_at' => (int)($overlay['timestamp'] ?? time()),
        ]);
        $nowIso = (string)($overlay['iso'] ?? date('c'));
        $this->store->appendHistory($directory, [
            'id' => (string)($overlay['id'] ?? ''),
            'created_at' => $nowIso,
            'played_at' => date('c'),
            'status' => 'played',
            'type' => 'time_only',
            'effective_mode' => 'mixed_over_music',
            'announcer_id' => (string)($overlay['announcer_id'] ?? ''),
            'announcer_name' => (string)($overlay['announcer_name'] ?? ''),
            'text' => (string)($overlay['text'] ?? ''),
            'duration' => (float)($overlay['duration'] ?? 0.0),
            'station_time' => (string)($overlay['station_time'] ?? ''),
            'hour_key' => (string)($overlay['hour_key'] ?? ''),
        ]);
    }

    /**
     * Bind a manual admin voice WAV to a target music track for mixed_over_music overlay.
     * Idempotent by $draftId, survives queue rebuilds, and does not create a separate queue item.
     *
     * @return array<string, mixed>
     */
    public function bindManualMixedOverlay(
        string $directory,
        string $draftId,
        string $wavPath,
        string $targetSongId,
        float $duckGain,
        float $delaySeconds,
        string $announcerName,
        float $duration,
        ?int $targetQueueId = null,
    ): array {
        $entryId = 'manual_' . $draftId;
        $pendingMap = $this->readPendingMap($directory);
        foreach ($pendingMap as $existing) {
            if (($existing['id'] ?? '') === $entryId) {
                return $existing;
            }
        }
        $entry = [
            'id' => $entryId,
            'type' => 'manual',
            'is_manual' => true,
            'effective_mode' => 'mixed_over_music',
            'requested_mode' => 'mixed_over_music',
            'target_queue_id' => $targetQueueId,
            'target_song_id' => $targetSongId,
            'path' => $wavPath,
            'duck_gain' => max(0.05, min(0.50, $duckGain)),
            'mix_delay_seconds' => round(max(0.0, min(30.0, $delaySeconds)), 2),
            'announcer_name' => $announcerName,
            'duration' => round((float)$duration, 2),
            'created_at' => time(),
        ];
        $this->putPending($directory, $entry);
        return $entry;
    }

    /**
     * Return safe, public-ready metadata for pending mixed_over_music overlays (no internal filesystem paths).
     *
     * @return list<array<string, mixed>>
     */
    public static function readSafeMixedOverlays(string $directory, int $stationId): array
    {
        $sources = [
            ['file' => $directory . '/mcast-ai-interventions/pending.json', 'stage' => 'queued'],
            ['file' => $directory . '/mcast-ai-interventions/sent-overlays.json', 'stage' => 'sent'],
        ];
        $out = [];
        $seenIds = [];
        $now = time();
        foreach ($sources as $src) {
            if (!is_file($src['file'])) {
                continue;
            }
            $decoded = json_decode((string)file_get_contents($src['file']), true);
            if (!is_array($decoded)) {
                continue;
            }
            $entries = (isset($decoded['path']) && is_string($decoded['path'])) ? [$decoded] : array_values($decoded);
            foreach ($entries as $entry) {
                if (!is_array($entry) || ($entry['effective_mode'] ?? '') !== 'mixed_over_music') {
                    continue;
                }
                if ('sent' === $src['stage'] && ($now - (int)($entry['sent_at'] ?? 0)) >= 1800) {
                    continue;
                }
                $path = (string)($entry['path'] ?? '');
                $id = (string)($entry['id'] ?? md5($path));
                if (isset($seenIds[$id])) {
                    continue;
                }
                $seenIds[$id] = true;
                $fileReady = '' !== $path && is_file($path);
                $audioUrl = null;
                if ($fileReady) {
                    if (preg_match('#/mcast-ai-interventions/([a-zA-Z0-9_-]+)\.wav$#', $path, $m)) {
                        $audioUrl = '/api/station/' . $stationId . '/ai-announcers/interventions/' . $m[1] . '/audio';
                    } elseif (preg_match('#/mcast-ai-manual-queued/([a-f0-9]{16})\.wav$#', $path, $m)) {
                        $audioUrl = '/api/station/' . $stationId . '/ai-announcers/manual/' . $m[1] . '/audio';
                    }
                }
                $out[] = [
                    'id' => $id,
                    'stage' => $src['stage'],
                    'announcer_name' => (string)($entry['announcer_name'] ?? 'MCast IA'),
                    'type' => (string)($entry['type'] ?? 'auto'),
                    'is_manual' => !empty($entry['is_manual']),
                    'target_queue_id' => isset($entry['target_queue_id']) ? (int)$entry['target_queue_id'] : null,
                    'target_song_id' => (string)($entry['target_song_id'] ?? ''),
                    'mix_delay_seconds' => round((float)($entry['mix_delay_seconds'] ?? 0.0), 2),
                    'mix_duck_percent' => (int)round(((float)($entry['duck_gain'] ?? 0.20)) * 100),
                    'duration' => round((float)($entry['duration'] ?? 0.0), 2),
                    'file_ready' => $fileReady,
                    'audio_url' => $audioUrl,
                ];
            }
        }
        return $out;
    }

    /**
     * At Liquidsoap handoff for a real music track, check if a valid mixed_over_music voice WAV
     * is bound to $songId, revalidate announcer/file, mark played, and return overlay params.
     *
     * @return ?array{path: string, duck_gain: float, delay_seconds: float}
     */
    public function consumeMixedOverlayForSong(
        string $directory,
        string $timezone,
        string $songId,
        array $activePrograms = [],
        ?DateTimeImmutable $now = null,
        ?int $targetQueueId = null,
        ?string $actualPrevSongId = null,
    ): ?array {
        if ('' === $songId) {
            return null;
        }
        $pendingMap = $this->readPendingMap($directory);
        foreach ($pendingMap as $key => $entry) {
            if (
                ($entry['effective_mode'] ?? 'separated') === 'mixed_over_music'
                && ($entry['target_song_id'] ?? '') === $songId
                && (null === $targetQueueId || null === ($entry['target_queue_id'] ?? null) || (int)$entry['target_queue_id'] === $targetQueueId)
            ) {
                $path = (string)($entry['path'] ?? '');
                if ('' === $path) {
                    continue;
                }
                if (!empty($entry['is_manual'])) {
                    $this->removePending($directory, $path);
                    if (!is_file($path)) {
                        return null;
                    }
                    $this->recordSentOverlay($directory, $entry, $targetQueueId);
                    return [
                        'path' => $path,
                        'duck_gain' => (float)($entry['duck_gain'] ?? 0.20),
                        'delay_seconds' => (float)($entry['mix_delay_seconds'] ?? 0.0),
                        'id' => (string)($entry['id'] ?? ''),
                        'announcer_name' => (string)($entry['announcer_name'] ?? ''),
                        'text' => (string)($entry['text'] ?? ''),
                    ];
                }
                $ok = $this->verifyOrDiscard($directory, $timezone, $path, $songId, $now, $targetQueueId, $activePrograms, $actualPrevSongId);
                if ($ok) {
                    $this->recordSentOverlay($directory, $entry, $targetQueueId);
                    return [
                        'path' => $path,
                        'duck_gain' => (float)($entry['duck_gain'] ?? 0.20),
                        'delay_seconds' => (float)($entry['mix_delay_seconds'] ?? 1.0),
                        'id' => (string)($entry['id'] ?? ''),
                        'announcer_name' => (string)($entry['announcer_name'] ?? ''),
                        'text' => (string)($entry['text'] ?? ''),
                    ];
                }
            }
        }
        return null;
    }

    /**
     * Remember a separated intervention so Annotations can broadcast its text to
     * the public chat when the row actually plays.
     *
     * @param array{id: string, file: string, announcer_name: string, text: string} $meta
     */
    private function rememberInterventionMeta(string $directory, array $meta): void
    {
        $dir = $directory . '/mcast-ai-interventions';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }

        $path = $dir . '/interventions.json';
        $lock = @fopen($path . '.lock', 'c');
        if (false === $lock) {
            return;
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                return;
            }

            $items = is_file($path) ? json_decode((string)@file_get_contents($path), true) : [];
            if (!is_array($items)) {
                $items = [];
            }

            $items = array_values(array_filter(
                $items,
                static fn(mixed $item): bool => is_array($item) && is_file((string)($item['file'] ?? ''))
            ));
            $items[] = $meta;
            $items = array_slice($items, -200);

            $tmp = tempnam($dir, '.interventions-');
            if (false !== $tmp) {
                file_put_contents($tmp, json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                @chmod($tmp, 0600);
                rename($tmp, $path);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function findInterventionByPath(string $directory, string $audioPath): ?array
    {
        $clean = trim($audioPath);
        if ('' === $clean) {
            return null;
        }
        $metaFile = $directory . '/mcast-ai-interventions/interventions.json';
        if (!is_file($metaFile)) {
            return null;
        }
        $items = json_decode((string)@file_get_contents($metaFile), true);
        if (!is_array($items)) {
            return null;
        }
        foreach (array_reverse($items) as $item) {
            if (is_array($item) && (string)($item['file'] ?? $item['path'] ?? '') === $clean) {
                return $item;
            }
        }
        return null;
    }

    public const array EMOTIONAL_ANGLES = ['memória', 'saudade', 'cumplicidade', 'noite', 'reencontro', 'gratidão'];

    /**
     * Resolve effective speech length ('auto', 'short', 'medium', 'long') for an announcer.
     * In 'mix' mode, uses weighted random selection avoiding 3 consecutive identical lengths when possible.
     */
    public static function resolveSpeechLength(array $announcer, array $runtime = []): string
    {
        $mode = trim((string)($announcer['speech_length_mode'] ?? 'auto'));
        if (in_array($mode, ['auto', 'short', 'medium', 'long'], true)) {
            return $mode;
        }
        $weights = Store::normalizeSpeechMixWeights(
            is_array($announcer['speech_mix_weights'] ?? null) ? $announcer['speech_mix_weights'] : []
        );
        $aid = (string)($announcer['id'] ?? '');
        $recent = is_array($runtime['announcer_recent_lengths'][$aid] ?? null)
            ? array_values($runtime['announcer_recent_lengths'][$aid])
            : [];
        $blockedChoice = null;
        if (count($recent) >= 2 && $recent[count($recent) - 1] === $recent[count($recent) - 2]) {
            $blockedChoice = (string)$recent[count($recent) - 1];
        }
        $pool = [];
        foreach (['short', 'medium', 'long'] as $k) {
            $w = (int)($weights[$k] ?? 0);
            if ($w > 0 && $k !== $blockedChoice) {
                $pool[$k] = $w;
            }
        }
        if ([] === $pool) {
            foreach (['short', 'medium', 'long'] as $k) {
                $w = (int)($weights[$k] ?? 0);
                if ($w > 0) {
                    $pool[$k] = $w;
                }
            }
        }
        if ([] === $pool) {
            return 'short';
        }
        $total = array_sum($pool);
        $roll = random_int(1, $total);
        $acc = 0;
        foreach ($pool as $k => $w) {
            $acc += $w;
            if ($roll <= $acc) {
                return $k;
            }
        }
        return array_key_first($pool);
    }

    public static function shouldUseMusicBed(array $announcer, string $resolvedLength): bool
    {
        $bed = Store::normalizeMusicBed(is_array($announcer['music_bed'] ?? null) ? $announcer['music_bed'] : []);
        if (!$bed['enabled'] || '' === $bed['source_path']) {
            return false;
        }
        return match ($bed['apply_to']) {
            'all' => true,
            'medium_and_long' => in_array($resolvedLength, ['medium', 'long'], true),
            'intro_short_fallback' => false,
            default => 'long' === $resolvedLength,
        };
    }

    public static function hasMusicBed(array $announcer): bool
    {
        $bed = Store::normalizeMusicBed(
            is_array($announcer['music_bed'] ?? null) ? $announcer['music_bed'] : []
        );
        return $bed['enabled'] && '' !== trim((string)$bed['source_path']);
    }

    public static function resolveBedFilePath(string $stationMediaDir, array $bedCfg, string $lastBedFile = ''): ?string
    {
        $rel = trim((string)($bedCfg['source_path'] ?? ''));
        if ('' === $rel || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            return null;
        }
        $baseReal = realpath($stationMediaDir);
        if (false === $baseReal) {
            return null;
        }
        $candidate = rtrim($baseReal, '/') . '/' . ltrim($rel, '/');
        $allowedExt = ['mp3', 'wav', 'flac', 'ogg', 'm4a'];
        if (is_file($candidate)) {
            $real = realpath($candidate);
            $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            if (false !== $real && str_starts_with($real, $baseReal . '/') && in_array($ext, $allowedExt, true)) {
                return $real;
            }
            return null;
        }
        if (is_dir($candidate)) {
            $realDir = realpath($candidate);
            if (false === $realDir || (!str_starts_with($realDir, $baseReal . '/') && $realDir !== $baseReal)) {
                return null;
            }
            $files = [];
            foreach (scandir($realDir) ?: [] as $f) {
                if ('.' === $f || '..' === $f) {
                    continue;
                }
                $full = $realDir . '/' . $f;
                $real = realpath($full);
                $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                if (is_file($full) && false !== $real && str_starts_with($real, $baseReal . '/') && in_array($ext, $allowedExt, true)) {
                    $files[] = $real;
                }
            }
            if ([] === $files) {
                return null;
            }
            if (count($files) >= 2 && '' !== $lastBedFile) {
                $lastBase = basename($lastBedFile);
                $filtered = array_values(array_filter(
                    $files,
                    static fn(string $p): bool => basename($p) !== $lastBase
                ));
                if ([] !== $filtered) {
                    $files = $filtered;
                }
            }
            return $files[array_rand($files)];
        }
        return null;
    }

    /**
     * @param array<string, mixed> $bedCfg
     *
     * @return array{path: string, name: string, temp: bool}|null
     */
    private function resolveBedSource(
        ?Station $station,
        string $directory,
        array $bedCfg,
        string $lastBed
    ): ?array {
        $rel = trim((string)($bedCfg['source_path'] ?? ''));
        if ('' === $rel || str_contains($rel, '..') || str_starts_with($rel, '/')) {
            return null;
        }

        $localBase = dirname(rtrim($directory, '/')) . '/media';

        if (null !== $this->stationFilesystems && null !== $station) {
            try {
                $fs = $this->stationFilesystems->getMediaFilesystem($station);

                if ($fs->isLocal()) {
                    if ($fs->fileExists($rel)) {
                        return [
                            'path' => $fs->getLocalPath($rel),
                            'name' => $rel,
                            'temp' => false,
                        ];
                    }

                    if ($fs->directoryExists($rel)) {
                        $files = [];
                        foreach ($fs->listContents($rel, false) as $item) {
                            if (!$item instanceof FileAttributes) {
                                continue;
                            }
                            $ext = strtolower(pathinfo($item->path(), PATHINFO_EXTENSION));
                            if (in_array($ext, ['mp3', 'wav', 'flac', 'ogg', 'm4a'], true)) {
                                $files[] = $item->path();
                            }
                        }
                        if ([] === $files) {
                            return null;
                        }
                        if (count($files) >= 2 && '' !== $lastBed) {
                            $filtered = array_values(array_filter(
                                $files,
                                static fn(string $p): bool => $p !== $lastBed
                            ));
                            if ([] !== $filtered) {
                                $files = $filtered;
                            }
                        }
                        $selected = $files[array_rand($files)];

                        return [
                            'path' => $fs->getLocalPath($selected),
                            'name' => $selected,
                            'temp' => false,
                        ];
                    }

                    return null;
                }

                $selected = null;
                if ($fs->fileExists($rel)) {
                    $selected = $rel;
                } elseif ($fs->directoryExists($rel)) {
                    $files = [];
                    foreach ($fs->listContents($rel, false) as $item) {
                        if (!$item instanceof FileAttributes) {
                            continue;
                        }
                        $ext = strtolower(pathinfo($item->path(), PATHINFO_EXTENSION));
                        if (in_array($ext, ['mp3', 'wav', 'flac', 'ogg', 'm4a'], true)) {
                            $files[] = $item->path();
                        }
                    }
                    if ([] === $files) {
                        return null;
                    }
                    if (count($files) >= 2 && '' !== $lastBed) {
                        $filtered = array_values(array_filter(
                            $files,
                            static fn(string $p): bool => $p !== $lastBed
                        ));
                        if ([] !== $filtered) {
                            $files = $filtered;
                        }
                    }
                    $selected = $files[array_rand($files)];
                }

                if (null === $selected) {
                    return null;
                }

                $ext = strtolower(pathinfo($selected, PATHINFO_EXTENSION));
                $temp = $station->getRadioTempDir() . '/bed-' . bin2hex(random_bytes(4)) . '.' . $ext;
                $fs->download($selected, $temp);

                return [
                    'path' => $temp,
                    'name' => $selected,
                    'temp' => true,
                ];
            } catch (Throwable) {
                return null;
            }
        }

        $path = self::resolveBedFilePath($localBase, $bedCfg, $lastBed);

        return null === $path ? null : [
            'path' => $path,
            'name' => self::mediaRelativeName($localBase, $path),
            'temp' => false,
        ];
    }

    private static function mediaRelativeName(string $base, string $path): string
    {
        $prefix = rtrim($base, '/') . '/';
        if (str_starts_with($path, $prefix)) {
            return ltrim(substr($path, strlen($prefix)), '/');
        }

        return basename($path);
    }

    private function recordSentOverlay(string $directory, array $entry, ?int $targetQueueId): void
    {
        $file = $directory . '/mcast-ai-interventions/sent-overlays.json';
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $list = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
        if (!is_array($list)) {
            $list = [];
        }
        $now = time();
        // Keep only recent entries (30 min TTL) so stale records never linger.
        $list = array_values(array_filter(
            $list,
            static fn(mixed $item): bool => is_array($item) && (($now - (int)($item['sent_at'] ?? 0)) < 1800)
        ));
        $entry['target_queue_id'] = $targetQueueId ?? (isset($entry['target_queue_id']) ? (int)$entry['target_queue_id'] : null);
        $entry['sent_at'] = $now;
        $list[] = $entry;
        if (count($list) > 20) {
            $list = array_slice($list, -20);
        }
        file_put_contents($file, json_encode($list, JSON_THROW_ON_ERROR));
        @chmod($file, 0600);
    }

    private function synthesizeLocked(
        string $directory,
        string $targetPath,
        array $announcer,
        array $automation,
        array $context,
        string $deepseekKey,
        string $voiceKey,
        float $extraGainDb = 0.0,
        ?array $pairOverride = null,
    ): array {
        $targetDir = dirname($targetPath);
        if (!is_dir($targetDir) && !mkdir($targetDir, 0700, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Could not save the intervention audio.');
        }

        $lockPath = $directory . '/.mcast-ai-generation.lock';
        $lock = fopen($lockPath, 'c');
        if (false === $lock) {
            throw new RuntimeException('Could not acquire generation lock.');
        }
        chmod($lockPath, 0600);

        $input = null;
        $output = null;
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                throw new RuntimeException('Another voice generation is in progress.', 409);
            }

            $pair = $pairOverride ?? $this->textGenerator->generatePair($announcer, $automation, $context, $deepseekKey);
            $text = $pair['display_text'];
            $pronunciations = $this->store->read($directory)['pronunciations'] ?? [];
            $spokenText = PronunciationApplier::apply($pair['spoken_text'], $pronunciations, (string)($announcer['id'] ?? ''));
            if (is_array($context['request_announcement'] ?? null)) {
                $moderation = new RequestModerationService();
                if (
                    !$moderation->validateFinalScript($pair['display_text'])['ok']
                    || !$moderation->validateFinalScript($spokenText)['ok']
                ) {
                    throw new RuntimeException('final_script_moderation_blocked');
                }
            }
            $audio = $this->voiceGenerator->generate($announcer, $spokenText, $voiceKey);

            $input = tempnam($targetDir, '.ai-in-');
            $output = tempnam($targetDir, '.ai-out-');
            if (false === $input || false === $output || false === file_put_contents($input, $audio['bytes'])) {
                throw new RuntimeException('Could not save the intervention audio.');
            }

            $reverbEnabled = !isset($announcer['reverb_enabled']) || (bool)$announcer['reverb_enabled'];
            $reverbIntensity = isset($announcer['reverb_intensity'])
                ? (int)$announcer['reverb_intensity']
                : AudioChain::DEFAULT_REVERB_INTENSITY;

            $voiceGainDb = max(-12.0, min(18.0, (float)($announcer['voice_gain_db'] ?? 0.0) + $extraGainDb));
            $duration = AudioChain::processToWav($input, $output, $reverbEnabled, $reverbIntensity, 61, $voiceGainDb);

            chmod($output, 0640);
            if (!rename($output, $targetPath)) {
                throw new RuntimeException('Could not publish the intervention audio.');
            }
            $output = null;

            return [
                'text' => $text,
                'spoken_text' => $spokenText,
                'duration' => round((float)$duration, 2),
                'validation_fallback' => (bool)($pair['validation_fallback'] ?? false),
            ];
        } finally {
            foreach ([$input, $output] as $path) {
                if (is_string($path) && is_file($path)) {
                    @unlink($path);
                }
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function synthesizeDialogueLocked(
        string $directory,
        string $targetPath,
        array $primary,
        array $secondary,
        array $automation,
        array $context,
        string $deepseekKey,
        string $primaryVoiceKey,
        string $secondaryVoiceKey,
    ): array {
        $primaryName = trim((string)($primary['name'] ?? 'Locutor'));
        $secondaryName = trim((string)($secondary['name'] ?? 'Locutor'));

        $ctxA = $context;
        $ctxA['extra_strict_rule'] = "QUICK DIALOGUE OPENING with {$secondaryName}: open with one short, natural line or question addressed to {$secondaryName}. Do not close or hand off to the song yet. Maximum 18 words.";
        $pairA = $this->textGenerator->generatePair($primary, $automation, $ctxA, $deepseekKey);

        $ctxB = $context;
        $ctxB['extra_strict_rule'] = 'QUICK DIALOGUE REPLY to ' . $primaryName . ', who just said: "' . $pairA['display_text'] . '". Answer in one short sentence, then close and hand off to the song. Maximum 18 words.';
        $pairB = $this->textGenerator->generatePair($secondary, $automation, $ctxB, $deepseekKey);

        $targetDir = dirname($targetPath);
        $tempA = tempnam($targetDir, '.ai-dlg-a-');
        $tempB = tempnam($targetDir, '.ai-dlg-b-');
        if (false === $tempA || false === $tempB) {
            throw new RuntimeException('Could not create dialogue audio files.');
        }
        try {
            $resA = $this->synthesizeLocked($directory, $tempA, $primary, $automation, $ctxA, $deepseekKey, $primaryVoiceKey, 0.0, $pairA);
            $resB = $this->synthesizeLocked($directory, $tempB, $secondary, $automation, $ctxB, $deepseekKey, $secondaryVoiceKey, 0.0, $pairB);
            $process = new Process([
                'ffmpeg', '-y', '-i', $tempA, '-i', $tempB,
                '-filter_complex', '[0:a][1:a]concat=n=2:v=0:a=1[out]',
                '-map', '[out]', '-ar', '44100', '-ac', '2', $targetPath,
            ]);
            $process->setTimeout(60);
            $process->run();
            if (!$process->isSuccessful() || !is_file($targetPath)) {
                throw new RuntimeException('Could not join the two announcer voices.');
            }
            chmod($targetPath, 0640);
            return [
                'text' => $primaryName . ': ' . $pairA['display_text'] . "\n" . $secondaryName . ': ' . $pairB['display_text'],
                'spoken_text' => $pairA['spoken_text'] . ' ' . $pairB['spoken_text'],
                'duration' => round((float)$resA['duration'] + (float)$resB['duration'], 2),
                'dialogue' => true,
                'dialogue_partner_name' => $secondaryName,
            ];
        } finally {
            foreach ([$tempA, $tempB] as $path) {
                if (is_string($path) && is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }

    /**
     * Timer-driven program farewell: generate ahead (up to 6 min) and deliver at the program boundary.
     *
     * @return array{action: string, path: string, key: string}|null
     */
    public function triggerProgramFarewell(Station $station, string $timezone, DateTimeImmutable $now): ?array
    {
        $directory = $station->getRadioConfigDir();
        $tz = new DateTimeZone($timezone ?: 'UTC');
        $localNow = $now->setTimezone($tz);
        $program = $this->findProgramEndingSoon($station, $localNow, 6 * 60);
        if (null === $program) {
            return null;
        }

        [$playlist, $endTs] = $program;
        $config = $this->store->read($directory);
        $key = (string)$playlist->id . ':' . $localNow->format('Y-m-d') . ':' . $endTs;
        $state = $this->readFarewellState($directory);
        $entry = is_array($state[$key] ?? null) ? $state[$key] : null;
        if (is_array($entry) && !empty($entry['delivered'])) {
            return null;
        }

        $nowTs = $localNow->getTimestamp();
        if ($endTs > $nowTs) {
            if (null === $entry && ($endTs - $nowTs) <= 6 * 60) {
                $this->generateProgramFarewell($directory, $config, $playlist, $key, $localNow);
            }
            return null;
        }

        if ($endTs < $nowTs - 180) {
            return null;
        }
        $path = is_string($entry['path'] ?? null) ? $entry['path'] : '';
        if ('' === $path || !is_file($path)) {
            return null;
        }
        return ['action' => 'deliver', 'path' => $path, 'key' => $key];
    }

    public function confirmProgramFarewellDelivered(Station $station, array $result): void
    {
        $key = (string)($result['key'] ?? '');
        if ('' === $key) {
            return;
        }
        $state = $this->readFarewellState($station->getRadioConfigDir());
        if (isset($state[$key]) && is_array($state[$key])) {
            $state[$key]['delivered'] = true;
            $state[$key]['delivered_at'] = time();
            $this->writeFarewellState($station->getRadioConfigDir(), $state);
        }
    }

    /** @return array{0: \App\Entity\StationPlaylist, 1: int}|null */
    private function findProgramEndingSoon(Station $station, DateTimeImmutable $now, int $windowSeconds): ?array
    {
        $nowTs = $now->getTimestamp();
        $day = (int)$now->format('N');
        $best = null;
        foreach ($station->playlists as $playlist) {
            if (!$playlist->is_enabled || 'program' !== $playlist->category) {
                continue;
            }
            $cfg = is_array($playlist->program_config) ? $playlist->program_config : [];
            if ('recorded' === ($cfg['mode'] ?? null)) {
                continue;
            }
            foreach ($playlist->schedule_items as $sched) {
                $days = $sched->days;
                if ([] !== $days && !in_array($day, $days, true)) {
                    continue;
                }
                $startMin = intdiv($sched->start_time, 100) * 60 + ($sched->start_time % 100);
                $endMin = intdiv($sched->end_time, 100) * 60 + ($sched->end_time % 100);
                $start = $now->setTime(0, 0)->modify('+' . $startMin . ' minutes');
                $end = $now->setTime(0, 0)->modify('+' . $endMin . ' minutes');
                if ($endMin <= $startMin) {
                    $end = $end->modify('+1 day');
                }
                $endTs = $end->getTimestamp();
                $diff = $endTs - $nowTs;
                if ($diff < -180 || $diff > $windowSeconds) {
                    continue;
                }
                if ($diff < 0 && $nowTs < $start->getTimestamp()) {
                    continue;
                }
                if (null === $best || $endTs < $best[1]) {
                    $best = [$playlist, $endTs];
                }
            }
        }
        return $best;
    }

    private function generateProgramFarewell(
        string $directory,
        array $config,
        \App\Entity\StationPlaylist $playlist,
        string $key,
        DateTimeImmutable $localNow
    ): void {
        $announcerId = (string)($config['program_assignments'][(string)$playlist->id] ?? '');
        $announcer = $config['announcers'][$announcerId] ?? null;
        if (!is_array($announcer)) {
            return;
        }
        $voiceKey = (string)($config['keys'][$announcer['provider']] ?? '');
        $deepseekKey = (string)($config['keys']['deepseek'] ?? '');
        if ('' === $voiceKey || '' === $deepseekKey) {
            return;
        }

        $dir = $directory . '/mcast-ai-interventions';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            return;
        }
        $path = $dir . '/farewell-' . substr(hash('sha256', $key), 0, 16) . '.wav';
        if (is_file($path) && filesize($path) > 0) {
            return;
        }

        $context = [
            'artist' => '',
            'title' => '',
            'program_name' => (string)$playlist->name,
            'station_time' => $localNow->format('H:i'),
            'is_farewell' => true,
            'is_program_shift' => true,
            'next_announcer_name' => '',
            'next_return_text' => '',
            'resolved_speech_length' => 'medium',
            'delivery_mode' => 'separated',
            'include_time' => false,
            'time_only' => false,
            'include_name' => false,
            'include_greeting' => false,
            'greeting_period' => '',
            'recent_scripts' => self::recentScripts($config['history'] ?? []),
        ];
        $result = $this->synthesizeLocked(
            $directory,
            $path,
            $announcer,
            $config['automation'] ?? Store::defaultAutomation(),
            $context,
            $deepseekKey,
            $voiceKey,
        );
        $state = $this->readFarewellState($directory);
        $state[$key] = [
            'path' => $path,
            'duration' => $result['duration'],
            'created_at' => time(),
            'delivered' => false,
            'program_id' => (int)$playlist->id,
            'announcer_name' => (string)($announcer['name'] ?? ''),
        ];
        $this->writeFarewellState($directory, $state);
    }

    private function readFarewellState(string $directory): array
    {
        $path = $directory . '/mcast-ai-farewell.json';
        if (!is_file($path)) {
            return [];
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeFarewellState(string $directory, array $state): void
    {
        $path = $directory . '/mcast-ai-farewell.json';
        $tmp = $path . '.tmp.' . getmypid();
        if (false === @file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL, LOCK_EX)) {
            return;
        }
        @chmod($tmp, 0600);
        @rename($tmp, $path);
    }

    /**
     * Remove old (>1 day) played/orphaned AI audio files at most once per day, preserving active pending/sent entries.
     */
    public function pruneOldAudioFiles(string $directory, int $retentionDays = 1): int
    {
        $data = $this->store->read($directory);
        $lastPrune = (int)($data['runtime']['last_audio_prune_at'] ?? 0);
        $now = time();
        if ($lastPrune > 0 && ($now - $lastPrune) < 86400) {
            return 0;
        }
        $this->store->updateRuntime($directory, ['last_audio_prune_at' => $now]);

        $cutoff = $now - ($retentionDays * 86400);

        // Drop pending entries whose audio is gone or has outlived the retention.
        // Otherwise queue-bound manual overlays would stay protected forever.
        $pendingMap = $this->readPendingMap($directory);
        $pendingChanged = false;
        foreach ($pendingMap as $key => $entry) {
            $path = is_array($entry) ? (string)($entry['path'] ?? '') : '';
            $mtime = '' !== $path && is_file($path) ? @filemtime($path) : false;

            if (false === $mtime || $mtime < $cutoff) {
                unset($pendingMap[$key]);
                $pendingChanged = true;
            }
        }
        if ($pendingChanged) {
            $this->writePendingMap($directory, $pendingMap);
        }

        $protected = [];
        foreach ([$directory . '/mcast-ai-interventions/pending.json', $directory . '/mcast-ai-interventions/sent-overlays.json'] as $pf) {
            if (!is_file($pf)) {
                continue;
            }
            $dec = json_decode((string)file_get_contents($pf), true);
            if (!is_array($dec)) {
                continue;
            }
            foreach ($dec as $entry) {
                if (is_array($entry) && !empty($entry['path'])) {
                    $protected[(string)$entry['path']] = true;
                }
            }
        }
        $removed = 0;
        foreach (['mcast-ai-interventions', 'mcast-ai-manual-queued', 'mcast-ai-manual-previews'] as $sub) {
            $dir = $directory . '/' . $sub;
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob($dir . '/*.wav') ?: [] as $file) {
                $base = basename($file);
                if ('pending.json' === $base || 'sent-overlays.json' === $base || isset($protected[$file])) {
                    continue;
                }
                $mtime = @filemtime($file);
                if (false !== $mtime && $mtime < $cutoff && @unlink($file)) {
                    $removed++;
                }
            }
        }
        return $removed;
    }

    private function pendingPath(string $directory): string
    {
        return $directory . '/mcast-ai-interventions/pending.json';
    }

    private function readPendingMap(string $directory): array
    {
        $path = $this->pendingPath($directory);
        if (!is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($decoded)) {
            return [];
        }
        if (isset($decoded['path']) && is_string($decoded['path'])) {
            return [$decoded['path'] => $decoded];
        }
        return $decoded;
    }

    private function putPending(string $directory, array $record): void
    {
        $map = $this->readPendingMap($directory);
        $map[(string)$record['path']] = $record;
        $this->writePendingMap($directory, $map);
    }

    /**
     * @param array<string, array<string, mixed>> $map
     */
    private function writePendingMap(string $directory, array $map): void
    {
        $path = $this->pendingPath($directory);
        $dir = dirname($path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        $lock = @fopen($path . '.lock', 'c');
        if (false === $lock) {
            throw new RuntimeException('Cannot lock the AI pending map.');
        }

        try {
            flock($lock, LOCK_EX);
            $temporary = tempnam($dir, '.pending-');
            if (false === $temporary) {
                throw new RuntimeException('Cannot create the AI pending map.');
            }

            try {
                file_put_contents($temporary, json_encode($map, JSON_THROW_ON_ERROR));
                @chmod($temporary, 0600);
                rename($temporary, $path);
            } finally {
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function removePending(string $directory, string $interventionPath): void
    {
        $map = $this->readPendingMap($directory);
        unset($map[$interventionPath]);
        if ([] === $map) {
            $path = $this->pendingPath($directory);
            if (is_file($path)) {
                @unlink($path);
            }
            return;
        }
        $this->writePendingMap($directory, $map);
    }

    public static function detachPendingMixedOverlay(
        string $directory,
        int $queueId,
        string $songId = '',
        ?string $overlayId = null
    ): bool {
        $pendingFile = rtrim($directory, '/') . '/mcast-ai-interventions/pending.json';
        if (!is_file($pendingFile)) {
            return false;
        }
        $raw = @file_get_contents($pendingFile);
        $map = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($map) || [] === $map) {
            return false;
        }

        $removed = false;
        foreach ($map as $wavPath => $entry) {
            if (!is_array($entry) || 'mixed_over_music' !== ($entry['effective_mode'] ?? '')) {
                continue;
            }
            $matches = (null !== $overlayId && '' !== $overlayId && (string)($entry['id'] ?? '') === $overlayId)
                || (isset($entry['target_queue_id']) && (int)$entry['target_queue_id'] === $queueId)
                || ('' !== $songId && !isset($entry['target_queue_id']) && (string)($entry['target_song_id'] ?? '') === $songId);
            if ($matches) {
                if (is_string($wavPath) && is_file($wavPath)) {
                    @unlink($wavPath);
                }
                unset($map[$wavPath]);
                $removed = true;
            }
        }

        if (!$removed) {
            return false;
        }

        if ([] === $map) {
            @unlink($pendingFile);
        } else {
            file_put_contents($pendingFile, json_encode($map, JSON_THROW_ON_ERROR));
            @chmod($pendingFile, 0600);
        }

        return true;
    }

    public static function greetingPeriod(array $automation, DateTimeImmutable $localNow): string
    {
        $min = ((int)$localNow->format('H') * 60) + (int)$localNow->format('i');
        $morning = ScheduleResolver::parseMinutes((string)($automation['greeting_morning_start'] ?? '05:00'));
        $afternoon = ScheduleResolver::parseMinutes((string)($automation['greeting_afternoon_start'] ?? '12:00'));
        $night = ScheduleResolver::parseMinutes((string)($automation['greeting_night_start'] ?? '18:00'));

        if ($min >= $morning && $min < $afternoon) {
            return 'morning';
        }
        if ($min >= $afternoon && $min < $night) {
            return 'afternoon';
        }
        return 'night';
    }

    private static function weekdayName(int $isoDay, string $language): string
    {
        $lang = strtolower(substr($language, 0, 2));
        if ('es' === $lang) {
            return [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'][$isoDay] ?? '';
        }
        if ('en' === $lang) {
            return [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'][$isoDay] ?? '';
        }
        return [1 => 'segunda-feira', 2 => 'terça-feira', 3 => 'quarta-feira', 4 => 'quinta-feira', 5 => 'sexta-feira', 6 => 'sábado', 7 => 'domingo'][$isoDay] ?? '';
    }

    /**
     * Precise time-of-day bucket used by every announcement path.
     *
     * @return array{key: string, label: string, range: string, language: string}
     */
    public static function timeOfDay(int $hour, string $language = 'pt-BR'): array
    {
        $hour = max(0, min(23, $hour));
        $lang = str_starts_with(strtolower($language), 'en')
            ? 'en'
            : (str_starts_with(strtolower($language), 'es') ? 'es' : 'pt');

        $key = match (true) {
            $hour <= 4 => 'late_night',
            5 === $hour || 6 === $hour => 'dawn',
            $hour <= 11 => 'morning',
            12 === $hour => 'noon',
            $hour <= 14 => 'early_afternoon',
            $hour <= 16 => 'mid_afternoon',
            17 === $hour => 'late_afternoon',
            $hour <= 22 => 'evening',
            default => 'late_evening',
        };

        $definitions = [
            'late_night' => ['pt' => 'madrugada', 'en' => 'late night', 'es' => 'madrugada', 'range' => '00:00–04:59'],
            'dawn' => ['pt' => 'amanhecer', 'en' => 'dawn', 'es' => 'amanecer', 'range' => '05:00–06:59'],
            'morning' => ['pt' => 'manhã', 'en' => 'morning', 'es' => 'mañana', 'range' => '07:00–11:59'],
            'noon' => ['pt' => 'meio-dia', 'en' => 'noon', 'es' => 'mediodía', 'range' => '12:00–12:59'],
            'early_afternoon' => ['pt' => 'início da tarde', 'en' => 'early afternoon', 'es' => 'inicio de la tarde', 'range' => '13:00–14:59'],
            'mid_afternoon' => ['pt' => 'meio da tarde', 'en' => 'mid-afternoon', 'es' => 'media tarde', 'range' => '15:00–16:59'],
            'late_afternoon' => ['pt' => 'fim da tarde', 'en' => 'late afternoon', 'es' => 'final de la tarde', 'range' => '17:00–17:59'],
            'evening' => ['pt' => 'noite', 'en' => 'evening', 'es' => 'noche', 'range' => '18:00–22:59'],
            'late_evening' => ['pt' => 'fim da noite', 'en' => 'late night', 'es' => 'final de la noche', 'range' => '23:00–23:59'],
        ];

        return [
            'key' => $key,
            'label' => $definitions[$key][$lang],
            'range' => $definitions[$key]['range'],
            'language' => $lang,
        ];
    }

    /**
     * @param array{key: string, label: string, range: string, language: string} $period
     */
    public static function timePeriodRule(array $period, DateTimeInterface $moment): string
    {
        $hour = (int)$moment->format('H');
        $rule = sprintf(
            'TIME-OF-DAY CONTRACT: The station local time is %s. The correct period label is "%s" (%s). NEVER use any other period label for this time.',
            $moment->format('H:i'),
            $period['label'],
            $period['range']
        );

        if ('mid_afternoon' !== $period['key']) {
            $rule .= ' In Portuguese, the phrase "meio da tarde" is reserved for 15:00–16:59; never use it at this hour.';
        }

        if (14 === $hour) {
            $rule .= ' At 14:xx it is still "início da tarde", not "meio da tarde".';
        }

        return $rule;
    }

    /**
     * @return array{day_part: string, time_period_key: string, time_period_rule: string, time_period_range: string}
     */
    private static function timeContext(DateTimeInterface $moment, array $announcer): array
    {
        $language = (string)($announcer['language'] ?? 'pt-BR');
        $period = self::timeOfDay((int)$moment->format('H'), $language);

        return [
            'day_part' => $period['label'],
            'time_period_key' => $period['key'],
            'time_period_rule' => self::timePeriodRule($period, $moment),
            'time_period_range' => $period['range'],
        ];
    }

    private static function dayPart(int $hour, string $language = 'pt-BR'): string
    {
        return self::timeOfDay($hour, $language)['label'];
    }

    /** @return list<string> */
    private static function recentScripts(array $history): array
    {
        $scripts = [];
        foreach ($history as $item) {
            $txt = trim((string)($item['text'] ?? ''));
            if ('' !== $txt) {
                $scripts[] = $txt;
                if (count($scripts) >= 12) {
                    break;
                }
            }
        }
        return $scripts;
    }

    public static function isTimeAnnouncementDue(array $ta, array $runtime, DateTimeImmutable $localNow, int $nowTs): bool
    {
        $isoDay = (int)$localNow->format('N');
        $weeklyMin = (($isoDay - 1) * 1440) + ((int)$localNow->format('H') * 60) + (int)$localNow->format('i');
        $inWindow = false;
        foreach (ScheduleResolver::toWeeklyIntervals([
            'days' => $ta['days'] ?? [1, 2, 3, 4, 5, 6, 7],
            'start_time' => (string)($ta['start_time'] ?? '06:00'),
            'end_time' => (string)($ta['end_time'] ?? '23:00'),
        ]) as [$start, $end]) {
            if ($weeklyMin >= $start && $weeklyMin < $end) {
                $inWindow = true;
                break;
            }
        }
        if (!$inWindow) {
            return false;
        }

        $lastTs = (int)($runtime['last_time_announced_at'] ?? 0);
        $mode = (string)($ta['mode'] ?? 'top_of_hour');
        $toleranceMin = max(1, (int)floor(((int)($ta['tolerance_seconds'] ?? 120)) / 60));
        $minute = (int)$localNow->format('i');

        if ('every_x_minutes' === $mode) {
            $interval = max(5, (int)($ta['interval_minutes'] ?? 30));
            return 0 === $lastTs || ($nowTs - $lastTs) >= ($interval * 60);
        }

        $targets = ('top_of_hour' === $mode)
            ? [0]
            : array_map('intval', is_array($ta['specific_minutes'] ?? null) ? $ta['specific_minutes'] : [0, 30]);

        $minCooldown = max(180, ((int)($ta['tolerance_seconds'] ?? 120)) * 2);
        if ($lastTs > 0 && ($nowTs - $lastTs) < $minCooldown) {
            return false;
        }

        foreach ($targets as $target) {
            // Fire ONLY at or after the target minute within tolerance (never prematurely before :00).
            $afterDiff = ($minute - $target + 60) % 60;
            if ($afterDiff <= $toleranceMin) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prefer the explicitly resolved program when present; otherwise pick the first active program
     * passed by AutoDJ so time-slot announcers still know which program is on air.
     *
     * @param ?array<string, mixed> $resolvedProgram
     * @param list<array<string, mixed>> $activePrograms
     * @return ?array<string, mixed>
     */
    private static function resolveActiveProgram(?array $resolvedProgram, array $activePrograms): ?array
    {
        if (is_array($resolvedProgram) && '' !== trim((string)($resolvedProgram['name'] ?? ''))) {
            return $resolvedProgram;
        }
        foreach ($activePrograms as $prog) {
            if (!is_array($prog)) {
                continue;
            }
            if (isset($prog['is_enabled']) && !$prog['is_enabled']) {
                continue;
            }
            if ('' !== trim((string)($prog['name'] ?? ''))) {
                return $prog;
            }
        }
        return null;
    }

    private static function applyProgramSettings(array $announcer, array $data, ?array $program): array
    {
        $programId = (int)($program['id'] ?? 0);
        if ($programId <= 0) {
            return $announcer;
        }
        $settings = $data['program_settings'][(string)$programId]
            ?? $data['program_settings'][$programId]
            ?? null;
        if (!is_array($settings)) {
            // The program is authoritative for the bed: no program settings means no bed,
            // even if an old announcer profile had one configured.
            $announcer['music_bed'] = Store::normalizeMusicBed([]);
            return $announcer;
        }
        foreach (['editorial_themes', 'language_guidelines', 'speech_length_mode', 'speech_mix_weights', 'music_bed', 'blocked_modules'] as $key) {
            if (array_key_exists($key, $settings)) {
                $announcer[$key] = $settings[$key];
            }
        }
        $tone = trim((string)($settings['tone_profile'] ?? ''));
        if ('' !== $tone && in_array($tone, Store::VALID_TONE_PROFILES, true)) {
            $announcer['tone_profile'] = $tone;
        }
        return $announcer;
    }

    /**
     * Test weather or traffic content source live (using the exact same logic as on-air breaks).
     *
     * @return array<string, mixed>
     */
    public function testContentSource(Station $station, string $directory, string $kind): array
    {
        $data = $this->store->read($directory);
        $sources = is_array($data['content_sources'] ?? null) ? $data['content_sources'] : [];
        $wxCfg = is_array($sources['weather'] ?? null) ? $sources['weather'] : [];
        $trCfg = is_array($sources['traffic'] ?? null) ? $sources['traffic'] : [];
        $ext = new ExternalContentService();

        if ('weather' === $kind) {
            if (empty($wxCfg['city']) || !isset($wxCfg['latitude'], $wxCfg['longitude'])) {
                return ['ok' => false, 'error' => 'Configure a cidade e coordenadas no módulo Tempo primeiro.'];
            }
            $wx = $ext->fetchWeather($directory, $wxCfg);
            if (null === $wx) {
                return ['ok' => false, 'error' => 'Não foi possível obter dados do provedor de Tempo (' . ($wxCfg['provider'] ?? 'met_norway') . '). Verifique se os termos foram aceitos.'];
            }
            $nowPart = sprintf('Em %s agora: %.0f°C (%s).', $wx['city'], $wx['temperature_c'], $wx['symbol']);
            $tmrPart = !empty($wx['tomorrow_summary']) ? (string)$wx['tomorrow_summary'] : '';
            $text = '' !== $tmrPart ? ($nowPart . ' ' . $tmrPart) : $nowPart;
            $listenerCities = [];
            if (!empty($wxCfg['listener_cities_enabled']) && null !== $this->em) {
                $maxL = max(1, min(3, (int)($wxCfg['listener_cities_max'] ?? 2)));
                $sameC = (bool)($wxCfg['listener_cities_same_country'] ?? true);
                $stC = strtoupper(trim((string)($station->country ?? '')));
if (strlen($stC) !== 2 && !empty($station->timezone)) {
    try {
        $tzLoc = (new \DateTimeZone((string)$station->timezone))->getLocation();
        $stC = strtoupper(trim((string)($tzLoc['country_code'] ?? '')));
    } catch (\Throwable) {
    }
}
                $sql = "SELECT location_city, location_region, AVG(location_lat) AS lat, AVG(location_lon) AS lon, COUNT(*) AS cnt "
                    . "FROM listener WHERE station_id = :sid AND timestamp_end IS NULL "
                    . "AND location_city IS NOT NULL AND location_city != '' AND location_lat IS NOT NULL AND location_lon IS NOT NULL ";
                $params = ['sid' => $station->id];
                if ($sameC && strlen($stC) === 2) {
                    $sql .= "AND UPPER(location_country) = :cc ";
                    $params['cc'] = $stC;
                }
                $sql .= "GROUP BY location_city, location_region ORDER BY cnt DESC LIMIT 10";
                $rows = $this->em->getConnection()->fetchAllAssociative($sql, $params);
                $baseNorm = mb_strtolower(trim((string)$wx['city']));
                foreach ($rows as $row) {
                    if (count($listenerCities) >= $maxL) {
                        break;
                    }
                    $cName = trim((string)($row['location_city'] ?? ''));
                    if ($cName === '' || ($baseNorm !== '' && str_contains($baseNorm, mb_strtolower($cName)))) {
                        continue;
                    }
                    $cLabel = !empty($row['location_region']) ? ($cName . ', ' . trim((string)$row['location_region'])) : $cName;
                    $lWx = $ext->fetchWeather($directory, [
                        'provider' => $wxCfg['provider'] ?? 'met_norway',
                        'terms_accepted' => $wxCfg['terms_accepted'] ?? false,
                        'city' => $cLabel,
                        'latitude' => (float)$row['lat'],
                        'longitude' => (float)$row['lon'],
                    ]);
                    if (null !== $lWx) {
                        $listenerCities[] = sprintf('%s %.0f°C (%s)', $lWx['city'], $lWx['temperature_c'], $lWx['symbol']);
                    }
                }
                if ([] !== $listenerCities) {
                    $text .= ' Ouvintes sintonizados agora em: ' . implode(', ', $listenerCities) . '.';
                }
            }
            return [
                'ok' => true,
                'source_name' => (string)($wx['source_name'] ?? 'Tempo'),
                'text' => $text,
                'listener_cities' => $listenerCities,
            ];
        }

        if ('traffic' === $kind) {
            if (($trCfg['provider'] ?? '') !== 'tomtom' || trim((string)($trCfg['api_key'] ?? '')) === '') {
                return ['ok' => false, 'error' => 'Selecione o provedor TomTom e informe sua Chave API antes de testar.'];
            }
            $trParts = [];
            $listenerCities = [];
            if (!empty($trCfg['listener_cities_enabled']) && null !== $this->em) {
                $maxL = max(1, min(3, (int)($trCfg['listener_cities_max'] ?? 2)));
                $sameC = (bool)($trCfg['listener_cities_same_country'] ?? true);
                $stC = strtoupper(trim((string)($station->country ?? '')));
if (strlen($stC) !== 2 && !empty($station->timezone)) {
    try {
        $tzLoc = (new \DateTimeZone((string)$station->timezone))->getLocation();
        $stC = strtoupper(trim((string)($tzLoc['country_code'] ?? '')));
    } catch (\Throwable) {
    }
}
                $sql = "SELECT location_city, location_region, AVG(location_lat) AS lat, AVG(location_lon) AS lon, COUNT(*) AS cnt "
                    . "FROM listener WHERE station_id = :sid AND timestamp_end IS NULL "
                    . "AND location_city IS NOT NULL AND location_city != '' AND location_lat IS NOT NULL AND location_lon IS NOT NULL ";
                $params = ['sid' => $station->id];
                if ($sameC && strlen($stC) === 2) {
                    $sql .= "AND UPPER(location_country) = :cc ";
                    $params['cc'] = $stC;
                }
                $sql .= "GROUP BY location_city, location_region ORDER BY cnt DESC LIMIT 10";
                $rows = $this->em->getConnection()->fetchAllAssociative($sql, $params);
                foreach ($rows as $row) {
                    if (count($trParts) >= $maxL) {
                        break;
                    }
                    $cName = trim((string)($row['location_city'] ?? ''));
                    if ($cName === '') {
                        continue;
                    }
                    $cLabel = !empty($row['location_region']) ? ($cName . ', ' . trim((string)$row['location_region'])) : $cName;
                    $lTr = $ext->fetchTraffic(array_merge($trCfg, [
                        'city' => $cLabel,
                        'latitude' => (float)$row['lat'],
                        'longitude' => (float)$row['lon'],
                    ]), $directory, $wxCfg);
                    if (null !== $lTr && !empty($lTr['text'])) {
                        $trParts[] = (string)$lTr['text'];
                        $listenerCities[] = $cLabel;
                    }
                }
            }
            if ([] !== $trParts) {
                return [
                    'ok' => true,
                    'source_name' => 'TomTom Traffic',
                    'text' => 'Ouvintes conectados agora — ' . implode(' ', $trParts),
                    'listener_cities' => $listenerCities,
                ];
            }
            $tr = $ext->fetchTraffic($trCfg, $directory, $wxCfg);
            if (null === $tr || empty($tr['text'])) {
                return ['ok' => false, 'error' => 'TomTom não retornou dados. Verifique a chave API e as coordenadas da cidade base.'];
            }
            return [
                'ok' => true,
                'source_name' => 'TomTom Traffic',
                'text' => (string)$tr['text'],
                'listener_cities' => [],
            ];
        }

        return ['ok' => false, 'error' => 'Tipo de teste inválido.'];
    }
}
