<?php

declare(strict_types=1);

namespace App\Media\Online;

use GuzzleHttp\Client;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves a Spotify track/album/playlist link into importable metadata.
 *
 * Only catalog metadata is read here. The audio itself is resolved later by
 * the configured audio resolver (yt-dlp), because Spotify does not expose
 * audio files through the Web API.
 */
final class SpotifyResolver
{
    private const string TOKEN_URL = 'https://accounts.spotify.com/api/token';
    private const string API_URL = 'https://api.spotify.com/v1/';

    /** @var array<string, array{token: string, expires: int}> */
    private static array $tokenCache = [];

    public function __construct(
        private Client $client
    ) {
    }

    /**
     * @return array{type: string, id: string}
     */
    public static function parseUrl(string $url): array
    {
        $url = trim($url);

        if (preg_match('#^spotify:(track|album|playlist):([A-Za-z0-9]{10,40})$#', $url, $matches)) {
            return ['type' => $matches[1], 'id' => $matches[2]];
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || !in_array(strtolower($host), ['open.spotify.com', 'play.spotify.com'], true)) {
            throw new InvalidArgumentException('invalid_spotify_url');
        }

        $path = (string)parse_url($url, PHP_URL_PATH);
        if (1 !== preg_match('#/(?:(?:intl-[a-z]{2,5})/)?(track|album|playlist)/([A-Za-z0-9]{10,40})#', $path, $matches)) {
            throw new InvalidArgumentException('invalid_spotify_url');
        }

        return ['type' => $matches[1], 'id' => $matches[2]];
    }

    /**
     * @param array<string, string> $keys
     *
     * @return list<OnlineTrack>
     */
    public function resolve(string $url, array $keys, int $limit = 100): array
    {
        $parsed = self::parseUrl($url);
        $token = $this->getToken($keys);
        $limit = max(1, min(200, $limit));

        return match ($parsed['type']) {
            'track' => $this->resolveTrack($parsed['id'], $token),
            'album' => $this->resolveAlbum($parsed['id'], $token, $limit),
            'playlist' => $this->resolvePlaylist($parsed['id'], $token, $limit),
            default => throw new InvalidArgumentException('invalid_spotify_url'),
        };
    }

    /**
     * @param array<string, string> $keys
     */
    private function getToken(array $keys): string
    {
        $clientId = trim((string)($keys['spotify_client_id'] ?? ''));
        $clientSecret = trim((string)($keys['spotify_client_secret'] ?? ''));

        if ('' === $clientId || '' === $clientSecret) {
            throw new RuntimeException('spotify_not_configured');
        }

        $cacheKey = md5($clientId . ':' . $clientSecret);
        $cached = self::$tokenCache[$cacheKey] ?? null;
        if (is_array($cached) && $cached['expires'] > time() + 30) {
            return $cached['token'];
        }

        $response = $this->client->request('POST', self::TOKEN_URL, [
            'timeout' => 8,
            'connect_timeout' => 5,
            'auth' => [$clientId, $clientSecret],
            'form_params' => ['grant_type' => 'client_credentials'],
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new RuntimeException('spotify_auth_failed');
        }

        $json = json_decode((string)$response->getBody(), true);
        $token = is_array($json) ? ($json['access_token'] ?? null) : null;
        if (!is_string($token) || '' === $token) {
            throw new RuntimeException('spotify_auth_failed');
        }

        self::$tokenCache[$cacheKey] = [
            'token' => $token,
            'expires' => time() + (int)($json['expires_in'] ?? 3600),
        ];

        return $token;
    }

    /**
     * @return list<OnlineTrack>
     */
    private function resolveTrack(string $id, string $token): array
    {
        $track = $this->api('tracks/' . rawurlencode($id) . '?market=BR', $token);

        return [$this->mapTrack($track)];
    }

    /**
     * @return list<OnlineTrack>
     */
    private function resolveAlbum(string $id, string $token, int $limit): array
    {
        $album = $this->api('albums/' . rawurlencode($id) . '?market=BR', $token);

        $albumName = (string)($album['name'] ?? '');
        $cover = self::firstImage($album['images'] ?? null);
        $release = (string)($album['release_date'] ?? '');
        $artist = self::joinArtists($album['artists'] ?? null);

        $items = $album['tracks']['items'] ?? [];
        if (!is_array($items)) {
            return [];
        }

        $tracks = [];
        foreach ($items as $item) {
            if (!is_array($item) || !is_string($item['id'] ?? null)) {
                continue;
            }

            $tracks[] = $this->mapTrack($item, [
                'artist' => self::joinArtists($item['artists'] ?? null) ?: $artist,
                'album' => $albumName,
                'cover' => $cover,
                'year' => mb_substr($release, 0, 4),
            ]);

            if (count($tracks) >= $limit) {
                break;
            }
        }

        return $tracks;
    }

    /**
     * @return list<OnlineTrack>
     */
    private function resolvePlaylist(string $id, string $token, int $limit): array
    {
        $tracks = [];
        $next = 'playlists/' . rawurlencode($id)
            . '?market=BR&limit=100&fields=tracks.items(track(id,name,artists,album(name,images,release_date),duration_ms,external_ids,is_local,external_urls)),tracks.next';

        for ($page = 0; $page < 5 && null !== $next && count($tracks) < $limit; $page++) {
            $json = $this->api($next, $token);

            $items = $json['tracks']['items'] ?? [];
            if (!is_array($items)) {
                break;
            }

            foreach ($items as $item) {
                $track = is_array($item) ? ($item['track'] ?? null) : null;
                if (!is_array($track) || !is_string($track['id'] ?? null)) {
                    continue;
                }
                if (true === ($track['is_local'] ?? false)) {
                    continue;
                }

                $album = is_array($track['album'] ?? null) ? $track['album'] : [];

                $tracks[] = $this->mapTrack($track, [
                    'album' => (string)($album['name'] ?? ''),
                    'cover' => self::firstImage($album['images'] ?? null),
                    'year' => mb_substr((string)($album['release_date'] ?? ''), 0, 4),
                ]);

                if (count($tracks) >= $limit) {
                    break 2;
                }
            }

            $nextUrl = $json['tracks']['next'] ?? null;
            $next = is_string($nextUrl) && '' !== $nextUrl ? $nextUrl : null;
            if (null !== $next && str_starts_with($next, self::API_URL)) {
                $next = substr($next, strlen(self::API_URL));
            }
        }

        return $tracks;
    }

    /**
     * @param array<string, mixed> $track
     * @param array{artist?: string, album?: string, cover?: string, year?: string} $fallback
     */
    private function mapTrack(array $track, array $fallback = []): OnlineTrack
    {
        $id = (string)($track['id'] ?? '');
        $name = (string)($track['name'] ?? '');

        $album = is_array($track['album'] ?? null) ? $track['album'] : [];
        $isrc = is_array($track['external_ids'] ?? null) ? (string)($track['external_ids']['isrc'] ?? '') : '';
        $page = is_array($track['external_urls'] ?? null)
            ? (string)($track['external_urls']['spotify'] ?? '')
            : '';

        return new OnlineTrack(
            source: TrackSources::SPOTIFY,
            sourceId: $id,
            title: trim($name),
            artist: self::joinArtists($track['artists'] ?? null) ?: (string)($fallback['artist'] ?? ''),
            album: (string)($album['name'] ?? '') ?: (string)($fallback['album'] ?? ''),
            year: mb_substr((string)($album['release_date'] ?? ''), 0, 4) ?: (string)($fallback['year'] ?? ''),
            genre: '',
            license: '' !== $isrc ? 'ISRC ' . $isrc : '',
            sourcePage: '' !== $page ? $page : 'https://open.spotify.com/track/' . rawurlencode($id),
            audioUrl: '',
            coverUrl: self::firstImage($album['images'] ?? null) ?: (string)($fallback['cover'] ?? ''),
            durationSeconds: max(0, (int)round(((int)($track['duration_ms'] ?? 0)) / 1000)),
            sizeBytes: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function api(string $path, string $token): array
    {
        $response = $this->client->request('GET', self::API_URL . $path, [
            'timeout' => 10,
            'connect_timeout' => 5,
            'headers' => [
                'Authorization' => 'Bearer ' . $token,
                'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
            ],
        ]);

        $status = $response->getStatusCode();
        $rawBody = (string)$response->getBody();
        $json = json_decode($rawBody, true);

        // Spotify returns plain text for some 4xx responses (e.g. the Premium
        // requirement), not the JSON error object. Use both as the detail.
        $providerMessage = is_array($json)
            ? (string)($json['error']['message'] ?? '')
            : trim($rawBody);
        $providerMessage = mb_substr((string)preg_replace('/\s+/', ' ', $providerMessage), 0, 180);
        $detail = '' !== $providerMessage ? '|' . $providerMessage : '';

        if (429 === $status) {
            throw new RuntimeException('spotify_rate_limited' . $detail);
        }

        if (403 === $status) {
            if (str_contains(mb_strtolower($providerMessage), 'premium')) {
                throw new RuntimeException('spotify_premium_required' . $detail);
            }

            throw new RuntimeException('spotify_access_denied' . $detail);
        }

        if (401 === $status) {
            throw new RuntimeException('spotify_unauthorized' . $detail);
        }

        if (404 === $status) {
            throw new RuntimeException('spotify_not_found' . $detail);
        }

        if (200 !== $status) {
            throw new RuntimeException('spotify_request_failed' . $detail);
        }

        if (!is_array($json)) {
            throw new RuntimeException('spotify_invalid_response');
        }

        return $json;
    }

    private static function joinArtists(mixed $artists): string
    {
        if (!is_array($artists)) {
            return '';
        }

        $names = [];
        foreach ($artists as $artist) {
            if (is_array($artist) && is_string($artist['name'] ?? null) && '' !== trim($artist['name'])) {
                $names[] = trim($artist['name']);
            }
        }

        return implode(', ', $names);
    }

    private static function firstImage(mixed $images): string
    {
        if (!is_array($images)) {
            return '';
        }

        foreach ($images as $image) {
            if (is_array($image) && is_string($image['url'] ?? null) && '' !== $image['url']) {
                return $image['url'];
            }
        }

        return '';
    }
}
