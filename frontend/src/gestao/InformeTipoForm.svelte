<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, TarefaEnquete, TarefaFila, TipoFluxo, Usuario } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FilaTarefas from './FilaTarefas.svelte';
    import ListaTiposInforme from './ListaTiposInforme.svelte';
    import { MODALIDADES } from '../lib/modalidades';
    import { ChevronDownOutline, CodeMergeOutline } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';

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

    let codigo = $state('');
    // Modalidades marcadas: o tipo só aparece nos fluxos escolhidos aqui.
    let modalidades = $state<string[]>([]);
    let usuarios = $state<Usuario[]>([]);
    let tarefas = $state<TarefaFila[]>([]);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // "Fora do fluxo" (§11): informe, aviso, enquete, lista de presença e diário
    // encaminhados com esta modalidade pedem o usuário que acompanha o fluxo.
    let forafluxo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let temArquivamento = $derived(tarefas.some((tarefa) => tarefa.tipo === 'arquivamento'));

    /** Carrega usuários e, na criação, o próximo código da modalidade de fluxo. */
    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar'),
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
            codigo = registro.title;
            modalidades = [...(registro.modalidades ?? [])];
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            // O booleano gravado chega como "0"/"1": "0" é verdadeiro em JS.
            forafluxo = Number(registro.forafluxo ?? 0) === 1 || registro.forafluxo === true;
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
        if (!codigo.trim()) {
            erro = 'O título da modalidade de fluxo ainda não foi gerada. Atualize a página e tente de novo.';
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
            title: codigo.trim(),
            // O formulário não pede descrição: ao editar, a já gravada é mantida.
            
            arquivado,
            modalidades,
            forafluxo,
            tarefas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de fluxo salva.');
        versaoListas++;
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código para não tentar gravar o mesmo de novo.
        if (!registro) {
            modalidades = [];
            arquivado = false;
            forafluxo = false;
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

    /** Limpa modalidades e fila, mantendo o código já sugerido. */
    function limpar(): void {
        modalidades = [];
        arquivado = false;
        forafluxo = false;
        tarefas = [];
        erro = '';
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><CodeMergeOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-it-titulo">{registro ? 'Editar modalidade de fluxo' : 'Nova modalidade de fluxo'}</h3>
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
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-it-titulo" onsubmit={pedirConfirmacao}>
            <!-- O tipo é um só, mas só aparece nos fluxos marcados aqui (§11). -->
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidades atendidas
                </legend>
                <div class="gs-modalidades">
                    {#each MODALIDADES as modalidade (modalidade.valor)}
                        <label class="gs-modalidade">
                            <input type="checkbox" value={modalidade.valor} bind:group={modalidades} />
                            {modalidade.rotulo}
                        </label>
                    {/each}
                </div>
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Fila de tarefas
                </legend>
                <FilaTarefas {usuarios} bind:tarefas prefixo="gs-it" />
                <!-- Fora do fluxo (§11): a fila continua valendo; muda quem acompanha
                     o registro encaminhado com esta modalidade. -->
                <label class="gs-it-forafluxo" for="gs-it-forafluxo">
                    <input id="gs-it-forafluxo" class="sys-caixa-selecao" type="checkbox"
                        bind:checked={forafluxo} aria-describedby="gs-it-forafluxo-ajuda" />
                    <span>Fora do fluxo</span>
                </label>
                <p id="gs-it-forafluxo-ajuda" class="sys-muted">
                    Ao escolher esta modalidade no formulário, no aviso, na enquete, na lista de presença
                    ou no diário de instrução, quem encaminha escolhe o usuário que acompanhará o
                    fluxo; ele recebe o registro na caixa de saída no lugar de quem encaminhou.
                </p>
            </fieldset>

            <CampoArquivado id="gs-it-arquivado" bind:arquivado={arquivado} />

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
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

    {#if !carregando}
        <!-- Tipos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, em card com accordion, com exportação, edição, detalhe e
             exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Modalidades de fluxo cadastradas</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaTiposInforme {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} {aoDetalhar} />
            </div>
        </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de fluxo"
    mensagem={`Salvar a modalidade de fluxo com ${tarefas.length} tarefa(s) no fluxo? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    <!-- O código é gerado no servidor e só de leitura: a confirmação mostra o
         valor que será gravado, sem repeti-lo na mensagem. -->
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-it-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>



<style>
    .gs-it-forafluxo {
        display: flex;
        gap: 0.5rem;
        align-items: center;
        margin-top: 0.75rem;
        font-weight: 600;
    }
</style>
