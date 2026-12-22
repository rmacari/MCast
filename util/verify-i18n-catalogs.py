#!/usr/bin/env python3
"""CI guard: verify Website.vue and Demo translations survive locale:import and Vite build."""
import glob
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent

DEMO_KEYS = [
    "Importing track %d of %d: %s",
    "Imported %d of %d tracks and linked to playlist.",
    "Building AutoDJ queue and starting station services (Icecast & Liquidsoap)...",
    'Station "MCast Demo" created with %d CC BY 4.0 tracks and AutoDJ started.',
]

PH_RE = re.compile(r"%\{[^}]+\}|%[sd]")


def extract_vue_keys(path: pathlib.Path) -> set[str]:
    text = path.read_text(encoding="utf-8")
    keys: set[str] = set()
    for m in re.finditer(
        r"\$gettext\(\s*(?:'([^'\\]*(?:\\.[^'\\]*)*)'|\"([^\"\\]*(?:\\.[^\"\\]*)*)\")",
        text,
    ):
        raw = m.group(1) if m.group(1) is not None else m.group(2)
        keys.add(raw.replace("\\'", "'").replace('\\"', '"'))
    return keys


def main() -> int:
    errors: list[str] = []
    website_keys = extract_vue_keys(ROOT / "frontend/components/Stations/Website.vue")
    if len(website_keys) < 200:
        errors.append(f"Unexpectedly low Website.vue key count: {len(website_keys)}")

    for loc in ("pt_BR", "es_ES"):
        json_path = ROOT / f"translations/{loc}.UTF-8/translations.json"
        data = json.loads(json_path.read_text(encoding="utf-8")).get(loc, {})
        missing = sorted(k for k in website_keys if k not in data or not str(data[k]).strip())
        if missing:
            errors.append(f"[{loc}] Missing {len(missing)} Website.vue keys in translations.json (e.g. {missing[:5]})")

        for k in sorted(website_keys):
            if k in data:
                k_ph = sorted(PH_RE.findall(k))
                v_ph = sorted(PH_RE.findall(str(data[k])))
                if k_ph != v_ph:
                    errors.append(f"[{loc}] Placeholder mismatch for {k!r}: expected {k_ph}, got {v_ph}")

        php_path = ROOT / f"translations/{loc}.UTF-8/LC_MESSAGES/default.php"
        php_code = f'$c = (require "{php_path}")["messages"][""]; echo json_encode($c, JSON_UNESCAPED_UNICODE);'
        php_map = json.loads(subprocess.check_output(["php", "-r", php_code]).decode("utf-8"))
        for dk in DEMO_KEYS:
            if dk not in php_map or not str(php_map[dk]).strip():
                errors.append(f"[{loc}] Missing Demo key in default.php: {dk!r}")
            else:
                if sorted(PH_RE.findall(dk)) != sorted(PH_RE.findall(str(php_map[dk]))):
                    errors.append(f"[{loc}] Placeholder mismatch for Demo key {dk!r}")

    vite_dir = ROOT / "web/static/vite_dist"
    if vite_dir.is_dir():
        checks = [
            ("translations-pt_BR.UTF-8-*.js", "Site Local ativo neste servidor"),
            ("translations-es_ES.UTF-8-*.js", "Sitio local activo en este servidor"),
        ]
        for pattern, needle in checks:
            matches = glob.glob(str(vite_dir / pattern))
            if not matches:
                errors.append(f"Built Vite chunk not found: {pattern}")
            elif not any(needle in pathlib.Path(p).read_text(encoding="utf-8", errors="ignore") for p in matches):
                errors.append(f"Built Vite chunk {pattern} missing expected translation: {needle!r}")

    if errors:
        for e in errors:
            print(f"ERROR: {e}", file=sys.stderr)
        return 1

    print(f"I18N_GUARD=PASS (website_keys={len(website_keys)}, demo_keys={len(DEMO_KEYS)}, locales=pt_BR,es_ES)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
