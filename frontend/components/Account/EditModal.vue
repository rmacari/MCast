<template>
    <modal-form
        ref="$modal"
        :loading="loading"
        :title="$gettext('Edit Profile')"
        :error="error"
        :disable-save-button="r$.$invalid"
        @submit="doSubmit"
        @hidden="clearContents"
    >
        <div class="d-flex flex-column gap-3">
            <div class="row g-3">
                <form-group-field
                    id="form_name"
                    class="col-md-6"
                    tabindex="1"
                    :field="r$.name"
                    :label="$gettext('Name')"
                />

                <form-group-field
                    id="form_email"
                    class="col-md-6"
                    tabindex="2"
                    :field="r$.email"
                    :label="$gettext('E-mail Address')"
                />

                <form-group-select
                    id="edit_form_locale"
                    class="col-md-6"
                    tabindex="3"
                    :field="r$.locale"
                    :options="localeOptions"
                    :label="$gettext('Language')"
                />

                <div class="col-md-6">
                    <label class="form-label d-block">
                        {{ $gettext('Time Display') }}
                    </label>
                    <div
                        class="d-inline-flex gap-1 p-1 rounded-3 border"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.08)); border-color: var(--mc-border) !important;"
                    >
                        <button
                            v-for="opt in timeDisplayOptions"
                            :key="String(opt.value)"
                            type="button"
                            class="btn btn-sm border-0 fw-semibold px-3"
                            :style="form.show_24_hour_time === opt.value
                                ? 'background: var(--mc-primary); color: #fff; border-radius: 8px;'
                                : 'background: transparent; color: var(--mc-muted); border-radius: 8px;'"
                            @click="form.show_24_hour_time = opt.value"
                        >
                            {{ opt.label }}
                        </button>
                    </div>
                </div>
            </div>

            <div
                class="p-3 rounded-3 border"
                style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
            >
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <div class="fw-semibold small">{{ $gettext('Change Password') }}</div>
                        <div class="small text-body-secondary" style="font-size: 0.78rem;">
                            {{ $gettext('Fill in only if you want to change your access password.') }}
                        </div>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="showPasswordSection = !showPasswordSection"
                    >
                        {{ showPasswordSection ? $gettext('Hide ▴') : $gettext('Change Password ▾') }}
                    </button>
                </div>

                <div v-if="showPasswordSection" class="row g-3 mt-2 pt-2 border-top" style="border-color: var(--mc-border) !important;">
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="edit_current_pw">
                            {{ $gettext('Current Password') }}
                        </label>
                        <input
                            id="edit_current_pw"
                            v-model="passwordForm.current_password"
                            type="password"
                            autocomplete="current-password"
                            class="form-control form-control-sm"
                        >
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="edit_new_pw">
                            {{ $gettext('New Password') }}
                        </label>
                        <input
                            id="edit_new_pw"
                            v-model="passwordForm.new_password"
                            type="password"
                            autocomplete="new-password"
                            class="form-control form-control-sm"
                        >
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold" for="edit_new_pw2">
                            {{ $gettext('Confirm New Password') }}
                        </label>
                        <input
                            id="edit_new_pw2"
                            v-model="passwordForm.new_password2"
                            type="password"
                            autocomplete="new-password"
                            class="form-control form-control-sm"
                        >
                    </div>
                </div>
            </div>
        </div>
    </modal-form>
</template>

<script setup lang="ts">
import { email, required } from "@regle/rules";
import { computed, ref, useTemplateRef } from "vue";
import ModalForm from "~/components/Common/ModalForm.vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import FormGroupSelect from "~/components/Form/FormGroupSelect.vue";
import mergeExisting from "~/functions/mergeExisting";
import { objectToSimpleFormOptions } from "~/functions/objectToFormOptions.ts";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useHasModal } from "~/functions/useHasModal.ts";
import { getErrorAsString, useAxios } from "~/vendor/axios";
import { useTranslate } from "~/vendor/gettext.ts";
import { useAppRegle } from "~/vendor/regle.ts";

const props = defineProps<{
    supportedLocales: Record<string, string>;
}>();

const emit = defineEmits<(e: "reload") => void>();

const { getApiUrl } = useApiRouter();
const userUrl = getApiUrl("/frontend/account/me");
const changePasswordUrl = getApiUrl("/frontend/account/password");

const loading = ref(true);
const error = ref<string | null>(null);
const showPasswordSection = ref(false);
const passwordForm = ref({
    current_password: "",
    new_password: "",
    new_password2: "",
});

type AccountRow = {
    name: string | null;
    email: string | null;
    locale: string | null;
    show_24_hour_time: boolean | null;
};

const form = ref<AccountRow>({
    name: "",
    email: "",
    locale: "default",
    show_24_hour_time: false,
});

const { r$ } = useAppRegle(
    form,
    {
        name: {},
        email: { required, email },
        locale: { required },
        show_24_hour_time: {},
    },
    {},
);

const clearContents = () => {
    r$.$reset({
        toOriginalState: true,
    });

    loading.value = false;
    error.value = null;
    showPasswordSection.value = false;
    passwordForm.value = {
        current_password: "",
        new_password: "",
        new_password2: "",
    };
};

const $modal = useTemplateRef("$modal");
const { show, hide } = useHasModal($modal);

const { notifySuccess } = useNotify();
const { axios } = useAxios();

const initialLocale = ref<string>("default");

const doOpen = async () => {
    clearContents();

    show();

    try {
        const { data } = await axios.get(userUrl.value);
        if (!data.locale) {
            data.locale = "default";
        }
        initialLocale.value = data.locale;
        r$.$reset({
            toState: mergeExisting(r$.$value, data),
        });

        loading.value = false;
    } catch {
        hide();
    }
};

const open = () => {
    void doOpen();
};

const { $gettext } = useTranslate();

const timeDisplayOptions = computed<Array<{ value: boolean | null; label: string }>>(() => [
    { value: null, label: $gettext("Default") },
    { value: false, label: $gettext("12h") },
    { value: true, label: $gettext("24h") },
]);

const localeOptions = computed(() => {
    const localeOptions = objectToSimpleFormOptions(
        props.supportedLocales,
    ).value;

    localeOptions.unshift({
        text: $gettext("Use Browser Default"),
        value: "default",
    });

    return localeOptions;
});

const doSubmit = async () => {
    const { valid, data: postData } = await r$.$validate();
    if (!valid) {
        return;
    }

    const wantsPasswordChange =
        showPasswordSection.value &&
        (passwordForm.value.current_password.length > 0 ||
            passwordForm.value.new_password.length > 0 ||
            passwordForm.value.new_password2.length > 0);

    if (wantsPasswordChange) {
        if (!passwordForm.value.current_password || !passwordForm.value.new_password) {
            error.value = $gettext("Please enter your current password and new password.");
            return;
        }
        if (passwordForm.value.new_password !== passwordForm.value.new_password2) {
            error.value = $gettext("New password confirmation does not match.");
            return;
        }
    }

    error.value = null;

    try {
        await axios({
            method: "PUT",
            url: userUrl.value,
            data: postData,
        });

        if (wantsPasswordChange) {
            await axios({
                method: "PUT",
                url: changePasswordUrl.value,
                data: passwordForm.value,
            });
        }

        const newLocale = postData.locale || "default";
        const localeChanged = newLocale !== initialLocale.value;
        if (localeChanged) {
            if (newLocale === "default") {
                document.cookie = "mcast_locale=; path=/; max-age=0; SameSite=Lax";
            } else {
                document.cookie = `mcast_locale=${encodeURIComponent(newLocale)}; path=/; max-age=31536000; SameSite=Lax`;
            }
        }

        notifySuccess();
        emit("reload");
        hide();

        if (localeChanged) {
            window.location.reload();
        }
    } catch (e) {
        error.value = getErrorAsString(e);
    }
};

defineExpose({
    open,
});
</script>
