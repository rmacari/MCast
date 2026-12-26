<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\AbstractArrayEntity;
use App\Entity\Enums\StationBackendPerformanceModes;
use App\Radio\Backend\Liquidsoap\EncodingFormat;
use App\Radio\Enums\AudioProcessingMethods;
use App\Radio\Enums\CrossfadeModes;
use App\Radio\Enums\MasterMePresets;
use App\Radio\Enums\StreamFormats;
use App\Utilities\Types;
use LogicException;
use OpenApi\Attributes as OA;

#[OA\Schema(schema: "StationBackendConfiguration", type: "object")]
final class StationBackendConfiguration extends AbstractArrayEntity
{
    #[OA\Property]
    public string $charset = 'UTF-8' {
        set (?string $value) => Types::string($value, 'UTF-8', true);
    }

    #[OA\Property]
    public ?int $dj_port = null {
        set (int|string|null $value) => Types::intOrNull($value);
    }

    #[OA\Property]
    public ?int $telnet_port = null {
        set (int|string|null $value) => Types::intOrNull($value);
    }

    #[OA\Property]
    public bool $record_streams = false {
        set(string|bool $value) => Types::bool($value, false, true);
    }

    #[OA\Property]
    public string $record_streams_format = '' {
        set (string|StreamFormats|null $value) {
            if ($value instanceof StreamFormats) {
                $value = $value->value;
            } else {
                if ($value !== null) {
                    $value = strtolower($value);
                    if (null === StreamFormats::tryFrom($value)) {
                        $value = null;
                    }
                }
            }

            $this->record_streams_format = $value ?? '';
        }
    }

    public function getRecordStreamsFormatEnum(): StreamFormats
    {
        return StreamFormats::tryFrom($this->record_streams_format) ?? StreamFormats::Mp3;
    }

    #[OA\Property]
    public int $record_streams_bitrate = 128 {
        set (int|string|null $value) => Types::int($value, 128);
    }

    public function getRecordStreamsEncoding(): ?EncodingFormat
    {
        if (!$this->record_streams) {
            return null;
        }

        return new EncodingFormat(
            format: $this->getRecordStreamsFormatEnum(),
            bitrate: $this->record_streams_bitrate,
            subProfile: null
        );
    }

    #[OA\Property]
    public bool $use_manual_autodj = false {
        set (bool|null $value) => Types::bool($value);
    }

    #[OA\Property(
        description: 'Reset the internal queue of sequential playlists when the station is restarted or its configuration is rewritten.',
        example: false
    )]
    public bool $reset_sequential_queues_on_restart = false {
        set (bool|null $value) => Types::bool($value);
    }

    protected const int DEFAULT_QUEUE_LENGTH = 5;

    #[OA\Property]
    public int $autodj_queue_length = self::DEFAULT_QUEUE_LENGTH {
        set(int|string|null $value) => Types::int($value, self::DEFAULT_QUEUE_LENGTH);
    }

    #[OA\Property(description: 'MCast: Queue list badge display mode (time or position).')]
    public string $queue_badge_mode = 'time' {
        set (string|null $value) => ('position' === $value) ? 'position' : 'time';
    }

    #[OA\Property(description: 'MCast: Show the equalizer button on the public player.')]
    public bool $public_eq_show_button = true;

    #[OA\Property(description: 'MCast: Start the public equalizer enabled.')]
    public bool $public_eq_enabled = true;

    #[OA\Property(description: 'MCast: Default public equalizer preset.')]
    public string $public_eq_preset = 'dance' {
        set (string|null $value) => in_array($value, ['flat', 'bass', 'vocal', 'rock', 'dance', 'podcast', 'vshape'], true) ? $value : 'dance';
    }

    #[OA\Property(description: 'MCast: Default public equalizer theme (a, b or c).')]
    public string $public_eq_theme = 'a' {
        set (string|null $value) => in_array($value, ['a', 'b', 'c'], true) ? $value : 'a';
    }

    #[OA\Property(description: 'MCast: Public play button size (small, medium or large).')]
    public string $public_play_button_size = 'large' {
        set (string|null $value) => in_array($value, ['small', 'medium', 'large'], true) ? $value : 'large';
    }

    #[OA\Property(description: 'MCast: Show a countdown on the dashboard On the Air card during the last N seconds of the current track (5-120, default 30).')]
    public int $dashboard_countdown_seconds = 30 {
        set (int|string|null $value) => max(5, min(99, (int)$value));
    }

    #[OA\Property(description: 'MCast: Enable the dashboard end-of-track countdown.')]
    public bool $dashboard_countdown_enabled = true {
        set (bool|int|string|null $value) => (bool)$value;
    }

    #[OA\Property(description: 'MCast: Dashboard countdown color (white|red, default white).')]
    public string $dashboard_countdown_color = 'white' {
        set (string|null $value) => ('red' === $value) ? 'red' : 'white';
    }

    #[OA\Property(description: 'MCast: Show a frame around the dashboard countdown (default off).')]
    public bool $dashboard_countdown_frame_enabled = false {
        set (bool|int|string|null $value) => (bool)$value;
    }

    #[OA\Property(description: 'MCast: Enable blinking the dashboard countdown during the last 10 seconds.')]
    public bool $dashboard_countdown_blink_enabled = true {
        set (bool|int|string|null $value) => (bool)$value;
    }

    #[OA\Property(description: 'MCast: Blink the dashboard countdown during the last N seconds (0 disables, default 10).')]
    public int $dashboard_countdown_blink_seconds = 10 {
        set (int|string|null $value) => max(0, min(60, (int)$value));
    }

    #[OA\Property(description: 'MCast: Dashboard countdown size (small|medium|large, default medium).')]
    public string $dashboard_countdown_size = 'medium' {
        set (string|null $value) => in_array($value, ['small', 'medium', 'large'], true) ? $value : 'medium';
    }

    #[OA\Property(description: 'MCast: Public play button color (white or queue primary).')]
    public string $public_play_button_color = 'white' {
        set (string|null $value) => ('primary' === $value) ? 'primary' : 'white';
    }

    #[OA\Property(description: 'MCast: Public player mobile layout (hero or compact).')]
    public string $mobile_player_layout = 'hero' {
        set (string|null $value) => ('compact' === $value) ? 'compact' : 'hero';
    }

    #[OA\Property(description: 'MCast: Public song request mobile layout (sheet or minimal).')]
    public string $mobile_requests_layout = 'sheet' {
        set (string|null $value) => ('minimal' === $value) ? 'minimal' : 'sheet';
    }

    #[OA\Property(description: 'MCast: Public player desktop layout (split or studio).')]
    public string $desktop_player_layout = 'split' {
        set (string|null $value) => ('studio' === $value) ? 'studio' : 'split';
    }

    #[OA\Property(description: 'MCast: Public song request desktop layout (grid or az).')]
    public string $desktop_requests_layout = 'grid' {
        set (string|null $value) => ('az' === $value) ? 'az' : 'grid';
    }

    #[OA\Property(description: 'MCast: Public player share message preset (listening, now_playing, or custom).')]
    public string $public_share_message_preset = 'listening' {
        set (string|null $value) => match ($value) {
            'now_playing', 'custom' => $value,
            default => 'listening',
        };
    }

    #[OA\Property(description: 'MCast: Custom template for public player share text (supports {station}, {song}, {url}).')]
    public string $public_share_message_custom = '' {
        set (string|null $value) => mb_substr(trim((string)($value ?? '')), 0, 400, 'UTF-8');
    }

    #[OA\Property(description: 'MCast: Optional Open Graph description override for social previews.')]
    public string $public_og_description = '' {
        set (string|null $value) => mb_substr(trim((string)($value ?? '')), 0, 240, 'UTF-8');
    }

    #[OA\Property(description: 'MCast: Enable live listener chat on the public player page.')]
    public bool $public_chat_enabled = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Public chat desktop layout (drawer or fixed).')]
    public string $public_chat_desktop_layout = 'drawer' {
        set (string|null $value) => ('fixed' === $value) ? 'fixed' : 'drawer';
    }

    #[OA\Property(description: 'MCast: Public chat mobile layout (sheet or inline).')]
    public string $public_chat_mobile_layout = 'sheet' {
        set (string|null $value) => ('inline' === $value) ? 'inline' : 'sheet';
    }

    #[OA\Property(description: 'MCast: Minimum seconds between public chat messages per IP (0-60).')]
    public int $public_chat_slowmode_seconds = 5 {
        set (int|string|null $value) => max(0, min(60, Types::int($value, 5)));
    }

    #[OA\Property(description: 'MCast: Announce approved song requests inside the public live chat.')]
    public bool $public_chat_show_request_events = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Restrict public chat hours to a daily operating window.')]
    public bool $public_chat_schedule_enabled = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Daily chat opening time (HH:MM in station timezone).')]
    public string $public_chat_schedule_start = '06:00' {
        set (string|null $value) => self::sanitizeTimeHhMm($value, '06:00');
    }

    #[OA\Property(description: 'MCast: Daily chat closing time (HH:MM in station timezone; 00:00 = midnight).')]
    public string $public_chat_schedule_end = '00:00' {
        set (string|null $value) => self::sanitizeTimeHhMm($value, '00:00');
    }

    #[OA\Property(description: 'MCast: Enable DeepSeek AI moderation on public chat messages.')]
    public bool $public_chat_ai_moderation_enabled = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Allow active AI radio announcer to interact conversationally in public chat.')]
    public bool $public_chat_ai_host_enabled = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Cooldown seconds between automatic AI host chat replies (15-600).')]
    public int $public_chat_ai_host_cooldown_seconds = 45 {
        set (int|string|null $value) => max(15, min(600, Types::int($value, 45)));
    }

    #[OA\Property(description: 'MCast: How the AI chat host participates (mentions, reactive or participatory).')]
    public string $public_chat_ai_host_mode = 'reactive' {
        set (string|null $value) => in_array($value, ['mentions', 'reactive', 'participatory'], true)
            ? $value
            : 'reactive';
    }

    #[OA\Property(description: 'MCast: Chance (0-100) that an eligible chat message gets an AI host reply.')]
    public int $public_chat_ai_host_chance_pct = 100 {
        set (int|string|null $value) => max(0, min(100, Types::int($value, 100)));
    }

    #[OA\Property(description: 'MCast: Let the AI chat host occasionally mention a verified news item.')]
    public bool $public_chat_ai_host_news_enabled = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Require email verification before newly registered chat accounts can post or react.')]
    public bool $public_chat_require_email_verification = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Minimum minutes between news mentions in chat (15-1440).')]
    public int $public_chat_ai_host_news_cooldown_minutes = 120 {
        set (int|string|null $value) => max(15, min(1440, Types::int($value, 120)));
    }

    #[OA\Property(description: 'MCast: Custom display name for the AI chat host (empty = use active on-air AI announcer).')]
    public string $public_chat_ai_host_name = '' {
        set (string|null $value) {
            $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($value ?? '')) ?? '');
            $this->public_chat_ai_host_name = mb_substr($clean, 0, 40, 'UTF-8');
        }
    }

    #[OA\Property(description: 'MCast: Mirror on-air AI announcer breaks into public chat (off, text, audio, both).')]
    public string $public_chat_broadcast_ai_mode = 'off' {
        set (string|null $value) => in_array($value, ['off', 'text', 'audio', 'both'], true) ? $value : 'off';
    }

    #[OA\Property(description: 'MCast: Delay in seconds before publishing on-air AI announcer break in chat (0-120, default 15).')]
    public int $public_chat_broadcast_ai_delay_seconds = 15 {
        set (int|string|null $value) => max(0, min(120, Types::int($value, 15)));
    }

    #[OA\Property(description: 'MCast: Custom label for the listener account button in the public live chat.')]
    public string $public_chat_account_button_label = 'Acessar Conta' {
        set (?string $value) => mb_substr(trim((string)$value), 0, 32, 'UTF-8') ?: 'Acessar Conta';
    }

    #[OA\Property(description: 'MCast: Enable hidden chat commands for authenticated listener accounts.')]
    public bool $public_chat_hidden_commands_enabled = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Hidden chat command name (without slash).')]
    public string $public_chat_hidden_command = 'furafila' {
        set (string|null $value) {
            $clean = strtolower(preg_replace('/[^a-zA-Z0-9_-]+/', '', (string)($value ?? '')) ?? '');
            $this->public_chat_hidden_command = '' !== $clean ? mb_substr($clean, 0, 24, 'UTF-8') : 'furafila';
        }
    }

    #[OA\Property(description: 'MCast: Emoji posted when a hidden chat command succeeds.')]
    public string $public_chat_hidden_command_emoji = '👍' {
        set (string|null $value) {
            $clean = trim((string)($value ?? ''));
            $this->public_chat_hidden_command_emoji = '' !== $clean ? mb_substr($clean, 0, 8, 'UTF-8') : '👍';
        }
    }

    #[OA\Property(description: 'MCast: Emoji posted when a hidden chat command fails.')]
    public string $public_chat_hidden_command_failure_emoji = '👎' {
        set (string|null $value) {
            $clean = trim((string)($value ?? ''));
            $this->public_chat_hidden_command_failure_emoji = '' !== $clean ? mb_substr($clean, 0, 8, 'UTF-8') : '👎';
        }
    }

    #[OA\Property(description: 'MCast: Cooldown seconds between hidden chat commands per account (0-3600).')]
    public int $public_chat_hidden_command_cooldown_seconds = 30 {
        set (int|string|null $value) => max(0, min(3600, Types::int($value, 30)));
    }

    #[OA\Property(description: 'MCast: Announce the hidden command track on air as a special request.')]
    public bool $public_chat_hidden_command_announce_on_air = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Who posts the hidden command response (announcer or system).')]
    public string $public_chat_hidden_command_response_source = 'announcer' {
        set (string|null $value) => in_array($value, ['announcer', 'system'], true) ? $value : 'announcer';
    }

    #[OA\Property(description: 'MCast: Hidden command success response mode (emoji, text, both).')]
    public string $public_chat_hidden_command_success_mode = 'emoji' {
        set (string|null $value) => in_array($value, ['emoji', 'text', 'both'], true) ? $value : 'emoji';
    }

    #[OA\Property(description: 'MCast: Hidden command failure response mode (emoji, text, both).')]
    public string $public_chat_hidden_command_failure_mode = 'emoji' {
        set (string|null $value) => in_array($value, ['emoji', 'text', 'both'], true) ? $value : 'emoji';
    }

    #[OA\Property(description: 'MCast: Success text for the hidden command. Supports {artist}, {title}, {song}.')]
    public string $public_chat_hidden_command_success_text = 'Toca agora: {artist} - {title}' {
        set (string|null $value) {
            $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($value ?? '')) ?? '');
            $this->public_chat_hidden_command_success_text = mb_substr($clean, 0, 200, 'UTF-8');
        }
    }

    #[OA\Property(description: 'MCast: Failure text for the hidden command. Empty = emoji only.')]
    public string $public_chat_hidden_command_failure_text = 'Não encontrei essa música.' {
        set (string|null $value) {
            $clean = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($value ?? '')) ?? '');
            $this->public_chat_hidden_command_failure_text = mb_substr($clean, 0, 200, 'UTF-8');
        }
    }

    #[OA\Property(description: 'MCast: Station-level hourly time signal (beep). Independent of AI announcers.')]
    public bool $hour_signal_enabled = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Hourly signal audio path (empty = bundled hora-certa.wav).')]
    public string $hour_signal_media_path = '' {
        set (string|null $value) {
            $clean = trim((string)($value ?? ''));
            if ('' !== $clean && (strlen($clean) > 500 || str_contains($clean, '..') || 1 !== preg_match('#^[\p{L}\p{N} ._/()\-]+$#u', $clean))) {
                $clean = '';
            }
            $this->hour_signal_media_path = $clean;
        }
    }

    #[OA\Property(description: 'MCast: Hourly signal volume in dB (-24 to +6).')]
    public float $hour_signal_volume_db = 0.0 {
        set (float|int|string|null $value) => round(max(-24.0, min(6.0, (float)($value ?? 0.0))), 1);
    }

    #[OA\Property(description: 'MCast: Hourly signal start time (HH:MM).')]
    public string $hour_signal_start_time = '00:00' {
        set (string|null $value) => 1 === preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string)$value) ? (string)$value : '00:00';
    }

    #[OA\Property(description: 'MCast: Hourly signal end time (HH:MM).')]
    public string $hour_signal_end_time = '23:59' {
        set (string|null $value) => 1 === preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string)$value) ? (string)$value : '23:59';
    }

    #[OA\Property(description: 'MCast: Defer listener song requests around top-of-hour, fixed events, and program boundaries.')]
    public bool $request_top_of_hour_guard_enabled = true {
        set (bool|string|null $value) => Types::bool($value, true, true);
    }

    #[OA\Property(description: 'MCast: Guard margin in minutes before/after top-of-hour and program boundaries (1-15).')]
    public int $request_top_of_hour_guard_minutes = 10 {
        set (int|string|null $value) => max(1, min(15, Types::int($value, 10)));
    }

    #[OA\Property(description: 'MCast: Max public requests per hour from off-schedule thematic playlists (0 = unlimited).')]
    public int $request_off_block_limit_per_hour = 2 {
        set (int|string|null $value) => max(0, min(20, Types::int($value, 2)));
    }

    #[OA\Property]
    public string $dj_mount_point = '/' {
        set (string|null $value) => Types::string($value, '/', true);
    }

    protected const int DEFAULT_DJ_BUFFER = 5;

    #[OA\Property]
    public int $dj_buffer = self::DEFAULT_DJ_BUFFER {
        set (int|string|null $value) => Types::int($value, self::DEFAULT_DJ_BUFFER);
    }

    #[OA\Property(description: 'MCast: Enable zero-downtime external audio processor (e.g. IAN / Webcompressor).')]
    public bool $external_processor_enabled = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property(description: 'MCast: Return stream URL from the external audio processor.')]
    public ?string $external_processor_return_url = null {
        set (?string $value) => Types::stringOrNull($value, true);
    }

    #[OA\Property(description: 'MCast: Raw feed bitrate (kbps) sent to /_processor_in for the external processor.')]
    public int $external_processor_bitrate = 256 {
        set (int|string|null $value) => max(128, min(320, Types::int($value, 256)));
    }

    #[OA\Property(description: 'MCast: Feed audio mode sent to /_processor_in (raw or processed).')]
    public string $external_processor_feed_mode = 'raw' {
        set (?string $value) => ('processed' === $value) ? 'processed' : 'raw';
    }

    #[OA\Property(description: 'MCast: Automatically apply smart Title Case formatting when processing media metadata.')]
    public bool $auto_format_metadata = true {
        set (bool|int|string|null $value) => Types::bool($value, true);
    }

    #[OA\Property(description: 'MCast: Also clean common download tags like (Official Video), (Lyrics), (HQ) and underscores when formatting metadata.')]
    public bool $auto_clean_metadata_noise = false {
        set (bool|int|string|null $value) => Types::bool($value, false);
    }

    #[OA\Property(description: 'MCast: Restore missing Portuguese/Brazilian diacritics (accents) when formatting metadata.')]
    public bool $auto_fix_metadata_accents = true {
        set (bool|int|string|null $value) => Types::bool($value, true);
    }

    #[OA\Property(description: 'MCast: Automatically fetch and embed missing cover art when a track enters the AutoDJ queue.')]
    public bool $auto_fetch_missing_art_on_queue = false {
        set (bool|int|string|null $value) => Types::bool($value, false);
    }

    #[OA\Property(description: 'MCast: Enable schedule transition tolerance so AutoDJ avoids queueing a long track right before the next scheduled program.')]
    public bool $enable_schedule_end_tolerance = false {
        set (bool|int|string|null $value) => Types::bool($value, false);
    }

    #[OA\Property(description: 'MCast: Schedule transition margin in minutes (1-5) when enable_schedule_end_tolerance is enabled.')]
    public int $schedule_end_tolerance_minutes = 2 {
        set (int|string|float|null $value) {
            $v = Types::int($value, 2);
            $this->schedule_end_tolerance_minutes = max(1, min(5, $v));
        }
    }

    #[OA\Property(description: 'MCast: Public audience language for this station (site, chat, AI announcers, bulletins): pt-BR, en-US, es-ES.')]
    public string $station_language = 'en-US' {
        set (?string $value) {
            $v = strtolower(trim((string)$value));
            if (str_starts_with($v, 'pt')) {
                $this->station_language = 'pt-BR';
            } elseif (str_starts_with($v, 'es')) {
                $this->station_language = 'es-ES';
            } else {
                $this->station_language = 'en-US';
            }
        }
    }

    public function hasExternalProcessorConfigured(): bool
    {
        return $this->external_processor_enabled || !empty($this->external_processor_return_url);
    }

    #[OA\Property]
    public string $audio_processing_method = AudioProcessingMethods::MasterMe->value {
        set(string|AudioProcessingMethods|null $value) {
            if ($value instanceof AudioProcessingMethods) {
                $value = $value->value;
            } else {
                if ($value !== null) {
                    $value = strtolower($value);
                    if (null === AudioProcessingMethods::tryFrom($value)) {
                        $value = null;
                    }
                }
            }

            $this->audio_processing_method = $value ?? '';
        }
    }

    public function getAudioProcessingMethodEnum(): AudioProcessingMethods
    {
        return AudioProcessingMethods::tryFrom($this->audio_processing_method)
            ?? AudioProcessingMethods::default();
    }

    public function isAudioProcessingEnabled(): bool
    {
        return AudioProcessingMethods::None !== $this->getAudioProcessingMethodEnum();
    }

    #[OA\Property]
    public bool $post_processing_include_live = false {
        set (bool|string|null $value) => Types::bool($value);
    }

    #[OA\Property]
    public ?string $stereo_tool_license_key = null {
        set => Types::stringOrNull($value, true);
    }

    #[OA\Property]
    public ?string $stereo_tool_configuration_path = null {
        set => Types::stringOrNull($value, true);
    }

    #[OA\Property]
    public ?string $master_me_preset = null {
        set (string|MasterMePresets|null $value) {
            if ($value instanceof MasterMePresets) {
                $value = $value->value;
            } elseif ($value !== null) {
                $value = strtolower($value);

                if (null === MasterMePresets::tryFrom($value)) {
                    $value = null;
                }
            }

            $this->master_me_preset = $value;
        }
    }

    public function getMasterMePresetEnum(): MasterMePresets
    {
        return MasterMePresets::tryFrom($this->master_me_preset ?? '')
            ?? MasterMePresets::default();
    }

    protected const int MASTER_ME_DEFAULT_LOUDNESS_TARGET = -16;

    #[OA\Property]
    public int $master_me_loudness_target = self::MASTER_ME_DEFAULT_LOUDNESS_TARGET {
        set (int|string|null $value) => Types::int($value, self::MASTER_ME_DEFAULT_LOUDNESS_TARGET);
    }

    #[OA\Property]
    public bool $enable_replaygain_metadata = false {
        get => ($this->enable_auto_cue) ? false : $this->enable_replaygain_metadata;
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property]
    public string $crossfade_type = '';

    public function getCrossfadeTypeEnum(): CrossfadeModes
    {
        // AutoCue overrides this functionality.
        if ($this->enable_auto_cue) {
            return CrossfadeModes::Disabled;
        }

        return CrossfadeModes::tryFrom($this->crossfade_type) ?? CrossfadeModes::default();
    }

    protected const float DEFAULT_CROSSFADE_DURATION = 2.0;

    #[OA\Property]
    public float $crossfade = self::DEFAULT_CROSSFADE_DURATION {
        set (float|string|null $value) => round(
            Types::float($value, self::DEFAULT_CROSSFADE_DURATION),
            1
        );
    }

    public function getCrossfadeDuration(): float
    {
        $crossfade = $this->crossfade;
        $crossfadeType = $this->getCrossfadeTypeEnum();

        if (CrossfadeModes::Disabled !== $crossfadeType && $crossfade > 0) {
            return round($crossfade * 1.5, 2);
        }

        return 0;
    }

    public function isCrossfadeEnabled(): bool
    {
        return $this->getCrossfadeDuration() > 0;
    }

    protected const float DEFAULT_CROSSFADE_SMART_HIGH = -15.0;

    #[OA\Property(
        description: "The dB level above which a track is considered 'loud' ('high' parameter in 'cross.smart')."
    )]
    public float $crossfade_smart_high = self::DEFAULT_CROSSFADE_SMART_HIGH {
        set (float|string|null $value) => round(
            Types::float($value, self::DEFAULT_CROSSFADE_SMART_HIGH),
            1
        );
    }

    protected const float DEFAULT_CROSSFADE_SMART_MEDIUM = -32.0;

    #[OA\Property(
        description: "The dB level below which a track is considered 'quiet' ('medium' parameter in 'cross.smart')."
    )]
    public float $crossfade_smart_medium = self::DEFAULT_CROSSFADE_SMART_MEDIUM {
        set (float|string|null $value) => round(
            Types::float($value, self::DEFAULT_CROSSFADE_SMART_MEDIUM),
            1
        );
    }

    protected const float DEFAULT_CROSSFADE_SMART_MARGIN = 8.0;

    #[OA\Property(
        description: "The dB difference above which two tracks are considered too different to overlap ('margin' parameter in 'cross.smart')."
    )]
    public float $crossfade_smart_margin = self::DEFAULT_CROSSFADE_SMART_MARGIN {
        set (float|string|null $value) => round(
            Types::float($value, self::DEFAULT_CROSSFADE_SMART_MARGIN),
            1
        );
    }

    protected const int DEFAULT_DUPLICATE_PREVENTION_TIME_RANGE = 120;

    #[OA\Property(
        description: 'The time range (in minutes) of the song history that duplicate prevention checks tracks and titles against, also applies to artists when duplicate_prevention_artist_time_range is not set.',
        example: 120
    )]
    public int $duplicate_prevention_time_range = self::DEFAULT_DUPLICATE_PREVENTION_TIME_RANGE {
        set (int|string|null $value) => Types::int($value, self::DEFAULT_DUPLICATE_PREVENTION_TIME_RANGE);
    }

    #[OA\Property(
        description: 'The time range (in minutes) of the song history that duplicate prevention checks artists against, uses duplicate_prevention_time_range if set to null.',
        example: 120
    )]
    public ?int $duplicate_prevention_artist_time_range = null {
        set (int|string|null $value) => Types::intOrNull($value);
    }

    public function getDuplicatePreventionArtistTimeRange(): int
    {
        return $this->duplicate_prevention_artist_time_range ?? $this->duplicate_prevention_time_range;
    }

    #[OA\Property]
    public string $performance_mode = '' {
        set(string|StationBackendPerformanceModes|null $value) {
            if ($value instanceof StationBackendPerformanceModes) {
                $value = $value->value;
            } else {
                if ($value !== null) {
                    if (null === StationBackendPerformanceModes::tryFrom($value)) {
                        $value = null;
                    }
                }
            }

            $this->performance_mode = $value ?? '';
        }
    }

    public function getPerformanceModeEnum(): StationBackendPerformanceModes
    {
        return StationBackendPerformanceModes::tryFrom($this->performance_mode)
            ?? StationBackendPerformanceModes::default();
    }

    #[OA\Property]
    public int $hls_segment_length = 4 {
        set (int|string|null $value) => Types::int($value, 4);
    }

    #[OA\Property]
    public int $hls_segments_in_playlist = 5 {
        set (int|string|null $value) => Types::int($value, 5);
    }

    #[OA\Property]
    public int $hls_segments_overhead = 2 {
        set (int|string|null $value) => Types::int($value, 2);
    }

    #[OA\Property]
    public bool $hls_enable_on_public_player = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property]
    public bool $hls_is_default = false {
        set (bool|string|null $value) => Types::bool($value, false, true);
    }

    #[OA\Property]
    public string $live_broadcast_text = 'Live Broadcast' {
        set (string|null $value) => Types::string($value, 'Live Broadcast');
    }

    #[OA\Property]
    public bool $enable_auto_cue = false;

    #[OA\Property]
    public bool $write_playlists_to_liquidsoap = false;

    #[OA\Property]
    public bool $share_encoders = false;

    /*
     * Liquidsoap Custom Configuration Sections
     */

    public const string CUSTOM_TOP = 'custom_config_top';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Top Section'
    )]
    public ?string $custom_config_top = null;

    public const string CUSTOM_PRE_PLAYLISTS = 'custom_config_pre_playlists';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Pre-Playlists Section'
    )]
    public ?string $custom_config_pre_playlists = null;

    public const string CUSTOM_PRE_LIVE = 'custom_config_pre_live';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Pre-Live Section'
    )]
    public ?string $custom_config_pre_live = null;

    public const string CUSTOM_PRE_FADE = 'custom_config_pre_fade';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Pre-Fade Section'
    )]
    public ?string $custom_config_pre_fade = null;

    public const string CUSTOM_PRE_BROADCAST = 'custom_config';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Pre-Broadcast Section'
    )]
    public ?string $custom_config = null;

    #[OA\Property(
        description: 'MCast: Enable Talk-Over (speak over music in BG) via browser or external mic mounts.'
    )]
    public bool $talkover_enabled = false {
        set (bool|int|string|null $value) => Types::bool($value, false);
    }

    #[OA\Property(
        description: 'MCast: Background music volume ratio during Talk-Over (0.05 to 0.80, default 0.20 = 20%).'
    )]
    public float $talkover_bg_volume = 0.20 {
        set (float|int|string|null $value) => round(max(0.0, min(1.0, Types::float($value, 0.20))), 2);
    }

    #[OA\Property(
        description: 'MCast: Low-latency buffer in seconds for Talk-Over mounts (default 0.4).'
    )]
    public float $talkover_buffer = 0.4 {
        set (float|int|string|null $value) => round(max(0.1, min(5.0, Types::float($value, 0.4))), 2);
    }

    #[OA\Property(
        description: 'MCast: Password for browser Talk-Over mount (/mcast_talkover).'
    )]
    public ?string $talkover_password = null {
        set (?string $value) => Types::stringOrNull($value, true);
    }

    /** @var array<int, array{mount: string, port: int, password: string}> */
    #[OA\Property(
        description: 'MCast: Optional external Talk-Over mic channels (e.g. mic1 on port 8010).'
    )]
    public array $talkover_channels = [];

    public const string CUSTOM_BOTTOM = 'custom_config_bottom';

    #[OA\Property(
        description: 'Custom Liquidsoap Configuration: Post-Broadcast Section'
    )]
    public ?string $custom_config_bottom = null;

    /** @return array<int, string> */
    public static function getCustomConfigurationSections(): array
    {
        return [
            self::CUSTOM_TOP,
            self::CUSTOM_PRE_PLAYLISTS,
            self::CUSTOM_PRE_FADE,
            self::CUSTOM_PRE_LIVE,
            self::CUSTOM_PRE_BROADCAST,
            self::CUSTOM_BOTTOM,
        ];
    }

    public function getCustomConfigurationSection(string $section): ?string
    {
        $allSections = self::getCustomConfigurationSections();
        if (!in_array($section, $allSections, true)) {
            throw new LogicException('Invalid custom configuration section.');
        }

        return $this->$section;
    }

    public function setCustomConfigurationSection(string $section, ?string $value = null): void
    {
        $allSections = self::getCustomConfigurationSections();
        if (!in_array($section, $allSections, true)) {
            throw new LogicException('Invalid custom configuration section.');
        }

        $this->$section = $value;
    }

    private static function sanitizeTimeHhMm(?string $value, string $default): string
    {
        $clean = trim((string)($value ?? ''));
        return (1 === preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $clean)) ? $clean : $default;
    }
}
