<template>
    <dashboard-no-sidebar>
        <div
            id="dashboard"
            class="row-of-cards"
        >
            <section
                class="card"
                role="region"
                :aria-label="$gettext('Account Details')"
            >
                <user-info-panel>
                    <router-link
                        class="btn btn-dark"
                        role="button"
                        :to="{ name: 'profile:index'}"
                    >
                        <icon-ic-account-circle/>
                        <span>{{ $gettext('My Account') }}</span>
                    </router-link>
                    <router-link
                        v-if="showAdmin"
                        class="btn btn-dark"
                        role="button"
                        :to="{ name: 'admin:index' }"
                    >
                        <icon-ic-settings/>
                        <span>{{ $gettext('Administration') }}</span>
                    </router-link>
                </user-info-panel>

                <template v-if="!notificationsLoading && notifications && notifications.length > 0">
                    <div
                        v-for="notification in notifications"
                        :key="notification.id"
                        :id="notification.id"
                        class="card-body d-flex align-items-center alert flex-md-row flex-column"
                        :class="'alert-'+notification.type"
                        role="alert"
                        aria-live="polite"
                    >
                        <div
                            v-if="'info' === notification.type"
                            class="flex-shrink-0 me-3"
                        >
                            <icon-ic-info class="lg"/>
                        </div>
                        <div
                            v-else
                            class="flex-shrink-0 me-3"
                        >
                            <icon-ic-warning class="lg"/>
                        </div>
                        <div class="flex-fill">
                            <h4>{{ notification.title }}</h4>
                            <p class="card-text">
                                {{ notification.body }}
                            </p>
                        </div>
                        <div
                            v-if="notification.actionLabel && notification.actionUrl"
                            class="flex-shrink-0 ms-md-3 mt-3 mt-md-0"
                        >
                            <a
                                class="btn btn-sm"
                                :class="'btn-'+notification.type"
                                :href="notification.actionUrl"
                                target="_blank"
                            >
                                {{ notification.actionLabel }}
                            </a>
                        </div>
                    </div>
                </template>
            </section>

            <div class="row g-4 align-items-stretch">
                <div :class="showCharts ? 'col-lg-6 d-flex flex-column' : 'col-12 d-flex flex-column'">
                    <card-page header-id="hdr_stations" class="h-100 mb-0">
                        <template #header="{id}">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="flex-fill d-flex align-items-center gap-2">
                                    <h2
                                        :id="id"
                                        class="card-title m-0"
                                    >
                                        {{ $gettext('Station Overview') }}
                                    </h2>
                                    <span
                                        v-if="stationRows.length > 0"
                                        class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary fw-semibold"
                                    >
                                        {{ stationRows.length }}
                                    </span>
                                </div>
                                <div
                                    v-if="showAdmin"
                                    class="flex-shrink-0"
                                >
                                    <router-link
                                        class="btn btn-sm border-0 fw-semibold d-inline-flex align-items-center gap-1"
                                        style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                                        :to="{ name: 'admin:stations:index' }"
                                    >
                                        <icon-ic-settings/>
                                        <span>{{ $gettext('Manage Stations') }}</span>
                                    </router-link>
                                </div>
                            </div>
                        </template>

                        <div class="card-body d-flex flex-column gap-3">
                            <div v-if="stationRows.length >= 3">
                                <input
                                    v-model="stationSearch"
                                    type="search"
                                    class="form-control form-control-sm"
                                    :placeholder="$gettext('Filtrar estações...')"
                                >
                            </div>

                            <div
                                v-if="filteredStations.length === 0"
                                class="text-center py-4 text-muted small"
                            >
                                {{ $gettext('Nenhuma estação encontrada.') }}
                            </div>

                            <div
                                v-for="item in filteredStations"
                                :key="item.station.id"
                                class="mcast-dash-station border rounded-3 p-3 d-flex flex-column gap-3"
                            >
                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <span class="fw-bold fs-6">
                                            {{ item.station.name }}
                                        </span>
                                        <span
                                            class="badge rounded-pill d-inline-flex align-items-center gap-1 px-2 py-1"
                                            :style="item.is_online
                                                ? 'background: var(--mc-live-soft); color: var(--mc-live);'
                                                : 'background: var(--mc-surface-2); color: var(--mc-muted);'"
                                        >
                                            <span
                                                class="rounded-circle d-inline-block"
                                                style="width: 7px; height: 7px;"
                                                :style="item.is_online ? 'background: var(--mc-live);' : 'background: var(--mc-muted);'"
                                            />
                                            {{ item.is_online ? $gettext('On Air') : $gettext('Offline') }}
                                        </span>
                                        <component
                                            :is="item.links.listeners ? 'a' : 'span'"
                                            :href="item.links.listeners || undefined"
                                            class="badge rounded-pill border text-decoration-none text-body-secondary fw-semibold px-2 py-1 d-inline-flex align-items-center gap-1"
                                            style="background: var(--mc-surface-2);"
                                        >
                                            <icon-ic-headphones class="sm"/>
                                            <span>{{ item.listeners.total }}</span>
                                        </component>
                                    </div>

                                    <div class="d-flex align-items-center gap-2">
                                        <a
                                            v-if="item.station.is_public"
                                            :href="item.links.public"
                                            target="_blank"
                                            class="btn btn-sm btn-outline-secondary"
                                        >
                                            {{ $gettext('Public Page') }} ↗
                                        </a>
                                        <router-link
                                            class="btn btn-primary btn-sm px-3 fw-semibold"
                                            :to="{
                                                name: 'stations:index',
                                                params: {
                                                    station_id: item.station.id
                                                }
                                            }"
                                            role="button"
                                        >
                                            {{ $gettext('Manage') }} →
                                        </router-link>
                                    </div>
                                </div>

                                <div
                                    class="d-flex align-items-center gap-3 p-2 rounded-3"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <play-button
                                        class="file-icon btn-lg flex-shrink-0"
                                        :stream="{
                                            url: item.station.listen_url,
                                            title: item.station.name,
                                            isStream: true
                                        }"
                                    />
                                    <album-art
                                        v-if="showAlbumArt && item.now_playing?.song?.art"
                                        :src="item.now_playing.song.art"
                                        class="flex-shrink-0 rounded-2 overflow-hidden"
                                        :width="44"
                                    />
                                    <div class="min-w-0 flex-fill">
                                        <div
                                            class="text-uppercase fw-bold text-body-secondary"
                                            style="font-size: 0.68rem; letter-spacing: 0.04em;"
                                        >
                                            {{ $gettext('Now Playing') }}
                                        </div>
                                        <div
                                            v-if="!item.is_online"
                                            class="small text-muted"
                                        >
                                            {{ $gettext('Station Offline') }}
                                        </div>
                                        <template v-else-if="item.now_playing?.song?.title !== ''">
                                            <div class="fw-semibold text-truncate small">
                                                {{ item.now_playing?.song?.title }}
                                            </div>
                                            <div class="text-body-secondary text-truncate" style="font-size: 0.78rem;">
                                                {{ item.now_playing?.song?.artist }}
                                            </div>
                                        </template>
                                        <div
                                            v-else
                                            class="fw-semibold text-truncate small"
                                        >
                                            {{ item.now_playing?.song?.text }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </card-page>
                </div>

                <div
                    v-if="showCharts"
                    class="col-lg-6 d-flex flex-column"
                >
                    <card-page
                        header-id="hdr_listeners_per_station"
                        class="h-100 mb-0"
                    >
                        <template #header="{id}">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="flex-fill">
                                    <h3
                                        :id="id"
                                        class="card-title"
                                    >
                                        {{ $gettext('Listeners Per Station') }}
                                    </h3>
                                </div>
                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <button
                                        type="button"
                                        class="btn btn-sm border-0 fw-semibold"
                                        style="background: var(--mc-primary-soft); color: var(--mc-primary);"
                                        @click="openGlobalAudience"
                                    >
                                        {{ $gettext('Full Report') }} ↗
                                    </button>
                                </div>
                            </div>
                        </template>

                        <div
                            id="charts"
                            class="card-body"
                        >
                            <dashboard-charts
                                ref="$dashboardCharts"
                                :charts-url="chartsUrl"
                                :live-listeners="totalLiveListeners"
                                :stations="stationsItemProvider.rows.value"
                            />
                        </div>
                    </card-page>
                </div>
            </div>
        </div>
    </dashboard-no-sidebar>
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { computed, ref, useTemplateRef } from "vue";
import UserInfoPanel from "~/components/Account/UserInfoPanel.vue";
import AlbumArt from "~/components/Common/AlbumArt.vue";
import PlayButton from "~/components/Common/Audio/PlayButton.vue";
import CardPage from "~/components/Common/CardPage.vue";
import DashboardCharts from "~/components/DashboardCharts.vue";
import DashboardNoSidebar from "~/components/Layout/DashboardNoSidebar.vue";
import {
    ApiNotification,
    ApiNowPlaying,
    GlobalPermissions,
    HasLinks,
} from "~/entities/ApiInterfaces.ts";
import { QueryKeys } from "~/entities/Queries.ts";
import { useApiItemProvider } from "~/functions/dataTable/useApiItemProvider.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useOptionalStorage from "~/functions/useOptionalStorage";
import { useUserAllowed } from "~/functions/useUserAllowed.ts";
import { useAxios } from "~/vendor/axios";
import { useAzuraCastDashboardGlobals } from "~/vendor/azuracast.ts";
import { useTranslate } from "~/vendor/gettext";
import IconIcAccountCircle from "~icons/ic/baseline-account-circle";
import IconIcHeadphones from "~icons/ic/baseline-headphones";
import IconIcInfo from "~icons/ic/baseline-info";
import IconIcSettings from "~icons/ic/baseline-settings";
import IconIcWarning from "~icons/ic/baseline-warning";

const { showCharts, showAlbumArt } = useAzuraCastDashboardGlobals();

const { userAllowed } = useUserAllowed();
const showAdmin = userAllowed(GlobalPermissions.View);

const { getApiUrl } = useApiRouter();

const notificationsUrl = getApiUrl("/frontend/dashboard/notifications");
const chartsUrl = getApiUrl("/frontend/dashboard/charts");
const stationsUrl = getApiUrl("/frontend/dashboard/stations");

const chartsVisible = useOptionalStorage<boolean>("dashboard_show_chart", true);

const { $gettext } = useTranslate();

const langShowHideCharts = computed(() => {
    return chartsVisible.value
        ? $gettext("Hide Charts")
        : $gettext("Show Charts");
});

const { axios } = useAxios();

const { data: notifications, isLoading: notificationsLoading } = useQuery<
    ApiNotification[]
>({
    queryKey: [QueryKeys.Dashboard, "notifications"],
    queryFn: async ({ signal }) => {
        const { data } = await axios.get<ApiNotification[]>(
            notificationsUrl.value,
            { signal },
        );
        return data;
    },
});

type ApiDashboard = ApiNowPlaying & Required<HasLinks>;

const stationSearch = ref("");

const stationsItemProvider = useApiItemProvider<ApiDashboard>(
    stationsUrl,
    [QueryKeys.Dashboard, "stations"],
    {
        refetchInterval: 15 * 1000,
    },
);

const stationRows = computed(() => stationsItemProvider.rows.value ?? []);

const filteredStations = computed(() => {
    const q = stationSearch.value.trim().toLowerCase();
    if (!q) {
        return stationRows.value;
    }
    return stationRows.value.filter((row) =>
        String(row.station?.name ?? "").toLowerCase().includes(q),
    );
});

const $dashboardCharts = useTemplateRef("$dashboardCharts");

const openGlobalAudience = () => {
    $dashboardCharts.value?.openDetails();
};

const totalLiveListeners = computed(() =>
    (stationsItemProvider.rows.value ?? []).reduce(
        (sum, row) => sum + (row.listeners?.total ?? 0),
        0,
    ),
);
</script>
