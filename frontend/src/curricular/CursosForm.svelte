<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Paginacao from '../lib/Paginacao.svelte';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import { paginaEfetiva, paginar, totalPaginas } from '../lib/paginar';
    import { ChevronDownOutline, GraduationCapOutline, LinkOutline, SchoolOutline } from 'flowbite-svelte-icons';
    import type { Opcao } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type {
        CursoAcademico,
        EntidadeCursoAcademico,
        OpcaoVinculo,
        RegistroCursoAcademico,
        TipoCursoAcademico,
        VinculoCurso,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        versao = 0,
        aoSalvo,
        aoCancelar,
        aoEditar,
        aoDetalhar,
        aoErro,
    }: {
        config: ConfigApp;
        entidade: EntidadeCursoAcademico;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroCursoAcademico | null;
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroCursoAcademico) => void;
        aoDetalhar: (registro: RegistroCursoAcademico, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    const PREFIXO: Record<string, string> = {
        curso_tipo: 'Modalidade_de_curso_',
        curso: 'Curso_',
        curso_vinculo: 'Vínculo_de_curso_',
    };
    const ROTULO: Record<EntidadeCursoAcademico, string> = {
        curso_tipo: 'Modalidade de curso',
        curso: 'Curso',
        projeto: 'Projeto pedagógico de curso',
        curso_vinculo: 'Vínculo do curso',
    };

    let nome = $state('');
    // A modalidade de curso não tem campo Nome: o código é o rótulo.
    let semNome = $derived(entidade === 'curso_tipo' || entidade === 'curso');
    let codigo = $state('');
    let descricao = $state('');
    let sigla = $state('');
    let tipoid = $state(0);
    // Datas do curso ("Início em"/"Término em") no formato aaaa-mm-dd do input.
    // Vazio = sem data; o serviço grava 0 e valida a ordem do período.
    let datainicio = $state('');
    let datafim = $state('');
    // Booleano do curso, padrão Não (false).
    let arquivado = $state(false);

    // Etapa de vínculo: uma seleção para curso, projeto, currículo, perfil e
    // turma; multiseleção para especialidade.
    let vinculoid = $state(0);
    // Título do vínculo carregado na edição: enviado de volta para a gravação
    // preservar o código gravado (a numeração não avança na edição, §6).
    let vinculotitulo = $state('');
    let cursoid = $state(0);
    let projetoid = $state(0);
    let curriculoid = $state(0);
    let perfilid = $state(0);
    let turmaids = $state<number[]>([]);
    let especialidadeids = $state<number[]>([]);

    let tipos = $state<TipoCursoAcademico[]>([]);
    let cursos = $state<CursoAcademico[]>([]);
    let projetos = $state<OpcaoVinculo[]>([]);
    let curriculos = $state<OpcaoVinculo[]>([]);
    let perfis = $state<OpcaoVinculo[]>([]);
    let turmas = $state<OpcaoVinculo[]>([]);
    let especialidades = $state<OpcaoVinculo[]>([]);

    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let ehVinculo = $derived(entidade === 'curso_vinculo');
    // O vínculo do curso é montado no formulário do próprio curso, que é o curso
    // em criação: a seção só aparece no cadastro novo (§16).
    let ehCurso = $derived(entidade === 'curso');
    let editando = $derived(registro !== null && registro.entidade === entidade);
    // Vínculo opcional: o curso pode nascer sem projeto/currículo/perfil e receber
    // os vínculos depois. Se um campo for preenchido, todos passam a ser exigidos.
    let vinculoPreenchido = $derived(projetoid > 0
        || turmaids.length > 0 || especialidadeids.length > 0);

    let opcoesTurmas = $derived<Opcao[]>(
        turmas.map((item) => ({ id: item.id, nome: item.title })),
    );
    let opcoesEspecialidades = $derived<Opcao[]>(
        especialidades.map((item) => ({ id: item.id, nome: item.title })),
    );

    // Estudantes da turma escolhida: a tela lista quem está nela (§13), com a
    // paginação de 5 em 5. A chave evita recarregar ao abrir a edição.
    let usuariosTurma = $state<{ id: number; nome: string }[]>([]);
    let carregandoUsuarios = $state(false);
    let paginaUsuarios = $state(1);
    let paginasUsuarios = $derived(totalPaginas(usuariosTurma));
    let usuariosVisiveis = $derived(paginar(usuariosTurma, paginaUsuarios));
    let turmaProcessada = $state(0);

    $effect(() => {
        const turmaid = turmaids[0] ?? 0;
        if (turmaid === turmaProcessada) return;
        turmaProcessada = turmaid;
        void carregarUsuariosTurma(turmaid);
    });

    /** Nomes dos estudantes da turma (a ação devolve ids e nomes). */
    async function carregarUsuariosTurma(turmaid: number): Promise<void> {
        paginaUsuarios = 1;
        if (turmaid <= 0) {
            usuariosTurma = [];
            return;
        }
        carregandoUsuarios = true;
        const r = await operationApi<{ usuarios: { id: number; nome: string }[] }>(
            config.apiUrl, config.sesskey, 'usuarios_turmas', { ids: [turmaid] },
        );
        carregandoUsuarios = false;
        if (r.ok) {
            usuariosTurma = r.usuarios;
        } else {
            usuariosTurma = [];
            erro = r.error;
        }
    }

    // O currículo e o perfil vêm do projeto pedagógico; a tela do curso só os
    // mostra, sem dropdown. O vínculo guarda os valores herdados para o resto do
    // plugin (grade, livro de notas, relatórios) continuar lendo as mesmas colunas.
    let projetoSelecionado = $derived(projetos.find((item) => item.id === projetoid) ?? null);
    let textoCurriculoHerdado = $derived(!projetoid
        ? 'Selecione o projeto pedagógico…'
        : (projetoSelecionado?.curriculonome
            || curriculos.find((item) => item.id === curriculoid)?.title
            || 'Projeto sem currículo definido'));
    let textoPerfilHerdado = $derived(!projetoid
        ? 'Selecione o projeto pedagógico…'
        : (projetoSelecionado?.perfilnome
            || perfis.find((item) => item.id === perfilid)?.title
            || 'Projeto sem perfil por competências definido'));

    $effect(() => {
        const projeto = projetos.find((item) => item.id === projetoid);
        if (projeto) {
            curriculoid = projeto.curriculoid ?? 0;
            perfilid = projeto.perfilid ?? 0;
        } else if (!projetoid) {
            curriculoid = 0;
            perfilid = 0;
        }
    });

    // O aviso da etapa de vínculo lista só o que ainda falta cadastrar.
    let faltantes = $derived([
        cursos.length === 0 ? 'um curso acadêmico' : '',
        projetos.length === 0 ? 'um projeto pedagógico com currículo e perfil' : '',
        turmas.length === 0 ? 'uma turma' : '',
        especialidades.length === 0 ? 'uma especialidade' : '',
    ].filter((item) => item !== ''));
    let semBase = $derived(ehVinculo && faltantes.length > 0);

    /** Carrega os tipos, os cursos e as opções dos campos de vínculo. */
    onMount(async () => {            const lista = await operationApi<{
                tipos: TipoCursoAcademico[];
            cursos: CursoAcademico[];
            vinculos: VinculoCurso[];
            projetos: OpcaoVinculo[];
            curriculos: OpcaoVinculo[];
            perfis: OpcaoVinculo[];
            turmas: OpcaoVinculo[];
            especialidades: OpcaoVinculo[];
        }>(config.apiUrl, config.sesskey, 'curso_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        tipos = lista.tipos;
        cursos = lista.cursos;
        projetos = lista.projetos;
        curriculos = lista.curriculos;
        perfis = lista.perfis;
        turmas = lista.turmas;
        especialidades = lista.especialidades;
        carregando = false;

        if (registro?.entidade === 'curso_vinculo') {
            vinculoid = registro.id;
            cursoid = registro.cursoid;
            projetoid = registro.projetoid;
            curriculoid = registro.curriculoid;
            perfilid = registro.perfilid;
            turmaids = [...registro.turmaids];
            especialidadeids = [...registro.especialidadeids];
            codigo = registro.title ?? '';
            return;
        }
        if (registro && registro.entidade === entidade) {
            nome = registro.name;
            codigo = registro.title;
            descricao = (registro as { description?: string }).description ?? '';
            // A sigla só existe no curso; a carga ignora o campo nas demais etapas.
            sigla = registro.entidade === 'curso' ? registro.sigla : '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            if (registro.entidade === 'curso') {
                tipoid = registro.tipoid;
                datainicio = registro.datainicioiso ?? '';
                datafim = registro.datafimiso ?? '';
                // Editar o curso edita também o vínculo que o Novo grava junto: a
                // seção carrega o vínculo do curso (o primeiro, quando houver mais
                // de um) para os mesmos campos do cadastro novo (§16).
                const vinculo = lista.vinculos.find((item) => item.cursoid === registro.id);
                if (vinculo) {
                    vinculoid = vinculo.id;
                    vinculotitulo = vinculo.title;
                    projetoid = vinculo.projetoid;
                    curriculoid = vinculo.curriculoid;
                    perfilid = vinculo.perfilid;
                    turmaids = [...vinculo.turmaids];
                    especialidadeids = [...vinculo.especialidadeids];
                }
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático da etapa ativa (Modalidade_de_curso_/Curso_ + 4 números crescentes). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'curso_proximo_codigo', { campo: entidade },
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (ehCurso && datainicio && datafim && datafim < datainicio) {
            erro = 'O término do curso não pode ser anterior ao início.';
            return;
        }
        if (ehCurso && vinculoPreenchido) {
            const faltaNoVinculo = !projetoid ? 'Selecione o projeto pedagógico do vínculo.'
                : !curriculoid ? 'O projeto pedagógico selecionado não tem currículo definido.'
                    : !perfilid ? 'O projeto pedagógico selecionado não tem perfil por competências definido.'
                        : turmaids.length === 0 ? 'Selecione a turma do vínculo.'
                            : especialidadeids.length === 0 ? 'Selecione ao menos uma especialidade do vínculo.' : '';
            if (faltaNoVinculo) {
                erro = faltaNoVinculo;
                return;
            }
        }
        if (ehVinculo) {
            if (!cursoid) {
                erro = 'Selecione o curso.';
                return;
            }
            if (!projetoid) {
                erro = 'Selecione o projeto pedagógico.';
                return;
            }
            if (!curriculoid) {
                erro = 'O projeto pedagógico selecionado não tem currículo definido.';
                return;
            }
            if (!perfilid) {
                erro = 'O projeto pedagógico selecionado não tem perfil por competências definido.';
                return;
            }
            if (turmaids.length === 0) {
                erro = 'Selecione a turma.';
                return;
            }
            if (especialidadeids.length === 0) {
                erro = 'Selecione ao menos uma especialidade.';
                return;
            }
            confirmar = true;
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida as referências. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;

        if (ehVinculo) {
            const dados: Record<string, unknown> = {
                title: codigo.trim(),
                cursoid,
                projetoid,
                curriculoid,
                perfilid,
                turmaids,
                especialidadeids,
            };
            if (vinculoid > 0) {
                dados.id = vinculoid;
            }
            const r = await operationApi(config.apiUrl, config.sesskey, 'curso_vinculo_salvar', dados);
            salvando = false;
            if (!r.ok) {
                erro = r.error;
                return;
            }
            aoSalvo(`Vínculo do curso ${eraEdicao ? 'atualizado' : 'salvo'}.`);
            if (!eraEdicao) {
                cursoid = 0;
                projetoid = 0;
                curriculoid = 0;
                perfilid = 0;
                turmaids = [];
                especialidadeids = [];
                await atualizarCodigo();
            }
            return;
        }

        const dados: Record<string, unknown> = {
            // Nos tipos sem Nome o servidor grava o código como rótulo.
            name: semNome ? '' : nome.trim(),
            title: codigo.trim(),
            description: descricao.trim(),
            entidade,
        };
        if (entidade === 'curso') {
            dados.tipoid = tipoid;
            dados.sigla = sigla;
            dados.datainicio = datainicio;
            dados.datafim = datafim;
        }
        // Modalidade de curso e curso: o mesmo booleano (padrão Não).
        dados.arquivado = arquivado;
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'curso_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // O curso é o dono do vínculo: grava a seção da tela nele assim que o
        // curso existe (§16), tanto no cadastro novo quanto na edição — o Editar
        // tem os mesmos campos do Novo. Sem nenhum campo preenchido, o curso fica
        // sem vínculo.
        if (ehCurso && vinculoPreenchido) {
            const cursoidSalvo = eraEdicao && registro
                ? registro.id : Number((r as { id?: number }).id ?? 0);
            if (cursoidSalvo > 0) {
                const rv = await operationApi(config.apiUrl, config.sesskey, 'curso_vinculo_salvar', {
                    // Na edição o título gravado volta como está: o código não muda.
                    title: vinculoid > 0 ? vinculotitulo : '',
                    cursoid: cursoidSalvo,
                    projetoid,
                    curriculoid,
                    perfilid,
                    turmaids,
                    especialidadeids,
                    ...(vinculoid > 0 ? { id: vinculoid } : {}),
                });
                if (!rv.ok) {
                    erro = rv.error;
                    return;
                }
            }
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            descricao = '';
            sigla = '';
            tipoid = 0;
            datainicio = '';
            datafim = '';
            arquivado = false;
            projetoid = 0;
            curriculoid = 0;
            perfilid = 0;
            turmaids = [];
            especialidadeids = [];
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        nome = '';
        codigo = '';
        descricao = '';
        sigla = '';
        tipoid = 0;
        datainicio = '';
        datafim = '';
        arquivado = false;
        vinculoid = 0;
        vinculotitulo = '';
        cursoid = 0;
        projetoid = 0;
        curriculoid = 0;
        perfilid = 0;
        turmaids = [];
        especialidadeids = [];
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

{#snippet campoTurma()}
    <SeletorUnico rotulo="Turma" opcoes={opcoesTurmas}
        selecionado={turmaids[0] ?? 0}
        aoEscolher={(id) => (turmaids = id > 0 ? [id] : [])}
        placeholder="Selecione a turma"
        textoVazio="Nenhuma turma cadastrada." />
    {#if turmaids.length > 0}
        <div class="gs-turma-usuarios">
            <h4 class="sys-label">Estudantes da turma</h4>
            {#if carregandoUsuarios}
                <p class="sys-muted" role="status" aria-busy="true">Carregando estudantes…</p>
            {:else if usuariosTurma.length === 0}
                <p class="sys-muted">Nenhum estudante nesta turma.</p>
            {:else}
                <ul class="gs-turma-usuarios-lista" aria-label="Estudantes da turma">
                    {#each usuariosVisiveis as usuario (usuario.id)}
                        <li>{usuario.nome}</li>
                    {/each}
                </ul>
                <Paginacao pagina={paginaEfetiva(paginaUsuarios, paginasUsuarios)}
                    paginas={paginasUsuarios} rotulo="Estudantes da turma"
                    aoMudar={(nova) => (paginaUsuarios = nova)} />
            {/if}
        </div>
    {/if}
{/snippet}

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true">
            {#if entidade === 'curso_tipo'}
                <SchoolOutline />
            {:else if entidade === 'curso'}
                <GraduationCapOutline />
            {:else}
                <LinkOutline />
            {/if}
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="crs-titulo">
                {editando
                    ? `Editar ${ROTULO[entidade].toLowerCase()}`
                    : entidade === 'curso_tipo'
                        ? 'Nova modalidade de curso'
                        : entidade === 'curso'
                            ? 'Novo curso'
                            : entidade === 'curso_vinculo'
                                ? 'Novo vínculo de curso'
                                : 'Novo cadastro'}
            </h3>
            <p class="sys-muted">
                {#if entidade === 'curso_tipo'}
                    Cadastre o Título e, se quiser, uma descrição. A modalidade é opcional no curso.
                {:else if entidade === 'curso'}
                    Informe a sigla, a modalidade, o período e o vínculo do curso.
                {:else if ehVinculo}
                    Escolha o curso, o projeto, o currículo, o perfil, a turma e as especialidades.
                {:else}
                    Preencha os dados do cadastro.
                {/if}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Para criar o vínculo, cadastre antes: {faltantes.join(', ')}.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="crs-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span>
                    {entidade === 'curso_tipo' ? 'Dados da modalidade' : entidade === 'curso' ? 'Dados do curso e vínculo' : 'Dados do vínculo'}
                </legend>
            {#if ehVinculo}
                <label class="sys-label" for="crs-curso">Curso</label>
                <select id="crs-curso" class="sys-selecao" required bind:value={cursoid}>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-projeto">Projeto pedagógico</label>
                <select id="crs-projeto" class="sys-selecao" required bind:value={projetoid}>
                    <option value={0}>Selecione o projeto pedagógico…</option>
                    {#each projetos as projeto (projeto.id)}
                        <option value={projeto.id}>{projeto.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-curriculo-vinculo">Currículo (herdado do projeto)</label>
                <input id="crs-curriculo-vinculo" class="sys-campo" type="text" readonly
                    value={textoCurriculoHerdado} />

                <label class="sys-label" for="crs-perfil-vinculo">Perfil por competências (herdado do projeto)</label>
                <input id="crs-perfil-vinculo" class="sys-campo" type="text" readonly
                    value={textoPerfilHerdado} />

                {@render campoTurma()}
                <MultiSelect rotulo="Especialidades" opcoes={opcoesEspecialidades}
                    bind:selecionados={especialidadeids} textoVazio="Nenhuma especialidade cadastrada." />
            {:else}
                {#if entidade === 'curso'}
                    <label class="sys-label" for="crs-sigla">Sigla</label>
                    <input id="crs-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla} />
                {/if}

                {#if entidade === 'curso'}
                    <label class="sys-label" for="crs-tipo">Modalidade de curso</label>
                    <select id="crs-tipo" class="sys-selecao" bind:value={tipoid}>
                        <option value={0}>Sem modalidade definida</option>
                        {#each tipos as tipo (tipo.id)}
                            <option value={tipo.id}>{tipo.title || tipo.name}</option>
                        {/each}
                    </select>
                {/if}

                {#if entidade === 'curso'}
                    <label class="sys-label" for="crs-inicio">Início em</label>
                    <input id="crs-inicio" class="sys-campo" type="date" bind:value={datainicio} />

                    <label class="sys-label" for="crs-fim">Término em</label>
                    <input id="crs-fim" class="sys-campo" type="date" bind:value={datafim} />
                    <p class="sys-muted">Opcional: período de oferecimento do curso.</p>
                {/if}

                <label class="sys-label" for="crs-descricao">Descrição</label>
                <textarea id="crs-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>
                <p class="sys-muted">Opcional: informações complementares do cadastro.</p>

                <CampoArquivado id="crs-arquivado" bind:arquivado />
            {/if}

            </fieldset>

            {#if ehCurso}
                <!-- Vínculo do curso no próprio cadastro, novo e em edição: o curso
                     é o que está sendo gravado, então não há dropdown de curso (§16). -->
                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Vínculo do curso
                    </legend>
                    <p class="sys-muted">
                        Opcional: o vínculo abaixo é gravado junto com o curso. Currículo e perfil
                        por competências vêm do projeto pedagógico escolhido.
                    </p>

                <label class="sys-label" for="crs-projeto">Projeto pedagógico</label>
                <select id="crs-projeto" class="sys-selecao" bind:value={projetoid}>
                    <option value={0}>Selecione o projeto pedagógico…</option>
                    {#each projetos as projeto (projeto.id)}
                        <option value={projeto.id}>{projeto.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-curriculo-curso">Currículo (herdado do projeto)</label>
                <input id="crs-curriculo-curso" class="sys-campo" type="text" readonly
                    value={textoCurriculoHerdado} />

                <label class="sys-label" for="crs-perfil-curso">Perfil por competências (herdado do projeto)</label>
                <input id="crs-perfil-curso" class="sys-campo" type="text" readonly
                    value={textoPerfilHerdado} />

                {@render campoTurma()}
                    <MultiSelect rotulo="Especialidades" opcoes={opcoesEspecialidades}
                        bind:selecionados={especialidadeids} textoVazio="Nenhuma especialidade cadastrada." />
                </fieldset>
            {/if}

            <div class="gs-acesso-acoes">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<style>
    .gs-turma-usuarios {
        display: grid;
        gap: 0.4rem;
    }
    .gs-turma-usuarios-lista {
        margin: 0;
        padding: 0.5rem 0.75rem 0.5rem 1.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        max-height: 16rem;
        overflow: auto;
    }
</style>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="crs-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${PREFIXO[entidade]} + 4 números.`} />
    {/snippet}
</DialogoConfirmacao>

