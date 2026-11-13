<script lang="ts">
    /**
     * Nível de complexidade (atalho do grupo Currículo, depois do Pré-requisito).
     *
     * Escolhido o curso acadêmico, a tela lista as unidades didáticas dos
     * currículos herdados pelo vínculo do curso, uma embaixo da outra. A ordem é
     * reorganizada pelos botões Subir/Descer (o caminho de teclado) ou arrastando
     * a linha, e cada unidade recebe um nível de 1 a 5. O Título fica no modal
     * de confirmação da gravação (§6), como nos demais cadastros.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import {
        ArrowDownOutline,
        ArrowUpOutline,
        ChevronDownOutline,
        DotsVerticalOutline,
        SortOutline,
    } from 'flowbite-svelte-icons';
    import type { NivelComplexidade, NivelUnidade } from './types';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: NivelComplexidade | null;
        aoCancelar?: () => void;
    } = $props();

    /** Os cinco níveis aceitos pelo serviço (`niveis_complexidade::NIVEIS`). */
    const NIVEIS = [1, 2, 3, 4, 5];

    /** Linha da lista: a unidade na posição atual e o nível (0 = ainda sem nível). */
    interface Linha extends NivelUnidade {
        nivel: number;
    }

    let cursos = $state<{ id: number; title: string; sigla: string }[]>([]);
    let cursoid = $state(0);
    let linhas = $state<Linha[]>([]);
    let codigo = $state('');
    let carregando = $state(true);
    let carregandoUnidades = $state(false);
    let salvando = $state(false);
    let confirmar = $state(false);
    let erro = $state('');
    /** Anúncio para leitor de tela depois de mover uma unidade. */
    let anuncio = $state('');
    /** Índice da linha arrastada (HTML5 DnD); null fora do arraste. */
    let arrastando = $state<number | null>(null);
    let alvoArraste = $state<number | null>(null);
    // A resposta atrasada de um curso anterior não pode trocar a lista atual.
    let geracao = 0;

    let pendentes = $derived(linhas.filter((linha) => linha.nivel === 0).length);

    onMount(async () => {
        const r = await operationApi<{ cursos: { id: number; title: string; sigla: string }[] }>(
            config.apiUrl, config.sesskey, 'nivel_complexidade_listar');
        if (!r.ok) {
            carregando = false;
            erro = r.error;
            return;
        }
        cursos = r.cursos ?? [];
        if (registro) {
            codigo = registro.title;
            cursoid = registro.cursoid;
            carregando = false;
            await carregarUnidades();
            return;
        }
        carregando = false;
        await proximoCodigo();
    });

    async function proximoCodigo(): Promise<void> {
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'nivel_complexidade_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /**
     * Unidades do curso escolhido. Na edição, a ordem e os níveis gravados vêm
     * primeiro; unidades que entraram no curso depois ficam no fim, sem nível.
     */
    async function carregarUnidades(): Promise<void> {
        const minha = ++geracao;
        linhas = [];
        erro = '';
        if (cursoid <= 0) {
            return;
        }
        carregandoUnidades = true;
        const r = await operationApi<{ unidades: NivelUnidade[] }>(config.apiUrl, config.sesskey,
            'nivel_complexidade_unidades', { cursoid });
        if (minha !== geracao) {
            return;
        }
        carregandoUnidades = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const doCurso = new Map((r.unidades ?? []).map((unidade) => [unidade.id, unidade]));
        const ordenadas: Linha[] = [];
        if (registro && registro.cursoid === cursoid) {
            for (const item of registro.itens) {
                const unidade = doCurso.get(item.unidadeid);
                if (unidade) {
                    ordenadas.push({ ...unidade, nivel: item.nivel });
                    doCurso.delete(item.unidadeid);
                }
            }
        }
        for (const unidade of doCurso.values()) {
            ordenadas.push({ ...unidade, nivel: 0 });
        }
        linhas = ordenadas;
    }

    /** Troca a linha de posição e devolve o foco ao botão usado (ou ao irmão). */
    async function mover(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        if (para < 0 || para >= linhas.length || de === para) {
            return;
        }
        const copia = [...linhas];
        const [linha] = copia.splice(de, 1);
        copia.splice(para, 0, linha);
        linhas = copia;
        anuncio = `${linha.title} na posição ${para + 1} de ${linhas.length}.`;
        if (!botao) {
            return;
        }
        await tick();
        // Na borda o botão usado fica desabilitado: o foco vai para o outro.
        const preferido = document.getElementById(`gs-nivel-${linha.id}-${botao}`) as HTMLButtonElement | null;
        const outro = document.getElementById(
            `gs-nivel-${linha.id}-${botao === 'cima' ? 'baixo' : 'cima'}`) as HTMLButtonElement | null;
        (preferido && !preferido.disabled ? preferido : outro)?.focus();
    }

    function iniciarArraste(evento: DragEvent, indice: number): void {
        arrastando = indice;
        evento.dataTransfer?.setData('text/plain', String(indice));
        if (evento.dataTransfer) {
            evento.dataTransfer.effectAllowed = 'move';
        }
    }

    function sobre(evento: DragEvent, indice: number): void {
        if (arrastando === null) {
            return;
        }
        evento.preventDefault();
        alvoArraste = indice;
    }

    function soltar(evento: DragEvent, indice: number): void {
        evento.preventDefault();
        if (arrastando !== null) {
            void mover(arrastando, indice);
        }
        encerrarArraste();
    }

    function encerrarArraste(): void {
        arrastando = null;
        alvoArraste = null;
    }

    /** Valida e abre a confirmação, onde o Título pode ser editado. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (cursoid <= 0) {
            erro = 'Selecione o curso.';
            return;
        }
        if (linhas.length === 0) {
            erro = 'O curso escolhido não tem unidades didáticas para ordenar.';
            return;
        }
        if (pendentes > 0) {
            erro = pendentes === 1
                ? 'Atribua o nível de complexidade à unidade didática que falta.'
                : `Atribua o nível de complexidade às ${pendentes} unidades didáticas que faltam.`;
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number; registro: NivelComplexidade }>(
            config.apiUrl, config.sesskey, 'nivel_complexidade_salvar', {
                id: registro?.id ?? 0,
                title: codigo.trim(),
                cursoid,
                itens: linhas.map((linha) => ({ unidadeid: linha.id, nivel: linha.nivel })),
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Nível de complexidade salvo.');
        if (registro) {
            return;
        }
        // O formulário continua aberto para o próximo cadastro (§12).
        await limpar();
    }

    async function limpar(): Promise<void> {
        geracao++;
        cursoid = 0;
        linhas = [];
        erro = '';
        anuncio = '';
        await proximoCodigo();
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><SortOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-nivel-titulo">
                {registro ? 'Editar nível de complexidade' : 'Novo nível de complexidade'}
            </h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-nivel-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Curso
                </legend>
                <label class="sys-label" for="gs-nivel-curso">Curso acadêmico</label>
                <select id="gs-nivel-curso" class="sys-selecao" bind:value={cursoid}
                    onchange={() => void carregarUnidades()} disabled={cursos.length === 0} required>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.sigla ? `${curso.title} (${curso.sigla})` : curso.title}</option>
                    {/each}
                </select>
                {#if cursos.length === 0}
                    <p class="sys-vazio">Nenhum curso acadêmico cadastrado.</p>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Unidades didáticas
                </legend>
                <p class="sys-muted gs-nivel-ajuda" id="gs-nivel-ajuda">
                    Ordene as unidades com Subir/Descer ou arrastando a linha, e escolha o nível
                    de complexidade de cada uma (1 = menor, 5 = maior).
                </p>

                {#if cursoid <= 0}
                    <p class="sys-vazio">Selecione um curso para listar as unidades didáticas.</p>
                {:else if carregandoUnidades}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando as unidades didáticas…</p>
                {:else if linhas.length === 0}
                    <p class="sys-vazio">
                        O curso não tem unidades didáticas: vincule um currículo ao curso e
                        unidades ao currículo.
                    </p>
                {:else}
                    <ol class="gs-nivel-lista" aria-describedby="gs-nivel-ajuda">
                        {#each linhas as linha, indice (linha.id)}
                            <li class="gs-nivel-linha" draggable="true"
                                class:gs-nivel-arrastando={arrastando === indice}
                                class:gs-nivel-alvo={alvoArraste === indice && arrastando !== indice}
                                ondragstart={(evento) => iniciarArraste(evento, indice)}
                                ondragover={(evento) => sobre(evento, indice)}
                                ondrop={(evento) => soltar(evento, indice)}
                                ondragend={encerrarArraste}>
                                <span class="gs-nivel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                <span class="gs-nivel-posicao" aria-hidden="true">{indice + 1}</span>
                                <div class="gs-nivel-unidade">
                                    <strong id={`gs-nivel-${linha.id}-nome`}>{linha.title}</strong>
                                    {#if linha.sigla}
                                        <Selo tom="info" tamanho="sm">{linha.sigla}</Selo>
                                    {/if}
                                    {#if linha.nivel === 0}
                                        <Selo tom="aviso" tamanho="sm">Sem nível</Selo>
                                    {/if}
                                </div>
                                <div class="gs-nivel-valores" role="radiogroup"
                                    aria-label={`Nível de complexidade de ${linha.title}`}>
                                    {#each NIVEIS as valor (valor)}
                                        <button type="button" role="radio" aria-checked={linha.nivel === valor}
                                            class="sys-botao sys-botao-xs gs-nivel-valor"
                                            class:sys-botao-primario={linha.nivel === valor}
                                            class:sys-botao-contorno={linha.nivel !== valor}
                                            aria-label={`Nível ${valor}`}
                                            onclick={() => (linha.nivel = valor)}>{valor}</button>
                                    {/each}
                                </div>
                                <div class="gs-nivel-mover">
                                    <button type="button" id={`gs-nivel-${linha.id}-cima`}
                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                        aria-label={`Subir ${linha.title}`} disabled={indice === 0}
                                        onclick={() => void mover(indice, indice - 1, 'cima')}>
                                        <ArrowUpOutline />
                                    </button>
                                    <button type="button" id={`gs-nivel-${linha.id}-baixo`}
                                        class="sys-botao sys-botao-contorno sys-botao-xs"
                                        aria-label={`Descer ${linha.title}`} disabled={indice === linhas.length - 1}
                                        onclick={() => void mover(indice, indice + 1, 'baixo')}>
                                        <ArrowDownOutline />
                                    </button>
                                </div>
                            </li>
                        {/each}
                    </ol>
                    <p class="sr-only" role="status" aria-live="polite">{anuncio}</p>
                    <p class="sys-muted gs-nivel-resumo">
                        {linhas.length} unidade(s) didática(s){pendentes > 0 ? ` · ${pendentes} sem nível` : ''}
                    </p>
                {/if}
            </fieldset>

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || carregandoUnidades} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar nível de complexidade"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-nivel-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-nivel-ajuda {
        margin: 0;
        font-size: 0.82rem;
    }
    .gs-nivel-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.4rem;
    }
    .gs-nivel-linha {
        display: grid;
        grid-template-columns: auto 2rem minmax(0, 1fr) auto auto;
        align-items: center;
        gap: 0.6rem;
        padding: 0.5rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0;
        background: var(--sys-superficie);
        cursor: grab;
    }
    .gs-nivel-arrastando {
        opacity: 0.5;
    }
    .gs-nivel-alvo {
        border-color: var(--sys-acento);
        box-shadow: inset 0 3px 0 var(--sys-acento);
    }
    .gs-nivel-alca {
        display: grid;
        place-items: center;
        color: var(--sys-muted);
    }
    .gs-nivel-alca :global(svg),
    .gs-nivel-mover :global(svg) {
        width: 1rem;
        height: 1rem;
    }
    .gs-nivel-posicao {
        display: grid;
        place-items: center;
        width: 2rem;
        height: 2rem;
        font-weight: 700;
        font-size: 0.85rem;
        color: var(--color-primary-content);
        background: var(--sys-dark);
    }
    .gs-nivel-unidade {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.35rem;
        min-width: 0;
        overflow-wrap: anywhere;
        color: var(--sys-texto);
    }
    .gs-nivel-valores,
    .gs-nivel-mover {
        display: inline-flex;
        gap: 0.25rem;
    }
    /* Botões quadrados do kit (§6): sem cantos arredondados. */
    .gs-nivel-valor,
    .gs-nivel-mover :global(.sys-botao) {
        min-width: 2rem;
        border-radius: 0;
        justify-content: center;
    }
    .gs-nivel-resumo {
        margin: 0;
        font-size: 0.8rem;
    }

    @media (max-width: 700px) {
        .gs-nivel-linha {
            grid-template-columns: auto 2rem minmax(0, 1fr);
        }
        .gs-nivel-valores,
        .gs-nivel-mover {
            grid-column: 2 / -1;
        }
    }

    @media (prefers-reduced-motion: no-preference) {
        .gs-nivel-linha {
            transition: box-shadow 0.12s ease, opacity 0.12s ease;
        }
    }
</style>
