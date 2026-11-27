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
    import TopicoPlano from './plano/TopicoPlano.svelte';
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

    // Execução: as situações mudadas ficam pendentes até o Salvar (confirmação do §9).
    let pendentes = $state<Record<string, Situacao>>({});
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
    let topicosPorCurso = $derived.by(() => {
        const grupos = new Map<number, { curso: string; topicos: Plano['topicos'] }>();
        for (const topico of plano?.topicos ?? []) {
            const grupo = grupos.get(topico.courseid) ?? { curso: topico.curso, topicos: [] };
            grupo.topicos.push(topico);
            grupos.set(topico.courseid, grupo);
        }
        return [...grupos.values()];
    });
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
    }

    function situacaoAtual(tipo: string, id: number, gravada: Situacao): Situacao {
        return pendentes[`${tipo}:${id}`] ?? gravada;
    }

    function trocarSituacao(tipo: string, id: number, gravada: Situacao, valor: Situacao): void {
        const chave = `${tipo}:${id}`;
        if (valor === gravada) {
            delete pendentes[chave];
        } else {
            pendentes[chave] = valor;
        }
    }

    async function salvarSituacoes(): Promise<void> {
        confirmandoSituacoes = false;
        salvandoSituacoes = true;
        let gravadas = 0;
        for (const [chave, status] of Object.entries(pendentes)) {
            const [tiporef, ref] = chave.split(':');
            const r = await operationApi(config.apiUrl, config.sesskey, 'plano_aprendizagem_situacao_salvar', {
                cursoid, unidadeid, discenteid, tiporef, refid: Number(ref), status,
            });
            if (!r.ok) {
                salvandoSituacoes = false;
                aoErro(r.error);
                await carregarPlano();
                return;
            }
            gravadas++;
        }
        salvandoSituacoes = false;
        await aposSalvar(`${gravadas} situação(ões) do discente atualizada(s).`);
    }

    let nomeDiscente = $derived(plano?.discentes.find((d) => d.id === discenteid)?.nome ?? '');
</script>

{#snippet seletorSituacao(tipo: string, id: number, gravada: Situacao, rotulo: string)}
    <label class="gs-plano-situacao">
        <span class="sr-only">Situação de {rotulo}</span>
        <select class="sys-selecao sys-selecao-sm" value={situacaoAtual(tipo, id, gravada)}
            class:gs-plano-situacao-pendente={pendentes[`${tipo}:${id}`] !== undefined}
            onchange={(evento) => trocarSituacao(tipo, id, gravada, (evento.currentTarget as HTMLSelectElement).value as Situacao)}>
            {#each SITUACOES as s (s.valor)}<option value={s.valor}>{s.rotulo}</option>{/each}
        </select>
    </label>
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
                    {#if modo !== 'edicao' && plano.discenteid > 0}
                        {#if modo === 'execucao'}
                            {@render seletorSituacao('unidade', plano.unidade.id, plano.unidade.situacao, 'a unidade didática')}
                        {:else}
                            {@render seloSituacao(plano.unidade.situacao)}
                        {/if}
                    {/if}
                </header>

                {#if modo !== 'edicao' && podeEditar}
                    <!-- Execução: um discente obrigatório; Visualização: opcional (situações dele). -->
                    <SeletorUnico rotulo={modo === 'execucao' ? 'Discente da turma do curso' : 'Ver a situação do discente (opcional)'}
                        opcoes={plano.discentes} bind:selecionado={discenteid}
                        textoVazio="O curso não tem discentes na turma." />
                {:else if modo === 'visualizacao' && !podeEditar}
                    <p class="sys-muted">Este é o seu plano de aprendizagem nesta unidade didática.</p>
                {/if}

                {#if modo === 'edicao'}
                    <!-- Edição: tópicos, ementas/conteúdos com o que falta e avaliações. -->
                    <section class="gs-plano-bloco" aria-labelledby="gs-plano-topicos">
                        <h4 class="gs-md-secao" id="gs-plano-topicos">Tópicos do curso do Moodle</h4>
                        {#if plano.topicos.length === 0}
                            <p class="sys-vazio">A unidade didática não está vinculada a um curso do Moodle no currículo.</p>
                        {:else}
                            {#each topicosPorCurso as grupo (grupo.curso)}
                                <p class="gs-plano-curso-moodle">{grupo.curso}</p>
                                {#each grupo.topicos as topico (`${topico.sectionid}:${versao}`)}
                                    <TopicoPlano {config} {cursoid} {unidadeid} {topico} eventos={plano.eventos}
                                        metodologias={plano.metodologias} ementas={plano.ementas}
                                        aoSalvo={aposSalvar} {aoErro} />
                                {/each}
                            {/each}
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

                {#if modo !== 'execucao' || plano.discenteid > 0}
                    <!-- Ementas e conteúdos da unidade: o que falta vincular a um tópico
                         (edição), a situação do discente (execução e visualização) e as
                         competências de cada conteúdo. -->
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
                                    {#if modo === 'edicao'}
                                        {#if ementa.noplano}
                                            <Selo tom="sucesso" tamanho="sm"><CheckCircleOutline /> No plano</Selo>
                                        {:else}
                                            <Selo tom="aviso" tamanho="sm"><ExclamationCircleOutline /> Falta vincular</Selo>
                                        {/if}
                                    {:else if modo === 'visualizacao'}
                                        {@render seloSituacao(ementa.situacao)}
                                    {/if}
                                </summary>
                                {#if modo === 'execucao'}
                                    {@render seletorSituacao('ementa', ementa.id, ementa.situacao, `a ementa ${ementa.titulo}`)}
                                {/if}
                                <ul class="gs-plano-conteudos">
                                    {#each ementa.conteudos as conteudo (conteudo.id)}
                                        <li>
                                            <div class="gs-plano-conteudo">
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
                                                {@render seletorSituacao('conteudo', conteudo.id, conteudo.situacao, `o conteúdo ${conteudo.titulo}`)}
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
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={!totalPendentes}
                                    onclick={() => (pendentes = {})}>Desfazer</button>
                                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                    disabled={!totalPendentes || salvandoSituacoes} aria-busy={salvandoSituacoes}
                                    onclick={() => (confirmandoSituacoes = true)}>Salvar situações ({totalPendentes})</button>
                            </div>
                        {/if}
                    </section>
                {:else}
                    <p class="sys-muted">Escolha um discente para atualizar a situação da unidade, das ementas e dos conteúdos.</p>
                {/if}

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

<DialogoConfirmacao aberto={confirmandoSituacoes} titulo="Salvar situações do discente"
    mensagem={`Gravar ${totalPendentes} situação(ões) de ${nomeDiscente || 'o discente'}? É a mesma situação do Relatório discente, e cada alteração será registrada no histórico de auditoria.`}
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
    .gs-plano-curso-moodle {
        margin: 0.25rem 0 0;
        font-weight: 600;
        color: var(--color-primary-700);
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
        justify-content: flex-end;
        gap: 0.5rem;
    }
    /* O modo ativo tem o desenho da aba escolhida do kit (gs-md-aba). */
    .gs-plano-modos .gs-md-aba[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: #fff;
    }
</style>
