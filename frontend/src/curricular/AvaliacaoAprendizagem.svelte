<script lang="ts">
    // Avaliação da aprendizagem (Gestão curricular): tela única do drawer, sem
    // etapas. Curso académico → unidade didática → curso do Moodle vinculado
    // carregam os estudantes (inscritos no curso e na turma do curso); daí saem
    // os campos de nota da unidade, os da avaliação da unidade e a réplica da
    // nota de uma atividade do livro de notas (AGENTS.md §6, §9 e §14).
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao } from '../gestao/types';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';

    let { config, aoErro, aoSucesso }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
    } = $props();

    type CursoMoodle = { id: number; fullname: string; shortname: string };
    type Estudante = { id: number; nome: string; email: string; username: string };
    type Atividade = { id: number; name: string; modulo: string; grademax: number };
    type Notas = Record<number, number | null>;
    /**
     * Item dos dropdowns de curso acadêmico, unidade didática e avaliação: a API
     * devolve o Título em `name`/`title`; o SeletorUnico mostra `nome`.
     */
    type OpcaoApi = { id: number; name?: string; title?: string; nome?: string };

    let cursos = $state<OpcaoApi[]>([]);
    let unidades = $state<OpcaoApi[]>([]);
    let cursosMoodle = $state<CursoMoodle[]>([]);
    let estudantes = $state<Estudante[]>([]);
    let avaliacoes = $state<OpcaoApi[]>([]);
    let atividades = $state<Atividade[]>([]);

    let cursoId = $state(0);
    let unidadeId = $state(0);
    let cursoMoodleId = $state(0);
    let avaliacaoId = $state(0);
    let atividadeId = $state(0);

    let notasUnidade = $state<Notas>({});
    let notasAvaliacao = $state<Notas>({});
    // O campo só aparece depois de o botão criar a linha de cada estudante.
    let camposUnidade = $state(false);
    let camposAvaliacao = $state(false);
    let carregando = $state(false);
    let confirmarUnidade = $state(false);
    let confirmarAvaliacao = $state(false);
    let confirmarReplicar = $state(false);

    // Tokens por seleção: resposta atrasada de uma troca rápida não sobrescreve
    // a lista da seleção atual.
    let tokenUnidades = 0;
    let tokenCursos = 0;
    let tokenEstudantes = 0;
    let tokenAvaliacoes = 0;
    let tokenAtividades = 0;

    /** Converte o que a API devolve no formato do SeletorUnico (id + nome). */
    function comoOpcoes(itens: OpcaoApi[]): Opcao[] {
        return itens.map((item) => ({ id: item.id, nome: item.title || item.name || item.nome || '' }));
    }
    const opcoesCursos = $derived<Opcao[]>(comoOpcoes(cursos));
    const opcoesUnidades = $derived<Opcao[]>(comoOpcoes(unidades));
    const opcoesAvaliacoes = $derived<Opcao[]>(comoOpcoes(avaliacoes));
    const opcoesCursosMoodle = $derived<Opcao[]>(
        cursosMoodle.map((curso) => ({ id: curso.id, nome: curso.fullname })),
    );
    const opcoesAtividades = $derived<Opcao[]>(
        atividades.map((atividade) => ({ id: atividade.id, nome: atividade.name })),
    );
    const avaliacaoSelecionada = $derived(opcoesAvaliacoes.find((a) => a.id === avaliacaoId)?.nome ?? '');
    const atividadeSelecionada = $derived(atividades.find((a) => a.id === atividadeId)?.name ?? '');
    // Com a lista vazia, a tela diz qual seleção do caminho ainda falta
    // (curso → unidade → curso do Moodle) em vez de repetir o aviso de turma sem
    // estudante, que só vale depois de as três escolhas estarem feitas.
    const mensagemEstudantes = $derived(
        cursoId <= 0
            ? 'Selecione o curso para carregar as unidades didáticas.'
            : unidadeId <= 0
                ? 'Selecione a unidade didática para carregar o curso do Moodle vinculado.'
                : cursoMoodleId <= 0
                    ? 'Selecione o curso do Moodle para carregar os estudantes da turma do curso.'
                    : 'Nenhum estudante inscrito no curso do Moodle que também esteja na turma do curso.',
    );

    /** Converte o mapa devolvido pela API (chaves em texto) em chaves numéricas. */
    function normalizarNotas(bruto: unknown): Notas {
        const saida: Notas = {};
        if (bruto && typeof bruto === 'object') {
            for (const [chave, valor] of Object.entries(bruto as Record<string, unknown>)) {
                saida[Number(chave)] = valor === null || valor === '' ? null : Number(valor);
            }
        }
        return saida;
    }

    function limparSelecaoAbaixo(origem: 'curso' | 'unidade' | 'cursoMoodle'): void {
        if (origem === 'curso') {
            unidades = [];
            unidadeId = 0;
        }
        if (origem === 'curso' || origem === 'unidade') {
            cursosMoodle = [];
            cursoMoodleId = 0;
            estudantes = [];
            avaliacoes = [];
            avaliacaoId = 0;
            camposUnidade = false;
            camposAvaliacao = false;
            notasUnidade = {};
            notasAvaliacao = {};
        }
        if (origem === 'curso' || origem === 'unidade' || origem === 'cursoMoodle') {
            atividades = [];
            atividadeId = 0;
        }
        if (origem === 'cursoMoodle') {
            estudantes = [];
        }
    }

    async function carregarCursos(): Promise<void> {
        const token = ++tokenCursos;
        const r = await operationApi<{ cursos: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_cursos');
        if (token !== tokenCursos) return;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        cursos = r.cursos;
    }

    async function carregarUnidades(id: number): Promise<void> {
        const token = ++tokenUnidades;
        unidades = [];
        if (id <= 0) return;
        const r = await operationApi<{ unidades: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_unidades', { cursoid: id });
        if (token !== tokenUnidades) return;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        unidades = r.unidades;
    }

    async function carregarCursosMoodle(): Promise<void> {
        const token = ++tokenEstudantes;
        cursosMoodle = [];
        if (cursoId <= 0 || unidadeId <= 0) return;
        const r = await operationApi<{ cursos: CursoMoodle[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_cursos_moodle', {
                cursoid: cursoId,
                unidadecurricularid: unidadeId,
            });
        if (token !== tokenEstudantes) return;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        cursosMoodle = r.cursos;
    }

    async function carregarAvaliacoes(): Promise<void> {
        const token = ++tokenAvaliacoes;
        avaliacoes = [];
        if (unidadeId <= 0) return;
        const r = await operationApi<{ avaliacoes: OpcaoApi[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_avaliacoes', { unidadecurricularid: unidadeId });
        if (token !== tokenAvaliacoes) return;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        avaliacoes = r.avaliacoes;
    }

    async function carregarEstudantes(): Promise<void> {
        const token = ++tokenEstudantes;
        estudantes = [];
        notasUnidade = {};
        notasAvaliacao = {};
        camposUnidade = false;
        camposAvaliacao = false;
        if (cursoId <= 0 || unidadeId <= 0 || cursoMoodleId <= 0) return;
        carregando = true;
        const r = await operationApi<{ estudantes: Estudante[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_estudantes', {
                cursoid: cursoId,
                unidadecurricularid: unidadeId,
                courseid: cursoMoodleId,
            });
        const notas = await operationApi<{ notas: unknown }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_notas', {
                unidadecurricularid: unidadeId,
                avaliacaoid: 0,
            });
        if (token !== tokenEstudantes) return;
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        estudantes = r.estudantes;
        if (notas.ok) {
            const mapa = normalizarNotas(notas.notas);
            const temCampos = Object.keys(mapa).length > 0;
            notasUnidade = temCampos ? mapa : {};
            camposUnidade = temCampos;
        }
        // Trocar de curso do Moodle recarrega os estudantes, mas não troca a
        // avaliação escolhida: os campos dela continuam valendo.
        if (avaliacaoId > 0) {
            await carregarNotasAvaliacao();
        }
    }

    async function carregarNotasAvaliacao(): Promise<void> {
        notasAvaliacao = {};
        camposAvaliacao = false;
        if (unidadeId <= 0 || avaliacaoId <= 0) return;
        const r = await operationApi<{ notas: unknown }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_notas', {
                unidadecurricularid: unidadeId,
                avaliacaoid: avaliacaoId,
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        const mapa = normalizarNotas(r.notas);
        const temCampos = Object.keys(mapa).length > 0;
        notasAvaliacao = temCampos ? mapa : {};
        camposAvaliacao = temCampos;
    }

    async function carregarAtividades(): Promise<void> {
        const token = ++tokenAtividades;
        atividades = [];
        atividadeId = 0;
        if (cursoMoodleId <= 0) return;
        const r = await operationApi<{ atividades: Atividade[] }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_atividades', { courseid: cursoMoodleId });
        if (token !== tokenAtividades) return;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        atividades = r.atividades;
    }

    // Cada troca de seleção limpa o que depende dela e recarrega a lista
    // seguinte; os valores anteriores evitam o ciclo do próprio $effect.
    let cursoAnterior = 0;
    let unidadeAnterior = 0;
    let cursoMoodleAnterior = 0;
    let avaliacaoAnterior = 0;

    $effect(() => {
        if (cursoId === cursoAnterior) return;
        cursoAnterior = cursoId;
        limparSelecaoAbaixo('curso');
        void carregarUnidades(cursoId);
    });

    $effect(() => {
        if (unidadeId === unidadeAnterior) return;
        unidadeAnterior = unidadeId;
        limparSelecaoAbaixo('unidade');
        if (unidadeId > 0) {
            void Promise.all([carregarCursosMoodle(), carregarAvaliacoes()]);
        }
    });

    $effect(() => {
        if (cursoMoodleId === cursoMoodleAnterior) return;
        cursoMoodleAnterior = cursoMoodleId;
        limparSelecaoAbaixo('cursoMoodle');
        if (cursoMoodleId > 0) {
            void Promise.all([carregarEstudantes(), carregarAtividades()]);
        }
    });

    $effect(() => {
        if (avaliacaoId === avaliacaoAnterior) return;
        avaliacaoAnterior = avaliacaoId;
        void carregarNotasAvaliacao();
    });

    async function criarCampos(avaliacaoid: number): Promise<void> {
        if (!estudantes.length) {
            aoErro('Não há estudantes inscritos no curso que também estejam na turma do curso selecionado.');
            return;
        }
        const r = await operationApi<{ criados: number; notas: unknown }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_campos_criar', {
                unidadecurricularid: unidadeId,
                avaliacaoid,
                userids: estudantes.map((estudante) => estudante.id),
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        if (avaliacaoid > 0) {
            notasAvaliacao = normalizarNotas(r.notas);
            camposAvaliacao = true;
        } else {
            notasUnidade = normalizarNotas(r.notas);
            camposUnidade = true;
        }
        aoSucesso(r.criados > 0
            ? `Campo de nota criado para ${r.criados} estudante(s).`
            : 'Os campos de nota já existiam para esta seleção.');
    }

    /** Grava a nota digitada; vazio limpa o campo (AGENTS.md §14). */
    async function salvarNota(avaliacaoid: number, estudante: Estudante, evento: Event): Promise<void> {
        const alvo = evento.currentTarget as HTMLInputElement;
        const anterior = avaliacaoid > 0 ? notasAvaliacao[estudante.id] ?? null : notasUnidade[estudante.id] ?? null;
        const r = await operationApi<{ nota: number | null }>(config.apiUrl, config.sesskey,
            'avaliacao_aprendizagem_nota_salvar', {
                unidadecurricularid: unidadeId,
                avaliacaoid,
                userid: estudante.id,
                nota: alvo.value,
            });
        if (!r.ok) {
            alvo.value = anterior === null ? '' : String(anterior);
            aoErro(r.error);
            return;
        }
        if (avaliacaoid > 0) {
            notasAvaliacao = { ...notasAvaliacao, [estudante.id]: r.nota };
        } else {
            notasUnidade = { ...notasUnidade, [estudante.id]: r.nota };
        }
    }

    async function replicar(): Promise<void> {
        const r = await operationApi<{ atualizados: number; semnota: number; notas: unknown }>(
            config.apiUrl, config.sesskey, 'avaliacao_aprendizagem_replicar', {
                unidadecurricularid: unidadeId,
                avaliacaoid: avaliacaoId,
                courseid: cursoMoodleId,
                gradeitemid: atividadeId,
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        notasAvaliacao = normalizarNotas(r.notas);
        aoSucesso(r.semnota > 0
            ? `Notas replicadas para ${r.atualizados} estudante(s); ${r.semnota} sem nota na atividade.`
            : `Notas replicadas para ${r.atualizados} estudante(s).`);
    }

    function notaDe(mapa: Notas, userid: number): string {
        const valor = mapa[userid];
        return valor === null || valor === undefined ? '' : String(valor);
    }

    onMount(() => {
        void carregarCursos();
    });
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">Avaliação da aprendizagem</h3>
    <p class="sys-muted">
        Escolha o curso, a unidade didática e o curso do Moodle vinculado. Os
        estudantes são os inscritos nesse curso do Moodle que também estão na turma do curso.
    </p>

    <div class="gs-campos ga-campos">
        <SeletorUnico rotulo="Curso" opcoes={opcoesCursos} bind:selecionado={cursoId}
            placeholder="Selecione o curso" textoVazio="Nenhum curso com currículo vinculado." />
        <SeletorUnico rotulo="Unidade didática" opcoes={opcoesUnidades} bind:selecionado={unidadeId}
            placeholder="Selecione a unidade" textoVazio="Nenhuma unidade no currículo do curso." />
        <SeletorUnico rotulo="Curso do Moodle" opcoes={opcoesCursosMoodle} bind:selecionado={cursoMoodleId}
            placeholder="Selecione o curso do Moodle"
            textoVazio="Nenhum curso do Moodle vinculado à unidade." />
    </div>

    <fieldset class="gs-fluxo ga-bloco">
        <legend>Estudantes</legend>
        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando estudantes…</p>
        {:else if !estudantes.length}
            <p class="sys-vazio">{mensagemEstudantes}</p>
        {:else}
            <p class="sys-muted">{estudantes.length} estudante(s) na turma do curso.</p>
            <div class="overflow-x-auto">
                <table class="sys-table">
                    <thead>
                        <tr>
                            <th scope="col">Estudante</th>
                            <th scope="col">E-mail</th>
                            <th scope="col">Nota da unidade</th>
                            <th scope="col">Nota da avaliação</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each estudantes as estudante (estudante.id)}
                            <tr>
                                <td>{estudante.nome}</td>
                                <td class="sys-muted">{estudante.email || SEM_DATA}</td>
                                <td>
                                    {#if camposUnidade}
                                        <input class="sys-input ga-nota" type="text" inputmode="decimal"
                                            autocomplete="off" aria-label={`Nota da unidade de ${estudante.nome}`}
                                            value={notaDe(notasUnidade, estudante.id)}
                                            onchange={(evento) => void salvarNota(0, estudante, evento)}
                                            disabled={unidadeId <= 0} />
                                    {:else}
                                        <span class="sys-muted">{SEM_DATA}</span>
                                    {/if}
                                </td>
                                <td>
                                    {#if camposAvaliacao}
                                        <input class="sys-input ga-nota" type="text" inputmode="decimal"
                                            autocomplete="off" aria-label={`Nota da avaliação de ${estudante.nome}`}
                                            value={notaDe(notasAvaliacao, estudante.id)}
                                            onchange={(evento) => void salvarNota(avaliacaoId, estudante, evento)}
                                            disabled={avaliacaoId <= 0} />
                                    {:else}
                                        <span class="sys-muted">{SEM_DATA}</span>
                                    {/if}
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
            <div class="gs-rodape">
                <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-sm"
                    onclick={() => (confirmarUnidade = true)} disabled={!estudantes.length}>
                    Criar campo de nota da unidade
                </button>
            </div>
        {/if}
    </fieldset>

    <fieldset class="gs-fluxo ga-bloco">
        <legend>Avaliação da unidade didática</legend>
        <div class="gs-campos ga-campos">
            <SeletorUnico rotulo="Avaliação" opcoes={opcoesAvaliacoes} bind:selecionado={avaliacaoId}
                placeholder="Selecione a avaliação"
                textoVazio="Nenhuma avaliação cadastrada para esta unidade didática." />
        </div>
        <div class="gs-rodape">
            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-sm"
                onclick={() => (confirmarAvaliacao = true)}
                disabled={avaliacaoId <= 0 || !estudantes.length}>
                Criar campo de nota da avaliação
            </button>
        </div>
    </fieldset>

    <fieldset class="gs-fluxo ga-bloco">
        <legend>Livro de notas</legend>
        <p class="sys-muted">
            Replica a nota obtida por cada estudante na atividade escolhida nos campos da
            avaliação selecionada.
        </p>
        <div class="gs-campos ga-campos">
            <SeletorUnico rotulo="Atividade do livro de notas" opcoes={opcoesAtividades} bind:selecionado={atividadeId}
                placeholder="Selecione a atividade"
                textoVazio="Nenhuma atividade com nota neste curso do Moodle." />
        </div>
        <div class="gs-rodape">
            <button type="button" class="sys-btn sys-btn-primary sys-btn-sm"
                onclick={() => (confirmarReplicar = true)}
                disabled={atividadeId <= 0 || !camposAvaliacao || avaliacaoId <= 0}>
                Replicar notas na avaliação
            </button>
        </div>
        {#if atividadeId > 0 && !camposAvaliacao}
            <p class="sys-alert sys-alert-info" role="status">
                Crie os campos de nota da avaliação antes de replicar.
            </p>
        {/if}
    </fieldset>
</div>

<DialogoConfirmacao aberto={confirmarUnidade} titulo="Criar campo de nota da unidade"
    mensagem={`Criar um campo de nota da unidade para cada um dos ${estudantes.length} estudante(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Criar campos"
    aoConfirmar={() => {
        confirmarUnidade = false;
        void criarCampos(0);
    }}
    aoCancelar={() => (confirmarUnidade = false)} />

<DialogoConfirmacao aberto={confirmarAvaliacao} titulo="Criar campo de nota da avaliação"
    mensagem={`Criar um campo de nota de "${avaliacaoSelecionada}" para cada um dos ${estudantes.length} estudante(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Criar campos"
    aoConfirmar={() => {
        confirmarAvaliacao = false;
        void criarCampos(avaliacaoId);
    }}
    aoCancelar={() => (confirmarAvaliacao = false)} />

<DialogoConfirmacao aberto={confirmarReplicar} titulo="Replicar notas do livro de notas"
    mensagem={`Replicar a nota de "${atividadeSelecionada}" nos campos da avaliação "${avaliacaoSelecionada}"? Os valores já lançados serão sobrescritos. A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Replicar notas"
    aoConfirmar={() => {
        confirmarReplicar = false;
        void replicar();
    }}
    aoCancelar={() => (confirmarReplicar = false)} />

<style>
    /* Só o que é local: as linhas de campos em várias colunas e a largura do campo
       de nota. A caixa do grupo vem de .gs-fluxo, o rodapé de ações de .gs-rodape e
       a grade de campos de .gs-campos (styles/theme.css). */
    .ga-bloco {
        gap: 0.6rem;
        /* A caixa é item da grade do formulário: sem isto o fieldset encolhe até
           o conteúdo e a tabela de estudantes estoura a largura do drawer. */
        min-width: 0;
    }
    .ga-campos {
        grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
    }
    .ga-nota {
        width: 7rem;
    }
</style>
