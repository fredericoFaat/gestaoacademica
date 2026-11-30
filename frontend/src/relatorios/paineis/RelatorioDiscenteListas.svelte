<script lang="ts">
    /**
     * "Relatório por discente" do card Relatório em PDF das listas de presença.
     *
     * Cascata curso acadêmico → discente (usuários das turmas herdadas pelo
     * vínculo do curso) e a tabela com tudo o que as listas de presença do curso
     * registraram para esse discente: marcação, motivo da ausência, observação,
     * unidades didáticas, docente designado, reprogramação, acesso irregular,
     * presença de turma e situação do fluxo. Somente leitura (sem auditoria, §10).
     * O CSV é de relatório (`lib/csv.ts`), não entidade de `csv::ENTIDADES`.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { dataDoDia, SEM_DATA, dataCurta } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import FiltroColuna from '../../lib/FiltroColuna.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import { casaFiltro } from '../../lib/filtros';
    import PainelFrequenciaDiscente from './PainelFrequenciaDiscente.svelte';
    import type { FrequenciaUnidade } from './PainelFrequenciaDiscente.svelte';
    import type { CursoListas } from '../tipos';

    interface Discente {
        id: number;
        nome: string;
        /** Subturmas do curso em que o discente está (filtro do seletor). */
        subturmaids?: number[];
    }

    interface LinhaDiscente {
        enqueteid: number;
        title: string;
        data: number;
        eventos: { data: number; nome: string; starttime: string; endtime: string }[];
        unidades: string[];
        /** Duração do encontro (hora-aula da frequência). */
        horas: number;
        /** Marcação efetiva (a que todas as contagens usam). */
        presenca: string;
        /** Presença invertida no Relatório por discente; a de origem vem em `presencaoriginal`. */
        retificada: boolean;
        presencaoriginal: string;
        motivo: string;
        motivosigla: string;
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

    interface RelatorioDiscente {
        unidades: FrequenciaUnidade[];
        projetos: { id: number; nome: string; frequencia: number }[];
        usuario: Discente;
        resumo: { listas: number; presencas: number; ausencias: number; percentual: number | null };
        listas: LinhaDiscente[];
    }

    let { config, cursos, podeGerir = false }: {
        config: ConfigApp;
        cursos: CursoListas[];
        /** A retificação da presença grava: só com `manage` (§9/§10). */
        podeGerir?: boolean;
    } = $props();

    // Retificação da presença: a opção inverte a marcação de origem (P ↔ A) e,
    // desmarcada, volta ao original. Grava com confirmação (DialogoConfirmacao).
    let pendenteRetificacao = $state<{ linha: LinhaDiscente; retificar: boolean } | null>(null);
    let retificando = $state(false);
    // Campos do diálogo: justificativa (obrigatória ao retificar, vai para a
    // observação do discente) e motivo (obrigatório ao retificar para ausente).
    let justificativa = $state('');
    let motivoRetificacao = $state(0);
    let erroRetificacao = $state('');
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

    function original(linha: LinhaDiscente): string {
        return linha.retificada ? linha.presencaoriginal : linha.presenca;
    }

    function rotuloOpcao(linha: LinhaDiscente): string {
        return original(linha) === 'P' ? 'Ausente' : 'Presente';
    }

    function pedirRetificacao(linha: LinhaDiscente, evento: Event): void {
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
        if (!pedido || !relatorio) {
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
        retificando = true;
        const r = await operationApi<{ retificacao: { presenca: string } }>(config.apiUrl, config.sesskey,
            'lista_presenca_retificar', {
                enqueteid: pedido.linha.enqueteid,
                userid: relatorio.usuario.id,
                retificar: pedido.retificar,
                justificativa: justificativaEnvio,
                motivolegendaid: motivoEnvio,
            });
        retificando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // Recarrega: resumo, painel por unidade e linhas seguem a marcação efetiva.
        await carregarRelatorio(relatorio.usuario.id);
    }

    let cursoid = $state(0);
    let userid = $state(0);
    let discentes = $state<Discente[]>([]);
    let subturmas = $state<{ id: number; nome: string }[]>([]);
    // Filtro do seletor de discentes (0 = todas as subturmas).
    let subturmaid = $state(0);
    let discentesFiltrados = $derived(subturmaid
        ? discentes.filter((discente) => (discente.subturmaids ?? []).includes(subturmaid))
        : discentes);
    let relatorio = $state<RelatorioDiscente | null>(null);
    let carregandoDiscentes = $state(false);
    let carregando = $state(false);
    let erro = $state('');
    // Contador de geração: resposta atrasada de um curso/discente anterior é descartada.
    let geracao = 0;

    async function carregarDiscentes(id: number): Promise<void> {
        const minha = ++geracao;
        discentes = [];
        subturmas = [];
        subturmaid = 0;
        userid = 0;
        relatorio = null;
        erro = '';
        if (!id) {
            return;
        }
        carregandoDiscentes = true;
        const r = await operationApi<{ discentes: Discente[]; subturmas: { id: number; nome: string }[] }>(config.apiUrl, config.sesskey,
            'relatorio_lista_discentes', { cursoid: id });
        if (minha !== geracao) {
            return;
        }
        carregandoDiscentes = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        discentes = r.discentes;
        subturmas = r.subturmas ?? [];
    }

    /** Trocar a subturma tira o discente escolhido que não está nela. */
    function aoTrocarSubturma(): void {
        if (userid && !discentesFiltrados.some((discente) => discente.id === userid)) {
            userid = 0;
            relatorio = null;
        }
    }

    async function carregarRelatorio(id: number): Promise<void> {
        const minha = ++geracao;
        relatorio = null;
        erro = '';
        if (!id || !cursoid) {
            return;
        }
        carregando = true;
        const r = await operationApi<{ relatorio: RelatorioDiscente }>(config.apiUrl, config.sesskey,
            'relatorio_lista_discente', { cursoid, userid: id });
        if (minha !== geracao) {
            return;
        }
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        relatorio = r.relatorio;
    }

    function simNao(valor: boolean): string {
        return valor ? 'Sim' : 'Não';
    }

    function textoEventos(linha: LinhaDiscente): string {
        return linha.eventos.map((evento) =>
            `${dataDoDia(evento.data)} ${evento.starttime}–${evento.endtime} ${evento.nome}`).join(' / ') || SEM_DATA;
    }

    function textoDocente(linha: LinhaDiscente): string {
        return linha.docenteausente ? 'Docente ausente' : linha.docente || SEM_DATA;
    }

    function textoReprogramacao(linha: LinhaDiscente): string {
        return linha.reprogramacao ? `Sim — ${linha.unidadereprogramada || SEM_DATA}` : 'Não';
    }

    function textoSituacao(linha: LinhaDiscente): string {
        if (linha.arquivado) {
            return 'Arquivada';
        }
        return linha.etapa === 'arquivamento' ? 'Em arquivamento' : 'Em análise';
    }

    function textoMotivo(linha: LinhaDiscente): string {
        return linha.presenca === 'A'
            ? (linha.motivosigla ? `${linha.motivosigla} · ${linha.motivo}` : linha.motivo) || 'Não informado'
            : SEM_DATA;
    }

    /**
     * Colunas da tabela: o texto de cada uma é o que a célula mostra, e é nele
     * que o filtro da coluna procura (sem acento e sem caixa, `lib/filtros.ts`).
     */
    const COLUNAS: { chave: string; rotulo: string; texto: (linha: LinhaDiscente) => string }[] = [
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
    let linhasFiltradas = $derived((relatorio?.listas ?? []).filter((linha) =>
        COLUNAS.every((coluna) => casaFiltro(coluna.texto(linha), filtro[coluna.chave] ?? ''))));

    function limparFiltros(): void {
        filtro = Object.fromEntries(COLUNAS.map((coluna) => [coluna.chave, '']));
    }


    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [[
            'Lista', 'Data', 'Eventos', 'Unidades didáticas', 'Presença', 'Sigla do motivo', 'Motivo',
            'Observação do discente', 'Observações da lista', 'Docente designado', 'Encaminhada por',
            'Reprogramação', 'Acesso irregular', 'Presença de turma', 'Projeto pedagógico',
            'Modalidade de fluxo', 'Situação',
        ]];
        // Sai o que a tabela mostra: com filtro de coluna, só as linhas filtradas.
        for (const linha of linhasFiltradas) {
            linhas.push([
                linha.title, dataCurta(linha.data), textoEventos(linha), linha.unidades.join(' | '),
                linha.presenca === 'P' ? 'Presente' : 'Ausente', linha.motivosigla, linha.motivo,
                linha.observacao, linha.observacoes, textoDocente(linha), linha.encaminhador,
                textoReprogramacao(linha), simNao(linha.acessoirregular), simNao(linha.presencadeturma),
                linha.projeto, linha.tipo, textoSituacao(linha),
            ]);
        }
        baixarCsv(`presenca-discente-${relatorio.usuario.nome.toLowerCase().replace(/\s+/g, '-')}.csv`, linhas);
    }
</script>

<div class="gs-rel-discente">
    <div class="gs-rel-discente-filtros">
        <div>
            <label class="sys-label" for="gs-pdf-discente-curso">Curso</label>
            <select id="gs-pdf-discente-curso" class="sys-selecao" bind:value={cursoid}
                onchange={() => void carregarDiscentes(cursoid)}>
                <option value={0}>Selecione o curso…</option>
                {#each cursos as curso (curso.id)}
                    <option value={curso.id}>{curso.nome}</option>
                {/each}
            </select>
        </div>
        <div>
            <label class="sys-label" for="gs-pdf-discente-subturma">Subturma</label>
            <select id="gs-pdf-discente-subturma" class="sys-selecao" bind:value={subturmaid}
                disabled={!cursoid || subturmas.length === 0} onchange={aoTrocarSubturma}>
                <option value={0}>
                    {cursoid && subturmas.length === 0 ? 'Nenhuma subturma nas turmas do curso' : 'Todas as subturmas'}
                </option>
                {#each subturmas as subturma (subturma.id)}
                    <option value={subturma.id}>{subturma.nome}</option>
                {/each}
            </select>
        </div>
        <div>
            <label class="sys-label" for="gs-pdf-discente-usuario">Discente</label>
            <select id="gs-pdf-discente-usuario" class="sys-selecao" bind:value={userid}
                disabled={!cursoid || carregandoDiscentes || discentesFiltrados.length === 0}
                onchange={() => void carregarRelatorio(userid)}>
                <option value={0}>
                    {carregandoDiscentes ? 'Carregando discentes…'
                        : cursoid && discentes.length === 0 ? 'Nenhum discente nas turmas do curso'
                            : cursoid && discentesFiltrados.length === 0 ? 'Nenhum discente nesta subturma'
                            : 'Selecione o discente…'}
                </option>
                {#each discentesFiltrados as discente (discente.id)}
                    <option value={discente.id}>{discente.nome}</option>
                {/each}
            </select>
        </div>
    </div>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando presenças…</p>
    {:else if relatorio}
        <div class="gs-rel-discente-resumo" role="status">
            <Selo tom="info">{relatorio.resumo.listas} lista(s)</Selo>
            <Selo tom="sucesso">{relatorio.resumo.presencas} presença(s)</Selo>
            <Selo tom="aviso">{relatorio.resumo.ausencias} ausência(s)</Selo>
            <Selo tom="neutro">
                Frequência: {relatorio.resumo.percentual === null ? SEM_DATA : `${relatorio.resumo.percentual}%`}
            </Selo>
            {#if filtroAtivo}
                <Selo tom="neutro">{linhasFiltradas.length} de {relatorio.listas.length} no filtro</Selo>
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                    onclick={limparFiltros}>Limpar filtros</button>
            {/if}
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                disabled={linhasFiltradas.length === 0} onclick={exportarCsv}>Exportar CSV</button>
        </div>
        <!-- Painel de frequência por unidade didática e ausências por motivo:
             componente compartilhado com o Relatório discente. -->
        <PainelFrequenciaDiscente nome={relatorio.usuario.nome} unidades={relatorio.unidades}
            projetos={relatorio.projetos} listas={relatorio.listas} />

        {#if relatorio.listas.length === 0}
            <p class="sys-vazio">Nenhuma lista de presença registra este discente no curso.</p>
        {:else}
            <div class="gs-rel-discente-tabela">
                <Table striped={true} border={false} class="sys-tabela"
                    aria-label={`Presenças de ${relatorio.usuario.nome}`}>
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
    {:else if cursoid && userid === 0 && discentes.length > 0}
        <p class="sys-muted">Selecione o discente para ver as presenças.</p>
    {/if}
</div>

{#snippet camposRetificacao()}
    <div class="gs-rel-discente-dialogo">
        {#if erroRetificacao}
            <!-- Erro dentro do <dialog> (top layer): Alerta inline, não toast (§7). -->
            <Alerta tom="erro" papel="alert">{erroRetificacao}</Alerta>
        {/if}
        {#if paraAusente}
            <label class="sys-label" for="gs-retificar-motivo">Motivo da ausência</label>
            <select id="gs-retificar-motivo" class="sys-selecao" bind:value={motivoRetificacao} required>
                <option value={0}>Selecione o motivo…</option>
                {#each motivos as motivo (motivo.id)}
                    <option value={motivo.id}>{motivo.sigla ? `${motivo.sigla} · ${motivo.title}` : motivo.title}</option>
                {/each}
            </select>
        {/if}
        <label class="sys-label" for="gs-retificar-justificativa">
            Justificativa{pendenteRetificacao?.retificar ? '' : ' (opcional)'}
        </label>
        <textarea id="gs-retificar-justificativa" class="sys-area-texto" rows="3" maxlength="500"
            required={pendenteRetificacao?.retificar === true} bind:value={justificativa}></textarea>
        <p class="sys-muted">A justificativa é registrada na observação do discente nesta lista.</p>
    </div>
{/snippet}

<DialogoConfirmacao
    aberto={pendenteRetificacao !== null}
    titulo={pendenteRetificacao?.retificar ? 'Retificar presença' : 'Desfazer retificação'}
    mensagem={pendenteRetificacao
        ? pendenteRetificacao.retificar
            ? `Marcar ${relatorio?.usuario.nome ?? 'o discente'} como ${rotuloOpcao(pendenteRetificacao.linha).toLowerCase()} na lista ${pendenteRetificacao.linha.title}? A nova marcação vale para todas as contagens de presença do plugin.`
            : `Voltar à marcação original (${original(pendenteRetificacao.linha) === 'P' ? 'presente' : 'ausente'}) na lista ${pendenteRetificacao.linha.title}?`
        : ''}
    textoConfirmar={pendenteRetificacao?.retificar ? 'Retificar' : 'Desfazer'}
    detalhe={camposRetificacao}
    aoConfirmar={() => void confirmarRetificacao()}
    aoCancelar={() => (pendenteRetificacao = null)} />

<style>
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
    .gs-rel-discente {
        display: grid;
        gap: 0.75rem;
    }
    .gs-rel-discente-filtros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
        gap: 0.75rem;
    }
    .gs-rel-discente-resumo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-rel-discente-tabela {
        overflow-x: auto;
    }
</style>
