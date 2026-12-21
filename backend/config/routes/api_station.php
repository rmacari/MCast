<?php

declare(strict_types=1);

use App\Controller;
use App\Enums\StationFeatures;
use App\Enums\StationPermissions;
use App\Middleware;
use Slim\Routing\RouteCollectorProxy;

return static function (RouteCollectorProxy $group) {
    $group->group(
        '/nowplaying/{station_id}',
        function (RouteCollectorProxy $group) {
            $group->get(
                '',
                Controller\Api\NowPlayingAction::class
            )->setName('api:nowplaying:station')
                ->add(new Middleware\Cache\SetCache(15));

            $group->get(
                '/art[/{timestamp}.jpg]',
                Controller\Api\NowPlayingArtAction::class
            )->setName('api:nowplaying:art')
                ->add(new Middleware\Cache\SetCache(15));
        }
    )->add(Middleware\StationPublicApi::class)
        ->add(Middleware\RequireStation::class)
        ->add(Middleware\GetStation::class);

    $group->group(
        '/station/{station_id}',
        function (RouteCollectorProxy $group) {
            /*
             * Anonymous Functions (hidden if station isn't public)
             */

            $group->group(
                '',
                function (RouteCollectorProxy $group) {
                    $group->get('', Controller\Api\Stations\IndexController::class . ':indexAction')
                        ->setName('api:stations:index')
                        ->add(new Middleware\RateLimit('api', 5, 2));

                    $group->get('/nowplaying', Controller\Api\NowPlayingAction::class);

                    $group->get('/schedule', Controller\Api\Stations\ScheduleAction::class)
                        ->setName('api:stations:schedule');

                    // Song Requests
                    $group->get('/requests', Controller\Api\Stations\Requests\ListAction::class)
                        ->add(new Middleware\StationSupportsFeature(StationFeatures::Requests))
                        ->setName('api:requests:list');

                    $group->map(
                        ['GET', 'POST'],
                        '/request/{media_id}',
                        Controller\Api\Stations\Requests\SubmitAction::class
                    )
                        ->setName('api:requests:submit')
                        ->add(new Middleware\StationSupportsFeature(StationFeatures::Requests))
                        ->add(new Middleware\RateLimit('api', 5, 2));

                    // Live Public Chat
                    $group->get('/chat', Controller\Api\Stations\PublicChatAction::class . ':publicGetAction')
                        ->setName('api:stations:chat')
                        ->add(new Middleware\RateLimit('api_chat_read', 60, 120));
                    $group->post('/chat', Controller\Api\Stations\PublicChatAction::class . ':publicPostAction')
                        ->setName('api:stations:chat:post')
                        ->add(new Middleware\RateLimit('api_chat_post', 15, 5));
                    $group->post(
                        '/chat/{message_id:[0-9]+}/react',
                        Controller\Api\Stations\PublicChatAction::class . ':publicReactAction'
                    )->setName('api:stations:chat:react')
                        ->add(new Middleware\RateLimit('api_chat_react', 30, 10));
                    $group->get(
                        '/chat/voice/{voice_id:[a-zA-Z0-9_-]{8,64}}',
                        Controller\Api\Stations\PublicChatAction::class . ':publicVoiceAudioAction'
                    )->setName('api:stations:chat:voice');
                    $group->post(
                        '/chat/auth/register',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthRegisterAction'
                    )->add(new Middleware\RateLimit('api', 10, 5));
                    $group->post(
                        '/chat/auth/login',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthLoginAction'
                    )->add(new Middleware\RateLimit('api', 15, 5));
                    $group->post(
                        '/chat/auth/forgot',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthForgotAction'
                    )->add(new Middleware\RateLimit('api_chat_forgot', 300, 5));
                    $group->post(
                        '/chat/auth/reset',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthResetAction'
                    )->add(new Middleware\RateLimit('api_chat_reset', 300, 10));
                    $group->map(
                        ['GET', 'POST'],
                        '/chat/auth/verify-email',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthVerifyEmailAction'
                    )->add(new Middleware\RateLimit('api_chat_verify', 300, 20));
                    $group->post(
                        '/chat/auth/resend-verification',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthResendVerificationAction'
                    )->add(new Middleware\RateLimit('api_chat_verify_resend', 300, 5));
                    $group->post(
                        '/chat/auth/logout',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthLogoutAction'
                    )->add(new Middleware\RateLimit('api', 10, 5));
                    $group->post(
                        '/chat/auth/nickname',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthNicknameAction'
                    )->add(new Middleware\RateLimit('api', 5, 5));
                    $group->post(
                        '/chat/auth/password',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthPasswordAction'
                    )->add(new Middleware\RateLimit('api', 5, 5));
                    $group->put(
                        '/chat/auth/email',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthEmailAction'
                    )->add(new Middleware\RateLimit('api', 5, 5));
                    $group->get(
                        '/chat/auth/me',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthMeAction'
                    );
                    $group->put(
                        '/chat/auth/profile',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthProfileAction'
                    );
                    $group->post(
                        '/chat/auth/avatar',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthUploadAvatarAction'
                    )->add(new Middleware\RateLimit('api', 10, 5));
                    $group->delete(
                        '/chat/auth/avatar',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAuthDeleteAvatarAction'
                    );
                    $group->get(
                        '/chat/avatar/{user_id:[a-f0-9]{8,32}}',
                        Controller\Api\Stations\PublicChatAction::class . ':publicAvatarAction'
                    );
                    $group->get(
                        '/chat/default-avatar',
                        Controller\Api\Stations\PublicChatAction::class . ':publicDefaultAvatarAction'
                    );

                    // Song Feedback (Like/Dislike) & Repertoire Suggestions
                    $group->get('/feedback/vote', Controller\Api\Stations\SongFeedbackAction::class . ':publicGetVoteAction')
                        ->setName('api:stations:feedback:vote:get');
                    $group->post('/feedback/vote', Controller\Api\Stations\SongFeedbackAction::class . ':publicVoteAction')
                        ->setName('api:stations:feedback:vote:post')
                        ->add(new Middleware\RateLimit('api', 30, 20));
                    $group->post('/feedback/suggest', Controller\Api\Stations\SongFeedbackAction::class . ':publicSuggestAction')
                        ->setName('api:stations:feedback:suggest')
                        ->add(new Middleware\RateLimit('api', 10, 5));

                    // Station Website Public Blog & Article Reactions
                    $group->get('/blog/posts', [Controller\Api\Stations\WebsiteController::class, 'publicPostsAction'])
                        ->setName('api:stations:blog:posts:public');
                    $group->get('/blog/posts/{slug}/reactions', [Controller\Api\Stations\WebsiteController::class, 'getPostReactionsAction'])
                        ->setName('api:stations:blog:posts:reactions:get');
                    $group->post('/blog/posts/{slug}/reactions', [Controller\Api\Stations\WebsiteController::class, 'votePostReactionAction'])
                        ->setName('api:stations:blog:posts:reactions:vote')
                        ->add(new Middleware\RateLimit('api', 30, 20));
                    $group->post('/website/contact', [Controller\Api\Stations\WebsiteController::class, 'submitContactAction'])
                        ->setName('api:stations:website:contact')
                        ->add(new Middleware\RateLimit('api', 15, 5));

                    // On-Demand Streaming
                    $group->get('/ondemand', Controller\Api\Stations\OnDemand\ListAction::class)
                        ->setName('api:stations:ondemand:list')
                        ->add(new Middleware\StationSupportsFeature(StationFeatures::OnDemand));

                    $group->get('/ondemand/download/{media_id}', Controller\Api\Stations\OnDemand\DownloadAction::class)
                        ->setName('api:stations:ondemand:download')
                        ->add(new Middleware\StationSupportsFeature(StationFeatures::OnDemand))
                        ->add(Middleware\RateLimit::forDownloads());

                    // Media Art
                    $group->get(
                        '/art/{media_id:[a-zA-Z0-9\-]+}[-{timestamp}.jpg]',
                        Controller\Api\Stations\Art\GetArtAction::class
                    )->setName('api:stations:media:art')
                        ->add(new Middleware\Cache\SetStaticFileCache());

                    // Streamer Art
                    $group->get(
                        '/streamer/{id}/art[-{timestamp}.jpg]',
                        Controller\Api\Stations\Streamers\Art\GetArtAction::class
                    )->setName('api:stations:streamer:art')
                        ->add(new Middleware\Cache\SetStaticFileCache());

                    $group->group(
                        '/public',
                        function (RouteCollectorProxy $group) {
                            // Podcast Public Pages
                            $group->get('/podcasts', Controller\Api\Stations\Podcasts\ListPodcastsAction::class)
                                ->setName('api:stations:public:podcasts');

                            $group->group(
                                '/podcast/{podcast_id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get('', Controller\Api\Stations\Podcasts\GetPodcastAction::class)
                                        ->setName('api:stations:public:podcast');

                                    $group->get(
                                        '/art[-{timestamp}.jpg]',
                                        Controller\Api\Stations\Podcasts\Art\GetArtAction::class
                                    )->setName('api:stations:public:podcast:art')
                                        ->add(new Middleware\Cache\SetStaticFileCache());

                                    $group->get(
                                        '/episodes',
                                        Controller\Api\Stations\Podcasts\Episodes\ListEpisodesAction::class
                                    )->setName('api:stations:public:podcast:episodes');

                                    $group->group(
                                        '/episode/{episode_id}',
                                        function (RouteCollectorProxy $group) {
                                            $group->get(
                                                '',
                                                Controller\Api\Stations\Podcasts\Episodes\GetEpisodeAction::class
                                            )->setName('api:stations:public:podcast:episode')
                                                ->add(new Middleware\Cache\SetStaticFileCache());

                                            $group->get(
                                                '/art[-{timestamp}.jpg]',
                                                Controller\Api\Stations\Podcasts\Episodes\Art\GetArtAction::class
                                            )->setName('api:stations:public:podcast:episode:art')
                                                ->add(new Middleware\Cache\SetStaticFileCache());

                                            $group->get(
                                                '/download[.{extension}]',
                                                Controller\Api\Stations\Podcasts\Episodes\Media\GetMediaAction::class
                                            )->setName('api:stations:public:podcast:episode:download')
                                                ->add(Middleware\RateLimit::forDownloads());
                                        }
                                    );
                                }
                            )->add(Middleware\RequirePublishedPodcastEpisodeMiddleware::class)
                                ->add(Middleware\GetAndRequirePodcast::class);
                        }
                    );
                }
            )->add(Middleware\StationPublicApi::class);

            /*
             * Authenticated Functions
             */
            $group->group(
                '',
                function (RouteCollectorProxy $group) {
                    $group->get('/dashboard', Controller\Api\Stations\GetDashboardAction::class)
                        ->add(new Middleware\Permissions(StationPermissions::View, true));

                    $group->map(
                        ['GET', 'POST'],
                        '/nowplaying/update',
                        Controller\Api\Stations\UpdateMetadataAction::class
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->get(
                        '/nowplaying/search-art',
                        Controller\Api\Stations\SearchAlbumArtAction::class
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->map(
                        ['GET', 'PUT', 'POST'],
                        '/external-processor',
                        Controller\Api\Stations\ExternalProcessorAction::class
                    )->setName('api:stations:external_processor')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->map(
                        ['GET', 'POST'],
                        '/network-diagnostics',
                        Controller\Api\Stations\NetworkDiagnosticsAction::class
                    )->setName('api:stations:network_diagnostics')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->group('/website', function (RouteCollectorProxy $group) {
                        $group->get('', [Controller\Api\Stations\WebsiteController::class, 'getAction'])
                            ->setName('api:stations:website:get');
                        $group->put('/config', [Controller\Api\Stations\WebsiteController::class, 'saveConfigAction'])
                            ->setName('api:stations:website:config');
                        $group->put('/pages', [Controller\Api\Stations\WebsiteController::class, 'savePagesAction'])
                            ->setName('api:stations:website:pages');
                        $group->post('/posts', [Controller\Api\Stations\WebsiteController::class, 'savePostAction'])
                            ->setName('api:stations:website:posts:save');
                        $group->post('/posts/import-url', [Controller\Api\Stations\WebsiteController::class, 'importPostFromUrlAction'])
                            ->setName('api:stations:website:posts:import_url');
                        $group->post('/posts/generate-cover', [Controller\Api\Stations\WebsiteController::class, 'generatePostCoverAction'])
                            ->setName('api:stations:website:posts:generate_cover');
                        $group->delete('/posts/{id}', [Controller\Api\Stations\WebsiteController::class, 'deletePostAction'])
                            ->setName('api:stations:website:posts:delete');
                        $group->post('/import-wordpress', [Controller\Api\Stations\WebsiteController::class, 'importWordPressAction'])
                            ->setName('api:stations:website:import_wp');
                        $group->post('/test-connection', [Controller\Api\Stations\WebsiteController::class, 'testConnectionAction'])
                            ->setName('api:stations:website:test');
                        $group->post('/publish', [Controller\Api\Stations\WebsiteController::class, 'publishAction'])
                            ->setName('api:stations:website:publish');
                        $group->get('/export.zip', [Controller\Api\Stations\WebsiteController::class, 'downloadZipAction'])
                            ->setName('api:stations:website:zip');
                        $group->post('/media', [Controller\Api\Stations\WebsiteController::class, 'uploadMediaAction'])
                            ->setName('api:stations:website:media');
                    })->add(new Middleware\Permissions(StationPermissions::Profile, true));

                    // Independent AI announcer lab. No connection to AutoDJ scheduling yet.
                    $group->group('/ai-announcers', function (RouteCollectorProxy $group) {
                        $controller = Controller\Api\Stations\AiAnnouncersAction::class;
                        $group->get('', $controller);
                        $group->post('', $controller);
                        $group->post('/test_and_clear_alert', $controller)->setArgument('action', 'test_and_clear_alert');
                        $group->put('/keys', $controller)->setArgument('action', 'keys');
                        $group->get('/catalog', $controller)->setArgument('action', 'catalog');
                        $group->post('/clone-voice', $controller)->setArgument('action', 'clone_voice');
                        $group->post('/schedules', $controller)->setArgument('action', 'schedules');
                        $group->put('/schedules/{schedule_id:[a-f0-9]{24}}', $controller)->setArgument('action', 'schedules');
                        $group->delete('/schedules/{schedule_id:[a-f0-9]{24}}', $controller)->setArgument('action', 'schedules');
                        $group->put('/program-assignments', $controller)->setArgument('action', 'program_assignments');
                        $group->put('/program-settings', $controller)->setArgument('action', 'program_settings');
                        $group->put('/automation', $controller)->setArgument('action', 'automation');
                        $group->put('/content-modules', $controller)->setArgument('action', 'content_modules');
                        $group->put('/content-sources', $controller)->setArgument('action', 'content_sources');
                        $group->post('/content-sources/test', $controller)->setArgument('action', 'content_sources_test');
                        $group->post('/bulletin/draft', $controller)->setArgument('action', 'bulletin_draft');
                        $group->post('/interventions/{id:[a-f0-9]{16}}/regenerate', $controller)->setArgument('action', 'intervention_regenerate');
                        $group->post('/terms-accept', $controller)->setArgument('action', 'terms_accept');
                        $group->post('/editorial', $controller)->setArgument('action', 'editorial');
                        $group->put('/editorial/{item_id:[a-zA-Z0-9_-]{6,32}}', $controller)->setArgument('action', 'editorial');
                        $group->delete('/editorial/{item_id:[a-zA-Z0-9_-]{6,32}}', $controller)->setArgument('action', 'editorial');
                        $group->post('/automation/preview', $controller)->setArgument('action', 'automation_preview');
                        $group->get('/automation/preview-audio', $controller)->setArgument('action', 'automation_preview_audio');
                        $group->post('/automation/mixed-preview', $controller)->setArgument('action', 'mixed_preview');
                        $group->get('/automation/mixed-preview-audio', $controller)->setArgument('action', 'mixed_preview_audio');
                        $group->get('/interventions/{intervention_id:[a-zA-Z0-9_-]{8,48}}/audio', $controller)->setArgument('action', 'intervention_audio');
                        $group->post('/manual/generate', $controller)->setArgument('action', 'manual_generate');
                        $group->get('/manual/{draft_id:[a-f0-9]{16}}/audio', $controller)->setArgument('action', 'manual_audio');
                        $group->post('/pronunciations', $controller)->setArgument('action', 'pronunciations');
                        $group->put('/pronunciations/{rule_id:[a-f0-9]{24}}', $controller)->setArgument('action', 'pronunciations');
                        $group->delete('/pronunciations/{rule_id:[a-f0-9]{24}}', $controller)->setArgument('action', 'pronunciations');
                        $group->post('/pronunciations/test', $controller)->setArgument('action', 'pronunciation_test');
                        $group->get('/pronunciations/test-audio', $controller)->setArgument('action', 'pronunciation_test_audio');
                        $group->post('/preview', $controller)->setArgument('action', 'preview');
                        $group->put('/{announcer_id:[a-f0-9]{24}}', $controller);
                        $group->delete('/{announcer_id:[a-f0-9]{24}}', $controller);
                        $group->post('/{announcer_id:[a-f0-9]{24}}/generate', $controller)->setArgument('action', 'generate');
                        $group->get('/{announcer_id:[a-f0-9]{24}}/sample', $controller)->setArgument('action', 'sample');
                    })->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Station DJ / Operator Moderation for Public Live Chat
                    $group->group('/chat/admin', function (RouteCollectorProxy $group) {
                        $chatCtrl = Controller\Api\Stations\PublicChatAction::class;
                        $group->get('', $chatCtrl . ':adminGetAction');
                        $group->post('/reply', $chatCtrl . ':adminReplyAction');
                        $group->put('/pin', $chatCtrl . ':adminPinAction');
                        $group->delete('/messages/{message_id:[0-9]+}', $chatCtrl . ':adminDeleteAction');
                        $group->post('/messages/{message_id:[0-9]+}/on-air', $chatCtrl . ':adminQueueOnAirAction');
                        $group->post('/clear', $chatCtrl . ':adminClearAction');
                        $group->post('/mute', $chatCtrl . ':adminMuteAction');
                        $group->delete('/mute/{ip_hash:[a-f0-9]{8,32}}', $chatCtrl . ':adminUnmuteAction');
                        $group->post('/default-avatar', $chatCtrl . ':adminUploadDefaultAvatarAction');
                        $group->delete('/default-avatar', $chatCtrl . ':adminDeleteDefaultAvatarAction');
                    })->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Music Thermometer & Repertoire Suggestions (Admin Reports)
                    $group->group('/feedback/admin', function (RouteCollectorProxy $group) {
                        $fbCtrl = Controller\Api\Stations\SongFeedbackAction::class;
                        $group->get('/report', $fbCtrl . ':adminReportAction')
                            ->setName('api:stations:feedback:report');
                        $group->put('/suggest/{suggestion_id:[0-9]+}', $fbCtrl . ':adminUpdateSuggestionAction');
                        $group->delete('/suggest/{suggestion_id:[0-9]+}', $fbCtrl . ':adminDeleteSuggestionAction');
                    })->add(new Middleware\Permissions(StationPermissions::Reports, true));

                    $group->get(
                        '/talkover',
                        Controller\Api\Stations\TalkOverAction::class . ':getAction'
                    )->setName('api:stations:talkover')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->post(
                        '/talkover/bg',
                        Controller\Api\Stations\TalkOverAction::class . ':setBgVolumeAction'
                    )->setName('api:stations:talkover:bg')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->map(
                        ['GET', 'POST'],
                        '/files/format-metadata',
                        Controller\Api\Stations\Files\FormatMetadataAction::class
                    )->setName('api:stations:files:format_metadata')
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    $group->map(
                        ['GET', 'POST'],
                        '/files/detect-intro',
                        Controller\Api\Stations\Files\DetectIntroAction::class
                    )->setName('api:stations:files:detect_intro')
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    $group->get(
                        '/files/online-preview',
                        Controller\Api\Stations\Media\OnlinePreviewAction::class
                    )->setName('api:stations:files:online_preview')
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    $group->get(
                        '/files/search-art',
                        Controller\Api\Stations\SearchAlbumArtAction::class
                    )->setName('api:stations:files:search_art')
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    $group->post(
                        '/files/search-missing-art',
                        Controller\Api\Stations\Files\SearchMissingAlbumArtAction::class
                    )->setName('api:stations:files:search_missing_art')
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    $group->get('/profile', Controller\Api\Stations\ProfileAction::class)
                        ->setName('api:stations:profile')
                        ->add(new Middleware\Permissions(StationPermissions::View, true));

                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/profile/edit',
                                Controller\Api\Stations\ProfileEditController::class . ':getProfileAction'
                            )->setName('api:stations:profile:edit');

                            $group->put(
                                '/profile/edit',
                                Controller\Api\Stations\ProfileEditController::class . ':putProfileAction'
                            );

                            $group->get(
                                '/custom_assets/{type}',
                                Controller\Api\Stations\CustomAssets\GetCustomAssetAction::class
                            )->setName('api:stations:custom_assets');

                            $group->post(
                                '/custom_assets/{type}',
                                Controller\Api\Stations\CustomAssets\PostCustomAssetAction::class
                            );
                            $group->delete(
                                '/custom_assets/{type}',
                                Controller\Api\Stations\CustomAssets\DeleteCustomAssetAction::class
                            );
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Profile, true));

                    // Upcoming Song Queue
                    $group->group(
                        '/queue',
                        function (RouteCollectorProxy $group) {
                            $group->get('', Controller\Api\Stations\QueueController::class . ':listAction')
                                ->setName('api:stations:queue');

                            $group->post('/clear', Controller\Api\Stations\QueueController::class . ':clearAction')
                                ->setName('api:stations:queue:clear');

                            $group->post('/manual-voice', Controller\Api\Stations\QueueController::class . ':enqueueManualVoiceAction')
                                ->setName('api:stations:queue:manual_voice');

                            $group->put('/{id}/replace', Controller\Api\Stations\QueueController::class . ':replaceAction')
                                ->setName('api:stations:queue:replace');

                            $group->delete('/{id}/mixed-voice', Controller\Api\Stations\QueueController::class . ':removeMixedVoiceAction')
                                ->setName('api:stations:queue:remove_mixed_voice');

                            $group->delete('/{id}', Controller\Api\Stations\QueueController::class . ':deleteAction')
                                ->setName('api:stations:queue:record');
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Podcast Private Pages
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get('/podcasts', Controller\Api\Stations\PodcastsController::class . ':listAction')
                                ->setName('api:stations:podcasts');

                            $group->post(
                                '/podcasts',
                                Controller\Api\Stations\PodcastsController::class . ':createAction'
                            );

                            $group->post('/podcasts/art', Controller\Api\Stations\Podcasts\Art\PostArtAction::class)
                                ->setName('api:stations:podcasts:new-art');

                            $group->get('/podcasts/playlists', Controller\Api\Stations\Podcasts\PlaylistsAction::class)
                                ->setName('api:stations:podcasts:playlists');

                            $group->group(
                                '/podcast/{podcast_id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get('', Controller\Api\Stations\PodcastsController::class . ':getAction')
                                        ->setName('api:stations:podcast');

                                    $group->put('', Controller\Api\Stations\PodcastsController::class . ':editAction');

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\PodcastsController::class . ':deleteAction'
                                    );

                                    $group->get(
                                        '/art[-{timestamp}.jpg]',
                                        Controller\Api\Stations\Podcasts\Art\GetArtAction::class
                                    )->setName('api:stations:podcast:art');

                                    $group->post(
                                        '/art',
                                        Controller\Api\Stations\Podcasts\Art\PostArtAction::class
                                    );

                                    $group->delete(
                                        '/art',
                                        Controller\Api\Stations\Podcasts\Art\DeleteArtAction::class
                                    );

                                    $group->get(
                                        '/episodes',
                                        Controller\Api\Stations\PodcastEpisodesController::class . ':listAction'
                                    )->setName('api:stations:podcast:episodes');

                                    $group->post(
                                        '/episodes',
                                        Controller\Api\Stations\PodcastEpisodesController::class . ':createAction'
                                    );

                                    $group->map(
                                        ['PUT', 'POST'],
                                        '/batch',
                                        Controller\Api\Stations\Podcasts\BatchAction::class
                                    )->setName('api:stations:podcast:batch');

                                    $group->post(
                                        '/episodes/art',
                                        Controller\Api\Stations\Podcasts\Episodes\Art\PostArtAction::class
                                    )->setName('api:stations:podcast:episodes:new-art');

                                    $group->post(
                                        '/episodes/media',
                                        Controller\Api\Stations\Podcasts\Episodes\Media\PostMediaAction::class
                                    )->setName('api:stations:podcast:episodes:new-media');

                                    $group->group(
                                        '/episode/{episode_id}',
                                        function (RouteCollectorProxy $group) {
                                            $group->get(
                                                '',
                                                Controller\Api\Stations\PodcastEpisodesController::class . ':getAction'
                                            )->setName('api:stations:podcast:episode');

                                            $group->put(
                                                '',
                                                Controller\Api\Stations\PodcastEpisodesController::class . ':editAction'
                                            );

                                            $group->delete(
                                                '',
                                                Controller\Api\Stations\PodcastEpisodesController::class
                                                    . ':deleteAction'
                                            );

                                            $group->get(
                                                '/art[-{timestamp}.jpg]',
                                                Controller\Api\Stations\Podcasts\Episodes\Art\GetArtAction::class
                                            )->setName('api:stations:podcast:episode:art');

                                            $group->post(
                                                '/art',
                                                Controller\Api\Stations\Podcasts\Episodes\Art\PostArtAction::class
                                            );

                                            $group->delete(
                                                '/art',
                                                Controller\Api\Stations\Podcasts\Episodes\Art\DeleteArtAction::class
                                            );

                                            $group->get(
                                                '/media',
                                                Controller\Api\Stations\Podcasts\Episodes\Media\GetMediaAction::class
                                            )->setName('api:stations:podcast:episode:media');

                                            $group->post(
                                                '/media',
                                                Controller\Api\Stations\Podcasts\Episodes\Media\PostMediaAction::class
                                            );

                                            $group->delete(
                                                '/media',
                                                Controller\Api\Stations\Podcasts\Episodes\Media\DeleteMediaAction::class
                                            );
                                        }
                                    );
                                }
                            )->add(Middleware\GetAndRequirePodcast::class);
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Podcasts, true));

                    // Files/Media
                    $group->get('/quota[/{type}]', Controller\Api\Stations\GetQuotaAction::class)
                        ->setName('api:stations:quota')
                        ->add(new Middleware\Permissions(StationPermissions::View, true));

                    // Endpoints gated by Media feature AND Media permission.
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/waveform/{media_id:[a-zA-Z0-9\-]+}[-{timestamp}.json]',
                                Controller\Api\Stations\Waveform\GetWaveformAction::class
                            )->setName('api:stations:media:waveform')
                                ->add(new Middleware\Cache\SetStaticFileCache());

                            $group->post(
                                '/waveform/{media_id:[a-zA-Z0-9\-]+}',
                                Controller\Api\Stations\Waveform\PostCacheWaveformAction::class
                            )->setName('api:stations:media:waveform-cache');

                            $group->post(
                                '/art/{media_id:[a-zA-Z0-9]+}',
                                Controller\Api\Stations\Art\PostArtAction::class
                            );

                            $group->delete(
                                '/art/{media_id:[a-zA-Z0-9]+}',
                                Controller\Api\Stations\Art\DeleteArtAction::class
                            );

                            $group->group(
                                '/files',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\FilesController::class . ':listAction'
                                    )->setName('api:stations:files');

                                    $group->post(
                                        '',
                                        Controller\Api\Stations\FilesController::class . ':createAction'
                                    );

                                    $group->get('/list', Controller\Api\Stations\Files\ListAction::class)
                                        ->setName('api:stations:files:list');

                                    $group->get(
                                        '/directories',
                                        Controller\Api\Stations\Files\ListDirectoriesAction::class
                                    )
                                        ->setName('api:stations:files:directories');

                                    $group->put('/rename', Controller\Api\Stations\Files\RenameAction::class)
                                        ->setName('api:stations:files:rename');

                                    $group->put('/batch', Controller\Api\Stations\Files\BatchAction::class)
                                        ->setName('api:stations:files:batch');

                                    $group->post('/mkdir', Controller\Api\Stations\Files\MakeDirectoryAction::class)
                                        ->setName('api:stations:files:mkdir');

                                    $group->get('/bulk', Controller\Api\Stations\BulkMedia\DownloadAction::class)
                                        ->setName('api:stations:files:bulk');

                                    $group->post(
                                        '/bulk[/{preview:preview}]',
                                        Controller\Api\Stations\BulkMedia\UploadAction::class
                                    );

                                    $group->get('/download', Controller\Api\Stations\Files\DownloadAction::class)
                                        ->setName('api:stations:files:download');

                                    $group->map(
                                        ['GET', 'POST'],
                                        '/upload',
                                        Controller\Api\Stations\Files\FlowUploadAction::class
                                    )->setName('api:stations:files:upload');
                                }
                            );

                            // MCast: online media search and one-click import.
                            $group->group(
                                '/media/online',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '/search',
                                        Controller\Api\Stations\Media\OnlineSearchAction::class
                                    )->setName('api:stations:media:online:search');

                                    $group->post(
                                        '/spotify',
                                        Controller\Api\Stations\Media\OnlineSpotifyAction::class
                                    )->setName('api:stations:media:online:spotify');

                                    $group->post(
                                        '/import',
                                        Controller\Api\Stations\Media\OnlineImportAction::class
                                    )->setName('api:stations:media:online:import');

                                    $group->get(
                                        '/jobs',
                                        Controller\Api\Stations\Media\OnlineJobsAction::class
                                    )->setName('api:stations:media:online:jobs');

                                    $group->map(
                                        ['GET', 'PUT'],
                                        '/settings',
                                        Controller\Api\Stations\Media\OnlineSettingsAction::class
                                    )->setName('api:stations:media:online:settings');
                                }
                            );

                            $group->group(
                                '/file/{id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\FilesController::class . ':getAction'
                                    )->setName('api:stations:file');

                                    $group->put(
                                        '',
                                        Controller\Api\Stations\FilesController::class . ':editAction'
                                    );

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\FilesController::class . ':deleteAction'
                                    )->add(new Middleware\Permissions(StationPermissions::DeleteMedia, true));

                                    $group->get('/play', Controller\Api\Stations\Files\PlayAction::class)
                                        ->setName('api:stations:files:play');
                                }
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::Media))
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    // SFTP Users
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/sftp-users',
                                Controller\Api\Stations\SftpUsersController::class . ':listAction'
                            )->setName('api:stations:sftp-users');

                            $group->post(
                                '/sftp-users',
                                Controller\Api\Stations\SftpUsersController::class . ':createAction'
                            );

                            $group->get(
                                '/sftp-user/{id}',
                                Controller\Api\Stations\SftpUsersController::class . ':getAction'
                            )->setName('api:stations:sftp-user');

                            $group->put(
                                '/sftp-user/{id}',
                                Controller\Api\Stations\SftpUsersController::class . ':editAction'
                            );
                            $group->delete(
                                '/sftp-user/{id}',
                                Controller\Api\Stations\SftpUsersController::class . ':deleteAction'
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::Sftp))
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    // Mount Points
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->group(
                                '/mounts',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\MountsController::class . ':listAction'
                                    )->setName('api:stations:mounts');

                                    $group->post(
                                        '',
                                        Controller\Api\Stations\MountsController::class . ':createAction'
                                    );

                                    $group->post(
                                        '/intro',
                                        Controller\Api\Stations\Mounts\Intro\PostIntroAction::class
                                    )->setName('api:stations:mounts:new-intro');
                                }
                            );

                            $group->group(
                                '/mount/{id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\MountsController::class . ':getAction'
                                    )->setName('api:stations:mount');

                                    $group->put(
                                        '',
                                        Controller\Api\Stations\MountsController::class . ':editAction'
                                    );

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\MountsController::class . ':deleteAction'
                                    );

                                    $group->get(
                                        '/intro',
                                        Controller\Api\Stations\Mounts\Intro\GetIntroAction::class
                                    )->setName('api:stations:mounts:intro');

                                    $group->post(
                                        '/intro',
                                        Controller\Api\Stations\Mounts\Intro\PostIntroAction::class
                                    );

                                    $group->delete(
                                        '/intro',
                                        Controller\Api\Stations\Mounts\Intro\DeleteIntroAction::class
                                    );
                                }
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::MountPoints))
                        ->add(new Middleware\Permissions(StationPermissions::MountPoints, true));

                    // Remote Relays
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/remotes',
                                Controller\Api\Stations\RemotesController::class . ':listAction'
                            )->setName('api:stations:remotes');

                            $group->post(
                                '/remotes',
                                Controller\Api\Stations\RemotesController::class . ':createAction'
                            );

                            $group->get(
                                '/remote/{id}',
                                Controller\Api\Stations\RemotesController::class . ':getAction'
                            )->setName('api:stations:remote');

                            $group->put(
                                '/remote/{id}',
                                Controller\Api\Stations\RemotesController::class . ':editAction'
                            );

                            $group->delete(
                                '/remote/{id}',
                                Controller\Api\Stations\RemotesController::class . ':deleteAction'
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::RemoteRelays))
                        ->add(new Middleware\Permissions(StationPermissions::RemoteRelays, true));

                    // HLS Streams
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/hls_streams',
                                Controller\Api\Stations\HlsStreamsController::class . ':listAction'
                            )->setName('api:stations:hls_streams');

                            $group->post(
                                '/hls_streams',
                                Controller\Api\Stations\HlsStreamsController::class . ':createAction'
                            );

                            $group->get(
                                '/hls_stream/{id}',
                                Controller\Api\Stations\HlsStreamsController::class . ':getAction'
                            )->setName('api:stations:hls_stream');

                            $group->put(
                                '/hls_stream/{id}',
                                Controller\Api\Stations\HlsStreamsController::class . ':editAction'
                            );

                            $group->delete(
                                '/hls_stream/{id}',
                                Controller\Api\Stations\HlsStreamsController::class . ':deleteAction'
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::HlsStreams))
                        ->add(new Middleware\Permissions(StationPermissions::MountPoints, true));

                    // Playlist
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/playlists',
                                Controller\Api\Stations\PlaylistsController::class . ':listAction'
                            )->setName('api:stations:playlists');

                            $group->post(
                                '/playlists',
                                Controller\Api\Stations\PlaylistsController::class . ':createAction'
                            );

                            $group->post(
                                '/programs',
                                Controller\Api\Stations\Playlists\SaveProgramAction::class
                            )->setName('api:stations:programs:save');

                            $group->get(
                                '/playlists/schedule',
                                Controller\Api\Stations\PlaylistsController::class . ':scheduleAction'
                            )->setName('api:stations:playlists:schedule');

                            $group->get(
                                '/playlists/export-config',
                                Controller\Api\Stations\Playlists\ExportConfigAction::class
                            )->setName('api:stations:playlists:export_config');

                            $group->post(
                                '/playlists/import-config',
                                Controller\Api\Stations\Playlists\ImportConfigAction::class
                            )->setName('api:stations:playlists:import_config');

                            $group->group(
                                '/playlist/{id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\PlaylistsController::class . ':getAction'
                                    )->setName('api:stations:playlist');

                                    $group->put(
                                        '',
                                        Controller\Api\Stations\PlaylistsController::class . ':editAction'
                                    );

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\PlaylistsController::class . ':deleteAction'
                                    );

                                    $group->put(
                                        '/toggle',
                                        Controller\Api\Stations\Playlists\ToggleAction::class
                                    )->setName('api:stations:playlist:toggle');

                                    $group->post(
                                        '/play-once',
                                        Controller\Api\Stations\Playlists\PlayOnceAction::class
                                    )->setName('api:stations:playlist:play_once');

                                    $group->put(
                                        '/toggle-program',
                                        Controller\Api\Stations\Playlists\ToggleProgramAction::class
                                    )->setName('api:stations:playlist:toggle_program');

                                    $group->put(
                                        '/reshuffle',
                                        Controller\Api\Stations\Playlists\ReshuffleAction::class
                                    )->setName('api:stations:playlist:reshuffle');

                                    $group->get(
                                        '/order',
                                        Controller\Api\Stations\Playlists\GetOrderAction::class
                                    )->setName('api:stations:playlist:order');

                                    $group->put(
                                        '/order',
                                        Controller\Api\Stations\Playlists\PutOrderAction::class
                                    );

                                    $group->get(
                                        '/queue',
                                        Controller\Api\Stations\Playlists\GetQueueAction::class
                                    )->setName('api:stations:playlist:queue');

                                    $group->delete(
                                        '/queue',
                                        Controller\Api\Stations\Playlists\DeleteQueueAction::class
                                    );

                                    $group->post(
                                        '/clone',
                                        Controller\Api\Stations\Playlists\CloneAction::class
                                    )->setName('api:stations:playlist:clone');

                                    $group->post(
                                        '/import',
                                        Controller\Api\Stations\Playlists\ImportAction::class
                                    )->setName('api:stations:playlist:import');

                                    $group->get(
                                        '/export[/{format}]',
                                        Controller\Api\Stations\Playlists\ExportAction::class
                                    )->setName('api:stations:playlist:export');

                                    $group->get(
                                        '/export-config',
                                        Controller\Api\Stations\Playlists\ExportConfigAction::class
                                    )->setName('api:stations:playlist:export_config');

                                    $group->get(
                                        '/apply-to',
                                        Controller\Api\Stations\Playlists\GetApplyToAction::class
                                    )->setName('api:stations:playlist:applyto');

                                    $group->put(
                                        '/apply-to',
                                        Controller\Api\Stations\Playlists\PutApplyToAction::class
                                    );

                                    $group->delete(
                                        '/empty',
                                        Controller\Api\Stations\Playlists\EmptyAction::class
                                    )->setName('api:stations:playlist:empty');

                                    $group->put(
                                        '/members',
                                        Controller\Api\Stations\Playlists\PutMembersAction::class
                                    )->setName('api:stations:playlist:members');
                                }
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::Media))
                        ->add(new Middleware\Permissions(StationPermissions::Media, true));

                    // Reports
                    $group->get('/history', Controller\Api\Stations\HistoryAction::class)
                        ->setName('api:stations:history')
                        ->add(new Middleware\Permissions(StationPermissions::Reports, true));

                    $group->get('/listeners', Controller\Api\Stations\ListenersAction::class)
                        ->setName('api:listeners:index')
                        ->add(new Middleware\Permissions(StationPermissions::Reports, true));

                    $group->group(
                        '/reports',
                        function (RouteCollectorProxy $group) {
                            $group->group(
                                '/requests',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\Reports\RequestsController::class . ':listAction'
                                    )->setName('api:stations:reports:requests');

                                    $group->post(
                                        '/clear',
                                        Controller\Api\Stations\Reports\RequestsController::class . ':clearAction'
                                    )->setName('api:stations:reports:requests:clear');

                                    $group->delete(
                                        '/{request_id}',
                                        Controller\Api\Stations\Reports\RequestsController::class . ':deleteAction'
                                    )->setName('api:stations:reports:requests:delete');
                                }
                            )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                            $group->get(
                                '/overview/charts',
                                Controller\Api\Stations\Reports\Overview\ChartsAction::class
                            )->setName('api:stations:reports:overview-charts');

                            $group->get(
                                '/overview/best-and-worst',
                                Controller\Api\Stations\Reports\Overview\BestAndWorstAction::class
                            )->setName('api:stations:reports:best-and-worst');

                            $group->get(
                                '/overview/by-browser',
                                Controller\Api\Stations\Reports\Overview\ByBrowser::class
                            )->setName('api:stations:reports:by-browser');

                            $group->get(
                                '/overview/by-country',
                                Controller\Api\Stations\Reports\Overview\ByCountry::class
                            )->setName('api:stations:reports:by-country');

                            $group->get(
                                '/overview/by-stream',
                                Controller\Api\Stations\Reports\Overview\ByStream::class
                            )->setName('api:stations:reports:by-stream');

                            $group->get(
                                '/overview/by-client',
                                Controller\Api\Stations\Reports\Overview\ByClient::class
                            )->setName('api:stations:reports:by-client');

                            $group->get(
                                '/overview/by-listening-time',
                                Controller\Api\Stations\Reports\Overview\ByListeningTime::class
                            )->setName('api:stations:reports:by-listening-time');

                            $group->get(
                                '/soundexchange',
                                Controller\Api\Stations\Reports\SoundExchangeAction::class
                            )->setName('api:stations:reports:soundexchange');
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Reports, true));

                    // Streamers
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->group(
                                '/streamers',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\StreamersController::class . ':listAction'
                                    )->setName('api:stations:streamers');

                                    $group->post(
                                        '',
                                        Controller\Api\Stations\StreamersController::class . ':createAction'
                                    );

                                    $group->get(
                                        '/schedule',
                                        Controller\Api\Stations\StreamersController::class . ':scheduleAction'
                                    )->setName('api:stations:streamers:schedule');

                                    $group->get(
                                        '/broadcasts',
                                        Controller\Api\Stations\Streamers\BroadcastsController::class . ':listAction'
                                    )->setName('api:stations:streamers:broadcasts');

                                    $group->post(
                                        '/art',
                                        Controller\Api\Stations\Streamers\Art\PostArtAction::class
                                    )->setName('api:stations:streamers:new-art');
                                }
                            );

                            $group->group(
                                '/streamer/{id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\StreamersController::class . ':getAction'
                                    )->setName('api:stations:streamer');

                                    $group->put(
                                        '',
                                        Controller\Api\Stations\StreamersController::class . ':editAction'
                                    );

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\StreamersController::class . ':deleteAction'
                                    );

                                    $group->get(
                                        '/broadcasts',
                                        Controller\Api\Stations\Streamers\BroadcastsController::class . ':listAction'
                                    )->setName('api:stations:streamer:broadcasts');

                                    $group->map(
                                        ['PUT', 'POST'],
                                        '/broadcasts/batch',
                                        Controller\Api\Stations\Streamers\Broadcasts\BatchAction::class
                                    )->setName('api:stations:streamer:broadcasts:batch');

                                    $group->get(
                                        '/broadcast/{broadcast_id}/download',
                                        Controller\Api\Stations\Streamers\BroadcastsController::class
                                            . ':downloadAction'
                                    )->setName('api:stations:streamer:broadcast:download');

                                    $group->delete(
                                        '/broadcast/{broadcast_id}',
                                        Controller\Api\Stations\Streamers\BroadcastsController::class . ':deleteAction'
                                    )->setName('api:stations:streamer:broadcast:delete');

                                    $group->post(
                                        '/art',
                                        Controller\Api\Stations\Streamers\Art\PostArtAction::class
                                    )->setName('api:stations:streamer:art-internal');

                                    $group->delete(
                                        '/art',
                                        Controller\Api\Stations\Streamers\Art\DeleteArtAction::class
                                    );
                                }
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::Streamers))
                        ->add(new Middleware\Permissions(StationPermissions::Streamers, true));

                    $group->get('/status', Controller\Api\Stations\ServicesController::class . ':statusAction')
                        ->setName('api:stations:status')
                        ->add(new Middleware\Permissions(StationPermissions::View, true));

                    $group->post('/backend/{do}', Controller\Api\Stations\ServicesController::class . ':backendAction')
                        ->setName('api:stations:backend')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->post(
                        '/frontend/{do}',
                        Controller\Api\Stations\ServicesController::class . ':frontendAction'
                    )->setName('api:stations:frontend')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->post('/reload', Controller\Api\Stations\ServicesController::class . ':reloadAction')
                        ->setName('api:stations:reload')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    $group->post('/restart', Controller\Api\Stations\ServicesController::class . ':restartAction')
                        ->setName('api:stations:restart')
                        ->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Custom Fallback File
                    $group->group(
                        '/fallback',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '[/{do}]',
                                Controller\Api\Stations\Fallback\GetFallbackAction::class
                            )->setName('api:stations:fallback');

                            $group->post(
                                '',
                                Controller\Api\Stations\Fallback\PostFallbackAction::class
                            );

                            $group->delete(
                                '',
                                Controller\Api\Stations\Fallback\DeleteFallbackAction::class
                            );
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Webhook Extras
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '/webhooks',
                                Controller\Api\Stations\WebhooksController::class . ':listAction'
                            )->setName('api:stations:webhooks');

                            $group->post(
                                '/webhooks',
                                Controller\Api\Stations\WebhooksController::class . ':createAction'
                            );

                            $group->group(
                                '/webhook/{id}',
                                function (RouteCollectorProxy $group) {
                                    $group->get(
                                        '',
                                        Controller\Api\Stations\WebhooksController::class . ':getAction'
                                    )->setName('api:stations:webhook');

                                    $group->put(
                                        '',
                                        Controller\Api\Stations\WebhooksController::class . ':editAction'
                                    );

                                    $group->delete(
                                        '',
                                        Controller\Api\Stations\WebhooksController::class . ':deleteAction'
                                    );

                                    $group->post(
                                        '/clone',
                                        Controller\Api\Stations\WebhooksController::class . ':cloneAction'
                                    )->setName('api:stations:webhook:clone');

                                    $group->put(
                                        '/toggle',
                                        Controller\Api\Stations\Webhooks\ToggleAction::class
                                    )->setName('api:stations:webhook:toggle');

                                    $group->put(
                                        '/test',
                                        Controller\Api\Stations\Webhooks\TestAction::class
                                    )->setName('api:stations:webhook:test');

                                    $group->get(
                                        '/test-log/{path}',
                                        Controller\Api\Stations\Webhooks\TestLogAction::class
                                    )->setName('api:stations:webhook:test-log');
                                }
                            );
                        }
                    )->add(new Middleware\StationSupportsFeature(StationFeatures::Webhooks))
                        ->add(new Middleware\Permissions(StationPermissions::WebHooks, true));

                    // Custom Liquidsoap Configuration
                    $group->group(
                        '/liquidsoap-config',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '',
                                Controller\Api\Stations\LiquidsoapConfig\GetAction::class
                            )->setName('api:stations:liquidsoap-config');

                            $group->put(
                                '',
                                Controller\Api\Stations\LiquidsoapConfig\PutAction::class
                            );

                            $group->get(
                                '/export',
                                Controller\Api\Stations\LiquidsoapConfig\ExportAction::class
                            )->setName('api:stations:liquidsoap-config:export');

                            $group->post(
                                '/import',
                                Controller\Api\Stations\LiquidsoapConfig\ImportAction::class
                            )->setName('api:stations:liquidsoap-config:import');
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // StereoTool Configuration
                    $group->group(
                        '/stereo_tool_config',
                        function (RouteCollectorProxy $group) {
                            $group->get(
                                '[/{do}]',
                                Controller\Api\Stations\StereoTool\GetStereoToolConfigurationAction::class
                            )->setName('api:stations:stereo_tool_config');

                            $group->post(
                                '',
                                Controller\Api\Stations\StereoTool\PostStereoToolConfigurationAction::class
                            );

                            $group->post(
                                '/quick-install',
                                Controller\Api\Stations\StereoTool\QuickInstallAction::class
                            )->setName('api:stations:stereo_tool_config:quick_install');

                            $group->delete(
                                '',
                                Controller\Api\Stations\StereoTool\DeleteStereoToolConfigurationAction::class
                            );
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Broadcasting, true));

                    // Logs
                    $group->group(
                        '',
                        function (RouteCollectorProxy $group) {
                            $group->get('/logs', Controller\Api\Stations\LogsAction::class)
                                ->setName('api:stations:logs');

                            $group->get('/log/{log}', Controller\Api\Stations\LogsAction::class)
                                ->setName('api:stations:log');
                        }
                    )->add(new Middleware\Permissions(StationPermissions::Logs, true));

                    // Vue Properties
                    call_user_func(include(__DIR__ . '/api_station_vue.php'), $group);
                }
            )->add(Middleware\RequireLogin::class);
        }
    )->add(Middleware\RequireStation::class)
        ->add(Middleware\GetStation::class);
};
