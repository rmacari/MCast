<?php

declare(strict_types=1);

namespace App\Controller\Frontend\PublicPages;

use App\Controller\Frontend\PublicPages\Traits\IsEmbeddable;
use App\Controller\SingleActionInterface;
use App\Entity\Repository\CustomFieldRepository;
use App\Entity\Repository\PodcastRepository;
use App\Http\Response;
use App\Http\ServerRequest;
use App\Service\StationWebsite\SiteStore;
use App\VueComponent\NowPlayingComponent;
use Psr\Http\Message\ResponseInterface;

final class PlayerAction implements SingleActionInterface
{
    use IsEmbeddable;

    public function __construct(
        private readonly CustomFieldRepository $customFieldRepo,
        private readonly PodcastRepository $podcastRepo,
        private readonly NowPlayingComponent $nowPlayingComponent
    ) {
    }

    public function __invoke(
        ServerRequest $request,
        Response $response,
        array $params
    ): ResponseInterface {
        $embed = $this->isEmbedded($request, $params);

        $response = $response
            ->withHeader('X-Frame-Options', '*')
            ->withHeader('X-Robots-Tag', 'index, nofollow')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        $station = $request->getStation();

        // Build Vue props.
        $router = $request->getRouter();

        $siteCfg = (new SiteStore())->readConfig($station);
        $playerProps = $this->nowPlayingComponent->getProps($request);
        $playerProps['extraListeners'] = max(0, (int)($siteCfg['extra_listeners'] ?? 10));
        $playerProps['enablePublicNextSong'] = $station->enable_public_next_song;

        // Render embedded player.
        if ($embed) {
            $pageClasses = [];
            $pageClasses[] = 'page-station-public-player-embed station-' . $station->short_name;
            $pageClasses[] = ('social' === ($params['embed'] ?? null)) ? 'embed-social' : 'embed';

            $view = $request->getView();

            // Add station public code.
            $view->fetch(
                'frontend/public/partials/station-custom',
                ['station' => $station]
            );

            return $view->renderVuePage(
                response: $response,
                component: 'Public/Player',
                id: 'station-nowplaying',
                layout: 'minimal',
                title: $station->name,
                layoutParams: [
                    'page_class' => implode(' ', $pageClasses),
                    'hide_footer' => true,
                ],
                props: $playerProps,
            );
        }

        $settings = $request->getSettings();
        $hasPodcasts = $settings->enable_podcasts
            && $station->enable_podcasts
            && count($this->podcastRepo->getPodcastIdsWithPublishedEpisodes($station)) > 0;

        $props = [
            'stationName' => $station->name,
            'stationDescription' => $station->getLocalizedDescription() ?? '',
            'extraListeners' => $playerProps['extraListeners'],
            'enablePublicNextSong' => $station->enable_public_next_song,
            'enableRequests' => $station->enable_requests,
            'enableOnDemand' => $station->enable_on_demand,
            'onDemandUri' => $station->enable_on_demand
                ? $router->named(
                    routeName: 'public:ondemand',
                    routeParams: ['station_id' => $station->short_name]
                )
                : null,
            'enablePodcasts' => $hasPodcasts,
            'podcastsUri' => $hasPodcasts
                ? $router->named(
                    routeName: 'public:podcasts',
                    routeParams: ['station_id' => $station->short_name]
                )
                : null,
            'scheduleUri' => $router->named(
                routeName: 'public:schedule',
                routeParams: ['station_id' => $station->short_name]
            ),
            'downloadPlaylistUri' => $router->named(
                routeName: 'public:playlist',
                routeParams: ['station_id' => $station->short_name, 'format' => 'pls']
            ),
            'requests' => [
                'requestListUri' => $router->named(
                    routeName: 'api:requests:list',
                    routeParams: ['station_id' => $station->id]
                ),
                'showAlbumArt' => $playerProps['showAlbumArt'],
                'customFields' => $this->customFieldRepo->fetchArray(),
                'requestsLayout' => $station->backend_config->mobile_requests_layout,
                'desktopRequestsLayout' => $station->backend_config->desktop_requests_layout,
            ],
            'player' => $playerProps,
            'mobilePlayerLayout' => $station->backend_config->mobile_player_layout,
            'desktopPlayerLayout' => $station->backend_config->desktop_player_layout,
            'eqShowButton' => $station->backend_config->public_eq_show_button,
            'eqEnabled' => $station->backend_config->public_eq_enabled,
            'eqPreset' => $station->backend_config->public_eq_preset,
            'eqTheme' => $station->backend_config->public_eq_theme,
            'playButtonSize' => $station->backend_config->public_play_button_size,
            'playButtonColor' => $station->backend_config->public_play_button_color,
            'shareMessagePreset' => $station->backend_config->public_share_message_preset,
            'shareMessageCustom' => $station->backend_config->public_share_message_custom,
            'chatEnabled' => $station->backend_config->public_chat_enabled,
            'chatDesktopLayout' => $station->backend_config->public_chat_desktop_layout,
            'chatMobileLayout' => $station->backend_config->public_chat_mobile_layout,
            'chatApiUri' => $router->named(
                routeName: 'api:stations:chat',
                routeParams: ['station_id' => $station->short_name]
            ),
        ];

        // Auto-redirect requests from players to the playlist (PLS) download.
        $userAgent = strtolower($request->getHeaderLine('User-Agent'));
        $players = ['mpv', 'player', 'vlc', 'applecoremedia'];

        if (array_any($players, fn($player) => str_contains($userAgent, $player))) {
            return $response->withRedirect($props['downloadPlaylistUri']);
        }

        // Render full page player.
        return $request->getView()->renderToResponse(
            $response,
            'frontend/public/index',
            [
                'station' => $station,
                'props' => $props,
                'nowPlayingArtUri' => $router->named(
                    routeName: 'api:nowplaying:art',
                    routeParams: ['station_id' => $station->short_name, 'timestamp' => time()],
                    absolute: true
                ),
            ]
        );
    }
}
