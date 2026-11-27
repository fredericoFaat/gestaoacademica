<script lang="ts">
    /**
     * Plano de aprendizagem (serviço da Gestão, AGENTS.md §16).
     *
     * Escolhe-se o **curso acadêmico** e uma **unidade didática** do currículo do
     * projeto pedagógico dele. O plano é do curso × unidade (o mesmo para todos os
     * discentes da turma); cada discente recebe o seu pela situação de cada
     * unidade, ementa e conteúdo (`_historico_status`, a do Relatório discente).
     *
     * Três modos, nos botões do topo:
     * - **Edição do plano** (gestão e docente designado na unidade): cada **tópico**
     *   dos cursos do Moodle vinculados à unidade escolhe eventos da programação e,
     *   por evento, metodologias, ementas e conteúdos (`TopicoPlano`); as ementas e
     *   os conteúdos da unidade mostram o que **ainda falta** vincular a um tópico,
     *   com as competências de cada conteúdo; e as **avaliações** da unidade, as
     *   mesmas do currículo (`AvaliacoesPlano`).
     * - **Execução do plano de aprendizagem**: escolhe **um** discente e atualiza a
     *   situação da unidade, das ementas e dos conteúdos (confirmação do §9).
     * - **Visualização do plano de aprendizagem**: tudo somente leitura. É o único
     *   modo do discente, sempre com o próprio plano.
     */
    import { onMount, untrack } from 'svelte';
    import PainelServico from './PainelServico.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import EditorPlano from './plano/EditorPlano.svelte';
    import AvaliacoesPlano from './plano/AvaliacoesPlano.svelte';
    import {
        BookOpenReaderOutline, CheckCircleOutline, EditOutline, ExclamationCircleOutline, EyeOutline, PlayOutline,
    } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import { SEM_DATA } from '../lib/datas';
    import {
        SITUACOES, comSigla, rotuloEvento, rotuloSituacao, tomSituacao,
        type CursoPlano, type Plano, type Situacao, type UnidadePlano,
    } from './plano/tipos';

    let { config, aoErro, aoSucesso }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoSucesso?: (mensagem: string) => void;
    } = $props();

    type Modo = 'edicao' | 'execucao' | 'visualizacao';

    /** Situações gravadas de um discente na unidade do plano (execução em lote). */
    type SituacoesAluno = {
        unidade: Situacao;
        ementas: Record<number, string>;
        conteudos: Record<number, string>;
    };

    let cursos = $state<CursoPlano[]>([]);
    let cursoid = $state(0);
    let unidades = $state<UnidadePlano[]>([]);
    let unidadeid = $state(0);
    let plano = $state<Plano | null>(null);
    let discenteid = $state(0);
    let modoEscolhido = $state<Modo>('edicao');
    let carregandoCursos = $state(true);
    let carregandoPlano = $state(false);
    let erro = $state('');
    // A cada gravação o plano é relido; a versão remonta os editores dos tópicos.
    let versao = $state(0);

    // Execução em lote: vários discentes × várias referências. A chave pendente é
    // `discenteid:tiporef:refid` e só vai ao servidor no Salvar (§9).
    let pendentes = $state<Record<string, Situacao>>({});
    let discentesSel = $state<number[]>([]);
    // Referências marcadas para a aplicação em lote (`tiporef:refid`).
    let itensSel = $state<string[]>([]);
    let situacaoBulk = $state<Situacao>('em_andamento');
    let situacoesAluno = $state<Record<number, SituacoesAluno>>({});
    let situacoesVersao = $state(0);
    let pedidoSituacoes = 0;
    let confirmandoSituacoes = $state(false);
    let salvandoSituacoes = $state(false);

    let unidadeAtual = $derived(unidades.find((u) => u.id === unidadeid) ?? null);
    let podeEditar = $derived(unidadeAtual?.podeeditar === true);
    // Quem não edita a unidade só visualiza (o discente, o próprio plano).
    let modo = $derived<Modo>(podeEditar ? modoEscolhido : 'visualizacao');
    let metodologiaPorId = $derived(new Map((plano?.metodologias ?? []).map((m) => [m.id, comSigla(m.titulo, m.sigla)])));
    let eventoPorId = $derived(new Map((plano?.eventos ?? []).map((e) => [e.id, e])));
    let ementaPorId = $derived(new Map((plano?.ementas ?? []).map((e) => [e.id, e.titulo])));
    let conteudoPorId = $derived(new Map((plano?.ementas ?? []).flatMap((e) => e.conteudos.map((c) => [c.id, c.titulo]))));
    let ementasPendentes = $derived((plano?.ementas ?? []).filter((e) => !e.noplano).length);
    let conteudosPendentes = $derived(new Set((plano?.ementas ?? [])
        .flatMap((e) => e.conteudos.filter((c) => !c.noplano).map((c) => c.id))).size);
    let totalPendentes = $derived(Object.keys(pendentes).length);

    async function carregarCursos(): Promise<void> {
        carregandoCursos = true;
        const r = await operationApi<{ cursos: CursoPlano[] }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_cursos', {});
        carregandoCursos = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        cursos = r.cursos;
        if (cursos.length === 1) {
            cursoid = cursos[0].id;
        }
    }

    async function carregarUnidades(id: number): Promise<void> {
        unidades = [];
        unidadeid = 0;
        plano = null;
        if (id <= 0) return;
        const r = await operationApi<{ unidades: UnidadePlano[] }>(config.apiUrl, config.sesskey,
            'plano_aprendizagem_unidades', { cursoid: id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        unidades = r.unidades;
        if (unidades.length === 1) {
            unidadeid = unidades[0].id;
        }
    }

    async function carregarPlano(): Promise<void> {
        if (cursoid <= 0 || unidadeid <= 0) {
            plano = null;
            return;
        }
        carregandoPlano = true;
        const r = await operationApi<{ plano: Plano }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_plano',
            { cursoid, unidadeid, discenteid });
        carregandoPlano = false;
        if (!r.ok) {
            aoErro(r.error);
            plano = null;
            return;
        }
        plano = r.plano;
        // O plano pode ser de outra unidade/turma: a seleção de execução só
        // mantém os discentes que continuam nela.
        const naTurma = new Set(r.plano.discentes.map((d) => d.id));
        discentesSel = discentesSel.filter((id) => naTurma.has(id));
        itensSel = [];
        pendentes = {};
        versao++;
    }

    onMount(() => {
        void carregarCursos();
    });
    $effect(() => {
        const id = cursoid;
        untrack(() => void carregarUnidades(id));
    });
    $effect(() => {
        // Relê ao trocar a unidade ou o discente da situação.
        void unidadeid;
        void discenteid;
        untrack(() => void carregarPlano());
    });

    async function aposSalvar(mensagem: string): Promise<void> {
        aoSucesso?.(mensagem);
        await carregarPlano();
        // As situações gravadas mudaram: a execução relê os discentes marcados.
        situacoesVersao++;
    }

    /**
     * Situações gravadas dos discentes marcados: a leitura em lote da execução.
     * O pedido é numerado porque a seleção muda enquanto a resposta anterior
     * ainda pode chegar — a última escolha é a que vale.
     */
    async function carregarSituacoes(ids: number[]): Promise<void> {
        const pedido = ++pedidoSituacoes;
        if (!ids.length || cursoid <= 0 || unidadeid <= 0) {
            situacoesAluno = {};
            return;
        }
        const r = await operationApi<{ situacoes: Record<number, SituacoesAluno> }>(config.apiUrl, config.sesskey,
            'plano_aprendizagem_situacoes', { cursoid, unidadeid, discentes: ids });
        if (pedido !== pedidoSituacoes) return;
        if (!r.ok) {
            aoErro(r.error);
            situacoesAluno = {};
            return;
        }
        situacoesAluno = r.situacoes;
    }

    // A execução lê a situação dos discentes marcados (e relê ao trocar a unidade
    // ou depois de cada gravação).
    $effect(() => {
        const ids = [...discentesSel];
        void situacoesVersao;
        void cursoid;
        void unidadeid;
        if (modo !== 'execucao') return;
        untrack(() => void carregarSituacoes(ids));
    });

    /** Situação gravada do discente na referência (sem as mudanças pendentes). */
    function situacaoGravada(discente: number, tipo: string, id: number): Situacao {
        const aluno = situacoesAluno[discente];
        if (!aluno) return 'nao_concluido';
        if (tipo === 'unidade') return aluno.unidade;
        const mapa = tipo === 'ementa' ? aluno.ementas : aluno.conteudos;
        return (mapa?.[id] as Situacao) ?? 'nao_concluido';
    }

    /** Situação mostrada: a pendente daquele discente, senão a gravada. */
    function situacaoAtual(discente: number, tipo: string, id: number): Situacao {
        return pendentes[`${discente}:${tipo}:${id}`] ?? situacaoGravada(discente, tipo, id);
    }

    function trocarSituacao(discente: number, tipo: string, id: number, valor: Situacao): void {
        const chave = `${discente}:${tipo}:${id}`;
        if (valor === situacaoGravada(discente, tipo, id)) {
            delete pendentes[chave];
        } else {
            pendentes[chave] = valor;
        }
    }

    function alternarDiscente(id: number): void {
        discentesSel = discentesSel.includes(id)
            ? discentesSel.filter((x) => x !== id)
            : [...discentesSel, id];
        pendentes = {};
    }

    function alternarItem(tipo: string, id: number): void {
        const chave = `${tipo}:${id}`;
        itensSel = itensSel.includes(chave) ? itensSel.filter((x) => x !== chave) : [...itensSel, chave];
    }

    /** Situações da referência entre os discentes marcados (resumo da execução). */
    function resumoDaSituacao(tipo: string, id: number): { valor: Situacao; total: number }[] {
        const contagem = new Map<Situacao, number>();
        for (const discente of discentesSel) {
            const valor = situacaoAtual(discente, tipo, id);
            contagem.set(valor, (contagem.get(valor) ?? 0) + 1);
        }
        return SITUACOES
            .filter((s) => contagem.has(s.valor))
            .map((s) => ({ valor: s.valor, total: contagem.get(s.valor) ?? 0 }));
    }

    /** Aplica a situação escolhida nos itens marcados de todos os discentes marcados. */
    function aplicarSituacao(): void {
        if (!discentesSel.length || !itensSel.length) return;
        const novas = { ...pendentes };
        for (const discente of discentesSel) {
            for (const chave of itensSel) {
                const [tipo, ref] = chave.split(':');
                const completa = `${discente}:${chave}`;
                if (situacaoBulk === situacaoGravada(discente, tipo, Number(ref))) {
                    delete novas[completa];
                } else {
                    novas[completa] = situacaoBulk;
                }
            }
        }
        pendentes = novas;
        itensSel = [];
    }

    async function salvarSituacoes(): Promise<void> {
        confirmandoSituacoes = false;
        salvandoSituacoes = true;
        const situacoes = Object.entries(pendentes).map(([chave, status]) => {
            const [discente, tiporef, ref] = chave.split(':');
            return { discenteid: Number(discente), tiporef, refid: Number(ref), status };
        });
        const r = await operationApi<{ total: number }>(config.apiUrl, config.sesskey,
            'plano_aprendizagem_situacoes_salvar', { cursoid, unidadeid, situacoes });
        salvandoSituacoes = false;
        if (!r.ok) {
            aoErro(r.error);
            await carregarPlano();
            situacoesVersao++;
            return;
        }
        await aposSalvar(`${r.total} situação(ões) de ${discentesSel.length} discente(s) atualizada(s).`);
    }

    let nomesSelecionados = $derived((plano?.discentes ?? [])
        .filter((d) => discentesSel.includes(d.id))
        .map((d) => d.nome)
        .join(', '));
</script>

{#snippet seletorSituacao(tipo: string, id: number, discente: number, rotulo: string)}
    <label class="gs-plano-situacao">
        <span class="sr-only">Situação de {rotulo}</span>
        <select class="sys-selecao sys-selecao-sm" value={situacaoAtual(discente, tipo, id)}
            class:gs-plano-situacao-pendente={pendentes[`${discente}:${tipo}:${id}`] !== undefined}
            onchange={(evento) => trocarSituacao(discente, tipo, id, (evento.currentTarget as HTMLSelectElement).value as Situacao)}>
            {#each SITUACOES as s (s.valor)}<option value={s.valor}>{s.rotulo}</option>{/each}
        </select>
    </label>
{/snippet}

{#snippet situacaoItem(tipo: string, id: number, rotulo: string)}
    {#if discentesSel.length === 1}
        {@render seletorSituacao(tipo, id, discentesSel[0], rotulo)}
    {:else if discentesSel.length > 1}
        <span class="gs-plano-resumo">
            {#each resumoDaSituacao(tipo, id) as s (s.valor)}
                <Selo tom={tomSituacao(s.valor)} tamanho="sm">{rotuloSituacao(s.valor)} · {s.total}</Selo>
            {/each}
        </span>
    {:else}
        <span class="sys-muted">Marque um discente</span>
    {/if}
{/snippet}

{#snippet seloSituacao(valor: string)}
    {#if plano && plano.discenteid > 0}
        <Selo tom={tomSituacao(valor)} tamanho="sm">{rotuloSituacao(valor)}</Selo>
    {/if}
{/snippet}

<PainelServico idTitulo="gs-plano-titulo">
    {#snippet icone()}<BookOpenReaderOutline />{/snippet}
    {#snippet titulo()}Plano de aprendizagem{/snippet}

    <div class="gs-plano">
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {:else if carregandoCursos}
            <p class="sys-muted" role="status" aria-busy="true">Carregando os cursos…</p>
        {:else if cursos.length === 0}
            <p class="sys-vazio">Nenhum curso acadêmico disponível para o seu perfil.</p>
        {:else}
            <section class="gs-plano-escolha" aria-label="Curso e unidade didática">
                <SeletorUnico rotulo="Curso acadêmico" opcoes={cursos.map((c) => ({ id: c.id, nome: comSigla(c.titulo, c.sigla) }))}
                    bind:selecionado={cursoid} />
                <SeletorUnico rotulo="Unidade didática (currículo do projeto pedagógico)"
                    opcoes={unidades.map((u) => ({ id: u.id, nome: comSigla(u.titulo, u.sigla) }))}
                    bind:selecionado={unidadeid} desabilitado={cursoid <= 0}
                    textoVazio={cursoid > 0 ? 'O currículo do curso não tem unidade didática para o seu perfil.' : 'Escolha o curso.'} />
            </section>

            {#if podeEditar}
                <div class="gs-md-abas gs-plano-modos" role="group" aria-label="Modo do plano">
                    <button type="button" class="gs-md-aba" aria-pressed={modo === 'edicao'}
                        onclick={() => (modoEscolhido = 'edicao')}><EditOutline /> Edição do plano</button>
                    <button type="button" class="gs-md-aba" aria-pressed={modo === 'execucao'}
                        onclick={() => (modoEscolhido = 'execucao')}><PlayOutline /> Execução do plano de aprendizagem</button>
                    <button type="button" class="gs-md-aba" aria-pressed={modo === 'visualizacao'}
                        onclick={() => (modoEscolhido = 'visualizacao')}><EyeOutline /> Visualização do plano de aprendizagem</button>
                </div>
            {/if}

            {#if carregandoPlano && !plano}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o plano…</p>
            {:else if plano}
                <header class="gs-plano-unidade">
                    <div>
                        <h4>{comSigla(plano.unidade.titulo, plano.unidade.sigla)}</h4>
                        <p class="sys-muted">
                            {[plano.unidade.tipo, plano.unidade.modulo, plano.unidade.periodo].filter(Boolean).join(' · ') || SEM_DATA}
                            {#if plano.unidade.cargahoraria} · {plano.unidade.cargahoraria} h{/if}
                        </p>
                    </div>
                    {#if modo === 'visualizacao' && plano.discenteid > 0}
                        {@render seloSituacao(plano.unidade.situacao)}
                    {/if}
                </header>

                {#if modo === 'execucao'}
                    <!-- Execução em lote: a situação da unidade, das ementas e dos
                         conteúdos é aplicada a todos os discentes marcados. -->
                    <section class="gs-plano-alunos" aria-labelledby="gs-plano-alunos-titulo">
                        <div class="gs-plano-alunos-cabecalho">
                            <h4 class="gs-md-secao" id="gs-plano-alunos-titulo">Discentes da turma do curso</h4>
                            <div class="gs-plano-alunos-acoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    disabled={plano.discentes.length === 0 || discentesSel.length === plano.discentes.length}
                                    onclick={() => { discentesSel = plano!.discentes.map((d) => d.id); pendentes = {}; }}>Selecionar todos</button>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    disabled={discentesSel.length === 0}
                                    onclick={() => { discentesSel = []; pendentes = {}; }}>Limpar</button>
                            </div>
                        </div>
                        {#if plano.discentes.length === 0}
                            <p class="sys-vazio">O curso não tem discentes na turma.</p>
                        {:else}
                            <ul class="gs-plano-alunos-lista">
                                {#each plano.discentes as discente (discente.id)}
                                    <li>
                                        <label>
                                            <input type="checkbox" checked={discentesSel.includes(discente.id)}
                                                onchange={() => alternarDiscente(discente.id)} />
                                            {discente.nome}
                                        </label>
                                    </li>
                                {/each}
                            </ul>
                            <p class="sys-muted">{discentesSel.length} discente(s) marcado(s).</p>
                        {/if}
                    </section>
                {:else if modo === 'visualizacao' && podeEditar}
                    <SeletorUnico rotulo="Ver a situação do discente (opcional)" opcoes={plano.discentes}
                        bind:selecionado={discenteid} textoVazio="O curso não tem discentes na turma." />
                {:else if modo === 'visualizacao' && !podeEditar}
                    <p class="sys-muted">Este é o seu plano de aprendizagem nesta unidade didática.</p>
                {/if}

                {#if modo === 'edicao'}
                    <!-- Edição: tópicos, calendário dos eventos e currículo do tópico
                         (disposição da referência `planoAprendizagem.png`). -->
                    <section class="gs-plano-bloco" aria-labelledby="gs-plano-topicos">
                        <h4 class="gs-md-secao" id="gs-plano-topicos">Edição do plano de aprendizagem</h4>
                        {#if plano.topicos.length === 0}
                            <p class="sys-vazio">A unidade didática não está vinculada a um curso do Moodle no currículo.</p>
                        {:else}
                            <EditorPlano {config} {cursoid} {unidadeid} {plano} {versao}
                                aoSalvo={aposSalvar} {aoErro} />
                        {/if}
                    </section>
                {/if}

                {#if modo === 'visualizacao'}
                    <section class="gs-plano-bloco" aria-labelledby="gs-plano-topicos-vis">
                        <h4 class="gs-md-secao" id="gs-plano-topicos-vis">Tópicos e eventos</h4>
                        {#if plano.topicos.every((t) => t.eventos.length === 0)}
                            <p class="sys-vazio">Nenhum tópico com eventos no plano desta unidade didática.</p>
                        {:else}
                            {#each plano.topicos.filter((t) => t.eventos.length > 0) as topico (topico.sectionid)}
                                <article class="gs-plano-vis-topico">
                                    <h5>{topico.nome} <span class="sys-muted">· {topico.curso}</span></h5>
                                    <ul class="gs-plano-vis-eventos">
                                        {#each topico.eventos as ev (ev.eventoid)}
                                            <li>
                                                <strong>{rotuloEvento(eventoPorId.get(ev.eventoid))}</strong>
                                                <dl>
                                                    <dt>Metodologias</dt>
                                                    <dd>{ev.metodologiaids.map((id) => metodologiaPorId.get(id)).filter(Boolean).join(', ') || SEM_DATA}</dd>
                                                    <dt>Ementas</dt>
                                                    <dd>{ev.ementaids.map((id) => ementaPorId.get(id)).filter(Boolean).join(', ') || SEM_DATA}</dd>
                                                    <dt>Conteúdos curriculares</dt>
                                                    <dd>{ev.conteudoids.map((id) => conteudoPorId.get(id)).filter(Boolean).join(', ') || SEM_DATA}</dd>
                                                </dl>
                                            </li>
                                        {/each}
                                    </ul>
                                </article>
                            {/each}
                        {/if}
                    </section>
                {/if}

                <!-- Ementas e conteúdos da unidade: o que falta vincular a um tópico
                     (edição), a situação dos discentes marcados (execução) e as
                     competências de cada conteúdo. -->
                <section class="gs-plano-bloco" aria-labelledby="gs-plano-ementas">
                    <h4 class="gs-md-secao" id="gs-plano-ementas">Ementas e conteúdos curriculares da unidade</h4>
                    {#if modo === 'execucao'}
                        {#if discentesSel.length === 0}
                            <Alerta tom="info" papel="status">
                                Marque os discentes acima para alterar a situação da unidade, das ementas e dos conteúdos.
                            </Alerta>
                        {/if}
                        <div class="gs-plano-lote" role="group" aria-label="Alterar a situação em lote">
                            <label class="gs-plano-lote-campo" for="gs-plano-lote-situacao">Situação
                                <select id="gs-plano-lote-situacao" class="sys-selecao sys-selecao-sm" bind:value={situacaoBulk}>
                                    {#each SITUACOES as s (s.valor)}<option value={s.valor}>{s.rotulo}</option>{/each}
                                </select>
                            </label>
                            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                disabled={!discentesSel.length || !itensSel.length} onclick={aplicarSituacao}>
                                Aplicar a {itensSel.length} item(ns) de {discentesSel.length} discente(s)
                            </button>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                disabled={!itensSel.length} onclick={() => (itensSel = [])}>Limpar seleção</button>
                        </div>
                        <div class="gs-plano-unidade-item">
                            <label class="gs-plano-item-selecao">
                                <input type="checkbox" checked={itensSel.includes(`unidade:${plano.unidade.id}`)}
                                    onchange={() => alternarItem('unidade', plano!.unidade.id)} />
                                Unidade didática
                            </label>
                            {@render situacaoItem('unidade', plano.unidade.id, 'a unidade didática')}
                        </div>
                    {/if}
                    {#if modo === 'edicao'}
                        {#if ementasPendentes || conteudosPendentes}
                            <Alerta tom="aviso" papel="status">
                                Ainda falta vincular a algum tópico: {ementasPendentes} ementa(s) e {conteudosPendentes} conteúdo(s) curricular(es).
                            </Alerta>
                        {:else if plano.ementas.length}
                            <Alerta tom="sucesso" papel="status">Todas as ementas e conteúdos estão vinculados a tópicos.</Alerta>
                        {/if}
                    {/if}
                    {#if plano.ementas.length === 0}
                        <p class="sys-vazio">A unidade didática não tem ementas cadastradas.</p>
                    {/if}
                    {#each plano.ementas as ementa (ementa.id)}
                        <details class="gs-plano-ementa" open>
                            <summary>
                                {#if modo === 'execucao'}
                                    <input type="checkbox" checked={itensSel.includes(`ementa:${ementa.id}`)}
                                        onclick={(evento) => { evento.stopPropagation(); alternarItem('ementa', ementa.id); }}
                                        aria-label={`Selecionar a ementa ${ementa.titulo} para a situação em lote`} />
                                {/if}
                                <span class="gs-plano-ementa-titulo">{ementa.titulo}</span>
                                {#if modo === 'edicao'}
                                    {#if ementa.noplano}
                                        <Selo tom="sucesso" tamanho="sm"><CheckCircleOutline /> No plano</Selo>
                                    {:else}
                                        <Selo tom="aviso" tamanho="sm"><ExclamationCircleOutline /> Falta vincular</Selo>
                                    {/if}
                                {:else if modo === 'visualizacao'}
                                    {@render seloSituacao(ementa.situacao)}
                                {:else}
                                    {@render situacaoItem('ementa', ementa.id, `a ementa ${ementa.titulo}`)}
                                {/if}
                            </summary>
                            <ul class="gs-plano-conteudos">
                                {#each ementa.conteudos as conteudo (conteudo.id)}
                                    <li>
                                        <div class="gs-plano-conteudo">
                                            {#if modo === 'execucao'}
                                                <input type="checkbox" checked={itensSel.includes(`conteudo:${conteudo.id}`)}
                                                    onchange={() => alternarItem('conteudo', conteudo.id)}
                                                    aria-label={`Selecionar o conteúdo ${conteudo.titulo} para a situação em lote`} />
                                            {/if}
                                            <span>{conteudo.titulo}</span>
                                            {#if conteudo.teoria}<Selo tamanho="sm">Te</Selo>{/if}
                                            {#if conteudo.pratica}<Selo tamanho="sm">Pr</Selo>{/if}
                                            {#if modo === 'edicao'}
                                                {#if conteudo.noplano}
                                                    <Selo tom="sucesso" tamanho="sm">No plano</Selo>
                                                {:else}
                                                    <Selo tom="aviso" tamanho="sm">Falta vincular</Selo>
                                                {/if}
                                            {:else if modo === 'visualizacao'}
                                                {@render seloSituacao(conteudo.situacao)}
                                            {/if}
                                        </div>
                                        {#if conteudo.competencias.length}
                                            <p class="gs-plano-competencias">
                                                Competências:
                                                {#each conteudo.competencias as competencia (competencia.id)}
                                                    <Selo tom="info" tamanho="sm">{comSigla(competencia.titulo, competencia.sigla)}</Selo>
                                                {/each}
                                            </p>
                                        {/if}
                                        {#if modo === 'execucao'}
                                            {@render situacaoItem('conteudo', conteudo.id, `o conteúdo ${conteudo.titulo}`)}
                                        {/if}
                                    </li>
                                {:else}
                                    <li class="sys-muted">Nenhum conteúdo curricular nesta ementa.</li>
                                {/each}
                            </ul>
                        </details>
                    {/each}
                    {#if modo === 'execucao'}
                        <div class="gs-plano-acoes">
                            <p class="sys-muted">{totalPendentes} alteração(ões) pendente(s)</p>
                            <div class="gs-plano-acoes-botoes">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={!totalPendentes}
                                    onclick={() => (pendentes = {})}>Desfazer</button>
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                    disabled={!totalPendentes || salvandoSituacoes} aria-busy={salvandoSituacoes}
                                    onclick={() => (confirmandoSituacoes = true)}>Salvar situações ({totalPendentes})</button>
                            </div>
                        </div>
                    {/if}
                </section>

                {#if modo !== 'execucao'}
                    <section class="gs-plano-bloco" aria-labelledby="gs-plano-avaliacoes">
                        <h4 class="gs-md-secao" id="gs-plano-avaliacoes">Avaliações da unidade didática</h4>
                        {#if plano.avaliacoes.vinculos.length === 0}
                            <p class="sys-vazio">A unidade didática não está vinculada ao currículo do curso.</p>
                        {/if}
                        {#each plano.avaliacoes.vinculos as vinculo (`${vinculo.id}:${versao}`)}
                            <AvaliacoesPlano {config} {cursoid} {unidadeid} {vinculo} tipos={plano.avaliacoes.tipos}
                                editavel={modo === 'edicao'} aoSalvo={aposSalvar} {aoErro} />
                        {/each}
                    </section>
                {/if}
            {:else if cursoid > 0 && unidadeid <= 0 && unidades.length > 0}
                <p class="sys-muted">Escolha a unidade didática.</p>
            {/if}
        {/if}
    </div>
</PainelServico>

<DialogoConfirmacao aberto={confirmandoSituacoes} titulo="Salvar situações dos discentes"
    mensagem={`Gravar ${totalPendentes} alteração(ões) de situação para ${discentesSel.length} discente(s)${nomesSelecionados ? ` (${nomesSelecionados})` : ''}? É a mesma situação do Relatório discente, e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvarSituacoes} aoCancelar={() => (confirmandoSituacoes = false)} />

<style>
    .gs-plano {
        display: grid;
        gap: 0.9rem;
        padding: 1rem 1.25rem 1.25rem;
        min-width: 0;
    }
    .gs-plano-escolha {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr));
        gap: 0.75rem;
    }
    .gs-plano-unidade {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.6rem 0.75rem;
        background: var(--sys-fundo-subtil);
        border-inline-start: 3px solid var(--color-primary-700);
    }
    .gs-plano-unidade h4 {
        margin: 0;
        font-size: 1rem;
        font-weight: 700;
    }
    .gs-plano-unidade p {
        margin: 0.15rem 0 0;
    }
    .gs-plano-bloco {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
    }
    .gs-plano-bloco > .gs-md-secao {
        padding: 0;
    }
    .gs-plano-ementa {
        border: 1px solid var(--color-base-300);
        padding: 0.5rem 0.75rem;
    }
    .gs-plano-ementa summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.4rem;
        cursor: pointer;
    }
    .gs-plano-ementa-titulo {
        font-weight: 650;
    }
    .gs-plano-conteudos {
        display: grid;
        gap: 0.4rem;
        margin: 0.5rem 0 0;
        padding: 0;
        list-style: none;
    }
    .gs-plano-conteudos > li {
        display: grid;
        gap: 0.25rem;
        padding: 0.4rem 0.6rem;
        background: var(--sys-fundo-subtil);
    }
    .gs-plano-conteudo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-plano-competencias {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.3rem;
        margin: 0;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }
    .gs-plano-situacao {
        justify-self: start;
    }
    .gs-plano-situacao-pendente {
        outline: 2px solid var(--sys-acento);
    }
    .gs-plano-vis-topico {
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-inline-start: 3px solid var(--color-primary-700);
    }
    .gs-plano-vis-topico h5 {
        margin: 0 0 0.35rem;
        font-size: 0.95rem;
        font-weight: 650;
    }
    .gs-plano-vis-eventos {
        display: grid;
        gap: 0.5rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-plano-vis-eventos dl {
        display: grid;
        grid-template-columns: max-content 1fr;
        gap: 0.15rem 0.6rem;
        margin: 0.25rem 0 0;
        font-size: 0.85rem;
    }
    .gs-plano-vis-eventos dt {
        color: var(--sys-muted);
    }
    .gs-plano-vis-eventos dd {
        margin: 0;
    }
    .gs-plano-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-plano-acoes-botoes {
        display: flex;
        gap: 0.5rem;
    }
    .gs-plano-alunos {
        display: grid;
        gap: 0.5rem;
        min-width: 0;
    }
    .gs-plano-alunos-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-plano-alunos-cabecalho > .gs-md-secao {
        padding: 0;
    }
    .gs-plano-alunos-acoes {
        display: flex;
        gap: 0.4rem;
    }
    .gs-plano-alunos-lista {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr));
        gap: 0.25rem 0.75rem;
        max-height: 12rem;
        overflow: auto;
        margin: 0;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
        list-style: none;
    }
    .gs-plano-alunos-lista label {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.88rem;
    }
    .gs-plano-lote {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0.5rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
    }
    .gs-plano-lote-campo {
        display: grid;
        gap: 0.2rem;
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--sys-muted);
    }
    .gs-plano-unidade-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.45rem 0.6rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-superficie);
    }
    .gs-plano-item-selecao {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        font-weight: 650;
    }
    .gs-plano-resumo {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    /* O modo ativo tem o desenho da aba escolhida do kit (gs-md-aba). */
    .gs-plano-modos .gs-md-aba[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: #fff;
    }
</style>
