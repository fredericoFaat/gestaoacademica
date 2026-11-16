<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Designação (AGENTS.md §16): vínculo de um usuário docente com uma ou mais
     * unidades didáticas, com data de início e data de término da vigência.
     *
     * É este cadastro que habilita os eventos da lista de presença e do diário de
     * instrução: o usuário logado precisa ter designação em vigor na unidade
     * didática do evento. O aviso de designação docente não é mais lido.
     *
     * A etapa é única e a lista de cadastrados fica na seção **Cadastrados** do
     * drawer (`ListaDocencias`), como nas demais etapas simples.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import Alerta from '../lib/ui/Alerta.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import { ChevronDownOutline, UserGraduateOutline } from 'flowbite-svelte-icons';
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
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let usuarioId = $state(0);
    let unidadeids = $state<number[]>([]);
    // Ocupações, setores e certificações do docente: multiseleção opcional,
    // como as unidades.
    let ocupacaoids = $state<number[]>([]);
    let setorids = $state<number[]>([]);
    let certificacaoids = $state<number[]>([]);
    // Perfis por competências do docente: multisseleção opcional.
    let perfilids = $state<number[]>([]);
    let datainicio = $state('');
    let datafim = $state('');
    let usuarios = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    let setores = $state<Opcao[]>([]);
    let certificacoes = $state<Opcao[]>([]);
    let perfis = $state<Opcao[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Limpa o preenchimento e busca o próximo Título. */
    async function limpar(): Promise<void> {
        usuarioId = 0;
        descricao = '';
        arquivado = false;
        unidadeids = [];
        ocupacaoids = [];
        setorids = [];
        certificacaoids = [];
        perfilids = [];
        datainicio = '';
        datafim = '';
        erro = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'docencia_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Carrega as opções (usuários, unidades, ocupações, setores e certificações) e o Título. */
    onMount(async () => {
        const [rUsuarios, rUnidades, rEstrutura, rCertificacoes, rPerfis, rCodigo] = await Promise.all([
            operationApi<{ usuarios: { id: number; nome: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios_buscar', { emgrupo: true }),
            operationApi<{ unidades: { id: number; title?: string; name?: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
            operationApi<{
                ocupacoes: { id: number; title?: string; name?: string }[];
                setores: { id: number; title?: string; name?: string }[];
            }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
            operationApi<{ certificacoes: { id: number; title?: string; name?: string }[] }>(
                config.apiUrl, config.sesskey, 'especialidade_listar'),
            operationApi<{ perfis: { id: number; title?: string; name?: string }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar'),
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
        certificacoes = rCertificacoes.ok ? opcoes(rCertificacoes.certificacoes) : [];
        perfis = rPerfis.ok ? opcoes(rPerfis.perfis) : [];
        if (!rUsuarios.ok) {
            erro = rUsuarios.error;
        } else if (!rUnidades.ok) {
            erro = rUnidades.error;
        } else if (!rEstrutura.ok) {
            erro = rEstrutura.error;
        } else if (!rCertificacoes.ok) {
            erro = rCertificacoes.error;
        } else if (!rPerfis.ok) {
            erro = rPerfis.error;
        }
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            usuarioId = registro.userid;
            // A lista traz só quem está em algum grupo; o docente já gravado que
            // saiu dos grupos continua na opção, para a edição não perder a escolha.
            if (registro.userid > 0 && !usuarios.some((u) => u.id === registro.userid)) {
                usuarios = [...usuarios, { id: registro.userid, nome: registro.usuario }];
            }
            unidadeids = [...registro.unidadeids];
            ocupacaoids = [...(registro.ocupacaoids ?? [])];
            setorids = [...(registro.setorids ?? [])];
            certificacaoids = [...(registro.certificacaoids ?? [])];
            perfilids = [...(registro.perfilids ?? [])];
            datainicio = registro.datainicioiso;
            datafim = registro.datafimiso;
        } else if (rCodigo.ok && 'codigo' in rCodigo) {
            codigo = rCodigo.codigo;
        } else if (!rCodigo.ok) {
            erro = rCodigo.error;
        }
        carregando = false;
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
            description: descricao.trim(),
            arquivado,
            userid: usuarioId,
            unidadeids,
            ocupacaoids,
            setorids,
            certificacaoids,
            perfilids,
            datainicio,
            datafim,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Designação salva.');
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo Título para não tentar gravar o mesmo de novo.
        await limpar();
    }

</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><UserGraduateOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-doc-titulo">{registro ? 'Editar designação' : 'Nova designação'}</h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-doc-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da designação
                </legend>
                <label class="sys-label" for="gs-doc-descricao">Descrição</label>
                <textarea id="gs-doc-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="gs-doc-arquivado" bind:arquivado />
                <SeletorUnico rotulo="Usuário" opcoes={usuarios} bind:selecionado={usuarioId}
                    textoVazio="Nenhum usuário disponível." placeholder="Selecione o docente…" />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Unidades didáticas
                </legend>
                <MultiSelect rotulo="Unidades didáticas (opcional)" opcoes={unidades} bind:selecionados={unidadeids}
                    textoVazio="Nenhuma unidade didática cadastrada." />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Ocupações, setores e certificações
                </legend>
                <MultiSelect rotulo="Ocupações" opcoes={ocupacoes} bind:selecionados={ocupacaoids}
                    textoVazio="Nenhuma ocupação cadastrada." />
                <MultiSelect rotulo="Setores" opcoes={setores} bind:selecionados={setorids}
                    textoVazio="Nenhum setor cadastrado." />
                <MultiSelect rotulo="Certificações" opcoes={certificacoes} bind:selecionados={certificacaoids}
                    textoVazio="Nenhuma certificação cadastrada." />
                <MultiSelect rotulo="Perfis por competências" opcoes={perfis} bind:selecionados={perfilids}
                    textoVazio="Nenhum perfil por competências cadastrado." />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">4</span> Vigência
                </legend>
                <label class="sys-label" for="gs-doc-inicio">Data de início</label>
                <input id="gs-doc-inicio" class="sys-campo" type="date" required bind:value={datainicio} />
                <label class="sys-label" for="gs-doc-fim">Data de término</label>
                <input id="gs-doc-fim" class="sys-campo" type="date" required bind:value={datafim} />
            </fieldset>

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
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
        <CodigoConfirmacao id="gs-doc-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>

