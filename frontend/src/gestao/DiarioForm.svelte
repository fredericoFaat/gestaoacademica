<script lang="ts">
    /**
     * Etapa Diário do atalho "Novo diário de instrução" (§11).
     *
     * Duplica o formulário da lista de presença com as mudanças do diário:
     *
     * - não há evento da programação nem presença P/A;
     * - os **fatos observados** vêm do **tipo de legenda** escolhido: cada legenda
     *   do tipo vira um fato (nome, sigla e código copiados pelo servidor);
     * - cada estudante do curso do Moodle tem uma **observação** (textarea) e o
     *   multiselect dos fatos observados;
     * - o fluxo é o do tipo escolhido: o diário não troca o responsável pela
     *   primeira tarefa, então não há seleção de estudante responsável.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import BotaoExportar from './BotaoExportar.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaDiarios from './ListaDiarios.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type { DiarioResumo, EntidadeDiario, Opcao, RegistroLegenda, TipoFluxo } from './types';

    interface Curso {
        id: number;
        fullname: string;
        shortname: string;
    }

    interface Estudante {
        id: number;
        nome: string;
        email: string;
        username: string;
    }

    let { config, etapa, aoSalvo, aoErro, aoDetalhar, versao = 0 }: {
        config: ConfigApp;
        /** Etapa ativa do assistente: Fato observado ou Diário de instrução. */
        etapa: EntidadeDiario;
        aoSalvo: (mensagem: string) => void;
        /** Erro da exportação CSV da etapa (§16). */
        aoErro: (mensagem: string) => void;
        /** Detalhe somente leitura dos diários cadastrados (elevado ao App, §12). */
        aoDetalhar: (registro: DiarioResumo, gatilho: HTMLElement) => void;
        /** Versão dos cadastros: recarrega a lista embutida depois de gravar ou excluir. */
        versao?: number;
    } = $props();

    // A etapa Fato observado escolhe o tipo de legenda (as legendas dele viram os
    // fatos); a etapa Diário escolhe o curso e preenche cada estudante. O estado é
    // único para as duas etapas, que o mesmo componente mantém montado.
    let ehFato = $derived(etapa === 'fato');

    let tipos = $state<TipoFluxo[]>([]);
    let tiposLegenda = $state<RegistroLegenda[]>([]);
    let legendas = $state<RegistroLegenda[]>([]);
    let cursos = $state<Curso[]>([]);
    let estudantes = $state<Estudante[]>([]);
    // Tipos de fluxo e tipo de legenda escolhidos.
    let tipoid = $state(0);
    let tipolegendaid = $state(0);
    let cursoid = $state(0);
    // O diário não tem campo Nome: o código (DINT + 4 números) é o rótulo.
    let codigo = $state('');
    let descricao = $state('');
    // Observação de cada estudante e os fatos observados marcados nele.
    let observacoes = $state<Record<number, string>>({});
    let fatosPorEstudante = $state<Record<number, number[]>>({});
    let carregando = $state(true);
    let carregandoEstudantes = $state(false);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    let filaTipo = $derived((tipoSelecionado?.tarefas ?? []).map((tarefa) =>
        `${tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}: ${tarefa.usuario ?? `Usuário #${tarefa.userid}`}`));
    let legendasDoTipo = $derived(legendas.filter((legenda) => legenda.tipoid === tipolegendaid));
    let opcoesFato = $derived<Opcao[]>(legendasDoTipo.map((legenda) => ({
        id: legenda.id,
        nome: `${legenda.sigla ? `${legenda.sigla} · ` : ''}${legenda.name} (${legenda.code})`,
    })));

    async function carregarEstudantes(): Promise<void> {
        if (!cursoid) {
            estudantes = [];
            return;
        }
        carregandoEstudantes = true;
        const r = await operationApi<{ estudantes: Estudante[] }>(
            config.apiUrl, config.sesskey, 'diario_estudantes', { cursoid },
        );
        carregandoEstudantes = false;
        if (!r.ok) {
            erro = r.error;
            estudantes = [];
            return;
        }
        estudantes = r.estudantes;
        const texto: Record<number, string> = {};
        const fatos: Record<number, number[]> = {};
        for (const estudante of estudantes) {
            texto[estudante.id] = observacoes[estudante.id] ?? '';
            fatos[estudante.id] = fatosPorEstudante[estudante.id] ?? [];
        }
        observacoes = texto;
        fatosPorEstudante = fatos;
    }

    /** Ao escolher o tipo de legenda as legendas dele viram os fatos observados. */
    function trocarTipoLegenda(): void {
        // As legendas do tipo anterior não valem mais em nenhum estudante.
        const validos = new Set(legendasDoTipo.map((legenda) => legenda.id));
        const limpos: Record<number, number[]> = {};
        for (const [userid, ids] of Object.entries(fatosPorEstudante)) {
            limpos[Number(userid)] = ids.filter((id) => validos.has(id));
        }
        fatosPorEstudante = limpos;
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipoid) {
            erro = 'Selecione o tipo de fluxo do diário.';
            return;
        }
        if (!tipolegendaid) {
            erro = 'Selecione o tipo de legenda para carregar os fatos observados.';
            return;
        }
        if (legendasDoTipo.length === 0) {
            erro = 'Este tipo de legenda não tem legendas cadastradas: cadastre ao menos uma antes de montar o diário.';
            return;
        }
        if (!cursoid) {
            erro = 'Selecione o curso do Moodle do diário.';
            return;
        }
        if (estudantes.length === 0) {
            erro = 'Não há estudantes inscritos no curso selecionado.';
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'diario_salvar', {
            code: codigo.trim(),
            description: descricao,
            tipoid,
            tipolegendaid,
            legendaids: legendasDoTipo.map((legenda) => legenda.id),
            cursoid,
            alunos: estudantes.map((estudante) => ({
                userid: estudante.id,
                observacao: observacoes[estudante.id] ?? '',
                fatolegendaids: fatosPorEstudante[estudante.id] ?? [],
            })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Diário de instrução encaminhado ao fluxo do tipo escolhido.');
        await reiniciar();
    }

    async function reiniciar(): Promise<void> {
        descricao = '';
        observacoes = {};
        fatosPorEstudante = {};
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'diario_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
        await carregarEstudantes();
    }

    onMount(async () => {
        const [dados, tiposLegendaR, legendasR, codigoR] = await Promise.all([
            operationApi<{ cursos: Curso[]; tipos: TipoFluxo[] }>(config.apiUrl, config.sesskey, 'diario_cursos'),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { entidade: 'tipo' }),
            operationApi<{ registros: RegistroLegenda[] }>(config.apiUrl, config.sesskey,
                'legenda_listar', { entidade: 'legenda' }),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'diario_proximo_codigo'),
        ]);
        carregando = false;
        codigo = codigoR.ok ? codigoR.codigo : '';
        if (dados.ok) {
            cursos = dados.cursos;
            tipos = dados.tipos;
        } else {
            erro = dados.error;
        }
        if (tiposLegendaR.ok) {
            tiposLegenda = tiposLegendaR.registros;
        }
        if (legendasR.ok) {
            legendas = legendasR.registros;
        }
    });

    $effect(() => {
        // Ao trocar o curso, busca os estudantes inscritos nele.
        cursoid;
        void carregarEstudantes();
    });
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{ehFato ? 'Novo: Fato observado' : 'Novo: Diário de instrução'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Cadastre um <strong>tipo de fluxo</strong> em <strong>Novo tipo de fluxo, check-list e
            legenda</strong> antes de montar o diário.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if !ehFato}
            <label class="sys-label" for="gs-di-codigo">Código</label>
            <input id="gs-di-codigo" class="sys-input" type="text" required maxlength="32" readonly bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como DINT + 4 números.</p>

            <label class="sys-label" for="gs-di-tipo">Tipo de fluxo</label>
            <select id="gs-di-tipo" class="sys-select" required bind:value={tipoid}>
                <option value={0}>Selecione o tipo de fluxo…</option>
                {#each tipos as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>
            {#if filaTipo.length > 0}
                <p class="sys-muted">Fluxo: {filaTipo.join(' → ')}</p>
            {/if}

            <label class="sys-label" for="gs-di-descricao">Descrição</label>
            <textarea id="gs-di-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>
            {/if}

            <label class="sys-label" for="gs-di-tipo-legenda">Tipo de legenda</label>
            <select id="gs-di-tipo-legenda" class="sys-select" bind:value={tipolegendaid}
                onchange={trocarTipoLegenda}>
                <option value={0}>Selecione o tipo de legenda…</option>
                {#each tiposLegenda as tipo (tipo.id)}
                    <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                {/each}
            </select>

            {#if tipolegendaid > 0}
                {#if legendasDoTipo.length === 0}
                    <p class="sys-vazio">Este tipo de legenda não tem legendas cadastradas.</p>
                {:else}
                    <fieldset class="gs-fatos">
                        <legend>Fatos observados do tipo</legend>
                        <p class="sys-muted">
                            Cada legenda do tipo se torna um fato observado, com a sigla e o código dela.
                        </p>
                        <ul class="gs-fatos-lista">
                            {#each legendasDoTipo as legenda (legenda.id)}
                                <li class="gs-fato">
                                    <span class="gs-fato-nome">{legenda.name}</span>
                                    <code class="gs-fato-sigla">{legenda.sigla || '—'}</code>
                                    <code class="gs-fato-codigo">{legenda.code}</code>
                                </li>
                            {/each}
                        </ul>
                    </fieldset>
                {/if}
            {/if}

            {#if !ehFato}
            <label class="sys-label" for="gs-di-curso">Curso do Moodle</label>
            <select id="gs-di-curso" class="sys-select" required bind:value={cursoid}>
                <option value={0}>Selecione o curso…</option>
                {#each cursos as curso (curso.id)}
                    <option value={curso.id}>{curso.fullname}</option>
                {/each}
            </select>

            {#if cursoid > 0}
                <fieldset class="gs-estudantes">
                    <legend>Estudantes do curso</legend>
                    {#if carregandoEstudantes}
                        <p class="sys-muted" role="status" aria-busy="true">Carregando os estudantes…</p>
                    {:else if estudantes.length === 0}
                        <p class="sys-vazio">Nenhum estudante inscrito no curso está com o papel de estudante.</p>
                    {:else}
                        <ul class="gs-estudantes-lista">
                            {#each estudantes as estudante (estudante.id)}
                                <li class="gs-estudante gs-estudante-diario">
                                    <span class="gs-estudante-nome">
                                        <strong>{estudante.nome}</strong>
                                        <span class="sys-muted">{estudante.email}</span>
                                    </span>
                                    <label class="sys-label" for={`gs-di-obs-${estudante.id}`}>
                                        Observação de {estudante.nome}
                                    </label>
                                    <textarea id={`gs-di-obs-${estudante.id}`} class="sys-textarea" rows="2"
                                        bind:value={observacoes[estudante.id]}></textarea>
                                    <MultiSelect rotulo={`Fatos observados de ${estudante.nome}`}
                                        opcoes={opcoesFato}
                                        bind:selecionados={fatosPorEstudante[estudante.id]}
                                        textoVazio="Escolha o tipo de legenda para carregar os fatos observados."
                                        desabilitado={tipolegendaid === 0} />
                                </li>
                            {/each}
                        </ul>
                    {/if}
                </fieldset>
            {/if}

            {/if}

            <!-- Exportação da etapa (§16): as legendas do tipo na etapa Fato
                 observado e os diários encaminhados na etapa Diário de instrução. -->
            <div class="gs-exportar">
                <BotaoExportar {config} entidade={ehFato ? 'legenda' : 'diario'} {aoErro} />
            </div>

            {#if !ehFato}
            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Encaminhar diário
                </button>
            </div>
            {/if}
        </form>
    {/if}

    {#if ehFato && !carregando}
        <!-- Diários cadastrados: a tabela da antiga seção Cadastrados, no fim da
             etapa Fato observado, com exportação, detalhe e exclusão. O diário não
             tem edição e a seção Cadastrados não existe para este fluxo (§13). -->
        <section class="gs-cadastrados-embutidos" aria-label="Diários de instrução cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Diários de instrução cadastrados</h4>
            <ListaDiarios {config} {versao} aoErro={aoErro} aoSucesso={aoSalvo}
                {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao aberto={confirmar} titulo="Encaminhar diário de instrução"
    mensagem={`Encaminhar o diário ao fluxo do tipo escolhido, com ${legendasDoTipo.length} fato(s) observado(s) e ${estudantes.length} estudante(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={() => void salvar()} aoCancelar={() => (confirmar = false)} />

<style>
    .gs-fatos {
        display: grid;
        gap: 0.4rem;
        padding: 0.6rem 0.75rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-fatos-lista {
        display: grid;
        gap: 0.2rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-fato {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-size: 0.85rem;
    }
    .gs-fato-nome {
        flex: 1;
    }
    .gs-fato-sigla,
    .gs-fato-codigo {
        font-size: 0.75rem;
        color: var(--sys-muted);
    }
    /* O diário tem dois campos por estudante: a observação e o multiselect. */
    .gs-estudante-diario {
        display: grid;
        gap: 0.3rem;
        align-items: stretch;
    }
    .gs-estudante-diario .gs-estudante-nome {
        display: grid;
    }
    /* Exportar CSV da etapa: botão à direita, como nos cadastrados da lista. */
    .gs-exportar {
        display: flex;
        justify-content: flex-end;
    }
</style>
