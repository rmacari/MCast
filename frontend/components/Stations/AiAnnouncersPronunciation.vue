<template>
    <div class="d-flex flex-column gap-3">
        <section class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h3 class="h6 mb-0">{{ $gettext('Pronunciation dictionary') }}</h3>
                    <span class="small text-body-secondary">
                        {{ $gettext('Applied only during voice synthesis. Song titles, artists and queue metadata remain unchanged.') }}
                    </span>
                </div>
                <button v-if="form.id" type="button" class="btn btn-sm mcast-action-btn" @click="resetForm">
                    {{ $gettext('New entry') }}
                </button>
            </div>
            <form class="card-body" @submit.prevent="saveRule">
                <fieldset :disabled="busy || saving">
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label for="pron-term" class="form-label small mb-1">{{ $gettext('Original expression') }}</label>
                            <input id="pron-term" v-model="form.term" class="form-control form-control-sm" maxlength="120" placeholder="Phil Collins" required>
                        </div>
                        <div class="col-md-3">
                            <label for="pron-spoken" class="form-label small mb-1">{{ $gettext('How to pronounce') }}</label>
                            <input id="pron-spoken" v-model="form.spoken" class="form-control form-control-sm" maxlength="160" placeholder="Fil Cólins" required>
                        </div>
                        <div class="col-md-2">
                            <label for="pron-lang" class="form-label small mb-1">{{ $gettext('Language') }}</label>
                            <select id="pron-lang" v-model="form.language" class="form-select form-select-sm">
                                <option value="en-US">{{ $gettext('English (US)') }}</option>
                                <option value="pt-BR">{{ $gettext('Portuguese (Brazil)') }}</option>
                                <option value="es-ES">{{ $gettext('Spanish') }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="pron-scope" class="form-label small mb-1">{{ $gettext('Scope') }}</label>
                            <select id="pron-scope" v-model="form.announcer_id" class="form-select form-select-sm">
                                <option value="">{{ $gettext('All announcers (station)') }}</option>
                                <option v-for="item in announcers" :key="item.id" :value="item.id">{{ item.name }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm mcast-action-btn w-100" :disabled="!form.term.trim() || (!form.spoken.trim() && !form.phoneme.trim())">
                                {{ form.id ? $gettext('Update') : $gettext('Add') }}
                            </button>
                        </div>
                    </div>
                    <div class="row g-2 align-items-end mt-1">
                        <div class="col-md-5">
                            <label for="pron-phoneme" class="form-label small mb-1">{{ $gettext('Phoneme (optional, ElevenLabs Turbo/Flash)') }}</label>
                            <input id="pron-phoneme" v-model="form.phoneme" class="form-control form-control-sm" maxlength="200" placeholder="B Y UW1 D IH0 F AH0 L">
                        </div>
                        <div class="col-md-3">
                            <label for="pron-alphabet" class="form-label small mb-1">{{ $gettext('Phoneme alphabet') }}</label>
                            <select id="pron-alphabet" v-model="form.phoneme_alphabet" class="form-select form-select-sm">
                                <option value="cmu-arpabet">CMU Arpabet</option>
                                <option value="ipa">IPA</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="small text-body-secondary">
                                {{ $gettext('With a phoneme, the term becomes a <phoneme> tag in TTS. Works only on Turbo/Flash models; others use the written pronunciation.') }}
                            </div>
                        </div>
                    </div>
                </fieldset>
            </form>

            <div class="card-body border-top">
                <h4 class="h6 mb-1">{{ $gettext('Test pronunciation') }}</h4>
                <p class="small text-body-secondary mb-2">
                    {{ $gettext('Listen to a sample phrase with the pronunciation rule before saving.') }}
                </p>
                <form class="row g-2 align-items-end" @submit.prevent="testPronunciation">
                    <div class="col-md-3">
                        <label for="pron-test-ann" class="form-label small mb-1">{{ $gettext('Announcer') }}</label>
                        <select id="pron-test-ann" v-model="testAnnouncerId" class="form-select form-select-sm" :disabled="busy || testing">
                            <option v-for="item in announcers" :key="item.id" :value="item.id">{{ item.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="pron-test-phrase" class="form-label small mb-1">{{ $gettext('Test phrase') }}</label>
                        <input id="pron-test-phrase" v-model="testPhrase" class="form-control form-control-sm" :disabled="busy || testing" :placeholder="defaultTestPhrase" @input="testPhraseDirty = true">
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-sm mcast-action-btn w-100" :disabled="busy || testing || !testAnnouncerId || !testPhrase.trim()">
                            {{ testing ? $gettext('Testing...') : $gettext('Test pronunciation') }}
                        </button>
                    </div>
                </form>
                <div v-if="localError" role="alert" class="alert alert-danger mt-2 mb-0 py-2 small">{{ localError }}</div>
                <div v-if="testAudioUrl" class="mt-3 p-3 rounded-3 border ai-surface">
                    <p class="small text-body-secondary mb-2"><strong>{{ $gettext('Sent to voice:') }}</strong> {{ lastSpokenText }}</p>
                    <audio :key="testAudioUrl" class="w-100" controls preload="none" :src="testAudioUrl" />
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <h3 class="h6 mb-0">{{ $gettext('Saved pronunciations') }} <span class="text-body-secondary">({{ pronunciations.length }})</span></h3>
            </div>
            <div class="card-body">
                <p v-if="pronunciations.length === 0" class="small text-body-secondary mb-0">
                    {{ $gettext('No pronunciation overrides saved yet.') }}
                </p>
                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr class="small text-body-secondary">
                                <th>{{ $gettext('Original expression') }}</th>
                                <th>{{ $gettext('How to pronounce') }}</th>
                                <th>{{ $gettext('Fonema') }}</th>
                                <th>{{ $gettext('Scope') }}</th>
                                <th class="text-end">{{ $gettext('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="rule in pronunciations" :key="rule.id" class="small">
                                <td><strong>{{ rule.term }}</strong></td>
                                <td>{{ rule.spoken }}</td>
                                <td class="small text-body-secondary">{{ rule.phoneme || '—' }}</td>
                                <td>
                                    <span class="badge text-bg-secondary">
                                        {{ rule.announcer_id ? announcerName(rule.announcer_id) : $gettext('Station') }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm mcast-action-btn me-1" :disabled="busy || saving" @click="editRule(rule)">{{ $gettext('Edit') }}</button>
                                    <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || saving" @click="removeRule(rule.id)">{{ $gettext('Remove') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { reactive, ref, watch } from "vue";
import { useAxios } from "~/vendor/axios.ts";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useTranslate } from "~/vendor/gettext.ts";

export type PronunciationRule = {
    id: string;
    term: string;
    spoken: string;
    phoneme?: string;
    phoneme_alphabet?: string;
    language: string;
    announcer_id: string | null;
};

const props = defineProps<{
    apiUrl: string;
    announcers: { id: string; name: string }[];
    pronunciations: PronunciationRule[];
    busy: boolean;
}>();

const emit = defineEmits<{
    (e: "updated", data: any): void;
}>();

const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();

const saving = ref(false);
const testing = ref(false);
const localError = ref("");
const testAnnouncerId = ref(props.announcers[0]?.id ?? "");
const samplePhraseForLanguage = (lang: string): string => {
    const lower = (lang || "").toLowerCase();
    if (lower.startsWith("pt")) {
        return "Agora na nossa rádio, vem Phil Collins com In the Air Tonight.";
    }
    if (lower.startsWith("es")) {
        return "A continuación en nuestra emisora, Phil Collins con In the Air Tonight.";
    }
    return "Up next on our station, Phil Collins with In the Air Tonight.";
};

const defaultTestPhrase = ref(samplePhraseForLanguage("en-US"));
const testPhrase = ref(defaultTestPhrase.value);
const testPhraseDirty = ref(false);
const testAudioUrl = ref("");
const lastSpokenText = ref("");

watch(() => props.announcers, (list) => {
    if (!testAnnouncerId.value && list.length > 0) testAnnouncerId.value = list[0].id;
}, { immediate: true });

const form = reactive<{ id: string; term: string; spoken: string; phoneme: string; phoneme_alphabet: string; language: string; announcer_id: string }>({
    id: "",
    term: "",
    spoken: "",
    phoneme: "",
    phoneme_alphabet: "cmu-arpabet",
    language: "en-US",
    announcer_id: "",
});

watch(() => form.language, (lang) => {
    const nextDefault = samplePhraseForLanguage(lang);
    defaultTestPhrase.value = nextDefault;
    if (!testPhraseDirty.value) {
        testPhrase.value = nextDefault;
    }
});

const announcerName = (id: string) => props.announcers.find((a) => a.id === id)?.name ?? id;
const resetForm = () => { form.id = ""; form.term = ""; form.spoken = ""; form.phoneme = ""; form.phoneme_alphabet = "cmu-arpabet"; form.language = "en-US"; form.announcer_id = ""; };
const editRule = (rule: PronunciationRule) => {
    form.id = rule.id;
    form.term = rule.term;
    form.spoken = rule.spoken;
    form.phoneme = rule.phoneme ?? "";
    form.phoneme_alphabet = rule.phoneme_alphabet || "cmu-arpabet";
    form.language = rule.language || "en-US";
    form.announcer_id = rule.announcer_id ?? "";
};

const reportError = (cause: unknown) => {
    const message = (cause as { response?: { data?: { message?: string } } })?.response?.data?.message;
    localError.value = typeof message === "string" ? $gettext(message) : $gettext("Could not complete the AI announcer request.");
};

const saveRule = async () => {
    if (props.busy || saving.value) return;
    saving.value = true;
    localError.value = "";
    try {
        const payload = {
            term: form.term,
            spoken: form.spoken,
            phoneme: form.phoneme,
            phoneme_alphabet: form.phoneme_alphabet,
            language: form.language,
            announcer_id: form.announcer_id || null,
        };
        const { data } = form.id
            ? await axios.put(`${props.apiUrl}/pronunciations/${form.id}`, payload)
            : await axios.post(`${props.apiUrl}/pronunciations`, payload);
        emit("updated", data);
        resetForm();
        notifySuccess($gettext("Pronunciation saved."));
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const removeRule = async (id: string) => {
    if (props.busy || saving.value) return;
    if (!window.confirm($gettext("Remove this pronunciation entry?"))) return;
    saving.value = true;
    localError.value = "";
    try {
        const { data } = await axios.delete(`${props.apiUrl}/pronunciations/${id}`);
        emit("updated", data);
        if (form.id === id) resetForm();
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const testPronunciation = async () => {
    if (props.busy || testing.value) return;
    testing.value = true;
    localError.value = "";
    testAudioUrl.value = "";
    try {
        const { data } = await axios.post(`${props.apiUrl}/pronunciations/test`, {
            announcer_id: testAnnouncerId.value,
            term: form.term,
            spoken: form.spoken,
            phoneme: form.phoneme,
            phoneme_alphabet: form.phoneme_alphabet,
            sample_phrase: testPhrase.value,
        }, { timeout: 60000 });
        lastSpokenText.value = data.spoken_text;
        testAudioUrl.value = `${props.apiUrl}/pronunciations/test-audio?t=${Date.now()}`;
    } catch (cause) {
        reportError(cause);
    } finally {
        testing.value = false;
    }
};
</script>
