<template>
    <tab
        id="public_page_player"
        :label="$gettext('Public Page')"
    >
        <form-fieldset>
            <template #label>
                {{ $gettext('Public player') }}
            </template>
            <template #description>
                {{ $gettext('Public page layouts, song requests, and sharing.') }}
            </template>

            <div class="row g-3">
                    <form-group-checkbox
                        id="edit_form_public_page_enable"
                        class="col-md-12"
                        :field="r$.enable_public_page"
                        :label="$gettext('Enable Public Page')"
                        :description="$gettext('Turns the station\'s public page (Web Player) on or off.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_mobile_player_layout"
                        class="col-md-6"
                        :field="r$.backend_config.mobile_player_layout"
                        :options="mobilePlayerLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Mobile Public Player Layout')"
                        :description="$gettext('Hero Cover fills the mobile screen in native app style (default). Compact Classic keeps the compact horizontal card.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_mobile_requests_layout"
                        class="col-md-6"
                        :field="r$.backend_config.mobile_requests_layout"
                        :options="mobileRequestsLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Mobile Song Request Layout')"
                        :description="$gettext('Zero-Scroll Bottom Sheet shows search + shuffle + 3 suggestions (default). Direct Tap uses a minimalist list where tapping a song requests it immediately.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_desktop_player_layout"
                        class="col-md-6"
                        :field="r$.backend_config.desktop_player_layout"
                        :options="desktopPlayerLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Desktop Public Player Layout')"
                        :description="$gettext('Widescreen Split (P1) shows large cover art on the left and controls on the right (default). Studio + History (P2) shows recently played tracks live beside the player.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_desktop_requests_layout"
                        class="col-md-6"
                        :field="r$.backend_config.desktop_requests_layout"
                        :options="desktopRequestsLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Desktop Song Request Layout')"
                        :description="$gettext('2×3 Grid + Surprise (R1) shows 6 suggestions in 2 columns (default). A–Z Index (R2) adds a quick alphabetical bar above the 2-column list.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_public_share_message_preset"
                        class="col-md-6"
                        :field="r$.backend_config.public_share_message_preset"
                        :options="publicSharePresetOptions"
                        stacked
                        radio
                        :label="$gettext('Share Message (Public Player)')"
                        :description="$gettext('Sets the default text used when sharing the public page via the Share button (WhatsApp, Telegram, X, and native mobile share menu).')"
                    />

                    <form-group-field
                        id="edit_form_backend_public_og_description"
                        class="col-md-6"
                        :field="r$.backend_config.public_og_description"
                        :input-attrs="{ maxlength: '240' }"
                        :label="$gettext('Open Graph Card Description (WhatsApp / social media)')"
                        :description="$gettext('Optional. Appears in the preview card when pasting the station link on WhatsApp/social media. If empty, uses the station description.')"
                    />

                    <form-group-field
                        v-if="form.backend_config.public_share_message_preset === 'custom'"
                        id="edit_form_backend_public_share_message_custom"
                        class="col-md-12"
                        :field="r$.backend_config.public_share_message_custom"
                        input-type="textarea"
                        :input-attrs="{ rows: '3', maxlength: '400', placeholder: '🎧 Estou ouvindo agora na {station}: {song}. Ouça comigo ao vivo: {url}' }"
                        :label="$gettext('Frase personalizada de compartilhamento')"
                        :description="$gettext('Available placeholders: {station} (station name), {song} (current song), and {url} (page link).')"
                    />

            </div>
        </form-fieldset>

        <form-fieldset class="mt-3">
            <template #label>
                {{ $gettext('Public player equalizer') }}
            </template>
            <template #description>
                {{ $gettext('Controls the EQ shown on the public page. Listeners can adjust it directly in the player.') }}
            </template>

            <div class="row g-3">
                <form-group-checkbox
                    id="edit_form_backend_public_eq_show_button"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_show_button"
                    :label="$gettext('Show EQ button in player')"
                    :description="$gettext('Disable to hide the EQ button from the public page.')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_eq_enabled"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_enabled"
                    :label="$gettext('EQ enabled by default')"
                    :description="$gettext('Sets whether the equalizer starts active for new listeners.')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_eq_preset"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_preset"
                    :options="eqPresetOptions"
                    stacked
                    radio
                    :label="$gettext('Default EQ preset')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_eq_theme"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_theme"
                    :options="eqThemeOptions"
                    stacked
                    radio
                    :label="$gettext('Default EQ theme')"
                />
            </div>
        </form-fieldset>

        <form-fieldset class="mt-3">
            <template #label>
                {{ $gettext('Play button') }}
            </template>
            <template #description>
                {{ $gettext('Size and color of the main button on the public player.') }}
            </template>

            <div class="row g-3">
                <form-group-multi-check
                    id="edit_form_backend_public_play_button_size"
                    class="col-md-6"
                    :field="r$.backend_config.public_play_button_size"
                    :options="playSizeOptions"
                    stacked
                    radio
                    :label="$gettext('Play button size')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_play_button_color"
                    class="col-md-6"
                    :field="r$.backend_config.public_play_button_color"
                    :options="playColorOptions"
                    stacked
                    radio
                    :label="$gettext('Play button color')"
                />
            </div>
        </form-fieldset>

    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed } from "vue";
import { useAdminStationsForm } from "~/components/Admin/Stations/Form/form.ts";
import Tab from "~/components/Common/Tab.vue";
import FormFieldset from "~/components/Form/FormFieldset.vue";
import FormGroupCheckbox from "~/components/Form/FormGroupCheckbox.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import FormGroupMultiCheck from "~/components/Form/FormGroupMultiCheck.vue";
import { SimpleFormOptionInput } from "~/functions/objectToFormOptions.ts";
import { useTranslate } from "~/vendor/gettext";

const { r$, form } = storeToRefs(useAdminStationsForm());
const { $gettext } = useTranslate();

const desktopPlayerLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Widescreen Split (P1)"), value: "split" },
    { text: $gettext("Studio + Live History (P2)"), value: "studio" },
]);

const desktopRequestsLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Grade 2×3 + Surpresa (R1)"), value: "grid" },
    { text: $gettext("A–Z Index + 2 Columns (R2)"), value: "az" },
]);

const mobileRequestsLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Bottom Sheet — Zero Rolagem (1A)"), value: "sheet" },
    { text: $gettext("Toque Direto — Minimalista (1C)"), value: "minimal" },
]);

const mobilePlayerLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Capa Hero (estilo app nativo)"), value: "hero" },
    { text: $gettext("Compact Classic"), value: "compact" },
]);

const publicSharePresetOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Default: 🎧 I\'m listening now on {station}: [Song]. Listen live with me:"), value: "listening" },
    { text: $gettext("Option 2: 🎧 Now playing on {station}: [Song]. Listen live:"), value: "now_playing" },
    { text: $gettext("Personalizada (definir frase abaixo)"), value: "custom" },
]);

const eqPresetOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Flat"), value: "flat" },
    { text: $gettext("Grave"), value: "bass" },
    { text: $gettext("Voz"), value: "vocal" },
    { text: $gettext("Rock"), value: "rock" },
    { text: $gettext("Dance"), value: "dance" },
    { text: $gettext("Podcast"), value: "podcast" },
    { text: $gettext("Graves & Agudos"), value: "vshape" },
]);

const eqThemeOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Console"), value: "a" },
    { text: $gettext("Neon"), value: "b" },
    { text: $gettext("Rack"), value: "c" },
]);

const playSizeOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Pequeno (72 px)"), value: "small" },
    { text: $gettext("Medium (88 px)"), value: "medium" },
    { text: $gettext("Large (104 px, default)"), value: "large" },
]);

const playColorOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Branco"), value: "white" },
    { text: $gettext("Laranja da fila"), value: "primary" },
]);
</script>
