<script module lang="ts">
    export interface ItemPlano {
        id: number;
        nome: string;
        sigla?: string;
    }

    /** Uma linha do plano: curso acadêmico × unidade × tópico × evento. */
    export interface LinhaPlano {
        eventoid: number;
        cursoid: number;
        curso: string;
        unidadeid: number;
        /** O usuário edita a unidade no plano (gestão ou docente designado). */
        podeeditar: boolean;
        unidade: string;
        unidadesigla: string;
        topico: { curso: string; numero: number; nome: string };
        metodologias: ItemPlano[];
        ementas: ItemPlano[];
        conteudos: ItemPlano[];
    }
</script>

<script lang="ts">
    // O que o cronograma de aprendizagem prevê para cada evento escolhido no diário de
    // instrução: tópico do curso do Moodle, metodologias, ementas e conteúdos
    // curriculares (`diario_plano`, tabela `_plano_evento`). Somente leitura: o
    // diário pré-seleciona o planejado (ementas, conteúdos e metodologias) e quem
    // registra ajusta ao que foi de fato trabalhado.
    import { operationApi } from '../lib/api';
    import { dataCurta, dataDoCalendario, SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import type { ListaPresencaEventoMoodle } from '../lib/types';
    import Selo from '../lib/ui/Selo.svelte';

    let { config, eventos, aoCarregar }: {
        config: ConfigApp;
        eventos: ListaPresencaEventoMoodle[];
        /** Chamado com as linhas lidas a cada nova seleção de eventos (o diário pré-seleciona o plano). */
        aoCarregar?: (linhas: LinhaPlano[]) => void;
    } = $props();

    let linhas = $state<LinhaPlano[]>([]);
    let carregando = $state(false);
    let falhou = $state(false);
    // Resposta atrasada de uma seleção anterior não sobrescreve a atual.
    let geracao = 0;

    $effect(() => {
        const ids = eventos.map((evento) => evento.id);
        void carregar(ids);
    });

    async function carregar(ids: number[]): Promise<void> {
        const minha = ++geracao;
        falhou = false;
        if (ids.length === 0) {
            linhas = [];
            return;
        }
        carregando = true;
        const r = await operationApi<{ plano: LinhaPlano[] }>(
            config.apiUrl, config.sesskey, 'diario_plano', { eventos: ids },
        );
        if (minha !== geracao) return;
        carregando = false;
        if (!r.ok) {
            falhou = true;
            linhas = [];
            // Sem plano lido, o diário segue com os campos vazios.
            aoCarregar?.([]);
            return;
        }
        linhas = r.plano;
        aoCarregar?.(r.plano);
    }

    function linhasDo(eventoid: number): LinhaPlano[] {
        return linhas.filter((linha) => linha.eventoid === eventoid);
    }

    function rotulo(item: ItemPlano): string {
        return item.sigla ? `${item.sigla} — ${item.nome}` : item.nome;
    }
</script>

<section class="gs-acesso-bloco gs-plano-diario" aria-labelledby="gs-di-plano-titulo" aria-busy={carregando}>
    <h3 id="gs-di-plano-titulo" class="sys-cartao-titulo">Cronograma de aprendizagem dos eventos</h3>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando o cronograma de aprendizagem…</p>
    {:else if falhou}
        <p class="sys-muted" role="status">Não foi possível carregar o cronograma de aprendizagem.</p>
    {:else}
        {#each eventos as evento (evento.id)}
            {@const doEvento = linhasDo(evento.id)}
            <article class="gs-plano-evento">
                <h4>
                    {evento.name}
                    <span class="sys-muted">· {dataDoCalendario(evento.datacalendario, evento.data)} · {evento.starttime}–{evento.endtime}</span>
                </h4>
                {#if doEvento.length === 0}
                    <p class="sys-vazio">Este evento não está em nenhum cronograma de aprendizagem.</p>
                {:else}
                    {#each doEvento as linha, indice (indice)}
                        <dl class="gs-plano-linha">
                            <div>
                                <dt>Tópico</dt>
                                <dd>{linha.topico.nome}<span class="sys-muted"> · {linha.topico.curso}</span></dd>
                            </div>
                            <div>
                                <dt>Unidade didática</dt>
                                <dd>
                                    {linha.unidadesigla ? `${linha.unidadesigla} — ${linha.unidade}` : linha.unidade || SEM_DATA}
                                    {#if linha.curso}<span class="sys-muted"> · {linha.curso}</span>{/if}
                                </dd>
                            </div>
                            <div>
                                <dt>Metodologias didáticas</dt>
                                <dd>
                                    {#if linha.metodologias.length === 0}
                                        {SEM_DATA}
                                    {:else}
                                        <span class="gs-plano-selos">
                                            {#each linha.metodologias as metodologia (metodologia.id)}
                                                <Selo tom="info" tamanho="sm">{rotulo(metodologia)}</Selo>
                                            {/each}
                                        </span>
                                    {/if}
                                </dd>
                            </div>
                            <div>
                                <dt>Ementas</dt>
                                <dd>
                                    {#if linha.ementas.length === 0}
                                        {SEM_DATA}
                                    {:else}
                                        <ul>
                                            {#each linha.ementas as ementa (ementa.id)}<li>{ementa.nome}</li>{/each}
                                        </ul>
                                    {/if}
                                </dd>
                            </div>
                            <div>
                                <dt>Conteúdos curriculares</dt>
                                <dd>
                                    {#if linha.conteudos.length === 0}
                                        {SEM_DATA}
                                    {:else}
                                        <ul>
                                            {#each linha.conteudos as conteudo (conteudo.id)}<li>{conteudo.nome}</li>{/each}
                                        </ul>
                                    {/if}
                                </dd>
                            </div>
                        </dl>
                    {/each}
                {/if}
            </article>
        {/each}
    {/if}
</section>

<style>
    .gs-plano-diario {
        display: grid;
        gap: 0.6rem;
    }
    .gs-plano-evento {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-brand);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-plano-evento h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
    }
    .gs-plano-linha {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: 0.5rem 1rem;
        margin: 0;
        padding: 0.5rem 0.6rem;
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-plano-linha dt {
        font-size: 0.8rem;
        font-weight: 650;
        color: var(--sys-muted);
    }
    .gs-plano-linha dd {
        margin: 0;
    }
    .gs-plano-linha ul {
        margin: 0;
        padding-left: 1.1rem;
    }
    .gs-plano-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.3rem;
    }
</style>
