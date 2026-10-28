<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaContextos from './ListaContextos.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type { ContextoEmprego, EntidadeEstrutura, RegistroContexto } from './types';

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

    const PREFIXO = 'CXEP';
    const ROTULO = 'Contexto ocupacional';

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do contexto, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    // O contexto é definido pelas ocupações; as competências são opcionais.
    let ocupacaoids = $state<number[]>([]);
    let competenciaids = $state<number[]>([]);
    let ocupacoes = $state<{ id: number; name: string; code: string }[]>([]);
    let competencias = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro !== null);
    let opcoesOcupacoes = $derived(ocupacoes.map((o) => ({ id: o.id, nome: `${o.name} · ${o.code}` })));
    let opcoesCompetencias = $derived(competencias.map((c) => ({ id: c.id, nome: `${c.name} · ${c.code}` })));
    // Sem ocupação cadastrada não há como criar o contexto.
    let semBase = $derived(ocupacoes.length === 0);

    /** Carrega ocupações e competências para os multiselects e prepara o código. */
    onMount(async () => {
        const [listaEstrutura, listaCompetencias] = await Promise.all([
            operationApi<{ ocupacoes: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar',
            ),
            operationApi<{ competencias: { id: number; name: string; code: string }[] }>(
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
            codigo = registro.code;
            sigla = registro.sigla;
            descricao = registro.description;
            ocupacaoids = [...registro.ocupacaoids];
            competenciaids = [...registro.competenciaids];
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do contexto (CXEP + 4 números), somente leitura. */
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
        if (!nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código.';
            return;
        }
        if (ocupacaoids.length === 0) {
            erro = 'Selecione ao menos uma ocupação.';
            return;
        }
        if (sigla.trim().length > 8) {
            erro = 'A sigla deve ter no máximo 8 caracteres.';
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
            code: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao,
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
            ocupacaoids = [];
            competenciaids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a tela e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        ocupacaoids = [];
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {editando ? `Editar: ${ROTULO}` : `Novo: ${ROTULO}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Nenhuma ocupação cadastrada. Cadastre uma ocupação na etapa
            <strong>Ocupação</strong> para poder criar um contexto ocupacional.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <MultiSelect rotulo="Ocupações" opcoes={opcoesOcupacoes}
                bind:selecionados={ocupacaoids} textoVazio="Nenhuma ocupação cadastrada." />

            <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />

            <label class="sys-label" for="ctx-nome">Nome</label>
            <input id="ctx-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

            <label class="sys-label" for="ctx-codigo">Código</label>
            <input id="ctx-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} placeholder={`${PREFIXO}0001`} />
            <p class="sys-muted">Gerado automaticamente como {PREFIXO} + 4 números.</p>

            <label class="sys-label" for="ctx-sigla">Sigla</label>
            <input id="ctx-sigla" class="sys-input" type="text" maxlength="8"
                bind:value={sigla} placeholder="Até 8 caracteres" />

            <label class="sys-label" for="ctx-descricao">Descrição</label>
            <textarea id="ctx-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Contextos cadastrados: a tabela da antiga seção Cadastrados, no fim do
             próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Contextos de emprego cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Contextos de emprego cadastrados</h4>
            <ListaContextos {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
