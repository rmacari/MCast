<template>
    <tab
        id="autodj"
        :label="$gettext('AutoDJ')"
        :item-header-class="tabClass"
    >
        <div class="row g-3 mb-3">
            <form-group-multi-check
                id="edit_form_backend_type"
                class="col-md-12"
                :field="r$.backend_type"
                :options="backendTypeOptions"
                stacked
                radio
                :label="$gettext('AutoDJ Service')"
                :description="$gettext('This software shuffles from playlists of music constantly and plays when no other radio source is available.')"
            />
        </div>

        <template v-if="isBackendEnabled">
            <template v-if="!isAutoCueEnabled">
                <div class="row g-3 mb-3">
                    <form-group-multi-check
                        id="edit_form_backend_crossfade_type"
                        class="col-md-7"
                        :field="r$.backend_config.crossfade_type"
                        :options="crossfadeOptions"
                        stacked
                        radio
                        :label="$gettext('Crossfade Method')"
                        :description="$gettext('Choose a method to use when transitioning from one song to another. Smart Mode considers the volume of the two tracks when fading for a smoother effect, but requires more CPU resources.')"
                    />

                    <form-group-field
                        id="edit_form_backend_crossfade"
                        class="col-md-5"
                        :field="r$.backend_config.crossfade"
                        input-type="number"
                        :input-attrs="{ min: '0.0', max: '30.0', step: '0.1' }"
                        :label="$gettext('Crossfade Duration (Seconds)')"
                        :description="$gettext('Number of seconds to overlap songs.')"
                    />
                </div>

                <div
                    v-if="isSmartCrossfade"
                    class="row g-3 mb-3"
                >
                    <form-group-field
                        id="edit_form_backend_crossfade_smart_high"
                        class="col-md-4"
                        :field="r$.backend_config.crossfade_smart_high"
                        input-type="number"
                        :input-attrs="{ max: '0.0', step: '0.1' }"
                        :label="$gettext('Smart Mode: Loud Threshold (dB)')"
                        :description="$gettext('The volume level above which a track is considered \'loud\'. Smart Mode will not overlap tracks louder than this to avoid clipping. Raise this (closer to 0) if loud tracks are not crossfading.')"
                    />

                    <form-group-field
                        id="edit_form_backend_crossfade_smart_medium"
                        class="col-md-4"
                        :field="r$.backend_config.crossfade_smart_medium"
                        input-type="number"
                        :input-attrs="{ max: '0.0', step: '0.1' }"
                        :label="$gettext('Smart Mode: Quiet Threshold (dB)')"
                        :description="$gettext('The volume level below which a track is considered quiet. Tracks quieter than this are safe to fully crossfade.')"
                    />

                    <form-group-field
                        id="edit_form_backend_crossfade_smart_margin"
                        class="col-md-4"
                        :field="r$.backend_config.crossfade_smart_margin"
                        input-type="number"
                        :input-attrs="{ min: '0.0', step: '0.1' }"
                        :label="$gettext('Smart Mode: Volume Margin (dB)')"
                        :description="$gettext('The volume difference above which two tracks are considered too different to overlap nicely.')"
                    />
                </div>
            </template>

            <form-fieldset>
                <template #label>
                    {{ $gettext('Mixagem') }}
                </template>
                <template #description>
                    {{
                        $gettext('Ajustes automáticos de mixagem, pontos de corte (cue), fade e ganho entre faixas. Para processadores de áudio (Clive, Master_me, Normalização ou Stereo Tool), utilize a seção Processador de Áudio no menu lateral.')
                    }}
                </template>

                <div class="row g-3 mb-3">
                    <form-group-checkbox
                        id="edit_form_backend_config_enable_auto_cue"
                        class="col-md-12"
                        :field="r$.backend_config.enable_auto_cue"
                        :label="$gettext('Enable AutoCue (Beta)')"
                        high-cpu
                    >
                        <template #description>
                            {{
                                $gettext('AutoCue analyzes your music and automatically calculates cue points, fade points, and volume levels for a consistent listening experience.')
                            }}
                            <br>
                            <a
                                href="https://github.com/Moonbase59/autocue/"
                                target="_blank"
                            >{{ $gettext('Learn more about AutoCue') }}</a>
                        </template>
                    </form-group-checkbox>

                    <form-group-checkbox
                        v-if="!isAutoCueEnabled"
                        id="edit_form_backend_enable_replaygain_metadata"
                        class="col-md-12"
                        :field="r$.backend_config.enable_replaygain_metadata"
                        :label="$gettext('Enable ReplayGain')"
                        high-cpu
                    >
                        <template #description>
                            {{
                                $gettext('Calculate and use normalized volume level metadata for each track.')
                            }}
                        </template>
                    </form-group-checkbox>
                </div>
            </form-fieldset>

            <form-fieldset>
                <template #label>
                    {{ $gettext('Advanced Configuration') }}
                    <span class="badge small text-bg-primary ms-2">
                        {{ $gettext('Advanced') }}
                    </span>
                </template>

                <div class="row g-3">
                    <form-group-checkbox
                        id="edit_form_backend_config_share_encoders"
                        class="col-md-12"
                        :field="r$.backend_config.share_encoders"
                        :label="$gettext('Compartilhar Codificadores Entre Transmissões')"
                        :description="$gettext('Se você tiver múltiplas transmissões no mesmo formato e bitrate, ativar esta opção pode reduzir significativamente o uso de CPU. Desative caso encontre problemas com codificação compartilhada.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_use_manual_autodj"
                        class="col-md-12"
                        :field="r$.backend_config.use_manual_autodj"
                        :label="$gettext('Manual AutoDJ Mode')"
                    >
                        <template #description>
                            {{
                                $gettext('This mode disables MCast\'s AutoDJ management, using Liquidsoap itself to manage song playback. "next song" and some other features will not be available.')
                            }}
                        </template>
                    </form-group-checkbox>

                    <form-group-checkbox
                        id="edit_form_backend_config_reset_sequential_queues_on_restart"
                        class="col-md-12"
                        :field="r$.backend_config.reset_sequential_queues_on_restart"
                        :label="$gettext('Reiniciar Filas de Playlists Sequenciais ao Reiniciar')"
                        :description="$gettext('Por padrão, playlists sequenciais continuam de onde pararam quando a estação é reiniciada. Ative esta opção para reiniciar a ordem delas do começo. Playlists individuais podem ser excluídas dessa regra.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_config_write_playlists_to_liquidsoap"
                        class="col-md-12"
                        :field="r$.backend_config.write_playlists_to_liquidsoap"
                        :label="$gettext('Always Write Playlists to Liquidsoap')"
                        :description="$gettext('By default, all playlists are written to Liquidsoap as a backup in case the normal AutoDJ fails. This can affect CPU load, especially on startup. Disable to only write essential playlists to Liquidsoap.')"
                    />

                    <form-group-field
                        id="edit_form_backend_telnet_port"
                        class="col-md-6"
                        :field="r$.backend_config.telnet_port"
                        input-type="number"
                        :input-attrs="{ min: '0' }"
                        :label="$gettext('Customize Internal Request Processing Port')"
                        :description="$gettext('This port is not used by any external process. Only modify this port if the assigned port is in use. Leave blank to automatically assign a port.')"
                    />

                    <form-group-field
                        id="edit_form_backend_autodj_queue_length"
                        class="col-md-6"
                        :field="r$.backend_config.autodj_queue_length"
                        input-type="number"
                        :input-attrs="{ min: '2', max: '25' }"
                        :label="$gettext('AutoDJ Queue Length')"
                        :description="$gettext('This determines how many songs in advance the AutoDJ will automatically fill the queue.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_queue_badge_mode"
                        class="col-md-6"
                        :field="r$.backend_config.queue_badge_mode"
                        :options="queueBadgeModeOptions"
                        stacked
                        radio
                        :label="$gettext('Indicador na Fila dos Próximos Áudios')"
                        :description="$gettext('Escolha se o painel Ao Vivo exibe o horário previsto de execução ou a posição (#1, #2...) de cada item na fila.')"
                    />

                    <form-group-checkbox
                        id="edit_form_backend_request_top_of_hour_guard_enabled"
                        class="col-md-6"
                        :field="r$.backend_config.request_top_of_hour_guard_enabled"
                        :label="$gettext('Proteger virada da hora e programas contra Pedidos')"
                        :description="$gettext('Segura pedidos de ouvintes perto da hora cheia (:00), eventos horários e trocas de programa/turno, tocando o pedido logo em seguida sem atropelar a grade.')"
                    />

                    <form-group-field
                        v-if="form.backend_config.request_top_of_hour_guard_enabled"
                        id="edit_form_backend_request_top_of_hour_guard_minutes"
                        class="col-md-6"
                        :field="r$.backend_config.request_top_of_hour_guard_minutes"
                        input-type="number"
                        :input-attrs="{ min: '1', max: '15' }"
                        :label="$gettext('Margem de proteção da virada (minutos)')"
                        :description="$gettext('Quantos minutos antes e depois da hora cheia (:00) e antes de programas/trocas de turno os pedidos aguardam (padrão: 4 min).')"
                    />

                    <form-group-field
                        id="edit_form_backend_request_off_block_limit_per_hour"
                        class="col-md-6"
                        :field="r$.backend_config.request_off_block_limit_per_hour"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '20' }"
                        :label="$gettext('Limite/hora de pedidos de playlists fora do horário')"
                        :description="$gettext('Máximo de pedidos públicos por hora vindos de playlists temáticas fora do bloco atual (ex.: pedir Love Songs durante o dia). 0 = sem limite. Não afeta o painel interno do MCast.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_charset"
                        class="col-md-6"
                        :field="r$.backend_config.charset"
                        :options="charsetOptions"
                        stacked
                        radio
                        :label="$gettext('Character Set Encoding')"
                        :description="$gettext('For most cases, use the default UTF-8 encoding. The older ISO-8859-1 encoding can be used if accepting connections from Shoutcast 1 DJs or using other legacy software.')"
                    />

                    <form-group-multi-check
                        id="edit_form_backend_performance_mode"
                        class="col-md-6"
                        :field="r$.backend_config.performance_mode"
                        :options="performanceModeOptions"
                        stacked
                        radio
                        :label="$gettext('Liquidsoap Performance Tuning')"
                        :description="$gettext('If your installation is constrained by CPU or memory, you can change this setting to tune the resources used by Liquidsoap.')"
                    />

                    <form-group-field
                        id="edit_form_backend_duplicate_prevention_time_range"
                        class="col-md-6"
                        :field="r$.backend_config.duplicate_prevention_time_range"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '1440' }"
                        :label="$gettext('Duplicate Prevention Time Range (Minutes)')"
                        :description="$gettext('This specifies the time range (in minutes) of the song history that the duplicate song prevention algorithm should take into account.')"
                    />

                    <form-group-field
                        id="edit_form_backend_duplicate_prevention_artist_time_range"
                        class="col-md-6"
                        :field="r$.backend_config.duplicate_prevention_artist_time_range"
                        input-type="number"
                        :input-attrs="{ min: '0', max: '1440' }"
                        :label="$gettext('Intervalo de Prevenção de Repetição de Artistas (Minutos)')"
                        :description="$gettext('Define o intervalo de tempo (em minutos) no histórico em que o algoritmo evita repetir o mesmo artista. Estações com muitas faixas dos mesmos artistas podem definir um intervalo menor. Deixe em branco para usar o intervalo padrão.')"
                    />
                </div>
            </form-fieldset>

            <form-fieldset id="mcast_talkover_section" class="mt-3">
                <template #label>
                    🎙️ {{ $gettext('Talk-Over (Falar no Ar em BG)') }}
                </template>
                <template #description>
                    {{ $gettext('Permite falar por cima da programação abaixando a música em BG automaticamente — tanto direto pelo navegador quanto por aplicativos externos.') }}
                </template>

                <div class="row g-3">
                    <div class="col-12">
                        <div class="form-check form-switch">
                            <input
                                id="edit_form_talkover_enabled"
                                v-model="form.backend_config.talkover_enabled"
                                class="form-check-input"
                                type="checkbox"
                                role="switch"
                            >
                            <label class="form-check-label fw-semibold" for="edit_form_talkover_enabled">
                                {{ $gettext('Ativar Talk-Over em BG na estação') }}
                            </label>
                        </div>
                    </div>

                    <template v-if="form.backend_config.talkover_enabled">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small d-block">
                                {{ $gettext('Volume inicial da Música em BG') }}:
                                <span class="text-primary">{{ Math.round((form.backend_config.talkover_bg_volume ?? 0.2) * 100) }}%</span>
                            </label>
                            <input
                                v-model.number="form.backend_config.talkover_bg_volume"
                                type="range"
                                class="form-range"
                                min="0.05"
                                max="0.80"
                                step="0.05"
                            >
                            <div class="form-text">{{ $gettext('Começa em 20% e pode ser ajustado ao vivo no card No Ar.') }}</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold small d-block">
                                {{ $gettext('Buffer de Baixa Latência (segundos)') }}
                            </label>
                            <input
                                v-model.number="form.backend_config.talkover_buffer"
                                type="number"
                                step="0.1"
                                min="0.1"
                                max="5"
                                class="form-control form-control-sm"
                            >
                            <div class="form-text">{{ $gettext('Padrão recomendado: 0,4s para resposta rápida ao falar.') }}</div>
                        </div>

                        <div class="col-12">
                            <div
                                class="p-3 rounded-3 border"
                                style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                            >
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                    <div>
                                        <div class="fw-semibold small">
                                            🎧 {{ $gettext('Canais de Microfone Externos (Opcional)') }}
                                        </div>
                                        <div class="small text-body-secondary">
                                            {{ $gettext('Use apenas se quiser conectar locutores por aplicativos externos (BUTT, Mixxx, celular) falando em BG. Para falar pelo navegador não precisa criar canal aqui.') }}
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-primary flex-shrink-0"
                                        @click="addTalkoverChannel"
                                    >
                                        + {{ $gettext('Adicionar Canal') }}
                                    </button>
                                </div>

                                <div
                                    v-if="!(form.backend_config.talkover_channels && form.backend_config.talkover_channels.length)"
                                    class="small text-body-secondary fst-italic pt-1"
                                >
                                    {{ $gettext('Nenhum canal externo cadastrado — o microfone direto pelo navegador já funciona automaticamente.') }}
                                </div>

                                <template v-else>
                                    <div class="row g-2 small fw-semibold text-body-secondary mb-1 mt-2" style="font-size: 0.74rem;">
                                        <div class="col-md-4">{{ $gettext('Nome do Mount (ex: mic1)') }}</div>
                                        <div class="col-md-3">{{ $gettext('Porta (ex: 8010)') }}</div>
                                        <div class="col-md-4">{{ $gettext('Senha de acesso') }}</div>
                                        <div class="col-md-1" />
                                    </div>
                                    <div
                                        v-for="(ch, cIdx) in form.backend_config.talkover_channels"
                                        :key="cIdx"
                                        class="row g-2 align-items-center mb-2"
                                    >
                                        <div class="col-md-4">
                                            <input
                                                v-model="ch.mount"
                                                type="text"
                                                class="form-control form-control-sm"
                                                placeholder="mic1"
                                            >
                                        </div>
                                        <div class="col-md-3">
                                            <input
                                                v-model.number="ch.port"
                                                type="number"
                                                class="form-control form-control-sm"
                                                placeholder="8010"
                                            >
                                        </div>
                                        <div class="col-md-4">
                                            <input
                                                v-model="ch.password"
                                                type="text"
                                                class="form-control form-control-sm"
                                                :placeholder="$gettext('Senha do locutor')"
                                            >
                                        </div>
                                        <div class="col-md-1 text-end">
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                :title="$gettext('Remover canal')"
                                                @click="removeTalkoverChannel(cIdx)"
                                            >
                                                ✕
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                </div>
            </form-fieldset>
        </template>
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
import FormMarkup from "~/components/Form/FormMarkup.vue";
import {
    AudioProcessingMethods,
    BackendAdapters,
    CrossfadeModes,
    MasterMePresets,
} from "~/entities/ApiInterfaces.ts";
import { SimpleFormOptionInput } from "~/functions/objectToFormOptions.ts";
import { useFormTabClass } from "~/functions/useFormTabClass.ts";
import { useTranslate } from "~/vendor/gettext";

const props = defineProps<{
    isStereoToolInstalled: boolean;
}>();

const { r$, form } = storeToRefs(useAdminStationsForm());

const tabClass = useFormTabClass(computed(() => r$.value.$groups.backendTab));

const isBackendEnabled = computed(() => {
    return form.value?.backend_type !== BackendAdapters.None;
});

const isStereoToolEnabled = computed(() => {
    return (
        form.value?.backend_config?.audio_processing_method ===
        (AudioProcessingMethods.StereoTool as string)
    );
});

const isMasterMeEnabled = computed(() => {
    return (
        form.value?.backend_config?.audio_processing_method ===
        (AudioProcessingMethods.MasterMe as string)
    );
});

const isPostProcessingEnabled = computed(() => {
    return (
        form.value?.backend_config?.audio_processing_method !==
        (AudioProcessingMethods.None as string)
    );
});

const isAutoCueEnabled = computed(() => {
    return form.value?.backend_config?.enable_auto_cue ?? false;
});

const isSmartCrossfade = computed(() => {
    return (
        form.value?.backend_config?.crossfade_type ===
        (CrossfadeModes.Smart as string)
    );
});

const { $gettext } = useTranslate();

const queueBadgeModeOptions = computed<SimpleFormOptionInput>(() => {
    return [
        {
            text: $gettext("Horário previsto (HH:MM)"),
            value: "time",
        },
        {
            text: $gettext("Posição na fila (#1, #2...)"),
            value: "position",
        },
    ];
});

const backendTypeOptions = computed<SimpleFormOptionInput>(() => {
    return [
        {
            text: $gettext("Use Liquidsoap on this server."),
            value: BackendAdapters.Liquidsoap,
        },
        {
            text: $gettext("Do not use an AutoDJ service."),
            value: BackendAdapters.None,
        },
    ];
});

const crossfadeOptions = computed<SimpleFormOptionInput>(() => {
    return [
        {
            text: $gettext("Smart Mode"),
            value: CrossfadeModes.Smart,
        },
        {
            text: $gettext("Normal Mode"),
            value: CrossfadeModes.Normal,
        },
        {
            text: $gettext("Disable Crossfading"),
            value: CrossfadeModes.Disabled,
        },
    ];
});

const audioProcessingOptions = computed<SimpleFormOptionInput>(() => {
    const audioProcessingOptions: SimpleFormOptionInput = [
        {
            text: $gettext("No Post-processing"),
            value: AudioProcessingMethods.None,
        },
        {
            text: $gettext("Basic Normalization and Compression"),
            value: AudioProcessingMethods.Liquidsoap,
        },
        {
            text: $gettext("Master_me Post-processing"),
            value: AudioProcessingMethods.MasterMe,
        },
    ];

    if (props.isStereoToolInstalled) {
        audioProcessingOptions.push({
            text: $gettext("Stereo Tool"),
            value: AudioProcessingMethods.StereoTool,
        });
    }

    return audioProcessingOptions;
});

const charsetOptions = computed<SimpleFormOptionInput>(() => {
    return [
        { text: "UTF-8", value: "UTF-8" },
        { text: "ISO-8859-1", value: "ISO-8859-1" },
    ];
});

const masterMePresetOptions = computed<SimpleFormOptionInput>(() => {
    return [
        {
            text: $gettext("Music General"),
            value: MasterMePresets.MusicGeneral,
        },
        {
            text: $gettext("Speech General"),
            value: MasterMePresets.SpeechGeneral,
        },
        {
            text: $gettext("EBU R128"),
            value: MasterMePresets.EbuR128,
        },
        {
            text: $gettext("Apple Podcasts"),
            value: MasterMePresets.ApplePodcasts,
        },
        {
            text: $gettext("YouTube"),
            value: MasterMePresets.YouTube,
        },
    ];
});

const performanceModeOptions = computed<SimpleFormOptionInput>(() => {
    return [
        {
            text: $gettext("Use Less Memory (Uses More CPU)"),
            value: "less_memory",
        },
        {
            text: $gettext("Balanced"),
            value: "balanced",
        },
        {
            text: $gettext("Use Less CPU (Uses More Memory)"),
            value: "less_cpu",
        },
        {
            text: $gettext("Disable Optimizations"),
            value: "disabled",
        },
    ];
});
const addTalkoverChannel = () => {
    if (!Array.isArray(form.value.backend_config.talkover_channels)) {
        form.value.backend_config.talkover_channels = [];
    }
    form.value.backend_config.talkover_channels.push({
        mount: `mic${form.value.backend_config.talkover_channels.length + 1}`,
        port: 8010 + form.value.backend_config.talkover_channels.length,
        password: "",
    });
};

const removeTalkoverChannel = (idx: number) => {
    form.value.backend_config.talkover_channels?.splice(idx, 1);
};
</script>
