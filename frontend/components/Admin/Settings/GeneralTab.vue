<template>
    <tab
        :label="$gettext('Settings')"
        :item-header-class="tabClass"
    >
        <form-fieldset>
            <div class="row g-3">
                <form-group-field
                    id="edit_form_base_url"
                    class="col-md-6"
                    :field="r$.base_url"
                    input-type="url"
                    :label="$gettext('Site Base URL')"
                    :description="$gettext('The base URL where this service is located. Use either the external IP address or fully-qualified domain name (if one exists) pointing to this server.')"
                />

                <form-group-field
                    id="edit_form_instance_name"
                    class="col-md-6"
                    :field="r$.instance_name"
                    :label="$gettext('MCast Instance Name')"
                    :description="$gettext('This name will appear as a sub-header next to the MCast logo, to help identify this server.')"
                />

                <form-group-checkbox
                    id="edit_form_prefer_browser_url"
                    class="col-md-6"
                    :field="r$.prefer_browser_url"
                    :label="$gettext('Prefer Browser URL (If Available)')"
                >
                    <template #description>
                        {{
                            $gettext('If this setting is set to "Yes", the browser URL will be used instead of the base URL when it\'s available. Set to "No" to always use the base URL.')
                        }}
                    </template>
                </form-group-checkbox>

                <form-group-checkbox
                    id="edit_form_use_radio_proxy"
                    class="col-md-6"
                    :field="r$.use_radio_proxy"
                    :label="$gettext('Use Web Proxy for Radio')"
                    :description="$gettext('By default, radio stations broadcast on their own ports (i.e. 8000). If you\'re using a service like CloudFlare or accessing your radio station by SSL, you should enable this feature, which routes all radio through the web ports (80 and 443).')"
                />

                <form-group-field
                    id="edit_form_history_keep_days"
                    class="col-md-6"
                    :field="r$.history_keep_days"
                    :label="$gettext('Days of Playback History to Keep')"
                    :description="$gettext('Set longer to preserve more playback history and listener metadata for stations. Set shorter to save disk space.')"
                >
                    <template #default="{id, model}">
                        <radio-with-custom-number
                            :id="id"
                            v-model="model.$model"
                            :options="historyKeepDaysOptions"
                        />
                    </template>
                </form-group-field>

                <form-group-checkbox
                    id="edit_form_enable_static_nowplaying"
                    class="col-md-6"
                    :field="r$.enable_static_nowplaying"
                    :label="$gettext('Use High-Performance Now Playing Updates')"
                    :description="$gettext('Uses either Websockets, Server-Sent Events (SSE) or static JSON files to serve Now Playing data on public pages. This improves performance, especially with large listener volume. Disable this if you are encountering problems with the service or use multiple URLs to serve your public pages.')"
                />

                <form-group-checkbox
                    id="edit_form_enable_podcasts"
                    class="col-md-6"
                    :field="r$.enable_podcasts"
                    :label="$gettext('Enable Podcasts System-Wide')"
                    :description="$gettext('Allow stations on this server to enable and publish Podcasts. Disabled by default.')"
                />

                <form-group-checkbox
                    id="edit_form_enable_playlist_groups"
                    class="col-md-6"
                    :field="r$.enable_playlist_groups"
                    :label="$gettext('Habilitar Grupos de Playlists no Sistema')"
                    :description="$gettext('Permite que as estações ativem e utilizem a aba Grupos de Playlists. Desativado por padrão.')"
                />

                <form-group-checkbox
                    id="edit_form_show_station_streams_public_cards"
                    class="col-md-6"
                    :field="r$.show_station_streams_public_cards"
                    :label="$gettext('Show Streams & Public Pages Cards on Station Panel')"
                    :description="$gettext('Display the Streams and Public Pages summary cards at the bottom of the station overview. Disabled by default for a cleaner console.')"
                />

                <div class="col-md-6">
                    <label for="mcast_clock_style_select" class="form-label fw-semibold">
                        {{ $gettext('Estilo do Relógio no Menu Lateral') }}
                    </label>
                    <select
                        id="mcast_clock_style_select"
                        v-model="clockStyle"
                        class="form-select"
                        @change="onClockStyleChange"
                    >
                        <option value="minimal">
                            {{ $gettext('Broadcast Minimal (Padrão)') }}
                        </option>
                        <option value="studio_led">
                            {{ $gettext('Studio LED') }}
                        </option>
                        <option value="compact_pill">
                            {{ $gettext('Compact Pill') }}
                        </option>
                    </select>
                    <div class="form-text">
                        {{ $gettext('Define o visual do relógio da estação exibido no menu lateral.') }}
                    </div>
                </div>
            </div>
        </form-fieldset>

        <form-fieldset>
            <template #label>
                {{ $gettext('Processamento de Áudio') }}
            </template>

            <div class="row g-3">
                <form-group-checkbox
                    id="edit_form_enable_master_me"
                    class="col-md-6"
                    :field="r$.enable_master_me"
                    :label="$gettext('Ativar Processador de Áudio Master Me')"
                    :description="$gettext('Quando desativado, a aba Master Me fica oculta em Processador de Áudio das estações (Stereo Tool continua como padrão quando o Clive estiver desligado).')"
                />
            </div>
        </form-fieldset>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref } from "vue";
import { useAdminSettingsForm } from "~/components/Admin/Settings/form.ts";
import RadioWithCustomNumber from "~/components/Common/RadioWithCustomNumber.vue";
import Tab from "~/components/Common/Tab.vue";
import FormFieldset from "~/components/Form/FormFieldset.vue";
import FormGroupCheckbox from "~/components/Form/FormGroupCheckbox.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";
import { useTranslate } from "~/vendor/gettext";

const { r$ } = storeToRefs(useAdminSettingsForm());

const tabClass = useFormTabClass(computed(() => r$.value.$groups.generalTab));

const { $gettext } = useTranslate();

const CLOCK_STORAGE_KEY = "mcast_clock_style";
const clockStyle = ref<string>(
    (() => {
        try {
            return window.localStorage.getItem(CLOCK_STORAGE_KEY) || "minimal";
        } catch {
            return "minimal";
        }
    })(),
);

const onClockStyleChange = () => {
    try {
        window.localStorage.setItem(CLOCK_STORAGE_KEY, clockStyle.value);
        window.dispatchEvent(new CustomEvent("mcast:clock-style-changed"));
    } catch {
        // ignore storage errors
    }
};

const historyKeepDaysOptions = computed(() => {
    return [
        {
            value: 14,
            text: $gettext("Last 14 Days"),
        },
        {
            value: 30,
            text: $gettext("Last 30 Days"),
        },
        {
            value: 60,
            text: $gettext("Last 60 Days"),
        },
        {
            value: 365,
            text: $gettext("Last Year"),
        },
        {
            value: 730,
            text: $gettext("Last 2 Years"),
        },
        {
            value: 0,
            text: $gettext("Indefinitely"),
        },
    ];
});
</script>
