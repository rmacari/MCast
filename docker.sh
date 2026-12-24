#!/usr/bin/env bash
# shellcheck disable=SC2145,SC2178,SC2120,SC2162

PODMAN_MODE=0

# Docker and Docker Compose aliases
d() {
  if [[ $PODMAN_MODE -ne 0 ]]; then
    podman "$@"
  else
    docker "$@"
  fi
}

dc() {
  if [[ $PODMAN_MODE -ne 0 ]]; then
    podman-compose "$@"
  else
    if [[ $(docker compose version) ]]; then
      docker compose "$@"
    else
      docker-compose "$@"
    fi
  fi
}

# Functions to manage .env files
__dotenv=
__dotenv_file=
__dotenv_cmd=.env

.env() {
  REPLY=()
  [[ $__dotenv_file || ${1-} == -* ]] || .env.--file .env || return
  if declare -F -- ".env.${1-}" >/dev/null; then
    .env."$@"
    return
  fi
  return 64
}

.env.-f() { .env.--file "$@"; }

.env.get() {
  .env::arg "get requires a key" "$@" &&
    [[ "$__dotenv" =~ ^(.*(^|$'\n'))([ ]*)"$1="(.*)$ ]] &&
    REPLY=${BASH_REMATCH[4]%%$'\n'*} && REPLY=${REPLY%"${REPLY##*[![:space:]]}"}
}

.env.parse() {
  local line key
  while IFS= read -r line; do
    line=${line#"${line%%[![:space:]]*}"} # trim leading whitespace
    line=${line%"${line##*[![:space:]]}"} # trim trailing whitespace
    if [[ ! "$line" || "$line" == '#'* ]]; then continue; fi
    if (($#)); then
      for key; do
        if [[ $key == "${line%%=*}" ]]; then
          REPLY+=("$line")
          break
        fi
      done
    else
      REPLY+=("$line")
    fi
  done <<<"$__dotenv"
  ((${#REPLY[@]}))
}

.env.export() { ! .env.parse "$@" || export "${REPLY[@]}"; }

.env.set() {
  .env::file load || return
  local key saved=$__dotenv
  while (($#)); do
    key=${1#+}
    key=${key%%=*}
    if .env.get "$key"; then
      REPLY=()
      if [[ $1 == +* ]]; then
        shift
        continue # skip if already found
      elif [[ $1 == *=* ]]; then
        __dotenv=${BASH_REMATCH[1]}${BASH_REMATCH[3]}$1$'\n'${BASH_REMATCH[4]#*$'\n'}
      else
        __dotenv=${BASH_REMATCH[1]}${BASH_REMATCH[4]#*$'\n'}
        continue # delete all occurrences
      fi
    elif [[ $1 == *=* ]]; then
      __dotenv+="${1#+}"$'\n'
    fi
    shift
  done
  [[ $__dotenv == "$saved" ]] || .env::file save
}

.env.puts() { echo "${1-}" >>"$__dotenv_file" && __dotenv+="$1"$'\n'; }

.env.generate() {
  .env::arg "key required for generate" "$@" || return
  .env.get "$1" && return || REPLY=$("${@:2}") || return
  .env::one "generate: ouptut of '${*:2}' has more than one line" "$REPLY" || return
  .env.puts "$1=$REPLY"
}

.env.--file() {
  .env::arg "filename required for --file" "$@" || return
  __dotenv_file=$1
  .env::file load || return
  (($# < 2)) || .env "${@:2}"
}

.env::arg() { [[ "${2-}" ]] || {
  echo "$__dotenv_cmd: $1" >&2
  return 64
}; }

.env::one() { [[ "$2" != *$'\n'* ]] || .env::arg "$1"; }

.env::file() {
  local REPLY=$__dotenv_file
  case "$1" in
  load)
    __dotenv=
    ! [[ -f "$REPLY" ]] || __dotenv="$(<"$REPLY")"$'\n' || return
    ;;
  save)
    if [[ -L "$REPLY" ]] && declare -F -- realpath.resolved >/dev/null; then
      realpath.resolved "$REPLY"
    fi
    { [[ ! -f "$REPLY" ]] || cp -p "$REPLY" "$REPLY.bak"; } &&
      printf %s "$__dotenv" >"$REPLY.bak" && mv "$REPLY.bak" "$REPLY"
    ;;
  esac
}

# Shortcut to convert semver version (x.yyy.zzz) into a comparable number.
version-number() {
  echo "$@" | awk -F. '{ printf("%03d%03d%03d\n", $1,$2,$3); }'
}

# Get the current release channel for AzuraCast
get-release-channel() {
  local AZURACAST_VERSION="latest"
  if [[ -f .env ]]; then
    .env --file .env get AZURACAST_VERSION
    AZURACAST_VERSION="${REPLY:-latest}"
  fi

  echo "$AZURACAST_VERSION"
}

get-release-branch-name() {
  echo "main"
}

# This is a general-purpose function to ask Yes/No questions in Bash, either
# with or without a default answer. It keeps repeating the question until it
# gets a valid answer.
ask() {
  # https://djm.me/ask
  local prompt default reply

  while true; do

    if [[ "${2:-}" == "Y" ]]; then
      prompt="Y/n"
      default=Y
    elif [[ "${2:-}" == "N" ]]; then
      prompt="y/N"
      default=N
    else
      prompt="y/n"
      default=
    fi

    # Ask the question (not using "read -p" as it uses stderr not stdout)
    echo -n "$1 [$prompt] "

    read reply

    # Default?
    if [[ -z "$reply" ]]; then
      reply=${default}
    fi

    # Check if the reply is valid
    case "$reply" in
    Y* | y*) return 0 ;;
    N* | n*) return 1 ;;
    esac

  done
}

# Generate a prompt to set an environment file value.
envfile-set() {
  local VALUE INPUT

  .env --file .env

  .env get "$1"
  VALUE=${REPLY:-$2}

  echo -n "$3 [$VALUE]: "
  read INPUT

  VALUE=${INPUT:-$VALUE}

  .env set "${1}=${VALUE}"
}

#
# Configure the ports used by AzuraCast.
#
setup-ports() {
  envfile-set "AZURACAST_HTTP_PORT" "80" "Port to use for HTTP connections"
  envfile-set "AZURACAST_HTTPS_PORT" "443" "Port to use for HTTPS connections"
  envfile-set "AZURACAST_SFTP_PORT" "2022" "Port to use for SFTP connections"
}

#
# Configure release mode settings.
#
setup-release() {
  if [[ ! -f .env ]]; then
    curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/sample.env -o .env
  fi

  local OLD_RELEASE_CHANNEL
  .env --file .env get AZURACAST_VERSION
  OLD_RELEASE_CHANNEL="${REPLY:-latest}"

  local AZURACAST_VERSION="${OLD_RELEASE_CHANNEL}"

  if [[ ! -z "${1}" ]]; then
    echo "Setting release channel to the specific value: ${1}"
    AZURACAST_VERSION="${1}"
  elif [[ $AZURACAST_VERSION == "latest" ]]; then
    if ask "Your current release channel is 'Rolling Release'. Switch to 'Stable' release channel?" N; then
      AZURACAST_VERSION="stable"
    fi
  elif [[ $AZURACAST_VERSION == "stable" ]]; then
    if ask "Your current release channel is 'Stable'. Switch to 'Rolling Release' release channel?" N; then
      AZURACAST_VERSION="latest"
    fi
  else
    if ask "Your current release channel is locked to a stable release, version '${OLD_RELEASE_CHANNEL}'. Switch to the 'Stable' release channel?" N; then
      AZURACAST_VERSION="stable"
    fi
  fi

  .env --file .env set AZURACAST_VERSION=${AZURACAST_VERSION}

  if [[ $AZURACAST_VERSION != $OLD_RELEASE_CHANNEL ]]; then
    if ask "You should update the Docker Utility Script after changing release channels. Automatically update it now?" Y; then
      update-self
    fi
  fi
}

check-install-requirements() {
  local CURRENT_OS CURRENT_ARCH REQUIRED_COMMANDS SCRIPT_DIR

  set -e

  echo "Checking installation requirements for MCast..."

  CURRENT_OS=$(uname -s)
  if [[ $CURRENT_OS == "Linux" ]]; then
    echo -en "\e[32m[PASS]\e[0m Operating System: ${CURRENT_OS}\n"
  elif [[ $CURRENT_OS == "Darwin" ]]; then
    echo -en "\e[32m[PASS]\e[0m Operating System: ${CURRENT_OS}\n"
  else
    echo -en "\e[41m[FAIL]\e[0m Operating System: ${CURRENT_OS}\n"

    echo "       You are running an unsupported operating system."
    echo "       Automated MCast installation is not currently supported on this"
    echo "       operating system."
    exit 1
  fi

  CURRENT_ARCH=$(uname -m)
  if [[ $CURRENT_ARCH == "x86_64" ]]; then
    echo -en "\e[32m[PASS]\e[0m Architecture: ${CURRENT_ARCH}\n"
  elif [[ $CURRENT_ARCH == "aarch64" ]] || [[ $CURRENT_ARCH == "arm64" ]]; then
    echo -en "\e[32m[PASS]\e[0m Architecture: ${CURRENT_ARCH}\n"
  else
    echo -en "\e[41m[FAIL]\e[0m Architecture: ${CURRENT_ARCH}\n"

    echo "       You are running an unsupported processor architecture."
    echo "       Automated MCast installation is not currently supported on this "
    echo "       operating system."
    exit 1
  fi

  REQUIRED_COMMANDS=(curl awk)
  for COMMAND in "${REQUIRED_COMMANDS[@]}" ; do
    if [[ $(command -v "$COMMAND") ]]; then
      echo -en "\e[32m[PASS]\e[0m Command Present: ${COMMAND}\n"
    else
      echo -en "\e[41m[FAIL]\e[0m Command Present: ${COMMAND}\n"

      echo "       ${COMMAND} does not appear to be installed."
      echo "       Install ${COMMAND} using your host's package manager,"
      echo "       then continue installing using this script."
      exit 1
    fi
  done

  if [[ $CURRENT_OS == "Darwin" ]]; then
    # On macOS with Docker Desktop, root is not needed
    echo -en "\e[32m[PASS]\e[0m User Permissions (macOS Docker Desktop)\n"
  elif [[ $EUID -ne 0 ]]; then
    if [[ $(command -v sudo) ]]; then
      echo -en "\e[32m[PASS]\e[0m User Permissions\n"
    else
      echo -en "\e[41m[FAIL]\e[0m User Permissions\n"

      echo "       You are not currently the root user, and "
      echo "       'sudo' does not appear to be installed."
      echo "       Install sudo using your host's package manager,"
      echo "       then continue installing using this script."
      exit 1
    fi
  else
    echo -en "\e[32m[PASS]\e[0m User Permissions\n"
  fi

  SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" &> /dev/null && pwd )"
  if [[ $SCRIPT_DIR == "/var/mcast" ]]; then
    echo -en "\e[32m[PASS]\e[0m Installation Directory\n"
  else
    echo -en "\e[93m[WARN]\e[0m Installation Directory\n"
    echo "       MCast is not installed in /var/mcast, as is recommended"
    echo "       for most installations. (/var/azuracast is only needed as a"
    echo "       migration source when migrating from an existing AzuraCast"
    echo "       installation.) This will not prevent MCast from working, but"
    echo "       you will need to update any instructions in our documentation"
    echo "       to reflect your current directory:"
    echo "       $SCRIPT_DIR"
  fi

  echo -en "\e[32m[PASS]\e[0m All requirements met!\n"

  set +e
}

install-docker() {
  set -e

  CURRENT_OS=$(uname -s)
  if [[ $CURRENT_OS == "Darwin" ]]; then
    echo "On macOS, Docker must be installed manually via Docker Desktop."
    echo "Download it from: https://www.docker.com/products/docker-desktop/"
    echo "Once Docker Desktop is installed and running, re-run this script."
    exit 1
  fi

  if [[ $CURRENT_OS != "Linux" ]]; then
    echo "The automatic Docker installation can only take place on Linux."
    echo "Install Docker Desktop for your operating system."
    exit 1
  fi

  curl -fsSL get.docker.com -o get-docker.sh
  sh get-docker.sh
  rm get-docker.sh

  if [[ $EUID -ne 0 ]]; then
    sudo usermod -aG docker "$(whoami)"

    echo "You must log out or restart to apply necessary Docker permissions changes."
    echo "Restart, then continue installing using this script."
    exit 1
  fi

  set +e
}

install-docker-compose() {
  set -e
  local DOCKER_COMPOSE_VERSION
  echo "Installing Docker Compose..."

  CURRENT_OS=$(uname -s)
  if [[ $CURRENT_OS == "Darwin" ]]; then
    echo "On macOS, Docker Compose is bundled with Docker Desktop."
    echo "No separate installation is needed. Make sure Docker Desktop is running."
    set +e
    return 0
  fi

  if [[ $CURRENT_OS != "Linux" ]]; then
    echo "The automatic Docker installation can only take place on Linux."
    echo "Install Docker Desktop for your operating system."
    exit 1
  fi

  DOCKER_COMPOSE_VERSION=$(version-number $(docker compose version --short || echo "0.0.0"))
  if (( $DOCKER_COMPOSE_VERSION >= $(version-number "5.0.0") )); then
    echo "Docker Compose is already installed and newer than version 5.0.0. No update needed."
    set +e
  else
    curl -fsSL -o docker-compose https://github.com/docker/compose/releases/download/v5.0.0/docker-compose-linux-$(uname -m)

    ARCHITECTURE=amd64
    if [ "$(uname -m)" = "aarch64" ] || [ "$(uname -m)" = "arm64" ]; then
      ARCHITECTURE=arm64
    fi
    curl -fsSL -o docker-compose-switch https://github.com/docker/compose-switch/releases/download/v1.0.5/docker-compose-linux-${ARCHITECTURE}

    if [[ $EUID -ne 0 ]]; then
      sudo chmod a+x ./docker-compose
      sudo chmod a+x ./docker-compose-switch

      sudo mv ./docker-compose /usr/libexec/docker/cli-plugins/docker-compose
      sudo mv ./docker-compose-switch /usr/local/bin/docker-compose
    else
      chmod a+x ./docker-compose
      chmod a+x ./docker-compose-switch

      mv ./docker-compose /usr/libexec/docker/cli-plugins/docker-compose
      mv ./docker-compose-switch /usr/local/bin/docker-compose
    fi

    echo "Docker Compose updated!"
    set +e
  fi
}

run-installer() {
  local AZURACAST_RELEASE_BRANCH
  AZURACAST_RELEASE_BRANCH=$(get-release-branch-name)

  if [[ ! -f .env ]]; then
    curl -fsSL "https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/sample.env" -o .env || return $?
  fi
  if [[ ! -f azuracast.env ]]; then
    curl -fsSL "https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/azuracast.sample.env" -o azuracast.env || return $?
  fi
  if [[ ! -f docker-compose.yml ]]; then
    curl -fsSL "https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/docker-compose.sample.yml" -o docker-compose.yml || return $?
  fi

  touch docker-compose.new.yml

  local dc_config_test=$(dc -f docker-compose.new.yml config 2>/dev/null)
  if [ $? -ne 0 ]; then
    if ask "Docker Compose needs to be updated to continue. Update to latest version?" Y; then
      install-docker-compose
    fi
  fi

  curl -fsSL "https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/docker-compose.installer.yml" -o docker-compose.installer.yml || return $?

  local installer_rc=0
  dc -p azuracast_installer -f docker-compose.installer.yml pull || installer_rc=$?
  if [[ "$installer_rc" -ne 0 ]]; then
    rm -f docker-compose.installer.yml
    return "$installer_rc"
  fi
  dc -p azuracast_installer -f docker-compose.installer.yml run --rm installer install "$@" || installer_rc=$?

  rm -f docker-compose.installer.yml
  return "$installer_rc"
}

mcast_get_lang() {
  local raw="${MCAST_LANG:-}"
  if [[ -z "$raw" && -f azuracast.env ]]; then
    raw="$(grep -E '^LANG=' azuracast.env 2>/dev/null | head -n 1 | cut -d= -f2- | tr -d '"'\'' ' || true)"
  fi
  case "$raw" in
    pt_*|PT_*|pt-*) echo "pt" ;;
    es_*|ES_*|es-*) echo "es" ;;
    *) echo "en" ;;
  esac
}

mcast_msg() {
  local key="$1"
  local lang
  lang="$(mcast_get_lang)"
  case "${lang}:${key}" in
    pt:installer_failed) echo "[ERRO] O assistente de configuração inicial falhou. Instalação abortada." ;;
    es:installer_failed) echo "[ERROR] El asistente de configuración inicial falló. Instalación abortada." ;;
    en:installer_failed) echo "[ERROR] Initial setup wizard failed. Installation aborted." ;;
    pt:pull_failed) echo "[ERRO] Falha ao baixar a imagem Docker do MCast. Instalação abortada." ;;
    es:pull_failed) echo "[ERROR] Error al descargar la imagen Docker de MCast. Instalación abortada." ;;
    en:pull_failed) echo "[ERROR] Failed to pull MCast Docker image. Installation aborted." ;;
    pt:setup_failed_1) echo "[ERRO] A inicialização do banco/sistema (azuracast_install) falhou com código ${2:-1}." ;;
    es:setup_failed_1) echo "[ERROR] La inicialización de la base de datos/sistema (azuracast_install) falló con código ${2:-1}." ;;
    en:setup_failed_1) echo "[ERROR] Database/system initialization (azuracast_install) failed with exit code ${2:-1}." ;;
    pt:setup_failed_2) echo "       Os containers não foram iniciados para evitar estado parcial. Verifique o erro acima." ;;
    es:setup_failed_2) echo "       Los contenedores no se iniciaron para evitar un estado parcial. Revisa el error anterior." ;;
    en:setup_failed_2) echo "        Containers were not started to avoid partial state. Check the error above." ;;
    pt:stereo_installing) echo "Instalando biblioteca oficial Stereo Tool (Thimeo) para processamento de áudio (aguarde o download)..." ;;
    es:stereo_installing) echo "Instalando biblioteca oficial Stereo Tool (Thimeo) para procesamiento de audio (espere la descarga)..." ;;
    en:stereo_installing) echo "Installing official Stereo Tool library (Thimeo) for audio processing (please wait for download)..." ;;
    pt:migrate_prompt) echo "Deseja migrar uma estação do AzuraCast existente neste servidor?" ;;
    es:migrate_prompt) echo "¿Desea migrar una emisora de AzuraCast existente en este servidor?" ;;
    en:migrate_prompt) echo "Migrate an existing AzuraCast station on this server?" ;;
    pt:demo_prompt) echo "Criar uma estação de demonstração (MCast Demo)?" ;;
    es:demo_prompt) echo "¿Crear una emisora de demostración (MCast Demo)?" ;;
    en:demo_prompt) echo "Create a demo station (MCast Demo)?" ;;
    pt:demo_waiting) echo "Aguardando o MCast inicializar completamente antes de criar a estação de demonstração..." ;;
    es:demo_waiting) echo "Esperando a que MCast termine de inicializarse antes de crear la emisora de demostración..." ;;
    en:demo_waiting) echo "Waiting for MCast to finish initializing before creating the demo station..." ;;
    pt:demo_creating) echo "Criando estação de demonstração 'MCast Demo' (7 faixas CC BY 4.0, sem vinhetas/TTS)..." ;;
    es:demo_creating) echo "Creando emisora de demostración 'MCast Demo' (7 pistas CC BY 4.0, sin jingles/TTS)..." ;;
    en:demo_creating) echo "Creating 'MCast Demo' station (7 CC BY 4.0 tracks, no jingles/TTS)..." ;;
    pt:demo_verifying_audio) echo "Aguardando verificação de áudio da 'MCast Demo' no Icecast..." ;;
    es:demo_verifying_audio) echo "Esperando verificación de audio de 'MCast Demo' en Icecast..." ;;
    en:demo_verifying_audio) echo "Waiting for 'MCast Demo' audio verification on Icecast..." ;;
    pt:demo_live) echo "Estação 'MCast Demo' no ar com áudio decodificável confirmado no Icecast!" ;;
    es:demo_live) echo "¡Emisora 'MCast Demo' al aire con audio decodificable confirmado en Icecast!" ;;
    en:demo_live) echo "'MCast Demo' station is live with decodable audio confirmed on Icecast!" ;;
    pt:demo_initializing) echo "[AVISO] Estação 'MCast Demo' criada, mas o áudio ainda está inicializando no Icecast. Verifique em ${2:-}" ;;
    es:demo_initializing) echo "[AVISO] Emisora 'MCast Demo' creada, pero el audio aún se está inicializando en Icecast. Verifica en ${2:-}" ;;
    en:demo_initializing) echo "[WARN] 'MCast Demo' station created, but Icecast audio is still initializing. Check at ${2:-}" ;;
    *) echo "$key" ;;
  esac
}

#
# Run the initial installer of Docker and AzuraCast.
# Usage: ./docker.sh install
#
install() {
  check-install-requirements

  # Fetch the optional local AzuraCast migration helper.
  if [[ ! -f migrate-from-azuracast.sh ]]; then
    curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/migrate-from-azuracast.sh -o migrate-from-azuracast.sh || true
    chmod +x migrate-from-azuracast.sh 2>/dev/null || true
  fi

  if [[ $PODMAN_MODE -ne 0 ]]; then
    echo "Podman was detected and will be used instead of Docker..."

    if [[ $(command -v podman-compose) ]]; then
      echo "Podman-compose is installed!"
    else
      echo "Podman mode is active, but podman-compose is not found."
      echo "Install it by following the instructions on this page:"
      echo "https://github.com/containers/podman-compose"
      exit 1
    fi
  else
    if [[ $(command -v docker) && $(docker --version) ]]; then
      echo "Docker is already installed! Continuing..."
    else
      if ask "Docker does not appear to be installed. Install Docker now?" Y; then
        install-docker
      fi
    fi

    if [[ $(docker compose version) ]]; then
      echo "Docker Compose v2 is already installed. Continuing..."
    else
      if [[ $(command -v docker-compose) ]]; then
        echo "Docker Compose is already installed. Continuing..."
      else
        if ask "Docker Compose does not appear to be installed. Install Docker Compose now?" Y; then
          install-docker-compose
        fi
      fi
    fi
  fi

  setup-release

  if ! run-installer "$@"; then
    mcast_msg installer_failed
    exit 1
  fi

  # Installer creates a file at docker-compose.new.yml; copy it to the main spot.
  if [[ -s docker-compose.new.yml ]]; then
    if [[ -f docker-compose.yml ]]; then
      rm docker-compose.yml
    fi

    mv docker-compose.new.yml docker-compose.yml
  fi

  # Avoid global container_name collision with an existing AzuraCast updater container.
  if [[ -f docker-compose.yml ]] && grep -q 'container_name: azuracast_updater' docker-compose.yml; then
    sed -i.bak 's/container_name: azuracast_updater/container_name: mcast_updater/g' docker-compose.yml && rm -f docker-compose.yml.bak
  fi

  # Detect existing AzuraCast container BEFORE running Compose / creating volumes / touching DB.
  HAS_AZURACAST=0
  HAS_AZURACAST_RUNNING=0
  if docker ps -a --format '{{.Names}}' | grep -qx 'azuracast'; then
    HAS_AZURACAST=1
  fi
  if docker ps --format '{{.Names}}' | grep -qx 'azuracast'; then
    HAS_AZURACAST_RUNNING=1
  fi

  if [[ "$HAS_AZURACAST_RUNNING" -eq 1 ]]; then
    echo ""
    echo "[INFO] Active AzuraCast container detected on this server."
    echo "       MCast will be bootstrapped in isolated mode (separate 'mcast_*' Docker volumes and free staging port)"
    echo "       so AzuraCast stays online until you finish migrating."
    if ! ask "Continue installing MCast alongside AzuraCast for migration?" Y; then
      echo "Installation cancelled. AzuraCast was not modified."
      exit 0
    fi
  fi

  # Isolate MCast Compose project name from any AzuraCast installation while preserving
  # any custom non-azuracast COMPOSE_PROJECT_NAME on an existing MCast setup.
  if [[ -f .env ]]; then
    local cur_proj
    cur_proj="$(grep -E '^COMPOSE_PROJECT_NAME=' .env 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '"'\'' ' || true)"
    if [[ -z "$cur_proj" || "$cur_proj" == "azuracast" ]]; then
      .env --file .env set COMPOSE_PROJECT_NAME=mcast
    fi
    if [[ -n "${MCAST_VERSION:-}" ]]; then
      .env --file .env set MCAST_VERSION="$MCAST_VERSION"
    fi
  fi

  # Safety check: when an AzuraCast container exists, verify resolved db_data volume
  # (including any compose override/external/name) does NOT match AzuraCast's /var/lib/mysql volume.
  if [[ "$HAS_AZURACAST" -eq 1 ]]; then
    local az_db_vol mcast_db_vol
    az_db_vol="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/lib/mysql"}}{{.Name}}{{end}}{{end}}' azuracast 2>/dev/null || true)"
    mcast_db_vol="$(dc config --format json 2>/dev/null | python3 -c 'import sys,json; d=json.load(sys.stdin); print((d.get("volumes",{}).get("db_data") or {}).get("name",""))' 2>/dev/null || true)"
    if [[ -n "$az_db_vol" && -n "$mcast_db_vol" && "$az_db_vol" == "$mcast_db_vol" ]]; then
      echo "[ERROR] Refusing to initialize MCast DB: resolved db_data volume ('${mcast_db_vol}') matches active AzuraCast DB volume ('${az_db_vol}')."
      echo "        Check COMPOSE_PROJECT_NAME in .env and any docker-compose.override.yml."
      exit 1
    fi
  fi

  # If this script is running as a non-root user, set the PUID/PGID in the environment vars appropriately.
  if [[ $EUID -ne 0 ]]; then
    .env --file .env set AZURACAST_PUID="$(id -u)"
    .env --file .env set AZURACAST_PGID="$(id -g)"
  fi

  if [[ $PODMAN_MODE -ne 0 ]]; then
    .env --file .env set AZURACAST_PODMAN_MODE=true
  fi

  if ! dc pull; then
    mcast_msg pull_failed
    exit 1
  fi

  local setup_rc=0
  dc run --rm web -- azuracast_install "$@" || setup_rc=$?
  if [[ "$setup_rc" -ne 0 ]]; then
    mcast_msg setup_failed_1 "$setup_rc"
    mcast_msg setup_failed_2
    exit "$setup_rc"
  fi

  # If a running AzuraCast container is present, avoid its 80/443/8000 ports by
  # starting MCast on a generated staging compose with free web ports.
  STAGING_COMPOSE=""
  MCAST_HTTP=80
  mkdir -p ./migrations
  if [[ -f docker-compose.yml ]] && ! grep -q '/var/azuracast/migrations' docker-compose.yml; then
    python3 - <<'PY'
src = open('docker-compose.yml', encoding='utf-8').read().splitlines()
out, in_web, added = [], False, False
for line in src:
    if line.strip() == 'web:' and line.startswith('  '):
        in_web = True
    out.append(line)
    if in_web and not added and line.strip() == 'volumes:':
        out.append('      - ./migrations:/var/azuracast/migrations')
        added = True
open('docker-compose.yml', 'w', encoding='utf-8').write('\n'.join(out) + '\n')
PY
  fi

  if [[ "$HAS_AZURACAST_RUNNING" -eq 1 ]]; then
    MCAST_HTTP=$(python3 - <<'PY'
base = 8880
used = set()
try:
    import subprocess
    out = subprocess.check_output(['ss','-ltnH'], text=True)
    for line in out.splitlines():
        parts = line.split()
        if len(parts) >= 4:
            used.add(int(parts[3].rsplit(':',1)[-1]))
except Exception:
    pass
p = None
for cand in range(base, 8999, 2):
    if cand not in used and (cand + 1) not in used:
        p = cand
        break
if p is None:
    raise SystemExit("Nenhuma porta livre encontrada entre 8880 e 8999.")
print(p)
PY
)
    MCAST_HTTPS=$((MCAST_HTTP + 1))
    MCAST_STREAM=$(python3 - <<'PY'
used = set()
try:
    import subprocess
    out = subprocess.check_output(['ss','-ltnH'], text=True)
    for line in out.splitlines():
        parts = line.split()
        if len(parts) >= 4:
            used.add(int(parts[3].rsplit(':',1)[-1]))
except Exception:
    pass
p = None
for cand in range(9000, 9100):
    if cand not in used:
        p = cand
        break
if p is None:
    raise SystemExit("Nenhuma porta de streaming livre encontrada entre 9000 e 9099.")
print(p)
PY
)
    STAGING_COMPOSE="docker-compose.staging.yml"
    python3 - "$STAGING_COMPOSE" "$MCAST_HTTP" "$MCAST_HTTPS" "$MCAST_STREAM" <<'PY'
import sys
out_path, http, https, stream_port = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4]
src = open('docker-compose.yml', encoding='utf-8').read().splitlines()
out, in_web, in_ports = [], False, False
web_indent = None
ports_indent = ""
for line in src:
    stripped = line.strip()
    indent = len(line) - len(line.lstrip(' '))
    if stripped == 'web:' and indent > 0:
        in_web = True
        web_indent = indent
    elif in_web and stripped and not stripped.startswith('#') and indent <= (web_indent or 0):
        in_web = False
        in_ports = False

    if in_ports:
        if stripped == '' or stripped.startswith('#') or indent > len(ports_indent):
            continue
        in_ports = False

    if in_web and stripped == 'ports:':
        ports_indent = line[:indent]
        item_indent = ports_indent + '    '
        out.append(f"{ports_indent}ports:")
        out.append(f"{item_indent}- '{http}:80'")
        out.append(f"{item_indent}- '{https}:443'")
        out.append(f"{item_indent}- '{stream_port}:8000'")
        in_ports = True
        continue

    out.append(line)
open(out_path, 'w', encoding='utf-8').write('\n'.join(out) + '\n')
PY
    if ! dc -f "$STAGING_COMPOSE" config -q; then
      echo "[ERROR] Generated ${STAGING_COMPOSE} failed 'docker compose config' validation. Aborting before starting containers."
      exit 1
    fi
    echo "MCast running in staging mode: Web HTTP=${MCAST_HTTP}, HTTPS=${MCAST_HTTPS}, Stream=${MCAST_STREAM} (->8000)."
    echo "After validating the migration, run './docker.sh cutover' to take over the official ports (80/443/8000)."
    local up_rc=0
    dc -f "$STAGING_COMPOSE" up -d || up_rc=$?
    if [[ "$up_rc" -ne 0 ]]; then
      echo "[ERROR] Failed to start MCast in staging mode (exit code ${up_rc}). Aborting before Stereo Tool/migration."
      exit "$up_rc"
    fi
    printf '{"staging":true,"http_port":%s,"stream_port":%s,"created_at":"%s"}\n' "${MCAST_HTTP}" "${MCAST_STREAM}" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > ./migrations/.staging_mode.json 2>/dev/null || true
    rm -f ./migrations/.cutover_completed.json 2>/dev/null || true
  else
    local up_rc=0
    dc up -d || up_rc=$?
    if [[ "$up_rc" -ne 0 ]]; then
      echo "[ERROR] Failed to start MCast containers (exit code ${up_rc}). Aborting before Stereo Tool/migration."
      exit "$up_rc"
    fi
  fi

  # Ensure the migration wizard has a local token, writable migrations dir, and pass the actual MCast URL.
  docker exec mcast sh -c "mkdir -p /var/azuracast/migrations && chown -R azuracast:azuracast /var/azuracast/migrations && chmod 775 /var/azuracast/migrations" 2>/dev/null || true
  if ! docker exec mcast test -f /var/azuracast/migration_token 2>/dev/null; then
    TOKEN_GENERATED=$(openssl rand -hex 24 2>/dev/null || date +%s%N)
    docker exec mcast sh -c "printf '%s\n' '$TOKEN_GENERATED' > /var/azuracast/migration_token; chown azuracast:azuracast /var/azuracast/migration_token; chmod 600 /var/azuracast/migration_token" 2>/dev/null || true
  fi
  mcast_msg stereo_installing
  local cli_ready=0
  for _ in $(seq 1 30); do
    if docker exec -u azuracast mcast azuracast_cli list >/dev/null 2>&1; then
      cli_ready=1
      break
    fi
    sleep 2
  done
  if [[ "$cli_ready" -eq 1 ]]; then
    local st_rc=0
    docker exec -u azuracast mcast azuracast_cli mcast:setup:stereo-tool || st_rc=$?
    if [[ "$st_rc" -ne 0 ]]; then
      echo "[WARN] Stereo Tool setup exited with code ${st_rc} (see diagnostic above). Continuing installation..."
    fi
  else
    echo "[WARN] MCast CLI was not ready in time for Stereo Tool setup. You can run 'docker exec -u azuracast mcast azuracast_cli mcast:setup:stereo-tool' later."
  fi
  .env --file .env get AZURACAST_HTTP_PORT >/dev/null 2>&1 || true
  local PUBLIC_HOST="${MCAST_PUBLIC_HOST:-}"
  if [[ -z "$PUBLIC_HOST" && "$HAS_AZURACAST_RUNNING" -eq 1 ]]; then
    # Preserve valid public hostname configured on the AzuraCast origin (never reverse DNS).
    local origin_base_url origin_host
    origin_base_url="$(docker exec -u azuracast azuracast php -r 'require "/var/azuracast/www/vendor/autoload.php"; $app = App\AppFactory::createApp(); $s = $app->getContainer()->get(App\Entity\Repository\SettingsRepository::class)->readSettings(); echo (string)($s->base_url ?? "");' 2>/dev/null || true)"
    origin_host="$(python3 - "$origin_base_url" <<'PY'
import ipaddress, sys, urllib.parse
raw = (sys.argv[1] or "").strip()
if not raw:
    sys.exit(0)
if "://" not in raw:
    raw = "http://" + raw
p = urllib.parse.urlparse(raw)
h = (p.hostname or "").strip().lower()
if not h or h in ("localhost", "127.0.0.1", "::1"):
    sys.exit(0)
try:
    ip = ipaddress.ip_address(h)
    if ip.is_private or ip.is_loopback or ip.is_link_local:
        sys.exit(0)
except ValueError:
    if "." not in h:
        sys.exit(0)
print(h)
PY
)"
    if [[ -n "$origin_host" ]]; then
      PUBLIC_HOST="$origin_host"
    fi
  fi
  if [[ -z "$PUBLIC_HOST" ]]; then
    local detected_ip
    detected_ip="$(curl -fsS --max-time 3 https://api.ipify.org 2>/dev/null || hostname -I 2>/dev/null | awk '{print $1}' || echo '127.0.0.1')"
    if [[ -t 0 ]]; then
      local entered_host=""
      read -r -p "Public domain or IP for MCast URLs [${detected_ip}]: " entered_host || true
      entered_host="$(python3 - "$entered_host" <<'PY'
import sys, urllib.parse
raw = (sys.argv[1] or "").strip()
if not raw:
    sys.exit(0)
if "://" in raw:
    print((urllib.parse.urlparse(raw).hostname or "").strip())
else:
    print(raw.strip("/").strip("[]"))
PY
)"
      PUBLIC_HOST="${entered_host:-$detected_ip}"
    else
      PUBLIC_HOST="$detected_ip"
    fi
  fi
  # Format host safely for URLs (bracket IPv6 literals).
  local URL_HOST="$PUBLIC_HOST"
  if [[ "$URL_HOST" == *:* && "$URL_HOST" != \[*\] ]]; then
    URL_HOST="[${URL_HOST}]"
  fi
  if [[ -n "${STAGING_COMPOSE:-}" ]]; then
    export MCAST_URL="http://127.0.0.1:${MCAST_HTTP}"
    local PUBLIC_URL="http://${URL_HOST}:${MCAST_HTTP}"
  else
    local WEB_PORT="${REPLY:-80}"
    export MCAST_URL="http://127.0.0.1:${WEB_PORT}"
    if [[ "$WEB_PORT" == "80" ]]; then
      local PUBLIC_URL="http://${URL_HOST}"
    else
      local PUBLIC_URL="http://${URL_HOST}:${WEB_PORT}"
    fi
  fi

  local did_migrate=0
  if [[ "$HAS_AZURACAST_RUNNING" -eq 1 && -x ./migrate-from-azuracast.sh ]]; then
    if [[ -t 0 ]]; then
      if ask "$(mcast_msg migrate_prompt)" Y; then
        did_migrate=1
        local mig_rc=0
        ./migrate-from-azuracast.sh || mig_rc=$?
        if [[ "$mig_rc" -ne 0 ]]; then
          echo ""
          echo "[ERROR] AzuraCast migration failed with exit code ${mig_rc}."
          echo "        MCast staging is running at ${PUBLIC_URL}/, but migration did NOT complete."
          echo "        AzuraCast origin was NOT stopped. Re-run './docker.sh migrate-azuracast' to retry."
          exit "$mig_rc"
        fi
      fi
    else
      echo "[INFO] Non-interactive session detected; skipping automatic migration prompt. Run './docker.sh migrate-azuracast' interactively when ready."
    fi
  elif [[ "$HAS_AZURACAST" -eq 1 && "$HAS_AZURACAST_RUNNING" -eq 0 ]]; then
    echo "AzuraCast detected (stopped). MCast is already using the default ports; do NOT start AzuraCast to avoid port conflicts."
    echo "To migrate data from a stopped AzuraCast instance, use the web wizard (/migrate) with a .zip backup or run './docker.sh migrate-azuracast' from another server."
  fi

  # Fresh install without migration only: offer "Create a demo station" (default Y, skippable).
  if [[ "$did_migrate" -eq 0 && "$HAS_AZURACAST" -eq 0 ]]; then
    local create_demo=0
    if [[ "${MCAST_CREATE_DEMO:-}" == "0" ]]; then
      create_demo=0
    elif [[ "${MCAST_CREATE_DEMO:-}" == "1" ]] || ask "$(mcast_msg demo_prompt)" Y; then
      create_demo=1
    fi
    if [[ "$create_demo" -eq 1 ]]; then
      mcast_msg demo_waiting
      local api_ready=0
      for _ in $(seq 1 45); do
        if docker exec mcast curl -fsS --max-time 2 http://127.0.0.1/api/status >/dev/null 2>&1 \
          && docker exec -u azuracast mcast azuracast_cli list >/dev/null 2>&1; then
          api_ready=1
          break
        fi
        sleep 2
      done
      if [[ "$api_ready" -ne 1 ]]; then
        echo "[WARN] MCast is still initializing; try running 'docker exec -u azuracast mcast azuracast_cli mcast:setup:demo-station --if-empty' shortly."
      else
        mcast_msg demo_creating
        local demo_rc=0
        docker exec -e "MCAST_LOCALE=${MCAST_INSTALL_LANG:-${LANG:-en_US.UTF-8}}" -u azuracast mcast azuracast_cli mcast:setup:demo-station --if-empty || demo_rc=$?
        if [[ "$demo_rc" -ne 0 ]]; then
          echo "[ERROR] Demo station setup (mcast:setup:demo-station) failed with exit code ${demo_rc}."
          exit "$demo_rc"
        fi
        mcast_msg demo_verifying_audio
        local audio_ok=0
        for _ in $(seq 1 15); do
          if docker exec mcast bash -lc '
            grep -q "Prepared \"/var/azuracast/stations/mcast_demo/media/" /var/azuracast/stations/mcast_demo/config/liquidsoap.log 2>/dev/null || exit 1
            rm -f /tmp/mcast_demo_probe.mp3
            code=$(curl -sS --max-time 4 -o /tmp/mcast_demo_probe.mp3 -w "%{http_code}" http://127.0.0.1:8000/radio.mp3); curl_rc=$?
            bytes=$(stat -c %s /tmp/mcast_demo_probe.mp3 2>/dev/null || echo 0)
            if [[ "$code" != "200" || "$bytes" -lt 8192 || ( "$curl_rc" -ne 0 && "$curl_rc" -ne 28 ) ]]; then
              rm -f /tmp/mcast_demo_probe.mp3
              exit 1
            fi
            vol=$(ffmpeg -v info -i /tmp/mcast_demo_probe.mp3 -af volumedetect -f null /dev/null 2>&1); ff_rc=$?
            rm -f /tmp/mcast_demo_probe.mp3
            if [[ "$ff_rc" -ne 0 ]]; then
              exit 1
            fi
            echo "$vol" | awk "/mean_volume:/ { if (\$5 > -60.0) found=1 } END { exit (found ? 0 : 1) }"
          ' >/dev/null 2>&1; then
            audio_ok=1
            break
          fi
          sleep 2
        done
        if [[ "$audio_ok" -eq 1 ]]; then
          mcast_msg demo_live
          echo "  Panel: ${PUBLIC_URL}/"
          echo "  Public listener page: ${PUBLIC_URL}/public/mcast_demo"
          echo "  Stream (web proxy): ${PUBLIC_URL}/listen/mcast_demo/radio.mp3"
          echo "  Direct stream (Icecast): http://${URL_HOST}:${MCAST_STREAM:-8000}/radio.mp3"
        else
          mcast_msg demo_initializing "${PUBLIC_URL}/"
        fi
      fi
    fi
  fi
  if [[ -n "${STAGING_COMPOSE:-}" ]]; then
    echo ""
    echo "MCast staging is ready. Visit ${PUBLIC_URL}/"
  fi
  exit 0
}

install-dev() {
  if [[ $(command -v docker) && $(docker --version) ]]; then
    echo "Docker is already installed! Continuing..."
  else
    if ask "Docker does not appear to be installed. Install Docker now?" Y; then
      install-docker
    fi
  fi

  if [[ $(docker compose version) ]]; then
    echo "Docker Compose v2 is already installed. Continuing..."
  else
    if [[ $(command -v docker-compose) ]]; then
      echo "Docker Compose is already installed. Continuing..."
    else
      if ask "Docker Compose does not appear to be installed. Install Docker Compose now?" Y; then
        install-docker-compose
      fi
    fi
  fi

  if [[ ! -f docker-compose.yml ]]; then
    cp docker-compose.sample.yml docker-compose.yml
  fi
  if [[ ! -f docker-compose.override.yml ]]; then
    cp docker-compose.dev.yml docker-compose.override.yml
  fi
  if [[ ! -f .env ]]; then
    cp dev.env .env
  fi
  if [[ ! -f azuracast.env ]]; then
    cp azuracast.dev.env azuracast.env

    echo "Customize azuracast.env file now before continuing. Re-run this command to continue installation."
    exit
  fi

  # If this script is running as a non-root user, set the PUID/PGID in the environment vars appropriately.
  if [[ $EUID -ne 0 ]]; then
    .env --file .env set AZURACAST_PUID="$(id -u)"
    .env --file .env set AZURACAST_PGID="$(id -g)"
  fi

  if [[ $PODMAN_MODE -ne 0 ]]; then
    .env --file .env set AZURACAST_PODMAN_MODE=true
  fi

  dc build
  dc run --rm web -- azuracast_dev_install "$@"
  dc up -d
  exit
}

#
# Update the Docker images and codebase.
# Usage: ./docker.sh update
#
update() {
  echo "[NOTICE] Before you continue, please make sure you have a recent snapshot of your system and or backed it up."
  if ask "Are you ready to continue with the update?" Y; then

    # Check for a new Docker Utility Script.
    local AZURACAST_RELEASE_BRANCH
    AZURACAST_RELEASE_BRANCH=$(get-release-branch-name)

    curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/docker.sh -o docker.new.sh

    local UTILITY_FILES_MATCH
    UTILITY_FILES_MATCH="$(
      cmp --silent docker.sh docker.new.sh
      echo $?
    )"

    local UPDATE_UTILITY=0
    if [[ ${UTILITY_FILES_MATCH} -ne 0 ]]; then
      if ask "The Docker Utility Script has changed since your version. Update to latest version?" Y; then
        UPDATE_UTILITY=1
      fi
    fi

    if [[ ${UPDATE_UTILITY} -ne 0 ]]; then
      mv docker.new.sh docker.sh
      chmod a+x docker.sh

      echo "A new Docker Utility Script has been downloaded."
      echo "Please re-run the update process to continue."
      exit
    else
      rm docker.new.sh
    fi

    # Check Docker version.
    if [[ $PODMAN_MODE -eq 0 ]]; then
      DOCKER_VERSION=$(docker version -f "{{.Server.Version}}")
      DOCKER_VERSION_MAJOR=$(echo "$DOCKER_VERSION"| cut -d'.' -f 1)

      if [ "${DOCKER_VERSION_MAJOR}" -ge 20 ]; then
        echo "Docker server (version ${DOCKER_VERSION}) meets minimum version requirements."
      else
        if ask "Docker is out of date on this server. Attempt automatic upgrade?" Y; then
          install-docker
          install-docker-compose
        fi
      fi
    fi

    run-installer --update "$@"

    # Check for updated Docker Compose config.
    local COMPOSE_FILES_MATCH

    if [[ ! -s docker-compose.new.yml ]]; then
      curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/$AZURACAST_RELEASE_BRANCH/docker-compose.sample.yml -o docker-compose.new.yml
    fi

    COMPOSE_FILES_MATCH="$(
      cmp --silent docker-compose.yml docker-compose.new.yml
      echo $?
    )"

    if [[ ${COMPOSE_FILES_MATCH} -ne 0 ]]; then
      dc -f docker-compose.new.yml pull
      dc down --timeout 60

      cp docker-compose.yml docker-compose.backup.yml
      mv docker-compose.new.yml docker-compose.yml
    else
      rm docker-compose.new.yml

      dc pull
      dc down --timeout 60
    fi

    dc run --rm web -- azuracast_update "$@"
    dc up -d

    if ask "Clean up all stopped Docker containers and images to save space?" Y; then
      d system prune -f
    fi

    echo "Update complete!"
  fi
  exit
}

#
# Update this Docker utility script.
# Usage: ./docker.sh update-self
#
update-self() {
  local AZURACAST_RELEASE_BRANCH
  AZURACAST_RELEASE_BRANCH=$(get-release-branch-name)

  if ! curl -H 'Cache-Control: no-cache, no-store' -fsSL \
    "https://raw.githubusercontent.com/rmacari/MCast/${AZURACAST_RELEASE_BRANCH}/docker.sh?$(date +%s)" \
    -o docker.sh.tmp; then
    rm -f docker.sh.tmp
    echo "[ERROR] Failed to download updated docker.sh from branch '${AZURACAST_RELEASE_BRANCH}'." >&2
    exit 1
  fi
  chmod a+x docker.sh.tmp
  mv -f docker.sh.tmp docker.sh

  echo "New Docker utility script downloaded."
  echo "You can now re-run any previous command with the updated utility script."
  exit 0
}

#
# Run a CLI command inside the Docker container.
# Usage: ./docker.sh cli [command]
#
cli() {
  dc exec --user="azuracast" web azuracast_cli "$@"
  exit
}

#
# Enter the bash terminal of the running web container.
# Usage: ./docker.sh bash
#
bash() {
  dc exec --user="azuracast" web bash
  exit
}

#
# Enter the MariaDB database management terminal with the correct credentials.
#
db() {
  dc exec web azuracast_db
  exit
}

#
# Back up the Docker volumes to a .tar.gz file.
# Usage:
# ./docker.sh backup [/custom/backup/dir/custombackupname.zip]
#
backup() {
  local BACKUP_PATH BACKUP_DIR BACKUP_FILENAME BACKUP_EXT
  BACKUP_PATH=$(readlink -f ${1:-"./backup.tar.gz"})
  BACKUP_DIR=$(dirname -- "$BACKUP_PATH")
  BACKUP_FILENAME=$(basename -- "$BACKUP_PATH")
  BACKUP_EXT="${BACKUP_FILENAME##*.}"
  shift

  # Prepare permissions
  if [[ $EUID -ne 0 ]]; then
    .env --file .env set AZURACAST_PUID="$(id -u)"
    .env --file .env set AZURACAST_PGID="$(id -g)"
  fi

  dc exec --user="azuracast" web azuracast_cli azuracast:backup "/var/azuracast/backups/${BACKUP_FILENAME}" "$@"

  # Move from Docker volume to local filesystem
  d run --rm -v "azuracast_backups:/backup_src" \
    -v "$BACKUP_DIR:/backup_dest" \
    busybox mv "/backup_src/${BACKUP_FILENAME}" "/backup_dest/${BACKUP_FILENAME}"

  echo "Backup completed."
  exit
}

#
# Restore an AzuraCast backup into Docker.
# Usage:
# ./docker.sh restore [/custom/backup/dir/custombackupname.zip]
#
restore() {
  if [[ ! -f .env ]] || [[ ! -f azuracast.env ]]; then
    echo "MCast hasn't been installed yet on this server."
    echo "You should run './docker.sh install' first before restoring."
    exit 1
  fi

  if ask "Restoring will remove any existing MCast installation data, replacing it with your backup. Continue?" Y; then
    if [[ $1 != "" ]]; then
      local BACKUP_PATH BACKUP_DIR BACKUP_FILENAME BACKUP_EXT
      BACKUP_PATH=$(readlink -f ${1:-"./backup.tar.gz"})
      BACKUP_DIR=$(dirname -- "$BACKUP_PATH")
      BACKUP_FILENAME=$(basename -- "$BACKUP_PATH")
      BACKUP_EXT="${BACKUP_FILENAME##*.}"
      shift

      if [[ ! -f ${BACKUP_PATH} ]]; then
        echo "File '${BACKUP_PATH}' does not exist. Nothing to restore."
        exit 1
      fi

      dc down

      # Remove most AzuraCast volumes but preserve some essential ones.
      d volume rm -f $(d volume ls | grep 'azuracast' | grep -v 'station\|install' | awk 'NR>1 {print $2}')
      d volume create azuracast_backups

      # Move from local filesystem to Docker volume
      d run --rm -v "$BACKUP_DIR:/backup_src" \
        -v "azuracast_backups:/backup_dest" \
        busybox mv "/backup_src/${BACKUP_FILENAME}" "/backup_dest/${BACKUP_FILENAME}"

      # Prepare permissions
      if [[ $EUID -ne 0 ]]; then
        .env --file .env set AZURACAST_PUID="$(id -u)"
        .env --file .env set AZURACAST_PGID="$(id -g)"
      fi

      dc run --rm web -- azuracast_restore "/var/azuracast/backups/${BACKUP_FILENAME}" "$@"

      # Move file back from volume to local filesystem
      d run --rm -v "azuracast_backups:/backup_src" \
        -v "$BACKUP_DIR:/backup_dest" \
        busybox mv "/backup_src/${BACKUP_FILENAME}" "/backup_dest/${BACKUP_FILENAME}"

      dc down --timeout 30
      dc up -d
    else
      dc down

      # Remove most AzuraCast volumes but preserve some essential ones.
      d volume rm -f $(d volume ls | grep 'azuracast' | grep -v 'station\|backups\|install' | awk 'NR>1 {print $2}')

      dc run --rm web -- azuracast_restore "$@"

      dc down --timeout 30
      dc up -d
    fi
  fi
  exit
}

#
# Restore the Docker volumes from a legacy backup format .tar.gz file.
# Usage:
# ./docker.sh restore [/custom/backup/dir/custombackupname.tar.gz]
#
restore-legacy() {
  local APP_BASE_DIR BACKUP_PATH BACKUP_DIR BACKUP_FILENAME

  APP_BASE_DIR=$(pwd)

  BACKUP_PATH=${1:-"./backup.tar.gz"}
  BACKUP_DIR=$(cd "$(dirname "$BACKUP_PATH")" && pwd)
  BACKUP_FILENAME=$(basename "$BACKUP_PATH")

  cd "$APP_BASE_DIR" || exit

  if [ -f "$BACKUP_PATH" ]; then
    dc down --timeout 30

    d volume rm azuracast_db_data azuracast_station_data
    d volume create azuracast_db_data
    d volume create azuracast_station_data

    d run --rm -v "$BACKUP_DIR:/backup" \
      -v azuracast_db_data:/azuracast/db \
      -v azuracast_station_data:/azuracast/stations \
      busybox tar zxvf "/backup/$BACKUP_FILENAME"

    dc up -d
  else
    echo "File $BACKUP_PATH does not exist in this directory. Nothing to restore."
    exit 1
  fi

  exit
}

#
# Stop all Docker containers and remove related volumes.
# Usage: ./docker.sh uninstall
#
uninstall() {
  if ask "This operation is destructive and will wipe your existing Docker containers. Continue?" N; then

    dc down -v
    dc rm -f
    d volume prune -f

    echo "All MCast Docker containers and volumes were removed."
    echo "To remove *all* Docker containers and volumes, run:"
    echo "  docker stop \$(docker ps -a -q)"
    echo "  docker rm \$(docker ps -a -q)"
    echo "  docker volume prune -f"
    echo ""
  fi

  exit
}

#
# Roll back to a specific stable release version.
#
rollback() {
  local AZURACAST_ROLLBACK_VERSION
  AZURACAST_ROLLBACK_VERSION="$1"

  if [[ -z "$AZURACAST_ROLLBACK_VERSION" ]]; then
    echo "No version specified. Specify a version, like 0.19.0."
    exit 1
  fi

  echo "[NOTICE] Before you continue, please make sure you have a recent snapshot of your system and or backed it up."
  if ask "Are you ready to continue with the rollback?" Y; then
    if ! dc exec --user="azuracast" web azuracast_cli azuracast:setup:rollback "${AZURACAST_ROLLBACK_VERSION}"; then
      echo "The database rollback failed. MCast has not been switched to version '${AZURACAST_ROLLBACK_VERSION}'."
      exit 1
    fi

    dc down --timeout 60

    .env --file .env set AZURACAST_VERSION=${AZURACAST_ROLLBACK_VERSION}

    dc pull
    dc run --rm web -- azuracast_update
    dc up -d

    if ask "Clean up all stopped Docker containers and images to save space?" Y; then
      d system prune -f
    fi

    echo "Rollback complete. Your installation has been returned to stable version '${AZURACAST_ROLLBACK_VERSION}'."
    echo "To return to the regular update channels, run:"
    echo "  ./docker.sh setup-release"
    echo " "
  fi
  exit
}

#
# LetsEncrypt: Now managed via the Web UI.
#
setup-letsencrypt() {
  echo "LetsEncrypt is now managed from within the web interface."
  echo "You can manage it via the 'Administration' panel, then 'System Settings'."
  echo "Under 'Services' you will find the LetsEncrypt settings."
}

letsencrypt-create() {
  setup-letsencrypt
  exit
}

#
# Utility script to facilitate switching ports.
# Usage: ./docker.sh change-ports
#
change-ports() {
  setup-ports

  dc down --timeout 60
  dc up -d
}

#
# Helper scripts for basic Docker Compose functions
#
up() {
  echo "Starting up MCast services..."
  dc up -d
}

down() {
  echo "Shutting down MCast services..."
  dc down --timeout 60
}

restart() {
  down
  up
}

#
# Migrate AzuraCast station(s) into this MCast installation (local host, remote SSH server, or Web Wizard).
# Usage: ./docker.sh migrate-azuracast
#
migrate-azuracast() {
  if [[ ! -x ./migrate-from-azuracast.sh ]]; then
    curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/migrate-from-azuracast.sh -o migrate-from-azuracast.sh
    chmod +x migrate-from-azuracast.sh
  fi

  # Ensure isolated MCast destination container exists and is running before migrating.
  if ! docker ps --format '{{.Names}}' | grep -qx 'mcast'; then
    echo ""
    echo "[WARN] Target MCast container ('mcast') is not running on this server."
    if docker ps -a --format '{{.Names}}' | grep -qx 'mcast'; then
      if ask "Start the existing 'mcast' container now?" Y; then
        docker start mcast || { echo "[ERROR] Failed to start 'mcast' container."; exit 1; }
      else
        echo "Aborted. Start MCast first ('./docker.sh up') and re-run './docker.sh migrate-azuracast'."
        exit 1
      fi
    else
      echo "       MCast must be installed first (in isolated mode alongside AzuraCast)."
      if ask "Run './docker.sh install' now to bootstrap an isolated MCast target before migrating?" Y; then
        install
        return
      else
        echo "Aborted. Run './docker.sh install' first to bootstrap MCast, then run './docker.sh migrate-azuracast'."
        exit 1
      fi
    fi
  fi

  if [[ -n "${REMOTE_HOST:-}" || "$#" -gt 0 ]]; then
    ./migrate-from-azuracast.sh "$@"
    return
  fi

  local mig_lang
  mig_lang="$(cutover_lang)"
  if [[ -f docker-compose.staging.yml && -f ./migrations/.migration_completed.json ]]; then
    echo ""
    case "$mig_lang" in
      pt)
        echo "[INFO] Uma migração já foi concluída neste ambiente de staging."
        echo "       Valide o painel e o áudio no staging e depois execute: ./docker.sh cutover"
        if ! ask "Deseja realmente abrir o menu de migração novamente?" N; then
          return 0
        fi
        ;;
      es)
        echo "[INFO] Ya se completó una migración en este entorno de staging."
        echo "       Valida el panel y el audio en staging y luego ejecuta: ./docker.sh cutover"
        if ! ask "¿Realmente deseas abrir el menú de migración nuevamente?" N; then
          return 0
        fi
        ;;
      *)
        echo "[INFO] A migration has already completed in this staging environment."
        echo "       Validate the panel and audio in staging, then run: ./docker.sh cutover"
        if ! ask "Do you really want to open the migration menu again?" N; then
          return 0
        fi
        ;;
    esac
  fi

  echo ""
  case "$mig_lang" in
    pt)
      echo "=== Migração AzuraCast -> MCast ==="
      if docker inspect azuracast >/dev/null 2>&1; then
        echo "1) Migrar do AzuraCast LOCAL (detectado neste servidor)"
      else
        echo "1) Migrar do AzuraCast LOCAL (mesmo servidor)"
      fi
      echo "2) Migrar de OUTRO servidor AzuraCast (remoto via SSH + rsync)"
      echo "3) Migrar pelo navegador (Wizard Web /migrate com backup .zip)"
      read -r -p "Escolha uma opção [1-3]: " MIG_CHOICE
      ;;
    es)
      echo "=== Migración AzuraCast -> MCast ==="
      if docker inspect azuracast >/dev/null 2>&1; then
        echo "1) Migrar desde AzuraCast LOCAL (detectado en este servidor)"
      else
        echo "1) Migrar desde AzuraCast LOCAL (mismo servidor)"
      fi
      echo "2) Migrar desde OTRO servidor AzuraCast (remoto vía SSH + rsync)"
      echo "3) Migrar por navegador (Asistente Web /migrate con respaldo .zip)"
      read -r -p "Elige una opción [1-3]: " MIG_CHOICE
      ;;
    *)
      echo "=== AzuraCast -> MCast Migration ==="
      if docker inspect azuracast >/dev/null 2>&1; then
        echo "1) Migrate from LOCAL AzuraCast (detected on this server)"
      else
        echo "1) Migrate from LOCAL AzuraCast (same server)"
      fi
      echo "2) Migrate from ANOTHER AzuraCast server (remote via SSH + rsync)"
      echo "3) Migrate via browser (Web Wizard /migrate with .zip backup)"
      read -r -p "Choose an option [1-3]: " MIG_CHOICE
      ;;
  esac

  case "$MIG_CHOICE" in
    1)
      ./migrate-from-azuracast.sh
      ;;
    2)
      read -r -p "Host SSH do servidor AzuraCast antigo (ex.: ubuntu@1.2.3.4): " R_HOST
      read -r -p "Caminho da chave SSH (deixe vazio para padrão/senha): " R_KEY
      read -r -p "O usuário remoto precisa de sudo para docker? [s/N]: " R_SUDO_ANS
      local r_sudo=0
      [[ "$R_SUDO_ANS" =~ ^[sSyY]$ ]] && r_sudo=1
      REMOTE_HOST="$R_HOST" SSH_KEY="$R_KEY" REMOTE_SUDO="$r_sudo" ./migrate-from-azuracast.sh
      ;;
    3)
      local tok http_port wizard_url
      tok=$(docker exec mcast cat /var/azuracast/migration_token 2>/dev/null || true)
      http_port=""
      if [[ -f docker-compose.staging.yml ]]; then
        http_port=$(sed -nE 's/^[[:space:]]*-[[:space:]]*"?([0-9]+):80"?[[:space:]]*$/\1/p' docker-compose.staging.yml | head -1)
      fi
      if [[ -z "$http_port" && -f .env ]]; then
        http_port=$(sed -nE 's/^AZURACAST_HTTP_PORT=([0-9]+).*$/\1/p' .env | head -1)
      fi
      http_port="${http_port:-80}"
      if [[ "$http_port" == "80" ]]; then
        wizard_url="http://<IP-DESTE-SERVIDOR>/migrate"
      else
        wizard_url="http://<IP-DESTE-SERVIDOR>:${http_port}/migrate"
      fi
      echo ""
      echo "Abra no navegador (não coloque o token na URL):"
      echo "  ${wizard_url}"
      echo ""
      echo "No formulário de acesso, informe o token de migração:"
      echo "  ${tok:-<TOKEN>}"
      echo ""
      ;;
    *)
      echo "Migração cancelada."
      ;;
  esac
}

#
# Cutover from staging compose (alternate ports) to official ports (80/443/8000).
# Usage: ./docker.sh cutover
#
cutover_verify_mcast_healthy() {
  local expected_host_port="$1"
  local expected_mig_dir="${2:-}"
  local expected_container_port="${3:-$expected_host_port}"
  if ! docker inspect -f '{{.State.Running}}' mcast 2>/dev/null | grep -q true; then
    return 1
  fi
  if [[ -n "$expected_mig_dir" ]]; then
    local actual_src
    actual_src="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/azuracast/migrations"}}{{.Source}}{{end}}{{end}}' mcast 2>/dev/null || true)"
    if [[ -n "$actual_src" && -d "$actual_src" ]]; then
      actual_src="$(cd "$actual_src" && pwd -P)"
    fi
    if [[ -z "$actual_src" || "$actual_src" != "$expected_mig_dir" ]]; then
      return 1
    fi
  fi
  # Verifica o mapeamento real container_port/tcp -> host_port sem presumir 80/tcp.
  if ! docker port mcast "${expected_container_port}/tcp" 2>/dev/null | grep -Eq "(^|:)${expected_host_port}$"; then
    return 1
  fi
  if ! curl -fsS --max-time 3 "http://127.0.0.1:${expected_host_port}/api/status" >/dev/null 2>&1; then
    return 1
  fi
  return 0
}

cutover_detect_azuracast_http_port() {
  local port=""
  port="$(docker port azuracast 80/tcp 2>/dev/null | sed -nE 's/^.*:([0-9]+)$/\1/p' | head -n1)"
  if [[ -z "$port" ]]; then
    # Fallback: primeira porta TCP publicada que não seja 443/8443/2022/8000+
    port="$(docker port azuracast 2>/dev/null | awk -F'->' '$1 ~ /\/tcp/ && $1 !~ /^(443|8443|2022|8000)\// {print $2}' | sed -nE 's/^.*:([0-9]+)$/\1/p' | head -n1)"
  fi
  echo "${port:-80}"
}

cutover_verify_azuracast_healthy() {
  local expected_port="$1"
  if ! docker inspect -f '{{.State.Running}}' azuracast 2>/dev/null | grep -q true; then
    return 1
  fi
  if ! curl -fsS --max-time 3 "http://127.0.0.1:${expected_port}/api/status" >/dev/null 2>&1; then
    return 1
  fi
  return 0
}

cutover_wait_mcast_healthy() {
  local expected_host_port="$1"
  local expected_mig_dir="${2:-}"
  local expected_container_port="${3:-$expected_host_port}"
  local timeout="${MCAST_CUTOVER_HEALTH_TIMEOUT:-30}"
  local i=0
  while (( i < timeout )); do
    if cutover_verify_mcast_healthy "$expected_host_port" "$expected_mig_dir" "$expected_container_port"; then
      return 0
    fi
    sleep 1
    i=$((i + 1))
  done
  cutover_verify_mcast_healthy "$expected_host_port" "$expected_mig_dir" "$expected_container_port"
}

cutover_wait_azuracast_healthy() {
  local expected_port="$1"
  local timeout="${MCAST_CUTOVER_HEALTH_TIMEOUT:-30}"
  local i=0
  while (( i < timeout )); do
    if cutover_verify_azuracast_healthy "$expected_port"; then
      return 0
    fi
    sleep 1
    i=$((i + 1))
  done
  cutover_verify_azuracast_healthy "$expected_port"
}

cutover_lang() {
  local raw="${MCAST_INSTALL_LANG:-}"
  if [[ -z "$raw" && -f azuracast.env ]]; then
    raw="$(grep -E '^LANG=' azuracast.env 2>/dev/null | head -n 1 | cut -d= -f2- | tr -d '"'\'' ' || true)"
  fi
  case "$raw" in
    pt_*|pt-*|pt) echo "pt" ;;
    es_*|es-*|es) echo "es" ;;
    *) echo "en" ;;
  esac
}

cutover_msg() {
  local key="$1"
  shift || true
  local lang
  lang="$(cutover_lang)"
  case "${lang}:${key}" in
    pt:no_staging) echo "Nenhum arquivo docker-compose.staging.yml encontrado. O MCast já parece estar no compose padrão." ;;
    es:no_staging) echo "No se encontró docker-compose.staging.yml. MCast ya parece estar en el compose estándar." ;;
    *:no_staging)  echo "No docker-compose.staging.yml file found. MCast already appears to be running on the official compose." ;;

    pt:az_running_warn) echo "[ATENÇÃO] O container 'azuracast' ainda está em execução nas portas oficiais (80/443/8000)." ;;
    es:az_running_warn) echo "[ATENCIÓN] El contenedor 'azuracast' todavía se está ejecutando en los puertos oficiales (80/443/8000)." ;;
    *:az_running_warn)  echo "[WARNING] The 'azuracast' container is still running on the official ports (80/443/8000)." ;;

    pt:az_stop_prompt) printf "%s" "Confirma parar o container 'azuracast' agora para promover o MCast para as portas oficiais?" ;;
    es:az_stop_prompt) printf "%s" "¿Confirmas detener el contenedor 'azuracast' ahora para promover MCast a los puertos oficiales?" ;;
    *:az_stop_prompt)  printf "%s" "Confirm stopping the 'azuracast' container now to promote MCast to the official ports?" ;;

    pt:cancelled) echo "Cutover cancelado. Nenhuma alteração foi feita no AzuraCast nem no MCast." ;;
    es:cancelled) echo "Cutover cancelado. No se realizaron cambios en AzuraCast ni en MCast." ;;
    *:cancelled)  echo "Cutover cancelled. No changes were made to AzuraCast or MCast." ;;

    pt:stopping_staging) echo "Desativando compose de staging (preservando todos os volumes)..." ;;
    es:stopping_staging) echo "Deteniendo compose de staging (preservando todos los volúmenes)..." ;;
    *:stopping_staging)  echo "Stopping staging compose (preserving all volumes)..." ;;

    pt:starting_official) echo "Subindo MCast no compose oficial (porta HTTP $1)..." ;;
    es:starting_official) echo "Iniciando MCast en el compose oficial (puerto HTTP $1)..." ;;
    *:starting_official)  echo "Starting MCast on the official compose (HTTP port $1)..." ;;

    pt:official_failed) echo "[ERRO] Falha ao subir/validar saúde do MCast no compose oficial. Iniciando rollback..." ;;
    es:official_failed) echo "[ERROR] Error al iniciar/validar la salud de MCast en el compose oficial. Iniciando rollback..." ;;
    *:official_failed)  echo "[ERROR] Failed to start/verify MCast health on the official compose. Starting rollback..." ;;

    pt:done) echo "Cutover concluído! O MCast oficial está respondendo na porta $1." ;;
    es:done) echo "¡Cutover completado! MCast oficial está respondiendo en el puerto $1." ;;
    *:done)  echo "Cutover complete! Official MCast is now responding on port $1." ;;
  esac
}

cutover() {
  if [[ "${1:-}" == "--recover" ]]; then
    cutover-recover
    return $?
  fi
  if [[ ! -f docker-compose.staging.yml ]]; then
    cutover_msg no_staging
    exit 1
  fi

  # Preserve the exact image tag currently running in staging so cutover only switches ports without pulling another tag.
  if [[ -z "${MCAST_VERSION:-}" ]]; then
    local env_ver=""
    if [[ -f .env ]]; then
      env_ver="$(grep -E '^MCAST_VERSION=' .env 2>/dev/null | tail -n 1 | cut -d= -f2- | tr -d '"'\'' ' || true)"
    fi
    if [[ -n "$env_ver" ]]; then
      export MCAST_VERSION="$env_ver"
    else
      local running_img
      running_img="$(docker inspect -f '{{.Config.Image}}' mcast 2>/dev/null || true)"
      if [[ "$running_img" == *:* ]]; then
        export MCAST_VERSION="${running_img##*:}"
        if [[ -f .env ]]; then
          .env --file .env set MCAST_VERSION="$MCAST_VERSION" 2>/dev/null || true
        fi
      fi
    fi
  fi

  local az_running=0
  local mcast_was_running=0
  local az_stopped_by_cutover=0
  local mig_dir="./migrations"
  local admission_lock="${mig_dir}/.admission.lock"
  local cutover_marker="${mig_dir}/.cutover_in_progress"
  local cutover_locked=0
  local keep_marker_on_exit=0
  local fd_open=0

  mkdir -p "$mig_dir"
  local host_mig_dir
  host_mig_dir="$(cd "$mig_dir" && pwd -P)"

  local official_http_port="80"
  if [[ -f .env ]]; then
    local env_port
    env_port="$(sed -nE 's/^AZURACAST_HTTP_PORT=([0-9]+)$/\1/p' .env | head -n1)"
    [[ -n "$env_port" ]] && official_http_port="$env_port"
  fi
  local official_container_port="$official_http_port"
  local staging_port_pair
  staging_port_pair="$(sed -nE "s/^[[:space:]]*-[[:space:]]*['\"]?([0-9]+):([0-9]+)['\"]?[[:space:]]*$/\1:\2/p" docker-compose.staging.yml | head -n1)"
  local staging_http_port="${staging_port_pair%%:*}"
  local staging_container_port="${staging_port_pair##*:}"
  staging_http_port="${staging_http_port:-8080}"
  staging_container_port="${staging_container_port:-80}"

  # Confirma ANTES de parar qualquer container que host, staging ativo e compose oficial compartilham o mesmo bind mount.
  if [[ ! -f docker-compose.yml ]] || ! grep -Eq '(\./migrations|'"${host_mig_dir}"'):/var/azuracast/migrations' docker-compose.yml; then
    echo "[ERRO] O compose oficial (docker-compose.yml) não monta '${host_mig_dir}:/var/azuracast/migrations'."
    echo "Atualize docker-compose.yml adicionando '- ./migrations:/var/azuracast/migrations' no serviço 'web' e recrie o staging antes do cutover."
    exit 1
  fi
  if docker inspect -f '{{.State.Running}}' mcast 2>/dev/null | grep -q true; then
    mcast_was_running=1
    local staging_mig_src
    staging_mig_src="$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/var/azuracast/migrations"}}{{.Source}}{{end}}{{end}}' mcast 2>/dev/null || true)"
    if [[ -n "$staging_mig_src" && -d "$staging_mig_src" ]]; then
      staging_mig_src="$(cd "$staging_mig_src" && pwd -P)"
    fi
    if [[ -z "$staging_mig_src" || "$staging_mig_src" != "$host_mig_dir" ]]; then
      echo "[ERRO] O container staging 'mcast' não está usando o bind mount compartilhado '${host_mig_dir}:/var/azuracast/migrations' (encontrado: '${staging_mig_src:-nenhum}')."
      echo "Instalação antiga detectada: atualize docker-compose.yml/docker-compose.staging.yml com '- ./migrations:/var/azuracast/migrations' e recrie o container antes do cutover."
      exit 1
    fi
  fi

  release_cutover_lock() {
    if [[ "$cutover_locked" -eq 1 && "$keep_marker_on_exit" -eq 0 ]]; then
      rm -f "$cutover_marker" >/dev/null 2>&1 || true
      cutover_locked=0
    fi
    if [[ "$fd_open" -eq 1 ]]; then
      exec 9>&- 2>/dev/null || true
      fd_open=0
    fi
  }
  trap release_cutover_lock EXIT

  local az_http_port="80"
  if docker inspect -f '{{.State.Running}}' azuracast 2>/dev/null | grep -q true; then
    az_running=1
    az_http_port="$(cutover_detect_azuracast_http_port)"
  fi

  if [[ "$az_running" -eq 1 ]]; then
    cutover_msg az_running_warn
    if ! ask "$(cutover_msg az_stop_prompt)" N; then
      cutover_msg cancelled
      exit 0
    fi
  fi

  # Trava exclusiva de admissão compartilhada (host <-> staging <-> oficial) no mesmo inode.
  exec 9>>"$admission_lock"
  fd_open=1
  if ! flock -x -n 9; then
    echo "[ERRO] Há uma operação de migração (upload, extração, worker ou outro cutover) ativa em ${admission_lock}. Aguarde a conclusão antes de executar o cutover."
    exit 1
  fi

  if [[ -f "$cutover_marker" ]]; then
    echo "[ERRO] Marcador de cutover anterior interrompido encontrado (${cutover_marker}). Execute './docker.sh cutover-recover' após verificar os containers."
    exit 1
  fi

  # Registra topologia anterior atomicamente ANTES de parar qualquer serviço.
  if ! (set -C; printf 'version=2\npid=%s\nstarted_at=%s\naz_was_running=%s\nstaging_was_running=%s\nofficial_http_port=%s\nofficial_container_port=%s\nstaging_http_port=%s\nstaging_container_port=%s\naz_http_port=%s\nhost_mig_dir=%s\n' \
      "$$" "$(date +%s)" "$az_running" "$mcast_was_running" "$official_http_port" "$official_container_port" "$staging_http_port" "$staging_container_port" "$az_http_port" "$host_mig_dir" > "$cutover_marker") 2>/dev/null; then
    echo "[ERRO] Não foi possível criar o marcador de cutover (${cutover_marker})."
    exit 1
  fi
  cutover_locked=1

  # Sob LOCK_EX, nenhum novo job pode ser enfileirado; verifica se há job queued/running pendente.
  if grep -lE '"status"[[:space:]]*:[[:space:]]*"(queued|running)"' "${mig_dir}"/*/job.json 2>/dev/null | head -n 1 | grep -q .; then
    echo "[ERRO] Há job(s) de migração com status queued/running em ${mig_dir}/. Aguarde a conclusão antes de executar o cutover."
    exit 1
  fi

  if [[ "$az_running" -eq 1 ]]; then
    if ! docker stop azuracast; then
      echo "[ERRO] Falha ao parar o container 'azuracast'. Cutover abortado sem alterações no MCast."
      exit 1
    fi
    az_stopped_by_cutover=1
  fi

  cutover_msg stopping_staging
  if ! dc -f docker-compose.staging.yml down; then
    echo "[ERRO] Falha ao desativar o compose de staging."
    local rb_down_ok=1
    if [[ "$az_stopped_by_cutover" -eq 1 ]]; then
      if docker start azuracast && cutover_wait_azuracast_healthy "$az_http_port"; then
        echo "[ROLLBACK] Container 'azuracast' reiniciado e respondendo na porta ${az_http_port} com sucesso."
      else
        echo "[CRÍTICO] Falha ao reiniciar/validar o container 'azuracast' na porta ${az_http_port}. Marcador preservado."
        rb_down_ok=0
      fi
    fi
    if [[ "$mcast_was_running" -eq 1 ]] && ! cutover_verify_mcast_healthy "$staging_http_port" "$host_mig_dir" "$staging_container_port"; then
      rb_down_ok=0
    fi
    if [[ "$rb_down_ok" -ne 1 ]]; then
      keep_marker_on_exit=1
    fi
    exit 1
  fi

  cutover_msg starting_official "${official_http_port}"
  local official_ok=0
  if dc up -d --pull never && cutover_wait_mcast_healthy "$official_http_port" "$host_mig_dir" "$official_container_port"; then
    official_ok=1
  fi

  if [[ "$official_ok" -ne 1 ]]; then
    cutover_msg official_failed
    local rollback_ok=1
    if [[ "$mcast_was_running" -eq 1 ]]; then
      if dc -f docker-compose.staging.yml up -d && cutover_wait_mcast_healthy "$staging_http_port" "$host_mig_dir" "$staging_container_port"; then
        echo "[ROLLBACK] MCast staging restaurado e respondendo com sucesso."
      else
        echo "[CRÍTICO] Falha ao restaurar/validar o MCast staging (docker-compose.staging.yml preservado)."
        rollback_ok=0
      fi
    fi
    if [[ "$az_stopped_by_cutover" -eq 1 ]]; then
      if docker start azuracast && cutover_wait_azuracast_healthy "$az_http_port"; then
        echo "[ROLLBACK] Container 'azuracast' restaurado e respondendo na porta ${az_http_port} com sucesso."
      else
        echo "[CRÍTICO] Falha ao restaurar/validar o container 'azuracast' na porta ${az_http_port}. Execute 'docker start azuracast' manualmente."
        rollback_ok=0
      fi
    fi
    if [[ "$rollback_ok" -eq 1 ]]; then
      echo "Estado anterior restaurado e validado com sucesso. docker-compose.staging.yml mantido."
    else
      keep_marker_on_exit=1
      echo "Rollback parcial/falho — verifique os containers acima. docker-compose.staging.yml e ${cutover_marker} mantidos."
    fi
    exit 1
  fi

  rm -f docker-compose.staging.yml "${mig_dir}/.staging_mode.json"
  printf '{"completed_at":"%s","official_http_port":%s}\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "${official_http_port}" > "${mig_dir}/.cutover_completed.json" 2>/dev/null || true
  cutover_msg done "${official_http_port}"
}

cutover-recover() {
  local mig_dir="./migrations"
  local admission_lock="${mig_dir}/.admission.lock"
  local cutover_marker="${mig_dir}/.cutover_in_progress"
  mkdir -p "$mig_dir"
  local host_mig_dir
  host_mig_dir="$(cd "$mig_dir" && pwd -P)"

  exec 9>>"$admission_lock"
  if ! flock -x -n 9; then
    exec 9>&- 2>/dev/null || true
    echo "[ERRO] Há um cutover ou operação de migração ativa em ${admission_lock}. Aguarde antes de recuperar."
    exit 1
  fi

  if [[ ! -f "$cutover_marker" ]]; then
    exec 9>&- 2>/dev/null || true
    echo "Nenhum marcador de cutover órfão encontrado (${cutover_marker})."
    exit 0
  fi

  local m_ver m_az m_stg m_off_port m_off_cport m_stg_port m_stg_cport m_az_port m_mig_dir
  m_ver="$(sed -nE 's/^version=(.+)$/\1/p' "$cutover_marker" | head -n1)"
  m_az="$(sed -nE 's/^az_was_running=([01])$/\1/p' "$cutover_marker" | head -n1)"
  m_stg="$(sed -nE 's/^staging_was_running=([01])$/\1/p' "$cutover_marker" | head -n1)"
  m_off_port="$(sed -nE 's/^official_http_port=([0-9]+)$/\1/p' "$cutover_marker" | head -n1)"
  m_off_cport="$(sed -nE 's/^official_container_port=([0-9]+)$/\1/p' "$cutover_marker" | head -n1)"
  m_stg_port="$(sed -nE 's/^staging_http_port=([0-9]+)$/\1/p' "$cutover_marker" | head -n1)"
  m_stg_cport="$(sed -nE 's/^staging_container_port=([0-9]+)$/\1/p' "$cutover_marker" | head -n1)"
  m_az_port="$(sed -nE 's/^az_http_port=([0-9]+)$/\1/p' "$cutover_marker" | head -n1)"
  m_mig_dir="$(sed -nE 's/^host_mig_dir=(.+)$/\1/p' "$cutover_marker" | head -n1)"

  # Tratamento conservador de marcadores antigos ou incompletos (sem version=2).
  if [[ "$m_ver" != "2" || -z "$m_az" || -z "$m_stg" || -z "$m_off_port" || -z "$m_stg_port" ]]; then
    exec 9>&- 2>/dev/null || true
    echo "[ERRO] Marcador antigo ou incompleto (${cutover_marker}). Não é seguro inferir a topologia anterior automaticamente; marcador preservado."
    exit 1
  fi
  m_off_cport="${m_off_cport:-$m_off_port}"
  m_stg_cport="${m_stg_cport:-80}"
  m_az_port="${m_az_port:-80}"
  local check_mig_dir="${m_mig_dir:-$host_mig_dir}"

  # Caso 1: Promoção oficial saudável (mcast oficial na porta oficial respondendo e azuracast parado).
  local az_now_running=0
  if docker inspect -f '{{.State.Running}}' azuracast 2>/dev/null | grep -q true; then
    az_now_running=1
  fi
  if [[ "$az_now_running" -eq 0 ]] && cutover_verify_mcast_healthy "$m_off_port" "$check_mig_dir" "$m_off_cport"; then
    rm -f "$cutover_marker"
    exec 9>&- 2>/dev/null || true
    echo "Recuperação concluída (promoção oficial saudável na porta ${m_off_port}): marcador removido."
    exit 0
  fi

  # Caso 2: Rollback saudável (todos os serviços que estavam ativos antes restaurados e respondendo).
  local rb_healthy=1
  if [[ "$m_stg" -eq 1 ]] && ! cutover_verify_mcast_healthy "$m_stg_port" "$check_mig_dir" "$m_stg_cport"; then
    rb_healthy=0
  fi
  if [[ "$m_az" -eq 1 ]] && ! cutover_verify_azuracast_healthy "$m_az_port"; then
    rb_healthy=0
  fi
  if [[ "$rb_healthy" -eq 1 && ( "$m_stg" -eq 1 || "$m_az" -eq 1 ) ]]; then
    rm -f "$cutover_marker"
    exec 9>&- 2>/dev/null || true
    echo "Recuperação concluída (rollback saudável de todos os serviços anteriores): marcador removido."
    exit 0
  fi

  exec 9>&- 2>/dev/null || true
  echo "[ERRO] Estado parcial ou ambíguo detectado: nem a promoção oficial (porta ${m_off_port}) nem o rollback completo estão saudáveis."
  echo "O marcador '${cutover_marker}' foi PRESERVADO para manter a admissão fechada."
  exit 1
}

# Ensure we're in the same directory as this script.
cd "$( dirname "${BASH_SOURCE[0]}" )" || exit

# Podman support
if [[ $(command -v podman) ]]; then
  PODMAN_MODE=1
fi

"$@"
