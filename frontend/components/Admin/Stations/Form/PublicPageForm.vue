<template>
    <tab
        id="public_page_player"
        :label="$gettext('Página Pública')"
    >
        <form-fieldset>
            <template #label>
                {{ $gettext('Player público') }}
            </template>
            <template #description>
                {{ $gettext('Layouts, pedidos e compartilhamento da página pública.') }}
            </template>

            <div class="row g-3">
                    <form-group-checkbox
                        id="edit_form_public_page_enable"
                        class="col-md-12"
                        :field="r$.enable_public_page"
                        :label="$gettext('Ativar Página Pública')"
                        :description="$gettext('Liga ou desliga a página pública (Player Web) da estação.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_mobile_player_layout"
                        class="col-md-6"
                        :field="r$.backend_config.mobile_player_layout"
                        :options="mobilePlayerLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Layout do Player Público no Celular')"
                        :description="$gettext('Capa Hero preenche a tela do celular em estilo app nativo (padrão). Clássico compacto mantém o cartão horizontal reduzido.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_mobile_requests_layout"
                        class="col-md-6"
                        :field="r$.backend_config.mobile_requests_layout"
                        :options="mobileRequestsLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Layout de Pedir Música no Celular')"
                        :description="$gettext('Bottom Sheet Zero Rolagem exibe busca + sorteio + 3 sugestões (padrão). Toque Direto usa lista minimalista onde tocar na música já pede.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_desktop_player_layout"
                        class="col-md-6"
                        :field="r$.backend_config.desktop_player_layout"
                        :options="desktopPlayerLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Layout do Player Público no Desktop')"
                        :description="$gettext('Widescreen Split (P1) exibe capa grande à esquerda e controles à direita (padrão). Studio + Histórico (P2) mostra as últimas tocadas ao vivo ao lado do player.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_desktop_requests_layout"
                        class="col-md-6"
                        :field="r$.backend_config.desktop_requests_layout"
                        :options="desktopRequestsLayoutOptions"
                        stacked
                        radio
                        :label="$gettext('Layout de Pedir Música no Desktop')"
                        :description="$gettext('Grade 2×3 + Surpresa (R1) mostra 6 sugestões em 2 colunas (padrão). Índice A–Z (R2) adiciona barra alfabética rápida acima da lista em 2 colunas.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_public_share_message_preset"
                        class="col-md-6"
                        :field="r$.backend_config.public_share_message_preset"
                        :options="publicSharePresetOptions"
                        stacked
                        radio
                        :label="$gettext('Frase de Compartilhamento (Player Público)')"
                        :description="$gettext('Define o texto padrão usado ao compartilhar a página pública pelo botão Compartilhar (WhatsApp, Telegram, X e menu nativo do celular).')"
                    />

                    <form-group-field
                        id="edit_form_backend_public_og_description"
                        class="col-md-6"
                        :field="r$.backend_config.public_og_description"
                        :input-attrs="{ maxlength: '240' }"
                        :label="$gettext('Descrição do cartão Open Graph (WhatsApp / redes)')"
                        :description="$gettext('Opcional. Aparece no cartão de prévia ao colar o link da rádio no WhatsApp/redes. Se vazio, usa a descrição da estação.')"
                    />

                    <form-group-field
                        v-if="form.backend_config.public_share_message_preset === 'custom'"
                        id="edit_form_backend_public_share_message_custom"
                        class="col-md-12"
                        :field="r$.backend_config.public_share_message_custom"
                        input-type="textarea"
                        :input-attrs="{ rows: '3', maxlength: '400', placeholder: '🎧 Estou ouvindo agora na {station}: {song}. Ouça comigo ao vivo: {url}' }"
                        :label="$gettext('Frase personalizada de compartilhamento')"
                        :description="$gettext('Placeholders disponíveis: {station} (nome da rádio), {song} (música atual) e {url} (link da página).')"
                    />

            </div>
        </form-fieldset>

        <form-fieldset class="mt-3">
            <template #label>
                {{ $gettext('Equalizador no player público') }}
            </template>
            <template #description>
                {{ $gettext('Controla o EQ exibido na página pública. O ouvinte pode alterar no próprio player.') }}
            </template>

            <div class="row g-3">
                <form-group-checkbox
                    id="edit_form_backend_public_eq_show_button"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_show_button"
                    :label="$gettext('Mostrar botão EQ no player')"
                    :description="$gettext('Desative para esconder o botão EQ da página pública.')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_eq_enabled"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_enabled"
                    :label="$gettext('EQ ligado por padrão')"
                    :description="$gettext('Define se o equalizador começa ativo para novos ouvintes.')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_eq_preset"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_preset"
                    :options="eqPresetOptions"
                    stacked
                    radio
                    :label="$gettext('Preset padrão do EQ')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_eq_theme"
                    class="col-md-6"
                    :field="r$.backend_config.public_eq_theme"
                    :options="eqThemeOptions"
                    stacked
                    radio
                    :label="$gettext('Tema padrão do EQ')"
                />
            </div>
        </form-fieldset>

        <form-fieldset class="mt-3">
            <template #label>
                {{ $gettext('Botão de play') }}
            </template>
            <template #description>
                {{ $gettext('Tamanho e cor do botão principal do player público.') }}
            </template>

            <div class="row g-3">
                <form-group-multi-check
                    id="edit_form_backend_public_play_button_size"
                    class="col-md-6"
                    :field="r$.backend_config.public_play_button_size"
                    :options="playSizeOptions"
                    stacked
                    radio
                    :label="$gettext('Tamanho do botão de play')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_play_button_color"
                    class="col-md-6"
                    :field="r$.backend_config.public_play_button_color"
                    :options="playColorOptions"
                    stacked
                    radio
                    :label="$gettext('Cor do botão de play')"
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
    { text: $gettext("Studio + Histórico ao vivo (P2)"), value: "studio" },
]);

const desktopRequestsLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Grade 2×3 + Surpresa (R1)"), value: "grid" },
    { text: $gettext("Índice A–Z + 2 Colunas (R2)"), value: "az" },
]);

const mobileRequestsLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Bottom Sheet — Zero Rolagem (1A)"), value: "sheet" },
    { text: $gettext("Toque Direto — Minimalista (1C)"), value: "minimal" },
]);

const mobilePlayerLayoutOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Capa Hero (estilo app nativo)"), value: "hero" },
    { text: $gettext("Clássico compacto"), value: "compact" },
]);

const publicSharePresetOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Padrão: 🎧 Estou ouvindo agora na {rádio}: [Música]. Ouça comigo ao vivo:"), value: "listening" },
    { text: $gettext("Opção 2: 🎧 Tocando agora na {rádio}: [Música]. Ouça ao vivo:"), value: "now_playing" },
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
    { text: $gettext("Médio (88 px)"), value: "medium" },
    { text: $gettext("Grande (104 px, padrão)"), value: "large" },
]);

const playColorOptions = computed<SimpleFormOptionInput>(() => [
    { text: $gettext("Branco"), value: "white" },
    { text: $gettext("Laranja da fila"), value: "primary" },
]);
</script>
