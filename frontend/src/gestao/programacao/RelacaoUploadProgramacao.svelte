<script lang="ts" module>
    /** Resolução de uma agenda ou unidade do arquivo (`programacao_upload` no servidor). */
    export type OrigemRelacao = 'automatica' | 'selecionada' | 'pendente' | 'ambigua' | 'invalida';

    /** Mapa devolvido pela prévia da programação. */
    export interface MapaUploadProgramacao {
        agendas: { token: string; agendaid: number; origem: OrigemRelacao; linhas: number }[];
        unidades: { agenda: string; token: string; unidadeid: number; origem: OrigemRelacao; eventos: number }[];
        /** Cada evento do arquivo e se entra na modalidade de horário da agenda ou é avulso. */
        eventos: {
            agenda: string; data: string; name: string; starttime: string; endtime: string;
            namodalidade: boolean; sugestao: { name: string; starttime: string; endtime: string } | null;
        }[];
        catalogo: { id: number; title: string; unidades: { id: number; title: string; sigla: string }[] }[];
    }

    /** Escolhas feitas na tela, enviadas à prévia e à importação. */
    export interface MapeamentosProgramacao {
        agendas: Record<string, number>;
        unidades: Record<string, Record<string, number>>;
        /** Com ela, evento avulso (fora da modalidade de horário) bloqueia a linha. */
        exigirmodalidade?: boolean;
    }

    /**
     * Agendas e unidades ainda sem relação (e, exigindo a modalidade, os eventos
     * avulsos): a importação fica bloqueada.
     */
    export function pendenciasDoMapa(mapa: MapaUploadProgramacao | null, exigirmodalidade = false): number {
        if (!mapa) return 0;
        return mapa.agendas.filter((agenda) => agenda.agendaid <= 0).length
            + mapa.unidades.filter((unidade) => unidade.unidadeid <= 0).length
            + (exigirmodalidade ? (mapa.eventos ?? []).filter((evento) => !evento.namodalidade).length : 0);
    }
</script>

<script lang="ts">
    /**
     * Upload em massa da programação: relaciona cada agenda e cada unidade
     * didática citadas no arquivo com os cadastros. A agenda é escolhida entre
     * todas; a unidade, só entre as **herdadas pela agenda escolhida** (curso
     * acadêmico → vínculo do curso → currículo). O que o servidor reconheceu sem
     * dúvida já vem escolhido e pode ser trocado; o resto fica pendente e a
     * importação só é liberada sem pendência. Cada troca refaz a prévia.
     */
    import Selo from '../../lib/ui/Selo.svelte';

    let { mapa, mapeamentos, ocupado = false, aoMudar }: {
        mapa: MapaUploadProgramacao;
        mapeamentos: MapeamentosProgramacao;
        ocupado?: boolean;
        aoMudar: (mapeamentos: MapeamentosProgramacao) => void;
    } = $props();

    const SITUACAO: Record<OrigemRelacao, { texto: string; tom: 'sucesso' | 'info' | 'aviso' | 'erro' }> = {
        automatica: { texto: 'Reconhecida', tom: 'sucesso' },
        selecionada: { texto: 'Escolhida', tom: 'info' },
        pendente: { texto: 'Selecione', tom: 'aviso' },
        ambigua: { texto: 'Ambígua: selecione', tom: 'aviso' },
        invalida: { texto: 'Escolha inválida', tom: 'erro' },
    };

    const agendaPorToken = $derived(new Map(mapa.agendas.map((agenda) => [agenda.token, agenda])));
    const catalogoPorId = $derived(new Map(mapa.catalogo.map((agenda) => [agenda.id, agenda])));
    const pendencias = $derived(pendenciasDoMapa(mapa, mapeamentos.exigirmodalidade));
    const avulsos = $derived((mapa.eventos ?? []).filter((evento) => !evento.namodalidade).length);

    function escolherAgenda(token: string, valor: string): void {
        const agendas = { ...mapeamentos.agendas };
        const id = Number(valor);
        if (id > 0) agendas[token] = id;
        else delete agendas[token];
        // As unidades dependem da agenda: trocar a agenda refaz a relação delas.
        const unidades = { ...mapeamentos.unidades };
        delete unidades[token];
        aoMudar({ ...mapeamentos, agendas, unidades });
    }

    function escolherUnidade(agenda: string, token: string, valor: string): void {
        const unidades = { ...mapeamentos.unidades, [agenda]: { ...(mapeamentos.unidades[agenda] ?? {}) } };
        const id = Number(valor);
        if (id > 0) unidades[agenda][token] = id;
        else delete unidades[agenda][token];
        aoMudar({ ...mapeamentos, unidades });
    }

    function exigirModalidade(marcado: boolean): void {
        aoMudar({ ...mapeamentos, exigirmodalidade: marcado });
    }

    /** `aaaa-mm-dd` → `dd/mm/aaaa`, sem passar pelo fuso. */
    function dataCurtaIso(iso: string): string {
        const [ano, mes, dia] = iso.split('-');
        return ano && mes && dia ? `${dia}/${mes}/${ano}` : iso;
    }

    function rotuloUnidade(unidade: { title: string; sigla: string }): string {
        return unidade.sigla ? `${unidade.title} (${unidade.sigla})` : unidade.title;
    }
</script>

<section class="sys-cartao gs-relacao-upload" aria-labelledby="gs-relacao-upload-titulo">
    <div class="sys-cartao-corpo">
        <h3 id="gs-relacao-upload-titulo" class="sys-cartao-titulo">Relacionar agendas e unidades didáticas</h3>
        <p class="sys-muted">
            A importação só grava a programação quando cada agenda e cada unidade didática do arquivo
            estão relacionadas a um cadastro. As unidades são as herdadas pela agenda escolhida.
        </p>
        <label class="gs-relacao-exigir">
            <input type="checkbox" class="sys-caixa-selecao" disabled={ocupado}
                checked={!!mapeamentos.exigirmodalidade}
                onchange={(evento) => exigirModalidade(evento.currentTarget.checked)} />
            Exigir que todos os eventos estejam na modalidade de horário da agenda
        </label>
        <p class="sys-muted">
            O evento entra na modalidade de horário quando o nome, o início e o término são iguais aos de um
            tempo da modalidade da agenda; senão é <strong>avulso</strong> e aparece em “Fora da modalidade” na
            matriz. Com a opção marcada, cada evento avulso precisa ser corrigido no arquivo antes de importar.
            {#if avulsos > 0}<Selo tom="aviso" tamanho="sm">{avulsos} evento(s) avulso(s)</Selo>{/if}
        </p>
        <p role="status">
            {#if pendencias > 0}
                <Selo tom="aviso">{pendencias} pendência(s)</Selo>
            {:else}
                <Selo tom="sucesso">Tudo relacionado</Selo>
            {/if}
        </p>

        {#each mapa.agendas as agenda (agenda.token)}
            {@const escolhida = agenda.agendaid > 0 ? catalogoPorId.get(agenda.agendaid) : undefined}
            {@const unidades = mapa.unidades.filter((unidade) => unidade.agenda === agenda.token)}
            {@const eventosAgenda = (mapa.eventos ?? []).filter((evento) => evento.agenda === agenda.token)}
            {@const avulsosAgenda = eventosAgenda.filter((evento) => !evento.namodalidade).length}
            <fieldset class="gs-relacao-agenda">
                <legend>Agenda no arquivo: <strong>{agenda.token || '(vazio)'}</strong></legend>
                <div class="gs-relacao-linha">
                    <label class="sys-label" for={`gs-relacao-agenda-${agenda.token}`}>Agenda</label>
                    <select id={`gs-relacao-agenda-${agenda.token}`} class="sys-selecao" disabled={ocupado}
                        value={String(agenda.agendaid > 0 ? agenda.agendaid : '')}
                        onchange={(evento) => escolherAgenda(agenda.token, evento.currentTarget.value)}>
                        <option value="">Selecione a agenda</option>
                        {#each mapa.catalogo as opcao (opcao.id)}
                            <option value={String(opcao.id)}>{opcao.title}</option>
                        {/each}
                    </select>
                    <Selo tom={SITUACAO[agenda.origem].tom} tamanho="sm">{SITUACAO[agenda.origem].texto}</Selo>
                </div>

                {#if unidades.length > 0}
                    <table class="sys-tabela gs-relacao-tabela" aria-label={`Unidades didáticas da agenda ${agenda.token}`}>
                        <thead>
                            <tr>
                                <th scope="col">Unidade no arquivo</th>
                                <th scope="col">Eventos</th>
                                <th scope="col">Unidade didática da agenda</th>
                                <th scope="col">Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            {#each unidades as unidade (unidade.token)}
                                {@const situacao = SITUACAO[unidade.origem]}
                                <tr>
                                    <td>{unidade.token}</td>
                                    <td>{unidade.eventos}</td>
                                    <td>
                                        {#if !escolhida}
                                            <span class="sys-muted">Escolha a agenda primeiro</span>
                                        {:else if escolhida.unidades.length === 0}
                                            <span class="sys-muted">A agenda não herda unidades (sem curso acadêmico com currículo)</span>
                                        {:else}
                                            <select class="sys-selecao" disabled={ocupado}
                                                aria-label={`Unidade didática para ${unidade.token}`}
                                                value={String(unidade.unidadeid > 0 ? unidade.unidadeid : '')}
                                                onchange={(evento) => escolherUnidade(agenda.token, unidade.token,
                                                    evento.currentTarget.value)}>
                                                <option value="">Selecione a unidade</option>
                                                {#each escolhida.unidades as opcao (opcao.id)}
                                                    <option value={String(opcao.id)}>{rotuloUnidade(opcao)}</option>
                                                {/each}
                                            </select>
                                        {/if}
                                    </td>
                                    <td>
                                        {#if agendaPorToken.get(unidade.agenda)?.agendaid}
                                            <Selo tom={situacao.tom} tamanho="sm">{situacao.texto}</Selo>
                                        {:else}
                                            <Selo tom="aviso" tamanho="sm">Aguardando a agenda</Selo>
                                        {/if}
                                    </td>
                                </tr>
                            {/each}
                        </tbody>
                    </table>
                {:else}
                    <p class="sys-muted">Os eventos desta agenda não citam unidades didáticas pelo nome.</p>
                {/if}

                {#if eventosAgenda.length > 0}
                    <!-- Aberto quando há avulso: é onde está o que pode precisar de correção. -->
                    <details class="gs-relacao-eventos" open={avulsosAgenda > 0}>
                        <summary>
                            Eventos do arquivo: {eventosAgenda.length - avulsosAgenda} na modalidade de horário,
                            {avulsosAgenda} avulso(s)
                        </summary>
                        <table class="sys-tabela gs-relacao-tabela" aria-label={`Eventos da agenda ${agenda.token}`}>
                            <thead>
                                <tr>
                                    <th scope="col">Dia</th>
                                    <th scope="col">Evento</th>
                                    <th scope="col">Horário</th>
                                    <th scope="col">Situação</th>
                                    <th scope="col">Correção sugerida</th>
                                </tr>
                            </thead>
                            <tbody>
                                {#each eventosAgenda as evento, i (i)}
                                    <tr class:gs-relacao-avulso={!evento.namodalidade}>
                                        <td>{dataCurtaIso(evento.data)}</td>
                                        <td>{evento.name}</td>
                                        <td>{evento.starttime}–{evento.endtime}</td>
                                        <td>
                                            {#if evento.namodalidade}
                                                <Selo tom="sucesso" tamanho="sm">Na modalidade de horário</Selo>
                                            {:else}
                                                <Selo tom={mapeamentos.exigirmodalidade ? 'erro' : 'aviso'} tamanho="sm">
                                                    {mapeamentos.exigirmodalidade ? 'Avulso: corrija' : 'Avulso'}
                                                </Selo>
                                            {/if}
                                        </td>
                                        <td>
                                            {#if !evento.namodalidade && evento.sugestao}
                                                {evento.sugestao.name} {evento.sugestao.starttime}–{evento.sugestao.endtime}
                                            {:else if !evento.namodalidade}
                                                <span class="sys-muted">A agenda não tem modalidade de horário com tempos</span>
                                            {:else}
                                                <span class="sys-muted">—</span>
                                            {/if}
                                        </td>
                                    </tr>
                                {/each}
                            </tbody>
                        </table>
                    </details>
                {/if}
            </fieldset>
        {/each}
    </div>
</section>

<style>
    .gs-relacao-upload .sys-cartao-corpo {
        display: grid;
        gap: 0.6rem;
    }
    .gs-relacao-agenda {
        display: grid;
        gap: 0.5rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.6rem 0.75rem;
        min-width: 0;
    }
    .gs-relacao-agenda legend {
        padding: 0 0.25rem;
        font-size: 0.9rem;
    }
    .gs-relacao-linha {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto;
        align-items: center;
        gap: 0.5rem;
    }
    .gs-relacao-tabela {
        width: 100%;
    }
    .gs-relacao-exigir {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        font-weight: 600;
    }
    .gs-relacao-eventos summary {
        cursor: pointer;
        font-size: 0.9rem;
        padding: 0.25rem 0;
    }
    .gs-relacao-eventos table {
        margin-top: 0.4rem;
    }
    .gs-relacao-avulso td {
        background: color-mix(in srgb, var(--color-warning) 12%, transparent);
    }
    .gs-relacao-tabela select {
        width: 100%;
        min-width: 12rem;
    }
    @media (max-width: 600px) {
        .gs-relacao-linha {
            grid-template-columns: 1fr;
        }
    }
</style>
