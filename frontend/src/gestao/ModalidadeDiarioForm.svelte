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
    import { ChevronDownOutline } from 'flowbite-svelte-icons';
    import { MODALIDADES_DIARIO, type TipoDiario } from './modalidadesDiario';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeDiario } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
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
        if (!codigo.trim()) {
            erro = `Preencha o título da modalidade de ${def.nome}.`;
            return;
        }
        if (Number(tipoid) <= 0) {
            erro = 'Selecione a modalidade de fluxo.';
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

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><def.icone /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-rm-titulo">
                {registro ? `Editar modalidade de ${def.nome}` : `Nova modalidade de ${def.nome}`}
            </h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <AvisoEdicao {registro} />
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-rm-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de fluxo
                </legend>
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
                {#if tipoSelecionado}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
                <label class="sys-label" for="gs-rm-descricao">Descrição (opcional)</label>
                <textarea id="gs-rm-descricao" class="sys-area-texto" rows="3" bind:value={descricao}></textarea>
            </fieldset>

            <!-- O diário que escolhe esta modalidade copia os itens no encaminhamento. -->
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list
                </legend>
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="rm" ajuda={false}
                    aoErro={(mensagem) => (erro = mensagem)} />
            </fieldset>

            <PerfisModalidade idBase="gs-rm-perfil" numero={3} bind:perfis />

            <CampoArquivado id="gs-rm-arquivado" bind:arquivado />

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={() => void limpar()}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={`Salvar modalidade de ${def.nome}`}
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-rm-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>
