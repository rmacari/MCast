<template>
    <tab
        id="public_chat"
        :label="$gettext('Chat ao Vivo')"
        :item-header-class="tabClass"
    >
        <form-fieldset>
            <template #label>
                {{ $gettext('Chat ao Vivo na Página Pública') }}
            </template>
            <template #description>
                {{
                    $gettext('Permite que os ouvintes conversem ao vivo na página pública da rádio, com moderação por regras + IA, anti-flood e participação opcional do locutor IA.')
                }}
            </template>

            <div class="row g-3 mb-3">
                <form-group-checkbox
                    id="edit_form_backend_public_chat_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_enabled"
                    :label="$gettext('Ativar Chat ao Vivo na Página Pública')"
                    :description="$gettext('Exibe o chat para os ouvintes no player público e ativa o painel de moderação no menu lateral da estação.')"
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
                    :description="$gettext('Gaveta já inicia aberta e pode ser minimizada/reaberta no botão 💬 (padrão). Fixo ao lado exibe o chat sempre visível ao lado do player.')"
                />

                <form-group-multi-check
                    id="edit_form_backend_public_chat_mobile_layout"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_mobile_layout"
                    :options="mobileLayoutOptions"
                    stacked
                    radio
                    :label="$gettext('Layout do Chat no Celular')"
                    :description="$gettext('Bottom Sheet abre por cima do player sem interromper o áudio (padrão). Embutido exibe o chat logo abaixo do player.')"
                />

                <form-group-field
                    id="edit_form_backend_public_chat_slowmode_seconds"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_slowmode_seconds"
                    input-type="number"
                    :input-attrs="{ min: '0', max: '60' }"
                    :label="$gettext('Intervalo anti-flood / slow-mode (segundos)')"
                    :description="$gettext('Tempo mínimo entre mensagens do mesmo ouvinte (0 = sem limite, padrão: 5s).')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_chat_show_request_events"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_show_request_events"
                    :label="$gettext('Mostrar avisos de Pedidos de Música no chat')"
                    :description="$gettext('Publica automaticamente uma notificação discreta no chat quando um ouvinte envia um pedido aprovado.')"
                />

                <form-group-checkbox
                    id="edit_form_backend_public_chat_schedule_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_schedule_enabled"
                    :label="$gettext('Restringir horário de funcionamento do chat')"
                    :description="$gettext('Quando ativado, fecha automaticamente o envio de mensagens fora da janela horária configurada (ex.: madrugada).')"
                />

                <template v-if="form.backend_config.public_chat_schedule_enabled">
                    <form-group-field
                        id="edit_form_backend_public_chat_schedule_start"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_schedule_start"
                        input-type="time"
                        :label="$gettext('Horário de abertura do chat')"
                    />

                    <form-group-field
                        id="edit_form_backend_public_chat_schedule_end"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_schedule_end"
                        input-type="time"
                        :label="$gettext('Horário de fechamento (00:00 = meia-noite)')"
                    />
                </template>
                <form-group-checkbox
                    id="edit_form_backend_public_chat_ai_moderation_enabled"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_ai_moderation_enabled"
                    :label="$gettext('Moderação inteligente por IA (DeepSeek)')"
                    :description="$gettext('Analisa mensagens além das palavras-chave para barrar assédio, trocadilhos disfarçados e spam antes de irem ao ar.')"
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
                        :label="$gettext('Intervalo mínimo entre falas da IA no chat (segundos)')"
                        :description="$gettext('Cooldown entre respostas automáticas do locutor IA no chat para não saturar a conversa (padrão: 45s).')"
                    />

                    <div class="col-md-6">
                        <label class="form-label fw-semibold" for="edit_form_backend_public_chat_ai_host_mode">
                            {{ $gettext('Modo de participação da IA') }}
                        </label>
                        <select
                            id="edit_form_backend_public_chat_ai_host_mode"
                            v-model="form.backend_config.public_chat_ai_host_mode"
                            class="form-select"
                        >
                            <option value="mentions">{{ $gettext('Só quando citada (@ ou nome)') }}</option>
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
                            :label="$gettext('Exigir verificação de e-mail para novas contas do chat')"
                            :description="$gettext('Quando ativado (requer SMTP configurado), novas contas podem fazer login mas só podem enviar mensagens e reagir após confirmar o link enviado por e-mail. Contas antigas permanecem verificadas.')"
                        />
                    </div>

                    <form-group-field
                        id="edit_form_backend_public_chat_ai_host_chance_pct"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_chance_pct"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '100' }"
                        :label="$gettext('Chance de responder cada mensagem (%)')"
                        :description="$gettext('100 = responde sempre que o cooldown permitir; valores menores deixam a conversa mais espontânea.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_public_chat_ai_host_news_enabled"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_news_enabled"
                        :label="$gettext('Falar de notícias do dia no chat')"
                        :description="$gettext('Usa as fontes de notícias já configuradas; cita apenas o resumo, sem URL, e respeita o intervalo abaixo.')"
                    />

                    <form-group-field
                        v-if="form.backend_config.public_chat_ai_host_news_enabled"
                        id="edit_form_backend_public_chat_ai_host_news_cooldown_minutes"
                        class="col-md-6"
                        :field="r$.backend_config.public_chat_ai_host_news_cooldown_minutes"
                        input-type="number"
                        :input-attrs="{ min: '15', max: '1440' }"
                        :label="$gettext('Intervalo mínimo entre notícias no chat (minutos)')"
                        :description="$gettext('Padrão: 120 minutos. Evita transformar a conversa em telejornal.')"
                    />
                </template>

                <form-group-multi-check
                    id="edit_form_backend_public_chat_broadcast_ai_mode"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_broadcast_ai_mode"
                    :options="broadcastAiModeOptions"
                    stacked
                    radio
                    :label="$gettext('Enviar locução do ar para o chat')"
                    :description="$gettext('Publica automaticamente no chat a fala do locutor IA que foi ao ar (texto, player de áudio ou ambos).')"
                />

                <form-group-field
                    v-if="form.backend_config.public_chat_broadcast_ai_mode !== 'off'"
                    id="edit_form_backend_public_chat_broadcast_ai_delay_seconds"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_broadcast_ai_delay_seconds"
                    input-type="number"
                    :input-attrs="{ min: '0', max: '120' }"
                    :label="$gettext('Atraso para publicar a locução no chat (segundos)')"
                    :description="$gettext('Compensa o delay do streaming para a mensagem/áudio aparecer no chat no momento em que o ouvinte ouve (padrão: 15s).')"
                />
                <form-group-field
                    id="edit_form_backend_public_chat_account_button_label"
                    class="col-md-6"
                    :field="r$.backend_config.public_chat_account_button_label"
                    :input-attrs="{ maxlength: '32', placeholder: 'Acessar Conta' }"
                    :label="$gettext('Texto do botão de conta no chat')"
                    :description="$gettext('Texto exibido para o visitante criar ou acessar sua conta no chat (padrão: Acessar Conta).')"
                />

                <div class="col-12 mt-4">
                    <h4 class="h6 mb-1">{{ $gettext('Comando oculto no chat') }}</h4>
                    <p class="small text-body-secondary mb-2">
                        {{ $gettext('Permite que ouvintes VIP/Embaixador usem um comando que não aparece no chat público e coloca uma música na frente da fila. O chat mostra apenas o emoji de confirmação.') }}
                    </p>
                </div>

                <form-group-checkbox
                    id="edit_form_backend_public_chat_hidden_commands_enabled"
                    class="col-md-12"
                    :field="r$.backend_config.public_chat_hidden_commands_enabled"
                    :label="$gettext('Ativar comando oculto de furar fila')"
                    :description="$gettext('Desligado por padrão. Somente contas autenticadas com classificação VIP ou Embaixador podem usar.')"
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
                        :description="$gettext('Sem a barra. Ex.: furafila → /furafila Artista Música.')"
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
                        :description="$gettext('0 = sem limite. Padrão: 30s.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_public_chat_hidden_command_announce_on_air"
                        class="col-md-12"
                        :field="r$.backend_config.public_chat_hidden_command_announce_on_air"
                        :label="$gettext('Anunciar no ar como pedido especial')"
                        :description="$gettext('Quando a música tocar, o locutor IA diz que é um pedido especial e cita o nome do ouvinte que usou o comando.')"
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
                        :label="$gettext('Confirmação')"
                    />
                    <form-group-field
                        v-if="form.backend_config.public_chat_hidden_command_success_mode !== 'emoji'"
                        id="edit_form_backend_public_chat_hidden_command_success_text"
                        class="col-md-9"
                        :field="r$.backend_config.public_chat_hidden_command_success_text"
                        :input-attrs="{ maxlength: '200', placeholder: 'Toca agora: {artist} - {title}' }"
                        :label="$gettext('Texto de confirmação')"
                        :description="$gettext('Placeholders: {artist}, {title}, {song}, {emoji}.')"
                    />

                    <form-group-select
                        id="edit_form_backend_public_chat_hidden_command_failure_mode"
                        class="col-md-3"
                        :field="r$.backend_config.public_chat_hidden_command_failure_mode"
                        :options="hiddenCommandResponseOptions"
                        :label="$gettext('Negação')"
                    />
                    <form-group-field
                        v-if="form.backend_config.public_chat_hidden_command_failure_mode !== 'emoji'"
                        id="edit_form_backend_public_chat_hidden_command_failure_text"
                        class="col-md-9"
                        :field="r$.backend_config.public_chat_hidden_command_failure_text"
                        :input-attrs="{ maxlength: '200', placeholder: 'Não encontrei essa música.' }"
                        :label="$gettext('Texto de negação')"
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
        text: $gettext("Opção A — Gaveta sob demanda (botão 💬)"),
        value: "drawer",
    },
    {
        text: $gettext("Opção B — Chat fixo ao lado do player"),
        value: "fixed",
    },
]);

const mobileLayoutOptions = computed(() => [
    {
        text: $gettext("Opção A — Bottom Sheet sob demanda (botão 💬)"),
        value: "sheet",
    },
    {
        text: $gettext("Opção B — Chat embutido abaixo do player"),
        value: "inline",
    },
]);

const broadcastAiModeOptions = computed(() => [
    { text: $gettext("Desativado"), value: "off" },
    { text: $gettext("Somente texto da locução"), value: "text" },
    { text: $gettext("Somente player de áudio"), value: "audio" },
    { text: $gettext("Texto + player de áudio"), value: "both" },
]);
</script>
