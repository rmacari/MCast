<template>
    <modal
        id="update_metadata"
        ref="$modal"
        centered
        :title="$gettext('Update Metadata')"
        @hidden="onHidden"
        @shown="onShown"
    >
        <info-card>
            {{
                $gettext('Use this form to send a manual metadata update. Note that this will override any existing metadata on the stream.')
            }}
        </info-card>

        <form @submit.prevent="doUpdateMetadata">
            <div class="row g-3">
                <form-group-field
                    id="update_metadata_title"
                    ref="$field"
                    class="col-12"
                    :field="r$.title"
                    :label="$gettext('Title')"
                />

                <form-group-field
                    id="update_metadata_artist"
                    class="col-8"
                    :field="r$.artist"
                    :label="$gettext('Artist')"
                />

                <div class="col-4">
                    <label class="form-label" for="update_metadata_intro_seconds">
                        {{ $gettext('Tempo de Intro (s)') }}
                    </label>
                    <input
                        id="update_metadata_intro_seconds"
                        v-model="introSecondsInput"
                        type="number"
                        step="0.1"
                        min="0"
                        max="120"
                        class="form-control"
                        :disabled="loadingIntro || !hasCurrentMedia"
                        placeholder="—"
                    >
                    <div class="form-text small" style="font-size: 0.72rem;">
                        <template v-if="loadingIntro">{{ $gettext('Carregando...') }}</template>
                        <template v-else-if="!hasCurrentMedia">{{ $gettext('Sem arquivo') }}</template>
                        <template v-else-if="introSource === 'manual'">{{ $gettext('Manual (protegido)') }}</template>
                        <template v-else-if="introSource === 'auto'">{{ $gettext('Automático') }}</template>
                        <template v-else>{{ $gettext('Opcional (0–120s)') }}</template>
                    </div>
                </div>

                <div class="col-12 d-flex flex-wrap align-items-center gap-2 pt-1">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary"
                        :disabled="!form.title && !form.artist"
                        @click="applySmartFormat"
                    >
                        ✨ {{ $gettext('Melhorar Metadados') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        :disabled="searchingArt || (!form.title && !form.artist)"
                        @click="searchAlbumArt"
                    >
                        <span v-if="searchingArt" class="spinner-border spinner-border-sm me-1" />
                        🔍 {{ $gettext('Buscar Capa Online') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="triggerArtUpload"
                    >
                        📁 {{ $gettext('Enviar Capa') }}
                    </button>
                    <input
                        ref="$artFileInput"
                        type="file"
                        accept="image/*"
                        class="d-none"
                        @change="onArtFileSelected"
                    >
                </div>

                <div class="col-12">
                    <div class="d-flex align-items-center gap-3 p-2 rounded border" style="background: var(--mc-surface-2, #f8fafc);">
                        <button
                            type="button"
                            class="p-0 border-0 bg-transparent position-relative flex-shrink-0"
                            style="cursor: pointer;"
                            :title="$gettext('Clique na capa para enviar uma nova imagem')"
                            @click="triggerArtUpload"
                        >
                            <img
                                :src="displayedArt"
                                alt="Capa do álbum"
                                class="rounded border"
                                style="width: 72px; height: 72px; object-fit: cover; display: block;"
                                @error="onArtImgError"
                            >
                        </button>
                        <div class="flex-fill small">
                            <div class="fw-semibold">
                                {{ selectedArtPreview ? $gettext('Nova capa selecionada') : $gettext('Capa atual') }}
                            </div>
                            <div class="text-body-secondary">
                                {{
                                    selectedArtPreview
                                        ? $gettext('Será gravada na biblioteca e no arquivo MP3 ao salvar.')
                                        : $gettext('Clique na capa para enviar uma imagem ou use a busca online.')
                                }}
                            </div>
                        </div>
                        <button
                            v-if="selectedArtPreview"
                            type="button"
                            class="btn btn-sm btn-outline-danger"
                            :title="$gettext('Desfazer nova capa')"
                            @click="clearSelectedArt"
                        >
                            ✕
                        </button>
                    </div>
                </div>

                <div v-if="artResults.length" class="col-12">
                    <div class="small text-body-secondary mb-1">{{ $gettext('Clique em uma capa para selecionar:') }}</div>
                    <div class="d-flex flex-wrap gap-2">
                        <button
                            v-for="item in artResults"
                            :key="item.url"
                            type="button"
                            class="p-1 rounded border bg-transparent"
                            :style="form.art_url === item.url ? 'border-color: var(--mc-primary, #ff5a1f) !important; box-shadow: 0 0 0 2px rgba(255,90,31,0.25);' : ''"
                            :title="`${item.artist} - ${item.title} (${item.album})`"
                            @click="selectOnlineArt(item.url)"
                        >
                            <img
                                :src="item.thumb"
                                :alt="item.title"
                                class="rounded"
                                style="width: 60px; height: 60px; object-fit: cover; display: block;"
                            >
                        </button>
                    </div>
                </div>

                <div class="col-12 pt-1">
                    <div class="form-check">
                        <input
                            id="update_metadata_save_to_file"
                            v-model="form.save_to_file"
                            type="checkbox"
                            class="form-check-input"
                        >
                        <label
                            for="update_metadata_save_to_file"
                            class="form-check-label small"
                        >
                            {{ $gettext('Salvar correção também no arquivo da biblioteca') }}
                        </label>
                    </div>
                </div>
            </div>

            <invisible-submit-button />
        </form>

        <template #modal-footer>
            <button
                type="button"
                class="btn btn-secondary"
                @click="hide"
            >
                {{ $gettext('Close') }}
            </button>
            <button
                type="button"
                class="btn"
                :class="(r$.$invalid) ? 'btn-danger' : 'btn-primary'"
                @click="doUpdateMetadata"
            >
                {{ $gettext('Update Metadata') }}
            </button>
        </template>
    </modal>
</template>

<script setup lang="ts">
import { required } from "@regle/rules";
import { computed, nextTick, ref, useTemplateRef } from "vue";
import InfoCard from "~/components/Common/InfoCard.vue";
import InvisibleSubmitButton from "~/components/Common/InvisibleSubmitButton.vue";
import Modal from "~/components/Common/Modal.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useHasModal } from "~/functions/useHasModal.ts";
import { useResettableRef } from "~/functions/useResettableRef.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import { useAppRegle } from "~/vendor/regle.ts";

const { getStationApiUrl } = useApiRouter();

const updateMetadataUrl = getStationApiUrl("/nowplaying/update");
const searchArtUrl = getStationApiUrl("/nowplaying/search-art");

type ArtSearchResult = {
    url: string;
    thumb: string;
    title: string;
    artist: string;
    album: string;
};

type UpdateMetadataRecord = {
    title: string;
    artist: string;
    save_to_file: boolean;
    art_data: string;
    art_url: string;
};

const emit = defineEmits<{
    (e: "updated", payload: { title: string; artist: string }): void;
}>();

const { record: form, reset: resetForm } =
    useResettableRef<UpdateMetadataRecord>({
        title: "",
        artist: "",
        save_to_file: true,
        art_data: "",
        art_url: "",
    });

const DEFAULT_ART = "/static/img/generic_song.jpg";
const currentArt = ref("");
const searchingArt = ref(false);
const artResults = ref<ArtSearchResult[]>([]);
const introSecondsInput = ref<string>("");
const introSource = ref<string | null>(null);
const hasCurrentMedia = ref<boolean>(true);
const loadingIntro = ref<boolean>(false);
const $artFileInput = useTemplateRef<HTMLInputElement>("$artFileInput");
const selectedArtPreview = computed(() => form.value.art_data || form.value.art_url || "");
const displayedArt = computed(() => selectedArtPreview.value || currentArt.value || DEFAULT_ART);

const onArtImgError = (ev: Event) => {
    const img = ev.target as HTMLImageElement;
    if (!img.src.endsWith(DEFAULT_ART)) {
        img.src = DEFAULT_ART;
    }
};

const { r$ } = useAppRegle(
    form,
    {
        title: { required },
        artist: {},
    },
    {},
);

const $modal = useTemplateRef("$modal");
const { hide, show } = useHasModal($modal);

const open = (initial?: { title?: string | null; artist?: string | null; art?: string | null }) => {
    form.value.title = initial?.title ?? "";
    form.value.artist = initial?.artist ?? "";
    form.value.save_to_file = true;
    form.value.art_data = "";
    form.value.art_url = "";
    currentArt.value = initial?.art ?? "";
    artResults.value = [];
    introSecondsInput.value = "";
    introSource.value = null;
    hasCurrentMedia.value = true;
    show();
    void loadCurrentIntro();
};

const loadCurrentIntro = async () => {
    loadingIntro.value = true;
    try {
        const { data } = await axios.post(updateMetadataUrl.value, {
            action: "get_current",
        });
        hasCurrentMedia.value = Boolean(data?.has_media);
        introSource.value = data?.intro_seconds_source ?? null;
        introSecondsInput.value =
            data?.intro_seconds !== null && data?.intro_seconds !== undefined
                ? String(data.intro_seconds)
                : "";
    } catch {
        hasCurrentMedia.value = false;
    } finally {
        loadingIntro.value = false;
    }
};

const onHidden = () => {
    resetForm();
    artResults.value = [];
    r$.$reset();
};

const triggerArtUpload = () => {
    $artFileInput.value?.click();
};

const onArtFileSelected = (ev: Event) => {
    const input = ev.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
        if (typeof reader.result === "string") {
            form.value.art_data = reader.result;
            form.value.art_url = "";
        }
    };
    reader.readAsDataURL(file);
    input.value = "";
};

const searchAlbumArt = async () => {
    const q = `${form.value.artist} ${form.value.title}`.trim();
    if (!q) return;
    searchingArt.value = true;
    artResults.value = [];
    try {
        const { data } = await axios.get<{ results?: ArtSearchResult[] }>(searchArtUrl.value, {
            params: {
                q,
                artist: form.value.artist,
                title: form.value.title,
            },
        });
        artResults.value = data?.results ?? [];
        if (!artResults.value.length) {
            notifyError($gettext("Nenhuma capa encontrada online para esta música."));
        }
    } catch {
        notifyError($gettext("Erro ao buscar capas online."));
    } finally {
        searchingArt.value = false;
    }
};

const selectOnlineArt = (url: string) => {
    form.value.art_url = url;
    form.value.art_data = "";
};

const clearSelectedArt = () => {
    form.value.art_data = "";
    form.value.art_url = "";
};

const $field = useTemplateRef("$field");

const onShown = () => {
    void nextTick().then(() => {
        $field.value?.focus();
    });
};

const { notifySuccess, notifyError } = useNotify();
const { axios } = useAxios();
const { $gettext } = useTranslate();

const SMALL_WORDS = new Set([
    "a", "an", "and", "as", "at", "but", "by", "for", "from", "in", "into", "nor", "of", "on", "or", "per", "the", "to", "vs", "with",
    "da", "das", "de", "do", "dos", "e", "em", "na", "nas", "no", "nos", "o", "os", "ou", "para", "pela", "pelas", "pelo", "pelos", "por", "sem", "um", "uma",
]);
const ACRONYMS = new Set(["DJ", "FM", "AM", "MC", "USA", "UK", "EP", "LP", "VIP", "EDM", "MPB", "BPM", "TV", "HD", "II", "III", "IV"]);

const smartTitleCase = (input: string): string => {
    const clean = input.replace(/\s+/g, " ").trim();
    if (!clean) return "";
    const words = clean.split(" ");
    return words
        .map((word, idx) => {
            const upper = word.toUpperCase();
            if (ACRONYMS.has(upper)) return upper;
            const lower = word.toLowerCase();
            if (idx > 0 && idx < words.length - 1 && SMALL_WORDS.has(lower)) {
                return lower;
            }
            return lower.replace(/(^|[(\["'\/-])(\p{L})/gu, (_, sep, ch) => `${sep}${ch.toUpperCase()}`);
        })
        .join(" ");
};

const cleanNoiseTags = (input: string): string => {
    return input
        .replace(/_/g, " ")
        .replace(/\s*[\(\[]\s*(official\s*(music\s*)?(video|audio|lyric\s*video|visualizer)|lyrics?|hd|4k|hq|audio\s*only|video\s*oficial|clipe\s*oficial|ao\s*vivo\s*oficial)\s*[\)\]]/gi, "")
        .replace(/\s+/g, " ")
        .trim();
};

const applySmartFormat = () => {
    form.value.title = smartTitleCase(cleanNoiseTags(form.value.title));
    form.value.artist = smartTitleCase(cleanNoiseTags(form.value.artist));
};

const doUpdateMetadata = async () => {
    const { valid } = await r$.$validate();
    if (!valid) {
        return;
    }

    try {
        const payload: Record<string, unknown> = { ...form.value };
        if (hasCurrentMedia.value) {
            payload.intro_seconds =
                introSecondsInput.value === "" ? null : Number(introSecondsInput.value);
        }
        const { data } = await axios.post(updateMetadataUrl.value, payload);

        emit("updated", {
            title: form.value.title,
            artist: form.value.artist,
        });

        if (data?.file_write_error) {
            notifyError(
                $gettext("Metadados atualizados no ar, mas erro ao gravar no arquivo MP3: ") +
                    String(data.file_write_error)
            );
        } else {
            notifySuccess(
                form.value.save_to_file && data?.saved_to_file
                    ? $gettext("Metadados atualizados no ar e gravados no arquivo MP3.")
                    : form.value.save_to_file
                      ? $gettext("Metadados atualizados no ar e salvos na biblioteca.")
                      : $gettext("Metadata updated.")
            );
        }
    } finally {
        hide();
    }
};

defineExpose({
    open,
});
</script>
