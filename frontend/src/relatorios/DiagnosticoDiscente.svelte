<script lang="ts">
    /**
     * Diagnóstico discente (bloco do Relatório de neuroaprendizagem, §1).
     *
     * A seção própria saiu da sidebar: o componente é montado dentro de
     * `NeuroRelatorio.svelte` com `embutido` e `useridExterno`, e usa o discente
     * escolhido no topo do relatório.
     *
     * Só leitura: o estudante escolhido é cruzado com os cursos acadêmicos em
     * que ele está na turma, os projetos pedagógicos dos vínculos, as unidades
     * didáticas dos currículos, os eventos delas, as listas de presença, os
     * diários de instrução e as avaliações com os quizzes vinculados. As
     * porcentagens (presença, metodologias, fatos observados, acerto por função
     * cognitiva e por conteúdo curricular) chegam calculadas do serviço —
     * `local_gestaoacademica\local\servicos\diagnostico` —, para a tela não
     * repetir a regra de tentativa concluída nem a soma de pontos por item.
     *
     * Cada evento abre no próprio lugar (`<details>`) com a presença do
     * estudante na lista e o diário de instrução do dia; o CSV sai do que está
     * na tela, pelo `baixarCsv` dos relatórios (não é entidade de `csv::ENTIDADES`).
     */
    import { onMount, untrack } from 'svelte';
    import { operationApi } from '../lib/api';
    import { baixarCsv } from '../lib/csv';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Botao from '../lib/ui/Botao.svelte';
    import { SEM_DATA, dataCurta } from '../lib/datas';
    import BarChart from '../lib/graficos/BarChart.svelte';
    import RadarChart from '../lib/graficos/RadarChart.svelte';
    import type { Barra, SerieRadar } from '../lib/graficos/types';
    // Bloco Questionários: o antigo Relatório de questionários mora aqui (§16).
    import Kpi from './paineis/Kpi.svelte';
    // Perfil cognitivo do mesmo estudante (§1/servicos/cognitivo): a seção antiga
    // do Painel cognitivo foi mesclada aqui, com o seletor desta tela.
    import PainelCognitivo from './paineis/PainelCognitivo.svelte';
    import QuestionariosConteudo from './QuestionariosConteudo.svelte';
    import type { RelatorioQuestionarios } from './questionarios/tipos';
    import Cartao from './paineis/Cartao.svelte';

    let { config, aoInvestigar, useridExterno = 0, embutido = false }: {
        config: { section: string; sesskey: string; apiUrl: string };
        /** Abre o drill-down de evidências no Relatório de neuroaprendizagem. */
        aoInvestigar?: (funcaoid: number, userid: number) => void;
        /** Discente escolhido pelo relatório de neuroaprendizagem (seção única). */
        useridExterno?: number;
        /** Embutido no relatório de neuroaprendizagem: sem o seletor próprio. */
        embutido?: boolean;
    } = $props();

    interface Opcao {
        id: number;
        nome: string;
        codigo?: string;
        cursoid?: number;
        projetoid?: number;
    }

    interface Percentual {
        id: number;
        nome: string;
        sigla: string;
        percentual: number | null;
        ganhos?: number;
        maximo?: number;
    }

    interface Metodologia extends Percentual {
        diarios: number;
    }

    interface Fato extends Percentual {
        ocorrencias: number;
    }

    interface Avaliacao {
        id: number;
        nome: string;
        tipos: string[];
        quizzes: { id: number; nome: string }[];
    }

    /** Presença do estudante numa lista que inclui o evento. */
    interface ListaEvento {
        listaid: number;
        titulo: string;
        timecreated: number;
        presenca: string;
        motivo: string;
        motivosigla: string;
    }

    /** Diário de instrução do estudante para o evento. */
    interface DiarioEvento {
        id: number;
        titulo: string;
        observacao: string;
        metodologias: string[];
        fatos: string[];
    }

    interface Evento {
        id: number;
        data: number;
        nome: string;
        starttime: string;
        endtime: string;
        listas: ListaEvento[];
        diarios: DiarioEvento[];
    }

    interface Presenca {
        listas: number;
        presentes: number;
        ausentes: number;
        com_motivo: number;
        percentual: number | null;
    }

    interface Unidade {
        id: number;
        nome: string;
        codigo: string;
        cursoid: number;
        cursonome: string;
        projetoid: number;
        projetonome: string;
        eventos: Evento[];
        presenca: Presenca;
        diarios: number;
        metodologias: Metodologia[];
        fatos: Fato[];
        avaliacoes: Avaliacao[];
        funcoes: Percentual[];
        conteudos: Percentual[];
    }

    interface Resumo {
        unidades: number;
        eventos: number;
        listas: number;
        presentes: number;
        ausentes: number;
        diarios: number;
        avaliacoes: number;
        quizzes: number;
        presenca: number | null;
        funcoes: number;
        conteudos: number;
    }

    interface Relatorio {
        usuario: { id: number; nome: string; username: string };
        filtros: { cursos: Opcao[]; projetos: Opcao[]; unidades: Opcao[] };
        curso: string;
        projeto: string;
        unidade: string;
        unidades: Unidade[];
        funcoes: Percentual[];
        conteudos: Percentual[];
        resumo: Resumo;
    }

    let usuarios = $state<{ id: number; nome: string; username: string }[]>([]);
    let userid = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let carregandoUsuarios = $state(true);
    let erro = $state('');
    // Bloco Questionários do estudante (o antigo Relatório de questionários).
    let questionarios = $state<RelatorioQuestionarios | null>(null);
    let carregandoQuestionarios = $state(false);
    let erroQuestionarios = $state('');

    /** Filtros da tela: o servidor recalcula as porcentagens com eles. */
    let cursoid = $state(0);
    let projetoid = $state(0);
    let unidadeid = $state(0);

    /** Opções do filtro de unidade: só as do curso e do projeto escolhidos. */
    let unidadesDoFiltro = $derived((relatorio?.filtros.unidades ?? []).filter((unidade) => {
        if (cursoid > 0 && unidade.cursoid !== cursoid) {
            return false;
        }
        return !(projetoid > 0 && unidade.projetoid !== projetoid);
    }));

    /** Presença por unidade no gráfico de barras. */
    let barrasPresenca = $derived<Barra[]>((relatorio?.unidades ?? [])
        .filter((unidade) => unidade.presenca.percentual !== null)
        .map((unidade) => ({
            id: unidade.id,
            rotulo: unidade.nome,
            valor: unidade.presenca.percentual ?? 0,
            max: 100,
        })));

    /** Acerto por função cognitiva, da maior para a menor (até oito itens). */
    let funcoesComValor = $derived((relatorio?.funcoes ?? [])
        .filter((funcao) => funcao.percentual !== null)
        .slice(0, 8));

    let barrasFuncoes = $derived<Barra[]>(funcoesComValor.map((funcao) => ({
        id: funcao.id,
        rotulo: rotuloItem(funcao),
        valor: funcao.percentual ?? 0,
        max: 100,
    })));

    /** Teia das funções cognitivas com o acerto acumulado do estudante. */
    let radarFuncoes = $derived<SerieRadar[]>(funcoesComValor.length >= 3 ? [{
        id: 'funcoes',
        rotulo: 'Acerto (%)',
        pontos: funcoesComValor.map((funcao) => ({
            eixo: rotuloItem(funcao),
            valor: funcao.percentual ?? 0,
            max: 100,
        })),
    }] : []);

    /** Rótulo do item: a sigla quando existe, senão o título. */
    function rotuloItem(item: Percentual): string {
        return item.sigla !== '' ? item.sigla : item.nome;
    }

    /** Texto do percentual com uma casa, ou o marcador de conteúdo ausente. */
    function textoPercentual(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return `${Math.round(valor * 10) / 10}`.replace('.', ',') + '%';
    }

    /** Classe do tom da barra conforme o percentual. */
    function tomPercentual(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return 'gs-diag-barra-vazia';
        }
        if (valor >= 75) {
            return 'gs-diag-barra-alta';
        }
        return valor >= 50 ? 'gs-diag-barra-media' : 'gs-diag-barra-baixa';
    }

    /** Resumo da presença do evento no cabeçalho do detalhe. */
    function resumoPresenca(evento: Evento): string {
        if (evento.listas.length === 0) {
            return 'Sem lista';
        }
        const presentes = evento.listas.filter((lista) => lista.presenca === 'P').length;
        if (presentes === evento.listas.length) {
            return 'Presente';
        }
        return presentes === 0 ? 'Ausente' : `${presentes}/${evento.listas.length} presente(s)`;
    }

    /**
     * Tentativas de questionário do estudante, sem os filtros acadêmicos.
     *
     * É o conteúdo do antigo Relatório de questionários: o diagnóstico é o único
     * lugar da sidebar que mostra o dado agora (§16).
     */
    async function carregarQuestionarios(): Promise<void> {
        questionarios = null;
        erroQuestionarios = '';
        if (userid <= 0) {
            return;
        }
        carregandoQuestionarios = true;
        try {
            const resposta = await operationApi<{ relatorio: RelatorioQuestionarios }>(
                config.apiUrl,
                config.sesskey,
                'questionarios_relatorio',
                { userid },
            );
            if (!resposta.ok) {
                throw new Error(resposta.error);
            }
            questionarios = resposta.relatorio;
        } catch (falha) {
            erroQuestionarios = falha instanceof Error ? falha.message : String(falha);
        } finally {
            carregandoQuestionarios = false;
        }
    }

    /** Carrega o diagnóstico do estudante e dos filtros atuais. */
    async function carregar(): Promise<void> {
        if (userid <= 0) {
            relatorio = null;
            questionarios = null;
            erroQuestionarios = '';
            return;
        }
        carregando = true;
        erro = '';
        // Os filtros acadêmicos não recortam o bloco de questionários: ele só é
        // relido quando o estudante muda.
        if (questionarios?.usuario.id !== userid) {
            void carregarQuestionarios();
        }
        try {
            const resposta = await operationApi<{ relatorio: Relatorio }>(
                config.apiUrl,
                config.sesskey,
                'diagnostico_relatorio',
                { userid, cursoid, projetoid, unidadeid },
            );
            if (!resposta.ok) {
                throw new Error(resposta.error);
            }
            relatorio = resposta.relatorio;
        } catch (falha) {
            erro = falha instanceof Error ? falha.message : String(falha);
            relatorio = null;
        } finally {
            carregando = false;
        }
    }

    /** Troca de estudante: os filtros voltam ao estado inicial. */
    function trocarEstudante(): void {
        cursoid = 0;
        projetoid = 0;
        unidadeid = 0;
        void carregar();
    }

    /** Troca de curso ou projeto: a unidade escolhida pode sair do filtro. */
    function trocarFiltro(): void {
        if (unidadeid > 0 && !unidadesDoFiltro.some((unidade) => unidade.id === unidadeid)) {
            unidadeid = 0;
        }
        void carregar();
    }

    /** Percentual da planilha: vírgula decimal, vazio quando não há denominador. */
    function csvPercentual(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return '';
        }
        return `${Math.round(valor * 10) / 10}`.replace('.', ',');
    }

    /**
     * Exporta o diagnóstico em CSV: uma linha por porcentagem da unidade.
     *
     * O arquivo segue o mesmo formato dos relatórios (§16): `;` e BOM pelo
     * `baixarCsv`. É o que está na tela com os filtros atuais.
     */
    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [[
            'Curso', 'Projeto pedagógico', 'Unidade didática', 'Tipo', 'Item', 'Ocorrências', 'Percentual',
        ]];
        for (const unidade of relatorio.unidades) {
            const base = [unidade.cursonome, unidade.projetonome, unidade.nome];
            linhas.push([...base, 'Presença', 'Presenças',
                `${unidade.presenca.presentes}/${unidade.presenca.listas}`, csvPercentual(unidade.presenca.percentual)]);
            for (const metodologia of unidade.metodologias) {
                linhas.push([...base, 'Metodologia didática', metodologia.nome,
                    String(metodologia.diarios), csvPercentual(metodologia.percentual)]);
            }
            for (const fato of unidade.fatos) {
                linhas.push([...base, 'Fato observado', rotuloItem(fato),
                    String(fato.ocorrencias), csvPercentual(fato.percentual)]);
            }
            for (const funcao of unidade.funcoes) {
                linhas.push([...base, 'Função cognitiva', rotuloItem(funcao),
                    `${funcao.ganhos ?? 0}/${funcao.maximo ?? 0}`, csvPercentual(funcao.percentual)]);
            }
            for (const conteudo of unidade.conteudos) {
                linhas.push([...base, 'Conteúdo curricular', conteudo.nome,
                    `${conteudo.ganhos ?? 0}/${conteudo.maximo ?? 0}`, csvPercentual(conteudo.percentual)]);
            }
        }
        baixarCsv(`diagnostico-discente-${relatorio.usuario.username}.csv`, linhas);
    }

    /** Último discente recebido do relatório dono (o `onMount` grava o inicial). */
    let ultimoExterno = 0;
    /** Só depois do primeiro carregamento o efeito reage à troca no pai. */
    let montado = false;

    // Embutido no relatório de neuroaprendizagem: o seletor é o de lá, e trocar
    // de discente recarrega as duas leituras.
    $effect(() => {
        const alvo = useridExterno;
        if (!embutido || !montado || alvo === ultimoExterno) {
            return;
        }
        ultimoExterno = alvo;
        untrack(() => {
            userid = alvo;
            if (alvo <= 0) {
                relatorio = null;
                questionarios = null;
                return;
            }
            cursoid = 0;
            projetoid = 0;
            unidadeid = 0;
            relatorio = null;
            questionarios = null;
            void carregar();
        });
    });

    onMount(async () => {
        // Embutido o discente vem do pai: não há lista própria para carregar.
        if (embutido) {
            carregandoUsuarios = false;
            userid = useridExterno;
            ultimoExterno = userid;
            if (userid > 0) {
                void carregar();
            }
            montado = true;
            return;
        }
        try {
            const resposta = await operationApi<{ usuarios: { id: number; nome: string; username: string }[] }>(
                config.apiUrl,
                config.sesskey,
                'diagnostico_usuarios',
                {},
            );
            if (!resposta.ok) {
                throw new Error(resposta.error);
            }
            usuarios = resposta.usuarios ?? [];
        } catch (falha) {
            erro = falha instanceof Error ? falha.message : String(falha);
        } finally {
            carregandoUsuarios = false;
        }
    });
</script>

{#snippet barra(valor: number | null | undefined)}
    <span class="gs-diag-barra" role="img" aria-label={textoPercentual(valor)}>
        <span class="gs-diag-barra-preenchida {tomPercentual(valor)}"
            style:width={`${valor ?? 0}%`}></span>
    </span>
{/snippet}

{#snippet tabelaPercentuais(titulo: string, vazio: string, itens: Percentual[], contagem?: (item: Percentual) => string)}
    <div class="gs-diag-bloco">
        <h4 class="gs-passo-subtitulo">{titulo}</h4>
        {#if itens.length === 0}
            <p class="sys-muted">{vazio}</p>
        {:else}
            <div class="overflow-x-auto">
                <table class="sys-tabela">
                    <thead>
                        <tr>
                            <th scope="col">Item</th>
                            {#if contagem}
                                <th scope="col">Ocorrências</th>
                            {/if}
                            <th scope="col">Percentual</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each itens as item (item.id)}
                            <tr>
                                <td>
                                    {item.nome}
                                    {#if item.sigla}
                                        <span class="gs-diag-sigla">{item.sigla}</span>
                                    {/if}
                                </td>
                                {#if contagem}
                                    <td>{contagem(item)}</td>
                                {/if}
                                <td class="gs-diag-percentual">
                                    {@render barra(item.percentual)}
                                    <span>{textoPercentual(item.percentual)}</span>
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>
        {/if}
    </div>
{/snippet}

<div class="gs-app gs-diagnostico">
    <section class="sys-cartao" aria-labelledby="gs-diag-titulo">
        <div class="sys-cartao-corpo gs-campos">
            <div class="gs-diag-cabecalho">
                <h2 class="sys-cartao-titulo" id="gs-diag-titulo">Diagnóstico discente</h2>
                <Botao variante="contorno" tamanho="sm" onclick={exportarCsv} disabled={!relatorio}>
                    Exportar CSV
                </Botao>
            </div>
            <p class="sys-cartao-texto">
                Presença, metodologias, fatos observados e acerto por função cognitiva e conteúdo
                curricular do estudante, por unidade didática.
            </p>

            {#if !embutido && usuarios.length === 0 && !carregandoUsuarios}
                <Alerta tom="info" papel="status">
                    Nenhum estudante está em subturma, então não há diagnóstico a montar.
                </Alerta>
            {/if}

            <div class="gs-diag-filtros">
                <label class="gs-filtro">
                    <span>Discente</span>
                    {#if embutido}
                        <!-- O discente vem do seletor do relatório dono (seção única). -->
                        <p class="sys-muted" role="status">
                            {relatorio?.usuario.nome ?? 'Selecione o discente no topo do relatório'}
                        </p>
                    {:else}
                        <select class="sys-selecao" bind:value={userid} onchange={trocarEstudante}
                            disabled={carregandoUsuarios}>
                            <option value={0}>Selecione o discente</option>
                            {#each usuarios as usuario (usuario.id)}
                                <option value={usuario.id}>{usuario.nome}</option>
                            {/each}
                        </select>
                    {/if}
                </label>
                <label class="gs-filtro">
                    <span>Curso</span>
                    <select class="sys-selecao" bind:value={cursoid} onchange={trocarFiltro}
                        disabled={!relatorio}>
                        <option value={0}>Todos</option>
                        {#each relatorio?.filtros.cursos ?? [] as curso (curso.id)}
                            <option value={curso.id}>{curso.nome}</option>
                        {/each}
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Projeto pedagógico</span>
                    <select class="sys-selecao" bind:value={projetoid} onchange={trocarFiltro}
                        disabled={!relatorio}>
                        <option value={0}>Todos</option>
                        {#each relatorio?.filtros.projetos ?? [] as projeto (projeto.id)}
                            <option value={projeto.id}>{projeto.nome}</option>
                        {/each}
                    </select>
                </label>
                <label class="gs-filtro">
                    <span>Unidade didática</span>
                    <select class="sys-selecao" bind:value={unidadeid} onchange={() => void carregar()}
                        disabled={!relatorio}>
                        <option value={0}>Todas</option>
                        {#each unidadesDoFiltro as unidade (unidade.id)}
                            <option value={unidade.id}>{unidade.nome}</option>
                        {/each}
                    </select>
                </label>
            </div>

            {#if erro}
                <Alerta tom="erro" papel="alert">{erro}</Alerta>
            {/if}
            {#if carregando}
                <p class="sys-muted" role="status" aria-busy="true">Carregando o diagnóstico…</p>
            {/if}
        </div>
    </section>

    {#if relatorio && !carregando}
        <section class="sys-cartao" aria-labelledby="gs-diag-resumo">
            <div class="sys-cartao-corpo">
                <h3 class="sys-cartao-titulo" id="gs-diag-resumo">{relatorio.usuario.nome}</h3>
                <p class="sys-cartao-texto">
                    {relatorio.curso || 'Todos os cursos'}
                    · {relatorio.projeto || 'Todos os projetos pedagógicos'}
                    · {relatorio.unidade || 'Todas as unidades didáticas'}
                </p>
                <div class="gs-kpis gs-diag-kpis">
                    <Kpi rotulo="Presença">{textoPercentual(relatorio.resumo.presenca)}</Kpi>
                    <Kpi rotulo="Unidades didáticas">{relatorio.resumo.unidades}</Kpi>
                    <Kpi rotulo="Eventos">{relatorio.resumo.eventos}</Kpi>
                    <Kpi rotulo="Listas de presença">{relatorio.resumo.listas}</Kpi>
                    <Kpi rotulo="Diários de instrução">{relatorio.resumo.diarios}</Kpi>
                    <Kpi rotulo="Avaliações">{relatorio.resumo.avaliacoes}</Kpi>
                    <Kpi rotulo="Quizzes">{relatorio.resumo.quizzes}</Kpi>
                </div>
            </div>
        </section>

        <Cartao titulo="Gráficos" id="gs-diag-graficos">
            <div class="gs-diag-graficos">
                <div class="gs-diag-grafico">
                    <h4 class="gs-passo-subtitulo">Presença por unidade didática</h4>
                    <BarChart barras={barrasPresenca} ariaLabel="Presença por unidade didática" sufixo="%" />
                </div>
                <div class="gs-diag-grafico">
                    <h4 class="gs-passo-subtitulo">Acerto por função cognitiva</h4>
                    <BarChart barras={barrasFuncoes} ariaLabel="Acerto por função cognitiva" sufixo="%" />
                </div>
                <div class="gs-diag-grafico">
                    <h4 class="gs-passo-subtitulo">Teia das funções cognitivas</h4>
                    <RadarChart series={radarFuncoes} ariaLabel="Acerto por função cognitiva do discente" />
                </div>
            </div>
        </Cartao>

        <Cartao titulo="Questionários" id="gs-diag-questionarios" texto="Tentativas finalizadas nos questionários do Moodle, com o acerto por conteúdo curricular e as competências de cada questão (Classificador de itens avaliativos). O bloco considera todas as tentativas do estudante, sem os filtros acima.">
            {#if erroQuestionarios}
                <Alerta tom="erro" papel="alert">{erroQuestionarios}</Alerta>
            {/if}
            {#if carregandoQuestionarios}
                <p class="sys-muted" role="status" aria-busy="true">Carregando os questionários…</p>
            {:else if questionarios}
                <QuestionariosConteudo relatorio={questionarios} />
            {/if}
        </Cartao>

        {#if relatorio.unidades.length === 0}
            <section class="sys-cartao">
                <div class="sys-cartao-corpo">
                    <p class="sys-muted">Nenhuma unidade didática para os filtros escolhidos.</p>
                </div>
            </section>
        {/if}

        {#each relatorio.unidades as unidade (unidade.id)}
            <section class="sys-cartao" aria-labelledby={`gs-diag-unidade-${unidade.id}`}>
                <div class="sys-cartao-corpo">
                    <h3 class="sys-cartao-titulo" id={`gs-diag-unidade-${unidade.id}`}>{unidade.nome}</h3>
                    <p class="sys-cartao-texto">
                        {unidade.cursonome}
                        {#if unidade.projetonome}
                            · {unidade.projetonome}
                        {/if}
                    </p>

                    <div class="gs-kpis gs-diag-kpis">
                        <Kpi rotulo="Presença"
                            nota={`${unidade.presenca.presentes} de ${unidade.presenca.listas}`}>
                            {textoPercentual(unidade.presenca.percentual)}</Kpi>
                        <Kpi rotulo="Ausências">{unidade.presenca.ausentes}</Kpi>
                        <Kpi rotulo="Ausências com motivo">{unidade.presenca.com_motivo}</Kpi>
                        <Kpi rotulo="Eventos">{unidade.eventos.length}</Kpi>
                        <Kpi rotulo="Avaliações">{unidade.avaliacoes.length}</Kpi>
                    </div>

                    <div class="gs-diag-bloco">
                        <h4 class="gs-passo-subtitulo">Eventos</h4>
                        {#if unidade.eventos.length === 0}
                            <p class="sys-muted">Nenhum evento programado para a unidade.</p>
                        {:else}
                            <ul class="gs-diag-eventos">
                                {#each unidade.eventos as evento (evento.id)}
                                    <li>
                                        <details class="gs-diag-evento">
                                            <summary>
                                                <span class="gs-diag-evento-data">{dataCurta(evento.data)}</span>
                                                <span class="gs-diag-evento-hora">{evento.starttime}–{evento.endtime}</span>
                                                <span class="gs-diag-evento-nome">{evento.nome}</span>
                                                <span class="gs-diag-evento-selo">{resumoPresenca(evento)}</span>
                                            </summary>
                                            <div class="gs-diag-evento-corpo">
                                                <h5 class="gs-passo-subtitulo">Presença</h5>
                                                {#if evento.listas.length === 0}
                                                    <p class="sys-muted">
                                                        Sem lista de presença do estudante para este evento.
                                                    </p>
                                                {:else}
                                                    <ul class="gs-diag-linhas">
                                                        {#each evento.listas as lista (lista.listaid)}
                                                            <li>
                                                                <strong>{lista.titulo}</strong>
                                                                <span class={lista.presenca === 'P' ? 'gs-diag-presente' : 'gs-diag-ausente'}>
                                                                    {lista.presenca === 'P' ? 'Presente' : 'Ausente'}
                                                                </span>
                                                                {#if lista.motivo || lista.motivosigla}
                                                                    <span class="sys-muted">
                                                                        Motivo: {lista.motivosigla
                                                                            ? `${lista.motivo} (${lista.motivosigla})`
                                                                            : lista.motivo}
                                                                    </span>
                                                                {/if}
                                                                <span class="sys-muted">Lista de {dataCurta(lista.timecreated)}</span>
                                                            </li>
                                                        {/each}
                                                    </ul>
                                                {/if}

                                                <h5 class="gs-passo-subtitulo">Diário de instrução</h5>
                                                {#if evento.diarios.length === 0}
                                                    <p class="sys-muted">
                                                        Sem diário de instrução do estudante para este evento.
                                                    </p>
                                                {:else}
                                                    {#each evento.diarios as diario (diario.id)}
                                                        <div class="gs-diag-diario">
                                                            <strong>{diario.titulo}</strong>
                                                            {#if diario.observacao}
                                                                <p>{diario.observacao}</p>
                                                            {/if}
                                                            {#if diario.metodologias.length > 0}
                                                                <p class="sys-muted">
                                                                    Metodologias: {diario.metodologias.join(', ')}
                                                                </p>
                                                            {/if}
                                                            {#if diario.fatos.length > 0}
                                                                <p class="sys-muted">
                                                                    Fatos observados: {diario.fatos.join(', ')}
                                                                </p>
                                                            {/if}
                                                        </div>
                                                    {/each}
                                                {/if}
                                            </div>
                                        </details>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>

                    {@render tabelaPercentuais('Metodologias didáticas', 'Nenhum diário de instrução registrado nos eventos da unidade.', unidade.metodologias, (item) => String((item as Metodologia).diarios))}
                    {@render tabelaPercentuais('Fatos observados', 'Nenhum fato observado registrado nos diários da unidade.', unidade.fatos, (item) => String((item as Fato).ocorrencias))}

                    <div class="gs-diag-bloco">
                        <h4 class="gs-passo-subtitulo">Avaliações</h4>
                        {#if unidade.avaliacoes.length === 0}
                            <p class="sys-muted">Nenhuma avaliação vinculada à unidade.</p>
                        {:else}
                            <ul class="gs-diag-avaliacoes">
                                {#each unidade.avaliacoes as avaliacao (avaliacao.id)}
                                    <li>
                                        <strong>{avaliacao.nome}</strong>
                                        {#if avaliacao.tipos.length > 0}
                                            <span class="sys-muted">{avaliacao.tipos.join(', ')}</span>
                                        {/if}
                                        <span class="sys-muted">
                                            {avaliacao.quizzes.length > 0
                                                ? avaliacao.quizzes.map((quiz) => quiz.nome).join(', ')
                                                : 'Sem quiz vinculado'}
                                        </span>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    </div>

                    {@render tabelaPercentuais('Funções cognitivas', 'Nenhuma função cognitiva relacionada aos itens das avaliações.', unidade.funcoes)}
                    {@render tabelaPercentuais('Conteúdos curriculares', 'Nenhum conteúdo curricular relacionado aos itens das avaliações.', unidade.conteudos)}
                </div>
            </section>
        {/each}

        <Cartao titulo="Acerto geral" id="gs-diag-global" texto="Todas as tentativas finalizadas do estudante nos quizzes avaliados, com os filtros escolhidos.">
            {@render tabelaPercentuais('Funções cognitivas', 'Nenhuma função cognitiva relacionada aos itens.', relatorio.funcoes)}
            {@render tabelaPercentuais('Conteúdos curriculares', 'Nenhum conteúdo curricular relacionado aos itens.', relatorio.conteudos)}
        </Cartao>

        <!-- Perfil cognitivo: o Painel cognitivo da sidebar antiga, com o estudante
             que esta seção escolheu (sem segundo seletor). -->
        {#if userid > 0}
            <PainelCognitivo {config} userid={userid} embutido {aoInvestigar} />
        {/if}
    {/if}
</div>

<style>
    .gs-diag-cabecalho {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
    }
    .gs-diag-filtros {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
        gap: 0.75rem;
    }
    /* A grade e o tile são os do Relatório (`.gs-kpis` + `Kpi`); aqui só a
       folga vertical que o cartão do diagnóstico pedia. */
    .gs-diag-kpis {
        margin: 0.75rem 0;
    }
    .gs-diag-graficos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(20rem, 1fr));
        gap: 1rem;
        margin-top: 0.75rem;
    }
    .gs-diag-grafico {
        min-width: 0;
    }
    .gs-diag-bloco {
        margin-top: 1rem;
    }
    .gs-diag-barra {
        display: inline-block;
        width: 8rem;
        height: 0.5rem;
        border-radius: 999px;
        background: var(--sys-fundo-subtil);
        overflow: hidden;
        vertical-align: middle;
    }
    .gs-diag-barra-preenchida {
        display: block;
        height: 100%;
    }
    .gs-diag-barra-alta {
        background: var(--color-success);
    }
    .gs-diag-barra-media {
        background: var(--sys-acento);
    }
    .gs-diag-barra-baixa {
        background: var(--color-danger);
    }
    .gs-diag-barra-vazia {
        background: var(--color-base-300);
    }
    .gs-diag-percentual {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        white-space: nowrap;
    }
    .gs-diag-sigla {
        margin-left: 0.35rem;
        font-size: 0.75rem;
        color: var(--sys-muted);
    }
    .gs-diag-eventos,
    .gs-diag-avaliacoes,
    .gs-diag-linhas {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding-left: 1.1rem;
    }
    .gs-diag-eventos {
        padding-left: 0;
        list-style: none;
    }
    .gs-diag-avaliacoes li,
    .gs-diag-linhas li {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .gs-diag-evento {
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-diag-evento summary {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.75rem;
        padding: 0.5rem 0.75rem;
        cursor: pointer;
    }
    .gs-diag-evento summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }
    .gs-diag-evento-data,
    .gs-diag-evento-hora {
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-diag-evento-nome {
        font-weight: 600;
    }
    .gs-diag-evento-selo {
        margin-left: auto;
        font-size: 0.75rem;
        font-weight: 650;
        color: var(--sys-dark);
    }
    .gs-diag-evento-corpo {
        display: grid;
        gap: 0.4rem;
        padding: 0 0.75rem 0.75rem;
    }
    .gs-diag-presente {
        font-weight: 650;
        color: var(--color-success);
    }
    .gs-diag-ausente {
        font-weight: 650;
        color: var(--color-danger);
    }
    .gs-diag-diario {
        display: grid;
        gap: 0.2rem;
        padding: 0.5rem 0.75rem;
        border-left: 3px solid var(--sys-acento);
        background: var(--sys-fundo-subtil);
        border-radius: var(--sys-raio);
    }
    .gs-diag-diario p {
        margin: 0;
    }
</style>
