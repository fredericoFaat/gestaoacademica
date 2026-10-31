<script lang="ts">
    import { tick } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import FormularioCadastro from './FormularioCadastro.svelte';
    import type { Passo } from './EstruturaForm.svelte';
    import UploadMassa from './UploadMassa.svelte';
    import EstruturaForm from './EstruturaForm.svelte';
    import EnquetesForm from './EnquetesForm.svelte';
    import InformeTipoForm from './InformeTipoForm.svelte';
    import ModalidadeChecklistInformeForm from './ModalidadeChecklistInformeForm.svelte';
    import LegendaForm from './LegendaForm.svelte';
    // Nova metodologia didática: cadastro com o passo a passo em HTML.
    import MetodologiaForm from './MetodologiaForm.svelte';
    import InformeForm from './InformeForm.svelte';
    import InformeModalidadeForm from './InformeModalidadeForm.svelte';

    import AcessoInforme from './AcessoInforme.svelte';
    import AcessoEnquete from './AcessoEnquete.svelte';
    import AcessoPublicacao from './AcessoPublicacao.svelte';
    import AcessoProgramacao from './AcessoProgramacao.svelte';

    import EspecialidadesForm from './EspecialidadesForm.svelte';
    import CompetenciasForm from './CompetenciasForm.svelte';
    import PerfilOcupacionalForm from './PerfilOcupacionalForm.svelte';
    import ContextoForm from './ContextoForm.svelte';
    import ProgramacaoForm from './ProgramacaoForm.svelte';
    import PublicacaoModalidadeForm from './PublicacaoModalidadeForm.svelte';
    import PublicacaoForm from './PublicacaoForm.svelte';
    import ListaPresencaForm from './ListaPresencaForm.svelte';
    // Diário de instrução: a lista de presença com fatos observados por estudante.
    import DiarioForm from './DiarioForm.svelte';
    import DetalheDiario from './DetalheDiario.svelte';
    import DetalheMetodologia from './DetalheMetodologia.svelte';
    import ClassificadorItens from './ClassificadorItens.svelte';
    import UploadRelacoes from './UploadRelacoes.svelte';
    // Itens avaliativos e neuroaprendizagem ficam na pasta curricular, junto das
    // telas que eles alimentam (unidades didáticas e avaliação da aprendizagem).
    import NeuroAtividadesForm from '../curricular/NeuroAtividadesForm.svelte';
    import ListaNeuroAtividades from '../curricular/ListaNeuroAtividades.svelte';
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
    import DesignUnidades from '../curricular/DesignUnidades.svelte';
    import DesignCurriculo from '../curricular/DesignCurriculo.svelte';
    import ArquivoUnidades from '../curricular/ArquivoUnidades.svelte';
    import AvaliacaoAprendizagem from '../curricular/AvaliacaoAprendizagem.svelte';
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
    import ToastStack from './ToastStack.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import type { DadosDetalhe, DiarioResumo, EntidadeDiario, DetalheEnquete, DetalheProgramacao, DetalhePublicacao, InformeResumo, EntidadeCompetencia, EntidadeCsv, EntidadeEnquete, EntidadeEspecialidade, EntidadeEstrutura, EntidadeInforme, EntidadeListaPresenca, EntidadeProgramacao, EntidadePublicacao, ItemEstrutura, Metodologia, ModalidadeChecklistInforme, ModalidadeInforme, Registro, RegistroCompetencia, RegistroEspecialidade, RegistroEstrutura, RegistroContexto, RegistroLegenda, RegistroPerfilOcupacional, RegistroProgramacao, RegistroNeuroAtividade, TipoCadastro, TipoFluxo } from './types';

    // A etapa é compartilhada entre o formulário, a lista e o upload de cada fluxo.
    type PassoFluxo = TipoCadastro | Passo | EntidadeEnquete | EntidadeInforme | EntidadeEspecialidade
        | EntidadeCompetencia | EntidadeProgramacao | EntidadePublicacao
        | EntidadeListaPresenca | EntidadeDiario | EntidadeCurriculo | EntidadeProjeto | EntidadeCursoAcademico
        | EntidadeUnidade | PassoLegenda | 'metodologia';
    /**
     * Etapa da legenda no atalho da modalidade de fluxo, separada da modalidade de fluxo
     * (`tipo`) e da modalidade de check-list.
     */
    type PassoLegenda = 'legenda';
    type ItemPasso = { valor: PassoFluxo; rotulo: string };
    /** Fluxos de gestão curricular, com as suas próprias etapas. */
    type FluxoCurricular = 'unidades' | 'curriculos' | 'cursos' | 'avaliacao';
    type EtapaCurricular = EntidadeUnidade | EntidadeCurriculo | EntidadeProjeto | EntidadeCursoAcademico;
    /** Fluxo aberto no drawer: um por atalho da tela. */
    type Fluxo = 'grupos' | 'estrutura' | 'enquete' | 'informe' | 'informefluxo' | 'especialidade'
        | 'competencia' | 'programacao' | 'publicacao' | 'listapresenca' | 'diario' | 'metodologia' | 'itens'
        | FluxoCurricular;
    // Grupos, turmas e subturmas têm um atalho próprio cada um: o drawer abre já
    // no tipo escolhido, com uma etapa só (a de cadastro).
    type Modo = Exclude<Fluxo, 'itens'> | 'itens' | 'grupo' | 'turma' | 'subturma'
        | 'setor' | 'ocupacao' | 'perfil_ocupacional' | 'contexto' | 'quadro' | 'certificacao'
        | 'perfil' | 'funcao_cognitiva' | 'tipo' | 'checklist' | 'legenda' | 'acao'
        // Cursos e projetos pedagógicos: um atalho por cadastro, cada um abrindo o
        // mesmo fluxo na etapa única dele.
        | 'curso_tipo' | 'curso' | 'projeto' | 'curso_vinculo'
        // Modalidade de enquete, de informe e de publicação: atalho próprio, sem o
        // envio do registro.
        | 'enquetemodalidade' | 'informemodalidade' | 'publicacaomodalidade'
        // Agenda e modalidade de horário: os cadastros de apoio da programação,
        // cada um com atalho próprio.
        | 'agenda' | 'horariomodalidade'
        // Nova ementa e Novo conteúdo curricular: atalhos próprios que abrem o
        // fluxo de unidades na etapa única do cadastro.
        | 'ementa' | 'conteudo'
        // Currículo: um atalho por cadastro, cada um abrindo o fluxo do currículo
        // na etapa única dele. O prefixo evita colisão com 'avaliacao' (o fluxo
        // da Avaliação da aprendizagem) e com os demais atalhos.
        | 'curr_modulo' | 'curr_periodo' | 'curr_curriculo' | 'curr_vinculo'
        | 'curr_prerequisito' | 'curr_avaliacao_tipo' | 'curr_avaliacao';

    /** A Nova ementa abre o fluxo de unidades só na etapa da ementa (§12). */
    let ementaSomente = $state(false);
    /** Os atalhos do currículo abrem o fluxo só na etapa do seu cadastro (§12). */
    let curriculoSomente = $state(false);
    /** O Novo conteúdo curricular abre o fluxo de unidades só na etapa dele. */
    let conteudoSomente = $state(false);

    let { config }: { config: ConfigApp } = $props();

    /**
     * Sem `view` a tela abre restrita: só a seção Acesso dos cinco fluxos de
     * envio (§15), sem sidebar de cadastro nem etapas.
     */
    let podeVer = $derived(config.podeVer !== false);

    let drawerAberto = $state(false);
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
    // Detalhe somente leitura elevado ao App: continua aberto quando o drawer esquerdo fecha,
    // porque não é mais descendente do bloco {#if drawerAberto} (§12).
    let alvoDetalhe = $state<(DadosDetalhe & { gatilho: HTMLElement | null }) | null>(null);
    // Fluxo da estrutura organizacional: setor, ocupação, ação, perfil ocupacional e
    // contexto ocupacional, em painel próprio no drawer.
    let estruturaAberta = $state(false);
    // Registro da estrutura em edição; o formulário recebe a entidade e os campos completos.
    let estruturaEditando = $state<RegistroEstrutura | null>(null);
    // Perfil ocupacional e contexto ocupacional em edição: cada um tem formulário próprio.
    let perfilOcupacionalEditando = $state<RegistroPerfilOcupacional | null>(null);
    let contextoEditando = $state<RegistroContexto | null>(null);
    // Fluxo de enquetes: modalidade e enquete, no mesmo drawer.
    let enqueteAberta = $state(false);
    // Etapa do drawer de enquete (Modalidade ou Enquete): define a lista de Cadastrados.
    let etapaEnquete = $state<EntidadeEnquete>('modalidade');
    // Registro de enquete em edição (modalidade ou enquete): o formulário abre já preenchido.
    let enqueteEditando = $state<DetalheEnquete | null>(null);
    // Passo da estrutura (Setor, Ocupação, Ação, Perfil ocupacional ou Contexto): define
    // qual tela e qual lista aparecem em Cadastrados.
    let passoEstrutura = $state<Passo>('setor');
    // Fluxo de informes: tipo, modalidade de check-list e informe, no mesmo drawer.
    let informeAberto = $state(false);
    let etapaInforme = $state<EntidadeInforme>('informe');
    // Atalho "Nova modalidade de fluxo, check-list, legenda e ações": a modalidade de fluxo, a modalidade
    // de check-list e a legenda, separados do Novo informe (que ficou com a etapa
    // Informe).
    let informeFluxoAberto = $state(false);
    let etapaInformeFluxo = $state<'tipo' | 'modalidade' | 'legenda' | 'acao'>('tipo');
    // A etapa Ação usa o EstruturaForm, que recebe o passo por bind.
    let passoAcao = $state<Passo>('acao');
    // Legenda em edição, vinda da lista de Cadastrados.
    let legendaEditando = $state<RegistroLegenda | null>(null);
    // Modalidade de fluxo em edição: o formulário abre já preenchido com a fila.
    let informeTipoEditando = $state<TipoFluxo | null>(null);
    // Informe em edição, vindo da lista de Cadastrados.
    let informeEditando = $state<InformeResumo | null>(null);
    // Modalidade de check-list do informe em edição, vindo da lista de Cadastrados.
    let informeModalidadeEditando = $state<ModalidadeChecklistInforme | null>(null);
    // Modalidade de informe (áreas de texto) em edição, vindo da lista do Novo informe.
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
    // Fluxo de publicações: tipo, modalidade e publicação, no mesmo drawer.
    let publicacaoAberta = $state(false);
    let etapaPublicacao = $state<EntidadePublicacao>('modalidade');
    // Tipo ou modalidade de publicação em edição: o formulário abre já preenchido.
    let publicacaoEditando = $state<DetalhePublicacao | null>(null);
    // Fluxo de listas de presença: etapa única. O tipo é uma modalidade de fluxo,
    // escolhida no próprio formulário da lista.
    let listaPresencaAberta = $state(false);
    let etapaListaPresenca = $state<EntidadeListaPresenca>('lista');
    // Fluxo do diário de instrução: uma etapa, com os fatos observados por estudante.
    let diarioAberto = $state(false);
    // Diário aberto no detalhe somente leitura, elevado ao App como o curricular.
    let detalheDiario = $state<{ registro: DiarioResumo; gatilho: HTMLElement | null } | null>(null);
    // Fluxo da nova metodologia didática: cadastro simples, com a lista no fim
    // do próprio formulário.
    let metodologiaAberta = $state(false);
    // Metodologia em edição, vinda da lista embutida.
    let metodologiaEditando = $state<Metodologia | null>(null);
    // Metodologia no detalhe somente leitura, elevada ao App como o diário.
    let detalheMetodologia = $state<{ registro: Metodologia; gatilho: HTMLElement | null } | null>(null);
    // Fluxo de itens avaliativos e neuroaprendizagem: a sidebar tem duas seções —
    // o classificador de itens (como estava) e as atividades de neuroaprendizagem.
    let itensAberto = $state(false);
    let itensSecao = $state<'classificador' | 'upload' | 'novo' | 'cadastrados'>('classificador');
    // Atividade de neuroaprendizagem em edição, vinda da lista.
    let neuroEditando = $state<RegistroNeuroAtividade | null>(null);
    // Fluxo curricular: um dos quatro atalhos; null quando o drawer abriu outro fluxo.
    let fluxoCurricular = $state<FluxoCurricular | null>(null);
    let etapaCurricular = $state<EtapaCurricular>('unidade');
    // Etapas curriculares cuja lista de cadastrados fica no fim do formulário Novo.
    const etapasEmbutidas: string[] = ['modulo', 'periodo', 'curriculo', 'vinculo', 'prerequisito', 'avaliacao',
        'avaliacao_tipo'];
    // Etapas de cursos com a lista no fim do formulário Novo.
    const etapasEmbutidasCursos: string[] = ['curso_tipo', 'curso', 'projeto'];
    // Registro curricular em edição (tipo, unidade, ementa, currículo, curso...).
    let curricularEditando = $state<RegistroPedagogico | null>(null);
    // Detalhe curricular: a seção tem telas de detalhe próprias, com o foco de retorno.
    let detalheCurricular = $state<{ registro: RegistroPedagogico; gatilho: HTMLElement | null } | null>(null);

    // Sidebar de ícones (§12): cada item tem nome em aria-label e tooltip em data-dica.
    type Secao = 'novo' | 'cadastrados' | 'upload' | 'design' | 'arquivo' | 'acesso';
    let secaoAtiva = $state<Secao>('novo');
    const itensMenu: { valor: Secao; rotulo: string }[] = [
        { valor: 'novo', rotulo: 'Novo' },
        { valor: 'cadastrados', rotulo: 'Cadastrados' },
        { valor: 'upload', rotulo: 'Upload em massa' },
        // Seções da gestão curricular: o mapa (Design) e a importação do ODT da
        // unidade didática (Arquivo) existem só no fluxo de unidades.
        { valor: 'design', rotulo: 'Design' },
        { valor: 'arquivo', rotulo: 'Arquivo' },
        // Seção exclusiva dos fluxos de enquete, informe, publicação, programação,
        // lista de presença e diário de instrução: formulário alternativo de envio.
        { valor: 'acesso', rotulo: 'Acesso' },
    ];

    // Etapas de cada fluxo: o shell do drawer é a fonte única, para persistirem
    // em Novo, Cadastrados e Upload em massa (AGENTS.md §12 e §13).
    const passosGrupos: ItemPasso[] = [
        { valor: 'grupo', rotulo: 'Grupo' },
        { valor: 'turma', rotulo: 'Turma' },
        { valor: 'subturma', rotulo: 'Subturma' },
    ];
    // Cada atalho da estrutura abre uma etapa única: sem seletor de etapas (§13).
    // A enquete não tem etapa de tipo: a modalidade escolhe uma modalidade de fluxo, que
    // define a fila de tarefas. A modalidade e o envio têm atalho próprio, cada um
    // com a sua etapa única — sem seletor de etapas (§13).
    const ROTULOS_ENQUETE: Record<EntidadeEnquete, string> = {
        modalidade: 'Modalidade de enquete',
        enquete: 'Enquete',
    };
    let passosEnquete: ItemPasso[] = $derived([
        { valor: etapaEnquete, rotulo: ROTULOS_ENQUETE[etapaEnquete] ?? 'Enquete' },
    ]);
    const ROTULOS_INFORME: Record<string, string> = {
        modalidade: 'Modalidade de informe',
        informe: 'Informe',
    };
    let passosInforme: ItemPasso[] = $derived([
        { valor: etapaInforme, rotulo: ROTULOS_INFORME[etapaInforme] ?? 'Informe' },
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
    // A publicação não tem etapa de tipo: a modalidade escolhe uma modalidade de fluxo,
    // que define a fila de tarefas. A modalidade e o envio têm atalho próprio.
    const ROTULOS_PUBLICACAO: Record<EntidadePublicacao, string> = {
        modalidade: 'Modalidade de publicação',
        publicacao: 'Publicação',
    };
    let passosPublicacao: ItemPasso[] = $derived([
        { valor: etapaPublicacao, rotulo: ROTULOS_PUBLICACAO[etapaPublicacao] ?? 'Publicação' },
    ]);
    const passosUnidades: ItemPasso[] = [
        { valor: 'unidade', rotulo: 'Unidade didática' },
        { valor: 'ementa', rotulo: 'Ementa' },
        { valor: 'elemento', rotulo: 'Conteúdo curricular' },
    ];
    const passosCurriculos: ItemPasso[] = [
        { valor: 'modulo', rotulo: 'Módulo' },
        { valor: 'periodo', rotulo: 'Período' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'vinculo', rotulo: 'Vínculos' },
        { valor: 'prerequisito', rotulo: 'Pré-requisitos' },
        { valor: 'avaliacao_tipo', rotulo: 'Modalidade de avaliação' },
        { valor: 'avaliacao', rotulo: 'Avaliação' },
    ];
    // Rótulos do fluxo de unidades: mapas em vez de cadeia de ternários, como nos
    // demais fluxos. O título muda por etapa e por seção (Novo x Cadastrados).
    const CADASTRADOS_UNIDADES: Record<EntidadeUnidade, string> = {
        unidade: 'Unidades didáticas cadastradas',
        ementa: 'Ementas cadastradas',
        elemento: 'Conteúdos curriculares cadastrados',
    };
    const NOVO_UNIDADES: Record<EntidadeUnidade, string> = {
        unidade: 'Nova unidade didática',
        ementa: 'Nova ementa',
        elemento: 'Novo conteúdo curricular',
    };
    const NOMES_DESIGN: Record<FluxoCurricular, string> = {
        unidades: 'unidade didática',
        curriculos: 'currículo',
        cursos: 'cursos e projetos pedagógicos',
        avaliacao: 'avaliação da aprendizagem',
    };
    // Cursos e projetos pedagógicos têm um atalho por cadastro: o título do drawer
    // e a etapa única seguem o cadastro do atalho aberto.
    const NOVO_CURSOS: Record<EntidadeCursoAcademico, string> = {
        curso_tipo: 'Nova modalidade de curso',
        curso: 'Novo curso',
        projeto: 'Novo projeto pedagógico de curso',
        curso_vinculo: 'Novo vínculo de curso',
    };
    const NOMES_CURRICULOS: Record<EntidadeCurriculo, string> = {
        modulo: 'módulo',
        periodo: 'período',
        curriculo: 'currículo',
        vinculo: 'vínculos do currículo',
        prerequisito: 'pré-requisitos da unidade didática',
        avaliacao_tipo: 'modalidade de avaliação',
        avaliacao: 'avaliação',
    };
    // Título do drawer nos atalhos por cadastro do currículo (Novo módulo, Novo
    // período, ...), como NOVO_CURSOS faz nos cursos.
    const NOVO_CURRICULOS: Record<EntidadeCurriculo, string> = {
        modulo: 'Novo módulo',
        periodo: 'Novo período',
        curriculo: 'Novo currículo',
        vinculo: 'Novo vínculo do currículo',
        prerequisito: 'Novo pré-requisito',
        avaliacao_tipo: 'Nova modalidade de avaliação',
        avaliacao: 'Nova avaliação',
    };

    // Grupos, turmas e subturmas não têm seletor de etapas: cada atalho abre o
    // formulário único do seu cadastro e a etapa não é escolha da tela.

    let fluxo: Fluxo = $derived(
        itensAberto ? 'itens'
            : fluxoCurricular ?? (
                metodologiaAberta ? 'metodologia'
                    : diarioAberto ? 'diario'
                    : listaPresencaAberta ? 'listapresenca'
                    : publicacaoAberta ? 'publicacao'
                    : programacaoAberta ? 'programacao'
                        : informeFluxoAberto ? 'informefluxo'
                            : informeAberto ? 'informe'
                            : enqueteAberta ? 'enquete'
                                : estruturaAberta ? 'estrutura'
                                    : especialidadeAberta ? 'especialidade'
                                        : competenciaAberta ? 'competencia' : 'grupos'),
    );
    // Só os fluxos com mais de uma etapa têm seletor: os atalhos de etapa única
    // (grupos, cadastros de base, serviços, cursos, avaliação e itens) devolvem vazio.
    let passos: ItemPasso[] = $derived(
        fluxoCurricular === 'unidades'
            ? (ementaSomente || conteudoSomente
                ? passosUnidades.filter((p) => p.valor === etapaCurricular)
                : passosUnidades)
            : fluxoCurricular === 'curriculos'
                ? (curriculoSomente
                    ? passosCurriculos.filter((p) => p.valor === etapaCurricular)
                    : passosCurriculos)
                : fluxo === 'enquete' ? passosEnquete
                    : fluxo === 'informe' ? passosInforme
                        : fluxo === 'programacao' ? passosProgramacao
                            : fluxo === 'publicacao' ? passosPublicacao : [],
    );
    let passoAtual: PassoFluxo = $derived(
        fluxo === 'metodologia' ? 'metodologia'
            : fluxo === 'diario' ? 'diario'
            : fluxoCurricular ? etapaCurricular
            : fluxo === 'listapresenca' ? etapaListaPresenca
                : fluxo === 'publicacao' ? etapaPublicacao
                    : fluxo === 'programacao' ? etapaProgramacao
                        : fluxo === 'informefluxo' ? etapaInformeFluxo
                            : fluxo === 'informe' ? etapaInforme
                            : fluxo === 'enquete' ? etapaEnquete
                                : fluxo === 'estrutura' ? passoEstrutura
                                    : fluxo === 'especialidade' ? passoEspecialidade
                                        : fluxo === 'competencia' ? etapaCompetencia : tipoAtivo,
    );
    let indicePasso = $derived(passos.findIndex((p) => p.valor === passoAtual));
    let rotuloEtapas = $derived(
        fluxo === 'metodologia' ? 'Etapa da metodologia didática'
            : fluxo === 'diario' ? 'Etapas do diário de instrução'
            : fluxoCurricular === 'unidades' ? 'Etapas da unidade didática'
            : fluxoCurricular === 'curriculos' ? 'Etapas do currículo'
                : fluxoCurricular === 'cursos' ? 'Etapas de cursos e projetos pedagógicos'
                    : fluxo === 'listapresenca' ? 'Etapas da lista de presença'
                        : fluxo === 'publicacao' ? 'Etapas da publicação'
                            : fluxo === 'programacao' ? 'Etapas da programação'
                                : fluxo === 'informefluxo' ? 'Etapa do cadastro de apoio ao fluxo'
                                    : fluxo === 'informe' ? 'Etapas do informe'
                                    : fluxo === 'enquete' ? 'Etapas da enquete'
                                        : fluxo === 'estrutura' ? 'Etapas da estrutura'
                                            : fluxo === 'especialidade' ? 'Etapas da especialidade'
                                                : fluxo === 'competencia' ? 'Etapas de competências, perfis e funções cognitivas' : 'Tipo de cadastro',
    );
    // Título do cabeçalho do drawer: uma função só, para os quatorze fluxos e as
    // suas seções (Antes era uma cadeia de ternários no markup).
    let titulo: string = $derived.by(() => {
        if (itensAberto) {
            return 'Itens avaliativos e atividades para neuroaprendizagem';
        }
        if (fluxoCurricular !== null) {
            if (fluxoCurricular === 'avaliacao') {
                return 'Avaliação da aprendizagem';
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
                // curso, Novo curso, Novo projeto pedagógico de curso, Novo vínculo).
                return NOVO_CURSOS[etapaCurricular as EntidadeCursoAcademico] ?? 'Novo curso';
            }
            if (fluxoCurricular === 'curriculos') {
                const nome = NOMES_CURRICULOS[etapaCurricular as EntidadeCurriculo] ?? '';
                if (curriculoSomente && secaoAtiva !== 'cadastrados') {
                    return NOVO_CURRICULOS[etapaCurricular as EntidadeCurriculo] ?? 'Novo';
                }
                if (secaoAtiva === 'cadastrados') {
                    return `Cadastrados: ${nome}`;
                }
                return etapaCurricular === 'modulo' || etapaCurricular === 'periodo'
                    ? `Novo ${nome}` : `Novo: ${nome}`;
            }
            const chave = etapaCurricular as EntidadeUnidade;
            return secaoAtiva === 'cadastrados'
                ? (CADASTRADOS_UNIDADES[chave] ?? '')
                : (NOVO_UNIDADES[chave] ?? '');
        }
        return metodologiaAberta ? 'Nova metodologia didática'
            : diarioAberto ? (secaoAtiva === 'acesso' ? 'Acesso ao diário de instrução'
                : 'Novo diário de instrução')
            : listaPresencaAberta ? 'Nova lista de presença'
            : publicacaoAberta ? (etapaPublicacao === 'modalidade'
                // A primeira etapa cadastra a modalidade, não a publicação: o título
                // acompanha o formulário.
                ? (publicacaoEditando ? 'Editar: Modalidade de publicação' : 'Nova modalidade de publicação')
                : 'Nova publicação')
                : programacaoAberta ? (secaoAtiva === 'acesso' ? 'Abrir programação'
                    : etapaProgramacao === 'agenda' ? 'Nova agenda'
                        : etapaProgramacao === 'modalidade' ? 'Nova modalidade de horário'
                            : 'Nova programação')
                    : informeFluxoAberto ? (etapaInformeFluxo === 'modalidade' ? 'Novo check-list'
                        : etapaInformeFluxo === 'legenda' ? 'Nova legenda'
                            : etapaInformeFluxo === 'acao' ? 'Nova ação' : 'Nova modalidade de fluxo')
                    : informeAberto
                        // As duas etapas levam os cadastrados no fim do próprio
                        // formulário: o título é sempre o do Novo/Editar.
                        ? (etapaInforme === 'modalidade'
                            ? (informeModalidadeTextoEditando ? 'Editar: Modalidade de informe' : 'Nova: Modalidade de informe')
                            : (informeEditando ? 'Editar informe' : 'Novo informe'))
                        : enqueteAberta ? (etapaEnquete === 'modalidade'
                            ? (enqueteEditando ? 'Editar: Modalidade de enquete' : 'Nova modalidade de enquete')
                            : (enqueteEditando ? 'Editar enquete' : 'Nova enquete'))
                            : estruturaAberta ? (passoEstrutura === 'ocupacao' ? 'Nova ocupação'
                                : passoEstrutura === 'perfil_ocupacional' ? 'Novo perfil ocupacional'
                                    : passoEstrutura === 'contexto' ? 'Novo contexto ocupacional' : 'Novo setor')
                                : especialidadeAberta ? (passoEspecialidade === 'especialidade' ? 'Nova especialidade'
                                    : passoEspecialidade === 'certificacao' ? 'Nova certificação' : 'Novo quadro')
                                    : competenciaAberta ? (etapaCompetencia === 'perfil' ? 'Novo perfil de egresso'
                                        : etapaCompetencia === 'funcao_cognitiva' ? 'Nova função cognitiva' : 'Nova competência')
                                        : tipoAtivo === 'turma' ? 'Nova turma'
                                            : tipoAtivo === 'subturma' ? 'Nova subturma' : 'Novo grupo';
    });
    // Upload em massa existe para todas as etapas; as entidades cujo nome da etapa
    // difere do nome da entidade CSV são mapeadas aqui. Currículo e cursos usam o
    // mapa compartilhado com as listas, para o arquivo e o botão não divergirem.
    let passoUpload: EntidadeCsv = $derived(
        fluxoCurricular === 'curriculos' ? CSV_CURRICULO[etapaCurricular as EntidadeCurriculo]
            : fluxoCurricular === 'cursos' ? CSV_CURSOS[etapaCurricular as EntidadeCursoAcademico]
            : fluxo === 'listapresenca'
            ? 'lista_presenca'
            : fluxo === 'publicacao'
            ? (etapaPublicacao === 'modalidade' ? 'publicacao_modalidade' : 'publicacao')
            : fluxo === 'informefluxo'
                ? (etapaInformeFluxo === 'tipo' ? 'fluxo_tipo'
                    : etapaInformeFluxo === 'acao' ? 'acao'
                        : etapaInformeFluxo === 'legenda' ? 'legenda' : 'informe_modalidade')
            // Diário de instrução: a etapa importa o registro entregue ao fluxo.
            : fluxo === 'diario' ? 'diario'
            // O Novo informe tem as duas etapas em csv::ENTIDADES: a modalidade (MINF) e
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
    async function abrir(evento: MouseEvent, modo: Modo = 'grupos'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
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
                            || modo === 'curr_curriculo' || modo === 'curr_vinculo'
                            || modo === 'curr_prerequisito' || modo === 'curr_avaliacao_tipo'
                            || modo === 'curr_avaliacao' ? 'curriculos'
                            : modo === 'cursos' || modo === 'curso_tipo' || modo === 'curso'
                                || modo === 'projeto' || modo === 'curso_vinculo' ? 'cursos' : null;
        itensAberto = modo === 'itens';
        itensSecao = 'classificador';
        // A estrutura organizacional tem quatro atalhos: cada um abre o drawer na
        // sua etapa única (Setor, Ocupação, Perfil ocupacional ou Contexto).
        estruturaAberta = modo === 'estrutura' || modo === 'setor' || modo === 'ocupacao'
            || modo === 'perfil_ocupacional' || modo === 'contexto';
        if (estruturaAberta) {
            passoEstrutura = modo === 'ocupacao' ? 'ocupacao'
                : modo === 'perfil_ocupacional' ? 'perfil_ocupacional'
                    : modo === 'contexto' ? 'contexto' : 'setor';
        }
        enqueteAberta = modo === 'enquete' || modo === 'enquetemodalidade';
        informeAberto = modo === 'informe' || modo === 'informemodalidade';
        // Modalidade de fluxo, check-list, legenda e ação têm um atalho próprio cada
        // um, com a etapa única do seu cadastro.
        informeFluxoAberto = modo === 'informefluxo' || modo === 'tipo' || modo === 'checklist'
            || modo === 'legenda' || modo === 'acao';
        // Cada atalho abre a etapa do seu cadastro: o Novo informe no informe, o
        // atalho da modalidade no cadastro da modalidade, e a modalidade de fluxo,
        // check-list e legenda na etapa da modalidade de fluxo.
        etapaEnquete = modo === 'enquetemodalidade' ? 'modalidade' : 'enquete';
        etapaInforme = modo === 'informemodalidade' ? 'modalidade' : 'informe';
        etapaInformeFluxo = modo === 'checklist' ? 'modalidade'
            : modo === 'legenda' ? 'legenda'
                : modo === 'acao' ? 'acao' : 'tipo';
        // Quadros, especialidades e certificações também têm um atalho por cadastro.
        especialidadeAberta = modo === 'especialidade' || modo === 'quadro' || modo === 'certificacao';
        if (especialidadeAberta) {
            passoEspecialidade = modo === 'quadro' ? 'quadro'
                : modo === 'certificacao' ? 'certificacao' : 'especialidade';
        }
        // Competências, perfis de egresso e funções cognitivas também têm um atalho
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
        metodologiaAberta = modo === 'metodologia';
        // O atalho da ementa abre o fluxo de unidades escondido atrás de uma
        // etapa só: sem Design nem Arquivo, que são da unidade didática.
        ementaSomente = modo === 'ementa';
        // O mesmo para o conteúdo curricular e para os atalhos do currículo:
        // uma etapa só e sem Design.
        conteudoSomente = modo === 'conteudo';
        curriculoSomente = modo.startsWith('curr_');
        // Cada atalho abre o drawer do seu tipo (grupo, turma ou subturma), sem
        // seletor de etapas: a sidebar e o formulário seguem o tipo escolhido.
        tipoAtivo = modo === 'turma' || modo === 'subturma' ? modo : 'grupo';
        estruturaEditando = null;
        perfilOcupacionalEditando = null;
        contextoEditando = null;
        enqueteEditando = null;
        informeTipoEditando = null;
        informeEditando = null;
        informeModalidadeTextoEditando = null;
        informeModalidadeEditando = null;
        legendaEditando = null;
        especialidadeEditando = null;
        competenciaEditando = null;
        programacaoEditando = null;
        publicacaoEditando = null;
        neuroEditando = null;
        metodologiaEditando = null;
        curricularEditando = null;
        if (fluxoCurricular !== null) {
            // Cada atalho abre o fluxo na sua etapa: unidades, currículo e, em cursos e
            // projetos pedagógicos, o cadastro do próprio atalho.
            secaoAtiva = 'novo';
            etapaCurricular = fluxoCurricular === 'unidades'
                ? (modo === 'ementa' ? 'ementa' : modo === 'conteudo' ? 'elemento' : 'unidade')
                : fluxoCurricular === 'curriculos'
                    ? (modo === 'curr_periodo' ? 'periodo'
                        : modo === 'curr_curriculo' ? 'curriculo'
                            : modo === 'curr_vinculo' ? 'vinculo'
                                : modo === 'curr_prerequisito' ? 'prerequisito'
                                    : modo === 'curr_avaliacao_tipo' ? 'avaliacao_tipo'
                                        : modo === 'curr_avaliacao' ? 'avaliacao' : 'modulo')
                    : modo === 'curso' ? 'curso'
                        : modo === 'projeto' ? 'projeto'
                            : modo === 'curso_vinculo' ? 'curso_vinculo' : 'curso_tipo';
        } else {
            // A seção Acesso só existe nos fluxos de enquete, informe, publicação,
            // programação e lista de presença: não pode ficar ativa ao trocar de fluxo.
            if (modo !== 'informe' && modo !== 'enquete' && modo !== 'publicacao' && modo !== 'programacao'
                && modo !== 'listapresenca' && modo !== 'diario' && secaoAtiva === 'acesso') {
                secaoAtiva = 'novo';
            }
            // As seções Design e Arquivo são só da gestão curricular.
            if (secaoAtiva === 'design' || secaoAtiva === 'arquivo') {
                secaoAtiva = 'novo';
            }
            // Usuário logado sem view só tem o envio pelo Acesso: o drawer já abre nele.
            if (!podeVer) {
                secaoAtiva = 'acesso';
            }
            // A seção do fluxo anterior pode não existir neste: nas etapas que embutem
            // as listas no fim do Novo não há Cadastrados, então abre em Novo.
            if (!secaoVisivel(secaoAtiva)) {
                secaoAtiva = podeVer ? 'novo' : 'acesso';
            }
        }
        drawerAberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita continua aberto (independente, §12). */
    async function fechar(): Promise<void> {
        drawerAberto = false;
        itensAberto = false;
        estruturaAberta = false;
        enqueteAberta = false;
        informeAberto = false;
        informeFluxoAberto = false;
        especialidadeAberta = false;
        competenciaAberta = false;
        programacaoAberta = false;
        publicacaoAberta = false;
        listaPresencaAberta = false;
        diarioAberto = false;
        metodologiaAberta = false;
        ementaSomente = false;
        conteudoSomente = false;
        curriculoSomente = false;
        fluxoCurricular = null;
        estruturaEditando = null;
        perfilOcupacionalEditando = null;
        contextoEditando = null;
        enqueteEditando = null;
        informeTipoEditando = null;
        informeEditando = null;
        informeModalidadeTextoEditando = null;
        informeModalidadeEditando = null;
        legendaEditando = null;
        especialidadeEditando = null;
        competenciaEditando = null;
        programacaoEditando = null;
        publicacaoEditando = null;
        neuroEditando = null;
        metodologiaEditando = null;
        curricularEditando = null;
        await tick();
        gatilho?.focus();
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

    /** Abre o detalhe somente leitura do diário, guardando o botão que o abriu. */
    function abrirDetalheDiario(registro: DiarioResumo, gatilhoDetalhe: HTMLElement): void {
        detalheDiario = { registro, gatilho: gatilhoDetalhe };
    }

    /** Fecha o detalhe do diário e devolve o foco ao botão "Detalhes". */
    async function fecharDetalheDiario(): Promise<void> {
        const alvo = detalheDiario?.gatilho ?? null;
        detalheDiario = null;
        await tick();
        if (alvo?.isConnected) {
            alvo.focus();
        } else {
            gatilho?.focus();
        }
    }

    /** Abre o detalhe somente leitura da metodologia, guardando o botão que o abriu. */
    function abrirDetalheMetodologia(registro: Metodologia, gatilhoDetalhe: HTMLElement): void {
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
        if (drawerAberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape' || !drawerAberto) return;
        // O detalhe da direita sai antes do drawer esquerdo (Esc em camadas, §12).
        if (detalheMetodologia !== null) {
            void fecharDetalheMetodologia();
            return;
        }
        if (detalheDiario !== null) {
            void fecharDetalheDiario();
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

    /** Abre o perfil ocupacional ou o contexto ocupacional na etapa dele. */
    function editarPerfilOcupacional(registro: RegistroPerfilOcupacional): void {
        passoEstrutura = 'perfil_ocupacional';
        perfilOcupacionalEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function editarContexto(registro: RegistroContexto): void {
        passoEstrutura = 'contexto';
        contextoEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoPerfilOcupacional(): void {
        perfilOcupacionalEditando = null;
    }

    function cancelarEdicaoContexto(): void {
        contextoEditando = null;
    }

    /** Abre a modalidade ou a enquete na etapa correspondente, com os campos completos vindos do backend. */
    async function editarEnquete(entidade: EntidadeEnquete, id: number): Promise<void> {
        const r = await operationApi<{ registro: DetalheEnquete }>(
            config.apiUrl, config.sesskey, 'enquete_detalhar', { entidade, id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaEnquete = entidade;
        enqueteEditando = r.registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoEnquete(): void {
        enqueteEditando = null;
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

    /** Abre a metodologia didática escolhida na lista, já preenchida para edição. */
    function editarMetodologia(registro: Metodologia): void {
        metodologiaEditando = registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoMetodologia(): void {
        metodologiaEditando = null;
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

    /** Salvar o perfil ocupacional ou o contexto limpa a edição e recarrega as listas. */
    function salvoPerfilOcupacional(mensagem: string): void {
        perfilOcupacionalEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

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

    /**
     * Acesso da programação: abre a Edição de programação da agenda escolhida.
     *
     * A programação é única por agenda, então o Acesso não cria outra: entra no
     * editor com os dias e eventos já gravados (o ProgramacaoCalendario carrega a
     * programação pelo `agendaid` do registro).
     */
    function abrirProgramacaoDaAgenda(agendaid: number): void {
        programacaoEditando = { id: agendaid, entidade: 'agenda', name: '', agendaid };
        etapaProgramacao = 'programacao';
        secaoAtiva = 'novo';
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

    /** Abre a modalidade de publicação na etapa dele, com os campos do backend. */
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

    /** Salvar a modalidade ou a publicação limpa a edição e recarrega as listas. */
    function salvoPublicacao(mensagem: string): void {
        publicacaoEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o diário recarrega a lista de Cadastrados. */
    function salvoDiario(mensagem: string): void {
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar os motivos ou a lista recarrega as listas. */
    function salvoListaPresenca(mensagem: string): void {
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar o quadro/especialidade limpa a edição e recarrega as listas. */
    function salvoEspecialidade(mensagem: string): void {
        especialidadeEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre a atividade de neuroaprendizagem na aba Novo, com os vínculos da lista. */
    function editarNeuro(registro: RegistroNeuroAtividade): void {
        itensSecao = 'novo';
        neuroEditando = registro;
    }

    function cancelarEdicaoNeuro(): void {
        neuroEditando = null;
    }

    /** Salvar a atividade de neuroaprendizagem limpa a edição e recarrega a lista. */
    function salvoNeuro(mensagem: string): void {
        neuroEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o registro curricular na seção Novo, no fluxo e na etapa dele. */
    function editarCurricular(registro: RegistroPedagogico, etapaDestino?: EtapaCurricular): void {
        if (registro.entidade === 'unidade' || registro.entidade === 'ementa'
            || registro.entidade === 'elemento') {
            fluxoCurricular = 'unidades';
        } else if (registro.entidade === 'modulo' || registro.entidade === 'periodo'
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
        if (fluxo === 'metodologia') {
            // A metodologia didática tem uma etapa só: clicar nela não troca nada.
            return;
        }
        if (fluxoCurricular !== null) {
            if (valor !== etapaCurricular) {
                curricularEditando = null;
            }
            // As etapas com lista embutida não têm seção Cadastrados: clicar nelas com
            // a seção ativa (outra etapa do currículo) volta para o formulário Novo.
            if ((etapasEmbutidas.includes(valor as string)
                    || (fluxoCurricular === 'cursos' && etapasEmbutidasCursos.includes(valor as string)))
                    && secaoAtiva === 'cadastrados') {
                secaoAtiva = 'novo';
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
        } else if (fluxo === 'enquete') {
            if (valor !== etapaEnquete) {
                enqueteEditando = null;
            }
            etapaEnquete = valor as EntidadeEnquete;
        } else if (fluxo === 'informefluxo') {
            if (valor !== etapaInformeFluxo) {
                informeTipoEditando = null;
                informeModalidadeEditando = null;
                legendaEditando = null;
                estruturaEditando = null;
            }
            etapaInformeFluxo = valor as 'tipo' | 'modalidade' | 'legenda' | 'acao';
        } else if (fluxo === 'informe') {
            if (valor !== etapaInforme) {
                informeEditando = null;
                informeModalidadeTextoEditando = null;
            }
            etapaInforme = valor as EntidadeInforme;
        } else if (fluxo === 'estrutura') {
            if (valor !== passoEstrutura) {
                estruturaEditando = null;
                perfilOcupacionalEditando = null;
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
        enqueteEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar as relações do classificador só avisa: as listas dele são próprias. */
    function salvoClassificador(mensagem: string): void {
        toasts?.mostrar('success', mensagem);
    }

    /** Salvar a metodologia avisa pelo toast: a lista embutida recarrega sozinha. */
    function salvoMetodologia(mensagem: string): void {
        toasts?.mostrar('success', mensagem);
    }

    /** Seção da sidebar visível no fluxo aberto (§12). */
    function secaoVisivel(valor: Secao): boolean {
        if (!podeVer) {
            return valor === 'acesso';
        }
        if (fluxoCurricular !== null) {
            // Design existe em unidades e currículo: as telas de cursos e de
            // avaliação da aprendizagem ainda não têm mapa.
            if (valor === 'design') {
                return !ementaSomente && !conteudoSomente && !curriculoSomente
                    && (fluxoCurricular === 'unidades' || fluxoCurricular === 'curriculos');
            }
            if (valor === 'novo') {
                return true;
            }
            // O fluxo de unidades leva as listas no fim de cada etapa Novo (§13),
            // como as etapas do currículo e as da modalidade/curso acadêmico com
            // lista embutida; as demais etapas continuam com a seção Cadastrados.
            if (valor === 'cadastrados') {
                if (fluxoCurricular === 'curriculos' && etapasEmbutidas.includes(etapaCurricular)) {
                    return false;
                }
                // Todas as etapas de cursos levam a lista no fim do Novo.
                if (fluxoCurricular === 'cursos') {
                    return false;
                }
                return fluxoCurricular !== 'unidades';
            }
            // Upload em massa acompanha as etapas com entidade de CSV (unidades,
            // currículo e cursos); Arquivo (documento da unidade) só em unidades.
            if (valor === 'upload') {
                return fluxoCurricular === 'unidades' || fluxoCurricular === 'curriculos'
                    || fluxoCurricular === 'cursos';
            }
            return valor === 'arquivo' && fluxoCurricular === 'unidades' && !ementaSomente;
        }
        if (valor === 'design' || valor === 'arquivo') {
            return false;
        }
        if (valor === 'upload') {
            // Todas as etapas dos serviços estão em csv::ENTIDADES — inclusive a lista
            // de presença, a modalidade de informe (MINF), o diário de instrução, a
            // legenda da modalidade de fluxo e a metodologia didática.
            return true;
        }
        // Acesso é o envio avulso do registro: não existe no atalho que só cadastra
        // a modalidade (§12).
        if (valor === 'acesso') {
            return listaPresencaAberta || diarioAberto
                || (programacaoAberta && etapaProgramacao === 'programacao')
                || (informeAberto && etapaInforme !== 'modalidade')
                || (enqueteAberta && etapaEnquete !== 'modalidade')
                || (publicacaoAberta && etapaPublicacao !== 'modalidade');
        }
        // Todos os fluxos de serviços e de cadastros de base levam os cadastrados no
        // fim do próprio formulário Novo e por isso não têm seção Cadastrados: a
        // seção só existe na gestão curricular (tratada acima).
        if (valor === 'cadastrados') {
            return false;
        }
        return true;
    }
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <div class="sys-card-atalho gs-atalhos gs-atalhos-duplo">
        <!-- Primeiro grupo: os serviços, que geram registros para análise e
             arquivamento. Sem view o plugin mostra só os cinco envios por Acesso. -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-servicos">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-servicos">Serviços</h3>
        <div class="gs-atalhos-grupo gs-atalhos-colunas">
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'informe')}>
            <IconeInforme />
            <span>{podeVer ? 'Novo informe' : 'Acesso ao informe'}</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'publicacao')}>
            <IconePublicacao />
            <span>{podeVer ? 'Nova publicação' : 'Acesso à publicação'}</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'enquete')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>{podeVer ? 'Nova enquete' : 'Acesso à enquete'}</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'programacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M16 2v4" /><path d="M8 2v4" /><path d="M3 10h18" />
                <path d="M8 14h.01" /><path d="M12 14h.01" /><path d="M16 14h.01" />
                <path d="M8 18h.01" /><path d="M12 18h.01" /><path d="M16 18h.01" />
            </svg>
            <span>{podeVer ? 'Nova programação' : 'Acesso à programação'}</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'listapresenca')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
            <span>{podeVer ? 'Nova lista de presença' : 'Acesso à lista de presença'}</span>
        </button>
        <!-- Diário de instrução: a lista de presença com fatos observados por
             estudante. Ícone Lucide `notebook-pen`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'diario')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M13.4 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7.4" />
                <path d="M2 6h4" /><path d="M2 10h4" /><path d="M2 14h4" /><path d="M2 18h4" />
                <path d="M21.378 5.626a1 1 0 1 0-3.004-3.004l-5.01 5.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z" />
            </svg>
            <span>{podeVer ? 'Novo diário de instrução' : 'Acesso ao diário de instrução'}</span>
        </button>
        </div>
        </section>

        {#if podeVer}
        <hr class="gs-atalhos-divisor" />

        <!-- Segundo grupo: os cadastros de base (pessoas, estrutura, catálogos). -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-cadastros">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-cadastros">Cadastros</h3>
        <!-- Colunas de até 4 atalhos, preenchidas de cima para baixo, para os
             quadrados e os rótulos ficarem alinhados na vertical. -->
        <div class="gs-atalhos-grupo gs-atalhos-colunas">
        <!-- Grupos, turmas e subturmas têm atalhos próprios: cada um abre o
             drawer do seu cadastro, com a etapa única e a lista dele. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'grupo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <path d="M16 3.128a4 4 0 0 1 0 7.744" />
                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                <circle cx="9" cy="7" r="4" />
            </svg>
            <span>Novo grupo</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'turma')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M18 21a8 8 0 0 0-16 0" />
                <circle cx="10" cy="8" r="5" />
                <path d="M22 20c0-3.37-2-6.5-4-8a5 5 0 0 0-.45-8.3" />
            </svg>
            <span>Nova turma</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'subturma')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M2 21a8 8 0 0 1 13.292-6" />
                <circle cx="10" cy="8" r="5" />
                <path d="M19 16v6" />
                <path d="M22 19h-6" />
            </svg>
            <span>Nova subturma</span>
        </button>
        <!-- Setor, ocupação, perfil ocupacional e contexto ocupacional têm atalhos
             próprios: cada um abre o drawer na sua etapa única. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'setor')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect x="16" y="16" width="6" height="6" rx="1" />
                <rect x="2" y="16" width="6" height="6" rx="1" />
                <rect x="9" y="2" width="6" height="6" rx="1" />
                <path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3" />
                <path d="M12 12V8" />
            </svg>
            <span>Novo setor</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'ocupacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="20" height="14" x="2" y="7" rx="2" />
                <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" />
            </svg>
            <span>Nova ocupação</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'perfil_ocupacional')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 10h2" />
                <path d="M16 14h2" />
                <path d="M6.17 15a3 3 0 0 1 5.66 0" />
                <circle cx="9" cy="11" r="2" />
                <rect x="2" y="5" width="20" height="14" rx="2" />
            </svg>
            <span>Novo perfil ocupacional</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'contexto')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z" />
                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2" />
                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2" />
                <path d="M10 6h4" /><path d="M10 10h4" /><path d="M10 14h4" /><path d="M10 18h4" />
            </svg>
            <span>Novo contexto ocupacional</span>
        </button>
        <!-- Quadro, especialidade e certificação têm um atalho próprio cada um. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'quadro')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z" />
                <path d="M2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12" />
                <path d="M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17" />
            </svg>
            <span>Novo quadro</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'especialidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M13 3H4a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-9" />
                <path d="M8 12h4" /><path d="M8 16h8" />
                <path d="M20 3v4" /><path d="M22 5h-4" />
            </svg>
            <span>Nova especialidade</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'certificacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526" />
                <circle cx="12" cy="8" r="6" />
            </svg>
            <span>Nova certificação</span>
        </button>
        <!-- Competência, perfil de egresso e função cognitiva têm um atalho próprio
             cada um, com a etapa única do seu cadastro. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'competencia')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" />
                <path d="m9 12 2 2 4-4" />
            </svg>
            <span>Nova competência</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'perfil')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M2 21a8 8 0 0 1 13.292-6" />
                <circle cx="10" cy="8" r="5" />
                <path d="m16 19 2 2 4-4" />
            </svg>
            <span>Novo perfil de egresso</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'funcao_cognitiva')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 5a3 3 0 1 0-5.997.125 4 4 0 0 0-2.526 5.77 4 4 0 0 0 .556 6.588A4 4 0 1 0 12 18Z" />
                <path d="M12 5a3 3 0 1 1 5.997.125 4 4 0 0 1 2.526 5.77 4 4 0 0 1-.556 6.588A4 4 0 1 1 12 18Z" />
                <path d="M15 13a4.5 4.5 0 0 1-3-4 4.5 4.5 0 0 1-3 4" />
                <path d="M17.599 6.5a3 3 0 0 0 .399-1.375" />
                <path d="M6.003 5.125A3 3 0 0 0 6.401 6.5" />
                <path d="M3.477 10.896a4 4 0 0 1 .585-.396" />
                <path d="M19.938 10.5a4 4 0 0 1 .585.396" />
                <path d="M6 18a4 4 0 0 1-1.967-.516" />
                <path d="M19.967 17.484A4 4 0 0 1 18 18" />
            </svg>
            <span>Nova função cognitiva</span>
        </button>
        <!-- Modalidade de fluxo, modalidade de check-list e legenda são a
             configuração do fluxo: cadastro, não serviço de envio. Ícone Lucide
             `workflow`. -->
        <!-- Modalidade de fluxo, check-list, legenda e ação têm um atalho próprio
             cada um, com a etapa única do seu cadastro. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'tipo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="8" x="3" y="3" rx="2" />
                <path d="M7 11v4a2 2 0 0 0 2 2h4" />
                <rect width="8" height="8" x="13" y="13" rx="2" />
            </svg>
            <span>Nova modalidade de fluxo</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'checklist')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="m3 17 2 2 4-4" /><path d="m3 7 2 2 4-4" />
                <path d="M13 6h8" /><path d="M13 12h8" /><path d="M13 18h8" />
            </svg>
            <span>Novo check-list</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'legenda')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z" />
                <circle cx="7.5" cy="7.5" r=".5" fill="currentColor" />
            </svg>
            <span>Nova legenda</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'acao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="10" />
                <circle cx="12" cy="12" r="1" />
            </svg>
            <span>Nova ação</span>
        </button>
        <!-- Metodologia didática: cadastro de apoio ao planejamento. Ícone Lucide
             `lightbulb`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'metodologia')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M15 14c.2-1 .7-1.7 1.5-2.5 1-.9 1.5-2.2 1.5-3.5A6 6 0 0 0 6 8c0 1 .3 2.2 1.5 3.5.8.8 1.3 1.5 1.5 2.5" />
                <path d="M9 18h6" />
                <path d="M10 22h4" />
            </svg>
            <span>Nova metodologia didática</span>
        </button>
        <!-- Modalidades de informe, publicação e enquete e os cadastros de apoio da
             programação (agenda e modalidade de horário) são cadastros, não
             serviços de envio: ficam neste grupo. -->
        {#if podeVer}
        <!-- Modalidade de informe: o cadastro dos campos do formulário (MINF).
             Ícone Lucide `file-pen-line`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'informemodalidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="m18 5-2.414-2.414A2 2 0 0 0 14.172 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-4" />
                <path d="M21.378 12.626a1 1 0 0 0-3.004-3.004l-4.01 4.012a2 2 0 0 0-.506.854l-.837 2.87a.5.5 0 0 0 .62.62l2.87-.837a2 2 0 0 0 .854-.506z" />
                <path d="M8 18h1" />
            </svg>
            <span>Nova modalidade de informe</span>
        </button>
        {/if}
        {#if podeVer}
        <!-- Modalidade de publicação: template e slots. Ícone Lucide
             `layout-template`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'publicacaomodalidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="18" height="7" x="3" y="3" rx="1" />
                <rect width="9" height="7" x="3" y="14" rx="1" />
                <rect width="5" height="7" x="16" y="14" rx="1" />
            </svg>
            <span>Nova modalidade de publicação</span>
        </button>
        {/if}
        {#if podeVer}
        <!-- Modalidade de enquete: as perguntas do formulário. Ícone Lucide
             `list-ordered`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'enquetemodalidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M10 12h11" /><path d="M10 18h11" /><path d="M10 6h11" />
                <path d="M4 10h2" /><path d="M4 6h1v4" />
                <path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1" />
            </svg>
            <span>Nova modalidade de enquete</span>
        </button>
        {/if}
        <!-- Agenda e modalidade de horário: os cadastros de apoio da
             programação. Ícones Lucide `calendar-plus` e `clock`. -->
        {#if podeVer}
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'agenda')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M8 2v4" /><path d="M16 2v4" />
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M3 10h18" /><path d="M10 16h4" /><path d="M12 14v4" />
            </svg>
            <span>Nova agenda</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'horariomodalidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="10" />
                <polyline points="12 6 12 12 16 14" />
            </svg>
            <span>Nova modalidade de horário</span>
        </button>
        {/if}
        </div>
        </section>

        <hr class="gs-atalhos-divisor" />

        <!-- Terceiro grupo: o currículo (unidades, currículo, cursos, avaliação da
             aprendizagem e itens avaliativos/neuroaprendizagem). -->
        <section class="gs-atalhos-secao" aria-labelledby="gs-atalhos-curriculo">
        <h3 class="gs-atalhos-rotulo" id="gs-atalhos-curriculo">Currículo</h3>
        <div class="gs-atalhos-grupo gs-atalhos-colunas">
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'unidades')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 7v14" />
                <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />
            </svg>
            <span>Nova unidade didática</span>
        </button>
        <!-- Ementa com atalho próprio: abre o fluxo de unidades na etapa da ementa,
             sem o mapa e o arquivo da unidade. Ícone Lucide `scroll-text`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'ementa')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M15 12h-5" /><path d="M15 8h-5" />
                <path d="M19 17V5a2 2 0 0 0-2-2H4" />
                <path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3" />
            </svg>
            <span>Nova ementa</span>
        </button>
        <!-- Conteúdo curricular com atalho próprio: abre o fluxo de unidades na
             etapa do conteúdo, sem o mapa e o arquivo da unidade. Ícone Lucide
             `file-plus-2`. -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'conteudo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M4 22h14a2 2 0 0 0 2-2V7l-5-5H6a2 2 0 0 0-2 2v4" />
                <path d="M14 2v4a2 2 0 0 0 2 2h4" />
                <path d="M3 15h6" /><path d="M6 12v6" />
            </svg>
            <span>Novo conteúdo curricular</span>
        </button>
        <!-- Currículo: um atalho por cadastro, cada um abrindo o fluxo do currículo
             na etapa única dele (sem Design nem seletor de etapas). -->
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_modulo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="7" height="7" x="3" y="3" rx="1" />
                <rect width="7" height="7" x="14" y="3" rx="1" />
                <rect width="7" height="7" x="14" y="14" rx="1" />
                <rect width="7" height="7" x="3" y="14" rx="1" />
            </svg>
            <span>Novo módulo</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_periodo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M16 2v4" /><path d="M8 2v4" /><path d="M3 10h18" />
                <path d="M17 14h-6" /><path d="M13 18H7" />
                <path d="M7 14h.01" /><path d="M17 18h.01" />
            </svg>
            <span>Novo período</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_curriculo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M10 2v8l3-3 3 3V2" />
                <path d="M4 19.5v-15A2.5 2.5 0 0 1 6.5 2H19a1 1 0 0 1 1 1v18a1 1 0 0 1-1 1H6.5a1 1 0 0 1 0-5H20" />
            </svg>
            <span>Novo currículo</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_vinculo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M9 17H7A5 5 0 0 1 7 7h2" />
                <path d="M15 7h2a5 5 0 1 1 0 10h-2" />
                <line x1="8" x2="16" y1="12" y2="12" />
            </svg>
            <span>Novo vínculo do currículo</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_prerequisito')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M21 12h-8" /><path d="M21 6H8" /><path d="M21 18h-8" />
                <path d="M3 6v4c0 1.1.9 2 2 2h3" />
                <path d="M3 10v6c0 1.1.9 2 2 2h3" />
            </svg>
            <span>Novo pré-requisito</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_avaliacao_tipo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>Nova modalidade de avaliação</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curr_avaliacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                <path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z" />
            </svg>
            <span>Nova avaliação</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curso_tipo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M14 21v-3a2 2 0 0 0-4 0v3" />
                <path d="M18 4.933V21" />
                <path d="m4 6 7.106-3.79a2 2 0 0 1 1.788 0L20 6" />
                <path d="m6 11-3.52 2.147a1 1 0 0 0-.48.854V19a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-5a1 1 0 0 0-.48-.853L18 11" />
                <path d="M6 4.933V21" />
                <circle cx="12" cy="9" r="2" />
            </svg>
            <span>Nova modalidade de curso</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curso')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z" />
                <path d="M22 10v6" />
                <path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5" />
            </svg>
            <span>Novo curso</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'projeto')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M15 12h-5" />
                <path d="M15 8h-5" />
                <path d="M19 17V5a2 2 0 0 0-2-2H4" />
                <path d="M8 21h12a2 2 0 0 0 2-2v-1a1 1 0 0 0-1-1H11a1 1 0 0 0-1 1v1a2 2 0 1 1-4 0V5a2 2 0 1 0-4 0v2a1 1 0 0 0 1 1h3" />
            </svg>
            <span>Novo projeto pedagógico de curso</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'curso_vinculo')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M9 17H7A5 5 0 0 1 7 7h2" />
                <path d="M15 7h2a5 5 0 1 1 0 10h-2" />
                <line x1="8" x2="16" y1="12" y2="12" />
            </svg>
            <span>Novo vínculo de curso</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'avaliacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7" />
                <path d="M18.375 2.625a1 1 0 0 1 3 3l-9.013 9.014a2 2 0 0 1-.853.505l-2.873.84a.5.5 0 0 1-.62-.62l.84-2.873a2 2 0 0 1 .506-.852z" />
            </svg>
            <span>Avaliação da aprendizagem</span>
        </button>
        <button type="button" class="gs-atalho" aria-haspopup="dialog" onclick={(evento) => abrir(evento, 'itens')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="m3 17 2 2 4-4" />
                <path d="m3 7 2 2 4-4" />
                <path d="M13 6h8" />
                <path d="M13 12h8" />
                <path d="M13 18h8" />
            </svg>
            <span>Itens avaliativos e atividades para neuroaprendizagem</span>
        </button>
        </div>
        </section>
        {/if}
    </div>
</div>

<!-- Fora do .gs-app: o toast é a camada mais alta, acima do drawer (§7). -->
<ToastStack bind:this={toasts} />

{#if drawerAberto}
    <!-- O detalhe abre por cima do drawer esquerdo (§12) e não impede o fechamento dele. -->
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <!-- Itens avaliativos, Design e Avaliação da aprendizagem usam o drawer largo:
         as grades deles não cabem na largura padrão. -->
    <div class="sys-drawer" class:gs-drawer-design={itensAberto || secaoAtiva === 'design' || fluxoCurricular === 'avaliacao'}
        role="dialog" aria-modal="true" aria-labelledby="gs-drawer-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-drawer-titulo">{titulo}</h2>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <div class="sys-drawer-corpo gs-drawer-corpo" class:gs-drawer-unico={fluxoCurricular === 'avaliacao'}>
            {#if itensAberto}
                <!-- Itens avaliativos e atividades para neuroaprendizagem: a sidebar tem duas seções —
                     o classificador de itens e as atividades de neuroaprendizagem. -->
                <nav class="gs-menu" aria-label="Seções de itens avaliativos e neuroaprendizagem">
                    <div class="gs-menu-grupo" role="group" aria-label="Itens avaliativos">
                        <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                            class:gs-menu-ativo={itensSecao === 'classificador'}
                            aria-label="Itens avaliativos" data-dica="Itens avaliativos"
                            aria-current={itensSecao === 'classificador' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'classificador')}>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path d="m3 17 2 2 4-4" />
                                <path d="m3 7 2 2 4-4" />
                                <path d="M13 6h8" /><path d="M13 12h8" /><path d="M13 18h8" />
                            </svg>
                        </button>
                        <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                            class:gs-menu-ativo={itensSecao === 'upload'}
                            aria-label="Upload em massa das relações" data-dica="Upload em massa"
                            aria-current={itensSecao === 'upload' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'upload')}>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <polyline points="17 8 12 3 7 8" />
                                <line x1="12" x2="12" y1="3" y2="15" />
                            </svg>
                        </button>
                    </div>
                    <hr class="gs-menu-divisor" />
                    <div class="gs-menu-grupo" role="group" aria-label="Atividades para neuroaprendizagem">
                        <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                            class:gs-menu-ativo={itensSecao === 'novo'}
                            aria-label="Nova atividade de neuroaprendizagem" data-dica="Nova atividade"
                            aria-current={itensSecao === 'novo' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'novo')}>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path d="M5 12h14" /><path d="M12 5v14" />
                            </svg>
                        </button>
                        <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                            class:gs-menu-ativo={itensSecao === 'cadastrados'}
                            aria-label="Atividades de neuroaprendizagem cadastradas" data-dica="Cadastradas"
                            aria-current={itensSecao === 'cadastrados' ? 'page' : undefined}
                            onclick={() => (itensSecao = 'cadastrados')}>
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path d="M3 5h.01" /><path d="M3 12h.01" /><path d="M3 19h.01" />
                                <path d="M8 5h13" /><path d="M8 12h13" /><path d="M8 19h13" />
                            </svg>
                        </button>
                    </div>
                </nav>
            {:else if fluxoCurricular !== 'avaliacao'}
                <nav class="gs-menu" aria-label="Seções do cadastro">
                    {#each itensMenu as item (item.valor)}
                        {#if secaoVisivel(item.valor)}
                        <button type="button" class="sys-btn sys-btn-quadrado gs-menu-item"
                            class:gs-menu-ativo={secaoAtiva === item.valor}
                            aria-label={item.rotulo} data-dica={item.rotulo}
                            aria-current={secaoAtiva === item.valor ? 'page' : undefined}
                            onclick={() => (secaoAtiva = item.valor)}>
                            {#if item.valor === 'novo'}
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M5 12h14" /><path d="M12 5v14" />
                                </svg>
                            {:else if item.valor === 'cadastrados'}
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M3 5h.01" /><path d="M3 12h.01" /><path d="M3 19h.01" />
                                    <path d="M8 5h13" /><path d="M8 12h13" /><path d="M8 19h13" />
                                </svg>
                            {:else if item.valor === 'upload'}
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M12 3v12" /><path d="m17 8-5-5-5 5" />
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                </svg>
                            {:else if item.valor === 'design'}
                                <!-- Lucide `pen-tool`: mapa da unidade didática e do currículo. -->
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M15.707 21.293a1 1 0 0 1-1.414 0l-1.586-1.586a1 1 0 0 1 0-1.414l5.586-5.586a1 1 0 0 1 1.414 0l1.586 1.586a1 1 0 0 1 0 1.414z" />
                                    <path d="m18 13-1.375-6.874a1 1 0 0 0-.746-.776L3.235 2.028a1 1 0 0 0-1.207 1.207L5.35 15.879a1 1 0 0 0 .776.746L13 18" />
                                    <path d="m2.3 2.3 7.286 7.286" />
                                    <circle cx="11" cy="11" r="2" />
                                </svg>
                            {:else if item.valor === 'arquivo'}
                                <!-- Lucide `archive`: importação do documento da unidade didática. -->
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <rect width="20" height="5" x="2" y="3" rx="1" />
                                    <path d="M4 8v11a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8" />
                                    <path d="M10 12h4" />
                                </svg>
                            {:else}
                                <!-- Lucide `key-round`: acesso ao envio do informe, da enquete, da publicação,
                                     da programação e da lista de presença. -->
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z" />
                                    <circle cx="16.5" cy="7.5" r=".5" fill="currentColor" />
                                </svg>
                            {/if}
                        </button>
                        {/if}
                    {/each}
                </nav>
            {/if}

            <div class="gs-conteudo">
                <!-- Acesso é um formulário alternativo, não uma etapa: o seletor de etapas fica fora dele. -->
                {#if podeVer && passos.length > 1 && !itensAberto && fluxoCurricular !== 'avaliacao' && secaoAtiva !== 'design' && secaoAtiva !== 'arquivo' && !((informeAberto || enqueteAberta || publicacaoAberta || programacaoAberta || listaPresencaAberta) && secaoAtiva === 'acesso')}
                <div class="gs-passos">
                    <ul class="sys-steps gs-steps gs-tipos" aria-label={rotuloEtapas}>
                        {#each passos as p (p.valor)}
                            <li class="sys-step" class:sys-step-primary={passos.indexOf(p) <= indicePasso}>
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
                            <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                        {/if}
                        {#if indicePasso >= 0 && indicePasso < passos.length - 1}
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                        {/if}
                    </div>
                </div>
                {/if}

                {#if itensAberto}
                    {#if itensSecao === 'classificador'}
                        <ClassificadorItens {config} aoErro={erro} aoSucesso={salvoClassificador} />
                    {:else if itensSecao === 'upload'}
                        <UploadRelacoes {config} aoErro={erro} aoImportado={salvoClassificador} />
                    {:else if itensSecao === 'novo'}
                        {#key neuroEditando?.id ?? 0}
                            <NeuroAtividadesForm {config} registro={neuroEditando}
                                aoSalvo={salvoNeuro} aoErro={erro} aoCancelar={cancelarEdicaoNeuro} />
                        {/key}
                    {:else}
                        <ListaNeuroAtividades {config} versao={versaoCadastros} aoEditar={editarNeuro}
                            aoErro={erro} aoSucesso={salvoNeuro} />
                    {/if}
                {:else if fluxoCurricular !== null}
                    <!-- Gestão curricular: as telas de unidades, currículo e cursos, com
                         Design, Upload em massa e Arquivo próprios do fluxo de unidades. -->
                    {#if fluxoCurricular === 'avaliacao'}
                        <AvaliacaoAprendizagem {config} aoErro={erro} aoSucesso={salvoCurricular} />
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
                                pré-requisitos, modalidade de avaliação e avaliação.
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
                {:else if listaPresencaAberta && secaoAtiva === 'acesso'}
                    <ListaPresencaForm {config} aoSalvo={salvoListaPresenca} variante="acesso" />
                {:else if metodologiaAberta && secaoAtiva === 'novo'}
                    {#key metodologiaEditando?.id ?? 0}
                        <MetodologiaForm {config} aoSalvo={salvoMetodologia} aoErro={erro}
                            registro={metodologiaEditando} aoCancelar={cancelarEdicaoMetodologia}
                            aoEditar={editarMetodologia} aoDetalhar={abrirDetalheMetodologia} />
                    {/key}
                {:else if diarioAberto && secaoAtiva === 'acesso'}
                    <DiarioForm {config} aoSalvo={salvoDiario} variante="acesso" />
                {:else if diarioAberto && secaoAtiva === 'novo'}
                    <DiarioForm {config} aoSalvo={salvoDiario} aoErro={erro} />
                {:else if listaPresencaAberta && secaoAtiva === 'novo'}
                    <ListaPresencaForm {config} aoSalvo={salvoListaPresenca} aoErro={erro} {aoDetalhar} />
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
                {:else if publicacaoAberta && secaoAtiva === 'acesso'}
                    <AcessoPublicacao {config} aoSalvo={salvoPublicacao} />
                {:else if programacaoAberta && secaoAtiva === 'acesso'}
                    <AcessoProgramacao {config} aoAbrir={abrirProgramacaoDaAgenda} />
                {:else if enqueteAberta && secaoAtiva === 'acesso'}
                    <AcessoEnquete {config} aoSalvo={sucesso} />
                {:else if informeAberto && secaoAtiva === 'acesso'}
                    <AcessoInforme {config} aoSalvo={salvoInforme} />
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
                {:else if enqueteAberta && secaoAtiva === 'novo'}
                    <EnquetesForm {config} aoSalvo={sucesso} bind:entidade={etapaEnquete}
                        registro={enqueteEditando} aoCancelar={cancelarEdicaoEnquete} aoErro={erro}
                        {aoDetalhar} aoEditar={editarEnquete} />
                {:else if estruturaAberta && secaoAtiva === 'novo' && passoEstrutura === 'perfil_ocupacional'}
                    {#key perfilOcupacionalEditando?.id ?? 0}
                        <PerfilOcupacionalForm {config} registro={perfilOcupacionalEditando}
                            aoSalvo={salvoPerfilOcupacional} aoCancelar={cancelarEdicaoPerfilOcupacional}
                            aoErro={erro} aoEditar={editarPerfilOcupacional}
                            aoDetalhar={(entidade, registro, gatilhoDetalhe) => aoDetalhar({ entidade, registro }, gatilhoDetalhe)} />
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
                {:else if programacaoAberta && secaoAtiva === 'novo'}
                    {#key `${etapaProgramacao}-${programacaoEditando?.id ?? 0}`}
                        <ProgramacaoForm {config} entidade={etapaProgramacao}
                            registro={programacaoEditando} aoSalvo={salvoProgramacao}
                            aoCancelar={cancelarEdicaoProgramacao} aoErro={erro}
                            aoEditar={(registro) => editarProgramacao(registro.entidade, registro.id)}
                            aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                                { programacao: registro.entidade, registro }, gatilhoDetalhe)} />
                    {/key}
                {:else if secaoAtiva === 'novo'}
                    <FormularioCadastro {config} aoSalvo={salvo} aoCancelar={cancelarEdicao} bind:tipoAtivo
                        registro={registroEditando} aoErro={erro}
                        aoEditar={(cadastro) => editar(cadastro, tipoAtivo)} {aoDetalhar} />
                {:else}
                    <UploadMassa {config} entidade={passoUpload} aoImportado={sucesso} />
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

<!-- Detalhe somente leitura do diário de instrução, elevado ao App como o curricular. -->
{#if detalheDiario}
    <DetalheDiario {config} registro={detalheDiario.registro} aoFechar={fecharDetalheDiario} />
{/if}

<!-- Detalhe somente leitura da metodologia didática, com o passo a passo renderizado. -->
{#if detalheMetodologia}
    <DetalheMetodologia {config} registro={detalheMetodologia.registro}
        aoFechar={fecharDetalheMetodologia} />
{/if}

<!-- Detalhe somente leitura da gestão curricular, elevado ao App como o da gestão. -->
{#if detalheCurricular}
    {#if detalheCurricular.registro.entidade === 'projeto'}
        <DetalheProjeto registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular} />
    {:else if detalheCurricular.registro.entidade === 'curso_tipo' || detalheCurricular.registro.entidade === 'curso'
        || detalheCurricular.registro.entidade === 'curso_vinculo'}
        <DetalheCurso registro={detalheCurricular.registro} aoFechar={fecharDetalheCurricular} />
    {:else if detalheCurricular.registro.entidade === 'modulo' || detalheCurricular.registro.entidade === 'periodo'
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
    /* Atalhos em três grupos rotulados e separados por divisores horizontais:
       Serviços, Cadastros e Currículo. */
    .gs-atalhos-duplo {
        flex-direction: column;
        gap: 1rem;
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
    /* Cadastros: colunas de até 4 atalhos, preenchidas de cima para baixo, para
       os quadrados e os rótulos ficarem alinhados na vertical. A rolagem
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
    /* Em telas estreitas a coluna de 4 vira grade de linhas: cada atalho mantém
       o quadrado e o rótulo na mesma linha, sem espremer o texto. */
    @media (max-width: 900px) {
        .gs-atalhos-grupo.gs-atalhos-colunas {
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
    /* Fluxo sem sidebar (avaliação da aprendizagem): o corpo do drawer fica em
       uma coluna só, sem a faixa dos ícones. */
    .gs-drawer-corpo.gs-drawer-unico {
        grid-template-columns: minmax(0, 1fr);
    }
    /* Sidebar em seções (itens avaliativos x neuroaprendizagem): uma coluna só,
       com o divisor entre os grupos. */
    .gs-menu-grupo {
        display: grid;
        gap: 0.35rem;
        justify-items: center;
    }
    .gs-menu-divisor {
        width: 100%;
        margin: 0.35rem 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }
</style>
