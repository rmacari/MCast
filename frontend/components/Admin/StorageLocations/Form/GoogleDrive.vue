<template>
    <tab
        :label="$gettext('Remoto: Google Drive')"
        :item-header-class="tabClass"
    >
        <div class="row g-3">
            <div class="col-md-12">
                <h6 class="fw-bold mb-2">{{ $gettext('Instruções de configuração do Google Drive') }}</h6>
                <ol class="small text-body-secondary mb-0 ps-3">
                    <li>
                        {{ $gettext('No Google Cloud Console, ative a Google Drive API e crie um Client ID OAuth 2.0 (tipo Aplicativo da Web).') }}
                    </li>
                    <li>
                        {{ $gettext('Adicione https://developers.google.com/oauthplayground como URI de redirecionamento autorizado e gere o Refresh Token usando o escopo https://www.googleapis.com/auth/drive.') }}
                    </li>
                    <li>
                        {{ $gettext('Opcional: para restringir a uma pasta específica do Drive, copie o ID da pasta da URL (ex.: drive.google.com/drive/folders/ID_AQUI).') }}
                    </li>
                </ol>
            </div>

            <form-group-field
                id="form_edit_gdriveClientId"
                class="col-md-6"
                :field="r$.gdriveClientId"
                :label="$gettext('Client ID (OAuth2)')"
            />

            <form-group-field
                id="form_edit_gdriveClientSecret"
                class="col-md-6"
                :field="r$.gdriveClientSecret"
                :label="$gettext('Client Secret (OAuth2)')"
            />

            <form-group-field
                id="form_edit_gdriveRefreshToken"
                class="col-md-12"
                :field="r$.gdriveRefreshToken"
                :label="$gettext('Refresh Token')"
            />

            <form-group-field
                id="form_edit_gdriveFolderId"
                class="col-md-12"
                :field="r$.gdriveFolderId"
                :label="$gettext('ID da Pasta Raiz (opcional)')"
                :description="$gettext('Deixe em branco para usar a raiz do Meu Drive, ou informe o ID de uma pasta específica (incluindo Drives Compartilhados).')"
            />
        </div>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed } from "vue";
import { useAdminStorageLocationsForm } from "~/components/Admin/StorageLocations/Form/form.ts";
import Tab from "~/components/Common/Tab.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";

const formStore = useAdminStorageLocationsForm();
const { r$ } = storeToRefs(formStore);

const tabClass = useFormTabClass(computed(() => r$.value.$groups.gdriveTab));
</script>
