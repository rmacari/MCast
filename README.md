# MCast

> **Language:** English | [Português (BR)](README.pt-BR.md) | [Español](README.es.md)

**MCast** is an open-source, self-hosted web radio management suite built on top of [AzuraCast](https://www.azuracast.com/) (GNU AGPL-3.0). It preserves 100% AzuraCast compatibility while adding a modern broadcast studio interface, pre-installed FM audio processing, AI Announcers, Live Chat, Station Website Builder, External Audio Processor Auto-Failover, Audience-Weighted Rotation, and Zero-Downtime Parallel Staging Migration.

---

## MCast vs AzuraCast — At a Glance

| Feature | MCast | AzuraCast |
| --- | :---: | :---: |
| Modern Studio UI (`Broadcast Light`, `Studio Dark`, `Midnight Neon`) + 60fps Stereo VU Meter | ✅ | — |
| Pre-installed Stereo Tool with calibrated FM preset (`mcast-default.sts`) on first boot + live status badge | ✅ | — |
| Native AI Announcers (ElevenLabs + in-panel voice cloning, Gemini 30 voices, OpenAI, DeepSeek) | ✅ | — |
| AI Content Hub (news, music facts, cultural trivia, weather & traffic for connected listener cities) | ✅ | — |
| Token Economy Mode (filters bots, internal IPs & VU Meter) + instant wake-up speech for first human | ✅ | — |
| Browser Talk On Air (live mic with automatic music ducking, no BUTT/OBS needed) | ✅ | — |
| Public Live Chat with accounts, reactions, AI moderation & delay-synced AI host messages | ✅ | — |
| Recorded & Composed Radio Shows + auto-synced public website schedule | ✅ | — |
| Top-of-Hour Time Signal (Beep) + Playlist Intro/Outro + Configurable schedule transition margin (1–5 min) | ✅ | — |
| Dedicated Jingle flag (`is_jingle`) + interactive queue with 1-click track replacement | ✅ | — |
| Music Thermometer (Like/Dislike weighted rotation) + listener song suggestion inbox | ✅ | — |
| Station Website Builder (12 themes) + AI Blog + WordPress Importer + automatic YouTube/Vimeo embeds | ✅ | — |
| Online album art search saving directly to MP3 ID3 tags + smart metadata cleaner | ✅ | — |
| Optional DMCA-safe Public Next Song + clean toggles to hide Podcasts / Playlist Groups / Master Me | ✅ | — |
| Native Clive Audio Processor (`+500` dedicated Docker ports, zero `iptables`) + 6s sustained probe failover | ✅ | — |
| Google Drive integration + 1-click built-in Network Diagnostics panel | ✅ | — |
| 3-Mode AzuraCast Migration (Local, Remote SSH+rsync 50+ GB, Web) + Zero-Downtime Parallel Staging | ✅ | — |
| Hardened security (no external `docker.sock` updater) + full EN / PT-BR / ES localization | ✅ | — |

---

## Key Features Beyond AzuraCast

- **FM Sound from Minute 1 (Stereo Tool + Clive Audio Processor)**
  - **Auto-Installed Stereo Tool:** setup and updates automatically fetch the verified `libStereoTool` binary (SHA-256) and apply the calibrated `mcast-default.sts` FM preset before Liquidsoap starts — zero extra restart and a live **Stereo Tool On/Off** badge in the dashboard.
  - **Exclusive Clive Audio Processor Integration:** sends a clean raw feed (`/_processor_in`) over dedicated `+500` Docker ports (zero `iptables`, preserving real listener IPs for MyTuner and reports) and switches live with zero listener drops. Smart Auto-Failover runs a **6-second sustained throughput & stall probe**, anti-ping-pong `Buffer emptied` protection, and immediate recovery on manual network test.
  - **Granular Master Me Control:** global and per-station toggle to enable or hide `master_me`.
- **AI Announcers & Broadcast Automation**
  - Script generation via **DeepSeek** and voice synthesis via **ElevenLabs** (including **in-panel voice cloning**), **Google Gemini TTS (30 official voices)**, or **OpenAI TTS**.
  - **AI Content Hub:** live news, music facts, cultural trivia, and **Weather & Traffic bulletins** prioritized by connected listeners' cities.
  - **Pronunciation Dictionary**, **Spoken Time Announcements**, **Top-of-Hour Beep**, and **Automatic/Manual Intro Detection (`intro_seconds`)** with **Music Bed** fallback.
  - **Token Economy Mode:** pauses AI generation when no real human listeners are connected (filtering bots, custom IPs, internal/server IPs, and active VU Meter clients), with **instant wake-up speech** when the first human tunes in.
  - **Dashboard Failure Alerts:** automatic warning banner on consecutive TTS/API errors.
- **Radio Shows, Tight Schedule & AutoDJ Precision**
  - **Recorded & Composed Shows:** combine opening/closing jingles (`Intro / Outro`), main music sources, extra playlists, and synchronized inserts — automatically reflected on the public website schedule.
  - **Configurable Schedule Transition Margin (1–5 min):** prevents AutoDJ from starting a new long song at `:59` and ensures program outros fire on time while respecting jingle tracks (`is_jingle`).
  - **DMCA-Safe Public Next Song & Clean Modules:** per-station toggle (disabled by default) for showing the upcoming track on the Public Player and Station Website, plus clean toggles to show/hide Podcasts, Playlist Groups, and Master Me.
- **Browser Live Studio & Audience Engagement**
  - **Talk On Air:** live browser mic with automatic music ducking — no BUTT/OBS required.
  - **Studio Interface:** `Broadcast Light`, `Studio Dark`, and `Midnight Neon` themes, 60fps stereo **VU Meter**, large final-seconds countdown, interactive 1-click queue replacement, and online album art search saving directly into MP3 ID3 tags.
  - **Integrated Public Live Chat & AI Moderation:** accounts, reactions, replies, customizable avatar, DeepSeek moderation, and on-air delay-synced AI host messages.
  - **Music Thermometer & Audience-Weighted Rotation:** dynamic 1–5 track weights driven by 👍/👎 listener feedback, plus a listener repertoire suggestion inbox.
  - **Station Website Builder (12 Themes) & AI Blog:** responsive radio website with live player, auto schedule, requests, chat, **WordPress Importer**, automatic 16:9 **YouTube/Vimeo embeds**, and AI-generated blog covers.
- **Cloud, Diagnostics & Hardened Security**
  - Built-in **Google Drive** support, 1-click **Network Diagnostics**, single official release channel, and removal of the external `docker.sock` updater container.

---

## Quick Installation (Docker)

```bash
mkdir -p /var/mcast && cd /var/mcast
curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/docker.sh -o docker.sh
chmod +x docker.sh
./docker.sh install
```

## Migrating from AzuraCast (Zero-Downtime Staging)

MCast supports **3 migration modes** (including 50+ GB libraries, multiple stations, playlists, schedules, history, and podcasts) with **parallel staging** and a validated cutover checklist:

```bash
./docker.sh migrate-azuracast
```

1. **Local AzuraCast (same server):** copies `media/`, `podcasts/`, and `album_art/` directly between Docker volumes and imports the SQL dump.
2. **Remote AzuraCast (another server via SSH + `rsync`):** pulls the SQL dump over SSH and syncs media directly without downloading to your computer.
3. **Web Migration Wizard (`/migrate`):** upload an AzuraCast backup `.zip` directly in your browser.

See the full guide in [docs/MIGRATION.md](docs/MIGRATION.md).

---

## Demo Station (`MCast Demo`) & Compatibility

- Fresh installs offer an optional idempotent **`MCast Demo`** station with 10 instrumental **CC BY 4.0** tracks (see [resources/demo_audio/CREDITS.md](resources/demo_audio/CREDITS.md)) verified on Icecast.
- Inside Docker, MCast intentionally preserves `/var/azuracast/...`, the `azuracast` user, and `azuracast_cli` for full AzuraCast compatibility.

## Credits & License

MCast is proudly based on **[AzuraCast](https://github.com/AzuraCast/AzuraCast)** and distributed under the **GNU Affero General Public License v3.0 (AGPL-3.0)** (see [LICENSE.md](LICENSE.md)).

### Third-Party Audio Processing Notice (Thimeo Stereo Tool)

- **[Stereo Tool](https://www.thimeo.com/stereo-tool/)** is proprietary software owned by **Thimeo Audio Technology** and is **not** covered by the GNU AGPL-3.0 license.
- The Stereo Tool shared library (`libStereoTool_intel64.so`) is **not** bundled in this repository or Docker image; it is downloaded at setup/update time from the MCast mirror **hosted with explicit permission from Thimeo** (SHA-256 verified, with fallback to Thimeo's official package).
- Free Stereo Tool features work without a key; **commercial or licensed features require an official license from Thimeo**.

- Official website & docs: `https://mcast.com.br`
- Official repository: `https://github.com/rmacari/MCast`
- Official container image (GHCR): `ghcr.io/rmacari/mcast-release:latest`
