<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/src/Exception/PublicChatGuardException.php';
require_once __DIR__ . '/../../backend/src/Service/AiAnnouncers/RequestModerationService.php';
require_once __DIR__ . '/../../backend/src/Service/PublicChat/PublicChatStore.php';
require_once __DIR__ . '/../../backend/src/Service/PublicChat/ChatAccountStore.php';
require_once __DIR__ . '/../../backend/src/Service/PublicChat/ChatAiService.php';

use App\Service\AiAnnouncers\RequestModerationService;
use App\Service\PublicChat\ChatAiService;
use App\Service\PublicChat\PublicChatStore;

$pass = 0;
$assert = static function (bool $cond, string $label) use (&$pass): void {
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    $pass++;
};

$mod = new RequestModerationService();

// 1) Chat message validation: normal + emoji allowed, pranks / links / phones / custom blocked
$ok1 = $mod->validateChatMessage('Boa noite! Tocando muito bom som hoje 🔊❤️', ['simas turbo'], true);
$assert($ok1['ok'] === true, 'normal message with emoji allowed');

$badPrank = $mod->validateChatMessage('Um abraço pro meu amigo Simas Turbo', [], true);
$assert($badPrank['ok'] === false && $badPrank['reason'] === 'prank_or_double_entendre', 'prank blocked in chat');

$badCustom = $mod->validateChatMessage('Manda um salve para Teste Custom', ['teste custom'], false);
$assert($badCustom['ok'] === false && $badCustom['reason'] === 'manual_blocked_term', 'manual custom term blocked');

$badLink = $mod->validateChatMessage('Entra em https://spam.com agora', [], true);
$assert($badLink['ok'] === false && $badLink['reason'] === 'injection_or_link', 'URL blocked in chat');

$badPhone = $mod->validateChatMessage('Me chama no (48) 99999-1234', [], true);
$assert($badPhone['ok'] === false && $badPhone['reason'] === 'phone_detected', 'phone number blocked in chat');

// 2) ChatAiService layered moderation with mocked DeepSeek
$chatAi = new ChatAiService($mod);
$aiBlocked = $chatAi->moderateIncoming(
    'Maria',
    'Mensagem disfarçada suspeita',
    [],
    true,
    true,
    'fake-key',
    220,
    static fn(): string => json_encode(['choices' => [['message' => ['content' => 'UNSAFE']]]])
);
$assert($aiBlocked['ok'] === false && $aiBlocked['reason'] === 'ai_moderation_unsafe', 'AI moderation UNSAFE blocks message');

$aiAllowed = $chatAi->moderateIncoming(
    'Maria Silva',
    'Amo essa música!',
    [],
    true,
    true,
    'fake-key',
    220,
    static fn(): string => json_encode(['choices' => [['message' => ['content' => 'SAFE']]]])
);
$assert($aiAllowed['ok'] === true && $aiAllowed['author'] === 'Maria Silva', 'AI moderation SAFE allows message');

// 3) PublicChatStore persistence, retention (max 200), reactions, mutes, pins, on-air queue
$tmpDir = sys_get_temp_dir() . '/mcast_chat_test_' . bin2hex(random_bytes(4));
mkdir($tmpDir, 0770, true);
try {
    $store = new PublicChatStore();

    $guardRejected = false;
    try {
        $store->appendMessage(
            $tmpDir,
            ['type' => 'user', 'author' => 'x', 'text' => 'blocked by guard'],
            static fn(array $state, int $now): array => ['status' => 429, 'body' => ['error' => 'blocked']]
        );
    } catch (\App\Exception\PublicChatGuardException $e) {
        $guardRejected = $e->payload['status'] === 429;
    }
    $assert($guardRejected, 'appendMessage guard rejects inside the write lock');

    $m1 = $store->appendMessage($tmpDir, [
        'type' => 'user',
        'author' => 'Adriana',
        'text' => 'Oi gente!',
        'ip_hash' => PublicChatStore::hashIp('177.82.10.20'),
        'ip_masked' => PublicChatStore::maskIp('177.82.10.20'),
    ]);
    $assert($m1['id'] === 1 && $m1['ip_masked'] === '177.82.*.*', 'append message & IP mask');

    $viewerHash = PublicChatStore::hashIp('10.0.0.5');
    $reacted = $store->toggleReaction($tmpDir, 1, '🔥', $viewerHash);
    $assert(($reacted['reactions']['🔥']['count'] ?? 0) === 1 && $reacted['reactions']['🔥']['reacted'] === true, 'reaction added');
    $unreacted = $store->toggleReaction($tmpDir, 1, '🔥', $viewerHash);
    $assert(($unreacted['reactions']['🔥']['count'] ?? -1) === 0 && $unreacted['reactions']['🔥']['reacted'] === false, 'reaction toggled off');

    $pin = $store->setPinned($tmpDir, 'Hoje 22h tem Love Songs!', 'Rádio Livre 95');
    $assert(($pin['text'] ?? '') === 'Hoje 22h tem Love Songs!', 'pin saved');

    $queued = $store->queueMessageForOnAir($tmpDir, 1);
    $assert(($queued['queued_for_air'] ?? false) === true, 'queued for on-air AI');
    $popped = $store->consumeNextOnAirMessage($tmpDir);
    $assert(($popped['author'] ?? '') === 'Adriana' && $store->consumeNextOnAirMessage($tmpDir) === null, 'consume on-air once');

    $ipHash = PublicChatStore::hashIp('177.82.10.20');
    $store->muteIp($tmpDir, $ipHash, '177.82.*.*', 3600, 'spam');
    $assert($store->isMuted($store->read($tmpDir), $ipHash) !== null, 'mute active');
    $store->unmuteIp($tmpDir, $ipHash);
    $assert($store->isMuted($store->read($tmpDir), $ipHash) === null, 'unmute works');

    for ($i = 0; $i < 210; $i++) {
        $store->appendMessage($tmpDir, ['type' => 'user', 'author' => 'User' . $i, 'text' => 'Msg ' . $i]);
    }
    $state = $store->read($tmpDir);
    $assert(count($state['messages']) === PublicChatStore::MAX_MESSAGES, 'max 200 messages retention enforced');
    $aiNow = time();
    $store->appendMessage($tmpDir, [
        'type' => 'user',
        'author' => 'a',
        'text' => 'primeira',
        'last_ai_reply_at' => $aiNow,
    ]);
    $aiScheduled = false;
    $store->appendMessage(
        $tmpDir,
        ['type' => 'user', 'author' => 'b', 'text' => 'segunda', 'last_ai_reply_at' => $aiNow],
        null,
        static function (array &$entry, array $state, int $now) use (&$aiScheduled): void {
            $last = (int)($state['last_ai_reply_at'] ?? 0);
            if ($last > 0 && ($now - $last) < 15) {
                unset($entry['last_ai_reply_at']);

                return;
            }
            $aiScheduled = true;
        }
    );
    $assert($aiScheduled === false, 'AI host cooldown decided under the append lock');

    $accounts = new \App\Service\PublicChat\ChatAccountStore();
    $revoke = $accounts->register($tmpDir, 'revoke@example.com', 'senhaSegura123', 'RevokeUser');
    $assert($revoke['ok'] === true && $revoke['token'] !== '', 'Account can be registered for revocation test');
    $accounts->revokeToken($tmpDir, (string)$revoke['token']);
    $assert($accounts->findByToken($tmpDir, (string)$revoke['token']) === null, 'Revoked token no longer authenticates');

    $assert(\App\Service\PublicChat\ChatAccountStore::levelForCount(19) === 'Fã', 'Accounts below 20 messages are not VIP');
    $assert(\App\Service\PublicChat\ChatAccountStore::levelForCount(20) === 'VIP', '20 messages upgrade a chat account to VIP');
    $assert(\App\Service\PublicChat\ChatAccountStore::levelForCount(100) === 'Embaixador', '100 messages upgrade to Embaixador');
    $assert($store->reserveHiddenCommand($tmpDir, 'vip-account', 30) === true, 'First hidden command is allowed');
    $assert($store->reserveHiddenCommand($tmpDir, 'vip-account', 30) === false, 'Hidden command respects the cooldown');
    $assert($store->reserveHiddenCommand($tmpDir, 'other-account', 30) === true, 'Cooldown is per account');

    $pw = $accounts->register($tmpDir, 'password@example.com', 'senhaAtual123', 'PwUser');
    $assert($pw['ok'] === true && $pw['token'] !== '', 'Password test account registered');
    $wrong = $accounts->changePassword($tmpDir, (string)$pw['token'], 'errada', 'novaSenha123');
    $assert($wrong['ok'] === false && str_contains((string)$wrong['error'], 'atual'), 'Wrong current password is rejected');
    $short = $accounts->changePassword($tmpDir, (string)$pw['token'], 'senhaAtual123', '123');
    $assert($short['ok'] === false, 'Short new password is rejected');
    $shortNick = $accounts->changeNickname($tmpDir, (string)$pw['token'], 'X');
    $assert($shortNick['ok'] === false, 'Short display name is rejected');
    $duplicateNick = $accounts->changeNickname($tmpDir, (string)$pw['token'], 'RevokeUser');
    $assert($duplicateNick['ok'] === false, 'Duplicate display name is rejected');
    $newNick = $accounts->changeNickname($tmpDir, (string)$pw['token'], 'PwUser Renamed');
    $assert($newNick['ok'] === true && $newNick['user']['nickname'] === 'PwUser Renamed', 'Display name can be changed');

    $changed = $accounts->changePassword($tmpDir, (string)$pw['token'], 'senhaAtual123', 'novaSenha456');
    $assert($changed['ok'] === true, 'Password can be changed with the current password');
    $assert($accounts->login($tmpDir, 'password@example.com', 'senhaAtual123')['ok'] === false, 'Old password no longer logs in');
    $assert($accounts->login($tmpDir, 'password@example.com', 'novaSenha456')['ok'] === true, 'New password logs in');

    $store->markAiNews($tmpDir, 'https://example.com/news', 'agencia_brasil');
    $newsState = $store->read($tmpDir);
    $assert((int)($newsState['last_ai_news_at'] ?? 0) > 0, 'AI news timestamp is stored');
    $assert(($newsState['last_ai_news_url'] ?? '') === 'https://example.com/news', 'AI news URL is stored');
    $assert(($newsState['last_ai_news_source'] ?? '') === 'agencia_brasil', 'AI news source is stored');

    $store->touchClient($tmpDir, PublicChatStore::hashIp('9.9.9.9'));
    $touchOnce = (string)file_get_contents($tmpDir . '/mcast-public-chat.json');
    $store->touchClient($tmpDir, PublicChatStore::hashIp('9.9.9.9'));
    $touchTwice = (string)file_get_contents($tmpDir . '/mcast-public-chat.json');
    $assert($touchOnce === $touchTwice, 'touchClient throttles repeated writes');

} finally {
    foreach (glob($tmpDir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @unlink($tmpDir . '/.mcast-public-chat.lock');
    @rmdir($tmpDir);
}

echo "PASS: {$pass} assertions (PublicChatStore + RequestModerationService + ChatAiService).\n";
