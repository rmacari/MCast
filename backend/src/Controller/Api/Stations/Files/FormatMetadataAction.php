<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Files;

use App\Container\EntityManagerAwareTrait;
use App\Entity\StationMedia;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Metadata\SmartMetadataFormatter;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Preview & batch-apply Smart Metadata Formatting (Title Case + optional noise cleanup),
 * plus toggle automatic formatting on new uploads for the station.
 */
final class FormatMetadataAction
{
    use EntityManagerAwareTrait;

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $backendConfig = $station->backend_config;
        $method = strtoupper($request->getMethod());

        if ('GET' === $method) {
            return $response->withJson([
                'auto_format_metadata' => $backendConfig->auto_format_metadata,
                'auto_clean_metadata_noise' => $backendConfig->auto_clean_metadata_noise,
                'auto_fix_metadata_accents' => $backendConfig->auto_fix_metadata_accents,
                'auto_fetch_missing_art_on_queue' => $backendConfig->auto_fetch_missing_art_on_queue,
            ]);
        }

        $body = (array)$request->getParsedBody();

        // Save station auto-format preferences if provided
        $settingsUpdated = false;
        if (array_key_exists('auto_format_metadata', $body)) {
            $backendConfig->auto_format_metadata = (bool)$body['auto_format_metadata'];
            $settingsUpdated = true;
        }
        if (array_key_exists('auto_clean_metadata_noise', $body)) {
            $backendConfig->auto_clean_metadata_noise = (bool)$body['auto_clean_metadata_noise'];
            $settingsUpdated = true;
        }
        if (array_key_exists('auto_fix_metadata_accents', $body)) {
            $backendConfig->auto_fix_metadata_accents = (bool)$body['auto_fix_metadata_accents'];
            $settingsUpdated = true;
        }
        if (array_key_exists('auto_fetch_missing_art_on_queue', $body)) {
            $backendConfig->auto_fetch_missing_art_on_queue = (bool)$body['auto_fetch_missing_art_on_queue'];
            $settingsUpdated = true;
        }
        if ($settingsUpdated) {
            $wasNeedsRestart = $station->needs_restart;
            $station->backend_config = $backendConfig;
            $station->needs_restart = $wasNeedsRestart;
            $this->em->persist($station);
            $this->em->flush();
        }

        $action = (string)($body['action'] ?? 'settings_only');
        if ('settings_only' === $action) {
            return $response->withJson([
                'auto_format_metadata' => $backendConfig->auto_format_metadata,
                'auto_clean_metadata_noise' => $backendConfig->auto_clean_metadata_noise,
                'auto_fix_metadata_accents' => $backendConfig->auto_fix_metadata_accents,
                'auto_fetch_missing_art_on_queue' => $backendConfig->auto_fetch_missing_art_on_queue,
                'saved' => true,
            ]);
        }

        $dryRun = ('preview' === $action) || (bool)($body['dry_run'] ?? false);
        $cleanNoise = array_key_exists('clean_noise', $body)
            ? (bool)$body['clean_noise']
            : $backendConfig->auto_clean_metadata_noise;
        $fixAccents = array_key_exists('fix_accents', $body)
            ? (bool)$body['fix_accents']
            : $backendConfig->auto_fix_metadata_accents;

        $storageLocation = $station->media_storage_location;
        $mediaRows = $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.storage_location = :storageLocation
                ORDER BY sm.id ASC
            DQL
        )->setParameter('storageLocation', $storageLocation)
            ->toIterable();

        $totalScanned = 0;
        $totalChanged = 0;
        $preview = [];

        foreach ($mediaRows as $media) {
            /** @var StationMedia $media */
            $totalScanned++;

            $oldTitle = $media->title;
            $oldArtist = $media->artist;
            $oldAlbum = $media->album;

            $newTitle = SmartMetadataFormatter::format($oldTitle, $cleanNoise, $fixAccents);
            $newArtist = SmartMetadataFormatter::format($oldArtist, $cleanNoise, $fixAccents);
            $newAlbum = SmartMetadataFormatter::format($oldAlbum, $cleanNoise, $fixAccents);

            if ($newTitle !== $oldTitle || $newArtist !== $oldArtist || $newAlbum !== $oldAlbum) {
                $totalChanged++;

                if (count($preview) < 40) {
                    $preview[] = [
                        'id' => $media->id,
                        'before' => trim(($oldArtist ? $oldArtist . ' - ' : '') . ($oldTitle ?? '')),
                        'after' => trim(($newArtist ? $newArtist . ' - ' : '') . ($newTitle ?? '')),
                    ];
                }

                if (!$dryRun) {
                    $media->title = $newTitle;
                    $media->artist = $newArtist;
                    $media->album = $newAlbum;
                    $media->text = null;
                    $media->updateMetaFields();
                    $this->em->persist($media);

                    if (0 === ($totalChanged % 100)) {
                        $this->em->flush();
                    }
                }
            }
        }

        if (!$dryRun && $totalChanged > 0) {
            $this->em->flush();
        }

        return $response->withJson([
            'dry_run' => $dryRun,
            'total_scanned' => $totalScanned,
            'total_changed' => $totalChanged,
            'preview' => $preview,
            'auto_format_metadata' => $backendConfig->auto_format_metadata,
            'auto_clean_metadata_noise' => $backendConfig->auto_clean_metadata_noise,
        ]);
    }
}
