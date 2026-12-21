<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\OnlineConfigStore;
use App\Media\Online\SpotifyResolver;
use GuzzleHttp\Client;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * Resolves a Spotify track/album/playlist link into importable metadata.
 */
final readonly class OnlineSpotifyAction implements SingleActionInterface
{
    public function __construct(
        private Client $client,
        private OnlineConfigStore $store
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $url = is_string($body['url'] ?? null) ? trim($body['url']) : '';

        if ('' === $url) {
            return $response->withJson(['error' => 'missing_url'], 400);
        }

        if (strlen($url) > 2048) {
            return $response->withJson(['error' => 'invalid_spotify_url'], 400);
        }

        $keys = $this->store->getKeys($station->getRadioConfigDir());
        $resolver = new SpotifyResolver($this->client);

        try {
            $tracks = $resolver->resolve($url, $keys, 100);
        } catch (InvalidArgumentException) {
            return $response->withJson(['error' => 'invalid_spotify_url'], 400);
        } catch (RuntimeException $e) {
            [$code, $detail] = array_pad(explode('|', $e->getMessage(), 2), 2, '');

            return $response->withJson(
                [
                    'error' => $this->errorCode($code),
                    'detail' => mb_substr(trim($detail), 0, 200),
                ],
                400
            );
        } catch (Throwable) {
            return $response->withJson(['error' => 'spotify_error'], 400);
        }

        return $response->withJson([
            'rows' => array_map(
                static fn($track): array => $track->toArray(),
                $tracks
            ),
        ]);
    }

    private function errorCode(string $message): string
    {
        return match (true) {
            str_contains($message, 'spotify_not_configured') => 'spotify_not_configured',
            str_contains($message, 'spotify_auth_failed') => 'spotify_auth_failed',
            str_contains($message, 'spotify_access_denied') => 'spotify_access_denied',
            str_contains($message, 'spotify_premium_required') => 'spotify_premium_required',
            str_contains($message, 'spotify_unauthorized') => 'spotify_unauthorized',
            str_contains($message, 'spotify_not_found') => 'spotify_not_found',
            str_contains($message, 'spotify_rate_limited') => 'spotify_rate_limited',
            default => 'spotify_error',
        };
    }
}
