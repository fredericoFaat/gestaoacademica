<script lang="ts">
    // Atividades especializadas (seção de neuroaprendizagem do fluxo
    // "Itens avaliativos e neuroaprendizagem"): unidade didática → curso do
    // Moodle vinculado → quizzes e lessons do curso, em multiseleção. A gravação
    // é uma linha por par unidade + curso (AGENTS.md §6, §9 e §14).
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
        import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao, CursoMoodleNeuro, RegistroNeuroAtividade } from '../lib/types';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CadastroPlano from '../gestao/CadastroPlano.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { BrainOutline } from 'flowbite-svelte-icons';

    let {
        config,
        registro = null,
        aoSalvo,
        aoErro,
        aoCancelar,
    }: {
        config: ConfigApp;
        registro?: RegistroNeuroAtividade | null;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        aoCancelar: () => void;
    } = $props();

    type Unidade = { id: number; name: string; title: string };
    type Atividade = { id: number; name: string };

    let unidades = $state<Opcao[]>([]);
    let cursos = $state<CursoMoodleNeuro[]>([]);
    let quizzes = $state<Opcao[]>([]);
    let lessons = $state<Opcao[]>([]);

    // Os valores de partida vêm do registro na edição, dentro do onMount (como nos
    // demais formulários): nada de ler a prop no inicializador do estado.
    let unidadeId = $state(0);
    let courseId = $state(0);
    // Área que a seleção atende: a mesma lista de `neuro_atividades::AREAS`.
    const AREAS = [
        { valor: 'neuroaprendizagem', rotulo: 'Neuroaprendizagem' },
        { valor: 'psicopedagogia', rotulo: 'Psicopedagogia' },
        { valor: 'coordenacao', rotulo: 'Coordenação pedagógica' },
    ];
    let area = $state('neuroaprendizagem');
    let quizids = $state<number[]>([]);
    let lessonids = $state<number[]>([]);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);

    let carregando = $state(false);
    let confirmar = $state(false);
    // Tokens por seleção: resposta atrasada de uma troca rápida não sobrescreve a
    // lista da seleção atual.
    let tokenCursos = 0;
    let tokenAtividades = 0;
    // Valores anteriores evitam o ciclo do próprio $effect ao editar: na edição
    // as listas já vêm carregadas e a seleção gravada não pode ser limpa.
    let unidadeAnterior = 0;
    let cursoAnterior = 0;

    const opcoesCursos = $derived<Opcao[]>(cursos.map((curso) => ({ id: curso.id, nome: curso.fullname })));
    const unidadeSelecionada = $derived(unidades.find((u) => u.id === unidadeId)?.nome ?? '');
    const cursoSelecionado = $derived(cursos.find((c) => c.id === courseId)?.fullname ?? '');
    // Padrão do plano de aprendizagem (CadastroPlano): área, contagens e as
    // atividades escolhidas à esquerda.
    const rotuloArea = $derived(AREAS.find((item) => item.valor === area)?.rotulo ?? area);
    const camposPreenchidos = $derived(
        [unidadeId > 0, courseId > 0, quizids.length + lessonids.length > 0].filter(Boolean).length,
    );

    async function carregarUnidades(): Promise<void> {
        const r = await operationApi<{ unidades: Unidade[] }>(config.apiUrl, config.sesskey, 'neuro_unidades');
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        unidades = r.unidades.map((unidade) => ({ id: unidade.id, nome: unidade.name }));
    }

    async function carregarCursos(unidadeid: number): Promise<void> {
        const token = ++tokenCursos;
        cursos = [];
        if (unidadeid <= 0) return;
        carregando = true;
        const r = await operationApi<{ cursos: CursoMoodleNeuro[] }>(config.apiUrl, config.sesskey, 'neuro_cursos', {
            unidadecurricularid: unidadeid,
        });
        if (token !== tokenCursos) return;
        carregando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        cursos = r.cursos;
    }

    async function carregarAtividades(courseid: number): Promise<void> {
        const token = ++tokenAtividades;
        quizzes = [];
        lessons = [];
        if (courseid <= 0) return;
        carregando = true;
        const [rq, rl] = await Promise.all([
            operationApi<{ quizzes: Atividade[] }>(config.apiUrl, config.sesskey, 'neuro_quizzes', { courseid }),
            operationApi<{ lessons: Atividade[] }>(config.apiUrl, config.sesskey, 'neuro_lessons', { courseid }),
        ]);
        if (token !== tokenAtividades) return;
        carregando = false;
        if (!rq.ok) {
            aoErro(rq.error);
            return;
        }
        if (!rl.ok) {
            aoErro(rl.error);
            return;
        }
        quizzes = rq.quizzes.map((item) => ({ id: item.id, nome: item.name }));
        lessons = rl.lessons.map((item) => ({ id: item.id, nome: item.name }));
    }

    // Trocar a unidade limpa o curso e as atividades; trocar o curso limpa só as
    // atividades (a seleção é do curso escolhido).
    $effect(() => {
        if (unidadeId === unidadeAnterior) return;
        unidadeAnterior = unidadeId;
        courseId = 0;
        quizids = [];
        lessonids = [];
        void carregarCursos(unidadeId);
    });

    $effect(() => {
        if (courseId === cursoAnterior) return;
        cursoAnterior = courseId;
        quizids = [];
        lessonids = [];
        void carregarAtividades(courseId);
    });

    /** Limpa a seleção para cadastrar outra atividade especializada. */
    function limpar(): void {
        unidadeId = 0;
        courseId = 0;
        area = 'neuroaprendizagem';
        quizids = [];
        lessonids = [];
        arquivado = false;
    }

    async function salvar(): Promise<void> {
        const r = await operationApi<{ registro: RegistroNeuroAtividade }>(config.apiUrl, config.sesskey,
            'neuro_atividade_salvar', {
                id: registro?.id ?? 0,
                unidadecurricularid: unidadeId,
                courseid: courseId,
                area,
                quizids,
                arquivado,
                lessonids,
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSalvo('Atividades especializadas salvas.');
    }

    onMount(async () => {
        await carregarUnidades();
        const inicial = registro;
        if (!inicial) {
            return;
        }
        // Marca os valores de partida antes de atribuir os ids: sem isso o $effect
        // seguinte trataria a seleção gravada como uma troca e a limparia.
        unidadeAnterior = inicial.unidadecurricularid;
        cursoAnterior = inicial.courseid;
        area = inicial.area || 'neuroaprendizagem';
        unidadeId = inicial.unidadecurricularid;
        courseId = inicial.courseid;
        quizids = [...inicial.quizids];
        lessonids = [...inicial.lessonids];
        arquivado = estaArquivado((inicial as { arquivado?: unknown }).arquivado);
        void Promise.all([
            carregarCursos(inicial.unidadecurricularid),
            carregarAtividades(inicial.courseid),
        ]);
    });
</script>

{#snippet icone()}<BrainOutline />{/snippet}

<div class="gs-acesso">
    <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). O
         registro é o par unidade + curso, sem Título próprio. -->
    <CadastroPlano idTitulo="neuro-titulo"
        titulo={registro ? 'Editar atividades especializadas' : 'Novas atividades especializadas'}
        raiz="Atividades especializadas" {icone}
        selos={[
            { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
            { texto: rotuloArea, tom: 'info' },
            unidadeSelecionada ? { texto: unidadeSelecionada, tom: 'neutro' } : { texto: 'Sem unidade', tom: 'aviso' },
            cursoSelecionado ? { texto: cursoSelecionado, tom: 'neutro' } : { texto: 'Sem curso', tom: 'aviso' },
            { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
        ]}
        preenchidos={camposPreenchidos} campos={3}
        relacoes={[
            { titulo: 'Quizzes', itens: quizzes.filter((q) => quizids.includes(q.id)),
                vazio: courseId > 0 ? 'Nenhum quiz escolhido.' : 'Escolha o curso para listar os quizzes.',
                aoRemover: (id: number) => (quizids = quizids.filter((x) => x !== id)) },
            { titulo: 'Lessons', itens: lessons.filter((l) => lessonids.includes(l.id)),
                vazio: courseId > 0 ? 'Nenhuma lesson escolhida.' : 'Escolha o curso para listar as lessons.',
                aoRemover: (id: number) => (lessonids = lessonids.filter((x) => x !== id)) },
        ]}
        seletor={atividadesDoCurso} tituloSeletor="Atividades do curso"
        indicadores={[
            { rotulo: 'Quizzes', texto: `${quizids.length} / ${quizzes.length}` },
            { rotulo: 'Lessons', texto: `${lessonids.length} / ${lessons.length}` },
            { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
        ]}
        {topo} {acoes} aoEnviar={(evento) => { evento.preventDefault(); confirmar = true; }}>
        {#snippet dados()}
            <div class="na-campo">
                <label class="sys-label" for="neuro-area">Área</label>
                <select id="neuro-area" class="sys-selecao" bind:value={area}>
                    {#each AREAS as opcao (opcao.valor)}
                        <option value={opcao.valor}>{opcao.rotulo}</option>
                    {/each}
                </select>
            </div>
            <SeletorUnico rotulo="Unidade didática" opcoes={unidades} bind:selecionado={unidadeId}
                placeholder="Selecione a unidade didática"
                textoVazio="Nenhuma unidade didática cadastrada." />
            <SeletorUnico rotulo="Curso do Moodle vinculado" opcoes={opcoesCursos} bind:selecionado={courseId}
                placeholder="Selecione o curso do Moodle"
                textoVazio="Nenhum curso do Moodle vinculado à unidade didática." />
            <CampoArquivado id="neuro-arquivado" bind:arquivado={arquivado} />
        {/snippet}
    </CadastroPlano>
</div>

{#snippet topo()}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet atividadesDoCurso()}
    <MultiSelect rotulo="Quizzes do curso" opcoes={quizzes} bind:selecionados={quizids}
        textoVazio="Nenhum quiz neste curso do Moodle." />
    <MultiSelect rotulo="Lessons do curso" opcoes={lessons} bind:selecionados={lessonids}
        textoVazio="Nenhuma lesson neste curso do Moodle." />
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando as listas do curso…</p>
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={carregando}>Salvar</button>
{/snippet}

<DialogoConfirmacao aberto={confirmar}
    titulo="Salvar atividades especializadas"
    mensagem={`Gravar as atividades de "${unidadeSelecionada}" no curso "${cursoSelecionado}": ${quizids.length} quiz(zes) e ${lessonids.length} lesson(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmar = false;
        void salvar();
    }}
    aoCancelar={() => (confirmar = false)} />

<style>
    .na-campo {
        display: grid;
        gap: 0.35rem;
        align-content: start;
    }
</style>
