<template>
    <div class="mcast-req-browser">
        <div v-if="pausedReason" class="text-center py-5 px-3">
            <div class="mb-2" style="font-size: 2rem;">🎧</div>
            <div class="fw-semibold text-light mb-1">{{ pausedReason }}</div>
            <div class="small text-body-secondary">
                {{ $gettext('Os pedidos voltam automaticamente quando o próximo bloco entrar no ar.') }}
            </div>
        </div>

        <template v-else>
        <div class="mcast-req-search-wrap mb-3">
            <span class="mcast-req-search-icon">🔍</span>
            <input
                v-model="searchQuery"
                type="search"
                class="form-control mcast-req-search"
                :placeholder="$gettext('Buscar música ou artista...')"
                @input="onSearchInput"
            >
            <button
                v-if="searchQuery"
                type="button"
                class="mcast-req-clear"
                :aria-label="$gettext('Limpar busca')"
                @click="clearSearch"
            >
                ✕
            </button>
        </div>

        <div v-if="desktopMode === 'az'" class="mcast-req-az-bar d-none d-md-flex flex-wrap gap-1 mb-3">
            <button
                type="button"
                class="mcast-req-az-btn"
                :class="{ active: activeLetter === '' }"
                @click="selectLetter('')"
            >
                {{ $gettext('Todas') }}
            </button>
            <button
                v-for="letter in azLetters"
                :key="letter"
                type="button"
                class="mcast-req-az-btn"
                :class="{ active: activeLetter === letter }"
                @click="selectLetter(letter)"
            >
                {{ letter }}
            </button>
        </div>

        <div v-if="!searchQuery.trim() && layoutMode === 'sheet'" class="mb-3">
            <button
                type="button"
                class="w-100 mcast-req-surprise-btn"
                :disabled="loading || rows.length === 0"
                @click="surpriseMe"
            >
                🎲 {{ $gettext('Me surpreenda — sortear uma música agora') }}
            </button>
        </div>

        <div v-if="!searchQuery.trim() && layoutMode === 'minimal'" class="d-flex align-items-center justify-content-between gap-2 mb-2">
            <button
                type="button"
                class="btn btn-sm mcast-req-chip-surprise"
                :disabled="loading || rows.length === 0"
                @click="surpriseMe"
            >
                🎲 {{ $gettext('Surpresa') }}
            </button>
            <span class="small text-body-secondary" style="font-size: 0.78rem;">
                {{ $gettext('Toque na música para pedir') }}
            </span>
        </div>

        <div v-if="!searchQuery.trim() && layoutMode === 'sheet'" class="d-flex align-items-center justify-content-between mb-2">
            <span class="small fw-semibold text-light opacity-75">{{ $gettext('Sugestões pra você') }}</span>
            <button
                type="button"
                class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold"
                style="color: var(--mc-primary, #f97316); font-size: 0.8rem;"
                :disabled="loading"
                @click="loadRandomSuggestions"
            >
                ↻ {{ $gettext('Outras sugestões') }}
            </button>
        </div>

        <div v-if="loading && displayRows.length === 0" class="text-center py-5 text-body-secondary small">
            <div class="spinner-border spinner-border-sm text-primary me-2" role="status" />
            {{ $gettext('Carregando músicas...') }}
        </div>

        <div v-else-if="displayRows.length === 0" class="text-center py-4 text-body-secondary small">
            <div class="mb-2">{{ $gettext('Nenhuma música encontrada no acervo.') }}</div>
            <button
                v-if="!showSuggestForm"
                type="button"
                class="btn btn-sm btn-outline-warning"
                @click="openSuggestForm"
            >
                💡 {{ $gettext('Não encontrou sua música? Peça a inclusão!') }}
            </button>
        </div>

        <div v-if="showSuggestForm" class="p-3 rounded-3 border mb-3" style="background: rgba(255,255,255,0.04);">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-semibold small">💡 {{ $gettext('Sugerir música para o acervo da rádio') }}</span>
                <button type="button" class="btn-close btn-close-white btn-sm" @click="showSuggestForm = false" />
            </div>
            <div v-if="suggestSent" class="alert alert-success py-2 small mb-0">
                ✓ {{ $gettext('Sugestão enviada! Nossa equipe vai avaliar para incluir na programação.') }}
            </div>
            <form v-else class="d-flex flex-column gap-2" @submit.prevent="submitSuggestion">
                <div class="row g-2">
                    <div class="col-12 col-sm-6">
                        <input
                            v-model.trim="suggestArtist"
                            type="text"
                            class="form-control form-control-sm"
                            maxlength="120"
                            :placeholder="$gettext('Artista / Banda *')"
                            required
                        >
                    </div>
                    <div class="col-12 col-sm-6">
                        <input
                            v-model.trim="suggestTitle"
                            type="text"
                            class="form-control form-control-sm"
                            maxlength="140"
                            :placeholder="$gettext('Nome da música *')"
                            required
                        >
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-12 col-sm-5">
                        <input
                            v-model.trim="suggestName"
                            type="text"
                            class="form-control form-control-sm"
                            maxlength="60"
                            :placeholder="$gettext('Seu nome (opcional)')"
                        >
                    </div>
                    <div class="col-12 col-sm-7">
                        <input
                            v-model.trim="suggestNote"
                            type="text"
                            class="form-control form-control-sm"
                            maxlength="240"
                            :placeholder="$gettext('Versão, álbum ou recado (opcional)')"
                        >
                    </div>
                </div>
                <div v-if="suggestError" class="small text-danger">{{ suggestError }}</div>
                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="showSuggestForm = false">
                        {{ $gettext('Cancelar') }}
                    </button>
                    <button type="submit" class="btn btn-sm btn-warning fw-semibold" :disabled="suggestBusy">
                        {{ suggestBusy ? $gettext('Enviando...') : $gettext('Enviar sugestão') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- 1C: Minimalist direct-tap list -->
        <div v-else-if="layoutMode === 'minimal'" class="mcast-req-minimal-list">
            <button
                v-for="item in displayRows"
                :key="item.request_id || item.request_url"
                type="button"
                class="mcast-req-minimal-row"
                @click="openRequestForm(item)"
            >
                <album-art
                    v-if="showAlbumArt"
                    :src="item.song.art || ''"
                    :width="42"
                    class="flex-shrink-0 rounded-3 overflow-hidden"
                />
                <div class="flex-grow-1 min-w-0 text-start">
                    <div class="fw-semibold text-truncate mcast-req-title">{{ item.song.title }}</div>
                    <div class="small text-truncate mcast-req-artist">{{ item.song.artist }}</div>
                </div>
                <span class="mcast-req-plus flex-shrink-0">+</span>
            </button>
        </div>

        <!-- 1A: Zero-scroll card suggestions / search results -->
        <div v-else class="mcast-req-list">
            <div
                v-for="item in displayRows"
                :key="item.request_id || item.request_url"
                class="mcast-req-row"
            >
                <album-art
                    v-if="showAlbumArt"
                    :src="item.song.art || ''"
                    :width="46"
                    class="flex-shrink-0 rounded-3 overflow-hidden"
                />
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-semibold text-truncate mcast-req-title">{{ item.song.title }}</div>
                    <div class="small text-truncate mcast-req-artist">{{ item.song.artist }}</div>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-primary rounded-pill px-3 fw-semibold flex-shrink-0"
                    @click="openRequestForm(item)"
                >
                    {{ $gettext('Pedir') }}
                </button>
            </div>
        </div>

        <div v-if="searchQuery.trim() && totalPages > 1" class="d-flex align-items-center justify-content-between gap-2 mt-3 pt-2 border-top border-secondary border-opacity-25 small">
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary rounded-pill px-3"
                :disabled="currentPage <= 1 || loading"
                @click="goToPage(currentPage - 1)"
            >
                ‹ {{ $gettext('Anterior') }}
            </button>
            <span class="text-body-secondary">
                {{ currentPage }} / {{ totalPages }}
            </span>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary rounded-pill px-3"
                :disabled="currentPage >= totalPages || loading"
                @click="goToPage(currentPage + 1)"
            >
                {{ $gettext('Próxima') }} ›
            </button>
        </div>
        </template>
    </div>

    <modal
        id="request_surprise_modal"
        ref="$surpriseModal"
        size="sm"
        :title="$gettext('Me surpreenda')"
        hide-footer
    >
        <div v-if="surprisePreview" class="text-center py-2">
            <album-art
                v-if="showAlbumArt"
                :src="surprisePreview.song.art || ''"
                :width="140"
                class="mx-auto rounded-4 overflow-hidden mb-3"
            />
            <h5 class="fw-bold mb-1">{{ surprisePreview.song.title }}</h5>
            <div class="text-body-secondary small mb-3">{{ surprisePreview.song.artist }}</div>
            <div class="d-flex justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="drawSurpriseAgain">
                    🎲 Sortear outra
                </button>
                <button type="button" class="btn btn-primary btn-sm" @click="acceptSurprise">
                    Pedir esta música
                </button>
            </div>
        </div>
    </modal>

    <modal
        id="request_confirm_modal"
        ref="$confirmModal"
        size="md"
        :title="submittedMessage ? 'Pedido confirmado' : 'Pedir uma música'"
        hide-footer
    >
        <div v-if="submittedMessage && selectedItem" class="text-center py-3">
            <div
                class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                style="width: 56px; height: 56px; background: rgba(34, 197, 94, 0.18); border: 2px solid #22c55e; color: #4ade80; font-size: 28px; font-weight: 700;"
            >
                ✓
            </div>
            <h5 class="fw-bold mb-2" style="color: #ffffff !important;">
                {{ selectedItem.song.title }}
            </h5>
            <p class="small mb-3" style="color: #cbd5e1 !important;">
                {{ selectedItem.song.artist }}
            </p>
            <div
                class="p-3 rounded-3 mb-4 text-start"
                style="background: rgba(34, 197, 94, 0.15); border: 1px solid rgba(34, 197, 94, 0.45); color: #f8fafc !important; font-size: 0.95rem;"
            >
                {{ submittedMessage }}
            </div>
            <button
                type="button"
                class="btn btn-primary px-4"
                @click="finishAfterSuccess"
            >
                {{ 'Fechar' }}
            </button>
        </div>

        <form v-else-if="selectedItem" @submit.prevent="confirmSubmit">
            <div class="mb-3 p-2 rounded border border-secondary border-opacity-25">
                <div class="fw-semibold">{{ selectedItem.song.title }}</div>
                <small class="text-muted">{{ selectedItem.song.artist }}</small>
            </div>

            <div class="form-check mb-2">
                <input
                    id="req-announce-enabled"
                    v-model="announceEnabled"
                    type="checkbox"
                    class="form-check-input"
                >
                <label class="form-check-label fw-medium" for="req-announce-enabled">
                    {{ 'Quero que o locutor fale meu nome quando a música tocar.' }}
                </label>
                <div class="form-text text-muted small">
                    {{ 'Seu nome será falado no rádio. Se preferir, desmarque esta opção.' }}
                </div>
            </div>

            <div v-if="announceEnabled && isLoggedChatUser" class="mb-3 mt-3 small text-muted">
                Pedindo como: <strong>{{ requesterName }}</strong>
            </div>

            <div v-if="announceEnabled && !isLoggedChatUser" class="mb-3 mt-3">
                <label for="req-requester-name" class="form-label">
                    {{ 'Qual é o seu nome?' }}
                </label>
                <input
                    id="req-requester-name"
                    v-model.trim="requesterName"
                    type="text"
                    class="form-control"
                    maxlength="40"
                    :placeholder="'Digite seu nome'"
                    required
                >
            </div>

            <div v-if="announceEnabled" class="form-check mb-2">
                <input
                    id="req-has-dedication"
                    v-model="hasDedication"
                    type="checkbox"
                    class="form-check-input"
                >
                <label class="form-check-label" for="req-has-dedication">
                    {{ 'Quer dedicar esta música a alguém?' }}
                </label>
            </div>

            <div v-if="announceEnabled && hasDedication" class="mb-3">
                <label for="req-dedicatee-name" class="form-label">
                    {{ 'Para quem é a dedicação?' }}
                </label>
                <input
                    id="req-dedicatee-name"
                    v-model.trim="dedicateeName"
                    type="text"
                    class="form-control"
                    maxlength="40"
                    :placeholder="'Digite o nome'"
                    required
                >
            </div>

            <div v-if="formError" class="alert alert-danger py-2 small mb-3">
                {{ formError }}
            </div>

            <div class="d-flex justify-content-end gap-2 mt-3">
                <button
                    type="button"
                    class="btn btn-secondary btn-sm"
                    :disabled="isSubmitting"
                    @click="closeConfirmModal"
                >
                    {{ 'Cancelar' }}
                </button>
                <button
                    type="submit"
                    class="btn btn-primary btn-sm"
                    :disabled="isSubmitting"
                >
                    {{ isSubmitting ? 'Enviando...' : 'Confirmar pedido' }}
                </button>
            </div>
        </form>
    </modal>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from "vue";
import AlbumArt from "~/components/Common/AlbumArt.vue";
import Modal from "~/components/Common/Modal.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { RequestsProps } from "~/components/Public/Requests.vue";
import { ApiStatus } from "~/entities/ApiInterfaces.ts";
import { useHasModal } from "~/functions/useHasModal.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

const props = defineProps<RequestsProps>();

const emit = defineEmits<(e: "submitted") => void>();

const showSuggestForm = ref(false);
const suggestArtist = ref("");
const suggestTitle = ref("");
const suggestName = ref("");
const suggestNote = ref("");
const suggestBusy = ref(false);
const suggestSent = ref(false);
const suggestError = ref("");

const suggestApiUrl = computed(() => props.requestListUri.replace(/\/requests\/?$/, "/feedback/suggest"));

function openSuggestForm() {
    suggestSent.value = false;
    suggestError.value = "";
    const q = searchQuery.value.trim();
    if (q && !suggestTitle.value && !suggestArtist.value) {
        if (q.includes(" - ")) {
            const [a, t] = q.split(" - ", 2);
            suggestArtist.value = a.trim();
            suggestTitle.value = (t ?? "").trim();
        } else {
            suggestTitle.value = q;
        }
    }
    showSuggestForm.value = true;
}

async function submitSuggestion() {
    if (suggestBusy.value) return;
    suggestError.value = "";
    suggestBusy.value = true;
    try {
        await axios.post(suggestApiUrl.value, {
            artist: suggestArtist.value,
            title: suggestTitle.value,
            requester_name: suggestName.value,
            note: suggestNote.value,
        });
        suggestSent.value = true;
        suggestArtist.value = "";
        suggestTitle.value = "";
        suggestNote.value = "";
    } catch (err: any) {
        suggestError.value = err?.response?.data?.error || "Não foi possível enviar sua sugestão.";
    } finally {
        suggestBusy.value = false;
    }
}

const { $gettext } = useTranslate();
const { notifySuccess, notifyError } = useNotify();
const { axios } = useAxios();

const rows = ref<RequestRowItem[]>([]);
const pausedReason = ref("");
const loading = ref(false);
const searchQuery = ref("");
const currentPage = ref(1);
const totalPages = ref(1);
const perPage = 15;
let searchTimer: ReturnType<typeof setTimeout> | null = null;

const layoutMode = computed<"sheet" | "minimal">(() =>
    props.requestsLayout === "minimal" ? "minimal" : "sheet",
);

const desktopMode = computed<"grid" | "az">(() =>
    props.desktopRequestsLayout === "az" ? "az" : "grid",
);

const azLetters = "ABCDEFGHIJKLMNOPQRSTUVWXYZ".split("");
const activeLetter = ref("");

const selectLetter = (letter: string) => {
    activeLetter.value = letter;
    searchQuery.value = letter;
    void fetchRequests(1);
};

const isDesktopViewport = () =>
    typeof window !== "undefined" && window.innerWidth >= 768;

const displayRows = computed<RequestRowItem[]>(() => {
    if (searchQuery.value.trim()) {
        return rows.value;
    }
    if (isDesktopViewport()) {
        return rows.value.slice(0, desktopMode.value === "az" ? 10 : 6);
    }
    return layoutMode.value === "sheet" ? rows.value.slice(0, 3) : rows.value.slice(0, 6);
});

const loadRandomSuggestions = async () => {
    const maxPage = Math.max(1, totalPages.value);
    const randomPage = maxPage > 1 ? Math.floor(Math.random() * maxPage) + 1 : 1;
    await fetchRequests(randomPage);
    rows.value = [...rows.value].sort(() => Math.random() - 0.5);
};

const surprisePreview = ref<RequestRowItem | null>(null);
const $surpriseModal = useTemplateRef("$surpriseModal");
const { show: showSurpriseModal, hide: hideSurpriseModal } = useHasModal($surpriseModal);

const surpriseMe = () => {
    if (rows.value.length === 0) return;
    surprisePreview.value = rows.value[Math.floor(Math.random() * rows.value.length)];
    showSurpriseModal();
};

const drawSurpriseAgain = () => {
    if (rows.value.length === 0) return;
    let next = surprisePreview.value;
    if (rows.value.length > 1) {
        while (next === surprisePreview.value) {
            next = rows.value[Math.floor(Math.random() * rows.value.length)];
        }
    }
    surprisePreview.value = next;
};

const acceptSurprise = () => {
    const item = surprisePreview.value;
    if (item === null) {
        return;
    }
    hideSurpriseModal();
    // Wait for the surprise modal to finish closing before opening the request form;
    // otherwise Bootstrap stacks the second modal behind the first backdrop and
    // the name/dedication fields are skipped visually.
    window.setTimeout(() => {
        openRequestForm(item);
    }, 320);
};

const fetchRequests = async (page = 1) => {
    loading.value = true;
    try {
        const { data } = await axios.get(props.requestListUri, {
            params: {
                current: page,
                rowCount: perPage,
                searchPhrase: searchQuery.value.trim(),
            },
        });
        rows.value = Array.isArray(data?.rows) ? data.rows : [];
        pausedReason.value = typeof data?.requests_paused_reason === "string" ? data.requests_paused_reason : "";
        currentPage.value = Number(data?.current ?? page);
        totalPages.value = Math.max(1, Number(data?.total_pages ?? Math.ceil((data?.total ?? rows.value.length) / perPage)));
    } finally {
        loading.value = false;
    }
};

const onSearchInput = () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void fetchRequests(1);
    }, 300);
};

const clearSearch = () => {
    searchQuery.value = "";
    void fetchRequests(1);
};

const goToPage = (page: number) => {
    if (page < 1 || page > totalPages.value) return;
    void fetchRequests(page);
};

onMounted(() => {
    void fetchRequests(1);
});

const $confirmModal = useTemplateRef("$confirmModal");
const { show: showConfirmModal, hide: hideConfirmModal } = useHasModal($confirmModal);

interface RequestRowItem {
    request_id?: string;
    request_url: string;
    song: {
        title: string;
        artist: string;
        art?: string;
    };
}

const selectedItem = ref<RequestRowItem | null>(null);
const announceEnabled = ref(true);
const requesterName = ref("");
const hasDedication = ref(false);
const dedicateeName = ref("");
const formError = ref("");
const submittedMessage = ref("");
const isSubmitting = ref(false);
const currentIdempotencyKey = ref("");
const isLoggedChatUser = ref(false);

const openRequestForm = (item: RequestRowItem) => {
    selectedItem.value = item;
    announceEnabled.value = true;
    requesterName.value =
        typeof window !== "undefined"
            ? (window.localStorage.getItem("mcast_public_chat_nick") || "").trim()
            : "";
    isLoggedChatUser.value = requesterName.value.length >= 2;
    hasDedication.value = false;
    dedicateeName.value = "";
    formError.value = "";
    submittedMessage.value = "";
    isSubmitting.value = false;
    currentIdempotencyKey.value = `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    showConfirmModal();
};

const closeConfirmModal = () => {
    if (isSubmitting.value) {
        return;
    }
    hideConfirmModal();
};

const finishAfterSuccess = () => {
    hideConfirmModal();
    emit("submitted");
};

const confirmSubmit = async () => {
    if (!selectedItem.value || isSubmitting.value) {
        return;
    }
    formError.value = "";

    if (announceEnabled.value && requesterName.value.trim().length < 2) {
        formError.value = $gettext("Please enter a valid name or uncheck the announcement option.");
        return;
    }
    if (announceEnabled.value && hasDedication.value && dedicateeName.value.trim().length < 2) {
        formError.value = $gettext("Please enter who you want to dedicate this song to.");
        return;
    }

    isSubmitting.value = true;
    try {
        const { data } = await axios.post<ApiStatus>(selectedItem.value.request_url, {
            announce_enabled: announceEnabled.value,
            requester_name: announceEnabled.value ? requesterName.value.trim() : "",
            has_dedication: announceEnabled.value && hasDedication.value,
            dedicatee_name: announceEnabled.value && hasDedication.value ? dedicateeName.value.trim() : "",
            idempotency_key: currentIdempotencyKey.value,
        });

        if (data.success) {
            submittedMessage.value = data.message;
            notifySuccess(data.message);
        } else {
            formError.value = data.message;
            notifyError(data.message);
        }
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        formError.value = msg || $gettext("Could not submit your request. Please try again.");
    } finally {
        isSubmitting.value = false;
    }
};
</script>

<style scoped>
.mcast-req-browser {
    width: 100%;
    max-width: 100%;
    overflow-x: hidden;
}
.mcast-req-search-wrap {
    position: relative;
    display: flex;
    align-items: center;
}
.mcast-req-search-icon {
    position: absolute;
    left: 14px;
    font-size: 0.9rem;
    opacity: 0.65;
    pointer-events: none;
}
.mcast-req-search {
    padding-left: 38px !important;
    padding-right: 36px !important;
    border-radius: 999px !important;
    height: 44px;
    font-size: 16px !important;
}
.mcast-req-clear {
    position: absolute;
    right: 10px;
    background: transparent;
    border: none;
    color: #94a3b8;
    font-size: 0.85rem;
    padding: 4px 6px;
    cursor: pointer;
}
.mcast-req-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
@media (min-width: 768px) {
    .mcast-req-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }
}
.mcast-req-az-btn {
    padding: 3px 8px;
    border-radius: 6px;
    border: 1px solid rgba(148, 163, 184, 0.2);
    background: rgba(148, 163, 184, 0.1);
    color: #cbd5e1;
    font-size: 0.74rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.12s ease;
}
.mcast-req-az-btn:hover {
    background: rgba(249, 115, 22, 0.2);
    color: #fff;
}
.mcast-req-az-btn.active {
    background: var(--mc-primary, #f97316);
    border-color: var(--mc-primary, #f97316);
    color: #fff;
}
.mcast-req-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 12px;
    border-radius: 14px;
    background: rgba(148, 163, 184, 0.08);
    border: 1px solid rgba(148, 163, 184, 0.14);
    transition: background 0.15s ease;
}
.mcast-req-row:hover {
    background: rgba(148, 163, 184, 0.15);
}
.mcast-req-title {
    font-size: 0.92rem;
    color: #f8fafc;
}
.mcast-req-artist {
    color: #94a3b8;
}
.mcast-req-surprise-btn {
    padding: 11px 14px;
    border-radius: 16px;
    background: linear-gradient(90deg, rgba(249, 115, 22, 0.22), rgba(245, 158, 11, 0.16));
    border: 1px solid rgba(251, 146, 60, 0.42);
    color: #fed7aa;
    font-size: 0.85rem;
    font-weight: 600;
    cursor: pointer;
    transition: background 0.15s ease;
}
.mcast-req-surprise-btn:hover:not(:disabled) {
    background: linear-gradient(90deg, rgba(249, 115, 22, 0.32), rgba(245, 158, 11, 0.24));
}
.mcast-req-chip-surprise {
    border-radius: 999px;
    background: rgba(249, 115, 22, 0.18);
    border: 1px solid rgba(251, 146, 60, 0.4);
    color: #fdba74;
    font-weight: 600;
    font-size: 0.78rem;
    padding: 4px 12px;
}
.mcast-req-minimal-list {
    display: flex;
    flex-direction: column;
}
.mcast-req-minimal-row {
    width: 100%;
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 6px;
    background: transparent;
    border: 0;
    border-bottom: 1px solid rgba(148, 163, 184, 0.14);
    border-radius: 10px;
    cursor: pointer;
    transition: background 0.15s ease;
}
.mcast-req-minimal-row:hover {
    background: rgba(148, 163, 184, 0.12);
}
.mcast-req-plus {
    width: 30px;
    height: 30px;
    border-radius: 999px;
    background: rgba(249, 115, 22, 0.18);
    border: 1px solid rgba(251, 146, 60, 0.35);
    color: #fb923c;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1.15rem;
    font-weight: 700;
    line-height: 1;
}
</style>
