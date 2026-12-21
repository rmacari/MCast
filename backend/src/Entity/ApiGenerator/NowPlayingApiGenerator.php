<?php

declare(strict_types=1);

namespace App\Entity\ApiGenerator;

use App\Cache\NowPlayingCache;
use App\Container\LoggerAwareTrait;
use App\Entity\Api\NowPlaying\CurrentSong;
use App\Entity\Api\NowPlaying\Listeners;
use App\Entity\Api\NowPlaying\Live;
use App\Entity\Api\NowPlaying\NowPlaying;
use App\Entity\Api\ResolvableUrl;
use App\Entity\Repository\SongHistoryRepository;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\Repository\StationStreamerBroadcastRepository;
use App\Entity\Song;
use App\Entity\SongHistory as SongHistoryEntity;
use App\Entity\Station;
use App\Entity\StationPlaylist;
use App\Entity\StationQueue;
use App\Http\Router;
use App\Radio\Adapters;
use Carbon\CarbonImmutable;
use Exception;
use GuzzleHttp\Psr7\Uri;
use NowPlaying\Result\Result;
use Psr\Http\Message\UriInterface;
use RuntimeException;

final class NowPlayingApiGenerator
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly SongApiGenerator $songApiGenerator,
        private readonly SongHistoryApiGenerator $songHistoryApiGenerator,
        private readonly StationApiGenerator $stationApiGenerator,
        private readonly StationQueueApiGenerator $stationQueueApiGenerator,
        private readonly SongHistoryRepository $historyRepo,
        private readonly StationQueueRepository $queueRepo,
        private readonly StationStreamerBroadcastRepository $broadcastRepo,
        private readonly Adapters $adapters,
        private readonly Router $router,
        private readonly NowPlayingCache $nowPlayingCache
    ) {
    }

    public function __invoke(
        Station $station,
        Result $npResult,
        ?NowPlaying $npOld
    ): NowPlaying {
        $baseUri = new Uri('');

        // Only update songs directly from NP results if we're not getting them fed to us from the backend.
        $updateSongFromNowPlaying = !$station->backend_type->isEnabled();

        if ($updateSongFromNowPlaying && empty($npResult->currentSong->text)) {
            return $this->offlineApi($station, $baseUri);
        }

        $np = new NowPlaying();

        if ($updateSongFromNowPlaying) {
            $np->is_online = $npResult->meta->online;
        } else {
            $np->is_online = $this->adapters->getBackendAdapter($station)?->isRunning($station) ?? false;
        }

        $np->station = $this->stationApiGenerator->__invoke($station, $baseUri);
        $np->listeners = new Listeners(
            total: $npResult->listeners->total,
            unique: $npResult->listeners->unique
        );

        try {
            if (
                $updateSongFromNowPlaying
                || (null === $station->current_song && !empty($npResult->currentSong->text))
            ) {
                $this->historyRepo->updateSongFromNowPlaying(
                    $station,
                    Song::createFromNowPlayingSong($npResult->currentSong)
                );
            }

            if (null !== $station->current_song) {
                $this->historyRepo->updateListenersFromNowPlaying(
                    $station,
                    $np->listeners->current
                );
            }

            $history = $this->historyRepo->getVisibleHistory(
                $station,
                $station->api_history_items + 1
            );

            $currentSong = array_shift($history);

            if (null === $currentSong) {
                throw new RuntimeException('No current song.');
            }
        } catch (Exception $e) {
            $this->logger->error($e->getMessage(), ['exception' => $e]);

            return $this->offlineApi($station, $baseUri);
        }

        $apiCurrentSong = new CurrentSong();
        $apiCurrentSong = $this->songHistoryApiGenerator->__invoke(
            record: $currentSong,
            baseUri: $baseUri,
            allowRemoteArt: true,
            isNowPlaying: true,
            objectToPopulate: $apiCurrentSong
        );

        $np->now_playing = $apiCurrentSong;

        $np->song_history = $this->songHistoryApiGenerator->fromArray(
            $history,
            $baseUri,
            true
        );

        $nextVisibleSong = $this->queueRepo->getNextVisible($station);
        if (null === $nextVisibleSong) {
            $np->playing_next = $npOld->playing_next ?? null;
        } else {
            $np->playing_next = ($this->stationQueueApiGenerator)(
                $nextVisibleSong,
                $baseUri,
                true
            );
        }

        // Detect and report live DJ status
        $currentStreamer = $station->current_streamer;

        if (null !== $currentStreamer) {
            $live = new Live();
            $live->is_live = true;
            $live->streamer_name = $currentStreamer->display_name;
            $live->broadcast_start = $this->broadcastRepo->getLatestBroadcast($station)
                ?->timestampStart?->getTimestamp();

            if (0 !== $currentStreamer->art_updated_at) {
                $live->art = new ResolvableUrl(
                    $this->router->namedAsUri(
                        routeName: 'api:stations:streamer:art',
                        routeParams: [
                            'station_id' => $station->short_name,
                            'id' => $currentStreamer->id,
                            'timestamp' => $currentStreamer->art_updated_at,
                        ],
                    )
                );
            }

            $np->live = $live;

            // If a live streamer is connected, the stream is always online.
            $np->is_online = true;
        } else {
            $np->live = new Live();
        }

        $progInfo = $this->resolveCurrentProgram($station, $currentSong);
        $np->current_program = $progInfo['name'];
        $np->current_program_time = $progInfo['time'];

        $np->update();
        return $np;
    }

    public function currentOrEmpty(
        Station $station
    ): NowPlaying {
        $np = $this->nowPlayingCache->getForStation($station);
        return $np ?? $this->offlineApi($station);
    }

    private function offlineApi(
        Station $station,
        ?UriInterface $baseUri = null
    ): NowPlaying {
        $np = new NowPlaying();

        $np->station = $this->stationApiGenerator->__invoke($station, $baseUri);
        $np->listeners = new Listeners();

        $songObj = Song::createOffline($station->branding_config->offline_text);

        $offlineApiNowPlaying = new CurrentSong();
        $offlineApiNowPlaying->sh_id = 0;
        $offlineApiNowPlaying->song = $this->songApiGenerator->__invoke(
            song: $songObj,
            station: $station,
            baseUri: $baseUri
        );
        $np->now_playing = $offlineApiNowPlaying;

        $np->song_history = $this->songHistoryApiGenerator->fromArray(
            $this->historyRepo->getVisibleHistory($station),
            $baseUri,
            true
        );

        $nextVisible = $this->queueRepo->getNextVisible($station);
        if ($nextVisible instanceof StationQueue) {
            $np->playing_next = ($this->stationQueueApiGenerator)(
                $nextVisible,
                $baseUri,
                true
            );
        }

        $np->live = new Live();

        $np->update();
        return $np;
    }

    /**
     * @return array{name: ?string, time: ?string}
     */
    private function resolveCurrentProgram(Station $station, ?SongHistoryEntity $currentSong): array
    {
        $now = CarbonImmutable::now($station->getTimezoneObject());
        $curDay = (int)$now->format('N');
        $curHhmm = ((int)$now->format('H') * 100) + (int)$now->format('i');

        $matchSchedule = static function (StationPlaylist $playlist) use ($curDay, $curHhmm): ?array {
            $best = null;
            foreach ($playlist->schedule_items as $sched) {
                $days = $sched->days;
                if ([] !== $days && !in_array($curDay, $days, true)) {
                    continue;
                }
                $sStart = $sched->start_time;
                $sEnd = $sched->end_time;
                $inWindow = ($sStart <= $sEnd)
                    ? ($curHhmm >= $sStart && $curHhmm < $sEnd)
                    : ($curHhmm >= $sStart || $curHhmm < $sEnd);
                if (!$inWindow) {
                    continue;
                }
                $startH = intdiv($sStart, 100);
                $startM = $sStart % 100;
                $endH = intdiv($sEnd, 100);
                $endM = $sEnd % 100;
                $startMin = ($startH * 60) + $startM;
                $endMin = ($endH * 60) + $endM;
                $windowMin = ($sStart <= $sEnd) ? ($endMin - $startMin) : ((1440 - $startMin) + $endMin);
                if (null === $best || $windowMin < $best['window']) {
                    $best = [
                        'window' => $windowMin,
                        'time' => sprintf('%02d:%02d – %02d:%02d', $startH, $startM, $endH, $endM),
                    ];
                }
            }
            return $best;
        };

        $curPl = $currentSong?->playlist;
        if ($curPl instanceof StationPlaylist && $curPl->is_enabled && 'program' === $curPl->category) {
            $slot = $matchSchedule($curPl);
            return [
                'name' => (string)$curPl->name,
                'time' => $slot['time'] ?? null,
            ];
        }

        $candidates = [];
        foreach ($station->playlists as $candPl) {
            if (!$candPl->is_enabled || 'program' !== $candPl->category || !is_array($candPl->program_config)) {
                continue;
            }
            if ('recorded' === ($candPl->program_config['mode'] ?? null)) {
                continue;
            }
            $slot = $matchSchedule($candPl);
            if (null === $slot) {
                continue;
            }
            $candidates[] = [
                'id' => (int)$candPl->id,
                'name' => (string)$candPl->name,
                'window' => $slot['window'],
                'time' => $slot['time'],
            ];
        }

        if (empty($candidates)) {
            return ['name' => null, 'time' => null];
        }

        usort($candidates, static function (array $a, array $b): int {
            return ($a['window'] <=> $b['window']) ?: ($a['id'] <=> $b['id']);
        });

        return [
            'name' => $candidates[0]['name'],
            'time' => $candidates[0]['time'],
        ];
    }
}
