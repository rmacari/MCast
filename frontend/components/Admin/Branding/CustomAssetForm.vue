<template>
    <div
        class="p-3 rounded-3 border h-100 d-flex flex-column gap-3"
        style="background: var(--mc-surface-alt, rgba(148,163,184,0.05)); border-color: var(--mc-border) !important;"
    >
        <div
            class="rounded-3 border d-flex align-items-center justify-content-center overflow-hidden"
            style="height: 132px; background: rgba(15, 23, 42, 0.35); border-color: var(--mc-border) !important;"
        >
            <a
                v-if="url"
                v-lightbox
                :href="url"
                target="_blank"
                class="w-100 h-100 d-flex align-items-center justify-content-center"
            >
                <img
                    :src="url"
                    :alt="caption"
                    style="max-width: 100%; max-height: 100%; object-fit: contain;"
                >
            </a>
            <span v-else class="small text-body-secondary">
                {{ $gettext('Nenhuma imagem enviada') }}
            </span>
        </div>

        <div>
            <div class="fw-bold small">{{ caption }}</div>
            <div v-if="hint" class="small text-body-secondary" style="font-size: 0.78rem;">
                {{ hint }}
            </div>
        </div>

        <loading :loading="isLoading">
            <input
                :id="id"
                ref="$fileInput"
                type="file"
                accept="image/*"
                class="d-none"
                @change="onFileChange"
            >
            <div class="d-flex flex-wrap gap-2 mt-auto">
                <button
                    type="button"
                    class="btn btn-sm fw-semibold"
                    style="background: var(--mc-primary-soft); color: var(--mc-primary); border: 1px solid rgba(249,115,22,0.3);"
                    @click="triggerUpload"
                >
                    {{ $gettext('Enviar Nova Imagem') }}
                </button>
                <button
                    v-if="isUploaded"
                    type="button"
                    class="btn btn-sm btn-outline-danger fw-semibold"
                    @click="clear()"
                >
                    {{ $gettext('Clear Image') }}
                </button>
            </div>
        </loading>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref, useTemplateRef } from "vue";
import Loading from "~/components/Common/Loading.vue";
import { ApiUploadedRecordStatus } from "~/entities/ApiInterfaces.ts";
import { useAxios } from "~/vendor/axios";
import { useLightbox } from "~/vendor/lightbox";

const props = defineProps<{
    id: string;
    apiUrl: string;
    caption: string;
    hint?: string;
}>();

const $fileInput = useTemplateRef<HTMLInputElement>("$fileInput");
const isLoading = ref<boolean>(true);
const isUploaded = ref<boolean>(false);
const url = ref<string | null>(null);

const triggerUpload = () => {
    $fileInput.value?.click();
};

const onFileChange = (event: Event) => {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0] ?? null;
    if (file) {
        void uploaded(file);
        if (input) {
            input.value = "";
        }
    }
};

const { axios } = useAxios();

const relist = async () => {
    isLoading.value = true;

    const { data } = await axios.get<ApiUploadedRecordStatus>(props.apiUrl);

    isUploaded.value = data.hasRecord;
    url.value = data.url;

    isLoading.value = false;
};

onMounted(relist);

const uploaded = async (newFile: File | null) => {
    if (null === newFile) {
        return;
    }

    const formData = new FormData();
    formData.append("file", newFile);

    try {
        await axios.post(props.apiUrl, formData);
    } finally {
        await relist();
    }
};

const clear = async () => {
    try {
        await axios.delete(props.apiUrl);
    } finally {
        await relist();
    }
};

const { vLightbox } = useLightbox();
</script>
