<?php

declare(strict_types=1);

namespace App\Sync\Task;

use App\Entity\Repository\StationMediaRepository;
use App\Entity\Repository\StationRequestRepository;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationQueue;
use App\Entity\StationRequest;
use App\Event\Radio\AnnotateNextSong;
use App\Radio\Adapters;
use App\Radio\Backend\Liquidsoap;
use App\Radio\Enums\LiquidsoapQueues;
use App\Utilities\Time;
use Psr\EventDispatcher\EventDispatcherInterface;

final class CheckRequestsTask extends AbstractTask
{
    public function __construct(
        private readonly StationRequestRepository $requestRepo,
        private readonly Adapters $adapters,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly StationMediaRepository $mediaRepo
    ) {
    }

    public static function getSchedulePattern(): string
    {
        return self::SCHEDULE_EVERY_MINUTE;
    }

    /**
     * Manually process any requests for stations that use "Manual AutoDJ" mode.
     *
     * @param bool $force
     */
    public function run(bool $force = false): void
    {
        foreach ($this->iterateStations() as $station) {
            try {
                $this->autoFetchMissingQueueArt($station);
            } catch (\Throwable $e) {
                $this->logger->warning('Auto-fetch missing queue art failed.', [
                    'station_id' => $station->id,
                    'error' => $e->getMessage(),
                ]);
            }

            if (!$station->backend_config->use_manual_autodj) {
                continue;
            }

            $request = $this->requestRepo->getNextPlayableRequest($station);
            if (null === $request) {
                continue;
            }

            $this->submitRequest($station, $request);
        }
    }

    private function submitRequest(Station $station, StationRequest $request): void
    {
        // Send request to the station to play the request.
        $backend = $this->adapters->getBackendAdapter($station);

        if (!($backend instanceof Liquidsoap)) {
            return;
        }

        // Check for an existing SongHistory record and skip if one exists.
        $sq = $this->em->getRepository(StationQueue::class)->findOneBy(
            [
                'station' => $station,
                'request' => $request,
            ]
        );

        if (!$sq instanceof StationQueue) {
            // Log the item in SongHistory.
            $sq = StationQueue::fromRequest($request);
            $sq->sent_to_autodj = true;
            $sq->timestamp_cued = Time::nowUtc();

            $this->em->persist($sq);
            $this->em->flush();
        }

        // Generate full Liquidsoap annotations
        $event = AnnotateNextSong::fromStationQueue($sq, true);
        $this->dispatcher->dispatch($event);

        $track = $event->buildAnnotations();

        // Queue request with Liquidsoap.
        $queue = LiquidsoapQueues::Requests;

        if (!$backend->isQueueEmpty($station, $queue)) {
            $this->logger->error('Skipping submitting request to Liquidsoap; current queue is occupied.');
            return;
        }

        $this->logger->debug('Submitting request to AutoDJ.', ['track' => $track]);

        $response = $backend->enqueue($station, $queue, $track);
        $this->logger->debug('AutoDJ request response', ['response' => $response]);

        // Log the request as played.
        $request->played_at = Time::nowUtc();

        $this->em->persist($request);
        $this->em->flush();
    }

    /**
     * Background (out-of-transaction) cover art lookup for queued tracks missing album art.
     * Runs outside AutoDJ\Queue to avoid HTTP/flush contention inside queue-build transactions.
     */
    private function autoFetchMissingQueueArt(Station $station): void
    {
        if (!$station->backend_config->auto_fetch_missing_art_on_queue) {
            return;
        }

        $queued = $this->em->createQuery(
            <<<'DQL'
                SELECT sq, sm
                FROM App\Entity\StationQueue sq
                JOIN sq.media sm
                WHERE sq.station = :station
                AND sq.is_played = 0
                AND sm.art_updated_at = 0
                ORDER BY sq.timestamp_cued ASC
            DQL
        )->setParameter('station', $station)
            ->setMaxResults(3)
            ->execute();

        if (!is_array($queued) || [] === $queued) {
            return;
        }

        $seenMediaIds = [];
        foreach ($queued as $sq) {
            if (!$sq instanceof StationQueue) {
                continue;
            }
            $media = $sq->media;
            if (!$media instanceof StationMedia || $media->art_updated_at > 0) {
                continue;
            }
            $mediaId = (int)($media->id ?? 0);
            if ($mediaId <= 0 || isset($seenMediaIds[$mediaId])) {
                continue;
            }
            $seenMediaIds[$mediaId] = true;

            $artist = trim((string)$media->artist);
            $title = trim((string)$media->title);
            if ('' === $artist || '' === $title) {
                continue;
            }

            $artUrl = $this->lookupCoverArtUrl($artist, $title);
            if (null === $artUrl) {
                continue;
            }

            $artBytes = $this->httpGetBytes($artUrl, 5);
            if (null === $artBytes || strlen($artBytes) < 512) {
                continue;
            }

            try {
                $this->mediaRepo->updateAlbumArt($media, $artBytes);
                $this->em->flush();
                $this->logger->info('Auto-fetched missing cover art for queued track.', [
                    'station_id' => $station->id,
                    'media_id' => $mediaId,
                    'artist' => $artist,
                    'title' => $title,
                ]);
            } catch (\Throwable $e) {
                $this->logger->warning('Failed saving auto-fetched cover art.', [
                    'media_id' => $mediaId,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function lookupCoverArtUrl(string $artist, string $title): ?string
    {
        $query = rawurlencode($artist . ' ' . $title);

        $itunesJson = $this->httpGetBytes(
            'https://itunes.apple.com/search?term=' . $query . '&media=music&entity=song&limit=1',
            4
        );
        if (null !== $itunesJson) {
            $data = json_decode($itunesJson, true);
            $url = $data['results'][0]['artworkUrl100'] ?? null;
            if (is_string($url) && '' !== $url) {
                return str_replace('100x100', '600x600', $url);
            }
        }

        $deezerJson = $this->httpGetBytes(
            'https://api.deezer.com/search?q=' . $query . '&limit=1',
            4
        );
        if (null !== $deezerJson) {
            $data = json_decode($deezerJson, true);
            $url = $data['data'][0]['album']['cover_xl']
                ?? $data['data'][0]['album']['cover_big']
                ?? null;
            if (is_string($url) && '' !== $url) {
                return $url;
            }
        }

        return null;
    }

    private function httpGetBytes(string $url, int $timeout): ?string
    {
        $ch = curl_init($url);
        if (false === $ch) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_USERAGENT => 'MCast/1.0',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($body) || '' === $body || $code < 200 || $code >= 300) {
            return null;
        }

        return $body;
    }
}
