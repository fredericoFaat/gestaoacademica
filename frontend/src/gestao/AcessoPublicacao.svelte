<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadePublicacao, Opcao, SlotPublicacao, TipoPublicacao } from './types';
    import CodigoConfirmacao from './CodigoConfirmacao.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import {
        ehSlotLista,
        linhaVazia,
        opcoesDaLista,
        preenchimentoInicial,
        previaDoTexto,
        validarPreenchimento,
        valoresDoPayload,
    } from './publicacao';

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: mostra o toast e recarrega as listas. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let modalidades = $state<ModalidadePublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    let acoes = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let modalidadeid = $state(0);
    // Modalidade de check-list opcional: o mesmo cadastro do informe (§11).
    let informemodalidadeid = $state(0);
    // A data guarda um valor por token; as listas (usuários, ocupações, ações e
    // unidades) formam linhas pareadas, como no formulário de Nova publicação.
    let textos = $state<Record<string, string>>({});
    let linhas = $state<Record<string, number>[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Título da publicação (Publicação_ + 4 números), sugerido no envio e editável no
    // modal de confirmação (§6).
    let codigo = $state('');

    let modalidade = $derived(modalidades.find((item) => item.id === modalidadeid) ?? null);
    let slots = $derived(modalidade?.slots ?? []);
    let slotsLista = $derived(slots.filter((slot) => ehSlotLista(slot)));
    let opcoesDasListas = $derived({ usuarios, ocupacoes, acoes, unidades });
    let tipoDoModalidade = $derived(
        modalidade ? (tipos.find((tipo) => tipo.id === modalidade?.tipoid) ?? null) : null,
    );
    let previa = $derived.by(() => previaDoTexto(modalidade, textos, linhas, opcoesDasListas));

    /** Opções do select conforme o tipo do slot. */
    function opcoesDoSlot(slot: SlotPublicacao): Opcao[] {
        return opcoesDaLista(slot, opcoesDasListas);
    }

    /** Zera o preenchimento da modalidade escolhida, com uma chave por token. */
    function prepararPreenchimento(alvo: ModalidadePublicacao | null): void {
        const pronto = preenchimentoInicial(alvo);
        textos = pronto.textos;
        linhas = pronto.linhas;
        erro = '';
    }

    /** Troca de modalidade zera o preenchimento antes da primeira renderização dele. */
    function selecionarModalidade(evento: Event): void {
        modalidadeid = Number((evento.currentTarget as HTMLSelectElement).value);
        prepararPreenchimento(modalidades.find((item) => item.id === modalidadeid) ?? null);
    }

    /** Carrega modalidades, tipos (prévia do fluxo), usuários, ocupações, ações e unidades. */
    onMount(async () => {
        const [p, u, e, n, c] = await Promise.all([
            operationApi<{ modalidades: ModalidadePublicacao[]; tipos: TipoPublicacao[] }>(
                config.apiUrl, config.sesskey, 'publicacao_listar'),
            operationApi<{ usuarios: { id: number; nome: string; email: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{
                ocupacoes: { id: number; name: string; code: string }[];
                acoes: { id: number; name: string; code: string }[];
            }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
            operationApi<{ unidades: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'publicacao_proximo_codigo',
                { campo: 'publicacao' }),
        ]);
        carregando = false;
        if (!p.ok) {
            erro = p.error;
            return;
        }
        modalidades = p.modalidades;
        tipos = p.tipos;
        codigo = c.ok ? (c.codigo ?? '') : '';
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

    /** Valida o preenchimento e abre a confirmação de gravação (§8/§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = validarPreenchimento(modalidade, textos, linhas);
        if (erro) {
            return;
        }
        confirmar = true;
    }

    /** Sugere o próximo Título da publicação (Publicação_ + 4 números) no servidor. */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'publicacao_proximo_codigo', { campo: 'publicacao' },
        );
        codigo = r.ok ? (r.codigo ?? '') : '';
    }

    /** Encaminha a publicação à primeira tarefa do fluxo do tipo da modalidade. */
    async function enviar(): Promise<void> {
        confirmar = false;
        if (!modalidade) {
            return;
        }
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'publicacao',
            code: codigo.trim(),
            modalidadeid: modalidade.id,
            informemodalidadeid,
            valores: valoresDoPayload(slots, textos, linhas),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Publicação encaminhada para a primeira tarefa do fluxo.');
        limpar();
        await atualizarCodigo();
    }

    /** Limpar: zera a modalidade escolhida, o check-list e o preenchimento da modalidade. */
    function limpar(): void {
        modalidadeid = 0;
        informemodalidadeid = 0;
        prepararPreenchimento(null);
    }
</script>

<!-- Formulário alternativo de envio da publicação: escolhe a modalidade, preenche os
     tokens e encaminha pelo mesmo contrato de publicacao_salvar (AGENTS.md §8, §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true"><IconePublicacao /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar publicação</h3>
            <p class="sys-muted">Publique um comunicado a partir de uma modalidade, de forma rápida e simples.</p>
        </div>
        <ul class="gs-acesso-selos" aria-label="Vantagens do envio">
            <li>Rápido</li>
            <li>Fácil</li>
            <li>Seguro</li>
        </ul>
    </header>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de publicação cadastrada. Cadastre uma modalidade na etapa <strong>Modalidade</strong> para poder
            publicar.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade
                </legend>
                <p class="sys-muted">
                    A modalidade define a frase, os campos e a modalidade de fluxo — quem analisa e arquiva a publicação.
                </p>

                <label class="sys-label" for="gs-acesso-modalidade">Modalidade</label>
                <select id="gs-acesso-modalidade" class="sys-select" required value={modalidadeid}
                    onchange={selecionarModalidade}>
                    <option value={0}>Selecione a modalidade…</option>
                    {#each modalidades as item (item.id)}
                        <option value={item.id}>{item.name} · {item.code}</option>
                    {/each}
                </select>

                {#if modalidade}
                    <p class="sys-muted">
                        {modalidade.description || 'Modalidade sem descrição.'}
                        {#if modalidade.tiponome}· Modalidade de fluxo: {modalidade.tiponome}{/if}
                    </p>
                    <p class="gs-pub-template"><code>{modalidade.template}</code></p>

                    {#if tipoDoModalidade && (tipoDoModalidade.tarefas ?? []).length > 0}
                        <FluxoTipo tarefas={tipoDoModalidade.tarefas ?? []}
                            rotulo={`Fluxo da modalidade de fluxo “${tipoDoModalidade.name}”`}
                            nota="A publicação entra na caixa de entrada do responsável pela primeira tarefa e, depois do arquivamento, o post aparece no boletim de Caixas para todos os usuários." />
                    {/if}
                {/if}
            </fieldset>

            {#if modalidade}
                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Conteúdo da publicação
                    </legend>

                    {#if slots.some((slot) => !ehSlotLista(slot))}
                        <div class="gs-pub-campos">
                            {#each slots.filter((slot) => !ehSlotLista(slot)) as slot (slot.token)}
                                <div class="gs-pub-campo">
                                    <label class="sys-label" for={`gs-acesso-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    {#if slot.tipo === 'data'}
                                        <input id={`gs-acesso-campo-${slot.token}`} class="sys-input" type="date"
                                            required bind:value={textos[slot.token]} />
                                    {:else}
                                        <textarea id={`gs-acesso-campo-${slot.token}`} class="sys-textarea" rows="3"
                                            required bind:value={textos[slot.token]}></textarea>
                                    {/if}
                                </div>
                            {/each}
                        </div>
                    {/if}

                    {#if slotsLista.length > 0}
                        <div class="gs-pub-linhas">
                            <p class="sys-label" id="gs-acesso-linhas-rotulo">Linhas da publicação *</p>
                            <p class="sys-muted">
                                Cada linha vira uma frase com o nome, a ocupação, a ação e a unidade escolhidos nela. A mesma pessoa,
                                a mesma ocupação, a mesma ação ou a mesma unidade podem aparecer em mais de uma linha.
                            </p>
                            <div class="overflow-x-auto">
                                <table class="sys-table" aria-labelledby="gs-acesso-linhas-rotulo">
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

                    <!-- Check-list opcional: mesmo cadastro do informe (§11). -->
                    <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="acesso-pub"
                        aoErro={(mensagem) => (erro = mensagem)} />
                </fieldset>
            {/if}

            <p class="gs-acesso-codigo">
                Título da publicação: <strong>sugerido no envio</strong>
                <span class="sys-muted">(Publicação_ + 4 números; editável na confirmação)</span>
            </p>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-btn sys-btn-outline" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || !modalidade}
                    aria-busy={salvando}>
                    Encaminhar publicação
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar publicação"
    mensagem={`Registrar a publicação da modalidade "${modalidade?.name ?? ''}" e encaminhá-la à caixa de entrada do responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-acesso-pub-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Publicação_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>
