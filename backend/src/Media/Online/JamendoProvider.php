<?php

declare(strict_types=1);

namespace App\Media\Online;

use GuzzleHttp\Client;
use InvalidArgumentException;
use RuntimeException;

/**
 * Jamendo search (Creative Commons catalog, requires a client_id).
 */
final readonly class JamendoProvider implements SearchProviderInterface
{
    private const string SEARCH_URL = 'https://api.jamendo.com/v3.0/tracks/';

    public function __construct(
        private Client $client
    ) {
    }

    public function getSource(): string
    {
        return TrackSources::JAMENDO;
    }

    public function isConfigured(array $keys): bool
    {
        return '' !== trim((string)($keys['jamendo_client_id'] ?? ''));
    }

    public function getAudioHostSuffixes(): array
    {
        return ['jamendo.com'];
    }

    public function search(string $query, int $limit, array $keys): array
    {
        $clientId = trim((string)($keys['jamendo_client_id'] ?? ''));
        if ('' === $clientId) {
            throw new InvalidArgumentException('Jamendo API key is not configured.');
        }

        // Only 320 kbps: mp31 (96 kbps) can never pass the 192 kbps gate, so
        // downloading it would only waste bandwidth before a guaranteed failure.
        return $this->request('mp32', $clientId, $query, $limit);
    }

    /**
     * @return list<OnlineTrack>
     */
    private function request(string $audioFormat, string $clientId, string $query, int $limit): array
    {
        $url = self::SEARCH_URL . '?' . http_build_query([
            'client_id' => $clientId,
            'format' => 'json',
            'limit' => max(1, min(25, $limit)),
            'search' => trim($query),
            'include' => 'musicinfo',
            'audioformat' => $audioFormat,
            'order' => 'relevance',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = $this->client->request('GET', $url, [
            'timeout' => 8,
            'connect_timeout' => 5,
            'headers' => [
                'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
            ],
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new RuntimeException('Jamendo search failed.');
        }

        $json = json_decode((string)$response->getBody(), true);
        if (!is_array($json)) {
            throw new RuntimeException('Jamendo returned an invalid response.');
        }

        return self::tracksFromResponse($json);
    }

    /**
     * @return list<OnlineTrack>
     */
    public static function tracksFromResponse(array $json): array
    {
        $results = $json['results'] ?? null;
        if (!is_array($results)) {
            return [];
        }

        $tracks = [];
        foreach ($results as $result) {
            if (!is_array($result)) {
                continue;
            }

            $id = $result['id'] ?? null;
            $name = $result['name'] ?? null;
            if (!is_scalar($id) || !is_string($name) || '' === trim($name)) {
                continue;
            }

            $audioUrl = '';
            if (true === ($result['audiodownload_allowed'] ?? false)) {
                $audioUrl = self::string($result['audiodownload'] ?? null);
            }
            if ('' === $audioUrl) {
                $audioUrl = self::string($result['audio'] ?? null);
            }
            if ('' === $audioUrl) {
                continue;
            }

            $genres = $result['musicinfo']['tags']['genres'] ?? [];
            $genre = is_array($genres) ? (string)reset($genres) : '';

            $tracks[] = new OnlineTrack(
                source: TrackSources::JAMENDO,
                sourceId: (string)$id,
                title: trim($name),
                artist: self::string($result['artist_name'] ?? null),
                album: self::string($result['album_name'] ?? null),
                year: mb_substr(self::string($result['releasedate'] ?? null), 0, 4),
                genre: $genre,
                license: self::string($result['license_ccurl'] ?? null),
                sourcePage: 'https://www.jamendo.com/track/' . rawurlencode((string)$id),
                audioUrl: $audioUrl,
                coverUrl: self::string($result['image'] ?? null),
                durationSeconds: max(0, (int)($result['duration'] ?? 0)),
                sizeBytes: 0,
            );
        }

        return $tracks;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
