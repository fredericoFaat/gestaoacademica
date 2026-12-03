<script lang="ts">
    import PainelServico from './PainelServico.svelte';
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
    import type {
        InformeResumo, ModalidadeInforme, RegistroLegenda, SubturmaOpcao, TarefaEnquete, TipoCampoInforme, Usuario,
    } from '../lib/types';
    import DestinatariosEnquete from './DestinatariosEnquete.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import ListaInformes from './ListaInformes.svelte';
    import SeletorAcompanhante from './SeletorAcompanhante.svelte';
    import SeletorCurricular, { valorCurricular } from '../lib/SeletorCurricular.svelte';
    import type { TipoPergunta } from './PerguntasModalidade.svelte';
    import RelacionarPerguntas, { payloadRelacionamentos, type PerguntaRelacionavel } from './RelacionarPerguntas.svelte';
    import {
        CalendarWeekOutline,
        ChevronDownOutline,
        ClipboardCheckOutline,
        UsersOutline,
        CloseOutline,
        FileLinesOutline,
        RefreshOutline,
    } from 'flowbite-svelte-icons';
    import IconeInforme from '../lib/IconeInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';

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
    // Modalidade de informe (áreas de texto): define o formulário do registro.
    let informemodalidadetextoid = $state(0);
    /** Campo do formulário, na ordem das colunas da modalidade escolhida. */
    type CampoFormulario = {
        chave: string;
        coluna: string;
        /** Linha da grade em que a coluna do campo fica (1 nas modalidades antigas). */
        linha: number;
        nome: string;
        tipo: TipoCampoInforme;
        /** O campo do acompanhante não é preenchido por quem encaminha (§11). */
        responsavel: 'encaminhador' | 'acompanhante';
        /** Categoria herdada pelo campo de legenda (0 = todas as categorias de informe). */
        categoriaid: number;
        /**
         * Campo de legenda com seleção múltipla: o `valor` guarda o JSON da lista de
         * títulos (Legenda_) escolhidos, que o servidor valida um a um.
         */
        multipla: boolean;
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
    // Modal "Abrir formulário": as informações do formulário e as ações
    // (Limpar/Encaminhar) ficam nele, abertas a partir do card da modalidade.
    let formularioAberto = $state(false);
    let dialogoFormulario = $state<HTMLDialogElement | null>(null);
    let botaoAbrir = $state<HTMLButtonElement | null>(null);
    let confirmar = $state(false);
    // Acompanhante do fluxo: pedido quando a modalidade de fluxo herdada está
    // marcada "Fora do fluxo" (§11).
    let acompanhanteid = $state(0);
    // Fora do fluxo, o informe novo pode ir para **um** acompanhante ou ser criado
    // **um por usuário** das subturmas escolhidas (cada usuário mantido na seleção
    // acompanha o seu informe; `informe_salvar_lote`).
    let modoAcompanhante = $state<'usuario' | 'subturma'>('usuario');
    let subturmasLote = $state<SubturmaOpcao[]>([]);
    let usuariosLote = $state<Usuario[]>([]);
    let subturmaidsLote = $state<number[]>([]);
    let removidosLote = $state<number[]>([]);
    // Pessoas de fora das subturmas acrescentadas à enquete (como na Nova enquete).
    let adicionadosLote = $state<number[]>([]);
    // Período de resposta da enquete (aaaa-mm-dd; o encerramento vale o dia todo).
    let dataInicio = $state('');
    let dataFim = $state('');
    let loteCarregado = $state(false);
    // Usuários que recebem um informe: os das subturmas menos os retirados.
    let selecionadosLote = $derived.by(() => {
        const uniao: number[] = [];
        for (const subturma of subturmasLote) {
            if (!subturmaidsLote.includes(subturma.id)) continue;
            for (const uid of subturma.userids) {
                if (!uniao.includes(uid) && !removidosLote.includes(uid)) uniao.push(uid);
            }
        }
        return uniao;
    });

    let modalidadeSelecionado = $derived(modalidades.find((modalidade) => modalidade.id === informemodalidadetextoid) ?? null);
    /**
     * Modalidade do tipo Enquete no formulário novo: a tela funciona como a Nova
     * enquete — fluxo herdado e "Abrir enquete"; o modal traz check-list,
     * metadados, as páginas e perguntas, o período de resposta e os destinatários.
     * Cada destinatário recebe um formulário e o responde como acompanhante.
     */
    let ehEnquete = $derived(!registro && modalidadeSelecionado?.natureza === 'enquete');
    /**
     * Perguntas da enquete com os relacionamentos do envio ("Relacionar com", §11).
     * A ordem é a do snapshot do formulário (páginas em ordem, a ordem da modalidade
     * dentro de cada página), que é a `ordem` do campo no servidor. Os
     * relacionamentos que a modalidade já guardava chegam pré-aplicados.
     */
    let perguntasEnvio = $state<PerguntaRelacionavel[]>([]);
    $effect(() => {
        const lista = ehEnquete ? (modalidadeSelecionado?.perguntas ?? []) : [];
        perguntasEnvio = lista
            .map((p, indice) => ({ p, indice, pagina: Math.max(1, Number(p.pagina ?? 1)) }))
            .sort((a, b) => a.pagina - b.pagina || a.indice - b.indice)
            .map(({ p, pagina }, posicao) => ({
                ordem: posicao + 1,
                pagina,
                tipo: p.tipo as TipoPergunta,
                enunciado: p.enunciado,
                alternativas: p.alternativas ?? [],
                relacao: p.relacao ? { ...p.relacao } : null,
                avaliadoids: [...(p.avaliadoids ?? [])],
                curriculares: { ...(p.curriculares ?? {}) },
            }));
    });
    /** Total de destinatários da enquete: os das subturmas mantidos e os acrescentados. */
    let totalDestinatarios = $derived(new Set([...selecionadosLote, ...adicionadosLote]).size);
    /**
     * Check-list herdada da modalidade de formulário (§11). Na edição, mantida a
     * modalidade, vale o snapshot gravado no registro — é o que o servidor preserva.
     */
    let checklistHerdada = $derived.by((): { nome: string; itens: { ordem: number; texto: string }[] } => {
        if (registro && informemodalidadetextoid === (registro.informemodalidadetextoid ?? 0)) {
            return {
                nome: registro.modalidadenome ?? '',
                itens: (registro.checklist ?? []).map((item, indice) => ({ ordem: item.ordem ?? indice + 1, texto: item.texto })),
            };
        }
        return {
            nome: modalidadeSelecionado?.checklistnome ?? '',
            itens: modalidadeSelecionado?.checklistitens ?? [],
        };
    });
    // Colunas do formulário, na ordem da modalidade (vazia nos registros antigos).
    let colunasFormulario = $derived([...new Set(campos.map((campo) => `${campo.linha}|${campo.coluna}`))]);
    // Grade da modalidade: as linhas na ordem e, em cada uma, as colunas dela.
    let gradeFormulario = $derived([...new Set(campos.map((campo) => campo.linha))]
        .sort((a, b) => a - b)
        .map((linha) => ({
            linha,
            colunas: [...new Set(campos.filter((campo) => campo.linha === linha).map((campo) => campo.coluna))],
        })));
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
    // O envio por subturma só existe no informe novo e fora do fluxo.
    // O envio por subturma (um formulário por usuário) é do Formulário fora do fluxo;
    // a Enquete é **um** formulário entregue a vários destinatários, como a enquete.
    let emLote = $derived(!registro && foraDoFluxo && !ehEnquete && modoAcompanhante === 'subturma');

    // As subturmas e os nomes só são lidos na primeira vez que o modo aparece.
    $effect(() => {
        if ((emLote || ehEnquete) && !loteCarregado) {
            loteCarregado = true;
            void carregarLote();
        }
    });

    /** Subturmas (com os membros do snapshot) e os nomes dos usuários. */
    async function carregarLote(): Promise<void> {
        const [s, u] = await Promise.all([
            operationApi<{ registros: { id: number | string; name: string; userids: string }[] }>(
                config.apiUrl, config.sesskey, 'listar', { tipo: 'subturma' }),
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar'),
        ]);
        if (!s.ok) {
            erro = s.error;
            return;
        }
        subturmasLote = s.registros.map((subturma) => ({
            id: Number(subturma.id),
            nome: subturma.name,
            userids: idsDoJson(subturma.userids),
        }));
        if (u.ok) {
            usuariosLote = u.usuarios.map((usuario) => ({ ...usuario, id: Number(usuario.id) }));
        }
    }

    /** Converte o JSON de ids da subturma em lista de números. */
    function idsDoJson(valor?: string): number[] {
        try {
            const lista = JSON.parse(valor ?? '[]');
            return Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : [];
        } catch {
            return [];
        }
    }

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
            informemodalidadetextoid = registro.informemodalidadetextoid ?? 0;
            definirCampos((registro.campos ?? []).map((campo) => ({
                chave: `campo-${campo.ordem}`,
                coluna: campo.coluna ?? '',
                linha: Math.max(1, Number(campo.linha ?? 1)),
                nome: campo.nome,
                tipo: campo.tipo ?? 'texto',
                responsavel: campo.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                categoriaid: Number(campo.categoriaid ?? 0),
                multipla: campo.tipo === 'legenda' && !!campo.multipla,
                // O campo curricular volta à edição pelos ids do snapshot (o `valor`
                // gravado é o texto legível); a legenda múltipla, pelos títulos.
                valor: campo.tipo === 'legenda' && campo.multipla
                    ? JSON.stringify(campo.valores ?? [])
                    : campo.tipo === 'curricular' && campo.responsavel !== 'acompanhante' && campo.curricular
                    ? valorCurricular(campo.curricular.unidadeids, campo.curricular.ementaids, campo.curricular.conteudoids)
                    : campo.valor,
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
                        linha: Math.max(1, Number(coluna.linha ?? 1)),
                        nome: campo.rotulo,
                        tipo: campo.tipo ?? 'texto',
                        responsavel: campo.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                        categoriaid: Number(campo.categoriaid ?? 0),
                        multipla: campo.tipo === 'legenda' && !!campo.multipla,
                        valor: anteriores.get(campo.rotulo) ?? '',
                    });
                }
            }
        } else {
            for (const area of modalidade?.areas ?? []) {
                lista.push({
                    chave: `campo-${area.ordem}`,
                    coluna: area.coluna ?? '',
                    linha: Math.max(1, Number(area.linha ?? 1)),
                    nome: area.nome,
                    tipo: area.tipo ?? 'texto',
                    responsavel: area.responsavel === 'acompanhante' ? 'acompanhante' : 'encaminhador',
                    categoriaid: Number(area.categoriaid ?? 0),
                    multipla: area.tipo === 'legenda' && !!area.multipla,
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

    /** Títulos escolhidos no campo de legenda múltipla (o `valor` é o JSON da lista). */
    function titulosDoCampo(campo: CampoFormulario): string[] {
        try {
            const lista = JSON.parse(campo.valor || '[]');
            return Array.isArray(lista) ? lista.map(String) : [];
        } catch {
            // Valor de quando o campo era de escolha única: um título solto.
            return campo.valor ? [campo.valor] : [];
        }
    }

    /** Ids das legendas escolhidas, para o MultiSelect (que trabalha com ids). */
    function idsLegendas(campo: CampoFormulario): number[] {
        const titulos = titulosDoCampo(campo);
        return legendasDoCampo(campo).filter((legenda) => titulos.includes(legenda.title)).map((legenda) => Number(legenda.id));
    }

    /** Grava os títulos das legendas marcadas, na ordem da lista. */
    function definirLegendas(campo: CampoFormulario, ids: number[]): void {
        campo.valor = JSON.stringify(legendasDoCampo(campo)
            .filter((legenda) => ids.some((id) => Number(id) === Number(legenda.id)))
            .map((legenda) => legenda.title));
    }

    /** Legendas que o campo de legenda herda da categoria escolhida na modalidade. */
    function legendasDoCampo(campo: CampoFormulario): RegistroLegenda[] {
        const categoriaid = Number(campo.categoriaid ?? 0);
        return categoriaid > 0
            ? legendas.filter((legenda) => Number(legenda.categoriaid ?? 0) === categoriaid)
            : legendas.filter((legenda) => !legenda.categoriarestrita);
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

    // O modal é dirigido pelo estado: abrir/fechar reage a `formularioAberto`;
    // ao fechar, o foco volta ao botão "Abrir formulário" (§17).
    $effect(() => {
        if (!dialogoFormulario) {
            return;
        }
        if (formularioAberto && !dialogoFormulario.open) {
            dialogoFormulario.showModal();
        } else if (!formularioAberto && dialogoFormulario.open) {
            dialogoFormulario.close();
            botaoAbrir?.focus();
        }
    });

    // Sem modalidade não há formulário: Limpar e o reinício depois de encaminhar
    // zeram a modalidade, e o modal fecha junto.
    $effect(() => {
        if (informemodalidadetextoid === 0) {
            formularioAberto = false;
        }
    });

    function fecharFormulario(): void {
        formularioAberto = false;
    }

    /** Valida os campos obrigatórios e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        // No envio por subturma cada informe recebe o próprio Título no servidor.
        if (!emLote && !codigo.trim()) {
            erro = 'Preencha o título do formulário.';
            return;
        }
        if (!informemodalidadetextoid) {
            erro = 'Selecione a modalidade de formulário.';
            return;
        }
        if (ehEnquete) {
            if (subturmaidsLote.length === 0) {
                erro = 'Escolha ao menos uma subturma de destinatários.';
                return;
            }
            if (totalDestinatarios === 0) {
                erro = 'Mantenha ao menos um destinatário na lista.';
                return;
            }
            if (!dataInicio || !dataFim) {
                erro = 'Informe a data de abertura e a de encerramento da enquete.';
                return;
            }
            if (dataFim < dataInicio) {
                erro = 'A data de encerramento não pode ser anterior à de abertura.';
                return;
            }
        }
        if (emLote) {
            if (subturmaidsLote.length === 0) {
                erro = 'Escolha ao menos uma subturma.';
                return;
            }
            if (totalDestinatarios === 0) {
                erro = 'Mantenha ao menos um usuário da subturma na seleção.';
                return;
            }
        } else if (!registro && foraDoFluxo && !ehEnquete && !acompanhanteid) {
            erro = 'Selecione o usuário que acompanhará o fluxo.';
            return;
        }
        const legendaVazia = campos.find((campo) => campo.tipo === 'legenda' && campo.multipla
            && campo.responsavel !== 'acompanhante' && legendasDoCampo(campo).length > 0
            && titulosDoCampo(campo).length === 0);
        if (legendaVazia) {
            erro = `Escolha ao menos uma legenda em “${legendaVazia.nome}”.`;
            return;
        }
        if (!tipoid) {
            erro = 'A modalidade de formulário escolhida não tem modalidade de fluxo. Edite-a na etapa Modalidade de formulário e escolha uma modalidade de fluxo.';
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
        // A check-list não vai no payload: o servidor a herda da modalidade (§11).
        const conteudo = {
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
        };
        if (emLote) {
            // Um informe por usuário mantido na seleção, numa gravação só.
            const lote = await operationApi<{ total: number }>(config.apiUrl, config.sesskey, 'informe_salvar_lote', {
                ...conteudo,
                subturmaids: subturmaidsLote,
                userids: selecionadosLote,
            });
            salvando = false;
            if (!lote.ok) {
                erro = lote.error;
                return;
            }
            versaoInformes++;
            aoSalvo(`${lote.total} formulário(s) encaminhado(s), um para cada usuário da seleção.`);
            await reiniciar();
            return;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            ...conteudo,
            id: registro?.id ?? 0,
            title: codigo.trim(),
            removerarquivoscampos: remover,
            acompanhanteid: foraDoFluxo && !ehEnquete ? acompanhanteid : 0,
            // Enquete: um formulário só, com os destinatários e o período de resposta.
            ...(ehEnquete ? {
                subturmaids: subturmaidsLote,
                removidos: removidosLote,
                adicionados: adicionadosLote,
                datainicio: dataInicio,
                datafim: dataFim,
                // "Relacionar com" de cada pergunta, escolhido neste modal.
                relacionamentos: payloadRelacionamentos(perguntasEnvio),
            } : {}),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        if (registro) {
            // A lista recarrega pelo App (§12); o formulário volta ao modo de criação.
            versaoInformes++;
            formularioAberto = false;
            aoSalvo('Formulário atualizado.');
            return;
        }
        versaoInformes++;
        aoSalvo(ehEnquete
            ? `Formulário encaminhado aos destinatários: cada um responde às perguntas na própria Caixa.`
            : foraDoFluxo
            ? 'Formulário encaminhado para a primeira análise; o acompanhante o recebe na caixa de saída.'
            : 'Formulário encaminhado para a primeira análise do tipo.');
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
        definirCampos([]);
        acompanhanteid = 0;
        limparLote();
    }

    /** Volta o envio por subturma ao estado inicial (sem subturma nem remoções). */
    function limparLote(): void {
        modoAcompanhante = 'usuario';
        subturmaidsLote = [];
        removidosLote = [];
        adicionadosLote = [];
        dataInicio = '';
        dataFim = '';
    }

    /** Deixa o formulário pronto para o próximo informe. */
    async function reiniciar(): Promise<void> {
        informemodalidadetextoid = 0;
        definirCampos([]);
        acompanhanteid = 0;
        limparLote();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }
</script>

<div class="gs-acesso">
    <!-- Moldura do formato de curso Moderno (PainelServico, gs-md-*): o título e o
         Voltar no cabeçalho azul-marinho; o formulário do serviço no corpo. -->
    <PainelServico idTitulo="gs-if-titulo" subtitulo={registro ? 'Ajuste a modalidade, os campos e o anexo do formulário.' : ''}>
    {#snippet icone()}<IconeInforme />{/snippet}
    {#snippet titulo()}{registro ? 'Editar formulário' : 'Novo formulário'}{/snippet}

    {#if erro && !formularioAberto}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if !registro && modalidades.length === 0}
        <p class="sys-vazio">
            Nenhuma modalidade de formulário cadastrada. Cadastre uma modalidade na etapa
            <strong>Modalidade de formulário</strong> — ela traz o <strong>modalidade de fluxo</strong>
            (quem analisa e arquiva) e os campos do formulário.
        </p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-if-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de formulário
                </legend>
                <label class="sys-label" for="gs-if-modalidade">Modalidade de formulário</label>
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
                        A modalidade de formulário escolhida não tem modalidade de fluxo. Edite-a na etapa
                        <strong>Modalidade de formulário</strong> e escolha uma modalidade de fluxo antes de encaminhar.
                    </Alerta>
                {/if}
                <!-- Fluxo herdado da modalidade, no desenho único da Enquete:
                     as tarefas na ordem e o responsável de cada uma. -->
                <!-- Fora do fluxo (§11): a marcação é da modalidade de fluxo herdada;
                     a fila continua a dela e muda quem acompanha. Na edição vale a
                     escolha do encaminhamento. -->
                {#if foraDoFluxo && !registro && !ehEnquete}
                    <!-- Fora do fluxo, o informe novo vai para um acompanhante ou é
                         criado um por usuário das subturmas escolhidas. -->
                    <fieldset class="gs-if-modo">
                        <legend class="sys-label">Quem acompanha o fluxo</legend>
                        <label class="gs-if-modo-opcao">
                            <input type="radio" name="gs-if-modo" value="usuario"
                                bind:group={modoAcompanhante} />
                            Um usuário (um formulário)
                        </label>
                        <label class="gs-if-modo-opcao">
                            <input type="radio" name="gs-if-modo" value="subturma"
                                bind:group={modoAcompanhante} />
                            Usuários de uma subturma (um formulário para cada um)
                        </label>
                    </fieldset>
                {/if}
                <SeletorAcompanhante {config} ativo={foraDoFluxo && !emLote && !ehEnquete} bind:acompanhanteid
                    desabilitado={!!registro} nomeAtual={registro?.acompanhante ?? ''}
                    mostrarExplicacao={false} />
                {#if emLote && !ehEnquete}
                    <DestinatariosEnquete subturmas={subturmasLote} usuarios={usuariosLote}
                        bind:subturmaids={subturmaidsLote} bind:removidos={removidosLote}
                        titulo="Usuários que recebem um formulário"
                        rotuloPainel="Usuários que recebem um formulário, cada um como acompanhante"
                        acrescentar={false} idPrefixo="gs-if-lote" />
                    <p class="sys-muted">
                        Cada usuário mantido na lista acompanha o seu próprio formulário, com os mesmos
                        campos, check-list e arquivos. Remova quem não deve receber; quem encaminha é
                        retirado automaticamente.
                    </p>
                {/if}
                {#if fluxoHerdado.length > 0}
                    <FluxoTipo tarefas={fluxoHerdado}
                        rotulo={`Fluxo da modalidade de fluxo${nomeFluxo ? ` “${nomeFluxo}”` : ' herdado'}`} />
                {/if}
                <!-- As informações do formulário e as ações abrem no modal. -->
                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-botao sys-botao-primario" bind:this={botaoAbrir}
                        disabled={!informemodalidadetextoid}
                        onclick={() => { erro = ''; formularioAberto = true; }}>
                        {ehEnquete ? 'Abrir enquete' : 'Abrir formulário'}
                    </button>
                </div>
            </fieldset>

            <!-- Check-list, informações e arquivos dependem da modalidade: os cards
                 só aparecem depois de escolhida a modalidade de informe. -->
            {#if informemodalidadetextoid > 0}
            <!-- O dialog fica dentro do <form>: o Encaminhar do rodapé continua
                 sendo o submit dele e a validação nativa alcança os campos. -->
            <dialog bind:this={dialogoFormulario} class="sys-caixa-dialogo gs-modal-formulario"
                aria-labelledby="gs-fm-titulo"
                oncancel={(evento) => { evento.preventDefault(); fecharFormulario(); }}>
            <div class="sys-painel-cabecalho">
                <div class="sys-faixa-escura">
                    <h2 id="gs-fm-titulo" class="gs-fm-titulo">
                        <span class="gs-fm-icone" aria-hidden="true"><IconeInforme /></span>
                        {registro ? 'Editar formulário' : ehEnquete ? 'Nova enquete' : 'Novo formulário'}
                    </h2>
                </div>
                <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm gs-fm-fechar"
                    onclick={fecharFormulario}>Fechar <CloseOutline /></button>
            </div>
            <div class="sys-cartao-corpo sys-dialogo-corpo">
            {#if erro}
                <!-- Erro de formulário dentro do <dialog> fica no próprio diálogo (§7). -->
                <Alerta tom="erro" papel="alert">{erro}</Alerta>
            {/if}
            {#if ehEnquete}
                {@render modalEnquete()}
            {:else}
            <!-- Check-list e informações do formulário num card só: os dois
                 descrevem o conteúdo do formulário escolhido. -->
            <fieldset class="gs-acesso-bloco gs-if-bloco">
                <legend class="gs-acesso-legenda gs-if-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span>
                    <span>Informações do formulário</span>
                </legend>
                <!-- Check-list herdada da modalidade de formulário: somente leitura (§11),
                     num quadro de destaque acima das colunas de campos. -->
                <section class="gs-fm-checklist" aria-labelledby="gs-if-checklist-titulo">
                    <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
                    <div class="gs-fm-checklist-texto">
                        {#if checklistHerdada.itens.length > 0}
                            <h3 id="gs-if-checklist-titulo" class="gs-fm-checklist-titulo">
                                Check-list herdada{checklistHerdada.nome ? ` “${checklistHerdada.nome}”` : ''}
                            </h3>
                            <ol class="gs-fm-checklist-lista">
                                {#each checklistHerdada.itens as item (item.ordem)}
                                    <li>{item.texto}</li>
                                {/each}
                            </ol>
                        {:else}
                            <h3 id="gs-if-checklist-titulo" class="gs-fm-checklist-titulo">Check-list</h3>
                            <p class="sys-muted">A modalidade de formulário escolhida não tem check-list.</p>
                        {/if}
                    </div>
                </section>
                {#if campos.length > 0}
                    <!-- O Título da modalidade já está no seletor acima: aqui só os
                         campos, agrupados pelas colunas da modalidade. -->
                    <!-- Uma coluna da modalidade = uma coluna na tela, lado a lado
                         (no celular, empilhadas), como na Modalidade de informe. -->
                    <div class="gs-if-linhas">
                    {#each gradeFormulario as linhaGrade (linhaGrade.linha)}
                    <div class="gs-fm-colunas">
                    {#each linhaGrade.colunas as coluna, indiceColuna (coluna)}
                    {@const camposColuna = campos.filter((campo) => campo.linha === linhaGrade.linha && campo.coluna === coluna)}
                    {@const tituloColuna = coluna || (colunasFormulario.length > 1 ? `Coluna ${indiceColuna + 1}` : 'Campos do formulário')}
                    {@const idColuna = `gs-if-coluna-${linhaGrade.linha}-${indiceColuna}`}
                    <!-- Cada coluna da modalidade é um card com faixa escura; a coluna só
                         do acompanhante ganha o ícone de retorno. -->
                    <section class="gs-fm-coluna" aria-labelledby={idColuna}>
                        <h3 class="gs-fm-coluna-cabecalho" id={idColuna}>
                            <span class="gs-fm-coluna-icone" aria-hidden="true">
                                {#if camposColuna.length > 0 && camposColuna.every((campo) => campo.responsavel === 'acompanhante')}
                                    <RefreshOutline />
                                {:else}
                                    <FileLinesOutline />
                                {/if}
                            </span>
                            {tituloColuna}
                        </h3>
                        <div class="gs-fm-coluna-corpo">
                        {#each camposColuna as campo (campo.chave)}
                            {#if campo.tipo === 'rotulo'}
                                <!-- Rótulo: texto de apoio (campo da grade ou rótulo da Enquete), sem resposta. -->
                                <p class="sys-muted">{campo.nome}</p>
                            {:else if campo.responsavel === 'acompanhante'}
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
                            {:else if campo.tipo === 'curricular'}
                                <SeletorCurricular {config} rotulo={campo.nome} obrigatorio bind:valor={campo.valor} />
                            {:else}
                                <label class="sys-label" for={`gs-if-area-${campo.chave}`}>
                                    {campo.nome}<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                                </label>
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
                                            Nenhuma legenda nesta modalidade de legenda. Cadastre a legenda em
                                            <strong>Modalidade de fluxo, check-list e legenda</strong>.
                                        </p>
                                    {:else if campo.multipla}
                                        <!-- Seleção múltipla (marcada na modalidade): uma ou mais legendas. -->
                                        <MultiSelect rotulo={`${campo.nome} — legendas escolhidas (${titulosDoCampo(campo).length})`}
                                            opcoes={legendasDoCampo(campo).map((legenda) => ({
                                                id: Number(legenda.id),
                                                nome: `${legenda.title}${legenda.sigla ? ` — ${legenda.sigla}` : ''}`,
                                            }))}
                                            bind:selecionados={() => idsLegendas(campo), (ids) => definirLegendas(campo, ids)}
                                            textoVazio="Nenhuma legenda nesta modalidade de legenda." />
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
                        </div>
                    </section>
                    {/each}
                    </div>
                    {/each}
                    </div>
                {:else if modalidadeSelecionado}
                    <p class="sys-muted">A modalidade escolhida não tem campos do formulário.</p>
                {/if}
            </fieldset>
            {/if}

            <!-- As ações também dependem da modalidade: sem ela não há o que
                 limpar nem encaminhar. -->
            <div class="sys-dialogo-rodape gs-fm-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno"
                        onclick={() => { fecharFormulario(); aoCancelar(); }}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando} aria-busy={salvando}>
                    {registro
                        ? 'Salvar alterações'
                        : ehEnquete ? 'Encaminhar enquete'
                        : emLote ? `Encaminhar ${selecionadosLote.length} formulário(s)` : 'Encaminhar formulário'}
                </button>
            </div>
            </div>
            </dialog>
            {/if}
        </form>
    {/if}
    </PainelServico>

    <!-- A lista da etapa fica no fim do próprio formulário, como no Novo grupo
         (§13), em card com accordion; a seção Cadastrados da etapa Informe deixa
         de existir. -->
    <!-- Os informes cadastrados são do gestor e do técnico acadêmico com o
         Informe liberado nas Autorizações; os demais veem só o formulário. -->
    {#if config.podeGerirInforme === true}
    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">Formulários cadastrados</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <ListaInformes {config} versao={versaoInformes}
                aoEditar={aoEditar} aoErro={aoErro} aoSucesso={excluiu} />
        </div>
    </details>
    {/if}
</div>

{#snippet modalEnquete()}
    <!-- Mesmo desenho do modal da Nova enquete (gs-fm-*): check-list herdada,
         páginas e perguntas, metadados, período de resposta e destinatários. -->
    {#if checklistHerdada.itens.length > 0}
        <section class="gs-fm-checklist" aria-labelledby="gs-if-enq-checklist">
            <span class="gs-fm-checklist-icone" aria-hidden="true"><ClipboardCheckOutline /></span>
            <div class="gs-fm-checklist-texto">
                <h3 id="gs-if-enq-checklist" class="gs-fm-checklist-titulo">
                    Check-list herdada{checklistHerdada.nome ? ` “${checklistHerdada.nome}”` : ''}
                </h3>
                <ol class="gs-fm-checklist-lista">
                    {#each checklistHerdada.itens as item (item.ordem)}
                        <li>{item.texto}</li>
                    {/each}
                </ol>
            </div>
        </section>
    {/if}

    <fieldset class="gs-acesso-bloco gs-if-bloco">
        <legend class="gs-acesso-legenda gs-if-legenda">
            <span class="gs-acesso-numero" aria-hidden="true">2</span>
            <span>Páginas, perguntas e relacionamentos</span>
        </legend>
        <p class="sys-muted">Cada destinatário responde com as próprias respostas.</p>
        {#if perguntasEnvio.length === 0}
            <p class="sys-muted">A modalidade não tem perguntas cadastradas.</p>
        {:else}
            <!-- Cada pergunta com a caixa de seleção; o "Relacionar com" aplica às
                 marcadas (característica social, função cognitiva, legenda, usuários,
                 curso, unidade didática, ementa, conteúdo curricular e competência). -->
            <!-- Os metadados curriculares (curso, unidade, ementa e conteúdo) não têm
                 mais campo próprio no modal: são relacionados a cada pergunta aqui, com
                 as opções do cadastro inteiro. -->
            <RelacionarPerguntas {config} bind:perguntas={perguntasEnvio} idBase="gs-if-enq-rel" />
        {/if}
    </fieldset>

    <fieldset class="gs-acesso-bloco gs-if-bloco">
        <legend class="gs-acesso-legenda gs-if-legenda">
            <span class="gs-acesso-numero" aria-hidden="true">3</span>
            <span>Período de resposta e destinatários</span>
        </legend>
        <div class="gs-fm-colunas">
            <section class="gs-fm-coluna" aria-labelledby="gs-if-enq-periodo">
                <h3 class="gs-fm-coluna-cabecalho" id="gs-if-enq-periodo">
                    <span class="gs-fm-coluna-icone" aria-hidden="true"><CalendarWeekOutline /></span>
                    Período de resposta
                </h3>
                <div class="gs-fm-coluna-corpo">
                    <label class="sys-label" for="gs-if-enq-inicio">
                        Data de abertura<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                    </label>
                    <input id="gs-if-enq-inicio" class="sys-campo" type="date" required bind:value={dataInicio} />
                    <label class="sys-label" for="gs-if-enq-fim">
                        Data de encerramento<span class="gs-fm-obrigatorio" aria-hidden="true"> *</span>
                    </label>
                    <input id="gs-if-enq-fim" class="sys-campo" type="date" required min={dataInicio || undefined}
                        bind:value={dataFim} />
                </div>
            </section>
        </div>
        <section class="gs-fm-coluna" aria-labelledby="gs-if-enq-destinatarios">
            <h3 class="gs-fm-coluna-cabecalho" id="gs-if-enq-destinatarios">
                <span class="gs-fm-coluna-icone" aria-hidden="true"><UsersOutline /></span>
                Destinatários
            </h3>
            <div class="gs-fm-coluna-corpo">
                <DestinatariosEnquete subturmas={subturmasLote} usuarios={usuariosLote}
                    bind:subturmaids={subturmaidsLote} bind:removidos={removidosLote}
                    bind:adicionados={adicionadosLote} idPrefixo="gs-if-enq" />
                <p class="sys-muted">Quem encaminha é retirado automaticamente dos destinatários.</p>
            </div>
        </section>
    </fieldset>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo={registro ? 'Salvar formulário' : ehEnquete ? 'Encaminhar enquete' : 'Encaminhar formulário'}
    mensagem={registro
        ? `Salvar as alterações do formulário "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`
        : ehEnquete
            ? `Encaminhar o formulário "${codigo.trim()}" a ${totalDestinatarios} destinatário(s) (quem encaminha é retirado da lista)? Cada um responde às perguntas com as próprias respostas, de ${dataInicio.split('-').reverse().join('/')} a ${dataFim.split('-').reverse().join('/')}; o fluxo começa depois da primeira resposta. A ação será registrada no histórico de auditoria.`
        : emLote
            ? `Criar ${selecionadosLote.length} formulário(s) do tipo "${tipoSelecionado?.name ?? ''}", um para cada usuário da seleção (cada um como acompanhante do seu; quem encaminha é retirado da lista), e encaminhá-los à primeira análise? Cada formulário recebe o próprio Título (Formulário_ + 4 números) e uma linha no histórico de auditoria.`
            : `Registrar o formulário "${codigo.trim()}" do tipo "${tipoSelecionado?.name ?? ''}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar={registro ? 'Salvar' : 'Encaminhar'}
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <!-- No envio por subturma o servidor gera um Título por informe. -->
        {#if !emLote}
            <CodigoConfirmacao id="gs-if-codigo-confirmacao" bind:valor={codigo}
                ajuda="Gerado automaticamente como Formulário_ + 4 números." />
        {/if}
    {/snippet}
</DialogoConfirmacao>
