<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { DetalhePublicacao, SlotPublicacao, TipoCampoPublicacao, TipoPublicacao } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaModelosPublicacao from './ListaModelosPublicacao.svelte';
    import type { DadosDetalhe } from './types';

    const TIPOS_SLOT: { valor: TipoCampoPublicacao; rotulo: string }[] = [
        { valor: 'usuarios', rotulo: 'Lista de usuários' },
        { valor: 'ocupacoes', rotulo: 'Lista de ocupações' },
        { valor: 'unidades', rotulo: 'Lista de unidades curriculares' },
        { valor: 'acoes', rotulo: 'Lista de ações' },
        { valor: 'data', rotulo: 'Data' },
    ];

    /** Padrão dos tokens, igual ao validado pelo servidor. */
    const PADRAO_TOKEN = /\{\{\s*([A-Za-z0-9_-]+)\s*\}\}/g;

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
        /** Modelo em edição carregado pela lista; nulo cria um novo. */
        registro?: DetalhePublicacao | null;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de modelos cadastrados (§13). */
        aoErro: (mensagem: string) => void;
        aoEditar: (id: number) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de criar, editar ou excluir um modelo.
    let versaoListas = $state(0);

    /** Excluir/criar recarrega a lista embutida e avisa pelo toast do app. */
    function sucessoLista(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    let nome = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let tipoid = $state(0);
    let template = $state('');
    let slots = $state<SlotPublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Contador de geração do código: descarta a resposta atrasada (AGENTS.md §6).
    let geracao = 0;

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Carrega os tipos de fluxo e, na criação, o próximo código MPBL. */
    onMount(async () => {
        const [t, c] = await Promise.all([
            operationApi<{ tipos: TipoPublicacao[] }>(config.apiUrl, config.sesskey, 'publicacao_listar'),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'publicacao_proximo_codigo', { campo: 'modelo' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (registro) {
            nome = registro.name;
            codigo = registro.code ?? '';
            descricao = registro.description ?? '';
            tipoid = Number(registro.tipoid ?? 0);
            template = registro.template ?? '';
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

    /** Indica se sobrou uma chave de template sem token válido. */
    function templateInvalido(): boolean {
        const restante = template.replace(PADRAO_TOKEN, '');
        return restante.includes('{{') || restante.includes('}}');
    }

    /** Valida nome, tipo, template e slots antes de abrir a confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim()) {
            erro = 'Preencha o nome do modelo.';
            return;
        }
        if (!tipoid) {
            erro = 'Selecione o tipo de fluxo: é a fila de tarefas que recebe as publicações do modelo.';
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

    /** Grava o modelo com o template e os tipos dos slots. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'modelo',
            id: registro?.id,
            name: nome.trim(),
            description: descricao,
            tipoid,
            template: template.trim(),
            slots: slots.map((slot) => ({ token: slot.token, tipo: slot.tipo })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        sucessoLista('Modelo de publicação salvo.');
        // Na criação o componente continua montado: limpa o formulário e busca o
        // próximo MPBL para não tentar gravar o mesmo código de novo.
        if (!registro) {
            const minha = ++geracao;
            nome = '';
            descricao = '';
            template = '';
            slots = [];
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'publicacao_proximo_codigo', { campo: 'modelo' });
            if (minha === geracao && c.ok) {
                codigo = c.codigo;
            }
        }
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Modelo de publicação' : 'Novo: Modelo de publicação'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-pm-nome">Nome</label>
            <input id="gs-pm-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-pm-codigo">Código</label>
            <input id="gs-pm-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como MPBL + 4 números.</p>

            <label class="sys-label" for="gs-pm-tipo">Tipo de fluxo</label>
            <select id="gs-pm-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione o tipo de fluxo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            <p class="sys-muted">
                O tipo de fluxo define a fila de tarefas da publicação e é cadastrado em
                <strong>Novo tipo de fluxo, check-list e legenda</strong>.
            </p>
            {#if tipos.length === 0}
                <p class="sys-muted">
                    Nenhum tipo de fluxo cadastrado. Cadastre-o em
                    <strong>Novo tipo de fluxo, check-list e legenda</strong>: é ele que define as
                    tarefas do fluxo.
                </p>
            {/if}

            <label class="sys-label" for="gs-pm-descricao">Descrição</label>
            <textarea id="gs-pm-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

            <label class="sys-label" for="gs-pm-template">Template</label>
            <textarea id="gs-pm-template" class="sys-textarea gs-template" rows="4"
                placeholder={'{{usuarios}} foi designado para {{ocupacoes}}'}
                value={template}
                oninput={(evento) => { template = evento.currentTarget.value; analisarTemplate(); }}></textarea>
            <p class="sys-muted">
                Use tokens como <code>{'{{usuarios}}'}</code>, <code>{'{{ocupacoes}}'}</code>,
                <code>{'{{unidades}}'}</code>, <code>{'{{acoes}}'}</code> e
                <code>{'{{data}}'}</code>. As listas são pareadas pelo índice.
                Publicações com <code>{'{{unidades}}'}</code> e <code>{'{{data}}'}</code>
                alimentam a lista de presença: a data é o término da vigência.
            </p>

            {#if slots.length > 0}
                <fieldset class="gs-slots">
                    <legend>Slots do template</legend>
                    <ol class="gs-slots-lista">
                        {#each slots as slot, indice (slot.token)}
                            <li class="gs-slot">
                                <code class="gs-slot-token">{`{{${slot.token}}}`}</code>
                                <label class="sr-only" for={`gs-pm-slot-${indice}`}>
                                    Tipo do slot {slot.token}
                                </label>
                                <select id={`gs-pm-slot-${indice}`} class="sys-select gs-slot-tipo"
                                    bind:value={slot.tipo}>
                                    {#each TIPOS_SLOT as opcao (opcao.valor)}
                                        <option value={opcao.valor}>{opcao.rotulo}</option>
                                    {/each}
                                </select>
                            </li>
                        {/each}
                    </ol>
                    <p class="sys-muted">
                        Cada token vira um campo no preenchimento. Listas de usuários, de ocupações,
                        de ações e de unidades curriculares precisam ter o mesmo número de itens
                        para o pareamento; a data se repete em todas as frases.
                    </p>
                </fieldset>
            {/if}

            {#if tipoSelecionado}
                <fieldset class="gs-fluxo">
                    <legend>Fluxo do tipo “{tipoSelecionado.name}”</legend>
                    <ol class="gs-fluxo-lista">
                        {#each tipoSelecionado.tarefas ?? [] as tarefa, indice (indice)}
                            <li>
                                {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                — {tarefa.usuario ?? 'responsável não informado'}
                            </li>
                        {/each}
                    </ol>
                    <p class="sys-muted">
                        A publicação entra na caixa de entrada do responsável pela primeira análise e
                        segue a ordem das tarefas. Depois do arquivamento, o post aparece no boletim de
                        Caixas para todos os usuários.
                    </p>
                </fieldset>
            {/if}

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modelo de publicação"
    mensagem={`Salvar o modelo "${nome.trim()}" com ${slots.length} slot(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<!-- Modelos cadastrados: a tabela da antiga seção Cadastrados, no fim da etapa,
     com Exportar CSV, Detalhes, Editar e Excluir. -->
<section class="gs-cadastrados-embutidos" aria-label="Modelos de publicação cadastrados">
    <hr class="gs-divisor" />
    <h4 class="gs-passo-subtitulo">Modelos de publicação cadastrados</h4>
    <ListaModelosPublicacao {config} versao={versaoListas}
        {aoEditar} {aoErro} aoSucesso={sucessoLista} {aoDetalhar} />
</section>

<style>
    .gs-template {
        font-family: var(--sys-fonte-mono, ui-monospace, SFMono-Regular, Menlo, monospace);
    }
    .gs-slots {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-slots legend {
        font-weight: 650;
        padding: 0 0.35rem;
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
