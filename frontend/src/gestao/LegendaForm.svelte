<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Etapa Legenda do atalho "Modalidade de fluxo, check-list e legenda" (§11).
     *
     * Cada legenda pertence a uma **categoria**. As categorias de sistema
     * Motivos de ausência e Fatos observados são as que alimentam a lista de
     * presença e o diário de instrução: a marcação desses dois serviços é
     * derivada da categoria, não escolhida aqui. As demais categorias (inclusive
     * as antigas sem categoria) deixam a legenda disponível para o informe; o
     * serviço não é escolhido na tela.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CategoriaLegenda, RegistroLegenda } from '../lib/types';
    import BotaoExportar from '../lib/BotaoExportar.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import { SEM_DATA } from '../lib/datas';
    import CadastroPlano from './CadastroPlano.svelte';
    import { usoDaCategoria } from '../lib/legendasUso';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaLegendas from './ListaLegendas.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { ChevronDownOutline, TagOutline } from 'flowbite-svelte-icons';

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
        /** Legenda em edição carregada pela lista; nulo cria uma nova. */
        registro?: RegistroLegenda | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroLegenda) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);
    // Serviço escolhido no filtro da lista: recorta a tabela e a exportação do CSV.
    let filtroServico = $state('');

    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let categoriaid = $state(0);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Categorias cadastradas: a legenda escolhe uma; as duas de sistema definem
    // o serviço que a usa automaticamente.
    let categorias = $state<CategoriaLegenda[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let categoriaSelecionada = $derived(categorias.find((categoria) => categoria.id === categoriaid) ?? null);
    // Padrão do plano de aprendizagem (CadastroPlano): o uso vem da modalidade e
    // a direita lista as outras legendas da mesma modalidade.
    let legendasCadastradas = $state<{ id: number; title: string; sigla: string; categoriaid: number }[]>([]);
    let irmas = $derived(
        legendasCadastradas
            .filter((l) => categoriaid > 0 && l.categoriaid === categoriaid && l.id !== Number(registro?.id ?? 0))
            .map((l) => (l.sigla ? `${l.title} — ${l.sigla}` : l.title)),
    );
    let camposPreenchidos = $derived(
        [categoriaid > 0, sigla.trim() !== '', descricao.trim() !== ''].filter(Boolean).length,
    );

    /** Carrega as categorias e o próximo código Legenda_ (na edição, o código vem do registro). */
    onMount(async () => {
        const listaR = await operationApi<{
            categorias: CategoriaLegenda[];
            registros?: { id: number; title: string; sigla: string; categoriaid: number }[];
        }>(config.apiUrl, config.sesskey, 'legenda_listar');
        if (listaR.ok) {
            categorias = listaR.categorias ?? [];
            legendasCadastradas = (listaR.registros ?? []).map((l) => ({
                id: Number(l.id), title: l.title, sigla: l.sigla ?? '', categoriaid: Number(l.categoriaid ?? 0),
            }));
        }
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            categoriaid = Number(registro.categoriaid ?? 0);
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo');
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
        if (!categoriaid) {
            erro = 'Escolha a modalidade da legenda.';
            return;
        }
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a legenda; a API revalida código, sigla, categoria e usos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'legenda_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            sigla: sigla.trim(),
            categoriaid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Legenda salva.');
        versaoListas++;
        void recarregarLegendas();
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código para não tentar gravar o mesmo de novo.
        sigla = '';
        descricao = '';
        arquivado = false;
        categoriaid = 0;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'legenda_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Relê as legendas para o quadro "Outras legendas da modalidade". */
    async function recarregarLegendas(): Promise<void> {
        const r = await operationApi<{ registros?: { id: number; title: string; sigla: string; categoriaid: number }[] }>(
            config.apiUrl, config.sesskey, 'legenda_listar');
        if (r.ok) {
            legendasCadastradas = (r.registros ?? []).map((l) => ({
                id: Number(l.id), title: l.title, sigla: l.sigla ?? '', categoriaid: Number(l.categoriaid ?? 0),
            }));
        }
    }

    /** Limpa o preenchimento mantendo o código já sugerido. */
    function limpar(): void {
        sigla = '';
        descricao = '';
        arquivado = false;
        categoriaid = 0;
        erro = '';
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

{#snippet icone()}<TagOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-lg-titulo"
            titulo={registro ? `Editar legenda: ${codigo}` : 'Nova legenda'}
            raiz="Legenda" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                ...(categoriaSelecionada
                    ? [{ texto: usoDaCategoria(categoriaSelecionada), tom: 'info' as const }]
                    : [{ texto: 'Sem modalidade', tom: 'aviso' as const }]),
                { texto: sigla.trim() ? `Sigla ${sigla.trim()}` : 'Sem sigla', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            usadoPor={{
                titulo: categoriaSelecionada
                    ? `Outras legendas de ${categoriaSelecionada.title}`
                    : 'Outras legendas da modalidade',
                itens: irmas,
                vazio: categoriaSelecionada
                    ? 'Nenhuma outra legenda nesta modalidade.'
                    : 'Escolha a modalidade de legenda para ver as legendas dela.',
            }}
            indicadores={[
                { rotulo: 'Uso', texto: usoDaCategoria(categoriaSelecionada) || SEM_DATA },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-lg-titulo-campo" bind:valor={codigo} prefixo="Legenda_" />
                <label class="sys-label" for="gs-lg-categoria">Modalidade de legenda</label>
                <select id="gs-lg-categoria" class="sys-selecao" required bind:value={categoriaid}>
                    <option value={0}>Selecione a modalidade de legenda…</option>
                    {#each categorias as categoria (categoria.id)}
                        <option value={categoria.id}>{categoria.title}</option>
                    {/each}
                </select>
                {#if categorias.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de legenda cadastrada. Crie a modalidade em
                        <strong>Modalidade de legenda</strong> antes de salvar a legenda.
                    </p>
                {/if}
                <label class="sys-label" for="gs-lg-sigla">Sigla</label>
                <input id="gs-lg-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-lg-descricao">Descrição</label>
                <textarea id="gs-lg-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-lg-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}

    {#if !carregando}
        <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no
             fim do próprio formulário, com exportação, edição e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Legendas cadastradas</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <BotaoExportar {config} entidade="legenda" payload={{ servico: filtroServico }}
                    {aoErro} />
                <ListaLegendas {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} bind:filtroServico />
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
    titulo="Salvar legenda"
    mensagem={`Salvar "${codigo.trim() || 'Legenda_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

