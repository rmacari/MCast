<template>
    <form
        class="form vue-form"
        @submit.prevent="submit"
    >
        <slot name="preCard" />

        <section
            class="card"
            role="region"
            aria-labelledby="hdr_system_settings"
        >
            <div class="card-header text-bg-primary">
                <h2
                    id="hdr_system_settings"
                    class="card-title"
                >
                    <slot name="cardTitle">
                        {{ $gettext('System Settings') }}
                    </slot>
                </h2>
            </div>

            <slot name="cardUpper" />

            <div
                v-show="error != null"
                class="alert alert-danger"
            >
                {{ error }}
            </div>

            <div class="card-body">
                <loading :loading="loading || formLoading || dataLoading" lazy>
                    <div
                        v-if="guidedMode"
                        class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom"
                    >
                        <div>
                            <h5 class="mb-0">
                                {{
                                    useGuidedView
                                        ? $gettext('Quick Server Setup')
                                        : $gettext('Technical / Advanced Settings')
                                }}
                            </h5>
                            <small class="text-body-secondary">
                                {{
                                    useGuidedView
                                        ? $gettext('Essential settings are pre-configured with smart defaults. You can adjust everything later.')
                                        : $gettext('Full system configuration across all technical tabs.')
                                }}
                            </small>
                        </div>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary"
                            @click="useGuidedView = !useGuidedView"
                        >
                            {{
                                useGuidedView
                                    ? $gettext('Technical / Advanced Mode')
                                    : $gettext('Back to Guided Mode')
                            }}
                        </button>
                    </div>

                    <div v-if="guidedMode && useGuidedView" class="row g-3">
                        <form-group-field
                            id="guided_form_base_url"
                            class="col-md-6"
                            :field="r$.base_url"
                            input-type="text"
                            :label="$gettext('Server Address (Site Base URL)')"
                            :description="$gettext('Auto-detected from your current address. Use your domain name or external IP.')"
                        />

                        <form-group-field
                            id="guided_form_instance_name"
                            class="col-md-6"
                            :field="r$.instance_name"
                            :label="$gettext('MCast Instance Name')"
                            :description="$gettext('Optional. Displayed next to the MCast logo to identify this server or network.')"
                        />

                        <div class="col-md-6">
                            <label
                                for="guided_form_history_keep_days"
                                class="form-label"
                            >
                                {{ $gettext('Days of Playback History to Keep') }}
                            </label>
                            <select
                                id="guided_form_history_keep_days"
                                v-model.number="form.history_keep_days"
                                class="form-select"
                            >
                                <option
                                    v-for="opt in historyKeepDaysOptions"
                                    :key="opt.value"
                                    :value="opt.value"
                                >
                                    {{ opt.text }}
                                </option>
                            </select>
                            <div class="form-text">
                                {{ $gettext('How long to preserve song playback history and listener statistics.') }}
                            </div>
                        </div>

                        <div class="col-md-6 d-flex align-items-center">
                            <div class="p-3 rounded border bg-body-tertiary w-100 small">
                                <div class="fw-semibold mb-1">
                                    {{ $gettext('Optimized Defaults Applied') }}
                                </div>
                                <ul class="mb-0 ps-3 text-body-secondary">
                                    <li>{{ $gettext('Web Proxy for Radio (SSL / Cloudflare ready): Enabled') }}</li>
                                    <li>{{ $gettext('Prefer Browser URL: Enabled') }}</li>
                                    <li>{{ $gettext('High-Performance Now Playing Updates: Enabled') }}</li>
                                </ul>
                            </div>
                        </div>
                    </div>

                    <tabs v-else-if="data" content-class="mt-3">
                        <settings-general-tab/>
                        <settings-security-privacy-tab/>
                        <settings-services-tab
                            :release-channel="data.releaseChannel"
                        />
                        <settings-debugging-tab/>
                    </tabs>

                    <button
                        type="submit"
                        class="btn mt-4 btn-lg"
                        :class="(r$.$invalid) ? 'btn-danger' : 'btn-primary'"
                    >
                        <slot name="submitButtonName">
                            {{ $gettext('Save Changes') }}
                        </slot>
                    </button>
                </loading>
            </div>
        </section>
    </form>
</template>

<script setup lang="ts">
import { useQuery } from "@tanstack/vue-query";
import { omitBy } from "es-toolkit/compat";
import { storeToRefs } from "pinia";
import { computed, onMounted, ref } from "vue";
import SettingsDebuggingTab from "~/components/Admin/Settings/DebuggingTab.vue";
import { useAdminSettingsForm } from "~/components/Admin/Settings/form.ts";
import SettingsGeneralTab from "~/components/Admin/Settings/GeneralTab.vue";
import SettingsSecurityPrivacyTab from "~/components/Admin/Settings/SecurityPrivacyTab.vue";
import SettingsServicesTab from "~/components/Admin/Settings/ServicesTab.vue";
import Loading from "~/components/Common/Loading.vue";
import Tabs from "~/components/Common/Tabs.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { ApiAdminVueSettingsProps } from "~/entities/ApiInterfaces.ts";
import { QueryKeys } from "~/entities/Queries.ts";
import mergeExisting from "~/functions/mergeExisting";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext";

defineOptions({
    inheritAttrs: false,
});

const props = withDefaults(
    defineProps<{
        loading?: boolean;
        guidedMode?: boolean;
    }>(),
    {
        loading: false,
        guidedMode: false,
    },
);

const useGuidedView = ref(props.guidedMode);

const emit = defineEmits<(e: "saved") => void>();

const { getApiUrl } = useApiRouter();
const apiUrl = getApiUrl("/admin/settings/general");
const propsUrl = getApiUrl("/admin/vue/settings");

const formStore = useAdminSettingsForm();
const { form, r$ } = storeToRefs(formStore);
const { $reset: resetForm } = formStore;

const formLoading = ref(true);
const error = ref(null);

const { axios } = useAxios();

const { data, isLoading: dataLoading } = useQuery<ApiAdminVueSettingsProps>({
    queryKey: [QueryKeys.AdminSettings, "props"],
    queryFn: async ({ signal }) => {
        const { data } = await axios.get<ApiAdminVueSettingsProps>(
            propsUrl.value,
            { signal },
        );
        return data;
    },
    placeholderData: () => ({
        releaseChannel: "rolling",
    }),
});

const populateForm = (data: typeof form.value) => {
    resetForm();

    form.value = mergeExisting(
        form.value,
        omitBy(data, (val) => val === null),
    );

    if (
        !form.value.base_url &&
        typeof window !== "undefined" &&
        window.location?.host
    ) {
        form.value.base_url = window.location.host;
    }

    if (props.guidedMode) {
        form.value.enable_static_nowplaying = true;
    }
};

const relist = async () => {
    resetForm();
    formLoading.value = true;

    const { data } = await axios.get(apiUrl.value);

    populateForm(data);
    formLoading.value = false;
};

onMounted(relist);

const { notifySuccess } = useNotify();
const { $gettext } = useTranslate();

const historyKeepDaysOptions = computed(() => [
    { value: 14, text: $gettext("Last 14 Days") },
    { value: 30, text: $gettext("Last 30 Days") },
    { value: 60, text: $gettext("Last 60 Days") },
    { value: 365, text: $gettext("Last Year") },
    { value: 730, text: $gettext("Last 2 Years") },
    { value: 0, text: $gettext("Indefinitely") },
]);

const submit = async () => {
    const { valid } = await r$.value.$validate();
    if (!valid) {
        return;
    }

    await axios({
        method: "PUT",
        url: apiUrl.value,
        data: form.value,
    });

    notifySuccess($gettext("Changes saved."));
    emit("saved");
};
</script>
