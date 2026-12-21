<template>
    <tab
        :label="$gettext('Basic Information')"
        :item-header-class="tabClass"
    >
        <div class="d-flex flex-column gap-3">
            <div class="p-3 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="fw-semibold small text-body-secondary">
                        {{ $gettext('Metadados Principais') }}
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary"
                        @click="applySmartFormat"
                    >
                        ✨ {{ $gettext('Melhorar Metadados') }}
                    </button>
                </div>

                <div class="row g-3">
                    <form-group-field
                        id="edit_form_title"
                        class="col-md-6"
                        :field="r$.title"
                        :label="$gettext('Song Title')"
                    />

                    <form-group-field
                        id="edit_form_artist"
                        class="col-md-6"
                        :field="r$.artist"
                        :label="$gettext('Song Artist')"
                    />

                    <form-group-field
                        id="edit_form_album"
                        class="col-md-6"
                        :field="r$.album"
                        :label="$gettext('Song Album')"
                    />

                    <form-group-field
                        id="edit_form_genre"
                        class="col-md-6"
                        :field="r$.genre"
                        :label="$gettext('Song Genre')"
                    />

                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="edit_form_is_jingle"
                                v-model="form.is_jingle"
                                class="form-check-input"
                                type="checkbox"
                            >
                            <label class="form-check-label fw-semibold small" for="edit_form_is_jingle">
                                {{ $gettext('Marcar como Jingle / Vinheta') }}
                            </label>
                            <div class="form-text small">
                                {{ $gettext('Quando ativado, este áudio não aparece no player público nem no histórico, e é ignorado pelos locutores IA.') }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="p-3 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <span class="fw-semibold small">{{ $gettext('Arquivo, Letras & ISRC') }}</span>
                        <span class="badge ms-2" style="background: var(--mc-primary-soft); color: var(--mc-primary); font-size: 0.68rem;">
                            {{ $gettext('Opcional') }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="showExtra = !showExtra"
                    >
                        {{ showExtra ? $gettext('Ocultar ▴') : $gettext('Mostrar ▾') }}
                    </button>
                </div>

                <div v-if="showExtra" class="row g-3 mt-2 pt-3 border-top" style="border-color: var(--mc-border) !important;">
                    <form-group-field
                        id="edit_form_path"
                        class="col-md-6"
                        :field="r$.path"
                        :label="$gettext('File Name')"
                        :description="$gettext('The relative path of the file in the station\'s media directory.')"
                    />

                    <form-group-field
                        id="edit_form_isrc"
                        class="col-md-6"
                        :field="r$.isrc"
                        :label="$gettext('ISRC')"
                        :description="$gettext('International Standard Recording Code, used for licensing reports.')"
                    />

                    <form-group-field
                        id="edit_form_lyrics"
                        class="col-12"
                        :field="r$.lyrics"
                        input-type="textarea"
                        :label="$gettext('Song Lyrics')"
                    />
                </div>
            </div>
        </div>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref } from "vue";
import Tab from "~/components/Common/Tab.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { useStationsMediaForm } from "~/components/Stations/Media/Form/form.ts";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";

const { form, r$ } = storeToRefs(useStationsMediaForm());
const showExtra = ref(false);

const tabClass = useFormTabClass(computed(() => r$.value.$groups.basicInfoTab));

const SMALL_WORDS = new Set([
    "a", "an", "and", "as", "at", "but", "by", "for", "from", "in", "into", "nor", "of", "on", "or", "per", "the", "to", "vs", "with",
    "da", "das", "de", "do", "dos", "e", "em", "na", "nas", "no", "nos", "o", "os", "ou", "para", "pela", "pelas", "pelo", "pelos", "por", "sem", "um", "uma",
]);
const ACRONYMS = new Set(["DJ", "FM", "AM", "MC", "USA", "UK", "EP", "LP", "VIP", "EDM", "MPB", "BPM", "TV", "HD", "II", "III", "IV"]);

const formatText = (input: string | null | undefined): string => {
    const cleaned = (input ?? "")
        .replace(/_/g, " ")
        .replace(/\s*[\(\[]\s*(official\s*(music\s*)?(video|audio|lyric\s*video|visualizer)|lyrics?|hd|4k|hq|audio\s*only|video\s*oficial|clipe\s*oficial)\s*[\)\]]/gi, "")
        .replace(/\s+/g, " ")
        .trim();
    if (!cleaned) return "";
    const words = cleaned.split(" ");
    return words
        .map((word, idx) => {
            const upper = word.toUpperCase();
            if (ACRONYMS.has(upper)) return upper;
            const lower = word.toLowerCase();
            if (idx > 0 && idx < words.length - 1 && SMALL_WORDS.has(lower)) return lower;
            return lower.replace(/(^|[(\["'\/-])(\p{L})/gu, (_, sep, ch) => `${sep}${ch.toUpperCase()}`);
        })
        .join(" ");
};

const applySmartFormat = () => {
    form.value.title = formatText(form.value.title);
    form.value.artist = formatText(form.value.artist);
    form.value.album = formatText(form.value.album);
};
</script>
