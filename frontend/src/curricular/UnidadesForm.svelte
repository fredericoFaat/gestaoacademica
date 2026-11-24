<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from '../gestao/CadastroPlano.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { BookOpenOutline, FileDocOutline, ListOutline } from 'flowbite-svelte-icons';
    import type { Competencia, Opcao } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import type {
        Ementa,
        EntidadeUnidade,
        RegistroUnidade,
        UnidadeCurricular,
    } from './types';

    let {
        config,
        entidade,
        registro = null,
        versao = 0,
        aoSalvo,
        aoCancelar,
        aoEditar,
        aoDetalhar,
        aoErro,
    }: {
        config: ConfigApp;
        entidade: EntidadeUnidade;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroUnidade | null;
        /** Muda a cada gravação para a lista embutida recarregar. */
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroUnidade) => void;
        aoDetalhar: (registro: RegistroUnidade, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    // Tipos fixos da unidade didática (espelhados em unidades::TIPOS_UNIDADE): a
    // etapa oferece estas quatro categorias, sem dropdown de tipos cadastrados.
    const TIPOS_UNIDADE = [
        'Disciplina',
        'Estágio supervisionado',
        'Atividade complementar',
        'Projeto didático',
    ];
    // Título da lista de cadastrados embutida no fim de cada etapa Novo (§13).
    // Categorias fixas do conteúdo curricular (espelho de unidades::TIPOS_CONTEUDO).
    const TIPOS_CONTEUDO = ['Conceitual', 'Procedimental', 'Atitudinal'];
    const ROTULO: Record<EntidadeUnidade, string> = {
        unidade: 'Unidade didática',
        ementa: 'Ementa',
        elemento: 'Conteúdo curricular',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional da unidade didática (até 8 caracteres), como nos demais cadastros.
    let sigla = $state('');
    // Cor da unidade didática na matriz da programação (espelho de
    // unidades::CORES e das variáveis --gs-cor-* de styles/theme.css).
    // A tela manda a chave; vazio = sem cor.
    const CORES_UNIDADE = [
        { chave: 'azul', rotulo: 'Azul' },
        { chave: 'verde', rotulo: 'Verde' },
        { chave: 'ambar', rotulo: 'Âmbar' },
        { chave: 'vermelho', rotulo: 'Vermelho' },
        { chave: 'roxo', rotulo: 'Roxo' },
        { chave: 'turquesa', rotulo: 'Turquesa' },
        { chave: 'rosa', rotulo: 'Rosa' },
        { chave: 'cinza', rotulo: 'Cinza' },
    ];
    let cor = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let tiponome = $state('');
    // Ocupações da unidade didática (opcionais). Os perfis por competências e as
    // certificações não são escolhidos: vêm das ocupações (o serviço grava a união).
    type OcupacaoUnidade = Opcao & { perfis: Opcao[]; certificacoes: Opcao[] };
    let ocupacaoids = $state<number[]>([]);
    let ocupacoes = $state<OcupacaoUnidade[]>([]);
    /** União sem repetição, na ordem das ocupações escolhidas. */
    function herdadosDas(chave: 'perfis' | 'certificacoes'): Opcao[] {
        const vistos = new Map<number, Opcao>();
        for (const id of ocupacaoids) {
            for (const item of ocupacoes.find((o) => o.id === id)?.[chave] ?? []) {
                if (!vistos.has(item.id)) vistos.set(item.id, item);
            }
        }
        return [...vistos.values()];
    }
    let perfisHerdados = $derived(herdadosDas('perfis'));
    let certificacoesHerdadas = $derived(herdadosDas('certificacoes'));
    let unidadecurricularids = $state<number[]>([]);
    let ementaids = $state<number[]>([]);
    let competenciaids = $state<number[]>([]);
    // Filtro do multiselect de competências pela modalidade de competência (0 = todas).
    let modalidadeFiltro = $state(0);
    let tipoconteudonome = $state('');
    // Te/Pr: a natureza do conteúdo curricular (ao menos uma marcada).
    let teoria = $state(false);
    let pratica = $state(false);

    let unidades = $state<UnidadeCurricular[]>([]);
    let ementas = $state<Ementa[]>([]);
    let competencias = $state<Competencia[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    // Padrão do plano de aprendizagem (CadastroPlano): prefixo do Título, "Usado
    // por" (ementas da unidade; conteúdos da ementa) e os números da barra.
    const PREFIXO_ETAPA: Record<string, string> = {
        unidade: 'Unidade_didática_',
        ementa: 'Ementa_',
        elemento: 'Conteúdo_curricular_',
    };
    let idEditado = $derived(editando && registro ? Number((registro as { id: number }).id) : 0);
    let ehUnidade = $derived(entidade === 'unidade');
    let ehEmenta = $derived(entidade === 'ementa');
    let ehElemento = $derived(entidade === 'elemento');
    // A ementa e o conteúdo curricular não têm campo Nome: o código é o rótulo.
    let semNome = $derived(entidade === 'ementa' || entidade === 'elemento');
    // Nome exibido nas confirmações: o registro sem nome é identificado pelo código.
    let rotuloRegistro = $derived(nome.trim() || codigo);
    // Os multiselects mostram só o Título (§6): o nome é o próprio código e
    // repeti-lo no rótulo não acrescenta nada.
    let opcoesUnidades = $derived<Opcao[]>(
        unidades.map((unidade) => ({ id: unidade.id, nome: unidade.title })),
    );
    // As quatro fixas; um tipo antigo do registro em edição entra como opção
    // extra para a gravação não trocar a categoria em silêncio.
    let opcoesTipoUnidade = $derived<string[]>(
        tiponome && !TIPOS_UNIDADE.includes(tiponome) ? [...TIPOS_UNIDADE, tiponome] : TIPOS_UNIDADE,
    );
    let opcoesEmentas = $derived<Opcao[]>(
        ementas.map((ementa) => ({ id: ementa.id, nome: ementa.title })),
    );
    // Modalidades presentes nas competências carregadas, na ordem do nome.
    let modalidadesCompetencia = $derived.by(() => {
        const mapa = new Map<number, string>();
        for (const competencia of competencias) {
            (competencia.modalidadeids ?? []).forEach((id, indice) => {
                if (!mapa.has(id)) {
                    mapa.set(id, competencia.modalidades?.[indice] ?? `Modalidade ${id}`);
                }
            });
        }
        return [...mapa.entries()]
            .map(([id, nome]) => ({ id, nome }))
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'));
    });
    // Mantém o nome das competências já selecionadas mesmo quando o filtro as esconde.
    let nomesCompetencias = $derived<Record<number, string>>(
        Object.fromEntries(competencias.map((competencia) => [competencia.id, competencia.title])),
    );
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias
            .filter((competencia) => modalidadeFiltro === 0
                || (competencia.modalidadeids ?? []).includes(modalidadeFiltro))
            .map((competencia) => ({ id: competencia.id, nome: competencia.title })),
    );
    // As três fixas; um tipo legado do registro em edição entra como opção extra,
    // para a gravação não trocar a categoria em silêncio.
    let opcoesTipoConteudo = $derived<string[]>(
        tipoconteudonome && !TIPOS_CONTEUDO.includes(tipoconteudonome)
            ? [...TIPOS_CONTEUDO, tipoconteudonome] : TIPOS_CONTEUDO,
    );
    // Sem a base da etapa não há como cadastrar o próximo nível do currículo.
    let semBase = $derived(
        (ehEmenta && unidades.length === 0)
        || (ehElemento && ementas.length === 0),
    );

    let usadoPor = $derived.by<string[]>(() => {
        if (idEditado <= 0) return [];
        if (ehUnidade) return ementas.filter((e) => e.unidadecurricularids.includes(idEditado)).map((e) => e.title || e.name);
        if (ehEmenta) return ementas.find((e) => e.id === idEditado)?.elementos ?? [];
        return [];
    });
    let camposTotal = $derived(ehUnidade ? 4 : ehEmenta ? 2 : 5);
    let camposPreenchidos = $derived(
        (ehUnidade
            ? [tiponome !== '', sigla.trim() !== '', descricao.trim() !== '', ocupacaoids.length > 0]
            : ehEmenta
                ? [unidadecurricularids.length > 0, descricao.trim() !== '']
                : [ementaids.length > 0, competenciaids.length > 0, tipoconteudonome !== '', teoria || pratica,
                    descricao.trim() !== '']).filter(Boolean).length,
    );
    const escolhidas = (opcoes: Opcao[], ids: number[]): Opcao[] => opcoes.filter((o) => ids.includes(o.id));

    /** Carrega o currículo e, no elemento, também as competências. */
    onMount(async () => {
        const lista = await operationApi<{
            unidades: UnidadeCurricular[];
            ementas: Ementa[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar');
        if (!lista.ok) {
            carregando = false;
            erro = lista.error;
            return;
        }
        unidades = lista.unidades;
        ementas = lista.ementas;

        // Competências do conteúdo curricular.
        if (entidade === 'elemento') {
            const listaCompetencias = await operationApi<{ competencias: Competencia[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar');
            if (!listaCompetencias.ok) {
                carregando = false;
                erro = listaCompetencias.error;
                return;
            }
            competencias = listaCompetencias.competencias ?? [];
        }
        // Ocupações da unidade, com os perfis e as certificações de cada uma (o que
        // a unidade herda).
        if (entidade === 'unidade') {
            type Linha = { id: number; title: string; perfilids?: number[]; perfis?: string[];
                certificacaoids?: number[]; certificacoes?: string[] };
            const listaEstrutura = await operationApi<{ ocupacoes: Linha[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar');
            if (!listaEstrutura.ok) {
                carregando = false;
                erro = listaEstrutura.error;
                return;
            }
            const pares = (ids: number[] = [], nomes: string[] = []): Opcao[] =>
                ids.map((id, i) => ({ id: Number(id), nome: nomes[i] ?? `#${id}` }));
            ocupacoes = (listaEstrutura.ocupacoes ?? []).map((o) => ({
                id: Number(o.id),
                nome: o.title,
                perfis: pares(o.perfilids, o.perfis),
                certificacoes: pares(o.certificacaoids, o.certificacoes),
            }));
        }
        carregando = false;

        if (registro && registro.entidade === entidade) {
            modalidadeFiltro = 0;
            nome = registro.name;
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            if (registro.entidade === 'unidade') {
                tiponome = registro.tiponome;
                sigla = registro.sigla ?? '';
                // A cor chegou depois da listagem: o registro antigo pode não trazer.
                cor = registro.cor ?? '';
                ocupacaoids = [...(registro.ocupacaoids ?? [])];
            }
            if (registro.entidade === 'ementa') {
                unidadecurricularids = [...registro.unidadecurricularids];
            }
            if (registro.entidade === 'elemento') {
                ementaids = [...registro.ementaids];
                competenciaids = [...registro.competenciaids];
                tipoconteudonome = registro.tiposconteudo?.[0] ?? '';
                teoria = registro.teoria;
                pratica = registro.pratica;
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático da etapa ativa (Unidade_didática_/Ementa_/Conteúdo_curricular_ + 4 números). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'unidade_proximo_codigo', { campo: entidade },
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (ehUnidade && !tiponome) {
            erro = 'Selecione o tipo da unidade didática.';
            return;
        }
        if (ehEmenta && unidadecurricularids.length === 0) {
            erro = 'Selecione ao menos uma unidade didática.';
            return;
        }
        if (ehElemento && ementaids.length === 0) {
            erro = 'Selecione ao menos uma ementa.';
            return;
        }
        // Tipo de conteúdo e natureza (Te/Pr) são opcionais: nem toda atividade do
        // plano é classificada por categoria ou por teoria/prática.
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o nível do currículo. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            // Etapas sem Nome gravam o código como rótulo. A unidade e a ementa também
            // não têm campo de nome: nascem com o Título (código) e, na edição,
            // preservam o nome já cadastrado para não renomear registros antigos.
            name: ehUnidade || ehEmenta || ehElemento
                ? (editando && nome.trim() !== '' ? nome.trim() : codigo.trim())
                : (semNome ? '' : nome.trim()),
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
        };
        if (ehUnidade) {
            dados.tiponome = tiponome;
            dados.sigla = sigla;
            dados.cor = cor;
            dados.ocupacaoids = ocupacaoids;
        }
        if (ehEmenta) {
            dados.unidadecurricularids = unidadecurricularids;
        }
        if (ehElemento) {
            dados.ementaids = ementaids;
            dados.competenciaids = competenciaids;
            dados.tipoconteudonome = tipoconteudonome;
            dados.teoria = teoria;
            dados.pratica = pratica;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'unidade_salvar', { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            tiponome = '';
            sigla = '';
            cor = '';
            ocupacaoids = [];
            descricao = '';
            arquivado = false;
            unidadecurricularids = [];
            ementaids = [];
            competenciaids = [];
            modalidadeFiltro = 0;
            tipoconteudonome = '';
            teoria = false;
            pratica = false;
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        nome = '';
        codigo = '';
        tiponome = '';
        sigla = '';
        cor = '';
        ocupacaoids = [];
        descricao = '';
        arquivado = false;
        unidadecurricularids = [];
        ementaids = [];
        competenciaids = [];
        modalidadeFiltro = 0;
        tipoconteudonome = '';
        teoria = false;
        pratica = false;
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

{#snippet iconeEtapa()}
    {#if ehUnidade}<BookOpenOutline />{:else if ehEmenta}<FileDocOutline />{:else}<ListOutline />{/if}
{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}
        <p class="sys-vazio">
            {#if ehEmenta}
                Nenhuma unidade didática cadastrada. Cadastre uma unidade na etapa
                <strong>Unidade didática</strong> para poder criar uma ementa.
            {:else}
                Cadastre ao menos uma ementa para poder criar um conteúdo curricular.
            {/if}
        </p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="ucr-titulo"
            titulo={editando
                ? `Editar ${ROTULO[entidade].toLowerCase()}: ${codigo}`
                : ehElemento ? 'Novo conteúdo curricular' : `Nova ${ROTULO[entidade].toLowerCase()}`}
            raiz={ROTULO[entidade]} icone={iconeEtapa}
            selos={[
                { texto: editando ? 'Em edição' : 'Novo cadastro', tom: editando ? 'aviso' : 'info' },
                ...(ehUnidade ? [tiponome ? { texto: tiponome, tom: 'info' as const } : { texto: 'Sem tipo', tom: 'aviso' as const }] : []),
                ...(ehUnidade && sigla.trim() ? [{ texto: `Sigla ${sigla.trim()}`, tom: 'neutro' as const }] : []),
                ...(ehElemento && tipoconteudonome ? [{ texto: tipoconteudonome, tom: 'info' as const }] : []),
                ...(ehElemento && (teoria || pratica)
                    ? [{ texto: teoria && pratica ? 'Te/Pr' : teoria ? 'Te' : 'Pr', tom: 'neutro' as const }] : []),
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={camposTotal}
            relacoes={ehUnidade ? [
                { titulo: 'Ocupações', itens: escolhidas(ocupacoes, ocupacaoids),
                    vazio: '',
                    aoRemover: (id: number) => (ocupacaoids = ocupacaoids.filter((x) => x !== id)) },
                // Herdados das ocupações: só leitura (sem Remover).
                { titulo: 'Perfis por competências (herdados)', itens: perfisHerdados, vazio: '' },
                { titulo: 'Certificações (herdadas)', itens: certificacoesHerdadas, vazio: '' },
            ] : ehEmenta ? [
                { titulo: 'Unidades didáticas', itens: escolhidas(opcoesUnidades, unidadecurricularids),
                    vazio: '',
                    aoRemover: (id: number) => (unidadecurricularids = unidadecurricularids.filter((x) => x !== id)) },
            ] : [
                { titulo: 'Ementas', itens: escolhidas(opcoesEmentas, ementaids),
                    vazio: '',
                    aoRemover: (id: number) => (ementaids = ementaids.filter((x) => x !== id)) },
                { titulo: 'Competências', itens: competencias.filter((c) => competenciaids.includes(c.id))
                        .map((c) => ({ id: c.id, nome: nomesCompetencias[c.id] ?? c.title })),
                    vazio: '',
                    aoRemover: (id: number) => (competenciaids = competenciaids.filter((x) => x !== id)) },
            ]}
            seletor={seletorRelacoes}
            tituloSeletor={ehUnidade ? 'Ocupações' : ehEmenta ? 'Unidades didáticas da ementa' : 'Ementas e competências'}
            usadoPor={ehUnidade ? {
                titulo: 'Ementas da unidade didática',
                itens: usadoPor,
                vazio: editando ? 'Nenhuma ementa cita esta unidade.' : '',
            } : ehEmenta ? {
                titulo: 'Conteúdos curriculares da ementa',
                itens: usadoPor,
                vazio: editando ? 'Nenhum conteúdo curricular usa esta ementa.' : '',
            } : null}
            indicadores={[
                ...(ehUnidade ? [{ rotulo: 'Ementas', texto: String(usadoPor.length) }] : []),
                ...(ehEmenta ? [{ rotulo: 'Conteúdos', texto: String(usadoPor.length) }] : []),
                ...(ehElemento ? [{ rotulo: 'Competências', texto: String(competenciaids.length) }] : []),
                { rotulo: 'Campos', texto: `${camposPreenchidos} / ${camposTotal}`,
                    percentual: Math.round((camposPreenchidos * 100) / camposTotal) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="ucr-titulo-campo" bind:valor={codigo} prefixo={PREFIXO_ETAPA[entidade]} ajuda={false} />
                {#if ehUnidade}
                    <fieldset class="gs-tipos-unidade">
                        <legend class="sys-label">Tipo de unidade didática</legend>
                        {#each opcoesTipoUnidade as tipo (tipo)}
                            <label class="gs-tipo-unidade">
                                <input type="radio" name="ucr-tipo" value={tipo} required
                                    checked={tiponome === tipo}
                                    onchange={() => (tiponome = tipo)} />
                                <span>{tipo}</span>
                            </label>
                        {/each}
                    </fieldset>
                    <label class="sys-label" for="ucr-sigla">Sigla (opcional)</label>
                    <input id="ucr-sigla" class="sys-campo" type="text" maxlength="8"
                        autocomplete="off" bind:value={sigla} placeholder="Até 8 caracteres" />
                    <label class="sys-label" for="ucr-cor">Cor na matriz da programação</label>
                    <select id="ucr-cor" class="sys-selecao" bind:value={cor}>
                        <option value="">Sem cor</option>
                        {#each CORES_UNIDADE as opcao (opcao.chave)}
                            <option value={opcao.chave}>{opcao.rotulo}</option>
                        {/each}
                    </select>
                {/if}
                {#if ehElemento}
                    <fieldset class="gs-tipos-unidade">
                        <legend class="sys-label">Tipo de conteúdo curricular (opcional)</legend>
                        {#each opcoesTipoConteudo as tipo (tipo)}
                            <label class="gs-tipo-unidade">
                                <input type="radio" name="ucr-tipo-conteudo" value={tipo}
                                    checked={tipoconteudonome === tipo}
                                    onchange={() => (tipoconteudonome = tipo)} />
                                <span>{tipo}</span>
                            </label>
                        {/each}
                    </fieldset>
                    <fieldset class="gs-te-pr">
                        <legend class="sys-label">Abordagem (opcional)</legend>
                        <label class="gs-te-pr-opcao">
                            <input type="checkbox" class="sys-caixa-selecao" bind:checked={teoria} />
                            Te (teoria)
                        </label>
                        <label class="gs-te-pr-opcao">
                            <input type="checkbox" class="sys-caixa-selecao" bind:checked={pratica} />
                            Pr (prática)
                        </label>
                    </fieldset>
                {/if}
                <label class="sys-label" for="ucr-descricao">Descrição</label>
                <textarea id="ucr-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="ucr-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet seletorRelacoes()}
    {#if ehUnidade}
        <MultiSelect rotulo="Ocupações" opcoes={ocupacoes}
            bind:selecionados={ocupacaoids} textoVazio="Nenhuma ocupação cadastrada." />
    {:else if ehEmenta}
        <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades}
            bind:selecionados={unidadecurricularids} textoVazio="Nenhuma unidade didática cadastrada." />
    {:else}
        <MultiSelect rotulo="Ementas" opcoes={opcoesEmentas}
            bind:selecionados={ementaids} textoVazio="Nenhuma ementa cadastrada." />
        <label class="sys-label" for="ucr-modalidade-competencia">Modalidade de competência</label>
        <select id="ucr-modalidade-competencia" class="sys-selecao" bind:value={modalidadeFiltro}>
            <option value={0}>Todas as modalidades</option>
            {#each modalidadesCompetencia as modalidade (modalidade.id)}
                <option value={modalidade.id}>{modalidade.nome}</option>
            {/each}
        </select>
        <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
            bind:selecionados={competenciaids} nomes={nomesCompetencias}
            textoVazio={modalidadeFiltro === 0
                ? 'Nenhuma competência cadastrada.'
                : 'Nenhuma competência nesta modalidade.'} />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if editando}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<style>
    /* Te/Pr: duas caixas lado a lado, no mesmo padrão dos demais campos. */
    .gs-te-pr {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem 1.25rem;
        margin: 0;
        padding: 0;
        border: 0;
    }
    .gs-te-pr .sys-label {
        flex-basis: 100%;
        margin: 0;
    }
    .gs-te-pr-opcao {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        cursor: pointer;
    }
    /* Tipo da unidade: quatro categorias fixas em seleção única. */
    .gs-tipos-unidade {
        display: grid;
        gap: 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.6rem 0.75rem;
    }
    .gs-tipo-unidade {
        display: flex;
        align-items: center;
        gap: 0.5rem;
    }
</style>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${rotuloRegistro}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${rotuloRegistro.trim() || `${PREFIXO_ETAPA[entidade]} (próximo número)`}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

