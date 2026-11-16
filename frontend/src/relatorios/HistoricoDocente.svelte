<script lang="ts">
    import { BottomNav, BottomNavItem, Table, TableBodyRow } from 'flowbite-svelte';
    import { BadgeCheckOutline, BookOpenOutline, FileLinesOutline } from 'flowbite-svelte-icons';
    import AcompanhamentoInformes from './AcompanhamentoInformes.svelte';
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
    import Kpi from './paineis/Kpi.svelte';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';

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

    interface Certificacao {
        id: number;
        nome: string;
        sigla: string;
    }

    interface Designacao {
        titulo: string;
        inicio: number;
        fim: number;
        emvigor: boolean;
        certificacoes: Certificacao[];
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

    interface UnidadeIndicacao {
        id: number;
        nome: string;
        emvigor: boolean;
    }

    interface CertificacaoIndicacao {
        id: number;
        nome: string;
        sigla: string;
        emvigor: boolean;
        designacoes: string[];
        unidades: UnidadeIndicacao[];
    }

    interface Indicacao {
        usuario: Docente;
        certificacoes: CertificacaoIndicacao[];
    }

    interface CertificacaoUnidadeItem {
        id: number;
        nome: string;
        sigla: string;
    }

    interface CertificacaoUnidade {
        id: number;
        nome: string;
        sigla: string;
        arquivado: boolean;
        possui: CertificacaoUnidadeItem[];
        faltam: CertificacaoUnidadeItem[];
    }

    interface Relatorio {
        usuario: Docente;
        unidades: Unidade[];
        designacoes: Designacao[];
        eventos: Evento[];
        enquetes: Grupo;
        informes: Grupo;
        listas_presenca: Grupo;
        diarios: Grupo;
        publicacoes: { total: number; itens: { titulo: string; texto: string; data: number }[] };
        certificacoes_unidades: CertificacaoUnidade[];
    }

    let usuarios = $state<Docente[]>([]);
    let carregandoUsuarios = $state(true);
    let docenteId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    // Bottom navigation: o histórico atual, o Acompanhamento (informes ligados ao
    // docente escolhido) e a Indicação (certificações e unidades relacionadas),
    // um de cada vez.
    let aba = $state<'historico' | 'acompanhamento' | 'indicacao'>('historico');
    /** Nome do docente escolhido, para o texto do Acompanhamento. */
    let nomeUsuario = $derived(usuarios.find((item) => item.id === docenteId)?.nome ?? '');
    let indicacao = $state<Indicacao | null>(null);
    let carregandoIndicacao = $state(false);
    /** Docente da indicação carregada, para recarregar só quando ele muda. */
    let indicacaoDe = $state(0);

    // A Indicação carrega na primeira abertura da aba e de novo quando o
    // docente muda com ela aberta.
    $effect(() => {
        if (aba === 'indicacao' && docenteId > 0 && indicacaoDe !== docenteId) {
            void carregarIndicacao();
        }
    });

    async function carregarIndicacao(): Promise<void> {
        erro = '';
        carregandoIndicacao = true;
        const alvo = docenteId;
        const resposta = await operationApi<{ indicacao: Indicacao }>(
            config.apiUrl, config.sesskey, 'historico_docente_indicacao', { userid: alvo });
        carregandoIndicacao = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        indicacao = resposta.indicacao;
        indicacaoDe = alvo;
    }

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

    /** Vigência pelos campos de uma designação. */
    function vigenciaDesignacao(designacao: Designacao): string {
        const inicio = designacao.inicio > 0 ? dataCurta(designacao.inicio) : SEM_DATA;
        const fim = designacao.fim > 0 ? dataCurta(designacao.fim) : SEM_DATA;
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

<!-- Sem o card do título: o nome da seção fica só no `aria-label`. -->
<section class="gs-painel-relatorio" aria-label="Histórico acadêmico docente">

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

        {#if aba === 'historico'}
        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o histórico…</p>
        {:else if relatorio}
            <CartaoPainel titulo={`${relatorio.usuario.nome} (${relatorio.usuario.username})`}
                id="gs-docente-resumo">
                <div class="gs-kpis gs-historico-kpis">
                    <Kpi rotulo="Unidades didáticas">{relatorio.unidades.length}</Kpi>
                    <Kpi rotulo="Eventos">{relatorio.eventos.length}</Kpi>
                    <Kpi rotulo="Enquetes">{relatorio.enquetes.itens.length}</Kpi>
                    <Kpi rotulo="Informes">{relatorio.informes.itens.length}</Kpi>
                    <Kpi rotulo="Listas de presença">{relatorio.listas_presenca.itens.length}</Kpi>
                    <Kpi rotulo="Diários de instrução">{relatorio.diarios.itens.length}</Kpi>
                    <Kpi rotulo="Avisos em que é citado">{relatorio.publicacoes.total}</Kpi>
                </div>
            </CartaoPainel>

            <CartaoPainel titulo="Unidades didáticas em que é docente" id="gs-docente-unidades">
                <p class="sys-muted gs-historico-nota">Designações cadastradas, com a vigência de cada uma.</p>
                {#if relatorio.unidades.length === 0}
                    <p class="sys-vazio">Nenhuma unidade didática em designação.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr><th>Título</th><th>Vigência</th><th>Situação</th><th>Designação</th></tr>
                            </thead>
                            <tbody>
                                {#each relatorio.unidades as unidade (unidade.id)}
                                    <TableBodyRow>
                                        <td>{unidade.nome}</td>
                                        <td>{vigencia(unidade)}</td>
                                        <td>
                                            <Selo tom={unidade.emvigor ? 'sucesso' : 'neutro'}>
                                                {unidade.emvigor ? 'Em vigor' : 'Fora da vigência'}
                                            </Selo>
                                        </td>
                                        <td class="sys-muted">{unidade.designacoes.join(' · ') || SEM_DATA}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Certificações da designação" id="gs-docente-certificacoes">
                <p class="sys-muted gs-historico-nota">
                    Certificações registradas em cada designação do docente.
                </p>
                {#if relatorio.designacoes.length === 0}
                    <p class="sys-vazio">Nenhuma designação cadastrada.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr><th>Designação</th><th>Vigência</th><th>Situação</th><th>Certificações</th></tr>
                            </thead>
                            <tbody>
                                {#each relatorio.designacoes as designacao (designacao.titulo)}
                                    <TableBodyRow>
                                        <td>{designacao.titulo}</td>
                                        <td>{vigenciaDesignacao(designacao)}</td>
                                        <td>
                                            <Selo tom={designacao.emvigor ? 'sucesso' : 'neutro'}>
                                                {designacao.emvigor ? 'Em vigor' : 'Fora da vigência'}
                                            </Selo>
                                        </td>
                                        <td>
                                            {#if designacao.certificacoes.length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="gs-docente-selos">
                                                    {#each designacao.certificacoes as certificacao (certificacao.id)}
                                                        <Selo tom="neutro" tamanho="sm">
                                                            {certificacao.nome}{certificacao.sigla ? ` (${certificacao.sigla})` : ''}
                                                        </Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Certificações por unidade didática" id="gs-docente-unidades-certificacoes">
                <p class="sys-muted gs-historico-nota">
                    Todas as unidades didáticas cadastradas, com as certificações delas que o docente possui
                    (as registradas nas designações) e as que a unidade possui e ele não possui.
                </p>
                {#if relatorio.certificacoes_unidades.length === 0}
                    <p class="sys-vazio">Nenhuma unidade didática cadastrada.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th>Unidade didática</th><th>Sigla</th><th>Situação</th>
                                    <th>O docente possui</th><th>O docente não possui</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each relatorio.certificacoes_unidades as unidade (unidade.id)}
                                    <TableBodyRow>
                                        <td>{unidade.nome}</td>
                                        <td>{unidade.sigla || SEM_DATA}</td>
                                        <td>
                                            <Selo tom={unidade.arquivado ? 'neutro' : 'sucesso'}>
                                                {unidade.arquivado ? 'Arquivada' : 'Cadastrada'}
                                            </Selo>
                                        </td>
                                        <td>
                                            {#if unidade.possui.length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="gs-docente-selos">
                                                    {#each unidade.possui as certificacao (certificacao.id)}
                                                        <Selo tom="sucesso" tamanho="sm">
                                                            {certificacao.nome}{certificacao.sigla ? ` (${certificacao.sigla})` : ''}
                                                        </Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if unidade.faltam.length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="gs-docente-selos">
                                                    {#each unidade.faltam as certificacao (certificacao.id)}
                                                        <Selo tom="aviso" tamanho="sm">
                                                            {certificacao.nome}{certificacao.sigla ? ` (${certificacao.sigla})` : ''}
                                                        </Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Eventos com as suas unidades didáticas" id="gs-docente-eventos">
                <p class="sys-muted gs-historico-nota">
                    Eventos da programação que citam alguma unidade didática em que ele é docente.
                </p>
                {#if relatorio.eventos.length === 0}
                    <p class="sys-vazio">Nenhum evento com as unidades didáticas deste docente.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr><th>Data</th><th>Horário</th><th>Evento</th><th>Agenda</th><th>Unidades didáticas</th></tr>
                            </thead>
                            <tbody>
                                {#each relatorio.eventos as evento (evento.id)}
                                    <TableBodyRow>
                                        <td>{dataCurta(evento.data)}</td>
                                        <td>{evento.starttime}–{evento.endtime}</td>
                                        <td>{evento.nome}</td>
                                        <td>{evento.agenda}</td>
                                        <td>{evento.unidades.join(' · ') || SEM_DATA}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>

            {#each [
                { chave: 'enquetes', titulo: 'Enquetes com participação', grupo: relatorio.enquetes },
                { chave: 'informes', titulo: 'Informes com participação', grupo: relatorio.informes },
                { chave: 'listas', titulo: 'Listas de presença com participação', grupo: relatorio.listas_presenca },
                { chave: 'diarios', titulo: 'Diários de instrução com participação', grupo: relatorio.diarios },
            ] as fluxo (fluxo.chave)}
                <CartaoPainel titulo={fluxo.titulo} id={`gs-docente-${fluxo.chave}`}>
                        <div class="gs-kpis gs-historico-kpis">
                            <Kpi rotulo="Encaminhados">{fluxo.grupo.resumo.encaminhados}</Kpi>
                            {#if fluxo.chave === 'enquetes'}
                                <Kpi rotulo="Respondidos">{fluxo.grupo.resumo.respondidos}</Kpi>
                            {/if}
                            <Kpi rotulo="Analisados">{fluxo.grupo.resumo.analisados}</Kpi>
                            <Kpi rotulo="Arquivados">{fluxo.grupo.resumo.arquivados}</Kpi>
                        </div>
                        {#if fluxo.grupo.itens.length === 0}
                            <p class="sys-vazio">Nenhum registro com participação deste docente.</p>
                        {:else}
                            <div class="overflow-x-auto">
                                <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                    <thead>
                                        <tr><th>Título</th><th>Data</th><th>Participação</th></tr>
                                    </thead>
                                    <tbody>
                                        {#each fluxo.grupo.itens as item (item.id)}
                                            <TableBodyRow>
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
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                        {/if}
                </CartaoPainel>
            {/each}

            <CartaoPainel titulo="Avisos em que é citado" id="gs-docente-avisos">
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
            </CartaoPainel>
        {/if}
        {:else if aba === 'acompanhamento'}
            <AcompanhamentoInformes {config} userid={docenteId} nomeUsuario={nomeUsuario} />
        {:else if carregandoIndicacao}
            <p class="sys-muted" role="status" aria-busy="true">Carregando a indicação…</p>
        {:else if !docenteId}
            <p class="sys-vazio">Selecione um docente para ver a indicação.</p>
        {:else if indicacao}
            <CartaoPainel titulo={`Indicação de ${indicacao.usuario.nome}`} id="gs-docente-indicacao">
                <p class="sys-muted gs-historico-nota">
                    Certificações das designações do docente e as unidades didáticas do mesmo registro de designação.
                </p>
                {#if indicacao.certificacoes.length === 0}
                    <p class="sys-vazio">Nenhuma certificação registrada nas designações deste docente.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th>Certificação</th><th>Sigla</th><th>Situação</th>
                                    <th>Designação</th><th>Unidades didáticas relacionadas</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each indicacao.certificacoes as certificacao (certificacao.id)}
                                    <TableBodyRow>
                                        <td>{certificacao.nome}</td>
                                        <td>{certificacao.sigla || SEM_DATA}</td>
                                        <td>
                                            <Selo tom={certificacao.emvigor ? 'sucesso' : 'neutro'}>
                                                {certificacao.emvigor ? 'Em vigor' : 'Fora da vigência'}
                                            </Selo>
                                        </td>
                                        <td class="sys-muted">{certificacao.designacoes.join(' · ') || SEM_DATA}</td>
                                        <td>
                                            {#if certificacao.unidades.length === 0}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {:else}
                                                <span class="gs-docente-selos">
                                                    {#each certificacao.unidades as unidade (unidade.id)}
                                                        <Selo tom={unidade.emvigor ? 'sucesso' : 'neutro'} tamanho="sm">
                                                            {unidade.nome}
                                                        </Selo>
                                                    {/each}
                                                </span>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>
        {/if}

        <!-- Bottom navigation do Relatório (Flowbite Svelte, §6): o histórico
             acadêmico, o Acompanhamento e a Indicação por docente, um de cada vez. -->
        <BottomNav position="fixed" class="gs-bottom-nav" classes={{ inner: 'grid-cols-3' }}
            aria-label="Seções do histórico acadêmico docente">
            <BottomNavItem btnName="Histórico" active={aba === 'historico'}
                aria-pressed={aba === 'historico'} onclick={() => (aba = 'historico')}>
                <BookOpenOutline />
                <span class="gs-bn-rotulo">Histórico</span>
            </BottomNavItem>
            <BottomNavItem btnName="Acompanhamento" active={aba === 'acompanhamento'}
                aria-pressed={aba === 'acompanhamento'} onclick={() => (aba = 'acompanhamento')}>
                <FileLinesOutline />
                <span class="gs-bn-rotulo">Acompanhamento</span>
            </BottomNavItem>
            <BottomNavItem btnName="Indicação" active={aba === 'indicacao'}
                aria-pressed={aba === 'indicacao'} onclick={() => (aba = 'indicacao')}>
                <BadgeCheckOutline />
                <span class="gs-bn-rotulo">Indicação</span>
            </BottomNavItem>
        </BottomNav>
    </div>
</section>

<style>
    /* A grade e o tile vêm do Relatório (`.gs-kpis` + `Kpi`); aqui só a folga
       entre o resumo e a tabela do grupo. */
    .gs-historico-kpis {
        margin: 0 0 0.75rem;
    }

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
