<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Playlists;

use App\Container\EntityManagerAwareTrait;
use App\Entity\Enums\PlaylistOrders;
use App\Entity\Enums\PlaylistSources;
use App\Entity\Enums\PlaylistTypes;
use App\Entity\Repository\StationPlaylistRepository;
use App\Entity\StationMedia;
use App\Entity\StationPlaylist;
use App\Entity\StationPlaylistMedia;
use App\Entity\StationSchedule;
use App\Http\Response;
use App\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;

/**
 * MCast: Create or update a Radio Program (recorded or composed show) and sync its linked playlists & schedules.
 */
final class SaveProgramAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly StationPlaylistRepository $playlistRepo
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response
    ): ResponseInterface {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();

        $mode = ($body['mode'] ?? 'composed') === 'recorded' ? 'recorded' : 'composed';
        $name = trim((string)($body['name'] ?? ''));
        $isEnabled = (bool)($body['is_enabled'] ?? true);

        $scheduleMode = in_array($body['schedule_mode'] ?? 'range', ['range', 'hourly', 'every_x_hours'], true)
            ? (string)$body['schedule_mode']
            : 'range';
        $recurrence = is_array($body['recurrence'] ?? null) ? $body['recurrence'] : null;

        $rawSchedules = is_array($body['schedules'] ?? null) ? $body['schedules'] : [];
        $schedules = [];
        if ('hourly' === $scheduleMode || 'every_x_hours' === $scheduleMode) {
            $stepHours = ('hourly' === $scheduleMode)
                ? 1
                : max(2, min(12, (int)($recurrence['every_hours'] ?? 2)));
            $startMinute = max(0, min(55, (int)($recurrence['start_minute'] ?? 0)));
            $durationMinutes = max(5, min(59 * $stepHours, (int)($recurrence['duration_minutes'] ?? 15)));
            $activeStart = (int)($recurrence['active_start'] ?? 0);
            $activeEnd = (int)($recurrence['active_end'] ?? 2359);
            $recDays = array_values(array_filter(array_map('intval', (array)($recurrence['days'] ?? []))));

            $startHour = intdiv($activeStart, 100);
            $endHour = intdiv($activeEnd, 100);
            if ($endHour < $startHour) {
                $endHour = 23;
            }
            for ($h = $startHour; $h <= $endHour; $h += $stepHours) {
                $st = $h * 100 + $startMinute;
                $en = $this->addMinutes($st, $durationMinutes);
                $schedules[] = [
                    'start_time' => $st,
                    'end_time' => $en,
                    'days' => $recDays,
                ];
            }
        } else {
            foreach ($rawSchedules as $s) {
                if (!is_array($s)) {
                    continue;
                }
                $schedules[] = [
                    'start_time' => (int)($s['start_time'] ?? 2200),
                    'end_time' => (int)($s['end_time'] ?? 2359),
                    'days' => array_values(array_filter(array_map('intval', (array)($s['days'] ?? [])))),
                ];
            }
        }
        if (empty($schedules)) {
            $schedules[] = [
                'start_time' => (int)($body['start_time'] ?? 2200),
                'end_time' => (int)($body['end_time'] ?? 2359),
                'days' => array_values(array_filter(array_map('intval', (array)($body['days'] ?? [])))),
            ];
        }
        $primaryStart = $schedules[0]['start_time'];
        $primaryEnd = $schedules[0]['end_time'];
        $primaryDays = $schedules[0]['days'];

        if ($name === '') {
            return $response->withStatus(400)->withJson([
                'success' => false,
                'message' => 'Informe o nome do programa.',
            ]);
        }

        $mainPlaylistId = (int)($body['main_playlist_id'] ?? 0);
        $playlist = $mainPlaylistId > 0
            ? $this->playlistRepo->requireForStation($mainPlaylistId, $station)
            : new StationPlaylist($station);

        $playlist->name = $name;
        $playlist->category = 'program';
        $playlist->is_enabled = $isEnabled;
        $playlist->source = PlaylistSources::Songs;
        $rawPolicy = (string)($body['request_policy'] ?? 'all');
        $requestPolicy = in_array($rawPolicy, ['all', 'program_only', 'disabled'], true) ? $rawPolicy : 'all';

        if ($mode === 'recorded') {
            $recordedMain = is_array($body['recorded_main'] ?? null) ? $body['recorded_main'] : [
                'source_type' => 'playlist',
                'playlist_id' => $mainPlaylistId,
                'order' => 'sequential',
            ];
            $recordedIntro = is_array($body['recorded_intro'] ?? null) ? $body['recorded_intro'] : ['source_type' => 'none'];
            $recordedOutro = is_array($body['recorded_outro'] ?? null) ? $body['recorded_outro'] : ['source_type' => 'none'];

            $mainType = (string)($recordedMain['source_type'] ?? 'playlist');
            $mainOrder = $this->normalizeOrder($recordedMain['order'] ?? null, 'sequential');

            if ('playlist' === $mainType && $mainPlaylistId <= 0 && !empty($recordedMain['playlist_id'])) {
                $playlist = $this->playlistRepo->requireForStation((int)$recordedMain['playlist_id'], $station);
                $playlist->name = $name;
                $playlist->category = 'program';
                $playlist->is_enabled = $isEnabled;
                $playlist->source = PlaylistSources::Songs;
            }

            $isConsecutiveHourly = count($schedules) > 1;
            if ($isConsecutiveHourly) {
                $sortedStarts = array_map(static fn(array $s): int => (int)$s['start_time'], $schedules);
                sort($sortedStarts);
                $baseDays = $schedules[0]['days'];
                sort($baseDays);
                $baseMinute = $sortedStarts[0] % 100;
                foreach ($schedules as $s) {
                    $d = $s['days'];
                    sort($d);
                    if ($d !== $baseDays || ((int)$s['start_time'] % 100) !== $baseMinute) {
                        $isConsecutiveHourly = false;
                        break;
                    }
                }
                if ($isConsecutiveHourly) {
                    for ($i = 1, $n = count($sortedStarts); $i < $n; $i++) {
                        if (($sortedStarts[$i] - $sortedStarts[$i - 1]) !== 100) {
                            $isConsecutiveHourly = false;
                            break;
                        }
                    }
                }
            }
            if ($isConsecutiveHourly) {
                $firstStart = min(array_map(static fn(array $s): int => (int)$s['start_time'], $schedules));
                $lastStart = max(array_map(static fn(array $s): int => (int)$s['start_time'], $schedules));
                $recordedWindows = [[
                    'start_time' => intdiv($firstStart, 100) * 100,
                    'end_time' => $this->addMinutes($lastStart, 15),
                    'days' => $schedules[0]['days'],
                ]];
            } else {
                $recordedWindows = array_map(
                    fn(array $s) => [
                        'start_time' => $s['start_time'],
                        'end_time' => $this->addMinutes($s['start_time'], 15),
                        'days' => $s['days'],
                    ],
                    $schedules
                );
            }
            $playlist->type = PlaylistTypes::OncePerHour;
            $playlist->play_per_hour_minute = $primaryStart % 100;
            $playlist->order = $this->toPlaylistOrder($mainOrder);
            $opts = array_values(array_filter(
                $playlist->backend_options,
                static fn(string $o): bool => $o !== StationPlaylist::OPTION_PLAY_SINGLE_TRACK
            ));
            $playlist->backend_options = $opts;

            $playlist->intro_outro_config = [
                'intro' => $this->buildStageIntroOutro($recordedIntro, 'random'),
                'outro' => $this->buildStageIntroOutro($recordedOutro, 'random'),
            ];

            $existingPlaylistId = $mainPlaylistId > 0 ? $playlist->id : 0;
            $playlist->program_config = [
                'mode' => 'recorded',
                'request_policy' => $requestPolicy,
                'schedule_mode' => $scheduleMode,
                'recurrence' => $recurrence,
                'start_time' => $primaryStart,
                'end_time' => $this->addMinutes($primaryStart, 15),
                'days' => $primaryDays,
                'schedules' => $schedules,
                'recorded_intro' => $this->normalizeStagePayload($recordedIntro, 'random'),
                'recorded_main' => $this->normalizeStagePayload($recordedMain, 'sequential', $existingPlaylistId),
                'recorded_outro' => $this->normalizeStagePayload($recordedOutro, 'random'),
            ];
            $this->em->persist($playlist);
            $this->syncSchedules($playlist, $recordedWindows);
            $this->em->flush();

            if ('file' === $mainType || 'folder' === $mainType) {
                $this->syncMediaFromStage($station, $playlist, $recordedMain);
                $this->em->flush();
            }

            return $response->withJson([
                'success' => true,
                'id' => $playlist->id,
                'message' => sprintf('Programa gravado "%s" salvo com sucesso!', $playlist->name),
            ]);
        }

        // Composed program: Intro & Outro jingles (supports playlist, file, or folder)
        $composedIntro = is_array($body['composed_intro'] ?? null) ? $body['composed_intro'] : [
            'source_type' => 'playlist',
            'playlist_id' => (int)($body['intro_playlist_id'] ?? 0),
            'order' => 'random',
        ];
        $composedMain = is_array($body['composed_main'] ?? null) ? $body['composed_main'] : [
            'source_type' => 'playlist',
            'playlist_id' => $mainPlaylistId,
            'order' => 'random',
        ];
        $composedOutro = is_array($body['composed_outro'] ?? null) ? $body['composed_outro'] : [
            'source_type' => 'playlist',
            'playlist_id' => (int)($body['outro_playlist_id'] ?? 0),
            'order' => 'random',
        ];

        $introType = (string)($composedIntro['source_type'] ?? 'playlist');
        $outroType = (string)($composedOutro['source_type'] ?? 'playlist');
        $mainType = (string)($composedMain['source_type'] ?? 'playlist');
        $mainOrder = $this->normalizeOrder($composedMain['order'] ?? null, 'shuffle');

        $introId = 'playlist' === $introType ? (int)($composedIntro['playlist_id'] ?? $body['intro_playlist_id'] ?? 0) : 0;
        $outroId = 'playlist' === $outroType ? (int)($composedOutro['playlist_id'] ?? $body['outro_playlist_id'] ?? 0) : 0;

        $introHasSource = ('playlist' === $introType && $introId > 0)
            || ('file' === $introType && '' !== trim((string)($composedIntro['media_path'] ?? '')))
            || ('folder' === $introType && '' !== trim((string)($composedIntro['folder'] ?? '')));
        $outroHasSource = ('playlist' === $outroType && $outroId > 0)
            || ('file' === $outroType && '' !== trim((string)($composedOutro['media_path'] ?? '')))
            || ('folder' === $outroType && '' !== trim((string)($composedOutro['folder'] ?? '')));

        $existingPlaylistId = $mainPlaylistId > 0 ? $playlist->id : 0;
        $rawInsertions = is_array($body['insertions'] ?? null) ? $body['insertions'] : [];
        $cleanInsertions = $this->syncSubSources(
            $station,
            $playlist->name,
            $existingPlaylistId,
            $rawInsertions,
            $schedules,
            $isEnabled,
            true
        );

        $rawExtraMusic = is_array($body['extra_music_sources'] ?? null) ? $body['extra_music_sources'] : [];
        $cleanExtraMusicSources = $this->syncSubSources(
            $station,
            $playlist->name,
            $existingPlaylistId,
            $rawExtraMusic,
            $schedules,
            $isEnabled,
            false
        );

        // Sync Intro & Outro (playlist -> scheduled jingle playlists; file/folder -> intro_outro_config)
        $ioConfig = [
            'intro' => ['mode' => 'off'],
            'outro' => ['mode' => 'off'],
        ];

        if ('playlist' === $introType && $introId > 0) {
            $introPl = $this->playlistRepo->requireForStation($introId, $station);
            $introWindows = array_map(
                fn(array $s) => [
                    'start_time' => $s['start_time'],
                    'end_time' => $this->addMinutes($s['start_time'], 15),
                    'days' => $s['days'],
                ],
                $schedules
            );
            $introPl->is_enabled = $isEnabled;
            $introPl->is_jingle = true;
            $introPl->category = 'jingle';
            $introPl->type = PlaylistTypes::OncePerHour;
            $introPl->play_per_hour_minute = $primaryStart % 100;
            $this->em->persist($introPl);
            $this->syncSchedules($introPl, $introWindows);
        } elseif ($introHasSource) {
            $ioConfig['intro'] = $this->buildStageIntroOutro($composedIntro, 'random');
            $ioConfig['intro']['mode'] = 'on_playlist_enter';
        }

        if ('playlist' === $outroType && $outroId > 0) {
            $outroPl = $this->playlistRepo->requireForStation($outroId, $station);
            $outroWindows = array_map(
                fn(array $s) => [
                    'start_time' => $this->addMinutes($s['end_time'], -5),
                    'end_time' => $s['end_time'],
                    'days' => $s['days'],
                ],
                $schedules
            );
            $outroPl->is_enabled = $isEnabled;
            $outroPl->is_jingle = true;
            $outroPl->category = 'jingle';
            $outroPl->type = PlaylistTypes::OncePerHour;
            $outroPl->play_per_hour_minute = $this->addMinutes($primaryEnd, -5) % 100;
            $this->em->persist($outroPl);
            $this->syncSchedules($outroPl, $outroWindows);
        } elseif ($outroHasSource) {
            $ioConfig['outro'] = $this->buildStageIntroOutro($composedOutro, 'random');
            $ioConfig['outro']['mode'] = 'on_playlist_exit';
        }

        // Main music playlist for the composed program
        $playlist->type = PlaylistTypes::Standard;
        $playlist->order = $this->toPlaylistOrder($mainOrder);
        $playlist->intro_outro_config = $ioConfig;
        $playlist->program_config = [
            'mode' => 'composed',
            'request_policy' => $requestPolicy,
            'schedule_mode' => $scheduleMode,
            'recurrence' => $recurrence,
            'start_time' => $primaryStart,
            'end_time' => $primaryEnd,
            'days' => $primaryDays,
            'schedules' => $schedules,
            'intro_playlist_id' => $introId,
            'outro_playlist_id' => $outroId,
            'composed_intro' => $this->normalizeStagePayload($composedIntro, 'random', $introId),
            'composed_main' => $this->normalizeStagePayload($composedMain, 'random', $existingPlaylistId),
            'composed_outro' => $this->normalizeStagePayload($composedOutro, 'random', $outroId),
            'insertions' => $cleanInsertions,
            'extra_music_sources' => $cleanExtraMusicSources,
        ];
        $this->em->persist($playlist);
        $this->syncSchedules($playlist, $schedules);
        $this->em->flush();

        if ('file' === $mainType || 'folder' === $mainType) {
            $this->syncMediaFromStage($station, $playlist, $composedMain);
            $this->em->flush();
        }

        return $response->withJson([
            'success' => true,
            'id' => $playlist->id,
            'message' => sprintf('Programa "%s" salvo e sincronizado no AutoDJ!', $playlist->name),
        ]);
    }

    /**
     * Sync program insertions or extra music sources (supporting playlist, file, or folder).
     *
     * @param array<int, mixed> $rawItems
     * @param array<int, array{start_time: int, end_time: int, days: int[]}> $schedules
     * @return array<int, array<string, mixed>>
     */
    private function syncSubSources(
        \App\Entity\Station $station,
        string $programName,
        int $existingPlaylistId,
        array $rawItems,
        array $schedules,
        bool $isEnabled,
        bool $isJingle
    ): array {
        $clean = [];
        foreach ($rawItems as $item) {
            if (!is_array($item)) {
                continue;
            }
            $sourceType = in_array($item['source_type'] ?? 'playlist', ['playlist', 'file', 'folder'], true)
                ? (string)$item['source_type']
                : 'playlist';
            $itemPlId = (int)($item['playlist_id'] ?? 0);
            $mediaPath = ltrim(trim((string)($item['media_path'] ?? '')), '/');
            $folder = trim((string)($item['folder'] ?? ''), '/');
            $rule = in_array($item['rule'] ?? 'songs', ['songs', 'minutes', 'hourly', 'once'], true)
                ? (string)$item['rule']
                : 'songs';
            $every = 'hourly' === $rule
                ? max(0, min(59, (int)($item['every'] ?? 0)))
                : max(1, (int)($item['every'] ?? ($isJingle ? 3 : 2)));

            $targetPl = null;
            if ('playlist' === $sourceType) {
                if ($itemPlId <= 0 || ($existingPlaylistId > 0 && $itemPlId === $existingPlaylistId)) {
                    continue;
                }
                $targetPl = $this->playlistRepo->requireForStation($itemPlId, $station);
            } else {
                if (('file' === $sourceType && '' === $mediaPath) || ('folder' === $sourceType && '' === $folder)) {
                    continue;
                }
                if ($itemPlId > 0 && $itemPlId !== $existingPlaylistId) {
                    $targetPl = $this->playlistRepo->findForStation($itemPlId, $station);
                }
                if (null === $targetPl) {
                    $label = 'file' === $sourceType ? basename($mediaPath) : basename($folder);
                    $prefix = $isJingle ? 'Inserção' : 'Música';
                    $targetPl = new StationPlaylist($station);
                    $targetPl->name = mb_substr(sprintf('%s - %s (%s)', $programName, $label, $prefix), 0, 190);
                    $targetPl->is_jingle = $isJingle;
                    $targetPl->category = $isJingle ? 'jingle' : 'music';
                    $targetPl->order = PlaylistOrders::Shuffle;
                }
            }

            $targetPl->is_enabled = $isEnabled;
            if ('minutes' === $rule) {
                $targetPl->type = PlaylistTypes::OncePerXMinutes;
                $targetPl->play_per_minutes = $every;
            } elseif ('hourly' === $rule) {
                $targetPl->type = PlaylistTypes::OncePerHour;
                $targetPl->play_per_hour_minute = $every;
            } elseif ('once' === $rule) {
                $targetPl->type = PlaylistTypes::OncePerXMinutes;
                $targetPl->play_per_minutes = 1440;
            } else {
                $targetPl->type = PlaylistTypes::OncePerXSongs;
                $targetPl->play_per_songs = $every;
            }
            $this->em->persist($targetPl);
            $this->em->flush();
            // Offset sub-sources (+6 min start / -5 min end) so even if the previous song runs past
            // the top of the hour, the program's opening jingle + first song ALWAYS play before any insertion.
            $subSchedules = array_map(
                fn(array $s) => [
                    'start_time' => $this->addMinutes($s['start_time'], 6),
                    'end_time' => $this->addMinutes($s['end_time'], -5),
                    'days' => $s['days'],
                ],
                $schedules
            );
            if ('playlist' === $sourceType) {
                $this->mergeSchedules($targetPl, $subSchedules);
            } else {
                $this->syncSchedules($targetPl, $subSchedules);
            }

            if ('file' === $sourceType || 'folder' === $sourceType) {
                $this->syncMediaFromStage($station, $targetPl, [
                    'source_type' => $sourceType,
                    'media_path' => $mediaPath,
                    'folder' => $folder,
                ]);
            }

            $clean[] = [
                'source_type' => $sourceType,
                'playlist_id' => $targetPl->id,
                'media_path' => 'file' === $sourceType ? $mediaPath : '',
                'folder' => 'folder' === $sourceType ? $folder : '',
                'rule' => $rule,
                'every' => $every,
            ];
        }

        return $clean;
    }

    /**
     * Merge schedule windows into a shared playlist without wiping schedules from other programs.
     *
     * @param array<int, array{start_time: int, end_time: int, days: int[]}> $schedules
     */
    private function mergeSchedules(StationPlaylist $playlist, array $schedules): void
    {
        $existingKeys = [];
        foreach ($playlist->schedule_items as $existing) {
            $days = $existing->days;
            sort($days);
            $existingKeys[$existing->start_time . '-' . $existing->end_time . '-' . implode(',', $days)] = true;
        }

        foreach ($schedules as $window) {
            $days = $window['days'];
            sort($days);
            $key = $window['start_time'] . '-' . $window['end_time'] . '-' . implode(',', $days);
            if (isset($existingKeys[$key])) {
                continue;
            }
            $sched = new StationSchedule($playlist);
            $sched->start_time = $window['start_time'];
            $sched->end_time = $window['end_time'];
            $sched->days = $window['days'];
            $this->em->persist($sched);
            $playlist->schedule_items->add($sched);
            $existingKeys[$key] = true;
        }
    }

    /**
     * @param array<int, array{start_time: int, end_time: int, days: int[]}> $schedules
     */
    private function syncSchedules(StationPlaylist $playlist, array $schedules): void
    {
        foreach ($playlist->schedule_items as $existing) {
            $this->em->remove($existing);
        }
        $playlist->schedule_items->clear();

        foreach ($schedules as $window) {
            $sched = new StationSchedule($playlist);
            $sched->start_time = $window['start_time'];
            $sched->end_time = $window['end_time'];
            $sched->days = $window['days'];
            $this->em->persist($sched);
            $playlist->schedule_items->add($sched);
        }
    }

    private function addMinutes(int $hhmm, int $delta): int
    {
        $h = intdiv($hhmm, 100);
        $m = $hhmm % 100;
        $total = (($h * 60 + $m + $delta) % 1440 + 1440) % 1440;
        return intdiv($total, 60) * 100 + ($total % 60);
    }

    /**
     * @param array<string, mixed> $stage
     * @return array<string, mixed>
     */
    private function buildStageIntroOutro(array $stage, string $defaultOrder): array
    {
        $type = (string)($stage['source_type'] ?? 'none');
        if (!in_array($type, ['playlist', 'file', 'folder'], true)) {
            return ['mode' => 'off'];
        }
        $playlistId = (int)($stage['playlist_id'] ?? 0);
        $mediaPath = ltrim(trim((string)($stage['media_path'] ?? '')), '/');
        $folder = trim((string)($stage['folder'] ?? ''), '/');
        $order = ('sequential' === ($stage['order'] ?? $defaultOrder)) ? 'sequential' : 'random';

        if (
            ('playlist' === $type && $playlistId <= 0)
            || ('file' === $type && '' === $mediaPath)
            || ('folder' === $type && '' === $folder)
        ) {
            return ['mode' => 'off'];
        }

        return [
            'mode' => 'every_track',
            'every_n' => 1,
            'source_type' => $type,
            'playlist_id' => 'playlist' === $type ? $playlistId : null,
            'media_path' => 'file' === $type ? $mediaPath : null,
            'folder' => 'folder' === $type ? $folder : null,
            'order' => $order,
            'hide_metadata' => true,
        ];
    }

    /**
     * @param array<string, mixed> $stage
     * @return array<string, mixed>
     */
    private function normalizeStagePayload(array $stage, string $defaultOrder, ?int $fallbackPlaylistId = null): array
    {
        $type = (string)($stage['source_type'] ?? 'none');
        return [
            'source_type' => $type,
            'playlist_id' => (int)($stage['playlist_id'] ?? $fallbackPlaylistId ?? 0),
            'media_path' => ltrim(trim((string)($stage['media_path'] ?? '')), '/'),
            'folder' => trim((string)($stage['folder'] ?? ''), '/'),
            'order' => $this->normalizeOrder($stage['order'] ?? null, $defaultOrder),
        ];
    }

    private function normalizeOrder(mixed $raw, string $default): string
    {
        return match ((string)$raw) {
            'shuffle', 'random', 'sequential' => (string)$raw,
            default => $default,
        };
    }

    private function toPlaylistOrder(string $order): PlaylistOrders
    {
        return match ($order) {
            'sequential' => PlaylistOrders::Sequential,
            'random' => PlaylistOrders::Random,
            default => PlaylistOrders::Shuffle,
        };
    }

    /**
     * @param array<string, mixed> $stage
     */
    private function syncMediaFromStage(\App\Entity\Station $station, StationPlaylist $playlist, array $stage): void
    {
        $type = (string)($stage['source_type'] ?? 'playlist');
        $storageLocation = $station->media_storage_location;

        if ('file' === $type) {
            $path = ltrim(trim((string)($stage['media_path'] ?? '')), '/');
            if ('' === $path) {
                return;
            }
            /** @var StationMedia[] $mediaList */
            $mediaList = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    WHERE sm.storage_location = :loc AND sm.path = :path
                DQL
            )->setParameter('loc', $storageLocation)
                ->setParameter('path', $path)
                ->getResult();
        } else {
            $folder = trim((string)($stage['folder'] ?? ''), '/');
            if ('' === $folder) {
                return;
            }
            /** @var StationMedia[] $mediaList */
            $mediaList = $this->em->createQuery(
                <<<'DQL'
                    SELECT sm FROM App\Entity\StationMedia sm
                    WHERE sm.storage_location = :loc AND sm.path LIKE :prefix
                    ORDER BY sm.path ASC
                DQL
            )->setParameter('loc', $storageLocation)
                ->setParameter('prefix', $folder . '/%')
                ->getResult();
        }

        $this->em->createQuery(
            'DELETE FROM App\Entity\StationPlaylistMedia spm WHERE spm.playlist = :playlist'
        )->setParameter('playlist', $playlist)->execute();

        $weight = 1;
        foreach ($mediaList as $media) {
            $spm = new StationPlaylistMedia($playlist, $media);
            $spm->weight = $weight++;
            $this->em->persist($spm);
        }
    }
}
