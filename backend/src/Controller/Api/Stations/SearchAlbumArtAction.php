<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final readonly class SearchAlbumArtAction implements SingleActionInterface
{
    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $query = trim((string)($request->getQueryParam('q') ?? ''));
        $artist = trim((string)($request->getQueryParam('artist') ?? ''));
        $title = trim((string)($request->getQueryParam('title') ?? ''));

        $cleanTitle = $this->cleanTitle($title);
        $cleanArtist = $this->cleanArtist($artist);

        $queries = array_values(array_unique(array_filter([
            $query,
            trim($cleanArtist . ' ' . $cleanTitle),
            $cleanTitle,
            trim($artist . ' ' . $title),
            $cleanArtist,
        ], static fn(string $value): bool => '' !== $value)));

        $results = [];
        $seen = [];

        foreach ($queries as $term) {
            foreach ($this->searchItunes($term) as $item) {
                $url = (string)($item['artworkUrl100'] ?? '');
                if ('' === $url) {
                    continue;
                }
                $art600 = str_replace('100x100bb', '600x600bb', $url);
                if (isset($seen[$art600])) {
                    continue;
                }
                $seen[$art600] = true;
                $results[] = [
                    'url' => $art600,
                    'thumb' => $url,
                    'title' => (string)($item['trackName'] ?? ''),
                    'artist' => (string)($item['artistName'] ?? ''),
                    'album' => (string)($item['collectionName'] ?? ''),
                ];
                if (count($results) >= 8) {
                    break 2;
                }
            }
        }

        return $response->withJson(['results' => $results]);
    }

    private function cleanTitle(string $title): string
    {
        $clean = preg_replace('/\s*[\(\[]\s*(?:feat\.?|ft\.?|featuring|remix|mix|version|edit|radio|extended|club|dub|instrumental)[^\)\]]*[\)\]]/iu', ' ', $title);
        $clean = preg_replace('/\s*[\(\[]\s*(?:baass?booster|boost(?:er)?|remaster(?:ed)?)[^\)\]]*[\)\]]/iu', ' ', (string)$clean);
        $clean = preg_replace('/\s*[\(\[]\s*[^\)\]]*\b(?:mix|version|edit|remaster(?:ed)?)\b[^\)\]]*[\)\]]/iu', ' ', (string)$clean);
        $clean = preg_replace('/\s+/u', ' ', (string)$clean);
        return trim((string)$clean);
    }

    private function cleanArtist(string $artist): string
    {
        $clean = preg_replace('/\s+(?:feat\.?|ft\.?|featuring)\s+.+$/iu', '', $artist);
        return trim((string)$clean);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function searchItunes(string $term): array
    {
        if ('' === trim($term)) {
            return [];
        }

        $url = 'https://itunes.apple.com/search?' . http_build_query([
            'term' => $term,
            'media' => 'music',
            'entity' => 'song',
            'limit' => 8,
        ]);

        try {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'user_agent' => 'MCast/1.0',
                ],
            ]);
            $raw = @file_get_contents($url, false, $ctx);
            if (is_string($raw) && '' !== $raw) {
                $decoded = json_decode($raw, true);
                return (array)($decoded['results'] ?? []);
            }
        } catch (Throwable) {
            // Try the next fallback query.
        }

        return [];
    }
}
