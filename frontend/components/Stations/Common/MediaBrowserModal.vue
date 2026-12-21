<template>
    <div
        v-if="visible"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1110;"
        @click.self="close"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <div>
                        <h5 class="modal-title mb-0 fw-bold">
                            {{ title || (mode === 'folder' ? $gettext('Select Media Folder') : $gettext('Media Manager — Select Audio')) }}
                        </h5>
                        <div class="small text-body-secondary">
                            {{
                                mode === 'folder'
                                    ? $gettext('Navigate folders and click OK to select the current folder.')
                                    : $gettext('Browse station folders, select an audio file, and click OK.')
                            }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close"
                        :aria-label="$gettext('Close')"
                        @click="close"
                    />
                </div>

                <div
                    class="px-3 py-2 border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2"
                    style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                >
                    <div class="d-flex flex-wrap align-items-center gap-1 small fw-semibold">
                        <button
                            type="button"
                            class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold"
                            @click="goDir('')"
                        >
                            {{ $gettext('Home') }}
                        </button>
                        <template v-for="crumb in breadcrumbs" :key="crumb.path">
                            <span class="text-body-secondary">›</span>
                            <button
                                type="button"
                                class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold"
                                @click="goDir(crumb.path)"
                            >
                                {{ crumb.name }}
                            </button>
                        </template>
                    </div>

                    <input
                        v-model="search"
                        type="text"
                        class="form-control form-control-sm"
                        style="max-width: 240px;"
                        :placeholder="$gettext('Search in this folder...')"
                    >
                </div>

                <div class="modal-body p-0" style="min-height: 280px; max-height: 55vh;">
                    <div v-if="loading" class="text-center py-5">
                        <div class="spinner-border text-primary" role="status" />
                    </div>

                    <div v-else class="list-group list-group-flush">
                        <button
                            v-if="currentDir"
                            type="button"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-2 text-body-secondary"
                            style="background: transparent; border-color: var(--mc-border);"
                            @click="goParent"
                        >
                            <span>↩</span>
                            <span>.. ({{ $gettext('Up one folder') }})</span>
                        </button>

                        <div
                            v-for="dir in visibleDirs"
                            :key="'d:' + dir.fullPath"
                            class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2"
                            :style="mode === 'folder' && selectedPath === dir.fullPath
                                ? 'background: var(--mc-primary-soft); color: var(--mc-text); border-color: var(--mc-border); cursor: pointer;'
                                : 'background: transparent; color: var(--mc-text); border-color: var(--mc-border); cursor: pointer;'"
                            @click="mode === 'folder' ? (selectedPath = dir.fullPath) : goDir(dir.fullPath)"
                            @dblclick="goDir(dir.fullPath)"
                        >
                            <span class="d-flex align-items-center gap-2 fw-semibold text-truncate">
                                <span>{{ mode === 'folder' && selectedPath === dir.fullPath ? '✅' : '📁' }}</span>
                                <span class="text-truncate">{{ dir.name }}</span>
                            </span>
                            <button
                                type="button"
                                class="btn btn-sm btn-link text-decoration-none text-body-secondary py-0 px-2 flex-shrink-0"
                                @click.stop="goDir(dir.fullPath)"
                            >
                                {{ $gettext('Open') }} ›
                            </button>
                        </div>

                        <div
                            v-for="file in visibleFiles"
                            :key="'f:' + file.path"
                            class="list-group-item list-group-item-action d-flex align-items-center justify-content-between gap-2"
                            :style="selectedPath === file.path
                                ? 'background: var(--mc-primary-soft); color: var(--mc-text); border-color: var(--mc-border); cursor: pointer;'
                                : 'background: transparent; color: var(--mc-text); border-color: var(--mc-border); cursor: pointer;'"
                            @click="selectedPath = file.path"
                            @dblclick="confirmDoubleClick(file.path)"
                        >
                            <span class="d-flex align-items-center gap-2 text-truncate">
                                <button
                                    v-if="file.playUrl"
                                    type="button"
                                    class="btn btn-sm rounded-circle p-0 d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                    :class="playingPath === file.path ? 'btn-primary' : 'btn-outline-secondary'"
                                    style="width: 30px; height: 30px; font-size: 0.75rem;"
                                    :title="playingPath === file.path ? $gettext('Parar prévia') : $gettext('Ouvir prévia do áudio')"
                                    @click.stop="togglePreview(file)"
                                >
                                    {{ playingPath === file.path ? '■' : '▶' }}
                                </button>
                                <span v-else class="flex-shrink-0">{{ selectedPath === file.path ? '✅' : '🎵' }}</span>
                                <span class="text-truncate">
                                    <span class="fw-semibold">
                                        <span v-if="selectedPath === file.path && file.playUrl" class="me-1">✅</span>{{ file.title || file.name }}
                                    </span>
                                    <span v-if="file.artist" class="text-body-secondary"> — {{ file.artist }}</span>
                                    <div class="small font-monospace text-body-secondary text-truncate">{{ file.name }}</div>
                                </span>
                            </span>
                            <span v-if="file.lengthText" class="small text-body-secondary flex-shrink-0">
                                {{ file.lengthText }}
                            </span>
                        </div>

                        <div
                            v-if="!visibleDirs.length && !visibleFiles.length"
                            class="p-4 text-center small text-body-secondary"
                        >
                            {{ $gettext('No files found in this folder.') }}
                        </div>
                    </div>
                </div>

                <div
                    class="modal-footer justify-content-between gap-2"
                    style="background: var(--mc-surface-2); border-color: var(--mc-border);"
                >
                    <div class="small font-monospace text-body-secondary text-truncate" style="max-width: 60%;">
                        {{ footerSelectionText }}
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="close">
                            {{ $gettext('Cancel') }}
                        </button>
                        <button
                            v-if="secondaryConfirmLabel"
                            type="button"
                            class="btn btn-sm btn-warning text-dark fw-semibold px-3"
                            :disabled="!canConfirm"
                            :title="$gettext('Passa na frente da #1 e toca assim que a faixa atual terminar')"
                            @click="confirmSecondary"
                        >
                            {{ secondaryConfirmLabel }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary px-3"
                            :disabled="!canConfirm"
                            @click="confirm"
                        >
                            {{ confirmLabel || $gettext('OK') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface RawMediaFile {
    id?: number;
    path: string;
    title?: string;
    artist?: string;
    length_text?: string;
    links?: {
        play?: string;
    };
}

interface ParsedFile {
    path: string;
    dir: string;
    name: string;
    title: string;
    artist: string;
    lengthText: string;
    playUrl: string;
}

const props = withDefaults(
    defineProps<{
        mode?: "file" | "folder";
        title?: string;
        confirmLabel?: string;
        secondaryConfirmLabel?: string;
    }>(),
    {
        mode: "file",
        title: "",
        confirmLabel: "",
        secondaryConfirmLabel: "",
    },
);

const emit = defineEmits<{
    (e: "select", path: string): void;
    (e: "select-secondary", path: string): void;
}>();

const station = useStationData();
const { axios } = useAxios();
const { $gettext } = useTranslate();

const visible = ref(false);
const loading = ref(false);
const currentDir = ref("");
const search = ref("");
const selectedPath = ref<string | null>(null);
const allFiles = ref<ParsedFile[]>([]);
const allDirs = ref<string[]>([]);

const loadLibrary = async () => {
    if (!station.value?.id) {
        return;
    }
    loading.value = true;
    try {
        const [{ data }, dirsResp] = await Promise.all([
            axios.get<RawMediaFile[]>(`/api/station/${station.value.id}/files`),
            axios
                .get<{ rows?: Array<{ path?: string }> } | Array<{ path?: string }>>(
                    `/api/station/${station.value.id}/files/directories`,
                )
                .catch(() => ({ data: [] })),
        ]);
        const dirSet = new Set<string>();
        const rawDirs = Array.isArray(dirsResp.data)
            ? dirsResp.data
            : Array.isArray(dirsResp.data?.rows)
              ? dirsResp.data.rows
              : [];
        for (const d of rawDirs) {
            const cleanDir = (d?.path ?? "").replace(/^\/+|\/+$/g, "");
            if (cleanDir) {
                const parts = cleanDir.split("/");
                let acc = "";
                for (const part of parts) {
                    acc = acc ? `${acc}/${part}` : part;
                    dirSet.add(acc);
                }
            }
        }
        const parsed: ParsedFile[] = [];

        for (const item of Array.isArray(data) ? data : []) {
            if (!item?.path) {
                continue;
            }
            const clean = item.path.replace(/^\/+/, "");
            const slash = clean.lastIndexOf("/");
            const dir = slash >= 0 ? clean.slice(0, slash) : "";
            const name = slash >= 0 ? clean.slice(slash + 1) : clean;

            if (dir) {
                const parts = dir.split("/");
                let acc = "";
                for (const part of parts) {
                    acc = acc ? `${acc}/${part}` : part;
                    dirSet.add(acc);
                }
            }

            parsed.push({
                path: clean,
                dir,
                name,
                title: item.title ?? "",
                artist: item.artist ?? "",
                lengthText: item.length_text ?? "",
                playUrl:
                    item.links?.play ||
                    (item.id ? `/api/station/${station.value.id}/file/${item.id}/play` : ""),
            });
        }

        allFiles.value = parsed.sort((a, b) => a.name.localeCompare(b.name));
        allDirs.value = Array.from(dirSet).sort();
    } finally {
        loading.value = false;
    }
};

const playingPath = ref<string | null>(null);
let previewAudio: HTMLAudioElement | null = null;

const stopPreview = () => {
    if (previewAudio) {
        previewAudio.pause();
        previewAudio.src = "";
        previewAudio = null;
    }
    playingPath.value = null;
};

const togglePreview = (file: ParsedFile) => {
    if (!file.playUrl) {
        return;
    }
    if (playingPath.value === file.path) {
        stopPreview();
        return;
    }
    stopPreview();
    previewAudio = new Audio(file.playUrl);
    playingPath.value = file.path;
    previewAudio.addEventListener("ended", () => {
        if (playingPath.value === file.path) {
            playingPath.value = null;
        }
    });
    previewAudio.addEventListener("error", () => {
        if (playingPath.value === file.path) {
            playingPath.value = null;
        }
    });
    void previewAudio.play().catch(() => {
        playingPath.value = null;
    });
};

onBeforeUnmount(() => {
    stopPreview();
});

const open = async (initialPath?: string | null) => {
    stopPreview();
    visible.value = true;
    search.value = "";
    selectedPath.value = initialPath ?? null;
    if (initialPath) {
        const slash = initialPath.lastIndexOf("/");
        currentDir.value = props.mode === "folder" ? initialPath : slash >= 0 ? initialPath.slice(0, slash) : "";
    } else {
        currentDir.value = "";
    }
    await loadLibrary();
};

const close = () => {
    stopPreview();
    visible.value = false;
};

const goDir = (dir: string) => {
    currentDir.value = dir;
    search.value = "";
};

const goParent = () => {
    const parts = currentDir.value.split("/").filter(Boolean);
    parts.pop();
    goDir(parts.join("/"));
};

const breadcrumbs = computed(() => {
    const parts = currentDir.value.split("/").filter(Boolean);
    let acc = "";
    return parts.map((name) => {
        acc = acc ? `${acc}/${name}` : name;
        return { name, path: acc };
    });
});

const visibleDirs = computed(() => {
    const q = search.value.trim().toLowerCase();
    const prefix = currentDir.value ? `${currentDir.value}/` : "";
    const direct = new Map<string, string>();

    for (const d of allDirs.value) {
        if (prefix && !d.startsWith(prefix)) {
            continue;
        }
        const rest = prefix ? d.slice(prefix.length) : d;
        const first = rest.split("/")[0];
        if (first && (!q || first.toLowerCase().includes(q))) {
            direct.set(first, prefix ? `${prefix}${first}` : first);
        }
    }

    return Array.from(direct.entries())
        .map(([name, fullPath]) => ({ name, fullPath }))
        .sort((a, b) => a.name.localeCompare(b.name));
});

const visibleFiles = computed(() => {
    if (props.mode === "folder") {
        return [];
    }
    const q = search.value.trim().toLowerCase();
    const matches = allFiles.value.filter((f) => {
        if (!q) {
            return f.dir === currentDir.value;
        }
        return `${f.name} ${f.title} ${f.artist} ${f.path}`.toLowerCase().includes(q);
    });
    return q ? matches.slice(0, 100) : matches;
});

const canConfirm = computed(() => {
    if (props.mode === "folder") {
        return Boolean(selectedPath.value || currentDir.value);
    }
    return Boolean(selectedPath.value);
});

const footerSelectionText = computed(() => {
    if (props.mode === "folder") {
        return selectedPath.value || currentDir.value || $gettext("Clique em uma pasta para selecionar");
    }
    return selectedPath.value || $gettext("No file selected");
});

const confirm = () => {
    const chosen = props.mode === "folder" ? (selectedPath.value || currentDir.value) : selectedPath.value;
    if (chosen) {
        emit("select", chosen);
        close();
    }
};

const confirmSecondary = () => {
    const chosen = props.mode === "folder" ? (selectedPath.value || currentDir.value) : selectedPath.value;
    if (chosen) {
        emit("select-secondary", chosen);
        close();
    }
};

const confirmDoubleClick = (path: string) => {
    selectedPath.value = path;
    confirm();
};

defineExpose({ open, close });
</script>
