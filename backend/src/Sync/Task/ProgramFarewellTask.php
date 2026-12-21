<?php

declare(strict_types=1);

namespace App\Sync\Task;

use App\Entity\Station;
use App\Radio\Adapters;
use App\Radio\Backend\Liquidsoap;
use App\Service\AiAnnouncers\InterventionService;
use DateTimeImmutable;
use Throwable;

/**
 * Generates the AI program farewell ahead of time and delivers it at the
 * program boundary, independent of whether a new track is prepared.
 */
final class ProgramFarewellTask extends AbstractTask
{
    public function __construct(
        private readonly InterventionService $interventions,
        private readonly Adapters $adapters,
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
                $result = $this->interventions->triggerProgramFarewell(
                    $station,
                    ($station->timezone ?? '') ?: 'UTC',
                    new DateTimeImmutable('now', new \DateTimeZone(($station->timezone ?? '') ?: 'UTC'))
                );
                if (!is_array($result) || 'deliver' !== ($result['action'] ?? '')) {
                    continue;
                }

                $backend = $this->adapters->getBackendAdapter($station);
                if (!$backend instanceof Liquidsoap) {
                    continue;
                }
                $commandResult = $backend->command($station, 'mcast_ai.toh ' . (string)$result['path']);
                if (str_contains(implode(' ', $commandResult), 'OK')) {
                    $this->interventions->confirmProgramFarewellDelivered($station, $result);
                }
            } catch (Throwable $e) {
                $this->logger->error('Program farewell task failed.', [
                    'station' => $station->id,
                    'exception' => $e,
                ]);
            }
        }
    }
}
