<template>
    <section class="card">
        <audio
            ref="previewAudioEl"
            preload="none"
            playsinline
            class="d-none"
            @ended="stopPreview"
            @error="onPreviewError"
        />
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h3 class="card-title mb-0">
                    {{ $gettext('Upcoming Audio Queue') }}
                </h3>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-1">
                <div class="dropdown">
                    <button
                        type="button"
                        class="btn btn-sm btn-primary dropdown-toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        :disabled="busy"
                    >
                        + {{ $gettext('Include') }}
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <button type="button" class="dropdown-item" @click="openMediaPicker">
                                🎵 {{ $gettext('Media') }}
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item" @click="openManualVoice">
                                🎙️ {{ $gettext('Voice break') }}
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item" @click="openInternalRequest">
                                🎧 {{ $gettext('Listener Request') }}
                            </button>
                        </li>
                        <li>
                            <button type="button" class="dropdown-item" @click="openBulletinModal">
                                🌦️ {{ $gettext('Weather & Traffic') }}
                            </button>
                        </li>
                    </ul>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="loading"
                    :title="$gettext('Refresh')"
                    @click="loadQueue"
                >
                    ↻
                </button>
            </div>
        </div>

        <div class="card-body p-0 flex-grow-1">
            <div v-if="loading && !queueItems.length" class="text-center py-4">
                <div class="spinner-border spinner-border-sm text-primary" role="status" />
            </div>

            <div v-else-if="!queueItems.length" class="p-4 text-center small text-body-secondary">
                {{ $gettext('Queue is currently empty — AutoDJ will populate upcoming tracks automatically.') }}
            </div>

            <div v-else class="list-group list-group-flush">
                <div
                    v-for="(item, idx) in visibleQueueItems"
                    :key="itemKey(item, idx)"
                    class="list-group-item d-flex align-items-center justify-content-between gap-3 py-2 px-3"
                    :style="item.is_ai_announcer || item.playlist === 'MCast IA' || item.song?.artist === 'MCast IA' || item.song?.artist === 'AI Announcer'
                        ? 'background: rgba(249, 115, 22, 0.08); border-color: var(--mc-border); border-left: 3px solid var(--mc-primary, #f97316);'
                        : 'background: transparent; border-color: var(--mc-border);'"
                >
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span
                            class="badge rounded-2 flex-shrink-0"
                            :style="idx === 0
                                ? `background: var(--mc-primary-soft); color: var(--mc-primary); min-width: ${queueBadgeMode === 'time' ? '44px' : '28px'};`
                                : `background: var(--mc-surface-2); color: var(--mc-muted); min-width: ${queueBadgeMode === 'time' ? '44px' : '28px'};`"
                            :title="queueBadgeMode === 'time' ? `#${idx + 1}` : ''"
                        >
                            {{ formatQueueBadge(item, idx) }}
                        </span>
                        <button
                            v-if="item.links?.play"
                            type="button"
                            class="btn btn-sm btn-primary rounded-circle p-0 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                            style="width: 28px; height: 28px; font-size: 0.7rem; background-color: var(--mc-primary, #ff5a1f); border-color: var(--mc-primary, #ff5a1f); color: #ffffff;"
                            :title="playingKey === itemKey(item, idx) ? $gettext('Parar prévia') : $gettext('Ouvir prévia do áudio')"
                            @click="togglePreview(item, idx)"
                        >
                            {{ playingKey === itemKey(item, idx) ? '■' : '▶' }}
                        </button>
                        <div class="min-w-0">
                            <div class="fw-semibold small text-truncate">
                                {{ item.song?.title || item.song?.text || $gettext('Unknown Track') }}
                            </div>
                            <div class="small text-body-secondary text-truncate">
                                <template v-if="item.is_ai_announcer || item.playlist === 'MCast IA' || item.playlist === 'Locução' || item.playlist === 'Locução Solicitada' || item.song?.artist === 'MCast IA' || item.song?.artist?.startsWith('MCast IA - ') || item.song?.artist === 'AI Announcer' || item.song?.artist === 'Pedido do Ouvinte' || item.song?.artist?.startsWith('Pedido do Ouvinte - ') || item.song?.artist === 'Pedido de Ouvinte VIP' || item.song?.artist?.startsWith('Pedido de Ouvinte VIP - ') || item.song?.artist === 'Pedido do Cliente' || item.song?.artist === 'Pedido Musical'">
                                    <span class="badge rounded-pill px-2" style="background: var(--mc-primary-soft, rgba(249,115,22,0.16)); color: var(--mc-primary, #f97316); font-weight: 600;">
                                        🎙️ {{ item.song?.artist?.startsWith('Pedido de Ouvinte VIP - ') ? item.song.artist : (item.song?.artist?.startsWith('Pedido do Ouvinte - ') ? item.song.artist : ((item.song?.artist === 'Pedido do Ouvinte' || item.song?.artist === 'Pedido de Ouvinte VIP' || item.song?.artist === 'Pedido do Cliente' || item.song?.artist === 'Pedido Musical') ? $gettext('Listener Request') : ((item.playlist === 'Locução' || item.playlist === 'Locução Solicitada') ? $gettext('Requested voice break') : (item.song?.artist?.startsWith('MCast IA - ') ? item.song.artist : 'MCast IA')))) }}
                                    </span>
                                </template>
                                <template v-else>
                                    <span v-if="item.song?.artist">{{ item.song.artist }} · </span>
                                    <span style="color: var(--mc-primary);">
                                        {{ item.playlist || (item.is_request ? $gettext('Listener Request') : $gettext('Queued Manually')) }}
                                    </span>
                                </template>
                            </div>
                            <div
                                v-if="item.mcast_mixed_voice"
                                class="mt-1 d-inline-flex align-items-center gap-2 px-2 py-1 rounded-3 border small"
                                style="background: rgba(249, 115, 22, 0.08); border-color: rgba(249, 115, 22, 0.3) !important; max-width: 100%;"
                            >
                                <button
                                    v-if="item.mcast_mixed_voice.audio_url"
                                    type="button"
                                    class="btn btn-sm btn-outline-primary rounded-circle p-0 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                    style="width: 22px; height: 22px; font-size: 0.65rem;"
                                    :aria-label="playingKey === 'mixed-' + item.mcast_mixed_voice.id ? $gettext('Stop mixed voice preview') : $gettext('Play mixed voice preview')"
                                    :title="playingKey === 'mixed-' + item.mcast_mixed_voice.id ? $gettext('Parar prévia') : $gettext('Ouvir prévia da locução')"
                                    @click="toggleMixedPreview(item.mcast_mixed_voice)"
                                >
                                    {{ playingKey === 'mixed-' + item.mcast_mixed_voice.id ? '■' : '▶' }}
                                </button>
                                <span class="fw-semibold text-truncate" style="color: var(--mc-primary, #f97316); font-size: 0.78rem;">
                                    🎙️ {{ item.mcast_mixed_voice.announcer_name }}<template v-if="item.mcast_mixed_voice.is_manual"> ({{ $gettext('Manual') }})</template> · +{{ item.mcast_mixed_voice.mix_delay_seconds }}s
                                </span>
                                <span
                                    class="badge rounded-pill flex-shrink-0"
                                    style="font-size: 0.68rem;"
                                    :class="item.mcast_mixed_voice.status === 'sent' ? 'text-bg-info' : (item.mcast_mixed_voice.status === 'failed' ? 'text-bg-danger' : 'text-bg-secondary')"
                                >
                                    {{ item.mcast_mixed_voice.status === 'sent' ? $gettext('Sent to AutoDJ') : (item.mcast_mixed_voice.status === 'failed' ? $gettext('Unavailable') : $gettext('Waiting')) }}
                                </span>
                                <button
                                    v-if="!item.sent_to_autodj && item.mcast_mixed_voice.status !== 'sent' && !item.mcast_mixed_voice.is_manual"
                                    type="button"
                                    class="btn btn-sm btn-outline-warning rounded-circle p-0 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                    style="width: 22px; height: 22px; font-size: 0.7rem; line-height: 1;"
                                    :disabled="busy || regeneratingId === item.mcast_mixed_voice.id"
                                    title="Regerar áudio desta locução"
                                    @click="regenerateMixedVoice(item.mcast_mixed_voice)"
                                >
                                    <span v-if="regeneratingId === item.mcast_mixed_voice.id" class="spinner-border spinner-border-sm" style="width: 10px; height: 10px;" role="status" aria-hidden="true" />
                                    <span v-else>↻</span>
                                </button>
                                <button
                                    v-if="!item.sent_to_autodj && item.mcast_mixed_voice.status !== 'sent'"
                                    type="button"
                                    class="btn btn-sm btn-outline-danger rounded-circle p-0 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                    style="width: 22px; height: 22px; font-size: 0.7rem; line-height: 1;"
                                    :disabled="busy"
                                    :aria-label="$gettext('Remover locução anexada')"
                                    :title="$gettext('Remover apenas a locução (mantém a música na fila)')"
                                    @click="removeMixedVoice(item)"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-shrink-0">
                        <span
                            v-if="item.cued_at"
                            class="small text-body-secondary d-none sm:inline"
                        >
                            {{ formatTime(item.cued_at) }}
                        </span>
                        <span
                            v-if="item.sent_to_autodj"
                            class="badge rounded-pill"
                            style="background: var(--mc-live-soft); color: var(--mc-live);"
                        >
                            {{ $gettext('Up Next') }}
                        </span>
                        <template v-else>
                            <button
                                v-if="item.ai_intervention_id"
                                type="button"
                                class="btn btn-sm btn-outline-warning py-0 px-2"
                                :disabled="busy || regeneratingId === item.ai_intervention_id"
                                :title="$gettext('Regerar áudio desta locução')"
                                @click="regenerateQueueIntervention(item.ai_intervention_id)"
                            >
                                <span v-if="regeneratingId === item.ai_intervention_id" class="spinner-border spinner-border-sm me-1" style="width: 10px; height: 10px;" role="status" aria-hidden="true" />
                                <span v-else>↻ </span>{{ $gettext('Regerar') }}
                            </button>
                            <button
                                v-else-if="!item.mcast_mixed_voice"
                                type="button"
                                class="btn btn-sm btn-outline-primary py-0 px-2"
                                :disabled="busy"
                                :title="$gettext('Substituir este áudio mantendo a posição na fila')"
                                @click="openReplacePicker(item)"
                            >
                                ⇄ {{ $gettext('Substituir') }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger py-0 px-2"
                                :disabled="busy"
                                @click="removeItem(item.id)"
                            >
                                {{ $gettext('Remove') }}
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="queueItems.length > 0"
            class="card-footer py-2 px-3 small text-body-secondary d-flex justify-content-between align-items-center"
            style="background: var(--mc-surface-2); border-color: var(--mc-border);"
        >
            <span>{{ queueItems.length }} {{ $gettext('queued audios') }}</span>
            <button
                v-if="queueItems.length > 5"
                type="button"
                class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold"
                style="color: var(--mc-primary);"
                @click="expanded = !expanded"
            >
                {{ expanded ? '▲ ' + $gettext('Collapse queue') : '▼ ' + $gettext('Show full queue') }}
            </button>
        </div>

        <media-browser-modal
            ref="$mediaBrowser"
            mode="file"
            :title="replacingItem ? $gettext('Substituir Áudio na Fila') : $gettext('Add Audio to Live Queue')"
            :confirm-label="replacingItem ? '⇄ ' + $gettext('Substituir') : $gettext('Incluir na Fila')"
            :secondary-confirm-label="replacingItem ? undefined : ('⚡ ' + $gettext('Tocar em Seguida'))"
            @select="onModalSelect"
            @select-secondary="onPlayNext"
        />
        <manual-voice-modal
            ref="$manualVoiceModal"
            @queued="loadQueue"
        />
        <internal-request-modal
            ref="$internalRequestModal"
            @queued="loadQueue"
        />

        <div
            v-if="showBulletinModal"
            class="modal fade show d-block"
            tabindex="-1"
            style="background: rgba(0,0,0,0.55);"
            @click.self="!bulletinBusy && (showBulletinModal = false)"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">🌦️ {{ $gettext('Include Weather & Traffic Bulletin') }}</h5>
                        <button type="button" class="btn-close" :disabled="bulletinBusy" @click="showBulletinModal = false" />
                    </div>
                    <div class="modal-body d-flex flex-column gap-3">
                        <div class="small text-body-secondary">
                            Gera o boletim em tempo real (priorizando cidades dos ouvintes conectados) com o locutor IA ativo e inclui na fila.
                        </div>
                        <div class="d-flex flex-column gap-2">
                            <label class="form-check">
                                <input v-model="bulletinWeather" type="checkbox" class="form-check-input" :disabled="bulletinBusy">
                                <span class="form-check-label fw-medium">🌤️ {{ $gettext('Weather Forecast') }}</span>
                            </label>
                            <label class="form-check">
                                <input v-model="bulletinTraffic" type="checkbox" class="form-check-input" :disabled="bulletinBusy">
                                <span class="form-check-label fw-medium">🚦 {{ $gettext('Traffic Conditions') }}</span>
                            </label>
                        </div>
                        <div>
                            <label class="form-label small fw-semibold mb-1">Modo de entrega</label>
                            <select v-model="bulletinDelivery" class="form-select form-select-sm" :disabled="bulletinBusy">
                                <option value="mixed_over_music">🎙️ Em cima da próxima música (talkover — nunca em vinhetas)</option>
                                <option value="separated">🎵 Separado na fila</option>
                            </select>
                        </div>
                        <div v-if="bulletinDelivery === 'separated'">
                            <label class="form-label small fw-semibold mb-1">Posição na fila</label>
                            <select v-model="bulletinMode" class="form-select form-select-sm" :disabled="bulletinBusy">
                                <option value="play_next">⚡ Fura fila (tocar como próximo)</option>
                                <option value="normal">📋 Fila normal</option>
                            </select>
                        </div>
                        <div v-if="bulletinDraft" class="p-3 rounded-3 border bg-body-tertiary d-flex flex-column gap-2">
                            <div class="d-flex align-items-center justify-content-between small">
                                <span class="fw-semibold">🎙️ Prévia — {{ bulletinDraft.announcer_name }} ({{ bulletinDraft.duration.toFixed(1) }}s)</span>
                                <span class="badge text-bg-info">Aguardando aprovação</span>
                            </div>
                            <div class="small text-body-secondary fst-italic">"{{ bulletinDraft.text }}"</div>
                            <audio :key="bulletinDraft.audioUrl" class="w-100" controls preload="auto" :src="bulletinDraft.audioUrl" />
                        </div>
                        <div v-if="bulletinError" class="alert alert-danger py-2 px-3 small mb-0">
                            {{ bulletinError }}
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="bulletinBusy" @click="showBulletinModal = false">
                            Cancelar
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary"
                            :disabled="bulletinBusy || (!bulletinWeather && !bulletinTraffic)"
                            @click="generateBulletinDraft"
                        >
                            <span v-if="bulletinBusy && !bulletinQueueing" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" />
                            {{ bulletinBusy && !bulletinQueueing ? 'Gerando prévia...' : (bulletinDraft ? '↻ Gerar Novamente' : '🎙️ Gerar Prévia do Áudio') }}
                        </button>
                        <button
                            v-if="bulletinDraft"
                            type="button"
                            class="btn btn-sm btn-success"
                            :disabled="bulletinBusy"
                            @click="approveBulletinToQueue"
                        >
                            <span v-if="bulletinQueueing" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" />
                            {{ bulletinQueueing ? 'Incluindo...' : '✅ Aprovar e Incluir na Fila' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, useTemplateRef } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import InternalRequestModal from "~/components/Stations/Profile/InternalRequestModal.vue";
import ManualVoiceModal from "~/components/Stations/Profile/ManualVoiceModal.vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface QueueRecord {
    id: number;
    media_path?: string | null;
    cued_at?: number;
    played_at?: number;
    sent_to_autodj?: boolean;
    is_request?: boolean;
    is_ai_announcer?: boolean;
    mcast_mixed_voice?: {
        id: string;
        announcer_name: string;
        type: string;
        is_manual: boolean;
        mix_delay_seconds: number;
        mix_duck_percent: number;
        duration: number;
        status: "queued" | "sent" | "failed";
        audio_url: string | null;
    } | null;
    playlist?: string | null;
    ai_intervention_id?: string | null;
    song?: {
        title?: string;
        artist?: string;
        text?: string;
    };
    links?: {
        self?: string;
        play?: string;
        replace?: string;
    };
}

const station = useStationData();
const { axios, axiosSilent } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const queueBadgeMode = computed<"time" | "position">(() => {
    const mode = (station.value as any)?.backend_config?.queue_badge_mode;
    return mode === "position" ? "position" : "time";
});

const formatQueueBadge = (item: QueueRecord, idx: number): string => {
    if (queueBadgeMode.value === "position") {
        return `#${idx + 1}`;
    }
    const ts = item.played_at || item.cued_at;
    if (!ts || ts <= 0) {
        return `#${idx + 1}`;
    }
    const tz = (station.value as any)?.timezone;
    try {
        return new Intl.DateTimeFormat("pt-BR", {
            hour: "2-digit",
            minute: "2-digit",
            hour12: false,
            ...(tz ? { timeZone: tz } : {}),
        }).format(new Date(ts * 1000));
    } catch {
        const d = new Date(ts * 1000);
        return `${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
    }
};

const loading = ref(true);
const busy = ref(false);
const expanded = ref(false);
const queueItems = ref<QueueRecord[]>([]);
const visibleQueueItems = computed(() =>
    expanded.value ? queueItems.value : queueItems.value.slice(0, 5),
);
const $mediaBrowser = useTemplateRef("$mediaBrowser");
const $manualVoiceModal = useTemplateRef("$manualVoiceModal");
const openManualVoice = () => {
    $manualVoiceModal.value?.open();
};
const $internalRequestModal = useTemplateRef("$internalRequestModal");
const openInternalRequest = () => {
    $internalRequestModal.value?.open();
};
let refreshTimer: number | null = null;

const playingKey = ref<string | null>(null);
const previewAudioEl = ref<HTMLAudioElement | null>(null);

const itemKey = (item: QueueRecord, idx: number): string => {
    return (
        item.links?.self || `${item.links?.play ?? ""}:${item.cued_at ?? idx}`
    );
};

let activeBlobUrl: string | null = null;

const stopPreview = () => {
    const audio = previewAudioEl.value;
    if (audio) {
        audio.pause();
        audio.removeAttribute("src");
        audio.load();
    }
    if (activeBlobUrl) {
        URL.revokeObjectURL(activeBlobUrl);
        activeBlobUrl = null;
    }
    playingKey.value = null;
};

const sameOriginUrl = (url: string): string => {
    try {
        const parsed = new URL(url, window.location.origin);
        return parsed.host === window.location.host
            ? `${parsed.pathname}${parsed.search}${parsed.hash}`
            : url;
    } catch {
        return url;
    }
};

const onPreviewError = () => {
    const audio = previewAudioEl.value;
    if (!playingKey.value || !audio || !audio.getAttribute("src")) {
        return;
    }
    const code = audio.error?.code;
    console.error("[LiveQueuePanel] audio preview error", {
        code,
        src: audio.currentSrc || audio.getAttribute("src"),
    });
    stopPreview();
    notifyError(
        $gettext("Could not play audio preview.") +
            (code ? ` (code ${code})` : ""),
    );
};

const playDirectAudio = async (url: string, key: string) => {
    if (playingKey.value === key) {
        stopPreview();
        return;
    }
    stopPreview();
    const audio = previewAudioEl.value;
    if (!audio) {
        return;
    }
    const normalizedUrl = sameOriginUrl(url);
    playingKey.value = key;
    audio.volume = 1.0;

    if (normalizedUrl.includes("/ai-announcers/")) {
        try {
            const fetchUrl = normalizedUrl.includes("?")
                ? `${normalizedUrl}&format=mp3`
                : `${normalizedUrl}?format=mp3`;
            const resp = await axios.get(fetchUrl, { responseType: "blob" });
            if (playingKey.value !== key) {
                return;
            }
            const mime = String(resp.headers?.["content-type"] ?? "").includes("mpeg") ? "audio/mpeg" : "audio/wav";
            const blob = new Blob([resp.data], { type: mime });
            activeBlobUrl = URL.createObjectURL(blob);
            audio.src = activeBlobUrl;
        } catch (err: unknown) {
            if (playingKey.value === key) {
                const status = (err as { response?: { status?: number } })?.response?.status;
                console.error("[LiveQueuePanel] AI audio fetch failed", { status, err, src: normalizedUrl });
                stopPreview();
                notifyError(
                    status === 404
                        ? $gettext("Áudio da locução não encontrado (404). Clique em Regerar.")
                        : $gettext("Could not play audio preview.") + (status ? ` (HTTP ${status})` : ""),
                );
            }
            return;
        }
    } else {
        audio.src = normalizedUrl;
    }

    void audio.play().catch((err: unknown) => {
        if (playingKey.value === key) {
            console.error("[LiveQueuePanel] audio.play() rejected", {
                err,
                src: normalizedUrl,
            });
            stopPreview();
            notifyError($gettext("Could not play audio preview."));
        }
    });
};

const togglePreview = (item: QueueRecord, idx: number) => {
    const url =
        item.links?.play ||
        (item.ai_intervention_id
            ? `/api/station/${station.value.id}/ai-announcers/interventions/${item.ai_intervention_id}/audio`
            : undefined);
    if (!url) return;
    playDirectAudio(url, itemKey(item, idx));
};

const toggleMixedPreview = (mv: { id: string; audio_url: string | null }) => {
    if (!mv.audio_url) return;
    playDirectAudio(mv.audio_url, `mixed-${mv.id}`);
};

const loadQueue = async (_force?: unknown) => {
    if (!station.value?.id) {
        return;
    }
    loading.value = true;
    try {
        const { data } = await axiosSilent.get<QueueRecord[]>(
            `/api/station/${station.value.id}/queue`,
        );
        queueItems.value = Array.isArray(data) ? data : [];
    } catch {
        // Keep last state on transient error
    } finally {
        loading.value = false;
    }
};

const replacingItem = ref<QueueRecord | null>(null);

const openMediaPicker = () => {
    replacingItem.value = null;
    $mediaBrowser.value?.open(null);
};

const openReplacePicker = (item: QueueRecord) => {
    replacingItem.value = item;
    $mediaBrowser.value?.open(item.media_path ?? null);
};

const onModalSelect = async (filePath: string) => {
    if (replacingItem.value) {
        const target = replacingItem.value;
        replacingItem.value = null;
        await onReplaceInQueue(target, filePath);
        return;
    }
    await onAddToQueue(filePath);
};

const onReplaceInQueue = async (item: QueueRecord, filePath: string) => {
    if (!station.value?.id) {
        return;
    }
    busy.value = true;
    try {
        const url =
            item.links?.replace ||
            `/api/station/${station.value.id}/queue/${item.id}/replace`;
        await axios.put(url, { path: filePath });
        notifySuccess(
            $gettext("⇄ Áudio substituído mantendo a posição na fila!"),
        );
        await loadQueue();
    } catch {
        notifyError($gettext("Não foi possível substituir o áudio na fila."));
    } finally {
        busy.value = false;
    }
};

const onAddToQueue = async (filePath: string) => {
    if (!station.value?.id) {
        return;
    }
    busy.value = true;
    try {
        await axios.put(`/api/station/${station.value.id}/files/batch`, {
            do: "queue",
            current_directory: "",
            files: [filePath],
            dirs: [],
        });
        notifySuccess($gettext("Áudio adicionado à fila!"));
        await loadQueue();
    } catch {
        notifyError($gettext("Não foi possível adicionar o áudio à fila."));
    } finally {
        busy.value = false;
    }
};

const onPlayNext = async (filePath: string) => {
    if (!station.value?.id) {
        return;
    }
    busy.value = true;
    try {
        await axios.put(`/api/station/${station.value.id}/files/batch`, {
            do: "play_next",
            current_directory: "",
            files: [filePath],
            dirs: [],
        });
        notifySuccess(
            $gettext("⚡ Áudio enviado para tocar em seguida (antes da #1)!"),
        );
        await loadQueue();
    } catch {
        notifyError(
            $gettext("Não foi possível enviar o áudio para tocar em seguida."),
        );
    } finally {
        busy.value = false;
    }
};

const removeMixedVoice = async (item: QueueRecord) => {
    if (!station.value?.id || !item.mcast_mixed_voice) {
        return;
    }
    busy.value = true;
    try {
        if (playingKey.value === `mixed-${item.mcast_mixed_voice.id}`) {
            stopPreview();
        }
        await axios.delete(
            `/api/station/${station.value.id}/queue/${item.id}/mixed-voice`,
            {
                params: { overlay_id: item.mcast_mixed_voice.id },
            },
        );
        notifySuccess(
            $gettext("Locução removida! A música permanece na fila."),
        );
        await loadQueue();
    } catch {
        notifyError($gettext("Não foi possível remover a locução anexada."));
    } finally {
        busy.value = false;
    }
};

const removeItem = async (id: number) => {
    if (!station.value?.id) {
        return;
    }
    busy.value = true;
    try {
        await axios.delete(`/api/station/${station.value.id}/queue/${id}`);
        notifySuccess($gettext("Track removed from queue."));
        await loadQueue();
    } catch {
        notifyError($gettext("Could not remove track from queue."));
    } finally {
        busy.value = false;
    }
};

const clearQueue = async () => {
    if (!station.value?.id) {
        return;
    }
    busy.value = true;
    try {
        await axios.post(`/api/station/${station.value.id}/queue/clear`);
        notifySuccess($gettext("Queue cleared."));
        await loadQueue();
    } catch {
        notifyError($gettext("Could not clear queue."));
    } finally {
        busy.value = false;
    }
};

const formatTime = (timestamp: number): string => {
    try {
        return new Date(timestamp * 1000).toLocaleTimeString([], {
            hour: "2-digit",
            minute: "2-digit",
        });
    } catch {
        return "";
    }
};

const regeneratingId = ref<string | null>(null);

const regenerateQueueIntervention = async (interventionId: string) => {
    if (!interventionId || regeneratingId.value) {
        return;
    }
    stopPreview();
    regeneratingId.value = interventionId;
    try {
        await axios.post(`/api/station/${station.value.id}/ai-announcers/interventions/${interventionId}/regenerate`);
        notifySuccess($gettext("Locução regerada com sucesso."));
        await loadQueue(true);
    } catch {
        notifyError($gettext("Não foi possível regerar a locução."));
    } finally {
        regeneratingId.value = null;
    }
};

const regenerateMixedVoice = async (voice: NonNullable<QueueRecord["mcast_mixed_voice"]>) => {
    if (!station.value?.id || !voice?.id) {
        return;
    }
    stopPreview();
    regeneratingId.value = voice.id;
    try {
        await axios.post(`/api/station/${station.value.id}/ai-announcers/interventions/${voice.id}/regenerate`);
        notifySuccess("Áudio da locução regerado com sucesso!");
        await loadQueue();
    } catch (e: any) {
        notifyError(e?.response?.data?.message || e?.response?.data?.error || "Não foi possível regerar esta locução.");
    } finally {
        regeneratingId.value = null;
    }
};

const showBulletinModal = ref(false);
const bulletinWeather = ref(true);
const bulletinTraffic = ref(true);
const bulletinDelivery = ref<"mixed_over_music" | "separated">("mixed_over_music");
const bulletinMode = ref<"play_next" | "normal">("play_next");
const bulletinBusy = ref(false);
const bulletinQueueing = ref(false);
const bulletinError = ref("");
const bulletinDraft = ref<{ draft_id: string; announcer_name: string; duration: number; text: string; audioUrl: string } | null>(null);

const openBulletinModal = () => {
    bulletinError.value = "";
    bulletinDraft.value = null;
    showBulletinModal.value = true;
};

const generateBulletinDraft = async () => {
    if (!station.value?.id || (!bulletinWeather.value && !bulletinTraffic.value)) {
        return;
    }
    bulletinBusy.value = true;
    bulletinQueueing.value = false;
    bulletinError.value = "";
    try {
        const { data: draft } = await axios.post(`/api/station/${station.value.id}/ai-announcers/bulletin/draft`, {
            include_weather: bulletinWeather.value,
            include_traffic: bulletinTraffic.value,
        });
        bulletinDraft.value = {
            draft_id: draft.draft_id,
            announcer_name: draft.announcer_name || "Locutor",
            duration: Number(draft.duration || 0),
            text: draft.text || "",
            audioUrl: `/api/station/${station.value.id}/ai-announcers/manual/${draft.draft_id}/audio?t=${Date.now()}`,
        };
    } catch (e: any) {
        bulletinError.value = e?.response?.data?.message || e?.response?.data?.error || e?.message || "Erro ao gerar prévia do boletim.";
    } finally {
        bulletinBusy.value = false;
    }
};

const approveBulletinToQueue = async () => {
    if (!station.value?.id || !bulletinDraft.value) {
        return;
    }
    bulletinBusy.value = true;
    bulletinQueueing.value = true;
    bulletinError.value = "";
    try {
        await axios.post(`/api/station/${station.value.id}/queue/manual-voice`, {
            draft_id: bulletinDraft.value.draft_id,
            mode: bulletinMode.value,
            delivery_mode: bulletinDelivery.value,
        });
        showBulletinModal.value = false;
        bulletinDraft.value = null;
        const modeLabel = bulletinDelivery.value === "mixed_over_music"
            ? "em cima da próxima música"
            : (bulletinMode.value === "play_next" ? "fura fila" : "fila normal");
        notifySuccess(`Boletim aprovado e incluído (${modeLabel}).`);
        await loadQueue();
    } catch (e: any) {
        bulletinError.value = e?.response?.data?.message || e?.response?.data?.error || e?.message || "Erro ao incluir boletim na fila.";
    } finally {
        bulletinBusy.value = false;
        bulletinQueueing.value = false;
    }
};

onMounted(() => {
    loadQueue();
    refreshTimer = window.setInterval(loadQueue, 20000);
});

onUnmounted(() => {
    stopPreview();
    if (refreshTimer !== null) {
        window.clearInterval(refreshTimer);
    }
});
</script>
