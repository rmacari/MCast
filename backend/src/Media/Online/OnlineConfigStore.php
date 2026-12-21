<?php

declare(strict_types=1);

namespace App\Media\Online;

use RuntimeException;

/**
 * Private per-station state for online imports: provider credentials, the
 * import queue status shown in the UI and the duplicate map. The file is kept
 * out of the database on purpose and is written atomically with mode 0600.
 */
final class OnlineConfigStore
{
    private const string FILE = 'mcast-online-search.json';
    private const string LOCK = '.mcast-online-search.lock';

    private const int MAX_JOBS = 300;
    private const int MAX_DEDUPE = 3000;
    private const int DEDUPE_TTL_SECONDS = 15552000; // 180 days

    public const array KEY_PROVIDERS = [
        'jamendo_client_id',
        'spotify_client_id',
        'spotify_client_secret',
    ];

    /**
     * @return array<string, string>
     */
    public function youtubeCookiesPath(string $directory): string
    {
        return rtrim($directory, '/') . '/youtube-cookies.txt';
    }

    public function hasYouTubeCookies(string $directory): bool
    {
        $path = $this->youtubeCookiesPath($directory);

        return is_file($path) && (int)filesize($path) > 0;
    }

    public function saveYouTubeCookies(string $directory, string $content): void
    {
        if (strlen($content) > 2097152) {
            throw new RuntimeException('youtube_cookies_too_large');
        }

        if (str_contains($content, "\0") || !str_contains($content, "\t")) {
            throw new RuntimeException('invalid_youtube_cookies');
        }

        $path = $this->youtubeCookiesPath($directory);
        if (false === file_put_contents($path, $content, LOCK_EX)) {
            throw new RuntimeException('youtube_cookies_write_failed');
        }
        @chmod($path, 0600);
    }

    public function deleteYouTubeCookies(string $directory): void
    {
        $path = $this->youtubeCookiesPath($directory);
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function getKeys(string $directory): array
    {
        $state = $this->readState($directory);
        $keys = [];

        foreach (self::KEY_PROVIDERS as $provider) {
            $value = $state['data']['keys'][$provider] ?? '';
            if (is_string($value) && '' !== $value) {
                $keys[$provider] = $value;
            }
        }

        return $keys;
    }

    public function saveKey(string $directory, string $provider, string $value, bool $remove = false): void
    {
        if (!in_array($provider, self::KEY_PROVIDERS, true)) {
            throw new RuntimeException('Unknown online provider.');
        }

        $this->mutate($directory, static function (array &$data) use ($provider, $value, $remove): void {
            if ($remove || '' === trim($value)) {
                unset($data['keys'][$provider]);

                return;
            }

            $data['keys'][$provider] = trim($value);
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readJobs(string $directory): array
    {
        $jobs = $this->readState($directory)['data']['jobs'] ?? [];
        if (!is_array($jobs)) {
            return [];
        }

        $result = [];
        foreach ($jobs as $job) {
            if (is_array($job) && is_string($job['id'] ?? null)) {
                $result[] = $job;
            }
        }

        usort($result, static fn(array $a, array $b): int => ((int)($b['created'] ?? 0)) <=> ((int)($a['created'] ?? 0)));

        return $result;
    }

    /**
     * @param array<string, mixed> $job
     *
     * @return array<string, mixed>
     */
    public function createJob(string $directory, array $job): array
    {
        $now = time();
        $record = array_merge([
            'id' => bin2hex(random_bytes(8)),
            'created' => $now,
            'updated' => $now,
            'status' => 'queued',
            'message' => '',
            'path' => '',
            'media_id' => null,
            'duplicate' => false,
        ], $job);
        $record['id'] = (string)$record['id'];

        $this->mutate($directory, static function (array &$data) use ($record): void {
            $data['jobs'][] = $record;
        });

        return $record;
    }

    public function updateJob(string $directory, string $jobId, array $patch): void
    {
        $this->mutate($directory, static function (array &$data) use ($jobId, $patch): void {
            foreach ($data['jobs'] as $index => $job) {
                if (($job['id'] ?? null) !== $jobId) {
                    continue;
                }

                $patch['updated'] = time();
                $data['jobs'][$index] = array_merge($job, $patch);

                return;
            }
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findImported(string $directory, string $source, string $sourceId): ?array
    {
        $key = $source . ':' . $sourceId;
        $entry = $this->readState($directory)['data']['dedupe'][$key] ?? null;

        return is_array($entry) ? $entry : null;
    }

    /**
     * @param array<string, mixed> $info
     */
    public function rememberImported(string $directory, string $source, string $sourceId, array $info): void
    {
        $this->mutate($directory, static function (array &$data) use ($source, $sourceId, $info): void {
            $data['dedupe'][$source . ':' . $sourceId] = array_merge($info, ['at' => time()]);
        });
    }

    /**
     * @return array{data: array<string, mixed>, corrupt: bool}
     */
    private function readState(string $directory): array
    {
        $defaults = [
            'version' => 1,
            'keys' => [],
            'jobs' => [],
            'dedupe' => [],
        ];

        $path = $directory . '/' . self::FILE;
        if (!is_file($path)) {
            return ['data' => $defaults, 'corrupt' => false];
        }

        $contents = @file_get_contents($path);
        if (false === $contents || '' === trim($contents)) {
            return ['data' => $defaults, 'corrupt' => true];
        }

        $json = json_decode($contents, true);

        return is_array($json)
            ? ['data' => array_merge($defaults, $json), 'corrupt' => false]
            : ['data' => $defaults, 'corrupt' => true];
    }

    private function mutate(string $directory, callable $callback): void
    {
        if (!is_dir($directory)) {
            throw new RuntimeException('The station configuration directory does not exist.');
        }

        $lockPath = $directory . '/' . self::LOCK;
        $lock = @fopen($lockPath, 'c');
        if (false === $lock) {
            throw new RuntimeException('Could not open the online import lock file.');
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Could not lock the online import state file.');
            }

            $state = $this->readState($directory);
            if ($state['corrupt']) {
                throw new RuntimeException('The online import state file is invalid and will not be overwritten.');
            }

            $data = $state['data'];
            $callback($data);
            $this->pruneState($data);
            $this->writeState($directory, $data);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function pruneState(array &$data): void
    {
        $jobs = is_array($data['jobs'] ?? null) ? $data['jobs'] : [];
        usort($jobs, static fn(array $a, array $b): int => ((int)($b['created'] ?? 0)) <=> ((int)($a['created'] ?? 0)));
        $data['jobs'] = array_slice($jobs, 0, self::MAX_JOBS);

        $cutoff = time() - self::DEDUPE_TTL_SECONDS;
        $dedupe = is_array($data['dedupe'] ?? null) ? $data['dedupe'] : [];
        $kept = [];
        foreach ($dedupe as $key => $entry) {
            if (!is_array($entry) || (int)($entry['at'] ?? 0) < $cutoff) {
                continue;
            }

            $kept[$key] = $entry;
        }

        uasort($kept, static fn(array $a, array $b): int => ((int)($b['at'] ?? 0)) <=> ((int)($a['at'] ?? 0)));
        $data['dedupe'] = array_slice($kept, 0, self::MAX_DEDUPE, true);
    }

    private function writeState(string $directory, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json) {
            throw new RuntimeException('Could not encode the online import state.');
        }

        $temporary = tempnam($directory, '.online-state-');
        if (false === $temporary) {
            throw new RuntimeException('Could not create the online import state file.');
        }

        try {
            if (false === file_put_contents($temporary, $json)) {
                throw new RuntimeException('Could not write the online import state file.');
            }

            @chmod($temporary, 0600);

            if (!rename($temporary, $directory . '/' . self::FILE)) {
                throw new RuntimeException('Could not publish the online import state file.');
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
