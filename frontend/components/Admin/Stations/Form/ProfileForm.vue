<template>
    <tab
        :label="$gettext('Profile')"
        :item-header-class="tabClass"
    >
        <div class="d-flex flex-column gap-4">
            <!-- Section 1: Main Identity -->
            <div class="p-3 p-md-4 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                    <h4 class="h6 fw-bold mb-1">{{ $gettext('Main Information') }}</h4>
                    <p class="small text-body-secondary mb-0">
                        {{ $gettext('How your station appears in the public player, directories, and apps.') }}
                    </p>
                </div>

                <div class="row g-3">
                    <form-group-field
                        id="edit_form_name"
                        class="col-md-6"
                        :field="r$.name"
                        :label="$gettext('Name')"
                    />

                    <form-group-field
                        id="edit_form_genre"
                        class="col-md-6"
                        :field="r$.genre"
                        :label="$gettext('Genre')"
                    >
                        <template #description>
                            {{ $gettext('The primary genre this station plays, such as "rock", "electronic", or "talk".') }}
                        </template>
                    </form-group-field>

                    <form-group-field
                        id="edit_form_description"
                        class="col-md-6"
                        :field="r$.description"
                        :label="$gettext('Description')"
                    />

                    <form-group-field
                        id="edit_form_url"
                        class="col-md-6"
                        :field="r$.url"
                        input-type="url"
                        :label="$gettext('Web Site URL')"
                        :description="$gettext('Note: This should be the public-facing homepage of the radio station, not the MCast URL. It will be included in broadcast details.')"
                    />
                </div>
            </div>

            <!-- Section 2: Region, Timezone & History Pills -->
            <div class="p-3 p-md-4 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                    <h4 class="h6 fw-bold mb-1">{{ $gettext('Region, Timezone & History') }}</h4>
                    <p class="small text-body-secondary mb-0">
                        {{ $gettext('Sets the schedule clock and how many recent songs appear in the player.') }}
                    </p>
                </div>

                <div class="row g-3">
                    <div class="col-12">
                        <country-timezone-select
                            id="edit_form_timezone"
                            v-model="form.timezone"
                        />
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold d-block mb-2">
                            {{ $gettext('Number of Visible Recent Songs') }}
                        </label>
                        <div class="d-inline-flex flex-wrap gap-1 p-1 rounded-3 border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <button
                                v-for="opt in historyItemsOptions"
                                :key="opt.value"
                                type="button"
                                class="btn btn-sm border-0 fw-semibold px-3"
                                :style="form.api_history_items === opt.value
                                    ? 'background: var(--mc-primary); color: #fff; border-radius: 8px;'
                                    : 'background: transparent; color: var(--mc-muted); border-radius: 8px;'"
                                @click="form.api_history_items = opt.value"
                            >
                                {{ opt.text }}
                            </button>
                        </div>
                        <div class="form-text mt-1">
                            {{ $gettext('Customize the number of songs that will appear in the "Song History" section for this station and in all public APIs.') }}
                        </div>
                    </div>

                    <div v-if="form.backend_config" class="col-md-6">
                        <label for="edit_form_station_language" class="form-label fw-semibold">
                            {{ $gettext('Station Language') }}
                        </label>
                        <select
                            id="edit_form_station_language"
                            :value="(form.backend_config as any).station_language || 'pt-BR'"
                            class="form-select"
                            @change="(e: any) => { (form.backend_config as any).station_language = e.target.value; }"
                        >
                            <option value="pt-BR">Português (Brasil)</option>
                            <option value="en-US">English (US)</option>
                            <option value="es-ES">Español</option>
                        </select>
                        <div class="form-text mt-1">
                            {{ $gettext('Language used for the station public website, live chat, AI announcers, and weather/traffic bulletins (independent of admin panel language).') }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Station Features -->
            <div class="p-3 p-md-4 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                    <h4 class="h6 fw-bold mb-1">{{ $gettext('Features & Public Player') }}</h4>
                    <p class="small text-body-secondary mb-0">
                        {{ $gettext('Enable or disable features available to your listeners.') }}
                    </p>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_public_page"
                                :field="r$.enable_public_page"
                                :label="$gettext('Enable Public Pages')"
                                :description="$gettext('Allows listeners without logging in to access this station\'s public pages (Player, Requests, On-Demand, etc.).')"
                            />
                        </div>
                    </div>

                    <div v-if="!form.enable_public_page" class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_public_api"
                                :field="r$.enable_public_api"
                                :label="$gettext('Enable Public APIs')"
                                :description="$gettext('Allow non-authenticated users to see public-facing APIs even when public pages are disabled.')"
                            />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_on_demand"
                                :field="r$.enable_on_demand"
                                :label="$gettext('Enable On-Demand Streaming')"
                                :description="$gettext('If enabled, music from playlists with on-demand streaming enabled will be available to stream via a specialized public page.')"
                            />
                        </div>
                    </div>

                    <div v-if="form.enable_on_demand" class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_on_demand_download"
                                :field="r$.enable_on_demand_download"
                                :label="$gettext('Enable Downloads on On-Demand Page')"
                                :description="$gettext('If enabled, a download button will also be present on the public &quot;On-Demand&quot; page.')"
                            />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_podcasts"
                                :field="r$.enable_podcasts"
                                :label="$gettext('Enable Podcasts for this Station')"
                                :description="$gettext('Show the Podcasts section and public Podcasts page for this station (requires Podcasts enabled in System Settings).')"
                            />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_playlist_groups"
                                :field="r$.enable_playlist_groups"
                                :label="$gettext('Enable Playlist Groups on this Station')"
                                :description="$gettext('Shows the Playlist Groups tab in playlist management (requires Playlist Groups enabled in Administration › System Settings).')"
                            />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_master_me"
                                :field="r$.enable_master_me"
                                :label="$gettext('Enable Master Me Audio Processor on this Station')"
                                :description="$gettext('Shows the Master Me tab in Audio Processor for this station (requires Master Me enabled in Administration › System Settings).')"
                            />
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="p-3 rounded-3 border h-100" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                            <form-group-checkbox
                                id="edit_form_enable_public_next_song"
                                :field="r$.enable_public_next_song"
                                :label="$gettext('Show Next Song on Public Page')"
                                :description="$gettext('Displays the upcoming track on the Public Player and Station Website. Note: in some countries (e.g. US/DMCA), pre-announcing upcoming tracks may have legal restrictions. Disabled by default.')"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- Section 4: Collapsible Technical Options (URL Stub) -->
            <div class="p-3 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div>
                        <span class="fw-semibold small">{{ $gettext('Technical Options (Short URL)') }}</span>
                        <span class="badge ms-2" style="background: var(--mc-primary-soft); color: var(--mc-primary); font-size: 0.68rem;">
                            {{ $gettext('Opcional') }}
                        </span>
                    </div>
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        @click="showAdvanced = !showAdvanced"
                    >
                        {{ showAdvanced ? $gettext('Ocultar ▴') : $gettext('Mostrar ▾') }}
                    </button>
                </div>

                <div v-if="showAdvanced" class="mt-3 pt-3 border-top" style="border-color: var(--mc-border) !important;">
                    <form-group-field
                        id="edit_form_short_name"
                        :field="r$.short_name"
                        :label="$gettext('URL Stub')"
                    >
                        <template #description>
                            {{ $gettext('Optionally specify a short URL-friendly name, such as "my_station_name", that will be used in this station\'s URLs. Leave this field blank to automatically create one based on the station name.') }}
                        </template>
                    </form-group-field>
                </div>
            </div>

            <div class="p-3 p-md-4 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                <div class="mb-3 pb-2 border-bottom" style="border-color: var(--mc-border) !important;">
                    <h4 class="h6 fw-bold mb-1">{{ $gettext('Monitoramento do dashboard') }}</h4>
                    <p class="small text-body-secondary mb-0">
                        {{ $gettext('Countdown timer shown on the "On Air" card during the final seconds of a song.') }}
                    </p>
                </div>

                <div class="row g-3">
                    <form-group-checkbox
                        id="edit_form_backend_dashboard_countdown_enabled"
                        class="col-md-4"
                        :field="r$.backend_config.dashboard_countdown_enabled"
                        :label="$gettext('Ativar contador no card “No ar”')"
                        :description="$gettext('Ative ou desative o contador regressivo.')"
                    />
                    <form-group-field
                        id="edit_form_backend_dashboard_countdown_seconds"
                        class="col-md-4"
                        :field="r$.backend_config.dashboard_countdown_seconds"
                        input-type="number"
                        :input-attrs="{ min: '5', max: '99' }"
                        :label="$gettext('Final seconds (5 to 99)')"
                        :description="$gettext('Default: 30 seconds.')"
                    />
                    <form-group-multi-check
                        id="edit_form_backend_dashboard_countdown_color"
                        class="col-md-4"
                        :field="r$.backend_config.dashboard_countdown_color"
                        :options="countdownColorOptions"
                        stacked
                        radio
                        :label="$gettext('Cor do contador')"
                    />
                    <form-group-checkbox
                        id="edit_form_backend_dashboard_countdown_frame_enabled"
                        class="col-md-4"
                        :field="r$.backend_config.dashboard_countdown_frame_enabled"
                        :label="$gettext('Mostrar quadro em volta')"
                        :description="$gettext('Off by default.')"
                    />
                    <form-group-multi-check
                        id="edit_form_backend_dashboard_countdown_size"
                        class="col-md-4"
                        :field="r$.backend_config.dashboard_countdown_size"
                        :options="countdownSizeOptions"
                        stacked
                        radio
                        :label="$gettext('Tamanho do contador')"
                    />
                </div>
            </div>
        </div>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref, watch } from "vue";
import { useAdminStationsForm } from "~/components/Admin/Stations/Form/form.ts";
import CountryTimezoneSelect from "~/components/Common/CountryTimezoneSelect.vue";
import Tab from "~/components/Common/Tab.vue";
import FormGroupCheckbox from "~/components/Form/FormGroupCheckbox.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import FormGroupMultiCheck from "~/components/Form/FormGroupMultiCheck.vue";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";
import { useTranslate } from "~/vendor/gettext";

defineProps<{
    timezones: Record<string, string>;
}>();

const { r$, form } = storeToRefs(useAdminStationsForm());
const showAdvanced = ref(false);

watch(
    () => form.value.enable_on_demand,
    (newVal, oldVal) => {
        if (newVal === true && oldVal === false) {
            form.value.enable_on_demand_download = false;
        }
    }
);

const tabClass = useFormTabClass(computed(() => r$.value.$groups.profileTab));

const { $gettext } = useTranslate();

const countdownColorOptions = computed(() => [
    { text: $gettext("Branco"), value: "white" },
    { text: $gettext("Vermelho"), value: "red" },
]);

const countdownSizeOptions = computed(() => [
    { text: $gettext("Pequeno"), value: "small" },
    { text: $gettext("Medium"), value: "medium" },
    { text: $gettext("Grande"), value: "large" },
]);

const historyItemsOptions = computed(() => {
    return [
        {
            text: $gettext("Disabled"),
            value: 0,
        },
        { text: "1", value: 1 },
        { text: "5", value: 5 },
        { text: "10", value: 10 },
        { text: "15", value: 15 },
    ];
});
</script>
