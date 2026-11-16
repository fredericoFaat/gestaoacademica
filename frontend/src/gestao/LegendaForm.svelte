<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Etapa Legenda do atalho "Modalidade de fluxo, check-list e legenda" (§11).
     *
     * Cada legenda pertence a uma **categoria**. As categorias de sistema
     * Motivos de ausência e Fatos observados são as que alimentam a lista de
     * presença e o diário de instrução: a marcação desses dois serviços é
     * derivada da categoria, não escolhida aqui. As demais categorias (inclusive
     * as antigas sem categoria) deixam a legenda disponível para o informe; o
     * serviço não é escolhido na tela.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CategoriaLegenda, RegistroLegenda } from '../lib/types';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaLegendas from './ListaLegendas.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, TagOutline } from 'flowbite-svelte-icons';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Legenda em edição carregada pela lista; nulo cria uma nova. */
        registro?: RegistroLegenda | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroLegenda) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);
    // Serviço escolhido no filtro da lista: recorta a tabela e a exportação do CSV.
    let filtroServico = $state('');

    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let categoriaid = $state(0);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Categorias cadastradas: a legenda escolhe uma; as duas de sistema definem
    // o serviço que a usa automaticamente.
    let categorias = $state<CategoriaLegenda[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let categoriaSelecionada = $derived(categorias.find((categoria) => categoria.id === categoriaid) ?? null);

    /** Carrega as categorias e o próximo código Legenda_ (na edição, o código vem do registro). */
    onMount(async () => {
        const listaR = await operationApi<{ categorias: CategoriaLegenda[] }>(
            config.apiUrl, config.sesskey, 'legenda_listar');
        if (listaR.ok) {
            categorias = listaR.categorias ?? [];
        }
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            categoriaid = Number(registro.categoriaid ?? 0);
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo');
        carregando = false;
        codigo = c.ok ? c.codigo : '';
        if (!c.ok) {
            erro = c.error;
        }
    });

    /** Valida os campos e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'O título da legenda ainda não foi gerado. Atualize a página e tente de novo.';
            return;
        }
        if (!categoriaid) {
            erro = 'Escolha a modalidade da legenda.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a legenda; a API revalida código, sigla, categoria e usos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            sigla: sigla.trim(),
            categoriaid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Legenda salva.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código para não tentar gravar o mesmo de novo.
        sigla = '';
        descricao = '';
        arquivado = false;
        categoriaid = 0;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Limpa o preenchimento mantendo o código já sugerido. */
    function limpar(): void {
        sigla = '';
        descricao = '';
        arquivado = false;
        categoriaid = 0;
        erro = '';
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
        <span class="gs-acesso-icone" aria-hidden="true"><TagOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-lg-titulo">{registro ? 'Editar legenda' : 'Nova legenda'}</h3>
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
        <form class="gs-acesso-form" aria-labelledby="gs-lg-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da legenda
                </legend>
                <label class="sys-label" for="gs-lg-categoria">Modalidade de legenda</label>
                <select id="gs-lg-categoria" class="sys-selecao" required bind:value={categoriaid}>
                    <option value={0}>Selecione a modalidade de legenda…</option>
                    {#each categorias as categoria (categoria.id)}
                        <option value={categoria.id}>{categoria.title}</option>
                    {/each}
                </select>
                {#if categorias.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de legenda cadastrada. Crie a modalidade em
                        <strong>Modalidade de legenda</strong> antes de salvar a legenda.
                    </p>
                {:else if categoriaSelecionada?.tipo === 'motivoausencia'}
                    <p class="sys-muted">Esta legenda será usada como motivo de ausência na lista de presença.</p>
                {:else if categoriaSelecionada?.tipo === 'fatoobservado'}
                    <p class="sys-muted">Esta legenda será usada como fato observado no diário de instrução.</p>
                {:else if categoriaSelecionada}
                    <p class="sys-muted">Esta legenda será usada no formulário.</p>
                {/if}

                <label class="sys-label" for="gs-lg-descricao">Descrição</label>
                <textarea id="gs-lg-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="gs-lg-arquivado" bind:arquivado />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Sigla
                </legend>
                <label class="sys-label" for="gs-lg-sigla">Sigla</label>
                <input id="gs-lg-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} />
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

    {#if !carregando}
        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no
             fim do próprio formulário, com exportação, edição e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Legendas cadastradas</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <BotaoExportar {config} entidade="legenda" payload={{ servico: filtroServico }}
                    {aoErro} />
                <ListaLegendas {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} bind:filtroServico />
            </div>
        </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar legenda"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-lg-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>

