<template>
    <div
        v-if="visible"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.65); z-index: 1090;"
        @click.self="close"
    >
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <h6 class="modal-title fw-bold mb-0">📂 {{ title || $gettext('Selecionar Playlist') }}</h6>
                    <button type="button" class="btn-close btn-sm" @click="close" />
                </div>

                <div class="p-3 border-bottom d-flex flex-column gap-2" style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;">
                    <input
                        v-model="search"
                        type="search"
                        class="form-control form-control-sm"
                        :placeholder="$gettext('Buscar playlist pelo nome...')"
                    >
                    <div class="d-flex flex-wrap gap-1">
                        <button
                            v-for="cat in catOptions"
                            :key="cat.key"
                            type="button"
                            class="btn btn-sm rounded-pill py-0 px-2"
                            style="font-size: 0.74rem;"
                            :class="activeCat === cat.key ? 'btn-dark' : 'btn-outline-secondary'"
                            @click="activeCat = cat.key"
                        >
                            {{ cat.label }}
                        </button>
                    </div>
                </div>

                <div class="modal-body p-0" style="max-height: 50vh;">
                    <div v-if="filtered.length === 0" class="p-4 text-center small text-body-secondary">
                        {{ $gettext('Nenhuma playlist encontrada neste filtro.') }}
                    </div>
                    <div v-else class="list-group list-group-flush">
                        <button
                            v-for="p in filtered"
                            :key="p.id"
                            type="button"
                            class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-2 px-3"
                            style="background: transparent; color: var(--mc-text); border-color: var(--mc-border);"
                            @click="choose(p)"
                        >
                            <div class="text-truncate">
                                <div class="fw-semibold small text-truncate">{{ p.name }}</div>
                                <div class="text-body-secondary" style="font-size: 0.72rem;">
                                    {{ p.num_songs ?? 0 }} {{ $gettext('faixas') }}
                                </div>
                            </div>
                            <span class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary">
                                {{ catLabel(p) }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useTranslate } from "~/vendor/gettext.ts";

const props = defineProps<{
    playlists: any[];
}>();

const { $gettext } = useTranslate();

const visible = ref(false);
const title = ref("");
const search = ref("");
const activeCat = ref<"all" | "music" | "program" | "jingle" | "commercial">("all");
let resolver: ((pl: any | null) => void) | null = null;

const catOptions = [
    { key: "all" as const, label: $gettext("Todas") },
    { key: "music" as const, label: "🎵 " + $gettext("Músicas") },
    { key: "program" as const, label: "🎙️ " + $gettext("Programas") },
    { key: "jingle" as const, label: "✨ " + $gettext("Vinhetas") },
    { key: "commercial" as const, label: "📢 " + $gettext("Comerciais") },
];

const getCat = (p: any): string =>
    p?.category || (p?.is_jingle ? "jingle" : "music");

const catLabel = (p: any): string => {
    const c = getCat(p);
    if (c === "program") return $gettext("Programa");
    if (c === "jingle") return $gettext("Vinheta");
    if (c === "commercial") return $gettext("Comercial");
    return $gettext("Músicas");
};

const filtered = computed(() => {
    const q = search.value.trim().toLowerCase();
    return (props.playlists ?? [])
        .filter((p) => p.source === "songs")
        .filter((p) => (activeCat.value === "all" ? true : getCat(p) === activeCat.value))
        .filter((p) => (!q ? true : String(p.name ?? "").toLowerCase().includes(q)));
});

const open = (
    modalTitle: string,
    defaultCat: "all" | "music" | "program" | "jingle" | "commercial" = "all",
): Promise<any | null> => {
    title.value = modalTitle;
    activeCat.value = defaultCat;
    search.value = "";
    visible.value = true;
    return new Promise((resolve) => {
        resolver = resolve;
    });
};

const choose = (pl: any) => {
    visible.value = false;
    resolver?.(pl);
    resolver = null;
};

const close = () => {
    visible.value = false;
    resolver?.(null);
    resolver = null;
};

defineExpose({ open, close });
</script>
