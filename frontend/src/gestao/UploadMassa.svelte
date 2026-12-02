<script lang="ts">
    import { operationApi, TEMPO_LIMITE_LONGO_MS } from '../lib/api';
    import { baixarArquivo, TIPO_CSV } from '../lib/arquivo';
    import type { ConfigApp } from '../lib/mount';
    import type { EntidadeCsv } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import EntradaCsv from './EntradaCsv.svelte';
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
        rotina: 'Diário de rotina',
        rotina_modalidade: 'Modalidade de diário de rotina',
        lista_modalidade: 'Modalidade de lista de presença',
        metodologia: 'Metodologia didática',
        competencia_modalidade: 'Modalidade de competência',
        configuracao_cognitiva: 'Perfil cognitivo',
        caracteristica_social: 'Característica social',
        perfil_social: 'Perfil social',
        docencia: 'Designação',
        livro_notas: 'Livro de notas',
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
    // Último arquivo já recebido: evita tratar o mesmo arquivo duas vezes.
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
        mapa = null;
        mapeamentos = { agendas: {}, unidades: {} };
    });

    /** Abre a confirmação da importação; nada é gravado antes do aceite. */
    function pedirImportacao(): void {
        if (ocupado) return;
        confirmacaoAberta = true;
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

    <EntradaCsv id="gs-csv" rotulo={`Arquivo CSV (${rotulos[entidade]})`} desabilitado={ocupado}
        chave={entidade} {erro} {nomeArquivo} {validas} {erros} {colunas} {amostra} aoArquivo={receberArquivo} />

    {#if mapa && mapa.agendas.length > 0}
        <RelacaoUploadProgramacao {mapa} {mapeamentos} {ocupado}
            aoMudar={(novos) => {
                mapeamentos = novos;
                void previa();
            }} />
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
</style>
