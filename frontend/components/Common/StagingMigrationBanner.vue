<template>
    <div v-if="isAdmin && status?.staging" class="alert alert-warning border shadow-sm mb-3" role="status">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
            <div>
                <div class="fw-bold">
                    {{
                        isReadyForCutover
                            ? $gettext('Migration validated — ready for cutover')
                            : $gettext('Migration in validation')
                    }}
                </div>
                <div v-if="!status.auto_checks_passed" class="small mt-1">
                    <div>{{ $gettext('Pending checks before running cutover:') }}</div>
                    <ul class="mb-0 ps-3 mt-1">
                        <li v-for="code in status.pending_codes" :key="code">{{ pendingLabel(code) }}</li>
                    </ul>
                </div>
                <div v-else class="small mt-1">
                    <div class="form-check mb-1">
                        <input
                            id="mcast-staging-human-confirm"
                            v-model="humanConfirmed"
                            type="checkbox"
                            class="form-check-input"
                        >
                        <label class="form-check-label" for="mcast-staging-human-confirm">
                            {{ $gettext('I have confirmed the stations, playlists, mount points, and live audio on staging.') }}
                        </label>
                    </div>
                    <div v-if="isReadyForCutover" class="mt-2 d-flex flex-wrap align-items-center gap-2">
                        <span>{{ $gettext('After confirming the data and station operation, run on the server:') }}</span>
                        <code class="px-2 py-1 rounded bg-body-tertiary border">{{ cutoverCmd }}</code>
                        <button type="button" class="btn btn-sm btn-primary" @click="copyCommand">
                            {{ copied ? $gettext('Copied!') : $gettext('Copy command') }}
                        </button>
                    </div>
                </div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="loading" @click="loadStatus">
                {{ $gettext('Refresh checks') }}
            </button>
        </div>
    </div>

    <div
        v-else-if="isAdmin && status?.cutover_completed && !completionDismissed"
        class="alert alert-success alert-dismissible border shadow-sm mb-3"
        role="status"
    >
        <strong>{{ $gettext('Cutover completed successfully.') }}</strong>
        {{ $gettext('MCast is now running on the official server ports.') }}
        <button type="button" class="btn-close" :aria-label="$gettext('Close')" @click="dismissCompletion" />
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { GlobalPermissions } from "~/entities/ApiInterfaces.ts";
import { useUserAllowed } from "~/functions/useUserAllowed.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface StagingStatus {
    staging: boolean;
    cutover_completed?: boolean;
    cutover_completed_at?: string | null;
    cutover_command?: string;
    auto_checks_passed?: boolean;
    pending_codes?: string[];
}

const { $gettext } = useTranslate();
const { axios } = useAxios();
const { userAllowed } = useUserAllowed();

const isAdmin = computed(() => userAllowed(GlobalPermissions.All));
const status = ref<StagingStatus | null>(null);
const loading = ref(false);
const humanConfirmed = ref(false);
const copied = ref(false);
const completionDismissed = ref(false);

const cutoverCmd = computed(() => status.value?.cutover_command || "./docker.sh cutover");
const isReadyForCutover = computed(() => Boolean(status.value?.auto_checks_passed && humanConfirmed.value));

const pendingLabel = (code: string): string => {
    switch (code) {
        case "no_stations":
            return $gettext("No stations migrated yet.");
        case "stations_disabled":
            return $gettext("Migrated station(s) are disabled.");
        case "missing_media_or_playlists":
            return $gettext("Media files or playlist links are missing.");
        case "missing_mounts":
            return $gettext("No mount points configured on migrated station(s).");
        case "autodj_or_queue_not_ready":
            return $gettext("AutoDJ or song queue is not active yet.");
        default:
            return code;
    }
};

const loadStatus = async (): Promise<void> => {
    if (!isAdmin.value) return;
    loading.value = true;
    try {
        const { data } = await axios.get<StagingStatus>("/api/admin/migration-staging-status");
        status.value = data;
        if (data.cutover_completed && data.cutover_completed_at) {
            const key = `mcast_cutover_dismissed_${data.cutover_completed_at}`;
            completionDismissed.value = localStorage.getItem(key) === "1";
        }
    } catch {
        status.value = null;
    } finally {
        loading.value = false;
    }
};

const dismissCompletion = (): void => {
    completionDismissed.value = true;
    const ts = status.value?.cutover_completed_at || "done";
    localStorage.setItem(`mcast_cutover_dismissed_${ts}`, "1");
};

const copyCommand = async (): Promise<void> => {
    const text = cutoverCmd.value;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            const ta = document.createElement("textarea");
            ta.value = text;
            ta.style.position = "fixed";
            ta.style.opacity = "0";
            document.body.appendChild(ta);
            ta.select();
            document.execCommand("copy");
            document.body.removeChild(ta);
        }
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2500);
    } catch {
        copied.value = false;
    }
};

onMounted(() => { void loadStatus(); });
</script>
