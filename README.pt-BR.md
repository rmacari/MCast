# MCast

> **Idioma:** [English](README.md) | Português (BR) | [Español](README.es.md)

O **MCast** é uma suíte open-source e auto-hospedada de gerenciamento de web rádio construída sobre o [AzuraCast](https://www.azuracast.com/) (GNU AGPL-3.0). Mantém 100% de compatibilidade com o AzuraCast, adicionando interface moderna de estúdio, processamento FM pronto no primeiro boot, Locutores IA, Chat ao Vivo, Construtor de Site da Estação, Auto-Failover para processador externo, Rotação Ponderada pela Audiência e Migração em Staging Paralelo Zero-Downtime.

---

## MCast vs AzuraCast — Comparativo Direto

| Recurso | MCast | AzuraCast |
| --- | :---: | :---: |
| Interface de estúdio (`Broadcast Light`, `Studio Dark`, `Midnight Neon`) + VU Meter estéreo 60fps | ✅ | — |
| Stereo Tool pré-instalado e ativado com preset FM calibrado (`mcast-default.sts`) no 1º boot + badge Ao Vivo | ✅ | — |
| Locutores IA nativos (ElevenLabs + clonagem no painel, Gemini 30 vozes, OpenAI, DeepSeek) | ✅ | — |
| Hub de Conteúdo IA (notícias, curiosidades musicais, trivia cultural, clima e trânsito das cidades conectadas) | ✅ | — |
| Modo Economia de Tokens (ignora bots, IPs internos e VU Meter) + fala de despertar instantânea para o 1º ouvinte | ✅ | — |
| Falar no Ar no navegador (microfone ao vivo com ducking automático, sem BUTT/OBS) | ✅ | — |
| Chat Público ao Vivo com contas, reações, moderação IA e locutor IA sincronizado com o delay do ar | ✅ | — |
| Programas Gravados e Compostos + Grade sincronizada automaticamente no site público | ✅ | — |
| Bipe de Hora Certa + Intro/Outro automáticos + Margem configurável de virada de programa (1–5 min) | ✅ | — |
| Flag dedicada de Vinheta (`is_jingle`) + fila interativa com substituição em 1 clique | ✅ | — |
| Termômetro Musical (Likes/Dislikes ponderando rotação) + caixa de sugestões de ouvintes | ✅ | — |
| Construtor de Site (12 temas) + Blog IA + Importador WordPress + embed automático YouTube/Vimeo | ✅ | — |
| Busca online de capas salvando direto na tag ID3 do MP3 + formatador inteligente de metadados | ✅ | — |
| Exibição opcional de Próxima Música (DMCA-safe) + toggles para ocultar Podcasts / Grupos / Master Me | ✅ | — |
| Clive Audio Processor nativo (portas `+500` no Docker, zero `iptables`) + Auto-Failover com probe de 6s | ✅ | — |
| Integração com Google Drive + painel de Diagnóstico de Rede em 1 clique | ✅ | — |
| Migração do AzuraCast em 3 modos (Local, Remota SSH+rsync 50+ GB, Web) + Staging Paralelo Zero-Downtime | ✅ | — |
| Segurança endurecida (sem container externo com `docker.sock`) + tradução completa EN / PT-BR / ES | ✅ | — |

---

## Principais Diferenciais Além do AzuraCast

- **Som de FM já no 1º Minuto (Stereo Tool + Clive Audio Processor)**
  - **Stereo Tool Automático:** instalação e atualização baixam automaticamente o binário oficial verificado (SHA-256) e aplicam o preset FM calibrado `mcast-default.sts` antes do Liquidsoap iniciar — zero restart extra e indicador **Stereo Tool On/Off** ao vivo no painel.
  - **Integração Exclusiva com Clive Audio Processor:** envia feed bruto limpo (`/_processor_in`) em portas dedicadas `+500` já expostas no Docker oficial (zero `iptables`, preservando IPs reais dos ouvintes no MyTuner e relatórios) e chaveia ao vivo sem desconectar ouvintes. O Auto-Failover executa **probe contínuo de 6 segundos**, proteção anti-ping-pong (`Buffer emptied`) e recuperação imediata no teste manual de rede.
  - **Controle granular de Master Me:** toggle global e por estação para ativar ou ocultar `master_me`.
- **Locutores IA & Automação Editorial**
  - Roteiros via **DeepSeek** e síntese via **ElevenLabs** (com **clonagem de voz no painel**), **Google Gemini TTS (30 vozes oficiais)** ou **OpenAI TTS**.
  - **Hub de Conteúdo IA:** notícias, curiosidades musicais, cultura/trivia e **boletins de Clima e Trânsito** priorizados pelas cidades dos ouvintes conectados.
  - **Dicionário de Pronúncia**, **Hora Certa falada**, **Bipe Horário**, e **Detecção automática/manual de intro (`intro_seconds`)** com **Cama Musical (Music Bed)**.
  - **Modo Economia de Tokens:** pausa a geração quando não há ouvintes humanos reais (filtrando bots, IPs customizados, IPs internos/servidor e clientes do VU Meter), com **fala de despertar instantânea** assim que o primeiro humano conecta.
  - **Alertas de falha no dashboard:** banner automático em caso de falhas consecutivas de API/TTS.
- **Programas, Grade Pontual & AutoDJ Inteligente**
  - **Programas Gravados e Compostos:** combine vinhetas de abertura/encerramento (`Intro / Outro`), fontes musicais principais, playlists extras e inserções sincronizadas — gerando a grade do site público automaticamente.
  - **Margem configurável de Virada de Programa (1–5 min):** impede que o AutoDJ puxe uma música longa no `:59` e garante a saída pontual do encerramento, respeitando vinhetas (`is_jingle`).
  - **Próxima Música DMCA-Safe & Módulos Limpos:** controle por estação (desligado por padrão) para exibir a próxima faixa no Player Público e no Site, além de toggles para ocultar Podcasts, Grupos de Playlists e Master Me.
- **Estúdio Ao Vivo no Navegador & Engajamento**
  - **Falar no Ar (`Talk-Over`):** microfone ao vivo pelo navegador com *ducking* automático — sem BUTT/OBS e sem derrubar o AutoDJ.
  - **Interface de Estúdio:** 3 temas (`Broadcast Light`, `Studio Dark`, `Midnight Neon`), **VU Meter estéreo 60fps**, contador regressivo gigante, substituição de faixas na fila em 1 clique e busca online de capas gravando direto na tag ID3 do MP3.
  - **Chat Público ao Vivo & Moderação IA:** contas, reações, respostas, avatar customizável, moderação via DeepSeek e falas do locutor IA sincronizadas com o delay do ar.
  - **Termômetro Musical & Rotação Ponderada:** pesos dinâmicos de 1 a 5 guiados pelos 👍/👎 dos ouvintes + caixa de sugestões de repertório.
  - **Site da Estação (12 Temas) & Blog IA:** site responsivo com player, grade automática, pedidos, chat, **Importador WordPress**, **embeds automáticos 16:9 de YouTube/Vimeo** e capas geradas por IA.
- **Nuvem, Diagnóstico & Segurança**
  - Suporte nativo a **Google Drive**, **Diagnóstico de Rede** em 1 clique, canal único de release estável e remoção do container externo com acesso ao `docker.sock`.

---

## Instalação Rápida (Docker)

```bash
mkdir -p /var/mcast && cd /var/mcast
curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/docker.sh -o docker.sh
chmod +x docker.sh
./docker.sh install
```

## Migrando do AzuraCast (Staging Zero-Downtime)

O MCast oferece **3 modos de migração** (incluindo acervos de 50+ GB, múltiplas estações, playlists, horários, histórico e podcasts) com **staging paralelo** e checklist de cutover validado:

```bash
./docker.sh migrate-azuracast
```

1. **AzuraCast Local (mesmo servidor):** copia `media/`, `podcasts/` e `album_art/` diretamente entre volumes Docker e importa o dump SQL.
2. **AzuraCast Remoto (outro servidor via SSH + `rsync`):** puxa o dump SQL por SSH e sincroniza a mídia diretamente sem baixar para o seu computador.
3. **Wizard Web (`/migrate`):** envie o backup `.zip` do AzuraCast direto pelo navegador.

Veja o guia completo em [docs/MIGRATION.md](docs/MIGRATION.md).

---

## Estação Demo (`MCast Demo`) & Compatibilidade

- Instalações novas oferecem opcionalmente a estação **`MCast Demo`** com 10 faixas instrumentais **CC BY 4.0** (ver [resources/demo_audio/CREDITS.md](resources/demo_audio/CREDITS.md)) validadas no Icecast.
- Dentro do Docker, o MCast preserva intencionalmente `/var/azuracast/...`, o usuário `azuracast` e `azuracast_cli` para total compatibilidade com o AzuraCast.

## Créditos & Licença

O MCast é orgulhosamente baseado no **[AzuraCast](https://github.com/AzuraCast/AzuraCast)** e distribuído sob a licença **GNU Affero General Public License v3.0 (AGPL-3.0)** (ver [LICENSE.md](LICENSE.md)).

### Aviso de Licença de Terceiros (Thimeo Stereo Tool)

- O **[Stereo Tool](https://www.thimeo.com/stereo-tool/)** é um software proprietário da **Thimeo Audio Technology** e **não** é regido pela licença GNU AGPL-3.0.
- A biblioteca compartilhada (`libStereoTool_intel64.so`) **não** está embutida neste repositório nem na imagem Docker; ela é baixada durante a instalação/atualização a partir do mirror oficial do MCast, **hospedado com autorização expressa da Thimeo** (com verificação SHA-256 e fallback para o pacote oficial da Thimeo).
- Os recursos gratuitos do Stereo Tool funcionam sem chave; **o uso comercial ou de recursos avançados exige uma licença oficial da Thimeo**.

- Site oficial e documentação: `https://mcast.com.br`
- Repositório oficial: `https://github.com/rmacari/MCast`
- Imagem Docker oficial (GHCR): `ghcr.io/rmacari/mcast-release:latest`
