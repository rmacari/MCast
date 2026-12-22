# MCast

> **Idioma:** [English](README.md) | Português (BR)

O **MCast** é uma suíte open source e auto-hospedada de gestão de web rádios construída sobre o [AzuraCast](https://www.azuracast.com/) (Apache-2.0). Ele mantém 100% de compatibilidade com o AzuraCast e adiciona automação moderna de rádio, Locutores IA, Chat ao Vivo, Construtor de Site, Auto-Failover para Processador Externo e Rotação Ponderada pela Audiência.

---

## Recursos Exclusivos do MCast

- **Locutores IA & Automação de Rádio**
  - Geração de roteiros via **DeepSeek** e síntese de voz via **ElevenLabs** (incluindo **clonagem de voz direto no painel**), **Google Gemini TTS (30 vozes oficiais com gênero e estilo)** ou **OpenAI TTS**.
  - **Dicionário de Pronúncia:** regras personalizadas para nomes de artistas, cidades e siglas aplicadas antes do TTS, com teste de áudio em tempo real.
  - **Locutor IA fala a Hora Certa:** anúncio falado automático da hora exata pelo locutor escalado na virada da hora e em intervalos configuráveis.
  - **Beep na Hora Certa (Sinal Horário):** sinal sonoro / bip configurável disparado automaticamente na virada de cada hora.
  - **Intro e Outro de Playlists / Programas:** vinhetas automáticas de abertura (intro) e encerramento (outro) vinculadas a cada playlist ou programa montado.
  - **Detecção Automática e Manual de Intro (`intro_seconds`):** identifica a entrada do vocal para talkovers limpos na introdução das músicas, com fallback automático para **Music Bed (trilha de fundo)** quando a intro for menor que a fala.
  - **Boletins de Tempo & Trânsito ao vivo** priorizando as cidades dos ouvintes conectados, inclusão manual de falas e botão **Regerar** direto na fila.
  - **Modo Economia de Tokens:** pausa automaticamente a geração de falas IA quando não há ouvintes humanos reais conectados (filtrando bots por User-Agent, lista de IPs ignorados, tempo mínimo conectado e carência), com **despertar imediato** (fura-fila sem apagar nada) assim que o primeiro humano entra.
  - **Alerta de Falha no Dashboard:** aviso automático no topo do painel caso ocorram falhas seguidas de API/créditos de voz.
- **Falar no Ar (Live Talk-Over pelo Navegador)**
  - Entre ao vivo falando sobre a música direto do painel web com ducking automático — sem precisar de software externo (BUTT/OBS) e sem desligar o AutoDJ.
- **Fila Interativa ao Vivo & Interface Broadcast de Estúdio**
  - Substituição de qualquer música futura com 1 clique, prévia instantânea, inserção manual de locução/boletim e regeneração de falas IA direto na fila.
  - **Visual de Estúdio:** temas **Broadcast Light / Studio Dark**, contador regressivo grande dos últimos segundos da faixa no card *No Ar* e **VU Meter estéreo** integrado.
- **Busca de Capa Online & Formatação Inteligente de Metadados**
  - Busque e aplique capas de álbum direto no modal *Atualizar Metadados* (gravando direto no MP3 da biblioteca), além de limpeza e padronização automática de artista/título.
- **Chat ao Vivo Integrado & Moderação com IA**
  - Chat em tempo real com contas de ouvintes, reações, respostas, moderação/silenciamento, **moderação automática com IA** (DeepSeek) para chat e recados de pedidos, avatar padrão configurável pelo admin (prioridade: foto do usuário → Gravatar → imagem padrão) e **falas dos locutores IA sincronizadas com o ar** (+15s após ir ao ar), sem se intrometer em conversas entre ouvintes.
- **Termômetro Musical, Sugestões de Repertório & Rotação Ponderada**
  - Peso dinâmico (1 a 5) baseado no saldo líquido 👍/👎 dos ouvintes (sorteio ponderado no topo da janela `Shuffle` sem quebrar duplicatas nem horários), além de registro de buscas sem resultado nos pedidos e painel de sugestões *"Não encontrou sua música?"*.
- **Criação de Programas & Grade Automática no Site**
  - Crie **Programas Gravados** (episódios completos pré-gravados tocados no horário agendado) ou **Programas Montados** (combinando vinhetas de abertura/encerramento, fonte principal de músicas, playlists extras e inserções sincronizadas) direto na grade.
  - **Grade Automática no Website:** a página de programação do site público é gerada e atualizada automaticamente a partir dos programas criados na grade do MCast.
- **Construtor de Site da Estação & Blog com IA**
  - Site responsivo pronto com player ao vivo, grade automática, pedidos de música, chat público e blog da estação com função para **criar novos artigos baseados em outros artigos**, facilitando a publicação contínua de conteúdo novo.

---

## Processamento de Áudio & Integração Exclusiva com a Clive

O MCast conta com uma seção dedicada de **Processamento de Áudio Externo** projetada com integração especial ao serviço exclusivo da **Clive (Clive Audio Processor)**:

- **Loop ao Vivo sem Queda:** envia o feed bruto limpo (`/_processor_in`) para a **Clive** e chaveia ao vivo para o retorno processado sem desconectar nenhum ouvinte.
- **Auto-Failover Inteligente:** monitora a Clive continuamente e ativa Auto-Bypass para o processador interno em caso de falha; antes de voltar para a Clive, executa uma **sonda sustentada de 6 segundos** (taxa real + zero travamentos) e conta com detector anti-ping-pong (`Buffer emptied`) com espera automática.
- **Stereo Tool Nativo como Padrão/Fallback:** roda a biblioteca nativa da Thimeo (`libStereoTool_intel64.so`) em memória dentro do Liquidsoap para manter qualidade FM profissional mesmo em fallback, acompanhado de um painel integrado de **Diagnóstico de Rede**.

---

## Instalação Rápida (Docker)

```bash
mkdir -p /var/mcast && cd /var/mcast
curl -fsSL https://raw.githubusercontent.com/rmacari/MCast/main/docker.sh -o docker.sh
chmod +x docker.sh
./docker.sh install
```

## Migração do AzuraCast para o MCast

O MCast oferece **3 modos de migração** (suportando acervos de 50+ GB, múltiplas estações, playlists, horários, histórico e podcasts):

```bash
./docker.sh migrate-azuracast
```

1. **AzuraCast Local (mesmo servidor):** copia `media/`, `podcasts/` e `album_art/` direto entre volumes Docker e importa apenas o `dump.sql`.
2. **AzuraCast Remoto (outro servidor via SSH + `rsync`):** puxa o `dump.sql` por SSH e sincroniza os arquivos direto para o servidor novo sem baixar nada para o seu computador.
3. **Wizard Web (`/migrate`):** envie o backup `.zip` do AzuraCast direto pelo navegador.

Veja o guia completo em [docs/MIGRATION.md](docs/MIGRATION.md).

---

## Nota de Compatibilidade Interna

Para manter total compatibilidade com atualizações, plugins e migrações vindas do AzuraCast, o MCast preserva intencionalmente a estrutura interna de diretórios (`/var/azuracast/...`), o usuário de sistema (`azuracast`) e o comando CLI (`azuracast_cli`) dentro do container Docker, enquanto utiliza `/var/mcast` e a identidade visual do MCast no host e no painel web.

---

## Estação de Demonstração (`MCast Demo`)

Ao concluir uma instalação nova (sem migração), o instalador oferece **Criar uma estação de demonstração (`MCast Demo`)** — marcada por padrão e pulável (`MCAST_CREATE_DEMO=0`). Ela cria uma estação com 10 músicas instrumentais licenciadas sob **CC BY 4.0** (Kevin MacLeod — incompetech.com), AutoDJ ativo e sem vinhetas/TTS, exibindo os links de acesso após confirmar áudio decodificável no Icecast.

Os créditos completos por faixa, ISRC, fonte e licença CC BY 4.0 estão separados da licença do código em [resources/demo_audio/CREDITS.md](resources/demo_audio/CREDITS.md).

## Créditos & Licença

O MCast é baseado no **[AzuraCast](https://github.com/AzuraCast/AzuraCast)** e distribuído sob a **Licença Apache 2.0** (veja [LICENSE.md](LICENSE.md)).
- Repositório oficial: `https://github.com/rmacari/MCast`
- Imagem oficial (GHCR): `ghcr.io/rmacari/mcast-release:latest`
