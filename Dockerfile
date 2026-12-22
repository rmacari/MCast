# syntax=docker/dockerfile:1

#
# MariaDB dependencies build step
#
FROM mariadb:lts-noble AS mariadb

#
# Built-in docs build step
#
FROM ghcr.io/azuracast/azuracast.com:builtin@sha256:f7c41278613d113375ca285ba85f770c6f1daf2a08d8a3da42540389b15a2647 AS docs

#
# Icecast-KH 2.4.0-kh23 (MCast patched build — fixes NULL deref in client_change_worker at client.c:494)
#
FROM ghcr.io/azuracast/icecast-ac:2025-12-29 AS icecast-assets

FROM debian:trixie-slim AS icecast
RUN apt-get update && apt-get install -y --no-install-recommends \
        autoconf automake build-essential ca-certificates curl git libtool pkg-config \
        libxml2-dev libxslt1-dev libogg-dev libvorbis-dev \
        libcurl4-openssl-dev libssl-dev \
    && rm -rf /var/lib/apt/lists/* \
    && git clone --depth 1 https://github.com/karlheyes/icecast-kh.git /tmp/icecast_build \
    && sed -i 's/if (dest_worker->running == 0)/if (dest_worker == NULL || dest_worker->running == 0)/' /tmp/icecast_build/src/client.c \
    && cd /tmp/icecast_build \
    && ([ -f ./configure ] || autoreconf -fi) \
    && CFLAGS="-O2 -Wno-incompatible-pointer-types" ./configure --prefix=/usr/local --with-curl --with-openssl --without-theora --without-speex \
    && make -j"$(nproc)" \
    && make install \
    && rm -rf /tmp/icecast_build
COPY --from=icecast-assets /usr/local/share/icecast /usr/local/share/icecast

#
# PHP Extension Installer build step
#
FROM mlocati/php-extension-installer AS php-extension-installer

# ---

FROM scratch AS dependencies

# Add PHP extension installer tool
COPY --from=php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

# Add MariaDB dependencies
COPY --from=mariadb /usr/local/bin/healthcheck.sh /usr/local/bin/db_healthcheck.sh
COPY --from=mariadb /usr/local/bin/docker-entrypoint.sh /usr/local/bin/db_entrypoint.sh

# Add Icecast
COPY --from=icecast /usr/local/bin/icecast /usr/local/bin/icecast
COPY --from=icecast /usr/local/share/icecast /usr/local/share/icecast

#
# Final build image
#
FROM php:8.5.13-fpm-trixie AS pre-final

ENV TZ="UTC" \
    LANGUAGE="en_US.UTF-8" \
    LC_ALL="en_US.UTF-8" \
    LANG="en_US.UTF-8" \
    LC_TYPE="en_US.UTF-8"

COPY --link --from=dependencies / /

# Run base build process
RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    bash /bd_build/prepare.sh && \
    bash /bd_build/add_user.sh && \
    bash /bd_build/cleanup.sh

# Build each set of dependencies in their own step for cacheability.
RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    --mount=type=bind,source=./util/docker/supervisor,target=/bd_build/supervisor,rw \
    bash /bd_build/supervisor/setup.sh && \
    bash /bd_build/cleanup.sh

RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    --mount=type=bind,source=./util/docker/stations,target=/bd_build/stations,rw \
    bash /bd_build/stations/setup.sh && \
    bash /bd_build/cleanup.sh

RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    --mount=type=bind,source=./util/docker/web,target=/bd_build/web,rw \
    bash /bd_build/web/setup.sh && \
    bash /bd_build/cleanup.sh

RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    --mount=type=bind,source=./util/docker/mariadb,target=/bd_build/mariadb,rw \
    bash /bd_build/mariadb/setup.sh && \
    bash /bd_build/cleanup.sh

RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    --mount=type=bind,source=./util/docker/redis,target=/bd_build/redis,rw \
    bash /bd_build/redis/setup.sh && \
    bash /bd_build/cleanup.sh

RUN --mount=type=bind,source=./util/docker/common,target=/bd_build,rw \
    bash /bd_build/chown_dirs.sh

# MCast: yt-dlp resolver for online media import (Spotify link -> audio).
# Kept unpinned on purpose: YouTube changes frequently and an outdated resolver
# fails silently. Bump/verify this block whenever the import resolver breaks.
RUN curl -fsSL https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp_linux \
        -o /usr/local/bin/yt-dlp \
    && chmod 0755 /usr/local/bin/yt-dlp \
    && /usr/local/bin/yt-dlp --version

# MCast: Deno is required by yt-dlp to solve YouTube signature/n challenges.
RUN DENO_VERSION=2.9.8 \
    && ARCH="$(uname -m)" \
    && case "$ARCH" in \
         x86_64) DENO_ARCH="x86_64-unknown-linux-gnu" ;; \
         aarch64) DENO_ARCH="aarch64-unknown-linux-gnu" ;; \
         *) echo "Unsupported arch: $ARCH" >&2; exit 1 ;; \
       esac \
    && curl -fsSL "https://github.com/denoland/deno/releases/download/v${DENO_VERSION}/deno-${DENO_ARCH}.zip" \
        -o /tmp/deno.zip \
    && unzip -q /tmp/deno.zip -d /usr/local/bin \
    && chmod 0755 /usr/local/bin/deno \
    && rm -f /tmp/deno.zip \
    && /usr/local/bin/deno --version

# Add built-in MCast PT-BR docs
COPY --chown=azuracast:azuracast ./web/mcast-docs /var/azuracast/docs

USER azuracast

RUN touch /var/azuracast/.docker

USER root

VOLUME "/var/azuracast/stations"
VOLUME "/var/azuracast/backups"
VOLUME "/var/lib/mysql"
VOLUME "/var/azuracast/storage/acme"
VOLUME "/var/azuracast/storage/geoip"
VOLUME "/var/azuracast/storage/rsas"
VOLUME "/var/azuracast/storage/sftpgo"
VOLUME "/var/azuracast/storage/shoutcast2"
VOLUME "/var/azuracast/storage/stereo_tool"
VOLUME "/var/azuracast/storage/uploads"

EXPOSE 80 443 2022

# Sensible default environment variables.
ENV LANG="en_US.UTF-8" \
    PATH="${PATH}:/var/azuracast/storage/shoutcast2" \
    APPLICATION_ENV="production" \
    MYSQL_HOST="localhost" \
    MYSQL_PORT=3306 \
    MYSQL_USER="azuracast" \
    MYSQL_PASSWORD="azur4c457" \
    MYSQL_DATABASE="azuracast" \
    ENABLE_REDIS="true" \
    REDIS_HOST="localhost" \
    REDIS_PORT=6379 \
    REDIS_DB=0 \
    NGINX_RADIO_PORTS="default" \
    NGINX_WEBDJ_PORTS="default" \
    COMPOSER_PLUGIN_MODE="false" \
    ADDITIONAL_MEDIA_SYNC_WORKER_COUNT=0 \
    PROFILING_EXTENSION_ENABLED=0 \
    PROFILING_EXTENSION_ALWAYS_ON=0 \
    PROFILING_EXTENSION_HTTP_KEY=dev \
    PROFILING_EXTENSION_HTTP_IP_WHITELIST=* \
    ENABLE_WEB_UPDATER="true"

#
# Development Build
#
FROM pre-final AS development

# Dev build step
COPY ./util/docker/common /bd_build/
COPY ./util/docker/dev /bd_build/dev

RUN bash /bd_build/dev/setup.sh \
    && bash /bd_build/cleanup.sh \
    && rm -rf /bd_build

USER azuracast

WORKDIR /var/azuracast/www

COPY --chown=azuracast:azuracast . .

RUN composer install --no-ansi --no-interaction \
    && composer clear-cache

RUN npm ci --include=dev \
    && npm cache clean --force

USER root

# Sensible default environment variables.
ENV APPLICATION_ENV="development" \
    PROFILING_EXTENSION_ENABLED=1 \
    ENABLE_WEB_UPDATER="false"

# Entrypoint and default command
ENTRYPOINT ["tini", "--", "/usr/local/bin/my_init"]
CMD ["--no-main-command"]

#
# Frontend Vite build stage (ensures web/static/vite_dist/.vite/manifest.json is always bundled)
#
FROM node:22-slim AS frontend-builder
WORKDIR /build
COPY package.json package-lock.json vite.config.js tsconfig.json ./
COPY frontend ./frontend
COPY translations ./translations
COPY web ./web
RUN npm ci --no-audit --no-fund \
    && npm run build \
    && test -f /build/web/static/vite_dist/.vite/manifest.json \
    && grep -q "pt_BR" /build/web/static/vite_dist/.vite/manifest.json

#
# Final build (Just environment vars and squishing the FS)
#
FROM pre-final AS final

USER azuracast

WORKDIR /var/azuracast/www

COPY --chown=azuracast:azuracast . .
COPY --from=frontend-builder --chown=azuracast:azuracast /build/web/static/vite_dist /var/azuracast/www/web/static/vite_dist

RUN composer install --no-dev --no-ansi --no-autoloader --no-interaction \
    && composer dump-autoload --optimize --classmap-authoritative \
    && composer clear-cache

USER root
RUN ln -snf /var/azuracast /var/mcast \
    && if [ -f /var/azuracast/www/resources/error.mp3 ]; then \
         mkdir -p /usr/local/share/icecast/web; \
         if command -v ffmpeg >/dev/null 2>&1; then \
           ffmpeg -y -i /var/azuracast/www/resources/error.mp3 -vn -ar 44100 -ac 2 -b:a 128k \
             -map_metadata -1 -metadata artist="MCast" -metadata title="Voltamos em Instantes" \
             /usr/local/share/icecast/web/error.mp3 \
           && cp /usr/local/share/icecast/web/error.mp3 /var/azuracast/www/resources/error.mp3 \
           && chown azuracast:azuracast /var/azuracast/www/resources/error.mp3 \
           && for br in 32 48 64 96 128 192 256 320; do \
                ffmpeg -y -loglevel error -i /usr/local/share/icecast/web/error.mp3 -vn -map_metadata -1 -write_xing 0 -id3v2_version 0 -ar 44100 -ac 2 -b:a "${br}k" "/usr/local/share/icecast/web/fallback-[${br}].mp3" || true; \
                ffmpeg -y -loglevel error -i /usr/local/share/icecast/web/error.mp3 -vn -map_metadata -1 -ar 44100 -ac 2 -c:a aac -b:a "${br}k" "/usr/local/share/icecast/web/fallback-[${br}].aac" || true; \
                ffmpeg -y -loglevel error -i /usr/local/share/icecast/web/error.mp3 -vn -map_metadata -1 -ar 44100 -ac 2 -c:a libvorbis -b:a "${br}k" "/usr/local/share/icecast/web/fallback-[${br}].ogg" || true; \
                ffmpeg -y -loglevel error -i /usr/local/share/icecast/web/error.mp3 -vn -map_metadata -1 -ar 48000 -ac 2 -c:a libopus -b:a "${br}k" "/usr/local/share/icecast/web/fallback-[${br}].opus" || true; \
              done \
           && ffmpeg -y -loglevel error -i /usr/local/share/icecast/web/error.mp3 -vn -map_metadata -1 -ar 44100 -ac 2 "/usr/local/share/icecast/web/fallback.flac" || true; \
         else \
           cp /var/azuracast/www/resources/error.mp3 /usr/local/share/icecast/web/error.mp3; \
         fi; \
       fi

# Entrypoint and default command
ENTRYPOINT ["tini", "--", "/usr/local/bin/my_init"]
CMD ["--no-main-command"]
