<template>
    <div class="radio-player-widget" :style="playButtonCssVars">
        <div class="now-playing-details">
            <div
                v-if="computedShowAlbumArt && np.now_playing?.song?.art"
                class="now-playing-art"
            >
                <album-art :src="np.now_playing.song.art" />
            </div>
            <div class="now-playing-main">
                <div
                    v-if="props.showProgram && np.current_program"
                    class="mb-1 d-flex align-items-center gap-2 flex-wrap"
                >
                    <span
                        class="badge rounded-pill"
                        style="background: rgba(139, 92, 246, 0.24); color: #ddd6fe; border: 1px solid rgba(167, 139, 250, 0.4); font-size: 0.72rem;"
                    >
                        🎙️ {{ np.current_program }}
                        <template v-if="np.current_program_time">
                            · {{ np.current_program_time }}
                        </template>
                    </span>
                </div>

                <h6
                    v-if="np.live?.is_live"
                    class="now-playing-live"
                >
                    <span class="badge text-bg-primary me-2">
                        {{ $gettext('Live') }}
                    </span>
                    {{ np.live.streamer_name }}
                </h6>

                <div v-if="!np.is_online">
                    <h4 class="now-playing-title text-muted">
                        {{ offlineText ?? $gettext('Station Offline') }}
                    </h4>
                </div>
                <div v-else-if="np.now_playing?.song?.title">
                    <h4 class="now-playing-title">
                        {{ np.now_playing.song.title }}
                    </h4>
                    <h5 class="now-playing-artist">
                        {{ np.now_playing.song.artist }}
                    </h5>
                </div>
                <div v-else>
                    <h4 class="now-playing-title">
                        {{ np.now_playing?.song?.text }}
                    </h4>
                </div>

                <div
                    v-if="currentTrackElapsedDisplay != null && props.widgetCustomization?.showTrackProgress"
                    class="time-display"
                >
                    <div class="time-display-played text-secondary">
                        {{ currentTrackElapsedDisplay }}
                    </div>
                    <div class="time-display-progress">
                        <div class="progress h-5">
                            <div
                                class="progress-bar bg-secondary"
                                role="progressbar"
                                :style="{ width: currentTrackPercent+'%' }"
                            />
                        </div>
                    </div>
                    <div class="time-display-total text-secondary">
                        {{ currentTrackDurationDisplay }}
                    </div>
                </div>
            </div>
        </div>

        <div
            v-if="props.enablePublicNextSong && upcomingSong"
            class="mcast-public-next-song d-flex align-items-center gap-2 mt-2 px-2 py-1 rounded-2 border"
            style="background: rgba(128, 128, 128, 0.08); border-color: rgba(128, 128, 128, 0.2) !important;"
        >
            <span class="small fw-bold text-uppercase flex-shrink-0" style="color: var(--mc-primary, #ff5a1f); font-size: 0.7rem; letter-spacing: 0.04em;">
                {{ $gettext('Up Next') }}
            </span>
            <img
                v-if="computedShowAlbumArt && upcomingSong.art"
                :src="upcomingSong.art"
                alt=""
                class="rounded flex-shrink-0"
                style="width: 28px; height: 28px; object-fit: cover;"
            >
            <div class="min-w-0 flex-grow-1" style="line-height: 1.2;">
                <div class="small fw-semibold text-truncate">{{ upcomingSong.title }}</div>
                <div class="text-body-secondary text-truncate" style="font-size: 0.75rem;">{{ upcomingSong.artist }}</div>
            </div>
        </div>

        <slot name="after-song-info" />

        <hr class="my-2">

        <div class="radio-controls">
            <play-button
                class="radio-control-play-button btn-xl"
                :stream="activeStream"
            />

            <div class="radio-control-select-stream">
                <div
                    v-if="streams.length > 1 && props.widgetCustomization?.showStreamSelection"
                    class="dropdown"
                >
                    <button
                        id="btn-select-stream"
                        class="btn btn-sm btn-secondary dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        {{ activeStream.title }}
                        <span class="caret" />
                    </button>
                    <ul
                        class="dropdown-menu"
                        aria-labelledby="btn-select-stream"
                    >
                        <li
                            v-for="stream in streams"
                            :key="stream.url ?? stream.title ?? 'Stream'"
                        >
                            <button
                                type="button"
                                class="dropdown-item"
                                @click="setActiveStream(stream)"
                            >
                                {{ stream.title }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <div
                v-if="showPopupButton"
                class="radio-control-popup"
            >
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    @click="openPopupPlayer"
                >
                    {{ $gettext('Open Popup Player') }}
                </button>
            </div>

            <div class="radio-control-eq-volume">
            <div v-if="showEqButton" class="radio-control-eq position-relative">
                <button
                    ref="$eqButton"
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :class="{ active: showEq }"
                    :aria-expanded="showEq"
                    aria-controls="mcast-eq-panel"
                    :title="$gettext('Equalizador')"
                    @click="toggleEq"
                >
                    EQ
                </button>

                <div
                    v-if="showEq"
                    id="mcast-eq-panel"
                    ref="$eqPanel"
                    class="radio-eq-panel"
                    :class="'eq-theme-' + eqState.theme"
                    :style="eqPanelStyle"
                >
                    <div class="radio-eq-header radio-eq-drag" @pointerdown="startEqDrag">
                        <div class="radio-eq-grip" aria-hidden="true">
                            <span></span><span></span><span></span>
                            <span></span><span></span><span></span>
                        </div>
                        <strong class="radio-eq-title">{{ $gettext('Equalizador') }}</strong>
                        <span class="radio-eq-drag-note">{{ $gettext('arraste') }}</span>
                        <button
                            type="button"
                            class="radio-eq-close"
                            :aria-label="$gettext('Fechar equalizador')"
                            :title="$gettext('Fechar')"
                            @click.stop="showEq = false"
                        >
                            ×
                        </button>
                    </div>

                    <div class="radio-eq-toolbar">
                        <div class="radio-eq-presets">
                            <button
                                v-for="opt in eqPresetOptions"
                                :key="opt.key"
                                type="button"
                                class="radio-eq-chip"
                                :class="{ 'is-active': eqState.preset === opt.key }"
                                :disabled="opt.key === 'custom' && !hasCustomPreset"
                                @click="applyEqPreset(opt.key)"
                            >
                                {{ $gettext(opt.label) }}
                            </button>
                        </div>
                        <div class="radio-eq-actions">
                            <button type="button" class="radio-eq-btn radio-eq-save" @click="saveEq">
                                {{ eqSaved ? $gettext('Salvo') : $gettext('Salvar') }}
                            </button>
                            <button type="button" class="radio-eq-btn" @click="resetEq">
                                {{ $gettext('Reset') }}
                            </button>
                        </div>
                    </div>

                    <div class="radio-eq-bands">
                        <div v-for="(band, index) in bands" :key="band" class="radio-eq-band">
                            <span class="radio-eq-value">{{ eqState.gains[index] }}</span>
                            <div class="radio-eq-fader" @pointerdown="startBandDrag(index, $event)">
                                <div class="radio-eq-rail">
                                    <div
                                        class="radio-eq-fill"
                                        :style="{ height: `${((eqState.gains[index] + 12) / 24) * 100}%` }"
                                    ></div>
                                    <div
                                        class="radio-eq-cap"
                                        :style="{ top: `${((12 - eqState.gains[index]) / 24) * 100}%` }"
                                    ></div>
                                </div>
                                <input
                                    v-model.number="eqState.gains[index]"
                                    type="range"
                                    min="-12"
                                    max="12"
                                    step="1"
                                    class="radio-eq-native"
                                    :aria-label="`${band} Hz`"
                                    @input="markEqCustom"
                                >
                            </div>
                            <span class="radio-eq-label">{{ band >= 1000 ? `${band / 1000}k` : band }}</span>
                        </div>
                    </div>

                    <div class="radio-eq-footer">
                        <label class="radio-eq-active">
                            <input v-model="eqState.enabled" type="checkbox" class="form-check-input m-0">
                            <span>{{ $gettext('Ativo') }} · 10 {{ $gettext('bandas') }}</span>
                        </label>
                        <div class="radio-eq-theme-group" role="group" :aria-label="$gettext('Tema do equalizador')">
                            <button
                                v-for="theme in eqThemeOptions"
                                :key="theme.key"
                                type="button"
                                class="radio-eq-theme-btn"
                                :class="{ 'is-active': eqState.theme === theme.key }"
                                :aria-pressed="eqState.theme === theme.key"
                                @click.stop="setEqTheme(theme.key)"
                            >
                                {{ $gettext(theme.label) }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div
                v-if="showVolume && props.widgetCustomization?.showVolumeControls"
                class="radio-control-volume d-flex align-items-center"
            >
                <div class="flex-shrink-0 mx-2">
                    <mute-button
                        class="p-0 text-secondary"
                        :volume="volume"
                        :is-muted="isMuted"
                        @toggle-mute="toggleMute"
                    />
                </div>
                <div class="flex-fill radio-control-volume-slider">
                    <input
                        v-model.number="volume"
                        type="range"
                        :title="$gettext('Volume')"
                        class="form-range"
                        min="0"
                        max="100"
                        step="1"
                    >
                </div>
            </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { useEventListener } from "@vueuse/core";
import { storeToRefs } from "pinia";
import { computed, nextTick, onMounted, onUnmounted, ref, toRef, useTemplateRef, watch } from "vue";
import AlbumArt from "~/components/Common/AlbumArt.vue";
import MuteButton from "~/components/Common/Audio/MuteButton.vue";
import PlayButton from "~/components/Common/Audio/PlayButton.vue";
import {
    ApiNowPlaying,
    ApiNowPlayingVueProps,
    ApiWidgetCustomization,
} from "~/entities/ApiInterfaces.ts";
import { defaultWidgetSettings } from "~/entities/PublicPlayer.ts";
import useNowPlaying from "~/functions/useNowPlaying";
import useOptionalStorage from "~/functions/useOptionalStorage.ts";
import {
    blankStreamDescriptor,
    StreamDescriptor,
    usePlayerStore,
} from "~/functions/usePlayerStore.ts";
import { useEqualizer } from "~/functions/useEqualizer.ts";
import { useTranslate } from "~/vendor/gettext";

export interface PlayerProps {
    nowPlayingProps: ApiNowPlayingVueProps;
    offlineText?: string;
    showHls?: boolean;
    showAlbumArt?: boolean;
    showProgram?: boolean;
    showEqButton?: boolean;
    playButtonSize?: "small" | "medium" | "large";
    playButtonColor?: "white" | "primary";
    widgetCustomization?: ApiWidgetCustomization;
    enablePublicNextSong?: boolean;
}

const props = withDefaults(defineProps<PlayerProps>(), {
    showHls: true,
    showAlbumArt: true,
    showProgram: true,
    enablePublicNextSong: false,
    showEqButton: true,
    playButtonSize: "large",
    playButtonColor: "white",
    widgetCustomization: () => defaultWidgetSettings,
});

const emit = defineEmits<(e: "np_updated", np: ApiNowPlaying) => void>();

const upcomingSong = computed(() => {
    const next = np.value?.playing_next?.song;
    const title = String(next?.title ?? "").trim();
    const artist = String(next?.artist ?? "").trim();
    if (!title || !artist) return null;
    const cur = np.value?.now_playing?.song;
    if (cur && String(cur.title ?? "").trim() === title && String(cur.artist ?? "").trim() === artist) {
        return null;
    }
    return { title, artist, art: String(next?.art ?? "") };
});

const playButtonCssVars = computed<Record<string, string>>(() => {
    const sizes = {
        small: { button: "72px", icon: "62px" },
        medium: { button: "88px", icon: "76px" },
        large: { button: "104px", icon: "92px" },
    } as const;
    const size = sizes[props.playButtonSize ?? "medium"];
    return {
        "--public-play-size": size.button,
        "--public-play-icon-size": size.icon,
        "--public-play-color":
            "primary" === props.playButtonColor
                ? "var(--mc-primary, #ff5a1f)"
                : "#f8fafc",
    };
});

const {
    np,
    currentTrackPercent,
    currentTrackDurationDisplay,
    currentTrackElapsedDisplay,
} = useNowPlaying(toRef(props, "nowPlayingProps"));

const isPopupContext = new URLSearchParams(window.location.search).has("popup");

// Widget customization computed properties
const computedShowAlbumArt = computed(() => {
    return (
        props.showAlbumArt && (props.widgetCustomization?.showAlbumArt ?? true)
    );
});

const playerStore = usePlayerStore();
const { volume, showVolume, isMuted, isPlaying } = storeToRefs(playerStore);
const toggleEq = (): void => {
    // Do not attach Web Audio just for opening the panel: on mobile/HLS this
    // can route the stream into a suspended context and silence playback.
    showEq.value = !showEq.value;
};

const { eqState, bands, applyEqPreset, saveCustomEq, hasCustomPreset, setEqTheme, resetEq, markEqCustom } = useEqualizer();
const eqThemeOptions = [
    { key: "a", label: "Console" },
    { key: "b", label: "Neon" },
    { key: "c", label: "Rack" },
] as const;
const eqPresetOptions = [
    { key: "flat", label: "Flat" },
    { key: "bass", label: "Grave" },
    { key: "vocal", label: "Voz" },
    { key: "rock", label: "Rock" },
    { key: "dance", label: "Dance" },
    { key: "podcast", label: "Podcast" },
    { key: "vshape", label: "Graves & Agudos" },
    { key: "custom", label: "Personalizado" },
] as const;
let stopBandDrag: (() => void) | null = null;
const startBandDrag = (index: number, event: PointerEvent) => {
    const fader = event.currentTarget as HTMLElement | null;
    if (fader === null) {
        return;
    }
    const rect = fader.getBoundingClientRect();
    const update = (clientY: number) => {
        const ratio = Math.max(0, Math.min(1, (clientY - rect.top) / rect.height));
        eqState.gains[index] = Math.round(12 - ratio * 24);
        markEqCustom();
    };
    update(event.clientY);
    const onMove = (moveEvent: PointerEvent) => update(moveEvent.clientY);
    const onUp = () => {
        window.removeEventListener("pointermove", onMove);
        window.removeEventListener("pointerup", onUp);
        stopBandDrag = null;
    };
    stopBandDrag?.();
    window.addEventListener("pointermove", onMove);
    window.addEventListener("pointerup", onUp);
    stopBandDrag = onUp;
    event.preventDefault();
};
const eqSaved = ref(false);
let eqSavedTimer: number | null = null;
const saveEq = () => {
    saveCustomEq();
    eqSaved.value = true;
    if (eqSavedTimer !== null) {
        window.clearTimeout(eqSavedTimer);
    }
    eqSavedTimer = window.setTimeout(() => {
        eqSaved.value = false;
    }, 2000);
};
const showEq = ref(false);
const $eqButton = useTemplateRef<HTMLButtonElement>("$eqButton");
const $eqPanel = useTemplateRef<HTMLDivElement>("$eqPanel");
const eqPanelStyle = ref<Record<string, string>>({
    position: "fixed",
    top: "0px",
    left: "0px",
    width: "min(560px, 94vw)",
});
const eqPanelPosition = ref<{ left: number; top: number } | null>(null);
const eqDragging = ref(false);

const clampEqPosition = (left: number, top: number): { left: number; top: number } => {
    const panel = $eqPanel.value;
    const width = panel?.offsetWidth ?? Math.min(560, window.innerWidth * 0.94);
    const height = panel?.offsetHeight ?? 320;
    return {
        left: Math.max(8, Math.min(left, window.innerWidth - width - 8)),
        top: Math.max(8, Math.min(top, window.innerHeight - height - 8)),
    };
};

const applyEqPosition = (left: number, top: number) => {
    const position = clampEqPosition(left, top);
    eqPanelPosition.value = position;
    const width = Math.min(560, window.innerWidth * 0.94);
    eqPanelStyle.value = {
        position: "fixed",
        top: `${Math.round(position.top)}px`,
        left: `${Math.round(position.left)}px`,
        width: `${Math.round(width)}px`,
    };
};

const isMobileEqViewport = () =>
    typeof window !== "undefined" && window.matchMedia("(max-width: 640px)").matches;

const updateEqPanelPosition = (forceDefault = false) => {
    if (typeof window === "undefined" || $eqButton.value === null) {
        return;
    }
    if (isMobileEqViewport()) {
        eqPanelPosition.value = null;
        eqPanelStyle.value = {
            position: "fixed",
            left: "8px",
            right: "8px",
            bottom: "8px",
            top: "auto",
            width: "auto",
        };
        return;
    }
    if (!forceDefault && eqPanelPosition.value !== null) {
        applyEqPosition(eqPanelPosition.value.left, eqPanelPosition.value.top);
        return;
    }
    const rect = $eqButton.value.getBoundingClientRect();
    const width = Math.min(560, window.innerWidth * 0.94);
    const left = Math.max(8, Math.min(rect.right - width, window.innerWidth - width - 8));
    applyEqPosition(left, rect.bottom + 8);
};

const stopEqDrag = () => {
    eqDragging.value = false;
    window.removeEventListener("pointermove", onEqDrag);
    window.removeEventListener("pointerup", stopEqDrag);
};

const onEqDrag = (event: PointerEvent) => {
    if (!eqDragging.value) {
        return;
    }
    const panel = $eqPanel.value;
    if (panel === null) {
        return;
    }
    const width = panel.offsetWidth;
    const height = panel.offsetHeight;
    applyEqPosition(
        event.clientX - eqDragOffset.x,
        event.clientY - eqDragOffset.y,
    );
    if (width <= 0 || height <= 0) {
        return;
    }
};

const eqDragOffset = { x: 0, y: 0 };

const startEqDrag = (event: PointerEvent) => {
    if (isMobileEqViewport()) {
        return;
    }
    const target = event.target as HTMLElement | null;
    if (target?.closest("button, input, select, label")) {
        return;
    }
    const panel = $eqPanel.value;
    if (panel === null) {
        return;
    }
    const rect = panel.getBoundingClientRect();
    eqDragOffset.x = event.clientX - rect.left;
    eqDragOffset.y = event.clientY - rect.top;
    eqDragging.value = true;
    (event.currentTarget as HTMLElement).setPointerCapture?.(event.pointerId);
    window.addEventListener("pointermove", onEqDrag);
    window.addEventListener("pointerup", stopEqDrag);
    event.preventDefault();
};

watch(showEq, async (open) => {
    if (open) {
        await nextTick();
        updateEqPanelPosition();
    } else {
        stopEqDrag();
    }
});

useEventListener(window, "resize", () => updateEqPanelPosition());
onUnmounted(() => {
    stopBandDrag?.();
    stopEqDrag();
    if (eqSavedTimer !== null) {
        window.clearTimeout(eqSavedTimer);
    }
});

const { setVolume, toggleMute, toggle } = playerStore;

// Set initial volume if specified
if (
    typeof props.widgetCustomization?.initialVolume === "number" &&
    props.widgetCustomization.initialVolume !== 75
) {
    setVolume(props.widgetCustomization.initialVolume);
}

const enableHls = computed(() => {
    return props.showHls && np.value?.station?.hls_enabled;
});

const hlsIsDefault = computed(() => {
    return enableHls.value && np.value?.station?.hls_is_default;
});

const { $gettext } = useTranslate();

const activeStream = ref<StreamDescriptor>(blankStreamDescriptor);

const streams = computed<StreamDescriptor[]>(() => {
    const allStreams: StreamDescriptor[] = [];

    if (enableHls.value) {
        allStreams.push({
            title: $gettext("HLS"),
            url: np.value?.station?.hls_url,
            isStream: true,
            isHls: true,
        });
    }

    np.value?.station?.mounts?.forEach((mount) => {
        allStreams.push({
            title: mount.name ?? mount.url,
            url: mount.url,
            isStream: true,
            isHls: false,
        });
    });

    np.value?.station?.remotes?.forEach((remote) => {
        allStreams.push({
            title: remote.name ?? remote.url,
            url: remote.url,
            isStream: true,
            isHls: false,
        });
    });

    return allStreams;
});

const setActiveStream = (newStream: StreamDescriptor): void => {
    activeStream.value = newStream;
    toggle(newStream);
};

const popupUrl = computed(() => {
    if (!props.widgetCustomization?.enablePopupPlayer) {
        return null;
    }

    const popupTarget = new URL(window.location.href);
    popupTarget.searchParams.set("popup", "1");
    return popupTarget.toString();
});

const showPopupButton = computed(() => {
    return Boolean(popupUrl.value) && !isPopupContext;
});

const openPopupPlayer = () => {
    if (!popupUrl.value) {
        return;
    }

    window.open(
        popupUrl.value,
        "azuracast-player-popup",
        "width=540,height=760,resizable=yes,scrollbars=yes",
    );
};

const continuousPlayEnabled = computed(() => {
    return Boolean(props.widgetCustomization?.continuousPlay);
});

type ContinuousStorage = {
    streamUrl: string | null;
    isPlaying: boolean;
    resume: boolean;
};

const blankContinuousStorage: ContinuousStorage = {
    streamUrl: null,
    isPlaying: false,
    resume: false,
};

const continuousStorage = useOptionalStorage<ContinuousStorage>(
    () => `azuracast-player-state-${props.nowPlayingProps.stationShortName}`,
    blankContinuousStorage,
);

watch(
    continuousPlayEnabled,
    (enabled) => {
        if (!enabled) {
            continuousStorage.value = blankContinuousStorage;
        }
    },
    { immediate: true },
);

watch(
    () => activeStream.value?.url ?? null,
    (streamUrl) => {
        if (continuousPlayEnabled.value) {
            continuousStorage.value.streamUrl = streamUrl;
        }
    },
);

watch(isPlaying, (playing) => {
    if (continuousPlayEnabled.value) {
        continuousStorage.value.isPlaying = playing;
    }
});

const urlParamVolume = new URL(document.location.href).searchParams.get(
    "volume",
);
if (null !== urlParamVolume) {
    setVolume(Number(urlParamVolume));
}

if (props.widgetCustomization?.autoplay) {
    const cleanupEvent = useEventListener(document, "now-playing", () => {
        void nextTick().then(() => {
            toggle(activeStream.value);
            cleanupEvent();
        });
    });
}

onMounted(() => {
    document.dispatchEvent(new CustomEvent("player-ready"));
});

const onNowPlayingUpdated = (np_new: ApiNowPlaying) => {
    emit("np_updated", np_new);

    // Set a "default" current stream if none exists.
    const $streams = streams.value;
    let $currentStream: StreamDescriptor | null = activeStream.value;

    if ($currentStream.url === null && $streams.length > 0) {
        if (hlsIsDefault.value) {
            activeStream.value = $streams[0];
        } else {
            $currentStream = null;

            if (np_new.station?.listen_url) {
                $streams.forEach((stream) => {
                    if (stream.url === np_new.station?.listen_url) {
                        $currentStream = stream;
                    }
                });
            }

            if ($currentStream === null) {
                $currentStream = $streams[0];
            }

            activeStream.value = $currentStream;
        }
    }

    if (continuousPlayEnabled.value) {
        if (continuousStorage.value.streamUrl) {
            const matchingStream = $streams.find(
                (stream) => stream.url === continuousStorage.value.streamUrl,
            );
            if (matchingStream) {
                activeStream.value = matchingStream;
            }

            continuousStorage.value.streamUrl = null;
        }

        if (continuousStorage.value.resume) {
            if (activeStream.value.url && !isPlaying.value) {
                toggle(activeStream.value);
            }

            continuousStorage.value.resume = false;
        }
    }
};

watch(np, onNowPlayingUpdated, { immediate: true });
</script>

<style lang="scss">
.radio-player-widget {
    // CSS Custom Properties for widget customization
    --widget-primary-color: #2196F3;
    --widget-bg-color: transparent;
    --widget-text-color: inherit;
    --widget-border-radius: 0px;
    --widget-padding: 0;
    --widget-gap: 0.75rem;

    transition: all 0.3s ease;
    padding: var(--widget-padding);
    background-color: var(--widget-bg-color);
    color: var(--widget-text-color);
    border-radius: var(--widget-border-radius);

    .now-playing-details {
        display: flex;
        align-items: center;
        gap: var(--widget-gap);

        .now-playing-art {
            flex: 0 0 auto;

            img {
                width: 75px;
                height: auto;
                border-radius: 5px;

                @media (max-width: 575px) {
                    width: 50px;
                }
            }
        }

        .now-playing-main {
            flex: 1;
            min-width: 0;
        }

        h4, h5, h6 {
            margin: 0;
            line-height: 1.3;
        }

        h4 {
            font-size: 15px;
        }

        h5 {
            font-size: 13px;
            font-weight: normal;
        }

        h6 {
            font-size: 11px;
            font-weight: normal;
        }

        .now-playing-title,
        .now-playing-artist {
            text-overflow: ellipsis;
            overflow: hidden;
            white-space: nowrap;

            &:hover {
                text-overflow: clip;
                white-space: normal;
                word-break: break-all;
            }
        }

        .time-display {
            font-size: 10px;
            margin-top: .25rem;
            flex-direction: row;
            align-items: center;
            display: flex;

            .time-display-played {
                margin-right: .5rem;
            }

            .time-display-progress {
                flex: 1 1 auto;

                .progress-bar {
                    -webkit-transition: width 1s; /* Safari */
                    transition: width 1s;
                    transition-timing-function: linear;
                    background-color: var(--widget-primary-color) !important;
                }
            }

            .time-display-total {
                margin-left: .5rem;
            }
        }
    }

    .radio-controls {
        display: flex;
        flex-direction: row;
        align-items: center;
        flex-wrap: wrap;
        gap: var(--widget-gap);

        .radio-control-select-stream {
            flex: 1 1 auto;
            max-width: 60%;

            #btn-select-stream {
                text-overflow: clip;
                white-space: normal;
                word-break: break-all;
            }
        }

        .radio-control-volume {
            .radio-control-volume-slider {
                max-width: 30%;
            }
        }

        .radio-control-popup {
            flex: 0 0 auto;

            button {
                white-space: nowrap;
            }
        }
    }
}

.radio-control-eq-volume {
    display: contents;
}
.radio-control-eq {
    display: flex;
    align-items: center;
}
.radio-eq-panel {
    --eq-bg: linear-gradient(180deg, #171d25, #0c1016);
    --eq-text: #e5e7eb;
    --eq-muted: #8e9aa8;
    --eq-border: #2d3745;
    --eq-accent: #ff7a1a;
    --eq-rail: #05080b;
    --eq-rail-border: #26313d;
    --eq-fill: #ff7a1a;
    --eq-cap: linear-gradient(180deg, #f2f6fa, #9ba7b3 55%, #68737e);
    --eq-chip-bg: #111820;
    --eq-chip-ink: #160d06;
    --eq-btn-bg: #1b232d;
    --eq-btn-text: #cfd6df;
    position: fixed;
    max-height: min(82vh, 620px);
    overflow-y: auto;
    overscroll-behavior: contain;
    padding: 14px 16px 12px;
    border-radius: 10px;
    border: 1px solid var(--eq-border);
    background: var(--eq-bg);
    color: var(--eq-text);
    box-shadow: 0 28px 80px rgba(0, 0, 0, 0.6), inset 0 1px 0 rgba(255, 255, 255, 0.05);
    z-index: 1050;
}
.radio-eq-panel::-webkit-scrollbar {
    width: 8px;
}
.radio-eq-panel::-webkit-scrollbar-thumb {
    background: var(--eq-border);
    border-radius: 99px;
}
.radio-eq-header {
    display: flex;
    align-items: center;
    gap: 10px;
    padding-bottom: 11px;
    border-bottom: 1px solid var(--eq-border);
    cursor: grab;
    user-select: none;
    touch-action: none;
}
.radio-eq-header:active {
    cursor: grabbing;
}
.radio-eq-grip {
    display: grid;
    grid-template-columns: repeat(2, 3px);
    gap: 3px;
}
.radio-eq-grip span {
    width: 3px;
    height: 3px;
    border-radius: 99px;
    background: var(--eq-muted);
    opacity: 0.55;
}
.radio-eq-title {
    font-family: "Barlow Condensed", "Arial Narrow", sans-serif;
    font-size: 16px;
    font-weight: 600;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: var(--eq-text);
}
.radio-eq-drag-note {
    margin-left: auto;
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 9px;
    color: var(--eq-muted);
    letter-spacing: 0.02em;
}
.radio-eq-close {
    flex: 0 0 auto;
    width: 24px;
    height: 24px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border: 1px solid transparent;
    border-radius: 6px;
    background: transparent;
    color: var(--eq-muted);
    font-size: 18px;
    line-height: 1;
    padding: 0;
    cursor: pointer;
}
.radio-eq-close:hover {
    color: var(--eq-text);
    border-color: var(--eq-border);
    background: var(--eq-chip-bg);
}
.radio-eq-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 12px;
}
.radio-eq-presets {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
.radio-eq-chip {
    font-size: 10px;
    line-height: 1.2;
    padding: 5px 9px;
    border-radius: 99px;
    border: 1px solid var(--eq-border);
    background: var(--eq-chip-bg);
    color: var(--eq-muted);
    cursor: pointer;
    white-space: nowrap;
}
.radio-eq-chip.is-active {
    background: var(--eq-accent);
    border-color: var(--eq-accent);
    color: var(--eq-chip-ink);
    font-weight: 700;
}
.radio-eq-chip:disabled {
    opacity: 0.35;
    cursor: not-allowed;
}
.radio-eq-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-left: auto;
}
.radio-eq-btn {
    font-size: 10px;
    line-height: 1.2;
    padding: 6px 10px;
    border-radius: 6px;
    border: 1px solid var(--eq-border);
    background: var(--eq-btn-bg);
    color: var(--eq-btn-text);
    cursor: pointer;
    white-space: nowrap;
}
.radio-eq-save {
    background: var(--eq-accent);
    border-color: var(--eq-accent);
    color: var(--eq-chip-ink);
    font-weight: 700;
}
.radio-eq-bands {
    display: grid;
    grid-template-columns: repeat(10, minmax(0, 1fr));
    gap: 4px;
    margin-top: 16px;
}
.radio-eq-band {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 5px;
}
.radio-eq-value {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 10px;
    color: var(--eq-accent);
    font-variant-numeric: tabular-nums;
}
.radio-eq-fader {
    position: relative;
    width: 30px;
    height: 190px;
    cursor: ns-resize;
    touch-action: none;
}
.radio-eq-fader:focus-within {
    outline: 2px solid var(--eq-accent);
    outline-offset: 4px;
    border-radius: 6px;
}
.radio-eq-rail {
    position: absolute;
    left: 50%;
    top: 0;
    bottom: 0;
    width: 10px;
    transform: translateX(-50%);
    border-radius: 99px;
    background: var(--eq-rail);
    border: 1px solid var(--eq-rail-border);
    box-shadow: inset 0 2px 8px rgba(0, 0, 0, 0.75);
    overflow: hidden;
}
.radio-eq-rail::before {
    content: "";
    position: absolute;
    left: 50%;
    top: 10px;
    bottom: 10px;
    width: 1px;
    transform: translateX(-50%);
    background: var(--eq-border);
    opacity: 0.7;
}
.radio-eq-fill {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    background: var(--eq-fill);
    opacity: 0.32;
    border-radius: 99px;
}
.radio-eq-cap {
    position: absolute;
    left: 50%;
    width: 30px;
    height: 12px;
    transform: translate(-50%, -50%);
    border-radius: 3px;
    background: var(--eq-cap);
    border: 1px solid var(--eq-border);
    box-shadow: 0 3px 6px rgba(0, 0, 0, 0.6);
    z-index: 2;
}
.radio-eq-native {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    opacity: 0;
    pointer-events: none;
}
.radio-eq-label {
    font-family: "IBM Plex Mono", ui-monospace, monospace;
    font-size: 9px;
    color: var(--eq-muted);
    white-space: nowrap;
}
.radio-eq-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 12px;
    padding-top: 10px;
    border-top: 1px solid var(--eq-border);
    color: var(--eq-muted);
    font-size: 10px;
}
.radio-eq-active {
    display: flex;
    align-items: center;
    gap: 6px;
    cursor: pointer;
}
.radio-eq-footer-right {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
}
.radio-eq-theme-group {
    display: flex;
    align-items: center;
    gap: 2px;
    padding: 2px;
    border: 1px solid var(--eq-border);
    border-radius: 8px;
    background: color-mix(in srgb, var(--eq-chip-bg) 80%, transparent);
}
.radio-eq-theme-btn {
    border: 1px solid transparent;
    background: transparent;
    color: var(--eq-muted);
    font-size: 10px;
    line-height: 1.2;
    padding: 4px 8px;
    border-radius: 6px;
    cursor: pointer;
    white-space: nowrap;
}
.radio-eq-theme-btn.is-active {
    background: var(--eq-accent);
    border-color: var(--eq-accent);
    color: var(--eq-chip-ink);
    font-weight: 700;
}
.radio-eq-panel.eq-theme-a .radio-eq-rail {
    width: 10px;
}
.radio-eq-panel.eq-theme-b {
    --eq-bg: linear-gradient(145deg, rgba(24, 38, 58, 0.98), rgba(8, 13, 25, 0.99));
    --eq-border: rgba(103, 232, 249, 0.3);
    --eq-muted: #94a3b8;
    --eq-accent: #22d3ee;
    --eq-rail: rgba(2, 6, 23, 0.7);
    --eq-rail-border: rgba(34, 211, 238, 0.22);
    --eq-fill: #22d3ee;
    --eq-cap: linear-gradient(180deg, #e0faff, #67e8f9 60%, #22d3ee);
    --eq-chip-bg: rgba(15, 23, 42, 0.6);
    --eq-chip-ink: #06121d;
    --eq-btn-bg: #10243a;
    --eq-btn-text: #a5f3fc;
    box-shadow: 0 0 48px rgba(34, 211, 238, 0.14), 0 28px 80px rgba(0, 0, 0, 0.55);
}
.radio-eq-panel.eq-theme-b .radio-eq-save {
    background: linear-gradient(90deg, #22d3ee, #818cf8);
    border-color: transparent;
}
.radio-eq-panel.eq-theme-b .radio-eq-chip.is-active {
    background: linear-gradient(90deg, #22d3ee, #818cf8);
    border-color: transparent;
}
.radio-eq-panel.eq-theme-c {
    --eq-bg: linear-gradient(180deg, #e7e1d4, #d5cec0);
    --eq-text: #1d1b18;
    --eq-muted: #6f6658;
    --eq-border: #b9b09f;
    --eq-accent: #c4531f;
    --eq-rail: #b8ae9d;
    --eq-rail-border: #9d9382;
    --eq-fill: #c4531f;
    --eq-cap: linear-gradient(180deg, #2f2b25, #171511);
    --eq-chip-bg: #e9e2d5;
    --eq-chip-ink: #f2e7d2;
    --eq-btn-bg: #f2ece0;
    --eq-btn-text: #3c372f;
    box-shadow: 0 28px 70px rgba(0, 0, 0, 0.5), inset 0 1px 0 #fff9ed;
}
.radio-eq-panel.eq-theme-c .radio-eq-title {
    font-family: "IBM Plex Sans", system-ui, sans-serif;
    text-transform: none;
    letter-spacing: 0.02em;
}
.radio-eq-panel.eq-theme-c .radio-eq-chip.is-active {
    background: #24211c;
    border-color: #24211c;
    color: #f2e7d2;
}
@media (max-width: 575px) {
    .radio-eq-panel {
        padding: 10px 12px;
        max-height: 78vh;
    }
    .radio-eq-fader {
        height: 160px;
        width: 26px;
    }
    .radio-eq-cap {
        width: 26px;
        height: 11px;
    }
    .radio-eq-bands {
        gap: 2px;
    }
    .radio-eq-chip {
        padding: 4px 7px;
    }
}

@media (max-width: 640px) {
    .radio-eq-panel {
        left: 8px !important;
        right: 8px !important;
        bottom: 8px !important;
        top: auto !important;
        width: auto !important;
        max-height: 88dvh;
        border-radius: 20px 20px 14px 14px;
        padding: 12px 12px calc(10px + env(safe-area-inset-bottom, 0px));
    }
    .radio-eq-grip {
        opacity: .7;
    }
    .radio-eq-title {
        font-size: 15px;
    }
    .radio-eq-chip {
        font-size: 9px;
        padding: 4px 7px;
    }
    .radio-eq-bands {
        grid-template-columns: repeat(10, minmax(0, 1fr));
        gap: 1px;
        margin-top: 12px;
    }
    .radio-eq-fader {
        width: 24px;
        height: 150px;
    }
    .radio-eq-cap {
        width: 24px;
        height: 10px;
    }
    .radio-eq-value {
        font-size: 8px;
    }
    .radio-eq-label {
        font-size: 7px;
    }
    .radio-eq-footer {
        margin-top: 9px;
    }
    .radio-eq-theme-btn {
        font-size: 9px;
        padding: 4px 6px;
    }
}

@media (max-width: 640px) {
    .radio-control-eq-volume {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 12px;
        width: 100%;
    }
    .radio-control-eq-volume .radio-control-eq {
        flex: 0 0 auto;
    }
    .radio-control-eq-volume .radio-control-volume {
        flex: 0 1 220px !important;
        width: min(100%, 220px) !important;
        max-width: 220px !important;
        margin: 0 !important;
    }
}
</style>
