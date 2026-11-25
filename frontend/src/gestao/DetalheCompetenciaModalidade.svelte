<script lang="ts">
    /**
     * Detalhe somente leitura da modalidade de competência (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, e devolve o foco ao botão "Detalhes" da lista. Mostra o cadastro e a
     * trilha de auditoria do registro.
     */
    import { tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { Auditoria, CompetenciaModalidade } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: CompetenciaModalidade;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<CompetenciaModalidade | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: CompetenciaModalidade }>(config.apiUrl, config.sesskey,
                'competencia_modalidade_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'competencia_modalidade', itemid: registro.id }),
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
        untrack(carregar);
    });
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-cm-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-cm-detalhe-titulo">{registro.title || 'Modalidade de competência'}</h2>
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
                <dt>Sigla</dt>
                <dd>{detalhe.sigla || SEM_DATA}</dd>
                <dt>Descrição</dt>
                <dd>{detalhe.description || SEM_DATA}</dd>
                <dt>Arquivado</dt>
                <dd>{textoArquivado((detalhe as { arquivado?: unknown }).arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{detalhe.timecreated ? dataHora(detalhe.timecreated) : SEM_DATA}</dd>
                <dt>Alterado em</dt>
                <dd>{detalhe.timemodified ? dataHora(detalhe.timemodified) : SEM_DATA}</dd>
            </dl>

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
