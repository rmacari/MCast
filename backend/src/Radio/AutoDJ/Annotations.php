<?php

declare(strict_types=1);

namespace App\Radio\AutoDJ;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\CustomFieldRepository;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationMediaMetadata as Meta;
use App\Entity\StationPlaylist;
use App\Entity\StationQueue;
use App\Entity\StationRequest;
use App\Entity\SongHistory;
use App\Event\Radio\AnnotateNextSong;
use App\Radio\Backend\Liquidsoap\AutoCueCacheKey;
use App\Service\AiAnnouncers\InterventionService;
use App\Utilities\Time;
use App\Utilities\Types;
use Carbon\CarbonImmutable;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final class Annotations implements EventSubscriberInterface
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationQueueRepository $queueRepo,
        private readonly CustomFieldRepository $customFieldRepo,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly InterventionService $aiInterventions,
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getSubscribedEvents(): array
    {
        return [
            AnnotateNextSong::class => [
                ['annotateSongPath', 20],
                ['annotateForLiquidsoap', 15],
                ['addComputedAutoCueValues', 12],
                ['annotatePlaylist', 10],
                ['annotateRequest', 5],
                ['postAnnotation', -10],
            ],
        ];
    }

    /**
     * Pulls the next song from the AutoDJ, dispatches the AnnotateNextSong event and returns the built result.
     */
    public function annotateNextSong(
        Station $station,
        bool $asAutoDj = false,
    ): string {
        $chatBroadcastPayload = null;
        $prevTimestampCued = null;

        $selectAndClaim = function () use ($station, $asAutoDj, &$chatBroadcastPayload, &$prevTimestampCued): ?StationQueue {
            $queueRow = $this->queueRepo->getNextToSendToAutoDj($station);

            while (
                null !== $queueRow
                && is_string($queueRow->autodj_custom_uri)
                && str_contains($queueRow->autodj_custom_uri, '/mcast-ai-interventions/')
            ) {
                $upcoming = $this->queueRepo->getUnplayedQueue($station);
                $foundCurrent = false;
                $nextReal = null;
                foreach ($upcoming as $candidate) {
                    if ($candidate->id === $queueRow->id) {
                        $foundCurrent = true;
                        continue;
                    }
                    if ($foundCurrent) {
                        $nextReal = $candidate;
                        break;
                    }
                }
                $activePrograms = $this->collectActivePrograms($station, $nextReal?->playlist);
                $actualPrevSongId = $this->resolvePreviousNonJingleSongId($station, $upcoming, $queueRow);
                $isValid = $this->aiInterventions->verifyOrDiscard(
                    $station->getRadioConfigDir(),
                    ($station->timezone ?? '') ?: 'UTC',
                    $queueRow->autodj_custom_uri,
                    (string)($nextReal?->song_id ?? ''),
                    null,
                    null,
                    $activePrograms,
                    $actualPrevSongId
                );
                if ($isValid) {
                    if ($asAutoDj) {
                        $entry = $this->aiInterventions->findInterventionByPath(
                            $station->getRadioConfigDir(),
                            $queueRow->autodj_custom_uri
                        );
                        if (null !== $entry) {
                            $chatBroadcastPayload = [
                                'id' => (string)($entry['id'] ?? ''),
                                'announcer_name' => (string)($entry['announcer_name'] ?? ''),
                                'text' => (string)($entry['text'] ?? ''),
                                'path' => $queueRow->autodj_custom_uri,
                            ];
                        }
                    }
                    break;
                }
                $queueRow->is_played = true;
                $this->em->persist($queueRow);
                $this->em->flush();
                $queueRow = $this->queueRepo->getNextToSendToAutoDj($station);
            }

            if ($asAutoDj && $queueRow instanceof StationQueue) {
                $prevTimestampCued = $queueRow->timestamp_cued;
                $queueRow->sent_to_autodj = true;
                $queueRow->timestamp_cued = Time::nowUtc();
                $this->em->persist($queueRow);
                $this->em->flush();
            }

            return $queueRow;
        };

        if ($asAutoDj) {
            // Short transaction serialized on Station (FOR UPDATE), shared with AiAnnouncersPrepareTask.
            $queueRow = $this->em->wrapInTransaction(function () use ($station, $selectAndClaim): ?StationQueue {
                $this->em->createQuery('SELECT s.id FROM App\Entity\Station s WHERE s.id = :id')
                    ->setParameter('id', $station->id)
                    ->setLockMode(\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE)
                    ->getOneOrNullResult();
                return $selectAndClaim();
            });
        } else {
            $queueRow = $selectAndClaim();
        }

        if (null === $queueRow) {
            throw new RuntimeException('Queue is empty!');
        }

        try {
            $event = AnnotateNextSong::fromStationQueue($queueRow, $asAutoDj);
            $this->eventDispatcher->dispatch($event);

            // If a mixed_over_music AI voice WAV is bound to this real track, attach Liquidsoap annotations
            // ONLY on real AutoDJ handoff ($asAutoDj === true) so previews/checks never consume the overlay early.
            if ($asAutoDj && null !== $queueRow->media && '' !== (string)$queueRow->song_id) {
                $activePrograms = $this->collectActivePrograms($station, $queueRow->playlist);
                $upcoming = $this->queueRepo->getUnplayedQueue($station);
                $actualPrevSongId = $this->resolvePreviousNonJingleSongId($station, $upcoming, $queueRow);
                $overlay = $this->aiInterventions->consumeMixedOverlayForSong(
                    $station->getRadioConfigDir(),
                    ($station->timezone ?? '') ?: 'UTC',
                    (string)$queueRow->song_id,
                    $activePrograms,
                    null,
                    $queueRow->id,
                    $actualPrevSongId
                );
                if (null !== $overlay) {
                    $event->addAnnotations([
                        'liq_mcast_voice_path' => $overlay['path'],
                        'liq_mcast_voice_duck' => number_format($overlay['duck_gain'], 2, '.', ''),
                        'liq_mcast_voice_delay' => number_format($overlay['delay_seconds'], 2, '.', ''),
                    ]);
                }
            }

            $result = $event->buildAnnotations();
        } catch (\Throwable $e) {
            // Preserve failure/retry semantics: if annotation/dispatch fails after claim, revert sent_to_autodj
            // so the next retry can still deliver this track instead of skipping it.
            if ($asAutoDj && $this->em->isOpen()) {
                try {
                    $this->em->wrapInTransaction(function () use ($station, $queueRow, $prevTimestampCued): void {
                        $this->em->createQuery('SELECT s.id FROM App\Entity\Station s WHERE s.id = :id')
                            ->setParameter('id', $station->id)
                            ->setLockMode(\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE)
                            ->getOneOrNullResult();
                        $fresh = $this->em->find(StationQueue::class, $queueRow->id);
                        if ($fresh instanceof StationQueue && !$fresh->is_played) {
                            $fresh->sent_to_autodj = false;
                            if ($prevTimestampCued instanceof \DateTimeImmutable) {
                                $fresh->timestamp_cued = $prevTimestampCued;
                            }
                            $this->em->persist($fresh);
                            $this->em->flush();
                        }
                    });
                } catch (\Throwable) {
                    // Best-effort revert; always rethrow the original annotation error.
                }
            }
            throw $e;
        }

        // Run chat broadcast outside the Station DB lock and only after annotation succeeds.
        if ($asAutoDj && null !== $chatBroadcastPayload) {
            $this->broadcastAiInterventionToChat(
                $station,
                $chatBroadcastPayload,
                $this->estimateChatPlaybackDelay($station, $prevTimestampCued)
            );
        }

        return $result;
    }

    private function estimateChatPlaybackDelay(Station $station, ?\DateTimeInterface $prevTimestampCued = null): float
    {
        $queueDelay = ($prevTimestampCued instanceof \DateTimeInterface)
            ? max(0.0, (float)($prevTimestampCued->getTimestamp() - time()))
            : 0.0;

        try {
            /** @var SongHistory|null $current */
            $current = $this->em->createQuery(
                'SELECT sh FROM App\Entity\SongHistory sh WHERE sh.station = :station ORDER BY sh.timestamp_start DESC'
            )->setParameter('station', $station)
                ->setMaxResults(1)
                ->getOneOrNullResult();

            if (!$current instanceof SongHistory || null === $current->duration || $current->duration <= 0) {
                return $queueDelay;
            }

            $endTs = $current->timestamp_start->getTimestamp() + (int)round((float)$current->duration);
            return max($queueDelay, max(0.0, (float)($endTs - time())));
        } catch (\Throwable) {
            return $queueDelay;
        }
    }

    private function broadcastAiInterventionToChat(Station $station, array $entry, float $extraDelay): void
    {
        try {
            $cfg = $station->backend_config;
            $mode = (string)$cfg->public_chat_broadcast_ai_mode;
            if (!$cfg->public_chat_enabled || !in_array($mode, ['text', 'audio', 'both'], true)) {
                return;
            }
            $text = trim((string)($entry['text'] ?? $entry['display_text'] ?? $entry['spoken_text'] ?? ''));
            $path = trim((string)($entry['path'] ?? $entry['file'] ?? ''));
            $includeText = in_array($mode, ['text', 'both'], true) && '' !== $text;
            $includeAudio = in_array($mode, ['audio', 'both'], true) && '' !== $path && is_file($path);
            if (!$includeText && !$includeAudio) {
                return;
            }
            $voiceId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($entry['id'] ?? '')) ?: substr(hash('sha256', $path . '|' . time()), 0, 16);
            $configuredDelay = (int)$cfg->public_chat_broadcast_ai_delay_seconds;
            $postAirDelay = max(15, min(120, $configuredDelay > 0 ? $configuredDelay : 15));
            $waitUntilAir = (int)round(max(0.0, $extraDelay));
            $cliveDelay = 0;
            if ($cfg->external_processor_enabled) {
                $aiFile = $station->getRadioConfigDir() . '/mcast-ai-announcers.json';
                $aiRaw = is_file($aiFile) ? @file_get_contents($aiFile) : false;
                $aiData = is_string($aiRaw) ? json_decode($aiRaw, true) : null;
                if (is_array($aiData)) {
                    $cliveDelay = max(0, min(60, (int)($aiData['automation']['clive_delay_seconds'] ?? 0)));
                }
            }
            $author = trim((string)($entry['announcer_name'] ?? '')) ?: 'Locutor IA';
            $now = time();
            $publishAt = $now + $waitUntilAir + $cliveDelay + $postAirDelay;

            $chatStore = new \App\Service\PublicChat\PublicChatStore();
            $chatStore->appendMessage($station->getRadioConfigDir(), [
                'type' => 'ai',
                'author' => $author,
                'badge' => 'NO AR',
                'color' => '#ff5a1f',
                'text' => $includeText ? $text : '',
                'created_at' => $publishAt,
                'publish_at' => $publishAt,
                'audio_voice_id' => $voiceId,
                'audio_url' => $includeAudio ? '/api/station/' . $station->id . '/chat/voice/' . $voiceId : null,
                'audio_file' => $includeAudio ? $path : null,
            ]);
        } catch (\Throwable) {
            // Never disrupt AutoDJ playback if chat broadcast fails.
        }
    }

    private function broadcastAiInterventionToChatUnused(Station $station, array $entry, float $extraDelay): void
    {
        try {
            $cfg = $station->backend_config;
            $mode = (string)$cfg->public_chat_broadcast_ai_mode;
            if (!$cfg->public_chat_enabled || !in_array($mode, ['text', 'audio', 'both'], true)) {
                return;
            }
            $text = trim((string)($entry['text'] ?? $entry['display_text'] ?? $entry['spoken_text'] ?? ''));
            $path = trim((string)($entry['path'] ?? $entry['file'] ?? ''));
            $includeText = in_array($mode, ['text', 'both'], true) && '' !== $text;
            $includeAudio = in_array($mode, ['audio', 'both'], true) && '' !== $path && is_file($path);
            if (!$includeText && !$includeAudio) {
                return;
            }
            $voiceId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($entry['id'] ?? '')) ?: substr(hash('sha256', $path . '|' . time()), 0, 16);
            $delay = max(0, min(120, (int)$cfg->public_chat_broadcast_ai_delay_seconds)) + (int)round(max(0.0, $extraDelay));
            $author = trim((string)($entry['announcer_name'] ?? '')) ?: 'Locutor IA';
            $now = time();

            // The annotation can happen before the voice WAV exists. Never schedule
            // the chat from a time earlier than the generated audio file.
            if ('' !== $path && is_file($path)) {
                $mtime = (int)filemtime($path);
                if ($mtime > 0) {
                    $now = max($now, $mtime);
                }
            }
            $publishAt = $now + $delay;
            $schedRaw = trim((string)($entry['scheduled_at'] ?? ''));
            if ('' !== $schedRaw) {
                try {
                    $schedDt = new \DateTimeImmutable($schedRaw, $station->getTimezoneObject());
                    $schedTs = $schedDt->getTimestamp();
                    if ($schedTs > $publishAt && ($schedTs - $now) <= 600) {
                        $publishAt = $schedTs;
                    }
                } catch (\Throwable) {
                }
            }
            $chatStore = new \App\Service\PublicChat\PublicChatStore();
            $chatStore->appendMessage($station->getRadioConfigDir(), [
                'type' => 'ai',
                'author' => $author,
                'badge' => 'NO AR',
                'color' => '#ff5a1f',
                'text' => $includeText ? $text : '',
                'created_at' => $now,
                'publish_at' => $publishAt,
                'audio_voice_id' => $voiceId,
                'audio_url' => $includeAudio ? '/api/station/' . $station->id . '/chat/voice/' . $voiceId : null,
                'audio_file' => $includeAudio ? $path : null,
            ]);
        } catch (\Throwable) {
            // Never disrupt AutoDJ playback if chat broadcast fails.
        }
    }

    public function annotateSongPath(AnnotateNextSong $event): void
    {
        $media = $event->getMedia();
        if ($media instanceof StationMedia) {
            $event->setSongPath('media:' . ltrim($media->path, '/'));
        } else {
            $queue = $event->getQueue();
            if ($queue instanceof StationQueue) {
                $customUri = $queue->autodj_custom_uri;
                if (!empty($customUri)) {
                    $event->setSongPath($customUri);
                }
            }
        }
    }

    public function annotateForLiquidsoap(AnnotateNextSong $event): void
    {
        $station = $event->getStation();
        $media = $event->getMedia();
        if (null === $media) {
            $queue = $event->getQueue();
            $customUri = ($queue instanceof StationQueue) ? (string)($queue->autodj_custom_uri ?? '') : '';
            if (
                $station->backend_type->isEnabled()
                && '' !== $customUri
                && (str_contains($customUri, '/mcast-ai-manual-queued/') || str_contains($customUri, '/mcast-ai-interventions/'))
            ) {
                $event->addAnnotations([
                    'title' => $queue->title ?? 'Locução',
                    'artist' => $queue->artist ?? 'MCast IA',
                    'duration' => (float)($queue->duration ?? 0),
                    'sq_id' => $queue->id ?? null,
                    'jingle_mode' => 'true',
                ]);
            }
            return;
        }

        if (!$station->backend_type->isEnabled()) {
            return;
        }

        $duration = $media->length;

        $event->addAnnotations([
            'title' => $media->title,
            'artist' => $media->artist,
            'duration' => $duration,
            'song_id' => $media->song_id,
            'media_id' => $media->id,
            'sq_id' => $event->getQueue()?->id,
            ...$this->processAutocueAnnotations(
                $station,
                $media->extra_metadata->toArray(),
                $duration,
            ),
            ...$this->customFieldRepo->getCustomFields($media),
        ]);
    }

    public function addComputedAutoCueValues(AnnotateNextSong $event): void
    {
        $media = $event->getMedia();
        if (null === $media) {
            return;
        }

        $station = $event->getStation();
        if (!$station->backend_type->isEnabled()) {
            return;
        }

        if (!$station->backend_config->enable_auto_cue) {
            return;
        }

        $event->addAnnotations([
            'azuracast_cache_key' => (string) new AutoCueCacheKey($media->id, $media->mtime),
        ]);

        $computedValues = $this->getComputedAutoCueValues($media);
        if ($computedValues === null) {
            return;
        }

        $manualValues = array_filter(
            $media->extra_metadata->toArray() ?? [],
            fn(mixed $value): bool => $value !== null
        );

        $event->addAnnotations(
            $this->processAutocueAnnotations(
                $station,
                [...$computedValues, ...$manualValues],
                $media->length
            )
        );
    }

    /**
     * @param null|array<string, mixed> $metadata
     */
    private function processAutocueAnnotations(
        Station $station,
        ?array $metadata,
        float $duration,
    ): array {
        $annotations = array_filter(
            $metadata ?? [],
            fn($row) => $row !== null
        );

        // Intro metadata is only used for AI voice-over ramp timing, never as manual AutoCue override.
        unset($annotations[Meta::INTRO_SECONDS], $annotations[Meta::INTRO_SECONDS_SOURCE]);

        if (0 === count($annotations)) {
            return [];
        }

        // If cue_out is negative, it's relative to the end of the track; recompute to be relative to the start.
        if (
            isset($annotations[Meta::CUE_OUT])
            && $annotations[Meta::CUE_OUT] < 0.0
        ) {
            $cueOut = abs($annotations[Meta::CUE_OUT]);

            if (0.0 === $cueOut) {
                unset($annotations[Meta::CUE_OUT]);
            }

            if ($cueOut > $duration) {
                unset($annotations[Meta::CUE_OUT]);
            } else {
                $annotations[Meta::CUE_OUT] = max(0, $duration - $cueOut);
            }
        }

        // cue_out must be less than track duration.
        if (
            isset($annotations[Meta::CUE_OUT])
            && $annotations[Meta::CUE_OUT] > $duration
        ) {
            unset($annotations[Meta::CUE_OUT]);
        }

        // cue_in must be less than track duration.
        if (
            isset($annotations[Meta::CUE_IN])
            && $annotations[Meta::CUE_IN] > $duration
        ) {
            unset($annotations[Meta::CUE_IN]);
        }

        // Intro metadata is only used for AI voice-over ramp timing, never as manual AutoCue override.
        unset($annotations[Meta::INTRO_SECONDS], $annotations[Meta::INTRO_SECONDS_SOURCE]);

        if (0 === count($annotations)) {
            return [];
        }

        // Liquidsoap expects amplify to be in dB.
        if (isset($annotations[Meta::AMPLIFY])) {
            $amplify = trim((string) $annotations[Meta::AMPLIFY]);
            if (!str_ends_with($amplify, 'dB')) {
                $amplify .= ' dB';
            }

            $annotations[Meta::AMPLIFY] = $amplify;

            // If only amplify is specified, return just it to use it in other AutoCue/amplify functions.
            if (1 === count($annotations)) {
                return [
                    'liq_amplify' => $annotations[Meta::AMPLIFY],
                ];
            }
        }

        // Ensure default values for all annotations.
        $annotations[Meta::CUE_IN] ??= 0.0;
        $annotations[Meta::CUE_OUT] ??= $duration;

        // cue_out must always be greater than cue_in.
        if ($annotations[Meta::CUE_OUT] < $annotations[Meta::CUE_IN]) {
            $annotations[Meta::CUE_IN] = 0.0;
            $annotations[Meta::CUE_OUT] = $duration;
        }

        // start_next must be between cue_in and cue_out.
        if (isset($annotations[Meta::CROSS_START_NEXT])) {
            $startNext = $annotations[Meta::CROSS_START_NEXT];
            if (
                $startNext < $annotations[Meta::CUE_IN]
                || $startNext > $annotations[Meta::CUE_OUT]
            ) {
                unset($annotations[Meta::CROSS_START_NEXT]);
            }
        }

        $backendConfig = $station->backend_config;
        $defaultFade = $backendConfig->isCrossfadeEnabled()
            ? $backendConfig->crossfade
            : 0.0;

        $annotations[Meta::FADE_IN] ??= $defaultFade;
        $annotations[Meta::FADE_OUT] ??= $defaultFade;

        // MCast safety clamp: prevent runaway AutoCue fade/crossfade durations
        // from causing two tracks to play simultaneously.
        $maxFade = max(10.0, $defaultFade * 2.0);
        $trackPlayableLen = max(0.0, (float)$annotations[Meta::CUE_OUT] - (float)$annotations[Meta::CUE_IN]);
        if ($trackPlayableLen > 0.0) {
            $maxFade = min($maxFade, $trackPlayableLen * 0.25);
        }

        $fadeIn = max(0.0, min(Types::float($annotations[Meta::FADE_IN]), $maxFade));
        $fadeOut = max(0.0, min(Types::float($annotations[Meta::FADE_OUT]), $maxFade));

        $startNext = Types::floatOrNull($annotations[Meta::CROSS_START_NEXT] ?? null);
        if (null !== $startNext) {
            $minAllowedStartNext = max((float)$annotations[Meta::CUE_IN], (float)$annotations[Meta::CUE_OUT] - $maxFade);
            if ($startNext < $minAllowedStartNext) {
                $startNext = $minAllowedStartNext;
            }
        }

        return [
            'azuracast_autocue' => true,
            'liq_amplify' => Types::stringOrNull($annotations[Meta::AMPLIFY] ?? null),
            'autocue_cue_in' => Types::float($annotations[Meta::CUE_IN]),
            'autocue_cue_out' => Types::float($annotations[Meta::CUE_OUT]),
            'autocue_fade_in' => $fadeIn,
            'autocue_fade_out' => $fadeOut,
            'autocue_start_next' => $startNext,
        ];
    }

    public function annotatePlaylist(AnnotateNextSong $event): void
    {
        $playlist = $event->getPlaylist();
        $media = $event->getMedia();
        $queueRow = $event->getQueue();

        if (null !== $playlist) {
            $event->addAnnotations([
                'playlist_id' => $playlist->id,
            ]);
        }

        $isPlaylistJingle = $playlist instanceof StationPlaylist
            && ($playlist->is_jingle || 'jingle' === $playlist->category);
        $isMediaJingle = $media instanceof StationMedia && $media->is_jingle;
        $isHiddenQueueRow = $queueRow instanceof StationQueue && !$queueRow->is_visible;

        if ($isPlaylistJingle || $isMediaJingle || $isHiddenQueueRow) {
            $event->addAnnotations([
                'jingle_mode' => 'true',
            ]);
        }
    }

    public function annotateRequest(AnnotateNextSong $event): void
    {
        $request = $event->getRequest();
        if ($request instanceof StationRequest) {
            $event->addAnnotations([
                'request_id' => $request->id,
            ]);
        }
    }

    public function postAnnotation(AnnotateNextSong $event): void
    {
        if (!$event->isAsAutoDj()) {
            return;
        }

        $queueRow = $event->getQueue();
        if ($queueRow instanceof StationQueue) {
            $queueRow->sent_to_autodj = true;
            $queueRow->timestamp_cued = Time::nowUtc();
            $this->em->persist($queueRow);
            $this->em->flush();
        }
    }

    /**
     * @return ?array<string, float>
     */
    private function getComputedAutoCueValues(StationMedia $media): ?array
    {
        $computedAutoCue = $media->computed_auto_cue;
        if ($computedAutoCue === null || !$computedAutoCue->isValidFor($media->mtime)) {
            return null;
        }

        return $computedAutoCue->values;
    }

    /**
     * Collect all currently active non-recorded programs sorted deterministically:
     * track's own program first, then shortest active window, then lowest playlist ID.
     *
     * @return list<array{id: int, name: string, is_enabled: bool, schedules: list<array<string, mixed>>}>
     */
    private function collectActivePrograms(Station $station, ?StationPlaylist $trackPlaylist): array
    {
        $moment = CarbonImmutable::now($station->getTimezoneObject());
        $curDay = (int)$moment->format('N');
        $curHhmm = ((int)$moment->format('H') * 100) + (int)$moment->format('i');
        $collected = [];

        foreach ($station->playlists as $candPl) {
            if (!$candPl->is_enabled || 'program' !== $candPl->category || !is_array($candPl->program_config)) {
                continue;
            }
            if ('recorded' === ($candPl->program_config['mode'] ?? null)) {
                continue;
            }

            $isTrackPl = ($trackPlaylist instanceof StationPlaylist && $candPl->id === $trackPlaylist->id);
            $matchingSchedules = [];
            $allSchedules = [];
            $minWindow = PHP_INT_MAX;

            foreach ($candPl->schedule_items as $sched) {
                $days = $sched->days;
                if ([] === $days) {
                    $days = [1, 2, 3, 4, 5, 6, 7];
                }
                $startH = intdiv($sched->start_time, 100);
                $startM = $sched->start_time % 100;
                $endH = intdiv($sched->end_time, 100);
                $endM = $sched->end_time % 100;
                $startMin = ($startH * 60) + $startM;
                $endMin = ($endH * 60) + $endM;
                $validTime = ($startH >= 0 && $startH <= 23 && $startM >= 0 && $startM <= 59
                    && $endH >= 0 && $endH <= 23 && $endM >= 0 && $endM <= 59
                    && $startMin !== $endMin);

                $schedEntry = $validTime ? [
                    'id' => 'prog_sched_' . (string)($sched->id ?? count($allSchedules)),
                    'days' => $days,
                    'start_time' => sprintf('%02d:%02d', $startH, $startM),
                    'end_time' => sprintf('%02d:%02d', $endH, $endM),
                ] : null;
                if (null !== $schedEntry) {
                    $allSchedules[] = $schedEntry;
                }

                if (!in_array($curDay, $days, true)) {
                    continue;
                }
                $sStart = $sched->start_time;
                $sEnd = $sched->end_time;
                $inWindow = ($sStart <= $sEnd)
                    ? ($curHhmm >= $sStart && $curHhmm < $sEnd)
                    : ($curHhmm >= $sStart || $curHhmm < $sEnd);
                if ($inWindow) {
                    $windowMin = ($sStart <= $sEnd) ? ($endMin - $startMin) : ((1440 - $startMin) + $endMin);
                    if ($windowMin > 0 && $windowMin < $minWindow) {
                        $minWindow = $windowMin;
                    }
                    if (null !== $schedEntry) {
                        $matchingSchedules[] = $schedEntry;
                    }
                }
            }

            if (!$isTrackPl && [] === $matchingSchedules && $minWindow === PHP_INT_MAX) {
                continue;
            }

            $collected[] = [
                'id' => (int)$candPl->id,
                'name' => (string)$candPl->name,
                'is_enabled' => (bool)$candPl->is_enabled,
                'schedules' => [] !== $matchingSchedules ? $matchingSchedules : $allSchedules,
                '_is_track' => $isTrackPl ? 1 : 0,
                '_window' => $minWindow,
            ];
        }

        usort($collected, static function (array $a, array $b): int {
            return ($b['_is_track'] <=> $a['_is_track'])
                ?: ($a['_window'] <=> $b['_window'])
                ?: ($a['id'] <=> $b['id']);
        });

        return array_map(static function (array $p): array {
            unset($p['_is_track'], $p['_window']);
            return $p;
        }, $collected);
    }

    /**
     * Scan backwards from $targetRow in the upcoming queue (skipping short transition jingles
     * and hidden auxiliary/AI rows) to find the actual immediately preceding non-jingle track song_id.
     *
     * @param StationQueue[] $upcoming
     */
    private function resolvePreviousNonJingleSongId(Station $station, array $upcoming, StationQueue $targetRow): string
    {
        $targetIdx = null;
        foreach ($upcoming as $idx => $candidate) {
            if ($candidate->id === $targetRow->id) {
                $targetIdx = $idx;
                break;
            }
        }
        if (null !== $targetIdx) {
            for ($i = $targetIdx - 1; $i >= 0; $i--) {
                $prev = $upcoming[$i];
                if (is_string($prev->autodj_custom_uri) && str_contains($prev->autodj_custom_uri, '/mcast-ai-interventions/')) {
                    continue;
                }
                if ($this->isShortTransitionJingleRow($prev)) {
                    continue;
                }
                return (string)($prev->song_id ?? '');
            }
        }

        return (string)($station->current_song?->song_id ?? '');
    }

    private function isShortTransitionJingleRow(StationQueue $row): bool
    {
        $pl = $row->playlist;
        if ($pl instanceof StationPlaylist && is_array($pl->program_config) && 'recorded' === ($pl->program_config['mode'] ?? null)) {
            return false;
        }
        if ($pl instanceof StationPlaylist && 'commercial' === $pl->category) {
            return false;
        }
        if (null !== $row->duration && $row->duration > 30.0) {
            return false;
        }
        if (!$row->is_visible || $row->force_hidden || null !== $row->auxiliary_kind) {
            return true;
        }
        if ($row->media instanceof StationMedia && $row->media->is_jingle) {
            return true;
        }
        return $pl instanceof StationPlaylist && ($pl->is_jingle || 'jingle' === $pl->category);
    }
}
