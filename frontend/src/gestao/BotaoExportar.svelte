<script lang="ts">
    import { operationApi } from '../lib/api';
    import { baixarArquivo, TIPO_CSV } from '../lib/arquivo';
    import type { ConfigApp } from '../lib/mount';
    import Botao from '../lib/ui/Botao.svelte';
    import type { EntidadeCsv } from './types';

    let { config, entidade = null, acao = 'exportar', rotulo = 'Exportar CSV', arquivo, payload = {}, aoErro }: {
        config: ConfigApp;
        /**
         * Entidade do CSV (`csv::ENTIDADES`). Fica `null` na exportação que não é
         * de cadastro — como o Avisos —, que só informa a `acao`.
         */
        entidade?: EntidadeCsv | null;
        /** Ação da API que devolve `{csv}`; a padrão recebe a entidade no payload. */
        acao?: string;
        rotulo?: string;
        /** Nome do arquivo baixado; o padrão é `<entidade>s.csv`. */
        arquivo?: string;
        /** Dados extras da ação, para a exportação que depende de uma escolha da tela. */
        payload?: Record<string, unknown>;
        aoErro: (mensagem: string) => void;
    } = $props();

    let ocupado = $state(false);

    /** Baixa os registros no mesmo formato CSV usado pela exportação das etapas. */
    async function exportar(): Promise<void> {
        ocupado = true;
        const dados: Record<string, unknown> = { ...payload };
        if (entidade) {
            dados.entidade = entidade;
        }
        const resposta = await operationApi<{ csv: string }>(
            config.apiUrl, config.sesskey, acao, dados,
        );
        ocupado = false;
        if (!resposta.ok) {
            aoErro(resposta.error);
            return;
        }
        baixarArquivo(arquivo ?? (entidade ? `${entidade}s.csv` : 'exportacao.csv'), resposta.csv, TIPO_CSV);
    }
</script>

<div class="gs-barra">
    <Botao variante="contorno" onclick={() => void exportar()} disabled={ocupado}>{rotulo}</Botao>
</div>

<style>
    .gs-barra {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 0.5rem;
    }
</style>
