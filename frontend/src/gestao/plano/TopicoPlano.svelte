<script lang="ts">
    /**
     * Um tópico do curso do Moodle no Plano de aprendizagem (edição).
     *
     * O tópico escolhe um ou mais **eventos** da programação da unidade didática e,
     * para cada evento, as **metodologias didáticas**, as **ementas** da unidade e
     * os **conteúdos curriculares** dessas ementas (sem ementa não há conteúdo — a
     * mesma regra do serviço). Grava com a confirmação do §9 e só o tópico muda
     * (`plano_aprendizagem_topico_salvar`).
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { comSigla, rotuloEvento, type EmentaPlano, type EventoProgramacao, type EventoTopico, type Topico } from './tipos';

    let {
        config, cursoid, unidadeid, topico, eventos, metodologias, ementas, aoSalvo, aoErro,
    }: {
        config: ConfigApp;
        cursoid: number;
        unidadeid: number;
        topico: Topico;
        eventos: EventoProgramacao[];
        metodologias: { id: number; titulo: string; sigla: string }[];
        ementas: EmentaPlano[];
        aoSalvo: (mensagem: string) => void | Promise<void>;
        aoErro: (mensagem: string) => void;
    } = $props();

    // Rascunho do tópico: parte do que está gravado e só vai ao servidor no Salvar.
    // A cópia inicial é proposital: a tela remonta o tópico (`{#each}` com a versão)
    // depois de cada gravação, e o rascunho não segue a prop enquanto se edita.
    let eventoids = $state<number[]>(untrack(() => topico.eventos.map((e) => e.eventoid)));
    let porEvento = $state<Record<number, EventoTopico>>(
        untrack(() => Object.fromEntries(topico.eventos.map((e) => [e.eventoid, { ...e }]))),
    );
    let confirmando = $state(false);
    let salvando = $state(false);

    let porId = $derived(new Map(eventos.map((e) => [e.id, e])));
    let opcoesEventos = $derived(eventos.map((e) => ({ id: e.id, nome: rotuloEvento(e) })));
    let opcoesMetodologias = $derived(metodologias.map((m) => ({ id: m.id, nome: comSigla(m.titulo, m.sigla) })));
    let opcoesEmentas = $derived(ementas.map((e) => ({ id: e.id, nome: e.titulo })));

    // Cada evento escolhido tem a sua configuração (nasce vazia).
    $effect(() => {
        for (const id of eventoids) {
            if (!porEvento[id]) {
                porEvento[id] = { eventoid: id, metodologiaids: [], ementaids: [], conteudoids: [] };
            }
        }
    });

    /** Conteúdos das ementas escolhidas no evento (o rótulo leva as competências). */
    function opcoesConteudos(ementaids: number[]): { id: number; nome: string }[] {
        const vistos = new Set<number>();
        const saida: { id: number; nome: string }[] = [];
        for (const ementa of ementas.filter((e) => ementaids.includes(e.id))) {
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

    async function salvar(): Promise<void> {
        confirmando = false;
        salvando = true;
        const r = await operationApi<{ eventos: number }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_topico_salvar', {
            cursoid, unidadeid, sectionid: topico.sectionid,
            eventos: eventoids.map((id) => porEvento[id] ?? { eventoid: id, metodologiaids: [], ementaids: [], conteudoids: [] }),
        });
        salvando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        await aoSalvo(`Tópico "${topico.nome}" salvo com ${r.eventos} evento(s).`);
    }
</script>

<article class="gs-plano-topico" aria-labelledby={`gs-plano-topico-${topico.sectionid}`}>
    <header class="gs-plano-topico-cabecalho">
        <h4 id={`gs-plano-topico-${topico.sectionid}`}>{topico.nome}</h4>
        <Selo tom={eventoids.length ? 'info' : 'neutro'} tamanho="sm">{eventoids.length} evento(s)</Selo>
    </header>
    <MultiSelect rotulo="Eventos da unidade didática" opcoes={opcoesEventos} bind:selecionados={eventoids}
        textoVazio="Nenhum evento da programação para esta unidade didática no curso." />
    {#each eventoids as id (id)}
        {#if porEvento[id]}
            <section class="gs-plano-evento" aria-label={`Evento ${rotuloEvento(porId.get(id))}`}>
                <p class="gs-plano-evento-titulo">{rotuloEvento(porId.get(id))}</p>
                <div class="gs-plano-evento-campos">
                    <MultiSelect rotulo="Metodologias didáticas" opcoes={opcoesMetodologias}
                        bind:selecionados={porEvento[id].metodologiaids} textoVazio="Nenhuma metodologia cadastrada." />
                    <MultiSelect rotulo="Ementas" opcoes={opcoesEmentas}
                        bind:selecionados={() => porEvento[id].ementaids, (v) => { porEvento[id].ementaids = v; aoTrocarEmentas(id); }}
                        textoVazio="A unidade didática não tem ementas." />
                    <MultiSelect rotulo="Conteúdos curriculares (das ementas escolhidas)"
                        opcoes={opcoesConteudos(porEvento[id].ementaids)}
                        bind:selecionados={porEvento[id].conteudoids}
                        desabilitado={porEvento[id].ementaids.length === 0}
                        textoVazio="Escolha antes uma ementa do evento." />
                </div>
            </section>
        {/if}
    {/each}
    <div class="gs-plano-acoes">
        <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" disabled={salvando} aria-busy={salvando}
            onclick={() => (confirmando = true)}>Salvar tópico<span class="sr-only"> {topico.nome}</span></button>
    </div>
</article>

<DialogoConfirmacao aberto={confirmando} titulo="Salvar tópico do plano"
    mensagem={`Gravar os ${eventoids.length} evento(s) do tópico "${topico.nome}" com as metodologias, ementas e conteúdos escolhidos? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmando = false)} />

<style>
    .gs-plano-topico {
        display: grid;
        gap: 0.6rem;
        padding: 0.75rem;
        border: 1px solid var(--color-base-300);
        border-inline-start: 3px solid var(--color-primary-700);
        background: var(--sys-superficie);
    }
    .gs-plano-topico-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-plano-topico-cabecalho h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
    }
    .gs-plano-evento {
        display: grid;
        gap: 0.5rem;
        padding: 0.6rem 0.75rem;
        background: var(--sys-fundo-subtil);
    }
    .gs-plano-evento-titulo {
        margin: 0;
        font-size: 0.85rem;
        font-weight: 600;
    }
    .gs-plano-evento-campos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: 0.5rem;
    }
    .gs-plano-acoes {
        display: flex;
        justify-content: flex-end;
    }
</style>
