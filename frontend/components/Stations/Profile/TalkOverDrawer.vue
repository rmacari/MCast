<template>
    <div
        class="talkover-panel mt-3 p-3 rounded-3 border"
        :class="{ 'is-live': isLive }"

    >
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div class="d-flex align-items-center gap-2">
                <strong class="small d-flex align-items-center gap-2"><icon-ic-mic aria-hidden="true" /> {{ $gettext('Talk on Air') }}</strong>
                <span v-if="isLive" class="badge rounded-pill text-bg-danger">
                    {{ $gettext('On air') }}
                </span>
                <span v-else-if="enabled" class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary">
                    {{ $gettext('Ready') }}
                </span>
            </div>
            <button type="button" class="btn-close btn-sm" :aria-label="$gettext('Close Talk on Air')" @click="$emit('close')" />
        </div>

        <div v-if="loading" class="text-center py-3 small text-body-secondary">
            <div class="spinner-border spinner-border-sm me-2" />
            {{ $gettext('Loading...') }}
        </div>

        <div v-else-if="!enabled" class="small text-body-secondary">
            <p class="mb-2">
                {{ $gettext('Talk on Air is disabled. Enable it in Station Settings → AutoDJ → Talk-Over and restart the station.') }}
            </p>
            <router-link
                class="btn btn-sm btn-outline-primary"
                :to="{ name: 'stations:profile:edit', query: { tab: 'autodj', section: 'talkover' } }"
            >
                {{ $gettext('Open settings') }}
            </router-link>
        </div>

        <div v-else class="talkover-content">
            <div class="talkover-main d-flex flex-column gap-2">
                <div>
                    <div class="d-flex justify-content-between small text-body-secondary mb-1" style="font-size: 0.72rem;">
                        <span>{{ $gettext('Your voice') }}</span>
                        <span>{{ vuPercent }}%</span>
                    </div>
                    <div class="progress" style="height: 8px;">
                        <div
                            class="progress-bar"
                            :class="vuPercent > 85 ? 'bg-danger' : vuPercent > 60 ? 'bg-warning' : 'bg-success'"
                            :style="{ width: vuPercent + '%', transition: 'width 60ms linear' }"
                        />
                    </div>
                </div>

                <button
                    type="button"
                    class="btn mcast-action-btn w-100"
                    :class="{ 'is-active': isLive }"
                    :disabled="connecting || stopping"
                    @click="toggleLive"
                >
                    <template v-if="stopping">{{ $gettext('Finishing...') }}</template>
                    <template v-else-if="connecting">{{ $gettext('Connecting...') }}</template>
                    <template v-else-if="isLive"><icon-ic-stop aria-hidden="true" /> {{ $gettext('End talk') }}</template>
                    <template v-else><icon-ic-mic aria-hidden="true" /> {{ $gettext('Open microphone') }}</template>
                </button>

            </div>
            <div class="talkover-settings">
                <details class="talkover-section">
                    <summary class="small fw-semibold">{{ $gettext('Adjustments') }}</summary>
                    <div class="d-flex flex-column gap-2 pt-2">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label for="talkover-microphone" class="form-label small fw-semibold mb-1">{{ $gettext('Microphone') }}</label>
                                <select id="talkover-microphone" v-model="selectedDeviceId" class="form-select form-select-sm" :disabled="isLive">
                                    <option v-if="audioInputs.length === 0" value="">
                                        {{ $gettext('System default microphone') }}
                                    </option>
                                    <option v-for="dev in audioInputs" :key="dev.deviceId" :value="dev.deviceId">
                                        {{ dev.label || $gettext('Microphone') }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="talkover-voice-gain" class="form-label small fw-semibold mb-1">
                                    {{ $gettext('Voice volume') }}: <span class="text-primary">{{ micGainDb > 0 ? '+' : '' }}{{ micGainDb }} dB</span>
                                </label>
                                <input id="talkover-voice-gain" v-model.number="micGainDb" type="range" class="form-range" min="-6" max="24" step="1">
                                <div class="form-text small">{{ $gettext('Adjust while listening to the station. Reduce if your voice distorts.') }}</div>
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-12">
                                <label for="talkover-music-volume" class="form-label d-block small fw-semibold mb-1">
                                    {{ $gettext('Music while talking') }}:
                                    <span class="text-primary">{{ bgPercent }}%</span>
                                </label>
                                <input
                                    id="talkover-music-volume"
                                    v-model.number="bgPercent"
                                    type="range"
                                    class="form-range mcast-range"
                                    min="0"
                                    max="80"
                                    step="5"
                                    @change="pushBgVolume"
                                >
                            </div>
                        </div>
                    </div>
                </details>
                <details class="talkover-section">
                    <summary class="small fw-semibold">{{ $gettext('Effects and monitoring') }}</summary>
                    <div class="d-flex flex-column gap-2 pt-2">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label for="talkover-reverb" class="form-label small fw-semibold mb-1">
                                    {{ $gettext('Reverb') }}: <span class="text-primary">{{ reverbPercent }}%</span>
                                </label>
                                <input id="talkover-reverb" v-model.number="reverbPercent" type="range" class="form-range mcast-range" min="0" max="60" step="5">
                            </div>
                            <div class="col-md-6">
                                <label for="talkover-echo" class="form-label d-block small fw-semibold mb-1">
                                    {{ $gettext('Echo') }}: <span class="text-primary">{{ echoPercent }}%</span>
                                </label>
                                <input id="talkover-echo" v-model.number="echoPercent" type="range" class="form-range mcast-range" min="0" max="50" step="5">
                            </div>
                        </div>
                        <div class="row g-2">
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1 d-flex justify-content-between">
                                    <span>{{ $gettext('Headphone monitoring') }}</span>
                                    <span v-if="cuePlaying" class="text-success">{{ $gettext('Active') }}</span>
                                </label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <button
                                        type="button"
                                        class="btn mcast-action-btn flex-shrink-0"
                                        :class="{ 'is-active': cuePlaying }"
                                        @click="toggleCueMonitor"
                                    >
                                        {{ cuePlaying ? $gettext('Stop') : $gettext('Listen') }}
                                    </button>
                                    <div class="btn-group btn-group-sm" role="group" :aria-label="$gettext('Monitor mix')">
                                        <button
                                            type="button"
                                            class="btn mcast-action-btn"
                                            :class="{ 'is-active': monitorMode === 'music' }"
                                            :aria-pressed="monitorMode === 'music'"
                                            @click="monitorMode = 'music'"
                                        >
                                            {{ $gettext('Music only') }}
                                        </button>
                                        <button
                                            type="button"
                                            class="btn mcast-action-btn"
                                            :class="{ 'is-active': monitorMode === 'music_voice' }"
                                            :aria-pressed="monitorMode === 'music_voice'"
                                            @click="monitorMode = 'music_voice'"
                                        >
                                            {{ $gettext('Music + voice') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                        </div>
                        <p class="small text-body-secondary mb-0">{{ $gettext('Use headphones to avoid feedback. Voice monitoring is local.') }}</p>
                    </div>
                </details>
                <details class="talkover-section small text-body-secondary">
                    <summary>{{ $gettext('Transmission diagnostics') }}</summary>
                    <div class="mt-2">{{ diagnostics.status }}</div>
                    <div>{{ $gettext('Format') }}: {{ diagnostics.mime || '—' }}</div>
                    <div>{{ $gettext('Chunks sent') }}: {{ diagnostics.chunks }} · {{ diagnostics.bytes }} bytes</div>
                    <div>{{ $gettext('Queued for sending') }}: {{ diagnostics.queuedBytes }} bytes</div>
                    <div>{{ $gettext('Voice peak after effects') }}: {{ diagnostics.peakDb === null ? '—' : diagnostics.peakDb + ' dBFS' }}</div>
                    <div v-if="diagnostics.closeCode">{{ $gettext('Close code') }}: {{ diagnostics.closeCode }}</div>
                    <div v-if="diagnostics.error">{{ diagnostics.error }}</div>
                    <div>{{ $gettext('Browser transmission does not confirm delivery to the public stream.') }}</div>
                </details>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import IconIcMic from "~icons/ic/baseline-mic";
import IconIcStop from "~icons/ic/baseline-stop";
import { useDevicesList, useRafFn } from "@vueuse/core";
import { onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

defineEmits<{
    (e: "close"): void;
}>();

const station = useStationData();
const { axios } = useAxios();
const { notifyError, notifySuccess } = useNotify();
const { $gettext } = useTranslate();

const loading = ref(true);
const enabled = ref(false);
const wssUrl = ref("");
const password = ref("");
const cueUrl = ref("");
const bgPercent = ref(20);
const micGainDb = ref(12);
const reverbPercent = ref(15);
const echoPercent = ref(0);
const monitorMode = ref<"music" | "music_voice">("music");
const vuPercent = ref(0);
const isLive = ref(false);
const connecting = ref(false);
const stopping = ref(false);
const diagnostics = ref({
    status: "",
    mime: "",
    chunks: 0,
    bytes: 0,
    queuedBytes: 0,
    peakDb: null as number | null,
    closeCode: null as number | null,
    error: "",
});
let cancelConnection: (() => void) | null = null;
let disposed = false;

const cuePlaying = ref(false);
let cueAudio: HTMLAudioElement | null = null;

let audioCtx: AudioContext | null = null;
let micStream: MediaStream | null = null;
let voiceGainNode: GainNode | null = null;
let reverbGainNode: GainNode | null = null;
let echoGainNode: GainNode | null = null;
let localMonitorGain: GainNode | null = null;
let analyserNode: AnalyserNode | null = null;
let ws: WebSocket | null = null;
let mediaRecorder: MediaRecorder | null = null;

const { audioInputs } = useDevicesList({
    requestPermissions: false,
    constraints: { audio: true, video: false },
});
const selectedDeviceId = ref<string>("");

watch(audioInputs, (inputs) => {
    if (!selectedDeviceId.value && inputs.length > 0) {
        selectedDeviceId.value = inputs[0].deviceId;
    }
});

const voiceGainFromDb = (db: number): number => 10 ** (Math.max(-6, Math.min(24, db)) / 20);

watch(micGainDb, (db) => {
    if (voiceGainNode && audioCtx) {
        voiceGainNode.gain.setTargetAtTime(voiceGainFromDb(db), audioCtx.currentTime, 0.02);
    }
});

watch(reverbPercent, (val) => {
    if (reverbGainNode) reverbGainNode.gain.value = val / 100;
});
watch(echoPercent, (val) => {
    if (echoGainNode) echoGainNode.gain.value = val / 100;
});
watch(monitorMode, (mode) => {
    if (localMonitorGain) {
        localMonitorGain.gain.value = mode === "music_voice" ? 0.85 : 0;
    }
});

const vuData = new Float32Array(256);
const { pause: pauseVu, resume: resumeVu } = useRafFn(
    () => {
        if (!analyserNode) {
            vuPercent.value = 0;
            return;
        }
        analyserNode.getFloatTimeDomainData(vuData);
        let peak = 0;
        for (let i = 0; i < vuData.length; i++) {
            const v = Math.abs(vuData[i]);
            if (v > peak) peak = v;
        }
        vuPercent.value = Math.min(100, Math.round(peak * 140));
        if (peak > 0) {
            const db = Math.round(20 * Math.log10(peak));
            diagnostics.value.peakDb = Math.max(diagnostics.value.peakDb ?? -100, db);
        }
        diagnostics.value.queuedBytes = ws?.bufferedAmount ?? 0;
    },
    { immediate: false, fpsLimit: () => 25 },
);

const createStudioImpulse = (ctx: AudioContext): AudioBuffer => {
    const length = Math.floor(ctx.sampleRate * 1.4);
    const impulse = ctx.createBuffer(2, length, ctx.sampleRate);
    for (let ch = 0; ch < 2; ch++) {
        const data = impulse.getChannelData(ch);
        for (let i = 0; i < length; i++) {
            const decay = Math.pow(1 - i / length, 2.6);
            data[i] = (Math.random() * 2 - 1) * decay;
        }
    }
    return impulse;
};

const loadConfig = async () => {
    if (!station.value?.id) return;
    loading.value = true;
    try {
        const { data } = await axios.get(`/api/station/${station.value.id}/talkover`);
        enabled.value = Boolean(data.enabled);
        bgPercent.value = Math.round(Number(data.bg_volume ?? 0.2) * 100);
        wssUrl.value = String(data.wss_url ?? "");
        password.value = String(data.password ?? "");
        cueUrl.value = String(data.cue_url ?? "");
    } finally {
        loading.value = false;
    }
};

const pushBgVolume = async () => {
    if (!station.value?.id) return;
    try {
        await axios.post(`/api/station/${station.value.id}/talkover/bg`, {
            bg_volume: Number((bgPercent.value / 100).toFixed(2)),
        });
    } catch {
        // Non-blocking
    }
};

const stopCueMonitor = () => {
    if (cueAudio) {
        cueAudio.pause();
        cueAudio.src = "";
        cueAudio = null;
    }
    cuePlaying.value = false;
};

const toggleCueMonitor = () => {
    if (cuePlaying.value) {
        stopCueMonitor();
        return;
    }
    if (!cueUrl.value) return;
    stopCueMonitor();
    cueAudio = new Audio(`${cueUrl.value}?t=${Date.now()}`);
    cueAudio.volume = 0.75;
    cueAudio.addEventListener("error", () => {
        cuePlaying.value = false;
    });
    cuePlaying.value = true;
    void cueAudio.play().catch(() => {
        cuePlaying.value = false;
        notifyError($gettext("Could not open audio monitoring."));
    });
};

const stopLive = () => {
    cancelConnection?.();
    cancelConnection = null;
    pauseVu();
    vuPercent.value = 0;
    if (ws) {
        ws.onopen = null;
        ws.onerror = null;
        ws.onclose = null;
    }
    if (mediaRecorder) {
        mediaRecorder.ondataavailable = null;
        mediaRecorder.onerror = null;
    }
    try { if (mediaRecorder?.state !== "inactive") mediaRecorder?.stop(); } catch { /* ignore */ }
    mediaRecorder = null;
    try { ws?.close(); } catch { /* ignore */ }
    ws = null;
    try { micStream?.getTracks().forEach((t) => t.stop()); } catch { /* ignore */ }
    micStream = null;
    try { void audioCtx?.close(); } catch { /* ignore */ }
    audioCtx = null;
    voiceGainNode = null;
    reverbGainNode = null;
    echoGainNode = null;
    localMonitorGain = null;
    analyserNode = null;
    isLive.value = false;
    connecting.value = false;
};

// MediaRecorder emits its final dataavailable asynchronously, before stop.
// Keep the socket and audio graph alive until that data has been queued and sent.
const finishLive = async () => {
    if (stopping.value) return;
    stopping.value = true;
    diagnostics.value.status = $gettext("Finishing voice transmission");
    const recorder = mediaRecorder;
    const socket = ws;
    let delivered = false;
    try {
        if (recorder && recorder.state !== "inactive") {
            await new Promise<void>((resolve, reject) => {
                const timeout = setTimeout(() => {
                    recorder.removeEventListener("stop", onStop);
                    reject(new Error("Recorder stop timeout"));
                }, 3000);
                const onStop = () => {
                    clearTimeout(timeout);
                    resolve();
                };
                recorder.addEventListener("stop", onStop, { once: true });
                try {
                    recorder.stop();
                } catch (error) {
                    clearTimeout(timeout);
                    recorder.removeEventListener("stop", onStop);
                    reject(error);
                }
            });
        }
        const deadline = Date.now() + 3000;
        while (socket?.readyState === WebSocket.OPEN && socket.bufferedAmount > 0 && Date.now() < deadline) {
            await new Promise((resolve) => setTimeout(resolve, 25));
        }
        delivered = socket?.readyState === WebSocket.OPEN && socket.bufferedAmount === 0;
    } catch {
        diagnostics.value.error = $gettext("Could not finish sending all audio chunks.");
    } finally {
        stopLive();
        stopping.value = false;
    }
    if (disposed) return;
    diagnostics.value.queuedBytes = socket?.bufferedAmount ?? 0;
    if (delivered) {
        diagnostics.value.status = $gettext("Transmission ended");
        notifySuccess($gettext("Voice sent — restoring music to full volume."));
    } else {
        diagnostics.value.status = $gettext("Transmission interrupted");
        notifyError($gettext("The connection ended before the full voice transmission could be confirmed."));
    }
};

const toggleLive = async () => {
    if (connecting.value || stopping.value || disposed) return;
    if (isLive.value) {
        await finishLive();
        return;
    }
    if (!wssUrl.value || !password.value) {
        notifyError($gettext("Talk on Air configuration is incomplete."));
        return;
    }

    diagnostics.value = {
        status: $gettext("Requesting microphone access"), mime: "", chunks: 0, bytes: 0,
        queuedBytes: 0, peakDb: null, closeCode: null, error: "",
    };
    connecting.value = true;
    try {
        micStream = await navigator.mediaDevices.getUserMedia({
            audio: {
                deviceId: selectedDeviceId.value ? { exact: selectedDeviceId.value } : undefined,
                echoCancellation: false,
                noiseSuppression: true,
                autoGainControl: false,
            },
            video: false,
        });

        if (disposed) { stopLive(); return; }
        audioCtx = new AudioContext();
        await audioCtx.resume();
        const src = audioCtx.createMediaStreamSource(micStream);
        // Voice gain only. Compression and limiting belong to Clive;
        // this graph never receives or processes the station's music.
        const masterBus = audioCtx.createGain();
        masterBus.gain.value = voiceGainFromDb(micGainDb.value);
        voiceGainNode = masterBus;

        // Dry voice
        src.connect(masterBus);

        // Studio Reverb
        const convolver = audioCtx.createConvolver();
        convolver.buffer = createStudioImpulse(audioCtx);
        reverbGainNode = audioCtx.createGain();
        reverbGainNode.gain.value = reverbPercent.value / 100;
        src.connect(convolver);
        convolver.connect(reverbGainNode);
        reverbGainNode.connect(masterBus);

        // Echo / Delay
        const delay = audioCtx.createDelay(1.0);
        delay.delayTime.value = 0.24;
        const feedback = audioCtx.createGain();
        feedback.gain.value = 0.28;
        echoGainNode = audioCtx.createGain();
        echoGainNode.gain.value = echoPercent.value / 100;
        src.connect(delay);
        delay.connect(feedback);
        feedback.connect(delay);
        delay.connect(echoGainNode);
        echoGainNode.connect(masterBus);

        // VU Meter
        analyserNode = audioCtx.createAnalyser();
        analyserNode.fftSize = 256;
        masterBus.connect(analyserNode);
        resumeVu();

        // Zero-latency local headphone monitor ("Música + Voz")
        localMonitorGain = audioCtx.createGain();
        localMonitorGain.gain.value = monitorMode.value === "music_voice" ? 0.85 : 0;
        masterBus.connect(localMonitorGain);
        localMonitorGain.connect(audioCtx.destination);

        // Processed stream destination -> WebCast WebSocket -> Liquidsoap input.harbor
        const dest = audioCtx.createMediaStreamDestination();
        masterBus.connect(dest);

        const url = new URL(wssUrl.value);
        url.protocol = window.location.protocol === "https:" ? "wss:" : "ws:";
        url.host = window.location.host;
        // WebCast credentials belong in hello, not in the WebSocket URL.
        url.username = "";
        url.password = "";

        const preferredMimes = [
            "audio/webm;codecs=opus",
            "audio/mp4;codecs=mp4a.40.2",
            "audio/mp4",
            "audio/webm",
        ];
        const chosenMime =
            preferredMimes.find((m) => MediaRecorder.isTypeSupported(m)) ?? "";

        mediaRecorder = new MediaRecorder(
            dest.stream,
            chosenMime
                ? { mimeType: chosenMime, audioBitsPerSecond: 128000 }
                : { audioBitsPerSecond: 128000 },
        );

        const actualMime = mediaRecorder.mimeType || chosenMime || "audio/mp4";

        diagnostics.value.mime = actualMime;
        diagnostics.value.status = $gettext("Connecting to Talk on Air");
        const recorder = mediaRecorder;
        const socket = new WebSocket(url.toString(), "webcast");
        ws = socket;
        await new Promise<void>((resolve, reject) => {
            let accepted = false;
            let failed = false;
            let authTimer: ReturnType<typeof setTimeout> | undefined;
            const timeout = setTimeout(() => fail($gettext("Connection timeout")), 10000);
            const fail = (reason: string) => {
                if (failed) return;
                failed = true;
                clearTimeout(timeout);
                clearTimeout(authTimer);
                cancelConnection = null;
                if (ws !== socket) return;
                diagnostics.value.error = reason;
                diagnostics.value.status = $gettext("Transmission failed");
                if (!accepted) {
                    reject(new Error(reason));
                } else {
                    stopLive();
                    if (!stopping.value && !disposed) notifyError($gettext("Talk on Air was disconnected."));
                }
            };
            cancelConnection = () => {
                clearTimeout(timeout);
                clearTimeout(authTimer);
                if (!accepted) reject(new Error("Connection cancelled"));
            };
            socket.onerror = () => fail($gettext("WebSocket connection error."));
            socket.onclose = (event) => {
                diagnostics.value.closeCode = event.code;
                fail($gettext("Connection closed by the browser or server."));
            };
            socket.onopen = () => {
                if (socket.protocol !== "webcast") {
                    fail($gettext("WebCast protocol not accepted"));
                    return;
                }
                try {
                    recorder.ondataavailable = (ev) => {
                        if (ev.data.size > 0 && socket.readyState === WebSocket.OPEN) {
                            socket.send(ev.data);
                            diagnostics.value.chunks++;
                            diagnostics.value.bytes += ev.data.size;
                            diagnostics.value.queuedBytes = socket.bufferedAmount;
                        }
                    };
                    recorder.onerror = (event) => {
                        const error = (event as Event & { error?: DOMException }).error;
                        fail($gettext("Audio recorder failed.") + (error ? ` (${error.name})` : ""));
                    };
                    socket.send(JSON.stringify({
                        type: "hello",
                        data: {
                            mime: actualMime,
                            user: "source",
                            password: password.value,
                            audio: { channels: 2, bitrate: 128 },
                        },
                    }));
                    recorder.start(150);
                    // Harbor authenticates after opening the socket. Allow immediate
                    // rejections to arrive; this is not proof of audio at the public output.
                    authTimer = setTimeout(() => {
                        if (ws !== socket || socket.readyState !== WebSocket.OPEN) {
                            fail($gettext("WebSocket disconnected during authentication"));
                            return;
                        }
                        clearTimeout(timeout);
                        accepted = true;
                        cancelConnection = null;
                        resolve();
                    }, 1000);
                } catch {
                    fail($gettext("Cannot start audio transmission"));
                }
            };
        });

        await pushBgVolume();
        if (ws !== socket || socket.readyState !== WebSocket.OPEN) return;
        isLive.value = true;
        diagnostics.value.status = $gettext("Connected — check your voice on the public stream");
        notifySuccess($gettext("Your microphone is connected. Check the public stream."));
    } catch (error) {
        if (!diagnostics.value.error) {
            // Only expose the error type, never credentials or a connection URL.
            diagnostics.value.error = error instanceof Error ? error.name : $gettext("Unknown error");
        }
        diagnostics.value.status = $gettext("Transmission failed");
        stopLive();
        if (!disposed) notifyError($gettext("Could not activate the microphone or connect to Talk on Air."));
    } finally {
        connecting.value = false;
    }
};

onMounted(() => {
    void loadConfig();
});

onBeforeUnmount(() => {
    disposed = true;
    stopLive();
    stopCueMonitor();
});
</script>

<style scoped>
.talkover-panel {
    display: flex;
    flex-direction: column;
    max-height: min(70vh, 30rem);
    max-height: min(70dvh, 30rem);
    overflow: hidden;
    background: var(--mc-surface-2);
    border-color: var(--mc-border) !important;
    color: var(--mc-text);
}
.talkover-panel.is-live {
    background: var(--mc-live-soft);
    border-color: var(--mc-live) !important;
}
.talkover-panel > :first-child,
.talkover-main {
    flex-shrink: 0;
}
.talkover-content {
    display: flex;
    flex-direction: column;
    min-height: 0;
    gap: 0.5rem;
}
.talkover-settings {
    min-height: 0;
    overflow-y: auto;
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
.talkover-section {
    padding: 0.5rem 0;
    border-top: 1px solid var(--mc-border);
}
.talkover-section > summary {
    cursor: pointer;
}
.talkover-section > summary:focus-visible {
    outline: 2px solid var(--mc-primary);
    outline-offset: 2px;
}

.mcast-range {
    height: 1.4rem;
    background: transparent;
}
.mcast-range::-webkit-slider-runnable-track {
    height: 6px;
    border-radius: 999px;
    background: var(--mc-border);
    border: 1px solid var(--mc-border);
}
.mcast-range::-webkit-slider-thumb {
    width: 16px;
    height: 16px;
    margin-top: -6px;
    border-radius: 50%;
    background: var(--mc-primary);
    border: 2px solid var(--mc-surface);
    box-shadow: 0 0 0 2px var(--mc-primary-soft);
}
.mcast-range::-moz-range-track {
    height: 6px;
    border-radius: 999px;
    background: var(--mc-border);
    border: 1px solid var(--mc-border);
}
.mcast-range::-moz-range-thumb {
    width: 16px;
    height: 16px;
    border-radius: 50%;
    background: var(--mc-primary);
    border: 2px solid var(--mc-surface);
}
</style>
