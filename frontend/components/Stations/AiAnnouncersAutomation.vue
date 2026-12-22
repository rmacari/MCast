<template>
    <div class="d-flex flex-column gap-3">
        <section v-if="section !== 'history'" class="card">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <h3 class="h6 mb-0">{{ $gettext('Automatic interventions') }}</h3>
                    <span class="small text-body-secondary">
                        {{ $gettext('Generates station identification and next-track announcements between songs. Never interrupts live DJs or recorded programs.') }}
                    </span>
                </div>
                <span class="badge" :class="form.enabled ? 'text-bg-success' : 'text-bg-secondary'">
                    {{ form.enabled ? $gettext('Active') : $gettext('Inactive') }}
                </span>
            </div>
            <form class="card-body" @submit.prevent="saveAutomation">
                <fieldset :disabled="busy || saving">
                    <div class="row g-3">
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input id="ai-auto-enabled" v-model="form.enabled" class="form-check-input" type="checkbox">
                                <label class="form-check-label fw-semibold" for="ai-auto-enabled">
                                    {{ $gettext('Enable automatic AI announcer interventions on AutoDJ') }}
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="ai-radio-name" class="form-label small mb-1">{{ $gettext('Radio identification') }}</label>
                            <input id="ai-radio-name" v-model="form.radio_name" class="form-control form-control-sm" maxlength="120" :placeholder="$gettext('e.g. My Radio 95 FM')">
                        </div>
                        <div class="col-md-2">
                            <label for="ai-target-seconds" class="form-label small mb-1">{{ $gettext('Target duration (s)') }}</label>
                            <input id="ai-target-seconds" v-model.number="form.target_seconds" type="number" min="5" max="30" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label for="ai-daily-limit" class="form-label small mb-1">{{ $gettext('Daily generation limit') }}</label>
                            <input id="ai-daily-limit" v-model.number="form.daily_limit" type="number" min="1" max="1000" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-4">
                            <label for="ai-freq-mode" class="form-label small mb-1">{{ $gettext('Frequency mode') }}</label>
                            <select id="ai-freq-mode" v-model="form.frequency_mode" class="form-select form-select-sm">
                                <option value="songs">{{ $gettext('Every X songs') }}</option>
                                <option value="minutes">{{ $gettext('Every Y minutes') }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label for="ai-freq-val" class="form-label small mb-1">{{ $gettext('Interval') }}</label>
                            <input id="ai-freq-val" v-model.number="form.frequency_value" type="number" min="1" max="240" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-6">
                            <label for="ai-guidelines" class="form-label small mb-1">{{ $gettext('Language guidelines') }}</label>
                            <textarea id="ai-guidelines" v-model="form.guidelines" class="form-control form-control-sm" rows="2" maxlength="600" :placeholder="$gettext('e.g. Warm, natural tone, no slang, concise')" />
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="small">{{ $gettext('Voice delivery mode') }}</strong>
                                    <span class="small text-body-secondary">{{ $gettext('In mixed mode, the voice enters at the chosen delay (0s = track start after cue-in) and may overlap vocals.') }}</span>
                                </div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-5">
                                        <select id="ai-delivery-mode" v-model="form.delivery_mode" class="form-select form-select-sm">
                                            <option value="mixed_over_music">{{ $gettext('Mixed over music (default)') }}</option>
                                            <option value="separated">{{ $gettext('Separated') }}</option>
                                        </select>
                                    </div>
                                    <div v-if="form.delivery_mode === 'mixed_over_music' || hasAnyMixedOverride" class="col-md-3">
                                        <label for="ai-mix-duck" class="form-label small mb-1">{{ $gettext('Music duck volume (%)') }}</label>
                                        <input id="ai-mix-duck" v-model.number="form.mix_duck_percent" type="number" min="5" max="50" class="form-control form-control-sm">
                                    </div>
                                    <div v-if="form.delivery_mode === 'mixed_over_music' || hasAnyMixedOverride" class="col-md-4">
                                        <label for="ai-mix-delay" class="form-label small mb-1">{{ $gettext('Wait before speaking over music (seconds)') }}</label>
                                        <input id="ai-mix-delay" v-model.number="form.mix_delay_seconds" type="number" step="0.5" min="0" max="30" class="form-control form-control-sm">
                                    </div>

                                </div>
                                <div class="mt-3 pt-3 border-top">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <strong class="small">{{ $gettext('Mode by interaction type') }}</strong>
                                        <span class="small text-body-secondary">{{ $gettext('All types default to the station mode above (Mixed over music) unless overridden here.') }}</span>
                                    </div>
                                    <div class="row g-2">
                                        <div v-for="it in interactionTypes" :key="it.key" class="col-6 col-md-4 col-lg-3">
                                            <label :for="'ai-type-' + it.key" class="form-label small mb-1 d-flex justify-content-between">
                                                <span>{{ it.label }}</span>
                                                <span class="badge rounded-pill" :class="effectiveModeForType(it.key) === 'mixed_over_music' ? 'text-bg-success' : 'text-bg-secondary'">
                                                    {{ effectiveModeForType(it.key) === 'mixed_over_music' ? $gettext('Mixed') : $gettext('Separated') }}
                                                </span>
                                            </label>
                                            <select
                                                :id="'ai-type-' + it.key"
                                                class="form-select form-select-sm"
                                                :value="form.delivery_mode_by_type?.[it.key] || 'default'"
                                                @change="setTypeDeliveryMode(it.key, ($event.target as HTMLSelectElement).value)"
                                            >
                                                <option value="default">{{ $gettext('Station default') }}</option>
                                                <option value="mixed_over_music">{{ $gettext('Mixed over music') }}</option>
                                                <option value="separated">{{ $gettext('Separated') }}</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-3 pt-3 border-top">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-md-6">
                                            <label for="ai-mix-track-search" class="form-label small mb-1">{{ $gettext('Preview with real station track (uses current form values)') }}</label>
                                            <div class="input-group input-group-sm">
                                                <input
                                                    id="ai-mix-track-search"
                                                    v-model="mixTrackQuery"
                                                    type="text"
                                                    class="form-control"
                                                    :placeholder="$gettext('Search song or artist from library...')"
                                                    @keydown.enter.prevent="searchMixTracks"
                                                >
                                                <button type="button" class="btn btn-outline-secondary" :disabled="searchingMixTracks" @click="searchMixTracks">
                                                    {{ searchingMixTracks ? '...' : '🔍' }}
                                                </button>
                                            </div>
                                        </div>
                                        <div class="col-md-6 d-flex gap-2 align-items-center">
                                            <button
                                                type="button"
                                                class="btn btn-primary btn-sm"
                                                :disabled="busy || mixPreviewing"
                                                @click="generateMixedPreview"
                                            >
                                                🎧 {{ mixPreviewing ? $gettext('Rendering preview...') : $gettext('Preview with real music') }}
                                            </button>
                                            <span v-if="selectedMixTrack" class="small text-truncate">{{ selectedMixTrack.song.title }} — {{ selectedMixTrack.song.artist }}</span>
                                            <span v-else class="small text-body-secondary">{{ $gettext('Auto-selects next queue/library track if empty') }}</span>
                                        </div>
                                    </div>
                                    <div v-if="mixTrackResults.length > 0 && !selectedMixTrack" class="list-group mt-2" style="max-height: 160px; overflow-y: auto;">
                                        <button
                                            v-for="t in mixTrackResults"
                                            :key="t.request_id"
                                            type="button"
                                            class="list-group-item list-group-item-action py-1 px-2 small d-flex justify-content-between"
                                            @click="selectedMixTrack = t; mixTrackResults = []"
                                        >
                                            <span><strong>{{ t.song.title }}</strong> — {{ t.song.artist }}</span>
                                            <span class="badge text-bg-primary">{{ $gettext('Select') }}</span>
                                        </button>
                                    </div>
                                    <div v-if="mixPreviewResult" class="mt-2 p-2 rounded border small">
                                        <div class="d-flex flex-wrap gap-2 align-items-center mb-1">
                                            <span class="badge" :class="mixPreviewResult.effective_mode === 'mixed_over_music' ? 'text-bg-success' : 'text-bg-secondary'">
                                                {{ mixPreviewResult.effective_mode === 'mixed_over_music' ? $gettext('Effective: Mixed over music') : $gettext('Effective: Separated') }}
                                            </span>
                                            <span v-if="mixPreviewResult.media_title" class="fw-semibold">
                                                {{ mixPreviewResult.media_title }}<span v-if="mixPreviewResult.media_artist"> — {{ mixPreviewResult.media_artist }}</span>
                                            </span>
                                            <span class="text-body-secondary">
                                                {{ $gettext('Delay') }}: {{ mixPreviewResult.mix_delay_seconds ?? form.mix_delay_seconds }}s · {{ $gettext('Voice') }}: {{ mixPreviewResult.voice_duration }}s<span v-if="mixPreviewResult.intro_seconds != null"> · Intro: {{ mixPreviewResult.intro_seconds }}s</span>
                                            </span>
                                        </div>
                                        <p v-if="mixPreviewResult.text" class="mb-2">{{ mixPreviewResult.text }}</p>
                                        <audio v-if="mixPreviewAudioUrl" :src="mixPreviewAudioUrl" controls class="w-100" />
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="small">{{ $gettext('Announcer identity & greetings') }}</strong>
                                    <span class="small text-body-secondary">{{ $gettext('Uses expected playback time + Clive offset (individual player buffers vary per listener).') }}</span>
                                </div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-md-3">
                                        <div class="form-check form-switch mb-1">
                                            <input id="ai-id-name" v-model="form.announce_name_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-id-name">{{ $gettext('Identify announcer') }}</label>
                                        </div>
                                        <input v-if="form.announce_name_enabled" v-model.number="form.announce_name_every" type="number" min="1" max="50" class="form-control form-control-sm" :title="$gettext('Every N interventions')">
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-check form-switch mb-1">
                                            <input id="ai-id-greet" v-model="form.greeting_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-id-greet">{{ $gettext('Greet listeners') }}</label>
                                        </div>
                                        <input v-if="form.greeting_enabled" v-model.number="form.greeting_every" type="number" min="1" max="50" class="form-control form-control-sm" :title="$gettext('Every N interventions')">
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <label for="ai-g-morn" class="form-label small mb-1">{{ $gettext('Morning') }}</label>
                                        <input id="ai-g-morn" v-model="form.greeting_morning_start" type="time" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <label for="ai-g-aft" class="form-label small mb-1">{{ $gettext('Afternoon') }}</label>
                                        <input id="ai-g-aft" v-model="form.greeting_afternoon_start" type="time" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <label for="ai-g-night" class="form-label small mb-1">{{ $gettext('Evening') }}</label>
                                        <input id="ai-g-night" v-model="form.greeting_night_start" type="time" class="form-control form-control-sm">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="small">{{ $gettext('Shift opening & farewell') }}</strong>
                                    <span class="small text-body-secondary">{{ $gettext('Runs once per shift occurrence on the first safe transition, independent of normal frequency.') }}</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-shift-intro" v-model="form.shift_intro_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-shift-intro">{{ $gettext('Introduce announcer at shift start') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-shift-farewell" v-model="form.shift_farewell_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-shift-farewell">{{ $gettext('Say goodbye near shift end') }}</label>
                                        </div>
                                    </div>
                                    <div v-if="form.shift_farewell_enabled" class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-shift-return" v-model="form.shift_farewell_announce_return" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-shift-return">{{ $gettext('Announce next return time (when confirmed)') }}</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-2 align-items-center mt-2 pt-2 border-top">
                                    <div class="col-md-5">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-lunch-greeting" v-model="form.lunch_greeting_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-lunch-greeting">{{ $gettext('Desejar bom almoço na abertura') }}</label>
                                        </div>
                                    </div>
                                    <div v-if="form.lunch_greeting_enabled" class="col-md-7 d-flex align-items-center gap-2 small">
                                        <span class="text-body-secondary">{{ $gettext('Janela:') }}</span>
                                        <input v-model="form.lunch_greeting_start" type="time" class="form-control form-control-sm" style="width: 115px;">
                                        <span class="text-body-secondary">{{ $gettext('até') }}</span>
                                        <input v-model="form.lunch_greeting_end" type="time" class="form-control form-control-sm" style="width: 115px;">
                                    </div>
                                </div>
                                <div class="row g-2 align-items-center mt-2 pt-2 border-top">
                                    <div class="col-md-5">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-program-mention" v-model="form.program_mention_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-program-mention">{{ $gettext('Citar nome do programa no ar') }}</label>
                                        </div>
                                    </div>
                                    <div v-if="form.program_mention_enabled" class="col-md-7 d-flex align-items-center gap-2 small">
                                        <span class="text-body-secondary">{{ $gettext('Menções por hora:') }}</span>
                                        <input v-model.number="form.program_mentions_per_hour" type="number" min="1" max="12" class="form-control form-control-sm" style="width: 80px;">
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <strong class="small">{{ $gettext('Naturalidade da locução (Estilo FM Humano)') }}</strong>
                                    <span class="small text-body-secondary">{{ $gettext('Ajustes opcionais para deixar as entradas mais espontâneas e variadas.') }}</span>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-backsell" v-model="form.backsell_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-backsell">{{ $gettext('Comentar música anterior (back-sell)') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-weekday" v-model="form.weekday_awareness_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-weekday">{{ $gettext('Consciência do dia da semana') }}</label>
                                        </div>
                                        <select v-if="form.weekday_awareness_enabled" v-model="form.weekday_awareness_frequency" class="form-select form-select-sm mt-1">
                                            <option value="low">{{ $gettext('Sutil (~1 a cada 6 falas)') }}</option>
                                            <option value="medium">{{ $gettext('Equilibrada (~1 a cada 4 falas)') }}</option>
                                            <option value="high">{{ $gettext('Frequente (~1 a cada 2 falas)') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-vary-len" v-model="form.vary_length_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-vary-len">{{ $gettext('Alternar falas curtas (3–5s) e normais') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-intro-ramp" v-model="form.respect_intro_ramp_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-intro-ramp">{{ $gettext('Respeitar tempo de introdução (ramp)') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-minimal" v-model="form.natural_minimal_phrasing_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-minimal">{{ $gettext('Evitar empilhar tudo na mesma frase') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-smooth-duck" v-model="form.smooth_ducking_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-smooth-duck">{{ $gettext('Ducking suave com rampa de volume') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check form-switch mb-0">
                                            <input id="ai-title-hook" v-model="form.title_hook_enabled" class="form-check-input" type="checkbox">
                                            <label class="form-check-label small" for="ai-title-hook">{{ $gettext('Ganchos criativos com o título da música') }}</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="row g-2 align-items-end mt-2 pt-2 border-top">
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1" for="ai-tone-profile">{{ $gettext('Tom padrão da locução') }}</label>
                                        <select id="ai-tone-profile" v-model="form.tone_profile" class="form-select form-select-sm">
                                            <option value="natural_fm">{{ $gettext('FM Natural (equilibrado)') }}</option>
                                            <option value="relaxed_upbeat">{{ $gettext('Descontraído / Animado') }}</option>
                                            <option value="personal_intimate">{{ $gettext('Pessoal / Intimista') }}</option>
                                            <option value="informal_friend">{{ $gettext('Informal / Amigo') }}</option>
                                            <option value="serious_sober">{{ $gettext('Sério / Sóbrio') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1" for="ai-spontaneity">{{ $gettext('Nível de espontaneidade') }}</label>
                                        <select id="ai-spontaneity" v-model="form.spontaneity_level" class="form-select form-select-sm">
                                            <option value="restrained">{{ $gettext('Contido (mais direto)') }}</option>
                                            <option value="balanced">{{ $gettext('Equilibrado (padrão)') }}</option>
                                            <option value="spontaneous">{{ $gettext('Espontâneo (mais criativo)') }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                    <div class="form-check form-switch mb-0">
                                        <input id="ai-req-enabled" v-model="form.request_announcements_enabled" class="form-check-input" type="checkbox">
                                        <label class="form-check-label fw-semibold" for="ai-req-enabled">{{ $gettext('Announce listener song requests') }}</label>
                                    </div>
                                    <span class="small text-body-secondary">{{ $gettext('Announces requester name and optional dedication before requested tracks.') }}</span>
                                </div>
                                <div v-if="form.request_announcements_enabled" class="row g-2 mb-3">
                                    <div class="col-md-3">
                                        <label for="ai-req-limit" class="form-label small mb-1">{{ $gettext('Daily request announcement limit') }}</label>
                                        <input id="ai-req-limit" v-model.number="form.request_announcements_daily_limit" type="number" min="1" max="500" class="form-control form-control-sm">
                                    </div>
                                </div>

                                <div class="mt-2 pt-3 border-top">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <span class="fw-semibold small">🛡️ {{ $gettext('Filtros de Pedidos (Moderação)') }}</span>
                                        <span class="small text-body-secondary">{{ $gettext('Bloqueia palavrões, trocadilhos de pegadinha e termos cadastrados antes de ir ao ar.') }}</span>
                                    </div>

                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-0">
                                                <input id="ai-req-filter-auto" v-model="form.request_filter_auto_enabled" class="form-check-input" type="checkbox">
                                                <label class="form-check-label small" for="ai-req-filter-auto">{{ $gettext('Filtro automático de palavrões e trocadilhos') }}</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check form-switch mb-0">
                                                <input id="ai-req-filter-ai" v-model="form.request_filter_ai_enabled" class="form-check-input" type="checkbox">
                                                <label class="form-check-label small" for="ai-req-filter-ai">{{ $gettext('Moderação inteligente por IA (DeepSeek)') }}</label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row g-2 align-items-end mb-3">
                                        <div class="col-md-5">
                                            <label for="ai-req-filter-action" class="form-label small mb-1">{{ $gettext('Quando um termo for bloqueado:') }}</label>
                                            <select id="ai-req-filter-action" v-model="form.request_filter_action" class="form-select form-select-sm">
                                                <option value="block_with_notice">{{ $gettext('Bloquear pedido e avisar o ouvinte (padrão)') }}</option>
                                                <option value="strip_and_accept">{{ $gettext('Aceitar a música sem locução e avisar o ouvinte') }}</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div>
                                        <label class="form-label small mb-1">
                                            {{ $gettext('Lista manual de termos bloqueados') }}
                                            <span class="text-body-secondary">({{ (form.request_blocked_terms ?? []).length }})</span>
                                        </label>
                                        <div class="d-flex gap-2 mb-2">
                                            <input
                                                v-model="newBlockedTerm"
                                                type="text"
                                                class="form-control form-control-sm"
                                                maxlength="80"
                                                :placeholder="$gettext('Ex.: Simas Turbo (pressione Enter ou clique em + Adicionar)')"
                                                @keydown.enter.prevent="addBlockedTerms"
                                            >
                                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" @click="addBlockedTerms">
                                                + {{ $gettext('Adicionar') }}
                                            </button>
                                        </div>
                                        <div v-if="blockedTermError" class="small text-danger mb-2">
                                            {{ blockedTermError }}
                                        </div>
                                        <div
                                            v-if="(form.request_blocked_terms ?? []).length > 0"
                                            class="d-flex flex-column gap-1"
                                            style="max-height: 260px; overflow-y: auto;"
                                        >
                                            <div
                                                v-for="(term, idx) in form.request_blocked_terms"
                                                :key="`${idx}-${term}`"
                                                class="d-flex align-items-center justify-content-between gap-2 px-2 py-1 rounded-2 border ai-surface"
                                            >
                                                <template v-if="editingTermIdx === idx">
                                                    <input
                                                        v-model="editingTermValue"
                                                        type="text"
                                                        class="form-control form-control-sm flex-grow-1"
                                                        maxlength="80"
                                                        @keydown.enter.prevent="saveEditBlockedTerm"
                                                        @keydown.esc.prevent="cancelEditBlockedTerm"
                                                    >
                                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-primary py-0 px-2 text-nowrap"
                                                            @click="saveEditBlockedTerm"
                                                        >
                                                            {{ $gettext('Salvar') }}
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-secondary py-0 px-2 text-nowrap"
                                                            @click="cancelEditBlockedTerm"
                                                        >
                                                            {{ $gettext('Cancelar') }}
                                                        </button>
                                                    </div>
                                                </template>
                                                <template v-else>
                                                    <span class="small text-break flex-grow-1">{{ term }}</span>
                                                    <div class="d-flex align-items-center gap-1 flex-shrink-0">
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-secondary py-0 px-2 text-nowrap"
                                                            @click="startEditBlockedTerm(idx)"
                                                        >
                                                            {{ $gettext('Editar') }}
                                                        </button>
                                                        <button
                                                            type="button"
                                                            class="btn btn-sm btn-outline-danger py-0 px-2 text-nowrap"
                                                            @click="removeBlockedTerm(idx)"
                                                        >
                                                            {{ $gettext('Apagar') }}
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                        <div v-else class="small text-body-secondary">
                                            {{ $gettext('Nenhum termo manual adicionado (o filtro automático já cobre palavrões e pegadinhas clássicas).') }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-12">
                            <div class="p-3 rounded-3 border ai-surface">
                                <div class="mb-2">
                                    <h4 class="h6 mb-1 fw-semibold">{{ $gettext('Hora certa') }}</h4>
                                    <div class="small text-body-secondary">
                                        {{ $gettext('Voz e/ou sinal sonoro no :00 — a música nunca é interrompida.') }}
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <div class="form-check form-switch mb-0">
                                        <input id="ai-ta-enabled" v-model="form.time_announcement.enabled" class="form-check-input" type="checkbox">
                                        <label class="form-check-label fw-semibold" for="ai-ta-enabled">{{ $gettext('Spoken announcement') }}</label>
                                    </div>
                                </div>
                                <div v-if="form.time_announcement.enabled" class="row g-2">
                                    <div class="col-md-4">
                                        <label for="ai-ta-mode" class="form-label small mb-1">{{ $gettext('Time rule') }}</label>
                                        <select id="ai-ta-mode" v-model="form.time_announcement.mode" class="form-select form-select-sm">
                                            <option value="top_of_hour">{{ $gettext('Top of the hour (:00)') }}</option>
                                            <option value="every_x_minutes">{{ $gettext('Every X minutes') }}</option>
                                            <option value="specific_minutes">{{ $gettext('Specific minutes (e.g. 00, 30)') }}</option>
                                        </select>
                                    </div>
                                    <div v-if="form.time_announcement.mode === 'every_x_minutes'" class="col-md-2">
                                        <label for="ai-ta-int" class="form-label small mb-1">{{ $gettext('Minutes') }}</label>
                                        <input id="ai-ta-int" v-model.number="form.time_announcement.interval_minutes" type="number" min="5" max="180" class="form-control form-control-sm">
                                    </div>
                                    <div v-if="form.time_announcement.mode === 'specific_minutes'" class="col-md-3">
                                        <label for="ai-ta-spec" class="form-label small mb-1">{{ $gettext('Minutes (comma separated)') }}</label>
                                        <input id="ai-ta-spec" v-model="specificMinutesText" class="form-control form-control-sm" placeholder="0, 30">
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label for="ai-ta-start" class="form-label small mb-1">{{ $gettext('Start') }}</label>
                                        <input id="ai-ta-start" v-model="form.time_announcement.start_time" type="time" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label for="ai-ta-end" class="form-label small mb-1">{{ $gettext('End') }}</label>
                                        <input id="ai-ta-end" v-model="form.time_announcement.end_time" type="time" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-md-2">
                                        <label for="ai-ta-tol" class="form-label small mb-1">{{ $gettext('Tolerância (min)') }}</label>
                                        <input id="ai-ta-tol" v-model.number="toleranceMinutes" type="number" min="1" max="15" class="form-control form-control-sm">
                                    </div>
                                    <div class="col-12">
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                            <div class="d-flex flex-wrap gap-1">
                                                <button
                                                    v-for="day in weekDays"
                                                    :key="day.value"
                                                    type="button"
                                                    class="btn btn-sm mcast-action-btn"
                                                    :class="{ 'is-active': form.time_announcement.days.includes(day.value) }"
                                                    @click="toggleTaDay(day.value)"
                                                >
                                                    {{ day.label }}
                                                </button>
                                            </div>
                                            <div class="form-check form-switch mb-0">
                                                <input id="ai-ta-combine" v-model="form.time_announcement.combine_with_music" class="form-check-input" type="checkbox">
                                                <label class="form-check-label small" for="ai-ta-combine">{{ $gettext('Combine with next-track announcement (avoid consecutive breaks)') }}</label>
                                            </div>
                                            <div class="col-12 mt-2">
                                                <label class="form-label small fw-semibold mb-1">{{ $gettext('Quando anunciar a hora?') }}</label>
                                                <div class="d-flex flex-column gap-1">
                                                    <div class="form-check">
                                                        <input id="ai-ta-timing-exact" v-model="timingMode" class="form-check-input" type="radio" value="exact">
                                                        <label class="form-check-label small fw-semibold" for="ai-ta-timing-exact">
                                                            {{ $gettext('No :00, por cima da música') }}
                                                        </label>
                                                        <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                                            {{ $gettext('O áudio é pré-gerado em :58/:59 e entra exatamente no :00. A música continua tocando, apenas abaixa (ducking).') }}
                                                        </div>
                                                    </div>
                                                    <div class="form-check">
                                                        <input id="ai-ta-timing-break" v-model="timingMode" class="form-check-input" type="radio" value="break">
                                                        <label class="form-check-label small fw-semibold" for="ai-ta-timing-break">
                                                            {{ $gettext('Na virada da próxima faixa') }}
                                                        </label>
                                                        <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                                            {{ $gettext('A locução é gerada na hora e entra no break após a hora, sem sobrepor a música.') }}
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="d-flex gap-2 align-items-start mt-2 p-2 rounded-2" style="background: rgba(255,90,31,0.08); border: 1px solid rgba(255,90,31,0.28);">
                                                    <span aria-hidden="true">🔊</span>
                                                    <div class="small">
                                                        <strong>{{ $gettext('O que vai acontecer:') }}</strong>
                                                        <span v-if="timingMode === 'exact'">
                                                            {{ $gettext('a voz é pré-gerada em :58/:59 e entra exatamente no :00 por cima da música; a música continua, apenas abaixa.') }}
                                                        </span>
                                                        <span v-else>
                                                            {{ $gettext('a voz é gerada na hora e entra na virada da próxima faixa, dentro do break; a música atual não é sobreposta.') }}
                                                        </span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
</div>
                        </div>
                    </div>
                                        <div class="col-12">
                        <div class="p-3 rounded-3 border ai-surface mt-2">
                            <div class="form-check form-switch mb-0">
                                <input id="ai-invite-enabled" v-model="form.invite_chat_enabled" class="form-check-input" type="checkbox">
                                <label class="form-check-label fw-semibold" for="ai-invite-enabled">
                                    {{ $gettext('Divulgar chat e pedidos nas locuções') }}
                                </label>
                                <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                    {{ $gettext('O locutor convida o ouvinte a participar do chat ao vivo e a pedir músicas pelo chat e pelo site. Desligado por padrão; respeita cooldown e só cita o chat quando ele está aberto.') }}
                                </div>
                            </div>
                            <div v-if="form.invite_chat_enabled" class="row g-2 mt-1">
                                <div class="col-md-8">
                                    <label for="ai-invite-url" class="form-label small mb-1">{{ $gettext('Endereço do site (opcional)') }}</label>
                                    <input id="ai-invite-url" v-model.trim="form.invite_site_url" type="url" class="form-control form-control-sm" placeholder="https://sua-radio.com.br">
                                    <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                        {{ $gettext('Se vazio, usa o endereço já cadastrado da estação. O locutor cita apenas o domínio.') }}
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label for="ai-invite-cooldown" class="form-label small mb-1">{{ $gettext('Intervalo mínimo (min)') }}</label>
                                    <input id="ai-invite-cooldown" v-model.number="form.invite_cooldown_minutes" type="number" min="0" max="1440" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>
                        <div class="p-3 rounded-3 border ai-surface mt-2">
                            <div class="form-check form-switch mb-0">
                                <input id="ai-economy-enabled" v-model="form.pause_when_no_humans" class="form-check-input" type="checkbox">
                                <label class="form-check-label fw-semibold" for="ai-economy-enabled">
                                    💤 {{ $gettext('Economia de Tokens — Pausar locução IA sem ouvintes humanos') }}
                                </label>
                                <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                    {{ $gettext('Evita gastar tokens de LLM e TTS quando há apenas bots ou nenhum ouvinte real conectado. Retoma automaticamente assim que um ouvinte humano entrar.') }}
                                </div>
                            </div>
                            <div v-if="form.pause_when_no_humans" class="row g-2 mt-2">
                                <div class="col-md-4">
                                    <label for="ai-economy-min-humans" class="form-label small mb-1">{{ $gettext('Mínimo de ouvintes humanos') }}</label>
                                    <input id="ai-economy-min-humans" v-model.number="form.min_human_listeners" type="number" min="1" max="50" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-4">
                                    <label for="ai-economy-min-secs" class="form-label small mb-1">{{ $gettext('Tempo mínimo conectado (s)') }}</label>
                                    <input id="ai-economy-min-secs" v-model.number="form.min_listener_seconds" type="number" min="0" max="300" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-4">
                                    <label for="ai-economy-grace" class="form-label small mb-1">{{ $gettext('Carência antes de pausar (min)') }}</label>
                                    <input id="ai-economy-grace" v-model.number="form.pause_grace_minutes" type="number" min="0" max="60" class="form-control form-control-sm">
                                </div>
                                <div class="col-12">
                                    <label for="ai-economy-bots" class="form-label small mb-1">{{ $gettext('User-Agents extras ignorados como bot (opcional, separados por vírgula)') }}</label>
                                    <input id="ai-economy-bots" v-model.trim="form.bot_user_agents" type="text" class="form-control form-control-sm" placeholder="tunein, streema, zeno, mytuner">
                                    <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                        {{ $gettext('Já ignora automaticamente: bot, crawler, spider, curl, wget, python, ffmpeg, lavf, mcast-netdiag, monitor, uptime, go-http-client, headless e user-agent vazio.') }}
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label for="ai-economy-ips" class="form-label small mb-1">{{ $gettext('IPs ignorados como bot/serviço (opcional, separados por vírgula)') }}</label>
                                    <input id="ai-economy-ips" v-model.trim="form.bot_ips" type="text" class="form-control form-control-sm" placeholder="203.0.113.10, 198.51.100.25">
                                    <div class="small text-body-secondary" style="font-size: 0.72rem;">
                                        {{ $gettext('Aceita IP exato ou prefixo (ex.: 191.252.212.). Conexões desses IPs não contam como ouvintes humanos.') }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button
                            type="submit"
                            class="btn btn-primary fw-semibold px-4"
                            style="background-color: var(--mc-primary, #ff5a1f); border-color: var(--mc-primary, #ff5a1f); color: #ffffff;"
                        >
                            💾 {{ saving ? $gettext('Saving...') : $gettext('Save automation settings') }}
                        </button>
                    </div>
                </fieldset>
            </form>

            <div class="card-body border-top">
                <h4 class="h6 mb-1">{{ $gettext('Generate preview') }}</h4>
                <p class="small text-body-secondary mb-2">
                    {{ $gettext('Generate a real script and voice preview using the scheduled announcer before enabling automation. Uses your DeepSeek and voice provider accounts.') }}
                </p>
                <form class="row g-2 align-items-end" @submit.prevent="generatePreview">
                    <div class="col-md-3">
                        <label for="auto-prev-artist" class="form-label small mb-1">{{ $gettext('Next track artist') }}</label>
                        <input id="auto-prev-artist" v-model="previewArtist" class="form-control form-control-sm" :disabled="busy || previewing" placeholder="Lionel Richie">
                    </div>
                    <div class="col-md-3">
                        <label for="auto-prev-title" class="form-label small mb-1">{{ $gettext('Next track title') }}</label>
                        <input id="auto-prev-title" v-model="previewTitle" class="form-control form-control-sm" :disabled="busy || previewing" placeholder="All Night Long" required>
                    </div>
                    <div class="col-md-3">
                        <label for="auto-prev-prog" class="form-label small mb-1">{{ $gettext('Active program (optional)') }}</label>
                        <select id="auto-prev-prog" v-model="previewProgramId" class="form-select form-select-sm" :disabled="busy || previewing">
                            <option value="">{{ $gettext('No active program') }}</option>
                            <option v-for="program in programs" :key="program.id" :value="String(program.id)">{{ program.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="auto-prev-mode" class="form-label small mb-1">{{ $gettext('Preview mode') }}</label>
                        <select id="auto-prev-mode" v-model="previewMode" class="form-select form-select-sm" :disabled="busy || previewing">
                            <option value="combined">{{ $gettext('Music + time') }}</option>
                            <option value="music_only">{{ $gettext('Music only') }}</option>
                            <option value="time_only">{{ $gettext('Time only') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-sm mcast-action-btn w-100" :disabled="busy || previewing || (previewMode !== 'time_only' && !previewTitle.trim())">
                            {{ previewing ? $gettext('Generating preview...') : $gettext('Generate preview') }}
                        </button>
                    </div>
                </form>
                <div v-if="localError" role="alert" class="alert alert-danger mt-2 mb-0 py-2 small">{{ localError }}</div>
                <div v-if="previewResult" class="mt-3 p-3 rounded-3 border ai-surface">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <strong>{{ previewResult.announcer.name }}</strong>
                        <span class="badge text-bg-primary">{{ previewResult.source === 'program' ? $gettext('By program') : $gettext('By time schedule') }}</span>
                        <span class="small text-body-secondary">{{ previewResult.duration }}s</span>
                    </div>
                    <p class="small mb-1">{{ previewResult.text }}</p>
                    <p v-if="previewResult.spoken_text" class="small text-body-secondary mb-2">
                        <strong>{{ $gettext('Sent to voice:') }}</strong> {{ previewResult.spoken_text }}
                    </p>
                    <audio v-if="previewAudioUrl" :key="previewAudioUrl" class="w-100" controls preload="none" :src="previewAudioUrl" />
                </div>
            </div>
        </section>

        <section v-if="section !== 'automation'" class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h3 class="h6 mb-0">
                    {{ $gettext('Intervention history') }}
                    <span class="text-body-secondary">({{ filteredHistory.length }}<template v-if="filteredHistory.length !== history.length"> / {{ history.length }}</template>)</span>
                </h3>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input
                        v-model.trim="historySearch"
                        type="search"
                        class="form-control form-control-sm"
                        style="min-width: 210px; max-width: 260px;"
                        :placeholder="$gettext('Buscar no histórico (texto, música, fonte...)')"
                    >
                    <select v-model="historyAnnouncerFilter" class="form-select form-select-sm" style="width: auto;">
                        <option value="">{{ $gettext('Todos locutores') }}</option>
                        <option v-for="name in historyAnnouncerOptions" :key="name" :value="name">{{ name }}</option>
                    </select>
                    <select v-model="historyTriggerFilter" class="form-select form-select-sm" style="width: auto;">
                        <option value="">{{ $gettext('Todos gatilhos') }}</option>
                        <option v-for="trig in historyTriggerOptions" :key="trig" :value="trig">{{ trig }}</option>
                    </select>
                    <select v-model="historyStatusFilter" class="form-select form-select-sm" style="width: auto;">
                        <option value="">{{ $gettext('Todos estados') }}</option>
                        <option v-for="st in historyStatusOptions" :key="st" :value="st">{{ statusLabel(st) }}</option>
                    </select>
                </div>
            </div>
            <div class="card-body">
                <p v-if="filteredHistory.length === 0" class="small text-body-secondary mb-0">
                    {{ history.length === 0 ? $gettext('No interventions generated yet.') : $gettext('Nenhuma intervenção encontrada para os filtros aplicados.') }}
                </p>
                <div v-else class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr class="small text-body-secondary">
                                <th>{{ $gettext('Gerado em') }}</th>
                                <th>{{ $gettext('No ar') }}</th>
                                <th>{{ $gettext('Locutor') }}</th>
                                <th>{{ $gettext('Gatilho') }}</th>
                                <th>{{ $gettext('Status') }}</th>
                                <th>{{ $gettext('Roteiro / Erro') }}</th>
                                <th class="text-end">{{ $gettext('Log') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template v-for="item in pagedHistory" :key="item.id">
                                <tr class="small">
                                    <td class="text-nowrap">{{ formatHistoryDateTime(item.created_at) }}</td>
                                    <td class="text-nowrap">
                                        <span v-if="item.played_at" class="text-success fw-semibold">{{ formatHistoryDateTime(item.played_at) }}</span>
                                        <span v-else-if="item.scheduled_at" class="text-body-secondary">prev. {{ item.scheduled_at.slice(11, 16) }}</span>
                                        <span v-else class="text-body-secondary">—</span>
                                    </td>
                                    <td class="text-nowrap">{{ item.announcer_name || '-' }}</td>
                                    <td class="text-nowrap">
                                        <span class="badge text-bg-secondary">{{ interactionLabel(item) }}</span>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge" :class="statusBadge(item.status)">{{ statusLabel(item.status) }}</span>
                                    </td>
                                    <td>
                                        <div v-if="item.text">{{ item.text }}</div>
                                        <div v-if="item.error" class="text-danger">{{ item.error }}</div>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2"
                                            @click="toggleHistoryDetail(item.id)"
                                        >
                                            {{ expandedHistoryId === item.id ? '▲' : '▼' }} {{ $gettext('Detalhes') }}
                                        </button>
                                    </td>
                                </tr>
                                <tr v-if="expandedHistoryId === item.id" class="small">
                                    <td colspan="7" class="p-3" style="background: rgba(148,163,184,0.06);">
                                        <div class="row g-2">
                                            <div class="col-md-6">
                                                <div class="fw-semibold mb-1">🧠 {{ $gettext('Decisão da IA') }}</div>
                                                <div><span class="text-body-secondary">{{ $gettext('Origem / Motivo') }}:</span> <code>{{ item.decision_reason || item.source || '-' }}</code></div>
                                                <div v-if="item.requested_mode || item.effective_mode">
                                                    <span class="text-body-secondary">{{ $gettext('Entrega') }}:</span>
                                                    {{ item.requested_mode || '-' }} → <strong>{{ item.effective_mode || '-' }}</strong>
                                                    <span v-if="item.fallback_reason" class="text-warning"> ({{ item.fallback_reason }})</span>
                                                </div>
                                                <div v-if="item.prev_track"><span class="text-body-secondary">{{ $gettext('Música anterior') }}:</span> {{ item.prev_track }}</div>
                                                <div v-if="item.track"><span class="text-body-secondary">{{ $gettext('Próxima música') }}:</span> {{ item.track }}</div>
                                                <div v-if="item.duration"><span class="text-body-secondary">{{ $gettext('Duração da fala') }}:</span> {{ item.duration }}s</div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="fw-semibold mb-1">📰 {{ $gettext('Conteúdo consultado') }}</div>
                                                <div v-if="item.content_source || item.content_module">
                                                    <div><span class="text-body-secondary">{{ $gettext('Módulo / Fonte') }}:</span> {{ item.content_module || '-' }} · <strong>{{ item.content_source || '-' }}</strong></div>
                                                    <div v-if="item.content_url">
                                                        <a :href="item.content_url" target="_blank" rel="noopener noreferrer" class="text-truncate d-inline-block" style="max-width: 100%;">{{ item.content_url }}</a>
                                                    </div>
                                                    <div v-if="item.content_summary" class="text-body-secondary mt-1">{{ item.content_summary }}</div>
                                                </div>
                                                <div v-else class="text-body-secondary">{{ $gettext('Nenhuma fonte externa do Content Hub utilizada nesta intervenção.') }}</div>
                                                <div v-if="item.spoken_text" class="mt-2 pt-2 border-top">
                                                    <div class="fw-semibold mb-1">🎙️ {{ $gettext('Texto enviado à voz (TTS)') }}</div>
                                                    <div class="text-body-secondary">{{ item.spoken_text }}</div>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <div v-if="historyTotalPages > 1" class="d-flex justify-content-between align-items-center mt-3 small">
                    <span class="text-body-secondary">
                        {{ $gettext('Page') }} {{ historyPage }} / {{ historyTotalPages }}
                    </span>
                    <div class="btn-group btn-group-sm">
                        <button type="button" class="btn btn-outline-secondary" :disabled="historyPage <= 1" @click="historyPage--">
                            ‹ {{ $gettext('Previous') }}
                        </button>
                        <button type="button" class="btn btn-outline-secondary" :disabled="historyPage >= historyTotalPages" @click="historyPage++">
                            {{ $gettext('Next') }} ›
                        </button>
                    </div>
                </div>
            </div>
        </section>
    </div>
    <media-browser-modal
        ref="$signalBrowser"
        mode="file"
        :confirm-label="$gettext('OK')"
        @select="onSignalAudioSelect"
    />
</template>

<script setup lang="ts">
import { computed, reactive, ref, useTemplateRef, watch } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import type { StationProgram } from "~/components/Stations/AiAnnouncersSchedule.vue";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

export type TimeAnnouncementSettings = {
    enabled: boolean;
    mode: "top_of_hour" | "every_x_minutes" | "specific_minutes";
    interval_minutes: number;
    specific_minutes: number[];
    days: number[];
    start_time: string;
    end_time: string;
    combine_with_music: boolean;
    overlay_enabled: boolean;
    tolerance_seconds: number;
};

export type AutomationSettings = {
    enabled: boolean;
    radio_name: string;
    guidelines: string;
    target_seconds: number;
    frequency_mode: "songs" | "minutes";
    frequency_value: number;
    daily_limit: number;
    delivery_mode?: "separated" | "mixed_over_music";
    mix_duck_percent?: number;
    mix_delay_seconds?: number;
    clive_delay_seconds?: number;
    announce_name_enabled?: boolean;
    announce_name_every?: number;
    greeting_enabled?: boolean;
    greeting_every?: number;
    greeting_morning_start?: string;
    greeting_afternoon_start?: string;
    greeting_night_start?: string;
    shift_intro_enabled?: boolean;
    shift_farewell_enabled?: boolean;
    shift_farewell_announce_return?: boolean;
    lunch_greeting_enabled?: boolean;
    lunch_greeting_start?: string;
    lunch_greeting_end?: string;
    program_mention_enabled?: boolean;
    program_mentions_per_hour?: number;
    backsell_enabled?: boolean;
    weekday_awareness_enabled?: boolean;
    weekday_awareness_frequency?: "low" | "medium" | "high";
    vary_length_enabled?: boolean;
    respect_intro_ramp_enabled?: boolean;
    natural_minimal_phrasing_enabled?: boolean;
    smooth_ducking_enabled?: boolean;
    title_hook_enabled?: boolean;
    tone_profile?: string;
    spontaneity_level?: string;
    request_announcements_enabled?: boolean;
    request_announcements_daily_limit?: number;
    request_filter_auto_enabled?: boolean;
    request_filter_ai_enabled?: boolean;
    request_filter_action?: "block_with_notice" | "strip_and_accept";
    request_blocked_terms?: string[];
    time_announcement?: TimeAnnouncementSettings;
    invite_chat_enabled?: boolean;
    invite_site_url?: string;
    invite_cooldown_minutes?: number;
    pause_when_no_humans?: boolean;
    min_human_listeners?: number;
    min_listener_seconds?: number;
    pause_grace_minutes?: number;
    bot_user_agents?: string;
    bot_ips?: string;
    time_signal: {
        enabled: boolean;
        media_path: string;
        days: number[];
        start_time: string;
        end_time: string;
        volume_db: number;
    };
};

export type HistoryEntry = {
    id: string;
    created_at: string;
    scheduled_at?: string | null;
    played_at?: string | null;
    type: string;
    interaction_type?: string;
    announcer_name: string;
    source: string;
    decision_reason?: string;
    content_module?: string;
    content_source?: string;
    content_url?: string;
    content_summary?: string;
    requested_mode?: string;
    effective_mode?: string;
    fallback_reason?: string | null;
    prev_track?: string;
    track: string;
    duration?: number;
    text: string;
    spoken_text?: string;
    status: string;
    error: string | null;
};

const props = defineProps<{
    apiUrl: string;
    automation: AutomationSettings;
    history: HistoryEntry[];
    programs: StationProgram[];
    busy: boolean;
    section?: "all" | "automation" | "history";
}>();

const emit = defineEmits<{
    (e: "updated", data: any): void;
    (e: "error", message: string): void;
}>();

const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();

const saving = ref(false);
const previewing = ref(false);
const previewArtist = ref("Lionel Richie");
const previewTitle = ref("All Night Long");
const previewProgramId = ref("");
const previewMode = ref<"combined" | "music_only" | "time_only">("combined");
const previewAudioUrl = ref("");
const localError = ref("");
const previewResult = ref<{
    announcer: { name: string };
    source: string;
    text: string;
    spoken_text?: string;
    duration: number;
} | null>(null);

const defaultTa = (): TimeAnnouncementSettings => ({
    enabled: false,
    mode: "top_of_hour",
    interval_minutes: 30,
    specific_minutes: [0, 30],
    days: [1, 2, 3, 4, 5, 6, 7],
    start_time: "06:00",
    end_time: "23:00",
    combine_with_music: true,
    overlay_enabled: false,
    tolerance_seconds: 300,
});

const toleranceMinutes = computed({
    get: () =>
        Math.max(
            1,
            Math.min(
                15,
                Math.round(
                    (form.time_announcement.tolerance_seconds || 300) / 60,
                ),
            ),
        ),
    set: (val: number) => {
        const mins = Math.max(1, Math.min(15, Math.round(Number(val) || 5)));
        form.time_announcement.tolerance_seconds = mins * 60;
    },
});

const form = reactive<
    AutomationSettings & {
        time_announcement: TimeAnnouncementSettings;
        delivery_mode_by_type: Record<string, string>;
        voice_gain_db: number;
    }
>({
    clive_delay_seconds: 4,
    invite_chat_enabled: false,
    invite_site_url: "",
    invite_cooldown_minutes: 60,
    pause_when_no_humans: false,
    min_human_listeners: 1,
    min_listener_seconds: 15,
    pause_grace_minutes: 5,
    bot_user_agents: "",
    bot_ips: "",
    announce_name_enabled: true,
    announce_name_every: 3,
    greeting_enabled: true,
    greeting_every: 3,
    greeting_morning_start: "05:00",
    greeting_afternoon_start: "12:00",
    greeting_night_start: "18:00",
    request_filter_auto_enabled: true,
    request_filter_ai_enabled: true,
    request_filter_action: "block_with_notice",
    request_blocked_terms: [],
    ...props.automation,
    delivery_mode: props.automation.delivery_mode || "mixed_over_music",
    delivery_mode_by_type: {
        ...((props.automation as any).delivery_mode_by_type ?? {}),
    },
    voice_gain_db: Number((props.automation as any).voice_gain_db ?? 0),
    time_announcement: {
        ...defaultTa(),
        ...(props.automation.time_announcement ?? {}),
    },
    time_signal: {
        enabled: false,
        media_path: "",
        days: [1, 2, 3, 4, 5, 6, 7],
        start_time: "00:00",
        end_time: "23:59",
        volume_db: 0,
        ...((props.automation as any).time_signal ?? {}),
    },
});

const timingMode = computed<"exact" | "break">({
    get: () => (form.time_announcement.overlay_enabled ? "exact" : "break"),
    set: (value) => {
        form.time_announcement.overlay_enabled = value === "exact";
    },
});

const $signalBrowser = useTemplateRef<{ open: (path?: string | null) => void }>(
    "$signalBrowser",
);

const openSignalAudioBrowser = () => {
    $signalBrowser.value?.open(form.time_signal.media_path || null);
};

const onSignalAudioSelect = (path: string) => {
    form.time_signal.media_path = path;
};

const toggleSignalDay = (day: number) => {
    const days = form.time_signal.days;
    const idx = days.indexOf(day);
    if (idx >= 0) days.splice(idx, 1);
    else days.push(day);
    days.sort((a, b) => a - b);
};

const newBlockedTerm = ref("");
const editingTermIdx = ref<number | null>(null);
const editingTermValue = ref("");
const blockedTermError = ref("");

const addBlockedTerms = () => {
    blockedTermError.value = "";
    const raw = newBlockedTerm.value.trim();
    if (!raw) return;
    const current = Array.isArray(form.request_blocked_terms)
        ? [...form.request_blocked_terms]
        : [];
    const seen = new Set(current.map((t) => t.toLowerCase()));
    for (const part of raw.split(/[\r\n,]+/)) {
        if (current.length >= 300) {
            blockedTermError.value = $gettext(
                "Limite máximo de 300 termos manuais atingido.",
            );
            break;
        }
        const clean = part.replace(/\s+/g, " ").trim();
        if (clean.length < 2 || clean.length > 80) continue;
        const key = clean.toLowerCase();
        if (seen.has(key)) continue;
        seen.add(key);
        current.push(clean);
    }
    form.request_blocked_terms = current;
    newBlockedTerm.value = "";
};

const startEditBlockedTerm = (idx: number) => {
    const current = Array.isArray(form.request_blocked_terms)
        ? form.request_blocked_terms
        : [];
    editingTermIdx.value = idx;
    editingTermValue.value = current[idx] ?? "";
    blockedTermError.value = "";
};

const cancelEditBlockedTerm = () => {
    editingTermIdx.value = null;
    editingTermValue.value = "";
    blockedTermError.value = "";
};

const saveEditBlockedTerm = (): boolean => {
    const idx = editingTermIdx.value;
    if (idx === null || !Array.isArray(form.request_blocked_terms)) return true;
    const clean = editingTermValue.value.replace(/\s+/g, " ").trim();
    if (clean.length < 2 || clean.length > 80) {
        blockedTermError.value = $gettext(
            "O termo deve ter entre 2 e 80 caracteres.",
        );
        return false;
    }
    const key = clean.toLowerCase();
    const duplicate = form.request_blocked_terms.some(
        (t, i) => i !== idx && t.toLowerCase() === key,
    );
    if (duplicate) {
        blockedTermError.value = $gettext("Este termo já está na lista.");
        return false;
    }
    form.request_blocked_terms[idx] = clean;
    cancelEditBlockedTerm();
    return true;
};

const removeBlockedTerm = (idx: number) => {
    if (!Array.isArray(form.request_blocked_terms)) return;
    if (editingTermIdx.value === idx) {
        cancelEditBlockedTerm();
    } else if (editingTermIdx.value !== null && editingTermIdx.value > idx) {
        editingTermIdx.value -= 1;
    }
    form.request_blocked_terms.splice(idx, 1);
};
const interactionTypes = computed(() => [
    { key: "music", label: $gettext("Music talk") },
    { key: "music_facts", label: $gettext("Music facts") },
    { key: "weather", label: $gettext("Weather") },
    { key: "news", label: $gettext("News") },
    { key: "sports", label: $gettext("Sports") },
    { key: "events", label: $gettext("Events") },
    { key: "campaigns", label: $gettext("Campaigns") },
    { key: "curiosities", label: $gettext("Curiosities") },
    { key: "request", label: $gettext("Listener requests") },
    { key: "time", label: $gettext("Time check") },
    { key: "shift_intro", label: $gettext("Shift opening") },
    { key: "shift_farewell", label: $gettext("Shift farewell") },
]);
const effectiveModeForType = (key: string): string => {
    const ov = form.delivery_mode_by_type?.[key];
    return ov === "separated" || ov === "mixed_over_music"
        ? ov
        : form.delivery_mode || "mixed_over_music";
};
const hasAnyMixedOverride = computed(() =>
    Object.values(form.delivery_mode_by_type ?? {}).includes(
        "mixed_over_music",
    ),
);
const setTypeDeliveryMode = (key: string, val: string) => {
    if (!form.delivery_mode_by_type) form.delivery_mode_by_type = {};
    if (val === "default") delete form.delivery_mode_by_type[key];
    else form.delivery_mode_by_type[key] = val;
};
const specificMinutesText = ref(
    form.time_announcement.specific_minutes.join(", "),
);
watch(
    () => props.automation,
    (val) => {
        Object.assign(form, val);
        form.request_blocked_terms = Array.isArray(
            (val as any).request_blocked_terms,
        )
            ? [...(val as any).request_blocked_terms]
            : [];
        form.delivery_mode_by_type = {
            ...((val as any).delivery_mode_by_type ?? {}),
        };
        form.time_announcement = {
            ...defaultTa(),
            ...(val.time_announcement ?? {}),
        };
        specificMinutesText.value =
            form.time_announcement.specific_minutes.join(", ");
    },
    { deep: true },
);

const weekDays = computed(() => [
    { value: 1, label: $gettext("Mon") },
    { value: 2, label: $gettext("Tue") },
    { value: 3, label: $gettext("Wed") },
    { value: 4, label: $gettext("Thu") },
    { value: 5, label: $gettext("Fri") },
    { value: 6, label: $gettext("Sat") },
    { value: 7, label: $gettext("Sun") },
]);

const toggleTaDay = (day: number) => {
    const days = form.time_announcement.days;
    const idx = days.indexOf(day);
    if (idx >= 0) days.splice(idx, 1);
    else days.push(day);
    days.sort((a, b) => a - b);
};

const historyPage = ref(1);
const expandedHistoryId = ref<string | null>(null);
const toggleHistoryDetail = (id: string) => {
    expandedHistoryId.value = expandedHistoryId.value === id ? null : id;
};
const interactionLabel = (item: HistoryEntry): string => {
    const map: Record<string, string> = {
        shift_intro: $gettext("Abertura"),
        shift_farewell: $gettext("Despedida"),
        time: $gettext("Hora Certa"),
        news: $gettext("Notícias"),
        weather: $gettext("Clima"),
        traffic: $gettext("Trânsito"),
        sports: $gettext("Esportes"),
        trivia: $gettext("Curiosidade"),
        cultural_trivia: $gettext("Curiosidade cultural"),
        music_facts: $gettext("Curiosidade musical"),
        music: $gettext("Música"),
        request: $gettext("Pedido de ouvinte"),
        chat_on_air: $gettext("Chat ao vivo"),
        manual: $gettext("Manual"),
        auto: $gettext("Automático"),
        events: $gettext("Eventos"),
        station_campaigns: $gettext("Campanha"),
    };
    const key = item.interaction_type || item.content_module || item.type || "";
    return map[key] || key || "-";
};
const historySearch = ref("");
const historyAnnouncerFilter = ref("");
const historyTriggerFilter = ref("");
const historyStatusFilter = ref("");

const formatHistoryDateTime = (raw: string | null | undefined): string => {
    const s = String(raw || "").trim();
    const m = s.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}:\d{2}:\d{2})/);
    if (m) {
        return `${m[4]} - ${m[3]}/${m[2]}/${m[1]}`;
    }
    return s || "—";
};

const historyAnnouncerOptions = computed(() => {
    const set = new Set<string>();
    for (const item of props.history) {
        if (item.announcer_name) set.add(item.announcer_name);
    }
    return Array.from(set).sort();
});

const historyTriggerOptions = computed(() => {
    const set = new Set<string>([$gettext("Pedido de ouvinte")]);
    for (const item of props.history) {
        const lbl = interactionLabel(item);
        if (lbl && lbl !== "-") set.add(lbl);
    }
    return Array.from(set).sort();
});

const historyStatusOptions = computed(() => {
    const set = new Set<string>();
    for (const item of props.history) {
        if (item.status) set.add(item.status);
    }
    return Array.from(set);
});

const filteredHistory = computed(() => {
    const q = historySearch.value.toLowerCase();
    return props.history.filter((item: any) => {
        if (
            historyAnnouncerFilter.value &&
            item.announcer_name !== historyAnnouncerFilter.value
        )
            return false;
        if (
            historyTriggerFilter.value &&
            interactionLabel(item) !== historyTriggerFilter.value
        )
            return false;
        if (
            historyStatusFilter.value &&
            item.status !== historyStatusFilter.value
        )
            return false;
        if (!q) return true;
        const haystack = [
            item.created_at,
            formatHistoryDateTime(item.created_at),
            item.played_at,
            formatHistoryDateTime(item.played_at),
            item.announcer_name,
            interactionLabel(item),
            statusLabel(item.status),
            item.text,
            item.spoken_text,
            item.error,
            item.next_track,
            item.content_module,
            item.content_source,
            item.content_url,
            item.reason,
        ]
            .filter(Boolean)
            .join(" ")
            .toLowerCase();
        return haystack.includes(q);
    });
});

const historyPerPage = 10;
const historyTotalPages = computed(() =>
    Math.max(1, Math.ceil(filteredHistory.value.length / historyPerPage)),
);
const pagedHistory = computed(() => {
    const start = (historyPage.value - 1) * historyPerPage;
    return filteredHistory.value.slice(start, start + historyPerPage);
});
watch(
    [
        historySearch,
        historyAnnouncerFilter,
        historyTriggerFilter,
        historyStatusFilter,
    ],
    () => {
        historyPage.value = 1;
    },
);
watch(
    () => filteredHistory.value.length,
    () => {
        if (historyPage.value > historyTotalPages.value) {
            historyPage.value = historyTotalPages.value;
        }
    },
);

const statusBadge = (status: string) => {
    if (status === "played") return "text-bg-success";
    if (status === "ok" || status === "queued") return "text-bg-info";
    if (status === "discarded") return "text-bg-warning";
    return "text-bg-danger";
};
const statusLabel = (status: string) => {
    if (status === "played") return $gettext("Played");
    if (status === "queued") return $gettext("Queued");
    if (status === "ok") return $gettext("Preview");
    if (status === "discarded") return $gettext("Discarded");
    if (status === "error") return $gettext("Error");
    return status;
};

const reportError = (cause: unknown) => {
    const respData = (
        cause as {
            response?: {
                data?: { message?: string; formatted_message?: string };
            };
        }
    )?.response?.data;
    const rawMessage =
        typeof respData?.message === "string" && respData.message.trim() !== ""
            ? respData.message.trim()
            : typeof respData?.formatted_message === "string" &&
                respData.formatted_message.trim() !== ""
              ? respData.formatted_message.trim()
              : "";
    const translated =
        rawMessage !== ""
            ? $gettext(rawMessage)
            : $gettext("Could not complete the AI announcer request.");
    localError.value = translated;
    emit("error", translated);
};

const saveAutomation = async () => {
    if (props.busy || saving.value) return;
    if (editingTermIdx.value !== null && !saveEditBlockedTerm()) return;
    saving.value = true;
    localError.value = "";
    emit("error", "");
    try {
        const parsedMinutes = specificMinutesText.value
            .split(",")
            .map((v) => Number.parseInt(v.trim(), 10))
            .filter((n) => !Number.isNaN(n) && n >= 0 && n <= 59);
        const payload = {
            ...form,
            time_announcement: {
                ...form.time_announcement,
                specific_minutes: parsedMinutes,
            },
        };
        const { data } = await axios.put(`${props.apiUrl}/automation`, payload);
        emit("updated", data);
        notifySuccess($gettext("Automation settings saved."));
    } catch (cause) {
        reportError(cause);
    } finally {
        saving.value = false;
    }
};

const generatePreview = async () => {
    if (
        props.busy ||
        previewing.value ||
        (previewMode.value !== "time_only" && !previewTitle.value.trim())
    )
        return;
    previewing.value = true;
    localError.value = "";
    emit("error", "");
    previewAudioUrl.value = "";
    try {
        const { data } = await axios.post(
            `${props.apiUrl}/automation/preview`,
            {
                artist: previewArtist.value,
                title: previewTitle.value,
                program_id: previewProgramId.value
                    ? Number(previewProgramId.value)
                    : null,
                include_time: previewMode.value !== "music_only",
                time_only: previewMode.value === "time_only",
            },
            { timeout: 70000 },
        );
        previewResult.value = data;
        previewAudioUrl.value = `${props.apiUrl}/automation/preview-audio?t=${Date.now()}`;
        const refreshed = await axios.get(props.apiUrl);
        emit("updated", refreshed.data);
        notifySuccess($gettext("Preview ready. Press play to listen."));
    } catch (cause) {
        reportError(cause);
    } finally {
        previewing.value = false;
    }
};

const mixTrackQuery = ref("");
const searchingMixTracks = ref(false);
const mixTrackResults = ref<
    Array<{ request_id: string; song: { title: string; artist: string } }>
>([]);
const selectedMixTrack = ref<{
    request_id: string;
    song: { title: string; artist: string };
} | null>(null);
const mixPreviewing = ref(false);
const mixPreviewResult = ref<any>(null);
const mixPreviewAudioUrl = ref("");

const searchMixTracks = async () => {
    searchingMixTracks.value = true;
    selectedMixTrack.value = null;
    try {
        const reqUrl = props.apiUrl.replace(/\/ai-announcers$/, "/requests");
        const { data } = await axios.get(reqUrl, {
            params: {
                internal: true,
                rowCount: 15,
                current: 1,
                searchPhrase: mixTrackQuery.value.trim(),
            },
        });
        mixTrackResults.value = Array.isArray(data) ? data : (data?.rows ?? []);
    } catch {
        mixTrackResults.value = [];
    } finally {
        searchingMixTracks.value = false;
    }
};

const generateMixedPreview = async () => {
    if (mixPreviewing.value) return;
    mixPreviewing.value = true;
    mixPreviewAudioUrl.value = "";
    localError.value = "";
    try {
        const { data } = await axios.post(
            `${props.apiUrl}/automation/mixed-preview`,
            {
                media_id: selectedMixTrack.value?.request_id ?? "",
                delivery_mode: form.delivery_mode || "separated",
                mix_duck_percent: form.mix_duck_percent ?? 20,
                mix_delay_seconds: form.mix_delay_seconds ?? 1.0,
            },
            { timeout: 70000 },
        );
        mixPreviewResult.value = data;
        mixPreviewAudioUrl.value = `${props.apiUrl}/automation/mixed-preview-audio?t=${Date.now()}`;
        notifySuccess($gettext("Preview ready. Press play to listen."));
    } catch (cause) {
        reportError(cause);
    } finally {
        mixPreviewing.value = false;
    }
};
</script>

<style scoped>
.ai-gain-slider {
    -webkit-appearance: none;
    appearance: none;
    display: block;
    width: 100% !important;
    max-width: 100% !important;
    height: 8px;
    border-radius: 999px;
    outline: none;
    cursor: pointer;
    background: linear-gradient(
        to right,
        var(--mc-primary, #ff5a1f) 0%,
        var(--mc-primary, #ff5a1f) var(--gain-pct, 50%),
        rgba(148, 163, 184, 0.28) var(--gain-pct, 50%),
        rgba(148, 163, 184, 0.28) 100%
    );
}
.ai-gain-slider::-webkit-slider-thumb {
    -webkit-appearance: none;
    appearance: none;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #ffffff;
    border: 2px solid var(--mc-primary, #ff5a1f);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35);
    cursor: pointer;
}
.ai-gain-slider::-moz-range-thumb {
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #ffffff;
    border: 2px solid var(--mc-primary, #ff5a1f);
    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.35);
    cursor: pointer;
}
</style>
