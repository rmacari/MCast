import { defineStore } from "pinia";
import { ComputedRef, computed, onMounted, ref } from "vue";
import useOptionalStorage from "~/functions/useOptionalStorage.ts";

export type Theme = "light" | "dark";
export type MCastTheme = "studio-dark" | "broadcast-light" | "midnight-neon";

export const MCAST_THEMES: Array<{
    id: MCastTheme;
    label: string;
    bsMode: Theme;
    swatch: string;
}> = [
    { id: "broadcast-light", label: "Broadcast Light", bsMode: "light", swatch: "#F8FAFC" },
    { id: "studio-dark", label: "Studio Dark", bsMode: "dark", swatch: "#FF5A1F" },
    { id: "midnight-neon", label: "Midnight Neon", bsMode: "dark", swatch: "#06B6D4" },
];

export const useTheme = defineStore("global-theme", () => {
    const page: HTMLElement = document.documentElement;
    const currentTheme = ref<Theme | null>(null);
    const storedTheme = useOptionalStorage<Theme | null>("theme", null);
    const storedMCastTheme = useOptionalStorage<MCastTheme | null>(
        "mcast_theme",
        null,
    );
    const currentMCastTheme = ref<MCastTheme>("studio-dark");

    const applyMCastTheme = (preset: MCastTheme): void => {
        const meta =
            MCAST_THEMES.find((t) => t.id === preset) ?? MCAST_THEMES[0];
        page.setAttribute("data-mcast-theme", meta.id);
        page.setAttribute("data-bs-theme", meta.bsMode);
        currentMCastTheme.value = meta.id;
        currentTheme.value = meta.bsMode;
        storedMCastTheme.value = meta.id;
        storedTheme.value = meta.bsMode;
    };

    onMounted((): void => {
        if (storedMCastTheme.value) {
            applyMCastTheme(storedMCastTheme.value);
            return;
        }
        const initialBs =
            storedTheme.value ??
            (page.getAttribute("data-bs-theme") as Theme | null) ??
            "dark";
        applyMCastTheme(
            initialBs === "light" ? "broadcast-light" : "studio-dark",
        );
    });

    const setTheme = (newTheme: Theme): void => {
        applyMCastTheme(
            newTheme === "light" ? "broadcast-light" : "studio-dark",
        );
    };

    const setMCastTheme = (preset: MCastTheme): void => {
        applyMCastTheme(preset);
    };

    const toggleTheme = (): void => {
        const idx = MCAST_THEMES.findIndex(
            (t) => t.id === currentMCastTheme.value,
        );
        const next = MCAST_THEMES[(idx + 1) % MCAST_THEMES.length];
        applyMCastTheme(next.id);
    };

    const isDark: ComputedRef<boolean> = computed(
        (): boolean => currentTheme.value === "dark",
    );

    const isLight: ComputedRef<boolean> = computed(
        (): boolean => currentTheme.value === "light",
    );

    return {
        currentTheme,
        currentMCastTheme,
        isDark,
        isLight,
        setTheme,
        setMCastTheme,
        toggleTheme,
    };
});
