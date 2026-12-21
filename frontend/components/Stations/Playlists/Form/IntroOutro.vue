<template>
    <tab :label="$gettext('Intro / Outro')">
        <div class="row g-4" v-if="cfg">
            <div class="col-md-6">
                <div class="card border">
                    <div class="card-header fw-bold">
                        {{ $gettext('Playlist Intro (Before Track)') }}
                    </div>
                    <div class="card-body d-flex flex-column gap-3">
                        <div>
                            <label class="form-label" for="mcast_intro_mode">
                                {{ $gettext('Trigger Mode') }}
                            </label>
                            <select id="mcast_intro_mode" v-model="cfg.intro.mode" class="form-select">
                                <option value="off">{{ $gettext('Disabled') }}</option>
                                <option value="every_track">{{ $gettext('Every track in this playlist') }}</option>
                                <option value="every_n_tracks">{{ $gettext('Every N tracks in this playlist') }}</option>
                                <option value="on_playlist_enter">{{ $gettext('When entering this playlist (block start)') }}</option>
                            </select>
                        </div>

                        <div v-if="cfg.intro.mode === 'every_n_tracks'">
                            <label class="form-label" for="mcast_intro_every_n">
                                {{ $gettext('Play every N tracks') }}
                            </label>
                            <input
                                id="mcast_intro_every_n"
                                v-model.number="cfg.intro.every_n"
                                type="number"
                                min="1"
                                class="form-control"
                            >
                        </div>

                        <template v-if="cfg.intro.mode !== 'off'">
                            <div>
                                <label class="form-label" for="mcast_intro_source">
                                    {{ $gettext('Audio Source') }}
                                </label>
                                <select id="mcast_intro_source" v-model="cfg.intro.source_type" class="form-select">
                                    <option value="file">{{ $gettext('Specific MP3 file') }}</option>
                                    <option value="folder">{{ $gettext('Folder (random without immediate repeat)') }}</option>
                                </select>
                            </div>

                            <div v-if="cfg.intro.source_type === 'file'" class="d-flex flex-column gap-2">
                                <label class="form-label mb-0" for="mcast_intro_file">
                                    {{ $gettext('Selected Audio File') }}
                                </label>
                                <input
                                    id="mcast_intro_file"
                                    v-model="cfg.intro.media_path"
                                    type="text"
                                    class="form-control form-control-sm font-monospace"
                                    placeholder="Vinhetas/intro_playlist.mp3"
                                >
                                <div class="d-flex flex-wrap gap-2">
                                    <label class="btn btn-sm btn-outline-secondary mb-0">
                                        {{ uploadingTarget === 'intro' ? $gettext('Uploading...') : $gettext('Upload MP3') }}
                                        <input
                                            type="file"
                                            accept="audio/*,.mp3,.ogg,.wav,.flac,.m4a"
                                            class="d-none"
                                            :disabled="uploadingTarget !== null"
                                            @change="(e) => onUploadFile(e, 'intro')"
                                        >
                                    </label>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary"
                                        @click="openBrowser('intro', 'file')"
                                    >
                                        {{ $gettext('Include') }}
                                    </button>
                                </div>
                            </div>

                            <div v-else class="d-flex flex-column gap-2">
                                <label class="form-label mb-0" for="mcast_intro_folder">
                                    {{ $gettext('Media Folder') }}
                                </label>
                                <div class="input-group input-group-sm">
                                    <input
                                        id="mcast_intro_folder"
                                        :value="cfg.intro.folder || ''"
                                        type="text"
                                        readonly
                                        class="form-control font-monospace"
                                        style="cursor: pointer;"
                                        :placeholder="$gettext('Nenhuma pasta selecionada')"
                                        @click="openBrowser('intro', 'folder')"
                                    >
                                    <button
                                        type="button"
                                        class="btn btn-primary"
                                        @click="openBrowser('intro', 'folder')"
                                    >
                                        {{ $gettext('Escolher Pasta') }}
                                    </button>
                                </div>
                            </div>

                            <div class="form-check form-switch">
                                <input
                                    id="mcast_intro_hide"
                                    v-model="cfg.intro.hide_metadata"
                                    class="form-check-input"
                                    type="checkbox"
                                >
                                <label class="form-check-label" for="mcast_intro_hide">
                                    {{ $gettext('Hide from Now Playing and History') }}
                                </label>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card border">
                    <div class="card-header fw-bold">
                        {{ $gettext('Playlist Outro (After Track)') }}
                    </div>
                    <div class="card-body d-flex flex-column gap-3">
                        <div>
                            <label class="form-label" for="mcast_outro_mode">
                                {{ $gettext('Trigger Mode') }}
                            </label>
                            <select id="mcast_outro_mode" v-model="cfg.outro.mode" class="form-select">
                                <option value="off">{{ $gettext('Disabled') }}</option>
                                <option value="every_track">{{ $gettext('Every track in this playlist') }}</option>
                                <option value="every_n_tracks">{{ $gettext('Every N tracks in this playlist') }}</option>
                                <option value="on_playlist_exit">{{ $gettext('When leaving this playlist (block end)') }}</option>
                            </select>
                        </div>

                        <div v-if="cfg.outro.mode === 'every_n_tracks'">
                            <label class="form-label" for="mcast_outro_every_n">
                                {{ $gettext('Play every N tracks') }}
                            </label>
                            <input
                                id="mcast_outro_every_n"
                                v-model.number="cfg.outro.every_n"
                                type="number"
                                min="1"
                                class="form-control"
                            >
                        </div>

                        <template v-if="cfg.outro.mode !== 'off'">
                            <div>
                                <label class="form-label" for="mcast_outro_source">
                                    {{ $gettext('Audio Source') }}
                                </label>
                                <select id="mcast_outro_source" v-model="cfg.outro.source_type" class="form-select">
                                    <option value="file">{{ $gettext('Specific MP3 file') }}</option>
                                    <option value="folder">{{ $gettext('Folder (random without immediate repeat)') }}</option>
                                </select>
                            </div>

                            <div v-if="cfg.outro.source_type === 'file'" class="d-flex flex-column gap-2">
                                <label class="form-label mb-0" for="mcast_outro_file">
                                    {{ $gettext('Selected Audio File') }}
                                </label>
                                <input
                                    id="mcast_outro_file"
                                    v-model="cfg.outro.media_path"
                                    type="text"
                                    class="form-control form-control-sm font-monospace"
                                    placeholder="Vinhetas/outro_playlist.mp3"
                                >
                                <div class="d-flex flex-wrap gap-2">
                                    <label class="btn btn-sm btn-outline-secondary mb-0">
                                        {{ uploadingTarget === 'outro' ? $gettext('Uploading...') : $gettext('Upload MP3') }}
                                        <input
                                            type="file"
                                            accept="audio/*,.mp3,.ogg,.wav,.flac,.m4a"
                                            class="d-none"
                                            :disabled="uploadingTarget !== null"
                                            @change="(e) => onUploadFile(e, 'outro')"
                                        >
                                    </label>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-primary"
                                        @click="openBrowser('outro', 'file')"
                                    >
                                        {{ $gettext('Include') }}
                                    </button>
                                </div>
                            </div>

                            <div v-else class="d-flex flex-column gap-2">
                                <label class="form-label mb-0" for="mcast_outro_folder">
                                    {{ $gettext('Media Folder') }}
                                </label>
                                <div class="input-group input-group-sm">
                                    <input
                                        id="mcast_outro_folder"
                                        :value="cfg.outro.folder || ''"
                                        type="text"
                                        readonly
                                        class="form-control font-monospace"
                                        style="cursor: pointer;"
                                        :placeholder="$gettext('Nenhuma pasta selecionada')"
                                        @click="openBrowser('outro', 'folder')"
                                    >
                                    <button
                                        type="button"
                                        class="btn btn-primary"
                                        @click="openBrowser('outro', 'folder')"
                                    >
                                        {{ $gettext('Escolher Pasta') }}
                                    </button>
                                </div>
                            </div>

                            <div class="form-check form-switch">
                                <input
                                    id="mcast_outro_hide"
                                    v-model="cfg.outro.hide_metadata"
                                    class="form-check-input"
                                    type="checkbox"
                                >
                                <label class="form-check-label" for="mcast_outro_hide">
                                    {{ $gettext('Hide from Now Playing and History') }}
                                </label>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <media-browser-modal
            ref="$mediaBrowser"
            :mode="browserMode"
            :confirm-label="$gettext('OK')"
            @select="onBrowserSelect"
        />
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref, useTemplateRef, watchEffect } from "vue";
import Tab from "~/components/Common/Tab.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import { useStationsPlaylistsForm } from "~/components/Stations/Playlists/Form/form.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const { form } = storeToRefs(useStationsPlaylistsForm());
const station = useStationData();
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const uploadingTarget = ref<"intro" | "outro" | null>(null);
const browserTarget = ref<"intro" | "outro">("intro");
const browserMode = ref<"file" | "folder">("file");
const $mediaBrowser = useTemplateRef("$mediaBrowser");

const openBrowser = (target: "intro" | "outro", mode: "file" | "folder") => {
    browserTarget.value = target;
    browserMode.value = mode;
    const current =
        target === "intro"
            ? mode === "folder"
                ? cfg.value?.intro.folder
                : cfg.value?.intro.media_path
            : mode === "folder"
              ? cfg.value?.outro.folder
              : cfg.value?.outro.media_path;
    $mediaBrowser.value?.open(current ?? null);
};

const onBrowserSelect = (selectedPath: string) => {
    if (!cfg.value) {
        return;
    }
    const section = browserTarget.value === "intro" ? cfg.value.intro : cfg.value.outro;
    if (browserMode.value === "folder") {
        section.folder = selectedPath;
    } else {
        section.media_path = selectedPath;
    }
};

const readFileAsBase64 = (file: File): Promise<string> =>
    new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => {
            const result = typeof reader.result === "string" ? reader.result : "";
            const commaIdx = result.indexOf(",");
            resolve(commaIdx >= 0 ? result.slice(commaIdx + 1) : result);
        };
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(file);
    });

const onUploadFile = async (event: Event, target: "intro" | "outro") => {
    const input = event.target as HTMLInputElement | null;
    const file = input?.files?.[0];
    if (!file || !station.value?.id || !cfg.value) {
        return;
    }

    uploadingTarget.value = target;
    try {
        const base64 = await readFileAsBase64(file);
        const safeName = file.name.replace(/[^\w.\-]/g, "_");
        const uploadPath = `Vinhetas/${safeName}`;

        await axios.post(`/api/station/${station.value.id}/files`, {
            path: uploadPath,
            file: base64,
        });

        if (target === "intro") {
            cfg.value.intro.media_path = uploadPath;
        } else {
            cfg.value.outro.media_path = uploadPath;
        }
        notifySuccess($gettext("Audio uploaded and selected."));
    } catch {
        notifyError($gettext("Failed to upload audio file."));
    } finally {
        uploadingTarget.value = null;
        if (input) {
            input.value = "";
        }
    }
};

watchEffect(() => {
    if (!form.value.intro_outro_config) {
        form.value.intro_outro_config = {
            intro: {
                mode: "off",
                every_n: 1,
                source_type: "file",
                media_path: null,
                folder: null,
                hide_metadata: true,
            },
            outro: {
                mode: "off",
                every_n: 1,
                source_type: "file",
                media_path: null,
                folder: null,
                hide_metadata: true,
            },
        };
    }
});

const cfg = computed(() => form.value.intro_outro_config);
</script>
