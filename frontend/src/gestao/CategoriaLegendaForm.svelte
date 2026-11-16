<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Etapa Modalidade de legenda (Modalidade_de_legenda_) do atalho
     * "Modalidade de fluxo, check-list e legenda" (§11).
     *
     * A categoria agrupa as legendas. As duas categorias de sistema — Motivos de
     * ausência e Fatos observados — alimentam a lista de presença e o diário de
     * instrução e não podem ser excluídas enquanto tiverem legendas.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CategoriaLegenda } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCategoriasLegenda from './ListaCategoriasLegenda.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, FolderOutline } from 'flowbite-svelte-icons';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Categoria em edição carregada pela lista; nulo cria uma nova. */
        registro?: CategoriaLegenda | null;
        aoCancelar?: () => void;
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: CategoriaLegenda) => void;
    } = $props();

    let versaoListas = $state(0);
    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let arquivado = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Carrega o próximo código na criação; na edição o código vem do registro. */
    onMount(async () => {
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_categoria_proximo_codigo');
        carregando = false;
        codigo = c.ok ? c.codigo : '';
        if (!c.ok) {
            erro = c.error;
        }
    });

    /** Valida os campos e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'O título da categoria ainda não foi gerado. Atualize a página e tente de novo.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a categoria; a API revalida código, sigla e unicidade. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_categoria_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            sigla: sigla.trim(),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de legenda salva.');
        versaoListas++;
        if (registro) {
            return;
        }
        sigla = '';
        descricao = '';
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_categoria_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Limpa o preenchimento mantendo o código já sugerido. */
    function limpar(): void {
        sigla = '';
        descricao = '';
        arquivado = false;
        erro = '';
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
        <span class="gs-acesso-icone" aria-hidden="true"><FolderOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-lgc-titulo">{registro ? 'Editar modalidade de legenda' : 'Nova modalidade de legenda'}</h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-lgc-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Dados da categoria
                </legend>
                <label class="sys-label" for="gs-lgc-descricao">Descrição</label>
                <textarea id="gs-lgc-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>

                <CampoArquivado id="gs-lgc-arquivado" bind:arquivado />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Sigla
                </legend>
                <label class="sys-label" for="gs-lgc-sigla">Sigla</label>
                <input id="gs-lgc-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} />
            </fieldset>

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
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Modalidades de legenda cadastradas</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaCategoriasLegenda {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} />
            </div>
        </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de legenda"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-lgc-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>
