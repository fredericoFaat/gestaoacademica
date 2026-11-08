<script lang="ts">
    /**
     * Metodologia didática (§16): sigla, Título (código Metodologia_, editável
     * no modal de confirmação), a **descrição** opcional e o **passo a passo em
     * HTML**, com prévia logo abaixo do campo. A etapa não pede Nome.
     * * O passo a passo é autoria da própria gestão (a tela exige `manage`), mas
 * passa pela allow-list de `htmlSeguro.ts` antes da prévia — a mesma que o
 * servidor aplica na gravação —, e o que foi retirado aparece num aviso: o que
 * se vê aqui é o que fica gravado.
 */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { Metodologia } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import { sanitizarHtml } from './htmlSeguro';
    import { ChevronDownOutline, LightbulbOutline } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';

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
            sigla = registro.sigla ?? '';
            codigo = registro.title;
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
        if (!codigo.trim()) {
            erro = 'Preencha o título da metodologia didática.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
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
                title: codigo.trim(),
                description: descricao.trim(),
                sigla: sigla.trim(),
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
        await limpar();
    }

    /** Limpa o preenchimento e busca o próximo Título. */
    async function limpar(): Promise<void> {
        sigla = '';
        descricao = '';
        passos = '';
        erro = '';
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

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><LightbulbOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-md-titulo">
                {registro ? 'Editar metodologia didática' : 'Nova metodologia didática'}
            </h3>
            <p class="sys-muted">
                {registro ? 'Ajuste a sigla e o passo a passo da metodologia.' : 'Cadastre a sigla e o passo a passo em HTML da metodologia.'}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-md-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da metodologia
                </legend>
                <p class="sys-muted">A descrição e a sigla são opcionais.</p>
                <label class="sys-label" for="gs-md-descricao">Descrição</label>
                <textarea id="gs-md-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>
                <label class="sys-label" for="gs-md-sigla">Sigla</label>
                <input id="gs-md-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Passo a passo
                </legend>
                <p class="sys-muted">
                    Recebe um código HTML (por exemplo <code>&lt;p&gt;</code>, <code>&lt;ol&gt;</code>,
                    <code>&lt;li&gt;</code>, <code>&lt;strong&gt;</code>). A prévia abaixo mostra o
                    resultado; tags e atributos fora da lista aceita são removidos.
                </p>
                <label class="sys-label" for="gs-md-passos">Passo a passo</label>
                <textarea id="gs-md-passos" class="sys-area-texto gs-metodologia-codigo" rows="10"
                    spellcheck="false" bind:value={passos}></textarea>

                <h4 class="gs-passo-subtitulo">Prévia do passo a passo</h4>
                {#if previa.removidos.length > 0}
                    <!-- A gravação usa a mesma lista: avisar aqui evita a surpresa de um
                         passo a passo diferente do que a tela mostrou. -->
                    <Alerta tom="aviso" papel="status">
                        A prévia removeu {previa.removidos.join(', ')}. O passo a passo é gravado
                        já filtrado.
                    </Alerta>
                {/if}
                {#if passos.trim()}
                    <div class="gs-metodologia-preview" role="region" aria-label="Prévia do passo a passo">
                        <!-- HTML já filtrado por htmlSeguro.ts (mesma lista do servidor). -->
                        {@html previa.html}
                    </div>
                {:else}
                    <p class="sys-vazio">Sem passo a passo: digite o HTML acima para ver a prévia.</p>
                {/if}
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
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar metodologia didática"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-md-codigo-confirmacao" bind:valor={codigo}
            ajuda="Sugerido automaticamente como Metodologia_ + 4 números — o título pode ser editado." />
    {/snippet}
</DialogoConfirmacao>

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
