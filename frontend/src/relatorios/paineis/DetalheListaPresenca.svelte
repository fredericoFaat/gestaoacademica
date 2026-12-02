<script lang="ts">
    /**
     * Detalhe da lista de presença no Relatório (modalidade `lista_presenca`).
     *
     * Saiu do `RelatoriosPainel`... era o snippet `conteudoLista` do
     * `RelatoriosPainel`: identificação da lista, eventos, presenças, taxa e
     * pareceres. As estatísticas de presença e as fatias do donut são derivadas
     * do próprio registro aqui, porque só esta tela as usa.
     */
    import { Table, TableBodyRow } from 'flowbite-svelte';
    import PieChart from '../../lib/graficos/PieChart.svelte';
    import { PALETA_GRAFICO } from '../../lib/graficos/tema';
    import { SEM_DATA, dataDoDia, dataHora as data } from '../../lib/datas';
    import type { RegistroRelatorio } from '../tiposPainel';

    let {
        registro,
        aoDetalheGrafico,
    }: {
        registro: RegistroRelatorio;
        /** Clique numa fatia do donut de presença (detalhe do gráfico). */
        aoDetalheGrafico: (titulo: string, dados?: Record<string, string | number | null> | null) => void;
    } = $props();

    let statsPresenca = $derived.by(() => {
        const alunos = registro.lista?.alunos ?? [];
        const presentes = alunos.filter((aluno) => aluno.presenca === 'P').length;
        const ausentes = alunos.filter((aluno) => aluno.presenca !== 'P');
        const comMotivo = ausentes.filter((aluno) => (aluno.motivo ?? '').trim() !== '').length;
        return {
            total: alunos.length,
            presentes,
            ausentes: ausentes.length,
            comMotivo,
            semMotivo: ausentes.length - comMotivo,
            taxa: alunos.length ? Math.round((presentes / alunos.length) * 100) : 0,
        };
    });

    let fatiasPresenca = $derived([
        { rotulo: 'Presentes', total: statsPresenca.presentes, cor: PALETA_GRAFICO[0] },
        { rotulo: 'Ausentes com motivo', total: statsPresenca.comMotivo, cor: PALETA_GRAFICO[1] },
        { rotulo: 'Ausentes sem motivo', total: statsPresenca.semMotivo, cor: PALETA_GRAFICO[2] },
    ].filter((fatia) => fatia.total > 0));
</script>

{#if registro.lista}
    {@const dados = registro.lista}
    {@const cabecalho = dados.lista}
    {@const presentes = dados.alunos.filter((aluno) => aluno.presenca === 'P').length}
    {@const ausentes = dados.alunos.filter((aluno) => aluno.presenca === 'A').length}
    {@const unidadesPorId = new Map(
        (registro.unidades ?? []).map((unidade) => [unidade.id, unidade.nome]),
    )}
    <header class="gs-impressao-cabecalho">
        <h3>{registro.enquete.title || registro.enquete.name}</h3>
        <p class="sys-muted">Lista de presença · {registro.tipo}</p>
    </header>

    <Table hoverable={true} striped={true} border={false} class="sys-tabela">
        <thead>
            <tr>
                <th scope="col">Informação</th>
                <th scope="col">Valor</th>
            </tr>
        </thead>
        <tbody>
            <TableBodyRow>
                <td>Criada por</td>
                <td>{registro.enquete.criadopor || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Criada em</td>
                <td>{data(registro.enquete.timecreated)}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Situação</td>
                <td>{registro.enquete.arquivada ? 'Arquivada' : 'Em andamento'}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Projeto pedagógico</td>
                <td>{cabecalho?.projetonome || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Unidades didáticas</td>
                <td>
                    {(registro.unidades ?? []).map((unidade) => unidade.nome).join(' · ')
                        || SEM_DATA}
                </td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Curso</td>
                <td>{cabecalho?.cursonome || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Observações</td>
                <td>{cabecalho?.observacoes || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Tempo limite</td>
                <td>{cabecalho?.tempo_limite ? `${cabecalho.tempo_limite} min` : SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Docente designado (assinatura)</td>
                <td>
                    {cabecalho?.docenteausente
                        ? 'Docente ausente'
                        : (cabecalho?.docentenome || SEM_DATA)}
                </td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Acesso irregular (fora do prazo)</td>
                <td>{cabecalho?.acessoirregular ? 'Sim' : 'Não'}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Presença de turma (sem subturma)</td>
                <td>{cabecalho?.presencadeturma ? 'Sim' : 'Não'}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Reprogramação</td>
                <td>{cabecalho?.reprogramacao
                    ? `Sim — ${cabecalho?.unidadereprogramadanome || SEM_DATA}`
                    : 'Não'}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Primeiro encaminhamento</td>
                <td>{cabecalho?.encaminhadornome || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Parecer da assinatura</td>
                <td>{cabecalho?.assinatura?.parecer || SEM_DATA}</td>
            </TableBodyRow>
            <TableBodyRow>
                <td>Assinado em</td>
                <td>{cabecalho?.assinatura?.data ? data(cabecalho.assinatura.data) : SEM_DATA}</td>
            </TableBodyRow>
        </tbody>
    </Table>

    <h4>Eventos</h4>
    {#if dados.eventos.length === 0}
        <p class="sys-muted">Nenhum evento na lista.</p>
    {:else}
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col">Data</th>
                    <th scope="col">Início</th>
                    <th scope="col">Término</th>
                    <th scope="col">Evento</th>
                    <th scope="col">Unidade didática</th>
                </tr>
            </thead>
            <tbody>
                {#each dados.eventos as evento (evento.id)}
                    <TableBodyRow>
                        <td>{dataDoDia(evento.data)}</td>
                        <td>{evento.starttime}</td>
                        <td>{evento.endtime}</td>
                        <td>{evento.nome}</td>
                        <td>
                            {(evento.unidadeids ?? [])
                                .map((id) => unidadesPorId.get(id) ?? SEM_DATA)
                                .join(' · ') || SEM_DATA}
                        </td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    {/if}

    <h4>Presenças</h4>
    <p class="sys-muted">
        {presentes} presente(s) · {ausentes} ausente(s)
        de {dados.alunos.length} discente(s)
    </p>
    {#if dados.alunos.length === 0}
        <p class="sys-muted">Nenhum discente na lista.</p>
    {:else}
        <Table hoverable={true} striped={true} border={false} class="sys-tabela">
            <thead>
                <tr>
                    <th scope="col">Discente</th>
                    <th scope="col">Presença</th>
                    <th scope="col">Motivo da ausência</th>
                    <th scope="col">Observação</th>
                </tr>
            </thead>
            <tbody>
                {#each dados.alunos as aluno (aluno.userid)}
                    <TableBodyRow>
                        <td>{aluno.nome}</td>
                        <td>
                            {aluno.presenca === 'P'
                                ? 'Presente (P)'
                                : aluno.presenca === 'A' ? 'Ausente (A)' : SEM_DATA}
                        </td>
                        <!-- Só a sigla do motivo, como nas demais telas da lista. -->
                        <td>{aluno.motivosigla || aluno.motivo || SEM_DATA}</td>
                        <td>{aluno.observacao || SEM_DATA}</td>
                    </TableBodyRow>
                {/each}
            </tbody>
        </Table>
    {/if}

    <section class="gs-bloco">
        <h4>Presença</h4>
        <dl class="gs-estatisticas">
            <div>
                <dt>Discentes</dt>
                <dd>{statsPresenca.total}</dd>
            </div>
            <div>
                <dt>Presentes</dt>
                <dd>{statsPresenca.presentes}</dd>
            </div>
            <div>
                <dt>Ausentes</dt>
                <dd>{statsPresenca.ausentes}</dd>
            </div>
            <div>
                <dt>Ausências com motivo</dt>
                <dd>{statsPresenca.comMotivo}</dd>
            </div>
            <div>
                <dt>Taxa de presença</dt>
                <dd>{statsPresenca.taxa}%</dd>
            </div>
        </dl>
        {#if fatiasPresenca.length}
            <PieChart
                fatias={fatiasPresenca}
                centroTitulo={`${statsPresenca.taxa}%`}
                centroSubtitulo="presença"
                ariaLabel="Distribuição de presença"
                onselect={(f) => aoDetalheGrafico(f.rotulo, { Situação: f.rotulo, Total: f.total })}
            />
        {/if}
    </section>

    <h4>Pareceres</h4>
    {#if registro.pareceres.length === 0}
        <p class="sys-muted">Nenhum parecer registrado.</p>
    {:else}
        <ul class="gs-lista-pareceres">
            {#each registro.pareceres as parecer, indice (indice)}
                <li>
                    <p>{parecer.parecer}</p>
                    <p class="sys-muted">
                        {parecer.usuario || SEM_DATA} · {data(parecer.timemodified)}
                    </p>
                </li>
            {/each}
        </ul>
    {/if}
{/if}
