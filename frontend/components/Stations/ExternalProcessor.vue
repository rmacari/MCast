<template>
    <div class="d-flex flex-column gap-4">
        <section class="card">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                    <img
                        :src="'/static/img/clive-processor.webp?v=3'"
                        alt="Powered by Clive Audio Processor"
                        width="64"
                        height="64"
                        class="rounded-3 flex-shrink-0 border"
                    >
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span
                                class="badge rounded-pill"
                                style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                            >
                                {{ $gettext('Station') }}: {{ station.name }}
                            </span>
                            <span :class="statusBadgeClass" class="badge rounded-pill">
                                {{ statusLabel }}
                            </span>
                        </div>
                        <h2 class="h5 mb-1 fw-bold">
                            {{ $gettext('External Audio Processor') }} — {{ station.name }}
                        </h2>
                        <p class="small text-body-secondary mb-0">
                            {{ $gettext('Individual setting for this station only. Other stations on this server are not affected.') }}
                        </p>
                    </div>
                </div>

                <div class="form-check form-switch fs-5 mb-0 px-3 py-2 rounded-3 border">
                    <input
                        id="mcast_ext_enabled"
                        v-model="form.enabled"
                        class="form-check-input ms-0 me-2"
                        type="checkbox"
                        role="switch"
                    >
                    <label class="form-check-label fw-semibold fs-6" for="mcast_ext_enabled">
                        {{ $gettext('Enable External Processor') }}
                    </label>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-4">
                <div class="flex-grow-1" style="min-width: 260px;">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span
                            class="badge rounded-pill"
                            style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                        >
                            {{ $gettext('Clive Broadcast Audio') }}
                        </span>
                        <h3 class="h6 fw-bold mb-0">
                            {{ $gettext('What is Clive Audio Processor?') }}
                        </h3>
                    </div>
                    <p class="small text-body-secondary mb-2" style="line-height: 1.6;">
                        {{
                            $gettext(
                                'Clive Audio Processor is an online real-time audio processing service designed specifically for web radio stations. With proprietary dynamics and broadcast finishing technology, Clive enriches your live station signal and delivers a fuller, balanced, studio-quality sound to listeners — without physical hardware.'
                            )
                        }}
                    </p>
                    <p class="small text-body-secondary mb-0" style="line-height: 1.6;">
                        <strong>{{ $gettext('How to subscribe:') }}</strong>
                        {{
                            $gettext(
                                'this is a subscription service by Clive. To activate it on your station, contact Clive to subscribe and receive your dedicated return stream URL.'
                            )
                        }}
                    </p>
                </div>
                <div class="flex-shrink-0">
                    <a
                        href="https://www.clivetech.com.br/"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn btn-primary fw-semibold"
                    >
                        {{ $gettext('Request Clive Subscription ↗') }}
                    </a>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span class="card-title mb-0">{{ $gettext('Live Audio Signal Chain') }}</span>
                <span class="small text-body-secondary">
                    {{ $gettext('Official metadata preserved · Zero listener drops on switch') }}
                </span>
            </div>
            <div class="card-body">
                <div class="row g-3 small">
                    <div class="col-md-3">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface-2);">
                            <div class="fw-semibold">1. {{ station.name }}</div>
                            <div class="text-body-secondary">{{ $gettext('AutoDJ + Live DJs') }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div
                            class="p-3 rounded-3 border h-100"
                            :style="form.enabled
                                ? 'background: var(--mc-primary-soft); border-color: var(--mc-primary) !important;'
                                : 'background: var(--mc-surface-2); opacity: 0.6;'"
                        >
                            <div class="fw-bold">2. Clive Audio Processor</div>
                            <div class="text-body-secondary">
                                {{ form.enabled ? $gettext('Processing /_processor_in feed') : $gettext('Standby (direct bypass)') }}
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface-2);">
                            <div class="fw-semibold">3. {{ $gettext('Automatic Fallback') }}</div>
                            <div class="text-body-secondary">{{ $gettext('Seamless direct audio if return drops') }}</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface-2);">
                            <div class="fw-semibold">4. {{ $gettext('Listeners On Air') }}</div>
                            <div class="text-body-secondary">{{ $gettext('Zero-drop live crossfade') }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <div v-if="loading" class="text-center py-4">
            <div class="spinner-border text-primary" role="status" />
        </div>

        <form v-else class="row g-4" @submit.prevent="save">
            <div class="col-lg-6">
                <section class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title mb-0">
                            {{ $gettext('1. Station Output → External Processor') }}
                        </h3>
                    </div>
                    <div class="card-body d-flex flex-column gap-3">
                        <div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <label class="form-label fw-semibold mb-0" for="mcast_raw_feed">
                                    {{ $gettext('Dedicated Raw Feed URL (Copy to Processor)') }}
                                </label>
                                <div class="btn-group btn-group-sm" role="group" aria-label="Protocol">
                                    <button
                                        type="button"
                                        class="btn py-0 px-2"
                                        :class="rawFeedProtocol === 'https' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="rawFeedProtocol = 'https'"
                                    >
                                        HTTPS
                                    </button>
                                    <button
                                        type="button"
                                        class="btn py-0 px-2"
                                        :class="rawFeedProtocol === 'http' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="rawFeedProtocol = 'http'"
                                    >
                                        HTTP
                                    </button>
                                    <button
                                        v-if="rawFeedIpUrl"
                                        type="button"
                                        class="btn py-0 px-2"
                                        :class="rawFeedProtocol === 'ip' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="rawFeedProtocol = 'ip'"
                                    >
                                        IP
                                    </button>
                                </div>
                            </div>
                            <div class="input-group">
                                <input
                                    id="mcast_raw_feed"
                                    :value="displayRawFeedUrl"
                                    type="text"
                                    class="form-control font-monospace"
                                    readonly
                                >
                                <button
                                    type="button"
                                    class="btn btn-outline-primary"
                                    @click="copyRawUrl"
                                >
                                    {{ copied ? $gettext('Copied!') : $gettext('Copy') }}
                                </button>
                            </div>
                            <div class="form-text">
                                {{ $gettext('Hidden dedicated Icecast mount managed automatically by MCast for this station.') }}
                            </div>
                        </div>

                        <div>
                            <label class="form-label fw-semibold" for="mcast_raw_bitrate">
                                {{ $gettext('Raw Feed Bitrate (kbps)') }}
                            </label>
                            <select id="mcast_raw_bitrate" v-model.number="form.bitrate" class="form-select">
                                <option :value="192">192 kbps (MP3)</option>
                                <option :value="256">256 kbps (MP3)</option>
                                <option :value="320">320 kbps (MP3)</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-semibold" for="mcast_feed_mode">
                                {{ $gettext('Signal Sent to Processor') }}
                            </label>
                            <select id="mcast_feed_mode" v-model="form.feed_mode" class="form-select">
                                <option value="raw">{{ $gettext('Clean / Raw Audio (Recommended)') }}</option>
                                <option value="processed">{{ $gettext('Processed Audio (with Internal Processing)') }}</option>
                            </select>
                            <div class="form-text">
                                {{ $gettext('Choose Raw to send unprocessed audio to Clive (while internal processing acts as fallback), or Processed to send pre-processed audio.') }}
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-lg-6">
                <section class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title mb-0">
                            {{ $gettext('2. Processed Return → Listeners') }}
                        </h3>
                    </div>
                    <div class="card-body d-flex flex-column gap-3">
                        <div>
                            <label class="form-label fw-semibold" for="mcast_return_url">
                                {{ $gettext('Processed Return Stream URL') }}
                            </label>
                            <input
                                id="mcast_return_url"
                                v-model="form.return_url"
                                type="url"
                                class="form-control font-monospace"
                                placeholder="http://processor.example.com:8000/stream"
                            >
                            <div class="form-text">
                                {{ $gettext('HTTP/Icecast stream URL returned by the external compressor. Changing this updates live without dropping listeners.') }}
                            </div>
                        </div>

                        <div
                            v-if="statusDetail || restartError"
                            class="alert alert-danger mb-0 small"
                        >
                            <strong>{{ $gettext('Diagnostics:') }}</strong>
                            {{ restartError || statusDetail }}
                        </div>

                        <div
                            v-if="needsRestart"
                            class="alert alert-warning mb-0 small d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <div class="flex-grow-1">
                                {{ $gettext('Initial setup or bitrate change requires one station restart to create the internal feed mount. After that, toggling ON/OFF or changing the return URL happens live with zero downtime.') }}
                            </div>
                            <button
                                type="button"
                                class="btn btn-sm btn-warning fw-semibold flex-shrink-0"
                                :disabled="restarting"
                                @click="restartStation"
                            >
                                {{ restarting ? $gettext('Restarting...') : $gettext('↻ Restart Station Now') }}
                            </button>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-auto pt-2">
                            <button type="submit" class="btn btn-primary" :disabled="saving">
                                {{ saving ? $gettext('Applying...') : $gettext('Save & Apply Live') }}
                            </button>
                            <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load">
                                {{ $gettext('Refresh Status') }}
                            </button>
                        </div>
                    </div>
                </section>
            </div>
        </form>
        <network-diagnostics-panel />
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import NetworkDiagnosticsPanel from "~/components/Stations/NetworkDiagnosticsPanel.vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface ExternalProcessorResponse {
    enabled: boolean;
    return_url: string;
    bitrate: number;
    feed_mode?: "raw" | "processed";
    raw_feed_url: string;
    raw_feed_ip_url?: string;
    live_status: string;
    status_detail?: string | null;
    live_applied?: boolean;
    needs_restart?: boolean;
}

const station = useStationData();
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const loading = ref(true);
const saving = ref(false);
const restarting = ref(false);
const copied = ref(false);
const rawFeedUrl = ref("");
const rawFeedIpUrl = ref("");
const rawFeedProtocol = ref<"https" | "http" | "ip">("ip");
const displayRawFeedUrl = computed(() => {
    if (rawFeedProtocol.value === "ip" && rawFeedIpUrl.value) {
        return rawFeedIpUrl.value;
    }
    if (!rawFeedUrl.value) return "";
    if (rawFeedProtocol.value === "http") {
        return rawFeedUrl.value.replace(/^https:\/\//i, "http://").replace(":8843/", ":8880/");
    }
    return rawFeedUrl.value.replace(/^http:\/\//i, "https://").replace(":8880/", ":8843/");
});
const liveStatus = ref("unconfigured");
const statusDetail = ref<string | null>(null);
const restartError = ref<string | null>(null);
const needsRestart = ref(false);

const form = ref({
    enabled: false,
    return_url: "",
    bitrate: 256,
    feed_mode: "raw" as "raw" | "processed",
});

const apiUrl = computed(() => `/api/station/${station.value.id}/external-processor`);

const statusLabel = computed(() => {
    switch (liveStatus.value) {
        case "active_processed":
            return $gettext("ON AIR via External Processor");
        case "fallback_direct":
            return $gettext("Automatic Direct Fallback (Processor Offline)");
        case "disabled":
            return $gettext("Disabled (Direct Audio)");
        case "waiting_return_url":
            return $gettext("/_processor_in Feed ON AIR · Waiting for Return URL");
        case "needs_restart":
            return $gettext("Waiting for Station Restart");
        default:
            return $gettext("Not Configured");
    }
});

const statusBadgeClass = computed(() => {
    switch (liveStatus.value) {
        case "active_processed":
            return "bg-success";
        case "fallback_direct":
            return "bg-warning text-dark";
        case "waiting_return_url":
            return "bg-primary";
        case "needs_restart":
            return "bg-info text-dark";
        default:
            return "bg-secondary";
    }
});

const applyResponse = (data: ExternalProcessorResponse) => {
    form.value.enabled = data.enabled;
    form.value.return_url = data.return_url ?? "";
    form.value.bitrate = data.bitrate ?? 256;
    form.value.feed_mode = data.feed_mode ?? "raw";
    rawFeedUrl.value = data.raw_feed_url ?? "";
    rawFeedIpUrl.value = data.raw_feed_ip_url ?? "";
    liveStatus.value = data.live_status ?? "unconfigured";
    statusDetail.value = data.status_detail ?? null;
    needsRestart.value = Boolean(data.needs_restart);
};

const load = async () => {
    loading.value = true;
    try {
        const { data } = await axios.get<ExternalProcessorResponse>(apiUrl.value);
        applyResponse(data);
    } catch {
        notifyError($gettext("Failed to load external processor settings."));
    } finally {
        loading.value = false;
    }
};

const save = async () => {
    saving.value = true;
    restartError.value = null;
    try {
        const { data } = await axios.put<ExternalProcessorResponse>(apiUrl.value, form.value);
        applyResponse(data);
        notifySuccess(
            data.live_applied
                ? $gettext("Applied live with zero listener drops!")
                : $gettext("Settings saved."),
        );
    } catch {
        notifyError($gettext("Failed to save external processor settings."));
    } finally {
        saving.value = false;
    }
};

const restartStation = async () => {
    restarting.value = true;
    restartError.value = null;
    try {
        await axios.post(`/api/station/${station.value.id}/restart`);
        notifySuccess($gettext("Station restarted! Waiting for Liquidsoap to respond..."));

        for (let attempt = 0; attempt < 6; attempt++) {
            await new Promise((resolve) => setTimeout(resolve, 2500));
            const { data } = await axios.get<ExternalProcessorResponse>(apiUrl.value);
            applyResponse(data);
            if (!data.needs_restart && data.live_status !== "needs_restart") {
                restartError.value = null;
                statusDetail.value = null;
                notifySuccess($gettext("Processor synchronized successfully!"));
                return;
            }
        }
    } catch (err: any) {
        const msg = err?.response?.data?.formatted_message
            || err?.response?.data?.message
            || $gettext("Failed to restart the station.");
        restartError.value = msg;
        notifyError(msg);
    } finally {
        restarting.value = false;
    }
};

const copyRawUrl = async () => {
    const text = displayRawFeedUrl.value;
    if (!text) return;

    let ok = false;
    if (navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(text);
            ok = true;
        } catch {
            ok = false;
        }
    }

    if (!ok) {
        try {
            const ta = document.createElement("textarea");
            ta.value = text;
            ta.setAttribute("readonly", "");
            ta.style.position = "fixed";
            ta.style.left = "-9999px";
            document.body.appendChild(ta);
            ta.focus();
            ta.select();
            ok = document.execCommand("copy");
            document.body.removeChild(ta);
        } catch {
            ok = false;
        }
    }

    if (ok) {
        copied.value = true;
        setTimeout(() => {
            copied.value = false;
        }, 2000);
    } else {
        const inputEl = document.getElementById("mcast_raw_feed") as HTMLInputElement | null;
        if (inputEl) {
            inputEl.focus();
            inputEl.select();
        }
        notifyError($gettext("Could not copy automatically. Press Ctrl+C / Cmd+C to copy the selected URL."));
    }
};

onMounted(load);
</script>
