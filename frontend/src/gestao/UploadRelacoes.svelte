<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { baixarArquivo, TIPO_CSV } from '../lib/arquivo';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import EntradaCsv from './EntradaCsv.svelte';

    /**
     * Upload em massa das relações do classificador de itens avaliativos
     * (AGENTS.md §1/§16).
     *
     * O arquivo é o mesmo que o Exportar CSV devolve: uma linha por questão da
     * categoria, com as funções cognitivas. Cada linha substitui a lista daquela
     * questão, como o Salvar da tela.
     */
    let { config, aoErro, aoImportado }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoImportado: (mensagem: string) => void;
    } = $props();

    interface Categoria {
        id: number;
        name: string;
        bank: string | null;
        questioncount: number;
    }
    type Erro = { linha: number; erro: string };

    let categorias = $state<Categoria[]>([]);
    let categoriaId = $state(0);
    let conteudo = $state('');
    let nomeArquivo = $state('');
    let validas = $state(0);
    let erros = $state<Erro[]>([]);
    let amostra = $state<string[][]>([]);
    let colunas = $state<string[]>([]);
    let erro = $state('');
    let ocupado = $state(false);
    let processado: File | null = null;
    let confirmacaoAberta = $state(false);

    let bancos = $derived.by(() => {
        const mapa = new Map<string, Categoria[]>();
        for (const categoria of categorias) {
            const banco = categoria.bank || SEM_DATA;
            const lista = mapa.get(banco) ?? [];
            lista.push(categoria);
            mapa.set(banco, lista);
        }
        return Array.from(mapa.entries());
    });
    let categoriaAtual = $derived(categorias.find((categoria) => categoria.id === categoriaId) ?? null);

    onMount(async () => {
        const r = await operationApi<{ categorias: Categoria[] }>(
            config.apiUrl, config.sesskey, 'classificador_categorias');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        categorias = r.categorias ?? [];
    });

    /** Trocar de categoria invalida a prévia: o arquivo era de outra categoria. */
    function trocarCategoria(): void {
        conteudo = '';
        nomeArquivo = '';
        validas = 0;
        erros = [];
        amostra = [];
        colunas = [];
        erro = '';
        processado = null;
    }

    function pedirImportacao(): void {
        if (ocupado || validas === 0) return;
        confirmacaoAberta = true;
    }

    /** Lê o arquivo e faz a prévia no servidor, sem gravar nada. */
    async function receberArquivo(arquivo: File | null): Promise<void> {
        if (arquivo === processado) return;
        processado = arquivo;
        erro = '';
        validas = 0;
        erros = [];
        amostra = [];
        if (!arquivo) return;
        nomeArquivo = arquivo.name;
        conteudo = await arquivo.text();
        await previa();
    }

    async function previa(): Promise<void> {
        if (categoriaId <= 0) {
            erro = 'Selecione a categoria antes de enviar o arquivo.';
            return;
        }
        ocupado = true;
        const r = await operationApi<{ validas: number; erros: Erro[]; colunas: string[]; amostra: string[][] }>(
            config.apiUrl, config.sesskey, 'classificador_previa',
            { categoriaid: categoriaId, csv: conteudo });
        ocupado = false;
        if (r.ok) {
            validas = r.validas;
            erros = r.erros ?? [];
            colunas = r.colunas ?? [];
            amostra = r.amostra ?? [];
        } else {
            erro = r.error;
        }
    }

    /** Baixa o exemplo da categoria ativa: a primeira questão com as relações dela. */
    async function baixarModelo(): Promise<void> {
        if (categoriaId <= 0) {
            erro = 'Selecione a categoria para baixar o exemplo.';
            return;
        }
        const r = await operationApi<{ csv: string }>(config.apiUrl, config.sesskey,
            'classificador_modelo', { categoriaid: categoriaId });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        baixarArquivo('relacoes-itens-avaliativos.csv', r.csv, TIPO_CSV);
    }

    /** Importa as relações: a confirmação (§8) vem antes da gravação. */
    async function importar(): Promise<void> {
        confirmacaoAberta = false;
        ocupado = true;
        const r = await operationApi<{ importados: number; erros: Erro[] }>(
            config.apiUrl, config.sesskey, 'classificador_importar',
            { categoriaid: categoriaId, csv: conteudo });
        ocupado = false;
        if (r.ok) {
            aoImportado(`${r.importados} questão(ões) com as relações importadas.`);
            validas = 0;
            conteudo = '';
            nomeArquivo = '';
            amostra = [];
            colunas = [];
            erros = r.erros ?? [];
            processado = null;
        } else {
            erro = r.error;
        }
    }
</script>

<div class="gs-upload">
    <div class="gs-upload-filtro">
        <label class="sys-label" for="gs-relacao-categoria">Banco / categoria</label>
        <select id="gs-relacao-categoria" class="sys-selecao" bind:value={categoriaId}
            onchange={trocarCategoria} disabled={ocupado}>
            <option value={0}>Selecione uma categoria</option>
            {#each bancos as [banco, lista] (banco)}
                <optgroup label={banco}>
                    {#each lista as categoria (categoria.id)}
                        <option value={categoria.id}>{categoria.name} ({categoria.questioncount} questão(ões))</option>
                    {/each}
                </optgroup>
            {/each}
        </select>
        {#if categoriaAtual}
            <p class="sys-muted">
                Banco: <strong>{categoriaAtual.bank || SEM_DATA}</strong> · {categoriaAtual.questioncount} questão(ões).
            </p>
        {/if}
    </div>

    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={baixarModelo}
        disabled={ocupado || categoriaId <= 0}>
        Baixar arquivo de exemplo
    </button>

    <EntradaCsv id="gs-relacoes-csv" rotulo="Arquivo CSV (relações das questões)"
        desabilitado={ocupado || categoriaId <= 0} chave={categoriaId}
        {erro} {nomeArquivo} {validas} {erros} {colunas} {amostra} aoArquivo={receberArquivo}>
        {#snippet dica()}
            <p class="sys-muted">
                Colunas: <code>questao;pergunta;tipo;situacao;funcoes;conteudos</code> — a questão pelo
                <strong>id</strong> (ou nome) da categoria, as funções pela sigla, código ou nome e os
                conteúdos curriculares pelo Título (ou <code>Título#id</code>), até 4 de cada, separados por
                <code>|</code>. Cada linha substitui as listas daquela questão; arquivo sem a coluna
                <code>conteudos</code> mantém os conteúdos já relacionados.
            </p>
        {/snippet}
    </EntradaCsv>

    {#if validas > 0}
        <button type="button" class="sys-botao sys-botao-primario" onclick={pedirImportacao}
            disabled={ocupado} aria-busy={ocupado}>
            Importar {validas} linha(s)
        </button>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo="Importar relações"
    mensagem={`Confirmar a importação de ${validas} linha(s) em ${categoriaAtual?.name ?? 'categoria'}? As relações atuais dessas questões serão substituídas e a ação fica no histórico de auditoria.`}
    textoConfirmar="Importar"
    aoConfirmar={importar}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

<style>
    .gs-upload {
        display: grid;
        gap: 0.6rem;
    }
    .gs-upload-filtro {
        display: grid;
        gap: 0.3rem;
    }
</style>
