<script lang="ts">
    /**
     * Etapa Legenda do atalho "Modalidade de fluxo, check-list, legenda e ações" (§11).
     *
     * A legenda não tem tipo: ela é marcada como **motivo de ausência** da lista
     * de presença e/ou **fato observado** do diário de instrução, e essas duas
     * marcações substituem o antigo dropdown. O código Legenda_ é o rótulo e a sigla
     * é o rótulo curto usado no diário.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { RegistroLegenda } from './types';
    import BotaoExportar from './BotaoExportar.svelte';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaLegendas from './ListaLegendas.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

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

    /** Sigla opcional da legenda, com o mesmo limite dos demais cadastros (§6). */
    const MAX_SIGLA = 8;

    let sigla = $state('');
    let codigo = $state('');
    // Usos da legenda: motivo de ausência na lista e fato observado no diário.
    let motivoausencia = $state(false);
    let fatoobservado = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o próximo código Legenda_ na criação; na edição o código vem do registro. */
    onMount(async () => {
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            motivoausencia = Boolean(registro.motivoausencia);
            fatoobservado = Boolean(registro.fatoobservado);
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
        if (sigla.trim().length > MAX_SIGLA) {
            erro = `A sigla deve ter no máximo ${MAX_SIGLA} caracteres.`;
            return;
        }
        if (!motivoausencia && !fatoobservado) {
            erro = 'Marque ao menos um uso da legenda: motivo de ausência ou fato observado.';
            return;
        }
        confirmar = true;
    }

    /** Grava a legenda; a API revalida código, sigla e usos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            sigla: sigla.trim(),
            motivoausencia,
            fatoobservado,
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
        motivoausencia = false;
        fatoobservado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Legenda' : 'Legenda'}</h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-lg-sigla">Sigla</label>
            <input id="gs-lg-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                bind:value={sigla} />
            <p class="sys-muted">Opcional, até {MAX_SIGLA} caracteres.</p>

            <fieldset class="gs-usos">
                <legend>Usos da legenda</legend>
                <label class="gs-uso">
                    <input type="checkbox" bind:checked={motivoausencia} />
                    <span>Motivos de ausência</span>
                </label>
                <label class="gs-uso">
                    <input type="checkbox" bind:checked={fatoobservado} />
                    <span>Fatos observados</span>
                </label>
            </fieldset>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no
             fim do próprio formulário, com exportação, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Legendas cadastradas">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Legendas cadastradas</h4>
            <BotaoExportar {config} entidade="legenda" {aoErro} />
            <ListaLegendas {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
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
        <CodigoConfirmacao id="gs-lg-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Legenda_ + 4 números" />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-usos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem 1.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-usos legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-uso {
        display: flex;
        align-items: center;
        gap: 0.45rem;
    }
</style>
