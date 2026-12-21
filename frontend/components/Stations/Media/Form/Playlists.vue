<template>
    <tab :label="$gettext('Playlists')">
        <div class="d-flex flex-column gap-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <input
                    v-model="search"
                    type="search"
                    class="form-control form-control-sm"
                    style="max-width: 300px;"
                    :placeholder="$gettext('Buscar playlist...')"
                >
                <span class="badge rounded-pill" style="background: var(--mc-primary-soft); color: var(--mc-primary);">
                    {{ selectedCount }} {{ $gettext('selecionada(s)') }}
                </span>
            </div>

            <div class="mcast-pl-pick-grid">
                <label
                    v-for="row in filteredPlaylists"
                    :key="row.id"
                    class="mcast-pl-pick-item"
                    :class="{ 'is-selected': isSelected(row.id) }"
                >
                    <input
                        type="checkbox"
                        class="form-check-input m-0 flex-shrink-0"
                        :checked="isSelected(row.id)"
                        @change="togglePlaylist(row.id)"
                    >
                    <span class="small fw-medium text-truncate">{{ row.name }}</span>
                </label>

                <div
                    v-if="filteredPlaylists.length === 0"
                    class="text-center small text-body-secondary py-3"
                    style="grid-column: 1 / -1;"
                >
                    {{ $gettext('Nenhuma playlist encontrada.') }}
                </div>
            </div>
        </div>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref } from "vue";
import Tab from "~/components/Common/Tab.vue";
import { useStationsMediaForm } from "~/components/Stations/Media/Form/form.ts";
import { MediaInitialPlaylist } from "~/components/Stations/Media.vue";

const props = defineProps<{
    playlists: MediaInitialPlaylist[];
}>();

const { form } = storeToRefs(useStationsMediaForm());
const search = ref("");

const filteredPlaylists = computed(() => {
    const q = search.value.trim().toLowerCase();
    if (!q) return props.playlists;
    return props.playlists.filter((p) => p.name.toLowerCase().includes(q));
});

const selectedCount = computed(() => (form.value.playlists ?? []).length);

const isSelected = (id: number): boolean => {
    return (form.value.playlists ?? []).some((v: any) => Number(v?.id ?? v) === Number(id));
};

const togglePlaylist = (id: number) => {
    const current = Array.isArray(form.value.playlists) ? [...form.value.playlists] : [];
    const idx = current.findIndex((v: any) => Number(v?.id ?? v) === Number(id));
    if (idx >= 0) {
        current.splice(idx, 1);
    } else {
        current.push(id as any);
    }
    form.value.playlists = current;
};
</script>

<style scoped>
.mcast-pl-pick-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
    max-height: 310px;
    overflow-y: auto;
    padding: 4px 2px;
}
.mcast-pl-pick-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 10px;
    border-radius: 9px;
    border: 1px solid var(--mc-border, rgba(148, 163, 184, 0.25));
    background: var(--mc-surface-alt, rgba(148, 163, 184, 0.04));
    cursor: pointer;
    transition: border-color 0.15s ease, background-color 0.15s ease;
    margin: 0;
}
.mcast-pl-pick-item:hover {
    border-color: var(--mc-primary);
}
.mcast-pl-pick-item.is-selected {
    border-color: var(--mc-primary);
    background: var(--mc-primary-soft);
}
@media (max-width: 575.98px) {
    .mcast-pl-pick-grid {
        grid-template-columns: 1fr;
    }
}
</style>
