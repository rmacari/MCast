<?php

declare(strict_types=1);

namespace App\Media\Online;

use App\Container\EntityManagerAwareTrait;
use App\Container\LoggerAwareTrait;
use App\Entity\Enums\PlaylistSources;
use App\Entity\Repository\StationPlaylistFolderRepository;
use App\Entity\Repository\StationPlaylistMediaRepository;
use App\Entity\Repository\StationPlaylistRepository;
use App\Entity\Repository\StorageLocationRepository;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Exception\CannotProcessMediaException;
use App\Exception\StorageLocationFullException;
use App\Media\Enums\MetadataTags;
use App\Media\MediaProcessor;
use App\Media\Metadata;
use App\Media\MetadataManager;
use App\Message\ImportOnlineMediaMessage;
use GuzzleHttp\Client;
use RuntimeException;
use Throwable;

/**
 * Message handler: downloads one online track, validates it against the
 * quality gate, writes clean tags and imports it into the station library.
 */
final class OnlineMediaImporter
{
    use EntityManagerAwareTrait;
    use LoggerAwareTrait;

    private const int MAX_ARTWORK_BYTES = 2097152;

    public function __construct(
        private readonly OnlineConfigStore $store,
        private readonly MediaProcessor $mediaProcessor,
        private readonly StorageLocationRepository $storageLocationRepo,
        private readonly StationPlaylistRepository $playlistRepo,
        private readonly StationPlaylistMediaRepository $playlistMediaRepo,
        private readonly StationPlaylistFolderRepository $playlistFolderRepo,
        private readonly MetadataManager $metadataManager,
        private readonly AudioProbe $probe,
        private readonly QualityGate $qualityGate,
        private readonly AudioConverter $converter,
        private readonly YtDlpDownloader $ytDlp,
        private readonly UrlGuard $urlGuard,
        private readonly WebAudioResolver $webAudio,
        private readonly Client $client
    ) {
    }

    public function __invoke(ImportOnlineMediaMessage $message): void
    {
        $station = $this->em->find(Station::class, $message->station_id);
        if (!$station instanceof Station) {
            return;
        }

        $configDir = $station->getRadioConfigDir();
        $jobId = $message->job_id;
        $temporaryFiles = [];

        try {
            $track = OnlineTrack::fromArray($message->track);

            $this->store->updateJob($configDir, $jobId, [
                'status' => 'downloading',
                'message' => '',
                'title' => $track->title,
                'artist' => $track->artist,
            ]);

            $storageLocation = $station->media_storage_location;
            $storageLocation->errorIfFull();

            $existing = $this->store->findImported($configDir, $track->source, $track->sourceId);
            if (null !== $existing) {
                $this->store->updateJob($configDir, $jobId, [
                    'status' => 'duplicate',
                    'duplicate' => true,
                    'path' => (string)($existing['path'] ?? ''),
                    'media_id' => $existing['media_id'] ?? null,
                ]);

                return;
            }

            $localPath = $this->obtainAudio($track, $station, $configDir, $jobId);
            $temporaryFiles[] = $localPath;

            $this->store->updateJob($configDir, $jobId, ['status' => 'validating']);

            $probe = $this->probe->probe($localPath);
            $minimumBitrate = in_array($track->source, [TrackSources::SPOTIFY, TrackSources::YOUTUBE], true)
                ? QualityGate::MIN_RESOLVER_BITRATE_KBPS
                : null;
            $gate = $this->qualityGate->check(
                $probe,
                is_file($localPath) ? (int)filesize($localPath) : 0,
                $minimumBitrate
            );

            if (!$gate['ok']) {
                $this->store->updateJob($configDir, $jobId, [
                    'status' => 'quality',
                    'message' => (string)($gate['code'] ?? 'quality'),
                    'detail' => (string)($gate['detail'] ?? ''),
                ]);

                return;
            }

            $this->store->updateJob($configDir, $jobId, [
                'bitrate_kbps' => (int)($gate['bitrate_kbps'] ?? $probe['bitrate_kbps']),
                'preferred_quality' => (bool)($gate['preferred'] ?? false),
                'source_quality_low' => (bool)($gate['source_below_standard'] ?? false),
            ]);

            if (
                TrackSources::SPOTIFY === $track->source
                && $track->durationSeconds > 0
                && abs($probe['duration'] - $track->durationSeconds) > 5
            ) {
                $this->store->updateJob($configDir, $jobId, [
                    'status' => 'match_failed',
                    'message' => 'duration_mismatch',
                    'detail' => sprintf(
                        '%d s / %d s',
                        (int)round($probe['duration']),
                        $track->durationSeconds
                    ),
                ]);

                return;
            }

            $importPath = $localPath;
            if (!$this->converter->isMp3($importPath)) {
                // Spotify's resolver has lower sources by design: always target the
                // preferred 320 kbps and keep the warning flag. Other sources are
                // never upscaled beyond their own bitrate.
                $targetKbps = ($probe['lossless'] || TrackSources::SPOTIFY === $track->source)
                    ? QualityGate::PREFERRED_LOSSY_BITRATE_KBPS
                    : max(
                        QualityGate::MIN_LOSSY_BITRATE_KBPS,
                        min(QualityGate::PREFERRED_LOSSY_BITRATE_KBPS, $probe['bitrate_kbps'])
                    );

                $converted = $this->tempFilePath($station, 'mp3');
                $this->converter->toMp3($importPath, $converted, $targetKbps);
                $temporaryFiles[] = $converted;
                $importPath = $converted;
            }

            $size = (int)filesize($importPath);
            if (!$storageLocation->canHoldFile($size)) {
                throw new StorageLocationFullException();
            }

            $this->writeTags($track, $importPath);

            $fs = $this->storageLocationRepo->getAdapter($storageLocation)->getFilesystem();

            $targetDirectory = TargetPath::sanitizeDirectory($message->target_directory);
            if ('' !== $targetDirectory && !$fs->directoryExists($targetDirectory)) {
                $fs->createDirectory($targetDirectory);
            }

            $filename = TargetPath::buildFilename($track->artist, $track->title, 'mp3');
            $path = TargetPath::uniquePath(
                static fn(string $candidate): bool => $fs->fileExists($candidate),
                $targetDirectory,
                $filename
            );

            $this->store->updateJob($configDir, $jobId, [
                'status' => 'importing',
                'path' => $path,
            ]);

            $media = $this->mediaProcessor->processAndUpload($storageLocation, $path, $importPath);
            if (!$media instanceof StationMedia) {
                throw new RuntimeException('media_processing_failed');
            }

            $this->assignPlaylists($station, $media, $message->playlist_ids, $targetDirectory);

            $storageLocation->addStorageUsed($media->size);
            $this->em->persist($storageLocation);
            $this->em->flush();

            $this->store->rememberImported($configDir, $track->source, $track->sourceId, [
                'path' => $media->path,
                'media_id' => (int)$media->id,
                'title' => $track->title,
                'artist' => $track->artist,
            ]);

            $this->store->updateJob($configDir, $jobId, [
                'status' => 'done',
                'path' => $media->path,
                'media_id' => (int)$media->id,
                'size' => $media->size,
            ]);
        } catch (StorageLocationFullException) {
            $this->store->updateJob($configDir, $jobId, [
                'status' => 'error',
                'message' => 'storage_full',
            ]);
        } catch (CannotProcessMediaException) {
            $this->store->updateJob($configDir, $jobId, [
                'status' => 'error',
                'message' => 'media_processing_failed',
            ]);
        } catch (Throwable $e) {
            $this->logger->error(
                'Online media import failed.',
                [
                    'job' => $jobId,
                    'exception' => $e,
                ]
            );

            $this->store->updateJob($configDir, $jobId, [
                'status' => 'error',
                'message' => $this->errorCode($e),
            ]);
        } finally {
            foreach ($temporaryFiles as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        }
    }

    private function obtainAudio(
        OnlineTrack $track,
        Station $station,
        string $configDir,
        string $jobId
    ): string {
        $cookiesPath = $this->store->youtubeCookiesPath($configDir);

        if (in_array($track->source, [TrackSources::SPOTIFY, TrackSources::YOUTUBE], true)) {
            $this->store->updateJob($configDir, $jobId, ['status' => 'resolving']);

            $result = $this->ytDlp->download($track, $station->getRadioTempDir(), $cookiesPath);

            return $result['path'];
        }

        if ('' === $track->audioUrl) {
            throw new RuntimeException('missing_audio_url');
        }

        if (TrackSources::URL === $track->source) {
            $direct = $this->webAudio->resolve($track->audioUrl);
            if (null !== $direct) {
                return $this->downloadHttp($track, $station, $direct);
            }

            $this->store->updateJob($configDir, $jobId, ['status' => 'resolving']);
            try {
                $result = $this->ytDlp->downloadUrl($track->audioUrl, $station->getRadioTempDir(), $cookiesPath);

                return $result['path'];
            } catch (Throwable) {
                throw new RuntimeException('page_no_audio');
            }
        }

        return $this->downloadHttp($track, $station);
    }

    private function downloadHttp(OnlineTrack $track, Station $station, ?string $urlOverride = null): string
    {
        $allowlist = TrackSources::audioHostSuffixes($track->source);

        $url = $this->urlGuard->assertSafe($urlOverride ?? $track->audioUrl, $allowlist);
        $path = $this->tempFilePath($station, $track->getExtension() ?: 'bin');

        for ($redirects = 0; $redirects <= 3; $redirects++) {
            $response = $this->client->request('GET', $url, $this->pinnedRequestOptions([
                'stream' => true,
                'timeout' => 300,
                'connect_timeout' => 15,
                'allow_redirects' => false,
                'headers' => [
                    'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
                ],
            ], $url));

            $status = $response->getStatusCode();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = $response->getHeaderLine('Location');
                if ('' === $location) {
                    throw new RuntimeException('download_failed');
                }

                $url = $this->urlGuard->assertSafe($location, $allowlist);
                continue;
            }

            if (200 !== $status) {
                throw new RuntimeException('download_failed');
            }

            $this->writeResponseBody($response->getBody(), $path);

            return $path;
        }

        throw new RuntimeException('too_many_redirects');
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function pinnedRequestOptions(array $options, string $url): array
    {
        $host = (string)parse_url($url, PHP_URL_HOST);
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        $port = (int)(parse_url($url, PHP_URL_PORT) ?: ('https' === $scheme ? 443 : 80));

        if ('' === $host) {
            throw new RuntimeException('invalid_url');
        }

        $ips = $this->urlGuard->resolveValidatedIps($host);
        if ([] === $ips) {
            throw new RuntimeException('unresolved_host');
        }

        $options['curl'] = [
            CURLOPT_RESOLVE => array_map(
                static fn(string $ip): string => $host . ':' . $port . ':' . $ip,
                $ips
            ),
        ];

        return $options;
    }

    private function writeResponseBody(mixed $body, string $path): void
    {
        $handle = fopen($path, 'wb');
        if (false === $handle) {
            throw new RuntimeException('download_failed');
        }

        $total = 0;

        try {
            while (!$body->eof()) {
                $chunk = $body->read(8192);
                if ('' === $chunk) {
                    break;
                }

                $total += strlen($chunk);
                if ($total > QualityGate::MAX_FILE_BYTES) {
                    throw new RuntimeException('file_too_large');
                }

                fwrite($handle, $chunk);
            }
        } finally {
            fclose($handle);
            $body->close();
        }

        if (0 === $total) {
            throw new RuntimeException('download_empty');
        }
    }

    private function writeTags(OnlineTrack $track, string $path): void
    {
        $metadata = new Metadata();

        $knownTags = [];
        foreach ([
            MetadataTags::Title->value => $track->title,
            MetadataTags::Artist->value => $track->artist,
            MetadataTags::Album->value => $track->album,
            MetadataTags::Genre->value => $track->genre,
            MetadataTags::Year->value => $track->year,
        ] as $tag => $value) {
            if ('' !== trim($value)) {
                $knownTags[$tag] = trim($value);
            }
        }
        $metadata->setKnownTags($knownTags);

        $extraTags = [];
        if ('' !== $track->sourcePage) {
            $extraTags['source'] = $track->sourcePage;
        }
        if ('' !== $track->license) {
            $extraTags['license'] = $track->license;
        }
        $metadata->setExtraTags($extraTags);

        $artwork = $this->fetchArtwork($track);
        if (null !== $artwork) {
            $metadata->setArtwork($artwork);
        }

        $this->metadataManager->write($metadata, $path);
    }

    private function fetchArtwork(OnlineTrack $track): ?string
    {
        if ('' === $track->coverUrl) {
            return null;
        }

        try {
            $url = $this->urlGuard->assertSafe(
                $track->coverUrl,
                TrackSources::artworkHostSuffixes($track->source)
            );

            $response = $this->client->request('GET', $url, $this->pinnedRequestOptions([
                'timeout' => 15,
                'connect_timeout' => 8,
                'allow_redirects' => false,
                'headers' => [
                    'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
                ],
            ], $url));

            if (200 !== $response->getStatusCode()) {
                return null;
            }

            $body = (string)$response->getBody();
            if ('' === $body || strlen($body) > self::MAX_ARTWORK_BYTES) {
                return null;
            }

            $isJpeg = str_starts_with($body, "\xFF\xD8\xFF");
            $isPng = str_starts_with($body, "\x89PNG");

            return ($isJpeg || $isPng) ? $body : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param list<int> $playlistIds
     */
    private function assignPlaylists(
        Station $station,
        StationMedia $media,
        array $playlistIds,
        string $targetDirectory
    ): void {
        $changed = false;

        foreach ($playlistIds as $playlistId) {
            $playlist = $this->playlistRepo->findForStation((int)$playlistId, $station);
            if (null === $playlist || PlaylistSources::Songs !== $playlist->source) {
                continue;
            }

            $this->playlistMediaRepo->addMediaToPlaylist($media, $playlist);
            $changed = true;
        }

        if ('' !== $targetDirectory) {
            $parentFolders = $this->playlistFolderRepo->getPlaylistFoldersForPath($station, $targetDirectory, true);
            foreach ($parentFolders as $folder) {
                $this->playlistMediaRepo->addMediaToPlaylist($media, $folder->playlist, folder: $folder);
                $changed = true;
            }
        }

        if ($changed) {
            $this->em->flush();
        }
    }

    private function tempFilePath(Station $station, string $extension): string
    {
        $directory = $station->getRadioTempDir();
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('temp_dir_unavailable');
        }

        return $directory . '/' . bin2hex(random_bytes(8)) . '.' . $extension;
    }

    private function errorCode(Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        return match (true) {
            str_contains($message, 'ytdlp_missing') => 'ytdlp_missing',
            str_contains($message, 'ytdlp_no_audio') => 'ytdlp_no_audio',
            str_contains($message, 'ytdlp_bot_check') => 'ytdlp_bot_check',
            str_contains($message, 'ytdlp_js_runtime') => 'ytdlp_js_runtime',
            str_contains($message, 'ytdlp_failed') => 'ytdlp_failed',
            str_contains($message, 'page_no_audio') => 'page_no_audio',
            str_contains($message, 'spotify_') => $message,
            str_contains($message, 'host_not_allowed') => 'host_not_allowed',
            str_contains($message, 'blocked_') => 'blocked_url',
            str_contains($message, 'invalid_') => 'invalid_url',
            str_contains($message, 'file_too_large') => 'file_too_large',
            str_contains($message, 'probe_failed') => 'probe_failed',
            str_contains($message, 'convert_failed') => 'convert_failed',
            str_contains($message, 'download_') => $message,
            default => 'import_failed',
        };
    }
}
