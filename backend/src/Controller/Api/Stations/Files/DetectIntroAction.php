<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Files;

use App\Container\EntityManagerAwareTrait;
use App\Entity\StationMedia;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\Media\IntroDetectorService;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Automatic instrumental intro detection (single track or chunked batch)
 * preserving manually edited intro_seconds values.
 */
final class DetectIntroAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly IntroDetectorService $introDetector,
    ) {
    }

    public function __invoke(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $storageLocation = $station->media_storage_location;
        $method = strtoupper($request->getMethod());

        if ('GET' === $method) {
            $query = $request->getQueryParams();
            $excludeTerms = self::parseExcludeTerms((string)($query['exclude'] ?? ''));
            $maxLength = max(0, (int)($query['max_length'] ?? 600));
            return $response->withJson($this->buildStats($storageLocation, $excludeTerms, $maxLength));
        }

        $body = (array)$request->getParsedBody();
        $action = (string)($body['action'] ?? 'batch');

        if ('single' === $action) {
            return $this->handleSingle($response, $storageLocation, $body);
        }

        return $this->handleBatch($response, $storageLocation, $body);
    }

    /**
     * @return list<string>
     */
    private static function parseExcludeTerms(string $raw): array
    {
        $parts = preg_split('/[,;\r\n]+/', $raw) ?: [];
        $terms = [];
        foreach ($parts as $p) {
            $t = mb_strtolower(trim($p), 'UTF-8');
            if ('' !== $t) {
                $terms[] = $t;
            }
        }
        return array_values(array_unique($terms));
    }

    /**
     * @param list<string> $excludeTerms
     */
    private static function isExcluded(StationMedia $media, array $excludeTerms, int $maxLengthSeconds): bool
    {
        if ($maxLengthSeconds > 0 && (float)$media->length > $maxLengthSeconds) {
            return true;
        }
        if ([] === $excludeTerms) {
            return false;
        }
        $haystack = mb_strtolower(
            (string)$media->path . ' ' . (string)$media->artist . ' ' . (string)$media->title,
            'UTF-8'
        );
        foreach ($excludeTerms as $term) {
            if (str_contains($haystack, $term)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param list<string> $excludeTerms
     * @return array<string, int>
     */
    private function buildStats(object $storageLocation, array $excludeTerms = [], int $maxLengthSeconds = 600): array
    {
        /** @var StationMedia[] $rows */
        $rows = $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.storage_location = :storageLocation
                  AND sm.length >= 60
                ORDER BY sm.id ASC
            DQL
        )->setParameter('storageLocation', $storageLocation)
            ->getResult();

        $total = 0;
        $filled = 0;
        $autoCount = 0;
        $manualCount = 0;
        $excludedCount = 0;

        foreach ($rows as $media) {
            if (self::isExcluded($media, $excludeTerms, $maxLengthSeconds)) {
                $excludedCount++;
                continue;
            }
            $total++;
            $meta = $media->extra_metadata;
            if (null !== $meta->intro_seconds) {
                $filled++;
                if ('auto' === $meta->intro_seconds_source) {
                    $autoCount++;
                } else {
                    $manualCount++;
                }
            }
        }

        return [
            'total' => $total,
            'filled' => $filled,
            'missing' => max(0, $total - $filled),
            'auto_count' => $autoCount,
            'manual_count' => $manualCount,
            'excluded_count' => $excludedCount,
        ];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function handleSingle(Response $response, object $storageLocation, array $body): ResponseInterface
    {
        $mediaId = (int)($body['media_id'] ?? 0);
        if ($mediaId <= 0) {
            return $response->withStatus(400)->withJson(['error' => 'Invalid media_id.']);
        }

        /** @var StationMedia|null $media */
        $media = $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.id = :id AND sm.storage_location = :storageLocation
            DQL
        )->setParameter('id', $mediaId)
            ->setParameter('storageLocation', $storageLocation)
            ->getOneOrNullResult();

        if (null === $media) {
            return $response->withStatus(404)->withJson(['error' => 'Track not found.']);
        }

        $fullPath = rtrim((string)$storageLocation->path, '/') . '/' . ltrim((string)$media->path, '/');
        $detected = $this->introDetector->detectFromFile($fullPath, $media->extra_metadata->cue_in);

        if (null === $detected) {
            return $response->withStatus(422)->withJson([
                'error' => 'Could not analyze audio file for intro detection.',
            ]);
        }

        $save = (bool)($body['save'] ?? false);
        if ($save) {
            $meta = $media->extra_metadata;
            $meta->intro_seconds = $detected;
            $meta->intro_seconds_source = 'auto';
            $media->extra_metadata = $meta;
            $this->em->persist($media);
            $this->em->flush();
        }

        return $response->withJson([
            'media_id' => $media->id,
            'title' => (string)$media->title,
            'artist' => (string)$media->artist,
            'intro_seconds' => $detected,
            'source' => 'auto',
            'saved' => $save,
        ]);
    }

    /**
     * @param array<string, mixed> $body
     */
    private function handleBatch(Response $response, object $storageLocation, array $body): ResponseInterface
    {
        $limit = max(1, min(10, (int)($body['limit'] ?? 5)));
        $afterId = max(0, (int)($body['after_id'] ?? 0));
        $overwriteAuto = (bool)($body['overwrite_auto'] ?? false);
        $excludeTerms = self::parseExcludeTerms((string)($body['exclude'] ?? ''));
        $maxLength = max(0, (int)($body['max_length'] ?? 600));

        /** @var StationMedia[] $candidates */
        $candidates = $this->em->createQuery(
            <<<'DQL'
                SELECT sm FROM App\Entity\StationMedia sm
                WHERE sm.storage_location = :storageLocation
                  AND sm.length >= 60
                  AND sm.id > :afterId
                ORDER BY sm.id ASC
            DQL
        )->setParameter('storageLocation', $storageLocation)
            ->setParameter('afterId', $afterId)
            ->setMaxResults(80)
            ->getResult();

        $processed = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;
        $lastId = $afterId;
        $items = [];
        $hasMore = false;

        foreach ($candidates as $idx => $media) {
            $lastId = (int)$media->id;

            if (self::isExcluded($media, $excludeTerms, $maxLength)) {
                $skipped++;
                continue;
            }

            $meta = $media->extra_metadata;

            $alreadyHasIntro = null !== $meta->intro_seconds;
            $isAuto = 'auto' === $meta->intro_seconds_source;

            // Always protect manual values; skip auto values unless overwrite_auto is enabled
            if ($alreadyHasIntro && (!$isAuto || !$overwriteAuto)) {
                $skipped++;
                continue;
            }

            $fullPath = rtrim((string)$storageLocation->path, '/') . '/' . ltrim((string)$media->path, '/');
            $detected = $this->introDetector->detectFromFile($fullPath, $media->extra_metadata->cue_in);
            $processed++;

            if (null !== $detected) {
                $meta->intro_seconds = $detected;
                $meta->intro_seconds_source = 'auto';
                $media->extra_metadata = $meta;
                $this->em->persist($media);
                $updated++;

                $items[] = [
                    'id' => $media->id,
                    'artist' => (string)$media->artist,
                    'title' => (string)$media->title,
                    'intro_seconds' => $detected,
                ];
            } else {
                $failed++;
            }

            if ($processed >= $limit) {
                $hasMore = ($idx + 1) < count($candidates);
                break;
            }
        }

        if ($updated > 0) {
            $this->em->flush();
        }

        if (!$hasMore && count($candidates) >= 80) {
            $hasMore = true;
        }

        return $response->withJson([
            'processed' => $processed,
            'updated' => $updated,
            'skipped' => $skipped,
            'failed' => $failed,
            'last_id' => $lastId,
            'has_more' => $hasMore,
            'items' => $items,
        ]);
    }
}
