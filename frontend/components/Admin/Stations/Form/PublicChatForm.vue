<template>
    <tab
        id="public_chat"
        :label="$gettext('Live Chat')"
        :item-header-class="tabClass"
    >
        <form-fieldset>
            <template #label>
                {{ $gettext('Live Chat on Public Page') }}
            </template>
            <template #description>
                {{
                    $gettext('Allows listeners to chat live on the station\'s public page, with rule + AI moderation, anti-flood, and optional AI announcer participation.')
                }}
            </template>

            <div class="row g-3 mb-3">
                <form-group-checkbox
                    id="edit_form_backend_public_chat_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_enabled"
                    :label="$gettext('Enable Live Chat on Public Page')"
                    :description="$gettext('Shows the chat to listeners on the public player and enables the moderation panel in the station sidebar.')"
                />
            </div>

            <div
                v-if="form.backend_config.public_chat_enabled"
                class="row g-3"
            >
                <form-group-multi-check
                    id="edit_form_backend_public_chat_desktop_layout"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_desktop_layout"
                    :options="desktopLayoutOptions"
                    stacked
                    radio
                    :label="$gettext('Layout do Chat no Desktop')"
                    :description="$gettext('Drawer starts open and can be minimized/reopened with the 💬 button (default). Docked beside keeps chat always visible next to the player.')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_chat_mobile_layout"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_mobile_layout"
                    :options="mobileLayoutOptions"
                    stacked
                    radio
                    :label="$gettext('Layout do Chat no Celular')"
                    :description="$gettext('Bottom Sheet opens over the player without interrupting audio (default). Embedded displays the chat directly below the player.')"
                />

                <form-group-field
                    id="edit_form_backend_public_chat_slowmode_seconds"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_slowmode_seconds"
                    input-type="number"
                    :input-attrs="{ min: '0', max: '60' }"
                    :label="$gettext('Intervalo anti-flood / slow-mode (segundos)')"
                    :description="$gettext('Minimum time between messages from the same listener (0 = no limit, default: 5s).')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_chat_show_request_events"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_show_request_events"
                    :label="$gettext('Show Song Request notices in chat')"
                    :description="$gettext('Automatically posts a subtle notice in chat when a listener submits an approved request.')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_chat_schedule_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_schedule_enabled"
                    :label="$gettext('Restrict chat operating hours')"
                    :description="$gettext('When enabled, automatically closes message sending outside the configured time window (e.g., overnight).')"
                />

                <template v-if="form.backend_config.public_chat_schedule_enabled">
                    <form-group-field
                        id="edit_form_backend_public_chat_schedule_start"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_schedule_start"
                        input-type="time"
                        :label="$gettext('Chat opening time')"
                    />

                    <form-group-field
                        id="edit_form_backend_public_chat_schedule_end"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_schedule_end"
                        input-type="time"
                        :label="$gettext('Closing time (00:00 = midnight)')"
                    />
                </template>
                <form-group-checkbox
                    id="edit_form_backend_public_chat_ai_moderation_enabled"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_ai_moderation_enabled"
                    :label="$gettext('Smart AI Moderation (DeepSeek)')"
                    :description="$gettext('Analyzes messages beyond keywords to block harassment, disguised puns, and spam before going live.')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_chat_ai_host_enabled"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_ai_host_enabled"
                    :label="$gettext('Agente Locutor IA conversando no chat')"
                    :description="$gettext('O locutor IA no ar interage de forma divertida e acolhedora com os ouvintes no chat (requer chave DeepSeek configurada).')"
                />

                <template v-if="form.backend_config.public_chat_ai_host_enabled">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold d-block mb-2">
                            {{ $gettext('Nome do agente/moderador IA no chat') }}
                        </label>
                        <div class="d-flex flex-column gap-2">
                            <div class="form-check">
                                <input
                                    id="chat_ai_host_mode_on_air"
                                    v-model="aiHostNameMode"
                                    type="radio"
                                    value="on_air"
                                    class="form-check-input"
                                >
                                <label class="form-check-label" for="chat_ai_host_mode_on_air">
                                    {{ $gettext('Usar o locutor IA da hora (no ar)') }}
                                </label>
                            </div>
                            <div class="form-check">
                                <input
                                    id="chat_ai_host_mode_custom"
                                    v-model="aiHostNameMode"
                                    type="radio"
                                    value="custom"
                                    class="form-check-input"
                                >
                                <label class="form-check-label" for="chat_ai_host_mode_custom">
                                    {{ $gettext('Usar um nome fixo personalizado') }}
                                </label>
                            </div>
                        </div>
                        <div v-if="aiHostNameMode === 'custom'" class="mt-2">
                            <form-group-field
                                id="edit_form_backend_public_chat_ai_host_name"
                                :field="r$.backend_config.public_chat_ai_host_name"
                                :input-attrs="{ maxlength: '40', placeholder: 'Ex.: Assistente 95+' }"
                                :label="$gettext('Nome personalizado da IA no chat')"
                            />
                        </div>
                    </div>

                    <form-group-field
                        id="edit_form_backend_public_chat_ai_host_cooldown_seconds"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_cooldown_seconds"
                        input-type="number"
                        :input-attrs="{ min: '15', max: '600' }"
                        :label="$gettext('Minimum interval between AI chat replies (seconds)')"
                        :description="$gettext('Cooldown between automatic AI announcer chat replies so conversation isn\'t flooded (default: 45s).')"
                    />

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="edit_form_backend_public_chat_ai_host_mode">
                            {{ $gettext('AI participation mode') }}
                        </label>
                        <select
                            id="edit_form_backend_public_chat_ai_host_mode"
                            v-model="form.backend_config.public_chat_ai_host_mode"
                            class="form-select"
                        >
                            <option value="mentions">{{ $gettext('Only when mentioned (@ or name)') }}</option>
                            <option value="reactive">{{ $gettext('Reativa — responde mensagens') }}</option>
                            <option value="participatory">{{ $gettext('Participativa — conversa mais') }}</option>
                        </select>
                        <div class="form-text">
                            {{ $gettext('Participativa permite respostas um pouco mais longas e perguntas de acompanhamento.') }}
                        </div>
                    </div>

                    <div class="col-12 mt-2">
                        <form-group-checkbox
                            id="edit_form_backend_public_chat_require_email_verification"
                            :field="r$.backend_config.public_chat_require_email_verification"
                            :label="$gettext('Require email verification for new chat accounts')"
                            :description="$gettext('When enabled (requires SMTP configured), new accounts can log in but can only send messages and react after confirming the emailed link. Existing accounts remain verified.')"
                        />
                    </div>

                    <form-group-field
                        id="edit_form_backend_public_chat_ai_host_chance_pct"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_chance_pct"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '100' }"
                        :label="$gettext('Chance de responder cada mensagem (%)')"
                        :description="$gettext('100 = replies whenever cooldown allows; lower values make conversation more spontaneous.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_public_chat_ai_host_news_enabled"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_news_enabled"
                        :label="$gettext('Discuss daily news in chat')"
                        :description="$gettext('Uses configured news sources; cites only the summary without URLs and respects the interval below.')"
                    />

                    <form-group-field
                        v-if="form.backend_config.public_chat_ai_host_news_enabled"
                        id="edit_form_backend_public_chat_ai_host_news_cooldown_minutes"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_news_cooldown_minutes"
                        input-type="number"
                        :input-attrs="{ min: '15', max: '1440' }"
                        :label="$gettext('Minimum interval between news in chat (minutes)')"
                        :description="$gettext('Default: 120 minutes. Avoids turning the chat into a news broadcast.')"
                    />
                </template>

                <form-group-multi-check
                    id="edit_form_backend_public_chat_broadcast_ai_mode"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_broadcast_ai_mode"
                    :options="broadcastAiModeOptions"
                    stacked
                    radio
                    :label="$gettext('Send on-air voiceover to chat')"
                    :description="$gettext('Automatically posts the on-air AI announcer speech in chat (text, audio player, or both).')"
                />

                <form-group-field
                    v-if="form.backend_config.public_chat_broadcast_ai_mode !== 'off'"
                    id="edit_form_backend_public_chat_broadcast_ai_delay_seconds"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_broadcast_ai_delay_seconds"
                    input-type="number"
                    :input-attrs="{ min: '0', max: '120' }"
                    :label="$gettext('Delay before posting voiceover to chat (seconds)')"
                    :description="$gettext('Compensates for streaming delay so the message/audio appears in chat right when the listener hears it (default: 15s).')"
                />
                <form-group-field
                    id="edit_form_backend_public_chat_account_button_label"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_account_button_label"
                    :input-attrs="{ maxlength: '32', placeholder: 'Acessar Conta' }"
                    :label="$gettext('Chat account button label')"
                    :description="$gettext('Text displayed for visitors to create or sign in to their chat account (default: Sign In).')"
                />

                <div class="col-12 mt-4">
                    <h4 class="h6 mb-1">{{ $gettext('Comando oculto no chat') }}</h4>
                    <p class="small text-body-secondary mb-2">
                        {{ $gettext('Allows VIP/Ambassador listeners to use a command hidden from public chat that places a song at the front of the queue. Chat only shows the confirmation emoji.') }}
                    </p>
                </div>

                <form-group-checkbox
                    id="edit_form_backend_public_chat_hidden_commands_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_hidden_commands_enabled"
                    :label="$gettext('Ativar comando oculto de furar fila')"
                    :description="$gettext('Off by default. Only authenticated accounts with VIP or Ambassador status can use it.')"
                />

                <div
                    v-if="form.backend_config.public_chat_hidden_commands_enabled"
                    class="row g-3"
                >
                    <form-group-field
                        id="edit_form_backend_public_chat_hidden_command"
                        class="col-md-4"
                        :field="r$.backend_config.public_chat_hidden_command"
                        :input-attrs="{ maxlength: '24', placeholder: 'furafila' }"
                        :label="$gettext('Nome do comando')"
                        :description="$gettext('Without the slash. E.g.: playnext → /playnext Artist Song.')"
                    />
                    <form-group-field
                        id="edit_form_backend_public_chat_hidden_command_emoji"
                        class="col-md-2"
                        :field="r$.backend_config.public_chat_hidden_command_emoji"
                        :input-attrs="{ maxlength: '8', placeholder: '👍' }"
                        :label="$gettext('Emoji de sucesso')"
                    />
                    <form-group-field
                        id="edit_form_backend_public_chat_hidden_command_failure_emoji"
                        class="col-md-2"
                        :field="r$.backend_config.public_chat_hidden_command_failure_emoji"
                        :input-attrs="{ maxlength: '8', placeholder: '👎' }"
                        :label="$gettext('Emoji de falha')"
                    />
                    <form-group-field
                        id="edit_form_backend_public_chat_hidden_command_cooldown_seconds"
                        class="col-md-4"
                        :field="r$.backend_config.public_chat_hidden_command_cooldown_seconds"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '3600' }"
                        :label="$gettext('Cooldown por conta (segundos)')"
                        :description="$gettext('0 = no limit. Default: 30s.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_public_chat_hidden_command_announce_on_air"
                        class="col-md-12"
                        :field="r$.backend_config.public_chat_hidden_command_announce_on_air"
                        :label="$gettext('Anunciar no ar como pedido especial')"
                        :description="$gettext('When the song plays, the AI announcer introduces it as a special request and mentions the listener who used the command.')"
                    />

                    <form-group-select
                        id="edit_form_backend_public_chat_hidden_command_response_source"
                        class="col-md-4"
                        :field="r$.backend_config.public_chat_hidden_command_response_source"
                        :options="hiddenCommandSourceOptions"
                        :label="$gettext('Quem responde')"
                        :description="$gettext('Locutor IA publica como o locutor no ar (com selo NO AR); Sistema publica uma mensagem neutra.')"
                    />
                    <form-group-select
                        id="edit_form_backend_public_chat_hidden_command_success_mode"
                        class="col-md-3"
                        :field="r$.backend_config.public_chat_hidden_command_success_mode"
                        :options="hiddenCommandResponseOptions"
                        :label="$gettext('Confirmation')"
                    />
                    <form-group-field
                        v-if="form.backend_config.public_chat_hidden_command_success_mode !== 'emoji'"
                        id="edit_form_backend_public_chat_hidden_command_success_text"
                        class="col-md-9"
                        :field="r$.backend_config.public_chat_hidden_command_success_text"
                        :input-attrs="{ maxlength: '200', placeholder: 'Toca agora: {artist} - {title}' }"
                        :label="$gettext('Confirmation text')"
                        :description="$gettext('Placeholders: {artist}, {title}, {song}, {emoji}.')"
                    />

                    <form-group-select
                        id="edit_form_backend_public_chat_hidden_command_failure_mode"
                        class="col-md-3"
                        :field="r$.backend_config.public_chat_hidden_command_failure_mode"
                        :options="hiddenCommandResponseOptions"
                        :label="$gettext('Denial')"
                    />
                    <form-group-field
                        v-if="form.backend_config.public_chat_hidden_command_failure_mode !== 'emoji'"
                        id="edit_form_backend_public_chat_hidden_command_failure_text"
                        class="col-md-9"
                        :field="r$.backend_config.public_chat_hidden_command_failure_text"
                        :input-attrs="{ maxlength: '200', placeholder: 'Não encontrei essa música.' }"
                        :label="$gettext('Denial text')"
                        :description="$gettext('Deixe vazio para usar apenas o emoji.')"
                    />
                </div>
            </div>
        </form-fieldset>
    </tab>
</template>

<script setup lang="ts">
import { storeToRefs } from "pinia";
import { computed, ref, watch } from "vue";
import { useAdminStationsForm } from "~/components/Admin/Stations/Form/form.ts";
import Tab from "~/components/Common/Tab.vue";
import FormFieldset from "~/components/Form/FormFieldset.vue";
import FormGroupCheckbox from "~/components/Form/FormGroupCheckbox.vue";
import FormGroupField from "~/components/Form/FormGroupField.vue";
import FormGroupMultiCheck from "~/components/Form/FormGroupMultiCheck.vue";
import FormGroupSelect from "~/components/Form/FormGroupSelect.vue";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const { $gettext } = useTranslate();
const { r$, form } = storeToRefs(useAdminStationsForm());

const tabClass = useFormTabClass(
    computed(() => r$.value.$groups.publicChatTab),
);

const aiHostNameMode = ref<"on_air" | "custom">(
    (form.value.backend_config.public_chat_ai_host_name || "").trim() !== ""
        ? "custom"
        : "on_air",
);

watch(
    () => form.value.backend_config.public_chat_ai_host_name,
    (val) => {
        if ((val || "").trim() !== "") {
            aiHostNameMode.value = "custom";
        }
    },
);

watch(aiHostNameMode, (mode) => {
    if (mode === "on_air") {
        form.value.backend_config.public_chat_ai_host_name = "";
    }
});

const hiddenCommandSourceOptions = [
    { text: $gettext("Locutor IA"), value: "announcer" },
    { text: $gettext("Sistema"), value: "system" },
];

const hiddenCommandResponseOptions = [
    { text: $gettext("Somente emoji"), value: "emoji" },
    { text: $gettext("Somente texto"), value: "text" },
    { text: $gettext("Emoji + texto"), value: "both" },
];

const desktopLayoutOptions = computed(() => [
    {
        text: $gettext("Option A — On-demand drawer (💬 button)"),
        value: "drawer",
    },
    {
        text: $gettext("Option B — Docked chat beside player"),
        value: "fixed",
    },
]);

const mobileLayoutOptions = computed(() => [
    {
        text: $gettext("Option A — On-demand Bottom Sheet (💬 button)"),
        value: "sheet",
    },
    {
        text: $gettext("Option B — Embedded chat below player"),
        value: "inline",
    },
]);

const broadcastAiModeOptions = computed(() => [
    { text: $gettext("Desativado"), value: "off" },
    { text: $gettext("Voiceover text only"), value: "text" },
    { text: $gettext("Audio player only"), value: "audio" },
    { text: $gettext("Text + audio player"), value: "both" },
]);
</script>
