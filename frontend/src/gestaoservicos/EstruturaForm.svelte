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
    // Passo ativo: Setor, Cargo ou Vínculo (três steps, na ordem do fluxo).
    export type Passo = 'setor' | 'cargo' | 'vinculo';
    const passos: { valor: Passo; rotulo: string }[] = [
        { valor: 'setor', rotulo: 'Setor' },
        { valor: 'cargo', rotulo: 'Cargo' },
        { valor: 'vinculo', rotulo: 'Vínculo' },
    ];
    let item = $derived<Item>(passo === 'cargo' ? 'cargo' : 'setor');
    let indicePasso = $derived(passos.findIndex((p) => p.valor === passo));

    /** Próximo e Voltar só trocam o passo: não validam nem salvam (AGENTS.md §13). */
    function proximo(): void {
        if (indicePasso < passos.length - 1) passo = passos[indicePasso + 1].valor;
    }

    function voltar(): void {
        if (indicePasso > 0) passo = passos[indicePasso - 1].valor;
    }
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
    <ul class="sys-steps gs-steps gs-tipos" aria-label="Etapas da estrutura">
        {#each passos as p (p.valor)}
            <li class="sys-step" class:sys-step-primary={passos.indexOf(p) <= passos.findIndex((x) => x.valor === passo)}>
                <button type="button" class="gs-step-btn" aria-current={passo === p.valor ? 'step' : undefined}
                    onclick={() => (passo = p.valor)}>
                    {p.rotulo}
                </button>
            </li>
        {/each}
    </ul>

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

        <div class="gs-rodape gs-navegacao">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Salvar</button>
            <div class="gs-rodape-direita">
                {#if indicePasso > 0}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                {/if}
                {#if indicePasso < passos.length - 1}
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                {/if}
            </div>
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

        <div class="gs-rodape gs-navegacao">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvandoVinculo || usuarioId === 0} aria-busy={salvandoVinculo}>Salvar vínculo</button>
            <div class="gs-rodape-direita">
                {#if indicePasso > 0}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                {/if}
            </div>
        </div>
    </form>
    {/if}

</div>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-steps.gs-tipos {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(2, 1fr);
    }
    .gs-step-btn {
        width: 100%;
        text-align: center;
        background: none;
        border: none;
        cursor: pointer;
        font: inherit;
    }
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
    }
    .gs-navegacao {
        justify-content: space-between;
    }
    .gs-rodape-direita {
        display: flex;
        gap: 0.6rem;
    }
</style>
