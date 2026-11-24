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
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from './CadastroPlano.svelte';
    import { usoDaCategoria } from '../lib/legendasUso';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCategoriasLegenda from './ListaCategoriasLegenda.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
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
    // Padrão do plano de aprendizagem (CadastroPlano): "Usado por" são as
    // legendas da modalidade em edição, lidas de `legenda_listar`.
    let legendasCadastradas = $state<{ title: string; sigla: string; categoriaid: number }[]>([]);
    let legendasDaModalidade = $derived(
        registro
            ? legendasCadastradas
                .filter((l) => l.categoriaid === Number(registro.id))
                .map((l) => (l.sigla ? `${l.title} — ${l.sigla}` : l.title))
            : [],
    );
    let camposPreenchidos = $derived([sigla.trim() !== '', descricao.trim() !== ''].filter(Boolean).length);

    /** Lê as legendas para o quadro "Usado por" (falha não bloqueia o cadastro). */
    async function carregarLegendas(): Promise<void> {
        const r = await operationApi<{ registros?: { title: string; sigla: string; categoriaid: number }[] }>(
            config.apiUrl, config.sesskey, 'legenda_listar');
        if (r.ok) {
            legendasCadastradas = (r.registros ?? []).map((l) => ({
                title: l.title, sigla: l.sigla ?? '', categoriaid: Number(l.categoriaid ?? 0),
            }));
        }
    }

    /** Carrega o próximo código na criação; na edição o código vem do registro. */
    onMount(async () => {
        void carregarLegendas();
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
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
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

{#snippet icone()}<FolderOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-lgc-titulo"
            titulo={registro ? `Editar modalidade de legenda: ${codigo}` : 'Nova modalidade de legenda'}
            raiz="Modalidade de legenda" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                ...(registro?.tipo ? [{ texto: 'Modalidade do sistema', tom: 'info' as const }] : []),
                { texto: `Uso: ${usoDaCategoria(registro ?? { tipo: '', restrita: false })}`, tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={2}
            usadoPor={{
                titulo: 'Legendas da modalidade',
                itens: legendasDaModalidade,
                vazio: registro ? 'Nenhuma legenda nesta modalidade.' : 'A modalidade ainda não foi salva.',
            }}
            indicadores={[
                { rotulo: 'Legendas', texto: String(legendasDaModalidade.length) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 2`, percentual: Math.round((camposPreenchidos * 100) / 2) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-lgc-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_legenda_" />
                <label class="sys-label" for="gs-lgc-sigla">Sigla</label>
                <input id="gs-lgc-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-lgc-descricao">Descrição</label>
                <textarea id="gs-lgc-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-lgc-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}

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

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <AvisoEdicao {registro} />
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
    titulo="Salvar modalidade de legenda"
    mensagem={`Salvar "${codigo.trim() || 'Modalidade_de_legenda_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
