<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from './MultiSelect.svelte';
    import type { Opcao, Usuario } from './types';

    // O passo fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    let { config, aoSalvo, passo = $bindable('setor') }: { config: ConfigApp; aoSalvo: (mensagem: string) => void; passo?: Passo } = $props();

    // Vínculo: um usuário, com cargos e setores escolhidos (AGENTS.md §16).
    let usuarios = $state<Usuario[]>([]);
    let cargos = $state<Opcao[]>([]);
    let setores = $state<Opcao[]>([]);
    let usuarioId = $state(0);
    let cargoids = $state<number[]>([]);
    let setorids = $state<number[]>([]);
    // Cadastrados exibidos abaixo de cada passo (setores, cargos e vínculos).
    let listaVinculos = $state<{ id: number; usuario: string; cargos: string[]; setores: string[] }[]>([]);
    let salvandoVinculo = $state(false);
    let erroVinculo = $state('');

    /** Carrega usuários e a estrutura existente, para os dropdowns do vínculo. */
    async function carregarVinculo(): Promise<void> {
        const [u, e] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ setores: { id: number; name: string; code: string }[]; cargos: { id: number; name: string; code: string }[]; vinculos: { id: number; usuario: string; cargos: string[]; setores: string[] }[] }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
        ]);
        if (u.ok) usuarios = u.usuarios;
        if (e.ok) {
            setores = e.setores.map((s) => ({ id: s.id, nome: s.name }));
            cargos = e.cargos.map((c) => ({ id: c.id, nome: c.name }));
            listaVinculos = e.vinculos;
        }
    }

    async function salvarVinculo(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        erroVinculo = '';
        salvandoVinculo = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_vinculo', {
            userid: usuarioId,
            cargoids,
            setorids,
        });
        salvandoVinculo = false;
        if (!r.ok) {
            erroVinculo = r.error;
            return;
        }
        aoSalvo('Vínculo salvo.');
        await carregarVinculo();
        usuarioId = 0;
        cargoids = [];
        setorids = [];
    }

    // Setor e cargo têm a mesma forma: nome, código e descrição (AGENTS.md §16).
    type Item = 'setor' | 'cargo';
    // Passo ativo: Setor, Cargo ou Vínculo. As etapas e a navegação ficam no App.
    export type Passo = 'setor' | 'cargo' | 'vinculo';
    let item = $derived<Item>(passo === 'cargo' ? 'cargo' : 'setor');
    const prefixo: Record<Item, string> = { setor: 'STOR', cargo: 'CRGO' };
    const rotulo: Record<Item, string> = { setor: 'Setor', cargo: 'Cargo' };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let codigoEditado = $state(false);
    let erro = $state('');
    let salvando = $state(false);

    onMount(() => {
        void carregarVinculo();
    });

    // Ao entrar em Setor ou Cargo, o formulário recomeça com o código do tipo ativo.
    $effect(() => {
        if (passo === 'vinculo') return;
        void item;
        nome = '';
        descricao = '';
        codigoEditado = false;
        erro = '';
        void atualizarCodigo();
    });

    /** Código automático do item ativo, a menos que o usuário já o tenha editado. */
    async function atualizarCodigo(): Promise<void> {
        if (codigoEditado) return;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'estrutura_proximo_codigo', { entidade: item });
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    async function salvar(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        erro = '';
        salvando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_salvar', {
            entidade: item,
            name: nome,
            code: codigo,
            description: descricao,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${rotulo[item]} salvo.`);
        await carregarVinculo();
        nome = '';
        descricao = '';
        codigoEditado = false;
        void atualizarCodigo();
    }
</script>

<div class="gs-form">
    {#if passo !== 'vinculo'}
    <h3 class="gs-passo-titulo">Novo: {rotulo[item]}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={salvar}>
        <label class="sys-label" for="est-nome">Nome</label>
        <input id="est-nome" class="sys-input" type="text" required bind:value={nome} />

        <label class="sys-label" for="est-codigo">Código</label>
        <input id="est-codigo" class="sys-input" type="text" required bind:value={codigo}
            oninput={() => (codigoEditado = true)} placeholder={prefixo[item] + '0001'} />

        <label class="sys-label" for="est-descricao">Descrição</label>
        <textarea id="est-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

        <div class="gs-rodape">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Salvar</button>
        </div>
    </form>
    {/if}



    {#if passo === 'vinculo'}
    <h3 class="gs-passo-titulo">Novo vínculo</h3>

    {#if erroVinculo}
        <div class="sys-alert sys-alert-error" role="alert">{erroVinculo}</div>
    {/if}

    <form class="gs-campos" onsubmit={salvarVinculo}>
        <label class="sys-label" for="est-usuario">Usuário</label>
        <select id="est-usuario" class="sys-select" required bind:value={usuarioId}>
            <option value={0} disabled>Escolha um usuário</option>
            {#each usuarios as u (u.id)}
                <option value={u.id}>{u.nome}</option>
            {/each}
        </select>

        <MultiSelect rotulo="Cargos" opcoes={cargos} bind:selecionados={cargoids} textoVazio="Nenhum cargo cadastrado." />
        <MultiSelect rotulo="Setores" opcoes={setores} bind:selecionados={setorids} textoVazio="Nenhum setor cadastrado." />

        <div class="gs-rodape">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvandoVinculo || usuarioId === 0} aria-busy={salvandoVinculo}>Salvar vínculo</button>
        </div>
    </form>
    {/if}

</div>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
    }
</style>
