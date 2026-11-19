<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ProgramacaoCalendario from './ProgramacaoCalendario.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { moverItem, focarMover } from '../lib/ordenavel';
    import {
        ArrowDownOutline,
        ArrowUpOutline,
        CalendarPlusOutline,
        ChevronDownOutline,
        ClockOutline,
        DotsVerticalOutline,
    } from 'flowbite-svelte-icons';
    import type {
        DetalheProgramacao,
        EntidadeProgramacao,
        HorarioModalidade,
        HorarioModalidadeEvento,
        RegistroProgramacao,
    } from '../lib/types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProgramacao;
        registro?: RegistroProgramacao | DetalheProgramacao | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO: Record<string, string> = { agenda: 'Agenda_', modalidade: 'Modalidade_de_horário_' };
    const ROTULO: Record<EntidadeProgramacao, string> = {
        agenda: 'Agenda',
        modalidade: 'Modalidade de horário',
        programacao: 'Programação',
    };

    // Título da etapa: a de programação é a edição do calendário da agenda, não um
    // cadastro novo chamado "Programação".
    const TITULO: Record<EntidadeProgramacao, string> = {
        agenda: 'Nova agenda',
        modalidade: 'Nova modalidade de horário',
        programacao: 'Edição de programação',
    };
    const TITULO_EDICAO: Record<EntidadeProgramacao, string> = {
        agenda: 'Editar agenda',
        modalidade: 'Editar modalidade de horário',
        programacao: 'Edição de programação',
    };
    const AJUDA: Record<EntidadeProgramacao, string> = {
        // Agenda e modalidade de horário não têm texto de apoio no topo do card.
        agenda: '',
        modalidade: '',
        programacao: 'Monte os dias e os eventos da programação da agenda.',
    };

    // Agenda e modalidade de horário não têm campo Nome: o código gerado é o rótulo
    // do registro e o servidor o grava em `name`.
    let codigo = $state('');
    let descricao = $state('');
    // Agenda e modalidade de horário: booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Curso acadêmico cadastrado no plugin: a relação é opcional e identifica a
    // agenda pelo curso da Gestão (não pelo curso do Moodle).
    let cursoid = $state(0);
    // Curso com a herança resolvida pelo servidor: `turmas` vem do vínculo do
    // curso e `subturmas` são as subturmas dessas turmas.
    type CursoAgenda = {
        id: number;
        title: string;
        sigla: string;
        turmas?: { id: number; title: string }[];
        subturmas?: { id: number; title: string }[];
    };
    let cursos = $state<CursoAgenda[]>([]);
    // Subturmas da agenda: a escolha só vale entre as herdadas do curso escolhido.
    let subturmaids = $state<number[]>([]);
    // Modalidade de horário da agenda: a programação herda dela os tempos usados
    // para criar os eventos do dia (AGENTS.md §16).
    let modalidadeid = $state(0);
    // Minutos, a partir do início do evento, para a lista de presença selecionar
    // os eventos desta agenda (padrão 20, o valor que era fixo).
    const TEMPO_LIMITE_PADRAO = 20;
    let tempolimite = $state<number | null>(TEMPO_LIMITE_PADRAO);
    let modalidades = $state<{
        id: number;
        title: string;
        eventos: HorarioModalidadeEvento[];
    }[]>([]);
    let eventos = $state<HorarioModalidadeEvento[]>([]);
    // Arraste dos eventos da modalidade (o mesmo desenho dos campos da
    // modalidade de formulário); a ordem da lista é o `sortorder` gravado.
    let arrastandoEvento = $state<number | null>(null);
    let alvoEvento = $state<number | null>(null);
    let anuncioEvento = $state('');
    let carregando = $state(false);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(Number((registro as { id?: number } | null)?.id ?? 0) > 0);
    let ehModalidade = $derived(entidade === 'modalidade');
    let cursoSelecionado = $derived(cursos.find((curso) => curso.id === cursoid) ?? null);
    // Turmas herdadas pelo curso (a cadeia é curso → vínculo → turma → subturma).
    let turmasDoCurso = $derived(cursoSelecionado?.turmas ?? []);
    let subturmasDoCurso = $derived((cursoSelecionado?.subturmas ?? [])
        .map((subturma) => ({ id: subturma.id, nome: subturma.title })));
    let nomesSubturmas = $derived(Object.fromEntries(
        (cursoSelecionado?.subturmas ?? []).map((subturma) => [subturma.id, subturma.title]),
    ) as Record<number, string>);
    // Horários da modalidade escolhida: a agenda herda esses tempos para criar
    // os eventos da programação, então a tela mostra o que está sendo herdado.
    let modalidadeSelecionada = $derived(
        modalidades.find((modalidade) => modalidade.id === modalidadeid) ?? null,
    );
    // A agenda e a modalidade de horário são identificados pelo próprio código.
    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Busca o próximo código do tipo, agenda ou modalidade, sempre gerado no servidor. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'programacao_proximo_codigo', { campo: entidade },
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            erro = r.error;
        }
    }

    /** Cursos acadêmicos do plugin do dropdown da agenda (a relação é opcional). */
    async function carregarCursos(): Promise<void> {
        const r = await operationApi<{
            cursos: CursoAgenda[];
            modalidades: { id: number; title: string; eventos: HorarioModalidadeEvento[] }[];
        }>(config.apiUrl, config.sesskey, 'programacao_listar');
        if (r.ok) {
            cursos = r.cursos ?? [];
            modalidades = r.modalidades ?? [];
        }
    }

    /**
     * Troca o curso da agenda e descarta a seleção que deixou de ser herdada.
     *
     * A lista de subturmas é a das turmas do vínculo do curso escolhido: manter
     * a seleção anterior misturaria subturmas de outro curso.
     */
    function escolherCurso(valor: number): void {
        cursoid = valor;
        const permitidas = new Set((cursos.find((curso) => curso.id === valor)?.subturmas ?? [])
            .map((subturma) => subturma.id));
        subturmaids = subturmaids.filter((id) => permitidas.has(id));
    }

    onMount(() => {
        if (entidade === 'programacao') {
            carregando = false;
            return;
        }
        if (entidade === 'agenda') {
            void carregarCursos();
        }
        const atual = registro as RegistroProgramacao | null;
        const preencher = async (): Promise<void> => {
            if (atual && atual.entidade === entidade) {
                codigo = atual.title;
                descricao = atual.entidade === 'agenda' ? (atual.description ?? '') : '';
                arquivado = estaArquivado((atual as { arquivado?: unknown }).arquivado);
                if (atual.entidade === 'agenda') {
                    cursoid = Number((atual as { cursoid?: number }).cursoid ?? 0);
                    modalidadeid = Number((atual as { modalidadeid?: number }).modalidadeid ?? 0);
                    tempolimite = Number((atual as { tempolimite?: number }).tempolimite ?? TEMPO_LIMITE_PADRAO);
                    subturmaids = [...((atual as { subturmaids?: number[] }).subturmaids ?? [])];
                }
                if (entidade === 'modalidade') {
                    eventos = (atual as HorarioModalidade).eventos.map((evento) => ({ ...evento }));
                }
                return;
            }
            await atualizarCodigo();
        };
        void preencher();
    });

    /** Inclui uma linha de evento na modalidade de horário. */
    function adicionarEvento(): void {
        eventos = [...eventos, { id: 0, name: '', starttime: '', endtime: '' }];
    }

    function removerEvento(indice: number): void {
        eventos = eventos.filter((_, i) => i !== indice);
    }

    /** Muda o evento de posição (arraste e Subir/Descer). */
    async function moverEvento(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        const nova = moverItem(eventos, de, para);
        if (nova === eventos) return;
        eventos = nova;
        anuncioEvento = `Evento na posição ${para + 1} de ${eventos.length}.`;
        if (botao) await focarMover(`gs-evento-${para}`, botao);
    }

    function iniciarArrasteEvento(evento: DragEvent, indice: number): void {
        arrastandoEvento = indice;
        evento.dataTransfer?.setData('text/plain', `evento:${indice}`);
        if (evento.dataTransfer) evento.dataTransfer.effectAllowed = 'move';
    }

    function sobreEvento(evento: DragEvent, indice: number): void {
        if (arrastandoEvento === null) return;
        evento.preventDefault();
        alvoEvento = indice;
    }

    function soltarEvento(evento: DragEvent, indice: number): void {
        if (arrastandoEvento === null) return;
        evento.preventDefault();
        void moverEvento(arrastandoEvento, indice);
        encerrarArrasteEvento();
    }

    function encerrarArrasteEvento(): void {
        arrastandoEvento = null;
        alvoEvento = null;
    }

    /** Valida no cliente antes de pedir a confirmação; o servidor repete as regras. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (entidade !== 'programacao' && codigo.trim() === '') {
            erro = 'Informe o título.';
            return;
        }
        if (entidade === 'agenda' && modalidadeid <= 0) {
            erro = 'Selecione a modalidade de horário da agenda.';
            return;
        }
        if (entidade === 'agenda' && (tempolimite === null || !Number.isInteger(tempolimite)
                || tempolimite < 1 || tempolimite > 1440)) {
            erro = 'Informe o tempo limite da lista de presença em minutos: um número inteiro de 1 a 1440.';
            return;
        }
        if (ehModalidade) {
            for (const item of eventos) {
                if (item.name.trim() === '' || item.starttime === '' || item.endtime === '') {
                    erro = 'Informe o nome, o início e o término de cada evento.';
                    return;
                }
                if (item.endtime <= item.starttime) {
                    erro = 'O horário de término precisa ser depois do horário de início.';
                    return;
                }
            }
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const dados: Record<string, unknown> = {
            title: codigo.trim(),
        };
        if (entidade === 'agenda') {
            dados.description = descricao.trim();
            dados.cursoid = cursoid;
            dados.modalidadeid = modalidadeid;
            dados.tempolimite = tempolimite;
            // Sem curso não há subturmas herdadas: a lista vai vazia.
            dados.subturmaids = cursoid > 0 ? subturmaids : [];
        }
        if (entidade === 'agenda' || entidade === 'modalidade') {
            dados.arquivado = arquivado;
        }
        if (editando) dados.id = (registro as { id: number }).id;
        if (ehModalidade) {
            dados.eventos = eventos.map((item, indice) => ({
                name: item.name.trim(),
                starttime: item.starttime,
                endtime: item.endtime,
                sortorder: indice,
            }));
        }
        const r = await operationApi<{ id: number }>(
            config.apiUrl, config.sesskey, 'programacao_salvar', { ...dados, entidade },
        );
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${editando ? 'atualizado' : 'criado'}.`);
        if (!editando) {
            eventos = [];
            descricao = '';
            arquivado = false;
            await atualizarCodigo();
        }
    }

    function limpar(): void {
        codigo = '';
        descricao = '';
        arquivado = false;
        cursoid = 0;
        subturmaids = [];
        modalidadeid = 0;
        tempolimite = TEMPO_LIMITE_PADRAO;
        eventos = [];
        erro = '';
        void atualizarCodigo();
    }

    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

{#if entidade === 'programacao'}
    <ProgramacaoCalendario {config} registro={registro as DetalheProgramacao | null}
        aoSalvo={aoSalvo} />
{:else}
    <div class="gs-acesso">
        <details class="sys-cartao gs-novo-card" open>
        <summary class="gs-acesso-hero gs-novo-resumo">
            <span class="gs-acesso-icone" aria-hidden="true">
                {#if ehModalidade}
                    <ClockOutline />
                {:else}
                    <CalendarPlusOutline />
                {/if}
            </span>
            <div class="gs-acesso-chamada">
                <h3 id="gs-prog-titulo">{editando ? TITULO_EDICAO[entidade] : TITULO[entidade]}</h3>
                {#if editando}
                    <p class="sys-muted">Ajuste os dados de “{codigo}”.</p>
                {:else if AJUDA[entidade]}
                    <p class="sys-muted">{AJUDA[entidade]}</p>
                {/if}
            </div>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>

        <div class="sys-cartao-corpo gs-novo-corpo">
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if registro}
            <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
                 avisa que o Salvar substitui o cadastro em edição. -->
            <AvisoEdicao {registro} />
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else}
            <form class="gs-acesso-form" aria-labelledby="gs-prog-titulo" onsubmit={pedirConfirmacao}>
                {#if entidade === 'agenda'}
                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da agenda
                        </legend>
                        <label class="sys-label" for="gs-agenda-descricao">Descrição</label>
                        <textarea id="gs-agenda-descricao" class="sys-area-texto" rows="4"
                            bind:value={descricao}></textarea>

                        <label class="sys-label" for="gs-agenda-curso">Curso</label>
                        <select id="gs-agenda-curso" class="sys-selecao" value={cursoid}
                            onchange={(evento) => escolherCurso(Number(evento.currentTarget.value))}>
                            <option value={0}>Sem curso</option>
                            {#each cursos as curso (curso.id)}
                                <option value={curso.id}>{curso.title}{curso.sigla ? ` (${curso.sigla})` : ''}</option>
                            {/each}
                        </select>

                        {#if cursoid > 0}
                            {#if turmasDoCurso.length > 0}
                                <p class="sys-muted">
                                    Turma herdada pelo curso: {turmasDoCurso.map((turma) => turma.title).join(', ')}.
                                </p>
                            {/if}
                            {#if subturmasDoCurso.length > 0}
                                <MultiSelect rotulo="Subturmas da agenda" opcoes={subturmasDoCurso}
                                    bind:selecionados={subturmaids} nomes={nomesSubturmas} />
                            {:else}
                                <p class="sys-vazio">
                                    O curso escolhido não tem subturmas nas turmas herdadas por ele.
                                </p>
                            {/if}
                        {/if}

                        <label class="sys-label" for="gs-agenda-modalidade">Modalidade de horário</label>
                        <select id="gs-agenda-modalidade" class="sys-selecao" bind:value={modalidadeid}
                            disabled={modalidades.length === 0}>
                            <option value={0}>Selecione…</option>
                            {#each modalidades as modalidade (modalidade.id)}
                                <option value={modalidade.id}>{modalidade.title}</option>
                            {/each}
                        </select>

                        <label class="sys-label" for="gs-agenda-tempo-limite">
                            Tempo limite da lista de presença (minutos)
                        </label>
                        <input id="gs-agenda-tempo-limite" class="sys-campo gs-agenda-tempo" type="number"
                            min="1" max="1440" step="1" required bind:value={tempolimite} />
                        {#if modalidadeSelecionada}
                            <div class="gs-agenda-horarios">
                                <span class="sys-label">Horários da modalidade</span>
                                {#if modalidadeSelecionada.eventos.length === 0}
                                    <p class="sys-vazio">A modalidade selecionada não tem horários cadastrados.</p>
                                {:else}
                                    <ul class="gs-agenda-horarios-lista">
                                        {#each modalidadeSelecionada.eventos as horario (`${horario.id}-${horario.starttime}-${horario.endtime}-${horario.name}`)}
                                            <li>
                                                <strong>{horario.name}</strong>
                                                <span class="sys-muted">{horario.starttime}–{horario.endtime}</span>
                                            </li>
                                        {/each}
                                    </ul>
                                {/if}
                            </div>
                        {/if}
                    </fieldset>
                {/if}

                {#if ehModalidade}
                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">1</span> Eventos da modalidade
                        </legend>
                        {#if eventos.length === 0}
                            <p class="sys-vazio">Nenhum evento na modalidade.</p>
                        {:else}
                            <ul class="gs-ordenavel-lista" aria-label="Eventos da modalidade">
                                {#each eventos as evento, indice (indice)}
                                    <li class="gs-ordenavel-item"
                                        class:gs-ordenavel-arrastando={arrastandoEvento === indice}
                                        class:gs-ordenavel-alvo={alvoEvento === indice && arrastandoEvento !== indice}
                                        draggable="true"
                                        ondragstart={(e) => iniciarArrasteEvento(e, indice)}
                                        ondragover={(e) => sobreEvento(e, indice)}
                                        ondrop={(e) => soltarEvento(e, indice)}
                                        ondragend={encerrarArrasteEvento}>
                                        <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
                                        <span class="gs-ordenavel-posicao" aria-hidden="true">{indice + 1}</span>
                                        <div class="gs-ordenavel-campo">
                                            <label class="sys-label" for={`gs-evento-nome-${indice}`}>Evento {indice + 1}</label>
                                            <input id={`gs-evento-nome-${indice}`} class="sys-campo" type="text"
                                                maxlength="255" placeholder="Nome do evento" bind:value={evento.name} />
                                        </div>
                                        <div class="gs-ordenavel-campo-hora">
                                            <label class="sys-label" for={`gs-evento-inicio-${indice}`}>Início</label>
                                            <input id={`gs-evento-inicio-${indice}`} class="sys-campo" type="time"
                                                bind:value={evento.starttime} />
                                        </div>
                                        <div class="gs-ordenavel-campo-hora">
                                            <label class="sys-label" for={`gs-evento-fim-${indice}`}>Término</label>
                                            <input id={`gs-evento-fim-${indice}`} class="sys-campo" type="time"
                                                bind:value={evento.endtime} />
                                        </div>
                                        <div class="gs-ordenavel-mover">
                                            <button type="button" id={`gs-evento-${indice}-cima`}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-label={`Subir o evento ${indice + 1}`}
                                                disabled={indice === 0}
                                                onclick={() => void moverEvento(indice, indice - 1, 'cima')}>
                                                <ArrowUpOutline />
                                            </button>
                                            <button type="button" id={`gs-evento-${indice}-baixo`}
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-label={`Descer o evento ${indice + 1}`}
                                                disabled={indice === eventos.length - 1}
                                                onclick={() => void moverEvento(indice, indice + 1, 'baixo')}>
                                                <ArrowDownOutline />
                                            </button>
                                        </div>
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                                            onclick={() => removerEvento(indice)}>
                                            Remover<span class="sr-only"> {evento.name || 'evento'}</span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                            <p class="sr-only" role="status" aria-live="polite">{anuncioEvento}</p>
                        {/if}
                        <div class="gs-acesso-acoes">
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                onclick={adicionarEvento}>Acrescentar evento</button>
                        </div>
                    </fieldset>
                {/if}

                {#if entidade === 'agenda' || entidade === 'modalidade'}
                    <CampoArquivado id="gs-prog-arquivado" bind:arquivado />
                {/if}

                <div class="gs-acesso-acoes">
                    {#if editando}
                        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                    {:else}
                        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                    {/if}
                    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando}
                        aria-busy={salvando}>Salvar</button>
                </div>
            </form>
        {/if}
        </div>
        </details>
    </div>

    <DialogoConfirmacao aberto={confirmar} titulo={`Salvar ${ROTULO[entidade].toLowerCase()}`}
        mensagem={editando
            ? `Confirmar as alterações no registro ${codigo}?`
            : `Criar o registro ${codigo}?`}
        textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmar = false)}>
        {#snippet detalhe()}
            <CodigoConfirmacao id={`gs-${entidade}-codigo-confirmacao`} bind:valor={codigo}
 />
        {/snippet}
    </DialogoConfirmacao>
{/if}

<style>
    /* Campo numérico curto: o tempo limite tem no máximo 4 dígitos. */
    .gs-agenda-tempo {
        max-width: 10rem;
    }
    .gs-agenda-horarios {
        display: grid;
        gap: 0.35rem;
        padding: 0.6rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-agenda-horarios-lista {
        display: grid;
        gap: 0.2rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.9rem;
    }
    .gs-agenda-horarios-lista li {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.35rem;
    }
</style>
