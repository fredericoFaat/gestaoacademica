<script lang="ts">
    import { CalendarWeekOutline } from 'flowbite-svelte-icons';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Agenda, HorarioModalidade } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    // Acesso da programação: escolhe a agenda e entra na Edição de programação dela.
    // A programação é única por agenda, então este caminho não cria outra: abre o
    // editor com os dias e eventos já gravados (AGENTS.md §12 e §16).
    let { config, aoAbrir }: {
        config: ConfigApp;
        /** Abre a Edição de programação já na agenda escolhida. */
        aoAbrir: (agendaid: number) => void;
    } = $props();

    let agendas = $state<Agenda[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let agendaid = $state(0);
    // Filtro pelo curso acadêmico do cadastro da agenda: 0 = nenhum curso
    // escolhido (a agenda só aparece depois da escolha), -1 = sem curso.
    let cursoFiltro = $state(0);
    let cursosDasAgendas = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const agenda of agendas) {
            const id = Number(agenda.cursoid ?? 0);
            if (id > 0 && !mapa.has(id)) {
                mapa.set(id, agenda.cursonome || `#${id}`);
            }
        }
        return [...mapa].map(([id, nome]) => ({ id, nome }));
    });
    let agendasFiltradas = $derived(
        cursoFiltro === 0 ? []
            : cursoFiltro === -1 ? agendas.filter((agenda) => Number(agenda.cursoid ?? 0) <= 0)
                : agendas.filter((agenda) => Number(agenda.cursoid ?? 0) === cursoFiltro),
    );
    // Opções do seletor com o curso de cada agenda: duas agendas de mesmo
    // Título em cursos diferentes precisam ser distinguíveis na escolha.
    let opcoesAgendas = $derived(agendasFiltradas.map((agenda) => ({
        id: agenda.id,
        nome: agenda.cursonome
            ? `${agenda.title || agenda.name} — ${agenda.cursonome}`
            : (agenda.title || agenda.name),
    })));

    /**
     * Troca o filtro e limpa a agenda escolhida quando ela sai da lista ou o
     * curso volta ao estado inicial (a agenda fica escondida até a escolha).
     */
    function filtrarAgendas(valor: number): void {
        cursoFiltro = valor;
        if (valor === 0) {
            agendaid = 0;
            return;
        }
        const permitidas = new Set(agendas
            .filter((agenda) => valor === -1
                ? Number(agenda.cursoid ?? 0) <= 0
                : Number(agenda.cursoid ?? 0) === valor)
            .map((agenda) => agenda.id));
        if (!permitidas.has(agendaid)) {
            agendaid = 0;
        }
    }

    onMount(async () => {
        const r = await operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[];
            agendaseditaveis: number[] }>(
            config.apiUrl, config.sesskey, 'programacao_listar',
        );
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // O Acesso só oferece a agenda que ele pode preencher: substituir uma
        // programação já gravada é ato de gestão (§14).
        const permitidas = new Set(r.agendaseditaveis ?? []);
        agendas = r.agendas.filter((agenda) => permitidas.has(agenda.id));
    });

    /** Escolher a agenda entra na edição da programação dela. */
    function escolher(evento: Event & { currentTarget: HTMLSelectElement }): void {
        const agenda = Number(evento.currentTarget.value);
        if (agenda > 0) {
            aoAbrir(agenda);
        }
    }
</script>

<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true">
            <CalendarWeekOutline />
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Abrir programação</h3>
            <p class="sys-muted">
                Escolha a agenda para editar a programação dela no calendário.
            </p>
        </div>
    </header>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if agendas.length === 0}
        <p class="sys-vazio">
            Nenhuma agenda disponível para preencher. A programação de uma agenda que já tem
            dias e eventos é alterada pela gestão.
        </p>
    {:else}
        <div class="gs-acesso-form">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Agenda
                </legend>
                <p class="sys-muted">
                    Cada agenda tem uma única programação: ao escolher a agenda, a edição abre com os
                    dias e eventos já gravados — salvar atualiza essa programação, não cria outra.
                </p>
                <label class="sys-label" for="gs-acesso-programacao-curso">Curso</label>
                <select id="gs-acesso-programacao-curso" class="sys-selecao" value={cursoFiltro}
                    onchange={(evento) => filtrarAgendas(Number(evento.currentTarget.value))}>
                    <option value={0}>Selecione o curso…</option>
                    <option value={-1}>Sem curso</option>
                    {#each cursosDasAgendas as curso (curso.id)}
                        <option value={curso.id}>{curso.nome}</option>
                    {/each}
                </select>
                <p class="sys-muted">Escolha o curso para ver as agendas da programação.</p>
                {#if cursoFiltro === 0}
                    <p class="sys-vazio">Selecione o curso para ver as agendas da programação.</p>
                {:else if agendasFiltradas.length === 0}
                    <p class="sys-vazio">Nenhuma agenda disponível para este curso.</p>
                {:else}
                    <select id="gs-acesso-programacao-agenda" class="sys-selecao" required
                        aria-label="Agenda da programação" bind:value={agendaid}
                        onchange={escolher}>
                        <option value={0}>Selecione a agenda…</option>
                        {#each opcoesAgendas as agenda (agenda.id)}
                            <option value={agenda.id}>{agenda.nome}</option>
                        {/each}
                    </select>
                    <p class="sys-muted">
                        Ao selecionar, o calendário abre com os eventos existentes. Clique em um dia para
                        ver os eventos e editar nome, horário e unidades didáticas.
                    </p>
                {/if}
            </fieldset>
        </div>
    {/if}
</div>
