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
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from './CadastroPlano.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import { UserGraduateOutline } from 'flowbite-svelte-icons';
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

    // Padrão do plano de aprendizagem (CadastroPlano): vigência, contagens e as
    // relações escolhidas (as opcionais só aparecem à esquerda quando têm itens).
    const hoje = new Date().toISOString().slice(0, 10);
    let vigencia = $derived<{ texto: string; tom: 'sucesso' | 'info' | 'neutro' | 'aviso' }>(
        !datainicio || !datafim ? { texto: 'Vigência a definir', tom: 'aviso' }
            : hoje < datainicio ? { texto: 'Vigência futura', tom: 'info' }
                : hoje > datafim ? { texto: 'Vigência encerrada', tom: 'neutro' }
                    : { texto: 'Em vigor', tom: 'sucesso' },
    );
    let docente = $derived(usuarios.find((u) => u.id === usuarioId)?.nome ?? '');
    let camposPreenchidos = $derived(
        [usuarioId > 0, datainicio !== '', datafim !== '', unidadeids.length > 0, descricao.trim() !== '']
            .filter(Boolean).length,
    );
    const escolhidas = (opcoes: Opcao[], ids: number[]): Opcao[] => opcoes.filter((o) => ids.includes(o.id));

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
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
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

{#snippet icone()}<UserGraduateOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-doc-titulo"
            titulo={registro ? `Editar designação: ${codigo}` : 'Nova designação'}
            raiz="Designação" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                docente ? { texto: docente, tom: 'info' } : { texto: 'Sem docente', tom: 'aviso' },
                vigencia,
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={5}
            relacoes={[
                { titulo: 'Unidades didáticas', itens: escolhidas(unidades, unidadeids),
                    vazio: 'Nenhuma unidade didática escolhida (opcional).',
                    aoRemover: (id: number) => (unidadeids = unidadeids.filter((x) => x !== id)) },
                { titulo: 'Ocupações', itens: escolhidas(ocupacoes, ocupacaoids), vazio: '', ocultarVazia: true,
                    aoRemover: (id: number) => (ocupacaoids = ocupacaoids.filter((x) => x !== id)) },
                { titulo: 'Setores', itens: escolhidas(setores, setorids), vazio: '', ocultarVazia: true,
                    aoRemover: (id: number) => (setorids = setorids.filter((x) => x !== id)) },
                { titulo: 'Certificações', itens: escolhidas(certificacoes, certificacaoids), vazio: '', ocultarVazia: true,
                    aoRemover: (id: number) => (certificacaoids = certificacaoids.filter((x) => x !== id)) },
                { titulo: 'Perfis por competências', itens: escolhidas(perfis, perfilids), vazio: '', ocultarVazia: true,
                    aoRemover: (id: number) => (perfilids = perfilids.filter((x) => x !== id)) },
            ]}
            seletor={seletorRelacoes} tituloSeletor="Unidades, ocupações, setores, certificações e perfis"
            indicadores={[
                { rotulo: 'Unidades', texto: String(unidadeids.length) },
                { rotulo: 'Relações', texto: String(ocupacaoids.length + setorids.length + certificacaoids.length + perfilids.length) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 5`, percentual: Math.round((camposPreenchidos * 100) / 5) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-doc-titulo-campo" bind:valor={codigo} prefixo="Designação_" />
                <SeletorUnico rotulo="Usuário" opcoes={usuarios} bind:selecionado={usuarioId}
                    textoVazio="Nenhum usuário disponível." placeholder="Selecione o docente…" />
                <label class="sys-label" for="gs-doc-inicio">Data de início</label>
                <input id="gs-doc-inicio" class="sys-campo" type="date" required bind:value={datainicio} />
                <label class="sys-label" for="gs-doc-fim">Data de término</label>
                <input id="gs-doc-fim" class="sys-campo" type="date" required bind:value={datafim} />
                <label class="sys-label" for="gs-doc-descricao">Descrição</label>
                <textarea id="gs-doc-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-doc-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet seletorRelacoes()}
    <MultiSelect rotulo="Unidades didáticas (opcional)" opcoes={unidades} bind:selecionados={unidadeids}
        textoVazio="Nenhuma unidade didática cadastrada." />
    <MultiSelect rotulo="Ocupações" opcoes={ocupacoes} bind:selecionados={ocupacaoids}
        textoVazio="Nenhuma ocupação cadastrada." />
    <MultiSelect rotulo="Setores" opcoes={setores} bind:selecionados={setorids}
        textoVazio="Nenhum setor cadastrado." />
    <MultiSelect rotulo="Certificações" opcoes={certificacoes} bind:selecionados={certificacaoids}
        textoVazio="Nenhuma certificação cadastrada." />
    <MultiSelect rotulo="Perfis por competências" opcoes={perfis} bind:selecionados={perfilids}
        textoVazio="Nenhum perfil por competências cadastrado." />
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar designação"
    mensagem={`Salvar "${codigo.trim() || 'Designação_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

