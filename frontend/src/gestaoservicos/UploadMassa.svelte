<script lang="ts">
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { EntidadeCsv } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let { config, entidade, aoImportado }: {
        config: ConfigApp;
        entidade: EntidadeCsv;
        aoImportado: (mensagem: string) => void;
    } = $props();

    // Nome da etapa como aparece no fluxo, para o rótulo do arquivo e da confirmação.
    const rotulos: Record<EntidadeCsv, string> = {
        grupo: 'Grupo',
        turma: 'Turma',
        subturma: 'Subturma',
        tipo: 'Tipo de enquete',
        modelo: 'Modelo de enquete',
        enquete: 'Enquete',
        cargo: 'Cargo',
        setor: 'Setor',
        vinculo: 'Vínculo',
    };

    type Erro = { linha: number; erro: string };

    let conteudo = $state('');
    let nomeArquivo = $state('');
    let validas = $state(0);
    let erros = $state<Erro[]>([]);
    // Primeiras linhas de dados do arquivo, para a prévia (até 5).
    let amostra = $state<string[][]>([]);
    // Cabeçalho do arquivo enviado, devolvido pela prévia: cada etapa tem as suas colunas.
    let colunas = $state<string[]>([]);
    let erro = $state('');
    let ocupado = $state(false);
    // A importação é uma gravação em massa: confirma antes, como todo Salvar (§8).
    let confirmacaoAberta = $state(false);

    // Trocar de etapa invalida a prévia: o arquivo carregado era de outra entidade.
    $effect(() => {
        void entidade;
        conteudo = '';
        nomeArquivo = '';
        validas = 0;
        erros = [];
        amostra = [];
        colunas = [];
        erro = '';
    });

    /** Abre a confirmação da importação; nada é gravado antes do aceite. */
    function pedirImportacao(): void {
        if (ocupado) return;
        confirmacaoAberta = true;
    }

    /** Lê o arquivo escolhido e faz a prévia no servidor, sem gravar nada. */
    async function escolher(evento: Event): Promise<void> {
        const arquivo = (evento.currentTarget as HTMLInputElement).files?.[0];
        erro = '';
        validas = 0;
        erros = [];
        if (!arquivo) return;
        nomeArquivo = arquivo.name;
        conteudo = await arquivo.text();
        await previa();
    }

    async function previa(): Promise<void> {
        ocupado = true;
        const r = await operationApi<{ validas: number; erros: Erro[]; colunas: string[]; amostra: string[][] }>(
            config.apiUrl, config.sesskey, 'previa', { entidade, csv: conteudo },
        );
        ocupado = false;
        if (r.ok) {
            validas = r.validas;
            erros = r.erros;
            colunas = r.colunas;
            amostra = r.amostra;
        } else {
            erro = r.error;
        }
    }

    /** Baixa o arquivo de exemplo da etapa ativa, no mesmo formato que a importação aceita. */
    async function baixarModelo(): Promise<void> {
        const r = await operationApi<{ csv: string }>(config.apiUrl, config.sesskey, 'modelo', { entidade });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const url = URL.createObjectURL(new Blob([r.csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = `modelo-${entidade}.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }

    /** Importa só as linhas válidas da etapa ativa. */
    async function importar(): Promise<void> {
        ocupado = true;
        const r = await operationApi<{ importados: number; erros: Erro[] }>(config.apiUrl, config.sesskey, 'importar', {
            entidade,
            csv: conteudo,
        });
        ocupado = false;
        if (r.ok) {
            aoImportado(`${r.importados} registro(s) importado(s).`);
            conteudo = '';
            nomeArquivo = '';
            validas = 0;
            amostra = [];
            colunas = [];
            erros = r.erros;
        } else {
            erro = r.error;
        }
    }
</script>

<div class="gs-upload">
    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={baixarModelo} disabled={ocupado}>
        Baixar arquivo de exemplo
    </button>

    <label class="sys-label" for="gs-csv">Arquivo CSV ({rotulos[entidade]})</label>
    {#key entidade}
        <input id="gs-csv" class="sys-input" type="file" accept=".csv,text/csv" onchange={escolher} disabled={ocupado} />
    {/key}

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if nomeArquivo}
        <p role="status">Prévia de {nomeArquivo}: {validas} linha(s) válida(s), {erros.length} com erro.</p>
    {/if}

    {#if amostra.length > 0}
        <div class="overflow-x-auto">
            <table class="sys-table" aria-label="Primeiras linhas do arquivo">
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
                        <tr>
                            <td>{i + 2}</td>
                            {#each linha as celula, j (j)}
                                <td>{celula}</td>
                            {/each}
                        </tr>
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    {#if erros.length > 0}
        <ul class="gs-erros" aria-label="Erros da prévia">
            {#each erros as e (e.linha)}
                <li>Linha {e.linha}: {e.erro}</li>
            {/each}
        </ul>
    {/if}

    {#if validas > 0}
        <button type="button" class="sys-btn sys-btn-primary" onclick={pedirImportacao} disabled={ocupado} aria-busy={ocupado}>
            Importar {validas} linha(s)
        </button>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo="Importar arquivo"
    mensagem={`Confirmar a importação de ${validas} linha(s) de ${rotulos[entidade]}? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Importar"
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void importar();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

<style>
    .gs-upload {
        display: grid;
        gap: 0.6rem;
    }
    .gs-erros {
        display: grid;
        gap: 0.25rem;
        color: var(--color-error);
    }
</style>
