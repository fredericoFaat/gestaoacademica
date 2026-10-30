<script lang="ts">
    /**
     * Histórico acadêmico discente (atalho do cartão de Relatório, §1), no drawer
     * do assistente — o mesmo das telas de neuroaprendizagem e de questionários.
     *
     * A tela mostra duas situações que não se misturam:
     *
     * - **Situação Moodle**: o andamento nos cursos do Moodle, lido da conclusão
     *   do curso (`\core_completion\progress`, do próprio Moodle). É somente
     *   leitura: o plugin não altera a conclusão do curso.
     * - **Situação acadêmica**: curso acadêmico, unidade didática e conteúdo de
     *   aprendizagem, alterada pela gestão (`manage`) e registrada apenas na
     *   trilha de auditoria SHA-256 — não existe linha do tempo própria (§10).
     *
     * O estudante é quem está em uma subturma: a lista sai da mesma base que a
     * entrega da enquete usa.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { SEM_DATA } from '../lib/datas';
    import DialogoConfirmacao from '../gestao/DialogoConfirmacao.svelte';

    let { config, podeGerir, aoFechar }: {
        config: ConfigApp;
        podeGerir: boolean;
        aoFechar: () => void;
    } = $props();

    type Situacao = 'concluido' | 'nao_concluido' | 'em_andamento';
    type TipoRef = 'curso' | 'unidade' | 'conteudo';

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface CursoMoodle {
        courseid: number;
        nome: string;
        shortname: string;
        conclusao_habilitada: boolean;
        concluido: boolean;
        percentual: number | null;
    }

    interface Conteudo {
        id: number;
        nome: string;
        codigo: string;
        situacao: Situacao;
    }

    interface Unidade {
        id: number;
        nome: string;
        codigo: string;
        cargahoraria: number;
        situacao: Situacao;
        nota: number | null;
        conteudos: Conteudo[];
    }

    interface CursoAcademico {
        id: number;
        nome: string;
        codigo: string;
        situacao: Situacao;
        unidades: Unidade[];
    }

    interface Avaliacao {
        id: number;
        unidadeid: number;
        unidade: string;
        avaliacaoid: number;
        avaliacao: string;
        nota: number | null;
    }

    interface Relatorio {
        usuario: Usuario;
        moodle: CursoMoodle[];
        cursos: CursoAcademico[];
        avaliacoes: Avaliacao[];
        resumo: {
            cursos: number;
            unidades: number;
            conteudos: number;
            concluidos: number;
            em_andamento: number;
            avaliacoes: number;
        };
    }

    const ROTULOS: Record<Situacao, string> = {
        concluido: 'Concluído',
        em_andamento: 'Em andamento',
        nao_concluido: 'Não concluído',
    };

    const OPCOES: Situacao[] = ['nao_concluido', 'em_andamento', 'concluido'];

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');
    let aviso = $state('');

    /** Alteração pendente de confirmação (§9): sem senha, só o diálogo. */
    let pendente = $state<{ tiporef: TipoRef; refid: number; status: Situacao; nome: string } | null>(null);
    let salvando = $state(false);

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'historico_usuarios');
        carregandoUsuarios = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        usuarios = resposta.usuarios ?? [];
    }

    async function carregar(): Promise<void> {
        erro = '';
        relatorio = null;
        if (!usuarioId) {
            return;
        }
        carregando = true;
        const resposta = await operationApi<{ relatorio: Relatorio }>(
            config.apiUrl, config.sesskey, 'historico_relatorio', { userid: usuarioId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        aviso = '';
        void carregar();
    }

    function pedirSituacao(tiporef: TipoRef, refid: number, evento: Event, nome: string): void {
        const alvo = evento.currentTarget as HTMLSelectElement;
        const status = alvo.value as Situacao;
        if (!podeGerir || status === situacaoAtual(tiporef, refid)) {
            return;
        }
        pendente = { tiporef, refid, status, nome };
    }

    async function confirmarSituacao(): Promise<void> {
        if (!pendente || !usuarioId) {
            return;
        }
        const alvo = pendente;
        pendente = null;
        salvando = true;
        erro = '';
        aviso = '';
        const resposta = await operationApi(config.apiUrl, config.sesskey, 'historico_status_salvar', {
            userid: usuarioId,
            tiporef: alvo.tiporef,
            refid: alvo.refid,
            status: alvo.status,
        });
        salvando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            await carregar();
            return;
        }
        aviso = 'Situação acadêmica atualizada.';
        await carregar();
    }

    function situacaoAtual(tiporef: TipoRef, refid: number): Situacao {
        if (!relatorio) {
            return 'nao_concluido';
        }
        if (tiporef === 'curso') {
            return relatorio.cursos.find((curso) => curso.id === refid)?.situacao ?? 'nao_concluido';
        }
        for (const curso of relatorio.cursos) {
            for (const unidade of curso.unidades) {
                if (tiporef === 'unidade' && unidade.id === refid) {
                    return unidade.situacao;
                }
                const conteudo = unidade.conteudos.find((item) => item.id === refid);
                if (tiporef === 'conteudo' && conteudo) {
                    return conteudo.situacao;
                }
            }
        }
        return 'nao_concluido';
    }

    function classeBadge(situacao: Situacao): string {
        if (situacao === 'concluido') {
            return 'sys-badge sys-badge-success';
        }
        if (situacao === 'em_andamento') {
            return 'sys-badge sys-badge-warning';
        }
        return 'sys-badge sys-badge-ghost';
    }

    /** Situação Moodle do curso: só a conclusão do próprio Moodle decide. */
    function situacaoMoodle(curso: CursoMoodle): string {
        if (curso.concluido) {
            return 'Concluído';
        }
        if (curso.percentual === null) {
            return 'Sem acompanhamento';
        }
        return 'Em andamento';
    }

    function fechar(): void {
        aoFechar();
    }

    function aoTeclar(evento: KeyboardEvent): void {
        // O <dialog> de confirmação tem o próprio Esc/foco (§17).
        if (document.querySelector('dialog[open]')) {
            return;
        }
        if (evento.key === 'Tab') {
            aprisionarFoco(evento, [painel], painel);
            return;
        }
        if (evento.key !== 'Escape') {
            return;
        }
        evento.preventDefault();
        fechar();
    }

    onMount(() => {
        void carregarUsuarios();
        void tick().then(() => painel?.focus());
    });
</script>

<svelte:window onkeydown={aoTeclar} />

<div class="sys-drawer-fundo" onclick={fechar} aria-hidden="true"></div>
<div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-historico-titulo" tabindex="-1"
    bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-historico-titulo">Histórico acadêmico discente</h2>
            <p class="sys-muted">Andamento no Moodle, situação acadêmica e resultados das avaliações por estudante.</p>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
    </div>

    <div class="sys-drawer-corpo gs-relatorio">
        <label class="gs-filtro">
            <span>Estudante</span>
            <select class="sys-select sys-select-sm" value={usuarioId} onchange={escolherUsuario}
                disabled={carregandoUsuarios || carregando} aria-label="Estudante do histórico acadêmico">
                <option value={0}>Selecione um estudante</option>
                {#each usuarios as usuario (usuario.id)}
                    <option value={usuario.id}>{usuario.nome} ({usuario.username})</option>
                {/each}
            </select>
        </label>

        {#if carregandoUsuarios}
            <p class="sys-muted" role="status" aria-busy="true">Carregando estudantes…</p>
        {:else if usuarios.length === 0}
            <p class="sys-vazio">Nenhum estudante cadastrado em subturma.</p>
        {/if}

        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {/if}
        {#if aviso}
            <div class="sys-alert sys-alert-success" role="status">{aviso}</div>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o histórico…</p>
        {:else if relatorio}
            <section class="sys-card" aria-labelledby="gs-historico-resumo">
                <div class="sys-card-body">
                    <h3 class="sys-card-title" id="gs-historico-resumo">
                        {relatorio.usuario.nome} <span class="sys-muted">({relatorio.usuario.username})</span>
                    </h3>
                    <ul class="gs-historico-kpis">
                        <li><strong>{relatorio.resumo.cursos}</strong> curso(s) acadêmico(s)</li>
                        <li><strong>{relatorio.resumo.unidades}</strong> unidade(s) didática(s)</li>
                        <li><strong>{relatorio.resumo.conteudos}</strong> conteúdo(s)</li>
                        <li><strong>{relatorio.resumo.concluidos}</strong> concluído(s)</li>
                        <li><strong>{relatorio.resumo.em_andamento}</strong> em andamento</li>
                        <li><strong>{relatorio.resumo.avaliacoes}</strong> nota(s) lançada(s)</li>
                    </ul>
                </div>
            </section>

            <section class="sys-card" aria-labelledby="gs-historico-moodle">
                <div class="sys-card-body">
                    <h3 class="sys-card-title" id="gs-historico-moodle">Situação Moodle</h3>
                    <p class="sys-muted gs-historico-nota">
                        Andamento nos cursos do Moodle, pela conclusão do próprio curso (somente leitura).
                    </p>
                    {#if relatorio.moodle.length === 0}
                        <p class="sys-vazio">Nenhuma matrícula ativa no Moodle.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-table">
                                <thead>
                                    <tr><th>Curso</th><th>Situação Moodle</th><th>Conclusão</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.moodle as curso (curso.courseid)}
                                        <tr>
                                            <td>
                                                {curso.nome}
                                                <span class="sys-muted gs-historico-codigo">{curso.shortname}</span>
                                            </td>
                                            <td>
                                                <span class:sys-badge={true}
                                                    class:sys-badge-success={curso.concluido}
                                                    class:sys-badge-ghost={!curso.concluido}>
                                                    {situacaoMoodle(curso)}
                                                </span>
                                            </td>
                                            <td>
                                                {curso.percentual === null ? SEM_DATA : `${curso.percentual}%`}
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </div>
            </section>

            <section class="sys-card" aria-labelledby="gs-historico-academica">
                <div class="sys-card-body">
                    <h3 class="sys-card-title" id="gs-historico-academica">Situação acadêmica</h3>
                    <p class="sys-muted gs-historico-nota">
                        Curso acadêmico, unidade didática e conteúdo curricular.
                        {#if podeGerir}
                            A alteração é registrada na trilha de auditoria.
                        {:else}
                            Somente leitura.
                        {/if}
                    </p>

                    {#if relatorio.cursos.length === 0}
                        <p class="sys-vazio">
                            Nenhum curso acadêmico vinculado às turmas das subturmas deste estudante.
                        </p>
                    {:else}
                        {#each relatorio.cursos as curso (curso.id)}
                            <details class="gs-historico-curso" open>
                                <summary>
                                    <span class="gs-historico-nome">
                                        {curso.nome} <span class="sys-muted">({curso.codigo})</span>
                                    </span>
                                    <span class={classeBadge(curso.situacao)}>{ROTULOS[curso.situacao]}</span>
                                </summary>

                                {#if podeGerir}
                                    <label class="gs-historico-seletor">
                                        <span class="sys-label">Situação acadêmica do curso</span>
                                        <select class="sys-select sys-select-sm" value={curso.situacao}
                                            onchange={(evento) => pedirSituacao('curso', curso.id, evento, curso.nome)}
                                            aria-label={`Situação acadêmica de ${curso.nome}`}>
                                            {#each OPCOES as opcao (opcao)}
                                                <option value={opcao}>{ROTULOS[opcao]}</option>
                                            {/each}
                                        </select>
                                    </label>
                                {/if}

                                {#if curso.unidades.length === 0}
                                    <p class="sys-vazio">Nenhuma unidade didática no currículo deste curso.</p>
                                {:else}
                                    {#each curso.unidades as unidade (unidade.id)}
                                        <details class="gs-historico-unidade">
                                            <summary>
                                                <span class="gs-historico-nome">
                                                    {unidade.nome}
                                                    <span class="sys-muted gs-historico-codigo">{unidade.codigo}</span>
                                                </span>
                                                <span class="gs-historico-marcas">
                                                    <span class={classeBadge(unidade.situacao)}>
                                                        {ROTULOS[unidade.situacao]}
                                                    </span>
                                                    <span class="sys-muted gs-historico-codigo">
                                                        {unidade.cargahoraria > 0 ? `${unidade.cargahoraria} h` : SEM_DATA}
                                                    </span>
                                                    <span class="sys-muted gs-historico-codigo">
                                                        Nota: {unidade.nota === null ? SEM_DATA : unidade.nota}
                                                    </span>
                                                </span>
                                            </summary>

                                            {#if podeGerir}
                                                <label class="gs-historico-seletor">
                                                    <span class="sys-label">Situação acadêmica da unidade</span>
                                                    <select class="sys-select sys-select-sm" value={unidade.situacao}
                                                        onchange={(evento) => pedirSituacao('unidade', unidade.id, evento, unidade.nome)}
                                                        aria-label={`Situação acadêmica de ${unidade.nome}`}>
                                                        {#each OPCOES as opcao (opcao)}
                                                            <option value={opcao}>{ROTULOS[opcao]}</option>
                                                        {/each}
                                                    </select>
                                                </label>
                                            {/if}

                                            {#if unidade.conteudos.length === 0}
                                                <p class="sys-vazio">Sem conteúdos curriculares nesta unidade.</p>
                                            {:else}
                                                <div class="overflow-x-auto">
                                                    <table class="sys-table">
                                                        <thead>
                                                            <tr><th>Conteúdo curricular</th><th>Situação acadêmica</th></tr>
                                                        </thead>
                                                        <tbody>
                                                            {#each unidade.conteudos as conteudo (conteudo.id)}
                                                                <tr>
                                                                    <td>
                                                                        {conteudo.nome}
                                                                        <span class="sys-muted gs-historico-codigo">{conteudo.codigo}</span>
                                                                    </td>
                                                                    <td class="gs-historico-celula">
                                                                        <span class={classeBadge(conteudo.situacao)}>
                                                                            {ROTULOS[conteudo.situacao]}
                                                                        </span>
                                                                        {#if podeGerir}
                                                                            <select class="sys-select sys-select-sm" value={conteudo.situacao}
                                                                                onchange={(evento) => pedirSituacao('conteudo', conteudo.id, evento, conteudo.nome)}
                                                                                aria-label={`Situação acadêmica de ${conteudo.nome}`}>
                                                                                {#each OPCOES as opcao (opcao)}
                                                                                    <option value={opcao}>{ROTULOS[opcao]}</option>
                                                                                {/each}
                                                                            </select>
                                                                        {/if}
                                                                    </td>
                                                                </tr>
                                                            {/each}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            {/if}
                                        </details>
                                    {/each}
                                {/if}
                            </details>
                        {/each}
                    {/if}
                </div>
            </section>

            <section class="sys-card" aria-labelledby="gs-historico-avaliacoes">
                <div class="sys-card-body">
                    <h3 class="sys-card-title" id="gs-historico-avaliacoes">Resultados das avaliações</h3>
                    {#if relatorio.avaliacoes.length === 0}
                        <p class="sys-vazio">Nenhuma nota lançada para este estudante.</p>
                    {:else}
                        <div class="overflow-x-auto">
                            <table class="sys-table">
                                <thead>
                                    <tr><th>Unidade didática</th><th>Avaliação</th><th>Nota</th></tr>
                                </thead>
                                <tbody>
                                    {#each relatorio.avaliacoes as avaliacao (avaliacao.id)}
                                        <tr>
                                            <td>{avaliacao.unidade}</td>
                                            <td>{avaliacao.avaliacao}</td>
                                            <td>{avaliacao.nota === null ? SEM_DATA : avaliacao.nota}</td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                    {/if}
                </div>
            </section>
        {/if}
    </div>
</div>

<DialogoConfirmacao
    aberto={pendente !== null}
    titulo="Alterar situação acadêmica"
    mensagem={`Definir "${pendente?.nome ?? ''}" como ${pendente ? ROTULOS[pendente.status].toLowerCase() : ''}? A alteração será registrada na trilha de auditoria.`}
    textoConfirmar="Alterar"
    aoConfirmar={confirmarSituacao}
    aoCancelar={() => (pendente = null)}
/>

<style>
    .gs-historico-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-historico-kpis {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 1rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.82rem;
        color: var(--sys-muted);
    }

    .gs-historico-kpis strong {
        color: var(--sys-texto);
    }

    .gs-historico-codigo {
        font-size: 0.75rem;
        margin-left: 0.35rem;
    }

    .gs-historico-curso {
        border-top: 1px solid var(--color-base-300);
        padding: 0.6rem 0;
    }

    .gs-historico-curso:first-of-type {
        border-top: 0;
    }

    .gs-historico-curso > summary,
    .gs-historico-unidade > summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-historico-curso > summary:focus-visible,
    .gs-historico-unidade > summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-historico-unidade {
        border-top: 1px dashed var(--color-base-300);
        padding: 0.5rem 0 0.2rem 0.75rem;
    }

    .gs-historico-marcas {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 400;
    }

    .gs-historico-seletor {
        display: flex;
        flex-direction: column;
        gap: 0.2rem;
        margin: 0.4rem 0;
        max-width: 16rem;
    }

    .gs-historico-celula {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        align-items: center;
    }
</style>
