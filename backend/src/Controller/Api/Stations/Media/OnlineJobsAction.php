<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\OnlineConfigStore;
use Psr\Http\Message\ResponseInterface;

/**
 * Polls the status of online import jobs for the current station.
 */
final readonly class OnlineJobsAction implements SingleActionInterface
{
    public function __construct(
        private OnlineConfigStore $store
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $jobs = $this->store->readJobs($station->getRadioConfigDir());

        $idsParam = trim((string)$request->getQueryParam('ids', ''));
        if ('' !== $idsParam) {
            $ids = array_flip(array_filter(array_map('trim', explode(',', $idsParam))));
            $jobs = array_values(array_filter(
                $jobs,
                static fn(array $job): bool => isset($ids[(string)($job['id'] ?? '')])
            ));
        }

        $rows = [];
        foreach (array_slice($jobs, 0, 100) as $job) {
            $rows[] = [
                'id' => (string)($job['id'] ?? ''),
                'source' => (string)($job['source'] ?? ''),
                'source_id' => (string)($job['source_id'] ?? ''),
                'title' => (string)($job['title'] ?? ''),
                'artist' => (string)($job['artist'] ?? ''),
                'status' => (string)($job['status'] ?? 'queued'),
                'message' => (string)($job['message'] ?? ''),
                'detail' => (string)($job['detail'] ?? ''),
                'path' => (string)($job['path'] ?? ''),
                'media_id' => $job['media_id'] ?? null,
                'duplicate' => (bool)($job['duplicate'] ?? false),
                'bitrate_kbps' => (int)($job['bitrate_kbps'] ?? 0),
                'preferred_quality' => (bool)($job['preferred_quality'] ?? false),
                'source_quality_low' => (bool)($job['source_quality_low'] ?? false),
                'created' => (int)($job['created'] ?? 0),
            ];
        }

        $activeStatuses = ['queued', 'resolving', 'downloading', 'validating', 'importing'];
        $active = 0;
        foreach ($rows as $row) {
            if (in_array($row['status'], $activeStatuses, true)) {
                $active++;
            }
        }

        return $response->withJson([
            'jobs' => $rows,
            'active' => $active,
            'total' => count($rows),
        ]);
    }
}
