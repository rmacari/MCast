<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations\Media;

use App\Controller\SingleActionInterface;
use App\Enums\GlobalPermissions;
use App\Exception\Http\PermissionDeniedException;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Media\Online\OnlineConfigStore;
use Psr\Http\Message\ResponseInterface;

/**
 * Reads/updates the online catalog credentials. Values are never returned.
 */
final readonly class OnlineSettingsAction implements SingleActionInterface
{
    public function __construct(
        private OnlineConfigStore $store
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $station = $request->getStation();
        $configDir = $station->getRadioConfigDir();
        $canManageKeys = $request->getAcl()->userAllowed(GlobalPermissions::Settings, $request->getUser());

        if ('PUT' === $request->getMethod()) {
            if (!$canManageKeys) {
                throw PermissionDeniedException::create($request);
            }

            $body = (array)$request->getParsedBody();
            $provider = is_string($body['provider'] ?? null) ? trim($body['provider']) : '';
            $value = is_string($body['value'] ?? null) ? trim($body['value']) : '';
            $remove = true === ($body['remove'] ?? false);

            if ('youtube_cookies' === $provider) {
                try {
                    if ($remove) {
                        $this->store->deleteYouTubeCookies($configDir);
                    } else {
                        $this->store->saveYouTubeCookies($configDir, $value);
                    }
                } catch (\RuntimeException $e) {
                    return $response->withJson(['error' => $e->getMessage()], 400);
                }
            } else {
                if (!in_array($provider, OnlineConfigStore::KEY_PROVIDERS, true)) {
                    return $response->withJson(['error' => 'invalid_provider'], 400);
                }

                if (!$remove && strlen($value) > 500) {
                    return $response->withJson(['error' => 'invalid_value'], 400);
                }

                $this->store->saveKey($configDir, $provider, $value, $remove);
            }
        }

        $keys = $this->store->getKeys($configDir);

        return $response->withJson([
            'can_manage_keys' => $canManageKeys,
            'configured' => [
                'jamendo' => isset($keys['jamendo_client_id']),
                'spotify' => isset($keys['spotify_client_id'], $keys['spotify_client_secret']),
                'youtube_cookies' => $this->store->hasYouTubeCookies($configDir),
            ],
        ]);
    }
}
