<?php

declare(strict_types=1);

namespace App\Media\Online;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * YouTube search via yt-dlp metadata mode.
 *
 * Search itself works without cookies; downloading needs them when YouTube
 * challenges the server IP. The provider only lists results.
 */
final class YouTubeProvider implements SearchProviderInterface
{
    private const int MAX_RESULTS = 10;
    private const int TIMEOUT_SECONDS = 40;

    public function getSource(): string
    {
        return TrackSources::YOUTUBE;
    }

    public function isConfigured(array $keys): bool
    {
        return true;
    }

    public function search(string $query, int $limit, array $keys): array
    {
        $query = trim($query);
        if ('' === $query) {
            return [];
        }

        $limit = max(1, min(self::MAX_RESULTS, $limit));
        $process = new Process([
            'yt-dlp',
            '--flat-playlist',
            '--dump-json',
            '--no-warnings',
            '--no-progress',
            '--playlist-end',
            (string)$limit,
            'ytsearch' . $limit . ':' . $query,
        ]);
        $process->setTimeout(self::TIMEOUT_SECONDS);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RuntimeException('youtube_search_failed');
        }

        return self::tracksFromJsonLines($process->getOutput(), $limit);
    }

    public function getAudioHostSuffixes(): array
    {
        return ['youtube.com', 'googlevideo.com'];
    }

    /**
     * @return list<OnlineTrack>
     */
    public static function tracksFromJsonLines(string $output, int $limit = self::MAX_RESULTS): array
    {
        $tracks = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }

            $row = json_decode($line, true);
            if (!is_array($row)) {
                continue;
            }

            $id = (string)($row['id'] ?? '');
            $title = trim((string)($row['title'] ?? ''));
            if ('' === $id || '' === $title) {
                continue;
            }

            $uploader = trim((string)($row['uploader'] ?? $row['channel'] ?? ''));
            $artist = trim((string)preg_replace('/\s*-\s*Topic$/i', '', $uploader));
            if ('' === $artist) {
                $artist = $uploader;
            }

            $cover = '';
            $thumbnails = $row['thumbnails'] ?? null;
            if (is_array($thumbnails) && [] !== $thumbnails) {
                $last = end($thumbnails);
                if (is_array($last) && is_string($last['url'] ?? null)) {
                    $cover = $last['url'];
                }
            }
            if ('' === $cover) {
                $cover = 'https://i.ytimg.com/vi/' . rawurlencode($id) . '/hqdefault.jpg';
            }

            $tracks[] = new OnlineTrack(
                source: TrackSources::YOUTUBE,
                sourceId: $id,
                title: $title,
                artist: $artist,
                album: '',
                year: '',
                genre: '',
                license: '',
                sourcePage: 'https://www.youtube.com/watch?v=' . rawurlencode($id),
                audioUrl: '',
                coverUrl: $cover,
                durationSeconds: (int)($row['duration'] ?? 0),
                sizeBytes: 0,
            );

            if (count($tracks) >= $limit) {
                break;
            }
        }

        return $tracks;
    }
}
