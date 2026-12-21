<template>
    <div class="mcast-rte border rounded-3 overflow-hidden">
        <div class="mcast-rte-toolbar d-flex flex-wrap align-items-center gap-1 p-1 border-bottom">
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Negrito" @mousedown.prevent="exec('bold')"><strong>B</strong></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Itálico" @mousedown.prevent="exec('italic')"><em>I</em></button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Sublinhado" @mousedown.prevent="exec('underline')"><u>U</u></button>
            <span class="vr mx-1" />
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Título H2" @mousedown.prevent="exec('formatBlock', 'H2')">H2</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Subtítulo H3" @mousedown.prevent="exec('formatBlock', 'H3')">H3</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Parágrafo" @mousedown.prevent="exec('formatBlock', 'P')">P</button>
            <span class="vr mx-1" />
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Lista" @mousedown.prevent="exec('insertUnorderedList')">• Lista</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Lista numerada" @mousedown.prevent="exec('insertOrderedList')">1. Lista</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Citação" @mousedown.prevent="exec('formatBlock', 'BLOCKQUOTE')">❝</button>
            <span class="vr mx-1" />
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Inserir Link" @mousedown.prevent="insertLink">🔗</button>
            <label v-if="onUploadImage" class="btn btn-sm btn-outline-secondary mb-0" title="Enviar Imagem para o texto">
                🖼️
                <input type="file" accept="image/*" class="d-none" @change="onFilePicked">
            </label>
            <button v-else type="button" class="btn btn-sm btn-outline-secondary" title="Inserir Imagem por URL" @mousedown.prevent="insertImage">🖼️</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="Limpar formatação" @mousedown.prevent="exec('removeFormat')">Tx</button>
            <div class="ms-auto">
                <button
                    type="button"
                    class="btn btn-sm"
                    :class="sourceMode ? 'btn-primary' : 'btn-outline-secondary'"
                    @click="toggleSourceMode"
                >
                    &lt;/&gt; HTML
                </button>
            </div>
        </div>

        <textarea
            v-if="sourceMode"
            :value="modelValue"
            class="form-control border-0 rounded-0 font-monospace small"
            :style="{ minHeight: `${minHeight}px` }"
            @input="onSourceInput"
        />
        <div
            v-else
            ref="editorEl"
            class="mcast-rte-body p-3"
            contenteditable="true"
            :style="{ minHeight: `${minHeight}px` }"
            @input="onVisualInput"
            @blur="onVisualInput"
        />
    </div>
</template>

<script setup lang="ts">
import { nextTick, onMounted, ref, watch } from "vue";

const props = withDefaults(
    defineProps<{
        modelValue: string;
        minHeight?: number;
        mediaBaseUrl?: string;
        onUploadImage?: (file: File) => Promise<string | null>;
    }>(),
    {
        minHeight: 180,
        mediaBaseUrl: "",
        onUploadImage: undefined,
    },
);

const emit = defineEmits<(e: "update:modelValue", value: string) => void>();

const editorEl = ref<HTMLDivElement | null>(null);
const sourceMode = ref(false);

const toDisplayHtml = (html: string): string => {
    if (!props.mediaBaseUrl) return html || "";
    const base = props.mediaBaseUrl.replace(/\/?$/, "/");
    return (html || "").replace(
        /(<img\b[^>]*\bsrc=["'])(?:\.\.\/)+media\//gi,
        `$1${base}media/`,
    );
};

const toStorageHtml = (html: string): string => {
    if (!props.mediaBaseUrl) return html || "";
    const base = props.mediaBaseUrl.replace(/\/?$/, "/");
    const escaped = base.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    return (html || "").replace(
        new RegExp(`(<img\\b[^>]*\\bsrc=["'])${escaped}media/`, "gi"),
        "$1../media/",
    );
};

const syncVisualFromProp = () => {
    const display = toDisplayHtml(props.modelValue || "");
    if (editorEl.value && editorEl.value.innerHTML !== display) {
        editorEl.value.innerHTML = display;
    }
};

onMounted(() => {
    syncVisualFromProp();
});

watch(
    () => props.modelValue,
    () => {
        if (!sourceMode.value) {
            syncVisualFromProp();
        }
    },
);

const onVisualInput = () => {
    if (editorEl.value) {
        emit("update:modelValue", toStorageHtml(editorEl.value.innerHTML));
    }
};

const onFilePicked = async (e: Event) => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file || !props.onUploadImage) return;
    const relPath = await props.onUploadImage(file);
    input.value = "";
    if (!relPath) return;
    const base = (props.mediaBaseUrl || "").replace(/\/?$/, "/");
    const displaySrc = relPath.startsWith("http") ? relPath : `${base}${relPath.replace(/^\/+/, "")}`;
    exec("insertImage", displaySrc);
};

const onSourceInput = (e: Event) => {
    emit("update:modelValue", (e.target as HTMLTextAreaElement).value);
};

const toggleSourceMode = async () => {
    sourceMode.value = !sourceMode.value;
    if (!sourceMode.value) {
        await nextTick();
        syncVisualFromProp();
    }
};

const exec = (cmd: string, value?: string) => {
    if (sourceMode.value || !editorEl.value) return;
    editorEl.value.focus();
    document.execCommand(cmd, false, value);
    onVisualInput();
};

const insertLink = () => {
    const url = window.prompt("Informe a URL do link (https://...):");
    if (url && url.trim() !== "") {
        exec("createLink", url.trim());
    }
};

const insertImage = () => {
    const url = window.prompt("Informe a URL da imagem (https://...):");
    if (url && url.trim() !== "") {
        exec("insertImage", url.trim());
    }
};
</script>

<style scoped>
.mcast-rte {
    background: var(--mc-surface, #0f172a);
    border-color: var(--mc-border, rgba(148, 163, 184, 0.2)) !important;
}
.mcast-rte-toolbar {
    background: var(--mc-surface-2, rgba(255, 255, 255, 0.03));
    border-color: var(--mc-border, rgba(148, 163, 184, 0.2)) !important;
}
.mcast-rte-body {
    outline: none;
    line-height: 1.6;
    font-size: 0.92rem;
    overflow-y: auto;
    max-height: 460px;
}
.mcast-rte-body :deep(img) {
    max-width: 100%;
    border-radius: 8px;
}
.mcast-rte-body :deep(blockquote) {
    border-left: 3px solid var(--mc-primary, #ff5a1f);
    padding-left: 0.85rem;
    margin-left: 0;
    opacity: 0.85;
}
</style>
