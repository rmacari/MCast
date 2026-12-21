<template>
    <loading :loading="chartsLoading" lazy>
        <div class="d-flex flex-column gap-3">
            <!-- 3 Mini KPI Stat Tiles -->
            <div class="row g-2">
                <div class="col-4">
                    <div
                        class="p-2 px-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                    >
                        <div class="small text-body-secondary">{{ $gettext('Now') }}</div>
                        <div class="fs-5 fw-bold" style="color: var(--mc-live);">
                            {{ liveListeners }}
                        </div>
                    </div>
                </div>
                <div class="col-4">
                    <div
                        class="p-2 px-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                    >
                        <div class="small text-body-secondary">{{ $gettext('Peak 7d') }}</div>
                        <div class="fs-5 fw-bold">
                            {{ peak7d }}
                        </div>
                    </div>
                </div>
                <div class="col-4">
                    <div
                        class="p-2 px-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                    >
                        <div class="small text-body-secondary">{{ $gettext('Avg 7d') }}</div>
                        <div class="fs-5 fw-bold">
                            {{ avg7d }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Smooth Gradient SVG Area Chart (Last 7 Days) -->
            <div
                class="p-3 rounded-3 border"
                style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
            >
                <svg
                    viewBox="0 0 400 115"
                    class="w-100"
                    style="height: 118px; display: block;"
                    preserveAspectRatio="none"
                >
                    <defs>
                        <linearGradient id="mcastDashAreaGrad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" style="stop-color: var(--mc-primary); stop-opacity: 0.34;" />
                            <stop offset="100%" style="stop-color: var(--mc-primary); stop-opacity: 0.0;" />
                        </linearGradient>
                    </defs>
                    <path :d="areaPath" fill="url(#mcastDashAreaGrad)" />
                    <path
                        :d="linePath"
                        fill="none"
                        style="stroke: var(--mc-primary);"
                        stroke-width="3"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>

                <div class="d-flex justify-content-between small text-body-secondary mt-2 px-1">
                    <span v-for="(day, i) in dayLabels" :key="i">{{ day }}</span>
                </div>
            </div>
        </div>
    </loading>

    <!-- Global Multi-Station Detailed Audience Modal -->
    <div
        v-if="detailsOpen"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1085;"
        @click.self="detailsOpen = false"
    >
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div
                class="modal-content border"
                style="background: var(--mc-surface); border-color: var(--mc-border) !important;"
            >
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <div>
                        <h5 class="modal-title mb-0 fw-bold">
                            {{ $gettext('Global Audience — All Stations') }}
                        </h5>
                        <div class="small text-body-secondary">
                            {{ $gettext('Combined listener metrics across every station on this server.') }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn-close"
                        :aria-label="$gettext('Close')"
                        @click="detailsOpen = false"
                    />
                </div>
                <div class="modal-body d-flex flex-column gap-4">
                    <tabs v-if="chartsData">
                        <tab :label="$gettext('Average Listeners')">
                            <time-series-chart
                                style="width: 100%;"
                                :data="chartsData.average.metrics"
                                :alt="chartsData.average.alt"
                                :aspect-ratio="3"
                                :options="dashboardChartOptions"
                            />
                        </tab>
                        <tab :label="$gettext('Unique Listeners')">
                            <time-series-chart
                                style="width: 100%;"
                                :data="chartsData.unique.metrics"
                                :alt="chartsData.unique.alt"
                                :aspect-ratio="3"
                                :options="dashboardChartOptions"
                            />
                        </tab>
                    </tabs>

                    <div v-if="stations && stations.length > 0">
                        <h6 class="fw-bold mb-2">{{ $gettext('Breakdown by Station') }}</h6>
                        <div class="list-group">
                            <div
                                v-for="st in stations"
                                :key="st.station.id"
                                class="list-group-item d-flex align-items-center justify-content-between gap-3"
                                style="background: var(--mc-surface-2); border-color: var(--mc-border);"
                            >
                                <div>
                                    <div class="fw-semibold">{{ st.station.name }}</div>
                                    <div class="small text-body-secondary">
                                        {{ st.listeners.total }} {{ $gettext('Listeners') }} · {{ st.listeners.unique }} {{ $gettext('Unique') }}
                                    </div>
                                </div>
                                <router-link
                                    class="btn btn-sm btn-outline-primary"
                                    :to="{
                                        name: 'stations:reports:listeners',
                                        params: { station_id: st.station.id }
                                    }"
                                    @click="detailsOpen = false"
                                >
                                    {{ $gettext('Station Report') }} ↗
                                </router-link>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="background: var(--mc-surface-2); border-color: var(--mc-border);">
                    <button type="button" class="btn btn-sm btn-primary" @click="detailsOpen = false">
                        {{ $gettext('Close') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { computed, ref } from "vue";
import TimeSeriesChart from "~/components/Common/Charts/TimeSeriesChart.vue";
import Loading from "~/components/Common/Loading.vue";
import Tab from "~/components/Common/Tab.vue";
import Tabs from "~/components/Common/Tabs.vue";
import { ApiNowPlaying } from "~/entities/ApiInterfaces.ts";
import { QueryKeys } from "~/entities/Queries.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import { useLuxon } from "~/vendor/luxon.ts";

const props = withDefaults(
    defineProps<{
        chartsUrl: string;
        liveListeners?: number;
        stations?: ApiNowPlaying[];
    }>(),
    {
        liveListeners: 0,
        stations: () => [],
    },
);

const { DateTime } = useLuxon();
const { $gettext } = useTranslate();
const { axios } = useAxios();

const detailsOpen = ref(false);
const openDetails = () => {
    detailsOpen.value = true;
};
defineExpose({ openDetails });

const dashboardChartOptions = {
    options: {
        scales: {
            x: {
                min: Number(DateTime.utc().minus({ days: 30 }).toMillis()),
            },
        },
    },
};

type ChartData = {
    average: { metrics: any[]; alt: any[] };
    unique: { metrics: any[]; alt: any[] };
};

const { data: chartsData, isLoading: chartsLoading } = useQuery<ChartData>({
    queryKey: [QueryKeys.Dashboard, "charts"],
    queryFn: async ({ signal }) => {
        const { data } = await axios.get(props.chartsUrl, { signal });
        return data;
    },
    placeholderData: () => ({
        average: { metrics: [], alt: [] },
        unique: { metrics: [], alt: [] },
    }),
    staleTime: 60 * 60 * 1000,
});

// Build 7-day aggregated daily series across ALL stations
const dailyTotals = computed(() => {
    const days: Array<{ key: string; label: string; value: number }> = [];
    const today = DateTime.local().startOf("day");

    for (let i = 6; i >= 0; i--) {
        const dt = today.minus({ days: i });
        days.push({
            key: dt.toISODate() ?? "",
            label: i === 0 ? $gettext("Today") : dt.toFormat("ccc"),
            value: 0,
        });
    }

    const byKey = new Map(days.map((d) => [d.key, d]));
    const datasets =
        chartsData.value?.unique?.metrics?.length
            ? chartsData.value.unique.metrics
            : chartsData.value?.average?.metrics ?? [];

    for (const ds of datasets) {
        const pts = Array.isArray(ds?.data) ? ds.data : [];
        for (const pt of pts) {
            if (!pt || pt.x == null || pt.y == null) {
                continue;
            }
            const k = DateTime.fromMillis(Number(pt.x)).toISODate() ?? "";
            const bucket = byKey.get(k);
            if (bucket) {
                bucket.value += Number(pt.y) || 0;
            }
        }
    }

    // Ensure Today reflects at least liveListeners
    if (days.length > 0 && props.liveListeners > days[days.length - 1].value) {
        days[days.length - 1].value = props.liveListeners;
    }

    return days;
});

const dayLabels = computed(() => dailyTotals.value.map((d) => d.label));

const peak7d = computed(() =>
    Math.round(Math.max(0, ...dailyTotals.value.map((d) => d.value))),
);

const avg7d = computed(() => {
    const vals = dailyTotals.value.map((d) => d.value);
    if (!vals.length) {
        return 0;
    }
    const sum = vals.reduce((a, b) => a + b, 0);
    return Math.round(sum / vals.length);
});

// Smooth Catmull-Rom / cubic Bezier SVG path
const svgPoints = computed(() => {
    const vals = dailyTotals.value.map((d) => d.value);
    const maxVal = Math.max(1, ...vals);
    const w = 400;
    const h = 115;
    const padTop = 14;
    const padBottom = 10;
    const usableH = h - padTop - padBottom;

    return vals.map((v, idx) => ({
        x: vals.length > 1 ? (idx / (vals.length - 1)) * w : w / 2,
        y: padTop + usableH - (v / maxVal) * usableH,
    }));
});

const linePath = computed(() => {
    const pts = svgPoints.value;
    if (!pts.length) {
        return "M0,105 L400,105";
    }
    let d = `M${pts[0].x.toFixed(1)},${pts[0].y.toFixed(1)}`;
    for (let i = 0; i < pts.length - 1; i++) {
        const p0 = pts[i];
        const p1 = pts[i + 1];
        const cx = ((p0.x + p1.x) / 2).toFixed(1);
        d += ` C${cx},${p0.y.toFixed(1)} ${cx},${p1.y.toFixed(1)} ${p1.x.toFixed(1)},${p1.y.toFixed(1)}`;
    }
    return d;
});

const areaPath = computed(() => `${linePath.value} L400,115 L0,115 Z`);
</script>
