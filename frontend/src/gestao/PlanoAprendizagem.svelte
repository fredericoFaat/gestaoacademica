<script lang="ts">
    /**
     * Plano de aprendizagem do discente (serviço da Gestão, somente leitura).
     *
     * Um plano por curso acadêmico em que uma turma do usuário está vinculada:
     * o perfil por competências do vínculo com as suas competências e as unidades
     * didáticas do curso, cada uma com as ementas e os conteúdos curriculares. A
     * situação de cada item é a do Relatório discente (`_historico_status`): o
     * servidor monta os dois pela mesma rotina, então a tela só relê.
     *
     * **Layout** (referência `PlanodeAprendizagem.png`): mestre-detalhe. À
     * esquerda, o curso com o progresso geral, a lista das unidades didáticas
     * (filtro por tipo) e o card do perfil de competências; à direita, o detalhe
     * da unidade escolhida — abas Ementas, Competências da Unidade e Progresso, e
     * os indicadores em anel — ou o do perfil, quando o card dele é escolhido.
     *
     * **Percentuais**: o progresso é sempre de conteúdos curriculares concluídos
     * sobre o total do recorte (curso, unidade, ementa ou competência), contando
     * cada conteúdo uma vez. O percentual de cada competência do curso vem do
     * servidor; o da unidade e o da ementa saem dos mesmos dados, na tela.
     *
     * **Reativo**: com a aba visível, a cada `INTERVALO_MS` a tela pede só a
     * assinatura das situações (`plano_aprendizagem_assinatura`, uma leitura
     * leve) e relê o plano quando ela muda — sem trocar a tela pelo
     * "Carregando…" e mantendo a unidade, a ementa e a aba escolhidas. Os itens
     * que mudaram ficam destacados por `DESTAQUE_MS` e a mudança é anunciada em
     * `role="status"`. Voltar para a aba também relê.
     */
    import { onMount, tick } from 'svelte';
    import {
        BadgeCheckOutline,
        BookOpenOutline,
        ChartOutline,
        CheckCircleOutline,
        ChevronRightOutline,
        ClockOutline,
        CogOutline,
        GraduationCapOutline,
        HomeOutline,
        InfoCircleOutline,
        ListOutline,
        StarOutline,
        UserOutline,
    } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';

    type Situacao = 'concluido' | 'nao_concluido' | 'em_andamento';

    interface Conteudo {
        id: number;
        titulo: string;
        descricao: string;
        teoria: boolean;
        pratica: boolean;
        situacao: Situacao;
        /** Competências do conteúdo que também estão no perfil do curso. */
        competencias: { id: number; titulo: string }[];
    }
    interface Ementa {
        id: number;
        titulo: string;
        descricao: string;
        situacao: Situacao;
        conteudos: Conteudo[];
    }
    interface Unidade {
        id: number;
        titulo: string;
        sigla: string;
        descricao: string;
        tipo: string;
        modulo: string;
        periodo: string;
        cargahoraria: number;
        situacao: Situacao;
        ementas: Ementa[];
    }
    interface Competencia {
        id: number;
        titulo: string;
        descricao: string;
        /** Conteúdos curriculares do plano que têm a competência. */
        conteudos: number;
        /** Quantos desses conteúdos estão concluídos. */
        concluidos: number;
        /** Concluídos ÷ conteúdos, em %; null quando nenhum conteúdo tem a competência. */
        percentual: number | null;
    }
    interface Perfil {
        id: number;
        titulo: string;
        sigla: string;
        descricao: string;
        competencias: Competencia[];
    }
    type Contagem = Record<Situacao, number> & { total: number };
    interface Plano {
        curso: { id: number; titulo: string; situacao: Situacao };
        perfis: Perfil[];
        unidades: Unidade[];
        resumo: { unidades: Contagem; ementas: Contagem; conteudos: Contagem };
    }
    /** Progresso de um recorte: concluídos sobre o total (null sem conteúdo). */
    interface Progresso {
        concluidos: number;
        total: number;
        percentual: number | null;
    }
    /** Competência no recorte da unidade ou da ementa. */
    interface CompetenciaRecorte extends Progresso {
        id: number;
        titulo: string;
        descricao: string;
        numero: number;
    }
    type Aba = 'ementas' | 'competencias' | 'progresso';

    interface Props {
        config: { apiUrl: string; sesskey: string };
        aoErro?: (texto: string) => void;
    }

    let { config, aoErro }: Props = $props();

    const ROTULOS: Record<Situacao, string> = {
        concluido: 'Concluído',
        em_andamento: 'Em andamento',
        nao_concluido: 'Não concluído',
    };
    /** Rótulo plural do filtro por tipo de unidade (as categorias fixas do cadastro). */
    const PLURAIS: Record<string, string> = {
        Disciplina: 'Disciplinas',
        'Estágio supervisionado': 'Estágios',
        'Atividade complementar': 'Atividades complementares',
        'Projeto didático': 'Projetos',
    };
    const ABAS: { valor: Aba; rotulo: string }[] = [
        { valor: 'ementas', rotulo: 'Ementas' },
        { valor: 'competencias', rotulo: 'Competências da Unidade' },
        { valor: 'progresso', rotulo: 'Progresso' },
    ];

    /** Intervalo da consulta da assinatura (só com a aba visível). */
    const INTERVALO_MS = 10_000;
    /** Tempo do destaque do item que mudou de situação. */
    const DESTAQUE_MS = 8_000;

    let planos = $state<Plano[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let assinatura = '';
    let consultando = false;
    /** Itens que mudaram na última releitura (`tipo:id`), destacados por um tempo. */
    let alterados = $state<Set<string>>(new Set());
    let anuncio = $state('');
    let limparDestaque: ReturnType<typeof setTimeout> | undefined;

    // Escolhas da tela: sobrevivem à releitura automática (ids, não objetos).
    let cursoId = $state(0);
    let unidadeId = $state(0);
    let ementaId = $state(0);
    let filtroTipo = $state('');
    let aba = $state<Aba>('ementas');
    /** Lado direito: o detalhe da unidade ou o do perfil de competências. */
    let vista = $state<'unidade' | 'perfil'>('unidade');
    let botoesAba: HTMLButtonElement[] = $state([]);

    const plano = $derived(planos.find((p) => p.curso.id === cursoId) ?? planos[0] ?? null);
    const tipos = $derived.by(() => {
        const contagem = new Map<string, number>();
        for (const unidade of plano?.unidades ?? []) {
            contagem.set(unidade.tipo, (contagem.get(unidade.tipo) ?? 0) + 1);
        }
        return [...contagem.entries()];
    });
    const unidadesVisiveis = $derived(
        (plano?.unidades ?? []).filter((unidade) => filtroTipo === '' || unidade.tipo === filtroTipo),
    );
    const unidade = $derived(plano?.unidades.find((u) => u.id === unidadeId) ?? plano?.unidades[0] ?? null);
    const ementa = $derived(unidade?.ementas.find((e) => e.id === ementaId) ?? unidade?.ementas[0] ?? null);
    /** Índice da ementa na unidade: numera "Ementa N" e os conteúdos "N.M". */
    const indiceEmenta = $derived(unidade && ementa ? unidade.ementas.indexOf(ementa) : -1);

    /** Competências do perfil do curso por id: título, descrição e número "C1, C2…". */
    const competenciasDoCurso = $derived.by(() => {
        const mapa = new Map<number, { titulo: string; descricao: string; numero: number }>();
        let numero = 0;
        for (const perfil of plano?.perfis ?? []) {
            for (const competencia of perfil.competencias) {
                if (!mapa.has(competencia.id)) {
                    numero++;
                    mapa.set(competencia.id, { titulo: competencia.titulo, descricao: competencia.descricao, numero });
                }
            }
        }
        return mapa;
    });

    const progressoCurso = $derived(
        plano ? calcular(plano.resumo.conteudos.concluido, plano.resumo.conteudos.total) : calcular(0, 0),
    );
    /** Progresso do perfil: a média dos percentuais das competências que têm conteúdo. */
    function progressoPerfil(perfil: Perfil): number | null {
        const valores = perfil.competencias
            .map((competencia) => competencia.percentual)
            .filter((valor): valor is number => valor !== null);
        return valores.length > 0 ? Math.round(valores.reduce((a, b) => a + b, 0) / valores.length) : null;
    }
    const progressoPerfis = $derived.by(() => {
        const valores = (plano?.perfis ?? []).map(progressoPerfil).filter((v): v is number => v !== null);
        return valores.length > 0 ? Math.round(valores.reduce((a, b) => a + b, 0) / valores.length) : null;
    });

    function calcular(concluidos: number, total: number): Progresso {
        return { concluidos, total, percentual: total > 0 ? Math.round((concluidos * 100) / total) : null };
    }

    /** Conteúdos distintos das ementas (o mesmo conteúdo em duas ementas conta uma vez). */
    function conteudosDe(ementas: Ementa[]): Conteudo[] {
        const vistos = new Map<number, Conteudo>();
        for (const item of ementas) {
            for (const conteudo of item.conteudos) {
                vistos.set(conteudo.id, conteudo);
            }
        }
        return [...vistos.values()];
    }

    function progressoDe(ementas: Ementa[]): Progresso {
        const conteudos = conteudosDe(ementas);
        return calcular(conteudos.filter((c) => c.situacao === 'concluido').length, conteudos.length);
    }

    /** Competências do perfil presentes nos conteúdos do recorte, com o progresso delas ali. */
    function competenciasDe(ementas: Ementa[]): CompetenciaRecorte[] {
        const contagem = new Map<number, { total: number; concluidos: number }>();
        for (const conteudo of conteudosDe(ementas)) {
            for (const competencia of conteudo.competencias) {
                const atual = contagem.get(competencia.id) ?? { total: 0, concluidos: 0 };
                atual.total++;
                if (conteudo.situacao === 'concluido') {
                    atual.concluidos++;
                }
                contagem.set(competencia.id, atual);
            }
        }
        const lista: CompetenciaRecorte[] = [];
        for (const [id, valor] of contagem) {
            const dados = competenciasDoCurso.get(id);
            lista.push({
                id,
                titulo: dados?.titulo ?? '',
                descricao: dados?.descricao ?? '',
                numero: dados?.numero ?? 0,
                ...calcular(valor.concluidos, valor.total),
            });
        }
        return lista.sort((a, b) => a.numero - b.numero);
    }

    const progressoUnidade = $derived(unidade ? progressoDe(unidade.ementas) : calcular(0, 0));
    const competenciasUnidade = $derived(unidade ? competenciasDe(unidade.ementas) : []);
    const competenciasEmenta = $derived(ementa ? competenciasDe([ementa]) : []);
    const ementasConcluidas = $derived(unidade?.ementas.filter((e) => e.situacao === 'concluido').length ?? 0);
    const competenciasCompletas = $derived(competenciasUnidade.filter((c) => c.percentual === 100).length);

    /** Rótulo da unidade: "SIGLA – Título" quando a sigla é própria. */
    function nomeUnidade(item: Unidade): string {
        return item.sigla && item.sigla !== item.titulo ? `${item.sigla} – ${item.titulo}` : item.titulo;
    }

    function abordagem(conteudo: Conteudo): string {
        return conteudo.teoria && conteudo.pratica ? 'Te/Pr' : conteudo.teoria ? 'Te' : conteudo.pratica ? 'Pr' : '';
    }

    function textoPercentual(valor: number | null): string {
        return valor === null ? SEM_DATA : `${valor}%`;
    }

    /** Mesmo tom do Relatório discente, para a situação ler igual nas duas telas. */
    function tom(situacao: Situacao): 'sucesso' | 'aviso' | 'neutro' {
        return situacao === 'concluido' ? 'sucesso' : situacao === 'em_andamento' ? 'aviso' : 'neutro';
    }

    function mudou(chave: string): boolean {
        return alterados.has(chave);
    }

    function escolherUnidade(id: number): void {
        unidadeId = id;
        ementaId = 0;
        vista = 'unidade';
    }

    function escolherCurso(id: number): void {
        cursoId = id;
        unidadeId = 0;
        ementaId = 0;
        filtroTipo = '';
        vista = 'unidade';
    }

    /** Abas com setas, Home e End (padrão WAI-ARIA de tabs). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const destino = evento.key === 'ArrowRight' ? (indice + 1) % ABAS.length
            : evento.key === 'ArrowLeft' ? (indice - 1 + ABAS.length) % ABAS.length
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? ABAS.length - 1 : -1;
        if (destino < 0) {
            return;
        }
        evento.preventDefault();
        aba = ABAS[destino].valor;
        await tick();
        botoesAba[destino]?.focus();
    }

    /**
     * Estado de cada item dos planos, por chave: a situação do curso, da unidade,
     * da ementa e do conteúdo, e o percentual de cada competência do perfil.
     */
    function situacoes(lista: Plano[]): Map<string, string> {
        const mapa = new Map<string, string>();
        for (const item of lista) {
            mapa.set(`curso:${item.curso.id}`, item.curso.situacao);
            for (const perfil of item.perfis) {
                for (const competencia of perfil.competencias) {
                    mapa.set(`competencia:${item.curso.id}:${perfil.id}:${competencia.id}`, String(competencia.percentual));
                }
            }
            for (const u of item.unidades) {
                mapa.set(`unidade:${u.id}`, u.situacao);
                for (const e of u.ementas) {
                    mapa.set(`ementa:${e.id}`, e.situacao);
                    for (const conteudo of e.conteudos) {
                        mapa.set(`conteudo:${conteudo.id}`, conteudo.situacao);
                    }
                }
            }
        }
        return mapa;
    }

    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            carregando = true;
        }
        const r = await operationApi<{ planos: Plano[]; assinatura: string }>(
            config.apiUrl, config.sesskey, 'plano_aprendizagem_listar', {});
        carregando = false;
        if (!r.ok) {
            // Na releitura automática o erro não vira toast a cada 10s: fica no
            // alerta da tela até a próxima leitura dar certo.
            erro = r.error;
            if (!silencioso) {
                aoErro?.(r.error);
            }
            return;
        }
        erro = '';
        const novos = r.planos ?? [];
        if (silencioso) {
            const antes = situacoes(planos);
            const mudaram = new Set<string>();
            for (const [chave, situacao] of situacoes(novos)) {
                if (antes.has(chave) && antes.get(chave) !== situacao) {
                    mudaram.add(chave);
                }
            }
            if (mudaram.size > 0) {
                alterados = mudaram;
                anuncio = mudaram.size === 1
                    ? '1 item do plano foi atualizado.'
                    : `${mudaram.size} itens do plano foram atualizados.`;
                clearTimeout(limparDestaque);
                limparDestaque = setTimeout(() => {
                    alterados = new Set();
                }, DESTAQUE_MS);
            }
        }
        planos = novos;
        assinatura = String(r.assinatura ?? '');
    }

    /** Consulta leve: só relê o plano quando as situações mudaram no servidor. */
    async function conferir(): Promise<void> {
        if (consultando || carregando || document.visibilityState !== 'visible') {
            return;
        }
        consultando = true;
        const r = await operationApi<{ assinatura: string }>(
            config.apiUrl, config.sesskey, 'plano_aprendizagem_assinatura', {});
        if (r.ok && String(r.assinatura ?? '') !== assinatura) {
            await carregar(true);
        }
        consultando = false;
    }

    onMount(() => {
        void carregar();
        // A situação muda no Relatório discente (outra tela, outro usuário): ao
        // voltar para a aba, o plano relê sem trocar a tela pelo "Carregando…".
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') {
                void conferir();
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);
        const relogio = setInterval(() => void conferir(), INTERVALO_MS);
        return () => {
            document.removeEventListener('visibilitychange', aoVoltar);
            clearInterval(relogio);
            clearTimeout(limparDestaque);
        };
    });
</script>

{#snippet barra(percentual: number | null, rotulo: string, parcial = false)}
    <!-- Barra de progresso: verde do tema; "em andamento" (sem percentual próprio)
         mostra metade em âmbar, com o texto dizendo a situação. -->
    <span class="gs-pa-trilho" role="progressbar" aria-label={rotulo}
        aria-valuemin="0" aria-valuemax="100" aria-valuenow={percentual ?? undefined}
        aria-valuetext={parcial ? 'Em andamento' : textoPercentual(percentual)}>
        <span class="gs-pa-barra" class:gs-pa-barra-parcial={parcial}
            style:width={parcial ? '50%' : `${percentual ?? 0}%`}></span>
    </span>
{/snippet}

{#snippet anel(percentual: number | null, rotulo: string)}
    <span class="gs-pa-anel" role="img" aria-label={`${rotulo}: ${textoPercentual(percentual)}`}
        style:--gs-pa-valor={`${percentual ?? 0}`}>
        <span aria-hidden="true">{textoPercentual(percentual)}</span>
    </span>
{/snippet}

{#snippet iconeTipo(tipo: string)}
    {#if tipo.startsWith('Estágio')}
        <UserOutline />
    {:else if tipo.startsWith('Projeto')}
        <CogOutline />
    {:else if tipo.startsWith('Atividade')}
        <StarOutline />
    {:else}
        <BookOpenOutline />
    {/if}
{/snippet}

{#snippet marcaSituacao(situacao: Situacao)}
    {#if situacao === 'concluido'}
        <span class="gs-pa-marca gs-pa-marca-ok"><CheckCircleOutline /></span>
    {:else if situacao === 'em_andamento'}
        <span class="gs-pa-marca gs-pa-marca-andamento"><ClockOutline /></span>
    {:else}
        <span class="gs-pa-marca gs-pa-marca-vazia"></span>
    {/if}
{/snippet}

<div class="gs-pa">
    <!-- Anúncio da mudança de situação vinda do Relatório discente. -->
    <p class="gs-pa-anuncio" role="status" aria-live="polite">{anuncio}</p>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando os planos de aprendizagem…</p>
    {:else if !erro && (planos.length === 0 || !plano)}
        <p class="sys-vazio">Nenhum plano de aprendizagem: a sua turma ainda não está vinculada a um curso.</p>
    {:else if plano}
        {#if planos.length > 1}
            <div class="gs-pa-cursos" role="group" aria-label="Cursos com plano de aprendizagem">
                {#each planos as item (item.curso.id)}
                    <button type="button" class="gs-pa-chip" aria-pressed={item.curso.id === plano.curso.id}
                        onclick={() => escolherCurso(item.curso.id)}>{item.curso.titulo}</button>
                {/each}
            </div>
        {/if}

        <div class="gs-pa-grade">
            <!-- Coluna esquerda: curso, unidades e perfil. -->
            <div class="gs-pa-coluna">
                <section class="gs-pa-cartao gs-pa-curso" aria-labelledby="gs-pa-curso-titulo"
                    class:gs-pa-mudou={mudou(`curso:${plano.curso.id}`)}>
                    <span class="gs-pa-tile gs-pa-tile-grande" aria-hidden="true"><GraduationCapOutline /></span>
                    <div class="gs-pa-curso-corpo">
                        <h3 id="gs-pa-curso-titulo">Curso: {plano.curso.titulo}</h3>
                        <button type="button" class="gs-pa-link" onclick={() => (vista = 'perfil')}
                            disabled={plano.perfis.length === 0}>
                            <InfoCircleOutline /> Perfil de Competências do Curso
                        </button>
                        <div class="gs-pa-linha-progresso">
                            <span>Progresso Geral do Curso</span>
                            <strong>{textoPercentual(progressoCurso.percentual)}</strong>
                        </div>
                        {@render barra(progressoCurso.percentual, 'Progresso geral do curso')}
                        <span class="sys-muted gs-pa-nota">
                            {progressoCurso.concluidos} de {progressoCurso.total} conteúdos curriculares concluídos
                        </span>
                    </div>
                </section>

                <section class="gs-pa-cartao" aria-labelledby="gs-pa-unidades-titulo">
                    <h3 class="gs-pa-cartao-titulo" id="gs-pa-unidades-titulo">
                        <ListOutline /> Unidades Didáticas ({plano.unidades.length})
                    </h3>
                    {#if tipos.length > 1}
                        <div class="gs-pa-filtros" role="group" aria-label="Filtrar unidades didáticas por tipo">
                            <button type="button" class="gs-pa-chip" aria-pressed={filtroTipo === ''}
                                onclick={() => (filtroTipo = '')}>Todas ({plano.unidades.length})</button>
                            {#each tipos as [tipo, total] (tipo)}
                                <button type="button" class="gs-pa-chip" aria-pressed={filtroTipo === tipo}
                                    onclick={() => (filtroTipo = tipo)}>{PLURAIS[tipo] ?? (tipo || 'Sem tipo')} ({total})</button>
                            {/each}
                        </div>
                    {/if}
                    {#if plano.unidades.length === 0}
                        <p class="sys-muted">O currículo do curso ainda não tem unidades didáticas.</p>
                    {:else}
                        <ul class="gs-pa-unidades" aria-label="Unidades didáticas do curso">
                            {#each unidadesVisiveis as item (item.id)}
                                {@const progresso = progressoDe(item.ementas)}
                                {@const ativa = vista === 'unidade' && unidade?.id === item.id}
                                <li>
                                    <button type="button" class="gs-pa-unidade" class:gs-pa-unidade-ativa={ativa}
                                        class:gs-pa-mudou={mudou(`unidade:${item.id}`)}
                                        aria-current={ativa ? 'true' : undefined} onclick={() => escolherUnidade(item.id)}>
                                        <span class="gs-pa-icone-tipo" aria-hidden="true">{@render iconeTipo(item.tipo)}</span>
                                        <span class="gs-pa-unidade-nome">
                                            <strong>{nomeUnidade(item)}</strong>
                                            <span class="sys-muted">{item.tipo || ROTULOS[item.situacao]}</span>
                                        </span>
                                        <span class="gs-pa-unidade-progresso">
                                            <span class="gs-pa-unidade-numero">
                                                <strong>{textoPercentual(progresso.percentual)}</strong>
                                                {#if item.situacao === 'concluido'}
                                                    <span class="gs-pa-marca gs-pa-marca-ok" title="Unidade concluída"><CheckCircleOutline /></span>
                                                {/if}
                                            </span>
                                            {@render barra(progresso.percentual, `Conclusão de ${item.titulo}`)}
                                        </span>
                                        <span class="gs-pa-seta" aria-hidden="true"><ChevronRightOutline /></span>
                                    </button>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>

                <section class="gs-pa-cartao" aria-labelledby="gs-pa-perfil-titulo">
                    <button type="button" class="gs-pa-perfil-atalho" class:gs-pa-unidade-ativa={vista === 'perfil'}
                        aria-current={vista === 'perfil' ? 'true' : undefined} onclick={() => (vista = 'perfil')}>
                        <span class="gs-pa-icone-tipo" aria-hidden="true"><BadgeCheckOutline /></span>
                        <span class="gs-pa-perfil-corpo">
                            <strong id="gs-pa-perfil-titulo" class="gs-pa-perfil-nome">Perfil de Competências do Curso</strong>
                            {#if plano.perfis.length === 0}
                                <span class="sys-muted">O curso não tem perfil por competências vinculado.</span>
                            {:else}
                                <span class="gs-pa-linha-progresso">
                                    <span>Progresso das Competências</span>
                                    <strong>{textoPercentual(progressoPerfis)}</strong>
                                </span>
                                {@render barra(progressoPerfis, 'Progresso das competências do curso')}
                            {/if}
                        </span>
                        <span class="gs-pa-seta" aria-hidden="true"><ChevronRightOutline /></span>
                    </button>
                </section>
            </div>

            <!-- Coluna direita: detalhe da unidade ou do perfil. -->
            <div class="gs-pa-coluna gs-pa-detalhe">
                <nav class="gs-pa-trilha" aria-label="Você está em">
                    <span class="gs-pa-trilha-raiz"><HomeOutline /> Plano de Aprendizagem</span>
                    <span aria-hidden="true"><ChevronRightOutline /></span>
                    <span aria-current="page">{vista === 'perfil' ? 'Perfil de Competências' : 'Unidade Didática'}</span>
                </nav>

                {#if vista === 'perfil'}
                    {#each plano.perfis as perfil (perfil.id)}
                        {@const progresso = progressoPerfil(perfil)}
                        <section class="gs-pa-cartao" aria-labelledby={`gs-pa-perfil-${perfil.id}`}>
                            <div class="gs-pa-cabecalho">
                                <span class="gs-pa-tile" aria-hidden="true"><BadgeCheckOutline /></span>
                                <div class="gs-pa-cabecalho-texto">
                                    <h3 id={`gs-pa-perfil-${perfil.id}`}>{perfil.titulo}</h3>
                                    {#if perfil.sigla}<Selo tom="info">{perfil.sigla}</Selo>{/if}
                                    {#if perfil.descricao}<p class="sys-muted">{perfil.descricao}</p>{/if}
                                </div>
                                <div class="gs-pa-cabecalho-progresso">
                                    <span class="gs-pa-linha-progresso">
                                        <span>Progresso das Competências</span>
                                        <strong>{textoPercentual(progresso)}</strong>
                                    </span>
                                    {@render barra(progresso, `Progresso de ${perfil.titulo}`)}
                                </div>
                            </div>
                            {#if perfil.competencias.length === 0}
                                <p class="sys-muted">Nenhuma competência no perfil.</p>
                            {:else}
                                <ul class="gs-pa-competencias" aria-label={`Competências de ${perfil.titulo}`}>
                                    {#each perfil.competencias as competencia, indice (competencia.id)}
                                        <li class:gs-pa-mudou={mudou(`competencia:${plano.curso.id}:${perfil.id}:${competencia.id}`)}>
                                            <span class="gs-pa-competencia-texto">
                                                <strong>C{indice + 1} – {competencia.titulo}</strong>
                                                {#if competencia.descricao}<span class="sys-muted">{competencia.descricao}</span>{/if}
                                                {#if competencia.percentual !== null}
                                                    <span class="sys-muted gs-pa-nota">{competencia.concluidos} de {competencia.conteudos} conteúdos curriculares concluídos</span>
                                                {:else}
                                                    <span class="sys-muted gs-pa-nota">Sem conteúdos curriculares no plano</span>
                                                {/if}
                                            </span>
                                            {@render barra(competencia.percentual, `Conclusão de ${competencia.titulo}`)}
                                            <strong class="gs-pa-percentual">{textoPercentual(competencia.percentual)}</strong>
                                        </li>
                                    {/each}
                                </ul>
                            {/if}
                        </section>
                    {/each}
                {:else if unidade}
                    <section class="gs-pa-cartao" aria-labelledby="gs-pa-unidade-titulo"
                        class:gs-pa-mudou={mudou(`unidade:${unidade.id}`)}>
                        <div class="gs-pa-cabecalho">
                            <span class="gs-pa-tile" aria-hidden="true">{@render iconeTipo(unidade.tipo)}</span>
                            <div class="gs-pa-cabecalho-texto">
                                <h3 id="gs-pa-unidade-titulo">{nomeUnidade(unidade)}</h3>
                                <span class="gs-pa-selos">
                                    {#if unidade.tipo}<Selo tom="info">{unidade.tipo}</Selo>{/if}
                                    <Selo tom={tom(unidade.situacao)}>{ROTULOS[unidade.situacao]}</Selo>
                                </span>
                                {#if unidade.modulo || unidade.periodo || unidade.cargahoraria > 0}
                                    <span class="sys-muted gs-pa-nota">
                                        {[unidade.modulo, unidade.periodo,
                                            unidade.cargahoraria > 0 ? `${unidade.cargahoraria.toLocaleString('pt-BR')} h` : '']
                                            .filter(Boolean).join(' · ')}
                                    </span>
                                {/if}
                            </div>
                            <div class="gs-pa-cabecalho-progresso">
                                <span class="gs-pa-linha-progresso">
                                    <span>Conclusão da Unidade</span>
                                    <strong>{textoPercentual(progressoUnidade.percentual)}</strong>
                                    {#if progressoUnidade.percentual === 100}
                                        <span class="gs-pa-marca gs-pa-marca-ok"><CheckCircleOutline /></span>
                                    {/if}
                                </span>
                                {@render barra(progressoUnidade.percentual, 'Conclusão da unidade didática')}
                            </div>
                        </div>
                    </section>

                    <section class="gs-pa-cartao gs-pa-abas-cartao">
                        <div class="gs-pa-abas" role="tablist" aria-label="Detalhes da unidade didática">
                            {#each ABAS as item, indice (item.valor)}
                                <button type="button" role="tab" id={`gs-pa-aba-${item.valor}`}
                                    aria-controls={`gs-pa-painel-${item.valor}`} aria-selected={aba === item.valor}
                                    tabindex={aba === item.valor ? 0 : -1} class="gs-pa-aba"
                                    bind:this={botoesAba[indice]}
                                    onclick={() => (aba = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
                                    {#if item.valor === 'ementas'}<BookOpenOutline />
                                    {:else if item.valor === 'competencias'}<BadgeCheckOutline />
                                    {:else}<ChartOutline />{/if}
                                    {item.rotulo}
                                </button>
                            {/each}
                        </div>

                        <div class="gs-pa-painel" role="tabpanel" id={`gs-pa-painel-${aba}`} aria-labelledby={`gs-pa-aba-${aba}`}>
                            {#if aba === 'ementas'}
                                {#if unidade.ementas.length === 0}
                                    <p class="sys-muted">Nenhuma ementa nesta unidade didática.</p>
                                {:else}
                                    <div class="gs-pa-ementas">
                                        <ul class="gs-pa-ementas-lista" aria-label="Ementas da unidade didática">
                                            {#each unidade.ementas as item, indice (item.id)}
                                                {@const ativa = ementa?.id === item.id}
                                                <li>
                                                    <button type="button" class="gs-pa-ementa" class:gs-pa-ementa-ativa={ativa}
                                                        class:gs-pa-mudou={mudou(`ementa:${item.id}`)}
                                                        aria-current={ativa ? 'true' : undefined} onclick={() => (ementaId = item.id)}>
                                                        <span><strong>Ementa {indice + 1}</strong> – {item.titulo}</span>
                                                        {@render marcaSituacao(item.situacao)}
                                                    </button>
                                                </li>
                                            {/each}
                                        </ul>

                                        {#if ementa}
                                            {@const progressoEmenta = progressoDe([ementa])}
                                            <div class="gs-pa-ementa-detalhe">
                                                <div>
                                                    <h4>Ementa {indiceEmenta + 1} – {ementa.titulo}</h4>
                                                    {#if ementa.descricao}
                                                        <p><strong>Ementa:</strong> {ementa.descricao}</p>
                                                    {/if}
                                                    <p class="sys-muted gs-pa-nota">
                                                        {ROTULOS[ementa.situacao]} · {progressoEmenta.concluidos} de {progressoEmenta.total} conteúdos concluídos
                                                    </p>
                                                </div>

                                                <div class="gs-pa-quadro">
                                                    <div class="gs-pa-quadro-cabecalho">
                                                        <h5><ListOutline /> Conteúdos Curriculares</h5>
                                                        <span class="sys-muted">Progresso</span>
                                                    </div>
                                                    {#if ementa.conteudos.length === 0}
                                                        <p class="sys-muted">Nenhum conteúdo curricular nesta ementa.</p>
                                                    {:else}
                                                        <ul class="gs-pa-linhas" aria-label={`Conteúdos curriculares de ${ementa.titulo}`}>
                                                            {#each ementa.conteudos as conteudo, indice (conteudo.id)}
                                                                <li class:gs-pa-mudou={mudou(`conteudo:${conteudo.id}`)}>
                                                                    {@render marcaSituacao(conteudo.situacao)}
                                                                    <span class="gs-pa-linha-texto">
                                                                        <span>{indiceEmenta + 1}.{indice + 1} {conteudo.titulo}{#if abordagem(conteudo)} <span class="sys-muted">({abordagem(conteudo)})</span>{/if}</span>
                                                                        {#if conteudo.descricao}<span class="sys-muted gs-pa-nota">{conteudo.descricao}</span>{/if}
                                                                    </span>
                                                                    {@render barra(conteudo.situacao === 'concluido' ? 100 : 0,
                                                                        `Situação de ${conteudo.titulo}`, conteudo.situacao === 'em_andamento')}
                                                                    <span class="gs-pa-percentual">
                                                                        {conteudo.situacao === 'concluido' ? '100%'
                                                                            : conteudo.situacao === 'em_andamento' ? 'Em andamento' : '0%'}
                                                                    </span>
                                                                </li>
                                                            {/each}
                                                        </ul>
                                                    {/if}
                                                </div>

                                                <div class="gs-pa-quadro">
                                                    <div class="gs-pa-quadro-cabecalho">
                                                        <h5><BadgeCheckOutline /> Competências Vinculadas aos Conteúdos</h5>
                                                    </div>
                                                    {#if competenciasEmenta.length === 0}
                                                        <p class="sys-muted">Nenhum conteúdo desta ementa tem competência do perfil do curso.</p>
                                                    {:else}
                                                        <ul class="gs-pa-linhas" aria-label="Competências vinculadas aos conteúdos da ementa">
                                                            {#each competenciasEmenta as competencia (competencia.id)}
                                                                <li>
                                                                    <span class="gs-pa-linha-texto">
                                                                        <span><strong>C{competencia.numero}</strong> – {competencia.descricao || competencia.titulo}</span>
                                                                        <span class="sys-muted gs-pa-nota">{competencia.concluidos} de {competencia.total} conteúdos</span>
                                                                    </span>
                                                                    {@render barra(competencia.percentual, `Conclusão de ${competencia.titulo} na ementa`)}
                                                                    <strong class="gs-pa-percentual">{textoPercentual(competencia.percentual)}</strong>
                                                                </li>
                                                            {/each}
                                                        </ul>
                                                    {/if}
                                                </div>
                                            </div>
                                        {/if}
                                    </div>
                                {/if}
                            {:else if aba === 'competencias'}
                                {#if competenciasUnidade.length === 0}
                                    <p class="sys-muted">Nenhum conteúdo desta unidade didática tem competência do perfil do curso.</p>
                                {:else}
                                    <ul class="gs-pa-linhas" aria-label="Competências da unidade didática">
                                        {#each competenciasUnidade as competencia (competencia.id)}
                                            <li>
                                                <span class="gs-pa-linha-texto">
                                                    <span><strong>C{competencia.numero} – {competencia.titulo}</strong></span>
                                                    {#if competencia.descricao}<span class="sys-muted">{competencia.descricao}</span>{/if}
                                                    <span class="sys-muted gs-pa-nota">{competencia.concluidos} de {competencia.total} conteúdos da unidade concluídos</span>
                                                </span>
                                                {@render barra(competencia.percentual, `Conclusão de ${competencia.titulo} na unidade`)}
                                                <strong class="gs-pa-percentual">{textoPercentual(competencia.percentual)}</strong>
                                            </li>
                                        {/each}
                                    </ul>
                                {/if}
                            {:else}
                                <ul class="gs-pa-linhas" aria-label="Progresso por ementa">
                                    {#each unidade.ementas as item, indice (item.id)}
                                        {@const progresso = progressoDe([item])}
                                        <li>
                                            {@render marcaSituacao(item.situacao)}
                                            <span class="gs-pa-linha-texto">
                                                <span><strong>Ementa {indice + 1}</strong> – {item.titulo}</span>
                                                <span class="sys-muted gs-pa-nota">{ROTULOS[item.situacao]} · {progresso.concluidos} de {progresso.total} conteúdos</span>
                                            </span>
                                            {@render barra(progresso.percentual, `Conclusão da ementa ${item.titulo}`)}
                                            <strong class="gs-pa-percentual">{textoPercentual(progresso.percentual)}</strong>
                                        </li>
                                    {:else}
                                        <li class="sys-muted">Nenhuma ementa nesta unidade didática.</li>
                                    {/each}
                                </ul>
                            {/if}
                        </div>
                    </section>

                    <div class="gs-pa-indicadores">
                        <div class="gs-pa-cartao gs-pa-indicador">
                            <span class="gs-pa-indicador-icone" aria-hidden="true"><BookOpenOutline /></span>
                            <span class="gs-pa-indicador-texto"><strong>Ementas</strong> {ementasConcluidas} / {unidade.ementas.length}</span>
                            {@render anel(calcular(ementasConcluidas, unidade.ementas.length).percentual, 'Ementas concluídas')}
                        </div>
                        <div class="gs-pa-cartao gs-pa-indicador">
                            <span class="gs-pa-indicador-icone" aria-hidden="true"><ListOutline /></span>
                            <span class="gs-pa-indicador-texto"><strong>Conteúdos</strong> {progressoUnidade.concluidos} / {progressoUnidade.total}</span>
                            {@render anel(progressoUnidade.percentual, 'Conteúdos curriculares concluídos')}
                        </div>
                        <div class="gs-pa-cartao gs-pa-indicador">
                            <span class="gs-pa-indicador-icone" aria-hidden="true"><BadgeCheckOutline /></span>
                            <span class="gs-pa-indicador-texto"><strong>Competências</strong> {competenciasCompletas} / {competenciasUnidade.length}</span>
                            {@render anel(calcular(competenciasCompletas, competenciasUnidade.length).percentual, 'Competências completas na unidade')}
                        </div>
                    </div>
                {:else}
                    <p class="sys-muted">Escolha uma unidade didática.</p>
                {/if}
            </div>
        </div>
    {/if}
</div>

<style>
    .gs-pa {
        display: grid;
        gap: 1rem;
        color: var(--sys-texto);
    }
    /* Anúncio só para leitor de tela: a mudança já aparece no destaque. */
    .gs-pa-anuncio {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }
    .gs-pa-grade {
        display: grid;
        grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
        gap: 1rem;
        align-items: start;
    }
    .gs-pa-coluna {
        display: grid;
        gap: 1rem;
        min-width: 0;
    }
    .gs-pa-cartao {
        background: var(--sys-superficie);
        border: 1px solid color-mix(in srgb, var(--sys-acento) 45%, transparent);
        border-radius: var(--sys-raio-card);
        box-shadow: var(--sys-sombra-card);
        padding: 1rem;
        display: grid;
        gap: 0.75rem;
        min-width: 0;
        transition: box-shadow 0.3s ease;
    }
    .gs-pa h3,
    .gs-pa h4,
    .gs-pa h5,
    .gs-pa p {
        margin: 0;
    }
    .gs-pa h3 {
        font-size: 1.15rem;
        font-weight: 700;
    }
    .gs-pa h4 {
        font-size: 1.05rem;
        font-weight: 700;
    }
    .gs-pa h5 {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.95rem;
        font-weight: 700;
    }
    .gs-pa :global(svg) {
        width: 1.15rem;
        height: 1.15rem;
        flex-shrink: 0;
    }
    .gs-pa-nota {
        font-size: 0.82rem;
    }
    /* Item que acabou de mudar (plano reativo): anel azul-claro por alguns segundos. */
    .gs-pa-mudou {
        box-shadow: 0 0 0 3px var(--sys-acento);
    }

    /* Tiles de ícone: o azul-marinho do kit com o ícone branco. */
    .gs-pa-tile {
        display: grid;
        place-items: center;
        width: 3.5rem;
        height: 3.5rem;
        border-radius: var(--sys-raio-card);
        background: var(--sys-dark);
        color: #fff;
        flex-shrink: 0;
    }
    .gs-pa-tile :global(svg) {
        width: 1.9rem;
        height: 1.9rem;
    }
    .gs-pa-tile-grande {
        width: 5rem;
        height: 5rem;
    }
    .gs-pa-tile-grande :global(svg) {
        width: 2.6rem;
        height: 2.6rem;
    }

    /* Curso. */
    .gs-pa-curso {
        grid-template-columns: auto minmax(0, 1fr);
        align-items: center;
        background: linear-gradient(180deg, var(--sys-superficie), var(--sys-fundo-subtil));
    }
    .gs-pa-curso-corpo {
        display: grid;
        gap: 0.45rem;
        min-width: 0;
    }
    .gs-pa-link {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        justify-self: start;
        padding: 0;
        border: 0;
        background: none;
        color: var(--sys-brand);
        font: inherit;
        cursor: pointer;
    }
    .gs-pa-link:hover:not(:disabled) {
        text-decoration: underline;
    }
    .gs-pa-link:disabled {
        color: var(--sys-muted);
        cursor: default;
    }
    .gs-pa-linha-progresso {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }

    /* Barras e anéis: verde do tema sobre o trilho neutro. */
    .gs-pa-trilho {
        display: block;
        width: 100%;
        height: 0.55rem;
        border-radius: 999px;
        background: var(--color-base-300);
        overflow: hidden;
    }
    .gs-pa-barra {
        display: block;
        height: 100%;
        border-radius: inherit;
        background: var(--color-success);
        transition: width 0.4s ease;
    }
    .gs-pa-barra-parcial {
        background: var(--color-warning);
    }
    .gs-pa-anel {
        --gs-pa-valor: 0;
        display: grid;
        place-items: center;
        width: 4.25rem;
        height: 4.25rem;
        border-radius: 50%;
        background:
            radial-gradient(closest-side, var(--sys-superficie) 76%, transparent 78% 100%),
            conic-gradient(var(--color-success) calc(var(--gs-pa-valor) * 1%), var(--color-base-300) 0);
        font-weight: 700;
        font-size: 0.95rem;
        flex-shrink: 0;
    }

    /* Marcas de situação: concluído (verde), em andamento (âmbar), não concluído (vazio). */
    .gs-pa-marca {
        display: inline-grid;
        place-items: center;
        width: 1.35rem;
        height: 1.35rem;
        flex-shrink: 0;
    }
    .gs-pa-marca-ok {
        color: var(--color-success);
    }
    .gs-pa-marca-andamento {
        color: var(--color-warning);
    }
    .gs-pa-marca-vazia {
        border: 2px solid var(--color-base-300);
        border-radius: 50%;
        width: 1.1rem;
        height: 1.1rem;
    }

    /* Unidades. */
    .gs-pa-cartao-titulo {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-pa-filtros,
    .gs-pa-cursos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
    }
    .gs-pa-chip {
        padding: 0.35rem 0.9rem;
        border: 1px solid color-mix(in srgb, var(--sys-acento) 60%, transparent);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font: inherit;
        font-size: 0.9rem;
        cursor: pointer;
    }
    .gs-pa-chip[aria-pressed='true'] {
        background: var(--sys-dark);
        border-color: var(--sys-dark);
        color: #fff;
    }
    .gs-pa-chip:focus-visible,
    .gs-pa-unidade:focus-visible,
    .gs-pa-perfil-atalho:focus-visible,
    .gs-pa-ementa:focus-visible,
    .gs-pa-aba:focus-visible,
    .gs-pa-link:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-pa-unidades,
    .gs-pa-ementas-lista,
    .gs-pa-linhas,
    .gs-pa-competencias {
        margin: 0;
        padding: 0;
        list-style: none;
        display: grid;
        gap: 0.4rem;
    }
    .gs-pa-unidade,
    .gs-pa-perfil-atalho {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) minmax(5.5rem, 7rem) auto;
        align-items: center;
        gap: 0.75rem;
        width: 100%;
        padding: 0.65rem 0.75rem;
        border: 1px solid color-mix(in srgb, var(--sys-acento) 35%, transparent);
        border-left: 4px solid transparent;
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }
    .gs-pa-perfil-atalho {
        grid-template-columns: auto minmax(0, 1fr) auto;
        border: 0;
        padding: 0;
        background: none;
    }
    .gs-pa-unidade:hover,
    .gs-pa-unidade-ativa {
        background: color-mix(in srgb, var(--sys-acento) 22%, var(--sys-superficie));
    }
    .gs-pa-unidade.gs-pa-unidade-ativa {
        border-left-color: var(--sys-dark);
    }
    .gs-pa-perfil-atalho.gs-pa-unidade-ativa {
        background: none;
    }
    .gs-pa-icone-tipo {
        color: var(--sys-brand);
    }
    .gs-pa-icone-tipo :global(svg) {
        width: 1.75rem;
        height: 1.75rem;
    }
    .gs-pa-unidade-nome,
    .gs-pa-perfil-corpo {
        display: grid;
        gap: 0.15rem;
        min-width: 0;
    }
    .gs-pa-perfil-corpo {
        gap: 0.4rem;
    }
    .gs-pa-perfil-nome {
        font-size: 1.05rem;
    }
    .gs-pa-unidade-progresso {
        display: grid;
        gap: 0.3rem;
    }
    .gs-pa-unidade-numero {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 0.3rem;
    }
    .gs-pa-seta {
        color: var(--sys-muted);
    }

    /* Detalhe. */
    .gs-pa-trilha {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
        padding: 0.55rem 0.9rem;
        border-radius: var(--sys-raio);
        background: color-mix(in srgb, var(--sys-acento) 22%, var(--sys-superficie));
        font-size: 0.92rem;
    }
    .gs-pa-trilha-raiz {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-pa-trilha [aria-current='page'] {
        font-weight: 700;
    }
    .gs-pa-cabecalho {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) minmax(10rem, 16rem);
        align-items: center;
        gap: 1rem;
    }
    .gs-pa-cabecalho-texto {
        display: grid;
        gap: 0.35rem;
        justify-items: start;
        min-width: 0;
    }
    .gs-pa-cabecalho-texto h3 {
        font-size: 1.35rem;
    }
    .gs-pa-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    .gs-pa-cabecalho-progresso {
        display: grid;
        gap: 0.4rem;
    }

    /* Abas. */
    .gs-pa-abas-cartao {
        padding: 0;
        gap: 0;
    }
    .gs-pa-abas {
        display: flex;
        flex-wrap: wrap;
        border-bottom: 1px solid var(--color-base-300);
        padding: 0 0.75rem;
    }
    .gs-pa-aba {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.8rem 1rem;
        border: 0;
        border-bottom: 3px solid transparent;
        background: none;
        color: var(--sys-texto);
        font: inherit;
        cursor: pointer;
    }
    .gs-pa-aba[aria-selected='true'] {
        border-bottom-color: var(--sys-dark);
        color: var(--sys-brand);
        font-weight: 700;
    }
    .gs-pa-painel {
        padding: 1rem;
        display: grid;
        gap: 0.75rem;
    }
    .gs-pa-ementas {
        display: grid;
        grid-template-columns: minmax(11rem, 1fr) minmax(0, 2.2fr);
        gap: 1rem;
        align-items: start;
    }
    .gs-pa-ementa {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        width: 100%;
        padding: 0.7rem 0.8rem;
        border: 1px solid color-mix(in srgb, var(--sys-acento) 35%, transparent);
        border-left: 4px solid transparent;
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: inherit;
        font: inherit;
        text-align: left;
        cursor: pointer;
    }
    .gs-pa-ementa:hover,
    .gs-pa-ementa-ativa {
        background: color-mix(in srgb, var(--sys-acento) 22%, var(--sys-superficie));
    }
    .gs-pa-ementa-ativa {
        border-left-color: var(--sys-dark);
    }
    .gs-pa-ementa-detalhe {
        display: grid;
        gap: 0.9rem;
        min-width: 0;
    }
    .gs-pa-ementa-detalhe > div:first-child {
        display: grid;
        gap: 0.35rem;
    }
    .gs-pa-quadro {
        border: 1px solid color-mix(in srgb, var(--sys-acento) 35%, transparent);
        border-radius: var(--sys-raio);
        overflow: hidden;
    }
    .gs-pa-quadro-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.6rem 0.8rem;
        background: var(--sys-fundo-subtil);
        border-bottom: 1px solid color-mix(in srgb, var(--sys-acento) 35%, transparent);
    }
    .gs-pa-quadro > p {
        padding: 0.6rem 0.8rem;
    }
    .gs-pa-quadro .gs-pa-linhas {
        gap: 0;
    }
    .gs-pa-linhas > li,
    .gs-pa-competencias > li {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) minmax(5rem, 8.5rem) minmax(3.2rem, auto);
        align-items: center;
        gap: 0.6rem;
        padding: 0.55rem 0.8rem;
        border-top: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
    .gs-pa-linhas > li:first-child,
    .gs-pa-competencias > li:first-child {
        border-top: 0;
    }
    /* Linhas sem marca de situação (competências) não reservam a coluna dela. */
    .gs-pa-linhas > li:not(:has(> .gs-pa-marca)),
    .gs-pa-competencias > li {
        grid-template-columns: minmax(0, 1fr) minmax(5rem, 8.5rem) minmax(3.2rem, auto);
    }
    .gs-pa-linha-texto,
    .gs-pa-competencia-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
    }
    .gs-pa-percentual {
        text-align: right;
        font-size: 0.9rem;
    }

    /* Indicadores em anel. */
    .gs-pa-indicadores {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.75rem;
    }
    .gs-pa-indicador {
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-pa-indicador-icone {
        color: var(--sys-brand);
    }
    .gs-pa-indicador-icone :global(svg) {
        width: 2rem;
        height: 2rem;
    }
    .gs-pa-indicador-texto {
        display: grid;
        gap: 0.15rem;
    }

    /* Telas estreitas: as colunas empilham (§6, sem rolagem horizontal). */
    @media (max-width: 1100px) {
        .gs-pa-grade {
            grid-template-columns: minmax(0, 1fr);
        }
    }
    @media (max-width: 760px) {
        .gs-pa-ementas,
        .gs-pa-cabecalho,
        .gs-pa-indicadores {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-pa-unidade {
            grid-template-columns: auto minmax(0, 1fr) auto;
        }
        .gs-pa-unidade-progresso {
            grid-column: 2 / 3;
        }
        .gs-pa-linhas > li,
        .gs-pa-competencias > li,
        .gs-pa-linhas > li:not(:has(> .gs-pa-marca)) {
            grid-template-columns: minmax(0, 1fr) auto;
        }
        .gs-pa-linhas > li > .gs-pa-marca {
            display: none;
        }
        .gs-pa-linhas > li > :global(.gs-pa-trilho),
        .gs-pa-competencias > li > :global(.gs-pa-trilho) {
            grid-column: 1 / -1;
            grid-row: 2;
        }
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-pa-barra,
        .gs-pa-cartao {
            transition: none;
        }
    }
</style>
