<script lang="ts">
    /**
     * Modalidade de competência (§6/§16): cadastro de etapa única com **sigla**
     * opcional, **descrição** opcional e **Título** — o código
     * `Modalidade_de_competência_` + 4 números, editável no modal de
     * confirmação. A etapa não pede Nome: o Título é o rótulo do registro.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CompetenciaModalidade } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: CompetenciaModalidade | null;
        aoCancelar?: () => void;
    } = $props();

    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o próximo código quando o cadastro é novo. */
    onMount(async () => {
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            carregando = false;
            return;
        }
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_proximo_codigo');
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
            erro = 'Preencha o título da modalidade de competência.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a modalidade; o código pode ter sido editado na tela. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_salvar', {
                id: registro?.id ?? 0,
                title: codigo.trim(),
                sigla: sigla.trim(),
                description: descricao.trim(),
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de competência salva.');
        if (registro) {
            // Ao editar, o formulário continua aberto com o que ficou gravado.
            return;
        }
        // Na criação o componente continua montado: limpa e busca o próximo código.
        sigla = '';
        descricao = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Erros do formulário também chegam pela prop do App (toast do topo). */
    function mostrarErro(mensagem: string): void {
        erro = mensagem;
        aoErro(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {registro ? 'Editar: Modalidade de competência' : 'Modalidade de competência'}
    </h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-cm-sigla">Sigla</label>
            <input id="gs-cm-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                bind:value={sigla} />
            <p class="sys-muted">Opcional, até {MAX_SIGLA} caracteres.</p>

            <label class="sys-label" for="gs-cm-descricao">Descrição</label>
            <textarea id="gs-cm-descricao" class="sys-area-texto" rows="4"
                bind:value={descricao}></textarea>
            <p class="sys-muted">Opcional: para que serve esta modalidade de competência.</p>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de competência"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-cm-codigo-confirmacao" bind:valor={codigo}
            ajuda="Sugerido automaticamente como Modalidade_de_competência_ + 4 números — o título pode ser editado." />
    {/snippet}
</DialogoConfirmacao>
