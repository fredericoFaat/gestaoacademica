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
                <select id="gs-acesso-programacao-agenda" class="sys-selecao" required
                    aria-label="Agenda da programação" bind:value={agendaid}
                    onchange={escolher}>
                    <option value={0}>Selecione a agenda…</option>
                    {#each agendas as agenda (agenda.id)}
                        <option value={agenda.id}>{agenda.title || agenda.name}</option>
                    {/each}
                </select>
                <p class="sys-muted">
                    Ao selecionar, o calendário abre com os eventos existentes. Clique em um dia para
                    ver os eventos e editar nome, horário e unidades didáticas.
                </p>
            </fieldset>
        </div>
    {/if}
</div>
