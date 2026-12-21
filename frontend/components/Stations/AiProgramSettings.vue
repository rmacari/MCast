<template>
    <div class="program-settings mt-3 w-100">
        <button type="button" class="btn btn-sm mcast-action-btn" @click="advancedOpen = !advancedOpen">
            {{ advancedOpen ? $gettext('Fechar Avançado') : $gettext('Abrir Avançado') }}
        </button>
        <div v-if="advancedOpen" class="program-settings-card mt-2 p-3 rounded-3 border w-100" style="border-color: var(--mc-border) !important;">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <strong class="small">⚙️ {{ $gettext('Configuração do programa') }}</strong>
            <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" @click="applyPreset('romantic')">
                    🎵 {{ $gettext('Preset Romântico') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" @click="applyPreset('delilah')">
                    🌙 {{ $gettext('Preset Delilah-inspired') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-warning py-0 px-2" @click="applyPreset('puro_charme')">
                    ✨ {{ $gettext('Preset Puro Charme') }}
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="resetProgram">
                    {{ $gettext('Resetar') }}
                </button>
            </div>
        </div>
        <div class="d-flex flex-column gap-2">
            <div>
                <label class="form-label small mb-1">{{ $gettext('Temas / clima do programa') }}</label>
                <input v-model="draft.editorial_themes" type="text" maxlength="300" class="form-control form-control-sm" :placeholder="$gettext('Ex.: amor, saudade, noites tranquilas')">
            </div>

            <div>
                <label class="form-label small mb-1">{{ $gettext('Estilo do locutor neste programa') }}</label>
                <select v-model="draft.tone_profile" class="form-select form-select-sm">
                    <option value="">{{ $gettext('Herdar do locutor') }}</option>
                    <option value="natural_fm">{{ $gettext('FM Natural (equilibrado)') }}</option>
                    <option value="relaxed_upbeat">{{ $gettext('Descontraído / Animado') }}</option>
                    <option value="personal_intimate">{{ $gettext('Pessoal / Intimista') }}</option>
                    <option value="informal_friend">{{ $gettext('Informal / Amigo') }}</option>
                    <option value="serious_sober">{{ $gettext('Sério / Sóbrio') }}</option>
                    <option value="romantic_narrative">{{ $gettext('Romântico / Narrativo') }}</option>
                    <option value="charm_groove">{{ $gettext('Charme / Groove Black & Soul') }}</option>
                </select>
            </div>

            <div>
                <label class="form-label small mb-1">{{ $gettext('Diretrizes de linguagem / vocabulário do programa') }}</label>
                <textarea v-model="draft.language_guidelines" rows="2" maxlength="500" class="form-control form-control-sm" :placeholder="$gettext('Ex.: Evitar gírias e saudações agitadas (Opa, E aí). Usar português elegante, calmo e poético.')"></textarea>
            </div>

            <div class="row g-2">
                <div class="col-md-5">
                    <label class="form-label small mb-1">{{ $gettext('Tamanho da fala') }}</label>
                    <select v-model="draft.speech_length_mode" class="form-select form-select-sm">
                        <option value="auto">{{ $gettext('Automático') }}</option>
                        <option value="short">{{ $gettext('Curta') }}</option>
                        <option value="medium">{{ $gettext('Média') }}</option>
                        <option value="long">{{ $gettext('Longa / Narrativa') }}</option>
                        <option value="mix">{{ $gettext('Mix ponderado') }}</option>
                    </select>
                </div>
                <div v-if="draft.speech_length_mode === 'mix'" class="col-md-7">
                    <label class="form-label small mb-1">{{ $gettext('Pesos do mix (%) — soma:') }} {{ weightsSum }}%</label>
                    <div class="d-flex gap-1">
                        <input v-model.number="draft.speech_mix_weights.short" type="number" min="0" max="100" class="form-control form-control-sm" :title="$gettext('Curta')">
                        <input v-model.number="draft.speech_mix_weights.medium" type="number" min="0" max="100" class="form-control form-control-sm" :title="$gettext('Média')">
                        <input v-model.number="draft.speech_mix_weights.long" type="number" min="0" max="100" class="form-control form-control-sm" :title="$gettext('Longa')">
                    </div>
                </div>
            </div>

            <div class="border-top pt-2">
                <label class="form-check form-switch small fw-semibold mb-2">
                    <input v-model="draft.music_bed.enabled" type="checkbox" class="form-check-input">
                    🎵 {{ $gettext('Music Bed do programa') }}
                </label>
                <div v-if="draft.music_bed.enabled" class="row g-2">
                    <div class="col-md-7">
                        <label class="form-label small mb-1">{{ $gettext('Arquivo ou pasta na biblioteca') }}</label>
                        <input v-model.trim="draft.music_bed.source_path" type="text" class="form-control form-control-sm" placeholder="Programas/Love Songs/BG">
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openBedBrowser('file')">{{ $gettext('Escolher arquivo') }}</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openBedBrowser('folder')">{{ $gettext('Escolher pasta') }}</button>
                            <button v-if="draft.music_bed.source_path" type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="draft.music_bed.source_path = ''">{{ $gettext('Limpar') }}</button>
                        </div>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small mb-1">{{ $gettext('Quando usar') }}</label>
                        <select v-model="draft.music_bed.apply_to" class="form-select form-select-sm">
                            <option value="intro_short_fallback">{{ $gettext('Quando a intro for curta (fallback)') }}</option>
                            <option value="long_only">{{ $gettext('Somente falas longas') }}</option>
                            <option value="medium_and_long">{{ $gettext('Falas médias e longas') }}</option>
                            <option value="all">{{ $gettext('Todas as falas') }}</option>
                        </select>
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">{{ $gettext('Volume (%)') }}</label>
                        <input v-model.number="draft.music_bed.bed_volume_pct" type="number" min="5" max="60" class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">{{ $gettext('Respiro (s)') }}</label>
                        <input v-model.number="draft.music_bed.lead_in_seconds" type="number" min="0" max="5" step="0.5" class="form-control form-control-sm">
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">{{ $gettext('Fade-out (s)') }}</label>
                        <input v-model.number="draft.music_bed.tail_out_seconds" type="number" min="0.5" max="6" step="0.5" class="form-control form-control-sm">
                    </div>
                </div>
            </div>

            <div class="border-top pt-2">
                <label class="form-label small fw-semibold mb-1">{{ $gettext('Interação do locutor neste programa') }}</label>
                <div class="row g-2">
                    <div class="col-md-6">
                        <select v-model="draft.interaction_mode" class="form-select form-select-sm">
                            <option value="inherit">{{ $gettext('Padrão da rádio (herdar)') }}</option>
                            <option value="songs">{{ $gettext('A cada X músicas') }}</option>
                            <option value="minutes">{{ $gettext('A cada X minutos') }}</option>
                        </select>
                    </div>
                    <div v-if="draft.interaction_mode !== 'inherit'" class="col-md-6">
                        <input v-model.number="draft.interaction_value" type="number" min="1" max="240" class="form-control form-control-sm">
                    </div>
                </div>
                <div class="form-text small">
                    {{ $gettext('Quando não for “Padrão da rádio”, este valor substitui a frequência global durante este programa.') }}
                </div>
            </div>

            <div class="border-top pt-2">
                <label class="form-label small fw-semibold mb-1">{{ $gettext('Segundo locutor / conversa rápida') }}</label>
                <div class="row g-2">
                    <div class="col-md-7">
                        <select v-model="draft.second_announcer_id" class="form-select form-select-sm">
                            <option value="">{{ $gettext('Nenhum (locutor único)') }}</option>
                            <option v-for="item in announcers" :key="item.id" :value="item.id">{{ item.name }}</option>
                        </select>
                    </div>
                    <div v-if="draft.second_announcer_id" class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text">{{ $gettext('A cada') }}</span>
                            <input v-model.number="draft.dialogue_every" type="number" min="1" max="20" class="form-control">
                            <span class="input-group-text">{{ $gettext('locuções') }}</span>
                        </div>
                    </div>
                </div>
                <div class="form-text small">
                    {{ $gettext('Quando definido, os dois locutores fazem uma conversa curta em algumas locuções. Se o segundo falhar, o principal segue sozinho.') }}
                </div>
            </div>

            <div class="border-top pt-2">
                <label class="form-label small fw-semibold mb-1">{{ $gettext('Conteúdos bloqueados neste programa') }}</label>
                <div class="d-flex flex-wrap gap-2">
                    <label v-for="mod in moduleOptions" :key="mod.key" class="form-check form-check-inline small mb-0">
                        <input v-model="draft.blocked_modules" type="checkbox" class="form-check-input" :value="mod.key">
                        <span class="form-check-label">{{ mod.label }}</span>
                    </label>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="button" class="btn btn-sm btn-primary" :disabled="saving" @click="save">
                    {{ saving ? $gettext('Salvando...') : $gettext('Salvar programa') }}
                </button>
            </div>
        </div>
        </div>
    </div>
    <media-browser-modal
        ref="$bedBrowser"
        :mode="bedBrowserMode"
        :confirm-label="$gettext('OK')"
        @select="onBedSelect"
    />
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, useTemplateRef, watch } from "vue";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import { useAxios } from "~/vendor/axios";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useTranslate } from "~/vendor/gettext.ts";

type ProgramSettings = {
    editorial_themes: string;
    speech_length_mode: string;
    speech_mix_weights: { short: number; medium: number; long: number };
    music_bed: {
        enabled: boolean;
        source_path: string;
        apply_to: string;
        bed_volume_pct: number;
        lead_in_seconds: number;
        tail_out_seconds: number;
    };
    blocked_modules: string[];
    interaction_mode: "inherit" | "songs" | "minutes";
    interaction_value: number;
    tone_profile: string;
    language_guidelines: string;
    second_announcer_id: string;
    dialogue_every: number;
};

const props = defineProps<{
    apiUrl: string;
    playlistId: number;
    settings?: Partial<ProgramSettings> | null;
}>();

const emit = defineEmits<{
    (e: "updated", data: any): void;
}>();

const { axios } = useAxios();
const { notifySuccess } = useNotify();
const { $gettext } = useTranslate();
const saving = ref(false);
const advancedOpen = ref(false);
const announcers = ref<Array<{ id: string; name: string }>>([]);
const bedBrowserMode = ref<"file" | "folder">("file");
const $bedBrowser = useTemplateRef<{ open: (path?: string | null) => void }>("$bedBrowser");
const openBedBrowser = (mode: "file" | "folder") => {
    bedBrowserMode.value = mode;
    $bedBrowser.value?.open(draft.music_bed.source_path || null);
};
const onBedSelect = (path: string) => {
    draft.music_bed.source_path = path;
};

const loadAnnouncers = async () => {
    try {
        const { data } = await axios.get(props.apiUrl);
        announcers.value = Array.isArray(data?.announcers)
            ? data.announcers.map((item: any) => ({ id: String(item.id), name: String(item.name) }))
            : [];
    } catch {
        announcers.value = [];
    }
};

onMounted(loadAnnouncers);

const blank = (): ProgramSettings => ({
    editorial_themes: "",
    language_guidelines: "",
    speech_length_mode: "auto",
    speech_mix_weights: { short: 60, medium: 30, long: 10 },
    music_bed: {
        enabled: false,
        source_path: "",
        apply_to: "long_only",
        bed_volume_pct: 25,
        lead_in_seconds: 1.5,
        tail_out_seconds: 2.5,
    },
    blocked_modules: [],
    interaction_mode: "inherit",
    interaction_value: 4,
    tone_profile: "",
    second_announcer_id: "",
    dialogue_every: 4,
});

const toDraft = (): ProgramSettings => {
    const base = blank();
    const s = props.settings ?? {};
    return {
        ...base,
        ...s,
        speech_mix_weights: { ...base.speech_mix_weights, ...(s.speech_mix_weights ?? {}) },
        music_bed: { ...base.music_bed, ...(s.music_bed ?? {}) },
        blocked_modules: Array.isArray(s.blocked_modules) ? [...s.blocked_modules] : [],
    };
};

const draft = reactive<ProgramSettings>(toDraft());
watch(() => [props.playlistId, props.settings], () => Object.assign(draft, toDraft()), { deep: true });

const weightsSum = computed(() => {
    const w = draft.speech_mix_weights;
    return Number(w.short || 0) + Number(w.medium || 0) + Number(w.long || 0);
});

const moduleOptions = [
    { key: "news", label: $gettext("Notícias") },
    { key: "sports", label: $gettext("Esportes") },
    { key: "music_facts", label: $gettext("Curiosidades musicais") },
    { key: "cultural_trivia", label: $gettext("Cultura") },
    { key: "weather", label: $gettext("Clima") },
    { key: "events", label: $gettext("Eventos") },
    { key: "station_campaigns", label: $gettext("Campanhas") },
    { key: "traffic", label: $gettext("Trânsito") },
];

const PRESETS: Record<"romantic" | "delilah" | "puro_charme", Partial<ProgramSettings>> = {
    romantic: {
        editorial_themes: "amor, saudade, memórias, noite, cumplicidade",
        tone_profile: "romantic_narrative",
        speech_length_mode: "mix",
        speech_mix_weights: { short: 20, medium: 40, long: 40 },
        blocked_modules: ["news", "sports", "music_facts", "cultural_trivia", "station_campaigns"],
        interaction_mode: "inherit",
        interaction_value: 4,
    },
    delilah: {
        editorial_themes: "dedicatorias, cartas de ouvintes, histórias de amor, família, amizade, perda, reencontro, esperança, noite, acolhimento",
        tone_profile: "personal_intimate",
        speech_length_mode: "mix",
        speech_mix_weights: { short: 10, medium: 30, long: 60 },
        blocked_modules: ["news", "sports", "music_facts", "cultural_trivia", "station_campaigns", "weather", "events", "traffic"],
        interaction_mode: "songs",
        interaction_value: 2,
    },
    puro_charme: {
        editorial_themes: "cultura black brasileira, baile charme, R&B, soul, new jack swing, groove, elegância urbana, clássicos dos anos 80 e 90",
        tone_profile: "charm_groove",
        language_guidelines: "Fala ritmada, segura, aveludada e espontânea, com ginga natural da cultura black brasileira e expressões urbanas na medida certa. Valorizar os artistas e o groove de R&B, Soul e Charme com intimidade, atitude e sem exageros ou clichês radiofônicos.",
        speech_length_mode: "mix",
        speech_mix_weights: { short: 30, medium: 50, long: 20 },
        blocked_modules: ["news", "sports", "traffic"],
        interaction_mode: "inherit",
        interaction_value: 3,
    },
};

const applyPreset = (key: "romantic" | "delilah" | "puro_charme") => {
    Object.assign(draft, PRESETS[key]);
};

const resetProgram = async () => {
    if (!window.confirm($gettext("Resetar toda a configuração deste programa para o padrão?"))) {
        return;
    }
    Object.assign(draft, blank());
    await save();
};

const save = async () => {
    saving.value = true;
    try {
        const { data } = await axios.put(`${props.apiUrl}/program-settings`, {
            playlist_id: props.playlistId,
            settings: draft,
        });
        emit("updated", data);
        notifySuccess($gettext("Configuração do programa salva."));
    } finally {
        saving.value = false;
    }
};
</script>
