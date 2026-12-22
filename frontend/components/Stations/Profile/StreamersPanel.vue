<template>
    <section
        class="card mcast-ctrl-card"
        role="region"
        aria-labelledby="hdr_streamers"
    >
        <div class="mcast-ctrl-head">
            <div class="mcast-ctrl-title-wrap">
                <div class="mcast-ctrl-icon">
                    <icon-ic-mic/>
                </div>
                <div class="min-w-0">
                    <h3
                        id="hdr_streamers"
                        class="mcast-ctrl-title mb-0"
                    >
                        {{ $gettext('Live / DJs') }}
                    </h3>
                    <div class="mcast-ctrl-sub">{{ $gettext('Overrides AutoDJ') }}</div>
                </div>
            </div>
            <span
                class="mcast-status-pill"
                :class="stationData.enableStreamers ? 'is-on' : 'is-off'"
            >
                <span class="mcast-status-dot"/>
                {{ stationData.enableStreamers ? $gettext('Active') : $gettext('Inactive') }}
            </span>
        </div>

        <div class="mcast-ctrl-meta">
            {{ stationData.enableStreamers ? $gettext('External studio / live DJs enabled (takes over on air)') : $gettext('Enable for DJs or external studio to take over on air completely') }}
        </div>

        <div
            v-if="(stationData.enableStreamers && (stationData.enablePublicPages || userAllowedForStation(StationPermissions.Streamers))) || userAllowedForStation(StationPermissions.Profile)"
            class="mcast-ctrl-actions"
        >
            <template v-if="stationData.enableStreamers">
                <router-link
                    v-if="userAllowedForStation(StationPermissions.Streamers)"
                    class="mcast-ctrl-btn is-primary text-decoration-none"
                    :to="{name: 'stations:streamers:index'}"
                >
                    <icon-ic-settings/>
                    <span>{{ $gettext('Manage') }}</span>
                </router-link>
                <a
                    v-if="stationData.enablePublicPages"
                    :href="stationData.webDjUrl"
                    target="_blank"
                    class="mcast-ctrl-btn is-icon text-decoration-none"
                    :title="$gettext('Web DJ')"
                >
                    <icon-ic-mic/>
                </a>
                <button
                    v-if="userAllowedForStation(StationPermissions.Profile)"
                    type="button"
                    class="mcast-ctrl-btn is-danger"
                    @click="toggleStreamers"
                >
                    <icon-ic-close/>
                    <span>{{ $gettext('Disable') }}</span>
                </button>
            </template>
            <template v-else>
                <button
                    v-if="userAllowedForStation(StationPermissions.Profile)"
                    type="button"
                    class="mcast-ctrl-btn is-success"
                    @click="toggleStreamers"
                >
                    <icon-ic-check/>
                    <span>{{ $gettext('Enable') }}</span>
                </button>
            </template>
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed } from "vue";
import useToggleFeature from "~/components/Stations/Profile/useToggleFeature";
import { StationPermissions } from "~/entities/ApiInterfaces.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import IconIcCheck from "~icons/ic/baseline-check";
import IconIcClose from "~icons/ic/baseline-close";
import IconIcMic from "~icons/ic/baseline-mic";
import IconIcSettings from "~icons/ic/baseline-settings";

const stationData = useStationData();

const { userAllowedForStation } = useUserAllowedForStation();

const toggleStreamers = useToggleFeature(
    "enable_streamers",
    computed(() => stationData.value.enableStreamers),
);
</script>
