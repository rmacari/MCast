<template>
    <form
        class="form vue-form d-flex flex-column gap-4"
        @submit.prevent="submit"
    >
        <div
            v-show="error != null"
            class="alert alert-danger"
        >
            {{ error }}
        </div>

        <loading :loading="isLoading">
            <section
                class="card"
                role="region"
            >
                <div class="card-body">
                    <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                        <h2 class="h6 fw-bold mb-1">
                            {{ $gettext('Mensagem de Estação Offline') }}
                        </h2>
                        <p class="small text-body-secondary mb-0">
                            {{ $gettext('Defina o texto exibido no player público quando a estação estiver fora do ar. A capa padrão e o fundo são enviados diretamente nos cards de imagem acima.') }}
                        </p>
                    </div>

                    <div class="row g-3">
                        <form-group-field
                            id="form_edit_offline_text"
                            class="col-12"
                            :field="r$.offline_text"
                            :label="$gettext('Station Offline Display Text')"
                            :description="$gettext('This will be shown on public player pages if the station is offline. Leave blank to default to a localized version of &quot;%{message}&quot;.', {message: $gettext('Station Offline')})"
                        />
                    </div>

                    <div class="d-flex justify-content-end mt-4">
                        <button
                            class="btn btn-primary fw-semibold px-4"
                            type="submit"
                        >
                            {{ $gettext('Save Changes') }}
                        </button>
                    </div>
                </div>
            </section>

            <section
                class="card mt-4"
                role="region"
            >
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                        <div>
                            <span class="fw-bold small">{{ $gettext('Personalização Avançada (CSS & JavaScript)') }}</span>
                            <span
                                class="badge ms-2"
                                style="background: var(--mc-primary-soft); color: var(--mc-primary); font-size: 0.68rem;"
                            >
                                {{ $gettext('Opcional') }}
                            </span>
                            <p class="small text-body-secondary mb-0 mt-1">
                                {{ $gettext('Para desenvolvedores que desejam aplicar estilos CSS ou scripts personalizados no player público.') }}
                            </p>
                        </div>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            @click="showAdvanced = !showAdvanced"
                        >
                            {{ showAdvanced ? $gettext('Ocultar editores ▴') : $gettext('Mostrar editores ▾') }}
                        </button>
                    </div>

                    <div
                        v-if="showAdvanced"
                        class="row g-3 mt-3 pt-3 border-top"
                        style="border-color: var(--mc-border) !important;"
                    >
                        <form-group-field
                            id="edit_form_public_custom_css"
                            class="col-md-6"
                            :field="r$.public_custom_css"
                            :label="$gettext('Custom CSS for Public Pages')"
                            :description="$gettext('This CSS will be applied to the station public pages.')"
                        >
                            <template #default="{id, model}">
                                <codemirror-textarea
                                    :id="id"
                                    v-model="model.$model"
                                    mode="css"
                                />
                            </template>
                        </form-group-field>

                        <form-group-field
                            id="edit_form_public_custom_js"
                            class="col-md-6"
                            :field="r$.public_custom_js"
                            :label="$gettext('Custom JS for Public Pages')"
                            :description="$gettext('This javascript code will be applied to the station public pages.')"
                        >
                            <template #default="{id, model}">
                                <codemirror-textarea
                                    :id="id"
                                    v-model="model.$model"
                                    mode="javascript"
                                />
                            </template>
                        </form-group-field>

                        <div class="col-12 d-flex justify-content-end">
                            <button
                                class="btn btn-primary fw-semibold px-4"
                                type="submit"
                            >
                                {{ $gettext('Save Changes') }}
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </loading>
    </form>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import CodemirrorTextarea from "~/components/Common/CodemirrorTextarea.vue";
import Loading from "~/components/Common/Loading.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { StationBrandingConfiguration } from "~/entities/ApiInterfaces.ts";
import mergeExisting from "~/functions/mergeExisting";
import { useResettableRef } from "~/functions/useResettableRef.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";
import { useAppRegle } from "~/vendor/regle.ts";

const props = defineProps<{
    profileEditUrl: string;
}>();

const isLoading = ref(true);
const error = ref(null);
const showAdvanced = ref(false);

type Row = Required<StationBrandingConfiguration>;

const { record: form, reset: resetForm } = useResettableRef<Row>({
    default_album_art_url: "",
    public_custom_css: "",
    public_custom_js: "",
    offline_text: "",
});

const { r$ } = useAppRegle(
    form,
    {
        default_album_art_url: {},
        public_custom_css: {},
        public_custom_js: {},
        offline_text: {},
    },
    {},
);

const { $gettext } = useTranslate();
const { axios } = useAxios();

const populateForm = (data: typeof form.value) => {
    form.value = mergeExisting(form.value, data);
};

const relist = async () => {
    resetForm();
    r$.$reset();

    isLoading.value = true;

    const { data } = await axios.get(props.profileEditUrl);

    populateForm(data.branding_config);
    isLoading.value = false;
};

onMounted(relist);

const { notifySuccess } = useNotify();

const submit = async () => {
    const { valid } = await r$.$validate();
    if (!valid) {
        return;
    }

    await axios({
        method: "PUT",
        url: props.profileEditUrl,
        data: {
            branding_config: form.value,
        },
    });

    notifySuccess();
    await relist();
};
</script>
