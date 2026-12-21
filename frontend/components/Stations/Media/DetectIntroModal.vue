<template>
    <modal
        id="detect_intro_modal"
        ref="$modal"
        size="lg"
        centered
        :title="$gettext('Detectar Tempo de Intro')"
        @hidden="onHidden"
    >
        <div v-if="loadingStats" class="py-4 text-center text-body-secondary">
            <span class="spinner-border spinner-border-sm me-2" />
            {{ $gettext('Carregando estatísticas do acervo...') }}
        </div>

        <template v-else>
            <p class="small text-body-secondary mb-3">
                {{ $gettext('Analisa os primeiros 45 segundos de cada música para estimar quando o vocal começa, permitindo que os locutores IA falem apenas sobre a introdução instrumental sem atropelar o cantor.') }}
            </p>

            <div class="row g-2 mb-3 text-center">
                <div class="col-4">
                    <div class="p-2 rounded border" style="background: var(--mc-surface-2);">
                        <div class="fs-5 fw-bold">{{ stats.total }}</div>
                        <div class="small text-body-secondary">{{ $gettext('Músicas') }}</div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-2 rounded border" style="background: var(--mc-surface-2);">
                        <div class="fs-5 fw-bold text-success">{{ stats.filled }}</div>
                        <div class="small text-body-secondary">
                            {{ $gettext('Com Intro') }}
                            <span v-if="stats.manual_count > 0">({{ stats.manual_count }} {{ $gettext('manuais') }})</span>
                        </div>
                    </div>
                </div>
                <div class="col-4">
                    <div class="p-2 rounded border" style="background: var(--mc-surface-2);">
                        <div class="fs-5 fw-bold text-warning">{{ stats.missing }}</div>
                        <div class="small text-body-secondary">{{ $gettext('Sem Intro') }}</div>
                    </div>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-8">
                    <label class="form-label small mb-1" for="detect_intro_exclude">
                        {{ $gettext('Excluir pastas ou termos (separados por vírgula)') }}
                    </label>
                    <input
                        id="detect_intro_exclude"
                        v-model="excludeText"
                        type="text"
                        class="form-control form-control-sm"
                        :disabled="running"
                        placeholder="Programas, Podcast, Vinhetas, BG, AAA"
                        @change="onFilterChange"
                    >
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-1" for="detect_intro_max_min">
                        {{ $gettext('Duração máx. (min)') }}
                    </label>
                    <div class="input-group input-group-sm">
                        <input
                            id="detect_intro_max_min"
                            v-model.number="maxLengthMinutes"
                            type="number"
                            min="0"
                            max="120"
                            class="form-control"
                            :disabled="running"
                            @change="onFilterChange"
                        >
                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            :disabled="running || loadingStats"
                            @click="onFilterChange"
                        >
                            {{ $gettext('Aplicar') }}
                        </button>
                    </div>
                </div>
                <div v-if="stats.excluded_count > 0" class="col-12">
                    <span class="small text-body-secondary">
                        {{ stats.excluded_count }} {{ $gettext('arquivos ignorados pelos filtros acima.') }}
                    </span>
                </div>
            </div>

            <div class="form-check form-switch mb-3">
                <input
                    id="detect_intro_overwrite_auto"
                    v-model="overwriteAuto"
                    class="form-check-input"
                    type="checkbox"
                    :disabled="running"
                >
                <label class="form-check-label small" for="detect_intro_overwrite_auto">
                    {{ $gettext('Reanalisar também músicas já detectadas automaticamente (valores editados manualmente são sempre preservados)') }}
                </label>
            </div>

            <div v-if="running || totalProcessed > 0" class="mb-3">
                <div class="d-flex justify-content-between small mb-1">
                    <span>
                        {{ running ? $gettext('Analisando músicas...') : (stopped ? $gettext('Processamento pausado') : $gettext('Concluído!')) }}
                    </span>
                    <span class="fw-semibold">
                        {{ totalUpdated }} {{ $gettext('atualizadas') }}
                        <span v-if="totalFailed > 0" class="text-danger"> · {{ totalFailed }} {{ $gettext('falhas') }}</span>
                    </span>
                </div>
                <div class="progress" style="height: 8px;">
                    <div
                        class="progress-bar"
                        :class="{ 'progress-bar-striped progress-bar-animated': running }"
                        role="progressbar"
                        :style="{ width: `${progressPercent}%` }"
                    />
                </div>
            </div>

            <div v-if="recentItems.length > 0" class="border rounded p-2 mb-2" style="max-height: 220px; overflow-y: auto; background: var(--mc-surface-2);">
                <div class="small fw-semibold mb-1 text-body-secondary">{{ $gettext('Últimas detectadas:') }}</div>
                <div
                    v-for="item in recentItems"
                    :key="item.id"
                    class="d-flex justify-content-between align-items-center py-1 border-bottom small"
                >
                    <span class="text-truncate me-2">
                        <strong>{{ item.artist || '—' }}</strong> — {{ item.title }}
                    </span>
                    <span class="badge bg-primary flex-shrink-0">{{ item.intro_seconds }}s</span>
                </div>
            </div>

            <div v-if="errorMsg" class="alert alert-danger py-2 small mb-0">
                {{ errorMsg }}
            </div>
        </template>

        <template #modal-footer>
            <button
                type="button"
                class="btn btn-secondary"
                :disabled="running"
                @click="close"
            >
                {{ $gettext('Fechar') }}
            </button>
            <button
                v-if="running"
                type="button"
                class="btn btn-warning"
                @click="stopBatch"
            >
                {{ $gettext('Pausar') }}
            </button>
            <button
                v-else
                type="button"
                class="btn btn-primary"
                :disabled="loadingStats || (!overwriteAuto && stats.missing === 0)"
                @click="startBatch"
            >
                ⏱️ {{ $gettext('Iniciar Detecção Automática') }}
            </button>
        </template>
    </modal>
</template>

<script setup lang="ts">
import { computed, ref, useTemplateRef } from "vue";
import Modal from "~/components/Common/Modal.vue";
import { useAxios } from "~/vendor/axios.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";

const emit = defineEmits<{ (e: "updated"): void }>();

const $modal = useTemplateRef("$modal");
const { axios } = useAxios();
const { getStationApiUrl } = useApiRouter();
const apiUrl = getStationApiUrl("/files/detect-intro");

const loadingStats = ref(false);
const running = ref(false);
const stopped = ref(false);
const overwriteAuto = ref(false);
const errorMsg = ref("");
const excludeText = ref(
    localStorage.getItem("mcast_detect_intro_exclude") ?? "Programas, Podcast, Vinhetas, BG, AAA",
);
const maxLengthMinutes = ref(
    Number(localStorage.getItem("mcast_detect_intro_max_min") ?? "10"),
);

const stats = ref({
    total: 0,
    filled: 0,
    missing: 0,
    auto_count: 0,
    manual_count: 0,
    excluded_count: 0,
});

const totalProcessed = ref(0);
const totalUpdated = ref(0);
const totalFailed = ref(0);
const targetCount = ref(0);
const recentItems = ref<Array<{ id: number; artist: string; title: string; intro_seconds: number }>>([]);

const progressPercent = computed(() => {
    if (!running.value && totalProcessed.value > 0 && !stopped.value) {
        return 100;
    }
    const denom = Math.max(1, targetCount.value);
    return Math.min(99, Math.round((totalProcessed.value / denom) * 100));
});

const loadStats = async () => {
    loadingStats.value = true;
    errorMsg.value = "";
    try {
        const { data } = await axios.get(apiUrl.value, {
            params: {
                exclude: excludeText.value,
                max_length: Math.max(0, Math.round((maxLengthMinutes.value || 0) * 60)),
            },
        });
        stats.value = data;
    } catch {
        errorMsg.value = "Não foi possível carregar as estatísticas do acervo.";
    } finally {
        loadingStats.value = false;
    }
};

const onFilterChange = () => {
    localStorage.setItem("mcast_detect_intro_exclude", excludeText.value);
    localStorage.setItem("mcast_detect_intro_max_min", String(maxLengthMinutes.value || 0));
    void loadStats();
};

const open = () => {
    stopped.value = false;
    totalProcessed.value = 0;
    totalUpdated.value = 0;
    totalFailed.value = 0;
    recentItems.value = [];
    errorMsg.value = "";
    $modal.value?.show();
    void loadStats();
};

const close = () => {
    $modal.value?.hide();
};

const stopBatch = () => {
    stopped.value = true;
};

const startBatch = async () => {
    running.value = true;
    stopped.value = false;
    errorMsg.value = "";
    totalProcessed.value = 0;
    totalUpdated.value = 0;
    totalFailed.value = 0;
    recentItems.value = [];
    targetCount.value = overwriteAuto.value
        ? stats.value.missing + stats.value.auto_count
        : stats.value.missing;

    let afterId = 0;
    let hasMore = true;

    try {
        while (hasMore && !stopped.value) {
            const { data } = await axios.post(apiUrl.value, {
                action: "batch",
                limit: 5,
                after_id: afterId,
                overwrite_auto: overwriteAuto.value,
                exclude: excludeText.value,
                max_length: Math.max(0, Math.round((maxLengthMinutes.value || 0) * 60)),
            });

            totalProcessed.value += Number(data.processed || 0);
            totalUpdated.value += Number(data.updated || 0);
            totalFailed.value += Number(data.failed || 0);
            afterId = Number(data.last_id || afterId);
            hasMore = Boolean(data.has_more);

            if (Array.isArray(data.items) && data.items.length > 0) {
                recentItems.value = [...data.items.reverse(), ...recentItems.value].slice(0, 20);
            }
            if (Number(data.processed || 0) === 0 && Number(data.skipped || 0) === 0) {
                break;
            }
        }
        await loadStats();
        if (totalUpdated.value > 0) {
            emit("updated");
        }
    } catch {
        errorMsg.value = "Erro durante o processamento em lote. Você pode clicar novamente para continuar de onde parou.";
    } finally {
        running.value = false;
    }
};

const onHidden = () => {
    stopped.value = true;
};

defineExpose({ open, close });
</script>
