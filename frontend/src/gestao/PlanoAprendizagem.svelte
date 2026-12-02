<script lang="ts">
    /**
     * Cronograma de aprendizagem (serviço da Gestão, AGENTS.md §16).
     *
     * Escolhe-se o **curso acadêmico** e uma **unidade didática** do currículo do
     * projeto pedagógico dele. O plano é do curso × unidade (o mesmo para todos os
     * discentes da turma); cada discente recebe o seu pela situação de cada
     * unidade, ementa e conteúdo (`_historico_status`), que é **automática**:
     * recalculada pelo Diário de aprendizagem sobre os eventos do plano
     * (`situacoes_academicas`). Não há edição manual da situação.
     *
     * Dois modos, nos botões do topo:
     * - **Edição do cronograma** (gestão e docente designado na unidade): escolhe primeiro
     *   os **tópicos** dos cursos do Moodle vinculados à unidade com as
     *   **metodologias, ementas e conteúdos** e depois os **eventos** que recebem
     *   essas escolhas, em ciclos (`plano/EditorPlano.svelte`); e as **avaliações**
     *   da unidade, as mesmas do currículo (`AvaliacoesPlano`).
     * - **Visualização do cronograma de aprendizagem** (`plano/VisualizacaoPlano.svelte`,
     *   Calendário de aprendizagem, desenho de `PainelPlano.png`): somente leitura, exceto as
     *   **observações** e os **fatos observados** do discente escolhido em cada
     *   evento, que quem edita a unidade corrige ali mesmo
     *   (`plano_aprendizagem_observacao_salvar`, confirmação do §9). É o único modo
     *   do discente, sempre com o próprio plano (sem edição).
     */
    import { onMount, untrack } from 'svelte';
    import PainelServico from './PainelServico.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import EditorPlano from './plano/EditorPlano.svelte';
    import AvaliacoesPlano from './plano/AvaliacoesPlano.svelte';
    import VisualizacaoPlano from './plano/VisualizacaoPlano.svelte';
    import ServicoDoEvento from './plano/ServicoDoEvento.svelte';
    import {
        BookOpenReaderOutline, CheckCircleOutline, EditOutline, ExclamationCircleOutline, EyeOutline,
    } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { avisarPlanoAlterado, ouvirPlanoAlterado } from '../lib/planoAlterado';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import {
        comSigla, daModalidade, rotuloEvento, rotuloSituacao, tomSituacao,
        type CursoPlano, type Plano, type UnidadePlano,
    } from './plano/tipos';

    let { config, aoErro, aoSucesso, unidadeinicial = 0, eventosiniciais = [] }: {
        config: ConfigApp;
        aoErro: (mensagem: string) => void;
        aoSucesso?: (mensagem: string) => void;
        /** Unidade didática do link direto do diário (`?abrir=plano&unidadeid=N`). */
        unidadeinicial?: number;
        /** Eventos do atalho "Montar plano" da Programação: a Edição abre no dia deles, marcados. */
        eventosiniciais?: number[];
    } = $props();

    type Modo = 'edicao' | 'visualizacao';

    let cursos = $state<CursoPlano[]>([]);
    let cursoid = $state(0);
    let unidades = $state<UnidadePlano[]>([]);
    let unidadeid = $state(0);
    let plano = $state<Plano | null>(null);
    let discenteid = $state(0);
    // Todos abrem na Visualização (o desenho do modelo); quem edita troca o modo.
    // O atalho "Montar plano" (`?abrir=plano&unidadeid=N`) vem para montar o plano
    // da unidade, então abre na Edição (sem edição na unidade, vale a Visualização).
    let modoEscolhido = $state<Modo>(untrack(() => unidadeinicial) > 0 ? 'edicao' : 'visualizacao');
    let carregandoCursos = $state(true);
    let carregandoPlano = $state(false);
    let erro = $state('');
    // A cada gravação o plano é relido; a versão remonta os editores dos tópicos.
    let versao = $state(0);

    // Nova lista de presença / novo diário de aprendizagem de um evento (botões do card
    // do evento na Visualização), abertos no modal `plano/ServicoDoEvento.svelte`. Só
    // para quem tem o serviço liberado nas Autorizações (sem a lista na configuração,
    // tudo liberado — o mesmo padrão do App); as regras do evento ficam no formulário.
    let servicoDoEvento = $state<{ fluxo: 'listapresenca' | 'diario' | 'rotina'; eventoid: number } | null>(null);
    function podeServico(chave: string): boolean {
        const liberados = (config as unknown as { autorizacoes?: { chaves?: string[] } }).autorizacoes?.chaves;
        return !Array.isArray(liberados) || liberados.map(String).includes(chave);
    }
    const servicos = {
        listapresenca: podeServico('listapresenca'), diario: podeServico('diario'), rotina: podeServico('rotina'),
    };

    let cursoAtual = $derived(cursos.find((c) => c.id === cursoid) ?? null);
    let unidadeAtual = $derived(unidades.find((u) => u.id === unidadeid) ?? null);
    let podeEditar = $derived(unidadeAtual?.podeeditar === true);
    // Edição do cronograma: quem edita a unidade e, com o bloqueio ligado pela gestão,
    // só a gestão — o docente fica só com a Visualização (o servidor reforça).
    let podeEditarCronograma = $derived(podeEditar && (plano ? plano.podeeditarcronograma !== false : true));
    // Quem não edita o cronograma só visualiza (o discente, o próprio plano).
    let modo = $derived<Modo>(podeEditarCronograma ? modoEscolhido : 'visualizacao');
    // Bloqueio da Edição pelo docente (opção da gestão, por curso × unidade).
    let podeGerir = $derived(config.podeGerir === true);
    let confirmandoBloqueio = $state(false);
    let bloqueioPedido = $state(false);
    let gravandoBloqueio = $state(false);

    function pedirBloqueio(evento: Event): void {
        const caixa = evento.currentTarget as HTMLInputElement;
        bloqueioPedido = caixa.checked;
        // A caixa só muda depois da confirmação (§9).
        caixa.checked = plano?.edicaobloqueada === true;
        confirmandoBloqueio = true;
    }

    async function confirmarBloqueio(): Promise<void> {
        confirmandoBloqueio = false;
        gravandoBloqueio = true;
        const r = await operationApi<{ bloqueado: boolean }>(config.apiUrl, config.sesskey,
            'plano_aprendizagem_bloqueio_salvar', { cursoid, unidadeid, bloquear: bloqueioPedido });
        gravandoBloqueio = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        if (plano) plano = { ...plano, edicaobloqueada: r.bloqueado };
        aoSucesso?.(r.bloqueado
            ? 'Edição do cronograma bloqueada para o docente nesta unidade didática.'
            : 'Edição do cronograma liberada para o docente nesta unidade didática.');
    }
    let metodologiaPorId = $derived(new Map((plano?.metodologias ?? []).map((m) => [m.id, comSigla(m.titulo, m.sigla)])));
    let eventoPorId = $derived(new Map((plano?.eventos ?? []).map((e) => [e.id, e])));
    let ementaPorId = $derived(new Map((plano?.ementas ?? []).map((e) => [e.id, e.titulo])));
    let conteudoPorId = $derived(new Map((plano?.ementas ?? []).flatMap((e) => e.conteudos.map((c) => [c.id, c.titulo]))));
    let ementasPendentes = $derived((plano?.ementas ?? []).filter((e) => !e.noplano).length);
    let conteudosPendentes = $derived(new Set((plano?.ementas ?? [])
        .flatMap((e) => e.conteudos.filter((c) => !c.noplano).map((c) => c.id))).size);

    // Unidade pedida pelo link direto: entra escolhida quando as unidades do curso
    // chegam (`carregarUnidades`), sem depender de ordem de eventos.
    let unidadePendente = 0;

    async function carregarCursos(): Promise<void> {
        carregandoCursos = true;
        const r = await operationApi<{ cursos: CursoPlano[] }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_cursos', {});
        carregandoCursos = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        cursos = r.cursos;
        if (unidadeinicial > 0 && await escolherCursoDaUnidade(unidadeinicial)) {
            return;
        }
        if (cursos.length === 1) {
            cursoid = cursos[0].id;
        }
    }

    /**
     * Atalho do diário de aprendizagem: escolhe o curso cujo currículo tem
     * a unidade didática pedida. As unidades do curso são lidas pelo `$effect` do
     * curso escolhido, que já entra na unidade pendente.
     */
    async function escolherCursoDaUnidade(unidade: number): Promise<boolean> {
        for (const curso of cursos) {
            const r = await operationApi<{ unidades: UnidadePlano[] }>(config.apiUrl, config.sesskey,
                'plano_aprendizagem_unidades', { cursoid: curso.id });
            if (!r.ok) continue;
            if (!r.unidades.some((item) => Number(item.id) === Number(unidade))) continue;
            unidadePendente = unidade;
            cursoid = curso.id;
            return true;
        }
        return false;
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
        if (unidadePendente > 0 && unidades.some((item) => Number(item.id) === unidadePendente)) {
            unidadeid = unidadePendente;
            unidadePendente = 0;
        } else if (unidades.length === 1) {
            unidadeid = unidades[0].id;
        }
    }

    async function carregarPlano(): Promise<void> {
        if (cursoid <= 0 || unidadeid <= 0) {
            plano = null;
            versaoPlano = '';
            return;
        }
        // A versão é lida antes do plano: uma gravação no meio do caminho deixa a
        // versão velha e a próxima consulta relê de novo (nunca o contrário).
        void lerVersao(cursoid, unidadeid).then((v) => { versaoPlano = v ?? ''; });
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
        versao++;
    }

    // Reatividade: a tela relê o plano quando a versão dele muda (um diário de
    // aprendizagem gravado ou alterado — que também recalcula a situação — ou o
    // cronograma de aprendizagem da turma), seja
    // pela consulta a cada 30s com a aba visível, ao voltar para a aba, ou na hora
    // pelo aviso de outra aba deste navegador (`lib/planoAlterado.ts`).
    const INTERVALO_VERSAO_MS = 30000;
    let versaoPlano = '';
    let conferindo = false;

    async function lerVersao(curso: number, unidade: number): Promise<string | null> {
        const r = await operationApi<{ versao: string }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_versao',
            { cursoid: curso, unidadeid: unidade });
        return r.ok ? r.versao : null;
    }

    /**
     * Não relê com trabalho em andamento na tela: rascunho da Edição, observações em
     * edição ou uma confirmação aberta — a mudança entra na próxima consulta depois disso.
     */
    function podeRecarregar(): boolean {
        return Boolean(plano) && !carregandoPlano && modo !== 'edicao' && !edicaoObs && !confirmandoObs
            && !salvandoObs;
    }

    async function conferirVersao(): Promise<void> {
        if (conferindo || !podeRecarregar() || document.visibilityState !== 'visible') return;
        conferindo = true;
        const curso = cursoid;
        const unidade = unidadeid;
        const atual = await lerVersao(curso, unidade);
        conferindo = false;
        if (atual === null || curso !== cursoid || unidade !== unidadeid || atual === versaoPlano) return;
        if (!podeRecarregar()) return;
        await carregarPlano();
    }

    onMount(() => {
        void carregarCursos();
        const relogio = setInterval(() => void conferirVersao(), INTERVALO_VERSAO_MS);
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') void conferirVersao();
        };
        document.addEventListener('visibilitychange', aoVoltar);
        const pararDeOuvir = ouvirPlanoAlterado(() => void conferirVersao());
        return () => {
            clearInterval(relogio);
            document.removeEventListener('visibilitychange', aoVoltar);
            pararDeOuvir();
        };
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
        // Outras abas com o plano aberto relêem na hora.
        avisarPlanoAlterado();
        await carregarPlano();
    }

    // Edição das observações e dos fatos do discente escolhido num evento
    // (Visualização). Um evento por vez; o resto do plano continua só leitura.
    type EdicaoObservacao = { eventoid: number; observacao: string; fatos: number[] };
    let edicaoObs = $state<EdicaoObservacao | null>(null);
    let confirmandoObs = $state(false);
    let salvandoObs = $state(false);
    let opcoesFatos = $derived((plano?.fatos ?? []).map((f) => ({
        id: f.id, nome: f.sigla ? `${f.sigla} — ${f.titulo}` : f.titulo,
    })));
    let nomeDiscente = $derived(plano?.discentes.find((d) => d.id === plano?.discenteid)?.nome ?? '');

    function editarObservacao(eventoid: number, atual: { observacao: string; fatolegendaids?: number[] } | null | undefined): void {
        edicaoObs = { eventoid, observacao: atual?.observacao ?? '', fatos: [...(atual?.fatolegendaids ?? [])] };
    }

    async function salvarObservacao(): Promise<void> {
        confirmandoObs = false;
        if (!edicaoObs || !plano) return;
        salvandoObs = true;
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_observacao_salvar', {
            cursoid, unidadeid, discenteid: plano.discenteid, eventoid: edicaoObs.eventoid,
            observacao: edicaoObs.observacao, fatolegendaids: edicaoObs.fatos,
        });
        salvandoObs = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        edicaoObs = null;
        await aposSalvar('Observações e fatos observados do discente gravados.');
    }

    // Trocar de discente ou de unidade descarta a edição aberta.
    $effect(() => {
        void discenteid;
        void unidadeid;
        untrack(() => { edicaoObs = null; });
    });

</script>

{#snippet formObservacao(ev: { eventoid: number })}
    {#if edicaoObs && edicaoObs.eventoid === ev.eventoid}
        <form class="gs-plano-obs-form" onsubmit={(e) => { e.preventDefault(); confirmandoObs = true; }}>
            <label class="sys-label" for={`gs-plano-obs-${ev.eventoid}`}>Observações</label>
            <textarea id={`gs-plano-obs-${ev.eventoid}`} class="sys-area-texto" rows="3"
                bind:value={edicaoObs.observacao}></textarea>
            {#if opcoesFatos.length === 0}
                <p class="sys-muted">Nenhuma legenda cadastrada na modalidade Fatos observados.</p>
            {:else}
                <MultiSelect rotulo="Fatos observados" opcoes={opcoesFatos} bind:selecionados={edicaoObs.fatos} />
            {/if}
            <div class="gs-plano-obs-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={salvandoObs}
                    onclick={() => (edicaoObs = null)}>Cancelar</button>
                <button type="submit" class="sys-botao sys-botao-primario sys-botao-sm" disabled={salvandoObs}>
                    {salvandoObs ? 'Salvando…' : 'Salvar observações e fatos'}</button>
            </div>
        </form>
    {/if}
{/snippet}

{#snippet seletorDiscente()}
    {#if plano}
        <SeletorUnico rotulo="Discente" opcoes={plano.discentes}
            bind:selecionado={discenteid} textoVazio="O curso não tem discentes na turma." />
    {/if}
{/snippet}

{#snippet seloSituacao(valor: string)}
    {#if plano && plano.discenteid > 0}
        <Selo tom={tomSituacao(valor)} tamanho="sm">{rotuloSituacao(valor)}</Selo>
    {/if}
{/snippet}

<PainelServico idTitulo="gs-plano-titulo">
    {#snippet icone()}<BookOpenReaderOutline />{/snippet}
    {#snippet titulo()}Cronograma de aprendizagem{/snippet}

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
                <SeletorUnico rotulo="Unidade didática"
                    opcoes={unidades.map((u) => ({ id: u.id, nome: comSigla(u.titulo, u.sigla) }))}
                    bind:selecionado={unidadeid} desabilitado={cursoid <= 0}
                    textoVazio={cursoid > 0 ? 'O currículo do curso não tem unidade didática para o seu perfil.' : 'Escolha o curso.'} />
            </section>

            {#if podeEditarCronograma}
                <div class="gs-md-abas gs-plano-modos" role="group" aria-label="Modo do plano">
                    <button type="button" class="gs-md-aba" aria-pressed={modo === 'visualizacao'}
                        onclick={() => (modoEscolhido = 'visualizacao')}><EyeOutline /> Visualização do cronograma de aprendizagem</button>
                    <button type="button" class="gs-md-aba" aria-pressed={modo === 'edicao'}
                        onclick={() => (modoEscolhido = 'edicao')}><EditOutline /> Edição do cronograma</button>
                </div>
            {/if}
            {#if podeGerir && plano && unidadeid > 0}
                <!-- Opção da gestão: marcada, o docente deixa de ver a Edição do cronograma
                     desta unidade (fica com a Visualização). -->
                <label class="gs-plano-bloqueio">
                    <input type="checkbox" checked={plano.edicaobloqueada === true} disabled={gravandoBloqueio}
                        onchange={pedirBloqueio} />
                    Bloquear a Edição do cronograma para o docente nesta unidade didática
                </label>
            {/if}

            {#if carregandoPlano && !plano}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o cronograma…</p>
            {:else if plano && modo === 'visualizacao'}
                <!-- Calendário de aprendizagem (PainelPlano.png): progresso, filtros,
                     calendário, instruções do dia, avaliações, prazos e conteúdos. -->
                <VisualizacaoPlano {plano} curso={cursoAtual} {podeEditar}
                    seletorDiscente={podeEditar ? seletorDiscente : undefined}
                    {formObservacao} edicaoEventoid={edicaoObs?.eventoid ?? 0}
                    aoEditarObservacao={editarObservacao}
                    {servicos} aoNovoServico={(fluxo, eventoid) => (servicoDoEvento = { fluxo, eventoid })}
                    exploradorUrl={String((config as unknown as { exploradorUrl?: string }).exploradorUrl ?? '')}
                    configApi={config} />
                {#if !podeEditar}
                    <p class="sys-muted">Este é o seu cronograma de aprendizagem nesta unidade didática.</p>
                {/if}
            {:else if plano}
                <header class="gs-plano-unidade">
                    <div>
                        <h4>{comSigla(plano.unidade.titulo, plano.unidade.sigla)}</h4>
                        <p class="sys-muted">
                            {[plano.unidade.tipo, plano.unidade.modulo, plano.unidade.periodo].filter(Boolean).join(' · ') || SEM_DATA}
                            {#if plano.unidade.cargahoraria} · {plano.unidade.cargahoraria} h{/if}
                        </p>
                    </div>
                </header>

                {#if modo === 'edicao'}
                    <!-- Edição: tópicos, calendário dos eventos e currículo do tópico
                         (disposição da referência `planoAprendizagem.png`). -->
                    <section class="gs-plano-bloco" aria-labelledby="gs-plano-topicos">
                        <h4 class="gs-md-secao" id="gs-plano-topicos">Edição do cronograma de aprendizagem</h4>
                        {#if plano.topicos.length === 0}
                            <p class="sys-vazio">A unidade didática não está vinculada a um curso do Moodle no currículo.</p>
                        {:else}
                            <EditorPlano {config} {cursoid} {unidadeid} {plano} {versao}
                                eventosiniciais={unidadeid === unidadeinicial ? eventosiniciais : []}
                                aoSalvo={aposSalvar} {aoErro} />
                        {/if}
                    </section>
                {/if}

                <!-- Ementas e conteúdos da unidade: o que falta vincular a um tópico
                     e as competências de cada conteúdo. -->
                <section class="gs-plano-bloco" aria-labelledby="gs-plano-ementas">
                    <h4 class="gs-md-secao" id="gs-plano-ementas">Ementas e conteúdos curriculares da unidade</h4>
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
                                <span class="gs-plano-ementa-titulo">{ementa.titulo}</span>
                                <!-- Relacionamentos da ementa com eventos no plano gravado. -->
                                <Selo tom={ementa.eventos > 0 ? 'info' : 'neutro'} tamanho="sm">
                                    {ementa.eventos} {ementa.eventos === 1 ? 'instrução' : 'instruções'}
                                </Selo>
                                {#if modo === 'edicao'}
                                    {#if ementa.noplano}
                                        <Selo tom="sucesso" tamanho="sm"><CheckCircleOutline /> No cronograma</Selo>
                                    {:else}
                                        <Selo tom="aviso" tamanho="sm"><ExclamationCircleOutline /> Falta vincular</Selo>
                                    {/if}
                                {:else}
                                    {@render seloSituacao(ementa.situacao)}
                                {/if}
                            </summary>
                            <ul class="gs-plano-conteudos">
                                {#each ementa.conteudos as conteudo (conteudo.id)}
                                    <li>
                                        <div class="gs-plano-conteudo">
                                            <span>{conteudo.titulo}</span>
                                            {#if conteudo.teoria}<Selo tamanho="sm">Te</Selo>{/if}
                                            {#if conteudo.pratica}<Selo tamanho="sm">Pr</Selo>{/if}
                                            <!-- Relacionamentos do conteúdo com eventos no plano gravado. -->
                                            <Selo tom={conteudo.eventos > 0 ? 'info' : 'neutro'} tamanho="sm">
                                                {conteudo.eventos} {conteudo.eventos === 1 ? 'instrução' : 'instruções'}
                                            </Selo>
                                            {#if modo === 'edicao'}
                                                {#if conteudo.noplano}
                                                    <Selo tom="sucesso" tamanho="sm">No cronograma</Selo>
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
                                    </li>
                                {:else}
                                    <li class="sys-muted">Nenhum conteúdo curricular nesta ementa.</li>
                                {/each}
                            </ul>
                        </details>
                    {/each}
                </section>

                <section class="gs-plano-bloco" aria-labelledby="gs-plano-avaliacoes">
                        <h4 class="gs-md-secao" id="gs-plano-avaliacoes">Avaliações {daModalidade(plano.unidade.modalidade)}</h4>
                        {#if plano.avaliacoes.vinculos.length === 0}
                            <p class="sys-vazio">A unidade didática não está vinculada ao currículo do curso.</p>
                        {/if}
                        {#each plano.avaliacoes.vinculos as vinculo (`${vinculo.id}:${versao}`)}
                            <AvaliacoesPlano {config} {cursoid} {unidadeid} {vinculo} tipos={plano.avaliacoes.tipos}
                                editavel={modo === 'edicao'} aoSalvo={aposSalvar} {aoErro} />
                        {/each}
                    </section>
            {:else if cursoid > 0 && unidadeid <= 0 && unidades.length > 0}
                <p class="sys-muted">Escolha a unidade didática.</p>
            {/if}
        {/if}
    </div>
</PainelServico>

<DialogoConfirmacao aberto={confirmandoBloqueio}
    titulo={bloqueioPedido ? 'Bloquear a Edição do cronograma' : 'Liberar a Edição do cronograma'}
    mensagem={bloqueioPedido
        ? 'O docente designado deixa de ver a Edição do cronograma desta unidade didática neste curso (continua com a Visualização). A gestão continua editando.'
        : 'O docente designado volta a ver e usar a Edição do cronograma desta unidade didática neste curso.'}
    textoConfirmar={bloqueioPedido ? 'Bloquear' : 'Liberar'}
    aoConfirmar={() => void confirmarBloqueio()} aoCancelar={() => (confirmandoBloqueio = false)} />

<DialogoConfirmacao aberto={confirmandoObs} titulo="Salvar observações e fatos observados"
    mensagem={`Gravar as observações e os ${edicaoObs?.fatos.length ?? 0} fato(s) observado(s) de ${nomeDiscente || 'o discente'} nesta instrução? As metodologias, ementas e conteúdos do cronograma de aprendizagem do discente não mudam, e a ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvarObservacao} aoCancelar={() => (confirmandoObs = false)} />

<style>
    /* Opção da gestão: bloquear a Edição do cronograma para o docente. */
    .gs-plano-bloqueio {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        margin: 0.5rem 0;
        font-size: 0.9rem;
        color: var(--sys-texto);
    }
    .gs-plano-obs-form {
        display: grid;
        gap: 0.5rem;
        margin-top: 0.5rem;
    }
    .gs-plano-obs-acoes {
        display: flex;
        justify-content: flex-end;
        gap: 0.6rem;
    }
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
    /* O modo ativo tem o desenho da aba escolhida do kit (gs-md-aba). */
    .gs-plano-modos .gs-md-aba[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: #fff;
    }
</style>

{#if servicoDoEvento}
    <ServicoDoEvento apiUrl={config.apiUrl} fluxo={servicoDoEvento.fluxo} eventoid={servicoDoEvento.eventoid}
        aoFechar={() => (servicoDoEvento = null)} />
{/if}
