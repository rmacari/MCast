<template>
    <div class="public-page">
        <section
            class="card"
            role="region"
            aria-labelledby="hdr_first_time_setup"
        >
            <div class="card-body p-4">
                <div class="d-flex justify-content-end mb-2">
                    <language-switcher />
                </div>
                <div class="row mb-3">
                    <div class="col-sm text-center">
                        <div class="d-inline-flex align-items-center gap-2 mb-2">
                            <svg width="42" height="42" viewBox="0 0 36 36" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                <rect width="36" height="36" rx="9" fill="#FF5A1F"/>
                                <rect x="7" y="13" width="3.6" height="15" rx="1.8" fill="#FFFFFF"/>
                                <rect x="12.6" y="8" width="3.6" height="20" rx="1.8" fill="#FFFFFF"/>
                                <rect x="18.2" y="15" width="3.6" height="13" rx="1.8" fill="#FFE2D6"/>
                                <rect x="23.8" y="8" width="3.6" height="20" rx="1.8" fill="#FFFFFF"/>
                                <circle cx="29.5" cy="10" r="2.2" fill="#10B981"/>
                            </svg>
                            <span class="fs-2 fw-bold" style="letter-spacing: -0.5px;">
                                <span style="color: #FF5A1F;">M</span>Cast
                            </span>
                        </div>
                        <h2
                            id="hdr_first_time_setup"
                            class="card-title mb-0 text-center"
                        >
                            {{ $gettext('MCast First-Time Setup') }}
                        </h2>
                        <h3 class="text-center">
                            <small class="text-muted">
                                {{ $gettext('Welcome to MCast!') }}
                            </small>
                        </h3>
                    </div>
                </div>

                <div class="row mb-3">
                    <div class="col-sm">
                        <p class="card-text">
                            {{ $gettext('Let\'s get started by creating your Super Administrator account.') }}
                        </p>
                        <p class="card-text">
                            {{
                                $gettext('This account will have full access to the system, and you\'ll automatically be logged in to it for the rest of setup.')
                            }}
                        </p>
                    </div>
                </div>

                <div
                    v-show="error != null"
                    class="alert alert-danger"
                >
                    {{ error }}
                </div>

                <form
                    id="login-form"
                    class="form vue-form"
                    action=""
                    method="post"
                >
                    <input
                        type="hidden"
                        name="csrf"
                        :value="csrf"
                    >

                    <form-group-field
                        id="username"
                        name="username"
                        class="mb-3"
                        label-class="mb-2"
                        :field="r$.username"
                        input-type="email"
                    >
                        <template #label>
                            <icon-ic-email class="me-1"/>
                            {{ $gettext('E-mail Address') }}
                        </template>
                    </form-group-field>

                    <form-group-field
                        id="password"
                        name="password"
                        class="mb-3"
                        label-class="mb-2"
                        :field="r$.password"
                        input-type="password"
                    >
                        <template #label>
                            <icon-ic-vpn-key class="me-1"/>
                            {{ $gettext('Password') }}
                        </template>
                    </form-group-field>

                    <div class="block-buttons mt-2">
                        <button
                            type="submit"
                            class="btn btn-block btn-primary"
                            :disabled="r$.$invalid"
                        >
                            {{ $gettext('Create Account') }}
                        </button>
                    </div>
                </form>

                <div class="mt-4 pt-3 border-top text-center">
                    <img
                        :src="'/static/img/clive-banner.webp?v=3'"
                        alt="Powered by Clive Audio Processor"
                        class="rounded-3 shadow-sm"
                        style="height: 56px; width: auto; max-width: 100%;"
                    >
                </div>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import LanguageSwitcher from "~/components/Common/LanguageSwitcher.vue";
import { email, required } from "@regle/rules";
import { reactive } from "vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { isValidPassword, useAppRegle } from "~/vendor/regle.ts";
import IconIcEmail from "~icons/ic/baseline-email";
import IconIcVpnKey from "~icons/ic/baseline-vpn-key";

withDefaults(
    defineProps<{
        csrf: string;
        error?: string | null;
    }>(),
    {
        error: null,
    },
);

const form = reactive({
    username: "",
    password: "",
});

const { r$ } = useAppRegle(
    form,
    {
        username: { required, email },
        password: { required, isValidPassword },
    },
    {},
);
</script>
