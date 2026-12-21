<?php

declare(strict_types=1);

namespace App\Service\AiAnnouncers;

use InvalidArgumentException;
use RuntimeException;

/** Private station configuration, persisted with the existing station config volume. */
final class Store
{
    public const array PROVIDERS = ['elevenlabs', 'google', 'openai'];
    public const array TEXT_PROVIDERS = ['deepseek'];
    public const array ALL_KEY_PROVIDERS = ['elevenlabs', 'google', 'openai', 'deepseek'];
    public const array LANGUAGES = ['pt-BR', 'pt-PT', 'en-US', 'es-ES'];

    public static function defaultContentModules(): array
    {
        $base = static fn(bool $enabled, int $freq, int $minInt, int $maxDur, int $prio, string $source = 'mcast'): array => [
            'enabled' => $enabled,
            'start_time' => '00:00',
            'end_time' => '23:59',
            'frequency_minutes' => $freq,
            'min_interval_minutes' => $minInt,
            'max_duration_seconds' => $maxDur,
            'priority' => $prio,
            'source' => $source,
        ];

        return [
            'shift_intro_farewell' => $base(true, 60, 30, 15, 10, 'schedule'),
            'music_intro' => $base(true, 15, 8, 12, 8, 'queue'),
            'music_facts' => [
                ...$base(false, 45, 20, 18, 6, 'editorial_wikidata'),
                'ignore_album' => false,
                'ignore_release_year' => false,
                'ignore_label' => false,
                'ignore_producer' => false,
                'ignore_chart_position' => false,
            ],
            'cultural_trivia' => $base(false, 90, 45, 18, 4, 'editorial'),
            'news' => $base(false, 60, 30, 25, 7, 'rss_news'),
            'weather' => $base(false, 60, 30, 18, 7, 'met_norway'),
            'sports' => $base(false, 90, 45, 20, 5, 'agencia_brasil_sports'),
            'events' => $base(false, 120, 60, 18, 5, 'editorial'),
            'listener_requests' => $base(true, 10, 5, 15, 9, 'requests'),
            'station_campaigns' => $base(false, 60, 30, 18, 6, 'editorial'),
            'traffic' => $base(false, 30, 20, 18, 8, 'unconfigured'),
        ];
    }

    public const array DELIVERY_MODES = ['separated', 'mixed_over_music'];

    public static function defaultTimeAnnouncement(): array
    {
        return [
            'enabled' => false,
            'mode' => 'top_of_hour', // 'top_of_hour' | 'every_x_minutes' | 'specific_minutes'
            'interval_minutes' => 30,
            'specific_minutes' => [0, 30],
            'days' => [1, 2, 3, 4, 5, 6, 7],
            'start_time' => '06:00',
            'end_time' => '23:00',
            'combine_with_music' => true,
            'overlay_enabled' => false, // pre-generate the top-of-hour WAV (opt-in)
            'tolerance_seconds' => 300,
        ];
    }

    public static function defaultAutomation(): array
    {
        return [
            'enabled' => false,
            'radio_name' => '',
            'guidelines' => '',
            'target_seconds' => 12,
            'frequency_mode' => 'songs', // 'songs' | 'minutes'
            'frequency_value' => 4,
            'daily_limit' => 500,
            'delivery_mode' => 'mixed_over_music', // 'mixed_over_music' (default) | 'separated'
            'delivery_mode_by_type' => [], // optional per-interaction override: ['news' => 'separated', ...]
            'mix_duck_percent' => 20, // 5..50 (%)
            'mix_delay_seconds' => 1.0, // 0..30 (s)
            'voice_gain_db' => 0.0, // -12..+12 dB
            'clive_delay_seconds' => 4,
            'announce_name_enabled' => true,
            'announce_name_every' => 3,
            'greeting_enabled' => true,
            'greeting_every' => 3,
            'greeting_morning_start' => '05:00',
            'greeting_afternoon_start' => '12:00',
            'greeting_night_start' => '18:00',
            'shift_intro_enabled' => true,
            'shift_farewell_enabled' => true,
            'shift_farewell_announce_return' => true,
            'lunch_greeting_enabled' => true,
            'lunch_greeting_start' => '11:30',
            'lunch_greeting_end' => '13:30',
            'program_mention_enabled' => true,
            'program_mentions_per_hour' => 3,
            'backsell_enabled' => true,
            'weekday_awareness_enabled' => true,
            'weekday_awareness_frequency' => 'medium',
            'vary_length_enabled' => true,
            'respect_intro_ramp_enabled' => true,
            'natural_minimal_phrasing_enabled' => true,
            'smooth_ducking_enabled' => true,
            'title_hook_enabled' => true,
            'tone_profile' => 'natural_fm',
            'spontaneity_level' => 'balanced',
            'request_announcements_enabled' => true,
            'request_announcements_daily_limit' => 30,
            'invite_chat_enabled' => false,
            'invite_site_url' => '',
            'invite_cooldown_minutes' => 60,
            'pause_when_no_humans' => false,
            'min_human_listeners' => 1,
            'min_listener_seconds' => 15,
            'pause_grace_minutes' => 5,
            'bot_user_agents' => '',
            'bot_ips' => '',
            'request_filter_auto_enabled' => true,
            'request_filter_ai_enabled' => true,
            'request_filter_action' => 'block_with_notice',
            'request_blocked_terms' => [],
            'time_announcement' => self::defaultTimeAnnouncement(),
            'time_signal' => [
                'enabled' => false, // hourly signal (opt-in)
                'media_path' => '', // empty = bundled beep
                'days' => [1, 2, 3, 4, 5, 6, 7],
                'start_time' => '00:00',
                'end_time' => '23:59',
                'volume_db' => 0.0,
            ],
        ];
    }

    public function read(string $directory): array
    {
        $path = $directory . '/mcast-ai-announcers.json';
        if (!is_file($path)) {
            return [
                'announcers' => [],
                'keys' => [],
                'schedules' => [],
                'program_assignments' => [],
                'program_settings' => [],
                'pronunciations' => [],
                'content_modules' => self::defaultContentModules(),
                'editorial_items' => [],
                'automation' => self::defaultAutomation(),
                'history' => [],
                'request_meta' => [],
                'runtime' => ['songs_since_last' => 0, 'last_generated_at' => 0, 'last_time_announced_at' => 0, 'daily_date' => '', 'daily_count' => 0, 'request_daily_date' => '', 'request_daily_count' => 0, 'last_played_announcer_id' => '', 'played_since_name' => 0, 'played_since_greeting' => 0],
            ];
        }
        $contents = file_get_contents($path);
        if (false === $contents) {
            throw new RuntimeException('Cannot read AI announcer configuration.');
        }
        $data = json_decode($contents, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($data) || !is_array($data['announcers'] ?? null) || !is_array($data['keys'] ?? null)) {
            throw new RuntimeException('Invalid AI announcer configuration.');
        }
        if (isset($data['schedules']) && !is_array($data['schedules'])) {
            throw new RuntimeException('Invalid AI announcer configuration.');
        }
        if (isset($data['program_assignments']) && !is_array($data['program_assignments'])) {
            throw new RuntimeException('Invalid AI announcer configuration.');
        }
        if (isset($data['program_settings']) && !is_array($data['program_settings'])) {
            throw new RuntimeException('Invalid AI announcer configuration.');
        }
        foreach ($data['announcers'] as $aid => $ann) {
            if (is_array($ann)) {
                $data['announcers'][$aid]['reverb_enabled'] = !isset($ann['reverb_enabled']) || (bool)$ann['reverb_enabled'];
                $data['announcers'][$aid]['reverb_intensity'] = isset($ann['reverb_intensity'])
                    ? max(0, min(100, (int)$ann['reverb_intensity']))
                    : AudioChain::DEFAULT_REVERB_INTENSITY;
                $data['announcers'][$aid]['module_overrides'] = is_array($ann['module_overrides'] ?? null)
                    ? $ann['module_overrides']
                    : [];
                $annTone = trim((string)($ann['tone_profile'] ?? ''));
                $data['announcers'][$aid]['tone_profile'] = in_array($annTone, self::VALID_TONE_PROFILES, true) ? $annTone : '';
                $data['announcers'][$aid]['avatar_url'] = mb_substr(trim((string)($ann['avatar_url'] ?? '')), 0, 500);
                $data['announcers'][$aid]['editorial_themes'] = self::sanitizeEditorialThemes((string)($ann['editorial_themes'] ?? ''));
                $slMode = trim((string)($ann['speech_length_mode'] ?? 'auto'));
                $data['announcers'][$aid]['speech_length_mode'] = in_array($slMode, self::VALID_SPEECH_LENGTH_MODES, true) ? $slMode : 'auto';
                $data['announcers'][$aid]['speech_mix_weights'] = self::normalizeSpeechMixWeights(
                    is_array($ann['speech_mix_weights'] ?? null) ? $ann['speech_mix_weights'] : []
                );
                $data['announcers'][$aid]['music_bed'] = self::normalizeMusicBed(
                    is_array($ann['music_bed'] ?? null) ? $ann['music_bed'] : []
                );
                $data['announcers'][$aid]['blocked_modules'] = self::normalizeBlockedModules(
                    is_array($ann['blocked_modules'] ?? null) ? $ann['blocked_modules'] : [],
                    $data['announcers'][$aid]['tone_profile']
                );
            }
        }
        $data['schedules'] = $data['schedules'] ?? [];
        $data['program_assignments'] = $data['program_assignments'] ?? [];
        $data['program_settings'] = is_array($data['program_settings'] ?? null) ? $data['program_settings'] : [];
        $data['pronunciations'] = is_array($data['pronunciations'] ?? null) ? $data['pronunciations'] : [];
        $rawModules = is_array($data['content_modules'] ?? null) ? $data['content_modules'] : [];
        $defaults = self::defaultContentModules();
        $mergedModules = [];
        foreach ($defaults as $key => $def) {
            $mergedModules[$key] = array_merge($def, is_array($rawModules[$key] ?? null) ? $rawModules[$key] : []);
        }
        $data['content_modules'] = $mergedModules;
        $data['editorial_items'] = is_array($data['editorial_items'] ?? null) ? $data['editorial_items'] : [];
        $rawAuto = is_array($data['automation'] ?? null) ? $data['automation'] : [];
        $data['automation'] = array_merge(self::defaultAutomation(), $rawAuto);
        $data['automation']['time_announcement'] = array_merge(
            self::defaultTimeAnnouncement(),
            is_array($rawAuto['time_announcement'] ?? null) ? $rawAuto['time_announcement'] : []
        );
        $data['history'] = is_array($data['history'] ?? null) ? $data['history'] : [];
        $data['request_meta'] = is_array($data['request_meta'] ?? null) ? $data['request_meta'] : [];
        $data['runtime'] = array_merge(
            [
                'songs_since_last' => 0,
                'last_generated_at' => 0,
                'last_time_announced_at' => 0,
                'daily_date' => '',
                'daily_count' => 0,
                'daily_generated' => 0,
                'daily_played' => 0,
                'daily_discarded' => 0,
                'recent_counted_song_ids' => [],
                'module_last_used' => [],
                'request_daily_date' => '',
                'request_daily_count' => 0,
                'last_played_announcer_id' => '',
                'last_farewell_announcer_id' => '',
                'last_intro_occurrence_key' => '',
                'last_farewell_occurrence_key' => '',
                'played_since_name' => 0,
                'played_since_greeting' => 0,
            ],
            is_array($data['runtime'] ?? null) ? $data['runtime'] : []
        );
        return $data;
    }

    public function publicState(string $directory): array
    {
        $data = $this->read($directory);
        $schedules = array_values($data['schedules']);
        usort($schedules, static fn(array $a, array $b): int => strcmp(
            ($a['start_time'] ?? '') . ':' . ($a['id'] ?? ''),
            ($b['start_time'] ?? '') . ':' . ($b['id'] ?? '')
        ));

        $pronunciations = array_values($data['pronunciations']);
        usort($pronunciations, static fn(array $a, array $b): int => strcasecmp((string)($a['term'] ?? ''), (string)($b['term'] ?? '')));

        $publicSources = array_replace_recursive(
            self::defaultContentSources(),
            is_array($data['content_sources'] ?? null) ? $data['content_sources'] : []
        );
        $hasTrafficKey = '' !== trim((string)($publicSources['traffic']['api_key'] ?? ''));
        unset($publicSources['traffic']['api_key']);
        $publicSources['traffic']['api_key_configured'] = $hasTrafficKey;

        return [
            'announcers' => array_values($data['announcers']),
            'configured' => array_combine(self::ALL_KEY_PROVIDERS, array_map(
                static fn(string $provider): bool => '' !== ($data['keys'][$provider] ?? ''),
                self::ALL_KEY_PROVIDERS
            )),
            'schedules' => $schedules,
            'program_assignments' => (object)$data['program_assignments'],
            'program_settings' => (object)$data['program_settings'],
            'pronunciations' => $pronunciations,
            'content_modules' => $data['content_modules'] ?? self::defaultContentModules(),
            'content_sources' => $publicSources,
            'editorial_items' => array_values(is_array($data['editorial_items'] ?? null) ? $data['editorial_items'] : []),
            'automation' => $data['automation'],
            'history' => array_slice(array_values($data['history']), 0, 50),
        ];
    }

    public function find(string $directory, string $id): array
    {
        return $this->read($directory)['announcers'][$id]
            ?? throw new InvalidArgumentException('AI announcer not found.');
    }

    public function save(string $directory, array $input, ?string $id = null): array
    {
        $profile = $this->validate($input);
        return $this->update($directory, function (array &$data) use ($profile, $id, $directory): array {
            if (null !== $id && !isset($data['announcers'][$id])) {
                throw new InvalidArgumentException('AI announcer not found.');
            }
            // Technical bound on configuration size; not an on-air scheduling rule.
            if (null === $id && count($data['announcers']) >= 100) {
                throw new InvalidArgumentException('The station has reached the limit of 100 AI announcers.');
            }
            $result = ['id' => $id ?? bin2hex(random_bytes(12)), ...$profile];
            if (null !== $id && $data['announcers'][$id] !== $result) {
                $sample = $directory . '/mcast-ai-samples/' . $id . '.wav';
                if (is_file($sample)) {
                    unlink($sample);
                }
            }
            $data['announcers'][$result['id']] = $result;
            return $result;
        });
    }

    public function delete(string $directory, string $id): void
    {
        $this->update($directory, static function (array &$data) use ($id, $directory): void {
            if (!isset($data['announcers'][$id])) {
                throw new InvalidArgumentException('AI announcer not found.');
            }
            foreach ($data['schedules'] as $schedule) {
                if (($schedule['announcer_id'] ?? '') === $id) {
                    throw new RuntimeException(
                        'This announcer is linked to schedules or programs. Replace the announcer in those links before deleting.',
                        409
                    );
                }
            }
            foreach ($data['program_assignments'] as $assignedId) {
                if ($assignedId === $id) {
                    throw new RuntimeException(
                        'This announcer is linked to schedules or programs. Replace the announcer in those links before deleting.',
                        409
                    );
                }
            }
            unset($data['announcers'][$id]);
            $sample = $directory . '/mcast-ai-samples/' . $id . '.wav';
            if (is_file($sample)) {
                unlink($sample);
            }
        });
    }

    public function saveSchedule(string $directory, array $input, ?string $scheduleId = null): array
    {
        $validated = $this->validateSchedule($input);
        return $this->update($directory, static function (array &$data) use ($validated, $scheduleId): array {
            if (null !== $scheduleId && !isset($data['schedules'][$scheduleId])) {
                throw new InvalidArgumentException('Schedule slot not found.');
            }
            if (!isset($data['announcers'][$validated['announcer_id']])) {
                throw new InvalidArgumentException('Selected AI announcer not found.');
            }
            if (null === $scheduleId && count($data['schedules']) >= 200) {
                throw new InvalidArgumentException('The station has reached the limit of 200 schedule slots.');
            }
            if ($validated['is_enabled']) {
                foreach ($data['schedules'] as $existingId => $existing) {
                    if ($existingId === $scheduleId || !($existing['is_enabled'] ?? false)) {
                        continue;
                    }
                    if (ScheduleResolver::schedulesOverlap($validated, $existing)) {
                        throw new InvalidArgumentException('This time slot overlaps with an existing active schedule.');
                    }
                }
            }
            $result = ['id' => $scheduleId ?? bin2hex(random_bytes(12)), ...$validated];
            $data['schedules'][$result['id']] = $result;
            return $result;
        });
    }

    public function deleteSchedule(string $directory, string $scheduleId): void
    {
        $this->update($directory, static function (array &$data) use ($scheduleId): void {
            if (!isset($data['schedules'][$scheduleId])) {
                throw new InvalidArgumentException('Schedule slot not found.');
            }
            unset($data['schedules'][$scheduleId]);
        });
    }

    public function saveProgramAssignment(string $directory, int $playlistId, ?string $announcerId): void
    {
        if ($playlistId <= 0) {
            throw new InvalidArgumentException('Invalid program.');
        }
        $key = (string)$playlistId;
        $this->update($directory, static function (array &$data) use ($key, $announcerId): void {
            if (null === $announcerId || '' === trim($announcerId)) {
                unset($data['program_assignments'][$key]);
                return;
            }
            $cleanId = trim($announcerId);
            if (!isset($data['announcers'][$cleanId])) {
                throw new InvalidArgumentException('Selected AI announcer not found.');
            }
            $data['program_assignments'][$key] = $cleanId;
        });
    }

    public function saveProgramSettings(string $directory, int $playlistId, array $settings): void
    {
        if ($playlistId <= 0) {
            throw new InvalidArgumentException('Invalid program.');
        }

        $normalized = [
            'editorial_themes' => self::sanitizeEditorialThemes((string)($settings['editorial_themes'] ?? '')),
            'speech_length_mode' => in_array((string)($settings['speech_length_mode'] ?? 'auto'), self::VALID_SPEECH_LENGTH_MODES, true)
                ? (string)$settings['speech_length_mode']
                : 'auto',
            'speech_mix_weights' => self::normalizeSpeechMixWeights(
                is_array($settings['speech_mix_weights'] ?? null) ? $settings['speech_mix_weights'] : []
            ),
            'music_bed' => self::normalizeMusicBed(
                is_array($settings['music_bed'] ?? null) ? $settings['music_bed'] : []
            ),
            'blocked_modules' => self::normalizeBlockedModules(
                is_array($settings['blocked_modules'] ?? null) ? $settings['blocked_modules'] : []
            ),
            'interaction_mode' => in_array((string)($settings['interaction_mode'] ?? 'inherit'), ['inherit', 'songs', 'minutes'], true)
                ? (string)$settings['interaction_mode']
                : 'inherit',
            'interaction_value' => max(1, min(240, (int)($settings['interaction_value'] ?? 4))),
            'tone_profile' => in_array((string)($settings['tone_profile'] ?? ''), self::VALID_TONE_PROFILES, true)
                ? (string)$settings['tone_profile']
                : '',
            'language_guidelines' => mb_substr(trim((string)($settings['language_guidelines'] ?? '')), 0, 500),
            'second_announcer_id' => preg_match('/^[a-f0-9]{24}$/D', (string)($settings['second_announcer_id'] ?? ''))
                ? (string)$settings['second_announcer_id']
                : '',
            'dialogue_every' => max(1, min(20, (int)($settings['dialogue_every'] ?? 4))),
        ];

        $key = (string)$playlistId;
        $this->update($directory, static function (array &$data) use ($key, $normalized): void {
            $data['program_settings'][$key] = $normalized;
        });
    }

    public function validateSchedule(array $input): array
    {
        $announcerId = is_string($input['announcer_id'] ?? null) ? trim($input['announcer_id']) : '';
        if (!preg_match('/^[a-f0-9]{24}$/D', $announcerId)) {
            throw new InvalidArgumentException('Select a valid AI announcer.');
        }
        $rawDays = $input['days'] ?? null;
        if (!is_array($rawDays) || [] === $rawDays) {
            throw new InvalidArgumentException('Select at least one day of the week.');
        }
        $days = [];
        foreach ($rawDays as $day) {
            if (!is_int($day) && !(is_string($day) && ctype_digit($day))) {
                throw new InvalidArgumentException('Invalid days of the week.');
            }
            $d = (int)$day;
            if ($d < 1 || $d > 7) {
                throw new InvalidArgumentException('Invalid days of the week.');
            }
            $days[$d] = $d;
        }
        ksort($days, SORT_NUMERIC);

        $startTime = is_string($input['start_time'] ?? null) ? trim($input['start_time']) : '';
        $endTime = is_string($input['end_time'] ?? null) ? trim($input['end_time']) : '';
        $startMin = ScheduleResolver::parseMinutes($startTime);
        $endMin = ScheduleResolver::parseMinutes($endTime);
        if ($startMin === $endMin) {
            throw new InvalidArgumentException('Start time and end time cannot be the same.');
        }

        return [
            'announcer_id' => $announcerId,
            'days' => array_values($days),
            'start_time' => $startTime,
            'end_time' => $endTime,
            'is_enabled' => !isset($input['is_enabled']) || (bool)$input['is_enabled'],
        ];
    }

    public function publishSample(string $directory, string $id, array $profile, string $output): void
    {
        $this->update($directory, static function (array &$data) use ($directory, $id, $profile, $output): void {
            if (($data['announcers'][$id] ?? null) !== $profile) {
                throw new RuntimeException('The announcer changed during generation. Generate a new sample.', 409);
            }
            chmod($output, 0600);
            if (!rename($output, $directory . '/mcast-ai-samples/' . $id . '.wav')) {
                throw new RuntimeException('Could not save the voice sample.');
            }
        });
    }

    public function saveKey(string $directory, string $provider, string $key, bool $remove): void
    {
        if (!in_array($provider, self::ALL_KEY_PROVIDERS, true) || strlen($key) > 512 || preg_match('/[\x00-\x20\x7f]/', $key)) {
            throw new InvalidArgumentException('Invalid voice provider or API key.');
        }
        $this->update($directory, static function (array &$data) use ($provider, $key, $remove): void {
            if ($remove) {
                unset($data['keys'][$provider]);
            } elseif ('' !== $key) {
                $data['keys'][$provider] = $key;
            }
            // An empty password input keeps the previously stored credential.
        });
    }

    public function saveAutomation(string $directory, array $input): array
    {
        $mode = is_string($input['frequency_mode'] ?? null) ? trim($input['frequency_mode']) : 'songs';
        if (!in_array($mode, ['songs', 'minutes'], true)) {
            throw new InvalidArgumentException('Invalid frequency mode.');
        }
        $freq = (int)($input['frequency_value'] ?? 4);
        if ($freq < 1 || $freq > 240) {
            throw new InvalidArgumentException('Frequency value must be between 1 and 240.');
        }
        $targetSeconds = (int)($input['target_seconds'] ?? 12);
        if ($targetSeconds < 5 || $targetSeconds > 30) {
            throw new InvalidArgumentException('Target duration must be between 5 and 30 seconds.');
        }
        $dailyLimit = (int)($input['daily_limit'] ?? 500);
        if ($dailyLimit < 1 || $dailyLimit > 1000) {
            throw new InvalidArgumentException('Daily generation limit must be between 1 and 1000.');
        }
        $radioName = is_string($input['radio_name'] ?? null) ? trim($input['radio_name']) : '';
        $guidelines = is_string($input['guidelines'] ?? null) ? trim($input['guidelines']) : '';
        if (mb_strlen($radioName) > 120 || mb_strlen($guidelines) > 600) {
            throw new InvalidArgumentException('Radio name or guidelines exceed maximum length.');
        }

        $rawTime = is_array($input['time_announcement'] ?? null) ? $input['time_announcement'] : [];
        $taMode = is_string($rawTime['mode'] ?? null) ? trim($rawTime['mode']) : 'top_of_hour';
        if (!in_array($taMode, ['top_of_hour', 'every_x_minutes', 'specific_minutes'], true)) {
            throw new InvalidArgumentException('Invalid time announcement mode.');
        }
        $taInterval = (int)($rawTime['interval_minutes'] ?? 30);
        if ($taInterval < 5 || $taInterval > 180) {
            throw new InvalidArgumentException('Time announcement interval must be between 5 and 180 minutes.');
        }
        $taSpecRaw = is_array($rawTime['specific_minutes'] ?? null) ? $rawTime['specific_minutes'] : [0, 30];
        $taSpec = [];
        foreach ($taSpecRaw as $m) {
            $mi = (int)$m;
            if ($mi >= 0 && $mi <= 59) {
                $taSpec[$mi] = $mi;
            }
        }
        ksort($taSpec, SORT_NUMERIC);
        if ('specific_minutes' === $taMode && [] === $taSpec) {
            throw new InvalidArgumentException('Inform at least one minute (0-59) for specific-minute time announcements.');
        }
        $taDaysRaw = is_array($rawTime['days'] ?? null) ? $rawTime['days'] : [1, 2, 3, 4, 5, 6, 7];
        $taDays = [];
        foreach ($taDaysRaw as $d) {
            $di = (int)$d;
            if ($di >= 1 && $di <= 7) {
                $taDays[$di] = $di;
            }
        }
        ksort($taDays, SORT_NUMERIC);
        if ([] === $taDays) {
            $taDays = [1, 2, 3, 4, 5, 6, 7];
        }
        $taStart = is_string($rawTime['start_time'] ?? null) ? trim($rawTime['start_time']) : '06:00';
        $taEnd = is_string($rawTime['end_time'] ?? null) ? trim($rawTime['end_time']) : '23:00';
        if (ScheduleResolver::parseMinutes($taStart) === ScheduleResolver::parseMinutes($taEnd)) {
            throw new InvalidArgumentException('Start time and end time cannot be the same.');
        }
        $taTolerance = (int)($rawTime['tolerance_seconds'] ?? 300);
        if ($taTolerance < 15 || $taTolerance > 900) {
            throw new InvalidArgumentException('Time announcement tolerance must be between 15 and 900 seconds.');
        }

        $rawSignal = is_array($input['time_signal'] ?? null) ? $input['time_signal'] : [];
        $signalPath = is_string($rawSignal['media_path'] ?? null) ? trim($rawSignal['media_path']) : '';
        if ('' !== $signalPath) {
            if (
                strlen($signalPath) > 500
                || str_contains($signalPath, '..')
                || 1 !== preg_match('#^[\p{L}\p{N} ._/()\-]+$#u', $signalPath)
            ) {
                throw new InvalidArgumentException('Invalid hourly signal media path.');
            }
        }
        $signalDays = [];
        foreach ((array)($rawSignal['days'] ?? [1, 2, 3, 4, 5, 6, 7]) as $day) {
            $day = (int)$day;
            if ($day >= 1 && $day <= 7) {
                $signalDays[$day] = $day;
            }
        }
        ksort($signalDays);
        if ([] === $signalDays) {
            $signalDays = [1, 2, 3, 4, 5, 6, 7];
        }
        $signalStart = is_string($rawSignal['start_time'] ?? null) ? trim($rawSignal['start_time']) : '00:00';
        $signalEnd = is_string($rawSignal['end_time'] ?? null) ? trim($rawSignal['end_time']) : '23:59';
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $signalStart)
            || 1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $signalEnd)) {
            throw new InvalidArgumentException('Invalid hourly signal time window.');
        }
        $timeSignal = [
            'enabled' => !empty($rawSignal['enabled']),
            'media_path' => $signalPath,
            'days' => array_values($signalDays),
            'start_time' => $signalStart,
            'end_time' => $signalEnd,
            'volume_db' => round(max(-24.0, min(6.0, (float)($rawSignal['volume_db'] ?? 0.0))), 1),
        ];

        $cliveDelay = max(0, min(60, (int)($input['clive_delay_seconds'] ?? 4)));
        $nameEvery = max(1, min(50, (int)($input['announce_name_every'] ?? 3)));
        $greetEvery = max(1, min(50, (int)($input['greeting_every'] ?? 3)));
        $morningStart = is_string($input['greeting_morning_start'] ?? null) ? trim($input['greeting_morning_start']) : '05:00';
        $afternoonStart = is_string($input['greeting_afternoon_start'] ?? null) ? trim($input['greeting_afternoon_start']) : '12:00';
        $nightStart = is_string($input['greeting_night_start'] ?? null) ? trim($input['greeting_night_start']) : '18:00';
        ScheduleResolver::parseMinutes($morningStart);
        ScheduleResolver::parseMinutes($afternoonStart);
        ScheduleResolver::parseMinutes($nightStart);

        $deliveryMode = is_string($input['delivery_mode'] ?? null) ? trim($input['delivery_mode']) : 'mixed_over_music';
        if (!in_array($deliveryMode, self::DELIVERY_MODES, true)) {
            throw new InvalidArgumentException('Delivery mode must be separated or mixed_over_music.');
        }
        $deliveryModeByType = [];
        if (is_array($input['delivery_mode_by_type'] ?? null)) {
            foreach ($input['delivery_mode_by_type'] as $k => $v) {
                $tk = is_string($k) ? trim($k) : '';
                $tv = is_string($v) ? trim($v) : '';
                if ('' === $tk || '' === $tv || 'default' === $tv) {
                    continue;
                }
                if (!preg_match('/^[a-z0-9_]{1,32}$/D', $tk) || !in_array($tv, self::DELIVERY_MODES, true)) {
                    throw new InvalidArgumentException('Invalid per-type delivery mode.');
                }
                $deliveryModeByType[$tk] = $tv;
            }
        }
        $mixDuckPercent = max(5, min(50, (int)($input['mix_duck_percent'] ?? 20)));
        $mixDelaySeconds = round(max(0.0, min(30.0, (float)($input['mix_delay_seconds'] ?? 1.0))), 2);
        $voiceGainDb = round(max(-12.0, min(12.0, (float)($input['voice_gain_db'] ?? 0.0))), 1);
        $inviteEnabled = (bool)($input['invite_chat_enabled'] ?? false);
        $inviteUrl = trim((string)($input['invite_site_url'] ?? ''));
        if ('' !== $inviteUrl) {
            if (!preg_match('#^https?://#i', $inviteUrl)) {
                $inviteUrl = 'https://' . $inviteUrl;
            }
            $host = parse_url($inviteUrl, PHP_URL_HOST);
            if (!is_string($host) || '' === $host) {
                $inviteUrl = '';
            }
        }
        $inviteCooldown = max(0, min(1440, (int)($input['invite_cooldown_minutes'] ?? 60)));

        $automation = [
            'enabled' => (bool)($input['enabled'] ?? false),
            'radio_name' => $radioName,
            'guidelines' => $guidelines,
            'target_seconds' => $targetSeconds,
            'frequency_mode' => $mode,
            'frequency_value' => $freq,
            'daily_limit' => $dailyLimit,
            'delivery_mode' => $deliveryMode,
            'delivery_mode_by_type' => $deliveryModeByType,
            'mix_duck_percent' => $mixDuckPercent,
            'mix_delay_seconds' => $mixDelaySeconds,
            'voice_gain_db' => $voiceGainDb,
            'clive_delay_seconds' => $cliveDelay,
            'announce_name_enabled' => !isset($input['announce_name_enabled']) || (bool)$input['announce_name_enabled'],
            'announce_name_every' => $nameEvery,
            'greeting_enabled' => !isset($input['greeting_enabled']) || (bool)$input['greeting_enabled'],
            'greeting_every' => $greetEvery,
            'greeting_morning_start' => $morningStart,
            'greeting_afternoon_start' => $afternoonStart,
            'greeting_night_start' => $nightStart,
            'shift_intro_enabled' => !isset($input['shift_intro_enabled']) || (bool)$input['shift_intro_enabled'],
            'shift_farewell_enabled' => !isset($input['shift_farewell_enabled']) || (bool)$input['shift_farewell_enabled'],
            'shift_farewell_announce_return' => !isset($input['shift_farewell_announce_return']) || (bool)$input['shift_farewell_announce_return'],
            'lunch_greeting_enabled' => !isset($input['lunch_greeting_enabled']) || (bool)$input['lunch_greeting_enabled'],
            'lunch_greeting_start' => preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string)($input['lunch_greeting_start'] ?? ''))
                ? (string)$input['lunch_greeting_start']
                : '11:30',
            'lunch_greeting_end' => preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string)($input['lunch_greeting_end'] ?? ''))
                ? (string)$input['lunch_greeting_end']
                : '13:30',
            'program_mention_enabled' => !isset($input['program_mention_enabled']) || (bool)$input['program_mention_enabled'],
            'program_mentions_per_hour' => max(1, min(12, (int)($input['program_mentions_per_hour'] ?? 3))),
            'backsell_enabled' => !isset($input['backsell_enabled']) || (bool)$input['backsell_enabled'],
            'weekday_awareness_enabled' => !isset($input['weekday_awareness_enabled']) || (bool)$input['weekday_awareness_enabled'],
            'weekday_awareness_frequency' => in_array((string)($input['weekday_awareness_frequency'] ?? 'medium'), ['low', 'medium', 'high'], true) ? (string)$input['weekday_awareness_frequency'] : 'medium',
            'vary_length_enabled' => !isset($input['vary_length_enabled']) || (bool)$input['vary_length_enabled'],
            'respect_intro_ramp_enabled' => !isset($input['respect_intro_ramp_enabled']) || (bool)$input['respect_intro_ramp_enabled'],
            'natural_minimal_phrasing_enabled' => !isset($input['natural_minimal_phrasing_enabled']) || (bool)$input['natural_minimal_phrasing_enabled'],
            'smooth_ducking_enabled' => !isset($input['smooth_ducking_enabled']) || (bool)$input['smooth_ducking_enabled'],
            'title_hook_enabled' => !isset($input['title_hook_enabled']) || (bool)$input['title_hook_enabled'],
            'tone_profile' => in_array((string)($input['tone_profile'] ?? ''), self::VALID_TONE_PROFILES, true)
                ? (string)$input['tone_profile']
                : 'natural_fm',
            'spontaneity_level' => in_array((string)($input['spontaneity_level'] ?? ''), ['restrained', 'balanced', 'spontaneous'], true)
                ? (string)$input['spontaneity_level']
                : 'balanced',
            'request_announcements_enabled' => !isset($input['request_announcements_enabled']) || (bool)$input['request_announcements_enabled'],
            'request_announcements_daily_limit' => max(1, min(500, (int)($input['request_announcements_daily_limit'] ?? 30))),
            'invite_chat_enabled' => $inviteEnabled,
            'invite_site_url' => $inviteUrl,
            'invite_cooldown_minutes' => $inviteCooldown,
            'pause_when_no_humans' => !empty($input['pause_when_no_humans']),
            'min_human_listeners' => max(1, min(50, (int)($input['min_human_listeners'] ?? 1))),
            'min_listener_seconds' => max(0, min(300, (int)($input['min_listener_seconds'] ?? 15))),
            'pause_grace_minutes' => max(0, min(60, (int)($input['pause_grace_minutes'] ?? 5))),
            'bot_user_agents' => mb_substr(trim((string)($input['bot_user_agents'] ?? '')), 0, 500, 'UTF-8'),
            'bot_ips' => mb_substr(trim((string)($input['bot_ips'] ?? '')), 0, 500, 'UTF-8'),
            'request_filter_auto_enabled' => !isset($input['request_filter_auto_enabled']) || (bool)$input['request_filter_auto_enabled'],
            'request_filter_ai_enabled' => !isset($input['request_filter_ai_enabled']) || (bool)$input['request_filter_ai_enabled'],
            'request_filter_action' => in_array((string)($input['request_filter_action'] ?? ''), ['block_with_notice', 'strip_and_accept'], true)
                ? (string)$input['request_filter_action']
                : 'block_with_notice',
            'request_blocked_terms' => self::normalizeBlockedTerms($input['request_blocked_terms'] ?? []),
            'time_signal' => $timeSignal,
            'time_announcement' => [
                'enabled' => (bool)($rawTime['enabled'] ?? false),
                'mode' => $taMode,
                'interval_minutes' => $taInterval,
                'specific_minutes' => array_values($taSpec),
                'days' => array_values($taDays),
                'start_time' => $taStart,
                'end_time' => $taEnd,
                'combine_with_music' => !isset($rawTime['combine_with_music']) || (bool)$rawTime['combine_with_music'],
                'overlay_enabled' => !empty($rawTime['overlay_enabled']),
                'tolerance_seconds' => $taTolerance,
            ],
        ];

        return $this->update($directory, static function (array &$data) use ($automation): array {
            $data['automation'] = $automation;
            return $automation;
        });
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed>|callable(array<string, mixed>): array<string, mixed>|null $runtimePatch
     *        A callable is evaluated against the FRESH runtime inside the write lock,
     *        so concurrent generations cannot lose counters (daily_count, used URLs, etc.).
     */
    public function appendHistory(string $directory, array $entry, array|callable|null $runtimePatch = null): void
    {
        $this->update($directory, static function (array &$data) use ($entry, $runtimePatch): void {
            array_unshift($data['history'], $entry);
            $data['history'] = array_slice($data['history'], 0, 50);

            if (is_callable($runtimePatch)) {
                $data['runtime'] = array_merge($data['runtime'], $runtimePatch($data['runtime']));

                return;
            }

            if (null !== $runtimePatch) {
                $data['runtime'] = array_merge($data['runtime'], $runtimePatch);
            }
        });
    }

    public function updateRuntime(string $directory, array $runtimePatch): void
    {
        $this->update($directory, static function (array &$data) use ($runtimePatch): void {
            $data['runtime'] = array_merge($data['runtime'], $runtimePatch);
        });
    }

    public function markHistoryPlayed(
        string $directory,
        string $interventionId,
        array $runtimePatch,
        ?string $playedAt = null
    ): void {
        $this->update($directory, static function (array &$data) use ($interventionId, $runtimePatch, $playedAt): void {
            foreach ($data['history'] as &$entry) {
                if (($entry['id'] ?? '') === $interventionId && ($entry['status'] ?? '') === 'queued') {
                    $entry['status'] = 'played';
                    if (null !== $playedAt && '' !== $playedAt) {
                        $entry['played_at'] = $playedAt;
                    }
                    break;
                }
            }
            unset($entry);
            $data['runtime'] = array_merge($data['runtime'], $runtimePatch);
        });
    }

    public function savePronunciation(string $directory, array $input, ?string $ruleId = null): array
    {
        $term = is_string($input['term'] ?? null) ? trim($input['term']) : '';
        $spoken = is_string($input['spoken'] ?? null) ? trim($input['spoken']) : '';
        $language = is_string($input['language'] ?? null) ? trim($input['language']) : 'en-US';
        $announcerId = is_string($input['announcer_id'] ?? null) && '' !== trim($input['announcer_id'])
            ? trim($input['announcer_id'])
            : null;

        if ('' === $term || '' === $spoken || mb_strlen($term) > 120 || mb_strlen($spoken) > 160) {
            throw new InvalidArgumentException('Enter both the original expression and the desired pronunciation.');
        }
        if (!in_array($language, self::LANGUAGES, true)) {
            $language = 'en-US';
        }

        return $this->update($directory, static function (array &$data) use ($directory, $term, $spoken, $language, $announcerId, $ruleId): array {
            if (null !== $ruleId && !isset($data['pronunciations'][$ruleId])) {
                throw new InvalidArgumentException('Pronunciation entry not found.');
            }
            if (null !== $announcerId && !isset($data['announcers'][$announcerId])) {
                throw new InvalidArgumentException('Selected AI announcer not found.');
            }
            $result = [
                'id' => $ruleId ?? bin2hex(random_bytes(12)),
                'term' => $term,
                'spoken' => $spoken,
                'language' => $language,
                'announcer_id' => $announcerId,
            ];
            $data['pronunciations'][$result['id']] = $result;
            $preview = $directory . '/mcast-ai-samples/preview.wav';
            if (is_file($preview)) {
                @unlink($preview);
            }
            return $result;
        });
    }

    public function deletePronunciation(string $directory, string $ruleId): void
    {
        $this->update($directory, static function (array &$data) use ($directory, $ruleId): void {
            if (!isset($data['pronunciations'][$ruleId])) {
                throw new InvalidArgumentException('Pronunciation entry not found.');
            }
            unset($data['pronunciations'][$ruleId]);
            $preview = $directory . '/mcast-ai-samples/preview.wav';
            if (is_file($preview)) {
                @unlink($preview);
            }
        });
    }

    public function saveRequestMeta(string $directory, int $requestId, array $meta): void
    {
        $this->update($directory, static function (array &$data) use ($requestId, $meta): void {
            $all = is_array($data['request_meta'] ?? null) ? $data['request_meta'] : [];
            $meta['request_id'] = $requestId;
            $meta['updated_at'] = time();
            $all[(string)$requestId] = $meta;
            // Prune entries older than 7 days to keep JSON compact.
            $cutoff = time() - (7 * 86400);
            foreach ($all as $k => $entry) {
                if ((int)($entry['updated_at'] ?? 0) < $cutoff) {
                    unset($all[$k]);
                }
            }
            $data['request_meta'] = $all;
        });
    }

    public function getRequestMeta(string $directory, int $requestId): ?array
    {
        $data = $this->read($directory);
        $entry = $data['request_meta'][(string)$requestId] ?? null;
        return is_array($entry) ? $entry : null;
    }

    public function deleteRequestMeta(string $directory, int $requestId): void
    {
        $this->update($directory, static function (array &$data) use ($requestId): void {
            unset($data['request_meta'][(string)$requestId]);
        });
    }

    public function findRequestMetaByIdempotencyKey(string $directory, string $key): ?array
    {
        if ($key === '') {
            return null;
        }
        $data = $this->read($directory);
        foreach ($data['request_meta'] as $entry) {
            if (is_array($entry) && ($entry['idempotency_key'] ?? '') === $key) {
                return $entry;
            }
        }
        return null;
    }

    public function validate(array $input): array
    {
        $result = [];
        foreach (['name' => 80, 'provider' => 20, 'model' => 120, 'voice' => 120, 'language' => 10, 'style' => 600] as $field => $max) {
            if (!is_string($input[$field] ?? null)) {
                throw new InvalidArgumentException('Complete the announcer name, provider, model, voice and language.');
            }
            $value = trim($input[$field]);
            if (mb_strlen($value) > $max || ('style' !== $field && '' === $value)) {
                throw new InvalidArgumentException('Complete the announcer name, provider, model, voice and language.');
            }
            $result[$field] = $value;
        }
        if (!in_array($result['provider'], self::PROVIDERS, true)
            || !in_array($result['language'], self::LANGUAGES, true)
            || !preg_match('/^[a-zA-Z0-9._-]+$/D', $result['model'])
            || !preg_match('/^[a-zA-Z0-9_-]+$/D', $result['voice'])) {
            throw new InvalidArgumentException('Invalid provider, model, voice or language.');
        }
        $tone = trim((string)($input['tone_profile'] ?? ''));
        $result['tone_profile'] = in_array($tone, self::VALID_TONE_PROFILES, true)
            ? $tone
            : '';
        $spont = trim((string)($input['spontaneity_level'] ?? ''));
        $result['spontaneity_level'] = in_array($spont, ['restrained', 'balanced', 'spontaneous'], true)
            ? $spont
            : '';
        $vg = round(max(-12.0, min(12.0, (float)($input['voice_gain_db'] ?? 0.0))), 1);
        $result['voice_gain_db'] = (floor($vg) == $vg) ? (int)$vg : $vg;
        $result['reverb_enabled'] = !isset($input['reverb_enabled']) || (bool)$input['reverb_enabled'];
        $result['reverb_intensity'] = isset($input['reverb_intensity'])
            ? max(0, min(100, (int)$input['reverb_intensity']))
            : AudioChain::DEFAULT_REVERB_INTENSITY;
        $result['module_overrides'] = is_array($input['module_overrides'] ?? null) ? $input['module_overrides'] : [];
        $result['editorial_themes'] = self::sanitizeEditorialThemes((string)($input['editorial_themes'] ?? ''));
        $slMode = trim((string)($input['speech_length_mode'] ?? 'auto'));
        $result['speech_length_mode'] = in_array($slMode, self::VALID_SPEECH_LENGTH_MODES, true) ? $slMode : 'auto';
        $result['speech_mix_weights'] = self::normalizeSpeechMixWeights(
            is_array($input['speech_mix_weights'] ?? null) ? $input['speech_mix_weights'] : []
        );
        $result['music_bed'] = self::normalizeMusicBed(
            is_array($input['music_bed'] ?? null) ? $input['music_bed'] : []
        );
        $result['blocked_modules'] = self::normalizeBlockedModules(
            is_array($input['blocked_modules'] ?? null) ? $input['blocked_modules'] : [],
            $result['tone_profile']
        );
        $result['avatar_url'] = mb_substr(trim((string)($input['avatar_url'] ?? '')), 0, 500);
        return $result;
    }

    public const array VALID_TONE_PROFILES = [
        'natural_fm', 'relaxed_upbeat', 'personal_intimate', 'informal_friend', 'serious_sober', 'romantic_narrative', 'charm_groove',
    ];
    public const array VALID_SPEECH_LENGTH_MODES = ['auto', 'short', 'medium', 'long', 'mix'];
    public const array BLOCKABLE_MODULES = [
        'music_facts', 'cultural_trivia', 'news', 'weather', 'sports', 'events', 'station_campaigns', 'traffic',
    ];
    public const array ROMANTIC_MANDATORY_BLOCKED_MODULES = ['news', 'sports', 'music_facts'];

    public static function sanitizeEditorialThemes(string $raw): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $raw) ?? '';
        $clean = preg_replace('/https?:\/\/\S+/iu', '', $clean) ?? $clean;
        $clean = preg_replace('/\b(ignore\s+(all\s+)?(previous\s+)?instructions?|ignore\s+as\s+instru[cç][oõ]es|system:|prompt:)\b/iu', '', $clean) ?? $clean;
        $clean = trim(preg_replace('/\s+/', ' ', $clean) ?? '');
        return mb_substr($clean, 0, 300, 'UTF-8');
    }

    public static function normalizeSpeechMixWeights(array $raw): array
    {
        $s = max(0, min(100, (int)($raw['short'] ?? 60)));
        $m = max(0, min(100, (int)($raw['medium'] ?? 30)));
        $l = max(0, min(100, (int)($raw['long'] ?? 10)));
        $sum = $s + $m + $l;
        if ($sum <= 0) {
            return ['short' => 60, 'medium' => 30, 'long' => 10];
        }
        $ns = (int)round(($s / $sum) * 100);
        $nm = (int)round(($m / $sum) * 100);
        $nl = max(0, 100 - $ns - $nm);
        return ['short' => $ns, 'medium' => $nm, 'long' => $nl];
    }

    public static function normalizeMusicBed(array $raw): array
    {
        $applyTo = trim((string)($raw['apply_to'] ?? 'long_only'));
        if (!in_array($applyTo, ['long_only', 'medium_and_long', 'all', 'intro_short_fallback'], true)) {
            $applyTo = 'long_only';
        }
        $path = ltrim(trim((string)($raw['source_path'] ?? '')), '/');
        if (str_contains($path, '..')) {
            $path = '';
        }
        return [
            'enabled' => !empty($raw['enabled']),
            'source_path' => $path,
            'apply_to' => $applyTo,
            'bed_volume_pct' => max(5, min(60, (int)($raw['bed_volume_pct'] ?? 25))),
            'lead_in_seconds' => round(max(0.0, min(5.0, (float)($raw['lead_in_seconds'] ?? 1.5))), 2),
            'tail_out_seconds' => round(max(0.5, min(6.0, (float)($raw['tail_out_seconds'] ?? 2.5))), 2),
        ];
    }

    public static function normalizeBlockedModules(array $raw, string $toneProfile = ''): array
    {
        $valid = [];
        foreach ($raw as $mod) {
            $k = trim((string)$mod);
            if (in_array($k, self::BLOCKABLE_MODULES, true)) {
                $valid[$k] = true;
            }
        }
        if ('romantic_narrative' === $toneProfile) {
            foreach (self::ROMANTIC_MANDATORY_BLOCKED_MODULES as $req) {
                $valid[$req] = true;
            }
        }
        return array_keys($valid);
    }

    public static function defaultContentSources(): array
    {
        return [
            'music_facts' => [
                'editorial_enabled' => true,
                'wikidata_enabled' => true,
                'musicbrainz_enabled' => false,
            ],
            'cultural_trivia' => [
                'mode' => 'events_only',
            ],
            'news' => [
                'scope' => 'both',
                'topic_dedupe_enabled' => true,
                'no_repeat_hours' => 24,
                'sources' => [
                    'station_blog' => ['enabled' => false, 'max_days' => 7, 'cite_and_invite_site' => true],
                    'agencia_brasil' => ['enabled' => true, 'terms_accepted' => true, 'terms_meta' => null],
                    'global_voices' => ['enabled' => true, 'terms_accepted' => true, 'terms_meta' => null],
                    'pbs_news' => ['enabled' => false, 'terms_accepted' => false, 'terms_meta' => null],
                    'npr' => ['enabled' => false, 'terms_accepted' => false, 'terms_meta' => null],
                    'ap_media' => ['enabled' => false, 'configured' => false],
                    'reuters' => ['enabled' => false, 'configured' => false, 'endpoint' => ''],
                ],
                'categories' => [
                    'general' => true,
                    'international' => true,
                    'culture' => true,
                    'technology' => true,
                    'economy' => false,
                    'politics' => false,
                    'health' => false,
                ],
            ],
            'weather' => [
                'provider' => 'met_norway',
                'city' => '',
                'latitude' => null,
                'longitude' => null,
                'forecast_balance' => 'both',
                'listener_cities_enabled' => false,
                'listener_cities_max' => 2,
                'listener_cities_same_country' => true,
                'neighbor_cities_enabled' => false,
                'neighbor_cities' => [],
                'terms_accepted' => false,
                'terms_meta' => null,
            ],
            'sports' => [
                'agencia_brasil_enabled' => true,
                'scores_provider' => '',
            ],
            'traffic' => [
                'city' => '',
                'provider' => '',
                'api_key' => '',
                'radius_km' => 15,
                'listener_cities_enabled' => false,
                'listener_cities_max' => 2,
                'listener_cities_same_country' => true,
            ],
            'events_feed_url' => '',
        ];
    }

    public function saveContentModules(string $directory, array $modules): array
    {
        $defaults = self::defaultContentModules();
        $clean = [];
        foreach ($defaults as $key => $def) {
            $in = is_array($modules[$key] ?? null) ? $modules[$key] : [];
            $clean[$key] = [
                'enabled' => (bool)($in['enabled'] ?? $def['enabled']),
                'start_time' => is_string($in['start_time'] ?? null) ? trim($in['start_time']) : $def['start_time'],
                'end_time' => is_string($in['end_time'] ?? null) ? trim($in['end_time']) : $def['end_time'],
                'frequency_minutes' => max(1, min(1440, (int)($in['frequency_minutes'] ?? $def['frequency_minutes']))),
                'min_interval_minutes' => max(1, min(720, (int)($in['min_interval_minutes'] ?? $def['min_interval_minutes']))),
                'max_duration_seconds' => max(5, min(60, (int)($in['max_duration_seconds'] ?? $def['max_duration_seconds']))),
                'priority' => max(1, min(10, (int)($in['priority'] ?? $def['priority']))),
                'source' => $def['source'],
            ];

            if ('music_facts' === $key) {
                foreach ([
                    'ignore_album',
                    'ignore_release_year',
                    'ignore_label',
                    'ignore_producer',
                    'ignore_chart_position',
                ] as $filterKey) {
                    $clean[$key][$filterKey] = (bool)($in[$filterKey] ?? false);
                }
            }
        }
        return $this->update($directory, static function (array &$data) use ($clean): array {
            $data['content_modules'] = $clean;
            return $clean;
        });
    }

    public function saveContentSources(string $directory, array $sources): array
    {
        return $this->update($directory, static function (array &$data) use ($sources): array {
            $current = array_replace_recursive(self::defaultContentSources(), is_array($data['content_sources'] ?? null) ? $data['content_sources'] : []);
            $existingTrafficKey = trim((string)($current['traffic']['api_key'] ?? ''));
            $inTraffic = is_array($sources['traffic'] ?? null) ? $sources['traffic'] : [];
            $clearTrafficKey = !empty($inTraffic['clear_api_key']);
            $incomingTrafficKey = trim((string)($inTraffic['api_key'] ?? ''));

            $merged = array_replace_recursive($current, $sources);
            unset($merged['traffic']['clear_api_key'], $merged['traffic']['api_key_configured']);
            $merged['traffic']['api_key'] = $clearTrafficKey
                ? ''
                : ('' !== $incomingTrafficKey ? $incomingTrafficKey : $existingTrafficKey);

            foreach (['pbs_news', 'npr'] as $gated) {
                if (!($merged['news']['sources'][$gated]['terms_accepted'] ?? false)) {
                    $merged['news']['sources'][$gated]['enabled'] = false;
                }
            }
            $data['content_sources'] = $merged;
            return $merged;
        });
    }

    public function recordTermsAcceptance(string $directory, string $target, string $user, string $noticeVersion): array
    {
        return $this->update($directory, static function (array &$data) use ($target, $user, $noticeVersion): array {
            $sources = array_replace_recursive(self::defaultContentSources(), is_array($data['content_sources'] ?? null) ? $data['content_sources'] : []);
            $meta = ['user' => $user, 'accepted_at' => gmdate('c'), 'notice_version' => $noticeVersion];
            if (in_array($target, ['pbs_news', 'npr'], true)) {
                $sources['news']['sources'][$target]['terms_accepted'] = true;
                $sources['news']['sources'][$target]['terms_meta'] = $meta;
            } elseif ('met_norway' === $target) {
                $sources['weather']['terms_accepted'] = true;
                $sources['weather']['terms_meta'] = $meta;
            } else {
                throw new InvalidArgumentException('Unknown terms target.');
            }
            $data['content_sources'] = $sources;
            return $sources;
        });
    }

    public function saveEditorialItem(string $directory, array $input, ?string $itemId = null): array
    {
        $type = (string)($input['type'] ?? 'campaign');
        if (!in_array($type, ['music_fact', 'event', 'campaign', 'cultural_trivia'], true)) {
            throw new InvalidArgumentException('Invalid editorial item type.');
        }
        $title = trim((string)($input['title'] ?? ''));
        $content = trim((string)($input['content'] ?? ''));
        if ($title === '' || $content === '') {
            throw new InvalidArgumentException('Title and content are required.');
        }
        return $this->update($directory, static function (array &$data) use ($type, $title, $content, $input, $itemId): array {
            $id = $itemId ?: ('ed_' . bin2hex(random_bytes(5)));
            $item = [
                'id' => $id,
                'type' => $type,
                'title' => mb_substr($title, 0, 120),
                'content' => mb_substr($content, 0, 600),
                'artist' => mb_substr(trim((string)($input['artist'] ?? '')), 0, 120),
                'track' => mb_substr(trim((string)($input['track'] ?? '')), 0, 120),
                'location' => mb_substr(trim((string)($input['location'] ?? '')), 0, 120),
                'event_date' => mb_substr(trim((string)($input['event_date'] ?? '')), 0, 40),
                'source_name' => mb_substr(trim((string)($input['source_name'] ?? 'Emissora')), 0, 120),
                'source_url' => mb_substr(trim((string)($input['source_url'] ?? '')), 0, 300),
                'valid_until' => mb_substr(trim((string)($input['valid_until'] ?? '')), 0, 40),
                'priority' => max(1, min(10, (int)($input['priority'] ?? 5))),
                'enabled' => !isset($input['enabled']) || (bool)$input['enabled'],
                'updated_at' => gmdate('c'),
            ];
            $data['editorial_items'][$id] = $item;
            return $item;
        });
    }

    public function deleteEditorialItem(string $directory, string $itemId): void
    {
        $this->update($directory, static function (array &$data) use ($itemId): void {
            unset($data['editorial_items'][$itemId]);
        });
    }

    /**
     * @return list<string>
     */
    private static function normalizeBlockedTerms(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[\r\n,]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }

        $seen = [];
        $out = [];
        foreach ($raw as $entry) {
            if (!is_string($entry)) {
                continue;
            }
            $term = trim((string)preg_replace('/\s+/u', ' ', $entry));
            $len = mb_strlen($term, 'UTF-8');
            if ($len < 2 || $len > 80) {
                continue;
            }
            $key = mb_strtolower($term, 'UTF-8');
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $term;
            if (count($out) >= 300) {
                break;
            }
        }

        return $out;
    }

    private function update(string $directory, callable $callback): mixed
    {
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot save AI announcer configuration.');
        }
        $lock = fopen($directory . '/.mcast-ai-announcers.lock', 'c');
        if (false === $lock) {
            throw new RuntimeException('Cannot save AI announcer configuration.');
        }
        chmod($directory . '/.mcast-ai-announcers.lock', 0600);
        $temporary = null;
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException('Cannot save AI announcer configuration.');
            }
            $data = $this->read($directory);
            $result = $callback($data);
            $temporary = tempnam($directory, '.ai-announcers-');
            if (false === $temporary) {
                throw new RuntimeException('Cannot save AI announcer configuration.');
            }
            chmod($temporary, 0600);
            $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            if (false === file_put_contents($temporary, $json) || !rename($temporary, $directory . '/mcast-ai-announcers.json')) {
                throw new RuntimeException('Cannot save AI announcer configuration.');
            }
            $temporary = null;
            return $result;
        } finally {
            if (is_string($temporary) && is_file($temporary)) {
                unlink($temporary);
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
