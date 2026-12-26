<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\PublicChat\PublicChatStore;
use App\Service\SongFeedback\SongFeedbackStore;
use App\Service\StationWebsite\SiteStore;
use Psr\Http\Message\ResponseInterface;

/** Public & Admin endpoints for Song Like/Dislike and Repertoire Suggestions. */
final class SongFeedbackAction
{
    public function __construct(
        private readonly SongFeedbackStore $store = new SongFeedbackStore(),
        private readonly PublicChatStore $chatStore = new PublicChatStore(),
    ) {
    }

    public function publicGetVoteAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $songId = trim((string)$request->getQueryParam('song_id', ''));
        if ('' === $songId) {
            $curSong = $station->current_song;
            $songId = (string)($curSong?->song_id ?? '');
        }
        if ('' === $songId) {
            return $response->withJson(['song_id' => '', 'likes' => 0, 'dislikes' => 0, 'my_vote' => null]);
        }
        $voterKey = $this->resolveVoterKey($request);
        return $response->withJson(
            $this->store->getSongSummary($station->getRadioConfigDir(), $songId, $voterKey)
        );
    }

    public function publicVoteAction(ServerRequest $request, Response $response): ResponseInterface
    {
        if (!$this->isTrustedPublicOrigin($request)) {
            return $response->withStatus(403)->withJson(['error' => 'Origem não autorizada.']);
        }
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $songId = trim((string)($body['song_id'] ?? ''));
        $title = trim((string)($body['title'] ?? ''));
        $artist = trim((string)($body['artist'] ?? ''));
        $vote = strtolower(trim((string)($body['vote'] ?? '')));

        if ('' === $songId) {
            $curSong = $station->current_song;
            $songId = (string)($curSong?->song_id ?? '');
            $title = '' !== $title ? $title : (string)($curSong?->title ?? '');
            $artist = '' !== $artist ? $artist : (string)($curSong?->artist ?? '');
        }
        if ('' === $songId && ('' !== $title || '' !== $artist)) {
            $songId = md5(mb_strtolower(trim($artist . ' - ' . $title), 'UTF-8'));
        }
        if ('' === $songId || !in_array($vote, ['up', 'down', 'none'], true)) {
            return $response->withStatus(422)->withJson(['error' => 'Voto ou música inválidos.']);
        }

        $voterKey = $this->resolveVoterKey($request);
        $summary = $this->store->vote(
            $station->getRadioConfigDir(),
            $songId,
            $title,
            $artist,
            $vote,
            $voterKey
        );
        return $response->withJson($summary);
    }

    public function publicSuggestAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $artist = trim((string)($body['artist'] ?? ''));
        $title = trim((string)($body['title'] ?? ''));
        $requesterName = trim((string)($body['requester_name'] ?? ''));
        $note = trim((string)($body['note'] ?? ''));

        if (mb_strlen($artist, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') < 2) {
            return $response->withStatus(422)->withJson([
                'error' => 'Informe pelo menos o artista e o nome da música.',
            ]);
        }
        $ipHash = PublicChatStore::hashIp($request->getSettings()->getIp($request));
        $item = $this->store->addSuggestion(
            $station->getRadioConfigDir(),
            $artist,
            $title,
            $requesterName,
            $note,
            $ipHash
        );
        return $response->withJson(['ok' => true, 'suggestion' => $item]);
    }

    public function adminReportAction(ServerRequest $request, Response $response): ResponseInterface
    {
        $station = $request->getStation();
        $days = (int)$request->getQueryParam('days', 30);
        if (!in_array($days, [0, 7, 30, 90], true)) {
            $days = 30;
        }
        return $response->withJson(
            $this->store->buildReport($station->getRadioConfigDir(), $days)
        );
    }

    public function adminUpdateSuggestionAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $suggestion_id = (string)($params['suggestion_id'] ?? '0');
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $status = strtolower(trim((string)($body['status'] ?? '')));
        $updated = $this->store->updateSuggestionStatus($station->getRadioConfigDir(), (int)$suggestion_id, $status);
        if (null === $updated) {
            return $response->withStatus(404)->withJson(['error' => 'Sugestão não encontrada.']);
        }
        if ('added' === $status && !empty($body['announce_chat']) && $station->backend_config->public_chat_enabled) {
            $who = '' !== trim((string)($updated['requester_name'] ?? ''))
                ? ' (sugestão de ' . trim((string)$updated['requester_name']) . ')'
                : '';
            $this->chatStore->appendMessage($station->getRadioConfigDir(), [
                'type' => 'dj',
                'author' => $station->name,
                'badge' => 'NOVIDADE',
                'color' => '#10b981',
                'text' => sprintf('🎵 Nova música adicionada ao acervo: %s - %s%s! Já pode pedir!', $updated['artist'], $updated['title'], $who),
            ]);
        }
        return $response->withJson(['ok' => true, 'suggestion' => $updated]);
    }

    public function adminDeleteSuggestionAction(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $suggestion_id = (string)($params['suggestion_id'] ?? '0');
        $station = $request->getStation();
        $ok = $this->store->deleteSuggestion($station->getRadioConfigDir(), (int)$suggestion_id);
        return $response->withJson(['ok' => $ok]);
    }

    private function isTrustedPublicOrigin(ServerRequest $request): bool
    {
        $origin = trim($request->getHeaderLine('Origin'));
        if ('' === $origin) {
            return true;
        }
        $norm = static function (string $url): ?string {
            $u = trim($url);
            if ('' === $u || 'null' === strtolower($u)) {
                return null;
            }
            if (!str_contains($u, '://')) {
                $u = 'https://' . ltrim($u, '/');
            }
            $p = @parse_url($u);
            if (!is_array($p) || empty($p['scheme']) || empty($p['host'])) {
                return null;
            }
            $scheme = strtolower((string)$p['scheme']);
            $host = strtolower((string)$p['host']);
            $port = isset($p['port']) ? (int)$p['port'] : null;
            if (null === $port || ('http' === $scheme && 80 === $port) || ('https' === $scheme && 443 === $port)) {
                return $scheme . '://' . $host;
            }
            return $scheme . '://' . $host . ':' . $port;
        };

        $normOrigin = $norm($origin);
        if (null === $normOrigin) {
            return false;
        }

        $allowed = [];
        try {
            $baseUrl = trim((string)($request->getSettings()->base_url ?? ''));
            if ('' !== $baseUrl) {
                if (str_contains($baseUrl, '://')) {
                    if (null !== ($n = $norm($baseUrl))) {
                        $allowed[] = $n;
                    }
                } else {
                    foreach (['https://', 'http://'] as $sch) {
                        if (null !== ($n = $norm($sch . ltrim($baseUrl, '/')))) {
                            $allowed[] = $n;
                        }
                    }
                }
            }
        } catch (\Throwable) {
        }

        $uri = $request->getUri();
        $reqHost = strtolower(trim($uri->getHost()));
        $reqScheme = strtolower(trim($uri->getScheme())) ?: 'http';
        $reqPort = $uri->getPort();
        if ('' !== $reqHost) {
            $reqOrigin = $reqScheme . '://' . $reqHost . (null !== $reqPort ? ':' . $reqPort : '');
            if (null !== ($n = $norm($reqOrigin))) {
                $allowed[] = $n;
            }
        }

        // Also allow the station's configured website URL and Station Website public_url (with/without www).
        $extraUrls = [];
        try {
            $station = $request->getStation();
            $stUrl = trim((string)($station->url ?? ''));
            if ('' !== $stUrl) {
                $extraUrls[] = $stUrl;
            }
            $siteCfg = (new SiteStore())->readConfig($station);
            $pubUrl = trim((string)($siteCfg['hosting']['public_url'] ?? ''));
            if ('' !== $pubUrl) {
                $extraUrls[] = $pubUrl;
            }
        } catch (\Throwable) {
        }
        foreach ($extraUrls as $eu) {
            if (null !== ($n = $norm($eu))) {
                $allowed[] = $n;
                $p = @parse_url($n);
                if (is_array($p) && !empty($p['scheme']) && !empty($p['host'])) {
                    $h = (string)$p['host'];
                    $altHost = str_starts_with($h, 'www.') ? substr($h, 4) : ('www.' . $h);
                    $portPart = isset($p['port']) ? (':' . (int)$p['port']) : '';
                    $allowed[] = $p['scheme'] . '://' . $altHost . $portPart;
                }
            }
        }

        return in_array($normOrigin, $allowed, true);
    }

    private function resolveVoterKey(ServerRequest $request): string
    {
        $ip = $request->getSettings()->getIp($request);
        return 'ip:' . (PublicChatStore::hashIp($ip) ?: 'anon');
    }
}
