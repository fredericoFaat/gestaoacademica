<script lang="ts">
    import { BottomNav, BottomNavItem, Table, TableBodyRow } from 'flowbite-svelte';
    import { BookOpenOutline, FileLinesOutline } from 'flowbite-svelte-icons';
    import AcompanhamentoInformes from './AcompanhamentoInformes.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    /**
     * Histórico acadêmico discente (atalho do cartão de Relatório, §1), no drawer
     * do assistente — o mesmo das telas de neuroaprendizagem e de questionários.
     *
     * A tela mostra a **situação acadêmica**: curso acadêmico, unidade didática
     * e conteúdo de aprendizagem, alterada pela gestão (`manage`) e registrada
     * apenas na trilha de auditoria SHA-256 — não existe linha do tempo própria
     * (§10).
     *
     * O estudante é quem está em uma subturma: a lista sai da mesma base que a
     * entrega da enquete usa.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { dataCurta, SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Kpi from './paineis/Kpi.svelte';
    import CartaoPainel from './dashboard/CartaoPainel.svelte';
    import DiagnosticoDiscente from './DiagnosticoDiscente.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import PainelFrequenciaDiscente from './paineis/PainelFrequenciaDiscente.svelte';
    import type { FrequenciaUnidade, PresencaDiscente, RegraFrequencia } from './paineis/PainelFrequenciaDiscente.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';

    let {
        config,
        podeGerir,
        naPagina = false,
        aoFechar = () => {},
        mostrarDiagnostico = false,
    }: {
        config: ConfigApp;
        podeGerir: boolean;
        /**
         * Mostra o Diagnóstico discente no fim do
         * histórico. A leitura segue a chave do Perfil cognitivo (`rel_neuro`,
         * `diagnostico_*`/`questionarios_*`/`cognitivo_*`): quem vê só o
         * histórico não recebe o bloco, em vez de ver um erro de permissão.
         */
        mostrarDiagnostico?: boolean;
        /**
         * Na página do Relatório detalhado: sem drawer, fundo, Fechar nem foco
         * preso — a navegação da página continua disponível.
         */
        naPagina?: boolean;
        aoFechar?: () => void;
    } = $props();

    type Situacao = 'concluido' | 'nao_concluido' | 'em_andamento';
    type TipoRef = 'curso' | 'unidade' | 'ementa' | 'conteudo';

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface Conteudo {
        id: number;
        nome: string;
        codigo: string;
        descricao?: string;
        teoria?: boolean;
        pratica?: boolean;
        situacao: Situacao;
    }

    /**
     * Ementa da unidade: tem situação acadêmica própria e agrupa os conteúdos
     * curriculares que a citam. O conteúdo pode estar em mais de uma ementa.
     */
    interface Ementa {
        id: number;
        nome: string;
        codigo: string;
        descricao?: string;
        situacao: Situacao;
        conteudos: Conteudo[];
    }

    interface Unidade {
        id: number;
        nome: string;
        codigo: string;
        cargahoraria: number;
        descricao?: string;
        tipo?: string;
        modulo?: string;
        periodo?: string;
        campo?: string;
        prerequisitos?: number[];
        situacao: Situacao;
        nota: number | null;
        /** Lista plana (resumo e busca do `situacaoAtual`). */
        conteudos: Conteudo[];
        ementas: Ementa[];
    }

    interface VinculoPedagogico {
        id: number;
        nome: string;
        projeto: { id: number; nome: string; sigla: string; descricao: string; frequencia: number } | null;
        curriculo: { id: number; nome: string; descricao: string; datainicio: number; unidades: { id: number; nome: string; codigo: string; descricao?: string; tipo?: string; modulo?: string; periodo?: string; campo?: string; prerequisitos?: number[]; cargahoraria: number }[] } | null;
        avaliacoes_curriculares: { id: number; nome: string; descricao: string; sigla: string; unidadeids: number[]; unidades: string[]; ementaids: number[]; ementas: string[]; tipos: string[]; quizids: number[] }[];
        perfilid: number;
        especialidadeids: number[];
    }

    interface CursoAcademico {
        id: number;
        nome: string;
        codigo: string;
        /** Cursos do Moodle dos currículos do curso — ponte com listas e diários. */
        courseids?: number[];
        situacao: Situacao;
        vinculos: VinculoPedagogico[];
        unidades: Unidade[];
    }

    interface Avaliacao {
        id: number;
        unidadeid: number;
        unidade: string;
        ementaid: number;
        ementa: string;
        avaliacaoid: number;
        avaliacao: string;
        nota: number | null;
    }

    interface Evento {
        id: number;
        data: number;
        nome: string;
        starttime: string;
        endtime: string;
        /** Unidades didáticas do evento na lista (o diário não as traz). */
        unidadeids?: number[];
    }

    interface ListaPresenca {
        id: number;
        listaid: number;
        enqueteid: number;
        titulo: string;
        /** Curso do Moodle da lista (o filtro por curso acadêmico usa o id). */
        cursoid: number;
        curso: string;
        projeto: string;
        arquivada: boolean;
        data: number;
        presenca: string;
        motivo: string;
        motivosigla: string;
        observacoes: string;
        /** Observação do discente nesta lista (inclui as justificativas de retificação). */
        observacao: string;
        /** Presença retificada no Relatório por discente; `presenca` já é a efetiva. */
        retificada: boolean;
        presencaoriginal: string;
        /** Docente designado (ou "Docente ausente"). */
        docente: string;
        /** Unidade da reprogramação (vazio = sem reprogramação). */
        reprogramacao: string;
        acessoirregular: boolean;
        presencadeturma: boolean;
        eventos: Evento[];
    }

    /** Frequência do discente num curso acadêmico (regra única do plugin). */
    interface FrequenciaCurso {
        cursoid: number;
        curso: string;
        unidades: FrequenciaUnidade[];
        projetos: RegraFrequencia[];
        resumo: { listas: number; presencas: number; ausencias: number; percentual: number | null };
        listas: PresencaDiscente[];
    }

    interface Diario {
        id: number;
        diarioid: number;
        enqueteid: number;
        titulo: string;
        /** Curso do Moodle do diário (o filtro por curso acadêmico usa o id). */
        cursoid: number;
        curso: string;
        arquivado: boolean;
        data: number;
        observacao: string;
        fatos: string[];
        fatosiglas: string[];
        eventos: Evento[];
        ementas: string[];
        conteudos: string[];
        metodologias: string[];
    }

    interface Relatorio {
        usuario: Usuario;
        cursos: CursoAcademico[];
        avaliacoes: Avaliacao[];
        resumo: {
            cursos: number;
            unidades: number;
            ementas: number;
            conteudos: number;
            concluidos: number;
            em_andamento: number;
            avaliacoes: number;
        };
        listas_presenca: ListaPresenca[];
        frequencia?: FrequenciaCurso[];
        diarios: Diario[];
    }

    const ROTULOS: Record<Situacao, string> = {
        concluido: 'Concluído',
        em_andamento: 'Em andamento',
        nao_concluido: 'Não concluído',
    };

    const OPCOES: Situacao[] = ['nao_concluido', 'em_andamento', 'concluido'];

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');
    let aviso = $state('');

    // Bottom navigation do histórico: a situação acadêmica atual e o
    // Acompanhamento (informes ligados ao discente escolhido).
    let aba = $state<'historico' | 'acompanhamento'>('historico');


    /** Alteração pendente de confirmação (§9): sem senha, só o diálogo. */
    let pendente = $state<{ tiporef: TipoRef; refid: number; status: Situacao; nome: string } | null>(null);
    let salvando = $state(false);

    // Troca em lote dos conteúdos marcados: os ids ficam no estado da tela e o
    // diálogo só guarda o lote pendente de confirmação (§9).
    let selecionados = $state<number[]>([]);
    let loteStatus = $state<Situacao>('concluido');
    let lotePendente = $state<{ ids: number[]; status: Situacao } | null>(null);

    // Filtro por curso acadêmico do discente (0 = todos). Restringe a situação
    // acadêmica, as notas às unidades do curso e as listas/diários pelo curso
    // do Moodle dos currículos do vínculo — que é o curso gravado neles.
    let cursoFiltro = $state(0);
    // Frequência por curso acadêmico, no filtro de curso da tela.
    let frequenciasFiltradas = $derived((relatorio?.frequencia ?? [])
        .filter((item) => !cursoFiltro || item.cursoid === cursoFiltro));

    let cursosVisiveis = $derived(
        (relatorio?.cursos ?? []).filter((curso) => !cursoFiltro || curso.id === cursoFiltro),
    );
    let cursosMoodleDoFiltro = $derived(new Set(
        (relatorio?.cursos ?? [])
            .filter((curso) => curso.id === cursoFiltro)
            .flatMap((curso) => curso.courseids ?? []),
    ));
    let unidadesDoFiltro = $derived(
        new Set(cursosVisiveis.flatMap((curso) => curso.unidades.map((unidade) => unidade.id))),
    );
    let listasFiltradas = $derived((relatorio?.listas_presenca ?? []).filter(
        (lista) => !cursoFiltro || cursosMoodleDoFiltro.has(lista.cursoid)));
    let diariosFiltrados = $derived((relatorio?.diarios ?? []).filter(
        (diario) => !cursoFiltro || cursosMoodleDoFiltro.has(diario.cursoid)));
    let avaliacoesFiltradas = $derived((relatorio?.avaliacoes ?? []).filter(
        (avaliacao) => !cursoFiltro || unidadesDoFiltro.has(avaliacao.unidadeid)));

    /** Resumo do topo no recorte do curso — a mesma conta de `resumo()` no serviço. */
    let resumoVisivel = $derived.by(() => {
        const vazio = { cursos: 0, unidades: 0, ementas: 0, conteudos: 0, concluidos: 0, em_andamento: 0, avaliacoes: 0 };
        if (!relatorio) {
            return vazio;
        }
        if (!cursoFiltro) {
            return relatorio.resumo;
        }
        const resumo = { ...vazio, cursos: cursosVisiveis.length, avaliacoes: avaliacoesFiltradas.length };
        const contar = (situacao: Situacao): void => {
            if (situacao === 'concluido') {
                resumo.concluidos++;
            } else if (situacao === 'em_andamento') {
                resumo.em_andamento++;
            }
        };
        for (const curso of cursosVisiveis) {
            contar(curso.situacao);
            for (const unidade of curso.unidades) {
                resumo.unidades++;
                contar(unidade.situacao);
                for (const ementa of unidade.ementas) {
                    resumo.ementas++;
                    contar(ementa.situacao);
                }
                for (const conteudo of unidade.conteudos) {
                    resumo.conteudos++;
                    contar(conteudo.situacao);
                }
            }
        }
        return resumo;
    });

    /** Unidades do recorte, com o curso de origem (o cartão mostra o curso em "todos"). */
    let unidadesDesempenho = $derived(cursosVisiveis.flatMap((curso) =>
        curso.unidades.map((unidade) => ({ curso, unidade }))));
    let nomeCursoFiltro = $derived(
        (relatorio?.cursos ?? []).find((curso) => curso.id === cursoFiltro)?.nome ?? '',
    );
    /** Nome do discente escolhido, para o texto do Acompanhamento. */
    let nomeUsuario = $derived(usuarios.find((item) => item.id === usuarioId)?.nome ?? '');

    /** Colunas do cartão: as avaliações da unidade (linha sem recorte de ementa). */
    let colunasAvaliacao = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const avaliacao of avaliacoesFiltradas) {
            if (avaliacao.avaliacaoid > 0 && avaliacao.ementaid === 0) {
                mapa.set(avaliacao.avaliacaoid, avaliacao.avaliacao);
            }
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });

    /** Notas por unidade: a da própria unidade (`avaliacaoid = 0`) e as das avaliações. */
    let notasPorUnidade = $derived.by(() => {
        const mapa = new Map<number, { unidade: number | null; avaliacoes: Map<number, number | null> }>();
        for (const avaliacao of avaliacoesFiltradas) {
            if (avaliacao.ementaid !== 0) {
                continue;
            }
            const registro = mapa.get(avaliacao.unidadeid)
                ?? { unidade: null, avaliacoes: new Map<number, number | null>() };
            if (avaliacao.avaliacaoid > 0) {
                registro.avaliacoes.set(avaliacao.avaliacaoid, avaliacao.nota);
            } else {
                registro.unidade = avaliacao.nota;
            }
            mapa.set(avaliacao.unidadeid, registro);
        }
        return mapa;
    });

    /** Presenças por unidade: listas que incluem a unidade e as presenciais. */
    let presencasPorUnidade = $derived.by(() => {
        const mapa = new Map<number, { presencas: number; total: number }>();
        for (const lista of listasFiltradas) {
            const unidades = new Set(lista.eventos.flatMap((evento) => evento.unidadeids ?? []));
            for (const unidadeid of unidades) {
                const registro = mapa.get(unidadeid) ?? { presencas: 0, total: 0 };
                registro.total++;
                if (lista.presenca === 'P') {
                    registro.presencas++;
                }
                mapa.set(unidadeid, registro);
            }
        }
        return mapa;
    });

    // Listas de presença e diários paginam de 5 em 5, como as listas de
    // Cadastrados (§6). A página volta à primeira ao trocar de discente ou filtro.
    let paginaListas = $state(1);
    let paginaDiarios = $state(1);
    let assinaturaRelatorio = $state('');
    $effect(() => {
        const assinatura = relatorio ? String(relatorio.usuario.id) : '';
        if (assinatura !== assinaturaRelatorio) {
            assinaturaRelatorio = assinatura;
            cursoFiltro = 0;
            paginaListas = 1;
            paginaDiarios = 1;
        }
    });


    let totalListas = $derived(totalPaginas(listasFiltradas));
    let paginaAtualListas = $derived(paginaEfetiva(paginaListas, totalListas));
    let listasVisiveis = $derived(paginar(listasFiltradas, paginaAtualListas));

    let totalDiarios = $derived(totalPaginas(diariosFiltrados));
    let paginaAtualDiarios = $derived(paginaEfetiva(paginaDiarios, totalDiarios));
    let diariosVisiveis = $derived(paginar(diariosFiltrados, paginaAtualDiarios));

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'historico_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
        // Com um único discente na lista (o usuário comum só vê o próprio
        // histórico) já abre o relatório dele, sem exigir a escolha no seletor.
        if (usuarios.length === 1) {
            usuarioId = usuarios[0].id;
            void carregar();
        }
    }

    async function carregar(): Promise<void> {
        erro = '';
        relatorio = null;
        selecionados = [];
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'historico_relatorio', { userid: usuarioId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }


    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        aviso = '';
        void carregar();
    }

    /** Troca o curso acadêmico do filtro e volta as listas à primeira página. */
    function escolherCursoFiltro(evento: Event): void {
        cursoFiltro = Number((evento.currentTarget as HTMLSelectElement).value);
        paginaListas = 1;
        paginaDiarios = 1;
    }

    function pedirSituacao(tiporef: TipoRef, refid: number, evento: Event, nome: string): void {
        const alvo = evento.currentTarget as HTMLSelectElement;
        const status = alvo.value as Situacao;
        if (!podeGerir || status === situacaoAtual(tiporef, refid)) {
            return;
        }
        pendente = { tiporef, refid, status, nome };
    }

    async function confirmarSituacao(): Promise<void> {
        if (!pendente || !usuarioId) {
            return;
        }
        const alvo = pendente;
        pendente = null;
        salvando = true;
        erro = '';
        aviso = '';
        const resposta = await operationApi(config.apiUrl, config.sesskey, 'historico_status_salvar', {
            userid: usuarioId,
            tiporef: alvo.tiporef,
            refid: alvo.refid,
            status: alvo.status,
        });
        salvando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            await carregar();
            return;
        }
        aviso = 'Situação acadêmica atualizada.';
        await carregar();
    }

    function estaSelecionado(id: number): boolean {
        return selecionados.includes(id);
    }

    function alternarSelecionado(id: number, marcado: boolean): void {
        selecionados = marcado ? [...new Set([...selecionados, id])] : selecionados.filter((item) => item !== id);
    }

    function todosDaEmenta(ementa: Ementa): boolean {
        return ementa.conteudos.length > 0 && ementa.conteudos.every((conteudo) => selecionados.includes(conteudo.id));
    }

    /** Marca/desmarca **todos** os conteúdos da ementa de uma vez. */
    function selecionarEmenta(ementa: Ementa, marcado: boolean): void {
        const ids = ementa.conteudos.map((conteudo) => conteudo.id);
        selecionados = marcado
            ? [...new Set([...selecionados, ...ids])]
            : selecionados.filter((id) => !ids.includes(id));
    }

    /** Selecionados desta unidade (o estado é da tela e atravessa as unidades). */
    function selecionadosNaUnidade(unidade: Unidade): number[] {
        const ids = new Set(unidade.ementas.flatMap((ementa) => ementa.conteudos.map((conteudo) => conteudo.id)));
        return selecionados.filter((id) => ids.has(id));
    }

    function pedirLote(unidade: Unidade): void {
        const ids = selecionadosNaUnidade(unidade);
        if (!ids.length) {
            return;
        }
        lotePendente = { ids, status: loteStatus };
    }

    async function aplicarLote(): Promise<void> {
        if (!lotePendente || !usuarioId) {
            return;
        }
        const alvo = lotePendente;
        lotePendente = null;
        salvando = true;
        erro = '';
        aviso = '';
        const resposta = await operationApi(config.apiUrl, config.sesskey, 'historico_status_lote', {
            userid: usuarioId,
            tiporef: 'conteudo',
            ids: alvo.ids,
            status: alvo.status,
        });
        salvando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            await carregar();
            return;
        }
        aviso = `Situação acadêmica atualizada em ${alvo.ids.length} conteúdo(s).`;
        await carregar();
    }

    function situacaoAtual(tiporef: TipoRef, refid: number): Situacao {
        if (!relatorio) {
            return 'nao_concluido';
        }
        if (tiporef === 'curso') {
            return relatorio.cursos.find((curso) => curso.id === refid)?.situacao ?? 'nao_concluido';
        }
        for (const curso of relatorio.cursos) {
            for (const unidade of curso.unidades) {
                if (tiporef === 'unidade' && unidade.id === refid) {
                    return unidade.situacao;
                }
                if (tiporef === 'ementa') {
                    const ementa = unidade.ementas.find((item) => item.id === refid);
                    if (ementa) {
                        return ementa.situacao;
                    }
                }
                const conteudo = unidade.conteudos.find((item) => item.id === refid);
                if (tiporef === 'conteudo' && conteudo) {
                    return conteudo.situacao;
                }
            }
        }
        return 'nao_concluido';
    }

    /** Tom do selo da situação acadêmica (AGENTS.md §6). */
    function tomBadge(situacao: Situacao): 'sucesso' | 'aviso' | 'neutro' {
        if (situacao === 'concluido') {
            return 'sucesso';
        }
        if (situacao === 'em_andamento') {
            return 'aviso';
        }
        return 'neutro';
    }

    /** Eventos da lista/diário em uma linha: data, horário e nome. */
    function formatarEventos(eventos: Evento[]): string {
        return eventos
            .map((evento) => `${dataCurta(evento.data)} ${evento.starttime}–${evento.endtime} ${evento.nome}`)
            .join(' · ');
    }

    /** Fatos observados com a sigla da legenda, quando houver. */
    function formatarFatos(diario: Diario): string {
        return diario.fatos
            .map((fato, indice) => {
                const sigla = diario.fatosiglas[indice] ?? '';
                return sigla ? `${sigla} — ${fato}` : fato;
            })
            .join(' · ');
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // Na página não há camada a fechar nem foco a prender.
        if (naPagina) {
            return;
        }
        // O <dialog> de confirmação tem o próprio Esc/foco (§17).
        if (document.querySelector('dialog[open]')) {
            return;
        }
        if (evento.key === 'Tab') {
            aprisionarFoco(evento, [painel], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        evento.preventDefault();
        fechar();
    }

    onMount(() => {
        void carregarUsuarios();
        if (!naPagina) {
            void tick().then(() => painel?.focus());
        }
    });
</script>

<svelte:window onkeydown={aoTeclar} />

{#snippet corpo()}
        <div class="gs-historico-filtros">
            <label class="gs-filtro">
                <span>Discente</span>
                <select class="sys-selecao sys-selecao-sm" value={usuarioId} onchange={escolherUsuario}
                    disabled={carregandoUsuarios || carregando} aria-label="Discente do histórico acadêmico">
                    <option value={0}>Selecione um discente</option>
                    {#each usuarios as usuario (usuario.id)}
                        <option value={usuario.id}>{usuario.nome} ({usuario.username})</option>
                    {/each}
                </select>
            </label>
            {#if aba === 'historico'}
                <label class="gs-filtro">
                    <span>Curso acadêmico</span>
                    <select class="sys-selecao sys-selecao-sm" value={cursoFiltro} onchange={escolherCursoFiltro}
                        disabled={!relatorio || (relatorio?.cursos.length ?? 0) === 0}
                        aria-label="Curso acadêmico do discente">
                        <option value={0}>Todos os cursos</option>
                        {#each relatorio?.cursos ?? [] as curso (curso.id)}
                            <option value={curso.id}>{curso.nome}</option>
                        {/each}
                    </select>
                </label>
            {/if}
        </div>

        {#if carregandoUsuarios}
            <p class="sys-muted" role="status" aria-busy="true">Carregando discentes…</p>
        {:else if usuarios.length === 0}
            <p class="sys-vazio">Nenhum discente cadastrado em subturma.</p>
        {/if}

        {#if aba === 'historico'}
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        {#if aviso}
            <Alerta tom="sucesso" papel="status">{aviso}</Alerta>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o histórico…</p>
        {:else if relatorio}
            <CartaoPainel titulo={`${relatorio.usuario.nome} (${relatorio.usuario.username})`}
                id="gs-historico-resumo">
                <div class="gs-kpis gs-historico-kpis">
                    <Kpi rotulo="Cursos acadêmicos">{resumoVisivel.cursos}</Kpi>
                    <Kpi rotulo="Unidades didáticas">{resumoVisivel.unidades}</Kpi>
                    <Kpi rotulo="Ementas">{resumoVisivel.ementas}</Kpi>
                    <Kpi rotulo="Conteúdos curriculares">{resumoVisivel.conteudos}</Kpi>
                    <Kpi rotulo="Concluídos">{resumoVisivel.concluidos}</Kpi>
                    <Kpi rotulo="Em andamento">{resumoVisivel.em_andamento}</Kpi>
                    <!-- Notas, listas e diários são as próprias linhas das tabelas
                         abaixo: repetir a contagem no topo não dizia nada novo. -->
                </div>
            </CartaoPainel>

            <CartaoPainel titulo="Desempenho do discente" id="gs-historico-desempenho">
                <div class="gs-historico-desempenho-topo">
                    <p>
                        <strong>{relatorio.usuario.nome}</strong>
                        <span class="sys-muted"> ({relatorio.usuario.username})</span>
                    </p>
                    <p class="sys-muted">
                        {cursoFiltro
                            ? `Curso: ${nomeCursoFiltro}`
                            : `Cursos: ${cursosVisiveis.map((curso) => curso.nome).join(' · ') || SEM_DATA}`}
                    </p>
                </div>

                {#if unidadesDesempenho.length === 0}
                    <p class="sys-vazio">Nenhuma unidade didática no recorte selecionado.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th>Unidade didática</th>
                                    {#each colunasAvaliacao as coluna (coluna.id)}
                                        <th>{coluna.nome}</th>
                                    {/each}
                                    <th>Nota da unidade</th>
                                    <th>Presenças</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each unidadesDesempenho as { curso, unidade } (unidade.id)}
                                    {@const notas = notasPorUnidade.get(unidade.id)}
                                    {@const presencas = presencasPorUnidade.get(unidade.id)}
                                    <TableBodyRow>
                                        <td>
                                            {unidade.nome}
                                            <span class="sys-muted gs-historico-codigo">{unidade.codigo}</span>
                                            {#if !cursoFiltro}
                                                <small class="gs-historico-descricao">{curso.nome}</small>
                                            {/if}
                                        </td>
                                        {#each colunasAvaliacao as coluna (coluna.id)}
                                            {@const nota = notas?.avaliacoes.get(coluna.id)}
                                            <td>{nota === null || nota === undefined ? SEM_DATA : nota}</td>
                                        {/each}
                                        <td>
                                            {notas?.unidade === null || notas?.unidade === undefined
                                                ? SEM_DATA
                                                : notas.unidade}
                                        </td>
                                        <td>
                                            {#if presencas && presencas.total > 0}
                                                {Math.round((presencas.presencas / presencas.total) * 100)}%
                                                <span class="sys-muted gs-historico-codigo">
                                                    ({presencas.presencas}/{presencas.total})
                                                </span>
                                            {:else}
                                                {SEM_DATA}
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                    <p class="sys-muted gs-historico-nota">
                        Presenças calculadas pelas listas de presença do discente que incluem a unidade didática.
                    </p>
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Situação acadêmica" id="gs-historico-academica">
                <p class="sys-muted gs-historico-nota">
                    Curso acadêmico, unidade didática e conteúdo curricular.
                    {#if podeGerir}
                        A alteração é registrada na trilha de auditoria.
                    {:else}
                        Somente leitura.
                    {/if}
                </p>

                {#if cursosVisiveis.length === 0}
                    <p class="sys-vazio">
                        Nenhum curso acadêmico vinculado às turmas das subturmas deste discente.
                    </p>
                {:else}
                    {#each cursosVisiveis as curso (curso.id)}
                        <!-- Fechado por padrão, como os demais accordions dos relatórios. -->
                        <details class="gs-historico-curso">
                            <summary>
                                <span class="gs-historico-nome">
                                    {curso.nome} <span class="sys-muted">({curso.codigo})</span>
                                </span>
                                <Selo tom={tomBadge(curso.situacao)}>{ROTULOS[curso.situacao]}</Selo>
                            </summary>

                            {#if curso.vinculos?.length}
                                <div class="gs-historico-heranca">
                                    <h4>Origem pedagógica e elementos herdados</h4>
                                    {#each curso.vinculos as vinculo (vinculo.id)}
                                        <details class="gs-historico-vinculo">
                                            <summary>Vínculo pedagógico {vinculo.nome || `#${vinculo.id}`}</summary>
                                            <div class="gs-historico-heranca-grade">
                                                <section>
                                                    <strong>Projeto pedagógico herdado</strong>
                                                    {#if vinculo.projeto}
                                                        <p>{vinculo.projeto.nome} {vinculo.projeto.sigla ? `(${vinculo.projeto.sigla})` : ''}</p>
                                                        {#if vinculo.projeto.descricao}<p class="sys-muted">{vinculo.projeto.descricao}</p>{/if}
                                                        <small>Referência de frequência: {vinculo.projeto.frequencia > 0 ? `${vinculo.projeto.frequencia}%` : SEM_DATA}</small>
                                                    {:else}<p class="sys-muted">Projeto não localizado no vínculo.</p>{/if}
                                                </section>
                                                <section>
                                                    <strong>Currículo herdado</strong>
                                                    {#if vinculo.curriculo}
                                                        <p>{vinculo.curriculo.nome}</p>
                                                        {#if vinculo.curriculo.descricao}<p class="sys-muted">{vinculo.curriculo.descricao}</p>{/if}
                                                        <small>{vinculo.curriculo.unidades.length} unidade(s) prevista(s) no currículo</small>
                                                        <ul>
                                                            {#each vinculo.curriculo.unidades as item (item.id)}
                                                                <li>{item.nome} — {item.cargahoraria} h{item.tipo ? ` · ${item.tipo}` : ''}{item.modulo ? ` · ${item.modulo}` : ''}{item.periodo ? ` · ${item.periodo}` : ''}</li>
                                                            {/each}
                                                        </ul>
                                                    {:else}<p class="sys-muted">Currículo não localizado no vínculo.</p>{/if}
                                                </section>
                                            </div>
                                            <strong>Avaliações previstas no currículo</strong>
                                            {#if vinculo.avaliacoes_curriculares.length}
                                                <ul>
                                                    {#each vinculo.avaliacoes_curriculares as avaliacao (avaliacao.id)}
                                                        <li><b>{avaliacao.nome}</b>{avaliacao.sigla ? ` (${avaliacao.sigla})` : ''}
                                                            {#if avaliacao.tipos.length} — Modalidades de avaliação: {avaliacao.tipos.join(', ')}{/if}
                                                            {#if avaliacao.unidades.length} — Unidades: {avaliacao.unidades.join(', ')}{/if}
                                                            {#if avaliacao.ementas.length} — Ementas: {avaliacao.ementas.join(', ')}{/if}
                                                            {#if avaliacao.quizids.length} — Quizzes Moodle: {avaliacao.quizids.join(', ')}{/if}
                                                            {#if avaliacao.descricao}<p class="sys-muted">{avaliacao.descricao}</p>{/if}
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {:else}<p class="sys-muted">Nenhuma avaliação curricular herdada identificada.</p>{/if}
                                        </details>
                                    {/each}
                                </div>
                            {/if}

                            {#if podeGerir}
                                <label class="gs-historico-seletor">
                                    <span class="sys-label">Situação acadêmica do curso</span>
                                    <select class="sys-selecao sys-selecao-sm" value={curso.situacao}
                                        onchange={(evento) => pedirSituacao('curso', curso.id, evento, curso.nome)}
                                        aria-label={`Situação acadêmica de ${curso.nome}`}>
                                        {#each OPCOES as opcao (opcao)}
                                            <option value={opcao}>{ROTULOS[opcao]}</option>
                                        {/each}
                                    </select>
                                </label>
                            {/if}

                            {#if curso.unidades.length === 0}
                                <p class="sys-vazio">Nenhuma unidade didática no currículo deste curso.</p>
                            {:else}
                                {#each curso.unidades as unidade (unidade.id)}
                                    <details class="gs-historico-unidade">
                                        <summary>
                                            <span class="gs-historico-nome">
                                                {unidade.nome}
                                                <span class="sys-muted gs-historico-codigo">{unidade.codigo}</span>
                                            </span>
                                            <span class="gs-historico-marcas">
                                                <Selo tom={tomBadge(unidade.situacao)}>
                                                    {ROTULOS[unidade.situacao]}
                                                </Selo>
                                                <span class="sys-muted gs-historico-codigo">
                                                    {unidade.cargahoraria > 0 ? `${unidade.cargahoraria} h` : SEM_DATA}
                                                    {unidade.tipo ? ` · ${unidade.tipo}` : ''}
                                                    {unidade.modulo ? ` · ${unidade.modulo}` : ''}
                                                    {unidade.periodo ? ` · ${unidade.periodo}` : ''}
                                                </span>
                                                <span class="sys-muted gs-historico-codigo">
                                                    Nota: {unidade.nota === null ? SEM_DATA : unidade.nota}
                                                </span>
                                            </span>
                                        </summary>

                                        {#if podeGerir}
                                            <label class="gs-historico-seletor">
                                                <span class="sys-label">Situação acadêmica da unidade</span>
                                                <select class="sys-selecao sys-selecao-sm" value={unidade.situacao}
                                                    onchange={(evento) => pedirSituacao('unidade', unidade.id, evento, unidade.nome)}
                                                    aria-label={`Situação acadêmica de ${unidade.nome}`}>
                                                    {#each OPCOES as opcao (opcao)}
                                                        <option value={opcao}>{ROTULOS[opcao]}</option>
                                                    {/each}
                                                </select>
                                            </label>
                                        {/if}

                                        {#if unidade.ementas.length === 0}
                                            <p class="sys-vazio">Sem ementas com conteúdos curriculares nesta unidade.</p>
                                        {:else}
                                            {#if podeGerir}
                                                <div class="gs-historico-lote">
                                                    <span class="sys-muted">
                                                        {selecionadosNaUnidade(unidade).length} conteúdo(s) selecionado(s)
                                                    </span>
                                                    <label class="gs-historico-seletor">
                                                        <span class="sys-label">Nova situação</span>
                                                        <select class="sys-selecao sys-selecao-sm" bind:value={loteStatus}
                                                            aria-label="Nova situação dos conteúdos selecionados">
                                                            {#each OPCOES as opcao (opcao)}
                                                                <option value={opcao}>{ROTULOS[opcao]}</option>
                                                            {/each}
                                                        </select>
                                                    </label>
                                                    <button type="button" class="sys-botao sys-botao-primario sys-botao-sm"
                                                        disabled={salvando || selecionadosNaUnidade(unidade).length === 0}
                                                        onclick={() => pedirLote(unidade)}>
                                                        Aplicar aos selecionados ({selecionadosNaUnidade(unidade).length})
                                                    </button>
                                                </div>
                                            {/if}

                                            {#each unidade.ementas as ementa (ementa.id)}
                                                <div class="gs-historico-ementa">
                                                    <div class="gs-historico-ementa-topo">
                                                        <span class="gs-historico-nome">
                                                            {ementa.nome}
                                                            <span class="sys-muted gs-historico-codigo">{ementa.codigo}</span>
                                                            {#if ementa.descricao}<small class="gs-historico-descricao">{ementa.descricao}</small>{/if}
                                                        </span>
                                                        <Selo tom={tomBadge(ementa.situacao)}>{ROTULOS[ementa.situacao]}</Selo>
                                                        {#if podeGerir}
                                                            <label class="gs-historico-seletor">
                                                                <span class="sys-label">Situação acadêmica da ementa</span>
                                                                <select class="sys-selecao sys-selecao-sm" value={ementa.situacao}
                                                                    onchange={(evento) => pedirSituacao('ementa', ementa.id, evento, ementa.nome)}
                                                                    aria-label={`Situação acadêmica de ${ementa.nome}`}>
                                                                    {#each OPCOES as opcao (opcao)}
                                                                        <option value={opcao}>{ROTULOS[opcao]}</option>
                                                                    {/each}
                                                                </select>
                                                            </label>
                                                        {/if}
                                                    </div>

                                                    {#if ementa.conteudos.length === 0}
                                                        <p class="sys-vazio">Sem conteúdos curriculares nesta ementa.</p>
                                                    {:else}
                                                        {#if podeGerir}
                                                            <label class="gs-historico-selecionar-todos">
                                                                <input type="checkbox" checked={todosDaEmenta(ementa)}
                                                                    onchange={(evento) => selecionarEmenta(ementa, evento.currentTarget.checked)} />
                                                                Selecionar todos os conteúdos da ementa
                                                            </label>
                                                        {/if}
                                                        <div class="overflow-x-auto">
                                                            <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                                                                <thead>
                                                                    <tr>
                                                                        {#if podeGerir}
                                                                            <th scope="col" class="gs-historico-selecao-col">
                                                                                <span class="sr-only">Selecionar</span>
                                                                            </th>
                                                                        {/if}
                                                                        <th>Conteúdo curricular</th>
                                                                        <th>Situação acadêmica</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    {#each ementa.conteudos as conteudo (conteudo.id)}
                                                                        <TableBodyRow>
                                                                            {#if podeGerir}
                                                                                <td class="gs-historico-selecao-col">
                                                                                    <input type="checkbox"
                                                                                        checked={estaSelecionado(conteudo.id)}
                                                                                        onchange={(evento) => alternarSelecionado(conteudo.id, evento.currentTarget.checked)}
                                                                                        aria-label={`Selecionar ${conteudo.nome}`} />
                                                                                </td>
                                                                            {/if}
                                                                            <td>
                                                                                {conteudo.nome}
                                                                                <span class="sys-muted gs-historico-codigo">{conteudo.codigo}</span>
                                                                                {#if conteudo.descricao}<small class="gs-historico-descricao">{conteudo.descricao}</small>{/if}
                                                                                {#if conteudo.teoria || conteudo.pratica}<small class="gs-historico-descricao">{[conteudo.teoria ? 'Teórico' : '', conteudo.pratica ? 'Prático' : ''].filter(Boolean).join(' · ')}</small>{/if}
                                                                            </td>
                                                                            <td class="gs-historico-celula">
                                                                                <Selo tom={tomBadge(conteudo.situacao)}>
                                                                                    {ROTULOS[conteudo.situacao]}
                                                                                </Selo>
                                                                                {#if podeGerir}
                                                                                    <select class="sys-selecao sys-selecao-sm" value={conteudo.situacao}
                                                                                        onchange={(evento) => pedirSituacao('conteudo', conteudo.id, evento, conteudo.nome)}
                                                                                        aria-label={`Situação acadêmica de ${conteudo.nome}`}>
                                                                                        {#each OPCOES as opcao (opcao)}
                                                                                            <option value={opcao}>{ROTULOS[opcao]}</option>
                                                                                        {/each}
                                                                                    </select>
                                                                                {/if}
                                                                            </td>
                                                                        </TableBodyRow>
                                                                    {/each}
                                                                </tbody>
                                                            </Table>
                                                        </div>
                                                    {/if}
                                                </div>
                                            {/each}
                                        {/if}
                                    </details>
                                {/each}
                            {/if}
                        </details>
                    {/each}
                {/if}
            </CartaoPainel>

            <!-- Frequência pela carga horária, regra do projeto e ausências por motivo:
                 o mesmo painel do "Relatório por discente" das listas de presença. -->
            <CartaoPainel titulo="Frequência" id="gs-historico-frequencia">
                {#if frequenciasFiltradas.length === 0}
                    <p class="sys-vazio">Nenhuma frequência calculada para este discente.</p>
                {:else}
                    {#each frequenciasFiltradas as item (item.cursoid)}
                        <h4 class="gs-historico-curso-frequencia">{item.curso}</h4>
                        <PainelFrequenciaDiscente nome={relatorio?.usuario.nome ?? ''} unidades={item.unidades}
                            projetos={item.projetos} listas={item.listas}
                            idBase={`gs-historico-frequencia-${item.cursoid}`} />
                    {/each}
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Listas de presença" id="gs-historico-listas">
                <p class="sys-muted gs-historico-nota">
                    Presença (com a retificação, quando houver), motivo da ausência, observação do discente,
                    eventos e o contexto das listas em que o discente aparece.
                </p>
                {#if listasFiltradas.length === 0}
                    <p class="sys-vazio">
                        {cursoFiltro
                            ? 'Nenhuma lista de presença deste discente no curso selecionado.'
                            : 'Nenhuma lista de presença para este discente.'}
                    </p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th>Título</th><th>Curso / Projeto</th><th>Data</th>
                                    <th>Presença</th><th>Motivo</th><th>Observação do discente</th><th>Eventos</th>
                                    <th>Docente designado</th><th>Reprogramação</th><th>Acesso irregular</th>
                                    <th>Presença de turma</th><th>Observações da lista</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each listasVisiveis as lista (lista.id)}
                                    <TableBodyRow>
                                        <td>
                                            {lista.titulo}
                                            {#if lista.arquivada}
                                                <Selo tom="neutro">Arquivada</Selo>
                                            {/if}
                                        </td>
                                        <td>
                                            {lista.curso || SEM_DATA}
                                            {#if lista.projeto}
                                                <span class="sys-muted gs-historico-codigo">{lista.projeto}</span>
                                            {/if}
                                        </td>
                                        <td>{dataCurta(lista.data)}</td>
                                        <td>
                                            <Selo tom={lista.presenca === 'P' ? 'sucesso' : 'erro'}>
                                                {lista.presenca === 'P' ? 'Presente' : 'Ausente'}
                                            </Selo>
                                            {#if lista.retificada}
                                                <span class="sys-muted gs-historico-codigo">
                                                    Retificada; original: {lista.presencaoriginal === 'P' ? 'Presente' : 'Ausente'}
                                                </span>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if lista.motivo}
                                                {lista.motivosigla ? `${lista.motivosigla} — ` : ''}{lista.motivo}
                                            {:else}
                                                {SEM_DATA}
                                            {/if}
                                        </td>
                                        <td class="gs-historico-observacao">{lista.observacao || SEM_DATA}</td>
                                        <td class="gs-historico-eventos">
                                            {lista.eventos.length > 0 ? formatarEventos(lista.eventos) : SEM_DATA}
                                        </td>
                                        <td>{lista.docente || SEM_DATA}</td>
                                        <td>{lista.reprogramacao ? `Sim — ${lista.reprogramacao}` : 'Não'}</td>
                                        <td>{lista.acessoirregular ? 'Sim' : 'Não'}</td>
                                        <td>{lista.presencadeturma ? 'Sim' : 'Não'}</td>
                                        <td>{lista.observacoes || SEM_DATA}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                    <Paginacao pagina={paginaAtualListas} paginas={totalListas} rotulo="listas de presença"
                        aoMudar={(nova) => (paginaListas = nova)} />
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Diários de instrução" id="gs-historico-diarios">
                <p class="sys-muted gs-historico-nota">
                    Observação, fatos observados, eventos, ementas, conteúdos e metodologias dos diários do discente.
                </p>
                {#if diariosFiltrados.length === 0}
                    <p class="sys-vazio">
                        {cursoFiltro
                            ? 'Nenhum diário de instrução deste discente no curso selecionado.'
                            : 'Nenhum diário de instrução para este discente.'}
                    </p>
                {:else}
                    {#each diariosVisiveis as diario (diario.id)}
                        <details class="gs-historico-diario">
                            <summary>
                                <span class="gs-historico-nome">{diario.titulo}</span>
                                <span class="sys-muted gs-historico-codigo">{dataCurta(diario.data)}</span>
                                {#if diario.curso}
                                    <span class="sys-muted gs-historico-codigo">{diario.curso}</span>
                                {/if}
                                {#if diario.arquivado}
                                    <Selo tom="neutro">Arquivado</Selo>
                                {/if}
                            </summary>
                            <dl class="gs-historico-diario-campos">
                                <dt>Observação</dt>
                                <dd>{diario.observacao || SEM_DATA}</dd>
                                <dt>Fatos observados</dt>
                                <dd>{diario.fatos.length > 0 ? formatarFatos(diario) : SEM_DATA}</dd>
                                <dt>Eventos</dt>
                                <dd>{diario.eventos.length > 0 ? formatarEventos(diario.eventos) : SEM_DATA}</dd>
                                <dt>Ementas</dt>
                                <dd>{diario.ementas.length > 0 ? diario.ementas.join(' · ') : SEM_DATA}</dd>
                                <dt>Conteúdos curriculares</dt>
                                <dd>{diario.conteudos.length > 0 ? diario.conteudos.join(' · ') : SEM_DATA}</dd>
                                <dt>Metodologias didáticas</dt>
                                <dd>{diario.metodologias.length > 0 ? diario.metodologias.join(' · ') : SEM_DATA}</dd>
                            </dl>
                        </details>
                    {/each}
                    <Paginacao pagina={paginaAtualDiarios} paginas={totalDiarios} rotulo="diários de instrução"
                        aoMudar={(nova) => (paginaDiarios = nova)} />
                {/if}
            </CartaoPainel>

            <CartaoPainel titulo="Resultados das avaliações" id="gs-historico-avaliacoes">
                {#if avaliacoesFiltradas.length === 0}
                    <p class="sys-vazio">
                        {cursoFiltro
                            ? 'Nenhuma nota lançada para este discente no curso selecionado.'
                            : 'Nenhuma nota lançada para este discente.'}
                    </p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr><th>Unidade didática</th><th>Ementa</th><th>Avaliação da aprendizagem</th><th>Nota</th></tr>
                            </thead>
                            <tbody>
                                {#each avaliacoesFiltradas as avaliacao (avaliacao.id)}
                                    <TableBodyRow>
                                        <td>{avaliacao.unidade}</td>
                                        <td>{avaliacao.ementa || SEM_DATA}</td>
                                        <td>{avaliacao.avaliacao}</td>
                                        <td>{avaliacao.nota === null ? SEM_DATA : avaliacao.nota}</td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </CartaoPainel>
        {/if}

        <!-- Diagnóstico discente (movido do Perfil cognitivo): eventos, presença,
             metodologias, fatos observados, acerto por unidade e o bloco
             Questionários do mesmo discente, sem seletor próprio. -->
        {#if mostrarDiagnostico && usuarioId > 0}
            {#key usuarioId}
                <DiagnosticoDiscente {config} useridExterno={usuarioId} embutido />
            {/key}
        {/if}
        {:else}
            <AcompanhamentoInformes {config} userid={usuarioId} nomeUsuario={nomeUsuario} />
        {/if}

        {#if naPagina}
            <!-- Bottom navigation do Relatório (Flowbite Svelte, §6): o histórico
                 acadêmico atual e o Acompanhamento por discente, um de cada vez. -->
            <BottomNav position="fixed" class="gs-bottom-nav" classes={{ inner: 'grid-cols-2' }}
                aria-label="Seções do histórico acadêmico discente">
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
            </BottomNav>
        {/if}
{/snippet}

{#if naPagina}
    <!-- Seção do Relatório detalhado: o histórico abre no painel da página, sem
         drawer e sem camada (§1). -->
    <!-- Sem o card do título: o nome da seção fica só no `aria-label`. -->
    <section class="gs-painel-relatorio" aria-label="Histórico acadêmico discente">
        <div class="gs-conteudo gs-relatorio">
            {@render corpo()}
        </div>
    </section>
{:else}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    <div class="sys-painel" role="dialog" aria-modal="true" aria-labelledby="gs-historico-titulo" tabindex="-1"
        bind:this={painel}>
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-historico-titulo">Histórico acadêmico discente</h2>
                <p class="sys-muted">Situação acadêmica e resultados das avaliações por discente.</p>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-painel-corpo gs-relatorio">
            {@render corpo()}
        </div>
    </div>
{/if}

<DialogoConfirmacao
    aberto={pendente !== null}
    titulo="Alterar situação acadêmica"
    mensagem={`Definir "${pendente?.nome ?? ''}" como ${pendente ? ROTULOS[pendente.status].toLowerCase() : ''}? A alteração será registrada na trilha de auditoria.`}
    textoConfirmar="Alterar"
    aoConfirmar={confirmarSituacao}
    aoCancelar={() => (pendente = null)}
/>

<DialogoConfirmacao
    aberto={lotePendente !== null}
    titulo="Alterar situação dos conteúdos"
    mensagem={`Definir ${lotePendente?.ids.length ?? 0} conteúdo(s) selecionado(s) como ${lotePendente ? ROTULOS[lotePendente.status].toLowerCase() : ''}? A alteração será registrada na trilha de auditoria.`}
    textoConfirmar="Aplicar"
    aoConfirmar={aplicarLote}
    aoCancelar={() => (lotePendente = null)}
/>

<style>
    .gs-historico-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    /* Identificação do cartão de desempenho: discente e curso do recorte. */
    .gs-historico-desempenho-topo {
        margin: 0 0 0.75rem;
    }

    .gs-historico-desempenho-topo p {
        margin: 0;
    }

    /* Discente e curso acadêmico lado a lado, quebrando a linha quando não cabe. */
    .gs-historico-filtros {
        display: flex;
        flex-wrap: wrap;
        gap: 0.6rem;
        margin-bottom: 0.75rem;
    }

    /* A grade e o tile vêm do Relatório (`.gs-kpis` + `Kpi`); aqui só a folga
       acima da tabela que segue o resumo. */
    .gs-historico-kpis {
        margin: 0 0 0.75rem;
    }

    .gs-historico-descricao { display: block; flex-basis: 100%; color: var(--sys-texto-muted); font-weight: 400; margin-top: 0.15rem; }

    .gs-historico-heranca {
        margin: 0.7rem 0;
        padding: 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: 0.5rem;
        background: var(--color-base-100);
    }

    .gs-historico-heranca h4 { margin: 0 0 0.5rem; font-size: 0.9rem; }
    .gs-historico-vinculo { padding: 0.45rem 0; border-top: 1px dashed var(--color-base-300); }
    .gs-historico-vinculo > summary { cursor: pointer; font-weight: 650; }
    .gs-historico-heranca-grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(15rem, 1fr)); gap: 0.7rem; margin: 0.6rem 0; }
    .gs-historico-heranca-grade section { padding: 0.55rem; border: 1px solid var(--color-base-300); border-radius: 0.35rem; }
    .gs-historico-heranca p { margin: 0.25rem 0; }
    .gs-historico-heranca ul { margin: 0.35rem 0; padding-left: 1.25rem; }
    .gs-historico-heranca small { color: var(--sys-texto-muted); }

    .gs-historico-codigo {
        font-size: 0.75rem;
        margin-left: 0.35rem;
    }

    .gs-historico-curso {
        border-top: 1px solid var(--color-base-300);
        padding: 0.6rem 0;
    }

    .gs-historico-curso:first-of-type {
        border-top: 0;
    }

    .gs-historico-curso > summary,
    .gs-historico-unidade > summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-curso > summary:focus-visible,
    .gs-historico-unidade > summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-historico-unidade {
        border-top: 1px dashed var(--color-base-300);
        padding: 0.5rem 0 0.2rem 0.75rem;
    }

    .gs-historico-marcas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 400;
    }

    .gs-historico-seletor {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        margin: 0.4rem 0;
        max-width: 16rem;
    }

    .gs-historico-celula {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        align-items: center;
    }

    .gs-historico-eventos {
        min-width: 14rem;
        font-size: 0.78rem;
    }

    .gs-historico-diario {
        border-top: 1px solid var(--color-base-300);
        padding: 0.6rem 0;
    }

    .gs-historico-diario:first-of-type {
        border-top: 0;
    }

    .gs-historico-diario > summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-diario > summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-historico-diario-campos {
        display: grid;
        grid-template-columns: minmax(8rem, 12rem) minmax(0, 1fr);
        gap: 0.3rem 0.75rem;
        margin: 0.5rem 0 0;
        font-size: 0.8rem;
    }

    .gs-historico-diario-campos dt {
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-diario-campos dd {
        margin: 0;
        color: var(--sys-texto);
    }

    .gs-historico-lote {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0.5rem 0.75rem;
        margin: 0.5rem 0 0.6rem;
        padding: 0.5rem 0.6rem;
        background: var(--sys-fundo-subtil);
        border-radius: var(--sys-raio);
    }

    .gs-historico-lote .gs-historico-seletor {
        margin: 0;
        max-width: 12rem;
    }

    .gs-historico-ementa {
        border-top: 1px dashed var(--color-base-300);
        padding: 0.5rem 0 0.2rem 0.75rem;
    }

    .gs-historico-ementa-topo {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        gap: 0.35rem 0.6rem;
        margin-bottom: 0.35rem;
    }

    .gs-historico-ementa-topo .gs-historico-seletor {
        margin: 0;
        max-width: 14rem;
    }

    .gs-historico-selecionar-todos {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        margin: 0 0 0.35rem;
        font-size: 0.8rem;
        color: var(--sys-texto);
        cursor: pointer;
    }

    .gs-historico-selecao-col {
        width: 2.5rem;
        text-align: center;
    }
    .gs-historico-curso-frequencia {
        margin: 0.25rem 0 0.5rem;
        font-size: 1rem;
        font-weight: 650;
    }
    /* A observação guarda as justificativas em linhas: preserva a quebra. */
    .gs-historico-observacao {
        white-space: pre-line;
    }

</style>
