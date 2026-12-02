<script lang="ts">
    /**
     * Entrada de arquivo CSV das importações em massa.
     *
     * O bloco — rótulo, área de escolha/arraste, mensagem de erro, resumo da
     * prévia, amostra das primeiras linhas e lista de erros — era o mesmo
     * markup copiado no Upload em massa das etapas e no upload das relações dos
     * itens avaliativos. A tela só passa o estado da prévia e recebe o arquivo
     * por `aoArquivo`; o arrasto e a limpeza do input ficam aqui.
     *
     * A exceção do §6 continua valendo: o CSV é importação em lote, não anexo,
     * então usa `input` nativo com `.sys-campo` (o `SeletorAnexo` é para anexo).
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    interface ErroPrevia {
        linha: number | string;
        erro: string;
    }

    let {
        id,
        rotulo,
        desabilitado = false,
        chave = '',
        erro = '',
        nomeArquivo = '',
        validas = 0,
        erros = [],
        colunas = [],
        amostra = [],
        aoArquivo,
        dica,
    }: {
        /** id do input nativo (o rótulo aponta para ele). */
        id: string;
        rotulo: string;
        desabilitado?: boolean;
        /** Troca de etapa/entidade: recria o input para não reaproveitar o arquivo. */
        chave?: string | number;
        erro?: string;
        nomeArquivo?: string;
        validas?: number;
        erros?: ErroPrevia[];
        colunas?: string[];
        amostra?: string[][];
        aoArquivo: (arquivo: File | null) => void;
        /** Observação entre a área e a prévia (formato esperado do arquivo). */
        dica?: import('svelte').Snippet;
    } = $props();

    let arrastando = $state(false);
    let entrada: HTMLInputElement | undefined = $state();

    function escolher(evento: Event): void {
        const arquivo = (evento.currentTarget as HTMLInputElement).files?.[0] ?? null;
        // O `value` volta a vazio para o mesmo arquivo poder ser escolhido de novo.
        if (entrada) {
            entrada.value = '';
        }
        aoArquivo(arquivo);
    }

    /** `dragleave` só encerra o realce ao sair da área, não ao passar pelos filhos. */
    function sairArrasto(evento: DragEvent): void {
        const destino = evento.relatedTarget as Node | null;
        if (destino && (evento.currentTarget as Node).contains(destino)) {
            return;
        }
        arrastando = false;
    }

    function sobreArrasto(evento: DragEvent): void {
        if (desabilitado) {
            return;
        }
        evento.preventDefault();
        arrastando = true;
    }

    function soltarArrasto(evento: DragEvent): void {
        evento.preventDefault();
        arrastando = false;
        if (desabilitado) {
            return;
        }
        // Texto, link ou outro conteúdo solto é ignorado, sem apagar a prévia atual.
        const arquivo = evento.dataTransfer?.files?.[0];
        if (arquivo) {
            aoArquivo(arquivo);
        }
    }
</script>

<label class="sys-label" for={id}>{rotulo}</label>
{#key chave}
    <div class="gs-upload-area" class:gs-upload-arrastando={arrastando} role="group"
        ondragover={sobreArrasto} ondragleave={sairArrasto} ondrop={soltarArrasto}>
        <input {id} class="sys-campo" type="file" accept=".csv,text/csv" bind:this={entrada}
            onchange={escolher} disabled={desabilitado} />
        <span class="sys-muted">ou arraste o arquivo até aqui</span>
    </div>
{/key}

{#if dica}
    {@render dica()}
{/if}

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
        <!-- Uma linha pode ter vários erros: a chave é a posição. -->
        {#each erros as e, i (i)}
            <li>Linha {e.linha}: {e.erro}</li>
        {/each}
    </ul>
{/if}

<style>
    /* Alvo de soltura do CSV: o input nativo continua visível e acessível. */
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
