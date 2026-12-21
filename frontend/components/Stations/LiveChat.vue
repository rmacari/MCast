<template>
    <div class="d-flex flex-column gap-3">
        <section class="card">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h2 class="h5 mb-0">💬 {{ $gettext('Chat ao Vivo — Moderação & DJ') }}</h2>
                        <span class="badge rounded-pill" :class="state.enabled ? 'text-bg-success' : 'text-bg-secondary'">
                            {{ state.enabled ? $gettext('Ativo') : $gettext('Desativado') }}
                        </span>
                        <span v-if="state.enabled" class="badge rounded-pill" :class="state.open ? 'text-bg-info' : 'text-bg-warning'">
                            {{ state.open ? $gettext('Aberto') : ($gettext('Em pausa') + (state.reopens_at ? ` · reabre ${formatReopensAt(state.reopens_at_iso, state.reopens_at)}` : '')) }}
                        </span>
                        <span v-if="state.ai_moderation_enabled" class="badge rounded-pill text-bg-dark border">
                            🛡️ {{ $gettext('IA Moderadora ON') }}
                        </span>
                        <span v-if="state.ai_host_enabled" class="badge rounded-pill text-bg-dark border">
                            🤖🎙️ {{ $gettext('Locutor IA no Chat ON') }}
                        </span>
                    </div>
                    <p class="small text-body-secondary mb-0">
                        ● {{ state.online_count }} {{ $gettext('ouvindo') }} · {{ $gettext('Slow-mode:') }} {{ state.slowmode_seconds }}s · {{ state.messages.length }} {{ $gettext('mensagens no histórico (últimas 24h / máx. 200)') }}
                    </p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <router-link :to="{ name: 'stations:settings:index', query: { tab: 'public_chat' } }" class="btn btn-sm btn-outline-primary">
                        ⚙️ {{ $gettext('Configurar aba Chat ao Vivo') }}
                    </router-link>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-danger"
                        :disabled="busy || state.messages.length === 0"
                        @click="clearChat"
                    >
                        🗑️ {{ $gettext('Limpar Chat') }}
                    </button>
                </div>
            </div>
        </section>

        <div v-if="error" class="alert alert-danger mb-0" role="alert">{{ error }}</div>

        <div v-if="!state.enabled && !loading" class="alert alert-warning mb-0">
            {{ $gettext('O Chat ao Vivo está desativado nesta estação. Ative-o em Editar Estação → aba Chat ao Vivo.') }}
        </div>

        <div class="row g-3">
            <div class="col-lg-8 d-flex flex-column gap-3">
                <section class="card">
                    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                        <span>📌 {{ $gettext('Mensagem Fixada (Topo do Chat)') }}</span>
                        <button
                            v-if="state.pinned?.text"
                            type="button"
                            class="btn btn-sm btn-outline-secondary py-0"
                            :disabled="busy"
                            @click="savePin('')"
                        >
                            {{ $gettext('Desafixar') }}
                        </button>
                    </div>
                    <div class="card-body">
                        <form class="d-flex gap-2" @submit.prevent="savePin(pinDraft)">
                            <input
                                v-model="pinDraft"
                                type="text"
                                class="form-control form-control-sm"
                                maxlength="220"
                                :placeholder="$gettext('Ex.: Hoje às 22h tem Love Songs — peça sua música!')"
                            >
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap" :disabled="busy">
                                {{ $gettext('Fixar') }}
                            </button>
                        </form>
                    </div>
                </section>

                <section class="card">
                    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                        <span>💬 {{ $gettext('Mensagens em Tempo Real') }}</span>
                        <span class="small text-body-secondary">{{ $gettext('Atualiza a cada 3s') }}</span>
                    </div>
                    <div class="card-body p-0">
                        <div v-if="loading" class="p-4 text-center text-body-secondary">
                            {{ $gettext('Carregando...') }}
                        </div>
                        <div v-else-if="state.messages.length === 0" class="p-4 text-center text-body-secondary small">
                            {{ $gettext('Nenhuma mensagem no chat ainda.') }}
                        </div>
                        <div v-else ref="$feed" style="max-height: 460px; overflow-y: auto;" class="list-group list-group-flush">
                            <div
                                v-for="msg in state.messages"
                                :key="msg.id"
                                class="list-group-item d-flex justify-content-between align-items-start gap-2"
                            >
                                <div class="min-w-0 flex-grow-1">
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                        <span class="fw-semibold small">{{ msg.author }}</span>
                                        <span v-if="msg.type === 'dj'" class="badge text-bg-primary">🎙️ {{ msg.badge || $gettext('Rádio') }}</span>
                                        <span v-else-if="msg.type === 'ai_host' || msg.type === 'ai'" class="badge text-bg-warning">🤖🎙️ {{ msg.badge || $gettext('Locutor IA') }}</span>
                                        <span v-else-if="msg.type === 'system'" class="badge text-bg-secondary">{{ $gettext('Evento') }}</span>
                                        <span class="small text-body-secondary">{{ formatTime(msg.created_at) }}</span>
                                        <code v-if="msg.ip_masked" class="small text-body-secondary">{{ msg.ip_masked }}</code>
                                        <span v-if="msg.queued_for_air" class="badge text-bg-success">✓ {{ $gettext('Na fila do ar') }}</span>
                                    </div>
                                    <div v-if="msg.text" class="small text-break">{{ msg.text }}</div>
                                    <audio
                                        v-if="msg.audio_url"
                                        controls
                                        preload="none"
                                        :src="msg.audio_url"
                                        class="mt-1"
                                        style="height: 30px; max-width: 260px;"
                                    />
                                    <div v-if="reactionSummary(msg)" class="small text-body-secondary mt-1">
                                        {{ reactionSummary(msg) }}
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1 flex-shrink-0 justify-content-end">
                                    <button
                                        v-if="msg.type === 'user' && !msg.queued_for_air"
                                        type="button"
                                        class="btn btn-sm btn-outline-warning py-0 px-2"
                                        :disabled="busy"
                                        :title="$gettext('Enviar para o Locutor IA comentar na próxima entrada ao ar')"
                                        @click="queueOnAir(msg.id)"
                                    >
                                        🎙️ {{ $gettext('Ler no ar') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger py-0 px-2"
                                        :disabled="busy"
                                        @click="deleteMessage(msg.id)"
                                    >
                                        🗑️
                                    </button>
                                    <template v-if="msg.ip_hash">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2"
                                            :disabled="busy"
                                            :title="$gettext('Silenciar IP por 1 hora')"
                                            @click="muteIp(msg, 3600)"
                                        >
                                            🔇 1h
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2"
                                            :disabled="busy"
                                            :title="$gettext('Silenciar IP por 24 horas')"
                                            @click="muteIp(msg, 86400)"
                                        >
                                            🔇 24h
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger py-0 px-2"
                                            :disabled="busy"
                                            :title="$gettext('Banir IP permanentemente')"
                                            @click="muteIp(msg, 0)"
                                        >
                                            🚫
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-header fw-semibold">
                        🎧 {{ $gettext('Avatar Padrão dos Ouvintes') }}
                    </div>
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            <img
                                :src="defaultAvatarPreviewUrl"
                                alt="Avatar padrão"
                                class="rounded-circle flex-shrink-0 border"
                                style="width: 64px; height: 64px; object-fit: cover;"
                            >
                            <div class="flex-grow-1 min-w-0">
                                <p class="small text-body-secondary mb-2">
                                    {{ $gettext('Ordem: 1. Foto do usuário → 2. Gravatar → 3. Imagem padrão abaixo.') }}
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <label class="btn btn-sm btn-primary mb-0" :class="{ disabled: avatarBusy }">
                                        {{ avatarBusy ? $gettext('Enviando...') : $gettext('Enviar Imagem Padrão') }}
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="d-none"
                                            :disabled="avatarBusy"
                                            @change="onDefaultAvatarFile"
                                        >
                                    </label>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        :disabled="avatarBusy"
                                        @click="resetDefaultAvatar"
                                    >
                                        {{ $gettext('Restaurar Fone 95') }}
                                    </button>
                                </div>
                                <div class="small text-body-secondary mt-1" style="font-size: 0.75rem;">
                                    {{ $gettext('JPG, PNG ou WebP (até 2 MB).') }}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-lg-4 d-flex flex-column gap-3">
                <section class="card">
                    <div class="card-header fw-semibold">
                        🎙️ {{ $gettext('Responder como a Rádio / DJ') }}
                    </div>
                    <div class="card-body">
                        <form class="d-flex flex-column gap-2" @submit.prevent="sendDjReply">
                            <textarea
                                v-model="djDraft"
                                rows="3"
                                maxlength="220"
                                class="form-control form-control-sm"
                                :placeholder="$gettext('Escreva uma resposta oficial (aparece com o selo da rádio)...')"
                            />
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="small text-body-secondary">{{ djDraft.length }}/220</span>
                                <button type="submit" class="btn btn-sm btn-primary" :disabled="busy || !djDraft.trim()">
                                    {{ $gettext('Enviar no Chat') }}
                                </button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card">
                    <div class="card-header fw-semibold">
                        🔇 {{ $gettext('IPs Silenciados') }} ({{ state.mutes.length }})
                    </div>
                    <div class="card-body">
                        <div v-if="state.mutes.length === 0" class="small text-body-secondary">
                            {{ $gettext('Nenhum IP silenciado no momento.') }}
                        </div>
                        <div v-else class="d-flex flex-column gap-2">
                            <div
                                v-for="m in state.mutes"
                                :key="m.ip_hash"
                                class="d-flex justify-content-between align-items-center gap-2 p-2 rounded border"
                            >
                                <div class="min-w-0">
                                    <div class="small fw-semibold"><code>{{ m.ip_masked || m.ip_hash }}</code></div>
                                    <div class="small text-body-secondary">
                                        {{ m.expires_at > 0 ? ($gettext('Até') + ' ' + formatDateTime(m.expires_at)) : $gettext('Permanente') }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-success py-0 px-2 text-nowrap"
                                    :disabled="busy"
                                    @click="unmuteIp(m.ip_hash)"
                                >
                                    {{ $gettext('Desbloquear') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="card">
                    <div class="card-header fw-semibold">
                        🎧 {{ $gettext('Avatar Padrão dos Ouvintes') }}
                    </div>
                    <div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            <img
                                :src="defaultAvatarPreviewUrl"
                                alt="Avatar padrão"
                                class="rounded-circle flex-shrink-0 border"
                                style="width: 64px; height: 64px; object-fit: cover;"
                            >
                            <div class="flex-grow-1 min-w-0">
                                <p class="small text-body-secondary mb-2">
                                    {{ $gettext('Ordem: 1. Foto do usuário → 2. Gravatar → 3. Imagem padrão abaixo.') }}
                                </p>
                                <div class="d-flex flex-wrap gap-2">
                                    <label class="btn btn-sm btn-primary mb-0" :class="{ disabled: avatarBusy }">
                                        {{ avatarBusy ? $gettext('Enviando...') : $gettext('Enviar Imagem Padrão') }}
                                        <input
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            class="d-none"
                                            :disabled="avatarBusy"
                                            @change="onDefaultAvatarFile"
                                        >
                                    </label>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        :disabled="avatarBusy"
                                        @click="resetDefaultAvatar"
                                    >
                                        {{ $gettext('Restaurar Fone 95') }}
                                    </button>
                                </div>
                                <div class="small text-body-secondary mt-1" style="font-size: 0.75rem;">
                                    {{ $gettext('JPG, PNG ou WebP (até 2 MB).') }}
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>


<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useTemplateRef } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface AdminChatMessage {
    id: number;
    type: "user" | "dj" | "ai_host" | "ai" | "system";
    author: string;
    badge?: string | null;
    text: string;
    audio_url?: string | null;
    created_at: number;
    ip_hash?: string;
    ip_masked?: string;
    queued_for_air?: boolean;
    reactions?: Record<string, { count: number; reacted: boolean }>;
}

interface MuteEntry {
    ip_hash: string;
    ip_masked: string;
    expires_at: number;
    reason?: string;
}

const { $gettext } = useTranslate();

const formatReopensAt = (iso: string, fallback: string): string => {
    if (iso) {
        const parsed = new Date(iso);
        if (!Number.isNaN(parsed.getTime())) {
            return parsed.toLocaleTimeString([], {
                hour: "2-digit",
                minute: "2-digit",
            });
        }
    }

    return fallback;
};
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();
const { getStationApiUrl } = useApiRouter();
const api = getStationApiUrl("/chat/admin");

const loading = ref(true);
const busy = ref(false);
const error = ref("");
const pinDraft = ref("");
const djDraft = ref("");
const $feed = useTemplateRef<HTMLDivElement>("$feed");
let lastSeenMessageId = 0;

const state = ref<{
    enabled: boolean;
    open: boolean;
    reopens_at: string;
    reopens_at_iso: string;
    ai_moderation_enabled: boolean;
    ai_host_enabled: boolean;
    slowmode_seconds: number;
    online_count: number;
    pinned: { text: string; author?: string } | null;
    messages: AdminChatMessage[];
    mutes: MuteEntry[];
}>({
    enabled: false,
    open: true,
    reopens_at: "",
    reopens_at_iso: "",
    ai_moderation_enabled: true,
    ai_host_enabled: true,
    slowmode_seconds: 5,
    online_count: 0,
    pinned: null,
    messages: [],
    mutes: [],
});

let timer: ReturnType<typeof setInterval> | null = null;

const formatTime = (ts: number) => {
    if (!ts) return "";
    const d = new Date(ts * 1000);
    return `${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
};

const formatDateTime = (ts: number) => {
    if (!ts) return "";
    const d = new Date(ts * 1000);
    return `${String(d.getDate()).padStart(2, "0")}/${String(d.getMonth() + 1).padStart(2, "0")} ${formatTime(ts)}`;
};

const reactionSummary = (msg: AdminChatMessage): string => {
    const entries = Object.entries(msg.reactions ?? {}).filter(
        ([, v]) => (v?.count ?? 0) > 0,
    );
    return entries.map(([k, v]) => `${k} ${v.count}`).join(" · ");
};

const load = async () => {
    try {
        const { data } = await axios.get(api.value);
        const incoming: AdminChatMessage[] = Array.isArray(data?.messages)
            ? data.messages
            : [];
        const newestId =
            incoming.length > 0 ? incoming[incoming.length - 1].id : 0;
        const shouldScroll = newestId > lastSeenMessageId;
        state.value = data;
        if (!pinDraft.value && data?.pinned?.text) {
            pinDraft.value = data.pinned.text;
        }
        error.value = "";
        loading.value = false;
        if (shouldScroll) {
            lastSeenMessageId = newestId;
            await nextTick();
            if ($feed.value) {
                $feed.value.scrollTop = $feed.value.scrollHeight;
            }
            requestAnimationFrame(() => {
                if ($feed.value) {
                    $feed.value.scrollTop = $feed.value.scrollHeight;
                }
            });
        }
    } catch {
        error.value = $gettext("Não foi possível carregar o chat ao vivo.");
    } finally {
        loading.value = false;
    }
};

const sendDjReply = async () => {
    if (!djDraft.value.trim() || busy.value) return;
    busy.value = true;
    try {
        await axios.post(`${api.value}/reply`, { text: djDraft.value.trim() });
        djDraft.value = "";
        await load();
        notifySuccess($gettext("Resposta enviada no chat."));
    } finally {
        busy.value = false;
    }
};

const savePin = async (text: string) => {
    if (busy.value) return;
    busy.value = true;
    try {
        await axios.put(`${api.value}/pin`, { text });
        if (!text) pinDraft.value = "";
        await load();
        notifySuccess(
            text
                ? $gettext("Mensagem fixada atualizada.")
                : $gettext("Mensagem fixada removida."),
        );
    } finally {
        busy.value = false;
    }
};

const deleteMessage = async (id: number) => {
    if (busy.value) return;
    busy.value = true;
    try {
        await axios.delete(`${api.value}/messages/${id}`);
        await load();
    } finally {
        busy.value = false;
    }
};

const queueOnAir = async (id: number) => {
    if (busy.value) return;
    busy.value = true;
    try {
        await axios.post(`${api.value}/messages/${id}/on-air`);
        await load();
        notifySuccess(
            $gettext("Mensagem enviada para o Locutor IA comentar no ar."),
        );
    } finally {
        busy.value = false;
    }
};

const muteIp = async (msg: AdminChatMessage, durationSeconds: number) => {
    if (!msg.ip_hash || busy.value) return;
    busy.value = true;
    try {
        await axios.post(`${api.value}/mute`, {
            ip_hash: msg.ip_hash,
            ip_masked: msg.ip_masked || "",
            duration_seconds: durationSeconds,
            reason: `Chat: ${msg.author}`,
        });
        await load();
        notifySuccess($gettext("IP silenciado."));
    } finally {
        busy.value = false;
    }
};

const unmuteIp = async (ipHash: string) => {
    if (busy.value) return;
    busy.value = true;
    try {
        await axios.delete(`${api.value}/mute/${ipHash}`);
        await load();
    } finally {
        busy.value = false;
    }
};

const clearChat = async () => {
    if (busy.value) return;
    busy.value = true;
    try {
        await axios.post(`${api.value}/clear`);
        await load();
        notifySuccess($gettext("Histórico do chat limpo."));
    } finally {
        busy.value = false;
    }
};

const avatarBusy = ref(false);
const defaultAvatarVer = ref(Date.now());
const defaultAvatarPreviewUrl = computed(() =>
    `${api.value.replace(/\/admin$/, "")}/default-avatar?v=${defaultAvatarVer.value}`
);

const onDefaultAvatarFile = (event: Event) => {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0];
    if (!file) return;
    if (file.size > 2 * 1024 * 1024) {
        error.value = $gettext("Imagem muito grande (máx. 2 MB).");
        if (input) input.value = "";
        return;
    }
    const reader = new FileReader();
    reader.onload = async () => {
        avatarBusy.value = true;
        error.value = "";
        try {
            await axios.post(`${api.value}/default-avatar`, {
                image_data: String(reader.result ?? ""),
            });
            defaultAvatarVer.value = Date.now();
            notifySuccess($gettext("Avatar padrão atualizado."));
        } catch (e: any) {
            error.value = e?.response?.data?.error || $gettext("Falha ao enviar avatar padrão.");
        } finally {
            avatarBusy.value = false;
            if (input) input.value = "";
        }
    };
    reader.readAsDataURL(file);
};

const resetDefaultAvatar = async () => {
    if (avatarBusy.value) return;
    avatarBusy.value = true;
    error.value = "";
    try {
        await axios.delete(`${api.value}/default-avatar`);
        defaultAvatarVer.value = Date.now();
        notifySuccess($gettext("Avatar padrão restaurado para Fone 95."));
    } catch {
        error.value = $gettext("Falha ao restaurar avatar padrão.");
    } finally {
        avatarBusy.value = false;
    }
};

onMounted(() => {
    void load();
    timer = setInterval(() => void load(), 3000);
});

onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
});
</script>
