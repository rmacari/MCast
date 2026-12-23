#!/usr/bin/env bash
# AzuraCast -> MCast migration helper (local Docker host OR remote AzuraCast server via SSH).
#
# Usage (local AzuraCast on same host):
#   ./migrate-from-azuracast.sh
#
# Usage (remote AzuraCast on another server):
#   REMOTE_HOST=ubuntu@old-server.example.com SSH_KEY=~/.ssh/id_ed25519 ./migrate-from-azuracast.sh
#
# Optional env vars:
#   SOURCE_CONTAINER=azuracast  MCAST_CONTAINER=mcast  MCAST_URL=http://127.0.0.1:8880
#   SOURCE_STATION=short_name   TARGET_STATION=short_name  DRY_RUN=1  REMOTE_SUDO=1
set -euo pipefail

SOURCE_CONTAINER="${SOURCE_CONTAINER:-azuracast}"
MCAST_CONTAINER="${MCAST_CONTAINER:-mcast}"
MCAST_URL="${MCAST_URL:-http://127.0.0.1:8880}"
TARGET_STATION="${TARGET_STATION:-}"
SOURCE_STATION="${SOURCE_STATION:-}"
REMOTE_HOST="${REMOTE_HOST:-}"
SSH_KEY="${SSH_KEY:-}"
SSH_PORT="${SSH_PORT:-22}"
REMOTE_SUDO="${REMOTE_SUDO:-0}"
DRY_RUN="${DRY_RUN:-0}"

mig_lang() {
  local raw="${MCAST_INSTALL_LANG:-${MCAST_LOCALE:-}}"
  if [[ -z "$raw" && -f azuracast.env ]]; then
    raw="$(grep -E '^LANG=' azuracast.env 2>/dev/null | head -n 1 | cut -d= -f2- | tr -d '"'\'' ' || true)"
  fi
  raw="${raw:-${LANG:-en}}"
  raw="$(printf '%s' "$raw" | tr '[:upper:]' '[:lower:]')"
  case "$raw" in
    pt*) echo "pt" ;;
    es*) echo "es" ;;
    *) echo "en" ;;
  esac
}

mig_msg() {
  local key="$1"
  local lang
  lang="$(mig_lang)"
  case "${lang}:${key}" in
    pt:err_prefix) echo "ERRO:" ;;
    es:err_prefix) echo "ERROR:" ;;
    en:err_prefix) echo "ERROR:" ;;
    pt:remote_mode) echo "Modo REMOTO ativado: puxando dados de ${2:-} (container: ${3:-})" ;;
    es:remote_mode) echo "Modo REMOTO activado: obteniendo datos de ${2:-} (contenedor: ${3:-})" ;;
    en:remote_mode) echo "REMOTE mode enabled: pulling data from ${2:-} (container: ${3:-})" ;;
    pt:local_mode) echo "Modo LOCAL ativado: puxando dados do container ${2:-} neste servidor" ;;
    es:local_mode) echo "Modo LOCAL activado: obteniendo datos del contenedor ${2:-} en este servidor" ;;
    en:local_mode) echo "LOCAL mode enabled: pulling data from container ${2:-} on this server" ;;
    pt:detected_stations) echo "Estações detectadas para migração (${2:-0}): ${3:-}" ;;
    es:detected_stations) echo "Emisoras detectadas para migración (${2:-0}): ${3:-}" ;;
    en:detected_stations) echo "Stations detected for migration (${2:-0}): ${3:-}" ;;
    pt:exporting_db) mig_msg exporting_db ;;
    es:exporting_db) echo "Exportando base de datos de AzuraCast (solo SQL, ligero)..." ;;
    en:exporting_db) echo "Exporting AzuraCast database (SQL only, lightweight)..." ;;
    pt:migrating_station) echo "Migrando estação: ${2:-} -> ${3:-}" ;;
    es:migrating_station) echo "Migrando emisora: ${2:-} -> ${3:-}" ;;
    en:migrating_station) echo "Migrating station: ${2:-} -> ${3:-}" ;;
    pt:copying_media) echo "Copiando mídia, podcasts e capas..." ;;
    es:copying_media) echo "Copiando archivos de audio, podcasts y portadas..." ;;
    en:copying_media) echo "Copying media, podcasts, and cover art..." ;;
    pt:dry_run_skip_copy) echo "Dry-run: pulando cópia de arquivos para ${2:-}." ;;
    es:dry_run_skip_copy) echo "Dry-run: omitiendo copia de archivos para ${2:-}." ;;
    en:dry_run_skip_copy) echo "Dry-run: skipping file copy for ${2:-}." ;;
    pt:dry_run_no_exec) echo "Dry-run: não enviarei execute." ;;
    es:dry_run_no_exec) echo "Dry-run: no se enviará execute." ;;
    en:dry_run_no_exec) echo "Dry-run: skipping execute flag." ;;
    pt:job_created) echo "Job criado para ${2:-}: ${3:-}" ;;
    es:job_created) echo "Trabajo creado para ${2:-}: ${3:-}" ;;
    en:job_created) echo "Job created for ${2:-}: ${3:-}" ;;
    pt:waiting_job) echo "Aguardando job ${2:-} (${3:-})..." ;;
    es:waiting_job) echo "Esperando trabajo ${2:-} (${3:-})..." ;;
    en:waiting_job) echo "Waiting for job ${2:-} (${3:-})..." ;;
    pt:station_done) echo "Migração de ${2:-} concluída." ;;
    es:station_done) echo "Migración de ${2:-} completada." ;;
    en:station_done) echo "Migration of ${2:-} completed." ;;
    pt:station_failed) echo "Migração de ${2:-} falhou." ;;
    es:station_failed) echo "La migración de ${2:-} falló." ;;
    en:station_failed) echo "Migration of ${2:-} failed." ;;
    pt:all_done) echo "Todas as estações (${2:-0}) foram migradas com sucesso." ;;
    es:all_done) echo "Todas las emisoras (${2:-0}) fueron migradas con éxito." ;;
    en:all_done) echo "All stations (${2:-0}) were migrated successfully." ;;
    pt:skipping_done) echo "Pulando estação ${2:-} (já migrada com sucesso anteriormente)." ;;
    es:skipping_done) echo "Omitiendo emisora ${2:-} (ya migrada con éxito anteriormente)." ;;
    en:skipping_done) echo "Skipping station ${2:-} (already migrated successfully)." ;;
    pt:no_origin_id) echo "[AVISO] Identificador da instância de origem ausente; a retomada automática não conseguirá reconhecer estações já concluídas." ;;
    es:no_origin_id) echo "[AVISO] Falta el identificador de la instancia de origen; la reanudación automática no podrá reconocer emisoras ya completadas." ;;
    en:no_origin_id) echo "[WARN] Source instance identifier is missing; automatic resume cannot recognize previously completed stations." ;;
    pt:no_job) echo "o wizard não retornou um job para ${2:-} (HTTP ${3:-000}: ${4:-sem corpo})" ;;
    es:no_job) echo "el asistente no devolvió un trabajo para ${2:-} (HTTP ${3:-000}: ${4:-sin respuesta})" ;;
    en:no_job) echo "the migration wizard did not return a job for ${2:-} (HTTP ${3:-000}: ${4:-empty body})" ;;
    *) echo "$key" ;;
  esac
}

die() { echo "$(mig_msg err_prefix) $*" >&2; exit 1; }
need() { command -v "$1" >/dev/null || die "comando ausente: $1"; }

validate_short_name() {
  local label="$1" val="$2"
  [[ -n "$val" ]] || die "$label vazio."
  [[ "$val" != /* && "$val" != *"/"* && "$val" != *"\\"* && "$val" != *".."* && "$val" != *[[:space:]]* ]] \
    || die "$label inválido ('$val'): caracteres ou traversal não permitidos."
  [[ "$val" =~ ^[a-zA-Z0-9][a-zA-Z0-9._-]{0,99}$ ]] \
    || die "$label inválido ('$val'): use apenas letras, números, '.', '_' ou '-'."
}

assert_under_root() {
  local root="$1" child="$2" label="$3"
  python3 - "$root" "$child" "$label" <<'PY'
import os, sys
root, child, label = sys.argv[1], sys.argv[2], sys.argv[3]
r_root = os.path.realpath(root)
r_child = os.path.realpath(child)
if r_child != r_root and not r_child.startswith(r_root + os.sep):
    sys.stderr.write(f"ERRO: {label} escapa do diretório permitido ({r_child} fora de {r_root}).\n")
    sys.exit(1)
PY
}

[[ -n "$TARGET_STATION" ]] && validate_short_name "TARGET_STATION" "$TARGET_STATION"
[[ -n "$SOURCE_STATION" ]] && validate_short_name "SOURCE_STATION" "$SOURCE_STATION"

need docker
need curl
need python3

SSH_OPTS=(-p "$SSH_PORT" -o BatchMode=no -o StrictHostKeyChecking=accept-new)
if [[ -n "$SSH_KEY" ]]; then
  SSH_OPTS+=(-i "$SSH_KEY")
fi

run_src() {
  if [[ -n "$REMOTE_HOST" ]]; then
    if [[ "$REMOTE_SUDO" == "1" ]]; then
      ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "sudo $*"
    else
      ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "$*"
    fi
  else
    "$@"
  fi
}

run_src_docker() {
  if [[ -n "$REMOTE_HOST" ]]; then
    local qargs=""
    local arg
    for arg in "$@"; do
      qargs+=" $(printf '%q' "$arg")"
    done
    if [[ "$REMOTE_SUDO" == "1" ]]; then
      ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "sudo docker${qargs}"
    else
      ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "docker${qargs}"
    fi
  else
    docker "$@"
  fi
}

run_src_db_exec() {
  if [[ -n "$REMOTE_HOST" ]]; then
    local qargs=""
    local arg
    for arg in "$@"; do
      qargs+=" $(printf '%q' "$arg")"
    done
    if [[ "$REMOTE_SUDO" == "1" ]]; then
      printf '%s\n' "$DB_PASS" | ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "IFS= read -r MYSQL_PWD; export MYSQL_PWD; exec sudo --preserve-env=MYSQL_PWD docker exec -e MYSQL_PWD${qargs}"
    else
      printf '%s\n' "$DB_PASS" | ssh "${SSH_OPTS[@]}" "$REMOTE_HOST" "IFS= read -r MYSQL_PWD; export MYSQL_PWD; exec docker exec -e MYSQL_PWD${qargs}"
    fi
  else
    MYSQL_PWD="$DB_PASS" docker exec -e MYSQL_PWD "$@"
  fi
}

if [[ -n "$REMOTE_HOST" ]]; then
  need ssh
  need rsync
  mig_msg remote_mode "$REMOTE_HOST" "$SOURCE_CONTAINER"
else
  mig_msg local_mode "$SOURCE_CONTAINER"
fi

run_src_docker inspect "$SOURCE_CONTAINER" >/dev/null 2>&1 || die "container AzuraCast '$SOURCE_CONTAINER' não encontrado"
docker inspect "$MCAST_CONTAINER" >/dev/null 2>&1 || die "container MCast '$MCAST_CONTAINER' não encontrado"
run_src_docker inspect -f '{{.State.Running}}' "$SOURCE_CONTAINER" | grep -q true || die "AzuraCast precisa estar em execução para este modo; inicie o AzuraCast ou use o wizard web (/migrate) com dump manual."

DB_PASS=$(run_src_docker inspect "$SOURCE_CONTAINER" --format '{{range .Config.Env}}{{println .}}{{end}}' | sed -n 's/^MYSQL_PASSWORD=//p' | head -1)
DB_USER=$(run_src_docker inspect "$SOURCE_CONTAINER" --format '{{range .Config.Env}}{{println .}}{{end}}' | sed -n 's/^MYSQL_USER=//p' | head -1)
DB_NAME=$(run_src_docker inspect "$SOURCE_CONTAINER" --format '{{range .Config.Env}}{{println .}}{{end}}' | sed -n 's/^MYSQL_DATABASE=//p' | head -1)
[[ -n "$DB_PASS" && -n "$DB_USER" && -n "$DB_NAME" ]] || die "não foi possível ler credenciais do banco do AzuraCast"

TOKEN=$(docker exec "$MCAST_CONTAINER" cat /var/azuracast/migration_token 2>/dev/null || true)
[[ -n "$TOKEN" ]] || die "token de migração ausente em $MCAST_CONTAINER:/var/azuracast/migration_token"

SRC_STATIONS_ROOT=$(run_src_docker inspect "$SOURCE_CONTAINER" --format '{{range .Mounts}}{{if eq .Destination "/var/azuracast/stations"}}{{println .Source}}{{end}}{{end}}' | head -1)
DST_STATIONS_ROOT=$(docker inspect "$MCAST_CONTAINER" --format '{{range .Mounts}}{{if eq .Destination "/var/azuracast/stations"}}{{println .Source}}{{end}}{{end}}' | head -1)
[[ -n "$SRC_STATIONS_ROOT" ]] || die "volume /var/azuracast/stations do AzuraCast não encontrado"
[[ -n "$DST_STATIONS_ROOT" && -d "$DST_STATIONS_ROOT" ]] || die "volume /var/azuracast/stations do MCast não encontrado no host"

if [[ -n "$SOURCE_STATION" ]]; then
  STATIONS=("$SOURCE_STATION")
else
  STATIONS=()
  while IFS= read -r _st; do
    [[ -n "$_st" ]] && STATIONS+=("$_st")
  done < <(run_src_db_exec "$SOURCE_CONTAINER" mariadb -u "$DB_USER" -N -e "SELECT short_name FROM \`${DB_NAME}\`.station ORDER BY id;")
fi
[[ ${#STATIONS[@]} -gt 0 ]] || die "nenhuma estação encontrada no AzuraCast"
mig_msg detected_stations "${#STATIONS[@]}" "${STATIONS[*]}"

TMP=$(mktemp -d /tmp/mcast-migrate.XXXXXX)
trap 'rm -rf "$TMP"' EXIT

mig_msg exporting_db
run_src_db_exec "$SOURCE_CONTAINER" mariadb-dump -u "$DB_USER" --single-transaction --routines --triggers "$DB_NAME" > "$TMP/dump.sql"

python3 - "$TMP" <<'PY'
import os, sys, zipfile
root = sys.argv[1]
with zipfile.ZipFile(os.path.join(root, 'dump-only.zip'), 'w', zipfile.ZIP_DEFLATED) as z:
    z.write(os.path.join(root, 'dump.sql'), 'dump.sql')
PY

sync_dir() {
  local src="$1" dst="$2"
  mkdir -p "$dst"
  if [[ -n "$REMOTE_HOST" ]]; then
    local ssh_cmd="ssh -p $SSH_PORT -o StrictHostKeyChecking=accept-new"
    [[ -n "$SSH_KEY" ]] && ssh_cmd="$ssh_cmd -i $SSH_KEY"
    rsync -az --info=progress2 -e "$ssh_cmd" "$REMOTE_HOST:$src/" "$dst/" 2>/dev/null || true
  else
    [[ -d "$src" ]] || return 0
    if command -v rsync >/dev/null 2>&1; then
      rsync -a --info=progress2 "$src/" "$dst/"
    else
      cp -a "$src/." "$dst/"
    fi
  fi
}

# Derive a non-empty origin instance fingerprint (missing app_unique_identifier never matches as shared identity).
SRC_APP_UID="$(run_src_db_exec "$SOURCE_CONTAINER" mariadb -u "$DB_USER" -N -e "SELECT COALESCE(app_unique_identifier, '') FROM \`${DB_NAME}\`.settings LIMIT 1;" 2>/dev/null | tr -d '\r\n' || true)"
SOURCE_FINGERPRINT=""
if [[ -n "$SRC_APP_UID" ]]; then
  SOURCE_FINGERPRINT="$(printf '%s|%s|%s' "${REMOTE_HOST:-local}" "$SOURCE_CONTAINER" "$SRC_APP_UID" | sha256sum | awk '{print $1}')"
else
  mig_msg no_origin_id
fi

# Clear any previous full-set completion marker before starting/resuming a migration run.
if [[ "$DRY_RUN" != "1" ]]; then
  docker exec "$MCAST_CONTAINER" rm -f /var/azuracast/migrations/.migration_completed.json 2>/dev/null || true
fi

station_already_migrated() {
  local src_short="$1"
  local target_short="$2"
  [[ -n "${SOURCE_FINGERPRINT:-}" ]] || return 1
  docker exec "$MCAST_CONTAINER" php -r '
    require "/var/azuracast/www/vendor/autoload.php";
    $fp = $argv[1];
    $src = $argv[2];
    $target = $argv[3];
    $marker = "/var/azuracast/migrations/.station_done_" . $target . ".json";
    if ($fp === "" || !is_file($marker)) {
        exit(1);
    }
    $d = json_decode((string)@file_get_contents($marker), true);
    if (
        !is_array($d)
        || ($d["source_fingerprint"] ?? "") !== $fp
        || ($d["source_station"] ?? "") !== $src
        || ($d["target_station"] ?? "") !== $target
        || (int)($d["target_station_id"] ?? 0) <= 0
    ) {
        exit(1);
    }
    // Verify the exact target Station entity (same ID and short_name) still exists in MCast DB.
    $di = App\AppFactory::createApp()->getContainer();
    $em = $di->get(Doctrine\ORM\EntityManagerInterface::class);
    $st = $em->find(App\Entity\Station::class, (int)$d["target_station_id"]);
    if (!$st instanceof App\Entity\Station || $st->short_name !== $target) {
        exit(1);
    }
    exit(0);
  ' -- "$SOURCE_FINGERPRINT" "$src_short" "$target_short" 2>/dev/null
}

write_station_done_marker() {
  local src_short="$1"
  local target_short="$2"
  local job_id="$3"
  [[ -n "${SOURCE_FINGERPRINT:-}" ]] || return 0
  docker exec "$MCAST_CONTAINER" php -r '
    require "/var/azuracast/www/vendor/autoload.php";
    $fp = $argv[1];
    $src = $argv[2];
    $target = $argv[3];
    $job = $argv[4];
    $di = App\AppFactory::createApp()->getContainer();
    $em = $di->get(Doctrine\ORM\EntityManagerInterface::class);
    $st = $em->getRepository(App\Entity\Station::class)->findOneBy(["short_name" => $target]);
    if (!$st instanceof App\Entity\Station || (int)$st->id <= 0) {
        exit(0);
    }
    $payload = json_encode([
        "source_fingerprint" => $fp,
        "source_station" => $src,
        "target_station" => $target,
        "target_station_id" => (int)$st->id,
        "job_id" => $job,
        "completed_at" => gmdate("Y-m-d\TH:i:s\Z"),
    ], JSON_UNESCAPED_SLASHES) . "\n";
    $dst = "/var/azuracast/migrations/.station_done_" . $target . ".json";
    $tmp = $dst . ".tmp." . getmypid();
    if (file_put_contents($tmp, $payload) !== false) {
        @chown($tmp, "azuracast");
        @chmod($tmp, 0644);
        @rename($tmp, $dst);
    }
  ' -- "$SOURCE_FINGERPRINT" "$src_short" "$target_short" "$job_id" 2>/dev/null || true
}

for SRC_SHORT in "${STATIONS[@]}"; do
  validate_short_name "SRC_SHORT" "$SRC_SHORT"
  DST_SHORT="${TARGET_STATION:-$SRC_SHORT}"
  validate_short_name "DST_SHORT" "$DST_SHORT"
  if [[ "$DRY_RUN" != "1" ]] && station_already_migrated "$SRC_SHORT" "$DST_SHORT"; then
    mig_msg skipping_done "$DST_SHORT"
    continue
  fi
  echo "============================================================"
  mig_msg migrating_station "$SRC_SHORT" "$DST_SHORT"
  echo "============================================================"

  if [[ "$DRY_RUN" != "1" ]]; then
    if [[ -z "$REMOTE_HOST" ]]; then
      assert_under_root "$SRC_STATIONS_ROOT" "$SRC_STATIONS_ROOT/$SRC_SHORT" "SRC_SHORT"
    fi
    assert_under_root "$DST_STATIONS_ROOT" "$DST_STATIONS_ROOT/$DST_SHORT" "DST_SHORT"
    mig_msg copying_media
    sync_dir "$SRC_STATIONS_ROOT/$SRC_SHORT/media" "$DST_STATIONS_ROOT/$DST_SHORT/media"
    sync_dir "$SRC_STATIONS_ROOT/$SRC_SHORT/podcasts" "$DST_STATIONS_ROOT/$DST_SHORT/podcasts"
    sync_dir "$SRC_STATIONS_ROOT/$SRC_SHORT/album_art" "$DST_STATIONS_ROOT/$DST_SHORT/album_art"
    docker exec "$MCAST_CONTAINER" chown -R azuracast:azuracast "/var/azuracast/stations/$DST_SHORT" 2>/dev/null || true
  else
    mig_msg dry_run_skip_copy "$DST_SHORT"
  fi

  AUTH_CFG="$TMP/curl-auth.cfg"
  (umask 077 && printf 'header = "X-Migration-Token: %s"\n' "$TOKEN" > "$AUTH_CFG")

  ARGS=(
    -s -K "$AUTH_CFG" -X POST "$MCAST_URL/migrate"
    -F "source_station=$SRC_SHORT"
    -F "station=$DST_SHORT"
    -F "backup=@$TMP/dump-only.zip"
    -F "media_path=/var/azuracast/stations/$DST_SHORT/media"
    -F "create_station=1"
    -F "import_history=1"
  )
  if [[ "$DRY_RUN" == "1" ]]; then
    mig_msg dry_run_no_exec
  else
    ARGS+=(-F "execute=1")
  fi

  # Ensure target migrations directory is writable by azuracast (PHP-FPM) so .admission.lock succeeds.
  docker exec "$MCAST_CONTAINER" sh -c "mkdir -p /var/azuracast/migrations && chown -R azuracast:azuracast /var/azuracast/migrations && chmod 775 /var/azuracast/migrations" 2>/dev/null || true

  COOKIE_JAR="$TMP/cookies.txt"
  touch "$COOKIE_JAR"
  chmod 600 "$COOKIE_JAR"

  RESP_HEADERS="$TMP/resp_headers.txt"
  RESP_BODY="$TMP/resp_body.txt"
  rm -f "$RESP_HEADERS" "$RESP_BODY"
  HTTP_CODE=$(curl -sS -c "$COOKIE_JAR" "${ARGS[@]}" -D "$RESP_HEADERS" -o "$RESP_BODY" -w '%{http_code}' --max-time 7200 || true)
  LOCATION=""
  if [[ -f "$RESP_HEADERS" ]]; then
    LOCATION=$(tr -d '\r' < "$RESP_HEADERS" | sed -n 's/^Location: //Ip' | head -1)
  fi
  JOB=$(printf '%s' "$LOCATION" | sed -nE 's/.*job=([a-f0-9]+).*/\1/p')
  if [[ -z "$LOCATION" || -z "$JOB" || ! "$HTTP_CODE" =~ ^(200|301|302|303|307|308)$ ]]; then
    BODY_PREVIEW=$(sed -E 's/<[^>]+>/ /g' "$RESP_BODY" 2>/dev/null | tr -s '[:space:]' ' ' | head -c 260)
    die "$(mig_msg no_job "$SRC_SHORT" "${HTTP_CODE:-000}" "${BODY_PREVIEW:-}")"
  fi
  mig_msg job_created "$SRC_SHORT" "$JOB"

  while true; do
    sleep 5
    PAGE=$(curl -s -b "$COOKIE_JAR" "$MCAST_URL/migrate?job=$JOB" --max-time 30 || true)
    if printf '%s' "$PAGE" | grep -q 'Status: <strong>done'; then
      if [[ "$DRY_RUN" != "1" ]]; then
        write_station_done_marker "$SRC_SHORT" "$DST_SHORT" "$JOB"
      fi
      mig_msg station_done "$SRC_SHORT"
      printf '%s' "$PAGE" | sed -n 's/.*<pre class="out">\(.*\)<\/pre>.*/\1/p' | head -c 4000
      echo ""
      break
    fi
    if printf '%s' "$PAGE" | grep -q 'Status: <strong>failed'; then
      mig_msg station_failed "$SRC_SHORT" >&2
      printf '%s' "$PAGE" | sed -n 's/.*<pre class="out">\(.*\)<\/pre>.*/\1/p' | head -c 4000 >&2
      exit 1
    fi
    mig_msg waiting_job "$JOB" "$SRC_SHORT"
  done
done

if [[ "$DRY_RUN" != "1" ]]; then
  docker exec "$MCAST_CONTAINER" sh -c '
    set -e
    tmp="/var/azuracast/migrations/.migration_completed.json.tmp.$$"
    printf "{\"completed_at\":\"%s\",\"stations_count\":%d}\n" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "'"${#STATIONS[@]}"'" > "$tmp"
    chown azuracast:azuracast "$tmp" 2>/dev/null || true
    chmod 644 "$tmp" 2>/dev/null || true
    mv -f "$tmp" /var/azuracast/migrations/.migration_completed.json
  ' 2>/dev/null || true
fi
mig_msg all_done "${#STATIONS[@]}"
