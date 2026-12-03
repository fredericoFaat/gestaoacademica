<script lang="ts" module>
    import type { PresencaDiscente } from './PainelFrequenciaDiscente.svelte';

    /** Linha completa de lista de presença do discente (`relatorios::presencas_do_discente()`). */
    export interface LinhaPresencaDiscente extends PresencaDiscente {
        enqueteid: number;
        title: string;
        data: number;
        eventos: { data: number; nome: string; starttime: string; endtime: string }[];
        unidades: string[];
        /** Presença invertida no relatório; a de origem vem em `presencaoriginal`. */
        retificada: boolean;
        presencaoriginal: string;
        observacao: string;
        observacoes: string;
        docente: string;
        docenteausente: boolean;
        encaminhador: string;
        reprogramacao: boolean;
        unidadereprogramada: string;
        acessoirregular: boolean;
        presencadeturma: boolean;
        projeto: string;
        tipo: string;
        arquivado: boolean;
        etapa: string;
    }

    /** Resumo numérico de presenças do discente no recorte atual. */
    export interface ResumoPresencaDiscente {
        listas: number;
        presencas: number;
        ausencias: number;
        percentual: number | null;
    }
</script>

<script lang="ts">
    /**
     * "Presença por discente" dentro do Relatório discente (`HistoricoDiscente`).
     *
     * Usa o seletor de discente, curso acadêmico e unidade didática do próprio
     * Relatório discente (sem filtros duplicados): exibe indicadores, tabela
     * filtrável por coluna com todas as listas de presença do discente no curso,
     * exportação CSV (`lib/csv.ts`) e retificação de presença (`manage`, §9/§10).
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { dataDoDia, SEM_DATA } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import FiltroColuna from '../../lib/FiltroColuna.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import { casaFiltro } from '../../lib/filtros';

    let {
        config,
        usuario,
        cursoNome = '',
        resumo,
        listas,
        podeGerir = false,
        idBase = 'gs-rel-discente',
        aoRetificar,
    }: {
        config: ConfigApp;
        usuario: { id: number; nome: string };
        /** Nome do curso acadêmico (exibido como subtítulo quando há mais de um curso). */
        cursoNome?: string;
        resumo: ResumoPresencaDiscente;
        listas: LinhaPresencaDiscente[];
        /** A retificação da presença grava: só com `manage` (§9/§10). */
        podeGerir?: boolean;
        /** Prefixo de IDs para suportar mais de um curso na mesma tela. */
        idBase?: string;
        /** Callback chamado após retificar a presença, para recarregar o relatório. */
        aoRetificar?: () => Promise<void> | void;
    } = $props();

    // Retificação da presença: a opção inverte a marcação de origem (P ↔ A) e,
    // desmarcada, volta ao original. Grava com confirmação (DialogoConfirmacao).
    let pendenteRetificacao = $state<{ linha: LinhaPresencaDiscente; retificar: boolean } | null>(null);
    let retificando = $state(false);
    // Campos do diálogo: justificativa (obrigatória ao retificar, vai para a
    // observação do discente) e motivo (obrigatório ao retificar para ausente).
    let justificativa = $state('');
    let motivoRetificacao = $state(0);
    let erroRetificacao = $state('');
    let erro = $state('');
    let motivos = $state<{ id: number; title: string; sigla: string }[]>([]);
    let paraAusente = $derived(pendenteRetificacao?.retificar === true
        && original(pendenteRetificacao.linha) === 'P');

    async function carregarMotivos(): Promise<void> {
        if (motivos.length) {
            return;
        }
        const r = await operationApi<{ registros: { id: number; title: string; sigla: string }[] }>(
            config.apiUrl, config.sesskey, 'legenda_listar', { uso: 'lista_presenca' });
        motivos = r.ok ? r.registros : [];
    }

    function original(linha: LinhaPresencaDiscente): string {
        return linha.retificada ? linha.presencaoriginal : linha.presenca;
    }

    function rotuloOpcao(linha: LinhaPresencaDiscente): string {
        return original(linha) === 'P' ? 'Ausente' : 'Presente';
    }

    function pedirRetificacao(linha: LinhaPresencaDiscente, evento: Event): void {
        const caixa = evento.currentTarget as HTMLInputElement;
        pendenteRetificacao = { linha, retificar: caixa.checked };
        justificativa = '';
        motivoRetificacao = 0;
        erroRetificacao = '';
        // A caixa só muda depois da confirmação.
        caixa.checked = linha.retificada;
        // Retificar uma presença para ausente pede o motivo: carrega as legendas.
        if (pendenteRetificacao.retificar && original(linha) === 'P') {
            void carregarMotivos();
        }
    }

    async function confirmarRetificacao(): Promise<void> {
        const pedido = pendenteRetificacao;
        if (!pedido) {
            pendenteRetificacao = null;
            return;
        }
        // Validação no diálogo (o servidor repete): sem justificativa ou sem
        // motivo, o diálogo continua aberto com o aviso.
        if (pedido.retificar && justificativa.trim() === '') {
            erroRetificacao = 'Informe a justificativa da retificação.';
            return;
        }
        if (paraAusente && !motivoRetificacao) {
            erroRetificacao = 'Selecione o motivo da ausência.';
            return;
        }
        // Os valores do envio são lidos **antes** de fechar o diálogo: `paraAusente`
        // deriva de `pendenteRetificacao` e viraria falso, mandando o motivo 0.
        const motivoEnvio = paraAusente ? motivoRetificacao : 0;
        const justificativaEnvio = justificativa.trim();
        pendenteRetificacao = null;
        erro = '';
        retificando = true;
        const r = await operationApi<{ retificacao: { presenca: string } }>(config.apiUrl, config.sesskey,
            'lista_presenca_retificar', {
                enqueteid: pedido.linha.enqueteid,
                userid: usuario.id,
                retificar: pedido.retificar,
                justificativa: justificativaEnvio,
                motivolegendaid: motivoEnvio,
            });
        retificando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // Recarrega o Relatório discente para sincronizar resumo, frequência e linhas.
        await aoRetificar?.();
    }

    function simNao(valor: boolean): string {
        return valor ? 'Sim' : 'Não';
    }

    function textoEventos(linha: LinhaPresencaDiscente): string {
        return linha.eventos.map((evento) =>
            `${dataDoDia(evento.data)} ${evento.starttime}–${evento.endtime} ${evento.nome}`).join(' / ') || SEM_DATA;
    }

    function textoDocente(linha: LinhaPresencaDiscente): string {
        return linha.docenteausente ? 'Docente ausente' : linha.docente || SEM_DATA;
    }

    function textoReprogramacao(linha: LinhaPresencaDiscente): string {
        return linha.reprogramacao ? `Sim — ${linha.unidadereprogramada || SEM_DATA}` : 'Não';
    }

    function textoSituacao(linha: LinhaPresencaDiscente): string {
        if (linha.arquivado) {
            return 'Arquivada';
        }
        return linha.etapa === 'arquivamento' ? 'Em arquivamento' : 'Em análise';
    }

    function textoMotivo(linha: LinhaPresencaDiscente): string {
        return linha.presenca === 'A'
            ? (linha.motivosigla ? `${linha.motivosigla} · ${linha.motivo}` : linha.motivo) || 'Não informado'
            : SEM_DATA;
    }

    /**
     * Colunas da tabela: o texto de cada uma é o que a célula mostra, e é nele
     * que o filtro da coluna procura (sem acento e sem caixa, `lib/filtros.ts`).
     */
    const COLUNAS: { chave: string; rotulo: string; texto: (linha: LinhaPresencaDiscente) => string }[] = [
        { chave: 'lista', rotulo: 'Lista', texto: (l) => l.title },
        { chave: 'eventos', rotulo: 'Eventos', texto: textoEventos },
        { chave: 'unidades', rotulo: 'Unidades didáticas', texto: (l) => l.unidades.join(', ') || SEM_DATA },
        { chave: 'presenca', rotulo: 'Presença',
            texto: (l) => `${l.presenca === 'P' ? 'Presente' : 'Ausente'}${l.retificada ? ' retificada' : ''}` },
        { chave: 'motivo', rotulo: 'Motivo da ausência', texto: textoMotivo },
        { chave: 'observacao', rotulo: 'Observação do discente', texto: (l) => l.observacao || SEM_DATA },
        { chave: 'observacoes', rotulo: 'Observações da lista', texto: (l) => l.observacoes || SEM_DATA },
        { chave: 'docente', rotulo: 'Docente designado', texto: textoDocente },
        { chave: 'encaminhador', rotulo: 'Encaminhada por', texto: (l) => l.encaminhador || SEM_DATA },
        { chave: 'reprogramacao', rotulo: 'Reprogramação', texto: textoReprogramacao },
        { chave: 'acesso', rotulo: 'Acesso irregular', texto: (l) => simNao(l.acessoirregular) },
        { chave: 'turma', rotulo: 'Presença de turma', texto: (l) => simNao(l.presencadeturma) },
        { chave: 'projeto', rotulo: 'Projeto pedagógico', texto: (l) => l.projeto || SEM_DATA },
        { chave: 'tipo', rotulo: 'Modalidade de fluxo', texto: (l) => l.tipo || SEM_DATA },
        { chave: 'situacao', rotulo: 'Situação', texto: textoSituacao },
    ];

    let filtro = $state<Record<string, string>>(Object.fromEntries(COLUNAS.map((coluna) => [coluna.chave, ''])));
    let filtroAtivo = $derived(Object.values(filtro).some((valor) => valor.trim() !== ''));
    let linhasFiltradas = $derived(listas.filter((linha) =>
        COLUNAS.every((coluna) => casaFiltro(coluna.texto(linha), filtro[coluna.chave] ?? ''))));

    function limparFiltros(): void {
        filtro = Object.fromEntries(COLUNAS.map((coluna) => [coluna.chave, '']));
    }

    function exportarCsv(): void {
        const linhas: string[][] = [[
            'Lista', 'Data', 'Eventos', 'Unidades didáticas', 'Presença', 'Sigla do motivo', 'Motivo',
            'Observação do discente', 'Observações da lista', 'Docente designado', 'Encaminhada por',
            'Reprogramação', 'Acesso irregular', 'Presença de turma', 'Projeto pedagógico',
            'Modalidade de fluxo', 'Situação',
        ]];
        // Sai o que a tabela mostra: com filtro de coluna, só as linhas filtradas.
        for (const linha of linhasFiltradas) {
            linhas.push([
                linha.title, dataDoDia(linha.data), textoEventos(linha), linha.unidades.join(' | '),
                linha.presenca === 'P' ? 'Presente' : 'Ausente', linha.motivosigla, linha.motivo,
                linha.observacao, linha.observacoes, textoDocente(linha), linha.encaminhador,
                textoReprogramacao(linha), simNao(linha.acessoirregular), simNao(linha.presencadeturma),
                linha.projeto, linha.tipo, textoSituacao(linha),
            ]);
        }
        baixarCsv(`presenca-discente-${usuario.nome.toLowerCase().replace(/\s+/g, '-')}.csv`, linhas);
    }
</script>

<div class="gs-rel-discente-bloco">
    {#if cursoNome}
        <h4 class="gs-rel-discente-curso">{cursoNome}</h4>
    {/if}

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    <dl class="gs-md-indicadores">
        <div class="gs-md-indicador">
            <dt>Listas</dt>
            <dd>{resumo.listas}</dd>
        </div>
        <div class="gs-md-indicador">
            <dt>Presenças</dt>
            <dd>{resumo.presencas}</dd>
        </div>
        <div class="gs-md-indicador">
            <dt>Ausências</dt>
            <dd>{resumo.ausencias}</dd>
        </div>
        <div class="gs-md-indicador">
            <dt>Frequência</dt>
            <dd>{resumo.percentual === null ? SEM_DATA : `${resumo.percentual}%`}</dd>
        </div>
    </dl>

    <div class="gs-rel-discente-resumo" role="status">
        {#if filtroAtivo}
            <Selo tom="neutro">{linhasFiltradas.length} de {listas.length} no filtro</Selo>
            <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rel-discente-btn-sm"
                onclick={limparFiltros}>Limpar filtros</button>
        {/if}
        <button type="button" class="gs-md-botao gs-md-botao-contorno gs-rel-discente-btn-sm"
            disabled={linhasFiltradas.length === 0} onclick={exportarCsv}>Exportar CSV</button>
    </div>

    <div class="gs-md-painel">
        {#if listas.length === 0}
            <p class="sys-vazio">Nenhuma lista de presença registra este discente no curso.</p>
        {:else}
            <div class="gs-rel-discente-tabela">
                <Table striped={true} border={false} class="sys-tabela"
                    aria-label={`Presenças de ${usuario.nome}${cursoNome ? ` em ${cursoNome}` : ''}`}>
                    <thead>
                        <tr>
                            <th scope="col">Lista</th>
                            <th scope="col">Eventos</th>
                            <th scope="col">Unidades didáticas</th>
                            <th scope="col">Presença</th>
                            <th scope="col">Motivo da ausência</th>
                            <th scope="col">Observação do discente</th>
                            <th scope="col">Observações da lista</th>
                            <th scope="col">Docente designado</th>
                            <th scope="col">Encaminhada por</th>
                            <th scope="col">Reprogramação</th>
                            <th scope="col">Acesso irregular</th>
                            <th scope="col">Presença de turma</th>
                            <th scope="col">Projeto pedagógico</th>
                            <th scope="col">Modalidade de fluxo</th>
                            <th scope="col">Situação</th>
                        </tr>
                        <!-- Linha de filtro: um campo por coluna, na ordem do cabeçalho. -->
                        <tr class="gs-filtros">
                            {#each COLUNAS as coluna (coluna.chave)}
                                <FiltroColuna rotulo={coluna.rotulo} bind:valor={filtro[coluna.chave]} />
                            {/each}
                        </tr>
                    </thead>
                    <tbody>
                        {#if linhasFiltradas.length === 0}
                            <tr>
                                <td colspan={COLUNAS.length} class="sys-vazio">Nenhuma lista no filtro das colunas.</td>
                            </tr>
                        {/if}
                        {#each linhasFiltradas as linha (linha.enqueteid)}
                            <TableBodyRow>
                                <th scope="row">{linha.title}</th>
                                <td>{textoEventos(linha)}</td>
                                <td>{linha.unidades.join(', ') || SEM_DATA}</td>
                                <td>
                                    <div class="gs-rel-discente-presenca">
                                        <Selo tom={linha.presenca === 'P' ? 'sucesso' : 'aviso'} tamanho="sm">
                                            {linha.presenca === 'P' ? 'Presente' : 'Ausente'}
                                        </Selo>
                                        {#if linha.retificada}
                                            <span class="sys-muted">
                                                (retificada; original: {linha.presencaoriginal === 'P' ? 'Presente' : 'Ausente'})
                                            </span>
                                        {/if}
                                        {#if podeGerir}
                                            <!-- Opção oposta à marcação de origem: marcada, a presença
                                                 efetiva passa a ser ela em todo o plugin. -->
                                            <label class="gs-rel-discente-retificar">
                                                <input type="checkbox" class="sys-caixa-selecao"
                                                    checked={linha.retificada} disabled={retificando}
                                                    onchange={(evento) => pedirRetificacao(linha, evento)} />
                                                {rotuloOpcao(linha)}
                                            </label>
                                        {/if}
                                    </div>
                                </td>
                                <td>{textoMotivo(linha)}</td>
                                <td>{linha.observacao || SEM_DATA}</td>
                                <td>{linha.observacoes || SEM_DATA}</td>
                                <td>{textoDocente(linha)}</td>
                                <td>{linha.encaminhador || SEM_DATA}</td>
                                <td>{textoReprogramacao(linha)}</td>
                                <td>{simNao(linha.acessoirregular)}</td>
                                <td>{simNao(linha.presencadeturma)}</td>
                                <td>{linha.projeto || SEM_DATA}</td>
                                <td>{linha.tipo || SEM_DATA}</td>
                                <td>{textoSituacao(linha)}</td>
                            </TableBodyRow>
                        {/each}
                    </tbody>
                </Table>
            </div>
        {/if}
    </div>
</div>

{#snippet camposRetificacao()}
    <div class="gs-rel-discente-dialogo">
        {#if erroRetificacao}
            <!-- Erro dentro do <dialog> (top layer): Alerta inline, não toast (§7). -->
            <Alerta tom="erro" papel="alert">{erroRetificacao}</Alerta>
        {/if}
        {#if paraAusente}
            <label class="sys-label" for={`${idBase}-retificar-motivo`}>Motivo da ausência</label>
            <select id={`${idBase}-retificar-motivo`} class="sys-selecao" bind:value={motivoRetificacao} required>
                <option value={0}>Selecione o motivo…</option>
                {#each motivos as motivo (motivo.id)}
                    <option value={motivo.id}>{motivo.sigla ? `${motivo.sigla} · ${motivo.title}` : motivo.title}</option>
                {/each}
            </select>
        {/if}
        <label class="sys-label" for={`${idBase}-retificar-justificativa`}>
            Justificativa{pendenteRetificacao?.retificar ? '' : ' (opcional)'}
        </label>
        <textarea id={`${idBase}-retificar-justificativa`} class="sys-area-texto" rows="3" maxlength="500"
            required={pendenteRetificacao?.retificar === true} bind:value={justificativa}></textarea>
        <p class="sys-muted">A justificativa é registrada na observação do discente nesta lista.</p>
    </div>
{/snippet}

<DialogoConfirmacao
    aberto={pendenteRetificacao !== null}
    titulo={pendenteRetificacao?.retificar ? 'Retificar presença' : 'Desfazer retificação'}
    mensagem={pendenteRetificacao
        ? pendenteRetificacao.retificar
            ? `Marcar ${usuario.nome} como ${rotuloOpcao(pendenteRetificacao.linha).toLowerCase()} na lista ${pendenteRetificacao.linha.title}? A nova marcação vale para todas as contagens de presença do plugin.`
            : `Voltar à marcação original (${original(pendenteRetificacao.linha) === 'P' ? 'presente' : 'ausente'}) na lista ${pendenteRetificacao.linha.title}?`
        : ''}
    textoConfirmar={pendenteRetificacao?.retificar ? 'Retificar' : 'Desfazer'}
    detalhe={camposRetificacao}
    aoConfirmar={() => void confirmarRetificacao()}
    aoCancelar={() => (pendenteRetificacao = null)} />

<style>
    .gs-rel-discente-bloco {
        display: grid;
        gap: 0.75rem;
        min-width: 0;
    }
    .gs-rel-discente-curso {
        margin: 0;
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--color-primary-800);
    }
    .gs-rel-discente-btn-sm {
        padding: 0.25rem 0.6rem;
        font-size: 0.78rem;
    }
    .gs-rel-discente-dialogo {
        display: grid;
        gap: 0.4rem;
    }
    .gs-rel-discente-presenca {
        display: grid;
        gap: 0.25rem;
        justify-items: start;
    }
    .gs-rel-discente-retificar {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-size: 0.8rem;
        white-space: nowrap;
    }
    .gs-rel-discente-resumo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: 0.5rem;
    }
    .gs-rel-discente-tabela {
        overflow-x: auto;
    }
</style>
