<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { baixarArquivo, TIPO_CSV } from '../lib/arquivo';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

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
    let arrastando = $state(false);
    let entradaCsv: HTMLInputElement | undefined = $state();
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
        if (entradaCsv) entradaCsv.value = '';
    }

    function pedirImportacao(): void {
        if (ocupado || validas === 0) return;
        confirmacaoAberta = true;
    }

    function escolher(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        const arquivo = campo.files?.[0] ?? null;
        void receberArquivo(arquivo).finally(() => (campo.value = ''));
    }

    function sobreArrasto(evento: DragEvent): void {
        if (ocupado) return;
        evento.preventDefault();
        if (evento.dataTransfer) evento.dataTransfer.dropEffect = 'copy';
        arrastando = true;
    }

    function sairArrasto(evento: DragEvent): void {
        const area = evento.currentTarget as HTMLElement;
        if (evento.relatedTarget && area.contains(evento.relatedTarget as Node)) return;
        arrastando = false;
    }

    function soltarArrasto(evento: DragEvent): void {
        evento.preventDefault();
        arrastando = false;
        if (ocupado) return;
        const solto = evento.dataTransfer?.files?.[0] ?? null;
        if (!solto) return;
        void receberArquivo(solto);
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
            if (entradaCsv) entradaCsv.value = '';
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

    <label class="sys-label" for="gs-relacoes-csv">Arquivo CSV (relações das questões)</label>
    <div class="gs-upload-area" class:gs-upload-arrastando={arrastando} role="group"
        ondragover={sobreArrasto} ondragleave={sairArrasto} ondrop={soltarArrasto}>
        <input id="gs-relacoes-csv" class="sys-campo" type="file" accept=".csv,text/csv"
            bind:this={entradaCsv} onchange={escolher} disabled={ocupado || categoriaId <= 0} />
        <span class="sys-muted">ou arraste o arquivo até aqui</span>
    </div>

    <p class="sys-muted">
        Colunas: <code>questao;pergunta;tipo;situacao;funcoes;conteudos</code> — a questão pelo
        <strong>id</strong> (ou nome) da categoria, as funções pela sigla, código ou nome e os
        conteúdos curriculares pelo Título (ou <code>Título#id</code>), até 4 de cada, separados por
        <code>|</code>. Cada linha substitui as listas daquela questão; arquivo sem a coluna
        <code>conteudos</code> mantém os conteúdos já relacionados.
    </p>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if nomeArquivo}
        <p role="status">Prévia de {nomeArquivo}: {validas} linha(s) válida(s), {erros.length} com erro.</p>
    {/if}

    {#if amostra.length > 0}
        <div class="overflow-x-auto">
            <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Primeiras linhas do arquivo">
                <thead>
                    <tr>
                        <th scope="col">Linha</th>
                        {#each colunas as coluna (coluna)}
                            <th scope="col">{coluna}</th>
                        {/each}
                    </tr>
                </thead>
                <tbody>
                    {#each amostra as linha, i (i)}
                        <TableBodyRow>
                            <td>{i + 2}</td>
                            {#each linha as celula, j (j)}
                                <td>{celula}</td>
                            {/each}
                        </TableBodyRow>
                    {/each}
                </tbody>
            </Table>
        </div>
    {/if}

    {#if erros.length > 0}
        <ul class="gs-erros" aria-label="Erros da prévia">
            {#each erros as e, i (i)}
                <li>Linha {e.linha}: {e.erro}</li>
            {/each}
        </ul>
    {/if}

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
    .gs-upload-area {
        display: grid;
        gap: 0.35rem;
        padding: 0.35rem;
        border: 1px dashed transparent;
        border-radius: var(--sys-raio);
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .gs-upload-area.gs-upload-arrastando {
        border-color: var(--sys-dark);
        background: var(--color-base-200, var(--sys-fundo-subtil));
    }
    .gs-erros {
        display: grid;
        gap: 0.25rem;
        color: var(--color-error);
    }
</style>
