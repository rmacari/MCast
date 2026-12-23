<template>
    <a
        class="visually-hidden-focusable"
        href="#content"
    >
        {{ $gettext('Skip to main content') }}
    </a>

    <header class="navbar bg-primary-dark shadow-sm fixed-top">
        <button
            id="navbar-toggle"
            data-bs-toggle="offcanvas"
            data-bs-target="#sidebar"
            aria-controls="sidebar"
            aria-expanded="false"
            :aria-label="$gettext('Toggle Sidebar')"
            class="navbar-toggler d-inline-flex d-lg-none me-3"
        >
            <icon-ic-menu class="lg"/>
        </button>
        
        <router-link
            class="navbar-brand ms-0 me-auto d-inline-flex align-items-center gap-2"
            :to="{ name: 'dashboard' }"
        >
            <svg
                class="mcast-logo-mark"
                width="34"
                height="34"
                viewBox="0 0 36 36"
                fill="none"
                xmlns="http://www.w3.org/2000/svg"
                aria-hidden="true"
            >
                <rect width="36" height="36" rx="9" fill="#FF5A1F"/>
                <rect x="7" y="13" width="3.6" height="15" rx="1.8" fill="#FFFFFF"/>
                <rect x="12.6" y="8" width="3.6" height="20" rx="1.8" fill="#FFFFFF"/>
                <rect x="18.2" y="15" width="3.6" height="13" rx="1.8" fill="#FFE2D6"/>
                <rect x="23.8" y="8" width="3.6" height="20" rx="1.8" fill="#FFFFFF"/>
                <circle cx="29.5" cy="10" r="2.2" fill="#10B981"/>
            </svg>
            <span class="mcast-wordmark"><strong>M</strong>Cast</span>
            <small v-if="instanceName">{{ instanceName }}</small>
        </router-link>

        <div id="radio-player-controls" class="d-inline-flex align-items-center gap-3">
            <inline-player class="ms-3"/>
            <icecast-vu-meter />
        </div>

        <div
            class="d-none d-md-inline-flex align-items-center gap-1 ms-3 p-1 rounded-3 border"
            style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
            role="group"
            :aria-label="$gettext('Select Theme')"
        >
            <button
                v-for="t in MCAST_THEMES"
                :key="t.id"
                type="button"
                class="btn btn-sm py-1 px-2 d-inline-flex align-items-center gap-1 border-0"
                :style="currentMCastTheme === t.id
                    ? 'background: var(--mc-primary); color: #fff; font-size: 0.72rem;'
                    : 'background: transparent; color: var(--mc-muted); font-size: 0.72rem;'"
                :title="t.label"
                @click="setMCastTheme(t.id)"
            >
                <span
                    class="rounded-circle d-inline-block"
                    :style="{
                        width: '8px',
                        height: '8px',
                        backgroundColor: t.swatch,
                        border: '1px solid rgba(148,163,184,0.5)'
                    }"
                />
                <span>{{ t.label }}</span>
            </button>
        </div>

        <div class="dropdown ms-3 d-inline-flex align-items-center">
            <router-link
                :to="{ name: 'profile:index' }"
                class="me-2 fw-semibold small d-inline-flex align-items-center gap-2 text-decoration-none text-reset"
                :title="$gettext('My Account')"
            >
                <span>{{ friendlyUserName }}</span>
                <img
                    v-if="gravatarUrl && !gravatarError"
                    :src="gravatarUrl"
                    :alt="friendlyUserName"
                    width="38"
                    height="38"
                    class="rounded-circle border flex-shrink-0 shadow-sm"
                    style="object-fit: cover; border-color: var(--mc-border) !important;"
                    @error="gravatarError = true"
                >
            </router-link>

            <button
                aria-expanded="false"
                aria-haspopup="true"
                class="navbar-toggler"
                :aria-label="$gettext('Toggle Menu')"
                data-bs-toggle="dropdown"
                type="button"
            >
                <icon-ic-menu-open class="lg"/>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>
                    <router-link
                        class="dropdown-item"
                        :to="{ name: 'dashboard' }"
                    >
                        <icon-ic-home/>

                        {{ $gettext('Dashboard') }}
                    </router-link>
                </li>
                <li class="dropdown-divider">
&nbsp;
                </li>
                <li v-if="showAdmin">
                    <router-link
                        class="dropdown-item"
                        :to="{ name: 'admin:index'}"
                    >
                        <icon-ic-settings/>

                        {{ $gettext('System Administration') }}
                    </router-link>
                </li>
                <li>
                    <router-link
                        class="dropdown-item"
                        :to="{name: 'profile:index'}"
                    >
                        <icon-ic-account-circle/>

                        {{ $gettext('My Account') }}
                    </router-link>
                </li>
                <li>
                    <span class="dropdown-header small text-uppercase">
                        {{ $gettext('Theme') }}
                    </span>
                </li>
                <li
                    v-for="t in MCAST_THEMES"
                    :key="t.id"
                >
                    <a
                        class="dropdown-item d-flex align-items-center justify-content-between"
                        href="#"
                        @click.prevent="setMCastTheme(t.id)"
                    >
                        <span class="d-inline-flex align-items-center gap-2">
                            <span
                                class="rounded-circle d-inline-block"
                                :style="{
                                    width: '10px',
                                    height: '10px',
                                    backgroundColor: t.swatch,
                                    border: '1px solid rgba(148,163,184,0.6)'
                                }"
                            />
                            {{ t.label }}
                        </span>
                        <span
                            v-if="currentMCastTheme === t.id"
                            class="badge rounded-pill text-bg-primary"
                        >✓</span>
                    </a>
                </li>
                <li class="dropdown-divider">
                    &nbsp;
                </li>
                <li>
                    <a
                        class="dropdown-item"
                        href="/docs/"
                        target="_blank"
                    >
                        <icon-ic-support/>
                        {{ $gettext('Documentation') }}
                    </a>
                </li>
                <li>
                    <a
                        class="dropdown-item"
                        href="/docs/help/troubleshooting/"
                        target="_blank"
                    >
                        <icon-ic-help/>

                        {{ $gettext('Help') }}
                    </a>
                </li>
                <li class="dropdown-divider">
&nbsp;
                </li>
                <li>
                    <a
                        class="dropdown-item"
                        :href="logoutUrl"
                    >
                        <icon-ic-exit-to-app/>

                        {{ $gettext('Sign Out') }}
                    </a>
                </li>
            </ul>
        </div>
    </header>

    <div class="container-fluid pt-3">
        <staging-migration-banner />
    </div>

    <slot/>

    <lightbox ref="$lightbox"/>
</template>

<script setup lang="ts">
import { computed, ref, useTemplateRef } from "vue";
import Lightbox from "~/components/Common/Lightbox.vue";
import StagingMigrationBanner from "~/components/Common/StagingMigrationBanner.vue";
import InlinePlayer from "~/components/InlinePlayer.vue";
import IcecastVuMeter from "~/components/Common/IcecastVuMeter.vue";
import { GlobalPermissions } from "~/entities/ApiInterfaces.ts";
import { MCAST_THEMES, useTheme } from "~/functions/theme.ts";
import { useUserAllowed } from "~/functions/useUserAllowed.ts";
import {
    useAzuraCastDashboardGlobals,
    useAzuraCastUser,
} from "~/vendor/azuracast.ts";
import { useProvideLightbox } from "~/vendor/lightbox.ts";
import IconIcAccountCircle from "~icons/ic/baseline-account-circle";
import IconIcExitToApp from "~icons/ic/baseline-exit-to-app";
import IconIcHelp from "~icons/ic/baseline-help";
import IconIcHome from "~icons/ic/baseline-home";
import IconIcMenu from "~icons/ic/baseline-menu";
import IconIcMenuOpen from "~icons/ic/baseline-menu-open";
import IconIcSettings from "~icons/ic/baseline-settings";
import IconIcSupport from "~icons/ic/baseline-support";

const { instanceName, logoutUrl } = useAzuraCastDashboardGlobals();

const { displayName, gravatarUrl } = useAzuraCastUser();
const gravatarError = ref(false);

const friendlyUserName = computed(() => {
    const raw = (displayName || "").trim();
    if (!raw) {
        return "";
    }
    if (raw.includes("@")) {
        const prefix = raw.split("@")[0].replace(/[._-]+/g, " ");
        return prefix.replace(/\b\w/g, (c) => c.toUpperCase());
    }
    return raw;
});

const { userAllowed } = useUserAllowed();
const showAdmin = userAllowed(GlobalPermissions.View);

const themeStore = useTheme();
const { setMCastTheme } = themeStore;
const currentMCastTheme = computed(() => themeStore.currentMCastTheme);

const $lightbox = useTemplateRef("$lightbox");
useProvideLightbox($lightbox);
</script>
