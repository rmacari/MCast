<template>
    <dashboard-no-sidebar>
        <div class="mcast-account-wrap mx-auto" style="max-width: 1080px;">
            <div class="mb-3">
                <h2 class="h4 fw-bold mb-1">
                    {{ $gettext('My Account') }}
                </h2>
                <p class="text-muted small mb-0">
                    {{ $gettext('Gerencie seus dados de perfil, segurança da conta e chaves de acesso à API.') }}
                </p>
            </div>

            <section
                class="card shadow-sm mb-4 border"
                role="region"
                :aria-label="$gettext('Account Details')"
            >
                <user-info-panel>
                    <button
                        type="button"
                        class="btn btn-primary btn-sm px-3"
                        @click="doEditProfile"
                    >
                        <icon-ic-edit/>
                        <span>
                            {{ $gettext('Edit Profile') }}
                        </span>
                    </button>
                </user-info-panel>
            </section>

            <div class="row g-4">
                <div class="col-12 col-lg-6">
                    <security-panel/>
                </div>
                <div class="col-12 col-lg-6">
                    <api-keys-panel/>
                </div>
            </div>
        </div>

        <account-edit-modal
            ref="$editModal"
            :supported-locales="supportedLocales"
            @reload="onProfileEdited"
        />
    </dashboard-no-sidebar>
</template>

<script setup lang="ts">
import { useTemplateRef } from "vue";
import ApiKeysPanel from "~/components/Account/ApiKeysPanel.vue";
import AccountEditModal from "~/components/Account/EditModal.vue";
import SecurityPanel from "~/components/Account/SecurityPanel.vue";
import UserInfoPanel from "~/components/Account/UserInfoPanel.vue";
import DashboardNoSidebar from "~/components/Layout/DashboardNoSidebar.vue";
import { useAzuraCastDashboardGlobals } from "~/vendor/azuracast.ts";
import IconIcEdit from "~icons/ic/baseline-edit";

const { supportedLocales } = useAzuraCastDashboardGlobals();

const $editModal = useTemplateRef("$editModal");

const doEditProfile = () => {
    $editModal.value?.open();
};

const onProfileEdited = () => {
    location.reload();
};
</script>
