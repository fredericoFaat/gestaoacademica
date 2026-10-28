<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloPublicacao, Opcao, SlotPublicacao, TipoPublicacao } from './types';
    import {
        ehSlotLista,
        linhaVazia,
        opcoesDaLista,
        preenchimentoInicial,
        previaDoTexto,
        validarPreenchimento,
        valoresDoPayload as valoresDoPayloadEm,
    } from './publicacao';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaPublicacoes from './ListaPublicacoes.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import type { DadosDetalhe } from './types';

    let {
        config,
        aoSalvo,
        aoErro,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Erro e detalhe da lista embutida de publicações cadastradas (§13). */
        aoErro: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de encaminhar ou excluir uma publicação.
    let versaoListas = $state(0);

    /** Encaminhar/excluir recarrega a lista embutida e avisa pelo toast do app. */
    function sucessoLista(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    let modelos = $state<ModeloPublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    let acoes = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let modeloid = $state(0);
    // Modelo de check-list opcional: 0 publica sem check-list (§11).
    let informemodeloid = $state(0);
    // A data guarda um valor por token. As listas (usuários, ocupações, ações e
    // unidades) formam linhas: cada linha tem um id de cada slot de lista e a
    // frase é renderizada uma vez por linha, do mesmo jeito no servidor.
    // As chaves são criadas antes do primeiro render (ver prepararPreenchimento).
    let textos = $state<Record<string, string>>({});
    let linhas = $state<Record<string, number>[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modelo = $derived(modelos.find((item) => item.id === modeloid) ?? null);
    let slots = $derived(modelo?.slots ?? []);
    let slotsLista = $derived(slots.filter((slot) => ehLista(slot)));
    let tipoDoModelo = $derived(
        modelo ? (tipos.find((tipo) => tipo.id === modelo?.tipoid) ?? null) : null,
    );

    /** Slot cujo preenchimento é uma lista pareada por linha (regra em publicacao.ts). */
    function ehLista(slot: SlotPublicacao): boolean {
        return ehSlotLista(slot);
    }

    /** Opções carregadas, na forma que os utilitários de publicação esperam. */
    let opcoesDasListas = $derived({ usuarios, ocupacoes, acoes, unidades });

    /** Opções do select conforme o tipo do slot. */
    function opcoesDoSlot(slot: SlotPublicacao): Opcao[] {
        return opcoesDaLista(slot, opcoesDasListas);
    }

    /** Indica se o token é um slot de data (o valor vai como `aaaa-mm-dd`). */
    function ehData(token: string): boolean {
        return slots.some((slot) => slot.token === token && slot.tipo === 'data');
    }
    /**
     * Zera o preenchimento do modelo escolhido, mantendo uma chave para cada
     * token: o texto/data e as linhas nunca chegam `undefined` ao template.
     */
    function prepararPreenchimento(alvo: ModeloPublicacao | null = null): void {
        const escolhido = alvo ?? modelos.find((item) => item.id === modeloid) ?? null;
        const pronto = preenchimentoInicial(escolhido);
        textos = pronto.textos;
        linhas = pronto.linhas;
        erro = '';
    }

    /** Troca de modelo zero o preenchimento antes da primeira renderização dele. */
    function selecionarModelo(evento: Event): void {
        modeloid = Number((evento.currentTarget as HTMLSelectElement).value);
        prepararPreenchimento(modelos.find((item) => item.id === modeloid) ?? null);
    }

    /** Carrega modelos, tipos (prévia do fluxo), usuários, ocupações, ações e unidades. */
    onMount(async () => {
        const [p, u, e, n] = await Promise.all([
            operationApi<{ modelos: ModeloPublicacao[]; tipos: TipoPublicacao[] }>(
                config.apiUrl, config.sesskey, 'publicacao_listar'),
            operationApi<{ usuarios: { id: number; nome: string; email: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{
                ocupacoes: { id: number; name: string; code: string }[];
                acoes: { id: number; name: string; code: string }[];
            }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
            operationApi<{ unidades: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        carregando = false;
        if (!p.ok) {
            erro = p.error;
            return;
        }
        modelos = p.modelos;
        tipos = p.tipos;
        prepararPreenchimento();
        if (u.ok) {
            usuarios = u.usuarios.map((usuario) => ({ id: usuario.id, nome: `${usuario.nome} · ${usuario.email}` }));
        }
        if (e.ok) {
            ocupacoes = e.ocupacoes.map((ocupacao) => ({ id: ocupacao.id, nome: ocupacao.name }));
            acoes = e.acoes.map((acao) => ({ id: acao.id, nome: acao.name }));
        }
        if (n.ok) {
            unidades = n.unidades.map((unidade) => ({ id: unidade.id, nome: unidade.name }));
        }
    });

    /** Acrescenta uma linha em branco (uma por frase a publicar). */
    function adicionarLinha(): void {
        linhas = [...linhas, linhaVazia(slotsLista)];
    }

    /** Remove a linha; sem linhas a validação pede ao menos uma. */
    function removerLinha(indice: number): void {
        linhas = linhas.filter((_, posicao) => posicao !== indice);
    }

    /**
     * Prévia do texto, com a regra única de `publicacao.ts` (idêntica à do
     * servidor): uma frase por linha, com texto/data repetidos.
     */
    let previa = $derived.by((): { texto: string; erro: string } =>
        previaDoTexto(modelo, textos, linhas, opcoesDasListas),
    );

    /**
     * Valida as linhas e os campos antes de abrir a confirmação.
     *
     * Cada linha precisa de uma opção em todos os slots de lista; a data é
     * obrigatória. A repetição de pessoa, ocupação, ação ou unidade entre linhas é
     * permitida.
     */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = validarPreenchimento(modelo, textos, linhas);
        if (erro) {
            return;
        }
        confirmar = true;
    }

    /** Valores por token, no formato que o servidor normaliza e renderiza. */
    function valoresDoPayload(): Record<string, string | number[]> {
        return valoresDoPayloadEm(slots, textos, linhas);
    }

    /** Encaminha a publicação à primeira tarefa; o post só entra no boletim após arquivar. */
    async function salvar(): Promise<void> {
        confirmar = false;
        if (!modelo) return;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'publicacao',
            modeloid: modelo.id,
            informemodeloid,
            valores: valoresDoPayload(),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        sucessoLista('Publicação encaminhada para a primeira tarefa do fluxo.');
        // O componente continua montado: limpa o preenchimento para a próxima publicação.
        informemodeloid = 0;
        prepararPreenchimento();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">Novo: Publicação</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">
            Nenhum modelo de publicação cadastrado. Cadastre o modelo na etapa <strong>Modelo</strong>
            para poder publicar.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-pub-modelo">Modelo</label>
            <select id="gs-pub-modelo" class="sys-select" required value={modeloid}
                onchange={selecionarModelo}>
                <option value={0}>Selecione o modelo…</option>
                {#each modelos as item (item.id)}
                    <option value={item.id}>{item.name} · {item.code}</option>
                {/each}
            </select>

            {#if modelo}
                <p class="sys-muted">
                    {modelo.description || 'Modelo sem descrição.'}
                    {#if modelo.tiponome}· Tipo de fluxo: {modelo.tiponome}{/if}
                </p>
                <p class="gs-pub-template"><code>{modelo.template}</code></p>

                {#if slots.some((slot) => !ehLista(slot))}
                    <div class="gs-pub-campos">
                        {#each slots.filter((slot) => !ehLista(slot)) as slot (slot.token)}
                            <div class="gs-pub-campo">
                                {#if slot.tipo === 'data'}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <input id={`gs-pub-campo-${slot.token}`} class="sys-input" type="date"
                                        required bind:value={textos[slot.token]} />
                                {:else}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <textarea id={`gs-pub-campo-${slot.token}`} class="sys-textarea" rows="3"
                                        required bind:value={textos[slot.token]}></textarea>
                                {/if}
                            </div>
                        {/each}
                    </div>
                {/if}

                {#if slotsLista.length > 0}
                    <div class="gs-pub-linhas">
                        <p class="sys-label" id="gs-pub-linhas-rotulo">Linhas da publicação *</p>
                        <p class="sys-muted">
                            Cada linha vira uma frase com o nome, a ocupação, a ação e a unidade escolhidos
                            nela. A mesma pessoa, a mesma ocupação, a mesma ação ou a mesma unidade podem
                            aparecer em mais de uma linha.
                        </p>
                        <div class="overflow-x-auto">
                            <table class="sys-table" aria-labelledby="gs-pub-linhas-rotulo">
                                <thead>
                                    <tr>
                                        <th scope="col">Linha</th>
                                        {#each slotsLista as slot (slot.token)}
                                            <th scope="col">{slot.token}</th>
                                        {/each}
                                        <th scope="col">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each linhas as linha, indice (indice)}
                                        <tr>
                                            <th scope="row">{indice + 1}</th>
                                            {#each slotsLista as slot (slot.token)}
                                                <td>
                                                    <select class="sys-select gs-pub-select"
                                                        aria-label={`${slot.token} da linha ${indice + 1}`}
                                                        bind:value={linha[slot.token]}>
                                                        <option value={0}>Selecione…</option>
                                                        {#each opcoesDoSlot(slot) as opcao (opcao.id)}
                                                            <option value={opcao.id}>{opcao.nome}</option>
                                                        {/each}
                                                    </select>
                                                </td>
                                            {/each}
                                            <td>
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                    aria-label={`Remover linha ${indice + 1}`}
                                                    onclick={() => removerLinha(indice)}>
                                                    Remover
                                                </button>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                        {#if linhas.length === 0}
                            <p class="sys-vazio">Nenhuma linha. Adicione ao menos uma para publicar.</p>
                        {/if}
                        <div>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionarLinha}>
                                Adicionar linha
                            </button>
                        </div>
                    </div>
                {/if}

                <div class="gs-pub-previa" aria-live="polite">
                    <p class="sys-label">Prévia do texto</p>
                    {#if previa.erro}
                        <p class="sys-muted">{previa.erro}</p>
                    {:else}
                        <p class="gs-pub-template">{previa.texto}</p>
                    {/if}
                </div>

                <!-- Check-list opcional: mesmo modelo de informe, marcado na análise
                     pelo responsável pela etapa atual (§11). -->
                <SeletorChecklist {config} bind:modeloId={informemodeloid} sufixoId="pub"
                    aoErro={(mensagem) => (erro = mensagem)} />

                {#if tipoDoModelo}
                    <fieldset class="gs-fluxo">
                        <legend>Fluxo do tipo de fluxo “{tipoDoModelo.name}”</legend>
                        <ol class="gs-fluxo-lista">
                            {#each tipoDoModelo.tarefas ?? [] as tarefa, indice (indice)}
                                <li>
                                    {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    — {tarefa.usuario ?? 'responsável não informado'}
                                </li>
                            {/each}
                        </ol>
                        <p class="sys-muted">
                            A publicação entra na caixa de entrada do responsável pela primeira tarefa
                            e, depois do arquivamento, o post aparece no boletim de Caixas para todos os
                            usuários.
                        </p>
                    </fieldset>
                {/if}
            {/if}

            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary"
                    disabled={salvando || !modelo} aria-busy={salvando}>
                    Encaminhar publicação
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar publicação"
    mensagem={`Registrar a publicação do modelo "${modelo?.name ?? ''}" e encaminhá-la à caixa de entrada do responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<!-- Publicações cadastradas: a tabela da antiga seção Cadastrados, no fim da
     etapa, com Exportar CSV, Detalhes e Excluir. -->
<section class="gs-cadastrados-embutidos" aria-label="Publicações cadastradas">
    <hr class="gs-divisor" />
    <h4 class="gs-passo-subtitulo">Publicações cadastradas</h4>
    <ListaPublicacoes {config} versao={versaoListas} {aoErro} aoSucesso={sucessoLista} {aoDetalhar} />
</section>

