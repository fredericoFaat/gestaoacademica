<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, TarefaEnquete, TarefaFila, TipoFluxo, Usuario } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FilaTarefas from './FilaTarefas.svelte';
    import ListaTiposInforme from './ListaTiposInforme.svelte';
    import { MODALIDADES } from './modalidades';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Tipo em edição carregado pela lista; nulo cria um novo. */
        registro?: TipoFluxo | null;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de tipos cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (id: number) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um tipo.
    let versaoListas = $state(0);

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Modalidades marcadas: o tipo só aparece nos fluxos escolhidos aqui.
    let modalidades = $state<string[]>([]);
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<TarefaFila[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));

    /** Carrega usuários e, na criação, o próximo código TIFM. */
    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'tipo' }),
        ]);
        carregando = false;
        if (u.ok) {
            usuarios = u.usuarios;
        } else {
            erro = u.error;
        }
        if (registro) {
            nome = registro.name;
            codigo = registro.code;
            descricao = registro.description ?? '';
            modalidades = [...(registro.modalidades ?? [])];
            tarefas = (registro.tarefas ?? []).map((tarefa: TarefaEnquete) => ({
                tipo: tarefa.tipo,
                userid: Number(tarefa.userid),
            }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Valida a fila antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome e o código do tipo de fluxo.';
            return;
        }
        if (!modalidades.length) {
            erro = 'Marque ao menos uma modalidade: o tipo só aparece nos fluxos marcados.';
            return;
        }
        if (!tarefas.some((tarefa) => tarefa.tipo === 'analise')) {
            erro = 'Adicione ao menos uma tarefa de análise.';
            return;
        }
        if (!temArquivamento) {
            erro = 'Adicione a tarefa de arquivamento: ela é obrigatória.';
            return;
        }
        if (tarefas.some((tarefa) => tarefa.userid <= 0)) {
            erro = 'Vincule um responsável a cada tarefa.';
            return;
        }
        confirmar = true;
    }

    /** Grava o tipo e a fila; a API reforça as mesmas regras. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'fluxo_tipo_salvar', {
            id: registro?.id,
            name: nome.trim(),
            code: codigo.trim(),
            description: descricao,
            modalidades,
            tarefas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Tipo de fluxo salvo.');
        versaoListas++;
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo TIFM para não tentar gravar o mesmo código de novo.
        if (!registro) {
            nome = '';
            descricao = '';
            modalidades = [];
            tarefas = [];
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'informe_proximo_codigo', { campo: 'tipo' });
            codigo = c.ok ? c.codigo : '';
        }
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Tipo de fluxo' : 'Novo: Tipo de fluxo'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-it-nome">Nome</label>
            <input id="gs-it-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-it-codigo">Código</label>
            <input id="gs-it-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como TIFM + 4 números.</p>

            <label class="sys-label" for="gs-it-descricao">Descrição</label>
            <textarea id="gs-it-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <!-- O tipo é um só, mas só aparece nos fluxos marcados aqui (§11). -->
            <fieldset class="gs-modalidades">
                <legend>Modalidades</legend>
                {#each MODALIDADES as modalidade (modalidade.valor)}
                    <label class="gs-modalidade">
                        <input type="checkbox" value={modalidade.valor} bind:group={modalidades} />
                        {modalidade.rotulo}
                    </label>
                {/each}
                <p class="sys-muted">
                    O tipo só é oferecido nos fluxos marcados. Sem nenhum marcado ele não aparece em
                    dropdown nenhum.
                </p>
            </fieldset>

            <FilaTarefas {usuarios} bind:tarefas prefixo="gs-it" />

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Tipos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição, detalhe e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Tipos de fluxo cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Tipos de fluxo cadastrados</h4>
            <ListaTiposInforme {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar tipo de fluxo"
    mensagem={`Salvar o tipo "${nome.trim()}" com ${tarefas.length} tarefa(s) no fluxo? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>


