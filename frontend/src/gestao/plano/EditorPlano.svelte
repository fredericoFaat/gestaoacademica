<script lang="ts">
    /**
     * Edição do plano de aprendizagem (AGENTS.md §16) na disposição da referência
     * `planoAprendizagem.png`: **tópicos** à esquerda, **calendário** e o
     * **currículo do tópico** no centro e os **eventos do dia** à direita.
     *
     * O tópico escolhe os **eventos** da programação da unidade e, por evento, as
     * **metodologias didáticas**, as **ementas** e os **conteúdos curriculares
     * das ementas escolhidas** (sem ementa não há conteúdo — a mesma regra do
     * serviço). O rascunho é do tópico e só vai ao servidor no **Salvar tópico**
     * (`plano_aprendizagem_topico_salvar`), com a confirmação do §9.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import CalendarioMes from '../../lib/CalendarioMes.svelte';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { SEM_DATA, dataCurta, dataPorExtenso, mesAno } from '../../lib/datas';
    import { inicioDoMes, mesAnterior, mesSeguinte, montarCalendario } from '../../lib/calendario';
    import {
        comSigla, diaDoEvento, type EventoProgramacao, type EventoTopico, type Plano, type Topico,
    } from './tipos';

    let {
        config, cursoid, unidadeid, plano, versao, aoSalvo, aoErro,
    }: {
        config: ConfigApp;
        cursoid: number;
        unidadeid: number;
        plano: Plano;
        /** Incrementada a cada gravação: o rascunho é relido do plano. */
        versao: number;
        aoSalvo: (mensagem: string) => void | Promise<void>;
        aoErro: (mensagem: string) => void;
    } = $props();

    // Tópico escolhido (sectionid do curso do Moodle) e dia do calendário.
    let sectionid = $state(0);
    let dia = $state(0);
    let mes = $state(inicioDoMes(new Date()));
    // Filtro das agendas da programação (vazio = todas).
    let agendas = $state<string[]>([]);
    // Rascunho do tópico: os eventos escolhidos e a configuração de cada um.
    let eventoids = $state<number[]>([]);
    let porEvento = $state<Record<number, EventoTopico>>({});
    let confirmando = $state(false);
    let salvando = $state(false);

    const eventoPorId = $derived(new Map(plano.eventos.map((e) => [e.id, e])));
    const metodologiaPorId = $derived(new Map(plano.metodologias.map((m) => [m.id, m.sigla || m.titulo])));
    const ementaPorId = $derived(new Map(plano.ementas.map((e) => [e.id, e.titulo])));
    const conteudoPorId = $derived(new Map(plano.ementas
        .flatMap((e) => e.conteudos.map((c) => [c.id, c.titulo] as [number, string]))));
    const topicoAtual = $derived(plano.topicos.find((t) => t.sectionid === sectionid) ?? null);
    const grupos = $derived.by(() => {
        const mapa = new Map<number, { curso: string; topicos: Topico[] }>();
        for (const topico of plano.topicos) {
            const grupo = mapa.get(topico.courseid) ?? { curso: topico.curso, topicos: [] };
            grupo.topicos.push(topico);
            mapa.set(topico.courseid, grupo);
        }
        return [...mapa.values()];
    });
    // Agendas oferecidas no filtro, na ordem em que aparecem nos eventos.
    const agendaOpcoes = $derived([...new Set(plano.eventos.map((e) => e.agenda).filter(Boolean))]);
    const celulas = $derived(montarCalendario(mes));
    const eventosDoDia = $derived(plano.eventos
        .filter((e) => diaDoEvento(e.data) === dia && (agendas.length === 0 || agendas.includes(e.agenda)))
        .sort((a, b) => a.starttime.localeCompare(b.starttime)));
    const eventosDoTopico = $derived(eventoids
        .map((id) => eventoPorId.get(id))
        .filter((e): e is EventoProgramacao => !!e)
        .sort((a, b) => a.data - b.data || a.starttime.localeCompare(b.starttime)));
    const ementasDoTopico = $derived.by(() => {
        const ids = new Set<number>();
        for (const id of eventoids) {
            for (const ementaid of porEvento[id]?.ementaids ?? []) ids.add(ementaid);
        }
        return plano.ementas.filter((e) => ids.has(e.id));
    });
    const conteudosDoTopico = $derived.by(() => {
        const ids = new Set<number>();
        for (const id of eventoids) {
            for (const conteudoid of porEvento[id]?.conteudoids ?? []) ids.add(conteudoid);
        }
        return [...ids].map((id) => conteudoPorId.get(id)).filter((t): t is string => !!t);
    });
    const alterado = $derived.by(() => {
        if (!topicoAtual) return false;
        if (!mesmoConjunto(eventoids, topicoAtual.eventos.map((e) => e.eventoid))) return true;
        return eventoids.some((id) => {
            const gravado = topicoAtual.eventos.find((e) => e.eventoid === id);
            const atual = porEvento[id];
            if (!gravado || !atual) return !!gravado !== !!atual;
            return !mesmoConjunto(gravado.metodologiaids, atual.metodologiaids)
                || !mesmoConjunto(gravado.ementaids, atual.ementaids)
                || !mesmoConjunto(gravado.conteudoids, atual.conteudoids);
        });
    });

    function mesmoConjunto(a: number[], b: number[]): boolean {
        if (a.length !== b.length) return false;
        const conjunto = new Set(b.map(Number));
        return a.every((id) => conjunto.has(Number(id)));
    }

    /** Carrega o rascunho do tópico escolhido (sem gravar nada). */
    function carregarTopico(novo: number): void {
        sectionid = novo;
        const topico = plano.topicos.find((t) => t.sectionid === novo);
        const eventos = topico?.eventos ?? [];
        eventoids = eventos.map((e) => e.eventoid);
        porEvento = Object.fromEntries(eventos.map((e) => [e.eventoid, { ...e }]));
    }

    // Primeira carga e depois de cada gravação: mantém o tópico escolhido e volta
    // ao primeiro com eventos quando ele não existe mais.
    $effect(() => {
        if (versao >= 0) {
            untrack(() => {
                const existe = plano.topicos.some((t) => t.sectionid === sectionid);
                const alvo = existe
                    ? sectionid
                    : (plano.topicos.find((t) => t.eventos.length > 0) ?? plano.topicos[0])?.sectionid ?? 0;
                carregarTopico(alvo);
                if (dia === 0) {
                    const primeiro = plano.eventos[0];
                    if (primeiro) {
                        dia = diaDoEvento(primeiro.data);
                        mes = inicioDoMes(new Date(primeiro.data * 1000));
                    }
                }
            });
        }
    });

    /** Conteúdos das ementas escolhidas no evento (o rótulo leva as competências). */
    function opcoesConteudos(ementaids: number[]): { id: number; nome: string }[] {
        const vistos = new Set<number>();
        const saida: { id: number; nome: string }[] = [];
        for (const ementa of plano.ementas.filter((e) => ementaids.includes(e.id))) {
            for (const conteudo of ementa.conteudos) {
                if (vistos.has(conteudo.id)) continue;
                vistos.add(conteudo.id);
                const comp = conteudo.competencias.map((c) => c.sigla || c.titulo).join(', ');
                saida.push({ id: conteudo.id, nome: comp ? `${conteudo.titulo} — ${comp}` : conteudo.titulo });
            }
        }
        return saida;
    }

    /** Ao tirar uma ementa do evento, os conteúdos dela saem também. */
    function aoTrocarEmentas(id: number): void {
        const permitidos = new Set(opcoesConteudos(porEvento[id].ementaids).map((c) => c.id));
        porEvento[id].conteudoids = porEvento[id].conteudoids.filter((c) => permitidos.has(c));
    }

    function alternarEvento(id: number): void {
        if (eventoids.includes(id)) {
            eventoids = eventoids.filter((x) => x !== id);
            return;
        }
        eventoids = [...eventoids, id];
        if (!porEvento[id]) {
            porEvento[id] = { eventoid: id, metodologiaids: [], ementaids: [], conteudoids: [] };
        }
    }

    function alternarAgenda(agenda: string): void {
        agendas = agendas.includes(agenda) ? agendas.filter((a) => a !== agenda) : [...agendas, agenda];
    }

    function contagemDoDia(ts: number): number {
        return plano.eventos.filter((e) => diaDoEvento(e.data) === ts
            && (agendas.length === 0 || agendas.includes(e.agenda))).length;
    }

    async function salvar(): Promise<void> {
        if (!topicoAtual) return;
        confirmando = false;
        salvando = true;
        const r = await operationApi<{ eventos: number }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_topico_salvar', {
            cursoid, unidadeid, sectionid,
            eventos: eventoids.map((id) => porEvento[id]
                ?? { eventoid: id, metodologiaids: [], ementaids: [], conteudoids: [] }),
        });
        salvando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        await aoSalvo(`Tópico "${topicoAtual.nome}" salvo com ${r.eventos} evento(s).`);
    }
</script>

{#if plano.topicos.length === 0}
    <p class="sys-vazio">A unidade didática não tem tópicos de curso do Moodle.</p>
{:else}
    <div class="gs-pl-ed-filtros">
        <span class="gs-pl-ed-titulo" id="gs-pl-ed-agendas">Agendas</span>
        <div class="gs-pl-ed-chips" role="group" aria-labelledby="gs-pl-ed-agendas">
            <button type="button" class="gs-pl-ed-chip" aria-pressed={agendas.length === 0}
                onclick={() => (agendas = [])}>Todas</button>
            {#each agendaOpcoes as agenda (agenda)}
                <button type="button" class="gs-pl-ed-chip" aria-pressed={agendas.includes(agenda)}
                    onclick={() => alternarAgenda(agenda)}>{agenda}</button>
            {/each}
        </div>
    </div>

    <div class="gs-pl-ed">
        <!-- Tópicos do curso do Moodle -->
        <aside class="gs-pl-ed-coluna gs-pl-ed-topicos" aria-label="Tópicos do curso">
            <h5 class="gs-pl-ed-titulo">Tópicos</h5>
            {#each grupos as grupo (grupo.curso)}
                <p class="gs-pl-ed-curso">{grupo.curso}</p>
                <ul class="gs-pl-ed-lista-topicos">
                    {#each grupo.topicos as topico (topico.sectionid)}
                        {@const total = topico.sectionid === sectionid ? eventoids.length : topico.eventos.length}
                        <li>
                            <button type="button" class="gs-pl-ed-topico"
                                class:gs-pl-ed-topico-ativo={topico.sectionid === sectionid}
                                aria-pressed={topico.sectionid === sectionid}
                                onclick={() => carregarTopico(topico.sectionid)}>
                                <span class="gs-pl-ed-topico-num">{topico.numero}</span>
                                <span class="gs-pl-ed-topico-nome">{topico.nome}</span>
                                {#if total}<Selo tom="info" tamanho="sm">{total}</Selo>{/if}
                            </button>
                        </li>
                    {/each}
                </ul>
            {/each}
        </aside>

        <!-- Calendário, eventos do tópico e currículo do tópico -->
        <div class="gs-pl-ed-coluna gs-pl-ed-centro">
            <CalendarioMes titulo="Calendário da unidade" rotulo={mesAno(mes)} {celulas}
                aoAnterior={() => (mes = mesAnterior(mes))} aoSeguinte={() => (mes = mesSeguinte(mes))}
                aoDia={(novo) => (dia = novo)} rotuloDia={(celula) => dataCurta(celula.data)}
                selecionado={(ts) => ts === dia} contagem={contagemDoDia} />
            <p class="gs-pl-ed-legenda">
                <span class="gs-pl-ed-legenda-marca" aria-hidden="true"></span>
                Dia com eventos da unidade didática
            </p>

            <h5 class="gs-pl-ed-titulo">Eventos do tópico ({eventosDoTopico.length})</h5>
            {#if eventosDoTopico.length === 0}
                <p class="sys-muted">Nenhum evento marcado: escolha os eventos do dia à direita.</p>
            {:else}
                <ul class="gs-pl-ed-lista-eventos">
                    {#each eventosDoTopico as evento (evento.id)}
                        <li class="gs-pl-ed-mini">
                            <div class="gs-pl-ed-mini-texto">
                                <strong>{dataCurta(evento.data)} · {evento.starttime}–{evento.endtime} · {evento.nome}</strong>
                                <span class="sys-muted">{evento.agenda || SEM_DATA}</span>
                                {#if porEvento[evento.id]?.metodologiaids.length}
                                    <span class="gs-pl-ed-mini-metodos">
                                        {porEvento[evento.id].metodologiaids.map((id) => metodologiaPorId.get(id)).filter(Boolean).join(', ')}
                                    </span>
                                {/if}
                            </div>
                            <button type="button" class="gs-pl-ed-remover"
                                aria-label={`Remover o evento ${evento.nome} de ${dataCurta(evento.data)}`}
                                onclick={() => alternarEvento(evento.id)}>×</button>
                        </li>
                    {/each}
                </ul>
            {/if}

            <h5 class="gs-pl-ed-titulo">Currículo do tópico</h5>
            <details class="gs-pl-ed-detalhe" open>
                <summary>Ementas ({ementasDoTopico.length})</summary>
                {#if ementasDoTopico.length === 0}
                    <p class="sys-muted">Nenhuma ementa escolhida nos eventos do tópico.</p>
                {:else}
                    <ul class="gs-pl-ed-lista-simples">
                        {#each ementasDoTopico as ementa (ementa.id)}<li>{ementa.titulo}</li>{/each}
                    </ul>
                {/if}
            </details>
            <details class="gs-pl-ed-detalhe" open>
                <summary>Conteúdos curriculares ({conteudosDoTopico.length})</summary>
                {#if conteudosDoTopico.length === 0}
                    <p class="sys-muted">Nenhum conteúdo curricular escolhido nos eventos do tópico.</p>
                {:else}
                    <ul class="gs-pl-ed-lista-simples">
                        {#each conteudosDoTopico as titulo (titulo)}<li>{titulo}</li>{/each}
                    </ul>
                {/if}
            </details>
        </div>

        <!-- Eventos do dia escolhido -->
        <div class="gs-pl-ed-coluna gs-pl-ed-dia">
            <h5 class="gs-pl-ed-dia-titulo" aria-live="polite">{dia ? dataPorExtenso(dia) : 'Escolha um dia no calendário'}</h5>
            {#if !dia}
                <p class="sys-muted">Escolha um dia no calendário para ver e marcar os eventos.</p>
            {:else if eventosDoDia.length === 0}
                <p class="sys-vazio">
                    Nenhum evento da unidade didática neste dia{agendas.length ? ' nas agendas escolhidas' : ''}.
                </p>
            {:else}
                {#each eventosDoDia as evento (evento.id)}
                    {@const marcado = eventoids.includes(evento.id)}
                    <article class="gs-pl-ed-evento" class:gs-pl-ed-evento-marcado={marcado}>
                        <label class="gs-pl-ed-evento-cabecalho">
                            <input type="checkbox" checked={marcado} onchange={() => alternarEvento(evento.id)} />
                            <span class="gs-pl-ed-evento-hora">{evento.starttime}–{evento.endtime}</span>
                            <span class="gs-pl-ed-evento-texto">
                                <strong>{evento.nome}</strong>
                                <span class="sys-muted">{evento.agenda || SEM_DATA}</span>
                                {#if plano.unidade.sigla}
                                    <span class="gs-pl-ed-evento-unidade">
                                        <Selo tom="aviso" tamanho="sm">{plano.unidade.sigla}</Selo>
                                    </span>
                                {/if}
                            </span>
                        </label>
                        {#if marcado && porEvento[evento.id]}
                            <div class="gs-pl-ed-grupos">
                                <div class="gs-pl-ed-grupo">
                                    <MultiSelect rotulo={`Metodologias didáticas (${porEvento[evento.id].metodologiaids.length})`}
                                        opcoes={plano.metodologias.map((m) => ({ id: m.id, nome: comSigla(m.titulo, m.sigla) }))}
                                        bind:selecionados={porEvento[evento.id].metodologiaids}
                                        textoVazio="Nenhuma metodologia cadastrada." />
                                </div>
                                <div class="gs-pl-ed-grupo">
                                    <MultiSelect rotulo={`Ementas (${porEvento[evento.id].ementaids.length})`}
                                        opcoes={plano.ementas.map((e) => ({ id: e.id, nome: e.titulo }))}
                                        bind:selecionados={() => porEvento[evento.id].ementaids,
                                            (v) => { porEvento[evento.id].ementaids = v; aoTrocarEmentas(evento.id); }}
                                        textoVazio="A unidade didática não tem ementas." />
                                </div>
                                <div class="gs-pl-ed-grupo">
                                    <MultiSelect rotulo={`Conteúdos curriculares (${porEvento[evento.id].conteudoids.length})`}
                                        opcoes={opcoesConteudos(porEvento[evento.id].ementaids)}
                                        bind:selecionados={porEvento[evento.id].conteudoids}
                                        desabilitado={porEvento[evento.id].ementaids.length === 0}
                                        textoVazio="Escolha antes uma ementa do evento." />
                                </div>
                            </div>
                        {/if}
                    </article>
                {/each}
            {/if}
        </div>
    </div>

    <div class="gs-pl-ed-acoes">
        <p class="sys-muted">{eventoids.length} evento(s) no tópico · {alterado ? 'alterações não salvas' : 'sem alterações'}</p>
        <div class="gs-pl-ed-botoes">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={!alterado || salvando}
                onclick={() => carregarTopico(sectionid)}>Desfazer</button>
            <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                disabled={!alterado || salvando} aria-busy={salvando}
                onclick={() => (confirmando = true)}>Salvar tópico</button>
        </div>
    </div>
{/if}

<DialogoConfirmacao aberto={confirmando} titulo="Salvar tópico do plano"
    mensagem={`Gravar os ${eventoids.length} evento(s) do tópico "${topicoAtual?.nome ?? ''}" com as metodologias, ementas e conteúdos escolhidos? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmando = false)} />

<style>
    .gs-pl-ed-filtros {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        padding: 0.1rem 0 0.6rem;
    }
    .gs-pl-ed-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
    }
    .gs-pl-ed-chip {
        padding: 0.2rem 0.65rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        color: var(--sys-texto);
        font-size: 0.8rem;
        cursor: pointer;
    }
    .gs-pl-ed-chip:hover {
        border-color: var(--color-primary-700);
    }
    .gs-pl-ed-chip[aria-pressed='true'] {
        border-color: var(--color-primary-700);
        background: var(--color-primary-700);
        color: var(--color-primary-content);
    }
    .gs-pl-ed {
        display: grid;
        grid-template-columns: minmax(0, 12rem) minmax(0, 1fr) minmax(0, 1.1fr);
        gap: 0.9rem;
        align-items: start;
        min-width: 0;
    }
    .gs-pl-ed-coluna {
        display: grid;
        gap: 0.5rem;
        align-content: start;
        min-width: 0;
    }
    .gs-pl-ed-titulo {
        margin: 0;
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-pl-ed-curso {
        margin: 0.25rem 0 0;
        font-size: 0.78rem;
        font-weight: 600;
        color: var(--color-primary-700);
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-lista-topicos {
        display: grid;
        gap: 0.15rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-pl-ed-topico {
        display: flex;
        align-items: center;
        gap: 0.45rem;
        width: 100%;
        padding: 0.35rem 0.45rem;
        border: 1px solid transparent;
        border-radius: var(--sys-raio);
        background: transparent;
        color: var(--sys-texto);
        font: inherit;
        font-size: 0.88rem;
        text-align: left;
        cursor: pointer;
    }
    .gs-pl-ed-topico:hover {
        background: var(--sys-fundo-subtil);
    }
    .gs-pl-ed-topico-ativo {
        border-color: var(--color-primary-700);
        background: var(--sys-fundo-subtil);
    }
    .gs-pl-ed-topico-num {
        min-width: 1.35rem;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-pl-ed-topico-nome {
        flex: 1 1 auto;
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-legenda {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        margin: 0;
        font-size: 0.78rem;
        color: var(--sys-muted);
    }
    .gs-pl-ed-legenda-marca {
        display: inline-block;
        width: 0.7rem;
        height: 0.7rem;
        background: var(--color-success);
    }
    .gs-pl-ed-lista-eventos {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-pl-ed-mini {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.4rem;
        padding: 0.4rem 0.5rem;
        border: 1px solid var(--color-base-300);
        border-inline-start: 3px solid var(--color-primary-700);
        background: var(--sys-superficie);
    }
    .gs-pl-ed-mini-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
        font-size: 0.8rem;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-mini-metodos {
        font-size: 0.78rem;
        color: var(--sys-brand);
    }
    .gs-pl-ed-remover {
        flex: 0 0 auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 1.5rem;
        height: 1.5rem;
        padding: 0;
        border: 0;
        background: transparent;
        color: var(--sys-muted);
        font-size: 1rem;
        line-height: 1;
        cursor: pointer;
    }
    .gs-pl-ed-remover:hover {
        background: var(--color-base-200);
        color: var(--color-error);
    }
    .gs-pl-ed-detalhe {
        border: 1px solid var(--color-base-300);
        padding: 0.35rem 0.6rem;
        background: var(--sys-superficie);
    }
    .gs-pl-ed-detalhe summary {
        cursor: pointer;
        font-size: 0.82rem;
        font-weight: 600;
    }
    .gs-pl-ed-lista-simples {
        display: grid;
        gap: 0.25rem;
        margin: 0.4rem 0 0;
        padding: 0 0 0 1rem;
        font-size: 0.82rem;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-dia-titulo {
        margin: 0;
        padding-bottom: 0.35rem;
        border-bottom: 1px solid var(--color-base-300);
        font-size: 0.95rem;
        font-weight: 700;
    }
    .gs-pl-ed-evento {
        display: grid;
        gap: 0.45rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-superficie);
    }
    .gs-pl-ed-evento-marcado {
        border-inline-start: 3px solid var(--color-primary-700);
    }
    .gs-pl-ed-evento-cabecalho {
        display: flex;
        align-items: flex-start;
        gap: 0.55rem;
        padding: 0.5rem 0.6rem;
        cursor: pointer;
    }
    .gs-pl-ed-evento-cabecalho input {
        margin-top: 0.2rem;
        flex: 0 0 auto;
    }
    .gs-pl-ed-evento-hora {
        flex: 0 0 auto;
        font-size: 0.85rem;
        font-variant-numeric: tabular-nums;
        font-weight: 600;
        white-space: nowrap;
    }
    .gs-pl-ed-evento-texto {
        display: grid;
        gap: 0.1rem;
        min-width: 0;
        font-size: 0.85rem;
        overflow-wrap: anywhere;
    }
    .gs-pl-ed-evento-unidade {
        justify-self: start;
    }
    .gs-pl-ed-grupos {
        display: grid;
        gap: 0.45rem;
        padding: 0 0.6rem 0.6rem;
    }
    .gs-pl-ed-grupo {
        display: grid;
        gap: 0.3rem;
        padding: 0.45rem 0.55rem;
        border: 1px solid var(--color-base-300);
        background: var(--sys-fundo-subtil);
    }
    /* O rótulo do seletor múltiplo é o título do grupo (caixa alta). */
    .gs-pl-ed-grupo :global(.sys-label) {
        font-size: 0.72rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-pl-ed-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        padding-top: 0.75rem;
        border-top: 1px solid var(--color-base-300);
    }
    .gs-pl-ed-acoes p {
        margin: 0;
        font-size: 0.8rem;
    }
    .gs-pl-ed-botoes {
        display: flex;
        gap: 0.5rem;
    }
    /* Telas estreitas: as três colunas empilham na ordem tópicos → calendário → dia. */
    @media (max-width: 860px) {
        .gs-pl-ed {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
