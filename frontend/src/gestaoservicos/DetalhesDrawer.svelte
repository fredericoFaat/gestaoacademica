<script lang="ts">
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalheEstrutura, DetalheRegistro, EntidadeEstrutura, TipoCadastro } from './types';

    // Somente leitura (§12): recebe o resumo, busca o detalhe e não repassa ações de edição/exclusão.
    type Resumo = { id: number; name?: string; usuario?: string };
    let {
        config,
        tipo,
        entidade,
        registro,
        aoFechar,
    }: {
        config: ConfigApp;
        tipo?: TipoCadastro;
        entidade?: EntidadeEstrutura;
        registro: Resumo;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheRegistro | DetalheEstrutura | null>(null);
    let erro = $state('');
    let geracao = 0;

    // Separa os dois formatos para o template não misturar campos de grupo com os da estrutura.
    let estrutura = $derived(entidade ? (detalhe as DetalheEstrutura | null) : null);
    let grupo = $derived(entidade ? null : (detalhe as DetalheRegistro | null));

    // Recarrega quando o registro muda (inclusive com o drawer já aberto).
    $effect(() => {
        const id = registro.id;
        const ent = entidade;
        const t = tipo;
        const minha = ++geracao;
        detalhe = null;
        erro = '';
        void (async () => {
            const acao = ent ? 'estrutura_detalhar' : 'detalhar';
            const payload = ent ? { entidade: ent, id } : { tipo: t, id };
            const resposta = await operationApi<{ registro: DetalheRegistro | DetalheEstrutura }>(
                config.apiUrl, config.sesskey, acao, payload,
            );
            if (minha !== geracao) return;
            if (resposta.ok) {
                detalhe = resposta.registro;
            } else {
                erro = resposta.error;
            }
            await tick();
            painel?.focus();
        })();
    });

    /**
     * Esc fecha o detalhe (camada acima do drawer). Se um <dialog> nativo estiver
     * aberto, ele é a camada de cima e cuida do próprio Esc.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (evento.key !== 'Escape' || document.querySelector('dialog[open]')) return;
        aoFechar();
    }

    function data(valor?: number): string {
        return valor ? new Date(valor * 1000).toLocaleString('pt-BR') : '—';
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-detalhe-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-detalhe-titulo">{registro.name || registro.usuario || 'Detalhes'}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>

    <div class="sys-drawer-corpo gs-detalhe">
        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {:else if !detalhe}
            <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
        {:else if estrutura}
            {#if estrutura.entidade === 'vinculo'}
                <dl>
                    <dt>Usuário</dt>
                    <dd>{estrutura.usuario || '—'}</dd>
                    <dt>E-mail</dt>
                    <dd>{estrutura.email || '—'}</dd>
                    <dt>Criado em</dt>
                    <dd>{data(estrutura.timecreated)}</dd>
                    <dt>Atualizado em</dt>
                    <dd>{data(estrutura.timemodified)}</dd>
                </dl>

                <h3 class="gs-detalhe-titulo">Cargos</h3>
                {#if (estrutura.cargos ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum cargo.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Cargos do vínculo">
                        {#each estrutura.cargos ?? [] as cargo}
                            <li>{cargo}</li>
                        {/each}
                    </ul>
                {/if}

                <h3 class="gs-detalhe-titulo">Setores</h3>
                {#if (estrutura.setores ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhum setor.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Setores do vínculo">
                        {#each estrutura.setores ?? [] as setor}
                            <li>{setor}</li>
                        {/each}
                    </ul>
                {/if}
            {:else}
                <dl>
                    <dt>Código</dt>
                    <dd>{estrutura.code || '—'}</dd>
                    <dt>Descrição</dt>
                    <dd>{estrutura.description || '—'}</dd>
                    <dt>Criado em</dt>
                    <dd>{data(estrutura.timecreated)}</dd>
                    <dt>Atualizado em</dt>
                    <dd>{data(estrutura.timemodified)}</dd>
                </dl>
            {/if}
        {:else if grupo}
            <dl>
                <dt>Código</dt>
                <dd>{grupo.code}</dd>
                <dt>Descrição</dt>
                <dd>{grupo.description || '—'}</dd>
            </dl>

            <h3 class="gs-detalhe-titulo">Usuários</h3>
            {#if (grupo.usuarios ?? []).length === 0}
                <p class="gs-detalhe-vazio">Nenhum usuário.</p>
            {:else}
                <ul class="gs-detalhe-membros" aria-label="Usuários do cadastro">
                    {#each grupo.usuarios ?? [] as u (u.id)}
                        <li>{u.nome} <span class="sys-muted">{u.email}</span></li>
                    {/each}
                </ul>
            {/if}

            <dl>
                {#if grupo.groupids}
                    <dt>Grupos</dt>
                    <dd>{grupo.groupids.length}</dd>
                {/if}
                {#if grupo.turmaids}
                    <dt>Turmas</dt>
                    <dd>{grupo.turmaids.length}</dd>
                {/if}
            </dl>

            {#if tipo === 'grupo'}
                <h3 class="gs-detalhe-titulo">Coortes</h3>
                {#if (grupo.coortes ?? []).length === 0}
                    <p class="gs-detalhe-vazio">Nenhuma coorte.</p>
                {:else}
                    <ul class="gs-detalhe-membros" aria-label="Coortes do grupo">
                        {#each grupo.coortes ?? [] as coorte (coorte.id)}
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
