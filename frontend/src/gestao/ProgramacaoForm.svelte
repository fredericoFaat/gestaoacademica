<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaProgramacao from './ListaProgramacao.svelte';
    import ProgramacaoCalendario from './ProgramacaoCalendario.svelte';
    import type {
        Agenda,
        DetalheProgramacao,
        EntidadeProgramacao,
        HorarioModelo,
        HorarioModeloEvento,
        RegistroProgramacao,
        TipoAgenda,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProgramacao;
        registro?: RegistroProgramacao | DetalheProgramacao | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de cadastrados (§13). */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroProgramacao) => void;
        aoDetalhar: (registro: RegistroProgramacao, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de criar, editar ou excluir um registro.
    let versaoListas = $state(0);

    const PREFIXO: Record<string, string> = { tipo: 'TAGD', agenda: 'AGDA', modelo: 'MHRO' };
    const ROTULO: Record<EntidadeProgramacao, string> = {
        tipo: 'Tipo de agenda',
        agenda: 'Agenda',
        modelo: 'Modelo de horário',
        programacao: 'Programação',
    };

    // Título da etapa: a de programação é a edição do calendário da agenda, não um
    // cadastro novo chamado "Programação".
    const TITULO: Record<EntidadeProgramacao, string> = {
        ...ROTULO,
        programacao: 'Edição de programação',
    };

    // Título do bloco de cadastrados que fica no fim de cada etapa.
    const LISTA: Record<EntidadeProgramacao, string> = {
        tipo: 'Tipos de agenda cadastrados',
        agenda: 'Agendas cadastradas',
        modelo: 'Modelos de horário cadastrados',
        programacao: 'Programações cadastradas',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let eventos = $state<HorarioModeloEvento[]>([]);
    // A agenda é sempre de um tipo de agenda: o dropdown vem da etapa Tipo.
    let tipos = $state<TipoAgenda[]>([]);
    let tipoid = $state(0);
    let carregando = $state(false);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(Number((registro as { id?: number } | null)?.id ?? 0) > 0);
    let ehModelo = $derived(entidade === 'modelo');
    let ehAgenda = $derived(entidade === 'agenda');

    /** Carrega os tipos de agenda para o dropdown (a etapa Tipo é o catálogo). */
    async function carregarTipos(): Promise<void> {
        const r = await operationApi<{ tipos: TipoAgenda[] }>(
            config.apiUrl, config.sesskey, 'programacao_listar', {},
        );
        if (r.ok) {
            tipos = r.tipos;
        } else {
            erro = r.error;
        }
    }

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Busca o próximo código do tipo, agenda ou modelo, sempre gerado no servidor. */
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

    onMount(() => {
        if (entidade === 'programacao') {
            carregando = false;
            return;
        }
        const atual = registro as RegistroProgramacao | null;
        const preencher = async (): Promise<void> => {
            // Os tipos precisam existir antes de a agenda vincular o valor do select.
            if (ehAgenda) {
                await carregarTipos();
            }
            if (atual && atual.entidade === entidade) {
                nome = atual.name;
                codigo = atual.code;
                descricao = atual.description ?? '';
                if (entidade === 'agenda') {
                    tipoid = (atual as Agenda).tipoid ?? 0;
                }
                if (entidade === 'modelo') {
                    eventos = (atual as HorarioModelo).eventos.map((evento) => ({ ...evento }));
                }
                return;
            }
            await atualizarCodigo();
        };
        void preencher();
    });

    /** Inclui uma linha de evento no modelo de horário. */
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
        if (nome.trim() === '') {
            erro = 'Informe o nome.';
            return;
        }
        if (entidade !== 'programacao' && codigo.trim() === '') {
            erro = 'Informe o código.';
            return;
        }
        if (ehAgenda && tipoid <= 0) {
            erro = 'Selecione o tipo da agenda.';
            return;
        }
        if (ehModelo) {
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
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao.trim(),
        };
        if (editando) dados.id = (registro as { id: number }).id;
        if (ehAgenda) dados.tipoid = Number(tipoid);
        if (ehModelo) {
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
        // A lista embutida no fim da etapa recarrega sem trocar de tela.
        versaoListas++;
        aoSalvo(`${ROTULO[entidade]} ${editando ? 'atualizado' : 'criado'}.`);
        if (!editando) {
            nome = '';
            descricao = '';
            eventos = [];
            if (ehAgenda) tipoid = 0;
            await atualizarCodigo();
        }
    }

    /** Excluir/criar recarrega a lista embutida e avisa pelo toast do app. */
    function sucessoLista(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    function cancelar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        eventos = [];
        if (ehAgenda) tipoid = 0;
        aoCancelar?.();
    }
</script>

{#if entidade === 'programacao'}
    <ProgramacaoCalendario {config} registro={registro as DetalheProgramacao | null}
        aoSalvo={sucessoLista} />
{:else}
    <div class="gs-form">
        <h3 class="gs-passo-titulo">{editando ? `Editar: ${TITULO[entidade]}` : `Novo: ${TITULO[entidade]}`}</h3>

        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else}
            <form class="gs-campos" onsubmit={pedirConfirmacao}>
                <label class="sys-label" for={`gs-${entidade}-nome`}>Nome</label>
                <input id={`gs-${entidade}-nome`} class="sys-input" type="text" required maxlength="255"
                    bind:value={nome} />

                {#if ehAgenda}
                    <label class="sys-label" for="gs-agenda-tipo">Tipo de agenda</label>
                    <select id="gs-agenda-tipo" class="sys-input" required bind:value={tipoid}>
                        <option value={0} disabled>Selecione um tipo de agenda</option>
                        {#each tipos as tipo (tipo.id)}
                            <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                        {/each}
                    </select>
                    {#if tipos.length === 0}
                        <p class="sys-muted">Nenhum tipo de agenda cadastrado: crie um na etapa Tipo de agenda.</p>
                    {/if}
                {/if}

                <label class="sys-label" for={`gs-${entidade}-codigo`}>Código</label>
                <input id={`gs-${entidade}-codigo`} class="sys-input" type="text" readonly
                    aria-describedby={`gs-${entidade}-codigo-ajuda`} bind:value={codigo} />
                <p id={`gs-${entidade}-codigo-ajuda`} class="sys-muted">
                    Gerado automaticamente como {PREFIXO[entidade]} + 4 números.
                </p>

                <label class="sys-label" for={`gs-${entidade}-descricao`}>Descrição</label>
                <textarea id={`gs-${entidade}-descricao`} class="sys-textarea" rows="4"
                    bind:value={descricao}></textarea>

                {#if ehModelo}
                    <div class="gs-eventos-modelo">
                        <div class="gs-eventos-cabecalho">
                            <span class="sys-label">Eventos do modelo</span>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm"
                                onclick={adicionarEvento}>Adicionar evento</button>
                        </div>
                        {#if eventos.length === 0}
                            <p class="sys-vazio">Nenhum evento no modelo.</p>
                        {:else}
                            <ul class="gs-eventos-lista">
                                {#each eventos as evento, indice (indice)}
                                    <li class="gs-evento-linha">
                                        <label class="sys-label" for={`gs-evento-nome-${indice}`}>Evento</label>
                                        <input id={`gs-evento-nome-${indice}`} class="sys-input" type="text"
                                            maxlength="255" placeholder="Nome do evento" bind:value={evento.name} />
                                        <label class="sys-label" for={`gs-evento-inicio-${indice}`}>Início</label>
                                        <input id={`gs-evento-inicio-${indice}`} class="sys-input" type="time"
                                            bind:value={evento.starttime} />
                                        <label class="sys-label" for={`gs-evento-fim-${indice}`}>Término</label>
                                        <input id={`gs-evento-fim-${indice}`} class="sys-input" type="time"
                                            bind:value={evento.endtime} />
                                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                                            onclick={() => removerEvento(indice)}>
                                            Remover<span class="sr-only"> {evento.name || 'evento'}</span>
                                        </button>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>
                {/if}

                <div class="gs-rodape">
                    {#if editando}
                        <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                    {/if}
                    <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando}
                        aria-busy={salvando}>Salvar</button>
                </div>
            </form>
        {/if}
    </div>

    <DialogoConfirmacao aberto={confirmar} titulo={`Salvar ${ROTULO[entidade].toLowerCase()}`}
        mensagem={editando
            ? `Confirmar as alterações em "${nome}"?`
            : `Criar o registro "${nome}" com o código ${codigo}?`}
        textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmar = false)} />
{/if}

<!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim do
     próprio formulário, com Exportar CSV, Detalhes, Editar e Excluir. -->
<section class="gs-cadastrados-embutidos" aria-label={LISTA[entidade]}>
    <hr class="gs-divisor" />
    <h4 class="gs-passo-subtitulo">{LISTA[entidade]}</h4>
    <ListaProgramacao {config} {entidade} versao={versaoListas}
        {aoEditar} {aoErro} aoSucesso={sucessoLista} {aoDetalhar} />
</section>

<style>
    .gs-eventos-modelo {
        display: grid;
        gap: 0.5rem;
        border-top: 1px solid var(--color-base-300);
        padding-top: 0.75rem;
    }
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
