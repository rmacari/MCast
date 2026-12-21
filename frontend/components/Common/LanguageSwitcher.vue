<template>
    <div class="d-inline-flex align-items-center gap-1 mcast-lang-switcher" role="group" aria-label="Language">
        <button
            v-for="opt in options"
            :key="opt.value"
            type="button"
            class="btn btn-sm"
            :class="current === opt.value ? 'btn-primary' : 'btn-outline-secondary'"
            @click="selectLocale(opt.value)"
        >
            {{ opt.label }}
        </button>
    </div>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";

const options = [
    { value: "pt_BR.UTF-8", label: "PT-BR" },
    { value: "en_US.UTF-8", label: "EN" },
    { value: "es_ES.UTF-8", label: "ES" },
];

const current = ref("en_US.UTF-8");

onMounted(() => {
    const match = document.cookie.match(/(?:^|;\s*)mcast_locale=([^;]+)/);
    if (match?.[1]) {
        current.value = decodeURIComponent(match[1]);
    } else if (document.documentElement.lang?.startsWith("pt")) {
        current.value = "pt_BR.UTF-8";
    } else if (document.documentElement.lang?.startsWith("es")) {
        current.value = "es_ES.UTF-8";
    }
});

const selectLocale = (locale: string) => {
    document.cookie = `mcast_locale=${encodeURIComponent(locale)}; path=/; max-age=31536000; SameSite=Lax`;
    window.location.reload();
};
</script>
