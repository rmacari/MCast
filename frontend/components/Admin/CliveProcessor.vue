<template>
    <section
        class="card"
        role="region"
        aria-labelledby="hdr_clive_processor"
    >
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h2
                id="hdr_clive_processor"
                class="card-title mb-0"
            >
                {{ $gettext('Clive Audio Processor') }}
            </h2>
            <span
                class="badge rounded-pill"
                style="background: var(--mc-primary-soft); color: var(--mc-primary);"
            >
                {{ $gettext('Integração Nativa MCast') }}
            </span>
        </div>

        <div class="card-body d-flex flex-column gap-4">
            <div class="d-flex flex-wrap align-items-center gap-4">
                <img
                    :src="'/static/img/clive-processor.webp?v=3'"
                    alt="Powered by Clive Audio Processor"
                    class="rounded-3 border flex-shrink-0"
                    style="width: 148px; height: 148px; object-fit: cover; border-color: var(--mc-border) !important;"
                >
                <div class="flex-grow-1" style="min-width: 260px;">
                    <h3 class="h5 fw-bold mb-2">
                        {{ $gettext('Processamento de Áudio Broadcast em Tempo Real para Webrádios') }}
                    </h3>
                    <p class="text-body-secondary mb-2" style="line-height: 1.6;">
                        {{
                            $gettext(
                                'O Clive Audio Processor é um serviço online de processamento de áudio em tempo real desenvolvido especialmente para webrádios. Com tecnologia própria de dinâmica e acabamento broadcast, o Clive enriquece o sinal da sua emissora ao vivo e entrega aos ouvintes um som mais encorpado, equilibrado e com qualidade profissional de estúdio — sem exigir equipamentos físicos ou instalação local.'
                            )
                        }}
                    </p>
                    <p class="text-body-secondary mb-0" style="line-height: 1.6;">
                        <strong>{{ $gettext('Nativamente integrado ao MCast:') }}</strong>
                        {{
                            $gettext(
                                'não é necessário instalar binários neste servidor. A ativação é feita individualmente em cada rádio, com troca ao vivo sem derrubar ouvintes e fallback automático de segurança.'
                            )
                        }}
                    </p>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <div
                        class="p-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
                    >
                        <div class="fw-bold small mb-1">1. {{ $gettext('Contrate a Assinatura') }}</div>
                        <div class="small text-body-secondary">
                            {{ $gettext('Entre em contato com a equipe da Clive para ativar sua assinatura e receber a URL exclusiva de retorno da emissora.') }}
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div
                        class="p-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
                    >
                        <div class="fw-bold small mb-1">2. {{ $gettext('Configure na Estação') }}</div>
                        <div class="small text-body-secondary">
                            {{ $gettext('Acesse o painel da rádio desejada em Processador de Áudio › Clive Audio Processor e cole a URL de retorno.') }}
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div
                        class="p-3 rounded-3 border h-100"
                        style="background: var(--mc-surface-alt, rgba(148,163,184,0.06)); border-color: var(--mc-border) !important;"
                    >
                        <div class="fw-bold small mb-1">3. {{ $gettext('Ligue ao Vivo (Zero-Drop)') }}</div>
                        <div class="small text-body-secondary">
                            {{ $gettext('Após o reinício inicial, você pode ligar, desligar ou trocar o retorno ao vivo preservando os metadados e sem desconectar ouvintes.') }}
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <a
                    href="https://www.clivetech.com.br/"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="btn btn-primary fw-semibold"
                >
                    {{ $gettext('Solicitar Assinatura Clive ↗') }}
                </a>
                <router-link
                    :to="{ name: 'admin:stations:index' }"
                    class="btn btn-outline-secondary fw-semibold"
                >
                    {{ $gettext('Ir para Estações') }}
                </router-link>
            </div>
        </div>
    </section>
</template>

<script setup lang="ts">
</script>
