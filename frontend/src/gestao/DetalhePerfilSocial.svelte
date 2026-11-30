<script lang="ts">
    /**
     * Detalhe somente leitura da perfil social (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, que devolve o foco ao botão "Detalhes". Mostra o cadastro, as características
     * com o peso e a parte de cada uma e a trilha de auditoria.
     */
    import { tick, untrack } from 'svelte';
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import AcordeaoDetalhe from '../lib/detalhe/AcordeaoDetalhe.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';
    import type { Auditoria, PerfilSocial } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        registro: PerfilSocial;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<PerfilSocial | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: PerfilSocial }>(config.apiUrl, config.sesskey,
                'perfil_social_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'perfil_social', itemid: registro.id }),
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

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-ps-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ps-detalhe-titulo">{registro.title || 'Perfil social'}</h2>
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
            <h3 class="sys-cartao-titulo">Características sociais ({detalhe.caracteristicas.length})</h3>
            {#if detalhe.caracteristicas.length === 0}
                <p class="sys-vazio">Nenhuma característica no perfil.</p>
            {:else}
                <div class="gs-lista-tabela">
                    <Table striped={true} border={false} class="sys-tabela" aria-label="Características do perfil">
                        <thead>
                            <tr>
                                <th scope="col">Característica social</th>
                                <th scope="col" class="gs-num">Peso</th>
                                <th scope="col" class="gs-num">Parte</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each detalhe.caracteristicas as item (item.caracteristicaid)}
                                <TableBodyRow>
                                    <td>
                                        {item.sigla ? `${item.sigla} — ${item.title}` : item.title || `Característica #${item.caracteristicaid}`}
                                        {#if item.arquivado}
                                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                                        {/if}
                                    </td>
                                    <td class="gs-num">{numero(item.peso)}</td>
                                    <td class="gs-num">{numero(item.percentual)}%</td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}

            <AcordeaoDetalhe id="gs-detalhe-auditoria-perfil-social" titulo="Trilha de auditoria" nivel={3}>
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
