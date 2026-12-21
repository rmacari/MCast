<?php

declare(strict_types=1);

namespace App\Media\Online;

use GuzzleHttp\Client;
use GuzzleHttp\Promise\Utils;
use RuntimeException;
use Throwable;

/**
 * Internet Archive search over public-domain / Creative Commons audio items.
 */
final readonly class InternetArchiveProvider implements SearchProviderInterface
{
    private const string SEARCH_URL = 'https://archive.org/advancedsearch.php';
    private const string METADATA_URL = 'https://archive.org/metadata/';
    private const array AUDIO_EXTENSIONS = ['mp3', 'ogg', 'oga', 'flac', 'm4a', 'opus'];

    public function __construct(
        private Client $client
    ) {
    }

    public function getSource(): string
    {
        return TrackSources::ARCHIVE;
    }

    public function isConfigured(array $keys): bool
    {
        return true;
    }

    public function getAudioHostSuffixes(): array
    {
        return ['archive.org'];
    }

    public function search(string $query, int $limit, array $keys): array
    {
        $limit = max(1, min(10, $limit));
        $query = str_replace(['"', '(', ')', '[', ']', '{', '}'], ' ', $query);

        $url = self::SEARCH_URL . '?' . http_build_query([
            'q' => sprintf('(%s) AND mediatype:(audio)', trim($query)),
            'fl[]' => ['identifier', 'title', 'creator', 'year', 'licenseurl'],
            'rows' => $limit,
            'page' => 1,
            'output' => 'json',
        ], '', '&', PHP_QUERY_RFC3986);

        $response = $this->client->request('GET', $url, [
            'timeout' => 8,
            'connect_timeout' => 5,
            'headers' => [
                'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
            ],
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new RuntimeException('Internet Archive search failed.');
        }

        $json = json_decode((string)$response->getBody(), true);
        if (!is_array($json)) {
            throw new RuntimeException('Internet Archive returned an invalid response.');
        }

        // Fetch item metadata concurrently (guarded by the same per-request timeouts)
        // so a slow archive.org cannot serialize up to 10 x 6s inside one HTTP request.
        $documents = self::documents($json, $limit);
        $promises = [];
        foreach ($documents as $index => $document) {
            $promises[$index] = $this->client->requestAsync(
                'GET',
                self::METADATA_URL . rawurlencode((string)$document['identifier']),
                [
                    'timeout' => 6,
                    'connect_timeout' => 4,
                    'headers' => [
                        'User-Agent' => 'MCast/1.0 (https://github.com/rmacari/MCast)',
                    ],
                ]
            );
        }

        $settled = Utils::settle($promises)->wait();

        $tracks = [];
        foreach ($documents as $index => $document) {
            $result = $settled[$index] ?? null;
            if (!is_array($result) || 'fulfilled' !== ($result['state'] ?? '')) {
                continue;
            }

            try {
                $metadataResponse = $result['value'];
                if (200 !== $metadataResponse->getStatusCode()) {
                    continue;
                }
                $metadata = json_decode((string)$metadataResponse->getBody(), true);
                if (!is_array($metadata)) {
                    continue;
                }
            } catch (Throwable) {
                continue;
            }

            $track = self::trackFromMetadata($document, $metadata);
            if (null !== $track) {
                $tracks[] = $track;
            }
        }

        return $tracks;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function documents(array $json, int $limit): array
    {
        $docs = $json['response']['docs'] ?? null;
        if (!is_array($docs)) {
            return [];
        }

        $result = [];
        foreach ($docs as $document) {
            if (is_array($document) && is_string($document['identifier'] ?? null) && '' !== $document['identifier']) {
                $result[] = $document;
            }
            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $document
     * @param array<string, mixed> $metadata
     */
    public static function trackFromMetadata(array $document, array $metadata): ?OnlineTrack
    {
        $identifier = (string)($document['identifier'] ?? '');
        if ('' === $identifier) {
            return null;
        }

        $itemMeta = is_array($metadata['metadata'] ?? null) ? $metadata['metadata'] : [];
        $files = is_array($metadata['files'] ?? null) ? $metadata['files'] : [];

        $file = self::pickAudioFile($files);
        if (null === $file) {
            return null;
        }

        $fileName = (string)($file['name'] ?? '');
        $extension = strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION));
        if (!in_array($extension, self::AUDIO_EXTENSIONS, true)) {
            return null;
        }

        $title = self::firstString($itemMeta['title'] ?? null)
            ?? self::firstString($document['title'] ?? null)
            ?? self::firstString($file['title'] ?? null)
            ?? $fileName;

        $artist = self::firstString($itemMeta['creator'] ?? null)
            ?? self::firstString($document['creator'] ?? null)
            ?? '';

        $year = self::firstString($document['year'] ?? null)
            ?? self::firstString($itemMeta['date'] ?? null)
            ?? '';

        return new OnlineTrack(
            source: TrackSources::ARCHIVE,
            sourceId: $identifier,
            title: trim($title),
            artist: trim($artist),
            album: self::firstString($itemMeta['album'] ?? null) ?? '',
            year: mb_substr(trim($year), 0, 4),
            genre: self::firstString($itemMeta['genre'] ?? null) ?? '',
            license: self::firstString($itemMeta['licenseurl'] ?? null)
                ?? self::firstString($document['licenseurl'] ?? null)
                ?? '',
            sourcePage: 'https://archive.org/details/' . rawurlencode($identifier),
            audioUrl: 'https://archive.org/download/' . rawurlencode($identifier) . '/'
                . str_replace('%2F', '/', rawurlencode($fileName)),
            coverUrl: 'https://archive.org/services/img/' . rawurlencode($identifier),
            durationSeconds: self::parseLength($file['length'] ?? null),
            sizeBytes: self::parseSize($file['size'] ?? null),
        );
    }

    /**
     * @param list<mixed> $files
     *
     * @return array<string, mixed>|null
     */
    private static function pickAudioFile(array $files): ?array
    {
        $candidates = [];
        foreach ($files as $file) {
            if (!is_array($file)) {
                continue;
            }

            $name = (string)($file['name'] ?? '');
            if ('' === $name || str_contains($name, '/')) {
                continue;
            }

            $extension = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($extension, self::AUDIO_EXTENSIONS, true)) {
                continue;
            }

            $format = strtoupper((string)($file['format'] ?? ''));
            $length = self::parseLength($file['length'] ?? null);
            $size = self::parseSize($file['size'] ?? null);
            $measuredKbps = ($length > 0 && $size > 0)
                ? (int)round(($size * 8) / $length / 1000)
                : 0;

            $score = match (true) {
                $extension === 'flac' => 1000,
                str_contains($format, '320') => 900,
                str_contains($format, 'VBR') => 800,
                default => 100 + min(700, $measuredKbps),
            };

            $candidates[] = [$score, $file];
        }

        if ([] === $candidates) {
            return null;
        }

        usort($candidates, static fn(array $a, array $b): int => $b[0] <=> $a[0]);

        return $candidates[0][1];
    }

    public static function parseLength(mixed $value): int
    {
        if (is_numeric($value)) {
            return max(0, (int)round((float)$value));
        }

        if (!is_string($value) || '' === trim($value)) {
            return 0;
        }

        $seconds = 0;
        foreach (explode(':', trim($value)) as $part) {
            $seconds = ($seconds * 60) + max(0, (int)$part);
        }

        return $seconds;
    }

    private static function parseSize(mixed $value): int
    {
        if (is_numeric($value)) {
            return max(0, (int)$value);
        }

        if (!is_string($value) || '' === trim($value)) {
            return 0;
        }

        // Archive metadata uses "123456789" or "1.2M" style values.
        if (preg_match('/^([\d.]+)\s*([kKmMgG])?$/', trim($value), $matches)) {
            $number = (float)$matches[1];
            $factor = match (strtoupper($matches[2] ?? '')) {
                'K' => 1024,
                'M' => 1024 ** 2,
                'G' => 1024 ** 3,
                default => 1,
            };

            return max(0, (int)round($number * $factor));
        }

        return 0;
    }

    private static function firstString(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[0] ?? null;
        }

        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string)$value);

        return '' === $value ? null : $value;
    }


}
