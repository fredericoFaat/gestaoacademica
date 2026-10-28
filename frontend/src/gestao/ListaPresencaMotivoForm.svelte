<script lang="ts">
    /**
     * Etapa Motivo de ausência da lista de presença (§11).
     *
     * O motivo não é digitado: o usuário escolhe o **tipo de legenda** e marca as
     * legendas dele. Cada legenda vira um motivo, copiando nome, sigla e código,
     * e o serviço guarda a origem (`legendaid`) para não duplicar na reimportação.
     * O **tempo limite** da lista também fica aqui, desde que o tipo de lista de
     * presença saiu do fluxo.
     *
     * Os motivos já cadastrados ficam no fim desta mesma etapa (a seção
     * Cadastrados não existe para ela): a tabela de `ListaMotivosPresenca` traz a
     * exportação, o detalhe e a exclusão sem trocar de seção.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, MotivoListaPresenca, RegistroLegenda } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaMotivosPresenca from './ListaMotivosPresenca.svelte';

    let { config, aoSalvo, aoErro, aoDetalhar }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de criar ou excluir um motivo.
    let versaoMotivos = $state(0);

    let tiposLegenda = $state<RegistroLegenda[]>([]);
    let legendas = $state<RegistroLegenda[]>([]);
    let motivos = $state<MotivoListaPresenca[]>([]);
    let tipolegendaid = $state(0);
    // Legendas marcadas para virar motivo, na ordem em que aparecem.
    let marcadas = $state<number[]>([]);
    let tempolimite = $state(0);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Legendas do tipo escolhido, na ordem do nome. */
    let legendasDoTipo = $derived(
        legendas.filter((legenda) => legenda.tipoid === tipolegendaid),
    );
    /** Ids de legendas que já geraram um motivo (a reimportação não duplica). */
    let jaCriadas = $derived(
        new Set(motivos.map((motivo) => Number(motivo.legendaid ?? 0)).filter((id) => id > 0)),
    );

    /** Carrega os tipos de legenda, as legendas, os motivos e o tempo limite. */
    onMount(async () => {
        const [t, l, lista] = await Promise.all([
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { entidade: 'tipo' }),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { entidade: 'legenda' }),
            operationApi<{ motivos: MotivoListaPresenca[]; tempolimite: number }>(
                config.apiUrl, config.sesskey, 'lista_presenca_listar'),
        ]);
        carregando = false;
        if (t.ok) {
            tiposLegenda = t.registros;
        } else {
            erro = t.error;
        }
        if (l.ok) {
            legendas = l.registros;
        }
        if (lista.ok) {
            motivos = lista.motivos ?? [];
            tempolimite = Number(lista.tempolimite ?? 0);
        }
    });

    /** Ao escolher o tipo, carrega as legendas dele já marcadas. */
    function selecionarTipo(): void {
        erro = '';
        marcadas = legendasDoTipo.map((legenda) => legenda.id);
    }

    /** Alterna a legenda marcada. */
    function alternar(id: number): void {
        marcadas = marcadas.includes(id)
            ? marcadas.filter((valor) => valor !== id)
            : [...marcadas, id];
    }

    /** Valida tipo, legendas e tempo limite antes de abrir a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipolegendaid) {
            erro = 'Escolha o tipo de legenda para carregar as legendas.';
            return;
        }
        if (marcadas.length === 0) {
            erro = 'Marque ao menos uma legenda para criar os motivos de ausência.';
            return;
        }
        if (tempolimite <= 0) {
            erro = 'Informe o tempo limite da lista em minutos (maior que zero).';
            return;
        }
        confirmar = true;
    }

    /** Cria um motivo por legenda marcada e grava o tempo limite da lista. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ criados?: number }>(config.apiUrl, config.sesskey,
            'lista_presenca_salvar', {
                entidade: 'motivo',
                tipolegendaid,
                legendaids: marcadas,
                tempolimite,
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const criados = Number(r.criados ?? 0);
        aoSalvo(criados > 0
            ? `${criados} motivo(s) de ausência criado(s) a partir das legendas.`
            : 'Nenhum motivo novo: as legendas marcadas já estavam cadastradas.');
        const lista = await operationApi<{ motivos: MotivoListaPresenca[]; tempolimite: number }>(
            config.apiUrl, config.sesskey, 'lista_presenca_listar');
        if (lista.ok) {
            motivos = lista.motivos ?? [];
            tempolimite = Number(lista.tempolimite ?? 0);
        }
        versaoMotivos++;
    }

    /** Exclusão na lista embutida: recarrega os motivos e mantém os selos em dia. */
    function excluiu(mensagem: string): void {
        versaoMotivos++;
        aoSalvo(mensagem);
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
            <label class="sys-label" for="gs-lpm-tipo-legenda">Tipo de legenda</label>
            <select id="gs-lpm-tipo-legenda" class="sys-select" required bind:value={tipolegendaid}
                onchange={selecionarTipo}>
                <option value={0}>Selecione o tipo de legenda…</option>
                {#each tiposLegenda as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            <p class="sys-muted">
                As legendas do tipo escolhido viram motivos de ausência, com a sigla e o código
                de cada legenda.
            </p>

            {#if tipolegendaid > 0}
                {#if legendasDoTipo.length === 0}
                    <p class="sys-vazio">Este tipo de legenda não tem legendas cadastradas.</p>
                {:else}
                    <fieldset class="gs-legendas">
                        <legend>Legendas do tipo</legend>
                        {#each legendasDoTipo as legenda (legenda.id)}
                            {@const jaCriada = jaCriadas.has(legenda.id)}
                            <label class="gs-legenda">
                                <input type="checkbox" checked={marcadas.includes(legenda.id)}
                                    onchange={() => alternar(legenda.id)} />
                                <span class="gs-legenda-nome">{legenda.name}</span>
                                <code class="gs-legenda-sigla">{legenda.sigla || '—'}</code>
                                <code class="gs-legenda-codigo">{legenda.code}</code>
                                {#if jaCriada}
                                    <span class="sys-badge sys-badge-success">Já é motivo</span>
                                {/if}
                            </label>
                        {/each}
                    </fieldset>
                {/if}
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

        <!-- Motivos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, para consultar, exportar, abrir o detalhe e excluir sem sair. -->
        <section class="gs-cadastrados-embutidos" aria-label="Motivos de ausência cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Motivos cadastrados</h4>
            <ListaMotivosPresenca {config} versao={versaoMotivos} aoErro={aoErro} aoSucesso={excluiu}
                {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar motivos de ausência"
    mensagem={`Criar os motivos das ${marcadas.length} legenda(s) marcada(s) e gravar o tempo limite de ${tempolimite} minuto(s)? A ação será registrada no histórico de auditoria.`}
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
