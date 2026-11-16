<script lang="ts">
    /**
     * Etapa Informe do fluxo de informes (§11).
     *
     * A **modalidade de fluxo não é escolhida aqui**: ela vem da modalidade de informe
     * selecionado (`informemodalidadetextoid`), que carrega o tipo e as áreas de texto.
     * A tela só mostra o fluxo do tipo da modalidade, para conferência — o servidor
     * deriva o tipo da modalidade na gravação.
     *
     * Os informes já encaminhados ficam no fim deste formulário, com edição e
     * exclusão (§13); a etapa Modalidade de informe mantém a seção Cadastrados.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { InformeResumo, ModalidadeInforme, RegistroLegenda, TarefaEnquete, TipoCampoInforme } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import SeletorChecklist from './SeletorChecklist.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import SeletorAcompanhante from './SeletorAcompanhante.svelte';
    import { ChevronDownOutline } from 'flowbite-svelte-icons';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';

    type TipoInforme = { id: number; name: string; title: string; tarefas: TarefaEnquete[]; forafluxo?: number | string | boolean };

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
        /** Informe em edição carregado pela lista; nulo encaminha um novo. */
        registro?: InformeResumo | null;
        aoCancelar?: () => void;
        /** Erro e edição vindos da lista embutida de informes cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (informe: InformeResumo) => void;
    } = $props();

    // Recarrega a lista embutida depois de encaminhar ou excluir um informe.
    let versaoInformes = $state(0);

    let tipos = $state<TipoInforme[]>([]);
    let modalidades = $state<ModalidadeInforme[]>([]);
    let codigo = $state('');
    // Modalidade de check-list opcional: 0 encaminha o informe sem check-list.
    let informemodalidadeid = $state(0);
    // Modalidade de informe (áreas de texto): define o formulário do registro.
    let informemodalidadetextoid = $state(0);
    /** Campo do formulário, na ordem das colunas da modalidade escolhida. */
    type CampoFormulario = {
        chave: string;
        coluna: string;
        nome: string;
        tipo: TipoCampoInforme;
        /** O campo do acompanhante não é preenchido por quem encaminha (§11). */
        responsavel: 'encaminhador' | 'acompanhante';
        /** Categoria herdada pelo campo de legenda (0 = todas as categorias de informe). */
        categoriaid: number;
        valor: string;
    };
    // Um campo por linha da modalidade (com a coluna e o tipo), com o valor digitado.
    let campos = $state<CampoFormulario[]>([]);
    // Legendas marcadas para o serviço Informe: são as opções do campo do tipo
    // `legenda` (§16). A lista chega uma vez e vale para o formulário inteiro.
    let legendas = $state<RegistroLegenda[]>([]);
    // Rascunhos dos campos de upload (chave campo-N → draftitemid) e os arquivos
    // marcados para sair na edição.
    let drafts = $state<Record<string, number>>({});
    let remover = $state<string[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Acompanhante do fluxo: pedido quando a modalidade de fluxo herdada está
    // marcada "Fora do fluxo" (§11).
    let acompanhanteid = $state(0);

    let modalidadeSelecionado = $derived(modalidades.find((modalidade) => modalidade.id === informemodalidadetextoid) ?? null);
    // Colunas do formulário, na ordem da modalidade (vazia nos registros antigos).
    let colunasFormulario = $derived([...new Set(campos.map((campo) => campo.coluna))]);
    // O tipo do informe é o da modalidade de informe escolhida: a modalidade define o
    // fluxo (a etapa Informe não pede o tipo). Sem modalidade — registro antigo — vale o
    // tipo já copiado no encaminhamento.
    let tipoid = $derived(modalidadeSelecionado?.tipoid ?? registro?.tipoid ?? 0);
    // `fluxo_tipo_listar` devolve o registro cru do banco (id como texto) e a
    // modalidade de informe manda `tipoid` como número: compara pelos números,
    // senão o tipo não é achado e o "Fora do fluxo" nunca liga o acompanhante.
    let tipoSelecionado = $derived(tipos.find((tipo) => Number(tipo.id) === Number(tipoid)) ?? null);
    // A fila herdada vem junto da modalidade de informe (tarefas + responsáveis); a
    // lista de tipos é o reserva quando a modalidade antigo não a trouxer.
    let fluxoHerdado = $derived(modalidadeSelecionado?.tarefas ?? tipoSelecionado?.tarefas ?? []);
    let nomeFluxo = $derived(modalidadeSelecionado?.tiponome || tipoSelecionado?.name || '');
    // "Fora do fluxo" é da modalidade de fluxo (o `forafluxo` gravado chega como 0/1).
    // Na edição vale o que o encaminhamento gravou.
    let foraDoFluxo = $derived(registro
        ? registro.semfluxo === true
        : !!tipoSelecionado && Number(tipoSelecionado.forafluxo ?? 0) === 1);

    /** Carrega os tipos, as modalidades de informe e, na criação, o próximo código Informe_. */
    onMount(async () => {
        const [t, m, c, l] = await Promise.all([
            // Todas as modalidades de fluxo: o fluxo mostrado é o do tipo da modalidade
            // escolhido, mesmo quando o tipo é antigo e não está marcado para a
            // modalidade informe. A lista aqui é só de consulta — a gravação
            // continua derivando o tipo da modalidade no servidor.
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'fluxo_tipo_listar'),
            // `escolha` recorta a lista pelos perfis de cada modalidade: o informe
            // só oferece as modalidades que o perfil do usuário vê (§11).
            operationApi<{ modalidades: ModalidadeInforme[] }>(config.apiUrl, config.sesskey,
                'informe_modalidade_texto_listar', { escolha: true }),
            registro
                ? Promise.resolve(null)
                : operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' }),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { uso: 'informe' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (!m.ok) {
            erro = erro || m.error;
        } else {
            modalidades = m.modalidades;
        }
        if (l.ok) {
            legendas = l.registros;
        }
        if (registro) {
            // Edição: o código, o tipo e a modalidade vêm do registro; o backend os preserva.
            codigo = registro.title;
            informemodalidadeid = registro.informemodalidadeid ?? 0;
            informemodalidadetextoid = registro.informemodalidadetextoid ?? 0;
            definirCampos((registro.campos ?? []).map((campo) => ({
                chave: `campo-${campo.ordem}`,
                coluna: campo.coluna ?? '',
                nome: campo.nome,
                tipo: campo.tipo ?? 'texto',
                responsavel: campo.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                categoriaid: Number(campo.categoriaid ?? 0),
                valor: campo.valor,
            })));
            acompanhanteid = registro.acompanhanteid ?? 0;
        } else if (c?.ok) {
            codigo = c.codigo;
        }
    });

    /**
     * Troca de modalidade: as áreas viram os campos do formulário. Os valores já
     * digitados são preservados quando a área tem o mesmo nome.
     */
    function trocarModalidade(id: number): void {
        informemodalidadetextoid = id;
        const modalidade = modalidades.find((item) => item.id === id);
        const anteriores = new Map(campos.map((campo) => [campo.nome, campo.valor]));
        const lista: CampoFormulario[] = [];
        // A modalidade nova traz as colunas; as anteriores às colunas caem na lista
        // plana `areas` (uma coluna única), sem perder o preenchimento já feito.
        const colunas = modalidade?.colunas ?? [];
        if (colunas.length) {
            let ordem = 0;
            for (const coluna of colunas) {
                for (const campo of coluna.campos) {
                    ordem += 1;
                    lista.push({
                        chave: `campo-${ordem}`,
                        coluna: coluna.titulo,
                        nome: campo.rotulo,
                        tipo: campo.tipo ?? 'texto',
                        responsavel: campo.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                        categoriaid: Number(campo.categoriaid ?? 0),
                        valor: anteriores.get(campo.rotulo) ?? '',
                    });
                }
            }
        } else {
            for (const area of modalidade?.areas ?? []) {
                lista.push({
                    chave: `campo-${area.ordem}`,
                    coluna: area.coluna ?? '',
                    nome: area.nome,
                    tipo: area.tipo ?? 'texto',
                    responsavel: area.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                    categoriaid: Number(area.categoriaid ?? 0),
                    valor: anteriores.get(area.nome) ?? '',
                });
            }
        }
        definirCampos(lista);
    }

    /**
     * Define os campos e já cria o rascunho de cada campo de upload.
     *
     * `bind:draftitemid` não aceita `undefined` em prop com valor padrão (Svelte 5
     * lança `props_invalid_value`): a chave do campo precisa existir em `drafts`
     * antes da renderização, não depois.
     */
    function definirCampos(lista: CampoFormulario[], rascunhos: Record<string, number> = {}): void {
        campos = lista;
        const mapa: Record<string, number> = {};
        for (const campo of lista) {
            if (campo.tipo === 'arquivo') {
                mapa[campo.chave] = rascunhos[campo.chave] ?? 0;
            }
        }
        drafts = mapa;
        remover = [];
    }

    /** Legendas que o campo de legenda herda da categoria escolhida na modalidade. */
    function legendasDoCampo(campo: CampoFormulario): RegistroLegenda[] {
        const categoriaid = Number(campo.categoriaid ?? 0);
        return categoriaid > 0
            ? legendas.filter((legenda) => Number(legenda.categoriaid ?? 0) === categoriaid)
            : legendas;
    }

    /** Arquivo já gravado no campo (edição da mesma modalidade do registro). */
    function arquivoAtual(chave: string): { nome: string; url: string } | null {
        if (!registro || informemodalidadetextoid !== (registro.informemodalidadetextoid ?? 0)) return null;
        const ordem = Number(chave.replace('campo-', ''));
        return (registro.campos ?? []).find((campo) => campo.ordem === ordem)?.arquivo ?? null;
    }

    /** Marca o arquivo do campo para sair do informe (edição). */
    function alternarRemocao(chave: string): void {
        remover = remover.includes(chave)
            ? remover.filter((item) => item !== chave)
            : [...remover, chave];
    }

    /** Valida os campos obrigatórios e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título do informe.';
            return;
        }
        if (!informemodalidadetextoid) {
            erro = 'Selecione a modalidade de informe.';
            return;
        }
        if (!registro && foraDoFluxo && !acompanhanteid) {
            erro = 'Selecione o usuário que acompanhará o fluxo.';
            return;
        }
        if (!tipoid) {
            erro = 'A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa Modalidade de informe e escolha uma modalidade de fluxo.';
            return;
        }
        confirmar = true;
    }

    /**
     * Grava o informe. Na criação ele segue para a primeira análise do tipo; na
     * edição só as áreas de texto e o anexo mudam (o fluxo já foi copiado do tipo).
     */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            informemodalidadeid,
            informemodalidadetextoid,
            campos: campos.map((campo) => ({
                ordem: Number(campo.chave.replace('campo-', '')),
                nome: campo.nome,
                valor: campo.valor,
            })),
            arquivoscampos: Object.fromEntries(campos
                .filter((campo) => campo.tipo === 'arquivo' && campo.responsavel !== 'acompanhante'
                    && (drafts[campo.chave] ?? 0) > 0)
                .map((campo) => [campo.chave, drafts[campo.chave]])),
            removerarquivoscampos: remover,
            acompanhanteid: foraDoFluxo ? acompanhanteid : 0,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (registro) {
            // A lista recarrega pelo App (§12); o formulário volta ao modo de criação.
            versaoInformes++;
            aoSalvo('Informe atualizado.');
            return;
        }
        versaoInformes++;
        aoSalvo(foraDoFluxo
            ? 'Informe encaminhado para a primeira análise; o acompanhante o recebe na caixa de saída.'
            : 'Informe encaminhado para a primeira análise do tipo.');
        await reiniciar();
    }

    /** Exclusão na lista embutida: recarrega os informes e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoInformes++;
        aoSalvo(mensagem);
    }

    /** Limpar: zera o preenchimento e volta a escolher a modalidade. */
    function limpar(): void {
        erro = '';
        informemodalidadetextoid = 0;
        informemodalidadeid = 0;
        definirCampos([]);
        acompanhanteid = 0;
    }

    /** Deixa o formulário pronto para o próximo informe. */
    async function reiniciar(): Promise<void> {
        informemodalidadetextoid = 0;
        definirCampos([]);
        acompanhanteid = 0;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }
</script>

<div class="gs-acesso">
    <!-- Todo o formulário (cabeçalho, aviso, campos e ações) fica no mesmo card
         com accordion; só a lista de informes cadastrados fica fora dele. -->
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><IconeInforme /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-if-titulo">{registro ? 'Editar informe' : 'Novo informe'}</h3>
            {#if registro}
                <p class="sys-muted">Ajuste a modalidade, os campos e o anexo do informe.</p>
            {/if}
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if !registro && modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de informe cadastrada. Cadastre uma modalidade na etapa
            <strong>Modalidade de informe</strong> — ela traz o <strong>modalidade de fluxo</strong>
            (quem analisa e arquiva) e os campos do formulário.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-if-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de informe
                </legend>
                {#if registro}
                    <p class="sys-muted">
                        O fluxo já foi copiado no encaminhamento: mudar a modalidade agora não altera as etapas em curso.
                    </p>
                {/if}
                <label class="sys-label" for="gs-if-modalidade">Modalidade de informe</label>
                <select id="gs-if-modalidade" class="sys-selecao" required
                    value={informemodalidadetextoid}
                    onchange={(evento) => trocarModalidade(Number((evento.currentTarget as HTMLSelectElement).value))}>
                    <option value={0}>Selecione a modalidade…</option>
                    <!-- Só o Título (§6): a modalidade de fluxo e os campos aparecem
                         logo abaixo, na prévia do fluxo e no formulário. -->
                    {#each modalidades as modalidade (modalidade.id)}
                        <option value={modalidade.id}>{modalidade.title}</option>
                    {/each}
                </select>
                {#if modalidadeSelecionado && !modalidadeSelecionado.tipoid}
                    <Alerta tom="erro" papel="alert">
                        A modalidade de informe escolhida não tem modalidade de fluxo. Edite-a na etapa
                        <strong>Modalidade de informe</strong> e escolha uma modalidade de fluxo antes de encaminhar.
                    </Alerta>
                {/if}
                <!-- Fluxo herdado da modalidade, no desenho único da Enquete:
                     as tarefas na ordem e o responsável de cada uma. -->
                <!-- Fora do fluxo (§11): a marcação é da modalidade de fluxo herdada;
                     a fila continua a dela e muda quem acompanha. Na edição vale a
                     escolha do encaminhamento. -->
                <SeletorAcompanhante {config} ativo={foraDoFluxo} bind:acompanhanteid
                    desabilitado={!!registro} nomeAtual={registro?.acompanhante ?? ''}
                    mostrarExplicacao={false} />
                {#if fluxoHerdado.length > 0}
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={`Fluxo da modalidade de fluxo${nomeFluxo ? ` “${nomeFluxo}”` : ' herdado'}`} />
                {/if}
            </fieldset>

            <!-- Check-list, informações e arquivos dependem da modalidade: os cards
                 só aparecem depois de escolhida a modalidade de informe. -->
            {#if informemodalidadetextoid > 0}
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Check-list (opcional)
                </legend>
                <!-- Modalidade de check-list: componente único, compartilhado com a
                     aviso (§11). -->
                <SeletorChecklist {config} bind:modalidadeId={informemodalidadeid} sufixoId="if" ajuda={false}
                    aoErro={(mensagem) => (erro = mensagem)} />
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Informações do informe
                </legend>
                {#if campos.length > 0}
                    <!-- O Título da modalidade já está no seletor acima: aqui só os
                         campos, agrupados pelas colunas da modalidade. -->
                    {#each colunasFormulario as coluna, indiceColuna (coluna)}
                        {#if coluna || colunasFormulario.length > 1}
                            <p class="gs-acesso-fluxo-titulo">{coluna || `Coluna ${indiceColuna + 1}`}</p>
                        {:else}
                            <p class="gs-acesso-fluxo-titulo">Campos do informe</p>
                        {/if}
                        {#each campos.filter((campo) => campo.coluna === coluna) as campo (campo.chave)}
                            {#if campo.responsavel === 'acompanhante'}
                                <!-- Campo do acompanhante do fluxo: quem encaminha não preenche. -->
                                <label class="sys-label" for={`gs-if-area-${campo.chave}`}>{campo.nome}</label>
                                <p class="sys-muted" id={`gs-if-acompanhante-${campo.chave}`}>
                                    Preenchido pelo usuário que acompanha o fluxo.
                                </p>
                                <input id={`gs-if-area-${campo.chave}`} class="sys-campo" type="text"
                                    value={campo.valor} disabled aria-describedby={`gs-if-acompanhante-${campo.chave}`} />
                            {:else if campo.tipo === 'arquivo'}
                                <SeletorAnexo {config} rotulo={campo.nome}
                                    dica="PDF, DOC, DOCX, ODT, JPG ou PNG, até 10 MB."
                                    bind:draftitemid={drafts[campo.chave]}
                                    aoErro={(mensagem) => (erro = mensagem)} aoEscolher={() => (erro = '')} />
                                {#if arquivoAtual(campo.chave)}
                                    {@const atual = arquivoAtual(campo.chave)!}
                                    <p class="gs-arquivo-ok">
                                        <span class="sys-etiqueta sys-etiqueta-sucesso">Anexado</span>
                                        <a href={atual.url}>{atual.nome}</a>
                                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm"
                                            onclick={() => alternarRemocao(campo.chave)}>
                                            {remover.includes(campo.chave) ? 'Manter arquivo' : 'Remover'}
                                        </button>
                                    </p>
                                {/if}
                            {:else}
                                <label class="sys-label" for={`gs-if-area-${campo.chave}`}>{campo.nome}</label>
                                {#if campo.tipo === 'texto'}
                                    <textarea id={`gs-if-area-${campo.chave}`} class="sys-area-texto" rows="4" required
                                        bind:value={campo.valor}></textarea>
                                {:else if campo.tipo === 'numero'}
                                    <input id={`gs-if-area-${campo.chave}`} class="sys-campo" type="number" step="any"
                                        required bind:value={campo.valor} />
                                {:else if campo.tipo === 'data'}
                                    <input id={`gs-if-area-${campo.chave}`} class="sys-campo" type="date"
                                        required bind:value={campo.valor} />
                                {:else if campo.tipo === 'legenda'}
                                    <!-- Lista suspensa das legendas marcadas para o serviço
                                         Informe: o valor gravado é o Título (Legenda_) dela. -->
                                    {#if legendasDoCampo(campo).length === 0}
                                        <p class="sys-muted">
                                            Nenhuma legenda nesta categoria. Cadastre a legenda em
                                            <strong>Modalidade de fluxo, check-list e legenda</strong>.
                                        </p>
                                    {:else}
                                        <select id={`gs-if-area-${campo.chave}`} class="sys-selecao"
                                            required bind:value={campo.valor}>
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
                                    <input id={`gs-if-area-${campo.chave}`} class="sys-campo" type="text" required
                                        maxlength="255" bind:value={campo.valor} />
                                {/if}
                            {/if}
                        {/each}
                    {/each}
                {:else if modalidadeSelecionado}
                    <p class="sys-muted">A modalidade escolhida não tem campos do informe.</p>
                {/if}
            </fieldset>

            <!-- As ações também dependem da modalidade: sem ela não há o que
                 limpar nem encaminhar. -->
            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando} aria-busy={salvando}>
                    {registro ? 'Salvar alterações' : 'Encaminhar informe'}
                </button>
            </div>
            {/if}
        </form>
    {/if}
    </div>
    </details>

    <!-- A lista da etapa fica no fim do próprio formulário, como no Novo grupo
         (§13), em card com accordion; a seção Cadastrados da etapa Informe deixa
         de existir. -->
    <!-- Os informes cadastrados são do gestor e do técnico acadêmico com o
         Informe liberado nas Autorizações; os demais veem só o formulário. -->
    {#if config.podeGerirInforme === true}
    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">Informes cadastrados</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <ListaInformes {config} versao={versaoInformes}
                aoEditar={aoEditar} aoErro={aoErro} aoSucesso={excluiu} />
        </div>
    </details>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={registro ? 'Salvar informe' : 'Encaminhar informe'}
    mensagem={registro
        ? `Salvar as alterações do informe "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`
        : `Registrar o informe "${codigo.trim()}" do tipo "${tipoSelecionado?.name ?? ''}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={registro ? 'Salvar' : 'Encaminhar'}
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-if-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Informe_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>
