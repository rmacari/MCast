<template>
    <div
        v-if="visible"
        class="modal fade show d-block"
        tabindex="-1"
        role="dialog"
        style="background: rgba(0, 0, 0, 0.6); z-index: 1080;"
        @click.self="close"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border" style="background: var(--mc-surface); border-color: var(--mc-border) !important;">
                <div class="modal-header" style="border-color: var(--mc-border);">
                    <div>
                        <h5 class="modal-title fw-bold mb-0">
                            🎙️ {{ editId ? $gettext('Editar Programa') : $gettext('Novo Programa de Rádio') }}
                        </h5>
                        <div class="small text-body-secondary">
                            {{ $gettext('Configure o horário e todas as peças do programa em um só lugar.') }}
                        </div>
                    </div>
                    <button type="button" class="btn-close" @click="close" />
                </div>

                <div class="modal-body d-flex flex-column gap-3">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <button
                                type="button"
                                class="w-100 text-start p-3 rounded-3 border bg-transparent"
                                :class="mode === 'composed' ? 'border-primary border-2' : ''"
                                :style="mode === 'composed' ? 'background: var(--mc-primary-soft) !important;' : ''"
                                @click="mode = 'composed'"
                            >
                                <div class="fw-bold">🎛️ {{ $gettext('Programa Montado') }}</div>
                                <div class="small text-body-secondary mt-1">
                                    {{ $gettext('Ex: Love Songs — Abertura, músicas, vinhetas/poesias/locuções e encerramento sincronizados.') }}
                                </div>
                            </button>
                        </div>
                        <div class="col-md-6">
                            <button
                                type="button"
                                class="w-100 text-start p-3 rounded-3 border bg-transparent"
                                :class="mode === 'recorded' ? 'border-primary border-2' : ''"
                                :style="mode === 'recorded' ? 'background: var(--mc-primary-soft) !important;' : ''"
                                @click="mode = 'recorded'"
                            >
                                <div class="fw-bold">📼 {{ $gettext('Programa Gravado') }}</div>
                                <div class="small text-body-secondary mt-1">
                                    {{ $gettext('Ex: AAA — Toca 1 áudio completo gravado por vez no horário agendado.') }}
                                </div>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="form-label small fw-bold">
                            {{ $gettext('Nome do Programa') }} <span class="text-danger">*</span>
                        </label>
                        <input
                            v-model="name"
                            type="text"
                            class="form-control form-control-sm"
                            :placeholder="$gettext('Ex: Love Songs ou AAA')"
                        >
                    </div>

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <label class="form-label small fw-bold m-0">
                                🕒 {{ $gettext('Horários / Períodos no Ar') }}
                            </label>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="btn-group btn-group-sm" role="group">
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="scheduleMode === 'range' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="scheduleMode = 'range'"
                                    >
                                        {{ $gettext('Faixa de horário') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="scheduleMode === 'hourly' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="scheduleMode = 'hourly'"
                                    >
                                        {{ $gettext('A cada hora') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="btn"
                                        :class="scheduleMode === 'every_x_hours' ? 'btn-primary' : 'btn-outline-secondary'"
                                        @click="scheduleMode = 'every_x_hours'"
                                    >
                                        {{ $gettext('A cada X horas') }}
                                    </button>
                                </div>
                                <button
                                    v-if="scheduleMode === 'range'"
                                    type="button"
                                    class="btn btn-sm btn-outline-primary py-0 px-2"
                                    @click="addScheduleSlot"
                                >
                                    + {{ $gettext('Adicionar outro horário') }}
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="scheduleMode !== 'range'"
                            class="p-3 rounded-3 border d-flex flex-column gap-2"
                            style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                        >
                            <div class="row g-2 align-items-end">
                                <div v-if="scheduleMode === 'every_x_hours'" class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1">{{ $gettext('Intervalo (horas)') }}</label>
                                    <input v-model.number="recurrence.every_hours" type="number" min="2" max="12" class="form-control form-control-sm">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1">{{ $gettext('Minuto de início') }}</label>
                                    <input v-model.number="recurrence.start_minute" type="number" min="0" max="55" class="form-control form-control-sm">
                                </div>
                                <div v-if="mode === 'composed'" class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1">{{ $gettext('Duração (min)') }}</label>
                                    <input v-model.number="recurrence.duration_minutes" type="number" min="5" max="180" class="form-control form-control-sm">
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label small fw-semibold mb-1">{{ $gettext('Faixa ativa (de / até)') }}</label>
                                    <div class="d-flex align-items-center gap-1">
                                        <input v-model="recurrence.active_start" type="time" class="form-control form-control-sm px-1">
                                        <span class="small text-body-secondary">–</span>
                                        <input v-model="recurrence.active_end" type="time" class="form-control form-control-sm px-1">
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-1 pt-1">
                                <span class="small text-body-secondary me-1" style="font-size: 0.72rem;">
                                    {{ $gettext('Dias (vazio = todos):') }}
                                </span>
                                <button
                                    v-for="d in dayOptions"
                                    :key="d.val"
                                    type="button"
                                    class="btn btn-sm rounded-pill py-0 px-2"
                                    style="font-size: 0.72rem;"
                                    :class="recurrence.days.includes(d.val) ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="toggleRecurrenceDay(d.val)"
                                >
                                    {{ d.label }}
                                </button>
                            </div>
                        </div>

                        <template v-else>
                        <div
                            v-for="(slot, sIdx) in scheduleSlots"
                            :key="sIdx"
                            class="p-2 rounded-3 border d-flex flex-column gap-2"
                            style="background: var(--mc-surface-2); border-color: var(--mc-border) !important;"
                        >
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="small fw-semibold text-body-secondary">#{{ sIdx + 1 }}</span>
                                    <span v-if="mode === 'recorded'" class="small text-body-secondary">{{ $gettext('Início às') }}</span>
                                    <input v-model="slot.start" type="time" class="form-control form-control-sm" style="width: 115px;">
                                    <template v-if="mode === 'composed'">
                                        <span class="small text-body-secondary">{{ $gettext('até') }}</span>
                                        <input v-model="slot.end" type="time" class="form-control form-control-sm" style="width: 115px;">
                                    </template>
                                    <span v-else class="small text-body-secondary" style="font-size: 0.74rem;">
                                        ({{ $gettext('término automático pela duração do áudio') }})
                                    </span>
                                </div>
                                <button
                                    v-if="scheduleSlots.length > 1"
                                    type="button"
                                    class="btn btn-sm btn-outline-danger py-0 px-2"
                                    :title="$gettext('Remover horário')"
                                    @click="scheduleSlots.splice(sIdx, 1)"
                                >
                                    ✕
                                </button>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-1">
                                <span class="small text-body-secondary me-1" style="font-size: 0.72rem;">
                                    {{ $gettext('Dias (vazio = todos):') }}
                                </span>
                                <button
                                    v-for="d in dayOptions"
                                    :key="d.val"
                                    type="button"
                                    class="btn btn-sm rounded-pill py-0 px-2"
                                    style="font-size: 0.72rem;"
                                    :class="slot.days.includes(d.val) ? 'btn-primary' : 'btn-outline-secondary'"
                                    @click="toggleSlotDay(slot, d.val)"
                                >
                                    {{ d.label }}
                                </button>
                            </div>
                        </div>
                        </template>
                    </div>

                    <div class="p-3 rounded-3 border" style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;">
                        <label class="form-label small fw-bold mb-1">
                            🎧 {{ $gettext('Pedidos de ouvintes durante este programa') }}
                        </label>
                        <select v-model="requestPolicy" class="form-select form-select-sm">
                            <option value="all">{{ $gettext('Acervo geral liberado (padrão)') }}</option>
                            <option value="program_only">{{ $gettext('Somente músicas deste programa') }}</option>
                            <option value="disabled">{{ $gettext('Pausar pedidos durante este programa') }}</option>
                        </select>
                        <div class="form-text small">
                            {{ $gettext('Controla quais músicas os ouvintes podem pedir no player público enquanto este programa está no ar (não restringe o painel interno).') }}
                        </div>
                    </div>

                    <div v-if="mode === 'composed'" class="d-flex flex-column gap-3 pt-2 border-top">
                        <ai-program-settings
                            v-if="editId"
                            :api-url="`/api/station/${station.id}/ai-announcers`"
                            :playlist-id="Number(editId)"
                            :settings="aiProgramSettings"
                            @updated="aiProgramSettings = $event?.program_settings?.[String(editId)] ?? aiProgramSettings"
                        />

                        <div
                            v-for="stage in composedStageCards"
                            :key="stage.key"
                            class="p-3 rounded-3 border"
                            style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;"
                        >
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <label class="form-label small fw-bold m-0">
                                    {{ stage.title }}
                                    <span v-if="stage.required" class="text-danger">*</span>
                                    <span v-else-if="stage.key !== 'main'" class="text-body-secondary fw-normal">({{ $gettext('opcional') }})</span>
                                </label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <select
                                        v-model="stage.model.value.source_type"
                                        class="form-select form-select-sm"
                                        style="width: auto;"
                                    >
                                        <option v-if="stage.key !== 'main'" value="none">{{ $gettext('Nenhuma') }}</option>
                                        <option value="playlist">{{ $gettext('Playlist') }}</option>
                                        <option value="file">{{ $gettext('Arquivo MP3') }}</option>
                                        <option value="folder">{{ $gettext('Diretório') }}</option>
                                    </select>
                                    <select
                                        v-if="stage.model.value.source_type === 'folder' || stage.model.value.source_type === 'playlist'"
                                        v-model="stage.model.value.order"
                                        class="form-select form-select-sm"
                                        style="width: auto;"
                                        :title="$gettext('Ordem de reprodução')"
                                    >
                                        <option value="shuffle">{{ $gettext('Embaralhada') }}</option>
                                        <option value="random">{{ $gettext('Aleatória') }}</option>
                                        <option value="sequential">{{ $gettext('Sequencial') }}</option>
                                    </select>
                                </div>
                            </div>

                            <template v-if="stage.model.value.source_type === 'playlist'">
                                <div
                                    v-if="stage.model.value.playlist_id > 0"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small fw-semibold text-truncate">{{ playlistLabel(stage.model.value.playlist_id) }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="pickComposedStagePlaylist(stage.key)">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.playlist_id = 0">✕</button>
                                    </div>
                                </div>
                                <div v-else class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="pickComposedStagePlaylist(stage.key)">📂 {{ $gettext('Selecionar Playlist') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="createForSlot(stage.key)">+ {{ $gettext('Criar Nova') }}</button>
                                </div>
                            </template>

                            <template v-else-if="stage.model.value.source_type === 'file'">
                                <div
                                    v-if="stage.model.value.media_path"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small font-monospace text-truncate">{{ stage.model.value.media_path }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openComposedStageMediaPicker(stage.key, 'file')">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.media_path = ''">✕</button>
                                    </div>
                                </div>
                                <button v-else type="button" class="btn btn-sm btn-outline-secondary" @click="openComposedStageMediaPicker(stage.key, 'file')">
                                    🎵 {{ $gettext('Escolher Arquivo MP3') }}
                                </button>
                            </template>

                            <template v-else-if="stage.model.value.source_type === 'folder'">
                                <div
                                    v-if="stage.model.value.folder"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small font-monospace text-truncate">📁 {{ stage.model.value.folder }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openComposedStageMediaPicker(stage.key, 'folder')">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.folder = ''">✕</button>
                                    </div>
                                </div>
                                <button v-else type="button" class="btn btn-sm btn-outline-secondary" @click="openComposedStageMediaPicker(stage.key, 'folder')">
                                    📁 {{ $gettext('Escolher Diretório de Mídia') }}
                                </button>
                            </template>

                            <div v-if="stage.key === 'main'" class="mt-3 pt-2 border-top">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <label class="form-label small fw-semibold text-body-secondary m-0">
                                        ➕ {{ $gettext('Fontes extras de música durante o programa') }}
                                    </label>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" @click="addExtraMusicSource">
                                        + {{ $gettext('Adicionar') }}
                                    </button>
                                </div>
                                <div v-if="extraMusicSources.length === 0" class="small text-body-secondary">
                                    {{ $gettext('Nenhuma fonte extra de música adicionada.') }}
                                </div>
                                <div v-for="(src, idx) in extraMusicSources" :key="idx" class="row g-2 align-items-center mb-2">
                                    <div class="col-6 col-md-2">
                                        <select v-model="src.source_type" class="form-select form-select-sm">
                                            <option value="playlist">{{ $gettext('Playlist') }}</option>
                                            <option value="file">{{ $gettext('Arquivo MP3') }}</option>
                                            <option value="folder">{{ $gettext('Diretório') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <template v-if="src.source_type === 'playlist'">
                                            <div v-if="src.playlist_id > 0" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                                <span class="small text-truncate">{{ playlistLabel(src.playlist_id) }}</span>
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="pickForExtraMusic(idx)">{{ $gettext('Trocar') }}</button>
                                            </div>
                                            <div v-else class="d-flex gap-1">
                                                <button type="button" class="btn btn-sm btn-outline-secondary flex-fill py-1" @click="pickForExtraMusic(idx)">📂 {{ $gettext('Selecionar') }}</button>
                                                <button type="button" class="btn btn-sm btn-outline-primary py-1" @click="createForExtraMusic(idx)">+</button>
                                            </div>
                                        </template>
                                        <template v-else-if="src.source_type === 'file'">
                                            <div v-if="src.media_path" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                                <span class="small font-monospace text-truncate">{{ src.media_path }}</span>
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="openSubSourceMediaPicker('extraMusic', idx, 'file')">{{ $gettext('Trocar') }}</button>
                                            </div>
                                            <button v-else type="button" class="btn btn-sm btn-outline-secondary w-100 py-1" @click="openSubSourceMediaPicker('extraMusic', idx, 'file')">🎵 {{ $gettext('Escolher MP3') }}</button>
                                        </template>
                                        <template v-else>
                                            <div v-if="src.folder" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                                <span class="small font-monospace text-truncate">📁 {{ src.folder }}</span>
                                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="openSubSourceMediaPicker('extraMusic', idx, 'folder')">{{ $gettext('Trocar') }}</button>
                                            </div>
                                            <button v-else type="button" class="btn btn-sm btn-outline-secondary w-100 py-1" @click="openSubSourceMediaPicker('extraMusic', idx, 'folder')">📁 {{ $gettext('Escolher Diretório') }}</button>
                                        </template>
                                    </div>
                                    <div class="col-5 col-md-3">
                                        <select v-model="src.rule" class="form-select form-select-sm">
                                            <option value="songs">{{ $gettext('A cada X músicas') }}</option>
                                            <option value="minutes">{{ $gettext('A cada X minutos') }}</option>
                                            <option value="hourly">{{ $gettext('1x por hora (minuto)') }}</option>
                                            <option value="once">{{ $gettext('Uma única vez') }}</option>
                                        </select>
                                    </div>
                                    <div class="col-4 col-md-2">
                                        <input v-if="src.rule !== 'once'" v-model.number="src.every" type="number" :min="src.rule === 'hourly' ? 0 : 1" :max="src.rule === 'hourly' ? 59 : undefined" class="form-control form-control-sm">
                                        <span v-else class="small text-body-secondary">1x</span>
                                    </div>
                                    <div class="col-3 col-md-1 text-end">
                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="extraMusicSources.splice(idx, 1)">✕</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label small fw-bold m-0">
                                    ✨ {{ $gettext('Inserções durante o programa (Vinhetas, Poesias, Locuções)') }}
                                </label>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" @click="addInsertion">
                                    + {{ $gettext('Adicionar') }}
                                </button>
                            </div>
                            <div v-if="insertions.length === 0" class="small text-body-secondary">
                                {{ $gettext('Nenhuma inserção extra adicionada.') }}
                            </div>
                            <div v-for="(ins, idx) in insertions" :key="idx" class="row g-2 align-items-center mb-2">
                                <div class="col-6 col-md-2">
                                    <select v-model="ins.source_type" class="form-select form-select-sm">
                                        <option value="playlist">{{ $gettext('Playlist') }}</option>
                                        <option value="file">{{ $gettext('Arquivo MP3') }}</option>
                                        <option value="folder">{{ $gettext('Diretório') }}</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <template v-if="ins.source_type === 'playlist'">
                                        <div v-if="ins.playlist_id > 0" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                            <span class="small text-truncate">{{ playlistLabel(ins.playlist_id) }}</span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="pickForInsertion(idx)">{{ $gettext('Trocar') }}</button>
                                        </div>
                                        <div v-else class="d-flex gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-secondary flex-fill py-1" @click="pickForInsertion(idx)">📂 {{ $gettext('Selecionar') }}</button>
                                            <button type="button" class="btn btn-sm btn-outline-primary py-1" @click="createForInsertion(idx)">+</button>
                                        </div>
                                    </template>
                                    <template v-else-if="ins.source_type === 'file'">
                                        <div v-if="ins.media_path" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                            <span class="small font-monospace text-truncate">{{ ins.media_path }}</span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="openSubSourceMediaPicker('insertions', idx, 'file')">{{ $gettext('Trocar') }}</button>
                                        </div>
                                        <button v-else type="button" class="btn btn-sm btn-outline-secondary w-100 py-1" @click="openSubSourceMediaPicker('insertions', idx, 'file')">🎵 {{ $gettext('Escolher MP3') }}</button>
                                    </template>
                                    <template v-else>
                                        <div v-if="ins.folder" class="p-1 px-2 rounded border d-flex justify-content-between align-items-center gap-1" style="background: var(--mc-surface-2);">
                                            <span class="small font-monospace text-truncate">📁 {{ ins.folder }}</span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" @click="openSubSourceMediaPicker('insertions', idx, 'folder')">{{ $gettext('Trocar') }}</button>
                                        </div>
                                        <button v-else type="button" class="btn btn-sm btn-outline-secondary w-100 py-1" @click="openSubSourceMediaPicker('insertions', idx, 'folder')">📁 {{ $gettext('Escolher Diretório') }}</button>
                                    </template>
                                </div>
                                <div class="col-5 col-md-3">
                                    <select v-model="ins.rule" class="form-select form-select-sm">
                                        <option value="songs">{{ $gettext('A cada X músicas') }}</option>
                                        <option value="minutes">{{ $gettext('A cada X minutos') }}</option>
                                        <option value="hourly">{{ $gettext('1x por hora (minuto)') }}</option>
                                        <option value="once">{{ $gettext('Uma única vez') }}</option>
                                    </select>
                                </div>
                                <div class="col-4 col-md-2">
                                    <input v-if="ins.rule !== 'once'" v-model.number="ins.every" type="number" :min="ins.rule === 'hourly' ? 0 : 1" :max="ins.rule === 'hourly' ? 59 : undefined" class="form-control form-control-sm">
                                    <span v-else class="small text-body-secondary">1x</span>
                                </div>
                                <div class="col-3 col-md-1 text-end">
                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="insertions.splice(idx, 1)">✕</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="d-flex flex-column gap-3 pt-2 border-top">
                        <div
                            v-for="stage in recordedStageCards"
                            :key="stage.key"
                            class="p-3 rounded-3 border"
                            style="background: var(--mc-surface-alt, rgba(148,163,184,0.04)); border-color: var(--mc-border) !important;"
                        >
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                <label class="form-label small fw-bold m-0">
                                    {{ stage.title }}
                                    <span v-if="stage.required" class="text-danger">*</span>
                                    <span v-else class="text-body-secondary fw-normal">({{ $gettext('opcional') }})</span>
                                </label>
                                <div class="d-flex flex-wrap align-items-center gap-2">
                                    <select
                                        v-model="stage.model.value.source_type"
                                        class="form-select form-select-sm"
                                        style="width: auto;"
                                    >
                                        <option v-if="!stage.required" value="none">{{ $gettext('Nenhuma') }}</option>
                                        <option value="playlist">{{ $gettext('Playlist') }}</option>
                                        <option value="file">{{ $gettext('Arquivo MP3') }}</option>
                                        <option value="folder">{{ $gettext('Diretório') }}</option>
                                    </select>
                                    <select
                                        v-if="stage.model.value.source_type === 'folder' || stage.model.value.source_type === 'playlist'"
                                        v-model="stage.model.value.order"
                                        class="form-select form-select-sm"
                                        style="width: auto;"
                                        :title="$gettext('Ordem de reprodução')"
                                    >
                                        <option value="sequential">{{ $gettext('Sequencial') }}</option>
                                        <option value="shuffle">{{ $gettext('Embaralhada') }}</option>
                                        <option value="random">{{ $gettext('Aleatória') }}</option>
                                    </select>
                                </div>
                            </div>

                            <template v-if="stage.model.value.source_type === 'playlist'">
                                <div
                                    v-if="stage.model.value.playlist_id > 0"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small fw-semibold text-truncate">{{ playlistLabel(stage.model.value.playlist_id) }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="pickStagePlaylist(stage.key)">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.playlist_id = 0">✕</button>
                                    </div>
                                </div>
                                <div v-else class="d-flex flex-wrap gap-2">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="pickStagePlaylist(stage.key)">📂 {{ $gettext('Selecionar Playlist') }}</button>
                                    <button v-if="stage.key === 'main'" type="button" class="btn btn-sm btn-outline-primary" @click="createForSlot('recorded')">+ {{ $gettext('Criar Nova Playlist') }}</button>
                                </div>
                            </template>

                            <template v-else-if="stage.model.value.source_type === 'file'">
                                <div
                                    v-if="stage.model.value.media_path"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small font-monospace text-truncate">{{ stage.model.value.media_path }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openStageMediaPicker(stage.key, 'file')">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.media_path = ''">✕</button>
                                    </div>
                                </div>
                                <button v-else type="button" class="btn btn-sm btn-outline-secondary" @click="openStageMediaPicker(stage.key, 'file')">
                                    🎵 {{ $gettext('Escolher Arquivo MP3') }}
                                </button>
                            </template>

                            <template v-else-if="stage.model.value.source_type === 'folder'">
                                <div
                                    v-if="stage.model.value.folder"
                                    class="p-2 rounded-3 border d-flex justify-content-between align-items-center gap-2"
                                    style="background: var(--mc-surface-2);"
                                >
                                    <span class="small font-monospace text-truncate">📁 {{ stage.model.value.folder }}</span>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2" @click="openStageMediaPicker(stage.key, 'folder')">{{ $gettext('Trocar') }}</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2" @click="stage.model.value.folder = ''">✕</button>
                                    </div>
                                </div>
                                <button v-else type="button" class="btn btn-sm btn-outline-secondary" @click="openStageMediaPicker(stage.key, 'folder')">
                                    📁 {{ $gettext('Escolher Diretório de Mídia') }}
                                </button>
                            </template>
                        </div>

                        <div class="alert alert-light border small mb-0">
                            ✅ {{ $gettext('Ordem garantida pelo AutoDJ: Abertura → Conteúdo Principal (1 áudio por vez) → Encerramento.') }}
                        </div>

                    </div>

                </div>

                <div class="modal-footer" style="border-color: var(--mc-border);">
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="close">
                        {{ $gettext('Cancel') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn-sm btn-primary px-3 fw-semibold"
                        :disabled="saving"
                        @click="saveProgram"
                    >
                        {{ saving ? $gettext('Salvando...') : $gettext('Salvar Programa') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <playlist-picker-modal
        ref="$pickerModal"
        :playlists="allAvailablePlaylists"
    />
    <quick-create-playlist-modal
        ref="$quickCreateModal"
    />
    <media-browser-modal
        ref="$mediaBrowserModal"
        :mode="mediaBrowseMode"
        :title="mediaBrowseMode === 'folder' ? $gettext('Escolher Diretório de Mídia') : $gettext('Escolher Arquivo de Áudio')"
        :confirm-label="$gettext('Selecionar')"
        @select="onStageMediaSelected"
    />
</template>

<script setup lang="ts">
import { computed, ref, useTemplateRef } from "vue";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import MediaBrowserModal from "~/components/Stations/Common/MediaBrowserModal.vue";
import PlaylistPickerModal from "~/components/Stations/Playlists/PlaylistPickerModal.vue";
import QuickCreatePlaylistModal from "~/components/Stations/Playlists/QuickCreatePlaylistModal.vue";
import { useStationData } from "~/functions/useStationQuery.ts";
import AiProgramSettings from "~/components/Stations/AiProgramSettings.vue";
import { useAxios } from "~/vendor/axios.ts";
import { useTranslate } from "~/vendor/gettext.ts";

interface RecordedStage {
    source_type: "none" | "playlist" | "file" | "folder";
    playlist_id: number;
    media_path: string;
    folder: string;
    order: "shuffle" | "random" | "sequential";
}

interface InsertionItem {
    source_type: "playlist" | "file" | "folder";
    playlist_id: number;
    media_path: string;
    folder: string;
    rule: "songs" | "minutes" | "hourly" | "once";
    every: number;
}

interface ScheduleSlot {
    start: string;
    end: string;
    days: number[];
}

const props = defineProps<{
    playlists: any[];
}>();

const emit = defineEmits<{
    (e: "saved"): void;
}>();

const station = useStationData();
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { $gettext } = useTranslate();

const visible = ref(false);
const saving = ref(false);
const editId = ref<number | null>(null);
const aiProgramSettings = ref<any>(null);
const mode = ref<"composed" | "recorded">("composed");
const name = ref("");
const scheduleSlots = ref<ScheduleSlot[]>([
    { start: "22:00", end: "23:59", days: [] },
]);
const mainPlaylistId = ref<number>(0);
const introPlaylistId = ref<number>(0);
const outroPlaylistId = ref<number>(0);
const insertions = ref<InsertionItem[]>([]);
const extraMusicSources = ref<InsertionItem[]>([]);
const requestPolicy = ref<"all" | "program_only" | "disabled">("all");

const makeDefaultStage = (
    source_type: RecordedStage["source_type"],
    order: RecordedStage["order"],
): RecordedStage => ({
    source_type,
    playlist_id: 0,
    media_path: "",
    folder: "",
    order,
});

const scheduleMode = ref<"range" | "hourly" | "every_x_hours">("range");
const recurrence = ref({
    every_hours: 2,
    start_minute: 0,
    duration_minutes: 30,
    active_start: "08:00",
    active_end: "22:00",
    days: [] as number[],
});

const toggleRecurrenceDay = (dayVal: number) => {
    const idx = recurrence.value.days.indexOf(dayVal);
    if (idx >= 0) {
        recurrence.value.days.splice(idx, 1);
    } else {
        recurrence.value.days.push(dayVal);
    }
};

const recordedIntro = ref<RecordedStage>(makeDefaultStage("none", "random"));
const recordedMain = ref<RecordedStage>(makeDefaultStage("playlist", "sequential"));
const recordedOutro = ref<RecordedStage>(makeDefaultStage("none", "random"));

const composedIntro = ref<RecordedStage>(makeDefaultStage("playlist", "random"));
const composedMain = ref<RecordedStage>(makeDefaultStage("playlist", "random"));
const composedOutro = ref<RecordedStage>(makeDefaultStage("playlist", "random"));

const recordedStageCards = computed(() => [
    { key: "intro" as const, title: "1. 🎬 " + $gettext("Abertura"), required: false, model: recordedIntro },
    { key: "main" as const, title: "2. 🎙️ " + $gettext("Conteúdo Principal"), required: true, model: recordedMain },
    { key: "outro" as const, title: "3. 🏁 " + $gettext("Encerramento"), required: false, model: recordedOutro },
]);

const composedStageCards = computed(() => [
    { key: "intro" as const, title: "1. 🎬 " + $gettext("Vinheta de Abertura"), required: false, model: composedIntro },
    { key: "main" as const, title: "2. 🎵 " + $gettext("Músicas / Conteúdo do Programa"), required: false, model: composedMain },
    { key: "outro" as const, title: "3. 🏁 " + $gettext("Vinheta de Encerramento"), required: false, model: composedOutro },
]);

const $mediaBrowserModal = useTemplateRef("$mediaBrowserModal");
const mediaBrowseMode = ref<"file" | "folder">("file");
const activeMediaTarget = ref<"recorded" | "composed">("recorded");
const activeMediaStage = ref<"intro" | "main" | "outro">("main");

const getStageRef = (key: "intro" | "main" | "outro", target: "recorded" | "composed" = "recorded") => {
    if (target === "composed") {
        if (key === "intro") return composedIntro;
        if (key === "outro") return composedOutro;
        return composedMain;
    }
    if (key === "intro") return recordedIntro;
    if (key === "outro") return recordedOutro;
    return recordedMain;
};

const openStageMediaPicker = (key: "intro" | "main" | "outro", browseMode: "file" | "folder") => {
    activeMediaTarget.value = "recorded";
    activeMediaStage.value = key;
    mediaBrowseMode.value = browseMode;
    const st = getStageRef(key, "recorded").value;
    $mediaBrowserModal.value?.open(browseMode === "folder" ? (st.folder || null) : (st.media_path || null));
};

const openComposedStageMediaPicker = (key: "intro" | "main" | "outro", browseMode: "file" | "folder") => {
    activeMediaTarget.value = "composed";
    activeMediaStage.value = key;
    mediaBrowseMode.value = browseMode;
    const st = getStageRef(key, "composed").value;
    $mediaBrowserModal.value?.open(browseMode === "folder" ? (st.folder || null) : (st.media_path || null));
};

const activeSubSourceTarget = ref<{ list: "insertions" | "extraMusic"; idx: number } | null>(null);

const openSubSourceMediaPicker = (
    list: "insertions" | "extraMusic",
    idx: number,
    browseMode: "file" | "folder",
) => {
    activeSubSourceTarget.value = { list, idx };
    mediaBrowseMode.value = browseMode;
    const arr = list === "insertions" ? insertions.value : extraMusicSources.value;
    const item = arr[idx];
    $mediaBrowserModal.value?.open(
        browseMode === "folder" ? (item?.folder || null) : (item?.media_path || null),
    );
};

const onStageMediaSelected = (selectedPath: string) => {
    if (activeSubSourceTarget.value) {
        const { list, idx } = activeSubSourceTarget.value;
        const arr = list === "insertions" ? insertions.value : extraMusicSources.value;
        const item = arr[idx];
        if (item) {
            if (mediaBrowseMode.value === "folder") {
                item.folder = selectedPath;
            } else {
                item.media_path = selectedPath;
            }
        }
        activeSubSourceTarget.value = null;
        return;
    }
    const st = getStageRef(activeMediaStage.value, activeMediaTarget.value).value;
    if (mediaBrowseMode.value === "folder") {
        st.folder = selectedPath;
    } else {
        st.media_path = selectedPath;
    }
};

const pickComposedStagePlaylist = async (key: "intro" | "main" | "outro") => {
    const titles = {
        intro: $gettext("Selecionar Playlist de Abertura"),
        main: $gettext("Selecionar Playlist de Músicas do Programa"),
        outro: $gettext("Selecionar Playlist de Encerramento"),
    };
    const st = getStageRef(key, "composed").value;
    const picked = await $pickerModal.value?.open(titles[key]);
    if (picked) {
        st.playlist_id = picked.id;
        if (key === "intro") introPlaylistId.value = picked.id;
        else if (key === "outro") outroPlaylistId.value = picked.id;
        else mainPlaylistId.value = picked.id;
    }
};

const pickStagePlaylist = async (key: "intro" | "main" | "outro") => {
    const titles = {
        intro: $gettext("Selecionar Playlist de Abertura"),
        main: $gettext("Selecionar Playlist do Conteúdo Principal"),
        outro: $gettext("Selecionar Playlist de Encerramento"),
    };
    const st = getStageRef(key).value;
    const picked = await $pickerModal.value?.open(titles[key]);
    if (picked) {
        st.playlist_id = picked.id;
        if (key === "main") {
            mainPlaylistId.value = picked.id;
        }
    }
};

const dayOptions = [
    { val: 1, label: "Seg" },
    { val: 2, label: "Ter" },
    { val: 3, label: "Qua" },
    { val: 4, label: "Qui" },
    { val: 5, label: "Sex" },
    { val: 6, label: "Sáb" },
    { val: 7, label: "Dom" },
];

const $pickerModal = useTemplateRef("$pickerModal");
const $quickCreateModal = useTemplateRef("$quickCreateModal");
const newlyCreatedPlaylists = ref<any[]>([]);

const allAvailablePlaylists = computed(() => [
    ...newlyCreatedPlaylists.value,
    ...(props.playlists ?? []),
]);

const playlistLabel = (id: number): string => {
    const found = allAvailablePlaylists.value.find((p) => Number(p.id) === Number(id));
    if (!found) return `#${id}`;
    return `${found.name} (${found.num_songs ?? 0})`;
};

const pickForSlot = async (slot: "intro" | "outro" | "main" | "recorded") => {
    const cat = slot === "intro" || slot === "outro" ? "jingle" : slot === "recorded" ? "program" : "music";
    const titleMap = {
        intro: $gettext("Selecionar Vinheta de Abertura"),
        outro: $gettext("Selecionar Vinheta de Encerramento"),
        main: $gettext("Selecionar Playlist de Músicas"),
        recorded: $gettext("Selecionar Playlist de Episódios"),
    };
    const picked = await $pickerModal.value?.open(titleMap[slot], cat);
    if (!picked) return;
    if (slot === "intro") introPlaylistId.value = picked.id;
    else if (slot === "outro") outroPlaylistId.value = picked.id;
    else mainPlaylistId.value = picked.id;
};

const createForSlot = async (slot: "intro" | "outro" | "main" | "recorded") => {
    const progName = name.value.trim();
    const cat = slot === "intro" || slot === "outro" ? "jingle" : slot === "recorded" ? "program" : "music";
    const suggested =
        slot === "intro"
            ? progName ? `Abertura - ${progName}` : ""
            : slot === "outro"
              ? progName ? `Encerramento - ${progName}` : ""
              : progName;
    const created = await $quickCreateModal.value?.open(suggested, cat);
    if (!created) return;
    newlyCreatedPlaylists.value.unshift(created);
    if (slot === "intro") introPlaylistId.value = created.id;
    else if (slot === "outro") outroPlaylistId.value = created.id;
    else mainPlaylistId.value = created.id;
};

const pickForInsertion = async (idx: number) => {
    const picked = await $pickerModal.value?.open($gettext("Selecionar Inserção"), "jingle");
    if (picked && insertions.value[idx]) {
        insertions.value[idx].playlist_id = picked.id;
    }
};

const createForInsertion = async (idx: number) => {
    const progName = name.value.trim();
    const created = await $quickCreateModal.value?.open(progName ? `Vinhetas - ${progName}` : "", "jingle");
    if (created && insertions.value[idx]) {
        newlyCreatedPlaylists.value.unshift(created);
        insertions.value[idx].playlist_id = created.id;
    }
};

const addExtraMusicSource = () => {
    extraMusicSources.value.push({
        source_type: "playlist",
        playlist_id: 0,
        media_path: "",
        folder: "",
        rule: "songs",
        every: 2,
    });
};

const pickForExtraMusic = async (idx: number) => {
    const picked = await $pickerModal.value?.open($gettext("Selecionar Fonte Extra de Música"), "music");
    if (picked && extraMusicSources.value[idx]) {
        extraMusicSources.value[idx].playlist_id = picked.id;
    }
};

const createForExtraMusic = async (idx: number) => {
    const progName = name.value.trim();
    const created = await $quickCreateModal.value?.open(progName ? `Músicas - ${progName}` : "", "music");
    if (created && extraMusicSources.value[idx]) {
        newlyCreatedPlaylists.value.unshift(created);
        extraMusicSources.value[idx].playlist_id = created.id;
    }
};

const canSave = computed(() => {
    if (!name.value.trim()) return false;
    if (scheduleSlots.value.length === 0) return false;
    if (mode.value === "composed") {
        return introPlaylistId.value > 0 && outroPlaylistId.value > 0;
    }
    return true;
});

const addScheduleSlot = () => {
    scheduleSlots.value.push({ start: "14:00", end: "15:00", days: [] });
};

const toggleSlotDay = (slot: ScheduleSlot, d: number) => {
    if (slot.days.includes(d)) {
        slot.days = slot.days.filter((x) => x !== d);
    } else {
        slot.days = [...slot.days, d].sort();
    }
};

const addInsertion = () => {
    insertions.value.push({
        source_type: "playlist",
        playlist_id: 0,
        media_path: "",
        folder: "",
        rule: "songs",
        every: 3,
    });
};

const hhmmToStr = (hhmm?: number, fallback?: string): string => {
    if (hhmm == null && fallback) {
        return fallback;
    }
    const val = Number(hhmm ?? 0);
    const h = String(Math.floor(val / 100)).padStart(2, "0");
    const m = String(val % 100).padStart(2, "0");
    return `${h}:${m}`;
};

const strToHhmm = (str: string): number => {
    const [h, m] = (str || "00:00").split(":").map((n) => parseInt(n, 10) || 0);
    return h * 100 + m;
};

const loadAiProgramSettings = async (id: string | number) => {
    aiProgramSettings.value = null;
    try {
        const { data } = await axios.get(`/api/station/${station.value.id}/ai-announcers`);
        aiProgramSettings.value = data?.program_settings?.[String(id)] ?? null;
    } catch {
        aiProgramSettings.value = null;
    }
};

const open = (existing?: any) => {
    if (existing) {
        const cfg = existing.program_config || {};
        editId.value = existing.id;
        void loadAiProgramSettings(existing.id);
        mode.value = cfg.mode === "recorded" ? "recorded" : "composed";
        name.value = existing.name || "";
        mainPlaylistId.value = existing.id;
        requestPolicy.value =
            cfg.request_policy === "program_only" || cfg.request_policy === "disabled"
                ? cfg.request_policy
                : "all";
        const rawSlots = Array.isArray(cfg.schedules) && cfg.schedules.length > 0
            ? cfg.schedules
            : Array.isArray(existing.schedule_items) && existing.schedule_items.length > 0
              ? existing.schedule_items
              : [{ start_time: cfg.start_time ?? 2200, end_time: cfg.end_time ?? 2359, days: cfg.days ?? [] }];
        scheduleSlots.value = rawSlots.map((s: any) => ({
            start: hhmmToStr(s.start_time ?? 2200),
            end: hhmmToStr(s.end_time ?? 2359),
            days: Array.isArray(s.days) ? [...s.days] : [],
        }));
        introPlaylistId.value = Number(cfg.intro_playlist_id ?? 0);
        outroPlaylistId.value = Number(cfg.outro_playlist_id ?? 0);
        const parseSubSource = (i: any, defaultEvery: number): InsertionItem => ({
            source_type: i?.source_type === "file" || i?.source_type === "folder" ? i.source_type : "playlist",
            playlist_id: Number(i?.playlist_id ?? 0),
            media_path: String(i?.media_path ?? ""),
            folder: String(i?.folder ?? ""),
            rule:
                i?.rule === "minutes" || i?.rule === "hourly" || i?.rule === "once"
                    ? i.rule
                    : "songs",
            every: Number(i?.every ?? defaultEvery),
        });
        insertions.value = Array.isArray(cfg.insertions)
            ? cfg.insertions.map((i: any) => parseSubSource(i, 3))
            : [];
        extraMusicSources.value = Array.isArray(cfg.extra_music_sources)
            ? cfg.extra_music_sources.map((i: any) => parseSubSource(i, 2))
            : [];
        scheduleMode.value = cfg.schedule_mode === "hourly" || cfg.schedule_mode === "every_x_hours" ? cfg.schedule_mode : "range";
        if (cfg.recurrence) {
            recurrence.value = {
                every_hours: Number(cfg.recurrence.every_hours ?? 2),
                start_minute: Number(cfg.recurrence.start_minute ?? 0),
                duration_minutes: Number(cfg.recurrence.duration_minutes ?? 30),
                active_start: hhmmToStr(cfg.recurrence.active_start, "08:00"),
                active_end: hhmmToStr(cfg.recurrence.active_end, "22:00"),
                days: Array.isArray(cfg.recurrence.days) ? cfg.recurrence.days.map(Number) : [],
            };
        }
        const parseOrder = (val: any, defOrder: RecordedStage["order"]): RecordedStage["order"] =>
            val === "sequential" || val === "random" || val === "shuffle" ? val : defOrder;
        const existingMainOrder = parseOrder(existing.order, "shuffle");
        const parseStage = (raw: any, defType: RecordedStage["source_type"], defOrder: RecordedStage["order"], fallbackPlId = 0): RecordedStage => ({
            source_type: raw?.source_type ?? defType,
            playlist_id: Number(raw?.playlist_id ?? fallbackPlId),
            media_path: String(raw?.media_path ?? ""),
            folder: String(raw?.folder ?? ""),
            order: parseOrder(raw?.order, defOrder),
        });
        recordedIntro.value = parseStage(cfg.recorded_intro, "none", "shuffle");
        recordedMain.value = parseStage(cfg.recorded_main, "playlist", "sequential", Number(existing.id ?? 0));
        recordedOutro.value = parseStage(cfg.recorded_outro, "none", "shuffle");
        composedIntro.value = parseStage(cfg.composed_intro, "playlist", "shuffle", Number(cfg.intro_playlist_id ?? 0));
        composedMain.value = {
            ...parseStage(cfg.composed_main, "playlist", existingMainOrder, Number(existing.id ?? 0)),
            order: existingMainOrder,
        };
        composedOutro.value = parseStage(cfg.composed_outro, "playlist", "shuffle", Number(cfg.outro_playlist_id ?? 0));
    } else {
        editId.value = null;
        aiProgramSettings.value = null;
        mode.value = "composed";
        name.value = "";
        mainPlaylistId.value = 0;
        requestPolicy.value = "all";
        scheduleMode.value = "range";
        recurrence.value = { every_hours: 2, start_minute: 0, duration_minutes: 30, active_start: "08:00", active_end: "22:00", days: [] };
        scheduleSlots.value = [{ start: "22:00", end: "23:59", days: [] }];
        introPlaylistId.value = 0;
        outroPlaylistId.value = 0;
        insertions.value = [];
        extraMusicSources.value = [];
        recordedIntro.value = makeDefaultStage("none", "shuffle");
        recordedMain.value = makeDefaultStage("playlist", "sequential");
        recordedOutro.value = makeDefaultStage("none", "shuffle");
        composedIntro.value = makeDefaultStage("playlist", "shuffle");
        composedMain.value = makeDefaultStage("playlist", "shuffle");
        composedOutro.value = makeDefaultStage("playlist", "random");
    }
    visible.value = true;
};

const close = () => {
    visible.value = false;
};

const stageHasSource = (st: RecordedStage): boolean => {
    if (st.source_type === "playlist") return st.playlist_id > 0;
    if (st.source_type === "file") return Boolean(st.media_path);
    if (st.source_type === "folder") return Boolean(st.folder);
    return false;
};

const saveProgram = async () => {
    if (!station.value?.id) return;
    if (!name.value.trim()) {
        notifyError($gettext("Preencha o Nome do Programa antes de salvar."));
        return;
    }
    if (scheduleMode.value === "range" && scheduleSlots.value.length === 0) {
        notifyError($gettext("Adicione pelo menos um horário para o programa."));
        return;
    }
    if (mode.value === "composed") {
        // Intro and Outro jingles are optional in composed programs.
    } else {
        const rm = recordedMain.value;
        if (
            (rm.source_type === "playlist" && rm.playlist_id <= 0 && mainPlaylistId.value <= 0) ||
            (rm.source_type === "file" && !rm.media_path) ||
            (rm.source_type === "folder" && !rm.folder)
        ) {
            notifyError($gettext("Selecione a fonte do Conteúdo Principal antes de salvar."));
            return;
        }
    }
    saving.value = true;
    try {
        const mappedSchedules = scheduleSlots.value.map((slot) => ({
            start_time: strToHhmm(slot.start),
            end_time: strToHhmm(slot.end),
            days: slot.days,
        }));
        // When editing an existing program, main_playlist_id must remain the
        // program playlist. The selected source playlist is only the music
        // source and must never replace/convert the program playlist.
        const resolvedMainId = mainPlaylistId.value > 0
            ? mainPlaylistId.value
            : (mode.value === "recorded" && recordedMain.value.source_type === "playlist"
                ? (recordedMain.value.playlist_id || mainPlaylistId.value)
                : (mode.value === "composed" && composedMain.value.source_type === "playlist"
                    ? (composedMain.value.playlist_id || mainPlaylistId.value)
                    : mainPlaylistId.value));
        const { data } = await axios.post(`/api/station/${station.value.id}/programs`, {
            mode: mode.value,
            name: name.value.trim(),
            main_playlist_id: resolvedMainId,
            request_policy: requestPolicy.value,
            schedule_mode: scheduleMode.value,
            recurrence: {
                every_hours: recurrence.value.every_hours,
                start_minute: recurrence.value.start_minute,
                duration_minutes: recurrence.value.duration_minutes,
                active_start: strToHhmm(recurrence.value.active_start),
                active_end: strToHhmm(recurrence.value.active_end),
                days: recurrence.value.days,
            },
            schedules: mappedSchedules,
            intro_playlist_id: composedIntro.value.source_type === "playlist" ? composedIntro.value.playlist_id : 0,
            outro_playlist_id: composedOutro.value.source_type === "playlist" ? composedOutro.value.playlist_id : 0,
            insertions: insertions.value.filter(
                (i) =>
                    (i.source_type === "playlist" && i.playlist_id > 0) ||
                    (i.source_type === "file" && Boolean(i.media_path)) ||
                    (i.source_type === "folder" && Boolean(i.folder)),
            ),
            extra_music_sources: extraMusicSources.value.filter(
                (i) =>
                    (i.source_type === "playlist" && i.playlist_id > 0) ||
                    (i.source_type === "file" && Boolean(i.media_path)) ||
                    (i.source_type === "folder" && Boolean(i.folder)),
            ),
            recorded_intro: recordedIntro.value,
            recorded_main: recordedMain.value,
            recorded_outro: recordedOutro.value,
            composed_intro: composedIntro.value,
            composed_main: composedMain.value,
            composed_outro: composedOutro.value,
        });
        notifySuccess(data.message || $gettext("Programa salvo com sucesso!"));
        emit("saved");
        close();
    } catch (err: any) {
        notifyError(err?.response?.data?.message || $gettext("Erro ao salvar programa."));
    } finally {
        saving.value = false;
    }
};

defineExpose({ open, close });
</script>
