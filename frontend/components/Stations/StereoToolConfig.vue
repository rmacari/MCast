<template>
    <div class="d-flex flex-column gap-4">
        <section class="card" role="region" aria-labelledby="hdr_stereotool_settings">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1">
                                {{ $gettext('Station:') }} {{ station.name }}
                            </span>
                            <span
                                v-if="stereoToolEnabled && downloadUrl"
                                class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1"
                            >
                                ● {{ $gettext('Active with .sts Preset') }}
                            </span>
                            <span
                                v-else
                                class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-1"
                            >
                                ● {{ $gettext('Inactive') }}
                            </span>
                        </div>
                        <h2 id="hdr_stereotool_settings" class="h5 fw-bold mb-1">
                            {{ $gettext('Stereo Tool — Local Processing & Fallback') }}
                        </h2>
                        <p class="text-muted small mb-0">
                            {{ $gettext('Native in-memory library inside Liquidsoap. Acts as the primary processor or automatic fallback for Clive.') }}
                        </p>
                    </div>

                    <div class="form-check form-switch mb-0 px-3 py-2 rounded-3 border bg-body-tertiary">
                        <input
                            id="mcast_st_enabled"
                            v-model="stereoToolEnabled"
                            class="form-check-input ms-0 me-2"
                            type="checkbox"
                            role="switch"
                        >
                        <label class="form-check-label fw-semibold small" for="mcast_st_enabled">
                            {{ $gettext('Enable on this Station') }}
                        </label>
                    </div>
                </div>

                <div
                    class="mt-3 p-3 rounded-3 border d-flex flex-wrap justify-content-between align-items-center gap-3"
                    :class="downloadUrl ? 'border-success-subtle bg-success-subtle bg-opacity-10' : 'border-warning-subtle bg-warning-subtle bg-opacity-10'"
                >
                    <div>
                        <strong class="d-block small" :class="downloadUrl ? 'text-success' : 'text-warning'">
                            {{
                                downloadUrl
                                    ? $gettext('✓ Stereo Tool ready with MCast Default Preset')
                                    : $gettext('.sts preset not yet applied on this station')
                            }}
                        </strong>
                        <span class="text-muted small">
                            {{ $gettext('Automatically installed and configured with the calibrated FM preset mcast-default.sts.') }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm fw-semibold"
                        :class="downloadUrl ? 'btn-outline-light' : 'btn-primary'"
                        :disabled="applyingDefault"
                        @click="applyDefaultPreset"
                    >
                        {{
                            applyingDefault
                                ? $gettext('Applying...')
                                : (downloadUrl ? $gettext('↻ Restore MCast Default Preset') : $gettext('⚡ Install & Apply MCast Preset'))
                        }}
                    </button>
                </div>
            </div>
        </section>

        <section class="card" role="region">
            <div class="card-body p-4">
                <div class="row g-3 align-items-end">
                    <div class="col-md-7">
                        <label class="form-label fw-semibold small" for="mcast_st_license">
                            {{ $gettext('Thimeo License Key (optional)') }}
                        </label>
                        <input
                            id="mcast_st_license"
                            v-model="licenseKey"
                            type="text"
                            class="form-control font-monospace"
                            :placeholder="$gettext('Paste your Thimeo license key...')"
                        >
                        <div class="form-text">
                            {{ $gettext('A Thimeo license is required only for commercial use. Without a key, only free features remain active.') }}
                        </div>
                    </div>
                    <div class="col-md-5 d-flex flex-wrap gap-2 justify-content-md-end">
                        <button
                            type="button"
                            class="btn btn-primary fw-semibold"
                            :disabled="savingSettings"
                            @click="saveSettings"
                        >
                            {{ savingSettings ? $gettext('Saving...') : $gettext('Save Settings') }}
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
            </div>
        </section>

        <section class="card" role="region" aria-labelledby="hdr_upload_stereotool_config">
            <div class="card-body p-4">
                <h2 id="hdr_upload_stereotool_config" class="h6 fw-bold mb-3">
                    {{ $gettext('Preset File (.sts)') }}
                </h2>
                <div class="row g-4 align-items-center">
                    <div class="col-md-7">
                        <div class="small text-muted mb-2">
                            {{ $gettext('Upload a custom .sts preset exported from Stereo Tool:') }}
                        </div>
                        <flow-upload
                            :target-url="apiUrl"
                            :valid-mime-types="['.sts']"
                            @success="onFileSuccess"
                        />
                    </div>
                    <div class="col-md-5">
                        <div
                            v-if="downloadUrl"
                            class="p-3 rounded-3 border bg-body-tertiary d-flex flex-wrap justify-content-between align-items-center gap-2"
                        >
                            <div>
                                <strong class="d-block small">stereo-tool.sts</strong>
                                <span class="text-muted" style="font-size: 0.78rem;">
                                    {{ $gettext('Active preset on this station') }}
                                </span>
                            </div>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-light fw-semibold" :href="downloadUrl" target="_blank">
                                    {{ $gettext('Download') }}
                                </a>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger fw-semibold"
                                    @click="deleteConfigurationFile"
                                >
                                    {{ $gettext('Remove') }}
                                </button>
                            </div>
                        </div>
                        <div v-else class="p-3 rounded-3 border bg-body-tertiary text-muted small">
                            {{ $gettext('No .sts file configured on this station.') }}
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import FlowUpload from "~/components/Common/FlowUpload.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import {
    ApiUploadedRecordStatus,
    AudioProcessingMethods,
} from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useMayNeedRestart } from "~/functions/useMayNeedRestart";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext.ts";

const station = useStationData();
const { getStationApiUrl } = useApiRouter();
const apiUrl = getStationApiUrl("/stereo_tool_config");
const quickInstallUrl = getStationApiUrl("/stereo_tool_config/quick-install");
const profileEditUrl = getStationApiUrl("/profile/edit");

const downloadUrl = ref<string | null>(null);
const stereoToolEnabled = ref(false);
const licenseKey = ref("");
const fullBackendConfig = ref<Record<string, any>>({});
const savingSettings = ref(false);
const applyingDefault = ref(false);
const restarting = ref(false);
const savedNeedsRestart = ref(false);

const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();
const { mayNeedRestart } = useMayNeedRestart();

const relist = async () => {
    const [{ data: fileData }, { data: profileData }] = await Promise.all([
        axios.get<ApiUploadedRecordStatus>(apiUrl.value),
        axios.get(profileEditUrl.value),
    ]);
    downloadUrl.value = fileData.url;
    const bc = profileData.backend_config ?? {};
    fullBackendConfig.value = bc;
    stereoToolEnabled.value = bc.audio_processing_method === AudioProcessingMethods.StereoTool;
    licenseKey.value = bc.stereo_tool_license_key ?? "";
};

const applyDefaultPreset = async () => {
    applyingDefault.value = true;
    try {
        const { data } = await axios.post(quickInstallUrl.value);
        savedNeedsRestart.value = true;
        mayNeedRestart();
        notifySuccess(data?.message || $gettext("MCast default preset applied! Restart the station to apply."));
        await relist();
    } catch (e: unknown) {
        const err = e as { response?: { data?: { message?: string } } };
        notifyError(err?.response?.data?.message || $gettext("Failed to apply the default Stereo Tool preset."));
    } finally {
        applyingDefault.value = false;
    }
};

const saveSettings = async () => {
    savingSettings.value = true;
    try {
        const nextMethod = stereoToolEnabled.value
            ? AudioProcessingMethods.StereoTool
            : (fullBackendConfig.value.audio_processing_method === AudioProcessingMethods.StereoTool
                ? AudioProcessingMethods.MasterMe
                : (fullBackendConfig.value.audio_processing_method ?? AudioProcessingMethods.MasterMe));

        const updatedBackendConfig: Record<string, any> = {
            ...fullBackendConfig.value,
            audio_processing_method: nextMethod,
            stereo_tool_license_key: licenseKey.value,
        };
        await axios.put(profileEditUrl.value, {
            backend_config: updatedBackendConfig,
        });
        fullBackendConfig.value = updatedBackendConfig;
        savedNeedsRestart.value = true;
        mayNeedRestart();
        notifySuccess($gettext("Stereo Tool settings saved! Restart the station to apply."));
    } catch {
        notifyError($gettext("Failed to save Stereo Tool settings."));
    } finally {
        savingSettings.value = false;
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

onMounted(relist);

const onFileSuccess = () => {
    savedNeedsRestart.value = true;
    mayNeedRestart();
    void relist();
};

const deleteConfigurationFile = async () => {
    await axios.delete(apiUrl.value);
    savedNeedsRestart.value = true;
    mayNeedRestart();
    notifySuccess();
    await relist();
};
</script>
