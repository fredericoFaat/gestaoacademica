<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaContextos from './ListaContextos.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import { registrarTitulo, usarCabecalhoFluxo } from './cabecalhoFluxo';
    import type { ContextoEmprego, EntidadeEstrutura, RegistroContexto } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { ArrowLeftOutline, ChevronDownOutline, MapPinAltOutline } from 'flowbite-svelte-icons';

    let {
        config,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        /** Contexto em edição; nulo cria um novo. */
        registro?: RegistroContexto | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de contextos cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroContexto) => void;
        aoDetalhar: (entidade: EntidadeEstrutura, registro: ContextoEmprego, gatilho: HTMLElement) => void;
    } = $props();

    // Sem a casca (carregando ou sem ocupação), o cabeçalho gs-md desta tela
    // ocupa o lugar do cabeçalho do fluxo na página (cabecalhoFluxo.ts).
    const cabecalhoFluxo = usarCabecalhoFluxo();
    $effect(() => {
        if (!(carregando || semBase)) return;
        return registrarTitulo(cabecalhoFluxo, 'gs-ctx-titulo');
    });

    // Recarrega a lista embutida depois de salvar ou excluir um contexto.
    let versaoListas = $state(0);

    const ROTULO = 'Contexto ocupacional';
    const TITULO = 'Novo contexto ocupacional';
    const TITULO_EDICAO = 'Editar contexto ocupacional';

    let nome = $state('');
    let codigo = $state('');
    // Sem campo Sigla na tela: o valor gravado é preservado na edição.
    let sigla = $state('');
    // Descrição opcional do contexto ocupacional.
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // O contexto é definido pelas ocupações; as competências são opcionais.
    let ocupacaoids = $state<number[]>([]);
    let competenciaids = $state<number[]>([]);
    let ocupacoes = $state<{ id: number; name: string; title: string }[]>([]);
    let competencias = $state<{ id: number; name: string; title: string }[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro !== null);
    let opcoesOcupacoes = $derived(ocupacoes.map((o) => ({ id: o.id, nome: `${o.title}` })));
    let opcoesCompetencias = $derived(competencias.map((c) => ({ id: c.id, nome: `${c.title}` })));
    // Sem ocupação cadastrada não há como criar o contexto.
    let semBase = $derived(ocupacoes.length === 0);
    // Padrão do formato de curso Moderno (CadastroModerno): descrição, ocupações
    // (obrigatórias) e competências contam no preenchimento.
    let camposPreenchidos = $derived(
        [descricao.trim() !== '', ocupacaoids.length > 0, competenciaids.length > 0].filter(Boolean).length,
    );

    /** Carrega ocupações e competências para os multiselects e prepara o código. */
    onMount(async () => {
        const [listaEstrutura, listaCompetencias] = await Promise.all([
            operationApi<{ ocupacoes: { id: number; name: string; title: string }[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar',
            ),
            operationApi<{ competencias: { id: number; name: string; title: string }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            ),
        ]);
        carregando = false;
        if (!listaEstrutura.ok) {
            erro = listaEstrutura.error;
            return;
        }
        if (!listaCompetencias.ok) {
            erro = listaCompetencias.error;
            return;
        }
        ocupacoes = listaEstrutura.ocupacoes;
        competencias = listaCompetencias.competencias;

        if (registro) {
            nome = registro.name;
            codigo = registro.title;
            sigla = registro.sigla;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            ocupacaoids = [...registro.ocupacaoids];
            competenciaids = [...registro.competenciaids];
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do contexto (Contexto_ocupacional_ + 4 números). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'estrutura_proximo_codigo', { entidade: 'contexto' },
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
        // Título vazio é aceito: o serviço gera o próximo Contexto_ocupacional_ (§6).
        if (ocupacaoids.length === 0) {
            erro = 'Selecione ao menos uma ocupação.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava o contexto ocupacional depois do aceite. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            entidade: 'contexto',
            name: nome.trim(),
            title: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao.trim(),
            arquivado,
            ocupacaoids,
            competenciaids,
        };
        if (registro) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        versaoListas++;
        if (!eraEdicao) {
            nome = '';
            sigla = '';
            descricao = '';
            arquivado = false;
            ocupacaoids = [];
            competenciaids = [];
            await atualizarCodigo();
        }
    }

    /** Limpa o formulário e volta ao código automático do contexto. */
    function limpar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        arquivado = false;
        ocupacaoids = [];
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a tela e volta ao cadastro novo. */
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

{#snippet icone()}<MapPinAltOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando || semBase}
        <!-- Sem a casca (carregando ou sem ocupação): o mesmo cabeçalho gs-md,
             para o fluxo sem cabeçalho próprio não ficar sem título nem Voltar. -->
        <section class="gs-md" aria-labelledby="gs-ctx-titulo">
            <header class="gs-md-cabecalho">
                <span class="gs-md-cabecalho-icone" aria-hidden="true">{@render icone()}</span>
                <div class="gs-md-cabecalho-texto">
                    <span class="gs-md-sobrelinha">Setores, ocupações e contextos ocupacionais · {ROTULO}</span>
                    <h3 id="gs-ctx-titulo">{TITULO}</h3>
                </div>
                {#if cabecalhoFluxo?.voltar}
                    <button type="button" class="gs-md-voltar" onclick={() => cabecalhoFluxo?.voltar?.()}>
                        <ArrowLeftOutline /> Voltar
                    </button>
                {/if}
            </header>
            <div class="gs-md-largo gs-md-nota-topo">
                {#if carregando}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
                {:else}
                    {#if erro}
                        <Alerta tom="erro" papel="alert">{erro}</Alerta>
                    {/if}
                    <p class="sys-vazio">
                        Nenhuma ocupação cadastrada. Cadastre uma ocupação na etapa
                        <strong>Ocupação</strong> para poder criar um contexto ocupacional.
                    </p>
                {/if}
            </div>
        </section>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno sobrelinha="Setores, ocupações e contextos ocupacionais" idTitulo="gs-ctx-titulo"
            titulo={editando ? `${TITULO_EDICAO}: ${codigo}` : TITULO}
            raiz={ROTULO} {icone}
            selos={[
                { texto: editando ? 'Em edição' : 'Novo cadastro', tom: editando ? 'aviso' : 'info' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            relacoes={[
                {
                    titulo: 'Ocupações',
                    itens: opcoesOcupacoes.filter((o) => ocupacaoids.includes(o.id)),
                    vazio: '',
                    aoRemover: (id: number) => (ocupacaoids = ocupacaoids.filter((x) => x !== id)),
                },
                {
                    titulo: 'Competências',
                    itens: opcoesCompetencias.filter((o) => competenciaids.includes(o.id)),
                    vazio: '',
                    aoRemover: (id: number) => (competenciaids = competenciaids.filter((x) => x !== id)),
                },
            ]}
            seletor={seletorRelacoes} tituloSeletor="Ocupações e competências do contexto"
            indicadores={[
                { rotulo: 'Ocupações', texto: String(ocupacaoids.length) },
                { rotulo: 'Competências', texto: String(competenciaids.length) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="ctx-titulo" bind:valor={codigo} prefixo="Contexto_ocupacional_" ajuda={false} />
                <label class="sys-label" for="ctx-descricao">Descrição</label>
                <textarea id="ctx-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="ctx-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}

    {#if !carregando && !semBase}
        <!-- Contextos cadastrados: a tabela da antiga seção Cadastrados, no fim do
             próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Contextos de emprego cadastrados</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaContextos {config} versao={versaoListas} {aoEditar} {aoErro}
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

{#snippet seletorRelacoes()}
    <MultiSelect rotulo="Ocupações" opcoes={opcoesOcupacoes}
        bind:selecionados={ocupacaoids} textoVazio="Nenhuma ocupação cadastrada." />
    <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
        bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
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
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()} "${nome || codigo.trim() || 'Contexto_ocupacional_ (próximo número)'}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
