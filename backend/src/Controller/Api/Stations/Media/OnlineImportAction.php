<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\OnlineConfigStore;
use App\Media\Online\OnlineTrack;
use App\Media\Online\TargetPath;
use App\Message\ImportOnlineMediaMessage;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Messenger\MessageBus;
use Throwable;

/**
 * Queues one online import job per selected track.
 */
final readonly class OnlineImportAction implements SingleActionInterface
{
    private const int MAX_TRACKS_PER_REQUEST = 25;

    public function __construct(
        private OnlineConfigStore $store,
        private MessageBus $messageBus
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $configDir = $station->getRadioConfigDir();
        $body = (array)$request->getParsedBody();

        $rawTracks = $body['tracks'] ?? null;
        if (!is_array($rawTracks) || [] === $rawTracks) {
            return $response->withJson(['error' => 'no_tracks'], 400);
        }

        if (count($rawTracks) > self::MAX_TRACKS_PER_REQUEST) {
            return $response->withJson(['error' => 'too_many_tracks'], 400);
        }

        $targetDirectory = TargetPath::sanitizeDirectory(
            is_string($body['target_directory'] ?? null) ? $body['target_directory'] : ''
        );

        $playlistIds = [];
        foreach ((array)($body['playlist_ids'] ?? []) as $playlistId) {
            $playlistId = (int)$playlistId;
            if ($playlistId > 0) {
                $playlistIds[$playlistId] = $playlistId;
            }
        }
        $playlistIds = array_values($playlistIds);

        $jobs = [];
        $errors = [];
        $seen = [];

        foreach (array_values($rawTracks) as $index => $rawTrack) {
            if (!is_array($rawTrack)) {
                $errors[] = ['index' => $index, 'error' => 'invalid_track'];
                continue;
            }

            try {
                $track = OnlineTrack::fromArray($rawTrack);
            } catch (Throwable) {
                $errors[] = ['index' => $index, 'error' => 'invalid_track'];
                continue;
            }

            $trackKey = $track->getKey();
            if (isset($seen[$trackKey])) {
                continue;
            }
            $seen[$trackKey] = true;

            $duplicate = $this->store->findImported($configDir, $track->source, $track->sourceId);

            $job = $this->store->createJob($configDir, [
                'source' => $track->source,
                'source_id' => $track->sourceId,
                'title' => $track->title,
                'artist' => $track->artist,
                'status' => null !== $duplicate ? 'duplicate' : 'queued',
                'duplicate' => null !== $duplicate,
                'path' => (string)($duplicate['path'] ?? ''),
                'media_id' => $duplicate['media_id'] ?? null,
            ]);

            if (null === $duplicate) {
                $message = new ImportOnlineMediaMessage();
                $message->station_id = (int)$station->id;
                $message->job_id = (string)$job['id'];
                $message->track = $track->toArray();
                $message->target_directory = $targetDirectory;
                $message->playlist_ids = $playlistIds;

                $this->messageBus->dispatch($message);
            }

            $jobs[] = [
                'id' => (string)$job['id'],
                'source' => $track->source,
                'source_id' => $track->sourceId,
                'title' => $track->title,
                'artist' => $track->artist,
                'status' => (string)$job['status'],
                'duplicate' => null !== $duplicate,
            ];
        }

        return $response->withJson([
            'jobs' => $jobs,
            'errors' => $errors,
            'target_directory' => $targetDirectory,
        ]);
    }
}
