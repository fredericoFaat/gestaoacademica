<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Etapa Modalidade de check-list do fluxo de informes (§11).
     *
     * O cadastro é reutilizável: os itens são copiados para cada informe no
     * encaminhamento, então editar a modalidade depois não muda o que já foi enviada.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeChecklistInforme } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaModalidadesChecklistInforme from './ListaModalidadesChecklistInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, ClipboardListOutline } from 'flowbite-svelte-icons';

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
        /** Modalidade em edição carregado pela lista; nulo cria um novo. */
        registro?: ModalidadeChecklistInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida de modalidades cadastradas. */
        aoErro: (mensagem: string) => void;
        aoEditar: (modalidade: ModalidadeChecklistInforme) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir uma modalidade.
    let versaoListas = $state(0);

    let codigo = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Uma linha por item; a ordem da lista é a ordem da check-list.
    let itens = $state<string[]>(['']);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o próximo código Modalidade_de_check-list_ na criação; na edição o código vem do registro. */
    onMount(async () => {
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            itens = registro.itens.length ? registro.itens.map((item) => item.texto) : [''];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidade' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = c.error;
        }
    });

    /** Acrescenta uma linha vazia no fim da lista de itens. */
    function adicionarItem(): void {
        itens = [...itens, ''];
    }

    /** Remove a linha do item; a numeração é recalculada pela própria lista. */
    function removerItem(indice: number): void {
        itens = itens.filter((_, atual) => atual !== indice);
    }

    /** Valida código e itens antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'O título da modalidade de check-list ainda não foi gerada. Atualize a página e tente de novo.';
            return;
        }
        if (!itens.some((texto) => texto.trim() !== '')) {
            erro = 'Cadastre ao menos um item na check-list.';
            return;
        }
        if (itens.some((texto) => texto.trim() === '')) {
            erro = 'Preencha o texto de todos os itens ou remova a linha em branco.';
            return;
        }
        confirmar = true;
    }

    /** Grava a modalidade; a API revalida os itens e o código. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = itens.map((texto) => texto.trim()).filter((texto) => texto !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            itens: lista.map((texto) => ({ texto })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de check-list salva.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo Modalidade_de_check-list_ para não tentar gravar o mesmo código de novo.
        itens = [''];
        descricao = '';
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidade' });
        codigo = c.ok ? c.codigo : '';
    }

    /** Limpa o preenchimento mantendo o código já sugerido. */
    function limpar(): void {
        descricao = '';
        arquivado = false;
        itens = [''];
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
        <span class="gs-acesso-icone" aria-hidden="true"><ClipboardListOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-mc-titulo">
                {registro ? 'Editar modalidade de check-list' : 'Nova modalidade de check-list'}
            </h3>
            <p class="sys-muted">
                {registro ? 'Ajuste os itens da modalidade de check-list.' : 'Cadastre os itens que serão copiados para cada informe.'}
            </p>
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
        <form class="gs-acesso-form" aria-labelledby="gs-mc-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da modalidade
                </legend>
                <p class="sys-muted">A descrição é opcional e ajuda a identificar a modalidade.</p>
                <label class="sys-label" for="gs-mc-descricao">Descrição</label>
                <textarea id="gs-mc-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="gs-mc-arquivado" bind:arquivado />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Itens da check-list
                </legend>
                <p class="sys-muted">A ordem abaixo é a ordem em que os itens aparecem no informe.</p>
                {#each itens as texto, indice (indice)}
                    <div class="gs-item-linha">
                        <span class="sys-muted gs-item-numero">{indice + 1}.</span>
                        <input class="sys-campo gs-item-campo" type="text" required maxlength="500"
                            placeholder="Texto do item"
                            aria-label={`Texto do item ${indice + 1}`} bind:value={itens[indice]} />
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            disabled={itens.length <= 1} onclick={() => removerItem(indice)}>
                            Remover<span class="sr-only"> o item {indice + 1}</span>
                        </button>
                    </div>
                {/each}
                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionarItem}>
                        Acrescentar item
                    </button>
                </div>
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
        <!-- Modalidades cadastradas: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Modalidades de check-list cadastrados</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaModalidadesChecklistInforme {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} />
            </div>
        </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de check-list"
    mensagem={`Salvar a modalidade de check-list "${codigo.trim()}" com ${itens.filter((texto) => texto.trim() !== '').length} item(ns)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-mc-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Modalidade_de_check-list_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-item-linha {
        display: flex;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-item-numero {
        min-width: 1.5rem;
        text-align: right;
    }
    .gs-item-campo {
        flex: 1 1 auto;
    }
</style>
