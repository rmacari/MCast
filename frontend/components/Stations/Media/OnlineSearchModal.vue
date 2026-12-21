<template>
    <teleport to="body">
        <div
            v-if="visible"
            class="mcast-online-modal modal show d-block"
            tabindex="-1"
            role="dialog"
            aria-label="Buscar Online"
            @click.self="close"
        >
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content mcast-online-shell">
                    <header class="mcast-online-head">
                        <div class="mcast-online-head-icon" aria-hidden="true">🌐</div>
                        <div class="flex-fill min-w-0">
                            <h2 class="mcast-online-title">
                                {{ $gettext('Buscar Online') }}
                            </h2>
                            <p class="mcast-online-subtitle">
                                {{ $gettext('Catálogos livres, link do Spotify ou URL direta — pasta, playlists e tags no mesmo passo.') }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="btn-close"
                            :aria-label="$gettext('Close')"
                            @click="close"
                        />
                    </header>

                    <div class="mcast-online-tabs" role="tablist">
                        <button
                            v-for="tab in tabs"
                            :key="tab.id"
                            type="button"
                            role="tab"
                            class="mcast-online-tab"
                            :class="{ 'is-active': activeTab === tab.id }"
                            :aria-selected="activeTab === tab.id"
                            @click="activeTab = tab.id"
                        >
                            <span aria-hidden="true">{{ tab.icon }}</span>
                            {{ tab.label }}
                        </button>

                        <button
                            type="button"
                            class="mcast-online-settings-toggle ms-auto"
                            :class="{ 'is-active': settingsOpen }"
                            @click="settingsOpen = !settingsOpen"
                        >
                            ⚙️ {{ $gettext('Configurar fontes') }}
                        </button>
                    </div>

                    <div
                        v-if="errorText"
                        class="mcast-online-alert"
                        role="alert"
                    >
                        <span class="mcast-online-alert-icon" aria-hidden="true">⚠️</span>
                        <span>
                            {{ errorText }}
                            <span v-if="errorDetail" class="mcast-online-alert-detail">{{ errorDetail }}</span>
                        </span>
                    </div>

                    <div v-if="settingsOpen" class="mcast-online-settings">
                        <div class="mcast-online-field">
                            <label for="online_jamendo_key" class="mcast-online-label">
                                Jamendo client_id
                                <span v-if="settings.configured.jamendo" class="mcast-chip is-ok">{{ $gettext('configurado') }}</span>
                            </label>
                            <div class="mcast-online-inline">
                                <input
                                    id="online_jamendo_key"
                                    v-model="keys.jamendo"
                                    type="password"
                                    class="form-control mcast-online-input"
                                    autocomplete="off"
                                    placeholder="client_id"
                                >
                                <button type="button" class="btn mcast-online-btn" @click="saveKey('jamendo_client_id', keys.jamendo)">
                                    {{ $gettext('Salvar') }}
                                </button>
                            </div>
                        </div>

                        <div class="mcast-online-field">
                            <label class="mcast-online-label">
                                Spotify
                                <span v-if="settings.configured.spotify" class="mcast-chip is-ok">{{ $gettext('configurado') }}</span>
                                <span v-else class="mcast-chip">{{ $gettext('não configurado') }}</span>
                            </label>
                            <div class="mcast-online-inline">
                                <input
                                    v-model="keys.spotifyId"
                                    type="password"
                                    class="form-control mcast-online-input"
                                    autocomplete="off"
                                    placeholder="client_id"
                                >
                                <input
                                    v-model="keys.spotifySecret"
                                    type="password"
                                    class="form-control mcast-online-input"
                                    autocomplete="off"
                                    placeholder="client_secret"
                                >
                                <button type="button" class="btn mcast-online-btn" @click="saveSpotify">
                                    {{ $gettext('Salvar') }}
                                </button>
                            </div>
                        </div>

                        <div class="mcast-online-field">
                            <label class="mcast-online-label">
                                {{ $gettext('Cookies do YouTube (yt-dlp)') }}
                                <span v-if="settings.configured.youtube_cookies" class="mcast-chip is-ok">{{ $gettext('configurado') }}</span>
                                <span v-else class="mcast-chip">{{ $gettext('não configurado') }}</span>
                            </label>
                            <textarea
                                v-model="youtubeCookies"
                                class="form-control mcast-online-input"
                                rows="4"
                                autocomplete="off"
                                spellcheck="false"
                                :placeholder="$gettext('Cole aqui o conteúdo do cookies.txt (formato Netscape)')"
                            />
                            <div class="mcast-online-inline mt-2">
                                <button type="button" class="btn mcast-online-btn" @click="saveYouTubeCookies(false)">
                                    {{ $gettext('Salvar cookies') }}
                                </button>
                                <button
                                    v-if="settings.configured.youtube_cookies"
                                    type="button"
                                    class="btn mcast-online-btn"
                                    @click="saveYouTubeCookies(true)"
                                >
                                    {{ $gettext('Remover') }}
                                </button>
                            </div>
                        </div>

                        <div class="mcast-online-hint">
                            {{ $gettext('As chaves e os cookies ficam no arquivo privado da estação (0600) e nunca são exibidos de volta.') }}
                        </div>
                    </div>

                    <div class="mcast-online-body">
                        <section v-if="activeTab === 'search'" class="mcast-online-pane">
                            <div class="mcast-online-inline">
                                <input
                                    v-model="searchQuery"
                                    type="search"
                                    class="form-control mcast-online-input"
                                    :placeholder="$gettext('Artista, música ou álbum...')"
                                    @keyup.enter="doSearch"
                                >
                                <button
                                    type="button"
                                    class="btn mcast-online-btn is-primary"
                                    :disabled="searchLoading || searchQuery.trim().length < 2"
                                    @click="doSearch"
                                >
                                    {{ searchLoading ? $gettext('Buscando...') : $gettext('Buscar') }}
                                </button>
                            </div>
                            <div class="mcast-online-hint">
                                <span v-for="source in searchSources" :key="source.source" class="me-2">
                                    {{ sourceLabel(source.source) }}
                                    <span v-if="!source.configured">· {{ $gettext('não configurado') }}</span>
                                </span>
                                <span v-if="searchSources.length === 0">
                                    {{ $gettext('Internet Archive funciona sem chave; Jamendo pede client_id.') }}
                                </span>
                            </div>
                        </section>

                        <section v-else-if="activeTab === 'spotify'" class="mcast-online-pane">
                            <div class="mcast-online-inline">
                                <input
                                    v-model="spotifyUrl"
                                    type="url"
                                    class="form-control mcast-online-input"
                                    placeholder="https://open.spotify.com/track/..."
                                    @keyup.enter="doSpotify"
                                >
                                <button
                                    type="button"
                                    class="btn mcast-online-btn is-primary"
                                    :disabled="spotifyLoading || spotifyUrl.trim() === ''"
                                    @click="doSpotify"
                                >
                                    {{ spotifyLoading ? $gettext('Resolvendo...') : $gettext('Resolver') }}
                                </button>
                            </div>
                            <div class="mcast-online-hint">
                                {{ $gettext('Aceita música, álbum ou playlist. O áudio é resolvido no servidor e passa pelo gate de qualidade.') }}
                            </div>
                            <div v-if="!settings.configured.spotify" class="mcast-online-note">
                                {{ $gettext('Spotify ainda não configurado.') }}
                                <button type="button" class="mcast-online-link" @click="settingsOpen = true">
                                    {{ $gettext('Abrir configuração') }}
                                </button>
                            </div>
                        </section>

                        <section v-else class="mcast-online-pane">
                            <div class="mcast-online-grid2">
                                <input
                                    v-model="urlForm.audio_url"
                                    type="url"
                                    class="form-control mcast-online-input"
                                    placeholder="https://.../arquivo.mp3 ou https://site/pagina"
                                >
                                <input
                                    v-model="urlForm.title"
                                    type="text"
                                    class="form-control mcast-online-input"
                                    :placeholder="$gettext('Título (obrigatório se o arquivo não tiver tag)')"
                                >
                                <input
                                    v-model="urlForm.artist"
                                    type="text"
                                    class="form-control mcast-online-input"
                                    :placeholder="$gettext('Artista')"
                                >
                                <input
                                    v-model="urlForm.album"
                                    type="text"
                                    class="form-control mcast-online-input"
                                    :placeholder="$gettext('Álbum')"
                                >
                            </div>
                            <div class="mcast-online-hint">
                                {{ $gettext('Somente http(s). Pode ser o arquivo de áudio ou uma página que exponha o áudio (og:audio, <audio> ou link .mp3). Validado por ffprobe antes de entrar no acervo.') }}
                            </div>
                        </section>

                        <div class="mcast-online-results-head">
                            <span>
                                {{ $gettext('Resultados') }}
                                <strong>{{ rows.length }}</strong>
                                <span v-if="selectedRows.length > 0">· {{ $gettext('selecionados') }} <strong>{{ selectedRows.length }}</strong></span>
                            </span>
                            <button
                                v-if="rows.length > 0"
                                type="button"
                                class="mcast-online-link"
                                @click="toggleAll"
                            >
                                {{ allSelected ? $gettext('Desmarcar todos') : $gettext('Selecionar todos') }}
                            </button>
                        </div>

                        <div class="mcast-online-results">
                            <div v-if="rows.length === 0" class="mcast-online-empty">
                                <span aria-hidden="true">🎧</span>
                                <span>{{ activeTab === 'search' ? $gettext('Digite pelo menos 2 caracteres e busque.') : $gettext('Cole o link e clique em resolver.') }}</span>
                            </div>

                            <label
                                v-for="row in rows"
                                :key="rowKey(row)"
                                class="mcast-online-row"
                                :class="{ 'is-selected': isSelected(row) }"
                            >
                                <input
                                    type="checkbox"
                                    class="form-check-input m-0 flex-shrink-0"
                                    :checked="isSelected(row)"
                                    @change="toggleRow(row)"
                                >
                                <button
                                    type="button"
                                    class="mcast-online-play"
                                    :disabled="!previewSrc(row) || previewLoadingKey === rowKey(row)"
                                    :title="previewSrc(row) ? (previewKey === rowKey(row) ? $gettext('Parar prévia') : $gettext('Ouvir prévia')) : $gettext('Prévia indisponível para esta fonte')"
                                    @click.stop.prevent="togglePreview(row)"
                                >
                                    {{ previewLoadingKey === rowKey(row) ? '…' : (previewKey === rowKey(row) ? '❚❚' : '▶') }}
                                </button>
                                <img
                                    v-if="row.cover_url"
                                    :src="row.cover_url"
                                    alt=""
                                    class="mcast-online-cover"
                                    loading="lazy"
                                    referrerpolicy="no-referrer"
                                >
                                <div v-else class="mcast-online-cover is-empty" aria-hidden="true">♪</div>
                                <div class="flex-fill min-w-0">
                                    <div class="mcast-online-row-title text-truncate">{{ row.title }}</div>
                                    <div class="mcast-online-row-sub text-truncate">
                                        {{ row.artist }}<span v-if="row.album"> · {{ row.album }}</span>
                                    </div>
                                </div>
                                <div class="mcast-online-row-meta">
                                    <span v-if="row.duration_seconds > 0" class="mcast-chip">{{ formatDuration(row.duration_seconds) }}</span>
                                    <span v-if="row.license" class="mcast-chip" :title="row.license">{{ licenseLabel(row.license) }}</span>
                                    <span class="mcast-chip is-source">{{ sourceLabel(row.source) }}</span>
                                </div>
                            </label>
                        </div>

                    </div>

                        <div
                            v-if="jobs.length > 0"
                            ref="jobsSection"
                            class="mcast-online-jobs mcast-online-status"
                            tabindex="-1"
                            aria-live="polite"
                        >
                            <div class="mcast-online-jobs-head">
                                <span>{{ $gettext('Importação') }} · {{ activeJobs }}/{{ jobs.length }}</span>
                                <button type="button" class="mcast-online-link" @click="jobs = []">
                                    {{ $gettext('Limpar') }}
                                </button>
                            </div>
                            <div
                                v-for="job in jobs"
                                :key="job.id"
                                class="mcast-online-job"
                                :class="{ 'is-error': job.status === 'error', 'is-done': job.status === 'done' }"
                            >
                                <span class="mcast-chip" :class="statusClass(job.status)">{{ statusLabel(job.status) }}</span>
                                <span class="text-truncate flex-fill">{{ job.title || job.artist || job.id }}</span>
                                <span v-if="job.bitrate_kbps > 0" class="mcast-chip" :title="job.preferred_quality ? $gettext('Qualidade preferida (320 kbps)') : $gettext('Qualidade mínima aceita (192 kbps)')">{{ job.bitrate_kbps }} kbps</span>
                                <span v-if="job.source_quality_low" class="mcast-chip is-warn">{{ $gettext('fonte baixa') }}</span>
                                <span v-if="job.detail" class="mcast-online-job-detail" :class="{ 'is-error': job.status === 'error' }">{{ job.detail }}</span>
                                <span v-else-if="job.message && job.status === 'error'" class="mcast-online-job-detail is-error">{{ messageLabel(job.message) }}</span>
                            </div>
                        </div>

                    <audio
                        ref="$previewAudio"
                        preload="none"
                        class="d-none"
                        @ended="previewKey = ''"
                    />

                    <footer class="mcast-online-foot">
                        <div class="mcast-online-dest">
                            <label for="online_target_dir" class="mcast-online-label">{{ $gettext('Pasta de destino') }}</label>
                            <input
                                id="online_target_dir"
                                v-model="targetDirectory"
                                type="text"
                                class="form-control mcast-online-input"
                                list="online_dir_list"
                                :placeholder="currentDirectory || '/'"
                            >
                            <datalist id="online_dir_list">
                                <option v-for="dir in directories" :key="dir.path" :value="dir.path">
                                    {{ dir.name }}
                                </option>
                            </datalist>
                        </div>

                        <div class="mcast-online-plays">
                            <span class="mcast-online-label">
                                {{ $gettext('Adicionar às playlists') }}
                                <span v-if="selectedPlaylists.length > 0" class="mcast-chip is-ok">{{ selectedPlaylists.length }}</span>
                            </span>
                            <div class="mcast-online-plays-box">
                                <label
                                    v-for="playlist in playlists"
                                    :key="playlist.id"
                                    class="mcast-online-play-pill"
                                    :class="{ 'is-checked': selectedPlaylists.includes(playlist.id) }"
                                >
                                    <input v-model="selectedPlaylists" type="checkbox" class="d-none" :value="playlist.id">
                                    <span class="text-truncate">{{ playlist.name }}</span>
                                </label>
                                <div v-if="playlists.length === 0" class="mcast-online-hint">
                                    {{ $gettext('Nenhuma playlist disponível.') }}
                                </div>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="btn mcast-online-import"
                            :disabled="importing || importableCount === 0"
                            @click="doImport"
                        >
                            {{ importing ? $gettext('Importando...') : $gettext('Importar') }}
                            <span v-if="!importing">{{ importableCount }}</span>
                        </button>
                    </footer>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script setup lang="ts">
import {
    computed,
    nextTick,
    onMounted,
    onUnmounted,
    ref,
    useTemplateRef,
} from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

type SourceState = {
    source: string;
    configured: boolean;
};

type OnlineRow = {
    source: string;
    source_id: string;
    title: string;
    artist: string;
    album: string;
    year: string;
    genre: string;
    license: string;
    source_page: string;
    audio_url: string;
    cover_url: string;
    duration_seconds: number;
    size_bytes: number;
};

type JobRow = {
    id: string;
    title: string;
    artist: string;
    status: string;
    message: string;
    detail: string;
    path: string;
    media_id: number | null;
    duplicate: boolean;
    bitrate_kbps: number;
    preferred_quality: boolean;
    source_quality_low: boolean;
};

type DirectoryRow = {
    name: string;
    path: string;
};

const props = defineProps<{
    apiBase: string;
    currentDirectory: string;
    listDirectoriesUrl: string;
    previewUrl?: string;
    playlists: { id: number; name: string }[];
}>();

const emit = defineEmits<(e: "relist") => void>();

const { $gettext } = useTranslate();
const { axiosSilent } = useAxios();
const { notifySuccess, notifyError } = useNotify();

const visible = ref(false);
const activeTab = ref<"search" | "spotify" | "url">("search");
const searchQuery = ref("");
const searchLoading = ref(false);
const searchSources = ref<SourceState[]>([]);
const spotifyUrl = ref("");
const spotifyLoading = ref(false);
const urlForm = ref({ audio_url: "", title: "", artist: "", album: "" });
const $previewAudio = useTemplateRef<HTMLAudioElement>("$previewAudio");
const previewKey = ref("");
const previewLoadingKey = ref("");

const previewSrc = (row: OnlineRow): string => {
    if (row.audio_url) {
        return row.audio_url;
    }
    if (row.source === "youtube" && row.source_id) {
        return `${props.previewUrl}?source=youtube&id=${encodeURIComponent(row.source_id)}`;
    }
    return "";
};

const togglePreview = (row: OnlineRow): void => {
    const src = previewSrc(row);
    if (!src) {
        return;
    }
    const audio = $previewAudio.value;
    if (!audio) {
        return;
    }
    const key = rowKey(row);
    if (previewKey.value === key && !audio.paused) {
        audio.pause();
        previewKey.value = "";
        return;
    }
    previewKey.value = key;
    previewLoadingKey.value = key;
    audio.src = src;
    audio.load();
    void audio.play().then(() => {
        previewLoadingKey.value = "";
    }).catch(() => {
        previewLoadingKey.value = "";
        previewKey.value = "";
        notifyError($gettext("Não foi possível ouvir esta prévia."));
    });
};

const rows = ref<OnlineRow[]>([]);
const selectedKeys = ref<string[]>([]);
const targetDirectory = ref("");
const directories = ref<DirectoryRow[]>([]);
const selectedPlaylists = ref<number[]>([]);
const importing = ref(false);
const jobs = ref<JobRow[]>([]);
const jobsSection = useTemplateRef<HTMLElement>("jobsSection");
const errorText = ref("");
const errorDetail = ref("");

const settingsOpen = ref(false);
const settings = ref({
    configured: { jamendo: false, spotify: false, youtube_cookies: false },
});
const keys = ref({ jamendo: "", spotifyId: "", spotifySecret: "" });
const youtubeCookies = ref("");

let pollTimer: ReturnType<typeof setInterval> | null = null;
let hadActiveJobs = false;

const tabs = computed(
    (): { id: "search" | "spotify" | "url"; icon: string; label: string }[] => [
        { id: "search", icon: "🔎", label: $gettext("Catálogos") },
        { id: "spotify", icon: "🎧", label: $gettext("Link do Spotify") },
        { id: "url", icon: "🔗", label: $gettext("Por URL") },
    ],
);

const rowKey = (row: OnlineRow): string => `${row.source}:${row.source_id}`;

const isSelected = (row: OnlineRow): boolean =>
    selectedKeys.value.includes(rowKey(row));

const selectedRows = computed((): OnlineRow[] => rows.value.filter(isSelected));

const allSelected = computed(
    (): boolean => rows.value.length > 0 && rows.value.every(isSelected),
);

const activeJobs = computed(
    (): number =>
        jobs.value.filter((job) =>
            [
                "queued",
                "resolving",
                "downloading",
                "validating",
                "importing",
            ].includes(job.status),
        ).length,
);

const urlTrack = computed((): OnlineRow | null => {
    const audioUrl = urlForm.value.audio_url.trim();
    if (audioUrl === "" || !/^https?:\/\//i.test(audioUrl)) {
        return null;
    }

    let title = urlForm.value.title.trim();
    if (title === "") {
        try {
            const path = new URL(audioUrl).pathname;
            title = decodeURIComponent(path.split("/").pop() ?? "").replace(
                /\.[a-z0-9]+$/i,
                "",
            );
        } catch {
            title = "";
        }
    }

    if (title === "") {
        return null;
    }

    return {
        source: "url",
        source_id: audioUrl,
        title,
        artist: urlForm.value.artist.trim(),
        album: urlForm.value.album.trim(),
        year: "",
        genre: "",
        license: "",
        source_page: "",
        audio_url: audioUrl,
        cover_url: "",
        duration_seconds: 0,
        size_bytes: 0,
    };
});

const importableCount = computed(
    (): number => selectedRows.value.length + (urlTrack.value ? 1 : 0),
);

const sourceLabel = (source: string): string => {
    if (source === "archive") {
        return $gettext("Internet Archive");
    }
    if (source === "jamendo") {
        return $gettext("Jamendo");
    }
    if (source === "spotify") {
        return "Spotify";
    }
    if (source === "youtube") {
        return "YouTube";
    }

    return $gettext("URL");
};

const licenseLabel = (license: string): string => {
    if (license.length > 24) {
        return $gettext("licença");
    }

    return license;
};

const formatDuration = (seconds: number): string => {
    const value = Math.max(0, Math.round(seconds));
    const minutes = Math.floor(value / 60);
    const rest = value % 60;

    return `${minutes}:${rest.toString().padStart(2, "0")}`;
};

const statusLabel = (status: string): string => {
    const labels: Record<string, string> = {
        queued: $gettext("Na fila"),
        resolving: $gettext("Resolvendo"),
        downloading: $gettext("Baixando"),
        validating: $gettext("Validando"),
        importing: $gettext("Importando"),
        done: $gettext("Importado"),
        duplicate: $gettext("Já existe"),
        quality: $gettext("Qualidade"),
        match_failed: $gettext("Match incerto"),
        error: $gettext("Erro"),
    };

    return labels[status] ?? status;
};

const statusClass = (status: string): string => {
    if (status === "done") {
        return "is-ok";
    }
    if (["duplicate", "quality", "match_failed"].includes(status)) {
        return "is-warn";
    }
    if (status === "error") {
        return "is-danger";
    }

    return "";
};

const messageLabel = (message: string): string => {
    const labels: Record<string, string> = {
        spotify_not_configured: $gettext("Spotify não configurado."),
        spotify_premium_required: $gettext(
            "O app do Spotify exige Premium ativo na conta dona. Após assinar, pode levar algumas horas para liberar.",
        ),
        spotify_access_denied: $gettext(
            "Acesso negado pelo Spotify para este app.",
        ),
        spotify_unauthorized: $gettext(
            "Credenciais do Spotify inválidas ou expiradas.",
        ),
        spotify_auth_failed: $gettext("Credenciais do Spotify inválidas."),
        spotify_not_found: $gettext("Link do Spotify não encontrado."),
        spotify_rate_limited: $gettext(
            "Spotify limitou as requisições. Tente novamente.",
        ),
        ytdlp_missing: $gettext(
            "Resolvedor de áudio não instalado no servidor.",
        ),
        ytdlp_bot_check: $gettext(
            "O YouTube bloqueou o download por verificação anti-bot (cookie ausente ou expirado). Clique em ⚙ Configurações no topo desta janela e cole um cookies.txt atualizado do YouTube.",
        ),
        ytdlp_no_audio: $gettext("Áudio não encontrado para esta faixa."),
        ytdlp_failed: $gettext("Falha ao baixar o áudio."),
        duration_mismatch: $gettext("Duração não confere com a faixa."),
        download_failed: $gettext("Falha no download."),
        download_empty: $gettext("Download vazio."),
        file_too_large: $gettext("Arquivo maior que o limite."),
        blocked_url: $gettext("URL bloqueada por segurança."),
        host_not_allowed: $gettext("Host não permitido para esta fonte."),
        invalid_url: $gettext("URL inválida."),
        invalid_track: $gettext("Faixa inválida."),
        storage_full: $gettext("Sem espaço no storage da estação."),
        media_processing_failed: $gettext(
            "O sistema não conseguiu processar este áudio.",
        ),
        convert_failed: $gettext("Falha na conversão do áudio."),
        probe_failed: $gettext("O sistema não conseguiu validar este áudio."),
        import_failed: $gettext(
            "Falha ao importar (erro interno do servidor; veja o log).",
        ),
        no_tracks: $gettext("Nenhuma faixa selecionada."),
        too_many_tracks: $gettext("Muitas faixas de uma vez."),
        invalid_spotify_url: $gettext("Link do Spotify inválido."),
        search_failed: $gettext("A busca falhou nesta fonte."),
        invalid_provider: $gettext("Fonte inválida."),
        invalid_value: $gettext("Valor inválido."),
    };

    return labels[message] ?? message;
};

const setError = (error: unknown): void => {
    const data = (
        error as { response?: { data?: { error?: string; detail?: string } } }
    )?.response?.data;
    const code = data?.error;

    errorText.value = code ? messageLabel(code) : $gettext("Operação falhou.");
    errorDetail.value = typeof data?.detail === "string" ? data.detail : "";
};

const open = (initialQuery?: string): void => {
    errorText.value = "";
    errorDetail.value = "";
    targetDirectory.value = props.currentDirectory;
    visible.value = true;
    void Promise.all([loadSettings(), loadDirectories()]);

    if (typeof initialQuery === "string" && initialQuery.trim().length >= 2) {
        activeTab.value = "search";
        searchQuery.value = initialQuery.trim();
        void nextTick(() => doSearch());
    }
};

const close = (): void => {
    visible.value = false;
    stopPolling();
};

const onKeydown = (event: KeyboardEvent): void => {
    if (event.key === "Escape" && visible.value) {
        close();
    }
};

const loadSettings = async (): Promise<void> => {
    try {
        const response = await axiosSilent.get(`${props.apiBase}/settings`);
        settings.value = response.data;
    } catch {
        // Settings are optional for the import flow.
    }
};

const loadDirectories = async (): Promise<void> => {
    try {
        const response = await axiosSilent.get(props.listDirectoriesUrl, {
            params: { currentDirectory: props.currentDirectory },
        });
        directories.value = (response.data.rows ?? []) as DirectoryRow[];
    } catch {
        directories.value = [];
    }
};

const doSearch = async (): Promise<void> => {
    const query = searchQuery.value.trim();
    if (query.length < 2) {
        return;
    }

    searchLoading.value = true;
    errorText.value = "";
    errorDetail.value = "";

    try {
        const response = await axiosSilent.get(`${props.apiBase}/search`, {
            params: { q: query },
        });

        rows.value = (response.data.rows ?? []) as OnlineRow[];
        searchSources.value = (response.data.sources ?? []) as SourceState[];
        selectedKeys.value = [];

        const errors = (response.data.errors ?? {}) as Record<string, string>;
        const failed = Object.keys(errors);
        if (failed.length > 0 && rows.value.length === 0) {
            errorText.value = failed
                .map(
                    (source) =>
                        `${sourceLabel(source)}: ${messageLabel(errors[source])}`,
                )
                .join(" · ");
        }
    } catch (error) {
        setError(error);
    } finally {
        searchLoading.value = false;
    }
};

const doSpotify = async (): Promise<void> => {
    const url = spotifyUrl.value.trim();
    if (url === "") {
        return;
    }

    spotifyLoading.value = true;
    errorText.value = "";
    errorDetail.value = "";

    try {
        const response = await axiosSilent.post(`${props.apiBase}/spotify`, {
            url,
        });
        rows.value = (response.data.rows ?? []) as OnlineRow[];
        selectedKeys.value = [];

        if (rows.value.length === 0) {
            errorText.value = $gettext("Nenhuma faixa encontrada neste link.");
        }
    } catch (error) {
        setError(error);
    } finally {
        spotifyLoading.value = false;
    }
};

const toggleRow = (row: OnlineRow): void => {
    const key = rowKey(row);
    if (selectedKeys.value.includes(key)) {
        selectedKeys.value = selectedKeys.value.filter(
            (value) => value !== key,
        );

        return;
    }

    selectedKeys.value = [...selectedKeys.value, key];
};

const toggleAll = (): void => {
    selectedKeys.value = allSelected.value ? [] : rows.value.map(rowKey);
};

const doImport = async (): Promise<void> => {
    const tracks = [...selectedRows.value.map((row) => ({ ...row }))];
    if (urlTrack.value) {
        tracks.push({ ...urlTrack.value });
    }

    if (tracks.length === 0) {
        return;
    }

    importing.value = true;
    errorText.value = "";
    errorDetail.value = "";

    try {
        const response = await axiosSilent.post(`${props.apiBase}/import`, {
            tracks,
            target_directory: targetDirectory.value.trim(),
            playlist_ids: selectedPlaylists.value,
        });

        const created = (response.data.jobs ?? []) as JobRow[];
        jobs.value = [...created, ...jobs.value];

        await nextTick();
        jobsSection.value?.scrollIntoView({
            behavior: "smooth",
            block: "nearest",
        });
        jobsSection.value?.focus({ preventScroll: true });

        const failed = (response.data.errors ?? []) as { error: string }[];
        if (failed.length > 0) {
            errorText.value = failed
                .map((item) => messageLabel(item.error))
                .join(" · ");
        }

        selectedKeys.value = [];
        if (urlForm.value.audio_url.trim() !== "") {
            urlForm.value = { audio_url: "", title: "", artist: "", album: "" };
        }

        const pending = created.filter((job) => job.status === "queued");
        if (pending.length > 0) {
            startPolling(pending.map((job) => job.id));
        } else {
            notifySuccess($gettext("Nenhuma faixa nova para importar."));
            emit("relist");
        }
    } catch (error) {
        setError(error);
    } finally {
        importing.value = false;
    }
};

const startPolling = (ids: string[]): void => {
    stopPolling();
    hadActiveJobs = true;

    const refresh = async (): Promise<void> => {
        try {
            const response = await axiosSilent.get(`${props.apiBase}/jobs`, {
                params: { ids: ids.join(",") },
            });

            const updated = (response.data.jobs ?? []) as JobRow[];
            if (updated.length === 0) {
                return;
            }

            const byId = new Map(updated.map((job) => [job.id, job]));
            jobs.value = jobs.value.map((job) => byId.get(job.id) ?? job);

            if (response.data.active > 0) {
                hadActiveJobs = true;

                return;
            }

            stopPolling();

            if (hadActiveJobs) {
                const done = jobs.value.filter(
                    (job) => job.status === "done",
                ).length;
                const errors = jobs.value.filter(
                    (job) => job.status === "error",
                ).length;

                if (errors > 0) {
                    notifyError($gettext("Importação concluída com erros."));
                } else {
                    notifySuccess(
                        $gettext("Importação concluída:") +
                            " " +
                            done +
                            " " +
                            $gettext("faixa(s)."),
                    );
                }

                emit("relist");
            }
        } catch {
            // Keep polling quietly; the next tick retries.
        }
    };

    void refresh();
    pollTimer = setInterval(() => {
        void refresh();
    }, 2500);
};

const stopPolling = (): void => {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
};

onMounted(() => {
    window.addEventListener("keydown", onKeydown);
});

onUnmounted(() => {
    $previewAudio.value?.pause();
    window.removeEventListener("keydown", onKeydown);
    stopPolling();
});

const saveKey = async (provider: string, value: string): Promise<void> => {
    if (value.trim() === "") {
        errorText.value = $gettext("Preencha o valor antes de salvar.");

        return;
    }

    try {
        await axiosSilent.put(`${props.apiBase}/settings`, {
            provider,
            value,
        });

        if (provider === "jamendo_client_id") {
            keys.value.jamendo = "";
        }

        await loadSettings();
        notifySuccess($gettext("Configuração salva."));
        errorText.value = "";
    } catch (error) {
        setError(error);
    }
};

const saveYouTubeCookies = async (remove: boolean): Promise<void> => {
    if (!remove && youtubeCookies.value.trim() === "") {
        errorText.value = $gettext(
            "Cole o conteúdo do cookies.txt antes de salvar.",
        );

        return;
    }

    try {
        await axiosSilent.put(`${props.apiBase}/settings`, {
            provider: "youtube_cookies",
            value: remove ? "" : youtubeCookies.value,
            remove,
        });
        youtubeCookies.value = "";
        await loadSettings();
        notifySuccess($gettext("Configuração salva."));
        errorText.value = "";
    } catch (error) {
        setError(error);
    }
};

const saveSpotify = async (): Promise<void> => {
    const id = keys.value.spotifyId.trim();
    const secret = keys.value.spotifySecret.trim();

    if (id === "" && secret === "") {
        errorText.value = $gettext(
            "Preencha client_id e client_secret do Spotify.",
        );

        return;
    }

    try {
        if (id !== "") {
            await axiosSilent.put(`${props.apiBase}/settings`, {
                provider: "spotify_client_id",
                value: id,
            });
        }

        if (secret !== "") {
            await axiosSilent.put(`${props.apiBase}/settings`, {
                provider: "spotify_client_secret",
                value: secret,
            });
        }

        keys.value.spotifySecret = "";
        await loadSettings();
        notifySuccess($gettext("Configuração salva."));
        errorText.value = "";
    } catch (error) {
        setError(error);
    }
};

defineExpose({ open, close });
</script>

<style scoped>
.mcast-online-modal {
    background: rgba(3, 7, 18, 0.72);
    z-index: 1085;
    backdrop-filter: blur(2px);
}

.mcast-online-shell {
    background: var(--mc-surface);
    border: 1px solid var(--mc-border);
    border-radius: 16px;
    box-shadow: var(--mc-shadow);
    overflow: hidden;
    color: var(--mc-text);
    display: flex;
    flex-direction: column;
    max-height: calc(100dvh - 1.5rem);
}

.mcast-online-head {
    display: flex;
    align-items: flex-start;
    gap: 0.85rem;
    padding: 1rem 1.25rem 0.9rem;
    border-bottom: 1px solid var(--mc-border);
}

.mcast-online-head-icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    background: var(--mc-primary-soft);
    font-size: 1.05rem;
    flex-shrink: 0;
}

.mcast-online-title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
    letter-spacing: -0.01em;
}

.mcast-online-subtitle {
    margin: 0.15rem 0 0;
    font-size: 0.78rem;
    color: var(--mc-muted);
}

.mcast-online-tabs {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.35rem;
    padding: 0.65rem 1.25rem;
    border-bottom: 1px solid var(--mc-border);
    background: var(--mc-surface-2);
}

.mcast-online-tab,
.mcast-online-settings-toggle {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: 1px solid transparent;
    background: transparent;
    color: var(--mc-muted);
    font-size: 0.8rem;
    font-weight: 600;
    padding: 0.4rem 0.7rem;
    border-radius: 9px;
    transition: background-color 0.12s ease, color 0.12s ease;
}

.mcast-online-tab:hover,
.mcast-online-settings-toggle:hover {
    color: var(--mc-text);
    background: var(--mc-surface);
}

.mcast-online-tab.is-active,
.mcast-online-settings-toggle.is-active {
    background: var(--mc-primary-soft);
    color: var(--mc-primary);
    border-color: var(--mc-border);
}

.mcast-online-alert {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
    margin: 0.75rem 1.25rem 0;
    padding: 0.6rem 0.8rem;
    border-radius: 10px;
    background: rgba(220, 38, 38, 0.12);
    border: 1px solid rgba(220, 38, 38, 0.38);
    font-size: 0.82rem;
    line-height: 1.35;
}

.mcast-online-alert-icon {
    flex-shrink: 0;
}

.mcast-online-alert-detail {
    display: block;
    margin-top: 0.15rem;
    font-size: 0.72rem;
    opacity: 0.72;
}

.mcast-online-settings {
    margin: 0.75rem 1.25rem 0;
    padding: 0.8rem;
    border: 1px solid var(--mc-border);
    border-radius: 12px;
    background: var(--mc-surface-2);
    display: grid;
    gap: 0.65rem;
}

.mcast-online-field {
    display: grid;
    gap: 0.3rem;
}

.mcast-online-label {
    display: flex;
    align-items: center;
    gap: 0.4rem;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--mc-muted);
    text-transform: uppercase;
    letter-spacing: 0.03em;
}

.mcast-online-inline {
    display: flex;
    gap: 0.4rem;
    align-items: center;
}

.mcast-online-input {
    background: var(--mc-surface);
    border: 1px solid var(--mc-border);
    color: var(--mc-text);
    border-radius: 9px;
    font-size: 0.82rem;
}

.mcast-online-input:focus {
    background: var(--mc-surface);
    border-color: var(--mc-primary);
    color: var(--mc-text);
    box-shadow: 0 0 0 3px var(--mc-primary-soft);
}

.mcast-online-input::placeholder {
    color: var(--mc-muted);
    opacity: 0.8;
}

.mcast-online-btn {
    background: var(--mc-surface);
    border: 1px solid var(--mc-border);
    color: var(--mc-text);
    font-size: 0.78rem;
    font-weight: 600;
    border-radius: 9px;
    padding: 0.4rem 0.8rem;
    white-space: nowrap;
}

.mcast-online-btn:hover {
    background: var(--mc-surface-2);
    color: var(--mc-text);
}

.mcast-online-btn.is-primary {
    background: var(--mc-primary);
    border-color: var(--mc-primary);
    color: #fff;
}

.mcast-online-btn.is-primary:hover {
    background: var(--mc-primary-hover);
    border-color: var(--mc-primary-hover);
}

.mcast-online-btn:disabled {
    opacity: 0.55;
}

.mcast-online-hint {
    font-size: 0.72rem;
    color: var(--mc-muted);
    margin-top: 0.4rem;
}

.mcast-online-note {
    margin-top: 0.5rem;
    font-size: 0.78rem;
    padding: 0.5rem 0.7rem;
    border-radius: 9px;
    border: 1px dashed var(--mc-border);
    color: var(--mc-muted);
}

.mcast-online-body {
    padding: 0.9rem 1.25rem 1rem;
    display: grid;
    gap: 0.7rem;
    flex: 1 1 auto;
    min-height: 0;
    overflow-y: auto;
}

.mcast-online-pane {
    display: grid;
    gap: 0;
}

.mcast-online-grid2 {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.4rem;
}

.mcast-online-results-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.76rem;
    color: var(--mc-muted);
    padding-top: 0.2rem;
}

.mcast-online-results-head strong {
    color: var(--mc-text);
}

.mcast-online-link {
    border: 0;
    background: transparent;
    color: var(--mc-primary);
    font-size: 0.76rem;
    font-weight: 600;
    padding: 0;
}

.mcast-online-link:hover {
    color: var(--mc-primary-hover);
    text-decoration: underline;
}

.mcast-online-results {
    border: 1px solid var(--mc-border);
    border-radius: 12px;
    overflow: visible;
    background: var(--mc-surface);
}

.mcast-online-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 0.35rem;
    padding: 1.6rem 1rem;
    color: var(--mc-muted);
    font-size: 0.8rem;
}

.mcast-online-empty span:first-child {
    font-size: 1.4rem;
}

.mcast-online-row {
    display: flex;
    align-items: center;
    gap: 0.7rem;
    padding: 0.55rem 0.75rem;
    border-bottom: 1px solid var(--mc-border);
    cursor: pointer;
    margin: 0;
    transition: background-color 0.12s ease;
}

.mcast-online-row:last-child {
    border-bottom: 0;
}

.mcast-online-row:hover {
    background: var(--mc-surface-2);
}

.mcast-online-row.is-selected {
    background: var(--mc-primary-soft);
}

.mcast-online-play {
    width: 30px;
    height: 30px;
    flex: 0 0 30px;
    border-radius: 50%;
    border: 1px solid var(--mc-border);
    background: var(--mc-surface-2);
    color: var(--mc-primary);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
    line-height: 1;
    padding: 0;
    cursor: pointer;
}
.mcast-online-play:hover:not(:disabled) {
    border-color: var(--mc-primary);
    background: var(--mc-primary-soft);
}
.mcast-online-play:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}

.mcast-online-cover {
    width: 44px;
    height: 44px;
    border-radius: 8px;
    object-fit: cover;
    background: var(--mc-surface-2);
    border: 1px solid var(--mc-border);
    flex-shrink: 0;
}

.mcast-online-cover.is-empty {
    display: grid;
    place-items: center;
    color: var(--mc-muted);
    font-size: 1rem;
}

.mcast-online-row-title {
    font-size: 0.84rem;
    font-weight: 600;
    color: var(--mc-text);
}

.mcast-online-row-sub {
    font-size: 0.74rem;
    color: var(--mc-muted);
}

.mcast-online-row-meta {
    display: flex;
    align-items: center;
    gap: 0.3rem;
    flex-shrink: 0;
}

.mcast-chip {
    display: inline-flex;
    align-items: center;
    font-size: 0.68rem;
    font-weight: 600;
    padding: 0.1rem 0.45rem;
    border-radius: 999px;
    background: var(--mc-surface-2);
    border: 1px solid var(--mc-border);
    color: var(--mc-muted);
    white-space: nowrap;
}

.mcast-chip.is-ok {
    background: var(--mc-live-soft);
    border-color: transparent;
    color: var(--mc-live);
}

.mcast-chip.is-warn {
    background: rgba(245, 158, 11, 0.14);
    border-color: transparent;
    color: #f59e0b;
}

.mcast-chip.is-danger {
    background: rgba(220, 38, 38, 0.14);
    border-color: transparent;
    color: #f87171;
}

.mcast-chip.is-source {
    background: var(--mc-primary-soft);
    border-color: transparent;
    color: var(--mc-primary);
}

.mcast-online-jobs {
    border: 1px solid var(--mc-border);
    border-radius: 12px;
    background: var(--mc-surface-2);
    padding: 0.65rem 0.75rem;
    display: grid;
    gap: 0.4rem;
    outline: none;
}

.mcast-online-status {
    flex: 0 0 auto;
    margin: 0 1.25rem 0.75rem;
    max-height: 26vh;
    overflow-y: auto;
}

.mcast-online-jobs:focus-visible {
    border-color: var(--mc-primary);
    box-shadow: 0 0 0 3px var(--mc-primary-soft);
}

.mcast-online-jobs-head {
    display: flex;
    justify-content: space-between;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--mc-muted);
}

.mcast-online-job {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    font-size: 0.76rem;
    padding: 0.15rem 0;
}

.mcast-online-job-detail {
    font-size: 0.78rem;
    color: var(--mc-muted);
    flex-basis: 100%;
    padding: 0.15rem 0.1rem 0;
    line-height: 1.35;
}

.mcast-online-job-detail.is-error {
    color: #f87171;
}

.mcast-online-job {
    display: flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
    padding: 0.45rem 0.55rem;
    border-radius: 8px;
    background: var(--mc-surface);
    border: 1px solid transparent;
}

.mcast-online-job.is-error {
    border-color: rgba(220, 38, 38, 0.45);
    background: rgba(220, 38, 38, 0.08);
}

.mcast-online-job.is-done {
    border-color: rgba(34, 197, 94, 0.35);
    background: rgba(34, 197, 94, 0.07);
}

.mcast-online-foot {
    display: grid;
    grid-template-columns: minmax(170px, 0.7fr) minmax(320px, 1.8fr) auto;
    gap: 1rem;
    align-items: start;
    padding: 1rem 1.25rem 1.15rem;
    border-top: 1px solid var(--mc-border);
    background: linear-gradient(180deg, rgba(15, 23, 42, 0.72), rgba(15, 23, 42, 0.96));
    flex: 0 0 auto;
}

.mcast-online-plays-box {
    display: flex;
    flex-wrap: wrap;
    gap: 0.35rem;
    max-height: 280px;
    overflow-y: auto;
    padding: 0.5rem;
    border-radius: 10px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid rgba(148, 163, 184, 0.18);
}

.mcast-online-play-pill {
    display: inline-flex;
    align-items: center;
    max-width: 170px;
    padding: 0.22rem 0.6rem;
    border-radius: 999px;
    font-size: 0.74rem;
    font-weight: 500;
    color: rgba(226, 232, 240, 0.85);
    background: rgba(148, 163, 184, 0.12);
    border: 1px solid rgba(148, 163, 184, 0.22);
    cursor: pointer;
    user-select: none;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}

.mcast-online-play-pill:hover {
    background: rgba(148, 163, 184, 0.22);
}

.mcast-online-play-pill.is-checked {
    background: rgba(249, 115, 22, 0.22);
    border-color: rgba(249, 115, 22, 0.7);
    color: #fdba74;
    font-weight: 600;
}

.mcast-online-import {
    align-self: end;
    min-height: 40px;
    padding: 0.5rem 1.15rem !important;
    border-radius: 10px !important;
    font-weight: 600 !important;
    box-shadow: 0 6px 18px rgba(249, 115, 22, 0.25);
}

.mcast-online-dest,
.mcast-online-plays {
    display: grid;
    gap: 0.3rem;
    min-width: 0;
}

.mcast-online-import {
    background: var(--mc-primary);
    border: 1px solid var(--mc-primary);
    color: #fff;
    font-size: 0.84rem;
    font-weight: 700;
    border-radius: 10px;
    padding: 0.55rem 1.1rem;
    white-space: nowrap;
}

.mcast-online-import:hover:not(:disabled) {
    background: var(--mc-primary-hover);
    border-color: var(--mc-primary-hover);
    color: #fff;
}

.mcast-online-import:disabled {
    opacity: 0.5;
}

.mcast-online-import span {
    display: inline-block;
    min-width: 1.1rem;
    margin-left: 0.25rem;
    padding: 0 0.3rem;
    border-radius: 999px;
    background: rgba(0, 0, 0, 0.22);
    font-size: 0.76rem;
}

@media (max-width: 767px) {
    .mcast-online-foot {
        grid-template-columns: 1fr;
        align-items: stretch;
    }

    .mcast-online-grid2 {
        grid-template-columns: 1fr;
    }

    .mcast-online-row-meta {
        display: none;
    }

    .mcast-online-body {
        max-height: 55vh;
    }
}
</style>
