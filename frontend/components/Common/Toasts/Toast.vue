<template>
    <div
        class="toast align-items-center toast-notification mb-3"
        :class="'text-bg-'+variant"
        role="alert"
        aria-live="assertive"
        aria-atomic="true"
        ref="$toast"
        v-on="eventListeners"
    >
        <template v-if="title">
            <div
                v-if="title"
                class="toast-header"
            >
                <strong class="me-auto">
                    {{ title }}
                </strong>
                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="toast"
                    :aria-label="$gettext('Close')"
                />
            </div>
            <div class="toast-body">
                <slot>
                    {{ message }}
                </slot>
            </div>
        </template>
        <template v-else>
            <div class="d-flex">
                <div class="toast-body">
                    <slot>
                        {{ message }}
                    </slot>
                </div>
                <button
                    type="button"
                    class="btn-close me-2 m-auto"
                    data-bs-dismiss="toast"
                    :aria-label="$gettext('Close')"
                />
            </div>
        </template>
        <div class="mcast-toast-progress" />
    </div>
</template>

<style scoped>
.toast-notification {
    position: relative;
    overflow: hidden;
    animation: mcastToastIn 0.2s ease-out;
}
.mcast-toast-progress {
    position: absolute;
    left: 0;
    bottom: 0;
    height: 3px;
    width: 100%;
    background: currentColor;
    opacity: 0.45;
    animation: mcastToastShrink 3.5s linear forwards;
}
@keyframes mcastToastIn {
    from { opacity: 0; transform: translateY(10px); }
    to { opacity: 1; transform: translateY(0); }
}
@keyframes mcastToastShrink {
    from { width: 100%; }
    to { width: 0%; }
}
</style>

<script setup lang="ts">
import { Toast as BSToast } from "bootstrap";
import { onMounted, useTemplateRef } from "vue";
import { FlashLevels } from "~/entities/ApiInterfaces.ts";
import { ToastProps, useNotify } from "./useNotify.ts";

const props = withDefaults(defineProps<ToastProps>(), {
    variant: FlashLevels.Info,
});

const { removeToast } = useNotify();

const $toast = useTemplateRef("$toast");

const eventListeners = {
    "hidden.bs.toast": () => {
        removeToast(props.id);
    },
};

onMounted(() => {
    const toast = new BSToast($toast.value!, { delay: 3500 });
    toast.show();
});
</script>
