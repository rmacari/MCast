<template>
    <div
        class="public-page mcast-public-wrapper"
        :class="{
            'mcast-mobile-hero': mobilePlayerLayout !== 'compact',
            'mcast-desktop-split': desktopPlayerLayout !== 'studio',
            'mcast-desktop-studio': desktopPlayerLayout === 'studio',
            'mcast-has-desktop-chat': isDesktopViewport && chatEnabled && (chatDesktopLayout === 'fixed' || desktopChatOpen),
        }"
    >
        <div class="mcast-desktop-shell">
        <div class="card mcast-glass-player border-0">
            <div class="mcast-p1-grid">
                <div
                    v-if="desktopPlayerLayout !== 'studio' && currentArtUrl"
                    class="mcast-p1-art-col d-none d-md-flex"
                >
                    <img
                        :src="currentArtUrl"
                        :alt="stationName"
                        class="mcast-p1-art-img"
                    >
                    <div
                        v-if="feedbackVoteUrl"
                        class="mcast-song-vote-bar d-none d-md-flex mt-3"
                    >
                        <button
                            type="button"
                            class="mcast-vote-pill"
                            :class="{ 'is-up': songVote.my_vote === 'up' }"
                            :title="$gettext('Curtir esta música')"
                            @click="submitSongVote('up')"
                        >
                            <span>👍</span>
                            <span>{{ songVote.likes }}</span>
                        </button>
                        <button
                            type="button"
                            class="mcast-vote-pill"
                            :class="{ 'is-down': songVote.my_vote === 'down' }"
                            :title="$gettext('Não curti esta música')"
                            @click="submitSongVote('down')"
                        >
                            <span>👎</span>
                            <span>{{ songVote.dislikes }}</span>
                        </button>
                    </div>
                </div>
                <div class="mcast-p1-right-col">
            <div class="card-body p-4">
                <div class="d-flex align-items-center justify-content-between gap-2 mcast-player-header" :class="stationDescription ? 'mb-1' : 'mb-3'">
                    <div class="min-w-0">
                        <h2 class="card-title mb-0 fw-bold mcast-station-name">
                            {{ stationName }}
                        </h2>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-shrink-0 mcast-player-header-actions">
                        <button
                            v-if="isDesktopViewport && showChatToggleBtn"
                            type="button"
                            class="btn btn-sm mcast-top-download-btn position-relative"
                            :class="{ 'mcast-top-chat-active': isDesktopViewport ? desktopChatOpen : mobileChatOpen }"
                            :title="$gettext('Chat ao vivo')"
                            :aria-label="$gettext('Chat ao vivo')"
                            @click="toggleChatPanel"
                        >
                            <icon-ic-chat/>
                            <span v-if="chatUnread > 0" class="mcast-chat-unread-badge">
                                {{ chatUnread > 9 ? '9+' : chatUnread }}
                            </span>
                        </button>
                        <a
                            v-if="widgetCustomization.showPlaylistButton"
                            :href="downloadPlaylistUri"
                            class="btn btn-sm mcast-top-download-btn"
                            :title="$gettext('Baixar lista de reprodução (PLS/M3U)')"
                            :aria-label="$gettext('Playlist')"
                        >
                            <icon-ic-cloud-download/>
                        </a>
                        <button
                            type="button"
                            class="btn btn-sm mcast-top-download-btn"
                            :title="$gettext('Compartilhar página da rádio')"
                            :aria-label="$gettext('Compartilhar')"
                            @click="handleShare"
                        >
                            <icon-ic-share/>
                        </button>
                        <span
                            class="badge rounded-pill d-inline-flex align-items-center gap-1 px-3 py-2"
                            style="background: rgba(16, 185, 129, 0.18); color: #34d399; border: 1px solid rgba(52, 211, 153, 0.35);"
                        >
                            <span
                                class="rounded-circle d-inline-block"
                                style="width: 7px; height: 7px; background: #34d399;"
                            />
                            {{ $gettext('LIVE') }}
                        </span>
                    </div>
                </div>
                <p
                    v-if="stationDescription"
                    class="small mb-3 opacity-75 mcast-station-desc"
                >
                    {{ stationDescription }}
                </p>

                <div
                    v-if="currentProgram"
                    class="mcast-public-program-bar mb-3"
                >
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="mcast-public-program-pill">
                            {{ $gettext('PROGRAMA') }}
                        </span>
                        <span class="fw-bold text-truncate mcast-public-program-name">
                            🎙️ {{ currentProgram }}
                        </span>
                    </div>
                    <span
                        v-if="currentProgramTime && isDesktopViewport"
                        class="font-monospace flex-shrink-0 mcast-public-program-time"
                    >
                        {{ currentProgramTime }}
                    </span>
                </div>

                <div class="stations nowplaying">
                    <radio-player
                        v-bind="player"
                        :show-program="false"
                        :show-eq-button="eqShowButton !== false"
                        :play-button-size="playButtonSize"
                        :play-button-color="playButtonColor"
                        @np_updated="onNowPlayingUpdate"
                    >
                        <template #after-song-info>
                            <div
                                v-if="feedbackVoteUrl"
                                class="mcast-song-vote-bar d-flex d-md-none"
                            >
                                <button
                                    type="button"
                                    class="mcast-vote-pill"
                                    :class="{ 'is-up': songVote.my_vote === 'up' }"
                                    :title="$gettext('Curtir esta música')"
                                    @click="submitSongVote('up')"
                                >
                                    <span>👍</span>
                                    <span>{{ songVote.likes }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="mcast-vote-pill"
                                    :class="{ 'is-down': songVote.my_vote === 'down' }"
                                    :title="$gettext('Não curti esta música')"
                                    @click="submitSongVote('down')"
                                >
                                    <span>👎</span>
                                    <span>{{ songVote.dislikes }}</span>
                                </button>
                            </div>
                        </template>
                    </radio-player>
                </div>
            </div>
            <div
                v-if="hasBottomButtons"
                class="card-body buttons pt-0 px-4 pb-4 mcast-public-btn-row"
            >
                <a
                    v-if="enableRequests && widgetCustomization.showRequestButton"
                    class="btn btn-sm mcast-player-pill mcast-player-pill-orange mcast-public-btn-eq"
                    href="#"
                    @click.prevent="openRequestModal"
                >
                    <icon-ic-help/>
                    <span>{{ $gettext('Pedir Música') }}</span>
                </a>
                <button
                    v-if="showChatToggleBtn"
                    type="button"
                    class="btn btn-sm mcast-player-pill mcast-player-pill-chat mcast-public-btn-eq position-relative"
                    @click="toggleChatPanel"
                >
                    <icon-ic-chat />
                    <span>{{ $gettext('Abrir o chat') }}</span>
                    <span v-if="chatUnread > 0" class="mcast-chat-unread-badge">
                        {{ chatUnread > 9 ? '9+' : chatUnread }}
                    </span>
                </button>
                <a
                    v-if="enableOnDemand && onDemandUri"
                    class="btn btn-sm mcast-player-pill mcast-player-pill-accent mcast-public-btn-eq"
                    :href="onDemandUri"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <icon-ic-play-arrow/>
                    <span>{{ $gettext('On-Demand') }}</span>
                </a>
                <a
                    v-if="enablePodcasts && podcastsUri"
                    class="btn btn-sm mcast-player-pill mcast-player-pill-accent mcast-public-btn-eq"
                    :href="podcastsUri"
                >
                    <icon-ic-podcasts/>
                    <span>{{ $gettext('Podcasts') }}</span>
                </a>
            </div>
            <div class="mcast-mobile-clive-pill">
                <span>⚡ POWERED BY CLIVE</span>
            </div>
                </div>
            </div>
        </div>

        <aside
            v-if="desktopPlayerLayout === 'studio'"
            class="card mcast-studio-history border-0 d-none d-md-flex"
        >
            <div class="card-body p-4 d-flex flex-column">
                <div class="text-uppercase fw-bold small mb-3" style="letter-spacing: 0.08em; color: #94a3b8; font-size: 0.72rem;">
                    {{ $gettext('Tocadas recentemente') }}
                </div>
                <div v-if="history.length === 0" class="small text-body-secondary my-auto text-center">
                    {{ $gettext('Aguardando histórico...') }}
                </div>
                <div v-else class="mcast-studio-history-list">
                    <div
                        v-for="item in history.slice(0, 5)"
                        :key="item.sh_id"
                        class="mcast-studio-history-row"
                    >
                        <img
                            v-if="item.song?.art"
                            :src="item.song.art"
                            :alt="item.song.title || ''"
                            class="rounded-2 flex-shrink-0"
                            style="width: 38px; height: 38px; object-fit: cover;"
                        >
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold text-truncate small text-white">{{ item.song?.title }}</div>
                            <div class="text-truncate" style="font-size: 0.75rem; color: #94a3b8;">{{ item.song?.artist }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </aside>

        <live-chat-panel
            v-if="isDesktopViewport && chatEnabled && chatApiUri"
            v-show="chatDesktopLayout === 'fixed' || desktopChatOpen"
            :variant="chatDesktopLayout === 'fixed' ? 'fixed' : 'drawer'"
            :station-name="stationName"
            :api-url="chatApiUri"
            :listener-count="listenerCount"
            :is-open="chatDesktopLayout === 'fixed' || desktopChatOpen"
            @close="desktopChatOpen = false"
            @unread="chatUnread = $event"
        />
        </div>

        <live-chat-panel
            v-if="!isDesktopViewport && chatEnabled && chatApiUri && chatMobileLayout === 'inline'"
            variant="inline"
            :station-name="stationName"
            :api-url="chatApiUri"
            :listener-count="listenerCount"
            :is-open="true"
            @unread="chatUnread = $event"
        />

        <div
            v-if="!isDesktopViewport && chatEnabled && chatApiUri && chatMobileLayout !== 'inline'"
            v-show="mobileChatOpen"
            class="mcast-mobile-chat-backdrop"
            @click.self="mobileChatOpen = false"
        >
            <live-chat-panel
                variant="sheet"
                :station-name="stationName"
                :api-url="chatApiUri"
                :listener-count="listenerCount"
                :is-open="mobileChatOpen"
                @close="mobileChatOpen = false"
                @unread="chatUnread = $event"
            />
        </div>
    </div>

    <div class="mcast-public-clive-badge p-1">
        <img
            :src="'/static/img/clive-banner.webp?v=3'"
            alt="Powered by Clive Audio Processor"
            class="rounded-3 d-block"
            style="height: 46px; width: auto; max-width: 220px;"
        >
    </div>

    <song-history-modal
        ref="$songHistoryModal"
        :show-album-art="player.showAlbumArt"
        :history="history"
    />

    <request-modal
        v-if="enableRequests"
        ref="$requestModal"
        v-bind="requests"
    />

    <share-modal
        ref="$shareModal"
        :station-name="stationName"
        :station-description="stationDescription"
        :current-track-title="currentTrackTitle"
        :current-track-artist="currentTrackArtist"
        :share-url="shareUrl"
        :share-message-preset="shareMessagePreset"
        :share-message-custom="shareMessageCustom"
    />

    <lightbox ref="$lightbox" />
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, useTemplateRef, watch } from "vue";
import Lightbox from "~/components/Common/Lightbox.vue";
import LiveChatPanel from "~/components/Public/FullPlayer/LiveChatPanel.vue";
import RequestModal from "~/components/Public/FullPlayer/RequestModal.vue";
import ShareModal, { buildPublicShareText, type ShareMessagePreset } from "~/components/Public/FullPlayer/ShareModal.vue";
import SongHistoryModal from "~/components/Public/FullPlayer/SongHistoryModal.vue";
import RadioPlayer, { PlayerProps } from "~/components/Public/Player.vue";
import { applyEqDefaults } from "~/functions/useEqualizer.ts";
import { RequestsProps } from "~/components/Public/Requests.vue";
import {
    ApiNowPlaying,
    ApiNowPlayingSongHistory,
} from "~/entities/ApiInterfaces.ts";
import { defaultWidgetSettings } from "~/entities/PublicPlayer.ts";
import { useProvideLightbox } from "~/vendor/lightbox";
import IconIcChat from "~icons/ic/baseline-chat";
import IconIcCloudDownload from "~icons/ic/baseline-cloud-download";
import IconIcHelp from "~icons/ic/baseline-help";
import IconIcHistory from "~icons/ic/baseline-history";
import IconIcPlayArrow from "~icons/ic/baseline-play-arrow";
import IconIcPodcasts from "~icons/ic/baseline-podcasts";
import IconIcShare from "~icons/ic/baseline-share";

const props = defineProps<{
    stationName: string;
    stationDescription?: string;
    enableRequests?: boolean;
    enableOnDemand?: boolean;
    onDemandUri?: string | null;
    enablePodcasts?: boolean;
    podcastsUri?: string | null;
    scheduleUri?: string | null;
    downloadPlaylistUri: string;
    player: PlayerProps;
    requests: RequestsProps;
    mobilePlayerLayout?: "hero" | "compact";
    desktopPlayerLayout?: "split" | "studio";
    eqShowButton?: boolean;
    eqEnabled?: boolean;
    extraListeners?: number;
    enablePublicNextSong?: boolean;
    eqPreset?: "flat" | "bass" | "vocal" | "rock" | "dance" | "podcast" | "vshape";
    eqTheme?: "a" | "b" | "c";
    playButtonSize?: "small" | "medium" | "large";
    playButtonColor?: "white" | "primary";
    shareMessagePreset?: ShareMessagePreset;
    shareMessageCustom?: string;
    chatEnabled?: boolean;
    chatDesktopLayout?: "drawer" | "fixed";
    chatMobileLayout?: "sheet" | "inline";
    chatApiUri?: string;
}>();

const widgetCustomization = computed(
    () => props.player.widgetCustomization ?? defaultWidgetSettings,
);

applyEqDefaults(
    props.eqEnabled !== false,
    props.eqPreset ?? "dance",
    props.eqTheme ?? "a",
);

const hasBottomButtons = computed(() => {
    return Boolean(
        widgetCustomization.value.showHistoryButton ||
            (props.enableRequests && widgetCustomization.value.showRequestButton) ||
            (props.enableOnDemand && props.onDemandUri) ||
            (props.enablePodcasts && props.podcastsUri),
    );
});

const history = shallowRef<ApiNowPlayingSongHistory[]>([]);
const currentArtUrl = shallowRef<string>("");
const currentTrackTitle = shallowRef<string>("");
const currentTrackArtist = shallowRef<string>("");
const currentProgram = shallowRef<string>("");
const currentProgramTime = shallowRef<string>("");
const listenerCount = shallowRef<number>(0);

const checkDesktopViewport = () => {
    if (typeof window === "undefined") return true;
    const isPhoneLandscape = window.innerHeight <= 520 && window.innerWidth > window.innerHeight;
    return window.innerWidth >= 768 && !isPhoneLandscape;
};

const isDesktopViewport = ref(checkDesktopViewport());
const desktopChatOpen = ref(true);
const mobileChatOpen = ref(false);
const chatUnread = ref(0);

const updateViewport = () => {
    isDesktopViewport.value = checkDesktopViewport();
};
onMounted(() => {
    updateViewport();
    window.addEventListener("resize", updateViewport);
    votePollTimer = setInterval(() => {
        if (typeof document !== "undefined" && document.visibilityState === "visible" && currentSongId.value) {
            void fetchSongVote(currentSongId.value);
        }
    }, 8000);
});
onBeforeUnmount(() => {
    window.removeEventListener("resize", updateViewport);
    if (votePollTimer) {
        clearInterval(votePollTimer);
        votePollTimer = null;
    }
    if (typeof document !== "undefined") {
        document.body.style.overflow = "";
    }
});

watch(mobileChatOpen, (open) => {
    if (typeof document !== "undefined") {
        document.body.style.overflow = open ? "hidden" : "";
    }
});

const showChatToggleBtn = computed(() => {
    if (!props.chatEnabled || !props.chatApiUri) return false;
    return isDesktopViewport.value
        ? props.chatDesktopLayout !== "fixed"
        : props.chatMobileLayout !== "inline";
});

const toggleChatPanel = () => {
    if (isDesktopViewport.value) {
        desktopChatOpen.value = !desktopChatOpen.value;
    } else {
        mobileChatOpen.value = !mobileChatOpen.value;
    }
};

const currentSongId = ref<string>("");
const voteBusy = ref(false);
const songVote = ref<{ likes: number; dislikes: number; my_vote: "up" | "down" | null }>({
    likes: 0,
    dislikes: 0,
    my_vote: null,
});

const feedbackVoteUrl = computed(() => {
    const base = props.chatApiUri
        ? props.chatApiUri.replace(/\/chat\/?$/, "")
        : (props.requests?.requestListUri ? props.requests.requestListUri.replace(/\/requests\/?$/, "") : "");
    return base ? `${base}/feedback/vote` : "";
});

let votePollTimer: ReturnType<typeof setInterval> | null = null;

async function fetchSongVote(songId: string) {
    if (!feedbackVoteUrl.value) return;
    try {
        const qs = songId ? `?song_id=${encodeURIComponent(songId)}&_t=${Date.now()}` : `?_t=${Date.now()}`;
        const res = await fetch(`${feedbackVoteUrl.value}${qs}`, {
            credentials: "same-origin",
            cache: "no-store",
        });
        if (!res.ok) return;
        const data = await res.json();
        if (data.song_id && !currentSongId.value) {
            currentSongId.value = String(data.song_id);
        }
        songVote.value = {
            likes: Number(data.likes ?? 0),
            dislikes: Number(data.dislikes ?? 0),
            my_vote: data.my_vote === "up" || data.my_vote === "down" ? data.my_vote : null,
        };
    } catch {
        // Silent fail on network blip
    }
}

let queuedVote: "up" | "down" | null = null;

async function submitSongVote(vote: "up" | "down") {
    if (!feedbackVoteUrl.value) return;

    queuedVote = vote;
    if (voteBusy.value) return;

    voteBusy.value = true;
    try {
        while (queuedVote !== null) {
            const currentVote = queuedVote;
            queuedVote = null;
            const res = await fetch(feedbackVoteUrl.value, {
                method: "POST",
                headers: { "Content-Type": "application/json" },
                credentials: "same-origin",
                body: JSON.stringify({
                    song_id: currentSongId.value,
                    title: currentTrackTitle.value,
                    artist: currentTrackArtist.value,
                    vote: currentVote,
                }),
            });
            if (!res.ok) continue;
            const data = await res.json();
            songVote.value = {
                likes: Number(data.likes ?? 0),
                dislikes: Number(data.dislikes ?? 0),
                my_vote: data.my_vote === "up" || data.my_vote === "down" ? data.my_vote : null,
            };
        }
    } finally {
        voteBusy.value = false;
    }
}

const onNowPlayingUpdate = (newNowPlaying: ApiNowPlaying) => {
    history.value = newNowPlaying?.song_history;
    currentArtUrl.value = newNowPlaying?.now_playing?.song?.art || "";
    currentTrackTitle.value = newNowPlaying?.now_playing?.song?.title || "";
    currentTrackArtist.value = newNowPlaying?.now_playing?.song?.artist || "";
    currentProgram.value = newNowPlaying?.current_program || "";
    currentProgramTime.value = newNowPlaying?.current_program_time || "";
    listenerCount.value = Number(newNowPlaying?.listeners?.current ?? 0) + Math.max(0, Number(props.extraListeners ?? 10) || 0);
    const nextSongId = String(newNowPlaying?.now_playing?.song?.id ?? "");
    if (nextSongId && nextSongId !== currentSongId.value) {
        currentSongId.value = nextSongId;
        void fetchSongVote(nextSongId);
    }
};

const shareUrl = computed(() => (typeof window !== "undefined" ? window.location.href : ""));
const $shareModal = useTemplateRef("$shareModal");

const handleShare = async () => {
    const url = shareUrl.value;
    const title = `${props.stationName} — Ao Vivo`;
    const text = buildPublicShareText({
        stationName: props.stationName,
        stationDescription: props.stationDescription,
        currentTrackTitle: currentTrackTitle.value,
        currentTrackArtist: currentTrackArtist.value,
        shareUrl: url,
        preset: props.shareMessagePreset,
        customTemplate: props.shareMessageCustom,
        includeSong: true,
        omitUrl: true,
    });

    const isCoarsePointer = typeof window !== "undefined" && Boolean(window.matchMedia?.("(pointer: coarse)").matches);
    if (isCoarsePointer && typeof navigator !== "undefined" && typeof navigator.share === "function") {
        try {
            await navigator.share({ title, text, url });
            return;
        } catch (err) {
            if ((err as { name?: string })?.name === "AbortError") {
                return;
            }
        }
    }

    $shareModal.value?.open();
};

const $songHistoryModal = useTemplateRef("$songHistoryModal");

const openSongHistoryModal = () => {
    $songHistoryModal.value?.open();
};

const $requestModal = useTemplateRef("$requestModal");

const openRequestModal = () => {
    $requestModal.value?.open();
};

const $lightbox = useTemplateRef("$lightbox");

useProvideLightbox($lightbox);
</script>

<style scoped>
.mcast-song-vote-bar {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    margin-top: 0.75rem;
}
.mcast-vote-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.28rem 0.72rem;
    border-radius: 999px;
    border: 1px solid rgba(148, 163, 184, 0.26);
    background: rgba(148, 163, 184, 0.12);
    color: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
}
.mcast-vote-pill:hover:not(:disabled) {
    transform: translateY(-1px);
    background: rgba(148, 163, 184, 0.22);
}
.mcast-vote-pill.is-up {
    background: rgba(16, 185, 129, 0.22);
    border-color: rgba(16, 185, 129, 0.65);
    color: #34d399;
}
.mcast-vote-pill.is-down {
    background: rgba(239, 68, 68, 0.22);
    border-color: rgba(239, 68, 68, 0.65);
    color: #f87171;
}
.mcast-top-download-btn {
    width: 34px;
    height: 34px;
    padding: 0;
    border-radius: 999px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: rgba(148, 163, 184, 0.14);
    border: 1px solid rgba(148, 163, 184, 0.25);
    color: inherit;
    opacity: 0.85;
    transition: opacity 0.15s ease, background-color 0.15s ease, transform 0.15s ease;
}
.mcast-top-download-btn:hover {
    opacity: 1;
    background: rgba(148, 163, 184, 0.24);
    transform: translateY(-1px);
}
.mcast-public-program-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    padding: 7px 12px;
    border-radius: 12px;
    background: linear-gradient(90deg, rgba(124, 58, 237, 0.22), rgba(79, 70, 229, 0.14));
    border: 1px solid rgba(139, 92, 246, 0.34);
}
.mcast-public-program-pill {
    flex-shrink: 0;
    background: #8b5cf6;
    color: #ffffff;
    font-size: 0.65rem;
    font-weight: 800;
    letter-spacing: 0.06em;
    padding: 2px 8px;
    border-radius: 999px;
}
.mcast-public-program-name {
    color: #f8fafc;
    font-size: 0.88rem;
}
.mcast-public-program-time {
    color: #c4b5fd;
    font-size: 0.78rem;
}
.mcast-public-btn-row {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 8px;
}
.mcast-public-btn-eq {
    width: 100%;
    margin: 0 !important;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    white-space: nowrap;
}
.mcast-public-btn-row > .mcast-public-btn-eq:first-child:nth-last-child(1),
.mcast-public-btn-row > .mcast-public-btn-eq:first-child:nth-last-child(3) {
    grid-column: 1 / -1;
}

.mcast-player-pill-orange {
    background: rgba(249, 115, 22, 0.2) !important;
    border: 1px solid rgba(251, 146, 60, 0.45) !important;
    color: #fed7aa !important;
}
.mcast-player-pill-orange:hover {
    background: rgba(249, 115, 22, 0.32) !important;
    color: #ffffff !important;
}
.mcast-player-pill-chat {
    background: linear-gradient(135deg, #ff5a1f, #ea580c) !important;
    border: 1px solid rgba(255, 160, 122, 0.45) !important;
    color: #ffffff !important;
    font-weight: 700;
    box-shadow: 0 6px 18px rgba(255, 90, 31, 0.28);
}
.mcast-player-pill-chat:hover {
    filter: brightness(1.06);
    color: #ffffff !important;
}
.mcast-mobile-clive-pill {
    display: none;
}

@media (min-width: 768px) {
    .mcast-public-wrapper.mcast-desktop-split,
    .mcast-public-wrapper.mcast-desktop-studio {
        width: 100% !important;
        max-width: 100% !important;
    }
    .mcast-desktop-shell {
        width: 100%;
        display: flex;
        justify-content: center;
        align-items: stretch;
        gap: 20px;
    }
    .mcast-desktop-split .mcast-glass-player {
        width: min(92vw, 820px) !important;
        max-width: 820px !important;
        border-radius: 28px;
    }
    .mcast-desktop-split .mcast-p1-grid {
        display: grid;
        grid-template-columns: 260px minmax(0, 1fr);
        align-items: center;
        gap: 0;
    }
    .mcast-desktop-split .mcast-p1-art-col {
        padding: 28px 0 28px 28px;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }
    .mcast-desktop-split .mcast-p1-art-img {
        width: 232px;
        height: 232px;
        object-fit: cover;
        border-radius: 20px;
        box-shadow: 0 22px 50px rgba(0, 0, 0, 0.55);
        border: 1px solid rgba(255, 255, 255, 0.1);
    }
    .mcast-desktop-split .mcast-p1-right-col {
        min-width: 0;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .now-playing-art) {
        display: none !important;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .now-playing-title) {
        font-size: 1.55rem;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .now-playing-artist) {
        font-size: 1.05rem;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-controls) {
        border-top: 0 !important;
        padding-top: 10px !important;
        margin-top: 10px !important;
        display: flex !important;
        flex-direction: row !important;
        flex-wrap: nowrap !important;
        align-items: center !important;
        justify-content: flex-start !important;
        gap: 16px !important;
        width: 100% !important;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button) {
        width: 48px !important;
        height: 48px !important;
        flex: 0 0 48px !important;
        color: var(--public-play-color, #f8fafc) !important;
        margin: 0 !important;
        display: inline-flex !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button svg) {
        width: 46px !important;
        height: 46px !important;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-controls-volume),
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-control-volume-slider),
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget .radio-controls > div:last-child) {
        flex: 1 1 0% !important;
        width: auto !important;
        min-width: 0 !important;
        max-width: none !important;
        margin: 0 !important;
        display: flex !important;
        align-items: center !important;
        gap: 10px !important;
    }
    .mcast-desktop-split .mcast-glass-player :deep(.radio-player-widget input[type="range"]) {
        flex: 1 1 auto !important;
        width: 100% !important;
        max-width: none !important;
    }
    .mcast-desktop-studio .mcast-desktop-shell {
        width: min(94vw, 880px);
        max-width: 880px;
        margin: 0 auto;
    }
    .mcast-desktop-studio .mcast-glass-player {
        flex: 1 1 58%;
        width: auto !important;
        max-width: 540px !important;
        border-radius: 26px;
    }
    .mcast-studio-history {
        flex: 1 1 42%;
        max-width: 340px;
        border-radius: 24px;
        background: rgba(15, 23, 42, 0.72) !important;
        border: 1px solid rgba(148, 163, 184, 0.18) !important;
        backdrop-filter: blur(18px);
    }
    .mcast-studio-history-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .mcast-studio-history-row {
        display: flex;
        align-items: center;
        gap: 10px;
        padding-bottom: 10px;
        border-bottom: 1px solid rgba(148, 163, 184, 0.12);
    }
    .mcast-studio-history-row:last-child {
        border-bottom: 0;
        padding-bottom: 0;
    }
}

@media (min-width: 641px) {
    #request_modal .modal-dialog,
    #song_history_modal .modal-dialog,
    #request_confirm_modal .modal-dialog {
        display: flex !important;
        align-items: center !important;
        min-height: calc(100vh - 2rem) !important;
        margin: 1rem auto !important;
    }
    #request_modal .modal-dialog {
        max-width: 860px !important;
        width: 92vw !important;
    }
    #song_history_modal .modal-dialog {
        max-width: 680px !important;
        width: 90vw !important;
    }
    #request_modal .modal-content,
    #song_history_modal .modal-content,
    #request_confirm_modal .modal-content {
        width: 100%;
        border-radius: 22px !important;
    }
}
@media (max-width: 640px) {
    :global(body.page-station-public-player #main) {
        padding: 0 !important;
    }
    :global(body.page-station-public-player #page-wrapper) {
        max-width: 100% !important;
        padding: 0 !important;
    }
    .mcast-mobile-hero {
        min-height: auto;
        width: 100%;
        box-sizing: border-box;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-start;
        padding: 8px 8px 16px;
    }
    .mcast-mobile-hero .mcast-desktop-shell {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 auto !important;
        padding: 0 !important;
        display: block !important;
    }
    .mcast-mobile-hero .mcast-glass-player {
        width: 100% !important;
        max-width: 100% !important;
        margin: 0 !important;
        border-radius: 20px;
    }
    .mcast-mobile-hero .mcast-glass-player .card-body {
        padding: 14px 12px 12px !important;
    }
    .mcast-player-header {
        gap: 8px !important;
    }
    .mcast-player-header-actions {
        gap: 6px !important;
    }
    .mcast-player-header-actions .mcast-song-vote-bar {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.55rem;
    margin-top: 0.75rem;
}
.mcast-vote-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    padding: 0.28rem 0.72rem;
    border-radius: 999px;
    border: 1px solid rgba(148, 163, 184, 0.26);
    background: rgba(148, 163, 184, 0.12);
    color: inherit;
    font-size: 0.82rem;
    font-weight: 600;
    cursor: pointer;
    transition: transform 0.15s ease, background-color 0.15s ease, border-color 0.15s ease;
}
.mcast-vote-pill:hover:not(:disabled) {
    transform: translateY(-1px);
    background: rgba(148, 163, 184, 0.22);
}
.mcast-vote-pill.is-up {
    background: rgba(16, 185, 129, 0.22);
    border-color: rgba(16, 185, 129, 0.65);
    color: #34d399;
}
.mcast-vote-pill.is-down {
    background: rgba(239, 68, 68, 0.22);
    border-color: rgba(239, 68, 68, 0.65);
    color: #f87171;
}
.mcast-top-download-btn {
        width: 30px;
        height: 30px;
    }
    .mcast-player-header-actions .badge {
        padding: 5px 9px !important;
        font-size: 0.7rem;
    }
    .mcast-station-name {
        font-size: 1.15rem;
        line-height: 1.2;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .mcast-station-desc {
        font-size: 0.78rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .mcast-public-program-time {
        display: none !important;
    }
    .mcast-mobile-hero .mcast-glass-player .mcast-public-btn-row {
        padding: 0 18px 18px !important;
    }
    .mcast-mobile-hero .mcast-glass-player .mcast-public-btn-row.has-mobile-chat-cta {
        padding-bottom: 10px !important;
    }
    .mcast-mobile-hero .mcast-glass-player .mcast-mobile-chat-cta-wrap {
        padding: 0 18px 16px !important;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-details) {
        flex-direction: column;
        align-items: center;
        text-align: center;
        gap: 12px;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-art) {
        width: 100% !important;
        max-width: 340px !important;
        height: auto !important;
        aspect-ratio: 1 / 1;
        margin: 4px auto 0 !important;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 20px 45px rgba(0, 0, 0, 0.55);
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-art img) {
        width: 100% !important;
        height: 100% !important;
        object-fit: cover;
        border-radius: 18px;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button) {
        width: var(--public-play-size, 72px) !important;
        height: var(--public-play-size, 72px) !important;
        min-width: var(--public-play-size, 72px) !important;
        min-height: var(--public-play-size, 72px) !important;
        color: var(--public-play-color, #f8fafc) !important;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button svg) {
        width: var(--public-play-icon-size, 28px) !important;
        height: var(--public-play-icon-size, 28px) !important;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-main) {
        width: 100%;
        align-items: center;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-title) {
        font-size: 1.2rem;
        line-height: 1.25;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .now-playing-artist) {
        font-size: 0.95rem;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .time-display) {
        width: 100%;
        margin-top: 6px;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-controls) {
        flex-direction: column;
        align-items: center;
        gap: 12px;
        margin-top: 12px !important;
        padding-top: 12px !important;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button) {
        width: var(--public-play-size, 72px);
        height: var(--public-play-size, 72px);
        margin: 0 !important;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-control-play-button svg) {
        width: var(--public-play-icon-size, 28px);
        height: var(--public-play-icon-size, 28px);
    }
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-controls-volume),
    .mcast-mobile-hero .mcast-glass-player :deep(.radio-player-widget .radio-control-volume-slider) {
        width: 100% !important;
        max-width: 100% !important;
        flex: 1 1 auto;
    }
    .mcast-mobile-hero .mcast-public-btn-eq {
        padding-top: 10px;
        padding-bottom: 10px;
        font-size: 0.85rem;
    }
    .mcast-public-clive-badge {
        display: none !important;
    }
    .mcast-mobile-clive-pill {
        display: flex;
        justify-content: center;
        padding: 0 18px 16px;
    }
    .mcast-mobile-clive-pill span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 999px;
        background: rgba(0, 0, 0, 0.35);
        border: 1px solid rgba(56, 189, 248, 0.28);
        color: #7dd3fc;
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
    }
}
</style>

<style>
/* Unscoped rules strictly limited to teleported public player modals (never affects admin tables) */
#request_modal .modal-content,
#song_history_modal .modal-content,
#request_confirm_modal .modal-content {
    color-scheme: dark;
    background-color: #0f172a !important;
    color: #f8fafc !important;
    border: 1px solid rgba(148, 163, 184, 0.25) !important;
    --bs-body-color: #f8fafc;
    --bs-emphasis-color: #ffffff;
    --bs-secondary-color: #cbd5e1;
    --bs-table-color: #f8fafc;
    --bs-table-color-state: #f8fafc;
    --bs-table-color-type: #f8fafc;
    --bs-table-bg: transparent;
    --bs-table-striped-color: #f8fafc;
    --bs-table-hover-color: #ffffff;
    --bs-table-hover-bg: rgba(148, 163, 184, 0.12);
    --bs-border-color: rgba(148, 163, 184, 0.2);
}
#request_modal .modal-content .modal-title,
#song_history_modal .modal-content .modal-title,
#request_confirm_modal .modal-content .modal-title,
#request_modal .modal-content .table,
#request_modal .modal-content .table thead th,
#request_modal .modal-content .table tbody td,
#request_modal .modal-content .table tbody td :not(button):not(.btn),
#song_history_modal .modal-content .table,
#song_history_modal .modal-content .table thead th,
#song_history_modal .modal-content .table tbody td,
#song_history_modal .modal-content .table tbody td :not(button):not(.btn),
#request_confirm_modal .modal-content label,
#request_confirm_modal .modal-content .form-check-label {
    color: #f8fafc !important;
}
#request_modal .modal-content .table,
#request_modal .modal-content .table th,
#request_modal .modal-content .table td,
#song_history_modal .modal-content .table,
#song_history_modal .modal-content .table th,
#song_history_modal .modal-content .table td {
    background-color: transparent !important;
}
#request_modal .modal-content .table tbody tr:hover > *,
#song_history_modal .modal-content .table tbody tr:hover > * {
    background-color: rgba(148, 163, 184, 0.12) !important;
    color: #ffffff !important;
}
#request_modal .modal-content .text-muted,
#request_modal .modal-content .text-body-secondary,
#request_modal .modal-content small,
#song_history_modal .modal-content .text-muted,
#song_history_modal .modal-content .text-body-secondary,
#song_history_modal .modal-content small,
#request_confirm_modal .modal-content .text-muted,
#request_confirm_modal .modal-content .form-text,
#request_confirm_modal .modal-content small {
    color: #cbd5e1 !important;
}
#request_modal .modal-content .pagination .page-link,
#song_history_modal .modal-content .pagination .page-link {
    background-color: #1e293b !important;
    color: #f8fafc !important;
    border-color: rgba(148, 163, 184, 0.3) !important;
}
#request_modal .modal-content .pagination .page-link:hover,
#song_history_modal .modal-content .pagination .page-link:hover {
    background-color: #334155 !important;
    color: #ffffff !important;
}
#request_modal .modal-content .pagination .page-item.active .page-link,
#song_history_modal .modal-content .pagination .page-item.active .page-link {
    background-color: var(--mc-primary, #f97316) !important;
    border-color: var(--mc-primary, #f97316) !important;
    color: #ffffff !important;
}
#request_modal .modal-content .form-control,
#request_modal .modal-content .form-select,
#request_confirm_modal .modal-content .form-control,
#request_confirm_modal .modal-content .form-select {
    background-color: #1e293b !important;
    color: #f8fafc !important;
    border-color: rgba(148, 163, 184, 0.3) !important;
}
#request_modal .modal-content .form-control::placeholder,
#request_confirm_modal .modal-content .form-control::placeholder {
    color: #94a3b8 !important;
}
#request_modal .modal-content .btn-close,
#song_history_modal .modal-content .btn-close,
#request_confirm_modal .modal-content .btn-close {
    filter: invert(1) grayscale(100%) brightness(200%);
}
#request_modal .modal-content ::selection,
#song_history_modal .modal-content ::selection,
#request_confirm_modal .modal-content ::selection {
    background-color: #3b82f6;
    color: #ffffff;
}
@media (min-width: 641px) {
    #request_modal .modal-dialog,
    #song_history_modal .modal-dialog,
    #request_confirm_modal .modal-dialog {
        display: flex !important;
        align-items: center !important;
        min-height: calc(100vh - 2rem) !important;
        margin: 1rem auto !important;
    }
    #request_modal .modal-dialog {
        max-width: 860px !important;
        width: 92vw !important;
    }
    #song_history_modal .modal-dialog {
        max-width: 680px !important;
        width: 90vw !important;
    }
    #request_modal .modal-content,
    #song_history_modal .modal-content,
    #request_confirm_modal .modal-content {
        width: 100%;
        border-radius: 22px !important;
    }
}
@media (max-width: 640px) {
    #request_modal .modal-dialog {
        margin: auto 0 0 0 !important;
        max-width: 100% !important;
        min-height: 100%;
        display: flex;
        align-items: flex-end;
    }
    #request_modal .modal-content {
        border-radius: 26px 26px 0 0 !important;
        border-bottom: 0 !important;
        max-height: 86dvh;
        overflow-y: auto;
        overflow-x: hidden;
        width: 100%;
    }
    #request_modal .modal-body {
        padding: 14px 12px 18px !important;
        overflow-x: hidden;
    }
}
.mcast-top-chat-active {
    border-color: rgba(255, 90, 31, 0.7) !important;
    background: rgba(255, 90, 31, 0.2) !important;
    color: #ffb08f !important;
}
.mcast-chat-unread-badge {
    position: absolute;
    top: -4px;
    right: -4px;
    min-width: 16px;
    height: 16px;
    border-radius: 999px;
    background: #ff5a1f;
    color: #ffffff;
    font-size: 0.62rem;
    font-weight: 800;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 0 4px;
}
.mcast-mobile-chat-cta {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    min-height: 50px;
    padding: 12px 16px;
    border-radius: 14px;
    font-size: 0.98rem;
    font-weight: 700;
    background: linear-gradient(135deg, #ff5a1f, #ea580c);
    color: #ffffff;
    border: 1px solid rgba(255, 160, 122, 0.45);
    box-shadow: 0 10px 26px rgba(255, 90, 31, 0.32);
    transition: transform 0.15s ease, filter 0.15s ease;
}
.mcast-mobile-chat-cta:hover,
.mcast-mobile-chat-cta:active {
    color: #ffffff;
    filter: brightness(1.06);
}
.mcast-mobile-chat-cta-meta {
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}
.mcast-mobile-chat-cta-live {
    font-size: 0.72rem;
    font-weight: 700;
    padding: 3px 9px;
    border-radius: 999px;
    background: rgba(15, 23, 42, 0.35);
    color: #dcfce7;
}
.mcast-mobile-chat-cta-unread {
    font-size: 0.72rem;
    font-weight: 800;
    padding: 3px 9px;
    border-radius: 999px;
    background: #ffffff;
    color: #c2410c;
}
.mcast-mobile-chat-backdrop {
    position: fixed;
    inset: 0;
    background: rgba(2, 6, 23, 0.72);
    backdrop-filter: blur(4px);
    display: flex;
    align-items: flex-end;
    overscroll-behavior: contain;
    touch-action: none;
    z-index: 1085;
}
@media (min-width: 768px) {
    .mcast-public-wrapper.mcast-has-desktop-chat {
        max-width: min(96vw, 1280px) !important;
        width: min(96vw, 1280px) !important;
    }
    .mcast-public-wrapper.mcast-has-desktop-chat .mcast-desktop-shell {
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        gap: 18px !important;
        width: 100% !important;
        max-width: 1280px !important;
    }
}
@media (max-width: 767px) {
    .mcast-public-program-time {
        display: none !important;
    }
}
@media (max-height: 520px) and (orientation: landscape) {
    .mcast-public-wrapper {
        padding: 10px 14px 16px !important;
    }
    .mcast-public-wrapper .mcast-glass-player {
        width: min(94vw, 760px) !important;
        max-width: 760px !important;
        margin: 0 auto;
        border-radius: 24px;
    }
    .mcast-public-wrapper .mcast-p1-grid {
        display: grid !important;
        grid-template-columns: 204px minmax(0, 1fr) !important;
        align-items: center !important;
        gap: 0 !important;
    }
    .mcast-public-wrapper .mcast-p1-art-col {
        display: flex !important;
        padding: 20px 0 20px 20px !important;
        align-items: center !important;
        justify-content: center !important;
    }
    .mcast-public-wrapper .mcast-p1-art-img {
        width: 184px !important;
        height: 184px !important;
        object-fit: cover !important;
        border-radius: 16px !important;
        box-shadow: 0 18px 40px rgba(0, 0, 0, 0.5) !important;
        border: 1px solid rgba(255, 255, 255, 0.1) !important;
    }
    .mcast-public-wrapper .mcast-p1-right-col {
        min-width: 0 !important;
    }
    .mcast-public-wrapper .mcast-glass-player .radio-player-widget .now-playing-art {
        display: none !important;
    }
    .mcast-public-wrapper .mcast-glass-player .radio-player-widget .now-playing-title {
        font-size: 1.35rem !important;
    }
    .mcast-public-wrapper .mcast-glass-player .radio-player-widget .now-playing-artist {
        font-size: 0.98rem !important;
    }
    .mcast-public-clive-badge {
        display: none !important;
    }
}


/* Tablets and phones in desktop-site mode can exceed the 640px breakpoint.
   Apply the configured play button size to touch/medium screens too. */
@media (max-width: 991.98px), (pointer: coarse) {
    .mcast-public-wrapper .mcast-glass-player .radio-player-widget .radio-control-play-button {
        width: var(--public-play-size, 72px) !important;
        height: var(--public-play-size, 72px) !important;
        min-width: var(--public-play-size, 72px) !important;
        min-height: var(--public-play-size, 72px) !important;
        color: var(--public-play-color, #f8fafc) !important;
    }
    .mcast-public-wrapper .mcast-glass-player .radio-player-widget .radio-control-play-button svg {
        width: var(--public-play-icon-size, 28px) !important;
        height: var(--public-play-icon-size, 28px) !important;
    }
}
</style>
