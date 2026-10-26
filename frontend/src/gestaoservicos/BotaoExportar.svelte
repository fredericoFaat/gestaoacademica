<script lang="ts">
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { EntidadeCsv } from './types';

    let { config, entidade, rotulo = 'Exportar CSV', arquivo, aoErro }: {
        config: ConfigApp;
        entidade: EntidadeCsv;
        rotulo?: string;
        /** Nome do arquivo baixado; o padrão é `<entidade>s.csv`. */
        arquivo?: string;
        aoErro: (mensagem: string) => void;
    } = $props();

    let ocupado = $state(false);

    /** Baixa os cadastros da entidade no mesmo formato aceito pela importação. */
    async function exportar(): Promise<void> {
        ocupado = true;
        const resposta = await operationApi<{ csv: string }>(
            config.apiUrl, config.sesskey, 'exportar', { entidade },
        );
        ocupado = false;
        if (!resposta.ok) {
            aoErro(resposta.error);
            return;
        }
        const url = URL.createObjectURL(new Blob([resposta.csv], { type: 'text/csv;charset=utf-8' }));
        const link = document.createElement('a');
        link.href = url;
        link.download = arquivo ?? `${entidade}s.csv`;
        link.click();
        URL.revokeObjectURL(url);
    }
</script>

<div class="gs-barra">
    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportar} disabled={ocupado}>
        {rotulo}
    </button>
</div>

<style>
    .gs-barra {
        display: flex;
        justify-content: flex-end;
        margin-bottom: 0.5rem;
    }
</style>
