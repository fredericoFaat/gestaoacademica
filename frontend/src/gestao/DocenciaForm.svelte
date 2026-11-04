<script lang="ts">
    /**
     * Designação (AGENTS.md §16): vínculo de um usuário docente com uma ou mais
     * unidades didáticas, com data de início e data de término da vigência.
     *
     * É este cadastro que habilita os eventos da lista de presença e do diário de
     * instrução: o usuário logado precisa ter designação em vigor na unidade
     * didática do evento. O aviso de designação docente não é mais lido.
     *
     * A etapa é única e a lista de cadastrados fica no fim do próprio formulário
     * (sem seção Cadastrados), como nas demais etapas simples.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { SEM_DATA, dataCurta } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import type { Docencia, Opcao } from '../lib/types';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: Docencia | null;
        aoCancelar?: () => void;
        /** Edição aberta pela lista de cadastradas. */
        aoEditar: (registro: Docencia) => void;
    } = $props();

    let codigo = $state('');
    let usuarioId = $state(0);
    let unidadeids = $state<number[]>([]);
    // Ocupações e setores do docente: multiseleção opcional, como as unidades.
    let ocupacaoids = $state<number[]>([]);
    let setorids = $state<number[]>([]);
    let datainicio = $state('');
    let datafim = $state('');
    let usuarios = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    let setores = $state<Opcao[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);
    let registros = $state<Docencia[]>([]);
    let carregandoLista = $state(true);
    let paraExcluir = $state<Docencia | null>(null);

    /** Carrega as opções (usuários, unidades, ocupações e setores) e o Título. */
    onMount(async () => {
        const [rUsuarios, rUnidades, rEstrutura, rCodigo] = await Promise.all([
            operationApi<{ usuarios: { id: number; nome: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ unidades: { id: number; title?: string; name?: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
            operationApi<{
                ocupacoes: { id: number; title?: string; name?: string }[];
                setores: { id: number; title?: string; name?: string }[];
            }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
            registro
                ? Promise.resolve({ ok: true as const })
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'docencia_proximo_codigo'),
        ]);
        usuarios = rUsuarios.ok
            ? rUsuarios.usuarios.map((u) => ({ id: u.id, nome: u.nome }))
            : [];
        unidades = rUnidades.ok
            ? rUnidades.unidades.map((u) => ({ id: u.id, nome: u.title ?? u.name ?? `#${u.id}` }))
            : [];
        const opcoes = (lista: { id: number; title?: string; name?: string }[] | undefined) =>
            (lista ?? []).map((item) => ({ id: item.id, nome: item.title ?? item.name ?? `#${item.id}` }));
        ocupacoes = rEstrutura.ok ? opcoes(rEstrutura.ocupacoes) : [];
        setores = rEstrutura.ok ? opcoes(rEstrutura.setores) : [];
        if (!rUsuarios.ok) {
            erro = rUsuarios.error;
        } else if (!rUnidades.ok) {
            erro = rUnidades.error;
        } else if (!rEstrutura.ok) {
            erro = rEstrutura.error;
        }
        if (registro) {
            codigo = registro.title;
            usuarioId = registro.userid;
            unidadeids = [...registro.unidadeids];
            ocupacaoids = [...(registro.ocupacaoids ?? [])];
            setorids = [...(registro.setorids ?? [])];
            datainicio = registro.datainicioiso;
            datafim = registro.datafimiso;
        } else if (rCodigo.ok && 'codigo' in rCodigo) {
            codigo = rCodigo.codigo;
        } else if (!rCodigo.ok) {
            erro = rCodigo.error;
        }
        carregando = false;
    });

    /** Lista das designações cadastradas. */
    async function carregar(): Promise<void> {
        carregandoLista = true;
        const r = await operationApi<{ registros: Docencia[] }>(config.apiUrl, config.sesskey,
            'docencia_listar');
        carregandoLista = false;
        if (r.ok) {
            registros = r.registros;
        } else {
            aoErro(r.error);
        }
    }

    $effect(() => {
        void versaoListas;
        void carregar();
    });

    /** Valida os campos e abre a confirmação de gravação (§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título da designação.';
            return;
        }
        if (usuarioId <= 0) {
            erro = 'Selecione o usuário docente.';
            return;
        }
        if (!datainicio || !datafim) {
            erro = 'Informe a data de início e a data de término da designação.';
            return;
        }
        if (datafim < datainicio) {
            erro = 'A data de término não pode ser anterior à data de início.';
            return;
        }
        confirmar = true;
    }

    /** Grava a designação; o Título pode ter sido editado na confirmação. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'docencia_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            userid: usuarioId,
            unidadeids,
            ocupacaoids,
            setorids,
            datainicio,
            datafim,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Designação salva.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo Título para não tentar gravar o mesmo de novo.
        usuarioId = 0;
        unidadeids = [];
        ocupacaoids = [];
        setorids = [];
        datainicio = '';
        datafim = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'docencia_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclui o registro depois da confirmação. */
    async function excluir(): Promise<void> {
        if (!paraExcluir) {
            return;
        }
        const alvo = paraExcluir;
        paraExcluir = null;
        const r = await operationApi(config.apiUrl, config.sesskey, 'docencia_excluir', { id: alvo.id });
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        aoSalvo('Designação excluída.');
        versaoListas++;
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Designação' : 'Designação'}</h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <SeletorUnico rotulo="Usuário" opcoes={usuarios} bind:selecionado={usuarioId}
                textoVazio="Nenhum usuário disponível." placeholder="Selecione o docente…" />

            <MultiSelect rotulo="Unidades didáticas (opcional)" opcoes={unidades} bind:selecionados={unidadeids}
                textoVazio="Nenhuma unidade didática cadastrada." />
            <p class="sys-muted">
                As unidades didáticas são opcionais: elas habilitam os eventos da lista de presença e do
                diário de instrução. O perfil de acesso do docente vale da data de início ao fim do dia do término.
            </p>

            <MultiSelect rotulo="Ocupações" opcoes={ocupacoes} bind:selecionados={ocupacaoids}
                textoVazio="Nenhuma ocupação cadastrada." />
            <MultiSelect rotulo="Setores" opcoes={setores} bind:selecionados={setorids}
                textoVazio="Nenhum setor cadastrado." />
            <p class="sys-muted">
                Ocupações e setores do docente são opcionais e ficam gravados no cadastro.
            </p>

            <label class="sys-label" for="gs-doc-inicio">Data de início</label>
            <input id="gs-doc-inicio" class="sys-campo" type="date" required bind:value={datainicio} />

            <label class="sys-label" for="gs-doc-fim">Data de término</label>
            <input id="gs-doc-fim" class="sys-campo" type="date" required bind:value={datafim} />
            <p class="sys-muted">A designação vale até o fim do dia da data de término.</p>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <section class="gs-cadastrados-embutidos" aria-label="Designações cadastradas">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Designações cadastradas</h4>
            <BotaoExportar {config} entidade="docencia" {aoErro} />
            <div aria-busy={carregandoLista}>
                {#if carregandoLista}
                    <p class="sys-muted" role="status">Carregando…</p>
                {:else if registros.length === 0}
                    <p class="sys-vazio">Nenhuma designação cadastrada.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <table class="sys-tabela" aria-label="Cadastrados: Designação">
                            <thead>
                                <tr>
                                    <th scope="col">ID</th>
                                    <th scope="col">Título</th>
                                    <th scope="col">Usuário</th>
                                    <th scope="col">Unidades didáticas</th>
                                    <th scope="col">Unidades em vigor</th>
                                    <th scope="col">Ocupações</th>
                                    <th scope="col">Setores</th>
                                    <th scope="col">Início</th>
                                    <th scope="col">Término</th>
                                    <th scope="col"><span class="sys-muted">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each registros as item (item.id)}
                                    <tr>
                                        <td>{item.id}</td>
                                        <td>{item.title}</td>
                                        <td>{item.usuario}</td>
                                        <td>{item.unidades.length > 0 ? item.unidades.join(', ') : SEM_DATA}</td>
                                        <td>{item.unidadesemvigor ?? 0}</td>
                                        <td>
                                            {(item.ocupacoes ?? []).length > 0
                                                ? (item.ocupacoes ?? []).join(', ')
                                                : SEM_DATA}
                                        </td>
                                        <td>
                                            {(item.setores ?? []).length > 0
                                                ? (item.setores ?? []).join(', ')
                                                : SEM_DATA}
                                        </td>
                                        <td>{item.datainicio > 0 ? dataCurta(item.datainicio) : SEM_DATA}</td>
                                        <td>{item.datafim > 0 ? dataCurta(item.datafim) : SEM_DATA}</td>
                                        <td class="gs-acoes">
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                onclick={() => aoEditar(item)}>
                                                Editar<span class="sr-only"> {item.title}</span>
                                            </button>
                                            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-xs"
                                                onclick={() => (paraExcluir = item)}>
                                                Excluir<span class="sr-only"> {item.title}</span>
                                            </button>
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            </div>
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar designação"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-doc-codigo-confirmacao" bind:valor={codigo}
            ajuda="Sugerido automaticamente como Designação_ + 4 números — o título pode ser editado." />
    {/snippet}
</DialogoConfirmacao>

<DialogoConfirmacao
    aberto={paraExcluir !== null}
    titulo="Excluir designação"
    mensagem={`Excluir "${paraExcluir?.title ?? ''}"? A ação será registrada no histórico de auditoria e não pode ser desfeita.`}
    textoConfirmar="Excluir"
    aoConfirmar={excluir}
    aoCancelar={() => (paraExcluir = null)}
/>
