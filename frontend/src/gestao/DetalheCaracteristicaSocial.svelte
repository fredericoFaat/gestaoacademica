<script lang="ts">
    /**
     * Detalhe somente leitura da característica social (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, que devolve o foco ao botão "Detalhes". Mostra o cadastro, o uso nas
     * perguntas de formulário e a trilha de auditoria.
     */
    import { tick, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { Auditoria, CaracteristicaSocial } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        registro: CaracteristicaSocial;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<CaracteristicaSocial | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: CaracteristicaSocial }>(config.apiUrl, config.sesskey,
                'caracteristica_social_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'caracteristica_social', itemid: registro.id }),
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

    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
        untrack(carregar);
    });

</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-cs-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-cs-detalhe-titulo">{registro.title || 'Característica social'}</h2>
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
                <dd>{textoArquivado(detalhe.arquivado)}</dd>
                <dt>Criado em</dt>
                <dd>{detalhe.timecreated ? dataHora(detalhe.timecreated) : SEM_DATA}</dd>
                <dt>Alterado em</dt>
                <dd>{detalhe.timemodified ? dataHora(detalhe.timemodified) : SEM_DATA}</dd>
            </dl>

            <hr class="gs-detalhe-divisor" />
            <h3 class="sys-cartao-titulo">Uso nos formulários</h3>
            <p>
                {(detalhe.perguntas ?? 0) > 0
                    ? `Avaliada por ${detalhe.perguntas} pergunta(s) de escala das modalidades de formulário do tipo Enquete.`
                    : 'Nenhuma pergunta de formulário relaciona esta característica ainda.'}
            </p>

            <AcordeaoDetalhe id="gs-detalhe-auditoria-caracteristica" titulo="Trilha de auditoria" nivel={3}>
                {#if historico.length === 0}
                    <p class="sys-vazio">Nenhuma gravação registrada.</p>
                {:else}
                    <AuditoriaLista registros={historico} />
                {/if}
            </AcordeaoDetalhe>
        {/if}
    </div>
</div>

