<script lang="ts">
    /**
     * Casca dos cadastros simples no padrão de UI do formato de curso Moderno
     * (course/format/modern, classes gs-md-* de `gestao/app.css`): painel de
     * cantos retos com cabeçalho azul-marinho (rótulo em caixa alta, título e
     * selos), coluna lateral cinza com o cadastro e as relações escolhidas,
     * conteúdo à direita com os seletores, o "Usado por" e os indicadores, e o
     * rodapé de ações. Casca única dos cadastros simples da Gestão (substituiu
     * a antiga `CadastroPlano`, com a mesma API); o Novo grupo/turma/subturma
     * usa o mesmo desenho. Na página, registra o título no contexto do
     * cabeçalho do fluxo (`cabecalhoFluxo.ts`) e mostra o Voltar.
     */
    import type { Snippet } from 'svelte';
    import { ArrowLeftOutline, CloseOutline, LinkOutline } from 'flowbite-svelte-icons';
    import { SEM_DATA } from '../lib/datas';
    import type { Opcao } from '../lib/types';
    import { registrarTitulo, usarCabecalhoFluxo } from './cabecalhoFluxo';

    type Tom = 'neutro' | 'info' | 'sucesso' | 'aviso' | 'erro';
    type Relacao = {
        titulo: string;
        itens: Opcao[];
        vazio: string;
        /** Sem ele a relação é só leitura. */
        aoRemover?: (id: number) => void;
        /** Relação opcional: só aparece com itens. */
        ocultarVazia?: boolean;
    };

    let {
        idTitulo,
        titulo,
        raiz,
        sobrelinha = '',
        icone,
        selos = [],
        nota = '',
        preenchidos,
        campos,
        etapas = [],
        etapaAtiva = 0,
        aoEtapa,
        conteudo,
        dados,
        tituloDados = 'Cadastro',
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
        /** Id do h3 do cabeçalho (rótulo do formulário). */
        idTitulo: string;
        titulo: string;
        /** Tipo do cadastro (ex.: "Setor"), no fim do rótulo em caixa alta. */
        raiz: string;
        /** Área antes do tipo no rótulo em caixa alta (ex.: "Setores, ocupações e contextos"). */
        sobrelinha?: string;
        icone: Snippet;
        selos?: { texto: string; tom: Tom }[];
        /** Texto curto no topo do conteúdo (a descrição digitada, por exemplo). */
        nota?: string;
        preenchidos: number;
        campos: number;
        /** Etapas da ficha (barra numerada no topo do conteúdo); vazio não imprime. */
        etapas?: string[];
        /** Índice da etapa ativa da barra. */
        etapaAtiva?: number;
        aoEtapa?: (indice: number) => void;
        /** Bloco próprio no topo da coluna de conteúdo, abaixo das etapas. */
        conteudo?: Snippet;
        dados: Snippet;
        tituloDados?: string;
        relacao?: Relacao | null;
        relacoes?: Relacao[];
        seletor?: Snippet;
        tituloSeletor?: string;
        quadros?: { titulo: string; conteudo: Snippet }[];
        usadoPor?: { titulo: string; itens: string[]; vazio: string } | null;
        indicadores?: { rotulo: string; texto: string; percentual?: number | null }[];
        /** Erro e aviso de edição, logo abaixo do cabeçalho. */
        topo?: Snippet;
        /** Bloco na largura toda, abaixo do corpo. */
        largo?: Snippet;
        rotuloPreenchimento?: string;
        acoes: Snippet;
        /** Esconde o rótulo da barra na tela (continua como nome acessível dela). */
        ocultarRotuloPreenchimento?: boolean;
        aoEnviar: (evento: SubmitEvent) => void;
    } = $props();

    // Na página, o título e o Voltar ficam neste cabeçalho e o App não imprime o
    // cabeçalho do fluxo (cabecalhoFluxo.ts).
    const cabecalhoFluxo = usarCabecalhoFluxo();
    $effect(() => registrarTitulo(cabecalhoFluxo, idTitulo));

    const listaRelacoes = $derived<Relacao[]>(
        (relacoes.length > 0 ? relacoes : relacao ? [relacao] : [])
            .filter((item) => !item.ocultarVazia || item.itens.length > 0),
    );
    const percentual = $derived(campos > 0 ? Math.round((preenchidos * 100) / campos) : null);

    function textoPercentual(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${valor}%`;
    }
</script>

{#snippet barra(valor: number | null | undefined, rotulo: string)}
    <span class="gs-md-progresso" role="progressbar" aria-label={rotulo}
        aria-valuemin={0} aria-valuemax={100} aria-valuenow={valor ?? undefined}
        aria-valuetext={textoPercentual(valor)}>
        <span class="gs-md-progresso-barra" style:width={`${valor ?? 0}%`}></span>
    </span>
{/snippet}

<form class="gs-md" aria-labelledby={idTitulo} onsubmit={aoEnviar}>
    <header class="gs-md-cabecalho">
        <span class="gs-md-cabecalho-icone" aria-hidden="true">{@render icone()}</span>
        <div class="gs-md-cabecalho-texto">
            <span class="gs-md-sobrelinha">{sobrelinha ? `${sobrelinha} · ${raiz}` : raiz}</span>
            <h3 id={idTitulo}>{titulo}</h3>
        </div>
        {#if selos.length > 0}
            <span class="gs-md-contagens">
                {#each selos as selo, indice (indice)}
                    <span class="gs-md-contagem" class:gs-md-contagem-aviso={selo.tom === 'aviso' || selo.tom === 'erro'}>
                        {selo.texto}
                    </span>
                {/each}
            </span>
        {/if}
        {#if cabecalhoFluxo?.voltar}
            <button type="button" class="gs-md-voltar" onclick={() => cabecalhoFluxo?.voltar?.()}>
                <ArrowLeftOutline /> Voltar
            </button>
        {/if}
    </header>

    {#if topo}
        <div class="gs-md-avisos gs-md-avisos-vazios">{@render topo()}</div>
    {/if}

    <div class="gs-md-corpo">
        <aside class="gs-md-lateral" aria-label={tituloDados}>
            <h4 class="gs-md-secao">{tituloDados}</h4>
            <div class="gs-md-preenchimento">
                <span class="gs-md-preenchimento-linha">
                    <span class:sr-only={ocultarRotuloPreenchimento}>{rotuloPreenchimento}</span>
                    {@render barra(percentual, rotuloPreenchimento)}
                    <strong>{textoPercentual(percentual)}</strong>
                </span>
                <span>{preenchidos} de {campos} campos preenchidos</span>
            </div>
            <div class="gs-md-campos">
                {@render dados()}
            </div>

            {#each listaRelacoes as item, indiceRelacao (item.titulo)}
                <h4 class="gs-md-secao" id={`${idTitulo}-relacao-${indiceRelacao}`}>
                    {item.titulo} ({item.itens.length})
                </h4>
                {#if item.itens.length === 0}
                    <p class="gs-md-vazio">{item.vazio || 'Nenhum item escolhido.'}</p>
                {:else}
                    <ul class="gs-md-vinculos" aria-labelledby={`${idTitulo}-relacao-${indiceRelacao}`}>
                        {#each item.itens as opcao (opcao.id)}
                            <li class="gs-md-vinculo">
                                <span class="gs-md-vinculo-icone" aria-hidden="true"><LinkOutline /></span>
                                <span class="gs-md-vinculo-nome">{opcao.nome}</span>
                                {#if item.aoRemover}
                                    <button type="button" class="gs-md-remover"
                                        aria-label={`Remover ${opcao.nome}`} title="Remover"
                                        onclick={() => item.aoRemover?.(opcao.id)}>
                                        <CloseOutline />
                                    </button>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                {/if}
            {/each}
        </aside>

        <section class="gs-md-conteudo" aria-label={titulo}>
            {#if etapas.length > 0}
                <!-- Etapas da ficha (projeto didático): a barra fica no topo da
                     coluna de conteúdo, como na referência do Novo projeto. -->
                <ol class="gs-md-etapas" aria-label="Etapas da ficha">
                    {#each etapas as rotulo, indice (rotulo)}
                        <li>
                            <button type="button" class="gs-md-etapa"
                                aria-current={indice === etapaAtiva ? 'step' : undefined}
                                onclick={() => aoEtapa?.(indice)}>
                                <span class="gs-md-etapa-numero" aria-hidden="true">{indice + 1}</span>
                                <span>{rotulo}</span>
                            </button>
                        </li>
                    {/each}
                </ol>
            {/if}
            {#if conteudo}{@render conteudo()}{/if}
            {#if nota}
                <p class="gs-md-nota gs-md-nota-topo">{nota}</p>
            {/if}

            {#if seletor}
                <h4 class="gs-md-secao">{tituloSeletor}</h4>
                <div class="gs-md-painel gs-md-quadro">{@render seletor()}</div>
            {/if}

            {#each quadros as quadro (quadro.titulo)}
                <h4 class="gs-md-secao">{quadro.titulo}</h4>
                <div class="gs-md-painel gs-md-quadro">{@render quadro.conteudo()}</div>
            {/each}

            {#if usadoPor}
                <h4 class="gs-md-secao" id={`${idTitulo}-usado`}>{usadoPor.titulo} ({usadoPor.itens.length})</h4>
                {#if usadoPor.itens.length === 0}
                    {#if usadoPor.vazio}<p class="gs-md-vazio">{usadoPor.vazio}</p>{/if}
                {:else}
                    <ul class="gs-md-usados" aria-labelledby={`${idTitulo}-usado`}>
                        {#each usadoPor.itens as texto, indice (indice)}
                            <li class="gs-md-usado">{texto}</li>
                        {/each}
                    </ul>
                {/if}
            {/if}

            {#if indicadores.length > 0}
                <h4 class="gs-md-secao">Indicadores</h4>
                <dl class="gs-md-indicadores">
                    {#each indicadores as item (item.rotulo)}
                        <div class="gs-md-indicador" class:gs-md-indicador-largo={item.percentual !== undefined}>
                            <dt>{item.rotulo}</dt>
                            <dd>
                                {#if item.percentual !== undefined}
                                    {@render barra(item.percentual, item.rotulo)}
                                    <span class="gs-md-progresso-texto">{item.texto}</span>
                                {:else}
                                    {item.texto}
                                {/if}
                            </dd>
                        </div>
                    {/each}
                </dl>
            {/if}
        </section>
    </div>

    {#if largo}
        <div class="gs-md-largo">{@render largo()}</div>
    {/if}

    <footer class="gs-md-rodape">
        {@render acoes()}
    </footer>
</form>
