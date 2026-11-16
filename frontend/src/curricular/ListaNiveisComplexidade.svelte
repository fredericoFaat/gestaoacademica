<script lang="ts">
    import { TableBodyRow } from 'flowbite-svelte';
    /**
     * Níveis de complexidade cadastrados, embutidos no fim do Novo (§13).
     *
     * Mesmo desenho das demais listas: casca paginada de 5 em 5
     * (`lib/ListaPaginada.svelte`), Editar (abre o formulário com o registro) e
     * Excluir com confirmação. O Exportar CSV (entidade `nivel_complexidade`)
     * fica acima da lista, no App; não há exclusão em lote.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaPaginada from '../lib/ListaPaginada.svelte';
    import type { NivelComplexidade } from './types';

    let {
        config,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
    }: {
        config: ConfigApp;
        versao?: number;
        aoEditar: (registro: NivelComplexidade) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    let registros = $state<NivelComplexidade[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<NivelComplexidade | null>(null);

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registros: NivelComplexidade[] }>(config.apiUrl, config.sesskey,
            'nivel_complexidade_listar');
        carregando = false;
        if (r.ok) {
            registros = r.registros ?? [];
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });

    /** Resumo da ordem: "1. CAL (3) · 2. ALG (5)…", pela sigla quando houver. */
    function resumoOrdem(registro: NivelComplexidade): string {
        if (registro.itens.length === 0) {
            return SEM_DATA;
        }
        return registro.itens
            .map((item, indice) => `${indice + 1}. ${item.sigla || item.title} (${item.nivel})`)
            .join(' · ');
    }

    async function excluir(): Promise<void> {
        if (!paraExcluir) return;
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'nivel_complexidade_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSucesso('Nível de complexidade excluído.');
    }
</script>

<ListaPaginada
    {config}
    ariaLabel="Cadastrados: Nível de complexidade"
    rotulo="níveis de complexidade"
    {carregando}
    total={registros.length}
    itens={registros}
    colspan={6}
    chave={versao}
    vazio="Nenhum nível de complexidade cadastrado."
    {aoErro}
    {aoSucesso}
>
    {#snippet cabecalho()}
        <tr>
            <th scope="col">ID</th>
            <th scope="col">Título</th>
            <th scope="col">Curso</th>
            <th scope="col">Unidades didáticas (nível)</th>
            <th scope="col">Atualizado em</th>
            <th scope="col"><span class="sys-muted">Ações</span></th>
        </tr>
    {/snippet}

    {#snippet linha(registro)}
        <TableBodyRow>
            <td><code>{registro.id}</code></td>
            <td>{registro.title}</td>
            <td>{registro.curso || SEM_DATA}</td>
            <td>{resumoOrdem(registro)}</td>
            <td>{dataHora(registro.timemodified)}</td>
            <td class="gs-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                    onclick={() => aoEditar(registro)}>
                    Editar<span class="sr-only"> {registro.title}</span>
                </button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                    onclick={() => (paraExcluir = registro)}>
                    Excluir<span class="sr-only"> {registro.title}</span>
                </button>
            </td>
        </TableBodyRow>
    {/snippet}
</ListaPaginada>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir nível de complexidade"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
