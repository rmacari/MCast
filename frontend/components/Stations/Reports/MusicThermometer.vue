<template>
    <div class="d-flex flex-column gap-3">
        <section class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="card-title mb-0">
                        🔥 {{ $gettext('Music Thermometer & Repertoire') }}
                    </h2>
                    <div class="small text-body-secondary">
                        {{ $gettext('Listener approval (👍/👎), zero-result searches, and song suggestions.') }}
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="btn-group btn-group-sm">
                        <button
                            v-for="opt in periodOptions"
                            :key="opt.value"
                            type="button"
                            class="btn"
                            :class="days === opt.value ? 'btn-primary' : 'btn-outline-secondary'"
                            @click="changeDays(opt.value)"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        :disabled="loading"
                        @click="loadReport"
                    >
                        🔄 {{ $gettext('Atualizar') }}
                    </button>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded border text-center">
                            <div class="small text-body-secondary">{{ $gettext('Overall Approval') }}</div>
                            <div class="fs-3 fw-bold text-success">{{ report.summary.approval_pct }}%</div>
                            <div class="small text-body-secondary">{{ report.summary.total_votes }} {{ $gettext('votos') }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded border text-center">
                            <div class="small text-body-secondary">👍 {{ $gettext('Curtidas') }} / 👎</div>
                            <div class="fs-3 fw-bold">
                                <span class="text-success">{{ report.summary.total_likes }}</span>
                                <span class="text-body-secondary mx-1">/</span>
                                <span class="text-danger">{{ report.summary.total_dislikes }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded border text-center">
                            <div class="small text-body-secondary">🔍 {{ $gettext('Zero-Result Searches') }}</div>
                            <div class="fs-3 fw-bold text-warning">{{ report.summary.zero_search_count }}</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-3 rounded border text-center">
                            <div class="small text-body-secondary">💡 {{ $gettext('Pending Suggestions') }}</div>
                            <div class="fs-3 fw-bold text-info">{{ report.summary.pending_suggestions }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs">
                    <li class="nav-item">
                        <button
                            type="button"
                            class="nav-link"
                            :class="{ active: activeTab === 'liked' }"
                            @click="activeTab = 'liked'"
                        >
                            👍 {{ $gettext('Mais Curtidas') }} ({{ report.top_liked.length }})
                        </button>
                    </li>
                    <li class="nav-item">
                        <button
                            type="button"
                            class="nav-link"
                            :class="{ active: activeTab === 'disliked' }"
                            @click="activeTab = 'disliked'"
                        >
                            👎 {{ $gettext('Mais Rejeitadas') }} ({{ report.top_disliked.length }})
                        </button>
                    </li>
                    <li class="nav-item">
                        <button
                            type="button"
                            class="nav-link"
                            :class="{ active: activeTab === 'repertoire' }"
                            @click="activeTab = 'repertoire'"
                        >
                            🔍 {{ $gettext('Not Found & Suggestions') }}
                            <span v-if="report.summary.pending_suggestions > 0" class="badge text-bg-warning ms-1">
                                {{ report.summary.pending_suggestions }}
                            </span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="card-body">
                <div v-if="loading" class="text-center py-4 text-body-secondary">
                    {{ $gettext('Carregando...') }}
                </div>

                <div v-else-if="activeTab === 'liked' || activeTab === 'disliked'" class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>{{ $gettext('Song') }}</th>
                                <th>{{ $gettext('Artista') }}</th>
                                <th class="text-end">👍</th>
                                <th class="text-end">👎</th>
                                <th class="text-end">{{ $gettext('Approval') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-if="currentSongRows.length === 0">
                                <td colspan="6" class="text-center text-body-secondary py-4">
                                    {{ $gettext('No votes recorded in this period.') }}
                                </td>
                            </tr>
                            <tr v-for="(row, idx) in currentSongRows" :key="row.song_id">
                                <td class="text-body-secondary">{{ idx + 1 }}</td>
                                <td class="fw-semibold">{{ row.title || row.song_id }}</td>
                                <td class="text-body-secondary">{{ row.artist }}</td>
                                <td class="text-end text-success fw-semibold">{{ row.likes }}</td>
                                <td class="text-end text-danger fw-semibold">{{ row.dislikes }}</td>
                                <td class="text-end">
                                    <span
                                        class="badge"
                                        :class="row.approval_pct >= 70 ? 'text-bg-success' : (row.approval_pct >= 40 ? 'text-bg-warning' : 'text-bg-danger')"
                                    >
                                        {{ row.approval_pct }}%
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-else class="row g-4">
                    <div class="col-12 col-lg-7">
                        <h6 class="fw-bold mb-2">💡 {{ $gettext('Listener Song Suggestions') }}</h6>
                        <div v-if="report.suggestions.length === 0" class="small text-body-secondary py-3">
                            {{ $gettext('No suggestions received yet.') }}
                        </div>
                        <div v-else class="list-group">
                            <div
                                v-for="item in report.suggestions"
                                :key="item.id"
                                class="list-group-item d-flex flex-wrap justify-content-between align-items-start gap-2"
                            >
                                <div class="min-w-0">
                                    <div class="fw-semibold">
                                        {{ item.artist }} — {{ item.title }}
                                        <span
                                            class="badge ms-1"
                                            :class="item.status === 'added' ? 'text-bg-success' : (item.status === 'rejected' ? 'text-bg-secondary' : 'text-bg-warning')"
                                        >
                                            {{ statusLabel(item.status) }}
                                        </span>
                                    </div>
                                    <div class="small text-body-secondary">
                                        <span v-if="item.requester_name">{{ $gettext('Por') }} {{ item.requester_name }} · </span>
                                        <span>{{ formatDate(item.created_at) }}</span>
                                    </div>
                                    <div v-if="item.note" class="small mt-1">{{ item.note }}</div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button
                                        v-if="item.status !== 'added'"
                                        type="button"
                                        class="btn btn-sm btn-outline-success py-0 px-2"
                                        :disabled="busy"
                                        @click="setStatus(item.id, 'added', true)"
                                    >
                                        ✓ {{ $gettext('Adicionada + Chat') }}
                                    </button>
                                    <button
                                        v-if="item.status !== 'rejected'"
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary py-0 px-2"
                                        :disabled="busy"
                                        @click="setStatus(item.id, 'rejected', false)"
                                    >
                                        ✕ {{ $gettext('Recusar') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger py-0 px-2"
                                        :disabled="busy"
                                        @click="removeSuggestion(item.id)"
                                    >
                                        🗑️
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 col-lg-5">
                        <h6 class="fw-bold mb-2">🔍 {{ $gettext('Termos Buscados sem Resultado') }}</h6>
                        <div v-if="report.zero_searches.length === 0" class="small text-body-secondary py-3">
                            {{ $gettext('Nenhuma busca sem resultado registrada ainda.') }}
                        </div>
                        <div v-else class="table-responsive">
                            <table class="table table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>{{ $gettext('Termo') }}</th>
                                        <th class="text-end">{{ $gettext('Searches') }}</th>
                                        <th class="text-end">{{ $gettext('Ouvintes') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="z in report.zero_searches" :key="z.term">
                                        <td class="fw-semibold">
                                            <div class="d-flex align-items-center gap-2">
                                                <span>{{ z.term }}</span>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary py-0 px-2"
                                                    :title="$gettext('Buscar este termo no Buscar Online')"
                                                    :aria-label="$gettext('Buscar este termo no Buscar Online')"
                                                    @click="$onlineSearchModal?.open(z.term)"
                                                >
                                                    🔎
                                                </button>
                                            </div>
                                        </td>
                                        <td class="text-end">{{ z.count }}</td>
                                        <td class="text-end text-body-secondary">{{ z.unique_listeners }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        </div>

    <online-search-modal
        ref="$onlineSearchModal"
        :api-base="onlineApiBase"
        current-directory=""
        :list-directories-url="listDirectoriesUrl"
        :playlists="playlists"
        @relist="loadReport"
    />
</template>

<script setup lang="ts">
import { computed, onMounted, ref, useTemplateRef } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import OnlineSearchModal from "~/components/Stations/Media/OnlineSearchModal.vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";

interface SongRow {
    song_id: string;
    title: string;
    artist: string;
    likes: number;
    dislikes: number;
    total: number;
    approval_pct: number;
}

interface ZeroSearchRow {
    term: string;
    count: number;
    unique_listeners: number;
    last_at: number;
}

interface SuggestionRow {
    id: number;
    artist: string;
    title: string;
    requester_name: string;
    note: string;
    status: "pending" | "added" | "rejected";
    created_at: number;
}

const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { getStationApiUrl } = useApiRouter();
const reportUrl = getStationApiUrl("/feedback/admin/report");
const onlineApiBase = getStationApiUrl("/media/online");
const listDirectoriesUrl = getStationApiUrl("/files/directories");
const playlistsUrl = getStationApiUrl("/playlists");
const playlists = ref<{ id: number; name: string }[]>([]);
const $onlineSearchModal = useTemplateRef<{ open: (query?: string) => void }>(
    "$onlineSearchModal",
);

import { useTranslate } from "~/vendor/gettext.ts";

const { $gettext } = useTranslate();
const days = ref(30);
const activeTab = ref<"liked" | "disliked" | "repertoire">("liked");
const loading = ref(true);
const busy = ref(false);

const periodOptions = computed(() => [
    { value: 7, label: "7d" },
    { value: 30, label: "30d" },
    { value: 90, label: "90d" },
    { value: 0, label: $gettext("All") },
]);

const report = ref<{
    summary: {
        total_likes: number;
        total_dislikes: number;
        total_votes: number;
        approval_pct: number;
        zero_search_count: number;
        pending_suggestions: number;
    };
    top_liked: SongRow[];
    top_disliked: SongRow[];
    zero_searches: ZeroSearchRow[];
    suggestions: SuggestionRow[];
}>({
    summary: {
        total_likes: 0,
        total_dislikes: 0,
        total_votes: 0,
        approval_pct: 0,
        zero_search_count: 0,
        pending_suggestions: 0,
    },
    top_liked: [],
    top_disliked: [],
    zero_searches: [],
    suggestions: [],
});

const currentSongRows = computed(() =>
    activeTab.value === "liked"
        ? report.value.top_liked
        : report.value.top_disliked,
);

const baseAdminUrl = computed(() =>
    reportUrl.value.replace(/\/report\/?$/, ""),
);

async function loadReport() {
    loading.value = true;
    try {
        const res = await axios.get(reportUrl.value, {
            params: { days: days.value },
        });
        report.value = res.data;
    } catch {
        notifyError("Could not load the Music Thermometer.");
    } finally {
        loading.value = false;
    }
}

function changeDays(d: number) {
    days.value = d;
    void loadReport();
}

async function setStatus(
    id: number,
    status: "added" | "rejected",
    announceChat: boolean,
) {
    busy.value = true;
    try {
        await axios.put(`${baseAdminUrl.value}/suggest/${id}`, {
            status,
            announce_chat: announceChat,
        });
        notifySuccess(
            status === "added"
                ? "Sugestão marcada como adicionada!"
                : "Sugestão recusada.",
        );
        await loadReport();
    } catch {
        notifyError("Erro ao atualizar sugestão.");
    } finally {
        busy.value = false;
    }
}

async function removeSuggestion(id: number) {
    busy.value = true;
    try {
        await axios.delete(`${baseAdminUrl.value}/suggest/${id}`);
        await loadReport();
    } catch {
        notifyError("Erro ao remover sugestão.");
    } finally {
        busy.value = false;
    }
}

function statusLabel(status: string): string {
    if (status === "added") return "Adicionada";
    if (status === "rejected") return "Recusada";
    return "Pendente";
}

function formatDate(ts: number): string {
    if (!ts) return "";
    const d = new Date(ts * 1000);
    const pad = (n: number) => String(n).padStart(2, "0");
    return `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())} - ${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
}

const fetchPlaylists = async () => {
    try {
        const { data } = await axios.get(playlistsUrl.value, {
            params: { rowCount: -1 },
        });
        const rows = Array.isArray(data) ? data : (data.rows ?? []);
        playlists.value = rows
            .map((row: any) => ({
                id: Number(row.id),
                name: String(row.name ?? ""),
            }))
            .filter(
                (row: { id: number; name: string }) =>
                    row.id > 0 && row.name !== "",
            )
            .sort((a: { name: string }, b: { name: string }) =>
                a.name.localeCompare(b.name, "pt-BR"),
            );
    } catch {
        playlists.value = [];
    }
};

onMounted(() => {
    void loadReport();
    void fetchPlaylists();
});
</script>
