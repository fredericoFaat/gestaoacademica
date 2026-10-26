<script lang="ts">
    import { tick } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import FormularioCadastro from './FormularioCadastro.svelte';
    import ListaCadastrados from './ListaCadastrados.svelte';
    import ListaSetores from './ListaSetores.svelte';
    import ListaCargos from './ListaCargos.svelte';
    import ListaAcoes from './ListaAcoes.svelte';
    import type { Passo } from './EstruturaForm.svelte';
    import UploadMassa from './UploadMassa.svelte';
    import EstruturaForm from './EstruturaForm.svelte';
    import EnquetesForm from './EnquetesForm.svelte';
    import ListaTiposEnquete from './ListaTiposEnquete.svelte';
    import ListaModelosEnquete from './ListaModelosEnquete.svelte';
    import ListaEnquetes from './ListaEnquetes.svelte';
    import InformeTipoForm from './InformeTipoForm.svelte';
    import InformeForm from './InformeForm.svelte';
    import AcessoInforme from './AcessoInforme.svelte';
    import AcessoEnquete from './AcessoEnquete.svelte';
    import AcessoPublicacao from './AcessoPublicacao.svelte';
    import AcessoProgramacao from './AcessoProgramacao.svelte';
    import ListaTiposInforme from './ListaTiposInforme.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import EspecialidadesForm from './EspecialidadesForm.svelte';
    import ListaEspecialidades from './ListaEspecialidades.svelte';
    import CompetenciasForm from './CompetenciasForm.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import FuncoesForm from './FuncoesForm.svelte';
    import ListaFuncoes from './ListaFuncoes.svelte';
    import ProgramacaoForm from './ProgramacaoForm.svelte';
    import ListaProgramacao from './ListaProgramacao.svelte';
    import PublicacaoTipoForm from './PublicacaoTipoForm.svelte';
    import PublicacaoModeloForm from './PublicacaoModeloForm.svelte';
    import PublicacaoForm from './PublicacaoForm.svelte';
    import ListaTiposPublicacao from './ListaTiposPublicacao.svelte';
    import ListaModelosPublicacao from './ListaModelosPublicacao.svelte';
    import ListaPublicacoes from './ListaPublicacoes.svelte';
    import ListaPresencaTipoForm from './ListaPresencaTipoForm.svelte';
    import ListaPresencaMotivoForm from './ListaPresencaMotivoForm.svelte';
    import ListaPresencaForm from './ListaPresencaForm.svelte';
    import ListaTiposPresenca from './ListaTiposPresenca.svelte';
    import ListaPresencas from './ListaPresencas.svelte';
    import ClassificadorItens from './ClassificadorItens.svelte';
    import ToastStack from './ToastStack.svelte';
    import DetalhesDrawer from './DetalhesDrawer.svelte';
    import { operationApi } from '../lib/api';
    import { aprisionarFoco } from '../lib/foco';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import type { DadosDetalhe, DetalheEnquete, DetalheProgramacao, DetalhePublicacao, InformeResumo, EntidadeCompetencia, EntidadeCsv, EntidadeEnquete, EntidadeEspecialidade, EntidadeEstrutura, EntidadeFuncao, EntidadeInforme, EntidadeListaPresenca, EntidadeProgramacao, EntidadePublicacao, ItemEstrutura, MotivoListaPresenca, Registro, RegistroCompetencia, RegistroEspecialidade, RegistroEstrutura, RegistroFuncao, RegistroProgramacao, TipoCadastro, TipoListaPresenca } from './types';

    // A etapa é compartilhada entre o formulário, a lista e o upload de cada fluxo.
    type PassoFluxo = TipoCadastro | Passo | EntidadeEnquete | EntidadeInforme | EntidadeEspecialidade
        | EntidadeCompetencia | EntidadeFuncao | EntidadeProgramacao | EntidadePublicacao
        | EntidadeListaPresenca;
    type ItemPasso = { valor: PassoFluxo; rotulo: string };

    let { config }: { config: ConfigApp } = $props();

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
    // Fluxo da estrutura organizacional: setor, cargo e ação, em painel próprio no drawer.
    let estruturaAberta = $state(false);
    // Registro da estrutura em edição; o formulário recebe a entidade e os campos completos.
    let estruturaEditando = $state<RegistroEstrutura | null>(null);
    // Fluxo de enquetes: tipo, modelo e enquete, no mesmo drawer.
    let enqueteAberta = $state(false);
    // Etapa do drawer de enquete (Tipo, Modelo ou Enquete): define a lista de Cadastrados.
    let etapaEnquete = $state<EntidadeEnquete>('tipo');
    // Registro de enquete em edição (tipo, modelo ou enquete): o formulário abre já preenchido.
    let enqueteEditando = $state<DetalheEnquete | null>(null);
    // Passo da estrutura (Setor, Cargo ou Ação): define qual lista aparece em Cadastrados.
    let passoEstrutura = $state<Passo>('setor');
    // Fluxo de informes: tipo e informe, no mesmo drawer.
    let informeAberto = $state(false);
    let etapaInforme = $state<EntidadeInforme>('tipo');
    // Tipo de informe em edição: o formulário abre já preenchido com a fila.
    let informeTipoEditando = $state<DetalheEnquete | null>(null);
    // Informe em edição, vindo da lista de Cadastrados.
    let informeEditando = $state<InformeResumo | null>(null);
    // Fluxo de especialidades: quadro e especialidade, no mesmo drawer.
    let especialidadeAberta = $state(false);
    let passoEspecialidade = $state<EntidadeEspecialidade>('quadro');
    // Quadro ou especialidade em edição: o formulário abre já preenchido.
    let especialidadeEditando = $state<RegistroEspecialidade | null>(null);
    // Fluxo de competências, perfis e funções cognitivas: tipo, competência, perfil,
    // tipo de função e função cognitiva, no mesmo drawer.
    let competenciaAberta = $state(false);
    let etapaCompetencia = $state<EntidadeCompetencia>('tipo');
    // Tipo, competência ou perfil em edição: o formulário abre já preenchido.
    let competenciaEditando = $state<RegistroCompetencia | null>(null);
    // Fluxo de funções e contextos: função operacional e contexto de emprego.
    let funcaoAberta = $state(false);
    let etapaFuncao = $state<EntidadeFuncao>('funcao');
    // Função ou contexto em edição: o formulário abre já preenchido.
    let funcaoEditando = $state<RegistroFuncao | null>(null);
    // Fluxo de programação: tipo de agenda, agenda, modelo de horário e programação.
    let programacaoAberta = $state(false);
    let etapaProgramacao = $state<EntidadeProgramacao>('tipo');
    // Registro da programação em edição: o tipo/agenda/modelo vem da lista e a
    // programação vem completa do detalhe, com dias e eventos.
    let programacaoEditando = $state<RegistroProgramacao | DetalheProgramacao | null>(null);
    // Fluxo de publicações: tipo, modelo e publicação, no mesmo drawer.
    let publicacaoAberta = $state(false);
    let etapaPublicacao = $state<EntidadePublicacao>('tipo');
    // Tipo ou modelo de publicação em edição: o formulário abre já preenchido.
    let publicacaoEditando = $state<DetalhePublicacao | null>(null);
    // Fluxo de listas de presença: tipo, motivo e lista, no mesmo drawer.
    let listaPresencaAberta = $state(false);
    let etapaListaPresenca = $state<EntidadeListaPresenca>('tipo');
    let listaPresencaEditando = $state<TipoListaPresenca | MotivoListaPresenca | null>(null);
    // Fluxo do classificador de itens avaliativos: tela única, sem etapas, no
    // mesmo drawer da Gestão de serviços (AGENTS.md §1).
    let classificadorAberto = $state(false);

    // Sidebar de ícones (§12): cada item tem nome em aria-label e tooltip em data-dica.
    type Secao = 'novo' | 'cadastrados' | 'upload' | 'acesso';
    let secaoAtiva = $state<Secao>('novo');
    const itensMenu: { valor: Secao; rotulo: string }[] = [
        { valor: 'novo', rotulo: 'Novo' },
        { valor: 'cadastrados', rotulo: 'Cadastrados' },
        { valor: 'upload', rotulo: 'Upload em massa' },
        // Seção exclusiva dos fluxos de enquete, informe, publicação, programação e lista
        // de presença: formulário alternativo de envio.
        { valor: 'acesso', rotulo: 'Acesso' },
    ];

    // Etapas de cada fluxo: o shell do drawer é a fonte única, para persistirem
    // em Novo, Cadastrados e Upload em massa (AGENTS.md §12 e §13).
    const passosGrupos: ItemPasso[] = [
        { valor: 'grupo', rotulo: 'Grupo' },
        { valor: 'turma', rotulo: 'Turma' },
        { valor: 'subturma', rotulo: 'Subturma' },
    ];
    const passosEstrutura: ItemPasso[] = [
        { valor: 'setor', rotulo: 'Setor' },
        { valor: 'cargo', rotulo: 'Cargo' },
        { valor: 'acao', rotulo: 'Ação' },
    ];
    const passosEnquete: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo' },
        { valor: 'modelo', rotulo: 'Modelo' },
        { valor: 'enquete', rotulo: 'Enquete' },
    ];
    const passosInforme: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo de informe' },
        { valor: 'informe', rotulo: 'Informe' },
    ];
    const passosEspecialidade: ItemPasso[] = [
        { valor: 'quadro', rotulo: 'Quadro' },
        { valor: 'especialidade', rotulo: 'Especialidade' },
    ];
    const passosFuncao: ItemPasso[] = [
        { valor: 'funcao', rotulo: 'Função operacional' },
        { valor: 'contexto', rotulo: 'Contexto de emprego' },
    ];
    const passosCompetencia: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo de competência' },
        { valor: 'competencia', rotulo: 'Competência' },
        { valor: 'perfil', rotulo: 'Perfil' },
        { valor: 'funcao_cognitiva_tipo', rotulo: 'Tipo de função' },
        { valor: 'funcao_cognitiva', rotulo: 'Função cognitiva' },
    ];
    const passosProgramacao: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo de agenda' },
        { valor: 'agenda', rotulo: 'Agenda' },
        { valor: 'modelo', rotulo: 'Modelo de horário' },
        { valor: 'programacao', rotulo: 'Edição de programação' },
    ];
    const passosPublicacao: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo' },
        { valor: 'modelo', rotulo: 'Modelo' },
        { valor: 'publicacao', rotulo: 'Publicação' },
    ];
    const passosListaPresenca: ItemPasso[] = [
        { valor: 'tipo', rotulo: 'Tipo' },
        { valor: 'motivo', rotulo: 'Motivo' },
        { valor: 'lista', rotulo: 'Lista de presença' },
    ];

    let fluxo = $derived(
        classificadorAberto ? 'classificador'
            : listaPresencaAberta ? 'listapresenca'
            : publicacaoAberta ? 'publicacao'
            : programacaoAberta ? 'programacao'
                : informeAberto ? 'informe'
                    : enqueteAberta ? 'enquete'
                        : estruturaAberta ? 'estrutura'
                            : especialidadeAberta ? 'especialidade'
                                : funcaoAberta ? 'funcao'
                                    : competenciaAberta ? 'competencia' : 'grupos',
    );
    let passos = $derived(
        fluxo === 'listapresenca' ? passosListaPresenca
            : fluxo === 'publicacao' ? passosPublicacao
            : fluxo === 'programacao' ? passosProgramacao
                : fluxo === 'informe' ? passosInforme
                    : fluxo === 'enquete' ? passosEnquete
                        : fluxo === 'estrutura' ? passosEstrutura
                            : fluxo === 'especialidade' ? passosEspecialidade
                                : fluxo === 'funcao' ? passosFuncao
                                    : fluxo === 'competencia' ? passosCompetencia : passosGrupos,
    );
    let passoAtual = $derived(
        fluxo === 'listapresenca' ? etapaListaPresenca
            : fluxo === 'publicacao' ? etapaPublicacao
            : fluxo === 'programacao' ? etapaProgramacao
                : fluxo === 'informe' ? etapaInforme
                    : fluxo === 'enquete' ? etapaEnquete
                        : fluxo === 'estrutura' ? passoEstrutura
                            : fluxo === 'especialidade' ? passoEspecialidade
                                : fluxo === 'funcao' ? etapaFuncao
                                    : fluxo === 'competencia' ? etapaCompetencia : tipoAtivo,
    );
    let indicePasso = $derived(passos.findIndex((p) => p.valor === passoAtual));
    let rotuloEtapas = $derived(
        fluxo === 'listapresenca' ? 'Etapas da lista de presença'
            : fluxo === 'publicacao' ? 'Etapas da publicação'
            : fluxo === 'programacao' ? 'Etapas da programação'
                : fluxo === 'informe' ? 'Etapas do informe'
                    : fluxo === 'enquete' ? 'Etapas da enquete'
                        : fluxo === 'estrutura' ? 'Etapas da estrutura'
                            : fluxo === 'especialidade' ? 'Etapas da especialidade'
                                : fluxo === 'funcao' ? 'Etapas de funções e contextos'
                                    : fluxo === 'competencia' ? 'Etapas de competências, perfis e funções cognitivas' : 'Tipo de cadastro',
    );
    // Upload em massa existe para todas as etapas; as entidades cujo nome da etapa
    // difere do nome da entidade CSV são mapeadas aqui.
    let passoUpload: EntidadeCsv = $derived(
        fluxo === 'listapresenca' ? 'tipo'
            : fluxo === 'publicacao'
            ? (etapaPublicacao === 'tipo' ? 'publicacao_tipo'
                : etapaPublicacao === 'modelo' ? 'publicacao_modelo' : 'publicacao')
            : fluxo === 'informe'
                ? (etapaInforme === 'tipo' ? 'informe_tipo' : 'informe')
                : fluxo === 'competencia'
                    ? (etapaCompetencia === 'tipo' ? 'competencia_tipo' : etapaCompetencia)
                    : fluxo === 'programacao'
                        ? (etapaProgramacao === 'tipo' ? 'agenda_tipo'
                            : etapaProgramacao === 'modelo' ? 'horario_modelo' : etapaProgramacao)
                        : passoAtual as EntidadeCsv,
    );

    /** Abre o drawer e move o foco para o painel depois do render. O modo (grupos ou estrutura) é definido aqui, a cada abertura. */
    async function abrir(evento: MouseEvent, modo: 'grupos' | 'estrutura' | 'enquete' | 'informe' | 'especialidade' | 'competencia' | 'funcao' | 'programacao' | 'publicacao' | 'listapresenca' | 'classificador' = 'grupos'): Promise<void> {
        gatilho = evento.currentTarget as HTMLElement;
        classificadorAberto = modo === 'classificador';
        estruturaAberta = modo === 'estrutura';
        enqueteAberta = modo === 'enquete';
        informeAberto = modo === 'informe';
        especialidadeAberta = modo === 'especialidade';
        competenciaAberta = modo === 'competencia';
        funcaoAberta = modo === 'funcao';
        programacaoAberta = modo === 'programacao';
        publicacaoAberta = modo === 'publicacao';
        listaPresencaAberta = modo === 'listapresenca';
        estruturaEditando = null;
        enqueteEditando = null;
        informeTipoEditando = null;
        informeEditando = null;
        especialidadeEditando = null;
        competenciaEditando = null;
        programacaoEditando = null;
        publicacaoEditando = null;
        listaPresencaEditando = null;
        // A seção Acesso só existe nos fluxos de enquete, informe, publicação,
        // programação e lista de presença: não pode ficar ativa ao trocar de fluxo.
        if (modo !== 'informe' && modo !== 'enquete' && modo !== 'publicacao' && modo !== 'programacao'
            && modo !== 'listapresenca' && secaoAtiva === 'acesso') {
            secaoAtiva = 'novo';
        }
        drawerAberto = true;
        await tick();
        painel?.focus();
    }

    /** Fecha só o drawer esquerdo; o detalhe da direita continua aberto (independente, §12). */
    async function fechar(): Promise<void> {
        drawerAberto = false;
        classificadorAberto = false;
        estruturaAberta = false;
        enqueteAberta = false;
        informeAberto = false;
        especialidadeAberta = false;
        competenciaAberta = false;
        funcaoAberta = false;
        programacaoAberta = false;
        publicacaoAberta = false;
        listaPresencaAberta = false;
        estruturaEditando = null;
        enqueteEditando = null;
        informeTipoEditando = null;
        informeEditando = null;
        especialidadeEditando = null;
        competenciaEditando = null;
        funcaoEditando = null;
        programacaoEditando = null;
        publicacaoEditando = null;
        listaPresencaEditando = null;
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

    /**
     * Esc em camadas (§17): primeiro o <dialog> de confirmação (nativo), depois o
     * detalhe e por último o drawer. O detalhe trata o próprio Esc; aqui só fechamos
     * o drawer quando nenhuma camada acima está aberta.
     */
    function aoTeclar(evento: KeyboardEvent): void {
        // Com um <dialog> de confirmação aberto, o foco pertence a ele: não prender nada.
        if (document.querySelector('dialog[open]')) return;
        if (drawerAberto && evento.key === 'Tab') {
            aprisionarFoco(evento, [painel, document.querySelector<HTMLElement>('.sys-drawer-direita')], painel);
            return;
        }
        if (evento.key !== 'Escape' || !drawerAberto) return;
        if (alvoDetalhe !== null) return;
        void fechar();
    }

    function salvo(): void {
        registroEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', 'Cadastro salvo.');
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

    /** Abre setor, cargo ou ação na etapa correspondente do formulário. */
    function editarEstrutura(entidade: EntidadeEstrutura, item: ItemEstrutura): void {
        passoEstrutura = entidade;
        estruturaEditando = { entidade, item };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoEstrutura(): void {
        estruturaEditando = null;
    }

    /** Abre o tipo, modelo ou enquete na etapa correspondente, com os campos completos vindos do backend. */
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

    /** Abre o tipo de informe na etapa Tipo, com a fila completa vinda do backend. */
    async function editarTipoInforme(id: number): Promise<void> {
        const r = await operationApi<{ registro: DetalheEnquete }>(
            config.apiUrl, config.sesskey, 'enquete_detalhar', { entidade: 'tipo', id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaInforme = 'tipo';
        informeTipoEditando = r.registro;
        secaoAtiva = 'novo';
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

    /** Salvar o informe (tipo ou registro) limpa a edição e recarrega as listas. */
    function salvoInforme(mensagem: string): void {
        informeTipoEditando = null;
        informeEditando = null;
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

    /** Abre a função operacional ou o contexto de emprego na etapa dele. */
    function editarFuncao(registro: RegistroFuncao): void {
        etapaFuncao = registro.entidade;
        funcaoEditando = { ...registro };
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoFuncao(): void {
        funcaoEditando = null;
    }

    /** Salvar a função/contexto limpa a edição e recarrega as listas. */
    function salvoFuncao(mensagem: string): void {
        funcaoEditando = null;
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
        // A 4.ª etapa é a edição da programação da agenda: manter a agenda
        // selecionada evita remontar o calendário logo depois de salvar.
        if (etapaProgramacao !== 'programacao') {
            programacaoEditando = null;
        }
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o tipo ou o modelo de publicação na etapa dele, com os campos do backend. */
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

    /** Salvar o tipo, o modelo ou a publicação limpa a edição e recarrega as listas. */
    function salvoPublicacao(mensagem: string): void {
        publicacaoEditando = null;
        versaoCadastros++;
        toasts?.mostrar('success', mensagem);
    }

    /** Abre o tipo ou o motivo da lista de presença na etapa dele, com os campos do backend. */
    async function editarListaPresenca(entidade: 'tipo' | 'motivo', id: number): Promise<void> {
        const r = await operationApi<{ registro: TipoListaPresenca | MotivoListaPresenca }>(
            config.apiUrl, config.sesskey, 'lista_presenca_detalhar', { entidade, id },
        );
        if (!r.ok) {
            erro(r.error);
            return;
        }
        etapaListaPresenca = entidade;
        listaPresencaEditando = r.registro;
        secaoAtiva = 'novo';
    }

    function cancelarEdicaoListaPresenca(): void {
        listaPresencaEditando = null;
    }

    /** Salvar o tipo ou o motivo limpa a edição e recarrega as listas. */
    function salvoListaPresenca(mensagem: string): void {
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

    /** Troca a etapa ativa sem mudar a seção (Novo, Cadastrados ou Upload). */
    function irParaPasso(valor: PassoFluxo): void {
        if (fluxo === 'listapresenca') {
            if (valor !== etapaListaPresenca) {
                listaPresencaEditando = null;
            }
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
        } else if (fluxo === 'informe') {
            if (valor !== etapaInforme) {
                informeTipoEditando = null;
                informeEditando = null;
            }
            etapaInforme = valor as EntidadeInforme;
        } else if (fluxo === 'estrutura') {
            if (valor !== passoEstrutura) {
                estruturaEditando = null;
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
        } else if (fluxo === 'funcao') {
            if (valor !== etapaFuncao) {
                funcaoEditando = null;
            }
            etapaFuncao = valor as EntidadeFuncao;
        } else {
            tipoAtivo = valor as TipoCadastro;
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
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="gs-app">
    <div class="sys-card-atalho gs-atalhos gs-atalhos-duplo">
        <!-- Cadastros de base (pessoas, estrutura, catálogos) acima do divisor. -->
        <div class="gs-atalhos-grupo">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'grupos')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <path d="M16 3.128a4 4 0 0 1 0 7.744" />
                <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                <circle cx="9" cy="7" r="4" />
            </svg>
            <span>Novos grupos, turmas e subturmas</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'estrutura')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect x="16" y="16" width="6" height="6" rx="1" />
                <rect x="2" y="16" width="6" height="6" rx="1" />
                <rect x="9" y="2" width="6" height="6" rx="1" />
                <path d="M5 16v-3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1v3" />
                <path d="M12 12V8" />
            </svg>
            <span>Novos setores, cargos e ações</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'especialidade')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83z" />
                <path d="M2 12a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 12" />
                <path d="M2 17a1 1 0 0 0 .58.91l8.6 3.91a2 2 0 0 0 1.65 0l8.58-3.9A1 1 0 0 0 22 17" />
            </svg>
            <span>Novos quadros e especialidades</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'funcao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M16 20V4a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" />
                <rect width="20" height="14" x="2" y="6" rx="2" />
            </svg>
            <span>Novas funções e contextos</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'competencia')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="M3.85 8.62a4 4 0 0 1 4.78-4.77 4 4 0 0 1 6.74 0 4 4 0 0 1 4.78 4.78 4 4 0 0 1 0 6.74 4 4 0 0 1-4.77 4.78 4 4 0 0 1-6.75 0 4 4 0 0 1-4.78-4.77 4 4 0 0 1 0-6.76Z" />
                <path d="m9 12 2 2 4-4" />
            </svg>
            <span>Novas competências, perfis e funções cognitivas</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'classificador')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <path d="m3 17 2 2 4-4" />
                <path d="m3 7 2 2 4-4" />
                <path d="M13 6h8" />
                <path d="M13 12h8" />
                <path d="M13 18h8" />
            </svg>
            <span>Classificador de itens avaliativos</span>
        </button>
        </div>

        <hr class="gs-atalhos-divisor" />

        <!-- Fluxos que geram registros para análise e arquivamento. -->
        <div class="gs-atalhos-grupo">
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'enquete')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
            <span>Nova enquete</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'informe')}>
            <IconeInforme />
            <span>Novo informe</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'programacao')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="18" height="18" x="3" y="4" rx="2" />
                <path d="M16 2v4" /><path d="M8 2v4" /><path d="M3 10h18" />
                <path d="M8 14h.01" /><path d="M12 14h.01" /><path d="M16 14h.01" />
                <path d="M8 18h.01" /><path d="M12 18h.01" /><path d="M16 18h.01" />
            </svg>
            <span>Nova programação</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'publicacao')}>
            <IconePublicacao />
            <span>Nova publicação</span>
        </button>
        <button type="button" class="sys-btn sys-btn-quadrado-rotulo" onclick={(evento) => abrir(evento, 'listapresenca')}>
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="m9 14 2 2 4-4" />
            </svg>
            <span>Nova lista de presença</span>
        </button>
        </div>
    </div>
</div>

<!-- Fora do .gs-app: o toast é a camada mais alta, acima do drawer (§7). -->
<ToastStack bind:this={toasts} />

{#if drawerAberto}
    <!-- O detalhe abre por cima do drawer esquerdo (§12) e não impede o fechamento dele. -->
    <div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
    <!-- O classificador usa o drawer largo: a grade dele (lista + detalhe) não
         cabe na largura padrão. -->
    <div class="sys-drawer" class:gs-drawer-design={classificadorAberto} role="dialog" aria-modal="true" aria-labelledby="gs-drawer-titulo" tabindex="-1" bind:this={painel}>
        <div class="sys-drawer-cabecalho">
            <div class="sys-faixa-escura">
                <h2 id="gs-drawer-titulo">{classificadorAberto ? 'Classificador de itens avaliativos' : listaPresencaAberta ? 'Nova lista de presença' : publicacaoAberta ? 'Nova publicação' : programacaoAberta ? (secaoAtiva === 'acesso' ? 'Abrir programação' : etapaProgramacao === 'programacao' ? 'Edição de programação' : 'Nova programação') : informeAberto ? (informeEditando && secaoAtiva === 'novo' ? 'Editar informe' : 'Novo informe') : enqueteAberta ? 'Nova enquete' : estruturaAberta ? 'Novos setores, cargos e ações' : especialidadeAberta ? 'Novos quadros e especialidades' : funcaoAberta ? 'Novas funções e contextos' : competenciaAberta ? 'Novas competências, perfis e funções cognitivas' : 'Novos grupos, turmas e subturmas'}</h2>
            </div>
            <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
        </div>
        <!-- Sem sidebar e sem etapas no classificador: a tela não tem seções
             (Novo, Cadastrados, Upload) nem passos, e o corpo vira uma coluna. -->
        <div class="sys-drawer-corpo gs-drawer-corpo" class:gs-drawer-classificador={classificadorAberto}>
            {#if !classificadorAberto}
            <nav class="gs-menu" aria-label="Seções do cadastro">
                {#each itensMenu as item (item.valor)}
                    {#if !(listaPresencaAberta && item.valor === 'upload') && !(item.valor === 'acesso' && !informeAberto && !enqueteAberta && !publicacaoAberta && !programacaoAberta && !listaPresencaAberta)}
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
                {#if !classificadorAberto && !((informeAberto || enqueteAberta || publicacaoAberta || programacaoAberta || listaPresencaAberta) && secaoAtiva === 'acesso')}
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

                {#if classificadorAberto}
                    <ClassificadorItens {config} aoErro={erro} aoSucesso={salvoClassificador} />
                {:else if listaPresencaAberta && secaoAtiva === 'acesso'}
                    <ListaPresencaForm {config} aoSalvo={salvoListaPresenca} variante="acesso" />
                {:else if listaPresencaAberta && secaoAtiva === 'novo' && etapaListaPresenca === 'tipo'}
                    {#key listaPresencaEditando?.id ?? 0}
                        <ListaPresencaTipoForm {config} aoSalvo={salvoListaPresenca} registro={listaPresencaEditando as TipoListaPresenca | null}
                            aoCancelar={cancelarEdicaoListaPresenca} />
                    {/key}
                {:else if listaPresencaAberta && secaoAtiva === 'novo' && etapaListaPresenca === 'motivo'}
                    {#key listaPresencaEditando?.id ?? 0}
                        <ListaPresencaMotivoForm {config} aoSalvo={salvoListaPresenca} registro={listaPresencaEditando as MotivoListaPresenca | null}
                            aoCancelar={cancelarEdicaoListaPresenca} />
                    {/key}
                {:else if listaPresencaAberta && secaoAtiva === 'novo'}
                    <ListaPresencaForm {config} aoSalvo={salvoListaPresenca} />
                {:else if publicacaoAberta && secaoAtiva === 'novo' && etapaPublicacao === 'tipo'}
                    {#key publicacaoEditando?.id ?? 0}
                        <PublicacaoTipoForm {config} aoSalvo={salvoPublicacao} registro={publicacaoEditando}
                            aoCancelar={cancelarEdicaoPublicacao} />
                    {/key}
                {:else if publicacaoAberta && secaoAtiva === 'novo' && etapaPublicacao === 'modelo'}
                    {#key publicacaoEditando?.id ?? 0}
                        <PublicacaoModeloForm {config} aoSalvo={salvoPublicacao} registro={publicacaoEditando}
                            aoCancelar={cancelarEdicaoPublicacao} />
                    {/key}
                {:else if publicacaoAberta && secaoAtiva === 'novo'}
                    <PublicacaoForm {config} aoSalvo={salvoPublicacao} />
                {:else if publicacaoAberta && secaoAtiva === 'acesso'}
                    <AcessoPublicacao {config} aoSalvo={salvoPublicacao} />
                {:else if programacaoAberta && secaoAtiva === 'acesso'}
                    <AcessoProgramacao {config} aoAbrir={abrirProgramacaoDaAgenda} />
                {:else if enqueteAberta && secaoAtiva === 'acesso'}
                    <AcessoEnquete {config} aoSalvo={sucesso} />
                {:else if informeAberto && secaoAtiva === 'acesso'}
                    <AcessoInforme {config} aoSalvo={salvoInforme} />
                {:else if informeAberto && secaoAtiva === 'novo' && etapaInforme === 'tipo'}
                    {#key informeTipoEditando?.id ?? 0}
                        <InformeTipoForm {config} aoSalvo={salvoInforme} registro={informeTipoEditando}
                            aoCancelar={cancelarEdicaoInformeTipo} />
                    {/key}
                {:else if informeAberto && secaoAtiva === 'novo'}
                    {#key informeEditando?.id ?? 0}
                        <InformeForm {config} aoSalvo={salvoInforme} registro={informeEditando}
                            aoCancelar={cancelarEdicaoInforme} />
                    {/key}
                {:else if enqueteAberta && secaoAtiva === 'novo'}
                    <EnquetesForm {config} aoSalvo={sucesso} bind:entidade={etapaEnquete}
                        registro={enqueteEditando} aoCancelar={cancelarEdicaoEnquete} />
                {:else if estruturaAberta && secaoAtiva === 'novo'}
                    <EstruturaForm {config} aoSalvo={salvoEstrutura} bind:passo={passoEstrutura}
                        registro={estruturaEditando} aoCancelar={cancelarEdicaoEstrutura} />
                {:else if especialidadeAberta && secaoAtiva === 'novo'}
                    <EspecialidadesForm {config} aoSalvo={salvoEspecialidade} bind:passo={passoEspecialidade}
                        registro={especialidadeEditando} aoCancelar={cancelarEdicaoEspecialidade} />
                {:else if funcaoAberta && secaoAtiva === 'novo'}
                    {#key `${etapaFuncao}-${funcaoEditando?.id ?? 0}`}
                        <FuncoesForm {config} entidade={etapaFuncao}
                            registro={funcaoEditando} aoSalvo={salvoFuncao}
                            aoCancelar={cancelarEdicaoFuncao} />
                    {/key}
                {:else if competenciaAberta && secaoAtiva === 'novo'}
                    {#key `${etapaCompetencia}-${competenciaEditando?.id ?? 0}`}
                        <CompetenciasForm {config} entidade={etapaCompetencia}
                            registro={competenciaEditando} aoSalvo={salvoCompetencia}
                            aoCancelar={cancelarEdicaoCompetencia} />
                    {/key}
                {:else if programacaoAberta && secaoAtiva === 'novo'}
                    {#key `${etapaProgramacao}-${programacaoEditando?.id ?? 0}`}
                        <ProgramacaoForm {config} entidade={etapaProgramacao}
                            registro={programacaoEditando} aoSalvo={salvoProgramacao}
                            aoCancelar={cancelarEdicaoProgramacao} />
                    {/key}
                {:else if secaoAtiva === 'novo'}
                    <FormularioCadastro {config} aoSalvo={salvo} aoCancelar={cancelarEdicao} bind:tipoAtivo registro={registroEditando} />
                {:else if secaoAtiva === 'cadastrados' && listaPresencaAberta && (etapaListaPresenca === 'tipo' || etapaListaPresenca === 'motivo')}
                    <ListaTiposPresenca {config} entidade={etapaListaPresenca as 'tipo' | 'motivo'}
                        versao={versaoCadastros}
                        aoEditar={(id) => editarListaPresenca(etapaListaPresenca as 'tipo' | 'motivo', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && listaPresencaAberta}
                    <ListaPresencas {config} versao={versaoCadastros}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && publicacaoAberta && etapaPublicacao === 'tipo'}
                    <ListaTiposPublicacao {config} versao={versaoCadastros}
                        aoEditar={(id) => editarPublicacao('tipo', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && publicacaoAberta && etapaPublicacao === 'modelo'}
                    <ListaModelosPublicacao {config} versao={versaoCadastros}
                        aoEditar={(id) => editarPublicacao('modelo', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && publicacaoAberta}
                    <ListaPublicacoes {config} versao={versaoCadastros}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && informeAberto && etapaInforme === 'tipo'}
                    <ListaTiposInforme {config} versao={versaoCadastros} aoEditar={editarTipoInforme}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && informeAberto && etapaInforme === 'informe'}
                    <ListaInformes {config} versao={versaoCadastros} aoErro={erro} aoSucesso={sucesso}
                        aoEditar={editarInforme} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'tipo'}
                    <ListaTiposEnquete {config} versao={versaoCadastros} aoEditar={(id) => editarEnquete('tipo', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'modelo'}
                    <ListaModelosEnquete {config} versao={versaoCadastros} aoEditar={(id) => editarEnquete('modelo', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && enqueteAberta && etapaEnquete === 'enquete'}
                    <ListaEnquetes {config} versao={versaoCadastros} aoEditar={(id) => editarEnquete('enquete', id)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'cargo'}
                    <ListaCargos {config} versao={versaoCadastros} aoEditar={(item) => editarEstrutura('cargo', item)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'setor'}
                    <ListaSetores {config} versao={versaoCadastros} aoEditar={(item) => editarEstrutura('setor', item)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta && passoEstrutura === 'acao'}
                    <ListaAcoes {config} versao={versaoCadastros} aoEditar={(item) => editarEstrutura('acao', item)}
                        aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && estruturaAberta}
                    <p class="sys-vazio">Nada para listar neste passo.</p>
                {:else if secaoAtiva === 'cadastrados' && especialidadeAberta}
                    <ListaEspecialidades {config} entidade={passoEspecialidade} versao={versaoCadastros}
                        aoEditar={editarEspecialidade} aoErro={erro} aoSucesso={sucesso} {aoDetalhar} />
                {:else if secaoAtiva === 'cadastrados' && funcaoAberta}
                    <ListaFuncoes {config} entidade={etapaFuncao} versao={versaoCadastros}
                        aoEditar={editarFuncao} aoErro={erro} aoSucesso={sucesso}
                        aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                            { funcao: registro.entidade, registro }, gatilhoDetalhe)} />
                {:else if secaoAtiva === 'cadastrados' && competenciaAberta}
                    <ListaCompetencias {config} entidade={etapaCompetencia} versao={versaoCadastros}
                        aoEditar={editarCompetencia} aoErro={erro} aoSucesso={sucesso}
                        aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                            { competencia: registro.entidade, registro }, gatilhoDetalhe)} />
                {:else if secaoAtiva === 'cadastrados' && programacaoAberta}
                    <ListaProgramacao {config} entidade={etapaProgramacao} versao={versaoCadastros}
                        aoEditar={(registro) => editarProgramacao(registro.entidade, registro.id)}
                        aoErro={erro} aoSucesso={sucesso}
                        aoDetalhar={(registro, gatilhoDetalhe) => aoDetalhar(
                            { programacao: registro.entidade, registro }, gatilhoDetalhe)} />
                {:else if secaoAtiva === 'cadastrados'}
                    <ListaCadastrados {config} tipo={tipoAtivo} aoEditar={(r) => editar(r, tipoAtivo)} aoErro={erro} aoSucesso={sucesso} versao={versaoCadastros} {aoDetalhar} />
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
        funcao={alvoDetalhe.funcao} programacao={alvoDetalhe.programacao}
        publicacao={alvoDetalhe.publicacao} listapresenca={alvoDetalhe.listapresenca}
        registro={alvoDetalhe.registro} aoFechar={fecharDetalhe} />
{/if}

<style>
    /* Atalhos em dois grupos: cadastros de base acima do divisor horizontal e
       os fluxos de análise/arquivamento abaixo dele. */
    .gs-atalhos-duplo {
        flex-direction: column;
        gap: 1rem;
    }
    .gs-atalhos-grupo {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 1.25rem;
    }
    .gs-atalhos-divisor {
        width: 100%;
        margin: 0;
        border: 0;
        border-top: 1px solid var(--color-base-300);
    }
    /* O classificador não tem sidebar: o corpo do drawer vira uma coluna só. */
    .gs-drawer-corpo.gs-drawer-classificador {
        grid-template-columns: minmax(0, 1fr);
    }
</style>
