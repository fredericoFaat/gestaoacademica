<script lang="ts">
    /**
     * Etapas Tipo de legenda e Legenda do atalho "Novo tipo de fluxo, check-list e
     * legenda" (§11).
     *
     * O tipo é um cadastro simples (nome, código e descrição) — a sigla saiu da
     * etapa; a legenda tem os mesmos campos, mais a sigla e o tipo de legenda em
     * dropdown de seleção única.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { EntidadeLegenda, RegistroLegenda } from './types';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaLegendas from './ListaLegendas.svelte';
    import SeletorUnico from './SeletorUnico.svelte';

    let {
        config,
        entidade,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        /** Etapa ativa: o tipo de legenda ou a legenda. */
        entidade: EntidadeLegenda;
        aoSalvo: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: RegistroLegenda | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroLegenda) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    /** Sigla opcional da legenda, com o mesmo limite dos demais cadastros (§6). */
    const MAX_SIGLA = 8;

    let nome = $state('');
    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Tipo de legenda da legenda (só na etapa Legenda).
    let tipoid = $state(0);
    let tipos = $state<RegistroLegenda[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let ehLegenda = $derived(entidade === 'legenda');

    /** Carrega os tipos de legenda e o próximo código da etapa. */
    onMount(async () => {
        const [t, c] = await Promise.all([
            ehLegenda
                ? operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey, 'legenda_listar',
                    { entidade: 'tipo' })
                : Promise.resolve(null),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'legenda_proximo_codigo',
                    { campo: entidade }),
        ]);
        carregando = false;
        if (t && !t.ok) {
            erro = t.error;
        } else if (t) {
            tipos = t.registros;
        }
        if (registro) {
            // Edição: o código vem do registro e o backend preserva o gravado (§6).
            nome = registro.name;
            sigla = registro.sigla ?? '';
            codigo = registro.code;
            descricao = registro.description ?? '';
            tipoid = registro.tipoid ?? 0;
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Valida os campos e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim()) {
            erro = ehLegenda ? 'Preencha o nome da legenda.' : 'Preencha o nome do tipo de legenda.';
            return;
        }
        if (ehLegenda && sigla.trim().length > MAX_SIGLA) {
            erro = `A sigla deve ter no máximo ${MAX_SIGLA} caracteres.`;
            return;
        }
        if (ehLegenda && !tipoid) {
            erro = 'Escolha o tipo de legenda.';
            return;
        }
        confirmar = true;
    }

    /** Grava o registro; a API valida o tipo de legenda e o código automático. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_salvar', {
            entidade,
            id: registro?.id ?? 0,
            name: nome.trim(),
            // O tipo de legenda não tem sigla: o campo só existe na legenda.
            sigla: ehLegenda ? sigla.trim() : '',
            code: codigo.trim(),
            description: descricao,
            tipoid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(ehLegenda ? 'Legenda salva.' : 'Tipo de legenda salvo.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código da etapa para não tentar gravar o mesmo de novo.
        nome = '';
        sigla = '';
        descricao = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo', { campo: entidade });
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {registro
            ? (ehLegenda ? 'Editar: Legenda' : 'Editar: Tipo de legenda')
            : (ehLegenda ? 'Nova: Legenda' : 'Novo: Tipo de legenda')}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for={`gs-lg-nome-${entidade}`}>Nome</label>
            <input id={`gs-lg-nome-${entidade}`} class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            {#if ehLegenda}
                <label class="sys-label" for={`gs-lg-sigla-${entidade}`}>Sigla</label>
                <input id={`gs-lg-sigla-${entidade}`} class="sys-input" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} />
                <p class="sys-muted">Opcional, até {MAX_SIGLA} caracteres.</p>
            {/if}

            <label class="sys-label" for={`gs-lg-codigo-${entidade}`}>Código</label>
            <input id={`gs-lg-codigo-${entidade}`} class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">
                Gerado automaticamente como {ehLegenda ? 'LEGD' : 'TLEQ'} + 4 números — não pode ser editado.
            </p>

            {#if ehLegenda}
                <SeletorUnico rotulo="Tipo de legenda" bind:selecionado={tipoid}
                    opcoes={tipos.map((tipo) => ({ id: tipo.id, nome: `${tipo.name} · ${tipo.code}` }))}
                    textoVazio="Nenhum tipo de legenda cadastrado. Cadastre um na etapa Tipo de legenda." />
            {/if}

            <label class="sys-label" for={`gs-lg-descricao-${entidade}`}>Descrição</label>
            <textarea id={`gs-lg-descricao-${entidade}`} class="sys-textarea" rows="4"
                bind:value={descricao}></textarea>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no
             fim do próprio formulário, com exportação, edição e exclusão. A legenda
             é entidade de CSV (§16); o tipo de legenda não tem arquivo. -->
        <section class="gs-cadastrados-embutidos"
            aria-label={ehLegenda ? 'Legendas cadastradas' : 'Tipos de legenda cadastrados'}>
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">
                {ehLegenda ? 'Legendas cadastradas' : 'Tipos de legenda cadastrados'}
            </h4>
            {#if ehLegenda}
                <BotaoExportar {config} entidade="legenda" {aoErro} />
            {/if}
            <ListaLegendas {config} {entidade} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={ehLegenda ? 'Salvar legenda' : 'Salvar tipo de legenda'}
    mensagem={`Salvar "${nome.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
