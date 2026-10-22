<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from './MultiSelect.svelte';
    import type { Coorte, DetalheRegistro, Opcao, Registro, TipoCadastro, Usuario } from './types';

    let {
        config,
        aoSalvo,
        aoCancelar = undefined,
        tipoAtivo = $bindable('grupo'),
        registro = null,
    }: {
        config: ConfigApp;
        aoSalvo: () => void;
        aoCancelar?: () => void;
        tipoAtivo?: TipoCadastro;
        registro?: Registro | null;
    } = $props();

    // Ao receber um registro para edição, busca o detalhe completo (com vínculos)
    // e preenche todos os campos, para salvar sem perder usuários, coortes, grupos ou turmas.
    $effect(() => {
        if (registro) {
            void carregarEdicao(registro);
        }
    });

    async function carregarEdicao(alvo: Registro): Promise<void> {
        const resposta = await operationApi<{ registro: DetalheRegistro }>(config.apiUrl, config.sesskey, 'detalhar', {
            tipo: tipoAtivo,
            id: alvo.id,
        });
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        const d = resposta.registro;
        idEditando = d.id;
        nome = d.name;
        codigo = d.code;
        descricao = d.description;
        codigoEditadoManualmente = true;
        userids = d.userids ?? [];
        cohortids = d.cohortids ?? [];
        groupids = d.groupids ?? [];
        turmaids = d.turmaids ?? [];
    }

    // Etapas e rótulos ficam em um único lugar (AGENTS.md §13).
    const tipos: { valor: TipoCadastro; rotulo: string }[] = [
        { valor: 'grupo', rotulo: 'Grupo' },
        { valor: 'turma', rotulo: 'Turma' },
        { valor: 'subturma', rotulo: 'Subturma' },
    ];
    const prefixoCodigo: Record<TipoCadastro, string> = {
        grupo: 'GRPO',
        turma: 'TRMA',
        subturma: 'STMA',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let codigoEditadoManualmente = $state(false);

    let usuarios = $state<Usuario[]>([]);
    let coortes = $state<Coorte[]>([]);
    let grupos = $state<Opcao[]>([]);
    let turmas = $state<Opcao[]>([]);

    let userids = $state<number[]>([]);
    let cohortids = $state<number[]>([]);
    let groupids = $state<number[]>([]);
    let turmaids = $state<number[]>([]);

    let erro = $state('');
    let salvando = $state(false);
    // Id do registro em edição (0 = cadastro novo), preenchido pelo App via prop.
    let idEditando = $state(0);

    /** Recarrega o código automático do tipo ativo, a menos que o usuário já o tenha editado. */
    async function atualizarCodigo(): Promise<void> {
        if (codigoEditadoManualmente) {
            return;
        }
        const resposta = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'proximo_codigo', {
            tipo: tipoAtivo,
        });
        if (resposta.ok) {
            codigo = resposta.codigo;
        } else {
            // Sem o número sugerido, o campo fica vazio para o usuário preencher, sem código inválido.
            codigo = '';
            erro = resposta.error;
        }
    }

    /** Troca a etapa: Próximo/Voltar só mudam o tipo, sem validar nem salvar. */
    function trocarTipo(novo: TipoCadastro): void {
        tipoAtivo = novo;
        erro = '';
        codigoEditadoManualmente = false;
        void atualizarCodigo();
    }

    /** Próximo/Voltar só trocam a etapa: não validam nem salvam (§13). */
    function proximo(): void {
        const ordem: TipoCadastro[] = ['grupo', 'turma', 'subturma'];
        const i = ordem.indexOf(tipoAtivo);
        if (i >= 0 && i < ordem.length - 1) trocarTipo(ordem[i + 1]);
    }

    function voltar(): void {
        const ordem: TipoCadastro[] = ['grupo', 'turma', 'subturma'];
        const i = ordem.indexOf(tipoAtivo);
        if (i > 0) trocarTipo(ordem[i - 1]);
    }

    onMount(async () => {
        const [u, c, g, t] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ coortes: Coorte[] }>(config.apiUrl, config.sesskey, 'coortes'),
            operationApi<{ registros: Opcao[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'grupo' }),
            operationApi<{ registros: Opcao[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'turma' }),
        ]);
        if (u.ok) usuarios = u.usuarios;
        if (c.ok) coortes = c.coortes;
        if (g.ok) grupos = g.registros;
        if (t.ok) turmas = t.registros;
        await atualizarCodigo();
    });

    /** Usuários da turma vêm dos grupos escolhidos; subturma vem das turmas escolhidas. */
    async function carregarUsuariosDeGrupos(): Promise<void> {
        const r = await operationApi<{ userids: number[] }>(config.apiUrl, config.sesskey, 'usuarios_grupos', {
            ids: groupids,
        });
        if (r.ok) {
            userids = r.userids;
        }
    }

    async function carregarUsuariosDeTurmas(): Promise<void> {
        const r = await operationApi<{ userids: number[] }>(config.apiUrl, config.sesskey, 'usuarios_turmas', {
            ids: turmaids,
        });
        if (r.ok) {
            userids = r.userids;
        }
    }

    async function salvar(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        erro = '';
        salvando = true;

        const base = { name: nome, code: codigo, description: descricao, tipo: tipoAtivo, id: idEditando };
        let payload: Record<string, unknown>;
        if (tipoAtivo === 'grupo') {
            payload = { ...base, userids, cohortids };
        } else if (tipoAtivo === 'turma') {
            payload = { ...base, groupids, userids };
        } else {
            payload = { ...base, turmaids, userids };
        }

        const resposta = await operationApi(config.apiUrl, config.sesskey, 'salvar', payload);
        salvando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        aoSalvo();
        limpar();
    }

    function limpar(): void {
        idEditando = 0;
        nome = '';
        descricao = '';
        userids = [];
        cohortids = [];
        groupids = [];
        turmaids = [];
        codigoEditadoManualmente = false;
        void atualizarCodigo();
    }
</script>

<div class="gs-form">
    <ul class="sys-steps gs-steps gs-tipos" aria-label="Tipo de cadastro">
        {#each tipos as tipo (tipo.valor)}
            <li class="sys-step" class:sys-step-primary={tipos.indexOf(tipo) <= tipos.findIndex((t) => t.valor === tipoAtivo)}>
                <button type="button" class="gs-step-btn" aria-current={tipoAtivo === tipo.valor ? 'step' : undefined}
                    onclick={() => trocarTipo(tipo.valor)}>
                    {tipo.rotulo}
                </button>
            </li>
        {/each}
    </ul>

    <h3 class="gs-passo-titulo">
        {#if registro}
            Editando: {registro.name}
        {:else}
            Novo: {tipos.find((t) => t.valor === tipoAtivo)?.rotulo}
        {/if}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={salvar}>
        <label class="sys-label" for="gs-nome">Nome</label>
        <input id="gs-nome" class="sys-input" type="text" required bind:value={nome} />

        <label class="sys-label" for="gs-codigo">Código</label>
        <input id="gs-codigo" class="sys-input" type="text" required bind:value={codigo}
            oninput={() => (codigoEditadoManualmente = true)} placeholder={prefixoCodigo[tipoAtivo] + '0001'} />

        <label class="sys-label" for="gs-descricao">Descrição</label>
        <textarea id="gs-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

        {#if tipoAtivo === 'grupo'}
            <MultiSelect rotulo="Usuários" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
            <MultiSelect rotulo="Coortes" opcoes={coortes.map((c) => ({ id: c.id, nome: c.nome }))}
                bind:selecionados={cohortids} />
        {:else if tipoAtivo === 'turma'}
            <MultiSelect rotulo="Grupos" opcoes={grupos} bind:selecionados={groupids}
                textoVazio="Nenhum grupo cadastrado." />
            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={carregarUsuariosDeGrupos}>
                Carregar usuários dos grupos
            </button>
            <MultiSelect rotulo="Usuários dos grupos" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
        {:else}
            <MultiSelect rotulo="Turmas" opcoes={turmas} bind:selecionados={turmaids}
                textoVazio="Nenhuma turma cadastrada." />
            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={carregarUsuariosDeTurmas}>
                Carregar usuários das turmas
            </button>
            <MultiSelect rotulo="Usuários das turmas" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
        {/if}

        <div class="gs-rodape">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                Salvar
            </button>
            <div class="gs-rodape-direita">
                {#if tipoAtivo !== 'grupo'}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                {/if}
                {#if !registro && tipoAtivo !== 'subturma'}
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                {/if}
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={() => aoCancelar?.()}>Cancelar</button>
                {/if}
            </div>
        </div>
    </form>
</div>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-steps.gs-tipos {
        width: 100%;
        display: grid;
        grid-template-columns: repeat(3, 1fr);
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
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-rodape-direita {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-left: auto;
    }
</style>
