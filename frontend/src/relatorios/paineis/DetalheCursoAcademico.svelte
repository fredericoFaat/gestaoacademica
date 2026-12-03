<script lang="ts">
    /**
     * Detalhe do curso acadêmico no Relatório (modalidade `curso`).
     *
     * Era o snippet `secaoCursoConteudo` do `RelatoriosPainel`, com as abas do
     * detalhe embaixo da tabela de Cadastrados. O estado da aba e o accordion das
     * unidades vivem aqui — o pai só passa o curso carregado.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import { SEM_DATA, dataCurta, dataHora as data } from '../../lib/datas';
    import { percentuaisDoCurso, rotuloVinculo, tomVinculo } from '../comum';
    import Kpi from './Kpi.svelte';
    import Selo from '../../lib/ui/Selo.svelte';
    import type { DetalheCursoRelatorio } from '../tipos';
    import type { SecaoCurso } from '../tiposPainel';

    let {
        curso,
        secaoCurso = $bindable('resumo'),
    }: {
        curso: DetalheCursoRelatorio;
        secaoCurso: SecaoCurso;
    } = $props();

    /** Seções internas do detalhe do curso, na ordem de leitura. */
    const SECOES_CURSO: { valor: SecaoCurso; rotulo: string }[] = [
        { valor: 'resumo', rotulo: 'Resumo' },
        { valor: 'projeto', rotulo: 'Projeto' },
        { valor: 'curriculo', rotulo: 'Currículo' },
        { valor: 'ementas', rotulo: 'Ementas' },
        { valor: 'unidades', rotulo: 'Unidades' },
        { valor: 'avaliacoes', rotulo: 'Avaliações' },
        { valor: 'perfil', rotulo: 'Perfil e vínculos' },
        { valor: 'mapa', rotulo: 'Mapa curricular' },
    ];

    let unidadeCursoAberta = $state<number | null>(null);

    /** Nomes distintos, sem vazios, na ordem em que aparecem. */
    function unicos(valores: string[]): string[] {
        return [...new Set(valores.filter((valor) => valor !== ''))];
    }

    let percentuaisCurso = $derived(percentuaisDoCurso(curso.percentuais));
</script>

<nav class="gs-secoes" aria-label="Seções do curso">
    {#each SECOES_CURSO as secao (secao.valor)}
        <button type="button"
            class="sys-botao sys-botao-contorno sys-botao-sm gs-secao"
            class:gs-secao-ativa={secaoCurso === secao.valor}
            aria-current={secaoCurso === secao.valor ? 'page' : undefined}
            onclick={() => (secaoCurso = secao.valor)}>
            {secao.rotulo}
        </button>
    {/each}
</nav>

{#snippet conteudo(secao: SecaoCurso)}
{#if secao === 'resumo'}
            <section class="gs-kpis" aria-label="Indicadores do curso">
                <Kpi rotulo="Unidades" nota="No currículo">{curso.totalunidades}</Kpi>
                <Kpi rotulo="Carga horária" nota="Soma dos vínculos">
                    {curso.cargahorariatotal} h</Kpi>
                <Kpi rotulo="Avaliações" nota="Ligadas às unidades">
                    {curso.totalavaliacoes}</Kpi>
                <Kpi rotulo="Turmas" nota="No vínculo do curso">{curso.turmas.length}</Kpi>
            </section>
    
            <dl class="gs-informe-dados">
                <div>
                    <dt>Título</dt>
                    <dd>{curso.title}</dd>
                </div>
                <div>
                    <dt>Tipo</dt>
                    <dd>{curso.tiponome || SEM_DATA}</dd>
                </div>
                <div>
                    <dt>Projeto pedagógico</dt>
                    <dd>{curso.projeto?.name || SEM_DATA}</dd>
                </div>
                <div>
                    <dt>Currículo</dt>
                    <dd>{curso.curriculo?.name || SEM_DATA}</dd>
                </div>
                <div>
                    <dt>Perfil por competências</dt>
                    <dd>{curso.perfil?.name || SEM_DATA}</dd>
                </div>
                <div>
                    <dt>Situação do vínculo</dt>
                    <dd>
                        <Selo tom={tomVinculo(curso.situacaovinculo)}>
                            {rotuloVinculo(curso.situacaovinculo)}
                        </Selo>
                    </dd>
                </div>
                <div>
                    <dt>Vínculos</dt>
                    <dd>{curso.totalvinculos}</dd>
                </div>
                <div>
                    <dt>Criado em</dt>
                    <dd>{data(curso.timecreated)}</dd>
                </div>
            </dl>
    
            <section class="gs-bloco">
                <h4>Conteúdos curriculares</h4>
                <p class="sys-muted">
                    Percentual sobre {curso.percentuais.total} conteúdo(s)
                    do currículo.
                </p>
                <div class="gs-relatorio-tabela">
                    <Table hoverable={true} striped={true} border={false}
                        class="sys-tabela">
                        <thead>
                            <tr>
                                <th scope="col">Grupo</th>
                                <th scope="col">Situação</th>
                                <th scope="col" class="gs-numero">Conteúdos</th>
                                <th scope="col" class="gs-numero">Percentual</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each percentuaisCurso as item (item.grupo + item.rotulo)}
                                <TableBodyRow>
                                    <td>{item.grupo}</td>
                                    <td>{item.rotulo}</td>
                                    <td class="gs-numero">{item.quantidade}</td>
                                    <td class="gs-numero">{item.percentual}%</td>
                                </TableBodyRow>
                            {/each}
                        </tbody>
                    </Table>
                </div>
            </section>
    
        {:else if secao === 'projeto'}
            <section class="gs-bloco">
                <h4>Projeto pedagógico de curso</h4>
                {#if curso.projeto}
                    <dl class="gs-informe-dados">
                        <div>
                            <dt>Título</dt>
                            <dd>{curso.projeto.title}</dd>
                        </div>
                        <div>
                            <dt>Sigla</dt>
                            <dd>{curso.projeto.sigla || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Descrição</dt>
                            <dd>{curso.projeto.description || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Frequência de referência</dt>
                            <dd>{curso.projeto.frequencia > 0
                                ? `${curso.projeto.frequencia}%`
                                : 'Sem regra'}</dd>
                        </div>
                        <div>
                            <dt>Currículo herdado</dt>
                            <dd>{curso.projeto.curriculonome || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Perfil por competências herdado</dt>
                            <dd>{curso.projeto.perfilnome || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Criado em</dt>
                            <dd>{data(curso.projeto.timecreated)}</dd>
                        </div>
                        <div>
                            <dt>Alterado em</dt>
                            <dd>{data(curso.projeto.timemodified)}</dd>
                        </div>
                    </dl>
                    <p class="gs-curso-rotulo">Regra da nota da unidade</p>
                    {#if curso.projeto.regranota.length}
                        <ul class="gs-curso-lista">
                            {#each curso.projeto.regranota as regra (regra.tipoid)}
                                <li>
                                    {regra.nome || 'Modalidade removida'} — peso {regra.peso}
                                </li>
                            {/each}
                        </ul>
                    {:else}
                        <p class="sys-muted">Sem regra de nota: a nota da unidade é lançada no livro.</p>
                    {/if}
                {:else}
                    <p class="sys-vazio">Nenhum projeto pedagógico vinculado.</p>
                {/if}
            </section>
        {:else if secao === 'curriculo'}
            <section class="gs-bloco">
                <h4>Currículo</h4>
                {#if curso.curriculo}
                    <dl class="gs-informe-dados">
                        <div>
                            <dt>Título</dt>
                            <dd>{curso.curriculo.title}</dd>
                        </div>
                        <div>
                            <dt>Descrição</dt>
                            <dd>{curso.curriculo.description || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Início</dt>
                            <dd>{curso.curriculo.datainicio
                                ? dataCurta(curso.curriculo.datainicio)
                                : SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Unidades</dt>
                            <dd>{curso.totalunidades}</dd>
                        </div>
                        <div>
                            <dt>Carga horária</dt>
                            <dd>{curso.cargahorariatotal} h</dd>
                        </div>
                    </dl>
    
                    <h5 class="gs-curso-subtitulo">Estrutura curricular</h5>
                    <dl class="gs-informe-dados">
                        <div>
                            <dt>Módulos</dt>
                            <dd>{unicos(curso.vinculosuc.map((unidade) =>
                                unidade.modulonome)).join(' · ') || SEM_DATA}</dd>
                        </div>
                        <div>
                            <dt>Períodos</dt>
                            <dd>{unicos(curso.vinculosuc.map((unidade) =>
                                unidade.periodonome)).join(' · ') || SEM_DATA}</dd>
                        </div>
                    </dl>
    
                {:else}
                    <p class="sys-vazio">Nenhum currículo vinculado ao curso.</p>
                {/if}
            </section>
        {:else if secao === 'unidades'}
            <section class="gs-bloco">
                <h4>Unidades didáticas do currículo</h4>
                {#if !curso.vinculosuc.length}
                    <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
                {:else}
                    <div class="gs-relatorio-tabela">
                        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Unidade didática</th>
                                    <th scope="col">Módulo</th>
                                    <th scope="col">Período</th>
                                    <th scope="col" class="gs-numero">Carga</th>
                                    <th scope="col">Pré-requisitos</th>
                                    <th scope="col"><span class="gs-oculto">Detalhes</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each curso.vinculosuc as unidade (unidade.id)}
                                    <TableBodyRow>
                                        <td>
                                            <strong>{unidade.unidadecurricularnome}</strong>
                                            <div class="gs-relatorio-meta">
                                                <span>{unidade.unidadecode}</span>
                                                {#if unidade.tiponome}<span>{unidade.tiponome}</span>{/if}
                                            </div>
                                        </td>
                                        <td>{unidade.modulonome || SEM_DATA}</td>
                                        <td>{unidade.periodonome || SEM_DATA}</td>
                                        <td class="gs-numero">{unidade.cargahoraria} h</td>
                                        <td>
                                            {#if unidade.prerequisitos.length}
                                                <div class="gs-curso-vinculos">
                                                    {#each unidade.prerequisitos as prerequisito (prerequisito)}
                                                        <Selo tom="neutro">{prerequisito}</Selo>
                                                    {/each}
                                                </div>
                                            {:else}
                                                <span class="sys-muted">—</span>
                                            {/if}
                                        </td>
                                        <td>
                                            <button type="button"
                                                class="sys-botao sys-botao-contorno sys-botao-xs"
                                                aria-expanded={unidadeCursoAberta === unidade.id}
                                                onclick={() => (unidadeCursoAberta = unidadeCursoAberta === unidade.id
                                                    ? null
                                                    : unidade.id)}>
                                                {unidadeCursoAberta === unidade.id ? 'Ocultar' : 'Detalhes'}
                                            </button>
                                        </td>
                                    </TableBodyRow>
                                    {#if unidadeCursoAberta === unidade.id}
                                        <TableBodyRow>
                                            <td colspan="6">
                                                <div class="gs-curso-unidade">
                                                    <h5>Detalhes da unidade</h5>
                                                    <dl class="gs-informe-dados">
                                                        <div>
                                                            <dt>Título</dt>
                                                            <dd>{unidade.unidadecurricularnome}</dd>
                                                        </div>
                                                        <div>
                                                            <dt>Sigla</dt>
                                                            <dd>{unidade.unidadesigla || SEM_DATA}</dd>
                                                        </div>
                                                        <div>
                                                            <dt>Tipo</dt>
                                                            <dd>{unidade.tiponome || SEM_DATA}</dd>
                                                        </div>
                                                        <div>
                                                            <dt>Campo curricular</dt>
                                                            <dd>{unidade.campo || SEM_DATA}</dd>
                                                        </div>
                                                        <div>
                                                            <dt>Carga horária</dt>
                                                            <dd>{unidade.cargahoraria} h</dd>
                                                        </div>
                                                        <div>
                                                            <dt>Cursos Moodle</dt>
                                                            <dd>{unidade.cursos.join(', ') || SEM_DATA}</dd>
                                                        </div>
                                                    </dl>
                                                    {#if unidade.unidadedescricao}
                                                        <p class="gs-curso-linha">{unidade.unidadedescricao}</p>
                                                    {/if}
                                                    {#if unidade.ementasdetalhe.length}
                                                        <p class="gs-curso-rotulo">Ementas</p>
                                                        {#each unidade.ementasdetalhe as ementa (ementa.id)}
                                                            <div class="gs-curso-ementa">
                                                                <strong>{ementa.title}</strong>
                                                                {#if ementa.description}
                                                                    <p class="gs-curso-linha">{ementa.description}</p>
                                                                {/if}
                                                            </div>
                                                        {/each}
                                                    {/if}
                                                    {#if unidade.conteudosdetalhe.length}
                                                        <p class="gs-curso-rotulo">Conteúdos curriculares</p>
                                                        <ul class="gs-curso-lista">
                                                            {#each unidade.conteudosdetalhe as conteudo (conteudo.id)}
                                                                <li>
                                                                    <strong>{conteudo.title}</strong>
                                                                    <span class="gs-relatorio-meta">
                                                                        <span>{conteudo.teoria && conteudo.pratica
                                                                            ? 'Te/Pr'
                                                                            : conteudo.teoria
                                                                                ? 'Te'
                                                                                : conteudo.pratica ? 'Pr' : 'Sem natureza'}</span>
                                                                        <span>{conteudo.tiposconteudo.join(', ') || 'Sem tipo'}</span>
                                                                        {#if (conteudo.contextos ?? []).length}
                                                                            <span>Contextos ocupacionais: {(conteudo.contextos ?? []).join(', ')}</span>
                                                                        {/if}
                                                                        {#if conteudo.competencias.length}
                                                                            <span>Competências (herdadas): {conteudo.competencias.join(', ')}</span>
                                                                        {/if}
                                                                    </span>
                                                                    {#if conteudo.description}
                                                                        <span class="gs-curso-linha">{conteudo.description}</span>
                                                                    {/if}
                                                                </li>
                                                            {/each}
                                                        </ul>
                                                    {/if}
                                                    {#if unidade.competencias.length}
                                                        <p class="gs-curso-rotulo">Competências</p>
                                                        <div class="gs-curso-vinculos">
                                                            {#each unidade.competencias as competencia (competencia)}
                                                                <Selo tom="neutro">{competencia}</Selo>
                                                            {/each}
                                                        </div>
                                                    {/if}
                                                </div>
                                            </td>
                                        </TableBodyRow>
                                    {/if}
                                {/each}
                            </tbody>
                        </Table>
                    </div>
                {/if}
            </section>
        {:else if secao === 'ementas'}
            <section class="gs-bloco">
                <h4>Ementas e conteúdos curriculares</h4>
                {#if !curso.vinculosuc.length}
                    <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
                {:else}
                    {#each curso.vinculosuc as unidade (unidade.id)}
                        <article class="sys-cartao gs-curso-avaliacao">
                            <div class="sys-cartao-corpo">
                                <h5>{unidade.unidadecurricularnome}</h5>
                                <p class="gs-relatorio-meta">
                                    <span>{unidade.unidadesigla || 'Sem sigla'}</span>
                                    <span>{unidade.tiponome || 'Sem tipo'}</span>
                                    <span>{unidade.campo || 'Sem campo curricular'}</span>
                                </p>
                                {#if unidade.unidadedescricao}
                                    <p class="gs-curso-linha">{unidade.unidadedescricao}</p>
                                {/if}
                                {#if unidade.ementasdetalhe.length}
                                    {#each unidade.ementasdetalhe as ementa (ementa.id)}
                                        <div class="gs-curso-ementa">
                                            <strong>{ementa.title}</strong>
                                            {#if ementa.description}
                                                <p class="gs-curso-linha">{ementa.description}</p>
                                            {/if}
                                        </div>
                                    {/each}
                                {:else}
                                    <p class="sys-muted">Nenhuma ementa vinculada.</p>
                                {/if}
                                {#if unidade.conteudosdetalhe.length}
                                    <p class="gs-curso-rotulo">Conteúdos curriculares</p>
                                    <div class="gs-relatorio-tabela">
                                        <Table hoverable={true} striped={true} border={false}
                                            class="sys-tabela">
                                            <thead>
                                                <tr>
                                                    <th scope="col">Conteúdo</th>
                                                    <th scope="col">Natureza</th>
                                                    <th scope="col">Tipo</th>
                                                    <th scope="col">Contextos ocupacionais</th>
                                                    <th scope="col">Competências (herdadas)</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                {#each unidade.conteudosdetalhe as conteudo (conteudo.id)}
                                                    <TableBodyRow>
                                                        <td>
                                                            <strong>{conteudo.title}</strong>
                                                            {#if conteudo.description}
                                                                <div class="gs-relatorio-meta">
                                                                    <span>{conteudo.description}</span>
                                                                </div>
                                                            {/if}
                                                        </td>
                                                        <td>{conteudo.teoria && conteudo.pratica
                                                            ? 'Te/Pr'
                                                            : conteudo.teoria
                                                                ? 'Te'
                                                                : conteudo.pratica ? 'Pr' : SEM_DATA}</td>
                                                        <td>{conteudo.tiposconteudo.join(', ') || SEM_DATA}</td>
                                                        <td>{(conteudo.contextos ?? []).join(', ') || SEM_DATA}</td>
                                                        <td>{conteudo.competencias.join(', ') || SEM_DATA}</td>
                                                    </TableBodyRow>
                                                {/each}
                                            </tbody>
                                        </Table>
                                    </div>
                                {:else}
                                    <p class="sys-muted">Nenhum conteúdo curricular vinculado.</p>
                                {/if}
                            </div>
                        </article>
                    {/each}
                {/if}
            </section>
        {:else if secao === 'avaliacoes'}
            <section class="gs-bloco">
                <h4>Avaliações da aprendizagem do currículo</h4>
                {#if !curso.avaliacoes.length}
                    <p class="sys-vazio">Nenhuma avaliação ligada às unidades do currículo.</p>
                {:else}
                    {#each curso.avaliacoes as avaliacao (avaliacao.id)}
                        <article class="sys-cartao gs-curso-avaliacao">
                            <div class="sys-cartao-corpo">
                                <h5>{avaliacao.name}</h5>
                                <p class="gs-relatorio-meta">
                                    <span>{avaliacao.title}</span>
                                    <span>{avaliacao.sigla || 'Sem sigla'}</span>
                                    <span>{avaliacao.tipos.join(', ') || 'Sem tipo'}</span>
                                </p>
                                {#if avaliacao.description}
                                    <p class="gs-curso-linha">{avaliacao.description}</p>
                                {/if}
                                <p class="gs-curso-linha">
                                    <strong>Unidades:</strong>
                                    {avaliacao.unidades.join(', ') || SEM_DATA}
                                </p>
                                <p class="gs-curso-linha">
                                    <strong>Ementas:</strong>
                                    {avaliacao.ementas.join(', ') || SEM_DATA}
                                </p>
                                <p class="gs-curso-linha">
                                    <strong>Quizzes:</strong>
                                    {avaliacao.quizzes.join(', ') || SEM_DATA}
                                </p>
                            </div>
                        </article>
                    {/each}
                {/if}
            </section>
        {:else if secao === 'perfil'}
            <section class="gs-bloco">
                <h4>Perfil por competências</h4>
                {#if curso.perfil}
                    <dl class="gs-informe-dados">
                        <div>
                            <dt>Título</dt>
                            <dd>{curso.perfil.title}</dd>
                        </div>
                        <div>
                        </div>
                    </dl>
                {:else}
                    <p class="sys-vazio">Nenhum perfil por competências vinculado.</p>
                {/if}
            </section>
    
            <section class="gs-bloco">
                <h4>Turmas</h4>
                {#if curso.turmas.length}
                    <div class="gs-curso-vinculos">
                        {#each curso.turmas as turma (turma)}
                            <Selo tom="info">{turma}</Selo>
                        {/each}
                    </div>
                {:else}
                    <p class="sys-muted">Nenhuma turma no vínculo.</p>
                {/if}
            </section>
    
            <section class="gs-bloco">
                <h4>Especialidades</h4>
                {#if curso.especialidades.length}
                    <div class="gs-curso-vinculos">
                        {#each curso.especialidades as especialidade (especialidade)}
                            <Selo tom="neutro">{especialidade}</Selo>
                        {/each}
                    </div>
                {:else}
                    <p class="sys-muted">Nenhuma especialidade no vínculo.</p>
                {/if}
            </section>
        {:else}
            <section class="gs-bloco">
                <h4>Mapa curricular</h4>
                <p class="sys-muted">
                    Cada unidade didática do currículo e as unidades que precisam ser
                    cumpridas antes dela.
                </p>
                {#if !curso.vinculosuc.length}
                    <p class="sys-vazio">Nenhuma unidade didática no currículo.</p>
                {:else}
                    <ul class="gs-mapa">
                        {#each curso.vinculosuc as unidade (unidade.id)}
                            <li>
                                <span class="gs-mapa-no">
                                    <strong>{unidade.unidadecurricularnome}</strong>
                                    <span class="sys-muted">
                                        {unidade.periodonome || 'Sem período'}
                                        · {unidade.cargahoraria} h
                                    </span>
                                </span>
                                <span class="gs-mapa-seta" aria-hidden="true">→</span>
                                <span class="gs-mapa-prerequisitos">
                                    {#if unidade.prerequisitos.length}
                                        {#each unidade.prerequisitos as prerequisito (prerequisito)}
                                            <Selo tom="neutro">{prerequisito}</Selo>
                                        {/each}
                                    {:else}
                                        <span class="sys-muted">Sem pré-requisito</span>
                                    {/if}
                                </span>
                            </li>
                        {/each}
                    </ul>
                {/if}
            </section>
        {/if}
{/snippet}

{@render conteudo(secaoCurso)}
