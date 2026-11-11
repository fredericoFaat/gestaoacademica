<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import ReprogramacaoEvento from '../lib/ReprogramacaoEvento.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Detalhe somente leitura do diário de instrução (§12).
     *
     * Drawer da direita, não modal: fecha só por Fechar e pelo Esc em camadas do
     * App. Mostra a modalidade de fluxo, o curso, os fatos observados do tipo, o fluxo
     * (etapas e responsáveis) e cada estudante com a observação e os fatos dele.
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataCurta, dataHora, SEM_DATA } from '../lib/datas';
    import { rotuloSituacaoEtapa, rotuloTipoEtapa } from '../lib/fluxo';
    import type { DiarioResumo, DetalheDiario } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let { config, registro, aoFechar, aoDetalharMetodologia }: {
        config: ConfigApp;
        /** Resumo vindo da lista; o detalhe completo é carregado ao abrir. */
        registro: DiarioResumo;
        aoFechar: () => void;
        /** Abre o detalhe só leitura da metodologia, elevado ao App (§12). */
        aoDetalharMetodologia?: (registro: { id: number; title: string }, gatilho: HTMLElement) => void;
    } = $props();

    let painel: HTMLElement | null = $state(null);
    let detalhe = $state<DetalheDiario | null>(null);
    let carregando = $state(true);
    let erro = $state('');

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ registro: DetalheDiario }>(
            config.apiUrl, config.sesskey, 'diario_detalhar', { id: registro.id },
        );
        carregando = false;
        if (r.ok) {
            detalhe = r.registro;
        } else {
            erro = r.error;
        }
    }

    // Foco no painel ao abrir (§17).
    $effect(() => {
        void registro.id;
        void tick().then(() => painel?.focus());
        void carregar();
    });

    /** Nome dos fatos observados marcados no estudante. */
    function nomesFatos(ids: number[]): string {
        if (!detalhe) return '';
        const mapa = new Map(detalhe.fatos.map((fato) => [fato.id, fato]));
        const textos = ids.map((id) => {
            const fato = mapa.get(id);
            if (!fato) return '';
            return `${fato.sigla ? `${fato.sigla} · ` : ''}${fato.name}`;
        }).filter((texto) => texto !== '');
        return textos.length > 0 ? textos.join(', ') : SEM_DATA;
    }
</script>

<div class="sys-painel-direita" role="dialog" aria-labelledby="gs-di-detalhe-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-di-detalhe-titulo">Diário de instrução {registro.title}</h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-painel-corpo gs-detalhe" aria-busy={carregando}>
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {:else if carregando}
            <p class="sys-muted" role="status">Carregando…</p>
        {:else if detalhe}
            <dl>
                <dt>Título</dt>
                <dd>{detalhe.title}</dd>
                <dt>Modalidade de fluxo</dt>
                <dd>{detalhe.tiponome || SEM_DATA}</dd>
                <dt>Curso do Moodle</dt>
                <dd>{detalhe.cursonome || SEM_DATA}</dd>
                <dt>Situação</dt>
                <dd>
                    <Selo tom={detalhe.arquivadaem > 0 ? 'sucesso' : 'aviso'}>
                        {detalhe.arquivadaem > 0 ? 'Arquivado' : 'Em andamento'}
                    </Selo>
                </dd>
                <dt>Enviado em</dt>
                <dd>{dataHora(detalhe.timecreated)}</dd>
            </dl>

            <h3 class="sys-cartao-titulo">Eventos da programação</h3>
            {#if (detalhe.eventos ?? []).length === 0}
                <p class="sys-vazio">Nenhum evento da programação registrado no diário.</p>
            {:else}
                <ul class="gs-fatos">
                    {#each detalhe.eventos ?? [] as evento (evento.id)}
                        <li>
                            <strong>{evento.nome}</strong>
                            <span class="sys-muted">
                                {dataCurta(evento.data)} · {evento.starttime}–{evento.endtime}
                            </span>
                            <ReprogramacaoEvento reprogramacoes={evento.reprogramacoes} />
                        </li>
                    {/each}
                </ul>
            {/if}

            <h3 class="sys-cartao-titulo">Ementas</h3>
            {#if (detalhe.ementas ?? []).length === 0}
                <p class="sys-vazio">Nenhuma ementa registrada no diário.</p>
            {:else}
                <ul class="gs-fatos">
                    {#each detalhe.ementas ?? [] as ementa (ementa.id)}
                        <li><strong>{ementa.title}</strong></li>
                    {/each}
                </ul>
            {/if}

            <h3 class="sys-cartao-titulo">Conteúdos curriculares</h3>
            {#if (detalhe.conteudos ?? []).length === 0}
                <p class="sys-vazio">Nenhum conteúdo curricular registrado no diário.</p>
            {:else}
                <ul class="gs-fatos">
                    {#each detalhe.conteudos ?? [] as conteudo (conteudo.id)}
                        <li><strong>{conteudo.title}</strong></li>
                    {/each}
                </ul>
            {/if}

            <h3 class="sys-cartao-titulo">Metodologias didáticas</h3>
            {#if (detalhe.metodologias ?? []).length === 0}
                <p class="sys-vazio">Nenhuma metodologia didática registrada no diário.</p>
            {:else}
                <ul class="gs-fatos">
                    {#each detalhe.metodologias ?? [] as metodologia (metodologia.id)}
                        <li class="gs-metodologia-item">
                            <span class="gs-metodologia-texto">
                                <strong>{metodologia.title}</strong>
                                <span class="sys-muted">{metodologia.sigla || SEM_DATA}</span>
                            </span>
                            {#if aoDetalharMetodologia}
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                    onclick={(evento) => aoDetalharMetodologia(
                                        { id: metodologia.id, title: metodologia.title },
                                        evento.currentTarget as HTMLElement)}>
                                    Detalhes<span class="sr-only"> da metodologia {metodologia.title}</span>
                                </button>
                            {/if}
                        </li>
                    {/each}
                </ul>
            {/if}

            <h3 class="sys-cartao-titulo">Fatos observados</h3>
            {#if detalhe.fatos.length === 0}
                <p class="sys-vazio">Nenhum fato observado no diário.</p>
            {:else}
                <ul class="gs-fatos">
                    {#each detalhe.fatos as fato (fato.id)}
                        <li>
                            <strong>{fato.name}</strong>
                            <span class="sys-muted">{fato.sigla || SEM_DATA} · {fato.title}</span>
                        </li>
                    {/each}
                </ul>
            {/if}

            <h3 class="sys-cartao-titulo">Fluxo</h3>
            {#if (detalhe.etapas ?? []).length === 0}
                <p class="sys-vazio">O diário ainda não foi encaminhado.</p>
            {:else}
                <div class="overflow-x-auto">
                    <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label="Etapas do fluxo do diário">
                        <thead>
                            <tr>
                                <th scope="col">Ordem</th>
                                <th scope="col">Tipo</th>
                                <th scope="col">Responsável</th>
                                <th scope="col">Situação</th>
                                <th scope="col">Concluída em</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each detalhe.etapas ?? [] as etapa (etapa.id)}
                                <TableBodyRow>
                                    <td>{etapa.ordem}</td>
                                    <td>{rotuloTipoEtapa(etapa.tipo)}</td>
                                    <td>{etapa.usuario || SEM_DATA}</td>
                                    <td>{rotuloSituacaoEtapa(etapa.situacao)}</td>
                                    <td>{etapa.timeconcluida ? dataHora(etapa.timeconcluida) : SEM_DATA}</td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            {/if}

            <h3 class="sys-cartao-titulo">Discentes</h3>
            {#if detalhe.alunos.length === 0}
                <p class="sys-vazio">Nenhum discente no diário.</p>
            {:else}
                <ul class="gs-diario-alunos">
                    {#each detalhe.alunos as aluno (aluno.userid)}
                        <li>
                            <strong>{aluno.nome}</strong>
                            <span class="sys-muted">{aluno.email}</span>
                            <p class="gs-diario-observacao">
                                <span class="sys-muted">Observação:</span>
                                {aluno.observacao || SEM_DATA}
                            </p>
                            <p class="gs-diario-observacao">
                                <span class="sys-muted">Fatos observados:</span>
                                {nomesFatos(aluno.fatolegendaids)}
                            </p>
                        </li>
                    {/each}
                </ul>
            {/if}
        {/if}
    </div>
</div>

<style>
    .gs-fatos,
    .gs-diario-alunos {
        display: grid;
        gap: 0.4rem;
        margin: 0 0 1rem;
        padding: 0;
        list-style: none;
    }
    .gs-fatos li,
    .gs-diario-alunos li {
        display: grid;
        gap: 0.15rem;
        padding: 0.5rem 0.65rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-diario-observacao {
        margin: 0;
        font-size: 0.85rem;
    }
    /* Cada metodologia numa linha, com o Detalhes à direita do texto. */
    .gs-fatos li.gs-metodologia-item {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }
    .gs-metodologia-texto {
        display: grid;
        gap: 0.15rem;
    }
</style>
