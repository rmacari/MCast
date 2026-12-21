import { RouteRecordRaw } from "vue-router";

export default function useStationsRoutes(): RouteRecordRaw[] {
    return [
        {
            path: "/station/:station_id",
            component: () => import("~/components/Stations/StationsLayout.vue"),
            children: [
                {
                    path: "",
                    component: () =>
                        import("~/components/Stations/Profile.vue"),
                    name: "stations:index",
                },
                {
                    path: "branding",
                    component: () =>
                        import("~/components/Stations/Branding.vue"),
                    name: "stations:branding",
                },
                {
                    path: "bulk-media",
                    component: () =>
                        import("~/components/Stations/BulkMedia.vue"),
                    name: "stations:bulk-media",
                },
                {
                    path: "fallback",
                    component: () =>
                        import("~/components/Stations/Fallback.vue"),
                    name: "stations:fallback",
                },
                {
                    path: "files/:path?",
                    component: () =>
                        import("~/components/Stations/MediaWrapper.vue"),
                    name: "stations:files:index",
                },
                {
                    path: "hls_streams",
                    component: () =>
                        import("~/components/Stations/HlsStreams.vue"),
                    name: "stations:hls_streams:index",
                },
                {
                    path: "ls_config",
                    component: () =>
                        import("~/components/Stations/LiquidsoapConfig.vue"),
                    name: "stations:util:ls_config",
                },
                {
                    path: "stereo_tool_config",
                    component: () =>
                        import("~/components/Stations/StereoToolConfig.vue"),
                    name: "stations:stereo_tool_config",
                },
                {
                    path: "ai-announcers",
                    component: () => import("~/components/Stations/AiAnnouncers.vue"),
                    name: "stations:ai_announcers",
                },
                {
                    path: "live-chat",
                    component: () => import("~/components/Stations/LiveChat.vue"),
                    name: "stations:live_chat",
                },
                {
                    path: "website",
                    component: () => import("~/components/Stations/Website.vue"),
                    name: "stations:website",
                },
                {
                    path: "external_processor",
                    component: () =>
                        import("~/components/Stations/ExternalProcessor.vue"),
                    name: "stations:external_processor",
                },
                {
                    path: "internal_processor",
                    component: () =>
                        import("~/components/Stations/InternalProcessor.vue"),
                    name: "stations:internal_processor",
                },
                {
                    path: "logs",
                    component: () => import("~/components/Stations/Logs.vue"),
                    name: "stations:logs",
                },
                {
                    path: "playlists",
                    component: () =>
                        import("~/components/Stations/Playlists.vue"),
                    name: "stations:playlists:index",
                },
                {
                    path: "podcasts",
                    component: () =>
                        import("~/components/Stations/Podcasts.vue"),
                    name: "stations:podcasts:index",
                },
                {
                    path: "podcast/:podcast_id",
                    component: () =>
                        import(
                            "~/components/Stations/PodcastEpisodesWrapper.vue"
                        ),
                    name: "stations:podcast:episodes",
                },
                {
                    path: "profile",
                    name: "stations:profile:index",
                    redirect: {
                        name: "stations:index",
                    },
                },
                {
                    path: "profile/edit",
                    name: "stations:profile:edit",
                    redirect: {
                        name: "stations:settings:index",
                    },
                },
                {
                    path: "mounts",
                    component: () => import("~/components/Stations/Mounts.vue"),
                    name: "stations:mounts:index",
                },
                {
                    path: "queue",
                    component: () => import("~/components/Stations/Queue.vue"),
                    name: "stations:queue:index",
                },
                {
                    path: "remotes",
                    component: () =>
                        import("~/components/Stations/Remotes.vue"),
                    name: "stations:remotes:index",
                },
                {
                    path: "reports/overview",
                    component: () =>
                        import("~/components/Stations/Reports/Overview.vue"),
                    name: "stations:reports:overview",
                },
                {
                    path: "reports/timeline",
                    component: () =>
                        import("~/components/Stations/Reports/Timeline.vue"),
                    name: "stations:reports:timeline",
                },
                {
                    path: "reports/listeners",
                    component: () =>
                        import("~/components/Stations/Reports/Listeners.vue"),
                    name: "stations:reports:listeners",
                },
                {
                    path: "reports/soundexchange",
                    component: () =>
                        import(
                            "~/components/Stations/Reports/SoundExchange.vue"
                        ),
                    name: "stations:reports:soundexchange",
                },
                {
                    path: "reports/requests",
                    component: () =>
                        import("~/components/Stations/Reports/Requests.vue"),
                    name: "stations:reports:requests",
                },
                {
                    path: "reports/music-thermometer",
                    component: () =>
                        import("~/components/Stations/Reports/MusicThermometer.vue"),
                    name: "stations:reports:music_thermometer",
                },
                {
                    path: "restart",
                    component: () =>
                        import("~/components/Stations/Restart.vue"),
                    name: "stations:restart:index",
                },
                {
                    path: "public-player",
                    component: () =>
                        import("~/components/Stations/PublicPlayerSettings.vue"),
                    name: "stations:public_player_settings",
                },
                {
                    path: "settings",
                    component: () =>
                        import("~/components/Stations/Settings.vue"),
                    name: "stations:settings:index",
                },
                {
                    path: "sftp_users",
                    component: () =>
                        import("~/components/Stations/SftpUsers.vue"),
                    name: "stations:sftp_users:index",
                },
                {
                    path: "streamers",
                    component: () =>
                        import("~/components/Stations/Streamers.vue"),
                    name: "stations:streamers:index",
                },
                {
                    path: "webhooks",
                    component: () =>
                        import("~/components/Stations/Webhooks.vue"),
                    name: "stations:webhooks:index",
                },
            ],
        },
    ];
}
