<script lang="ts">
    import { tick } from 'svelte';
    import type { ProjetoPedagogico } from './types';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import { textoArquivado } from '../lib/arquivado';

    let { registro, aoFechar }: {
        registro: ProjetoPedagogico;
        aoFechar: () => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
    });

</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-ppr-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ppr-detalhe-titulo">{registro.title}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-painel-corpo gs-detalhe">
        <dl>
            <dt>Título</dt>
            <dd>{registro.title}</dd>
            <dt>Descrição</dt>
            <dd>{registro.description || SEM_DATA}</dd>
            <dt>Sigla</dt>
            <dd>{registro.sigla || SEM_DATA}</dd>
            <dt>Currículo</dt>
            <dd>{registro.curriculonome || SEM_DATA}</dd>
            <dt>Perfil por competências</dt>
            <dd>{registro.perfilnome || SEM_DATA}</dd>
            <dt>Regra de frequência em instruções</dt>
            <dd>{registro.frequencia > 0 ? `${registro.frequencia}%` : SEM_DATA}</dd>
            <dt>Regra para nota da unidade didática</dt>
            <dd>
                {#if registro.regranota?.length}
                    <ul class="gs-regranota-lista">
                        {#each registro.regranota as item (item.tipoid)}
                            <li>{item.nome || `Modalidade #${item.tipoid}`} — peso {item.peso}</li>
                        {/each}
                    </ul>
                    <span class="sys-muted">
                        A nota da unidade é a média ponderada das avaliações de cada modalidade.
                    </span>
                {:else}
                    {SEM_DATA}
                {/if}
            </dd>
            <dt>Arquivado</dt>
            <dd>{textoArquivado((registro as { arquivado?: unknown }).arquivado)}</dd>
            <dt>Criado em</dt>
            <dd>{dataHora(registro.timecreated)}</dd>
            <dt>Atualizado em</dt>
            <dd>{dataHora(registro.timemodified)}</dd>
        </dl>
    </div>
</div>
