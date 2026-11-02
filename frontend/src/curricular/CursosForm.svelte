<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../gestao/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import MultiSelect from '../gestao/MultiSelect.svelte';
    import ListaCursos from './ListaCursos.svelte';
    import type { Opcao } from '../gestao/types';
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
    // Etapas cuja lista de cadastrados fica no fim do próprio formulário Novo (§13).
    const LISTA_EMBUTIDA: Partial<Record<EntidadeCursoAcademico, string>> = {
        curso_tipo: 'Modalidades de curso cadastradas',
        curso: 'Cursos cadastrados',
        curso_vinculo: 'Vínculos do curso cadastrados',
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
    let sigla = $state('');
    let tipoid = $state(0);

    // Etapa de vínculo: uma seleção para curso, projeto, currículo e perfil;
    // multiseleção para turma e especialidade.
    let vinculoid = $state(0);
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
    let vinculoPreenchido = $derived(projetoid > 0 || curriculoid > 0 || perfilid > 0
        || turmaids.length > 0 || especialidadeids.length > 0);

    let opcoesTurmas = $derived<Opcao[]>(
        turmas.map((item) => ({ id: item.id, nome: item.title })),
    );
    let opcoesEspecialidades = $derived<Opcao[]>(
        especialidades.map((item) => ({ id: item.id, nome: item.title })),
    );

    // O aviso da etapa de vínculo lista só o que ainda falta cadastrar.
    let faltantes = $derived([
        cursos.length === 0 ? 'um curso acadêmico' : '',
        projetos.length === 0 ? 'um projeto pedagógico' : '',
        curriculos.length === 0 ? 'um currículo' : '',
        perfis.length === 0 ? 'um perfil por competências' : '',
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
            // A sigla só existe no curso; a carga ignora o campo nas demais etapas.
            sigla = registro.entidade === 'curso' ? registro.sigla : '';
            if (registro.entidade === 'curso') {
                tipoid = registro.tipoid;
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
        if (ehCurso && vinculoPreenchido) {
            const faltaNoVinculo = !projetoid ? 'Selecione o projeto pedagógico do vínculo.'
                : !curriculoid ? 'Selecione o currículo do vínculo.'
                    : !perfilid ? 'Selecione o perfil por competências do vínculo.'
                        : turmaids.length === 0 ? 'Selecione ao menos uma turma do vínculo.'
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
                erro = 'Selecione o currículo.';
                return;
            }
            if (!perfilid) {
                erro = 'Selecione o perfil por competências.';
                return;
            }
            if (turmaids.length === 0) {
                erro = 'Selecione ao menos uma turma.';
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
            entidade,
        };
        if (entidade === 'curso') {
            dados.tipoid = tipoid;
            dados.sigla = sigla;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'curso_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        // O curso em criação é o dono do vínculo: grava a seção da tela nele assim
        // que o curso existe (§16). Sem nenhum campo preenchido, o curso nasce sem
        // vínculo.
        if (ehCurso && !eraEdicao && vinculoPreenchido) {
            const cursoidSalvo = Number((r as { id?: number }).id ?? 0);
            if (cursoidSalvo > 0) {
                const rv = await operationApi(config.apiUrl, config.sesskey, 'curso_vinculo_salvar', {
                    title: '',
                    cursoid: cursoidSalvo,
                    projetoid,
                    curriculoid,
                    perfilid,
                    turmaids,
                    especialidadeids,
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
            sigla = '';
            tipoid = 0;
            projetoid = 0;
            curriculoid = 0;
            perfilid = 0;
            turmaids = [];
            especialidadeids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        tipoid = 0;
        vinculoid = 0;
        cursoid = 0;
        projetoid = 0;
        curriculoid = 0;
        perfilid = 0;
        turmaids = [];
        especialidadeids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{editando ? `Editar: ${ROTULO[entidade]}` : ROTULO[entidade]}</h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Para criar o vínculo, cadastre antes: {faltantes.join(', ')}.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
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

                <label class="sys-label" for="crs-curriculo">Currículo</label>
                <select id="crs-curriculo" class="sys-selecao" required bind:value={curriculoid}>
                    <option value={0}>Selecione o currículo…</option>
                    {#each curriculos as curriculo (curriculo.id)}
                        <option value={curriculo.id}>{curriculo.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-perfil">Perfil por competências</label>
                <select id="crs-perfil" class="sys-selecao" required bind:value={perfilid}>
                    <option value={0}>Selecione o perfil por competências…</option>
                    {#each perfis as perfil (perfil.id)}
                        <option value={perfil.id}>{perfil.title}</option>
                    {/each}
                </select>

                <MultiSelect rotulo="Turmas" opcoes={opcoesTurmas}
                    bind:selecionados={turmaids} textoVazio="Nenhuma turma cadastrada." />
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

                <!-- Modalidade de curso e curso não têm Descrição: o Título é o rótulo. -->
                
            {/if}

            {#if ehCurso && !editando}
                <!-- Vínculo do curso no próprio cadastro: o curso é o que está sendo
                     criado, então não há dropdown de curso (§16). -->
                <h4 class="gs-passo-subtitulo">Vínculo do curso</h4>
                <p class="sys-muted">
                    Opcional: o vínculo abaixo é gravado para o curso que está sendo criado.
                </p>

                <label class="sys-label" for="crs-projeto">Projeto pedagógico</label>
                <select id="crs-projeto" class="sys-selecao" bind:value={projetoid}>
                    <option value={0}>Selecione o projeto pedagógico…</option>
                    {#each projetos as projeto (projeto.id)}
                        <option value={projeto.id}>{projeto.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-curriculo">Currículo</label>
                <select id="crs-curriculo" class="sys-selecao" bind:value={curriculoid}>
                    <option value={0}>Selecione o currículo…</option>
                    {#each curriculos as curriculo (curriculo.id)}
                        <option value={curriculo.id}>{curriculo.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="crs-perfil">Perfil por competências</label>
                <select id="crs-perfil" class="sys-selecao" bind:value={perfilid}>
                    <option value={0}>Selecione o perfil por competências…</option>
                    {#each perfis as perfil (perfil.id)}
                        <option value={perfil.id}>{perfil.title}</option>
                    {/each}
                </select>

                <MultiSelect rotulo="Turmas" opcoes={opcoesTurmas}
                    bind:selecionados={turmaids} textoVazio="Nenhuma turma cadastrada." />
                <MultiSelect rotulo="Especialidades" opcoes={opcoesEspecialidades}
                    bind:selecionados={especialidadeids} textoVazio="Nenhuma especialidade cadastrada." />
            {/if}

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}

    {#if !carregando && LISTA_EMBUTIDA[entidade]}
        <section class="gs-cadastrados-embutidos" aria-label={LISTA_EMBUTIDA[entidade]}>
            <h4 class="gs-passo-subtitulo">{LISTA_EMBUTIDA[entidade]}</h4>
            <ListaCursos {config} {entidade} {versao} aoEditar={aoEditar} aoErro={aoErro}
                aoSucesso={aoSalvo} aoDetalhar={aoDetalhar} />
        </section>
    {/if}
</div>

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

