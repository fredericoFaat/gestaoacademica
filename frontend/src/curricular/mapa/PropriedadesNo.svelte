<script lang="ts">
    import Selo from '../../lib/ui/Selo.svelte';
    // Painel de propriedades do mapa: edita o nó selecionado e é o caminho de
    // teclado para criar/remover vínculos (alternativa ao arraste da alça).
    import {
        PREFIXO_CODIGO,
        ROTULO_ENTIDADE,
        SIGLA_ENTIDADE,
        TIPOS_UNIDADE,
        type ArestaMapa,
        type EntidadeNo,
        type NoMapa,
    } from './tipos';
    import Alerta from '../../lib/ui/Alerta.svelte';

    let {
        no,
        nos,
        arestas,
        aoCampo,
        aoTipo,
        aoLigar,
        aoDesligar,
        aoExcluir,
        aoFocar,
        aoFechar,
    }: {
        no: NoMapa | null;
        nos: NoMapa[];
        arestas: ArestaMapa[];
        aoCampo: (chave: string, campo: 'nome' | 'descricao' | 'codigo', valor: string) => void;
        aoTipo: (chave: string, valor: string) => void;
        aoLigar: (de: string, para: string) => void;
        aoDesligar: (aresta: ArestaMapa) => void;
        aoExcluir: (chave: string) => void;
        aoFocar: (chave: string) => void;
        aoFechar: () => void;
    } = $props();

    let escolhidos = $state<Record<string, string>>({});

    function porChave(chave: string): NoMapa | undefined {
        return nos.find((item) => item.chave === chave);
    }

    // Contexto ocupacional e tipo de unidade vêm de fora do mapa: aqui são somente leitura.
    let editavel = $derived(no !== null && no.entidade !== 'contexto' && no.entidade !== 'tipo_uc');

    let vinculos = $derived.by(() => {
        const atual = no;
        if (!atual) return [];
        return arestas
            .filter((aresta) => aresta.de === atual.chave || aresta.para === atual.chave)
            .map((aresta) => {
                const entrada = aresta.para === atual.chave;
                const outro = entrada ? aresta.de : aresta.para;
                const destino = porChave(outro);
                return {
                    aresta,
                    entrada,
                    outro,
                    entidade: destino?.entidade ?? atual.entidade,
                    nome: destino?.nome || 'Sem nome',
                    codigo: destino?.codigo || 'rascunho',
                };
            });
    });

    /** Entidades que este nó pode receber como vínculo pelo painel. */
    let gruposAlvo = $derived.by(() => {
        const atual = no;
        if (!atual) return [] as { entidade: EntidadeNo; itens: NoMapa[] }[];
        // O tipo da unidade sai do select de categoria, não de um vínculo manual.
        const entidades: EntidadeNo[] = atual.entidade === 'unidade'
            ? []
            : atual.entidade === 'ementa'
                ? ['unidade']
                : atual.entidade === 'elemento'
                    ? ['ementa', 'contexto']
                    : [];
        return entidades.map((entidade) => ({
            entidade,
            itens: nos
                .filter((item) => item.entidade === entidade
                    && item.chave !== atual.chave
                    && !arestas.some((aresta) => (aresta.de === atual.chave && aresta.para === item.chave)
                        || (aresta.de === item.chave && aresta.para === atual.chave)))
                .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
        })).filter((grupo) => grupo.itens.length > 0);
    });

    function adicionar(entidade: EntidadeNo): void {
        const atual = no;
        const escolhido = escolhidos[entidade];
        if (!atual || !escolhido) return;
        aoLigar(atual.chave, escolhido);
        escolhidos[entidade] = '';
    }

    /** O tipo é automático: o vínculo com ele não é editado por aqui. */
    function podeRemover(entidade: EntidadeNo): boolean {
        return entidade !== 'tipo_uc' && no?.entidade !== 'tipo_uc';
    }
</script>

<aside class="gs-props" aria-label="Propriedades do nó">
    <div class="gs-props-cabecalho">
        <h3 class="gs-props-titulo">Propriedades</h3>
        {#if no}
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs" onclick={aoFechar}>
                Limpar seleção
            </button>
        {/if}
    </div>

    {#if !no}
        <p class="sys-muted gs-props-vazio">
            Selecione um nó no mapa (ou na lista) para editar nome, descrição e vínculos.
        </p>
    {:else}
        <p class="gs-props-tipo">
            <Selo tom="neutro">{ROTULO_ENTIDADE[no.entidade]}</Selo>
            <span class="sys-muted">{no.codigo || 'rascunho'}</span>
        </p>

        {#if no.entidade === 'contexto'}
            <Alerta tom="info" papel="note">
                O contexto ocupacional é cadastrado e editado no fluxo <strong>Novos setores, ocupações e
                contextos ocupacionais</strong>. Aqui ele aparece como nó, e os vínculos com conteúdos
                curriculares são editados no elemento.
            </Alerta>
        {:else if no.entidade === 'tipo_uc'}
            <Alerta tom="info" papel="note">
                O tipo de unidade didática é criado automaticamente ao salvar a unidade com uma
                das quatro categorias. Aqui o nó é somente leitura.
            </Alerta>
        {/if}

        <label class="sys-label" for="gs-prop-codigo">Título</label>
        <input id="gs-prop-codigo" class="sys-campo" type="text" maxlength="80" disabled={!editavel}
            value={no.codigo} placeholder={`${PREFIXO_CODIGO[no.entidade]}____`}
            oninput={(evento) => aoCampo(no.chave, 'codigo', evento.currentTarget.value)} />
        <p class="sys-muted gs-props-dica">
            Sugerido pelo servidor ao criar; o valor digitado é o gravado.
        </p>


        {#if no.entidade === 'unidade'}
            <label class="sys-label" for="gs-prop-tipo">Tipo de unidade didática</label>
            <select id="gs-prop-tipo" class="sys-selecao" value={no.tiponome ?? ''}
                onchange={(evento) => aoTipo(no.chave, evento.currentTarget.value)}>
                <option value="">Selecione…</option>
                {#each TIPOS_UNIDADE as tipo (tipo)}
                    <option value={tipo}>{tipo}</option>
                {/each}
            </select>
            <p class="sys-muted gs-props-dica">
                As quatro categorias são fixas: o cadastro do tipo é criado automaticamente ao salvar.
            </p>
        {/if}

        <h4 class="gs-props-secao">Vínculos</h4>
        {#if vinculos.length === 0}
            <p class="sys-muted gs-props-vazio">
                Nenhum vínculo. Arraste da alça do nó até outro nó ou use o campo abaixo.
            </p>
        {:else}
            <ul class="gs-props-vinculos">
                {#each vinculos as item (item.aresta.de + '>' + item.aresta.para)}
                    <li class="gs-props-vinculo">
                        <span class="gs-props-seta" aria-hidden="true">{item.entrada ? '←' : '→'}</span>
                        <span class="gs-props-quem">
                            <span class="sys-muted">{SIGLA_ENTIDADE[item.entidade]}</span>
                            <strong>{item.nome}</strong>
                            <span class="sys-muted">{item.codigo}</span>
                        </span>
                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                            onclick={() => aoFocar(item.outro)}>Ir</button>
                        {#if podeRemover(item.entidade)}
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                onclick={() => aoDesligar(item.aresta)}>Remover</button>
                        {/if}
                    </li>
                {/each}
            </ul>
        {/if}

        {#if gruposAlvo.length > 0}
            <h4 class="gs-props-secao">Adicionar vínculo</h4>
            {#each gruposAlvo as grupo (grupo.entidade)}
                <div class="gs-props-ajuntar">
                    <label class="sys-label" for={`gs-prop-alvo-${grupo.entidade}`}>
                        {ROTULO_ENTIDADE[grupo.entidade]}
                    </label>
                    <div class="gs-props-ajuntar-linha">
                        <select id={`gs-prop-alvo-${grupo.entidade}`} class="sys-selecao"
                            bind:value={escolhidos[grupo.entidade]}>
                            <option value="">Selecione…</option>
                            {#each grupo.itens as item (item.chave)}
                                <option value={item.chave}>
                                    {item.nome || 'Sem nome'} · {item.codigo || 'rascunho'}
                                </option>
                            {/each}
                        </select>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                            disabled={!escolhidos[grupo.entidade]}
                            onclick={() => adicionar(grupo.entidade)}>Adicionar</button>
                    </div>
                </div>
            {/each}
        {/if}

        {#if no.entidade !== 'tipo_uc'}
            <div class="gs-props-rodape">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                    onclick={() => aoExcluir(no.chave)}>
                    {no.id === 0 ? 'Descartar rascunho' : 'Excluir registro'}
                </button>
            </div>
        {/if}

        <p class="sys-muted gs-props-dica">
            As alterações ficam no mapa até usar <strong>Salvar estrutura</strong>.
        </p>
    {/if}
</aside>

<style>
    .gs-props {
        display: grid;
        gap: 0.4rem;
        align-content: start;
        min-width: 0;
        max-height: 34rem;
        overflow: auto;
        padding: 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-props-cabecalho {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.35rem;
    }
    .gs-props-titulo {
        font-size: 0.95rem;
        font-weight: 700;
        color: var(--sys-dark);
        margin: 0;
    }
    .gs-props-tipo {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        margin: 0;
        font-size: 0.72rem;
    }
    .gs-props-secao {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--sys-muted);
        margin: 0.3rem 0 0;
    }
    .gs-props-vazio,
    .gs-props-dica {
        margin: 0;
        font-size: 0.7rem;
    }
    .gs-props-vinculos {
        display: grid;
        gap: 0.25rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-props-vinculo {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.25rem;
        padding: 0.25rem 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
        font-size: 0.72rem;
    }
    .gs-props-seta {
        color: var(--sys-muted);
    }
    .gs-props-quem {
        display: grid;
        min-width: 0;
        line-height: 1.2;
    }
    .gs-props-quem strong {
        overflow-wrap: anywhere;
    }
    .gs-props-ajuntar {
        display: grid;
        gap: 0.2rem;
    }
    .gs-props-ajuntar-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
    .gs-props-ajuntar-linha select {
        flex: 1 1 8rem;
        min-width: 0;
    }
    .gs-props-rodape {
        display: flex;
        justify-content: flex-end;
        margin-top: 0.35rem;
    }
    @media (max-width: 1100px) {
        .gs-props {
            max-height: none;
        }
    }
</style>
