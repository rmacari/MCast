<template>
    <section
        id="profile-frontend"
        class="card mcast-ctrl-card"
        role="region"
        aria-labelledby="hdr_frontend"
    >
        <div class="mcast-ctrl-head">
            <div class="mcast-ctrl-title-wrap">
                <div class="mcast-ctrl-icon">
                    <icon-bi-broadcast/>
                </div>
                <div class="min-w-0">
                    <h3
                        id="hdr_frontend"
                        class="mcast-ctrl-title mb-0"
                    >
                        {{ $gettext('Broadcasting') }}
                    </h3>
                    <div class="mcast-ctrl-sub">{{ frontendName }}</div>
                </div>
            </div>
            <span
                class="mcast-status-pill"
                :class="profileData.services.frontendRunning ? 'is-on' : 'is-off'"
            >
                <span class="mcast-status-dot"/>
                {{ profileData.services.frontendRunning ? $gettext('Online') : $gettext('Stopped') }}
            </span>
        </div>

        <div class="mcast-ctrl-meta">
            {{ $gettext('Port') }} <strong>{{ profileData.frontendPort }}</strong> · {{ frontendName }}
        </div>

        <template v-if="userAllowedForStation(StationPermissions.Broadcasting)">
            <div class="mcast-ctrl-actions">
                <template v-if="stationData.hasStarted">
                    <button
                        type="button"
                        class="mcast-ctrl-btn"
                        @click="doRestart"
                    >
                        <icon-ic-update/>
                        <span>{{ $gettext('Restart') }}</span>
                    </button>
                    <button
                        v-if="!profileData.services.frontendRunning"
                        type="button"
                        class="mcast-ctrl-btn is-success"
                        @click="doStart()"
                    >
                        <icon-ic-play-arrow/>
                        <span>{{ $gettext('Start') }}</span>
                    </button>
                    <button
                        v-if="profileData.services.frontendRunning"
                        type="button"
                        class="mcast-ctrl-btn is-danger"
                        @click="doStop()"
                    >
                        <icon-ic-stop/>
                        <span>{{ $gettext('Stop') }}</span>
                    </button>
                </template>
                <button
                    type="button"
                    class="mcast-ctrl-btn is-icon"
                    :title="$gettext('Show Credentials')"
                    @click="credentialsModalOpen = true"
                >
                    <icon-ic-vpn-key/>
                </button>
            </div>
        </template>
    </section>

    <div
        v-if="credentialsModalOpen && userAllowedForStation(StationPermissions.Broadcasting)"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1085;"
        @click.self="credentialsModalOpen = false"
    >
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <h5 class="modal-title mb-0 fw-bold">
                        {{ $gettext('Credenciais de Transmissão') }} — {{ frontendName }}
                    </h5>
                    <button
                        type="button"
                        class="btn-close"
                        :aria-label="$gettext('Close')"
                        @click="credentialsModalOpen = false"
                    />
                </div>
                <div class="modal-body p-0">
                    <table class="table table-striped mb-0 small">
                    <tbody>
                        <tr class="align-middle">
                            <td>
                                <a
                                    :href="profileData.frontendAdminUri"
                                    target="_blank"
                                >
                                    {{ $gettext('Administration') }}
                                </a>
                            </td>
                            <td class="px-0">
                                <div>
                                    {{ $gettext('Username:') }}
                                    <span class="text-monospace">admin</span>
                                </div>
                                <div>
                                    {{ $gettext('Password:') }}
                                    <span class="text-monospace">{{ profileData.frontendAdminPassword }}</span>
                                </div>
                            </td>
                            <td class="px-0">
                                <copy-to-clipboard-button
                                    :text="profileData.frontendAdminPassword"
                                    hide-text
                                />
                            </td>
                        </tr>
                        <tr class="align-middle">
                            <td>
                                {{ $gettext('Port') }}
                            </td>
                            <td
                                class="ps-0"
                                colspan="2"
                            >
                                {{ profileData.frontendPort }}
                                <div
                                    v-if="isShoutcast"
                                    class="form-text"
                                >
                                    {{
                                        $gettext('Some clients may require that you enter a port number that is either one above or one below this number.')
                                    }}
                                </div>
                            </td>
                        </tr>
                        <tr class="align-middle">
                            <td>
                                {{ $gettext('Source') }}
                            </td>
                            <td class="px-0">
                                <div>
                                    {{ $gettext('Username:') }}
                                    <span class="text-monospace">source</span>
                                </div>
                                <div>
                                    {{ $gettext('Password:') }}
                                    <span class="text-monospace">{{ profileData.frontendSourcePassword }}</span>
                                </div>
                            </td>
                            <td class="px-0">
                                <copy-to-clipboard-button
                                    :text="profileData.frontendSourcePassword"
                                    hide-text
                                />
                            </td>
                        </tr>
                        <tr class="align-middle">
                            <td>
                                {{ $gettext('Relay') }}
                            </td>
                            <td class="px-0">
                                <div>
                                    {{ $gettext('Username:') }}
                                    <span class="text-monospace">relay</span>
                                </div>
                                <div>
                                    {{ $gettext('Password:') }}
                                    <span class="text-monospace">{{ profileData.frontendRelayPassword }}</span>
                                </div>
                            </td>
                            <td class="px-0">
                                <copy-to-clipboard-button
                                    :text="profileData.frontendRelayPassword"
                                    hide-text
                                />
                            </td>
                        </tr>
                    </tbody>
                    </table>
                </div>
                <div class="modal-footer" style="border-color: var(--mc-border);">
                    <button
                        type="button"
                        class="btn btn-sm btn-secondary"
                        @click="credentialsModalOpen = false"
                    >
                        {{ $gettext('Close') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import CopyToClipboardButton from "~/components/Common/CopyToClipboardButton.vue";
import useMakeApiCall from "~/components/Stations/Profile/useMakeApiCall.ts";
import { useStationProfileData } from "~/components/Stations/Profile/useProfileQuery.ts";
import {
    FrontendAdapters,
    StationPermissions,
} from "~/entities/ApiInterfaces.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import { useTranslate } from "~/vendor/gettext";
import IconBiBroadcast from "~icons/bi/broadcast";
import IconIcVpnKey from "~icons/ic/baseline-vpn-key";
import IconIcPlayArrow from "~icons/ic/baseline-play-arrow";
import IconIcStop from "~icons/ic/baseline-stop";
import IconIcUpdate from "~icons/ic/baseline-update";

const stationData = useStationData();
const profileData = useStationProfileData();

const { userAllowedForStation } = useUserAllowedForStation();

const { getStationApiUrl } = useApiRouter();

const frontendRestartUri = getStationApiUrl("/frontend/restart");
const frontendStartUri = getStationApiUrl("/frontend/start");
const frontendStopUri = getStationApiUrl("/frontend/stop");

const credentialsModalOpen = ref(false);

const { $gettext } = useTranslate();

const frontendName = computed(() => {
    switch (stationData.value.frontendType) {
        case FrontendAdapters.Icecast:
            return "Icecast";

        case FrontendAdapters.Rsas:
            return "Rocket Streaming Audio Server (RSAS)";

        case FrontendAdapters.Shoutcast:
            return "Shoutcast";

        default:
            return "";
    }
});

const isShoutcast = computed(() => {
    return stationData.value.frontendType === FrontendAdapters.Shoutcast;
});

const doRestart = useMakeApiCall(frontendRestartUri, {
    title: $gettext("Restart service?"),
    confirmButtonText: $gettext("Restart"),
});

const doStart = useMakeApiCall(frontendStartUri, {
    title: $gettext("Start service?"),
    confirmButtonText: $gettext("Start"),
    confirmButtonClass: "btn-success",
});

const doStop = useMakeApiCall(frontendStopUri, {
    title: $gettext("Stop service?"),
    confirmButtonText: $gettext("Stop"),
    confirmButtonClass: "btn-danger",
});
</script>
