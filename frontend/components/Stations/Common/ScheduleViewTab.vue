<template>
    <tab
        id="schedule_view"
        :label="$gettext('Schedule View')"
    >
        <div class="mcast-sched-wrap p-3">
            <!-- Top Bar: View Toggle + Category Filters + Date Nav -->
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
                <div class="btn-group btn-group-sm mcast-sched-seg" role="group">
                    <button
                        type="button"
                        class="btn"
                        :class="viewMode === 'week' ? 'btn-primary' : 'btn-outline-secondary'"
                        @click="viewMode = 'week'"
                    >
                        {{ $gettext('Grade Semanal') }}
                    </button>
                    <button
                        type="button"
                        class="btn"
                        :class="viewMode === 'day' ? 'btn-primary' : 'btn-outline-secondary'"
                        @click="viewMode = 'day'"
                    >
                        {{ $gettext('Grade Diária') }}
                    </button>
                    <button
                        type="button"
                        class="btn"
                        :class="viewMode === 'timeline' ? 'btn-primary' : 'btn-outline-secondary'"
                        @click="viewMode = 'timeline'"
                    >
                        {{ $gettext('Linha do Tempo') }}
                    </button>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-1">
                    <button
                        v-for="cat in categoryMeta"
                        :key="cat.key"
                        type="button"
                        class="btn btn-sm rounded-pill d-inline-flex align-items-center gap-1 mcast-cat-pill"
                        :class="activeCats.has(cat.key) ? 'is-active' : 'is-off'"
                        @click="toggleCat(cat.key)"
                    >
                        <span class="mcast-cat-dot" :style="{ backgroundColor: cat.color }" />
                        <span>{{ cat.label }}</span>
                        <span class="opacity-75">({{ categoryCounts[cat.key] }})</span>
                    </button>
                </div>

                <div class="d-flex align-items-center gap-1">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="shiftDate(-1)"
                    >
                        ‹
                    </button>
                    <span class="small fw-semibold px-2">{{ rangeLabel }}</span>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="goToday"
                    >
                        {{ $gettext('Hoje') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="shiftDate(1)"
                    >
                        ›
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        :disabled="loading"
                        :title="$gettext('Atualizar')"
                        @click="fetchEvents"
                    >
                        ↻
                    </button>
                </div>
            </div>

            <div v-if="loading && !rawEvents.length" class="py-5 text-center text-body-secondary small">
                <span class="spinner-border spinner-border-sm me-2" />
                {{ $gettext('Carregando grade de programação...') }}
            </div>

            <!-- WEEKLY GRID -->
            <div v-else-if="viewMode === 'week'" class="table-responsive mcast-sched-scroll">
                <div class="mcast-week-grid">
                    <div class="mcast-day-head mcast-hour-col">{{ $gettext('Hora') }}</div>
                    <div
                        v-for="day in weekDays"
                        :key="day.isoDate"
                        class="mcast-day-head"
                        :class="{ 'is-today': day.isToday }"
                        @click="selectDay(day.dt)"
                    >
                        <div class="text-uppercase small fw-semibold">{{ day.weekday }}</div>
                        <div class="mcast-day-num">{{ day.dayNum }}</div>
                    </div>

                    <template v-for="hour in visibleHours" :key="hour">
                        <div class="mcast-hour-cell" :class="{ 'is-now-hour': hour === currentHour }">
                            {{ String(hour).padStart(2, '0') }}:00
                        </div>
                        <div
                            v-for="day in weekDays"
                            :key="`${day.isoDate}-${hour}`"
                            class="mcast-grid-cell"
                            :class="{ 'is-today-col': day.isToday }"
                        >
                            <div v-if="day.isToday && hour === currentHour" class="mcast-now-badge">
                                ● {{ $gettext('AGORA') }}
                            </div>
                            <div
                                v-for="ev in getCellEvents(day.isoDate, hour).primary"
                                :key="ev.uid"
                                class="mcast-slot"
                                :class="`cat-${ev.category}`"
                                :title="`${ev.title} (${ev.timeRange})`"
                                @click="emitEventClick(ev)"
                            >
                                <div class="mcast-slot-title text-truncate">{{ ev.title }}</div>
                                <div class="mcast-slot-time">{{ ev.timeRange }}</div>
                            </div>
                            <div
                                v-if="getCellEvents(day.isoDate, hour).extraCount > 0"
                                class="mcast-extra-pill"
                                @click="selectDay(day.dt); viewMode = 'timeline'"
                            >
                                +{{ getCellEvents(day.isoDate, hour).extraCount }} {{ $gettext('mais') }}
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- DAILY GRID (24h single day) -->
            <div v-else-if="viewMode === 'day'" class="mcast-day-grid">
                <div
                    v-for="hour in allHours"
                    :key="hour"
                    class="mcast-day-row"
                    :class="{ 'is-now-row': isSelectedToday && hour === currentHour }"
                >
                    <div class="mcast-day-hour">
                        {{ String(hour).padStart(2, '0') }}:00
                        <span v-if="isSelectedToday && hour === currentHour" class="badge bg-danger ms-1">
                            {{ $gettext('AGORA') }}
                        </span>
                    </div>
                    <div class="mcast-day-slots">
                        <div
                            v-for="ev in getCellEvents(selectedIsoDate, hour).all"
                            :key="ev.uid"
                            class="mcast-slot mcast-slot-wide"
                            :class="`cat-${ev.category}`"
                            @click="emitEventClick(ev)"
                        >
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="mcast-slot-title text-truncate">{{ ev.title }}</span>
                                <span class="mcast-slot-time flex-shrink-0">{{ ev.timeRange }}</span>
                            </div>
                        </div>
                        <span
                            v-if="!getCellEvents(selectedIsoDate, hour).all.length"
                            class="small text-body-secondary opacity-50"
                        >
                            —
                        </span>
                    </div>
                </div>
            </div>

            <!-- TIMELINE VIEW (Chronological Day Rundown) -->
            <div v-else class="d-flex flex-column gap-2">
                <div
                    v-if="!timelineEvents.length"
                    class="py-5 text-center text-body-secondary small"
                >
                    {{ $gettext('Nenhum agendamento encontrado para este dia com os filtros selecionados.') }}
                </div>
                <div
                    v-for="ev in timelineEvents"
                    :key="ev.uid"
                    class="mcast-tl-item d-flex align-items-center gap-3 p-3 rounded-3 border"
                    :class="{ 'is-live': ev.isNow }"
                >
                    <div class="mcast-tl-time fw-bold small flex-shrink-0">
                        {{ ev.timeRange }}
                    </div>
                    <div class="mcast-tl-bar flex-shrink-0" :style="{ backgroundColor: categoryColor(ev.category) }" />
                    <div class="flex-fill min-w-0">
                        <div class="fw-bold text-truncate d-flex align-items-center gap-2">
                            <span>{{ ev.title }}</span>
                            <span v-if="ev.isNow" class="badge rounded-pill text-bg-danger">
                                {{ $gettext('NO AR AGORA') }}
                            </span>
                        </div>
                        <div class="small text-body-secondary">
                            {{ categoryLabel(ev.category) }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary flex-shrink-0"
                        @click="emitEventClick(ev)"
                    >
                        {{ $gettext('Edit') }}
                    </button>
                </div>
            </div>
        </div>
    </tab>
</template>

<script setup lang="ts">
import { toRefs } from "@vueuse/core";
import { DateTime } from "luxon";
import { computed, onMounted, ref, watch } from "vue";
import Tab from "~/components/Common/Tab.vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

type CatKey = "program" | "music" | "jingle" | "commercial";

interface RawScheduleEvent {
    id?: string | number;
    title?: string;
    start: string;
    end: string;
    extendedProps?: Record<string, unknown>;
}

interface ParsedEvent {
    uid: string;
    title: string;
    startDt: DateTime;
    endDt: DateTime;
    isoDate: string;
    startHour: number;
    timeRange: string;
    category: CatKey;
    isNow: boolean;
    raw: RawScheduleEvent;
}

const props = defineProps<{
    scheduleUrl: string;
}>();

const emit = defineEmits<{
    (e: "click", event: { title: string; extendedProps: Record<string, unknown> }): void;
}>();

const { axios } = useAxios();
const { $gettext } = useTranslate();
const stationData = useStationData();
const { timezone } = toRefs(stationData);

const viewMode = ref<"week" | "day" | "timeline">("week");
const anchorDate = ref<DateTime>(DateTime.now().setZone(timezone.value || "UTC"));
const activeCats = ref<Set<CatKey>>(new Set(["program", "music"]));
const rawEvents = ref<RawScheduleEvent[]>([]);
const loading = ref(false);

const categoryMeta = computed(() => [
    { key: "program" as CatKey, label: $gettext("Programas"), color: "#7c3aed" },
    { key: "music" as CatKey, label: $gettext("Músicas"), color: "#2563eb" },
    { key: "jingle" as CatKey, label: $gettext("Vinhetas"), color: "#ea580c" },
    { key: "commercial" as CatKey, label: $gettext("Comerciais"), color: "#d97706" },
]);

const categoryColor = (cat: CatKey): string =>
    categoryMeta.value.find((c) => c.key === cat)?.color ?? "#2563eb";

const categoryLabel = (cat: CatKey): string =>
    categoryMeta.value.find((c) => c.key === cat)?.label ?? "";

const toggleCat = (cat: CatKey) => {
    const next = new Set(activeCats.value);
    if (next.has(cat)) {
        next.delete(cat);
    } else {
        next.add(cat);
    }
    activeCats.value = next;
};

const classifyEvent = (ev: RawScheduleEvent): CatKey => {
    const ep = ev.extendedProps ?? {};
    const name = `${ev.title ?? ""} ${String(ep.description ?? "")}`.toLowerCase();
    if (ep.type === "streamer" || /programa|show|time|love songs|especial/.test(name)) {
        return "program";
    }
    if (/comercial|anúncio|anuncio|spot|patroc/.test(name)) {
        return "commercial";
    }
    if (/vinheta|jingle|hora certa|identif|ouvindo/.test(name)) {
        return "jingle";
    }
    return "music";
};

const nowInTz = computed(() => DateTime.now().setZone(timezone.value || "UTC"));
const currentHour = computed(() => nowInTz.value.hour);

const weekStart = computed(() => anchorDate.value.startOf("week"));
const weekDays = computed(() => {
    const todayIso = nowInTz.value.toISODate();
    return Array.from({ length: 7 }, (_, i) => {
        const dt = weekStart.value.plus({ days: i });
        return {
            dt,
            isoDate: dt.toISODate() ?? "",
            weekday: dt.toFormat("ccc"),
            dayNum: dt.day,
            isToday: dt.toISODate() === todayIso,
        };
    });
});

const selectedIsoDate = computed(() => anchorDate.value.toISODate() ?? "");
const isSelectedToday = computed(() => selectedIsoDate.value === nowInTz.value.toISODate());

const rangeLabel = computed(() => {
    if (viewMode.value === "week") {
        const s = weekStart.value;
        const e = s.plus({ days: 6 });
        return `${s.toFormat("dd LLL")} – ${e.toFormat("dd LLL yyyy")}`;
    }
    return anchorDate.value.toFormat("ccc, dd LLL yyyy");
});

const parsedEvents = computed<ParsedEvent[]>(() => {
    const tz = timezone.value || "UTC";
    const now = nowInTz.value;
    return rawEvents.value.map((ev, idx) => {
        const startDt = DateTime.fromISO(ev.start).setZone(tz);
        const endDt = DateTime.fromISO(ev.end).setZone(tz);
        return {
            uid: `${ev.id ?? idx}-${ev.start}`,
            title: ev.title || $gettext("Sem título"),
            startDt,
            endDt,
            isoDate: startDt.toISODate() ?? "",
            startHour: startDt.hour,
            timeRange: `${startDt.toFormat("HH:mm")} – ${endDt.toFormat("HH:mm")}`,
            category: classifyEvent(ev),
            isNow: now >= startDt && now <= endDt,
            raw: ev,
        };
    });
});

const categoryCounts = computed<Record<CatKey, number>>(() => {
    const counts: Record<CatKey, number> = { program: 0, music: 0, jingle: 0, commercial: 0 };
    for (const ev of parsedEvents.value) {
        counts[ev.category]++;
    }
    return counts;
});

const filteredEvents = computed(() =>
    parsedEvents.value.filter((ev) => activeCats.value.has(ev.category)),
);

const allHours = Array.from({ length: 24 }, (_, i) => i);
const visibleHours = computed(() => {
    const used = new Set<number>([currentHour.value]);
    for (const ev of filteredEvents.value) {
        used.add(ev.startHour);
    }
    return used.size <= 3 ? allHours : Array.from(used).sort((a, b) => a - b);
});

const getCellEvents = (isoDate: string, hour: number) => {
    const all = filteredEvents.value.filter(
        (ev) => ev.isoDate === isoDate && ev.startHour === hour,
    );
    return {
        all,
        primary: all.slice(0, 2),
        extraCount: Math.max(0, all.length - 2),
    };
};

const timelineEvents = computed(() =>
    filteredEvents.value
        .filter((ev) => ev.isoDate === selectedIsoDate.value)
        .sort((a, b) => a.startDt.toMillis() - b.startDt.toMillis()),
);

const fetchEvents = async () => {
    if (!props.scheduleUrl) return;
    loading.value = true;
    try {
        const start = weekStart.value.startOf("day").toISO();
        const end = weekStart.value.plus({ days: 7 }).endOf("day").toISO();
        const { data } = await axios.get<RawScheduleEvent[]>(props.scheduleUrl, {
            params: { start, end },
        });
        rawEvents.value = Array.isArray(data) ? data : [];
    } catch {
        rawEvents.value = [];
    } finally {
        loading.value = false;
    }
};

const shiftDate = (dir: number) => {
    anchorDate.value =
        viewMode.value === "week"
            ? anchorDate.value.plus({ weeks: dir })
            : anchorDate.value.plus({ days: dir });
};

const goToday = () => {
    anchorDate.value = DateTime.now().setZone(timezone.value || "UTC");
};

const selectDay = (dt: DateTime) => {
    anchorDate.value = dt;
};

const emitEventClick = (ev: ParsedEvent) => {
    emit("click", {
        title: ev.title,
        extendedProps: ev.raw.extendedProps ?? {},
    });
};

watch([() => props.scheduleUrl, weekStart], () => {
    void fetchEvents();
});

onMounted(() => {
    void fetchEvents();
});

const refresh = () => {
    void fetchEvents();
};

defineExpose({
    refresh,
});
</script>

<style scoped>
.mcast-cat-pill {
    font-size: 0.76rem;
    font-weight: 600;
    border: 1px solid var(--mc-border, #cbd5e1);
    background: var(--mc-surface, #ffffff);
    color: var(--mc-text, #0f172a);
    transition: opacity 0.15s ease;
}
.mcast-cat-pill.is-off {
    opacity: 0.45;
}
.mcast-cat-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    display: inline-block;
}
.mcast-week-grid {
    display: grid;
    grid-template-columns: 64px repeat(7, minmax(130px, 1fr));
    min-width: 980px;
    border: 1px solid var(--mc-border, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
}
.mcast-day-head {
    padding: 10px 8px;
    text-align: center;
    background: var(--mc-surface-2, #f8fafc);
    border-bottom: 1px solid var(--mc-border, #e2e8f0);
    border-left: 1px solid var(--mc-border, #e2e8f0);
    cursor: pointer;
}
.mcast-day-head.mcast-hour-col {
    border-left: 0;
    cursor: default;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--mc-muted, #64748b);
}
.mcast-day-head.is-today {
    background: rgba(255, 90, 31, 0.08);
    color: var(--mc-primary, #ff5a1f);
}
.mcast-day-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    font-weight: 700;
    font-size: 0.85rem;
    margin-top: 2px;
}
.mcast-day-head.is-today .mcast-day-num {
    background: var(--mc-primary, #ff5a1f);
    color: #ffffff;
}
.mcast-hour-cell {
    padding: 8px 6px;
    text-align: right;
    font-size: 0.74rem;
    font-weight: 600;
    color: var(--mc-muted, #64748b);
    border-bottom: 1px solid var(--mc-border, #e2e8f0);
    background: var(--mc-surface-2, #f8fafc);
}
.mcast-hour-cell.is-now-hour {
    color: var(--mc-primary, #ff5a1f);
    font-weight: 800;
}
.mcast-grid-cell {
    min-height: 68px;
    padding: 6px;
    border-left: 1px solid var(--mc-border, #e2e8f0);
    border-bottom: 1px solid var(--mc-border, #e2e8f0);
    display: flex;
    flex-direction: column;
    gap: 5px;
}
.mcast-grid-cell.is-today-col {
    background: rgba(255, 90, 31, 0.03);
}
.mcast-now-badge {
    font-size: 0.65rem;
    font-weight: 800;
    color: var(--mc-primary, #ff5a1f);
    letter-spacing: 0.03em;
}
.mcast-slot {
    border-radius: 8px;
    padding: 5px 8px;
    border-left: 3.5px solid;
    cursor: pointer;
    transition: transform 0.12s ease, box-shadow 0.12s ease;
}
.mcast-slot:hover {
    transform: translateY(-1px);
    box-shadow: 0 3px 10px rgba(15, 23, 42, 0.12);
}
.mcast-slot.cat-program {
    background: rgba(124, 58, 237, 0.12);
    border-color: #7c3aed;
}
.mcast-slot.cat-music {
    background: rgba(37, 99, 235, 0.11);
    border-color: #2563eb;
}
.mcast-slot.cat-jingle {
    background: rgba(234, 88, 12, 0.11);
    border-color: #ea580c;
}
.mcast-slot.cat-commercial {
    background: rgba(217, 119, 6, 0.12);
    border-color: #d97706;
}
.mcast-slot-title {
    font-size: 0.78rem;
    font-weight: 700;
    color: var(--mc-text, #0f172a);
}
.mcast-slot-time {
    font-size: 0.68rem;
    color: var(--mc-muted, #64748b);
}
.mcast-extra-pill {
    font-size: 0.68rem;
    font-weight: 700;
    text-align: center;
    padding: 2px 6px;
    border-radius: 999px;
    background: var(--mc-surface-2, #f1f5f9);
    color: var(--mc-muted, #475569);
    cursor: pointer;
}
.mcast-day-grid {
    border: 1px solid var(--mc-border, #e2e8f0);
    border-radius: 12px;
    overflow: hidden;
}
.mcast-day-row {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 8px 12px;
    border-bottom: 1px solid var(--mc-border, #e2e8f0);
}
.mcast-day-row.is-now-row {
    background: rgba(255, 90, 31, 0.05);
}
.mcast-day-hour {
    min-width: 96px;
    font-size: 0.8rem;
    font-weight: 700;
    color: var(--mc-muted, #64748b);
    padding-top: 4px;
}
.mcast-day-slots {
    flex: 1;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.mcast-slot-wide {
    min-width: 200px;
    flex: 1 1 220px;
}
.mcast-tl-item {
    background: var(--mc-surface, #ffffff);
    border-color: var(--mc-border, #e2e8f0) !important;
}
.mcast-tl-item.is-live {
    border-color: var(--mc-primary, #ff5a1f) !important;
    background: rgba(255, 90, 31, 0.04);
}
.mcast-tl-time {
    min-width: 105px;
}
.mcast-tl-bar {
    width: 4px;
    height: 36px;
    border-radius: 4px;
}
</style>
