<?php

declare(strict_types=1);

namespace App\Service\PublicChat;

use App\Exception\PublicChatGuardException;
use RuntimeException;

/**
 * Atomic file-backed store for public live chat per station.
 * Retains up to 200 recent messages (within 24h) and tracks mutes, pins, reactions, and active viewers.
 */
final class PublicChatStore
{
    public const int MAX_MESSAGES = 200;
    public const int RETENTION_SECONDS = 86400;
    public const int ON_AIR_TTL_SECONDS = 1800;
    public const int CLIENT_ACTIVE_TTL_SECONDS = 60;
    public const array ALLOWED_REACTIONS = ['🔥', '❤️', '👏', '🎵'];

    private const array AVATAR_PALETTE = [
        '#ff5a1f', '#3b82f6', '#10b981', '#ec4899', '#8b5cf6', '#f59e0b', '#06b6d4', '#ef4444',
    ];

    public static function emptyState(): array
    {
        return [
            'next_id' => 1,
            'pinned' => null,
            'messages' => [],
            'mutes' => [],
            'active_clients' => [],
            'on_air_queue' => [],
            'last_ai_reply_at' => 0,
            'last_ai_news_at' => 0,
            'last_ai_news_url' => '',
            'last_ai_news_source' => '',
        ];
    }

    public function read(string $directory): array
    {
        $path = $this->dataPath($directory);
        if (!is_file($path)) {
            return self::emptyState();
        }
        $raw = @file_get_contents($path);
        if (!is_string($raw) || '' === trim($raw)) {
            return self::emptyState();
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::emptyState();
        }
        return $this->pruneState(array_merge(self::emptyState(), $decoded), time());
    }

    /**
     * Execute an atomic locked read-modify-write cycle on the station chat store.
     *
     * @param callable(array<string, mixed>, int): array{state: array<string, mixed>, result: mixed, skip_write?: bool} $mutator
     */
    public function mutate(string $directory, callable $mutator): mixed
    {
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create chat storage directory.');
        }
        $lockPath = $directory . '/.mcast-public-chat.lock';
        $fp = @fopen($lockPath, 'c+');
        if (false === $fp) {
            throw new RuntimeException('Cannot open chat lock file.');
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Cannot lock chat state.');
            }
            $now = time();
            $state = $this->read($directory);
            $out = $mutator($state, $now);
            $nextState = $this->pruneState($out['state'], $now);

            if (!empty($out['skip_write'])) {
                return $out['result'] ?? null;
            }

            $path = $this->dataPath($directory);
            $tmp = $path . '.tmp.' . getmypid();
            $encoded = json_encode($nextState, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            if (false === @file_put_contents($tmp, $encoded, LOCK_EX)) {
                throw new RuntimeException('Cannot write chat state.');
            }
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot replace chat state.');
            }
            @chmod($path, 0600);
            return $out['result'] ?? null;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function markAiNews(string $directory, string $url, string $source): void
    {
        $this->mutate($directory, static function (array $state) use ($url, $source): array {
            $state['last_ai_news_at'] = time();
            $state['last_ai_news_url'] = $url;
            $state['last_ai_news_source'] = $source;
            return ['state' => $state];
        });
    }

    /**
     * @param callable(array<string, mixed>, int): (array{status: int, body: array<string, mixed>}|null)|null $guard
     */
    public function appendMessage(
        string $directory,
        array $entry,
        ?callable $guard = null,
        ?callable $entryMutator = null
    ): array {
        return $this->mutate($directory, static function (array $state, int $now) use ($entry, $guard, $entryMutator): array {
            if (null !== $guard) {
                $guardResult = $guard($state, $now);
                if (is_array($guardResult) && isset($guardResult['status'], $guardResult['body'])) {
                    throw new PublicChatGuardException($guardResult);
                }
            }

            if (null !== $entryMutator) {
                $entryMutator($entry, $state, $now);
            }

            $voiceId = isset($entry['audio_voice_id']) ? trim((string)$entry['audio_voice_id']) : '';
            if ('' !== $voiceId) {
                foreach ($state['messages'] as $existing) {
                    if (is_array($existing) && ($existing['audio_voice_id'] ?? '') === $voiceId) {
                        return ['state' => $state, 'result' => $existing];
                    }
                }
            }
            $id = max(1, (int)($state['next_id'] ?? 1));
            $state['next_id'] = $id + 1;
            $author = trim((string)($entry['author'] ?? 'Ouvinte'));
            $createdAt = (int)($entry['created_at'] ?? $now);
            $publishAt = isset($entry['publish_at']) ? max($createdAt, (int)$entry['publish_at']) : $createdAt;
            $msg = [
                'id' => $id,
                'type' => (string)($entry['type'] ?? 'user'),
                'author' => $author,
                'badge' => $entry['badge'] ?? null,
                'color' => (string)($entry['color'] ?? self::colorForAuthor($author)),
                'text' => (string)($entry['text'] ?? ''),
                'ip_hash' => (string)($entry['ip_hash'] ?? ''),
                'ip_masked' => (string)($entry['ip_masked'] ?? ''),
                'created_at' => $createdAt,
                'publish_at' => $publishAt,
                'reactions' => [],
                'queued_for_air' => false,
                'audio_url' => isset($entry['audio_url']) && '' !== (string)$entry['audio_url'] ? (string)$entry['audio_url'] : null,
                'audio_voice_id' => '' !== $voiceId ? $voiceId : null,
                'audio_file' => isset($entry['audio_file']) && '' !== (string)$entry['audio_file'] ? (string)$entry['audio_file'] : null,
                'verified' => !empty($entry['verified']),
                'emoji' => isset($entry['emoji']) && '' !== (string)$entry['emoji'] ? (string)$entry['emoji'] : null,
                'level' => isset($entry['level']) && '' !== (string)$entry['level'] ? (string)$entry['level'] : null,
                'avatar_url' => isset($entry['avatar_url']) && '' !== (string)$entry['avatar_url'] ? (string)$entry['avatar_url'] : null,
                'reply_to' => isset($entry['reply_to']) && is_array($entry['reply_to']) ? [
                    'id' => (string)($entry['reply_to']['id'] ?? ''),
                    'author' => (string)($entry['reply_to']['author'] ?? ''),
                    'text' => mb_substr((string)($entry['reply_to']['text'] ?? ''), 0, 120, 'UTF-8'),
                ] : null,
            ];
            $state['messages'][] = $msg;
            if (isset($entry['last_ai_reply_at'])) {
                $state['last_ai_reply_at'] = (int)$entry['last_ai_reply_at'];
            }
            return ['state' => $state, 'result' => $msg];
        });
    }

    public function deleteMessage(string $directory, int $messageId): bool
    {
        return (bool)$this->mutate($directory, static function (array $state) use ($messageId): array {
            $before = count($state['messages']);
            $state['messages'] = array_values(array_filter(
                $state['messages'],
                static fn(mixed $m): bool => is_array($m) && (int)($m['id'] ?? 0) !== $messageId
            ));
            $state['on_air_queue'] = array_values(array_filter(
                $state['on_air_queue'] ?? [],
                static fn(mixed $item): bool => is_array($item) && (int)($item['message_id'] ?? 0) !== $messageId
            ));
            return ['state' => $state, 'result' => count($state['messages']) < $before];
        });
    }

    public function clearMessages(string $directory): void
    {
        $this->mutate($directory, static function (array $state): array {
            $state['messages'] = [];
            $state['on_air_queue'] = [];
            return ['state' => $state, 'result' => true];
        });
    }

    public function setPinned(string $directory, ?string $text, string $author = ''): ?array
    {
        return $this->mutate($directory, static function (array $state, int $now) use ($text, $author): array {
            $clean = trim((string)$text);
            $state['pinned'] = '' !== $clean
                ? [
                    'text' => mb_substr($clean, 0, 220, 'UTF-8'),
                    'author' => '' !== trim($author) ? trim($author) : 'DJ',
                    'updated_at' => $now,
                ]
                : null;
            return ['state' => $state, 'result' => $state['pinned']];
        });
    }

    public function toggleReaction(string $directory, int $messageId, string $emoji, string $ipHash): ?array
    {
        if (!in_array($emoji, self::ALLOWED_REACTIONS, true)) {
            return null;
        }
        return $this->mutate($directory, static function (array $state) use ($messageId, $emoji, $ipHash): array {
            foreach ($state['messages'] as $idx => $msg) {
                if ((int)($msg['id'] ?? 0) !== $messageId) {
                    continue;
                }
                $reactions = is_array($msg['reactions'] ?? null) ? $msg['reactions'] : [];
                $list = is_array($reactions[$emoji] ?? null) ? $reactions[$emoji] : [];
                $pos = array_search($ipHash, $list, true);
                if (false !== $pos) {
                    array_splice($list, $pos, 1);
                } else {
                    $list[] = $ipHash;
                }
                if ([] === $list) {
                    unset($reactions[$emoji]);
                } else {
                    $reactions[$emoji] = array_values($list);
                }
                $state['messages'][$idx]['reactions'] = $reactions;
                return ['state' => $state, 'result' => self::serializePublicMessage($state['messages'][$idx], $ipHash)];
            }
            return ['state' => $state, 'result' => null];
        });
    }

    public function muteIp(string $directory, string $ipHash, string $ipMasked, int $durationSeconds, string $reason = ''): array
    {
        return $this->mutate($directory, static function (array $state, int $now) use ($ipHash, $ipMasked, $durationSeconds, $reason): array {
            $mutes = is_array($state['mutes'] ?? null) ? $state['mutes'] : [];
            $expiresAt = $durationSeconds > 0 ? ($now + $durationSeconds) : 0;
            $entry = [
                'ip_hash' => $ipHash,
                'ip_masked' => $ipMasked,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'reason' => trim($reason),
            ];
            $mutes[$ipHash] = $entry;
            $state['mutes'] = $mutes;
            return ['state' => $state, 'result' => $entry];
        });
    }

    public function unmuteIp(string $directory, string $ipHash): bool
    {
        return (bool)$this->mutate($directory, static function (array $state) use ($ipHash): array {
            $mutes = is_array($state['mutes'] ?? null) ? $state['mutes'] : [];
            $existed = isset($mutes[$ipHash]);
            unset($mutes[$ipHash]);
            $state['mutes'] = $mutes;
            return ['state' => $state, 'result' => $existed];
        });
    }

    public function isMuted(array $state, string $ipHash, ?int $now = null): ?array
    {
        $now ??= time();
        $mute = $state['mutes'][$ipHash] ?? null;
        if (!is_array($mute)) {
            return null;
        }
        $exp = (int)($mute['expires_at'] ?? 0);
        if ($exp > 0 && $exp <= $now) {
            return null;
        }
        return $mute;
    }

    public function touchClient(string $directory, string $ipHash, int $minIntervalSeconds = 30): int
    {
        if ('' === $ipHash) {
            return count($this->read($directory)['active_clients'] ?? []);
        }

        return (int)$this->mutate($directory, static function (array $state, int $now) use ($ipHash, $minIntervalSeconds): array {
            $clients = is_array($state['active_clients'] ?? null) ? $state['active_clients'] : [];
            $last = (int)($clients[$ipHash] ?? 0);

            if ($last > 0 && ($now - $last) < $minIntervalSeconds) {
                // Polling every 3s must not rewrite the chat JSON on every read.
                return ['state' => $state, 'result' => count($clients), 'skip_write' => true];
            }

            $clients[$ipHash] = $now;
            $state['active_clients'] = $clients;

            return ['state' => $state, 'result' => count($clients)];
        });
    }

    public function reserveHiddenCommand(string $directory, string $accountId, int $cooldownSeconds): bool
    {
        if ($cooldownSeconds <= 0 || '' === $accountId) {
            return true;
        }

        return (bool)$this->mutate($directory, static function (array $state, int $now) use ($accountId, $cooldownSeconds): array {
            $map = is_array($state['hidden_command_last'] ?? null) ? $state['hidden_command_last'] : [];
            $last = (int)($map[$accountId] ?? 0);
            if ($last > 0 && ($now - $last) < $cooldownSeconds) {
                return ['state' => $state, 'result' => false, 'skip_write' => true];
            }

            $map[$accountId] = $now;
            $state['hidden_command_last'] = $map;

            return ['state' => $state, 'result' => true];
        });
    }

    /**
     * Private audit trail for hidden commands; never serialized to the public chat.
     */
    public function recordHiddenCommand(
        string $directory,
        string $accountId,
        string $query,
        string $status,
        int $mediaId = 0,
        string $mediaLabel = ''
    ): void {
        $this->mutate($directory, static function (array $state, int $now) use (
            $accountId,
            $query,
            $status,
            $mediaId,
            $mediaLabel
        ): array {
            $log = is_array($state['hidden_command_log'] ?? null) ? $state['hidden_command_log'] : [];
            $log[] = [
                'account_id' => $accountId,
                'query' => mb_substr($query, 0, 160, 'UTF-8'),
                'status' => $status,
                'media_id' => $mediaId,
                'media_label' => mb_substr($mediaLabel, 0, 160, 'UTF-8'),
                'created_at' => $now,
            ];
            $state['hidden_command_log'] = array_slice($log, -50);

            return ['state' => $state, 'result' => null];
        });
    }

    public function queueMessageForOnAir(string $directory, int $messageId): ?array
    {
        return $this->mutate($directory, static function (array $state, int $now) use ($messageId): array {
            $found = null;
            foreach ($state['messages'] as $idx => $msg) {
                if ((int)($msg['id'] ?? 0) !== $messageId || 'system' === ($msg['type'] ?? '')) {
                    continue;
                }
                $state['messages'][$idx]['queued_for_air'] = true;
                $found = $state['messages'][$idx];
                break;
            }
            if (null === $found) {
                return ['state' => $state, 'result' => null];
            }
            $queue = is_array($state['on_air_queue'] ?? null) ? $state['on_air_queue'] : [];
            $already = false;
            foreach ($queue as $q) {
                if ((int)($q['message_id'] ?? 0) === $messageId) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                $queue[] = [
                    'message_id' => $messageId,
                    'author' => (string)$found['author'],
                    'text' => (string)$found['text'],
                    'queued_at' => $now,
                ];
            }
            $state['on_air_queue'] = $queue;
            return ['state' => $state, 'result' => $found];
        });
    }

    /**
     * Pop the oldest approved listener chat message waiting to be commented on air by an AI announcer.
     *
     * @return ?array{message_id: int, author: string, text: string, queued_at: int}
     */
    public function consumeNextOnAirMessage(string $directory): ?array
    {
        $path = $this->dataPath($directory);
        if (!is_file($path)) {
            return null;
        }
        return $this->mutate($directory, static function (array $state, int $now): array {
            $queue = is_array($state['on_air_queue'] ?? null) ? $state['on_air_queue'] : [];
            $popped = null;
            while ([] !== $queue) {
                $candidate = array_shift($queue);
                if (!is_array($candidate)) {
                    continue;
                }
                if (($now - (int)($candidate['queued_at'] ?? 0)) <= self::ON_AIR_TTL_SECONDS && '' !== trim((string)($candidate['text'] ?? ''))) {
                    $popped = $candidate;
                    break;
                }
            }
            $state['on_air_queue'] = array_values($queue);
            return ['state' => $state, 'result' => $popped];
        });
    }

    public static function hashIp(string $ip): string
    {
        $clean = trim($ip);
        return '' !== $clean ? substr(hash('sha256', 'mcast-chat|' . $clean), 0, 16) : '';
    }

    public static function maskIp(string $ip): string
    {
        $clean = trim($ip);
        if (str_contains($clean, '.')) {
            $parts = explode('.', $clean);
            return count($parts) === 4 ? ($parts[0] . '.' . $parts[1] . '.*.*') : $clean;
        }
        if (str_contains($clean, ':')) {
            $parts = explode(':', $clean);
            return implode(':', array_slice($parts, 0, 3)) . ':*:*';
        }
        return $clean;
    }

    public static function colorForAuthor(string $author): string
    {
        $hash = crc32(mb_strtolower(trim($author), 'UTF-8'));
        return self::AVATAR_PALETTE[abs((int)$hash) % count(self::AVATAR_PALETTE)];
    }


    /**
     * Put a consumed "read on air" message back at the front of the queue when
     * the AI generation is discarded or fails.
     *
     * @param array<string, mixed> $message
     */
    public function restoreOnAirMessage(string $directory, array $message): void
    {
        if ('' === trim((string)($message['text'] ?? ''))) {
            return;
        }

        $this->mutate($directory, static function (array $state, int $now) use ($message): array {
            $entry = $message;
            $entry['queued_at'] = (int)($message['queued_at'] ?? $now);
            $queue = is_array($state['on_air_queue'] ?? null) ? $state['on_air_queue'] : [];
            array_unshift($queue, $entry);
            $state['on_air_queue'] = array_slice($queue, 0, 20);

            return ['state' => $state, 'result' => null];
        });
    }

    public function findVoiceFileById(string $directory, string $voiceId): ?string
    {
        $clean = trim($voiceId);
        if ('' === $clean) {
            return null;
        }
        $state = $this->read($directory);
        $now = time();
        foreach (array_reverse($state['messages']) as $msg) {
            if (!is_array($msg) || ($msg['audio_voice_id'] ?? '') !== $clean) {
                continue;
            }
            if ((int)($msg['publish_at'] ?? 0) > $now) {
                return null;
            }
            $file = (string)($msg['audio_file'] ?? '');
            return '' !== $file && is_file($file) ? $file : null;
        }
        return null;
    }

    public static function serializePublicMessage(array $msg, string $viewerIpHash = '', string $viewerAcctKey = ''): array
    {
        $rawReactions = is_array($msg['reactions'] ?? null) ? $msg['reactions'] : [];
        $reactionsOut = [];
        foreach (self::ALLOWED_REACTIONS as $emoji) {
            $list = is_array($rawReactions[$emoji] ?? null) ? $rawReactions[$emoji] : [];
            $reacted = ('' !== $viewerIpHash && in_array($viewerIpHash, $list, true))
                || ('' !== $viewerAcctKey && in_array($viewerAcctKey, $list, true));
            $reactionsOut[$emoji] = [
                'count' => count($list),
                'reacted' => $reacted,
            ];
        }

        return [
            'id' => (int)($msg['id'] ?? 0),
            'type' => (string)($msg['type'] ?? 'user'),
            'author' => (string)($msg['author'] ?? ''),
            'badge' => $msg['badge'] ?? null,
            'color' => (string)($msg['color'] ?? '#3b82f6'),
            'text' => (string)($msg['text'] ?? ''),
            'created_at' => (int)($msg['publish_at'] ?? $msg['created_at'] ?? 0),
            'audio_url' => isset($msg['audio_url']) && '' !== (string)$msg['audio_url'] ? (string)$msg['audio_url'] : null,
            'verified' => !empty($msg['verified']),
            'emoji' => isset($msg['emoji']) && '' !== (string)$msg['emoji'] ? (string)$msg['emoji'] : null,
            'level' => isset($msg['level']) && '' !== (string)$msg['level'] ? (string)$msg['level'] : null,
            'avatar_url' => isset($msg['avatar_url']) && '' !== (string)$msg['avatar_url'] ? (string)$msg['avatar_url'] : null,
            'reply_to' => isset($msg['reply_to']) && is_array($msg['reply_to']) ? $msg['reply_to'] : null,
            'reactions' => $reactionsOut,
        ];
    }

    public static function serializeAdminMessage(array $msg, string $viewerIpHash = ''): array
    {
        $out = self::serializePublicMessage($msg, $viewerIpHash);
        $out['ip_hash'] = (string)($msg['ip_hash'] ?? '');
        $out['ip_masked'] = (string)($msg['ip_masked'] ?? '');
        $out['queued_for_air'] = (bool)($msg['queued_for_air'] ?? false);
        return $out;
    }

    private function pruneState(array $state, int $now): array
    {
        $cutoff = $now - self::RETENTION_SECONDS;
        $msgs = array_values(array_filter(
            is_array($state['messages'] ?? null) ? $state['messages'] : [],
            static fn(mixed $m): bool => is_array($m) && (int)($m['created_at'] ?? 0) >= $cutoff
        ));
        if (count($msgs) > self::MAX_MESSAGES) {
            $msgs = array_slice($msgs, -self::MAX_MESSAGES);
        }
        $state['messages'] = $msgs;

        $mutes = [];
        foreach (is_array($state['mutes'] ?? null) ? $state['mutes'] : [] as $hash => $mute) {
            if (!is_array($mute)) {
                continue;
            }
            $exp = (int)($mute['expires_at'] ?? 0);
            if ($exp === 0 || $exp > $now) {
                $mutes[(string)$hash] = $mute;
            }
        }
        $state['mutes'] = $mutes;

        $clients = [];
        $clientCutoff = $now - self::CLIENT_ACTIVE_TTL_SECONDS;
        foreach (is_array($state['active_clients'] ?? null) ? $state['active_clients'] : [] as $hash => $seenAt) {
            if ((int)$seenAt >= $clientCutoff) {
                $clients[(string)$hash] = (int)$seenAt;
            }
        }
        $state['active_clients'] = $clients;

        $onAirCutoff = $now - self::ON_AIR_TTL_SECONDS;
        $state['on_air_queue'] = array_values(array_filter(
            is_array($state['on_air_queue'] ?? null) ? $state['on_air_queue'] : [],
            static fn(mixed $q): bool => is_array($q) && (int)($q['queued_at'] ?? 0) >= $onAirCutoff
        ));

        return $state;
    }

    private function dataPath(string $directory): string
    {
        return rtrim($directory, '/') . '/mcast-public-chat.json';
    }
}