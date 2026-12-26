# MCast

> **Idioma:** [English](README.md) | [Português (BR)](README.pt-BR.md) | Español

**MCast** es una suite open-source y autoalojada de gestión de radio web construida sobre [AzuraCast](https://www.azuracast.com/) (GNU AGPL-3.0). Conserva 100% de compatibilidad con AzuraCast mientras agrega interfaz moderna de estudio, procesamiento FM listo desde el primer arranque, Locutores IA, Chat en Vivo, Constructor de Sitio Web, Auto-Failover para procesador externo, Rotación Ponderada por la Audiencia y Migración en Staging Paralelo Zero-Downtime.

---

## MCast vs AzuraCast — Comparativa Directa

| Función | MCast | AzuraCast |
| --- | :---: | :---: |
| Interfaz de estudio (`Broadcast Light`, `Studio Dark`, `Midnight Neon`) + VU Meter estéreo 60fps | ✅ | — |
| Stereo Tool preinstalado y activado con preset FM calibrado (`mcast-default.sts`) + badge en vivo | ✅ | — |
| Locutores IA nativos (ElevenLabs + clonación en panel, Gemini 30 voces, OpenAI, DeepSeek) | ✅ | — |
| Hub de Contenido IA (noticias, curiosidades musicales, cultura, clima y tráfico de ciudades conectadas) | ✅ | — |
| Modo Ahorro de Tokens (filtra bots, IPs internas y VU Meter) + saludo instantáneo al primer oyente | ✅ | — |
| Hablar al Aire desde el navegador (micrófono con ducking automático, sin BUTT/OBS) | ✅ | — |
| Chat Público en Vivo con cuentas, reacciones, moderación IA y locutor IA sincronizado con el aire | ✅ | — |
| Programas Grabados y Compuestos + Parrilla sincronizada automáticamente en el sitio público | ✅ | — |
| Señal Horaria (Bip) + Intro/Outro automáticos + Margen configurable de cambio de programa (1–5 min) | ✅ | — |
| Flag dedicada de Jingle (`is_jingle`) + cola interactiva con reemplazo en 1 clic | ✅ | — |
| Termómetro Musical (Likes/Dislikes ajustando rotación) + buzón de sugerencias de oyentes | ✅ | — |
| Constructor de Sitio (12 temas) + Blog IA + Importador WordPress + embeds automáticos YouTube/Vimeo | ✅ | — |
| Búsqueda online de portadas guardando en etiquetas ID3 del MP3 + limpiador inteligente de metadatos | ✅ | — |
| Próxima Canción opcional (DMCA-safe) + toggles para ocultar Podcasts / Grupos / Master Me | ✅ | — |
| Clive Audio Processor nativo (puertos `+500` en Docker, cero `iptables`) + Auto-Failover (probe 6s) | ✅ | — |
| Integración con Google Drive + panel de Diagnóstico de Red en 1 clic | ✅ | — |
| Migración de AzuraCast en 3 modos (Local, Remota SSH+rsync 50+ GB, Web) + Staging Paralelo Zero-Downtime | ✅ | — |
| Seguridad reforzada (sin contenedor externo con `docker.sock`) + localización completa EN / PT-BR / ES | ✅ | — |

---

## Principales Diferenciales Más Allá de AzuraCast

- **Sonido FM desde el Minuto 1 (Stereo Tool + Clive Audio Processor)**
  - **Stereo Tool Automático:** instalación y actualización descargan automáticamente el binario oficial verificado (SHA-256) y aplican el preset FM calibrado `mcast-default.sts` antes de iniciar Liquidsoap — sin reinicios extra y con indicador **Stereo Tool On/Off** en vivo.
  - **Integración Exclusiva con Clive Audio Processor:** envía feed limpio (`/_processor_in`) por puertos dedicados `+500` ya expuestos en Docker (cero `iptables`, conservando IPs reales de oyentes en MyTuner y reportes) y conmuta en vivo sin cortes. El Auto-Failover ejecuta **prueba sostenida de 6 segundos**, protección anti-ping-pong (`Buffer emptied`) y recuperación inmediata en el test manual de red.
  - **Control granular de Master Me:** interruptor global y por estación para activar u ocultar `master_me`.
- **Locutores IA y Automatización Editorial**
  - Guiones con **DeepSeek** y síntesis con **ElevenLabs** (incluyendo **clonación de voz en el panel**), **Google Gemini TTS (30 voces oficiales)** u **OpenAI TTS**.
  - **Hub de Contenido IA:** noticias, curiosidades musicales, cultura/trivia y **boletines de Clima y Tráfico** priorizados por las ciudades de los oyentes conectados.
  - **Diccionario de Pronunciación**, **Hora Exacta hablada**, **Bip Horario** y **Detección automática/manual de intro (`intro_seconds`)** con **Cama Musical (Music Bed)**.
  - **Modo Ahorro de Tokens:** pausa la generación cuando no hay oyentes humanos reales (filtrando bots, IPs personalizadas, IPs internas y clientes del VU Meter), con **saludo instantáneo** cuando entra el primer oyente humano.
- **Programas, Parrilla Puntual y AutoDJ Inteligente**
  - **Programas Grabados y Compuestos:** combina jingles de apertura/cierre (`Intro / Outro`), fuentes musicales, playlists extra e inserciones sincronizadas, actualizando automáticamente la parrilla pública del sitio.
  - **Margen configurable de Cambio de Programa (1–5 min):** evita que AutoDJ inicie una canción larga en el `:59` y dispara cierres puntuales respetando jingles (`is_jingle`).
  - **Próxima Canción DMCA-Safe y Módulos Limpios:** interruptor por estación (desactivado por defecto) para mostrar la próxima canción, más toggles para ocultar Podcasts, Grupos de Playlists y Master Me.
- **Estudio en Vivo en el Navegador y Comunidad**
  - **Hablar al Aire (`Talk-Over`):** micrófono en vivo desde el navegador con *ducking* automático — sin BUTT/OBS ni cortes del AutoDJ.
  - **Interfaz de Estudio:** 3 temas (`Broadcast Light`, `Studio Dark`, `Midnight Neon`), **VU Meter estéreo 60fps**, contador regresivo grande, reemplazo de canciones en 1 clic y búsqueda online de portadas guardando en etiquetas ID3.
  - **Chat Público en Vivo y Moderación IA:** cuentas, reacciones, respuestas, avatar configurable, moderación con DeepSeek y locutor IA sincronizado con el aire.
  - **Termómetro Musical y Rotación Ponderada:** pesos dinámicos 1–5 guiados por 👍/👎 de oyentes + buzón de sugerencias.
  - **Sitio Web de la Emisora (12 Temas) y Blog IA:** sitio responsivo con reproductor, parrilla automática, pedidos, chat, **Importador WordPress**, **embeds automáticos 16:9 de YouTube/Vimeo** y portadas generadas con IA.
- **Nube, Diagnóstico y Seguridad**
  - Soporte a **Google Drive**, **Diagnóstico de Red** en 1 clic, canal único de release estable y eliminación del contenedor externo con acceso a `docker.sock`.

---

## Instalación Rápida (Docker)

```bash
mkdir -p /var/mcast && cd /var/mcast
curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/docker.sh -o docker.sh
chmod +x docker.sh
./docker.sh install
```

## Migración desde AzuraCast (Staging Zero-Downtime)

MCast soporta **3 modos de migración** (bibliotecas de 50+ GB, múltiples emisoras, playlists, horarios, historial y podcasts) con **staging paralelo** y checklist de cutover validado:

```bash
./docker.sh migrate-azuracast
```

1. **AzuraCast Local (mismo servidor):** copia `media/`, `podcasts/` y `album_art/` entre volúmenes Docker e importa el SQL.
2. **AzuraCast Remoto (otro servidor vía SSH + `rsync`):** extrae el SQL por SSH y sincroniza medios directamente sin descargar a tu equipo.
3. **Asistente Web (`/migrate`):** sube el backup `.zip` de AzuraCast desde el navegador.

Consulta la guía completa en [docs/MIGRATION.md](docs/MIGRATION.md).

---

## Estación Demo (`MCast Demo`) y Compatibilidad

- Las instalaciones nuevas ofrecen opcionalmente la estación **`MCast Demo`** con 10 pistas instrumentales **CC BY 4.0** (ver [resources/demo_audio/CREDITS.md](resources/demo_audio/CREDITS.md)) verificadas en Icecast.
- Dentro de Docker, MCast conserva intencionalmente `/var/azuracast/...`, el usuario `azuracast` y `azuracast_cli` para total compatibilidad con AzuraCast.

## Créditos y Licencia

MCast está orgullosamente basado en **[AzuraCast](https://github.com/AzuraCast/AzuraCast)** y distribuido bajo la licencia **GNU Affero General Public License v3.0 (AGPL-3.0)** (ver [LICENSE.md](LICENSE.md)).

### Aviso de Licencia de Terceros (Thimeo Stereo Tool)

- **[Stereo Tool](https://www.thimeo.com/stereo-tool/)** es software propietario de **Thimeo Audio Technology** y **no** está cubierto por la licencia GNU AGPL-3.0.
- La librería compartida (`libStereoTool_intel64.so`) **no** está incluida en este repositorio ni en la imagen Docker; se descarga durante la instalación/actualización desde el mirror oficial de MCast, **alojado con autorización expresa de Thimeo** (verificación SHA-256 y respaldo al paquete oficial de Thimeo).
- Las funciones gratuitas de Stereo Tool funcionan sin clave; **el uso comercial o funciones avanzadas requieren una licencia oficial de Thimeo**.

- Sitio oficial y documentación: `https://mcast.com.br`
- Repositorio oficial: `https://github.com/rmacari/MCast`
- Imagen Docker oficial (GHCR): `ghcr.io/rmacari/mcast-release:latest`
