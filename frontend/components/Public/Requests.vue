<template>
    <div class="container-fluid">
        <requests-data-table v-bind="props" />
    </div>
</template>

<script setup lang="ts">
import RequestsDataTable from "~/components/Public/Requests/RequestsDataTable.vue";

export interface RequestsProps {
    requestListUri: string;
    showAlbumArt?: boolean;
    customFields?: Array<any>;
    requestsLayout?: "sheet" | "minimal";
    desktopRequestsLayout?: "grid" | "az";
}

defineOptions({
    inheritAttrs: false,
});

const props = withDefaults(defineProps<RequestsProps>(), {
    showAlbumArt: true,
    customFields: () => [],
    requestsLayout: "sheet",
    desktopRequestsLayout: "grid",
});
</script>
