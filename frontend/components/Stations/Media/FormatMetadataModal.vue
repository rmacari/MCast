<template>
    <div
        v-if="visible"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1085;"
        @click.self="close"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <div>
                        <h5 class="modal-title mb-0 fw-bold">
                            Aa {{ $gettext('Auto-Caps & Limpeza de Metadados') }}
                        </h5>
                        <div class="small text-body-secondary">
                            {{ $gettext('Padronize títulos, artistas e álbuns automaticamente (PT-BR + EN) e formate sua biblioteca atual.') }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close"
                        :aria-label="$gettext('Close')"
                        @click="close"
                    />
                </div>

                <div class="modal-body d-flex flex-column gap-3">
                    <div
                        class="p-3 rounded-3 border d-flex flex-column gap-3"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
                    >
                        <div class="form-check form-switch mb-0">
                            <input
                                id="mcast_auto_format"
                                v-model="autoFormat"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                @change="saveSettings"
                            >
                            <label class="form-check-label fw-semibold small" for="mcast_auto_format">
                                {{ $gettext('Ativar Auto-Caps automático ao processar novos áudios') }}
                            </label>
                            <div class="small text-body-secondary" style="font-size: 0.78rem;">
                                {{ $gettext('Aplica Title Case inteligente (mantém preposições minúsculas como "de", "of", "the" e preserva siglas como DJ, MC, FM, AC/DC, INXS, 80s).') }}
                            </div>
                        </div>

                        <div class="form-check form-switch mb-0">
                            <input
                                id="mcast_auto_fetch_art"
                                v-model="autoFetchArtOnQueue"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                @change="saveSettings"
                            >
                            <label class="form-check-label fw-semibold small" for="mcast_auto_fetch_art">
                                {{ $gettext('Buscar e salvar capa automaticamente quando a música entrar na fila') }}
                            </label>
                            <div class="small text-body-secondary" style="font-size: 0.78rem;">
                                {{ $gettext('Se a música ainda não tiver capa, busca a primeira opção encontrada (iTunes/Deezer) e já grava nos metadados do arquivo.') }}
                            </div>
                        </div>

                        <div class="form-check form-switch mb-0">
                            <input
                                id="mcast_clean_noise"
                                v-model="cleanNoise"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                @change="saveSettings"
                            >
                            <label class="form-check-label fw-semibold small" for="mcast_clean_noise">
                                {{ $gettext('Limpar tags de download e underlines (_)') }}
                            </label>
                            <div class="small text-body-secondary" style="font-size: 0.78rem;">
                                {{ $gettext('Remove sufixos como (Official Video), (Lyrics), (HQ), [HD], (Audio) e substitui "_" por espaço.') }}
                            </div>
                        </div>

                        <div class="form-check form-switch mb-0">
                            <input
                                id="mcast_fix_accents"
                                v-model="fixAccents"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                                @change="saveSettings"
                            >
                            <label class="form-check-label fw-semibold small" for="mcast_fix_accents">
                                {{ $gettext('Corrigir acentuação automaticamente (PT-BR)') }}
                            </label>
                            <div class="small text-body-secondary" style="font-size: 0.78rem;">
                                {{ $gettext('Restaura acentos em palavras e nomes em português nos metadados (ex.: Verônica, Legião, Coração, Acústico) sem alterar títulos em inglês.') }}
                            </div>
                        </div>
                    </div>

                    <div
                        class="p-3 rounded-3 border d-flex flex-column gap-2"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
                    >
                        <div class="fw-semibold small">{{ $gettext('Capas automáticas') }}</div>
                        <div class="small text-body-secondary" style="font-size: 0.78rem;">
                            {{ $gettext('Procura capas online para faixas da biblioteca que estão sem capa. A prévia não salva; “Buscar e salvar” grava a capa na biblioteca.') }}
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-primary"
                                :disabled="searchingCovers"
                                @click="searchCovers(false)"
                            >
                                {{ searchingCovers ? $gettext('Buscando...') : $gettext('Prévia de capas') }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                :disabled="searchingCovers"
                                @click="searchCovers(true)"
                            >
                                {{ searchingCovers ? $gettext('Buscando...') : $gettext('Buscar e salvar capas') }}
                            </button>
                        </div>
                        <div v-if="coverResult" class="small">
                            {{ $gettext('Faixas verificadas:') }} <strong>{{ coverResult.scanned }}</strong>
                            · {{ $gettext('Capas encontradas:') }} <strong>{{ coverResult.found }}</strong>
                            <template v-if="coverResult.apply"> · {{ $gettext('Salvas:') }} <strong>{{ coverResult.saved }}</strong></template>
                        </div>
                        <div v-if="coverResult && coverResult.results.length" class="d-flex flex-wrap gap-2" style="max-height: 160px; overflow: auto;">
                            <div v-for="row in coverResult.results" :key="row.id" class="d-flex align-items-center gap-2 border rounded p-1 small" style="max-width: 260px;">
                                <img :src="row.url" alt="" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;">
                                <span class="text-truncate">{{ row.artist }} — {{ row.title }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div class="small text-body-secondary">
                            <template v-if="previewResult">
                                <strong>{{ previewResult.total_changed }}</strong>
                                {{ $gettext('de') }}
                                <strong>{{ previewResult.total_scanned }}</strong>
                                {{ $gettext('faixas podem ser padronizadas.') }}
                            </template>
                            <template v-else>
                                {{ $gettext('Clique em "Ver Prévia" para visualizar como ficarão suas músicas antes de aplicar.') }}
                            </template>
                        </div>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary fw-semibold"
                            :disabled="loadingPreview || applying"
                            @click="runPreview"
                        >
                            {{ loadingPreview ? $gettext('Analisando...') : $gettext('Ver Prévia na Biblioteca') }}
                        </button>
                    </div>

                    <div
                        v-if="previewResult && previewResult.preview.length > 0"
                        class="border rounded-3 overflow-auto"
                        style="max-height: 280px; border-color: var(--mc-border) !important;"
                    >
                        <table class="table table-sm table-striped mb-0 small">
                            <thead>
                                <tr>
                                    <th>{{ $gettext('Antes') }}</th>
                                    <th>{{ $gettext('Depois (Auto-Caps)') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in previewResult.preview" :key="row.id">
                                    <td class="text-body-secondary text-break">{{ row.before }}</td>
                                    <td class="fw-semibold text-break" style="color: var(--mc-primary);">{{ row.after }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        v-else-if="previewResult && previewResult.total_changed === 0"
                        class="alert alert-success small mb-0"
                    >
                        {{ $gettext('Sua biblioteca já está 100% padronizada!') }}
                    </div>
                </div>

                <div class="modal-footer justify-content-between" style="border-color: var(--mc-border);">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="close">
                        {{ $gettext('Close') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-primary fw-semibold px-3"
                        :disabled="applying || loadingPreview"
                        @click="applyNow"
                    >
                        {{ applying ? $gettext('Formatando biblioteca...') : $gettext('Aplicar em Toda a Biblioteca') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface PreviewRow {
    id: number;
    before: string;
    after: string;
}

interface FormatResponse {
    total_scanned: number;
    total_changed: number;
    preview: PreviewRow[];
    auto_format_metadata?: boolean;
    auto_clean_metadata_noise?: boolean;
}

const emit = defineEmits<{
    (e: "formatted"): void;
}>();

const { getStationApiUrl } = useApiRouter();
const apiUrl = getStationApiUrl("/files/format-metadata");
const coverUrl = getStationApiUrl("/files/search-missing-art");
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const visible = ref(false);
const autoFormat = ref(true);
const cleanNoise = ref(false);
const fixAccents = ref(true);
const loadingPreview = ref(false);
const applying = ref(false);
const previewResult = ref<FormatResponse | null>(null);
const searchingCovers = ref(false);
const coverResult = ref<{
    apply: boolean;
    scanned: number;
    found: number;
    saved: number;
    results: { id: number; title: string; artist: string; url: string; saved: boolean }[];
} | null>(null);

const autoFetchArtOnQueue = ref(false);
const open = async () => {
    visible.value = true;
    previewResult.value = null;
    try {
        const { data } = await axios.get(apiUrl.value);
        autoFormat.value = Boolean(data.auto_format_metadata);
        cleanNoise.value = Boolean(data.auto_clean_metadata_noise);
        fixAccents.value = data.auto_fix_metadata_accents !== false;
        autoFetchArtOnQueue.value = Boolean(data.auto_fetch_missing_art_on_queue);
    } catch {
        // Keep defaults
    }
};

const close = () => {
    visible.value = false;
};

const searchCovers = async (apply: boolean) => {
    searchingCovers.value = true;
    try {
        const { data } = await axios.post(coverUrl.value, { apply, limit: 25 });
        coverResult.value = data;
        if (apply) {
            notifySuccess(`${data.saved} ${$gettext("capas salvas na biblioteca!")}`);
            emit("formatted");
        } else {
            notifySuccess(`${data.found} ${$gettext("capas encontradas.")}`);
        }
    } catch {
        notifyError($gettext("Falha ao buscar capas automáticas."));
    } finally {
        searchingCovers.value = false;
    }
};

const saveSettings = async () => {
    try {
        await axios.post(apiUrl.value, {
            action: "settings_only",
            auto_format_metadata: autoFormat.value,
            auto_clean_metadata_noise: cleanNoise.value,
            auto_fix_metadata_accents: fixAccents.value,
            fix_accents: fixAccents.value,
            auto_fetch_missing_art_on_queue: autoFetchArtOnQueue.value,
        });
        notifySuccess($gettext("Preferência de Auto-Caps salva!"));
    } catch {
        notifyError($gettext("Falha ao salvar preferência."));
    }
};

const runPreview = async () => {
    loadingPreview.value = true;
    try {
        const { data } = await axios.post<FormatResponse>(apiUrl.value, {
            action: "preview",
            dry_run: true,
            clean_noise: cleanNoise.value,
            auto_format_metadata: autoFormat.value,
            auto_clean_metadata_noise: cleanNoise.value,
            auto_fix_metadata_accents: fixAccents.value,
            fix_accents: fixAccents.value,
            auto_fetch_missing_art_on_queue: autoFetchArtOnQueue.value,
        });
        previewResult.value = data;
    } catch {
        notifyError($gettext("Falha ao gerar prévia dos metadados."));
    } finally {
        loadingPreview.value = false;
    }
};

const applyNow = async () => {
    applying.value = true;
    try {
        const { data } = await axios.post<FormatResponse>(apiUrl.value, {
            action: "apply",
            dry_run: false,
            clean_noise: cleanNoise.value,
            auto_format_metadata: autoFormat.value,
            auto_clean_metadata_noise: cleanNoise.value,
            auto_fix_metadata_accents: fixAccents.value,
            fix_accents: fixAccents.value,
            auto_fetch_missing_art_on_queue: autoFetchArtOnQueue.value,
        });
        previewResult.value = data;
        notifySuccess(
            `${data.total_changed} ${$gettext("faixas formatadas com sucesso!")}`,
        );
        emit("formatted");
    } catch {
        notifyError($gettext("Falha ao formatar metadados."));
    } finally {
        applying.value = false;
    }
};

defineExpose({ open, close });
</script>
