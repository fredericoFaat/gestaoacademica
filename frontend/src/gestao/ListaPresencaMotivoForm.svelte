<script lang="ts">
    /**
     * Etapa Motivo de ausência da lista de presença (§16).
     *
     * A etapa não cadastra motivo: mostra as **legendas** marcadas como
     * **Motivo de ausência** em *Nova modalidade de fluxo, check-list, legenda e
     * ações* — são elas que o responsável pela primeira tarefa escolhe para cada
     * estudante ausente, sem cópia intermediária. Aqui só fica o **tempo limite**
     * da lista.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let { config, aoSalvo, aoErro }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    let tempolimite = $state(0);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o tempo limite da lista. */
    onMount(async () => {
        const lista = await operationApi<{ tempolimite: number }>(
            config.apiUrl, config.sesskey, 'lista_presenca_listar');
        carregando = false;
        if (lista.ok) {
            tempolimite = Number(lista.tempolimite ?? 0);
        }
    });

    /** Valida o tempo limite antes de abrir a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (tempolimite <= 0) {
            erro = 'Informe o tempo limite da lista em minutos (maior que zero).';
            return;
        }
        confirmar = true;
    }

    /** Grava o tempo limite da lista (os motivos vêm das legendas). */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey,
            'lista_presenca_salvar', {
                entidade: 'motivo',
                tempolimite,
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`Tempo limite da lista gravado: ${tempolimite} minuto(s).`);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">Novo: Tempo limite</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-lpm-tempo">Tempo limite (minutos)</label>
            <input id="gs-lpm-tempo" class="sys-input" type="number" min="1" max="1440" required
                bind:value={tempolimite} />
            <p class="sys-muted">
                Minutos para montar a lista depois do início do primeiro evento dela.
            </p>

            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar tempo limite"
    mensagem={`Gravar o tempo limite de ${tempolimite} minuto(s) para montar a lista? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>


