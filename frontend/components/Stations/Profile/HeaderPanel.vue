<template>
    <div class="outside-card-header d-flex flex-wrap justify-content-between align-items-baseline gap-2">
        <h1 class="mb-0">
            {{ stationData.name }}
        </h1>
        <h3 v-if="stationData.description" class="fw-normal text-muted mb-0 text-end">
            {{ stationData.description }}
        </h3>
    </div>
</template>

<script setup lang="ts">
import { useStationData } from "~/functions/useStationQuery.ts";

const stationData = useStationData();
</script>
