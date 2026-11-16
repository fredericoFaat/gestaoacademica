<script lang="ts">
    /**
     * Diário de rotina (§11): duplicado do diário de instrução, sem eventos da
     * programação nem discentes.
     *
     * O diário escolhe a modalidade de fluxo (com o acompanhante quando ela é
     * "Fora do fluxo"), o curso acadêmico e traz uma lista de **registros**: cada
     * um com a data, a descrição, uma legenda da modalidade de legenda
     * **Registros de rotina** e, opcionalmente, a turma do curso, as subturmas
     * dela e as unidades didáticas do currículo da turma no curso. O discente
     * recebe do servidor só as turmas de que faz parte (`rotina_dados`).
     */
    import { CalendarEditOutline, ChevronDownOutline, PlusOutline } from 'flowbite-svelte-icons';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { hojeInputData } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalheRotina, Opcao, TipoFluxo } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAcompanhante from './SeletorAcompanhante.svelte';
    import { foraDoFluxo as modalidadeForaDoFluxo } from '../lib/publicacao';

    type CursoRotina = Opcao & { sigla: string; turmas: Opcao[] };
    type LegendaRotina = { id: number; title: string; sigla: string; description: string };
    type OpcoesTurma = { subturmas: Opcao[]; unidades: (Opcao & { sigla?: string })[] };
    /** Registro em edição na tela (a chave só identifica a linha). */
    type RegistroForm = {
        chave: number;
        data: string;
        descricao: string;
        legendaid: number;
        turmaid: number;
        subturmaids: number[];
        unidadeids: number[];
    };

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
        /** Diário carregado pela lista: o formulário abre em edição. */
        registro?: DetalheRotina | null;
        aoCancelar?: () => void;
    } = $props();

    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    let codigo = $state('');
    let tipos = $state<TipoFluxo[]>([]);
    let cursos = $state<CursoRotina[]>([]);
    let legendas = $state<LegendaRotina[]>([]);
    // Título da modalidade de legenda encontrada ('' = não existe).
    let categoria = $state('');
    // Discente: o servidor já recortou as turmas às dele.
    let restrito = $state(false);
    let tipoid = $state(0);
    let acompanhanteid = $state(0);
    let cursoid = $state(0);
    let proximaChave = 1;
    let registros = $state<RegistroForm[]>([]);
    // Subturmas e unidades por turma, lidas sob demanda (chave `curso|turma`).
    let opcoes = $state<Record<string, OpcoesTurma>>({});

    let editandoId = $derived(registro?.id ?? 0);
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    let foraDoFluxo = $derived(!registro && modalidadeForaDoFluxo(tipoSelecionado));
    let cursoSelecionado = $derived(cursos.find((curso) => curso.id === cursoid) ?? null);
    let opcoesLegenda = $derived(legendas.map((legenda) => ({
        id: legenda.id,
        nome: legenda.sigla ? `${legenda.title} — ${legenda.sigla}` : legenda.title,
    })));

    /** Linha nova, já com a data de hoje. */
    function novoRegistro(): RegistroForm {
        return {
            chave: proximaChave++, data: hojeInputData(), descricao: '', legendaid: 0,
            turmaid: 0, subturmaids: [], unidadeids: [],
        };
    }

    onMount(async () => {
        const [d, c] = await Promise.all([
            operationApi<{
                cursos: CursoRotina[]; tipos: TipoFluxo[]; legendas: LegendaRotina[];
                categoria: string; restrito: boolean;
            }>(config.apiUrl, config.sesskey, 'rotina_dados'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'rotina_proximo_codigo'),
        ]);
        carregando = false;
        if (!d.ok) {
            erro = d.error;
            return;
        }
        cursos = d.cursos.map((curso) => ({
            ...curso,
            id: Number(curso.id),
            turmas: curso.turmas.map((turma) => ({ id: Number(turma.id), nome: turma.nome })),
        }));
        tipos = d.tipos.map((tipo) => ({ ...tipo, id: Number(tipo.id) }));
        legendas = d.legendas.map((legenda) => ({ ...legenda, id: Number(legenda.id) }));
        categoria = d.categoria;
        restrito = d.restrito;
        if (registro) {
            codigo = registro.title;
            tipoid = Number(registro.tipoid);
            cursoid = Number(registro.cursoid);
            registros = registro.registros.map((item) => ({
                chave: proximaChave++,
                data: item.datacalendario,
                descricao: item.descricao,
                legendaid: Number(item.legendaid),
                turmaid: Number(item.turmaid),
                subturmaids: item.subturmaids.map(Number),
                unidadeids: item.unidadeids.map(Number),
            }));
            for (const item of registros) {
                if (item.turmaid > 0) void carregarOpcoes(item.turmaid);
            }
        } else {
            if (c?.ok) codigo = c.codigo;
            registros = [novoRegistro()];
        }
    });

    /** Subturmas e unidades didáticas da turma no curso escolhido (com cache). */
    async function carregarOpcoes(turmaid: number): Promise<void> {
        const chave = `${cursoid}|${turmaid}`;
        if (opcoes[chave]) return;
        const r = await operationApi<OpcoesTurma>(config.apiUrl, config.sesskey, 'rotina_opcoes_turma',
            { cursoid, turmaid });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        opcoes = {
            ...opcoes,
            [chave]: {
                subturmas: r.subturmas.map((s) => ({ id: Number(s.id), nome: s.nome })),
                unidades: r.unidades.map((u) => ({
                    id: Number(u.id), nome: u.sigla && u.sigla !== u.nome ? `${u.nome} (${u.sigla})` : u.nome,
                })),
            },
        };
    }

    function opcoesDe(item: RegistroForm): OpcoesTurma {
        return opcoes[`${cursoid}|${item.turmaid}`] ?? { subturmas: [], unidades: [] };
    }

    /** Trocar o curso limpa as turmas dos registros: elas são do curso anterior. */
    function trocarCurso(id: number): void {
        cursoid = id;
        registros = registros.map((item) => ({ ...item, turmaid: 0, subturmaids: [], unidadeids: [] }));
    }

    /** Trocar a turma limpa as subturmas e as unidades (vêm dela) e lê as novas. */
    function trocarTurma(item: RegistroForm, turmaid: number): void {
        item.turmaid = turmaid;
        item.subturmaids = [];
        item.unidadeids = [];
        if (turmaid > 0) void carregarOpcoes(turmaid);
    }

    function acrescentar(): void {
        registros = [...registros, novoRegistro()];
    }

    function remover(chave: number): void {
        registros = registros.filter((item) => item.chave !== chave);
    }

    /** Valida o que o navegador não confere e abre a confirmação (§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!categoria) {
            erro = 'A modalidade de legenda "Registros de rotina" não existe.';
            return;
        }
        if (!editandoId && !tipoid) {
            erro = 'Escolha a modalidade de fluxo.';
            return;
        }
        if (foraDoFluxo && !acompanhanteid) {
            erro = 'Selecione o usuário que acompanhará o fluxo.';
            return;
        }
        if (!cursoid) {
            erro = 'Escolha o curso acadêmico.';
            return;
        }
        if (registros.length === 0) {
            erro = 'Acrescente ao menos um registro.';
            return;
        }
        const semLegenda = registros.findIndex((item) => !item.legendaid);
        if (semLegenda >= 0) {
            erro = `Escolha a legenda do registro ${semLegenda + 1}.`;
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'rotina_salvar', {
            id: editandoId,
            title: codigo.trim(),
            tipoid,
            acompanhanteid: foraDoFluxo ? acompanhanteid : 0,
            cursoid,
            registros: registros.map((item) => ({
                data: item.data,
                descricao: item.descricao,
                legendaid: item.legendaid,
                turmaid: item.turmaid,
                subturmaids: item.turmaid > 0 ? item.subturmaids : [],
                unidadeids: item.turmaid > 0 ? item.unidadeids : [],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (editandoId) {
            aoSalvo('Diário de rotina atualizado.');
            return;
        }
        aoSalvo('Diário de rotina encaminhado para a primeira tarefa do fluxo.');
        await reiniciar();
    }

    /** O drawer não fecha depois de gravar (§12): o formulário volta ao início. */
    async function reiniciar(): Promise<void> {
        erro = '';
        tipoid = 0;
        acompanhanteid = 0;
        cursoid = 0;
        registros = [novoRegistro()];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'rotina_proximo_codigo');
        if (c.ok) codigo = c.codigo;
        else aoErro(c.error);
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><CalendarEditOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-rt-titulo">{editandoId ? 'Editar: Diário de rotina' : 'Diário de rotina'}</h3>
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
    {:else if !categoria}
        <!-- Sem a modalidade de legenda não há o que escolher nos registros. -->
        <Alerta tom="aviso" papel="status">
            A modalidade de legenda <strong>Registros de rotina</strong> não existe. Cadastre-a em
            <strong>Modalidade de legenda</strong> (e as legendas dela) antes de montar o diário de rotina.
        </Alerta>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre uma <strong>modalidade de fluxo</strong> marcada para <strong>Diário de rotina</strong>
            antes de montar o diário.
        </p>
    {:else}
        {#if legendas.length === 0}
            <Alerta tom="aviso" papel="status">
                Nenhuma legenda cadastrada na modalidade de legenda <strong>{categoria}</strong>.
                Cadastre as legendas antes de montar o diário de rotina.
            </Alerta>
        {/if}
        <form class="gs-acesso-form" aria-labelledby="gs-rt-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados do diário
                </legend>
                <label class="sys-label" for="gs-rt-tipo">Modalidade de fluxo</label>
                <select id="gs-rt-tipo" class="sys-selecao" required bind:value={tipoid} disabled={editandoId > 0}>
                    <option value={0}>Selecione a modalidade de fluxo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.title}</option>
                    {/each}
                </select>
                {#if editandoId}
                    <p class="sys-muted">O fluxo já copiado é preservado na edição.</p>
                {/if}
                {#if tipoSelecionado && (tipoSelecionado.tarefas ?? []).length > 0}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
                <SeletorAcompanhante {config} ativo={foraDoFluxo} bind:acompanhanteid />

                <label class="sys-label" for="gs-rt-curso">Curso acadêmico</label>
                <select id="gs-rt-curso" class="sys-selecao" required value={cursoid}
                    onchange={(evento) => trocarCurso(Number(evento.currentTarget.value))}>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.nome}</option>
                    {/each}
                </select>
                {#if cursos.length === 0}
                    <p class="sys-muted">
                        {restrito
                            ? 'Você não faz parte de nenhuma turma vinculada a um curso acadêmico.'
                            : 'Nenhum curso acadêmico tem turma vinculada.'}
                    </p>
                {:else if restrito}
                    <p class="sys-muted">Como discente, você vê só as turmas de que faz parte.</p>
                {/if}
            </fieldset>

            {#if cursoid > 0}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Registros ({registros.length})
                </legend>
                <ol class="gs-rt-registros">
                    {#each registros as item, indice (item.chave)}
                        <li class="gs-rt-registro">
                            <p class="gs-acesso-fluxo-titulo">Registro {indice + 1}</p>
                            <div class="gs-rt-linha">
                                <div class="gs-rt-campo">
                                    <label class="sys-label" for={`gs-rt-data-${item.chave}`}>Data</label>
                                    <input id={`gs-rt-data-${item.chave}`} class="sys-campo" type="date" required
                                        bind:value={item.data} />
                                </div>
                                <div class="gs-rt-campo gs-rt-campo-largo">
                                    <label class="sys-label" for={`gs-rt-legenda-${item.chave}`}>
                                        Legenda ({categoria})
                                    </label>
                                    <select id={`gs-rt-legenda-${item.chave}`} class="sys-selecao" required
                                        bind:value={item.legendaid}>
                                        <option value={0}>Selecione a legenda…</option>
                                        {#each opcoesLegenda as legenda (legenda.id)}
                                            <option value={legenda.id}>{legenda.nome}</option>
                                        {/each}
                                    </select>
                                </div>
                            </div>
                            <label class="sys-label" for={`gs-rt-descricao-${item.chave}`}>Descrição</label>
                            <textarea id={`gs-rt-descricao-${item.chave}`} class="sys-area-texto" rows="3" required
                                bind:value={item.descricao}></textarea>

                            <label class="sys-label" for={`gs-rt-turma-${item.chave}`}>Turma (opcional)</label>
                            <select id={`gs-rt-turma-${item.chave}`} class="sys-selecao" value={item.turmaid}
                                onchange={(evento) => trocarTurma(item, Number(evento.currentTarget.value))}>
                                <option value={0}>Sem turma</option>
                                {#each cursoSelecionado?.turmas ?? [] as turma (turma.id)}
                                    <option value={turma.id}>{turma.nome}</option>
                                {/each}
                            </select>
                            {#if item.turmaid > 0}
                                <MultiSelect rotulo="Subturmas da turma (opcional)" opcoes={opcoesDe(item).subturmas}
                                    bind:selecionados={item.subturmaids} textoVazio="A turma não tem subturmas." />
                                <MultiSelect rotulo="Unidades didáticas do currículo da turma (opcional)"
                                    opcoes={opcoesDe(item).unidades} bind:selecionados={item.unidadeids}
                                    textoVazio="Nenhuma unidade didática no currículo da turma neste curso." />
                            {/if}
                            <div class="gs-rt-remover">
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                                    onclick={() => remover(item.chave)} disabled={registros.length === 1}>
                                    Remover registro<span class="sr-only"> {indice + 1}</span>
                                </button>
                            </div>
                        </li>
                    {/each}
                </ol>
                <div>
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={acrescentar}>
                        <PlusOutline /> Acrescentar registro
                    </button>
                </div>
            </fieldset>

            <div class="gs-acesso-acoes">
                {#if editandoId && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={() => void reiniciar()}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || legendas.length === 0} aria-busy={salvando}>
                    {editandoId ? 'Salvar diário' : 'Encaminhar diário'}
                </button>
            </div>
            {/if}
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao aberto={confirmar}
    titulo={editandoId ? 'Atualizar diário de rotina' : 'Encaminhar diário de rotina'}
    mensagem={editandoId
        ? `Atualizar o diário de rotina com ${registros.length} registro(s)? O fluxo já copiado é preservado e a ação será registrada no histórico de auditoria.`
        : `Encaminhar o diário de rotina, com ${registros.length} registro(s), ao fluxo da modalidade escolhida? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={editandoId ? 'Atualizar' : 'Encaminhar'}
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)}>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-rt-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Diário_de_rotina_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-rt-registros {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.75rem;
    }
    .gs-rt-registro {
        display: grid;
        gap: 0.5rem;
        padding: 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-rt-linha {
        display: grid;
        grid-template-columns: minmax(10rem, 12rem) minmax(0, 1fr);
        gap: 0.6rem;
    }
    .gs-rt-campo {
        display: grid;
        gap: 0.35rem;
        min-width: 0;
    }
    .gs-rt-remover {
        display: flex;
        justify-content: flex-end;
    }
    @media (max-width: 600px) {
        .gs-rt-linha {
            grid-template-columns: 1fr;
        }
    }
</style>
