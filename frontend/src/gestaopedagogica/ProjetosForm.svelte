<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';
    import MultiSelect from '../gestaoservicos/MultiSelect.svelte';
    import type { Opcao } from '../gestaoservicos/types';
    import type { EntidadeProjeto, OpcaoVinculo, ProjetoPedagogico, RegistroProjeto } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        entidade: EntidadeProjeto;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroProjeto | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO = 'PPCS';
    const ROTULO: Record<EntidadeProjeto, string> = {
        projeto: 'Projeto pedagógico de curso',
        projeto_vinculo: 'Vínculos do projeto pedagógico',
    };

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let projetoid = $state(0);
    let curriculoids = $state<number[]>([]);
    let perfilids = $state<number[]>([]);

    let projetos = $state<ProjetoPedagogico[]>([]);
    let curriculosOpcoes = $state<OpcaoVinculo[]>([]);
    let perfisOpcoes = $state<OpcaoVinculo[]>([]);

    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let ehVinculo = $derived(entidade === 'projeto_vinculo');
    // A etapa de vínculos edita o próprio projeto: o registro chega como projeto.
    let editando = $derived(registro !== null && (registro.entidade === entidade || ehVinculo));

    let opcoesCurriculos = $derived<Opcao[]>(
        curriculosOpcoes.map((item) => ({ id: item.id, nome: `${item.name} · ${item.code}` })),
    );
    let opcoesPerfis = $derived<Opcao[]>(
        perfisOpcoes.map((item) => ({ id: item.id, nome: `${item.name} · ${item.code}` })),
    );

    // Sem a base da etapa não há como cadastrar os vínculos.
    let semBase = $derived(ehVinculo
        && (projetos.length === 0 || curriculosOpcoes.length === 0 || perfisOpcoes.length === 0));

    /** Carrega os projetos e as opções dos dois multiselects de vínculo. */
    onMount(async () => {
        const lista = await operationApi<{
            projetos: ProjetoPedagogico[];
            curriculos: OpcaoVinculo[];
            perfis: OpcaoVinculo[];
        }>(config.apiUrl, config.sesskey, 'projeto_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        projetos = lista.projetos;
        curriculosOpcoes = lista.curriculos;
        perfisOpcoes = lista.perfis;
        carregando = false;

        if (registro) {
            if (!ehVinculo) {
                nome = registro.name;
                codigo = registro.code;
                descricao = registro.description;
                return;
            }
            projetoid = registro.id;
            curriculoids = [...registro.curriculoids];
            perfilids = [...registro.perfilids];
            return;
        }
        await atualizarCodigo();
    });

    /** Código automático do projeto (PPCS + 4 números crescentes). */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'projeto_proximo_codigo',
        );
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Trocar o projeto recarrega os vínculos já gravados nele. */
    function trocarProjeto(): void {
        erro = '';
        const projeto = projetos.find((item) => item.id === projetoid);
        curriculoids = projeto ? [...projeto.curriculoids] : [];
        perfilids = projeto ? [...projeto.perfilids] : [];
    }

    /** Recarrega a lista depois de gravar, para a edição seguinte. */
    async function recarregar(): Promise<void> {
        const lista = await operationApi<{ projetos: ProjetoPedagogico[] }>(
            config.apiUrl, config.sesskey, 'projeto_listar',
        );
        if (lista.ok) {
            projetos = lista.projetos;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (ehVinculo) {
            if (!projetoid) {
                erro = 'Selecione o projeto pedagógico.';
                return;
            }
            if (curriculoids.length === 0) {
                erro = 'Selecione ao menos um currículo.';
                return;
            }
            if (perfilids.length === 0) {
                erro = 'Selecione ao menos um perfil de egresso.';
                return;
            }
            confirmar = true;
            return;
        }
        if (!nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida as referências. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;

        if (ehVinculo) {
            const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_vinculos_salvar', {
                projetoid,
                curriculoids,
                perfilids,
            });
            salvando = false;
            if (!r.ok) {
                erro = r.error;
                return;
            }
            await recarregar();
            aoSalvo('Vínculos do projeto pedagógico salvos.');
            return;
        }

        const dados: Record<string, unknown> = {
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
        };
        if (registro?.entidade === 'projeto') {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`Projeto pedagógico ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        curriculoids = [];
        perfilids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{editando ? `Editar: ${ROTULO[entidade]}` : `Novo: ${ROTULO[entidade]}`}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Cadastre um projeto pedagógico, um currículo e um perfil de egresso para poder criar os vínculos.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if ehVinculo}
                <label class="sys-label" for="ppr-projeto">Projeto pedagógico</label>
                <select id="ppr-projeto" class="sys-select" required bind:value={projetoid}
                    onchange={trocarProjeto}>
                    <option value={0}>Selecione o projeto pedagógico…</option>
                    {#each projetos as projeto (projeto.id)}
                        <option value={projeto.id}>{projeto.name} · {projeto.code}</option>
                    {/each}
                </select>

                <MultiSelect rotulo="Currículos" opcoes={opcoesCurriculos}
                    bind:selecionados={curriculoids} textoVazio="Nenhum currículo cadastrado." />
                <MultiSelect rotulo="Perfis de egresso" opcoes={opcoesPerfis}
                    bind:selecionados={perfilids} textoVazio="Nenhum perfil de egresso cadastrado." />
            {:else}
                <label class="sys-label" for="ppr-nome">Nome</label>
                <input id="ppr-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

                <label class="sys-label" for="ppr-codigo">Código</label>
                <input id="ppr-codigo" class="sys-input" type="text" required maxlength="32" readonly
                    bind:value={codigo} placeholder={`${PREFIXO}0001`} />
                <p class="sys-muted">Gerado automaticamente como {PREFIXO} + 4 números.</p>

                <label class="sys-label" for="ppr-descricao">Descrição</label>
                <textarea id="ppr-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>
            {/if}

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
</style>
