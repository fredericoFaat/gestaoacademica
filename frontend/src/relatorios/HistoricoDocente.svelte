<script lang="ts">
    /**
     * Histórico acadêmico docente: seção própria do Relatório detalhado (§1),
     * aberta pela sidebar — sem drawer.
     *
     * O docente é quem tem designação cadastrada. A tela mostra as unidades
     * didáticas em que leciona, os eventos da programação que citam essas
     * unidades e a participação em cada fluxo (encaminhou, respondeu, analisou,
     * arquivou), além dos avisos em que é citado. Tudo é leitura.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { dataCurta, SEM_DATA } from '../lib/datas';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';

    let { config }: { config: ConfigApp } = $props();

    interface Docente {
        id: number;
        nome: string;
        username: string;
    }

    interface Unidade {
        id: number;
        nome: string;
        codigo: string;
        emvigor: boolean;
        inicio: number;
        fim: number;
        designacoes: string[];
    }

    interface Evento {
        id: number;
        nome: string;
        data: number;
        starttime: string;
        endtime: string;
        agenda: string;
        unidades: string[];
    }

    interface ItemFluxo {
        id: number;
        titulo: string;
        modalidade: string;
        data: number;
        encaminhado: boolean;
        respondido: boolean;
        analisado: boolean;
        arquivado: boolean;
    }

    interface Grupo {
        resumo: { encaminhados: number; respondidos: number; analisados: number; arquivados: number };
        itens: ItemFluxo[];
    }

    interface Relatorio {
        usuario: Docente;
        unidades: Unidade[];
        eventos: Evento[];
        enquetes: Grupo;
        informes: Grupo;
        listas_presenca: Grupo;
        diarios: Grupo;
        publicacoes: { total: number; itens: { titulo: string; texto: string; data: number }[] };
    }

    let usuarios = $state<Docente[]>([]);
    let carregandoUsuarios = $state(true);
    let docenteId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Docente[] }>(
            config.apiUrl, config.sesskey, 'historico_docente_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
        if (usuarios.length === 1) {
            docenteId = usuarios[0].id;
            void carregar();
        }
    }

    async function carregar(): Promise<void> {
        erro = '';
        relatorio = null;
        if (!docenteId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'historico_docente_relatorio', { userid: docenteId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    function escolherDocente(evento: Event): void {
        docenteId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
    }

    /** Vigência da designação na unidade: início e término, ou "sem vigência". */
    function vigencia(unidade: Unidade): string {
        const inicio = unidade.inicio > 0 ? dataCurta(unidade.inicio) : SEM_DATA;
        const fim = unidade.fim > 0 ? dataCurta(unidade.fim) : SEM_DATA;
        return `${inicio} a ${fim}`;
    }

    /** Linha de participação: os selos do que o docente fez naquele fluxo. */
    const ROTULOS_FLUXO: { chave: keyof Pick<ItemFluxo, 'encaminhado' | 'respondido' | 'analisado' | 'arquivado'>;
        rotulo: string }[] = [
        { chave: 'encaminhado', rotulo: 'Encaminhado' },
        { chave: 'respondido', rotulo: 'Respondido' },
        { chave: 'analisado', rotulo: 'Analisado' },
        { chave: 'arquivado', rotulo: 'Arquivado' },
    ];

    onMount(() => {
        void carregarUsuarios();
    });
</script>

<section class="gs-painel-relatorio" aria-labelledby="gs-historico-docente-titulo">
    <div class="sys-faixa-escura">
        <h2 id="gs-historico-docente-titulo">Histórico acadêmico docente</h2>
        <p class="sys-muted">Unidades didáticas, eventos, participação nos fluxos e avisos do docente.</p>
    </div>

    <div class="gs-conteudo gs-relatorio">
        <label class="gs-filtro">
            <span>Docente</span>
            <select class="sys-selecao sys-selecao-sm" value={docenteId} onchange={escolherDocente}
                disabled={carregandoUsuarios || carregando} aria-label="Docente do histórico acadêmico">
                <option value={0}>Selecione um docente</option>
                {#each usuarios as docente (docente.id)}
                    <option value={docente.id}>{docente.nome} ({docente.username})</option>
                {/each}
            </select>
        </label>

        {#if carregandoUsuarios}
            <p class="sys-muted" role="status" aria-busy="true">Carregando docentes…</p>
        {:else if usuarios.length === 0}
            <p class="sys-vazio">Nenhum docente com designação cadastrada.</p>
        {/if}

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o histórico…</p>
        {:else if relatorio}
            <section class="sys-cartao" aria-labelledby="gs-docente-resumo">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-docente-resumo">
                        {relatorio.usuario.nome}
                        <span class="sys-muted">({relatorio.usuario.username})</span>
                    </h3>
                    <ul class="gs-historico-kpis">
                        <li><strong>{relatorio.unidades.length}</strong> unidade(s) didática(s)</li>
                        <li><strong>{relatorio.eventos.length}</strong> evento(s)</li>
                        <li><strong>{relatorio.enquetes.itens.length}</strong> enquete(s)</li>
                        <li><strong>{relatorio.informes.itens.length}</strong> informe(s)</li>
                        <li><strong>{relatorio.listas_presenca.itens.length}</strong> lista(s) de presença</li>
                        <li><strong>{relatorio.diarios.itens.length}</strong> diário(s) de instrução</li>
                        <li><strong>{relatorio.publicacoes.total}</strong> aviso(s) em que é citado</li>
                    </ul>
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-docente-unidades">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-docente-unidades">Unidades didáticas em que é docente</h3>
                    <p class="sys-muted gs-historico-nota">Designações cadastradas, com a vigência de cada uma.</p>
                    {#if relatorio.unidades.length === 0}
                        <p class="sys-vazio">Nenhuma unidade didática em designação.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr><th>Título</th><th>Vigência</th><th>Situação</th><th>Designação</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.unidades as unidade (unidade.id)}
                                        <tr>
                                            <td>{unidade.nome}</td>
                                            <td>{vigencia(unidade)}</td>
                                            <td>
                                                <Selo tom={unidade.emvigor ? 'sucesso' : 'neutro'}>
                                                    {unidade.emvigor ? 'Em vigor' : 'Fora da vigência'}
                                                </Selo>
                                            </td>
                                            <td class="sys-muted">{unidade.designacoes.join(' · ') || SEM_DATA}</td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </div>
            </section>

            <section class="sys-cartao" aria-labelledby="gs-docente-eventos">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-docente-eventos">Eventos com as suas unidades didáticas</h3>
                    <p class="sys-muted gs-historico-nota">
                        Eventos da programação que citam alguma unidade didática em que ele é docente.
                    </p>
                    {#if relatorio.eventos.length === 0}
                        <p class="sys-vazio">Nenhum evento com as unidades didáticas deste docente.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-tabela">
                                <thead>
                                    <tr><th>Data</th><th>Horário</th><th>Evento</th><th>Agenda</th><th>Unidades didáticas</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.eventos as evento (evento.id)}
                                        <tr>
                                            <td>{dataCurta(evento.data)}</td>
                                            <td>{evento.starttime}–{evento.endtime}</td>
                                            <td>{evento.nome}</td>
                                            <td>{evento.agenda}</td>
                                            <td>{evento.unidades.join(' · ') || SEM_DATA}</td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </div>
            </section>

            {#each [
                { chave: 'enquetes', titulo: 'Enquetes com participação', grupo: relatorio.enquetes },
                { chave: 'informes', titulo: 'Informes com participação', grupo: relatorio.informes },
                { chave: 'listas', titulo: 'Listas de presença com participação', grupo: relatorio.listas_presenca },
                { chave: 'diarios', titulo: 'Diários de instrução com participação', grupo: relatorio.diarios },
            ] as fluxo (fluxo.chave)}
                <section class="sys-cartao" aria-labelledby={`gs-docente-${fluxo.chave}`}>
                    <div class="sys-cartao-corpo">
                        <h3 class="sys-cartao-titulo" id={`gs-docente-${fluxo.chave}`}>{fluxo.titulo}</h3>
                        <ul class="gs-historico-kpis">
                            <li><strong>{fluxo.grupo.resumo.encaminhados}</strong> encaminhado(s)</li>
                            {#if fluxo.chave === 'enquetes'}
                                <li><strong>{fluxo.grupo.resumo.respondidos}</strong> respondido(s)</li>
                            {/if}
                            <li><strong>{fluxo.grupo.resumo.analisados}</strong> analisado(s)</li>
                            <li><strong>{fluxo.grupo.resumo.arquivados}</strong> arquivado(s)</li>
                        </ul>
                        {#if fluxo.grupo.itens.length === 0}
                            <p class="sys-vazio">Nenhum registro com participação deste docente.</p>
                        {:else}
                            <div class="overflow-x-auto">
                                <table class="sys-tabela">
                                    <thead>
                                        <tr><th>Título</th><th>Data</th><th>Participação</th></tr>
                                    </thead>
                                    <tbody>
                                        {#each fluxo.grupo.itens as item (item.id)}
                                            <tr>
                                                <td>{item.titulo}</td>
                                                <td>{item.data > 0 ? dataCurta(item.data) : SEM_DATA}</td>
                                                <td>
                                                    <span class="gs-docente-selos">
                                                        {#each ROTULOS_FLUXO as marca (marca.chave)}
                                                            {#if item[marca.chave]}
                                                                <Selo tom="neutro" tamanho="sm">{marca.rotulo}</Selo>
                                                            {/if}
                                                        {/each}
                                                    </span>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    </div>
                </section>
            {/each}

            <section class="sys-cartao" aria-labelledby="gs-docente-avisos">
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id="gs-docente-avisos">Avisos em que é citado</h3>
                    {#if relatorio.publicacoes.itens.length === 0}
                        <p class="sys-vazio">Nenhum aviso cita este docente.</p>
                    {:else}
                        <ul class="gs-docente-avisos">
                            {#each relatorio.publicacoes.itens as aviso, indice (indice)}
                                <li>
                                    <p><strong>{aviso.titulo}</strong>
                                        <span class="sys-muted">{aviso.data > 0 ? dataCurta(aviso.data) : SEM_DATA}</span>
                                    </p>
                                    <p>{aviso.texto}</p>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </div>
            </section>
        {/if}
    </div>
</section>

<style>
    .gs-docente-selos {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }

    .gs-docente-avisos {
        display: grid;
        gap: 0.75rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .gs-docente-avisos p {
        margin: 0;
    }
</style>
