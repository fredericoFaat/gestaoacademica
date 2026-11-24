<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalhePublicacao, SlotPublicacao, TipoCampoPublicacao, TipoPublicacao } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from './CadastroPlano.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import PerfisModalidade from './PerfisModalidade.svelte';
    import type { DadosDetalhe } from '../lib/types';
    import { RectangleListOutline } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

    // Tipos de slot aceitos pela gravação da modalidade de aviso (§16).
    const TIPOS_SLOT: { valor: TipoCampoPublicacao; rotulo: string }[] = [
        { valor: 'usuarios', rotulo: 'Lista de usuários' },
        { valor: 'ocupacoes', rotulo: 'Lista de ocupações' },
        { valor: 'unidades', rotulo: 'Lista de unidades didáticas' },
        { valor: 'acoes', rotulo: 'Lista de ações (designado, atuar, exercer...)' },
        { valor: 'data', rotulo: 'Data' },
    ];

    /** Padrão dos tokens, igual ao validado pelo servidor (aceita acento: {{ações}}). */
    const PADRAO_TOKEN = /\{\{\s*([\p{L}\p{N}_-]+)\s*\}\}/gu;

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
        /** Modalidade em edição carregado pela lista; nulo cria um novo. */
        registro?: DetalhePublicacao | null;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de modalidades cadastradas (§13). */
        aoErro: (mensagem: string) => void;
        aoEditar: (id: number) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de criar, editar ou excluir uma modalidade.
    let versaoListas = $state(0);

    /** Excluir/criar recarrega a lista embutida e avisa pelo toast do app. */
    function sucessoLista(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    // A etapa não pede nome nem descrição: o código é o rótulo e a descrição já
    // gravada é preservada na edição (vai no envio sem aparecer na tela).
    let codigo = $state('');
    let tipoid = $state(0);
    // Modalidade de check-list herdada pelo aviso (0 = sem check-list, §11).
    let informemodalidadeid = $state(0);
    let template = $state('');
    let slots = $state<SlotPublicacao[]>([]);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Perfis que veem a modalidade na escolha do aviso (vazio = todos).
    let perfis = $state<string[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Contador de geração do código: descarta a resposta atrasada (AGENTS.md §6).
    let geracao = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    // Padrão do plano de aprendizagem (CadastroPlano): números da barra e dos indicadores.
    let camposPreenchidos = $derived(
        [Number(tipoid) > 0, template.trim() !== '' && slots.length > 0, Number(informemodalidadeid) > 0]
            .filter(Boolean).length,
    );

    /** Carrega as modalidades de fluxo e, na criação, o próximo código da modalidade. */
    onMount(async () => {
        const [t, c] = await Promise.all([
            operationApi<{ tipos: TipoPublicacao[] }>(config.apiUrl, config.sesskey, 'publicacao_catalogo'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'publicacao_proximo_codigo', { campo: 'modalidade' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (registro) {
            codigo = registro.title ?? '';
            tipoid = Number(registro.tipoid ?? 0);
            informemodalidadeid = Number(registro.informemodalidadeid ?? 0);
            template = registro.template ?? '';
            perfis = [...(registro.perfis ?? [])];
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            slots = (registro.slots ?? []).map((slot: SlotPublicacao) => ({
                token: slot.token,
                tipo: slot.tipo,
            }));
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /** Tokens únicos do template, na ordem em que aparecem. */
    function tokensDoTemplate(): string[] {
        const tokens: string[] = [];
        for (const achado of template.matchAll(PADRAO_TOKEN)) {
            if (!tokens.includes(achado[1])) {
                tokens.push(achado[1]);
            }
        }
        return tokens;
    }

    /**
     * Sincroniza os slots com os tokens digitados, preservando o tipo já
     * escolhido quando o token continua no template.
     */
    function analisarTemplate(): void {
        slots = tokensDoTemplate().map((token) =>
            slots.find((slot) => slot.token === token) ?? { token, tipo: 'acoes' },
        );
    }

    /** Insere o token do slot no fim do template e sincroniza os slots. */
    function inserirToken(token: string): void {
        const separador = template && !/\s$/.test(template) ? ' ' : '';
        template = `${template}${separador}{{${token}}}`;
        analisarTemplate();
    }

    /** Indica se sobrou uma chave de template sem token válido. */
    function templateInvalido(): boolean {
        const restante = template.replace(PADRAO_TOKEN, '');
        return restante.includes('{{') || restante.includes('}}');
    }

    /** Valida tipo, template e slots antes de abrir a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipoid) {
            erro = 'Selecione a modalidade de fluxo: é a fila de tarefas que recebe os avisos da modalidade.';
            return;
        }
        if (!template.trim()) {
            erro = 'Informe o template com ao menos um token, como {{usuarios}}.';
            return;
        }
        if (templateInvalido()) {
            erro = 'O template tem uma chave {{...}} incompleta. Use tokens como {{usuarios}}.';
            return;
        }
        if (slots.length === 0) {
            erro = 'Informe o template com ao menos um token, como {{usuarios}}.';
            return;
        }
        confirmar = true;
    }

    /** Limpa o template e os slots, mantendo a modalidade de fluxo escolhida. */
    async function limpar(): Promise<void> {
        const minha = ++geracao;
        template = '';
        slots = [];
        informemodalidadeid = 0;
        erro = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'publicacao_proximo_codigo', { campo: 'modalidade' });
        if (minha === geracao && c.ok) {
            codigo = c.codigo;
        }
    }

    /** Grava a modalidade com o template e os tipos dos slots. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'modalidade',
            id: registro?.id,
            // O Título digitado no modal de confirmação (§6): vazio, o servidor gera o próximo.
            title: codigo.trim(),
            tipoid,
            informemodalidadeid,
            template: template.trim(),
            slots: slots.map((slot) => ({ token: slot.token, tipo: slot.tipo })),
            perfis,
            arquivado,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        sucessoLista('Modalidade de aviso salva.');
        // Na criação o componente continua montado: limpa o formulário e busca o
        // próximo código para não tentar gravar o mesmo título de novo.
        if (!registro) {
            const minha = ++geracao;
            template = '';
            slots = [];
            perfis = [];
            arquivado = false;
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'publicacao_proximo_codigo', { campo: 'modalidade' });
            if (minha === geracao && c.ok) {
                codigo = c.codigo;
            }
        }
    }
</script>

{#snippet icone()}<RectangleListOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-pm-titulo"
            titulo={registro ? `Editar modalidade de aviso: ${codigo}` : 'Nova modalidade de aviso'}
            raiz="Modalidade de aviso" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                tipoSelecionado ? { texto: tipoSelecionado.title, tom: 'info' } : { texto: 'Sem modalidade de fluxo', tom: 'aviso' },
                { texto: `${slots.length} slot(s)`, tom: slots.length > 0 ? 'neutro' : 'aviso' },
                { texto: Number(informemodalidadeid) > 0 ? 'Com check-list' : 'Sem check-list', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={template.trim()}
            preenchidos={camposPreenchidos} campos={3}
            seletor={templateESlots} tituloSeletor="Template e slots"
            quadros={[{ titulo: 'Fluxo herdado, check-list e perfis', conteudo: fluxoChecklistPerfis }]}
            indicadores={[
                { rotulo: 'Slots', texto: String(slots.length) },
                { rotulo: 'Tarefas do fluxo', texto: String(tipoSelecionado?.tarefas?.length ?? 0) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-pm-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_aviso_" />
                <label class="sys-label" for="gs-pm-tipo">Modalidade de fluxo</label>
                <select id="gs-pm-tipo" class="sys-selecao" required bind:value={tipoid}>
                    <option value={0}>Selecione a modalidade de fluxo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={Number(tipo.id)}>{tipo.title}</option>
                    {/each}
                </select>
                {#if tipos.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo cadastrada. Cadastre-a em
                        <strong>Modalidade de fluxo, check-list e legenda</strong>: é ela que define as
                        tarefas do fluxo.
                    </p>
                {/if}
                <CampoArquivado id="gs-pm-arquivado" bind:arquivado={arquivado} />
            {/snippet}
        </CadastroPlano>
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

{#snippet templateESlots()}
    <label class="sys-label" for="gs-pm-template">Template</label>
    <textarea id="gs-pm-template" class="sys-area-texto gs-template" rows="4"
        placeholder={'{{usuarios}} foi designado para {{ocupacoes}}'}
        value={template}
        oninput={(evento) => { template = evento.currentTarget.value; analisarTemplate(); }}></textarea>

    <!-- Catálogo dos slots aceitos: o token entra no template com um clique. -->
    <div class="gs-slots-disponiveis">
        <span class="sys-label" id="gs-pm-slots-disponiveis">Slots disponíveis</span>
        <ul class="gs-slots-disponiveis-lista" aria-labelledby="gs-pm-slots-disponiveis">
            {#each TIPOS_SLOT as opcao (opcao.valor)}
                <li>
                    <button type="button"
                        class="sys-botao sys-botao-contorno sys-botao-xs gs-slot-disponivel"
                        title={`Inserir ${opcao.rotulo} no template`}
                        onclick={() => inserirToken(opcao.valor)}>
                        <code>{`{{${opcao.valor}}}`}</code>
                        <span class="gs-slot-disponivel-rotulo">{opcao.rotulo}</span>
                    </button>
                </li>
            {/each}
        </ul>
        <p class="sys-muted">
            Clique para inserir o slot no template. O texto livre é escrito direto, sem token.
        </p>
    </div>

    {#if slots.length > 0}
        <div class="gs-slots">
            <span class="sys-label">Slots do template</span>
            <ol class="gs-slots-lista">
                {#each slots as slot, indice (slot.token)}
                    <li class="gs-slot">
                        <code class="gs-slot-token">{`{{${slot.token}}}`}</code>
                        <label class="sr-only" for={`gs-pm-slot-${indice}`}>
                            Tipo do slot {slot.token}
                        </label>
                        <select id={`gs-pm-slot-${indice}`} class="sys-selecao gs-slot-tipo"
                            bind:value={slot.tipo}>
                            {#each TIPOS_SLOT as opcao (opcao.valor)}
                                <option value={opcao.valor}>{opcao.rotulo}</option>
                            {/each}
                        </select>
                    </li>
                {/each}
            </ol>
        </div>
    {/if}
{/snippet}

{#snippet fluxoChecklistPerfis()}
    {#if tipoSelecionado}
        <FluxoTipo tarefas={tipoSelecionado.tarefas ?? []}
            rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
    {:else}
        <p class="sys-muted">Escolha a modalidade de fluxo para ver as tarefas herdadas.</p>
    {/if}
    <!-- O aviso que escolhe esta modalidade copia os itens da check-list no
         encaminhamento e não escolhe outra (§11). -->
    <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="pm" ajuda={false}
        aoErro={(mensagem) => (erro = mensagem)} />
    <PerfisModalidade idBase="gs-pm-perfil" bind:perfis />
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
    titulo="Salvar modalidade de aviso"
    mensagem={`Salvar a modalidade ${codigo.trim() || 'Modalidade_de_aviso_ (próximo número)'} com ${slots.length} slot(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-template {
        font-family: var(--sys-fonte-mono, ui-monospace, SFMono-Regular, Menlo, monospace);
    }
    .gs-slots-disponiveis {
        display: grid;
        gap: 0.4rem;
    }
    .gs-slots-disponiveis-lista {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-slot-disponivel {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
    }
    .gs-slot-disponivel-rotulo {
        font-size: 0.75rem;
    }
    .gs-slots {
        display: grid;
        gap: 0.5rem;
    }
    .gs-slots-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-slot {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-slot-token {
        min-width: 10rem;
        font-weight: 600;
    }
    .gs-slot-tipo {
        flex: 0 1 14rem;
    }
</style>
