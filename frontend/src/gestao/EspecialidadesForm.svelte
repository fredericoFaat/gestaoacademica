<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaEspecialidades from './ListaEspecialidades.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { AwardOutline, BadgeCheckOutline, ChevronDownOutline, LayersOutline } from 'flowbite-svelte-icons';
    import type {
        DadosDetalhe,
        EntidadeEspecialidade,
        Opcao,
        RegistroEspecialidade,
    } from '../lib/types';

    // O passo fica no App (bindable) e define a etapa do formulário e a lista.
    let {
        config,
        aoSalvo,
        passo = $bindable('quadro'),
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        passo?: EntidadeEspecialidade;
        /** Quadro ou especialidade em edição vindo da lista; nulo cria um novo. */
        registro?: RegistroEspecialidade | null;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroEspecialidade) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Títulos da lista embutida, uma por etapa.
    const TITULO_LISTA: Record<EntidadeEspecialidade, string> = {
        quadro: 'Quadros cadastrados',
        especialidade: 'Especialidades cadastradas',
        certificacao: 'Certificações cadastradas',
    };

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    const ROTULO: Record<EntidadeEspecialidade, string> = {
        quadro: 'Quadro',
        especialidade: 'Especialidade',
        certificacao: 'Certificação',
    };
    const PREFIXO: Record<EntidadeEspecialidade, string> = {
        quadro: 'Quadro_',
        especialidade: 'Especialidade_',
        certificacao: 'Certificação_',
    };
    // O Novo segue o desenho do Acesso de informe (§12): hero, blocos numerados
    // e ações no fim.
    const TITULO: Record<EntidadeEspecialidade, string> = {
        quadro: 'Novo quadro',
        especialidade: 'Nova especialidade',
        certificacao: 'Nova certificação',
    };
    const TITULO_EDICAO: Record<EntidadeEspecialidade, string> = {
        quadro: 'Editar quadro',
        especialidade: 'Editar especialidade',
        certificacao: 'Editar certificação',
    };
    const BLOCO_DADOS: Record<EntidadeEspecialidade, string> = {
        quadro: 'Dados do quadro',
        especialidade: 'Dados da especialidade',
        certificacao: 'Dados da certificação',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do quadro/especialidade, com até 8 caracteres.
    let sigla = $state('');
    // Descrição opcional de quadro, especialidade e certificação.
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Quadros da especialidade: multisseleção com consulta (MultiSelect).
    let quadroids = $state<number[]>([]);
    let quadros = $state<Opcao[]>([]);
    let carregandoQuadros = $state(true);
    // Perfis por competências da certificação: multisseleção opcional.
    let perfilids = $state<number[]>([]);
    let perfis = $state<Opcao[]>([]);
    let carregandoPerfis = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let ehEspecialidade = $derived(passo === 'especialidade');
    let ehCertificacao = $derived(passo === 'certificacao');
    // Quadro, especialidade e certificação têm descrição opcional.
    let temDescricao = $derived(true);
    // As três etapas são identificadas pelo código: nenhuma pede nome.
    let editando = $derived(registro?.entidade === passo);

    /** Carrega os quadros cadastrados para a multisseleção da especialidade. */
    async function carregarQuadros(): Promise<void> {
        const r = await operationApi<{ quadros: { id: number; name: string }[] }>(
            config.apiUrl,
            config.sesskey,
            'especialidade_listar',
        );
        carregandoQuadros = false;
        if (r.ok) {
            quadros = r.quadros.map((quadro) => ({ id: Number(quadro.id), nome: quadro.name }));
        } else {
            erro = r.error;
        }
    }

    /** Carrega os perfis por competências para a multisseleção da certificação. */
    async function carregarPerfis(): Promise<void> {
        const r = await operationApi<{ perfis: { id: number; title: string }[] }>(
            config.apiUrl,
            config.sesskey,
            'competencia_listar',
        );
        carregandoPerfis = false;
        if (r.ok) {
            perfis = (r.perfis ?? []).map((perfil) => ({ id: Number(perfil.id), nome: perfil.title }));
        } else {
            erro = r.error;
        }
    }

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do passo ativo (Quadro_/Especialidade_ + 4 números), somente leitura. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl,
            config.sesskey,
            'especialidade_proximo_codigo',
            { campo: passo },
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    onMount(() => {
        void carregarQuadros();
        void carregarPerfis();
        void atualizarCodigo();
    });

    // O mesmo efeito trata entrada/saída de edição e troca de passo. Sem o
    // 'passoAnterior', limpar o registro depois de salvar apagaria o formulário
    // antes de o usuário ver a confirmação.
    let passoAnterior: EntidadeEspecialidade | null = null;
    let idAplicado = 0;
    $effect(() => {
        const atual = passo;
        const r = registro;
        if (r && r.entidade === atual && r.item.id !== idAplicado) {
            idAplicado = r.item.id;
            nome = r.item.name;
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigo++;
            codigo = r.item.title;
            sigla = r.item.sigla ?? '';
            descricao = r.item.description ?? '';
            arquivado = estaArquivado((r.item as { arquivado?: unknown }).arquivado);
            quadroids = r.entidade === 'especialidade' ? [...r.item.quadroids] : [];
            perfilids = r.entidade === 'certificacao' ? [...(r.item.perfilids ?? [])] : [];
            erro = '';
        } else if (passoAnterior !== atual) {
            idAplicado = 0;
            nome = '';
            sigla = '';
            descricao = '';
            arquivado = false;
            quadroids = [];
            perfilids = [];
            erro = '';
            void atualizarCodigo();
        }
        passoAnterior = atual;
    });

    // O drawer mantém o componente montado entre as etapas: ao entrar em
    // Especialidade, reconsulta os quadros para trazer o que acabou de ser criado.
    let quadrosDaEtapa = true;
    $effect(() => {
        if (passo !== 'especialidade') {
            quadrosDaEtapa = false;
            return;
        }
        if (quadrosDaEtapa) return;
        quadrosDaEtapa = true;
        void carregarQuadros();
    });

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
        if (ehEspecialidade && quadroids.length === 0) {
            erro = 'Selecione ao menos um quadro para a especialidade.';
            return;
        }
        confirmar = true;
    }

    /** Grava o quadro ou a especialidade depois do aceite. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            entidade: passo,
            name: nome.trim(),
            title: codigo.trim(),
            sigla,

        };
        if (temDescricao) {
            dados.description = descricao.trim();
            dados.arquivado = arquivado;
        }
        if (ehEspecialidade) {
            dados.quadroids = quadroids;
        }
        if (ehCertificacao) {
            dados.perfilids = perfilids;
        }
        if (registro?.entidade === passo) {
            dados.id = registro.item.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'especialidade_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[passo]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        versaoListas++;
        nome = '';
        sigla = '';
        descricao = '';
        arquivado = false;
        quadroids = [];
        perfilids = [];
        await atualizarCodigo();
        if (ehEspecialidade) {
            await carregarQuadros();
        }
    }

    /** Limpa o formulário e volta ao código automático da etapa. */
    function limpar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        arquivado = false;
        quadroids = [];
        perfilids = [];
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true">
            {#if passo === 'quadro'}
                <LayersOutline />
            {:else if passo === 'especialidade'}
                <AwardOutline />
            {:else}
                <BadgeCheckOutline />
            {/if}
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-epc-titulo">
                {editando ? TITULO_EDICAO[passo] : TITULO[passo]}
            </h3>
            {#if editando}
                <p class="sys-muted">Ajuste os dados de “{nome || codigo}”.</p>
            {/if}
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

    <form class="gs-acesso-form" aria-labelledby="gs-epc-titulo" onsubmit={pedirConfirmacao}>
        <fieldset class="gs-acesso-bloco">
            <legend class="gs-acesso-legenda">
                <span class="gs-acesso-numero" aria-hidden="true">1</span> {BLOCO_DADOS[passo]}
            </legend>
            {#if temDescricao}
                <label class="sys-label" for="epc-descricao">Descrição</label>
                <textarea id="epc-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="epc-arquivado" bind:arquivado />
            {/if}
        </fieldset>

        <fieldset class="gs-acesso-bloco">
            <legend class="gs-acesso-legenda">
                <span class="gs-acesso-numero" aria-hidden="true">2</span> Sigla
            </legend>
            <label class="sys-label" for="epc-sigla">Sigla</label>
            <input id="epc-sigla" class="sys-campo" type="text" maxlength="8"
                bind:value={sigla} placeholder="Até 8 caracteres" />
        </fieldset>

        {#if ehCertificacao}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Perfis por competências
                </legend>
                {#if carregandoPerfis}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando perfis…</p>
                {:else}
                    <MultiSelect rotulo="Perfis por competências" opcoes={perfis} bind:selecionados={perfilids}
                        textoVazio="Nenhum perfil por competências cadastrado. Cadastre um perfil no atalho de competências." />
                {/if}
            </fieldset>
        {/if}

        {#if ehEspecialidade}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Quadros
                </legend>
                {#if carregandoQuadros}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando quadros…</p>
                {:else}
                    <MultiSelect rotulo="Quadros" opcoes={quadros} bind:selecionados={quadroids}
                        textoVazio="Nenhum quadro cadastrado. Cadastre um quadro na etapa anterior." />
                {/if}
            </fieldset>
        {/if}

        <div class="gs-acesso-acoes">
            {#if editando}
                <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
            {:else}
                <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
            {/if}
            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                Salvar
            </button>
        </div>
    </form>
    </div>
    </details>

    <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
         do próprio formulário, com exportação, edição, detalhe e exclusão. -->
    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">{TITULO_LISTA[passo]}</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <ListaEspecialidades {config} entidade={passo} versao={versaoListas}
                {aoEditar} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
        </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[passo].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[passo].toLowerCase()} "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="epc-codigo-confirmacao" bind:valor={codigo}
 />
    {/snippet}
</DialogoConfirmacao>

