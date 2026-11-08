<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    /**
     * Painel cognitivo integrado — seção do Relatório detalhado (AGENTS.md §16).
     *
     * Três blocos, dois recortes:
     *
     * 1. desenvolvimento: o acerto por função cognitiva ao longo das tentativas,
     *    com tendência e contagem de respostas;
     * 2. exigências dos itens: o que cada questão mobiliza e a dificuldade (b)
     *    já calibrada pela TRI;
     * 3. condições contextuais: os fatos observados do diário e a metodologia
     *    da aula, comparados com as ocasiões em que não foram registrados.
     *
     * O painel não emite diagnóstico: cada indício sai com o N dos dois lados e
     * a ressalva de que é indício. Toda a regra de mínimos vem do serviço; a
     * tela só apresenta.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import { baixarCsv } from '../../lib/csv';
    import { SEM_DATA, dataHora } from '../../lib/datas';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import Botao from '../../lib/ui/Botao.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import Cartao from './Cartao.svelte';

    /** Estudante do seletor. */
    type Estudante = { id: number; nome: string; username: string };
    /** Recorte de acerto (com marcador, sem marcador ou por marcador). */
    type Bucket = { respostas: number; ocasioes: number; percentual: number | null };
    /** Comparação da função em um marcador contextual. */
    type Comparacao = { chave: string; rotulo: string; tipo: string; com: number | null;
        sem: number | null; ncom: number; nsem: number; delta: number | null;
        /** Erro-padrão da diferença, em pontos percentuais. */
        erropadrao: number | null;
        /** ±1,96 EP: a diferença abaixo disto cabe no ruído da amostra. */
        banda: number | null;
        significativo: boolean; valido: boolean };
    /** Resíduo médio da função (acerto observado − esperado pelo Rasch). */
    type ResiduoFuncao = { media: number | null; n: number; erropadrao: number | null };
    /** Covariável contextual do modelo (logits e efeito em p.p.). */
    type Covariavel = { chave: string; rotulo: string; tipo: string; beta: number;
        efeitopp: number; erropadrao: number | null; banda: number | null;
        significativo: boolean; ridge: number; ocasioes: number };
    /** Modelo com o contexto dentro: θ ajustado e deslocamentos. */
    type Modelo = { nome: string; identificavel: boolean; ciclos: number; convergiu: boolean;
        ocasioes: number; ocasioescomtheta: number; respostas: number; referencia: number;
        /** Nível do aluno (τ) e tendência da série (γ). */
        nivel: number; tendencia: number;
        /** Ridge escolhido por validação cruzada sobre as ocasiões. */
        validacao: { ridge: number; dobras: number; candidatos: number[];
            perdas: Record<string, number>; perda: number | null;
            noborda: boolean; motivo: string };
        marcadores: Covariavel[] };
    /** Ponto da série da função (uma tentativa). */
    type Ponto = { tentativa: number; quiz: string; curso: string; time: number;
        percentual: number | null; respostas: number; theta: number | null;
        comcontexto: boolean; marcadores: string[];
        /** Resíduo médio da função na ocasião (p.p.) e o EP dele. */
        residuo: number | null; residuoep: number | null;
        /** θ com o deslocamento contextual (modelo) e o deslocamento em logits. */
        thetaajustado: number | null; efeito: number | null };
    /** Tendência do percentual por tentativa. */
    type Tendencia = { delta: number | null; inclinacao: number | null; pontos: number; valido: boolean };
    /** Uma das funções do catálogo, com ou sem medida. */
    type Funcao = { id: number; nome: string; sigla: string; respostas: number; ocasioes: number;
        percentual: number | null; ultima: { percentual: number | null; time: number } | null;
        tendencia: Tendencia; semmarcador: Bucket; commarcador: Bucket;
        indicio: 'persistente' | 'situacional' | 'sem-dados' | 'sem-indicio';
        serie: Ponto[]; marcadores: Comparacao[];
        /** Resíduo por marcador e o resíduo geral da função. */
        residuos: Comparacao[]; residuo: ResiduoFuncao };
    /** Questão respondida pelo estudante, com as funções e a dificuldade calibrada. */
    type Item = { questionid: number; nome: string; b: number | null; respostas: number;
        ocasioes: number; percentual: number | null;
        funcoes: { id: number; nome: string; sigla: string }[] };
    /** Marcador contextual agregado (fato observado ou metodologia). */
    type Marcador = { chave: string; tipo: string; rotulo: string; ocasioes: number;
        funcoes: { id: number; nome: string; sigla: string; com: number | null; sem: number | null;
            ncom: number; nsem: number; delta: number | null; erropadrao: number | null;
            banda: number | null; significativo: boolean; valido: boolean }[] };
    /** Indício pronto para investigação. */
    type Indicio = { tipo: 'persistente' | 'situacional'; funcaoid: number; nome: string; sigla: string;
        marcador: string; com: number | null; sem: number | null; ncom: number; nsem: number;
        delta: number | null; erropadrao: number | null; referencia: number | null;
        /** Efeito residual da mesma condição (controle de item e θ). */
        residual: Comparacao | null;
        /** Resíduo geral da função (indício persistente). */
        residuofuncao: ResiduoFuncao | null };
    /** Resumo do topo. */
    type Resumo = { tentativas: number; tentativascomcontexto: number; tentativassemcontexto: number;
        respostas: number; percentual: number | null; funcoes: number; funcoesmedidas: number;
        itens: number; itenscalibrados: number; indicios: number; janela: number;
        minrespostas: number; minfuncao: number; minocasioes: number; limiar: number };
    /** Payload da ação `cognitivo_painel`. */
    type Painel = { usuario: { id: number; nome: string; username: string }; resumo: Resumo;
        funcoes: Funcao[]; itens: Item[];
        contexto: { janela: number; marcadores: Marcador[] }; indicios: Indicio[];
        /** Modelo com o contexto dentro (θ ajustado + β por marcador). */
        modelo: Modelo;
        residuos: { janela: number; minrespostas: number; ocasioescomcontexto: number } };

    let {
        config,
        aoInvestigar,
        userid: useridProp = 0,
        embutido = false,
    }: {
        config: ConfigApp;
        /**
         * Abre o drill-down de evidências da função no Relatório de
         * neuroaprendizagem (a página troca de seção e leva o estudante e a
         * função). Sem o callback, o botão não aparece.
         */
        aoInvestigar?: (funcaoid: number, userid: number) => void;
        /**
         * Estudante vindo do seletor da seção que embute o painel (Diagnóstico
         * discente). Com ele o painel não carrega a lista nem mostra o seletor
         * próprio: o estudante é o mesmo da seção, que já tem o seu.
         */
        userid?: number;
        /** Embutido no Diagnóstico discente: sem a faixa e o seletor próprios. */
        embutido?: boolean;
    } = $props();

    let usuarios = $state<Estudante[]>([]);
    let userid = $state(0);
    let carregandoUsuarios = $state(true);
    let carregando = $state(false);
    let erro = $state('');
    let painel = $state<Painel | null>(null);
    let funcaoSelecionadaId = $state(0);

    /** Função cuja série está no gráfico. */
    const funcaoSelecionada = $derived(
        painel?.funcoes.find((funcao) => funcao.id === funcaoSelecionadaId) ?? null,
    );

    /** Número com uma casa e vírgula, ou o marcador de ausência. */
    function formatar(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return Number.isInteger(valor) ? String(valor) : valor.toFixed(1).replace('.', ',');
    }

    /** Percentual com o sufixo; a ausência de denominador é o `SEM_DATA`. */
    function pct(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${formatar(valor)}%`;
    }

    /** Delta em pontos percentuais, com o sinal. */
    function delta(valor: number | null | undefined): string {
        if (valor === null || valor === undefined) {
            return SEM_DATA;
        }
        return `${valor > 0 ? '+' : ''}${formatar(valor)} p.p.`;
    }

    /** Valor em pontos percentuais (erro-padrão e banda da diferença). */
    function pontos(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : `${formatar(valor)} p.p.`;
    }

    /** Dificuldade (b) com duas casas. */
    function dificuldade(valor: number | null | undefined): string {
        return valor === null || valor === undefined ? SEM_DATA : valor.toFixed(2).replace('.', ',');
    }

    /** Rótulo e tom do selo do indício. */
    function seloIndicio(indicio: Funcao['indicio']): { texto: string; tom: 'neutro' | 'aviso' | 'erro' | 'sucesso' } {
        switch (indicio) {
            case 'persistente':
                return { texto: 'Indício persistente', tom: 'erro' };
            case 'situacional':
                return { texto: 'Indício contextual', tom: 'aviso' };
            case 'sem-dados':
                return { texto: 'Sem dados', tom: 'neutro' };
            default:
                return { texto: 'Sem indício', tom: 'sucesso' };
        }
    }

    /** Carrega o seletor de estudantes (mesma lista do Diagnóstico discente). */
    async function carregar(): Promise<void> {
        carregandoUsuarios = true;
        erro = '';
        const resposta = await operationApi<{ usuarios: Estudante[] }>(
            config.apiUrl, config.sesskey, 'cognitivo_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios;
    }

    /** Carrega o painel do estudante escolhido. */
    async function carregarPainel(): Promise<void> {
        if (userid <= 0) {
            painel = null;
            return;
        }
        carregando = true;
        erro = '';
        const resposta = await operationApi<{ painel: Painel }>(
            config.apiUrl, config.sesskey, 'cognitivo_painel', { userid });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            painel = null;
            return;
        }
        painel = resposta.painel;
        // Abre no primeiro conjunto com medida — as funções sem item respondido
        // continuam na tabela, mas não fazem um gráfico vazio.
        const comMedida = painel.funcoes.find((funcao) => funcao.serie.length > 0);
        funcaoSelecionadaId = comMedida?.id ?? painel.funcoes[0]?.id ?? 0;
    }

    /** Troca de estudante: limpa o painel anterior e recarrega. */
    function trocarEstudante(): void {
        painel = null;
        funcaoSelecionadaId = 0;
        void carregarPainel();
    }

    /** CSV do quadro de funções (relatório, não cadastro: §16). */
    function exportarCsv(): void {
        if (!painel) {
            return;
        }
        const linhas: string[][] = [
            ['Função cognitiva', 'Sigla', 'Respostas', 'Ocasiões', 'Acerto (%)',
                'Tendência (p.p.)', 'Sem marcador (%)', 'Sem marcador (N)',
                'Com marcador (%)', 'Com marcador (N)', 'Indício'],
        ];
        for (const funcao of painel.funcoes) {
            linhas.push([
                funcao.nome,
                funcao.sigla,
                String(funcao.respostas),
                String(funcao.ocasioes),
                formatar(funcao.percentual),
                formatar(funcao.tendencia.delta),
                formatar(funcao.semmarcador.percentual),
                String(funcao.semmarcador.respostas),
                formatar(funcao.commarcador.percentual),
                String(funcao.commarcador.respostas),
                seloIndicio(funcao.indicio).texto,
            ]);
        }
        baixarCsv(`painel-cognitivo-${painel.usuario.id}.csv`, linhas);
    }

    onMount(() => {
        // Embutido, a lista de estudantes é a da seção (o Diagnóstico já carrega).
        if (!embutido) {
            void carregar();
        }
    });

    // Embutido no Diagnóstico discente: trocar o estudante na seção troca o painel
    // junto (não há seletor próprio para disparar a carga).
    $effect(() => {
        if (useridProp <= 0 || useridProp === userid) {
            return;
        }
        userid = useridProp;
        painel = null;
        funcaoSelecionadaId = 0;
        void carregarPainel();
    });
</script>

<section class="gs-painel-relatorio gs-cognitivo" aria-label="Perfil cognitivo">
    {#if embutido}
        <div>
            <h3 id="gs-cognitivo-titulo">Perfil cognitivo</h3>
            <p class="sys-muted">
                Desenvolvimento da função cognitiva e mobilização momentânea do mesmo estudante,
                com as condições da aula lado a lado. São indícios com contagem de respostas —
                não é diagnóstico.
            </p>
        </div>
    {:else}
        <div class="sys-faixa-escura">
            <h2 id="gs-cognitivo-titulo">Painel cognitivo</h2>
            <p class="sys-muted">
                Desenvolvimento da função cognitiva e mobilização momentânea, com o desempenho nas
                avaliações e as condições da aula lado a lado. O painel apresenta indícios com
                contagem de respostas — não emite diagnóstico.
            </p>
        </div>
    {/if}

    <div class="gs-conteudo">
        <div class="gs-barra">
            {#if !embutido}
                <label class="gs-filtro">
                    <span>Discente</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={userid}
                        onchange={trocarEstudante} disabled={carregandoUsuarios}>
                        <option value={0}>Selecione o discente</option>
                        {#each usuarios as usuario (usuario.id)}
                            <option value={usuario.id}>{usuario.nome}</option>
                        {/each}
                    </select>
                </label>
            {/if}
            <Botao variante="contorno" tamanho="sm" onclick={exportarCsv} disabled={!painel}>
                Exportar CSV
            </Botao>
        </div>

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        {#if usuarios.length === 0 && !carregandoUsuarios}
            <Alerta tom="info" papel="status">
                Nenhum estudante está em subturma, então não há painel a montar.
            </Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o painel…</p>
        {/if}

        {#if !painel && !carregando && userid === 0}
            <p class="sys-vazio">
                Escolha o discente para ver as duas camadas: o desenvolvimento das funções ao
                longo das tentativas e o efeito das condições registradas em cada aula.
            </p>
        {/if}

        {#if painel}
            <p class="sys-muted gs-cognitivo-resumo" role="status">
                {painel.resumo.tentativas} tentativa(s) no recorte
                ({painel.resumo.tentativascomcontexto} com contexto registrado) ·
                acerto ponderado {pct(painel.resumo.percentual)} em {painel.resumo.respostas}
                resposta(s) · {painel.resumo.funcoesmedidas} de {painel.resumo.funcoes}
                função(ões) medida(s) · {painel.resumo.itenscalibrados} de {painel.resumo.itens}
                item(ns) calibrado(s).
            </p>

            <!-- 1. Desenvolvimento por tentativa: o θ ajustado de cada ocasião. A tabela
                 de funções, a tendência e o histórico ficam na camada 1 do Perfil
                 cognitivo e não se repetem aqui. -->
            <Cartao acordeao aberto={false} titulo="Desenvolvimento por tentativa (θ ajustado)"
                id="gs-cognitivo-desenvolvimento">
                <p class="sys-muted">
                    Acerto ponderado da função em cada tentativa, com o θ da TRI, o θ ajustado
                    pelo contexto (τ + γ·t), o resíduo da função e as condições registradas
                    naquela aula. A tendência e o histórico da função ficam na camada 1 do
                    relatório — aqui a leitura é ocasião a ocasião.
                </p>
                <label class="gs-filtro">
                    <span>Função cognitiva</span>
                    <select class="sys-selecao sys-selecao-sm" bind:value={funcaoSelecionadaId}>
                        {#each painel.funcoes as funcao (funcao.id)}
                            <option value={funcao.id} disabled={funcao.serie.length === 0}>
                                {funcao.sigla ? `${funcao.sigla} · ` : ''}{funcao.nome}
                            </option>
                        {/each}
                    </select>
                </label>
                {#if funcaoSelecionada && funcaoSelecionada.serie.length > 0}
                    <div class="gs-relatorio-tabela">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Tentativa</th>
                                    <th scope="col">Questionário</th>
                                    <th scope="col" class="gs-numero">Acerto</th>
                                    <th scope="col" class="gs-numero">Itens</th>
                                    <th scope="col" class="gs-numero">θ</th>
                                    <th scope="col" class="gs-numero">θ ajustado</th>
                                    <th scope="col" class="gs-numero">Resíduo da função</th>
                                    <th scope="col">Contexto da aula</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each funcaoSelecionada.serie as ponto (ponto.tentativa)}
                                    <TableBodyRow>
                                        <td>{dataHora(ponto.time)}</td>
                                        <td>{ponto.quiz}</td>
                                        <td class="gs-numero">{pct(ponto.percentual)}</td>
                                        <td class="gs-numero">{ponto.respostas}</td>
                                        <td class="gs-numero">{formatar(ponto.theta)}</td>
                                        <td class="gs-numero">
                                            {formatar(ponto.thetaajustado)}
                                            {#if ponto.efeito !== null}
                                                <span class="sys-muted gs-cognitivo-nota">
                                                    ({delta(ponto.efeito)} logits)
                                                </span>
                                            {/if}
                                        </td>
                                        <td class="gs-numero">
                                            {delta(ponto.residuo)}
                                            {#if ponto.residuoep !== null}
                                                <span class="sys-muted gs-cognitivo-nota">
                                                    ±{formatar(ponto.residuoep)} p.p.
                                                </span>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if ponto.marcadores.length}
                                                {ponto.marcadores.join(' · ')}
                                            {:else if ponto.comcontexto}
                                                Sem marcador registrado
                                            {:else}
                                                <span class="sys-muted">Sem registro no dia</span>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {:else}
                    <p class="sys-vazio">
                        A função escolhida ainda não tem tentativa com item respondido no recorte.
                    </p>
                {/if}
            </Cartao>

            <!-- 2. Exigências dos itens: o que a questão mobiliza e o quanto ela cobra. -->
            <Cartao acordeao aberto={false} titulo="Exigências dos itens" id="gs-cognitivo-itens">
                <p class="sys-muted">
                    Cada questão respondida pelo discente, com as funções cognitivas que mobiliza
                    e a dificuldade calibrada (b) no conjunto do questionário ou global.
                </p>
                {#if painel.itens.length === 0}
                    <p class="sys-vazio">O discente ainda não tem questão respondida com pontuação.</p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Questão</th>
                                    <th scope="col">Funções cognitivas</th>
                                    <th scope="col" class="gs-numero">Dificuldade (b)</th>
                                    <th scope="col" class="gs-numero">Acerto do discente</th>
                                    <th scope="col" class="gs-numero">Respostas na TRI</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each painel.itens as item (item.questionid)}
                                    <TableBodyRow>
                                        <td>{item.nome}</td>
                                        <td>
                                            {#if item.funcoes.length}
                                                {item.funcoes.map((funcao) => funcao.sigla || funcao.nome).join(' · ')}
                                            {:else}
                                                <span class="sys-muted">{SEM_DATA}</span>
                                            {/if}
                                        </td>
                                        <td class="gs-numero">{dificuldade(item.b)}</td>
                                        <td class="gs-numero">{pct(item.percentual)}</td>
                                        <td class="gs-numero">{item.respostas}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </Cartao>

            <!-- 3. Acerto com e sem cada marcador: a comparação contextual com o N dos
                 dois lados e o EP da diferença. A lista de marcadores (origem, ocasiões
                 e datas) fica na camada 3 e o modelo com o contexto dentro, na camada 5
                 do Perfil cognitivo — não se repetem aqui. -->
            <Cartao acordeao aberto={false} titulo="Acerto com e sem cada marcador"
                id="gs-cognitivo-contexto">
                <p class="sys-muted">
                    Cada linha é uma função comparada em um marcador. A diferença é “sem o
                    marcador” menos “com o marcador”: positiva significa pior desempenho quando
                    ele aparece. O erro-padrão é o da diferença entre as duas proporções — a
                    diferença só passa do ruído quando fica fora da banda de 95% (±1,96 EP) — e
                    o indício contextual exige as duas condições: acima do limiar e da banda.
                </p>

                <Alerta tom="info" papel="status">
                    A comparação contextual só usa tentativas com diário de instrução no dia (ou no dia
                    anterior, janela de {painel.resumo.janela} dia). Tentativa sem registro fica fora
                    dos dois lados: ausência de registro não é ausência da condição.
                </Alerta>

                {#if painel.contexto.marcadores.length === 0}
                    <p class="sys-vazio">
                        Nenhum marcador contextual nas tentativas do discente. O diário de instrução
                        é a origem dos fatos observados e da metodologia.
                    </p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Função</th>
                                    <th scope="col">Marcador</th>
                                    <th scope="col" class="gs-numero">Com</th>
                                    <th scope="col" class="gs-numero">N</th>
                                    <th scope="col" class="gs-numero">Sem</th>
                                    <th scope="col" class="gs-numero">N</th>
                                    <th scope="col" class="gs-numero">Diferença</th>
                                    <th scope="col" class="gs-numero">Erro-padrão</th>
                                    <th scope="col" class="gs-numero">Banda (±)</th>
                                    <th scope="col">Leitura</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each painel.contexto.marcadores as marcador (marcador.chave)}
                                    {#each marcador.funcoes as comparacao (comparacao.id)}
                                        <TableBodyRow>
                                            <td>{comparacao.sigla || comparacao.nome}</td>
                                            <td>{marcador.rotulo}</td>
                                            <td class="gs-numero">{pct(comparacao.com)}</td>
                                            <td class="gs-numero">{comparacao.ncom}</td>
                                            <td class="gs-numero">{pct(comparacao.sem)}</td>
                                            <td class="gs-numero">{comparacao.nsem}</td>
                                            <td class="gs-numero">{delta(comparacao.delta)}</td>
                                            <td class="gs-numero">{pontos(comparacao.erropadrao)}</td>
                                            <td class="gs-numero">{pontos(comparacao.banda)}</td>
                                            <td>
                                                {#if !comparacao.valido}
                                                    <Selo tom="neutro" tamanho="sm">
                                                        Amostra insuficiente
                                                    </Selo>
                                                {:else if comparacao.significativo}
                                                    <Selo tom="aviso" tamanho="sm">
                                                        Diferença acima do ruído
                                                    </Selo>
                                                {:else}
                                                    <Selo tom="neutro" tamanho="sm">
                                                        Cabe no ruído
                                                    </Selo>
                                                {/if}
                                            </td>
                                        </TableBodyRow>
                                    {/each}
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </Cartao>

            <!-- 4. Indícios: o que investigar, com o N de cada lado. -->
            <Cartao acordeao aberto={false} titulo="Indícios para investigar"
                id="gs-cognitivo-indicios">
                <p class="sys-muted">
                    Mínimos aplicados: {painel.resumo.minrespostas} respostas em cada lado da
                    comparação, {painel.resumo.minfuncao} na função e
                    {painel.resumo.minocasioes} ocasiões com a função. O indício contextual também
                    precisa de diferença fora da banda de 95%. Abaixo disso, "sem dados".
                </p>
                {#if painel.indicios.length === 0}
                    <p class="sys-vazio">
                        Nenhum indício atinge os mínimos de amostra. Isso não confirma desenvolvimento
                        estável: só diz que os dados atuais não sustentam uma leitura.
                    </p>
                {:else}
                    <ul class="gs-cognitivo-indicios">
                        {#each painel.indicios as indicio, indice (indice)}
                            <li class="sys-cartao">
                                <div class="sys-cartao-corpo gs-cognitivo-indicio">
                                    <Selo tom={indicio.tipo === 'persistente' ? 'erro' : 'aviso'}
                                        tamanho="sm">
                                        {indicio.tipo === 'persistente'
                                            ? 'Persistente mesmo sem marcador'
                                            : 'Ligado à condição da aula'}
                                    </Selo>
                                    <p class="sys-cartao-titulo">
                                        {indicio.sigla || indicio.nome}
                                    </p>
                                    {#if indicio.tipo === 'persistente'}
                                        <p class="sys-cartao-texto">
                                            Acerto de {pct(indicio.sem)} nas {indicio.nsem} respostas
                                            da função, com erro-padrão de
                                            {pontos(indicio.erropadrao)}, contra
                                            {pct(indicio.referencia)} no conjunto do discente.
                                            Investigar a função cognitiva — o erro não acompanha
                                            a condição da aula.
                                        </p>
                                    {:else}
                                        <p class="sys-cartao-texto">
                                            Com <strong>{indicio.marcador}</strong>:
                                            {pct(indicio.com)} (N {indicio.ncom}); sem ele:
                                            {pct(indicio.sem)} (N {indicio.nsem}) — diferença de
                                            {delta(indicio.delta)}, com erro-padrão de
                                            {pontos(indicio.erropadrao)}.                                            Investigar a condição
                                            de aprendizagem daquele encontro.
                                        </p>
                                    {/if}
                                    {#if indicio.tipo === 'persistente' && indicio.residuofuncao
                                            && indicio.residuofuncao.media !== null}
                                        <p class="sys-cartao-texto">
                                            Ajustado por item e habilidade (Rasch): resíduo médio de
                                            {delta(indicio.residuofuncao.media)} em
                                            {indicio.residuofuncao.n} resposta(s)
                                            {#if indicio.residuofuncao.erropadrao !== null}
                                                (EP {pontos(indicio.residuofuncao.erropadrao)})
                                            {/if}
                                            — abaixo do previsto mesmo tirando a dificuldade da
                                            prova e o θ da tentativa.
                                        </p>
                                    {/if}
                                    {#if indicio.residual}
                                        <p class="sys-cartao-texto">
                                            Ajustado por item e habilidade: resíduo
                                            {delta(indicio.residual.delta)} com o marcador
                                            {#if indicio.residual.valido}
                                                (EP {pontos(indicio.residual.erropadrao)}, banda
                                                {pontos(indicio.residual.banda)};
                                                {indicio.residual.significativo
                                                    ? 'fora do ruído'
                                                    : 'dentro do ruído amostral'})
                                            {:else}
                                                — amostra insuficiente para a leitura ajustada
                                            {/if}.
                                        </p>
                                    {/if}
                                    {#if aoInvestigar && userid > 0}
                                        <div class="gs-cognitivo-indicio-acoes">
                                            <button type="button"
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                onclick={() => aoInvestigar?.(indicio.funcaoid, userid)}>
                                                Investigar evidências
                                            </button>
                                        </div>
                                    {/if}
                                </div>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </Cartao>

            <p class="sys-muted gs-grafico-nota">
                Painel de leitura: não é diagnóstico nem avaliação fechada da função. O erro em um
                item mobiliza mais de uma função e uma tentativa isolada não descreve
                desenvolvimento. O parecer do acompanhamento continua no Relatório de
                neuroaprendizagem.
            </p>
        {/if}
    </div>
</section>

<style>
    .gs-cognitivo-resumo {
        margin: 0;
    }

    .gs-cognitivo-indicios {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(18rem, 1fr));
        gap: 1rem;
    }

    .gs-cognitivo-indicio {
        display: grid;
        gap: 0.35rem;
        align-content: start;
    }

    .gs-cognitivo-indicio-acoes {
        display: flex;
        justify-content: flex-end;
    }

    .gs-cognitivo-nota {
        display: block;
        font-size: 0.85em;
    }
</style>
