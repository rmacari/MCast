<?php

declare(strict_types=1);

namespace App\Sync\Task;

use App\Entity\Station;
use App\Entity\StationQueue;
use App\Radio\AutoDJ\Queue;
use App\Service\AiAnnouncers\InterventionService;
use Doctrine\DBAL\LockMode;
use Throwable;

/**
 * Processes queued AI announcer track preparations asynchronously outside the critical Queue build path.
 * Uses a short DB transaction (FOR UPDATE on Station) shared with Annotations::annotateNextSong()
 * so separated-mode AI insertion and AutoDJ nextsong claim never race, bound strictly by target_queue_id.
 */
final class AiAnnouncersPrepareTask extends AbstractTask
{
    public function __construct(
        private readonly InterventionService $interventions,
    ) {
    }

    public static function getSchedulePattern(): string
    {
        return self::SCHEDULE_EVERY_MINUTE;
    }

    public function run(bool $force = false): void
    {
        foreach ($this->iterateStations() as $station) {
            if (!$station instanceof Station || !$station->is_enabled || !$station->has_started) {
                continue;
            }

            try {
                $readySeparated = $this->interventions->processPrepareQueue(
                    $station,
                    ($station->timezone ?? '') ?: 'UTC'
                );
                if (empty($readySeparated)) {
                    continue;
                }

                foreach ($readySeparated as $prepared) {
                    $this->insertSeparatedIfEligible($station, $prepared);
                }
            } catch (Throwable $e) {
                $this->logger->error('AI announcers async prepare task failed.', [
                    'station' => $station->id,
                    'exception' => $e,
                ]);
            }
        }
    }

    /**
     * Atomically inserts a separated-mode AI row before the exact target_queue_id occurrence
     * using the same Station FOR UPDATE transaction lock as AutoDJ nextsong claim.
     * No ambiguous fallback by song_id: if target_queue_id is missing or already sent_to_autodj, skips cleanly.
     *
     * @param array<string, mixed> $prepared
     */
    public function insertSeparatedIfEligible(Station $station, array $prepared): ?StationQueue
    {
        $targetQueueId = (int)($prepared['target_queue_id'] ?? 0);
        $wavPath = (string)($prepared['path'] ?? '');
        if ($targetQueueId <= 0 || '' === $wavPath || !is_file($wavPath)) {
            return null;
        }

        return $this->em->wrapInTransaction(function () use ($station, $targetQueueId, $wavPath, $prepared): ?StationQueue {
            // Shared serialization lock with Annotations::annotateNextSong() (short transaction, zero HTTP/TTS).
            $this->em->createQuery('SELECT s.id FROM App\Entity\Station s WHERE s.id = :id')
                ->setParameter('id', $station->id)
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getOneOrNullResult();

            $existing = $this->em->createQuery(
                <<<'DQL'
                    SELECT sq.id FROM App\Entity\StationQueue sq
                    WHERE sq.station = :station AND sq.autodj_custom_uri = :uri AND sq.is_played = 0
                DQL
            )->setParameter('station', $station)
                ->setParameter('uri', $wavPath)
                ->setMaxResults(1)
                ->getOneOrNullResult();
            if (null !== $existing) {
                return null;
            }

            /** @var StationQueue|null $targetRow */
            $targetRow = $this->em->createQuery(
                <<<'DQL'
                    SELECT sq FROM App\Entity\StationQueue sq
                    WHERE sq.id = :qid
                      AND sq.station = :station
                      AND sq.is_played = 0
                      AND sq.sent_to_autodj = 0
                DQL
            )->setParameter('qid', $targetQueueId)
                ->setParameter('station', $station)
                ->setMaxResults(1)
                ->getOneOrNullResult();

            if (!$targetRow instanceof StationQueue) {
                return null;
            }

            $aiRow = Queue::buildSeparatedAiQueueRow($station, $targetRow, $prepared);
            $aiRow->timestamp_cued = $targetRow->timestamp_cued->modify('-1 second');
            $aiRow->timestamp_played = $targetRow->timestamp_played instanceof \DateTimeImmutable
                ? $targetRow->timestamp_played->modify('-1 second')
                : null;
            $aiRow->updateVisibility();
            $this->em->persist($aiRow);
            $this->em->flush();

            return $aiRow;
        });
    }
}
