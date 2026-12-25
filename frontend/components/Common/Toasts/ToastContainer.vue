<template>
    <div class="toast-container position-fixed bottom-0 end-0 p-3 mcast-toast-container">
        <toast
            v-for="toast in toasts"
            :key="toast.id"
            v-bind="toast"
        >
            <template #default v-if="toast.slot">
                <component :is="() => toast.slot"/>
            </template>
        </toast>
    </div>
</template>

<style scoped>
.mcast-toast-container {
    z-index: 1090;
    pointer-events: none;
}
.mcast-toast-container :deep(.toast) {
    pointer-events: auto;
}
</style>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import Toast from "./Toast.vue";
import { useNotify } from "./useNotify.ts";

const notifyStore = useNotify();
const { toasts } = storeToRefs(notifyStore);
</script>
