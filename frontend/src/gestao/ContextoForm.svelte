<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaContextos from './ListaContextos.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import type { ContextoEmprego, EntidadeEstrutura, RegistroContexto } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, MapPinAltOutline } from 'flowbite-svelte-icons';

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

    // Recarrega a lista embutida depois de salvar ou excluir um contexto.
    let versaoListas = $state(0);

    const PREFIXO = 'Contexto_ocupacional_';
    const ROTULO = 'Contexto ocupacional';
    const TITULO = 'Novo contexto ocupacional';
    const TITULO_EDICAO = 'Editar contexto ocupacional';
    const AJUDA = 'Defina as ocupações e as competências que compõem o contexto ocupacional.';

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
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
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

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><MapPinAltOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-ctx-titulo">
                {editando ? TITULO_EDICAO : TITULO}
            </h3>
            <p class="sys-muted">
                {editando ? `Ajuste os dados de “${nome || codigo}”.` : AJUDA}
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
            Nenhuma ocupação cadastrada. Cadastre uma ocupação na etapa
            <strong>Ocupação</strong> para poder criar um contexto ocupacional.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-ctx-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados do contexto
                </legend>
                <p class="sys-muted">A descrição é opcional e ajuda a identificar o contexto.</p>
                <label class="sys-label" for="ctx-descricao">Descrição</label>
                <textarea id="ctx-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="ctx-arquivado" bind:arquivado />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Ocupações e competências
                </legend>
                <p class="sys-muted">A ocupação é obrigatória; as competências são opcionais.</p>
                <MultiSelect rotulo="Ocupações" opcoes={opcoesOcupacoes}
                    bind:selecionados={ocupacaoids} textoVazio="Nenhuma ocupação cadastrada." />
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
            </fieldset>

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

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()} "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="ctx-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${PREFIXO} + 4 números.`} />
    {/snippet}
</DialogoConfirmacao>
