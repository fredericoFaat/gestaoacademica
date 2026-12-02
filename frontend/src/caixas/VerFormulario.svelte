<script lang="ts">
    /**
     * Formulário da Caixa num diálogo só — o **Ver formulário** (§11).
     *
     * Reúne o que antes eram dois botões e dois modais:
     * - os **campos do acompanhante do fluxo** (formulário "Fora do fluxo"), que só
     *   aparecem para quem preenche (`podePreencher`);
     * - a **check-list** do formulário, em tabela, com a marcação de cada participante;
     * - a **troca de informações** com o analista (`lib/InformacoesInforme.svelte`).
     *
     * No código do plugin o formulário ainda se chama *informe* (§11): ficam com o
     * nome antigo só o que é compartilhado com outras telas ou com o servidor — as
     * ações da API (`informe_*`), o uso `informe` das legendas, os tipos e os
     * componentes de `lib/` (`ChecklistInforme`, `InformacoesInforme`).
     *
     * Modal central no padrão do formato de curso Moderno (`gs-md-*` do tema, o
     * desenho do Novo grupo e dos modais de Analisar/Arquivar): cabeçalho
     * azul-marinho com a área, o Título, as contagens e o Fechar; à esquerda a
     * coluna cinza com os dados do formulário e o último parecer; à direita as abas
     * Check-list, Campos do formulário, Reenvios e Pareceres e os indicadores; no
     * rodapé Fechar e, para o acompanhante, Salvar campos. Esc e Fechar saem; a
     * Caixa devolve o foco ao botão que abriu (§17).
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
    import type { CampoInforme, ItemChecklistInforme, RegistroLegenda, TipoCampoInforme } from '../lib/types';
    import { SEM_DATA, dataHora } from '../lib/datas';
    import SeloNovo from '../lib/SeloNovo.svelte';
    import { ehNovo, type VistoAnterior } from '../lib/novidades';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import {
        ChartPieOutline, ClipboardCheckOutline, ClockOutline, CloseOutline, FileLinesOutline,
        MessagesOutline, PaperClipOutline, RefreshOutline, UserOutline, UsersOutline,
    } from 'flowbite-svelte-icons';

    /** Dados do registro para o topo do modal, de `caixa_historico` (§11). */
    type DadosRegistro = {
        enquete: {
            criadopor?: string;
            timecreated?: number;
            informemodalidadetextonome?: string;
            semfluxo?: boolean;
            acompanhante?: string;
        };
        etapaatual?: { ordem: number; tipo: string; usuario?: string } | null;
        arquivo?: { nome: string; url: string } | null;
        informecampos?: CampoInforme[];
        /** Tipo da modalidade do formulário: na Enquete os campos são as perguntas. */
        natureza?: 'formulario' | 'enquete' | '';
        /** Período de resposta da Enquete (0 = sem período). */
        datainicio?: number;
        datafim?: number;
        /** O que o usuário já tinha visto antes desta abertura (selo "Nova", §11). */
        vistoanterior?: VistoAnterior;
    };

    type Campo = {
        ordem: number;
        coluna?: string;
        nome: string;
        tipo: TipoCampoInforme;
        /** Categoria herdada pelo campo de legenda (0 = todas as categorias de formulário). */
        categoriaid?: number;
        /** Legenda de seleção múltipla: o `valor` vira o JSON dos títulos na edição. */
        multipla?: boolean;
        valores?: string[];
        valor: string;
        /** Alternativas da pergunta de escolha (modalidade do tipo Enquete). */
        alternativas?: string[];
        curricular?: { unidadeids: number[]; ementaids: number[]; conteudoids: number[] };
        arquivo?: { nome: string; tamanho: number; url: string } | null;
    };

    let {
        config,
        formularioid,
        nome,
        titulo = 'Ver formulário',
        podePreencher = false,
        aoFechar,
        aoReenviar,
        aoAtualizar,
        aoCamposSalvos,
        aoErro,
    }: {
        config: ConfigApp;
        formularioid: number;
        /** Título do formulário, mostrado no cabeçalho do diálogo. */
        nome: string;
        /** Título do diálogo: o mesmo rótulo do botão que o abriu (Verificar fora do fluxo). */
        titulo?: string;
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
    // Opções do campo do tipo `legenda`: as legendas marcadas para o serviço Formulário (§16).
    let legendas = $state<RegistroLegenda[]>([]);
    // Rascunho de cada campo de upload (chave campo-N → draftitemid).
    let drafts = $state<Record<string, number>>({});
    let remover = $state<string[]>([]);
    let carregandoCampos = $state(false);
    let salvandoCampos = $state(false);
    let erroCampos = $state('');
    let confirmarCampos = $state(false);

    // Check-list do snapshot: o formulário pode ter sido encaminhado sem itens.
    let itens = $state<ItemChecklistInforme[]>([]);
    let podemarcar = $state(false);
    // Pareceres das análises, mostrados logo após a check-list (vêm com ela).
    let pareceres = $state<{ usuario: string; parecer: string; timemodified: number }[]>([]);
    let carregandoChecklist = $state(true);
    let erroChecklist = $state('');

    // Topo do modal no padrão da Análise: remetente, modalidade, etapa e campos.
    let dados = $state<DadosRegistro | null>(null);
    let erroDados = $state('');
    // Campos do formulário no fim do modal, por quem preenche: os de quem
    // encaminhou (somente leitura) e, abaixo, os do acompanhante (editáveis para
    // ele, somente leitura para os demais). As informações acrescentadas por
    // reenvio entram em `informecampos` sem `preenchidopor` e ficam de fora: elas
    // já aparecem no bloco Informações.
    let camposEncaminhador = $derived((dados?.informecampos ?? [])
        .filter((campo) => (campo.responsavel ?? 'encaminhador') === 'encaminhador' && !!campo.preenchidopor));
    let camposAcompanhanteLeitura = $derived((dados?.informecampos ?? [])
        .filter((campo) => campo.responsavel === 'acompanhante'));
    // Formulário do tipo Enquete: cada destinatário responde pelo Responder da
    // Caixa (o modal de resposta de enquete) e as respostas ficam na Análise; aqui
    // os campos das perguntas não aparecem.
    let ehEnquete = $derived(dados?.natureza === 'enquete');

    /**
     * Grade das colunas da modalidade, como no modal de Novo formulário: uma
     * coluna = um card, com os campos de quem encaminhou (somente leitura) e, em
     * seguida, os do acompanhante (editáveis para ele, somente leitura para os
     * demais). A ordem das colunas é a do snapshot.
     */
    let gradeCampos = $derived.by(() => {
        if (ehEnquete) return [];
        const acpLeitura = podePreencher ? [] : camposAcompanhanteLeitura;
        const acpEdicao = podePreencher ? campos : [];
        const chaves: string[] = [];
        for (const coluna of [
            ...camposEncaminhador.map((campo) => campo.coluna ?? ''),
            ...acpLeitura.map((campo) => campo.coluna ?? ''),
            ...acpEdicao.map((campo) => campo.coluna ?? ''),
        ]) {
            if (!chaves.includes(coluna)) chaves.push(coluna);
        }
        return chaves.map((coluna, indice) => {
            const encaminhador = camposEncaminhador.filter((campo) => (campo.coluna ?? '') === coluna);
            const leitura = acpLeitura.filter((campo) => (campo.coluna ?? '') === coluna);
            const edicao = acpEdicao.filter((campo) => (campo.coluna ?? '') === coluna);
            return {
                coluna,
                titulo: coluna || (chaves.length > 1 ? `Coluna ${indice + 1}` : 'Campos do formulário'),
                encaminhador,
                leitura,
                edicao,
                // A coluna só do acompanhante ganha o ícone de retorno, como no Novo.
                doAcompanhante: encaminhador.length === 0 && (leitura.length + edicao.length) > 0,
            };
        });
    });

    // Abas do modal (padrão de tablist, §17). Quem preenche os campos do fluxo abre
    // neles; os demais, na check-list.
    type AbaVf = 'checklist' | 'campos' | 'reenvios' | 'pareceres';
    // Vazio = a aba padrão: os campos para quem os preenche, senão a check-list.
    let abaEscolhida = $state<AbaVf | ''>('');
    let botoesAba = $state<HTMLButtonElement[]>([]);
    let temCampos = $derived(gradeCampos.length > 0 || (podePreencher && carregandoCampos));
    let reenviosContagem = $derived((dados?.informecampos ?? []).filter((campo) => !!campo.reenvioid).length);
    let cumpridosChecklist = $derived(itens.filter((item) => item.cumprido).length);
    let percentualChecklist = $derived(itens.length > 0 ? Math.round((cumpridosChecklist / itens.length) * 100) : null);
    let abas = $derived.by((): { valor: AbaVf; rotulo: string }[] => [
        { valor: 'checklist', rotulo: `Check-list${itens.length ? ` (${cumpridosChecklist}/${itens.length})` : ''}` },
        ...(temCampos ? [{ valor: 'campos' as AbaVf, rotulo: 'Campos do formulário' }] : []),
        { valor: 'reenvios', rotulo: `Reenvios (${reenviosContagem})` },
        { valor: 'pareceres', rotulo: `Pareceres (${pareceres.length})` },
    ]);
    let abaPadrao = $derived<AbaVf>(podePreencher && temCampos ? 'campos' : 'checklist');
    let aba = $derived<AbaVf>(abas.some((item) => item.valor === abaEscolhida)
        ? abaEscolhida as AbaVf
        : (abas.some((item) => item.valor === abaPadrao) ? abaPadrao : abas[0].valor));

    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = abas.length;
        let proximo = -1;
        if (evento.key === 'ArrowRight') proximo = (indice + 1) % total;
        else if (evento.key === 'ArrowLeft') proximo = (indice - 1 + total) % total;
        else if (evento.key === 'Home') proximo = 0;
        else if (evento.key === 'End') proximo = total - 1;
        if (proximo < 0) return;
        evento.preventDefault();
        abaEscolhida = abas[proximo].valor;
        await tick();
        botoesAba[proximo]?.focus();
    }

    /** Salvar campos do rodapé: leva à aba dos campos (o form mora nela) e envia. */
    async function enviarCampos(): Promise<void> {
        abaEscolhida = 'campos';
        await tick();
        (document.getElementById('gs-vf-form') as HTMLFormElement | null)?.requestSubmit();
    }

    async function carregarDados(): Promise<void> {
        const r = await operationApi<DadosRegistro>(config.apiUrl, config.sesskey,
            'caixa_historico', { enqueteid: formularioid });
        if (!r.ok) {
            erroDados = r.error;
            return;
        }
        dados = r;
    }

    function rotuloEtapa(etapa: DadosRegistro['etapaatual']): string {
        if (!etapa) {
            return 'Fluxo encerrado';
        }
        const tipo = etapa.tipo === 'arquivamento' ? 'Arquivamento' : 'Análise';
        return `${etapa.ordem}. ${tipo}${etapa.usuario ? ` — ${etapa.usuario}` : ''}`;
    }

    /** Legendas da categoria herdada pelo campo (0 = todas as de formulário). */
    /** Títulos escolhidos no campo de legenda múltipla (o `valor` é o JSON da lista). */
    function titulosDoCampo(campo: Campo): string[] {
        try {
            const lista = JSON.parse(campo.valor || '[]');
            return Array.isArray(lista) ? lista.map(String) : [];
        } catch {
            return campo.valor ? [campo.valor] : [];
        }
    }

    function idsLegendas(campo: Campo): number[] {
        const titulos = titulosDoCampo(campo);
        return legendasDoCampo(campo).filter((legenda) => titulos.includes(legenda.title)).map((legenda) => Number(legenda.id));
    }

    function definirLegendas(campo: Campo, ids: number[]): void {
        campo.valor = JSON.stringify(legendasDoCampo(campo)
            .filter((legenda) => ids.some((id) => Number(id) === Number(legenda.id)))
            .map((legenda) => legenda.title));
    }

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
                'informe_campos_acompanhante', { id: formularioid }),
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
        // A legenda múltipla abre pelos títulos do snapshot (o `valor` gravado é "A, B").
        campos = r.campos.map((campo) => (campo.tipo === 'curricular' && campo.curricular
            ? { ...campo, valor: valorCurricular(campo.curricular.unidadeids, campo.curricular.ementaids, campo.curricular.conteudoids) }
            : campo.tipo === 'legenda' && campo.multipla
                ? { ...campo, valor: JSON.stringify(campo.valores ?? []) }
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
        const r = await operationApi<{ checklist: ItemChecklistInforme[]; podemarcar: boolean;
            pareceres?: { usuario: string; parecer: string; timemodified: number }[] }>(
            config.apiUrl, config.sesskey, 'checklist_obter', { id: formularioid });
        carregandoChecklist = false;
        if (!r.ok) {
            erroChecklist = r.error;
            return;
        }
        itens = r.checklist;
        podemarcar = r.podemarcar === true;
        pareceres = r.pareceres ?? [];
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
                id: formularioid,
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
        // O modal abre logo (top layer, à frente de tudo) e carrega por dentro, com
        // os "Carregando…" de cada bloco. Abrir só depois das leituras deixava o
        // <dialog> visível fora da top layer enquanto carregava (ver o CSS abaixo).
        await tick();
        dialogo?.showModal();
        await Promise.all([carregarDados(), podePreencher ? carregarCampos() : Promise.resolve(), carregarChecklist()]);
    });
</script>

{#snippet campoLeitura(campo: CampoInforme, prefixo: string)}
    <div class="gs-vf-campo">
        <label class="sys-label" for={`gs-vf-${prefixo}-${campo.ordem}`}>
            {campo.nome}{#if campo.preenchidopor}<span class="sys-muted"> · preenchido por {campo.preenchidopor}</span>{/if}{#if ehNovo(campo, dados?.vistoanterior)} <SeloNovo />{/if}
        </label>
        {#if campo.tipo === 'arquivo'}
            <p id={`gs-vf-${prefixo}-${campo.ordem}`} class="gs-vf-arquivo">
                {#if campo.arquivo}
                    <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>Abrir {campo.arquivo.nome}</a>
                {:else}
                    <span class="sys-muted">Nenhum arquivo enviado.</span>
                {/if}
            </p>
        {:else if campo.tipo === 'rotulo'}
            <p id={`gs-vf-${prefixo}-${campo.ordem}`} class="sys-muted">Texto de apoio.</p>
        {:else if campo.tipo === 'texto' || campo.tipo === 'curricular'}
            <textarea id={`gs-vf-${prefixo}-${campo.ordem}`} class="sys-area-texto" rows="3" readonly
                value={campo.valor || ''} placeholder={SEM_DATA}></textarea>
        {:else}
            <input id={`gs-vf-${prefixo}-${campo.ordem}`} class="sys-campo"
                type={campo.tipo === 'data' ? 'date' : 'text'} readonly
                value={campo.valor || ''} placeholder={SEM_DATA} />
        {/if}
    </div>
{/snippet}

{#snippet campoEdicao(campo: Campo)}
    <div class="gs-vf-campo">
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
    {:else if campo.tipo === 'rotulo'}
        <!-- Texto de apoio da modalidade do tipo Enquete: não pede resposta. -->
        <p class="gs-vf-rotulo">{campo.nome}</p>
    {:else if campo.tipo === 'alternativas5' || campo.tipo === 'escala10' || campo.tipo === 'likert5'}
        <!-- Pergunta de escolha única da modalidade do tipo Enquete. -->
        <fieldset class="gs-vf-escolha" class:gs-vf-escala={campo.tipo === 'escala10'}>
            <legend class="sys-label">{campo.nome}</legend>
            {#each campo.alternativas ?? [] as alternativa, j (j)}
                <label class="gs-vf-escolha-opcao">
                    <!-- bind:group não vale em parâmetro de snippet: marca pelo valor. -->
                    <input type="radio" name={`gs-vf-campo-${campo.ordem}`} value={alternativa}
                        checked={campo.valor === alternativa}
                        onchange={() => (campo.valor = alternativa)} />
                    {alternativa}
                </label>
            {/each}
        </fieldset>
    {:else}
        <label class="sys-label" for={`gs-vf-campo-${campo.ordem}`}>{campo.nome}</label>
        {#if campo.tipo === 'texto'}
            <textarea id={`gs-vf-campo-${campo.ordem}`} class="sys-area-texto" rows="4"
                bind:value={campo.valor}></textarea>
        {:else if campo.tipo === 'numero'}
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="number" step="any"
                bind:value={campo.valor} />
        {:else if campo.tipo === 'data'}
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="date"
                bind:value={campo.valor} />
        {:else if campo.tipo === 'legenda'}
            {#if legendasDoCampo(campo).length === 0}
                <p class="sys-muted">Nenhuma legenda nesta modalidade de legenda.</p>
            {:else if campo.multipla}
                <MultiSelect rotulo={`${campo.nome} — legendas escolhidas (${titulosDoCampo(campo).length})`}
                    opcoes={legendasDoCampo(campo).map((legenda) => ({
                        id: Number(legenda.id),
                        nome: `${legenda.title}${legenda.sigla ? ` — ${legenda.sigla}` : ''}`,
                    }))}
                    bind:selecionados={() => idsLegendas(campo), (ids) => definirLegendas(campo, ids)}
                    textoVazio="Nenhuma legenda nesta modalidade de legenda." />
            {:else}
                <select id={`gs-vf-campo-${campo.ordem}`} class="sys-selecao" bind:value={campo.valor}>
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
            <input id={`gs-vf-campo-${campo.ordem}`} class="sys-campo" type="text" maxlength="255"
                bind:value={campo.valor} />
        {/if}
    {/if}
    </div>
{/snippet}

{#snippet gradeColunas()}
    <div class="gs-fm-colunas gs-vf-colunas">
        {#each gradeCampos as grupo, indice (grupo.coluna)}
            <section class="gs-fm-coluna" aria-labelledby={`gs-vf-coluna-${indice}`}>
                <h4 class="gs-fm-coluna-cabecalho" id={`gs-vf-coluna-${indice}`}>
                    <span class="gs-fm-coluna-icone" aria-hidden="true">
                        {#if grupo.doAcompanhante}<RefreshOutline />{:else}<FileLinesOutline />{/if}
                    </span>
                    {grupo.titulo}
                </h4>
                <div class="gs-fm-coluna-corpo">
                    {#each grupo.encaminhador as campo (campo.ordem)}
                        {@render campoLeitura(campo, 'enc')}
                    {/each}
                    {#each grupo.leitura as campo (campo.ordem)}
                        <p class="sys-muted">Preenchido pelo usuário que acompanha o fluxo.</p>
                        {@render campoLeitura(campo, 'acp')}
                    {/each}
                    {#each grupo.edicao as campo (campo.ordem)}
                        {@render campoEdicao(campo)}
                    {/each}
                </div>
            </section>
        {/each}
    </div>
{/snippet}

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-ver-formulario" aria-labelledby="gs-ver-formulario-titulo"
    tabindex="-1"
    oncancel={(evento) => {
        evento.preventDefault();
        void fechar();
    }}>
    <div class="gs-md gs-vf-md">
        <header class="gs-md-cabecalho">
            <span class="gs-md-cabecalho-icone" aria-hidden="true"><IconeInforme /></span>
            <div class="gs-md-cabecalho-texto">
                <span class="gs-md-sobrelinha">{titulo}{dados?.enquete.informemodalidadetextonome
                    ? ` · ${dados.enquete.informemodalidadetextonome}` : ' · Formulário'}</span>
                <h2 id="gs-ver-formulario-titulo" class="gs-vf-titulo">{nome}</h2>
            </div>
            <span class="gs-md-contagens">
                {#if itens.length > 0}
                    <span class="gs-md-contagem">{cumpridosChecklist}/{itens.length} check-list</span>
                {/if}
                <span class="gs-md-contagem">{pareceres.length} parecer(es)</span>
            </span>
            <button type="button" class="gs-md-voltar" onclick={fechar}><CloseOutline /> Fechar</button>
        </header>

        <div class="gs-md-corpo gs-vf-corpo">
            <aside class="gs-md-lateral" aria-labelledby="gs-vf-dados">
                <h3 class="gs-md-secao" id="gs-vf-dados">Dados do formulário</h3>
                {#if percentualChecklist !== null}
                    <div class="gs-md-preenchimento">
                        <span>Check-list cumprida</span>
                        <span class="gs-md-preenchimento-linha">
                            <span class="gs-md-progresso" role="progressbar" aria-label="Check-list cumprida"
                                aria-valuemin={0} aria-valuemax={100} aria-valuenow={percentualChecklist}>
                                <span class="gs-md-progresso-barra" style:width={`${percentualChecklist}%`}></span>
                            </span>
                            <span class="gs-md-progresso-texto">{percentualChecklist}%</span>
                        </span>
                    </div>
                {/if}
                {#if erroDados}
                    <Alerta tom="erro" papel="alert">{erroDados}</Alerta>
                {:else if !dados}
                    <p class="gs-md-vazio" role="status" aria-busy="true">Carregando o formulário…</p>
                {:else}
                    <ul class="gs-md-vinculos">
                        <li class="gs-md-vinculo">
                            <span class="gs-md-vinculo-icone" aria-hidden="true"><UserOutline /></span>
                            <span class="gs-md-vinculo-nome">
                                <span class="gs-vf-rotulo-dado">Encaminhado por</span>
                                {dados.enquete.criadopor || SEM_DATA}
                                <span class="gs-vf-nota">{dados.enquete.timecreated ? dataHora(dados.enquete.timecreated) : SEM_DATA}</span>
                            </span>
                        </li>
                        <li class="gs-md-vinculo">
                            <span class="gs-md-vinculo-icone" aria-hidden="true"><FileLinesOutline /></span>
                            <span class="gs-md-vinculo-nome">
                                <span class="gs-vf-rotulo-dado">Modalidade de formulário</span>
                                {dados.enquete.informemodalidadetextonome || SEM_DATA}
                            </span>
                        </li>
                        {#if dados.enquete.semfluxo}
                            <li class="gs-md-vinculo">
                                <span class="gs-md-vinculo-icone" aria-hidden="true"><UsersOutline /></span>
                                <span class="gs-md-vinculo-nome">
                                    <span class="gs-vf-rotulo-dado">Acompanhado por</span>
                                    {dados.enquete.acompanhante || SEM_DATA}
                                </span>
                            </li>
                        {/if}
                        <li class="gs-md-vinculo">
                            <span class="gs-md-vinculo-icone" aria-hidden="true"><ClockOutline /></span>
                            <span class="gs-md-vinculo-nome">
                                <span class="gs-vf-rotulo-dado">Etapa atual</span>
                                {rotuloEtapa(dados.etapaatual)}
                            </span>
                        </li>
                        {#if dados.arquivo}
                            <li class="gs-md-vinculo">
                                <span class="gs-md-vinculo-icone" aria-hidden="true"><PaperClipOutline /></span>
                                <span class="gs-md-vinculo-nome">
                                    <span class="gs-vf-rotulo-dado">Anexo</span>
                                    <a href={dados.arquivo.url}>{dados.arquivo.nome}</a>
                                </span>
                            </li>
                        {/if}
                    </ul>
                {/if}

                <h3 class="gs-md-secao">Último parecer</h3>
                {#if carregandoChecklist}
                    <p class="gs-md-vazio" role="status" aria-busy="true">Carregando…</p>
                {:else if pareceres.length === 0}
                    <p class="gs-md-vazio">Nenhum parecer registrado.</p>
                {:else}
                    {@const ultimo = pareceres[pareceres.length - 1]}
                    <div class="gs-md-usado">
                        <span class="gs-vf-rotulo-dado">{ultimo.usuario} · {dataHora(ultimo.timemodified)}</span>
                        <p class="gs-vf-texto">{ultimo.parecer}</p>
                    </div>
                {/if}
            </aside>

            <section class="gs-md-conteudo" aria-labelledby="gs-vf-conteudo">
                <h3 class="gs-md-secao" id="gs-vf-conteudo">{titulo}</h3>
                <div class="gs-md-abas" role="tablist" aria-labelledby="gs-vf-conteudo">
                    {#each abas as item, indice (item.valor)}
                        <button type="button" role="tab" id={`gs-vf-aba-${item.valor}`}
                            aria-controls={`gs-vf-painel-${item.valor}`} aria-selected={aba === item.valor}
                            tabindex={aba === item.valor ? 0 : -1} class="gs-md-aba"
                            bind:this={botoesAba[indice]}
                            onclick={() => (abaEscolhida = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
                            {#if item.valor === 'checklist'}<ClipboardCheckOutline />
                            {:else if item.valor === 'campos'}<FileLinesOutline />
                            {:else if item.valor === 'reenvios'}<RefreshOutline />
                            {:else}<MessagesOutline />{/if}
                            {item.rotulo}
                        </button>
                    {/each}
                </div>

                <div class="gs-md-painel" role="tabpanel" id={`gs-vf-painel-${aba}`} aria-labelledby={`gs-vf-aba-${aba}`}>
                    {#if aba === 'checklist'}
                        {#if carregandoChecklist}
                            <p class="gs-md-vazio" role="status" aria-busy="true">Carregando a check-list…</p>
                        {:else if erroChecklist}
                            <Alerta tom="erro" papel="alert">{erroChecklist}</Alerta>
                        {:else if itens.length === 0}
                            <p class="gs-md-vazio">Este formulário foi encaminhado sem check-list.</p>
                        {:else}
                            {#if !podemarcar}
                                <Alerta tom="info" papel="status">
                                    A check-list deste formulário está só para consulta.
                                </Alerta>
                            {/if}
                            <ChecklistInforme {config} enqueteid={formularioid} {itens} podeMarcar={podemarcar} tabela
                                vistoAnterior={dados?.vistoanterior}
                                mostrarPapel={false}
                                aoErro={(mensagem) => (erroChecklist = mensagem)}
                                aoAtualizar={async (novos) => {
                                    erroChecklist = '';
                                    itens = novos;
                                    await aoAtualizar?.();
                                }} />
                        {/if}
                    {:else if aba === 'campos'}
                        {#if podePreencher && carregandoCampos}
                            <p class="gs-md-vazio" role="status" aria-busy="true">Carregando os campos…</p>
                        {/if}
                        {#if erroCampos}
                            <Alerta tom="erro" papel="alert">{erroCampos}</Alerta>
                        {/if}
                        {#if podePreencher && !ehEnquete}
                            <!-- O Salvar campos do rodapé envia este form (enviarCampos). -->
                            <form id="gs-vf-form" onsubmit={pedirConfirmacao}>
                                {@render gradeColunas()}
                            </form>
                        {:else}
                            {@render gradeColunas()}
                        {/if}
                    {:else if aba === 'reenvios'}
                        <!-- Troca de informações. Só monta com os dados do registro: a
                             leitura das informações marca o que foi visto, e o selo "Nova"
                             precisa da marca anterior (`caixa_historico`). -->
                        {#if dados}
                            <InformacoesInforme {config} informeid={formularioid} aoReenviar={aoReenviar} aoErro={aoErro ?? null}
                                vistoAnterior={dados.vistoanterior} mostrarTitulo={false} mostrarCabecalho={false} />
                        {:else}
                            <p class="gs-md-vazio" role="status" aria-busy="true">Carregando…</p>
                        {/if}
                    {:else}
                        {#if carregandoChecklist}
                            <p class="gs-md-vazio" role="status" aria-busy="true">Carregando os pareceres…</p>
                        {:else if pareceres.length === 0}
                            <p class="gs-md-vazio">Nenhum parecer registrado.</p>
                        {:else}
                            <ul class="gs-md-usados">
                                {#each pareceres as parecer, indice (indice)}
                                    <li class="gs-md-usado gs-vf-item">
                                        <span class="gs-vf-rotulo-dado">{parecer.usuario} · {dataHora(parecer.timemodified)}</span>
                                        <p class="gs-vf-texto">{parecer.parecer}</p>
                                    </li>
                                {/each}
                            </ul>
                        {/if}
                    {/if}
                </div>

                <dl class="gs-md-indicadores">
                    <div class="gs-md-indicador">
                        <dt><RefreshOutline /> Reenvios</dt>
                        <dd>{reenviosContagem}</dd>
                    </div>
                    <div class="gs-md-indicador">
                        <dt><MessagesOutline /> Pareceres</dt>
                        <dd>{pareceres.length}</dd>
                    </div>
                    {#if percentualChecklist !== null}
                        <div class="gs-md-indicador gs-md-indicador-largo">
                            <dt><ChartPieOutline /> Check-list cumprida</dt>
                            <dd>
                                <span class="gs-md-progresso" aria-hidden="true">
                                    <span class="gs-md-progresso-barra" style:width={`${percentualChecklist}%`}></span>
                                </span>
                                <span class="gs-md-progresso-texto">{cumpridosChecklist}/{itens.length}</span>
                            </dd>
                        </div>
                    {/if}
                </dl>
            </section>
        </div>

        <footer class="gs-md-rodape">
            <!-- Secundário antes do primário (§6). -->
            <button type="button" class="gs-md-botao gs-md-botao-contorno" onclick={fechar}>Fechar</button>
            {#if podePreencher && !ehEnquete}
                <button type="button" class="gs-md-botao gs-md-botao-primario"
                    disabled={salvandoCampos || carregandoCampos} aria-busy={salvandoCampos}
                    onclick={enviarCampos}>
                    Salvar campos
                </button>
            {/if}
        </footer>
    </div>
    {#if podePreencher && !ehEnquete}
        <DialogoConfirmacao
            aberto={confirmarCampos}
            titulo="Salvar campos do formulário"
            mensagem={`Gravar os campos de responsabilidade do usuário fora do fluxo no formulário "${nome}"? A ação será registrada no histórico de auditoria.`}
            textoConfirmar="Salvar"
            aoConfirmar={salvarCampos}
            aoCancelar={() => (confirmarCampos = false)}
        />
    {/if}
</dialog>

<style>
    /* Mesmo desenho do modal de análise (gs-modal-analise + gs-modal-analise-cheia):
       altura da tela, cabeçalho fixo e só o corpo rolando; a largura é 10% maior
       que a da análise (836px em vez de 760px), porque o Verificar leva a
       check-list em tabela e os campos dos dois lados. */
    /* `display: flex` só com o diálogo aberto: sem o `[open]` a regra do componente
       vencia o `.sys-caixa-dialogo:not([open]) { display: none }` do tema e o
       <dialog> fechado aparecia na página, fora da top layer — atrás do
       cabeçalho e dos drawers, até o showModal(). */
    .gs-ver-formulario {
        width: min(1120px, calc(100vw - 2rem));
        border-radius: 0;
        height: calc(100vh - 3rem);
        overflow: hidden;
    }
    .gs-ver-formulario[open] {
        display: flex;
        flex-direction: column;
    }
    /* Painel gs-md ocupando o diálogo: cabeçalho e rodapé fixos, só o corpo rola. */
    .gs-vf-md {
        flex: 1 1 auto;
        min-height: 0;
        border: 0;
        box-shadow: none;
    }
    .gs-vf-corpo {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }
    /* Campos do formulário: colunas da modalidade empilhadas, rolando na vertical
       (o corpo do modal rola), sem a rolagem horizontal da grade compartilhada. */
    .gs-vf-colunas {
        grid-auto-flow: row;
        grid-auto-columns: auto;
        grid-template-columns: minmax(0, 1fr);
        overflow-x: visible;
        padding-bottom: 0;
    }
    .gs-vf-titulo {
        margin: 0.15rem 0 0;
        font-size: 1.125rem;
        font-weight: 700;
        line-height: 1.25;
        color: #fff;
        overflow-wrap: anywhere;
    }
    .gs-vf-rotulo-dado {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-vf-nota {
        display: block;
        font-size: 0.8rem;
        font-weight: 400;
        color: var(--sys-muted);
    }
    .gs-vf-texto {
        margin: 0.2rem 0 0;
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    .gs-vf-item {
        display: grid;
        gap: 0.2rem;
    }
    .gs-vf-campo {
        display: grid;
        gap: 0.35rem;
    }
    .gs-vf-arquivo {
        margin: 0;
    }
    /* Campos somente leitura: o fundo sutil mostra que não são editáveis. */
    .gs-vf-campo :is(input, textarea)[readonly] {
        background: var(--sys-fundo-subtil);
        cursor: default;
    }
    .gs-vf-rotulo {
        margin: 0;
        font-style: italic;
        color: var(--sys-muted);
        white-space: pre-wrap;
    }
    .gs-vf-escolha {
        display: grid;
        gap: 0.3rem;
        margin: 0;
        padding: 0;
        border: 0;
        min-width: 0;
    }
    .gs-vf-escolha legend {
        padding: 0;
    }
    .gs-vf-escala {
        grid-template-columns: repeat(auto-fill, minmax(3rem, 1fr));
    }
    .gs-vf-escala legend {
        grid-column: 1 / -1;
    }
    .gs-vf-escolha-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
    }
</style>
