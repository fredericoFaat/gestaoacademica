<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        Competencia,
        CompetenciaModalidade,
        EntidadeCompetencia,
        Opcao,
        RegistroCompetencia,
    } from '../lib/types';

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
        perfil: 'Perfis por competências cadastrados',
        funcao_cognitiva: 'Funções cognitivas cadastradas',
    };

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    const PREFIXO: Record<EntidadeCompetencia, string> = {
        competencia: 'Competência_',
        perfil: 'Perfil_de_egresso_',
        funcao_cognitiva: 'Função_cognitiva__',
    };
    const ROTULO: Record<EntidadeCompetencia, string> = {
        competencia: 'Competência',
        perfil: 'Perfil por competências',
        funcao_cognitiva: 'Função cognitiva',
    };

    let codigo = $state('');
    // Sigla opcional (até 8 caracteres): no perfil e na função cognitiva. A
    // competência não pede sigla e nem ela nem o perfil pedem descrição.
    let sigla = $state('');
    let competenciaids = $state<number[]>([]);
    let competencias = $state<Competencia[]>([]);
    // Modalidades de competência: multiselect do cadastro de competência.
    let modalidadeids = $state<number[]>([]);
    let modalidades = $state<CompetenciaModalidade[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehCompetencia = $derived(entidade === 'competencia');
    let ehPerfil = $derived(entidade === 'perfil');
    let ehFuncaoCognitiva = $derived(entidade === 'funcao_cognitiva');
    // Nenhuma das etapas pede Nome: o código é o rótulo. O perfil pede a descrição;
    // competência e função cognitiva preservam a que já está gravada.
    let rotuloRegistro = $derived(codigo);
    // O perfil escolhe competências no multiselect (id + nome já cadastrado).
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: competencia.title })),
    );
    // O cadastro de competência escolhe as modalidades cadastradas no atalho próprio.
    let opcoesModalidades = $derived<Opcao[]>(
        modalidades.map((modalidade) => ({ id: modalidade.id, nome: modalidade.title })),
    );
    // Sem a base da etapa não há como cadastrar: o perfil exige competência.
    let semBase = $derived(ehPerfil && competencias.length === 0);

    /** Carrega as competências do perfil e prepara o código do registro. */
    onMount(async () => {
        const [lista, listaModalidades] = await Promise.all([
            operationApi<{ competencias: Competencia[] }>(config.apiUrl, config.sesskey, 'competencia_listar'),
            operationApi<{ registros: CompetenciaModalidade[] }>(config.apiUrl, config.sesskey,
                'competencia_modalidade_listar'),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        competencias = lista.competencias;
        if (listaModalidades.ok) {
            modalidades = listaModalidades.registros;
        }

        if (registro && registro.entidade === entidade) {
            codigo = registro.title;
            sigla = registro.sigla;
            if (registro.entidade === 'perfil') {
                // O perfil não pede Descrição na tela; a gravada é preservada.
                competenciaids = [...registro.competenciaids];
            }
            if (registro.entidade === 'competencia') {
                modalidadeids = [...(registro.modalidadeids ?? [])];
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /**
     * Código automático da etapa ativa (Competência_/Perfil_de_egresso_/
     * Função_cognitiva__ + 4 números).
     *
     * As três etapas seguem o mesmo padrão: o próximo código chega preenchido no
     * modal de confirmação e é editável (§6); a competência deixou de ser a
     * exceção com título digitado do zero.
     */
    async function atualizarCodigo(): Promise<void> {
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
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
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
            title: codigo.trim(),
        };
        // Sigla opcional do perfil e da função cognitiva; a competência não pede.
        dados.sigla = sigla.trim();
        if (ehPerfil) {
            // O perfil não pede Descrição na tela: na edição o valor gravado é
            // preservado (o estado vem do registro) e no cadastro novo entra vazio.
            dados.competenciaids = competenciaids;
        }
        if (ehCompetencia) {
            // Modalidades de competência: opcionais, como no cadastro.
            dados.modalidadeids = modalidadeids;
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
            competenciaids = [];
            modalidadeids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        codigo = '';
        sigla = '';
        competenciaids = [];
        modalidadeids = [];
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
        {editando ? `Editar: ${ROTULO[entidade]}` : `${ROTULO[entidade]}`}
    </h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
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

            {#if !ehCompetencia}
                <label class="sys-label" for="ped-sigla">Sigla</label>
                <input id="ped-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
            {/if}

            {#if ehCompetencia}
                <!-- Modalidades de competência cadastradas no atalho próprio (§16). -->
                <MultiSelect rotulo="Modalidades de competência" opcoes={opcoesModalidades}
                    bind:selecionados={modalidadeids}
                    textoVazio="Nenhuma modalidade de competência cadastrada." />
            {/if}


            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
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
        <CodigoConfirmacao id="ped-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${PREFIXO[entidade]} + 4 números.`} />
    {/snippet}
</DialogoConfirmacao>

