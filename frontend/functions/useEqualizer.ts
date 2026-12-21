import { computed, reactive, watch } from "vue";

export const EQ_BANDS = [31, 62, 125, 250, 500, 1000, 2000, 4000, 8000, 16000] as const;

export type EqPresetKey = "flat" | "bass" | "vocal" | "rock" | "dance" | "podcast" | "vshape";
export type EqPreset = EqPresetKey | "custom";
export type EqTheme = "a" | "b" | "c";

export const EQ_PRESETS: Record<EqPresetKey, number[]> = {
    flat: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    bass: [7, 6, 5, 3, 1, 0, -1, -2, -3, -4],
    vocal: [-4, -3, -1, 1, 4, 5, 4, 2, 0, -2],
    rock: [5, 4, 2, 0, -1, 0, 2, 3, 4, 4],
    dance: [7, 7, 6, 4, 1, 0, 2, 4, 5, 5],
    podcast: [-6, -4, -1, 2, 5, 5, 4, 1, -2, -5],
    vshape: [12, 12, 10, 6, 2, 0, 2, 6, 10, 12],
};

const STORAGE_KEY = "mcast.equalizer.v7";

type PersistedEq = {
    enabled: boolean;
    preset: EqPreset;
    theme: EqTheme;
    gains: number[];
    customGains: number[] | null;
};

const clampGains = (value: unknown): number[] | null => {
    if (!Array.isArray(value) || value.length !== EQ_BANDS.length) {
        return null;
    }
    return value.map((g) => Math.max(-12, Math.min(12, Math.round(Number(g) || 0))));
};

const defaultGains = (): number[] => [...EQ_PRESETS.flat];

const loadPersisted = (): PersistedEq => {
    const fallback: PersistedEq = {
        enabled: true,
        preset: "dance",
        theme: "a",
        gains: [...EQ_PRESETS.dance],
        customGains: null,
    };

    if (typeof window === "undefined") {
        return fallback;
    }

    try {
        const raw = window.localStorage.getItem(STORAGE_KEY);
        if (raw === null) {
            return fallback;
        }
        const parsed = JSON.parse(raw) as Partial<PersistedEq>;
        const gains = clampGains(parsed.gains) ?? defaultGains();
        const customGains = clampGains(parsed.customGains);
        const theme: EqTheme =
            parsed.theme === "b" || parsed.theme === "c" ? parsed.theme : "a";
        const preset: EqPreset =
            parsed.preset === "custom" ||
            (typeof parsed.preset === "string" && parsed.preset in EQ_PRESETS)
                ? parsed.preset
                : "flat";
        return { enabled: parsed.enabled === true, preset, theme, gains, customGains };
    } catch {
        return fallback;
    }
};

const initial = loadPersisted();

export const eqState = reactive<PersistedEq>({
    enabled: initial.enabled,
    preset: initial.preset,
    theme: initial.theme,
    gains: initial.gains,
    customGains: initial.customGains,
});

export const hasCustomPreset = computed(() => eqState.customGains !== null);

export const applyEqDefaults = (
    enabled: boolean,
    preset: EqPresetKey,
    theme: EqTheme,
): void => {
    if (typeof window === "undefined") {
        return;
    }
    try {
        if (null !== window.localStorage.getItem(STORAGE_KEY)) {
            return;
        }
    } catch {
        // If storage is unavailable, apply the station defaults anyway.
    }
    eqState.enabled = enabled;
    eqState.preset = preset;
    eqState.theme = theme;
    eqState.gains = [...EQ_PRESETS[preset]];
};

watch(
    eqState,
    (value) => {
        if (typeof window === "undefined") {
            return;
        }
        try {
            window.localStorage.setItem(
                STORAGE_KEY,
                JSON.stringify({
                    enabled: value.enabled,
                    preset: value.preset,
                    theme: value.theme,
                    gains: value.gains,
                    customGains: value.customGains,
                }),
            );
        } catch {
            // Storage may be unavailable in private mode.
        }
    },
    { deep: true },
);

export const applyEqPreset = (key: EqPreset): void => {
    if (key === "custom") {
        if (eqState.customGains === null) {
            return;
        }
        eqState.enabled = true;
        eqState.preset = "custom";
        eqState.gains = [...eqState.customGains];
        return;
    }

    eqState.enabled = true;
    eqState.preset = key;
    eqState.gains = [...EQ_PRESETS[key]];
};

export const saveCustomEq = (): void => {
    eqState.customGains = eqState.gains.map((g) =>
        Math.max(-12, Math.min(12, Math.round(g))),
    );
    eqState.preset = "custom";
    eqState.enabled = true;
};

export const resetEq = (): void => {
    eqState.enabled = false;
    eqState.preset = "flat";
    eqState.gains = defaultGains();
};

export const setEqTheme = (theme: EqTheme): void => {
    eqState.theme = theme;
};

export const markEqCustom = (): void => {
    eqState.preset = "custom";
    eqState.enabled = true;
};

export function useEqualizer() {
    return {
        eqState,
        bands: EQ_BANDS,
        presets: EQ_PRESETS,
        hasCustomPreset,
        setEqTheme,
        applyEqPreset,
        saveCustomEq,
        resetEq,
        markEqCustom,
    };
}
