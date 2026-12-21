<template>
    <section
        class="card shadow-sm border h-100"
        role="region"
        aria-labelledby="hdr_security"
    >
        <div class="card-header bg-transparent d-flex align-items-center justify-content-between py-3">
            <h3
                id="hdr_security"
                class="h6 fw-bold m-0"
            >
                {{ $gettext('Security') }}
            </h3>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                @click="doChangePassword"
            >
                <icon-ic-vpn-key/>
                <span>{{ $gettext('Change Password') }}</span>
            </button>
        </div>

        <loading :loading="securityLoading">
            <div
                v-if="security"
                class="card-body border-bottom py-3"
            >
                <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                    <h5 class="h6 fw-semibold m-0">
                        {{ $gettext('Two-Factor Authentication') }}
                    </h5>
                    <enabled-badge :enabled="security.two_factor_enabled"/>
                </div>

                <p class="small text-muted mb-3">
                    {{
                        $gettext('Two-factor authentication improves the security of your account by requiring a second one-time access code in addition to your password when you log in.')
                    }}
                </p>

                <button
                    v-if="security.two_factor_enabled"
                    type="button"
                    class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1"
                    @click="disableTwoFactor"
                >
                    <icon-ic-lock-open/>
                    <span>{{ $gettext('Disable Two-Factor') }}</span>
                </button>
                <button
                    v-else
                    type="button"
                    class="btn btn-sm btn-success d-inline-flex align-items-center gap-1"
                    @click="enableTwoFactor"
                >
                    <icon-ic-lock/>
                    <span>{{ $gettext('Enable Two-Factor') }}</span>
                </button>
            </div>
        </loading>

        <div class="card-body py-3">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                <h5 class="h6 fw-semibold m-0">
                    {{ $gettext('Passkey Authentication') }}
                </h5>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1"
                    @click="doAddPasskey"
                >
                    <icon-ic-add/>
                    <span>{{ $gettext('Add New Passkey') }}</span>
                </button>
            </div>

            <p class="small text-muted mb-0">
                {{
                    $gettext('Using a passkey (like Windows Hello, YubiKey, or your smartphone) allows you to securely log in without needing to enter your password or two-factor code.')
                }}
            </p>
        </div>

        <data-table
            id="account_passkeys"
            :show-toolbar="false"
            :fields="passkeyFields"
            :provider="passkeysItemProvider"
        >
            <template #cell(actions)="row">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-danger"
                    @click="deletePasskey(row.item.links.self)"
                >
                    {{ $gettext('Delete') }}
                </button>
            </template>
        </data-table>
    </section>

    <account-change-password-modal ref="$changePasswordModal" />

    <account-two-factor-modal
        ref="$twoFactorModal"
        :two-factor-url="twoFactorUrl"
        @relist="() => reloadSecurity()"
    />

    <passkey-modal
        ref="$passkeyModal"
        @relist="() => reloadPasskeys()"
    />
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { useTemplateRef } from "vue";
import AccountChangePasswordModal from "~/components/Account/ChangePasswordModal.vue";
import PasskeyModal from "~/components/Account/PasskeyModal.vue";
import AccountTwoFactorModal from "~/components/Account/TwoFactorModal.vue";
import EnabledBadge from "~/components/Common/Badges/EnabledBadge.vue";
import DataTable, { DataTableField } from "~/components/Common/DataTable.vue";
import Loading from "~/components/Common/Loading.vue";
import { ApiAccountTwoFactorStatus } from "~/entities/ApiInterfaces.ts";
import { QueryKeys } from "~/entities/Queries.ts";
import { useApiItemProvider } from "~/functions/dataTable/useApiItemProvider.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import useConfirmAndDelete from "~/functions/useConfirmAndDelete.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";
import IconIcAdd from "~icons/ic/baseline-add";
import IconIcLock from "~icons/ic/baseline-lock";
import IconIcLockOpen from "~icons/ic/baseline-lock-open";
import IconIcVpnKey from "~icons/ic/baseline-vpn-key";

const { axios } = useAxios();

const { getApiUrl } = useApiRouter();
const twoFactorUrl = getApiUrl("/frontend/account/two-factor");

const {
    data: security,
    isLoading: securityLoading,
    refetch,
} = useQuery<ApiAccountTwoFactorStatus>({
    queryKey: [QueryKeys.AccountIndex, "two-factor"],
    queryFn: async ({ signal }) => {
        const { data } = await axios.get<ApiAccountTwoFactorStatus>(
            twoFactorUrl.value,
            { signal },
        );
        return data;
    },
    placeholderData: () => ({
        two_factor_enabled: false,
    }),
});

const reloadSecurity = () => {
    void refetch();
};

const $changePasswordModal = useTemplateRef("$changePasswordModal");

const doChangePassword = () => {
    $changePasswordModal.value?.open();
};

const $twoFactorModal = useTemplateRef("$twoFactorModal");

const enableTwoFactor = () => {
    $twoFactorModal.value?.open();
};

const { $gettext } = useTranslate();

const { doDelete: doDisableTwoFactor } = useConfirmAndDelete(
    $gettext("Disable two-factor authentication?"),
    () => {
        void reloadSecurity();
    },
);
const disableTwoFactor = () => doDisableTwoFactor(twoFactorUrl.value);

const passkeysApiUrl = getApiUrl("/frontend/account/passkeys");

const passkeyFields: DataTableField[] = [
    {
        key: "name",
        isRowHeader: true,
        label: $gettext("Passkey Nickname"),
        sortable: false,
    },
    {
        key: "actions",
        label: $gettext("Actions"),
        sortable: false,
        class: "shrink",
    },
];

const passkeysItemProvider = useApiItemProvider(passkeysApiUrl, [
    QueryKeys.AccountPasskeys,
]);

const reloadPasskeys = () => {
    void passkeysItemProvider.refresh();
};

const { doDelete: deletePasskey } = useConfirmAndDelete(
    $gettext("Delete Passkey?"),
    () => reloadPasskeys(),
);

const $passkeyModal = useTemplateRef("$passkeyModal");

const doAddPasskey = () => {
    $passkeyModal.value?.create();
};
</script>
