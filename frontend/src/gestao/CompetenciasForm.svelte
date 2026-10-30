<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type {
        Competencia,
        EntidadeCompetencia,
        Opcao,
        RegistroCompetencia,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeCompetencia;
        /** Tipo, competência ou perfil em edição; nulo cria um novo. */
        registro?: RegistroCompetencia | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroCompetencia) => void;
        aoDetalhar: (registro: RegistroCompetencia, gatilho: HTMLElement) => void;
    } = $props();

    // Títulos da lista embutida, um por etapa.
    const TITULO_LISTA: Record<EntidadeCompetencia, string> = {
        competencia: 'Competências cadastradas',
        perfil: 'Perfis cadastrados',
        funcao_cognitiva: 'Funções cognitivas cadastradas',
    };

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    const PREFIXO: Record<EntidadeCompetencia, string> = {
        competencia: 'COMP',
        perfil: 'PEFL',
        funcao_cognitiva: 'FCOG',
    };
    const ROTULO: Record<EntidadeCompetencia, string> = {
        competencia: 'Competência',
        perfil: 'Perfil',
        funcao_cognitiva: 'Função cognitiva',
    };

    let codigo = $state('');
    // Sigla opcional (até 8 caracteres): só na competência e na função cognitiva.
    // O perfil pede a descrição, em textarea.
    let sigla = $state('');
    let descricao = $state('');
    let competenciaids = $state<number[]>([]);
    let competencias = $state<Competencia[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehCompetencia = $derived(entidade === 'competencia');
    let ehPerfil = $derived(entidade === 'perfil');
    // Nenhuma das etapas pede Nome: o código é o rótulo. O perfil pede a descrição;
    // competência e função cognitiva preservam a que já está gravada.
    let rotuloRegistro = $derived(codigo);
    // O perfil escolhe competências no multiselect (id + nome já cadastrado).
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: `${competencia.name} · ${competencia.code}` })),
    );
    // Sem a base da etapa não há como cadastrar: o perfil exige competência.
    let semBase = $derived(ehPerfil && competencias.length === 0);

    /** Carrega as competências do perfil e prepara o código do registro. */
    onMount(async () => {
        const lista = await operationApi<{
            competencias: Competencia[];
        }>(config.apiUrl, config.sesskey, 'competencia_listar');
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        competencias = lista.competencias;

        if (registro && registro.entidade === entidade) {
            codigo = registro.code;
            if (registro.entidade === 'perfil') {
                // O perfil não tem sigla: a descrição é o campo do cadastro.
                descricao = registro.description ?? '';
                competenciaids = [...registro.competenciaids];
            } else {
                sigla = registro.sigla;
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /**
     * Código automático da etapa ativa (PEFL/FCOG + 4 números).
     *
     * A competência não gera mais o título: quem digita é o usuário, num textarea
     * do modal de confirmação, então a etapa não consulta `competencia_proximo_codigo`.
     */
    async function atualizarCodigo(): Promise<void> {
        if (ehCompetencia) {
            codigo = '';
            return;
        }
        const minha = ++geracaoCodigo;
        const r = ehPerfil
            ? await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'perfil_proximo_codigo')
            : await operationApi<{ codigo: string }>(
                config.apiUrl, config.sesskey, 'competencia_proximo_codigo', { campo: entidade },
            );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
        if (ehPerfil && competenciaids.length === 0) {
            erro = 'Selecione ao menos uma competência para o perfil.';
            return;
        }
        if (!ehPerfil && sigla.trim().length > 8) {
            erro = 'A sigla deve ter no máximo 8 caracteres.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; perfil tem ação própria na API. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            // A tela não pede Nome: o servidor grava o código como rótulo (e
            // preserva o nome já gravado na edição).
            name: '',
            code: codigo.trim(),
        };
        if (ehPerfil) {
            // Perfil: o campo da tela é a descrição (textarea), sem sigla.
            dados.description = descricao.trim();
            dados.competenciaids = competenciaids;
        } else {
            dados.sigla = sigla.trim();
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const acao = ehPerfil ? 'perfil_salvar' : 'competencia_salvar';
        const r = await operationApi(config.apiUrl, config.sesskey, acao, { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        versaoListas++;
        if (!eraEdicao) {
            sigla = '';
            descricao = '';
            competenciaids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        codigo = '';
        sigla = '';
        descricao = '';
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {editando ? `Editar: ${ROTULO[entidade]}` : `Novo: ${ROTULO[entidade]}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Nenhuma competência cadastrada. Cadastre uma competência na etapa
            <strong>Competência</strong> para poder criar um perfil.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if ehPerfil}
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
            {/if}

            {#if ehPerfil}
                <label class="sys-label" for="ped-descricao">Descrição</label>
                <textarea id="ped-descricao" class="sys-textarea" rows="4"
                    bind:value={descricao} placeholder="Descrição do perfil"></textarea>
            {:else}
                <label class="sys-label" for="ped-sigla">Sigla</label>
                <input id="ped-sigla" class="sys-input" type="text" maxlength="8"
                    bind:value={sigla} placeholder="Até 8 caracteres" />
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

        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
             do próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label={TITULO_LISTA[entidade]}>
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">{TITULO_LISTA[entidade]}</h4>
            <ListaCompetencias {config} {entidade} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        {#if ehCompetencia}
            <!-- A competência não tem título automático: o campo é um textarea
                 livre, com o mesmo limite da coluna de código (32). -->
            <label class="sys-label" for="ped-titulo-confirmacao">Título</label>
            <textarea id="ped-titulo-confirmacao" class="sys-textarea" rows="3" maxlength="80"
                bind:value={codigo} placeholder="Título da competência"></textarea>
            <p class="sys-muted">Até 80 caracteres. O título digitado é o gravado.</p>
        {:else}
            <CodigoConfirmacao id="ped-codigo-confirmacao" bind:valor={codigo}
                ajuda={`Gerado automaticamente como ${PREFIXO[entidade]} + 4 números.`} />
        {/if}
    {/snippet}
</DialogoConfirmacao>

