<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi, TEMPO_LIMITE_LONGO_MS } from '../lib/api';
    import { baixarArquivo, TIPO_CSV } from '../lib/arquivo';
    import type { ConfigApp } from '../lib/mount';
    import type { EntidadeCsv } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import RelacaoUploadProgramacao, {
        pendenciasDoMapa,
        type MapaUploadProgramacao,
        type MapeamentosProgramacao,
    } from './programacao/RelacaoUploadProgramacao.svelte';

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
        modalidade: 'Modalidade de enquete',
        enquete: 'Enquete',
        ocupacao: 'Ocupação',
        setor: 'Setor',
        acao: 'Ação',
        vinculo: 'Vínculo',
        unidade: 'Unidade didática',
        ementa: 'Ementa',
        elemento: 'Conteúdo curricular',
        fluxo_tipo: 'Modalidade de fluxo',
        informe_modalidade: 'Modalidade de check-list',
        informe_modalidade_texto: 'Modalidade de formulário',
        informe: 'Formulário',
        quadro: 'Quadro',
        especialidade: 'Especialidade',
        certificacao: 'Certificação',
        competencia: 'Competência',
        perfil: 'Perfil',
        funcao_cognitiva: 'Função cognitiva',
        contexto: 'Contexto ocupacional',
        agenda: 'Agenda',
        horario_modalidade: 'Modalidade de horário',
        programacao: 'Programação',
        publicacao_modalidade: 'Modalidade de aviso',
        publicacao: 'Aviso',
        curriculo_modulo_tipo: 'Módulo',
        curriculo_periodo_tipo: 'Período',
        curriculo_campo: 'Campo curricular',
        curriculo: 'Currículo',
        curriculo_vinculo: 'Vínculo do currículo',
        curriculo_prerequisito: 'Pré-requisitos',
        curriculo_avaliacao_tipo: 'Modalidade de avaliação',
        curriculo_avaliacao: 'Avaliação da aprendizagem',
        curso_tipo: 'Modalidade de curso',
        curso: 'Curso acadêmico',
        projeto: 'Projeto pedagógico',
        curso_vinculo: 'Vínculo do curso',
        lista_presenca: 'Lista de presença',
        legenda: 'Legenda',
        diario: 'Diário de instrução',
        rotina: 'Diário de rotina',
        rotina_modalidade: 'Modalidade de diário de rotina',
        diario_modalidade: 'Modalidade de diário de instrução',
        lista_modalidade: 'Modalidade de lista de presença',
        metodologia: 'Metodologia didática',
        competencia_modalidade: 'Modalidade de competência',
        docencia: 'Designação',
        neuro_atividade: 'Atividade especializada',
        livro_notas: 'Livro de notas',
        nivel_complexidade: 'Nível de complexidade',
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
    // Arquivo sendo arrastado sobre a área: realce do alvo de soltura.
    let arrastando = $state(false);
    let entradaCsv: HTMLInputElement | undefined = $state();
    // Último arquivo já recebido: evita tratar o mesmo drop duas vezes (o input
    // nativo pode receber o arquivo do drop e disparar o change antes do drop).
    let processado: File | null = null;
    // A importação é uma gravação em massa: confirma antes, como todo Salvar (§8).
    let confirmacaoAberta = $state(false);
    // Programação: agendas e unidades do arquivo relacionadas aos cadastros. As
    // escolhas vão na prévia e na importação; com pendência, nada é importado.
    let mapa = $state<MapaUploadProgramacao | null>(null);
    let mapeamentos = $state<MapeamentosProgramacao>({ agendas: {}, unidades: {} });
    const pendencias = $derived(pendenciasDoMapa(mapa, mapeamentos.exigirmodalidade));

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
        arrastando = false;
        mapa = null;
        mapeamentos = { agendas: {}, unidades: {} };
    });

    /** Abre a confirmação da importação; nada é gravado antes do aceite. */
    function pedirImportacao(): void {
        if (ocupado) return;
        confirmacaoAberta = true;
    }

    /** Escolha pelo diálogo do navegador: o CSV vem do input nativo. */
    function escolher(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        const arquivo = campo.files?.[0] ?? null;
        // Zera o input depois de ler o arquivo: sem isso, escolher o mesmo
        // arquivo de novo não dispararia o change.
        void receberArquivo(arquivo).finally(() => (campo.value = ''));
    }

    /** Arrastar e soltar: mesma rotina da escolha pelo diálogo. */
    function sobreArrasto(evento: DragEvent): void {
        if (ocupado) return;
        evento.preventDefault();
        if (evento.dataTransfer) evento.dataTransfer.dropEffect = 'copy';
        arrastando = true;
    }

    function sairArrasto(evento: DragEvent): void {
        // dragleave também dispara ao passar por elementos filhos: só encerra
        // o realce quando o ponteiro realmente saiu da área.
        const area = evento.currentTarget as HTMLElement;
        if (evento.relatedTarget && area.contains(evento.relatedTarget as Node)) return;
        arrastando = false;
    }

    function soltarArrasto(evento: DragEvent): void {
        evento.preventDefault();
        arrastando = false;
        if (ocupado) return;
        const solto = evento.dataTransfer?.files?.[0] ?? null;
        // Soltar outra coisa (texto, link) não pode apagar a prévia já carregada.
        if (!solto) return;
        // O arquivo passa para o input nativo e segue o mesmo caminho do change:
        // um recebimento só, e o input fica dono do File depois do drop.
        if (entradaCsv && entregarAoInput(solto)) return;
        void receberArquivo(solto);
    }

    /**
     * Copia o arquivo solto para o input nativo e dispara o change.
     *
     * @returns true quando o input assumiu o arquivo; false quando o navegador
     *     não permite montar a lista (aí o arquivo vai direto para a prévia).
     */
    function entregarAoInput(solto: File): boolean {
        try {
            const transferencia = new DataTransfer();
            transferencia.items.add(solto);
            entradaCsv!.files = transferencia.files;
        } catch {
            return false;
        }
        entradaCsv!.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }

    /** Lê o arquivo recebido e faz a prévia no servidor, sem gravar nada. */
    async function receberArquivo(arquivo: File | null): Promise<void> {
        // O mesmo arquivo pode chegar pelo input (change) e pelo drop: um só vale.
        if (arquivo === processado) return;
        processado = arquivo;
        erro = '';
        validas = 0;
        erros = [];
        mapa = null;
        // Arquivo novo: as escolhas do anterior não valem para ele.
        mapeamentos = { agendas: {}, unidades: {} };
        if (!arquivo) return;
        nomeArquivo = arquivo.name;
        conteudo = await arquivo.text();
        await previa();
    }

    async function previa(): Promise<void> {
        ocupado = true;
        const r = await operationApi<{
            validas: number; erros: Erro[]; colunas: string[]; amostra: string[][]; mapa?: MapaUploadProgramacao;
        }>(
            config.apiUrl, config.sesskey, 'previa', { entidade, csv: conteudo, mapeamentos },
        );
        ocupado = false;
        if (r.ok) {
            validas = r.validas;
            erros = r.erros;
            colunas = r.colunas;
            amostra = r.amostra;
            mapa = r.mapa ?? null;
        } else {
            erro = r.error;
        }
    }

    /** Baixa o arquivo de exemplo da etapa ativa, no mesmo formato que a importação aceita. */
    async function baixarModalidade(): Promise<void> {
        const r = await operationApi<{ csv: string }>(config.apiUrl, config.sesskey, 'modalidade', { entidade });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        baixarArquivo(`modalidade-${entidade}.csv`, r.csv, TIPO_CSV);
    }

    /** Importa só as linhas válidas da etapa ativa. */
    async function importar(): Promise<void> {
        ocupado = true;
        const r = await operationApi<{ importados: number; erros: Erro[] }>(config.apiUrl, config.sesskey, 'importar', {
            entidade,
            csv: conteudo,
            mapeamentos,
        }, TEMPO_LIMITE_LONGO_MS);
        ocupado = false;
        if (r.ok) {
            aoImportado(`${r.importados} registro(s) importado(s).`);
            conteudo = '';
            nomeArquivo = '';
            validas = 0;
            amostra = [];
            colunas = [];
            erros = r.erros;
            mapa = null;
            mapeamentos = { agendas: {}, unidades: {} };
        } else {
            erro = r.error;
        }
    }
</script>

<div class="gs-upload">
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={baixarModalidade} disabled={ocupado}>
        Baixar arquivo de exemplo
    </button>

    <label class="sys-label" for="gs-csv">Arquivo CSV ({rotulos[entidade]})</label>
    {#key entidade}
        <div class="gs-upload-area" class:gs-upload-arrastando={arrastando} role="group"
            ondragover={sobreArrasto} ondragleave={sairArrasto} ondrop={soltarArrasto}>
            <input id="gs-csv" class="sys-campo" type="file" accept=".csv,text/csv" bind:this={entradaCsv}
                onchange={escolher} disabled={ocupado} />
            <span class="sys-muted">ou arraste o arquivo até aqui</span>
        </div>
    {/key}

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

    {#if mapa && mapa.agendas.length > 0}
        <RelacaoUploadProgramacao {mapa} {mapeamentos} {ocupado}
            aoMudar={(novos) => {
                mapeamentos = novos;
                void previa();
            }} />
    {/if}

    {#if erros.length > 0}
        <ul class="gs-erros" aria-label="Erros da prévia">
            <!-- Uma linha pode ter vários erros (ex.: uma unidade por erro): a chave é a posição. -->
            {#each erros as e, i (i)}
                <li>Linha {e.linha}: {e.erro}</li>
            {/each}
        </ul>
    {/if}

    {#if validas > 0}
        <!-- Programação: com agenda ou unidade sem relação, nada é importado. -->
        <button type="button" class="sys-botao sys-botao-primario" onclick={pedirImportacao}
            disabled={ocupado || pendencias > 0} aria-busy={ocupado}>
            Importar {validas} linha(s)
        </button>
        {#if pendencias > 0}
            <p class="sys-muted">Relacione as {pendencias} pendência(s) acima para importar.</p>
        {/if}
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
