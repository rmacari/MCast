<template>
    <div class="d-flex flex-column gap-4">
        <section class="card" role="region" aria-labelledby="hdr_stereotool_settings">
            <div class="card-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-1">
                                {{ $gettext('Estação:') }} {{ station.name }}
                            </span>
                            <span
                                v-if="stereoToolEnabled && downloadUrl"
                                class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-1"
                            >
                                ● {{ $gettext('Ativo com Preset .sts') }}
                            </span>
                            <span
                                v-else
                                class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle px-3 py-1"
                            >
                                ● {{ $gettext('Inativo') }}
                            </span>
                        </div>
                        <h2 id="hdr_stereotool_settings" class="h5 fw-bold mb-1">
                            {{ $gettext('Stereo Tool — Processamento Local & Fallback') }}
                        </h2>
                        <p class="text-muted small mb-0">
                            {{ $gettext('Biblioteca nativa em memória dentro do Liquidsoap. Atua como processador principal ou fallback automático do Clive.') }}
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
                            {{ $gettext('Ativar nesta Estação') }}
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
                                    ? $gettext('✓ Stereo Tool pronto com Preset Padrão MCast')
                                    : $gettext('Preset .sts ainda não aplicado nesta estação')
                            }}
                        </strong>
                        <span class="text-muted small">
                            {{ $gettext('Instalado e configurado automaticamente com o preset FM calibrado mcast-default.sts.') }}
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
                                ? $gettext('Aplicando...')
                                : (downloadUrl ? $gettext('↻ Restaurar Preset Padrão MCast') : $gettext('⚡ Instalar & Aplicar Preset MCast'))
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
                            {{ $gettext('Chave de Licença Thimeo (opcional)') }}
                        </label>
                        <input
                            id="mcast_st_license"
                            v-model="licenseKey"
                            type="text"
                            class="form-control font-monospace"
                            :placeholder="$gettext('Cole sua chave de licença Thimeo...')"
                        >
                        <div class="form-text">
                            {{ $gettext('A licença da Thimeo é exigida apenas para uso comercial. Sem chave, apenas os recursos gratuitos permanecem ativos.') }}
                        </div>
                    </div>
                    <div class="col-md-5 d-flex flex-wrap gap-2 justify-content-md-end">
                        <button
                            type="button"
                            class="btn btn-primary fw-semibold"
                            :disabled="savingSettings"
                            @click="saveSettings"
                        >
                            {{ savingSettings ? $gettext('Salvando...') : $gettext('Salvar Configurações') }}
                        </button>
                        <button
                            v-if="savedNeedsRestart"
                            type="button"
                            class="btn btn-warning fw-semibold"
                            :disabled="restarting"
                            @click="restartStation"
                        >
                            {{ restarting ? $gettext('Reiniciando...') : $gettext('↻ Reiniciar Estação Agora') }}
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <section class="card" role="region" aria-labelledby="hdr_upload_stereotool_config">
            <div class="card-body p-4">
                <h2 id="hdr_upload_stereotool_config" class="h6 fw-bold mb-3">
                    {{ $gettext('Arquivo de Preset (.sts)') }}
                </h2>
                <div class="row g-4 align-items-center">
                    <div class="col-md-7">
                        <div class="small text-muted mb-2">
                            {{ $gettext('Enviar preset .sts personalizado exportado do Stereo Tool:') }}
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
                                    {{ $gettext('Preset ativo nesta estação') }}
                                </span>
                            </div>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-light fw-semibold" :href="downloadUrl" target="_blank">
                                    {{ $gettext('Baixar') }}
                                </a>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-danger fw-semibold"
                                    @click="deleteConfigurationFile"
                                >
                                    {{ $gettext('Remover') }}
                                </button>
                            </div>
                        </div>
                        <div v-else class="p-3 rounded-3 border bg-body-tertiary text-muted small">
                            {{ $gettext('Nenhum arquivo .sts configurado nesta estação.') }}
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
        notifySuccess(data?.message || $gettext("Preset padrão MCast aplicado! Reinicie a estação para aplicar."));
        await relist();
    } catch (e: unknown) {
        const err = e as { response?: { data?: { message?: string } } };
        notifyError(err?.response?.data?.message || $gettext("Falha ao aplicar o preset padrão do Stereo Tool."));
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
        notifySuccess($gettext("Configurações do Stereo Tool salvas! Reinicie a estação para aplicar."));
    } catch {
        notifyError($gettext("Falha ao salvar configurações do Stereo Tool."));
    } finally {
        savingSettings.value = false;
    }
};

const restartStation = async () => {
    restarting.value = true;
    try {
        await axios.post(`/api/station/${station.value.id}/restart`);
        savedNeedsRestart.value = false;
        notifySuccess($gettext("Estação reiniciada com sucesso!"));
    } catch {
        notifyError($gettext("Falha ao reiniciar a estação."));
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
