<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Files;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Repository\StationMediaRepository;
use App\Entity\StationMedia;
use App\Http\Response;
use App\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * MCast: find covers for library tracks without artwork and optionally save them.
 */
final class SearchMissingAlbumArtAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationMediaRepository $mediaRepo
    ) {
    }

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $body = (array)$request->getParsedBody();
        $apply = (bool)($body['apply'] ?? false);
        $limit = min(50, max(1, (int)($body['limit'] ?? 25)));
        $station = $request->getStation();

        /** @var list<StationMedia> $mediaRows */
        $mediaRows = $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.storage_location = :storageLocation
                AND sm.art_updated_at = 0
                ORDER BY sm.id ASC
            DQL
        )->setParameter('storageLocation', $station->media_storage_location)
            ->setMaxResults($limit)
            ->getResult();

        $found = 0;
        $saved = 0;
        $results = [];

        foreach ($mediaRows as $media) {
            $artUrl = $this->findArtwork(
                trim((string)$media->artist),
                trim((string)$media->title)
            );
            if (null === $artUrl) {
                continue;
            }

            $found++;
            $results[] = [
                'id' => $media->id,
                'title' => (string)$media->title,
                'artist' => (string)$media->artist,
                'url' => $artUrl,
                'saved' => false,
            ];

            if (!$apply) {
                continue;
            }

            try {
                $ctx = stream_context_create([
                    'http' => ['timeout' => 8, 'user_agent' => 'MCast/1.0'],
                ]);
                $raw = @file_get_contents($artUrl, false, $ctx);
                if (!is_string($raw) || '' === $raw || false === @getimagesizefromstring($raw)) {
                    continue;
                }

                $this->mediaRepo->updateAlbumArt($media, $raw);
                $this->em->flush();
                $saved++;
                $results[array_key_last($results)]['saved'] = true;
            } catch (Throwable) {
                // Keep scanning the remaining tracks.
            }
        }

        return $response->withJson([
            'apply' => $apply,
            'scanned' => count($mediaRows),
            'found' => $found,
            'saved' => $saved,
            'results' => $results,
        ]);
    }

    private function findArtwork(string $artist, string $title): ?string
    {
        $cleanTitle = trim((string)preg_replace('/\s*[\(\[]\s*[^\)\]]*\b(?:mix|version|edit|remaster(?:ed)?)\b[^\)\]]*[\)\]]/iu', ' ', $title));
        $cleanTitle = trim((string)preg_replace('/\s+/u', ' ', $cleanTitle));
        $cleanArtist = trim((string)preg_replace('/\s+(?:feat\.?|ft\.?|featuring)\s+.+$/iu', '', $artist));

        $queries = array_values(array_unique(array_filter([
            trim($artist . ' ' . $title),
            trim($cleanArtist . ' ' . $cleanTitle),
            $cleanTitle,
            $cleanArtist,
        ], static fn(string $value): bool => '' !== $value)));

        foreach ($queries as $term) {
            try {
                $url = 'https://itunes.apple.com/search?' . http_build_query([
                    'term' => $term,
                    'media' => 'music',
                    'entity' => 'song',
                    'limit' => 3,
                ]);
                $ctx = stream_context_create([
                    'http' => ['timeout' => 5, 'user_agent' => 'MCast/1.0'],
                ]);
                $raw = @file_get_contents($url, false, $ctx);
                if (!is_string($raw) || '' === $raw) {
                    continue;
                }
                $decoded = json_decode($raw, true);
                foreach ((array)($decoded['results'] ?? []) as $item) {
                    $art = (string)($item['artworkUrl100'] ?? '');
                    if ('' !== $art) {
                        return str_replace('100x100bb', '600x600bb', $art);
                    }
                }
            } catch (Throwable) {
                // Try the next query.
            }
        }

        return null;
    }
}
