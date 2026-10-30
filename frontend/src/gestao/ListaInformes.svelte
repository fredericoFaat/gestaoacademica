<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { InformeResumo } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        /** Abre a etapa Informe com o registro carregado. */
        aoEditar: (informe: InformeResumo) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let informes = $state<InformeResumo[]>([]);
    let carregando = $state(true);
    // Exclusão só depois da confirmação; o registro guardado também nomeia o diálogo.
    let paraExcluir = $state<InformeResumo | null>(null);

    /** Carrega os informes encaminhados. */
    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ informes: InformeResumo[] }>(config.apiUrl, config.sesskey, 'informe_listar');
        carregando = false;
        if (r.ok) {
            informes = r.informes;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Exclui depois da confirmação; o anexo e o fluxo do informe saem junto. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Informe excluído.');
    }
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade="informe" {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if informes.length === 0}
        <p class="sys-vazio">Nenhum informe encaminhado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Cadastrados: Informe">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Modalidade de check-list</th>
                        <th scope="col">Descrição</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each informes as informe (informe.id)}
                        <tr>
                            <td>{informe.id}</td>
                            <td>{informe.code}</td>
                            <td>{informe.tipo}</td>
                            <td>
                                {#if informe.modalidadenome}
                                    {informe.modalidadenome}
                                {:else}
                                    <span class="sys-muted">{SEM_DATA}</span>
                                {/if}
                            </td>
                            <td>{informe.description || SEM_DATA}</td>
                            <td>
                                <span class={informe.arquivado ? 'sys-badge sys-badge-success' : 'sys-badge sys-badge-warning'}>
                                    {informe.arquivado ? 'Arquivado' : 'Em andamento'}
                                </span>
                                <div class="sys-muted">Enviado em {dataHora(informe.timecreated)}</div>
                            </td>
                            <td>
                                {#if informe.etapaatual}
                                    {informe.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    com {informe.etapaatual.usuario}
                                {:else}
                                    Fluxo concluído
                                {/if}
                            </td>
                            <td class="gs-acoes">
                                {#if informe.arquivo}
                                    <a class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs" href={informe.arquivo.url}>
                                        Abrir anexo<span class="sr-only"> {informe.arquivo.nome}</span>
                                    </a>
                                {:else}
                                    <span class="sys-muted">Sem anexo</span>
                                {/if}
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                    onclick={() => aoEditar(informe)}>
                                    Editar<span class="sr-only"> {informe.code}</span>
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                    onclick={() => (paraExcluir = informe)}>
                                    Excluir<span class="sr-only"> {informe.code}</span>
                                </button>
                            </td>
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir informe"
    mensagem={`Excluir o informe "${paraExcluir?.code ?? ''}"? O anexo, o fluxo, as caixas e os pareceres ligados a ele serão apagados. A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
