<?php

declare(strict_types=1);

namespace App\Controller\Api\Admin;

use App\Http\Response;
use App\Http\ServerRequest;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Http\Message\ResponseInterface;

final readonly class MigrationStagingStatusAction
{
    private const string STAGING_MARKER = '/var/azuracast/migrations/.staging_mode.json';
    private const string CUTOVER_MARKER = '/var/azuracast/migrations/.cutover_completed.json';

    public function __construct(
        private EntityManagerInterface $em,
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
    ): ResponseInterface {
        $staging = is_file(self::STAGING_MARKER);
        $cutoverCompleted = !$staging && is_file(self::CUTOVER_MARKER);

        if (!$staging) {
            $completedAt = null;
            if ($cutoverCompleted) {
                $raw = @file_get_contents(self::CUTOVER_MARKER);
                $decoded = is_string($raw) ? json_decode($raw, true) : null;
                $completedAt = is_array($decoded) ? ($decoded['completed_at'] ?? null) : null;
            }
            return $response->withJson([
                'staging' => false,
                'cutover_completed' => $cutoverCompleted,
                'cutover_completed_at' => $completedAt,
            ]);
        }

        $meta = [];
        $rawMeta = @file_get_contents(self::STAGING_MARKER);
        if (is_string($rawMeta)) {
            $decoded = json_decode($rawMeta, true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $conn = $this->em->getConnection();
        $stationsTotal = (int)$conn->fetchOne('SELECT COUNT(*) FROM station');
        $stationsEnabled = (int)$conn->fetchOne('SELECT COUNT(*) FROM station WHERE is_enabled = 1');
        $stationsStarted = (int)$conn->fetchOne('SELECT COUNT(*) FROM station WHERE is_enabled = 1 AND has_started = 1');
        $mediaTotal = (int)$conn->fetchOne('SELECT COUNT(*) FROM station_media');
        $playlistMediaTotal = (int)$conn->fetchOne('SELECT COUNT(*) FROM station_playlist_media');
        $mountsTotal = (int)$conn->fetchOne('SELECT COUNT(*) FROM station_mounts');
        $queueTotal = (int)$conn->fetchOne('SELECT COUNT(*) FROM station_queue WHERE is_played = 0');

        $pending = [];
        if ($stationsTotal < 1) {
            $pending[] = 'no_stations';
        } elseif ($stationsEnabled < 1) {
            $pending[] = 'stations_disabled';
        }
        if ($mediaTotal < 1 || $playlistMediaTotal < 1) {
            $pending[] = 'missing_media_or_playlists';
        }
        if ($mountsTotal < 1) {
            $pending[] = 'missing_mounts';
        }
        if ($stationsStarted < 1 || $queueTotal < 1) {
            $pending[] = 'autodj_or_queue_not_ready';
        }

        return $response->withJson([
            'staging' => true,
            'cutover_completed' => false,
            'http_port' => (int)($meta['http_port'] ?? 8880),
            'stream_port' => (int)($meta['stream_port'] ?? 9000),
            'cutover_command' => './docker.sh cutover',
            'auto_checks_passed' => $pending === [],
            'pending_codes' => $pending,
            'counts' => [
                'stations_total' => $stationsTotal,
                'stations_enabled' => $stationsEnabled,
                'stations_started' => $stationsStarted,
                'media_total' => $mediaTotal,
                'playlist_media_total' => $playlistMediaTotal,
                'mounts_total' => $mountsTotal,
                'queue_total' => $queueTotal,
            ],
        ]);
    }
}
