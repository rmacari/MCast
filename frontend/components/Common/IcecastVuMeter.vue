<template>
    <div class="d-none d-lg-inline-flex align-items-center gap-2">
        <button
            type="button"
            class="mcast-vu-toggle"
            :class="vuEnabled ? 'is-on' : 'is-off'"
            :title="vuEnabled ? $gettext('Desligar VU Meter') : $gettext('Ligar VU Meter')"
            @click="toggleVu"
        >
            <span class="mcast-vu-dot" aria-hidden="true" />
            <span>{{ vuEnabled ? 'VU On' : 'VU Off' }}</span>
        </button>
        <div
            class="mcast-vu-meter d-flex flex-column justify-content-center gap-1 px-2 py-1 rounded-3 border"
            :class="{ 'opacity-50': !vuEnabled }"
            role="button"
            tabindex="0"
            :title="active ? $gettext('VU Meter da saída ao vivo (L/R)') : $gettext('Clique para ativar o VU Meter')"
            @click="toggleVu"
            @keydown.enter.prevent="toggleVu"
        >
            <div class="mcast-vu-row">
                <span class="mcast-vu-ch">L</span>
                <div class="mcast-vu-leds">
                    <span
                        v-for="i in SEGMENTS"
                        :key="'l-' + i"
                        class="mcast-vu-led"
                        :class="[segColor(i), { 'is-lit': i <= litL, 'is-peak': i === peakL && peakL > 0 }]"
                    />
                </div>
            </div>
            <div class="mcast-vu-row">
                <span class="mcast-vu-ch">R</span>
                <div class="mcast-vu-leds">
                    <span
                        v-for="i in SEGMENTS"
                        :key="'r-' + i"
                        class="mcast-vu-led"
                        :class="[segColor(i), { 'is-lit': i <= litR, 'is-peak': i === peakR && peakR > 0 }]"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted, ref } from "vue";
import { useTranslate } from "~/vendor/gettext.ts";

const { $gettext } = useTranslate();
const SEGMENTS = 24;
const VU_STORAGE_KEY = "mcast_vu_enabled";

const loadInitialVuEnabled = (): boolean => {
    try {
        const saved = localStorage.getItem(VU_STORAGE_KEY);
        if (saved === "1") return true;
        if (saved === "0") return false;
    } catch {
        // ignore storage errors
    }
    return true;
};

const vuEnabled = ref(loadInitialVuEnabled());
const active = ref(false);
const litL = ref(0);
const litR = ref(0);
const peakL = ref(0);
const peakR = ref(0);

let pollTimer: ReturnType<typeof setInterval> | null = null;
let inFlight = false;
let peakHoldL = 0;
let peakHoldR = 0;
let peakTickL = 0;
let peakTickR = 0;

const segColor = (i: number): string => {
    if (i <= 16) return "is-green";
    if (i <= 21) return "is-yellow";
    return "is-red";
};

const rmsToSegments = (rms: number): number => {
    const db = rms > 0.0001 ? 20 * Math.log10(rms) : -60;
    const norm = Math.max(0, Math.min(1, (db + 48) / 46));
    return Math.round(norm * SEGMENTS);
};

const resolveStationId = (): string => {
    const m = window.location.pathname.match(/\/station\/(\d+)/);
    return m ? m[1] : "1";
};

const pollOnce = async () => {
    if (!vuEnabled.value || inFlight) return;
    inFlight = true;
    try {
        const stId = resolveStationId();
        const res = await fetch(`/api/station/${stId}/external-processor?vu=1`, { credentials: "same-origin" });
        if (!res.ok) return;
        const data = await res.json();
        if (!data?.ready) {
            active.value = false;
            return;
        }
        active.value = true;
        const l = rmsToSegments(Number(data.l ?? 0));
        const r = rmsToSegments(Number(data.r ?? 0));
        litL.value = l;
        litR.value = r;
        if (l >= peakHoldL) { peakHoldL = l; peakTickL = 8; }
        else if (peakTickL > 0) peakTickL--;
        else peakHoldL = Math.max(0, peakHoldL - 1);

        if (r >= peakHoldR) { peakHoldR = r; peakTickR = 8; }
        else if (peakTickR > 0) peakTickR--;
        else peakHoldR = Math.max(0, peakHoldR - 1);

        peakL.value = peakHoldL;
        peakR.value = peakHoldR;
    } catch {
        // silently ignore transient network errors
    } finally {
        inFlight = false;
    }
};

const startPolling = () => {
    if (!vuEnabled.value) return;
    if (pollTimer === null) {
        void pollOnce();
        pollTimer = setInterval(() => void pollOnce(), 220);
    }
};

const stopPolling = () => {
    if (pollTimer !== null) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
    active.value = false;
    litL.value = 0;
    litR.value = 0;
    peakL.value = 0;
    peakR.value = 0;
    peakHoldL = 0;
    peakHoldR = 0;
};

const toggleVu = () => {
    vuEnabled.value = !vuEnabled.value;
    try {
        localStorage.setItem(VU_STORAGE_KEY, vuEnabled.value ? "1" : "0");
    } catch {
        // ignore storage errors
    }
    if (vuEnabled.value) {
        startPolling();
    } else {
        stopPolling();
    }
};

onMounted(() => {
    if (vuEnabled.value) {
        startPolling();
    }
});

onUnmounted(() => {
    stopPolling();
});
</script>

<style scoped>
.mcast-vu-toggle {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    border-radius: 999px;
    padding: 4px 10px;
    font-size: 0.7rem;
    font-weight: 700;
    line-height: 1.1;
    cursor: pointer;
    border: 1px solid transparent;
    transition: background-color 0.15s ease, border-color 0.15s ease, color 0.15s ease;
}
.mcast-vu-toggle.is-on {
    background: rgba(34, 197, 94, 0.14);
    border-color: rgba(34, 197, 94, 0.45);
    color: #4ade80;
}
.mcast-vu-toggle.is-off {
    background: rgba(148, 163, 184, 0.1);
    border-color: rgba(148, 163, 184, 0.3);
    color: #94a3b8;
}
.mcast-vu-dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}
.mcast-vu-meter {
    background: rgba(15, 23, 42, 0.75);
    border-color: var(--mc-border, rgba(148, 163, 184, 0.25)) !important;
    cursor: pointer;
    user-select: none;
    min-width: 210px;
}
.mcast-vu-row {
    display: flex;
    align-items: center;
    gap: 5px;
}
.mcast-vu-ch {
    font-size: 0.62rem;
    font-weight: 700;
    color: var(--mc-muted, #94a3b8);
    width: 10px;
    text-align: center;
    line-height: 1;
}
.mcast-vu-leds {
    display: flex;
    align-items: center;
    gap: 2px;
    flex: 1;
}
.mcast-vu-led {
    width: 6px;
    height: 7px;
    border-radius: 1.5px;
    background: rgba(148, 163, 184, 0.16);
    transition: background-color 0.06s linear;
}
.mcast-vu-led.is-green.is-lit,
.mcast-vu-led.is-green.is-peak {
    background: #10b981;
    box-shadow: 0 0 4px rgba(16, 185, 129, 0.6);
}
.mcast-vu-led.is-yellow.is-lit,
.mcast-vu-led.is-yellow.is-peak {
    background: #f59e0b;
    box-shadow: 0 0 4px rgba(245, 158, 11, 0.6);
}
.mcast-vu-led.is-red.is-lit,
.mcast-vu-led.is-red.is-peak {
    background: #ef4444;
    box-shadow: 0 0 5px rgba(239, 68, 68, 0.75);
}
</style>
