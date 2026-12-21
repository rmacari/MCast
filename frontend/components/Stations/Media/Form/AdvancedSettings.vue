<template>
    <tab :label="$gettext('Advanced')"
         :item-header-class="tabClass">
        <div class="row g-3">
            <form-markup
                id="form_song_length"
                :label="$gettext('Song Length')"
            >
                {{ songLength }}
            </form-markup>

            <form-group-field
                id="edit_form_amplify"
                class="col-md-6"
                :field="r$.extra_metadata.amplify"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Amplify: Amplification (dB)')"
                :description="$gettext('The volume in decibels to amplify the track with. Leave blank to use the system default.')"
                clearable
            />

            <form-group-field
                id="edit_form_cross_start_next"
                class="col-md-6"
                :field="r$.extra_metadata.cross_start_next"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Custom Fading: Start Next (seconds)')"
                :description="$gettext('Seconds from the start of the song that the next song should begin when fading. Leave blank to use the system default.')"
                clearable
            />

            <form-group-field
                id="edit_form_fade_in"
                class="col-md-6"
                :field="r$.extra_metadata.fade_in"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Custom Fading: Fade-In Time (seconds)')"
                :description="$gettext('The time period that the song should fade in. Leave blank to use the system default.')"
                clearable
            />

            <form-group-field
                id="edit_form_fade_out"
                class="col-md-6"
                :field="r$.extra_metadata.fade_out"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Custom Fading: Fade-Out Time (seconds)')"
                :description="$gettext('The time period that the song should fade out. Leave blank to use the system default.')"
                clearable
            />

            <form-group-field
                id="edit_form_cue_in"
                class="col-md-6"
                :field="r$.extra_metadata.cue_in"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Custom Cues: Cue-In Point (seconds)')"
                :description="$gettext('Seconds from the start of the song that the AutoDJ should start playing.')"
                clearable
            />

            <form-group-field
                id="edit_form_cue_out"
                class="col-md-6"
                :field="r$.extra_metadata.cue_out"
                input-type="number"
                :input-attrs="{ step: 'any' }"
                :label="$gettext('Custom Cues: Cue-Out Point (seconds)')"
                :description="$gettext('Seconds from the start of the song that the AutoDJ should stop playing.')"
                clearable
            />

            <div class="col-md-6">
                <form-group-field
                    id="edit_form_intro_seconds"
                    :field="r$.extra_metadata.intro_seconds"
                    input-type="number"
                    :input-attrs="{ step: '0.1', min: '0', max: '120' }"
                    :label="$gettext('Instrumental Intro (seconds)')"
                    :description="$gettext('Known instrumental intro duration relative to the real cue-in point, used for AI voice-over mixing.')"
                    clearable
                />
                <div class="mt-1 d-flex align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary"
                        :disabled="detectingIntro || !mediaId"
                        @click="detectSingleIntro"
                    >
                        <span v-if="detectingIntro" class="spinner-border spinner-border-sm me-1" />
                        <span v-else>⏱️ </span>
                        {{ detectingIntro ? $gettext('Analisando...') : $gettext('Detectar automaticamente') }}
                    </button>
                    <span v-if="detectIntroMsg" class="small text-body-secondary">
                        {{ detectIntroMsg }}
                    </span>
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
import FormMarkup from "~/components/Form/FormMarkup.vue";
import { useStationsMediaForm } from "~/components/Stations/Media/Form/form.ts";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";

defineProps<{
    songLength: string;
}>();

const { r$, record } = storeToRefs(useStationsMediaForm());
const { axios } = useAxios();
const { getStationApiUrl } = useApiRouter();
const detectIntroUrl = getStationApiUrl("/files/detect-intro");

const detectingIntro = ref(false);
const detectIntroMsg = ref("");
const mediaId = computed(() => (record.value as { id?: number } | null)?.id ?? null);

const detectSingleIntro = async () => {
    if (!mediaId.value) {
        return;
    }
    detectingIntro.value = true;
    detectIntroMsg.value = "";
    try {
        const { data } = await axios.post(detectIntroUrl.value, {
            action: "single",
            media_id: mediaId.value,
            save: false,
        });
        if (typeof data?.intro_seconds === "number") {
            r$.value.extra_metadata.intro_seconds.$value = data.intro_seconds;
            detectIntroMsg.value = `Detectado: ${data.intro_seconds}s (clique em Salvar para confirmar)`;
        }
    } catch {
        detectIntroMsg.value = "Não foi possível detectar automaticamente.";
    } finally {
        detectingIntro.value = false;
    }
};

const tabClass = useFormTabClass(
    computed(() => r$.value.$groups.advancedSettingsTab),
);
</script>
