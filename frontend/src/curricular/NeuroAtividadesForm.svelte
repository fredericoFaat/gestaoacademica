<script lang="ts">
    // Atividades para a neuroaprendizagem (seção de neuroaprendizagem do fluxo
    // "Itens avaliativos e neuroaprendizagem"): unidade curricular → curso do
    // Moodle vinculado → quizzes e lessons do curso, em multiseleção. A gravação
    // é uma linha por par unidade + curso (AGENTS.md §6, §9 e §14).
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Opcao, CursoMoodleNeuro, RegistroNeuroAtividade } from '../gestao/types';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import MultiSelect from '../gestao/MultiSelect.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';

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

    type Unidade = { id: number; name: string; code: string };
    type Atividade = { id: number; name: string };

    let unidades = $state<Opcao[]>([]);
    let cursos = $state<CursoMoodleNeuro[]>([]);
    let quizzes = $state<Opcao[]>([]);
    let lessons = $state<Opcao[]>([]);

    // Os valores de partida vêm do registro na edição, dentro do onMount (como nos
    // demais formulários): nada de ler a prop no inicializador do estado.
    let unidadeId = $state(0);
    let courseId = $state(0);
    let quizids = $state<number[]>([]);
    let lessonids = $state<number[]>([]);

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

    async function salvar(): Promise<void> {
        const r = await operationApi<{ registro: RegistroNeuroAtividade }>(config.apiUrl, config.sesskey,
            'neuro_atividade_salvar', {
                id: registro?.id ?? 0,
                unidadecurricularid: unidadeId,
                courseid: courseId,
                quizids,
                lessonids,
            });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSalvo('Atividades de neuroaprendizagem salvas.');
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
        unidadeId = inicial.unidadecurricularid;
        courseId = inicial.courseid;
        quizids = [...inicial.quizids];
        lessonids = [...inicial.lessonids];
        void Promise.all([
            carregarCursos(inicial.unidadecurricularid),
            carregarAtividades(inicial.courseid),
        ]);
    });
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {registro ? 'Editar: atividades para neuroaprendizagem' : 'Nova: atividades para neuroaprendizagem'}
    </h3>
    <p class="sys-muted">
        Escolha a unidade curricular e o curso do Moodle vinculado a ela; depois marque os
        quizzes e as lessons do curso que alimentam o relatório de neuroaprendizagem.
    </p>

    <form class="gs-campos na-campos" onsubmit={(evento) => { evento.preventDefault(); confirmar = true; }}>
        <SeletorUnico rotulo="Unidade curricular" opcoes={unidades} bind:selecionado={unidadeId}
            placeholder="Selecione a unidade curricular"
            textoVazio="Nenhuma unidade curricular cadastrada."
            desabilitado={unidades.length === 0} />

        <SeletorUnico rotulo="Curso do Moodle vinculado" opcoes={opcoesCursos} bind:selecionado={courseId}
            placeholder="Selecione o curso do Moodle"
            textoVazio="Nenhum curso do Moodle vinculado à unidade curricular."
            desabilitado={cursos.length === 0} />

        <MultiSelect rotulo="Quizzes do curso" opcoes={quizzes} bind:selecionados={quizids}
            textoVazio="Nenhum quiz neste curso do Moodle." />
        <MultiSelect rotulo="Lessons do curso" opcoes={lessons} bind:selecionados={lessonids}
            textoVazio="Nenhuma lesson neste curso do Moodle." />

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando as listas do curso…</p>
        {/if}

        <div class="gs-rodape">
            {#if registro}
                <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
            {/if}
            <button type="submit" class="sys-btn sys-btn-primary" disabled={carregando}>Salvar</button>
        </div>
    </form>
</div>

<DialogoConfirmacao aberto={confirmar}
    titulo="Salvar atividades de neuroaprendizagem"
    mensagem={`Gravar as atividades de "${unidadeSelecionada}" no curso "${cursoSelecionado}": ${quizids.length} quiz(zes) e ${lessonids.length} lesson(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmar = false;
        void salvar();
    }}
    aoCancelar={() => (confirmar = false)} />

<style>
    .na-campos {
        grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
    }
    .na-campos :global(.gs-rodape) {
        grid-column: 1 / -1;
    }
</style>
