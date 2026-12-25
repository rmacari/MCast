<?php

declare(strict_types=1);

namespace App\Radio\AutoDJ;

use App\Cache\QueueLogCache;
use App\Container\EntityManagerAwareTrait;
use App\Container\LoggerAwareTrait;
use App\Entity\Enums\PlaylistTypes;
use App\Entity\Repository\StationPlaylistMediaRepository;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\Station;
use App\Entity\StationPlaylist;
use App\Entity\StationQueue;
use App\Event\Radio\BuildQueue;
use App\Service\AiAnnouncers\InterventionService;
use App\Utilities\Time;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Monolog\Handler\TestHandler;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LogLevel;

/**
 * Public methods related to the AutoDJ Queue process.
 */
final class Queue
{
    use LoggerAwareTrait;
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly EventDispatcherInterface $dispatcher,
        private readonly StationQueueRepository $queueRepo,
        private readonly StationPlaylistMediaRepository $spmRepo,
        private readonly Scheduler $scheduler,
        private readonly QueueLogCache $queueLogCache,
        private readonly PlaylistIntroOutroResolver $introOutroResolver,
        private readonly InterventionService $aiInterventions
    ) {
    }

    public function buildQueue(Station $station): void
    {
        // Early-fail if the station is disabled.
        if (!$station->supportsAutoDjQueue()) {
            $this->logger->info('Cannot build queue: station does not support AutoDJ queue.');
            return;
        }

        // Adjust "expectedCueTime" time from current queue.
        $expectedCueTime = Time::nowUtc();

        // Get expected play time of each item.
        $currentSong = $station->current_song;
        if (null !== $currentSong) {
            $expectedPlayTime = $this->addDurationToTime(
                $station,
                $currentSong->timestamp_start,
                $currentSong->duration
            );

            if ($expectedPlayTime < $expectedCueTime) {
                $expectedPlayTime = $expectedCueTime;
            }
        } else {
            $expectedPlayTime = $expectedCueTime;
        }

        $maxQueueLength = max($station->backend_config->autodj_queue_length, 2);

        $upcomingQueue = $this->queueRepo->getUnplayedQueue($station);

        $lastSongId = null;
        $lastPlaylist = $this->resolveMainPlaylist($station, $currentSong?->playlist);
        $lastMusicArtist = '';
        $lastMusicTitle = '';
        $lastMusicSongId = '';
        if (null !== $currentSong && $currentSong->is_visible) {
            $curPl = $currentSong->playlist;
            $curMediaJingle = $currentSong->media instanceof \App\Entity\StationMedia && $currentSong->media->is_jingle;
            $curPlNonMusic = ($curPl instanceof StationPlaylist) && (
                $curPl->is_jingle
                || !in_array($curPl->category, ['music', 'program'], true)
                || (is_array($curPl->program_config) && 'recorded' === ($curPl->program_config['mode'] ?? null))
            );
            if (!$curMediaJingle && !$curPlNonMusic) {
                $lastMusicArtist = (string)($currentSong->artist ?? '');
                $lastMusicTitle = (string)($currentSong->title ?? '');
                $lastMusicSongId = (string)($currentSong->song_id ?? '');
            }
        }
        $queueLength = 0;

        foreach ($upcomingQueue as $queueRow) {
            if ($queueRow->sent_to_autodj) {
                $expectedCueTime = $this->addDurationToTime(
                    $station,
                    $queueRow->timestamp_cued,
                    $queueRow->duration
                );

                if (0 === $queueLength) {
                    $queueLength = 1;
                }
            } else {
                if (!$this->isQueueRowStillValid($station, $queueRow, $expectedPlayTime)) {
                    $this->restorePlaylistQueueSlot($queueRow);
                    $this->em->remove($queueRow);
                    continue;
                }

                $queueRow->timestamp_cued = $expectedCueTime;
                $expectedCueTime = $this->addDurationToTime($station, $expectedCueTime, $queueRow->duration);

                // Only append to queue length for uncued songs.
                $queueLength++;
            }

            $queueRow->timestamp_played = $expectedPlayTime;
            $this->em->persist($queueRow);

            $expectedPlayTime = $this->addDurationToTime($station, $expectedPlayTime, $queueRow->duration);

            $lastSongId = $queueRow->song_id;
            if ($this->isMusicQueueRow($queueRow)) {
                $lastMusicArtist = (string)($queueRow->artist ?? '');
                $lastMusicTitle = (string)($queueRow->title ?? '');
                $lastMusicSongId = (string)($queueRow->song_id ?? '');
            } elseif (!$this->isShortTransitionJingle($queueRow)) {
                $lastMusicArtist = '';
                $lastMusicTitle = '';
                $lastMusicSongId = '';
            }
            if (
                !$queueRow->force_hidden
                && $queueRow->is_visible
                && null === $queueRow->request
                && $this->isMainPlaylist($queueRow->playlist)
            ) {
                $lastPlaylist = $queueRow->playlist;
            }
        }

        $this->em->flush();

        // Build the remainder of the queue.
        while ($queueLength < $maxQueueLength) {
            $this->logger->debug(
                'Adding to station queue.',
                [
                    'now' => (string)$expectedPlayTime,
                ]
            );

            $expectedPlayTimeForSchedule = $this->scheduler->applyScheduleStartTolerance(
                $station,
                $expectedPlayTime
            );

            // Push another test handler specifically for this one queue task.
            $testHandler = new TestHandler(LogLevel::DEBUG, true);
            $this->logger->pushHandler($testHandler);

            if (!$expectedPlayTimeForSchedule->equalTo($expectedPlayTime)) {
                $toleranceSeconds = Scheduler::SCHEDULE_START_TOLERANCE_SECONDS;
                $this->logger->debug(
                    "Checking schedules {$toleranceSeconds}s after expected play time as a schedule starts by then.",
                    [
                        'expected_play_time' => (string) $expectedPlayTime,
                        'schedule_check_time' => (string) $expectedPlayTimeForSchedule,
                    ]
                );
            }

            $event = new BuildQueue(
                $station,
                $expectedCueTime,
                $expectedPlayTimeForSchedule,
                $lastSongId
            );

            try {
                $this->dispatcher->dispatch($event);
            } finally {
                $this->logger->popHandler();
            }

            $nextSongs = $event->getNextSongs();

            if (empty($nextSongs)) {
                $this->em->flush();
                break;
            }

            $deferredAiPrepares = [];
            $nextSongs = $this->introOutroResolver->wrapQueueRows($station, $nextSongs, $lastPlaylist);
            $nextSongs = $this->prependAiInterventionIfEligible(
                $station,
                $nextSongs,
                $expectedPlayTime,
                $lastMusicArtist,
                $lastMusicTitle,
                $lastMusicSongId,
                $deferredAiPrepares
            );

            foreach ($nextSongs as $queueRow) {
                $queueRow->timestamp_cued = $expectedCueTime;
                $queueRow->timestamp_played = $expectedPlayTime;
                $queueRow->updateVisibility();
                $this->em->persist($queueRow);
                $this->em->flush();

                $objId = spl_object_id($queueRow);
                if (isset($deferredAiPrepares[$objId]) && null !== $queueRow->id) {
                    $req = $deferredAiPrepares[$objId];
                    $req['context']['target_queue_id'] = (int)$queueRow->id;
                    $this->aiInterventions->enqueuePrepareRequest(
                        $station->getRadioConfigDir(),
                        $req['context'],
                        $req['play_time_ts']
                    );
                }

                $this->queueLogCache->setLog($queueRow, $testHandler->getRecords());

                $lastSongId = $queueRow->song_id;
                if ($this->isMusicQueueRow($queueRow)) {
                    $lastMusicArtist = (string)($queueRow->artist ?? '');
                    $lastMusicTitle = (string)($queueRow->title ?? '');
                    $lastMusicSongId = (string)($queueRow->song_id ?? '');
                } elseif (!$this->isShortTransitionJingle($queueRow)) {
                    $lastMusicArtist = '';
                    $lastMusicTitle = '';
                    $lastMusicSongId = '';
                }
                if (
                    !$queueRow->force_hidden
                    && $queueRow->is_visible
                    && null === $queueRow->request
                    && $this->isMainPlaylist($queueRow->playlist)
                ) {
                    $lastPlaylist = $queueRow->playlist;
                }

                $expectedCueTime = $this->addDurationToTime(
                    $station,
                    $expectedCueTime,
                    $queueRow->duration
                );
                $expectedPlayTime = $this->addDurationToTime(
                    $station,
                    $expectedPlayTime,
                    $queueRow->duration
                );

                $queueLength++;
            }
        }
    }

    /**
     * @param Station $station
     * @return StationQueue[]|null
     */
    public function getInterruptingQueue(Station $station): ?array
    {
        // Early-fail if the station is disabled.
        if (!$station->supportsAutoDjQueue()) {
            $this->logger->notice('Cannot build queue: station does not support AutoDJ queue.');
            return null;
        }

        $tzObject = $station->getTimezoneObject();
        $expectedPlayTime = CarbonImmutable::now($tzObject);

        $this->logger->debug(
            'Fetching interrupting queue.',
            [
                'now' => (string)$expectedPlayTime,
            ]
        );

        // Push another test handler specifically for this one queue task.
        $testHandler = new TestHandler(LogLevel::DEBUG, true);
        $this->logger->pushHandler($testHandler);

        $event = new BuildQueue(
            $station,
            $expectedPlayTime,
            $expectedPlayTime,
            null,
            true
        );

        try {
            $this->dispatcher->dispatch($event);
        } finally {
            $this->logger->popHandler();
        }

        $nextSongs = $event->getNextSongs();

        if (empty($nextSongs)) {
            $this->em->flush();
            return null;
        }

        $nextSongs = $this->introOutroResolver->wrapQueueRows(
            $station,
            $nextSongs,
            $this->resolveMainPlaylist($station, null)
        );

        foreach ($nextSongs as $queueRow) {
            $queueRow->is_played = true;
            $queueRow->timestamp_cued = $expectedPlayTime;
            $queueRow->timestamp_played = $expectedPlayTime;
            $queueRow->updateVisibility();

            $this->em->persist($queueRow);
            $this->em->flush();

            $this->queueLogCache->setLog($queueRow, $testHandler->getRecords());

            $expectedPlayTime = $this->addDurationToTime(
                $station,
                $expectedPlayTime,
                $queueRow->duration
            );
        }

        return $nextSongs;
    }

    private function isMusicQueueRow(StationQueue $row): bool
    {
        if (null !== $row->auxiliary_kind || $row->force_hidden || !$row->is_visible || null === $row->media || $row->media->is_jingle) {
            return false;
        }

        $pl = $row->playlist;
        if ($pl instanceof StationPlaylist) {
            if ($pl->is_jingle || !in_array($pl->category, ['music', 'program'], true)) {
                return false;
            }
            if (is_array($pl->program_config) && 'recorded' === ($pl->program_config['mode'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function isShortTransitionJingle(StationQueue $row): bool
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
        if (null !== $row->auxiliary_kind || $row->force_hidden || !$row->is_visible) {
            return true;
        }
        if (null !== $row->media && $row->media->is_jingle) {
            return true;
        }
        return $pl instanceof StationPlaylist && ($pl->is_jingle || 'jingle' === $pl->category);
    }

    private function isMainPlaylist(?StationPlaylist $playlist): bool
    {
        if (!$playlist instanceof StationPlaylist) {
            return false;
        }

        if ($playlist->is_jingle || !in_array($playlist->category, ['music', 'program'], true)) {
            return false;
        }

        return !in_array(
            $playlist->type,
            [
                PlaylistTypes::OncePerXSongs,
                PlaylistTypes::OncePerXMinutes,
                PlaylistTypes::OncePerHour,
            ],
            true
        );
    }

    private function resolveMainPlaylist(Station $station, ?StationPlaylist $candidate): ?StationPlaylist
    {
        if ($this->isMainPlaylist($candidate)) {
            return $candidate;
        }

        $tempTypes = [
            PlaylistTypes::OncePerXSongs,
            PlaylistTypes::OncePerXMinutes,
            PlaylistTypes::OncePerHour,
        ];

        /** @var \App\Entity\SongHistory|null $recent */
        $recent = $this->em->createQuery(
            <<<'DQL'
                SELECT sh, p FROM App\Entity\SongHistory sh
                JOIN sh.playlist p
                WHERE sh.station = :station
                AND p.is_jingle = 0
                AND p.category IN ('music', 'program')
                AND p.type NOT IN (:tempTypes)
                ORDER BY sh.timestamp_start DESC
            DQL
        )->setParameter('station', $station)
            ->setParameter('tempTypes', array_map(static fn(PlaylistTypes $t): string => $t->value, $tempTypes))
            ->setMaxResults(1)
            ->getOneOrNullResult();

        return $recent?->playlist;
    }

    private function addDurationToTime(
        Station $station,
        DateTimeInterface $now,
        ?float $duration
    ): CarbonImmutable {
        $duration ??= 1;

        $startNext = $station->backend_config->getCrossfadeDuration();

        $now = CarbonImmutable::instance($now)->addSeconds($duration);
        return ($duration >= $startNext)
            ? $now->subMilliseconds((int)($startNext * 1000))
            : $now;
    }

    private function isQueueRowStillValid(
        Station $station,
        StationQueue $queueRow,
        CarbonImmutable $expectedPlayTime
    ): bool {
        $playlist = $queueRow->playlist;
        if (null === $playlist) {
            return true;
        }

        if (!$playlist->is_enabled) {
            return false;
        }

        // Intentionally only checking the playlists own schedule, a standalone queued group member
        // row is not removed when a group schedule window starts mid-queue.
        return $this->scheduler->isPlaylistScheduledToPlayNow(
            $playlist,
            $this->scheduler->applyScheduleStartTolerance($station, $expectedPlayTime),
            excludeSpecialRules: true
        );
    }

    /**
     * Re-queue the playlist media of a queue row that is dropped before it played.
     */
    private function restorePlaylistQueueSlot(StationQueue $queueRow): void
    {
        $playlist = $queueRow->playlist;
        $media = $queueRow->media;

        if ($playlist === null || $media === null) {
            return;
        }

        $spm = $this->spmRepo->findByPlaylistAndMedia($playlist, $media);

        if ($spm !== null) {
            $spm->is_queued = true;
            $this->em->persist($spm);
        }
    }

    /**
     * @param StationQueue[] $nextSongs
     * @return StationQueue[]
     */
    private function prependAiInterventionIfEligible(
        Station $station,
        array $nextSongs,
        CarbonImmutable $expectedPlayTime,
        string $priorArtist = '',
        string $priorTitle = '',
        string $priorSongId = '',
        array &$deferredAiPrepares = []
    ): array {
        if (empty($nextSongs)) {
            return $nextSongs;
        }

        $result = [];
        $cursorPlayTime = $expectedPlayTime;
        // Token economy mode: evaluate once per queue build (never DQL/write per track inside the loop).
        $aiPaused = $this->shouldPauseAiForNoHumans($station);

        foreach ($nextSongs as $row) {
            $pl = $row->playlist;
            $isNonMusic = ($pl instanceof StationPlaylist) && (
                $pl->is_jingle
                || !in_array($pl->category, ['music', 'program'], true)
            );
            $isAuxiliary = (null !== $row->auxiliary_kind);
            $isMediaJingle = null !== $row->media && $row->media->is_jingle;
            if ($isAuxiliary || $row->force_hidden || null === $row->media || $isNonMusic || $isMediaJingle) {
                $result[] = $row;
                $cursorPlayTime = $this->addDurationToTime($station, $cursorPlayTime, $row->duration);
                continue;
            }

            $isRecorded = ($pl instanceof StationPlaylist && is_array($pl->program_config) && 'recorded' === ($pl->program_config['mode'] ?? null));
            $activePrograms = $this->collectActivePrograms($station, $pl, $cursorPlayTime);

            $prevArtist = $priorArtist;
            $prevTitle = $priorTitle;
            $prevSongId = $priorSongId;
            for ($pIdx = count($result) - 1; $pIdx >= 0; $pIdx--) {
                $prevRow = $result[$pIdx];
                if ($this->isMusicQueueRow($prevRow)) {
                    $prevArtist = (string)($prevRow->artist ?? '');
                    $prevTitle = (string)($prevRow->title ?? '');
                    $prevSongId = (string)($prevRow->song_id ?? '');
                    break;
                }
                if (!$this->isShortTransitionJingle($prevRow)) {
                    $prevArtist = '';
                    $prevTitle = '';
                    $prevSongId = '';
                    break;
                }
            }

            // Token economy mode: skip AI speech when no human listeners are connected.
            if ($aiPaused) {
                $result[] = $row;
                $cursorPlayTime = $this->addDurationToTime($station, $cursorPlayTime, $row->duration);
                continue;
            }

            $dir = $station->getRadioConfigDir();
            $targetSongId = (string)$row->song_id;
            $targetQueueId = (isset($row->id) && $row->id > 0) ? (int)$row->id : null;
            $prepared = $this->aiInterventions->getReadyPendingForTrack($dir, $targetSongId, $targetQueueId);
            if (null === $prepared) {
                // Defer enqueue until after StationQueue row is flushed and target_queue_id is visible in DB.
                $introSeconds = $row->media->extra_metadata->intro_seconds;
                $deferredAiPrepares[spl_object_id($row)] = [
                    'play_time_ts' => $cursorPlayTime->getTimestamp(),
                    'context' => [
                        'target_song_id' => $targetSongId,
                        'request_id' => ($row->request instanceof \App\Entity\StationRequest) ? (int)$row->request->id : 0,
                        'artist' => (string)($row->artist ?? ''),
                        'title' => (string)($row->title ?? ''),
                        'previous_artist' => $prevArtist,
                        'previous_title' => $prevTitle,
                        'previous_song_id' => $prevSongId,
                        'intro_seconds' => $introSeconds,
                        'is_live' => (null !== $station->current_streamer),
                        'is_recorded_program' => $isRecorded,
                        'is_auxiliary' => false,
                        'active_programs' => $activePrograms,
                    ],
                ];
            }

            // Only insert a separate StationQueue row when effective_mode is 'separated'.
            // In 'mixed_over_music', the voice WAV is bound to the track via pendingMap and
            // mixed internally by Liquidsoap without adding an artificial queue item.
            if (null !== $prepared && ($prepared['effective_mode'] ?? 'separated') !== 'mixed_over_music') {
                $aiRow = self::buildSeparatedAiQueueRow($station, $row, $prepared);
                $result[] = $aiRow;
                $cursorPlayTime = $this->addDurationToTime($station, $cursorPlayTime, $aiRow->duration);
            }

            $result[] = $row;
            $cursorPlayTime = $this->addDurationToTime($station, $cursorPlayTime, $row->duration);
        }

        return $result;
    }

    /**
     * Builds a hidden StationQueue row for a separated-mode AI speech WAV bound to a target track.
     *
     * @param array<string, mixed> $prepared
     */
    public static function buildSeparatedAiQueueRow(Station $station, StationQueue $targetRow, array $prepared): StationQueue
    {
        $aiRow = new StationQueue($station, $targetRow);
        $aiRow->media = null;
        $aiRow->playlist = null;
        $aiRow->autodj_custom_uri = (string)$prepared['path'];
        $aiRow->duration = isset($prepared['duration']) ? (float)$prepared['duration'] : null;
        $aiRow->title = (string)($prepared['announcer_name'] ?? 'MCast IA');
        if (($prepared['type'] ?? 'auto') === 'request') {
            $reqName = trim((string)($prepared['requester_name'] ?? ''));
            $reqLabel = !empty($prepared['special_request'])
                ? 'Pedido de Ouvinte VIP'
                : 'Pedido do Ouvinte';
            $aiRow->artist = ('' !== $reqName) ? ($reqLabel . ' - ' . $reqName) : $reqLabel;
        } else {
            $modTag = match ((string)($prepared['content_module'] ?? '')) {
                'weather' => 'Tempo',
                'music_facts' => 'Fato Musical',
                'news' => 'Notícias',
                'sports' => 'Esportes',
                'cultural_trivia' => 'Curiosidade',
                'events' => 'Eventos',
                'station_campaigns' => 'Campanha',
                default => ($prepared['is_shift_intro'] ?? false)
                    ? 'Apresentação'
                    : (($prepared['is_farewell'] ?? false)
                        ? 'Despedida'
                        : (($prepared['include_time'] ?? false) ? 'Hora Certa' : '')),
            };
            $aiRow->artist = ('' !== $modTag) ? ('MCast IA - ' . $modTag) : 'MCast IA';
        }
        $aiRow->force_hidden = true;
        return $aiRow;
    }

    private function shouldPauseAiForNoHumans(Station $station): bool
    {
        try {
            $dir = $station->getRadioConfigDir();
            $aiStore = new \App\Service\AiAnnouncers\Store();
            $data = $aiStore->read($dir);
            $auto = is_array($data['automation'] ?? null) ? $data['automation'] : [];
            if (empty($auto['pause_when_no_humans'])) {
                return false;
            }

            $minHumans = max(1, (int)($auto['min_human_listeners'] ?? 1));
            $minSecs = max(0, (int)($auto['min_listener_seconds'] ?? 15));
            $graceSecs = max(0, (int)($auto['pause_grace_minutes'] ?? 5)) * 60;
            $extraBotsRaw = strtolower(trim((string)($auto['bot_user_agents'] ?? '')));
            $extraBots = '' !== $extraBotsRaw
                ? array_values(array_filter(array_map('trim', explode(',', $extraBotsRaw))))
                : [];
            $botIpsRaw = trim((string)($auto['bot_ips'] ?? ''));
            $botIps = '' !== $botIpsRaw
                ? array_values(array_filter(array_map('trim', explode(',', $botIpsRaw))))
                : [];

            // Auto-ignore MCast server external IP and active dashboard VU Meter client IPs
            $serverExtIp = trim((string)($this->em->getConnection()->fetchOne('SELECT external_ip FROM settings LIMIT 1') ?: ''));
            if ('' !== $serverExtIp) {
                $botIps[] = $serverExtIp;
            }
            $vuClientsFile = rtrim($dir, '/') . '/mcast-vu-clients.json';
            if (is_file($vuClientsFile)) {
                $vuClients = json_decode((string)@file_get_contents($vuClientsFile), true);
                if (is_array($vuClients)) {
                    $nowTs = time();
                    foreach ($vuClients as $vIp => $exp) {
                        if (is_string($vIp) && '' !== trim($vIp) && (int)$exp >= $nowTs) {
                            $botIps[] = trim($vIp);
                        }
                    }
                }
            }

            $defaultBotPatterns = [
                'bot', 'crawler', 'spider', 'curl', 'wget', 'python', 'ffmpeg', 'lavf',
                'mcast-netdiag', 'monitor', 'uptime', 'probe', 'headless', 'scrapy',
                'axios', 'node-fetch', 'go-http-client', 'java/', 'libwww', 'okhttp',
            ];
            $allPatterns = array_merge($defaultBotPatterns, $extraBots);

            $now = time();
            $rows = $this->em->createQuery(
                <<<'DQL'
                    SELECT l.listener_ip, l.listener_user_agent, l.timestamp_start
                    FROM App\Entity\Listener l
                    WHERE l.station = :station AND l.timestamp_end IS NULL
                DQL
            )->setParameter('station', $station)->getArrayResult();

            $humans = 0;
            $bots = 0;
            foreach ($rows as $r) {
                $ip = trim((string)($r['listener_ip'] ?? ''));
                $ua = strtolower(trim((string)($r['listener_user_agent'] ?? '')));
                $rawStart = $r['timestamp_start'] ?? null;
                if ($rawStart instanceof \DateTimeInterface) {
                    $startTs = $rawStart->getTimestamp();
                } elseif (is_numeric($rawStart)) {
                    $startTs = (int)$rawStart;
                } elseif (is_string($rawStart) && '' !== trim($rawStart)) {
                    $parsedTs = strtotime($rawStart);
                    $startTs = false !== $parsedTs ? $parsedTs : 0;
                } else {
                    $startTs = 0;
                }
                $isBot = ('' === $ua);
                if (!$isBot && '' !== $ip) {
                    // Auto-ignore private, loopback, Docker bridge, and reserved IPs
                    if (false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        $isBot = true;
                    }
                }
                if (!$isBot && '' !== $ip) {
                    foreach ($botIps as $bIp) {
                        if ('' !== $bIp && ($ip === $bIp || str_starts_with($ip, $bIp))) {
                            $isBot = true;
                            break;
                        }
                    }
                }
                if (!$isBot) {
                    foreach ($allPatterns as $pat) {
                        if ('' !== $pat && str_contains($ua, $pat)) {
                            $isBot = true;
                            break;
                        }
                    }
                }
                if ($isBot) {
                    $bots++;
                    continue;
                }
                if ($minSecs > 0 && ($startTs <= 0 || ($now - $startTs) < $minSecs)) {
                    continue;
                }
                $humans++;
            }

            $statePath = rtrim($dir, '/') . '/mcast-ai-economy-state.json';
            $prevState = is_file($statePath) ? (json_decode((string)@file_get_contents($statePath), true) ?: []) : [];
            $wasPaused = !empty($prevState['paused']);
            $lastHumanSeen = (int)($prevState['last_human_seen_at'] ?? 0);

            if ($humans >= $minHumans) {
                $lastHumanSeen = $now;
                $paused = false;
            } else {
                $paused = (0 === $lastHumanSeen) || (($now - $lastHumanSeen) >= $graceSecs);
            }

            @file_put_contents($statePath, json_encode([
                'paused' => $paused,
                'humans' => $humans,
                'bots' => $bots,
                'last_human_seen_at' => $lastHumanSeen,
                'wake_up_at' => ($wasPaused && !$paused) ? $now : ($prevState['wake_up_at'] ?? null),
                'updated_at' => $now,
            ], JSON_PRETTY_PRINT));

            return $paused;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Collect all currently active non-recorded programs sorted deterministically:
     * track's own program first, then shortest active window, then lowest playlist ID.
     *
     * @return list<array{id: int, name: string, is_enabled: bool, schedules: list<array<string, mixed>>}>
     */
    private function collectActivePrograms(
        Station $station,
        ?StationPlaylist $trackPlaylist,
        CarbonImmutable $moment
    ): array {
        $localMoment = $moment->setTimezone($station->getTimezoneObject());
        $curDay = (int)$localMoment->format('N');
        $curHhmm = ((int)$localMoment->format('H') * 100) + (int)$localMoment->format('i');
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
}
