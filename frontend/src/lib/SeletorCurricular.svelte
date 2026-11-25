<script lang="ts" module>
    import { operationApi } from './api';
    import type { ConfigApp } from './mount';

    type Unidade = { id: number; title: string; sigla?: string };
    type Ementa = { id: number; title: string; unidadecurricularids: number[] };
    type Conteudo = { id: number; title: string; ementaids: number[] };
    type Catalogo = { unidades: Unidade[]; ementas: Ementa[]; conteudos: Conteudo[] };

    // Um pedido só por página: vários campos curriculares no mesmo formulário
    // (ou vários formulários abertos) dividem o mesmo catálogo.
    let pedido: Promise<Catalogo | string> | null = null;

    function catalogo(config: ConfigApp): Promise<Catalogo | string> {
        pedido ??= operationApi<{
            unidades: Unidade[];
            ementas: Ementa[];
            elementos: Conteudo[];
        }>(config.apiUrl, config.sesskey, 'unidade_listar').then((r) => {
            if (!r.ok) {
                pedido = null;
                return r.error;
            }
            return {
                unidades: r.unidades.map((u) => ({ ...u, id: Number(u.id) })),
                ementas: r.ementas.map((e) => ({ ...e, id: Number(e.id), unidadecurricularids: (e.unidadecurricularids ?? []).map(Number) })),
                conteudos: r.elementos.map((c) => ({ ...c, id: Number(c.id), ementaids: (c.ementaids ?? []).map(Number) })),
            };
        });
        return pedido;
    }

    /** Valor do campo `curricular`: o JSON de ids que a gravação recebe. */
    export function valorCurricular(unidadeids: number[], ementaids: number[], conteudoids: number[]): string {
        return JSON.stringify({ unidades: unidadeids, ementas: ementaids, conteudos: conteudoids });
    }

    /** Lê o JSON do campo (vazio ou inválido = nada escolhido). */
    export function lerCurricular(valor: string): { unidades: number[]; ementas: number[]; conteudos: number[] } {
        try {
            const dados = JSON.parse(valor || '{}');
            const ids = (lista: unknown): number[] => (Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : []);
            return { unidades: ids(dados?.unidades), ementas: ids(dados?.ementas), conteudos: ids(dados?.conteudos) };
        } catch {
            return { unidades: [], ementas: [], conteudos: [] };
        }
    }
</script>

<script lang="ts">
    /**
     * Campo `curricular` da modalidade de formulário: unidades didáticas, as
     * ementas dessas unidades e os conteúdos curriculares dessas ementas, em três
     * multisseletores em cascata. O valor é o JSON de ids (`valorCurricular`); o
     * servidor valida a cascata e grava o texto legível + os ids (§11).
     */
    import { onMount } from 'svelte';
    import MultiSelect from './MultiSelect.svelte';

    let {
        config,
        rotulo,
        valor = $bindable(''),
        obrigatorio = false,
        desabilitado = false,
    }: {
        config: ConfigApp;
        rotulo: string;
        valor: string;
        /** Pede ao menos uma unidade didática (o formulário marca os campos como obrigatórios). */
        obrigatorio?: boolean;
        desabilitado?: boolean;
    } = $props();

    const inicial = lerCurricular(valor);
    let unidadeids = $state<number[]>(inicial.unidades);
    let ementaids = $state<number[]>(inicial.ementas);
    let conteudoids = $state<number[]>(inicial.conteudos);
    let dados = $state<Catalogo>({ unidades: [], ementas: [], conteudos: [] });
    let erro = $state('');
    let carregando = $state(true);

    onMount(async () => {
        const r = await catalogo(config);
        carregando = false;
        if (typeof r === 'string') {
            erro = r;
        } else {
            dados = r;
        }
    });

    let opcoesUnidades = $derived(dados.unidades.map((u) => ({ id: u.id, nome: u.sigla ? `${u.title} (${u.sigla})` : u.title })));
    let ementasDisponiveis = $derived(dados.ementas.filter((e) => e.unidadecurricularids.some((id) => unidadeids.includes(id))));
    let conteudosDisponiveis = $derived(dados.conteudos.filter((c) => c.ementaids.some((id) => ementaids.includes(id))));

    // Tirar uma unidade tira as ementas que só ela oferecia, e assim por diante.
    $effect(() => {
        if (carregando) return;
        const validas = ementaids.filter((id) => ementasDisponiveis.some((e) => e.id === id));
        if (validas.length !== ementaids.length) ementaids = validas;
    });
    $effect(() => {
        if (carregando) return;
        const validos = conteudoids.filter((id) => conteudosDisponiveis.some((c) => c.id === id));
        if (validos.length !== conteudoids.length) conteudoids = validos;
    });
    let guarda = $state<HTMLInputElement | undefined>();
    $effect(() => {
        guarda?.setCustomValidity(obrigatorio && unidadeids.length === 0 ? 'Escolha ao menos uma unidade didática.' : '');
    });
    $effect(() => {
        valor = unidadeids.length || ementaids.length || conteudoids.length
            ? valorCurricular(unidadeids, ementaids, conteudoids)
            : '';
    });
</script>

<fieldset class="gs-curricular" aria-busy={carregando}>
    <legend class="sys-label">{rotulo}</legend>
    {#if erro}
        <p class="sys-muted" role="alert">{erro}</p>
    {:else if carregando}
        <p class="sys-muted" role="status">Carregando as unidades didáticas…</p>
    {:else}
        <MultiSelect rotulo="Unidades didáticas" opcoes={opcoesUnidades} bind:selecionados={unidadeids}
            {desabilitado} textoVazio="Nenhuma unidade didática cadastrada." />
        <MultiSelect rotulo="Ementas" opcoes={ementasDisponiveis.map((e) => ({ id: e.id, nome: e.title }))}
            bind:selecionados={ementaids} desabilitado={desabilitado || unidadeids.length === 0}
            textoVazio={unidadeids.length ? 'As unidades escolhidas não têm ementa.' : 'Escolha antes as unidades didáticas.'} />
        <MultiSelect rotulo="Conteúdos curriculares" opcoes={conteudosDisponiveis.map((c) => ({ id: c.id, nome: c.title }))}
            bind:selecionados={conteudoids} desabilitado={desabilitado || ementaids.length === 0}
            textoVazio={ementaids.length ? 'As ementas escolhidas não têm conteúdo curricular.' : 'Escolha antes as ementas.'} />
        {#if obrigatorio}
            <!-- Validação nativa do formulário: exige ao menos uma unidade didática. -->
            <input bind:this={guarda} class="gs-curricular-obrigatorio" tabindex="-1" aria-hidden="true"
                value={unidadeids.length ? 'ok' : ''} />
        {/if}
    {/if}
</fieldset>

<style>
    .gs-curricular {
        display: grid;
        gap: 0.6rem;
        border: 0;
        margin: 0;
        padding: 0;
        min-width: 0;
        position: relative;
    }
    .gs-curricular-obrigatorio {
        position: absolute;
        bottom: 0;
        left: 1rem;
        width: 1px;
        height: 1px;
        opacity: 0;
        pointer-events: none;
    }
</style>
