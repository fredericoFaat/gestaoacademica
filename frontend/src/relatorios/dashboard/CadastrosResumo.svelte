<script lang="ts">
    /**
     * Cadastros da Gestão no Dashboard.
     *
     * O painel executivo resume o que já existe: este card mostra quantos
     * registros há em cada cadastro da Gestão, agrupados por área. São dados de
     * configuração (estado atual), por isso não seguem o seletor de período.
     */
    import type { CadastrosResumo } from './types';

    let { cadastros }: { cadastros: CadastrosResumo } = $props();

    function idGrupo(chave: string): string {
        return `dash-cadastros-${chave}`;
    }
</script>

<section class="sys-cartao" aria-labelledby="dash-cadastros-titulo">
    <div class="sys-cartao-corpo">
        <div class="sys-faixa-escura dash-painel-cabecalho">
            <h3 id="dash-cadastros-titulo" class="dash-secao-titulo">Cadastros da gestão</h3>
            <span class="dash-cadastros-total">{cadastros.total} no total</span>
        </div>
        <div class="dash-cadastros-grupos">
            {#each cadastros.grupos as grupo (grupo.chave)}
                <section class="dash-cadastros-grupo" aria-labelledby={idGrupo(grupo.chave)}>
                    <h4 id={idGrupo(grupo.chave)}>{grupo.rotulo}</h4>
                    <ul>
                        {#each grupo.itens as item (item.chave)}
                            <li>
                                <span>{item.rotulo}</span>
                                <strong>{item.total}</strong>
                            </li>
                        {/each}
                    </ul>
                </section>
            {/each}
        </div>
        <p class="sys-muted dash-cadastros-nota">
            Total atual dos cadastros da Gestão; não segue o período selecionado.
        </p>
    </div>
</section>

<style>
    /* Mesmo cabeçalho dos demais cards do painel: faixa com 5px de padding e
       título com 5px de recuo (§12 — o hash de escopo é gerado por componente). */
    .dash-painel-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        margin-bottom: 0;
        padding: 5px;
    }

    .dash-secao-titulo {
        margin: 0;
        margin-left: 5px;
        font-size: 0.95rem;
        font-weight: 650;
        color: inherit;
    }

    .dash-cadastros-total {
        font-size: 0.78rem;
        font-variant-numeric: tabular-nums;
        opacity: 0.9;
    }

    .dash-cadastros-grupos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr));
        gap: 1rem;
        margin-top: 1rem;
    }

    .dash-cadastros-grupo h4 {
        margin: 0 0 0.4rem;
        font-size: 0.72rem;
        font-weight: 650;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .dash-cadastros-grupo ul {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.2rem;
    }

    .dash-cadastros-grupo li {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.15rem 0;
        font-size: 0.85rem;
        border-bottom: 1px solid var(--color-base-200);
    }

    .dash-cadastros-grupo strong {
        font-variant-numeric: tabular-nums;
        color: var(--sys-brand);
    }

    .dash-cadastros-nota {
        margin: 0.75rem 0 0;
        font-size: 0.75rem;
    }
</style>
