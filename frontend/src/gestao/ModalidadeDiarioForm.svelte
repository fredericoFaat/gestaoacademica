<script lang="ts">
    /**
     * Modalidade de diário — de rotina ou de instrução (§11): cadastro de etapa única
     * com a **modalidade de fluxo** (da modalidade do diário), a **modalidade de
     * check-list** (opcional) e os **perfis que veem a modalidade** na escolha do
     * diário — o mesmo desenho da modalidade de aviso, sem o template. O diário
     * escolhe a modalidade e herda dela o fluxo e a check-list. O **Título**
     * (`Modalidade_de_diário_de_rotina_`/`Modalidade_de_diário_de_instrução_` + 4
     * números) é editável no modal de confirmação (§6). `diario` escolhe qual dos
     * dois cadastros a tela grava; o resto é o mesmo.
     */
    import { onMount } from 'svelte';
    import { MODALIDADES_DIARIO, type TipoDiario } from './modalidadesDiario';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeDiario } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import PerfisModalidade from './PerfisModalidade.svelte';

    type TipoFluxo = { id: number; title: string; tarefas?: ModalidadeDiario['tarefas'] };

    let {
        config,
        diario = 'rotina',
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        /** Qual cadastro: modalidade de diário de rotina ou de instrução. */
        diario?: TipoDiario;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: ModalidadeDiario | null;
        aoCancelar?: () => void;
    } = $props();

    let codigo = $state('');
    let descricao = $state('');
    let tipoid = $state(0);
    let informemodalidadeid = $state(0);
    let perfis = $state<string[]>([]);
    let arquivado = $state(false);
    let tipos = $state<TipoFluxo[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let def = $derived(MODALIDADES_DIARIO[diario]);
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    // Prefixo do Título: "diário de rotina" → Modalidade_de_diário_de_rotina_.
    let prefixo = $derived(`Modalidade_de_${def.nome.replace(/ /g, '_')}_`);
    // Padrão do formato de curso Moderno (CadastroModerno): números da barra e dos indicadores.
    let camposPreenchidos = $derived(
        [Number(tipoid) > 0, descricao.trim() !== '', Number(informemodalidadeid) > 0].filter(Boolean).length,
    );

    onMount(async () => {
        // As modalidades de fluxo do diário vêm do mesmo catálogo do formulário do
        // diário (`rotina_dados` / `diario_cursos`).
        const [d, c] = await Promise.all([
            operationApi<{ tipos: TipoFluxo[] }>(config.apiUrl, config.sesskey, def.dados),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, `${def.acao}_proximo_codigo`),
        ]);
        carregando = false;
        if (d.ok) {
            tipos = d.tipos ?? [];
        } else {
            erro = d.error;
        }
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            tipoid = Number(registro.tipoid);
            informemodalidadeid = Number(registro.informemodalidadeid ?? 0);
            perfis = [...(registro.perfis ?? [])];
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
        } else if (c && c.ok) {
            codigo = c.codigo;
        }
    });

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (Number(tipoid) <= 0) {
            erro = 'Selecione a modalidade de fluxo.';
            return;
        }
        if (perfis.length === 0) {
            erro = 'Marque ao menos um perfil em “Perfis que podem selecionar a modalidade”.';
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, `${def.acao}_salvar`, {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            tipoid: Number(tipoid),
            informemodalidadeid: Number(informemodalidadeid),
            perfis,
            arquivado,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro(r.error);
            return;
        }
        aoSalvo(`Modalidade de ${def.nome} salva.`);
        if (registro) {
            return;
        }
        await limpar();
    }

    async function limpar(): Promise<void> {
        descricao = '';
        tipoid = 0;
        informemodalidadeid = 0;
        perfis = [];
        arquivado = false;
        erro = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            `${def.acao}_proximo_codigo`);
        codigo = c.ok ? c.codigo : '';
    }
</script>

{#snippet icone()}<def.icone />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="gs-rm-titulo"
            titulo={registro ? `Editar modalidade de ${def.nome}: ${codigo}` : `Nova modalidade de ${def.nome}`}
            raiz={`Modalidade de ${def.nome}`} {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                tipoSelecionado ? { texto: tipoSelecionado.title, tom: 'info' } : { texto: 'Sem modalidade de fluxo', tom: 'aviso' },
                { texto: Number(informemodalidadeid) > 0 ? 'Com check-list' : 'Sem check-list', tom: 'neutro' },
                { texto: perfis.length > 0 ? `${perfis.length} perfil(is)` : 'Todos os perfis', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            seletor={fluxoChecklistPerfis} tituloSeletor="Fluxo herdado, check-list e perfis"
            indicadores={[
                { rotulo: 'Tarefas do fluxo', texto: String(tipoSelecionado?.tarefas?.length ?? 0) },
                { rotulo: 'Perfis', texto: perfis.length > 0 ? String(perfis.length) : 'Todos' },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-rm-titulo-campo" bind:valor={codigo} {prefixo} ajuda={false} />
                <label class="sys-label" for="gs-rm-tipo">Modalidade de fluxo</label>
                <select id="gs-rm-tipo" class="sys-selecao" required bind:value={tipoid}>
                    <option value={0}>Selecione a modalidade de fluxo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={Number(tipo.id)}>{tipo.title}</option>
                    {/each}
                </select>
                {#if tipos.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo marcada para {def.comArtigo}. Cadastre-a em
                        <strong>Modalidade de fluxo, check-list e legenda</strong>: é ela que define as
                        tarefas do fluxo.
                    </p>
                {/if}
                <label class="sys-label" for="gs-rm-descricao">Descrição (opcional)</label>
                <textarea id="gs-rm-descricao" class="sys-area-texto" rows="3" bind:value={descricao}></textarea>
                <CampoArquivado id="gs-rm-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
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

{#snippet fluxoChecklistPerfis()}
    {#if tipoSelecionado}
        <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
            rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
    {/if}
    <!-- O diário que escolhe esta modalidade copia os itens no encaminhamento. -->
    <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="rm" ajuda={false}
        aoErro={(mensagem) => (erro = mensagem)} />
    <PerfisModalidade idBase="gs-rm-perfil" bind:perfis />
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={() => void limpar()}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo={`Salvar modalidade de ${def.nome}`}
    mensagem={`Salvar "${codigo.trim() || `${prefixo} (próximo número)`}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
