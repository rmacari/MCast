<template>
    <div
        class="mcast-live-chat"
        :class="[
            `is-${variant}`,
            { 'is-open': isOpen },
        ]"
    >
        <div class="mcast-chat-head">
            <div class="d-flex align-items-center gap-2 min-w-0">
                <strong class="mcast-chat-title">💬 {{ $gettext('Live Chat') }}</strong>
                <span class="mcast-chat-online">● {{ displayOnline }} ouvindo</span>
            </div>
            <button
                v-if="variant === 'drawer' || variant === 'sheet'"
                type="button"
                class="mcast-chat-close"
                :aria-label="$gettext('Close chat')"
                @click="emit('close')"
            >
                ✕
            </button>
        </div>

        <div v-if="pinned && pinned.text" class="mcast-chat-pin">
            <span class="me-1">📌</span>
            <strong v-if="pinned.author" class="me-1">{{ pinned.author }}:</strong>
            <span>{{ pinned.text }}</span>
        </div>

        <div ref="$feed" class="mcast-chat-feed">
            <div v-if="loading && messages.length === 0" class="mcast-chat-empty">
                Carregando mensagens...
            </div>
            <div v-else-if="messages.length === 0" class="mcast-chat-empty">
                Seja o primeiro a mandar um alô para a {{ stationName }}!
            </div>

            <template v-for="msg in messages" :key="msg.id">
                <div v-if="msg.type === 'system'" class="mcast-chat-row is-sys">
                    {{ msg.text }}
                </div>
                <div
                    v-else
                    class="mcast-chat-row"
                    :class="{
                        'is-dj': msg.type === 'dj',
                        'is-ai': msg.type === 'ai_host' || msg.type === 'ai',
                    }"
                >
                    <div class="mcast-chat-avatar" :style="{ backgroundColor: msg.color || '#3b82f6' }">
                        <img
                            v-if="msg.avatar_url && !brokenAvatars[msg.avatar_url]"
                            :src="msg.avatar_url"
                            :alt="msg.author"
                            class="mcast-chat-avatar-img"
                            @error="brokenAvatars[msg.avatar_url] = true"
                        >
                        <span v-else>{{ msg.author.slice(0, 2).toUpperCase() }}</span>
                    </div>
                    <div class="min-w-0 flex-grow-1">
                        <div class="mcast-chat-meta">
                            <span v-if="msg.emoji" class="me-1">{{ msg.emoji }}</span>
                            <span
                                class="mcast-chat-author"
                                :style="msg.verified && msg.color ? { color: msg.color } : undefined"
                            >{{ msg.author }}</span>
                            <span v-if="msg.verified" class="mcast-chat-badge is-verified" :title="`Conta verificada · ${msg.level || 'Fã'}`">
                                ✓ {{ msg.level || 'Fã' }}
                            </span>
                            <span v-if="msg.type === 'dj'" class="mcast-chat-badge">
                                🎙️ {{ msg.badge || stationName }}
                            </span>
                            <span v-else-if="msg.type === 'ai_host' || msg.type === 'ai'" class="mcast-chat-badge is-ai">
                                🤖🎙️ {{ msg.badge || 'Locutor IA' }}
                            </span>
                            <span class="mcast-chat-time">{{ formatTime(msg.created_at) }}</span>
                        </div>
                        <div v-if="msg.text" class="mcast-chat-text">{{ msg.text }}</div>
                        <audio
                            v-if="msg.audio_url"
                            controls
                            preload="none"
                            :src="msg.audio_url"
                            class="mcast-chat-audio"
                        />
                        <div class="mcast-chat-reactions">
                            <button
                                v-for="emoji in REACTIONS"
                                :key="emoji"
                                type="button"
                                class="mcast-react-chip"
                                :class="{
                                    'is-active': msg.reactions?.[emoji]?.reacted,
                                    'has-count': (msg.reactions?.[emoji]?.count ?? 0) > 0,
                                }"
                                @click="react(msg.id, emoji)"
                            >
                                <span>{{ emoji }}</span>
                                <span v-if="(msg.reactions?.[emoji]?.count ?? 0) > 0" class="mcast-react-num">
                                    {{ msg.reactions?.[emoji]?.count }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <div v-if="!chatOpen" class="mcast-chat-closed">
            {{ reopensAt ? `🕒 Chat em pausa — reabre às ${reopensAtLabel}.` : '🕒 Chat em pausa neste horário.' }}
        </div>
        <div v-else-if="isMuted" class="mcast-chat-closed">
            🔇 Envio temporariamente suspenso pela moderação da rádio.
        </div>
        <form v-else class="mcast-chat-compose" @submit.prevent="sendMessage">
            <div v-if="showAuthBox" class="mcast-auth-box mb-2">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="d-flex gap-2">
                        <button type="button" class="mcast-auth-tab" :class="{ active: authMode === 'login' }" @click="authMode = 'login'">{{ $gettext('Sign In') }}</button>
                        <button type="button" class="mcast-auth-tab" :class="{ active: authMode === 'register' }" @click="authMode = 'register'">{{ $gettext('Create Account') }}</button>
                    </div>
                    <button type="button" class="mcast-chat-close" @click="showAuthBox = false">✕</button>
                </div>
                <div class="small mb-2" style="color: rgba(255,255,255,0.68); font-size: 0.72rem;">
                    ✨ Perks: apelido reservado ✓, cor & emoji, 300 caracteres e slow-mode reduzido.
                </div>
                <template v-if="authMode === 'login' || authMode === 'register'">
                    <input v-if="authMode === 'register'" v-model.trim="authNickname" type="text" class="mcast-chat-input mb-1" maxlength="30" placeholder="Apelido reservado">
                    <input v-model.trim="authEmail" type="email" class="mcast-chat-input mb-1" placeholder="Seu e-mail">
                    <input v-model="authPassword" type="password" class="mcast-chat-input mb-1" placeholder="Senha (mín. 6 caracteres)">
                    <input v-if="authMode === 'register'" v-model="authPasswordConfirm" type="password" class="mcast-chat-input mb-1" placeholder="Confirmar senha">
                    <div v-if="authError" class="mcast-chat-error mb-1">{{ authError }}</div>
                    <button type="button" class="mcast-chat-send w-100" :disabled="authBusy" @click="submitAuth">
                        {{ authBusy ? $gettext('Please wait...') : (authMode === 'register' ? $gettext('Create free account') : $gettext('Sign In')) }}
                    </button>
                    <button type="button" class="mcast-auth-link mt-1" @click="authMode = 'forgot'; authError = ''">Esqueci minha senha</button>
                </template>
                <template v-else-if="authMode === 'forgot'">
                    <div class="mcast-auth-hint mb-1">{{ $gettext('Enter your registered email. We will send a link valid for 1 hour.') }}</div>
                    <input v-model.trim="authForgotEmail" type="email" class="mcast-chat-input mb-1" placeholder="Seu e-mail">
                    <div v-if="authError" class="mcast-chat-error mb-1">{{ authError }}</div>
                    <button type="button" class="mcast-chat-send w-100" :disabled="authBusy" @click="submitForgot">
                        {{ authBusy ? $gettext('Sending...') : $gettext('Send reset link') }}
                    </button>
                    <button type="button" class="mcast-auth-link mt-1" @click="authMode = 'login'; authError = ''">← Voltar para entrar</button>
                </template>
                <template v-else-if="authMode === 'reset'">
                    <div class="mcast-auth-hint mb-1">Crie uma nova senha para sua conta.</div>
                    <input v-model="authResetPassword" type="password" class="mcast-chat-input mb-1" placeholder="Nova senha (mínimo 6)">
                    <input v-model="authResetConfirm" type="password" class="mcast-chat-input mb-1" placeholder="Confirme a nova senha">
                    <div v-if="authError" class="mcast-chat-error mb-1">{{ authError }}</div>
                    <button type="button" class="mcast-chat-send w-100" :disabled="authBusy" @click="submitReset">
                        {{ authBusy ? 'Salvando...' : 'Salvar nova senha' }}
                    </button>
                    <button type="button" class="mcast-auth-link mt-1" @click="authMode = 'login'; authError = ''">← Voltar para entrar</button>
                </template>
            </div>

            <div v-if="showProfileBox && chatAccount" class="mcast-auth-box mb-2">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <div class="mcast-chat-avatar" :style="{ backgroundColor: chatAccount.color || '#3b82f6' }">
                            <img
                                v-if="chatAccount.avatar_url && !brokenAvatars[chatAccount.avatar_url]"
                                :src="chatAccount.avatar_url"
                                :alt="chatAccount.nickname"
                                class="mcast-chat-avatar-img"
                                @error="brokenAvatars[chatAccount.avatar_url] = true"
                            >
                            <span v-else>{{ chatAccount.nickname.slice(0, 2).toUpperCase() }}</span>
                        </div>
                        <span class="small fw-semibold text-truncate">{{ chatAccount.emoji }} {{ chatAccount.nickname }} · {{ chatAccount.level }} ({{ chatAccount.message_count }} msgs)</span>
                    </div>
                    <button type="button" class="mcast-chat-close" @click="showProfileBox = false">✕</button>
                </div>
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <button
                        v-for="c in allowedColors"
                        :key="c"
                        type="button"
                        class="mcast-color-dot"
                        :class="{ active: chatAccount.color === c }"
                        :style="{ backgroundColor: c }"
                        @click="updateAccountProfile(c, null)"
                    />
                </div>
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <button
                        v-for="e in allowedEmojis"
                        :key="e"
                        type="button"
                        class="mcast-emoji-dot"
                        :class="{ active: chatAccount.emoji === e }"
                        @click="updateAccountProfile(null, e)"
                    >{{ e }}</button>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <label class="btn btn-sm btn-outline-light py-0 px-2 mb-0" style="font-size: 0.72rem; cursor: pointer;">
                        📷 {{ avatarBusy ? $gettext('Uploading...') : $gettext('Upload photo') }}
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="d-none" :disabled="avatarBusy" @change="onAvatarFileChange">
                    </label>
                    <button
                        v-if="chatAccount.has_custom_avatar"
                        type="button"
                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                        style="font-size: 0.72rem;"
                        :disabled="avatarBusy"
                        @click="removeAvatar"
                    >
                        Usar Gravatar/iniciais
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" @click="showNameBox = !showNameBox">
                        Alterar nome
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" @click="showPasswordBox = !showPasswordBox">
                        Alterar senha
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" @click="logoutAccount">
                        Sair da conta
                    </button>
                </div>

                <div v-if="showNameBox" class="mt-2">
                    <input v-model="newNickname" type="text" class="mcast-chat-input mb-1" maxlength="30" placeholder="Novo nome visível">
                    <div v-if="nameError" class="mcast-chat-error mb-1">{{ nameError }}</div>
                    <div v-if="nameSuccess" class="mcast-chat-success mb-1">{{ nameSuccess }}</div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" :disabled="nameBusy" @click="changeNickname">
                            {{ nameBusy ? 'Salvando...' : 'Salvar nome' }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" @click="showNameBox = false">
                            Cancelar
                        </button>
                    </div>
                </div>

                <div v-if="showPasswordBox" class="mt-2">
                    <input v-model="passwordCurrent" type="password" class="mcast-chat-input mb-1" autocomplete="current-password" placeholder="Senha atual">
                    <input v-model="passwordNew" type="password" class="mcast-chat-input mb-1" autocomplete="new-password" placeholder="Nova senha (mín. 6 caracteres)">
                    <input v-model="passwordConfirm" type="password" class="mcast-chat-input mb-1" autocomplete="new-password" placeholder="Confirmar nova senha">
                    <div v-if="passwordError" class="mcast-chat-error mb-1">{{ passwordError }}</div>
                    <div v-if="passwordSuccess" class="mcast-chat-success mb-1">{{ passwordSuccess }}</div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-light py-0 px-2" style="font-size: 0.72rem;" :disabled="passwordBusy" @click="changePassword">
                            {{ passwordBusy ? 'Salvando...' : 'Salvar nova senha' }}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" style="font-size: 0.72rem;" @click="showPasswordBox = false">
                            Cancelar
                        </button>
                    </div>
                </div>
            </div>

            <div
                v-if="emailVerifyPending && chatAccount"
                class="mcast-chat-error d-flex align-items-center justify-content-between gap-2 flex-wrap"
                style="background: rgba(245, 158, 11, 0.14); border-color: rgba(245, 158, 11, 0.45); color: #fcd34d;"
            >
                <span>{{ verifyNotice || 'Confirme seu e-mail para liberar o envio de mensagens e reações.' }}</span>
                <button
                    type="button"
                    class="btn btn-sm btn-warning py-0 px-2"
                    style="font-size: 0.72rem;"
                    :disabled="resendingVerify"
                    @click="resendVerificationEmail"
                >
                    {{ resendingVerify ? 'Enviando...' : 'Reenviar confirmação' }}
                </button>
            </div>
            <div v-if="errorMsg" class="mcast-chat-error">{{ errorMsg }}</div>
            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                <template v-if="chatAccount">
                    <button type="button" class="mcast-account-pill" @click="showProfileBox = !showProfileBox">
                        <span>{{ chatAccount.emoji }} {{ chatAccount.nickname }} ✓</span>
                        <span class="opacity-75">🎨</span>
                    </button>
                </template>
                <template v-else>
                    <span class="small opacity-75">Leitura pública · envio exige conta</span>
                </template>
                <span class="mcast-chat-counter">
                    <template v-if="cooldownLeft > 0">Aguarde {{ cooldownLeft }}s</template>
                    <template v-else>{{ draft.length }}/{{ maxMsgLen }}</template>
                </span>
            </div>
            <div v-if="!chatAccount" class="mcast-chat-login-cta">
                <button type="button" class="mcast-chat-login-btn" @click="openAuth()">
                    ✨ {{ $gettext('Sign in or create an account to send messages') }}
                </button>
            </div>
            <div v-if="showEmojiPicker" class="mcast-emoji-picker mb-2">
                <button
                    v-for="em in QUICK_EMOJIS"
                    :key="em"
                    type="button"
                    class="mcast-emoji-btn"
                    @click="insertEmoji(em)"
                >
                    {{ em }}
                </button>
            </div>
            <div class="d-flex gap-2">
                <button
                    type="button"
                    class="mcast-emoji-toggle"
                    :class="{ active: showEmojiPicker }"
                    title="Inserir emoji"
                    @click="showEmojiPicker = !showEmojiPicker"
                >
                    😊
                </button>
                <input
                    v-model="draft"
                    type="text"
                    class="mcast-chat-input"
                    :maxlength="maxMsgLen"
                    placeholder="Escreva no chat ou peça uma música..."
                >
                <button
                    type="submit"
                    class="mcast-chat-send"
                    :disabled="sending || cooldownLeft > 0 || !draft.trim()"
                >
                    {{ sending ? '...' : $gettext('Send') }}
                </button>
            </div>
        </form>
    </div>
</template>


<script setup lang="ts">
import { useTranslate } from "~/vendor/gettext.ts";
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
    watch,
} from "vue";
import { useAxios } from "~/vendor/axios";

export interface ChatReactionInfo {
    count: number;
    reacted: boolean;
}

export interface PublicChatMessage {
    id: number;
    type: "user" | "dj" | "ai_host" | "ai" | "system";
    author: string;
    badge?: string | null;
    color?: string;
    text: string;
    created_at: number;
    audio_url?: string | null;
    verified?: boolean;
    emoji?: string | null;
    level?: string | null;
    avatar_url?: string | null;
    reactions?: Record<string, ChatReactionInfo>;
}

const REACTIONS = ["🔥", "❤️", "👏", "🎵"] as const;
const QUICK_EMOJIS = [
    "😀",
    "😂",
    "😍",
    "🥰",
    "😎",
    "🤩",
    "🔥",
    "❤️",
    "👏",
    "🙌",
    "🎵",
    "🎶",
    "🎸",
    "🎤",
    "🎧",
    "📻",
    "💃",
    "🕺",
    "☕",
    "🍻",
    "🎉",
    "✨",
    "👍",
    "🙏",
] as const;
const showEmojiPicker = ref(false);
const insertEmoji = (em: string) => {
    if (draft.value.length + em.length <= maxMsgLen.value) {
        draft.value += em;
    }
};
const NICK_STORAGE_KEY = "mcast_public_chat_nick";
const TOKEN_STORAGE_KEY = "mcast_public_chat_token";

interface ChatAccount {
    id: string;
    nickname: string;
    color: string;
    emoji: string;
    message_count: number;
    level: string;
    verified: boolean;
    has_custom_avatar?: boolean;
    avatar_url?: string | null;
}

const { $gettext } = useTranslate();

const props = defineProps<{
    variant: "drawer" | "fixed" | "sheet" | "inline";
    stationName: string;
    apiUrl: string;
    listenerCount?: number;
    isOpen: boolean;
}>();

const emit = defineEmits<{
    close: [];
    unread: [count: number];
}>();

const { axiosSilent: axios } = useAxios();
const $feed = useTemplateRef("$feed");

const loading = ref(true);
const sending = ref(false);
const chatOpen = ref(true);
const reopensAt = ref("");
const reopensAtIso = ref("");

const reopensAtLabel = computed((): string => {
    if (reopensAtIso.value) {
        const parsed = new Date(reopensAtIso.value);
        if (!Number.isNaN(parsed.getTime())) {
            return parsed.toLocaleTimeString([], {
                hour: "2-digit",
                minute: "2-digit",
            });
        }
    }

    return reopensAt.value;
});
const isMuted = ref(false);
const slowmodeSeconds = ref(5);
const cooldownLeft = ref(0);
const serverOnline = ref(1);
const pinned = ref<{ text: string; author?: string } | null>(null);
const messages = ref<PublicChatMessage[]>([]);
const nickname = ref(
    (typeof window !== "undefined"
        ? window.localStorage.getItem(NICK_STORAGE_KEY)
        : null) || "",
);
const draft = ref("");
const errorMsg = ref("");
const emailVerifyPending = ref(false);
const resendingVerify = ref(false);
const verifyNotice = ref("");
const unreadCount = ref(0);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let cooldownTimer: ReturnType<typeof setInterval> | null = null;
let initialLoaded = false;

const displayOnline = computed(() =>
    Math.max(props.listenerCount ?? 0, serverOnline.value, 1),
);

watch(nickname, (val) => {
    if (typeof window !== "undefined") {
        window.localStorage.setItem(NICK_STORAGE_KEY, val);
    }
});

const scrollToBottom = async () => {
    await nextTick();
    if ($feed.value) {
        $feed.value.scrollTop = $feed.value.scrollHeight;
    }
};

watch(
    () => props.isOpen,
    (open) => {
        if (open) {
            unreadCount.value = 0;
            emit("unread", 0);
            void scrollToBottom();
        }
    },
);

const formatTime = (ts: number) => {
    if (!ts) return "";
    const d = new Date(ts * 1000);
    return `${String(d.getHours()).padStart(2, "0")}:${String(d.getMinutes()).padStart(2, "0")}`;
};

const fetchChat = async () => {
    if (!props.apiUrl) return;
    const lastId =
        messages.value.length > 0
            ? messages.value[messages.value.length - 1].id
            : 0;
    try {
        const params: Record<string, any> = { _t: Date.now() };
        if (lastId > 0) params.since_id = lastId;
        const { data } = await axios.get(props.apiUrl, {
            params,
            headers: { "Cache-Control": "no-cache" },
        });
        if (!data?.enabled) return;
        chatOpen.value = Boolean(data.open);
        reopensAt.value = data.reopens_at || "";
        reopensAtIso.value = data.reopens_at_iso || "";
        isMuted.value = Boolean(data.muted);
        slowmodeSeconds.value = Number(data.slowmode_seconds ?? 5);
        serverOnline.value = Number(data.online_count ?? 1);
        if (
            typeof data.account_button_label === "string" &&
            data.account_button_label.trim()
        ) {
            accountButtonLabel.value = data.account_button_label.trim();
        }
        pinned.value = data.pinned ?? null;

        const incoming: PublicChatMessage[] = Array.isArray(data.messages)
            ? data.messages
            : [];
        if (Array.isArray(data.active_ids)) {
            const activeSet = new Set<number>(
                data.active_ids.map((id: any) => Number(id)),
            );
            messages.value = messages.value.filter((m) => activeSet.has(m.id));
        }
        if (lastId === 0) {
            messages.value = incoming;
            initialLoaded = true;
            if (props.isOpen) void scrollToBottom();
        } else if (incoming.length > 0) {
            const seen = new Set(messages.value.map((m) => m.id));
            let added = 0;
            for (const m of incoming) {
                if (!seen.has(m.id)) {
                    messages.value.push(m);
                    added++;
                }
            }
            if (messages.value.length > 200) {
                messages.value = messages.value.slice(-200);
            }
            if (added > 0) {
                if (props.isOpen) {
                    void scrollToBottom();
                } else if (initialLoaded) {
                    unreadCount.value += added;
                    emit("unread", unreadCount.value);
                }
            }
        }
    } catch {
        // Keep polling quietly
    } finally {
        loading.value = false;
    }
};

const startCooldown = (secs: number) => {
    cooldownLeft.value = Math.max(0, Math.round(secs));
    if (cooldownTimer) clearInterval(cooldownTimer);
    if (cooldownLeft.value <= 0) return;
    cooldownTimer = setInterval(() => {
        if (cooldownLeft.value <= 1) {
            cooldownLeft.value = 0;
            if (cooldownTimer) clearInterval(cooldownTimer);
        } else {
            cooldownLeft.value -= 1;
        }
    }, 1000);
};

const openAuth = () => {
    authError.value = "";
    authMode.value = "login";
    showAuthBox.value = true;
};

const sendMessage = async () => {
    const cleanText = draft.value.trim();
    if (!cleanText || sending.value) return;
    if (!chatAccount.value) {
        openAuth();
        return;
    }
    const cleanNick = chatAccount.value.nickname;

    errorMsg.value = "";
    sending.value = true;
    try {
        const headers: Record<string, string> = {};
        if (chatToken.value) {
            headers["X-Chat-Token"] = chatToken.value;
        }
        const { data } = await axios.post(
            props.apiUrl,
            {
                author: cleanNick,
                text: cleanText,
            },
            { headers },
        );
        if (data?.hidden) {
            draft.value = "";
            // The station posts only the emoji; poll quickly to surface it.
            setTimeout(() => void fetchChat(), 600);
            return;
        }
        if (data?.message) {
            const seen = new Set(messages.value.map((m) => m.id));
            if (!seen.has(data.message.id)) {
                messages.value.push(data.message);
            }
            draft.value = "";
            if (slowmodeSeconds.value > 0) {
                startCooldown(slowmodeSeconds.value);
            }
            void scrollToBottom();
            // Trigger quick follow-up poll so AI host reply appears promptly.
            setTimeout(() => void fetchChat(), 2200);
        }
    } catch (err: any) {
        const resp = err?.response?.data;
        if (resp?.code === "account_required") {
            openAuth();
        }
        if (resp?.code === "email_not_verified") {
            emailVerifyPending.value = true;
            verifyNotice.value =
                resp?.error ||
                "Confirme seu e-mail para liberar o envio de mensagens e reações.";
        }
        errorMsg.value = resp?.error || "Não foi possível enviar sua mensagem.";
        if (resp?.retry_after) {
            startCooldown(Number(resp.retry_after));
        }
    } finally {
        sending.value = false;
    }
};

const react = async (messageId: number, emoji: string) => {
    if (!chatAccount.value) {
        openAuth();
        return;
    }
    try {
        const { data } = await axios.post(
            `${props.apiUrl}/${messageId}/react`,
            { emoji },
            { headers: { "X-Chat-Token": chatToken.value } },
        );
        if (data?.message) {
            const idx = messages.value.findIndex((m) => m.id === messageId);
            if (idx >= 0) {
                messages.value[idx] = data.message;
            }
        }
    } catch (err: any) {
        if (err?.response?.status === 401) {
            openAuth();
        }
        const resp = err?.response?.data;
        if (resp?.code === "email_not_verified") {
            emailVerifyPending.value = true;
            verifyNotice.value =
                resp?.error ||
                "Confirme seu e-mail para liberar o envio de mensagens e reações.";
            errorMsg.value = verifyNotice.value;
        }
    }
};

const resendVerificationEmail = async () => {
    if (resendingVerify.value || !props.apiUrl || !chatToken.value) return;
    resendingVerify.value = true;
    errorMsg.value = "";
    try {
        const { data } = await axios.post(
            `${props.apiUrl}/auth/resend-verification`,
            {},
            { headers: { "X-Chat-Token": chatToken.value } },
        );
        verifyNotice.value =
            data?.message || "Novo e-mail de confirmação enviado.";
    } catch (err: any) {
        errorMsg.value =
            err?.response?.data?.error ||
            "Não foi possível reenviar o e-mail de confirmação.";
    } finally {
        resendingVerify.value = false;
    }
};

const chatToken = ref<string>(
    typeof window !== "undefined"
        ? window.localStorage.getItem(TOKEN_STORAGE_KEY) || ""
        : "",
);
const chatAccount = ref<ChatAccount | null>(null);
const showAuthBox = ref(false);
const showProfileBox = ref(false);
const showNameBox = ref(false);
const newNickname = ref("");
const nameBusy = ref(false);
const nameError = ref("");
const nameSuccess = ref("");
const showPasswordBox = ref(false);
const passwordCurrent = ref("");
const passwordNew = ref("");
const passwordConfirm = ref("");
const passwordBusy = ref(false);
const passwordError = ref("");
const passwordSuccess = ref("");
const authMode = ref<"login" | "register" | "forgot" | "reset">("login");
const authEmail = ref("");
const authForgotEmail = ref("");
const authResetToken = ref("");
const authResetPassword = ref("");
const authResetConfirm = ref("");
const authPassword = ref("");
const authPasswordConfirm = ref("");
const authNickname = ref("");
const authError = ref("");
const authBusy = ref(false);
const avatarBusy = ref(false);
const accountButtonLabel = ref("Acessar Conta");
const brokenAvatars = ref<Record<string, boolean>>({});
const allowedColors = ref<string[]>([
    "#ff5a1f",
    "#3b82f6",
    "#10b981",
    "#ec4899",
    "#8b5cf6",
    "#f59e0b",
    "#06b6d4",
    "#ef4444",
]);
const allowedEmojis = ref<string[]>([
    "🎧",
    "🎸",
    "🎤",
    "🔥",
    "⭐",
    "🎵",
    "📻",
    "💃",
    "🕶️",
    "🚀",
    "❤️",
    "👑",
]);
const maxMsgLen = computed(() => (chatAccount.value ? 300 : 220));

const loadChatAccount = async () => {
    if (!props.apiUrl || !chatToken.value) return;
    try {
        const { data } = await axios.get(`${props.apiUrl}/auth/me`, {
            headers: { "X-Chat-Token": chatToken.value },
        });
        if (data?.user) {
            chatAccount.value = data.user;
            if (Array.isArray(data.colors)) allowedColors.value = data.colors;
            if (Array.isArray(data.emojis)) allowedEmojis.value = data.emojis;
        } else {
            chatToken.value = "";
            if (typeof window !== "undefined")
                window.localStorage.removeItem(TOKEN_STORAGE_KEY);
        }
    } catch {
        // Silent fail
    }
};

const submitAuth = async () => {
    if (authBusy.value || !props.apiUrl) return;
    authError.value = "";
    if (
        authMode.value === "register" &&
        authPassword.value !== authPasswordConfirm.value
    ) {
        authError.value = "As senhas não conferem.";
        return;
    }
    authBusy.value = true;
    try {
        const endpoint =
            authMode.value === "register"
                ? `${props.apiUrl}/auth/register`
                : `${props.apiUrl}/auth/login`;
        const payload =
            authMode.value === "register"
                ? {
                      email: authEmail.value,
                      password: authPassword.value,
                      nickname: authNickname.value,
                  }
                : { email: authEmail.value, password: authPassword.value };
        const { data } = await axios.post(endpoint, payload);
        if (data?.token && data?.user) {
            chatToken.value = data.token;
            chatAccount.value = data.user;
            if (Array.isArray(data.colors)) allowedColors.value = data.colors;
            if (Array.isArray(data.emojis)) allowedEmojis.value = data.emojis;
            if (typeof window !== "undefined")
                window.localStorage.setItem(TOKEN_STORAGE_KEY, data.token);
            showAuthBox.value = false;
            authPassword.value = "";
            if (data?.email_verification_required || data?.user?.email_verified === false) {
                emailVerifyPending.value = true;
                verifyNotice.value =
                    "Confirme o link enviado ao seu e-mail para liberar o envio de mensagens e reações.";
            } else {
                emailVerifyPending.value = false;
                verifyNotice.value = "";
            }
        }
    } catch (err: any) {
        authError.value =
            err?.response?.data?.error || "Não foi possível autenticar.";
    } finally {
        authBusy.value = false;
    }
};

const submitForgot = async () => {
    if (authBusy.value || !props.apiUrl) return;
    authError.value = "";
    authBusy.value = true;
    try {
        const { data } = await axios.post(`${props.apiUrl}/auth/forgot`, {
            email: authForgotEmail.value,
        });
        authError.value = "";
        authMode.value = "login";
        authError.value = data?.message || "Se o e-mail estiver cadastrado, enviaremos o link.";
    } catch (err: any) {
        authError.value =
            err?.response?.data?.error || "Não foi possível enviar o link.";
    } finally {
        authBusy.value = false;
    }
};

const submitReset = async () => {
    if (authBusy.value || !props.apiUrl) return;
    authError.value = "";
    if (authResetPassword.value.length < 6) {
        authError.value = "A senha precisa ter pelo menos 6 caracteres.";
        return;
    }
    if (authResetPassword.value !== authResetConfirm.value) {
        authError.value = "As senhas não conferem.";
        return;
    }
    authBusy.value = true;
    try {
        const { data } = await axios.post(`${props.apiUrl}/auth/reset`, {
            token: authResetToken.value,
            password: authResetPassword.value,
        });
        authMode.value = "login";
        authError.value = "";
        authPassword.value = "";
        if (typeof window !== "undefined" && window.history?.replaceState) {
            window.history.replaceState({}, "", window.location.pathname);
        }
        authError.value = data?.message || "Senha alterada. Entre com a nova senha.";
    } catch (err: any) {
        authError.value =
            err?.response?.data?.error || "Link expirado ou inválido.";
    } finally {
        authBusy.value = false;
    }
};

const updateAccountProfile = async (
    color: string | null,
    emoji: string | null,
) => {
    if (!chatToken.value || !props.apiUrl) return;
    try {
        const { data } = await axios.put(
            `${props.apiUrl}/auth/profile`,
            { ...(color ? { color } : {}), ...(emoji ? { emoji } : {}) },
            { headers: { "X-Chat-Token": chatToken.value } },
        );
        if (data?.user) {
            chatAccount.value = data.user;
        }
    } catch {
        // Ignore
    }
};

const changeNickname = async () => {
    if (nameBusy.value || !props.apiUrl) return;

    nameError.value = "";
    nameSuccess.value = "";

    if (newNickname.value.trim().length < 2) {
        nameError.value = "O nome precisa ter pelo menos 2 caracteres.";
        return;
    }

    nameBusy.value = true;
    try {
        const { data } = await axios.post(
            `${props.apiUrl}/auth/nickname`,
            { nickname: newNickname.value.trim() },
            { headers: { "X-Chat-Token": chatToken.value } },
        );

        if (data?.user) {
            chatAccount.value = data.user;
        }
        nameSuccess.value = "Nome alterado com sucesso.";
        newNickname.value = "";
        showNameBox.value = false;
    } catch (err: any) {
        nameError.value =
            err?.response?.data?.error || "Não foi possível alterar o nome.";
    } finally {
        nameBusy.value = false;
    }
};

const changePassword = async () => {
    if (passwordBusy.value || !props.apiUrl) return;

    passwordError.value = "";
    passwordSuccess.value = "";

    if (passwordNew.value.length < 6) {
        passwordError.value =
            "A nova senha precisa ter pelo menos 6 caracteres.";
        return;
    }

    if (passwordNew.value !== passwordConfirm.value) {
        passwordError.value = "As senhas não conferem.";
        return;
    }

    passwordBusy.value = true;
    try {
        await axios.post(
            `${props.apiUrl}/auth/password`,
            {
                current_password: passwordCurrent.value,
                new_password: passwordNew.value,
            },
            { headers: { "X-Chat-Token": chatToken.value } },
        );

        passwordSuccess.value = "Senha alterada com sucesso.";
        passwordCurrent.value = "";
        passwordNew.value = "";
        passwordConfirm.value = "";
    } catch (err: any) {
        passwordError.value =
            err?.response?.data?.error || "Não foi possível alterar a senha.";
    } finally {
        passwordBusy.value = false;
    }
};

const logoutAccount = () => {
    const token = chatToken.value;
    chatAccount.value = null;
    chatToken.value = "";
    showProfileBox.value = false;
    if (typeof window !== "undefined")
        window.localStorage.removeItem(TOKEN_STORAGE_KEY);
    if (token && props.apiUrl) {
        axios
            .post(
                `${props.apiUrl}/auth/logout`,
                {},
                { headers: { "X-Chat-Token": token } },
            )
            .catch(() => {
                // Local logout already happened; server revocation is best-effort.
            });
    }
};

const onAvatarFileChange = async (ev: Event) => {
    const input = ev.target as HTMLInputElement | null;
    const file = input?.files?.[0];
    if (!file || !chatToken.value || !props.apiUrl) return;
    if (file.size > 2 * 1024 * 1024) {
        errorMsg.value = "A foto deve ter no máximo 2 MB.";
        return;
    }
    avatarBusy.value = true;
    try {
        const dataUrl = await new Promise<string>((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(String(reader.result || ""));
            reader.onerror = () => reject(new Error("read_error"));
            reader.readAsDataURL(file);
        });
        const { data } = await axios.post(
            `${props.apiUrl}/auth/avatar`,
            { image_data: dataUrl },
            { headers: { "X-Chat-Token": chatToken.value } },
        );
        if (data?.user) {
            chatAccount.value = data.user;
            brokenAvatars.value = {};
        }
    } catch (err: any) {
        errorMsg.value =
            err?.response?.data?.error || "Não foi possível enviar a foto.";
    } finally {
        avatarBusy.value = false;
        if (input) input.value = "";
    }
};

const removeAvatar = async () => {
    if (!chatToken.value || !props.apiUrl) return;
    avatarBusy.value = true;
    try {
        const { data } = await axios.delete(`${props.apiUrl}/auth/avatar`, {
            headers: { "X-Chat-Token": chatToken.value },
        });
        if (data?.user) {
            chatAccount.value = data.user;
        }
    } finally {
        avatarBusy.value = false;
    }
};

const onVisibilityChange = () => {
    if (
        typeof document !== "undefined" &&
        document.visibilityState === "visible"
    ) {
        void fetchChat();
    }
};

onMounted(() => {
    if (typeof document !== "undefined") {
        document.addEventListener("visibilitychange", onVisibilityChange);
    }
    const resetToken = new URLSearchParams(window.location.search).get("reset_token");
    if (resetToken) {
        authResetToken.value = resetToken;
        authMode.value = "reset";
        showAuthBox.value = true;
    }
    void loadChatAccount();
    void fetchChat();
    pollTimer = setInterval(() => void fetchChat(), 3500);
});

onBeforeUnmount(() => {
    if (typeof document !== "undefined") {
        document.removeEventListener("visibilitychange", onVisibilityChange);
    }
    if (pollTimer) clearInterval(pollTimer);
    if (cooldownTimer) clearInterval(cooldownTimer);
});
</script>

<style scoped>
.mcast-live-chat {
    display: flex;
    flex-direction: column;
    background: rgba(15, 23, 42, 0.88);
    backdrop-filter: blur(18px);
    border: 1px solid rgba(148, 163, 184, 0.16);
    border-radius: 22px;
    color: #f8fafc;
    overflow: hidden;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
}
.mcast-live-chat.is-drawer,
.mcast-live-chat.is-fixed {
    width: 420px;
    flex: 0 0 420px;
    height: min(78vh, 640px);
    min-height: 540px;
}
.mcast-live-chat.is-inline {
    width: 100%;
    height: 440px;
    margin-top: 12px;
}
.mcast-live-chat.is-sheet {
    width: 100%;
    height: 85dvh;
    max-height: 680px;
    border-radius: 22px 22px 0 0;
    overscroll-behavior: contain;
    touch-action: pan-y;
}
.mcast-chat-head {
    padding: 12px 14px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.16);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.mcast-chat-title { font-size: 0.92rem; white-space: nowrap; }
.mcast-chat-online {
    font-size: 0.68rem;
    font-weight: 700;
    color: #34d399;
    background: rgba(16, 185, 129, 0.16);
    border: 1px solid rgba(52, 211, 153, 0.3);
    border-radius: 999px;
    padding: 2px 8px;
    white-space: nowrap;
}
.mcast-chat-close {
    width: 28px;
    height: 28px;
    border-radius: 999px;
    border: 1px solid rgba(148, 163, 184, 0.25);
    background: rgba(148, 163, 184, 0.14);
    color: #f8fafc;
    cursor: pointer;
}

.mcast-chat-pin {
    padding: 8px 12px;
    font-size: 0.78rem;
    background: rgba(255, 90, 31, 0.14);
    border-bottom: 1px solid rgba(255, 90, 31, 0.25);
    color: #fed7aa;
    line-height: 1.35;
}
.mcast-chat-feed {
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
    overscroll-behavior: contain;
    touch-action: pan-y;
    padding: 12px;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.mcast-chat-empty {
    margin: auto;
    text-align: center;
    font-size: 0.82rem;
    color: #94a3b8;
    padding: 16px;
}
.mcast-chat-row {
    display: flex;
    align-items: flex-start;
    gap: 8px;
}
.mcast-chat-row.is-dj,
.mcast-chat-row.is-ai {
    background: rgba(255, 90, 31, 0.12);
    border: 1px solid rgba(255, 90, 31, 0.28);
    border-radius: 12px;
    padding: 8px 10px;
}
.mcast-chat-row.is-sys {
    background: rgba(30, 41, 59, 0.5);
    border: 1px dashed rgba(148, 163, 184, 0.25);
    border-radius: 10px;
    padding: 6px 10px;
    font-size: 0.76rem;
    color: #cbd5e1;
}
.mcast-chat-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 0.7rem;
    font-weight: 800;
    color: #ffffff;
    flex-shrink: 0;
}
.mcast-chat-meta {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    margin-bottom: 2px;
}
.mcast-chat-author { font-size: 0.78rem; font-weight: 700; }
.mcast-chat-badge {
    font-size: 0.64rem;
    font-weight: 800;
    background: #ff5a1f;
    color: #ffffff;
    padding: 1px 6px;
    border-radius: 999px;
}
.mcast-chat-badge.is-ai { background: #ea580c; }
.mcast-chat-time { font-size: 0.68rem; color: #94a3b8; }
.mcast-chat-text { font-size: 0.82rem; line-height: 1.38; color: #e2e8f0; word-break: break-word; }
.mcast-chat-reactions {
    display: flex;
    flex-wrap: wrap;
    gap: 4px;
    margin-top: 5px;
}
.mcast-react-chip {
    border: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(2, 6, 23, 0.45);
    color: #cbd5e1;
    border-radius: 999px;
    padding: 1px 6px;
    font-size: 0.7rem;
    display: inline-flex;
    align-items: center;
    gap: 3px;
    cursor: pointer;
    opacity: 0.65;
    transition: opacity 0.15s ease, border-color 0.15s ease;
}
.mcast-react-chip:hover,
.mcast-react-chip.has-count,
.mcast-react-chip.is-active { opacity: 1; }
.mcast-react-chip.is-active {
    border-color: rgba(255, 90, 31, 0.7);
    background: rgba(255, 90, 31, 0.22);
    color: #ffffff;
}
.mcast-react-num { font-size: 0.68rem; font-weight: 700; }
.mcast-chat-closed {
    padding: 12px;
    border-top: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(2, 6, 23, 0.55);
    text-align: center;
    font-size: 0.8rem;
    color: #cbd5e1;
}
.mcast-chat-login-cta {
    margin-bottom: 8px;
}
.mcast-chat-login-btn {
    width: 100%;
    border: 1px solid rgba(249, 115, 22, 0.55);
    background: rgba(249, 115, 22, 0.16);
    color: #ffedd5;
    border-radius: 10px;
    padding: 8px 10px;
    font-size: 0.8rem;
    font-weight: 700;
    cursor: pointer;
}
.mcast-chat-login-btn:hover {
    background: rgba(249, 115, 22, 0.28);
}
[data-bs-theme="light"] .mcast-chat-login-btn {
    color: #9a3412;
    background: #ffedd5;
    border-color: #ea580c;
}
[data-bs-theme="light"] .mcast-chat-login-btn:hover {
    background: #fed7aa;
}
[data-color-mode="light"] .mcast-chat-login-btn {
    color: #9a3412;
    background: #ffedd5;
    border-color: #ea580c;
}
.mcast-chat-compose {
    padding: 10px 12px 12px;
    border-top: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(2, 6, 23, 0.5);
}
.mcast-chat-error {
    font-size: 0.74rem;
    color: #fca5a5;
    background: rgba(239, 68, 68, 0.16);
    border: 1px solid rgba(239, 68, 68, 0.35);
    padding: 6px 8px;
    border-radius: 8px;
    margin-bottom: 6px;
}
.mcast-chat-success {
    font-size: 0.74rem;
    color: #86efac;
    background: rgba(34, 197, 94, 0.14);
    border: 1px solid rgba(34, 197, 94, 0.3);
    padding: 6px 8px;
    border-radius: 8px;
    margin-bottom: 6px;
}
.mcast-chat-nick,
.mcast-chat-input {
    background: rgba(15, 23, 42, 0.92);
    border: 1px solid rgba(148, 163, 184, 0.22);
    color: #f8fafc;
    border-radius: 9px;
    padding: 6px 9px;
    font-size: 16px;
    min-width: 0;
}
.mcast-chat-nick { width: 135px; }
.mcast-chat-input { flex: 1 1 auto; }
.mcast-chat-counter { font-size: 0.7rem; color: #94a3b8; white-space: nowrap; }
.mcast-chat-send {
    border: 0;
    background: #ff5a1f;
    color: #ffffff;
    border-radius: 9px;
    padding: 7px 14px;
    font-weight: 700;
    font-size: 0.82rem;
    cursor: pointer;
    flex-shrink: 0;
}
.mcast-chat-send:disabled { opacity: 0.55; cursor: not-allowed; }
.mcast-chat-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    border-radius: 999px;
    display: block;
}
.mcast-chat-audio {
    display: block;
    width: 100%;
    max-width: 260px;
    height: 32px;
    margin-top: 0.3rem;
    border-radius: 999px;
}
.mcast-chat-badge.is-verified {
    background: rgba(16, 185, 129, 0.22);
    color: #34d399;
    border: 1px solid rgba(16, 185, 129, 0.45);
}
.mcast-account-link, .mcast-account-pill {
    border: 1px solid rgba(255, 255, 255, 0.2);
    background: rgba(255, 255, 255, 0.08);
    color: #fff;
    border-radius: 999px;
    padding: 0.16rem 0.55rem;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
}
.mcast-auth-box {
    background: rgba(15, 23, 42, 0.92);
    border: 1px solid rgba(255, 255, 255, 0.14);
    border-radius: 10px;
    padding: 0.55rem;
}
.mcast-auth-tab {
    background: transparent;
    border: 1px solid transparent;
    border-radius: 999px;
    color: rgba(255, 255, 255, 0.65);
    font-size: 0.78rem;
    font-weight: 700;
    padding: 0.35rem 0.75rem;
    cursor: pointer;
}
.mcast-auth-tab.active {
    color: #fff;
    background: var(--mc-primary, #f97316);
    border-color: var(--mc-primary, #f97316);
}
.mcast-auth-link {
    background: transparent;
    border: 0;
    color: #fdba74;
    font-size: 0.76rem;
    font-weight: 700;
    text-align: center;
    cursor: pointer;
}
.mcast-auth-hint {
    color: rgba(255, 255, 255, 0.68);
    font-size: 0.74rem;
    line-height: 1.4;
}
.mcast-color-dot {
    width: 20px;
    height: 20px;
    border-radius: 999px;
    border: 2px solid transparent;
    cursor: pointer;
}
.mcast-color-dot.active {
    border-color: #fff;
    transform: scale(1.1);
}
.mcast-emoji-dot {
    background: rgba(255, 255, 255, 0.08);
    border: 1px solid transparent;
    border-radius: 6px;
    padding: 0.1rem 0.3rem;
    cursor: pointer;
    font-size: 0.85rem;
}
.mcast-emoji-dot.active {
    border-color: var(--mc-primary, #f97316);
    background: rgba(249, 115, 22, 0.2);
}
.mcast-emoji-toggle {
    border: 1px solid rgba(255, 255, 255, 0.16);
    background: rgba(255, 255, 255, 0.06);
    color: #fff;
    border-radius: 10px;
    padding: 0 0.55rem;
    font-size: 1rem;
    cursor: pointer;
    flex-shrink: 0;
}
.mcast-emoji-toggle.active {
    border-color: var(--mc-primary, #f97316);
    background: rgba(249, 115, 22, 0.2);
}
.mcast-emoji-picker {
    display: flex;
    flex-wrap: wrap;
    gap: 0.25rem;
    padding: 0.45rem;
    border-radius: 10px;
    background: rgba(15, 23, 42, 0.94);
    border: 1px solid rgba(255, 255, 255, 0.14);
}
.mcast-emoji-btn {
    border: 0;
    background: transparent;
    font-size: 1.05rem;
    padding: 0.15rem 0.28rem;
    border-radius: 6px;
    cursor: pointer;
}
.mcast-emoji-btn:hover {
    background: rgba(255, 255, 255, 0.12);
}
</style>
