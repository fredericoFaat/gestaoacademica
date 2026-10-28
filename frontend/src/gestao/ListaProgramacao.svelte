<script lang="ts">
    import { untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import BotaoExportar from './BotaoExportar.svelte';
    import type { Agenda, EntidadeCsv, EntidadeProgramacao, HorarioModelo, Programacao, RegistroProgramacao, TipoAgenda } from './types';

    let {
        config,
        entidade,
        versao = 0,
        aoEditar,
        aoErro,
        aoSucesso,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProgramacao;
        versao?: number;
        aoEditar: (registro: RegistroProgramacao) => void;
        aoErro: (mensagem: string) => void;
        aoSucesso: (mensagem: string) => void;
        aoDetalhar: (registro: RegistroProgramacao, gatilho: HTMLElement) => void;
    } = $props();

    const ROTULO: Record<EntidadeProgramacao, string> = {
        tipo: 'Tipo de agenda',
        agenda: 'Agenda',
        modelo: 'Modelo de horário',
        programacao: 'Programação',
    };

    // A etapa "tipo" da tela chama-se "agenda_tipo" no CSV, e "modelo" é "horario_modelo".
    const CSV: Record<EntidadeProgramacao, EntidadeCsv> = {
        tipo: 'agenda_tipo',
        agenda: 'agenda',
        modelo: 'horario_modelo',
        programacao: 'programacao',
    };

    let tipos = $state<TipoAgenda[]>([]);
    let agendas = $state<Agenda[]>([]);
    let modelos = $state<HorarioModelo[]>([]);
    let programacoes = $state<Programacao[]>([]);
    let carregando = $state(true);
    let paraExcluir = $state<RegistroProgramacao | null>(null);
    let geracao = 0;

    async function carregar(): Promise<void> {
        const minha = ++geracao;
        carregando = true;
        const r = await operationApi<{
            tipos: TipoAgenda[];
            agendas: Agenda[];
            modelos: HorarioModelo[];
            programacoes: Programacao[];
        }>(config.apiUrl, config.sesskey, 'programacao_listar');
        if (minha !== geracao) return;
        carregando = false;
        if (r.ok) {
            tipos = r.tipos;
            agendas = r.agendas;
            modelos = r.modelos;
            programacoes = r.programacoes;
        } else {
            aoErro(r.error);
        }
    }

    async function excluir(): Promise<void> {
        const alvo = paraExcluir;
        paraExcluir = null;
        if (!alvo) return;
        const r = await operationApi(config.apiUrl, config.sesskey, 'programacao_excluir', {
            entidade: alvo.entidade,
            id: alvo.id,
        });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        // `aoSucesso` sobe ao App, que incrementa 'versao' e dispara a recarga
        // pelo $effect: chamar carregar() aqui repetiria a requisição.
        aoSucesso(`${ROTULO[alvo.entidade]} excluído.`);
    }

    $effect(() => {
        void versao;
        untrack(carregar);
    });
</script>

<div aria-busy={carregando}>
    <BotaoExportar {config} entidade={CSV[entidade]} {aoErro} />
    {#if carregando}
        <p class="sys-muted" role="status">Carregando…</p>
    {:else if entidade === 'tipo'}
        {#if tipos.length === 0}
            <p class="sys-vazio">Nenhum tipo de agenda cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Tipo de agenda">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Descrição</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each tipos as tipo (tipo.id)}
                            <tr>
                                <td>{tipo.name}</td>
                                <td>{tipo.code}</td>
                                <td>{tipo.description || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(tipo)}>
                                        Editar<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(tipo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = tipo)}>
                                        Excluir<span class="sr-only"> {tipo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'agenda'}
        {#if agendas.length === 0}
            <p class="sys-vazio">Nenhuma agenda cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Agenda">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Tipo de agenda</th>
                            <th scope="col">Código</th>
                            <th scope="col">Descrição</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each agendas as agenda (agenda.id)}
                            <tr>
                                <td>{agenda.name}</td>
                                <td>
                                    {agenda.tiponome || SEM_DATA}
                                    {#if agenda.tipocode}<span class="sys-muted">{agenda.tipocode}</span>{/if}
                                </td>
                                <td>{agenda.code}</td>
                                <td>{agenda.description || SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(agenda)}>
                                        Editar<span class="sr-only"> {agenda.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(agenda, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {agenda.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = agenda)}>
                                        Excluir<span class="sr-only"> {agenda.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else if entidade === 'modelo'}
        {#if modelos.length === 0}
            <p class="sys-vazio">Nenhum modelo de horário cadastrado.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Modelo de horário">
                    <thead>
                        <tr>
                            <th scope="col">Nome</th>
                            <th scope="col">Código</th>
                            <th scope="col">Eventos</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each modelos as modelo (modelo.id)}
                            <tr>
                                <td>{modelo.name}</td>
                                <td>{modelo.code}</td>
                                <td>{modelo.eventos.length > 0
                                    ? modelo.eventos.map((evento) => `${evento.name} (${evento.starttime}–${evento.endtime})`).join(', ')
                                    : SEM_DATA}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(modelo)}>
                                        Editar<span class="sr-only"> {modelo.name}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(modelo, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {modelo.name}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = modelo)}>
                                        Excluir<span class="sr-only"> {modelo.name}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {:else}
        {#if programacoes.length === 0}
            <p class="sys-vazio">Nenhuma programação cadastrada.</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Cadastrados: Programação">
                    <thead>
                        <tr>
                            <th scope="col">Agenda</th>
                            <th scope="col">Modelo de horários</th>
                            <th scope="col">Dias</th>
                            <th scope="col"><span class="sys-muted">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each programacoes as programacao (programacao.id)}
                            <tr>
                                <td>
                                    {programacao.agendanome || SEM_DATA}
                                    <span class="sys-muted">{programacao.agendacode}</span>
                                </td>
                                <td>
                                    {programacao.modelonome || SEM_DATA}
                                    <span class="sys-muted">{programacao.modelocode}</span>
                                </td>
                                <td>{programacao.totaldias}</td>
                                <td class="gs-acoes">
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary sys-btn-xs"
                                        onclick={() => aoEditar(programacao)}>
                                        Editar<span class="sr-only"> {programacao.agendanome}</span>
                                    </button>
                                    {#if config.podeGerir === true}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                        onclick={(e) => aoDetalhar(programacao, e.currentTarget as HTMLElement)}>
                                        Detalhes<span class="sr-only"> {programacao.agendanome}</span>
                                    </button>
                                    {/if}
                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-xs"
                                        onclick={() => (paraExcluir = programacao)}>
                                        Excluir<span class="sr-only"> {programacao.agendanome}</span>
                                    </button>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    {/if}
</div>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo={paraExcluir ? `Excluir ${ROTULO[paraExcluir.entidade].toLowerCase()}` : 'Excluir registro'}
    mensagem={paraExcluir
        ? `Excluir "${paraExcluir.name}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`
        : ''}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
