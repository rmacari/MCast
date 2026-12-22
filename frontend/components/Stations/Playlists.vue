<template>
    <section
        class="card mcast-playlists-card"
        role="region"
        aria-labelledby="hdr_playlists"
    >
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h2
                    id="hdr_playlists"
                    class="card-title m-0 fs-5 fw-bold"
                >
                    {{ $gettext('Playlists') }}
                </h2>
                <span
                    v-if="stationData.timezone"
                    class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary fw-normal px-2 py-1"
                    :title="$gettext('Fuso horário da estação')"
                >
                    🕒 {{ stationData.timezone }}
                </span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="dropdown">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary dropdown-toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        {{ $gettext('Importar / Exportar') }}
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <button
                                type="button"
                                class="dropdown-item d-flex align-items-center gap-2"
                                @click="doImportPlaylistConfig"
                            >
                                <icon-bi-cloud-upload />
                                {{ $gettext('Importar configuração (JSON)') }}
                            </button>
                        </li>
                        <li>
                            <a
                                class="dropdown-item d-flex align-items-center gap-2"
                                :href="exportPlaylistsConfigUrl"
                                target="_blank"
                            >
                                <icon-bi-cloud-download />
                                {{ $gettext('Exportar todas (JSON)') }}
                            </a>
                        </li>
                    </ul>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary fw-semibold"
                    @click="openProgramBuilder()"
                >
                    🎙️ + {{ $gettext('Novo Programa') }}
                </button>
                <add-button
                    :text="$gettext('Nova Playlist')"
                    @click="doCreate"
                />
            </div>
        </div>

        <div class="card-body pt-2">
            <tabs
                content-class="mt-3"
                destroy-on-hide
            >
                <tab
                    id="all_playlists"
                    :label="$gettext('All Playlists')"
                >
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-3 border-bottom">
                        <div class="d-flex flex-wrap gap-1">
                            <button
                                v-for="pill in filterPills"
                                :key="pill.key"
                                type="button"
                                class="btn btn-sm rounded-pill px-3 mcast-filter-pill"
                                :class="activeFilter === pill.key ? 'btn-dark' : 'btn-outline-secondary'"
                                @click="activeFilter = pill.key"
                            >
                                {{ pill.label }}
                                <span class="ms-1 opacity-75">({{ pill.count }})</span>
                            </button>
                        </div>

                        <div class="d-flex align-items-center gap-2">
                            <input
                                v-model="searchQuery"
                                type="search"
                                class="form-control form-control-sm"
                                style="min-width: 220px;"
                                :placeholder="$gettext('Buscar playlist...')"
                            >
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary"
                                :disabled="isLoading"
                                :title="$gettext('Atualizar lista')"
                                @click="relist"
                            >
                                ↻
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="isLoading && allPlaylists.length === 0"
                        class="text-center py-5 text-muted"
                    >
                        <div class="spinner-border spinner-border-sm me-2" />
                        {{ $gettext('Carregando playlists...') }}
                    </div>

                    <div
                        v-else-if="filteredPlaylists.length === 0"
                        class="text-center py-5 text-muted"
                    >
                        {{ $gettext('Nenhuma playlist encontrada com este filtro.') }}
                    </div>

                    <div
                        v-else
                        class="mcast-pl-list"
                    >
                        <div
                            v-for="(item, pIdx) in filteredPlaylists"
                            :key="item.id"
                            class="mcast-pl-row"
                            :class="{ 'is-disabled': !item.is_enabled }"
                        >
                            <div class="mcast-pl-switch">
                                <div class="form-check form-switch m-0">
                                    <input
                                        class="form-check-input"
                                        type="checkbox"
                                        role="switch"
                                        :checked="item.is_enabled"
                                        :title="item.is_enabled ? $gettext('Ativa — clique para desativar') : $gettext('Desativada — clique para ativar')"
                                        @change="onToggleRow(item)"
                                    >
                                </div>
                            </div>

                            <div class="mcast-pl-info">
                                <div class="fw-semibold mcast-pl-name">
                                    {{ item.name }}
                                </div>
                                <div
                                    v-if="item.description"
                                    class="small text-muted text-truncate"
                                    style="max-width: 380px;"
                                >
                                    {{ item.description }}
                                </div>
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    <span
                                        v-if="getPlaylistCategory(item) === 'program'"
                                        class="mcast-tag mcast-tag-purple"
                                    >
                                        {{ item.program_config?.mode === 'composed' ? $gettext('Programa Montado') : (item.program_config?.mode === 'recorded' ? $gettext('Programa Gravado') : $gettext('Programa')) }}
                                    </span>
                                    <span
                                        v-else-if="getPlaylistCategory(item) === 'jingle'"
                                        class="mcast-tag mcast-tag-orange"
                                    >
                                        {{ $gettext('Vinhetas') }}
                                    </span>
                                    <span
                                        v-else-if="getPlaylistCategory(item) === 'commercial'"
                                        class="mcast-tag mcast-tag-amber"
                                    >
                                        {{ $gettext('Comerciais') }}
                                    </span>
                                    <span
                                        v-else
                                        class="mcast-tag mcast-tag-blue"
                                    >
                                        {{ $gettext('Músicas') }}
                                    </span>
                                    <span
                                        v-if="item.is_jingle"
                                        class="mcast-tag mcast-tag-gray"
                                    >
                                        {{ $gettext('Modo Jingle') }}
                                    </span>
                                    <span
                                        v-if="item.source === 'remote_url'"
                                        class="mcast-tag mcast-tag-gray"
                                    >
                                        {{ $gettext('URL Remota') }}
                                    </span>
                                    <span
                                        v-else-if="item.source === 'playlists'"
                                        class="mcast-tag mcast-tag-gray"
                                    >
                                        {{ $gettext('Grupo') }}
                                    </span>
                                    <span
                                        v-if="item.order === 'sequential'"
                                        class="mcast-tag mcast-tag-gray"
                                    >
                                        {{ $gettext('Sequencial') }}
                                    </span>
                                    <span
                                        v-if="item.include_in_on_demand"
                                        class="mcast-tag mcast-tag-gray"
                                    >
                                        {{ $gettext('On-Demand') }}
                                    </span>
                                    <button
                                        v-if="item.playlist_groups && item.playlist_groups.length > 0"
                                        type="button"
                                        class="mcast-tag mcast-tag-gray border-0"
                                        @click="doShowMemberships(item.links.self)"
                                    >
                                        {{ $gettext('Em %{n} grupo(s)', { n: item.playlist_groups.length }) }}
                                    </button>
                                </div>
                            </div>
                            <div class="mcast-pl-sched">
                                <div
                                    v-if="formatSchedulePrimary(item)"
                                    class="fw-medium small"
                                >
                                    {{ formatSchedulePrimary(item) }}
                                </div>
                                <div
                                    v-if="formatScheduleSub(item)"
                                    class="small text-muted"
                                    style="font-size: .76rem;"
                                >
                                    {{ formatScheduleSub(item) }}
                                </div>
                            </div>

                            <div class="mcast-pl-tracks">
                                <template v-if="item.source === 'songs'">
                                    <router-link
                                        class="fw-semibold text-decoration-none"
                                        :to="{
                                            name: 'stations:files:index',
                                            params: {
                                                path: 'playlist:' + item.short_name
                                            }
                                        }"
                                    >
                                        {{ item.num_songs }} {{ item.num_songs === 1 ? $gettext('faixa') : $gettext('faixas') }}
                                    </router-link>
                                    <div class="small text-muted" style="font-size: .76rem;">
                                        {{ formatCompactDuration(item.total_length) }}
                                    </div>
                                </template>
                                <template v-else-if="item.source === 'playlists'">
                                    <button
                                        v-if="item.playlists && item.playlists.length > 0"
                                        type="button"
                                        class="btn btn-link btn-sm p-0 fw-semibold text-decoration-none"
                                        @click="doShowMembers(item.links.self)"
                                    >
                                        {{ item.playlists.length }} {{ $gettext('playlists') }}
                                    </button>
                                    <span v-else class="small text-muted">0 {{ $gettext('playlists') }}</span>
                                </template>
                                <span v-else class="small text-muted">—</span>
                            </div>

                            <div class="mcast-pl-actions">
                                <button
                                    v-if="item.source === 'songs' && item.num_songs > 0"
                                    type="button"
                                    class="btn btn-sm mcast-btn-play"
                                    :disabled="queuingPlaylistId === item.id"
                                    :title="$gettext('Incluir 1 áudio desta playlist como próximo na fila ao vivo')"
                                    @click="doPlayOnce(item.id)"
                                >
                                    {{ queuingPlaylistId === item.id ? '...' : '▶ ' + $gettext('Na Fila') }}
                                </button>
                                <button
                                    v-if="item.program_config?.mode"
                                    type="button"
                                    class="btn btn-sm btn-outline-primary"
                                    @click="openProgramBuilder(item)"
                                >
                                    🎙️ {{ $gettext('Programa') }}
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-outline-secondary"
                                    @click="doEdit(item.links.self)"
                                >
                                    {{ $gettext('Edit') }}
                                </button>
                                <div
                                    class="dropdown"
                                    :class="{ dropup: pIdx >= filteredPlaylists.length - 3 && filteredPlaylists.length > 3 }"
                                >
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary px-2"
                                        data-bs-toggle="dropdown"
                                        data-bs-boundary="viewport"
                                        aria-expanded="false"
                                        :title="$gettext('Mais ações')"
                                    >
                                        ⋯
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                        <li v-if="item.links.order && item.source !== 'playlists'">
                                            <button type="button" class="dropdown-item" @click="doReorder(item.links.order)">
                                                {{ $gettext('Reorder') }}
                                            </button>
                                        </li>
                                        <li v-if="item.links.order && item.source === 'playlists'">
                                            <button type="button" class="dropdown-item" @click="doGroupReorder(item.links.members, item.playlists)">
                                                {{ $gettext('Reorder') }}
                                            </button>
                                        </li>
                                        <li v-if="item.links.reshuffle">
                                            <button type="button" class="dropdown-item" @click="doModify(item.links.reshuffle)">
                                                {{ $gettext('Reshuffle') }}
                                            </button>
                                        </li>
                                        <li v-if="item.links.queue">
                                            <button type="button" class="dropdown-item" @click="doQueue(item.links.queue)">
                                                {{ $gettext('Playback Queue') }}
                                            </button>
                                        </li>
                                        <li v-if="item.links.applyto">
                                            <button type="button" class="dropdown-item" @click="doApplyTo(item.links.applyto)">
                                                {{ $gettext('Apply to Folders') }}
                                            </button>
                                        </li>
                                        <li v-if="item.links.import">
                                            <button type="button" class="dropdown-item" @click="doImport(item.links.import)">
                                                {{ $gettext('Import from PLS/M3U') }}
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item" @click="doClone(item.name, item.links.clone, item.source === 'playlists')">
                                                {{ $gettext('Duplicate') }}
                                            </button>
                                        </li>
                                        <template v-if="item.source !== 'playlists' && item.links.export">
                                            <li><hr class="dropdown-divider"></li>
                                            <li v-for="format in ['pls', 'm3u']" :key="format">
                                                <a class="dropdown-item" :href="item.links.export[format]" target="_blank">
                                                    {{ $gettext('Export %{format}', { format: format.toUpperCase() }) }}
                                                </a>
                                            </li>
                                        </template>
                                        <li v-if="item.links.export_config">
                                            <a class="dropdown-item" :href="item.links.export_config" target="_blank">
                                                {{ $gettext('Export JSON') }}
                                            </a>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li v-if="item.links.empty">
                                            <button type="button" class="dropdown-item text-warning" @click="doEmpty(item.links.empty)">
                                                {{ $gettext('Empty') }}
                                            </button>
                                        </li>
                                        <li>
                                            <button type="button" class="dropdown-item text-danger" @click="doDelete(item.links.self)">
                                                {{ $gettext('Delete') }}
                                            </button>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </tab>
                <playlist-grouping-tab
                    v-if="stationData.enablePlaylistGroups"
                    ref="$playlistGroupingTab"
                    :list-url="listUrl"
                />
                <schedule-view-tab
                    ref="$scheduleTab"
                    :schedule-url="scheduleUrl"
                    @click="doCalendarClick"
                />
            </tabs>
        </div>
    </section>

    <edit-modal
        ref="$editModal"
        :create-url="listUrl"
        @relist="() => relist()"
        @needs-restart="() => mayNeedRestart()"
    />
    <reorder-modal ref="$reorderModal" />
    <playlist-group-reorder-modal
        ref="$groupReorderModal"
        @relist="() => relist()"
    />
    <queue-modal ref="$queueModal" />
    <import-modal
        ref="$importModal"
        @relist="() => relist()"
    />
    <import-playlist-config-modal
        ref="$importPlaylistConfigModal"
        :import-url="importPlaylistsConfigUrl"
        @relist="() => relist()"
    />
    <clone-modal
        ref="$cloneModal"
        @relist="() => relist()"
        @needs-restart="() => mayNeedRestart()"
    />
    <apply-to-modal
        ref="$applyToModal"
        @relist="() => relist()"
    />
    <program-builder-modal
        ref="$programModal"
        :playlists="allPlaylists"
        @saved="onProgramSaved"
    />
</template>

<script setup lang="ts">
import { EventApi } from "@fullcalendar/vue3";
import { toRefs } from "@vueuse/core";
import { computed, onMounted, ref, useTemplateRef, watch } from "vue";
import AddButton from "~/components/Common/AddButton.vue";
import Tab from "~/components/Common/Tab.vue";
import Tabs from "~/components/Common/Tabs.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import ScheduleViewTab from "~/components/Stations/Common/ScheduleViewTab.vue";
import ApplyToModal from "~/components/Stations/Playlists/ApplyToModal.vue";
import CloneModal from "~/components/Stations/Playlists/CloneModal.vue";
import EditModal from "~/components/Stations/Playlists/EditModal.vue";
import ImportModal from "~/components/Stations/Playlists/ImportModal.vue";
import ImportPlaylistConfigModal from "~/components/Stations/Playlists/ImportPlaylistConfigModal.vue";
import PlaylistGroupingTab from "~/components/Stations/Playlists/PlaylistGroupingTab.vue";
import PlaylistGroupReorderModal from "~/components/Stations/Playlists/PlaylistGroupReorderModal.vue";
import ProgramBuilderModal from "~/components/Stations/Playlists/ProgramBuilderModal.vue";
import QueueModal from "~/components/Stations/Playlists/QueueModal.vue";
import ReorderModal from "~/components/Stations/Playlists/ReorderModal.vue";
import {
    PlaylistGroupAllowedRequests,
    StationPlaylistGroup,
} from "~/entities/ApiInterfaces.ts";
import {
    StationPlaylistEnriched,
    StationPlaylistGroupMemberEnriched,
} from "~/entities/StationPlaylist.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useConfirmAndDelete from "~/functions/useConfirmAndDelete";
import useHasEditModal from "~/functions/useHasEditModal";
import { useMayNeedRestart } from "~/functions/useMayNeedRestart";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import IconBiCloudDownload from "~icons/bi/cloud-download";
import IconBiCloudUpload from "~icons/bi/cloud-upload";

const { getStationApiUrl } = useApiRouter();
const listUrl = getStationApiUrl("/playlists");
const scheduleUrl = getStationApiUrl("/playlists/schedule");
const exportPlaylistsConfigUrl = getStationApiUrl("/playlists/export-config");
const importPlaylistsConfigUrl = getStationApiUrl("/playlists/import-config");

const { $gettext } = useTranslate();
const { axios } = useAxios();

const allPlaylists = ref<any[]>([]);
const isLoading = ref(false);
const activeFilter = ref<"all" | "active" | "music" | "program" | "jingle" | "commercial" | "disabled">("program");
const searchQuery = ref("");

const getPlaylistCategory = (p: any): "music" | "program" | "jingle" | "commercial" => {
    const cat = p?.category;
    if (cat === "program" || cat === "jingle" || cat === "commercial" || cat === "music") {
        return cat;
    }
    return p?.is_jingle ? "jingle" : "music";
};

const playlistNameById = (id: number): string => {
    const found = allPlaylists.value.find((p) => Number(p.id) === Number(id));
    return found ? found.name : `#${id}`;
};

const $programModal = useTemplateRef("$programModal");

const openProgramBuilder = (existing?: any) => {
    $programModal.value?.open(existing);
};

const onProgramSaved = () => {
    mayNeedRestart();
    relist();
};

const onToggleRow = async (item: any) => {
    if (item.program_config?.mode === "composed" && stationData.value?.id) {
        const { data } = await axios.put(
            `/api/station/${stationData.value.id}/playlist/${item.id}/toggle-program`,
        );
        mayNeedRestart();
        notifySuccess(data.message);
        relist();
        return;
    }
    await doModify(item.links.toggle);
};

const fetchPlaylists = async () => {
    isLoading.value = true;
    try {
        const { data } = await axios.get(listUrl.value, {
            params: { rowCount: -1 },
        });
        const rows = Array.isArray(data) ? data : (data.rows ?? []);
        allPlaylists.value = rows.sort((a: any, b: any) =>
            String(a.name ?? "").localeCompare(String(b.name ?? ""), "pt-BR"),
        );
    } finally {
        isLoading.value = false;
    }
};

onMounted(() => {
    void fetchPlaylists();
});

watch(listUrl, () => {
    void fetchPlaylists();
});

const filterPills = computed(() => {
    const list = allPlaylists.value;
    const activeCount = list.filter((p) => p.is_enabled).length;
    const disabledCount = list.filter((p) => !p.is_enabled).length;
    const pills: Array<{ key: "all" | "active" | "music" | "program" | "jingle" | "commercial" | "disabled"; label: string; count: number }> = [
        {
            key: "program",
            label: $gettext("Programas"),
            count: list.filter((p) => getPlaylistCategory(p) === "program").length,
        },
        {
            key: "music",
            label: $gettext("Músicas"),
            count: list.filter((p) => getPlaylistCategory(p) === "music").length,
        },
        {
            key: "jingle",
            label: $gettext("Vinhetas"),
            count: list.filter((p) => getPlaylistCategory(p) === "jingle").length,
        },
        {
            key: "commercial",
            label: $gettext("Comerciais"),
            count: list.filter((p) => getPlaylistCategory(p) === "commercial").length,
        },
    ];
    if (disabledCount > 0) {
        pills.push({ key: "disabled", label: $gettext("Inativas"), count: disabledCount });
    }
    pills.push({ key: "active", label: $gettext("Todos Ativos"), count: activeCount });
    pills.push({ key: "all", label: $gettext("Todas"), count: list.length });
    return pills;
});

const filteredPlaylists = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return allPlaylists.value.filter((p) => {
        if (q) {
            const hay = `${p.name ?? ""} ${p.description ?? ""}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        if (activeFilter.value === "active") return Boolean(p.is_enabled);
        if (activeFilter.value === "disabled") return !p.is_enabled;
        if (activeFilter.value !== "all") {
            return getPlaylistCategory(p) === activeFilter.value;
        }
        return true;
    });
});

const formatSchedulePrimary = (item: any): string => {
    if (!item.is_enabled) return $gettext("Desativada");
    if (getPlaylistCategory(item) === "program") return "";
    if (item.source === "remote_url") return $gettext("Stream Remoto");
    if (item.type === "default") return $gettext("Rotação Geral");
    if (item.type === "once_per_hour") {
        const min = String(item.play_per_hour_minute ?? 0).padStart(2, "0");
        return $gettext("A cada hora (min :%{min})", { min });
    }
    if (item.type === "once_per_x_minutes") {
        return $gettext("A cada %{minutes} min", { minutes: item.play_per_minutes });
    }
    if (item.type === "once_per_x_songs") {
        return $gettext("A cada %{songs} músicas", { songs: item.play_per_songs });
    }
    return $gettext("Personalizado");
};

const formatHhmm = (val: number): string => {
    const n = Number(val || 0);
    const h = Math.floor(n / 100);
    const m = n % 100;
    return `${String(h).padStart(2, "0")}:${String(m).padStart(2, "0")}`;
};

const formatScheduleItemsSummary = (items: any[]): string => {
    const dayNames: Record<number, string> = { 1: "Seg", 2: "Ter", 3: "Qua", 4: "Qui", 5: "Sex", 6: "Sáb", 7: "Dom" };
    return items
        .slice(0, 2)
        .map((s: any) => {
            const range = `${formatHhmm(s.start_time)}–${formatHhmm(s.end_time)}`;
            const days: number[] = Array.isArray(s.days) ? s.days.map(Number).filter((d: number) => d >= 1 && d <= 7) : [];
            if (days.length === 0 || days.length === 7) return `🕒 ${range} (Todos os dias)`;
            return `🕒 ${range} (${days.map((d) => dayNames[d] ?? d).join(", ")})`;
        })
        .join(" · ") + (items.length > 2 ? ` +${items.length - 2}` : "");
};

const formatScheduleSub = (item: any): string => {
    if (!item.is_enabled) return "";
    const parts: string[] = [];
    if (item.schedule_items?.length > 0) {
        parts.push(formatScheduleItemsSummary(item.schedule_items));
    }
    if (item.type === "default" && getPlaylistCategory(item) !== "program") {
        parts.push($gettext("Weight %{w}", { w: item.weight }));
    }
    if (item.is_jingle) {
        parts.push($gettext("Não altera título no ar"));
    }
    return parts.join(" · ");
};

const formatCompactDuration = (totalSeconds: number): string => {
    const secs = Math.max(0, Math.floor(totalSeconds || 0));
    if (secs === 0) return "0s";
    const hours = Math.floor(secs / 3600);
    const mins = Math.floor((secs % 3600) / 60);
    const remSecs = secs % 60;
    if (hours > 0) return `${hours}h ${mins}m`;
    if (mins > 0) return `${mins}m ${remSecs}s`;
    return `${remSecs}s`;
};

const $scheduleTab = useTemplateRef("$scheduleTab");

const relist = () => {
    void fetchPlaylists();
    $scheduleTab.value?.refresh();
};

const $editModal = useTemplateRef("$editModal");
const { doCreate, doEdit } = useHasEditModal($editModal);

const doShowMembers = (url: string) => {
    $editModal.value?.editMembers(url);
};

const doShowMemberships = (url: string) => {
    $editModal.value?.editMemberships(url);
};

const doCalendarClick = (event: { extendedProps: Record<string, unknown> }) => {
    doEdit(String(event.extendedProps.edit_url ?? ""));
};

const $reorderModal = useTemplateRef("$reorderModal");

const doReorder = (url: string) => {
    $reorderModal.value?.open(url);
};

const $groupReorderModal = useTemplateRef("$groupReorderModal");

const doGroupReorder = async (
    membersUrl: string,
    playlists: StationPlaylistGroup[],
): Promise<void> => {
    const { data } = await axios.get(listUrl.value, {
        params: { rowCount: -1 },
    });

    const allPlaylists: StationPlaylistEnriched[] = data.rows ?? [];
    const playlistMap = new Map(
        allPlaylists.map((playlist) => [playlist.id, playlist]),
    );

    const enrichedMembers: StationPlaylistGroupMemberEnriched[] = playlists
        .map((member) => {
            const weight = member.weight ?? 0;
            const consecutivePlays = member.consecutive_plays ?? 0;
            const full = playlistMap.get(member.id);
            return full
                ? {
                      ...full,
                      weight: weight,
                      consecutive_plays: consecutivePlays,
                      play_full_cycle: member.play_full_cycle ?? false,
                      preserve_queue_on_recursive_reset:
                          member.preserve_queue_on_recursive_reset ?? false,
                      allowed_requests:
                          member.allowed_requests ??
                          PlaylistGroupAllowedRequests.Any,
                  }
                : {
                      ...member,
                      name: member.name ?? "",
                      weight: weight,
                      consecutive_plays: consecutivePlays,
                      play_full_cycle: member.play_full_cycle ?? false,
                      preserve_queue_on_recursive_reset:
                          member.preserve_queue_on_recursive_reset ?? false,
                      allowed_requests:
                          member.allowed_requests ??
                          PlaylistGroupAllowedRequests.Any,
                      source: "",
                      order: "",
                      num_songs: 0,
                      is_enabled: true,
                      playlists: [],
                  };
        })
        .sort((a, b) => a.weight - b.weight);

    $groupReorderModal.value?.open(membersUrl, enrichedMembers);
};

const $queueModal = useTemplateRef("$queueModal");

const doQueue = (url: string) => {
    $queueModal.value?.open(url);
};

const $importModal = useTemplateRef("$importModal");

const doImport = (url: string) => {
    $importModal.value?.open(url);
};

const $importPlaylistConfigModal = useTemplateRef("$importPlaylistConfigModal");

const doImportPlaylistConfig = () => {
    $importPlaylistConfigModal.value?.open();
};

const $cloneModal = useTemplateRef("$cloneModal");

const doClone = (name: string, url: string, isGroup: boolean) => {
    $cloneModal.value?.open(name, url, isGroup);
};

const $applyToModal = useTemplateRef("$applyToModal");

const doApplyTo = (url: string) => {
    $applyToModal.value?.open(url);
};

const { mayNeedRestart: originalMayNeedRestart } = useMayNeedRestart();

const stationData = useStationData();
const { useManualAutoDj } = toRefs(stationData);

const mayNeedRestart = () => {
    if (!useManualAutoDj.value) {
        return;
    }

    originalMayNeedRestart();
};

const { notifySuccess, notifyError } = useNotify();

const queuingPlaylistId = ref<number | null>(null);

const doPlayOnce = async (playlistId: number) => {
    queuingPlaylistId.value = playlistId;
    try {
        const { data } = await axios.post(
            `/api/station/${stationData.value.id}/playlist/${playlistId}/play-once`,
        );
        if (data?.success === true && Array.isArray(data?.queue_ids) && data.queue_ids.length > 0) {
            notifySuccess(data.message || $gettext("Música adicionada à fila!"));
        } else {
            notifyError(
                data?.message || $gettext("A playlist não pôde ser confirmada na fila."),
            );
        }
    } catch (err: any) {
        notifyError(
            err?.response?.data?.message ||
                err?.message ||
                $gettext("Falha ao incluir playlist na fila."),
        );
    } finally {
        queuingPlaylistId.value = null;
    }
};

const doModify = async (url: string) => {
    const { data } = await axios.put(url);

    mayNeedRestart();

    notifySuccess(data.message);
    relist();
};

const { doDelete } = useConfirmAndDelete($gettext("Delete Playlist?"), () => {
    relist();
    mayNeedRestart();
});

const { doDelete: doEmpty } = useConfirmAndDelete(
    $gettext("Clear all media from playlist?"),
    () => {
        relist();
        mayNeedRestart();
    },
);
</script>

<style scoped>
.mcast-pl-list {
    display: flex;
    flex-direction: column;
}
.mcast-pl-row {
    display: grid;
    grid-template-columns: 44px minmax(220px, 1.5fr) minmax(180px, 1fr) 130px auto;
    align-items: center;
    gap: 12px;
    padding: 12px 10px;
    border-bottom: 1px solid var(--bs-border-color-translucent);
    transition: background-color 0.12s ease;
}
.mcast-playlists-card {
    overflow: visible !important;
}
.mcast-pl-row:hover {
    background-color: rgba(128, 128, 128, 0.05);
}
.mcast-pl-row.is-disabled > :not(:last-child) {
    opacity: 0.58;
}
.mcast-pl-row .dropdown-menu {
    background-color: var(--mc-surface, #ffffff) !important;
    border: 1px solid var(--mc-border, #cbd5e1) !important;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.18) !important;
    z-index: 1060;
    opacity: 1 !important;
}
.mcast-pl-row .dropdown-menu .dropdown-item {
    color: var(--mc-text, #0f172a);
    font-weight: 500;
}
.mcast-pl-row .dropdown-menu .dropdown-item:hover,
.mcast-pl-row .dropdown-menu .dropdown-item:focus {
    background-color: rgba(255, 90, 31, 0.14) !important;
    color: var(--mc-primary, #ea580c) !important;
}
.mcast-pl-row .dropdown-menu .dropdown-item.text-warning {
    color: #b45309 !important;
}
.mcast-pl-row .dropdown-menu .dropdown-item.text-warning:hover,
.mcast-pl-row .dropdown-menu .dropdown-item.text-warning:focus {
    background-color: rgba(217, 119, 6, 0.16) !important;
    color: #92400e !important;
}
.mcast-pl-row .dropdown-menu .dropdown-item.text-danger {
    color: #dc2626 !important;
}
.mcast-pl-row .dropdown-menu .dropdown-item.text-danger:hover,
.mcast-pl-row .dropdown-menu .dropdown-item.text-danger:focus {
    background-color: rgba(220, 38, 38, 0.14) !important;
    color: #b91c1c !important;
}
.mcast-pl-name {
    font-size: 0.94rem;
    line-height: 1.3;
}
.mcast-tag {
    display: inline-flex;
    align-items: center;
    font-size: 0.7rem;
    font-weight: 600;
    padding: 2px 7px;
    border-radius: 6px;
    line-height: 1.3;
}
.mcast-tag-blue {
    background: rgba(37, 99, 235, 0.12);
    color: #2563eb;
}
.mcast-tag-purple {
    background: rgba(124, 58, 237, 0.12);
    color: #7c3aed;
}
.mcast-tag-orange {
    background: rgba(255, 87, 34, 0.14);
    color: #ea580c;
}
.mcast-tag-amber {
    background: rgba(217, 119, 6, 0.14);
    color: #d97706;
}
.mcast-tag-gray {
    background: rgba(100, 116, 139, 0.14);
    color: var(--bs-secondary-color);
}
.mcast-prog-chip {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 9px;
    border-radius: 6px;
    font-size: 0.72rem;
    font-weight: 500;
    background: var(--mc-surface-2, rgba(148, 163, 184, 0.14));
    border: 1px solid var(--mc-border, rgba(148, 163, 184, 0.25));
    color: var(--mc-text, var(--bs-body-color));
    line-height: 1.3;
}
.mcast-pl-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 6px;
    min-width: 280px;
}
.mcast-btn-play {
    background: rgba(16, 185, 129, 0.12);
    border: 1px solid rgba(16, 185, 129, 0.3);
    color: #059669;
    font-weight: 600;
}
.mcast-btn-play:hover:not(:disabled) {
    background: #10b981;
    border-color: #10b981;
    color: #fff;
}
@media (max-width: 991.98px) {
    .mcast-pl-row {
        grid-template-columns: 40px 1fr;
        gap: 8px;
    }
    .mcast-pl-sched,
    .mcast-pl-tracks,
    .mcast-pl-actions {
        grid-column: 2;
        justify-content: flex-start;
        min-width: 0;
    }
}
</style>
