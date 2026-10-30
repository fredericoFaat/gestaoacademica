<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Agenda, HorarioModalidade } from './types';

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
        const r = await operationApi<{ agendas: Agenda[]; modalidades: HorarioModalidade[] }>(
            config.apiUrl, config.sesskey, 'programacao_listar',
        );
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        agendas = r.agendas;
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
            <svg viewBox="0 0 24 24" focusable="false">
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M16 2v4" /><path d="M8 2v4" /><path d="M3 10h18" />
                <path d="M8 14h.01" /><path d="M12 14h.01" /><path d="M16 14h.01" />
                <path d="M8 18h.01" /><path d="M12 18h.01" /><path d="M16 18h.01" />
            </svg>
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Abrir programação</h3>
            <p class="sys-muted">
                Escolha a agenda para editar a programação dela no calendário.
            </p>
        </div>
        <ul class="gs-acesso-selos" aria-label="Como funciona">
            <li>Rápido</li>
            <li>Fácil</li>
            <li>Seguro</li>
        </ul>
    </header>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if agendas.length === 0}
        <p class="sys-vazio">
            Cadastre ao menos uma agenda na etapa <strong>Agenda</strong> para poder abrir a
            programação.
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
                <select id="gs-acesso-programacao-agenda" class="sys-select" required
                    aria-label="Agenda da programação" bind:value={agendaid}
                    onchange={escolher}>
                    <option value={0}>Selecione a agenda…</option>
                    {#each agendas as agenda (agenda.id)}
                        <option value={agenda.id}>{agenda.code || agenda.name}</option>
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
