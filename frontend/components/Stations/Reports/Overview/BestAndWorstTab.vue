<template>
    <loading
        :loading="isLoading"
        lazy
    >
        <div class="row g-4">
            <div class="col-md-6">
                <div class="mcast-rank-card p-3 p-md-4 rounded-3 border h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                        <h5 class="m-0 fw-bold d-flex align-items-center gap-2">
                            <span class="mcast-rank-icon is-up">▲</span>
                            {{ $gettext('Best Performing Songs') }}
                        </h5>
                        <span class="small text-body-secondary">{{ $gettext('Variação') }}</span>
                    </div>

                    <div v-if="!state?.bestAndWorst?.best?.length" class="text-center py-4 small text-body-secondary">
                        {{ $gettext('Sem dados suficientes neste período.') }}
                    </div>
                    <div v-else class="d-flex flex-column gap-2">
                        <div
                            v-for="(row, idx) in state.bestAndWorst.best"
                            :key="row.song.id"
                            class="mcast-rank-row d-flex align-items-center justify-content-between gap-3 p-2 rounded-2"
                        >
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <span class="mcast-rank-num">#{{ idx + 1 }}</span>
                                <div class="min-w-0 small">
                                    <song-text :song="row.song" />
                                </div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <span class="badge rounded-pill mcast-delta-up">
                                    <icon-bi-chevron-up class="me-1" />+{{ Math.abs(row.stat_delta) }}
                                </span>
                                <div class="text-body-secondary" style="font-size: 0.72rem;">
                                    {{ row.stat_start }} → {{ row.stat_end }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="mcast-rank-card p-3 p-md-4 rounded-3 border h-100">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                        <h5 class="m-0 fw-bold d-flex align-items-center gap-2">
                            <span class="mcast-rank-icon is-down">▼</span>
                            {{ $gettext('Worst Performing Songs') }}
                        </h5>
                        <span class="small text-body-secondary">{{ $gettext('Variação') }}</span>
                    </div>

                    <div v-if="!state?.bestAndWorst?.worst?.length" class="text-center py-4 small text-body-secondary">
                        {{ $gettext('Sem dados suficientes neste período.') }}
                    </div>
                    <div v-else class="d-flex flex-column gap-2">
                        <div
                            v-for="(row, idx) in state.bestAndWorst.worst"
                            :key="row.song.id"
                            class="mcast-rank-row d-flex align-items-center justify-content-between gap-3 p-2 rounded-2"
                        >
                            <div class="d-flex align-items-center gap-2 min-w-0">
                                <span class="mcast-rank-num">#{{ idx + 1 }}</span>
                                <div class="min-w-0 small">
                                    <song-text :song="row.song" />
                                </div>
                            </div>
                            <div class="text-end flex-shrink-0">
                                <span class="badge rounded-pill mcast-delta-down">
                                    <icon-bi-chevron-down class="me-1" />{{ row.stat_delta }}
                                </span>
                                <div class="text-body-secondary" style="font-size: 0.72rem;">
                                    {{ row.stat_start }} → {{ row.stat_end }}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="mcast-rank-card p-3 p-md-4 rounded-3 border">
                    <div class="d-flex align-items-center justify-content-between mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                        <h5 class="m-0 fw-bold">
                            🔥 {{ $gettext('Most Played Songs') }}
                        </h5>
                        <span class="small text-body-secondary">{{ $gettext('Execuções') }}</span>
                    </div>

                    <div v-if="!state?.mostPlayed?.length" class="text-center py-4 small text-body-secondary">
                        {{ $gettext('Sem dados suficientes neste período.') }}
                    </div>
                    <div v-else class="d-flex flex-column gap-2">
                        <div
                            v-for="(row, idx) in state.mostPlayed"
                            :key="row.song.id"
                            class="mcast-rank-row p-2 rounded-2"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-3 mb-1">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="mcast-rank-num" :class="{ 'is-top': idx < 3 }">#{{ idx + 1 }}</span>
                                    <div class="min-w-0 small">
                                        <song-text :song="row.song" />
                                    </div>
                                </div>
                                <span class="badge rounded-pill flex-shrink-0" style="background: var(--mc-primary-soft); color: var(--mc-primary);">
                                    {{ row.num_plays }}×
                                </span>
                            </div>
                            <div class="progress" style="height: 4px; background: rgba(148, 163, 184, 0.16);">
                                <div
                                    class="progress-bar"
                                    :style="{
                                        width: Math.max(8, Math.round((row.num_plays / maxPlays) * 100)) + '%',
                                        backgroundColor: 'var(--mc-primary)'
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </loading>
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { computed, toRef } from "vue";
import Loading from "~/components/Common/Loading.vue";
import { DateRange } from "~/components/Stations/Reports/Overview/CommonMetricsView.vue";
import SongText from "~/components/Stations/Reports/Overview/SongText.vue";
import { QueryKeys, queryKeyWithStation } from "~/entities/Queries.ts";
import { useAxios } from "~/vendor/axios";
import { useLuxon } from "~/vendor/luxon";
import IconBiChevronDown from "~icons/bi/chevron-down";
import IconBiChevronUp from "~icons/bi/chevron-up";

const props = defineProps<{
    dateRange: DateRange;
    apiUrl: string;
}>();

const dateRange = toRef(props, "dateRange");
const { axios } = useAxios();

const { DateTime } = useLuxon();

type StatsData = {
    bestAndWorst: {
        best: any[];
        worst: any[];
    };
    mostPlayed: any[];
};

const { data: state, isLoading } = useQuery<StatsData>({
    queryKey: queryKeyWithStation([
        QueryKeys.StationReports,
        "best_and_worst",
        dateRange,
    ]),
    queryFn: async ({ signal }) => {
        const { data } = await axios.get(props.apiUrl, {
            signal,
            params: {
                start: DateTime.fromJSDate(dateRange.value.startDate).toISO(),
                end: DateTime.fromJSDate(dateRange.value.endDate).toISO(),
            },
        });
        return data;
    },
    placeholderData: () => ({
        bestAndWorst: {
            best: [],
            worst: [],
        },
        mostPlayed: [],
    }),
});

const maxPlays = computed(() => {
    const list = state.value?.mostPlayed ?? [];
    if (!list.length) return 1;
    return Math.max(1, ...list.map((r: any) => Number(r.num_plays ?? 0)));
});
</script>

<style scoped>
.mcast-rank-card {
    background: var(--mc-surface-alt, rgba(148, 163, 184, 0.04));
    border-color: var(--mc-border) !important;
}
.mcast-rank-icon {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.72rem;
}
.mcast-rank-icon.is-up {
    background: rgba(16, 185, 129, 0.16);
    color: #10b981;
}
.mcast-rank-icon.is-down {
    background: rgba(239, 68, 68, 0.16);
    color: #ef4444;
}
.mcast-rank-row {
    background: var(--mc-surface, rgba(15, 23, 42, 0.18));
    border: 1px solid var(--mc-border);
}
.mcast-rank-num {
    min-width: 28px;
    height: 24px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.74rem;
    font-weight: 700;
    background: rgba(148, 163, 184, 0.14);
    color: var(--mc-muted);
    flex-shrink: 0;
}
.mcast-rank-num.is-top {
    background: var(--mc-primary-soft);
    color: var(--mc-primary);
}
.mcast-delta-up {
    background: rgba(16, 185, 129, 0.16);
    color: #10b981;
}
.mcast-delta-down {
    background: rgba(239, 68, 68, 0.16);
    color: #ef4444;
}
</style>
