<?php

declare(strict_types=1);

namespace App\Radio\AutoDJ;

use App\Container\EntityManagerAwareTrait;
use App\Container\LoggerAwareTrait;
use App\Entity\Enums\PlaylistSources;
use App\Entity\Enums\PlaylistTypes;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Entity\StationQueue;
use Carbon\CarbonImmutable;
use Psr\SimpleCache\CacheInterface;

/**
 * MCast: Resolves and injects Intro & Outro tracks around queued playlist songs.
 */
final class PlaylistIntroOutroResolver
{
    use EntityManagerAwareTrait;
    use LoggerAwareTrait;

    public function __construct(
        private readonly CacheInterface $cache,
        private readonly Scheduler $scheduler,
    ) {
    }

    /**
     * Wrap newly selected queue rows with Intro and/or Outro queue rows according to playlist rules.
     *
     * @param Station $station
     * @param StationQueue[] $nextSongs
     * @param StationPlaylist|null $previousPlaylist
     * @return StationQueue[]
     */
    public function wrapQueueRows(
        Station $station,
        array $nextSongs,
        ?StationPlaylist $previousPlaylist
    ): array {
        if (empty($nextSongs)) {
            return $nextSongs;
        }

        $result = [];
        $currentPrevPlaylist = $previousPlaylist;

        foreach ($nextSongs as $row) {
            $playlist = $row->playlist;
            $isTemporaryInsert = $this->isTemporaryInsertRow($row);

            // 1. Check if we are EXITING the previous main playlist (on_playlist_exit Outro).
            // Fire when moving to another main program OR when the previous scheduled program's window
            // has already ended by the cued time of the next track (even if a jingle/transition plays first).
            $prevWindowEnded = false;
            if (
                $currentPrevPlaylist instanceof StationPlaylist
                && $currentPrevPlaylist->schedule_items->count() > 0
                && null !== $row->timestamp_cued
            ) {
                $tz = $station->getTimezoneObject();
                $cuedAt = $row->timestamp_cued instanceof \DateTimeInterface
                    ? CarbonImmutable::instance($row->timestamp_cued)->setTimezone($tz)
                    : ((int)$row->timestamp_cued > 0 ? CarbonImmutable::createFromTimestamp((int)$row->timestamp_cued, $tz) : null);
                if (null !== $cuedAt) {
                    $effectiveTime = $this->scheduler->applyScheduleStartTolerance($station, $cuedAt);
                    $prevWindowEnded = !$this->scheduler->isPlaylistScheduledToPlayNow($currentPrevPlaylist, $effectiveTime);
                }
            }

            if (
                $currentPrevPlaylist instanceof StationPlaylist
                && (
                    (!$isTemporaryInsert && !$this->isSameProgramScope($currentPrevPlaylist, $playlist))
                    || ($prevWindowEnded && !$this->isSameProgramScope($currentPrevPlaylist, $playlist))
                )
            ) {
                $prevCfg = $currentPrevPlaylist->getNormalizedIntroOutroConfig()['outro'];
                if ('on_playlist_exit' === $prevCfg['mode']) {
                    $exitOutro = $this->buildAuxiliaryRow($station, $currentPrevPlaylist, 'outro', $prevCfg, [
                        'trigger' => 'playlist_exit',
                        'previous_playlist_id' => $currentPrevPlaylist->id,
                        'next_playlist_id' => $playlist?->id,
                    ]);
                    if (null !== $exitOutro) {
                        $result[] = $exitOutro;
                    }
                }
                if ($isTemporaryInsert) {
                    $currentPrevPlaylist = null;
                }
            }

            if ($playlist instanceof StationPlaylist) {
                $cfg = $playlist->getNormalizedIntroOutroConfig();
                $isEntering = $isTemporaryInsert
                    ? ($currentPrevPlaylist?->id !== $playlist->id)
                    : !$this->isSameProgramScope($currentPrevPlaylist, $playlist);
                $trackCount = $this->incrementPlaylistCounter($station->id, $playlist->id);

                // 2. Check INTRO for the current playlist.
                if ($this->shouldTrigger($cfg['intro']['mode'], (int)$cfg['intro']['every_n'], $trackCount, $isEntering, 'intro')) {
                    $introRow = $this->buildAuxiliaryRow($station, $playlist, 'intro', $cfg['intro'], [
                        'trigger' => 'playlist_enter',
                        'previous_playlist_id' => $currentPrevPlaylist?->id,
                        'next_playlist_id' => $playlist->id,
                        'track_count' => $trackCount,
                    ]);
                    if (null !== $introRow) {
                        $result[] = $introRow;
                    }
                }

                // 3. Add the actual track.
                $result[] = $row;

                // 4. Check OUTRO for the current playlist (every_track / every_n_tracks).
                if ($this->shouldTrigger($cfg['outro']['mode'], (int)$cfg['outro']['every_n'], $trackCount, false, 'outro')) {
                    $outroRow = $this->buildAuxiliaryRow($station, $playlist, 'outro', $cfg['outro'], [
                        'trigger' => (string)$cfg['outro']['mode'],
                        'previous_playlist_id' => $currentPrevPlaylist?->id,
                        'next_playlist_id' => $playlist->id,
                        'track_count' => $trackCount,
                    ]);
                    if (null !== $outroRow) {
                        $result[] = $outroRow;
                    }
                }

                // Keep the main program as currentPrevPlaylist when a temporary insert plays in the middle.
                if (!$isTemporaryInsert) {
                    $currentPrevPlaylist = $playlist;
                }
            } else {
                // Requests / manual inserts have no playlist; keep currentPrevPlaylist intact so the active
                // program does not re-trigger on_playlist_enter on the following track.
                $result[] = $row;
            }
        }

        return $result;
    }

    private function isTemporaryInsertRow(StationQueue $row): bool
    {
        if (
            null !== $row->request
            || $row->force_hidden
            || !$row->is_visible
            || null !== $row->auxiliary_kind
        ) {
            return true;
        }

        $playlist = $row->playlist;
        if (!$playlist instanceof StationPlaylist) {
            return true;
        }

        if (
            $playlist->is_jingle
            || PlaylistSources::Requests === $playlist->source
            || !in_array($playlist->category, ['music', 'program'], true)
        ) {
            return true;
        }

        return in_array(
            $playlist->type,
            [
                PlaylistTypes::OncePerXSongs,
                PlaylistTypes::OncePerXMinutes,
                PlaylistTypes::OncePerHour,
            ],
            true
        );
    }

    private function isSameProgramScope(?StationPlaylist $prev, ?StationPlaylist $next): bool
    {
        if (!$prev instanceof StationPlaylist || !$next instanceof StationPlaylist) {
            return false;
        }

        if ($prev->id === $next->id) {
            return true;
        }

        if ('program' === $prev->category && is_array($prev->program_config)) {
            $extras = is_array($prev->program_config['extra_music_sources'] ?? null)
                ? $prev->program_config['extra_music_sources']
                : [];
            foreach ($extras as $src) {
                if ((int)($src['playlist_id'] ?? 0) === $next->id) {
                    return true;
                }
            }
        }

        return false;
    }

    private function shouldTrigger(
        string $mode,
        int $everyN,
        int $trackCount,
        bool $isEntering,
        string $kind
    ): bool {
        return match ($mode) {
            'every_track' => true,
            'every_n_tracks' => ($everyN > 0 && ($trackCount % $everyN) === 0),
            'on_playlist_enter' => ('intro' === $kind && $isEntering),
            default => false,
        };
    }

    /**
     * @param array{mode: string, every_n: int, source_type: string, media_path: ?string, folder: ?string, hide_metadata: bool} $cfg
     */
    private function buildAuxiliaryRow(
        Station $station,
        StationPlaylist $playlist,
        string $kind,
        array $cfg,
        array $context = []
    ): ?StationQueue {
        $media = $this->pickMedia($station, $playlist->id, $kind, $cfg);
        if (null === $media) {
            return null;
        }

        $row = StationQueue::fromMedia($station, $media);
        // Do NOT bind exit-outro rows to the exiting playlist, otherwise Queue::isQueueRowStillValid()
        // deletes the outro as soon as the program's schedule window ends.
        $row->playlist = ('outro' === $kind) ? null : $playlist;
        $row->auxiliary_kind = $kind;
        if ($cfg['hide_metadata']) {
            $row->force_hidden = true;
            $row->is_visible = false;
        }

        $this->logger->notice(
            'MCast: auxiliary queue row prepared.',
            [
                'station_id' => $station->id,
                'playlist_id' => $playlist->id,
                'playlist_name' => $playlist->name,
                'kind' => $kind,
                'media_id' => $media->id,
                'media_path' => $media->path,
                'trigger' => (string)($context['trigger'] ?? ''),
                'previous_playlist_id' => $context['previous_playlist_id'] ?? null,
                'next_playlist_id' => $context['next_playlist_id'] ?? null,
                'track_count' => $context['track_count'] ?? null,
                'queue_playlist_is_null' => null === $row->playlist,
            ]
        );

        return $row;
    }

    /**
     * @param array{mode: string, every_n: int, source_type: string, media_path: ?string, folder: ?string, hide_metadata: bool} $cfg
     */
    private function pickMedia(
        Station $station,
        int $playlistId,
        string $kind,
        array $cfg
    ): ?StationMedia {
        $storageLocation = $station->media_storage_location;

        if ('playlist' === $cfg['source_type']) {
            $srcPlaylistId = (int)($cfg['playlist_id'] ?? 0);
            if ($srcPlaylistId <= 0) {
                return null;
            }

            /** @var StationMedia[] $candidates */
            $candidates = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    JOIN App\Entity\StationPlaylistMedia spm WITH spm.media = sm
                    WHERE IDENTITY(spm.playlist) = :plId
                    ORDER BY spm.weight ASC, sm.path ASC
                DQL
            )->setParameter('plId', $srcPlaylistId)
                ->getResult();

            if (empty($candidates)) {
                return null;
            }

            return $this->selectCandidate($station->id, $playlistId, $kind, $candidates, (string)($cfg['order'] ?? 'random'));
        }

        if ('folder' === $cfg['source_type']) {
            $folder = trim((string)($cfg['folder'] ?? ''), '/');
            if ('' === $folder) {
                return null;
            }

            /** @var StationMedia[] $candidates */
            $candidates = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    WHERE sm.storage_location = :storageLocation
                    AND sm.path LIKE :prefix
                    ORDER BY sm.path ASC
                DQL
            )->setParameter('storageLocation', $storageLocation)
                ->setParameter('prefix', $folder . '/%')
                ->getResult();

            if (empty($candidates)) {
                return null;
            }

            return $this->selectCandidate($station->id, $playlistId, $kind, $candidates, (string)($cfg['order'] ?? 'random'));
        }

        $path = ltrim(trim((string)($cfg['media_path'] ?? '')), '/');
        if ('' === $path) {
            return null;
        }

        return $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.storage_location = :storageLocation
                AND sm.path = :path
            DQL
        )->setParameter('storageLocation', $storageLocation)
            ->setParameter('path', $path)
            ->setMaxResults(1)
            ->getOneOrNullResult();
    }

    /**
     * @param StationMedia[] $candidates
     */
    private function selectCandidate(
        int $stationId,
        int $playlistId,
        string $kind,
        array $candidates,
        string $order
    ): StationMedia {
        $lastKey = sprintf('mcast_io_last_%d_%d_%s', $stationId, $playlistId, $kind);
        $lastId = $this->cache->get($lastKey);

        if ('sequential' === $order) {
            $nextIdx = 0;
            if (null !== $lastId) {
                foreach ($candidates as $idx => $m) {
                    if ($m->id === $lastId) {
                        $nextIdx = ($idx + 1) % count($candidates);
                        break;
                    }
                }
            }
            $picked = $candidates[$nextIdx];
            $this->cache->set($lastKey, $picked->id, 86400 * 30);
            return $picked;
        }

        if (count($candidates) > 1 && null !== $lastId) {
            $filtered = array_values(
                array_filter($candidates, static fn(StationMedia $m) => $m->id !== $lastId)
            );
            if (!empty($filtered)) {
                $candidates = $filtered;
            }
        }

        $picked = $candidates[array_rand($candidates)];
        $this->cache->set($lastKey, $picked->id, 86400);

        return $picked;
    }

    private function incrementPlaylistCounter(int $stationId, int $playlistId): int
    {
        $key = sprintf('mcast_io_cnt_%d_%d', $stationId, $playlistId);
        $count = ((int)$this->cache->get($key, 0)) + 1;
        $this->cache->set($key, $count, 86400 * 7);

        return $count;
    }
}
