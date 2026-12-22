<template>
    <div class="d-flex flex-column gap-3 mcast-website-admin">
        <div class="card">
            <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <h2 class="card-title mb-0">🌐 {{ $gettext('Station Website') }}</h2>
                    <div class="small text-body-secondary">
                        {{ $gettext('Edit appearance, layout, pages, blog, and publish locally or to an external server (FTP/FTPS).') }}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a
                        v-if="localUrl"
                        :href="localUrl"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-sm btn-outline-primary"
                    >
                        👁️ {{ $gettext('Open Preview') }}
                    </a>
                    <button
                        type="button"
                        class="btn btn-sm btn-primary"
                        :disabled="busy"
                        @click="publishSite"
                    >
                        <span v-if="busy">⏳ {{ $gettext('Publishing…') }}</span>
                        <span v-else>🚀 {{ config.hosting.mode === 'external' ? $gettext('Publish / Sync') : $gettext('Save & Publish Locally') }}</span>
                    </button>
                </div>
            </div>
            <div class="card-body pt-2 pb-2">
                <ul class="nav nav-pills gap-1">
                    <li v-for="t in tabs" :key="t.id" class="nav-item">
                        <button
                            type="button"
                            class="nav-link btn-sm"
                            :class="{ active: activeTab === t.id }"
                            @click="activeTab = t.id"
                        >
                            {{ t.label }}
                        </button>
                    </li>
                </ul>
                <div
                    v-if="publishStatus"
                    class="alert d-flex align-items-center justify-content-between gap-2 mt-2 mb-0 py-2 px-3 small"
                    :class="publishStatusKind"
                    role="status"
                >
                    <div class="d-flex align-items-center gap-2">
                        <span v-if="busy" class="spinner-border spinner-border-sm" aria-hidden="true" />
                        <span>{{ publishStatus }}</span>
                    </div>
                    <button
                        v-if="!busy"
                        type="button"
                        class="btn-close btn-close-sm"
                        aria-label="Fechar"
                        @click="publishStatus = ''"
                    />
                </div>
            </div>
        </div>

        <!-- TAB 1: APARÊNCIA & IDENTIDADE -->
        <div v-if="activeTab === 'appearance'" class="card">
            <div class="card-body d-flex flex-column gap-3">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ $gettext('Site Name') }}</label>
                        <input v-model="config.site_name" type="text" class="form-control">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ $gettext('Slogan') }}</label>
                        <input v-model="config.slogan" type="text" class="form-control">
                    </div>
                </div>

                <div>
                    <label class="form-label fw-semibold">{{ $gettext('Theme & Visual Layout (12 options — live preview)') }}</label>
                    <div class="row g-3">
                        <div v-for="th in themes" :key="th.id" class="col-md-4">
                            <button
                                type="button"
                                class="w-100 text-start p-2 rounded-3 border overflow-hidden"
                                :class="config.theme === th.id ? 'border-primary bg-primary bg-opacity-10' : 'border-secondary-subtle bg-transparent'"
                                @click="config.theme = th.id"
                            >
                                <!-- Live miniature iframe preview of the real site -->
                                <div
                                    class="rounded-2 mb-2 border position-relative overflow-hidden"
                                    :style="{ height: '155px', background: th.previewMode === 'light' ? '#f8fafc' : '#070b14' }"
                                >
                                    <iframe
                                        v-if="localUrl"
                                        :src="`${localUrl.replace(/\/+$/, '')}/preview-${th.id}.html`"
                                        tabindex="-1"
                                        loading="lazy"
                                        style="width: 1200px; height: 640px; border: 0; transform: scale(0.27); transform-origin: top left; pointer-events: none;"
                                    />
                                </div>
                                <div class="px-1">
                                    <div class="fw-bold">{{ th.name }}</div>
                                    <div class="small text-body-secondary">{{ th.desc }}</div>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="border rounded-3 p-3 d-flex flex-column gap-2">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <label class="form-label fw-semibold mb-0">🎨 Paleta de Cores do Tema</label>
                        <div class="d-flex flex-wrap gap-1">
                            <button
                                v-for="p in colorPresets"
                                :key="p.name"
                                type="button"
                                class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                                @click="applyColorPreset(p)"
                            >
                                <span :style="{ width: '10px', height: '10px', borderRadius: '50%', background: p.accent, display: 'inline-block' }" />
                                {{ p.name }}
                            </button>
                        </div>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ $gettext('Primary Color') }}</label>
                            <input v-model="config.accent_color" type="color" class="form-control form-control-color w-100">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">{{ $gettext('Secondary Color') }}</label>
                            <input v-model="config.secondary_color" type="color" class="form-control form-control-color w-100">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">Fundo — Noite</label>
                            <input v-model="config.bg_dark" type="color" class="form-control form-control-color w-100">
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label small">Fundo — Dia</label>
                            <input v-model="config.bg_light" type="color" class="form-control form-control-color w-100">
                        </div>
                    </div>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">{{ $gettext('Default Day / Night Mode') }}</label>
                        <select v-model="config.color_mode" class="form-select">
                            <option value="dark">🌙 Noite (Escuro)</option>
                            <option value="light">☀️ Dia (Claro)</option>
                            <option value="auto">{{ $gettext('🖥️ Automatic (System)') }}</option>
                        </select>
                    </div>
                    <div class="col-md-7">
                        <div class="form-check form-switch mb-2">
                            <input
                                id="visitor-toggle"
                                v-model="config.allow_visitor_mode_toggle"
                                class="form-check-input"
                                type="checkbox"
                            >
                            <label class="form-check-label" for="visitor-toggle">
                                Permitir que o ouvinte alterne Dia / Noite no site
                            </label>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label fw-semibold">{{ $gettext('Station Logo (Header & OpenGraph)') }}</label>
                        <div class="d-flex align-items-center gap-3 flex-wrap p-3 border rounded">
                            <img
                                v-if="config.logo_dark || config.logo_light"
                                :src="mediaPreviewUrl(config.logo_dark || config.logo_light)"
                                :alt="$gettext('Station logo')"
                                style="height:56px;max-width:180px;object-fit:contain;border-radius:8px;background:rgba(127,127,127,0.12);padding:4px;"
                            >
                            <div
                                v-else
                                class="d-flex align-items-center justify-content-center border rounded text-muted small"
                                style="width:120px;height:56px;"
                            >
                                {{ $gettext('No logo') }}
                            </div>
                            <div class="d-flex flex-column gap-1">
                                <div class="d-flex gap-2 flex-wrap align-items-center">
                                    <label class="btn btn-sm btn-outline-primary mb-0">
                                        {{ $gettext('Upload Logo') }}
                                        <input type="file" accept="image/*" class="d-none" @change="uploadSiteLogo">
                                    </label>
                                    <button
                                        v-if="config.logo_dark || config.logo_light"
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        @click="removeSiteLogo"
                                    >
                                        {{ $gettext('Remove') }}
                                    </button>
                                    <div class="d-flex align-items-center gap-1 ms-2">
                                        <label class="small text-muted mb-0">{{ $gettext('Header (px):') }}</label>
                                        <input v-model.number="config.logo_header_height" type="number" min="20" max="96" class="form-control form-control-sm" style="width:74px;">
                                    </div>
                                    <div class="d-flex align-items-center gap-1">
                                        <label class="small text-muted mb-0">{{ $gettext('Hero (px):') }}</label>
                                        <input v-model.number="config.logo_hero_height" type="number" min="32" max="180" class="form-control form-control-sm" style="width:78px;">
                                    </div>
                                </div>
                                <small class="text-muted">
                                    {{ $gettext('Appears at the top of the website and is automatically used as the OpenGraph share image (WhatsApp/social media) if no specific OG image is set.') }}
                                </small>
                                <div class="d-flex align-items-center gap-2 flex-wrap mt-2 pt-2 border-top">
                                    <label class="small fw-semibold mb-0">{{ $gettext('Station Chat Profile Photo:') }}</label>
                                    <select v-model="config.chat_station_avatar_mode" class="form-select form-select-sm" style="width:auto;">
                                        <option value="logo">{{ $gettext('Use station logo') }}</option>
                                        <option value="custom">{{ $gettext('Upload another photo') }}</option>
                                    </select>
                                    <template v-if="config.chat_station_avatar_mode === 'custom'">
                                        <img
                                            v-if="config.chat_station_avatar"
                                            :src="mediaPreviewUrl(config.chat_station_avatar)"
                                            :alt="$gettext('Chat avatar')"
                                            style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:1px solid rgba(127,127,127,0.3);"
                                        >
                                        <label class="btn btn-sm btn-outline-secondary mb-0">
                                            {{ $gettext('Upload Photo') }}
                                            <input type="file" accept="image/*" class="d-none" @change="uploadChatStationAvatar">
                                        </label>
                                        <button v-if="config.chat_station_avatar" type="button" class="btn btn-sm btn-outline-danger" @click="removeChatStationAvatar">
                                            {{ $gettext('Remove') }}
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ $gettext('Footer Text') }}</label>
                        <input v-model="config.footer_text" type="text" class="form-control">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ $gettext('Footer Alignment') }}</label>
                        <select v-model="config.footer_align" class="form-select">
                            <option value="left">{{ $gettext('Left') }}</option>
                            <option value="center">{{ $gettext('Center') }}</option>
                            <option value="right">{{ $gettext('Right') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">{{ $gettext('Extra Listeners (public)') }}</label>
                        <input v-model.number="config.extra_listeners" type="number" min="0" max="10000" class="form-control">
                        <small class="text-muted">{{ $gettext('Added to public counter (+10 default; 0 = real).') }}</small>
                    </div>
                </div>

                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ $gettext('Android App Link (APK or Google Play)') }}</label>
                        <input v-model="config.android_app_url" type="url" class="form-control" :placeholder="$gettext('https://... or Google Play Store link')">
                        <small class="text-muted">{{ $gettext('Optional. If empty, uses PWA installation on Android.') }}</small>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ $gettext('iOS App Link (App Store)') }}</label>
                        <input v-model="config.ios_app_url" type="url" class="form-control" placeholder="https://apps.apple.com/...">
                        <small class="text-muted">{{ $gettext('Optional. If empty, guides users to install as Web App in Safari.') }}</small>
                    </div>
                </div>

                <div class="d-flex flex-column gap-3 mt-2">
                    <div>
                        <label class="form-label fw-semibold mb-2">{{ $gettext('Schedule Icon Style') }}</label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="(config.schedule_icon_style || 'minimal_line') === 'minimal_line' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_icon_style = 'minimal_line'"
                                >
                                    <div class="p-2 rounded-2 d-flex align-items-center justify-content-between" style="background:#0b1120; color:#e2e8f0; border:1px solid rgba(255,255,255,0.08);">
                                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill" style="background:rgba(245,158,11,0.16); color:#f59e0b; font-size:0.68rem; font-weight:700;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M12 2v4"/><path d="m4.93 10.93 2.83 2.83"/><path d="M2 18h20"/><path d="m19.07 10.93-2.83 2.83"/><path d="M16 18a4 4 0 0 0-8 0"/></svg>
                                            {{ $gettext('MORNING') }}
                                        </span>
                                        <span class="d-inline-flex align-items-center gap-1" style="font-size:0.72rem; font-weight:700;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>
                                            05:00 – 12:00
                                        </span>
                                    </div>
                                    <div class="small fw-semibold">Minimal Line SVG <span class="badge text-bg-primary ms-1">{{ $gettext('Default') }}</span></div>
                                </button>
                            </div>
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="config.schedule_icon_style === 'broadcast_led' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_icon_style = 'broadcast_led'"
                                >
                                    <div class="p-2 rounded-2 d-flex align-items-center justify-content-between" style="background:#0b1120; color:#e2e8f0; border:1px solid rgba(255,255,255,0.08);">
                                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill" style="background:rgba(245,158,11,0.16); color:#f59e0b; font-size:0.68rem; font-weight:700;">
                                            <span style="width:7px;height:7px;border-radius:50%;background:#f59e0b;box-shadow:0 0 8px #f59e0b;display:inline-block;" />
                                            {{ $gettext('MORNING') }}
                                        </span>
                                        <span class="d-inline-flex align-items-center gap-1" style="font-size:0.72rem; font-weight:700;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>
                                            05:00 – 12:00
                                        </span>
                                    </div>
                                    <div class="small fw-semibold">{{ $gettext('Broadcast LED (FM Studio)') }}</div>
                                </button>
                            </div>
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="config.schedule_icon_style === 'duotone_glass' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_icon_style = 'duotone_glass'"
                                >
                                    <div class="p-2 rounded-2 d-flex align-items-center justify-content-between" style="background:#0b1120; color:#e2e8f0; border:1px solid rgba(255,255,255,0.08);">
                                        <span class="d-inline-flex align-items-center gap-1 px-2 py-1 rounded-pill" style="background:rgba(168,85,247,0.18); color:#a855f7; font-size:0.68rem; font-weight:700;">
                                            <svg width="13" height="13" viewBox="0 0 24 24"><path fill="currentColor" fill-opacity="0.28" stroke="currentColor" stroke-width="1.9" d="M20.354 15.354A9 9 0 0 1 8.646 3.646 9.003 9.003 0 0 0 12 21a9.003 9.003 0 0 0 8.354-5.646z"/></svg>
                                            {{ $gettext('NIGHT') }}
                                        </span>
                                        <span class="d-inline-flex align-items-center gap-1" style="font-size:0.72rem; font-weight:700;">
                                            <svg width="13" height="13" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="currentColor" fill-opacity="0.2" stroke="currentColor" stroke-width="1.9"/><path stroke="currentColor" stroke-width="1.9" d="M12 7v5l3 2"/></svg>
                                            18:00 – 22:00
                                        </span>
                                    </div>
                                    <div class="small fw-semibold">Duotone Glass SVG</div>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="form-label fw-semibold mb-2">{{ $gettext('Schedule Layout') }}</label>
                        <div class="row g-2">
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="(config.schedule_layout || 'daily_tabs') === 'daily_tabs' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_layout = 'daily_tabs'"
                                >
                                    <div class="p-2 rounded-2 d-flex flex-column gap-1" style="background:#0b1120; border:1px solid rgba(255,255,255,0.08); height:74px;">
                                        <div class="d-flex gap-1">
                                            <span class="px-2 rounded-pill" style="background:#ff5a1f; color:#fff; font-size:0.55rem; font-weight:700;">{{ $gettext('Today') }}</span>
                                            <span class="px-1 rounded-pill" style="background:#1e293b; color:#94a3b8; font-size:0.55rem;">{{ $gettext('Mon–Fri') }}</span>
                                            <span class="px-1 rounded-pill" style="background:#1e293b; color:#94a3b8; font-size:0.55rem;">{{ $gettext('Sat') }}</span>
                                            <span class="px-1 rounded-pill" style="background:#1e293b; color:#94a3b8; font-size:0.55rem;">{{ $gettext('Sun') }}</span>
                                        </div>
                                        <div class="d-grid gap-1" style="grid-template-columns:1fr 1fr;">
                                            <div class="rounded-1" style="height:16px; background:#111827; border-left:2px solid #f59e0b;" />
                                            <div class="rounded-1" style="height:16px; background:#111827; border-left:2px solid #ff5a1f;" />
                                            <div class="rounded-1" style="height:16px; background:#111827; border-left:2px solid #a855f7;" />
                                            <div class="rounded-1" style="height:16px; background:#111827; border-left:2px solid #6366f1;" />
                                        </div>
                                    </div>
                                    <div class="small fw-semibold">{{ $gettext('Daily Tabs') }} <span class="badge text-bg-primary ms-1">{{ $gettext('Default') }}</span></div>
                                </button>
                            </div>
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="config.schedule_layout === 'sections' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_layout = 'sections'"
                                >
                                    <div class="p-2 rounded-2 d-flex flex-column gap-1" style="background:#0b1120; border:1px solid rgba(255,255,255,0.08); height:74px;">
                                        <div style="font-size:0.5rem; color:#94a3b8; font-weight:700;">{{ $gettext('MAIN SCHEDULE') }}</div>
                                        <div class="d-grid gap-1" style="grid-template-columns:1fr 1fr;">
                                            <div class="rounded-1" style="height:12px; background:#111827; border-left:2px solid #ff5a1f;" />
                                            <div class="rounded-1" style="height:12px; background:#111827; border-left:2px solid #f59e0b;" />
                                        </div>
                                        <div style="font-size:0.5rem; color:#a855f7; font-weight:700;">{{ $gettext('SPECIALS & SEGMENTS') }}</div>
                                        <div class="d-grid gap-1" style="grid-template-columns:1fr 1fr;">
                                            <div class="rounded-1" style="height:12px; background:#111827; border-left:2px solid #a855f7;" />
                                            <div class="rounded-1" style="height:12px; background:#111827; border-left:2px solid #6366f1;" />
                                        </div>
                                    </div>
                                    <div class="small fw-semibold">{{ $gettext('3 Clear Sections') }}</div>
                                </button>
                            </div>
                            <div class="col-md-4">
                                <button
                                    type="button"
                                    class="w-100 text-start p-2 rounded-3 border bg-body-tertiary d-flex flex-column gap-2"
                                    :class="config.schedule_layout === 'timeline_sidebar' ? 'border-primary border-2 shadow-sm' : ''"
                                    @click="config.schedule_layout = 'timeline_sidebar'"
                                >
                                    <div class="p-2 rounded-2 d-grid gap-2" style="background:#0b1120; border:1px solid rgba(255,255,255,0.08); height:74px; grid-template-columns:1.7fr 1fr;">
                                        <div class="d-flex flex-column gap-1 ps-1" style="border-left:2px solid #ff5a1f;">
                                            <div class="rounded-1" style="height:14px; background:#111827;" />
                                            <div class="rounded-1" style="height:14px; background:#111827;" />
                                            <div class="rounded-1" style="height:14px; background:#111827;" />
                                        </div>
                                        <div class="d-flex flex-column gap-1">
                                            <div class="rounded-1" style="height:24px; background:#1e1b4b; border:1px solid rgba(168,85,247,0.4);" />
                                            <div class="rounded-1" style="height:24px; background:#1f2937; border:1px solid rgba(245,158,11,0.35);" />
                                        </div>
                                    </div>
                                    <div class="small fw-semibold">{{ $gettext('24h Timeline + Sidebar') }}</div>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">
                        {{ $gettext('Save Appearance') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- TAB 2: HOME & LAYOUT -->
        <div v-if="activeTab === 'home'" class="card">
            <div class="card-body d-flex flex-column gap-3">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">{{ $gettext('Hero Title') }}</label>
                        <input v-model="config.hero_title" type="text" class="form-control">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label fw-semibold">{{ $gettext('Hero Subtitle') }}</label>
                        <input v-model="config.hero_subtitle" type="text" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fw-semibold">{{ $gettext('CTA Button') }}</label>
                        <input v-model="config.hero_cta_label" type="text" class="form-control">
                    </div>
                </div>

                <div>
                    <label class="form-label fw-semibold">{{ $gettext('Home Sections (enable/disable and reorder)') }}</label>
                    <div class="list-group">
                        <div
                            v-for="(blk, idx) in config.home_blocks"
                            :key="blk.id"
                            class="list-group-item d-flex align-items-center justify-content-between gap-2"
                        >
                            <div class="form-check form-switch mb-0">
                                <input :id="'blk-' + blk.id" v-model="blk.enabled" class="form-check-input" type="checkbox">
                                <label class="form-check-label fw-semibold" :for="'blk-' + blk.id">{{ blk.label }}</label>
                            </div>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary" :disabled="Number(idx) === 0" @click="moveBlock(Number(idx), -1)">↑</button>
                                <button type="button" class="btn btn-outline-secondary" :disabled="Number(idx) === config.home_blocks.length - 1" @click="moveBlock(Number(idx), 1)">↓</button>
                            </div>
                        </div>
                    </div>
                </div>

                <div>
                    <label class="form-label fw-semibold">Redes Sociais</label>
                    <div class="row g-2">
                        <div class="col-md-4"><input v-model="config.social.instagram" class="form-control form-control-sm" placeholder="Instagram URL"></div>
                        <div class="col-md-4"><input v-model="config.social.whatsapp" class="form-control form-control-sm" placeholder="WhatsApp URL"></div>
                        <div class="col-md-4"><input v-model="config.social.youtube" class="form-control form-control-sm" placeholder="YouTube URL"></div>
                        <div class="col-md-4"><input v-model="config.social.facebook" class="form-control form-control-sm" placeholder="Facebook URL"></div>
                        <div class="col-md-4"><input v-model="config.social.x" class="form-control form-control-sm" placeholder="X / Twitter URL"></div>
                        <div class="col-md-4"><input v-model="config.social.email" class="form-control form-control-sm" placeholder="E-mail de contato"></div>
                    </div>
                </div>

                <hr>
                <div v-if="config.team" class="d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="form-check form-switch mb-0">
                            <input id="team-enabled" v-model="config.team.enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label fw-semibold" for="team-enabled">{{ $gettext('Team Section on Home') }}</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="config.team.members.push({ name: '', role: '', bio: '', photo: '', enabled: true })">{{ $gettext('+ Member') }}</button>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4"><input v-model="config.team.eyebrow" class="form-control form-control-sm" :placeholder="$gettext('Eyebrow text above title')"></div>
                        <div class="col-md-4"><input v-model="config.team.title" class="form-control form-control-sm" :placeholder="$gettext('Title (e.g., Our Team)')"></div>
                        <div class="col-md-4"><input v-model="config.team.subtitle" class="form-control form-control-sm" :placeholder="$gettext('Subtitle')"></div>
                    </div>
                    <div v-for="(m, midx) in config.team.members" :key="midx" class="border rounded-3 p-2 d-flex flex-column gap-2" :style="m.enabled === false ? 'opacity: 0.5;' : ''">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <div class="form-check form-switch mb-0 me-1" :title="m.enabled === false ? $gettext('Member hidden on website') : $gettext('Member visible on website')">
                                <input
                                    :id="`team-member-enabled-${midx}`"
                                    class="form-check-input"
                                    type="checkbox"
                                    :checked="m.enabled !== false"
                                    @change="(e) => { m.enabled = (e.target as HTMLInputElement).checked; }"
                                >
                            </div>
                            <img
                                v-if="m.photo"
                                :src="mediaPreviewUrl(m.photo)"
                                alt=""
                                class="rounded-circle border flex-shrink-0"
                                style="width: 48px; height: 48px; object-fit: cover;"
                            >
                            <div
                                v-else
                                class="rounded-circle border d-inline-flex align-items-center justify-content-center flex-shrink-0"
                                style="width: 48px; height: 48px;"
                            >
                                🎙️
                            </div>
                            <input v-model="m.name" class="form-control form-control-sm" style="max-width: 180px;" :placeholder="$gettext('Name')">
                            <input v-model="m.role" class="form-control form-control-sm" style="max-width: 200px;" :placeholder="$gettext('Role (e.g., Host)')">
                            <label class="btn btn-sm btn-outline-primary mb-0 flex-shrink-0" :class="{ disabled: uploadingTeamIdx === Number(midx) }">
                                <span v-if="uploadingTeamIdx === Number(midx)" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                                {{ uploadingTeamIdx === Number(midx) ? $gettext('Uploading photo...') : '📷 ' + $gettext('Change Photo') }}
                                <input type="file" accept="image/*" class="d-none" :disabled="uploadingTeamIdx === Number(midx)" @change="(e) => uploadTeamPhoto(e, Number(midx))">
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-danger ms-auto" @click="config.team.members.splice(Number(midx), 1)">✕</button>
                        </div>
                        <input v-model="m.bio" class="form-control form-control-sm" :placeholder="$gettext('Short bio')">
                    </div>
                </div>

                <div>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">{{ $gettext('Save Home & Layout') }}</button>
                </div>
            </div>
        </div>

        <!-- TAB 3: PÁGINAS & MENU -->
        <div v-if="activeTab === 'pages'" class="card">
            <div class="card-body d-flex flex-column gap-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-2 flex-grow-1" style="max-width: 460px;">
                        <label class="form-label mb-0 fw-semibold text-nowrap">{{ $gettext('Page:') }}</label>
                        <select v-model.number="selectedPageIdx" class="form-select form-select-sm">
                            <option v-for="(p, idx) in pages" :key="p.id || idx" :value="idx">
                                {{ p.title || p.slug || $gettext('Untitled') }} (/{{ p.slug }}){{ p.enabled ? '' : ' — ' + $gettext('Inactive') }}
                            </option>
                        </select>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="addPage">{{ $gettext('+ New Page') }}</button>
                </div>

                <div v-if="currentPage" class="border rounded-3 p-3 d-flex flex-column gap-2">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-4"><input v-model="currentPage.title" class="form-control form-control-sm" :placeholder="$gettext('Title')"></div>
                        <div class="col-md-3"><input v-model="currentPage.slug" class="form-control form-control-sm" :disabled="currentPage.system" :placeholder="$gettext('slug')"></div>
                        <div class="col-md-3">
                            <div class="form-check form-switch mb-0">
                                <input v-model="currentPage.enabled" class="form-check-input" type="checkbox">
                                <label class="form-check-label small">{{ $gettext('Active') }}</label>
                            </div>
                        </div>
                        <div class="col-md-2 text-end">
                            <button v-if="!currentPage.system" type="button" class="btn btn-sm btn-outline-danger" @click="removeCurrentPage">{{ $gettext('Remove') }}</button>
                        </div>
                    </div>
                    <input v-model="currentPage.excerpt" class="form-control form-control-sm" :placeholder="$gettext('Short summary')">
                    <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded-3 border">
                        <img
                            v-if="currentPage.cover_image"
                            :src="mediaPreviewUrl(currentPage.cover_image)"
                            alt=""
                            class="rounded-2 border flex-shrink-0"
                            style="width: 110px; height: 64px; object-fit: cover;"
                        >
                        <div class="flex-grow-1 small text-body-secondary">
                            <div class="fw-semibold">{{ $gettext('Page cover image') }}</div>
                            <div>{{ currentPage.cover_image || $gettext('No cover set') }}</div>
                        </div>
                        <label class="btn btn-sm btn-outline-primary mb-0">
                            📷 {{ currentPage.cover_image ? $gettext('Change Cover') : $gettext('Upload Cover') }}
                            <input type="file" accept="image/*" class="d-none" @change="uploadPageCover">
                        </label>
                        <button v-if="currentPage.cover_image" type="button" class="btn btn-sm btn-outline-danger" @click="currentPage.cover_image = ''">{{ $gettext('Remove') }}</button>
                    </div>
                    <RichTextEditor
                        :key="currentPage.id || selectedPageIdx"
                        v-model="currentPage.content_html"
                        :min-height="240"
                        :media-base-url="localUrl"
                        :on-upload-image="(f) => uploadInlineImage(f, 'pages')"
                    />
                </div>
                <div>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="savePages">{{ $gettext('Save Pages') }}</button>
                </div>

                <hr>
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h5 class="mb-0">{{ $gettext('Navigation Menu (order and visible items)') }}</h5>
                    <button type="button" class="btn btn-sm btn-outline-primary" @click="config.menu.push({ label: $gettext('New Link'), href: 'https://', external: true, enabled: true })">{{ $gettext('+ Menu Item') }}</button>
                </div>
                <div class="list-group">
                    <div v-for="(m, idx) in config.menu" :key="idx" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <div class="btn-group btn-group-sm flex-shrink-0">
                            <button type="button" class="btn btn-outline-secondary" :disabled="Number(idx) === 0" :title="$gettext('Move up')" @click="moveMenu(Number(idx), -1)">↑</button>
                            <button type="button" class="btn btn-outline-secondary" :disabled="Number(idx) === config.menu.length - 1" :title="$gettext('Move down')" @click="moveMenu(Number(idx), 1)">↓</button>
                        </div>
                        <input v-model="m.label" class="form-control form-control-sm" style="max-width: 190px;" :placeholder="$gettext('Label')">
                        <input v-model="m.href" class="form-control form-control-sm flex-grow-1" :placeholder="$gettext('sobre/ or https://...')">
                        <div class="form-check form-switch mb-0">
                            <input :id="'menu-vis-' + idx" v-model="m.enabled" class="form-check-input" type="checkbox">
                            <label class="form-check-label small" :for="'menu-vis-' + idx">{{ $gettext('Visible') }}</label>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger" :title="$gettext('Remove item')" @click="config.menu.splice(Number(idx), 1)">✕</button>
                    </div>
                </div>
                <div>
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">{{ $gettext('Save Menu') }}</button>
                </div>
            </div>
        </div>

        <!-- TAB 4: BLOG -->
        <div v-if="activeTab === 'blog'" class="card">
            <div class="card-body d-flex flex-column gap-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="mb-0">{{ $gettext('Blog Posts') }} ({{ filteredPosts.length }})</h5>
                        <small class="text-body-secondary">{{ $gettext('Manage articles or generate new AI-adapted posts from any link.') }}</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <input v-model="blogSearch" type="search" class="form-control form-control-sm" style="width: 210px;" :placeholder="'🔍 ' + $gettext('Search post...')">
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="showUrlImport = !showUrlImport">
                            ✨ {{ $gettext('Create from URL (AI)') }}
                        </button>
                        <button type="button" class="btn btn-sm btn-primary" @click="startNewPost">{{ $gettext('+ New Post') }}</button>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 rounded-3 border bg-body-tertiary small">
                    <strong class="me-1">📌 {{ $gettext('Horizontal Blog Highlight:') }}</strong>
                    <select
                        :value="config.blog_hero_mode || 'auto'"
                        class="form-select form-select-sm"
                        style="width: auto;"
                        @change="(e: any) => { config.blog_hero_mode = e.target.value; }"
                    >
                        <option value="auto">{{ $gettext('Automatic (last X posts)') }}</option>
                        <option value="manual">{{ $gettext('Manual (pinned posts with 📌)') }}</option>
                    </select>
                    <label v-if="(config.blog_hero_mode || 'auto') === 'auto'" class="d-inline-flex align-items-center gap-1 mb-0">
                        {{ $gettext('Count:') }}
                        <input
                            :value="config.blog_hero_count ?? 1"
                            type="number"
                            min="1"
                            max="6"
                            class="form-control form-control-sm"
                            style="width: 64px;"
                            @input="(e: any) => { config.blog_hero_count = Math.max(1, Math.min(6, Number(e.target.value) || 1)); }"
                        >
                    </label>
                    <span v-else class="text-body-secondary">{{ $gettext('Click 📌 on the articles below to pin them to the horizontal highlight.') }}</span>
                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" :disabled="busy" @click="saveConfig()">
                        <span v-if="busy" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                        {{ $gettext('Save Highlight') }}
                    </button>
                </div>

                <div v-if="showUrlImport" class="p-3 rounded-3 border border-primary bg-primary bg-opacity-10 d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="small">✨ {{ $gettext('Create Post from a URL (AI rewrites and adapts it for your station blog)') }}</strong>
                        <button type="button" class="btn-close btn-sm" :aria-label="$gettext('Close')" @click="showUrlImport = false"></button>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <input
                            v-model="importUrlInput"
                            type="url"
                            class="form-control form-control-sm flex-grow-1"
                            :placeholder="$gettext('Paste the article or news URL here (https://...)')"
                            :disabled="importingUrl"
                            @keydown.enter.prevent="importPostFromUrl"
                        >
                        <button type="button" class="btn btn-sm btn-primary flex-shrink-0" :disabled="importingUrl || !importUrlInput.trim()" @click="importPostFromUrl">
                            <span v-if="importingUrl" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ importingUrl ? $gettext('Reading and rewriting...') : '✨ ' + $gettext('Generate Article') }}
                        </button>
                    </div>
                    <small class="text-body-secondary">{{ $gettext('AI reads the page content, rewrites it in your blog style, suggests title, summary, categories, and fetches the cover image automatically for you to review before saving.') }}</small>
                    <div
                        v-if="importUrlStatus"
                        class="alert py-2 px-3 mb-0 small d-flex align-items-center gap-2"
                        :class="importUrlStatusType === 'error' ? 'alert-danger' : (importUrlStatusType === 'ok' ? 'alert-success' : 'alert-info')"
                    >
                        <span v-if="importingUrl" class="spinner-border spinner-border-sm flex-shrink-0" role="status" aria-hidden="true"></span>
                        <span>{{ importUrlStatus }}</span>
                    </div>
                </div>

                <div v-if="editingPost" class="border border-primary rounded-3 p-3 d-flex flex-column gap-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong>{{ editingPost.id ? $gettext('Edit Post') : $gettext('New Post') }}</strong>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="editingPost = null">{{ $gettext('Close') }}</button>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small text-body-secondary mb-1">{{ $gettext('Post title') }}</label>
                            <input v-model="editingPost.title" class="form-control form-control-sm" :placeholder="$gettext('Post title')">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small text-body-secondary mb-1">{{ $gettext('Friendly URL (SEO)') }}</label>
                            <input v-model="editingPost.slug" class="form-control form-control-sm" :placeholder="$gettext('auto-generated-from-title')">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small text-body-secondary mb-1">{{ $gettext('Status') }}</label>
                            <select v-model="editingPost.status" class="form-select form-select-sm">
                                <option value="published">{{ $gettext('Published') }}</option>
                                <option value="draft">{{ $gettext('Draft') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small text-body-secondary mb-1">{{ $gettext('Categories (comma-separated)') }}</label>
                            <input v-model="editingPostCategories" class="form-control form-control-sm" :placeholder="$gettext('e.g., Music, Culture, Games')">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small text-body-secondary mb-1">{{ $gettext('Publish date and time') }}</label>
                            <input v-model="editingPost.published_at" class="form-control form-control-sm" placeholder="HH:MM - DD/MM/YYYY">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small text-body-secondary mb-1">{{ $gettext('Article summary (shown on card and SEO)') }}</label>
                        <textarea v-model="editingPost.excerpt" rows="2" class="form-control form-control-sm" :placeholder="$gettext('Write a short, engaging summary (1 to 2 sentences)...')"></textarea>
                    </div>
                    <div class="form-check form-switch">
                        <input id="blog-post-featured" v-model="editingPost.is_featured" class="form-check-input" type="checkbox">
                        <label class="form-check-label small" for="blog-post-featured">📌 {{ $gettext('Pin as Highlight at the top of the Blog') }}</label>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 p-2 rounded-3 border">
                        <img
                            v-if="editingPost.cover_image"
                            :src="mediaPreviewUrl(editingPost.cover_image)"
                            alt=""
                            class="rounded-2 border flex-shrink-0"
                            style="width: 120px; height: 68px; object-fit: cover;"
                        >
                        <div class="flex-grow-1 small text-body-secondary">
                            <div class="fw-semibold">{{ $gettext('Main image (post cover)') }}</div>
                            <div>{{ editingPost.cover_image || $gettext('No image set') }}</div>
                        </div>
                        <label class="btn btn-sm btn-outline-primary mb-0" :class="{ disabled: uploadingPostCover || generatingCover }">
                            <span v-if="uploadingPostCover" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ uploadingPostCover ? $gettext('Uploading image...') : (editingPost.cover_image ? '📷 ' + $gettext('Change Image') : '📷 ' + $gettext('Upload Image')) }}
                            <input type="file" accept="image/*" class="d-none" :disabled="uploadingPostCover || generatingCover" @change="uploadPostCover">
                        </label>
                        <button type="button" class="btn btn-sm btn-primary" :disabled="uploadingPostCover || generatingCover" @click="generatePostCover">
                            <span v-if="generatingCover" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
                            {{ generatingCover ? $gettext('Generating cover with AI...') : '✨ ' + $gettext('Generate with AI') }}
                        </button>
                        <button v-if="editingPost.cover_image" type="button" class="btn btn-sm btn-outline-danger" :disabled="uploadingPostCover || generatingCover" @click="editingPost.cover_image = ''; coverGenStatusType = 'info'; coverGenStatus = $gettext('Image removed. Click Save to apply.');">{{ $gettext('Remove') }}</button>
                    </div>
                    <div
                        v-if="coverGenStatus"
                        class="alert py-2 px-3 mb-0 small d-flex align-items-center gap-2"
                        :class="coverGenStatusType === 'error' ? 'alert-danger' : (coverGenStatusType === 'ok' ? 'alert-success' : 'alert-info')"
                    >
                        <span v-if="uploadingPostCover || generatingCover" class="spinner-border spinner-border-sm flex-shrink-0" role="status" aria-hidden="true"></span>
                        <span>{{ coverGenStatus }}</span>
                    </div>
                    <RichTextEditor
                        v-model="editingPost.content_html"
                        :min-height="260"
                        :media-base-url="localUrl"
                        :on-upload-image="(f) => uploadInlineImage(f, 'blog')"
                    />
                    <div class="d-flex gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-primary" :disabled="busy" @click="savePostWithStatus('published')">{{ $gettext('Save & Publish') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="savePostWithStatus('draft')">{{ $gettext('Save as Draft') }}</button>
                    </div>
                </div>

                <div v-if="filteredPosts.length === 0" class="text-center text-body-secondary py-4 border rounded-3">
                    {{ $gettext('No posts found.') }}
                </div>
                <div v-else class="row g-3">
                    <div v-for="post in filteredPosts" :key="post.id" class="col-md-6">
                        <div class="border rounded-3 p-3 h-100 d-flex flex-column gap-2" style="background: rgba(255,255,255,0.02);">
                            <div class="d-flex gap-3 align-items-start">
                                <img
                                    v-if="post.cover_image"
                                    :src="mediaPreviewUrl(post.cover_image)"
                                    alt=""
                                    class="rounded-2 border flex-shrink-0"
                                    style="width: 104px; height: 70px; object-fit: cover;"
                                >
                                <div v-else class="rounded-2 border d-flex align-items-center justify-content-center flex-shrink-0 text-body-secondary" style="width: 104px; height: 70px; font-size: 1.4rem;">
                                    ✍️
                                </div>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="d-flex align-items-center gap-1 flex-wrap mb-1">
                                        <span v-if="post.is_featured" class="badge text-bg-warning">📌 {{ $gettext('Featured') }}</span>
                                        <span v-if="post.status === 'draft'" class="badge text-bg-secondary">{{ $gettext('Draft') }}</span>
                                        <span v-else class="badge text-bg-success bg-opacity-75">{{ $gettext('Published') }}</span>
                                        <span v-for="cat in (post.categories || []).slice(0, 2)" :key="cat" class="badge text-bg-dark border">{{ cat }}</span>
                                        <span class="small text-body-secondary ms-auto">{{ formatPostDate(post.published_at) }}</span>
                                    </div>
                                    <div class="fw-bold" style="line-height: 1.3;">{{ post.title }}</div>
                                </div>
                            </div>
                            <p v-if="post.excerpt" class="small text-body-secondary mb-0" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                                {{ post.excerpt }}
                            </p>
                            <div class="d-flex justify-content-between align-items-center mt-auto pt-2 border-top">
                                <code class="small text-body-secondary text-truncate" style="max-width: 60%;">/blog/{{ post.slug }}/</code>
                                <div class="d-flex gap-1 align-items-center flex-shrink-0">
                                    <div class="form-check form-switch mb-0 me-1" :title="post.status === 'draft' ? $gettext('Enable post (Publish)') : $gettext('Disable post (Draft)')">
                                        <input
                                            :id="`blog-post-active-${post.id}`"
                                            class="form-check-input"
                                            type="checkbox"
                                            :checked="post.status !== 'draft'"
                                            :disabled="busy"
                                            @change="togglePostStatus(post)"
                                        >
                                    </div>
                                    <button
                                        type="button"
                                        class="btn btn-sm"
                                        :class="post.is_featured ? 'btn-warning' : 'btn-outline-secondary'"
                                        :title="post.is_featured ? $gettext('Remove from highlights') : $gettext('Pin as Highlight at the top of the Blog')"
                                        :disabled="busy"
                                        @click="togglePostFeatured(post)"
                                    >
                                        📌
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-primary" @click="editPost(post)">{{ $gettext('Edit') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" @click="deletePost(post.id)">{{ $gettext('Delete') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 5: HOSPEDAGEM, SEO & PUBLICAÇÃO -->
        <div v-if="activeTab === 'hosting'" class="card">
            <div class="card-body d-flex flex-column gap-3">
                <div v-if="config.hosting.mode === 'local' && localUrl" class="p-3 rounded-3 border border-success bg-success bg-opacity-10 d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <div class="small fw-semibold text-success">● {{ $gettext('Local website active on this server') }}</div>
                        <code class="small">{{ fullLocalUrl }}</code>
                    </div>
                    <a :href="localUrl" target="_blank" rel="noopener" class="btn btn-sm btn-success">
                        {{ $gettext('Open Local Website ↗') }}
                    </a>
                </div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $gettext('Where will the website run?') }}</label>
                        <select v-model="config.hosting.mode" class="form-select">
                            <option value="local">{{ $gettext('Local (on this MCast server)') }}</option>
                            <option value="external">{{ $gettext('External Server (FTP / FTPS)') }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $gettext('Public site URL') }}</label>
                        <input v-model="config.hosting.public_url" class="form-control" placeholder="https://your-radio.example.com">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">{{ $gettext('Public MCast API URL') }}</label>
                        <input v-model="config.hosting.api_base_url" class="form-control" placeholder="https://radio.example.com:8843">
                    </div>
                </div>

                <div v-if="config.hosting.mode === 'external'" class="border rounded-3 p-3 d-flex flex-column gap-2">
                    <h6 class="mb-1">{{ $gettext('External Server Credentials') }}</h6>
                    <div class="row g-2">
                        <div class="col-md-3">
                            <label class="form-label small">{{ $gettext('Protocol') }}</label>
                            <select v-model="config.hosting.protocol" class="form-select form-select-sm">
                                <option value="ftp">FTP</option>
                                <option value="ftps">{{ $gettext('FTPS (Secure FTP)') }}</option>
                                <option value="sftp">SFTP</option>
                                <option value="rsync">SSH / Rsync</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small">{{ $gettext('Host') }}</label>
                            <input v-model="config.hosting.host" class="form-control form-control-sm" placeholder="ftp.example.com">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">{{ $gettext('Port') }}</label>
                            <input v-model.number="config.hosting.port" type="number" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small">{{ $gettext('Remote directory') }}</label>
                            <input v-model="config.hosting.remote_dir" class="form-control form-control-sm" placeholder="/public_html">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-5">
                            <label class="form-label small">{{ $gettext('Username') }}</label>
                            <input v-model="config.hosting.username" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small">{{ $gettext('Password') }}</label>
                            <input v-model="config.hosting.password" type="password" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2 d-flex align-items-end">
                            <div class="form-check form-switch mb-1">
                                <input id="ftp-pasv" v-model="config.hosting.passive" class="form-check-input" type="checkbox">
                                <label class="form-check-label small" for="ftp-pasv">{{ $gettext('Passive') }}</label>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="busy" @click="testConnection">
                            {{ $gettext('Test Connection') }}
                        </button>
                    </div>
                </div>

                <div class="border rounded-3 p-3 d-flex flex-column gap-2">
                    <h6 class="mb-0">📈 {{ $gettext('SEO, Google Analytics & Search Console') }}</h6>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">{{ $gettext('Meta Title') }}</label>
                            <input v-model="config.seo.meta_title" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">{{ $gettext('Meta Description') }}</label>
                            <input v-model="config.seo.meta_description" class="form-control form-control-sm">
                        </div>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Google Analytics 4 (Measurement ID)</label>
                            <input v-model="config.seo.ga4_measurement_id" class="form-control form-control-sm" placeholder="G-XXXXXXXXXX">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">{{ $gettext('Google Tag Manager (optional)') }}</label>
                            <input v-model="config.seo.gtm_container_id" class="form-control form-control-sm" placeholder="GTM-XXXXXXX">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">{{ $gettext('Google Search Console (verification)') }}</label>
                            <input v-model="config.seo.google_site_verification" class="form-control form-control-sm" :placeholder="$gettext('google-site-verification meta code')">
                        </div>
                    </div>
                    <div class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small">{{ $gettext('Keywords (comma-separated)') }}</label>
                            <input v-model="config.seo.keywords" class="form-control form-control-sm" :placeholder="$gettext('online radio, music, live')">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small">{{ $gettext('OpenGraph Image (URL for social media)') }}</label>
                            <input v-model="config.seo.og_image" class="form-control form-control-sm" placeholder="https://your-radio.example.com/media/og.jpg">
                        </div>
                        <div class="col-md-3">
                            <div class="form-check form-switch mb-1">
                                <input id="seo-robots" v-model="config.seo.robots_index" class="form-check-input" type="checkbox">
                                <label class="form-check-label small" for="seo-robots">{{ $gettext('Index on Google') }}</label>
                            </div>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small">{{ $gettext('Extra scripts in <head> (Meta Pixel, Clarity, etc.)') }}</label>
                        <textarea v-model="config.seo.head_scripts" rows="2" class="form-control form-control-sm font-monospace" :placeholder="$gettext('<!-- Optional -->')" />
                    </div>
                </div>

                <div v-if="config.contact" class="border rounded-3 p-3 d-flex flex-column gap-2">
                    <h6 class="mb-0">🛡️ {{ $gettext('Contact Form & Cloudflare Turnstile Anti-Spam') }}</h6>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small">{{ $gettext('Recipient email (optional)') }}</label>
                            <input v-model="config.contact.recipient_email" class="form-control form-control-sm" placeholder="contact@example.com">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Cloudflare Turnstile Site Key</label>
                            <input v-model="config.contact.turnstile_site_key" class="form-control form-control-sm" placeholder="0x4AAAAAAA...">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small">Cloudflare Turnstile Secret Key</label>
                            <input v-model="config.contact.turnstile_secret_key" type="password" class="form-control form-control-sm" placeholder="0x4AAAAAAA...">
                        </div>
                    </div>
                </div>

                <div class="border rounded-3 p-3 d-flex flex-wrap align-items-end gap-2">
                    <div class="flex-grow-1">
                        <label class="form-label fw-semibold small mb-1">🔄 {{ $gettext('Migration — Import posts and pages from WordPress') }}</label>
                        <input v-model="wpUrl" type="url" class="form-control form-control-sm" placeholder="https://your-radio.example.com">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busy || !wpUrl" @click="importWordPress">
                        ⬇️ {{ $gettext('Import from WordPress') }}
                    </button>
                </div>

                <div v-if="config.hosting.last_publish_message" class="small text-body-secondary">
                    {{ $gettext('Last publish') }} ({{ config.hosting.last_published_at }}): <strong>{{ config.hosting.last_publish_message }}</strong>
                </div>

                <div v-if="publishStatus" class="alert py-2 px-3 mb-0" :class="publishStatusKind" aria-live="polite">
                    {{ publishStatus }}
                </div>

                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-primary" :disabled="busy" @click="saveConfig">{{ $gettext('Save Settings') }}</button>
                    <button type="button" class="btn btn-success" :disabled="busy" @click="publishSite">
                        <span v-if="busy">⏳ {{ $gettext('Publishing…') }}</span>
                        <span v-else>🚀 {{ $gettext('Publish / Sync Now') }}</span>
                    </button>
                    <a :href="apiBase + '/export.zip'" class="btn btn-outline-primary">📦 {{ $gettext('Download Package (.zip)') }}</a>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import RichTextEditor from "~/components/Common/RichTextEditor.vue";
import { useApiRouter } from "~/functions/useApiRouter.ts";
import { useAxios } from "~/vendor/axios.ts";
import { useNotify } from "~/components/Common/Toasts/useNotify.ts";
import { useTranslate } from "~/vendor/gettext.ts";

const { $gettext } = useTranslate();
const { axios } = useAxios();
const { notifySuccess, notifyError } = useNotify();
const { getStationApiUrl } = useApiRouter();
const apiBase = getStationApiUrl("/website");

const activeTab = ref<"appearance" | "home" | "pages" | "blog" | "hosting">("appearance");
const busy = ref(false);
const publishStatus = ref("");
const publishStatusKind = ref("alert-info");
const localUrl = ref("");
const fullLocalUrl = computed(() => (localUrl.value ? `${window.location.origin}${localUrl.value}` : ""));
const wpUrl = ref("");

const tabs = computed(() => [
    { id: "appearance" as const, label: `🎨 ${$gettext("Appearance")}` },
    { id: "home" as const, label: `🏠 ${$gettext("Home & Layout")}` },
    { id: "pages" as const, label: `📄 ${$gettext("Pages & Menu")}` },
    { id: "blog" as const, label: `✍️ ${$gettext("Blog")}` },
    { id: "hosting" as const, label: `☁️ ${$gettext("Hosting & SEO")}` },
]);

const themes = computed(() => [
    { id: "studio", name: $gettext("1. Studio (Default)"), desc: $gettext("Balanced layout with top bar, horizontal hero, and 3-column grid."), previewMode: "dark" },
    { id: "magazine", name: $gettext("2. Editorial Magazine"), desc: $gettext("Cultural magazine style: warm paper, serifs, and fine dividers."), previewMode: "light" },
    { id: "cyber", name: $gettext("3. Neon Cyber Radio"), desc: $gettext("Obsidian night look with glassmorphism and cyan/magenta neon glows."), previewMode: "dark" },
    { id: "brutalist", name: $gettext("4. Indie Brutalist"), desc: $gettext("Bold Swiss visual with thick borders and solid shadows."), previewMode: "light" },
    { id: "vinyl", name: $gettext("5. Vinyl Warm Studio"), desc: $gettext("Cozy analog studio in charcoal, golden amber, and cream."), previewMode: "dark" },
    { id: "air", name: $gettext("6. Minimal Air"), desc: $gettext("Ultra-clean with frosted glass, 24px corners, and generous whitespace."), previewMode: "light" },
    { id: "split", name: $gettext("7. Split Studio (Sidebar)"), desc: $gettext("Fixed left sidebar in Spotify/Web App style with scrolling feed on the right."), previewMode: "dark" },
    { id: "cinema", name: $gettext("8. Full-Bleed Cinema"), desc: $gettext("Dramatic full-screen panoramic banner and asymmetric news grid."), previewMode: "dark" },
    { id: "bento", name: $gettext("9. Bento Modular"), desc: $gettext("Apple Bento-style asymmetric mosaic with combined cards above the fold."), previewMode: "dark" },
    { id: "portal", name: $gettext("10. 3-Column Portal"), desc: $gettext("Centered magazine/newspaper header with fine dividers and serif typography."), previewMode: "light" },
    { id: "playerfirst", name: $gettext("11. Player-First (NTS)"), desc: $gettext("100% focus on centered audio at the top with a clean article list below."), previewMode: "dark" },
    { id: "broadcast", name: $gettext("12. Broadcast Deck"), desc: $gettext("FM studio with top highlight strip and horizontal editorial blog list."), previewMode: "dark" },
]);

const colorPresets = [
    { name: "Âmbar 95", accent: "#f97316", secondary: "#38bdf8", bgDark: "#090d16", bgLight: "#f8fafc" },
    { name: "Índigo Pro", accent: "#6366f1", secondary: "#06b6d4", bgDark: "#090b14", bgLight: "#f8fafc" },
    { name: "Esmeralda", accent: "#10b981", secondary: "#3b82f6", bgDark: "#07110e", bgLight: "#f7faf9" },
    { name: "Carmesim", accent: "#e11d48", secondary: "#f59e0b", bgDark: "#0f090d", bgLight: "#faf8f9" },
    { name: "Ciano Studio", accent: "#06b6d4", secondary: "#8b5cf6", bgDark: "#070d14", bgLight: "#f6fafc" },
    { name: "Grafite Gold", accent: "#d97706", secondary: "#64748b", bgDark: "#0c0c0e", bgLight: "#fafaf9" },
];

const applyColorPreset = (p: { accent: string; secondary: string; bgDark: string; bgLight: string }) => {
    config.value.accent_color = p.accent;
    config.value.secondary_color = p.secondary;
    config.value.bg_dark = p.bgDark;
    config.value.bg_light = p.bgLight;
};

const config = ref<any>({
    site_name: "",
    slogan: "",
    logo_dark: "",
    logo_light: "",
    favicon: "",
    logo_header_height: 38,
    logo_hero_height: 64,
    theme: "studio",
    color_mode: "dark",
    allow_visitor_mode_toggle: true,
    accent_color: "#ff5a1f",
    secondary_color: "#3b82f6",
    bg_dark: "#070b14",
    bg_light: "#f6f7fb",
    hero_title: "",
    hero_subtitle: "",
    hero_cta_label: "Ouvir Ao Vivo",
    footer_text: "",
    footer_align: "left",
    extra_listeners: 10,
    social: { instagram: "", whatsapp: "", youtube: "", facebook: "", x: "", email: "" },
    home_blocks: [],
    menu: [],
    seo: { meta_title: "", meta_description: "", keywords: "", og_image: "", robots_index: true, ga4_measurement_id: "", gtm_container_id: "", google_site_verification: "", head_scripts: "" },
    team: { enabled: false, eyebrow: "", title: "", subtitle: "", members: [] },
    contact: { recipient_email: "", turnstile_site_key: "", turnstile_secret_key: "" },
    hosting: { mode: "local", public_url: "", api_base_url: "", protocol: "ftp", host: "", port: 21, username: "", password: "", remote_dir: "/public_html", passive: true },
});
const pages = ref<any[]>([]);
const selectedPageIdx = ref(0);
const currentPage = computed(() => pages.value[selectedPageIdx.value] ?? null);
const posts = ref<any[]>([]);
const editingPost = ref<any | null>(null);
const editingPostCategories = ref("");

const loadAll = async () => {
    busy.value = true;
    try {
        const { data } = await axios.get(apiBase.value);
        config.value = data.config;
        pages.value = data.pages || [];
        posts.value = data.posts || [];
        localUrl.value = data.local_url || "";
    } catch {
        notifyError($gettext("Could not load website settings."));
    } finally {
        busy.value = false;
    }
};

const saveConfig = async () => {
    busy.value = true;
    try {
        const { data } = await axios.put(`${apiBase.value}/config`, config.value);
        config.value = data.config;
        notifySuccess($gettext("Website settings saved and preview updated!"));
    } catch {
        notifyError($gettext("Error saving settings."));
    } finally {
        busy.value = false;
    }
};

const savePages = async () => {
    busy.value = true;
    try {
        const { data } = await axios.put(`${apiBase.value}/pages`, { pages: pages.value });
        pages.value = data.pages || [];
        notifySuccess($gettext("Pages saved!"));
    } catch {
        notifyError($gettext("Error saving pages."));
    } finally {
        busy.value = false;
    }
};

const addPage = () => {
    pages.value.push({ id: "", slug: "new-page", title: $gettext("New Page"), excerpt: "", content_html: `<p>${$gettext("Content...")}</p>`, cover_image: "", system: false, enabled: true });
    selectedPageIdx.value = pages.value.length - 1;
};

const removeCurrentPage = () => {
    if (!currentPage.value || currentPage.value.system) return;
    pages.value.splice(selectedPageIdx.value, 1);
    selectedPageIdx.value = Math.max(0, selectedPageIdx.value - 1);
};

const moveBlock = (idx: number, delta: number) => {
    const arr = config.value.home_blocks;
    const target = idx + delta;
    if (target < 0 || target >= arr.length) return;
    const [item] = arr.splice(idx, 1);
    arr.splice(target, 0, item);
};

const moveMenu = (idx: number, delta: number) => {
    const arr = config.value.menu;
    const target = idx + delta;
    if (target < 0 || target >= arr.length) return;
    const [item] = arr.splice(idx, 1);
    arr.splice(target, 0, item);
};

const mediaPreviewUrl = (path: string): string => {
    if (!path) return "";
    if (path.startsWith("http")) return path;
    const base = (localUrl.value || "/public/1/site/").replace(/\/?$/, "/");
    return `${base}${path.replace(/^\/+/, "")}`;
};

const uploadInlineImage = async (file: File, folder: string): Promise<string | null> => {
    busy.value = true;
    try {
        const fd = new FormData();
        fd.append("file", file);
        fd.append("folder", folder);
        const { data } = await axios.post(`${apiBase.value}/media`, fd);
        return data?.path || null;
    } catch {
        notifyError($gettext("Could not upload image."));
        return null;
    } finally {
        busy.value = false;
    }
};

const uploadImageTo = async (e: Event, folder: string): Promise<string | null> => {
    const input = e.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return null;
    busy.value = true;
    try {
        const fd = new FormData();
        fd.append("file", file);
        fd.append("folder", folder);
        const { data } = await axios.post(`${apiBase.value}/media`, fd);
        return data?.path || null;
    } catch (err: any) {
        notifyError(err?.response?.data?.error || $gettext("Could not upload image."));
        return null;
    } finally {
        input.value = "";
        busy.value = false;
    }
};

const uploadSiteLogo = async (e: Event) => {
    const path = await uploadImageTo(e, "brand");
    if (path) {
        config.value.logo_dark = path;
        config.value.logo_light = path;
        config.value.favicon = path;
        await saveConfig();
    }
};

const removeSiteLogo = async () => {
    config.value.logo_dark = "";
    config.value.logo_light = "";
    config.value.favicon = "";
    await saveConfig();
};

const uploadChatStationAvatar = async (e: Event) => {
    const path = await uploadImageTo(e, "brand");
    if (path) {
        config.value.chat_station_avatar_mode = "custom";
        config.value.chat_station_avatar = path;
        await saveConfig();
    }
};

const removeChatStationAvatar = async () => {
    config.value.chat_station_avatar = "";
    config.value.chat_station_avatar_mode = "logo";
    await saveConfig();
};

const uploadingTeamIdx = ref<number | null>(null);
const uploadTeamPhoto = async (e: Event, idx: number) => {
    uploadingTeamIdx.value = idx;
    try {
        const path = await uploadImageTo(e, "team");
        if (path && config.value.team?.members?.[idx]) {
            config.value.team.members[idx].photo = path;
            notifySuccess($gettext("Photo uploaded! Click Save Home & Layout to publish."));
        }
    } finally {
        uploadingTeamIdx.value = null;
    }
};

const generatingCover = ref(false);
const coverGenStatus = ref("");
const coverGenStatusType = ref<"info" | "ok" | "error">("info");
const generatePostCover = async () => {
    if (!editingPost.value || generatingCover.value) return;
    generatingCover.value = true;
    coverGenStatusType.value = "info";
    coverGenStatus.value = $gettext("Generating cover image with AI... (may take 10–25 seconds)");
    try {
        const { data } = await axios.post<{ ok?: boolean; path?: string; error?: string }>(`${apiBase.value}/posts/generate-cover`, {
            title: editingPost.value.title || "",
            excerpt: editingPost.value.excerpt || "",
        });
        if (data?.path) {
            editingPost.value.cover_image = data.path;
            coverGenStatusType.value = "ok";
            coverGenStatus.value = "✅ " + $gettext("Cover generated with AI and saved to your site! Click Save to apply.");
            notifySuccess($gettext("Cover generated with AI!"));
        } else {
            throw new Error(data?.error || $gettext("Response without image."));
        }
    } catch (e: any) {
        const errMsg = e?.response?.data?.error || e?.response?.data?.message || e?.message || $gettext("Could not generate cover with AI.");
        coverGenStatusType.value = "error";
        coverGenStatus.value = `❌ ${errMsg}`;
        notifyError(errMsg);
    } finally {
        generatingCover.value = false;
    }
};
const blogSearch = ref("");
const showUrlImport = ref(false);
const importUrlInput = ref("");
const importingUrl = ref(false);
const importUrlStatus = ref("");
const importUrlStatusType = ref<"info" | "ok" | "error">("info");
const filteredPosts = computed(() => {
    const q = blogSearch.value.trim().toLowerCase();
    const list = !q
        ? [...posts.value]
        : posts.value.filter((p: any) =>
            String(p.title || "").toLowerCase().includes(q) ||
            String(p.excerpt || "").toLowerCase().includes(q) ||
            (Array.isArray(p.categories) && p.categories.some((c: string) => c.toLowerCase().includes(q)))
        );
    return list.sort((a: any, b: any) => {
        const fa = a.is_featured ? 1 : 0;
        const fb = b.is_featured ? 1 : 0;
        if (fa !== fb) return fb - fa;
        return String(b.published_at || "").localeCompare(String(a.published_at || ""));
    });
});
const importPostFromUrl = async () => {
    const url = importUrlInput.value.trim();
    if (!url || importingUrl.value) return;
    importingUrl.value = true;
    importUrlStatusType.value = "info";
    importUrlStatus.value = $gettext("Reading page and rewriting article with AI... (may take 10–25 seconds)");
    try {
        const { data } = await axios.post<{ ok?: boolean; draft?: any; error?: string }>(`${apiBase.value}/posts/import-url`, { url });
        if (data?.draft) {
            editingPost.value = {
                id: "",
                title: data.draft.title || "",
                slug: slugifySeo(data.draft.title || ""),
                excerpt: data.draft.excerpt || "",
                content_html: data.draft.content || "",
                cover_image: data.draft.cover_image || "",
                categories: Array.isArray(data.draft.categories) ? data.draft.categories : ["Blog"],
                status: "draft",
                published_at: formatPostDate(data.draft.published_at) || nowBrDateTime(),
            };
            editingPostCategories.value = editingPost.value.categories.join(", ");
            importUrlInput.value = "";
            importUrlStatusType.value = "ok";
            importUrlStatus.value = "✅ " + $gettext("Article generated by AI! Review below and click Save & Publish or Save as Draft.");
            notifySuccess($gettext("Article generated by AI! Review below and click Save."));
        }
    } catch (e: any) {
        const errMsg = e?.response?.data?.error || e?.response?.data?.formatted_message || e?.response?.data?.message || e?.message || $gettext("Could not import the article from this URL.");
        importUrlStatusType.value = "error";
        importUrlStatus.value = `❌ ${errMsg}`;
        notifyError(errMsg);
    } finally {
        importingUrl.value = false;
    }
};
const slugifySeo = (text?: string): string => {
    return String(text || "")
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, "-")
        .replace(/^-+|-+$/g, "")
        .slice(0, 100);
};
const nowBrDateTime = (): string => {
    const d = new Date();
    const pad = (n: number) => String(n).padStart(2, "0");
    return `${pad(d.getHours())}:${pad(d.getMinutes())} - ${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`;
};
const formatPostDate = (raw?: string): string => {
    const s = String(raw || "").trim();
    if (!s) return "";
    if (/^\d{2}[:.]\d{2}\s*-\s*\d{2}\/\d{2}\/\d{4}$/.test(s)) return s.replace(".", ":");
    const m = s.match(/^(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/);
    if (!m) return s.slice(0, 16);
    const dmy = `${m[3]}/${m[2]}/${m[1]}`;
    return m[4] && m[5] ? `${m[4]}:${m[5]} - ${dmy}` : dmy;
};
const parseBrDateToIso = (raw?: string): string => {
    const s = String(raw || "").trim();
    const m = s.match(/^(\d{2})[:.](\d{2})\s*-\s*(\d{2})\/(\d{2})\/(\d{4})$/);
    if (m) return `${m[5]}-${m[4]}-${m[3]}T${m[1]}:${m[2]}:00`;
    const dOnly = s.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (dOnly) return `${dOnly[3]}-${dOnly[2]}-${dOnly[1]}T00:00:00`;
    return s;
};
const savePostWithStatus = async (status: "published" | "draft") => {
    if (!editingPost.value) return;
    editingPost.value.status = status;
    await savePost();
};
const togglePostFeatured = async (post: any) => {
    const nextFeatured = !post.is_featured;
    busy.value = true;
    try {
        const { data } = await axios.post(`${apiBase.value}/posts`, { ...post, is_featured: nextFeatured });
        if (Array.isArray(data?.posts)) {
            posts.value = data.posts;
        } else {
            post.is_featured = nextFeatured;
        }
        notifySuccess(nextFeatured ? "📌 " + $gettext("Post pinned as Highlight at the top of the Blog!") : $gettext("Post removed from highlights."));
    } catch {
        notifyError($gettext("Could not update post highlight."));
    } finally {
        busy.value = false;
    }
};
const togglePostStatus = async (post: any) => {
    const nextStatus = post.status === "draft" ? "published" : "draft";
    busy.value = true;
    try {
        const { data } = await axios.post(`${apiBase.value}/posts`, { ...post, status: nextStatus });
        if (Array.isArray(data?.posts)) {
            posts.value = data.posts;
        } else {
            post.status = nextStatus;
        }
        notifySuccess(nextStatus === "published" ? $gettext("Post enabled (Published).") : $gettext("Post disabled (Draft)."));
    } catch {
        notifyError($gettext("Could not update post status."));
    } finally {
        busy.value = false;
    }
};
const uploadingPostCover = ref(false);
const uploadPostCover = async (e: Event) => {
    uploadingPostCover.value = true;
    coverGenStatusType.value = "info";
    coverGenStatus.value = $gettext("Uploading image...");
    try {
        const path = await uploadImageTo(e, "blog");
        if (path && editingPost.value) {
            editingPost.value.cover_image = path;
            coverGenStatusType.value = "ok";
            coverGenStatus.value = "✅ " + $gettext("Main image uploaded! Click Save to apply.");
            notifySuccess($gettext("Main image uploaded! Click Save Post to apply."));
        } else {
            coverGenStatusType.value = "error";
            coverGenStatus.value = "❌ " + $gettext("Could not upload image.");
        }
    } catch (err: any) {
        const msg = err?.response?.data?.error || err?.message || $gettext("Error uploading image.");
        coverGenStatusType.value = "error";
        coverGenStatus.value = `❌ ${msg}`;
    } finally {
        uploadingPostCover.value = false;
    }
};

const uploadPageCover = async (e: Event) => {
    const path = await uploadImageTo(e, "pages");
    if (path && currentPage.value) {
        currentPage.value.cover_image = path;
        notifySuccess($gettext("Page cover uploaded! Click Save Pages to apply."));
    }
};

const startNewPost = () => {
    editingPost.value = { id: "", slug: "", title: "", excerpt: "", content_html: "", categories: [], status: "published", published_at: nowBrDateTime() };
    editingPostCategories.value = "Blog";
};

const editPost = (post: any) => {
    editingPost.value = { ...post, published_at: formatPostDate(post.published_at) };
    editingPostCategories.value = Array.isArray(post.categories) ? post.categories.join(", ") : "";
};

const savePost = async () => {
    if (!editingPost.value) return;
    busy.value = true;
    try {
        const payload = {
            ...editingPost.value,
            slug: slugifySeo(editingPost.value.slug || editingPost.value.title),
            published_at: parseBrDateToIso(editingPost.value.published_at),
            categories: editingPostCategories.value,
        };
        const { data } = await axios.post(`${apiBase.value}/posts`, payload);
        posts.value = data.posts || [];
        editingPost.value = null;
        notifySuccess($gettext("Post saved!"));
    } catch {
        notifyError($gettext("Error saving post."));
    } finally {
        busy.value = false;
    }
};

const deletePost = async (id: string) => {
    busy.value = true;
    try {
        const { data } = await axios.delete(`${apiBase.value}/posts/${id}`);
        posts.value = data.posts || [];
        notifySuccess($gettext("Post deleted."));
    } catch {
        notifyError($gettext("Error deleting post."));
    } finally {
        busy.value = false;
    }
};

const importWordPress = async () => {
    busy.value = true;
    try {
        const { data } = await axios.post(`${apiBase.value}/import-wordpress`, { url: wpUrl.value, import_pages: true });
        posts.value = data.posts || [];
        pages.value = data.pages || [];
        const s = data.summary || {};
        notifySuccess(
            $gettext("Import completed: %{newPosts} new posts, %{updatedPosts} updated, %{pages} pages.", {
                newPosts: s.imported_posts || 0,
                updatedPosts: s.updated_posts || 0,
                pages: s.imported_pages || 0,
            })
        );
    } catch (e: any) {
        notifyError(e?.response?.data?.error || $gettext("Error importing from WordPress."));
    } finally {
        busy.value = false;
    }
};

const testConnection = async () => {
    busy.value = true;
    try {
        await axios.put(`${apiBase.value}/config`, config.value);
        const { data } = await axios.post(`${apiBase.value}/test-connection`);
        if (data.ok) notifySuccess(data.message);
        else notifyError(data.message);
    } catch {
        notifyError($gettext("Error testing connection."));
    } finally {
        busy.value = false;
    }
};

const publishSite = async () => {
    busy.value = true;
    publishStatus.value = $gettext("Saving website settings…");
    publishStatusKind.value = "alert-info";
    try {
        await axios.put(`${apiBase.value}/config`, config.value);
        publishStatus.value = config.value.hosting.protocol === "sftp"
            ? $gettext("Connecting to SFTP and uploading changed files…")
            : $gettext("Publishing files to external server…");
        const { data } = await axios.post(`${apiBase.value}/publish`);
        publishStatus.value = data.message || $gettext("Website published successfully.");
        publishStatusKind.value = "alert-success";
        notifySuccess(data.message || $gettext("Website published!"));
        await loadAll();
    } catch (e: any) {
        const status = e?.response?.status ? `HTTP ${e.response.status}` : "";
        const detail = e?.response?.data?.error || e?.response?.data?.formatted_message || e?.response?.data?.message || e?.message || "";
        publishStatus.value = detail
            ? `${$gettext("Error publishing website")} (${status ? status + " — " : ""}${detail})`
            : `${$gettext("Error publishing website")}${status ? ` (${status})` : ""}.`;
        publishStatusKind.value = "alert-danger";
        notifyError(publishStatus.value);
    } finally {
        busy.value = false;
    }
};

onMounted(() => { void loadAll(); });
</script>
