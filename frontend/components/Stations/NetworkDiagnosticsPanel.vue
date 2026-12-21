<template>
    <div class="card mt-3">
        <div class="card-header d-flex flex-wrap flex-md-nowrap align-items-center justify-content-between gap-2">
            <div class="min-w-0">
                <h5 class="card-title mb-0">
                    🩺 {{ $gettext('Auto-Failover & Diagnóstico de Rede') }}
                </h5>
                <small class="text-body-secondary">
                    {{ $gettext('Monitora o processador externo, ativa bypass automático em falhas contínuas e testa a conectividade do servidor.') }}
                </small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
                <span class="badge rounded-pill" :class="statusBadgeClass">
                    {{ statusLabel }}
                </span>
                <button
                    type="button"
                    class="btn btn-sm btn-primary"
                    :disabled="runningDiag"
                    @click="runDiagnostics"
                >
                    <span v-if="runningDiag" class="spinner-border spinner-border-sm me-1" />
                    {{ runningDiag ? $gettext('Testando...') : $gettext('Testar Rede Agora') }}
                </button>
                <button
                    v-if="diagResult"
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    @click="copyReport"
                >
                    📋 {{ copied ? $gettext('Copiado!') : $gettext('Copiar Relatório') }}
                </button>
            </div>
        </div>

        <div class="card-body">
            <!-- Auto-Failover Configurable Controls -->
            <div v-if="showFailoverConfig" class="mb-3 p-3 rounded border" style="background: var(--mc-surface-2);">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="form-check form-switch mb-0">
                        <input
                            id="ext_failover_enabled"
                            v-model="cfg.enabled"
                            class="form-check-input"
                            type="checkbox"
                        >
                        <label class="form-check-label fw-semibold" for="ext_failover_enabled">
                            {{ $gettext('Ativar Auto-Failover do Processador Externo') }}
                        </label>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary"
                            :disabled="savingCfg"
                            @click="saveConfig"
                        >
                            <span v-if="savingCfg" class="spinner-border spinner-border-sm me-1" />
                            {{ savingCfg ? $gettext('Salvando...') : $gettext('Salvar Ajustes') }}
                        </button>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">{{ $gettext('Intervalo (s)') }}</label>
                        <input v-model.number="cfg.check_interval_seconds" type="number" min="15" max="300" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">{{ $gettext('Falhas p/ Bypass') }}</label>
                        <input v-model.number="cfg.failure_threshold" type="number" min="1" max="10" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1">{{ $gettext('OKs p/ Retorno') }}</label>
                        <input v-model.number="cfg.recovery_threshold" type="number" min="1" max="15" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1">{{ $gettext('Timeout do Teste (s)') }}</label>
                        <input v-model.number="cfg.probe_timeout_seconds" type="number" min="2" max="15" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1">{{ $gettext('Mín. Bytes Áudio') }}</label>
                        <input v-model.number="cfg.min_stream_bytes" type="number" min="512" max="65536" step="512" class="form-control form-control-sm">
                    </div>
                </div>

                <div class="row g-2 align-items-end mt-2 pt-2 border-top">
                    <div class="col-12">
                        <small class="text-body-secondary">
                            💡 {{ $gettext('Quando o Clive cair, o Auto-Failover chaveia ao vivo para o Processamento Interno ativo da estação (ex.: Stereo Tool nativo ou Master_me), sem reiniciar nem derrubar ouvintes.') }}
                        </small>
                    </div>
                </div>

                <div v-if="cfgSavedMsg" class="small text-success mt-2">{{ cfgSavedMsg }}</div>
            </div>

            <!-- Live Diagnostics Cards -->
            <div v-if="diagResult" class="row g-2 mb-3">
                <div class="col-md-4">
                    <div class="p-2 rounded border h-100">
                        <div class="small fw-semibold mb-1">🎛️ {{ $gettext('Processador Externo (Clive)') }}</div>
                        <template v-if="diagResult.external_processor?.probe">
                            <span class="badge mb-1" :class="diagResult.external_processor.probe.ok ? 'bg-success' : 'bg-danger'">
                                {{ diagResult.external_processor.probe.ok ? 'OK (HTTP ' + diagResult.external_processor.probe.http_code + ')' : (diagResult.external_processor.probe.error || 'Falha') }}
                            </span>
                            <div class="small text-body-secondary">
                                DNS: {{ diagResult.external_processor.probe.dns_ms }}ms · TTFB: {{ diagResult.external_processor.probe.ttfb_ms }}ms · {{ diagResult.external_processor.probe.kbps }} kbps
                            </div>
                        </template>
                        <div v-else class="small text-body-secondary">{{ $gettext('Não configurado') }}</div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 rounded border h-100">
                        <div class="small fw-semibold mb-1">🌐 {{ $gettext('Internet do Servidor') }}</div>
                        <span class="badge mb-1" :class="diagResult.internet?.ok ? 'bg-success' : 'bg-danger'">
                            {{ diagResult.internet?.ok ? 'OK · ' + diagResult.internet.ttfb_ms + 'ms' : (diagResult.internet?.error || 'Falha') }}
                        </span>
                        <div class="small text-body-secondary">
                            Icecast local: {{ diagResult.icecast_local?.ok ? 'OK (' + diagResult.icecast_local.ttfb_ms + 'ms)' : 'Falha' }}
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="p-2 rounded border h-100">
                        <div class="small fw-semibold mb-1">🖥️ {{ $gettext('Saúde do Servidor') }}</div>
                        <div class="small">
                            CPU Load: <strong>{{ diagResult.system?.load_1m }}</strong> / {{ diagResult.system?.load_5m }} / {{ diagResult.system?.load_15m }}
                        </div>
                        <div class="small text-body-secondary">
                            RAM livre: {{ diagResult.system?.mem_available_mb }} MB / {{ diagResult.system?.mem_total_mb }} MB
                        </div>
                    </div>
                </div>
            </div>

            <!-- Auto-Failover Event History -->
            <div v-if="state.events && state.events.length > 0" class="border rounded p-2" style="max-height: 180px; overflow-y: auto;">
                <div class="small fw-semibold text-body-secondary mb-1">{{ $gettext('Histórico recente do Auto-Failover:') }}</div>
                <div v-for="(ev, idx) in state.events" :key="idx" class="small py-1 border-bottom d-flex gap-2">
                    <span class="text-body-secondary flex-shrink-0">{{ formatEventTime(ev) }}</span>
                    <span :class="ev.type === 'bypassed' ? 'text-warning' : 'text-success'">{{ ev.message }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from "vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";

withDefaults(
    defineProps<{
        showFailoverConfig?: boolean;
    }>(),
    { showFailoverConfig: true },
);

const { axios } = useAxios();
const { getStationApiUrl } = useApiRouter();
const apiUrl = getStationApiUrl("/network-diagnostics");

const cfg = ref({
    enabled: true,
    check_interval_seconds: 30,
    failure_threshold: 3,
    recovery_threshold: 4,
    probe_timeout_seconds: 5,
    min_stream_bytes: 4096,
    stereo_tool_backup_enabled: false,
    stereo_tool_delay_seconds: 60,
});

const state = ref<{
    auto_bypassed: boolean;
    stereo_tool_active: boolean;
    consecutive_failures: number;
    consecutive_successes: number;
    last_status: string;
    events: Array<{ at?: number; iso: string; type: string; message: string }>;
}>({
    auto_bypassed: false,
    stereo_tool_active: false,
    consecutive_failures: 0,
    consecutive_successes: 0,
    last_status: "idle",
    events: [],
});

const diagResult = ref<Record<string, any> | null>(null);
const runningDiag = ref(false);
const savingCfg = ref(false);
const cfgSavedMsg = ref("");
const copied = ref(false);

const statusBadgeClass = computed(() => {
    if (!cfg.value.enabled) return "text-bg-secondary";
    if (state.value.auto_bypassed) return "text-bg-warning";
    if (state.value.last_status === "degraded") return "text-bg-danger";
    return "text-bg-success";
});

const statusLabel = computed(() => {
    if (!cfg.value.enabled) return "Auto-Failover Desativado";
    if (state.value.auto_bypassed && state.value.stereo_tool_active) {
        return state.value.consecutive_successes > 0
            ? `Backup: Stereo Tool (${state.value.consecutive_successes}/${cfg.value.recovery_threshold} OKs)`
            : "Backup: Stereo Tool (Ativo)";
    }
    if (state.value.auto_bypassed) {
        return state.value.consecutive_successes > 0
            ? `Em Auto-Bypass (${state.value.consecutive_successes}/${cfg.value.recovery_threshold} OKs)`
            : "Em Auto-Bypass (monitorando)";
    }
    if (state.value.last_status === "degraded") return `Instável (${state.value.consecutive_failures}/${cfg.value.failure_threshold})`;
    return "Monitorando (OK)";
});

const formatEventTime = (ev: { at?: number; iso: string }): string => {
    if (typeof ev.at === "number" && ev.at > 0) {
        return new Date(ev.at * 1000).toLocaleString("pt-BR", {
            day: "2-digit",
            month: "2-digit",
            hour: "2-digit",
            minute: "2-digit",
            second: "2-digit",
        });
    }
    return ev.iso;
};

const loadState = async (includeConfig = true) => {
    try {
        const { data } = await axios.get(apiUrl.value);
        if (includeConfig && data?.failover?.config) cfg.value = { ...cfg.value, ...data.failover.config };
        if (data?.failover?.state) state.value = { ...state.value, ...data.failover.state };
    } catch {}
};

const saveConfig = async () => {
    savingCfg.value = true;
    cfgSavedMsg.value = "";
    try {
        const { data } = await axios.post(apiUrl.value, {
            action: "save_config",
            config: cfg.value,
        });
        if (data?.failover?.config) cfg.value = { ...cfg.value, ...data.failover.config };
        cfgSavedMsg.value = "Ajustes de Auto-Failover salvos com sucesso.";
    } finally {
        savingCfg.value = false;
    }
};

const runDiagnostics = async () => {
    runningDiag.value = true;
    try {
        const { data } = await axios.post(apiUrl.value, { action: "run" });
        diagResult.value = data;
        if (data?.failover?.state) state.value = { ...state.value, ...data.failover.state };
    } finally {
        runningDiag.value = false;
    }
};

const copyReport = async () => {
    if (!diagResult.value) return;
    const d = diagResult.value;
    const p = d.external_processor?.probe;
    const lines = [
        `Relatório de Diagnóstico de Rede MCast (${d.checked_at})`,
        `Processador Externo: ${p ? (p.ok ? `OK HTTP ${p.http_code} (DNS ${p.dns_ms}ms, TTFB ${p.ttfb_ms}ms, ${p.kbps} kbps)` : `FALHA (${p.error})`) : "Não configurado"}`,
        `Internet Servidor: ${d.internet?.ok ? `OK (${d.internet.ttfb_ms}ms)` : `FALHA (${d.internet?.error})`}`,
        `Icecast Local: ${d.icecast_local?.ok ? `OK (${d.icecast_local.ttfb_ms}ms)` : "FALHA"}`,
        `Servidor: Load ${d.system?.load_1m}/${d.system?.load_5m}/${d.system?.load_15m} | RAM livre ${d.system?.mem_available_mb}/${d.system?.mem_total_mb} MB`,
        `Auto-Failover: ${statusLabel.value}`,
    ];
    try {
        await navigator.clipboard.writeText(lines.join("\n"));
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2500);
    } catch {}
};

let pollTimer: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    void loadState(true);
    pollTimer = setInterval(() => {
        void loadState(false);
    }, 10000);
});

onUnmounted(() => {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
});
</script>
