<script lang="ts">
    /**
     * Detalhe somente leitura da configuração cognitiva (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, que devolve o foco ao botão "Detalhes". Mostra o cadastro, as funções
     * com o peso e a parte de cada um e a trilha de auditoria.
     */
    import { tick, untrack } from 'svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { Auditoria, ConfiguracaoCognitiva } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        registro: ConfiguracaoCognitiva;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<ConfiguracaoCognitiva | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: ConfiguracaoCognitiva }>(config.apiUrl, config.sesskey,
                'configuracao_cognitiva_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'configuracao_cognitiva', itemid: registro.id }),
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

    function numero(valor: number): string {
        return valor.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    }
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-cc-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-cc-detalhe-titulo">{registro.title || 'Configuração cognitiva'}</h2>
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
            <h3 class="sys-cartao-titulo">Funções cognitivas ({detalhe.funcoes.length})</h3>
            {#if detalhe.funcoes.length === 0}
                <p class="sys-vazio">Nenhuma função na configuração.</p>
            {:else}
                <div class="gs-lista-tabela">
                    <Table striped={true} border={false} class="sys-tabela" aria-label="Funções da configuração">
                        <thead>
                            <tr>
                                <th scope="col">Função cognitiva</th>
                                <th scope="col" class="gs-num">Peso</th>
                                <th scope="col" class="gs-num">Parte</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each detalhe.funcoes as funcao (funcao.funcaoid)}
                                <TableBodyRow>
                                    <td>
                                        {funcao.sigla ? `${funcao.sigla} — ${funcao.title}` : funcao.title || `Função #${funcao.funcaoid}`}
                                        {#if funcao.arquivado}
                                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                        {/if}
                                    </td>
                                    <td class="gs-num">{numero(funcao.peso)}</td>
                                    <td class="gs-num">{numero(funcao.percentual)}%</td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}

            <AcordeaoDetalhe id="gs-detalhe-auditoria-configuracao" titulo="Trilha de auditoria" nivel={3}>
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
    .gs-num {
        text-align: right;
        white-space: nowrap;
    }
</style>
