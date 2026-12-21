<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Playlists;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\StationPlaylistRepository;
use App\Entity\Repository\StationQueueRepository;
use App\Entity\Repository\StorageLocationRepository;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Entity\StationPlaylistMedia;
use App\Entity\StationQueue;
use App\Exception\Http\InvalidRequestAttribute;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\AutoDJ\PlaylistIntroOutroResolver;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Manually inject 1 track from a playlist into the front of the station's live queue.
 */
final class PlayOnceAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationPlaylistRepository $playlistRepo,
        private readonly StationQueueRepository $queueRepo,
        private readonly StorageLocationRepository $storageLocationRepo,
        private readonly PlaylistIntroOutroResolver $introOutroResolver
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $id = (int)($params['id'] ?? 0);

        $playlist = $this->playlistRepo->requireForStation($id, $station);
        if (!$playlist instanceof StationPlaylist) {
            throw new InvalidRequestAttribute('Playlist not found.');
        }

        // Pick a track from this playlist whose physical file actually exists
        $spmRows = $this->em->createQuery(
            <<<'DQL'
                SELECT spm, sm
                FROM App\Entity\StationPlaylistMedia spm
                JOIN spm.media sm
                WHERE spm.playlist = :playlist
                ORDER BY spm.last_played ASC, spm.weight ASC
            DQL
        )->setParameter('playlist', $playlist)
            ->setMaxResults(25)
            ->getResult();

        if (empty($spmRows)) {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'message' => 'Esta playlist não possui músicas cadastradas.',
            ]);
        }

        shuffle($spmRows);
        $fs = $this->storageLocationRepo
            ->getAdapter($station->media_storage_location)
            ->getFilesystem();
        $chosenSpm = null;
        foreach ($spmRows as $candidate) {
            /** @var StationPlaylistMedia $candidate */
            $candidatePath = $candidate->media->path;
            if ('' !== $candidatePath && $fs->fileExists($candidatePath)) {
                $chosenSpm = $candidate;
                break;
            }
        }

        if (!$chosenSpm instanceof StationPlaylistMedia) {
            return $response->withStatus(422)->withJson([
                'success' => false,
                'message' => 'Nenhum arquivo de áudio físico desta playlist foi encontrado no disco.',
            ]);
        }

        /** @var StationMedia $media */
        $media = $chosenSpm->media;

        $chosenSpm->played(time());
        $this->em->persist($chosenSpm);

        // Place at the very front of the unsent queue (including playlist Intro/Outro if configured)
        $nextQueue = $this->queueRepo->getNextToSendToAutoDj($station);
        $entry = StationQueue::fromMedia($station, $media);
        $entry->playlist = $playlist;

        $wrappedRows = $this->introOutroResolver->wrapQueueRows($station, [$entry], null);
        $baseCue = ($nextQueue instanceof StationQueue)
            ? $nextQueue->timestamp_cued->modify('-' . count($wrappedRows) . ' seconds')
            : null;

        foreach ($wrappedRows as $idx => $qRow) {
            if (null !== $baseCue) {
                $qRow->timestamp_cued = $baseCue->modify('+' . $idx . ' seconds');
            }
            $qRow->updateVisibility();
            if ($qRow === $entry) {
                $qRow->is_visible = true;
            }
            $this->em->persist($qRow);
        }
        $this->em->flush();

        // Confirm that the queued rows actually exist in station_queue and compute real position
        $queuedIds = array_values(array_filter(
            array_map(static fn(StationQueue $q): ?int => $q->id, $wrappedRows),
            static fn(?int $qid): bool => null !== $qid && $qid > 0
        ));

        if (empty($queuedIds)) {
            return $response->withStatus(500)->withJson([
                'success' => false,
                'message' => 'Não foi possível confirmar a inclusão do áudio na fila do AutoDJ.',
            ]);
        }

        $unplayedRows = $this->queueRepo->getUnplayedBaseQuery($station)
            ->getQuery()
            ->getResult();

        $position = null;
        foreach ($unplayedRows as $idx => $row) {
            if ($row instanceof StationQueue && $row->id === $entry->id) {
                $position = $idx + 1;
                break;
            }
        }

        if (null === $position) {
            return $response->withStatus(500)->withJson([
                'success' => false,
                'message' => 'O áudio não apareceu na fila ativa após o salvamento.',
            ]);
        }

        $songLabel = trim(($media->artist ? $media->artist . ' - ' : '') . ($media->title ?? $media->path));

        return $response->withJson([
            'success' => true,
            'playlist' => $playlist->name,
            'song' => $songLabel,
            'queue_ids' => $queuedIds,
            'position' => $position,
            'message' => sprintf('"%s" (%s) adicionada na posição #%d da fila!', $songLabel, $playlist->name, $position),
        ]);
    }
}
