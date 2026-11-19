<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Detalhe somente leitura do diário de rotina (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App. Mostra a modalidade de fluxo, o curso acadêmico, os registros e o
     * fluxo (etapas e responsáveis).
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import { rotuloSituacaoEtapa, rotuloTipoEtapa } from '../lib/fluxo';
    import type { DetalheRotina, RotinaResumo } from '../lib/types';
    import RegistrosRotina from '../lib/RegistrosRotina.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: RotinaResumo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRotina | null>(null);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registro: DetalheRotina }>(
            config.apiUrl, config.sesskey, 'rotina_detalhar', { id: registro.id },
        );
        carregando = false;
        if (r.ok) {
            detalhe = r.registro;
        } else {
            erro = r.error;
        }
    }

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
        void carregar();
    });
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-rt-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-rt-detalhe-titulo">Diário de rotina {registro.title}</h2>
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
                <dd>{detalhe.title}</dd>
                <dt>Modalidade de fluxo</dt>
                <dd>{detalhe.tiponome || SEM_DATA}</dd>
                <dt>Curso acadêmico</dt>
                <dd>{detalhe.cursonome || SEM_DATA}</dd>
                <dt>Situação</dt>
                <dd>
                    <Selo tom={detalhe.arquivadaem > 0 ? 'sucesso' : 'aviso'}>
                        {detalhe.arquivadaem > 0 ? 'Arquivado' : 'Em andamento'}
                    </Selo>
                </dd>
                <dt>Enviado em</dt>
                <dd>{dataHora(detalhe.timecreated)}</dd>
            </dl>

            <h3 class="sys-cartao-titulo">Registros ({detalhe.registros.length})</h3>
            <RegistrosRotina registros={detalhe.registros} dias={detalhe.dias ?? []} />

            <h3 class="sys-cartao-titulo">Fluxo</h3>
            {#if (detalhe.etapas ?? []).length === 0}
                <p class="sys-vazio">O diário ainda não foi encaminhado.</p>
            {:else}
                <div class="overflow-x-auto">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Etapas do fluxo do diário de rotina">
                        <thead>
                            <tr>
                                <th scope="col">Ordem</th>
                                <th scope="col">Tipo</th>
                                <th scope="col">Responsável</th>
                                <th scope="col">Situação</th>
                                <th scope="col">Concluída em</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each detalhe.etapas ?? [] as etapa (etapa.id)}
                                <TableBodyRow>
                                    <td>{etapa.ordem}</td>
                                    <td>{rotuloTipoEtapa(etapa.tipo)}</td>
                                    <td>{etapa.usuario || SEM_DATA}</td>
                                    <td>{rotuloSituacaoEtapa(etapa.situacao)}</td>
                                    <td>{etapa.timeconcluida ? dataHora(etapa.timeconcluida) : SEM_DATA}</td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}
        {/if}
    </div>
</div>
