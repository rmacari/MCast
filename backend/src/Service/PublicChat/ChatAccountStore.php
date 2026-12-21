<?php

declare(strict_types=1);

namespace App\Service\PublicChat;

use RuntimeException;

/**
 * Lightweight per-station listener accounts for the public live chat (with perks).
 */
final class ChatAccountStore
{
    public const array ALLOWED_COLORS = [
        '#ff5a1f', '#3b82f6', '#10b981', '#ec4899', '#8b5cf6', '#f59e0b', '#06b6d4', '#ef4444', '#eab308', '#14b8a6',
    ];
    public const array ALLOWED_EMOJIS = [
        '🎧', '🎸', '🎤', '🔥', '⭐', '🎵', '📻', '💃', '🕶️', '🚀', '❤️', '👑',
    ];

    public static function emptyState(): array
    {
        return ['users' => [], 'tokens' => [], 'password_resets' => []];
    }

    public function read(string $directory): array
    {
        $path = $this->dataPath($directory);
        if (!is_file($path)) {
            return self::emptyState();
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? array_merge(self::emptyState(), $decoded) : self::emptyState();
    }

    public function mutate(string $directory, callable $mutator): mixed
    {
        if (!is_dir($directory) && !@mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Cannot create chat account storage directory.');
        }
        $lockPath = $directory . '/.mcast-chat-users.lock';
        $fp = @fopen($lockPath, 'c+');
        if (false === $fp) {
            throw new RuntimeException('Cannot open chat account lock file.');
        }
        try {
            if (!flock($fp, LOCK_EX)) {
                throw new RuntimeException('Cannot lock chat account state.');
            }
            $now = time();
            $state = $this->read($directory);
            $out = $mutator($state, $now);
            $nextState = $out['state'];

            $path = $this->dataPath($directory);
            $tmp = $path . '.tmp.' . getmypid();
            $encoded = json_encode($nextState, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL;
            if (false === @file_put_contents($tmp, $encoded, LOCK_EX)) {
                throw new RuntimeException('Cannot write chat account state.');
            }
            if (!@rename($tmp, $path)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot replace chat account state.');
            }
            @chmod($path, 0600);
            return $out['result'] ?? null;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public static function normalizeNickname(string $nickname): string
    {
        $stripped = preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}\x{00AD}\p{Cc}\p{Cf}]/u', '', $nickname) ?? $nickname;
        return trim(preg_replace('/\s+/u', ' ', $stripped) ?? '');
    }

    public function register(
        string $directory,
        string $email,
        string $password,
        string $nickname,
        bool $requireEmailVerification = false
    ): array {
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        $cleanNick = self::normalizeNickname($nickname);
        if (!filter_var($cleanEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Informe um e-mail válido.'];
        }
        if (mb_strlen($password, 'UTF-8') < 6) {
            return ['ok' => false, 'error' => 'A senha precisa ter pelo menos 6 caracteres.'];
        }
        if (mb_strlen($cleanNick, 'UTF-8') < 2 || mb_strlen($cleanNick, 'UTF-8') > 30) {
            return ['ok' => false, 'error' => 'O apelido deve ter entre 2 e 30 caracteres.'];
        }
        $nickKey = mb_strtolower($cleanNick, 'UTF-8');

        return $this->mutate($directory, static function (array $state, int $now) use ($cleanEmail, $password, $cleanNick, $nickKey, $requireEmailVerification): array {
            $users = is_array($state['users'] ?? null) ? $state['users'] : [];
            foreach ($users as $u) {
                if (!is_array($u)) {
                    continue;
                }
                if (($u['email'] ?? '') === $cleanEmail) {
                    return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Este e-mail já está cadastrado.']];
                }
                if (mb_strtolower(self::normalizeNickname((string)($u['nickname'] ?? '')), 'UTF-8') === $nickKey) {
                    return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Este apelido já está reservado por outro ouvinte.']];
                }
            }
            $id = bin2hex(random_bytes(8));
            $token = bin2hex(random_bytes(24));
            $user = [
                'id' => $id,
                'email' => $cleanEmail,
                'nickname' => $cleanNick,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'color' => PublicChatStore::colorForAuthor($cleanNick),
                'emoji' => '🎧',
                'message_count' => 0,
                'email_verified' => !$requireEmailVerification,
                'created_at' => $now,
            ];
            $users[$id] = $user;
            $tokens = is_array($state['tokens'] ?? null) ? $state['tokens'] : [];
            $tokens[$token] = ['user_id' => $id, 'created_at' => $now];
            $state['users'] = $users;
            $state['tokens'] = $tokens;
            return ['state' => $state, 'result' => ['ok' => true, 'token' => $token, 'user' => self::serializeUser($user)]];
        });
    }

    public function login(string $directory, string $email, string $password): array
    {
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        return $this->mutate($directory, static function (array $state, int $now) use ($cleanEmail, $password): array {
            $users = is_array($state['users'] ?? null) ? $state['users'] : [];
            foreach ($users as $id => $u) {
                if (!is_array($u) || ($u['email'] ?? '') !== $cleanEmail) {
                    continue;
                }
                if (!password_verify($password, (string)($u['password_hash'] ?? ''))) {
                    return ['state' => $state, 'result' => ['ok' => false, 'error' => 'E-mail ou senha incorretos.']];
                }
                $token = bin2hex(random_bytes(24));
                $tokens = is_array($state['tokens'] ?? null) ? $state['tokens'] : [];
                $tokens[$token] = ['user_id' => (string)$id, 'created_at' => $now];
                $state['tokens'] = $tokens;
                return ['state' => $state, 'result' => ['ok' => true, 'token' => $token, 'user' => self::serializeUser($u)]];
            }
            return ['state' => $state, 'result' => ['ok' => false, 'error' => 'E-mail ou senha incorretos.']];
        });
    }

    public function changeNickname(string $directory, string $token, string $nickname): array
    {
        $cleanToken = trim($token);
        $cleanNick = self::normalizeNickname($nickname);
        $nickLen = mb_strlen($cleanNick, 'UTF-8');

        if ('' === $cleanToken) {
            return ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.'];
        }
        if ($nickLen < 2 || $nickLen > 30) {
            return ['ok' => false, 'error' => 'O nome deve ter entre 2 e 30 caracteres.'];
        }

        $nickKey = mb_strtolower($cleanNick, 'UTF-8');

        return $this->mutate($directory, static function (array $state) use ($cleanToken, $cleanNick, $nickKey): array {
            $rec = $state['tokens'][$cleanToken] ?? null;
            $userId = is_array($rec) ? (string)($rec['user_id'] ?? '') : '';
            $user = '' !== $userId ? ($state['users'][$userId] ?? null) : null;

            if (!is_array($user)) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.']];
            }

            foreach ($state['users'] as $id => $other) {
                if ((string)$id === $userId || !is_array($other)) {
                    continue;
                }
                if (mb_strtolower(self::normalizeNickname((string)($other['nickname'] ?? '')), 'UTF-8') === $nickKey) {
                    return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Este nome já está em uso por outro ouvinte.']];
                }
            }

            $state['users'][$userId]['nickname'] = $cleanNick;

            return [
                'state' => $state,
                'result' => ['ok' => true, 'user' => self::serializeUser($state['users'][$userId])],
            ];
        });
    }

    public function changeEmail(string $directory, string $token, string $newEmail, string $currentPassword): array
    {
        $cleanToken = trim($token);
        if ('' === $cleanToken) {
            return ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.'];
        }
        $normalized = mb_strtolower(trim($newEmail), 'UTF-8');
        if ('' === $normalized || !filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Informe um e-mail válido.'];
        }

        return $this->mutate($directory, static function (array $state) use ($cleanToken, $normalized, $currentPassword): array {
            $rec = $state['tokens'][$cleanToken] ?? null;
            $userId = is_array($rec) ? (string)($rec['user_id'] ?? '') : '';
            $user = '' !== $userId ? ($state['users'][$userId] ?? null) : null;
            if (!is_array($user)) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.']];
            }
            if (!password_verify($currentPassword, (string)($user['password_hash'] ?? ''))) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Senha atual incorreta.']];
            }
            foreach ($state['users'] as $uid => $other) {
                if ((string)$uid !== $userId && is_array($other) && mb_strtolower((string)($other['email'] ?? ''), 'UTF-8') === $normalized) {
                    return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Este e-mail já está em uso por outra conta.']];
                }
            }
            $state['users'][$userId]['email'] = $normalized;
            return ['state' => $state, 'result' => ['ok' => true, 'user' => self::serializeUser($state['users'][$userId])]];
        });
    }

    public function changePassword(string $directory, string $token, string $currentPassword, string $newPassword): array
    {
        $cleanToken = trim($token);
        if ('' === $cleanToken) {
            return ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.'];
        }

        if (mb_strlen($newPassword, 'UTF-8') < 6) {
            return ['ok' => false, 'error' => 'A nova senha precisa ter pelo menos 6 caracteres.'];
        }

        if (mb_strlen($newPassword, 'UTF-8') > 120) {
            return ['ok' => false, 'error' => 'A nova senha é muito longa.'];
        }

        return $this->mutate($directory, static function (array $state, int $now) use (
            $cleanToken,
            $currentPassword,
            $newPassword
        ): array {
            $rec = $state['tokens'][$cleanToken] ?? null;
            $userId = is_array($rec) ? (string)($rec['user_id'] ?? '') : '';
            $user = '' !== $userId ? ($state['users'][$userId] ?? null) : null;

            if (!is_array($user)) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Sessão inválida. Faça login novamente.']];
            }

            if (!password_verify($currentPassword, (string)($user['password_hash'] ?? ''))) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Senha atual incorreta.']];
            }

            if (password_verify($newPassword, (string)($user['password_hash'] ?? ''))) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'A nova senha precisa ser diferente da atual.']];
            }

            $state['users'][$userId]['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);

            // Keep the current session and revoke other tokens of this account.
            $tokens = is_array($state['tokens'] ?? null) ? $state['tokens'] : [];
            foreach ($tokens as $otherToken => $otherRec) {
                if ($otherToken === $cleanToken) {
                    continue;
                }
                if (is_array($otherRec) && (string)($otherRec['user_id'] ?? '') === $userId) {
                    unset($tokens[$otherToken]);
                }
            }
            $state['tokens'] = $tokens;

            return ['state' => $state, 'result' => ['ok' => true]];
        });
    }

    /** @return array{ok: bool, token?: string, email?: string, nickname?: string} */
    public function createPasswordReset(string $directory, string $email, int $ttl = 3600): array
    {
        $cleanEmail = mb_strtolower(trim($email), 'UTF-8');
        return $this->mutate($directory, static function (array $state, int $now) use ($cleanEmail, $ttl): array {
            $resets = is_array($state['password_resets'] ?? null) ? $state['password_resets'] : [];
            foreach ($resets as $hash => $rec) {
                if (!is_array($rec) || (int)($rec['expires_at'] ?? 0) <= $now) {
                    unset($resets[$hash]);
                }
            }

            $user = null;
            $userId = '';
            foreach (($state['users'] ?? []) as $id => $candidate) {
                if (is_array($candidate) && mb_strtolower((string)($candidate['email'] ?? ''), 'UTF-8') === $cleanEmail) {
                    $user = $candidate;
                    $userId = (string)$id;
                    break;
                }
            }
            if (!is_array($user) || '' === $userId) {
                $state['password_resets'] = $resets;
                return ['state' => $state, 'result' => ['ok' => false]];
            }

            $token = bin2hex(random_bytes(24));
            $resets[hash('sha256', $token)] = ['user_id' => $userId, 'expires_at' => $now + max(300, $ttl)];
            $state['password_resets'] = $resets;
            return ['state' => $state, 'result' => [
                'ok' => true,
                'token' => $token,
                'email' => (string)$user['email'],
                'nickname' => (string)($user['nickname'] ?? ''),
            ]];
        });
    }

    public function resetPassword(string $directory, string $token, string $newPassword): array
    {
        $cleanToken = trim($token);
        if ('' === $cleanToken || mb_strlen($newPassword, 'UTF-8') < 6) {
            return ['ok' => false, 'error' => 'A nova senha precisa ter pelo menos 6 caracteres.'];
        }
        $key = hash('sha256', $cleanToken);

        return $this->mutate($directory, static function (array $state, int $now) use ($key, $newPassword): array {
            $resets = is_array($state['password_resets'] ?? null) ? $state['password_resets'] : [];
            $rec = $resets[$key] ?? null;
            if (!is_array($rec) || (int)($rec['expires_at'] ?? 0) <= $now) {
                unset($resets[$key]);
                $state['password_resets'] = $resets;
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Este link expirou ou já foi usado. Solicite outro.']];
            }
            $userId = (string)($rec['user_id'] ?? '');
            if (!isset($state['users'][$userId]) || !is_array($state['users'][$userId])) {
                unset($resets[$key]);
                $state['password_resets'] = $resets;
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Conta não encontrada.']];
            }

            $state['users'][$userId]['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
            unset($resets[$key]);
            $state['password_resets'] = $resets;

            // Sign out existing sessions after a password reset.
            foreach (($state['tokens'] ?? []) as $token => $record) {
                if ((string)($record['user_id'] ?? '') === $userId) {
                    unset($state['tokens'][$token]);
                }
            }
            return ['state' => $state, 'result' => ['ok' => true]];
        });
    }

    public function revokeToken(string $directory, string $token): bool
    {
        $clean = trim($token);
        if ('' === $clean) {
            return false;
        }

        return (bool)$this->mutate($directory, static function (array $state) use ($clean): array {
            $tokens = is_array($state['tokens'] ?? null) ? $state['tokens'] : [];
            $existed = isset($tokens[$clean]);
            unset($tokens[$clean]);
            $state['tokens'] = $tokens;
            return ['state' => $state, 'result' => $existed];
        });
    }

    public function findByToken(string $directory, string $token): ?array
    {
        $clean = trim($token);
        if ('' === $clean) {
            return null;
        }
        $state = $this->read($directory);
        $rec = $state['tokens'][$clean] ?? null;
        $createdAt = is_array($rec) ? (int)($rec['created_at'] ?? 0) : 0;
        if ($createdAt > 0 && $createdAt < time() - 7776000) {
            return null;
        }
        $userId = is_array($rec) ? (string)($rec['user_id'] ?? '') : '';
        $user = '' !== $userId ? ($state['users'][$userId] ?? null) : null;
        return is_array($user) ? self::serializeUser($user) : null;
    }

    public function isNicknameReservedByOther(string $directory, string $nickname, ?string $currentUserId = null): bool
    {
        $nickKey = mb_strtolower(self::normalizeNickname($nickname), 'UTF-8');
        if ('' === $nickKey) {
            return false;
        }
        $state = $this->read($directory);
        foreach (is_array($state['users'] ?? null) ? $state['users'] : [] as $id => $u) {
            if (!is_array($u) || (string)$id === (string)$currentUserId) {
                continue;
            }
            if (mb_strtolower(self::normalizeNickname((string)($u['nickname'] ?? '')), 'UTF-8') === $nickKey) {
                return true;
            }
        }
        return false;
    }

    public function updateProfile(string $directory, string $token, ?string $color, ?string $emoji): ?array
    {
        $clean = trim($token);
        if ('' === $clean) {
            return null;
        }
        return $this->mutate($directory, static function (array $state) use ($clean, $color, $emoji): array {
            $userId = (string)($state['tokens'][$clean]['user_id'] ?? '');
            if ('' === $userId || !is_array($state['users'][$userId] ?? null)) {
                return ['state' => $state, 'result' => null];
            }
            if (null !== $color && in_array($color, self::ALLOWED_COLORS, true)) {
                $state['users'][$userId]['color'] = $color;
            }
            if (null !== $emoji && in_array($emoji, self::ALLOWED_EMOJIS, true)) {
                $state['users'][$userId]['emoji'] = $emoji;
            }
            return ['state' => $state, 'result' => self::serializeUser($state['users'][$userId])];
        });
    }

    public function incrementMessageCount(string $directory, string $userId): ?array
    {
        return $this->mutate($directory, static function (array $state) use ($userId): array {
            if (!is_array($state['users'][$userId] ?? null)) {
                return ['state' => $state, 'result' => null];
            }
            $state['users'][$userId]['message_count'] = (int)($state['users'][$userId]['message_count'] ?? 0) + 1;
            return ['state' => $state, 'result' => self::serializeUser($state['users'][$userId])];
        });
    }

    public static function levelForCount(int $count): string
    {
        if ($count >= 100) {
            return 'Embaixador';
        }
        if ($count >= 20) {
            return 'VIP';
        }
        return 'Fã';
    }

    public function setCustomAvatar(string $directory, string $token, ?string $avatarFile, ?string $stationShortName = null): ?array
    {
        $clean = trim($token);
        if ('' === $clean) {
            return null;
        }
        return $this->mutate($directory, static function (array $state, int $now) use ($clean, $avatarFile, $stationShortName): array {
            $userId = (string)($state['tokens'][$clean]['user_id'] ?? '');
            if ('' === $userId || !is_array($state['users'][$userId] ?? null)) {
                return ['state' => $state, 'result' => null];
            }
            $oldFile = (string)($state['users'][$userId]['avatar_file'] ?? '');
            if ('' !== $oldFile && $oldFile !== (string)$avatarFile && is_file($oldFile)) {
                @unlink($oldFile);
            }
            $state['users'][$userId]['avatar_file'] = $avatarFile;
            $state['users'][$userId]['avatar_updated_at'] = null !== $avatarFile ? $now : 0;
            return ['state' => $state, 'result' => self::serializeUser($state['users'][$userId], $stationShortName)];
        });
    }

    public function findAvatarFileByUserId(string $directory, string $userId): ?string
    {
        $state = $this->read($directory);
        $file = (string)($state['users'][$userId]['avatar_file'] ?? '');
        return '' !== $file && is_file($file) ? $file : null;
    }

    public function createEmailVerificationToken(string $directory, string $userId, int $ttlSeconds = 86400): ?array
    {
        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);
        return $this->mutate($directory, static function (array $state, int $now) use ($userId, $rawToken, $tokenHash, $ttlSeconds): array {
            $user = $state['users'][$userId] ?? null;
            if (!is_array($user)) {
                return ['state' => $state, 'result' => null];
            }
            $tokens = is_array($state['email_verify_tokens'] ?? null) ? $state['email_verify_tokens'] : [];
            // Prune expired tokens and previous tokens for this user.
            foreach ($tokens as $h => $rec) {
                if (!is_array($rec) || (int)($rec['expires_at'] ?? 0) <= $now || (string)($rec['user_id'] ?? '') === $userId) {
                    unset($tokens[$h]);
                }
            }
            $tokens[$tokenHash] = [
                'user_id' => $userId,
                'expires_at' => $now + max(300, $ttlSeconds),
                'created_at' => $now,
            ];
            $state['email_verify_tokens'] = $tokens;
            return [
                'state' => $state,
                'result' => [
                    'token' => $rawToken,
                    'email' => (string)($user['email'] ?? ''),
                    'nickname' => self::normalizeNickname((string)($user['nickname'] ?? '')),
                ],
            ];
        });
    }

    public function verifyEmailByToken(string $directory, string $rawToken): array
    {
        $clean = trim($rawToken);
        if ('' === $clean) {
            return ['ok' => false, 'error' => 'Token de confirmação inválido.'];
        }
        $tokenHash = hash('sha256', $clean);
        return $this->mutate($directory, static function (array $state, int $now) use ($tokenHash): array {
            $tokens = is_array($state['email_verify_tokens'] ?? null) ? $state['email_verify_tokens'] : [];
            $rec = $tokens[$tokenHash] ?? null;
            if (!is_array($rec) || (int)($rec['expires_at'] ?? 0) <= $now) {
                unset($tokens[$tokenHash]);
                $state['email_verify_tokens'] = $tokens;
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Link de confirmação inválido ou expirado.']];
            }
            $userId = (string)($rec['user_id'] ?? '');
            unset($tokens[$tokenHash]);
            $state['email_verify_tokens'] = $tokens;
            if ('' === $userId || !is_array($state['users'][$userId] ?? null)) {
                return ['state' => $state, 'result' => ['ok' => false, 'error' => 'Conta não encontrada.']];
            }
            $state['users'][$userId]['email_verified'] = true;
            return ['state' => $state, 'result' => ['ok' => true, 'user' => self::serializeUser($state['users'][$userId])]];
        });
    }

    public static function serializeUser(array $u, ?string $stationShortName = null): array
    {
        $count = (int)($u['message_count'] ?? 0);
        $email = mb_strtolower(trim((string)($u['email'] ?? '')), 'UTF-8');
        $gravatarUrl = '' !== $email ? ('https://www.gravatar.com/avatar/' . md5($email) . '?s=96&d=404') : null;
        $hasCustom = !empty($u['avatar_file']) && is_file((string)$u['avatar_file']);
        $avatarUrl = $hasCustom && null !== $stationShortName && '' !== $stationShortName
            ? '/api/station/' . $stationShortName . '/chat/avatar/' . (string)($u['id'] ?? '') . '?v=' . (int)($u['avatar_updated_at'] ?? 0)
            : $gravatarUrl;
        return [
            'id' => (string)($u['id'] ?? ''),
            'nickname' => self::normalizeNickname((string)($u['nickname'] ?? '')),
            'color' => (string)($u['color'] ?? '#3b82f6'),
            'emoji' => (string)($u['emoji'] ?? '🎧'),
            'message_count' => $count,
            'level' => self::levelForCount($count),
            'verified' => true,
            'email_verified' => !array_key_exists('email_verified', $u) || !empty($u['email_verified']),
            'has_custom_avatar' => $hasCustom,
            'avatar_updated_at' => (int)($u['avatar_updated_at'] ?? 0),
            'gravatar_url' => $gravatarUrl,
            'avatar_url' => $avatarUrl,
        ];
    }

    private function dataPath(string $directory): string
    {
        return rtrim($directory, '/') . '/mcast-chat-users.json';
    }
}
