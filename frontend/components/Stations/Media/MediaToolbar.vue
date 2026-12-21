<template>
    <div
        id="app-toolbar"
        class="d-flex py-1"
    >
        <div class="flex-fill buttons d-flex align-items-center">
            <span>
                {{ $gettext('With selected:') }}
            </span>

            <button
                type="button"
                class="btn btn-sm btn-primary"
                :disabled="!hasSelectedItems"
                @click="openPlaylistModal"
            >
                <icon-ic-clear-all/>

                <span>
                    {{ $gettext('Playlists') }}
                </span>
            </button>

            <teleport to="body">
                <div
                    v-if="showPlaylistModal"
                    class="modal fade show d-block"
                    tabindex="-1"
                    role="dialog"
                    style="background: rgba(15, 23, 42, 0.65); z-index: 1060;"
                    @click.self="showPlaylistModal = false"
                >
                    <div class="modal-dialog modal-dialog-centered modal-lg">
                        <div class="modal-content border-0 shadow-lg" style="background: var(--mc-surface); color: var(--mc-text);">
                            <div class="modal-header py-3" style="border-color: var(--mc-border);">
                                <div>
                                    <h5 class="modal-title fw-bold mb-0">
                                        {{ $gettext('Definir Playlists') }}
                                    </h5>
                                    <div class="small text-body-secondary">
                                        {{ $gettext('Escolha em quais playlists os áudios selecionados devem tocar.') }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="btn-close"
                                    :aria-label="$gettext('Close')"
                                    @click="showPlaylistModal = false"
                                />
                            </div>

                            <form @submit.prevent="setPlaylists">
                                <div class="modal-body d-flex flex-column gap-3">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                        <input
                                            v-model="playlistSearch"
                                            type="search"
                                            class="form-control form-control-sm"
                                            style="max-width: 320px;"
                                            :placeholder="$gettext('Buscar playlist...')"
                                        >
                                        <span class="badge rounded-pill" style="background: var(--mc-primary-soft); color: var(--mc-primary);">
                                            {{ checkedPlaylists.length }} {{ $gettext('selecionada(s)') }}
                                        </span>
                                    </div>

                                    <div class="mcast-tb-pl-grid">
                                        <label
                                            v-for="playlist in filteredToolbarPlaylists"
                                            :key="playlist.id"
                                            class="mcast-tb-pl-item"
                                            :class="{ 'is-selected': checkedPlaylists.includes(playlist.id) }"
                                        >
                                            <input
                                                :id="'chk_playlist_' + playlist.id"
                                                v-model="checkedPlaylists"
                                                type="checkbox"
                                                class="form-check-input m-0 flex-shrink-0"
                                                name="playlists[]"
                                                :value="playlist.id"
                                            >
                                            <span class="small fw-medium text-truncate">{{ playlist.name }}</span>
                                        </label>

                                        <div
                                            v-if="filteredToolbarPlaylists.length === 0"
                                            class="text-center small text-body-secondary py-3"
                                            style="grid-column: 1 / -1;"
                                        >
                                            {{ $gettext('Nenhuma playlist encontrada.') }}
                                        </div>
                                    </div>

                                    <div class="p-2 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.05)); border-color: var(--mc-border) !important;">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">
                                                <input
                                                    id="chk_playlist_new"
                                                    v-model="checkedPlaylists"
                                                    type="checkbox"
                                                    class="form-check-input m-0"
                                                    value="new"
                                                >
                                            </span>
                                            <input
                                                id="new_playlist_name"
                                                v-model="newPlaylist"
                                                type="text"
                                                class="form-control"
                                                name="new_playlist_name"
                                                :placeholder="$gettext('+ Criar nova playlist com os selecionados...')"
                                            >
                                        </div>
                                    </div>
                                </div>

                                <div class="modal-footer justify-content-between" style="border-color: var(--mc-border);">
                                    <button
                                        class="btn btn-sm btn-outline-warning"
                                        type="button"
                                        @click="clearPlaylists()"
                                    >
                                        {{ $gettext('Limpar Playlists') }}
                                    </button>
                                    <div class="d-flex gap-2">
                                        <button
                                            class="btn btn-sm btn-outline-secondary"
                                            type="button"
                                            @click="showPlaylistModal = false"
                                        >
                                            {{ $gettext('Cancel') }}
                                        </button>
                                        <button
                                            class="btn btn-sm btn-primary px-3 fw-semibold"
                                            type="submit"
                                        >
                                            {{ $gettext('Save') }}
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </teleport>

            <button
                type="button"
                class="btn btn-sm btn-primary"
                :disabled="!hasSelectedItems"
                @click="moveFiles"
            >
                <icon-ic-open-with/>

                <span>
                    {{ $gettext('Move') }}
                </span>
            </button>

            <button
                type="button"
                class="btn btn-sm btn-primary"
                :disabled="!hasSelectedItems"
                @click="copyFiles"
            >
                <span>
                    📋 {{ $gettext('Copiar') }}
                </span>
            </button>

            <div class="btn-group btn-group-sm dropdown allow-focus">
                <div class="dropdown">
                    <button
                        class="btn btn-sm btn-secondary dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        :disabled="!hasSelectedItems"
                    >
                        <icon-ic-more-horiz/>
                        <span>
                            {{ $gettext('More') }}
                        </span>
                        <span class="caret" />
                    </button>
                    <ul class="dropdown-menu">
                        <li>
                            <button
                                type="button"
                                :title="$gettext('Queue the selected media to play next')"
                                class="dropdown-item"
                                @click="doQueue"
                            >
                                {{ $gettext('Add to Queue') }}
                            </button>
                        </li>
                        <li>
                            <button
                                v-if="supportsImmediateQueue"
                                type="button"
                                class="dropdown-item"
                                :title="$gettext('Make the selected media play immediately, interrupting existing media')"
                                @click="doImmediateQueue"
                            >
                                {{ $gettext('Play Now') }}
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item"
                                :title="$gettext('Analyze and reprocess the selected media')"
                                @click="doReprocess"
                            >
                                {{ $gettext('Reprocess') }}
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item"
                                :title="$gettext('Remove any extra metadata (fade points, cue points, etc.) from the selected media')"
                                @click="doClearExtra"
                            >
                                {{ $gettext('Clear Extra Metadata') }}
                            </button>
                        </li>
                        <li>
                            <button
                                type="button"
                                class="dropdown-item"
                                :title="$gettext('Remove the computed AutoCue data from the selected media. Liquidsoap analyzes them again on their next play.')"
                                @click="doClearComputedAutoCue"
                            >
                                {{ $gettext('Clear AutoCue Data') }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <button
                type="button"
                class="btn btn-sm btn-danger"
                :disabled="!hasSelectedItems"
                @click="doDelete"
            >
                <icon-ic-delete/>

                <span>
                    {{ $gettext('Delete') }}
                </span>
            </button>
        </div>
        <div class="flex-shrink-0">
            <button
                type="button"
                class="btn btn-sm btn-primary"
                @click="createDirectory"
            >
                <icon-ic-folder/>
                <span>
                    {{ $gettext('New Folder') }}
                </span>
            </button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { filter, intersection, map } from "es-toolkit/compat";
import { computed, ref, toRef, watch } from "vue";
import { useDialog } from "~/components/Common/Dialogs/useDialog.ts";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import useHandleBatchResponse from "~/components/Stations/Media/useHandleBatchResponse.ts";
import {
    MediaInitialPlaylist,
    MediaSelectedItems,
} from "~/components/Stations/Media.vue";
import { ApiStationMediaPlaylist } from "~/entities/ApiInterfaces";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import IconIcClearAll from "~icons/ic/baseline-clear-all";
import IconIcDelete from "~icons/ic/baseline-delete";
import IconIcFolder from "~icons/ic/baseline-folder";
import IconIcMoreHoriz from "~icons/ic/baseline-more-horiz";
import IconIcOpenWith from "~icons/ic/baseline-open-with";

const props = defineProps<{
    currentDirectory: string;
    selectedItems: MediaSelectedItems;
    playlists?: MediaInitialPlaylist[];
    batchUrl: string;
    supportsImmediateQueue: boolean;
}>();

const emit = defineEmits<{
    (e: "relist"): void;
    (e: "add-playlist", playlist: any): void;
    (e: "move-files"): void;
    (e: "copy-files"): void;
    (e: "create-directory"): void;
}>();

const selectedItems = toRef(props, "selectedItems");

const hasSelectedItems = computed(() => {
    return selectedItems.value.all.length > 0;
});

const checkedPlaylists = ref<(number | string)[]>([]);
const newPlaylist = ref("");

watch(selectedItems, (items) => {
    // Get all playlists that are active on ALL selected items.
    const playlistsForItems = map(items.all, (item) => {
        const itemPlaylists = (item.dir?.playlists ??
            item.media?.playlists ??
            []) as Required<ApiStationMediaPlaylist>[];

        return map(
            filter(itemPlaylists, (row) => row.folder === null),
            "id",
        );
    });

    // Check the checkboxes for those playlists.
    checkedPlaylists.value = intersection(...playlistsForItems);
});

watch(newPlaylist, (text: string) => {
    if (text !== "") {
        if (!checkedPlaylists.value.includes("new")) {
            checkedPlaylists.value.push("new");
        }
    }
});

const { $gettext } = useTranslate();
const { axios } = useAxios();

const { handleBatchResponse } = useHandleBatchResponse();

const { notifyError } = useNotify();

const notifyNoFiles = () => {
    notifyError($gettext("No files selected."));
};

const doBatch = async (
    action: string,
    successMessage: string,
    errorMessage: string,
) => {
    if (hasSelectedItems.value) {
        const { data } = await axios.put(props.batchUrl, {
            do: action,
            current_directory: props.currentDirectory,
            files: selectedItems.value.files,
            dirs: selectedItems.value.directories,
        });

        handleBatchResponse(data, successMessage, errorMessage);
        emit("relist");
    } else {
        notifyNoFiles();
    }
};

const doImmediateQueue = () => {
    void doBatch(
        "immediate",
        $gettext("Files played immediately:"),
        $gettext("Error queueing files:"),
    );
};

const doQueue = () => {
    void doBatch(
        "queue",
        $gettext("Files queued for playback:"),
        $gettext("Error queueing files:"),
    );
};

const doReprocess = () => {
    void doBatch(
        "reprocess",
        $gettext("Files marked for reprocessing:"),
        $gettext("Error reprocessing files:"),
    );
};

const doClearExtra = () => {
    void doBatch(
        "clear-extra",
        $gettext("Extra metadata cleared for files:"),
        $gettext("Error reprocessing files:"),
    );
};

const doClearComputedAutoCue = () => {
    void doBatch(
        "clear-computed-autocue",
        $gettext("AutoCue data cleared for files:"),
        $gettext("Error clearing AutoCue data:"),
    );
};

const { confirmDelete } = useDialog();

const doDelete = async () => {
    const numFiles = selectedItems.value.all.length;
    const buttonConfirmText = $gettext("Delete %{num} media files?", {
        num: String(numFiles),
    });

    const { value } = await confirmDelete({
        title: buttonConfirmText,
        confirmButtonText: $gettext("Delete"),
    });

    if (!value) {
        return;
    }

    await doBatch(
        "delete",
        $gettext("Files removed:"),
        $gettext("Error removing files:"),
    );
};

const showPlaylistModal = ref(false);
const playlistSearch = ref("");

const filteredToolbarPlaylists = computed(() => {
    const list = props.playlists ?? [];
    const q = playlistSearch.value.trim().toLowerCase();
    if (!q) return list;
    return list.filter((p) => p.name.toLowerCase().includes(q));
});

watch(newPlaylist, (value) => {
    const hasName = value.trim() !== "";
    const hasNew = checkedPlaylists.value.includes("new");
    if (hasName && !hasNew) {
        checkedPlaylists.value = [...checkedPlaylists.value, "new"];
    } else if (!hasName && hasNew) {
        checkedPlaylists.value = checkedPlaylists.value.filter((id) => id !== "new");
    }
});

const openPlaylistModal = () => {
    playlistSearch.value = "";
    showPlaylistModal.value = true;
};

const setPlaylists = async () => {
    if (checkedPlaylists.value.includes("new") && newPlaylist.value.trim() === "") {
        notifyError($gettext("Digite o nome da nova playlist."));
        return;
    }

    showPlaylistModal.value = false;

    if (hasSelectedItems.value) {
        const { data } = await axios.put(props.batchUrl, {
            do: "playlist",
            playlists: checkedPlaylists.value,
            new_playlist_name: newPlaylist.value,
            currentDirectory: props.currentDirectory,
            files: selectedItems.value.files,
            dirs: selectedItems.value.directories,
        });

        handleBatchResponse(
            data,
            checkedPlaylists.value.length > 0
                ? $gettext("Playlists updated for selected files:")
                : $gettext("Playlists cleared for selected files:"),
            $gettext("Error updating playlists:"),
        );

        if (data.success) {
            if (data.record) {
                emit("add-playlist", data.record);
            }

            checkedPlaylists.value = [];
            newPlaylist.value = "";
        }

        emit("relist");
    } else {
        notifyNoFiles();
    }
};

const clearPlaylists = () => {
    checkedPlaylists.value = [];
    newPlaylist.value = "";

    void setPlaylists();
};

const moveFiles = () => {
    emit("move-files");
};

const copyFiles = () => {
    emit("copy-files");
};

const createDirectory = () => {
    emit("create-directory");
};
</script>

<style scoped>
.mcast-tb-pl-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    max-height: 310px;
    overflow-y: auto;
    padding: 4px 2px;
}
.mcast-tb-pl-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    border-radius: 9px;
    border: 1px solid var(--mc-border, rgba(148, 163, 184, 0.25));
    background: var(--mc-surface-alt, rgba(148, 163, 184, 0.04));
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
    margin: 0;
}
.mcast-tb-pl-item:hover {
    border-color: var(--mc-primary);
}
.mcast-tb-pl-item.is-selected {
    border-color: var(--mc-primary);
    background: var(--mc-primary-soft);
}
@media (max-width: 575.98px) {
    .mcast-tb-pl-grid {
        grid-template-columns: 1fr;
    }
}
</style>
