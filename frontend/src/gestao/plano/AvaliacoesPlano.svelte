<script lang="ts">
    /**
     * Avaliações da unidade didática no Cronograma de aprendizagem.
     *
     * São as **mesmas** avaliações do vínculo da unidade no currículo (a aba
     * Avaliações do formulário do currículo e o modal do formato de curso Moderno):
     * a gravação vai pela porta compartilhada `curriculos::salvar_avaliacoes_de_vinculo()`
     * (`plano_aprendizagem_avaliacoes_salvar`), que valida, reconcilia e audita. A
     * lista é enviada inteira; excluir uma avaliação com notas apaga as notas.
     */
    import { untrack } from 'svelte';
    import { operationApi } from '../../lib/api';
    import type { ConfigApp } from '../../lib/mount';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import DialogoConfirmacao from '../../lib/DialogoConfirmacao.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import { SEM_DATA } from '../../lib/datas';
    import type { Avaliacao, VinculoAvaliacoes } from './tipos';

    let {
        config, cursoid, unidadeid, vinculo, tipos, editavel, aoSalvo, aoErro,
    }: {
        config: ConfigApp;
        cursoid: number;
        unidadeid: number;
        vinculo: VinculoAvaliacoes;
        tipos: { id: number; title: string }[];
        editavel: boolean;
        aoSalvo: (mensagem: string) => void | Promise<void>;
        aoErro: (mensagem: string) => void;
    } = $props();

    // Rascunho da lista (a tela remonta o card depois de cada gravação).
    let lista = $state<Avaliacao[]>(untrack(() => vinculo.avaliacoes.map((a) => ({ ...a }))));
    let alterado = $state(false);
    // Nova avaliação: modalidade (obrigatória), sigla, ementas e um quiz opcional.
    let novaTipo = $state(0);
    let novaSigla = $state('');
    let novaEmentas = $state<number[]>([]);
    let novaQuiz = $state(0);
    let confirmando = $state(false);
    let salvando = $state(false);

    let nomeTipo = $derived(new Map(tipos.map((t) => [t.id, t.title])));
    let nomeEmenta = $derived(new Map(vinculo.ementas.map((e) => [e.id, e.title])));
    let nomeQuiz = $derived(new Map(vinculo.quizzes.map((q) => [q.id, q.name])));
    let removidasComNotas = $derived(vinculo.avaliacoes
        .filter((a) => (a.notas ?? 0) > 0 && !lista.some((l) => l.id === a.id)).length);

    function acrescentar(): void {
        if (novaTipo <= 0) {
            aoErro('Escolha a modalidade de avaliação.');
            return;
        }
        lista = [...lista, {
            id: 0, title: '', sigla: novaSigla.trim(), avaliacaotipoid: novaTipo,
            ementaids: [...novaEmentas], quizids: novaQuiz > 0 ? [novaQuiz] : [],
        }];
        novaTipo = 0;
        novaSigla = '';
        novaEmentas = [];
        novaQuiz = 0;
        alterado = true;
    }

    function remover(indice: number): void {
        lista = lista.filter((_, i) => i !== indice);
        alterado = true;
    }

    async function salvar(): Promise<void> {
        confirmando = false;
        salvando = true;
        const r = await operationApi<{ total: number }>(config.apiUrl, config.sesskey, 'plano_aprendizagem_avaliacoes_salvar', {
            cursoid, unidadeid, vinculoid: vinculo.id,
            avaliacoes: lista.map((a) => ({
                id: a.id, sigla: a.sigla, avaliacaotipoid: a.avaliacaotipoid, ementaids: a.ementaids, quizids: a.quizids,
            })),
        });
        salvando = false;
        if (!r.ok) {
            aoErro(r.error);
            return;
        }
        alterado = false;
        await aoSalvo(`Avaliações salvas: ${r.total} avaliação(ões) da unidade no ${vinculo.curriculo}.`);
    }
</script>

<section class="gs-plano-avaliacoes" aria-label={`Avaliações no ${vinculo.curriculo}`}>
    <p class="gs-plano-sub">Currículo: <strong>{vinculo.curriculo || SEM_DATA}</strong></p>
    {#if lista.length === 0}
        <p class="sys-muted">Nenhuma avaliação cadastrada para a unidade neste currículo.</p>
    {:else}
        <ul class="gs-plano-lista">
            {#each lista as avaliacao, indice (`${avaliacao.id}-${indice}`)}
                <li class="gs-plano-item">
                    <div>
                        <strong>{avaliacao.title || 'Nova avaliação'}</strong>
                        {#if avaliacao.sigla}<Selo tamanho="sm">{avaliacao.sigla}</Selo>{/if}
                        <Selo tom="info" tamanho="sm">{nomeTipo.get(avaliacao.avaliacaotipoid) ?? SEM_DATA}</Selo>
                        {#if (avaliacao.notas ?? 0) > 0}<Selo tom="aviso" tamanho="sm">{avaliacao.notas} nota(s)</Selo>{/if}
                        <div class="sys-muted">
                            Ementas: {avaliacao.ementaids.map((id) => nomeEmenta.get(id)).filter(Boolean).join(', ') || SEM_DATA}
                            · Quiz: {avaliacao.quizids.map((id) => nomeQuiz.get(id)).filter(Boolean).join(', ') || SEM_DATA}
                        </div>
                    </div>
                    {#if editavel}
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-xs" onclick={() => remover(indice)}>
                            Remover<span class="sr-only"> {avaliacao.title || 'nova avaliação'}</span>
                        </button>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}
    {#if editavel}
        <fieldset class="gs-plano-nova">
            <legend class="sys-label">Nova avaliação</legend>
            <div class="gs-plano-nova-campos">
                <label class="sys-label" for={`gs-plano-av-tipo-${vinculo.id}`}>Modalidade de avaliação
                    <select id={`gs-plano-av-tipo-${vinculo.id}`} class="sys-selecao" bind:value={novaTipo}>
                        <option value={0}>Selecione…</option>
                        {#each tipos as tipo (tipo.id)}<option value={tipo.id}>{tipo.title}</option>{/each}
                    </select>
                </label>
                <label class="sys-label" for={`gs-plano-av-sigla-${vinculo.id}`}>Sigla (opcional)
                    <input id={`gs-plano-av-sigla-${vinculo.id}`} class="sys-campo" maxlength="8" bind:value={novaSigla} />
                </label>
                <label class="sys-label" for={`gs-plano-av-quiz-${vinculo.id}`}>Quiz (opcional)
                    <select id={`gs-plano-av-quiz-${vinculo.id}`} class="sys-selecao" bind:value={novaQuiz}>
                        <option value={0}>Sem quiz</option>
                        {#each vinculo.quizzes as quiz (quiz.id)}<option value={quiz.id}>{quiz.name}</option>{/each}
                    </select>
                </label>
            </div>
            <MultiSelect rotulo="Ementas da avaliação" opcoes={vinculo.ementas.map((e) => ({ id: e.id, nome: e.title }))}
                bind:selecionados={novaEmentas} textoVazio="A unidade didática não tem ementas." />
            <div class="gs-plano-acoes">
                <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={acrescentar}>Acrescentar avaliação</button>
                <button type="button" class="sys-botao sys-botao-primario sys-botao-sm" disabled={!alterado || salvando}
                    aria-busy={salvando} onclick={() => (confirmando = true)}>Salvar avaliações</button>
            </div>
        </fieldset>
    {/if}
</section>

<DialogoConfirmacao aberto={confirmando} titulo="Salvar avaliações da unidade"
    mensagem={`Gravar as ${lista.length} avaliação(ões) da unidade no ${vinculo.curriculo}? As avaliações são as mesmas do currículo.${removidasComNotas ? ` ${removidasComNotas} avaliação(ões) removida(s) têm notas, que também serão apagadas.` : ''} A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar" aoConfirmar={salvar} aoCancelar={() => (confirmando = false)} />

<style>
    .gs-plano-avaliacoes {
        display: grid;
        gap: 0.6rem;
    }
    .gs-plano-sub {
        margin: 0;
        font-size: 0.85rem;
    }
    .gs-plano-lista {
        display: grid;
        gap: 0.35rem;
        margin: 0;
        padding: 0;
        list-style: none;
    }
    .gs-plano-item {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: 0.5rem;
        padding: 0.45rem 0.6rem;
        background: var(--sys-fundo-subtil);
        border-inline-start: 3px solid var(--color-base-300);
    }
    .gs-plano-nova {
        display: grid;
        gap: 0.5rem;
        margin: 0;
        padding: 0.6rem 0.75rem;
        border: 1px dashed var(--color-base-300);
        min-width: 0;
    }
    .gs-plano-nova-campos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
        gap: 0.5rem;
    }
    .gs-plano-acoes {
        display: flex;
        justify-content: flex-end;
        gap: 0.5rem;
    }
</style>
