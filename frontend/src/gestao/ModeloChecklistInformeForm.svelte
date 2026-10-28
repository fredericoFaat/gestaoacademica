<script lang="ts">
    /**
     * Etapa Modelo de check-list do fluxo de informes (§11).
     *
     * O cadastro é reutilizável: os itens são copiados para cada informe no
     * encaminhamento, então editar o modelo depois não muda o que já foi enviado.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloChecklistInforme } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaModelosChecklistInforme from './ListaModelosChecklistInforme.svelte';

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
        /** Modelo em edição carregado pela lista; nulo cria um novo. */
        registro?: ModeloChecklistInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida de modelos cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (modelo: ModeloChecklistInforme) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um modelo.
    let versaoListas = $state(0);

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Uma linha por item; a ordem da lista é a ordem da check-list.
    let itens = $state<string[]>(['']);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o próximo código MCLS na criação; na edição o código vem do registro. */
    onMount(async () => {
        if (registro) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description ?? '';
            itens = registro.itens.length ? registro.itens.map((item) => item.texto) : [''];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelo' });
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

    /** Valida nome, código e itens antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome e o código do modelo de check-list.';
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

    /** Grava o modelo; a API revalida os itens e o código. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = itens.map((texto) => texto.trim()).filter((texto) => texto !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modelo_salvar', {
            id: registro?.id ?? 0,
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
            itens: lista.map((texto) => ({ texto })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modelo de check-list salvo.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo MCLS para não tentar gravar o mesmo código de novo.
        nome = '';
        descricao = '';
        itens = [''];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelo' });
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Modelo de check-list' : 'Novo: Modelo de check-list'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-mc-nome">Nome</label>
            <input id="gs-mc-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-mc-codigo">Código</label>
            <input id="gs-mc-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como MCLS + 4 números.</p>

            <label class="sys-label" for="gs-mc-descricao">Descrição</label>
            <textarea id="gs-mc-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

            <fieldset class="gs-itens">
                <legend>Itens da check-list</legend>
                {#each itens as texto, indice (indice)}
                    <div class="gs-item-linha">
                        <span class="sys-muted gs-item-numero">{indice + 1}.</span>
                        <input class="sys-input gs-item-campo" type="text" required maxlength="500"
                            placeholder="Texto do item"
                            aria-label={`Texto do item ${indice + 1}`} bind:value={itens[indice]} />
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                            disabled={itens.length <= 1} onclick={() => removerItem(indice)}>
                            Remover<span class="sr-only"> o item {indice + 1}</span>
                        </button>
                    </div>
                {/each}
                <div class="gs-rodape">
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionarItem}>
                        Acrescentar item
                    </button>
                </div>
            </fieldset>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Modelos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Modelos de check-list cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Modelos de check-list cadastrados</h4>
            <ListaModelosChecklistInforme {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modelo de check-list"
    mensagem={`Salvar o modelo "${nome.trim()}" com ${itens.filter((texto) => texto.trim() !== '').length} item(ns)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-itens {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-itens legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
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
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
