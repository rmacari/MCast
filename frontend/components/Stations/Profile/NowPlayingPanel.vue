<template>
    <card-page
        id="profile-nowplaying"
        class="nowplaying h-100 d-flex flex-column"
        header-id="hdr_now_playing"
    >
        <template #header="{id}">
            <div class="d-flex align-items-center gap-2">
                <div v-if="profileData.station.listen_url" class="flex-shrink-0">
                    <play-button
                        class="btn-xl btn-link p-1"
                        style="color: var(--mc-primary);"
                        :stream="{
                            url: profileData.station.listen_url,
                            title: stationData.name,
                            isStream: true
                        }"
                    />
                </div>
                <h3
                    :id="id"
                    class="flex-shrink-0 card-title my-0 text-nowrap"
                >
                    {{ $gettext('On the Air') }}
                </h3>
                <div class="flex-fill d-flex align-items-center justify-content-end gap-1 flex-nowrap overflow-x-auto">
                    <router-link
                        v-if="isLiquidsoap"
                        :to="{ name: 'stations:external_processor' }"
                        class="mcast-clive-pill text-decoration-none"
                        :class="stereoToolPillClass"
                        :title="stereoToolTooltip"
                    >
                        <span class="mcast-clive-led" aria-hidden="true" />
                        <span>{{ stereoToolBadgeLabel }}</span>
                    </router-link>
                    <router-link
                        v-if="isLiquidsoap"
                        :to="{ name: 'stations:external_processor' }"
                        class="mcast-clive-pill text-decoration-none"
                        :class="isCliveBypass ? 'is-bypass' : (isCliveOn ? 'is-on' : 'is-off')"
                        :title="isCliveBypass
                            ? $gettext('Clive in Auto-Bypass — audio on internal processing (Stereo Tool)')
                            : (isCliveOn
                                ? $gettext('Audio being processed by Clive Audio Processor')
                                : $gettext('Clive audio processing off'))"
                    >
                        <span class="mcast-clive-led" aria-hidden="true" />
                        <span>{{ cliveBadgeLabel }}</span>
                    </router-link>
                    <router-link
                        v-if="userAllowedForStation(StationPermissions.Reports)"
                        :to="{name: 'stations:reports:listeners'}"
                        :title="$gettext('Listener Report')"
                        class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill text-decoration-none border flex-shrink-0 text-nowrap"
                        style="background: var(--mc-surface-2); border-color: var(--mc-border) !important; color: var(--mc-text); font-size: 0.75rem;"
                    >
                        <icon-ic-headphones class="align-middle" style="color: var(--mc-primary);"/>
                        <span class="fw-semibold">
                            {{ langListeners }}
                        </span>
                        <span style="color: var(--mc-muted);">
                            · {{ np.listeners?.unique ?? 0 }} {{ $gettext('Unique') }}
                        </span>
                        <icon-ic-assignment class="sm" style="color: var(--mc-primary);"/>
                    </router-link>
                    <div
                        v-else
                        class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill border flex-shrink-0 text-nowrap"
                        style="background: var(--mc-surface-2); border-color: var(--mc-border) !important; color: var(--mc-text); font-size: 0.75rem;"
                    >
                        <icon-ic-headphones class="align-middle" style="color: var(--mc-primary);"/>
                        <span class="fw-semibold">
                            {{ langListeners }}
                        </span>
                        <span style="color: var(--mc-muted);">
                            · {{ np.listeners?.unique ?? 0 }} {{ $gettext('Unique') }}
                        </span>
                    </div>
                </div>
            </div>
        </template>

        <div v-if="aiAlert?.active" class="mcast-ai-alert-banner mx-3 mt-3 mb-1" role="alert">
            <div class="d-flex align-items-start gap-2 flex-grow-1 min-w-0">
                <span class="mcast-ai-alert-icon" aria-hidden="true">⚠️</span>
                <div class="min-w-0">
                    <div class="fw-bold small text-danger-emphasis">
                        {{ $gettext('Locutor IA com falha') }} ({{ aiAlert.announcer }}) — {{ aiAlert.count }} {{ $gettext('falhas seguidas') }}
                    </div>
                    <div class="small text-body text-break">{{ aiAlert.error }}</div>
                    <div v-if="aiAlert.created_at" class="text-danger-emphasis opacity-75" style="font-size: 0.72rem;">
                        {{ $gettext('Last attempt:') }} {{ aiAlert.created_at }} · {{ $gettext('Clears automatically when the next speech is generated.') }}
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-light text-nowrap"
                    :disabled="testingAiAlert"
                    @click="testAndClearAiAlert"
                >
                    {{ testingAiAlert ? $gettext('Testando...') : $gettext('↻ Testar e Limpar Alerta') }}
                </button>
                <router-link
                    :to="{ name: 'stations:ai_announcers' }"
                    class="btn btn-sm btn-danger text-nowrap"
                >
                    {{ $gettext('Configurar Locutores IA') }} →
                </router-link>
            </div>
        </div>

        <div
            v-if="activeProgram"
            class="mcast-program-banner d-flex align-items-center justify-content-between gap-2 px-4 py-2"
        >
            <div class="d-flex align-items-center gap-2 min-w-0">
                <span class="mcast-program-pill text-uppercase">
                    {{ $gettext('Programa') }}
                </span>
                <span class="fw-bold text-truncate mcast-program-name">
                    🎙️ {{ activeProgram.name }}
                </span>
            </div>
            <span
                v-if="activeProgram.timeRange"
                class="small font-monospace flex-shrink-0 mcast-program-time"
            >
                {{ activeProgram.timeRange }}
            </span>
        </div>

        <div class="card-body py-4 d-flex flex-column justify-content-center position-relative" style="min-height: 230px; min-width: 0; overflow: hidden;">
            <div
                v-if="showCountdown"
                class="mcast-last-seconds"
                :class="[`is-${countdownSize}`, `is-${countdownColor}`, { 'is-frame': countdownFrame }]"
                aria-hidden="true"
            >{{ countdownDisplay }}</div>
            <div class="d-flex align-items-center gap-4" style="min-width: 0;">
                <a
                    v-lightbox
                    :href="effectiveArtUrl"
                    target="_blank"
                    class="flex-shrink-0"
                >
                    <img
                        class="rounded-3 shadow-sm border"
                        :src="effectiveArtUrl"
                        :alt="$gettext('Album Art')"
                        style="width: 140px; height: 140px; object-fit: cover;"
                        @error="onArtError"
                    >
                </a>

                <div class="flex-fill min-w-0" style="min-width: 0; overflow: hidden;">
                    <div
                        v-if="np.live?.is_live"
                        class="mb-2"
                    >
                        <span
                            class="badge rounded-pill d-inline-flex align-items-center gap-1"
                            style="background: var(--mc-live-soft); color: var(--mc-live);"
                        >
                            <icon-ic-mic class="sm"/>
                            {{ $gettext('Live') }}: {{ np.live?.streamer_name }}
                        </span>
                    </div>

                    <div
                        v-if="np.now_playing?.playlist"
                        class="mb-2"
                    >
                        <playlist-source-badge
                            :chain="np.now_playing.playlist_chain"
                            :playlist-name="np.now_playing.playlist"
                            :source="np.now_playing.playlist_source"
                        />
                    </div>

                    <div v-if="!np.is_online">
                        <h4 class="m-0 text-muted fw-bold">
                            {{ stationData.offlineText ?? $gettext('Station Offline') }}
                        </h4>
                    </div>
                    <div v-else-if="displayTitle">
                        <h4
                            class="m-0 fw-bold"
                            style="line-height: 1.25; font-size: 1.15rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word;"
                        >
                            {{ parsedTitle.main }}
                        </h4>
                        <div
                            v-if="parsedTitle.extra"
                            class="small text-body-secondary text-truncate"
                            style="font-size: 0.82rem; opacity: 0.85;"
                        >
                            {{ parsedTitle.extra }}
                        </div>
                        <div class="text-body-secondary text-truncate mt-1">
                            {{ displayArtist }}
                        </div>
                    </div>
                    <div v-else>
                        <h4
                            class="m-0 fw-bold"
                            style="line-height: 1.25; font-size: 1.15rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; word-break: break-word;"
                        >
                            {{ np.now_playing?.song?.text ?? '' }}
                        </h4>
                    </div>

                    <div
                        v-if="currentTrackElapsedDisplay"
                        class="mt-3"
                    >
                        <div class="progress" style="height: 6px;">
                            <div
                                class="progress-bar"
                                role="progressbar"
                                :style="{
                                    width: currentTrackPercent + '%',
                                    backgroundColor: 'var(--mc-primary)',
                                    transition: 'width 0.85s linear'
                                }"
                            />
                        </div>
                        <div class="d-flex justify-content-between small text-body-secondary mt-1">
                            <span>{{ currentTrackElapsedDisplay }}</span>
                            <span>{{ currentTrackDurationDisplay }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <template
            v-if="isLiquidsoap && userAllowedForStation(StationPermissions.Broadcasting)"
            #footer_actions
        >
            <div class="mcast-broadcast-actions">
                <button
                    v-if="!np.live?.is_live"
                    id="btn_skip_song"
                    type="button"
                    class="btn mcast-action-btn"
                    @click="doSkipSong()"
                >
                    <icon-ic-skip-next aria-hidden="true" />

                    <span>
                        {{ $gettext('Skip Song') }}
                    </span>
                </button>
                <button
                    v-if="np.live?.is_live"
                    id="btn_disconnect_streamer"
                    type="button"
                    class="btn mcast-action-btn"
                    @click="doDisconnectStreamer()"
                >
                    <icon-ic-volume-off aria-hidden="true" />

                    <span>
                        {{ $gettext('Disconnect Streamer') }}
                    </span>
                </button>
                <button
                    id="btn_update_metadata"
                    type="button"
                    class="btn mcast-action-btn"
                    @click="updateMetadata()"
                >
                    <icon-ic-update aria-hidden="true" />

                    <span>
                        {{ $gettext('Update Metadata') }}
                    </span>
                </button>
                <span
                    class="mcast-talkover-wrap"
                    :class="{ 'is-disabled-hint': !isCliveOn }"
                    :title="isCliveOn
                        ? $gettext('Open microphone controls')
                        : $gettext('Available only when Clive is ON for this station')"
                    :data-tooltip="!isCliveOn
                        ? $gettext('Available only when Clive is ON for this station')
                        : undefined"
                >
                    <button
                        id="btn_talkover"
                        type="button"
                        class="btn mcast-action-btn w-100"
                        :class="{ 'is-active': showTalkOver }"
                        :aria-expanded="showTalkOver"
                        aria-controls="talkover-panel"
                        :disabled="!isCliveOn"
                        @click="showTalkOver = !showTalkOver"
                    >
                        <icon-ic-mic aria-hidden="true" />
                        <span>{{ $gettext('Talk on Air') }}</span>
                    </button>
                </span>
            </div>
        </template>

        <div v-if="showTalkOver" id="talkover-panel" class="px-3 pb-3">
            <talk-over-drawer @close="showTalkOver = false" />
        </div>
    </card-page>

    <template v-if="isLiquidsoap && userAllowedForStation(StationPermissions.Broadcasting)">
        <update-metadata-modal
            ref="$updateMetadataModal"
            @updated="onMetadataUpdated"
        />
    </template>
</template>

<script setup lang="ts">
import { toRefs } from "@vueuse/core";
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef, watch } from "vue";
import PlayButton from "~/components/Common/Audio/PlayButton.vue";
import CardPage from "~/components/Common/CardPage.vue";
import PlaylistSourceBadge from "~/components/Stations/Common/PlaylistSourceBadge.vue";
import TalkOverDrawer from "~/components/Stations/Profile/TalkOverDrawer.vue";
import UpdateMetadataModal from "~/components/Stations/Profile/UpdateMetadataModal.vue";
import useMakeApiCall from "~/components/Stations/Profile/useMakeApiCall.ts";
import { useStationProfileData } from "~/components/Stations/Profile/useProfileQuery.ts";
import {
    BackendAdapters,
    StationPermissions,
} from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useNowPlaying from "~/functions/useNowPlaying";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useTheme } from "~/functions/theme";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import { useLightbox } from "~/vendor/lightbox";
import IconIcAssignment from "~icons/ic/baseline-assignment";
import IconIcHeadphones from "~icons/ic/baseline-headphones";
import IconIcMic from "~icons/ic/baseline-mic";
import IconIcSkipNext from "~icons/ic/baseline-skip-next";
import IconIcUpdate from "~icons/ic/baseline-update";
import IconIcVolumeOff from "~icons/ic/baseline-volume-off";

const stationData = useStationData();
const profileData = useStationProfileData();
const { nowPlayingProps } = toRefs(profileData);

const DEFAULT_ALBUM_ART = "/static/img/generic_song.jpg";
const artLoadFailed = ref(false);
const normalizeStationArtUrl = (raw?: string | null): string | null => {
    if (!raw) {
        return null;
    }
    if (raw.startsWith("/")) {
        return raw;
    }
    try {
        const parsed = new URL(raw, window.location.origin);
        const isLocalStationAsset = /^\/(api\/station\/[^/]+\/art\/|static\/)/.test(parsed.pathname);
        if (isLocalStationAsset && parsed.hostname === window.location.hostname) {
            return `${parsed.pathname}${parsed.search}${parsed.hash}`;
        }
    } catch {
        // Keep raw URL if unparseable; @error handles load failures.
    }
    return raw;
};
const effectiveArtUrl = computed(() => {
    const normalized = normalizeStationArtUrl(np.value.now_playing?.song?.art);
    return !artLoadFailed.value && normalized ? normalized : DEFAULT_ALBUM_ART;
});
const onArtError = () => {
    artLoadFailed.value = true;
};

const { userAllowedForStation } = useUserAllowedForStation();
const { axios } = useAxios();

const { getStationApiUrl } = useApiRouter();

const backendSkipSongUri = getStationApiUrl("/backend/skip");
const backendDisconnectStreamerUri = getStationApiUrl("/backend/disconnect");
const externalProcessorUri = getStationApiUrl("/external-processor");
const scheduleUri = getStationApiUrl("/schedule");

const {
    np,
    currentTrackPercent,
    currentTrackDuration,
    currentTrackElapsed,
    currentTrackDurationDisplay,
    currentTrackElapsedDisplay,
} = useNowPlaying(nowPlayingProps);

watch(
    () => [np.value.now_playing?.song?.id, np.value.now_playing?.song?.art],
    () => {
        artLoadFailed.value = false;
    },
);

const manualMetaOverride = ref<{ songId: string; title: string; artist: string } | null>(null);

watch(
    () => np.value?.now_playing?.sh_id,
    () => {
        manualMetaOverride.value = null;
    }
);

const displayTitle = computed(() => {
    const currentId = String(np.value?.now_playing?.sh_id ?? "");
    if (manualMetaOverride.value && manualMetaOverride.value.songId === currentId) {
        return manualMetaOverride.value.title;
    }
    return np.value?.now_playing?.song?.title ?? "";
});

const displayArtist = computed(() => {
    const currentId = String(np.value?.now_playing?.sh_id ?? "");
    if (manualMetaOverride.value && manualMetaOverride.value.songId === currentId) {
        return manualMetaOverride.value.artist;
    }
    return np.value?.now_playing?.song?.artist ?? "";
});

const countdownSeconds = computed(() =>
    Math.max(5, Math.min(99, Number(profileData.value?.station?.dashboard_countdown_seconds ?? 30))),
);

const remainingSeconds = computed<number | null>(() => {
    const duration = Number(currentTrackDuration.value ?? 0);
    const elapsed = Number(currentTrackElapsed.value ?? 0);
    if (!duration) {
        return null;
    }
    if (elapsed >= duration) {
        return 0;
    }
    return Math.max(0, Math.ceil(duration - elapsed));
});

const countdownEnabled = computed(
    () => profileData.value?.station?.dashboard_countdown_enabled !== false,
);

const showCountdown = computed(
    () =>
        countdownEnabled.value
        && (finishHold.value
            || (remainingSeconds.value !== null
                && remainingSeconds.value > 0
                && remainingSeconds.value <= countdownSeconds.value)),
);

const theme = useTheme();

const countdownColor = computed(() => {
    const configured = String(profileData.value?.station?.dashboard_countdown_color ?? "white");
    // White is invisible on the light theme; switch to red automatically there.
    if ("white" === configured && theme.isLight) {
        return "red";
    }
    return "red" === configured ? "red" : "white";
});

const countdownSize = computed(() => {
    const size = String(profileData.value?.station?.dashboard_countdown_size ?? "medium");
    return ["small", "medium", "large"].includes(size) ? size : "medium";
});

const countdownDisplay = computed(() => {
    if (finishHold.value) {
        return "00";
    }
    const total = Math.max(0, Math.min(99, remainingSeconds.value ?? 0));
    return String(total).padStart(2, "0");
});

const finishHold = ref(false);
let finishTimer: ReturnType<typeof setTimeout> | null = null;

watch(remainingSeconds, (value, previous) => {
    if (value !== 0 || previous === 0 || finishHold.value) {
        return;
    }
    finishHold.value = true;
    if (finishTimer !== null) {
        clearTimeout(finishTimer);
    }
    finishTimer = setTimeout(() => {
        finishHold.value = false;
        finishTimer = null;
    }, 3000);
});

onBeforeUnmount(() => {
    if (finishTimer !== null) {
        clearTimeout(finishTimer);
    }
});

const countdownFrame = computed(
    () => profileData.value?.station?.dashboard_countdown_frame_enabled === true,
);

const parsedTitle = computed(() => {
    const raw = (displayTitle.value || "").trim();
    const match = raw.match(/^(.+?)\s+([(\[][^)\]]+[)\]])$/);
    if (match) {
        return { main: match[1].trim(), extra: match[2].trim() };
    }
    return { main: raw, extra: "" };
});

const isLiquidsoap = computed(() => {
    return stationData.value.backendType === BackendAdapters.Liquidsoap;
});

const isCliveOn = ref(false);
const isCliveBypass = ref(false);
const cliveBypassProgress = ref("");
const isStereoToolActive = ref(false);
const isStereoToolNeedsRestart = ref(false);
const stereoToolVersion = ref<string | null>(null);
const aiAlert = ref<{
    active: boolean;
    count?: number;
    announcer?: string;
    error?: string;
    created_at?: string;
} | null>(null);
const cliveBadgeLabel = computed(() => {
    if (isCliveBypass.value) {
        return cliveBypassProgress.value
            ? `Clive Bypass (${cliveBypassProgress.value})`
            : "Clive Bypass";
    }
    return isCliveOn.value ? "Clive On" : "Clive Off";
});
let clivePollTimer: ReturnType<typeof setInterval> | null = null;

const scheduledProgram = ref<{ name: string; timeRange: string } | null>(null);

const playlistsApiUri = computed(() => scheduleUri.value.replace(/\/schedule(\?.*)?$/, "/playlists"));

const refreshActiveProgram = async () => {
    try {
        const [{ data: schedData }, { data: plData }] = await Promise.all([
            axios.get<Array<{
                id?: number;
                name?: string;
                title?: string;
                start?: string;
                end?: string;
                is_now?: boolean;
                type?: string;
            }>>(scheduleUri.value, { params: { rows: 15 } }),
            axios.get<Array<{ id?: number; name?: string; category?: string }>>(playlistsApiUri.value).catch(() => ({ data: [] })),
        ]);

        const programNames = new Set(
            (Array.isArray(plData) ? plData : [])
                .filter((p) => p.category === "program")
                .map((p) => (p.name || "").toLowerCase().trim())
        );

        const list = Array.isArray(schedData) ? schedData : [];
        const activePrograms = list.filter(
            (item) => item.is_now && programNames.has((item.name ?? item.title ?? "").toLowerCase().trim())
        );
        activePrograms.sort((a, b) => {
            const durA = (a.start && a.end) ? (new Date(a.end).getTime() - new Date(a.start).getTime()) : Number.MAX_SAFE_INTEGER;
            const durB = (b.start && b.end) ? (new Date(b.end).getTime() - new Date(b.start).getTime()) : Number.MAX_SAFE_INTEGER;
            return durA - durB;
        });
        const preferred = activePrograms[0];

        if (preferred) {
            const fmtTime = (iso?: string) => {
                if (!iso) return "";
                const d = new Date(iso);
                if (Number.isNaN(d.getTime())) return "";
                return d.toLocaleTimeString([], { hour: "2-digit", minute: "2-digit", hour12: false });
            };
            const s = fmtTime(preferred.start);
            const e = fmtTime(preferred.end);
            scheduledProgram.value = {
                name: preferred.name || preferred.title || "",
                timeRange: s && e ? `${s} – ${e}` : "",
            };
        } else {
            scheduledProgram.value = null;
        }
    } catch {
        // Keep previous state on transient network error
    }
};

const activeProgram = computed(() => {
    if (scheduledProgram.value?.name) {
        return scheduledProgram.value;
    }
    if (np.value?.live?.is_live && np.value?.live?.streamer_name) {
        return { name: np.value.live.streamer_name, timeRange: "" };
    }
    return null;
});

const refreshCliveStatus = async () => {
    if (!isLiquidsoap.value) {
        isCliveOn.value = false;
        isCliveBypass.value = false;
        cliveBypassProgress.value = "";
        isStereoToolActive.value = false;
        isStereoToolNeedsRestart.value = false;
        stereoToolVersion.value = null;
        return;
    }
    try {
        const { data } = await axios.get(externalProcessorUri.value);
        const inBypass = Boolean(data?.in_auto_bypass)
            || (Boolean(data?.enabled) && data?.live_status === "fallback_raw");
        isCliveBypass.value = inBypass;
        if (inBypass && data?.failover_ok_target) {
            cliveBypassProgress.value = `${data?.failover_ok_count ?? 0}/${data.failover_ok_target}`;
        } else {
            cliveBypassProgress.value = "";
        }
        isCliveOn.value = !inBypass && data?.live_status === "active_processed";
        isStereoToolActive.value = Boolean(data?.stereo_tool?.active);
        isStereoToolNeedsRestart.value = Boolean(data?.stereo_tool?.needs_restart);
        stereoToolVersion.value = typeof data?.stereo_tool?.version === "string"
            ? data.stereo_tool.version
            : null;
        aiAlert.value = data?.ai_alert?.active ? data.ai_alert : null;
    } catch {
        // silently ignore if user lacks permission or endpoint unavailable
    }
};

const testingAiAlert = ref(false);
const aiTestFeedback = ref("");
const testAndClearAiAlert = async () => {
    testingAiAlert.value = true;
    aiTestFeedback.value = "";
    try {
        await axios.post(getStationApiUrl("/ai-announcers/test_and_clear_alert").value, {});
        aiAlert.value = null;
    } catch (e: unknown) {
        const err = e as { response?: { data?: { error?: string } } };
        const msg = err?.response?.data?.error || $gettext("AI is still returning an error.");
        if (aiAlert.value) {
            aiAlert.value = { ...aiAlert.value, error: msg };
        }
        aiTestFeedback.value = msg;
    } finally {
        testingAiAlert.value = false;
    }
};

watch(
    isLiquidsoap,
    (ready) => {
        if (ready) {
            void refreshCliveStatus();
        }
    },
    { immediate: true },
);

onMounted(() => {
    void refreshActiveProgram();
    clivePollTimer = setInterval(() => {
        void refreshCliveStatus();
        void refreshActiveProgram();
    }, 15000);
});

onBeforeUnmount(() => {
    if (clivePollTimer) {
        clearInterval(clivePollTimer);
        clivePollTimer = null;
    }
});

const { $gettext, $ngettext } = useTranslate();

const stereoToolPillClass = computed(() => {
    if (isStereoToolActive.value) {
        return "is-on";
    }
    if (isStereoToolNeedsRestart.value) {
        return "is-bypass";
    }
    return "is-off";
});

const stereoToolBadgeLabel = computed(() => {
    if (isStereoToolActive.value) {
        return $gettext("Stereo Tool On");
    }
    if (isStereoToolNeedsRestart.value) {
        return $gettext("Stereo Tool (Restart)");
    }
    return $gettext("Stereo Tool Off");
});

const stereoToolTooltip = computed(() => {
    if (isStereoToolActive.value) {
        const base = $gettext("Stereo Tool active — audio processed with calibrated FM preset");
        return stereoToolVersion.value ? `${base} (${stereoToolVersion.value})` : base;
    }
    if (isStereoToolNeedsRestart.value) {
        return $gettext("Stereo Tool configured — restart station to apply in Liquidsoap");
    }
    return $gettext("Stereo Tool inactive — click to install or enable");
});

const langListeners = computed(() => {
    return $ngettext(
        "%{listeners} Listener",
        "%{listeners} Listeners",
        np.value?.listeners?.total ?? 0,
        {
            listeners: String(np.value?.listeners?.total ?? 0),
        },
    );
});

const { vLightbox } = useLightbox();

const doSkipSong = useMakeApiCall(backendSkipSongUri, {
    title: $gettext("Skip current song?"),
    confirmButtonText: $gettext("Skip Song"),
});

const doDisconnectStreamer = useMakeApiCall(backendDisconnectStreamerUri, {
    title: $gettext("Disconnect current streamer?"),
    confirmButtonText: $gettext("Disconnect Streamer"),
});

const $updateMetadataModal = useTemplateRef("$updateMetadataModal");
const showTalkOver = ref(false);

const updateMetadata = () => {
    $updateMetadataModal.value?.open({
        title: displayTitle.value,
        artist: displayArtist.value,
        art: np.value?.now_playing?.song?.art ?? "",
    });
};

const onMetadataUpdated = (payload: { title: string; artist: string }) => {
    manualMetaOverride.value = {
        songId: String(np.value?.now_playing?.sh_id ?? ""),
        title: payload.title,
        artist: payload.artist,
    };
};
</script>

<style scoped>
@font-face {
    font-family: "DSEG7";
    src: url("../../../fonts/DSEG7Classic-Bold.woff2") format("woff2");
    font-display: swap;
}
.mcast-broadcast-actions {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.65rem;
    width: 100%;
    height: 100%;
}
.mcast-broadcast-actions .btn {
    min-height: 82px;
    padding: 0.75rem 0.65rem;
    border-radius: 12px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    font-size: 0.9rem;
    font-weight: 600;
}
.mcast-broadcast-actions .btn svg {
    width: 1.45rem;
    height: 1.45rem;
}
@media (max-width: 479px) {
    .mcast-broadcast-actions {
        grid-template-columns: 1fr;
    }
    .mcast-broadcast-actions .btn {
        min-height: 54px;
        flex-direction: row;
    }
}

.mcast-program-banner {
    background: linear-gradient(90deg, rgba(124, 58, 237, 0.22), rgba(124, 58, 237, 0.06) 72%, transparent);
    border-bottom: 1px solid rgba(124, 58, 237, 0.28);
}
.mcast-program-pill {
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.04em;
    padding: 2px 7px;
    border-radius: 5px;
    background: #7c3aed;
    color: #ffffff;
    flex-shrink: 0;
}
.mcast-program-name {
    font-size: 0.88rem;
    color: var(--mc-text, var(--bs-body-color));
}
.mcast-program-time {
    font-size: 0.78rem;
    color: var(--mc-muted, var(--bs-secondary-color));
}
.mcast-clive-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 3px 9px;
    border-radius: 999px;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.25;
    border: 1px solid transparent;
    transition: transform 0.15s ease, filter 0.15s ease;
    white-space: nowrap;
    flex-shrink: 0;
}
.mcast-clive-pill:hover {
    filter: brightness(1.08);
    transform: translateY(-1px);
}
.mcast-clive-pill.is-on {
    background: rgba(16, 185, 129, 0.15);
    border-color: rgba(16, 185, 129, 0.45);
    color: #10b981;
}
.mcast-clive-pill.is-off {
    background: rgba(239, 68, 68, 0.14);
    border-color: rgba(239, 68, 68, 0.42);
    color: #ef4444;
}
.mcast-clive-led {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    flex-shrink: 0;
    display: inline-block;
}
.mcast-clive-pill.is-on .mcast-clive-led {
    background: #22c55e;
    box-shadow: 0 0 8px rgba(34, 197, 94, 0.9);
    animation: mcast-clive-pulse 2s infinite;
}
.mcast-clive-pill.is-off .mcast-clive-led {
    background: #ef4444;
    box-shadow: 0 0 6px rgba(239, 68, 68, 0.75);
}
.mcast-clive-pill.is-bypass {
    background: rgba(245, 158, 11, 0.14);
    border-color: rgba(245, 158, 11, 0.5);
    color: #fbbf24;
}
.mcast-clive-pill.is-bypass .mcast-clive-led {
    background: #f59e0b;
    box-shadow: 0 0 8px rgba(245, 158, 11, 0.85);
    animation: mcast-clive-pulse 1.6s infinite;
}
.mcast-ai-alert-banner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    flex-wrap: wrap;
    background: linear-gradient(90deg, rgba(220, 38, 38, 0.16), rgba(153, 27, 27, 0.1));
    border: 1px solid rgba(239, 68, 68, 0.45);
    border-left: 4px solid #ef4444;
    border-radius: 10px;
    padding: 0.65rem 0.85rem;
}
.mcast-ai-alert-icon {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: rgba(239, 68, 68, 0.2);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.mcast-last-seconds {
    position: absolute;
    top: 10px;
    right: 18px;
    z-index: 2;
    font-family: "DSEG7", "SF Mono", monospace;
    font-weight: 700;
    line-height: 0.9;
    letter-spacing: 0.04em;
    font-variant-numeric: tabular-nums;
    pointer-events: none;
}
.mcast-last-seconds.is-white { color: #ffffff; }
.mcast-last-seconds.is-red { color: #ff463a; }
[data-bs-theme="light"] .mcast-last-seconds.is-white {
    color: #dc2626 !important;
}
.mcast-last-seconds.is-small { font-size: 2.4rem; }
.mcast-last-seconds.is-medium { font-size: 3.4rem; }
.mcast-last-seconds.is-large { font-size: 4.2rem; }
.mcast-last-seconds.is-frame {
    padding: 0.15rem 0.55rem 0.2rem;
    border: 2px solid currentColor;
    border-radius: 10px;
    background: rgba(10, 16, 28, 0.55);
}
@keyframes mcast-clive-pulse {
    0%, 100% {
        opacity: 1;
        transform: scale(1);
    }
    50% {
        opacity: 0.65;
        transform: scale(0.88);
    }
}
.mcast-talkover-wrap {
    position: relative;
    display: flex;
    flex: 1;
}
.mcast-talkover-wrap.is-disabled-hint {
    cursor: not-allowed;
}
.mcast-talkover-wrap.is-disabled-hint:hover::after {
    content: attr(data-tooltip);
    position: absolute;
    bottom: calc(100% + 8px);
    left: 50%;
    transform: translateX(-50%);
    background: #0f172a;
    color: #f8fafc;
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 8px;
    padding: 0.45rem 0.7rem;
    font-size: 0.78rem;
    font-weight: 500;
    line-height: 1.3;
    white-space: nowrap;
    box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35);
    z-index: 30;
    pointer-events: none;
}
</style>
