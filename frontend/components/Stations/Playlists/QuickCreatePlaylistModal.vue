<template>
    <div
        v-if="visible"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1090;"
        @click.self="close"
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <h6 class="modal-title fw-bold mb-0">+ {{ $gettext('Criar Nova Playlist') }}</h6>
                    <button type="button" class="btn-close btn-sm" @click="close" />
                </div>

                <div class="modal-body d-flex flex-column gap-3">
                    <div>
                        <label class="form-label small fw-bold">
                            {{ $gettext('Nome da Playlist') }} <span class="text-danger">*</span>
                        </label>
                        <input
                            v-model="name"
                            type="text"
                            class="form-control form-control-sm"
                            :placeholder="$gettext('Ex: Abertura - Love Songs')"
                        >
                    </div>

                    <div class="btn-group btn-group-sm w-100" role="group">
                        <button
                            type="button"
                            class="btn"
                            :class="sourceTab === 'upload' ? 'btn-primary' : 'btn-outline-secondary'"
                            @click="sourceTab = 'upload'"
                        >
                            ⬆️ {{ $gettext('Subir Áudios') }}
                        </button>
                        <button
                            type="button"
                            class="btn"
                            :class="sourceTab === 'folder' ? 'btn-primary' : 'btn-outline-secondary'"
                            @click="sourceTab = 'folder'"
                        >
                            📁 {{ $gettext('Vincular Pasta Existente') }}
                        </button>
                    </div>

                    <div v-if="sourceTab === 'upload'" class="p-3 rounded-3 border text-center" style="border-style: dashed !important; background: var(--mc-surface-2);">
                        <input
                            ref="$fileInput"
                            type="file"
                            multiple
                            accept="audio/*"
                            class="d-none"
                            @change="onFilesChosen"
                        >
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary mb-2"
                            @click="$fileInput?.click()"
                        >
                            ⬆️ {{ $gettext('Selecionar arquivos MP3 / OGG / WAV') }}
                        </button>
                        <div class="small text-body-secondary">
                            <template v-if="selectedFiles.length > 0">
                                <strong>{{ selectedFiles.length }}</strong> {{ $gettext('arquivo(s) pronto(s) para envio') }}
                            </template>
                            <template v-else>
                                {{ $gettext('Opcional: você também pode criar vazia e subir depois.') }}
                            </template>
                        </div>
                    </div>

                    <div v-else class="p-3 rounded-3 border d-flex justify-content-between align-items-center gap-2" style="background: var(--mc-surface-2);">
                        <div class="small text-truncate">
                            <strong class="d-block">{{ $gettext('Pasta selecionada:') }}</strong>
                            <span class="font-monospace text-body-secondary">
                                {{ selectedFolder || $gettext('Nenhuma pasta escolhida') }}
                            </span>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" @click="openFolderPicker">
                            📁 {{ $gettext('Escolher') }}
                        </button>
                    </div>

                    <div v-if="progressMsg" class="small text-primary fw-semibold">
                        {{ progressMsg }}
                    </div>
                </div>

                <div class="modal-footer" style="border-color: var(--mc-border);">
                    <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="saving" @click="close">
                        {{ $gettext('Cancel') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-primary fw-semibold px-3"
                        :disabled="saving || !name.trim()"
                        @click="doCreate"
                    >
                        {{ saving ? $gettext('Criando...') : $gettext('Criar e Selecionar') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <media-browser-modal
        ref="$folderBrowser"
        mode="folder"
        :title="$gettext('Escolher Pasta de Áudios')"
        :confirm-label="$gettext('Usar esta Pasta')"
        @select="(p) => (selectedFolder = p)"
    />
</template>

<script setup lang="ts">
import { ref, useTemplateRef } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const station = useStationData();
const { axios } = useAxios();
const { notifyError, notifySuccess } = useNotify();
const { $gettext } = useTranslate();

const visible = ref(false);
const saving = ref(false);
const name = ref("");
const category = ref<"music" | "program" | "jingle" | "commercial">("music");
const sourceTab = ref<"upload" | "folder">("upload");
const selectedFiles = ref<File[]>([]);
const selectedFolder = ref("");
const progressMsg = ref("");

const $fileInput = useTemplateRef<HTMLInputElement>("$fileInput");
const $folderBrowser = useTemplateRef("$folderBrowser");
let resolver: ((pl: any | null) => void) | null = null;

const open = (
    suggestedName = "",
    cat: "music" | "program" | "jingle" | "commercial" = "music",
): Promise<any | null> => {
    name.value = suggestedName;
    category.value = cat;
    sourceTab.value = "upload";
    selectedFiles.value = [];
    selectedFolder.value = "";
    progressMsg.value = "";
    visible.value = true;
    return new Promise((resolve) => {
        resolver = resolve;
    });
};

const close = () => {
    visible.value = false;
    resolver?.(null);
    resolver = null;
};

const onFilesChosen = (ev: Event) => {
    const input = ev.target as HTMLInputElement;
    selectedFiles.value = Array.from(input.files ?? []);
};

const openFolderPicker = () => {
    $folderBrowser.value?.open(selectedFolder.value || null);
};

const fileToBase64 = (file: File): Promise<string> =>
    new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            const res = String(reader.result ?? "");
            const comma = res.indexOf(",");
            resolve(comma >= 0 ? res.slice(comma + 1) : res);
        };
        reader.onerror = reject;
        reader.readAsDataURL(file);
    });

const doCreate = async () => {
    if (!name.value.trim() || !station.value?.id) return;
    saving.value = true;
    progressMsg.value = $gettext("Criando playlist...");
    try {
        const { data: created } = await axios.post(`/api/station/${station.value.id}/playlists`, {
            name: name.value.trim(),
            category: category.value,
            is_jingle: category.value === "jingle",
            is_enabled: true,
            source: "songs",
            type: "default",
            order: "shuffle",
        });

        const newId = created?.id;
        if (newId && sourceTab.value === "folder" && selectedFolder.value) {
            progressMsg.value = $gettext("Vinculando pasta à playlist...");
            await axios.put(`/api/station/${station.value.id}/files/batch`, {
                do: "playlist",
                current_directory: "",
                files: [],
                dirs: [selectedFolder.value],
                playlists: [newId],
            });
        } else if (newId && sourceTab.value === "upload" && selectedFiles.value.length > 0) {
            const uploadedPaths: string[] = [];
            for (let i = 0; i < selectedFiles.value.length; i++) {
                const file = selectedFiles.value[i];
                progressMsg.value = $gettext("Enviando áudio %{cur} de %{tot}...", {
                    cur: i + 1,
                    tot: selectedFiles.value.length,
                });
                const b64 = await fileToBase64(file);
                const { data: uploaded } = await axios.post(`/api/station/${station.value.id}/files`, {
                    path: file.name,
                    file: b64,
                });
                if (uploaded?.path) {
                    uploadedPaths.push(uploaded.path);
                }
            }
            if (uploadedPaths.length > 0) {
                progressMsg.value = $gettext("Adicionando áudios à playlist...");
                await axios.put(`/api/station/${station.value.id}/files/batch`, {
                    do: "playlist",
                    current_directory: "",
                    files: uploadedPaths,
                    dirs: [],
                    playlists: [newId],
                });
            }
        }

        notifySuccess($gettext('Playlist "%{name}" criada!', { name: created.name }));
        visible.value = false;
        resolver?.(created);
        resolver = null;
    } catch (err: any) {
        notifyError(err?.response?.data?.message || $gettext("Erro ao criar playlist."));
    } finally {
        saving.value = false;
        progressMsg.value = "";
    }
};

defineExpose({ open, close });
</script>
