<script lang="ts">
    /**
     * Detalhe somente leitura do fato observado da etapa do diário de instrução (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App, e devolve o foco ao botão "Detalhes" da lista. Mostra o cadastro, a
     * legenda de origem e o histórico de auditoria da entidade `diario_fato`.
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import AuditoriaLista from '../lib/AuditoriaLista.svelte';
    import { dataHora, SEM_DATA } from '../lib/datas';
    import type { Auditoria, DiarioFato } from './types';

    let { config, registro, aoFechar }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: DiarioFato;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DiarioFato | null>(null);
    let historico = $state<Auditoria[]>([]);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const [resposta, respostaHistorico] = await Promise.all([
            operationApi<{ registro: DiarioFato }>(config.apiUrl, config.sesskey,
                'diario_fato_detalhar', { id: registro.id }),
            operationApi<{ registros: Auditoria[] }>(config.apiUrl, config.sesskey,
                'auditoria_listar', { entidade: 'diario_fato', itemid: registro.id }),
        ]);
        carregando = false;
        if (resposta.ok) {
            detalhe = resposta.registro;
        } else {
            erro = resposta.error;
        }
        if (respostaHistorico.ok) {
            historico = respostaHistorico.registros;
        }
    }

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
        void carregar();
    });
</script>

<div class="sys-drawer-direita" role="dialog" aria-labelledby="gs-fo-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-fo-detalhe-titulo">{registro.name || 'Fato observado'}</h2>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-drawer-corpo gs-detalhe" aria-busy={carregando}>
        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {:else if carregando}
            <p class="sys-muted" role="status">Carregando…</p>
        {:else if detalhe}
            <dl>
                <dt>Título</dt>
                <dd>{detalhe.name || SEM_DATA}</dd>
                <dt>Sigla</dt>
                <dd>{detalhe.sigla || SEM_DATA}</dd>
                <dt>Código</dt>
                <dd><code>{detalhe.code || SEM_DATA}</code></dd>
                <dt>Legenda de origem</dt>
                <dd>{detalhe.legendaid > 0 ? `Legenda #${detalhe.legendaid}` : SEM_DATA}</dd>
                <dt>Origem</dt>
                <dd>{detalhe.listaid && detalhe.listaid > 0
                    ? `Diário de instrução #${detalhe.listaid}`
                    : 'Catálogo da etapa Fato observado'}</dd>
                <dt>Criado em</dt>
                <dd>{detalhe.timecreated ? dataHora(detalhe.timecreated) : SEM_DATA}</dd>
                <dt>Alterado em</dt>
                <dd>{detalhe.timemodified ? dataHora(detalhe.timemodified) : SEM_DATA}</dd>
            </dl>

            <h3 class="sys-card-title">Histórico</h3>
            {#if historico.length === 0}
                <p class="sys-vazio">Nenhuma gravação registrada.</p>
            {:else}
                <AuditoriaLista registros={historico} />
            {/if}
        {/if}
    </div>
</div>
