<template>
    <footer id="footer" class="d-flex flex-wrap align-items-center justify-content-center gap-2">
        <img
            :src="'/static/img/clive-processor.webp?v=3'"
            alt="Powered by Clive Audio Processor"
            width="28"
            height="28"
            class="rounded-2"
        >
        <span>
            <a href="https://mcast.com.br" target="_blank" rel="noopener noreferrer"><strong>MCast</strong></a>
            &bull;
            {{ $gettext('Developed by') }}
            <a href="https://macari.com.br" target="_blank" rel="noopener noreferrer"><strong>Ricardo Macari</strong></a>
            &bull;
            {{ $gettext('Fork of') }}
            <a href="https://www.azuracast.com/" target="_blank" rel="noopener noreferrer">AzuraCast</a>
            &bull;
            <span v-html="version"/>
            &bull;
            <span v-html="platform"/>
        </span>
    </footer>
</template>

<script setup lang="ts">
import { useAzuraCastDashboardGlobals } from "~/vendor/azuracast.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const { $gettext } = useTranslate();
const { version, platform } = useAzuraCastDashboardGlobals();
</script>
