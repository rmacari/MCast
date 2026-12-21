<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Entity\SongHistory;
use App\Entity\Station;
use App\Entity\StationMedia;
use App\Entity\StationQueue;
use App\Exception\PublicChatGuardException;
use App\Entity\Repository\StationRequestRepository;
use App\Entity\StationPlaylist;
use App\Entity\StationRequest;
use Doctrine\ORM\EntityManagerInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\AiAnnouncers\InterventionService;
use App\Service\AiAnnouncers\ExternalContentService;
use App\Service\AiAnnouncers\NewsService;
use App\Service\AiAnnouncers\ScheduleResolver;
use App\Service\AiAnnouncers\Store as AiAnnouncersStore;
use App\Service\PublicChat\ChatAccountStore;
use App\Service\PublicChat\ChatAiService;
use App\Service\PublicChat\PublicChatStore;
use App\Service\Mail;
use App\Service\StationWebsite\SiteStore;
use App\Service\Requests\PublicRequestPolicy;
use App\Utilities\Time;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Http\Message\ResponseInterface;

/** Public & Operator API endpoints for the MCast station Live Chat. */
final class PublicChatAction
{
    public function __construct(
        private readonly AiAnnouncersStore $aiStore,
        private readonly EntityManagerInterface $em,
        private readonly StationRequestRepository $requestRepo,
        private readonly PublicRequestPolicy $publicRequestPolicy,
        private readonly InterventionService $interventions,
        private readonly Mail $mail,
        private readonly SiteStore $siteStore,
        private readonly PublicChatStore $chatStore = new PublicChatStore(),
        private readonly ChatAiService $chatAi = new ChatAiService(),
        private readonly ChatAccountStore $accountStore = new ChatAccountStore(),
    ) {
    }

    public function publicGetAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $cfg = $station->backend_config;
        if (!$cfg->public_chat_enabled) {
            return $response->withJson([
                'enabled' => false,
                'open' => false,
                'reopens_at' => '',
                'reopens_at_iso' => '',
                'online_count' => 0,
                'slowmode_seconds' => $cfg->public_chat_slowmode_seconds,
                'pinned' => null,
                'messages' => [],
            ]);
        }

        $ip = $request->getSettings()->getIp($request);
        $ipHash = PublicChatStore::hashIp($ip);
        $dir = $station->getRadioConfigDir();
        $activeClients = $this->chatStore->touchClient($dir, $ipHash);
        $state = $this->chatStore->read($dir);

        $tz = $station->getTimezoneObject();
        $schedule = $this->chatAi->isChatOpenNow($cfg, $tz);
        $sinceId = max(0, (int)($request->getQueryParam('since_id', 0)));

        $now = time();
        $messagesOut = [];
        $activeIds = [];
        foreach ($state['messages'] as $msg) {
            $publishAt = (int)($msg['publish_at'] ?? $msg['created_at'] ?? 0);
            if ($publishAt > $now) {
                continue;
            }
            $msgId = (int)($msg['id'] ?? 0);
            if ($msgId > 0) {
                $activeIds[] = $msgId;
            }
            $recentlyPublished = $publishAt > (int)($msg['created_at'] ?? 0) && ($now - $publishAt) <= 45;
            if ($msgId <= $sinceId && !$recentlyPublished) {
                continue;
            }
            $mType = (string)($msg['type'] ?? '');
            if (in_array($mType, ['ai', 'ai_host', 'ai_broadcast'], true) && empty($msg['avatar_url'])) {
                if (!isset($aiAvatarMap)) {
                    $aiAvatarMap = [];
                    $aiCfg = $this->aiStore->read($dir);
                    foreach (($aiCfg['announcers'] ?? []) as $annRow) {
                        $aName = mb_strtolower(trim((string)($annRow['name'] ?? '')));
                        $aUrl = trim((string)($annRow['avatar_url'] ?? ''));
                        if ('' !== $aName && '' !== $aUrl) {
                            $aiAvatarMap[$aName] = $aUrl;
                        }
                    }
                }
                $authorKey = mb_strtolower(trim((string)($msg['author'] ?? '')));
                if (isset($aiAvatarMap[$authorKey])) {
                    $msg['avatar_url'] = $aiAvatarMap[$authorKey];
                }
            } elseif ('user' === $mType) {
                if (!isset($userAvatarMap)) {
                    $userAvatarMap = [];
                    $reqOrigin = $this->resolveRequestOrigin($request);
                    $uFile = rtrim($dir, '/') . '/mcast-chat-users.json';
                    if (is_file($uFile)) {
                        $uData = json_decode((string)@file_get_contents($uFile), true);
                        foreach (($uData['users'] ?? []) as $uRow) {
                            if (!is_array($uRow)) {
                                continue;
                            }
                            $uNick = mb_strtolower(trim((string)($uRow['nickname'] ?? '')));
                            if ('' === $uNick) {
                                continue;
                            }
                            $uHasCustom = !empty($uRow['avatar_file']) && is_file((string)$uRow['avatar_file']);
                            $uUrl = $this->resolveAccountAvatarUrl($station, [
                                'id' => (string)($uRow['id'] ?? ''),
                                'has_custom_avatar' => $uHasCustom,
                                'avatar_updated_at' => (int)($uRow['avatar_updated_at'] ?? 0),
                                'email' => (string)($uRow['email'] ?? ''),
                            ], $reqOrigin);
                            if (null !== $uUrl) {
                                $userAvatarMap[$uNick] = $uUrl;
                            }
                        }
                    }
                }
                $authorKey = mb_strtolower(trim((string)($msg['author'] ?? '')));
                if (isset($userAvatarMap[$authorKey])) {
                    $msg['avatar_url'] = $userAvatarMap[$authorKey];
                }
            }
            $chatToken = trim($request->getHeaderLine('X-Chat-Token'));
            $viewerAcct = '' !== $chatToken ? $this->accountStore->findByToken($station->getRadioConfigDir(), $chatToken) : null;
            $viewerAcctKey = is_array($viewerAcct) && !empty($viewerAcct['id']) ? 'acct:' . (string)$viewerAcct['id'] : '';
            $messagesOut[] = PublicChatStore::serializePublicMessage($msg, $ipHash, $viewerAcctKey);
        }

        $npListeners = (int)($station->nowplaying?->listeners?->current ?? 0);
        $muteInfo = $this->chatStore->isMuted($state, $ipHash);

        return $response
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->withJson([
            'enabled' => true,
            'open' => $schedule['open'],
            'reopens_at' => $schedule['reopens_at'],
            'reopens_at_iso' => (string)($schedule['reopens_at_iso'] ?? ''),
            'reopens_at_iso' => (string)($schedule['reopens_at_iso'] ?? ''),
            'online_count' => max($npListeners, $activeClients, 1),
            'slowmode_seconds' => $cfg->public_chat_slowmode_seconds,
            'muted' => null !== $muteInfo,
            'account_button_label' => trim((string)$cfg->public_chat_account_button_label) ?: 'Acessar Conta',
            'ws_channel' => 'station:' . $station->short_name . ':chat',
            'pinned' => $state['pinned'] ?? null,
            'active_ids' => $activeIds,
            'messages' => $messagesOut,
        ]);
    }

    public function publicVoiceAudioAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $voice_id = (string)($params['voice_id'] ?? '');
        $station = $request->getStation();
        if (!$station->backend_config->public_chat_enabled) {
            return $response->withStatus(404);
        }
        $file = $this->chatStore->findVoiceFileById($station->getRadioConfigDir(), $voice_id);
        if (null === $file || !is_file($file)) {
            return $response->withStatus(404);
        }
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'wav' => 'audio/wav',
            'ogg', 'opus' => 'audio/ogg',
            'm4a', 'aac' => 'audio/mp4',
            default => 'audio/mpeg',
        };
        $stream = @fopen($file, 'rb');
        if (false === $stream) {
            return $response->withStatus(404);
        }
        return $response
            ->withHeader('Content-Type', $mime)
            ->withHeader('Cache-Control', 'public, max-age=3600')
            ->withHeader('Accept-Ranges', 'bytes')
            ->withBody(new \GuzzleHttp\Psr7\Stream($stream));
    }

    public function publicPostAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $cfg = $station->backend_config;
        if (!$cfg->public_chat_enabled) {
            return $response->withStatus(403)->withJson(['error' => 'O chat ao vivo está desativado nesta estação.']);
        }

        $tz = $station->getTimezoneObject();
        $schedule = $this->chatAi->isChatOpenNow($cfg, $tz);
        if (!$schedule['open']) {
            $msg = '' !== $schedule['reopens_at']
                ? "O chat está em pausa agora e reabre às {$schedule['reopens_at']}."
                : 'O chat está em pausa neste horário.';
            return $response->withStatus(403)->withJson(['error' => $msg]);
        }

        $ip = $request->getSettings()->getIp($request);
        $ipHash = PublicChatStore::hashIp($ip);
        $dir = $station->getRadioConfigDir();
        $state = $this->chatStore->read($dir);

        $mute = $this->chatStore->isMuted($state, $ipHash);
        if (null !== $mute) {
            return $response->withStatus(403)->withJson([
                'error' => 'Você foi silenciado temporariamente pela moderação da rádio.',
            ]);
        }
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $account = '' !== $token ? $this->accountStore->findByToken($dir, $token) : null;
        if (null === $account) {
            return $response->withStatus(401)->withJson([
                'error' => 'Crie uma conta ou entre para enviar mensagens no chat.',
                'code' => 'account_required',
            ]);
        }
        if ((bool)$station->backend_config->public_chat_require_email_verification && empty($account['email_verified'])) {
            return $response->withStatus(403)->withJson([
                'error' => 'Confirme seu e-mail antes de enviar mensagens no chat.',
                'code' => 'email_not_verified',
            ]);
        }

        $body = (array)$request->getParsedBody();
        $rawText = trim((string)preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', (string)($body['text'] ?? '')));

        $hiddenCommandResponse = $this->handleHiddenCommand(
            $station,
            $cfg,
            $account,
            $rawText,
            $ipHash,
            $dir,
            $response
        );
        if (null !== $hiddenCommandResponse) {
            return $hiddenCommandResponse;
        }

        $slowmode = max(0, (int)$cfg->public_chat_slowmode_seconds);
        if (null !== $account && $slowmode > 2) {
            $slowmode = 2;
        }
        if ($slowmode > 0 && '' !== $ipHash) {
            $now = time();
            foreach (array_reverse($state['messages']) as $prev) {
                if (($prev['ip_hash'] ?? '') === $ipHash && 'user' === ($prev['type'] ?? '')) {
                    $wait = $slowmode - ($now - (int)($prev['created_at'] ?? 0));
                    if ($wait > 0) {
                        return $response->withStatus(429)->withJson([
                            'error' => "Aguarde {$wait}s para enviar outra mensagem.",
                            'retry_after' => $wait,
                        ]);
                    }
                    break;
                }
            }
        }

        $rawAuthor = null !== $account ? (string)$account['nickname'] : trim((string)($body['author'] ?? ''));

        if (null === $account && '' !== $rawAuthor && $this->accountStore->isNicknameReservedByOther($dir, $rawAuthor)) {
            return $response->withStatus(422)->withJson([
                'error' => 'Este apelido está reservado por um ouvinte cadastrado. Escolha outro ou entre na sua conta.',
            ]);
        }

        $aiData = $this->aiStore->read($dir);
        $autoFilter = !isset($aiData['automation']['request_filter_auto_enabled']) || (bool)$aiData['automation']['request_filter_auto_enabled'];
        $blockedTerms = is_array($aiData['automation']['request_blocked_terms'] ?? null)
            ? array_values(array_filter(array_map('strval', $aiData['automation']['request_blocked_terms'])))
            : [];
        $deepseekKey = (string)($aiData['keys']['deepseek'] ?? '');

        $mod = $this->chatAi->moderateIncoming(
            $rawAuthor,
            $rawText,
            $blockedTerms,
            $autoFilter,
            $cfg->public_chat_ai_moderation_enabled,
            $deepseekKey,
            null !== $account ? 300 : 220,
        );
        if (!$mod['ok']) {
            return $response->withStatus(422)->withJson([
                'error' => $mod['notice'],
                'reason' => $mod['reason'],
            ]);
        }

        $now = time();
        $cooldown = max(15, (int)$cfg->public_chat_ai_host_cooldown_seconds);
        $hostMeta = $this->resolveActiveHostContext($station, $aiData, $tz);
        $aiMode = $cfg->public_chat_ai_host_mode;
        $mentionOk = 'mentions' !== $aiMode
            || $this->chatMentionsHost((string)$mod['text'], (string)($hostMeta['announcer_name'] ?? ''));
        $chanceOk = random_int(1, 100) <= $cfg->public_chat_ai_host_chance_pct;
        $canScheduleAiReply = $cfg->public_chat_ai_host_enabled
            && '' !== trim($deepseekKey)
            && $mentionOk
            && $chanceOk
            && ($now - (int)($state['last_ai_reply_at'] ?? 0)) >= $cooldown;

        $newsEnabled = $cfg->public_chat_ai_host_news_enabled;
        $newsCooldown = max(15, (int)$cfg->public_chat_ai_host_news_cooldown_minutes) * 60;
        $lastNewsAt = (int)($state['last_ai_news_at'] ?? 0);
        $newsRequested = 1 === preg_match('/not[ií]cia|manchete|novidade|aconteceu|jornal|informa[cç][aã]o/iu', (string)$mod['text']);
        $newsDue = $newsEnabled && ($newsRequested || ($now - $lastNewsAt) >= $newsCooldown);
        $weatherRequested = 1 === preg_match('/(previs[aã]o|como (?:est[áa]|ta|t[áa]|vai (?:estar|ser|ficar)) o tempo|que tempo (?:faz|est[áa]|ta|t[áa]|vai fazer)|clima|temperatura|vai chover|est[áa] chovendo|chuva hoje|sol hoje)/iu', (string)$mod['text']);
        $weatherConfig = is_array($aiData['content_sources']['weather'] ?? null) ? $aiData['content_sources']['weather'] : [];
        $newsConfig = is_array($aiData['content_sources']['news'] ?? null) ? $aiData['content_sources']['news'] : [];
        $lastNewsSource = (string)($state['last_ai_news_source'] ?? '');
        $usedNewsUrls = [];
        $lastChatNewsUrl = trim((string)($state['last_ai_news_url'] ?? ''));
        if ('' !== $lastChatNewsUrl) {
            $usedNewsUrls[] = $lastChatNewsUrl;
        }
        $onAirUsedUrlMap = is_array($aiData['runtime']['used_content_urls'] ?? null) ? $aiData['runtime']['used_content_urls'] : [];
        $newsCutoff = time() - (168 * 3600);
        foreach ($onAirUsedUrlMap as $usedUrl => $usedAt) {
            if ((int)$usedAt >= $newsCutoff && is_string($usedUrl) && '' !== $usedUrl) {
                $usedNewsUrls[] = $usedUrl;
            }
        }
        $usedNewsUrls = array_values(array_unique($usedNewsUrls));
        $usedNewsFingerprints = [];
        $newsDedupe = !isset($newsConfig['topic_dedupe_enabled']) || (bool)$newsConfig['topic_dedupe_enabled'];
        if ($newsDedupe) {
            $noRepeatHours = max(1, min(168, (int)($newsConfig['no_repeat_hours'] ?? 24)));
            $fpCutoff = time() - ($noRepeatHours * 3600);
            foreach ((array)($aiData['runtime']['used_news_fingerprints'] ?? []) as $fp => $ts) {
                if ((int)$ts >= $fpCutoff && is_string($fp) && '' !== $fp) {
                    $usedNewsFingerprints[] = $fp;
                }
            }
        }

        $aiReplyScheduled = false;

        $replyTo = null;
        $replyToType = null;
        $replyToId = trim((string)($body['reply_to_id'] ?? ''));
        if ('' !== $replyToId) {
            foreach ((array)($state['messages'] ?? []) as $origMsg) {
                if (is_array($origMsg) && (string)($origMsg['id'] ?? '') === $replyToId) {
                    $replyToType = (string)($origMsg['type'] ?? 'user');
                    $replyTo = [
                        'id' => $replyToId,
                        'author' => (string)($origMsg['author'] ?? 'Ouvinte'),
                        'text' => mb_substr((string)($origMsg['text'] ?? ''), 0, 120, 'UTF-8'),
                    ];
                    break;
                }
            }
        }

        // Prevent AI host from hijacking listener-to-listener conversations
        // (e.g., replying to another human or greeting another listener by name).
        if ($canScheduleAiReply) {
            $msgTextCheck = mb_substr((string)($mod['text'] ?? ''), 0, 300, 'UTF-8');
            $norm = static function (string $s): string {
                $s = mb_strtolower($s, 'UTF-8');
                $s = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $s) ?? $s;
                return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
            };
            $normText = $norm($msgTextCheck);
            $hostNameNorm = $norm((string)($hostMeta['announcer_name'] ?? ''));
            $mentionsAiOrRadio = ('' !== $hostNameNorm && str_contains(' ' . $normText . ' ', ' ' . $hostNameNorm . ' '))
                || (bool)preg_match('/\b(r[áa]dio|livre\s*95|locutor|locutora|dj\s*ia|toca\b|pede\b|pedir\b|previs[ãa]o|tempo\b|tr[âa]nsito|not[íi]cia)\b/iu', $msgTextCheck);

            if (!$mentionsAiOrRadio) {
                // 1) Explicit reply to another human listener -> AI stays out.
                if (null !== $replyTo && 'user' === $replyToType) {
                    $canScheduleAiReply = false;
                } else {
                    // 2) Message directly addresses another recent human listener by name -> AI stays out.
                    $selfAuthorNorm = $norm(null !== $account ? (string)$account['nickname'] : (string)($mod['author'] ?? ''));
                    $otherUsers = [];
                    foreach (array_slice((array)($state['messages'] ?? []), -50) as $recentM) {
                        if (!is_array($recentM) || 'user' !== (string)($recentM['type'] ?? 'user')) {
                            continue;
                        }
                        $uNorm = $norm((string)($recentM['author'] ?? ''));
                        if (mb_strlen($uNorm, 'UTF-8') >= 3 && $uNorm !== $selfAuthorNorm && $uNorm !== $hostNameNorm) {
                            $otherUsers[$uNorm] = true;
                        }
                    }
                    $padded = ' ' . $normText . ' ';
                    foreach (array_keys($otherUsers) as $uNorm) {
                        if (str_contains($padded, ' ' . $uNorm . ' ')) {
                            $canScheduleAiReply = false;
                            break;
                        }
                    }
                }
            }
        }

        try {
            $saved = $this->chatStore->appendMessage(
                $dir,
                array_filter([
                    'type' => 'user',
                    'author' => null !== $account ? (string)$account['nickname'] : $mod['author'],
                    'text' => mb_substr((string)($mod['text'] ?? ''), 0, 300, 'UTF-8'),
                    'color' => null !== $account ? (string)$account['color'] : null,
                    'verified' => null !== $account,
                    'emoji' => null !== $account ? (string)$account['emoji'] : null,
                    'level' => null !== $account ? (string)$account['level'] : null,
                    'avatar_url' => null !== $account ? ($this->resolveAccountAvatarUrl($station, $account, $this->resolveRequestOrigin($request))) : null,
                    'reply_to' => $replyTo,
                    'ip_hash' => $ipHash,
                    'ip_masked' => PublicChatStore::maskIp($ip),
                    'created_at' => $now,
                    'last_ai_reply_at' => $canScheduleAiReply ? $now : null,
                ], static fn(mixed $v): bool => null !== $v),
                function (array $freshState, int $freshNow) use ($ipHash, $slowmode, $account): ?array {
                    // Re-check inside the write lock; two concurrent POSTs could both
                    // pass the pre-append validation above.
                    if (null !== $this->chatStore->isMuted($freshState, $ipHash)) {
                        return [
                            'status' => 403,
                            'body' => ['error' => 'Você foi silenciado temporariamente pela moderação da rádio.'],
                        ];
                    }

                    $effectiveSlowmode = $slowmode;
                    if (null !== $account && $effectiveSlowmode > 2) {
                        $effectiveSlowmode = 2;
                    }

                    if ($effectiveSlowmode > 0 && '' !== $ipHash) {
                        foreach (array_reverse($freshState['messages'] ?? []) as $prev) {
                            if (($prev['ip_hash'] ?? '') === $ipHash && 'user' === ($prev['type'] ?? '')) {
                                $wait = $effectiveSlowmode - ($freshNow - (int)($prev['created_at'] ?? 0));
                                if ($wait > 0) {
                                    return [
                                        'status' => 429,
                                        'body' => [
                                            'error' => "Aguarde {$wait}s para enviar outra mensagem.",
                                            'retry_after' => $wait,
                                        ],
                                    ];
                                }
                                break;
                            }
                        }
                    }

                    return null;
                },
                function (array &$entry, array $freshState, int $freshNow) use ($cfg, &$aiReplyScheduled): void {
                    if (!isset($entry['last_ai_reply_at'])) {
                        return;
                    }

                    $cooldown = max(15, (int)$cfg->public_chat_ai_host_cooldown_seconds);
                    $lastReply = (int)($freshState['last_ai_reply_at'] ?? 0);

                    if ($lastReply > 0 && ($freshNow - $lastReply) < $cooldown) {
                        unset($entry['last_ai_reply_at']);

                        return;
                    }

                    $aiReplyScheduled = true;
                }
            );
        } catch (PublicChatGuardException $e) {
            return $response->withJson($e->payload['body'], $e->payload['status']);
        }
        if (null !== $account) {
            $account = $this->accountStore->incrementMessageCount($dir, (string)$account['id']) ?? $account;
        }
        $this->publishChatWs($station, 'message_added', ['message' => PublicChatStore::serializePublicMessage($saved)]);

        $canScheduleAiReply = $aiReplyScheduled;

        if ($canScheduleAiReply) {
            $recentCtx = [];
            foreach (array_slice($state['messages'], -5) as $m) {
                $recentCtx[] = [
                    'type' => (string)($m['type'] ?? 'user'),
                    'author' => (string)($m['author'] ?? ''),
                    'text' => (string)($m['text'] ?? ''),
                ];
            }
            $chatAi = $this->chatAi;
            $chatStore = $this->chatStore;
            $em = $this->em;
            $authorForAi = null !== $account ? (string)$account['nickname'] : $mod['author'];
            $textForAi = mb_substr((string)($mod['text'] ?? ''), 0, 300, 'UTF-8');
            $stationForBg = $station;
            $ipForBg = $ip;
            $ipHashForBg = $ipHash;
            $selfRef = $this;
            register_shutdown_function(static function () use (
                $chatAi,
                $chatStore,
                $em,
                $dir,
                $deepseekKey,
                $hostMeta,
                $originalTrack,
                $aiMode,
                $newsDue,
                $newsRequested,
                $newsConfig,
                $usedNewsUrls,
                $weatherRequested,
                $weatherConfig,
                $usedNewsFingerprints,
                $lastNewsSource,
                $recentCtx,
                $authorForAi,
                $textForAi,
                $stationForBg,
                $ipForBg,
                $ipHashForBg,
                $selfRef
            ): void {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                $startedAt = microtime(true);
                $currentTrackNow = $selfRef->resolveCurrentTrackNow($stationForBg, $em);
                $recentTracks = $selfRef->resolveRecentTracks($stationForBg, $em, 3);
                $trackChanged = '' !== $originalTrack && '' !== $currentTrackNow && $originalTrack !== $currentTrackNow;
                $trafficRequested = (bool)preg_match('/\b(tr[âa]nsito|tr[áa]fego|congestionamento|engarrafamento|rodovia|acidente)\b/iu', $textForAi);
                $weatherItem = null;
                $trafficItem = null;
                if ($weatherRequested || $trafficRequested) {
                    $aiCfgFull = (new \App\Service\AiAnnouncers\Store())->read($stationForBg->getRadioConfigDir());
                    $trafficConfig = is_array($aiCfgFull['content_sources']['traffic'] ?? null) ? $aiCfgFull['content_sources']['traffic'] : [];
                    $geoTarget = $selfRef->resolveChatGeoTarget($textForAi, $ipForBg, $stationForBg, $em, $weatherConfig, $trafficConfig);
                    $extSvc = new ExternalContentService();
                    if ($weatherRequested) {
                        try {
                            $wCfg = $weatherConfig;
                            if (null !== $geoTarget) {
                                $wCfg['city'] = $geoTarget['city'];
                                $wCfg['latitude'] = $geoTarget['lat'];
                                $wCfg['longitude'] = $geoTarget['lon'];
                            }
                            $fetchedWeather = $extSvc->fetchWeather($stationForBg->getRadioConfigDir(), $wCfg);
                            if (is_array($fetchedWeather)) {
                                $weatherItem = [
                                    'city' => (string)($fetchedWeather['city'] ?? ''),
                                    'temperature_c' => $fetchedWeather['temperature_c'] ?? null,
                                    'symbol' => (string)($fetchedWeather['symbol'] ?? ''),
                                    'tomorrow_min_c' => $fetchedWeather['tomorrow_min_c'] ?? null,
                                    'tomorrow_max_c' => $fetchedWeather['tomorrow_max_c'] ?? null,
                                    'tomorrow_symbol' => (string)($fetchedWeather['tomorrow_symbol'] ?? ''),
                                    'source_name' => (string)($fetchedWeather['source_name'] ?? ''),
                                ];
                            }
                        } catch (\Throwable) {
                            $weatherItem = null;
                        }
                    }
                    if ($trafficRequested && ($trafficConfig['provider'] ?? '') === 'tomtom' && trim((string)($trafficConfig['api_key'] ?? '')) !== '') {
                        try {
                            $tCfg = $trafficConfig;
                            if (null !== $geoTarget) {
                                $tCfg['city'] = $geoTarget['city'];
                                $tCfg['latitude'] = $geoTarget['lat'];
                                $tCfg['longitude'] = $geoTarget['lon'];
                            } else {
                                $tCfg['city'] = trim((string)($tCfg['city'] ?? '')) ?: (string)($weatherConfig['city'] ?? '');
                                $tCfg['latitude'] = (float)(($tCfg['latitude'] ?? 0) ?: ($weatherConfig['latitude'] ?? 0));
                                $tCfg['longitude'] = (float)(($tCfg['longitude'] ?? 0) ?: ($weatherConfig['longitude'] ?? 0));
                            }
                            $fetchedTraffic = $extSvc->fetchTraffic($tCfg, $stationForBg->getRadioConfigDir(), $weatherConfig);
                            if (is_array($fetchedTraffic) && '' !== trim((string)($fetchedTraffic['text'] ?? ''))) {
                                $trafficItem = [
                                    'text' => (string)$fetchedTraffic['text'],
                                    'source_name' => (string)($fetchedTraffic['source_name'] ?? 'TomTom Traffic'),
                                ];
                            }
                        } catch (\Throwable) {
                            $trafficItem = null;
                        }
                    }
                }
                $newsItem = null;
                if ($newsDue) {
                    try {
                        $fetched = (new NewsService())->fetchForBroadcast(
                            $stationForBg->getRadioConfigDir(),
                            $newsConfig,
                            $usedNewsUrls,
                            $lastNewsSource,
                            $usedNewsFingerprints
                        );
                        if (is_array($fetched)) {
                            $newsItem = [
                                'text' => (string)($fetched['text'] ?? ''),
                                'source_name' => (string)($fetched['source_name'] ?? ''),
                                'source_url' => (string)($fetched['source_url'] ?? ''),
                                'source_key' => (string)($fetched['source_key'] ?? ''),
                                'fingerprint' => (string)($fetched['fingerprint'] ?? ''),
                            ];
                        }
                    } catch (\Throwable) {
                        $newsItem = null;
                    }
                }
                $reqResult = $selfRef->tryFulfillChatSongRequest($stationForBg, $em, $authorForAi, $textForAi, $ipForBg, $ipHashForBg, $deepseekKey);
                $reply = $chatAi->generateHostReply([
                    'announcer_name' => $hostMeta['announcer_name'],
                    'announcer_style' => $hostMeta['announcer_style'],
                    'language' => $hostMeta['language'],
                    'station_name' => $hostMeta['station_name'],
                    'program_name' => $hostMeta['program_name'],
                    'local_time' => $hostMeta['local_time'] ?? '',
                    'shift_end_time' => $hostMeta['shift_end_time'] ?? '',
                    'minutes_until_end' => $hostMeta['minutes_until_end'] ?? null,
                    'current_track' => '' !== $currentTrackNow ? $currentTrackNow : $originalTrack,
                    'track_changed' => $trackChanged,
                    'previous_track' => $trackChanged ? $originalTrack : '',
                    'recent_tracks' => $recentTracks,
                    'recent_messages' => $recentCtx,
                    'trigger_author' => $authorForAi,
                    'trigger_text' => $textForAi,
                    'request_result' => $reqResult,
                    'mode' => $aiMode,
                    'news_item' => $newsItem,
                    'news_requested' => $newsRequested,
                    'weather_requested' => $weatherRequested,
                    'weather_item' => $weatherItem,
                    'traffic_requested' => $trafficRequested,
                    'traffic_item' => $trafficItem,
                ], $deepseekKey);
                if (null !== $reply && '' !== $reply) {
                    if ($newsRequested && is_array($newsItem)) {
                        $reply = $selfRef->ensureNewsInReply($reply, $newsItem);
                    }
                    // Natural human-like reading & typing delay (5-10s total) after fastcgi_finish_request().
                    $targetDelay = min(10.0, 4.5 + (mb_strlen($reply, 'UTF-8') / 35.0) + (random_int(0, 20) / 10.0));
                    $remainingUs = (int)round(max(0.0, $targetDelay - (microtime(true) - $startedAt)) * 1_000_000);
                    if ($remainingUs > 0) {
                        usleep($remainingUs);
                    }
                    $aiSaved = $chatStore->appendMessage($dir, array_filter([
                        'type' => 'ai_host',
                        'author' => $hostMeta['announcer_name'],
                        'badge' => $hostMeta['badge'],
                        'color' => '#ff5a1f',
                        'avatar_url' => (string)($hostMeta['avatar_url'] ?? ''),
                        'text' => $reply,
                    ], static fn(mixed $v): bool => '' !== $v));
                    $selfRef->publishChatWs($stationForBg, 'message_added', ['message' => PublicChatStore::serializePublicMessage($aiSaved)]);
                    if (is_array($newsItem)) {
                        $selfRef->markNewsUsedEverywhere(
                            $stationForBg->getRadioConfigDir(),
                            (string)($newsItem['source_url'] ?? ''),
                            (string)($newsItem['source_key'] ?? ''),
                            (string)($newsItem['fingerprint'] ?? '')
                        );
                    }
                }
            });
        }

        $chatToken = trim($request->getHeaderLine('X-Chat-Token'));
        $viewerAcct = '' !== $chatToken ? $this->accountStore->findByToken($station->getRadioConfigDir(), $chatToken) : null;
        $viewerAcctKey = is_array($viewerAcct) && !empty($viewerAcct['id']) ? 'acct:' . (string)$viewerAcct['id'] : '';

        return $response->withJson([
            'ok' => true,
            'message' => PublicChatStore::serializePublicMessage($saved, $ipHash, $viewerAcctKey),
        ]);
    }

    public function publicReactAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        if (!$station->backend_config->public_chat_enabled) {
            return $response->withStatus(403)->withJson(['error' => 'Chat desativado.']);
        }
        $body = (array)$request->getParsedBody();
        $emoji = trim((string)($body['emoji'] ?? ''));
        $msgId = (int)($params['message_id'] ?? 0);
        $dir = $station->getRadioConfigDir();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $account = '' !== $token ? $this->accountStore->findByToken($dir, $token) : null;
        if (null === $account) {
            return $response->withStatus(401)->withJson([
                'error' => 'Crie uma conta ou entre para reagir no chat.',
                'code' => 'account_required',
            ]);
        }
        if ((bool)$station->backend_config->public_chat_require_email_verification && empty($account['email_verified'])) {
            return $response->withStatus(403)->withJson([
                'error' => 'Confirme seu e-mail antes de reagir no chat.',
                'code' => 'email_not_verified',
            ]);
        }
        $ipHash = PublicChatStore::hashIp($request->getSettings()->getIp($request));
        $actorKey = !empty($account['id']) ? ('acct:' . (string)$account['id']) : $ipHash;

        $updated = $this->chatStore->toggleReaction($station->getRadioConfigDir(), $msgId, $emoji, $actorKey);
        if (null === $updated) {
            return $response->withStatus(400)->withJson(['error' => 'Mensagem ou reação inválida.']);
        }
        return $response->withJson(['ok' => true, 'message' => $updated]);
    }

    public function adminGetAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $cfg = $station->backend_config;
        $dir = $station->getRadioConfigDir();
        $state = $this->chatStore->read($dir);
        $schedule = $this->chatAi->isChatOpenNow($cfg, $station->getTimezoneObject());
        $npListeners = (int)($station->nowplaying?->listeners?->current ?? 0);
        $activeClients = count($state['active_clients'] ?? []);

        $activeIds = [];
        $now = time();
        foreach ($state['messages'] ?? [] as $adminMsg) {
            $publishAt = (int)($adminMsg['publish_at'] ?? $adminMsg['created_at'] ?? 0);
            $msgId = (int)($adminMsg['id'] ?? 0);
            if ($msgId > 0 && $publishAt <= $now) {
                $activeIds[] = $msgId;
            }
        }

        $messagesOut = array_map(
            static fn(array $m): array => PublicChatStore::serializeAdminMessage($m),
            $state['messages'] ?? []
        );

        return $response->withJson([
            'enabled' => $cfg->public_chat_enabled,
            'open' => $schedule['open'],
            'reopens_at' => $schedule['reopens_at'],
            'ai_moderation_enabled' => $cfg->public_chat_ai_moderation_enabled,
            'ai_host_enabled' => $cfg->public_chat_ai_host_enabled,
            'slowmode_seconds' => $cfg->public_chat_slowmode_seconds,
            'online_count' => max($npListeners, $activeClients, 1),
            'pinned' => $state['pinned'] ?? null,
            'active_ids' => $activeIds,
            'messages' => $messagesOut,
            'mutes' => array_values($state['mutes'] ?? []),
        ]);
    }

    public function adminReplyAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $text = trim((string)preg_replace('/\s+/u', ' ', trim((string)($body['text'] ?? ''))));
        if ('' === $text) {
            return $response->withStatus(400)->withJson(['error' => 'Digite uma mensagem.']);
        }
        if (mb_strlen($text, 'UTF-8') > 220) {
            $text = mb_substr($text, 0, 220, 'UTF-8');
        }
        $msg = $this->chatStore->appendMessage($station->getRadioConfigDir(), [
            'type' => 'dj',
            'author' => $station->name,
            'badge' => $station->name,
            'color' => '#ff5a1f',
            'text' => $text,
        ]);
        $this->publishChatWs($station, 'message_added', ['message' => PublicChatStore::serializePublicMessage($msg)]);
        return $response->withJson(['ok' => true, 'message' => PublicChatStore::serializeAdminMessage($msg)]);
    }

    public function adminPinAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $text = trim((string)($body['text'] ?? ''));
        $pinned = $this->chatStore->setPinned($station->getRadioConfigDir(), $text, $station->name);
        $this->publishChatWs($station, 'pin_updated', ['pinned' => $pinned]);
        return $response->withJson(['ok' => true, 'pinned' => $pinned]);
    }

    public function adminDeleteAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        $msgId = (int)($params['message_id'] ?? 0);
        $deleted = $this->chatStore->deleteMessage($station->getRadioConfigDir(), $msgId);
        if ($deleted) {
            $this->publishChatWs($station, 'message_deleted', ['id' => $msgId]);
        }
        return $response->withJson(['ok' => $deleted]);
    }

    public function adminClearAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $this->chatStore->clearMessages($station->getRadioConfigDir());
        $this->publishChatWs($station, 'chat_cleared', []);
        return $response->withJson(['ok' => true]);
    }

    public function adminMuteAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $ipHash = trim((string)($body['ip_hash'] ?? ''));
        $ipMasked = trim((string)($body['ip_masked'] ?? ''));
        $duration = max(0, (int)($body['duration_seconds'] ?? 3600));
        $reason = trim((string)($body['reason'] ?? ''));
        if ('' === $ipHash) {
            return $response->withStatus(400)->withJson(['error' => 'IP inválido para silenciar.']);
        }
        $mute = $this->chatStore->muteIp($station->getRadioConfigDir(), $ipHash, $ipMasked, $duration, $reason);
        return $response->withJson(['ok' => true, 'mute' => $mute]);
    }

    public function adminUnmuteAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        $removed = $this->chatStore->unmuteIp($station->getRadioConfigDir(), (string)($params['ip_hash'] ?? ''));
        return $response->withJson(['ok' => $removed]);
    }

    public function adminQueueOnAirAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $station = $request->getStation();
        $queued = $this->chatStore->queueMessageForOnAir($station->getRadioConfigDir(), (int)($params['message_id'] ?? 0));
        if (null === $queued) {
            return $response->withStatus(404)->withJson(['error' => 'Mensagem não encontrada.']);
        }
        return $response->withJson(['ok' => true, 'message' => PublicChatStore::serializeAdminMessage($queued)]);
    }

    private function markNewsUsedEverywhere(string $directory, string $url, string $source, string $fingerprint = ''): void
    {
        $this->chatStore->markAiNews($directory, $url, $source);

        $runtime = $this->aiStore->read($directory)['runtime'] ?? [];
        $usedMap = is_array($runtime['used_content_urls'] ?? null) ? $runtime['used_content_urls'] : [];
        $cutoff = time() - (168 * 3600);
        $usedMap = array_filter($usedMap, static fn(mixed $ts): bool => (int)$ts >= $cutoff);
        $normalized = \App\Service\AiAnnouncers\NewsService::normalizeUrl($url);
        if ('' !== $normalized) {
            $usedMap[$normalized] = time();
        }
        if ('' !== $url) {
            $usedMap[$url] = time();
        }
        $patch = [
            'used_content_urls' => $usedMap,
            'last_news_source' => $source,
        ];
        if ('' !== $fingerprint) {
            $fpMap = is_array($runtime['used_news_fingerprints'] ?? null) ? $runtime['used_news_fingerprints'] : [];
            $fpMap = array_filter($fpMap, static fn(mixed $ts): bool => (int)$ts >= $cutoff);
            $fpMap[$fingerprint] = time();
            $patch['used_news_fingerprints'] = $fpMap;
        }
        $this->aiStore->updateRuntime($directory, $patch);
    }

    private function resolveCurrentTrackNow(Station $station, \Doctrine\ORM\EntityManagerInterface $em): string
    {
        $row = $em->getRepository(SongHistory::class)->findOneBy(
            ['station' => $station],
            ['id' => 'DESC']
        );
        if (!$row instanceof SongHistory) {
            return '';
        }
        return trim(((string)$row->title) . ' - ' . ((string)$row->artist), ' -');
    }

    /**
     * @return list<string>
     */
    private function resolveRecentTracks(Station $station, \Doctrine\ORM\EntityManagerInterface $em, int $limit = 3): array
    {
        $rows = $em->getRepository(SongHistory::class)->findBy(
            ['station' => $station],
            ['id' => 'DESC'],
            max(1, $limit)
        );
        $out = [];
        foreach ($rows as $row) {
            if (!$row instanceof SongHistory) {
                continue;
            }
            $track = trim(((string)$row->title) . ' - ' . ((string)$row->artist), ' -');
            if ('' !== $track) {
                $out[] = $track;
            }
        }
        return $out;
    }

    private function ensureWeatherInReply(string $reply, array $weatherItem): string
    {
        $temp = $weatherItem['temperature_c'] ?? null;
        if (!is_numeric($temp)) {
            return $reply;
        }
        $city = trim((string)($weatherItem['city'] ?? ''));
        $symbol = strtolower(trim((string)($weatherItem['symbol'] ?? '')));
        $condition = match (true) {
            str_contains($symbol, 'heavyrainandthunder') => 'chuva forte com trovoadas',
            str_contains($symbol, 'rainandthunder') => 'chuva com trovoadas',
            str_contains($symbol, 'heavyrain') => 'chuva forte',
            str_contains($symbol, 'lightrain') => 'chuva fraca',
            str_contains($symbol, 'rain') => 'chuva',
            str_contains($symbol, 'heavysnow') => 'neve forte',
            str_contains($symbol, 'lightsnow') => 'neve fraca',
            str_contains($symbol, 'snow') => 'neve',
            str_contains($symbol, 'sleet') => 'chuva congelada',
            str_contains($symbol, 'fog') => 'neblina',
            str_contains($symbol, 'partlycloudy') => 'sol entre nuvens',
            str_contains($symbol, 'cloudy') => 'nublado',
            str_contains($symbol, 'clearsky') || str_contains($symbol, 'fair') => 'céu limpo',
            default => $symbol !== '' ? $symbol : 'condição não informada',
        };

        $replyLower = mb_strtolower($reply, 'UTF-8');
        $tempOk = str_contains($replyLower, (string)(int)round((float)$temp));
        $conditionOk = false;
        foreach (['chuva', 'sol', 'nublado', 'neve', 'neblina', 'trovoada', 'limpo', 'nuvens'] as $word) {
            if (str_contains($condition, $word) && str_contains($replyLower, $word)) {
                $conditionOk = true;
                break;
            }
        }
        if ($tempOk && $conditionOk) {
            return $reply;
        }

        $place = '' !== $city ? $city : 'aqui';
        return 'Sobre o tempo: em ' . $place . ', agora faz ' . rtrim(rtrim((string)round((float)$temp, 1), '0'), '.') . ' °C e ' . $condition . '.';
    }

    private function ensureNewsInReply(string $reply, array $newsItem): string
    {
        $summary = trim((string)($newsItem['text'] ?? ''));
        if ('' === $summary) {
            return $reply;
        }
        $summary = trim((string)preg_split('/\.\s*Contexto:/u', $summary)[0]);
        $summary = mb_substr($summary, 0, 180, 'UTF-8');
        $replyLower = mb_strtolower($reply, 'UTF-8');

        $tokens = preg_split('/\W+/u', mb_strtolower($summary, 'UTF-8')) ?: [];
        $hits = 0;
        foreach ($tokens as $token) {
            if (mb_strlen($token, 'UTF-8') >= 4 && str_contains($replyLower, $token)) {
                $hits++;
            }
        }
        if ($hits >= 2) {
            return $reply;
        }

        $combined = rtrim($reply, " \t\n\r.,!?;:") . '. ' . $summary;
        return mb_substr($combined, 0, 300, 'UTF-8');
    }

    private function chatMentionsHost(string $text, string $hostName): bool
    {
        $haystack = mb_strtolower($text, 'UTF-8');
        $name = mb_strtolower(trim($hostName), 'UTF-8');
        if ('' !== $name && str_contains($haystack, $name)) {
            return true;
        }
        if (str_contains($haystack, '@locutor') || str_contains($haystack, '@locutora')) {
            return true;
        }
        return 1 === preg_match('/\b(locutor|locutora|dj)\b/u', $haystack);
    }

    private function resolveActiveHostContext(Station $station, array $aiData, DateTimeZone $tz): array
    {
        $now = new DateTimeImmutable('now', $tz);
        $curDay = (int)$now->format('N');
        $curHhmm = ((int)$now->format('H') * 100) + (int)$now->format('i');
        $activePrograms = [];
        foreach ($station->playlists as $pl) {
            if (!$pl->is_enabled || 'program' !== $pl->category || !is_array($pl->program_config)) {
                continue;
            }
            if ('recorded' === ($pl->program_config['mode'] ?? null)) {
                continue;
            }
            foreach ($pl->schedule_items as $sched) {
                $days = $sched->days;
                if ([] !== $days && !in_array($curDay, $days, true)) {
                    continue;
                }
                $sStart = $sched->start_time;
                $sEnd = $sched->end_time;
                $inWindow = ($sStart <= $sEnd) ? ($curHhmm >= $sStart && $curHhmm < $sEnd) : ($curHhmm >= $sStart || $curHhmm < $sEnd);
                if ($inWindow) {
                    $activePrograms[] = ['id' => (int)$pl->id, 'name' => (string)$pl->name, 'is_enabled' => true];
                    break;
                }
            }
        }

        $resolved = ScheduleResolver::resolve(
            $tz->getName(),
            $now,
            $activePrograms,
            $aiData['schedules'] ?? [],
            $aiData['program_assignments'] ?? [],
            $aiData['announcers'] ?? []
        );

        $ann = is_array($resolved['announcer'] ?? null) ? $resolved['announcer'] : null;
        $customName = trim($station->backend_config->public_chat_ai_host_name);
        $annName = '' !== $customName
            ? $customName
            : (trim((string)($ann['name'] ?? '')) ?: 'Locutor IA');
        $progName = trim((string)($resolved['program']['name'] ?? ($activePrograms[0]['name'] ?? '')));
        $curSong = $station->current_song;
        $track = (null !== $curSong)
            ? trim(((string)($curSong->title ?? '')) . ' - ' . ((string)($curSong->artist ?? '')), ' -')
            : '';

        $tzNow = new \DateTimeImmutable('now', $station->getTimezoneObject());
        $localTime = $tzNow->format('H:i');
        $shiftEndTime = '';
        $minsUntilEnd = null;
        $endInt = (int)($resolved['schedule']['end_time'] ?? $resolved['program']['end_time'] ?? 0);
        if ($endInt > 0) {
            $eh = intdiv($endInt, 100);
            $em = $endInt % 100;
            $shiftEndTime = sprintf('%02d:%02d', $eh, $em);
            $nowMin = ((int)$tzNow->format('H')) * 60 + (int)$tzNow->format('i');
            $endMin = $eh * 60 + $em;
            if ($endMin <= $nowMin) {
                $endMin += 1440;
            }
            $diff = $endMin - $nowMin;
            if ($diff >= 0 && $diff <= 720) {
                $minsUntilEnd = $diff;
            }
        }

        return [
            'announcer_name' => $annName,
            'avatar_url' => trim((string)($ann['avatar_url'] ?? '')),
            'badge' => '' !== $progName ? ($station->name . ' · ' . $progName) : ($station->name . ' · Locutor IA'),
            'announcer_style' => (string)($ann['style'] ?? ''),
            'language' => (string)($ann['language'] ?? 'pt-BR'),
            'station_name' => (string)$station->name,
            'program_name' => $progName,
            'current_track' => $track,
            'local_time' => $localTime,
            'shift_end_time' => $shiftEndTime,
            'minutes_until_end' => $minsUntilEnd,
        ];
    }

    public function publicAuthRegisterAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = $station->getRadioConfigDir();
        $body = (array)$request->getParsedBody();
        $rawNick = trim((string)($body['nickname'] ?? ''));

        $aiData = $this->aiStore->read($dir);
        $autoFilter = !isset($aiData['automation']['request_filter_auto_enabled']) || (bool)$aiData['automation']['request_filter_auto_enabled'];
        $blockedTerms = is_array($aiData['automation']['request_blocked_terms'] ?? null)
            ? array_values(array_filter(array_map('strval', $aiData['automation']['request_blocked_terms'])))
            : [];
        $nameMod = (new \App\Service\AiAnnouncers\RequestModerationService())->validateName($rawNick, $blockedTerms, $autoFilter);
        if (!$nameMod['ok']) {
            return $response->withStatus(422)->withJson(['error' => 'Este apelido não é permitido pela moderação da rádio.']);
        }

        $requireVerify = (bool)$station->backend_config->public_chat_require_email_verification;
        $verifyBaseUrl = '';
        if ($requireVerify) {
            if (!$this->mail->isEnabled()) {
                return $response->withStatus(503)->withJson([
                    'error' => 'A verificação de e-mail está ativa nesta rádio, mas o envio de e-mail (SMTP) não está configurado.',
                ]);
            }
            $siteCfg = $this->siteStore->readConfig($station);
            $verifyBaseUrl = rtrim(trim((string)($siteCfg['hosting']['public_url'] ?? '')), '/');
            if ('' === $verifyBaseUrl) {
                $verifyBaseUrl = rtrim(trim((string)($request->getSettings()->base_url ?? '')), '/');
                if ('' !== $verifyBaseUrl && !str_contains($verifyBaseUrl, '://')) {
                    $verifyBaseUrl = 'https://' . ltrim($verifyBaseUrl, '/');
                }
            }
            if ('' === $verifyBaseUrl) {
                return $response->withStatus(503)->withJson([
                    'error' => 'Configure a URL pública do site ou a Base URL do sistema para usar a verificação de e-mail.',
                ]);
            }
        }

        $res = $this->accountStore->register(
            $dir,
            (string)($body['email'] ?? ''),
            (string)($body['password'] ?? ''),
            (string)($nameMod['name'] ?? $rawNick),
            $requireVerify
        );
        if (!$res['ok']) {
            return $response->withStatus(422)->withJson(['error' => $res['error']]);
        }

        if ($requireVerify && !empty($res['user']['id'])) {
            $ver = $this->accountStore->createEmailVerificationToken($dir, (string)$res['user']['id']);
            if (is_array($ver) && '' !== ($ver['token'] ?? '')) {
                $verifyLink = $verifyBaseUrl . '/api/station/' . $station->id . '/chat/auth/verify-email?token=' . urlencode($ver['token']);
                try {
                    $msg = $this->mail->createMessage();
                    $msg->to($ver['email']);
                    $msg->subject('Confirme seu e-mail no chat — ' . $station->name);
                    $msg->text("Olá, {$ver['nickname']}!\n\nClique no link abaixo para confirmar seu e-mail e liberar o envio de mensagens e reações no chat:\n{$verifyLink}\n\nEste link expira em 24 horas.");
                    $this->mail->send($msg);
                } catch (\Throwable) {
                }
            }
        }

        return $response->withJson([
            'ok' => true,
            'token' => $res['token'],
            'user' => $res['user'],
            'email_verification_required' => $requireVerify,
            'colors' => ChatAccountStore::ALLOWED_COLORS,
            'emojis' => ChatAccountStore::ALLOWED_EMOJIS,
        ]);
    }

    public function publicAuthVerifyEmailAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = $station->getRadioConfigDir();
        $token = trim((string)($request->getQueryParams()['token'] ?? $request->getParsedBody()['token'] ?? ''));
        $res = $this->accountStore->verifyEmailByToken($dir, $token);
        if (!($res['ok'] ?? false)) {
            if ('GET' === $request->getMethod()) {
                return $response->withStatus(400)->write('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><body style="font-family:system-ui;padding:24px"><h2>Link inválido ou expirado</h2><p>Solicite um novo e-mail de confirmação no chat da rádio.</p></body></html>');
            }
            return $response->withStatus(400)->withJson(['ok' => false, 'error' => $res['error'] ?? 'Token inválido.']);
        }
        if ('GET' === $request->getMethod()) {
            return $response->write('<!doctype html><html lang="pt-BR"><meta charset="utf-8"><body style="font-family:system-ui;padding:24px"><h2>E-mail confirmado com sucesso!</h2><p>Você já pode voltar ao chat da rádio para enviar mensagens e reagir.</p></body></html>');
        }
        return $response->withJson(['ok' => true, 'user' => $res['user']]);
    }

    public function publicAuthResendVerificationAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = $station->getRadioConfigDir();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $account = '' !== $token ? $this->accountStore->findByToken($dir, $token) : null;
        if (null === $account) {
            return $response->withStatus(401)->withJson(['error' => 'Faça login para reenviar a confirmação.']);
        }
        if (!empty($account['email_verified'])) {
            return $response->withJson(['ok' => true, 'message' => 'Seu e-mail já está confirmado.']);
        }
        if (!$this->mail->isEnabled()) {
            return $response->withStatus(503)->withJson(['error' => 'O envio de e-mail não está configurado nesta rádio.']);
        }
        $siteCfg = $this->siteStore->readConfig($station);
        $verifyBaseUrl = rtrim(trim((string)($siteCfg['hosting']['public_url'] ?? '')), '/');
        if ('' === $verifyBaseUrl) {
            $verifyBaseUrl = rtrim(trim((string)($request->getSettings()->base_url ?? '')), '/');
            if ('' !== $verifyBaseUrl && !str_contains($verifyBaseUrl, '://')) {
                $verifyBaseUrl = 'https://' . ltrim($verifyBaseUrl, '/');
            }
        }
        if ('' === $verifyBaseUrl) {
            return $response->withStatus(503)->withJson(['error' => 'Configure a URL pública do site ou a Base URL do sistema para usar a verificação de e-mail.']);
        }
        $ver = $this->accountStore->createEmailVerificationToken($dir, (string)$account['id']);
        if (!is_array($ver) || '' === ($ver['token'] ?? '')) {
            return $response->withStatus(400)->withJson(['error' => 'Não foi possível gerar novo link de confirmação.']);
        }
        $verifyLink = $verifyBaseUrl . '/api/station/' . $station->id . '/chat/auth/verify-email?token=' . urlencode($ver['token']);
        $msg = $this->mail->createMessage();
        $msg->to($ver['email']);
        $msg->subject('Confirme seu e-mail no chat — ' . $station->name);
        $msg->text("Olá, {$ver['nickname']}!\n\nClique no link abaixo para confirmar seu e-mail:\n{$verifyLink}\n\nEste link expira em 24 horas.");
        $this->mail->send($msg);
        return $response->withJson(['ok' => true, 'message' => 'Novo e-mail de confirmação enviado.']);
    }

    public function publicAuthForgotAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $email = trim((string)($body['email'] ?? ''));

        $generic = $response->withJson([
            'ok' => true,
            'message' => 'Se este e-mail estiver cadastrado, enviaremos um link para redefinir a senha.',
        ]);

        if ('' === $email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $generic;
        }
        if (!$this->mail->isEnabled()) {
            return $response->withStatus(503)->withJson(['error' => 'O envio de e-mail não está configurado nesta rádio.']);
        }

        $dir = $station->getRadioConfigDir();
        $reset = $this->accountStore->createPasswordReset($dir, $email);
        if (!($reset['ok'] ?? false)) {
            return $generic;
        }

        try {
            $siteConfig = $this->siteStore->readConfig($station);
            $publicUrl = trim((string)($siteConfig['hosting']['public_url'] ?? ''));
            if ('' === $publicUrl) {
                $sysBase = trim((string)($request->getSettings()->base_url ?? ''));
                if ('' === $sysBase) {
                    return $response->withStatus(503)->withJson(['error' => 'Configure a URL pública do site ou a Base URL do sistema para usar a recuperação de senha.']);
                }
                if (!preg_match('#^https?://#i', $sysBase)) {
                    $sysBase = 'https://' . $sysBase;
                }
                $publicUrl = rtrim($sysBase, '/') . '/public/' . $station->id . '/site';
            }
            $publicUrl = rtrim($publicUrl, '/');
            $resetUrl = (str_ends_with($publicUrl, '/chat') ? $publicUrl : $publicUrl . '/chat')
                . '/?reset_token=' . urlencode((string)$reset['token']);

            $message = $this->mail->createMessage();
            $message->to((string)$reset['email']);
            $message->subject('Redefinir senha — ' . $station->name);
            $message->text(
                "Olá" . (($reset['nickname'] ?? '') !== '' ? ', ' . $reset['nickname'] : '') . "!

"
                . "Recebemos um pedido para redefinir a senha da sua conta no chat da {$station->name}.

"
                . "Abra este link para criar uma nova senha (válido por 1 hora):
{$resetUrl}

"
                . "Se você não fez esse pedido, ignore esta mensagem.
"
            );
            $this->mail->send($message);
        } catch (\Throwable $e) {
            error_log('MCast chat password reset email failed: ' . $e->getMessage());
            return $response->withStatus(503)->withJson(['error' => 'Não foi possível enviar o e-mail agora. Tente novamente em instantes.']);
        }

        return $generic;
    }

    public function publicAuthResetAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $token = trim((string)($body['token'] ?? ''));
        $password = (string)($body['password'] ?? '');

        $result = $this->accountStore->resetPassword($station->getRadioConfigDir(), $token, $password);
        if (!($result['ok'] ?? false)) {
            return $response->withStatus(422)->withJson([
                'error' => (string)($result['error'] ?? 'Não foi possível redefinir a senha.'),
            ]);
        }

        return $response->withJson([
            'ok' => true,
            'message' => 'Senha alterada com sucesso. Entre com a nova senha.',
        ]);
    }

    public function publicAuthLoginAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $res = $this->accountStore->login(
            $station->getRadioConfigDir(),
            (string)($body['email'] ?? ''),
            (string)($body['password'] ?? '')
        );
        if (!$res['ok']) {
            return $response->withStatus(401)->withJson(['error' => $res['error']]);
        }
        return $response->withJson([
            'ok' => true,
            'token' => $res['token'],
            'user' => $res['user'],
            'colors' => ChatAccountStore::ALLOWED_COLORS,
            'emojis' => ChatAccountStore::ALLOWED_EMOJIS,
        ]);
    }

    public function publicAuthEmailAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $body = (array)$request->getParsedBody();
        $res = $this->accountStore->changeEmail(
            $station->getRadioConfigDir(),
            $token,
            (string)($body['email'] ?? ''),
            (string)($body['current_password'] ?? '')
        );
        if (!$res['ok']) {
            return $response->withStatus(422)->withJson(['error' => $res['error']]);
        }
        return $response->withJson(['ok' => true, 'user' => $res['user']]);
    }

    public function publicAuthLogoutAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        if ('' !== $token) {
            $this->accountStore->revokeToken($station->getRadioConfigDir(), $token);
        }

        return $response->withJson(['ok' => true]);
    }

    public function publicAuthNicknameAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = $station->getRadioConfigDir();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $body = (array)$request->getParsedBody();
        $rawNick = trim((string)($body['nickname'] ?? ''));

        $aiData = $this->aiStore->read($dir);
        $autoFilter = !isset($aiData['automation']['request_filter_auto_enabled']) || (bool)$aiData['automation']['request_filter_auto_enabled'];
        $blockedTerms = is_array($aiData['automation']['request_blocked_terms'] ?? null)
            ? array_values(array_filter(array_map('strval', $aiData['automation']['request_blocked_terms'])))
            : [];
        $nameMod = (new \App\Service\AiAnnouncers\RequestModerationService())->validateName($rawNick, $blockedTerms, $autoFilter);
        if (!$nameMod['ok']) {
            return $response->withStatus(422)->withJson(['error' => 'Este apelido não é permitido pela moderação da rádio.']);
        }

        $result = $this->accountStore->changeNickname(
            $dir,
            $token,
            (string)($nameMod['name'] ?? $rawNick)
        );

        if (!$result['ok']) {
            return $response->withStatus(422)->withJson(['error' => $result['error']]);
        }

        return $response->withJson(['ok' => true, 'user' => $result['user']]);
    }

    public function publicAuthPasswordAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $body = (array)$request->getParsedBody();

        $result = $this->accountStore->changePassword(
            $station->getRadioConfigDir(),
            $token,
            (string)($body['current_password'] ?? ''),
            (string)($body['new_password'] ?? '')
        );

        if (!$result['ok']) {
            return $response->withStatus(422)->withJson(['error' => $result['error']]);
        }

        return $response->withJson(['ok' => true]);
    }

    public function publicAuthMeAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $user = '' !== $token ? $this->accountStore->findByToken($station->getRadioConfigDir(), $token) : null;
        return $response->withJson([
            'user' => $user,
            'colors' => ChatAccountStore::ALLOWED_COLORS,
            'emojis' => ChatAccountStore::ALLOWED_EMOJIS,
        ]);
    }

    public function publicAuthProfileAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $body = (array)$request->getParsedBody();
        $user = $this->accountStore->updateProfile(
            $station->getRadioConfigDir(),
            $token,
            isset($body['color']) ? (string)$body['color'] : null,
            isset($body['emoji']) ? (string)$body['emoji'] : null
        );
        if (null === $user) {
            return $response->withStatus(401)->withJson(['error' => 'Sessão inválida. Faça login novamente.']);
        }
        $user['avatar_url'] = $this->resolveAccountAvatarUrl($station, $user, $this->resolveRequestOrigin($request));
        return $response->withJson(['ok' => true, 'user' => $user]);
    }

    public function publicAuthUploadAvatarAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $dir = $station->getRadioConfigDir();
        $account = '' !== $token ? $this->accountStore->findByToken($dir, $token) : null;
        if (null === $account) {
            return $response->withStatus(401)->withJson(['error' => 'Faça login para enviar uma foto.']);
        }
        $bin = null;
        $uploadedFiles = $request->getUploadedFiles();
        $uploaded = $uploadedFiles['avatar'] ?? null;
        if ($uploaded instanceof \Psr\Http\Message\UploadedFileInterface && UPLOAD_ERR_OK === $uploaded->getError()) {
            $stream = $uploaded->getStream();
            $stream->rewind();
            $bin = $stream->getContents();
        } else {
            $body = (array)$request->getParsedBody();
            $dataUrl = trim((string)($body['image_data'] ?? $body['data_url'] ?? ''));
            if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/i', $dataUrl, $m)) {
                $decoded = base64_decode($m[2], true);
                if (false !== $decoded) {
                    $bin = $decoded;
                }
            }
        }
        if (null === $bin || '' === $bin) {
            return $response->withStatus(422)->withJson(['error' => 'Envie uma imagem PNG, JPG ou WebP válida.']);
        }
        if (strlen($bin) > 4 * 1024 * 1024) {
            return $response->withStatus(422)->withJson(['error' => 'A imagem deve ter no máximo 4 MB.']);
        }
        $img = @imagecreatefromstring($bin);
        if (false === $img) {
            return $response->withStatus(422)->withJson(['error' => 'Não foi possível ler a imagem enviada.']);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $size = min($w, $h);
        $srcX = (int)floor(($w - $size) / 2);
        $srcY = (int)floor(($h - $size) / 2);
        $dst = imagecreatetruecolor(128, 128);
        imagecopyresampled($dst, $img, 0, 0, $srcX, $srcY, 128, 128, $size, $size);
        imagedestroy($img);

        $avatarDir = rtrim($dir, '/') . '/mcast-chat-avatars';
        if (!is_dir($avatarDir)) {
            @mkdir($avatarDir, 0770, true);
        }
        $target = $avatarDir . '/' . preg_replace('/[^a-f0-9]/', '', (string)$account['id']) . '.jpg';
        imagejpeg($dst, $target, 86);
        imagedestroy($dst);
        @chmod($target, 0600);

        $user = $this->accountStore->setCustomAvatar($dir, $token, $target, (string)$station->id);
        if (is_array($user)) {
            $user['avatar_url'] = $this->resolveAccountAvatarUrl($station, $user, $this->resolveRequestOrigin($request));
        }
        return $response->withJson(['ok' => true, 'user' => $user, 'avatar_url' => $user['avatar_url'] ?? null]);
    }

    public function publicAuthDeleteAvatarAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $token = trim($request->getHeaderLine('X-Chat-Token'));
        $user = $this->accountStore->setCustomAvatar($station->getRadioConfigDir(), $token, null, (string)$station->id);
        if (null === $user) {
            return $response->withStatus(401)->withJson(['error' => 'Sessão inválida.']);
        }
        return $response->withJson(['ok' => true, 'user' => $user]);
    }

    public function publicAvatarAction(ServerRequest $request, Response $response, array $params): ResponseInterface
    {
        $user_id = (string)($params['user_id'] ?? '');
        $station = $request->getStation();
        $dir = $station->getRadioConfigDir();
        $cacheCtrl = '' !== trim((string)($request->getQueryParams()['v'] ?? ''))
            ? 'public, max-age=86400'
            : 'no-cache, must-revalidate';
        $file = $this->accountStore->findAvatarFileByUserId($dir, $user_id);
        if (null !== $file && is_file($file)) {
            $stream = @fopen($file, 'rb');
            if (false !== $stream) {
                return $response
                    ->withHeader('Content-Type', 'image/jpeg')
                    ->withHeader('Cache-Control', $cacheCtrl)
                    ->withBody(new \GuzzleHttp\Psr7\Stream($stream));
            }
        }
        // Fallback: proxy Gravatar server-side without exposing email/MD5 hash in public JSON.
        $uRow = null;
        $uFile = rtrim($dir, '/') . '/mcast-chat-users.json';
        if (is_file($uFile)) {
            $uData = json_decode((string)@file_get_contents($uFile), true);
            $uRow = is_array($uData['users'][$user_id] ?? null) ? $uData['users'][$user_id] : null;
            $email = is_array($uRow) ? strtolower(trim((string)($uRow['email'] ?? ''))) : '';
            if ('' !== $email) {
                $gravUrl = 'https://www.gravatar.com/avatar/' . md5($email) . '?s=128&d=404';
                $ctx = stream_context_create(['http' => ['timeout' => 3, 'ignore_errors' => false]]);
                $bin = @file_get_contents($gravUrl, false, $ctx);
                if (is_string($bin) && '' !== $bin) {
                    $response->getBody()->write($bin);
                    return $response
                        ->withHeader('Content-Type', 'image/jpeg')
                        ->withHeader('Cache-Control', $cacheCtrl);
                }
            }
        }

        return $this->serveDefaultAvatarResponse($dir, $response);
    }

    public function publicDefaultAvatarAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        return $this->serveDefaultAvatarResponse($station->getRadioConfigDir(), $response);
    }

    public function adminUploadDefaultAvatarAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = rtrim($station->getRadioConfigDir(), '/');
        $body = (array)$request->getParsedBody();
        $dataUrl = trim((string)($body['image_data'] ?? ''));

        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,([A-Za-z0-9+\/=]+)$/', $dataUrl, $m)) {
            return $response->withStatus(422)->withJson(['error' => 'Formato inválido. Envie JPG, PNG ou WebP.']);
        }
        $ext = 'jpg' === $m[1] ? 'jpeg' : $m[1];
        $extFile = 'jpeg' === $ext ? 'jpg' : $ext;
        $bin = base64_decode($m[2], true);
        if (!is_string($bin) || '' === $bin) {
            return $response->withStatus(422)->withJson(['error' => 'Imagem inválida.']);
        }
        if (strlen($bin) > 2 * 1024 * 1024) {
            return $response->withStatus(422)->withJson(['error' => 'Imagem muito grande (máx. 2 MB).']);
        }
        $imgInfo = @getimagesizefromstring($bin);
        if (false === $imgInfo || !in_array($imgInfo[2] ?? 0, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return $response->withStatus(422)->withJson(['error' => 'O arquivo enviado não é uma imagem válida (JPG, PNG ou WebP).']);
        }

        foreach (['jpg', 'png', 'webp'] as $oldExt) {
            @unlink($dir . '/mcast-chat-default-avatar.' . $oldExt);
        }
        $target = $dir . '/mcast-chat-default-avatar.' . $extFile;
        if (false === @file_put_contents($target, $bin)) {
            return $response->withStatus(500)->withJson(['error' => 'Falha ao salvar imagem padrão.']);
        }
        return $response->withJson([
            'ok' => true,
            'has_custom' => true,
            'url' => '/api/station/' . $station->id . '/chat/default-avatar?v=' . time(),
        ]);
    }

    public function adminDeleteDefaultAvatarAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $dir = rtrim($station->getRadioConfigDir(), '/');
        foreach (['jpg', 'png', 'webp'] as $oldExt) {
            @unlink($dir . '/mcast-chat-default-avatar.' . $oldExt);
        }
        return $response->withJson([
            'ok' => true,
            'has_custom' => false,
            'url' => '/api/station/' . $station->id . '/chat/default-avatar?v=' . time(),
        ]);
    }

    private function serveDefaultAvatarResponse(string $dir, Response $response): ResponseInterface
    {
        $base = rtrim($dir, '/');
        $map = [
            'jpg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
        ];
        foreach ($map as $ext => $mime) {
            $path = $base . '/mcast-chat-default-avatar.' . $ext;
            if (is_file($path)) {
                $stream = @fopen($path, 'rb');
                if (false !== $stream) {
                    return $response
                        ->withHeader('Content-Type', $mime)
                        ->withHeader('X-Content-Type-Options', 'nosniff')
                        ->withHeader('Cache-Control', 'no-cache, must-revalidate')
                        ->withBody(new \GuzzleHttp\Psr7\Stream($stream));
                }
            }
        }

        // Default clean SVG thumb (Opção 3: Fone de Ouvido Rádio 95) so <img> never renders a broken icon.
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128">'
            . '<defs><linearGradient id="g3" x1="0" y1="0" x2="1" y2="1">'
            . '<stop offset="0%" stop-color="#ff5a1f"/>'
            . '<stop offset="100%" stop-color="#9a3412"/>'
            . '</linearGradient></defs>'
            . '<rect width="128" height="128" rx="64" fill="url(#g3)"/>'
            . '<path d="M36 68v-6a28 28 0 0 1 56 0v6" fill="none" stroke="#ffffff" stroke-width="8" stroke-linecap="round"/>'
            . '<rect x="28" y="64" width="16" height="28" rx="8" fill="#ffffff"/>'
            . '<rect x="84" y="64" width="16" height="28" rx="8" fill="#ffffff"/>'
            . '</svg>';

        $response->getBody()->write($svg);
        return $response
            ->withHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-cache, must-revalidate');
    }

    private function resolveAccountAvatarUrl(Station $station, array $account, ?string $origin = null): ?string
    {
        // Never expose a Gravatar hash (md5 of the e-mail) in public chat data; always proxy via /chat/avatar/{id}.
        $hasCustom = !empty($account['has_custom_avatar']);
        $hasGravatar = !empty($account['gravatar_url']) || !empty($account['email']);
        if ((!$hasCustom && !$hasGravatar) || empty($account['id'])) {
            return null;
        }
        $path = '/api/station/' . $station->id . '/chat/avatar/' . $account['id'];
        $ver = (int)($account['avatar_updated_at'] ?? 0);
        if ($ver <= 0 && preg_match('/[?&]v=(\d+)/', (string)($account['avatar_url'] ?? ''), $vm)) {
            $ver = (int)$vm[1];
        }
        if ($ver > 0) {
            $path .= '?v=' . $ver;
        }
        return null !== $origin && '' !== $origin ? rtrim($origin, '/') . $path : $path;
    }

    private function resolveRequestOrigin(ServerRequest $request): string
    {
        $uri = $request->getUri();
        $host = $uri->getHost();
        if ('' === $host) {
            return '';
        }
        $port = $uri->getPort();
        $portPart = (null !== $port && !in_array($port, [80, 443], true)) ? ':' . $port : '';
        return ($uri->getScheme() ?: 'https') . '://' . $host . $portPart;
    }

    public function tryFulfillChatSongRequest(
        Station $station,
        EntityManagerInterface $em,
        string $author,
        string $text,
        string $ip,
        string $ipHash,
        string $deepseekKey
    ): ?array {
        try {
            $detected = $this->chatAi->detectSongRequest($text, $deepseekKey);
            if (null === $detected) {
                return null;
            }
            if (!$station->enable_requests) {
                return ['status' => 'blocked', 'reason' => 'Os pedidos de música estão desativados nesta estação.'];
            }
            $query = trim((string)$detected['query']);
            $artist = trim((string)$detected['artist']);
            $dedicatee = trim((string)$detected['dedicatee']);
            $likeQ = '%' . mb_strtolower($query, 'UTF-8') . '%';

            $candidates = [];
            $artistClean = trim($artist);
            if ('' !== $artistClean && '' !== $query) {
                $likeA = '%' . mb_strtolower($artistClean, 'UTF-8') . '%';
                $bothQb = $em->createQueryBuilder()
                    ->select('sm')
                    ->from(StationMedia::class, 'sm')
                    ->where('sm.storage_location = :sl')
                    ->andWhere('LOWER(sm.title) LIKE :q')
                    ->andWhere('LOWER(sm.artist) LIKE :a')
                    ->setParameter('sl', $station->media_storage_location)
                    ->setParameter('q', $likeQ)
                    ->setParameter('a', $likeA)
                    ->setMaxResults(60);
                /** @var list<StationMedia> $candidates */
                $candidates = $bothQb->getQuery()->getResult();
            }

            if ([] === $candidates) {
                $qb = $em->createQueryBuilder()
                    ->select('sm')
                    ->from(StationMedia::class, 'sm')
                    ->where('sm.storage_location = :sl')
                    ->andWhere('(LOWER(sm.title) LIKE :q OR LOWER(sm.artist) LIKE :q)')
                    ->setParameter('sl', $station->media_storage_location)
                    ->setParameter('q', $likeQ)
                    ->setMaxResults(60);
                /** @var list<StationMedia> $candidates */
                $candidates = $qb->getQuery()->getResult();
            }

            // If the full phrase did not match (punctuation/extra words), retry with
            // significant title tokens instead of rejecting the request immediately.
            if ([] === $candidates && '' !== $query) {
                $tokens = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query, 'UTF-8')) ?: [];
                $tokens = array_values(array_filter(
                    $tokens,
                    static fn(string $t): bool => mb_strlen($t, 'UTF-8') >= 3
                        && !in_array($t, ['the', 'and', 'a', 'o', 'as', 'os', 'de', 'da', 'do', 'das', 'dos', 'e', 'em', 'para', 'por', 'com'], true)
                ));
                if ([] !== $tokens) {
                    $tokens = array_slice(array_values(array_unique($tokens)), 0, 5);
                    $tokenQb = $em->createQueryBuilder()
                        ->select('sm')
                        ->from(StationMedia::class, 'sm')
                        ->where('sm.storage_location = :sl')
                        ->setParameter('sl', $station->media_storage_location)
                        ->setMaxResults(60);
                    foreach ($tokens as $i => $token) {
                        $tokenQb->andWhere("(LOWER(sm.title) LIKE :t{$i} OR LOWER(sm.artist) LIKE :t{$i})")
                            ->setParameter('t' . $i, '%' . $token . '%');
                    }
                    /** @var list<StationMedia> $candidates */
                    $candidates = $tokenQb->getQuery()->getResult();
                }
            }

            // Artist is a ranking hint, never a hard filter: the detector may infer an
            // artist the listener did not type, which used to hide exact title matches.
            $queryNorm = mb_strtolower(trim($query), 'UTF-8');
            $artistNorm = mb_strtolower(trim($artist), 'UTF-8');
            usort($candidates, static function (StationMedia $a, StationMedia $b) use ($queryNorm, $artistNorm): int {
                $score = static function (StationMedia $m) use ($queryNorm, $artistNorm): int {
                    $title = mb_strtolower(trim((string)$m->title), 'UTF-8');
                    $artistValue = mb_strtolower(trim((string)$m->artist), 'UTF-8');
                    $artistMatch = '' !== $artistNorm && str_contains($artistValue, $artistNorm);
                    if ($title === $queryNorm && $artistMatch) {
                        return -2;
                    }
                    if ('' !== $queryNorm && str_contains($title, $queryNorm) && $artistMatch) {
                        return -1;
                    }
                    if ($title === $queryNorm) {
                        return 0;
                    }
                    if ('' !== $queryNorm && str_starts_with($title, $queryNorm)) {
                        return 1;
                    }
                    if ('' !== $queryNorm && str_contains($title, $queryNorm)) {
                        return 2;
                    }
                    if ('' !== $artistNorm && str_contains($artistValue, $artistNorm)) {
                        return 3;
                    }
                    return 4;
                };
                return $score($a) <=> $score($b);
            });

            $chosen = null;
            foreach ($candidates as $cand) {
                if ($cand->isRequestable()) {
                    $chosen = $cand;
                    break;
                }
            }
            if (null === $chosen) {
                (new \App\Service\SongFeedback\SongFeedbackStore())->recordZeroSearch(
                    $station->getRadioConfigDir(),
                    trim($artist !== '' && $artist !== $query ? ($artist . ' - ' . $query) : $query),
                    $ipHash
                );
                return ['status' => 'not_found', 'query' => $query];
            }

            if ($this->requestRepo->isTrackPending($chosen, $station)) {
                return ['status' => 'blocked', 'reason' => __('Esta música já foi pedida e vai tocar em breve.')];
            }

            if ($this->requestRepo->hasPlayedRecently($chosen, $station)) {
                return ['status' => 'blocked', 'reason' => __('Esta música ou artista tocou recentemente. Aguarde para pedir de novo.')];
            }

            if ('' !== $ip) {
                $thresholdSeconds = max(60, ((int)($station->request_delay ?? 5)) * 60);
                $nowUtc = Time::nowUtc();
                $latestRequest = $em->createQuery(
                    'SELECT sr FROM App\Entity\StationRequest sr WHERE sr.ip = :ip AND sr.timestamp >= :threshold ORDER BY sr.timestamp DESC'
                )->setParameter('ip', $ip)
                    ->setParameter('threshold', $nowUtc->subSeconds($thresholdSeconds))
                    ->setMaxResults(1)
                    ->getOneOrNullResult();

                if ($latestRequest instanceof StationRequest) {
                    $waitMinutes = max(1, (int)ceil(
                        ($latestRequest->timestamp->getTimestamp() + $thresholdSeconds - $nowUtc->getTimestamp()) / 60
                    ));

                    return ['status' => 'blocked', 'reason' => sprintf(__('Você pediu uma música há pouco. Aguarde %d minuto(s).'), $waitMinutes)];
                }
            }

            $policyViolation = $this->publicRequestPolicy->violation($station, $chosen, $em);
            if (null !== $policyViolation) {
                return ['status' => 'blocked', 'reason' => $policyViolation];
            }

            $sr = new StationRequest($station, $chosen, $ip ?: '127.0.0.1', false);
            $em->persist($sr);
            $em->flush();

            if ('' !== $ip) {
                $thresholdSeconds = max(60, ((int)($station->request_delay ?? 5)) * 60);
                $nowUtcCheck = Time::nowUtc();
                $recentCount = (int)$em->createQuery(
                    'SELECT COUNT(sr2.id) FROM App\Entity\StationRequest sr2 WHERE sr2.ip = :ip AND sr2.timestamp >= :threshold'
                )->setParameter('ip', $ip)
                    ->setParameter('threshold', $nowUtcCheck->subSeconds($thresholdSeconds))
                    ->getSingleScalarResult();

                if ($recentCount > 1) {
                    $em->remove($sr);
                    $em->flush();

                    return ['status' => 'blocked', 'reason' => __('Você pediu uma música há pouco. Aguarde para pedir de novo.')];
                }
            }

            if (null !== $sr->id) {
                $this->aiStore->saveRequestMeta($station->getRadioConfigDir(), (int)$sr->id, [
                    'announce_enabled' => true,
                    'requester_name' => $author,
                    'has_dedication' => '' !== $dedicatee,
                    'dedicatee_name' => $dedicatee,
                    'moderation_status' => 'approved',
                    'moderation_reason' => 'ok',
                    'idempotency_key' => 'chat-' . $sr->id . '-' . time(),
                    'created_at' => time(),
                ]);
            }

            return [
                'status' => 'queued',
                'title' => (string)$chosen->title,
                'artist' => (string)$chosen->artist,
                'dedicatee' => $dedicatee,
                'requester' => $author,
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    public function publishChatWs(Station $station, string $event, array $payload = []): void
    {
        try {
            (new \GuzzleHttp\Client(['timeout' => 1.5]))->post(
                'http://localhost:6025/api',
                [
                    'json' => [
                        'method' => 'publish',
                        'params' => [
                            'channel' => 'station:' . $station->short_name . ':chat',
                            'data' => [
                                'chat_event' => $event,
                                'payload' => $payload,
                                'ts' => time(),
                            ],
                        ],
                    ],
                ]
            );
        } catch (\Throwable) {
            // Silent fallback to HTTP polling if Centrifugo is unavailable.
        }
    }

    private function handleHiddenCommand(
        Station $station,
        \App\Entity\StationBackendConfiguration $cfg,
        ?array $account,
        string $text,
        string $ipHash,
        string $directory,
        Response $response
    ): ?ResponseInterface {
        if (!$cfg->public_chat_hidden_commands_enabled) {
            return null;
        }

        $command = trim($cfg->public_chat_hidden_command);
        if ('' === $command) {
            $command = 'furafila';
        }

        if (1 !== preg_match('#^/' . preg_quote($command, '#') . '(?:\s+(.*))?$#iu', $text, $matches)) {
            return null;
        }

        if (null === $account) {
            return $this->jsonError($response, 403, 'Este comando é exclusivo para ouvintes autenticados.');
        }

        $level = (string)($account['level'] ?? '');
        if (!in_array($level, ['VIP', 'Embaixador'], true)) {
            return $this->jsonError($response, 403, 'Este comando é exclusivo para ouvintes VIP ou Embaixador.');
        }

        $accountId = (string)($account['id'] ?? '');
        $cooldown = max(0, (int)$cfg->public_chat_hidden_command_cooldown_seconds);
        if (!$this->chatStore->reserveHiddenCommand($directory, $accountId, $cooldown)) {
            return $this->jsonError($response, 429, 'Aguarde antes de usar novamente este comando.');
        }

        $query = trim((string)($matches[1] ?? ''));
        $media = $this->findHiddenCommandMedia($station, $query);
        $successEmoji = $cfg->public_chat_hidden_command_emoji;
        $failureEmoji = $cfg->public_chat_hidden_command_failure_emoji;
        $hostMeta = $this->resolveActiveHostContext(
            $station,
            $this->aiStore->read($directory),
            $station->getTimezoneObject()
        );

        if (null === $media) {
            $this->chatStore->recordHiddenCommand($directory, $accountId, $query, 'not_found');
            $failureText = self::renderHiddenCommandText($cfg->public_chat_hidden_command_failure_text, null, $failureEmoji);
            $this->respondHiddenCommand(
                $directory,
                $cfg->public_chat_hidden_command_response_source,
                $cfg->public_chat_hidden_command_failure_mode,
                $failureEmoji,
                $failureText,
                $hostMeta
            );

            return $this->jsonSuccess($response, ['ok' => true, 'hidden' => true, 'reaction' => $failureEmoji, 'queued' => false]);
        }

        $queuedNow = $this->queueHiddenCommandMedia(
            $station,
            $media,
            (string)($account['nickname'] ?? 'Ouvinte'),
            (bool)$cfg->public_chat_hidden_command_announce_on_air,
            $ipHash
        );

        $this->chatStore->recordHiddenCommand(
            $directory,
            $accountId,
            $query,
            $queuedNow ? 'queued_now' : 'already_queued',
            (int)($media->id ?? 0),
            trim((string)$media->artist . ' - ' . (string)$media->title, ' -')
        );
        $successText = self::renderHiddenCommandText($cfg->public_chat_hidden_command_success_text, $media, $successEmoji);
        $this->respondHiddenCommand(
            $directory,
            $cfg->public_chat_hidden_command_response_source,
            $cfg->public_chat_hidden_command_success_mode,
            $successEmoji,
            $successText,
            $hostMeta
        );

        return $this->jsonSuccess($response, [
            'ok' => true,
            'hidden' => true,
            'reaction' => $successEmoji,
            'queued' => true,
            'media' => trim((string)$media->artist . ' - ' . (string)$media->title, ' -'),
        ]);
    }

    /**
     * Insert the media directly into the upcoming station queue, ahead of every
     * row not yet sent to AutoDJ. This is what makes the jump immediate instead
     * of waiting for the next full queue rebuild.
     */
    private function queueHiddenCommandMedia(
        Station $station,
        StationMedia $media,
        string $requesterName,
        bool $announceOnAir,
        string $ipHash
    ): bool {
        // Remove older pending requests for this track; the hidden command replaces them.
        $this->em->createQuery(
            'DELETE FROM App\Entity\StationRequest sr
             WHERE sr.station = :station AND sr.track = :track AND sr.played_at IS NULL'
        )
            ->setParameter('station', $station)
            ->setParameter('track', $media)
            ->execute();

        $firstCueRaw = $this->em->createQuery(
            'SELECT MIN(sq.timestamp_cued) FROM App\Entity\StationQueue sq
             WHERE sq.station = :station AND sq.is_played = 0 AND sq.sent_to_autodj = 0'
        )
            ->setParameter('station', $station)
            ->getSingleScalarResult();

        $firstCue = is_string($firstCueRaw) && '' !== $firstCueRaw
            ? new DateTimeImmutable($firstCueRaw)
            : Time::nowUtc();

        $alreadyQueued = (int)$this->em->createQuery(
            'SELECT COUNT(sq.id) FROM App\Entity\StationQueue sq
             WHERE sq.station = :station AND sq.media = :media AND sq.is_played = 0'
        )
            ->setParameter('station', $station)
            ->setParameter('media', $media)
            ->getSingleScalarResult();

        if ($alreadyQueued > 0) {
            $this->em->createQuery(
                'UPDATE App\Entity\StationQueue sq SET sq.timestamp_cued = :cue
                 WHERE sq.station = :station AND sq.media = :media AND sq.is_played = 0 AND sq.sent_to_autodj = 0'
            )
                ->setParameter('cue', $firstCue->modify('-1 second'))
                ->setParameter('station', $station)
                ->setParameter('media', $media)
                ->execute();

            return false;
        }

        $request = new StationRequest($station, $media, $ipHash, true);
        $this->em->persist($request);
        $this->em->flush();

        if (null !== $request->id) {
            $this->aiStore->saveRequestMeta($station->getRadioConfigDir(), (int)$request->id, [
                'announce_enabled' => $announceOnAir,
                'requester_name' => mb_substr($requesterName, 0, 60, 'UTF-8'),
                'has_dedication' => false,
                'dedicatee_name' => '',
                'moderation_status' => 'approved',
                'moderation_reason' => 'vip_hidden_command',
                'special_request' => true,
                'created_at' => time(),
            ]);
        }

        $row = StationQueue::fromRequest($request);
        $row->timestamp_cued = $firstCue->modify('-1 second');
        $row->updateVisibility();

        $this->em->persist($row);
        $this->em->flush();

        if ($announceOnAir) {
            $this->prepareHiddenRequestAnnouncement(
                $station,
                $media,
                $row,
                $request,
                $requesterName
            );
        }

        return true;
    }

    private function prepareHiddenRequestAnnouncement(
        Station $station,
        StationMedia $media,
        StationQueue $row,
        StationRequest $request,
        string $requesterName
    ): void {
        try {
            $prepared = $this->interventions->prepareForTrack(
                $station->getRadioConfigDir(),
                $station->getTimezoneObject()->getName(),
                [
                    'target_song_id' => (string)$media->song_id,
                    'target_queue_id' => (int)$row->id,
                    'request_id' => (int)$request->id,
                    'artist' => (string)$media->artist,
                    'title' => (string)$media->title,
                    'previous_artist' => '',
                    'previous_title' => '',
                    'intro_seconds' => null,
                    'is_live' => false,
                    'is_recorded_program' => false,
                    'is_auxiliary' => false,
                    'active_programs' => [],
                ],
                null,
                null,
                $station
            );

            if (
                null === $prepared
                || ($prepared['effective_mode'] ?? 'separated') === 'mixed_over_music'
            ) {
                return;
            }

            $aiRow = new StationQueue($station, $row);
            $aiRow->media = null;
            $aiRow->playlist = null;
            $aiRow->autodj_custom_uri = (string)$prepared['path'];
            $aiRow->duration = (float)$prepared['duration'];
            $aiRow->title = (string)$prepared['announcer_name'];
            $aiRow->artist = 'Pedido de Ouvinte VIP - ' . mb_substr($requesterName, 0, 40, 'UTF-8');
            $aiRow->force_hidden = false;
            $aiRow->is_visible = true;
            $aiRow->timestamp_cued = $row->timestamp_cued->modify('-1 second');

            $this->em->persist($aiRow);
            $this->em->flush();
        } catch (\Throwable) {
            // The requested song must still play even if the announcement fails.
        }
    }

    private function findHiddenCommandMedia(Station $station, string $query): ?StationMedia
    {
        $query = mb_substr(trim($query), 0, 120, 'UTF-8');
        if ('' === $query) {
            return null;
        }

        $tokens = array_values(array_filter(
            preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query, 'UTF-8')) ?: [],
            static fn(string $token): bool => mb_strlen($token, 'UTF-8') >= 2
        ));
        $tokens = array_slice(array_unique($tokens), 0, 8);
        if ([] === $tokens) {
            return null;
        }

        $qb = $this->em->createQueryBuilder()
            ->select('sm')
            ->from(StationMedia::class, 'sm')
            ->where('sm.storage_location = :storageLocation')
            ->andWhere('sm.is_jingle = 0')
            ->setParameter('storageLocation', $station->media_storage_location)
            ->setMaxResults(25);

        foreach ($tokens as $i => $token) {
            $qb->andWhere(
                "LOWER(CONCAT(COALESCE(sm.artist, ''), ' ', COALESCE(sm.title, ''))) LIKE :token{$i}"
            )->setParameter("token{$i}", '%' . $token . '%');
        }

        $rows = $qb->getQuery()->getResult();
        $best = null;
        $bestScore = -1;
        $queryNorm = mb_strtolower($query, 'UTF-8');

        foreach ($rows as $media) {
            if (!$media instanceof StationMedia) {
                continue;
            }

            $haystack = mb_strtolower((string)$media->artist . ' ' . (string)$media->title, 'UTF-8');
            $score = 0;
            foreach ($tokens as $token) {
                if (str_contains($haystack, $token)) {
                    $score++;
                }
            }
            if (str_contains(mb_strtolower((string)$media->title, 'UTF-8'), $queryNorm)) {
                $score += 4;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $media;
            }
        }

        $required = max(1, count($tokens) - 1);

        return $bestScore >= $required ? $best : null;
    }

    private function respondHiddenCommand(
        string $directory,
        string $source,
        string $mode,
        string $emoji,
        string $text,
        array $hostMeta
    ): void {
        $text = trim($text);
        if (!in_array($mode, ['emoji', 'text', 'both'], true) || '' === $text) {
            $mode = 'emoji';
        }

        $body = match ($mode) {
            'text' => $text,
            'both' => trim($emoji . ' ' . $text),
            default => $emoji,
        };

        $isAnnouncer = 'announcer' === $source;
        $this->chatStore->appendMessage($directory, [
            'type' => $isAnnouncer ? 'ai_host' : 'system',
            'author' => mb_substr(
                (string)($hostMeta['announcer_name'] ?? 'Locutor IA'),
                0,
                40,
                'UTF-8'
            ),
            'badge' => $isAnnouncer ? (string)($hostMeta['badge'] ?? 'Locutor IA') : null,
            'color' => $isAnnouncer ? '#ff5a1f' : null,
            'text' => mb_substr($body, 0, 300, 'UTF-8'),
            'created_at' => time(),
            'ip_hash' => '',
            'ip_masked' => '',
        ]);
    }

    private static function renderHiddenCommandText(string $template, ?StationMedia $media, string $emoji): string
    {
        $artist = null !== $media ? trim((string)$media->artist) : '';
        $title = null !== $media ? trim((string)$media->title) : '';
        $song = trim($artist . ' - ' . $title, ' -');

        return str_replace(
            ['{artist}', '{title}', '{song}', '{emoji}'],
            [$artist, $title, $song, $emoji],
            $template
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function jsonSuccess(Response $response, array $payload): ResponseInterface
    {
        return $response->withJson($payload);
    }

    /**
     * Resolve target city/coordinates for chat weather/traffic queries:
     * 1. City explicitly mentioned in the message (geocoded via TomTom Search API)
     * 2. Listener's own city from active/recent listener GeoIP record
     * 3. Null (falls back to station's configured base city)
     *
     * @param array<string, mixed> $weatherConfig
     * @param array<string, mixed> $trafficConfig
     * @return ?array{city: string, lat: float, lon: float}
     */
    private function resolveChatGeoTarget(
        string $text,
        string $ip,
        Station $station,
        \Doctrine\ORM\EntityManagerInterface $em,
        array $weatherConfig,
        array $trafficConfig
    ): ?array {
        $tomtomKey = trim((string)($trafficConfig['api_key'] ?? ''));
        if ('' !== $tomtomKey && preg_match('/\b(?:em|de|para|pra|no|na)\s+([A-ZÀ-Úa-zà-ú][A-ZÀ-Úa-zà-ú\s\-]{2,32})/u', $text, $m)) {
            $candidate = trim(preg_replace('/\b(agora|hoje|amanh[ãa]|por favor|aqui|a[íi])\b.*/iu', '', $m[1]) ?? $m[1]);
            $candidate = trim($candidate, " .,!?;:-");
            $aliases = [
                'floripa' => 'Florianópolis',
                'tubacity' => 'Tubarão',
                'cidade azul' => 'Tubarão',
                'sampa' => 'São Paulo',
                'sp' => 'São Paulo',
                'rj' => 'Rio de Janeiro',
                'rio' => 'Rio de Janeiro',
                'bh' => 'Belo Horizonte',
                'poa' => 'Porto Alegre',
                'bc' => 'Balneário Camboriú',
                'camboriu' => 'Balneário Camboriú',
                'cwb' => 'Curitiba',
            ];
            $candLower = mb_strtolower($candidate, 'UTF-8');
            if (isset($aliases[$candLower])) {
                $candidate = $aliases[$candLower];
            }
            if (mb_strlen($candidate, 'UTF-8') >= 3) {
                try {
                    $url = 'https://api.tomtom.com/search/2/search/' . rawurlencode($candidate) . '.json'
                        . '?key=' . rawurlencode($tomtomKey)
                        . '&limit=1&typeahead=true&entityTypeSet=Municipality&language=pt-BR';
                    $ch = curl_init($url);
                    if (false !== $ch) {
                        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 2]);
                        $raw = curl_exec($ch);
                        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                        if (is_string($raw) && $code >= 200 && $code < 300) {
                            $json = json_decode($raw, true);
                            $r = $json['results'][0] ?? null;
                            if (is_array($r) && isset($r['position']['lat'], $r['position']['lon'])) {
                                $addr = is_array($r['address'] ?? null) ? $r['address'] : [];
                                $cityName = trim((string)($addr['municipality'] ?? $candidate));
                                $state = trim((string)($addr['countrySubdivisionName'] ?? $addr['countrySubdivision'] ?? ''));
                                $label = '' !== $state ? ($cityName . ', ' . $state) : $cityName;
                                return [
                                    'city' => $label,
                                    'lat' => (float)$r['position']['lat'],
                                    'lon' => (float)$r['position']['lon'],
                                ];
                            }
                        }
                    }
                } catch (\Throwable) {
                    // Fall through to listener IP / station base
                }
            }
        }

        if ('' !== trim($ip)) {
            try {
                $row = $em->getConnection()->fetchAssociative(
                    "SELECT location_city, location_region, location_lat, location_lon FROM listener "
                    . "WHERE station_id = :sid AND listener_ip = :ip AND location_city IS NOT NULL AND location_city != '' "
                    . "AND location_lat IS NOT NULL AND location_lon IS NOT NULL ORDER BY id DESC LIMIT 1",
                    ['sid' => $station->id, 'ip' => $ip]
                );
                if (is_array($row) && !empty($row['location_city'])) {
                    $c = trim((string)$row['location_city']);
                    $reg = trim((string)($row['location_region'] ?? ''));
                    return [
                        'city' => '' !== $reg ? ($c . ', ' . $reg) : $c,
                        'lat' => (float)$row['location_lat'],
                        'lon' => (float)$row['location_lon'],
                    ];
                }
            } catch (\Throwable) {
                // Fall through to station base
            }
        }

        return null;
    }

    private function jsonError(Response $response, int $status, string $message): ResponseInterface
    {
        return $response->withStatus($status)->withJson(['error' => $message]);
    }
}