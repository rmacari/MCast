<template>
    <div id="page-wrapper">
        <main id="main">
            <div class="container" id="content">
                <StagingMigrationBanner />
                <slot/>
            </div>
        </main>

        <PanelFooter/>
    </div>
</template>

<script setup lang="ts">
import PanelFooter from "~/components/Common/PanelFooter.vue";
import StagingMigrationBanner from "~/components/Common/StagingMigrationBanner.vue";
</script>
