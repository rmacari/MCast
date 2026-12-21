<?php

declare(strict_types=1);

namespace App\Controller\Api\Stations;

use App\Container\EntityManagerAwareTrait;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Radio\Adapters;
use App\Radio\Backend\Liquidsoap;
use App\Nginx\CustomUrls;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * MCast: Browser Talk-Over connection info (WSS + Mix-Minus Cue) and real-time BG volume control.
 */
final class TalkOverAction
{
    use EntityManagerAwareTrait;

    public function __construct(
        private readonly Adapters $adapters
    ) {
    }

    public function getAction(
        ServerRequest $request,
        Response $response
    ): ResponseInterface {
        $station = $request->getStation();
        $cfg = $station->backend_config;

        if (empty($cfg->talkover_password)) {
            // Deterministic value also used by liquidsoap.liq, so the panel works
            // on the first connection without requiring a station restart.
            $cfg->talkover_password = \App\Radio\Backend\Liquidsoap\ConfigWriter::resolveTalkoverPassword($cfg, $station);
            $station->backend_config = $cfg;
            $this->em->persist($station);
            $this->em->flush();
        }

        $baseUrl = $request->getRouter()->getBaseUrl();
        $wssUrl = (string)$baseUrl
            ->withScheme('wss')
            ->withPath($baseUrl->getPath() . CustomUrls::getWebDjUrl($station) . '/mcast_talkover');

        $listenUrl = (string)$baseUrl
            ->withPath($baseUrl->getPath() . CustomUrls::getListenUrl($station) . '/_talkover_cue');

        return $response->withJson([
            'enabled' => $cfg->talkover_enabled,
            'bg_volume' => $cfg->talkover_bg_volume,
            'buffer' => $cfg->talkover_buffer,
            'wss_url' => $wssUrl,
            'password' => $cfg->talkover_password,
            'cue_url' => $listenUrl,
            'channels' => $cfg->talkover_channels,
        ]);
    }

    public function setBgVolumeAction(
        ServerRequest $request,
        Response $response
    ): ResponseInterface {
        $station = $request->getStation();
        $body = (array)$request->getParsedBody();
        $vol = round(max(0.0, min(1.0, (float)($body['bg_volume'] ?? 0.20))), 2);

        $cfg = $station->backend_config;
        $cfg->talkover_bg_volume = $vol;
        $station->backend_config = $cfg;
        $this->em->persist($station);
        $this->em->flush();

        $liveApplied = false;
        try {
            $backend = $this->adapters->getBackendAdapter($station);
            if ($backend instanceof Liquidsoap) {
                $backend->command($station, sprintf('mcast.talkover_bg %.2f', $vol));
                $liveApplied = true;
                $station->needs_restart = false;
                $this->em->persist($station);
                $this->em->flush();
            }
        } catch (Throwable) {
            // Saved for next reload even if station is currently offline
        }

        return $response->withJson([
            'success' => true,
            'bg_volume' => $vol,
            'live_applied' => $liveApplied,
        ]);
    }
}
