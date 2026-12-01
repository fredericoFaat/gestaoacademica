<script lang="ts" module>
    /** Tipos de pergunta do questionário (os mesmos de `enquetes::TIPOS_PERGUNTA`). */
    export type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5' | 'rotulo';
    /** O que uma pergunta de escala avalia (característica social, função cognitiva ou legenda). */
    export type RelacaoPerguntaForm = { tipo: 'caracteristica' | 'funcao' | 'legenda'; id: number };
    /** Metadados curriculares da pergunta: as mesmas colunas dos metadados da modalidade. */
    export type ColunaCurricular = 'cursoids' | 'unidadeids' | 'ementaids' | 'conteudoids' | 'competenciaids';
    export type CurricularesPergunta = Partial<Record<ColunaCurricular, number[]>>;
    export const ROTULOS_CURRICULAR: Record<ColunaCurricular, string> = {
        cursoids: 'Curso acadêmico',
        unidadeids: 'Unidade didática',
        ementaids: 'Ementa',
        conteudoids: 'Conteúdo curricular',
        competenciaids: 'Competência',
    };
    /** Pergunta em edição: a página é a posição dela no questionário. */
    export type PerguntaModalidadeForm = {
        tipo: TipoPergunta;
        enunciado: string;
        alternativas: string[];
        pagina: number;
        /** Todos os tipos menos o rótulo; null = sem relação (só a escala gera nota). */
        relacao?: RelacaoPerguntaForm | null;
        /** Todos os tipos menos o rótulo: ids dos usuários avaliados (metadado opcional). */
        avaliadoids?: number[];
        /** Nomes resolvidos vindos da leitura da modalidade (apenas exibição). */
        avaliados?: { id: number; nome: string }[];
        /** Metadados curriculares relacionados à pergunta (curso, unidade, ementa e conteúdo). */
        curriculares?: CurricularesPergunta;
    };
    /** Tipos de pergunta que podem se relacionar com um item avaliado. */
    /**
     * A relação e os avaliados valem para **todas** as perguntas que têm resposta
     * (o rótulo é texto de apoio). Só as de escala (`TIPOS_COM_NOTA`) viram nota do
     * item no Perfil discente; nas demais ficam como metadado da pergunta.
     */
    export function aceitaRelacao(tipo: TipoPergunta): boolean {
        return tipo !== 'rotulo';
    }
    /** Perguntas cuja resposta vira nota 0–100 do item relacionado (`enquetes::TIPOS_COM_NOTA`). */
    export const TIPOS_COM_NOTA: TipoPergunta[] = ['likert5', 'escala10'];
    export const ROTULOS_RELACAO: Record<RelacaoPerguntaForm['tipo'], string> = {
        caracteristica: 'Característica social',
        funcao: 'Função cognitiva',
        legenda: 'Legenda',
    };
    export const ROTULOS_PERGUNTA: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
        rotulo: 'Rótulo',
    };

    /**
     * Confere as perguntas antes da confirmação da gravação; devolve a mensagem de
     * erro ou '' quando está tudo preenchido. O servidor revalida pela mesma regra
     * (`enquetes::validar_perguntas()`).
     */
    export function validarPerguntas(perguntas: PerguntaModalidadeForm[], totalPaginas: number): string {
        if (totalPaginas === 0) {
            return 'Crie ao menos uma página e insira as perguntas nela.';
        }
        if (perguntas.length === 0) {
            return 'Adicione ao menos uma pergunta à modalidade.';
        }
        if (perguntas.some((p) => !p.enunciado.trim())) {
            return 'Preencha o enunciado de todas as perguntas.';
        }
        if (perguntas.some((p) => p.tipo === 'alternativas5' && p.alternativas.some((a) => !a.trim()))) {
            return 'Preencha as 5 alternativas de cada pergunta de 5 alternativas.';
        }
        if (perguntas.some((p) => aceitaRelacao(p.tipo) && p.relacao && !p.relacao.id)) {
            return 'Escolha o item de cada pergunta relacionada (ou volte para "Sem relação").';
        }
        return '';
    }
</script>

<script lang="ts">
    /**
     * Páginas e perguntas de um questionário (§11): o resumo com o botão
     * "Criar páginas e perguntas"/"Gerenciar perguntas" e o modal central em que a
     * página é criada primeiro e as perguntas entram nela (Voltar/Próximo percorrem
     * as páginas). É o construtor da **modalidade de enquete** e da **modalidade de
     * formulário do tipo Enquete** — as duas gravam o mesmo JSON de perguntas.
     */
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { contarPerguntas } from '../lib/enquetes';

    // O "Relacionar com" das perguntas saiu deste construtor: é escolhido no envio,
    // no modal "Nova enquete" (`RelacionarPerguntas.svelte`). Os relacionamentos
    // que a modalidade já guardava seguem nas perguntas (a gravação os preserva)
    // e chegam pré-aplicados ao envio.
    let {
        perguntas = $bindable([]),
        totalPaginas = $bindable(0),
        idBase = 'enq',
        erro = '',
    }: {
        perguntas?: PerguntaModalidadeForm[];
        totalPaginas?: number;
        /** Prefixo dos ids dos campos (dois construtores não podem repetir ids). */
        idBase?: string;
        /** Erro do formulário dono, repetido no modal (o formulário fica atrás dele). */
        erro?: string;
    } = $props();

    /** Aviso da inclusão em lote (vários enunciados). */
    let avisoLote = $state('');

    /** Página aberta no modal; 0 quando ainda não há página. */
    let paginaAtual = $state(0);
    let aberto = $state(false);
    let dialogo: HTMLDialogElement | undefined = $state();
    let gatilho: HTMLElement | null = null;
    let paginaRemover = $state(0);
    let tipoNova = $state<TipoPergunta>('curta');
    let erroLocal = $state('');

    const perguntasDaPagina = $derived(perguntas.filter((p) => p.pagina === paginaAtual));

    // O formulário dono zera as perguntas (Limpar, gravação): a página aberta acompanha.
    $effect(() => {
        if (totalPaginas === 0) {
            paginaAtual = 0;
        } else if (paginaAtual === 0 || paginaAtual > totalPaginas) {
            paginaAtual = Math.min(Math.max(1, paginaAtual), totalPaginas);
        }
    });

    // O <dialog> nativo é a camada modal: showModal/close seguem o estado.
    $effect(() => {
        if (!dialogo) return;
        if (aberto && !dialogo.open) {
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });

    function abrir(evento: MouseEvent): void {
        gatilho = evento.currentTarget as HTMLElement;
        erroLocal = '';
        aberto = true;
    }

    /** Fecha o modal e devolve o foco ao botão que o abriu (§17). */
    function fechar(): void {
        aberto = false;
        if (dialogo?.open) {
            dialogo.close();
        }
        if (gatilho?.isConnected) {
            gatilho.focus();
        }
    }

    /** Cria a página seguinte: é pré-requisito para inserir perguntas. */
    function novaPagina(): void {
        totalPaginas += 1;
        paginaAtual = totalPaginas;
        erroLocal = '';
    }

    function irParaPagina(pagina: number): void {
        if (totalPaginas === 0) return;
        paginaAtual = Math.min(Math.max(1, pagina), totalPaginas);
    }

    /** Remove a página aberta; com perguntas nela, confirma antes (perde os itens). */
    function pedirRemoverPagina(): void {
        if (totalPaginas === 0) return;
        if (perguntas.some((p) => p.pagina === paginaAtual)) {
            paginaRemover = paginaAtual;
            return;
        }
        removerPagina(paginaAtual);
    }

    function removerPagina(pagina: number): void {
        // As páginas são a ordem do questionário: as seguintes sobem uma posição.
        // Ajuste no lugar: a referência da pergunta é a chave da seleção em lote.
        perguntas = perguntas.filter((p) => p.pagina !== pagina);
        for (const p of perguntas) {
            if (p.pagina > pagina) p.pagina -= 1;
        }
        totalPaginas = Math.max(0, totalPaginas - 1);
        paginaAtual = totalPaginas === 0 ? 0 : Math.min(pagina, totalPaginas);
        paginaRemover = 0;
    }

    function adicionarPergunta(): void {
        if (totalPaginas === 0) {
            erroLocal = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        erroLocal = '';
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas, pagina: paginaAtual, avaliadoids: [] }];
    }

    /** Vários enunciados de uma vez: uma pergunta do tipo escolhido por linha. */
    let enunciadosLote = $state('');
    const linhasLote = $derived(enunciadosLote.split('\n').map((linha) => linha.trim()).filter((linha) => linha !== ''));

    function adicionarVarias(): void {
        if (totalPaginas === 0) {
            erroLocal = 'Crie uma página antes de adicionar perguntas.';
            return;
        }
        if (linhasLote.length === 0) {
            erroLocal = 'Escreva ao menos um enunciado (um por linha).';
            return;
        }
        erroLocal = '';
        const novas: PerguntaModalidadeForm[] = linhasLote.map((enunciado) => ({
            tipo: tipoNova,
            enunciado,
            alternativas: tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [],
            pagina: paginaAtual,
            avaliadoids: [],
        }));
        perguntas = [...perguntas, ...novas];
        avisoLote = `${novas.length} pergunta(s) de ${ROTULOS_PERGUNTA[tipoNova]} adicionada(s) à página ${paginaAtual}.`;
        enunciadosLote = '';
    }

    function removerPergunta(alvo: PerguntaModalidadeForm): void {
        perguntas = perguntas.filter((p) => p !== alvo);
    }

    /** Numeração como o respondente vê: o rótulo é texto de apoio e não conta. */
    function numeroPergunta(alvo: PerguntaModalidadeForm): number {
        return contarPerguntas(perguntas.slice(0, perguntas.indexOf(alvo) + 1));
    }
</script>

<section class="gs-perguntas-resumo" aria-label="Perguntas da modalidade">
    {#if totalPaginas > 0}
        <p class="sys-muted">
            {totalPaginas} {totalPaginas === 1 ? 'página' : 'páginas'} ·
            {contarPerguntas(perguntas)} {contarPerguntas(perguntas) === 1 ? 'pergunta' : 'perguntas'}
        </p>
    {/if}
    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={abrir}>
        {totalPaginas === 0 ? 'Criar páginas e perguntas' : 'Gerenciar perguntas'}
    </button>
</section>

<dialog class="sys-caixa-dialogo gs-modal-perguntas" aria-labelledby={`${idBase}-perguntas-titulo`}
    bind:this={dialogo}
    oncancel={(evento) => {
        evento.preventDefault();
        fechar();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id={`${idBase}-perguntas-titulo`}>Perguntas da modalidade</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        {#if erroLocal || erro}
            <Alerta tom="erro" papel="alert">{erroLocal || erro}</Alerta>
        {/if}

        {#if totalPaginas === 0}
            <div class="sys-dialogo-rodape">
                <button type="button" class="sys-botao sys-botao-primario" onclick={novaPagina}>Nova página</button>
            </div>
        {:else}
            <div class="gs-paginas-nav">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual <= 1}
                    onclick={() => irParaPagina(paginaAtual - 1)}>Voltar</button>
                <span class="sys-muted" role="status">Página {paginaAtual} de {totalPaginas}</span>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" disabled={paginaAtual >= totalPaginas}
                    onclick={() => irParaPagina(paginaAtual + 1)}>Próximo</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={novaPagina}>Nova página</button>
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm sys-botao-perigo"
                    onclick={pedirRemoverPagina}>Remover página</button>
            </div>

            <div class="gs-perguntas">
                {#if perguntasDaPagina.length === 0}
                    <p class="sys-vazio">Nenhuma pergunta nesta página.</p>
                {/if}
                {#each perguntasDaPagina as p, i (p)}
                    <fieldset class="gs-pergunta">
                        <legend>
                            {p.tipo === 'rotulo'
                                ? 'Texto de apoio'
                                : `Pergunta ${numeroPergunta(p)} · ${ROTULOS_PERGUNTA[p.tipo]}`}
                        </legend>
                        <label class="sys-label" for={`${idBase}-p-${paginaAtual}-${i}`}>Enunciado</label>
                        {#if p.tipo === 'rotulo'}
                            <textarea id={`${idBase}-p-${paginaAtual}-${i}`} class="sys-area-texto" rows="3" required
                                bind:value={p.enunciado}></textarea>
                        {:else}
                            <input id={`${idBase}-p-${paginaAtual}-${i}`} class="sys-campo" type="text" required
                                bind:value={p.enunciado} />
                        {/if}
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`${idBase}-p-${paginaAtual}-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`${idBase}-p-${paginaAtual}-${i}-${j}`} class="sys-campo" type="text" required
                                    bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">
                                Alternativas (escolha única, com os pesos do relatório): Concordo totalmente (peso 5) ·
                                Concordo parcialmente (peso 4) · Nem concordo nem discordo (peso 3) ·
                                Discordo parcialmente (peso 2) · Discordo totalmente (peso 1).
                            </p>
                        {/if}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            onclick={() => removerPergunta(p)}>Remover pergunta</button>
                    </fieldset>
                {/each}
            </div>

            <!-- Inclusão: uma pergunta do tipo escolhido, ou várias (um enunciado por linha). -->
            <div class="gs-adicionar">
                <select class="sys-selecao" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                    {#each Object.entries(ROTULOS_PERGUNTA) as [valor, rotulo] (valor)}
                        <option value={valor}>{rotulo}</option>
                    {/each}
                </select>
                <button type="button" class="sys-botao sys-botao-contorno" onclick={adicionarPergunta}>Adicionar pergunta</button>
            </div>
            <!-- Várias perguntas de uma vez: um enunciado por linha, do tipo escolhido acima. -->
            <div class="gs-varias">
                <label class="sys-label" for={`${idBase}-varias`}>Vários enunciados (um por linha)</label>
                <textarea id={`${idBase}-varias`} class="sys-area-texto" rows="4" bind:value={enunciadosLote}
                    placeholder="Colabora com o grupo&#10;Comunica as ideias com clareza&#10;Toma a iniciativa nas tarefas"></textarea>
                <div class="gs-varias-acoes">
                    <button type="button" class="sys-botao sys-botao-contorno" disabled={linhasLote.length === 0}
                        onclick={adicionarVarias}>
                        Adicionar {linhasLote.length || ''} pergunta(s) de {ROTULOS_PERGUNTA[tipoNova]}
                    </button>
                    {#if avisoLote}
                        <span class="sys-muted" role="status">{avisoLote}</span>
                    {/if}
                </div>
            </div>
        {/if}
    </div>
</dialog>

<DialogoConfirmacao
    aberto={paginaRemover > 0}
    titulo="Remover página"
    mensagem={`Remover a página ${paginaRemover} da modalidade? As perguntas dessa página também serão removidas.`}
    textoConfirmar="Remover"
    aoConfirmar={() => removerPagina(paginaRemover)}
    aoCancelar={() => (paginaRemover = 0)}
/>

<style>
    .gs-perguntas-resumo {
        display: grid;
        gap: 0.35rem;
        justify-items: start;
    }
    /* Perguntas da modalidade: 1120px de largura (a dos modais grandes do plugin)
       e altura fixa de 92% da tela; o conteúdo maior rola por dentro. */
    .gs-modal-perguntas {
        width: min(1120px, calc(100vw - 2rem));
        height: min(92vh, calc(100vh - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-paginas-nav {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0.75rem 0;
    }
    .gs-perguntas {
        display: grid;
        gap: 0.6rem;
    }
    .gs-pergunta {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
        display: grid;
        gap: 0.5rem;
    }
    .gs-pergunta legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-adicionar {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
    .gs-varias {
        display: grid;
        gap: 0.35rem;
        margin-top: 0.5rem;
    }
    .gs-varias-acoes {
        display: flex;
        justify-content: flex-end;
    }
</style>
