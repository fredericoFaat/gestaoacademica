<script lang="ts">
    import { dataCurta } from '../../lib/datas';
    import MultiSelect from '../../lib/MultiSelect.svelte';
    import Paginacao from '../../lib/Paginacao.svelte';
    import { paginaEfetiva } from '../../lib/paginar';
    import Alerta from '../../lib/ui/Alerta.svelte';
    import type { EventoRascunho, SobreposicaoEvento } from './tipos';

    interface Props {
        aberto: boolean;
        novo: boolean;
        /** Evento aberto pelo card da matriz: pode ser excluído na hora. */
        podeExcluir: boolean;
        erro: string;
        formEvento: EventoRascunho;
        conflitos: SobreposicaoEvento[];
        agendaids: number[];
        nomeAgenda: (agendaid: number) => string;
        cursoEvento: string;
        cursosDoEvento: { chave: string; id: number; nome: string; projetoid: number }[];
        projetoEvento: number;
        nomesProjetos: Map<number, string>;
        turmasDoProjeto: string[];
        subturmasDoEvento: { id: number; title: string }[];
        usuariosSubturmas: { id: number; nome: string; email?: string }[];
        carregandoUsuarios: boolean;
        paginaEstudantes: number;
        paginasEstudantes: number;
        estudantesVisiveis: { id: number; nome: string; email?: string }[];
        unidadesDoProjeto: { id: number; nome: string }[];
        docentesUnidade: { id: number; nome: string; username: string }[];
        carregandoDocentesUnidade: boolean;
        aoFechar: () => void;
        aoSalvar: () => void;
        aoExcluir: () => void;
        aoEscolherCurso: (chave: string) => void;
        aoAlternarSubturma: (id: number) => void;
        aoEscolherUnidade: (id: number) => void;
        aoPaginar: (pagina: number) => void;
    }

    let {
        aberto,
        novo,
        podeExcluir,
        erro,
        formEvento = $bindable(),
        conflitos,
        agendaids,
        nomeAgenda,
        cursoEvento,
        cursosDoEvento,
        projetoEvento,
        nomesProjetos,
        turmasDoProjeto,
        subturmasDoEvento,
        usuariosSubturmas,
        carregandoUsuarios,
        paginaEstudantes,
        paginasEstudantes,
        estudantesVisiveis,
        unidadesDoProjeto,
        docentesUnidade,
        carregandoDocentesUnidade,
        aoFechar,
        aoSalvar,
        aoExcluir,
        aoEscolherCurso,
        aoAlternarSubturma,
        aoEscolherUnidade,
        aoPaginar,
    }: Props = $props();

    let dialogo: HTMLDialogElement;

    // Mesmo contrato do modal do dia: o estado manda abrir/fechar e o Esc
    // devolve o fechamento ao componente principal.
    $effect(() => {
        if (!dialogo) {
            return;
        }
        if (aberto && !dialogo.open) {
            dialogo.showModal();
        } else if (!aberto && dialogo.open) {
            dialogo.close();
        }
    });
</script>

<dialog bind:this={dialogo} class="sys-caixa-dialogo gs-modal-evento" aria-labelledby="gs-evento-titulo"
    oncancel={(evento) => { evento.preventDefault(); aoFechar(); }}>
    <div class="sys-painel-cabecalho">
        <div class="sys-faixa-escura">
            <h2 id="gs-evento-titulo">
                {novo ? 'Novo evento' : 'Editar evento'}
            </h2>
        </div>
        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-sm" onclick={aoFechar}>Fechar</button>
    </div>
    <div class="sys-cartao-corpo sys-dialogo-corpo gs-evento-form">

        {#if erro}
            <Alerta tom="erro" papel="alert">{erro}</Alerta>
        {/if}

        <label class="sys-label" for="gs-evento-nome">Nome do evento</label>
        <input id="gs-evento-nome" class="sys-campo" type="text" maxlength="255" bind:value={formEvento.name} />

        <!-- Agenda do evento: o rascunho reúne as agendas selecionadas, e salvar grava
             o mesmo evento em todas elas — a linha diz onde ele já está hoje. -->
        {#if novo}
            <p class="sys-muted gs-evento-agendas">
                Será criado nas agendas selecionadas: {agendaids.map(nomeAgenda).join(', ')
                    || 'nenhuma agenda selecionada'}.
            </p>
        {:else}
            <p class="sys-muted gs-evento-agendas">
                Agenda(s) do evento: {(formEvento.agendas ?? []).map(nomeAgenda).join(', ')
                    || (agendaids.length > 1 ? 'nenhuma agenda selecionada' : nomeAgenda(agendaids[0]))}.
                {#if agendaids.length > 1}
                    Ao salvar, o evento é gravado nas {agendaids.length} agendas selecionadas.
                {/if}
            </p>
        {/if}

        {#if conflitos.length > 0}
            <Alerta tom="aviso" papel="status">
                <strong>Sobreposição de horário</strong>
                <ul class="gs-conflitos">
                    {#each conflitos as conflito, i (i)}
                        <li>
                            {dataCurta(conflito.data)} · {conflito.inicio}–{conflito.fim} · {conflito.nome}
                            · Agendas: {conflito.agendas}
                        </li>
                    {/each}
                </ul>
            </Alerta>
        {/if}

        <div class="gs-evento-horarios">
            <div>
                <label class="sys-label" for="gs-evento-inicio">Início</label>
                <input id="gs-evento-inicio" class="sys-campo" type="time" bind:value={formEvento.starttime} />
            </div>
            <div>
                <label class="sys-label" for="gs-evento-fim">Término</label>
                <input id="gs-evento-fim" class="sys-campo" type="time" bind:value={formEvento.endtime} />
            </div>
        </div>

        <label class="sys-label" for="gs-evento-curso">Curso</label>
        <select id="gs-evento-curso" class="sys-selecao" value={cursoEvento}
            onchange={(evento) => aoEscolherCurso(evento.currentTarget.value)}>
            <option value="">Selecione o curso…</option>
            {#each cursosDoEvento as curso (curso.chave)}
                <option value={curso.chave}>{curso.nome}</option>
            {/each}
        </select>

        {#if projetoEvento > 0}
            <div class="gs-evento-heranca">
                <span class="sys-label" id="gs-evento-projeto">Projeto pedagógico herdado</span>
                <p class="gs-evento-turma" aria-labelledby="gs-evento-projeto">
                    {nomesProjetos.get(projetoEvento) ?? `#${projetoEvento}`}
                </p>

                <span class="sys-label" id="gs-evento-turma">Turma herdada</span>
                <p class="gs-evento-turma" aria-labelledby="gs-evento-turma">
                    {turmasDoProjeto.length > 0
                        ? turmasDoProjeto.join(', ')
                        : 'O projeto não tem turma no vínculo do curso.'}
                </p>

                <span class="sys-label" id="gs-evento-subturmas">Subturmas herdadas pela agenda</span>
                {#if subturmasDoEvento.length > 0}
                    <ul class="gs-subturmas" aria-labelledby="gs-evento-subturmas">
                        {#each subturmasDoEvento as subturma (subturma.id)}
                            <li>
                                <label class="gs-subturma">
                                    <input type="checkbox"
                                        checked={formEvento.subturmaids.includes(subturma.id)}
                                        onchange={() => aoAlternarSubturma(subturma.id)} />
                                    {subturma.title}
                                </label>
                            </li>
                        {/each}
                    </ul>
                    <p class="sys-muted">
                        {formEvento.subturmaids.length} de {subturmasDoEvento.length} subturma(s)
                        mantida(s) no evento. A lista é a das subturmas relacionadas à agenda;
                        desmarque a que não participa deste encontro.
                    </p>

                    {#if formEvento.subturmaids.length > 0}
                        <span class="sys-label" id="gs-evento-estudantes">
                            Estudantes das subturmas ({usuariosSubturmas.length})
                        </span>
                        {#if carregandoUsuarios}
                            <p class="sys-muted" role="status" aria-busy="true">Carregando os estudantes…</p>
                        {:else if usuariosSubturmas.length === 0}
                            <p class="sys-muted">Nenhum estudante nas subturmas selecionadas.</p>
                        {:else}
                            <ul class="gs-evento-estudantes" aria-labelledby="gs-evento-estudantes">
                                {#each estudantesVisiveis as usuario (usuario.id)}
                                    <li>{usuario.nome}</li>
                                {/each}
                            </ul>
                            <Paginacao pagina={paginaEfetiva(paginaEstudantes, paginasEstudantes)}
                                paginas={paginasEstudantes} rotulo="Estudantes das subturmas"
                                aoMudar={aoPaginar} />
                        {/if}
                    {/if}
                {:else}
                    <p class="sys-muted">Nenhuma subturma cadastrada nas turmas deste projeto.</p>
                {/if}
            </div>
        {/if}

        <label class="sys-label" for="gs-evento-unidade">Unidade didática</label>
        <select id="gs-evento-unidade" class="sys-selecao" disabled={projetoEvento <= 0}
            value={formEvento.unidadeids[0] ?? 0}
            onchange={(evento) => aoEscolherUnidade(Number(evento.currentTarget.value))}>
            <option value={0}>
                {projetoEvento <= 0 ? 'Selecione o curso primeiro…' : 'Selecione a unidade didática…'}
            </option>
            {#each unidadesDoProjeto as unidade (unidade.id)}
                <option value={unidade.id}>{unidade.nome}</option>
            {/each}
        </select>

        <!-- Docentes designados: a designação em vigor da unidade didática do
             evento, escolhida no multiselect e gravada com o evento (o cadastro
             é do atalho Designação). -->
        {#if formEvento.unidadeids.length === 0}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted">Escolha a unidade didática para selecionar os docentes designados.</p>
        {:else if carregandoDocentesUnidade}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted" role="status" aria-busy="true">Carregando os docentes…</p>
        {:else if docentesUnidade.length === 0}
            <span class="sys-label">Docentes designados</span>
            <p class="sys-muted">Nenhuma designação em vigor para a unidade didática do evento.</p>
        {:else}
            <MultiSelect rotulo="Docentes designados"
                opcoes={docentesUnidade.map((docente) => ({
                    id: docente.id,
                    nome: `${docente.nome} (${docente.username})`,
                }))}
                bind:selecionados={formEvento.docenteids}
                textoVazio="Nenhuma designação em vigor para a unidade didática do evento." />
            <p class="sys-muted">Os docentes escolhidos ficam vinculados ao evento.</p>
        {/if}

        <div class="sys-dialogo-rodape">
            {#if podeExcluir && !novo}
                <button type="button"
                    class="sys-botao sys-botao-perigo gs-evento-excluir"
                    onclick={aoExcluir}>
                    Excluir evento
                </button>
            {/if}
            <button type="button" class="sys-botao sys-botao-contorno" onclick={aoFechar}>Cancelar</button>
            <button type="button" class="sys-botao sys-botao-primario" onclick={aoSalvar}>Salvar evento</button>
        </div>
    </div>
</dialog>

<style>
    /* O evento tem mais campos (curso, projeto, subturmas e docentes) e abre
       mais largo que o modal do dia. */
    .gs-modal-evento {
        width: min(880px, calc(100vw - 2rem));
    }
    .gs-evento-form {
        display: grid;
        gap: 0.5rem;
    }
    /* A ação destrutiva fica à esquerda; Cancelar/Salvar continuam à direita. */
    .gs-evento-excluir {
        margin-right: auto;
    }
    .gs-evento-horarios {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(8rem, 1fr));
        gap: 0.5rem;
    }
    .gs-evento-heranca {
        display: grid;
        gap: 0.25rem;
        padding: 0.6rem 0.7rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-fundo-subtil);
    }
    .gs-evento-turma {
        margin: 0;
        font-size: 0.9rem;
    }
    .gs-subturmas {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.2rem;
    }
    .gs-subturma {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.9rem;
    }
    /* Estudantes das subturmas marcadas no evento: lista curta e rolável. */
    .gs-evento-estudantes {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.15rem;
        max-height: 12rem;
        overflow: auto;
        font-size: 0.9rem;
    }
    .gs-conflitos {
        margin: 0.25rem 0 0;
        padding-left: 1.2rem;
    }
</style>
