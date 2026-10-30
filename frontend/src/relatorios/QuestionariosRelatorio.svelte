<script lang="ts">
    /**
     * Relatório de questionários (atalho do cartão de Relatório), no drawer do
     * assistente, aberto pelo canto esquerdo (§12).
     *
     * Port da tela "Tentativas em questionários" do divisaodeensino para o
     * modelo deste plugin: os conteúdos de aprendizagem e as competências de
     * cada questão vêm do Classificador de itens avaliativos, não de tabelas
     * paralelas.
     */
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import { aprisionarFoco } from '../lib/foco';
    import { dataCurta, dataHora, SEM_DATA } from '../lib/datas';

    let { config, aoFechar }: { config: ConfigApp; aoFechar: () => void } = $props();

    interface Usuario {
        id: number;
        nome: string;
        username: string;
    }

    interface Questao {
        id: number;
        nome: string;
        percentual: number;
        nota: number;
        maximo: number;
        conteudos: string[];
    }

    interface Conteudo {
        id: number;
        nome: string;
        percentual: number;
        questoes: number;
        competencias: string[];
    }

    interface Tentativa {
        id: number;
        numero: number;
        nota: number | null;
        inicio: number;
        fim: number;
        questoes: Questao[];
        conteudos: Conteudo[];
    }

    interface Quiz {
        id: number;
        nome: string;
        tentativas: Tentativa[];
    }

    interface Curso {
        id: number;
        nome: string;
        quizzes: Quiz[];
        concluidos: number;
    }

    interface Relatorio {
        usuario: { id: number; nome: string; username: string };
        cursos: Curso[];
    }

    let painel = $state<HTMLElement>();
    let usuarios = $state<Usuario[]>([]);
    let carregandoUsuarios = $state(true);
    let usuarioId = $state(0);
    let relatorio = $state<Relatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    let cursosComTentativas = $derived(relatorio ? relatorio.cursos.filter((curso) => curso.quizzes.length > 0) : []);
    let totalTentativas = $derived(cursosComTentativas.reduce((soma, curso) => soma
        + curso.quizzes.reduce((parcial, quiz) => parcial + quiz.tentativas.length, 0), 0));

    async function carregarUsuarios(): Promise<void> {
        carregandoUsuarios = true;
        const resposta = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'questionarios_usuarios');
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
            config.apiUrl, config.sesskey, 'questionarios_relatorio', { userid: usuarioId });
        carregando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        relatorio = resposta.relatorio;
    }

    function escolherUsuario(evento: Event): void {
        usuarioId = Number((evento.currentTarget as HTMLSelectElement).value);
        void carregar();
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
<div class="sys-drawer" role="dialog" aria-modal="true" aria-labelledby="gs-questionarios-titulo" tabindex="-1" bind:this={painel}>
    <div class="sys-drawer-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-questionarios-titulo">Relatório de questionários</h2>
            <p class="sys-muted">Cursos, questionários e tentativas finalizadas do estudante.</p>
        </div>
        <button type="button" class="sys-btn sys-btn-ghost sys-btn-sm" onclick={fechar}>Fechar</button>
    </div>

    <div class="sys-drawer-corpo gs-relatorio">
        <label class="gs-filtro">
            <span>Estudante</span>
            <select class="sys-select sys-select-sm" value={usuarioId} onchange={escolherUsuario}
                disabled={carregandoUsuarios || carregando} aria-label="Estudante do relatório">
                <option value={0}>Selecione um estudante</option>
                {#each usuarios as usuario (usuario.id)}
                    <option value={usuario.id}>{usuario.nome} ({usuario.username})</option>
                {/each}
            </select>
        </label>

        {#if carregandoUsuarios}
            <p class="sys-muted" role="status" aria-busy="true">Carregando estudantes…</p>
        {:else if usuarios.length === 0}
            <p class="sys-vazio">Nenhum estudante com tentativa finalizada de questionário.</p>
        {/if}

        {#if erro}
            <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
        {/if}

        {#if carregando}
            <p class="sys-muted" role="status" aria-busy="true">Carregando o relatório…</p>
        {:else if relatorio}
            <p class="sys-muted gs-questionarios-nota">
                {relatorio.usuario.nome} ({relatorio.usuario.username}) · {cursosComTentativas.length} curso(s)
                com tentativas · {totalTentativas} tentativa(s)
            </p>

            {#if cursosComTentativas.length === 0}
                <p class="sys-vazio">Nenhuma tentativa finalizada nos cursos com matrícula ativa.</p>
            {:else}
                {#each cursosComTentativas as curso (curso.id)}
                    <section class="sys-card" aria-labelledby={`gs-questionarios-curso-${curso.id}`}>
                        <div class="sys-card-body">
                            <h3 class="sys-card-title" id={`gs-questionarios-curso-${curso.id}`}>{curso.nome}</h3>
                            {#each curso.quizzes as quiz (quiz.id)}
                                <div class="gs-questionarios-quiz">
                                    <h4>{quiz.nome}</h4>
                                    {#each quiz.tentativas as tentativa (tentativa.id)}
                                        <details class="gs-questionarios-tentativa">
                                            <summary>
                                                <span>Tentativa {tentativa.numero}</span>
                                                <span class="sys-muted gs-questionarios-resumo">
                                                    {dataCurta(tentativa.fim)}
                                                    {#if tentativa.nota !== null} · nota {tentativa.nota.toFixed(2)}{/if}
                                                </span>
                                            </summary>
                                            <p class="sys-muted gs-questionarios-nota">
                                                Início {dataHora(tentativa.inicio)} · Fim {dataHora(tentativa.fim)}
                                            </p>

                                            {#if tentativa.questoes.length === 0}
                                                <p class="sys-vazio">Nenhuma questão registrada nesta tentativa.</p>
                                            {:else}
                                                <div class="overflow-x-auto">
                                                    <table class="sys-table">
                                                        <thead>
                                                            <tr><th>Questão</th><th>Acerto</th><th>Conteúdos</th></tr>
                                                        </thead>
                                                        <tbody>
                                                            {#each tentativa.questoes as questao (questao.id)}
                                                                <tr>
                                                                    <td>{questao.nome}</td>
                                                                    <td>{questao.percentual}%</td>
                                                                    <td>
                                                                        {questao.conteudos.length > 0
                                                                            ? questao.conteudos.join(' · ')
                                                                            : SEM_DATA}
                                                                    </td>
                                                                </tr>
                                                            {/each}
                                                        </tbody>
                                                    </table>
                                                </div>
                                            {/if}

                                            {#if tentativa.conteudos.length > 0}
                                                <h5 class="gs-questionarios-subtitulo">Conteúdos e competências</h5>
                                                <ul class="gs-questionarios-conteudos">
                                                    {#each tentativa.conteudos as conteudo (conteudo.id)}
                                                        <li>
                                                            <span class="gs-questionarios-conteudo">
                                                                <strong>{conteudo.nome}</strong>
                                                                <span class="sys-muted">· {conteudo.percentual}% em {conteudo.questoes} questão(ões)</span>
                                                            </span>
                                                            {#if conteudo.competencias.length > 0}
                                                                <span class="sys-muted gs-questionarios-competencias">
                                                                    {conteudo.competencias.join(' · ')}
                                                                </span>
                                                            {/if}
                                                        </li>
                                                    {/each}
                                                </ul>
                                            {/if}
                                        </details>
                                    {/each}
                                </div>
                            {/each}
                        </div>
                    </section>
                {/each}
            {/if}
        {/if}
    </div>
</div>

<style>
    .gs-questionarios-nota {
        margin: 0 0 0.6rem;
        font-size: 0.82rem;
    }

    .gs-questionarios-quiz {
        margin-top: 0.75rem;
    }

    .gs-questionarios-quiz h4 {
        margin: 0 0 0.35rem;
        font-size: 0.88rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa {
        border-top: 1px solid var(--color-base-300);
        padding: 0.55rem 0;
    }

    .gs-questionarios-tentativa summary {
        cursor: pointer;
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 0.6rem;
        align-items: baseline;
        font-weight: 650;
        font-size: 0.85rem;
        color: var(--sys-texto);
    }

    .gs-questionarios-tentativa summary:focus-visible {
        outline: 2px solid var(--sys-acento);
        outline-offset: 2px;
    }

    .gs-questionarios-resumo {
        font-weight: 400;
        font-size: 0.78rem;
    }

    .gs-questionarios-subtitulo {
        margin: 0.6rem 0 0.35rem;
        font-size: 0.82rem;
        font-weight: 650;
        color: var(--sys-texto);
    }

    .gs-questionarios-conteudos {
        display: flex;
        flex-direction: column;
        gap: 0.3rem;
        list-style: none;
        margin: 0;
        padding: 0;
        font-size: 0.8rem;
    }

    .gs-questionarios-conteudos li {
        display: flex;
        flex-direction: column;
        gap: 0.1rem;
        padding: 0.35rem 0;
        border-top: 1px dashed var(--color-base-300);
    }

    .gs-questionarios-conteudo {
        display: flex;
        flex-wrap: wrap;
        gap: 0.1rem 0.35rem;
        align-items: baseline;
    }

    .gs-questionarios-competencias {
        font-size: 0.75rem;
    }
</style>
