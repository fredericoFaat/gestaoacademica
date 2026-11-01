<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Cadastrados do atalho "Diário de instrução" (§11).
     *
     * Mesmo desenho das demais listas: Detalhes (somente leitura) e Excluir com
     * confirmação. O diário não tem edição: só descrição, observação e fatos
     * observados são informados na montagem.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { DiarioResumo } from './types';

    let {
        config,
        versao = 0,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        versao?: number;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: DiarioResumo, gatilho: HTMLElement) => void;
    } = $props();

    let registros = $state<DiarioResumo[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<DiarioResumo | null>(null);

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: DiarioResumo[] }>(
            config.apiUrl, config.sesskey, 'diario_listar',
        );
        carregando = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Diário de instrução excluído.');
    }
</script>

<div aria-busy={carregando}>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if registros.length === 0}
        <p class="sys-vazio">Nenhum diário de instrução encaminhado.</p>
    {:else}
        <div class="overflow-x-auto">
            <table class="sys-tabela" aria-label="Cadastrados: Diário de instrução">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Título</th>
                        <th scope="col">Modalidade de fluxo</th>
                        <th scope="col">Curso</th>
                        <th scope="col">Discentes</th>
                        <th scope="col">Situação</th>
                        <th scope="col">Etapa atual</th>
                        <th scope="col">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    {#each registros as registro (registro.id)}
                        <tr>
                            <td>{registro.id}</td>
                            <td>{registro.title}</td>
                            <td>{registro.tiponome || SEM_DATA}</td>
                            <td>{registro.cursonome || SEM_DATA}</td>
                            <td>{registro.estudantes}</td>
                            <td>
                                <Selo tom={registro.arquivado ? 'sucesso' : 'aviso'}>
                                    {registro.arquivado ? 'Arquivado' : 'Em andamento'}
                                </Selo>
                                <div class="sys-muted">Enviado em {dataHora(registro.timecreated)}</div>
                            </td>
                            <td>
                                {#if registro.etapaatual}
                                    {registro.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    com {registro.etapaatual.usuario}
                                {:else}
                                    Fluxo concluído
                                {/if}
                            </td>
                            <td class="gs-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-primario sys-botao-xs"
                                    onclick={(e) => aoDetalhar(registro, e.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> {registro.title}</span>
                                </button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                    onclick={() => (paraExcluir = registro)}>
                                    Excluir<span class="sr-only"> {registro.title}</span>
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
    titulo="Excluir diário de instrução"
    mensagem={`Excluir o diário "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
