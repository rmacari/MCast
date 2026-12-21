<template>
    <modal
        id="hour_signal_media_modal"
        ref="$modal"
        size="lg"
        :title="$gettext('Áudio do sinal horário')"
    >
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary"
                :disabled="currentDirectory === ''"
                @click="goUp"
            >
                ↑ {{ $gettext('Acima') }}
            </button>
            <code class="small flex-grow-1 text-truncate">/{{ currentDirectory }}</code>
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="load">
                {{ $gettext('Atualizar') }}
            </button>
        </div>

        <div class="d-flex gap-2 mb-2">
            <input
                v-model="search"
                type="search"
                class="form-control form-control-sm"
                :placeholder="$gettext('Buscar arquivo...')"
                @keyup.enter="load"
            >
            <button type="button" class="btn btn-sm btn-primary" @click="load">
                {{ $gettext('Buscar') }}
            </button>
        </div>

        <div class="mb-2">
            <flow-upload
                :target-url="uploadUrl"
                :valid-mime-types="['audio/*']"
                @success="onUploaded"
            />
        </div>

        <div class="hour-signal-list border rounded">
            <div v-if="loading" class="p-3 text-center text-muted small">
                {{ $gettext('Carregando...') }}
            </div>
            <button
                v-for="entry in entries"
                v-else
                :key="entry.path"
                type="button"
                class="hour-signal-entry"
                @click="choose(entry)"
            >
                <span class="hour-signal-entry-icon">{{ entry.dir ? '📁' : '🎵' }}</span>
                <span class="text-truncate">{{ entry.path_short || entry.text || entry.path }}</span>
                <span v-if="entry.dir" class="ms-auto text-muted">›</span>
            </button>
            <div v-if="!loading && entries.length === 0" class="p-3 text-center text-muted small">
                {{ $gettext('Nenhum áudio nesta pasta.') }}
            </div>
        </div>

        <template #modal-footer>
            <button type="button" class="btn btn-secondary" @click="hide">
                {{ $gettext('Fechar') }}
            </button>
        </template>
    </modal>
</template>

<script setup lang="ts">
import { ref, useTemplateRef } from "vue";
import Modal from "~/components/Common/Modal.vue";
import FlowUpload, { UploadResponseBody } from "~/components/Common/FlowUpload.vue";
import { ApiFileList } from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useHasModal } from "~/functions/useHasModal.ts";
import { useAxios } from "~/vendor/axios.ts";

const emit = defineEmits<{
    (e: "selected", path: string): void;
}>();

const $modal = useTemplateRef("$modal");
const { show: showModal, hide } = useHasModal($modal);
const { axios } = useAxios();
const { getStationApiUrl } = useApiRouter();

const listUrl = getStationApiUrl("/files/list");
const currentDirectory = ref("");
const search = ref("");
const loading = ref(false);
const entries = ref<ApiFileList[]>([]);

const uploadUrl = getStationApiUrl("/files/upload");

const load = async () => {
    loading.value = true;
    try {
        const { data } = await axios.get<ApiFileList[]>(listUrl.value, {
            params: {
                currentDirectory: currentDirectory.value,
                searchPhrase: search.value || undefined,
            },
        });
        entries.value = data;
    } catch {
        entries.value = [];
    } finally {
        loading.value = false;
    }
};

const show = () => {
    currentDirectory.value = "";
    search.value = "";
    showModal();
    void load();
};

const goUp = () => {
    const parts = currentDirectory.value.split("/").filter(Boolean);
    parts.pop();
    currentDirectory.value = parts.join("/");
    void load();
};

const choose = (entry: ApiFileList) => {
    if (entry.dir) {
        currentDirectory.value = entry.path ?? "";
        void load();
        return;
    }
    if (entry.path) {
        emit("selected", entry.path);
        hide();
    }
};

const onUploaded = (_file: unknown, response: UploadResponseBody | null) => {
    const path = response?.uploadedPath ?? "";
    if (path !== "") {
        emit("selected", path);
        hide();
        return;
    }
    void load();
};

defineExpose({ show });
</script>

<style scoped>
.hour-signal-list {
    max-height: 280px;
    overflow-y: auto;
}
.hour-signal-entry {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 8px;
    padding: 7px 10px;
    border: 0;
    border-bottom: 1px solid var(--bs-border-color);
    background: transparent;
    color: inherit;
    text-align: left;
}
.hour-signal-entry:last-child {
    border-bottom: 0;
}
.hour-signal-entry:hover {
    background: var(--bs-tertiary-bg);
}
.hour-signal-entry-icon {
    width: 18px;
    text-align: center;
}
</style>
