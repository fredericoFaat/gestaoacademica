<script lang="ts">
    /**
     * Relatório de curso na Gestão curricular (atalho logo abaixo de Curso): escolhe um
     * curso acadêmico e mostra o relatório curricular visual dele
     * (`RelatorioCurricular`, modelo `Relatorio_Curricular_Visual.pdf`), com
     * Imprimir/PDF. Saiu do item "Relatórios" do relatório de cursos.
     *
     * Leituras: `relatorio_cursos` (lista) e `relatorio_curso` (detalhe), as duas com a
     * chave `rel_curso` da matriz. A impressão leva só o relatório: a marca
     * `body.gs-imprimindo-curso` esconde o resto da página enquanto imprime.
     */
    import { onMount } from 'svelte';
    import type { ConfigApp } from '../lib/mount';
    import { operationApi } from '../lib/api';
    import Alerta from '../lib/ui/Alerta.svelte';
    import SeletorUnico from '../gestao/SeletorUnico.svelte';
    import RelatorioCurricular from '../relatorios/paineis/RelatorioCurricular.svelte';
    import type { DetalheCursoRelatorio } from '../relatorios/tipos';

    let { config }: { config: ConfigApp } = $props();

    type CursoLista = { id: number | string; title?: string; name?: string; sigla?: string };

    let cursos = $state<CursoLista[]>([]);
    let carregandoLista = $state(true);
    let erroLista = $state('');
    let cursoId = $state(0);
    let detalhe = $state<DetalheCursoRelatorio | null>(null);
    let carregando = $state(false);
    let erro = $state('');

    let opcoes = $derived(
        cursos
            .map((curso) => {
                const nome = curso.title || curso.name || `Curso ${curso.id}`;
                return { id: Number(curso.id), nome: curso.sigla ? `${nome} (${curso.sigla})` : nome };
            })
            .sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR')),
    );

    onMount(async () => {
        const resposta = await operationApi<{ cursos: CursoLista[] }>(config.apiUrl, config.sesskey, 'relatorio_cursos');
        carregandoLista = false;
        if (resposta.ok) cursos = resposta.cursos ?? [];
        else erroLista = resposta.error;
    });

    async function escolher(id: number): Promise<void> {
        cursoId = id;
        detalhe = null;
        erro = '';
        if (id <= 0) return;
        carregando = true;
        const resposta = await operationApi<{ curso: DetalheCursoRelatorio }>(config.apiUrl, config.sesskey,
            'relatorio_curso', { cursoid: id });
        carregando = false;
        // Resposta atrasada de outro curso não substitui a escolha atual.
        if (cursoId !== id) return;
        if (resposta.ok) detalhe = resposta.curso;
        else erro = resposta.error;
    }

    function imprimir(): void {
        document.body.classList.add('gs-imprimindo-curso');
        const sair = (): void => {
            document.body.classList.remove('gs-imprimindo-curso');
            window.removeEventListener('afterprint', sair);
        };
        window.addEventListener('afterprint', sair);
        window.print();
    }
</script>

<section class="sys-cartao gs-curso-relatorio-gestao" aria-label="Relatório de curso">
    <div class="sys-cartao-corpo">
        {#if erroLista}
            <Alerta tom="erro" papel="alert">{erroLista}</Alerta>
        {:else if carregandoLista}
            <p class="sys-muted" role="status" aria-busy="true">Carregando cursos…</p>
        {:else}
            <div class="gs-curso-relatorio-filtro">
                <SeletorUnico rotulo="Curso acadêmico" {opcoes} bind:selecionado={cursoId} aoEscolher={escolher}
                    placeholder="Selecione o curso" textoVazio="Nenhum curso acadêmico cadastrado." />
                {#if detalhe}
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={imprimir}>Imprimir/PDF</button>
                {/if}
            </div>
            <div class="gs-curso-relatorio-impressao" aria-live="polite">
                {#if cursoId <= 0}
                    <p class="sys-vazio">Selecione um curso acadêmico para ver todas as informações dele.</p>
                {:else if carregando}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando curso…</p>
                {:else if erro}
                    <Alerta tom="erro" papel="alert">{erro}</Alerta>
                {:else if detalhe}
                    <RelatorioCurricular curso={detalhe} />
                {/if}
            </div>
        {/if}
    </div>
</section>

<style>
    .gs-curso-relatorio-gestao {
        min-width: 0;
    }
    .gs-curso-relatorio-filtro {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 0.6rem 1rem;
        margin: 0 0 0.75rem;
    }
    .gs-curso-relatorio-impressao {
        min-width: 0;
    }
    /* Impressão: só o relatório do curso (a marca vem do Imprimir/PDF). */
    @media print {
        :global(body.gs-imprimindo-curso *) {
            visibility: hidden;
        }
        :global(body.gs-imprimindo-curso .gs-curso-relatorio-impressao),
        :global(body.gs-imprimindo-curso .gs-curso-relatorio-impressao *) {
            visibility: visible;
        }
        :global(body.gs-imprimindo-curso .gs-curso-relatorio-impressao) {
            position: absolute;
            inset: 0 auto auto 0;
            width: 100%;
        }
    }
</style>
