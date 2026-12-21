<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/** Pure resolver for AI announcer scheduling (program priority -> time slot -> none). */
final class ScheduleResolver
{
    private const int MINUTES_PER_DAY = 1440;

    /**
     * Expand a schedule into half-open weekly minute intervals [start, end) within [0, 10080).
     * Days are ISO-8601 (1 = Monday .. 7 = Sunday).
     * Overnight slots (start_time > end_time) start on each selected day and finish on the next day.
     *
     * @param array{days: int[], start_time: string, end_time: string} $schedule
     * @return list<array{0: int, 1: int}>
     */
    public static function toWeeklyIntervals(array $schedule): array
    {
        $startMin = self::parseMinutes($schedule['start_time']);
        $endMin = self::parseMinutes($schedule['end_time']);
        if ($startMin === $endMin) {
            throw new InvalidArgumentException('Start time and end time cannot be the same.');
        }

        $intervals = [];
        foreach ($schedule['days'] as $day) {
            $dayOffset = ($day - 1) * self::MINUTES_PER_DAY;
            if ($startMin < $endMin) {
                $intervals[] = [$dayOffset + $startMin, $dayOffset + $endMin];
            } else {
                // Overnight: [day startMin, day 1440) + [nextDay 0, nextDay endMin)
                $intervals[] = [$dayOffset + $startMin, $dayOffset + self::MINUTES_PER_DAY];
                if ($endMin > 0) {
                    $nextDayOffset = ($day % 7) * self::MINUTES_PER_DAY;
                    $intervals[] = [$nextDayOffset, $nextDayOffset + $endMin];
                }
            }
        }

        return $intervals;
    }

    /**
     * Check whether two schedules overlap at any minute of the week.
     *
     * @param array{days: int[], start_time: string, end_time: string} $a
     * @param array{days: int[], start_time: string, end_time: string} $b
     */
    public static function schedulesOverlap(array $a, array $b): bool
    {
        $intervalsA = self::toWeeklyIntervals($a);
        $intervalsB = self::toWeeklyIntervals($b);

        foreach ($intervalsA as [$aStart, $aEnd]) {
            foreach ($intervalsB as [$bStart, $bEnd]) {
                if ($aStart < $bEnd && $bStart < $aEnd) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Resolve which announcer acts at a given instant for a station.
     *
     * Priority:
     * 1. Active program with a valid announcer assignment (deterministic lowest playlist_id if multiple).
     * 2. Active time-slot schedule covering the instant in the station timezone.
     * 3. None (no random fallback).
     *
     * @param list<array{id: int, name: string, is_enabled?: bool}> $activePrograms
     * @param array<string, array{id: string, announcer_id: string, days: int[], start_time: string, end_time: string, is_enabled: bool}> $schedules
     * @param array<string|int, string> $programAssignments
     * @param array<string, array{id: string, name: string, provider: string, model: string, voice: string, language: string, style: string}> $announcers
     * @return array{
     *     announcer: ?array,
     *     source: 'program'|'schedule'|'none',
     *     program: ?array{id: int, name: string},
     *     schedule: ?array,
     *     station_time: string,
     *     timezone: string,
     *     reason: string
     * }
     */
    public static function resolve(
        string $stationTimezone,
        DateTimeInterface $moment,
        array $activePrograms,
        array $schedules,
        array $programAssignments,
        array $announcers,
    ): array {
        $tz = new DateTimeZone($stationTimezone ?: 'UTC');
        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone($tz);
        $formattedTime = $local->format('Y-m-d H:i');

        // 1. Program priority (deterministic: sort by playlist_id ascending)
        $matchingPrograms = [];
        foreach ($activePrograms as $program) {
            if (isset($program['is_enabled']) && !$program['is_enabled']) {
                continue;
            }
            $pid = (int)($program['id'] ?? 0);
            if ($pid <= 0) {
                continue;
            }
            $assignedId = $programAssignments[(string)$pid] ?? $programAssignments[$pid] ?? null;
            if (is_string($assignedId) && isset($announcers[$assignedId])) {
                $matchingPrograms[$pid] = [
                    'program' => [
                        'id' => $pid,
                        'name' => (string)($program['name'] ?? ''),
                        'schedules' => is_array($program['schedules'] ?? null) ? $program['schedules'] : [],
                    ],
                    'announcer' => $announcers[$assignedId],
                ];
            }
        }

        if ([] !== $matchingPrograms) {
            ksort($matchingPrograms, SORT_NUMERIC);
            $chosen = reset($matchingPrograms);
            return [
                'announcer' => $chosen['announcer'],
                'source' => 'program',
                'program' => $chosen['program'],
                'schedule' => null,
                'station_time' => $formattedTime,
                'timezone' => $tz->getName(),
                'reason' => count($matchingPrograms) > 1 ? 'program_multiple_lowest_id' : 'program_match',
            ];
        }

        // 2. Time-slot schedule in station timezone
        $isoDay = (int)$local->format('N'); // 1..7
        $weeklyMinute = (($isoDay - 1) * self::MINUTES_PER_DAY)
            + ((int)$local->format('H') * 60)
            + (int)$local->format('i');

        $orderedSchedules = array_values($schedules);
        usort($orderedSchedules, static fn(array $a, array $b): int => strcmp(
            ($a['start_time'] ?? '') . ':' . ($a['id'] ?? ''),
            ($b['start_time'] ?? '') . ':' . ($b['id'] ?? '')
        ));

        foreach ($orderedSchedules as $schedule) {
            if (!($schedule['is_enabled'] ?? false)) {
                continue;
            }
            $announcerId = (string)($schedule['announcer_id'] ?? '');
            if (!isset($announcers[$announcerId])) {
                continue;
            }
            foreach (self::toWeeklyIntervals($schedule) as [$start, $end]) {
                if ($weeklyMinute >= $start && $weeklyMinute < $end) {
                    return [
                        'announcer' => $announcers[$announcerId],
                        'source' => 'schedule',
                        'program' => null,
                        'schedule' => $schedule,
                        'station_time' => $formattedTime,
                        'timezone' => $tz->getName(),
                        'reason' => 'schedule_match',
                    ];
                }
            }
        }

        // 3. No match (never invent a random fallback)
        return [
            'announcer' => null,
            'source' => 'none',
            'program' => null,
            'schedule' => null,
            'station_time' => $formattedTime,
            'timezone' => $tz->getName(),
            'reason' => 'no_match',
        ];
    }

    public static function parseMinutes(string $time): int
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/D', $time, $m)) {
            throw new InvalidArgumentException('Invalid time format. Use HH:MM.');
        }
        return ((int)$m[1] * 60) + (int)$m[2];
    }

    /**
     * Resolve shift occurrence identity, start/end boundaries, next announcer, and next confirmed return
     * for the announcer active at $moment (handling overnight slots, day rollover, and station timezone).
     *
     * @return array{
     *     occurrence_key: string,
     *     minutes_since_start: ?int,
     *     minutes_until_end: ?int,
     *     slot_end_ts: ?int,
     *     next_announcer_name: ?string,
     *     next_return: ?array{date: string, time: string, weekday: int, days_ahead: int}
     * }
     */
    public static function resolveShiftContext(
        string $stationTimezone,
        DateTimeInterface $moment,
        array $activePrograms,
        array $schedules,
        array $programAssignments,
        array $announcers,
    ): array {
        $resolved = self::resolve($stationTimezone, $moment, $activePrograms, $schedules, $programAssignments, $announcers);
        $announcer = $resolved['announcer'];
        if (!is_array($announcer)) {
            return [
                'occurrence_key' => '',
                'minutes_since_start' => null,
                'minutes_until_end' => null,
                'slot_end_ts' => null,
                'next_announcer_name' => null,
                'next_return' => null,
            ];
        }

        $tz = new DateTimeZone($stationTimezone ?: 'UTC');
        $local = DateTimeImmutable::createFromInterface($moment)->setTimezone($tz);
        $announcerId = (string)$announcer['id'];

        // Program-assigned announcer: resolve start/end boundaries from the program's playlist schedule when available.
        if ('program' === $resolved['source'] && is_array($resolved['program'])) {
            $pid = (int)$resolved['program']['id'];
            $programSchedules = is_array($resolved['program']['schedules'] ?? null)
                ? $resolved['program']['schedules']
                : [];
            $isoDay = (int)$local->format('N');
            $weeklyMinute = (($isoDay - 1) * self::MINUTES_PER_DAY)
                + ((int)$local->format('H') * 60)
                + (int)$local->format('i');

            $matchedSlot = null;
            foreach ($programSchedules as $pSlot) {
                if (!is_array($pSlot) || empty($pSlot['start_time']) || empty($pSlot['end_time']) || empty($pSlot['days'])) {
                    continue;
                }
                foreach (self::toWeeklyIntervals($pSlot) as [$start, $end]) {
                    if ($weeklyMinute >= $start && $weeklyMinute < $end) {
                        $matchedSlot = $pSlot;
                        break 2;
                    }
                }
            }

            if (null === $matchedSlot) {
                return [
                    'occurrence_key' => "{$announcerId}|prog:{$pid}|" . $local->format('Y-m-d'),
                    'minutes_since_start' => null,
                    'minutes_until_end' => null,
                    'slot_end_ts' => null,
                    'next_announcer_name' => null,
                    'next_return' => null,
                ];
            }

            $startMin = self::parseMinutes((string)$matchedSlot['start_time']);
            $endMin = self::parseMinutes((string)$matchedSlot['end_time']);
            $curMin = ((int)$local->format('G') * 60) + (int)$local->format('i');
            $isOvernight = ($startMin > $endMin);
            if ($isOvernight && $curMin < $endMin) {
                $startDate = $local->modify('-1 day')->format('Y-m-d');
                $endDate = $local->format('Y-m-d');
            } elseif ($isOvernight) {
                $startDate = $local->format('Y-m-d');
                $endDate = $local->modify('+1 day')->format('Y-m-d');
            } else {
                $startDate = $local->format('Y-m-d');
                $endDate = $local->format('Y-m-d');
            }

            $slotStartDt = new DateTimeImmutable("{$startDate} {$matchedSlot['start_time']}:00", $tz);
            $slotEndDt = new DateTimeImmutable("{$endDate} {$matchedSlot['end_time']}:00", $tz);
            $minsSinceStart = (int)floor(($local->getTimestamp() - $slotStartDt->getTimestamp()) / 60);
            $minsUntilEnd = (int)ceil(($slotEndDt->getTimestamp() - $local->getTimestamp()) / 60);

            $afterEnd = $slotEndDt->modify('+60 seconds');
            $nextResolved = self::resolve($stationTimezone, $afterEnd, [], $schedules, $programAssignments, $announcers);
            $nextAnnouncerName = (is_array($nextResolved['announcer']) && ($nextResolved['announcer']['id'] ?? '') !== $announcerId)
                ? (string)$nextResolved['announcer']['name']
                : null;

            return [
                'occurrence_key' => "{$announcerId}|prog:{$pid}|{$startDate}|{$matchedSlot['start_time']}",
                'minutes_since_start' => $minsSinceStart,
                'minutes_until_end' => $minsUntilEnd,
                'slot_end_ts' => $slotEndDt->getTimestamp(),
                'next_announcer_name' => $nextAnnouncerName,
                'next_return' => null,
                'program_start_time' => (string)$matchedSlot['start_time'],
                'program_end_time' => (string)$matchedSlot['end_time'],
            ];
        }

        $slot = $resolved['schedule'];
        if (!is_array($slot)) {
            return [
                'occurrence_key' => '',
                'minutes_since_start' => null,
                'minutes_until_end' => null,
                'slot_end_ts' => null,
                'next_announcer_name' => null,
                'next_return' => null,
            ];
        }

        $startMin = self::parseMinutes((string)$slot['start_time']);
        $endMin = self::parseMinutes((string)$slot['end_time']);
        $curMin = ((int)$local->format('G') * 60) + (int)$local->format('i');

        $isOvernight = ($startMin > $endMin);
        if ($isOvernight && $curMin < $endMin) {
            // We are in the post-midnight tail of yesterday's overnight shift.
            $startDate = $local->modify('-1 day')->format('Y-m-d');
            $endDate = $local->format('Y-m-d');
        } elseif ($isOvernight) {
            $startDate = $local->format('Y-m-d');
            $endDate = $local->modify('+1 day')->format('Y-m-d');
        } else {
            $startDate = $local->format('Y-m-d');
            $endDate = $local->format('Y-m-d');
        }

        $slotStartDt = new DateTimeImmutable("{$startDate} {$slot['start_time']}:00", $tz);
        $slotEndDt = new DateTimeImmutable("{$endDate} {$slot['end_time']}:00", $tz);

        $minsSinceStart = (int)floor(($local->getTimestamp() - $slotStartDt->getTimestamp()) / 60);
        $minsUntilEnd = (int)ceil(($slotEndDt->getTimestamp() - $local->getTimestamp()) / 60);
        $slotId = (string)($slot['id'] ?? 'slot');
        $occurrenceKey = "{$announcerId}|slot:{$slotId}|{$startDate}|{$slot['start_time']}";

        // Next announcer immediately after this slot ends (+60s).
        $afterEnd = $slotEndDt->modify('+60 seconds');
        $nextResolved = self::resolve($stationTimezone, $afterEnd, [], $schedules, $programAssignments, $announcers);
        $nextAnnouncerName = (is_array($nextResolved['announcer']) && ($nextResolved['announcer']['id'] ?? '') !== $announcerId)
            ? (string)$nextResolved['announcer']['name']
            : null;

        // Next confirmed return for THIS announcer across the next 7 days strictly after $slotEndDt.
        $nextReturn = self::findNextReturn($tz, $slotEndDt, $announcerId, $schedules);

        return [
            'occurrence_key' => $occurrenceKey,
            'minutes_since_start' => $minsSinceStart,
            'minutes_until_end' => $minsUntilEnd,
            'slot_end_ts' => $slotEndDt->getTimestamp(),
            'next_announcer_name' => $nextAnnouncerName,
            'next_return' => $nextReturn,
        ];
    }

    /**
     * Find the earliest confirmed future shift start for $announcerId strictly after $afterDt (up to 7 days).
     *
     * @return ?array{date: string, time: string, weekday: int, days_ahead: int}
     */
    private static function findNextReturn(
        DateTimeZone $tz,
        DateTimeImmutable $afterDt,
        string $announcerId,
        array $schedules,
    ): ?array {
        $bestDt = null;
        $baseDay = $afterDt->setTime(0, 0, 0);

        for ($offset = 0; $offset <= 7; $offset++) {
            $dayDt = $baseDay->modify("+{$offset} days");
            $isoDay = (int)$dayDt->format('N');
            $dayStr = $dayDt->format('Y-m-d');

            foreach ($schedules as $s) {
                if (!($s['is_enabled'] ?? true) || (string)($s['announcer_id'] ?? '') !== $announcerId) {
                    continue;
                }
                $days = array_map('intval', is_array($s['days'] ?? null) ? $s['days'] : []);
                if (!in_array($isoDay, $days, true)) {
                    continue;
                }
                $candDt = new DateTimeImmutable("{$dayStr} {$s['start_time']}:00", $tz);
                if ($candDt->getTimestamp() <= $afterDt->getTimestamp()) {
                    continue;
                }
                if (null === $bestDt || $candDt->getTimestamp() < $bestDt->getTimestamp()) {
                    $bestDt = $candDt;
                }
            }
        }

        if (null === $bestDt) {
            return null;
        }

        $afterMidnight = $afterDt->setTime(0, 0, 0);
        $bestMidnight = $bestDt->setTime(0, 0, 0);
        $daysAhead = (int)round(($bestMidnight->getTimestamp() - $afterMidnight->getTimestamp()) / 86400);

        return [
            'date' => $bestDt->format('Y-m-d'),
            'time' => $bestDt->format('H:i'),
            'weekday' => (int)$bestDt->format('N'),
            'days_ahead' => max(0, $daysAhead),
        ];
    }

    /**
     * Format a confirmed next_return array into natural spoken language for pt-BR / es-ES / en-US.
     */
    public static function formatReturnNatural(?array $nextReturn, string $language): string
    {
        if (!is_array($nextReturn) || empty($nextReturn['time'])) {
            return '';
        }

        $time = (string)$nextReturn['time'];
        $daysAhead = (int)($nextReturn['days_ahead'] ?? 0);
        $weekday = (int)($nextReturn['weekday'] ?? 1);

        // Round technical buffer minutes (e.g. :55, :05) to the nearest clean hour/half-hour for natural speech.
        if (preg_match('/^(\d{2}):(\d{2})$/', $time, $m)) {
            $h = (int)$m[1];
            $min = (int)$m[2];
            if ($min >= 50) {
                $min = 0;
                $h++;
                if ($h >= 24) {
                    $h = 0;
                    $daysAhead++;
                    $weekday = ($weekday % 7) + 1;
                }
            } elseif ($min <= 10) {
                $min = 0;
            } elseif ($min >= 25 && $min <= 35) {
                $min = 30;
            }
            $time = sprintf('%02d:%02d', $h, $min);
        }

        $lang = strtolower(substr($language, 0, 2));

        if ('es' === $lang) {
            $days = [1 => 'el lunes', 2 => 'el martes', 3 => 'el miércoles', 4 => 'el jueves', 5 => 'el viernes', 6 => 'el sábado', 7 => 'el domingo'];
            $dayPart = match ($daysAhead) {
                0 => 'hoy',
                1 => 'mañana',
                default => $days[$weekday] ?? '',
            };
            return trim("{$dayPart} a las {$time}");
        }

        if ('en' === $lang) {
            $days = [1 => 'on Monday', 2 => 'on Tuesday', 3 => 'on Wednesday', 4 => 'on Thursday', 5 => 'on Friday', 6 => 'on Saturday', 7 => 'on Sunday'];
            $dayPart = match ($daysAhead) {
                0 => 'today',
                1 => 'tomorrow',
                default => $days[$weekday] ?? '',
            };
            return trim("{$dayPart} at {$time}");
        }

        // Default: Portuguese (pt-BR / pt-PT)
        $days = [1 => 'na segunda-feira', 2 => 'na terça-feira', 3 => 'na quarta-feira', 4 => 'na quinta-feira', 5 => 'na sexta-feira', 6 => 'no sábado', 7 => 'no domingo'];
        $dayPart = match ($daysAhead) {
            0 => 'hoje',
            1 => 'amanhã',
            default => $days[$weekday] ?? '',
        };
        if (preg_match('/^(\d{2}):(\d{2})$/', $time, $pm)) {
            $ph = (int)$pm[1];
            $pmin = (int)$pm[2];
            if (12 === $ph && 0 === $pmin) {
                return trim("{$dayPart} ao meio-dia");
            }
            if (0 === $ph && 0 === $pmin) {
                return trim("{$dayPart} à meia-noite");
            }
            if (0 === $pmin) {
                $hourWords = [
                    1 => 'uma da manhã', 2 => 'duas da manhã', 3 => 'três da manhã', 4 => 'quatro da manhã',
                    5 => 'cinco da manhã', 6 => 'seis da manhã', 7 => 'sete da manhã', 8 => 'oito da manhã',
                    9 => 'nove da manhã', 10 => 'dez da manhã', 11 => 'onze da manhã',
                    13 => 'uma da tarde', 14 => 'duas da tarde', 15 => 'três da tarde', 16 => 'quatro da tarde',
                    17 => 'cinco da tarde', 18 => 'seis da tarde', 19 => 'sete da noite', 20 => 'oito da noite',
                    21 => 'nove da noite', 22 => 'dez da noite', 23 => 'onze da noite',
                ];
                if (isset($hourWords[$ph])) {
                    $prep = (1 === $ph || 13 === $ph) ? 'à' : 'às';
                    return trim("{$dayPart} {$prep} {$hourWords[$ph]}");
                }
            }
            if (30 === $pmin) {
                if (12 === $ph) {
                    return trim("{$dayPart} ao meio-dia e meia");
                }
                if (0 === $ph) {
                    return trim("{$dayPart} à meia-noite e meia");
                }
                $h12 = $ph > 12 ? $ph - 12 : $ph;
                $period = $ph < 12 ? 'da manhã' : ($ph < 18 ? 'da tarde' : 'da noite');
                $numWords = [1 => 'uma', 2 => 'duas', 3 => 'três', 4 => 'quatro', 5 => 'cinco', 6 => 'seis', 7 => 'sete', 8 => 'oito', 9 => 'nove', 10 => 'dez', 11 => 'onze'];
                if (isset($numWords[$h12])) {
                    $prep = (1 === $h12) ? 'à' : 'às';
                    return trim("{$dayPart} {$prep} {$numWords[$h12]} e meia {$period}");
                }
            }
        }
        return trim("{$dayPart} às {$time}");
    }
}
