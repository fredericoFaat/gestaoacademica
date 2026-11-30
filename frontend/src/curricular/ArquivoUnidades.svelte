<script lang="ts">
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { enviarArquivo, operationApi, TEMPO_LIMITE_LONGO_MS } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import type { Competencia } from '../lib/types';
    import type {
        AnaliseArquivo,
        CatalogoArquivo,
        Ementa,
        EmentaArquivo,
        MapeamentosArquivo,
        PendenciaArquivo,
        PlanoArquivo,
        ResultadoArquivo,
        TipoUnidadeCurricular,
        UnidadeCurricular,
    } from './types';

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: recarrega as listas e mostra o toast. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    /** URL do endpoint de análise (prévia); a gravação passa por ajax/api.php. */
    let arquivoUrl = $derived(String(config.arquivoUrl ?? ''));

    let arquivo = $state<File | null>(null);
    let entrada: HTMLInputElement | undefined = $state();
    let analisando = $state(false);
    let importando = $state(false);
    let erro = $state('');
    let analise = $state<AnaliseArquivo | null>(null);
    let resultado = $state<ResultadoArquivo | null>(null);
    let confirmar = $state(false);
    let catalogo = $state<CatalogoArquivo | null>(null);
    let carregandoCatalogo = $state(false);
    let erroCatalogo = $state('');
    let mapeamentos = $state<MapeamentosArquivo>(mapeamentosVazios());

    let pendencias: PendenciaArquivo[] = $derived(analise?.pendencias ?? []);
    let avisos = $derived(pendencias.filter((p) => p.tipo === 'aviso'));
    /** Rótulos da Caracterização, espelho de `unidades::PROJETO_CAMPOS`. */
    const CAMPOS_PROJETO: { chave: string; rotulo: string }[] = [
        { chave: 'contextualizacao', rotulo: 'Contextualização' },
        { chave: 'relevancia', rotulo: 'Relevância do projeto' },
        { chave: 'problema', rotulo: 'Problema identificado' },
    ];
    /** Documento da ficha do projeto didático, e não o plano com ementas. */
    function ehProjeto(plano: PlanoArquivo): boolean {
        return plano.tipo === 'projeto';
    }
    /** Erros que a seleção de uma referência já resolveu saem da lista. */
    const ERROS_REFERENCIA = new Set([
        'arquivo_erro_tipo_uc_inexistente',
        'arquivo_erro_tipo_conteudo_inexistente',
        'arquivo_erro_competencia_inexistente',
    ]);
    let totalConteudos = $derived(
        (analise?.planos ?? []).reduce(
            (soma, plano) => soma + (plano.ementas ?? []).reduce((n, ementa) => n + ementa.conteudos.length, 0),
            0,
        ),
    );
    let totalEmentas = $derived(
        (analise?.planos ?? []).reduce((soma, plano) => soma + (plano.ementas ?? []).length, 0),
    );
    let totalProjetos = $derived((analise?.planos ?? []).filter(ehProjeto).length);

    /** Referências que ainda precisam de uma escolha para liberar a gravação. */
    let faltamMapeamentos = $derived.by(() => {
        for (const plano of analise?.planos ?? []) {
            // A unidade escolhida traz o próprio tipo; só falta o tipo quando
            // não há unidade mapeada e o documento não o identificou.
            if (!plano.tiporesolvido && !unidadeDoPlano(plano)
                && !mapeamentos.tipounidade[plano.tipochave]) return true;
            for (const ementa of plano.ementas ?? []) {
                for (const conteudo of ementa.conteudos) {
                    if (!conteudo.tiporesolvido && !mapeamentos.tipoconteudo[conteudo.tipochave]) return true;
                    if (conteudo.competenciasnaoidentificadas.some((ref) => !mapeamentos.competencia[ref])) {
                        return true;
                    }
                }
            }
        }
        return false;
    });
    let erros = $derived(pendencias.filter((p) => p.tipo === 'erro'
        && !(ERROS_REFERENCIA.has(p.codigo ?? '') && !faltamMapeamentos)));
    let podeImportar = $derived(Boolean(analise) && !analise?.estrutural && !faltamMapeamentos && !importando);
    let haReferencias = $derived((analise?.planos ?? []).some((plano) =>
        !plano.tiporesolvido
        || !plano.unidadeexistente
        || (plano.ementas ?? []).some((ementa) =>
            !ementa.existente
            || ementa.conteudos.some((conteudo) =>
                !conteudo.tiporesolvido || conteudo.competenciasnaoidentificadas.length > 0,
            ),
        ),
    ));

    /** Mapa vazio das escolhas da prévia, para cada documento analisado. */
    function mapeamentosVazios(): MapeamentosArquivo {
        return { unidades: {}, ementas: {}, tipounidade: {}, tipoconteudo: {}, competencia: {} };
    }

    /** Carrega os cadastros que alimentam as seleções das referências. */
    async function carregarCatalogo(): Promise<void> {
        if (catalogo || carregandoCatalogo) return;
        carregandoCatalogo = true;
        erroCatalogo = '';
        const [lista, listaCompetencias] = await Promise.all([
            operationApi<{
                tipos: TipoUnidadeCurricular[];
                tiposconteudo: { id: number; name: string; title: string }[];
                unidades: UnidadeCurricular[];
                ementas: Ementa[];
            }>(config.apiUrl, config.sesskey, 'unidade_listar'),
            operationApi<{ competencias: Competencia[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            ),
        ]);
        carregandoCatalogo = false;
        if (!lista.ok) {
            erroCatalogo = lista.error;
            return;
        }
        if (!listaCompetencias.ok) {
            erroCatalogo = listaCompetencias.error;
            return;
        }
        catalogo = {
            tipos: lista.tipos,
            tiposconteudo: lista.tiposconteudo,
            unidades: lista.unidades,
            ementas: lista.ementas,
            competencias: listaCompetencias.competencias,
        };
    }

    function selecionarTipoUnidade(chave: string, evento: Event): void {
        const valor = Number((evento.currentTarget as HTMLSelectElement).value);
        if (valor > 0) mapeamentos.tipounidade[chave] = valor;
        else delete mapeamentos.tipounidade[chave];
    }

    function selecionarUnidade(indice: number, evento: Event): void {
        const valor = Number((evento.currentTarget as HTMLSelectElement).value);
        if (valor > 0) mapeamentos.unidades[indice] = valor;
        else delete mapeamentos.unidades[indice];
        // As ementas oferecidas são as da unidade escolhida: trocar a unidade
        // invalida a seleção anterior.
        delete mapeamentos.ementas[indice];
    }

    function selecionarEmenta(plano: number, ementa: number, evento: Event): void {
        const valor = Number((evento.currentTarget as HTMLSelectElement).value);
        if (valor > 0) {
            mapeamentos.ementas[plano] ??= {};
            mapeamentos.ementas[plano][ementa] = valor;
        } else if (mapeamentos.ementas[plano]) {
            delete mapeamentos.ementas[plano][ementa];
        }
    }

    function selecionarTipoConteudo(chave: string, evento: Event): void {
        const valor = Number((evento.currentTarget as HTMLSelectElement).value);
        if (valor > 0) mapeamentos.tipoconteudo[chave] = valor;
        else delete mapeamentos.tipoconteudo[chave];
    }

    function selecionarCompetencia(referencia: string, evento: Event): void {
        const valor = Number((evento.currentTarget as HTMLSelectElement).value);
        if (valor > 0) mapeamentos.competencia[referencia] = valor;
        else delete mapeamentos.competencia[referencia];
    }

    function unidadeDoPlano(plano: PlanoArquivo): UnidadeCurricular | undefined {
        const id = mapeamentos.unidades[plano.indice] || plano.unidadeid;
        return (catalogo?.unidades ?? []).find((unidade) => unidade.id === id);
    }

    function ementasDaUnidade(plano: PlanoArquivo): Ementa[] {
        const unidade = unidadeDoPlano(plano);
        return unidade
            ? (catalogo?.ementas ?? []).filter((ementa) => ementa.unidadecurricularids.includes(unidade.id))
            : [];
    }

    function ementaDoPlano(plano: PlanoArquivo, ementa: { indice: number }): Ementa | undefined {
        const id = mapeamentos.ementas[plano.indice]?.[ementa.indice];
        return (catalogo?.ementas ?? []).find((opcao) => opcao.id === id);
    }

    function unidadeVinculada(plano: PlanoArquivo): boolean {
        return Boolean(plano.unidadeexistente || mapeamentos.unidades[plano.indice]);
    }

    /** Escolha do documento: a análise anterior deixa de valer. */
    function escolher(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        arquivo = campo.files?.[0] ?? null;
        analise = null;
        resultado = null;
        erro = '';
        mapeamentos = mapeamentosVazios();
    }

    /** Baixa o ODT modelo servido pelo mesmo endpoint da análise. */
    function baixarExemplo(): void {
        if (!arquivoUrl) return;
        const url = new URL(arquivoUrl, window.location.href);
        url.searchParams.set('exemplo', '1');
        url.searchParams.set('sesskey', config.sesskey);
        window.location.assign(url.toString());
    }

    /** Envia o documento para a análise (nada é gravado) e mostra a prévia. */
    async function analisar(): Promise<void> {
        if (!arquivo || analisando) return;
        analisando = true;
        erro = '';
        analise = null;
        resultado = null;
        try {
            const corpo = await enviarArquivo<AnaliseArquivo>(
                arquivoUrl,
                config.sesskey,
                arquivo,
                'Não foi possível analisar o documento.',
            );
            if (!corpo.ok) {
                erro = corpo.error;
                return;
            }
            analise = corpo;
            mapeamentos = mapeamentosVazios();
            void carregarCatalogo();
        } finally {
            analisando = false;
        }
    }

    /** Abre a confirmação de gravação (§8/§9); nada é gravado antes do aceite. */
    function pedirImportacao(): void {
        if (!podeImportar) return;
        confirmar = true;
    }

    /** Grava o documento pelo rascunho guardado na análise. */
    async function importar(): Promise<void> {
        confirmar = false;
        if (!analise) return;
        importando = true;
        erro = '';
        const r = await operationApi<ResultadoArquivo>(
            config.apiUrl, config.sesskey, 'unidade_arquivo_importar', {
                draftitemid: analise.draftitemid,
                mapeamentos,
            },
            TEMPO_LIMITE_LONGO_MS,
        );
        importando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        resultado = {
            unidades: r.unidades,
            ementas: r.ementas,
            conteudos: r.conteudos,
            ignorados: r.ignorados,
        };
        analise = null;
        arquivo = null;
        mapeamentos = mapeamentosVazios();
        if (entrada) entrada.value = '';
        const unidades = r.unidades.map((u) => u.title).join(', ');
        aoSalvo(`Importação concluída: ${unidades}. ${r.ementas} ementa(s) e ${r.conteudos} conteúdo(s) criados.`);
    }
</script>

<div class="gs-arquivo">
    <p class="sys-muted">
        Envie o documento no padrão do plano de unidade didática (<strong>.odt</strong> ou
        <strong>.fodt</strong>), com <em>TÍTULO DA UNIDADE CURRICULAR</em>,
        <em>TÍTULO DAS EMENTA(S)</em> e os blocos <em>B. Desdobramento da(s) ementa(s)</em>.
        Na tabela <em>TÍTULO DOS CONTEÚDOS CURRICULARES</em>, a coluna <em>Abordagem</em> traz
        Te, Pr ou Te - Pr, a coluna <em>Tipo</em> traz C, P ou A e a coluna
        <em>ID da competência</em> é relacionada ao cadastro. Quando uma referência não for
        encontrada, escolha nos cartões da prévia a unidade, a ementa, o tipo ou a competência
        já cadastrada antes de gravar.
    </p>
    <p class="sys-muted">
        O mesmo Arquivo lê a ficha do <strong>projeto didático</strong>: o documento com
        <em>PROJETO DIDÁTICO</em>, a seção <em>CARACTERIZAÇÃO</em> (contextualização,
        relevância e problema identificado), as <em>ATIVIDADES</em> (uma por linha da tabela)
        e os <em>RECURSOS</em>. Sem ementas, ele é classificado como projeto didático, e não
        como disciplina. O título do projeto vem do nome do arquivo; o projeto já cadastrado
        tem a ficha substituída pelo documento.
    </p>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if erroCatalogo}
        <Alerta tom="erro" papel="alert">{erroCatalogo}</Alerta>
    {/if}

    <form class="gs-campos" onsubmit={(evento) => { evento.preventDefault(); void analisar(); }}>
        <label class="sys-label" for="gs-arquivo-documento">Arquivo da unidade didática</label>
        <input id="gs-arquivo-documento" class="sys-campo" type="file" accept=".odt,.fodt"
            bind:this={entrada} onchange={escolher} disabled={analisando} />
        <div class="gs-arquivo-acoes">
            <button type="button" class="sys-botao sys-botao-contorno" onclick={baixarExemplo}>
                Baixar arquivo de exemplo
            </button>
            <button type="submit" class="sys-botao sys-botao-contorno" disabled={!arquivo || analisando}
                aria-busy={analisando}>
                Analisar arquivo
            </button>
        </div>
    </form>

    {#if analisando}
        <p class="sys-muted" role="status" aria-busy="true">Analisando o documento…</p>
    {/if}

    {#if resultado}
        <section class="sys-cartao" aria-label="Importação concluída">
            <div class="sys-cartao-corpo">
                <h3 class="sys-cartao-titulo">Importação concluída</h3>
                <ul class="gs-arquivo-lista">
                    {#each resultado.unidades as unidade (unidade.id)}
                        <li>
                            <strong>{unidade.title}</strong>
                            <Selo tom="neutro">{unidade.novo ? 'nova' : 'já cadastrada'}</Selo>
                        </li>
                    {/each}
                </ul>
                <p class="gs-arquivo-resumo">
                    {resultado.ementas} ementa(s) criada(s) · {resultado.conteudos} conteúdo(s) criado(s)
                    {#if resultado.ignorados > 0}
                        · {resultado.ignorados} já existente(s) preservado(s)
                    {/if}
                </p>
                <p class="sys-muted">Os registros estão em <strong>Cadastrados</strong>, nas etapas de unidade
                    curricular, ementa e conteúdo curricular.</p>
            </div>
        </section>
    {/if}

    {#if analise}
        <div class="gs-arquivo-preview">
            <p class="sys-muted" role="status">
                {analise.arquivo}: {totalProjetos > 0
                    ? `${totalProjetos} projeto(s) didático(s)`
                    : `${analise.planos.length} unidade(s), ${totalEmentas} ementa(s) e ${totalConteudos} conteúdo(s)`}
                reconhecido(s).
            </p>

            {#if haReferencias}
                <Alerta tom="info" papel="status">
                    <p><strong>Relacione as referências do arquivo:</strong></p>
                    <p>
                        Os campos marcados como não identificados podem receber um cadastro já existente.
                        Escolher uma unidade ou ementa existente reaproveita os registros dela; deixar
                        “criar nova” mantém o título lido do documento.
                    </p>
                </Alerta>
                {#if carregandoCatalogo}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando os cadastros…</p>
                {/if}
            {/if}

            {#if erros.length > 0}
                <Alerta tom="erro" papel="alert">
                    <p><strong>Resolva os itens abaixo antes de importar:</strong></p>
                    <ul class="gs-arquivo-lista">
                        {#each erros as pendenciaerro, i (i)}
                            <li>{pendenciaerro.mensagem}</li>
                        {/each}
                    </ul>
                    <p class="sys-muted">
                        As referências não identificadas são resolvidas nos próprios cartões e na tabela
                        de conteúdos; os demais itens dependem do documento.
                    </p>
                </Alerta>
            {/if}

            {#if avisos.length > 0}
                <Alerta tom="aviso" papel="status">
                    <p><strong>Atenção:</strong></p>
                    <ul class="gs-arquivo-lista">
                        {#each avisos as pendenciaaviso, i (i)}
                            <li>{pendenciaaviso.mensagem}</li>
                        {/each}
                    </ul>
                </Alerta>
            {/if}

            {#each analise.planos as plano (plano.indice)}
                {@render cartaoPlano(plano)}
            {/each}

            <div class="gs-arquivo-acoes">
                <button type="button" class="sys-botao sys-botao-primario" onclick={pedirImportacao}
                    disabled={!podeImportar} aria-busy={importando}>
                    Importar unidade didática
                </button>
                {#if !podeImportar && !importando}
                    <p class="sys-muted">
                        {#if faltamMapeamentos}
                            Selecione as referências não identificadas na prévia para liberar a importação.
                        {:else if analise.estrutural}
                            Corrija no documento os itens que não dependem de um cadastro (Te/Pr, unidade sem
                            nome, documento sem ementa ou ficha de projeto vazia) e analise o arquivo de novo.
                        {/if}
                    </p>
                {/if}
            </div>
        </div>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Importar plano de unidade didática"
    mensagem={totalProjetos > 0
        ? `Confirmar a importação de ${totalProjetos} projeto(s) didático(s)? A gravação será registrada no histórico de auditoria.`
        : `Confirmar a importação de ${analise?.planos.length ?? 0} unidade(s), ${totalConteudos} conteúdo(s)? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Importar"
    aoConfirmar={importar}
    aoCancelar={() => (confirmar = false)}
/>

<!-- Cartão de uma unidade lida do documento. -->
{#snippet cartaoPlano(plano: PlanoArquivo)}
    <section class="sys-cartao" aria-label={`${ehProjeto(plano) ? 'Projeto didático' : 'Unidade didática'} ${unidadeDoPlano(plano)?.title ?? plano.unidade}`}>
        <div class="sys-cartao-corpo">
            <h3 class="sys-cartao-titulo">
                {unidadeDoPlano(plano)?.title ?? plano.unidade ?? 'Unidade sem nome'}
                {#if ehProjeto(plano)}
                    <Selo tom="info">Projeto didático</Selo>
                {/if}
                {#if unidadeVinculada(plano)}
                    <Selo tom="neutro">
                        {unidadeDoPlano(plano)?.title ?? plano.unidadecode ?? 'já cadastrada'} · já cadastrada
                    </Selo>
                {:else}
                    <Selo tom="aviso">{ehProjeto(plano) ? 'novo projeto' : 'nova unidade'}</Selo>
                {/if}
            </h3>

            {#if !plano.unidadeexistente}
                <div class="gs-arquivo-escolha">
                    <label class="sys-label" for={`gs-arquivo-unidade-${plano.indice}`}>
                        {ehProjeto(plano) ? 'Projeto didático do arquivo' : 'Unidade didática do arquivo'}
                    </label>
                    <select id={`gs-arquivo-unidade-${plano.indice}`} class="sys-selecao"
                        value={mapeamentos.unidades[plano.indice] ?? 0}
                        onchange={(evento) => selecionarUnidade(plano.indice, evento)}>
                        <option value={0}>
                            {ehProjeto(plano) ? 'Criar novo projeto' : 'Criar nova unidade'}: {plano.unidade || 'sem nome'}
                        </option>
                        {#each catalogo?.unidades ?? [] as unidade (unidade.id)}
                            <option value={unidade.id}>{unidade.title} · {unidade.tiponome}</option>
                        {/each}
                    </select>
                </div>
            {/if}

            {#if !ehProjeto(plano)}
                <dl class="gs-arquivo-ident">
                    <dt>Tipo de unidade didática</dt>
                    <dd>
                        {#if !plano.tiporesolvido && !unidadeDoPlano(plano)}
                            <div class="gs-arquivo-escolha gs-arquivo-escolha-inline">
                                <p class="sys-muted">
                                    Tipo “{plano.tiporef || 'sem código'}” não identificado no cadastro.
                                </p>
                                <select class="sys-selecao"
                                    aria-label={`Tipo de unidade didática para ${plano.unidade || 'a unidade'}`}
                                    value={mapeamentos.tipounidade[plano.tipochave] ?? 0}
                                    onchange={(evento) => selecionarTipoUnidade(plano.tipochave, evento)}>
                                    <option value={0}>Selecione o tipo cadastrado…</option>
                                    {#each catalogo?.tipos ?? [] as tipo (tipo.id)}
                                        <option value={tipo.id}>{tipo.name} · {tipo.title}</option>
                                    {/each}
                                </select>
                            </div>
                        {:else}
                            {unidadeDoPlano(plano)?.tiponome ?? plano.tiponome ?? plano.tiporef}
                            {#if plano.tipocodigo}
                                <span class="sys-muted">{plano.tipocodigo}</span>
                            {/if}
                            {#if plano.tipopadrao}
                                <Selo tom="aviso">padrão do sistema</Selo>
                            {/if}
                        {/if}
                    </dd>
                </dl>
            {/if}

            {#if ehProjeto(plano)}
                <div class="gs-arquivo-projeto">
                    <h4 class="gs-arquivo-ementa">Caracterização do projeto</h4>
                    <dl class="gs-arquivo-ident">
                        {#each CAMPOS_PROJETO as campo (campo.chave)}
                            <dt>{campo.rotulo}</dt>
                            <dd>{plano.projetocampos?.[campo.chave] || SEM_DATA}</dd>
                        {/each}
                    </dl>

                    <h4 class="gs-arquivo-ementa">
                        Atividades
                        <span class="sys-muted">({(plano.projetoatividades ?? []).length} atividade(s))</span>
                    </h4>
                    {#if (plano.projetoatividades ?? []).length === 0}
                        <p class="sys-vazio">Nenhuma atividade reconhecida no documento.</p>
                    {:else}
                        <ol class="gs-arquivo-lista">
                            {#each plano.projetoatividades ?? [] as atividade, indice (indice)}
                                <li>{atividade.titulo || SEM_DATA}</li>
                            {/each}
                        </ol>
                    {/if}

                    <h4 class="gs-arquivo-ementa">Recursos</h4>
                    <p class="gs-arquivo-recursos">{plano.projetocampos?.recursos || SEM_DATA}</p>
                    <p class="sys-muted">
                        {plano.fichaatualizavel
                            ? 'A importação substitui a ficha do projeto já cadastrado (caracterização, atividades e recursos).'
                            : 'A ficha é gravada na própria unidade didática, com o tipo Projeto didático; não há ementa nem conteúdo curricular neste layout.'}
                    </p>
                </div>
            {:else}
            {#each plano.ementas as ementa (ementa.indice)}
                <h4 class="gs-arquivo-ementa">
                    {ementaDoPlano(plano, ementa)?.title ?? ementa.nome}
                    {#if ementa.existente || ementaDoPlano(plano, ementa)}
                        <Selo tom="neutro">já cadastrada</Selo>
                    {:else}
                        <Selo tom="aviso">nova</Selo>
                    {/if}
                    <span class="sys-muted">({ementa.conteudos.length} conteúdo(s))</span>
                </h4>
                {#if !ementa.existente}
                    <div class="gs-arquivo-escolha">
                        <label class="sys-label" for={`gs-arquivo-ementa-${plano.indice}-${ementa.indice}`}>
                            Ementa do arquivo
                        </label>
                        <select id={`gs-arquivo-ementa-${plano.indice}-${ementa.indice}`} class="sys-selecao"
                            value={mapeamentos.ementas[plano.indice]?.[ementa.indice] ?? 0}
                            disabled={!unidadeDoPlano(plano)}
                            onchange={(evento) => selecionarEmenta(plano.indice, ementa.indice, evento)}>
                            <option value={0}>Criar nova ementa: {ementa.nome}</option>
                            {#each ementasDaUnidade(plano) as opcao (opcao.id)}
                                <option value={opcao.id}>{opcao.title}</option>
                            {/each}
                        </select>
                    </div>
                {/if}
                {#if ementa.conteudos.length === 0}
                    <p class="sys-vazio">Nenhum conteúdo curricular para esta ementa.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela" aria-label={`Conteúdos da ementa ${ementa.nome}`}>
                            <thead>
                                <tr>
                                    <th scope="col">Conteúdo curricular</th>
                                    <th scope="col">Te/Pr</th>
                                    <th scope="col">Tipo de conteúdo</th>
                                    <th scope="col">Competência</th>
                                    <th scope="col">Situação</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each ementa.conteudos as conteudo (conteudo.texto)}
                                    <TableBodyRow>
                                        <td>{conteudo.texto}</td>
                                        <td>
                                            {#if conteudo.teoria && conteudo.pratica}
                                                Te/Pr
                                            {:else if conteudo.teoria}
                                                Te
                                            {:else if conteudo.pratica}
                                                Pr
                                            {:else}
                                                <Selo tom="erro">sem Te/Pr</Selo>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if !conteudo.tiporesolvido}
                                                <select class="sys-selecao gs-arquivo-select"
                                                    aria-label={`Tipo de conteúdo para ${conteudo.texto}`}
                                                    value={mapeamentos.tipoconteudo[conteudo.tipochave] ?? 0}
                                                    onchange={(evento) => selecionarTipoConteudo(conteudo.tipochave, evento)}>
                                                    <option value={0}>Selecione o tipo…</option>
                                                    {#each catalogo?.tiposconteudo ?? [] as tipo (tipo.id)}
                                                        <option value={tipo.id}>{tipo.name}</option>
                                                    {/each}
                                                </select>
                                            {:else if conteudo.tiponome}
                                                {conteudo.tiponome}
                                            {:else}
                                                <Selo tom="erro">
                                                    {conteudo.tipocodigo || 'sem código'}
                                                </Selo>
                                            {/if}
                                        </td>
                                        <td>
                                            <div class="gs-arquivo-competencias">
                                                {#if conteudo.competencias.length > 0}
                                                    <span>{conteudo.competencias.join(', ')}</span>
                                                {/if}
                                                {#each conteudo.competenciasnaoidentificadas as referencia (referencia)}
                                                    <select class="sys-selecao gs-arquivo-select"
                                                        aria-label={`Competência para a referência ${referencia}`}
                                                        value={mapeamentos.competencia[referencia] ?? 0}
                                                        onchange={(evento) => selecionarCompetencia(referencia, evento)}>
                                                        <option value={0}>Relacionar “{referencia}”…</option>
                                                        {#each catalogo?.competencias ?? [] as competencia (competencia.id)}
                                                            <option value={competencia.id}>{competencia.title}</option>
                                                        {/each}
                                                    </select>
                                                {/each}
                                                {#if conteudo.competencias.length === 0
                                                    && conteudo.competenciasnaoidentificadas.length === 0}
                                                    {SEM_DATA}
                                                {/if}
                                            </div>
                                        </td>
                                        <td>
                                            {#if conteudo.existente}
                                                <Selo tom="neutro">já cadastrado</Selo>
                                            {:else}
                                                <Selo tom="sucesso">novo</Selo>
                                            {/if}
                                        </td>
                                    </TableBodyRow>
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            {/each}
            {/if}
        </div>
    </section>
{/snippet}

<style>
    .gs-arquivo {
        display: grid;
        gap: 0.75rem;
    }
    .gs-arquivo-acoes {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-arquivo-preview {
        display: grid;
        gap: 0.75rem;
    }
    .gs-arquivo-lista {
        display: grid;
        gap: 0.25rem;
        margin: 0;
        padding-left: 1rem;
    }
    .gs-arquivo-ident {
        display: grid;
        gap: 0.15rem;
        margin: 0.25rem 0 0.75rem;
    }
    .gs-arquivo-ident dt {
        font-weight: 650;
        color: var(--sys-muted);
    }
    .gs-arquivo-ident dd {
        margin: 0;
    }
    .gs-arquivo-escolha {
        display: grid;
        gap: 0.25rem;
        margin: 0.35rem 0 0.55rem;
    }
    .gs-arquivo-escolha .sys-label {
        margin: 0;
    }
    .gs-arquivo-escolha-inline {
        margin: 0.3rem 0 0;
    }
    .gs-arquivo-select {
        width: 100%;
        min-width: 12rem;
    }
    .gs-arquivo-competencias {
        display: grid;
        gap: 0.35rem;
    }
    .gs-arquivo-ementa {
        margin: 0.9rem 0 0.4rem;
        font-size: 1rem;
    }
    /* Ficha do projeto didático na prévia. */
    .gs-arquivo-projeto {
        display: grid;
        gap: 0.5rem;
    }
    .gs-arquivo-recursos {
        margin: 0;
        padding: 0.55rem 0.75rem;
        border-left: 3px solid var(--sys-acento);
        background: var(--sys-fundo-subtil);
        border-radius: var(--sys-raio);
    }
    .gs-arquivo-resumo {
        margin: 0.4rem 0;
        font-weight: 650;
    }
</style>
