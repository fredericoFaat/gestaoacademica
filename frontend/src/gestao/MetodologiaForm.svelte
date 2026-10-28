<script lang="ts">
    /**
     * Nova metodologia didática (§16): nome, sigla, código MTDD (editável),
     * descrição e o **passo a passo em HTML**, com prévia logo abaixo do campo.
     * * O passo a passo é autoria da própria gestão (a tela exige `manage`), mas
 * passa pela allow-list de `htmlSeguro.ts` antes da prévia — a mesma que o
 * servidor aplica na gravação —, e o que foi retirado aparece num aviso: o que
 * se vê aqui é o que fica gravado.
 */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Metodologia } from './types';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaMetodologias from './ListaMetodologias.svelte';
    import { sanitizarHtml } from './htmlSeguro';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: Metodologia | null;
        aoCancelar?: () => void;
        /** Edição aberta pela lista de cadastradas. */
        aoEditar: (registro: Metodologia) => void;
        /** Detalhe somente leitura aberto pela lista (elevado ao App em §12). */
        aoDetalhar: (registro: Metodologia, gatilho: HTMLElement) => void;
    } = $props();

    /** Sigla opcional, com o mesmo limite dos demais cadastros (§6). */
    const MAX_SIGLA = 8;

    let nome = $state('');
    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let passos = $state('');
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    /** Prévia já filtrada pela allow-list do servidor, com o que foi removido. */
    let previa = $derived(sanitizarHtml(passos));

    /** Carrega o próximo código quando o cadastro é novo. */
    onMount(async () => {
        if (registro) {
            // Edição: o código vem do registro e o backend aceita o valor editado.
            nome = registro.name;
            sigla = registro.sigla ?? '';
            codigo = registro.code;
            descricao = registro.description ?? '';
            passos = registro.passos ?? '';
            carregando = false;
            return;
        }
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'metodologia_proximo_codigo');
        carregando = false;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            erro = r.error;
        }
    });

    /** Valida os campos e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim()) {
            erro = 'Preencha o nome da metodologia didática.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código da metodologia didática.';
            return;
        }
        if (sigla.trim().length > MAX_SIGLA) {
            erro = `A sigla deve ter no máximo ${MAX_SIGLA} caracteres.`;
            return;
        }
        confirmar = true;
    }

    /** Grava a metodologia; o código pode ter sido editado na tela. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number; passos: string }>(config.apiUrl, config.sesskey,
            'metodologia_salvar', {
                id: registro?.id ?? 0,
                name: nome.trim(),
                code: codigo.trim(),
                sigla: sigla.trim(),
                description: descricao,
                passos,
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Metodologia didática salva.');
        versaoListas++;
        if (registro) {
            // O passo a passo volta como foi gravado: o filtro do servidor é a
            // fonte da verdade (a tela pode ter mostrado só o que ele aceitou).
            passos = r.passos;
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código para não tentar gravar o mesmo de novo.
        nome = '';
        sigla = '';
        descricao = '';
        passos = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'metodologia_proximo_codigo');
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
        {registro ? 'Editar: Metodologia didática' : 'Nova metodologia didática'}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-md-nome">Nome</label>
            <input id="gs-md-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-md-sigla">Sigla</label>
            <input id="gs-md-sigla" class="sys-input" type="text" maxlength={MAX_SIGLA}
                bind:value={sigla} />
            <p class="sys-muted">Opcional, até {MAX_SIGLA} caracteres.</p>

            <label class="sys-label" for="gs-md-codigo">Código</label>
            <input id="gs-md-codigo" class="sys-input" type="text" required maxlength="32"
                bind:value={codigo} />
            <p class="sys-muted">
                Sugerido automaticamente como MTDD + 4 números — o código pode ser editado.
            </p>

            <label class="sys-label" for="gs-md-descricao">Descrição</label>
            <textarea id="gs-md-descricao" class="sys-textarea" rows="4"
                bind:value={descricao}></textarea>

            <label class="sys-label" for="gs-md-passos">Passo a passo</label>
            <textarea id="gs-md-passos" class="sys-textarea gs-metodologia-codigo" rows="10"
                spellcheck="false" bind:value={passos}></textarea>
            <p class="sys-muted">
                Recebe um código HTML (por exemplo <code>&lt;p&gt;</code>, <code>&lt;ol&gt;</code>,
                <code>&lt;li&gt;</code>, <code>&lt;strong&gt;</code>). A prévia abaixo mostra o
                resultado; tags e atributos fora da lista aceita são removidos.
            </p>

            <h4 class="gs-passo-subtitulo">Prévia do passo a passo</h4>
            {#if previa.removidos.length > 0}
                <!-- A gravação usa a mesma lista: avisar aqui evita a surpresa de um
                     passo a passo diferente do que a tela mostrou. -->
                <div class="sys-alert sys-alert-warning" role="status">
                    A prévia removeu {previa.removidos.join(', ')}. O passo a passo é gravado
                    já filtrado.
                </div>
            {/if}
            {#if passos.trim()}
                <div class="gs-metodologia-preview" role="region" aria-label="Prévia do passo a passo">
                    <!-- HTML já filtrado por htmlSeguro.ts (mesma lista do servidor). -->
                    {@html previa.html}
                </div>
            {:else}
                <p class="sys-vazio">Sem passo a passo: digite o HTML acima para ver a prévia.</p>
            {/if}

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Cadastrados da etapa: a lista fica no fim do próprio formulário, com
             exportação, edição e exclusão confirmada, como nas demais etapas simples. -->
        <section class="gs-cadastrados-embutidos" aria-label="Metodologias didáticas cadastradas">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Metodologias didáticas cadastradas</h4>
            <BotaoExportar {config} entidade="metodologia" {aoErro} />
            <ListaMetodologias {config} versao={versaoListas} {aoDetalhar} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar metodologia didática"
    mensagem={`Salvar "${nome.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    /* O campo recebe código, não texto: fonte monoespaçada ajuda a conferir as tags. */
    .gs-metodologia-codigo {
        font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
        font-size: 0.85rem;
    }

    .gs-metodologia-preview {
        border: 1px dashed var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        padding: 0.85rem;
        overflow-x: auto;
        color: var(--sys-texto);
    }

    .gs-metodologia-preview :global(p) {
        margin: 0 0 0.5rem;
    }

    .gs-metodologia-preview :global(ul),
    .gs-metodologia-preview :global(ol) {
        margin: 0 0 0.5rem 1.25rem;
        padding-left: 0;
    }

    .gs-metodologia-preview :global(ul) {
        list-style: disc;
    }

    .gs-metodologia-preview :global(ol) {
        list-style: decimal;
    }

    .gs-metodologia-preview :global(li) {
        margin: 0 0 0.25rem;
    }

    .gs-metodologia-preview :global(h1),
    .gs-metodologia-preview :global(h2),
    .gs-metodologia-preview :global(h3) {
        margin: 0 0 0.5rem;
        font-weight: 650;
    }

    .gs-metodologia-preview :global(a) {
        color: var(--sys-brand);
        text-decoration: underline;
    }
</style>
