<script lang="ts">
    /**
     * Relatório da gestão acadêmica (somente leitura).
     *
     * A tela segue a experiência completa do divisaodeensino, adaptada ao modelo
     * de enquetes do gestaoacademica: filtro por situação, estatísticas, gráfico
     * por tipo de questão, respostas de texto, pareceres, exportação CSV,
     * impressão/PDF e trilha de auditoria. Arquivar e excluir continuam nas seções
     * próprias (Arquivo e Gestão de serviços).
     */
    import { tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { baixarCsv } from '../lib/csv';
    import { aprisionarFoco } from '../lib/foco';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import MapaFluxo from '../lib/MapaFluxo.svelte';
    import { passosDoFluxo } from '../lib/fluxo';
    import ToastStack from '../gestaoservicos/ToastStack.svelte';
    import DialogoConfirmacao from '../gestaoservicos/DialogoConfirmacao.svelte';

    let { config }: { config: ConfigApp } = $props();

    type Secao = 'relatorios' | 'respostas';
    type Filtro = 'todas' | 'ativas' | 'arquivadas';

    interface ItemResposta {
        ordem: number;
        tipo: string;
        enunciado: string;
        resposta: string;
    }

    interface Resposta {
        id: number;
        enquete: { id: number; name: string; code: string };
        tipo: string;
        modelo: string;
        anonima: boolean;
        usuario: string;
        timecreated: number;
        itens: ItemResposta[];
    }

    interface Parecer {
        usuario: string;
        parecer: string;
        timemodified: number;
    }

    interface ResumoEnquete {
        id: number;
        name: string;
        code: string;
        anonima: boolean;
        tipo: string;
        modelo: string;
        datainicio: number;
        datafim: number;
        arquivada: boolean;
        enviados: number;
        respondidos: number;
        pendentes: number;
        taxa: number;
        pareceres?: Parecer[];
        podeparecer: boolean;
    }

    interface Distribuicao {
        rotulo: string;
        total: number;
    }

    interface TextoResposta {
        resposta: string;
        respondente: string;
        timecreated: number;
    }

    interface PerguntaResultado {
        ordem: number;
        tipo: string;
        enunciado: string;
        alternativas: string[];
        total: number;
        distribuicao: Distribuicao[];
        textos: TextoResposta[];
        media: number | null;
    }

    interface Relatorio {
        enquete: {
            id: number;
            name: string;
            code: string;
            anonima: boolean;
            tipo: string;
            modelo: string;
            datainicio: number;
            datafim: number;
            arquivada: boolean;
        };
        estatisticas: { enviados: number; respondidos: number; pendentes: number; taxa: number };
        perguntas: PerguntaResultado[];
        pareceres: Parecer[];
    }

    /** Etapa do fluxo do informe, no mesmo formato usado pelo Mapa do fluxo. */
    interface EtapaInforme {
        id: number;
        ordem: number;
        tipo: 'analise' | 'arquivamento';
        userid: number;
        usuario: string;
        situacao: 'pendente' | 'concluida';
        timeconcluida: number;
    }

    /** Linha do relatório de informes: sem respostas, com a etapa atual do fluxo. */
    interface ResumoInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        timecreated: number;
        arquivada: boolean;
        etapaatual: EtapaInforme | null;
        etapastotal: number;
        etapasconcluidas: number;
        pareceres?: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    }

    /** Resultado consolidado de um informe no drawer da direita. */
    interface RelatorioInforme {
        id: number;
        name: string;
        code: string;
        description: string;
        tipo: string;
        arquivado: boolean;
        timecreated: number;
        criadopor?: string;
        etapas: EtapaInforme[];
        etapaatual: EtapaInforme | null;
        pareceres: Parecer[];
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    }

    interface RegistroAuditoria {
        id: number;
        action: string;
        description: string;
        timecreated: number;
        hash: string;
        hashanterior: string;
        usuario: string;
    }

    const TIPOS: Record<string, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Numérica',
        escala10: 'Escala de 1 a 10',
        likert5: 'Likert de 5 pontos',
    };

    let textoVazio = $derived(String(config.textoVazio ?? ''));

    let secaoAtiva = $state<Secao>('relatorios');
    let aberto = $state(false);
    let erro = $state('');

    /** Refresco automático enquanto o relatório estiver aberto e a aba visível. */
    const INTERVALO_ATUALIZACAO = 10000;
    let atualizandoAutomatico = false;

    let respostas = $state<Resposta[]>([]);
    let resumo = $state<ResumoEnquete[]>([]);
    let informes = $state<ResumoInforme[]>([]);
    let filtro = $state<Filtro>('todas');
    /** Atalho que abriu o drawer: enquetes e informes têm relatórios separados. */
    let modo = $state<'enquete' | 'informe'>('enquete');

    let enqueteAbertaId = $state<number | null>(null);
    let relatorio = $state<Relatorio | null>(null);
    let carregandoRelatorio = $state(false);
    let erroRelatorio = $state('');
    // Detalhe do informe: mesma coluna da direita, com os dados do informe_detalhar.
    let informeAbertoId = $state<number | null>(null);
    let relatorioInforme = $state<RelatorioInforme | null>(null);
    let carregandoInforme = $state(false);
    let erroInforme = $state('');
    let auditoria = $state<RegistroAuditoria[]>([]);
    let carregandoAuditoria = $state(false);

    let textoParecer = $state('');
    let salvandoParecer = $state(false);
    let erroParecer = $state('');

    let detalheId = $state<number | null>(null);
    let painel = $state<HTMLElement>();
    let painelDetalhe = $state<HTMLElement>();
    let gatilho = $state<HTMLElement>();
    let detalheGatilho = $state<HTMLElement>();
    let toasts = $state<ReturnType<typeof ToastStack>>();
    /** Gravar o parecer pede confirmação antes da chamada à API (AGENTS.md §9). */
    let confirmandoParecer = $state(false);

    let filtradasEnquetes = $derived(
        resumo.filter((item) =>
            filtro === 'todas' ? true : filtro === 'arquivadas' ? item.arquivada : !item.arquivada,
        ),
    );
    let filtradasInformes = $derived(
        informes.filter((item) =>
            filtro === 'todas' ? true : filtro === 'arquivadas' ? item.arquivada : !item.arquivada,
        ),
    );
    let textoVazioInformes = $derived(
        filtro === 'arquivadas'
            ? 'Nenhum informe arquivado.'
            : filtro === 'ativas'
              ? 'Nenhum informe em andamento.'
              : 'Nenhum informe cadastrado.',
    );
    let enqueteSelecionada = $derived(resumo.find((item) => item.id === enqueteAbertaId) ?? null);
    let detalhe = $derived(respostas.find((item) => item.id === detalheId) ?? null);
    let passosInforme = $derived(relatorioInforme
        ? passosDoFluxo({
            timecreated: relatorioInforme.timecreated,
            criadopor: relatorioInforme.criadopor,
            etapas: relatorioInforme.etapas,
            etapaatual: relatorioInforme.etapaatual,
        })
        : []);

    /** Data e hora no padrão brasileiro. */
    function data(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' }) : '—';
    }

    /** Data sem hora, para o período da enquete. */
    function dataCurta(ts: number): string {
        return ts ? new Date(ts * 1000).toLocaleDateString('pt-BR') : '—';
    }

    /** Rótulo legível do tipo de pergunta. */
    function rotuloTipo(tipo: string): string {
        return TIPOS[tipo] ?? tipo;
    }

    /** Largura da barra em relação à maior contagem do gráfico. */
    function largura(total: number, maximo: number): string {
        return `${maximo > 0 ? Math.round((total / maximo) * 100) : 0}%`;
    }

    /** Maior contagem da distribuição, para escalar as barras. */
    function maximo(pergunta: PerguntaResultado): number {
        return pergunta.distribuicao.reduce((maior, item) => Math.max(maior, item.total), 0);
    }

    /** Percentual de uma alternativa dentro das respostas da pergunta. */
    function percentual(total: number, respostasPergunta: number): string {
        return respostasPergunta ? `${Math.round((total / respostasPergunta) * 100)}%` : '0%';
    }

    /**
     * Carrega o resumo e a lista de respostas.
     *
     * @param silencioso atualização automática: não mostra erro nem recria arrays iguais
     */
    async function carregar(silencioso = false): Promise<void> {
        if (!silencioso) {
            erro = '';
        }
        try {
            const resposta = await operationApi<{
                respostas: Resposta[];
                enquetes: ResumoEnquete[];
                informes: ResumoInforme[];
            }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_listar',
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erro = resposta.error;
                }
                return;
            }
            const novasRespostas = resposta.respostas ?? [];
            const novoResumo = resposta.enquetes ?? [];
            const novosInformes = resposta.informes ?? [];
            // Só troca o estado quando algo mudou: evita re-render e perda de foco a cada ciclo.
            if (JSON.stringify(novasRespostas) !== JSON.stringify(respostas)) {
                respostas = novasRespostas;
            }
            if (JSON.stringify(novoResumo) !== JSON.stringify(resumo)) {
                resumo = novoResumo;
            }
            if (JSON.stringify(novosInformes) !== JSON.stringify(informes)) {
                informes = novosInformes;
            }
            if (enqueteAbertaId !== null && !novoResumo.some((item) => item.id === enqueteAbertaId)) {
                void fecharDetalhe();
                return;
            }
            if (informeAbertoId !== null && !novosInformes.some((item) => item.id === informeAbertoId)) {
                void fecharDetalhe();
                return;
            }
            if (detalheId !== null && !novasRespostas.some((item) => item.id === detalheId)) {
                void fecharDetalhe();
            }
        } catch {
            if (!silencioso) {
                erro = 'Não foi possível carregar o relatório.';
            }
        }
    }

    /**
     * Atualiza sem interação: novas respostas e pareceres chegam pelo servidor.
     * Roda só com o relatório aberto, a aba visível e nenhuma gravação em curso.
     */
    async function atualizarAutomaticamente(): Promise<void> {
        const ativo = aberto || enqueteAbertaId !== null || informeAbertoId !== null;
        if (!ativo || document.visibilityState !== 'visible') {
            return;
        }
        if (atualizandoAutomatico || salvandoParecer || confirmandoParecer) {
            return;
        }
        atualizandoAutomatico = true;
        try {
            await carregar(true);
            const enqueteid = enqueteAbertaId;
            if (enqueteid !== null) {
                await Promise.all([carregarResultado(enqueteid, true), carregarAuditoria(enqueteid, true)]);
            }
            const informeid = informeAbertoId;
            if (informeid !== null) {
                await Promise.all([
                    carregarInforme(informeid, true),
                    carregarAuditoria(informeid, true, 'informe'),
                ]);
            }
        } finally {
            atualizandoAutomatico = false;
        }
    }

    // Refresco reativo: enquanto o relatório ou um resultado estiver aberto, o
    // servidor é consultado periodicamente e ao voltar para a aba. O timer morre
    // com o componente/fechamento, para não consultar a API em segundo plano.
    $effect(() => {
        const ativo = aberto || enqueteAbertaId !== null || informeAbertoId !== null;
        if (!ativo) {
            return;
        }
        const temporizador = window.setInterval(() => void atualizarAutomaticamente(), INTERVALO_ATUALIZACAO);
        const aoVoltar = (): void => {
            if (document.visibilityState === 'visible') {
                void atualizarAutomaticamente();
            }
        };
        document.addEventListener('visibilitychange', aoVoltar);
        window.addEventListener('focus', aoVoltar);
        return () => {
            window.clearInterval(temporizador);
            document.removeEventListener('visibilitychange', aoVoltar);
            window.removeEventListener('focus', aoVoltar);
        };
    });

    /** Abre o drawer esquerdo no relatório escolhido e move o foco para o painel. */
    async function abrir(evento: MouseEvent, modoEscolhido: 'enquete' | 'informe'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        // Sempre reabre na primeira seção, como no drawer do Arquivo.
        modo = modoEscolhido;
        secaoAtiva = 'relatorios';
        aberto = true;
        void carregar();
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita é independente (§12). */
    async function fechar(): Promise<void> {
        aberto = false;
        secaoAtiva = 'relatorios';
        await tick();
        gatilho?.focus();
    }

    /**
     * Fecha só o detalhe (resposta ou resultados) e devolve o foco ao gatilho.
     * Se a lista já fechou, o botão de origem não existe mais: volta ao atalho.
     */
    async function fecharDetalhe(): Promise<void> {
        const alvo = detalheGatilho;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = null;
        limparResultados();
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
        detalheGatilho = undefined;
    }

    /**
     * Esc em camadas (§12/§17): o <dialog> de confirmação tem o próprio Esc;
     * depois fecha o detalhe e, por último, o drawer esquerdo. Com o drawer
     * aberto, o Tab fica preso nos controles do painel e do detalhe.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        if (document.querySelector('dialog[open]')) {
            return;
        }
        if (aberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        if (detalheId !== null || enqueteAbertaId !== null || informeAbertoId !== null) {
            evento.preventDefault();
            void fecharDetalhe();
            return;
        }
        if (aberto) {
            evento.preventDefault();
            void fechar();
        }
    }

    /**
     * Carrega o resultado consolidado de uma enquete.
     *
     * @param enqueteid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarResultado(enqueteid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoRelatorio = true;
            erroRelatorio = '';
        }
        try {
            const resposta = await operationApi<{ relatorio: Relatorio }>(
                config.apiUrl,
                config.sesskey,
                'relatorio_detalhar',
                { enqueteid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroRelatorio = resposta.error;
                }
                return;
            }
            if (enqueteAbertaId === enqueteid && JSON.stringify(resposta.relatorio) !== JSON.stringify(relatorio)) {
                relatorio = resposta.relatorio;
            }
        } catch {
            if (!silencioso) {
                erroRelatorio = 'Não foi possível carregar os resultados.';
            }
        } finally {
            if (!silencioso) {
                carregandoRelatorio = false;
            }
        }
    }

    /**
     * Carrega a trilha de auditoria do registro selecionado (enquete ou informe).
     *
     * @param itemid id da enquete ou do informe
     * @param silencioso atualização automática: sem estado de carregamento
     * @param entidade entidade gravada na auditoria
     */
    async function carregarAuditoria(itemid: number, silencioso = false, entidade = 'enquete'): Promise<void> {
        if (!silencioso) {
            carregandoAuditoria = true;
            auditoria = [];
        }
        try {
            const resposta = await operationApi<{ registros: RegistroAuditoria[] }>(
                config.apiUrl,
                config.sesskey,
                'auditoria_listar',
                { entidade, itemid },
            );
            const ativo = entidade === 'informe' ? informeAbertoId === itemid : enqueteAbertaId === itemid;
            if (resposta.ok && ativo) {
                const novos = resposta.registros ?? [];
                if (JSON.stringify(novos) !== JSON.stringify(auditoria)) {
                    auditoria = novos;
                }
            }
        } finally {
            if (!silencioso) {
                carregandoAuditoria = false;
            }
        }
    }

    /** Limpa o conteúdo do detalhe de resultados. */
    function limparResultados(): void {
        relatorio = null;
        erroRelatorio = '';
        relatorioInforme = null;
        erroInforme = '';
        erroParecer = '';
        textoParecer = '';
        auditoria = [];
        confirmandoParecer = false;
    }

    /**
     * Abre os resultados da enquete no drawer da direita, por cima da lista —
     * o mesmo caminho do detalhe do Arquivo (AGENTS.md §12).
     */
    async function abrirResultados(enqueteid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = enqueteid;
        limparResultados();
        await Promise.all([carregarResultado(enqueteid), carregarAuditoria(enqueteid)]);
        await tick();
        painelDetalhe?.focus();
    }

    /**
     * Carrega o resultado consolidado de um informe (somente leitura).
     *
     * @param informeid
     * @param silencioso atualização automática: sem estado de carregamento nem erro
     */
    async function carregarInforme(informeid: number, silencioso = false): Promise<void> {
        if (!silencioso) {
            carregandoInforme = true;
            erroInforme = '';
        }
        try {
            const resposta = await operationApi<{ informe: RelatorioInforme }>(
                config.apiUrl,
                config.sesskey,
                'informe_detalhar',
                { id: informeid },
            );
            if (!resposta.ok) {
                if (!silencioso) {
                    erroInforme = resposta.error;
                }
                return;
            }
            if (informeAbertoId === informeid && JSON.stringify(resposta.informe) !== JSON.stringify(relatorioInforme)) {
                relatorioInforme = resposta.informe;
            }
        } catch {
            if (!silencioso) {
                erroInforme = 'Não foi possível carregar o informe.';
            }
        } finally {
            if (!silencioso) {
                carregandoInforme = false;
            }
        }
    }

    /** Abre o relatório do informe no drawer da direita, por cima da lista. */
    async function abrirInforme(informeid: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        detalheId = null;
        enqueteAbertaId = null;
        informeAbertoId = informeid;
        limparResultados();
        await Promise.all([carregarInforme(informeid), carregarAuditoria(informeid, false, 'informe')]);
        await tick();
        painelDetalhe?.focus();
    }

    /** Exporta o resultado do informe aberto em CSV. */
    function exportarInformeCsv(): void {
        if (!relatorioInforme) {
            return;
        }
        const linhas: string[][] = [
            ['Informe', relatorioInforme.name],
            ['Código', relatorioInforme.code],
            ['Tipo', relatorioInforme.tipo],
            ['Descrição', relatorioInforme.description],
            ['Recebido em', data(relatorioInforme.timecreated)],
            ['Criado por', relatorioInforme.criadopor || '—'],
            ['Situação', relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'],
        ];
        if (relatorioInforme.arquivo) {
            linhas.push(['Anexo', relatorioInforme.arquivo.nome]);
        }
        linhas.push([]);

        if (relatorioInforme.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorioInforme.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Etapa', 'Tipo', 'Responsável', 'Situação']);
        for (const etapa of relatorioInforme.etapas) {
            linhas.push([
                String(etapa.ordem),
                etapa.tipo === 'analise' ? 'Análise' : 'Arquivamento',
                etapa.usuario,
                etapa.situacao === 'concluida' ? `Concluída em ${data(etapa.timeconcluida)}` : 'Pendente',
            ]);
        }

        baixarCsv(`relatorio-${relatorioInforme.code.toLowerCase()}.csv`, linhas);
    }

    /** Abre o detalhe de uma resposta no mesmo drawer da direita. */
    async function abrirDetalhe(id: number, evento: MouseEvent): Promise<void> {
        detalheGatilho = evento.currentTarget as HTMLElement;
        enqueteAbertaId = null;
        limparResultados();
        detalheId = id;
        await tick();
        painelDetalhe?.focus();
    }

    /** Pede confirmação antes de gravar o parecer (AGENTS.md §8/§9). */
    function pedirParecer(evento: SubmitEvent): void {
        evento.preventDefault();
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        confirmandoParecer = true;
    }

    /** Salva o parecer do analista sobre a enquete aberta. */
    async function salvarParecer(): Promise<void> {
        confirmandoParecer = false;
        if (enqueteAbertaId === null || !textoParecer.trim()) {
            return;
        }
        // Guarda o id: carregar() pode fechar os resultados se a enquete sair da lista.
        const enqueteid = enqueteAbertaId;
        salvandoParecer = true;
        erroParecer = '';
        try {
            const resposta = await operationApi(config.apiUrl, config.sesskey, 'parecer_salvar', {
                enqueteid,
                parecer: textoParecer.trim(),
            });
            if (!resposta.ok) {
                erroParecer = resposta.error;
                return;
            }
            textoParecer = '';
            await carregar();
            await carregarResultado(enqueteid);
            await carregarAuditoria(enqueteid);
            toasts?.mostrar('success', 'Parecer registrado.');
        } catch {
            erroParecer = 'Não foi possível salvar o parecer.';
        } finally {
            salvandoParecer = false;
        }
    }

    /** Exporta o resultado da enquete aberta em CSV. */
    function exportarCsv(): void {
        if (!relatorio) {
            return;
        }
        const linhas: string[][] = [
            ['Enquete', relatorio.enquete.name],
            ['Código', relatorio.enquete.code],
            ['Tipo', relatorio.enquete.tipo],
            ['Modelo', relatorio.enquete.modelo],
            ['Anônima', relatorio.enquete.anonima ? 'Sim' : 'Não'],
            ['Período', `${dataCurta(relatorio.enquete.datainicio)} a ${dataCurta(relatorio.enquete.datafim)}`],
            ['Encaminhados', String(relatorio.estatisticas.enviados)],
            ['Respondidos', String(relatorio.estatisticas.respondidos)],
            ['Pendentes', String(relatorio.estatisticas.pendentes)],
            ['Taxa de resposta', `${relatorio.estatisticas.taxa}%`],
            [],
        ];

        if (relatorio.pareceres.length) {
            linhas.push(['Pareceres']);
            for (const parecer of relatorio.pareceres) {
                linhas.push([parecer.usuario, data(parecer.timemodified), parecer.parecer]);
            }
            linhas.push([]);
        }

        linhas.push(['Pergunta', 'Tipo', 'Resposta', 'Respondente ou total']);
        for (const pergunta of relatorio.perguntas) {
            const titulo = `${pergunta.ordem}. ${pergunta.enunciado}`;
            if (pergunta.tipo === 'curta' || pergunta.tipo === 'longa') {
                if (!pergunta.textos.length) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Sem respostas', '0']);
                }
                for (const texto of pergunta.textos) {
                    linhas.push([titulo, rotuloTipo(pergunta.tipo), texto.resposta, texto.respondente]);
                }
                continue;
            }
            for (const item of pergunta.distribuicao) {
                linhas.push([titulo, rotuloTipo(pergunta.tipo), item.rotulo, String(item.total)]);
            }
            if (pergunta.media !== null) {
                linhas.push([titulo, rotuloTipo(pergunta.tipo), 'Média', String(pergunta.media)]);
            }
        }

        baixarCsv(`relatorio-${relatorio.enquete.code.toLowerCase()}.csv`, linhas);
    }

    /** Abre a caixa de impressão do navegador (Imprimir/PDF). */
    function imprimir(): void {
        window.print();
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<section class="gs-app">
    <div class="sys-card-atalho gs-atalhos">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'enquete')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>Relatório de enquetes</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" aria-haspopup="dialog"
            onclick={(evento) => abrir(evento, 'informe')}>
            <IconeInforme />
            <span>Relatório de informe</span>
        </button>
    </div>
</section>

{#if aberto}
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-relatorio-titulo" tabindex="-1"
        bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-relatorio-titulo">
                    {modo === 'informe' ? 'Relatório de informe' : 'Relatório de enquete'}
                </h2>
                <p class="sys-muted">
                    {modo === 'informe'
                        ? 'Informes existentes, fluxo e pareceres registrados.'
                        : 'Respostas consolidadas, gráficos e pareceres das enquetes.'}
                </p>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>

        <div class="sys-drawer-corpo gs-drawer-corpo">
            {#if modo === 'enquete'}
            <nav class="gs-menu" aria-label="Seções do relatório">
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'relatorios'} aria-label="Relatório"
                    data-dica="Relatório" aria-current={secaoAtiva === 'relatorios' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'relatorios')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M3 3v16a2 2 0 0 0 2 2h16" />
                        <path d="M18 17V9" />
                        <path d="M13 17V5" />
                        <path d="M8 17v-3" />
                    </svg>
                </button>
                <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                    class:gs-menu-ativo={secaoAtiva === 'respostas'} aria-label="Respostas"
                    data-dica="Respostas" aria-current={secaoAtiva === 'respostas' ? 'page' : undefined}
                    onclick={() => (secaoAtiva = 'respostas')}>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M3 5h.01" /><path d="M3 12h.01" /><path d="M3 19h.01" />
                        <path d="M8 5h13" /><path d="M8 12h13" /><path d="M8 19h13" />
                    </svg>
                </button>
            </nav>
            {/if}

            <div class="gs-conteudo gs-relatorio">
                {#if secaoAtiva === 'relatorios'}
                    <div class="gs-barra">
                        <label class="gs-filtro">
                            <span>Situação</span>
                            <select class="sys-select sys-select-sm" bind:value={filtro}>
                                <option value="todas">Todas</option>
                                <option value="ativas">Ativas</option>
                                <option value="arquivadas">Arquivadas</option>
                            </select>
                        </label>
                    </div>

                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if modo === 'enquete'}
                        {#if !filtradasEnquetes.length}
                            <p class="sys-vazio">{textoVazio}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Enquete</th>
                                            <th scope="col">Período</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Enviados</th>
                                            <th scope="col" class="gs-numero">Respondidos</th>
                                            <th scope="col" class="gs-numero">Pendentes</th>
                                            <th scope="col" class="gs-numero">Taxa</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasEnquetes as enquete (enquete.id)}
                                            <tr class:gs-linha-ativa={enqueteAbertaId === enquete.id}>
                                                <td>
                                                    <strong>{enquete.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{enquete.code}</span>
                                                        <span>{enquete.tipo}</span>
                                                        <span>{enquete.modelo}</span>
                                                        {#if enquete.anonima}<span>Anônima</span>{/if}
                                                    </div>
                                                </td>
                                                <td>
                                                    {#if enquete.datainicio || enquete.datafim}
                                                        {dataCurta(enquete.datainicio)} a {dataCurta(enquete.datafim)}
                                                    {:else}
                                                        <span class="sys-muted">Sem janela</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={enquete.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {enquete.arquivada ? 'Arquivada' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{enquete.enviados}</td>
                                                <td class="gs-numero">{enquete.respondidos}</td>
                                                <td class="gs-numero">{enquete.pendentes}</td>
                                                <td class="gs-numero">{enquete.taxa}%</td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirResultados(enquete.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {enquete.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {:else}
                        {#if !filtradasInformes.length}
                            <p class="sys-vazio">{textoVazioInformes}</p>
                        {:else}
                            <div class="gs-relatorio-tabela">
                                <table class="sys-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Informe</th>
                                            <th scope="col">Recebido em</th>
                                            <th scope="col">Etapa atual</th>
                                            <th scope="col">Situação</th>
                                            <th scope="col" class="gs-numero">Pareceres</th>
                                            <th scope="col"><span class="gs-oculto">Ações</span></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {#each filtradasInformes as informe (informe.id)}
                                            <tr class:gs-linha-ativa={informeAbertoId === informe.id}>
                                                <td>
                                                    <strong>{informe.name}</strong>
                                                    <div class="gs-relatorio-meta">
                                                        <span>{informe.code}</span>
                                                        <span>{informe.tipo}</span>
                                                    </div>
                                                    {#if informe.description}
                                                        <p class="gs-relatorio-meta">{informe.description}</p>
                                                    {/if}
                                                </td>
                                                <td>{data(informe.timecreated)}</td>
                                                <td>
                                                    {#if informe.etapaatual}
                                                        <span class="sys-badge sys-badge-info">
                                                            Etapa {informe.etapaatual.ordem} de {informe.etapastotal}
                                                        </span>
                                                        <div class="gs-relatorio-meta">
                                                            {informe.etapaatual.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                                            com {informe.etapaatual.usuario || `Usuário #${informe.etapaatual.userid}`}
                                                        </div>
                                                    {:else}
                                                        <span class="sys-badge sys-badge-success">Fluxo concluído</span>
                                                    {/if}
                                                </td>
                                                <td>
                                                    <span class={informe.arquivada
                                                        ? 'sys-badge sys-badge-success'
                                                        : 'sys-badge sys-badge-info'}>
                                                        {informe.arquivada ? 'Arquivado' : 'Em andamento'}
                                                    </span>
                                                </td>
                                                <td class="gs-numero">{(informe.pareceres ?? []).length}</td>
                                                <td>
                                                    <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                        aria-haspopup="dialog"
                                                        onclick={(evento) => abrirInforme(informe.id, evento)}>
                                                        Detalhes<span class="gs-oculto"> {informe.name}</span>
                                                    </button>
                                                </td>
                                            </tr>
                                        {/each}
                                    </tbody>
                                </table>
                            </div>
                        {/if}
                    {/if}
                {:else}
                    {#if erro}
                        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
                    {/if}

                    {#if !respostas.length}
                        <p class="sys-vazio">{textoVazio}</p>
                    {:else}
                        <div class="gs-relatorio-tabela">
                            <table class="sys-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Enquete</th>
                                        <th scope="col">Respondente</th>
                                        <th scope="col">Data</th>
                                        <th scope="col" class="gs-numero">Perguntas</th>
                                        <th scope="col"><span class="gs-oculto">Ações</span></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each respostas as resposta (resposta.id)}
                                        <tr>
                                            <td>
                                                <strong>{resposta.enquete.name}</strong>
                                                <div class="gs-relatorio-meta">
                                                    <span>{resposta.enquete.code}</span>
                                                    <span>{resposta.tipo}</span>
                                                    <span>{resposta.modelo}</span>
                                                </div>
                                            </td>
                                            <td>
                                                {#if resposta.anonima}
                                                    <span class="sys-muted">Anônima</span>
                                                {:else}
                                                    {resposta.usuario}
                                                {/if}
                                            </td>
                                            <td>{data(resposta.timecreated)}</td>
                                            <td class="gs-numero">{resposta.itens.length}</td>
                                            <td>
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                    onclick={(evento) => abrirDetalhe(resposta.id, evento)}>
                                                    Detalhes
                                                </button>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                {/if}
            </div>
        </div>
    </div>
{/if}

{#if detalhe || enqueteAbertaId !== null || informeAbertoId !== null}
        <div class="sys-drawer-direita" role="dialog"
            aria-labelledby={detalhe ? 'gs-relatorio-resposta-titulo' : 'gs-relatorio-detalhe-titulo'}
            tabindex="-1" bind:this={painelDetalhe}>
            <div class="sys-drawer-cabecalho">
                <div class="sys-faixa-escura">
                    {#if detalhe}
                        <h2 id="gs-relatorio-resposta-titulo">{detalhe.enquete.name}</h2>
                        <p class="sys-muted">
                            {detalhe.anonima ? 'Anônima' : detalhe.usuario} · {data(detalhe.timecreated)}
                        </p>
                    {:else if informeAbertoId !== null}
                        <h2 id="gs-relatorio-detalhe-titulo">{relatorioInforme?.name ?? 'Relatório do informe'}</h2>
                        <p class="sys-muted">
                            {#if relatorioInforme}
                                {relatorioInforme.code} · {relatorioInforme.tipo}
                                {#if relatorioInforme.arquivado}· Arquivado{/if}
                            {:else}
                                Detalhes do informe.
                            {/if}
                        </p>
                    {:else}
                        <h2 id="gs-relatorio-detalhe-titulo">{relatorio?.enquete.name ?? enqueteSelecionada?.name ?? 'Resultados'}</h2>
                        <p class="sys-muted">
                            {#if relatorio}
                                {relatorio.enquete.code} · {relatorio.enquete.tipo} · {relatorio.enquete.modelo}
                                {#if relatorio.enquete.anonima}· Anônima{/if}
                                {#if relatorio.enquete.arquivada}· Arquivada{/if}
                            {:else}
                                Resultados consolidados da enquete.
                            {/if}
                        </p>
                    {/if}
                </div>
                <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fecharDetalhe}>
                    Fechar
                </button>
            </div>

            <div class="sys-drawer-corpo gs-relatorio">
                {#if detalhe}
                    <ol class="gs-detalhe-itens">
                        {#each detalhe.itens as item (item.ordem)}
                            <li>
                                <p class="gs-detalhe-pergunta">{item.ordem}. {item.enunciado}</p>
                                <p class="gs-detalhe-resposta">{item.resposta || '—'}</p>
                            </li>
                        {/each}
                    </ol>
                {:else if informeAbertoId !== null}
                    <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                        {#if carregandoInforme}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando informe…</p>
                        {:else if erroInforme}
                            <div class="sys-alert sys-alert-error" role="alert">{erroInforme}</div>
                        {:else if relatorioInforme}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarInformeCsv}>
                                    Exportar CSV
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                    Imprimir/PDF
                                </button>
                            </div>

                            <dl class="gs-informe-dados">
                                <div>
                                    <dt>Código</dt>
                                    <dd>{relatorioInforme.code}</dd>
                                </div>
                                <div>
                                    <dt>Tipo</dt>
                                    <dd>{relatorioInforme.tipo || '—'}</dd>
                                </div>
                                <div>
                                    <dt>Recebido em</dt>
                                    <dd>{data(relatorioInforme.timecreated)}</dd>
                                </div>
                                <div>
                                    <dt>Situação</dt>
                                    <dd>{relatorioInforme.arquivado ? 'Arquivado' : 'Em andamento'}</dd>
                                </div>
                            </dl>

                            <section class="gs-bloco">
                                <h4>Descrição</h4>
                                <p class="gs-informe-descricao">{relatorioInforme.description || '—'}</p>
                                {#if relatorioInforme.arquivo}
                                    <p>
                                        <a class="sys-btn sys-btn-outline sys-btn-sm" href={relatorioInforme.arquivo.url}>
                                            Abrir anexo ({relatorioInforme.arquivo.nome})
                                        </a>
                                    </p>
                                {:else}
                                    <p class="sys-muted">Informe sem anexo.</p>
                                {/if}
                            </section>

                            <MapaFluxo id="gs-relatorio-informe-mapa" passos={passosInforme}
                                rotuloAria="Etapas do fluxo do informe"
                                descricao="Da criação às etapas de análise e arquivamento, com o responsável de cada uma."
                                vazio="O informe ainda não foi encaminhado." />

                            <section class="gs-bloco">
                                <h4>Pareceres</h4>
                                {#if relatorioInforme.pareceres.length}
                                    {#each relatorioInforme.pareceres as parecer, indice (indice)}
                                        <article class="gs-parecer">
                                            <p class="gs-parecer-texto">{parecer.parecer}</p>
                                            <p class="gs-relatorio-meta">
                                                <span>{parecer.usuario}</span>
                                                <span>{data(parecer.timemodified)}</span>
                                            </p>
                                        </article>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhum parecer registrado.</p>
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Trilha de auditoria</h4>
                                {#if carregandoAuditoria}
                                    <p class="sys-muted">Carregando histórico…</p>
                                {:else if !auditoria.length}
                                    <p class="sys-muted">Nenhum registro de auditoria para este informe.</p>
                                {:else}
                                    <ul class="gs-auditoria-lista">
                                        {#each auditoria as registro (registro.id)}
                                            <li>
                                                <span class="gs-auditoria-descricao">{registro.description}</span>
                                                <span class="gs-relatorio-meta">
                                                    <span>{registro.usuario}</span>
                                                    <span>{data(registro.timecreated)}</span>
                                                </span>
                                                <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted">
                                        Cada registro é encadeado ao anterior por SHA-256.
                                    </p>
                                {/if}
                            </section>
                        {/if}
                    </section>
                {:else}
                    <section class="gs-resultados gs-relatorio-impressao" aria-live="polite">
                        {#if carregandoRelatorio}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando resultados…</p>
                        {:else if erroRelatorio}
                            <div class="sys-alert sys-alert-error" role="alert">{erroRelatorio}</div>
                        {:else if relatorio}
                            <div class="gs-acoes gs-acoes-impressao">
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={exportarCsv}>
                                    Exportar CSV
                                </button>
                                <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={imprimir}>
                                    Imprimir/PDF
                                </button>
                            </div>

                            <dl class="gs-estatisticas">
                                <div>
                                    <dt>Encaminhados</dt>
                                    <dd>{relatorio.estatisticas.enviados}</dd>
                                </div>
                                <div>
                                    <dt>Respondidos</dt>
                                    <dd>{relatorio.estatisticas.respondidos}</dd>
                                </div>
                                <div>
                                    <dt>Pendentes</dt>
                                    <dd>{relatorio.estatisticas.pendentes}</dd>
                                </div>
                                <div>
                                    <dt>Taxa de resposta</dt>
                                    <dd>{relatorio.estatisticas.taxa}%</dd>
                                </div>
                            </dl>

                            <section class="gs-bloco">
                                <h4>Pareceres</h4>
                                {#if relatorio.pareceres.length}
                                    {#each relatorio.pareceres as parecer, indice (indice)}
                                        <article class="gs-parecer">
                                            <p class="gs-parecer-texto">{parecer.parecer}</p>
                                            <p class="gs-relatorio-meta">
                                                <span>{parecer.usuario}</span>
                                                <span>{data(parecer.timemodified)}</span>
                                            </p>
                                        </article>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhum parecer registrado.</p>
                                {/if}

                                {#if enqueteSelecionada?.podeparecer}
                                    <form class="gs-parecer-form" onsubmit={pedirParecer}>
                                        <label class="gs-campo" for="gs-parecer-texto">
                                            <span>Seu parecer</span>
                                            <textarea id="gs-parecer-texto" class="sys-textarea" rows="4"
                                                bind:value={textoParecer}
                                                placeholder="Registre a análise da enquete."></textarea>
                                        </label>
                                        {#if erroParecer}
                                            <div class="sys-alert sys-alert-error" role="alert">{erroParecer}</div>
                                        {/if}
                                        <button type="submit" class="sys-btn sys-btn-primary sys-btn-sm"
                                            disabled={salvandoParecer || !textoParecer.trim()}>
                                            {salvandoParecer ? 'Salvando…' : 'Salvar parecer'}
                                        </button>
                                    </form>
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Respostas por pergunta</h4>
                                {#if !relatorio.perguntas.length}
                                    <p class="sys-muted">Esta enquete ainda não tem respostas.</p>
                                {:else}
                                    {#each relatorio.perguntas as pergunta (pergunta.ordem)}
                                        <article class="gs-pergunta">
                                            <header>
                                                <h5>{pergunta.ordem}. {pergunta.enunciado}</h5>
                                                <span class="sys-badge sys-badge-ghost">
                                                    {rotuloTipo(pergunta.tipo)}
                                                </span>
                                            </header>
                                            <p class="sys-muted">
                                                {pergunta.total}
                                                {pergunta.total === 1 ? 'resposta' : 'respostas'}
                                                {#if pergunta.media !== null}· média {pergunta.media}{/if}
                                            </p>

                                            {#if pergunta.tipo === 'curta' || pergunta.tipo === 'longa'}
                                                {#if pergunta.textos.length}
                                                    <ul class="gs-textos">
                                                        {#each pergunta.textos as texto, indice (indice)}
                                                            <li>
                                                                <p>{texto.resposta}</p>
                                                                <p class="gs-relatorio-meta">
                                                                    {#if texto.respondente}
                                                                        <span>{texto.respondente}</span>
                                                                    {/if}
                                                                    <span>{data(texto.timecreated)}</span>
                                                                </p>
                                                            </li>
                                                        {/each}
                                                    </ul>
                                                {:else}
                                                    <p class="sys-muted">Sem respostas para esta pergunta.</p>
                                                {/if}
                                            {:else}
                                                <ul class="gs-barras">
                                                    {#each pergunta.distribuicao as item, indice (indice)}
                                                        <li>
                                                            <span class="gs-barra-rotulo">{item.rotulo}</span>
                                                            <span class="gs-barra-trilho" aria-hidden="true">
                                                                <span class="gs-barra-preenchida"
                                                                    style:width={largura(item.total, maximo(pergunta))}>
                                                                </span>
                                                            </span>
                                                            <span class="gs-barra-total">
                                                                {item.total}
                                                                <span class="sys-muted">
                                                                    ({percentual(item.total, pergunta.total)})
                                                                </span>
                                                            </span>
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {/if}
                                        </article>
                                    {/each}
                                {/if}
                            </section>

                            <section class="gs-bloco">
                                <h4>Trilha de auditoria</h4>
                                {#if carregandoAuditoria}
                                    <p class="sys-muted">Carregando histórico…</p>
                                {:else if !auditoria.length}
                                    <p class="sys-muted">Nenhum registro de auditoria para esta enquete.</p>
                                {:else}
                                    <ul class="gs-auditoria-lista">
                                        {#each auditoria as registro (registro.id)}
                                            <li>
                                                <span class="gs-auditoria-descricao">{registro.description}</span>
                                                <span class="gs-relatorio-meta">
                                                    <span>{registro.usuario}</span>
                                                    <span>{data(registro.timecreated)}</span>
                                                </span>
                                                <code title={registro.hash}>{registro.hash.slice(0, 12)}…</code>
                                            </li>
                                        {/each}
                                    </ul>
                                    <p class="sys-muted">
                                        Cada registro é encadeado ao anterior por SHA-256.
                                    </p>
                                {/if}
                            </section>
                        {/if}
                    </section>
                {/if}
            </div>
        </div>
    {/if}

<DialogoConfirmacao
    aberto={confirmandoParecer}
    titulo="Salvar parecer"
    mensagem={`Confirmar o parecer de "${relatorio?.enquete.name ?? ''}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvarParecer}
    aoCancelar={() => (confirmandoParecer = false)}
/>

<ToastStack bind:this={toasts} />

<style>
    .gs-relatorio {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-barra {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .gs-filtro {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }

    .gs-relatorio-tabela {
        overflow-x: auto;
    }

    .gs-relatorio-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem 0.6rem;
        margin: 0.15rem 0 0;
        color: var(--sys-muted);
        font-size: 0.78rem;
    }

    .gs-oculto {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0 0 0 0);
        white-space: nowrap;
        border: 0;
    }

    .gs-numero {
        text-align: right;
        white-space: nowrap;
    }

    .gs-linha-ativa {
        background: color-mix(in oklab, var(--sys-acento) 8%, transparent);
    }

    .gs-resultados {
        display: flex;
        flex-direction: column;
        gap: 1rem;
    }

    .gs-acoes-impressao {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.5rem;
    }

    .gs-estatisticas,
    .gs-informe-dados {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.6rem;
        margin: 0;
    }
    .gs-informe-dados > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }
    .gs-informe-dados dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }
    .gs-informe-dados dd {
        margin: 0.15rem 0 0;
        font-weight: 600;
        color: var(--sys-texto);
    }
    .gs-informe-descricao {
        margin: 0;
        white-space: pre-wrap;
    }

    .gs-estatisticas > div {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-estatisticas dt {
        color: var(--sys-muted);
        font-size: 0.75rem;
    }

    .gs-estatisticas dd {
        margin: 0.15rem 0 0;
        font-size: 1.35rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-bloco {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-bloco h4 {
        margin: 0;
        font-size: 0.95rem;
        font-weight: 650;
    }

    .gs-parecer {
        padding: 0.65rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
    }

    .gs-parecer-texto {
        margin: 0 0 0.35rem;
        white-space: pre-wrap;
    }

    .gs-parecer-form {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-campo {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        font-size: 0.8rem;
        color: var(--sys-muted);
    }

    .gs-pergunta {
        padding: 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
    }

    .gs-pergunta header {
        display: flex;
        justify-content: space-between;
        gap: 0.5rem;
        align-items: flex-start;
    }

    .gs-pergunta h5 {
        margin: 0;
        font-size: 0.9rem;
        font-weight: 650;
    }

    .gs-pergunta p {
        margin: 0;
    }

    .gs-barras {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
    }

    .gs-barras li {
        display: grid;
        grid-template-columns: minmax(6rem, 12rem) minmax(0, 1fr) auto;
        gap: 0.5rem;
        align-items: center;
        font-size: 0.82rem;
    }

    .gs-barra-rotulo {
        overflow-wrap: anywhere;
    }

    .gs-barra-trilho {
        display: block;
        height: 0.7rem;
        border-radius: 999px;
        background: color-mix(in oklab, var(--sys-dark) 10%, transparent);
        overflow: hidden;
    }

    .gs-barra-preenchida {
        display: block;
        height: 100%;
        min-width: 0.15rem;
        border-radius: 999px;
        background: var(--sys-acento);
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    .gs-barra-total {
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    .gs-textos {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.45rem;
    }

    .gs-textos li {
        padding: 0.5rem 0.6rem;
        border-radius: var(--sys-raio);
        background: color-mix(in oklab, var(--sys-dark) 4%, transparent);
        font-size: 0.85rem;
    }

    .gs-textos p {
        margin: 0;
        white-space: pre-wrap;
    }

    .gs-auditoria-lista {
        list-style: none;
        margin: 0;
        padding: 0;
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        font-size: 0.82rem;
    }

    .gs-auditoria-lista li {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto;
        gap: 0.25rem 0.5rem;
        padding-bottom: 0.35rem;
        border-bottom: 1px dashed var(--color-base-300);
    }

    .gs-auditoria-descricao {
        grid-column: 1;
    }

    .gs-auditoria-lista code {
        grid-column: 2;
        grid-row: 1 / span 2;
        align-self: center;
        font-size: 0.72rem;
        color: var(--sys-muted);
    }

    .gs-detalhe-itens {
        margin: 0;
        padding-left: 1.1rem;
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
    }

    .gs-detalhe-pergunta {
        margin: 0;
        font-weight: 600;
        font-size: 0.85rem;
    }

    .gs-detalhe-resposta {
        margin: 0.15rem 0 0;
        white-space: pre-wrap;
        color: var(--sys-muted);
        font-size: 0.85rem;
    }

    @media print {
        :global(body *) {
            visibility: hidden;
        }

        .gs-relatorio-impressao,
        .gs-relatorio-impressao * {
            visibility: visible;
        }

        .gs-relatorio-impressao {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            padding: 0;
            border-top: 0;
        }

        .gs-acoes-impressao,
        .gs-parecer-form {
            display: none !important;
        }

        .sys-drawer,
        .sys-drawer-direita,
        .sys-drawer-corpo,
        .gs-drawer-corpo {
            position: static;
            display: block;
            width: auto;
            max-height: none;
            overflow: visible;
            padding: 0;
            box-shadow: none;
        }
    }
</style>
