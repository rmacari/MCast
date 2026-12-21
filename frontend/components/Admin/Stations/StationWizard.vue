<template>
    <div class="mcast-station-wizard">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4 pb-3 border-bottom">
            <div class="d-flex flex-wrap gap-2">
                <button
                    v-for="(s, idx) in steps"
                    :key="idx"
                    type="button"
                    class="btn btn-sm"
                    :class="step === idx + 1 ? 'btn-primary' : (step > idx + 1 ? 'btn-success' : 'btn-outline-secondary')"
                    @click="step = idx + 1"
                >
                    {{ idx + 1 }}. {{ s }}
                </button>
            </div>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary"
                @click="$emit('switch-to-technical')"
            >
                {{ $gettext('Technical / Advanced Mode') }}
            </button>
        </div>

        <!-- Step 1: Identity -->
        <div v-if="step === 1" class="row g-3">
            <div class="col-12">
                <h5 class="mb-1">{{ $gettext('1. Station Identity') }}</h5>
                <p class="text-muted small mb-2">
                    {{ $gettext('Give your radio station a name and basic identity shown to listeners.') }}
                </p>
            </div>

            <div class="col-md-12">
                <label class="form-label fw-semibold" for="wiz_name">{{ $gettext('Station Name') }} *</label>
                <input
                    id="wiz_name"
                    v-model="form.name"
                    type="text"
                    class="form-control form-control-lg"
                    placeholder="Ex.: Rádio Livre 95"
                    required
                >
            </div>

            <div class="col-md-12">
                <label class="form-label" for="wiz_desc">{{ $gettext('Description / Slogan') }}</label>
                <input
                    id="wiz_desc"
                    v-model="form.description"
                    type="text"
                    class="form-control"
                    placeholder="Ex.: A Melhor do Planeta!"
                >
            </div>

            <div class="col-md-6">
                <label class="form-label" for="wiz_genre">{{ $gettext('Primary Genre') }}</label>
                <input
                    id="wiz_genre"
                    v-model="form.genre"
                    type="text"
                    class="form-control"
                    placeholder="Pop, Rock, Electronic..."
                >
            </div>

            <div class="col-md-6">
                <label class="form-label" for="wiz_url">{{ $gettext('Website URL (optional)') }}</label>
                <input
                    id="wiz_url"
                    v-model="form.url"
                    type="url"
                    class="form-control"
                    placeholder="https://suaradio.com"
                >
            </div>
        </div>

        <!-- Step 2: Country & Timezone -->
        <div v-else-if="step === 2" class="row g-3">
            <div class="col-12">
                <h5 class="mb-1">{{ $gettext('2. Country & Time Zone') }}</h5>
                <p class="text-muted small mb-2">
                    {{ $gettext('Choose your country. If your country has multiple time zones, you can pick the exact one.') }}
                </p>
            </div>

            <div class="col-12">
                <country-timezone-select
                    id="wiz_timezone"
                    v-model="form.timezone"
                />
            </div>
        </div>

        <!-- Step 3: Broadcasting & Features -->
        <div v-else-if="step === 3" class="row g-3">
            <div class="col-12">
                <h5 class="mb-1">{{ $gettext('3. Broadcasting & Features') }}</h5>
                <p class="text-muted small mb-2">
                    {{ $gettext('Enable the features you want for this station. You can change any of these later.') }}
                </p>
            </div>

            <div class="col-md-6">
                <div class="p-3 border rounded h-100">
                    <div class="form-check form-switch">
                        <input id="wiz_public" v-model="form.enable_public_page" class="form-check-input" type="checkbox">
                        <label class="form-check-label fw-semibold" for="wiz_public">
                            {{ $gettext('Public Player Page') }}
                        </label>
                    </div>
                    <div class="small text-muted mt-1">
                        {{ $gettext('Allow listeners to access the public web player for this station.') }}
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-3 border rounded h-100">
                    <div class="form-check form-switch">
                        <input id="wiz_requests" v-model="form.enable_requests" class="form-check-input" type="checkbox">
                        <label class="form-check-label fw-semibold" for="wiz_requests">
                            {{ $gettext('Listener Song Requests') }}
                        </label>
                    </div>
                    <div class="small text-muted mt-1">
                        {{ $gettext('Let listeners request tracks from your playlists.') }}
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-3 border rounded h-100">
                    <div class="form-check form-switch">
                        <input id="wiz_streamers" v-model="form.enable_streamers" class="form-check-input" type="checkbox">
                        <label class="form-check-label fw-semibold" for="wiz_streamers">
                            {{ $gettext('Live DJs / Streamers') }}
                        </label>
                    </div>
                    <div class="small text-muted mt-1">
                        {{ $gettext('Allow DJs to connect live via WebDJ or broadcast software.') }}
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="p-3 border rounded h-100">
                    <label class="form-label fw-semibold mb-1" for="wiz_port">
                        {{ $gettext('Broadcast Port (optional)') }}
                    </label>
                    <input
                        id="wiz_port"
                        v-model.number="form.frontend_config.port"
                        type="number"
                        class="form-control form-control-sm"
                        placeholder="Auto (e.g. 8500)"
                    >
                    <div class="small text-muted mt-1">
                        {{ $gettext('Leave blank for automatic port assignment.') }}
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 4: Review -->
        <div v-else class="row g-3">
            <div class="col-12">
                <h5 class="mb-1">{{ $gettext('4. Review & Launch') }}</h5>
                <p class="text-muted small mb-2">
                    {{ $gettext('Everything is ready! Review your station details and click Create.') }}
                </p>
            </div>

            <div class="col-12">
                <div class="p-3 rounded border d-flex flex-column gap-2">
                    <div><strong>{{ $gettext('Station Name') }}:</strong> {{ form.name || '—' }}</div>
                    <div v-if="form.description"><strong>{{ $gettext('Description') }}:</strong> {{ form.description }}</div>
                    <div v-if="form.genre"><strong>{{ $gettext('Genre') }}:</strong> {{ form.genre }}</div>
                    <div><strong>{{ $gettext('Time Zone') }}:</strong> <code>{{ form.timezone }}</code></div>
                    <div>
                        <strong>{{ $gettext('Features') }}:</strong>
                        <span v-if="form.enable_public_page" class="badge bg-success me-1">{{ $gettext('Public Page') }}</span>
                        <span v-if="form.enable_requests" class="badge bg-info me-1">{{ $gettext('Song Requests') }}</span>
                        <span v-if="form.enable_streamers" class="badge bg-primary me-1">{{ $gettext('Live DJs') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top">
            <button
                type="button"
                class="btn btn-outline-secondary"
                :disabled="step === 1"
                @click="step--"
            >
                &larr; {{ $gettext('Back') }}
            </button>

            <button
                v-if="step < 4"
                type="button"
                class="btn btn-primary"
                :disabled="step === 1 && !form.name?.trim()"
                @click="step++"
            >
                {{ $gettext('Next') }} &rarr;
            </button>

            <button
                v-else
                type="submit"
                class="btn btn-primary btn-lg"
                :disabled="!isValid"
            >
                <slot name="submitButtonText">
                    {{ $gettext('Create Station') }}
                </slot>
            </button>
        </div>
    </div>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref } from "vue";
import { useAdminStationsForm } from "~/components/Admin/Stations/Form/form.ts";
import CountryTimezoneSelect from "~/components/Common/CountryTimezoneSelect.vue";
import { useTranslate } from "~/vendor/gettext.ts";

defineProps<{
    isValid: boolean;
}>();

defineEmits<{
    (e: "switch-to-technical"): void;
}>();

const { $gettext } = useTranslate();
const { form } = storeToRefs(useAdminStationsForm());
const step = ref(1);

const steps = computed(() => [
    $gettext("Identity"),
    $gettext("Location"),
    $gettext("Broadcasting"),
    $gettext("Review"),
]);
</script>
