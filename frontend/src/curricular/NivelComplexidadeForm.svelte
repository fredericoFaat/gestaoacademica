<script lang="ts">
    /**
     * Nível de complexidade (atalho do grupo Currículo, depois do Pré-requisito).
     *
     * Escolhido o curso acadêmico, a tela lista as unidades didáticas dos
     * currículos herdados pelo vínculo do curso, uma embaixo da outra. Clicar
     * numa unidade abre as **ementas** dela e clicar numa ementa abre os
     * **conteúdos curriculares** — os três níveis com a mesma lista
     * (`ListaOrdenavelNiveis`): ordem por Subir/Descer ou arrastando a linha e
     * nível de 1 a 5. O nível é obrigatório na unidade; na ementa e no conteúdo
     * pode ficar sem nível (0), e a linha da unidade conta as ementas e os
     * conteúdos sem nível (a da ementa, os conteúdos) — por isso as ementas
     * chegam junto com as unidades, não só ao abrir. O Título fica no modal de
     * confirmação (§6).
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import { ChevronDownOutline, SortOutline } from 'flowbite-svelte-icons';
    import ListaOrdenavelNiveis from './ListaOrdenavelNiveis.svelte';
    import type { NivelComplexidade, NivelEmentaOpcao, NivelItem, NivelUnidade } from './types';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: NivelComplexidade | null;
        aoCancelar?: () => void;
    } = $props();

    interface LinhaConteudo {
        id: number;
        title: string;
        nivel: number;
    }

    interface LinhaEmenta {
        id: number;
        title: string;
        nivel: number;
        aberto: boolean;
        conteudos: LinhaConteudo[];
    }

    /** Unidade na posição atual, com as ementas e os conteúdos dela. */
    interface Linha {
        id: number;
        title: string;
        sigla: string;
        nivel: number;
        aberto: boolean;
        ementas: LinhaEmenta[];
    }

    let cursos = $state<{ id: number; title: string; sigla: string }[]>([]);
    let cursoid = $state(0);
    let linhas = $state<Linha[]>([]);
    let codigo = $state('');
    let carregando = $state(true);
    let carregandoUnidades = $state(false);
    let salvando = $state(false);
    let confirmar = $state(false);
    let erro = $state('');
    // A resposta atrasada de um curso anterior não pode trocar a lista atual.
    let geracao = 0;

    let pendentes = $derived(linhas.filter((linha) => linha.nivel === 0).length);

    onMount(async () => {
        const r = await operationApi<{ cursos: { id: number; title: string; sigla: string }[] }>(
            config.apiUrl, config.sesskey, 'nivel_complexidade_listar');
        if (!r.ok) {
            carregando = false;
            erro = r.error;
            return;
        }
        cursos = r.cursos ?? [];
        if (registro) {
            codigo = registro.title;
            cursoid = registro.cursoid;
            carregando = false;
            await carregarUnidades();
            return;
        }
        carregando = false;
        await proximoCodigo();
    });

    async function proximoCodigo(): Promise<void> {
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'nivel_complexidade_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Item gravado da unidade (só na edição do mesmo curso). */
    function gravado(unidadeid: number): NivelItem | undefined {
        if (!registro || registro.cursoid !== cursoid) {
            return undefined;
        }
        return registro.itens.find((item) => item.unidadeid === unidadeid);
    }

    /**
     * Unidades do curso escolhido. Na edição, a ordem e os níveis gravados vêm
     * primeiro; unidades que entraram no curso depois ficam no fim, sem nível.
     */
    async function carregarUnidades(): Promise<void> {
        const minha = ++geracao;
        linhas = [];
        erro = '';
        if (cursoid <= 0) {
            return;
        }
        carregandoUnidades = true;
        const r = await operationApi<{ unidades: NivelUnidade[] }>(config.apiUrl, config.sesskey,
            'nivel_complexidade_unidades', { cursoid });
        if (minha !== geracao) {
            return;
        }
        carregandoUnidades = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        const nova = (unidade: NivelUnidade, nivel: number): Linha => ({
            id: unidade.id,
            title: unidade.title,
            sigla: unidade.sigla,
            nivel,
            aberto: false,
            ementas: mesclar(unidade.ementas ?? [], gravado(unidade.id)),
        });
        const doCurso = new Map((r.unidades ?? []).map((unidade) => [unidade.id, unidade]));
        const ordenadas: Linha[] = [];
        if (registro && registro.cursoid === cursoid) {
            for (const item of registro.itens) {
                const unidade = doCurso.get(item.unidadeid);
                if (unidade) {
                    ordenadas.push(nova(unidade, item.nivel));
                    doCurso.delete(item.unidadeid);
                }
            }
        }
        for (const unidade of doCurso.values()) {
            ordenadas.push(nova(unidade, 0));
        }
        linhas = ordenadas;
    }

    /**
     * Monta as ementas (e os conteúdos) da unidade a partir do cadastro atual:
     * a ordem e os níveis gravados primeiro, o que é novo no fim, sem nível.
     */
    function mesclar(opcoes: NivelEmentaOpcao[], item: NivelItem | undefined): LinhaEmenta[] {
        const porId = new Map(opcoes.map((ementa) => [ementa.id, ementa]));
        const ordem = [
            ...(item?.ementas ?? []).filter((e) => porId.has(e.ementaid)).map((e) => e.ementaid),
            ...opcoes.map((e) => e.id).filter((id) => !item?.ementas.some((e) => e.ementaid === id)),
        ];
        return ordem.map((ementaid) => {
            const opcao = porId.get(ementaid)!;
            const salva = item?.ementas.find((e) => e.ementaid === ementaid);
            const conteudos = new Map(opcao.conteudos.map((c) => [c.id, c]));
            const ordemConteudos = [
                ...(salva?.conteudos ?? []).filter((c) => conteudos.has(c.conteudoid)).map((c) => c.conteudoid),
                ...opcao.conteudos.map((c) => c.id)
                    .filter((id) => !salva?.conteudos.some((c) => c.conteudoid === id)),
            ];
            return {
                id: opcao.id,
                title: opcao.title,
                nivel: salva?.nivel ?? 0,
                aberto: false,
                conteudos: ordemConteudos.map((conteudoid) => ({
                    id: conteudoid,
                    title: conteudos.get(conteudoid)!.title,
                    nivel: salva?.conteudos.find((c) => c.conteudoid === conteudoid)?.nivel ?? 0,
                })),
            };
        });
    }

    /** Conteúdos da ementa ainda sem nível. */
    function conteudosSemNivel(ementa: LinhaEmenta): number {
        return ementa.conteudos.filter((conteudo) => conteudo.nivel === 0).length;
    }

    /** Ementas da unidade ainda sem nível. */
    function ementasSemNivel(linha: Linha): number {
        return linha.ementas.filter((ementa) => ementa.nivel === 0).length;
    }

    /** Conteúdos de todas as ementas da unidade ainda sem nível. */
    function conteudosSemNivelDaUnidade(linha: Linha): number {
        return linha.ementas.reduce((total, ementa) => total + conteudosSemNivel(ementa), 0);
    }

    /** Valida e abre a confirmação, onde o Título pode ser editado. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (cursoid <= 0) {
            erro = 'Selecione o curso.';
            return;
        }
        if (linhas.length === 0) {
            erro = 'O curso escolhido não tem unidades didáticas para ordenar.';
            return;
        }
        if (pendentes > 0) {
            erro = pendentes === 1
                ? 'Atribua o nível de complexidade à unidade didática que falta.'
                : `Atribua o nível de complexidade às ${pendentes} unidades didáticas que faltam.`;
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number; registro: NivelComplexidade }>(
            config.apiUrl, config.sesskey, 'nivel_complexidade_salvar', {
                id: registro?.id ?? 0,
                title: codigo.trim(),
                cursoid,
                itens: linhas.map((linha) => ({
                    unidadeid: linha.id,
                    nivel: linha.nivel,
                    ementas: linha.ementas.map((ementa) => ({
                        ementaid: ementa.id,
                        nivel: ementa.nivel,
                        conteudos: ementa.conteudos.map((conteudo) => ({
                            conteudoid: conteudo.id,
                            nivel: conteudo.nivel,
                        })),
                    })),
                })),
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Nível de complexidade salvo.');
        if (registro) {
            return;
        }
        // O formulário continua aberto para o próximo cadastro (§12).
        await limpar();
    }

    async function limpar(): Promise<void> {
        geracao++;
        cursoid = 0;
        linhas = [];
        erro = '';
        await proximoCodigo();
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><SortOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-nivel-titulo">
                {registro ? 'Editar nível de complexidade' : 'Novo nível de complexidade'}
            </h3>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-nivel-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Curso
                </legend>
                <label class="sys-label" for="gs-nivel-curso">Curso acadêmico</label>
                <select id="gs-nivel-curso" class="sys-selecao" bind:value={cursoid}
                    onchange={() => void carregarUnidades()} disabled={cursos.length === 0} required>
                    <option value={0}>Selecione o curso…</option>
                    {#each cursos as curso (curso.id)}
                        <option value={curso.id}>{curso.sigla ? `${curso.title} (${curso.sigla})` : curso.title}</option>
                    {/each}
                </select>
                {#if cursos.length === 0}
                    <p class="sys-vazio">Nenhum curso acadêmico cadastrado.</p>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Unidades didáticas
                </legend>
                <p class="sys-muted gs-nivel-ajuda" id="gs-nivel-ajuda">
                    Ordene as unidades com Subir/Descer ou arrastando a linha, e escolha o nível
                    de complexidade de cada uma (1 = menor, 5 = maior). Clique numa unidade para
                    ordenar e graduar as ementas dela, e numa ementa para os conteúdos curriculares.
                </p>

                {#if cursoid <= 0}
                    <p class="sys-vazio">Selecione um curso para listar as unidades didáticas.</p>
                {:else if carregandoUnidades}
                    <p class="sys-muted" role="status" aria-busy="true">Carregando as unidades didáticas…</p>
                {:else if linhas.length === 0}
                    <p class="sys-vazio">
                        O curso não tem unidades didáticas: vincule um currículo ao curso e
                        unidades ao currículo.
                    </p>
                {:else}
                    <ListaOrdenavelNiveis bind:itens={linhas} prefixo="gs-nivel-u" rotulo="Ementas"
                        descricao="gs-nivel-ajuda" obrigatorio expansivel
                        rotuloExpandir={(linha) => `${linha.aberto ? 'Ocultar' : 'Mostrar'} as ementas de ${linha.title}`}>
                        {#snippet selos(linha)}
                            {@const ementas = ementasSemNivel(linha)}
                            {@const conteudos = conteudosSemNivelDaUnidade(linha)}
                            {#if ementas > 0}
                                <Selo tom="neutro" tamanho="sm">
                                    {ementas} {ementas === 1 ? 'ementa sem nível' : 'ementas sem nível'}
                                </Selo>
                            {/if}
                            {#if conteudos > 0}
                                <Selo tom="neutro" tamanho="sm">
                                    {conteudos} {conteudos === 1 ? 'conteúdo sem nível' : 'conteúdos sem nível'}
                                </Selo>
                            {/if}
                        {/snippet}
                        {#snippet filho(linha)}
                            {#if linha.ementas.length === 0}
                                <p class="sys-vazio">A unidade didática não tem ementas.</p>
                            {:else}
                                <p class="sys-label gs-nivel-subtitulo">Ementas</p>
                                <ListaOrdenavelNiveis bind:itens={linha.ementas} prefixo={`gs-nivel-e${linha.id}`}
                                    rotulo="Conteúdos curriculares" expansivel
                                    rotuloExpandir={(ementa) =>
                                        `${ementa.aberto ? 'Ocultar' : 'Mostrar'} os conteúdos curriculares de ${ementa.title}`}>
                                    {#snippet selos(ementa)}
                                        {@const conteudos = conteudosSemNivel(ementa)}
                                        {#if conteudos > 0}
                                            <Selo tom="neutro" tamanho="sm">
                                                {conteudos} {conteudos === 1 ? 'conteúdo sem nível' : 'conteúdos sem nível'}
                                            </Selo>
                                        {/if}
                                    {/snippet}
                                    {#snippet filho(ementa)}
                                        {#if ementa.conteudos.length === 0}
                                            <p class="sys-vazio">A ementa não tem conteúdos curriculares.</p>
                                        {:else}
                                            <p class="sys-label gs-nivel-subtitulo">Conteúdos curriculares</p>
                                            <ListaOrdenavelNiveis bind:itens={ementa.conteudos}
                                                prefixo={`gs-nivel-c${linha.id}-${ementa.id}`}
                                                rotulo="Conteúdos curriculares" />
                                        {/if}
                                    {/snippet}
                                </ListaOrdenavelNiveis>
                            {/if}
                        {/snippet}
                    </ListaOrdenavelNiveis>
                    <p class="sys-muted gs-nivel-resumo">
                        {linhas.length} unidade(s) didática(s){pendentes > 0 ? ` · ${pendentes} sem nível` : ''}
                    </p>
                {/if}
            </fieldset>

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || carregandoUnidades} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar nível de complexidade"
    mensagem={`Salvar "${codigo.trim()}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-nivel-codigo-confirmacao" bind:valor={codigo} />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-nivel-ajuda {
        margin: 0;
        font-size: 0.82rem;
    }
    .gs-nivel-subtitulo {
        margin: 0;
    }
    .gs-nivel-resumo {
        margin: 0;
        font-size: 0.8rem;
    }
</style>
