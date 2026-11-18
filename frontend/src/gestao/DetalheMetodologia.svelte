<script lang="ts">
    /**
     * Detalhe somente leitura da metodologia didática (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, e devolve o foco ao botão "Detalhes" da lista. Mostra o cadastro e a
     * **imagem do passo a passo** em largura total — por isso o cadastro exige
     * 1200 × 675 px no mínimo: abaixo disso o texto fica borrado no painel.
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { Auditoria, Metodologia } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: Pick<Metodologia, 'id' | 'title'>;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<Metodologia | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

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
                <dt>Arquivado</dt>
                <dd>{textoArquivado((detalhe as { arquivado?: unknown }).arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{detalhe.timecreated ? dataHora(detalhe.timecreated) : SEM_DATA}</dd>
                <dt>Alterado em</dt>
                <dd>{detalhe.timemodified ? dataHora(detalhe.timemodified) : SEM_DATA}</dd>
            </dl>

            <h3 class="sys-cartao-titulo">Passo a passo</h3>
            {#if detalhe.imagemurl}
                <figure class="gs-metodologia-imagem">
                    <img src={detalhe.imagemurl} alt="Passo a passo da metodologia" />
                </figure>
            {:else}
                <p class="sys-vazio">
                    Sem imagem do passo a passo. Edite o registro para enviar uma.
                </p>
            {/if}

            <AcordeaoDetalhe id="gs-detalhe-auditoria-cadastro" titulo="Trilha de auditoria" nivel={3}>
                {#if historico.length === 0}
                    <p class="sys-vazio">Nenhuma gravação registrada.</p>
                {:else}
                    <AuditoriaLista registros={historico} />
                {/if}
            </AcordeaoDetalhe>
        {/if}
    </div>
</div>

<style>
    .gs-metodologia-imagem {
        margin: 0 0 1rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        padding: 0.5rem;
        overflow-x: auto;
    }

    /* Na largura útil do drawer (760px) a imagem aparece nítida e inteira. */
    .gs-metodologia-imagem :global(img) {
        display: block;
        width: 100%;
        height: auto;
        border-radius: calc(var(--sys-raio) - 0.25rem);
    }
</style>
