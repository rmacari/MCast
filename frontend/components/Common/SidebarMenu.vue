<template>
    <ul class="navdrawer-nav">
        <li
            v-for="category in menu"
            :key="category.key"
            class="nav-item"
        >
            <div
                v-if="category.section"
                class="px-3 pt-3 pb-1 text-uppercase fw-bold"
                style="font-size: 0.68rem; letter-spacing: 0.08em; color: var(--mc-muted);"
            >
                {{ category.section }}
            </div>
            <router-link
                v-if="isRouteLink(getEffectiveUrl(category))"
                :class="getLinkClass(category)"
                :to="getEffectiveUrl(category) as MenuRouteBasedUrl"
                class="nav-link d-flex align-items-center"
            >
                <component
                    v-if="category.icon"
                    :is="category.icon()"
                    class="navdrawer-nav-icon"
                />
                <span class="might-overflow flex-grow-1">{{ category.label }}</span>
                <span
                    v-if="category.badge"
                    class="badge ms-2"
                    style="background: var(--mc-primary-soft); color: var(--mc-primary); font-size: 0.65rem;"
                >
                    {{ category.badge }}
                </span>
            </router-link>
            <a
                v-else
                v-bind="getCategoryLink(category)"
                class="nav-link d-flex align-items-center"
                :class="getLinkClass(category)"
            >
                <component
                    v-if="category.icon"
                    :is="category.icon()"
                    class="navdrawer-nav-icon"
                />
                <span class="might-overflow flex-grow-1">{{ category.label }}</span>

                <icon-ic-open-in-new
                    v-if="isEffectiveExternal(category)"
                    class="sm ms-2"
                    :aria-label="$gettext('External')"
                />
            </a>

            <div
                v-if="category.items && !flatMode"
                :id="'sidebar-submenu-'+category.key"
                class="collapse pb-2"
                :class="(isActiveItem(category)) ? 'show' : ''"
            >
                <ul class="navdrawer-nav">
                    <li
                        v-for="item in category.items"
                        :key="item.key"
                        class="nav-item"
                    >
                        <router-link
                            v-if="isRouteLink(item.url)"
                            :to="item.url"
                            class="nav-link ps-4 py-2"
                            :class="getLinkClass(item)"
                            :title="item.title"
                        >
                            <span class="might-overflow">{{ item.label }}</span>
                        </router-link>
                        <a
                            v-else
                            class="nav-link ps-4 py-2"
                            :class="item.class"
                            :href="item.url"
                            :target="(item.external) ? '_blank' : ''"
                            :title="item.title"
                        >
                            <span class="might-overflow">{{ item.label }}</span>

                            <icon-ic-open-in-new
                                v-if="item.external"
                                class="sm ms-2"
                                :aria-label="$gettext('External')"
                            />
                        </a>
                    </li>
                </ul>
            </div>
        </li>
    </ul>
</template>

<script setup lang="ts">
import { some } from "es-toolkit/compat";
import { useRoute } from "vue-router";
import {
    MenuCategory,
    MenuRouteBasedUrl,
    MenuRouteUrl,
    MenuSubCategory,
} from "~/functions/filterMenu.ts";
import IconIcOpenInNew from "~icons/ic/baseline-open-in-new";

const props = defineProps<{
    menu: MenuCategory[];
    flatMode?: boolean;
}>();

const currentRoute = useRoute();

const isRouteLink = (url?: MenuRouteUrl): url is MenuRouteBasedUrl => {
    return url !== undefined && typeof url !== "string";
};

const getEffectiveUrl = (category: MenuCategory): MenuRouteUrl | undefined => {
    if (props.flatMode && category.items && category.items.length > 0) {
        return category.items[0].url;
    }
    return category.url;
};

const isEffectiveExternal = (category: MenuCategory): boolean => {
    if (props.flatMode && category.items && category.items.length > 0) {
        return Boolean(category.items[0].external);
    }
    return Boolean(category.external);
};

const isCategory = (
    item: MenuCategory | MenuSubCategory,
): item is MenuCategory => {
    return "items" in item;
};

const isActiveItem = (item: MenuCategory | MenuSubCategory) => {
    if (isCategory(item) && some(item.items ?? [], isActiveItem)) {
        return true;
    }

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

const getLinkClass = (item: MenuSubCategory) => {
    return [item.class ?? null, isActiveItem(item) ? "active" : ""];
};

const getCategoryLink = (item: MenuCategory) => {
    const linkAttrs: {
        [key: string]: any;
    } = {};

    if (!props.flatMode && "items" in item && item.items?.length) {
        linkAttrs["data-bs-toggle"] = "collapse";
        linkAttrs.href = `#sidebar-submenu-${item.key}`;
    } else {
        linkAttrs.href = getEffectiveUrl(item);
    }

    if (isEffectiveExternal(item)) {
        linkAttrs.target = "_blank";
    }
    if (item.title) {
        linkAttrs.title = item.title;
    }

    return linkAttrs;
};
</script>

<style lang="scss">
@import "~/scss/_mixins.scss";

.might-overflow {
    @include might-overflow();
}
</style>
