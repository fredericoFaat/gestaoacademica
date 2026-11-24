<script lang="ts">
    /**
     * Casca dos cadastros simples no padrão do plano de aprendizagem (gs-pa-*,
     * `gestao/app.css`): mestre-detalhe com o cadastro à esquerda e as relações
     * à direita. Usada por quadro/especialidade/certificação, competência/perfil/
     * função cognitiva e modalidade de competência — a tela só passa os campos
     * (snippets) e os números; o desenho é um só, para os cadastros não
     * divergirem entre si nem do plano.
     *
     * - Esquerda: cartão do cadastro (tile, título, barra de preenchimento e os
     *   campos de `dados`) e, quando há `relacao`, a lista do que foi escolhido,
     *   cada item com Remover.
     * - Direita: trilha, cabeçalho com os selos, o quadro do `seletor` (o
     *   MultiSelect da relação), o quadro **Usado por** (quem cita o registro) e
     *   os indicadores.
     */
    import type { Snippet } from 'svelte';
    import { CheckCircleOutline, ChevronRightOutline, HomeOutline, LinkOutline, ListOutline } from 'flowbite-svelte-icons';
    import { SEM_DATA } from '../lib/datas';
    import type { Opcao } from '../lib/types';
    import Selo from '../lib/ui/Selo.svelte';

    type Tom = 'neutro' | 'info' | 'sucesso' | 'aviso' | 'erro';
    type Relacao = {
        titulo: string;
        itens: Opcao[];
        vazio: string;
        /** Sem ele a relação é só leitura (ex.: o que a unidade herda das ocupações). */
        aoRemover?: (id: number) => void;
        /** Relação opcional: o cartão só aparece com itens (evita a coluna cheia de vazios). */
        ocultarVazia?: boolean;
    };

    let {
        idTitulo,
        titulo,
        raiz,
        icone,
        selos = [],
        nota = '',
        preenchidos,
        campos,
        dados,
        relacao = null,
        relacoes = [],
        seletor,
        tituloSeletor = '',
        quadros = [],
        usadoPor = null,
        indicadores = [],
        topo,
        largo,
        rotuloPreenchimento = 'Preenchimento',
        ocultarRotuloPreenchimento = false,
        acoes,
        aoEnviar,
    }: {
        /** Id do h3 do cartão do cadastro (rótulo do formulário). */
        idTitulo: string;
        titulo: string;
        /** Primeiro item da trilha (o tipo do cadastro). */
        raiz: string;
        icone: Snippet;
        selos?: { texto: string; tom: Tom }[];
        /** Texto curto sob os selos (a descrição digitada, por exemplo). */
        nota?: string;
        /** Campos preenchidos e total: alimentam a barra "Preenchimento". */
        preenchidos: number;
        campos: number;
        dados: Snippet;
        relacao?: Relacao | null;
        /** Mais de uma relação (ocupação, contexto): uma lista por cartão à esquerda. */
        relacoes?: Relacao[];
        seletor?: Snippet;
        tituloSeletor?: string;
        /** Quadros a mais na direita, depois do seletor (cada bloco grande no seu). */
        quadros?: { titulo: string; conteudo: Snippet }[];
        usadoPor?: { titulo: string; itens: string[]; vazio: string } | null;
        indicadores?: { rotulo: string; texto: string; percentual?: number | null }[];
        /** Erro e aviso de edição, acima da grade. */
        topo?: Snippet;
        /** Bloco na largura toda, abaixo da grade (tabela larga, como a matriz do livro de notas). */
        largo?: Snippet;
        /** Rótulo da barra do cartão da esquerda (padrão "Preenchimento"). */
        rotuloPreenchimento?: string;
        /** Esconde o rótulo da barra na tela (continua como nome acessível dela). */
        ocultarRotuloPreenchimento?: boolean;
        acoes: Snippet;
        aoEnviar: (evento: SubmitEvent) => void;
    } = $props();

    const listaRelacoes = $derived<Relacao[]>(
        (relacoes.length > 0 ? relacoes : relacao ? [relacao] : [])
            .filter((item) => !item.ocultarVazia || item.itens.length > 0),
    );
    const percentual = $derived(campos > 0 ? Math.round((preenchidos * 100) / campos) : null);

    function textoPercentual(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${valor}%`;
    }
</script>

{#snippet barra(valor: number | null, rotulo: string)}
    <span class="gs-pa-trilho" role="progressbar" aria-label={rotulo}
        aria-valuemin="0" aria-valuemax="100" aria-valuenow={valor ?? undefined}
        aria-valuetext={textoPercentual(valor)}>
        <span class="gs-pa-barra" style:width={`${valor ?? 0}%`}></span>
    </span>
{/snippet}

<form class="gs-pa" aria-labelledby={idTitulo} onsubmit={aoEnviar}>
    {@render topo?.()}

    <div class="gs-pa-grade">
        <div class="gs-pa-coluna">
            <section class="gs-pa-cartao gs-pa-curso" aria-labelledby={idTitulo}>
                <span class="gs-pa-tile gs-pa-tile-grande" aria-hidden="true">{@render icone()}</span>
                <div class="gs-pa-curso-corpo">
                    <h3 id={idTitulo}>{titulo}</h3>
                    <div class="gs-pa-linha-progresso">
                        <span class:sr-only={ocultarRotuloPreenchimento}>{rotuloPreenchimento}</span>
                        <strong>{textoPercentual(percentual)}</strong>
                    </div>
                    {@render barra(percentual, rotuloPreenchimento)}
                    <span class="sys-muted gs-pa-nota">{preenchidos} de {campos} campos preenchidos</span>
                </div>
                <div class="gs-cp-dados">
                    {@render dados()}
                </div>
            </section>

            {#each listaRelacoes as item, indiceRelacao (item.titulo)}
                <section class="gs-pa-cartao" aria-labelledby={`${idTitulo}-relacao-${indiceRelacao}`}>
                    <h3 class="gs-pa-cartao-titulo" id={`${idTitulo}-relacao-${indiceRelacao}`}>
                        <LinkOutline /> {item.titulo} ({item.itens.length})
                    </h3>
                    {#if item.itens.length === 0}
                        {#if item.vazio}<p class="sys-muted">{item.vazio}</p>{/if}
                    {:else}
                        <ul class="gs-pa-unidades" aria-label={item.titulo}>
                            {#each item.itens as opcao (opcao.id)}
                                <li class="gs-pa-unidade gs-cp-item">
                                    <span class="gs-pa-marca gs-pa-marca-ok" aria-hidden="true"><CheckCircleOutline /></span>
                                    <span class="gs-pa-unidade-nome"><strong>{opcao.nome}</strong></span>
                                    {#if item.aoRemover}
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                            onclick={() => item.aoRemover?.(opcao.id)}>
                                            Remover<span class="sr-only"> {opcao.nome}</span>
                                        </button>
                                    {/if}
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/each}
        </div>

        <div class="gs-pa-coluna gs-pa-detalhe">
            <nav class="gs-pa-trilha" aria-label="Você está em">
                <span class="gs-pa-trilha-raiz"><HomeOutline /> {raiz}</span>
                <span aria-hidden="true"><ChevronRightOutline /></span>
                <span aria-current="page">{listaRelacoes.length > 0 || usadoPor ? 'Relações' : 'Resumo'}</span>
            </nav>

            <section class="gs-pa-cartao" aria-labelledby={`${idTitulo}-resumo`}>
                <div class="gs-pa-cabecalho gs-cp-cabecalho">
                    <span class="gs-pa-tile" aria-hidden="true">{@render icone()}</span>
                    <div class="gs-pa-cabecalho-texto">
                        <h3 id={`${idTitulo}-resumo`}>{titulo}</h3>
                        {#if selos.length > 0}
                            <span class="gs-pa-selos">
                                {#each selos as selo, indice (indice)}
                                    <Selo tom={selo.tom}>{selo.texto}</Selo>
                                {/each}
                            </span>
                        {/if}
                        {#if nota}<span class="sys-muted gs-pa-nota gs-cp-nota">{nota}</span>{/if}
                    </div>
                </div>
            </section>

            {#if seletor}
                <section class="gs-pa-cartao gs-pa-quadro gs-cp-quadro">
                    <div class="gs-pa-quadro-cabecalho">
                        <h5><LinkOutline /> {tituloSeletor}</h5>
                    </div>
                    <div class="gs-cp-quadro-corpo">{@render seletor()}</div>
                </section>
            {/if}

            {#each quadros as quadro (quadro.titulo)}
                <section class="gs-pa-cartao gs-pa-quadro gs-cp-quadro">
                    <div class="gs-pa-quadro-cabecalho">
                        <h5><LinkOutline /> {quadro.titulo}</h5>
                    </div>
                    <div class="gs-cp-quadro-corpo">{@render quadro.conteudo()}</div>
                </section>
            {/each}

            {#if usadoPor}
                <section class="gs-pa-cartao gs-pa-quadro gs-cp-quadro">
                    <div class="gs-pa-quadro-cabecalho">
                        <h5><ListOutline /> {usadoPor.titulo}</h5>
                        <span class="sys-muted">{usadoPor.itens.length}</span>
                    </div>
                    {#if usadoPor.itens.length === 0}
                        {#if usadoPor.vazio}<p class="sys-muted">{usadoPor.vazio}</p>{/if}
                    {:else}
                        <ul class="gs-pa-linhas" aria-label={usadoPor.titulo}>
                            {#each usadoPor.itens as item, indice (indice)}
                                <li><span class="gs-pa-linha-texto"><span>{item}</span></span></li>
                            {/each}
                        </ul>
                    {/if}
                </section>
            {/if}

            {#if indicadores.length > 0}
                <div class="gs-pa-indicadores">
                    {#each indicadores as item (item.rotulo)}
                        <div class="gs-pa-cartao gs-pa-indicador">
                            <span class="gs-pa-indicador-texto"><strong>{item.rotulo}</strong> {item.texto}</span>
                            {#if item.percentual !== undefined}
                                <span class="gs-pa-anel" role="img" aria-label={`${item.rotulo}: ${textoPercentual(item.percentual)}`}
                                    style:--gs-pa-valor={`${item.percentual ?? 0}`}>
                                    <span aria-hidden="true">{textoPercentual(item.percentual)}</span>
                                </span>
                            {/if}
                        </div>
                    {/each}
                </div>
            {/if}
        </div>
    </div>

    {#if largo}
        <section class="gs-pa-cartao gs-cp-largo">{@render largo()}</section>
    {/if}

    <div class="gs-acesso-acoes">
        {@render acoes()}
    </div>
</form>

<style>
    /* Só o que é da casca; o padrão gs-pa-* vem de gestao/app.css. */
    .gs-cp-dados {
        grid-column: 1 / -1;
        display: grid;
        gap: 0.4rem;
    }
    .gs-cp-item {
        grid-template-columns: auto minmax(0, 1fr) auto;
        cursor: default;
    }
    .gs-cp-cabecalho {
        grid-template-columns: auto minmax(0, 1fr);
    }
    .gs-cp-nota {
        white-space: pre-line;
    }
    .gs-cp-quadro {
        padding: 0;
        gap: 0;
    }
    .gs-cp-quadro > p {
        padding: 0.6rem 0.8rem;
    }
    .gs-cp-quadro-corpo {
        padding: 0.8rem;
        display: grid;
        gap: 0.5rem;
    }
    /* Bloco largo: a tabela rola dentro dele, sem alargar a página. */
    .gs-cp-largo {
        min-width: 0;
        overflow: hidden;
    }
    /* Indicador sem anel: o texto ocupa a linha. */
    .gs-pa-indicador:not(:has(.gs-pa-anel)) {
        grid-template-columns: minmax(0, 1fr);
    }
</style>
