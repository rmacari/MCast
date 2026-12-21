<template>
    <profile-header/>

    <div
        id="profile"
        class="d-flex flex-column gap-4"
    >
        <!-- Side-by-Side Live Studio Console (Left) + Upcoming Audio Queue (Right) -->
        <div
            v-if="stationData.hasStarted"
            class="row g-4 align-items-stretch"
        >
            <div :class="hasActiveBackend ? 'col-lg-6 d-flex flex-column' : 'col-12 d-flex flex-column'">
                <profile-now-playing class="h-100 mb-0"/>
            </div>
            <div
                v-if="hasActiveBackend"
                class="col-lg-6 d-flex flex-column"
            >
                <live-queue-panel class="h-100 mb-0"/>
            </div>
        </div>
        <div v-else>
            <now-playing-not-started-panel />
        </div>

        <!-- Compact 4-Column Control Strip -->
        <div class="row g-3 align-items-stretch mcast-control-strip">
            <div
                v-if="hasActiveFrontend"
                class="col-md-6 col-xl-3 d-flex flex-column"
            >
                <profile-frontend class="h-100 mb-0"/>
            </div>

            <div class="col-md-6 col-xl-3 d-flex flex-column">
                <profile-backend
                    v-if="hasActiveBackend"
                    class="h-100 mb-0"
                />
                <profile-backend-none
                    v-else
                    class="h-100 mb-0"
                />
            </div>

            <div
                v-if="hasActiveBackend"
                class="col-md-6 col-xl-3 d-flex flex-column"
            >
                <profile-requests class="h-100 mb-0"/>
            </div>

            <div
                v-if="hasActiveBackend"
                class="col-md-6 col-xl-3 d-flex flex-column"
            >
                <profile-streamers class="h-100 mb-0"/>
            </div>
        </div>

        <!-- Bottom 2-Column Clean Streams & Public Pages (toggled in System Settings, OFF by default) -->
        <div
            v-if="stationData.showStreamsPublicCards"
            class="row g-4"
        >
            <div class="col-lg-6 d-flex flex-column gap-4">
                <template v-if="stationData.hasStarted">
                    <profile-streams/>
                    <profile-schedule/>
                </template>
            </div>

            <div class="col-lg-6 d-flex flex-column gap-4">
                <profile-public-pages/>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import ProfileBackendNone from "~/components/Stations/Profile/BackendNonePanel.vue";
import ProfileBackend from "~/components/Stations/Profile/BackendPanel.vue";
import ProfileFrontend from "~/components/Stations/Profile/FrontendPanel.vue";
import ProfileHeader from "~/components/Stations/Profile/HeaderPanel.vue";
import LiveQueuePanel from "~/components/Stations/Profile/LiveQueuePanel.vue";
import NowPlayingNotStartedPanel from "~/components/Stations/Profile/NowPlayingNotStartedPanel.vue";
import ProfileNowPlaying from "~/components/Stations/Profile/NowPlayingPanel.vue";
import ProfilePublicPages from "~/components/Stations/Profile/PublicPagesPanel.vue";
import ProfileRequests from "~/components/Stations/Profile/RequestsPanel.vue";
import ProfileSchedule from "~/components/Stations/Profile/SchedulePanel.vue";
import ProfileStreamers from "~/components/Stations/Profile/StreamersPanel.vue";
import ProfileStreams from "~/components/Stations/Profile/StreamsPanel.vue";
import { BackendAdapters, FrontendAdapters } from "~/entities/ApiInterfaces.ts";
import { useStationData } from "~/functions/useStationQuery.ts";

const stationData = useStationData();

const hasActiveFrontend = computed(() => {
    return stationData.value.frontendType !== FrontendAdapters.Remote;
});

const hasActiveBackend = computed(() => {
    return stationData.value.backendType !== BackendAdapters.None;
});
</script>
