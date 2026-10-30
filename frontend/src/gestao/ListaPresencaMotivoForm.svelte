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
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { RegistroLegenda } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let { config, aoSalvo, aoErro }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    let legendas = $state<RegistroLegenda[]>([]);
    let tempolimite = $state(0);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Legendas marcadas como motivo de ausência, na ordem do nome. */
    let legendasDoTipo = $derived(
        legendas.filter((legenda) => legenda.motivoausencia),
    );

    /** Carrega as legendas de motivo de ausência e o tempo limite da lista. */
    onMount(async () => {
        const [l, lista] = await Promise.all([
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'motivoausencia' }),
            operationApi<{ tempolimite: number }>(
                config.apiUrl, config.sesskey, 'lista_presenca_listar'),
        ]);
        carregando = false;
        if (l.ok) {
            legendas = l.registros;
        } else {
            aoErro(l.error);
            erro = l.error;
        }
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
    <h3 class="gs-passo-titulo">Novo: Motivo de ausência</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if legendasDoTipo.length === 0}
                <p class="sys-vazio">
                    Nenhuma legenda marcada como motivo de ausência. Marque o uso em
                    <strong>Nova modalidade de fluxo, check-list, legenda e ações</strong>.
                </p>
            {:else}
                <p class="sys-muted">
                    O motivo de cada ausente é a legenda marcada como motivo de ausência —
                    não há cadastro de motivo nesta etapa.
                </p>
                <fieldset class="gs-legendas">
                    <legend>Legendas de motivo de ausência</legend>
                    {#each legendasDoTipo as legenda (legenda.id)}
                        <div class="gs-legenda">
                            <span class="gs-legenda-nome">{legenda.name}</span>
                            <code class="gs-legenda-sigla">{legenda.sigla || SEM_DATA}</code>
                            <code class="gs-legenda-codigo">{legenda.code}</code>
                        </div>
                    {/each}
                </fieldset>
            {/if}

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

<style>
    .gs-legendas {
        display: grid;
        gap: 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-legendas legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-legenda {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-legenda-nome {
        font-weight: 600;
    }
    .gs-legenda-sigla,
    .gs-legenda-codigo {
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
</style>
