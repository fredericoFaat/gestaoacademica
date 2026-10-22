<script lang="ts">
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalheRegistro, Registro, TipoCadastro } from './types';

    // Somente leitura (§12): recebe apenas detalhe, textos e aoFechar. Sem editar ou excluir.
    let {
        config,
        tipo,
        registro,
        aoFechar,
    }: {
        config: ConfigApp;
        tipo: TipoCadastro;
        registro: Registro;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRegistro | null>(null);
    let erro = $state('');

    onMount(async () => {
        const resposta = await operationApi<{ registro: DetalheRegistro }>(
            config.apiUrl, config.sesskey, 'detalhar', { tipo, id: registro.id },
        );
        if (resposta.ok) {
            detalhe = resposta.registro;
        } else {
            erro = resposta.error;
        }
        await tick();
        painel?.focus();
    });

    /**
     * Esc fecha o detalhe (camada acima do drawer). Se um <dialog> nativo estiver
     * aberto, ele é a camada de cima e cuida do próprio Esc.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || document.querySelector('dialog[open]')) return;
        aoFechar();
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-detalhe-titulo">{registro.name}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>

    <div class="sys-drawer-corpo gs-detalhe">
        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {:else if !detalhe}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else}
            <dl>
                <dt>Código</dt>
                <dd>{detalhe.code}</dd>
                <dt>Descrição</dt>
                <dd>{detalhe.description || '—'}</dd>
            </dl>

            <h3 class="gs-detalhe-titulo">Usuários</h3>
            {#if (detalhe.usuarios ?? []).length === 0}
                <p class="gs-detalhe-vazio">Nenhum usuário.</p>
            {:else}
                <ul class="gs-detalhe-membros" aria-label="Usuários do cadastro">
                    {#each detalhe.usuarios ?? [] as u (u.id)}
                        <li>{u.nome} <span class="sys-muted">{u.email}</span></li>
                    {/each}
                </ul>
            {/if}

            <dl>
                {#if detalhe.groupids}
                    <dt>Grupos</dt>
                    <dd>{detalhe.groupids.length}</dd>
                {/if}
                {#if detalhe.turmaids}
                    <dt>Turmas</dt>
                    <dd>{detalhe.turmaids.length}</dd>
                {/if}
            </dl>

            {#if tipo === 'grupo'}
                <h3 class="gs-detalhe-titulo">Coortes</h3>
                {#if (detalhe.coortes ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma coorte.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Coortes do grupo">
                        {#each detalhe.coortes ?? [] as coorte (coorte.id)}
                            <li class="gs-coorte">
                                <strong>{coorte.nome}</strong>
                                {#if coorte.idnumber}<span class="sys-muted"> ({coorte.idnumber})</span>{/if}
                                <span class="sys-badge sys-badge-ghost">{coorte.total}</span>
                                {#if coorte.usuarios.length === 0}
                                    <p class="gs-detalhe-vazio">Nenhum usuário</p>
                                {:else}
                                    <ul class="gs-detalhe-membros" aria-label={`Membros de ${coorte.nome}`}>
                                        {#each coorte.usuarios as u (u.id)}
                                            <li>{u.nome} <span class="sys-muted">{u.email}</span></li>
                                        {/each}
                                    </ul>
                                {/if}
                            </li>
                        {/each}
                    </ul>
                {/if}
            {/if}
        {/if}
    </div>
</div>
