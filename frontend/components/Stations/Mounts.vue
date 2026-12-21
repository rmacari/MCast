<template>
    <card-page :title="$gettext('Mount Points')">
        <template #info>
            <p class="card-text">
                {{
                    $gettext('Mount points are how listeners connect and listen to your station. Each mount point can be a different audio format or quality. Using mount points, you can set up a high-quality stream for broadband listeners and a mobile stream for phone users.')
                }}
            </p>
        </template>
        <template #actions>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <add-button
                    :text="$gettext('Add Mount Point')"
                    @click="doCreate"
                />
                <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Link Protocol">
                    <button
                        type="button"
                        class="btn"
                        :class="linkProtocol === 'https' ? 'btn-primary' : 'btn-outline-secondary'"
                        @click="linkProtocol = 'https'"
                    >
                        HTTPS
                    </button>
                    <button
                        type="button"
                        class="btn"
                        :class="linkProtocol === 'http' ? 'btn-primary' : 'btn-outline-secondary'"
                        @click="linkProtocol = 'http'"
                    >
                        HTTP
                    </button>
                </div>
            </div>
        </template>

        <div class="card-body">
            <div v-if="loading && mounts.length === 0" class="text-center py-4">
                <div class="spinner-border spinner-border-sm text-primary" role="status" />
            </div>

            <div v-else-if="mounts.length === 0" class="text-center py-5 text-body-secondary">
                <p class="mb-2">{{ $gettext('Nenhum ponto de montagem configurado nesta estação.') }}</p>
                <add-button :text="$gettext('Add Mount Point')" @click="doCreate" />
            </div>

            <div v-else class="d-flex flex-column gap-3">
                <div
                    v-for="item in mounts"
                    :key="item.id"
                    class="mcast-mount-card p-3 p-md-4 rounded-3 border"
                >
                    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                        <div class="min-w-0 flex-fill">
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                <span class="mcast-mount-dot" aria-hidden="true" />
                                <h5 class="m-0 fw-bold">
                                    {{ item.display_name || item.name }}
                                </h5>
                                <span
                                    v-if="item.is_default"
                                    class="badge rounded-pill"
                                    style="background: rgba(16, 185, 129, 0.15); color: #10b981; border: 1px solid rgba(16, 185, 129, 0.35);"
                                >
                                    {{ $gettext('Padrão') }}
                                </span>
                                <span
                                    v-if="item.enable_autodj"
                                    class="badge rounded-pill"
                                    style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                                >
                                    AutoDJ · {{ showFormatAndBitrate(item.autodj_format ?? null, item.autodj_bitrate ?? null) }}
                                </span>
                                <span
                                    v-else
                                    class="badge rounded-pill text-bg-secondary"
                                >
                                    {{ $gettext('AutoDJ Desativado') }}
                                </span>
                            </div>

                            <div class="mcast-mount-url-box d-flex align-items-center gap-2 mt-2 px-3 py-2 rounded-2 border">
                                <code class="small text-break flex-fill">{{ formatListenUrl(item.links?.listen) }}</code>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                            <button
                                v-if="item.links?.listen"
                                type="button"
                                class="btn btn-sm"
                                :class="playingMountId === item.id ? 'btn-danger' : 'btn-outline-success'"
                                @click="togglePreview(item)"
                            >
                                {{ playingMountId === item.id ? '■ ' + $gettext('Parar') : '▶ ' + $gettext('Ouvir') }}
                            </button>
                            <copy-to-clipboard-button
                                v-if="item.links?.listen"
                                :text="formatListenUrl(item.links?.listen)"
                                class="btn-sm btn-outline-secondary"
                            />
                            <button
                                type="button"
                                class="btn btn-sm btn-primary"
                                @click="doEdit(item.links.self)"
                            >
                                {{ $gettext('Edit') }}
                            </button>
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger ms-1"
                                :title="$gettext('Delete')"
                                @click="doDelete(item.links.self)"
                            >
                                🗑
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </card-page>

    <edit-modal
        ref="$editModal"
        :create-url="listUrl"
        :new-intro-url="newIntroUrl"
        @relist="() => relist()"
        @needs-restart="() => mayNeedRestart()"
    />
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, useTemplateRef } from "vue";
import AddButton from "~/components/Common/AddButton.vue";
import CardPage from "~/components/Common/CardPage.vue";
import CopyToClipboardButton from "~/components/Common/CopyToClipboardButton.vue";
import EditModal from "~/components/Stations/Mounts/EditModal.vue";
import showFormatAndBitrate from "~/functions/showFormatAndBitrate";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useConfirmAndDelete from "~/functions/useConfirmAndDelete";
import useHasEditModal from "~/functions/useHasEditModal";
import { useMayNeedRestart } from "~/functions/useMayNeedRestart";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

interface MountItem {
    id: number;
    name: string;
    display_name?: string;
    is_default?: boolean;
    enable_autodj?: boolean;
    autodj_format?: string;
    autodj_bitrate?: number;
    links: {
        self: string;
        listen?: string;
    };
}

const { getStationApiUrl } = useApiRouter();
const listUrl = getStationApiUrl("/mounts");
const newIntroUrl = getStationApiUrl("/mounts/intro");
const { axios } = useAxios();

const mounts = ref<MountItem[]>([]);
const loading = ref(true);
const linkProtocol = ref<"https" | "http">("https");
const playingMountId = ref<number | null>(null);
let previewAudio: HTMLAudioElement | null = null;

const formatListenUrl = (rawUrl?: string): string => {
    if (!rawUrl) return "";
    if (linkProtocol.value === "http") {
        return rawUrl.replace(/^https:\/\//i, "http://").replace(":8843/", ":8880/");
    }
    return rawUrl.replace(/^http:\/\//i, "https://").replace(":8880/", ":8843/");
};

const stopPreview = () => {
    if (previewAudio) {
        previewAudio.pause();
        previewAudio.src = "";
        previewAudio = null;
    }
    playingMountId.value = null;
};

const togglePreview = (item: MountItem) => {
    if (playingMountId.value === item.id) {
        stopPreview();
        return;
    }
    const url = formatListenUrl(item.links?.listen);
    if (!url) return;
    stopPreview();
    previewAudio = new Audio(url);
    playingMountId.value = item.id;
    previewAudio.addEventListener("error", () => {
        if (playingMountId.value === item.id) playingMountId.value = null;
    });
    void previewAudio.play().catch(() => {
        playingMountId.value = null;
    });
};

const relist = async () => {
    loading.value = true;
    try {
        const { data } = await axios.get<MountItem[]>(listUrl.value);
        mounts.value = Array.isArray(data) ? data : [];
    } finally {
        loading.value = false;
    }
};

onMounted(() => {
    void relist();
});

onBeforeUnmount(() => {
    stopPreview();
});

const { $gettext } = useTranslate();

const $editModal = useTemplateRef("$editModal");
const { doCreate, doEdit } = useHasEditModal($editModal);

const { mayNeedRestart } = useMayNeedRestart();

const { doDelete } = useConfirmAndDelete(
    $gettext("Delete Mount Point?"),
    () => {
        mayNeedRestart();
        void relist();
    },
);
</script>

<style scoped>
.mcast-mount-card {
    background: var(--mc-surface-alt, rgba(148, 163, 184, 0.04));
    border-color: var(--mc-border) !important;
    transition: border-color 0.15s ease, transform 0.15s ease;
}
.mcast-mount-card:hover {
    border-color: var(--mc-primary) !important;
}
.mcast-mount-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    background: #22c55e;
    box-shadow: 0 0 8px rgba(34, 197, 94, 0.75);
    display: inline-block;
    flex-shrink: 0;
}
.mcast-mount-url-box {
    background: var(--mc-surface, rgba(15, 23, 42, 0.25));
    border-color: var(--mc-border) !important;
}
</style>

