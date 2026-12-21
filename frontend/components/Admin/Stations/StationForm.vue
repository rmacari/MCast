<template>
    <loading :loading="isLoading">
        <div
            v-show="error != null"
            class="alert alert-danger"
        >
            {{ error }}
        </div>

        <form
            class="form vue-form"
            @submit.prevent="submit"
        >
            <station-wizard
                v-if="!isEditMode && useWizardMode"
                :is-valid="isValid"
                @switch-to-technical="useWizardMode = false"
            >
                <template #submitButtonText>
                    <slot name="submitButtonText">
                        {{ $gettext('Create Station') }}
                    </slot>
                </template>
            </station-wizard>

            <template v-else>
                <div v-if="!isEditMode" class="d-flex justify-content-end mb-2">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-primary"
                        @click="useWizardMode = true"
                    >
                        {{ $gettext('Back to Guided Wizard') }}
                    </button>
                </div>

                <div v-if="isEditMode && !isModal" class="d-flex justify-content-end mb-3">
                    <button
                        type="submit"
                        class="btn btn-sm fw-semibold px-3"
                        :class="(!isValid) ? 'btn-danger' : 'btn-primary'"
                    >
                        <slot name="submitButtonText">
                            {{ $gettext('Save Changes') }}
                        </slot>
                    </button>
                </div>

                <tabs v-if="!publicPageOnly" ref="$tabs" content-class="mt-3" class="mcast-station-tabs">
                    <admin-stations-profile-form
                        :timezones="timezones"
                    />

                    <admin-stations-frontend-form
                        v-if="showBroadcastingTabs"
                        :is-rsas-installed="isRsasInstalled"
                        :is-shoutcast-installed="isShoutcastInstalled"
                        :countries="countries"
                    />

                    <admin-stations-backend-form
                        v-if="showBroadcastingTabs"
                        :is-stereo-tool-installed="isStereoToolInstalled"
                    />

                    <admin-stations-hls-form
                        v-if="showBroadcastingTabs"
                    />

                    <admin-stations-requests-form/>

                    <tab
                        id="hour_signal"
                        :label="$gettext('Hora certa')"
                    >
                        <form-fieldset>
                            <template #label>
                                {{ $gettext('Sinal de hora da estação') }}
                            </template>
                            <template #description>
                                {{ $gettext('Função da estação, independente dos locutores IA. O sinal continua tocando mesmo se a IA estiver desligada ou com configuração inválida.') }}
                            </template>

                            <div class="row g-3">
                                <form-group-checkbox
                                    id="edit_form_hour_signal_enabled"
                                    class="col-md-12"
                                    :field="r$.backend_config.hour_signal_enabled"
                                    :label="$gettext('Ativar sinal horário (bipe ou áudio próprio)')"
                                />

                                <form-group-field
                                    v-if="form.backend_config.hour_signal_enabled"
                                    id="edit_form_hour_signal_media_path"
                                    class="col-md-7"
                                    :field="r$.backend_config.hour_signal_media_path"
                                    :label="$gettext('Áudio do sinal')"
                                    :description="$gettext('Deixe vazio para usar o bipe embutido (hora-certa.wav).')"
                                    :input-attrs="{ maxlength: '500', placeholder: 'Vinhetas/hora-certa.mp3' }"
                                />

                                <div v-if="form.backend_config.hour_signal_enabled" class="col-md-7">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary"
                                        @click="openHourSignalPicker"
                                    >
                                        {{ $gettext('Escolher áudio da biblioteca ou enviar novo') }}
                                    </button>
                                </div>

                                <form-group-field
                                    v-if="form.backend_config.hour_signal_enabled"
                                    id="edit_form_hour_signal_volume_db"
                                    class="col-md-5"
                                    :field="r$.backend_config.hour_signal_volume_db"
                                    input-type="number"
                                    :input-attrs="{ min: '-24', max: '6', step: '1' }"
                                    :label="$gettext('Volume (dB)')"
                                />

                                <form-group-field
                                    v-if="form.backend_config.hour_signal_enabled"
                                    id="edit_form_hour_signal_start_time"
                                    class="col-md-6"
                                    :field="r$.backend_config.hour_signal_start_time"
                                    input-type="time"
                                    :label="$gettext('Início da janela')"
                                />

                                <form-group-field
                                    v-if="form.backend_config.hour_signal_enabled"
                                    id="edit_form_hour_signal_end_time"
                                    class="col-md-6"
                                    :field="r$.backend_config.hour_signal_end_time"
                                    input-type="time"
                                    :label="$gettext('Fim da janela')"
                                />
                            </div>
                        </form-fieldset>
                    </tab>

                    <hour-signal-media-picker
                        ref="$hourSignalPicker"
                        @selected="onHourSignalSelected"
                    />

                    <admin-stations-public-chat-form/>

                    <admin-stations-streamers-form
                        v-if="showBroadcastingTabs"
                    />

                    <admin-stations-admin-form
                        v-if="showAdminTab"
                        :is-edit-mode="isEditMode"
                    />
                </tabs>

                <tabs v-else ref="$tabs" content-class="mt-3" class="mcast-station-tabs">
                    <admin-stations-public-page-form/>
                </tabs>

                <slot name="submitButton">
                    <div class="buttons mt-3">
                        <button
                            type="submit"
                            class="btn btn-lg"
                            :class="(!isValid) ? 'btn-danger' : 'btn-primary'"
                        >
                            <slot name="submitButtonText">
                                {{ $gettext('Save Changes') }}
                            </slot>
                        </button>
                    </div>
                </slot>
            </template>
        </form>
    </loading>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from "vue";
import { useRoute } from "vue-router";
import AdminStationsAdminForm from "~/components/Admin/Stations/Form/AdminForm.vue";
import AdminStationsBackendForm from "~/components/Admin/Stations/Form/BackendForm.vue";
import AdminStationsFrontendForm from "~/components/Admin/Stations/Form/FrontendForm.vue";
import { useAdminStationsForm } from "~/components/Admin/Stations/Form/form.ts";
import AdminStationsHlsForm from "~/components/Admin/Stations/Form/HlsForm.vue";
import HourSignalMediaPicker from "~/components/Admin/Stations/Form/HourSignalMediaPicker.vue";
import AdminStationsProfileForm from "~/components/Admin/Stations/Form/ProfileForm.vue";
import AdminStationsPublicPageForm from "~/components/Admin/Stations/Form/PublicPageForm.vue";
import AdminStationsPublicChatForm from "~/components/Admin/Stations/Form/PublicChatForm.vue";
import AdminStationsRequestsForm from "~/components/Admin/Stations/Form/RequestsForm.vue";
import AdminStationsStreamersForm from "~/components/Admin/Stations/Form/StreamersForm.vue";
import StationWizard from "~/components/Admin/Stations/StationWizard.vue";
import Loading from "~/components/Common/Loading.vue";
import Tabs from "~/components/Common/Tabs.vue";
import Tab from "~/components/Common/Tab.vue";
import FormFieldset from "~/components/Form/FormFieldset.vue";
import FormGroupCheckbox from "~/components/Form/FormGroupCheckbox.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import {
    ApiAdminVueStationsFormProps,
    GlobalPermissions,
    StationPermissions,
} from "~/entities/ApiInterfaces.ts";
import mergeExisting from "~/functions/mergeExisting";
import { useUserAllowed } from "~/functions/useUserAllowed.ts";
import { useUserAllowedForStation } from "~/functions/useUserallowedForStation.ts";
import { getErrorAsString, useAxios } from "~/vendor/axios";

defineOptions({
    inheritAttrs: false,
});

interface StationFormProps extends ApiAdminVueStationsFormProps {
    createUrl?: string;
    editUrl?: string | null;
    isEditMode: boolean;
    isModal?: boolean;
    publicPageOnly?: boolean;
}

const props = withDefaults(defineProps<StationFormProps>(), {
    isRsasInstalled: false,
    isShoutcastInstalled: false,
    isStereoToolInstalled: false,
    editUrl: null,
    isModal: false,
    publicPageOnly: false,
});

const emit = defineEmits<{
    (e: "submitted"): void;
    (e: "loadingUpdate", loading: boolean): void;
    (e: "validUpdate", valid: boolean): void;
}>();

const { userAllowed } = useUserAllowed();
const useWizardMode = ref(true);
const showAdminTab = userAllowed(GlobalPermissions.Stations);

const { userAllowedForStation } = useUserAllowedForStation();
const showBroadcastingTabs = userAllowedForStation(
    StationPermissions.Broadcasting,
);

const formStore = useAdminStationsForm();
const { form, r$ } = storeToRefs(formStore);
const { $reset: resetForm } = formStore;

const $hourSignalPicker = useTemplateRef<InstanceType<typeof HourSignalMediaPicker>>("$hourSignalPicker");

const openHourSignalPicker = () => {
    $hourSignalPicker.value?.show();
};

const onHourSignalSelected = (path: string) => {
    form.value.backend_config.hour_signal_media_path = path;
};

const isValid = computed(() => {
    return !r$.value?.$invalid;
});

watch(isValid, (newValue) => {
    emit("validUpdate", newValue);
});

const isLoading = ref(true);

watch(isLoading, (newValue) => {
    emit("loadingUpdate", newValue);
});

const error = ref<string | null>(null);

const clear = () => {
    resetForm();

    isLoading.value = false;
    error.value = null;
};

const { notifySuccess } = useNotify();
const { axios } = useAxios();

const doLoad = async () => {
    if (!props.editUrl) {
        return;
    }

    isLoading.value = true;

    try {
        const { data } = await axios.get(props.editUrl);
        form.value = mergeExisting(form.value, data);
    } finally {
        isLoading.value = false;
    }
};

const reset = async () => {
    await nextTick();

    clear();
    if (props.isEditMode) {
        void doLoad();
    }
};

const $tabs = useTemplateRef("$tabs");
const route = useRoute();

const applyInitialTab = async () => {
    const tabParam = typeof route.query.tab === "string" ? route.query.tab : "";
    const sectionParam = typeof route.query.section === "string" ? route.query.section : "";
    if (!tabParam) return;
    await nextTick();
    $tabs.value?.selectTab(tabParam);
    if (sectionParam === "talkover") {
        setTimeout(() => {
            document.getElementById("mcast_talkover_section")?.scrollIntoView({
                behavior: "smooth",
                block: "start",
            });
        }, 120);
    }
};

onMounted(() => {
    if (!props.isModal) {
        void reset().then(() => applyInitialTab());
    }
});

const submit = async () => {
    const apiUrl = props.isEditMode ? props.editUrl : props.createUrl;

    const { valid } = await r$.value.$validate();
    if (!valid || !apiUrl) {
        return;
    }

    error.value = null;

    try {
        await axios({
            method: props.isEditMode ? "PUT" : "POST",
            url: apiUrl,
            data: form.value,
        });

        notifySuccess();
        emit("submitted");
    } catch (e) {
        error.value = getErrorAsString(e);
    }
};

defineExpose({
    reset,
    submit,
});
</script>
