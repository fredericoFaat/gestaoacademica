<script lang="ts">
    /**
     * Indicadores acadêmicos do Dashboard: notas do Livro de notas, situação
     * acadêmica do Relatório discente, gestão de conteúdo e análise cognitiva
     * (classificação dos itens, TRI e pareceres).
     *
     * Só contagens e médias agregadas. Cada bloco vem `null` quando o perfil não
     * tem a chave de leitura do relatório de origem; nesse caso o bloco mostra
     * que não está autorizado, nunca zero.
     */
    import CartaoPainel from './CartaoPainel.svelte';
    import { dataHora, SEM_DATA } from '../../lib/datas';
    import type { Academico, SituacaoStatus } from './types';

    let { academico }: { academico: Academico } = $props();

    // A situação é automática (Diário de plano de aprendizagem) e o curso acadêmico não tem situação.
    const SITUACOES: { chave: 'unidade' | 'ementa' | 'conteudo'; rotulo: string }[] = [
        { chave: 'unidade', rotulo: 'Unidades didáticas' },
        { chave: 'ementa', rotulo: 'Ementas' },
        { chave: 'conteudo', rotulo: 'Conteúdos curriculares' },
    ];

    function nota(valor: number | null): string {
        return valor === null ? SEM_DATA : valor.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
    }

    function totalSituacao(item: SituacaoStatus): number {
        return item.concluido + item.em_andamento + item.nao_concluido;
    }

    function percentual(parte: number, total: number): number {
        return total > 0 ? Math.round((parte * 100) / total) : 0;
    }
</script>

<CartaoPainel titulo="Indicadores acadêmicos" id="dash-academico-titulo"
    texto="Notas, situação acadêmica, gestão de conteúdo e análise cognitiva">
    <div class="dash-acad-grade">
        <section class="dash-acad-bloco" aria-labelledby="dash-acad-notas">
            <h4 id="dash-acad-notas">Livro de notas</h4>
            {#if academico.notas}
                <dl class="dash-acad-numeros">
                    <div><dt>Notas lançadas</dt><dd>{academico.notas.total}</dd></div>
                    <div><dt>Notas da unidade</dt><dd>{academico.notas.notasUnidade}</dd></div>
                    <div><dt>Discentes com nota</dt><dd>{academico.notas.discentes}</dd></div>
                    <div><dt>Unidades com nota</dt><dd>{academico.notas.unidades}</dd></div>
                    <div><dt>Média geral</dt><dd>{nota(academico.notas.media)}</dd></div>
                    <div><dt>Média da unidade</dt><dd>{nota(academico.notas.mediaUnidade)}</dd></div>
                </dl>
                <p class="sys-muted dash-acad-nota">Lançadas ou alteradas no período selecionado.</p>
            {:else}
                <p class="sys-muted dash-acad-nota">Indicador não autorizado para este perfil.</p>
            {/if}
        </section>

        <section class="dash-acad-bloco" aria-labelledby="dash-acad-situacao">
            <h4 id="dash-acad-situacao">Situação acadêmica</h4>
            {#if academico.situacao}
                <ul class="dash-acad-situacoes">
                    {#each SITUACOES as item (item.chave)}
                        {@const dados = academico.situacao[item.chave]}
                        {@const total = totalSituacao(dados)}
                        <li>
                            <div class="dash-acad-linha">
                                <span>{item.rotulo}</span>
                                <strong>{total}</strong>
                            </div>
                            <div class="dash-acad-barra" role="img"
                                aria-label={`${item.rotulo}: ${dados.concluido} concluídos, ${dados.em_andamento} em andamento e ${dados.nao_concluido} não concluídos`}>
                                <span class="dash-acad-concluido" style:width={`${percentual(dados.concluido, total)}%`}></span>
                                <span class="dash-acad-andamento" style:width={`${percentual(dados.em_andamento, total)}%`}></span>
                            </div>
                            <small class="sys-muted">
                                {dados.concluido} concluído(s) · {dados.em_andamento} em andamento · {dados.nao_concluido} não concluído(s)
                            </small>
                        </li>
                    {/each}
                </ul>
                <p class="sys-muted dash-acad-nota">Situações registradas ou alteradas no período.</p>
            {:else}
                <p class="sys-muted dash-acad-nota">Indicador não autorizado para este perfil.</p>
            {/if}
        </section>

        <section class="dash-acad-bloco" aria-labelledby="dash-acad-conteudo">
            <h4 id="dash-acad-conteudo">Gestão de conteúdo</h4>
            {#if academico.conteudo}
                <dl class="dash-acad-numeros">
                    <div><dt>Livros digitais</dt><dd>{academico.conteudo.livros}</dd></div>
                    <div><dt>Capítulos</dt><dd>{academico.conteudo.capitulos}</dd></div>
                    <div><dt>Capítulos relacionados</dt><dd>{academico.conteudo.capitulosRelacionados}</dd></div>
                    <div><dt>Seleções de texto</dt><dd>{academico.conteudo.selecoes}</dd></div>
                    <div><dt>Relações curriculares</dt><dd>{academico.conteudo.relacoes}</dd></div>
                </dl>
                <p class="sys-muted dash-acad-nota">Estado atual; não segue o período.</p>
            {:else}
                <p class="sys-muted dash-acad-nota">Indicador não autorizado para este perfil.</p>
            {/if}
        </section>

        <section class="dash-acad-bloco" aria-labelledby="dash-acad-cognitivo">
            <h4 id="dash-acad-cognitivo">Análise cognitiva</h4>
            {#if academico.cognitivo}
                <dl class="dash-acad-numeros">
                    <div><dt>Questões classificadas</dt><dd>{academico.cognitivo.questoesClassificadas}</dd></div>
                    <div><dt>Itens calibrados (TRI)</dt><dd>{academico.cognitivo.itensCalibrados}</dd></div>
                    <div><dt>Discentes medidos</dt><dd>{academico.cognitivo.pessoasMedidas}</dd></div>
                    <div><dt>Medidas por tentativa</dt><dd>{academico.cognitivo.medidas}</dd></div>
                    <div><dt>Pareceres cognitivos</dt><dd>{academico.cognitivo.pareceres}</dd></div>
                </dl>
                <p class="sys-muted dash-acad-nota">
                    Última calibração: {academico.cognitivo.ultimaCalibracao > 0
                        ? dataHora(academico.cognitivo.ultimaCalibracao) : SEM_DATA}.
                    Os pareceres seguem o período.
                </p>
            {:else}
                <p class="sys-muted dash-acad-nota">Indicador não autorizado para este perfil.</p>
            {/if}
        </section>
    </div>
</CartaoPainel>

<style>
    .dash-acad-grade {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: 1rem;
    }

    .dash-acad-bloco {
        min-width: 0;
    }

    .dash-acad-bloco h4 {
        margin: 0 0 0.5rem;
        font-size: 0.72rem;
        font-weight: 650;
        letter-spacing: 0.03em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }

    .dash-acad-numeros {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem 0.75rem;
        margin: 0;
    }

    .dash-acad-numeros div {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
    }

    .dash-acad-numeros dt {
        font-size: 0.72rem;
        font-weight: 400;
        color: var(--sys-muted);
    }

    .dash-acad-numeros dd {
        margin: 0;
        font-size: 1.2rem;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        color: var(--sys-brand);
    }

    .dash-acad-situacoes {
        display: grid;
        gap: 0.55rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .dash-acad-linha {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        font-size: 0.82rem;
    }

    .dash-acad-linha strong {
        font-variant-numeric: tabular-nums;
        color: var(--sys-brand);
    }

    .dash-acad-barra {
        display: flex;
        height: 6px;
        margin: 0.25rem 0;
        border-radius: 999px;
        overflow: hidden;
        background: var(--color-base-200);
    }

    .dash-acad-concluido {
        background: var(--color-success);
    }

    .dash-acad-andamento {
        background: var(--color-warning);
    }

    .dash-acad-situacoes small {
        font-size: 0.7rem;
    }

    .dash-acad-nota {
        margin: 0.6rem 0 0;
        font-size: 0.72rem;
    }
</style>
