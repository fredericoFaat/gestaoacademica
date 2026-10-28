<script lang="ts">
    /**
     * Etapa Modelo de informe do fluxo de informes (§11).
     *
     * O modelo define o **tipo de fluxo** (a fila de tarefas do informe) e os
     * **campos do informe** que o formulário reproduz. Cada campo escolhe o tipo,
     * como no modelo de enquete: `texto` (textarea) ou `input` (linha única). Os
     * campos são copiados para o informe no encaminhamento (snapshot), então
     * editar o modelo depois não muda os informes já enviados.
     *
     * Os modelos já cadastrados ficam no fim desta mesma etapa (a seção Cadastrados
     * não existe para ela), com exportação, edição e exclusão.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloInforme, TarefaEnquete, TipoCampoInforme } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaModelosInforme from './ListaModelosInforme.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };
    type CampoNovo = { nome: string; tipo: TipoCampoInforme };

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
        /** Modelo em edição carregado pela lista; nulo cria um novo. */
        registro?: ModeloInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição vindos da lista embutida de modelos cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (modelo: ModeloInforme) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um modelo.
    let versaoModelos = $state(0);

    /** Tipos de campo oferecidos na linha, na ordem do seletor. */
    const TIPOS: { valor: TipoCampoInforme; rotulo: string }[] = [
        { valor: 'texto', rotulo: 'Texto (textarea)' },
        { valor: 'input', rotulo: 'Linha (input)' },
    ];

    let nome = $state('');
    let descricao = $state('');
    let codigo = $state('');
    // Tipo de fluxo do modelo: define a fila de tarefas do informe que usar o modelo.
    let tipoid = $state(0);
    let tipos = $state<TipoInforme[]>([]);
    // Uma linha por campo do informe; a ordem da lista é a ordem do formulário.
    let campos = $state<CampoNovo[]>([{ nome: '', tipo: 'texto' }]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Carrega os tipos de fluxo e, na criação, o próximo código MINF. */
    onMount(async () => {
        // O modelo de informe só escolhe tipo de fluxo da modalidade informe.
        const t = await operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey,
            'fluxo_tipo_listar', { modalidade: 'informe' });
        if (t.ok) {
            tipos = t.tipos;
        } else {
            erro = t.error;
        }
        if (registro) {
            nome = registro.name;
            descricao = registro.description ?? '';
            codigo = registro.code;
            tipoid = registro.tipoid ?? 0;
            campos = registro.areas.length
                ? registro.areas.map((area) => ({ nome: area.nome, tipo: area.tipo ?? 'texto' }))
                : [{ nome: '', tipo: 'texto' }];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelotexto' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = erro || c.error;
        }
    });

    function adicionarCampo(): void {
        campos = [...campos, { nome: '', tipo: 'texto' }];
    }

    function removerCampo(indice: number): void {
        campos = campos.filter((_, atual) => atual !== indice);
    }

    /** Valida nome, código, tipo de fluxo e campos antes da confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim() || !codigo.trim()) {
            erro = 'Preencha o nome do modelo de informe.';
            return;
        }
        if (!tipoid) {
            erro = 'Escolha o tipo de fluxo do modelo.';
            return;
        }
        if (campos.some((campo) => campo.nome.trim() === '')) {
            erro = 'Preencha o nome de todos os campos do informe ou remova a linha em branco.';
            return;
        }
        confirmar = true;
    }

    /** Exclusão na lista embutida: recarrega os modelos e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoModelos++;
        aoSalvo(mensagem);
    }

    /** Grava o modelo; a API revalida o tipo de fluxo, a descrição e os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = campos
            .map((campo) => ({ nome: campo.nome.trim(), tipo: campo.tipo }))
            .filter((campo) => campo.nome !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modelo_texto_salvar', {
            id: registro?.id ?? 0,
            name: nome.trim(),
            description: descricao,
            code: codigo.trim(),
            tipoid,
            areas: lista,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoModelos++;
        aoSalvo('Modelo de informe salvo.');
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo MINF para não tentar gravar o mesmo código de novo. O tipo de fluxo
        // fica escolhido, porque é comum cadastrar vários modelos para o mesmo fluxo.
        nome = '';
        descricao = '';
        campos = [{ nome: '', tipo: 'texto' }];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modelotexto' });
        codigo = c.ok ? c.codigo : '';
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Modelo de informe' : 'Novo: Modelo de informe'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-im-nome">Nome</label>
            <input id="gs-im-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-im-descricao">Descrição</label>
            <textarea id="gs-im-descricao" class="sys-textarea" rows="4" maxlength="1000"
                bind:value={descricao}></textarea>
            <p class="sys-muted">Opcional. Explica para que serve o modelo e quando usá-lo.</p>

            <label class="sys-label" for="gs-im-codigo">Código</label>
            <input id="gs-im-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como MINF + 4 números.</p>

            <label class="sys-label" for="gs-im-tipo">Tipo de fluxo</label>
            <select id="gs-im-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione o tipo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            <p class="sys-muted">
                O tipo define quem analisa e arquiva: o informe que usar este modelo entra na fila dele. No informe
                encaminhado o fluxo não muda — editar o modelo depois vale só para os próximos.
            </p>
            {#if tipos.length === 0}
                <p class="sys-muted">
                    Nenhum tipo de fluxo cadastrado. Cadastre um em
                    <strong>Novo tipo de fluxo, check-list e legenda</strong> para poder salvar o modelo.
                </p>
            {/if}
            {#if tipoSelecionado && tipoSelecionado.tarefas.length}
                <ul class="gs-fluxo-lista" aria-label={`Fluxo do tipo ${tipoSelecionado.name}`}>
                    {#each tipoSelecionado.tarefas as tarefa, indice (indice)}
                        <li>
                            {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                            — {tarefa.usuario ?? 'responsável não informado'}
                        </li>
                    {/each}
                </ul>
            {/if}

            <fieldset class="gs-itens">
                <legend>Campos do informe</legend>
                <p class="sys-muted">
                    Cada campo vira uma pergunta do formulário do informe, na ordem abaixo. O tipo escolhe como ele
                    aparece: <strong>Texto</strong> abre uma caixa de várias linhas (textarea) e <strong>Linha</strong>
                    abre um campo de uma linha (input).
                </p>
                {#each campos as campo, indice (indice)}
                    <div class="gs-item-linha">
                        <span class="sys-muted gs-item-numero">{indice + 1}.</span>
                        <input class="sys-input gs-item-campo" type="text" required maxlength="100"
                            placeholder="Nome do campo do informe"
                            aria-label={`Nome do campo do informe ${indice + 1}`} bind:value={campos[indice].nome} />
                        <select class="sys-select gs-item-tipo"
                            aria-label={`Tipo do campo ${indice + 1}`} bind:value={campos[indice].tipo}>
                            {#each TIPOS as tipo (tipo.valor)}
                                <option value={tipo.valor}>{tipo.rotulo}</option>
                            {/each}
                        </select>
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm"
                            disabled={campos.length <= 1} onclick={() => removerCampo(indice)}>
                            Remover<span class="sr-only"> o campo {indice + 1}</span>
                        </button>
                    </div>
                {/each}
                <div class="gs-rodape">
                    <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionarCampo}>
                        Acrescentar campo do informe
                    </button>
                </div>
            </fieldset>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Modelos cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Modelos de informe cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Modelos de informe cadastrados</h4>
            <ListaModelosInforme {config} versao={versaoModelos} {aoEditar} {aoErro}
                aoSucesso={excluiu} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modelo de informe"
    mensagem={`Salvar o modelo "${nome.trim()}" com ${campos.filter((campo) => campo.nome.trim() !== '').length} campo(s) do informe? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-itens {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-itens legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-item-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-item-numero {
        min-width: 1.5rem;
        text-align: right;
    }
    .gs-item-campo {
        flex: 1 1 12rem;
    }
    .gs-item-tipo {
        flex: 0 0 auto;
        width: auto;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
