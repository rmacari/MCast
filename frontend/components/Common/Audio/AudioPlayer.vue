<template>
    <audio
        ref="$audio"
        preload="none"
        :title="current.title ?? undefined"
    />
</template>

<script setup lang="ts">
import { isString } from "es-toolkit/compat";
import Hls from "hls.js";
import { storeToRefs } from "pinia";
import {
    nextTick,
    onMounted,
    onScopeDispose,
    ref,
    useTemplateRef,
    watch,
} from "vue";
import { useEqualizer } from "~/functions/useEqualizer.ts";
import { usePlayerStore } from "~/functions/usePlayerStore.ts";

const playerStore = usePlayerStore();
const { logVolume, isMuted, isPlaying, current, duration, progress } =
    storeToRefs(playerStore);
const { stop: storeStop, setIsPlaying, setPlayPosition } = playerStore;
const { eqState, bands } = useEqualizer();

const $audio = useTemplateRef("$audio");

const hls = ref<Hls | null>(null);
const bc = ref<BroadcastChannel | null>(null);

const HLS_CONFIG = {
    enableWorker: true,
    lowLatencyMode: false,
    backBufferLength: 30,
    maxBufferLength: 30,
    maxMaxBufferLength: 60,
    liveSyncDurationCount: 3,
    liveMaxLatencyDurationCount: 10,
    manifestLoadingTimeOut: 10000,
    manifestLoadingMaxRetry: 4,
    levelLoadingTimeOut: 10000,
    fragLoadingTimeOut: 20000,
    fragLoadingMaxRetry: 4,
} as const;

let watchdogTimer: number | null = null;
let recoveryTimer: number | null = null;
let lastProgressAt = 0;
let lastMediaTime = 0;
let recoveryAttempts = 0;
let prewarmedUrl = '';
let preconnectUrl = '';
let audioContext: AudioContext | null = null;
let mediaSource: MediaElementAudioSourceNode | null = null;
let eqPreamp: GainNode | null = null;
let eqFilters: BiquadFilterNode[] = [];
let eqOutput: GainNode | null = null;
let eqUnwatch: (() => void) | null = null;

const isDesktop =
    typeof window !== "undefined" &&
    window.matchMedia("(pointer: fine)").matches &&
    !/Mobi|Android|iPhone|iPad/i.test(navigator.userAgent);

const watchdogTimeoutMs = isDesktop ? 6000 : 10000;

watch(logVolume, (newVol) => {
    if ($audio.value !== null) {
        $audio.value.volume = newVol;
    }
});

watch(isMuted, (newMuted) => {
    if ($audio.value !== null) {
        $audio.value.muted = newMuted;
    }
});

const clearRecovery = () => {
    if (watchdogTimer !== null) {
        window.clearInterval(watchdogTimer);
        watchdogTimer = null;
    }
    if (recoveryTimer !== null) {
        window.clearTimeout(recoveryTimer);
        recoveryTimer = null;
    }
    recoveryAttempts = 0;
};

const stop = () => {
    clearRecovery();

    if ($audio.value !== null) {
        $audio.value.pause();
        $audio.value.src = "";
        $audio.value.preload = "none";
    }
    prewarmedUrl = "";

    if (hls.value !== null) {
        hls.value.destroy();
        hls.value = null;
    }

    setIsPlaying(false);
};

const reloadDirectSource = () => {
    if (!$audio.value || current.value.url === null) {
        return;
    }
    const separator = current.value.url.includes("?") ? "&" : "?";
    $audio.value.src = `${current.value.url}${separator}reconnect=${Date.now()}`;
    $audio.value.load();
    void $audio.value.play().catch(() => undefined);
};

const attachHls = () => {
    if (!$audio.value || current.value.url === null) {
        return;
    }

    if (hls.value !== null) {
        hls.value.destroy();
        hls.value = null;
    }

    if (!Hls.isSupported()) {
        if ($audio.value.canPlayType("application/vnd.apple.mpegurl")) {
            $audio.value.src = current.value.url;
            $audio.value.load();
            void $audio.value.play().catch(() => undefined);
        }
        return;
    }

    const instance = new Hls(HLS_CONFIG);
    hls.value = instance;
    instance.on(Hls.Events.ERROR, (_event, data) => {
        if (!data.fatal) {
            return;
        }

        if (data.type === Hls.ErrorTypes.NETWORK_ERROR) {
            scheduleRecovery();
            return;
        }

        if (data.type === Hls.ErrorTypes.MEDIA_ERROR) {
            instance.recoverMediaError();
            return;
        }

        scheduleRecovery();
    });
    instance.loadSource(current.value.url);
    instance.attachMedia($audio.value);
    void $audio.value.play().catch(() => undefined);
};

const scheduleRecovery = () => {
    if (!isPlaying.value || recoveryTimer !== null) {
        return;
    }

    recoveryAttempts++;
    const delay = Math.min(15000, 1500 * recoveryAttempts);
    recoveryTimer = window.setTimeout(() => {
        recoveryTimer = null;
        if (!isPlaying.value) {
            return;
        }

        if (current.value.isHls) {
            attachHls();
        } else {
            reloadDirectSource();
        }
        lastProgressAt = Date.now();
    }, delay);
};

const startWatchdog = () => {
    if (watchdogTimer !== null) {
        window.clearInterval(watchdogTimer);
    }

    lastProgressAt = Date.now();
    lastMediaTime = $audio.value?.currentTime ?? 0;

    watchdogTimer = window.setInterval(() => {
        if (!isPlaying.value || !$audio.value) {
            return;
        }

        const mediaTime = $audio.value.currentTime;
        if (mediaTime > lastMediaTime + 0.25) {
            lastMediaTime = mediaTime;
            lastProgressAt = Date.now();
            recoveryAttempts = 0;
            return;
        }

        if (
            !$audio.value.paused &&
            Date.now() - lastProgressAt > watchdogTimeoutMs
        ) {
            scheduleRecovery();
        }
    }, 2000);
};

const applyEq = () => {
    if (null === audioContext) {
        return;
    }

    // No overall attenuation: boosting one band must not lower the whole mix.
    if (eqPreamp !== null) {
        eqPreamp.gain.value = 1;
    }
    eqFilters.forEach((filter, index) => {
        filter.gain.value = eqState.enabled ? eqState.gains[index] ?? 0 : 0;
    });
};

let eqGraphPromise: Promise<void> | null = null;

const ensureEqGraph = async (): Promise<void> => {
    if (null !== audioContext) {
        if (audioContext.state === "suspended") {
            await audioContext.resume().catch(() => undefined);
        }
        return;
    }
    if (
        !$audio.value ||
        typeof window === "undefined" ||
        !("AudioContext" in window || "webkitAudioContext" in window)
    ) {
        return;
    }
    if (eqGraphPromise !== null) {
        return eqGraphPromise;
    }

    eqGraphPromise = (async () => {
        try {
            const Ctx =
                window.AudioContext ??
                (window as unknown as { webkitAudioContext?: typeof AudioContext })
                    .webkitAudioContext;
            if (!Ctx) {
                return;
            }

            const ctx = new Ctx();
            await ctx.resume().catch(() => undefined);
            // Creating a MediaElementSource redirects the audio away from the
            // native output. If the context could not start, leave the element
            // untouched so playback keeps working.
            if (ctx.state !== "running") {
                void ctx.close().catch(() => undefined);
                return;
            }

            audioContext = ctx;
            mediaSource = ctx.createMediaElementSource($audio.value!);
            eqPreamp = ctx.createGain();
            eqOutput = ctx.createGain();

            eqFilters = bands.map((frequency, index) => {
                const filter = ctx.createBiquadFilter();
                filter.type = "peaking";
                filter.frequency.value = frequency;
                filter.Q.value = 1.1;
                filter.gain.value = eqState.enabled ? eqState.gains[index] ?? 0 : 0;
                return filter;
            });

            let previous: AudioNode = mediaSource;
            previous.connect(eqPreamp);
            previous = eqPreamp;
            for (const filter of eqFilters) {
                previous.connect(filter);
                previous = filter;
            }
            previous.connect(eqOutput);
            eqOutput.connect(ctx.destination);
            applyEq();

            eqUnwatch = watch(eqState, applyEq, { deep: true });
        } catch {
            // Web Audio may be unavailable or blocked by CORS; leave native playback intact.
            audioContext = null;
        } finally {
            eqGraphPromise = null;
        }
    })();

    return eqGraphPromise;
};

watch(
    () => eqState.enabled,
    (enabled) => {
        if (!enabled) {
            applyEq();
            return;
        }
        void ensureEqGraph().then(() => applyEq());
    },
);

const ensurePreconnect = (url: string) => {
    if (!isDesktop || typeof document === "undefined") {
        return;
    }

    let origin = "";
    try {
        origin = new URL(url, window.location.href).origin;
    } catch {
        return;
    }
    if ("" === origin || origin === preconnectUrl) {
        return;
    }

    preconnectUrl = origin;
    const existing = document.head.querySelector(
        `link[data-mcast-preconnect="${origin}"]`,
    );
    if (existing !== null) {
        return;
    }

    const link = document.createElement("link");
    link.rel = "preconnect";
    link.href = origin;
    link.crossOrigin = "anonymous";
    link.dataset.mcastPreconnect = origin;
    document.head.appendChild(link);
};

const prewarmSource = () => {
    if (
        !isDesktop ||
        isPlaying.value ||
        !$audio.value ||
        current.value.url === null ||
        current.value.isHls
    ) {
        return;
    }

    const url = current.value.url;
    ensurePreconnect(url);

    if (prewarmedUrl === url) {
        return;
    }

    prewarmedUrl = url;
    $audio.value.preload = "auto";
    $audio.value.src = navigator.userAgent.includes("Firefox")
        ? `${url}${url.includes("?") ? "&" : "?"}refresh=${Date.now()}`
        : url;
    $audio.value.load();
};

const play = () => {
    if (isPlaying.value) {
        stop();
        void nextTick().then(() => {
            play();
        });
        return;
    }

    isPlaying.value = true;

    void nextTick().then(() => {
        if (!$audio.value) {
            return;
        }

        lastProgressAt = Date.now();
        lastMediaTime = $audio.value.currentTime;

        // Handle audio errors. Recovery is scheduled without toggling the player off/on.
        $audio.value.onerror = (e: string | Event) => {
            if (isString(e)) {
                return;
            }

            const eventTarget = e.target as HTMLAudioElement;

            if (
                eventTarget.error?.code === MediaError.MEDIA_ERR_NETWORK &&
                $audio.value?.src
            ) {
                console.log(
                    "Network interrupted stream. Automatically reconnecting shortly...",
                );
                scheduleRecovery();
            }
        };

        $audio.value.onstalled = () => {
            if (Date.now() - lastProgressAt > watchdogTimeoutMs) {
                scheduleRecovery();
            }
        };
        $audio.value.onwaiting = () => {
            if (Date.now() - lastProgressAt > watchdogTimeoutMs) {
                scheduleRecovery();
            }
        };

        $audio.value.onended = () => {
            stop();
        };

        $audio.value.ontimeupdate = () => {
            const audioDuration = $audio.value?.duration ?? 0;

            setPlayPosition(
                audioDuration !== Infinity && !Number.isNaN(audioDuration)
                    ? audioDuration
                    : 0,
                $audio.value?.currentTime ?? 0,
            );
        };

        $audio.value.volume = logVolume.value;
        $audio.value.muted = isMuted.value;

        if (current.value.url !== null) {
            if (current.value.isHls) {
                attachHls();
            } else {
                // Standard streams
                const targetUrl = current.value.url;
                if (prewarmedUrl !== targetUrl || $audio.value.src === "") {
                    $audio.value.src = targetUrl;

                    // Firefox caches the downloaded stream, this causes playback issues.
                    // Giving the browser a new url on each start bypasses the old cache/buffer
                    if (navigator.userAgent.includes("Firefox")) {
                        $audio.value.src += `?refresh=${Date.now()}`;
                    }
                    $audio.value.load();
                }
                ensurePreconnect(targetUrl);
            }
        }

        if (current.value.isHls) {
            $audio.value.load();
        }
        $audio.value.play();
        startWatchdog();

        if (bc.value) {
            bc.value.postMessage("played");
        }
    });
};

watch(progress, (newProgress) => {
    if (newProgress.isSeek && $audio.value !== null) {
        $audio.value.currentTime =
            (newProgress.position / 100) * duration.value;
    }
});

watch(current, (newCurrent) => {
    if (newCurrent.url === null) {
        stop();
    } else {
        play();
    }
});

watch(
    () => current.value.url,
    () => {
        if (!isPlaying.value) {
            void nextTick().then(prewarmSource);
        }
    },
    { immediate: true },
);

// The EQ button lives in Player.vue, but the audio graph is here. Handle
// its click synchronously so iOS can start/resume the AudioContext inside the
// user gesture, even before playback starts.
const onEqToggle = (): void => {
    ensureEqGraph();
    void audioContext?.resume();
    applyEq();
};

// Mobile Safari keeps the context suspended until a real user gesture. Resume it
// on any tap/click, so a later EQ interaction always has a running context.
const resumeEqContext = (): void => {
    if (audioContext?.state === "suspended") {
        void audioContext.resume();
    }
};

onMounted(() => {
    window.addEventListener("mcast-eq-toggle", onEqToggle);
    document.addEventListener("pointerdown", resumeEqContext, { passive: true });
    document.addEventListener("touchend", resumeEqContext, { passive: true });

    // Allow pausing from the mobile metadata update.
    if ("mediaSession" in navigator) {
        navigator.mediaSession.setActionHandler("pause", () => {
            storeStop();
        });
    }

    if ("BroadcastChannel" in window) {
        bc.value = new BroadcastChannel("audio_player");
        bc.value.addEventListener(
            "message",
            () => {
                storeStop();
            },
            { passive: true },
        );
    }
});

onScopeDispose(() => {
    window.removeEventListener("mcast-eq-toggle", onEqToggle);
    document.removeEventListener("pointerdown", resumeEqContext);
    document.removeEventListener("touchend", resumeEqContext);
    clearRecovery();
    eqUnwatch?.();
    if (bc.value) {
        bc.value.close();
    }
});
</script>
