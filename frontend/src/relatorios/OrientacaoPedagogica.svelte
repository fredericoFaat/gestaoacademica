<script lang="ts">
    /**
     * Orientação pedagógica (Perfil cognitivo, fase 4).
     *
     * As funções a priorizar — abaixo da habilidade do próprio discente, com o
     * intervalo inteiro na faixa inicial, ou com dificuldade prolongada/momentânea
     * na leitura estado × traço — e, para cada uma, as metodologias indicadas no
     * cadastro da função, as que os diários mostram como favoráveis para este
     * discente e as condições a rever. As funções mais desenvolvidas aparecem como
     * pontos de apoio. Todo o cálculo é do servidor (`perfil_cognitivo::orientacao()`).
     */
    import Selo from '../lib/ui/Selo.svelte';
    import { SEM_DATA } from '../lib/datas';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import { ROTULOS_FAIXA, ROTULOS_MOTIVO, TONS_FAIXA, type FuncaoOrientacao, type Orientacao } from './mapaFuncoes';

    let { orientacao, podeGerir = false }: { orientacao: Orientacao; podeGerir?: boolean } = $props();

    function numero(valor: number | null | undefined): string {
        return valor === null || valor === undefined
            ? SEM_DATA
            : valor.toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    }

    function rotulo(f: FuncaoOrientacao): string {
        return f.sigla ? `${f.sigla} — ${f.nome}` : f.nome;
    }
</script>

<CartaoPainel titulo="Orientação pedagógica" id="gs-neuro-orientacao" texto="Funções a priorizar e pontos de apoio">
    {#if orientacao.prioridades.length === 0 && orientacao.apoios.length === 0}
        <p class="sys-vazio">
            Nenhuma função se destaca, para cima ou para baixo, com a margem de erro atual. Com mais respostas a itens
            classificados, as prioridades e os pontos de apoio aparecem aqui.
        </p>
    {:else}
        <section aria-labelledby="gs-orientacao-prioridades">
            <h4 id="gs-orientacao-prioridades" class="gs-orientacao-subtitulo">
                Funções a priorizar ({orientacao.prioridades.length})
            </h4>
            {#if orientacao.prioridades.length === 0}
                <p class="sys-muted">Nenhuma função com sinal de prioridade.</p>
            {:else}
                <ul class="gs-orientacao-lista">
                    {#each orientacao.prioridades as p (p.funcaoid)}
                        <li class="gs-orientacao-item">
                            <div class="gs-orientacao-topo">
                                <strong>{rotulo(p)}</strong>
                                <span class="sys-muted">medida {numero(p.medida)}</span>
                                {#if p.faixa}
                                    <Selo tom={TONS_FAIXA[p.faixa]} tamanho="sm">{ROTULOS_FAIXA[p.faixa]}</Selo>
                                {/if}
                            </div>
                            <p class="gs-orientacao-motivos">Por quê: {p.motivos.map((m) => ROTULOS_MOTIVO[m]).join('; ')}.</p>
                            <dl class="gs-orientacao-dl">
                                <dt>Metodologias indicadas</dt>
                                <dd>
                                    {#if p.metodologias.length}
                                        {p.metodologias.map((m) => m.title).join(', ')}
                                    {:else}
                                        <span class="sys-muted">
                                            nenhuma indicada no cadastro da função{podeGerir
                                                ? ' (Gestão › Função cognitiva)' : ''}
                                        </span>
                                    {/if}
                                </dd>
                                {#if p.favoraveis.length}
                                    <dt>Favoráveis para este discente (diários)</dt>
                                    <dd>
                                        {p.favoraveis.map((c) => `${c.rotulo} (+${numero(c.efeito)} p.p.)`).join(', ')}
                                    </dd>
                                {/if}
                                {#if p.desfavoraveis.length}
                                    <dt>Condições a rever</dt>
                                    <dd>
                                        {p.desfavoraveis.map((c) => `${c.rotulo} (${numero(c.efeito)} p.p.)`).join(', ')}
                                    </dd>
                                {/if}
                            </dl>
                        </li>
                    {/each}
                </ul>
                {#if orientacao.semindicacao > 0}
                    <p class="sys-muted gs-orientacao-nota">
                        {orientacao.semindicacao} função(ões) a priorizar sem metodologia indicada no cadastro.
                    </p>
                {/if}
            {/if}
        </section>

        {#if orientacao.apoios.length}
            <section aria-labelledby="gs-orientacao-apoios">
                <h4 id="gs-orientacao-apoios" class="gs-orientacao-subtitulo">Pontos de apoio ({orientacao.apoios.length})</h4>
                <ul class="gs-orientacao-apoios">
                    {#each orientacao.apoios as a (a.funcaoid)}
                        <li>
                            <strong>{rotulo(a)}</strong>
                            <span class="sys-muted">medida {numero(a.medida)} · {a.motivos.map((m) => ROTULOS_MOTIVO[m]).join('; ')}</span>
                        </li>
                    {/each}
                </ul>
            </section>
        {/if}
    {/if}
    <p class="sys-muted gs-orientacao-nota">
        Sugestões para o professor planejar, não prescrição nem diagnóstico. “Favoráveis” e “a rever” vêm das condições
        da aula registradas nos diários, com o mesmo teste da leitura estado × traço.
    </p>
</CartaoPainel>

<style>
    .gs-orientacao-subtitulo {
        margin: 0 0 0.5rem;
        font-size: 1rem;
        color: var(--sys-texto);
    }
    .gs-orientacao-lista {
        display: grid;
        gap: 0.6rem;
        margin: 0 0 0.75rem;
        padding: 0;
        list-style: none;
    }
    .gs-orientacao-item {
        padding: 0.6rem 0.8rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--color-warning);
        background: var(--sys-superficie);
    }
    .gs-orientacao-topo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-orientacao-motivos {
        margin: 0.3rem 0;
        font-size: 0.85rem;
    }
    .gs-orientacao-dl {
        display: grid;
        grid-template-columns: max-content minmax(0, 1fr);
        gap: 0.2rem 0.75rem;
        margin: 0;
        font-size: 0.85rem;
    }
    .gs-orientacao-dl dt {
        font-weight: 600;
    }
    .gs-orientacao-dl dd {
        margin: 0;
    }
    .gs-orientacao-apoios {
        display: grid;
        gap: 0.3rem;
        margin: 0 0 0.75rem;
        padding: 0;
        list-style: none;
        font-size: 0.9rem;
    }
    .gs-orientacao-apoios li {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-orientacao-nota {
        margin: 0.5rem 0 0;
        font-size: 0.85rem;
    }
    @media (max-width: 600px) {
        .gs-orientacao-dl {
            grid-template-columns: minmax(0, 1fr);
        }
    }
</style>
