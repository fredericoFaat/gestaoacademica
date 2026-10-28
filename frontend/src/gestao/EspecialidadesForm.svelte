<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from './MultiSelect.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaEspecialidades from './ListaEspecialidades.svelte';
    import type {
        DadosDetalhe,
        EntidadeEspecialidade,
        Opcao,
        RegistroEspecialidade,
    } from './types';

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
        quadro: 'QADR',
        especialidade: 'ESPC',
        certificacao: 'CETF',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do quadro/especialidade, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    // Quadros da especialidade: multisseleção com consulta (MultiSelect).
    let quadroids = $state<number[]>([]);
    let quadros = $state<Opcao[]>([]);
    let carregandoQuadros = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let ehEspecialidade = $derived(passo === 'especialidade');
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

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do passo ativo (QADR/ESPC + 4 números), somente leitura. */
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
            codigo = r.item.code;
            sigla = r.item.sigla ?? '';
            descricao = r.item.description ?? '';
            quadroids = r.entidade === 'especialidade' ? [...r.item.quadroids] : [];
            erro = '';
        } else if (passoAnterior !== atual) {
            idAplicado = 0;
            nome = '';
            sigla = '';
            descricao = '';
            quadroids = [];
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
        if (!nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código.';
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
            code: codigo.trim(),
            sigla,
            description: descricao,
        };
        if (ehEspecialidade) {
            dados.quadroids = quadroids;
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
        quadroids = [];
        await atualizarCodigo();
        if (ehEspecialidade) {
            await carregarQuadros();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        quadroids = [];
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
        {editando ? `Editar: ${ROTULO[passo]}` : `Novo: ${ROTULO[passo]}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacao}>
        <label class="sys-label" for="epc-nome">Nome</label>
        <input id="epc-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

        <label class="sys-label" for="epc-codigo">Código</label>
        <input id="epc-codigo" class="sys-input" type="text" required maxlength="32" readonly
            bind:value={codigo} placeholder={`${PREFIXO[passo]}0001`} />
        <p class="sys-muted">Gerado automaticamente como {PREFIXO[passo]} + 4 números.</p>

        <label class="sys-label" for="epc-sigla">Sigla</label>
        <input id="epc-sigla" class="sys-input" type="text" maxlength="8"
            bind:value={sigla} placeholder="Até 8 caracteres" />

        <label class="sys-label" for="epc-descricao">Descrição</label>
        <textarea id="epc-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

        {#if ehEspecialidade}
            {#if carregandoQuadros}
                <p class="sys-muted" role="status" aria-busy="true">Carregando quadros…</p>
            {:else}
                <MultiSelect rotulo="Quadros" opcoes={quadros} bind:selecionados={quadroids}
                    textoVazio="Nenhum quadro cadastrado. Cadastre um quadro na etapa anterior." />
            {/if}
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
    <section class="gs-cadastrados-embutidos" aria-label={TITULO_LISTA[passo]}>
        <hr class="gs-divisor" />
        <h4 class="gs-passo-subtitulo">{TITULO_LISTA[passo]}</h4>
        <ListaEspecialidades {config} entidade={passo} versao={versaoListas}
            {aoEditar} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
    </section>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[passo].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[passo].toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

