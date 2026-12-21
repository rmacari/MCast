<?php

declare(strict_types=1);

namespace App\Media\Online;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Downloads audio with yt-dlp from a search query, a YouTube video or any page
 * URL supported by the extractors. Cookies are optional and only used when the
 * station configured a youtube-cookies.txt file.
 */
final class YtDlpDownloader
{
    private const int TIMEOUT_SECONDS = 600;
    private const string BINARY = 'yt-dlp';

    /** @return array{path: string} */
    public function download(OnlineTrack $track, string $tempDirectory, ?string $cookiesPath = null): array
    {
        if (TrackSources::YOUTUBE === $track->source && '' !== $track->sourceId) {
            return $this->downloadTarget(
                'https://www.youtube.com/watch?v=' . rawurlencode($track->sourceId),
                $tempDirectory,
                $cookiesPath
            );
        }

        $search = trim($track->artist . ' ' . $track->title);
        if ('' === $search) {
            throw new RuntimeException('The track has no title or artist to search for.');
        }

        return $this->downloadTarget('ytsearch1:' . $search, $tempDirectory, $cookiesPath);
    }

    /** @return array{path: string} */
    public function downloadUrl(string $url, string $tempDirectory, ?string $cookiesPath = null): array
    {
        $url = trim($url);
        if ('' === $url) {
            throw new RuntimeException('missing_audio_url');
        }

        return $this->downloadTarget($url, $tempDirectory, $cookiesPath);
    }

    /** @return array{path: string} */
    private function downloadTarget(string $target, string $tempDirectory, ?string $cookiesPath): array
    {
        if (!is_dir($tempDirectory) && !mkdir($tempDirectory, 0770, true) && !is_dir($tempDirectory)) {
            throw new RuntimeException('Could not create the import temp directory.');
        }

        $id = bin2hex(random_bytes(6));
        $outputTemplate = $tempDirectory . '/' . $id . '.%(ext)s';

        $args = [
            self::BINARY,
            '--no-playlist',
            '--no-warnings',
            '--no-progress',
            '--restrict-filenames',
            '--js-runtimes',
            'deno:/usr/local/bin/deno',
            '--format',
            'bestaudio/best',
            '--output',
            $outputTemplate,
            '--print',
            'after_move:filepath',
        ];

        if (null !== $cookiesPath && is_file($cookiesPath)) {
            $args[] = '--cookies';
            $args[] = $cookiesPath;
        }

        $args[] = $target;

        $process = new Process($args);
        $process->setTimeout(self::TIMEOUT_SECONDS);
        $process->run();

        if (!$process->isSuccessful()) {
            $error = strtolower(trim($process->getErrorOutput()));

            if (
                127 === $process->getExitCode()
                || str_contains($error, 'no such file')
                || str_contains($error, 'command not found')
                || str_contains($error, 'not recognized')
            ) {
                throw new RuntimeException('ytdlp_missing');
            }

            if (str_contains($error, 'sign in to confirm') || str_contains($error, 'not a bot')) {
                throw new RuntimeException('ytdlp_bot_check');
            }

            if (
                str_contains($error, 'signature solving failed')
                || str_contains($error, 'requested format is not available')
                || str_contains($error, 'only images are available')
                || str_contains($error, 'js runtime')
                || str_contains($error, 'challenge solver')
            ) {
                throw new RuntimeException('ytdlp_js_runtime');
            }

            throw new RuntimeException('ytdlp_failed');
        }

        $path = $this->resolveDownloadedPath(
            trim($process->getOutput()),
            $tempDirectory,
            $id
        );

        if (null === $path) {
            throw new RuntimeException('ytdlp_no_audio');
        }

        return ['path' => $path];
    }

    private function resolveDownloadedPath(string $output, string $tempDirectory, string $id): ?string
    {
        foreach (array_reverse(preg_split('/\R/', $output) ?: []) as $line) {
            $line = trim($line);
            if ('' !== $line && is_file($line)) {
                return $line;
            }
        }

        $files = glob($tempDirectory . '/' . $id . '.*') ?: [];
        foreach ($files as $file) {
            if (is_file($file) && !str_ends_with($file, '.part')) {
                return $file;
            }
        }

        return null;
    }
}
