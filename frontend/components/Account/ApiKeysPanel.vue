<template>
    <section
        class="card shadow-sm border h-100"
        role="region"
        aria-labelledby="hdr_api_keys"
    >
        <div class="card-header bg-transparent d-flex align-items-center justify-content-between py-3">
            <h3
                id="hdr_api_keys"
                class="h6 fw-bold m-0"
            >
                {{ $gettext('API Keys') }}
            </h3>
            <button
                type="button"
                class="btn btn-sm btn-primary d-inline-flex align-items-center gap-1"
                @click="createApiKey"
            >
                <icon-ic-add/>
                <span>{{ $gettext('Add API Key') }}</span>
            </button>
        </div>

        <div class="card-body py-3 border-bottom">
            <p class="small text-muted mb-0">
                {{
                    $gettext('Use API keys to authenticate with the MCast API using the same permissions as your user account.')
                }}
                <a
                    href="/api"
                    class="fw-semibold text-decoration-none ms-1"
                    target="_blank"
                >
                    {{ $gettext('API Documentation') }} ↗
                </a>
            </p>
        </div>

        <data-table
            id="account_api_keys"
            :show-toolbar="false"
            :fields="apiKeyFields"
            :provider="apiKeyItemProvider"
        >
            <template #cell(actions)="{ item }">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger"
                    @click="deleteApiKey(item.links.self)"
                >
                    {{ $gettext('Delete') }}
                </button>
            </template>
        </data-table>
    </section>

    <account-api-key-modal
        ref="$apiKeyModal"
        :create-url="apiKeysApiUrl"
        @relist="() => refreshApiKeys()"
    />
</template>

<script setup lang="ts">
import { useTemplateRef } from "vue";
import AccountApiKeyModal from "~/components/Account/ApiKeyModal.vue";
import DataTable, { DataTableField } from "~/components/Common/DataTable.vue";
import { ApiKey, HasLinks } from "~/entities/ApiInterfaces.ts";
import { QueryKeys } from "~/entities/Queries.ts";
import { useApiItemProvider } from "~/functions/dataTable/useApiItemProvider.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useConfirmAndDelete from "~/functions/useConfirmAndDelete.ts";
import { useTranslate } from "~/vendor/gettext.ts";
import IconIcAdd from "~icons/ic/baseline-add";

const { getApiUrl } = useApiRouter();
const apiKeysApiUrl = getApiUrl("/frontend/account/api-keys");

const { $gettext } = useTranslate();

type Row = Required<ApiKey & HasLinks>;

const apiKeyFields: DataTableField<Row>[] = [
    {
        key: "comment",
        isRowHeader: true,
        label: $gettext("API Key Description/Comments"),
        sortable: false,
    },
    {
        key: "actions",
        label: $gettext("Actions"),
        sortable: false,
        class: "shrink",
    },
];

const apiKeyItemProvider = useApiItemProvider<Row>(apiKeysApiUrl, [
    QueryKeys.AdminApiKeys,
]);

const refreshApiKeys = () => {
    void apiKeyItemProvider.refresh();
};

const $apiKeyModal = useTemplateRef("$apiKeyModal");

const createApiKey = () => {
    $apiKeyModal.value?.create();
};

const { doDelete: deleteApiKey } = useConfirmAndDelete(
    $gettext("Delete API Key?"),
    () => refreshApiKeys(),
);
</script>
