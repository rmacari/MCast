<template>
    <div class="d-flex flex-column gap-3 ai-announcers">
        <section class="card overflow-hidden">
            <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <h2 class="h5 mb-0">{{ $gettext('AI announcers') }}</h2>
                        <span class="badge rounded-pill" :class="state.automation.enabled || state.automation.time_announcement?.enabled ? 'text-bg-success' : 'text-bg-secondary'">
                            {{ state.automation.enabled || state.automation.time_announcement?.enabled ? $gettext('Automation Active') : $gettext('Automation Inactive') }}
                        </span>
                    </div>
                    <p class="text-body-secondary small mb-0">
                        {{ state.announcers.length }} {{ $gettext('announcers') }} · {{ activeScheduleCount }} {{ $gettext('active schedules') }} · {{ state.timezone }}
                    </p>
                </div>
                <button type="button" class="btn mcast-action-btn" :disabled="busy" @click="activeTab = 'announcers'; newAnnouncer()"><icon-ic-add aria-hidden="true" /> {{ $gettext('New announcer') }}</button>
            </div>
            <div v-if="ready" class="ai-tabs border-top px-3 py-2 d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'announcers' }" @click="activeTab = 'announcers'">
                    {{ $gettext('Announcers') }} <span class="badge text-bg-secondary ms-1">{{ state.announcers.length }}</span>
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'schedule' }" @click="activeTab = 'schedule'">
                    {{ $gettext('Schedule') }} <span class="badge text-bg-secondary ms-1">{{ activeScheduleCount }}</span>
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'automation' }" @click="activeTab = 'automation'">
                    {{ $gettext('Automation & Time') }}
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'content' }" @click="activeTab = 'content'">
                    {{ $gettext('Content Hub') }}
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'pronunciation' }" @click="activeTab = 'pronunciation'">
                    {{ $gettext('Pronunciation') }} <span class="badge text-bg-secondary ms-1">{{ state.pronunciations.length }}</span>
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'history' }" @click="activeTab = 'history'">
                    {{ $gettext('History') }} <span class="badge text-bg-secondary ms-1">{{ state.history.length }}</span>
                </button>
                <button type="button" class="btn btn-sm ai-tab-btn" :class="{ 'is-active': activeTab === 'apis' }" @click="activeTab = 'apis'">
                    {{ $gettext('API services') }}
                </button>
            </div>
        </section>
        <div v-if="error" role="alert" class="alert alert-danger mb-0">{{ error }}</div>
        <div v-if="loading" class="text-center p-4" role="status">{{ $gettext('Loading...') }}</div>
        <template v-else-if="ready">
            <section v-if="activeTab === 'apis'" class="card">
                <div class="card-header"><h3 class="h6 mb-0">{{ $gettext('API services') }}</h3></div>
                <div class="card-body">
                    <p class="small text-body-secondary mt-0">{{ $gettext('API credentials are private to this station and are never displayed after saving.') }}</p>
                    <p v-if="!state.can_manage_keys" class="small text-body-secondary">{{ $gettext('Ask a system administrator to configure the voice services.') }}</p>
                    <div class="row g-3 mt-0">
                        <div v-for="provider in keyProviders" :key="provider.id" class="col-md-6 col-lg-3">
                            <div class="p-3 rounded-3 border h-100 ai-surface">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <strong>{{ provider.name }}</strong>
                                    <span class="badge" :class="state.configured[provider.id] ? 'text-bg-success' : 'text-bg-secondary'">{{ state.configured[provider.id] ? $gettext('Configured') : $gettext('Not configured') }}</span>
                                </div>
                                <template v-if="state.can_manage_keys">
                                    <label class="form-label small" :for="`key-${provider.id}`">{{ $gettext('New API key') }}</label>
                                    <input :id="`key-${provider.id}`" v-model="keys[provider.id]" type="password" class="form-control form-control-sm mb-2" autocomplete="new-password" maxlength="512" :disabled="busy">
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="button" class="btn btn-sm mcast-action-btn" :disabled="busy || !keys[provider.id].trim()" @click="saveKey(provider.id)">{{ $gettext('Save key') }}</button>
                                        <button v-if="state.configured[provider.id]" type="button" class="btn btn-sm mcast-action-btn" :disabled="busy" @click="removeKey(provider.id)">{{ $gettext('Remove key') }}</button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
            <div v-if="activeTab === 'announcers'" class="row g-3 align-items-start">
                <div class="col-lg-4">
                    <section class="card">
                        <div class="card-header"><h3 class="h6 mb-0">{{ $gettext('Station announcers') }} <span class="text-body-secondary">({{ state.announcers.length }})</span></h3></div>
                        <div class="card-body">
                            <p v-if="state.announcers.length === 0" class="text-body-secondary small mb-0">{{ $gettext('No announcers yet. Create your first voice profile.') }}</p>
                            <div class="d-flex flex-column gap-2">
                                <button v-for="announcer in state.announcers" :key="announcer.id" type="button" class="btn mcast-action-btn text-start justify-content-between" :class="{ 'is-active': draft.id === announcer.id }" :aria-pressed="draft.id === announcer.id" :disabled="busy" @click="editAnnouncer(announcer)">
                                    <span><strong class="d-block">{{ announcer.name }}</strong><span class="small text-body-secondary">{{ providerName(announcer.provider) }} · {{ announcer.language }}</span></span>
                                    <icon-ic-mic aria-hidden="true" />
                                </button>
                            </div>
                            <div class="mt-3 pt-3 border-top">
                                <button
                                    type="button"
                                    class="btn btn-outline-primary w-100 d-flex align-items-center justify-content-center gap-2"
                                    :disabled="busy || cloning"
                                    @click="cloneOpen = true"
                                >
                                    🎙️ {{ $gettext('Clonar nova voz (ElevenLabs)') }}
                                </button>
                            </div>
                        </div>
                    </section>
                </div>
                <div class="col-lg-8">
                    <section class="card">
                        <div class="card-header"><h3 class="h6 mb-0">{{ draft.id ? $gettext('Edit announcer') : $gettext('New announcer') }}</h3></div>
                        <form class="card-body" @submit.prevent="saveAnnouncer">
                            <fieldset :disabled="busy">
                                <div class="row g-3">
                                    <div class="col-md-6"><label for="announcer-name" class="form-label">{{ $gettext('Name') }}</label><input id="announcer-name" v-model="draft.name" class="form-control" maxlength="80" required></div>
                                    <div class="col-md-6"><label for="announcer-language" class="form-label">{{ $gettext('Voice language') }}</label><select id="announcer-language" v-model="draft.language" class="form-select"><option value="pt-BR">{{ $gettext('Portuguese (Brazil)') }}</option><option value="pt-PT">{{ $gettext('Portuguese (Portugal)') }}</option><option value="en-US">{{ $gettext('English (US)') }}</option><option value="es-ES">{{ $gettext('Spanish') }}</option></select></div>
                                    <div class="col-12">
                                        <label class="form-label">{{ $gettext('Foto de perfil do locutor (Chat ao Vivo)') }}</label>
                                        <div class="d-flex align-items-center gap-3 flex-wrap">
                                            <img
                                                v-if="draft.avatar_url"
                                                :src="draft.avatar_url"
                                                alt="Avatar"
                                                style="width:48px;height:48px;border-radius:50%;object-fit:cover;border:2px solid var(--bs-primary);"
                                            >
                                            <div v-else class="d-flex align-items-center justify-content-center rounded-circle border text-body-secondary fw-bold" style="width:48px;height:48px;">
                                                {{ (draft.name || 'IA').slice(0, 2).toUpperCase() }}
                                            </div>
                                            <label class="btn btn-sm btn-outline-primary mb-0">
                                                {{ avatarUploading ? $gettext('Enviando...') : $gettext('Enviar Foto') }}
                                                <input type="file" accept="image/*" class="d-none" :disabled="avatarUploading" @change="uploadAnnouncerAvatar">
                                            </label>
                                            <button v-if="draft.avatar_url" type="button" class="btn btn-sm btn-outline-danger" @click="draft.avatar_url = ''">
                                                {{ $gettext('Remover') }}
                                            </button>
                                        </div>
                                    </div>
                                    <div class="col-md-6"><label for="announcer-provider" class="form-label">{{ $gettext('Voice service') }}</label><select id="announcer-provider" v-model="draft.provider" class="form-select" @change="providerChanged"><option v-for="provider in providers" :key="provider.id" :value="provider.id">{{ provider.name }}</option></select></div>
                                    <div class="col-md-6"><label for="announcer-model" class="form-label">{{ $gettext('Voice model') }}</label><select id="announcer-model" v-model="draft.model" class="form-select" required><option v-for="model in modelOptions[draft.provider]" :key="model" :value="model">{{ model }}</option></select></div>
                                    <div class="col-12">
                                        <label for="announcer-voice" class="form-label">{{ $gettext('Voice name or ID') }}</label>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <div class="input-group flex-grow-1 ai-voice-input">
                                                <input id="announcer-voice" v-model="draft.voice" class="form-control" maxlength="120" required>
                                                <button v-if="draft.voice" type="button" class="btn btn-outline-secondary" :title="$gettext('Clear')" @click="draft.voice = ''">✕</button>
                                            </div>
                                            <button type="button" class="btn mcast-action-btn" :disabled="voicesLoading || busy" @click="loadVoices">{{ voicesLoading ? $gettext('Loading...') : $gettext('Load voices') }}</button>
                                        </div>
                                        <div v-if="voices.length > 0" class="mt-2 p-2 rounded-3 border ai-surface">
                                            <div class="d-flex align-items-center gap-2 mb-2">
                                                <input v-model="voiceSearch" type="search" class="form-control form-control-sm" :placeholder="$gettext('Filtrar vozes por nome ou estilo...')">
                                                <span class="small text-body-secondary text-nowrap">{{ filteredVoices.length }}/{{ voices.length }}</span>
                                            </div>
                                            <div class="d-flex flex-column gap-1 overflow-auto" style="max-height: 220px;">
                                                <button
                                                    v-for="voice in filteredVoices"
                                                    :key="voice.id"
                                                    type="button"
                                                    class="btn btn-sm text-start d-flex justify-content-between align-items-center gap-2 px-2 py-1 rounded-2 border"
                                                    :class="draft.voice === voice.id ? 'border-primary bg-primary bg-opacity-25 text-body' : 'border-transparent bg-transparent text-body'"
                                                    @click="draft.voice = voice.id"
                                                >
                                                    <span class="small fw-semibold text-truncate">{{ voice.name }}</span>
                                                    <span class="small font-monospace text-body-secondary flex-shrink-0">{{ voice.id }}</span>
                                                </button>
                                            </div>
                                        </div>
                                        <p v-if="draft.provider === 'elevenlabs'" class="small text-body-secondary mt-1 mb-0">{{ $gettext('Use a voice available in your ElevenLabs account. The sample text determines the spoken language.') }}</p>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="announcer-tone" class="form-label">{{ $gettext('Tom deste locutor') }}</label>
                                        <select id="announcer-tone" v-model="draft.tone_profile" class="form-select">
                                            <option value="">{{ $gettext('Usar padrão da rádio') }}</option>
                                            <option value="natural_fm">{{ $gettext('FM Natural (equilibrado)') }}</option>
                                            <option value="relaxed_upbeat">{{ $gettext('Descontraído / Animado') }}</option>
                                            <option value="personal_intimate">{{ $gettext('Pessoal / Intimista') }}</option>
                                            <option value="informal_friend">{{ $gettext('Informal / Amigo') }}</option>
                                            <option value="serious_sober">{{ $gettext('Sério / Sóbrio') }}</option>
                                            <option value="romantic_narrative">{{ $gettext('Romântico / Narrativo (Love Songs)') }}</option>
                                            <option value="charm_groove">{{ $gettext('Charme / Groove Black & Soul (Puro Charme)') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="announcer-spontaneity" class="form-label">{{ $gettext('Espontaneidade') }}</label>
                                        <select id="announcer-spontaneity" v-model="draft.spontaneity_level" class="form-select">
                                            <option value="">{{ $gettext('Usar padrão da rádio') }}</option>
                                            <option value="restrained">{{ $gettext('Contido (mais direto)') }}</option>
                                            <option value="balanced">{{ $gettext('Equilibrado') }}</option>
                                            <option value="spontaneous">{{ $gettext('Espontâneo (mais criativo)') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-12"><label for="announcer-style" class="form-label">{{ $gettext('Speaking style') }}</label><textarea id="announcer-style" v-model="draft.style" class="form-control" rows="2" maxlength="600" /><p class="small text-body-secondary mt-1 mb-0">{{ $gettext('Guides the script personality and, when supported, the voice delivery.') }}</p></div>
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border h-100" style="background: rgba(255,255,255,0.03); border-color: var(--mc-border) !important;">
                                            <label for="announcer-voice-gain" class="form-label small mb-2 d-flex justify-content-between align-items-center">
                                                <span class="fw-semibold">{{ $gettext('Ajuste de volume deste locutor') }}</span>
                                                <span class="badge rounded-pill px-2" style="background: rgba(249,115,22,0.18); color: var(--mc-primary, #f97316); font-size: 0.8rem;">
                                                    {{ (draft.voice_gain_db ?? 0) > 0 ? '+' : '' }}{{ Number(draft.voice_gain_db ?? 0).toFixed(1) }} dB
                                                </span>
                                            </label>
                                            <input
                                                id="announcer-voice-gain"
                                                v-model.number="draft.voice_gain_db"
                                                type="range"
                                                min="-12"
                                                max="12"
                                                step="0.5"
                                                class="ai-gain-slider w-100"
                                                :style="{ '--gain-pct': (((Number(draft.voice_gain_db ?? 0) + 12) / 24) * 100).toFixed(1) + '%' }"
                                            >
                                            <div class="d-flex justify-content-between small text-body-secondary mt-1">
                                                <span>-12 dB</span>
                                                <span>0 dB</span>
                                                <span>+12 dB</span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="p-3 rounded-3 border h-100" style="background: rgba(255,255,255,0.03); border-color: var(--mc-border) !important;">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                <div class="form-check form-switch mb-0">
                                                    <input id="announcer-reverb" v-model="draft.reverb_enabled" type="checkbox" class="form-check-input">
                                                    <label class="form-check-label small fw-semibold" for="announcer-reverb">{{ $gettext('Voice reverb (FM studio ambience)') }}</label>
                                                </div>
                                                <span v-if="draft.reverb_enabled" class="badge rounded-pill px-2" style="background: rgba(249,115,22,0.18); color: var(--mc-primary, #f97316); font-size: 0.8rem;">
                                                    {{ draft.reverb_intensity ?? 25 }}%
                                                </span>
                                            </div>
                                            <template v-if="draft.reverb_enabled">
                                                <input
                                                    v-model.number="draft.reverb_intensity"
                                                    type="range"
                                                    min="0"
                                                    max="100"
                                                    step="5"
                                                    class="ai-gain-slider w-100"
                                                    :style="{ '--gain-pct': Number(draft.reverb_intensity ?? 25) + '%' }"
                                                >
                                                <div class="d-flex justify-content-between small text-body-secondary mt-1">
                                                    <span>0%</span>
                                                    <span>50%</span>
                                                    <span>100%</span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                <div class="col-12">
                                    <p class="small text-body-secondary mb-0">
                                        {{ $gettext('Estilo editorial, duração, music bed e conteúdos bloqueados agora são configurados por programa na aba Programação.') }}
                                    </p>
                                </div>
                            </div>
                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    <button type="submit" class="btn mcast-action-btn"><icon-ic-save aria-hidden="true" /> {{ $gettext('Save announcer') }}</button>
                                    <button v-if="draft.id" type="button" class="btn mcast-action-btn" :disabled="draftLinks.length > 0" @click="deleteAnnouncer"><icon-ic-delete aria-hidden="true" /> {{ $gettext('Delete announcer') }}</button>
                                </div>
                                <p v-if="draft.id && draftLinks.length > 0" class="small text-body-secondary mt-2 mb-0">
                                    {{ $gettext('Replace this announcer in its linked schedules or programs before deleting:') }} {{ draftLinks.join(', ') }}
                                </p>
                            </fieldset>
                        </form>
                        <div class="card-body border-top">
                            <h3 class="h6">{{ $gettext('Voice sample') }}</h3>
                            <label for="announcer-sample" class="form-label small">{{ $gettext('Write the sample in the language you want to hear.') }}</label>
                            <textarea id="announcer-sample" v-model="sampleText" class="form-control mb-2" rows="3" maxlength="600" :disabled="busy" />
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><button type="button" class="btn mcast-action-btn" :disabled="busy || !draft.id || dirty || !sampleText.trim() || !state.configured[draft.provider]" @click="generateSample"><icon-ic-play aria-hidden="true" /> {{ generating ? $gettext('Generating sample...') : $gettext('Generate and listen') }}</button><span class="small text-body-secondary">{{ sampleText.length }}/600</span></div>
                            <p v-if="!draft.id || dirty" class="small text-body-secondary mt-2 mb-0">{{ $gettext('Save the announcer before generating a sample.') }}</p>
                            <p v-else-if="!state.configured[draft.provider]" class="small text-body-secondary mt-2 mb-0">{{ $gettext('Configure this voice service before generating a sample.') }}</p>
                            <p class="small text-body-secondary mt-2">{{ $gettext('Each generation uses your provider account and may incur charges. This is an AI-generated voice.') }}</p>
                            <audio v-if="sampleUrl" :key="sampleUrl" ref="player" class="w-100" controls preload="none" :src="sampleUrl" @error="audioError" />
                        </div>
                    </section>
                </div>
            </div>
            <ai-announcers-schedule
                v-if="activeTab === 'schedule'"
                :api-url="api"
                :announcers="state.announcers"
                :schedules="state.schedules"
                :programs="state.programs"
                :program-assignments="state.program_assignments"
                :program-settings="state.program_settings"
                :timezone="state.timezone"
                :busy="busy"
                @updated="state = $event"
                @error="error = $event"
            />
            <ai-announcers-content-hub
                v-if="activeTab === 'content'"
                :api-url="api"
                :content-modules="state.content_modules"
                :content-sources="state.content_sources"
                :editorial-items="state.editorial_items"
                @updated="state = $event"
            />

            <ai-announcers-pronunciation
                v-if="activeTab === 'pronunciation'"
                :api-url="api"
                :announcers="state.announcers"
                :pronunciations="state.pronunciations"
                :busy="busy"
                @updated="state = $event"
            />
            <ai-announcers-automation
                v-if="activeTab === 'automation' || activeTab === 'history'"
                :api-url="api"
                :automation="state.automation"
                :history="state.history"
                :programs="state.programs"
                :busy="busy"
                :section="activeTab === 'history' ? 'history' : 'automation'"
                @updated="state = $event"
                @error="error = $event"
            />
        </template>

        <div
            v-if="cloneOpen"
            class="position-fixed top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center p-3"
            style="background: rgba(0, 0, 0, 0.72); z-index: 1080;"
            @click.self="cloneOpen = false"
        >
            <div class="card shadow-lg w-100" style="max-width: 640px;">
                <div class="card-header d-flex justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <strong class="h6 mb-0">🎙️ {{ $gettext('Clonar nova voz na ElevenLabs') }}</strong>
                        <span class="badge text-bg-warning text-dark">{{ $gettext('Requer plano pago ElevenLabs') }}</span>
                    </div>
                    <button type="button" class="btn-close" aria-label="Close" @click="cloneOpen = false" />
                </div>
                <div class="card-body">
                    <p class="small text-body-secondary mb-3">
                        {{ $gettext('Grave 1 a 2 minutos de fala limpa (sem música de fundo) pelo microfone ou envie arquivos gravados (.mp3, .wav, .m4a). Necessita conta paga ElevenLabs (Starter ou superior).') }}
                    </p>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <input v-model="cloneName" type="text" class="form-control form-control-sm" maxlength="80" :placeholder="$gettext('Nome da voz clonada (ex.: Voz Ricardo)')">
                        </div>
                        <div class="col-md-6">
                            <input v-model="cloneDesc" type="text" class="form-control form-control-sm" maxlength="300" :placeholder="$gettext('Descrição opcional (ex.: Locutor FM animado)')">
                        </div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                        <button
                            v-if="!recording"
                            type="button"
                            class="btn btn-sm btn-danger"
                            :disabled="cloning"
                            @click="startRecording"
                        >
                            🔴 {{ $gettext('Gravar ao vivo (microfone)') }}
                        </button>
                        <button
                            v-else
                            type="button"
                            class="btn btn-sm btn-warning text-dark fw-semibold"
                            @click="stopRecording"
                        >
                            ⏹️ {{ $gettext('Parar gravação') }} ({{ formatRecTime(recordSeconds) }})
                        </button>
                        <label class="btn btn-sm btn-outline-secondary mb-0">
                            📁 {{ $gettext('Enviar arquivos gravados') }}
                            <input type="file" accept="audio/*" multiple class="d-none" @change="onCloneFilesSelected">
                        </label>
                        <label class="form-check-label small ms-auto">
                            <input v-model="cloneRemoveNoise" type="checkbox" class="form-check-input me-1">
                            {{ $gettext('Remover ruído de fundo') }}
                        </label>
                    </div>
                    <div v-if="cloneFiles.length > 0" class="d-flex flex-column gap-1 mb-3 overflow-auto" style="max-height: 180px;">
                        <div
                            v-for="(cf, idx) in cloneFiles"
                            :key="cf.id"
                            class="p-1 px-2 rounded border d-flex flex-wrap align-items-center justify-content-between gap-2 small"
                            style="background: rgba(255,255,255,0.03);"
                        >
                            <span class="text-truncate">{{ cf.file.name }} ({{ (cf.file.size / 1024).toFixed(0) }} KB)</span>
                            <div class="d-flex align-items-center gap-2">
                                <audio :src="cf.previewUrl" controls style="height: 28px; max-width: 210px;" />
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="removeCloneFile(idx)">✕</button>
                            </div>
                        </div>
                    </div>
                    <div class="form-check mb-3">
                        <input id="clone-consent" v-model="cloneConsent" type="checkbox" class="form-check-input">
                        <label for="clone-consent" class="form-check-label small text-body-secondary">
                            {{ $gettext('Confirmo que tenho autorização do dono desta voz para cloná-la e usá-la nesta rádio.') }}
                        </label>
                    </div>
                    <div v-if="cloneError" class="alert alert-danger py-2 px-3 small mb-3">{{ cloneError }}</div>
                    <div v-if="cloneSuccess" class="alert alert-success py-2 px-3 small mb-3">{{ cloneSuccess }}</div>
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="cloneOpen = false">{{ $gettext('Fechar') }}</button>
                        <button
                            type="button"
                            class="btn btn-sm btn-primary fw-semibold"
                            :disabled="cloning || recording || !cloneConsent || !cloneName.trim() || cloneFiles.length === 0"
                            @click="submitCloneVoice"
                        >
                            {{ cloning ? $gettext('Clonando voz na ElevenLabs...') : $gettext('Criar voz clonada') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <media-browser-modal
        ref="$bedBrowser"
        :mode="bedBrowserMode"
        :confirm-label="$gettext('OK')"
        @select="onBedSelect"
    />
</template>

<script setup lang="ts">
import {
    computed,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
    useTemplateRef,
} from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import AiAnnouncersAutomation, {
    type AutomationSettings,
    type HistoryEntry,
} from "~/components/Stations/AiAnnouncersAutomation.vue";
import AiAnnouncersContentHub from "~/components/Stations/AiAnnouncersContentHub.vue";
import AiAnnouncersPronunciation, {
    type PronunciationRule,
} from "~/components/Stations/AiAnnouncersPronunciation.vue";
import AiAnnouncersSchedule, {
    type ScheduleSlot,
    type StationProgram,
} from "~/components/Stations/AiAnnouncersSchedule.vue";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";
import IconIcAdd from "~icons/ic/baseline-add";
import IconIcDelete from "~icons/ic/baseline-delete";
import IconIcMic from "~icons/ic/baseline-mic";
import IconIcPlay from "~icons/ic/baseline-play-arrow";
import IconIcSave from "~icons/ic/baseline-save";

type Provider = "elevenlabs" | "google" | "openai";
type KeyProvider = Provider | "deepseek";
type Announcer = {
    id: string;
    name: string;
    provider: Provider;
    model: string;
    voice: string;
    language: string;
    style: string;
    tone_profile?: string;
    avatar_url?: string;
    spontaneity_level?: string;
    voice_gain_db?: number;
    reverb_enabled?: boolean;
    reverb_intensity?: number;
    has_sample?: boolean;
    editorial_themes?: string;
    speech_length_mode?: string;
    speech_mix_weights: { short: number; medium: number; long: number };
    music_bed: {
        enabled: boolean;
        source_path: string;
        apply_to: string;
        bed_volume_pct: number;
        lead_in_seconds: number;
        tail_out_seconds: number;
    };
    blocked_modules: string[];
};
type State = {
    announcers: Announcer[];
    configured: Record<KeyProvider, boolean>;
    can_manage_keys: boolean;
    timezone: string;
    schedules: ScheduleSlot[];
    programs: StationProgram[];
    program_assignments: Record<string, string>;
    program_settings: Record<string, any>;
    pronunciations: PronunciationRule[];
    content_modules: Record<string, any>;
    content_sources: Record<string, any>;
    editorial_items: Array<Record<string, any>>;
    automation: AutomationSettings;
    history: HistoryEntry[];
};
const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess } = useNotify();
const { getStationApiUrl } = useApiRouter();
const api = getStationApiUrl("/ai-announcers");
const providers: { id: Provider; name: string }[] = [
    { id: "elevenlabs", name: "ElevenLabs" },
    { id: "google", name: "Google / Gemini" },
    { id: "openai", name: "OpenAI" },
];
const keyProviders: { id: KeyProvider; name: string }[] = [
    ...providers,
    { id: "deepseek", name: "DeepSeek (Texto)" },
];
const modelOptions: Record<Provider, string[]> = {
    elevenlabs: ["eleven_multilingual_v2", "eleven_flash_v2_5", "eleven_v3"],
    google: ["gemini-3.1-flash-tts-preview", "gemini-3.8-flash-tts"],
    openai: ["gpt-4o-mini-tts", "tts-1", "tts-1-hd"],
};
const state = ref<State>({
    announcers: [],
    configured: {
        elevenlabs: false,
        google: false,
        openai: false,
        deepseek: false,
    },
    can_manage_keys: false,
    timezone: "UTC",
    schedules: [],
    programs: [],
    program_assignments: {},
    program_settings: {},
    pronunciations: [],
    content_modules: {},
    content_sources: {},
    editorial_items: [],
    automation: {
        enabled: false,
        radio_name: "",
        guidelines: "",
        target_seconds: 12,
        frequency_mode: "songs",
        frequency_value: 4,
        daily_limit: 50,
        time_signal: {
            enabled: false,
            media_path: "",
            days: [1, 2, 3, 4, 5, 6, 7],
            start_time: "00:00",
            end_time: "23:59",
            volume_db: 0,
        },
    },
    history: [],
});
const keys = reactive<Record<KeyProvider, string>>({
    elevenlabs: "",
    google: "",
    openai: "",
    deepseek: "",
});
const emptyDraft = (): Announcer => ({
    id: "",
    name: "",
    provider: "elevenlabs",
    model: "eleven_multilingual_v2",
    voice: "",
    language: "pt-BR",
    style: "",
    tone_profile: "",
    avatar_url: "",
    spontaneity_level: "",
    voice_gain_db: 0,
    reverb_enabled: true,
    reverb_intensity: 25,
    editorial_themes: "",
    speech_length_mode: "auto",
    speech_mix_weights: { short: 60, medium: 30, long: 10 },
    music_bed: {
        enabled: false,
        source_path: "",
        apply_to: "long_only",
        bed_volume_pct: 25,
        lead_in_seconds: 1.5,
        tail_out_seconds: 2.5,
    },
    blocked_modules: [],
});
const ROMANTIC_LOCKED_MODULES = ["news", "sports", "music_facts"] as const;
const BLOCKABLE_MODULE_OPTIONS = [
    { key: "news", label: "Notícias" },
    { key: "sports", label: "Esportes" },
    { key: "music_facts", label: "Curiosidades musicais/álbum" },
    { key: "weather", label: "Clima" },
    { key: "cultural_trivia", label: "Curiosidades culturais" },
    { key: "events", label: "Eventos" },
    { key: "station_campaigns", label: "Campanhas" },
    { key: "traffic", label: "Trânsito" },
] as const;
const draft = reactive<Announcer>(emptyDraft());
const bedBrowserMode = ref<"file" | "folder">("file");
const $bedBrowser = useTemplateRef<{ open: (path?: string | null) => void }>(
    "$bedBrowser",
);
const openBedBrowser = (mode: "file" | "folder") => {
    bedBrowserMode.value = mode;
    $bedBrowser.value?.open(draft.music_bed.source_path || null);
};
const onBedSelect = (path: string) => {
    draft.music_bed.source_path = path;
};
const mixWeightsSum = computed(
    () =>
        Number(draft.speech_mix_weights?.short ?? 0) +
        Number(draft.speech_mix_weights?.medium ?? 0) +
        Number(draft.speech_mix_weights?.long ?? 0),
);
const isModuleLocked = (key: string): boolean =>
    draft.tone_profile === "romantic_narrative" &&
    (ROMANTIC_LOCKED_MODULES as readonly string[]).includes(key);
const isModuleBlocked = (key: string): boolean =>
    isModuleLocked(key) || (draft.blocked_modules || []).includes(key);
const toggleBlockedModule = (key: string) => {
    if (isModuleLocked(key)) return;
    const list = Array.isArray(draft.blocked_modules)
        ? [...draft.blocked_modules]
        : [];
    const idx = list.indexOf(key);
    if (idx >= 0) list.splice(idx, 1);
    else list.push(key);
    draft.blocked_modules = list;
};
const applyRomanticPreset = () => {
    draft.tone_profile = "romantic_narrative";
    draft.speech_length_mode = "mix";
    draft.speech_mix_weights = { short: 20, medium: 40, long: 40 };
    draft.editorial_themes = "amor, saudade, memórias, noite, cumplicidade";
    draft.blocked_modules = [
        "news",
        "sports",
        "music_facts",
        "cultural_trivia",
        "station_campaigns",
    ];
    draft.music_bed = {
        ...draft.music_bed,
        enabled: false,
        apply_to: "long_only",
    };
};
const baseline = ref("");
const loading = ref(true);
const ready = ref(false);
const saving = ref(false);
const generating = ref(false);
const voicesLoading = ref(false);
const error = ref("");
const voices = ref<{ id: string; name: string }[]>([]);
const voiceSearch = ref("");
const filteredVoices = computed(() => {
    const q = voiceSearch.value.trim().toLowerCase();
    if (!q) return voices.value;
    return voices.value.filter(
        (v) =>
            v.name.toLowerCase().includes(q) || v.id.toLowerCase().includes(q),
    );
});

const cloneOpen = ref(false);
const cloneName = ref("");
const cloneDesc = ref("");
const cloneRemoveNoise = ref(true);
const cloneConsent = ref(false);
const cloneFiles = ref<{ id: string; file: File; previewUrl: string }[]>([]);
const cloning = ref(false);
const cloneError = ref("");
const cloneSuccess = ref("");
const recording = ref(false);
const recordSeconds = ref(0);
let mediaRecorder: MediaRecorder | null = null;
let recordStream: MediaStream | null = null;
let recordChunks: Blob[] = [];
let recordTimer: number | null = null;

const formatRecTime = (secs: number): string => {
    const m = Math.floor(secs / 60);
    const s = secs % 60;
    return `${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`;
};

const startRecording = async () => {
    cloneError.value = "";
    cloneSuccess.value = "";
    if (
        !navigator.mediaDevices?.getUserMedia ||
        typeof MediaRecorder === "undefined"
    ) {
        cloneError.value = $gettext(
            "Seu navegador não suporta gravação de microfone aqui (use HTTPS ou envie um arquivo gravado).",
        );
        return;
    }
    try {
        recordStream = await navigator.mediaDevices.getUserMedia({
            audio: true,
        });
        recordChunks = [];
        mediaRecorder = new MediaRecorder(recordStream);
        mediaRecorder.ondataavailable = (ev) => {
            if (ev.data && ev.data.size > 0) recordChunks.push(ev.data);
        };
        mediaRecorder.onstop = () => {
            const mime = mediaRecorder?.mimeType || "audio/webm";
            const ext = mime.includes("ogg")
                ? "ogg"
                : mime.includes("mp4")
                  ? "m4a"
                  : "webm";
            const blob = new Blob(recordChunks, { type: mime });
            const file = new File([blob], `gravacao-${Date.now()}.${ext}`, {
                type: mime,
            });
            cloneFiles.value.push({
                id: `${Date.now()}-${Math.random()}`,
                file,
                previewUrl: URL.createObjectURL(blob),
            });
            recordStream?.getTracks().forEach((t) => t.stop());
            recordStream = null;
        };
        mediaRecorder.start();
        recording.value = true;
        recordSeconds.value = 0;
        recordTimer = window.setInterval(() => {
            recordSeconds.value++;
        }, 1000);
    } catch {
        cloneError.value = $gettext(
            "Não foi possível acessar o microfone. Verifique a permissão no navegador.",
        );
    }
};

const stopRecording = () => {
    if (recordTimer !== null) {
        window.clearInterval(recordTimer);
        recordTimer = null;
    }
    recording.value = false;
    if (mediaRecorder && mediaRecorder.state !== "inactive") {
        mediaRecorder.stop();
    }
};

const onCloneFilesSelected = (ev: Event) => {
    const input = ev.target as HTMLInputElement;
    const list = input.files;
    if (!list) return;
    for (const file of Array.from(list)) {
        if (cloneFiles.value.length >= 10) break;
        cloneFiles.value.push({
            id: `${Date.now()}-${Math.random()}`,
            file,
            previewUrl: URL.createObjectURL(file),
        });
    }
    input.value = "";
};

const removeCloneFile = (idx: number) => {
    const item = cloneFiles.value[idx];
    if (item) URL.revokeObjectURL(item.previewUrl);
    cloneFiles.value.splice(idx, 1);
};

const submitCloneVoice = async () => {
    if (
        cloning.value ||
        !cloneName.value.trim() ||
        cloneFiles.value.length === 0 ||
        !cloneConsent.value
    )
        return;
    cloning.value = true;
    cloneError.value = "";
    cloneSuccess.value = "";
    try {
        const fd = new FormData();
        fd.append("name", cloneName.value.trim());
        if (cloneDesc.value.trim())
            fd.append("description", cloneDesc.value.trim());
        fd.append(
            "remove_background_noise",
            cloneRemoveNoise.value ? "1" : "0",
        );
        for (const cf of cloneFiles.value) {
            fd.append("files[]", cf.file, cf.file.name);
        }
        const { data } = await axios.post<{ voice_id: string; name: string }>(
            `${api.value}/clone-voice`,
            fd,
            {
                headers: { "Content-Type": "multipart/form-data" },
                signal: abort.signal,
            },
        );
        draft.voice = data.voice_id;
        if (!draft.name.trim()) draft.name = data.name;
        cloneSuccess.value =
            $gettext(
                "Voz clonada criada com sucesso! ID preenchido automaticamente: ",
            ) + data.voice_id;
        cloneFiles.value.forEach((cf) => URL.revokeObjectURL(cf.previewUrl));
        cloneFiles.value = [];
        cloneName.value = "";
        cloneDesc.value = "";
        cloneConsent.value = false;
    } catch (cause: any) {
        const msg =
            cause?.response?.data?.message ||
            cause?.message ||
            $gettext(
                "Falha ao clonar voz. Verifique se sua conta ElevenLabs é paga (Starter ou superior).",
            );
        cloneError.value = msg;
    } finally {
        cloning.value = false;
    }
};
const sampleText = ref("");
const sampleUrl = ref("");
const player = ref<HTMLAudioElement | null>(null);
const activeTab = ref<
    | "announcers"
    | "schedule"
    | "automation"
    | "content"
    | "pronunciation"
    | "history"
    | "apis"
>("announcers");
const busy = computed(() => saving.value || generating.value || loading.value);
const dirty = computed(() => JSON.stringify(draft) !== baseline.value);
const activeScheduleCount = computed(
    () => state.value.schedules.filter((s) => s.is_enabled).length,
);
const draftLinks = computed(() => {
    if (!draft.id) return [];
    const links: string[] = [];
    for (const s of state.value.schedules) {
        if (s.announcer_id === draft.id)
            links.push(`${s.start_time}–${s.end_time}`);
    }
    for (const [pid, aid] of Object.entries(state.value.program_assignments)) {
        if (aid === draft.id) {
            const prog = state.value.programs.find((p) => String(p.id) === pid);
            links.push(prog ? prog.name : `#${pid}`);
        }
    }
    return links;
});
const abort = new AbortController();
const providerName = (provider: Provider) =>
    providers.find((item) => item.id === provider)?.name ?? provider;
const stopAudio = () => {
    player.value?.pause();
    sampleUrl.value = "";
};
const showError = (cause: unknown) => {
    const message = (cause as { response?: { data?: { message?: string } } })
        ?.response?.data?.message;
    error.value =
        typeof message === "string"
            ? $gettext(message)
            : $gettext("Could not complete the AI announcer request.");
};
const audioError = () => {
    error.value = $gettext(
        "Could not load the voice sample. Try generating it again.",
    );
};
const editAnnouncer = (announcer: Announcer, force = false) => {
    if (
        !force &&
        dirty.value &&
        !window.confirm($gettext("Discard unsaved announcer changes?"))
    )
        return;
    stopAudio();
    Object.assign(draft, emptyDraft(), announcer);
    baseline.value = JSON.stringify(draft);
    voices.value = [];
    if (announcer.has_sample)
        sampleUrl.value = `${api.value}/${announcer.id}/sample?t=${Date.now()}`;
};
const newAnnouncer = () => {
    if (busy.value) return;
    if (
        dirty.value &&
        !window.confirm($gettext("Discard unsaved announcer changes?"))
    )
        return;
    stopAudio();
    delete draft.has_sample;
    Object.assign(draft, emptyDraft());
    baseline.value = JSON.stringify(draft);
    voices.value = [];
    error.value = "";
};
const providerChanged = () => {
    draft.model = modelOptions[draft.provider][0] ?? "";
    draft.voice =
        draft.provider === "google"
            ? "Sulafat"
            : draft.provider === "openai"
              ? "coral"
              : "";
    draft.style = "";
    voices.value = [];
};
const request = async (work: () => Promise<void>) => {
    if (busy.value) return;
    saving.value = true;
    error.value = "";
    try {
        await work();
    } catch (cause) {
        showError(cause);
    } finally {
        saving.value = false;
    }
};
const saveKey = (provider: KeyProvider) =>
    request(async () => {
        const { data } = await axios.put<State>(
            `${api.value}/keys`,
            { provider, key: keys[provider] },
            { signal: abort.signal },
        );
        state.value = data;
        keys[provider] = "";
        notifySuccess($gettext("API key saved."));
    });
const removeKey = (provider: KeyProvider) => {
    if (
        !window.confirm(
            $gettext("Remove this station's API key for this voice service?"),
        )
    )
        return;
    return request(async () => {
        const { data } = await axios.put<State>(
            `${api.value}/keys`,
            { provider, key: "", remove: true },
            { signal: abort.signal },
        );
        state.value = data;
        keys[provider] = "";
    });
};
const avatarUploading = ref(false);
const uploadAnnouncerAvatar = async (e: Event) => {
    const input = e.target as HTMLInputElement;
    const file = input?.files?.[0];
    if (!file) return;
    avatarUploading.value = true;
    try {
        const fd = new FormData();
        fd.append("file", file);
        fd.append("folder", "announcers");
        const mediaApi = api.value.replace(/\/ai-announcers\/?$/, "/website/media");
        const { data } = await axios.post<{ path?: string; url?: string }>(mediaApi, fd);
        const raw = data?.url || data?.path || "";
        if (raw) {
            const stationIdMatch = api.value.match(/\/station\/([^/]+)\//);
            const stKey = stationIdMatch ? stationIdMatch[1] : "1";
            draft.avatar_url = /^https?:\/\//i.test(raw)
                ? raw
                : `${window.location.origin}/public/${stKey}/site/${raw.replace(/^\/+/, "")}`;
        }
    } catch (cause) {
        showError(cause);
    } finally {
        avatarUploading.value = false;
        if (input) input.value = "";
    }
};
const saveAnnouncer = () =>
    request(async () => {
        const oldIds = state.value.announcers.map((item) => item.id);
        const { data } = draft.id
            ? await axios.put<State>(
                  `${api.value}/${draft.id}`,
                  { ...draft },
                  { signal: abort.signal },
              )
            : await axios.post<State>(
                  api.value,
                  { ...draft },
                  { signal: abort.signal },
              );
        state.value = data;
        const saved = data.announcers.find((item) =>
            draft.id ? item.id === draft.id : !oldIds.includes(item.id),
        );
        if (saved) editAnnouncer(saved, true);
        notifySuccess($gettext("Announcer saved."));
    });
const deleteAnnouncer = () => {
    if (!window.confirm($gettext("Delete this announcer and its sample?")))
        return;
    return request(async () => {
        const { data } = await axios.delete<State>(`${api.value}/${draft.id}`, {
            signal: abort.signal,
        });
        state.value = data;
        stopAudio();
        delete draft.has_sample;
        Object.assign(draft, emptyDraft());
        baseline.value = JSON.stringify(draft);
    });
};
let catalogVersion = 0;
const loadVoices = async () => {
    const version = ++catalogVersion;
    const provider = draft.provider;
    voicesLoading.value = true;
    error.value = "";
    try {
        const { data } = await axios.get<{
            voices: { id: string; name: string }[];
        }>(`${api.value}/catalog`, {
            params: { provider },
            signal: abort.signal,
        });
        if (version === catalogVersion && provider === draft.provider)
            voices.value = data.voices;
    } catch (cause) {
        if (provider === draft.provider) showError(cause);
    } finally {
        if (version === catalogVersion) voicesLoading.value = false;
    }
};
const generateSample = async () => {
    if (busy.value || dirty.value || !draft.id) return;
    generating.value = true;
    error.value = "";
    stopAudio();
    try {
        await axios.post(
            `${api.value}/${draft.id}/generate`,
            { text: sampleText.value },
            { signal: abort.signal, timeout: 70000 },
        );
        const profile = state.value.announcers.find(
            (item) => item.id === draft.id,
        );
        if (profile) profile.has_sample = true;
        draft.has_sample = true;
        baseline.value = JSON.stringify(draft);
        sampleUrl.value = `${api.value}/${draft.id}/sample?t=${Date.now()}`;
        notifySuccess($gettext("Sample ready. Press play to listen."));
    } catch (cause) {
        showError(cause);
    } finally {
        generating.value = false;
    }
};
onMounted(async () => {
    try {
        const { data } = await axios.get<State>(api.value, {
            signal: abort.signal,
        });
        state.value = data;
        ready.value = true;
        baseline.value = JSON.stringify(draft);
    } catch (cause) {
        showError(cause);
    } finally {
        loading.value = false;
    }
});
onBeforeUnmount(() => {
    abort.abort();
    stopAudio();
    for (const provider of providers) keys[provider.id] = "";
});
</script>

<style scoped>
.ai-announcers .card { color: var(--mc-text); background: var(--mc-surface); border-color: var(--mc-border); }
.ai-surface { background: var(--mc-surface-2); border-color: var(--mc-border) !important; }
.ai-voice-input { flex-basis: 12rem; width: auto; min-width: 0; }
.ai-announcers fieldset { min-width: 0; }
.ai-tabs { background: var(--mc-surface-2); border-color: var(--mc-border) !important; }
.ai-tab-btn { color: var(--mc-text-muted, var(--bs-secondary-color)); border: 1px solid transparent; border-radius: 8px; font-weight: 600; }
.ai-tab-btn:hover { color: var(--mc-text); background: var(--mc-surface); }
.ai-tab-btn.is-active { color: var(--mc-primary, #f97316); background: var(--mc-surface); border-color: var(--mc-primary, #f97316); }
.ai-gain-slider {
    -webkit-appearance: none;
    appearance: none;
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
