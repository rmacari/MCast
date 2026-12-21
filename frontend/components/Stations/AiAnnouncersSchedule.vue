<template>
    <div class="d-flex flex-column gap-3">
        <div v-if="scheduleGaps.length > 0" role="status" class="alert alert-warning py-2 px-3 mb-0 small">
            <strong>⚠️ {{ $gettext('Schedule gaps without an active announcer:') }}</strong>
            <span class="ms-1">{{ scheduleGaps.join(' · ') }}</span>
            <span class="d-block text-body-secondary mt-1">{{ $gettext('AI announcements and top-of-hour voice breaks will stay silent during these intervals.') }}</span>
        </div>
        <div class="row g-3 align-items-start">
            <div class="col-lg-7">
                <section class="card">
                    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <h3 class="h6 mb-0">{{ $gettext('Schedule by time') }}</h3>
                            <span class="small text-body-secondary">{{ $gettext('Station timezone:') }} {{ timezone }}</span>
                        </div>
                        <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || saving || announcers.length === 0" @click="resetSlot">
                            {{ $gettext('New time slot') }}
                        </button>
                    </div>
                    <div class="card-body d-flex flex-column gap-3">
                        <p v-if="announcers.length === 0" class="small text-body-secondary mb-0">
                            {{ $gettext('Create at least one announcer before configuring time slots.') }}
                        </p>
                        <form v-else class="p-3 rounded-3 border ai-surface" @submit.prevent="saveSlot">
                            <fieldset :disabled="busy || saving">
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label for="slot-announcer" class="form-label small mb-1">{{ $gettext('Announcer') }}</label>
                                        <select id="slot-announcer" v-model="slot.announcer_id" class="form-select form-select-sm" required>
                                            <option value="" disabled>{{ $gettext('Select an announcer') }}</option>
                                            <option v-for="item in announcers" :key="item.id" :value="item.id">{{ item.name }}</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label for="slot-start" class="form-label small mb-1">{{ $gettext('Start') }}</label>
                                        <input id="slot-start" v-model="slot.start_time" type="time" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label for="slot-end" class="form-label small mb-1">{{ $gettext('End') }}</label>
                                        <input id="slot-end" v-model="slot.end_time" type="time" class="form-control form-control-sm" required>
                                    </div>
                                    <div class="col-12">
                                        <span class="form-label small d-block mb-1">{{ $gettext('Days of week') }}</span>
                                        <div class="d-flex flex-wrap gap-1">
                                            <button
                                                v-for="day in weekDays"
                                                :key="day.value"
                                                type="button"
                                                class="btn btn-sm mcast-action-btn"
                                                :class="{ 'is-active': slot.days.includes(day.value) }"
                                                :aria-pressed="slot.days.includes(day.value)"
                                                @click="toggleDay(day.value)"
                                            >
                                                {{ day.label }}
                                            </button>
                                        </div>
                                        <p class="small text-body-secondary mt-1 mb-0">
                                            {{ $gettext('Overnight slots (e.g. 22:00–06:00) belong to the start day and continue past midnight.') }}
                                        </p>
                                    </div>
                                    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 mt-1">
                                        <div class="form-check form-switch mb-0">
                                            <input id="slot-enabled" v-model="slot.is_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="slot-enabled">{{ $gettext('Active') }}</label>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <button v-if="slot.id" type="button" class="btn btn-sm mcast-action-btn" @click="resetSlot">{{ $gettext('Cancel') }}</button>
                                            <button type="submit" class="btn btn-sm mcast-action-btn" :disabled="!slot.announcer_id || slot.days.length === 0">
                                                {{ slot.id ? $gettext('Update time slot') : $gettext('Add time slot') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </form>

                        <div v-if="announcerHoursSummary.length > 0" class="d-flex flex-wrap align-items-center gap-2 p-2 px-3 rounded-3 border ai-surface small">
                            <strong class="text-body-secondary">{{ $gettext('Carga semanal ativa:') }}</strong>
                            <span v-for="entry in announcerHoursSummary" :key="entry.id" class="badge text-bg-dark border">
                                {{ entry.name }}: {{ formatDuration(entry.weeklyMinutes) }}/sem
                            </span>
                        </div>

                        <p v-if="schedules.length === 0" class="small text-body-secondary mb-0">
                            {{ $gettext('No time slots configured yet.') }}
                        </p>
                        <div v-else class="d-flex flex-column gap-2">
                            <div v-for="item in schedules" :key="item.id" class="p-2 px-3 rounded-3 border ai-surface d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <strong>{{ announcerName(item.announcer_id) }}</strong>
                                        <span class="badge" :class="item.is_enabled ? 'text-bg-success' : 'text-bg-secondary'">
                                            {{ item.is_enabled ? $gettext('Active') : $gettext('Inactive') }}
                                        </span>
                                        <span class="badge text-bg-secondary bg-opacity-25 text-body border">
                                            {{ formatDuration(slotMinutes(item)) }}/dia · {{ formatDuration(slotMinutes(item) * (item.days?.length || 0)) }}/sem
                                        </span>
                                    </div>
                                    <div class="small text-body-secondary">
                                        {{ item.start_time }}–{{ item.end_time }} · {{ formatDays(item.days) }}
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || saving" @click="toggleSlotEnabled(item)">
                                        {{ item.is_enabled ? $gettext('Disable') : $gettext('Enable') }}
                                    </button>
                                    <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || saving" @click="editSlot(item)">
                                        {{ $gettext('Edit') }}
                                    </button>
                                    <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || saving" @click="removeSlot(item.id)">
                                        {{ $gettext('Remove') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <div class="col-lg-5">
                <section class="card">
                    <div class="card-header">
                        <h3 class="h6 mb-0">{{ $gettext('Announcer by program') }}</h3>
                    </div>
                    <div class="card-body d-flex flex-column gap-2">
                        <p class="small text-body-secondary mb-1">
                            {{ $gettext('A program announcer takes priority over the time schedule. Leaving it unassigned falls back to the time schedule.') }}
                        </p>
                        <p v-if="programs.length === 0" class="small text-body-secondary mb-0">
                            {{ $gettext('No programs found on this station.') }}
                        </p>
                        <div v-for="program in programs" :key="program.id" class="p-2 px-3 rounded-3 border ai-surface">
                            <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                <label :for="`prog-announcer-${program.id}`" class="fw-semibold small mb-0">{{ program.name }}</label>
                                <span v-if="!program.is_enabled" class="badge text-bg-secondary">{{ $gettext('Inactive') }}</span>
                            </div>
                            <select
                                :id="`prog-announcer-${program.id}`"
                                class="form-select form-select-sm"
                                :value="programAssignments[String(program.id)] ?? ''"
                                :disabled="busy || saving"
                                @change="assignProgram(program.id, ($event.target as HTMLSelectElement).value)"
                            >
                                <option value="">{{ $gettext('Use time schedule') }}</option>
                                <option v-for="item in announcers" :key="item.id" :value="item.id">{{ item.name }}</option>
                            </select>
                            <ai-program-settings
                                :api-url="apiUrl"
                                :playlist-id="program.id"
                                :settings="programSettings[String(program.id)] ?? null"
                                @updated="emit('updated', $event)"
                            />
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <section class="card">
            <div class="card-header">
                <h3 class="h6 mb-0">{{ $gettext('Schedule preview') }}</h3>
            </div>
            <div class="card-body">
                <p class="small text-body-secondary mb-2">
                    {{ $gettext('Check which announcer would be selected for a date/time and optional program. No paid voice generation is triggered.') }}
                </p>
                <form class="row g-2 align-items-end" @submit.prevent="runPreview">
                    <div class="col-md-4">
                        <label for="preview-datetime" class="form-label small mb-1">{{ $gettext('Date and time') }} ({{ timezone }})</label>
                        <input id="preview-datetime" v-model="previewDatetime" type="datetime-local" class="form-control form-control-sm" :disabled="busy || previewLoading">
                    </div>
                    <div class="col-md-5">
                        <label for="preview-program" class="form-label small mb-1">{{ $gettext('Active program (optional)') }}</label>
                        <select id="preview-program" v-model="previewProgramId" class="form-select form-select-sm" :disabled="busy || previewLoading">
                            <option value="">{{ $gettext('No active program') }}</option>
                            <option v-for="program in programs" :key="program.id" :value="String(program.id)">{{ program.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-sm mcast-action-btn w-100" :disabled="busy || previewLoading">
                            {{ previewLoading ? $gettext('Checking...') : $gettext('Check schedule') }}
                        </button>
                    </div>
                </form>
                <div v-if="localError" role="alert" class="alert alert-danger mt-2 mb-0 py-2 small">{{ localError }}</div>
                <div v-if="previewResult" class="mt-3 p-3 rounded-3 border ai-surface">
                    <div v-if="previewResult.announcer" class="d-flex flex-wrap align-items-center gap-2">
                        <strong>{{ previewResult.announcer.name }}</strong>
                        <span class="badge text-bg-primary">
                            {{ previewResult.source === 'program' ? $gettext('By program') : $gettext('By time schedule') }}
                        </span>
                        <span class="small text-body-secondary">
                            {{ previewResult.station_time }} ({{ previewResult.timezone }})
                        </span>
                    </div>
                    <div v-else class="d-flex flex-wrap align-items-center gap-2">
                        <strong>{{ $gettext('No announcer scheduled') }}</strong>
                        <span class="small text-body-secondary">
                            {{ previewResult.station_time }} ({{ previewResult.timezone }})
                        </span>
                    </div>
                    <p v-if="previewResult.source === 'program' && previewResult.program" class="small text-body-secondary mb-0 mt-1">
                        {{ $gettext('Selected via program:') }} {{ previewResult.program.name }}
                    </p>
                    <p v-else-if="previewResult.source === 'schedule' && previewResult.schedule" class="small text-body-secondary mb-0 mt-1">
                        {{ $gettext('Selected via time slot:') }} {{ previewResult.schedule.start_time }}–{{ previewResult.schedule.end_time }} ({{ formatDays(previewResult.schedule.days) }})
                    </p>
                    <p v-else class="small text-body-secondary mb-0 mt-1">
                        {{ $gettext('No program assignment or active time slot covers this moment.') }}
                    </p>
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from "vue";
import AiProgramSettings from "~/components/Stations/AiProgramSettings.vue";
import { useAxios } from "~/vendor/axios.ts";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useTranslate } from "~/vendor/gettext.ts";

export type ScheduleSlot = { id: string; announcer_id: string; days: number[]; start_time: string; end_time: string; is_enabled: boolean };
export type StationProgram = { id: number; name: string; is_enabled: boolean; mode: string };
type AnnouncerRef = { id: string; name: string };
type PreviewResult = {
    announcer: AnnouncerRef | null;
    source: "program" | "schedule" | "none";
    program: { id: number; name: string } | null;
    schedule: ScheduleSlot | null;
    station_time: string;
    timezone: string;
    reason: string;
};

const props = defineProps<{
    apiUrl: string;
    announcers: AnnouncerRef[];
    schedules: ScheduleSlot[];
    programs: StationProgram[];
    programAssignments: Record<string, string>;
    programSettings: Record<string, any>;
    timezone: string;
    busy: boolean;
}>();

const emit = defineEmits<{
    (e: "updated", data: any): void;
    (e: "error", message: string): void;
}>();

const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();

const saving = ref(false);
const previewLoading = ref(false);
const previewDatetime = ref("");
const previewProgramId = ref("");
const localError = ref("");
const previewResult = ref<PreviewResult | null>(null);

const slot = reactive<{ id: string; announcer_id: string; days: number[]; start_time: string; end_time: string; is_enabled: boolean }>({
    id: "",
    announcer_id: "",
    days: [1, 2, 3, 4, 5],
    start_time: "08:00",
    end_time: "12:00",
    is_enabled: true,
});

const weekDays = computed(() => [
    { value: 1, label: $gettext("Mon") },
    { value: 2, label: $gettext("Tue") },
    { value: 3, label: $gettext("Wed") },
    { value: 4, label: $gettext("Thu") },
    { value: 5, label: $gettext("Fri") },
    { value: 6, label: $gettext("Sat") },
    { value: 7, label: $gettext("Sun") },
]);

const announcerName = (id: string) => props.announcers.find((item) => item.id === id)?.name ?? id;

const toMinutes = (hhmm: string): number => {
    const [h, m] = (hhmm || "00:00").split(":").map(Number);
    return (Number.isFinite(h) ? h : 0) * 60 + (Number.isFinite(m) ? m : 0);
};
const fmtMinutes = (mins: number): string => {
    const m = ((mins % 1440) + 1440) % 1440;
    return `${String(Math.floor(m / 60)).padStart(2, "0")}:${String(m % 60).padStart(2, "0")}`;
};

const scheduleGaps = computed<string[]>(() => {
    const active = props.schedules.filter((s) => s.is_enabled);
    if (active.length === 0) return [];
    const byRange = new Map<string, number[]>();
    for (let day = 1; day <= 7; day++) {
        const covered = new Uint8Array(1440);
        const prevDay = day === 1 ? 7 : day - 1;
        for (const s of active) {
            const st = toMinutes(s.start_time);
            const en = toMinutes(s.end_time);
            if (en > st) {
                if (s.days.includes(day)) {
                    for (let m = st; m < en; m++) covered[m] = 1;
                }
            } else if (en < st) {
                if (s.days.includes(day)) {
                    for (let m = st; m < 1440; m++) covered[m] = 1;
                }
                if (s.days.includes(prevDay)) {
                    for (let m = 0; m < en; m++) covered[m] = 1;
                }
            }
        }
        let m = 0;
        while (m < 1440) {
            if (covered[m] === 0) {
                const start = m;
                while (m < 1440 && covered[m] === 0) m++;
                const key = `${fmtMinutes(start)}–${m === 1440 ? "24:00" : fmtMinutes(m)}`;
                const list = byRange.get(key) ?? [];
                list.push(day);
                byRange.set(key, list);
            } else {
                m++;
            }
        }
    }
    const dayMap = new Map(weekDays.value.map((d) => [d.value, d.label]));
    return Array.from(byRange.entries()).map(([range, days]) => {
        const dayStr = days.length === 7 ? $gettext("Every day") : days.map((d) => dayMap.get(d) ?? d).join(", ");
        return `${range} (${dayStr})`;
    });
});
const slotMinutes = (item: { start_time: string; end_time: string }): number => {
    const st = toMinutes(item.start_time);
    const en = toMinutes(item.end_time);
    if (en > st) return en - st;
    if (en < st) return 1440 - st + en;
    return 0;
};

const formatDuration = (mins: number): string => {
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    if (m === 0) return `${h}h`;
    if (h === 0) return `${m}min`;
    return `${h}h${String(m).padStart(2, "0")}`;
};

const announcerHoursSummary = computed(() => {
    const totals = new Map<string, number>();
    for (const s of props.schedules) {
        if (!s.is_enabled) continue;
        const mins = slotMinutes(s) * (s.days?.length || 0);
        totals.set(s.announcer_id, (totals.get(s.announcer_id) ?? 0) + mins);
    }
    return Array.from(totals.entries())
        .map(([id, weeklyMinutes]) => ({ id, name: announcerName(id), weeklyMinutes }))
        .sort((a, b) => b.weeklyMinutes - a.weeklyMinutes);
});

const formatDays = (days: number[]) => weekDays.value.filter((d) => days.includes(d.value)).map((d) => d.label).join(", ");
const toggleDay = (day: number) => {
    const idx = slot.days.indexOf(day);
    if (idx >= 0) slot.days.splice(idx, 1);
    else slot.days.push(day);
    slot.days.sort((a, b) => a - b);
};

const resetSlot = () => {
    slot.id = "";
    slot.announcer_id = props.announcers[0]?.id ?? "";
    slot.days = [1, 2, 3, 4, 5];
    slot.start_time = "08:00";
    slot.end_time = "12:00";
    slot.is_enabled = true;
};

const editSlot = (item: ScheduleSlot) => {
    slot.id = item.id;
    slot.announcer_id = item.announcer_id;
    slot.days = [...item.days];
    slot.start_time = item.start_time;
    slot.end_time = item.end_time;
    slot.is_enabled = item.is_enabled;
};

const reportError = (cause: unknown) => {
    const message = (cause as { response?: { data?: { message?: string } } })?.response?.data?.message;
    const translated = typeof message === "string" ? $gettext(message) : $gettext("Could not complete the AI announcer request.");
    localError.value = translated;
    emit("error", translated);
};

const saveSlot = async () => {
    if (props.busy || saving.value) return;
    saving.value = true;
    localError.value = "";
    emit("error", "");
    try {
        const payload = {
            announcer_id: slot.announcer_id,
            days: [...slot.days],
            start_time: slot.start_time,
            end_time: slot.end_time,
            is_enabled: slot.is_enabled,
        };
        const { data } = slot.id
            ? await axios.put(`${props.apiUrl}/schedules/${slot.id}`, payload)
            : await axios.post(`${props.apiUrl}/schedules`, payload);
        emit("updated", data);
        resetSlot();
        notifySuccess($gettext("Schedule slot saved."));
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const toggleSlotEnabled = async (item: ScheduleSlot) => {
    if (props.busy || saving.value) return;
    saving.value = true;
    emit("error", "");
    try {
        const { data } = await axios.put(`${props.apiUrl}/schedules/${item.id}`, {
            ...item,
            is_enabled: !item.is_enabled,
        });
        emit("updated", data);
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const removeSlot = async (id: string) => {
    if (props.busy || saving.value) return;
    if (!window.confirm($gettext("Remove this schedule slot?"))) return;
    saving.value = true;
    emit("error", "");
    try {
        const { data } = await axios.delete(`${props.apiUrl}/schedules/${id}`);
        emit("updated", data);
        if (slot.id === id) resetSlot();
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const assignProgram = async (playlistId: number, announcerId: string) => {
    if (props.busy || saving.value) return;
    saving.value = true;
    emit("error", "");
    try {
        const { data } = await axios.put(`${props.apiUrl}/program-assignments`, {
            playlist_id: playlistId,
            announcer_id: announcerId || null,
        });
        emit("updated", data);
        notifySuccess($gettext("Program announcer updated."));
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const runPreview = async () => {
    if (props.busy || previewLoading.value) return;
    previewLoading.value = true;
    localError.value = "";
    emit("error", "");
    try {
        const { data } = await axios.post<PreviewResult>(`${props.apiUrl}/preview`, {
            datetime: previewDatetime.value,
            program_id: previewProgramId.value ? Number(previewProgramId.value) : null,
        });
        previewResult.value = data;
    } catch (cause) {
        reportError(cause);
    } finally {
        previewLoading.value = false;
    }
};
</script>
