# MCast

> **Language:** English | [Português (BR)](README.pt-BR.md)

**MCast** is an open-source, self-hosted web radio management suite built on top of [AzuraCast](https://www.azuracast.com/) (Apache-2.0). It preserves full AzuraCast compatibility while adding modern broadcast automation, AI Announcers, Live Chat, Station Website Builder, External Audio Processor Auto-Failover, and Audience-Weighted Rotation.

---

## Key Features Beyond AzuraCast

- **AI Announcers & Broadcast Automation**
  - Script generation via **DeepSeek** and voice synthesis via **ElevenLabs** (including **in-panel voice cloning**), **Google Gemini TTS (30 official voices with gender & style)**, or **OpenAI TTS**.
  - **Pronunciation Dictionary:** custom pronunciation rules for artists, cities, and acronyms applied before TTS, with instant audio testing.
  - **Spoken Time Announcements:** AI announcers automatically announce the exact time at the top of the hour and on configurable intervals.
  - **Top-of-Hour Beep / Time Signal:** configurable broadcast time-signal audio (beep/stinger) played at the turn of every hour.
  - **Playlist & Program Intro / Outro:** automatic opening (intro) and closing (outro) jingles bound to playlists and composed radio shows.
  - **Automatic & Manual Intro Detection (`intro_seconds`):** vocal-onset analysis for clean talkovers over song intros, with automatic **Music Bed** fallback when an intro is shorter than the speech.
  - **Live Weather & Traffic Bulletins** prioritized by connected listeners' cities, plus manual speech injection and one-click queue regeneration.
  - **Token Economy Mode:** automatically pauses AI speech generation when no real human listeners are connected (filtering bots by User-Agent, custom IP list, minimum connection time, and grace period), with **instant wake-up speech** when the first human listener tunes in.
  - **Dashboard Failure Alerts:** automatic warning banner when consecutive TTS/API failures occur.
- **Browser Live Talk-Over ("Talk on Air")**
  - Speak live over playing music directly from the web dashboard with automatic music ducking — no external encoder (BUTT/OBS) required and no AutoDJ interruption.
- **Interactive Live Queue & Broadcast Studio UI**
  - One-click track replacement, instant audio preview, manual speech/bulletin insertion, and AI speech regeneration right inside the upcoming queue.
  - **Broadcast Studio Interface:** **Broadcast Light / Studio Dark** themes, large final-seconds countdown timer on the Now Playing card, and built-in stereo **VU Meter**.
- **Online Album Art Search & Smart Metadata Formatter**
  - Search and apply album artwork directly from the *Update Metadata* modal (saving directly to library MP3 tags), plus automated artist/title cleanup and standardization.
- **Integrated Public Live Chat & AI Moderation**
  - Real-time listener chat with accounts, reactions, replies, moderation/mute, **AI-powered moderation** (DeepSeek) for chat and song-request messages, customizable default listener avatar (with Gravatar + user upload priority), and **on-air synced AI host messages** (+15s post-air delay) with self-awareness so the AI never hijacks listener-to-listener conversations.
- **Music Thermometer, Repertoire Suggestions & Audience-Weighted Rotation**
  - Dynamic 1–5 track weighting driven by listener 👍/👎 feedback (top-window weighted shuffle without breaking duplicate prevention or schedules), plus zero-result search tracking and a *"Didn't find your song?"* listener suggestion inbox.
- **Radio Programs & Automatic Schedule Grid**
  - Create **Recorded Shows** (full pre-recorded audio episodes played at scheduled times) or **Composed Shows** (combining opening/closing jingles, main music sources, extra playlists, and synchronized inserts) directly in the broadcast grid.
  - **Automatic Website Schedule:** the public station website automatically generates and updates its live programming schedule directly from the programs configured in the grid.
- **Station Website Builder & AI-Assisted Blog**
  - Built-in responsive radio website generator with live player, automatic schedule, song requests, public chat, and a station blog capable of **generating new articles inspired by existing articles/sources** to speed up publishing fresh content.

---

## Broadcast Audio Processing & Exclusive Clive Integration

MCast includes a dedicated **External Audio Processor** architecture built with first-class support for the exclusive **Clive Audio Processor** service:

- **Zero-Drop Live Loop:** sends a clean raw feed (`/_processor_in`) to **Clive** and switches live to the processed return stream without disconnecting listeners.
- **Smart Auto-Failover:** monitors Clive continuously and automatically bypasses to the internal processor on outage; before switching back to Clive, runs a **6-second sustained throughput & stall probe** (plus anti-ping-pong `Buffer emptied` detection with cooldown) so unstable streams never cause audio glitches.
- **Native Stereo Tool Fallback:** runs Thimeo's native shared library (`libStereoTool_intel64.so`) in-memory inside Liquidsoap as a broadcast-grade default/fallback processor, alongside a built-in **Network Diagnostics** panel.

---

## Quick Installation (Docker)

```bash
mkdir -p /var/mcast && cd /var/mcast
curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/docker.sh -o docker.sh
chmod +x docker.sh
./docker.sh install
```

## Migrating from AzuraCast

MCast supports **3 migration modes** (including large 50+ GB libraries, multiple stations, playlists, schedules, history, and podcasts):

```bash
./docker.sh migrate-azuracast
```

1. **Local AzuraCast (same server):** copies `media/`, `podcasts/`, and `album_art/` directly between Docker volumes and imports the SQL dump.
2. **Remote AzuraCast (another server via SSH + `rsync`):** pulls the SQL dump over SSH and syncs media directly to the new server without downloading to your computer.
3. **Web Migration Wizard (`/migrate`):** upload an AzuraCast backup `.zip` directly in your browser.

See the full guide in [docs/MIGRATION.md](docs/MIGRATION.md).

---

## Internal Compatibility Note

For full compatibility with AzuraCast upgrades, plugins, and station migrations, MCast intentionally preserves the internal container directory layout (`/var/azuracast/...`), system user (`azuracast`), and CLI entrypoint (`azuracast_cli`) inside the Docker container, while exposing MCast paths (`/var/mcast`) and branding on the host and web interface.

---

## Demo Station (`MCast Demo`)

At the end of a fresh install (without migration), the installer offers **Create a demo station (`MCast Demo`)** — enabled by default and skippable (`MCAST_CREATE_DEMO=0`). It creates an idempotent station with 10 instrumental tracks licensed under **CC BY 4.0** (Kevin MacLeod — incompetech.com), AutoDJ enabled, and no jingles/TTS, showing player and panel links after verifying decodable audio on Icecast.

Full per-track credits, ISRCs, sources, and CC BY 4.0 licensing are kept separate from the code license in [resources/demo_audio/CREDITS.md](resources/demo_audio/CREDITS.md).

## Credits & License

MCast is proudly based on **[AzuraCast](https://github.com/AzuraCast/AzuraCast)** and distributed under the **Apache License 2.0** (see [LICENSE.md](LICENSE.md)).
- Official repository: `https://github.com/rmacari/MCast`
- Official container image (GHCR): `ghcr.io/rmacari/mcast-release:latest`
