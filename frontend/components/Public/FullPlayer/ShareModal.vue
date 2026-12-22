<template>
    <Teleport to="body">
        <div
            v-if="isOpen"
            class="mcast-share-backdrop"
            role="dialog"
            aria-modal="true"
            :aria-label="modalTitle"
            @click.self="close"
        >
            <div class="mcast-share-card">
                <div class="mcast-share-header">
                    <h3 class="mcast-share-title">{{ modalTitle }}</h3>
                    <button
                        type="button"
                        class="mcast-share-close"
                        :aria-label="$gettext('Close')"
                        @click="close"
                    >
                        ✕
                    </button>
                </div>

                <label v-if="hasTrack" class="mcast-share-check">
                    <input v-model="includeSong" type="checkbox">
                    <span>{{ $gettext('Include currently playing song') }}</span>
                </label>

                <div class="mcast-share-preview">{{ shareText }}</div>

                <div class="mcast-share-grid">
                    <button
                        type="button"
                        class="mcast-share-btn mcast-share-btn-primary"
                        :class="{ 'is-copied': copied }"
                        @click="copyLink"
                    >
                        <icon-ic-check v-if="copied"/>
                        <icon-ic-content-copy v-else/>
                        <span>{{ copied ? $gettext('Link copied!') : $gettext('Copy station link') }}</span>
                    </button>

                    <a
                        class="mcast-share-btn"
                        :href="whatsappUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <span>WhatsApp</span>
                    </a>
                    <a
                        class="mcast-share-btn"
                        :href="telegramUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <span>Telegram</span>
                    </a>
                    <a
                        class="mcast-share-btn"
                        :href="twitterUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <span>X / Twitter</span>
                    </a>
                    <a
                        class="mcast-share-btn"
                        :href="facebookUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        <span>Facebook</span>
                    </a>
                </div>

                <div v-if="qrDataUrl" class="mcast-share-qr">
                    <img :src="qrDataUrl" :alt="$gettext('Station QR Code')" class="mcast-share-qr-img">
                    <div>
                        <div class="fw-bold small text-white">{{ $gettext('Listen on mobile (QR Code)') }}</div>
                        <div class="mcast-share-qr-sub">
                            {{ $gettext('Point your camera to open the player directly on iPhone or Android.') }}
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script lang="ts">
export type ShareMessagePreset = "listening" | "now_playing" | "custom";

function detectShareLang(explicit?: string): "pt" | "es" | "en" {
    const raw = (explicit
        || (typeof document !== "undefined"
            ? (document.cookie.match(/(?:^|;\s*)mcast_locale=([^;]+)/)?.[1] || document.documentElement.lang || "")
            : "")
    ).toLowerCase();
    if (raw.startsWith("pt")) return "pt";
    if (raw.startsWith("es")) return "es";
    return "en";
}

export function buildPublicShareText(opts: {
    stationName: string;
    stationDescription?: string;
    currentTrackTitle?: string;
    currentTrackArtist?: string;
    shareUrl: string;
    preset?: ShareMessagePreset;
    customTemplate?: string;
    includeSong?: boolean;
    omitUrl?: boolean;
    locale?: string;
}): string {
    const preset = opts.preset ?? "listening";
    const lang = detectShareLang(opts.locale);
    const title = opts.currentTrackTitle?.trim() || "";
    const artist = opts.currentTrackArtist?.trim() || "";
    const songPart = opts.includeSong !== false && title
        ? (artist ? `${title} – ${artist}` : title)
        : "";
    const url = opts.omitUrl ? "" : opts.shareUrl;
    const desc = opts.stationDescription?.trim() || "";

    if (preset === "custom" && opts.customTemplate?.trim()) {
        let out = opts.customTemplate
            .replace(/\{station\}/g, opts.stationName)
            .replace(/\{song\}/g, songPart)
            .replace(/\{url\}/g, url)
            .replace(/[ \t]+\n/g, "\n")
            .replace(/\n{3,}/g, "\n\n")
            .trim();
        if (!opts.omitUrl && opts.shareUrl && !opts.customTemplate.includes("{url}")) {
            out = `${out}\n${opts.shareUrl}`;
        }
        return out;
    }

    if (preset === "now_playing") {
        if (songPart) {
            const base = lang === "pt"
                ? `🎧 Tocando agora na ${opts.stationName}: ${songPart}. Ouça ao vivo:`
                : lang === "es"
                    ? `🎧 Sonando ahora en ${opts.stationName}: ${songPart}. Escucha en vivo:`
                    : `🎧 Now playing on ${opts.stationName}: ${songPart}. Listen live:`;
            return opts.omitUrl ? base : `${base} ${opts.shareUrl}`;
        }
        const base = lang === "pt"
            ? `🎧 Ouça ao vivo ${opts.stationName}!${desc ? ` ${desc}` : ""}`
            : lang === "es"
                ? `🎧 ¡Escucha en vivo ${opts.stationName}!${desc ? ` ${desc}` : ""}`
                : `🎧 Listen live to ${opts.stationName}!${desc ? ` ${desc}` : ""}`;
        return opts.omitUrl ? base : `${base} ${opts.shareUrl}`;
    }

    // Default: "listening"
    if (songPart) {
        const base = lang === "pt"
            ? `🎧 Estou ouvindo agora na ${opts.stationName}:\n${songPart}. Ouça comigo ao vivo:`
            : lang === "es"
                ? `🎧 Estoy escuchando ahora en ${opts.stationName}:\n${songPart}. Escucha en vivo conmigo:`
                : `🎧 I'm listening now on ${opts.stationName}:\n${songPart}. Listen live with me:`;
        return opts.omitUrl ? base : `${base}\n${opts.shareUrl}`;
    }
    const base = lang === "pt"
        ? `🎧 Estou ouvindo agora na ${opts.stationName}! Ouça comigo ao vivo:`
        : lang === "es"
            ? `🎧 ¡Estoy escuchando ahora en ${opts.stationName}! Escucha en vivo conmigo:`
            : `🎧 I'm listening now on ${opts.stationName}! Listen live with me:`;
    return opts.omitUrl ? base : `${base}\n${opts.shareUrl}`;
}
</script>

<script setup lang="ts">
import QRCode from "qrcode";
import { computed, onBeforeUnmount, ref } from "vue";
import { useTranslate } from "~/vendor/gettext.ts";
import IconIcCheck from "~icons/ic/baseline-check";
import IconIcContentCopy from "~icons/ic/baseline-content-copy";

const { $gettext } = useTranslate();

const props = defineProps<{
    stationName: string;
    stationDescription?: string;
    currentTrackTitle?: string;
    currentTrackArtist?: string;
    shareUrl: string;
    shareMessagePreset?: ShareMessagePreset;
    shareMessageCustom?: string;
}>();

const isOpen = ref(false);
const includeSong = ref(true);
const copied = ref(false);
const qrDataUrl = ref("");
let copyTimer: ReturnType<typeof setTimeout> | null = null;

const modalTitle = computed(() => `Compartilhar ${props.stationName}`);
const hasTrack = computed(() => Boolean(props.currentTrackTitle?.trim()));
const shareText = computed(() => buildPublicShareText({
    stationName: props.stationName,
    stationDescription: props.stationDescription,
    currentTrackTitle: props.currentTrackTitle,
    currentTrackArtist: props.currentTrackArtist,
    shareUrl: props.shareUrl,
    preset: props.shareMessagePreset,
    customTemplate: props.shareMessageCustom,
    includeSong: includeSong.value,
}));

const whatsappUrl = computed(() => `https://wa.me/?text=${encodeURIComponent(shareText.value)}`);
const telegramUrl = computed(
    () => `https://t.me/share/url?url=${encodeURIComponent(props.shareUrl)}&text=${encodeURIComponent(shareText.value)}`,
);
const twitterUrl = computed(() => `https://twitter.com/intent/tweet?text=${encodeURIComponent(shareText.value)}`);
const facebookUrl = computed(() => `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(props.shareUrl)}`);

const onKeyDown = (event: KeyboardEvent) => {
    if (event.key === "Escape" && isOpen.value) {
        close();
    }
};

const open = async () => {
    isOpen.value = true;
    copied.value = false;
    window.addEventListener("keydown", onKeyDown);
    if (props.shareUrl) {
        try {
            qrDataUrl.value = await QRCode.toDataURL(props.shareUrl, {
                width: 160,
                margin: 1,
                color: { dark: "#0f172a", light: "#ffffff" },
            });
        } catch {
            qrDataUrl.value = "";
        }
    }
};

const close = () => {
    isOpen.value = false;
    window.removeEventListener("keydown", onKeyDown);
};

const copyLink = async () => {
    const text = props.shareUrl;
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const el = document.createElement("textarea");
        el.value = text;
        el.setAttribute("readonly", "");
        el.style.position = "fixed";
        el.style.opacity = "0";
        document.body.appendChild(el);
        el.select();
        document.execCommand("copy");
        document.body.removeChild(el);
    }
    copied.value = true;
    if (copyTimer) clearTimeout(copyTimer);
    copyTimer = setTimeout(() => {
        copied.value = false;
    }, 2200);
};

onBeforeUnmount(() => {
    window.removeEventListener("keydown", onKeyDown);
    if (copyTimer) clearTimeout(copyTimer);
});

defineExpose({ open, close });
</script>

<style scoped>
.mcast-share-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(2, 6, 23, 0.72);
    backdrop-filter: blur(6px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 16px;
    z-index: 1090;
}
.mcast-share-card {
    width: 100%;
    max-width: 430px;
    background: #0f172a;
    border: 1px solid rgba(148, 163, 184, 0.24);
    border-radius: 20px;
    padding: 20px;
    color: #f8fafc;
    box-shadow: 0 28px 70px rgba(0, 0, 0, 0.65);
}
.mcast-share-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.mcast-share-title {
    margin: 0;
    font-size: 1.05rem;
    font-weight: 700;
}
.mcast-share-close {
    width: 30px;
    height: 30px;
    border-radius: 999px;
    border: 1px solid rgba(148, 163, 184, 0.25);
    background: rgba(148, 163, 184, 0.14);
    color: #f8fafc;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
}
.mcast-share-check {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 0.84rem;
    color: #cbd5e1;
    margin-bottom: 10px;
    cursor: pointer;
}
.mcast-share-preview {
    background: rgba(2, 6, 23, 0.72);
    border: 1px solid rgba(148, 163, 184, 0.18);
    border-radius: 12px;
    padding: 11px 12px;
    font-size: 0.83rem;
    color: #e2e8f0;
    line-height: 1.45;
    margin-bottom: 14px;
    word-break: break-word;
    white-space: pre-line;
}
.mcast-share-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 8px;
    margin-bottom: 14px;
}
.mcast-share-btn {
    border: 1px solid rgba(148, 163, 184, 0.2);
    background: rgba(30, 41, 59, 0.72);
    color: #f8fafc;
    border-radius: 11px;
    padding: 10px 12px;
    font-size: 0.84rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    text-decoration: none;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}
.mcast-share-btn:hover {
    background: rgba(51, 65, 85, 0.85);
    color: #ffffff;
}
.mcast-share-btn-primary {
    grid-column: span 2;
    background: #ff5a1f;
    border-color: #ff5a1f;
    color: #ffffff;
}
.mcast-share-btn-primary:hover {
    background: #ea4d14;
    border-color: #ea4d14;
}
.mcast-share-btn-primary.is-copied {
    background: #059669;
    border-color: #10b981;
}
.mcast-share-qr {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px;
    border-radius: 12px;
    background: rgba(2, 6, 23, 0.6);
    border: 1px solid rgba(148, 163, 184, 0.16);
}
.mcast-share-qr-img {
    width: 68px;
    height: 68px;
    border-radius: 8px;
    background: #ffffff;
    padding: 3px;
    flex-shrink: 0;
}
.mcast-share-qr-sub {
    font-size: 0.75rem;
    color: #94a3b8;
    margin-top: 2px;
    line-height: 1.35;
}
</style>
