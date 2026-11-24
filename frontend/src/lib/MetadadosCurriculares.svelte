<script lang="ts">
    /**
     * Metadados curriculares opcionais de um cadastro (hoje, a modalidade de
     * enquete): cursos acadêmicos, unidades didáticas, ementas e conteúdos
     * curriculares, cada um em multiseleção.
     *
     * Todos são opcionais. As ementas oferecidas são as das unidades escolhidas e
     * os conteúdos, os das ementas escolhidas (sem unidade escolhida, a lista de
     * ementas fica completa; idem para os conteúdos), para a escolha seguir a
     * cadeia do currículo sem obrigar a preencher tudo. O servidor só confere se
     * cada id existe: são metadados, não regra de negócio.
     */
    import { onMount } from 'svelte';
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';
    import MultiSelect from './MultiSelect.svelte';

    let {
        config,
        cursoids = $bindable<number[]>([]),
        unidadeids = $bindable<number[]>([]),
        ementaids = $bindable<number[]>([]),
        conteudoids = $bindable<number[]>([]),
        aoErro,
    }: {
        config: ConfigApp;
        cursoids: number[];
        unidadeids: number[];
        ementaids: number[];
        conteudoids: number[];
        aoErro?: (mensagem: string) => void;
    } = $props();

    type Opcao = { id: number; nome: string };
    type Ementa = Opcao & { unidadeids: number[] };
    type Conteudo = Opcao & { ementaids: number[] };

    let cursos = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let ementas = $state<Ementa[]>([]);
    let conteudos = $state<Conteudo[]>([]);
    let carregando = $state(true);

    onMount(async () => {
        const [c, u] = await Promise.all([
            operationApi<{ cursos: { id: number | string; title: string; sigla?: string }[] }>(
                config.apiUrl, config.sesskey, 'curso_listar'),
            operationApi<{
                unidades: { id: number | string; title: string; sigla?: string }[];
                ementas: { id: number | string; title: string; unidadecurricularids?: (number | string)[] }[];
                elementos: { id: number | string; title: string; ementaids?: (number | string)[] }[];
            }>(config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        carregando = false;
        if (c.ok) {
            cursos = c.cursos.map((x) => ({ id: Number(x.id), nome: x.sigla ? `${x.title} (${x.sigla})` : x.title }));
        } else {
            aoErro?.(c.error);
        }
        if (u.ok) {
            unidades = u.unidades.map((x) => ({ id: Number(x.id), nome: x.sigla ? `${x.title} (${x.sigla})` : x.title }));
            ementas = u.ementas.map((x) => ({ id: Number(x.id), nome: x.title,
                unidadeids: (x.unidadecurricularids ?? []).map(Number) }));
            conteudos = u.elementos.map((x) => ({ id: Number(x.id), nome: x.title,
                ementaids: (x.ementaids ?? []).map(Number) }));
        } else {
            aoErro?.(u.error);
        }
    });

    // Cadeia do currículo: as ementas das unidades escolhidas e os conteúdos das
    // ementas escolhidas; o que já está marcado continua na lista (edição).
    let ementasOpcoes = $derived(ementas.filter((e) => unidadeids.length === 0
        || ementaids.includes(e.id) || e.unidadeids.some((id) => unidadeids.includes(id))));
    let conteudosOpcoes = $derived(conteudos.filter((c) => ementaids.length === 0
        || conteudoids.includes(c.id) || c.ementaids.some((id) => ementaids.includes(id))));
</script>

<fieldset class="gs-metadados" aria-busy={carregando}>
    <legend class="sys-label">Metadados curriculares (opcionais)</legend>
    {#if carregando}
        <p class="sys-muted" role="status">Carregando cursos e unidades didáticas…</p>
    {:else}
        <MultiSelect rotulo="Cursos" opcoes={cursos} bind:selecionados={cursoids}
            textoVazio="Nenhum curso acadêmico cadastrado." />
        <MultiSelect rotulo="Unidades didáticas" opcoes={unidades} bind:selecionados={unidadeids}
            textoVazio="Nenhuma unidade didática cadastrada." />
        <MultiSelect rotulo="Ementas" opcoes={ementasOpcoes} bind:selecionados={ementaids}
            textoVazio={unidadeids.length ? 'As unidades escolhidas não têm ementa.' : 'Nenhuma ementa cadastrada.'} />
        <MultiSelect rotulo="Conteúdos curriculares" opcoes={conteudosOpcoes} bind:selecionados={conteudoids}
            textoVazio={ementaids.length ? 'As ementas escolhidas não têm conteúdo curricular.' : 'Nenhum conteúdo curricular cadastrado.'} />
    {/if}
</fieldset>

<style>
    .gs-metadados {
        display: grid;
        gap: 0.6rem;
        min-width: 0;
        margin: 0;
        padding: 0;
        border: 0;
    }
</style>
