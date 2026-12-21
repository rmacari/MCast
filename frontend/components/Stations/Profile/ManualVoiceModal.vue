<template>
    <div v-if="visible" class="modal fade show d-block" tabindex="-1" role="dialog" style="background: rgba(0,0,0,0.55);" @click.self="close">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="background: var(--mc-surface); color: var(--mc-text); border: 1px solid var(--mc-border);">
                <div class="modal-header py-2 px-3" style="border-color: var(--mc-border);">
                    <h5 class="modal-title h6 mb-0">🎙️ {{ $gettext('Add voice break') }}</h5>
                    <button type="button" class="btn-close" :disabled="enqueuing" @click="close" />
                </div>
                <div class="modal-body p-3 d-flex flex-column gap-3">
                    <div v-if="loading" class="text-center py-3 small text-body-secondary">{{ $gettext('Loading...') }}</div>
                    <template v-else>
                        <div>
                            <label for="manual-voice-announcer" class="form-label small mb-1">{{ $gettext('Announcer') }}</label>
                            <select id="manual-voice-announcer" v-model="announcerId" class="form-select form-select-sm" :disabled="generating || enqueuing">
                                <option v-for="item in announcers" :key="item.id" :value="item.id">
                                    {{ item.name }}{{ item.id === scheduledAnnouncerId ? ' (' + $gettext('On schedule now') + ')' : '' }}
                                </option>
                            </select>
                        </div>
                        <div>
                            <label for="manual-voice-text" class="form-label small mb-1">{{ $gettext('Text to speak') }}</label>
                            <textarea
                                id="manual-voice-text"
                                v-model="text"
                                class="form-control form-control-sm"
                                rows="4"
                                maxlength="1000"
                                :disabled="generating || enqueuing"
                                :placeholder="$gettext('Type the exact text to be spoken. No automatic rewriting or time/greeting is added.')"
                            />
                            <div class="d-flex justify-content-between small text-body-secondary mt-1">
                                <span>{{ $gettext('Previewing never puts audio on air.') }}</span>
                                <span>{{ text.length }}/1000</span>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-primary fw-semibold px-3"
                                :disabled="generating || enqueuing || !announcerId || !text.trim()"
                                @click="generate"
                            >
                                🎙️ {{ generating ? $gettext('Generating voice...') : (draft ? $gettext('Generate again') : $gettext('Generate voice')) }}
                            </button>
                        </div>
                        <div v-if="error" role="alert" class="alert alert-danger py-2 mb-0 small">{{ error }}</div>
                        <div v-if="draft" class="p-3 rounded-3 border" style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;">
                            <div class="d-flex justify-content-between align-items-center mb-1 small">
                                <strong>{{ draft.announcer_name }}</strong>
                                <span class="text-body-secondary">{{ $gettext('Voice-only preview') }} · {{ draft.duration }}s</span>
                            </div>
                            <audio :key="draft.audioUrl" class="w-100 mb-3" controls preload="none" :src="draft.audioUrl" />
                            <div class="mb-3">
                                <label class="form-label small fw-semibold mb-1">{{ $gettext('Playback mode') }}</label>
                                <div class="d-flex gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm flex-grow-1"
                                        :class="deliveryMode === 'mixed_over_music' ? 'btn-primary' : 'btn-outline-secondary'"
                                        :disabled="enqueuing"
                                        @click="deliveryMode = 'mixed_over_music'"
                                    >
                                        {{ $gettext('Mixed over music') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm flex-grow-1"
                                        :class="deliveryMode === 'separated' ? 'btn-primary' : 'btn-outline-secondary'"
                                        :disabled="enqueuing"
                                        @click="deliveryMode = 'separated'"
                                    >
                                        {{ $gettext('Separated') }}
                                    </button>
                                </div>
                                <div class="small text-body-secondary mt-1">
                                    <template v-if="deliveryMode === 'mixed_over_music'">
                                        {{ $gettext('Plays over the start of the target song') }} ({{ $gettext('Delay') }} <strong>{{ stationMixDelay }}s</strong> · {{ $gettext('Background volume') }} <strong>{{ stationMixDuck }}%</strong>).
                                    </template>
                                    <template v-else>
                                        {{ $gettext('Plays as a standalone break between songs without overlapping.') }}
                                    </template>
                                </div>
                            </div>
                            <div v-if="deliveryMode === 'mixed_over_music'" class="mb-3 small text-body-secondary">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-info"
                                    :disabled="mixPreviewing || enqueuing"
                                    @click="previewMixedOffline"
                                >
                                    🎧 {{ mixPreviewing ? $gettext('Rendering mixed preview...') : $gettext('Preview mixed with real music') }}
                                </button>
                                <div v-if="mixPreviewUrl" class="mt-2">
                                    <div class="small text-success mb-1">{{ mixPreviewTrackLabel }}</div>
                                    <audio :key="mixPreviewUrl" class="w-100" controls :src="mixPreviewUrl" />
                                </div>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-sm btn-primary flex-grow-1"
                                    :disabled="generating || enqueuing"
                                    @click="accept('play_next')"
                                >
                                    ⚡ {{ enqueuing ? $gettext('Adding...') : $gettext('Accept & play next') }}
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm mcast-action-btn flex-grow-1"
                                    :disabled="generating || enqueuing"
                                    @click="accept('normal')"
                                >
                                    {{ enqueuing ? $gettext('Adding...') : $gettext('Accept & add to queue') }}
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref, watch } from "vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const emit = defineEmits<{
    (e: "queued"): void;
}>();

const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();
const { getStationApiUrl } = useApiRouter();

const aiApi = getStationApiUrl("/ai-announcers");
const enqueueApi = getStationApiUrl("/queue/manual-voice");

const visible = ref(false);
const loading = ref(false);
const generating = ref(false);
const enqueuing = ref(false);
const error = ref("");
const announcers = ref<{ id: string; name: string }[]>([]);
const scheduledAnnouncerId = ref("");
const announcerId = ref("");
const text = ref("");
const draft = ref<{ draft_id: string; announcer_name: string; duration: number; audioUrl: string } | null>(null);
const deliveryMode = ref<"separated" | "mixed_over_music">("mixed_over_music");
const stationMixDelay = ref(1.0);
const stationMixDuck = ref(20);
const mixPreviewing = ref(false);
const mixPreviewUrl = ref("");
const mixPreviewTrackLabel = ref("");

watch([announcerId, text], () => {
    if (draft.value) {
        draft.value = null;
        mixPreviewUrl.value = "";
        mixPreviewTrackLabel.value = "";
    }
});

const open = async () => {
    visible.value = true;
    error.value = "";
    draft.value = null;
    deliveryMode.value = "mixed_over_music";
    mixPreviewUrl.value = "";
    mixPreviewTrackLabel.value = "";
    loading.value = true;
    try {
        const [{ data: state }, previewRes] = await Promise.all([
            axios.get<{ announcers: { id: string; name: string }[]; automation?: { mix_delay_seconds?: number; mix_duck_percent?: number } }>(aiApi.value),
            axios.post<{ announcer?: { id: string } | null }>(`${aiApi.value}/preview`, {}).catch(() => ({ data: { announcer: null } })),
        ]);
        announcers.value = state.announcers ?? [];
        stationMixDelay.value = state.automation?.mix_delay_seconds ?? 1.0;
        stationMixDuck.value = state.automation?.mix_duck_percent ?? 20;
        scheduledAnnouncerId.value = previewRes.data?.announcer?.id ?? "";
        announcerId.value = scheduledAnnouncerId.value || announcers.value[0]?.id || "";
    } catch {
        error.value = $gettext("Could not load AI announcers.");
    } finally {
        loading.value = false;
    }
};

const close = () => {
    if (enqueuing.value) return;
    visible.value = false;
};

const generate = async () => {
    if (generating.value || enqueuing.value || !announcerId.value || !text.value.trim()) return;
    generating.value = true;
    error.value = "";
    try {
        const { data } = await axios.post<{ draft_id: string; announcer_name: string; duration: number }>(
            `${aiApi.value}/manual/generate`,
            { announcer_id: announcerId.value, text: text.value },
            { timeout: 70000 },
        );
        draft.value = {
            ...data,
            audioUrl: `${aiApi.value}/manual/${data.draft_id}/audio?t=${Date.now()}`,
        };
    } catch (cause) {
        const msg = (cause as { response?: { data?: { message?: string } } })?.response?.data?.message;
        error.value = typeof msg === "string" ? $gettext(msg) : $gettext("Could not generate voice audio.");
    } finally {
        generating.value = false;
    }
};

const previewMixedOffline = async () => {
    if (!draft.value || mixPreviewing.value) return;
    mixPreviewing.value = true;
    mixPreviewUrl.value = "";
    error.value = "";
    try {
        const { data } = await axios.post<{ media_title?: string; media_artist?: string }>(`${aiApi.value}/automation/mixed-preview`, {
            manual_draft_id: draft.value.draft_id,
            delivery_mode: "mixed_over_music",
            mix_delay_seconds: stationMixDelay.value,
            mix_duck_percent: stationMixDuck.value,
        }, { timeout: 60000 });
        mixPreviewTrackLabel.value = [data.media_title, data.media_artist].filter(Boolean).join(" — ");
        mixPreviewUrl.value = `${aiApi.value}/automation/mixed-preview-audio?t=${Date.now()}`;
    } catch (cause) {
        const msg = (cause as { response?: { data?: { message?: string } } })?.response?.data?.message;
        error.value = typeof msg === "string" ? $gettext(msg) : $gettext("Could not render mixed preview.");
    } finally {
        mixPreviewing.value = false;
    }
};

const accept = async (mode: "normal" | "play_next") => {
    if (!draft.value || enqueuing.value || generating.value) return;
    enqueuing.value = true;
    error.value = "";
    try {
        const { data } = await axios.post<{ target_title?: string; target_artist?: string }>(enqueueApi.value, {
            draft_id: draft.value.draft_id,
            mode,
            delivery_mode: deliveryMode.value,
        });
        const targetLabel = [data?.target_title, data?.target_artist].filter(Boolean).join(" — ");
        notifySuccess(
            deliveryMode.value === "mixed_over_music"
                ? (targetLabel
                    ? `${$gettext("Voice break bound to play over")}: ${targetLabel}`
                    : $gettext("Voice break bound to play over the target song."))
                : (mode === "play_next" ? $gettext("Voice break queued to play next.") : $gettext("Voice break added to queue.")),
        );
        draft.value = null;
        mixPreviewUrl.value = "";
        text.value = "";
        visible.value = false;
        emit("queued");
    } catch (cause) {
        const msg = (cause as { response?: { data?: { message?: string } } })?.response?.data?.message;
        error.value = typeof msg === "string" ? $gettext(msg) : $gettext("Could not add voice break to queue.");
    } finally {
        enqueuing.value = false;
    }
};

defineExpose({ open });
</script>
