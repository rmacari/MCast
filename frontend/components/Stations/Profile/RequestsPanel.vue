<template>
    <section
        class="card mcast-ctrl-card"
        role="region"
        aria-labelledby="hdr_song_requests"
    >
        <div class="mcast-ctrl-head">
            <div class="mcast-ctrl-title-wrap">
                <div class="mcast-ctrl-icon">
                    <icon-ic-queue-music/>
                </div>
                <div class="min-w-0">
                    <h3
                        id="hdr_song_requests"
                        class="mcast-ctrl-title mb-0"
                    >
                        {{ $gettext('Requests') }}
                    </h3>
                    <div class="mcast-ctrl-sub">{{ $gettext('Listener song requests') }}</div>
                </div>
            </div>
            <span
                class="mcast-status-pill"
                :class="stationData.enableRequests ? 'is-on' : 'is-off'"
            >
                <span class="mcast-status-dot"/>
                {{ stationData.enableRequests ? $gettext('Active') : $gettext('Inactive') }}
            </span>
        </div>

        <div class="mcast-ctrl-meta">
            {{ stationData.enableRequests ? $gettext('Listeners can request songs from the player') : $gettext('Song requests disabled on the public player') }}
        </div>

        <div
            v-if="userAllowedForStation(StationPermissions.Broadcasting) || userAllowedForStation(StationPermissions.Profile)"
            class="mcast-ctrl-actions"
        >
            <template v-if="stationData.enableRequests">
                <button
                    v-if="userAllowedForStation(StationPermissions.Broadcasting)"
                    type="button"
                    class="mcast-ctrl-btn is-primary"
                    @click="openRequestsModal"
                >
                    <icon-ic-assignment/>
                    <span>{{ $gettext('View') }}</span>
                </button>
                <button
                    v-if="userAllowedForStation(StationPermissions.Profile)"
                    type="button"
                    class="mcast-ctrl-btn is-danger"
                    @click="toggleRequests"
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
                    @click="toggleRequests"
                >
                    <icon-ic-check/>
                    <span>{{ $gettext('Enable') }}</span>
                </button>
            </template>
        </div>
    </section>

    <div
        v-if="modalOpen"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1085;"
        @click.self="modalOpen = false"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <h5 class="modal-title mb-0 fw-bold">
                        {{ $gettext('Song Requests') }} — {{ stationData.name }}
                    </h5>
                    <button
                        type="button"
                        class="btn-close"
                        :aria-label="$gettext('Close')"
                        @click="modalOpen = false"
                    />
                </div>
                <div class="modal-body p-0" style="min-height: 220px; max-height: 55vh;">
                    <div v-if="loadingRequests" class="text-center py-5">
                        <div class="spinner-border text-primary" role="status" />
                    </div>
                    <div v-else-if="!requestsList.length" class="p-5 text-center small text-body-secondary">
                        {{ $gettext('No song requests yet.') }}
                    </div>
                    <div v-else class="list-group list-group-flush">
                        <div
                            v-for="req in requestsList"
                            :key="req.id"
                            class="list-group-item d-flex align-items-center justify-content-between gap-3 py-2 px-3"
                            style="background: transparent; border-color: var(--mc-border);"
                        >
                            <div class="min-w-0">
                                <div class="fw-semibold small text-truncate">
                                    {{ req.track?.song?.title || req.track?.song?.text || $gettext('Unknown Track') }}
                                </div>
                                <div class="small text-body-secondary text-truncate">
                                    <span v-if="req.track?.song?.artist">{{ req.track.song.artist }} · </span>
                                    <span>{{ formatDate(req.timestamp) }}</span>
                                    <span v-if="req.ip"> · {{ req.ip }}</span>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                <span
                                    v-if="req.played_at"
                                    class="badge rounded-pill"
                                    style="background: var(--mc-live-soft); color: var(--mc-live);"
                                >
                                    {{ $gettext('Played') }}
                                </span>
                                <template v-else>
                                    <span
                                        class="badge rounded-pill"
                                        style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                                    >
                                        {{ $gettext('Queued') }}
                                    </span>
                                    <button
                                        v-if="req.links?.delete"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger py-0 px-2"
                                        @click="deleteRequest(req.links.delete)"
                                    >
                                        {{ $gettext('Remove') }}
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
                <div
                    class="modal-footer justify-content-between"
                    style="background: var(--mc-surface-2); border-color: var(--mc-border);"
                >
                    <router-link
                        class="btn btn-sm btn-outline-primary"
                        :to="{ name: 'stations:reports:requests' }"
                        @click="modalOpen = false"
                    >
                        {{ $gettext('Full Report') }} ↗
                    </router-link>
                    <div class="d-flex gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            :disabled="loadingRequests"
                            @click="loadRequests"
                        >
                            ↻ {{ $gettext('Refresh') }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary"
                            @click="modalOpen = false"
                        >
                            {{ $gettext('Close') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import useToggleFeature from "~/components/Stations/Profile/useToggleFeature";
import { StationPermissions } from "~/entities/ApiInterfaces.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";
import IconIcAssignment from "~icons/ic/baseline-assignment";
import IconIcCheck from "~icons/ic/baseline-check";
import IconIcClose from "~icons/ic/baseline-close";
import IconIcQueueMusic from "~icons/ic/baseline-queue-music";

interface StationRequestRow {
    id: number;
    timestamp?: number;
    played_at?: number;
    ip?: string;
    track?: {
        song?: {
            title?: string;
            artist?: string;
            text?: string;
        };
    };
    links?: {
        delete?: string;
    };
}

const stationData = useStationData();
const { userAllowedForStation } = useUserAllowedForStation();
const { axios } = useAxios();
const { notifySuccess } = useNotify();
const { $gettext } = useTranslate();

const toggleRequests = useToggleFeature(
    "enable_requests",
    computed(() => stationData.value.enableRequests),
);

const modalOpen = ref(false);
const loadingRequests = ref(false);
const requestsList = ref<StationRequestRow[]>([]);

const loadRequests = async () => {
    if (!stationData.value?.id) {
        return;
    }
    loadingRequests.value = true;
    try {
        const { data } = await axios.get<StationRequestRow[] | { rows?: StationRequestRow[] }>(
            `/api/station/${stationData.value.id}/reports/requests`,
        );
        requestsList.value = Array.isArray(data)
            ? data
            : Array.isArray(data?.rows)
              ? data.rows
              : [];
    } finally {
        loadingRequests.value = false;
    }
};

const openRequestsModal = () => {
    modalOpen.value = true;
    loadRequests();
};

const deleteRequest = async (deleteUrl: string) => {
    await axios.delete(deleteUrl);
    notifySuccess($gettext("Song request removed."));
    await loadRequests();
};

const formatDate = (ts?: number): string => {
    if (!ts) {
        return "";
    }
    try {
        return new Date(ts * 1000).toLocaleString([], {
            day: "2-digit",
            month: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
        });
    } catch {
        return "";
    }
};
</script>
