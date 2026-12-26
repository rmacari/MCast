<?php

declare(strict_types=1);

namespace App\Service\StationWebsite;

final class SiteAssets
{
    /** @param array<string, mixed> $config */
    public static function buildCss(array $config): string
    {
        $accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($config['accent_color'] ?? ''))
            ? (string)$config['accent_color']
            : '#ff5a1f';
        $secondary = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($config['secondary_color'] ?? ''))
            ? (string)$config['secondary_color']
            : '#3b82f6';
        $bgDark = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($config['bg_dark'] ?? ''))
            ? (string)$config['bg_dark']
            : '#070b14';
        $bgLight = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($config['bg_light'] ?? ''))
            ? (string)$config['bg_light']
            : '#f6f7fb';

        return <<<CSS
:root {
  --accent: {$accent};
  --secondary: {$secondary};
  --radius: 18px;
  --font-sans: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
  --font-display: 'Inter', system-ui, -apple-system, sans-serif;
  --bg: {$bgDark};
  --bg-2: color-mix(in srgb, {$bgDark} 88%, #1e293b);
  --surface: color-mix(in srgb, {$bgDark} 76%, #1e293b);
  --surface-hover: color-mix(in srgb, {$bgDark} 66%, #334155);
  --border: rgba(255, 255, 255, 0.08);
  --text: #f8fafc;
  --muted: #94a3b8;
  --shadow: 0 18px 44px rgba(2, 6, 23, 0.45);
}
html[data-color-mode="light"] {
  --bg: {$bgLight};
  --bg-2: #f1f5f9;
  --surface: #ffffff;
  --surface-hover: #f8fafc;
  --border: rgba(15, 23, 42, 0.08);
  --text: #0f172a;
  --muted: #475569;
  --shadow: 0 8px 30px rgba(15, 23, 42, 0.06);
}

/* Theme 1: Studio (Modern Broadcast Console) */
html[data-theme="studio"] body {
  background-image: radial-gradient(850px 380px at 12% -8%, color-mix(in srgb, var(--accent) 10%, transparent), transparent 62%),
                    radial-gradient(680px 340px at 88% -4%, color-mix(in srgb, var(--secondary) 8%, transparent), transparent 58%);
}
html[data-theme="studio"][data-color-mode="light"] body {
  background-image: radial-gradient(900px 360px at 15% -10%, color-mix(in srgb, var(--accent) 5%, transparent), transparent 60%),
                    radial-gradient(700px 320px at 85% -5%, color-mix(in srgb, var(--secondary) 4%, transparent), transparent 55%);
}

/* Theme 2: Editorial (Cultural Magazine) */
html[data-theme="editorial"] {
  --radius: 6px;
  --font-display: Georgia, 'Times New Roman', serif;
}
html[data-theme="editorial"] .header-inner { flex-direction: column; padding: 1.1rem 0 0.75rem; gap: 0.7rem; }
html[data-theme="editorial"] .brand { font-family: var(--font-display); font-size: 1.65rem; letter-spacing: -0.02em; }
html[data-theme="editorial"] .hero { background: var(--surface); border-top: 3px solid var(--accent); box-shadow: none; }
html[data-theme="editorial"] .site-card { box-shadow: none; }

/* Theme 3: Minimal (Clean & Airy - legacy) */
html[data-theme="minimal"] {
  --radius: 12px;
  --shadow: none;
}
html[data-theme="minimal"] .site-header { background: var(--bg); backdrop-filter: none; }
html[data-theme="minimal"] .hero { background: transparent; border: 1px solid var(--border); padding: 1.75rem; }

/* Theme: Editorial Magazine (Revista Cultural) */
html[data-theme="magazine"] {
  --radius: 2px;
  --font-display: Georgia, 'Playfair Display', 'Times New Roman', serif;
  --shadow: none;
}
html[data-theme="magazine"][data-color-mode="light"] {
  --bg: #faf8f5;
  --bg-2: #f1ede6;
  --surface: #ffffff;
  --text: #18181b;
  --muted: #52525b;
  --border: #18181b;
}
html[data-theme="magazine"][data-color-mode="dark"] {
  --bg: #121110;
  --bg-2: #1c1a18;
  --surface: #181614;
  --border: rgba(245, 240, 232, 0.28);
}
html[data-theme="magazine"] .site-header { border-bottom: 2px solid var(--border); background: var(--bg); backdrop-filter: none; }
html[data-theme="magazine"] .header-inner { flex-direction: column; padding: 1.15rem 0 0.85rem; gap: 0.65rem; }
html[data-theme="magazine"] .brand { font-family: var(--font-display); font-size: 1.85rem; letter-spacing: -0.02em; }
html[data-theme="magazine"] .hero { background: var(--surface); border: 1px solid var(--border); border-top: 4px solid var(--accent); box-shadow: none; }
html[data-theme="magazine"] .site-card,
html[data-theme="magazine"] .blog-hero-card,
html[data-theme="magazine"] .article-wrap { border: 1px solid var(--border); box-shadow: none; }
html[data-theme="magazine"] .pill { border-radius: 2px; text-transform: uppercase; letter-spacing: 0.06em; }

/* Theme: Neon Cyber Radio (Eletrônico / Noturno) */
html[data-theme="cyber"] {
  --radius: 16px;
  --accent: #00f0ff;
  --secondary: #ff2a85;
}
html[data-theme="cyber"][data-color-mode="dark"] {
  --bg: #07070f;
  --bg-2: #0f1021;
  --surface: rgba(16, 18, 36, 0.82);
  --text: #f0f6ff;
  --muted: #9aa7c7;
  --border: rgba(0, 240, 255, 0.28);
  --shadow: 0 0 28px rgba(0, 240, 255, 0.12), 0 12px 30px rgba(0, 0, 0, 0.55);
}
html[data-theme="cyber"][data-color-mode="light"] {
  --bg: #eef4ff;
  --bg-2: #e0e9ff;
  --surface: rgba(255, 255, 255, 0.9);
  --accent: #0284c7;
  --secondary: #e11d48;
  --border: rgba(2, 132, 199, 0.28);
}
html[data-theme="cyber"] body {
  background-image: radial-gradient(700px 360px at 10% 0%, rgba(0, 240, 255, 0.16), transparent 60%),
                    radial-gradient(640px 340px at 90% 5%, rgba(255, 42, 133, 0.16), transparent 58%);
}
html[data-theme="cyber"] .site-card,
html[data-theme="cyber"] .blog-hero-card,
html[data-theme="cyber"] .hero { backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); }
html[data-theme="cyber"] .btn-primary { background: linear-gradient(135deg, var(--accent), var(--secondary)); color: #05060c; font-weight: 800; }

/* Theme: Indie Brutalist (Suíço / Ousado) */
html[data-theme="brutalist"] {
  --radius: 0px;
  --shadow: 5px 5px 0 #000000;
}
html[data-theme="brutalist"][data-color-mode="light"] {
  --bg: #fffdf5;
  --bg-2: #f4efe0;
  --surface: #ffffff;
  --text: #09090b;
  --muted: #3f3f46;
  --border: #09090b;
}
html[data-theme="brutalist"][data-color-mode="dark"] {
  --bg: #111111;
  --bg-2: #1c1c1c;
  --surface: #181818;
  --border: #f5f5f5;
  --shadow: 5px 5px 0 var(--accent);
}
html[data-theme="brutalist"] .site-header { border-bottom: 3px solid var(--border); background: var(--bg); backdrop-filter: none; }
html[data-theme="brutalist"] .hero,
html[data-theme="brutalist"] .site-card,
html[data-theme="brutalist"] .blog-hero-card,
html[data-theme="brutalist"] .article-wrap { border: 2px solid var(--border); box-shadow: var(--shadow); }
html[data-theme="brutalist"] .btn-primary,
html[data-theme="brutalist"] .pill { border-radius: 0; border: 2px solid var(--border); box-shadow: 3px 3px 0 var(--border); font-weight: 800; text-transform: uppercase; }
html[data-theme="brutalist"] h1,
html[data-theme="brutalist"] h2,
html[data-theme="brutalist"] h3 { text-transform: uppercase; letter-spacing: -0.03em; font-weight: 900; }

/* Theme: Vinyl Warm Studio (Analógico / Hi-Fi) */
html[data-theme="vinyl"] {
  --radius: 14px;
  --font-display: Georgia, 'Times New Roman', serif;
  --accent: #e8a849;
  --secondary: #c96f32;
}
html[data-theme="vinyl"][data-color-mode="dark"] {
  --bg: #1a1614;
  --bg-2: #241e1b;
  --surface: #211b18;
  --text: #f5ebd6;
  --muted: #bfa98e;
  --border: rgba(232, 168, 73, 0.25);
  --shadow: 0 14px 36px rgba(0, 0, 0, 0.45);
}
html[data-theme="vinyl"][data-color-mode="light"] {
  --bg: #f6efe4;
  --bg-2: #ebe0cf;
  --surface: #fffaf2;
  --text: #2a211b;
  --muted: #6e5a4b;
  --accent: #b86b1b;
  --border: rgba(138, 94, 48, 0.24);
}
html[data-theme="vinyl"] body {
  background-image: radial-gradient(820px 380px at 50% -10%, rgba(232, 168, 73, 0.14), transparent 65%);
}
html[data-theme="vinyl"] .btn-primary { color: #1a1614; font-weight: 800; }

/* Theme: Minimal Air (Ultra-Clean / Glass) */
html[data-theme="air"] {
  --radius: 24px;
  --shadow: 0 10px 32px rgba(15, 23, 42, 0.06);
}
html[data-theme="air"][data-color-mode="light"] {
  --bg: #f5f7fa;
  --bg-2: #edf1f7;
  --surface: rgba(255, 255, 255, 0.84);
  --border: rgba(15, 23, 42, 0.07);
}
html[data-theme="air"][data-color-mode="dark"] {
  --bg: #0c0e14;
  --bg-2: #151923;
  --surface: rgba(24, 28, 39, 0.78);
  --border: rgba(255, 255, 255, 0.08);
}
html[data-theme="air"] .site-card,
html[data-theme="air"] .blog-hero-card,
html[data-theme="air"] .hero,
html[data-theme="air"] .article-wrap { backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px); }
html[data-theme="air"] .site-header { background: color-mix(in srgb, var(--surface) 80%, transparent); backdrop-filter: blur(20px); -webkit-backdrop-filter: blur(20px); }

* { box-sizing: border-box; }
body { margin: 0; font-family: var(--font-sans); background: var(--bg); color: var(--text); line-height: 1.65; min-height: 100vh; display: flex; flex-direction: column; -webkit-font-smoothing: antialiased; }
h1, h2, h3 { font-family: var(--font-display); letter-spacing: -0.02em; line-height: 1.2; }
a { color: var(--accent); text-decoration: none; }
a:hover { text-decoration: underline; }
img { max-width: 100%; height: auto; }
.container { width: 100%; max-width: 1120px; margin: 0 auto; padding: 0 1.25rem; }

.site-header { position: sticky; top: 0; z-index: 40; backdrop-filter: blur(14px); background: color-mix(in srgb, var(--bg) 84%, transparent); border-bottom: 1px solid var(--border); }
.header-inner { display: flex; align-items: center; justify-content: space-between; gap: 1rem; min-height: 70px; flex-wrap: wrap; padding: 0.5rem 1.25rem; }
.brand { display: inline-flex; align-items: center; gap: 0.65rem; font-weight: 800; font-size: 1.18rem; color: var(--text); text-decoration: none; }
.brand img { height: 38px; width: auto; border-radius: 8px; }
.nav { display: flex; align-items: center; gap: 0.25rem; flex-wrap: wrap; }
.nav a { color: var(--muted); font-weight: 600; font-size: 0.9rem; padding: 0.45rem 0.85rem; border-radius: 999px; transition: all .15s ease; }
.nav a:hover, .nav a.active { color: var(--text); background: var(--surface); text-decoration: none; }
.nav a.active { box-shadow: inset 0 0 0 1px var(--border); }
.mode-btn { border: 1px solid var(--border); background: var(--surface); color: var(--text); border-radius: 999px; padding: 0.4rem 0.8rem; cursor: pointer; font-size: 0.84rem; font-weight: 600; margin-left: 0.35rem; }

main, main.container { flex: 1; padding: 2rem 1.25rem 3.5rem; }

.hero { border-radius: var(--radius); background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 8%, var(--surface)), var(--surface) 65%); border: 1px solid var(--border); padding: 1.35rem 1.75rem; box-shadow: var(--shadow); margin-bottom: 1.75rem; }
html[data-color-mode="light"] .hero,
html[data-color-mode="light"] .program-hero { background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 4%, #ffffff), #ffffff 60%); border-color: rgba(15, 23, 42, 0.08); }
.hero-grid { display: grid; grid-template-columns: 1.15fr 0.95fr; gap: 1.5rem; align-items: center; }
.hero h1 { margin: 0 0 0.25rem; font-size: clamp(1.6rem, 2.8vw, 2.15rem); }
.hero p { margin: 0 0 0.85rem; color: var(--muted); font-size: 0.95rem; max-width: 52ch; }
.hero .btn-primary { padding: 0.52rem 1.15rem; font-size: 0.88rem; }
.hero .player-card { padding: 0.85rem 1rem; gap: 0.55rem; }
.hero .np-row { gap: 0.85rem; }
.hero .np-art { width: 72px; height: 72px; border-radius: 12px; }

.player-card { background: var(--bg-2); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.4rem; display: flex; flex-direction: column; gap: 1rem; }
.np-row { display: flex; align-items: center; gap: 1.15rem; }
.np-art { width: 140px; height: 140px; border-radius: 16px; object-fit: cover; background: var(--surface); border: 1px solid var(--border); box-shadow: 0 10px 26px rgba(2, 6, 23, 0.22); flex-shrink: 0; }
.chat-layout .np-row { flex-direction: column; text-align: center; gap: 0.85rem; }
.chat-layout .np-art { width: 220px; height: 220px; border-radius: 18px; }
.chat-layout .player-controls { justify-content: center; }
.np-badge { display: inline-flex; align-items: center; gap: 0.4rem; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; color: #22c55e; margin-bottom: 0.25rem; }
.np-title { font-weight: 800; font-size: 1.1rem; line-height: 1.25; }
.np-artist { color: var(--muted); font-size: 0.92rem; margin-top: 0.15rem; }
.vote-row { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
.chat-layout .vote-row { justify-content: center; }
.vote-btn { display: inline-flex; align-items: center; gap: 0.35rem; padding: 0.35rem 0.75rem; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-size: 0.84rem; font-weight: 700; cursor: pointer; transition: all .15s ease; }
.vote-btn:hover { border-color: var(--accent); }
#mcast-like-btn.is-active { background: rgba(22, 163, 74, 0.16); border-color: #16a34a; color: #16a34a; }
#mcast-dislike-btn.is-active { background: rgba(220, 38, 38, 0.16); border-color: #dc2626; color: #dc2626; }
.player-controls { display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap; }
.radio-eq-panel {
  --eq-bg: linear-gradient(180deg, #171d25, #0c1016); --eq-text: #e5e7eb; --eq-muted: #8e9aa8; --eq-border: #2d3745; --eq-accent: #ff7a1a;
  --eq-rail: #05080b; --eq-rail-border: #26313d; --eq-fill: #ff7a1a; --eq-cap: linear-gradient(180deg, #f2f6fa, #9ba7b3 55%, #68737e);
  --eq-chip-bg: #111820; --eq-chip-ink: #160d06; --eq-btn-bg: #1b232d; --eq-btn-text: #cfd6df;
  width: min(560px, 94vw); max-height: min(84vh, 620px); overflow-y: auto; padding: 14px 16px 12px; border-radius: 10px;
  border: 1px solid var(--eq-border); background: var(--eq-bg); color: var(--eq-text);
  box-shadow: 0 28px 80px rgba(0, 0, 0, 0.6), inset 0 1px 0 rgba(255, 255, 255, 0.05); position: relative;
}
.radio-eq-header { display: flex; align-items: center; gap: 10px; padding-bottom: 11px; border-bottom: 1px solid var(--eq-border); cursor: grab; user-select: none; touch-action: none; }
.radio-eq-header:active { cursor: grabbing; }
.radio-eq-grip { display: grid; grid-template-columns: repeat(2, 3px); gap: 3px; }
.radio-eq-grip span { width: 3px; height: 3px; border-radius: 99px; background: var(--eq-muted); opacity: 0.55; }
.radio-eq-title { font-family: "Barlow Condensed", "Arial Narrow", system-ui, sans-serif; font-size: 16px; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; color: var(--eq-text); }
.radio-eq-drag-note { margin-left: auto; font-family: ui-monospace, monospace; font-size: 10px; color: var(--eq-muted); letter-spacing: 0.02em; }
.radio-eq-close { flex: 0 0 auto; width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid transparent; border-radius: 6px; background: transparent; color: var(--eq-muted); font-size: 18px; line-height: 1; padding: 0; cursor: pointer; }
.radio-eq-close:hover { color: var(--eq-text); border-color: var(--eq-border); background: var(--eq-chip-bg); }
.radio-eq-toolbar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 12px; }
.radio-eq-presets { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.radio-eq-chip { font-size: 11px; line-height: 1.2; padding: 5px 10px; border-radius: 99px; border: 1px solid var(--eq-border); background: var(--eq-chip-bg); color: var(--eq-muted); cursor: pointer; white-space: nowrap; }
.radio-eq-chip.is-active { background: var(--eq-accent); border-color: var(--eq-accent); color: var(--eq-chip-ink); font-weight: 700; }
.radio-eq-chip:disabled { opacity: 0.35; cursor: not-allowed; }
.radio-eq-actions { display: flex; align-items: center; gap: 6px; margin-left: auto; }
.radio-eq-btn { font-size: 11px; line-height: 1.2; padding: 6px 11px; border-radius: 6px; border: 1px solid var(--eq-border); background: var(--eq-btn-bg); color: var(--eq-btn-text); cursor: pointer; white-space: nowrap; }
.radio-eq-save { background: var(--eq-accent); border-color: var(--eq-accent); color: var(--eq-chip-ink); font-weight: 700; }
.radio-eq-bands { display: grid; grid-template-columns: repeat(11, minmax(0, 1fr)); gap: 4px; margin-top: 16px; }
.radio-eq-band { display: flex; flex-direction: column; align-items: center; gap: 6px; }
.radio-eq-value { font-family: ui-monospace, monospace; font-size: 11px; color: var(--eq-accent); font-variant-numeric: tabular-nums; }
.radio-eq-fader { position: relative; width: 30px; height: 190px; cursor: ns-resize; touch-action: none; }
.radio-eq-rail { position: absolute; left: 50%; top: 0; bottom: 0; width: 10px; transform: translateX(-50%); border-radius: 99px; background: var(--eq-rail); border: 1px solid var(--eq-rail-border); box-shadow: inset 0 2px 8px rgba(0, 0, 0, 0.75); overflow: hidden; }
.radio-eq-rail::before { content: ""; position: absolute; left: 50%; top: 10px; bottom: 10px; width: 1px; transform: translateX(-50%); background: var(--eq-border); opacity: 0.7; }
.radio-eq-fill { position: absolute; left: 0; right: 0; bottom: 0; background: var(--eq-fill); opacity: 0.38; border-radius: 99px; }
.radio-eq-cap { position: absolute; left: 50%; width: 28px; height: 12px; transform: translate(-50%, -50%); border-radius: 3px; background: var(--eq-cap); border: 1px solid var(--eq-border); box-shadow: 0 3px 6px rgba(0, 0, 0, 0.6); z-index: 2; }
.radio-eq-native { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; pointer-events: none; }
.radio-eq-label { font-family: ui-monospace, monospace; font-size: 10px; color: var(--eq-muted); white-space: nowrap; }
.radio-eq-footer { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-top: 14px; padding-top: 10px; border-top: 1px solid var(--eq-border); color: var(--eq-muted); font-size: 11px; }
.radio-eq-active { display: flex; align-items: center; gap: 6px; cursor: pointer; }
.radio-eq-active input { accent-color: var(--eq-accent); width: 14px; height: 14px; }
.radio-eq-theme-group { display: flex; align-items: center; gap: 2px; padding: 2px; border: 1px solid var(--eq-border); border-radius: 8px; background: color-mix(in srgb, var(--eq-chip-bg) 80%, transparent); }
.radio-eq-theme-btn { border: 1px solid transparent; background: transparent; color: var(--eq-muted); font-size: 11px; line-height: 1.2; padding: 4px 9px; border-radius: 6px; cursor: pointer; white-space: nowrap; }
.radio-eq-theme-btn.is-active { background: var(--eq-accent); border-color: var(--eq-accent); color: var(--eq-chip-ink); font-weight: 700; }
.radio-eq-panel.eq-theme-b { --eq-bg: linear-gradient(145deg, rgba(24, 38, 58, 0.98), rgba(8, 13, 25, 0.99)); --eq-border: rgba(103, 232, 249, 0.3); --eq-muted: #94a3b8; --eq-accent: #22d3ee; --eq-rail: rgba(2, 6, 23, 0.7); --eq-rail-border: rgba(34, 211, 238, 0.22); --eq-fill: #22d3ee; --eq-cap: linear-gradient(180deg, #e0faff, #67e8f9 60%, #22d3ee); --eq-chip-bg: rgba(15, 23, 42, 0.6); --eq-chip-ink: #06121d; --eq-btn-bg: #10243a; --eq-btn-text: #a5f3fc; box-shadow: 0 0 48px rgba(34, 211, 238, 0.14), 0 28px 80px rgba(0, 0, 0, 0.55); }
.radio-eq-panel.eq-theme-b .radio-eq-save, .radio-eq-panel.eq-theme-b .radio-eq-chip.is-active { background: linear-gradient(90deg, #22d3ee, #818cf8); border-color: transparent; }
.radio-eq-panel.eq-theme-c { --eq-bg: linear-gradient(180deg, #e7e1d4, #d5cec0); --eq-text: #1d1b18; --eq-muted: #6f6658; --eq-border: #b9b09f; --eq-accent: #c4531f; --eq-rail: #b8ae9d; --eq-rail-border: #9d9382; --eq-fill: #c4531f; --eq-cap: linear-gradient(180deg, #2f2b25, #171511); --eq-chip-bg: #e9e2d5; --eq-chip-ink: #f2e7d2; --eq-btn-bg: #f2ece0; --eq-btn-text: #3c372f; box-shadow: 0 28px 70px rgba(0, 0, 0, 0.5), inset 0 1px 0 #fff9ed; }
.radio-eq-panel.eq-theme-c .radio-eq-title { font-family: system-ui, sans-serif; text-transform: none; letter-spacing: 0.02em; }
.radio-eq-panel.eq-theme-c .radio-eq-chip.is-active { background: #24211c; border-color: #24211c; color: #f2e7d2; }
.req-backdrop { display: none; position: fixed; inset: 0; z-index: 120; background: rgba(2, 6, 23, 0.72); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 1rem; }
.req-backdrop.is-open { display: flex; }
.req-modal { width: 100%; max-width: 820px; max-height: 84vh; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow); display: flex; flex-direction: column; overflow: hidden; }
.req-modal-head { padding: 1.1rem 1.4rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; font-weight: 800; font-size: 1.05rem; }
.req-modal-body { padding: 1.15rem 1.4rem 1.4rem; overflow-y: auto; overflow-x: hidden; display: flex; flex-direction: column; gap: 0.9rem; }
.req-surprise-btn { width: 100%; padding: 0.72rem 1rem; border-radius: 12px; border: 1px solid color-mix(in srgb, var(--accent) 45%, var(--border)); background: color-mix(in srgb, var(--accent) 14%, var(--bg-2)); color: var(--text); font-weight: 700; font-size: 0.9rem; cursor: pointer; transition: filter .15s; }
.req-surprise-btn:hover { filter: brightness(1.08); }
.req-subhead { display: flex; align-items: center; justify-content: space-between; font-size: 0.84rem; font-weight: 700; color: var(--muted); }
.req-refresh-link { background: transparent; border: 0; color: var(--accent); font-weight: 700; font-size: 0.82rem; cursor: pointer; padding: 0; }
.req-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.7rem; width: 100%; }
.req-item { display: flex; align-items: center; justify-content: space-between; gap: 0.65rem; padding: 0.65rem 0.75rem; border-radius: 12px; background: var(--bg-2); border: 1px solid var(--border); min-width: 0; max-width: 100%; box-sizing: border-box; }
.req-item > div { min-width: 0; flex: 1; overflow: hidden; }
.req-item button { flex-shrink: 0; padding: 0.42rem 0.78rem; font-size: 0.82rem; white-space: nowrap; }
.req-art { width: 44px; height: 44px; border-radius: 8px; object-fit: cover; background: var(--surface); border: 1px solid var(--border); flex-shrink: 0; }
@media (max-width: 680px) {
  .req-backdrop { padding: 0.5rem; }
  .req-modal { max-height: 90dvh; }
  .req-modal-head { padding: 0.85rem 1rem; }
  .req-modal-body { padding: 0.85rem 1rem 1rem; }
  .req-list { grid-template-columns: minmax(0, 1fr); }
}

.btn-primary { display: inline-flex; align-items: center; gap: 0.5rem; background: var(--accent); color: #fff; border: 0; border-radius: 999px; padding: 0.72rem 1.4rem; font-weight: 700; font-size: 0.95rem; cursor: pointer; text-decoration: none; transition: transform .12s, filter .12s; }
.btn-primary:hover { filter: brightness(1.08); transform: translateY(-1px); text-decoration: none; }
.btn-ghost { display: inline-flex; align-items: center; gap: 0.45rem; background: var(--surface); color: var(--text); border: 1px solid var(--border); border-radius: 999px; padding: 0.62rem 1.15rem; font-weight: 600; font-size: 0.9rem; cursor: pointer; text-decoration: none; }
.btn-ghost:hover { background: var(--surface-hover); text-decoration: none; }

.section { margin-bottom: 2.75rem; }
.section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; margin-bottom: 1.25rem; }
.section-head h1, .section-head h2 { margin: 0; }
.grid-3 { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.35rem; }
.quick-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2.5rem; }
.quick-card { display: flex; flex-direction: column; gap: 0.35rem; padding: 1.25rem; border-radius: var(--radius); background: var(--surface); border: 1px solid var(--border); color: var(--text); text-decoration: none; transition: transform .15s, border-color .15s; }
.quick-card:hover { transform: translateY(-2px); border-color: var(--accent); text-decoration: none; }
.quick-card span { color: var(--muted); font-size: 0.88rem; }

.site-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); display: flex; flex-direction: column; transition: transform .15s ease; }
.site-card:hover { transform: translateY(-2px); }
.site-card-img { width: 100%; height: 190px; object-fit: cover; background: var(--bg-2); }
.site-card-body { padding: 1.25rem; display: flex; flex-direction: column; gap: 0.5rem; flex: 1; }
.site-card-meta { font-size: 0.78rem; color: var(--muted); display: flex; gap: 0.5rem; flex-wrap: wrap; align-items: center; }
.blog-hero-card { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 1.35rem; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); margin-bottom: 1.75rem; transition: transform .15s ease; }
.blog-hero-card:hover { transform: translateY(-2px); }
.blog-hero-img { width: 100%; height: 100%; min-height: 290px; max-height: 360px; object-fit: cover; display: block; background: var(--bg-2); }
.blog-hero-body { padding: 1.75rem 2rem 1.75rem 0.65rem; display: flex; flex-direction: column; justify-content: center; gap: 0.75rem; }
.blog-hero-body h2 { margin: 0; font-size: clamp(1.35rem, 2.2vw, 1.8rem); line-height: 1.22; }
.blog-hero-body h2 a { color: var(--text); }
.blog-hero-body h2 a:hover { color: var(--accent); text-decoration: none; }
.blog-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.35rem; }
.blog-card-title { margin: 0.2rem 0; font-size: 1.15rem; line-height: 1.3; }
.blog-card-title a { color: var(--text); }
.blog-card-title a:hover { color: var(--accent); text-decoration: none; }
.blog-excerpt { margin: 0; color: var(--muted); font-size: 0.92rem; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
.blog-card-foot { margin-top: auto; padding-top: 0.65rem; font-size: 0.85rem; font-weight: 700; }
.mcast-video-embed { position: relative; width: 100%; padding-bottom: 56.25%; height: 0; overflow: hidden; border-radius: 12px; margin: 1.25rem 0; background: #000; }
.mcast-video-embed iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
@media (max-width: 820px) { .blog-hero-card { grid-template-columns: 1fr; } .blog-grid-2 { grid-template-columns: 1fr; } }
.pill { display: inline-block; padding: 0.14rem 0.6rem; border-radius: 999px; font-size: 0.72rem; font-weight: 700; background: color-mix(in srgb, var(--accent) 16%, transparent); color: var(--accent); }

.program-hero { padding: 1.35rem 1.75rem; min-height: 118px; border-radius: var(--radius); background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 8%, var(--surface)), var(--surface) 65%); border: 1px solid var(--border); box-shadow: var(--shadow); margin-bottom: 1.75rem; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
.program-hero h1 { margin: 0 0 0.25rem; font-size: clamp(1.6rem, 2.8vw, 2.2rem); }
.program-hero p { margin: 0; color: var(--muted); font-size: 0.95rem; }
.program-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 1.15rem; align-items: stretch; }
.program-card { position: relative; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.2rem 1.25rem; display: flex; flex-direction: column; justify-content: space-between; gap: 0.85rem; box-shadow: var(--shadow); border-top: 3px solid var(--prog-accent, var(--accent)); transition: transform .15s ease, border-color .15s ease; overflow: hidden; min-width: 0; }
.program-card > div:first-child { min-width: 0; flex: 1 1 auto; }
.program-card:hover { transform: translateY(-2px); }
.program-card-top { display: flex; align-items: center; flex-wrap: wrap; gap: 0.45rem; }
.program-period { display: inline-flex; align-items: center; gap: 0.32rem; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: var(--prog-accent, var(--accent)); background: color-mix(in srgb, var(--prog-accent, var(--accent)) 14%, transparent); padding: 0.2rem 0.55rem; border-radius: 999px; white-space: nowrap; flex-shrink: 0; }
.program-period svg, .program-time-main svg { width: 14px; height: 14px; flex-shrink: 0; display: inline-block; vertical-align: middle; }
.program-led { width: 7px; height: 7px; border-radius: 50%; background: var(--prog-accent, var(--accent)); box-shadow: 0 0 8px var(--prog-accent, var(--accent)); display: inline-block; flex-shrink: 0; }
.program-days-badge { font-size: 0.76rem; font-weight: 600; color: var(--muted); white-space: nowrap; flex-shrink: 0; }
.program-title { margin: 0.3rem 0 0; font-size: 1.18rem; font-weight: 800; color: var(--text); }
.program-time-box { display: flex; align-items: center; justify-content: space-between; gap: 0.55rem; padding: 0.55rem 0.8rem; border-radius: 10px; background: var(--bg-2); border: 1px solid var(--border); flex-shrink: 0; min-width: 190px; }
.program-time-main { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.9rem; font-weight: 800; color: var(--text); letter-spacing: 0.01em; white-space: nowrap; }
.program-freq { font-size: 0.72rem; font-weight: 700; color: var(--prog-accent, var(--accent)); white-space: nowrap; }
.sched-section-block { margin-bottom: 2.2rem; }
.sched-section-heading { font-size: 0.88rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.08em; color: var(--muted); margin: 0 0 0.9rem; display: flex; align-items: center; gap: 0.6rem; }
.sched-section-heading::after { content: ""; flex: 1; height: 1px; background: var(--border); }
.sched-tabs { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-bottom: 1.4rem; }
.sched-tab { appearance: none; border: 1px solid var(--border); background: var(--surface); color: var(--muted); padding: 0.48rem 1.05rem; border-radius: 999px; font-weight: 700; font-size: 0.86rem; cursor: pointer; transition: all .15s ease; }
.sched-tab:hover { border-color: var(--accent); color: var(--text); }
.sched-tab.is-active { background: var(--accent); border-color: var(--accent); color: #fff; box-shadow: 0 4px 14px color-mix(in srgb, var(--accent) 35%, transparent); }
.sched-kind-tag { font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; padding: 0.16rem 0.5rem; border-radius: 999px; border: 1px solid var(--border); color: var(--muted); white-space: nowrap; margin-left: auto; }
.sched-kind-special { color: #a855f7; border-color: color-mix(in srgb, #a855f7 40%, transparent); background: color-mix(in srgb, #a855f7 10%, transparent); }
.sched-kind-segment { color: #f59e0b; border-color: color-mix(in srgb, #f59e0b 40%, transparent); background: color-mix(in srgb, #f59e0b 10%, transparent); }
.sched-timeline-layout { display: grid; grid-template-columns: minmax(0, 1.85fr) minmax(260px, 1fr); gap: 1.6rem; align-items: start; }
.sched-timeline-list { display: flex; flex-direction: column; gap: 0.95rem; padding-left: 1.1rem; border-left: 2px solid color-mix(in srgb, var(--accent) 45%, var(--border)); }
.sched-timeline-side { display: flex; flex-direction: column; gap: 1.5rem; }
.sched-side-stack { display: flex; flex-direction: column; gap: 0.85rem; }
@media (max-width: 900px) { .sched-timeline-layout { grid-template-columns: 1fr; } .sched-timeline-list { padding-left: 0.75rem; } }

.site-card-placeholder { width: 100%; height: 190px; background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 26%, var(--bg-2)), var(--bg-2)); display: flex; align-items: center; justify-content: center; font-size: 2.2rem; color: color-mix(in srgb, var(--accent) 75%, var(--text)); }

.team-section { text-align: center; padding: 2.25rem 1.5rem; border-radius: var(--radius); background: var(--surface); border: 1px solid var(--border); box-shadow: var(--shadow); margin-bottom: 2.75rem; }
.team-eyebrow { font-size: 0.85rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; color: var(--accent); margin-bottom: 0.35rem; }
.team-section h2 { margin: 0 0 0.45rem; font-size: clamp(1.6rem, 2.8vw, 2.2rem); }
.team-subtitle { margin: 0 auto 2rem; color: var(--muted); max-width: 56ch; font-size: 0.98rem; }
.team-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 1.5rem; }
.team-card { display: flex; flex-direction: column; align-items: center; text-align: center; padding: 1rem 0.75rem; border-radius: 14px; background: var(--bg-2); border: 1px solid var(--border); }
.team-avatar { width: 108px; height: 108px; border-radius: 50%; object-fit: cover; border: 3px solid color-mix(in srgb, var(--accent) 45%, var(--border)); margin-bottom: 0.9rem; background: var(--surface); }
.team-name { font-weight: 800; font-size: 1.05rem; margin: 0 0 0.2rem; }
.team-role { font-style: italic; font-size: 0.86rem; color: var(--accent); margin-bottom: 0.65rem; }
.team-bio { font-size: 0.86rem; color: var(--muted); line-height: 1.55; margin: 0; }

.article-wrap { max-width: 820px; margin: 0 auto; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 2.25rem; box-shadow: var(--shadow); }
.article-content { font-size: 1.06rem; }
.article-content img { border-radius: 10px; margin: 1.1rem 0; }
.article-content blockquote {
  position: relative;
  margin: 1.6rem 0;
  padding: 1.2rem 1.45rem 1.2rem 1.65rem;
  border-left: 4px solid var(--accent);
  border-radius: 0 14px 14px 0;
  background: color-mix(in srgb, var(--accent) 8%, var(--surface));
  font-size: 1.14rem;
  font-style: italic;
  font-weight: 500;
  line-height: 1.65;
  color: var(--text);
}
.article-content blockquote p:last-child { margin-bottom: 0; }
.article-content blockquote::before {
  content: "“";
  display: block;
  font-size: 2.6rem;
  line-height: 0.7;
  font-style: normal;
  font-weight: 800;
  color: var(--accent);
  opacity: 0.75;
  margin-bottom: 0.35rem;
}
.article-engage {
  margin-top: 2rem;
  padding: 1.4rem 1.5rem;
  border-radius: var(--radius);
  border: 1px solid var(--border);
  background: color-mix(in srgb, var(--bg-2) 70%, var(--surface));
  display: flex;
  flex-direction: column;
  gap: 1rem;
}
.article-engage-title { margin: 0; font-size: 1.05rem; font-weight: 800; color: var(--text); }
.article-vote-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.65rem; }
.vote-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.45rem;
  padding: 0.65rem 1rem;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-weight: 700;
  font-size: 0.9rem;
  cursor: pointer;
  transition: transform .12s ease, border-color .15s ease, background .15s ease, color .15s ease;
}
.vote-btn:hover { transform: translateY(-1px); border-color: var(--accent); }
.vote-btn.is-active-like { background: var(--accent); border-color: var(--accent); color: #fff; }
.vote-btn.is-active-dislike { background: #ef4444; border-color: #ef4444; color: #fff; }
.vote-btn:disabled { opacity: 0.65; cursor: wait; }
.approval-wrap { display: flex; flex-direction: column; gap: 0.35rem; }
.approval-bar { width: 100%; height: 7px; border-radius: 999px; background: var(--border); overflow: hidden; }
.approval-fill { height: 100%; width: 0%; border-radius: 999px; background: linear-gradient(90deg, #22c55e, var(--accent)); transition: width .3s ease; }
.approval-label { font-size: 0.82rem; color: var(--muted); font-weight: 600; }
.article-share-wrap { display: flex; flex-direction: column; gap: 0.6rem; padding-top: 0.85rem; border-top: 1px solid var(--border); }
.article-share-label { font-size: 0.8rem; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: 0.04em; }
.article-share-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 0.5rem; }
.share-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  padding: 0.55rem 0.85rem;
  border-radius: 12px;
  border: 1px solid var(--border);
  background: var(--surface);
  color: var(--text);
  font-size: 0.85rem;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: border-color .15s ease, transform .12s ease;
}
.share-btn:hover { border-color: var(--accent); color: var(--accent); transform: translateY(-1px); text-decoration: none; }
.share-btn-wa { border-color: rgba(37, 211, 102, 0.45); color: #22c55e; }
.share-btn-wa:hover { border-color: #25d366; color: #16a34a; }
.article-engage-status { font-size: 0.82rem; color: var(--muted); min-height: 1.1em; }
.article-content input[type="text"],
.article-content input[type="email"],
.article-content input[type="url"],
.article-content textarea,
.article-content select { width: 100%; max-width: 560px; padding: 0.65rem 0.9rem; border-radius: 10px; border: 1px solid var(--border); background: var(--bg-2); color: var(--text); font-family: inherit; font-size: 0.95rem; margin-top: 0.35rem; }
.article-content input[type="submit"],
.article-content button[type="submit"] { background: var(--accent); color: #fff; border: 0; border-radius: 999px; padding: 0.7rem 1.6rem; font-weight: 700; font-size: 0.95rem; cursor: pointer; margin-top: 0.5rem; }
.chat-wide { max-width: 1200px; margin: 0 auto; }
.chat-layout { display: grid; grid-template-columns: 360px 1fr; gap: 1.5rem; align-items: start; }
.chat-panel { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); box-shadow: var(--shadow); display: flex; flex-direction: column; height: 620px; overflow: hidden; }
.chat-panel-head { padding: 0.95rem 1.25rem; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; font-weight: 700; }
.chat-messages { flex: 1; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; padding: 1rem 1.25rem; display: flex; flex-direction: column; gap: 0.85rem; }
.chat-msg { display: flex; gap: 0.7rem; align-items: flex-start; padding: 0.7rem 0.9rem; border-radius: 12px; background: var(--bg-2); border: 1px solid var(--border); }
.chat-msg.is-ai { background: color-mix(in srgb, var(--accent) 10%, var(--bg-2)); border-color: color-mix(in srgb, var(--accent) 35%, var(--border)); }
.chat-avatar { width: 52px; height: 52px; border-radius: 50%; background: var(--accent); color: #fff; font-weight: 800; font-size: 0.95rem; display: grid; place-items: center; flex-shrink: 0; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.22); }
.chat-avatar img { width: 100%; height: 100%; object-fit: cover; object-position: center top; }
.chat-msg-head { display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap; font-size: 0.84rem; margin-bottom: 0.2rem; }
.chat-msg-text { font-size: 0.92rem; line-height: 1.45; word-break: break-word; }
.chat-reactions { display: flex; flex-wrap: wrap; gap: 0.35rem; margin-top: 0.45rem; }
.chat-react-btn { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.16rem 0.5rem; border-radius: 999px; border: 1px solid var(--border); background: var(--surface); color: var(--muted); font-size: 0.78rem; font-weight: 700; cursor: pointer; transition: all .12s ease; }
.chat-react-btn:hover { border-color: var(--accent); color: var(--text); }
.chat-react-btn.is-reacted { background: color-mix(in srgb, var(--accent) 18%, var(--surface)); border-color: var(--accent); color: var(--accent); }
.chat-form { padding: 0.85rem 1rem; border-top: 1px solid var(--border); display: flex; flex-direction: column; gap: 0.5rem; background: var(--bg-2); }
.chat-reply-quote { margin: 0.3rem 0 0.4rem; padding: 0.35rem 0.65rem; border-left: 3px solid var(--accent); background: color-mix(in srgb, var(--accent) 8%, var(--surface)); border-radius: 6px; font-size: 0.8rem; color: var(--muted); }
.chat-reply-quote strong { color: var(--text); display: block; font-size: 0.76rem; }
.chat-reply-bar { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.4rem 0.7rem; border-left: 3px solid var(--accent); background: var(--surface); border-radius: 8px; font-size: 0.8rem; color: var(--muted); }
.chat-form-row { display: flex; align-items: center; gap: 0.45rem; width: 100%; }
.chat-form-row button { flex-shrink: 0; }
.chat-input { flex: 1; min-width: 0; width: 100%; padding: 0.6rem 0.85rem; border-radius: 10px; border: 1px solid var(--border); background: var(--surface); color: var(--text); font-family: inherit; font-size: 16px; }
.contact-grid { display: grid; grid-template-columns: 0.9fr 1.3fr; gap: 1.75rem; align-items: start; }
.contact-info-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 1.75rem; box-shadow: var(--shadow); display: flex; flex-direction: column; gap: 1rem; }
.contact-form-card { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); padding: 2rem; box-shadow: var(--shadow); }
.contact-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
.contact-field { display: flex; flex-direction: column; gap: 0.35rem; margin-bottom: 1rem; }
.contact-field label { font-size: 0.84rem; font-weight: 700; color: var(--text); }
.contact-field input, .contact-field textarea { width: 100%; padding: 0.72rem 0.95rem; border-radius: 10px; border: 1px solid var(--border); background: var(--bg-2); color: var(--text); font-family: inherit; font-size: 0.94rem; transition: border-color .15s, box-shadow .15s; }
.contact-field input:focus, .contact-field textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 20%, transparent); }
.contact-status { padding: 0.75rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 600; margin-bottom: 1rem; display: none; }
.contact-status.is-ok { display: block; background: rgba(34, 197, 94, 0.14); border: 1px solid rgba(34, 197, 94, 0.4); color: #16a34a; }
.contact-status.is-err { display: block; background: rgba(239, 68, 68, 0.14); border: 1px solid rgba(239, 68, 68, 0.4); color: #dc2626; }
.mcast-auth-modal { border-radius: 20px; }
.mcast-auth-tabs { display: grid; grid-template-columns: 1fr 1fr; gap: 0.25rem; padding: 0.28rem; border-radius: 999px; background: var(--bg-2); border: 1px solid var(--border); }
.mcast-auth-tab { border: 0; border-radius: 999px; padding: 0.55rem 0.8rem; background: transparent; color: var(--muted); font-weight: 800; font-size: 0.9rem; cursor: pointer; transition: all .15s ease; }
.mcast-auth-tab.is-active { background: var(--accent); color: #fff; box-shadow: 0 6px 18px color-mix(in srgb, var(--accent) 30%, transparent); }
.mcast-auth-form, .mcast-auth-panel { display: flex; flex-direction: column; gap: 0.65rem; }
.mcast-auth-submit { width: 100%; justify-content: center; border-radius: 12px; padding: 0.75rem 1rem; }
.mcast-auth-link { border: 0; background: transparent; color: var(--accent); font-weight: 700; font-size: 0.84rem; cursor: pointer; padding: 0.35rem; }
.mcast-auth-hint { color: var(--muted); font-size: 0.86rem; line-height: 1.45; margin: 0; }

@media (max-width: 820px) { .contact-grid, .contact-row { grid-template-columns: 1fr; } .contact-form-card { padding: 1.35rem; } }
@media (max-width: 900px) { .chat-layout { grid-template-columns: 1fr; } .chat-panel { height: 520px; } }

.site-footer { border-top: 1px solid var(--border); padding: 1.75rem 0; color: var(--muted); font-size: 0.88rem; background: var(--bg-2); }
.footer-inner { display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
.footer-inner.footer-align-center { flex-direction: column; justify-content: center; text-align: center; }
.footer-inner.footer-align-right { flex-direction: row-reverse; text-align: right; }
.social-links { display: flex; gap: 0.55rem; flex-wrap: wrap; }

.header-actions-mobile { display: none; align-items: center; gap: 0.45rem; }
.nav-toggle { display: none; border: 1px solid var(--border); background: var(--surface); color: var(--text); border-radius: 12px; width: 46px; height: 46px; font-size: 1.55rem; line-height: 1; align-items: center; justify-content: center; cursor: pointer; }
.mode-toggle-mobile { font-size: 1.25rem; }
.play-circle-btn { width: 68px; height: 68px; border-radius: 50% !important; padding: 0 !important; font-size: 1.65rem !important; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 8px 22px color-mix(in srgb, var(--accent) 45%, transparent); }
.play-spinner { width: 26px; height: 26px; border: 3px solid rgba(255,255,255,0.32); border-top-color: #ffffff; border-radius: 50%; display: inline-block; animation: mcastSpin 0.75s linear infinite; }
@keyframes mcastSpin { to { transform: rotate(360deg); } }
.np-art-wrap { position: relative; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
.np-art-wrap .play-circle-btn { position: absolute; bottom: -22px; left: 50%; transform: translateX(-50%); border: 4px solid var(--surface); z-index: 2; }
.share-float-btn { position: absolute; top: 10px; right: 10px; width: 38px; height: 38px; border-radius: 50%; border: 2px solid rgba(255,255,255,0.85); background: var(--accent); color: #fff; font-size: 1.15rem; font-weight: 800; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; z-index: 3; box-shadow: 0 4px 14px rgba(0,0,0,0.45); transition: transform .15s ease; }
.share-float-btn:hover { transform: scale(1.08); }
.mobile-bottom-links { display: none; gap: 0.5rem; justify-content: center; flex-wrap: wrap; margin-top: 0.35rem; }
.mobile-webplayer-link { display: none; }
@media (max-width: 820px) {
  .mobile-bottom-links { display: flex; }
  .hero .player-card .np-row { flex-direction: column; align-items: stretch !important; gap: 0.9rem; }
  .hero .player-card .btn-primary { width: 100%; justify-content: center; text-align: center; }
  .chat-page-hero { display: none !important; }
  .chat-page-section { padding-top: 0.75rem !important; }
  .np-art-wrap { margin-bottom: 1.5rem; }
  .chat-page-section .np-art { width: 235px !important; height: 235px !important; border-radius: 20px !important; box-shadow: 0 14px 34px rgba(0,0,0,0.38); }
  .site-header { box-shadow: 0 4px 16px rgba(0,0,0,0.22); }
  html[data-color-mode="dark"] .site-header { background: #1c1e26 !important; border-bottom: 1px solid rgba(255,255,255,0.13) !important; }
  html[data-color-mode="dark"] body { background: #0f1117 !important; }
  html[data-color-mode="dark"] .player-card { background: #1c1f29 !important; border: 1px solid rgba(255,255,255,0.12) !important; box-shadow: 0 12px 32px rgba(0,0,0,0.42); }
  .mobile-webplayer-link { display: inline-flex; align-items: center; justify-content: center; font-size: 0.85rem; padding: 0.45rem 1rem; margin-top: 0.25rem; }
}
@media (orientation: landscape) and (max-height: 540px) {
  .site-header { min-height: 44px; }
  .header-inner { min-height: 44px !important; padding: 0.25rem 1.25rem !important; }
  .brand img { height: 28px !important; }
  .brand span { font-size: 1rem !important; }
  .nav-toggle { width: 34px !important; height: 34px !important; font-size: 1.1rem !important; border-radius: 9px !important; }
  main.chat-wide { padding: 0.45rem 1rem 0.6rem !important; }
  .chat-page-section { padding-top: 0 !important; padding-bottom: 0 !important; }
  .chat-layout .player-card { display: grid !important; grid-template-columns: auto 1fr; grid-template-rows: auto auto auto; column-gap: 1.25rem; row-gap: 0.5rem; align-items: center; padding: 0.85rem 1.15rem !important; }
  .chat-layout .player-card .np-row { display: contents !important; }
  .chat-layout .player-card .np-art-wrap { grid-column: 1; grid-row: 1 / span 3; margin-bottom: 0.5rem !important; align-self: center; }
  .chat-page-section .np-art { width: 158px !important; height: 158px !important; border-radius: 16px !important; }
  .np-art-wrap .play-circle-btn { width: 54px !important; height: 54px !important; font-size: 1.3rem !important; bottom: -18px !important; }
  .share-float-btn { width: 32px !important; height: 32px !important; font-size: 0.95rem !important; top: 8px !important; right: 8px !important; }
  .chat-layout .player-card .np-row > div:not(.np-art-wrap) { grid-column: 2; grid-row: 1; text-align: left !important; min-width: 0; }
  .chat-layout .player-card .np-title { font-size: 1.15rem !important; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .chat-layout .player-card .np-artist { font-size: 0.86rem !important; }
  .chat-layout .player-card .vote-row { grid-column: 2; grid-row: 2; justify-content: flex-start !important; margin: 0 !important; }
  .chat-layout .player-card .player-controls { grid-column: 2; grid-row: 2; justify-content: flex-end !important; margin: 0 !important; }
  .chat-layout .player-card .mobile-open-chat-btn { grid-column: 2; grid-row: 3; margin: 0 !important; padding: 0.55rem 1rem !important; }
  .chat-layout .player-card .mobile-bottom-links, .chat-layout .player-card .chat-vol-row, .chat-layout .player-card .chat-player-tip { display: none !important; }
}
.mobile-open-chat-btn, .mobile-close-chat-btn { display: none; }
@media (max-width: 820px) {
  .header-inner { position: relative; padding: 0.6rem 1.25rem; flex-wrap: wrap; justify-content: space-between; }
  .brand span { position: absolute; left: 50%; transform: translateX(-50%); white-space: nowrap; }
  .header-actions-mobile { display: inline-flex; }
  .nav-toggle { display: inline-flex; }
  .nav #mcast-mode-toggle { display: none; }
  .nav { display: none; width: 100%; flex-direction: column; align-items: stretch; gap: 0.25rem; padding: 0.6rem 0 0.35rem; border-top: 1px solid var(--border); margin-top: 0.45rem; }
  .nav.is-open { display: flex; }
  .nav a { padding: 0.55rem 0.85rem; border-radius: 10px; font-size: 0.96rem; }
  .nav .mode-btn { margin-left: 0; margin-top: 0.35rem; align-self: flex-start; }
  .hide-mobile { display: none !important; }
  .hero-grid { grid-template-columns: 1fr; }
  .hero { padding: 1.5rem; }
  .article-wrap { padding: 1.35rem; }
  .chat-page-section { padding: 0.75rem 0 1.5rem; }
  .chat-page-hero { padding: 0.75rem 0.95rem; margin-bottom: 0.75rem; border-radius: 14px; flex-direction: row; align-items: center; justify-content: space-between; gap: 0.6rem; }
  .chat-page-hero h1 { font-size: 1.05rem; margin: 0; line-height: 1.2; }
  .chat-page-hero p { display: none; }
  .chat-page-hero .btn-ghost { padding: 0.38rem 0.7rem; font-size: 0.78rem; }
  .chat-layout { gap: 0.75rem; }
  .chat-layout .player-card { padding: 1.1rem; gap: 0.85rem; border-radius: 16px; }
  .chat-layout .np-row { flex-direction: column; align-items: center; text-align: center; gap: 0.65rem; }
  .chat-layout .np-art { width: 170px; height: 170px; border-radius: 16px; }
  .chat-layout .np-title { font-size: 1.1rem; line-height: 1.25; }
  .chat-layout .np-artist { font-size: 0.88rem; }
  .chat-layout .vote-row { justify-content: center; gap: 0.55rem; }
  .chat-layout .player-controls { justify-content: center; gap: 0.45rem; }
  .chat-layout .player-controls .btn-primary,
  .chat-layout .player-controls .btn-ghost { padding: 0.55rem 0.9rem; font-size: 0.88rem; }
  .mobile-open-chat-btn { display: inline-flex; width: 100%; justify-content: center; padding: 0.72rem 1rem; font-size: 0.95rem; }
  .mobile-close-chat-btn { display: inline-flex; }
  .chat-vol-row, .chat-player-tip { display: none; }
  .chat-panel { display: none; }
  .chat-panel.is-mobile-open { display: flex; position: fixed; inset: 0; z-index: 95; width: 100vw; height: 100dvh; max-height: 100dvh; border-radius: 0; border: 0; }
  .chat-panel-head { padding: 0.75rem 0.9rem; font-size: 0.95rem; }
  .chat-messages { padding: 0.75rem; }
  .chat-form { padding: 0.65rem; padding-bottom: calc(0.65rem + env(safe-area-inset-bottom, 0px)); gap: 0.45rem; }
  .chat-form-row .btn-primary { padding: 0.55rem 0.85rem; font-size: 0.86rem; }
  .radio-eq-panel { padding: 10px 10px; }
  .radio-eq-fader { height: 140px; width: 24px; }
  .radio-eq-cap { width: 24px; height: 11px; }
}

/* === 6 STRUCTURAL LAYOUT OVERRIDES (PLACED AFTER BASE RULES) === */

/* 7. Split Studio: Real Left Sidebar (290px) + Right Scrollable Feed */
@media (min-width: 900px) {
  html[data-theme="split"] body { padding-left: 290px; }
  html[data-theme="split"] .site-header {
    position: fixed; top: 0; left: 0; bottom: 0; width: 290px;
    border-bottom: 0; border-right: 1px solid var(--border);
    background: var(--surface); z-index: 60;
  }
  html[data-theme="split"] .header-inner {
    flex-direction: column; align-items: stretch; justify-content: flex-start;
    height: 100%; padding: 1.5rem 1.25rem; gap: 1.25rem;
  }
  html[data-theme="split"] .site-nav {
    flex-direction: column; align-items: stretch; gap: 0.35rem; margin-top: 0.5rem;
  }
  html[data-theme="split"] .site-nav a { padding: 0.65rem 0.9rem; border-radius: 10px; }
  html[data-theme="split"] .hero-grid { grid-template-columns: 1fr; gap: 1rem; }
  html[data-theme="split"] .grid-3 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}

/* 8. Full-Bleed Cinema: Dramatic Panoramic Hero + Asymmetric 1-Big 2-Stacked Blog */
html[data-theme="cinema"] { --radius: 18px; }
html[data-theme="cinema"] .hero {
  border-radius: 22px; min-height: 290px; padding: 2.5rem 2.25rem;
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 34%, #060913), #080c18 58%, color-mix(in srgb, var(--secondary) 28%, #060913));
  border: 1px solid color-mix(in srgb, var(--accent) 35%, transparent);
}
html[data-theme="cinema"] .hero-grid { grid-template-columns: 1fr; text-align: center; justify-items: center; gap: 1.25rem; }
html[data-theme="cinema"] .hero h1 { font-size: clamp(2.1rem, 3.8vw, 3rem); }
html[data-theme="cinema"] .hero .player-card { width: 100%; max-width: 680px; background: rgba(10, 14, 26, 0.78); backdrop-filter: blur(16px); }
@media (min-width: 820px) {
  html[data-theme="cinema"] .grid-3 { grid-template-columns: 1.5fr 1fr; grid-template-rows: auto auto; }
  html[data-theme="cinema"] .grid-3 .site-card:first-child { grid-row: span 2; }
  html[data-theme="cinema"] .grid-3 .site-card:first-child .site-card-img { height: 270px; }
}

/* 9. Bento Modular: Apple Bento Asymmetric Mosaic */
html[data-theme="bento"] { --radius: 24px; }
html[data-theme="bento"] .hero {
  background: linear-gradient(145deg, color-mix(in srgb, var(--accent) 18%, var(--surface)), var(--surface) 55%);
  padding: 1.85rem;
}
html[data-theme="bento"] .hero-grid { grid-template-columns: 0.9fr 1.1fr; gap: 1.5rem; }
html[data-theme="bento"] .hero .player-card {
  background: color-mix(in srgb, var(--accent) 14%, var(--bg-2));
  border: 1px solid color-mix(in srgb, var(--accent) 35%, var(--border));
  border-radius: 20px; padding: 1.25rem;
}
@media (min-width: 820px) {
  html[data-theme="bento"] .grid-3 { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 1.15rem; }
  html[data-theme="bento"] .grid-3 .site-card:nth-child(1) { grid-column: span 3; }
  html[data-theme="bento"] .grid-3 .site-card:nth-child(2) { grid-column: span 3; }
  html[data-theme="bento"] .grid-3 .site-card:nth-child(3) { grid-column: span 6; flex-direction: row; }
  html[data-theme="bento"] .grid-3 .site-card:nth-child(3) .site-card-img { width: 42%; height: 100%; min-height: 200px; }
}

/* 10. Portal 3 Colunas: Newspaper Masthead + 3-Column Editorial Hairlines */
html[data-theme="portal"] { --radius: 2px; --shadow: none; --font-display: Georgia, 'Playfair Display', 'Times New Roman', serif; }
html[data-theme="portal"][data-color-mode="light"] {
  --bg: #faf8f5; --bg-2: #efeae0; --surface: #ffffff; --text: #16161a; --muted: #52525b; --border: #27272a;
}
html[data-theme="portal"] .site-header { border-bottom: 3px double var(--border); background: var(--bg); backdrop-filter: none; }
html[data-theme="portal"] .header-inner { flex-direction: column; padding: 1rem 0 0.7rem; gap: 0.55rem; }
html[data-theme="portal"] .brand { font-family: var(--font-display); font-size: 2rem; }
html[data-theme="portal"] .hero { background: var(--surface); border: 1px solid var(--border); border-top: 4px solid var(--accent); padding: 1.15rem 1.5rem; }
html[data-theme="portal"] .site-card { border: 0; border-right: 1px solid var(--border); border-radius: 0; background: transparent; box-shadow: none; }
html[data-theme="portal"] .site-card:last-child { border-right: 0; }

/* 11. Player-First (NTS/KEXP): Giant Centered Audio Focus + Clean List Below */
html[data-theme="playerfirst"] { --radius: 20px; }
html[data-theme="playerfirst"] .hero {
  max-width: 760px; margin: 1.25rem auto 2rem; padding: 2.25rem 2rem;
  background: radial-gradient(circle at 50% 0%, color-mix(in srgb, var(--accent) 22%, var(--surface)), var(--surface) 70%);
}
html[data-theme="playerfirst"] .hero-grid { grid-template-columns: 1fr; text-align: center; justify-items: center; gap: 1.25rem; }
html[data-theme="playerfirst"] .hero .np-art { width: 112px; height: 112px; border-radius: 18px; }
html[data-theme="playerfirst"] .grid-3 { grid-template-columns: 1fr; max-width: 760px; margin: 0 auto; gap: 1rem; }
html[data-theme="playerfirst"] .grid-3 .site-card { flex-direction: row; align-items: center; }
html[data-theme="playerfirst"] .grid-3 .site-card .site-card-img { width: 220px; height: 145px; flex-shrink: 0; }

/* 12. Broadcast Deck: FM Studio Header Progress Bar + Vinyl Deck + Horizontal Editorial List */
html[data-theme="broadcast"] { --radius: 14px; }
html[data-theme="broadcast"] .site-header { border-bottom: 4px solid var(--accent); }
html[data-theme="broadcast"] .hero {
  background: linear-gradient(120deg, color-mix(in srgb, var(--accent) 14%, var(--surface)), var(--bg-2));
  border-left: 6px solid var(--accent); padding: 1.85rem;
}
html[data-theme="broadcast"] .hero .np-art {
  width: 96px; height: 96px; border-radius: 10px;
  box-shadow: 18px 0 0 -6px #0a0a0c, 18px 0 0 -4px rgba(255,255,255,0.18);
  margin-right: 14px;
}
html[data-theme="broadcast"] .grid-3 { grid-template-columns: 1fr; gap: 1rem; }
@media (min-width: 700px) {
  html[data-theme="broadcast"] .grid-3 .site-card { flex-direction: row; align-items: stretch; }
  html[data-theme="broadcast"] .grid-3 .site-card .site-card-img { width: 280px; height: auto; min-height: 170px; flex-shrink: 0; }
}
/* === DEDICATED STRUCTURAL TEMPLATE CLASSES (.tpl-*) === */
.tpl-split { display: grid; grid-template-columns: 290px 1fr; gap: 1.5rem; align-items: start; }
.tpl-split-rail {
  position: sticky; top: 88px; background: var(--surface); border: 1px solid var(--border);
  border-radius: var(--radius); padding: 1.35rem; display: flex; flex-direction: column; align-items: center; gap: 0.75rem;
  box-shadow: var(--shadow);
}
.tpl-split-art { width: 180px; height: 180px; border-radius: 16px; object-fit: cover; background: var(--bg-2); box-shadow: 0 12px 28px rgba(0,0,0,0.35); }
.tpl-split-links { width: 100%; display: flex; flex-direction: column; gap: 0.35rem; padding-top: 0.75rem; border-top: 1px solid var(--border); }
.tpl-split-links a { padding: 0.5rem 0.75rem; border-radius: 10px; color: var(--text); font-weight: 600; font-size: 0.88rem; }
.tpl-split-links a:hover { background: var(--bg-2); text-decoration: none; }
.tpl-split-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.15rem; }

.tpl-bento { display: grid; grid-template-columns: repeat(12, minmax(0, 1fr)); gap: 1.15rem; }
.bento-tile { background: var(--surface); border: 1px solid var(--border); border-radius: 22px; padding: 1.5rem; box-shadow: var(--shadow); }
.bento-player { grid-column: span 8; background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 18%, var(--surface)), var(--surface) 65%); }
.bento-cta { grid-column: span 4; display: flex; flex-direction: column; justify-content: center; background: color-mix(in srgb, var(--secondary) 12%, var(--surface)); }
.bento-post-1 { grid-column: span 6; }
.bento-post-2 { grid-column: span 6; }
.bento-post-3 { grid-column: span 12; flex-direction: row !important; }
.bento-post-3 .site-card-img { width: 360px; height: 100%; min-height: 200px; }

.tpl-portal { display: grid; grid-template-columns: 240px 1fr 270px; gap: 1.5rem; align-items: start; }
.portal-col-title { font-size: 0.82rem; text-transform: uppercase; letter-spacing: 0.08em; border-bottom: 2px solid var(--border); padding-bottom: 0.4rem; margin: 0 0 0.85rem; }
.portal-hl { padding: 0.65rem 0; border-bottom: 1px solid var(--border); }
.portal-hl h4 { margin: 0.35rem 0 0; font-size: 0.95rem; line-height: 1.3; }
.portal-hl h4 a { color: var(--text); }
.portal-main-card .site-card-img { height: 280px; }

.tpl-pf-hero {
  max-width: 720px; margin: 0.75rem auto 2rem; padding: 2.25rem 2rem; text-align: center;
  background: radial-gradient(circle at 50% 0%, color-mix(in srgb, var(--accent) 22%, var(--surface)), var(--surface) 70%);
  border: 1px solid var(--border); border-radius: 24px; box-shadow: var(--shadow);
  display: flex; flex-direction: column; align-items: center;
}
.tpl-pf-art { width: 170px; height: 170px; border-radius: 20px; object-fit: cover; margin-top: 0.85rem; box-shadow: 0 18px 40px rgba(0,0,0,0.4); background: var(--bg-2); }
.tpl-pf-list { max-width: 760px; margin: 0 auto; display: flex; flex-direction: column; gap: 1rem; }
.pf-row-card { flex-direction: row !important; align-items: center; }
.pf-row-card .site-card-img { width: 210px; height: 140px; flex-shrink: 0; }

.tpl-bc-hero { display: grid; grid-template-columns: 1.55fr 1fr; gap: 1.25rem; margin-bottom: 1.75rem; }
.tpl-bc-deck {
  background: linear-gradient(125deg, color-mix(in srgb, var(--accent) 16%, var(--surface)), var(--bg-2));
  border: 1px solid var(--border); border-left: 5px solid var(--accent); border-radius: 16px;
  padding: 1.5rem; display: flex; align-items: center; gap: 1.5rem;
}
.tpl-bc-vinyl { position: relative; width: 136px; height: 120px; flex-shrink: 0; }
.tpl-bc-art { position: relative; z-index: 2; width: 120px; height: 120px; border-radius: 10px; object-fit: cover; background: var(--bg-2); box-shadow: 0 10px 24px rgba(0,0,0,0.45); }
.tpl-bc-disc { position: absolute; z-index: 1; top: 6px; right: 0; width: 108px; height: 108px; border-radius: 50%; background: radial-gradient(circle at center, var(--accent) 14%, #111 16%, #222 45%, #0c0c0e 100%); border: 2px solid rgba(255,255,255,0.12); }
.tpl-bc-side { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; padding: 1.35rem; display: flex; flex-direction: column; justify-content: center; }
.tpl-bc-list { display: flex; flex-direction: column; gap: 1rem; }
.bc-row-card { flex-direction: row !important; align-items: stretch; }
.bc-row-card .site-card-img { width: 260px; height: 100%; min-height: 165px; flex-shrink: 0; }

.tpl-cinema-hero {
  border-radius: 22px; padding: 2.75rem 2rem 1.75rem; text-align: center; margin-bottom: 1.75rem;
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 34%, #060913), #080c18 58%, color-mix(in srgb, var(--secondary) 28%, #060913));
  border: 1px solid color-mix(in srgb, var(--accent) 35%, transparent); color: #fff;
}
.tpl-cinema-hero h1 { font-size: clamp(2.1rem, 4vw, 3.1rem); margin: 0.75rem 0 0.35rem; color: #fff; }
.tpl-cinema-hero p { color: rgba(255,255,255,0.82); margin: 0 auto 1.5rem; max-width: 56ch; }
.tpl-cinema-dock {
  max-width: 680px; margin: 0 auto; padding: 0.75rem 1rem; border-radius: 16px;
  background: rgba(10, 14, 26, 0.82); border: 1px solid rgba(255,255,255,0.14);
  backdrop-filter: blur(16px); display: flex; align-items: center; gap: 0.9rem;
}
.tpl-cinema-grid { display: grid; grid-template-columns: 1.45fr 1fr; grid-template-rows: auto auto; gap: 1.25rem; }
.cinema-big { grid-row: span 2; display: flex; flex-direction: column; }
.cinema-big > a { flex: 1; min-height: 360px; display: block; overflow: hidden; }
.cinema-big .site-card-img { width: 100%; height: 100%; object-fit: cover; display: block; }
.cinema-big .site-card-body { flex: 0 0 auto; }

/* Inner-page cohesion across all themes (.program-hero, .chat-panel, .article-wrap) */
html[data-theme="cinema"] .program-hero {
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 34%, #060913), #080c18 58%, color-mix(in srgb, var(--secondary) 28%, #060913));
  border-color: color-mix(in srgb, var(--accent) 35%, transparent); color: #fff;
  padding: 2.25rem 2.5rem; border-radius: 22px;
}
html[data-theme="cinema"] .program-hero h1 { color: #fff; font-size: clamp(1.9rem, 3.2vw, 2.6rem); }
html[data-theme="cinema"] .program-hero p { color: rgba(255,255,255,0.82); }
html[data-theme="cinema"] .program-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
html[data-theme="cinema"] .program-card {
  display: flex; flex-direction: row; align-items: center; justify-content: space-between; gap: 1rem;
  padding: 1.35rem 1.6rem; border-radius: 20px;
  border: 1px solid color-mix(in srgb, var(--accent) 22%, var(--border)) !important;
  border-left: 5px solid var(--accent) !important;
  background: linear-gradient(135deg, color-mix(in srgb, var(--accent) 6%, var(--surface)), var(--surface) 75%);
  box-shadow: 0 12px 32px rgba(6, 9, 19, 0.08);
}
html[data-theme="cinema"] .program-card::before { display: none; }
html[data-theme="cinema"] .program-card:hover { transform: translateY(-3px); border-color: var(--accent) !important; }
html[data-theme="cinema"] .team-section { background: transparent; border: 0; box-shadow: none; padding: 1.5rem 0; }
html[data-theme="cinema"] .team-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.35rem; }
html[data-theme="cinema"] .team-card {
  display: flex; flex-direction: row; align-items: center; text-align: left; gap: 1.35rem;
  padding: 1.35rem 1.5rem; border-radius: 20px;
  border: 1px solid color-mix(in srgb, var(--accent) 18%, var(--border));
  background: var(--surface); box-shadow: 0 12px 32px rgba(6, 9, 19, 0.07);
}
html[data-theme="cinema"] .team-avatar { width: 108px; height: 108px; border-radius: 16px; margin: 0; flex-shrink: 0; }
html[data-theme="cinema"] .article-wrap {
  max-width: 1040px; padding: 0; overflow: hidden; border-radius: 22px;
  border: 1px solid color-mix(in srgb, var(--accent) 18%, var(--border));
  box-shadow: 0 16px 42px rgba(6, 9, 19, 0.1);
}
html[data-theme="cinema"] .article-wrap > img { width: 100%; max-height: 480px; border-radius: 0 !important; margin: 0 !important; display: block; object-fit: cover; }
html[data-theme="cinema"] .article-wrap .article-content { padding: 2.25rem 2.75rem; font-size: 1.1rem; line-height: 1.8; }
html[data-theme="cinema"] .article-wrap > p:first-child,
html[data-theme="cinema"] .article-wrap > .site-card-meta,
html[data-theme="cinema"] .article-wrap > h1,
html[data-theme="cinema"] .article-wrap > .article-engage { padding-left: 2.75rem; padding-right: 2.75rem; }
html[data-theme="cinema"] .article-wrap > p:first-child { padding-top: 1.75rem; }
html[data-theme="cinema"] .article-wrap > .article-engage { margin: 0 2.75rem 2.25rem; }
@media (max-width: 820px) {
  html[data-theme="cinema"] .program-grid,
  html[data-theme="cinema"] .team-grid { grid-template-columns: 1fr; }
  html[data-theme="cinema"] .team-card { flex-direction: column; text-align: center; }
  html[data-theme="cinema"] .article-wrap .article-content { padding: 1.5rem; }
}
html[data-theme="broadcast"] .program-hero,
html[data-theme="broadcast"] .program-card,
html[data-theme="broadcast"] .team-card,
html[data-theme="broadcast"] .contact-card,
html[data-theme="broadcast"] .player-card,
html[data-theme="broadcast"] .chat-panel,
html[data-theme="broadcast"] .article-wrap {
  border-left: 4px solid var(--accent);
  border-radius: 14px;
}
html[data-theme="portal"] .program-hero,
html[data-theme="portal"] .program-card,
html[data-theme="portal"] .team-card,
html[data-theme="portal"] .contact-card,
html[data-theme="portal"] .player-card,
html[data-theme="portal"] .chat-panel,
html[data-theme="portal"] .article-wrap,
html[data-theme="magazine"] .program-hero,
html[data-theme="magazine"] .program-card,
html[data-theme="magazine"] .team-card,
html[data-theme="magazine"] .contact-card,
html[data-theme="magazine"] .player-card,
html[data-theme="magazine"] .chat-panel,
html[data-theme="magazine"] .article-wrap {
  background: var(--surface); border: 1px solid var(--border); border-radius: 2px; box-shadow: none;
}
html[data-theme="portal"] .program-hero,
html[data-theme="magazine"] .program-hero { border-top: 4px solid var(--accent); }
html[data-theme="brutalist"] .program-hero,
html[data-theme="brutalist"] .program-card,
html[data-theme="brutalist"] .team-card,
html[data-theme="brutalist"] .contact-card,
html[data-theme="brutalist"] .player-card,
html[data-theme="brutalist"] .chat-panel,
html[data-theme="brutalist"] .article-wrap {
  border: 2px solid var(--border); border-radius: 0; box-shadow: var(--shadow);
}
html[data-theme="cyber"] .program-hero,
html[data-theme="cyber"] .program-card,
html[data-theme="cyber"] .team-card,
html[data-theme="cyber"] .contact-card,
html[data-theme="cyber"] .player-card,
html[data-theme="cyber"] .chat-panel,
html[data-theme="cyber"] .article-wrap {
  backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); border-color: rgba(0, 240, 255, 0.28);
}
html[data-theme="bento"] .program-hero,
html[data-theme="bento"] .program-card,
html[data-theme="bento"] .team-card,
html[data-theme="bento"] .contact-card,
html[data-theme="bento"] .player-card,
html[data-theme="bento"] .chat-panel,
html[data-theme="bento"] .article-wrap { border-radius: 24px; }
html[data-theme="air"] .program-hero,
html[data-theme="air"] .program-card,
html[data-theme="air"] .team-card,
html[data-theme="air"] .contact-card,
html[data-theme="air"] .player-card,
html[data-theme="air"] .chat-panel,
html[data-theme="air"] .article-wrap {
  border-radius: 24px; backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
}
html[data-theme="broadcast"] .program-grid,
html[data-theme="broadcast"] .team-grid { grid-template-columns: 1fr; gap: 0.9rem; }
html[data-theme="broadcast"] .program-card,
html[data-theme="broadcast"] .team-card { display: flex; flex-direction: row; align-items: center; text-align: left; gap: 1.25rem; }
html[data-theme="broadcast"] .team-avatar { width: 84px; height: 84px; border-radius: 12px; margin: 0; flex-shrink: 0; }
html[data-theme="portal"] .program-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0; border-top: 2px solid var(--border); }
html[data-theme="portal"] .program-card { border: 0; border-bottom: 1px solid var(--border); border-right: 1px solid var(--border); border-radius: 0; }
html[data-theme="portal"] .team-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.25rem; }
html[data-theme="portal"] .team-card { display: flex; flex-direction: row; text-align: left; gap: 1rem; align-items: flex-start; }
html[data-theme="portal"] .team-avatar { width: 76px; height: 76px; border-radius: 4px; margin: 0; flex-shrink: 0; }
html[data-theme="bento"] .program-grid,
html[data-theme="bento"] .team-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1.15rem; }
html[data-theme="bento"] .team-card { display: flex; flex-direction: row; text-align: left; align-items: center; gap: 1.15rem; }
html[data-theme="bento"] .team-avatar { width: 92px; height: 92px; border-radius: 20px; margin: 0; flex-shrink: 0; }
html[data-theme="playerfirst"] .program-grid,
html[data-theme="playerfirst"] .team-grid,
html[data-theme="playerfirst"] .article-wrap { max-width: 760px; margin-left: auto; margin-right: auto; }
html[data-theme="playerfirst"] .program-grid,
html[data-theme="playerfirst"] .team-grid { grid-template-columns: 1fr; }
html[data-theme="playerfirst"] .team-card { display: flex; flex-direction: row; text-align: left; align-items: center; gap: 1.1rem; }
html[data-theme="playerfirst"] .team-avatar { width: 80px; height: 80px; margin: 0; flex-shrink: 0; }
html[data-theme="split"] .program-grid,
html[data-theme="split"] .team-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
html[data-theme="playerfirst"] .program-hero { max-width: 760px; margin-left: auto; margin-right: auto; text-align: center; justify-content: center; }

/* Desktop Chat Page: lock viewport so ONLY .chat-messages scrolls */
@media (min-width: 900px) {
  body:has(.chat-page-section) { height: 100vh; overflow: hidden; }
  body:has(.chat-page-section) main { flex: 1; min-height: 0; display: flex; flex-direction: column; overflow: hidden; padding-top: 0.75rem; padding-bottom: 0.85rem; }
  body:has(.chat-page-section) .site-footer { display: none; }
  .chat-page-section { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 0; }
  .chat-page-hero { margin-bottom: 0.85rem; padding: 0.85rem 1.35rem; min-height: 0; flex-shrink: 0; }
  .chat-page-hero h1 { font-size: 1.45rem; }
  .chat-page-section .chat-layout { flex: 1; min-height: 0; align-items: stretch; }
  .chat-page-section .chat-panel { height: 100%; min-height: 0; }
  .chat-page-section .player-card { max-height: 100%; overflow: hidden; padding: 1.1rem 1.25rem; gap: 0.65rem; justify-content: center; }
  .chat-page-section .player-card .np-art { width: 190px; height: 190px; }
}

@media (max-width: 860px) {
  .tpl-split, .tpl-bento, .tpl-portal, .tpl-bc-hero, .tpl-cinema-grid, .tpl-split-grid { grid-template-columns: 1fr !important; }
  .tpl-split-rail { position: static; }
  .bento-player, .bento-cta, .bento-post-1, .bento-post-2, .bento-post-3, .cinema-big { grid-column: span 1 !important; grid-row: auto !important; }
  .bento-post-3, .pf-row-card, .bc-row-card { flex-direction: column !important; }
  .bento-post-3 .site-card-img, .pf-row-card .site-card-img, .bc-row-card .site-card-img { width: 100% !important; height: 185px !important; }
  .tpl-bc-deck { flex-direction: column; text-align: center; padding: 1.35rem 1.15rem; }
  .tpl-cinema-hero { padding: 1.65rem 1.1rem 1.35rem; }
  .tpl-cinema-dock { flex-direction: column; text-align: center; padding: 1.25rem 1.1rem; gap: 0.75rem; }
  .tpl-cinema-dock > div { text-align: center !important; width: 100%; }
  .tpl-cinema-dock .np-art { width: 96px !important; height: 96px !important; border-radius: 14px !important; }
  .tpl-cinema-dock .btn-primary { width: 100%; justify-content: center; }
  .cinema-big > a { min-height: 210px; height: 210px; }
  .bento-player > div:nth-child(2) { flex-direction: column; text-align: center; }
  .bento-player .btn-primary, .bento-player .btn-ghost { flex: 1; justify-content: center; }
  .tpl-pf-hero { padding: 1.65rem 1.15rem; }
  .tpl-pf-art { width: 140px; height: 140px; }
  .portal-col-left, .portal-col-center, .portal-col-right { min-width: 0; }
}
CSS;
    }

    public static function buildJs(): string
    {
        return <<<'JS'
(() => {
  const menuBtn = document.getElementById('mcast-menu-btn');
  const navEl = document.getElementById('mcast-nav');
  if (menuBtn && navEl) {
    menuBtn.addEventListener('click', () => {
      const open = navEl.classList.toggle('is-open');
      menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      menuBtn.textContent = open ? '✕' : '☰';
    });
    navEl.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => {
      navEl.classList.remove('is-open');
      menuBtn.setAttribute('aria-expanded', 'false');
      menuBtn.textContent = '☰';
    }));
  }
  const openChatMobile = document.getElementById('mcast-open-chat-mobile');
  const closeChatMobile = document.getElementById('mcast-chat-mobile-close');
  const chatPanelEl = document.getElementById('mcast-chat-panel');
  if (openChatMobile && chatPanelEl) {
    openChatMobile.addEventListener('click', () => {
      chatPanelEl.classList.add('is-mobile-open');
      document.body.style.overflow = 'hidden';
      const box = document.getElementById('mcast-chat-messages');
      if (box) box.scrollTop = box.scrollHeight;
    });
  }
  if (closeChatMobile && chatPanelEl) {
    closeChatMobile.addEventListener('click', () => {
      chatPanelEl.classList.remove('is-mobile-open');
      document.body.style.overflow = '';
    });
  }
  const cfg = window.MCAST_SITE_CONFIG || {};
  const __mLang = ((document.documentElement.lang || '').toLowerCase().startsWith('pt') ? 'pt' : ((document.documentElement.lang || '').toLowerCase().startsWith('es') ? 'es' : 'en'));
  const __tr = (en, pt, es) => (__mLang === 'pt' ? pt : (__mLang === 'es' ? es : en));
  ['nowPlayingUrl', 'chatApiUrl', 'contactApiUrl', 'requestsApiUrl', 'requestSubmitBase', 'feedbackApiBase', 'publicPlayerUrl', 'scheduleUrl'].forEach((k) => {
    if (!cfg[k]) return;
    try {
      const u = new URL(cfg[k], window.location.origin);
      if (u.hostname === window.location.hostname) cfg[k] = window.location.origin + u.pathname + u.search;
    } catch {}
  });
  const html = document.documentElement;

  const applyMode = (mode) => {
    const resolved = mode === 'auto'
      ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark')
      : mode;
    html.setAttribute('data-color-mode', resolved);
    const btn = document.getElementById('mcast-mode-toggle');
    const _hl = (document.documentElement.lang || 'en').toLowerCase();
    const _isPt = _hl.startsWith('pt');
    const _isEs = _hl.startsWith('es');
    if (btn) btn.textContent = resolved === 'light'
      ? (_isPt ? '🌙 Noite' : (_isEs ? '🌙 Noche' : '🌙 Dark'))
      : (_isPt ? '☀️ Dia' : (_isEs ? '☀️ Día' : '☀️ Light'));
    const mbtn = document.getElementById('mcast-mode-toggle-mobile');
    if (mbtn) mbtn.textContent = resolved === 'light' ? '🌙' : '☀️';
  };

  const params = new URLSearchParams(window.location.search);
  const previewTheme = params.get('preview_theme');
  const previewMode = params.get('preview_mode');
  if (previewTheme && ['studio', 'split', 'cinema', 'bento', 'portal', 'playerfirst', 'broadcast', 'magazine', 'cyber', 'brutalist', 'vinyl', 'air', 'editorial', 'minimal'].includes(previewTheme)) {
    html.setAttribute('data-theme', previewTheme);
  }
  const savedMode = previewMode || localStorage.getItem('mcast_site_color_mode');
  applyMode(savedMode || cfg.colorMode || 'dark');

  [document.getElementById('mcast-mode-toggle'), document.getElementById('mcast-mode-toggle-mobile')].forEach((b) => {
    if (!b) return;
    b.addEventListener('click', () => {
      const next = html.getAttribute('data-color-mode') === 'light' ? 'dark' : 'light';
      localStorage.setItem('mcast_site_color_mode', next);
      applyMode(next);
    });
  });

  const audio = document.getElementById('mcast-live-audio');
  const playBtn = document.getElementById('mcast-play-btn');
  const volInput = document.getElementById('mcast-vol');
  const eqBtn = document.getElementById('mcast-eq-btn');
  const eqBackdrop = document.getElementById('mcast-eq-backdrop');
  const eqClose = document.getElementById('mcast-eq-close');
  const eqToggle = document.getElementById('mcast-eq-enabled');
  const eqReset = document.getElementById('mcast-eq-reset');
  const EQ_BANDS = [31, 62, 125, 250, 500, 1000, 2000, 4000, 8000, 16000];
  const EQ_PRESETS = {
    flat: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    bass: [7, 6, 5, 3, 1, 0, -1, -2, -3, -4],
    vocal: [-4, -3, -1, 1, 4, 5, 4, 2, 0, -2],
    rock: [5, 4, 2, 0, -1, 0, 2, 3, 4, 4],
    dance: [7, 7, 6, 4, 1, 0, 2, 4, 5, 5],
    podcast: [-6, -4, -1, 2, 5, 5, 4, 1, -2, -5],
    vshape: [12, 12, 10, 6, 2, 0, 2, 6, 10, 12],
  };
  const EQ_KEY = 'mcast.equalizer.v7';
  let eqState = { enabled: true, preset: 'dance', theme: 'a', preamp: -4, gains: [...EQ_PRESETS.dance], customGains: null };
  try {
    const savedEq = JSON.parse(localStorage.getItem(EQ_KEY) || 'null');
    if (savedEq && Array.isArray(savedEq.gains) && savedEq.gains.length === 10) eqState = { ...eqState, ...savedEq };
  } catch {}

  let eqCtx = null;
  let eqPreamp = null;
  let eqFilters = [];

  const applyEqFilters = () => {
    const preDb = Math.max(-12, Math.min(12, Number(eqState.preamp) || 0));
    if (eqPreamp) eqPreamp.gain.value = eqState.enabled ? Math.pow(10, preDb / 20) : 1;
    eqFilters.forEach((f, i) => { f.gain.value = eqState.enabled ? (eqState.gains[i] || 0) : 0; });
  };

  const ensureEq = () => {
    if (eqCtx || !audio || !(window.AudioContext || window.webkitAudioContext)) return;
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      eqCtx = new Ctx();
      const src = eqCtx.createMediaElementSource(audio);
      eqPreamp = eqCtx.createGain();
      eqFilters = EQ_BANDS.map((freq, idx) => {
        const f = eqCtx.createBiquadFilter();
        f.type = idx === 0 ? 'lowshelf' : (idx === EQ_BANDS.length - 1 ? 'highshelf' : 'peaking');
        f.frequency.value = freq;
        f.Q.value = 1.4;
        return f;
      });
      src.connect(eqPreamp);
      eqPreamp.connect(eqFilters[0]);
      for (let i = 0; i < eqFilters.length - 1; i++) eqFilters[i].connect(eqFilters[i + 1]);
      eqFilters[eqFilters.length - 1].connect(eqCtx.destination);
      applyEqFilters();
    } catch {}
  };

  const persistEq = () => {
    try { localStorage.setItem(EQ_KEY, JSON.stringify(eqState)); } catch {}
    ensureEq();
    if (eqCtx && eqCtx.state === 'suspended') eqCtx.resume().catch(() => {});
    applyEqFilters();
  };

  const syncEqUi = () => {
    if (!eqBackdrop) return;
    if (eqToggle) eqToggle.checked = !!eqState.enabled;
    const preVal = Math.max(-12, Math.min(12, eqState.preamp !== undefined ? Number(eqState.preamp) : -4));
    const preSl = document.getElementById('mcast-eq-pre');
    const preDb = document.getElementById('mcast-eq-db-pre');
    const preFill = document.getElementById('mcast-eq-fill-pre');
    const preCap = document.getElementById('mcast-eq-cap-pre');
    if (preSl) preSl.value = String(preVal);
    if (preDb) preDb.textContent = preVal > 0 ? `+${preVal}` : String(preVal);
    if (preFill) preFill.style.height = `${((preVal + 12) / 24) * 100}%`;
    if (preCap) preCap.style.top = `${((12 - preVal) / 24) * 100}%`;
    eqState.gains.forEach((g, i) => {
      const sl = document.getElementById(`mcast-eq-b-${i}`);
      const db = document.getElementById(`mcast-eq-db-${i}`);
      const fill = document.getElementById(`mcast-eq-fill-${i}`);
      const cap = document.getElementById(`mcast-eq-cap-${i}`);
      if (sl) sl.value = String(g);
      if (db) db.textContent = String(g);
      if (fill) fill.style.height = `${((g + 12) / 24) * 100}%`;
      if (cap) cap.style.top = `${((12 - g) / 24) * 100}%`;
    });
    const customChip = document.getElementById('mcast-eq-custom-chip');
    const hasCustom = Array.isArray(eqState.customGains) && eqState.customGains.length === 10;
    if (customChip) customChip.disabled = !hasCustom && eqState.preset !== 'custom';
    eqBackdrop.querySelectorAll('[data-eq-preset]').forEach((b) => {
      b.classList.toggle('is-active', b.getAttribute('data-eq-preset') === eqState.preset);
    });
    const eqBox = document.getElementById('mcast-eq-modal-box');
    const th = eqState.theme || 'a';
    if (eqBox) {
      eqBox.classList.remove('eq-theme-a', 'eq-theme-b', 'eq-theme-c');
      eqBox.classList.add('eq-theme-' + th);
    }
    eqBackdrop.querySelectorAll('[data-eq-theme-btn]').forEach((b) => {
      const act = b.getAttribute('data-eq-theme-btn') === th;
      b.classList.toggle('is-active', act);
      b.setAttribute('aria-pressed', act ? 'true' : 'false');
    });
  };

  if (eqBtn && eqBackdrop) {
    const eqSave = document.getElementById('mcast-eq-save');
    const eqBox = document.getElementById('mcast-eq-modal-box');
    const eqDrag = document.getElementById('mcast-eq-drag');
    syncEqUi();
    eqBtn.addEventListener('click', () => {
      // AudioContext must be created from a user gesture. Do it when the panel
      // opens so the EQ works on the first open, not only after toggling.
      ensureEq();
      syncEqUi();
      if (eqBox) { eqBox.style.transform = ''; }
      eqBackdrop.classList.add('is-open');
    });
    if (eqClose) eqClose.addEventListener('click', () => eqBackdrop.classList.remove('is-open'));
    eqBackdrop.addEventListener('click', (e) => { if (e.target === eqBackdrop) eqBackdrop.classList.remove('is-open'); });
    if (eqToggle) eqToggle.addEventListener('change', () => { ensureEq(); eqState.enabled = eqToggle.checked; persistEq(); });
    if (eqReset) eqReset.addEventListener('click', () => { ensureEq(); eqState.preset = 'flat'; eqState.preamp = -4; eqState.gains = [...EQ_PRESETS.flat]; syncEqUi(); persistEq(); });
    const preInput = document.getElementById('mcast-eq-pre');
    if (preInput) {
      preInput.addEventListener('input', () => {
        ensureEq();
        eqState.preamp = Math.max(-12, Math.min(12, Math.round(Number(preInput.value) || 0)));
        syncEqUi();
        persistEq();
      });
    }
    if (eqSave) eqSave.addEventListener('click', () => {
      ensureEq();
      eqState.customGains = [...eqState.gains];
      eqState.preset = 'custom';
      syncEqUi();
      persistEq();
      eqSave.textContent = 'Salvo';
      setTimeout(() => { eqSave.textContent = 'Salvar'; }, 1400);
    });
    eqBackdrop.querySelectorAll('[data-eq-theme-btn]').forEach((b) => {
      b.addEventListener('click', () => {
        eqState.theme = b.getAttribute('data-eq-theme-btn') || 'a';
        syncEqUi();
        persistEq();
      });
    });
    eqBackdrop.querySelectorAll('[data-eq-preset]').forEach((b) => {
      b.addEventListener('click', () => {
        ensureEq();
        const key = b.getAttribute('data-eq-preset');
        if (key === 'custom' && Array.isArray(eqState.customGains) && eqState.customGains.length === 10) {
          eqState.preset = 'custom';
          eqState.gains = [...eqState.customGains];
          syncEqUi();
          persistEq();
        } else if (key && EQ_PRESETS[key]) {
          eqState.preset = key;
          eqState.gains = [...EQ_PRESETS[key]];
          syncEqUi();
          persistEq();
        }
      });
    });
    eqBackdrop.querySelectorAll('.radio-eq-fader').forEach((fader) => {
      const isPreamp = fader.hasAttribute('data-eq-preamp');
      const idx = Number(fader.getAttribute('data-eq-band'));
      const updateFromY = (clientY) => {
        const rect = fader.getBoundingClientRect();
        const ratio = Math.max(0, Math.min(1, 1 - (clientY - rect.top) / rect.height));
        const val = Math.round(ratio * 24 - 12);
        ensureEq();
        if (isPreamp) {
          eqState.preamp = val;
        } else {
          eqState.gains[idx] = val;
          eqState.preset = 'custom';
        }
        syncEqUi();
        persistEq();
      };
      fader.addEventListener('pointerdown', (e) => {
        e.preventDefault();
        fader.setPointerCapture(e.pointerId);
        updateFromY(e.clientY);
        const onMove = (ev) => updateFromY(ev.clientY);
        const onUp = () => {
          fader.removeEventListener('pointermove', onMove);
          fader.removeEventListener('pointerup', onUp);
          fader.removeEventListener('pointercancel', onUp);
        };
        fader.addEventListener('pointermove', onMove);
        fader.addEventListener('pointerup', onUp);
        fader.addEventListener('pointercancel', onUp);
      });
    });
    if (eqDrag && eqBox) {
      let dx = 0, dy = 0;
      eqDrag.addEventListener('pointerdown', (e) => {
        if (e.target.closest('button')) return;
        const startX = e.clientX - dx, startY = e.clientY - dy;
        const onMove = (ev) => {
          dx = ev.clientX - startX;
          dy = ev.clientY - startY;
          eqBox.style.transform = `translate(${dx}px, ${dy}px)`;
        };
        const onUp = () => {
          window.removeEventListener('pointermove', onMove);
          window.removeEventListener('pointerup', onUp);
        };
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', onUp);
      });
    }
  }

  // Song Request Modal (matching MCast Public Player: 2-col grid, art, Surprise Me, Outras sugestões)
  const reqBtn = document.getElementById('mcast-req-btn');
  const reqBackdrop = document.getElementById('mcast-req-backdrop');
  const reqClose = document.getElementById('mcast-req-close');
  const reqSearch = document.getElementById('mcast-req-search');
  const reqList = document.getElementById('mcast-req-list');
  const reqStatus = document.getElementById('mcast-req-status');
  const reqSurprise = document.getElementById('mcast-req-surprise');
  const reqRefresh = document.getElementById('mcast-req-refresh');
  if (reqBtn && reqBackdrop && cfg.requestsApiUrl) {
    const escR = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const translateReqMsg = (raw, ok) => {
      const m = String(raw || '').trim();
      const l = m.toLowerCase();
      if (ok) {
        if (!m || l.includes('submitted') || l.includes('success') || l.includes('request')) return __tr('✅ Request added to the queue!', '✅ Pedido enviado para a fila com sucesso!', '✅ ¡Pedido enviado a la cola con éxito!');
        return m;
      }
      if (l.includes('wait') || l.includes('recently submitted') || l.includes('too soon')) return __tr('⏳ Please wait a few minutes before making another request.', '⏳ Aguarde alguns minutos antes de fazer outro pedido.', '⏳ Espera unos minutos antes de hacer otro pedido.');
      if (l.includes('already') || l.includes('duplicate') || l.includes('recently played')) return __tr('🎵 This song was already requested or played recently. Try another!', '🎵 Esta música já foi pedida ou tocou recentemente. Tente outra!', '🎵 Esta canción ya fue pedida o sonó recientemente. ¡Prueba otra!');
      if (l.includes('disabled') || l.includes('not enabled')) return __tr('Song requests are currently disabled.', 'Os pedidos de música estão desativados no momento.', 'Las solicitudes de canciones están desactivadas en este momento.');
      if (l.includes('not found')) return __tr('Song not found in the schedule.', 'Música não encontrada na programação.', 'Canción no encontrada en la programación.');
      return m || __tr('Could not request this song right now.', 'Não foi possível pedir esta música agora.', 'No se pudo pedir esta canción ahora.');
    };
    let lastRows = [];
    let lastSurpriseId = null;
    const reqSurpriseBox = document.getElementById('mcast-req-surprise-box');
    let reqStatusTimer = null;
    const setReqStatus = (cls, msg) => {
      if (!reqStatus) return;
      if (reqStatusTimer) { clearTimeout(reqStatusTimer); reqStatusTimer = null; }
      reqStatus.className = cls;
      reqStatus.textContent = msg;
      if (msg) {
        reqStatusTimer = setTimeout(() => {
          reqStatus.className = 'contact-status';
          reqStatus.textContent = '';
          reqStatusTimer = null;
        }, 15000);
      }
    };
    const submitReqUrl = async (url, btn, extraPayload) => {
      if (btn) btn.disabled = true;
      setReqStatus('contact-status', '');
      try {
        const opts = extraPayload
          ? { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(extraPayload) }
          : { method: 'POST' };
        const r = await fetch(url, opts);
        const d = await r.json().catch(() => ({}));
        const rawMsg = d.formatted_message || d.message || '';
        if (r.ok && d.success !== false) {
          setReqStatus('contact-status is-ok', translateReqMsg(rawMsg, true));
          if (reqSurpriseBox) reqSurpriseBox.style.display = 'none';
        } else {
          setReqStatus('contact-status is-err', translateReqMsg(rawMsg, false));
        }
      } catch {
        setReqStatus('contact-status is-err', 'Erro ao enviar pedido.');
      } finally { if (btn) btn.disabled = false; }
    };
    const openReqConfirm = (reqUrl, songTitle) => {
      if (!reqSurpriseBox) { submitReqUrl(reqUrl, null, null); return; }
      setReqStatus('contact-status', '');
      const savedNick = (localStorage.getItem('mcast_chat_nick') || '').trim();
      const loggedNick = (window.__mcastChatUser && (window.__mcastChatUser.nickname || window.__mcastChatUser.name)) ? String(window.__mcastChatUser.nickname || window.__mcastChatUser.name).trim() : '';
      const isLogged = loggedNick.length >= 2;
      reqSurpriseBox.style.display = 'block';
      const modalBody = reqSurpriseBox.closest('.req-modal');
      if (modalBody) modalBody.scrollTo({ top: 0, behavior: 'smooth' });
      reqSurpriseBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      reqSurpriseBox.innerHTML = `<div style="font-weight:800;font-size:0.92rem;margin-bottom:0.45rem;">🎵 Confirmar pedido: ${escR(songTitle)}</div>`
        + (isLogged
            ? `<div style="font-size:0.84rem;margin-bottom:0.45rem;">Pedindo como: <strong>${escR(loggedNick)}</strong></div>`
            : `<label style="display:flex;align-items:center;gap:0.4rem;font-size:0.84rem;margin-bottom:0.4rem;"><input id="mcast-rc-ann" type="checkbox" checked> Anunciar meu nome no ar</label><input id="mcast-rc-name" class="chat-input" style="margin-bottom:0.45rem;" type="text" maxlength="40" placeholder="Seu nome" value="${escR(savedNick)}">`)
        + `<label style="display:flex;align-items:center;gap:0.4rem;font-size:0.84rem;margin-bottom:0.4rem;"><input id="mcast-rc-hasded" type="checkbox"> Quer dedicar esta música a alguém?</label>`
        + `<input id="mcast-rc-ded" class="chat-input" style="display:none;margin-bottom:0.55rem;" type="text" maxlength="40" placeholder="Para quem deseja dedicar?">`
        + `<div style="display:flex;gap:0.5rem;flex-wrap:wrap;"><button id="mcast-rc-send" type="button" class="btn-primary" style="padding:0.45rem 0.95rem;font-size:0.84rem;">✅ Enviar Pedido</button><button id="mcast-rc-cancel" type="button" class="btn-ghost" style="padding:0.45rem 0.85rem;font-size:0.84rem;">Cancelar</button></div>`;
      const hasDedEl = document.getElementById('mcast-rc-hasded');
      const dedEl = document.getElementById('mcast-rc-ded');
      const sendBtn = document.getElementById('mcast-rc-send');
      const cancelBtn = document.getElementById('mcast-rc-cancel');
      if (hasDedEl && dedEl) hasDedEl.addEventListener('change', () => { dedEl.style.display = hasDedEl.checked ? 'block' : 'none'; });
      if (cancelBtn) cancelBtn.addEventListener('click', () => { reqSurpriseBox.style.display = 'none'; });
      if (sendBtn) sendBtn.addEventListener('click', () => {
        const annEl = document.getElementById('mcast-rc-ann');
        const nameEl = document.getElementById('mcast-rc-name');
        const announce = isLogged ? true : !!(annEl && annEl.checked);
        const rName = isLogged ? loggedNick : (nameEl ? nameEl.value.trim() : '');
        const hasDed = !!(hasDedEl && hasDedEl.checked);
        const dedName = dedEl ? dedEl.value.trim() : '';
        if (!isLogged && announce && rName.length < 2) { alert(__tr('Enter your name (at least 2 letters).', 'Informe seu nome (mínimo 2 letras).', 'Introduce tu nombre (mínimo 2 letras).')); return; }
        if (announce && hasDed && dedName.length < 2) { alert('Informe para quem deseja dedicar.'); return; }
        if (!isLogged && announce && rName) localStorage.setItem('mcast_chat_nick', rName);
        submitReqUrl(reqUrl, sendBtn, {
          announce_enabled: announce,
          requester_name: announce ? rName : '',
          has_dedication: announce && hasDed,
          dedicatee_name: announce && hasDed ? dedName : '',
        });
      });
    };
    const searchReqs = async (q = '', page = 1) => {
      if (!reqList) return;
      reqList.innerHTML = '<p style="color:var(--muted);font-size:0.88rem;grid-column:1/-1;">Buscando músicas...</p>';
      try {
        const res = await fetch(`${cfg.requestsApiUrl}?rowCount=12&current=${page}&searchPhrase=${encodeURIComponent(q)}&_t=${Date.now()}`, { cache: 'no-store' });
        const data = await res.json();
        const rows = Array.isArray(data) ? data : (Array.isArray(data.rows) ? data.rows : []);
        if (!q && rows.length > 1) {
          for (let i = rows.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [rows[i], rows[j]] = [rows[j], rows[i]];
          }
        }
        lastRows = rows;
        if (!rows.length) {
          reqList.innerHTML = '<p style="color:var(--muted);font-size:0.88rem;grid-column:1/-1;">' + __tr('No songs found.', 'Nenhuma música encontrada.', 'No se encontraron canciones.') + '</p>';
          return;
        }
        reqList.innerHTML = rows.slice(0, 12).map((r) => {
          const song = r.song || {};
          const reqUrl = `${cfg.requestSubmitBase}/${encodeURIComponent(r.request_id)}`;
          let art = song.art || '';
          try { const u = new URL(art, window.location.origin); if (u.host === window.location.host) art = u.pathname + u.search; } catch {}
          const artHtml = art ? `<img class="req-art" src="${escR(art)}" alt="">` : '<div class="req-art" style="display:grid;place-items:center;">🎵</div>';
          return `<div class="req-item"><div style="display:flex;align-items:center;gap:0.7rem;min-width:0;flex:1;">${artHtml}<div style="min-width:0;"><div style="font-weight:700;font-size:0.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escR(song.title || song.text || __tr('Song', 'Música', 'Canción'))}</div><div style="font-size:0.78rem;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escR(song.artist || '')}</div></div></div><button type="button" class="btn-primary" style="padding:0.42rem 0.95rem;font-size:0.82rem;flex-shrink:0;" data-req-url="${escR(reqUrl)}" data-req-title="${escR(song.title || song.text || __tr('Song', 'Música', 'Canción'))}">Pedir</button></div>`;
        }).join('');
        reqList.querySelectorAll('[data-req-url]').forEach((btn) => {
          btn.addEventListener('click', () => openReqConfirm(btn.getAttribute('data-req-url'), btn.getAttribute('data-req-title') || __tr('Song', 'Música', 'Canción')));
        });
      } catch {
        reqList.innerHTML = '<p style="color:var(--muted);font-size:0.88rem;grid-column:1/-1;">Não foi possível carregar a lista de pedidos.</p>';
      }
    };
    const randomSugPage = () => 1 + Math.floor(Math.random() * 25);
    reqBtn.addEventListener('click', () => { reqBackdrop.classList.add('is-open'); searchReqs(reqSearch ? reqSearch.value : '', randomSugPage()); });
    if (reqClose) reqClose.addEventListener('click', () => reqBackdrop.classList.remove('is-open'));
    reqBackdrop.addEventListener('click', (e) => { if (e.target === reqBackdrop) reqBackdrop.classList.remove('is-open'); });
    if (reqRefresh) reqRefresh.addEventListener('click', () => { searchReqs(reqSearch ? reqSearch.value.trim() : '', randomSugPage()); });
    const pickSurprise = async () => {
      if (!reqSurpriseBox) return;
      if (reqSurprise) reqSurprise.disabled = true;
      let pick = null;
      try {
        const res = await fetch(`${cfg.requestsApiUrl}?rowCount=1&current=1&random=1&_t=${Date.now()}`, { cache: 'no-store' });
        const data = await res.json();
        const rows = Array.isArray(data) ? data : (Array.isArray(data.rows) ? data.rows : []);
        pick = rows[0] || null;
      } catch {}
      if (reqSurprise) reqSurprise.disabled = false;
      if (!pick) return;
      lastSurpriseId = pick.request_id;
      const song = pick.song || {};
      const reqUrl = `${cfg.requestSubmitBase}/${encodeURIComponent(pick.request_id)}`;
      let art = song.art || '';
      try { const u = new URL(art, window.location.origin); if (u.host === window.location.host) art = u.pathname + u.search; } catch {}
      const artHtml = art ? `<img class="req-art" style="width:52px;height:52px;" src="${escR(art)}" alt="">` : '<div class="req-art" style="width:52px;height:52px;display:grid;place-items:center;">🎵</div>';
      reqSurpriseBox.style.display = 'block';
      reqSurpriseBox.innerHTML = `<div style="font-size:0.76rem;font-weight:800;text-transform:uppercase;letter-spacing:0.06em;color:var(--accent);margin-bottom:0.45rem;">🎲 Música sorteada</div>`
        + `<div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:0.65rem;">${artHtml}<div style="min-width:0;flex:1;"><div style="font-weight:800;font-size:0.95rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escR(song.title || song.text || __tr('Song', 'Música', 'Canción'))}</div><div style="font-size:0.82rem;color:var(--muted);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${escR(song.artist || '')}</div></div></div>`
        + `<div style="display:flex;gap:0.5rem;flex-wrap:wrap;"><button id="mcast-surprise-accept" type="button" class="btn-primary" style="padding:0.48rem 0.95rem;font-size:0.84rem;">✅ Aceitar e Pedir</button><button id="mcast-surprise-again" type="button" class="btn-ghost" style="padding:0.48rem 0.9rem;font-size:0.84rem;">🎲 Sortear outra</button></div>`;
      const acceptBtn = document.getElementById('mcast-surprise-accept');
      const againBtn = document.getElementById('mcast-surprise-again');
      if (acceptBtn) acceptBtn.addEventListener('click', () => openReqConfirm(reqUrl, song.title || song.text || __tr('Song', 'Música', 'Canción')));
      if (againBtn) againBtn.addEventListener('click', () => { void pickSurprise(); });
    };
    if (reqSurprise) reqSurprise.addEventListener('click', () => { void pickSurprise(); });
    let tmr = null;
    if (reqSearch) reqSearch.addEventListener('input', () => { clearTimeout(tmr); tmr = setTimeout(() => searchReqs(reqSearch.value.trim(), 1), 350); });
  }

  if (audio && playBtn) {
    let isStarting = false;
    let userWantsPlay = false;
    let reconnectTimer = null;
    const isCircle = () => playBtn.classList.contains('play-circle-btn');
    const siteLang = ((document.documentElement.lang || '').toLowerCase().startsWith('pt') ? 'pt' : ((document.documentElement.lang || '').toLowerCase().startsWith('es') ? 'es' : 'en'));
    const lblLoading = siteLang === 'pt' ? 'Carregando' : (siteLang === 'es' ? 'Cargando' : 'Loading');
    const lblConnecting = siteLang === 'pt' ? 'Conectando...' : (siteLang === 'es' ? 'Conectando...' : 'Connecting...');
    const lblPause = siteLang === 'pt' ? '⏸ Pausar' : (siteLang === 'es' ? '⏸ Pausar' : '⏸ Pause');
    const lblListen = siteLang === 'pt' ? 'Ouvir Ao Vivo' : (siteLang === 'es' ? 'Escuchar en Vivo' : 'Listen Live');
    const setPlayLabel = (state) => {
      if (state === 'loading') playBtn.innerHTML = isCircle() ? '<span class="play-spinner" aria-label="' + lblLoading + '"></span>' : '<span class="play-spinner" style="width:16px;height:16px;border-width:2px;margin-right:6px;"></span> ' + lblConnecting;
      else if (state === 'playing') playBtn.textContent = isCircle() ? '■' : lblPause;
      else playBtn.textContent = isCircle() ? '▶' : ('▶ ' + (cfg.ctaLabel || lblListen));
    };
    const startLiveStream = () => {
      if (!cfg.streamUrl) return;
      isStarting = true;
      userWantsPlay = true;
      setPlayLabel('loading');
      ensureEq();
      if (eqCtx && eqCtx.state === 'suspended') eqCtx.resume().catch(() => {});
      const sep = cfg.streamUrl.includes('?') ? '&' : '?';
      audio.src = `${cfg.streamUrl}${sep}_r=${Date.now()}`;
      audio.load();
      audio.play().then(() => { isStarting = false; setPlayLabel('playing'); }).catch(() => { isStarting = false; userWantsPlay = false; setPlayLabel('paused'); });
    };
    const stopLiveStream = () => {
      userWantsPlay = false;
      isStarting = false;
      if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; }
      audio.pause();
      audio.removeAttribute('src');
      audio.load();
      setPlayLabel('paused');
    };
    const scheduleReconnect = () => {
      if (!userWantsPlay || isStarting || reconnectTimer) return;
      setPlayLabel('loading');
      reconnectTimer = setTimeout(() => { reconnectTimer = null; if (userWantsPlay) startLiveStream(); }, 2000);
    };
    audio.addEventListener('playing', () => { isStarting = false; if (reconnectTimer) { clearTimeout(reconnectTimer); reconnectTimer = null; } setPlayLabel('playing'); });
    audio.addEventListener('ended', scheduleReconnect);
    audio.addEventListener('error', scheduleReconnect);
    audio.addEventListener('pause', () => { if (!isStarting && !userWantsPlay) setPlayLabel('paused'); });
    playBtn.addEventListener('click', () => {
      if (isStarting) return;
      if (!userWantsPlay || audio.paused) {
        startLiveStream();
      } else {
        stopLiveStream();
      }
    });
    if (volInput) {
      volInput.addEventListener('input', () => { audio.volume = Number(volInput.value); });
    }
  }

  const shareBtn = document.getElementById('mcast-share-btn');
  if (shareBtn) {
    shareBtn.addEventListener('click', async () => {
      const t = document.getElementById('mcast-np-title')?.textContent?.trim() || 'Ao Vivo';
      const a = document.getElementById('mcast-np-artist')?.textContent?.trim() || '';
      const track = a ? `${t} — ${a}` : t;
      const shareUrl = window.location.origin + '/chat/';
      const text = `🎵 ${cfg.siteName || 'MCast Radio'}: ${track}`;
      if (navigator.share) {
        try { await navigator.share({ title: cfg.siteName || 'MCast Radio', text, url: shareUrl }); return; } catch {}
      }
      try {
        await navigator.clipboard.writeText(`${text}\n${shareUrl}`);
        shareBtn.textContent = '✓';
        setTimeout(() => { shareBtn.textContent = '↗'; }, 1800);
      } catch {
        window.open('https://wa.me/?text=' + encodeURIComponent(`${text} ${shareUrl}`), '_blank', 'noopener');
      }
    });
  }

  const refreshNowPlaying = async () => {
    if (!cfg.nowPlayingUrl) return;
    try {
      const sep = cfg.nowPlayingUrl.includes('?') ? '&' : '?';
      const res = await fetch(`${cfg.nowPlayingUrl}${sep}_t=${Date.now()}`, { cache: 'no-store' });
      if (!res.ok) return;
      const data = await res.json();
      const song = data?.now_playing?.song;
      const titleEl = document.getElementById('mcast-np-title');
      const artistEl = document.getElementById('mcast-np-artist');
      const artEl = document.getElementById('mcast-np-art');
      const listenersEl = document.getElementById('mcast-np-listeners');
      if (titleEl && song?.title) titleEl.textContent = song.title;
      if (artistEl && song?.artist !== undefined) artistEl.textContent = song.artist || '';
      if (artEl && song?.art) {
        let artUrl = song.art;
        try {
          const u = new URL(artUrl, window.location.origin);
          if (u.host === window.location.host) artUrl = u.pathname + u.search;
        } catch {}
        if (artEl.getAttribute('data-art') !== artUrl) {
          artEl.setAttribute('data-art', artUrl);
          artEl.src = artUrl;
        }
      }
      if (song?.title) {
        const sTitle = String(song.title);
        const sArtist = String(song.artist || '');
        const stationLabel = cfg.siteName || 'MCast Radio';
        document.title = sArtist ? `${sTitle} — ${sArtist} · ${stationLabel}` : `${sTitle} · ${stationLabel}`;
        if ('mediaSession' in navigator && typeof MediaMetadata === 'function') {
          try {
            const absArt = song.art ? new URL(song.art, window.location.origin).href : '';
            navigator.mediaSession.metadata = new MediaMetadata({
              title: sTitle,
              artist: sArtist || stationLabel,
              album: stationLabel,
              artwork: absArt ? [{ src: absArt, sizes: '512x512', type: 'image/jpeg' }] : [],
            });
            if (audio) {
              navigator.mediaSession.setActionHandler('play', () => { audio.play().catch(() => {}); });
              navigator.mediaSession.setActionHandler('pause', () => { audio.pause(); });
            }
          } catch {}
        }
      }
      if (listenersEl && typeof data?.listeners?.current === 'number') {
        const extra = Math.max(0, Number(cfg.extraListeners ?? 10) || 0);
        const _l = (document.documentElement.lang || 'en').toLowerCase();
        const _live = _l.startsWith('pt') ? 'AO VIVO' : (_l.startsWith('es') ? 'EN VIVO' : 'LIVE');
        const _lst = _l.startsWith('pt') ? 'ouvindo' : (_l.startsWith('es') ? 'escuchando' : 'listening');
        listenersEl.textContent = `● ${_live} · ${data.listeners.current + extra} ${_lst}`;
      }
      if (!cfg.streamUrl && data?.station?.listen_url) {
        cfg.streamUrl = data.station.listen_url;
      }
      if (cfg.showNextSong) {
        const nextSong = data?.playing_next?.song;
        const nTitle = String(nextSong?.title || '').trim();
        const nArtist = String(nextSong?.artist || '').trim();
        const sameAsCurrent = song && String(song.title || '').trim() === nTitle && String(song.artist || '').trim() === nArtist;
        let nextBox = document.getElementById('mcast-np-next');
        if (nTitle && nArtist && !sameAsCurrent) {
          if (!nextBox) {
            const anchor = document.querySelector('.np-row') || artistEl?.parentElement;
            if (anchor && anchor.parentElement) {
              nextBox = document.createElement('div');
              nextBox.id = 'mcast-np-next';
              nextBox.style.cssText = 'display:flex;align-items:center;gap:8px;margin-top:10px;padding:6px 10px;border-radius:8px;border:1px solid var(--border,rgba(148,163,184,0.25));background:rgba(148,163,184,0.08);font-size:0.8rem;';
              anchor.insertAdjacentElement('afterend', nextBox);
            }
          }
          if (nextBox) {
            const _l = (document.documentElement.lang || 'pt').toLowerCase();
            const _lbl = _l.startsWith('pt') ? 'A seguir' : (_l.startsWith('es') ? 'A continuación' : 'Up next');
            const artHtml = nextSong?.art ? `<img src="${String(nextSong.art).replace(/"/g, '&quot;')}" alt="" style="width:28px;height:28px;border-radius:6px;object-fit:cover;flex-shrink:0;">` : '';
            nextBox.innerHTML = `<span style="font-weight:700;text-transform:uppercase;font-size:0.68rem;letter-spacing:0.04em;color:var(--primary,#ff5a1f);flex-shrink:0;">${_lbl}</span>${artHtml}<div style="min-width:0;flex:1;line-height:1.2;"><div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div><div style="opacity:0.75;font-size:0.74rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"></div></div>`;
            const divs = nextBox.querySelectorAll('div > div');
            if (divs[0]) divs[0].textContent = nTitle;
            if (divs[1]) divs[1].textContent = nArtist;
            nextBox.style.display = 'flex';
          }
        } else if (nextBox) {
          nextBox.style.display = 'none';
        }
      }
    } catch {}
  };

  if (cfg.nowPlayingUrl) {
    refreshNowPlaying();
    setInterval(() => { if (!document.hidden || (audio && !audio.paused)) refreshNowPlaying(); }, 5000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refreshNowPlaying(); });
  }

  // Song Like / Dislike (matches SongFeedbackAction: GET/POST /feedback/vote with up|down|none)
  const likeBtn = document.getElementById('mcast-like-btn');
  const dislikeBtn = document.getElementById('mcast-dislike-btn');
  const likeCnt = document.getElementById('mcast-like-count');
  const dislikeCnt = document.getElementById('mcast-dislike-count');
  let curVote = 'none';
  if ((likeBtn || dislikeBtn) && cfg.feedbackApiBase) {
    const applyVotes = (d) => {
      if (!d) return;
      const up = typeof d.up === 'number' ? d.up : (typeof d.likes === 'number' ? d.likes : 0);
      const down = typeof d.down === 'number' ? d.down : (typeof d.dislikes === 'number' ? d.dislikes : 0);
      curVote = d.my_vote || d.user_vote || 'none';
      if (likeCnt) likeCnt.textContent = String(up);
      if (dislikeCnt) dislikeCnt.textContent = String(down);
      if (likeBtn) likeBtn.classList.toggle('is-active', curVote === 'up');
      if (dislikeBtn) dislikeBtn.classList.toggle('is-active', curVote === 'down');
    };
    const loadVotes = async () => {
      try {
        const r = await fetch(`${cfg.feedbackApiBase}/vote?_t=${Date.now()}`, { cache: 'no-store' });
        if (r.ok) applyVotes(await r.json());
      } catch {}
    };
    const sendVote = async (targetVote) => {
      const nextVote = curVote === targetVote ? 'none' : targetVote;
      const titleEl = document.getElementById('mcast-np-title');
      const artistEl = document.getElementById('mcast-np-artist');
      try {
        const r = await fetch(`${cfg.feedbackApiBase}/vote`, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            vote: nextVote,
            title: titleEl ? titleEl.textContent.trim() : '',
            artist: artistEl ? artistEl.textContent.trim() : '',
          }),
        });
        if (r.ok) applyVotes(await r.json());
      } catch {}
    };
    if (likeBtn) likeBtn.addEventListener('click', () => sendVote('up'));
    if (dislikeBtn) dislikeBtn.addEventListener('click', () => sendVote('down'));
    loadVotes();
    setInterval(() => { if (!document.hidden) loadVotes(); }, 8000);
  }

  // Abrir no Celular (QR Code modal)
  const mobBtn = document.getElementById('mcast-mobile-btn');
  const mobBackdrop = document.getElementById('mcast-mobile-backdrop');
  const mobClose = document.getElementById('mcast-mobile-close');
  const mobImg = document.getElementById('mcast-mobile-qr');
  const mobLink = document.getElementById('mcast-mobile-link');
  if (mobBtn && mobBackdrop && cfg.publicPlayerUrl) {
    mobBtn.addEventListener('click', () => {
      const fullUrl = cfg.publicPlayerUrl.startsWith('http') ? cfg.publicPlayerUrl : `${window.location.origin}${cfg.publicPlayerUrl}`;
      if (mobImg) mobImg.src = `https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=${encodeURIComponent(fullUrl)}`;
      if (mobLink) mobLink.href = fullUrl;
      mobBackdrop.classList.add('is-open');
    });
    if (mobClose) mobClose.addEventListener('click', () => mobBackdrop.classList.remove('is-open'));
    mobBackdrop.addEventListener('click', (e) => { if (e.target === mobBackdrop) mobBackdrop.classList.remove('is-open'); });
  }

  // Native Live Chat + Account Login/Register (no iframe)
  const chatBox = document.getElementById('mcast-chat-messages');
  const chatForm = document.getElementById('mcast-chat-form');
  const chatName = document.getElementById('mcast-chat-name');
  const chatInput = document.getElementById('mcast-chat-input');
  const authBtn = document.getElementById('mcast-chat-auth-btn');
  const userBadge = document.getElementById('mcast-chat-user-badge');
  const authBackdrop = document.getElementById('mcast-auth-backdrop');
  const authClose = document.getElementById('mcast-auth-close');
  const authForm = document.getElementById('mcast-auth-form');
  const authStatus = document.getElementById('mcast-auth-status');
  const authNick = document.getElementById('mcast-auth-nick');
  const authEmail = document.getElementById('mcast-auth-email');
  const authPass = document.getElementById('mcast-auth-pass');
  const authSubmit = document.getElementById('mcast-auth-submit');
  const tabLogin = document.getElementById('mcast-auth-tab-login');
  const tabReg = document.getElementById('mcast-auth-tab-reg');
  const authForgot = document.getElementById('mcast-auth-forgot');
  const authForgotPanel = document.getElementById('mcast-auth-forgot-panel');
  const authForgotEmail = document.getElementById('mcast-auth-forgot-email');
  const authForgotSubmit = document.getElementById('mcast-auth-forgot-submit');
  const authForgotBack = document.getElementById('mcast-auth-forgot-back');
  const authResetPanel = document.getElementById('mcast-auth-reset-panel');
  const authResetPass = document.getElementById('mcast-auth-reset-pass');
  const authResetConfirm = document.getElementById('mcast-auth-reset-confirm');
  const authResetSubmit = document.getElementById('mcast-auth-reset-submit');
  const authResetBack = document.getElementById('mcast-auth-reset-back');

  if (chatBox && cfg.chatApiUrl) {
    const tokenKey = `mcast_chat_token_${cfg.stationId || 1}`;
    let chatToken = localStorage.getItem(tokenKey) || '';
    let chatUser = null;
    let allowedColors = ['#ff5a1f', '#8b5cf6', '#3b82f6', '#10b981', '#ec4899', '#f59e0b', '#06b6d4', '#ef4444'];
    let allowedEmojis = ['🎧', '🎸', '🎤', '🔥', '⭐', '🎵', '📻', '⚡', '💜', '🌟', '🎉', '😎'];
    let selectedColor = '';
    let selectedEmoji = '';
    let authMode = 'login';

    const updateAuthUi = () => {
      window.__mcastChatUser = chatUser || null;
      let loginCta = document.getElementById('mcast-chat-login-cta');
      if (!loginCta && chatForm) {
        loginCta = document.createElement('button');
        loginCta.type = 'button';
        loginCta.id = 'mcast-chat-login-cta';
        const _cl = (document.documentElement.lang || 'en').toLowerCase();
        loginCta.textContent = _cl.startsWith('pt')
          ? '✨ Entrar ou criar conta para enviar mensagens'
          : (_cl.startsWith('es') ? '✨ Inicia sesión o crea una cuenta para enviar mensajes' : '✨ Sign in or create an account to send messages');
        loginCta.style.cssText = 'width:100%;margin:0 0 8px;padding:8px 10px;border-radius:10px;border:1px solid rgba(249,115,22,.55);background:rgba(249,115,22,.16);color:#ffedd5;font-size:.8rem;font-weight:700;cursor:pointer;';
        loginCta.addEventListener('click', () => { if (authBackdrop) authBackdrop.classList.add('is-open'); });
        chatForm.insertBefore(loginCta, chatForm.firstChild);
      }
      if (loginCta) {
        const mode = document.documentElement.getAttribute('data-bs-theme') || document.documentElement.getAttribute('data-color-mode') || '';
        const light = mode === 'light';
        loginCta.style.display = chatUser ? 'none' : 'block';
        loginCta.style.color = light ? '#9a3412' : '#ffedd5';
        loginCta.style.background = light ? '#ffedd5' : 'rgba(249,115,22,.16)';
        loginCta.style.borderColor = light ? '#ea580c' : 'rgba(249,115,22,.55)';
      }
      if (chatUser) {
        if (userBadge) {
          userBadge.textContent = `${chatUser.emoji ? chatUser.emoji + ' ' : ''}${chatUser.nickname || chatUser.name || 'Conectado'} ✓ 🎨`;
          userBadge.style.display = 'inline-flex';
        }
        if (authBtn) authBtn.textContent = 'Sair';
        if (chatName) { chatName.value = chatUser.nickname || chatUser.name || ''; chatName.style.display = 'none'; }
        if (chatInput) chatInput.disabled = false;
      } else {
        if (userBadge) { userBadge.textContent = ''; userBadge.style.display = 'none'; }
        const _cl2 = (document.documentElement.lang || 'en').toLowerCase();
        if (authBtn) authBtn.textContent = _cl2.startsWith('pt')
          ? '🔐 Entrar ou criar conta para enviar'
          : (_cl2.startsWith('es') ? '🔐 Inicia sesión o crea una cuenta para enviar' : '🔐 Sign in or create an account to send');
        if (chatName) { chatName.style.display = 'none'; }
        if (chatInput) chatInput.disabled = false;
      }
    };

    if (typeof MutationObserver !== 'undefined') {
      new MutationObserver(() => updateAuthUi()).observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['data-bs-theme', 'data-color-mode', 'class'],
      });
    }

    const checkMe = async () => {
      if (!chatToken) { chatUser = null; updateAuthUi(); return; }
      try {
        const r = await fetch(`${cfg.chatApiUrl}/auth/me`, { headers: { 'X-Chat-Token': chatToken }, cache: 'no-store' });
        const d = await r.json().catch(() => ({}));
        if (r.ok && (d.user || d.account)) {
          chatUser = d.user || d.account;
          if (Array.isArray(d.colors) && d.colors.length) allowedColors = d.colors;
          if (Array.isArray(d.emojis) && d.emojis.length) allowedEmojis = d.emojis;
        }
        else { chatToken = ''; localStorage.removeItem(tokenKey); chatUser = null; }
      } catch {}
      updateAuthUi();
    };
    checkMe();

    if (authBtn) {
      authBtn.addEventListener('click', async () => {
        if (chatUser) {
          try { await fetch(`${cfg.chatApiUrl}/auth/logout`, { method: 'POST', headers: { 'X-Chat-Token': chatToken } }); } catch {}
          chatToken = ''; chatUser = null; localStorage.removeItem(tokenKey); updateAuthUi();
        } else if (authBackdrop) {
          authBackdrop.classList.add('is-open');
        }
      });
    }
    if (authClose && authBackdrop) authClose.addEventListener('click', () => authBackdrop.classList.remove('is-open'));
    if (authBackdrop) authBackdrop.addEventListener('click', (e) => { if (e.target === authBackdrop) authBackdrop.classList.remove('is-open'); });
    const showAuthPanel = (panel) => {
      if (authForm) authForm.style.display = panel === 'form' ? 'flex' : 'none';
      if (authForgotPanel) authForgotPanel.style.display = panel === 'forgot' ? 'flex' : 'none';
      if (authResetPanel) authResetPanel.style.display = panel === 'reset' ? 'flex' : 'none';
      if (authStatus) { authStatus.className = 'contact-status'; authStatus.textContent = ''; }
    };
    const setAuthMode = (m) => {
      authMode = m;
      if (authNick) authNick.style.display = m === 'register' ? '' : 'none';
      if (authSubmit) authSubmit.textContent = m === 'register' ? 'Criar Conta' : 'Entrar';
      if (tabLogin) tabLogin.classList.toggle('is-active', m === 'login');
      if (tabReg) tabReg.classList.toggle('is-active', m === 'register');
      showAuthPanel('form');
    };
    if (tabLogin) tabLogin.addEventListener('click', () => setAuthMode('login'));
    if (tabReg) tabReg.addEventListener('click', () => setAuthMode('register'));

    let pendingResetToken = new URLSearchParams(window.location.search).get('reset_token') || '';
    const openResetPanel = () => {
      if (authBackdrop) authBackdrop.classList.add('is-open');
      if (authForgotEmail && !authForgotEmail.value) authForgotEmail.value = authEmail ? authEmail.value : '';
      showAuthPanel('reset');
      [authResetPass, authResetConfirm].forEach((el) => { if (el) el.value = ''; });
    };
    if (authForgot) authForgot.addEventListener('click', () => {
      if (authForgotEmail && authEmail) authForgotEmail.value = authEmail.value || '';
      showAuthPanel('forgot');
    });
    if (authForgotBack) authForgotBack.addEventListener('click', () => showAuthPanel('form'));
    if (authResetBack) authResetBack.addEventListener('click', () => showAuthPanel('form'));
    if (authForgotSubmit) authForgotSubmit.addEventListener('click', async () => {
      const email = authForgotEmail ? authForgotEmail.value.trim() : '';
      if (!email) return;
      authForgotSubmit.disabled = true;
      if (authStatus) { authStatus.className = 'contact-status'; authStatus.textContent = ''; }
      try {
        const r = await fetch(`${cfg.chatApiUrl}/auth/forgot`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ email }) });
        const d = await r.json().catch(() => ({}));
        if (r.ok) {
          if (authStatus) { authStatus.className = 'contact-status is-ok'; authStatus.textContent = d.message || 'Se o e-mail estiver cadastrado, enviaremos o link.'; }
        } else if (authStatus) {
          authStatus.className = 'contact-status is-err';
          authStatus.textContent = d.error || __tr('Could not send the link.', 'Não foi possível enviar o link.', 'No se pudo enviar el enlace.');
        }
      } catch {
        if (authStatus) { authStatus.className = 'contact-status is-err'; authStatus.textContent = __tr('Connection error.', 'Erro de conexão.', 'Error de conexión.'); }
      } finally { authForgotSubmit.disabled = false; }
    });
    if (authResetSubmit) authResetSubmit.addEventListener('click', async () => {
      const p1 = authResetPass ? authResetPass.value : '';
      const p2 = authResetConfirm ? authResetConfirm.value : '';
      if (p1.length < 6) { if (authStatus) { authStatus.className = 'contact-status is-err'; authStatus.textContent = 'A senha precisa ter pelo menos 6 caracteres.'; } return; }
      if (p1 !== p2) { if (authStatus) { authStatus.className = 'contact-status is-err'; authStatus.textContent = __tr('Passwords do not match.', 'As senhas não conferem.', 'Las contraseñas no coinciden.'); } return; }
      authResetSubmit.disabled = true;
      try {
        const r = await fetch(`${cfg.chatApiUrl}/auth/reset`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token: pendingResetToken, password: p1 }) });
        const d = await r.json().catch(() => ({}));
        if (r.ok) {
          pendingResetToken = '';
          if (window.history && window.history.replaceState) window.history.replaceState({}, '', window.location.pathname);
          showAuthPanel('form');
          if (authStatus) { authStatus.className = 'contact-status is-ok'; authStatus.textContent = d.message || 'Senha alterada. Entre com a nova senha.'; }
        } else if (authStatus) {
          authStatus.className = 'contact-status is-err';
          authStatus.textContent = d.error || __tr('Expired or invalid link.', 'Link expirado ou inválido.', 'Enlace caducado o no válido.');
        }
      } catch {
        if (authStatus) { authStatus.className = 'contact-status is-err'; authStatus.textContent = __tr('Connection error.', 'Erro de conexão.', 'Error de conexión.'); }
      } finally { authResetSubmit.disabled = false; }
    });
    if (pendingResetToken) openResetPanel();
    const showEmailVerifyBanner = (msg) => {
      if (!chatForm || !chatForm.parentElement) return;
      let bar = document.getElementById('mcast-chat-verify-bar');
      if (!bar) {
        bar = document.createElement('div');
        bar.id = 'mcast-chat-verify-bar';
        bar.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:8px 10px;margin-bottom:8px;border-radius:8px;border:1px solid rgba(245,158,11,.45);background:rgba(245,158,11,.14);color:#fcd34d;font-size:.82rem;';
        const span = document.createElement('span');
        span.className = 'mcast-verify-msg';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.textContent = __tr('Resend confirmation', 'Reenviar confirmação', 'Reenviar confirmación');
        btn.style.cssText = 'padding:3px 8px;border-radius:6px;border:0;background:#f59e0b;color:#111827;font-weight:700;font-size:.76rem;cursor:pointer;';
        btn.addEventListener('click', async () => {
          if (!chatToken) return;
          btn.disabled = true;
          btn.textContent = 'Enviando...';
          try {
            const rr = await fetch(`${cfg.chatApiUrl}/auth/resend-verification`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken },
              body: '{}'
            });
            const dd = await rr.json().catch(() => ({}));
            span.textContent = rr.ok
              ? (dd.message || __tr('New confirmation email sent.', 'Novo e-mail de confirmação enviado.', 'Nuevo correo de confirmación enviado.'))
              : (dd.error || __tr('Could not resend the confirmation email.', 'Não foi possível reenviar o e-mail de confirmação.', 'No se pudo reenviar el correo de confirmación.'));
          } catch {
            span.textContent = __tr('Connection error while resending confirmation.', 'Erro de conexão ao reenviar confirmação.', 'Error de conexión al reenviar la confirmación.');
          } finally {
            btn.disabled = false;
            btn.textContent = __tr('Resend confirmation', 'Reenviar confirmação', 'Reenviar confirmación');
          }
        });
        bar.appendChild(span);
        bar.appendChild(btn);
        chatForm.parentElement.insertBefore(bar, chatForm);
      }
      const msgEl = bar.querySelector('.mcast-verify-msg');
      if (msgEl) msgEl.textContent = msg || __tr('Confirm the link sent to your email to enable sending messages and reactions.', 'Confirme o link enviado ao seu e-mail para liberar o envio de mensagens e reações.', 'Confirma el enlace enviado a tu correo para habilitar el envío de mensajes y reacciones.');
      bar.style.display = 'flex';
    };
    const hideEmailVerifyBanner = () => {
      const bar = document.getElementById('mcast-chat-verify-bar');
      if (bar) bar.style.display = 'none';
    };
    if (authForm) {
      authForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (authStatus) { authStatus.className = 'contact-status'; authStatus.textContent = ''; }
        const endpoint = authMode === 'register' ? `${cfg.chatApiUrl}/auth/register` : `${cfg.chatApiUrl}/auth/login`;
        const payload = authMode === 'register'
          ? { nickname: authNick ? authNick.value.trim() : '', email: authEmail.value.trim(), password: authPass.value, password_confirm: authPass.value }
          : { email: authEmail.value.trim(), password: authPass.value };
        try {
          const r = await fetch(endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) });
          const d = await r.json().catch(() => ({}));
          if (r.ok && d.token) {
            chatToken = d.token;
            chatUser = d.user || d.account || null;
            localStorage.setItem(tokenKey, chatToken);
            updateAuthUi();
            authForm.reset();
            if (authBackdrop) authBackdrop.classList.remove('is-open');
            if (d.email_verification_required || (chatUser && chatUser.email_verified === false)) {
              showEmailVerifyBanner(__tr('Confirm the link sent to your email to enable sending messages and reactions.', 'Confirme o link enviado ao seu e-mail para liberar o envio de mensagens e reações.', 'Confirma el enlace enviado a tu correo para habilitar el envío de mensajes y reacciones.'));
            } else {
              hideEmailVerifyBanner();
            }
          } else if (authStatus) {
            authStatus.className = 'contact-status is-err';
            authStatus.textContent = d.error || d.message || __tr('Could not authenticate.', 'Não foi possível autenticar.', 'No se pudo autenticar.');
          }
        } catch {
          if (authStatus) { authStatus.className = 'contact-status is-err'; authStatus.textContent = __tr('Connection error.', 'Erro de conexão.', 'Error de conexión.'); }
        }
      });
    }

    // Emoji picker in chat input
    const emojiBtn = document.getElementById('mcast-chat-emoji-btn');
    const emojiPop = document.getElementById('mcast-emoji-popover');
    if (emojiBtn && emojiPop && chatInput) {
      emojiBtn.addEventListener('click', () => {
        emojiPop.style.display = emojiPop.style.display === 'flex' ? 'none' : 'flex';
      });
      emojiPop.querySelectorAll('.mcast-emoji-opt').forEach((b) => {
        b.addEventListener('click', () => {
          chatInput.value += b.textContent || '';
          chatInput.focus();
          emojiPop.style.display = 'none';
        });
      });
    }

    // Profile settings modal when clicking user badge (colors palette, emoji picker, avatar, password)
    const profBackdrop = document.getElementById('mcast-profile-backdrop');
    const profClose = document.getElementById('mcast-profile-close');
    const profStatus = document.getElementById('mcast-profile-status');
    const profNick = document.getElementById('mcast-profile-nick');
    const profColorsBox = document.getElementById('mcast-profile-colors');
    const profEmojisBox = document.getElementById('mcast-profile-emojis');
    const profSave = document.getElementById('mcast-profile-save');
    const profAvatarImg = document.getElementById('mcast-profile-avatar-img');
    const profAvatarFile = document.getElementById('mcast-profile-avatar-file');
    const passCur = document.getElementById('mcast-pass-cur');
    const passNew = document.getElementById('mcast-pass-new');
    const passCfm = document.getElementById('mcast-pass-cfm');
    const passSave = document.getElementById('mcast-pass-save');

    const renderProfilePickers = () => {
      if (profColorsBox) {
        profColorsBox.innerHTML = allowedColors.map((c) => {
          const active = selectedColor === c ? 'outline:2px solid var(--text);outline-offset:2px;' : '';
          return `<button type="button" data-p-color="${c}" style="width:28px;height:28px;border-radius:50%;border:1px solid var(--border);background:${c};cursor:pointer;${active}"></button>`;
        }).join('');
        profColorsBox.querySelectorAll('[data-p-color]').forEach((b) => {
          b.addEventListener('click', () => { selectedColor = b.getAttribute('data-p-color') || ''; renderProfilePickers(); });
        });
      }
      if (profEmojisBox) {
        const opts = ['', ...allowedEmojis];
        profEmojisBox.innerHTML = opts.map((em) => {
          const active = selectedEmoji === em ? 'active' : '';
          return `<button type="button" class="eq-preset-btn ${active}" data-p-emoji="${em}">${em || __tr('None', 'Nenhum', 'Ninguno')}</button>`;
        }).join('');
        profEmojisBox.querySelectorAll('[data-p-emoji]').forEach((b) => {
          b.addEventListener('click', () => { selectedEmoji = b.getAttribute('data-p-emoji') || ''; renderProfilePickers(); });
        });
      }
    };

    if (userBadge && profBackdrop) {
      userBadge.addEventListener('click', () => {
        if (!chatUser) return;
        if (profNick) profNick.value = chatUser.nickname || chatUser.name || '';
        selectedColor = chatUser.color || allowedColors[0] || '';
        selectedEmoji = chatUser.emoji || '';
        renderProfilePickers();
        if (profAvatarImg) {
          if (chatUser.avatar_url) { profAvatarImg.src = chatUser.avatar_url; profAvatarImg.style.display = ''; }
          else { profAvatarImg.style.display = 'none'; }
        }
        if (profStatus) { profStatus.className = 'contact-status'; profStatus.textContent = ''; }
        profBackdrop.classList.add('is-open');
      });
      if (profClose) profClose.addEventListener('click', () => profBackdrop.classList.remove('is-open'));
      profBackdrop.addEventListener('click', (e) => { if (e.target === profBackdrop) profBackdrop.classList.remove('is-open'); });
      if (profAvatarFile) {
        profAvatarFile.addEventListener('change', async () => {
          const f = profAvatarFile.files && profAvatarFile.files[0];
          if (!f || !chatToken) return;
          if (profStatus) { profStatus.className = 'contact-status'; profStatus.textContent = 'Enviando foto...'; }
          const fd = new FormData();
          fd.append('avatar', f);
          try {
            const r = await fetch(`${cfg.chatApiUrl}/auth/avatar`, { method: 'POST', headers: { 'X-Chat-Token': chatToken }, body: fd });
            const d = await r.json().catch(() => ({}));
            if (r.ok && (d.user || d.avatar_url)) {
              if (d.user) chatUser = d.user;
              const rawUrl = d.avatar_url || (chatUser && chatUser.avatar_url) || '';
              if (profAvatarImg && rawUrl) {
                const sep = rawUrl.includes('?') ? '&' : '?';
                profAvatarImg.src = rawUrl + sep + 't=' + Date.now();
                profAvatarImg.style.display = '';
              }
              if (profStatus) { profStatus.className = 'contact-status is-ok'; profStatus.textContent = 'Foto atualizada!'; }
            } else {
              if (profStatus) { profStatus.className = 'contact-status is-err'; profStatus.textContent = d.error || __tr('Could not update photo.', 'Não foi possível atualizar a foto.', 'No se pudo actualizar la foto.'); }
            }
          } catch {
            if (profStatus) { profStatus.className = 'contact-status is-err'; profStatus.textContent = __tr('Connection error while uploading photo.', 'Erro de conexão ao enviar a foto.', 'Error de conexión al subir la foto.'); }
          } finally {
            profAvatarFile.value = '';
          }
        });
      }
      if (profSave) {
        profSave.addEventListener('click', async () => {
          if (!chatToken) return;
          if (profStatus) { profStatus.className = 'contact-status'; profStatus.textContent = ''; }
          try {
            const nickVal = profNick ? profNick.value.trim() : '';
            if (nickVal && nickVal !== (chatUser.nickname || '')) {
              await fetch(`${cfg.chatApiUrl}/auth/nickname`, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken }, body: JSON.stringify({ nickname: nickVal }) });
            }
            const r = await fetch(`${cfg.chatApiUrl}/auth/profile`, {
              method: 'PUT',
              headers: { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken },
              body: JSON.stringify({ color: selectedColor, emoji: selectedEmoji }),
            });
            if (r.ok) {
              await checkMe();
              if (profStatus) { profStatus.className = 'contact-status is-ok'; profStatus.textContent = 'Perfil salvo!'; }
            }
          } catch {}
        });
      }
      if (passSave) {
        const emailNew = document.getElementById('mcast-email-new');
        const emailPass = document.getElementById('mcast-email-pass');
        const emailSave = document.getElementById('mcast-email-save');
        if (emailSave) {
          emailSave.addEventListener('click', async () => {
            if (!chatToken) return;
            const em = emailNew ? emailNew.value.trim() : '';
            const pw = emailPass ? emailPass.value : '';
            if (!em || !pw) {
              if (profStatus) { profStatus.className = 'contact-status is-err'; profStatus.textContent = 'Informe o novo e-mail e sua senha atual.'; }
              return;
            }
            try {
              const r = await fetch(`${cfg.chatApiUrl}/auth/email`, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken },
                body: JSON.stringify({ email: em, current_password: pw }),
              });
              const d = await r.json().catch(() => ({}));
              if (r.ok) {
                if (emailPass) emailPass.value = '';
                await checkMe();
                if (profStatus) { profStatus.className = 'contact-status is-ok'; profStatus.textContent = 'E-mail atualizado com sucesso!'; }
              } else if (profStatus) {
                profStatus.className = 'contact-status is-err';
                profStatus.textContent = d.error || __tr('Could not change email.', 'Não foi possível alterar o e-mail.', 'No se pudo cambiar el correo electrónico.');
              }
            } catch {}
          });
        }
        passSave.addEventListener('click', async () => {
          if (!chatToken) return;
          const cur = passCur ? passCur.value : '';
          const nw = passNew ? passNew.value : '';
          const cfm = passCfm ? passCfm.value : '';
          if (!cur || !nw) {
            if (profStatus) { profStatus.className = 'contact-status is-err'; profStatus.textContent = 'Preencha a senha atual e a nova senha.'; }
            return;
          }
          if (nw !== cfm) {
            if (profStatus) { profStatus.className = 'contact-status is-err'; profStatus.textContent = __tr('New password confirmation does not match.', 'A confirmação da nova senha não confere.', 'La confirmación de la nueva contraseña no coincide.'); }
            return;
          }
          try {
            const r = await fetch(`${cfg.chatApiUrl}/auth/password`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken },
              body: JSON.stringify({ current_password: cur, new_password: nw, new_password_confirm: cfm }),
            });
            const d = await r.json().catch(() => ({}));
            if (r.ok) {
              if (passCur) passCur.value = '';
              if (passNew) passNew.value = '';
              if (passCfm) passCfm.value = '';
              if (profStatus) { profStatus.className = 'contact-status is-ok'; profStatus.textContent = 'Senha atualizada com sucesso!'; }
            } else if (profStatus) {
              profStatus.className = 'contact-status is-err';
              profStatus.textContent = d.error || __tr('Could not change password.', 'Não foi possível alterar a senha.', 'No se pudo cambiar la contraseña.');
            }
          } catch {}
        });
      }
    }

    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    let lastHash = null;
    let replyTarget = null;
    const replyBar = document.getElementById('mcast-chat-reply-bar');
    const renderReplyBar = () => {
      if (!replyBar) return;
      if (!replyTarget) { replyBar.style.display = 'none'; replyBar.innerHTML = ''; return; }
      replyBar.style.display = 'flex';
      replyBar.innerHTML = `<div style="min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">↩ Respondendo a <strong>${esc(replyTarget.author)}</strong>: ${esc(replyTarget.text)}</div><button type="button" id="mcast-reply-cancel" class="mode-btn" style="margin:0;padding:0.15rem 0.45rem;">✕</button>`;
      const cancelBtn = document.getElementById('mcast-reply-cancel');
      if (cancelBtn) cancelBtn.addEventListener('click', () => { replyTarget = null; renderReplyBar(); });
    };
    const renderChat = (msgs) => {
      const hash = msgs.map((m) => {
        const r = m.reactions || {};
        return `${m.id}:${Object.keys(r).map((k) => `${k}${r[k]?.count || 0}${r[k]?.reacted ? 1 : 0}`).join('')}`;
      }).join(',');
      if (null !== lastHash && hash === lastHash) return;
      lastHash = hash;
      const atBottom = chatBox.scrollHeight - chatBox.scrollTop - chatBox.clientHeight < 80;
      const reactOrder = ['🔥', '❤️', '👏', '🎵'];
      chatBox.innerHTML = msgs.map((m) => {
        const isAi = m.type === 'ai_host' || m.type === 'ai_broadcast' || m.type === 'ai' || m.role === 'ai' || m.is_ai;
        const isSys = m.type === 'system' || m.role === 'system' || m.is_system || (!isAi && !m.verified && !m.avatar_url && m.color === '#10b981');
        const name = m.author_name || m.author || 'Ouvinte';
        const initials = name.slice(0, 2).toUpperCase();
        const brandLogoSrc = isSys ? (cfg.stationAvatar || document.querySelector('.brand img')?.getAttribute('src') || '') : '';
        const avatarBg = brandLogoSrc ? 'transparent' : (m.color || 'var(--accent)');
        const avatar = m.avatar_url
          ? `<img src="${esc(m.avatar_url)}" alt="">`
          : (brandLogoSrc ? `<img src="${esc(brandLogoSrc)}" alt="" style="object-fit:contain;">` : esc(initials));
        const tsMs = typeof m.created_at === 'number' ? (m.created_at < 1e12 ? m.created_at * 1000 : m.created_at) : Date.parse(m.created_at || '');
        const time = !Number.isNaN(tsMs) ? new Date(tsMs).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '';
        const aiBadge = isAi ? `<span class="pill" style="background:var(--accent);color:#fff;">🤖🎙️ ${esc(m.badge || 'NO AR')}</span>` : '';
        const userBadge = !isAi && m.verified ? `<span class="pill" style="background:#16a34a;color:#fff;">✓ ${esc(m.level || 'Verificado')}</span>` : '';
        const emojiPrefix = !isAi && m.emoji ? `${esc(m.emoji)} ` : '';
        const nameStyle = !isAi && m.color ? ` style="color:${esc(m.color)}"` : '';
        const replyQuoteHtml = m.reply_to && m.reply_to.text
          ? `<div class="chat-reply-quote"><strong>↩ ${esc(m.reply_to.author || 'Ouvinte')}</strong>${esc(m.reply_to.text)}</div>`
          : '';
        const reacts = m.reactions || {};
        const reactHtml = '<div class="chat-reactions">' + reactOrder.map((em) => {
          const info = reacts[em] || { count: 0, reacted: false };
          const cnt = info.count > 0 ? `<span>${info.count}</span>` : '';
          return `<button type="button" class="chat-react-btn${info.reacted ? ' is-reacted' : ''}" data-react-id="${esc(m.id)}" data-react-emoji="${em}">${em}${cnt}</button>`;
        }).join('') + `<button type="button" class="chat-react-btn" data-reply-id="${esc(m.id)}" data-reply-author="${esc(name)}" data-reply-text="${esc(String(m.message || m.text || '').slice(0, 100))}">↩ ${__tr('Reply', 'Responder', 'Responder')}</button></div>`;
        return `<div class="chat-msg${isAi ? ' is-ai' : ''}"><div class="chat-avatar" style="background:${esc(avatarBg)}${brandLogoSrc ? ';border-radius:10px' : ''}">${avatar}</div><div style="min-width:0;flex:1"><div class="chat-msg-head"><strong${nameStyle}>${emojiPrefix}${esc(name)}</strong>${aiBadge}${userBadge}<span style="color:var(--muted);font-size:0.76rem">${esc(time)}</span></div>${replyQuoteHtml}<div class="chat-msg-text">${esc(m.message || m.text || '')}</div>${reactHtml}</div></div>`;
      }).join('') || '<p style="color:var(--muted);text-align:center;margin:2rem 0">' + __tr('No messages yet. Be the first to join!', 'Nenhuma mensagem ainda. Seja o primeiro a participar!', '¡Aún no hay mensajes. Sé el primero en participar!') + '</p>';
      chatBox.querySelectorAll('[data-reply-id]').forEach((btn) => {
        btn.addEventListener('click', () => {
          replyTarget = {
            id: btn.getAttribute('data-reply-id') || '',
            author: btn.getAttribute('data-reply-author') || 'Ouvinte',
            text: btn.getAttribute('data-reply-text') || '',
          };
          renderReplyBar();
          if (chatInput) chatInput.focus();
        });
      });
      chatBox.querySelectorAll('[data-react-id]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          if (!chatUser || !chatToken) {
            if (authBackdrop) authBackdrop.classList.add('is-open');
            return;
          }
          const id = btn.getAttribute('data-react-id');
          const emoji = btn.getAttribute('data-react-emoji');
          const headers = { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken };
          try {
            const rr = await fetch(`${cfg.chatApiUrl}/${encodeURIComponent(id)}/react`, { method: 'POST', headers, body: JSON.stringify({ emoji }) });
            if (!rr.ok) {
              const dd = await rr.json().catch(() => ({}));
              if (rr.status === 403 && dd.code === 'email_not_verified') {
                showEmailVerifyBanner(dd.error || 'Confirme seu e-mail antes de reagir no chat.');
                return;
              }
            }
            lastHash = '';
            loadChat();
          } catch {}
        });
      });
      if (atBottom || lastHash === hash) chatBox.scrollTop = chatBox.scrollHeight;
    };
    const loadChat = async () => {
      try {
        const r = await fetch(`${cfg.chatApiUrl}?_t=${Date.now()}`, { cache: 'no-store' });
        if (!r.ok) return;
        const d = await r.json();
        renderChat(Array.isArray(d.messages) ? d.messages : []);
      } catch {}
    };
    loadChat();
    setInterval(() => { if (!document.hidden) loadChat(); }, 3500);
    if (chatForm && chatInput) {
      chatForm.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        if (!chatUser || !chatToken) {
          if (authBackdrop) authBackdrop.classList.add('is-open');
          return;
        }
        const text = chatInput.value.trim();
        if (!text) return;
        const nick = chatUser.nickname || chatUser.name || 'Ouvinte';
        chatInput.value = '';
        const headers = { 'Content-Type': 'application/json', 'X-Chat-Token': chatToken };
        try {
          const payload = { author: nick, text };
          if (replyTarget && replyTarget.id) payload.reply_to_id = replyTarget.id;
          const r = await fetch(cfg.chatApiUrl, { method: 'POST', headers, body: JSON.stringify(payload) });
          replyTarget = null;
          renderReplyBar();
          if (!r.ok) {
            const d = await r.json().catch(() => ({}));
            if (r.status === 401 && authBackdrop) authBackdrop.classList.add('is-open');
            if (r.status === 403 && d.code === 'email_not_verified') {
              showEmailVerifyBanner(d.error || 'Confirme seu e-mail antes de enviar mensagens no chat.');
            } else {
              alert(d.error || d.message || __tr('Could not send the message.', 'Não foi possível enviar a mensagem.', 'No se pudo enviar el mensaje.'));
            }
          }
          loadChat();
        } catch {}
      });
    }
  }
  // Native Contact Form + Cloudflare Turnstile
  const contactForm = document.getElementById('mcast-contact-form');
  const contactStatus = document.getElementById('mcast-contact-status');
  if (contactForm && cfg.contactApiUrl) {
    contactForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const btn = contactForm.querySelector('button[type="submit"]');
      if (btn) btn.disabled = true;
      if (contactStatus) { contactStatus.className = 'contact-status'; contactStatus.textContent = ''; }
      const fd = new FormData(contactForm);
      const payload = {
        name: String(fd.get('name') || '').trim(),
        email: String(fd.get('email') || '').trim(),
        subject: String(fd.get('subject') || '').trim(),
        message: String(fd.get('message') || '').trim(),
        website: String(fd.get('website') || '').trim(),
        turnstile_token: String(fd.get('cf-turnstile-response') || '').trim(),
      };
      try {
        const res = await fetch(cfg.contactApiUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });
        const data = await res.json().catch(() => ({}));
        if (res.ok && data.ok) {
          contactForm.reset();
          if (window.turnstile) try { window.turnstile.reset(); } catch {}
          if (contactStatus) { contactStatus.className = 'contact-status is-ok'; contactStatus.textContent = data.message || 'Mensagem enviada com sucesso!'; }
        } else {
          if (contactStatus) { contactStatus.className = 'contact-status is-err'; contactStatus.textContent = data.error || __tr('Could not send your message.', 'Não foi possível enviar sua mensagem.', 'No se pudo enviar tu mensaje.'); }
        }
      } catch {
        if (contactStatus) { contactStatus.className = 'contact-status is-err'; contactStatus.textContent = __tr('Connection error while sending message.', 'Erro de conexão ao enviar mensagem.', 'Error de conexión al enviar el mensaje.'); }
      } finally {
        if (btn) btn.disabled = false;
      }
    });
  }
})();
JS;
    }
}
