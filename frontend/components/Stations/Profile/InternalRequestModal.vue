<template>
    <modal
        id="internal_request_modal"
        ref="$modal"
        size="lg"
        :title="$gettext('Listener Request')"
        hide-footer
    >
        <div class="d-flex flex-column gap-3">
            <!-- 1. Track search -->
            <div>
                <label for="int-req-search" class="form-label small fw-semibold mb-1">
                    {{ $gettext('Search track') }}
                </label>
                <div class="input-group input-group-sm">
                    <input
                        id="int-req-search"
                        v-model="searchQuery"
                        type="text"
                        class="form-control"
                        :placeholder="$gettext('Type song title or artist...')"
                        @input="onSearchInput"
                        @keydown.enter.prevent="searchTracks"
                    >
                    <button type="button" class="btn btn-outline-secondary" :disabled="searching" @click="searchTracks">
                        {{ searching ? '...' : '🔍' }}
                    </button>
                </div>

                <div v-if="results.length > 0 && !selectedTrack" class="list-group mt-2" style="max-height: 220px; overflow-y: auto;">
                    <button
                        v-for="item in results"
                        :key="item.request_id"
                        type="button"
                        class="list-group-item list-group-item-action py-2 px-3 d-flex justify-content-between align-items-center"
                        @click="selectTrack(item)"
                    >
                        <div class="text-truncate pe-2">
                            <div class="fw-semibold small text-truncate">{{ item.song.title }}</div>
                            <small class="text-body-secondary">{{ item.song.artist }}</small>
                        </div>
                        <span class="badge text-bg-primary">{{ $gettext('Select') }}</span>
                    </button>
                </div>

                <div v-if="selectedTrack" class="mt-2 p-2 rounded border border-primary d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-semibold small">🎵 {{ selectedTrack.song.title }}</div>
                        <small class="text-body-secondary">{{ selectedTrack.song.artist }}</small>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="selectedTrack = null">
                        {{ $gettext('Change') }}
                    </button>
                </div>
            </div>

            <!-- 2. Listener announcement fields -->
            <div class="p-3 rounded border">
                <div class="form-check form-switch mb-2">
                    <input id="int-req-announce" v-model="announceEnabled" type="checkbox" class="form-check-input">
                    <label class="form-check-label small fw-semibold" for="int-req-announce">
                        {{ $gettext('Announce request with AI announcer') }}
                    </label>
                </div>

                <div v-if="announceEnabled" class="row g-2 mt-1">
                    <div class="col-md-6">
                        <label for="int-req-name" class="form-label small mb-1">{{ $gettext('Listener name') }}</label>
                        <input
                            id="int-req-name"
                            v-model.trim="requesterName"
                            type="text"
                            maxlength="40"
                            class="form-control form-control-sm"
                            :placeholder="$gettext('Enter your name')"
                        >
                    </div>
                    <div class="col-md-6">
                        <div class="form-check mb-1">
                            <input id="int-req-ded-check" v-model="hasDedication" type="checkbox" class="form-check-input">
                            <label class="form-check-label small" for="int-req-ded-check">
                                {{ $gettext('Dedicate to someone') }}
                            </label>
                        </div>
                        <input
                            v-if="hasDedication"
                            v-model.trim="dedicateeName"
                            type="text"
                            maxlength="40"
                            class="form-control form-control-sm"
                            :placeholder="$gettext('Who is it for?')"
                        >
                    </div>
                </div>
            </div>

            <div v-if="errorMsg" class="alert alert-danger py-2 small mb-0">{{ errorMsg }}</div>

            <!-- 3. Actions -->
            <div class="d-flex flex-wrap justify-content-end gap-2">
                <button type="button" class="btn btn-secondary btn-sm" :disabled="submitting" @click="hide">
                    {{ $gettext('Cancel') }}
                </button>
                <button
                    type="button"
                    class="btn btn-outline-primary btn-sm"
                    :disabled="submitting || !selectedTrack"
                    @click="submit(false)"
                >
                    ➕ {{ $gettext('Add to queue') }}
                </button>
                <button
                    type="button"
                    class="btn btn-primary btn-sm"
                    :disabled="submitting || !selectedTrack"
                    @click="submit(true)"
                >
                    ⚡ {{ $gettext('Play next (skip queue)') }}
                </button>
            </div>
        </div>
    </modal>
</template>

<script setup lang="ts">
import { ref, useTemplateRef } from "vue";
import Modal from "~/components/Common/Modal.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useHasModal } from "~/functions/useHasModal.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface RequestItem {
    request_id: string;
    request_url: string;
    song: {
        title: string;
        artist: string;
    };
}

const emit = defineEmits<(e: "queued") => void>();

const { $gettext } = useTranslate();
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();

const { getStationApiUrl } = useApiRouter();
const requestsListUri = getStationApiUrl("/requests");
const $modal = useTemplateRef("$modal");
const { show, hide } = useHasModal($modal);

const searchQuery = ref("");
const searching = ref(false);
const results = ref<RequestItem[]>([]);
const selectedTrack = ref<RequestItem | null>(null);
const announceEnabled = ref(true);
const requesterName = ref("");
const hasDedication = ref(false);
const dedicateeName = ref("");
const errorMsg = ref("");
const submitting = ref(false);

let searchTimer: ReturnType<typeof setTimeout> | null = null;

const open = () => {
    searchQuery.value = "";
    results.value = [];
    selectedTrack.value = null;
    announceEnabled.value = true;
    requesterName.value = "";
    hasDedication.value = false;
    dedicateeName.value = "";
    errorMsg.value = "";
    submitting.value = false;
    show();
    void searchTracks();
};

const onSearchInput = () => {
    selectedTrack.value = null;
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        void searchTracks();
    }, 300);
};

const searchTracks = async () => {
    searching.value = true;
    try {
        const { data } = await axios.get<{ rows?: RequestItem[] } | RequestItem[]>(requestsListUri.value, {
            params: {
                internal: true,
                rowCount: 20,
                current: 1,
                searchPhrase: searchQuery.value.trim(),
            },
        });
        results.value = Array.isArray(data) ? data : (data?.rows ?? []);
    } catch {
        results.value = [];
    } finally {
        searching.value = false;
    }
};

const selectTrack = (item: RequestItem) => {
    selectedTrack.value = item;
    errorMsg.value = "";
};

const submit = async (skipDelay: boolean) => {
    if (!selectedTrack.value || submitting.value) return;
    errorMsg.value = "";

    if (announceEnabled.value && requesterName.value.trim().length < 2) {
        errorMsg.value = $gettext("Please enter a valid name or uncheck the announcement option.");
        return;
    }
    if (announceEnabled.value && hasDedication.value && dedicateeName.value.trim().length < 2) {
        errorMsg.value = $gettext("Please enter who you want to dedicate this song to.");
        return;
    }

    submitting.value = true;
    try {
        const { data } = await axios.post<{ success: boolean; message: string }>(selectedTrack.value.request_url, {
            announce_enabled: announceEnabled.value,
            requester_name: announceEnabled.value ? requesterName.value.trim() : "",
            has_dedication: announceEnabled.value && hasDedication.value,
            dedicatee_name: announceEnabled.value && hasDedication.value ? dedicateeName.value.trim() : "",
            skip_delay: skipDelay,
            idempotency_key: `int-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
        });

        if (data.success) {
            notifySuccess(data.message);
            hide();
            emit("queued");
        } else {
            errorMsg.value = data.message;
            notifyError(data.message);
        }
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        errorMsg.value = msg || $gettext("Could not submit your request. Please try again.");
    } finally {
        submitting.value = false;
    }
};

defineExpose({ open });
</script>
