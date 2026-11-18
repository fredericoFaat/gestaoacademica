<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type {
        DetalhePublicacao,
        ModalidadePublicacao,
        Opcao,
        Publicacao,
        SlotPublicacao,
        TipoPublicacao,
    } from '../lib/types';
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
        valoresDoPayload as valoresDoPayloadEm,
    } from '../lib/publicacao';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAcompanhante from './SeletorAcompanhante.svelte';
    import type { DadosDetalhe } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { BullhornOutline, ChevronDownOutline } from 'flowbite-svelte-icons';

    let {
        config,
        aoSalvo,
        aoErro,
        aoDetalhar,
        registro = null,
        aoCancelar,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Erro e detalhe da lista embutida de avisos cadastrados (§13). */
        aoErro: (mensagem: string) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
        /** Aviso em edição: a tela abre com os mesmos campos do Novo. */
        registro?: Publicacao | DetalhePublicacao | null;
        aoCancelar?: () => void;
        /** Editar o aviso na lista embutida. */
        aoEditar?: (publicacao: Publicacao) => void;
    } = $props();

    // Recarrega a lista embutida depois de encaminhar ou excluir umo aviso.
    let versaoListas = $state(0);

    /** Encaminhar/excluir recarrega a lista embutida e avisa pelo toast do app. */
    function sucessoLista(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    let modalidades = $state<ModalidadePublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    let ocupacoes = $state<Opcao[]>([]);
    // A ação é catálogo fixo do plugin (publicacao.ts), não cadastro da estrutura.
    let acoes = $state<Opcao[]>(opcoesAcoes());
    let unidades = $state<Opcao[]>([]);
    let modalidadeid = $state(0);
    // Perfis que veem o aviso no painel Avisos da Caixa (nenhum = todos).
    let perfis = $state<string[]>([]);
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
    // Modal "Abrir aviso": o conteúdo do aviso e as ações (Limpar/Encaminhar)
    // ficam nele, abertos a partir do card da modalidade.
    let avisoAberto = $state(false);
    let dialogoAviso = $state<HTMLDialogElement | null>(null);
    let botaoAbrir = $state<HTMLButtonElement | null>(null);

    // O modal é dirigido pelo estado: abrir/fechar reage a `avisoAberto`; ao
    // fechar, o foco volta ao botão "Abrir aviso" (§17).
    $effect(() => {
        if (!dialogoAviso) {
            return;
        }
        if (avisoAberto && !dialogoAviso.open) {
            dialogoAviso.showModal();
        } else if (!avisoAberto && dialogoAviso.open) {
            dialogoAviso.close();
            botaoAbrir?.focus();
        }
    });

    // Sem modalidade não há conteúdo: o Limpar zera a modalidade e o modal fecha junto.
    $effect(() => {
        if (modalidadeid === 0) {
            avisoAberto = false;
        }
    });

    function fecharAviso(): void {
        avisoAberto = false;
    }
    // Título do aviso (Aviso_ + 4 números), sugerido no envio e editável no
    // modal de confirmação (§6). Sem valor, o servidor gera na gravação.
    let codigo = $state('');

    let modalidade = $derived(modalidades.find((item) => item.id === modalidadeid) ?? null);
    /**
     * Check-list herdada da modalidade de aviso (§11). Na edição, mantida a
     * modalidade, vale o snapshot gravado no aviso — é o que o servidor preserva.
     */
    let checklistHerdada = $derived.by((): { nome: string; itens: { ordem: number; texto: string }[] } => {
        const gravado = registro as (DetalhePublicacao | null);
        if (gravado && modalidadeid === Number(gravado.modalidadeid ?? 0)) {
            return {
                nome: gravado.checklistmodalidadenome ?? '',
                itens: (gravado.checklist ?? []).map((item, indice) => ({ ordem: item.ordem ?? indice + 1, texto: item.texto })),
            };
        }
        return { nome: modalidade?.checklistnome ?? '', itens: modalidade?.checklistitens ?? [] };
    });
    let slots = $derived(modalidade?.slots ?? []);
    let slotsLista = $derived(slots.filter((slot) => ehLista(slot)));
    // O id da modalidade de fluxo chega como texto do banco e o `tipoid` da
    // modalidade como número: compara pelos dois números, senão o fluxo herdado
    // não aparece.
    let tipoDoModalidade = $derived(
        modalidade ? (tipos.find((tipo) => Number(tipo.id) === Number(modalidade?.tipoid ?? 0)) ?? null) : null,
    );
    // "Fora do fluxo" (§11): só no encaminhamento — a edição não muda quem acompanha.
    let foraDoFluxo = $derived(!registro && modalidadeForaDoFluxo(tipoDoModalidade));
    let acompanhanteid = $state(0);

    /** Slot cujo preenchimento é uma lista pareada por linha (regra em publicacao.ts). */
    function ehLista(slot: SlotPublicacao): boolean {
        return ehSlotLista(slot);
    }

    /** Opções carregadas, na forma que os utilitários de aviso esperam. */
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
     * Zera o preenchimento da modalidade escolhida, mantendo uma chave para cada
     * token: o texto/data e as linhas nunca chegam `undefined` ao template.
     */
    function prepararPreenchimento(alvo: ModalidadePublicacao | null = null): void {
        const escolhido = alvo ?? modalidades.find((item) => item.id === modalidadeid) ?? null;
        const pronto = preenchimentoInicial(escolhido);
        textos = pronto.textos;
        linhas = pronto.linhas;
        erro = '';
    }

    /**
     * Preenche a etapa com o aviso em edição: os mesmos campos do Novo.
     *
     * As listas são pareadas por posição: cada linha recebe o id de cada slot de
     * lista na mesma ordem em que foi gravado (a repetição de ids é válida).
     */
    function prepararRegistro(alvo: Publicacao | DetalhePublicacao): void {
        modalidadeid = Number(alvo.modalidadeid ?? 0);
        perfis = [...(alvo.perfis ?? [])];
        codigo = alvo.title ?? '';
        const escolhido = modalidades.find((item) => item.id === modalidadeid) ?? null;
        const valores = (alvo.valores ?? {}) as Record<string, unknown>;
        const lista = (escolhido?.slots ?? []).filter((slot) => ehLista(slot));
        const valoresDe = (token: string): unknown[] =>
            Array.isArray(valores[token]) ? (valores[token] as unknown[]) : [];
        const total = Math.max(0, ...lista.map((slot) => valoresDe(slot.token).length));
        linhas = Array.from({ length: total }, (_, indice) => {
            const linha: Record<string, number> = {};
            for (const slot of lista) {
                linha[slot.token] = idDoValor(slot, valoresDe(slot.token)[indice]);
            }
            return linha;
        });
        textos = {};
        for (const slot of escolhido?.slots ?? []) {
            if (ehLista(slot)) continue;
            textos[slot.token] = String(valores[slot.token] ?? '');
        }
        erro = '';
    }

    /** Troca de modalidade zero o preenchimento antes da primeira renderização dele. */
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
        if (registro) {
            prepararRegistro(registro);
        } else {
            codigo = c.ok ? (c.codigo ?? '') : '';
            prepararPreenchimento();
        }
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

    /**
     * Prévia do texto, com a regra única de `publicacao.ts` (idêntica à do
     * servidor): uma frase por linha, com texto/data repetidos.
     */
    let previa = $derived.by((): { texto: string; erro: string } =>
        previaDoTexto(modalidade, textos, linhas, opcoesDasListas),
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

    /** Valores por token, no formato que o servidor normaliza e renderiza. */
    function valoresDoPayload(): Record<string, string | number[] | string[]> {
        return valoresDoPayloadEm(slots, textos, linhas);
    }

    /** Encaminha o aviso à primeira tarefa; o post só entra nos Avisos após arquivar. */
    /** Limpa o aviso para publicar outro. */
    function limpar(): void {
        modalidadeid = 0;
        perfis = [];
        acompanhanteid = 0;
        prepararPreenchimento();
        void atualizarCodigo();
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        if (!modalidade) return;
        salvando = true;
        erro = '';
        const dados: Record<string, unknown> = {
            entidade: 'publicacao',
            title: codigo.trim(),
            // A check-list não vai no payload: o servidor a herda da modalidade (§11).
            modalidadeid: modalidade.id,
            perfis,
            valores: valoresDoPayload(),
            acompanhanteid: foraDoFluxo ? acompanhanteid : 0,
        };
        if (registro) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        avisoAberto = false;
        if (registro) {
            // O App limpa o registro em edição e a lista recarrega; os campos já gravados
            // continuam na tela até o remonte da etapa.
            sucessoLista('Aviso atualizado.');
            return;
        }
        sucessoLista('Aviso encaminhado para a primeira tarefa do fluxo.');
        // O componente continua montado: limpa o preenchimento para a próximo aviso.
        perfis = [];
        prepararPreenchimento();
        await atualizarCodigo();
    }
</script>

<div class="gs-acesso">
    <!-- Todo o formulário (cabeçalho, aviso, campos e ações) fica no mesmo card
         com accordion; só a lista de avisos cadastrados fica fora dele. -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><BullhornOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-pub-titulo">
                {registro ? 'Editar aviso' : 'Novo aviso'}
            </h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro && !avisoAberto}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de aviso cadastrado. Cadastre a modalidade na etapa <strong>Modalidade</strong>
            para poder publicar.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-pub-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade
                </legend>
            <label class="sys-label" for="gs-pub-modalidade">Modalidade</label>
            <select id="gs-pub-modalidade" class="sys-selecao" required value={modalidadeid}
                onchange={registro ? undefined : selecionarModalidade}
                disabled={!!registro}>
                <option value={0}>Selecione a modalidade…</option>
                {#each modalidades as item (item.id)}
                    <option value={item.id}>{item.title}</option>
                {/each}
            </select>
            <!-- Fluxo herdado da modalidade, no padrão do informe: as tarefas na
                 ordem e o responsável de cada uma, logo abaixo da escolha. -->
            {#if tipoDoModalidade && (tipoDoModalidade.tarefas ?? []).length > 0}
                <FluxoTipo tarefas={tipoDoModalidade.tarefas ?? []}
                    rotulo={`Fluxo da modalidade de fluxo “${tipoDoModalidade.title}”`} />
            {/if}
            <SeletorAcompanhante {config} ativo={foraDoFluxo} bind:acompanhanteid />
            <!-- O conteúdo do aviso e as ações abrem no modal. -->
            <div class="gs-acesso-acoes">
                <button type="button" class="sys-botao sys-botao-primario" bind:this={botaoAbrir}
                    disabled={!modalidade}
                    onclick={() => { erro = ''; avisoAberto = true; }}>
                    Abrir aviso
                </button>
            </div>

            </fieldset>

            {#if modalidade}
            <!-- O dialog fica dentro do <form>: o Encaminhar do rodapé continua
                 sendo o submit dele e a validação nativa alcança os campos. -->
            <dialog bind:this={dialogoAviso} class="sys-caixa-dialogo gs-modal-formulario"
                aria-labelledby="gs-pub-modal-titulo"
                oncancel={(evento) => { evento.preventDefault(); fecharAviso(); }}>
            <div class="sys-painel-cabecalho">
                <div class="sys-faixa-escura">
                    <h2 id="gs-pub-modal-titulo">{registro ? 'Editar aviso' : 'Novo aviso'}</h2>
                </div>
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                    onclick={fecharAviso}>Fechar</button>
            </div>
            <div class="sys-cartao-corpo sys-dialogo-corpo">
                {#if erro}
                    <!-- Erro de formulário dentro do <dialog> fica no próprio diálogo (§7). -->
                    <Alerta tom="erro" papel="alert">{erro}</Alerta>
                {/if}
                <fieldset class="gs-acesso-bloco">
                    <legend class="gs-acesso-legenda">
                        <span class="gs-acesso-numero" aria-hidden="true">2</span> Conteúdo do aviso
                    </legend>
                    <!-- Quem vê o aviso no painel Avisos: primeira escolha do conteúdo. -->
                    <p class="sys-label" id="gs-pub-perfis-rotulo">Visível para</p>
                    <div class="gs-campos" role="group" aria-labelledby="gs-pub-perfis-rotulo">
                        {#each PERFIS_PUBLICACAO as opcao (opcao.valor)}
                            <label>
                                <input type="checkbox" class="sys-caixa-selecao"
                                    checked={perfis.includes(opcao.valor)}
                                    onchange={() => alternarPerfil(opcao.valor)} />
                                {opcao.rotulo}
                            </label>
                        {/each}
                    </div>

                <p class="gs-pub-template"><code>{modalidade.template}</code></p>

                {#if slots.some((slot) => !ehLista(slot))}
                    <div class="gs-pub-campos">
                        {#each slots.filter((slot) => !ehLista(slot)) as slot (slot.token)}
                            <div class="gs-pub-campo">
                                {#if slot.tipo === 'data'}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <input id={`gs-pub-campo-${slot.token}`} class="sys-campo" type="date"
                                        required bind:value={textos[slot.token]} />
                                {:else}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <textarea id={`gs-pub-campo-${slot.token}`} class="sys-area-texto" rows="3"
                                        required bind:value={textos[slot.token]}></textarea>
                                {/if}
                            </div>
                        {/each}
                    </div>
                {/if}

                {#if slotsLista.length > 0}
                    <div class="gs-pub-linhas">
                        <p class="sys-label" id="gs-pub-linhas-rotulo">Linhas do aviso *</p>
                        <div class="overflow-x-auto">
                            <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-labelledby="gs-pub-linhas-rotulo">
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

                <!-- Check-list no mesmo card do conteúdo, separado por uma linha. -->
                <section class="gs-pub-checklist" aria-labelledby="gs-pub-checklist-titulo">
                    <p class="gs-acesso-fluxo-titulo" id="gs-pub-checklist-titulo">Check-list</p>
                    <!-- Herdada da modalidade de aviso: somente leitura (§11). -->
                    {#if checklistHerdada.itens.length > 0}
                        <fieldset class="gs-fluxo">
                            <legend>Check-list herdada{checklistHerdada.nome ? ` “${checklistHerdada.nome}”` : ''}</legend>
                            <ul class="gs-fluxo-lista">
                                {#each checklistHerdada.itens as item (item.ordem)}
                                    <li>{item.ordem}. {item.texto}</li>
                                {/each}
                            </ul>
                        </fieldset>
                    {:else}
                        <p class="sys-muted">A modalidade de aviso escolhida não tem check-list.</p>
                    {/if}
                </section>

                </fieldset>

            <!-- As ações só aparecem com a modalidade escolhida: sem ela não há
                 o que limpar nem encaminhar. -->
            <div class="sys-dialogo-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno"
                        onclick={() => { fecharAviso(); aoCancelar(); }}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando} aria-busy={salvando}>
                    {registro ? 'Salvar alterações' : 'Encaminhar aviso'}
                </button>
            </div>
            </div>
            </dialog>
            {/if}
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={registro ? 'Salvar aviso' : 'Encaminhar aviso'}
    mensagem={registro
        ? `Salvar as alterações do aviso "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`
        : `Registrar o aviso da modalidade "${modalidade?.title || modalidade?.name || ''}" e encaminhá-la à caixa de entrada do responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={registro ? 'Salvar' : 'Encaminhar'}
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-pub-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Aviso_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>


