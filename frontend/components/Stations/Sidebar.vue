<template>
    <div class="navdrawer-header offcanvas-header">
        <router-link
            :to="{ name: 'stations:index' }"
            class="navbar-brand w-100 text-center"
            :title="name ?? undefined"
        >
            <!-- Option A: Studio LED -->
            <div
                v-if="clockStyle === 'studio_led'"
                id="station-time"
                class="mcast-clk-led mt-2"
                :title="$gettext('Station Time')"
            >
                <span class="mcast-clk-dot-green" />
                <span class="mcast-clk-mono">
                    <span>{{ clockHm }}</span><span class="mcast-clk-sec-accent">:{{ clockSec }}</span>
                </span>
                <span class="mcast-clk-tz">{{ clockTz }}</span>
            </div>

            <!-- Option C: Compact Pill -->
            <div
                v-else-if="clockStyle === 'compact_pill'"
                id="station-time"
                class="mcast-clk-pill mt-2"
                :title="$gettext('Station Time')"
            >
                <span class="mcast-clk-dot-orange" />
                <span class="mcast-clk-mono">{{ clockHm }}:{{ clockSec }}</span>
                <span class="mcast-clk-tz-pill">{{ clockTz }}</span>
            </div>

            <!-- Option B (Default): Broadcast Minimal -->
            <div
                v-else
                id="station-time"
                class="mcast-clk-minimal mt-1"
                :title="$gettext('Station Time')"
            >
                <div class="mcast-clk-min-row">
                    <span class="mcast-clk-min-hm">{{ clockHm }}</span>
                    <span class="mcast-clk-min-sec">:{{ clockSec }}</span>
                </div>
                <div class="mcast-clk-min-sub">
                    <span class="mcast-clk-dot-sm" />
                    <span>{{ clockDate }} · {{ clockTz }}</span>
                </div>
            </div>
        </router-link>
    </div>

    <template v-if="userAllowedForStation(StationPermissions.Broadcasting)">
        <div
            v-if="!hasStarted"
            class="navdrawer-alert bg-success-subtle text-success-emphasis"
        >
            <router-link
                :to="{name: 'stations:restart:index'}"
            >
                <span class="fw-bold">{{ $gettext('Start Station') }}</span><br>
                <small>
                    {{ $gettext('Ready to start broadcasting? Click to start your station.') }}
                </small>
            </router-link>
        </div>
        <div
            v-else-if="needsRestart"
            class="navdrawer-alert bg-warning-subtle text-warning-emphasis"
        >
            <router-link
                :to="{name: 'stations:restart:index'}"
            >
                <span class="fw-bold">{{ $gettext('Reload to Apply Changes') }}</span><br>
                <small>
                    {{ $gettext('Your station has changes that require a reload to apply.') }}
                </small>
            </router-link>
        </div>
    </template>

    <div class="offcanvas-body">
        <sidebar-menu
            :menu="menuItems"
            flat-mode
        />
    </div>
</template>

<script setup lang="ts">
import { toRefs, useIntervalFn } from "@vueuse/core";
import { onMounted, onUnmounted, ref } from "vue";
import SidebarMenu from "~/components/Common/SidebarMenu.vue";
import { useStationsMenu } from "~/components/Stations/menu";
import { StationPermissions } from "~/entities/ApiInterfaces.ts";
import useStationDateTimeFormatter from "~/functions/useStationDateTimeFormatter.ts";
import { useStationData } from "~/functions/useStationQuery.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";

type ClockStyle = "minimal" | "studio_led" | "compact_pill";
const CLOCK_STORAGE_KEY = "mcast_clock_style";

const readClockStyle = (): ClockStyle => {
    try {
        const val = window.localStorage.getItem(CLOCK_STORAGE_KEY);
        if (val === "studio_led" || val === "compact_pill" || val === "minimal") {
            return val;
        }
    } catch {
        // ignore storage errors
    }
    return "minimal";
};

const menuItems = useStationsMenu();
const { userAllowedForStation } = useUserAllowedForStation();

const stationData = useStationData();
const { name, hasStarted, needsRestart, timezone } = toRefs(stationData);

const { now } = useStationDateTimeFormatter(timezone);

const clockStyle = ref<ClockStyle>(readClockStyle());
const clockHm = ref("00:00");
const clockSec = ref("00");
const clockTz = ref("");
const clockDate = ref("");

const updateClock = () => {
    const dt = now();
    clockHm.value = dt.toFormat("HH:mm");
    clockSec.value = dt.toFormat("ss");
    clockTz.value = dt.offsetNameShort || dt.zoneName || "";
    clockDate.value = dt.toFormat("ccc, dd LLL");
};

const onClockStyleChanged = () => {
    clockStyle.value = readClockStyle();
};

onMounted(() => {
    window.addEventListener("mcast:clock-style-changed", onClockStyleChanged);
    window.addEventListener("storage", onClockStyleChanged);
});

onUnmounted(() => {
    window.removeEventListener("mcast:clock-style-changed", onClockStyleChanged);
    window.removeEventListener("storage", onClockStyleChanged);
});

useIntervalFn(updateClock, 1000, {
    immediate: true,
    immediateCallback: true,
});
</script>

<style scoped>
.mcast-clk-minimal {
    line-height: 1.1;
    text-align: center;
    padding: 4px 0 2px;
}
.mcast-clk-min-row {
    display: flex;
    align-items: baseline;
    justify-content: center;
    gap: 3px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-variant-numeric: tabular-nums;
}
.mcast-clk-min-hm {
    font-size: 2.35rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    color: var(--mc-primary, #ff5a1f);
}
.mcast-clk-min-sec {
    font-size: 1.15rem;
    font-weight: 600;
    color: var(--mc-primary, #ff5a1f);
    opacity: 0.72;
}
.mcast-clk-min-sub {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    font-size: 0.76rem;
    opacity: 0.75;
    margin-top: 4px;
    text-transform: capitalize;
}
.mcast-clk-dot-sm {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--mc-primary, #ff5a1f);
    display: inline-block;
}
.mcast-clk-led {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 5px 10px;
    border-radius: 10px;
    background: rgba(15, 23, 42, 0.78);
    border: 1px solid rgba(148, 163, 184, 0.28);
    font-variant-numeric: tabular-nums;
}
.mcast-clk-mono {
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
    font-weight: 700;
    font-size: 1rem;
    letter-spacing: 0.04em;
}
.mcast-clk-sec-accent {
    font-size: 0.82rem;
    color: var(--mc-primary, #ff5a1f);
}
.mcast-clk-dot-green {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #34d399;
}
.mcast-clk-tz {
    font-size: 0.65rem;
    font-weight: 700;
    padding: 2px 5px;
    border-radius: 4px;
    background: rgba(255, 255, 255, 0.12);
    opacity: 0.9;
}
.mcast-clk-pill {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 4px 10px;
    border-radius: 999px;
    background: rgba(255, 90, 31, 0.16);
    border: 1px solid rgba(255, 90, 31, 0.42);
    font-size: 0.82rem;
}
.mcast-clk-dot-orange {
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--mc-primary, #ff5a1f);
}
.mcast-clk-tz-pill {
    font-size: 0.68rem;
    font-weight: 700;
    opacity: 0.85;
}
</style>
