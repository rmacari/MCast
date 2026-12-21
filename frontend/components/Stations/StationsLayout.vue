<template>
    <dashboard-with-sidebar>
        <template #sidebar>
            <loading lazy :loading="isLoading || isPlaceholderData">
                <sidebar/>
            </loading>
        </template>
        <template #default>
            <loading lazy :loading="isLoading || isPlaceholderData">
                <nav
                    v-if="activeCategory && activeCategory.items && activeCategory.items.length > 0"
                    class="mcast-section-nav mb-4"
                    :aria-label="activeCategory.label"
                >
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <template
                            v-for="item in activeCategory.items"
                            :key="item.key"
                        >
                            <router-link
                                v-if="isRouteLink(item.url)"
                                :to="item.url"
                                class="btn btn-sm mcast-section-pill"
                                :class="{ active: isSubItemActive(item) }"
                                :title="item.title"
                            >
                                {{ item.label }}
                            </router-link>
                            <a
                                v-else
                                :href="item.url"
                                :target="item.external ? '_blank' : undefined"
                                :rel="item.external ? 'noopener noreferrer' : undefined"
                                class="btn btn-sm mcast-section-pill d-inline-flex align-items-center gap-1"
                                :title="item.title"
                            >
                                <span>{{ item.label }}</span>
                                <icon-ic-open-in-new
                                    v-if="item.external"
                                    class="sm"
                                    :aria-label="$gettext('External')"
                                />
                            </a>
                        </template>
                    </div>
                </nav>
                <router-view/>
            </loading>
        </template>
    </dashboard-with-sidebar>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { useRoute } from "vue-router";
import Loading from "~/components/Common/Loading.vue";
import DashboardWithSidebar from "~/components/Layout/DashboardWithSidebar.vue";
import Sidebar from "~/components/Stations/Sidebar.vue";
import { useStationsMenu } from "~/components/Stations/menu";
import {
    MenuRouteBasedUrl,
    MenuRouteUrl,
    MenuSubCategory,
} from "~/functions/filterMenu.ts";
import { useStationQuery } from "~/functions/useStationQuery.ts";
import IconIcOpenInNew from "~icons/ic/baseline-open-in-new";

const { isLoading, isPlaceholderData } = useStationQuery();
const menuItems = useStationsMenu();
const currentRoute = useRoute();

const isRouteLink = (url?: MenuRouteUrl): url is MenuRouteBasedUrl => {
    return url !== undefined && typeof url !== "string";
};

const isSubItemActive = (item: MenuSubCategory): boolean => {
    if (!isRouteLink(item.url) || item.url.name !== currentRoute.name) {
        return false;
    }

    const targetPath = "params" in item.url ? (item.url.params as Record<string, any>)?.path : undefined;
    const currentPath = typeof currentRoute.params?.path === "string" ? currentRoute.params.path : "";

    if (targetPath !== undefined) {
        return currentPath === targetPath;
    }

    return !currentPath.startsWith("special:");
};

const activeCategory = computed(() => {
    return menuItems.value.find(
        (category) =>
            category.items &&
            category.items.length > 0 &&
            category.items.some((item) => isSubItemActive(item)),
    );
});
</script>

<style scoped lang="scss">
.mcast-section-nav {
    padding: 0.5rem 0.75rem;
    border-radius: var(--mc-radius, 14px);
    background: var(--mc-surface, var(--bs-body-bg));
    border: 1px solid var(--mc-border, var(--bs-border-color));
    box-shadow: var(--mc-shadow-sm, 0 1px 3px rgba(0, 0, 0, 0.04));
}

.mcast-section-pill {
    border-radius: 999px;
    padding: 0.4rem 0.9rem;
    font-weight: 600;
    font-size: 0.84rem;
    color: var(--mc-muted, var(--bs-secondary-color));
    background: transparent;
    border: 1px solid transparent;
    transition: all 0.15s ease;

    &:hover {
        color: var(--mc-text, var(--bs-body-color));
        background: var(--mc-surface-alt, rgba(148, 163, 184, 0.12));
    }

    &.active {
        color: var(--mc-primary, #f97316);
        background: var(--mc-primary-soft, rgba(249, 115, 22, 0.12));
        border-color: rgba(249, 115, 22, 0.28);
    }
}
</style>
