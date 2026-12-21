<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Controller\SingleActionInterface;
use App\Entity\Repository\StationMediaRepository;
use App\Entity\Song;
use App\Entity\SongHistory;
use App\Http\Response;
use App\Http\ServerRequest;
use App\OpenApi;
use App\Radio\Adapters;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Psr\Http\Message\ResponseInterface;
use Throwable;

#[
    OA\Post(
        path: '/station/{station_id}/nowplaying/update',
        operationId: 'postStationNowPlayingUpdate',
        summary: 'Manually update the Now Playing metadata for the station.',
        tags: [OpenApi::TAG_STATIONS],
        parameters: [
            new OA\Parameter(ref: OpenApi::REF_STATION_ID_REQUIRED),
        ],
        responses: [
            // TODO API Response Body
            new OpenApi\Response\Success(),
            new OpenApi\Response\AccessDenied(),
            new OpenApi\Response\NotFound(),
            new OpenApi\Response\GenericError(),
        ]
    )
]
final readonly class UpdateMetadataAction implements SingleActionInterface
{
    public function __construct(
        private Adapters $adapters,
        private EntityManagerInterface $em,
        private StationMediaRepository $mediaRepo,
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $reqParams = (array)$request->getParams();

        if ('get_current' === (string)($reqParams['action'] ?? '')) {
            $currentSh = $this->em->createQuery(
                <<<'DQL'
                    SELECT sh FROM App\Entity\SongHistory sh
                    WHERE sh.station = :station AND sh.timestamp_end IS NULL
                    ORDER BY sh.timestamp_start DESC
                DQL
            )->setParameter('station', $station)
                ->setMaxResults(1)
                ->getOneOrNullResult();

            $media = ($currentSh instanceof SongHistory) ? $currentSh->media : null;
            if (null === $media && $currentSh instanceof SongHistory) {
                $media = $this->findMediaForSongHistory($station, $currentSh);
            }
            return $response->withJson([
                'has_media' => null !== $media,
                'intro_seconds' => $media?->extra_metadata->intro_seconds,
                'intro_seconds_source' => $media?->extra_metadata->intro_seconds_source,
            ]);
        }

        $backend = $this->adapters->requireBackendAdapter($station);

        $output = $backend->updateMetadata($station, $reqParams);

        $title = trim((string)($reqParams['title'] ?? ''));
        $artist = trim((string)($reqParams['artist'] ?? ''));
        $saveToFile = !array_key_exists('save_to_file', $reqParams) || (bool)$reqParams['save_to_file'];
        $artData = trim((string)($reqParams['art_data'] ?? ''));
        $artUrl = trim((string)($reqParams['art_url'] ?? ''));
        $savedToLibrary = false;
        $savedToFile = false;
        $artUpdated = false;
        $fileWriteError = null;

        if ('' !== $title) {
            $currentSh = $this->em->createQuery(
                <<<'DQL'
                    SELECT sh FROM App\Entity\SongHistory sh
                    WHERE sh.station = :station AND sh.timestamp_end IS NULL
                    ORDER BY sh.timestamp_start DESC
                DQL
            )->setParameter('station', $station)
                ->setMaxResults(1)
                ->getOneOrNullResult();

            if ($currentSh instanceof SongHistory) {
                $newSong = Song::createFromArray([
                    'title' => $title,
                    'artist' => $artist,
                    'text' => '' !== $artist ? ($artist . ' - ' . $title) : $title,
                ]);
                $currentSh->setSong($newSong);
                $this->em->persist($currentSh);

                $mediaToWrite = null;
                $resolvedMedia = $currentSh->media ?? $this->findMediaForSongHistory($station, $currentSh);
                if (null !== $resolvedMedia) {
                    if (null === $currentSh->media) {
                        $currentSh->media = $resolvedMedia;
                    }
                    $media = $resolvedMedia;
                    $mediaDirty = false;
                    if ($saveToFile) {
                        $media->title = $title;
                        $media->artist = $artist;
                        $media->text = null;
                        $media->updateMetaFields();
                        $savedToLibrary = true;
                        $mediaToWrite = $media;
                        $mediaDirty = true;
                    }
                    if (array_key_exists('intro_seconds', $reqParams)) {
                        $rawIntro = $reqParams['intro_seconds'];
                        $meta = $media->extra_metadata;
                        if (null === $rawIntro || '' === trim((string)$rawIntro)) {
                            $meta->intro_seconds = null;
                            $meta->intro_seconds_source = null;
                        } else {
                            $meta->intro_seconds = (float)$rawIntro;
                            $meta->intro_seconds_source = (null !== $meta->intro_seconds) ? 'manual' : null;
                        }
                        $media->extra_metadata = $meta;
                        $mediaDirty = true;
                    }
                    if ($mediaDirty) {
                        $this->em->persist($media);
                    }
                }

                $this->em->flush();

                $rawArt = null;
                if ('' !== $artData && str_contains($artData, ',')) {
                    $decoded = base64_decode(explode(',', $artData, 2)[1], true);
                    if (is_string($decoded) && '' !== $decoded) {
                        $rawArt = $decoded;
                    }
                } elseif ('' !== $artUrl && preg_match('#^https?://#i', $artUrl)) {
                    $ch = curl_init($artUrl);
                    if (false !== $ch) {
                        curl_setopt_array($ch, [
                            CURLOPT_RETURNTRANSFER => true,
                            CURLOPT_FOLLOWLOCATION => true,
                            CURLOPT_MAXREDIRS => 5,
                            CURLOPT_TIMEOUT => 10,
                            CURLOPT_CONNECTTIMEOUT => 5,
                            CURLOPT_USERAGENT => 'MCast/1.0 (https://github.com/rmacari/MCast)',
                        ]);
                        $downloaded = curl_exec($ch);
                        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        curl_close($ch);
                        if (is_string($downloaded) && '' !== $downloaded && $httpCode >= 200 && $httpCode < 300) {
                            $rawArt = $downloaded;
                        } else {
                            $fileWriteError = 'Não foi possível baixar a capa selecionada (HTTP ' . $httpCode . ').';
                        }
                    }
                }

                if (null !== $rawArt && null !== $currentSh->media) {
                    try {
                        $this->mediaRepo->updateAlbumArt($currentSh->media, $rawArt);
                        $currentSh->media->art_updated_at = time();
                        $this->em->persist($currentSh->media);
                        $this->em->flush();
                        $artUpdated = true;
                        $savedToFile = true;
                    } catch (Throwable $e) {
                        $fileWriteError = 'Capa: ' . $e->getMessage();
                    }
                } elseif (null !== $mediaToWrite) {
                    try {
                        $savedToFile = $this->mediaRepo->writeToFile($mediaToWrite);
                        if (!$savedToFile) {
                            $fileWriteError = 'Não foi possível gravar as tags ID3 no arquivo físico.';
                        }
                    } catch (Throwable $e) {
                        $fileWriteError = $e->getMessage();
                    }
                }
            }
        }

        $msg = 'Metadata updated successfully: ' . implode(', ', $output);
        if ($artUpdated) {
            $msg .= ' (capa e metadados salvos no arquivo)';
        } elseif ($savedToFile) {
            $msg .= ' (salvo na biblioteca e no arquivo MP3)';
        } elseif ($savedToLibrary && null !== $fileWriteError) {
            $msg .= ' (salvo no banco, mas falhou ao gravar no arquivo: ' . $fileWriteError . ')';
        } elseif ($savedToLibrary) {
            $msg .= ' (salvo na biblioteca)';
        }

        return $response->withJson([
            'success' => true,
            'message' => $msg,
            'saved_to_library' => $savedToLibrary,
            'saved_to_file' => $savedToFile,
            'art_updated' => $artUpdated,
            'file_write_error' => $fileWriteError,
        ]);
    }

    private function findMediaForSongHistory(
        \App\Entity\Station $station,
        SongHistory $sh
    ): ?\App\Entity\StationMedia {
        $storageLocation = $station->getMediaStorageLocation();
        if ('' !== $sh->song_id) {
            $media = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    WHERE sm.storage_location = :storageLocation
                    AND sm.song_id = :songId
                DQL
            )->setParameter('storageLocation', $storageLocation)
                ->setParameter('songId', $sh->song_id)
                ->setMaxResults(1)
                ->getOneOrNullResult();
            if ($media instanceof \App\Entity\StationMedia) {
                return $media;
            }
        }

        if ('' !== trim((string)$sh->title)) {
            $media = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    WHERE sm.storage_location = :storageLocation
                    AND sm.title = :title
                DQL
            )->setParameter('storageLocation', $storageLocation)
                ->setParameter('title', trim((string)$sh->title))
                ->setMaxResults(1)
                ->getOneOrNullResult();
            if ($media instanceof \App\Entity\StationMedia) {
                return $media;
            }
        }

        return null;
    }
}
