<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DadosDetalhe, TarefaEnquete, TarefaFila, TipoFluxo, Usuario } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import FilaTarefas from './FilaTarefas.svelte';
    import ListaTiposInforme from './ListaTiposInforme.svelte';
    import { MODALIDADES } from '../lib/modalidades';
    import { ChevronDownOutline, CodeMergeOutline } from 'flowbite-svelte-icons';
    import FluxoTipo from './FluxoTipo.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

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
    // "Fora do fluxo" é só dos formulários (modalidade `informe`): a caixa
    // aparece e é gravada apenas com **somente** Formulário marcado — com outra
    // modalidade junto ela some e grava Não; o servidor reforça.
    // Padrão do formato de curso Moderno (CadastroModerno): contagens da fila e a
    // prévia do fluxo (o mesmo FluxoTipo dos formulários de envio) em Usado por.
    let analises = $derived(tarefas.filter((t) => t.tipo === 'analise').length);
    let responsaveis = $derived(tarefas.filter((t) => Number(t.userid) > 0).length);
    let camposPreenchidos = $derived([modalidades.length > 0, analises > 0, temArquivamento].filter(Boolean).length);
    let nomesModalidades = $derived(
        MODALIDADES.filter((m) => modalidades.includes(m.valor)).map((m) => m.rotulo),
    );

    let atendeFormulario = $derived(modalidades.length === 1 && modalidades[0] === 'informe');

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
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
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
            forafluxo: atendeFormulario && forafluxo,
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

{#snippet icone()}<CodeMergeOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="gs-it-titulo"
            titulo={registro ? `Editar modalidade de fluxo: ${codigo}` : 'Nova modalidade de fluxo'}
            raiz="Modalidade de fluxo" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                ...(nomesModalidades.length > 0
                    ? nomesModalidades.map((nome) => ({ texto: nome, tom: 'info' as const }))
                    : [{ texto: 'Sem modalidade marcada', tom: 'aviso' as const }]),
                ...(atendeFormulario && forafluxo ? [{ texto: 'Fora do fluxo', tom: 'aviso' as const }] : []),
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            preenchidos={camposPreenchidos} campos={3}
            seletor={filaDoFluxo} tituloSeletor="Fila de tarefas"
            indicadores={[
                { rotulo: 'Análises', texto: String(analises) },
                { rotulo: 'Arquivamento', texto: temArquivamento ? 'Definido' : 'Pendente' },
                { rotulo: 'Responsáveis', texto: `${responsaveis} / ${tarefas.length}`,
                    percentual: tarefas.length > 0 ? Math.round((responsaveis * 100) / tarefas.length) : null },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-it-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_fluxo_" ajuda={false} />
                <!-- O tipo é um só, mas só aparece nos fluxos marcados aqui (§11). -->
                <span class="sys-label">Modalidades atendidas</span>
                <div class="gs-modalidades" role="group" aria-label="Modalidades atendidas">
                    {#each MODALIDADES as modalidade (modalidade.valor)}
                        <label class="gs-modalidade">
                            <input type="checkbox" value={modalidade.valor} bind:group={modalidades} />
                            {modalidade.rotulo}
                        </label>
                    {/each}
                </div>
                <!-- Fora do fluxo (§11): a fila continua valendo; muda quem acompanha
                     o registro encaminhado com esta modalidade. -->
                {#if atendeFormulario}
                    <label class="gs-it-forafluxo" for="gs-it-forafluxo">
                        <input id="gs-it-forafluxo" class="sys-caixa-selecao" type="checkbox"
                            bind:checked={forafluxo} />
                        <span>Fora do fluxo</span>
                    </label>
                {/if}
                <CampoArquivado id="gs-it-arquivado" bind:arquivado={arquivado} />
            {/snippet}
        </CadastroModerno>
    {/if}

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

{#snippet filaDoFluxo()}
    <FilaTarefas {usuarios} bind:tarefas prefixo="gs-it" />
    {#if tarefas.length > 0}
        <FluxoTipo tarefas={tarefas as TarefaEnquete[]} rotulo="Prévia do fluxo"
            nomeUsuario={(id: number) => usuarios.find((u) => Number(u.id) === Number(id))?.nome ?? ''} />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de fluxo"
    mensagem={`Salvar a modalidade de fluxo "${codigo.trim() || 'Modalidade_de_fluxo_ (próximo número)'}" com ${tarefas.length} tarefa(s) no fluxo? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>



<style>
    .gs-it-forafluxo {
        display: flex;
        gap: 0.5rem;
        align-items: center;
        margin-top: 0.75rem;
        font-weight: 600;
    }
</style>
