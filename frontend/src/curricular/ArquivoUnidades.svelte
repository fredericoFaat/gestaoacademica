<script lang="ts">
    import { operationApi } from '../lib/api';
    import { SEM_DATA } from '../lib/datas';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';
    import type {
        AnaliseArquivo,
        PendenciaArquivo,
        PlanoArquivo,
        ResultadoArquivo,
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

    let pendencias: PendenciaArquivo[] = $derived(analise?.pendencias ?? []);
    let erros = $derived(pendencias.filter((p) => p.tipo === 'erro'));
    let avisos = $derived(pendencias.filter((p) => p.tipo === 'aviso'));
    let totalConteudos = $derived(
        (analise?.planos ?? []).reduce(
            (soma, plano) => soma + plano.ementas.reduce((n, ementa) => n + ementa.conteudos.length, 0),
            0,
        ),
    );

    /** Escolha do documento: a análise anterior deixa de valer. */
    function escolher(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        arquivo = campo.files?.[0] ?? null;
        analise = null;
        resultado = null;
        erro = '';
    }

    /** Envia o documento para a análise (nada é gravado) e mostra a prévia. */
    async function analisar(): Promise<void> {
        if (!arquivo || analisando) return;
        analisando = true;
        erro = '';
        analise = null;
        resultado = null;
        const dados = new FormData();
        dados.append('sesskey', config.sesskey);
        dados.append('arquivo', arquivo);
        try {
            const resposta = await fetch(arquivoUrl, {
                method: 'POST',
                body: dados,
                credentials: 'same-origin',
            });
            const corpo = await resposta.json() as { ok: boolean; error?: string } & AnaliseArquivo;
            if (!corpo.ok) {
                erro = corpo.error ?? 'Não foi possível analisar o documento.';
                return;
            }
            analise = corpo;
        } catch {
            erro = 'Não foi possível analisar o documento.';
        } finally {
            analisando = false;
        }
    }

    /** Abre a confirmação de gravação (§8/§9); nada é gravado antes do aceite. */
    function pedirImportacao(): void {
        if (!analise || analise.bloqueado || importando) return;
        confirmar = true;
    }

    /** Grava o documento pelo rascunho guardado na análise. */
    async function importar(): Promise<void> {
        confirmar = false;
        if (!analise) return;
        importando = true;
        erro = '';
        const r = await operationApi<ResultadoArquivo>(
            config.apiUrl, config.sesskey, 'unidade_arquivo_importar', { draftitemid: analise.draftitemid },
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
        <em>ID da competência</em> precisa existir no cadastro; a análise mostra o que falta
        antes de gravar.
    </p>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={(evento) => { evento.preventDefault(); void analisar(); }}>
        <label class="sys-label" for="gs-arquivo-documento">Arquivo da unidade didática</label>
        <input id="gs-arquivo-documento" class="sys-input" type="file" accept=".odt,.fodt"
            bind:this={entrada} onchange={escolher} disabled={analisando} />
        <div class="gs-arquivo-acoes">
            <button type="submit" class="sys-btn sys-btn-outline sys-btn-primary" disabled={!arquivo || analisando}
                aria-busy={analisando}>
                Analisar arquivo
            </button>
        </div>
    </form>

    {#if analisando}
        <p class="sys-muted" role="status" aria-busy="true">Analisando o documento…</p>
    {/if}

    {#if resultado}
        <section class="sys-card" aria-label="Importação concluída">
            <div class="sys-card-body">
                <h3 class="sys-card-title">Importação concluída</h3>
                <ul class="gs-arquivo-lista">
                    {#each resultado.unidades as unidade (unidade.id)}
                        <li>
                            <strong>{unidade.title}</strong>
                            <span class="sys-badge sys-badge-ghost">{unidade.novo ? 'nova' : 'já cadastrada'}</span>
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
                {analise.arquivo}: {analise.planos.length} unidade(s), {analise.planos.reduce(
                    (soma, plano) => soma + plano.ementas.length, 0,
                )} ementa(s) e {totalConteudos} conteúdo(s) reconhecidos.
            </p>

            {#if erros.length > 0}
                <div class="sys-alert sys-alert-error" role="alert">
                    <p><strong>Resolva os itens abaixo antes de importar:</strong></p>
                    <ul class="gs-arquivo-lista">
                        {#each erros as pendenciaerro, i (i)}
                            <li>{pendenciaerro.mensagem}</li>
                        {/each}
                    </ul>
                </div>
            {/if}

            {#if avisos.length > 0}
                <div class="sys-alert sys-alert-warning" role="status">
                    <p><strong>Atenção:</strong></p>
                    <ul class="gs-arquivo-lista">
                        {#each avisos as pendenciaaviso, i (i)}
                            <li>{pendenciaaviso.mensagem}</li>
                        {/each}
                    </ul>
                </div>
            {/if}

            {#each analise.planos as plano (plano.unidade + plano.tipocodigo)}
                {@render cartaoPlano(plano)}
            {/each}

            <div class="gs-arquivo-acoes">
                <button type="button" class="sys-btn sys-btn-primary" onclick={pedirImportacao}
                    disabled={analise.bloqueado || importando} aria-busy={importando}>
                    Importar unidade didática
                </button>
                {#if analise.bloqueado}
                    <p class="sys-muted">
                        A importação fica disponível depois de cadastrar os códigos que faltam e analisar o
                        arquivo de novo.
                    </p>
                {/if}
            </div>
        </div>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Importar plano de unidade didática"
    mensagem={`Confirmar a importação de ${analise?.planos.length ?? 0} unidade(s), ${totalConteudos} conteúdo(s)? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Importar"
    aoConfirmar={importar}
    aoCancelar={() => (confirmar = false)}
/>

<!-- Cartão de uma unidade lida do documento. -->
{#snippet cartaoPlano(plano: PlanoArquivo)}
    <section class="sys-card" aria-label={`Unidade didática ${plano.unidade}`}>
        <div class="sys-card-body">
            <h3 class="sys-card-title">
                {plano.unidade || 'Unidade sem nome'}
                {#if plano.unidadeexistente}
                    <span class="sys-badge sys-badge-ghost">{plano.unidadecode} · já cadastrada</span>
                {:else}
                    <span class="sys-badge sys-badge-warning">nova unidade</span>
                {/if}
            </h3>
            <dl class="gs-arquivo-ident">
                <dt>Tipo de unidade didática</dt>
                <dd>
                    {#if plano.tiponome}
                        {plano.tiponome}
                        {#if plano.tipocodigo}
                            <span class="sys-muted">{plano.tipocodigo}</span>
                        {/if}
                        {#if plano.tipopadrao}
                            <span class="sys-badge sys-badge-warning">padrão do sistema</span>
                        {/if}
                    {:else}
                        <span class="sys-badge sys-badge-error">{plano.tipocodigo || 'sem código'}</span>
                    {/if}
                </dd>
            </dl>

            {#each plano.ementas as ementa (ementa.nome)}
                <h4 class="gs-arquivo-ementa">
                    {ementa.nome}
                    {#if ementa.existente}
                        <span class="sys-badge sys-badge-ghost">já cadastrada</span>
                    {:else}
                        <span class="sys-badge sys-badge-warning">nova</span>
                    {/if}
                    <span class="sys-muted">({ementa.conteudos.length} conteúdo(s))</span>
                </h4>
                {#if ementa.conteudos.length === 0}
                    <p class="sys-vazio">Nenhum conteúdo curricular para esta ementa.</p>
                {:else}
                    <div class="overflow-x-auto">
                        <table class="sys-table" aria-label={`Conteúdos da ementa ${ementa.nome}`}>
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
                                    <tr>
                                        <td>{conteudo.texto}</td>
                                        <td>
                                            {#if conteudo.teoria && conteudo.pratica}
                                                Te/Pr
                                            {:else if conteudo.teoria}
                                                Te
                                            {:else if conteudo.pratica}
                                                Pr
                                            {:else}
                                                <span class="sys-badge sys-badge-error">sem Te/Pr</span>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if conteudo.tiponome}
                                                {conteudo.tiponome}
                                            {:else}
                                                <span class="sys-badge sys-badge-error">
                                                    {conteudo.tipocodigo || 'sem código'}
                                                </span>
                                            {/if}
                                        </td>
                                        <td>{conteudo.competencias.length > 0
                                            ? conteudo.competencias.join(', ')
                                            : SEM_DATA}</td>
                                        <td>
                                            {#if conteudo.existente}
                                                <span class="sys-badge sys-badge-ghost">já cadastrado</span>
                                            {:else}
                                                <span class="sys-badge sys-badge-success">novo</span>
                                            {/if}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </div>
                {/if}
            {/each}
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
    .gs-arquivo-ementa {
        margin: 0.9rem 0 0.4rem;
        font-size: 1rem;
    }
    .gs-arquivo-resumo {
        margin: 0.4rem 0;
        font-weight: 650;
    }
</style>
