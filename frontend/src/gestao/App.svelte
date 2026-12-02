<script lang="ts">
    // Ícones do kit: todo ícone da tela vem de flowbite-svelte-icons (AGENTS.md, Ícones).
    import {
        ApiKeyOutline,
        ArchiveOutline,
        AwardOutline,
        BadgeCheckOutline,
        BookOpenOutline,
        BookmarkOutline, FileChartBarOutline, ShareNodesOutline,
        BookOutline,
        CalendarEditOutline,
        BookOpenReaderOutline,
        BrainOutline,
        BriefcaseOutline,
        BuildingOutline,
        CalendarMonthOutline,
        CalendarPlusOutline,
        CalendarWeekOutline,
        CheckCircleOutline,
        ClipboardCheckOutline,
        ClipboardListOutline,
        ClockOutline,
        CodeMergeOutline,
        DrawSquareOutline,
        FileCheckOutline,
        FileCirclePlusOutline,
        FileDocOutline,
        FileLinesOutline,
        FilePenOutline,
        FolderOutline,
        GraduationCapOutline,
        GridOutline,
        LayersOutline,
        LightbulbOutline,
        ListOutline,
        MapPinAltOutline,
        PenNibOutline,
        PlusOutline,
        RectangleListOutline,
        SchoolOutline,
        TagOutline,
        UploadOutline,
        UserAddOutline,
        UserGraduateOutline,
        UsersGroupOutline,
        UserHeadsetOutline,
        UserCircleOutline,
        UsersOutline,
    } from 'flowbite-svelte-icons';
    import { tick } from 'svelte';
    import { fornecerCabecalhoFluxo } from './cabecalhoFluxo';
    import type { ConfigApp } from '../lib/mount';
    import FormularioCadastro from './FormularioCadastro.svelte';
    import type { Passo } from './EstruturaForm.svelte';
    import UploadMassa from './UploadMassa.svelte';
    import EstruturaForm from './EstruturaForm.svelte';
    import InformeTipoForm from './InformeTipoForm.svelte';
    import ModalidadeChecklistInformeForm from './ModalidadeChecklistInformeForm.svelte';
    import LegendaForm from './LegendaForm.svelte';
    import CategoriaLegendaForm from './CategoriaLegendaForm.svelte';
    // Metodologia didática: cadastro com o passo a passo em HTML.
    import MetodologiaForm from './MetodologiaForm.svelte';
    // Modalidade de competência: cadastro de apoio das competências (§16).
    import CompetenciaModalidadeForm from './CompetenciaModalidadeForm.svelte';
    // Configuração cognitiva: arquétipo de perfil com funções cognitivas e pesos (§16).
    import ConfiguracaoCognitivaForm from './ConfiguracaoCognitivaForm.svelte';
    import ListaConfiguracoesCognitivas from './ListaConfiguracoesCognitivas.svelte';
    // Característica social: avaliada pelas perguntas de escala dos formulários do tipo Enquete.
    import CaracteristicaSocialForm from './CaracteristicaSocialForm.svelte';
    import ListaCaracteristicasSociais from './ListaCaracteristicasSociais.svelte';
    import DetalheCaracteristicaSocial from './DetalheCaracteristicaSocial.svelte';
    // Perfil social: arquétipo com características sociais e pesos (sugerido no Perfil cognitivo).
    import PerfilSocialForm from './PerfilSocialForm.svelte';
    import ListaPerfisSociais from './ListaPerfisSociais.svelte';
    import ModalidadeDiarioForm from './ModalidadeDiarioForm.svelte';
    import ListaModalidadesDiario from './ListaModalidadesDiario.svelte';
    import type { CaracteristicaSocial, PerfilSocial, CompetenciaModalidade, ConfiguracaoCognitiva, ModalidadeDiario, ModalidadeRotina } from '../lib/types';
    import { AtomOutline, ChevronDownOutline, ShapesOutline } from 'flowbite-svelte-icons';
    // Designação: usuário docente, unidades didáticas e período de vigência.
    import DocenciaForm from './DocenciaForm.svelte';
    import InformeForm from './InformeForm.svelte';
    import InformeModalidadeForm from './InformeModalidadeForm.svelte';


    import EspecialidadesForm from './EspecialidadesForm.svelte';
    import CompetenciasForm from './CompetenciasForm.svelte';
    import ContextoForm from './ContextoForm.svelte';
    import ProgramacaoForm from './ProgramacaoForm.svelte';
    // Listas das seções Cadastrados: a lista de cada etapa saiu do fim do
    // formulário Novo e vive na seção do drawer (§13).
    import ListaProgramacao from './ListaProgramacao.svelte';
    import ListaDocencias from './ListaDocencias.svelte';
    import ListaMetodologias from './ListaMetodologias.svelte';
    import ListaModalidadesCompetencia from './ListaModalidadesCompetencia.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import ListaModalidadesInforme from './ListaModalidadesInforme.svelte';
    import ListaPublicacoes from './ListaPublicacoes.svelte';
    import ListaModalidadesPublicacao from './ListaModalidadesPublicacao.svelte';
    import ListaPresencas from './ListaPresencas.svelte';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import PublicacaoModalidadeForm from './PublicacaoModalidadeForm.svelte';
    import PublicacaoForm from './PublicacaoForm.svelte';
    import ListaPresencaForm, { type ListaPresencaEdicao } from './ListaPresencaForm.svelte';
    // Diário de instrução: a lista de presença com fatos observados por discente.
    import Autorizacoes from './Autorizacoes.svelte';
    import PlanoAprendizagem from './PlanoAprendizagem.svelte';
    // Explorador de competências: grafo curricular da Gestão curricular (saiu do Relatório).
    import ExploradorFormacao from '../relatorios/ExploradorFormacao.svelte';
    // Relatório de curso: o relatório curricular visual (saiu do relatório de cursos).
    import RelatorioCursoGestao from '../curricular/RelatorioCursoGestao.svelte';
    // Perfil discente: leitura estado × traço por função cognitiva (saiu do Relatório).
    import PerfilDiscenteGestao from '../curricular/PerfilDiscenteGestao.svelte';
import DiarioForm from './DiarioForm.svelte';
    import RotinaForm from './RotinaForm.svelte';
    import ListaRotinas from './ListaRotinas.svelte';
    import ListaDiariosPlano from './ListaDiariosPlano.svelte';
    import DetalheRotinaDrawer from './DetalheRotina.svelte';
    import type { DetalheRotina, RotinaResumo } from '../lib/types';
    import DetalheMetodologia from './DetalheMetodologia.svelte';
    import DetalheCompetenciaModalidade from './DetalheCompetenciaModalidade.svelte';
    import ClassificadorItens from './ClassificadorItens.svelte';
    import UploadRelacoes from './UploadRelacoes.svelte';
    // Gestão curricular: as telas de unidades, currículo e cursos entraram no
    // mesmo drawer da Gestão (a seção própria e o seu bundle foram removidos).
    import UnidadesForm from '../curricular/UnidadesForm.svelte';
    import ListaUnidades from '../curricular/ListaUnidades.svelte';
    import DetalheUnidade from '../curricular/DetalheUnidade.svelte';
    import CurriculosForm from '../curricular/CurriculosForm.svelte';
    import ListaCurriculos from '../curricular/ListaCurriculos.svelte';
    import DetalheCurriculo from '../curricular/DetalheCurriculo.svelte';
    import ProjetosForm from '../curricular/ProjetosForm.svelte';
    import ListaProjetos from '../curricular/ListaProjetos.svelte';
    import DetalheProjeto from '../curricular/DetalheProjeto.svelte';
    import CursosForm from '../curricular/CursosForm.svelte';
    import ListaCursos from '../curricular/ListaCursos.svelte';
    import DetalheCurso from '../curricular/DetalheCurso.svelte';
    // Grade curricular do curso: curso → projeto → currículo herdados.
    import GradeCurricular from '../curricular/GradeCurricular.svelte';
    import DesignUnidades from '../curricular/DesignUnidades.svelte';
    import DesignCurriculo from '../curricular/DesignCurriculo.svelte';
    import ArquivoUnidades from '../curricular/ArquivoUnidades.svelte';
    import AvaliacaoAprendizagem from '../curricular/AvaliacaoAprendizagem.svelte';
    import LivroDigital from '../curricular/LivroDigital.svelte';
    import { CSV_CURSOS, CSV_CURRICULO } from '../curricular/types';
    import type {
        EntidadeCurriculo,
        EntidadeCursoAcademico,
        EntidadeProjeto,
        EntidadeUnidade,
        RegistroCurriculo,
        RegistroCursoAcademico,
        RegistroPedagogico,
        RegistroProjeto,
        RegistroUnidade,
    } from '../curricular/types';
    import ToastStack from '../lib/ToastStack.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import { dica } from '../lib/dica';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import type { DadosDetalhe, EntidadeDiario, DetalheProgramacao, DetalhePublicacao, InformeResumo, EntidadeCompetencia, EntidadeCsv, EntidadeEspecialidade, EntidadeEstrutura, EntidadeInforme, EntidadeListaPresenca, EntidadeProgramacao, EntidadePublicacao, Docencia, ItemEstrutura, Metodologia, ModalidadeChecklistInforme, ModalidadeInforme, Registro, RegistroCompetencia, RegistroEspecialidade, RegistroEstrutura, RegistroContexto, CategoriaLegenda, RegistroLegenda, RegistroProgramacao, TipoCadastro, TipoFluxo } from '../lib/types';
    import PerfilAcesso from '../lib/PerfilAcesso.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { dataHora } from '../lib/datas';

    // A etapa é compartilhada entre o formulário, a lista e o upload de cada fluxo.
    type PassoFluxo = TipoCadastro | Passo | EntidadeInforme | EntidadeEspecialidade
        | EntidadeCompetencia | EntidadeProgramacao | EntidadePublicacao
        | EntidadeListaPresenca | EntidadeDiario | EntidadeCurriculo | EntidadeProjeto | EntidadeCursoAcademico
        | EntidadeUnidade | PassoLegenda | 'metodologia' | 'competencia_modalidade' | 'configuracao_cognitiva'
        | 'caracteristica_social' | 'perfil_social' | 'rotina_modalidade'
        | 'diario_modalidade' | 'lista_modalidade' | 'docencia' | 'rotina';
    /**
     * Etapa da legenda no atalho da modalidade de fluxo, separada da modalidade de fluxo
     * (`tipo`) e da modalidade de check-list.
     */
    type PassoLegenda = 'legenda' | 'categoria';
    type ItemPasso = { valor: PassoFluxo; rotulo: string };
    /** Fluxos de gestão curricular, com as suas próprias etapas. */
    type FluxoCurricular = 'unidades' | 'curriculos' | 'cursos' | 'avaliacao';
    type EtapaCurricular = EntidadeUnidade | EntidadeCurriculo | EntidadeProjeto | EntidadeCursoAcademico;
    /** Fluxo aberto no drawer: um por atalho da tela. */
    type Fluxo = 'grupos' | 'estrutura' | 'informe' | 'informefluxo' | 'especialidade'
        | 'competencia' | 'programacao' | 'publicacao' | 'listapresenca' | 'diario' | 'rotina' | 'metodologia' | 'livro'
        | 'classificador'
        | 'competencia_modalidade'
        | 'configuracao_cognitiva'
        | 'caracteristica_social'
        | 'perfil_social'
        | 'rotina_modalidade'
        | 'lista_modalidade'
        | 'docencia'
        | FluxoCurricular;
    // Grupos, turmas e subturmas têm um atalho próprio cada um: o drawer abre já
    // no tipo escolhido, com uma etapa só (a de cadastro).
    type Modo = Fluxo | 'autorizacoes' | 'plano' | 'explorador' | 'relatorio_curso' | 'perfil_discente' | 'grupo' | 'turma' | 'subturma'
        | 'setor' | 'ocupacao' | 'contexto' | 'quadro' | 'certificacao'
        | 'perfil' | 'funcao_cognitiva' | 'tipo' | 'checklist' | 'categoria' | 'legenda' | 'acao'
        | 'legenda_categoria'
        // Cursos e projetos pedagógicos: um atalho por cadastro, cada um abrindo o
        // mesmo fluxo na etapa única dele.
        | 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo'
        // Modalidade de formulário e de aviso: atalho próprio, sem o envio do registro.
        | 'informemodalidade' | 'publicacaomodalidade'
        // Agenda e modalidade de horário: os cadastros de apoio da programação,
        // cada um com atalho próprio.
        | 'agenda' | 'horariomodalidade'
        // Ementa e Conteúdo curricular: atalhos próprios que abrem o
        // fluxo de unidades na etapa única do cadastro.
        | 'ementa' | 'conteudo'
        // Currículo: um atalho por cadastro, cada um abrindo o fluxo do currículo
        // na etapa única dele. O prefixo evita colisão com 'avaliacao' (o fluxo
        // do Livro de notas) e com os demais atalhos.
        | 'curr_modulo' | 'curr_periodo' | 'curr_campo' | 'curr_curriculo'
        | 'curr_avaliacao_tipo' | 'livro';

    /**
     * Fluxos que abrem direto na página: todos os atalhos da home da Gestão —
     * cadastros, serviços e currículo. O drawer fixo fica só nos modos
     * internos/legados.
     */
    const MODOS_NA_PAGINA: ReadonlySet<Modo> = new Set<Modo>([
        'grupo', 'turma', 'subturma',
        'setor', 'ocupacao', 'contexto',
        'quadro', 'especialidade', 'certificacao',
        'competencia', 'perfil', 'funcao_cognitiva', 'competencia_modalidade', 'configuracao_cognitiva',
        'caracteristica_social', 'perfil_social', 'rotina_modalidade',
        'lista_modalidade',
        'tipo', 'checklist', 'legenda', 'legenda_categoria',
        'metodologia', 'docencia', 'autorizacoes', 'plano', 'explorador', 'relatorio_curso', 'perfil_discente',
        'informemodalidade', 'publicacaomodalidade',
        'agenda', 'horariomodalidade',
        'programacao', 'listapresenca', 'diario', 'rotina',
        // Serviços de envio: Formulário e Aviso.
        'informe', 'publicacao',
        // Gestão curricular: unidades, currículo, cursos e projetos.
        'curr_modulo', 'curr_periodo', 'curr_campo', 'unidades', 'ementa', 'conteudo',
        'livro', 'classificador', 'avaliacao', 'curr_avaliacao_tipo',
        'curr_curriculo', 'curso_tipo', 'curso', 'projeto',
    ]);

    // Cada atalho do fluxo de unidades abre o drawer na etapa única do seu
    // cadastro (§12): a Unidade didática, a Ementa e o Conteúdo curricular têm
    // atalho próprio, sem o seletor de etapas do fluxo inteiro.
    let unidadeSomente = $state(false);
    /** A Ementa abre o fluxo de unidades só na etapa da ementa (§12). */
    let ementaSomente = $state(false);
    /** Os atalhos do currículo abrem o fluxo só na etapa do seu cadastro (§12). */
    let curriculoSomente = $state(false);
    // Campo curricular é um atalho de etapa única dentro do fluxo de currículo:
    // ele não tem mapa, então o Design sai do sidebar só nesse atalho.
    let campoCurricularSomente = $state(false);
    /** O Conteúdo curricular abre o fluxo de unidades só na etapa dele. */
    let conteudoSomente = $state(false);

    let { config }: { config: ConfigApp } = $props();

    /**
     * Sem `view` a tela abre restrita: só a seção Acesso dos cinco fluxos de
     * envio (§15), sem sidebar de cadastro nem etapas.
     */
    let podeVer = $derived(config.podeVer !== false);

    let drawerAberto = $state(false);
    // Grupo Cadastros: o fluxo abre na própria página, no fluxo normal do
    // documento, em vez do drawer fixo (§12). Serviços e Currículo seguem no
    // drawer.
    let naPagina = $state(false);
    let painel: HTMLElement | null = $state(null);
    // Gatilho guardado para devolver o foco ao fechar (AGENTS.md §12).
    let gatilho: HTMLElement | null = null;
    let toasts: ReturnType<typeof ToastStack> | undefined = $state();
    // Tipo ativo do formulário e da lista: a etapa é o contexto de Cadastrados (§13).
    let tipoAtivo = $state<TipoCadastro>('grupo');
    let registroEditando = $state<Registro | null>(null);
    // Contador de mudanças nos cadastros: cada salvar, editar ou excluir incrementa,
    // e a lista de Cadastrados recarrega ao vê-lo mudar.
    let versaoCadastros = $state(0);
    // Gestão restrita (§15): sem manage a home mostra só os serviços do Acesso —
    // os três de quem tem designação em vigor (informe, lista de presença e diário)
    // ou só o informe. Lista vazia = gestão completa.
    let acessosGestao = $derived<string[]>(
        Array.isArray(config.acessosGestao) ? (config.acessosGestao as string[]) : [],
    );
    let gestaoRestrita = $derived(acessosGestao.length > 0);

    /**
     * Serviço liberado na home: na gestão completa, os que a matriz liberar; na
     * gestão restrita, só os que ela também liberou para o Acesso (§15).
     */
    function permiteAcesso(modo: string): boolean {
        return (!gestaoRestrita || acessosGestao.includes(modo)) && podeFluxo(modo);
    }

    // Perfil de acesso exibido no card do topo (§15). O usuário pode acumular
    // perfis (docente e técnico acadêmico, por exemplo) e o card mostra todos.
    let perfilAcesso = $derived(String(config.perfilAcesso ?? 'comum'));
    // `ConfigApp` é indexada por `unknown`: o cast passa por lá para ler a lista.
    type ConfigComPerfis = { perfisAcesso?: string[] };
    let perfisAcesso = $derived(
        Array.isArray((config as unknown as ConfigComPerfis).perfisAcesso)
            && ((config as unknown as ConfigComPerfis).perfisAcesso ?? []).length > 0
            ? (config as unknown as { perfisAcesso: string[] }).perfisAcesso
            : [perfilAcesso],
    );
    /**
     * Resultado da última validação da cadeia de auditoria, gravado pela tarefa
     * agendada (ou pelo CLI). A página não varre a trilha: só quem tem `manage`
     * recebe o resultado (GA-09).
     */
    type ResultadoAuditoria = {
        ok: boolean;
        total: number;
        totalquebras: number;
        semchave: boolean;
        verificadaem: number;
    };
    let resultadoAuditoria = $derived(
        ((config as unknown as { auditoria?: ResultadoAuditoria | null }).auditoria) ?? null,
    );
    let auditoriaQuebrada = $derived(resultadoAuditoria !== null && resultadoAuditoria.ok === false);
    // Detalhe somente leitura elevado ao App: continua aberto quando o drawer esquerdo fecha,
    // porque não é mais descendente do bloco {#if drawerAberto} (§12).
    let alvoDetalhe = $state<(DadosDetalhe & { gatilho: HTMLElement | null }) | null>(null);
    // Fluxo da estrutura organizacional: setor, ocupação, ação e contexto
    // ocupacional, em painel próprio no drawer.
    let estruturaAberta = $state(false);
    // Registro da estrutura em edição; o formulário recebe a entidade e os campos completos.
    let estruturaEditando = $state<RegistroEstrutura | null>(null);
    // Contexto ocupacional em edição: tem formulário próprio no mesmo drawer.
    let contextoEditando = $state<RegistroContexto | null>(null);
    // Passo da estrutura (Setor, Ocupação, Ação ou Contexto): define qual tela e
    // qual lista aparecem em Cadastrados.
    let passoEstrutura = $state<Passo>('setor');
    // Fluxo de informes: tipo, modalidade de check-list e informe, no mesmo drawer.
    let informeAberto = $state(false);
    let etapaInforme = $state<EntidadeInforme>('informe');
    // Atalho "Modalidade de fluxo, check-list, legenda e ações": a modalidade de fluxo, a modalidade
    // de check-list e a legenda, separados do Informe (que ficou com a etapa
    // Informe).
    let informeFluxoAberto = $state(false);
    let etapaInformeFluxo = $state<'tipo' | 'modalidade' | 'categoria' | 'legenda' | 'acao'>('tipo');
    // A etapa Ação usa o EstruturaForm, que recebe o passo por bind.
    let passoAcao = $state<Passo>('acao');
    // Legenda em edição, vinda da lista de Cadastrados.
    let legendaEditando = $state<RegistroLegenda | null>(null);
    // Modalidade de legenda em edição, vinda da lista de Cadastrados.
    let categoriaLegendaEditando = $state<CategoriaLegenda | null>(null);
    // Modalidade de fluxo em edição: o formulário abre já preenchido com a fila.
    let informeTipoEditando = $state<TipoFluxo | null>(null);
    // Informe em edição, vindo da lista de Cadastrados.
    let informeEditando = $state<InformeResumo | null>(null);
    // Modalidade de check-list do informe em edição, vindo da lista de Cadastrados.
    let informeModalidadeEditando = $state<ModalidadeChecklistInforme | null>(null);
    // Modalidade de informe (áreas de texto) em edição, vindo da lista do Informe.
    let informeModalidadeTextoEditando = $state<ModalidadeInforme | null>(null);
    // Fluxo de especialidades: quadro e especialidade, no mesmo drawer.
    let especialidadeAberta = $state(false);
    let passoEspecialidade = $state<EntidadeEspecialidade>('quadro');
    // Quadro ou especialidade em edição: o formulário abre já preenchido.
    let especialidadeEditando = $state<RegistroEspecialidade | null>(null);
    // Fluxo de competências, perfis e funções cognitivas: competência, perfil,
    // tipo de função e função cognitiva, no mesmo drawer.
    let competenciaAberta = $state(false);
    let etapaCompetencia = $state<EntidadeCompetencia>('competencia');
    // Tipo, competência ou perfil em edição: o formulário abre já preenchido.
    let competenciaEditando = $state<RegistroCompetencia | null>(null);
    // Fluxo de programação: agenda, modalidade de horário e programação.
    let programacaoAberta = $state(false);
    let etapaProgramacao = $state<EntidadeProgramacao>('agenda');
    // Registro da programação em edição: a agenda ou a modalidade vem da lista e a
    // programação vem completa do detalhe, com dias e eventos.
    let programacaoEditando = $state<RegistroProgramacao | DetalheProgramacao | null>(null);
    // Fluxo de avisos: tipo, modalidade e aviso, no mesmo drawer.
    let publicacaoAberta = $state(false);
    let etapaPublicacao = $state<EntidadePublicacao>('modalidade');
    // Tipo ou modalidade de aviso em edição: o formulário abre já preenchido.
    let publicacaoEditando = $state<DetalhePublicacao | null>(null);
    // Fluxo de listas de presença: etapa única. O tipo é uma modalidade de fluxo,
    // escolhida no próprio formulário da lista.
    let listaPresencaAberta = $state(false);
    let etapaListaPresenca = $state<EntidadeListaPresenca>('lista');
    // Fluxo do diário de instrução: uma etapa, com os fatos observados por discente.
    let diarioAberto = $state(false);
    // Diário carregado pela lista de Cadastrados: o formulário abre em edição.
    // Lista de presença cadastrada aberta no formulário (só a gestão).
    let listaPresencaEditando = $state<ListaPresencaEdicao | null>(null);
    // Link direto `gestao.php?abrir=diario|listapresenca&eventoid=N` (formato de curso
    // Moderno): o diário ou a lista nova abre com o evento já escolhido na matriz.
    // Consumido uma vez.
    type EventoInicialDiario = { eventoid: number; agendaid: number; data: string };
    let diarioEventoInicial = $state<EventoInicialDiario | null>(null);
    let listaEventoInicial = $state<EventoInicialDiario | null>(null);
    // Link direto `gestao.php?abrir=plano&unidadeid=N` (atalho do diário de
    // aprendizagem): o Cronograma de aprendizagem abre na unidade didática pedida.
    let planoUnidadeInicial = $state(0);
    // Explorador de competências: aberto pelo atalho da Gestão curricular ou pelo botão
    // do Cronograma (`?abrir=explorador`, com os filtros já marcados; consumidos uma vez).
    let exploradorAberto = $state(false);
    let exploradorFiltros = $state<Record<string, number[]> | null>(null);
    /** O usuário lê o Explorador: a página manda a URL só nesse caso. */
    let podeExplorador = $derived(Boolean((config as unknown as { exploradorUrl?: string }).exploradorUrl));
    // Relatório de curso (Gestão curricular, abaixo de Curso): só para quem lê o
    // relatório de curso (gestão ou `rel_curso`; a página decide em `podeRelatorioCurso`).
    let relatorioCursoAberto = $state(false);
    // Perfil discente (Gestão curricular, abaixo do Explorador): só para quem lê o
    // relatório Perfil discente (a página decide em `podePerfilDiscente`).
    let perfilDiscenteAberto = $state(false);
    let podePerfilDiscente = $derived((config as unknown as { podePerfilDiscente?: boolean }).podePerfilDiscente === true);
    let podeRelatorioCurso = $derived((config as unknown as { podeRelatorioCurso?: boolean }).podeRelatorioCurso === true);
    // Eventos do atalho "Montar plano" da Programação: a Edição abre marcando-os.
    let planoEventosIniciais = $state<number[]>([]);
    // Diário aberto no detalhe somente leitura, elevado ao App como o curricular.
    // Diário de rotina: a mesma forma do diário de instrução (Novo com a lista
    // embutida, edição pela lista e detalhe elevado ao App).
    let rotinaAberta = $state(false);
    let rotinaEditando = $state<DetalheRotina | null>(null);
    let detalheRotina = $state<{ registro: RotinaResumo; gatilho: HTMLElement | null } | null>(null);
    // Fluxo da nova metodologia didática: cadastro simples, com a lista no fim
    // do próprio formulário.
    let metodologiaAberta = $state(false);
    // Gestão de conteúdo: importação ODT, visualização e relação com conteúdos.
    let livroAberto = $state(false);
    // Fluxo do cadastro de designação: usuário, unidades didáticas e vigência.
    let docenciaAberta = $state(false);
    // Autorizações: matriz de visibilidade dos botões por perfil.
    let autorizacoesAberta = $state(false);
    // Cronograma de aprendizagem: leitura dos planos do próprio discente.
    let planoAberto = $state(false);
    let docenciaEditando = $state<Docencia | null>(null);
    // Metodologia em edição, vinda da lista embutida.
    let metodologiaEditando = $state<Metodologia | null>(null);
    // Metodologia no detalhe somente leitura, elevada ao App como o diário.
    let detalheMetodologia = $state<{ registro: Pick<Metodologia, 'id' | 'title'>; gatilho: HTMLElement | null } | null>(null);
    // O modal do diário de instrução mantém o detalhe da metodologia dentro do
    // <dialog> (top layer); com ele fechado, o drawer fica no root da página.
    let diarioModalAberto = $state(false);
    // Modalidade de competência: cadastro de apoio das competências, etapa única.
    let competenciaModalidadeAberta = $state(false);
    // Modalidade de diário de rotina: modalidade de fluxo, check-list e perfis (§11).
    let rotinaModalidadeAberta = $state(false);
    let rotinaModalidadeEditando = $state<ModalidadeRotina | null>(null);
    // Modalidade de diário de instrução: o mesmo cadastro, herdado pelo diário de instrução.
    // Modalidade de lista de presença: o mesmo cadastro, herdado pela lista de presença.
    let listaModalidadeAberta = $state(false);
    let listaModalidadeEditando = $state<ModalidadeDiario | null>(null);
    let competenciaModalidadeEditando = $state<CompetenciaModalidade | null>(null);
    // Configuração cognitiva: arquétipo de perfil (funções cognitivas com pesos).
    let configuracaoCognitivaAberta = $state(false);
    let configuracaoCognitivaEditando = $state<ConfiguracaoCognitiva | null>(null);
    // Característica social: avaliada pelos formulários do tipo Enquete.
    let caracteristicaSocialAberta = $state(false);
    let caracteristicaSocialEditando = $state<CaracteristicaSocial | null>(null);
    let detalheCaracteristicaSocial = $state<{ registro: CaracteristicaSocial; gatilho: HTMLElement | null } | null>(null);
    // Perfil social: arquétipo com características sociais e pesos.
    let perfilSocialAberto = $state(false);
    let perfilSocialEditando = $state<PerfilSocial | null>(null);
    let detalheCompetenciaModalidade = $state<{ registro: CompetenciaModalidade; gatilho: HTMLElement | null } | null>(null);
    // Itens avaliativos: o classificador de questões e o upload em massa das
    // relações, num drawer só, sem etapas (§12).
    let itensAberto = $state(false);
    let itensSecao = $state<'classificador' | 'upload'>('classificador');
    // Fluxo curricular: um dos quatro atalhos; null quando o drawer abriu outro fluxo.
    let fluxoCurricular = $state<FluxoCurricular | null>(null);
    let etapaCurricular = $state<EtapaCurricular>('unidade');
    // Categoria escolhida no formulário da unidade didática: o projeto didático
    // tem a sua própria lista de cadastrados ("Projetos didáticos cadastrados").
    let tipoUnidadeForm = $state('');
    // Registro curricular em edição (tipo, unidade, ementa, currículo, curso...).
    let curricularEditando = $state<RegistroPedagogico | null>(null);
    // Detalhe curricular: a seção tem telas de detalhe próprias, com o foco de retorno.
    let detalheCurricular = $state<{ registro: RegistroPedagogico; gatilho: HTMLElement | null } | null>(null);

    // Sidebar de ícones (§12): cada item tem nome em aria-label e tooltip em data-dica.
    type Secao = 'novo' | 'cadastrados' | 'upload' | 'design' | 'arquivo' | 'grade';
    let secaoAtiva = $state<Secao>('novo');
    const itensMenu: { valor: Secao; rotulo: string }[] = [
        { valor: 'novo', rotulo: 'Novo' },
        // A lista de cadastrados é embutida no fim do Novo (§13): o menu não tem
        // item próprio e a seção Cadastrados não existe em nenhum fluxo.
        // Grade curricular: aparece só no atalho Curso, depois do Novo.
        { valor: 'grade', rotulo: 'Grade curricular' },
        { valor: 'upload', rotulo: 'Upload em massa' },
        // Seções da gestão curricular: o mapa (Design) e a importação do ODT da
        // unidade didática (Arquivo) existem só no fluxo de unidades.
        { valor: 'design', rotulo: 'Design' },
        { valor: 'arquivo', rotulo: 'Arquivo' },
        // A seção Acesso saiu de todos os fluxos: quem só envia abre o próprio Novo.
    ];

    // Etapas de cada fluxo: o shell do drawer é a fonte única, para persistirem
    // em Novo, Cadastrados e Upload em massa (AGENTS.md §12 e §13).
    const passosGrupos: ItemPasso[] = [
        { valor: 'grupo', rotulo: 'Grupo' },
        { valor: 'turma', rotulo: 'Turma' },
        { valor: 'subturma', rotulo: 'Subturma' },
    ];
    // Cada atalho da estrutura abre uma etapa única: sem seletor de etapas (§13).
    const ROTULOS_INFORME: Record<string, string> = {
        modalidade: 'Modalidade de formulário',
        informe: 'Formulário',
    };
    let passosInforme: ItemPasso[] = $derived([
        { valor: etapaInforme, rotulo: ROTULOS_INFORME[etapaInforme] ?? 'Formulário' },
    ]);
    // Agenda, modalidade de horário e a programação da agenda têm atalho próprio,
    // cada um com a sua etapa única — sem seletor de etapas (§13).
    const ROTULOS_PROGRAMACAO: Record<string, string> = {
        agenda: 'Agenda',
        modalidade: 'Modalidade de horário',
        programacao: 'Programação',
    };
    let passosProgramacao: ItemPasso[] = $derived([
        {
            valor: etapaProgramacao,
            rotulo: ROTULOS_PROGRAMACAO[etapaProgramacao] ?? 'Programação',
        },
    ]);
    // Título da seção Cadastrados da programação: cada atalho (Agenda, Modalidade
    // de horário e Edição de programação) tem a lista da sua etapa, e o título do
    // drawer acompanha a etapa aberta.
    const CADASTRADOS_PROGRAMACAO: Record<EntidadeProgramacao, string> = {
        agenda: 'Agendas cadastradas',
        modalidade: 'Modalidades de horário cadastradas',
        programacao: 'Programações cadastradas',
    };
    // O aviso não tem etapa de tipo: a modalidade escolhe uma modalidade de fluxo,
    // que define a fila de tarefas. A modalidade e o envio têm atalho próprio.
    const ROTULOS_PUBLICACAO: Record<EntidadePublicacao, string> = {
        modalidade: 'Modalidade de aviso',
        publicacao: 'Aviso',
    };
    let passosPublicacao: ItemPasso[] = $derived([
        { valor: etapaPublicacao, rotulo: ROTULOS_PUBLICACAO[etapaPublicacao] ?? 'Aviso' },
    ]);
    // O fluxo de unidades tem as três etapas do currículo: Unidade didática,
    // Ementa e Conteúdo curricular. Os atalhos próprios de Ementa e de Conteúdo
    // curricular abrem o mesmo fluxo na etapa única do seu cadastro
    // (`ementaSomente`/`conteudoSomente`), como os atalhos do currículo.
    const passosUnidades: ItemPasso[] = [
        { valor: 'unidade', rotulo: 'Unidade didática' },
        { valor: 'ementa', rotulo: 'Ementa' },
        { valor: 'elemento', rotulo: 'Conteúdo curricular' },
    ];
    const passosCurriculos: ItemPasso[] = [
        { valor: 'modulo', rotulo: 'Módulo' },
        { valor: 'periodo', rotulo: 'Período' },
        { valor: 'campo_curricular', rotulo: 'Campo curricular' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'avaliacao_tipo', rotulo: 'Modalidade de avaliação' },
    ];
    // Rótulos do fluxo de unidades: mapas em vez de cadeia de ternários, como nos
    // demais fluxos. O título muda por etapa e por seção (Novo x Cadastrados).
    const CADASTRADOS_UNIDADES: Record<EntidadeUnidade, string> = {
        unidade: 'Unidades didáticas cadastradas',
        ementa: 'Ementas cadastradas',
        elemento: 'Conteúdos curriculares cadastrados',
    };
    const NOVO_UNIDADES: Record<EntidadeUnidade, string> = {
        unidade: 'Unidade didática',
        ementa: 'Ementa',
        elemento: 'Conteúdo curricular',
    };
    const NOMES_DESIGN: Record<FluxoCurricular, string> = {
        unidades: 'unidade didática',
        curriculos: 'currículo',
        cursos: 'cursos e projetos pedagógicos',
        avaliacao: 'livro de notas',
    };
    // Cursos e projetos pedagógicos têm um atalho por cadastro: o título do drawer
    // e a etapa única seguem o cadastro do atalho aberto.
    const NOVO_CURSOS: Record<EntidadeCursoAcademico, string> = {
        curso_tipo: 'Modalidade de curso',
        curso: 'Curso',
        projeto: 'Projeto pedagógico de curso',
        curso_vinculo: 'Vínculo de curso',
    };
    const NOMES_CURRICULOS: Record<EntidadeCurriculo, string> = {
        modulo: 'módulo',
        periodo: 'período',
        campo_curricular: 'campo curricular',
        curriculo: 'currículo',
        vinculo: 'vínculos do currículo',
        avaliacao_tipo: 'modalidade de avaliação',
        avaliacao: 'avaliação da aprendizagem',
    };
    // Título do drawer nos atalhos por cadastro do currículo (Módulo, Novo
    // período, ...), como NOVO_CURSOS faz nos cursos.
    const NOVO_CURRICULOS: Partial<Record<EntidadeCurriculo, string>> = {
        modulo: 'Módulo',
        periodo: 'Período',
        campo_curricular: 'Campo curricular',
        curriculo: 'Currículo',
        // O vínculo não tem etapa própria: ele é montado no formulário do
        // currículo, com o currículo em criação (AGENTS.md §16).
        avaliacao_tipo: 'Modalidade de avaliação',
        avaliacao: 'Avaliação da aprendizagem',
    };

    // Grupos, turmas e subturmas não têm seletor de etapas: cada atalho abre o
    // formulário único do seu cadastro e a etapa não é escolha da tela.

    let fluxo: Fluxo = $derived(
        itensAberto ? 'classificador'
            : fluxoCurricular ?? (
            docenciaAberta ? 'docencia'
                : competenciaModalidadeAberta ? 'competencia_modalidade'
                : configuracaoCognitivaAberta ? 'configuracao_cognitiva'
                : caracteristicaSocialAberta ? 'caracteristica_social'
                : perfilSocialAberto ? 'perfil_social'
                : rotinaModalidadeAberta ? 'rotina_modalidade'
                : listaModalidadeAberta ? 'lista_modalidade'
                : livroAberto ? 'livro'
                : metodologiaAberta ? 'metodologia'
                : diarioAberto ? 'diario'
                : rotinaAberta ? 'rotina'
                    : listaPresencaAberta ? 'listapresenca'
                    : publicacaoAberta ? 'publicacao'
                    : programacaoAberta ? 'programacao'
                        : informeFluxoAberto ? 'informefluxo'
                            : informeAberto ? 'informe'
                                : estruturaAberta ? 'estrutura'
                                    : especialidadeAberta ? 'especialidade'
                                        : competenciaAberta ? 'competencia' : 'grupos'),
    );
    // Cabeçalho do fluxo na página (padrão do formato de curso Moderno): os
    // formulários de cadastro (CadastroModerno e o de grupo/turma/subturma) se
    // registram com o id do título e mostram o Voltar no próprio cabeçalho; com
    // registro, o App não imprime o sys-painel-cabecalho (cabecalhoFluxo.ts).
    let titulosFormulario = $state<string[]>([]);
    fornecerCabecalhoFluxo({
        get voltar() {
            return naPagina ? () => void fechar() : null;
        },
        registrar(idTitulo: string) {
            titulosFormulario = [...titulosFormulario, idTitulo];
            return () => {
                const indice = titulosFormulario.lastIndexOf(idTitulo);
                if (indice >= 0) {
                    titulosFormulario = titulosFormulario.filter((_, i) => i !== indice);
                }
            };
        },
    });
    /** Id do título do formulário quando o cabeçalho do fluxo não é impresso. */
    let tituloDoFormulario = $derived(naPagina ? (titulosFormulario.at(-1) ?? '') : '');
    // Só os fluxos com mais de uma etapa têm seletor: os atalhos de etapa única
    // (grupos, cadastros de base, serviços, cursos, avaliação e itens) devolvem vazio.
    let passos: ItemPasso[] = $derived(
        fluxoCurricular === 'unidades'
            ? (unidadeSomente || ementaSomente || conteudoSomente
                ? passosUnidades.filter((p) => p.valor === etapaCurricular)
                : passosUnidades)
            : fluxoCurricular === 'curriculos'
                ? (curriculoSomente
                    ? passosCurriculos.filter((p) => p.valor === etapaCurricular)
                    : passosCurriculos)
                : fluxo === 'informe' ? passosInforme
                        : fluxo === 'programacao' ? passosProgramacao
                            : fluxo === 'publicacao' ? passosPublicacao : [],
    );
    let passoAtual: PassoFluxo = $derived(
        fluxo === 'docencia' ? 'docencia'
            : fluxo === 'metodologia' ? 'metodologia'
            : fluxo === 'competencia_modalidade' ? 'competencia_modalidade'
            : fluxo === 'configuracao_cognitiva' ? 'configuracao_cognitiva'
            : fluxo === 'caracteristica_social' ? 'caracteristica_social'
            : fluxo === 'perfil_social' ? 'perfil_social'
            : fluxo === 'rotina_modalidade' ? 'rotina_modalidade'
            : fluxo === 'lista_modalidade' ? 'lista_modalidade'
            : fluxo === 'diario' ? 'diario'
            : fluxo === 'rotina' ? 'rotina'
            : fluxoCurricular ? etapaCurricular
            : fluxo === 'listapresenca' ? etapaListaPresenca
                : fluxo === 'publicacao' ? etapaPublicacao
                    : fluxo === 'programacao' ? etapaProgramacao
                        : fluxo === 'informefluxo' ? etapaInformeFluxo
                            : fluxo === 'informe' ? etapaInforme
                                : fluxo === 'estrutura' ? passoEstrutura
                                    : fluxo === 'especialidade' ? passoEspecialidade
                                        : fluxo === 'competencia' ? etapaCompetencia : tipoAtivo,
    );
    let indicePasso = $derived(passos.findIndex((p) => p.valor === passoAtual));
    let rotuloEtapas = $derived(
        fluxo === 'metodologia' ? 'Etapa da metodologia didática'
            : fluxo === 'competencia_modalidade' ? 'Etapa da modalidade de competência'
            : fluxo === 'configuracao_cognitiva' ? 'Etapa do perfil cognitivo'
            : fluxo === 'caracteristica_social' ? 'Etapa da característica social'
            : fluxo === 'perfil_social' ? 'Etapa do perfil social'
            : fluxo === 'rotina_modalidade' ? 'Etapa da modalidade de diário de rotina'
            : fluxo === 'lista_modalidade' ? 'Etapa da modalidade de lista de presença'
            : fluxo === 'diario' ? 'Diário de aprendizagem'
            : fluxo === 'rotina' ? 'Etapas do diário de rotina'
            : fluxoCurricular === 'unidades' ? 'Etapas da unidade didática'
            : fluxoCurricular === 'curriculos' ? 'Etapas do currículo'
                : fluxoCurricular === 'cursos' ? 'Etapas de cursos e projetos pedagógicos'
                    : fluxo === 'listapresenca' ? 'Etapas da lista de presença'
                        : fluxo === 'publicacao' ? 'Etapas do aviso'
                            : fluxo === 'programacao' ? 'Etapas da programação'
                                : fluxo === 'informefluxo' ? 'Etapa do cadastro de apoio ao fluxo'
                                    : fluxo === 'informe' ? 'Etapas do formulário'
                                        : fluxo === 'estrutura' ? 'Etapas da estrutura'
                                            : fluxo === 'especialidade' ? 'Etapas da especialidade'
                                                : fluxo === 'competencia' ? 'Etapas de competências, perfis e funções cognitivas' : 'Tipo de cadastro',
    );
    /**
     * Indica se o fluxo imprime a lista de cadastrados no fim do formulário Novo
     * (padrão do Novo grupo, §13) em vez de manter a seção Cadastrados.
     */
    function cadastradosEmbutidos(): boolean {
        // As listas de presença e os diários de instrução cadastrados são da
        // gestão: sem `manage` o card não aparece no fim do formulário Novo (quem
        // só envia vê o formulário).
        if (listaPresencaAberta || diarioAberto || rotinaAberta) {
            return config.podeGerir === true;
        }
        if (publicacaoAberta && etapaPublicacao === 'publicacao') {
            return config.podeGerirPublicacao === true;
        }
        if (programacaoAberta && etapaProgramacao === 'programacao') {
            return config.podeGerirProgramacao === true;
        }
        if (!podeVer || gestaoRestrita) {
            return false;
        }
        return competenciaModalidadeAberta || configuracaoCognitivaAberta || caracteristicaSocialAberta || perfilSocialAberto || rotinaModalidadeAberta || listaModalidadeAberta || docenciaAberta || metodologiaAberta
            || programacaoAberta || diarioAberto || listaPresencaAberta
            || (informeAberto && etapaInforme === 'modalidade') || publicacaoAberta
            || fluxoCurricular === 'unidades' || fluxoCurricular === 'curriculos'
            || fluxoCurricular === 'cursos';
    }

    /** Título da lista embutida no fim do Novo, pela etapa aberta. */
    function rotuloListaEmbutida(): string {
        if (competenciaModalidadeAberta) {
            return 'Modalidades de competência cadastradas';
        }
        if (configuracaoCognitivaAberta) {
            return 'Perfis cognitivos cadastrados';
        }
        if (caracteristicaSocialAberta) {
            return 'Características sociais cadastradas';
        }
        if (perfilSocialAberto) {
            return 'Perfis sociais cadastrados';
        }
        if (rotinaModalidadeAberta) {
            return 'Modalidades de diário de rotina cadastradas';
        }
        if (listaModalidadeAberta) {
            return 'Modalidades de lista de presença cadastradas';
        }
        if (docenciaAberta) {
            return 'Designações cadastradas';
        }
        if (metodologiaAberta) {
            return 'Metodologias didáticas cadastradas';
        }
        if (programacaoAberta) {
            return etapaProgramacao === 'agenda' ? 'Agendas cadastradas'
                : etapaProgramacao === 'modalidade' ? 'Modalidades de horário cadastradas'
                    : 'Programações cadastradas';
        }
        if (rotinaAberta) {
            return 'Diários de rotina cadastrados';
        }
        if (diarioAberto) {
            return 'Diários de aprendizagem cadastrados';
        }
        if (listaPresencaAberta) {
            return 'Listas de presença cadastradas';
        }
        if (informeAberto) {
            return 'Modalidades de formulário cadastradas';
        }
        if (publicacaoAberta) {
            return etapaPublicacao === 'modalidade'
                ? 'Modalidades de aviso cadastradas' : 'Avisos cadastrados';
        }
        if (fluxoCurricular === 'unidades') {
            if (etapaCurricular === 'unidade' && tipoUnidadeForm === 'Projeto didático') {
                return 'Projetos didáticos cadastrados';
            }
            if (etapaCurricular === 'unidade' && tipoUnidadeForm === 'Atividade complementar') {
                return 'Atividades complementares cadastradas';
            }
            if (etapaCurricular === 'unidade' && tipoUnidadeForm === 'Estágio supervisionado') {
                return 'Estágios supervisionados cadastrados';
            }
            return etapaCurricular === 'unidade' ? 'Unidades didáticas cadastradas'
                : etapaCurricular === 'ementa' ? 'Ementas cadastradas'
                    : 'Conteúdos curriculares cadastrados';
        }
        if (fluxoCurricular === 'curriculos') {
            const rotulos: Record<string, string> = {
                modulo: 'Módulos cadastrados',
                periodo: 'Períodos cadastrados',
                campo_curricular: 'Campos curriculares cadastrados',
                curriculo: 'Currículos cadastrados',
                vinculo: 'Vínculos do currículo cadastrados',
                avaliacao_tipo: 'Modalidades de avaliação cadastradas',
                avaliacao: 'Avaliações da aprendizagem cadastradas',
            };
            return rotulos[etapaCurricular] ?? 'Cadastrados';
        }
        const rotulosCursos: Record<string, string> = {
            curso_tipo: 'Modalidades de curso cadastradas',
            curso: 'Cursos cadastrados',
            projeto: 'Projetos pedagógicos cadastrados',
            curso_vinculo: 'Vínculos de curso cadastrados',
        };
        return rotulosCursos[etapaCurricular] ?? 'Cadastrados';
    }

    function tituloCadastrados(): string {
        if (metodologiaAberta) {
            return 'Metodologias didáticas cadastradas';
        }
        if (rotinaAberta) {
            return 'Diários de rotina cadastrados';
        }
        if (listaPresencaAberta) {
            return 'Listas de presença cadastradas';
        }
        if (publicacaoAberta) {
            return etapaPublicacao === 'modalidade'
                ? 'Modalidades de aviso cadastradas'
                : 'Avisos cadastrados';
        }
        if (informeAberto) {
            return etapaInforme === 'modalidade'
                ? 'Modalidades de formulário cadastradas'
                : 'Formulários cadastrados';
        }
        return 'Cadastrados';
    }

    // Título do cabeçalho do drawer: uma função só, para os quatorzes fluxos e as
    // suas seções (antes era uma cadeia de ternários no markup).
    let titulo: string = $derived.by(() => {
        if (itensAberto) {
            return 'Itens avaliativos';
        }
        if (docenciaAberta) {
            return secaoAtiva === 'cadastrados' ? 'Designações cadastradas'
                : secaoAtiva === 'upload' ? 'Upload em massa: Designação' : 'Designação';
        }
        // Serviços de etapa única: a lista ficou na seção Cadastrados.
        if (secaoAtiva === 'cadastrados' && !fluxoCurricular && !programacaoAberta) {
            return tituloCadastrados();
        }
        if (autorizacoesAberta) {
            return 'Autorizações';
        }
        if (planoAberto) {
            return 'Cronograma de aprendizagem';
        }
        if (exploradorAberto) {
            return 'Explorador de competências';
        }
        if (relatorioCursoAberto) {
            return 'Relatório de curso';
        }
        if (perfilDiscenteAberto) {
            return 'Perfil discente';
        }
        if (fluxoCurricular !== null) {
            if (fluxoCurricular === 'avaliacao') {
                // O fluxo tem Novo livro de notas e Upload em massa na sidebar.
                return secaoAtiva === 'upload' ? 'Upload em massa: livro de notas' : 'Novo livro de notas';
            }
            if (secaoAtiva === 'grade') {
                return 'Grade curricular';
            }
            if (secaoAtiva === 'upload') {
                // O título segue o fluxo: o Upload em massa existe em unidades,
                // currículo e cursos, e cada um tem a sua etapa de importação.
                return `Upload em massa: ${NOMES_DESIGN[fluxoCurricular]}`;
            }
            // A seção Design tem etapas próprias: o título não pode seguir a etapa
            // do formulário, que fica escondida nesse modo.
            if (secaoAtiva === 'arquivo') {
                return 'Arquivo: unidade didática';
            }
            if (secaoAtiva === 'design') {
                return `Design: ${NOMES_DESIGN[fluxoCurricular]}`;
            }
            if (fluxoCurricular === 'cursos') {
                // Cada atalho abre o cadastro do seu próprio botão (Nova modalidade de
                // curso, Curso, Projeto pedagógico de curso, Novo vínculo).
                return NOVO_CURSOS[etapaCurricular as EntidadeCursoAcademico] ?? 'Curso';
            }
            if (fluxoCurricular === 'curriculos') {
                const nome = NOMES_CURRICULOS[etapaCurricular as EntidadeCurriculo] ?? '';
                if (curriculoSomente && secaoAtiva !== 'cadastrados') {
                    return NOVO_CURRICULOS[etapaCurricular as EntidadeCurriculo] ?? 'Cadastro';
                }
                if (secaoAtiva === 'cadastrados') {
                    return `Cadastrados: ${nome}`;
                }
                // O título do drawer nomeia o cadastro, sem o "Novo": o mesmo
                // rótulo do atalho e da etapa (§12).
                return `${nome.charAt(0).toUpperCase()}${nome.slice(1)}`;
            }
            const chave = etapaCurricular as EntidadeUnidade;
            return secaoAtiva === 'cadastrados'
                ? (CADASTRADOS_UNIDADES[chave] ?? '')
                : (NOVO_UNIDADES[chave] ?? '');
        }
        return competenciaModalidadeAberta ? 'Modalidade de competência'
            : configuracaoCognitivaAberta
                ? (configuracaoCognitivaEditando ? 'Editar: Perfil cognitivo' : 'Perfil cognitivo')
            : caracteristicaSocialAberta
                ? (caracteristicaSocialEditando ? 'Editar: Característica social' : 'Característica social')
            : perfilSocialAberto
                ? (perfilSocialEditando ? 'Editar: Perfil social' : 'Perfil social')
            : rotinaModalidadeAberta
                ? (rotinaModalidadeEditando ? 'Editar: Modalidade de diário de rotina' : 'Modalidade de diário de rotina')
            : listaModalidadeAberta
                ? (listaModalidadeEditando ? 'Editar: Modalidade de lista de presença' : 'Modalidade de lista de presença')
            : livroAberto ? 'Gestão de conteúdo'
            : metodologiaAberta ? 'Metodologia didática'
            : diarioAberto ? 'Diário de aprendizagem'
            : rotinaAberta ? (secaoAtiva === 'upload' ? 'Upload em massa: Diário de rotina' : 'Diário de rotina')
            : listaPresencaAberta ? 'Lista de presença'
            : publicacaoAberta ? (etapaPublicacao === 'modalidade'
                // A primeira etapa cadastra a modalidade, não o aviso: o título
                // acompanha o formulário.
                ? (publicacaoEditando ? 'Editar: Modalidade de aviso' : 'Modalidade de aviso')
                : 'Aviso')
                : programacaoAberta ? (secaoAtiva === 'cadastrados'
                        ? (CADASTRADOS_PROGRAMACAO[etapaProgramacao] ?? 'Cadastrados')
                    : etapaProgramacao === 'agenda' ? 'Agenda'
                        : etapaProgramacao === 'modalidade' ? 'Modalidade de horário'
                            : 'Programação')
                    : informeFluxoAberto ? (etapaInformeFluxo === 'modalidade' ? 'Modalidade de check-list'
                        : etapaInformeFluxo === 'categoria' ? 'Modalidade de legenda'
                        : etapaInformeFluxo === 'legenda' ? 'Legenda'
                            : etapaInformeFluxo === 'acao' ? 'Ação' : 'Modalidade de fluxo')
                    : informeAberto
                        // As duas etapas levam os cadastrados no fim do próprio
                        // formulário: o título é sempre o do Novo/Editar.
                        ? (etapaInforme === 'modalidade'
                            ? (informeModalidadeTextoEditando ? 'Editar: Modalidade de formulário' : 'Modalidade de formulário')
                            : (informeEditando ? 'Editar formulário' : 'Formulário'))
                            : estruturaAberta ? (passoEstrutura === 'ocupacao' ? 'Ocupação'
                                : passoEstrutura === 'contexto' ? 'Contexto ocupacional' : 'Setor')
                                : especialidadeAberta ? (passoEspecialidade === 'especialidade' ? 'Especialidade'
                                    : passoEspecialidade === 'certificacao' ? 'Certificação' : 'Quadro')
                                    : competenciaAberta ? (etapaCompetencia === 'perfil' ? 'Perfil por competências'
                                        : etapaCompetencia === 'funcao_cognitiva' ? 'Função cognitiva' : 'Competência')
                                        : tipoAtivo === 'turma' ? 'Turma'
                                            : tipoAtivo === 'subturma' ? 'Subturma' : 'Grupo';
    });
    // Upload em massa existe para todas as etapas; as entidades cujo nome da etapa
    // difere do nome da entidade CSV são mapeadas aqui. Currículo e cursos usam o
    // mapa compartilhado com as listas, para o arquivo e o botão não divergirem.
    let passoUpload: EntidadeCsv = $derived(
        // Designação: o fluxo tem uma etapa só, com o arquivo do próprio cadastro.
        docenciaAberta ? 'docencia'
            : fluxoCurricular === 'curriculos' ? CSV_CURRICULO[etapaCurricular as EntidadeCurriculo]
            : fluxoCurricular === 'cursos' ? CSV_CURSOS[etapaCurricular as EntidadeCursoAcademico]
            : fluxo === 'listapresenca'
            ? 'lista_presenca'
            : fluxo === 'publicacao'
            ? (etapaPublicacao === 'modalidade' ? 'publicacao_modalidade' : 'publicacao')
            : fluxo === 'informefluxo'
                ? (etapaInformeFluxo === 'tipo' ? 'fluxo_tipo'
                    : etapaInformeFluxo === 'acao' ? 'acao'
                        : etapaInformeFluxo === 'categoria' ? 'legenda'
                            : etapaInformeFluxo === 'legenda' ? 'legenda' : 'informe_modalidade')
            : fluxo === 'rotina' ? 'rotina'
            // O Informe tem as duas etapas em csv::ENTIDADES: a modalidade (MINF) e
            // o informe (Informe_), cada uma com o seu arquivo.
            : fluxo === 'informe'
                ? (etapaInforme === 'modalidade' ? 'informe_modalidade_texto' : 'informe')
                : fluxo === 'competencia'
                    ? etapaCompetencia
                    : fluxo === 'programacao'
                        ? (etapaProgramacao === 'modalidade' ? 'horario_modalidade' : etapaProgramacao)
                        : passoAtual as EntidadeCsv,
    );

    /** Abre o drawer e move o foco para o painel depois do render. O fluxo é definido aqui, a cada abertura. */
    async function abrir(alvo: Event | HTMLElement, modo: Modo = 'grupos'): Promise<void> {
        // O atalho de Cadastros chega pelo `aoAbrir` da dica (sem evento, no segundo
        // clique); as demais telas continuam passando o clique.
        gatilho = alvo instanceof HTMLElement ? alvo : alvo.currentTarget as HTMLElement;
        // Curricular e serviços são grupos distintos: abrir um zera o outro, para
        // não sobrar estado de um fluxo dentro do outro.
        // Cursos e projetos pedagógicos têm um atalho por cadastro: cada um abre o
        // mesmo fluxo, na etapa única do próprio cadastro.
        // Cada igualdade estreita o tipo de `modo`: o ternário precisa listar as
        // etapas uma a uma (um `startsWith` não estreita a união).
        fluxoCurricular = modo === 'unidades' ? 'unidades'
            : modo === 'ementa' ? 'unidades'
                : modo === 'conteudo' ? 'unidades'
                : modo === 'curriculos' ? 'curriculos'
                    : modo === 'avaliacao' ? 'avaliacao'
                        : modo === 'curr_modulo' || modo === 'curr_periodo'
                            || modo === 'curr_campo' || modo === 'curr_curriculo'
                            || modo === 'curr_avaliacao_tipo'
                            ? 'curriculos'
                            : modo === 'cursos' || modo === 'curso_tipo' || modo === 'curso'
                                || modo === 'projeto' || modo === 'curso_vinculo' ? 'cursos' : null;
        itensAberto = modo === 'classificador';
        itensSecao = 'classificador';
        // A estrutura organizacional tem três atalhos: cada um abre o drawer na sua
        // etapa única (Setor, Ocupação ou Contexto).
        estruturaAberta = modo === 'estrutura' || modo === 'setor' || modo === 'ocupacao'
            || modo === 'contexto';
        if (estruturaAberta) {
            passoEstrutura = modo === 'ocupacao' ? 'ocupacao'
                : modo === 'contexto' ? 'contexto' : 'setor';
        }
        informeAberto = modo === 'informe' || modo === 'informemodalidade';
        // Modalidade de fluxo, check-list, legenda e ação têm um atalho próprio cada
        // um, com a etapa única do seu cadastro.
        informeFluxoAberto = modo === 'informefluxo' || modo === 'tipo' || modo === 'checklist'
            || modo === 'legenda' || modo === 'legenda_categoria' || modo === 'acao';
        // Cada atalho abre a etapa do seu cadastro: o Informe no informe, o
        // atalho da modalidade no cadastro da modalidade, e a modalidade de fluxo,
        // check-list e legenda na etapa da modalidade de fluxo.
        etapaInforme = modo === 'informemodalidade' ? 'modalidade' : 'informe';
        etapaInformeFluxo = modo === 'checklist' ? 'modalidade'
            : modo === 'legenda_categoria' ? 'categoria'
                : modo === 'legenda' ? 'legenda'
                    : modo === 'acao' ? 'acao' : 'tipo';
        // Quadros, especialidades e certificações também têm um atalho por cadastro.
        especialidadeAberta = modo === 'especialidade' || modo === 'quadro' || modo === 'certificacao';
        if (especialidadeAberta) {
            passoEspecialidade = modo === 'quadro' ? 'quadro'
                : modo === 'certificacao' ? 'certificacao' : 'especialidade';
        }
        // Competências, perfis por competências e funções cognitivas também têm um atalho
        // por cadastro, cada um com a sua etapa única.
        competenciaAberta = modo === 'competencia' || modo === 'perfil' || modo === 'funcao_cognitiva';
        if (competenciaAberta) {
            etapaCompetencia = modo === 'perfil' ? 'perfil'
                : modo === 'funcao_cognitiva' ? 'funcao_cognitiva' : 'competencia';
        }
        programacaoAberta = modo === 'programacao' || modo === 'agenda' || modo === 'horariomodalidade';
        etapaProgramacao = modo === 'agenda' ? 'agenda'
            : modo === 'horariomodalidade' ? 'modalidade' : 'programacao';
        publicacaoAberta = modo === 'publicacao' || modo === 'publicacaomodalidade';
        etapaPublicacao = modo === 'publicacaomodalidade' ? 'modalidade' : 'publicacao';
        listaPresencaAberta = modo === 'listapresenca';
        diarioAberto = modo === 'diario';
        rotinaAberta = modo === 'rotina';
        metodologiaAberta = modo === 'metodologia';
        livroAberto = modo === 'livro';
        // Modalidade de competência: cadastro de apoio das competências.
        competenciaModalidadeAberta = modo === 'competencia_modalidade';
        configuracaoCognitivaAberta = modo === 'configuracao_cognitiva';
        caracteristicaSocialAberta = modo === 'caracteristica_social';
        perfilSocialAberto = modo === 'perfil_social';
        rotinaModalidadeAberta = modo === 'rotina_modalidade';
        listaModalidadeAberta = modo === 'lista_modalidade';
        // Designação: usuário docente, unidades didáticas e período de vigência.
        docenciaAberta = modo === 'docencia';
        autorizacoesAberta = modo === 'autorizacoes';
        planoAberto = modo === 'plano';
        exploradorAberto = modo === 'explorador';
        relatorioCursoAberto = modo === 'relatorio_curso';
        perfilDiscenteAberto = modo === 'perfil_discente';
        // Unidade didática, Ementa e Conteúdo curricular abrem o fluxo de unidades
        // na etapa única do seu cadastro (o seletor de etapas mostra só ela).
        unidadeSomente = modo === 'unidades';
        ementaSomente = modo === 'ementa';
        conteudoSomente = modo === 'conteudo';
        // Os atalhos do currículo também abrem uma etapa só. O Design continua
        // disponível no currículo (o mapa é do currículo inteiro), então
        // `curriculoSomente` só filtra as etapas.
        curriculoSomente = modo.startsWith('curr_');
        campoCurricularSomente = modo === 'curr_campo';
        // Cada atalho abre o drawer do seu tipo (grupo, turma ou subturma), sem
        // seletor de etapas: a sidebar e o formulário seguem o tipo escolhido.
        tipoAtivo = modo === 'turma' || modo === 'subturma' ? modo : 'grupo';
        // Sair de um fluxo (ou abrir outro) descarta a edição que não foi gravada.
        limparEdicoes();
        if (fluxoCurricular !== null) {
            // Cada atalho abre o fluxo na sua etapa: unidades, currículo e, em cursos e
            // projetos pedagógicos, o cadastro do próprio atalho.
            secaoAtiva = 'novo';
            etapaCurricular = fluxoCurricular === 'unidades'
                ? (modo === 'ementa' ? 'ementa'
                    : modo === 'conteudo' ? 'elemento' : 'unidade')
                : fluxoCurricular === 'curriculos'
                    ? (modo === 'curr_periodo' ? 'periodo'
                        : modo === 'curr_campo' ? 'campo_curricular'
                        : modo === 'curr_curriculo' ? 'curriculo'
                                    : modo === 'curr_avaliacao_tipo' ? 'avaliacao_tipo'
                                        : 'modulo')
                    : modo === 'curso' ? 'curso'
                        : modo === 'projeto' ? 'projeto'
                            : modo === 'curso_vinculo' ? 'curso_vinculo' : 'curso_tipo';
        } else {
            // As seções Design e Arquivo são só da gestão curricular.
            if (secaoAtiva === 'design' || secaoAtiva === 'arquivo') {
                secaoAtiva = 'novo';
            }
            // Nenhum fluxo tem mais a seção Acesso: quem só envia (sem view ou na
            // gestão restrita) abre o próprio formulário Novo, como o gestor.
            if (!podeVer || gestaoRestrita) {
                secaoAtiva = 'novo';
            }
            // A seção do fluxo anterior pode não existir neste: nas etapas que embutem
            // as listas no fim do Novo não há Cadastrados, então abre em Novo.
            if (!secaoVisivel(secaoAtiva)) {
                secaoAtiva = 'novo';
            }
        }
        // Todos os atalhos da home abrem na página; só os modos internos e
        // legados (`grupos`, `estrutura`, `informefluxo`) seguem no drawer.
        naPagina = MODOS_NA_PAGINA.has(modo);
        drawerAberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita continua aberto (independente, §12). */
    async function fechar(): Promise<void> {
        drawerAberto = false;
        naPagina = false;
        itensAberto = false;
        estruturaAberta = false;
        informeAberto = false;
        informeFluxoAberto = false;
        especialidadeAberta = false;
        competenciaAberta = false;
        programacaoAberta = false;
        publicacaoAberta = false;
        listaPresencaAberta = false;
        diarioAberto = false;
        rotinaAberta = false;
        metodologiaAberta = false;
        livroAberto = false;
        competenciaModalidadeAberta = false;
        configuracaoCognitivaAberta = false;
        caracteristicaSocialAberta = false;
        perfilSocialAberto = false;
        rotinaModalidadeAberta = false;
        listaModalidadeAberta = false;
        docenciaAberta = false;
        autorizacoesAberta = false;
        planoAberto = false;
        exploradorAberto = false;
        relatorioCursoAberto = false;
        perfilDiscenteAberto = false;
        exploradorFiltros = null;
        // O link direto do diário vale só na abertura em que chegou; reabrir o
        // fluxo pelo atalho volta ao primeiro curso da lista.
        planoUnidadeInicial = 0;
        planoEventosIniciais = [];
        unidadeSomente = false;
        ementaSomente = false;
        conteudoSomente = false;
        curriculoSomente = false;
        campoCurricularSomente = false;
        fluxoCurricular = null;
        // Sair de um fluxo (ou abrir outro) descarta a edição que não foi gravada.
        limparEdicoes();
        await tick();
        gatilho?.focus();
    }

    /**
     * Descarta toda edição em curso: o que não foi gravado não sobrevive ao
     * Voltar/Fechar nem à troca de atalho. Sem isto, o grupo em edição reaparecia
     * no formulário da Turma, que é o mesmo `FormularioCadastro`. Estado de edição
     * novo no App entra **aqui**, e não em listas soltas em `abrir()`/`fechar()`.
     */
    function limparEdicoes(): void {
        registroEditando = null;
        estruturaEditando = null;
        contextoEditando = null;
        informeTipoEditando = null;
        informeEditando = null;
        informeModalidadeTextoEditando = null;
        informeModalidadeEditando = null;
        legendaEditando = null;
        categoriaLegendaEditando = null;
        especialidadeEditando = null;
        competenciaEditando = null;
        programacaoEditando = null;
        publicacaoEditando = null;
        metodologiaEditando = null;
        competenciaModalidadeEditando = null;
        configuracaoCognitivaEditando = null;
        caracteristicaSocialEditando = null;
        perfilSocialEditando = null;
        rotinaModalidadeEditando = null;
        listaModalidadeEditando = null;
        docenciaEditando = null;
        curricularEditando = null;
        listaPresencaEditando = null;
        rotinaEditando = null;
    }

    /** Abre o detalhe elevado, guardando o gatilho para devolver o foco ao fechar. */
    function aoDetalhar(dados: DadosDetalhe, gatilhoDetalhe: HTMLElement): void {
        alvoDetalhe = { ...dados, gatilho: gatilhoDetalhe };
    }

    /** Fecha só o detalhe e devolve o foco ao botão que o abriu, se ele ainda existir. */
    async function fecharDetalhe(): Promise<void> {
        const alvo = alvoDetalhe?.gatilho ?? null;
        alvoDetalhe = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Abre o detalhe da gestão curricular, no mesmo padrão de foco da seção. */
    function abrirDetalheCurricular(registro: RegistroPedagogico, gatilhoDetalhe: HTMLElement): void {
        detalheCurricular = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe curricular e devolve o foco ao gatilho (ou ao atalho do drawer). */
    async function fecharDetalheCurricular(): Promise<void> {
        const alvo = detalheCurricular?.gatilho ?? null;
        detalheCurricular = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }


    /** Abre o detalhe somente leitura do diário de rotina, guardando o botão que o abriu. */
    function abrirDetalheRotina(registro: RotinaResumo, gatilhoDetalhe: HTMLElement): void {
        detalheRotina = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe do diário de rotina e devolve o foco ao botão "Detalhes". */
    async function fecharDetalheRotina(): Promise<void> {
        const alvo = detalheRotina?.gatilho ?? null;
        detalheRotina = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Salvar o diário de rotina recarrega a lista e volta o formulário ao Novo. */
    function salvoRotina(mensagem: string): void {
        rotinaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o formulário do diário de rotina com os registros gravados (Editar da lista). */
    async function editarRotina(registro: RotinaResumo): Promise<void> {
        const r = await operationApi<{ registro: DetalheRotina }>(
            config.apiUrl, config.sesskey, 'rotina_detalhar', { id: registro.id });
        if (!r.ok) {
            erro(r.error);
            return;
        }
        rotinaEditando = r.registro;
        secaoAtiva = 'novo';
    }

    /** Abre o detalhe somente leitura da metodologia, guardando o botão que o abriu. */
    function abrirDetalheMetodologia(registro: Pick<Metodologia, 'id' | 'title'>, gatilhoDetalhe: HTMLElement): void {
        detalheMetodologia = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe da metodologia e devolve o foco ao botão "Detalhes". */
    async function fecharDetalheMetodologia(): Promise<void> {
        const alvo = detalheMetodologia?.gatilho ?? null;
        detalheMetodologia = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Abre o detalhe somente leitura da característica social, guardando o gatilho. */
    function abrirDetalheCaracteristicaSocial(registro: CaracteristicaSocial, gatilhoDetalhe: HTMLElement): void {
        detalheCaracteristicaSocial = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe da característica social e devolve o foco ao gatilho. */
    async function fecharDetalheCaracteristicaSocial(): Promise<void> {
        const alvo = detalheCaracteristicaSocial?.gatilho ?? null;
        detalheCaracteristicaSocial = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Abre o detalhe somente leitura da modalidade de competência, guardando o gatilho. */
    function abrirDetalheCompetenciaModalidade(registro: CompetenciaModalidade, gatilhoDetalhe: HTMLElement): void {
        detalheCompetenciaModalidade = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe da modalidade de competência e devolve o foco ao gatilho. */
    async function fecharDetalheCompetenciaModalidade(): Promise<void> {
        const alvo = detalheCompetenciaModalidade?.gatilho ?? null;
        detalheCompetenciaModalidade = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /**
     * Abre, a partir do detalhe da ementa, o detalhe de um conteúdo curricular.
     * O foco de retorno continua sendo o gatilho que abriu a ementa.
     */
    async function abrirElemento(id: number): Promise<void> {
        const r = await operationApi<{ registro: RegistroUnidade }>(
            config.apiUrl, config.sesskey, 'unidade_detalhar', { entidade: 'elemento', id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        detalheCurricular = { registro: r.registro, gatilho: detalheCurricular?.gatilho ?? null };
    }

    /**
     * Esc em camadas (§17): primeiro o <dialog> de confirmação (nativo), depois o
     * detalhe e por último o drawer. O detalhe da direita da gestão trata o próprio
     * Esc; o detalhe curricular é fechado aqui.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        // Com um <dialog> de confirmação aberto, o foco pertence a ele: não prender nada.
        if (document.querySelector('dialog[open]')) return;
        // Na página o painel não é modal: o Tab segue livre pela página (§17).
        if (drawerAberto && !naPagina && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-painel-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape' || !drawerAberto) return;
        // O detalhe da direita sai antes do drawer esquerdo (Esc em camadas, §12).
        if (detalheCompetenciaModalidade !== null) {
            void fecharDetalheCompetenciaModalidade();
            return;
        }
        if (detalheCaracteristicaSocial !== null) {
            void fecharDetalheCaracteristicaSocial();
            return;
        }
        if (detalheMetodologia !== null) {
            void fecharDetalheMetodologia();
            return;
        }
        if (detalheRotina !== null) {
            void fecharDetalheRotina();
            return;
        }
        if (detalheCurricular !== null) {
            void fecharDetalheCurricular();
            return;
        }
        // O detalhe da gestão (drawer da direita) fecha pelo próprio Esc.
        if (alvoDetalhe !== null) return;
        void fechar();
    }

    function salvo(mensagem = 'Cadastro salvo.'): void {
        registroEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o registro na aba Novo, no tipo dele, com os vínculos carregados pelo formulário. */
    function editar(registro: Registro, tipo: TipoCadastro): void {
        tipoAtivo = tipo;
        registroEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    /** Sai da edição sem gravar: limpa o registro e volta ao cadastro novo. */
    function cancelarEdicao(): void {
        registroEditando = null;
    }

    /** Abre setor, ocupação ou ação na etapa correspondente do formulário. */
    function editarEstrutura(entidade: EntidadeEstrutura, item: ItemEstrutura): void {
        passoEstrutura = entidade;
        estruturaEditando = { entidade, item };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoEstrutura(): void {
        estruturaEditando = null;
    }

    /** Abre a ação na última etapa do atalho de modalidade de fluxo, check-list, legenda e ações. */
    function editarAcao(item: ItemEstrutura): void {
        etapaInformeFluxo = 'acao';
        estruturaEditando = { entidade: 'acao', item };
        secaoAtiva = 'novo';
    }

    /** Abre o contexto ocupacional na etapa dele. */
    function editarContexto(registro: RegistroContexto): void {
        passoEstrutura = 'contexto';
        contextoEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoContexto(): void {
        contextoEditando = null;
    }

    /** Abre a modalidade de fluxo na etapa Tipo, com a fila completa vinda do backend. */
    async function editarTipoInforme(id: number): Promise<void> {
        const r = await operationApi<{ registro: TipoFluxo }>(
            config.apiUrl, config.sesskey, 'enquete_detalhar', { entidade: 'tipo', id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaInformeFluxo = 'tipo';
        informeTipoEditando = r.registro;
        secaoAtiva = 'novo';
    }

    /** Abre a modalidade de check-list na etapa Modalidade, com os itens carregados. */
    function editarModalidadeInforme(modalidade: ModalidadeChecklistInforme): void {
        etapaInformeFluxo = 'modalidade';
        informeModalidadeEditando = modalidade;
        secaoAtiva = 'novo';
    }

    /** Abre a legenda na etapa dela, com os campos da lista. */
    function editarLegenda(registro: RegistroLegenda): void {
        etapaInformeFluxo = 'legenda';
        legendaEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoLegenda(): void {
        legendaEditando = null;
    }

    /** Abre a modalidade de legenda na etapa dela, com os campos da lista. */
    function editarCategoriaLegenda(registro: CategoriaLegenda): void {
        etapaInformeFluxo = 'categoria';
        categoriaLegendaEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoCategoriaLegenda(): void {
        categoriaLegendaEditando = null;
    }

    /** Abre a metodologia didática escolhida na lista, já preenchida para edição. */
    function editarMetodologia(registro: Metodologia): void {
        metodologiaEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoMetodologia(): void {
        metodologiaEditando = null;
    }

    /** Abre a modalidade de competência escolhida na lista, já preenchida para edição. */
    function editarCompetenciaModalidade(registro: CompetenciaModalidade): void {
        competenciaModalidadeEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoCompetenciaModalidade(): void {
        competenciaModalidadeEditando = null;
    }

    /** Abre o perfil social escolhido na lista, já preenchido para edição. */
    function editarPerfilSocial(registro: PerfilSocial): void {
        perfilSocialEditando = registro;
        secaoAtiva = 'novo';
    }

    /** Abre a característica social escolhida na lista, já preenchida para edição. */
    function editarCaracteristicaSocial(registro: CaracteristicaSocial): void {
        caracteristicaSocialEditando = registro;
        secaoAtiva = 'novo';
    }

    /** Abre a configuração cognitiva escolhida na lista, já preenchida para edição. */
    function editarConfiguracaoCognitiva(registro: ConfiguracaoCognitiva): void {
        configuracaoCognitivaEditando = registro;
        secaoAtiva = 'novo';
    }

    /** Abre a modalidade de informe (áreas de texto) na etapa Modalidade, já preenchido. */
    function editarInformeModalidade(modalidade: ModalidadeInforme): void {
        etapaInforme = 'modalidade';
        informeModalidadeTextoEditando = modalidade;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoInformeModalidade(): void {
        informeModalidadeTextoEditando = null;
    }

    /** Abre o informe na etapa Informe, com os campos já preenchidos. */
    function editarInforme(informe: InformeResumo): void {
        etapaInforme = 'informe';
        informeEditando = informe;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoInformeTipo(): void {
        informeTipoEditando = null;
    }

    function cancelarEdicaoInforme(): void {
        informeEditando = null;
    }

    function cancelarEdicaoModalidadeInforme(): void {
        informeModalidadeEditando = null;
    }

    /** Salvar o informe (tipo, modalidade ou registro) limpa a edição e recarrega as listas. */
    function salvoInforme(mensagem: string): void {
        informeTipoEditando = null;
        informeModalidadeEditando = null;
        informeModalidadeTextoEditando = null;
        informeEditando = null;
        legendaEditando = null;
        categoriaLegendaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a estrutura limpa a edição e recarrega as listas. */
    function salvoEstrutura(mensagem: string): void {
        estruturaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o quadro ou a especialidade na etapa correspondente, com os campos da lista. */
    function editarEspecialidade(registro: RegistroEspecialidade): void {
        passoEspecialidade = registro.entidade;
        especialidadeEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoEspecialidade(): void {
        especialidadeEditando = null;
    }

    /** Abre o tipo, a competência ou o perfil na etapa dele, com os campos da lista. */
    function editarCompetencia(registro: RegistroCompetencia): void {
        etapaCompetencia = registro.entidade;
        competenciaEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoCompetencia(): void {
        competenciaEditando = null;
    }

    /** Salvar o tipo/competência/perfil limpa a edição e recarrega as listas. */
    function salvoCompetencia(mensagem: string): void {
        competenciaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o contexto limpa a edição e recarrega as listas. */
    function salvoContexto(mensagem: string): void {
        contextoEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre a etapa de programação na etapa escolhida, com os campos completos vindos do backend. */
    async function editarProgramacao(entidade: EntidadeProgramacao, id: number): Promise<void> {
        const r = await operationApi<{ registro: DetalheProgramacao }>(
            config.apiUrl, config.sesskey, 'programacao_detalhar', { entidade, id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaProgramacao = entidade;
        programacaoEditando = { ...r.registro, entidade };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoProgramacao(): void {
        programacaoEditando = null;
    }

    /** Salvar limpa a edição das etapas de cadastro e recarrega as listas. */
    function salvoProgramacao(mensagem: string): void {
        // A 3.ª etapa é a edição da programação da agenda: manter a agenda
        // selecionada evita remontar o calendário logo depois de salvar.
        if (etapaProgramacao !== 'programacao') {
            programacaoEditando = null;
        }
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre a modalidade de aviso na etapa dele, com os campos do backend. */
    async function editarPublicacao(entidade: EntidadePublicacao, id: number): Promise<void> {
        const r = await operationApi<{ registro: DetalhePublicacao }>(
            config.apiUrl, config.sesskey, 'publicacao_detalhar', { entidade, id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaPublicacao = entidade;
        publicacaoEditando = r.registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoPublicacao(): void {
        publicacaoEditando = null;
    }

    /** Salvar a modalidade ou o aviso limpa a edição e recarrega as listas. */
    function salvoPublicacao(mensagem: string): void {
        publicacaoEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o cronograma de aprendizagem pelo diário: toast e a lista de cadastrados relida. */
    function salvoDiario(mensagem: string): void {
        toasts?.mostrar('success', mensagem);
        versaoCadastros++;
    }


    /**
     * Abre a lista de presença cadastrada no formulário, com o snapshot carregado:
     * eventos, presenças, motivos e observações. Grava com `id` (fluxo preservado).
     */
    async function editarListaPresenca(lista: { enqueteid: number }): Promise<void> {
        const r = await operationApi<{ registro: ListaPresencaEdicao }>(
            config.apiUrl, config.sesskey, 'lista_presenca_detalhar', { id: lista.enqueteid });
        if (!r.ok) {
            erro(r.error);
            return;
        }
        listaPresencaEditando = r.registro;
        secaoAtiva = 'novo';
    }

    /** Salvar os motivos ou a lista recarrega as listas. */
    function salvoListaPresenca(mensagem: string): void {
        // A edição termina no próprio formulário: a chave abaixo o remonta no Novo.
        listaPresencaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o quadro/especialidade limpa a edição e recarrega as listas. */
    function salvoEspecialidade(mensagem: string): void {
        especialidadeEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o registro curricular na seção Novo, no fluxo e na etapa dele. */
    function editarCurricular(registro: RegistroPedagogico, etapaDestino?: EtapaCurricular): void {
        if (registro.entidade === 'unidade' || registro.entidade === 'ementa'
            || registro.entidade === 'elemento') {
            fluxoCurricular = 'unidades';
        } else if (registro.entidade === 'modulo' || registro.entidade === 'periodo'
            || registro.entidade === 'campo_curricular'
            || registro.entidade === 'curriculo' || registro.entidade === 'vinculo'
            || registro.entidade === 'avaliacao_tipo' || registro.entidade === 'avaliacao') {
            fluxoCurricular = 'curriculos';
        } else {
            fluxoCurricular = 'cursos';
        }
        etapaCurricular = etapaDestino ?? (registro.entidade as EtapaCurricular);
        curricularEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoCurricular(): void {
        curricularEditando = null;
    }

    /** Salvar ou importar na gestão curricular limpa a edição e recarrega as listas. */
    function salvoCurricular(mensagem: string): void {
        curricularEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Troca a etapa ativa sem mudar a seção (Novo, Cadastrados ou Upload). */
    function irParaPasso(valor: PassoFluxo): void {
        if (fluxo === 'metodologia' || fluxo === 'competencia_modalidade' || fluxo === 'configuracao_cognitiva'
            || fluxo === 'caracteristica_social' || fluxo === 'perfil_social'
            || fluxo === 'rotina_modalidade'
            || fluxo === 'lista_modalidade') {
            // Os cadastros de etapa única não trocam de etapa: clicar nela não faz nada.
            return;
        }
        if (fluxoCurricular !== null) {
            if (valor !== etapaCurricular) {
                curricularEditando = null;
            }
            etapaCurricular = valor as EtapaCurricular;
        } else if (fluxo === 'listapresenca') {
            etapaListaPresenca = valor as EntidadeListaPresenca;
        } else if (fluxo === 'publicacao') {
            if (valor !== etapaPublicacao) {
                publicacaoEditando = null;
            }
            etapaPublicacao = valor as EntidadePublicacao;
        } else if (fluxo === 'programacao') {
            if (valor !== etapaProgramacao) {
                programacaoEditando = null;
            }
            etapaProgramacao = valor as EntidadeProgramacao;
        } else if (fluxo === 'informefluxo') {
            if (valor !== etapaInformeFluxo) {
                informeTipoEditando = null;
                informeModalidadeEditando = null;
                legendaEditando = null;
                estruturaEditando = null;
            }
            etapaInformeFluxo = valor as 'tipo' | 'modalidade' | 'categoria' | 'legenda' | 'acao';
        } else if (fluxo === 'informe') {
            if (valor !== etapaInforme) {
                informeEditando = null;
                informeModalidadeTextoEditando = null;
            }
            etapaInforme = valor as EntidadeInforme;
        } else if (fluxo === 'estrutura') {
            if (valor !== passoEstrutura) {
                estruturaEditando = null;
                contextoEditando = null;
            }
            passoEstrutura = valor as Passo;
        } else if (fluxo === 'especialidade') {
            if (valor !== passoEspecialidade) {
                especialidadeEditando = null;
            }
            passoEspecialidade = valor as EntidadeEspecialidade;
        } else if (fluxo === 'competencia') {
            if (valor !== etapaCompetencia) {
                competenciaEditando = null;
            }
            etapaCompetencia = valor as EntidadeCompetencia;
        } else {
            tipoAtivo = valor as TipoCadastro;
        }
        // A seção ativa pode não existir na etapa escolhida: as etapas que embutem
        // as listas no fim do Novo (motivo, lista de presença, modalidade e informe) não
        // têm Cadastrados, então a seção volta para Novo em vez de mostrar a lista
        // da etapa anterior.
        if (!secaoVisivel(secaoAtiva)) {
            secaoAtiva = 'novo';
        }
    }

    function proximo(): void {
        const alvo = passos[indicePasso + 1];
        if (alvo && indicePasso >= 0) irParaPasso(alvo.valor);
    }

    function voltar(): void {
        const alvo = passos[indicePasso - 1];
        if (alvo && indicePasso > 0) irParaPasso(alvo.valor);
    }

    function erro(mensagem: string): void {
        toasts?.mostrar('error', mensagem);
    }

    function sucesso(mensagem: string): void {
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar as relações do classificador só avisa: as listas dele são próprias. */
    function salvoClassificador(mensagem: string): void {
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a metodologia avisa pelo toast: a lista embutida recarrega sozinha. */

    function salvoMetodologia(mensagem: string): void {
        // Salvar, excluir e excluir em lote passam por aqui: a versão recarrega a
        // lista embutida no fim do Novo.
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a modalidade de diário de rotina: o toast avisa e a lista recarrega. */
    function salvoRotinaModalidade(mensagem: string): void {
        rotinaModalidadeEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a modalidade de lista de presença: o toast avisa e a lista recarrega. */
    function salvoListaModalidade(mensagem: string): void {
        listaModalidadeEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o perfil social: o toast avisa e a lista de Cadastrados recarrega. */
    function salvoPerfilSocial(mensagem: string): void {
        perfilSocialEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a característica social: o toast avisa e a lista de Cadastrados recarrega. */
    function salvoCaracteristicaSocial(mensagem: string): void {
        caracteristicaSocialEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a configuração cognitiva: o toast avisa e a lista de Cadastrados recarrega. */
    function salvoConfiguracaoCognitiva(mensagem: string): void {
        configuracaoCognitivaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a modalidade de competência: o toast avisa e a lista de Cadastrados recarrega. */
    function salvoCompetenciaModalidade(mensagem: string): void {
        competenciaModalidadeEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a designação avisa pelo toast: a lista embutida recarrega sozinha. */
    function salvoDocencia(mensagem: string): void {
        // Salvar, excluir e excluir em lote passam por aqui: sem subir a versão a
        // lista de designações cadastradas não recarregava. A edição termina com
        // a gravação, como nos demais cadastros.
        docenciaEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre a designação em edição na etapa única do formulário. */
    function editarDocencia(registro: Docencia): void {
        docenciaEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoDocencia(): void {
        docenciaEditando = null;
    }

    // Autorizações (§15): botões liberados para o perfil do usuário, definidos no
    // atalho Autorizações. Sem a lista na configuração (página sem o dado), tudo
    // fica liberado — o mesmo padrão do servidor para perfil sem linha gravada.
    /** Indica se o atalho do fluxo aparece para o perfil do usuário. */
    // Abre o atalho do diário de instrução ou da lista de presença pedido pelo link
    // direto, depois do primeiro render (o atalho é o gatilho que recebe o foco ao
    // fechar o drawer).
    // O parâmetro sai da barra de endereço para o recarregamento não reabrir.
    let abrirConsumido = false;
    $effect(() => {
        if (abrirConsumido) return;
        abrirConsumido = true;
        const pedido = (config as unknown as {
            abrir?: (Partial<EventoInicialDiario> & { fluxo: string; unidadeid?: number; eventoids?: number[] }) | null;
        }).abrir;
        if (!pedido) return;
        // Atalho do diário de aprendizagem: abre o Cronograma de aprendizagem
        // já na unidade didática do evento, se o perfil alcançar o serviço.
        if (pedido.fluxo === 'plano') {
            const url = new URL(window.location.href);
            url.searchParams.delete('abrir');
            url.searchParams.delete('unidadeid');
            url.searchParams.delete('eventoids');
            window.history.replaceState(window.history.state, '', url);
            if (!permiteAcesso('plano')) {
                void tick().then(() => erro('Seu perfil não tem acesso ao Cronograma de aprendizagem.'));
                return;
            }
            planoUnidadeInicial = Number(pedido.unidadeid ?? 0);
            planoEventosIniciais = (pedido.eventoids ?? []).map(Number).filter((id) => id > 0);
            void tick().then(() => {
                const atalho = document.querySelector<HTMLElement>('.gs-atalho[aria-label="Cronograma de aprendizagem"]')
                    ?? document.body;
                void abrir(atalho, 'plano');
            });
            return;
        }
        // Botão do Cronograma de aprendizagem: o Explorador já no curso, currículo,
        // unidade e competências da unidade.
        if (pedido.fluxo === 'explorador') {
            const url = new URL(window.location.href);
            for (const nome of ['abrir', 'curso', 'curriculos', 'unidadeid', 'competencias']) url.searchParams.delete(nome);
            window.history.replaceState(window.history.state, '', url);
            if (!podeExplorador) {
                void tick().then(() => erro('Seu perfil não tem acesso ao Explorador de competências.'));
                return;
            }
            const filtros = (pedido as unknown as { filtros?: Record<string, number[]> }).filtros ?? null;
            void tick().then(async () => {
                const atalho = document.querySelector<HTMLElement>('.gs-atalho[aria-label="Explorador de competências"]')
                    ?? document.body;
                await abrir(atalho, 'explorador');
                exploradorFiltros = filtros;
            });
            return;
        }
        if (pedido.fluxo !== 'diario' && pedido.fluxo !== 'listapresenca') return;
        const fluxo = pedido.fluxo;
        const rotulo = fluxo === 'diario' ? 'Diário de aprendizagem' : 'Lista de presença';
        const url = new URL(window.location.href);
        url.searchParams.delete('abrir');
        url.searchParams.delete('eventoid');
        window.history.replaceState(window.history.state, '', url);
        if (!permiteAcesso(fluxo)) {
            void tick().then(() => erro(`Seu perfil não tem acesso a ${rotulo.toLowerCase()}.`));
            return;
        }
        const evento = {
            eventoid: Number(pedido.eventoid), agendaid: Number(pedido.agendaid), data: String(pedido.data),
        };
        if (fluxo === 'diario') {
            diarioEventoInicial = evento;
        } else {
            listaEventoInicial = evento;
        }
        void tick().then(() => {
            const atalho = document.querySelector<HTMLElement>(`.gs-atalho[aria-label="${rotulo}"]`)
                ?? document.body;
            void abrir(atalho, fluxo);
        });
    });

    function podeFluxo(chave: string): boolean {
        const liberados = (config as unknown as { autorizacoes?: { chaves?: string[] } })
            .autorizacoes?.chaves;
        // Sem a lista na configuração (página sem o dado), tudo fica liberado — o
        // mesmo padrão do servidor para perfil sem linha gravada.
        if (!Array.isArray(liberados)) {
            return true;
        }
        return liberados.map(String).includes(chave);
    }

    /** Seção da sidebar visível no fluxo aberto (§12). */
    function secaoVisivel(valor: Secao): boolean {
        // A lista de presença e o diário não têm Acesso: todos abrem o Novo, e o
        // Upload em massa (como o card de cadastrados) é só da gestão (`manage`).
        // Diário de aprendizagem: sem registro próprio, sem lista nem CSV.
        if (diarioAberto) {
            return valor === 'novo';
        }
        if (listaPresencaAberta || rotinaAberta) {
            return valor === 'novo' || (valor === 'upload' && config.podeGerir === true);
        }
        // Modalidade de diário de rotina: Novo (com a lista embutida) e Upload em
        // massa (entidade `rotina_modalidade` de `csv::ENTIDADES`).
        if (rotinaModalidadeAberta || listaModalidadeAberta) {
            return valor === 'novo' || valor === 'upload';
        }
        // Modalidade de legenda não tem CSV: só o Novo (com a lista embutida).
        if (informeFluxoAberto && etapaInformeFluxo === 'categoria') {
            return valor === 'novo';
        }
        // Informe: o Upload em massa (como o card de cadastrados) é do gestor e do
        // técnico acadêmico com o Informe liberado nas Autorizações.
        if (informeAberto && etapaInforme === 'informe') {
            return valor === 'novo' || (valor === 'upload' && config.podeGerirInforme === true);
        }
        // Programação: o Upload em massa (como o card das programações
        // cadastradas) é do gestor e do técnico acadêmico.
        if (programacaoAberta && etapaProgramacao === 'programacao') {
            return valor === 'novo' || (valor === 'upload' && config.podeGerirProgramacao === true);
        }
        // Aviso: o Upload em massa (como o card de cadastrados) é do gestor e do
        // técnico acadêmico com o Aviso liberado nas Autorizações; o aviso não tem
        // mais Acesso, então quem só envia abre o próprio Novo.
        if (publicacaoAberta && etapaPublicacao === 'publicacao') {
            return valor === 'novo' || (valor === 'upload' && config.podeGerirPublicacao === true);
        }
        // Cronograma de aprendizagem: uma leitura só, sem upload nem lista.
        if (planoAberto || exploradorAberto || relatorioCursoAberto || perfilDiscenteAberto) {
            return valor === 'novo';
        }
        // Sem view (ou na gestão restrita) só os serviços de envio abrem, e todos
        // eles pelo Novo.
        if (!podeVer || gestaoRestrita) {
            return valor === 'novo';
        }
        if (docenciaAberta) {
            // A lista da designação é embutida no fim do Novo; sobram Novo e Upload
            // em massa (sem Design ou Arquivo, §13/§16).
            return valor === 'novo' || valor === 'upload';
        }
        if (autorizacoesAberta) {
            // A matriz é a única tela do fluxo: sem etapas e sem lista.
            return valor === 'novo';
        }
        if (livroAberto) {
            // Gestão de conteúdo: lista, importação e visualização na seção Novo.
            return valor === 'novo';
        }
        if (fluxoCurricular !== null) {
            // A grade curricular é a leitura pronta do curso: os projetos e os
            // currículos vêm do vínculo do próprio curso. Ela não pertence aos
            // atalhos de modalidade, projeto ou vínculo (§16).
            if (valor === 'grade') {
                return fluxoCurricular === 'cursos' && etapaCurricular === 'curso';
            }
            // Design existe em unidades e currículo: as telas de cursos e de
            // avaliação da aprendizagem ainda não têm mapa. No currículo ele
            // continua visível mesmo nos atalhos de etapa única (Módulo, Período,
            // Currículo...): o mapa é do currículo inteiro, não da etapa.
            if (valor === 'design') {
                if (fluxoCurricular === 'curriculos') {
                    // O Design do currículo mostra o documento modelo de qualquer
                    // currículo cadastrado (e o mapa, na vista Mapa), então aparece
                    // também nos atalhos de etapa única (Módulo, Período,
                    // Currículo...): o design é do currículo inteiro. O Campo
                    // curricular fica de fora: é cadastro de apoio e não tem mapa.
                    return !campoCurricularSomente;
                }
                // O Design da unidade didática está oculto do sidebar (pedido da
                // gestão); ementa e conteúdo curricular nunca tiveram mapa.
                return false;
            }
            if (valor === 'novo') {
                return true;
            }
            // Unidades, currículo e cursos embutem a lista no fim do formulário Novo,
            // como o Novo grupo (§13): não há mais seção Cadastrados nesses fluxos.
            if (valor === 'cadastrados') {
                return false;
            }
            // Upload em massa acompanha as etapas com entidade de CSV (unidades,
            // currículo e cursos); Arquivo (documento da unidade) só em unidades.
            if (valor === 'upload') {
                // O Livro de notas também tem entidade própria de CSV.
                return fluxoCurricular === 'unidades' || fluxoCurricular === 'curriculos'
                    || fluxoCurricular === 'cursos' || fluxoCurricular === 'avaliacao';
            }
            // O Arquivo (documento .odt) é da unidade didática: nos atalhos de
            // Ementa e de Conteúdo curricular a seção sai do sidebar.
            return valor === 'arquivo' && fluxoCurricular === 'unidades'
                && !ementaSomente && !conteudoSomente;
        }
        if (valor === 'design' || valor === 'arquivo' || valor === 'grade') {
            return false;
        }
        if (valor === 'upload') {
            // Todas as etapas dos serviços estão em csv::ENTIDADES — inclusive a lista
            // de presença, a modalidade de informe (MINF), o diário de instrução, a
            // legenda da modalidade de fluxo e a metodologia didática.
            return true;
        }
        // Os fluxos de etapa única (serviços, modalidade de formulário/aviso,
        // metodologia, designação e diário) também usam a seção Cadastrados: a
        // lista saiu do fim do formulário e vive aqui, como na Programação. Os
        // fluxos com vários cadastros no mesmo drawer (grupos, estrutura,
        // especialidades, competências e o cadastro de apoio ao fluxo) mantêm a
        // lista na própria etapa. O Informe é a exceção: a lista de informes fica
        // no fim do formulário e só a etapa Modalidade de informe usa Cadastrados.
        if (valor === 'cadastrados') {
            // Padrão do plugin: a lista de cadastrados é sempre embutida no fim do
            // formulário Novo, em todos os serviços, cadastros e currículo. A seção
            // Cadastrados não aparece em nenhum fluxo.
            return false;
        }
        return true;
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <!-- Perfil de acesso da home: o que este usuário pode fazer na Gestão e no
         Relatório (§15). -->
    <!-- Cadeia de auditoria quebrada (GA-09): o resultado vem da tarefa agendada
         ou do CLI e só chega a quem tem `manage`. -->
    {#if auditoriaQuebrada && resultadoAuditoria}
    <Alerta tom="erro" papel="alert">
        <p>
            <strong>Cadeia de auditoria quebrada em {resultadoAuditoria.totalquebras} registro(s).</strong>
        </p>
        {#if resultadoAuditoria.semchave}
        <p>
            A trilha foi gravada com HMAC e o <code>config.php</code> está sem a chave
            <code>local_gestaoacademica_auditoria_secret</code>. Configure a chave para
            conferir a cadeia — as linhas em si não foram alteradas.
        </p>
        {:else}
        <p>
            O histórico pode ter sido alterado fora do plugin. Guarde a saída de
            <code>cli/auditoria_validar.php</code> e siga o procedimento de
            <code>auditoria.md</code> antes de qualquer outra gravação.
        </p>
        {/if}
        <p class="sys-muted">
            Última validação: {dataHora(resultadoAuditoria.verificadaem ?? 0)} ·
            {resultadoAuditoria.total} registro(s) na trilha.
        </p>
    </Alerta>
    {/if}
    <PerfilAcesso perfis={perfisAcesso} />
    <!-- Fluxos abertos na página escondem a home de atalhos: o fluxo ocupa a
         página e o Voltar do cabeçalho a devolve. -->
    <div class="sys-cartao-atalho gs-atalhos gs-atalhos-duplo" class:gs-oculto={naPagina}>
        {#if podeVer && !gestaoRestrita}
        <!-- Metade esquerda: cadastros e currículo, empilhados. -->
        <div class="gs-atalhos-coluna">
        <!-- Segundo grupo: os cadastros de base (pessoas, estrutura, catálogos). -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-cadastros">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-cadastros">Cadastros</h3>
        <!-- Colunas de até 4 atalhos, preenchidas de cima para baixo, para os
             quadrados e os rótulos ficarem alinhados na vertical. -->
        <!-- Cadastros em oito grupos de atalhos, cada um em uma coluna e
             separado do seguinte por um divisor vertical. -->
        <div class="gs-atalhos-cadastros">
        <!-- 1. Grupos, turmas e subturmas. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('grupo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Grupo', aoAbrir: (elemento) => abrir(elemento, 'grupo') }} aria-label="Grupo">
            <UsersOutline />
        </button>
        {/if}
        {#if podeFluxo('turma')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Turma', aoAbrir: (elemento) => abrir(elemento, 'turma') }} aria-label="Turma">
            <UsersGroupOutline />
        </button>
        {/if}
        {#if podeFluxo('subturma')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Subturma', aoAbrir: (elemento) => abrir(elemento, 'subturma') }} aria-label="Subturma">
            <UserAddOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 2. Setor, ocupação e contexto ocupacional. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('setor')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Setor', aoAbrir: (elemento) => abrir(elemento, 'setor') }} aria-label="Setor">
            <BuildingOutline />
        </button>
        {/if}
        {#if podeFluxo('ocupacao')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Ocupação', aoAbrir: (elemento) => abrir(elemento, 'ocupacao') }} aria-label="Ocupação">
            <BriefcaseOutline />
        </button>
        {/if}
        {#if podeFluxo('contexto')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Contexto ocupacional', aoAbrir: (elemento) => abrir(elemento, 'contexto') }} aria-label="Contexto ocupacional">
            <MapPinAltOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 3. Quadro e especialidade. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('quadro')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Quadro', aoAbrir: (elemento) => abrir(elemento, 'quadro') }} aria-label="Quadro">
            <LayersOutline />
        </button>
        {/if}
        {#if podeFluxo('especialidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Especialidade', aoAbrir: (elemento) => abrir(elemento, 'especialidade') }} aria-label="Especialidade">
            <FileCirclePlusOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 4. Competência, perfil por competências e sua modalidade. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('competencia')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Competência', aoAbrir: (elemento) => abrir(elemento, 'competencia') }} aria-label="Competência">
            <BadgeCheckOutline />
        </button>
        {/if}
        {#if podeFluxo('perfil')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Perfil por competências', aoAbrir: (elemento) => abrir(elemento, 'perfil') }} aria-label="Perfil por competências">
            <UserGraduateOutline />
        </button>
        {/if}
        {#if podeFluxo('competencia_modalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de competência', aoAbrir: (elemento) => abrir(elemento, 'competencia_modalidade') }} aria-label="Modalidade de competência">
            <ShapesOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 5. Check-list, modalidade de legenda, legenda e agenda. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('checklist')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de check-list', aoAbrir: (elemento) => abrir(elemento, 'checklist') }} aria-label="Modalidade de check-list">
            <CheckCircleOutline />
        </button>
        {/if}
        {#if podeFluxo('legenda')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de legenda', aoAbrir: (elemento) => abrir(elemento, 'legenda_categoria') }} aria-label="Modalidade de legenda">
            <FolderOutline />
        </button>
        {/if}
        {#if podeFluxo('legenda')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Legenda', aoAbrir: (elemento) => abrir(elemento, 'legenda') }} aria-label="Legenda">
            <TagOutline />
        </button>
        {/if}
        {#if podeVer}
        {#if podeFluxo('agenda')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Agenda', aoAbrir: (elemento) => abrir(elemento, 'agenda') }} aria-label="Agenda">
            <CalendarPlusOutline />
        </button>
        {/if}
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 6. Designação, certificação e metodologia didática. A Designação é a
             designação do docente por unidade didática, com o período de
             vigência que habilita os eventos da lista de presença e do diário. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('docencia')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Designação', aoAbrir: (elemento) => abrir(elemento, 'docencia') }} aria-label="Designação">
            <UserGraduateOutline />
        </button>
        {/if}
        {#if podeFluxo('certificacao')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Certificação', aoAbrir: (elemento) => abrir(elemento, 'certificacao') }} aria-label="Certificação">
            <AwardOutline />
        </button>
        {/if}
        {#if podeFluxo('metodologia')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Metodologia didática', aoAbrir: (elemento) => abrir(elemento, 'metodologia') }} aria-label="Metodologia didática">
            <LightbulbOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 7. Função cognitiva e configuração cognitiva. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('funcao_cognitiva')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Função cognitiva', aoAbrir: (elemento) => abrir(elemento, 'funcao_cognitiva') }} aria-label="Função cognitiva">
            <BrainOutline />
        </button>
        {/if}
        {#if podeFluxo('caracteristica_social')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Característica social', aoAbrir: (elemento) => abrir(elemento, 'caracteristica_social') }} aria-label="Característica social">
            <UserHeadsetOutline />
        </button>
        {/if}
        {#if podeFluxo('perfil_social')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Perfil social', aoAbrir: (elemento) => abrir(elemento, 'perfil_social') }} aria-label="Perfil social">
            <UserCircleOutline />
        </button>
        {/if}
        {#if podeFluxo('configuracao_cognitiva')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Perfil cognitivo', aoAbrir: (elemento) => abrir(elemento, 'configuracao_cognitiva') }} aria-label="Perfil cognitivo">
            <AtomOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 9. Autorizações: a matriz de botões por perfil (gestor, docente,
             técnico acadêmico e comum). -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('autorizacoes')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Autorizações', aoAbrir: (elemento) => abrir(elemento, 'autorizacoes') }} aria-label="Autorizações">
            <ApiKeyOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 8. Modalidades: a configuração do fluxo, do formulário de cada
             serviço e da programação. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('tipo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de fluxo', aoAbrir: (elemento) => abrir(elemento, 'tipo') }} aria-label="Modalidade de fluxo">
            <CodeMergeOutline />
        </button>
        {/if}
        {#if podeVer}
        {#if podeFluxo('informemodalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de formulário', aoAbrir: (elemento) => abrir(elemento, 'informemodalidade') }} aria-label="Modalidade de formulário">
            <FilePenOutline />
        </button>
        {/if}
        {#if podeFluxo('publicacaomodalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de aviso', aoAbrir: (elemento) => abrir(elemento, 'publicacaomodalidade') }} aria-label="Modalidade de aviso">
            <RectangleListOutline />
        </button>
        {/if}
        {#if podeFluxo('rotinamodalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de diário de rotina', aoAbrir: (elemento) => abrir(elemento, 'rotina_modalidade') }} aria-label="Modalidade de diário de rotina">
            <CalendarEditOutline />
        </button>
        {/if}
        {#if podeFluxo('listamodalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de lista de presença', aoAbrir: (elemento) => abrir(elemento, 'lista_modalidade') }} aria-label="Modalidade de lista de presença">
            <ClipboardCheckOutline />
        </button>
        {/if}
        {#if podeFluxo('horariomodalidade')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de horário', aoAbrir: (elemento) => abrir(elemento, 'horariomodalidade') }} aria-label="Modalidade de horário">
            <ClockOutline />
        </button>
        {/if}
        {/if}
        </div>
        </div>
        </section>

        <hr class="gs-atalhos-divisor" />

        <!-- Terceiro grupo: o currículo (unidades, currículo, cursos, avaliação da
             aprendizagem e itens avaliativos). -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-curriculo">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-curriculo">Gestão curricular</h3>
        <!-- Currículo em cinco grupos de atalhos, cada um em uma coluna e
             separado do seguinte por um divisor vertical. -->
        <div class="gs-atalhos-cadastros">
        <!-- 1. Módulo e período. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('curr_modulo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Módulo', aoAbrir: (elemento) => abrir(elemento, 'curr_modulo') }} aria-label="Módulo">
            <GridOutline />
        </button>
        {/if}
        {#if podeFluxo('curr_periodo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Período', aoAbrir: (elemento) => abrir(elemento, 'curr_periodo') }} aria-label="Período">
            <CalendarMonthOutline />
        </button>
        {/if}
        {#if podeFluxo('curr_campo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Campo curricular', aoAbrir: (elemento) => abrir(elemento, 'curr_campo') }} aria-label="Campo curricular">
            <ListOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 2. Unidade didática e gestão de conteúdo. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('unidades')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Unidade didática', aoAbrir: (elemento) => abrir(elemento, 'unidades') }} aria-label="Unidade didática">
            <BookOpenOutline />
        </button>
        {/if}
        {#if podeFluxo('unidades')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Ementa', aoAbrir: (elemento) => abrir(elemento, 'ementa') }} aria-label="Ementa">
            <FileDocOutline />
        </button>
        {/if}
        {#if podeFluxo('unidades')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Conteúdo curricular', aoAbrir: (elemento) => abrir(elemento, 'conteudo') }} aria-label="Conteúdo curricular">
            <ListOutline />
        </button>
        {/if}
        {#if podeFluxo('livro')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Gestão de conteúdo', aoAbrir: (elemento) => abrir(elemento, 'livro') }} aria-label="Gestão de conteúdo">
            <FileLinesOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 3. Modalidade de avaliação, itens avaliativos e livro de notas. -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('curr_avaliacao_tipo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de avaliação', aoAbrir: (elemento) => abrir(elemento, 'curr_avaliacao_tipo') }} aria-label="Modalidade de avaliação">
            <FileCheckOutline />
        </button>
        {/if}
        {#if podeFluxo('classificador')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Itens avaliativos', aoAbrir: (elemento) => abrir(elemento, 'classificador') }} aria-label="Itens avaliativos">
            <ClipboardListOutline />
        </button>
        {/if}
        {#if podeFluxo('avaliacao')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Livro de notas', aoAbrir: (elemento) => abrir(elemento, 'avaliacao') }} aria-label="Livro de notas">
            <DrawSquareOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 4. Currículo (os pré-requisitos são escolhidos na aba Vínculo de cada
             unidade didática do currículo). -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('curr_curriculo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Currículo', aoAbrir: (elemento) => abrir(elemento, 'curr_curriculo') }} aria-label="Currículo">
            <BookmarkOutline />
        </button>
        {/if}
        {#if podeExplorador}
        <!-- Explorador de competências: logo abaixo do Currículo (saiu do Relatório). -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Explorador de competências', aoAbrir: (elemento) => abrir(elemento, 'explorador') }} aria-label="Explorador de competências">
            <ShareNodesOutline />
        </button>
        {/if}
        {#if podePerfilDiscente}
        <!-- Perfil discente: logo abaixo do Explorador de competências (saiu do Relatório). -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Perfil discente', aoAbrir: (elemento) => abrir(elemento, 'perfil_discente') }} aria-label="Perfil discente">
            <BrainOutline />
        </button>
        {/if}
        </div>
        <hr class="gs-atalhos-divisor-vertical" />
        <!-- 5. Projeto pedagógico de curso, modalidade de curso e curso
             (o curso fica debaixo da modalidade). -->
        <div class="gs-atalhos-grupo-cadastro">
        {#if podeFluxo('projeto')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Projeto pedagógico de curso', aoAbrir: (elemento) => abrir(elemento, 'projeto') }} aria-label="Projeto pedagógico de curso">
            <FileDocOutline />
        </button>
        {/if}
        {#if podeFluxo('curso_tipo')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Modalidade de curso', aoAbrir: (elemento) => abrir(elemento, 'curso_tipo') }} aria-label="Modalidade de curso">
            <SchoolOutline />
        </button>
        {/if}
        {#if podeFluxo('curso')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Curso', aoAbrir: (elemento) => abrir(elemento, 'curso') }} aria-label="Curso">
            <GraduationCapOutline />
        </button>
        {/if}
        {#if podeRelatorioCurso}
        <!-- Relatório de curso: logo abaixo de Curso (saiu do relatório de cursos). -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Relatório de curso', aoAbrir: (elemento) => abrir(elemento, 'relatorio_curso') }} aria-label="Relatório de curso">
            <FileChartBarOutline />
        </button>
        {/if}
        </div>
        </div>
        </section>
        </div>

        <!-- Separador vertical no meio da página. -->
        <hr class="gs-atalhos-divisor-vertical" />
        {/if}

        <!-- Metade direita: os serviços, que geram registros para análise e
             arquivamento. Sem view o plugin mostra só os seis envios por Acesso. -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-servicos">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-servicos">Serviços</h3>
        <!-- Serviços: os atalhos têm o quadrado e o rótulo um pouco maiores (os
             nomes são mais longos que os dos cadastros). -->
        <div class="gs-atalhos-grupo gs-atalhos-colunas gs-atalhos-colunas-4 gs-atalhos-servicos gs-atalhos-icones">
        <!-- Informe: o primeiro serviço da home restrita. -->
        {#if permiteAcesso('informe')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Formulário', aoAbrir: (elemento) => abrir(elemento, 'informe') }} aria-label="Formulário">
            <IconeInforme />
        </button>
        {/if}
        {#if permiteAcesso('publicacao')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Aviso', aoAbrir: (elemento) => abrir(elemento, 'publicacao') }} aria-label="Aviso">
            <IconePublicacao />
        </button>
        {/if}
        {#if permiteAcesso('programacao')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Programação', aoAbrir: (elemento) => abrir(elemento, 'programacao') }} aria-label="Programação">
            <CalendarWeekOutline />
        </button>
        {/if}
        {#if permiteAcesso('listapresenca')}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Lista de presença', aoAbrir: (elemento) => abrir(elemento, 'listapresenca') }} aria-label="Lista de presença">
            <ClipboardCheckOutline />
        </button>
        {/if}
        {#if permiteAcesso('diario')}
        <!-- Diário de aprendizagem: edita o plano dos discentes presentes
             nos eventos escolhidos. Ícone Lucide `notebook-pen`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Diário de aprendizagem', aoAbrir: (elemento) => abrir(elemento, 'diario') }} aria-label="Diário de aprendizagem">
            <BookOutline />
        </button>
        {/if}
        {#if permiteAcesso('rotina')}
        <!-- Diário de rotina: registros datados com legenda, turma, subturmas e
             unidades didáticas, no fluxo da modalidade escolhida. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Diário de rotina', aoAbrir: (elemento) => abrir(elemento, 'rotina') }} aria-label="Diário de rotina">
            <CalendarEditOutline />
        </button>
        {/if}
        {#if permiteAcesso('plano')}
        <!-- Cronograma de aprendizagem: um plano por curso vinculado à turma do
             discente, com unidades, ementas, conteúdos e competências. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" use:dica={{ texto: 'Cronograma de aprendizagem', aoAbrir: (elemento) => abrir(elemento, 'plano') }} aria-label="Cronograma de aprendizagem">
            <BookOpenReaderOutline />
        </button>
        {/if}
        </div>
        </section>
    </div>
</div>

<!-- Fora do .gs-app: o toast é a camada mais alta, acima do drawer (§7). -->
<ToastStack bind:this={toasts} />

{#if drawerAberto}
    <!-- O detalhe abre por cima do drawer esquerdo (§12) e não impede o fechamento dele.
         Fluxos abertos na página não têm fundo escurecido. -->
    {#if !naPagina}
    <div class="sys-painel-fundo" onclick={fechar} aria-hidden="true"></div>
    {/if}
    <!-- Só o Design do mapa usa o drawer largo: as demais telas — inclusive a
         avaliação da aprendizagem — seguem a largura padrão do canto esquerdo. -->
    <!-- Na página o contêiner é próprio (`gs-fluxo-pagina`), sem a classe do drawer
         fixo: o fluxo é uma seção da página, não um painel sobrescrito. -->
    <div class={naPagina ? 'gs-fluxo-pagina' : 'sys-painel'}
        class:gs-drawer-design={!naPagina && secaoAtiva === 'design'}
        role={naPagina ? 'region' : 'dialog'} aria-modal={naPagina ? undefined : 'true'}
        aria-labelledby={tituloDoFormulario || 'gs-drawer-titulo'} tabindex="-1" bind:this={painel}>
        {#if !tituloDoFormulario}
        <div class="sys-painel-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-drawer-titulo">{titulo}</h2>
            </div>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>{naPagina ? 'Voltar' : 'Fechar'}</button>
        </div>
        {/if}
        <div class="sys-painel-corpo gs-drawer-corpo">
            {#if itensAberto}
                <!-- Itens avaliativos: o classificador de questões e o upload em massa
                     das relações, sem etapas. -->
                <nav class="gs-menu" aria-label="Seções dos itens avaliativos">
                    <div class="gs-menu-grupo" role="group" aria-label="Itens avaliativos">
                        <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                            class:gs-menu-ativo={itensSecao === 'classificador'}
                            aria-label="Itens avaliativos" data-dica="Itens avaliativos"
                            aria-current={itensSecao === 'classificador' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'classificador')}>
                            <ClipboardListOutline />
                        </button>
                        <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                            class:gs-menu-ativo={itensSecao === 'upload'}
                            aria-label="Upload em massa das relações" data-dica="Upload em massa"
                            aria-current={itensSecao === 'upload' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'upload')}>
                            <UploadOutline />
                        </button>
                    </div>
                </nav>
            {:else}
                <nav class="gs-menu" aria-label="Seções do cadastro">
                    {#each itensMenu as item (item.valor)}
                        {#if secaoVisivel(item.valor)}
                        <button type="button" class="sys-botao sys-btn-quadrado gs-menu-item" use:dica
                            class:gs-menu-ativo={secaoAtiva === item.valor}
                            aria-label={item.rotulo} data-dica={item.rotulo}
                            aria-current={secaoAtiva === item.valor ? 'page' : undefined}
                            onclick={() => (secaoAtiva = item.valor)}>
                            {#if item.valor === 'novo'}
                                <PlusOutline />
                            {:else if item.valor === 'cadastrados'}
                                <ListOutline />
                            {:else if item.valor === 'upload'}
                                <UploadOutline />
                            {:else if item.valor === 'grade'}
                                <!-- Lucide `layout-grid`: grade curricular do curso. -->
                                <GridOutline />
                            {:else if item.valor === 'design'}
                                <!-- Lucide `pen-tool`: mapa da unidade didática e do currículo. -->
                                <PenNibOutline />
                            {:else if item.valor === 'arquivo'}
                                <!-- Lucide `archive`: importação do documento da unidade didática. -->
                                <ArchiveOutline />
                            {/if}
                        </button>
                        {/if}
                    {/each}
                </nav>
            {/if}

            <div class="gs-conteudo">
                <!-- Acesso é um formulário alternativo, não uma etapa: o seletor de etapas fica fora dele. -->
                {#if podeVer && passos.length > 1 && !itensAberto && fluxoCurricular !== 'avaliacao' && secaoAtiva !== 'design' && secaoAtiva !== 'arquivo' && secaoAtiva !== 'grade'}
                <div class="gs-passos">
                    <ul class="sys-etapas gs-steps gs-tipos" aria-label={rotuloEtapas}>
                        {#each passos as p (p.valor)}
                            <li class="sys-etapa" class:sys-etapa-ativa={passos.indexOf(p) <= indicePasso}>
                                <button type="button" class="gs-step-btn"
                                    aria-current={passoAtual === p.valor ? 'step' : undefined}
                                    onclick={() => irParaPasso(p.valor)}>
                                    {p.rotulo}
                                </button>
                            </li>
                        {/each}
                    </ul>

                    <div class="gs-nav-passos">
                        {#if indicePasso > 0}
                            <button type="button" class="sys-botao sys-botao-contorno" onclick={voltar}>Voltar</button>
                        {/if}
                        {#if indicePasso >= 0 && indicePasso < passos.length - 1}
                            <button type="button" class="sys-botao sys-botao-contorno" onclick={proximo}>Próximo</button>
                        {/if}
                    </div>
                </div>
                {/if}

                {#if itensAberto}
                    {#if itensSecao === 'classificador'}
                        <ClassificadorItens {config} aoErro={erro} aoSucesso={salvoClassificador} />
                    {:else if itensSecao === 'upload'}
                        <UploadRelacoes {config} aoErro={erro} aoImportado={salvoClassificador} />
                    {/if}
                {:else if fluxoCurricular !== null}
                    <!-- Gestão curricular: as telas de unidades, currículo e cursos, com
                         Design, Upload em massa e Arquivo próprios do fluxo de unidades. -->
                    {#if fluxoCurricular === 'avaliacao'}
                        {#if secaoAtiva === 'upload'}
                            <p class="sys-muted">
                                Envie um arquivo CSV com uma linha por nota. O contexto entra pelo Título
                                do curso, do projeto pedagógico, do currículo e da unidade didática; o
                                discente, pelo username, e a avaliação vazia é a nota da própria unidade.
                            </p>
                            <UploadMassa {config} entidade="livro_notas" aoImportado={salvoCurricular} />
                        {:else}
                            <AvaliacaoAprendizagem {config} aoErro={erro} aoSucesso={salvoCurricular} />
                        {/if}
                    {:else if secaoAtiva === 'grade'}
                        <GradeCurricular {config} />
                    {:else if secaoAtiva === 'design'}
                        {#if fluxoCurricular === 'unidades'}
                            <DesignUnidades {config} aoSalvo={salvoCurricular} />
                        {:else}
                            <DesignCurriculo {config} aoSalvo={salvoCurricular} />
                        {/if}
                    {:else if secaoAtiva === 'arquivo'}
                        <ArquivoUnidades {config} aoSalvo={salvoCurricular} />
                    {:else if secaoAtiva === 'upload'}
                        {#if fluxoCurricular === 'unidades'}
                            <p class="sys-muted">
                                Envie um arquivo CSV com as linhas da etapa escolhida. O título das quatro
                                etapas é gerado pelo sistema: a coluna <code>codigo</code> é só referência.
                                Importe na ordem do currículo — unidade, ementa e elemento.
                            </p>
                            <UploadMassa {config} entidade={etapaCurricular as EntidadeUnidade} aoImportado={salvoCurricular} />
                        {:else if fluxoCurricular === 'curriculos'}
                            <p class="sys-muted">
                                Envie um arquivo CSV com as linhas da etapa escolhida. O título das etapas é
                                gerado pelo sistema: a coluna <code>codigo</code> é só referência. Importe na
                                ordem do fluxo — módulo, tipo de período, currículo, vínculo,
                                pré-requisitos, modalidade de avaliação e avaliação da aprendizagem.
                            </p>
                            <UploadMassa {config} entidade={passoUpload} aoImportado={salvoCurricular} />
                        {:else if fluxoCurricular === 'cursos'}
                            <p class="sys-muted">
                                Envie um arquivo CSV com as linhas da etapa escolhida. O título do tipo e do
                                curso acadêmico é gerado pelo sistema: a coluna <code>codigo</code> é só
                                referência. Importe na ordem do fluxo — modalidade de curso, curso, projeto
                                pedagógico e vínculo do curso.
                            </p>
                            <UploadMassa {config} entidade={passoUpload} aoImportado={salvoCurricular} />
                        {/if}
                    {:else if secaoAtiva === 'novo'}
                        {#key `${fluxoCurricular}-${etapaCurricular}-${curricularEditando?.id ?? 0}`}
                            {#if fluxoCurricular === 'curriculos'}
                                <CurriculosForm {config} entidade={etapaCurricular as EntidadeCurriculo}
                                    registro={curricularEditando as RegistroCurriculo | null}
                                    versao={versaoCadastros}
                                    embutirLista={false}
                                    aoSalvo={salvoCurricular} aoCancelar={cancelarEdicaoCurricular}
                                    aoEditar={editarCurricular} aoDetalhar={abrirDetalheCurricular}
                                    aoErro={erro} />
                            {:else if fluxoCurricular === 'cursos'}
                                {#if etapaCurricular === 'projeto'}
                                    <ProjetosForm {config} registro={curricularEditando as RegistroProjeto | null}
                                        versao={versaoCadastros}
                                        aoSalvo={salvoCurricular} aoCancelar={cancelarEdicaoCurricular}
                                        aoEditar={editarCurricular} aoDetalhar={abrirDetalheCurricular}
                                        aoErro={erro} />
                                {:else}
                                    <CursosForm {config} entidade={etapaCurricular as EntidadeCursoAcademico}
                                        registro={curricularEditando as RegistroCursoAcademico | null}
                                        versao={versaoCadastros}
                                        aoSalvo={salvoCurricular} aoCancelar={cancelarEdicaoCurricular}
                                        aoEditar={editarCurricular} aoDetalhar={abrirDetalheCurricular}
                                        aoErro={erro} />
                                {/if}
                            {:else}
                                <UnidadesForm {config} entidade={etapaCurricular as EntidadeUnidade}
                                    registro={curricularEditando as RegistroUnidade | null}
                                    versao={versaoCadastros}
                                    aoTipo={(tipo: string) => (tipoUnidadeForm = tipo)}
                                    aoSalvo={salvoCurricular} aoCancelar={cancelarEdicaoCurricular}
                                    aoEditar={editarCurricular} aoDetalhar={abrirDetalheCurricular}
                                    aoErro={erro} />
                            {/if}
                        {/key}
                    {:else}
                        {#if fluxoCurricular === 'curriculos'}
                            <ListaCurriculos {config} entidade={etapaCurricular as EntidadeCurriculo} versao={versaoCadastros}
                                aoEditar={editarCurricular} aoErro={erro} aoSucesso={salvoCurricular}
                                aoDetalhar={abrirDetalheCurricular} />
                        {:else if fluxoCurricular === 'cursos'}
                            {#if etapaCurricular === 'projeto'}
                                <ListaProjetos {config} versao={versaoCadastros}
                                    aoEditar={editarCurricular} aoErro={erro} aoSucesso={salvoCurricular}
                                    aoDetalhar={abrirDetalheCurricular} />
                            {:else}
                                <ListaCursos {config} entidade={etapaCurricular as EntidadeCursoAcademico} versao={versaoCadastros}
                                    aoEditar={editarCurricular} aoErro={erro} aoSucesso={salvoCurricular}
                                    aoDetalhar={abrirDetalheCurricular} />
                            {/if}
                        {:else}
                            <ListaUnidades {config} entidade={etapaCurricular as EntidadeUnidade} versao={versaoCadastros}
                                aoEditar={editarCurricular} aoErro={erro} aoSucesso={salvoCurricular}
                                aoDetalhar={abrirDetalheCurricular} />
                        {/if}
                    {/if}
                {:else if autorizacoesAberta && secaoAtiva === 'novo'}
                    <Autorizacoes {config} aoSalvo={sucesso} aoErro={erro} />
                {:else if perfilDiscenteAberto && secaoAtiva === 'novo'}
                    <PerfilDiscenteGestao {config} podeGerir={config.podeGerir === true} />
                {:else if relatorioCursoAberto && secaoAtiva === 'novo'}
                    <RelatorioCursoGestao {config} />
                {:else if exploradorAberto && secaoAtiva === 'novo'}
                    {#key exploradorFiltros}
                        <ExploradorFormacao config={{ section: config.section, sesskey: config.sesskey, apiUrl: config.apiUrl }}
                            filtrosIniciais={exploradorFiltros} naPagina />
                    {/key}
                {:else if planoAberto && secaoAtiva === 'novo'}
                    <PlanoAprendizagem {config} unidadeinicial={planoUnidadeInicial}
                        eventosiniciais={planoEventosIniciais}
                        aoErro={erro} aoSucesso={(mensagem) => toasts?.mostrar('success', mensagem)} />
                {:else if metodologiaAberta && secaoAtiva === 'novo'}
                    {#key metodologiaEditando?.id ?? 0}
                        <MetodologiaForm {config} aoSalvo={salvoMetodologia} aoErro={erro}
                            registro={metodologiaEditando} aoCancelar={cancelarEdicaoMetodologia}
                            aoEditar={editarMetodologia} aoDetalhar={abrirDetalheMetodologia} />
                    {/key}
                {:else if livroAberto && secaoAtiva === 'novo'}
                    <LivroDigital {config} aoSalvo={(msg) => { sucesso(msg); }} />
                {:else if rotinaModalidadeAberta && secaoAtiva === 'novo'}
                    {#key rotinaModalidadeEditando?.id ?? 0}
                        <ModalidadeDiarioForm {config} diario="rotina" aoSalvo={salvoRotinaModalidade}
                            aoErro={erro} registro={rotinaModalidadeEditando}
                            aoCancelar={() => (rotinaModalidadeEditando = null)} />
                    {/key}
                {:else if listaModalidadeAberta && secaoAtiva === 'novo'}
                    {#key listaModalidadeEditando?.id ?? 0}
                        <ModalidadeDiarioForm {config} diario="lista" aoSalvo={salvoListaModalidade}
                            aoErro={erro} registro={listaModalidadeEditando}
                            aoCancelar={() => (listaModalidadeEditando = null)} />
                    {/key}
                {:else if perfilSocialAberto && secaoAtiva === 'novo'}
                    {#key perfilSocialEditando?.id ?? 0}
                        <PerfilSocialForm {config} aoSalvo={salvoPerfilSocial}
                            aoErro={erro} registro={perfilSocialEditando}
                            aoCancelar={() => (perfilSocialEditando = null)} />
                    {/key}
                {:else if caracteristicaSocialAberta && secaoAtiva === 'novo'}
                    {#key caracteristicaSocialEditando?.id ?? 0}
                        <CaracteristicaSocialForm {config} aoSalvo={salvoCaracteristicaSocial}
                            aoErro={erro} registro={caracteristicaSocialEditando}
                            aoCancelar={() => (caracteristicaSocialEditando = null)} />
                    {/key}
                {:else if configuracaoCognitivaAberta && secaoAtiva === 'novo'}
                    {#key configuracaoCognitivaEditando?.id ?? 0}
                        <ConfiguracaoCognitivaForm {config} aoSalvo={salvoConfiguracaoCognitiva}
                            aoErro={erro} registro={configuracaoCognitivaEditando}
                            aoCancelar={() => (configuracaoCognitivaEditando = null)} />
                    {/key}
                {:else if competenciaModalidadeAberta && secaoAtiva === 'novo'}
                    {#key competenciaModalidadeEditando?.id ?? 0}
                        <CompetenciaModalidadeForm {config} aoSalvo={salvoCompetenciaModalidade}
                            aoErro={erro} registro={competenciaModalidadeEditando}
                            aoCancelar={cancelarEdicaoCompetenciaModalidade} />
                    {/key}
                {:else if diarioAberto && secaoAtiva === 'novo'}
                    {#key 0}
                        <DiarioForm {config} aoSalvo={salvoDiario}
                            eventoInicial={diarioEventoInicial}
                            aoEventoInicial={() => (diarioEventoInicial = null)}
                            aoDetalharMetodologia={podeVer ? abrirDetalheMetodologia : undefined}
                            aoModal={(aberto) => (diarioModalAberto = aberto)}>
                            {#snippet detalhe()}
                                {#if detalheMetodologia}
                                    <DetalheMetodologia {config} registro={detalheMetodologia.registro}
                                        aoFechar={fecharDetalheMetodologia} />
                                {/if}
                            {/snippet}
                        </DiarioForm>
                    {/key}
                {:else if rotinaAberta && secaoAtiva === 'novo'}
                    {#key rotinaEditando?.id ?? 0}
                        <RotinaForm {config} aoSalvo={salvoRotina} aoErro={erro}
                            registro={rotinaEditando} aoCancelar={() => (rotinaEditando = null)} />
                    {/key}
                {:else if listaPresencaAberta && secaoAtiva === 'novo'}
                    {#key listaPresencaEditando?.enqueteid ?? 0}
                        <ListaPresencaForm {config} aoSalvo={salvoListaPresenca}
                            eventoInicial={listaPresencaEditando ? null : listaEventoInicial}
                            aoEventoInicial={() => (listaEventoInicial = null)}
                            registro={listaPresencaEditando}
                            aoCancelar={() => (listaPresencaEditando = null)} />
                    {/key}
                {:else if publicacaoAberta && secaoAtiva === 'novo' && etapaPublicacao === 'modalidade'}
                    {#key publicacaoEditando?.id ?? 0}
                        <PublicacaoModalidadeForm {config} aoSalvo={salvoPublicacao} registro={publicacaoEditando}
                            aoCancelar={cancelarEdicaoPublicacao} aoErro={erro} {aoDetalhar}
                            aoEditar={(id) => editarPublicacao('modalidade', id)} />
                    {/key}
                {:else if publicacaoAberta && secaoAtiva === 'novo'}
                    {#key publicacaoEditando?.id ?? 0}
                        <PublicacaoForm {config} aoSalvo={salvoPublicacao} aoErro={erro} {aoDetalhar}
                            registro={publicacaoEditando} aoCancelar={cancelarEdicaoPublicacao}
                            aoEditar={(item) => editarPublicacao('publicacao', item.id)} />
                    {/key}
                {:else if informeFluxoAberto && secaoAtiva === 'novo' && etapaInformeFluxo === 'tipo'}
                    {#key informeTipoEditando?.id ?? 0}
                        <InformeTipoForm {config} aoSalvo={salvoInforme} registro={informeTipoEditando}
                            aoCancelar={cancelarEdicaoInformeTipo} aoErro={erro}
                            aoEditar={editarTipoInforme} {aoDetalhar} />
                    {/key}
                {:else if informeFluxoAberto && secaoAtiva === 'novo' && etapaInformeFluxo === 'modalidade'}
                    {#key informeModalidadeEditando?.id ?? 0}
                        <ModalidadeChecklistInformeForm {config} aoSalvo={salvoInforme}
                            registro={informeModalidadeEditando} aoCancelar={cancelarEdicaoModalidadeInforme}
                            aoErro={erro} aoEditar={editarModalidadeInforme} />
                    {/key}
                {:else if informeFluxoAberto && secaoAtiva === 'novo' && etapaInformeFluxo === 'acao'}
                    <EstruturaForm {config} aoSalvo={salvoEstrutura} bind:passo={passoAcao}
                        registro={estruturaEditando} aoCancelar={cancelarEdicaoEstrutura}
                        aoErro={erro} aoEditar={editarAcao} {aoDetalhar} />
                {:else if informeFluxoAberto && secaoAtiva === 'novo' && etapaInformeFluxo === 'categoria'}
                    {#key `categoria-${categoriaLegendaEditando?.id ?? 0}`}
                        <CategoriaLegendaForm {config} registro={categoriaLegendaEditando}
                            aoSalvo={salvoInforme} aoCancelar={cancelarEdicaoCategoriaLegenda}
                            aoErro={erro} aoEditar={editarCategoriaLegenda} />
                    {/key}
                {:else if informeFluxoAberto && secaoAtiva === 'novo' && etapaInformeFluxo === 'legenda'}
                    {#key `${etapaInformeFluxo}-${legendaEditando?.id ?? 0}`}
                        <LegendaForm {config} registro={legendaEditando} aoSalvo={salvoInforme}
                            aoCancelar={cancelarEdicaoLegenda} aoErro={erro}
                            aoEditar={editarLegenda} />
                    {/key}
                {:else if informeAberto && secaoAtiva === 'novo' && etapaInforme === 'modalidade'}
                    {#key informeModalidadeTextoEditando?.id ?? 0}
                        <InformeModalidadeForm {config} aoSalvo={salvoInforme} registro={informeModalidadeTextoEditando}
                            aoCancelar={cancelarEdicaoInformeModalidade} aoErro={erro}
                            aoEditar={editarInformeModalidade} />
                    {/key}
                {:else if informeAberto && secaoAtiva === 'novo'}
                    {#key informeEditando?.id ?? 0}
                        <InformeForm {config} aoSalvo={salvoInforme} registro={informeEditando}
                            aoCancelar={cancelarEdicaoInforme} aoErro={erro} aoEditar={editarInforme} />
                    {/key}
                {:else if estruturaAberta && secaoAtiva === 'novo' && passoEstrutura === 'contexto'}
                    {#key contextoEditando?.id ?? 0}
                        <ContextoForm {config} registro={contextoEditando}
                            aoSalvo={salvoContexto} aoCancelar={cancelarEdicaoContexto}
                            aoErro={erro} aoEditar={editarContexto}
                            aoDetalhar={(entidade, registro, gatilhoDetalhe) => aoDetalhar({ entidade, registro }, gatilhoDetalhe)} />
                    {/key}
                {:else if estruturaAberta && secaoAtiva === 'novo'}
                    <EstruturaForm {config} aoSalvo={salvoEstrutura} bind:passo={passoEstrutura}
                        registro={estruturaEditando} aoCancelar={cancelarEdicaoEstrutura}
                        aoErro={erro} aoEditar={(item) => editarEstrutura(passoEstrutura, item)}
                        {aoDetalhar} />
                {:else if especialidadeAberta && secaoAtiva === 'novo'}
                    <EspecialidadesForm {config} aoSalvo={salvoEspecialidade} bind:passo={passoEspecialidade}
                        registro={especialidadeEditando} aoCancelar={cancelarEdicaoEspecialidade}
                        aoErro={erro} aoEditar={editarEspecialidade} {aoDetalhar} />
                {:else if competenciaAberta && secaoAtiva === 'novo'}
                    {#key `${etapaCompetencia}-${competenciaEditando?.id ?? 0}`}
                        <CompetenciasForm {config} entidade={etapaCompetencia}
                            registro={competenciaEditando} aoSalvo={salvoCompetencia}
                            aoCancelar={cancelarEdicaoCompetencia} aoErro={erro}
                            aoEditar={editarCompetencia}
                            aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                                { competencia: registro.entidade, registro }, gatilhoDetalhe)} />
                    {/key}
                {:else if programacaoAberta && secaoAtiva === 'cadastrados'}
                    <!-- Cadastrados da programação: a lista da etapa aberta, com exclusão
                         em lote, Editar (na programação, abre o calendário da agenda
                         escolhida) e Detalhes. -->
                    <ListaProgramacao {config} entidade={etapaProgramacao} versao={versaoCadastros}
                        aoEditar={(registro) => editarProgramacao(registro.entidade, registro.id)}
                        aoErro={erro} aoSucesso={salvoProgramacao}
                        aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                            { programacao: registro.entidade, registro }, gatilhoDetalhe)} />
                {:else if docenciaAberta && secaoAtiva === 'cadastrados'}
                    <ListaDocencias {config} versao={versaoCadastros} aoEditar={editarDocencia}
                        aoErro={erro} aoSucesso={salvoDocencia} />
                {:else if metodologiaAberta && secaoAtiva === 'cadastrados'}
                    <BotaoExportar {config} entidade="metodologia" aoErro={erro} />
                    <ListaMetodologias {config} versao={versaoCadastros}
                        aoDetalhar={abrirDetalheMetodologia} aoEditar={editarMetodologia}
                        aoErro={erro} aoSucesso={salvoMetodologia} />
                {:else if listaPresencaAberta && secaoAtiva === 'cadastrados'}
                    <ListaPresencas {config} versao={versaoCadastros} aoErro={erro}
                        aoSucesso={salvoListaPresenca} {aoDetalhar} aoEditar={editarListaPresenca} />
                {:else if publicacaoAberta && secaoAtiva === 'cadastrados' && etapaPublicacao === 'modalidade'}
                    <ListaModalidadesPublicacao {config} versao={versaoCadastros}
                        aoEditar={(id) => editarPublicacao('modalidade', id)} aoErro={erro}
                        aoSucesso={salvoPublicacao} {aoDetalhar} />
                {:else if publicacaoAberta && secaoAtiva === 'cadastrados'}
                    <ListaPublicacoes {config} versao={versaoCadastros} aoErro={erro}
                        aoSucesso={salvoPublicacao} {aoDetalhar}
                        aoEditar={(item) => editarPublicacao('publicacao', item.id)} />
                {:else if informeAberto && secaoAtiva === 'cadastrados' && etapaInforme === 'modalidade'}
                    <ListaModalidadesInforme {config} versao={versaoCadastros}
                        aoEditar={editarInformeModalidade} aoErro={erro} aoSucesso={salvoInforme} {aoDetalhar} />
                {:else if informeAberto && secaoAtiva === 'cadastrados'}
                    <ListaInformes {config} versao={versaoCadastros} aoEditar={editarInforme}
                        aoErro={erro} aoSucesso={salvoInforme} />
                {:else if programacaoAberta && secaoAtiva === 'novo'}
                    {#key `${etapaProgramacao}-${programacaoEditando?.id ?? 0}`}
                        <ProgramacaoForm {config} entidade={etapaProgramacao}
                            registro={programacaoEditando} aoSalvo={salvoProgramacao}
                            aoCancelar={cancelarEdicaoProgramacao} />
                    {/key}
                {:else if docenciaAberta && secaoAtiva === 'novo'}
                    {#key docenciaEditando?.id ?? 0}
                        <DocenciaForm {config} aoSalvo={salvoDocencia} aoErro={erro}
                            registro={docenciaEditando} aoCancelar={cancelarEdicaoDocencia}
                            aoEditar={editarDocencia} />
                    {/key}
                {:else if secaoAtiva === 'novo'}
                    <FormularioCadastro {config} aoSalvo={salvo} aoCancelar={cancelarEdicao} bind:tipoAtivo
                        registro={registroEditando} aoErro={erro}
                        aoEditar={(cadastro) => editar(cadastro, tipoAtivo)} {aoDetalhar} />
                {:else}
                    <UploadMassa {config} entidade={passoUpload} aoImportado={sucesso} />
                {/if}

                <!-- Padrão do Novo grupo (§13): a lista de cadastrados do fluxo vem
                     logo abaixo do formulário, no lugar da seção Cadastrados. -->
                {#if secaoAtiva === 'novo' && cadastradosEmbutidos()}
                    <details class="sys-cartao gs-novo-card">
                        <summary class="gs-novo-resumo gs-lista-resumo">
                            <h4 class="gs-passo-subtitulo">{rotuloListaEmbutida()}</h4>
                            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
                        </summary>
                        <div class="sys-cartao-corpo gs-lista-corpo">
                        {#if rotinaModalidadeAberta}
                            <BotaoExportar {config} entidade="rotina_modalidade" aoErro={erro} />
                            <ListaModalidadesDiario {config} diario="rotina" versao={versaoCadastros}
                                aoEditar={(registro) => { rotinaModalidadeEditando = registro; secaoAtiva = 'novo'; }}
                                aoErro={erro} aoSucesso={salvoRotinaModalidade} />
                        {:else if listaModalidadeAberta}
                            <BotaoExportar {config} entidade="lista_modalidade" aoErro={erro} />
                            <ListaModalidadesDiario {config} diario="lista" versao={versaoCadastros}
                                aoEditar={(registro) => { listaModalidadeEditando = registro; secaoAtiva = 'novo'; }}
                                aoErro={erro} aoSucesso={salvoListaModalidade} />
                        {:else if perfilSocialAberto}
                            <BotaoExportar {config} entidade="perfil_social" aoErro={erro} />
                            <ListaPerfisSociais {config} versao={versaoCadastros}
                                aoEditar={editarPerfilSocial}
                                aoErro={erro} aoSucesso={salvoPerfilSocial} />
                        {:else if caracteristicaSocialAberta}
                            <BotaoExportar {config} entidade="caracteristica_social" aoErro={erro} />
                            <ListaCaracteristicasSociais {config} versao={versaoCadastros}
                                aoDetalhar={abrirDetalheCaracteristicaSocial}
                                aoEditar={editarCaracteristicaSocial}
                                aoErro={erro} aoSucesso={salvoCaracteristicaSocial} />
                        {:else if configuracaoCognitivaAberta}
                            <BotaoExportar {config} entidade="configuracao_cognitiva" aoErro={erro} />
                            <ListaConfiguracoesCognitivas {config} versao={versaoCadastros}
                                aoEditar={editarConfiguracaoCognitiva}
                                aoErro={erro} aoSucesso={salvoConfiguracaoCognitiva} />
                        {:else if competenciaModalidadeAberta}
                            <BotaoExportar {config} entidade="competencia_modalidade" aoErro={erro} />
                            <ListaModalidadesCompetencia {config} versao={versaoCadastros}
                                aoDetalhar={abrirDetalheCompetenciaModalidade}
                                aoEditar={editarCompetenciaModalidade}
                                aoErro={erro} aoSucesso={salvoCompetenciaModalidade} />
                        {:else if docenciaAberta}
                            <ListaDocencias {config} versao={versaoCadastros} aoEditar={editarDocencia}
                                aoErro={erro} aoSucesso={salvoDocencia} />
                        {:else if metodologiaAberta}
                            <BotaoExportar {config} entidade="metodologia" aoErro={erro} />
                            <ListaMetodologias {config} versao={versaoCadastros}
                                aoDetalhar={abrirDetalheMetodologia} aoEditar={editarMetodologia}
                                aoErro={erro} aoSucesso={salvoMetodologia} />
                        {:else if programacaoAberta}
                            <ListaProgramacao {config} entidade={etapaProgramacao} versao={versaoCadastros}
                                aoEditar={(registro) => editarProgramacao(registro.entidade, registro.id)}
                                aoErro={erro} aoSucesso={salvoProgramacao}
                                aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                                    { programacao: registro.entidade, registro }, gatilhoDetalhe)} />
                        {:else if informeAberto}
                            <ListaModalidadesInforme {config} versao={versaoCadastros}
                                aoEditar={editarInformeModalidade} aoErro={erro} aoSucesso={salvoInforme} {aoDetalhar} />
                        {:else if publicacaoAberta}
                            {#if etapaPublicacao === 'modalidade'}
                                <ListaModalidadesPublicacao {config} versao={versaoCadastros}
                                    aoEditar={(id) => editarPublicacao('modalidade', id)} aoErro={erro}
                                    aoSucesso={salvoPublicacao} {aoDetalhar} />
                            {:else}
                                <ListaPublicacoes {config} versao={versaoCadastros} aoErro={erro}
                                    aoSucesso={salvoPublicacao} {aoDetalhar} />
                            {/if}
                        {:else if diarioAberto}
                            <ListaDiariosPlano {config} versao={versaoCadastros} aoErro={erro}
                                aoSucesso={(mensagem) => toasts?.mostrar('success', mensagem)} />
                        {:else if rotinaAberta}
                            <ListaRotinas {config} versao={versaoCadastros} aoErro={erro}
                                aoSucesso={salvoRotina} aoDetalhar={abrirDetalheRotina}
                                aoEditar={editarRotina} />
                        {:else if listaPresencaAberta}
                            <ListaPresencas {config} versao={versaoCadastros} aoErro={erro}
                                aoSucesso={salvoListaPresenca} {aoDetalhar} aoEditar={editarListaPresenca} />
                        {:else if fluxoCurricular === 'curriculos'}
                            <ListaCurriculos {config} entidade={etapaCurricular as EntidadeCurriculo}
                                versao={versaoCadastros} aoEditar={editarCurricular} aoErro={erro}
                                aoSucesso={salvoCurricular} aoDetalhar={abrirDetalheCurricular} />
                        {:else if fluxoCurricular === 'cursos'}
                            {#if etapaCurricular === 'projeto'}
                                <ListaProjetos {config} versao={versaoCadastros}
                                    aoEditar={editarCurricular} aoErro={erro}
                                    aoSucesso={salvoCurricular} aoDetalhar={abrirDetalheCurricular} />
                            {:else}
                                <ListaCursos {config} entidade={etapaCurricular as EntidadeCursoAcademico}
                                    versao={versaoCadastros} aoEditar={editarCurricular} aoErro={erro}
                                    aoSucesso={salvoCurricular} aoDetalhar={abrirDetalheCurricular} />
                            {/if}
                        {:else if fluxoCurricular === 'unidades'}
                            <ListaUnidades {config} entidade={etapaCurricular as EntidadeUnidade}
                                versao={versaoCadastros} aoEditar={editarCurricular} aoErro={erro}
                                aoSucesso={salvoCurricular} aoDetalhar={abrirDetalheCurricular} />
                        {/if}
                        </div>
                    </details>
                {/if}
            </div>
        </div>
    </div>
{/if}

{#if alvoDetalhe}
    <DetalhesDrawer {config} tipo={alvoDetalhe.tipo} entidade={alvoDetalhe.entidade}
        enquete={alvoDetalhe.enquete} informe={alvoDetalhe.informe}
        especialidade={alvoDetalhe.especialidade} competencia={alvoDetalhe.competencia}
        programacao={alvoDetalhe.programacao}
        publicacao={alvoDetalhe.publicacao} listapresenca={alvoDetalhe.listapresenca}
        registro={alvoDetalhe.registro} aoFechar={fecharDetalhe} />
{/if}

<!-- Detalhe somente leitura do diário de rotina, elevado ao App como o do diário de instrução. -->
{#if detalheRotina}
    <DetalheRotinaDrawer {config} registro={detalheRotina.registro} aoFechar={fecharDetalheRotina} />
{/if}

<!-- Detalhe somente leitura da metodologia didática, com o passo a passo renderizado.
     Com o modal do diário aberto ele é desenhado dentro do <dialog> (top layer). -->
{#if detalheMetodologia && !diarioModalAberto}
    <DetalheMetodologia {config} registro={detalheMetodologia.registro}
        aoFechar={fecharDetalheMetodologia} />
{/if}

<!-- Detalhe somente leitura da característica social: uso nos formulários e auditoria. -->
{#if detalheCaracteristicaSocial}
    <DetalheCaracteristicaSocial {config} registro={detalheCaracteristicaSocial.registro}
        aoFechar={fecharDetalheCaracteristicaSocial} />
{/if}

<!-- Detalhe somente leitura da modalidade de competência, com a auditoria. -->
{#if detalheCompetenciaModalidade}
    <DetalheCompetenciaModalidade {config} registro={detalheCompetenciaModalidade.registro}
        aoFechar={fecharDetalheCompetenciaModalidade} />
{/if}

<!-- Detalhe somente leitura da gestão curricular, elevado ao App como o da gestão. -->
{#if detalheCurricular}
    {#if detalheCurricular.registro.entidade === 'projeto'}
        <DetalheProjeto registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular} />
    {:else if detalheCurricular.registro.entidade === 'curso_tipo' || detalheCurricular.registro.entidade === 'curso'
        || detalheCurricular.registro.entidade === 'curso_vinculo'}
        <DetalheCurso registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular} />
    {:else if detalheCurricular.registro.entidade === 'modulo' || detalheCurricular.registro.entidade === 'periodo'
        || detalheCurricular.registro.entidade === 'campo_curricular'
        || detalheCurricular.registro.entidade === 'curriculo' || detalheCurricular.registro.entidade === 'vinculo'
        || detalheCurricular.registro.entidade === 'avaliacao_tipo' || detalheCurricular.registro.entidade === 'avaliacao'}
        <DetalheCurriculo registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular} />
    {:else if detalheCurricular.registro.entidade === 'unidade'
        || detalheCurricular.registro.entidade === 'ementa'
        || detalheCurricular.registro.entidade === 'elemento'}
        <DetalheUnidade registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular}
            aoAbrirElemento={abrirElemento} />
    {/if}
{/if}

<style>
    /* Cadastros: oito grupos em colunas de atalhos, cada um separado do
       seguinte por um divisor vertical. */
    .gs-atalhos-cadastros {
        display: flex;
        align-items: stretch;
        justify-content: center;
        gap: 0.75rem;
        overflow-x: auto;
        max-width: 100%;
        padding-bottom: 0.35rem;
    }
    /* No máximo 4 atalhos por coluna: o grupo com mais itens (as modalidades)
       continua em colunas lado a lado, preenchidas de cima para baixo, antes
       do divisor seguinte. */
    .gs-atalhos-grupo-cadastro {
        display: grid;
        grid-auto-flow: column;
        grid-template-rows: repeat(4, max-content);
        grid-auto-columns: max-content;
        align-content: start;
        justify-items: center;
        gap: 0.5rem;
    }
    @media (max-width: 900px) {
        .gs-atalhos-cadastros {
            flex-wrap: wrap;
            justify-content: flex-start;
            overflow-x: visible;
            padding-bottom: 0;
        }
    }
    /* Atalhos em duas metades: Cadastros e Currículo à esquerda, Serviços à
       direita, com um divisor vertical no meio da página. */
    .gs-atalhos-duplo {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 1px minmax(0, 1fr);
        align-items: stretch;
        gap: 1.5rem;
    }
    .gs-atalhos-coluna {
        display: flex;
        flex-direction: column;
        gap: 1.5rem;
        min-width: 0;
    }
    /* Sem view só existe o grupo Serviços: ocupa a largura toda, sem coluna vazia. */
    .gs-atalhos-duplo > .gs-atalhos-secao:only-child {
        grid-column: 1 / -1;
    }
    .gs-atalhos-divisor-vertical {
        width: 0;
        height: 100%;
        margin: 0;
        border: 0;
        border-left: 1px solid var(--color-base-300);
        align-self: stretch;
    }
    .gs-atalhos-secao {
        display: flex;
        flex-direction: column;
        gap: 0.85rem;
        width: 100%;
    }
    .gs-atalhos-rotulo {
        margin: 0;
        text-align: center;
        font-size: 1rem;
        font-weight: 650;
        color: var(--sys-dark);
    }
    .gs-atalhos-grupo {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 1.25rem;
    }
    /* Colunas de atalhos preenchidas de cima para baixo, para os quadrados e os
       rótulos ficarem alinhados na vertical. A rolagem
       horizontal aparece só quando as colunas não cabem na largura da página.
       O seletor composto vence o `.gs-atalhos-grupo` acima (mesma
       especificidade do escopo, ordem depois). */
    .gs-atalhos-grupo.gs-atalhos-colunas {
        display: grid;
        grid-auto-flow: column;
        grid-template-rows: repeat(4, auto);
        grid-auto-columns: max-content;
        align-items: center;
        /* Centraliza quando as colunas cabem e alinha à esquerda quando passam
           da largura (senão o início ficaria inalcançável na rolagem). */
        justify-content: center;
        justify-content: safe center;
        gap: 0.5rem 1.5rem;
        overflow-x: auto;
        padding-bottom: 0.35rem;
        min-width: 0;
        max-width: 100%;
    }
    /* Serviços: no máximo 4 atalhos por coluna. */
    .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-colunas-4 {
        grid-template-rows: repeat(4, auto);
    }
    /* Em telas estreitas a coluna vira grade de linhas: cada atalho mantém o
       quadrado e o rótulo na mesma linha, sem espremer o texto. */
    @media (max-width: 900px) {
        .gs-atalhos-duplo {
            grid-template-columns: minmax(0, 1fr);
        }
        .gs-atalhos-divisor-vertical {
            display: none;
        }
        .gs-atalhos-grupo.gs-atalhos-colunas,
        .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-colunas-4 {
            grid-auto-flow: row;
            grid-template-rows: none;
            grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr));
            overflow-x: visible;
            padding-bottom: 0;
        }
    }
    .gs-atalhos-divisor {
        width: 100%;
        margin: 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }
    /* Sidebar de itens avaliativos: uma coluna só, com os dois atalhos. */
    .gs-menu-grupo {
        display: grid;
        gap: 0.35rem;
        justify-items: center;
    }
    /* Cadastros: atalhos **só com o ícone** — o nome fica no `aria-label` e no
       tooltip de clique da ação `dica` (§12), e a grade acompanha o quadrado de
       3rem em vez de reservar espaço para o texto. */
    .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-icones {
        grid-auto-columns: 3rem;
        gap: 0.5rem 0.75rem;
    }
    @media (max-width: 900px) {
        .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-icones {
            grid-template-columns: repeat(auto-fill, 3rem);
            justify-content: start;
        }
    }
    /* Serviços: o ícone é maior (4,5rem), então a coluna acompanha o quadrado. */
    .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-icones.gs-atalhos-servicos {
        grid-auto-columns: 4.5rem;
        gap: 0.65rem 0.9rem;
    }
    @media (max-width: 900px) {
        .gs-atalhos-grupo.gs-atalhos-colunas.gs-atalhos-icones.gs-atalhos-servicos {
            grid-template-columns: repeat(auto-fill, 4.5rem);
        }
    }
    /* Fluxo aberto na página: um contêiner próprio, no fluxo normal do
       documento — não é o `.sys-painel` fixo do drawer (mesmo sem CSS, a tela
       não cai no painel do canto esquerdo). O corpo cresce com o conteúdo: a
       rolagem é a da página. */
    .gs-fluxo-pagina {
        display: flex;
        flex-direction: column;
        gap: 1rem;
        margin-top: 1rem;
        padding: 1rem;
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
        box-shadow: var(--sys-sombra-card);
    }
    .gs-fluxo-pagina .sys-painel-corpo {
        flex: none;
        overflow: visible;
    }
    .gs-oculto {
        display: none;
    }
</style>
