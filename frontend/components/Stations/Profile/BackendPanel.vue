<template>
    <section
        id="profile-backend"
        class="card mcast-ctrl-card"
        role="region"
        aria-labelledby="hdr_backend"
    >
        <div class="mcast-ctrl-head">
            <div class="mcast-ctrl-title-wrap">
                <div class="mcast-ctrl-icon">
                    <icon-ic-tune/>
                </div>
                <div class="min-w-0">
                    <h3
                        id="hdr_backend"
                        class="mcast-ctrl-title mb-0"
                    >
                        {{ $gettext('AutoDJ') }}
                    </h3>
                    <div class="mcast-ctrl-sub">{{ backendName }}</div>
                </div>
            </div>
            <span
                class="mcast-status-pill"
                :class="profileData.services.backendRunning ? 'is-on' : 'is-off'"
            >
                <span class="mcast-status-dot"/>
                {{ profileData.services.backendRunning ? $gettext('Online') : $gettext('Stopped') }}
            </span>
        </div>

        <div class="mcast-ctrl-meta">
            {{ stationData.useManualAutoDj ? $gettext('Modo manual ativo') : $gettext('Programação automática ativa') }}
        </div>

        <div
            v-if="userAllowedForStation(StationPermissions.Broadcasting) && stationData.hasStarted"
            class="mcast-ctrl-actions"
        >
            <button
                type="button"
                class="mcast-ctrl-btn"
                @click="doRestart()"
            >
                <icon-ic-update/>
                <span>{{ $gettext('Restart') }}</span>
            </button>
            <button
                v-if="!profileData.services.backendRunning"
                type="button"
                class="mcast-ctrl-btn is-success"
                @click="doStart()"
            >
                <icon-ic-play-arrow/>
                <span>{{ $gettext('Start') }}</span>
            </button>
            <button
                v-if="profileData.services.backendRunning"
                type="button"
                class="mcast-ctrl-btn is-danger"
                @click="doStop()"
            >
                <icon-ic-stop/>
                <span>{{ $gettext('Stop') }}</span>
            </button>
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import useMakeApiCall from "~/components/Stations/Profile/useMakeApiCall.ts";
import { useStationProfileData } from "~/components/Stations/Profile/useProfileQuery.ts";
import {
    BackendAdapters,
    StationPermissions,
} from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import { useTranslate } from "~/vendor/gettext";
import IconIcPlayArrow from "~icons/ic/baseline-play-arrow";
import IconIcStop from "~icons/ic/baseline-stop";
import IconIcTune from "~icons/ic/baseline-tune";
import IconIcUpdate from "~icons/ic/baseline-update";

const stationData = useStationData();
const profileData = useStationProfileData();

const { userAllowedForStation } = useUserAllowedForStation();

const { getStationApiUrl } = useApiRouter();

const backendRestartUri = getStationApiUrl("/backend/restart");
const backendStartUri = getStationApiUrl("/backend/start");
const backendStopUri = getStationApiUrl("/backend/stop");

const backendName = computed(() => {
    if (stationData.value.backendType === BackendAdapters.Liquidsoap) {
        return "Liquidsoap";
    }
    return "";
});

const { $gettext } = useTranslate();

const doRestart = useMakeApiCall(backendRestartUri, {
    title: $gettext("Restart service?"),
    confirmButtonText: $gettext("Restart"),
});

const doStart = useMakeApiCall(backendStartUri, {
    title: $gettext("Start service?"),
    confirmButtonText: $gettext("Start"),
    confirmButtonClass: "btn-success",
});

const doStop = useMakeApiCall(backendStopUri, {
    title: $gettext("Stop service?"),
    confirmButtonText: $gettext("Stop"),
    confirmButtonClass: "btn-danger",
});
</script>
