<template>
    <div class="d-flex flex-column gap-4">
        <section class="card">
            <div class="card-body">
                <div class="mb-3 pb-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2" style="border-color: var(--mc-border) !important;">
                    <div>
                        <h2 class="h5 fw-bold mb-1">
                            {{ $gettext('Internal Audio Processing') }} — {{ station.name }}
                        </h2>
                        <p class="small text-body-secondary mb-0">
                            {{ $gettext('You can keep an internal processor (Master_me or Normalization) active alongside Clive: Clive continues receiving clean audio on /_processor_in, and internal processing acts as a safety fallback if Clive goes offline.') }}
                        </p>
                    </div>
                </div>

                <div v-if="loading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status" />
                </div>

                <form v-else class="d-flex flex-column gap-4" @submit.prevent="save">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold d-block mb-2">
                                {{ $gettext('Processing Method') }}
                            </label>
                            <div class="d-flex flex-column gap-2">
                                <label
                                    v-for="opt in methodOptions"
                                    :key="opt.value"
                                    class="p-3 rounded-3 border d-flex align-items-start gap-2"
                                    style="cursor: pointer; background: var(--mc-surface-alt, rgba(148,163,184,0.05));"
                                    :style="form.audio_processing_method === opt.value
                                        ? 'border-color: var(--mc-primary) !important; background: var(--mc-primary-soft);'
                                        : 'border-color: var(--mc-border) !important;'"
                                >
                                    <input
                                        v-model="form.audio_processing_method"
                                        type="radio"
                                        class="form-check-input mt-1"
                                        :value="opt.value"
                                    >
                                    <div>
                                        <div class="fw-semibold small">{{ opt.label }}</div>
                                        <div class="small text-body-secondary" style="font-size: 0.78rem;">
                                            {{ opt.desc }}
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <div class="col-md-6 d-flex flex-column gap-3">
                            <div
                                v-if="form.audio_processing_method !== AudioProcessingMethods.None"
                                class="p-3 rounded-3 border"
                                style="background: var(--mc-surface-alt, rgba(148,163,184,0.05)); border-color: var(--mc-border) !important;"
                            >
                                <div class="form-check form-switch mb-0">
                                    <input
                                        id="mcast_int_live"
                                        v-model="form.post_processing_include_live"
                                        class="form-check-input"
                                        type="checkbox"
                                        role="switch"
                                    >
                                    <label class="form-check-label fw-semibold small" for="mcast_int_live">
                                        {{ $gettext('Apply post-processing to live broadcasts') }}
                                    </label>
                                </div>
                                <div class="small text-body-secondary mt-1" style="font-size: 0.78rem;">
                                    {{ $gettext('Also processes live DJs/broadcasters in addition to AutoDJ.') }}
                                </div>
                            </div>

                            <div
                                v-if="form.audio_processing_method === AudioProcessingMethods.MasterMe"
                                class="p-3 rounded-3 border d-flex flex-column gap-3"
                                style="background: var(--mc-surface-alt, rgba(148,163,184,0.05)); border-color: var(--mc-border) !important;"
                            >
                                <div>
                                    <label class="form-label fw-semibold small" for="mcast_mm_preset">
                                        {{ $gettext('Master_me Preset') }}
                                    </label>
                                    <select id="mcast_mm_preset" v-model="form.master_me_preset" class="form-select">
                                        <option :value="MasterMePresets.MusicGeneral">{{ $gettext('Music General') }}</option>
                                        <option :value="MasterMePresets.SpeechGeneral">{{ $gettext('Speech General') }}</option>
                                        <option :value="MasterMePresets.EbuR128">{{ $gettext('EBU R128') }}</option>
                                        <option :value="MasterMePresets.ApplePodcasts">{{ $gettext('Apple Podcasts') }}</option>
                                        <option :value="MasterMePresets.YouTube">{{ $gettext('YouTube') }}</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label fw-semibold small" for="mcast_mm_lufs">
                                        {{ $gettext('Master_me Loudness Target (LUFS)') }}
                                    </label>
                                    <input
                                        id="mcast_mm_lufs"
                                        v-model.number="form.master_me_loudness_target"
                                        type="number"
                                        min="-50"
                                        max="0"
                                        step="1"
                                        class="form-control"
                                    >
                                    <div class="form-text">
                                        {{ $gettext('Values between -14 and -18 LUFS are ideal for web radio.') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pt-2 border-top" style="border-color: var(--mc-border) !important;">
                        <span class="small text-body-secondary">
                            {{ $gettext('Changes to internal processing require restarting the station to apply in Liquidsoap.') }}
                        </span>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary fw-semibold" :disabled="saving">
                                {{
                                    saving
                                        ? $gettext('Saving...')
                                        : (form.audio_processing_method === AudioProcessingMethods.MasterMe
                                            ? $gettext('Enable & Save Master_me')
                                            : $gettext('Save Settings'))
                                }}
                            </button>
                            <button
                                v-if="savedNeedsRestart"
                                type="button"
                                class="btn btn-warning fw-semibold"
                                :disabled="restarting"
                                @click="restartStation"
                            >
                                {{ restarting ? $gettext('Restarting...') : $gettext('↻ Restart Station Now') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import {
    AudioProcessingMethods,
    MasterMePresets,
} from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const station = useStationData();
const { getStationApiUrl } = useApiRouter();
const profileEditUrl = getStationApiUrl("/profile/edit");
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const loading = ref(true);
const saving = ref(false);
const restarting = ref(false);
const savedNeedsRestart = ref(false);
const fullBackendConfig = ref<Record<string, any>>({});

const form = ref({
    audio_processing_method: AudioProcessingMethods.MasterMe,
    post_processing_include_live: true,
    master_me_preset: MasterMePresets.MusicGeneral,
    master_me_loudness_target: -16,
    stereo_tool_license_key: "",
});

const methodOptions = [
    {
        value: AudioProcessingMethods.MasterMe,
        label: $gettext("Enable Master_me (Automatic Mastering)"),
        desc: $gettext("Open-source automatic mastering plugin with LUFS control (replaces Stereo Tool and acts as fallback if Clive goes offline)."),
    },
    {
        value: AudioProcessingMethods.Liquidsoap,
        label: $gettext("Basic Normalization & Compression"),
        desc: $gettext("Lightweight compression built into Liquidsoap with low CPU usage."),
    },
    {
        value: AudioProcessingMethods.None,
        label: $gettext("No Post-processing"),
        desc: $gettext("Raw audio without internal processing."),
    },
];

const load = async () => {
    loading.value = true;
    try {
        const { data } = await axios.get(profileEditUrl.value);
        const bc = data.backend_config ?? {};
        fullBackendConfig.value = bc;
        form.value.audio_processing_method = bc.audio_processing_method ?? AudioProcessingMethods.None;
        form.value.post_processing_include_live = bc.post_processing_include_live ?? true;
        form.value.master_me_preset = bc.master_me_preset ?? MasterMePresets.MusicGeneral;
        form.value.master_me_loudness_target = bc.master_me_loudness_target ?? -16;
        form.value.stereo_tool_license_key = bc.stereo_tool_license_key ?? "";
    } catch {
        notifyError($gettext("Failed to load processing settings."));
    } finally {
        loading.value = false;
    }
};

const save = async () => {
    saving.value = true;
    try {
        const updatedBackendConfig: Record<string, any> = {
            ...fullBackendConfig.value,
            ...form.value,
        };
        await axios.put(profileEditUrl.value, {
            backend_config: updatedBackendConfig,
        });
        fullBackendConfig.value = updatedBackendConfig;
        savedNeedsRestart.value = true;
        notifySuccess($gettext("Internal processing saved! Restart the station to apply."));
    } catch {
        notifyError($gettext("Failed to save internal processing."));
    } finally {
        saving.value = false;
    }
};

const restartStation = async () => {
    restarting.value = true;
    try {
        await axios.post(`/api/station/${station.value.id}/restart`);
        savedNeedsRestart.value = false;
        notifySuccess($gettext("Station restarted successfully!"));
    } catch {
        notifyError($gettext("Failed to restart the station."));
    } finally {
        restarting.value = false;
    }
};

onMounted(load);
</script>
