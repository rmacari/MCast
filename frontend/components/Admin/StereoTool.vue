<template>
    <div class="d-flex flex-column gap-4">
        <section class="card" role="region" aria-labelledby="hdr_install_stereo_tool">
            <div class="card-body p-4">
                <loading :loading="isLoading">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                        <div>
                            <div class="mb-2">
                                <span
                                    v-if="record.version"
                                    class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-3 py-2"
                                >
                                    ● {{ $gettext('Instalado') }} · Stereo Tool {{ record.version }}
                                </span>
                                <span
                                    v-else
                                    class="badge rounded-pill bg-warning-subtle text-warning border border-warning-subtle px-3 py-2"
                                >
                                    ● {{ $gettext('Não instalado neste servidor') }}
                                </span>
                            </div>
                            <h2 id="hdr_install_stereo_tool" class="h5 fw-bold mb-1">
                                {{ $gettext('Stereo Tool — Biblioteca do Servidor') }}
                            </h2>
                            <p class="text-muted small mb-0">
                                {{ $gettext('Instalado automaticamente a partir do pacote oficial da Thimeo. Compartilhado entre todas as estações deste servidor.') }}
                            </p>
                        </div>

                        <div class="d-flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="btn fw-semibold"
                                :class="record.version ? 'btn-outline-light' : 'btn-primary'"
                                :disabled="installing"
                                @click="doAutoInstall"
                            >
                                {{
                                    installing
                                        ? $gettext('Baixando da Thimeo...')
                                        : (record.version ? $gettext('↻ Atualizar / Reinstalar') : $gettext('⚡ Instalar Biblioteca Oficial'))
                                }}
                            </button>
                            <button
                                v-if="record.version"
                                type="button"
                                class="btn btn-outline-danger fw-semibold"
                                :disabled="installing"
                                @click="doDelete"
                            >
                                {{ $gettext('Desinstalar') }}
                            </button>
                        </div>
                    </div>
                </loading>
            </div>
        </section>

        <section class="card" role="region">
            <div class="card-body p-4">
                <div class="row g-4 align-items-center">
                    <div class="col-md-7">
                        <h3 class="h6 fw-bold mb-2">{{ $gettext('Sobre a Licença') }}</h3>
                        <p class="text-muted small mb-2">
                            {{ $gettext('O MCast não empacota o binário do Stereo Tool — o botão acima baixa a biblioteca oficial diretamente de download.thimeo.com. A licença da Thimeo é exigida apenas para uso comercial (configurada por estação em Processador de Áudio → Stereo Tool).') }}
                        </p>
                        <a
                            href="https://www.thimeo.com/stereo-tool/licenses/"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="small fw-semibold"
                        >
                            {{ $gettext('Ver detalhes de licenciamento na Thimeo ↗') }}
                        </a>
                    </div>
                    <div class="col-md-5">
                        <div class="small text-muted mb-2">
                            {{ $gettext('Upload manual opcional (.so ou Stereo_Tool_Generic_plugin.zip):') }}
                        </div>
                        <flow-upload
                            :target-url="apiUrl"
                            @complete="relist"
                            @error="onError"
                        />
                    </div>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import { useDialog } from "~/components/Common/Dialogs/useDialog.ts";
import FlowUpload from "~/components/Common/FlowUpload.vue";
import Loading from "~/components/Common/Loading.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { ApiAdminStereoToolStatus } from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

const { getApiUrl } = useApiRouter();
const apiUrl = getApiUrl("/admin/stereo_tool");
const autoInstallUrl = getApiUrl("/admin/stereo_tool/auto-install");

type Row = ApiAdminStereoToolStatus;

const isLoading = ref(true);
const installing = ref(false);
const record = ref<Row>({ version: null });

const { $gettext } = useTranslate();
const { notifyError, notifySuccess } = useNotify();
const { axios } = useAxios();
const { confirmDelete } = useDialog();

const onError = (_: unknown, message: string | null) => {
    if (message !== null) {
        notifyError(message);
    }
};

const relist = async () => {
    isLoading.value = true;
    const { data } = await axios.get<Row>(apiUrl.value);
    record.value = data;
    isLoading.value = false;
};

const doAutoInstall = async () => {
    installing.value = true;
    try {
        const { data } = await axios.post(autoInstallUrl.value);
        notifySuccess(data?.message || $gettext("Stereo Tool instalado com sucesso."));
        await relist();
    } catch (e: unknown) {
        const err = e as { response?: { data?: { message?: string } } };
        notifyError(err?.response?.data?.message || $gettext("Falha ao baixar/instalar o Stereo Tool."));
    } finally {
        installing.value = false;
    }
};

const doDelete = async () => {
    const { value } = await confirmDelete({
        title: $gettext("Uninstall Stereo Tool?"),
        confirmButtonText: $gettext("Uninstall"),
    });
    if (!value) {
        return;
    }
    await axios.delete(apiUrl.value);
    await relist();
};

onMounted(relist);
</script>
