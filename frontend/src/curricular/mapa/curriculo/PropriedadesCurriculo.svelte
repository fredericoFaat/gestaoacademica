<script lang="ts">
    import Selo from '../../../lib/ui/Selo.svelte';
    // Painel de propriedades do mapa do currículo: edita o nó selecionado e é o
    // caminho de teclado para criar/remover vínculos (alternativa ao arraste).
    // O vínculo reúne unidade didática, carga horária e cursos; módulo,
    // período e pré-requisitos são arestas, como a avaliação cobre vínculos e
    // modalidades de avaliação (AGENTS.md §16).
    import MultiSelect from '../../../lib/MultiSelect.svelte';
    import type { Opcao } from '../../../lib/types';
    import type { CursoMoodle, UnidadeCurricular } from '../../types';
    import type { ArestaMapa } from '../tipos';
    import {
        PREFIXO_CODIGO,
        ROTULO_ENTIDADE,
        SIGLA_ENTIDADE,
        arestaCanonica,
        paiUnico,
        type EntidadeCurriculoMapa,
        type NoCurriculoMapa,
    } from './tipos';

    let {
        no,
        nos,
        arestas,
        unidades,
        cursos,
        campos,
        aoCampo,
        aoUnidade,
        aoCursos,
        aoCampoCurricular,
        aoLigar,
        aoDesligar,
        aoExcluir,
        aoFocar,
        aoFechar,
    }: {
        no: NoCurriculoMapa | null;
        nos: NoCurriculoMapa[];
        arestas: ArestaMapa[];
        unidades: UnidadeCurricular[];
        cursos: CursoMoodle[];
        campos: { id: number; title: string }[];
        aoCampo: (chave: string, campo: 'nome' | 'descricao' | 'codigo' | 'cargahoraria' | 'datainicio', valor: string) => void;
        aoUnidade: (chave: string, unidadecurricularid: number) => void;
        aoCursos: (chave: string, courseids: number[]) => void;
        aoCampoCurricular: (chave: string, campoid: number) => void;
        aoLigar: (de: string, para: string) => void;
        aoDesligar: (aresta: ArestaMapa) => void;
        aoExcluir: (chave: string) => void;
        aoFocar: (chave: string) => void;
        aoFechar: () => void;
    } = $props();

    let escolhidos = $state<Record<string, string>>({});

    function porChave(chave: string): NoCurriculoMapa | undefined {
        return nos.find((item) => item.chave === chave);
    }

    /** Currículo pai do vínculo (o vínculo pertence a um único currículo). */
    function curriculoDe(chave: string): string {
        return arestas.find((aresta) => aresta.para === chave && porChave(aresta.de)?.entidade === 'curriculo')?.de
            ?? '';
    }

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

    /** Unidades já usadas por outro vínculo do mesmo currículo. */
    let unidadesUsadas = $derived.by(() => {
        const atual = no;
        if (!atual || atual.entidade !== 'vinculo') return new Set<number>();
        const curriculo = curriculoDe(atual.chave);
        const usadas = new Set<number>();
        for (const item of nos) {
            if (item.entidade === 'vinculo' && item.chave !== atual.chave
                && item.unidadecurricularid && curriculoDe(item.chave) === curriculo) {
                usadas.add(item.unidadecurricularid);
            }
        }
        return usadas;
    });

    let opcoesUnidades = $derived<Opcao[]>(
        unidades
            .filter((unidade) => !unidadesUsadas.has(unidade.id) || unidade.id === no?.unidadecurricularid)
            .map((unidade) => ({ id: unidade.id, nome: `${unidade.name} · ${unidade.title}` })),
    );
    let opcoesCursos = $derived<Opcao[]>(
        cursos.map((curso) => ({ id: curso.id, nome: `${curso.name} · ${curso.title}` })),
    );

    /** Entidades que este nó pode receber como vínculo pelo painel. */
    let gruposAlvo = $derived.by(() => {
        const atual = no;
        if (!atual) return [] as { entidade: EntidadeCurriculoMapa; itens: NoCurriculoMapa[] }[];
        let entidades: EntidadeCurriculoMapa[] = [];
        if (atual.entidade === 'vinculo') {
            entidades = ['curriculo', 'modulo', 'periodo', 'vinculo'];
        } else if (atual.entidade === 'avaliacao') {
            entidades = ['vinculo', 'avaliacao_tipo'];
        }
        const curriculo = atual.entidade === 'vinculo' ? curriculoDe(atual.chave) : '';
        return entidades.map((entidade) => ({
            entidade,
            itens: nos
                .filter((item) => item.entidade === entidade
                    && item.chave !== atual.chave
                    && !arestas.some((aresta) => (aresta.de === atual.chave && aresta.para === item.chave)
                        || (aresta.de === item.chave && aresta.para === atual.chave))
                    // Pré-requisito só entre unidades do mesmo currículo.
                    && (entidade !== 'vinculo' || curriculoDe(item.chave) === curriculo))
                .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
        })).filter((grupo) => grupo.itens.length > 0);
    });

    function adicionar(entidade: EntidadeCurriculoMapa): void {
        const atual = no;
        const escolhido = escolhidos[entidade];
        if (!atual || !escolhido) return;
        aoLigar(atual.chave, escolhido);
        escolhidos[entidade] = '';
    }

    /**
     * O pai único é obrigatório (currículo do vínculo, módulo e período):
     * troca-se pelo campo de adicionar, não se remove.
     */
    function podeRemover(entidade: EntidadeCurriculoMapa): boolean {
        if (!no) return true;
        const par = arestaCanonica(no.entidade, entidade);
        return !par || !paiUnico(par.de, par.para);
    }

    // O multiselect é bindable: a seleção local acompanha o nó e devolve a
    // mudança ao painel sem recriar o campo a cada tecla.
    let cursosSelecionados = $state<number[]>([]);
    $effect(() => {
        cursosSelecionados = [...(no?.courseids ?? [])];
    });
    $effect(() => {
        const atual = no;
        if (!atual) return;
        const antes = JSON.stringify(atual.courseids ?? []);
        const agora = JSON.stringify(cursosSelecionados);
        if (antes !== agora) aoCursos(atual.chave, [...cursosSelecionados]);
    });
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
            Selecione um nó no mapa (ou na lista) para editar a identificação e os vínculos do currículo.
        </p>
    {:else}
        <p class="gs-props-tipo">
            <Selo tom="neutro">{ROTULO_ENTIDADE[no.entidade]}</Selo>
            <span class="sys-muted">{no.codigo || 'rascunho'}</span>
        </p>

        {#if no.entidade === 'vinculo'}
            <label class="sys-label" for="gs-prop-unidade">Unidade didática</label>
            <select id="gs-prop-unidade" class="sys-selecao" value={no.unidadecurricularid ?? 0}
                onchange={(evento) => aoUnidade(no.chave, Number(evento.currentTarget.value))}>
                <option value={0}>Selecione a unidade didática…</option>
                {#each opcoesUnidades as unidade (unidade.id)}
                    <option value={unidade.id}>{unidade.nome}</option>
                {/each}
            </select>
            <p class="sys-muted gs-props-dica">
                {no.id === 0
                    ? 'Cada unidade didática entra uma vez por currículo.'
                    : 'Trocar a unidade mantém o vínculo e atualiza a identificação no mapa.'}
            </p>

            <label class="sys-label" for="gs-prop-carga">Carga horária (horas)</label>
            <input id="gs-prop-carga" class="sys-campo" type="text" inputmode="numeric" maxlength="6"
                value={no.cargahoraria ?? ''}
                oninput={(evento) => aoCampo(no.chave, 'cargahoraria', evento.currentTarget.value.replace(/\D/g, ''))} />

            <label class="sys-label" for="gs-prop-campo">Campo curricular</label>
            <select id="gs-prop-campo" class="sys-selecao" value={no.campoid ?? 0}
                onchange={(evento) => aoCampoCurricular(no.chave, Number(evento.currentTarget.value))}>
                <option value={0}>Selecione o campo curricular…</option>
                {#each campos as campo (campo.id)}
                    <option value={campo.id}>{campo.title}</option>
                {/each}
            </select>
            {#if campos.length === 0}
                <p class="sys-muted gs-props-dica">
                    Cadastre o campo curricular no atalho Campo curricular da Gestão para escolhê-lo aqui.
                </p>
            {/if}

            <MultiSelect rotulo="Cursos do Moodle" opcoes={opcoesCursos}
                bind:selecionados={cursosSelecionados}
                textoVazio="Nenhum curso do Moodle disponível." />
        {:else}
            <label class="sys-label" for="gs-prop-codigo">Título</label>
            <input id="gs-prop-codigo" class="sys-campo" type="text" maxlength="80" value={no.codigo}
                placeholder={`${PREFIXO_CODIGO[no.entidade]}____`}
                oninput={(evento) => aoCampo(no.chave, 'codigo', evento.currentTarget.value)} />
            <p class="sys-muted gs-props-dica">
                Sugerido pelo servidor ao criar; o valor digitado é o gravado.
            </p>

            {#if no.entidade === 'curriculo'}
                <label class="sys-label" for="gs-prop-data">Data de início</label>
                <input id="gs-prop-data" class="sys-campo" type="date" value={no.datainicio ?? ''}
                    oninput={(evento) => aoCampo(no.chave, 'datainicio', evento.currentTarget.value)} />
            {/if}

        {/if}

        {#if no.entidade === 'avaliacao' && (no.unidadesorfaos?.length ?? 0) > 0}
            <h4 class="gs-props-secao">Unidades fora do mapa</h4>
            <p class="sys-muted gs-props-dica">
                Esta avaliação cobre unidades que não têm vínculo no mapa. Elas continuam
                gravadas e são preservadas ao salvar.
            </p>
            <ul class="gs-props-vinculos">
                {#each no.unidadesorfaos ?? [] as unidadeid (unidadeid)}
                    <li class="gs-props-vinculo">
                        <Selo tom="neutro">UC</Selo>
                        <span class="gs-props-quem">
                            <strong>{unidades.find((item) => item.id === unidadeid)?.name ?? unidadeid}</strong>
                        </span>
                    </li>
                {/each}
            </ul>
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
            {#if no.entidade === 'vinculo'}
                <p class="sys-muted gs-props-dica">
                    Um módulo e um período por vínculo: um novo vínculo substitui o anterior. O
                    pré-requisito aponta da unidade exigida para a unidade que a exige.
                </p>
            {:else if no.entidade === 'avaliacao'}
                <p class="sys-muted gs-props-dica">
                    A avaliação cobre as unidades didáticas dos vínculos escolhidos e as modalidades de avaliação.
                </p>
            {/if}
        {/if}

        <div class="gs-props-rodape">
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                onclick={() => aoExcluir(no.chave)}>
                {no.id === 0 ? 'Descartar rascunho' : 'Excluir registro'}
            </button>
        </div>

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
