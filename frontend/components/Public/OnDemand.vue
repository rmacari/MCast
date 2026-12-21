<template>
    <full-height-card class="mcast-ondemand-page">
        <template #header>
            <div class="mcast-ondemand-header d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="flex-shrink-0">
                    <h2 class="card-title mcast-ondemand-title mb-0 py-1">
                        <template v-if="stationName">
                            {{ stationName }}
                        </template>
                        <template v-else>
                            {{ $gettext('On-Demand Media') }}
                        </template>
                    </h2>
                </div>
                <div class="flex-fill text-end mcast-ondemand-player">
                    <inline-player ref="player" />
                </div>
            </div>
        </template>

        <template #default>
            <data-table
                id="public_on_demand"
                paginated
                select-fields
                :fields="fields"
                :provider="listItemProvider"
            >
                <template #cell(download_url)="row">
                    <div class="d-inline-flex align-items-center gap-2">
                        <play-button
                            class="btn-lg mcast-ondemand-action"
                            :stream="{
                                title: row.item.media.text,
                                url: row.item.download_url,
                            }"
                        />
                        <template v-if="showDownloadButton">
                            <a
                                class="name btn btn-lg p-0 mcast-ondemand-action"
                                :href="row.item.download_url"
                                target="_blank"
                                :title="$gettext('Download')"
                            >
                                <icon-ic-cloud-download/>
                            </a>
                        </template>
                    </div>
                </template>
                <template #cell(art)="row">
                    <album-art :src="row.item.media.art" />
                </template>
            </data-table>
        </template>
    </full-height-card>
</template>

<script setup lang="ts">
import AlbumArt from "~/components/Common/AlbumArt.vue";
import PlayButton from "~/components/Common/Audio/PlayButton.vue";
import DataTable, { DataTableField } from "~/components/Common/DataTable.vue";
import InlinePlayer from "~/components/InlinePlayer.vue";
import FullHeightCard from "~/components/Public/FullHeightCard.vue";
import { QueryKeys } from "~/entities/Queries.ts";
import { useApiItemProvider } from "~/functions/dataTable/useApiItemProvider.ts";
import { useTranslate } from "~/vendor/gettext";
import IconIcCloudDownload from "~icons/ic/baseline-cloud-download";

interface OnDemandCustomField {
    display_key: string;
    key: string;
    label: string;
}

const props = withDefaults(
    defineProps<{
        listUrl: string;
        stationName: string;
        customFields?: OnDemandCustomField[];
        showDownloadButton?: boolean;
    }>(),
    {
        customFields: () => [],
        showDownloadButton: false,
    },
);

const { $gettext } = useTranslate();

const fields: DataTableField[] = [
    { key: "download_url", label: " ", class: "shrink" },
    { key: "art", label: $gettext("Art"), class: "shrink" },
    {
        key: "title",
        label: $gettext("Title"),
        sortable: true,
        selectable: true,
        formatter: (_value, _key, item) => item.media.title,
    },
    {
        key: "artist",
        label: $gettext("Artist"),
        sortable: true,
        selectable: true,
        formatter: (_value, _key, item) => item.media.artist,
    },
    {
        key: "album",
        label: $gettext("Album"),
        sortable: true,
        selectable: true,
        visible: false,
        formatter: (_value, _key, item) => item.media.album,
    },
];

for (const field of props.customFields.slice()) {
    fields.push({
        key: field.display_key,
        label: field.label,
        sortable: true,
        selectable: true,
        visible: false,
        formatter: (_value, _key, item) => item.media.custom_fields[field.key],
    });
}

const listItemProvider = useApiItemProvider(props.listUrl, [
    QueryKeys.PublicOnDemand,
]);
</script>

<style scoped>
.mcast-ondemand-page :deep(.card) {
    background-color: var(--bs-body-bg, #ffffff);
    color: var(--bs-body-color, #0f172a);
    border: 1px solid var(--bs-border-color, #e2e8f0);
    box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
}

.mcast-ondemand-page :deep(.card-header) {
    background-color: var(--bs-tertiary-bg, #f8fafc);
    color: var(--bs-emphasis-color, #0f172a);
    border-bottom: 1px solid var(--bs-border-color, #e2e8f0);
}

.mcast-ondemand-title {
    color: var(--bs-emphasis-color, #0f172a);
    font-weight: 700;
    letter-spacing: -0.01em;
}

.mcast-ondemand-page :deep(.table) {
    color: var(--bs-body-color, #0f172a);
    --bs-table-color: var(--bs-body-color, #0f172a);
    --bs-table-bg: transparent;
    --bs-table-hover-bg: rgba(249, 115, 22, 0.06);
    --bs-table-border-color: var(--bs-border-color, #e2e8f0);
}

.mcast-ondemand-page :deep(.table thead th) {
    color: var(--bs-secondary-color, #475569);
    background-color: var(--bs-tertiary-bg, #f8fafc);
    font-weight: 600;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    border-bottom: 1px solid var(--bs-border-color, #e2e8f0);
}

.mcast-ondemand-page :deep(.table tbody td) {
    color: var(--bs-body-color, #0f172a);
    vertical-align: middle;
}

.mcast-ondemand-action,
.mcast-ondemand-page :deep(.mcast-ondemand-action) {
    color: #ea580c;
    transition: color 0.15s ease, transform 0.15s ease;
}

.mcast-ondemand-action:hover,
.mcast-ondemand-page :deep(.mcast-ondemand-action:hover) {
    color: #c2410c;
    transform: scale(1.06);
}

.mcast-ondemand-page :deep(.form-control),
.mcast-ondemand-page :deep(.form-select) {
    color: var(--bs-body-color, #0f172a);
    background-color: var(--bs-body-bg, #ffffff);
    border-color: var(--bs-border-color, #cbd5e1);
}

.mcast-ondemand-page :deep(.page-link) {
    color: var(--bs-body-color, #0f172a);
    background-color: var(--bs-body-bg, #ffffff);
    border-color: var(--bs-border-color, #cbd5e1);
}

.mcast-ondemand-page :deep(.page-item.active .page-link) {
    background-color: #f97316;
    border-color: #f97316;
    color: #ffffff;
}

@media (max-width: 767.98px) {
    .mcast-ondemand-header {
        flex-direction: column;
        align-items: stretch !important;
    }

    .mcast-ondemand-player {
        text-align: left !important;
    }
}
</style>
