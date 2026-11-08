<script lang="ts">
    /**
     * Detalhe somente leitura da metodologia didática (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, e devolve o foco ao botão "Detalhes" da lista. Mostra o cadastro e o
     * **passo a passo renderizado** — filtrado pela mesma allow-list da prévia e
     * da gravação (`htmlSeguro.ts`), para o registro antigo não trazer markup que
     * a tela não aceita mais.
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { sanitizarHtml } from './htmlSeguro';
    import type { Auditoria, Metodologia } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: Metodologia;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<Metodologia | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    /** Passo a passo já filtrado, com o que a allow-list retirou. */
    let passos = $derived(sanitizarHtml(detalhe?.passos ?? ''));

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: Metodologia }>(config.apiUrl, config.sesskey,
                'metodologia_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'metodologia', itemid: registro.id }),
        ]);
        carregando = false;
        if (resposta.ok) {
            detalhe = resposta.registro;
        } else {
            erro = resposta.error;
        }
        if (respostaHistorico.ok) {
            historico = respostaHistorico.registros;
        }
    }

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
        void carregar();
    });
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-md-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-md-detalhe-titulo">{registro.title || 'Metodologia didática'}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-painel-corpo gs-detalhe" aria-busy={carregando}>
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {:else if carregando}
            <p class="sys-muted" role="status">Carregando…</p>
        {:else if detalhe}
            <dl>
                <dt>Título</dt>
                <dd>{detalhe.title || SEM_DATA}</dd>
                <dt>Descrição</dt>
                <dd>{detalhe.description || SEM_DATA}</dd>
                <dt>Sigla</dt>
                <dd>{detalhe.sigla || SEM_DATA}</dd>
                <dt>Criado em</dt>
                <dd>{detalhe.timecreated ? dataHora(detalhe.timecreated) : SEM_DATA}</dd>
                <dt>Alterado em</dt>
                <dd>{detalhe.timemodified ? dataHora(detalhe.timemodified) : SEM_DATA}</dd>
            </dl>

            <h3 class="sys-cartao-titulo">Passo a passo</h3>
            {#if passos.removidos.length > 0}
                <!-- Registro antigo gravado antes do filtro: a tela mostra o que a
                     allow-list mantém e avisa o que ficou de fora. -->
                <Alerta tom="aviso" papel="status">
                    O passo a passo gravado trazia {passos.removidos.join(', ')}, que não é
                    exibido. Salvar o registro de novo grava o conteúdo já filtrado.
                </Alerta>
            {/if}
            {#if passos.html.trim()}
                <div class="gs-metodologia-passos" role="region" aria-label="Passo a passo da metodologia">
                    {@html passos.html}
                </div>
            {:else}
                <p class="sys-vazio">Sem passo a passo cadastrado.</p>
            {/if}

            <h3 class="sys-cartao-titulo">Histórico</h3>
            {#if historico.length === 0}
                <p class="sys-vazio">Nenhuma gravação registrada.</p>
            {:else}
                <AuditoriaLista registros={historico} />
            {/if}
        {/if}
    </div>
</div>

<style>
    .gs-metodologia-passos {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        padding: 0.85rem;
        margin: 0 0 1rem;
        overflow-x: auto;
        color: var(--sys-texto);
    }

    .gs-metodologia-passos :global(p) {
        margin: 0 0 0.5rem;
    }

    .gs-metodologia-passos :global(ul),
    .gs-metodologia-passos :global(ol) {
        margin: 0 0 0.5rem 1.25rem;
        padding-left: 0;
    }

    .gs-metodologia-passos :global(ul) {
        list-style: disc;
    }

    .gs-metodologia-passos :global(ol) {
        list-style: decimal;
    }

    .gs-metodologia-passos :global(li) {
        margin: 0 0 0.25rem;
    }

    .gs-metodologia-passos :global(h1),
    .gs-metodologia-passos :global(h2),
    .gs-metodologia-passos :global(h3) {
        margin: 0 0 0.5rem;
        font-weight: 650;
    }

    .gs-metodologia-passos :global(a) {
        color: var(--sys-brand);
        text-decoration: underline;
    }
</style>
