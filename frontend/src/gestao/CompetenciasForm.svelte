<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCompetencias from './ListaCompetencias.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { BadgeCheckOutline, BrainOutline, ChevronDownOutline, UserGraduateOutline } from 'flowbite-svelte-icons';
    import type {
        Competencia,
        CompetenciaModalidade,
        EntidadeCompetencia,
        Opcao,
        RegistroCompetencia,
    } from '../lib/types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        entidade: EntidadeCompetencia;
        /** Tipo, competência ou perfil em edição; nulo cria um novo. */
        registro?: RegistroCompetencia | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroCompetencia) => void;
        aoDetalhar: (registro: RegistroCompetencia, gatilho: HTMLElement) => void;
    } = $props();

    // Títulos da lista embutida, um por etapa.
    const TITULO_LISTA: Record<EntidadeCompetencia, string> = {
        competencia: 'Competências cadastradas',
        perfil: 'Perfis por competências cadastrados',
        funcao_cognitiva: 'Funções cognitivas cadastradas',
    };

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    const PREFIXO: Record<EntidadeCompetencia, string> = {
        competencia: 'Competência_',
        perfil: 'Perfil_de_egresso_',
        funcao_cognitiva: 'Função_cognitiva__',
    };
    const ROTULO: Record<EntidadeCompetencia, string> = {
        competencia: 'Competência',
        perfil: 'Perfil por competências',
        funcao_cognitiva: 'Função cognitiva',
    };
    // O Novo segue o desenho do Acesso de informe (§12): hero, blocos numerados
    // e ações no fim.
    const TITULO: Record<EntidadeCompetencia, string> = {
        competencia: 'Nova competência',
        perfil: 'Novo perfil por competências',
        funcao_cognitiva: 'Nova função cognitiva',
    };
    const TITULO_EDICAO: Record<EntidadeCompetencia, string> = {
        competencia: 'Editar competência',
        perfil: 'Editar perfil por competências',
        funcao_cognitiva: 'Editar função cognitiva',
    };

    let codigo = $state('');
    // Sigla opcional (até 8 caracteres): no perfil e na função cognitiva. A
    // competência não pede sigla; competência e perfil pedem descrição.
    let sigla = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let competenciaids = $state<number[]>([]);
    let competencias = $state<Competencia[]>([]);
    // Modalidades de competência: multiselect do cadastro de competência.
    let modalidadeids = $state<number[]>([]);
    let modalidades = $state<CompetenciaModalidade[]>([]);
    // Metodologias didáticas indicadas para desenvolver a função cognitiva (orientação
    // pedagógica do Perfil cognitivo).
    let metodologiaids = $state<number[]>([]);
    let metodologias = $state<{ id: number; title: string }[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehCompetencia = $derived(entidade === 'competencia');
    let ehPerfil = $derived(entidade === 'perfil');
    let ehFuncaoCognitiva = $derived(entidade === 'funcao_cognitiva');
    // Competência, perfil e função cognitiva têm descrição opcional.
    let temDescricao = $derived(true);
    // Nenhuma das etapas pede Nome: o código é o rótulo.
    let rotuloRegistro = $derived(codigo);
    // O perfil escolhe competências no multiselect (id + nome já cadastrado).
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: competencia.title })),
    );
    // O cadastro de competência escolhe as modalidades cadastradas no atalho próprio.
    let opcoesModalidades = $derived<Opcao[]>(
        modalidades.map((modalidade) => ({ id: modalidade.id, nome: modalidade.title })),
    );
    let opcoesMetodologias = $derived<Opcao[]>(
        metodologias.map((metodologia) => ({ id: Number(metodologia.id), nome: metodologia.title })),
    );
    // Sem a base da etapa não há como cadastrar: o perfil exige competência.
    let semBase = $derived(ehPerfil && competencias.length === 0);

    // Perfis com as competências deles: o "Usado por" da competência em edição.
    let perfisCadastrados = $state<{ title: string; competenciaids: number[] }[]>([]);
    // Padrão do formato de curso Moderno (CadastroModerno): relação escolhida à
    // esquerda, seletor e "Usado por" à direita.
    let idEditado = $derived(editando && registro ? Number(registro.id) : 0);
    let relacaoIds = $derived(ehPerfil ? competenciaids : ehCompetencia ? modalidadeids : metodologiaids);
    let relacaoOpcoes = $derived(ehPerfil ? opcoesCompetencias : ehCompetencia ? opcoesModalidades : opcoesMetodologias);
    let relacaoEscolhida = $derived(relacaoOpcoes.filter((opcao) => relacaoIds.includes(opcao.id)));
    let usadoPorCompetencia = $derived(
        idEditado > 0
            ? perfisCadastrados.filter((p) => p.competenciaids.includes(idEditado)).map((p) => p.title)
            : [],
    );
    // Campos opcionais que a etapa pede: descrição, sigla (perfil e função) e a relação.
    let camposTotal = $derived(ehCompetencia ? 2 : 3);
    let camposPreenchidos = $derived(
        [descricao.trim() !== '',
            ...(ehCompetencia ? [] : [sigla.trim() !== '']),
            relacaoIds.length > 0].filter(Boolean).length,
    );

    function removerRelacao(id: number): void {
        if (ehPerfil) competenciaids = competenciaids.filter((item) => item !== id);
        else if (ehCompetencia) modalidadeids = modalidadeids.filter((item) => item !== id);
        else metodologiaids = metodologiaids.filter((item) => item !== id);
    }

    /** Carrega as competências do perfil e prepara o código do registro. */
    onMount(async () => {
        const [lista, listaModalidades, listaMetodologias] = await Promise.all([
            operationApi<{ competencias: Competencia[]; perfis?: { title: string; competenciaids: number[] }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar'),
            operationApi<{ registros: CompetenciaModalidade[] }>(config.apiUrl, config.sesskey,
                'competencia_modalidade_listar'),
            // Só a função cognitiva indica metodologias; a leitura é leve e não bloqueia as demais.
            entidade === 'funcao_cognitiva'
                ? operationApi<{ registros: { id: number; title: string }[] }>(config.apiUrl, config.sesskey,
                    'metodologia_listar')
                : Promise.resolve({ ok: true as const, registros: [] }),
        ]);
        carregando = false;
        if (!lista.ok) {
            erro = lista.error;
            return;
        }
        competencias = lista.competencias;
        perfisCadastrados = (lista.perfis ?? []).map((perfil) => ({
            title: perfil.title,
            competenciaids: (perfil.competenciaids ?? []).map(Number),
        }));
        if (listaModalidades.ok) {
            modalidades = listaModalidades.registros;
        }
        if (listaMetodologias.ok) {
            metodologias = listaMetodologias.registros;
        }

        if (registro && registro.entidade === entidade) {
            codigo = registro.title;
            sigla = registro.sigla;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            if (registro.entidade === 'perfil') {
                competenciaids = [...registro.competenciaids];
            }
            if (registro.entidade === 'competencia') {
                modalidadeids = [...(registro.modalidadeids ?? [])];
            }
            if (registro.entidade === 'funcao_cognitiva') {
                metodologiaids = (registro.metodologiaids ?? []).map(Number);
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /**
     * Código automático da etapa ativa (Competência_/Perfil_de_egresso_/
     * Função_cognitiva__ + 4 números).
     *
     * As três etapas seguem o mesmo padrão: o próximo código chega preenchido no
     * modal de confirmação e é editável (§6); a competência deixou de ser a
     * exceção com título digitado do zero.
     */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = ehPerfil
            ? await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'perfil_proximo_codigo')
            : await operationApi<{ codigo: string }>(
                config.apiUrl, config.sesskey, 'competencia_proximo_codigo', { campo: entidade },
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
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (ehPerfil && competenciaids.length === 0) {
            erro = 'Selecione ao menos uma competência para o perfil.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; perfil tem ação própria na API. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            // A tela não pede Nome: o servidor grava o código como rótulo (e
            // preserva o nome já gravado na edição).
            name: '',
            title: codigo.trim(),
        };
        // Sigla opcional do perfil e da função cognitiva; a competência não pede.
        dados.sigla = sigla.trim();
        if (temDescricao) {
            dados.description = descricao.trim();
            dados.arquivado = arquivado;
        }
        if (ehPerfil) {
            dados.competenciaids = competenciaids;
        }
        if (ehCompetencia) {
            // Modalidades de competência: opcionais, como no cadastro.
            dados.modalidadeids = modalidadeids;
        }
        if (ehFuncaoCognitiva) {
            // Metodologias indicadas (orientação pedagógica): opcionais.
            dados.metodologiaids = metodologiaids;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const acao = ehPerfil ? 'perfil_salvar' : 'competencia_salvar';
        const r = await operationApi(config.apiUrl, config.sesskey, acao, { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        versaoListas++;
        if (!eraEdicao) {
            sigla = '';
            descricao = '';
            arquivado = false;
            competenciaids = [];
            metodologiaids = [];
            modalidadeids = [];
            await atualizarCodigo();
        }
    }

    /** Limpa o formulário e volta ao código automático da etapa. */
    function limpar(): void {
        codigo = '';
        sigla = '';
        descricao = '';
        arquivado = false;
        competenciaids = [];
        metodologiaids = [];
        modalidadeids = [];
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

{#snippet iconeEtapa()}
    {#if ehCompetencia}<BadgeCheckOutline />{:else if ehPerfil}<UserGraduateOutline />{:else}<BrainOutline />{/if}
{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        <p class="sys-vazio">
            Nenhuma competência cadastrada. Cadastre uma competência na etapa
            <strong>Competência</strong> para poder criar um perfil.
        </p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="gs-ped-titulo"
            titulo={editando ? `${TITULO_EDICAO[entidade]}: ${codigo}` : TITULO[entidade]}
            raiz={ROTULO[entidade]} icone={iconeEtapa}
            selos={[
                { texto: editando ? 'Em edição' : 'Novo cadastro', tom: editando ? 'aviso' : 'info' },
                ...(ehCompetencia ? [] : [{ texto: sigla.trim() ? `Sigla ${sigla.trim()}` : 'Sem sigla', tom: 'neutro' as const }]),
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={camposTotal}
            relacao={{
                titulo: ehPerfil ? 'Competências' : ehCompetencia ? 'Modalidades de competência' : 'Metodologias indicadas',
                itens: relacaoEscolhida,
                vazio: '',
                aoRemover: removerRelacao,
            }}
            seletor={seletorRelacao}
            tituloSeletor={ehPerfil ? 'Competências do perfil' : ehCompetencia ? 'Modalidades da competência'
                : 'Metodologias indicadas para desenvolver a função'}
            usadoPor={ehCompetencia ? {
                titulo: 'Perfis que usam a competência',
                itens: usadoPorCompetencia,
                vazio: editando ? 'Nenhum perfil usa esta competência.' : '',
            } : null}
            indicadores={[
                {
                    rotulo: ehPerfil ? 'Competências' : ehCompetencia ? 'Modalidades' : 'Metodologias',
                    texto: String(relacaoIds.length),
                },
                ...(ehCompetencia ? [{ rotulo: 'Perfis', texto: String(usadoPorCompetencia.length) }] : []),
                { rotulo: 'Campos', texto: `${camposPreenchidos} / ${camposTotal}`,
                    percentual: Math.round((camposPreenchidos * 100) / camposTotal) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Competência, perfil e função cognitiva têm o Título no próprio
                     formulário (exceção ao §6), não no modal de confirmação. -->
                <CampoTitulo id="ped-titulo" bind:valor={codigo} prefixo={PREFIXO[entidade]} ajuda={false} />
                {#if !ehCompetencia}
                    <label class="sys-label" for="ped-sigla">Sigla</label>
                    <input id="ped-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                        bind:value={sigla} placeholder="Até 8 caracteres" />
                {/if}
                <label class="sys-label" for="ped-descricao">Descrição</label>
                <textarea id="ped-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="ped-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}

    {#if !carregando && !semBase}
        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
             do próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">{TITULO_LISTA[entidade]}</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaCompetencias {config} {entidade} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} {aoDetalhar} />
            </div>
        </details>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet seletorRelacao()}
    {#if ehPerfil}
        <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
            bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
    {:else if ehFuncaoCognitiva}
        <!-- Metodologias didáticas indicadas: a orientação pedagógica do Perfil
             cognitivo sugere estas quando a função é prioridade. -->
        <MultiSelect rotulo="Metodologias didáticas" opcoes={opcoesMetodologias}
            bind:selecionados={metodologiaids}
            textoVazio="Nenhuma metodologia didática cadastrada." />
    {:else}
        <!-- Modalidades de competência cadastradas no atalho próprio (§16). -->
        <MultiSelect rotulo="Modalidades de competência" opcoes={opcoesModalidades}
            bind:selecionados={modalidadeids}
            textoVazio="Nenhuma modalidade de competência cadastrada." />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if editando}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${rotuloRegistro.trim() || `${PREFIXO[entidade]} (próximo número)`}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

