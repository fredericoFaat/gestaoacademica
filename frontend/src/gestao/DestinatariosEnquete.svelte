<script lang="ts">
    import MultiSelect from '../lib/MultiSelect.svelte';
    import type { SubturmaOpcao, Usuario } from '../lib/types';

    // Usuários a partir de subturmas: a subturma traz os usuários e a tela permite
    // retirar quem veio dela e, na enquete, acrescentar outras pessoas. O
    // resultado é a lista final enviada em `userids` — o backend reaplica a mesma
    // regra. Também é o seletor do informe por subturma (fora do fluxo, §11), sem
    // o "Acrescentar usuário": ali só valem os membros das subturmas.
    let {
        subturmas = [],
        usuarios = [],
        subturmaids = $bindable([]),
        removidos = $bindable([]),
        adicionados = $bindable([]),
        desabilitado = false,
        titulo = 'Destinatários',
        rotuloPainel = 'Destinatários da enquete',
        acrescentar = true,
        idPrefixo = 'gs-dest',
    }: {
        subturmas: SubturmaOpcao[];
        usuarios: Usuario[];
        subturmaids: number[];
        /** Usuários da subturma retirados manualmente. */
        removidos: number[];
        /** Usuários acrescentados além dos da subturma. */
        adicionados?: number[];
        desabilitado?: boolean;
        /** Título da lista ("Destinatários (N)"). */
        titulo?: string;
        /** Nome acessível do painel da lista. */
        rotuloPainel?: string;
        /** Mostra o "Acrescentar usuário" (pessoas de fora das subturmas). */
        acrescentar?: boolean;
        /** Prefixo dos ids, para duas instâncias não colidirem na página. */
        idPrefixo?: string;
    } = $props();

    let paraAdicionar = $state(0);

    /** Usuários das subturmas escolhidas, na ordem em que aparecem nelas. */
    const base = $derived.by(() => {
        const uniao: number[] = [];
        for (const subturma of subturmas) {
            if (!subturmaids.includes(subturma.id)) continue;
            for (const uid of subturma.userids) {
                if (!uniao.includes(uid)) uniao.push(uid);
            }
        }
        return uniao;
    });

    /** Lista final: subturmas menos as remoções, mais as adições. */
    const destinatarios = $derived([
        ...base.filter((uid) => !removidos.includes(uid)),
        ...adicionados.filter((uid) => !base.includes(uid)),
    ]);

    const disponiveis = $derived(usuarios.filter((usuario) => !destinatarios.includes(usuario.id)));

    // O select não pode continuar apontando para alguém que já está na lista.
    $effect(() => {
        if (paraAdicionar && !disponiveis.some((usuario) => usuario.id === paraAdicionar)) {
            paraAdicionar = 0;
        }
    });

    function nomeUsuario(id: number): string {
        return usuarios.find((usuario) => usuario.id === id)?.nome ?? `Usuário #${id}`;
    }

    function origem(id: number): string {
        return base.includes(id) ? 'da subturma' : 'acrescentado';
    }

    function remover(id: number): void {
        adicionados = adicionados.filter((uid) => uid !== id);
        if (base.includes(id) && !removidos.includes(id)) {
            removidos = [...removidos, id];
        }
    }

    function adicionar(): void {
        if (!paraAdicionar) return;
        adicionados = [...adicionados.filter((uid) => uid !== paraAdicionar), paraAdicionar];
        removidos = removidos.filter((uid) => uid !== paraAdicionar);
        paraAdicionar = 0;
    }
</script>

<div class="gs-dest">
    <MultiSelect rotulo="Subturmas" opcoes={subturmas} bind:selecionados={subturmaids}
        textoVazio="Nenhuma subturma cadastrada." {desabilitado} />

    {#if subturmaids.length > 0}
        <section class="gs-dest-painel" aria-label={rotuloPainel}>
            <p class="sys-label gs-dest-titulo">{titulo} ({destinatarios.length})</p>
            {#if destinatarios.length === 0}
                <p class="gs-dest-vazio">Todos os usuários da subturma foram removidos.</p>
            {:else}
                <ul class="gs-dest-lista">
                    {#each destinatarios as uid (uid)}
                        <li class="gs-dest-item">
                            <span class="gs-dest-nome">{nomeUsuario(uid)}</span>
                            <span class="gs-dest-origem sys-muted">{origem(uid)}</span>
                            <button type="button" class="sys-botao sys-botao-xs sys-botao-contorno sys-botao-perigo"
                                onclick={() => remover(uid)} disabled={desabilitado}
                                aria-label={`Remover ${nomeUsuario(uid)} da lista ${titulo.toLowerCase()}`}>
                                Remover
                            </button>
                        </li>
                    {/each}
                </ul>
            {/if}

            {#if acrescentar}
            <div class="gs-dest-acrescentar">
                <label class="sys-label" for={`${idPrefixo}-novo`}>Acrescentar usuário</label>
                <select id={`${idPrefixo}-novo`} class="sys-selecao" bind:value={paraAdicionar} disabled={desabilitado}>
                    <option value={0}>Escolha um usuário…</option>
                    {#each disponiveis as usuario (usuario.id)}
                        <option value={usuario.id}>{usuario.nome}</option>
                    {/each}
                </select>
                <button type="button" class="sys-botao sys-botao-contorno"
                    onclick={adicionar} disabled={desabilitado || !paraAdicionar}>
                    Adicionar
                </button>
            </div>
            {/if}
        </section>
    {/if}
</div>

<style>
    .gs-dest {
        display: grid;
        gap: 0.6rem;
    }

    .gs-dest-painel {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
        background: var(--sys-superficie);
        display: grid;
        gap: 0.5rem;
    }

    .gs-dest-titulo {
        margin: 0;
    }

    .gs-dest-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.35rem;
        max-height: 15rem;
        overflow: auto;
    }

    .gs-dest-item {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: wrap;
    }

    .gs-dest-nome {
        flex: 1 1 10rem;
    }

    .gs-dest-origem {
        font-size: 0.8rem;
    }

    .gs-dest-vazio {
        margin: 0;
        color: var(--sys-muted);
    }

    .gs-dest-acrescentar {
        display: flex;
        flex-wrap: wrap;
        align-items: end;
        gap: 0.5rem;
        border-top: 1px solid var(--color-base-300);
        padding-top: 0.6rem;
    }

    .gs-dest-acrescentar .sys-label {
        flex: 0 0 100%;
        margin: 0;
    }

    .gs-dest-acrescentar .sys-selecao {
        flex: 1 1 14rem;
    }
</style>
