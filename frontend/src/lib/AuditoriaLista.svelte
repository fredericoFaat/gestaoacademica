<script lang="ts">
    import type { AuditoriaLinha } from './auditoria';
    import { SEM_DATA, dataCurta as data } from './datas';

    let { registros }: { registros: AuditoriaLinha[] } = $props();

    /** Rótulos curtos das ações gravadas pela auditoria (§10). */
    const ROTULOS_ACAO: Record<string, string> = {
        salvar: 'Cadastro salvo',
        excluir: 'Cadastro excluído',
        importar: 'Importação',
        estrutura_salvar: 'Estrutura salva',
        estrutura_excluir: 'Estrutura excluída',
        estrutura_vinculo: 'Vínculo salvo',
        enquete_salvar: 'Enquete salva',
        enquete_excluir: 'Registro de enquete excluído',
        caixa_responder: 'Enquete respondida',
        parecer_salvar: 'Parecer registrado',
        etapa_concluir: 'Etapa do fluxo concluída',
        fluxo_tipo_salvar: 'Modalidade de fluxo salva',
        fluxo_tipo_excluir: 'Modalidade de fluxo excluída',
        informe_salvar: 'Formulário encaminhado ou atualizado',
        informe_excluir: 'Formulário excluído',
        especialidade_salvar: 'Quadro ou especialidade salvo',
        especialidade_excluir: 'Quadro ou especialidade excluído',
        competencia_salvar: 'Competência ou função salva',
        competencia_excluir: 'Competência ou função excluída',
        perfil_salvar: 'Perfil salvo',
        perfil_excluir: 'Perfil excluído',
        programacao_salvar: 'Programação salva',
        programacao_evento_salvar: 'Evento da programação salvo',
        programacao_evento_excluir: 'Evento da programação excluído',
        programacao_excluir: 'Programação excluída',
        publicacao_salvar: 'Tipo, modalidade ou aviso salvos',
        publicacao_excluir: 'Tipo, modalidade ou aviso excluídos',
        lista_presenca_salvar: 'Tipo, motivo ou lista de presença salvos',
        lista_presenca_excluir: 'Tipo, motivo ou lista de presença excluídos',
        lista_presenca_motivos: 'Motivos dos ausentes informados',
        metodologia_salvar: 'Metodologia didática salva',
        metodologia_excluir: 'Metodologia didática excluída',
        competencia_modalidade_salvar: 'Modalidade de competência salva',
        competencia_modalidade_excluir: 'Modalidade de competência excluída',
        configuracao_cognitiva_salvar: 'Configuração cognitiva salva',
        configuracao_cognitiva_excluir: 'Configuração cognitiva excluída',
        caracteristica_social_salvar: 'Característica social salva',
        caracteristica_social_excluir: 'Característica social excluída',
        perfil_social_salvar: 'Perfil social salvo',
        perfil_social_excluir: 'Perfil social excluído',
    };
</script>

{#if registros.length > 0}
    <ul class="gs-auditoria" aria-label="Histórico de auditoria">
        {#each registros as linha (linha.id)}
            <li class="gs-auditoria-item">
                <div class="gs-auditoria-topo">
                    <strong>{ROTULOS_ACAO[linha.action] ?? linha.action}</strong>
                    <span class="sys-muted">{data(linha.timecreated)}</span>
                </div>
                <p class="gs-auditoria-desc">{linha.description || SEM_DATA}</p>
                <p class="gs-auditoria-meta">{linha.usuario}</p>
                <code class="gs-auditoria-hash" title={`SHA-256: ${linha.hash}`}>{linha.hash.slice(0, 16)}…</code>
            </li>
        {/each}
    </ul>
{/if}

<style>
    .gs-auditoria {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.5rem;
    }
    .gs-auditoria-item {
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        padding: 0.6rem 0.75rem;
        display: grid;
        gap: 0.2rem;
    }
    .gs-auditoria-topo {
        display: flex;
        align-items: baseline;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }
    .gs-auditoria-desc,
    .gs-auditoria-meta {
        margin: 0;
        font-size: 0.875rem;
    }
    .gs-auditoria-meta {
        color: var(--sys-muted);
    }
    .gs-auditoria-hash {
        font-size: 0.75rem;
        color: var(--sys-muted);
        word-break: break-all;
    }
</style>
