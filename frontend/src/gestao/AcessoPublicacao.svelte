<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadePublicacao, Opcao, SlotPublicacao, TipoPublicacao } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAcompanhante from './SeletorAcompanhante.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import IconePublicacao from '../lib/IconePublicacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import {
        ehSlotLista,
        foraDoFluxo as modalidadeForaDoFluxo,
        idDoValor,
        linhaVazia,
        opcoesAcoes,
        opcoesDaLista,
        PERFIS_PUBLICACAO,
        preenchimentoInicial,
        previaDoTexto,
        rotuloEstrutura,
        validarPreenchimento,
        valoresDoPayload,
    } from '../lib/publicacao';

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: mostra o toast e recarrega as listas. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let modalidades = $state<ModalidadePublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    // A ação é catálogo fixo do plugin (publicacao.ts), não cadastro da estrutura.
    let acoes = $state<Opcao[]>(opcoesAcoes());
    let unidades = $state<Opcao[]>([]);
    let modalidadeid = $state(0);
    // Modalidade de check-list opcional: o mesmo cadastro do informe (§11).
    let informemodalidadeid = $state(0);
    // Perfis que veem o aviso no painel Avisos da Caixa (nenhum = todos).
    let perfis = $state<string[]>([]);
    // A data guarda um valor por token; as listas (usuários, ocupações, ações e
    // unidades) formam linhas pareadas, como no formulário de Aviso.
    let textos = $state<Record<string, string>>({});
    let linhas = $state<Record<string, number>[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Título do aviso (Aviso_ + 4 números), sugerido no envio e editável no
    // modal de confirmação (§6).
    let codigo = $state('');

    let modalidade = $derived(modalidades.find((item) => item.id === modalidadeid) ?? null);
    let slots = $derived(modalidade?.slots ?? []);
    let slotsLista = $derived(slots.filter((slot) => ehSlotLista(slot)));
    let opcoesDasListas = $derived({ usuarios, ocupacoes, acoes, unidades });
    // O id da modalidade de fluxo chega como texto do banco e o `tipoid` da
    // modalidade como número: compara pelos dois números, senão o fluxo herdado
    // não aparece.
    let tipoDoModalidade = $derived(
        modalidade ? (tipos.find((tipo) => Number(tipo.id) === Number(modalidade?.tipoid ?? 0)) ?? null) : null,
    );
    // "Fora do fluxo" (§11): a modalidade de fluxo pede quem acompanha o aviso.
    let foraDoFluxo = $derived(modalidadeForaDoFluxo(tipoDoModalidade));
    let acompanhanteid = $state(0);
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

    /** Carrega modalidades, tipos (prévia do fluxo), usuários, ocupações e unidades. */
    onMount(async () => {
        const [p, u, e, n, c] = await Promise.all([
            operationApi<{ modalidades: ModalidadePublicacao[]; tipos: TipoPublicacao[] }>(
                config.apiUrl, config.sesskey, 'publicacao_catalogo', { escolha: true }),
            operationApi<{ usuarios: { id: number; nome: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios_buscar'),
            operationApi<{
                ocupacoes: { id: number; name: string; title: string }[];
            }>(config.apiUrl, config.sesskey, 'estrutura_listar'),
            operationApi<{ unidades: { id: number; name: string; title: string }[] }>(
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
            usuarios = u.usuarios.map((usuario) => ({ id: usuario.id, nome: usuario.nome }));
        }
        if (e.ok) {
            ocupacoes = e.ocupacoes.map((ocupacao) => ({ id: ocupacao.id, nome: rotuloEstrutura(ocupacao) }));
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

    /** Marca/desmarca um perfil; nenhum marcado significa todos os perfis. */
    function alternarPerfil(valor: string): void {
        perfis = perfis.includes(valor)
            ? perfis.filter((item) => item !== valor)
            : [...perfis, valor];
    }

    /** Valida o preenchimento e abre a confirmação de gravação (§8/§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = validarPreenchimento(modalidade, textos, linhas);
        if (!erro && foraDoFluxo && !acompanhanteid) {
            erro = 'Selecione o usuário que acompanhará o fluxo.';
        }
        if (erro) {
            return;
        }
        confirmar = true;
    }

    /** Sugere o próximo Título do aviso (Aviso_ + 4 números) no servidor. */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'publicacao_proximo_codigo', { campo: 'publicacao' },
        );
        codigo = r.ok ? (r.codigo ?? '') : '';
    }

    /** Encaminha o aviso à primeira tarefa do fluxo do tipo da modalidade. */
    async function enviar(): Promise<void> {
        confirmar = false;
        if (!modalidade) {
            return;
        }
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'publicacao',
            title: codigo.trim(),
            modalidadeid: modalidade.id,
            informemodalidadeid,
            perfis,
            valores: valoresDoPayload(slots, textos, linhas),
            acompanhanteid: foraDoFluxo ? acompanhanteid : 0,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Aviso encaminhado para a primeira tarefa do fluxo.');
        limpar();
        await atualizarCodigo();
    }

    /** Limpar: zera a modalidade escolhida, o check-list e o preenchimento da modalidade. */
    function limpar(): void {
        modalidadeid = 0;
        informemodalidadeid = 0;
        perfis = [];
        acompanhanteid = 0;
        prepararPreenchimento(null);
    }
</script>

<!-- Formulário alternativo de envio do aviso: escolhe a modalidade, preenche os
     tokens e encaminha pelo mesmo contrato de publicacao_salvar (AGENTS.md §8, §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true"><IconePublicacao /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar aviso</h3>
            <p class="sys-muted">Publique um comunicado a partir de uma modalidade, de forma rápida e simples.</p>
        </div>
    </header>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de aviso cadastrado. Cadastre uma modalidade na etapa <strong>Modalidade</strong> para poder
            publicar.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade
                </legend>
                <p class="sys-muted">
                    A modalidade define a frase, os campos e a modalidade de fluxo — quem analisa e arquiva o aviso.
                </p>

                <label class="sys-label" for="gs-acesso-modalidade">Modalidade</label>
                <select id="gs-acesso-modalidade" class="sys-selecao" required value={modalidadeid}
                    onchange={selecionarModalidade}>
                    <option value={0}>Selecione a modalidade…</option>
                    {#each modalidades as item (item.id)}
                        <option value={item.id}>{item.title}</option>
                    {/each}
                </select>
                <!-- Fluxo herdado da modalidade, logo abaixo da escolha (padrão do informe). -->
                {#if tipoDoModalidade && (tipoDoModalidade.tarefas ?? []).length > 0}
                    <FluxoTipo tarefas={tipoDoModalidade.tarefas ?? []}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoDoModalidade.title}”`} />
                {/if}
                <SeletorAcompanhante {config} ativo={foraDoFluxo} bind:acompanhanteid />


                {#if modalidade}
                    <p class="gs-pub-template"><code>{modalidade.template}</code></p>
                {/if}
            </fieldset>

            {#if modalidade}
                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Conteúdo do aviso
                    </legend>
                    <!-- Quem vê o aviso no painel Avisos: primeira escolha do conteúdo. -->
                    <p class="sys-label" id="gs-acesso-perfis-rotulo">Visível para</p>
                    <div class="gs-campos" role="group" aria-labelledby="gs-acesso-perfis-rotulo">
                        {#each PERFIS_PUBLICACAO as opcao (opcao.valor)}
                            <label>
                                <input type="checkbox" class="sys-caixa-selecao"
                                    checked={perfis.includes(opcao.valor)}
                                    onchange={() => alternarPerfil(opcao.valor)} />
                                {opcao.rotulo}
                            </label>
                        {/each}
                    </div>

                    {#if slots.some((slot) => !ehSlotLista(slot))}
                        <div class="gs-pub-campos">
                            {#each slots.filter((slot) => !ehSlotLista(slot)) as slot (slot.token)}
                                <div class="gs-pub-campo">
                                    <label class="sys-label" for={`gs-acesso-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    {#if slot.tipo === 'data'}
                                        <input id={`gs-acesso-campo-${slot.token}`} class="sys-campo" type="date"
                                            required bind:value={textos[slot.token]} />
                                    {:else}
                                        <textarea id={`gs-acesso-campo-${slot.token}`} class="sys-area-texto" rows="3"
                                            required bind:value={textos[slot.token]}></textarea>
                                    {/if}
                                </div>
                            {/each}
                        </div>
                    {/if}

                    {#if slotsLista.length > 0}
                        <div class="gs-pub-linhas">
                            <p class="sys-label" id="gs-acesso-linhas-rotulo">Linhas do aviso *</p>
                            <div class="overflow-x-auto">
                                <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-labelledby="gs-acesso-linhas-rotulo">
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
                                            <TableBodyRow>
                                                <th scope="row">{indice + 1}</th>
                                                {#each slotsLista as slot (slot.token)}
                                                    <td>
                                                        <select class="sys-selecao gs-pub-select"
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
                                                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs"
                                                        aria-label={`Remover linha ${indice + 1}`}
                                                        onclick={() => removerLinha(indice)}>
                                                        Remover
                                                    </button>
                                                </td>
                                            </TableBodyRow>
                                        {/each}
                                    </tbody>
                                </Table>
                            </div>
                            {#if linhas.length === 0}
                                <p class="sys-vazio">Nenhuma linha. Adicione ao menos uma para publicar.</p>
                            {/if}
                            <div>
                                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionarLinha}>
                                    Adicionar linha
                                </button>
                            </div>
                        </div>
                    {/if}

                    <div class="gs-pub-previa" aria-live="polite">
                        <p class="sys-label">Prévia do texto</p>
                        {#if previa.erro}
                            <p class="sys-muted">{previa.erro}</p>
                        {:else if previa.texto}
                            <p class="gs-pub-template">{previa.texto}</p>
                        {/if}
                    </div>

                    <!-- Check-list opcional: mesmo cadastro do informe (§11). -->
                    <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="acesso-pub" ajudaCopia={false}
                        aoErro={(mensagem) => (erro = mensagem)} />
                </fieldset>
            {/if}

            <p class="gs-acesso-codigo">
                Título do aviso: <strong>sugerido no envio</strong>
                <span class="sys-muted">(Aviso_ + 4 números; editável na confirmação)</span>
            </p>

            <!-- As ações só aparecem com a modalidade escolhida. -->
            {#if modalidade}
            <div class="gs-acesso-acoes">
                <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando}
                    aria-busy={salvando}>
                    Encaminhar aviso
                </button>
            </div>
            {/if}
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar aviso"
    mensagem={`Registrar o aviso da modalidade "${modalidade?.name ?? ''}" e encaminhá-la à caixa de entrada do responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-acesso-pub-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Aviso_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>
