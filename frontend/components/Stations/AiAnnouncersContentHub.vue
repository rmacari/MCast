<template>
    <div class="d-flex flex-column gap-4">
        <!-- 1. 11 Content Modules -->
        <section class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="h6 mb-0">{{ $gettext('Content modules') }}</h3>
                <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="saveModules">
                    {{ $gettext('Save modules') }}
                </button>
            </div>
            <div class="card-body table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr class="small text-body-secondary">
                            <th>{{ $gettext('Module') }}</th>
                            <th>{{ $gettext('Active') }}</th>
                            <th>{{ $gettext('Hours') }}</th>
                            <th>{{ $gettext('Freq (min)') }}</th>
                            <th>{{ $gettext('Min gap') }}</th>
                            <th>{{ $gettext('Max (s)') }}</th>
                            <th>{{ $gettext('Priority') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="m in moduleList" :key="m.key" class="small">
                            <td class="fw-medium">{{ m.label }}</td>
                            <td>
                                <input v-model="localModules[m.key].enabled" type="checkbox" class="form-check-input">
                            </td>
                            <td class="text-nowrap">
                                <div class="d-flex gap-1 align-items-center">
                                    <input v-model="localModules[m.key].start_time" type="time" class="form-control form-control-sm" style="width: 95px;">
                                    <span>-</span>
                                    <input v-model="localModules[m.key].end_time" type="time" class="form-control form-control-sm" style="width: 95px;">
                                </div>
                            </td>
                            <td><input v-model.number="localModules[m.key].frequency_minutes" type="number" min="1" max="1440" class="form-control form-control-sm" style="width: 72px;"></td>
                            <td><input v-model.number="localModules[m.key].min_interval_minutes" type="number" min="1" max="720" class="form-control form-control-sm" style="width: 72px;"></td>
                            <td><input v-model.number="localModules[m.key].max_duration_seconds" type="number" min="5" max="60" class="form-control form-control-sm" style="width: 68px;"></td>
                            <td><input v-model.number="localModules[m.key].priority" type="number" min="1" max="10" class="form-control form-control-sm" style="width: 62px;"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- 2. Sources & Terms (Music Facts, News, Weather, Sports, Traffic) -->
        <section class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="h6 mb-0">{{ $gettext('Data sources & terms') }}</h3>
                <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="saveSources">
                    {{ $gettext('Save sources') }}
                </button>
            </div>
            <div class="card-body d-flex flex-column gap-3 small">
                <div class="p-3 rounded border">
                    <strong class="d-block mb-2">{{ $gettext('Music facts') }}</strong>
                    <div class="d-flex flex-wrap gap-3">
                        <label class="form-check-label"><input v-model="localSources.music_facts.editorial_enabled" type="checkbox" class="form-check-input me-1"> Editorial MCast</label>
                        <label class="form-check-label"><input v-model="localSources.music_facts.wikidata_enabled" type="checkbox" class="form-check-input me-1"> Wikidata (CC0)</label>
                        <label class="form-check-label"><input v-model="localSources.music_facts.musicbrainz_enabled" type="checkbox" class="form-check-input me-1"> MusicBrainz (1 req/s — {{ $gettext('check commercial API terms') }})</label>
                    </div>
                    <div v-if="localModules.music_facts" class="mt-3 pt-3 border-top">
                        <div class="fw-semibold mb-1">{{ $gettext('O que evitar nos fatos musicais') }}</div>
                        <div class="d-flex flex-wrap gap-3">
                            <label class="form-check-label"><input v-model="localModules.music_facts.ignore_album" type="checkbox" class="form-check-input me-1"> {{ $gettext('Álbum') }}</label>
                            <label class="form-check-label"><input v-model="localModules.music_facts.ignore_release_year" type="checkbox" class="form-check-input me-1"> {{ $gettext('Ano de lançamento') }}</label>
                            <label class="form-check-label"><input v-model="localModules.music_facts.ignore_label" type="checkbox" class="form-check-input me-1"> {{ $gettext('Gravadora') }}</label>
                            <label class="form-check-label"><input v-model="localModules.music_facts.ignore_producer" type="checkbox" class="form-check-input me-1"> {{ $gettext('Produtor') }}</label>
                            <label class="form-check-label"><input v-model="localModules.music_facts.ignore_chart_position" type="checkbox" class="form-check-input me-1"> {{ $gettext('Posição em parada') }}</label>
                        </div>
                        <div class="small text-body-secondary mt-1">
                            {{ $gettext('Os tipos marcados não entram no fato e o prompt proíbe citá-los neste break. Tudo desmarcado = comportamento atual.') }}
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary mt-2" :disabled="saving" @click="saveModules">
                            {{ $gettext('Salvar opções dos fatos') }}
                        </button>
                    </div>
                </div>

                <div v-if="localSources.cultural_trivia" class="p-3 rounded border">
                    <strong class="d-block mb-2">{{ $gettext('Cultural trivia') }}</strong>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <label>{{ $gettext('Filtro de efemérides') }}:
                            <select v-model="localSources.cultural_trivia.mode" class="form-select form-select-sm d-inline-block w-auto ms-1">
                                <option value="events_only">{{ $gettext('Apenas eventos culturais marcantes (sem nascimentos aleatórios)') }}</option>
                                <option value="music_pop_only">{{ $gettext('Somente música, cinema e cultura pop') }}</option>
                                <option value="all">{{ $gettext('Todos (eventos e nascimentos)') }}</option>
                            </select>
                        </label>
                    </div>
                </div>

                <div class="p-3 rounded border">
                    <strong class="d-block mb-2">{{ $gettext('News sources & moderation') }}</strong>
                    <div class="mb-2 d-flex flex-wrap gap-3 align-items-center">
                        <label>{{ $gettext('Scope') }}:
                            <select v-model="localSources.news.scope" class="form-select form-select-sm d-inline-block w-auto ms-1">
                                <option value="national">{{ $gettext('National') }}</option>
                                <option value="international">{{ $gettext('International') }}</option>
                                <option value="both">{{ $gettext('Both') }}</option>
                            </select>
                        </label>
                        <label>{{ $gettext('Não repetir notícia por (horas)') }}:
                            <input
                                v-model.number="localSources.news.no_repeat_hours"
                                type="number"
                                min="1"
                                max="168"
                                placeholder="24"
                                class="form-control form-control-sm d-inline-block ms-1"
                                style="width: 78px;"
                            >
                        </label>
                        <label class="form-check-label">
                            <input v-model="localSources.news.topic_dedupe_enabled" type="checkbox" class="form-check-input me-1">
                            {{ $gettext('Evitar repetição por tema (manchetes parecidas)') }}
                        </label>
                        <span class="text-body-secondary">{{ $gettext('Sensitive topics (politics, health, crime, tragedies) always require human approval.') }}</span>
                    </div>
                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex flex-column gap-1">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <label class="mb-0">
                                    <input
                                        type="checkbox"
                                        class="form-check-input me-1"
                                        :checked="Boolean(localSources.news.sources.station_blog?.enabled)"
                                        @change="(e: any) => { if (!localSources.news.sources.station_blog) localSources.news.sources.station_blog = { enabled: false, max_days: 7, cite_and_invite_site: true }; localSources.news.sources.station_blog.enabled = e.target.checked; }"
                                    >
                                    <strong>{{ $gettext('Station Blog') }}</strong> ({{ $gettext('articles published on the website') }})
                                </label>
                                <label class="d-inline-flex align-items-center gap-1 mb-0 small text-body-secondary">
                                    {{ $gettext('Max age:') }}
                                    <input
                                        type="number"
                                        min="1"
                                        max="365"
                                        class="form-control form-control-sm d-inline-block"
                                        style="width:72px"
                                        :value="localSources.news.sources.station_blog?.max_days ?? 7"
                                        :disabled="!localSources.news.sources.station_blog?.enabled"
                                        @input="(e: any) => { if (!localSources.news.sources.station_blog) localSources.news.sources.station_blog = { enabled: true, max_days: 7, cite_and_invite_site: true }; localSources.news.sources.station_blog.max_days = Math.max(1, Math.min(365, Number(e.target.value) || 7)); }"
                                    >
                                    {{ $gettext('days') }}
                                </label>
                            </div>
                            <label class="mb-0 ms-4 small text-body-secondary">
                                <input
                                    type="checkbox"
                                    class="form-check-input me-1"
                                    :checked="localSources.news.sources.station_blog?.cite_and_invite_site !== false"
                                    :disabled="!localSources.news.sources.station_blog?.enabled"
                                    @change="(e: any) => { if (!localSources.news.sources.station_blog) localSources.news.sources.station_blog = { enabled: true, max_days: 7, cite_and_invite_site: true }; localSources.news.sources.station_blog.cite_and_invite_site = e.target.checked; }"
                                >
                                {{ $gettext('Cite the station blog as source and invite listeners to visit the website for more news') }}
                            </label>
                        </div>
                        <div><input v-model="localSources.news.sources.agencia_brasil.enabled" type="checkbox" class="form-check-input me-1"> <strong>Agência Brasil</strong> (RSS)</div>
                        <div><input v-model="localSources.news.sources.global_voices.enabled" type="checkbox" class="form-check-input me-1"> <strong>Global Voices</strong> (RSS)</div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <input v-model="localSources.news.sources.pbs_news.enabled" type="checkbox" class="form-check-input" :disabled="!localSources.news.sources.pbs_news.terms_accepted">
                            <strong>PBS News</strong>
                            <a href="https://www.pbs.org/about/about-pbs/terms-of-use/?elqCampaignId=22" target="_blank" rel="noopener noreferrer">{{ $gettext('Terms') }}</a>
                            <button v-if="!localSources.news.sources.pbs_news.terms_accepted" type="button" class="btn btn-outline-warning btn-sm py-0" @click="acceptTerms('pbs_news')">
                                {{ $gettext('Acknowledge restrictions (not a license)') }}
                            </button>
                            <span v-else class="badge text-bg-success">{{ $gettext('Accepted') }}</span>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <input v-model="localSources.news.sources.npr.enabled" type="checkbox" class="form-check-input" :disabled="!localSources.news.sources.npr.terms_accepted">
                            <strong>NPR</strong>
                            <a href="https://www.wbur.org/npr/179881519/rights-and-permissions-information" target="_blank" rel="noopener noreferrer">{{ $gettext('Rights & Permissions') }}</a>
                            <button v-if="!localSources.news.sources.npr.terms_accepted" type="button" class="btn btn-outline-warning btn-sm py-0" @click="acceptTerms('npr')">
                                {{ $gettext('Acknowledge restrictions (not a license)') }}
                            </button>
                            <span v-else class="badge text-bg-success">{{ $gettext('Accepted') }}</span>
                        </div>
                        <div class="text-body-secondary">AP Media API &amp; Reuters: {{ $gettext('Disabled until account credentials/endpoint are configured.') }}</div>
                    </div>
                </div>

                <div class="p-3 rounded border">
                    <strong class="d-block mb-2">{{ $gettext('Tempo') }}</strong>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label mb-1">{{ $gettext('Provider') }}</label>
                            <select v-model="localSources.weather.provider" class="form-select form-select-sm">
                                <option value="met_norway">MET Norway (Global)</option>
                                <option value="open_meteo">Open-Meteo (Non-commercial)</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-1">{{ $gettext('Balanço (Atual / Amanhã)') }}</label>
                            <select v-model="localSources.weather.forecast_balance" class="form-select form-select-sm">
                                <option value="both">{{ $gettext('Atual + Previsão de amanhã') }}</option>
                                <option value="mix">{{ $gettext('Alternar (50% atual / 50% amanhã)') }}</option>
                                <option value="current_only">{{ $gettext('Somente condições atuais') }}</option>
                                <option value="forecast_only">{{ $gettext('Somente previsão para amanhã') }}</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">{{ $gettext('City') }}</label>
                            <div class="input-group input-group-sm">
                                <input
                                    v-model="localSources.weather.city"
                                    type="text"
                                    class="form-control form-control-sm"
                                    placeholder="Florianópolis"
                                    autocomplete="off"
                                    @input="onCityInput"
                                    @keydown.enter.prevent="searchCity"
                                >
                                <button type="button" class="btn btn-outline-secondary" :disabled="searchingCity" @click="searchCity">
                                    {{ searchingCity ? '...' : '🔍' }}
                                </button>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mb-1">Lat</label>
                            <input v-model.number="localSources.weather.latitude" type="number" step="0.0001" class="form-control form-control-sm" placeholder="-27.5954">
                        </div>
                        <div class="col-md-1">
                            <label class="form-label mb-1">Lon</label>
                            <input v-model.number="localSources.weather.longitude" type="number" step="0.0001" class="form-control form-control-sm" placeholder="-48.5480">
                        </div>
                        <div class="col-md-2">
                            <button v-if="localSources.weather.provider === 'met_norway' && !localSources.weather.terms_accepted" type="button" class="btn btn-outline-warning btn-sm w-100" @click="acceptTerms('met_norway')">
                                {{ $gettext('Accept MET TOS') }}
                            </button>
                            <span v-else-if="localSources.weather.terms_accepted" class="badge text-bg-success">{{ $gettext('MET TOS accepted') }}</span>
                        </div>
                    </div>
                    <div v-if="cityResults.length > 0" class="list-group mt-2">
                        <button
                            v-for="c in cityResults"
                            :key="c.id"
                            type="button"
                            class="list-group-item list-group-item-action py-1 px-2 small"
                            @click="pickCity(c)"
                        >
                            <strong>{{ c.name }}</strong><span v-if="c.admin1">, {{ c.admin1 }}</span><span v-if="c.country"> ({{ c.country }})</span>
                            — <span class="text-body-secondary">{{ c.latitude.toFixed(4) }}, {{ c.longitude.toFixed(4) }}</span>
                        </button>
                    </div>

                    <div class="mt-3 pt-2 border-top">
                        <div class="form-check form-switch mb-2">
                            <input id="wx-listeners-enabled" v-model="localSources.weather.listener_cities_enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label small fw-semibold" for="wx-listeners-enabled">
                                {{ $gettext('Priorizar cidades dos ouvintes conectados agora') }}
                            </label>
                        </div>
                        <div v-if="localSources.weather.listener_cities_enabled" class="d-flex flex-wrap align-items-center gap-3 mb-2 ps-1 small">
                            <label class="d-inline-flex align-items-center gap-1 mb-0">
                                {{ $gettext('Máx. cidades') }}:
                                <input v-model.number="localSources.weather.listener_cities_max" type="number" min="1" max="3" class="form-control form-control-sm" style="width:64px">
                            </label>
                            <label class="form-check-label d-inline-flex align-items-center gap-1 mb-0">
                                <input v-model="localSources.weather.listener_cities_same_country" type="checkbox" class="form-check-input">
                                {{ $gettext('Apenas cidades do mesmo país da estação') }}
                            </label>
                            <span class="text-body-secondary">Usa o mesmo provedor de tempo configurado acima. Se não houver ouvintes com cidade identificada, usa as Cidades Vizinhas abaixo.</span>
                        </div>
                    </div>

                    <div class="mt-3 pt-2 border-top">
                        <div class="form-check form-switch mb-2">
                            <input id="wx-neighbors-enabled" v-model="localSources.weather.neighbor_cities_enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label small fw-semibold" for="wx-neighbors-enabled">
                                {{ $gettext('Tempo de cidades vizinhas (até 3 cidades)') }}
                            </label>
                        </div>
                        <div v-if="localSources.weather.neighbor_cities_enabled">
                            <div v-if="(localSources.weather.neighbor_cities || []).length < 3" class="input-group input-group-sm mb-2" style="max-width: 420px;">
                                <input
                                    v-model="neighborQuery"
                                    type="text"
                                    class="form-control form-control-sm"
                                    :placeholder="$gettext('Digite o nome da cidade vizinha...')"
                                    autocomplete="off"
                                    @input="onNeighborInput"
                                    @keydown.enter.prevent="searchNeighborCity"
                                >
                                <button type="button" class="btn btn-outline-secondary" :disabled="searchingNeighbor" @click="searchNeighborCity">
                                    {{ searchingNeighbor ? '...' : '🔍' }}
                                </button>
                            </div>
                            <div v-if="neighborResults.length > 0" class="list-group mb-2" style="max-width: 480px;">
                                <button
                                    v-for="nc in neighborResults"
                                    :key="nc.id"
                                    type="button"
                                    class="list-group-item list-group-item-action py-1 px-2 small"
                                    @click="addNeighborCity(nc)"
                                >
                                    <strong>{{ nc.name }}</strong><span v-if="nc.admin1">, {{ nc.admin1 }}</span><span v-if="nc.country"> ({{ nc.country }})</span>
                                </button>
                            </div>
                            <div v-if="(localSources.weather.neighbor_cities || []).length > 0" class="d-flex flex-wrap gap-2">
                                <span
                                    v-for="(nc, idx) in localSources.weather.neighbor_cities"
                                    :key="idx"
                                    class="badge text-bg-secondary d-inline-flex align-items-center gap-2 py-2 px-2"
                                >
                                    <span>{{ nc.city }}</span>
                                    <button type="button" class="btn-close btn-close-white" style="font-size: 0.6rem;" aria-label="Remover" @click="removeNeighborCity(Number(idx))"></button>
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-2 pt-2 border-top d-flex flex-wrap align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="testingSource === 'weather'" @click="testSource('weather')">
                            <span v-if="testingSource === 'weather'" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ testingSource === 'weather' ? 'Testando Tempo...' : '🧪 Testar Tempo Agora' }}
                        </button>
                        <div v-if="weatherTestMsg" class="small px-2 py-1 rounded border" :class="weatherTestOk ? 'text-success border-success' : 'text-danger border-danger'">
                            {{ weatherTestMsg }}
                        </div>
                    </div>
                </div>

                <!-- Traffic (TomTom Free) -->
                <div class="border rounded p-2">
                    <h4 class="h6 mb-2">🚦 {{ $gettext('Trânsito em Tempo Real') }}</h4>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label mb-1">{{ $gettext('Provedor') }}</label>
                            <select v-model="localSources.traffic.provider" class="form-select form-select-sm">
                                <option value="">{{ $gettext('Desativado') }}</option>
                                <option value="tomtom">TomTom Traffic (Grátis — 2.500/dia)</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <label class="form-label mb-0">{{ $gettext('Chave API TomTom') }}</label>
                                <span v-if="localSources.traffic.api_key_configured" class="badge bg-success-subtle text-success-emphasis">
                                    {{ $gettext('Configurada') }}
                                </span>
                            </div>
                            <div class="input-group input-group-sm">
                                <input
                                    v-model="localSources.traffic.api_key"
                                    type="password"
                                    class="form-control form-control-sm"
                                    autocomplete="new-password"
                                    :placeholder="localSources.traffic.api_key_configured ? '•••••••• (deixe vazio para manter)' : 'Cole sua API Key do TomTom'"
                                >
                                <button
                                    v-if="localSources.traffic.api_key_configured"
                                    type="button"
                                    class="btn btn-outline-danger"
                                    :disabled="saving"
                                    @click="clearTrafficApiKey"
                                >
                                    {{ $gettext('Limpar') }}
                                </button>
                            </div>
                        </div>
                        <div class="col-md-3 position-relative">
                            <label class="form-label mb-1">{{ $gettext('Cidade base (opcional)') }}</label>
                            <input
                                v-model="localSources.traffic.city"
                                type="text"
                                class="form-control form-control-sm"
                                :placeholder="localSources.weather.city || 'Usa a cidade do Tempo'"
                                @input="searchTrafficCity"
                            >
                            <div v-if="trafficCityResults.length > 0" class="list-group position-absolute w-100 shadow-sm" style="z-index: 20; top: 100%; max-height: 180px; overflow-y: auto;">
                                <button
                                    v-for="tc in trafficCityResults"
                                    :key="tc.id"
                                    type="button"
                                    class="list-group-item list-group-item-action py-1 px-2 small"
                                    @click="selectTrafficCity(tc)"
                                >
                                    <strong>{{ tc.name }}</strong><span v-if="tc.admin1">, {{ tc.admin1 }}</span>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label mb-1">{{ $gettext('Raio (km)') }}</label>
                            <input v-model.number="localSources.traffic.radius_km" type="number" min="5" max="50" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="text-body-secondary mt-1" style="font-size: 0.78rem;">
                        Usa automaticamente as coordenadas da cidade configurada em <strong>Tempo</strong> acima como fallback (cache de 15 min por cidade).
                    </div>
                    <div class="mt-2 pt-2 border-top">
                        <div class="form-check form-switch mb-1">
                            <input id="tr-listeners-enabled" v-model="localSources.traffic.listener_cities_enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label small fw-semibold" for="tr-listeners-enabled">
                                {{ $gettext('Priorizar cidades dos ouvintes conectados agora (cidade base como fallback)') }}
                            </label>
                        </div>
                        <div v-if="localSources.traffic.listener_cities_enabled" class="d-flex flex-wrap align-items-center gap-3 ps-1 small">
                            <label class="d-inline-flex align-items-center gap-1 mb-0">
                                {{ $gettext('Máx. cidades') }}:
                                <input v-model.number="localSources.traffic.listener_cities_max" type="number" min="1" max="3" class="form-control form-control-sm" style="width:64px">
                            </label>
                            <label class="form-check-label d-inline-flex align-items-center gap-1 mb-0">
                                <input v-model="localSources.traffic.listener_cities_same_country" type="checkbox" class="form-check-input">
                                {{ $gettext('Apenas cidades do mesmo país da estação') }}
                            </label>
                        </div>
                    </div>
                    <div class="mt-2 pt-2 border-top d-flex flex-wrap align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="testingSource === 'traffic'" @click="testSource('traffic')">
                            <span v-if="testingSource === 'traffic'" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ testingSource === 'traffic' ? 'Testando Trânsito...' : '🧪 Testar Trânsito Agora' }}
                        </button>
                        <div v-if="trafficTestMsg" class="small px-2 py-1 rounded border" :class="trafficTestOk ? 'text-success border-success' : 'text-danger border-danger'">
                            {{ trafficTestMsg }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- 3. Editorial Registry (Music Facts, Events, Campaigns) -->
        <section class="card">
            <div class="card-header"><h3 class="h6 mb-0">{{ $gettext('Station editorial registry') }}</h3></div>
            <div class="card-body small">
                <form class="row g-2 align-items-center mb-3" @submit.prevent="addEditorial">
                    <div class="col-md-2">
                        <select v-model="newEditorial.type" class="form-select form-select-sm">
                            <option value="music_fact">{{ $gettext('Music fact') }}</option>
                            <option value="event">{{ $gettext('Event') }}</option>
                            <option value="campaign">{{ $gettext('Campaign') }}</option>
                            <option value="cultural_trivia">{{ $gettext('Cultural trivia') }}</option>
                        </select>
                    </div>
                    <div class="col-md-2"><input v-model="newEditorial.title" type="text" class="form-control form-control-sm" :placeholder="$gettext('Title')" required></div>
                    <div class="col-md-4"><input v-model="newEditorial.content" type="text" class="form-control form-control-sm" :placeholder="$gettext('Verified fact or announcement')" required></div>
                    <div class="col-md-2"><input v-model="newEditorial.source_name" type="text" class="form-control form-control-sm" :placeholder="$gettext('Source')"></div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary btn-sm w-100" :disabled="saving">
                            + {{ $gettext('Add') }}
                        </button>
                    </div>
                </form>
                <div v-if="editorialItems.length === 0" class="text-body-secondary">{{ $gettext('No editorial items registered yet.') }}</div>
                <ul v-else class="list-group list-group-flush">
                    <li v-for="it in editorialItems" :key="it.id" class="list-group-item d-flex justify-content-between align-items-center px-0">
                        <div>
                            <span class="badge text-bg-secondary me-1">{{ it.type }}</span>
                            <strong>{{ it.title }}</strong> — {{ it.content }}
                            <span v-if="it.source_name" class="text-body-secondary"> ({{ it.source_name }})</span>
                        </div>
                        <button type="button" class="btn btn-outline-danger btn-sm py-0" @click="removeEditorial(it.id)">×</button>
                    </li>
                </ul>
            </div>
        </section>
    </div>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const props = defineProps<{
    apiUrl: string;
    contentModules: Record<string, any>;
    contentSources: Record<string, any>;
    editorialItems: Array<Record<string, any>>;
}>();

const emit = defineEmits<(e: "updated", data: any) => void>();

const { $gettext } = useTranslate();
const { axiosSilent: axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const saving = ref(false);
const searchingCity = ref(false);
const cityResults = ref<Array<{ id: number; name: string; admin1?: string; country?: string; latitude: number; longitude: number }>>([]);
let cityTimer: ReturnType<typeof setTimeout> | null = null;

const onCityInput = () => {
    if (cityTimer) clearTimeout(cityTimer);
    const q = String(localSources.weather?.city || "").trim();
    if (q.length < 3) {
        cityResults.value = [];
        return;
    }
    cityTimer = setTimeout(() => {
        void searchCity();
    }, 350);
};

const searchCity = async () => {
    const q = String(localSources.weather?.city || "").trim();
    if (q.length < 2 || searchingCity.value) return;
    searchingCity.value = true;
    cityResults.value = [];
    try {
        const res = await fetch(`https://geocoding-api.open-meteo.com/v1/search?name=${encodeURIComponent(q)}&count=5&language=pt&format=json`);
        const json = await res.json();
        cityResults.value = Array.isArray(json?.results) ? json.results : [];
        if (cityResults.value.length === 1) {
            pickCity(cityResults.value[0]);
        } else if (cityResults.value.length === 0) {
            notifyError($gettext("City not found. Try a different spelling."));
        }
    } catch {
        notifyError($gettext("Could not search city coordinates."));
    } finally {
        searchingCity.value = false;
    }
};

const pickCity = (c: { name: string; admin1?: string; country?: string; latitude: number; longitude: number }) => {
    localSources.weather.city = c.admin1 ? `${c.name}, ${c.admin1}` : c.name;
    localSources.weather.latitude = Number(c.latitude.toFixed(4));
    localSources.weather.longitude = Number(c.longitude.toFixed(4));
    cityResults.value = [];
};

const neighborQuery = ref("");
const searchingNeighbor = ref(false);
const neighborResults = ref<Array<{ id: number; name: string; admin1?: string; country?: string; latitude: number; longitude: number }>>([]);
let neighborTimer: ReturnType<typeof setTimeout> | null = null;
const onNeighborInput = () => {
    if (neighborTimer) clearTimeout(neighborTimer);
    if (neighborQuery.value.trim().length < 2) {
        neighborResults.value = [];
        return;
    }
    neighborTimer = setTimeout(() => { void searchNeighborCity(); }, 350);
};
const searchNeighborCity = async () => {
    const q = neighborQuery.value.trim();
    if (q.length < 2 || searchingNeighbor.value) return;
    searchingNeighbor.value = true;
    try {
        const res = await fetch(`https://geocoding-api.open-meteo.com/v1/search?name=${encodeURIComponent(q)}&count=5&language=pt&format=json`);
        const json = await res.json();
        neighborResults.value = Array.isArray(json?.results) ? json.results : [];
    } catch {
        neighborResults.value = [];
    } finally {
        searchingNeighbor.value = false;
    }
};
const addNeighborCity = (c: { name: string; admin1?: string; latitude: number; longitude: number }) => {
    if (!Array.isArray(localSources.weather.neighbor_cities)) {
        localSources.weather.neighbor_cities = [];
    }
    if (localSources.weather.neighbor_cities.length >= 3) return;
    const label = c.admin1 ? `${c.name}, ${c.admin1}` : c.name;
    if (!localSources.weather.neighbor_cities.some((x: any) => x.city === label)) {
        localSources.weather.neighbor_cities.push({
            city: label,
            latitude: Number(c.latitude.toFixed(4)),
            longitude: Number(c.longitude.toFixed(4)),
        });
    }
    neighborQuery.value = "";
    neighborResults.value = [];
};
const trafficCityResults = ref<{ id: number; name: string; admin1?: string; latitude: number; longitude: number }[]>([]);
let trafficCityTimer: ReturnType<typeof setTimeout> | null = null;
const searchTrafficCity = () => {
    if (trafficCityTimer) clearTimeout(trafficCityTimer);
    const q = String(localSources.traffic.city || "").trim();
    if (q.length < 2) {
        trafficCityResults.value = [];
        return;
    }
    trafficCityTimer = setTimeout(async () => {
        try {
            const resp = await fetch(`https://geocoding-api.open-meteo.com/v1/search?name=${encodeURIComponent(q)}&count=5&language=pt&format=json`);
            const data = await resp.json();
            trafficCityResults.value = Array.isArray(data?.results) ? data.results : [];
        } catch {
            trafficCityResults.value = [];
        }
    }, 300);
};
const selectTrafficCity = (tc: { name: string; admin1?: string; latitude: number; longitude: number }) => {
    localSources.traffic.city = tc.admin1 ? `${tc.name}, ${tc.admin1}` : tc.name;
    localSources.traffic.latitude = Number(tc.latitude.toFixed(4));
    localSources.traffic.longitude = Number(tc.longitude.toFixed(4));
    trafficCityResults.value = [];
};

const testingSource = ref<"" | "weather" | "traffic">("");
const weatherTestMsg = ref("");
const weatherTestOk = ref(false);
const trafficTestMsg = ref("");
const trafficTestOk = ref(false);
const testSource = async (kind: "weather" | "traffic") => {
    testingSource.value = kind;
    if (kind === "weather") weatherTestMsg.value = "Consultando provedor de Tempo...";
    else trafficTestMsg.value = "Consultando TomTom Traffic...";
    try {
        await axios.put(`${props.apiUrl}/content-sources`, { content_sources: localSources });
        const { data } = await axios.post(`${props.apiUrl}/content-sources/test`, { kind });
        const ok = data?.ok !== false;
        const msg = ok
            ? `✅ [${data.source_name || kind}] ${data.text || "OK"}`
            : `❌ ${data?.error || "Sem dados retornados pelo provedor."}`;
        if (kind === "weather") {
            weatherTestOk.value = ok;
            weatherTestMsg.value = msg;
        } else {
            trafficTestOk.value = ok;
            trafficTestMsg.value = msg;
        }
    } catch (e: any) {
        const msg = `❌ ${e?.response?.data?.error || e?.message || "Erro ao testar fonte."}`;
        if (kind === "weather") {
            weatherTestOk.value = false;
            weatherTestMsg.value = msg;
        } else {
            trafficTestOk.value = false;
            trafficTestMsg.value = msg;
        }
    } finally {
        testingSource.value = "";
    }
};

const removeNeighborCity = (idx: number) => {
    if (Array.isArray(localSources.weather.neighbor_cities)) {
        localSources.weather.neighbor_cities.splice(idx, 1);
    }
};

const defaultSources = () => ({
    music_facts: { editorial_enabled: true, wikidata_enabled: true, musicbrainz_enabled: false },
    news: {
        scope: "both",
        sources: {
            agencia_brasil: { enabled: true, terms_accepted: true },
            global_voices: { enabled: true, terms_accepted: true },
            pbs_news: { enabled: false, terms_accepted: false },
            npr: { enabled: false, terms_accepted: false },
            ap_media: { enabled: false, configured: false },
            reuters: { enabled: false, configured: false, endpoint: "" },
        },
    },
    weather: { provider: "met_norway", city: "", latitude: null, longitude: null, forecast_balance: "both", listener_cities_enabled: false, listener_cities_max: 2, listener_cities_same_country: true, neighbor_cities_enabled: false, neighbor_cities: [], terms_accepted: false },
    sports: { agencia_brasil_enabled: true, scores_provider: "" },
    traffic: { city: "", provider: "", api_key: "", api_key_configured: false, radius_km: 15, listener_cities_enabled: false, listener_cities_max: 2, listener_cities_same_country: true },
});

const safeClone = <T>(val: T): T => JSON.parse(JSON.stringify(val ?? {}));

const mergeSources = (incoming: Record<string, any> | undefined) => {
    const base = defaultSources();
    const src = safeClone(incoming || {});
    return {
        ...base,
        ...src,
        music_facts: { ...base.music_facts, ...(src.music_facts || {}) },
        news: {
            ...base.news,
            ...(src.news || {}),
            sources: {
                ...base.news.sources,
                ...(src.news?.sources || {}),
            },
        },
        weather: { ...base.weather, ...(src.weather || {}) },
        sports: { ...base.sports, ...(src.sports || {}) },
        traffic: {
            ...base.traffic,
            ...(src.traffic || {}),
            api_key: "",
            api_key_configured: Boolean(src.traffic?.api_key_configured),
        },
    };
};

const localModules = reactive<Record<string, any>>(safeClone(props.contentModules || {}));
const localSources = reactive<Record<string, any>>(mergeSources(props.contentSources));
const newEditorial = reactive({ type: "campaign", title: "", content: "", source_name: "Emissora" });

watch(() => props.contentModules, (v) => Object.assign(localModules, safeClone(v || {})), { deep: true });
watch(() => props.contentSources, (v) => Object.assign(localSources, mergeSources(v)), { deep: true });

const moduleList = computed(() => [
    { key: "music_facts", label: $gettext("Music & artist facts") },
    { key: "cultural_trivia", label: $gettext("Cultural trivia") },
    { key: "news", label: $gettext("News & quick summaries") },
    { key: "weather", label: $gettext("Weather forecast") },
    { key: "sports", label: $gettext("Sports news") },
    { key: "events", label: $gettext("Events calendar") },
    { key: "station_campaigns", label: $gettext("Station promos & campaigns") },
    { key: "traffic", label: $gettext("Traffic") },
].filter((m) => Boolean(localModules[m.key])));

const saveModules = async () => {
    saving.value = true;
    try {
        const { data } = await axios.put(`${props.apiUrl}/content-modules`, { content_modules: localModules });
        emit("updated", data);
        notifySuccess($gettext("Content modules saved."));
    } catch {
        notifyError($gettext("Could not save content modules."));
    } finally {
        saving.value = false;
    }
};

const saveSources = async () => {
    saving.value = true;
    try {
        const { data } = await axios.put(`${props.apiUrl}/content-sources`, { content_sources: localSources });
        emit("updated", data);
        notifySuccess($gettext("Data sources saved."));
    } catch {
        notifyError($gettext("Could not save data sources."));
    } finally {
        saving.value = false;
    }
};

const clearTrafficApiKey = async () => {
    saving.value = true;
    try {
        const { data } = await axios.put(`${props.apiUrl}/content-sources`, {
            content_sources: { traffic: { clear_api_key: true } },
        });
        emit("updated", data);
        notifySuccess($gettext("Chave API TomTom removida."));
    } catch {
        notifyError($gettext("Não foi possível remover a chave API TomTom."));
    } finally {
        saving.value = false;
    }
};

const acceptTerms = async (target: string) => {
    saving.value = true;
    try {
        const { data } = await axios.post(`${props.apiUrl}/terms-accept`, { target, notice_version: "2026-12-05" });
        emit("updated", data);
        notifySuccess($gettext("Terms acknowledgement recorded."));
    } catch {
        notifyError($gettext("Could not record terms acknowledgement."));
    } finally {
        saving.value = false;
    }
};

const addEditorial = async () => {
    saving.value = true;
    try {
        const { data } = await axios.post(`${props.apiUrl}/editorial`, newEditorial);
        emit("updated", data);
        newEditorial.title = "";
        newEditorial.content = "";
        notifySuccess($gettext("Editorial item saved."));
    } catch {
        notifyError($gettext("Could not save editorial item."));
    } finally {
        saving.value = false;
    }
};

const removeEditorial = async (id: string) => {
    saving.value = true;
    try {
        const { data } = await axios.delete(`${props.apiUrl}/editorial/${id}`);
        emit("updated", data);
    } finally {
        saving.value = false;
    }
};
</script>
