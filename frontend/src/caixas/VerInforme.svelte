<script lang="ts">
    /**
     * Informe da Caixa num diálogo só — o **Ver informe** (§11).
     *
     * Reúne o que antes eram dois botões e dois modais:
     * - os **campos do acompanhante do fluxo** (informe "Fora do fluxo"), que só
     *   aparecem para quem preenche (`podePreencher`);
     * - a **check-list** do informe, em tabela, com a marcação de cada participante;
     * - a **troca de informações** com o analista (`lib/InformacoesInforme.svelte`).
     *
     * Modal central no padrão único das caixas de diálogo (§6): cabeçalho na faixa
     * escura, corpo e rodapé. Esc e Fechar saem; a Caixa devolve o foco ao botão
     * que abriu (§17).
     */
    import { onMount, tick } from 'svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import ChecklistInforme from '../lib/ChecklistInforme.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import InformacoesInforme from '../lib/InformacoesInforme.svelte';
    import SeletorAnexo from '../gestao/SeletorAnexo.svelte';
    import SeletorCurricular, { valorCurricular } from '../lib/SeletorCurricular.svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ItemChecklistInforme, RegistroLegenda, TipoCampoInforme } from '../lib/types';

    type Campo = {
        ordem: number;
        coluna?: string;
        nome: string;
        tipo: TipoCampoInforme;
        /** Categoria herdada pelo campo de legenda (0 = todas as categorias de informe). */
        categoriaid?: number;
        valor: string;
        curricular?: { unidadeids: number[]; ementaids: number[]; conteudoids: number[] };
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    };

    let {
        config,
        informeid,
        nome,
        podePreencher = false,
        aoFechar,
        aoReenviar,
        aoAtualizar,
        aoCamposSalvos,
        aoErro,
    }: {
        config: ConfigApp;
        informeid: number;
        /** Título do informe, mostrado no cabeçalho do diálogo. */
        nome: string;
        /** Mostra os campos que o acompanhante do fluxo preenche. */
        podePreencher?: boolean;
        aoFechar: () => void | Promise<void>;
        /** Chamado depois do reenvio das informações, para a Caixa recarregar. */
        aoReenviar: () => void | Promise<void>;
        /** Chamado depois de cada marcação de check-list gravada. */
        aoAtualizar?: () => void | Promise<void>;
        /** Chamado depois de gravar os campos do acompanhante. */
        aoCamposSalvos?: () => void | Promise<void>;
        aoErro?: (mensagem: string) => void;
    } = $props();

    let dialogo: HTMLDialogElement | undefined = $state();

    // Campos do acompanhante do fluxo (§11): só carregam quando ele preenche.
    let campos = $state<Campo[]>([]);
    // Opções do campo do tipo `legenda`: as legendas marcadas para o serviço Informe (§16).
    let legendas = $state<RegistroLegenda[]>([]);
    // Rascunho de cada campo de upload (chave campo-N → draftitemid).
    let drafts = $state<Record<string, number>>({});
    let remover = $state<string[]>([]);
    let carregandoCampos = $state(false);
    let salvandoCampos = $state(false);
    let erroCampos = $state('');
    let confirmarCampos = $state(false);

    // Check-list do snapshot: o informe pode ter sido encaminhado sem itens.
    let itens = $state<ItemChecklistInforme[]>([]);
    let podemarcar = $state(false);
    let carregandoChecklist = $state(true);
    let erroChecklist = $state('');

    let colunas = $derived([...new Set(campos.map((campo) => campo.coluna ?? ''))]);

    /** Legendas da categoria herdada pelo campo (0 = todas as de informe). */
    function legendasDoCampo(campo: Campo): RegistroLegenda[] {
        const categoriaid = Number(campo.categoriaid ?? 0);
        return categoriaid > 0
            ? legendas.filter((legenda) => Number(legenda.categoriaid ?? 0) === categoriaid)
            : legendas.filter((legenda) => !legenda.categoriarestrita);
    }

    async function carregarCampos(): Promise<void> {
        carregandoCampos = true;
        const [r, l] = await Promise.all([
            operationApi<{ campos: Campo[] }>(config.apiUrl, config.sesskey,
                'informe_campos_acompanhante', { id: informeid }),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'informe' }),
        ]);
        carregandoCampos = false;
        if (l.ok) {
            legendas = l.registros;
        }
        if (!r.ok) {
            erroCampos = r.error;
            return;
        }
        // O campo curricular abre pelos ids do snapshot (o `valor` gravado é o texto legível).
        campos = r.campos.map((campo) => (campo.tipo === 'curricular' && campo.curricular
            ? { ...campo, valor: valorCurricular(campo.curricular.unidadeids, campo.curricular.ementaids, campo.curricular.conteudoids) }
            : campo));
        // `bind:draftitemid` não aceita `undefined` em prop com valor padrão.
        const mapa: Record<string, number> = {};
        for (const campo of campos) {
            if (campo.tipo === 'arquivo') {
                mapa[`campo-${campo.ordem}`] = 0;
            }
        }
        drafts = mapa;
        remover = [];
    }

    async function carregarChecklist(): Promise<void> {
        carregandoChecklist = true;
        const r = await operationApi<{ checklist: ItemChecklistInforme[]; podemarcar: boolean }>(
            config.apiUrl, config.sesskey, 'checklist_obter', { id: informeid });
        carregandoChecklist = false;
        if (!r.ok) {
            erroChecklist = r.error;
            return;
        }
        itens = r.checklist;
        podemarcar = r.podemarcar === true;
    }

    function arquivoAtual(campo: Campo): { nome: string; url: string } | null {
        return campo.arquivo ?? null;
    }

    function alternarRemocao(campo: Campo): void {
        const chave = `campo-${campo.ordem}`;
        remover = remover.includes(chave) ? remover.filter((item) => item !== chave) : [...remover, chave];
    }

    async function fechar(): Promise<void> {
        if (dialogo?.open) {
            dialogo.close();
        }
        await tick();
        await aoFechar();
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erroCampos = '';
        confirmarCampos = true;
    }

    async function salvarCampos(): Promise<void> {
        confirmarCampos = false;
        salvandoCampos = true;
        erroCampos = '';
        const r = await operationApi(config.apiUrl, config.sesskey,
            'informe_campos_acompanhante_salvar', {
                id: informeid,
                campos: campos.map((campo) => ({
                    ordem: campo.ordem,
                    nome: campo.nome,
                    valor: campo.valor,
                })),
                arquivoscampos: Object.fromEntries(campos
                    .filter((campo) => campo.tipo === 'arquivo' && (drafts[`campo-${campo.ordem}`] ?? 0) > 0)
                    .map((campo) => [`campo-${campo.ordem}`, drafts[`campo-${campo.ordem}`]])),
                removerarquivoscampos: remover,
            });
        salvandoCampos = false;
        if (!r.ok) {
            erroCampos = r.error;
            return;
        }
        await aoCamposSalvos?.();
    }

    onMount(async () => {
        await Promise.all([podePreencher ? carregarCampos() : Promise.resolve(), carregarChecklist()]);
        await tick();
        dialogo?.showModal();
    });
</script>

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-ver-informe" aria-labelledby="gs-ver-informe-titulo"
    oncancel={(evento) => {
        evento.preventDefault();
        void fechar();
    }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-ver-informe-titulo">Ver formulário</h2>
            <p class="sys-muted">{nome}</p>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={fechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo">
        {#if podePreencher}
            <section aria-labelledby="gs-vi-campos">
                <h4 id="gs-vi-campos" class="sys-cartao-titulo">Campos do acompanhante</h4>
                {#if carregandoCampos}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os campos…</p>
                {:else}
                    {#if erroCampos}
                        <Alerta tom="erro" papel="alert">{erroCampos}</Alerta>
                    {/if}
                    <form class="gs-campos" onsubmit={pedirConfirmacao}>
                        <p class="sys-muted">
                            Estes campos são de responsabilidade de quem acompanha o fluxo. Os campos de
                            quem encaminhou o formulário continuam com ele.
                        </p>
                        {#each colunas as coluna, indiceColuna (coluna)}
                            <p class="gs-acesso-fluxo-titulo">{coluna || (colunas.length > 1 ? `Coluna ${indiceColuna + 1}` : 'Campos do formulário')}</p>
                            {#each campos.filter((campo) => (campo.coluna ?? '') === coluna) as campo (campo.ordem)}
                                {#if campo.tipo === 'arquivo'}
                                    <SeletorAnexo {config} rotulo={campo.nome}
                                        dica="PDF, DOC, DOCX, ODT, JPG ou PNG, até 10 MB."
                                        bind:draftitemid={drafts[`campo-${campo.ordem}`]}
                                        aoErro={(mensagem) => (erroCampos = mensagem)} aoEscolher={() => (erroCampos = '')} />
                                    {#if arquivoAtual(campo)}
                                        {@const atual = arquivoAtual(campo)!}
                                        <p class="gs-arquivo-ok">
                                            <span class="sys-etiqueta sys-etiqueta-sucesso">Anexado</span>
                                            <a href={atual.url}>{atual.nome}</a>
                                            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                                onclick={() => alternarRemocao(campo)}>
                                                {remover.includes(`campo-${campo.ordem}`) ? 'Manter arquivo' : 'Remover'}
                                            </button>
                                        </p>
                                    {/if}
                                {:else if campo.tipo === 'curricular'}
                                    <SeletorCurricular {config} rotulo={campo.nome} bind:valor={campo.valor} />
                                {:else}
                                    <label class="sys-label" for={`gs-vi-campo-${campo.ordem}`}>{campo.nome}</label>
                                    {#if campo.tipo === 'texto'}
                                        <textarea id={`gs-vi-campo-${campo.ordem}`} class="sys-area-texto" rows="4"
                                            bind:value={campo.valor}></textarea>
                                    {:else if campo.tipo === 'numero'}
                                        <input id={`gs-vi-campo-${campo.ordem}`} class="sys-campo" type="number" step="any"
                                            bind:value={campo.valor} />
                                    {:else if campo.tipo === 'data'}
                                        <input id={`gs-vi-campo-${campo.ordem}`} class="sys-campo" type="date"
                                            bind:value={campo.valor} />
                                    {:else if campo.tipo === 'legenda'}
                                        {#if legendasDoCampo(campo).length === 0}
                                            <p class="sys-muted">Nenhuma legenda nesta modalidade de legenda.</p>
                                        {:else}
                                            <select id={`gs-vi-campo-${campo.ordem}`} class="sys-selecao" bind:value={campo.valor}>
                                                <option value="" disabled>Selecione a legenda…</option>
                                                {#if campo.valor && !legendasDoCampo(campo).some((legenda) => legenda.title === campo.valor)}
                                                    <option value={campo.valor}>{campo.valor}</option>
                                                {/if}
                                                {#each legendasDoCampo(campo) as legenda (legenda.id)}
                                                    <option value={legenda.title}>{legenda.title}{legenda.sigla ? ` — ${legenda.sigla}` : ''}</option>
                                                {/each}
                                            </select>
                                        {/if}
                                    {:else}
                                        <input id={`gs-vi-campo-${campo.ordem}`} class="sys-campo" type="text" maxlength="255"
                                            bind:value={campo.valor} />
                                    {/if}
                                {/if}
                            {/each}
                        {/each}

                        <div class="gs-vi-acoes">
                            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvandoCampos}
                                aria-busy={salvandoCampos}>
                                Salvar campos
                            </button>
                        </div>
                    </form>

                    <DialogoConfirmacao
                        aberto={confirmarCampos}
                        titulo="Salvar campos do formulário"
                        mensagem={`Gravar os campos de responsabilidade do usuário fora do fluxo no formulário "${nome}"? A ação será registrada no histórico de auditoria.`}
                        textoConfirmar="Salvar"
                        aoConfirmar={salvarCampos}
                        aoCancelar={() => (confirmarCampos = false)}
                    />
                {/if}
            </section>
        {/if}

        <section aria-labelledby="gs-vi-checklist">
            <h4 id="gs-vi-checklist" class="sys-cartao-titulo">Check-list</h4>
            {#if carregandoChecklist}
                <p class="sys-muted" role="status" aria-busy="true">Carregando a check-list…</p>
            {:else if erroChecklist}
                <Alerta tom="erro" papel="alert">{erroChecklist}</Alerta>
            {:else if itens.length === 0}
                <p class="sys-muted">Este formulário foi encaminhado sem check-list.</p>
            {:else}
                {#if !podemarcar}
                    <Alerta tom="info" papel="status">
                        A check-list deste formulário está só para consulta.
                    </Alerta>
                {/if}
                <ChecklistInforme {config} enqueteid={informeid} {itens} podeMarcar={podemarcar} tabela
                    aoErro={(mensagem) => (erroChecklist = mensagem)}
                    aoAtualizar={async (novos) => {
                        erroChecklist = '';
                        itens = novos;
                        await aoAtualizar?.();
                    }} />
            {/if}
        </section>

        <section aria-labelledby="gs-vi-informacoes">
            <h4 id="gs-vi-informacoes" class="sys-cartao-titulo">Informações</h4>
            <InformacoesInforme {config} {informeid} aoReenviar={aoReenviar} aoErro={aoErro ?? null} />
        </section>

        <div class="sys-dialogo-rodape">
            <button type="button" class="sys-botao sys-botao-contorno" onclick={fechar}>Fechar</button>
        </div>
    </div>
</dialog>

<style>
    .gs-ver-informe {
        width: min(960px, calc(100vw - 2rem));
        max-height: calc(100vh - 3rem);
        overflow-y: auto;
    }
    .gs-vi-acoes {
        display: flex;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.25rem;
    }
</style>
