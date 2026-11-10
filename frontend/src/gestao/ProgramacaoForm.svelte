<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ProgramacaoCalendario from './ProgramacaoCalendario.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { CalendarPlusOutline, ChevronDownOutline, ClockOutline } from 'flowbite-svelte-icons';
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
        agenda: 'Cadastre a agenda que agrupa os dias e os eventos da programação.',
        modalidade: 'Cadastre a modalidade de horário que a agenda herda para criar os eventos do dia.',
        programacao: 'Monte os dias e os eventos da programação da agenda.',
    };

    // Agenda e modalidade de horário não têm campo Nome: o código gerado é o rótulo
    // do registro e o servidor o grava em `name`.
    let codigo = $state('');
    let descricao = $state('');
    // Curso acadêmico cadastrado no plugin: a relação é opcional e identifica a
    // agenda pelo curso da Gestão (não pelo curso do Moodle).
    let cursoid = $state(0);
    let cursos = $state<{ id: number; title: string; sigla: string }[]>([]);
    // Modalidade de horário da agenda: a programação herda dela os tempos usados
    // para criar os eventos do dia (AGENTS.md §16).
    let modalidadeid = $state(0);
    let modalidades = $state<{ id: number; title: string }[]>([]);
    let eventos = $state<HorarioModalidadeEvento[]>([]);
    let carregando = $state(false);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(Number((registro as { id?: number } | null)?.id ?? 0) > 0);
    let ehModalidade = $derived(entidade === 'modalidade');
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
            cursos: { id: number; title: string; sigla: string }[];
            modalidades: { id: number; title: string }[];
        }>(config.apiUrl, config.sesskey, 'programacao_listar');
        if (r.ok) {
            cursos = r.cursos ?? [];
            modalidades = r.modalidades ?? [];
        }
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
                if (atual.entidade === 'agenda') {
                    cursoid = Number((atual as { cursoid?: number }).cursoid ?? 0);
                    modalidadeid = Number((atual as { modalidadeid?: number }).modalidadeid ?? 0);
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
            await atualizarCodigo();
        }
    }

    function limpar(): void {
        codigo = '';
        descricao = '';
        cursoid = 0;
        modalidadeid = 0;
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
                <p class="sys-muted">
                    {editando ? `Ajuste os dados de “${codigo}”.` : AJUDA[entidade]}
                </p>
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
            <Alerta tom="erro" papel="status">
                <strong>Editando:</strong> as alterações substituem o registro atual.
            </Alerta>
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
                        <p class="sys-muted">A descrição é opcional e ajuda a identificar a agenda.</p>
                        <label class="sys-label" for="gs-agenda-descricao">Descrição</label>
                        <textarea id="gs-agenda-descricao" class="sys-area-texto" rows="4"
                            bind:value={descricao}></textarea>

                        <label class="sys-label" for="gs-agenda-curso">Curso</label>
                        <select id="gs-agenda-curso" class="sys-selecao" bind:value={cursoid}>
                            <option value={0}>Sem curso</option>
                            {#each cursos as curso (curso.id)}
                                <option value={curso.id}>{curso.title}{curso.sigla ? ` (${curso.sigla})` : ''}</option>
                            {/each}
                        </select>
                        <p class="sys-muted">Relaciona a agenda ao curso acadêmico cadastrado no plugin (opcional).</p>

                        <label class="sys-label" for="gs-agenda-modalidade">Modalidade de horário</label>
                        <select id="gs-agenda-modalidade" class="sys-selecao" bind:value={modalidadeid}
                            disabled={modalidades.length === 0}>
                            <option value={0}>Selecione…</option>
                            {#each modalidades as modalidade (modalidade.id)}
                                <option value={modalidade.id}>{modalidade.title}</option>
                            {/each}
                        </select>
                        <p class="sys-muted">
                            A programação herda desta modalidade os tempos usados para criar os eventos do dia.
                        </p>
                    </fieldset>
                {/if}

                {#if ehModalidade}
                    <fieldset class="gs-acesso-bloco">
                        <legend class="gs-acesso-legenda">
                            <span class="gs-acesso-numero" aria-hidden="true">1</span> Eventos da modalidade
                        </legend>
                        <p class="sys-muted">Informe o nome, o início e o término de cada evento.</p>
                        <div class="gs-eventos-cabecalho">
                            <span class="sys-label">Eventos</span>
                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm"
                                onclick={adicionarEvento}>Adicionar evento</button>
                        </div>
                        {#if eventos.length === 0}
                            <p class="sys-vazio">Nenhum evento na modalidade.</p>
                        {:else}
                            <ul class="gs-eventos-lista">
                                {#each eventos as evento, indice (indice)}
                                    <li class="gs-evento-linha">
                                        <label class="sys-label" for={`gs-evento-nome-${indice}`}>Evento</label>
                                        <input id={`gs-evento-nome-${indice}`} class="sys-campo" type="text"
                                            maxlength="255" placeholder="Nome do evento" bind:value={evento.name} />
                                        <label class="sys-label" for={`gs-evento-inicio-${indice}`}>Início</label>
                                        <input id={`gs-evento-inicio-${indice}`} class="sys-campo" type="time"
                                            bind:value={evento.starttime} />
                                        <label class="sys-label" for={`gs-evento-fim-${indice}`}>Término</label>
                                        <input id={`gs-evento-fim-${indice}`} class="sys-campo" type="time"
                                            bind:value={evento.endtime} />
                                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                                            onclick={() => removerEvento(indice)}>
                                            Remover<span class="sr-only"> {evento.name || 'evento'}</span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </fieldset>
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
                ajuda={`Gerado automaticamente como ${PREFIXO[entidade].trim()} + 4 números.`} />
        {/snippet}
    </DialogoConfirmacao>
{/if}

<style>
    .gs-eventos-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .gs-eventos-lista {
        display: grid;
        gap: 0.6rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }
    .gs-evento-linha {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(9rem, 1fr));
        align-items: end;
        gap: 0.5rem;
        padding: 0.6rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
    }
</style>
