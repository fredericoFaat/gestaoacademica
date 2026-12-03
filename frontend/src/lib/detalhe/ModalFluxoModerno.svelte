<script lang="ts" module>
    import type { ResultadoModalFluxo as ResultadoModulo } from './ConteudoModalFluxo.svelte';

    /** Modalidades cujo modal de Analisar/Arquivar usa o padrão Moderno (gs-md). */
    const MODALIDADES_MODERNAS = ['informe', 'publicacao', 'lista_presenca', 'rotina'];

    /** O modal do registro é o Moderno? (A enquete segue no `ConteudoModalFluxo`.) */
    export function usaModalModerno(resultado: Pick<ResultadoModulo, 'enquete'>): boolean {
        return MODALIDADES_MODERNAS.includes(resultado.enquete.modalidade ?? 'enquete');
    }

    /** Nome da modalidade para o cabeçalho ("formulário", "aviso", "lista de presença"…). */
    export function nomeModalidadeFluxo(resultado: Pick<ResultadoModulo, 'enquete' | 'lista'>): string {
        const modalidade = resultado.enquete.modalidade ?? 'enquete';
        return ({
            informe: 'formulário', publicacao: 'aviso', lista_presenca: 'lista de presença',
            rotina: 'diário de rotina',
        } as Record<string, string>)[modalidade] ?? 'enquete';
    }
</script>

<script lang="ts">
    /**
     * Modais de **Analisar** e de **Arquivar** no padrão do formato de curso Moderno
     * (`gs-md-*` do tema, o mesmo desenho do Novo grupo) para o formulário, o aviso,
     * a lista de presença e os diários de instrução e de rotina: cabeçalho
     * azul-marinho com a área em caixa alta, o Título do registro, as contagens e o
     * Fechar; à esquerda a coluna cinza com o progresso da check-list, quem
     * encaminhou, a situação e o último parecer; à direita as abas e os indicadores;
     * no rodapé as ações da etapa.
     *
     * No formulário as abas são check-list, campos (ou respostas), reenvios e
     * pareceres. Nas demais modalidades o conteúdo de cada aba é o do
     * `ConteudoModalFluxo` recortado por `somente` — uma fonte só para os eventos,
     * presenças, discentes, registros e informações do registro.
     *
     * Só apresenta: quem monta (`AnalisesEnquete` ou `ArquivoEnquete`) passa o resultado, a troca de
     * informações (`informacoes`) e os botões da etapa (`rodape`). A ordem dos
     * blocos é a do modal único (§12): check-list, reenvios, pareceres e as demais
     * informações — aqui cada um numa aba, com a check-list abrindo primeiro.
     */
    import type { Snippet } from 'svelte';
    import { tick } from 'svelte';
    import type { ConfigApp } from '../mount';
    import type { ItemChecklistInforme } from '../types';
    import type { HistoricoModalFluxo, ResultadoModalFluxo } from './ConteudoModalFluxo.svelte';
    import ChecklistInforme from '../ChecklistInforme.svelte';
    import SeloNovo from '../SeloNovo.svelte';
    import IconeModalidade from './IconeModalidade.svelte';
    import ConteudoModalFluxo from './ConteudoModalFluxo.svelte';
    import {
        ClipboardCheckOutline, CloseOutline, FileLinesOutline, MessagesOutline,
        PaperClipOutline, RefreshOutline, UserOutline, ClockOutline, ChartPieOutline,
        CalendarMonthOutline, UsersOutline, BookOpenOutline, ListOutline,
    } from 'flowbite-svelte-icons';
    import { ehNovo } from '../novidades';
    import { rotuloSituacao } from '../fluxo';
    import { SEM_DATA, dataHora } from '../datas';
    import { enunciadoComAvaliados, rotuloResposta } from '../respostas';
    import AvisoConteudoRestrito from '../AvisoConteudoRestrito.svelte';

    let {
        config, resultado, historico = null, sobrelinha, subtitulo = '', idTitulo,
        tituloConteudo = 'Análise do registro',
        aoFechar, aoErro, aoChecklist = null, informacoes, rodape,
    }: {
        config: ConfigApp;
        resultado: ResultadoModalFluxo;
        historico?: HistoricoModalFluxo | null;
        /** Área em caixa alta acima do título (ex.: "Análise de formulário · Modalidade"). */
        sobrelinha: string;
        subtitulo?: string;
        /** Título da coluna das abas ("Análise do formulário", "Arquivamento do aviso"…). */
        tituloConteudo?: string;
        /** Id do `h2`, apontado pelo `aria-labelledby` do `<dialog>`. */
        idTitulo: string;
        aoFechar: () => void;
        aoErro: (mensagem: string) => void;
        aoChecklist?: ((itens: ItemChecklistInforme[]) => void) | null;
        informacoes?: Snippet;
        rodape?: Snippet;
    } = $props();

    type Campo = NonNullable<ResultadoModalFluxo['informecampos']>[number];
    type Aba = string;
    type DefAba = { valor: Aba; rotulo: string; secoes?: string[] };

    let modalidade = $derived(resultado.enquete.modalidade ?? 'enquete');
    let ehFormulario = $derived(modalidade === 'informe');
    let ehLista = $derived(modalidade === 'lista_presenca');
    let temChecklist = $derived(ehFormulario || modalidade === 'publicacao' || (resultado.checklist ?? []).length > 0);
    let eventos = $derived(resultado.lista?.eventos ?? []);
    let alunos = $derived(resultado.lista?.alunos ?? []);
    let presentes = $derived(alunos.filter((aluno) => aluno.presenca === 'P').length);
    let registrosRotina = $derived(resultado.rotina?.registros ?? []);

    let ehEnquete = $derived(resultado.natureza === 'enquete');
    let checklist = $derived(resultado.checklist ?? []);
    let cumpridos = $derived(checklist.filter((item) => item.cumprido).length);
    let percentualChecklist = $derived(checklist.length > 0 ? Math.round((cumpridos / checklist.length) * 100) : null);
    let camposModalidade = $derived((resultado.informecampos ?? []).filter((campo) => !campo.reenvioid));
    let reenvios = $derived((resultado.informecampos ?? []).filter((campo) => !!campo.reenvioid));
    // O rótulo é texto de apoio: não entra na contagem de preenchidos.
    let camposComValor = $derived(camposModalidade.filter((campo) => campo.tipo !== 'rotulo'));
    let preenchidos = $derived(camposComValor.filter((campo) => campoPreenchido(campo)).length);
    let respostas = $derived(resultado.respostas ?? []);
    let novos = $derived((resultado.informecampos ?? []).filter((campo) => ehNovo(campo, resultado.vistoanterior)).length);

    /** Campos agrupados pela coluna da modalidade, como no Novo formulário. */
    let colunas = $derived.by(() => {
        const nomes = [...new Set(camposModalidade.map((campo) => campo.coluna ?? ''))];
        return nomes.map((nome, indice) => {
            const campos = camposModalidade.filter((campo) => (campo.coluna ?? '') === nome);
            return {
                chave: `c:${nome}`,
                titulo: nome || (nomes.length > 1 ? `Coluna ${indice + 1}` : 'Campos do formulário'),
                campos,
                acompanhante: campos.length > 0 && campos.every((campo) => campo.responsavel === 'acompanhante'),
            };
        });
    });

    // Sem o bloco de troca de informações (snippet), as acrescentadas entram como aba
    // de leitura para não sumirem do modal.
    let abas = $derived.by((): DefAba[] => {
        const rotuloChecklist = `Check-list${checklist.length ? ` (${cumpridos}/${checklist.length})` : ''}`;
        const pareceres = { valor: 'pareceres', rotulo: `Pareceres (${resultado.pareceres.length})` };
        // Destinatário do formulário do tipo Enquete lendo as próprias respostas (o
        // Verificar da saída, §11): só a aba das respostas, sem check-list, reenvios
        // nem pareceres.
        if (ehFormulario && resultado.somenterespostas) {
            return [{ valor: 'campos', rotulo: `Suas respostas (${respostas.length})` }];
        }
        if (ehFormulario) {
            return [
                { valor: 'checklist', rotulo: rotuloChecklist },
                { valor: 'campos', rotulo: ehEnquete ? `Respostas (${respostas.length})` : 'Campos do formulário' },
                ...(informacoes || reenvios.length > 0
                    ? [{ valor: 'reenvios', rotulo: `Reenvios (${reenvios.length})` }]
                    : []),
                pareceres,
            ];
        }
        // Demais modalidades: a ordem única do modal (§12) — check-list, informações
        // do registro e o conteúdo da modalidade —, com os pareceres no fim.
        const lista: DefAba[] = [];
        if (temChecklist) lista.push({ valor: 'checklist', rotulo: rotuloChecklist, secoes: ['checklist'] });
        lista.push({ valor: 'dados', rotulo: 'Informações do registro', secoes: ['dados'] });
        if (modalidade === 'rotina') {
            lista.push({ valor: 'registros', rotulo: `Registros (${registrosRotina.length})`, secoes: ['registros'] });
        } else if (ehLista) {
            lista.push(
                { valor: 'eventos', rotulo: `Eventos (${eventos.length})`, secoes: ['eventos'] },
                { valor: 'presencas', rotulo: `Presenças (${alunos.length})`, secoes: ['presencas'] },
            );
        }
        lista.push(pareceres);
        return lista;
    });
    let abaEscolhida = $state<Aba>('');
    // Aba que não existe na modalidade (ou nenhuma escolhida) cai na primeira.
    let aba = $derived(abas.some((item) => item.valor === abaEscolhida) ? abaEscolhida : abas[0].valor);
    let abaDef = $derived(abas.find((item) => item.valor === aba));
    let botoesAba = $state<HTMLButtonElement[]>([]);

    function campoPreenchido(campo: Campo): boolean {
        return campo.tipo === 'arquivo' ? Boolean(campo.arquivo) : String(campo.valor ?? '').trim() !== '';
    }

    function valorCampo(campo: Campo): string {
        if (!campo.valor) return SEM_DATA;
        if (campo.tipo === 'data') {
            return `${campo.valor.slice(8, 10)}/${campo.valor.slice(5, 7)}/${campo.valor.slice(0, 4)}`;
        }
        return `${campo.valor}${campo.sigla ? ` — ${campo.sigla}` : ''}`;
    }

    /** Abas com setas, Home e End (padrão de tablist, §17). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = abas.length;
        let proximo = -1;
        if (evento.key === 'ArrowRight') proximo = (indice + 1) % total;
        else if (evento.key === 'ArrowLeft') proximo = (indice - 1 + total) % total;
        else if (evento.key === 'Home') proximo = 0;
        else if (evento.key === 'End') proximo = total - 1;
        if (proximo < 0) return;
        evento.preventDefault();
        abaEscolhida = abas[proximo].valor;
        await tick();
        botoesAba[proximo]?.focus();
    }
</script>

<div class="gs-md gs-analise-md">
    <header class="gs-md-cabecalho">
        <span class="gs-md-cabecalho-icone" aria-hidden="true">
            <IconeModalidade {modalidade} />
        </span>
        <div class="gs-md-cabecalho-texto">
            <span class="gs-md-sobrelinha">{sobrelinha}</span>
            <h2 id={idTitulo} class="gs-analise-md-titulo">{resultado.enquete.name}</h2>
            {#if subtitulo}<p class="gs-md-subtitulo">{subtitulo}</p>{/if}
        </div>
        <span class="gs-md-contagens">
            {#if checklist.length > 0}
                <span class="gs-md-contagem">{cumpridos}/{checklist.length} check-list</span>
            {/if}
            {#if resultado.somenterespostas}
                <span class="gs-md-contagem">{respostas.length} resposta(s)</span>
            {:else}
                <span class="gs-md-contagem">{resultado.pareceres.length} parecer(es)</span>
            {/if}
            {#if novos > 0}
                <span class="gs-md-contagem gs-md-contagem-aviso">{novos} nova(s)</span>
            {/if}
        </span>
        <button type="button" class="gs-md-voltar" onclick={aoFechar}><CloseOutline /> Fechar</button>
    </header>

    <div class="gs-md-corpo gs-analise-md-corpo">
        <aside class="gs-md-lateral" aria-labelledby="gs-analise-md-dados">
            <h3 class="gs-md-secao" id="gs-analise-md-dados">{ehFormulario ? 'Dados do formulário' : 'Dados do registro'}</h3>
            {#if percentualChecklist !== null}
                <div class="gs-md-preenchimento">
                    <span>Check-list cumprida</span>
                    <span class="gs-md-preenchimento-linha">
                        <span class="gs-md-progresso" role="progressbar" aria-label="Check-list cumprida"
                            aria-valuemin={0} aria-valuemax={100} aria-valuenow={percentualChecklist}>
                            <span class="gs-md-progresso-barra" style:width={`${percentualChecklist}%`}></span>
                        </span>
                        <span class="gs-md-progresso-texto">{percentualChecklist}%</span>
                    </span>
                </div>
            {/if}
            <ul class="gs-md-vinculos">
                {#if !resultado.somenterespostas}
                <li class="gs-md-vinculo">
                    <span class="gs-md-vinculo-icone" aria-hidden="true"><UserOutline /></span>
                    <span class="gs-md-vinculo-nome">
                        <span class="gs-analise-md-rotulo">Encaminhado por</span>
                        {resultado.enquete.criadopor || SEM_DATA}
                        <span class="gs-analise-md-nota">
                            {resultado.enquete.timecreated ? dataHora(resultado.enquete.timecreated) : SEM_DATA}
                        </span>
                    </span>
                </li>
                {/if}
                {#if historico}
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-icone" aria-hidden="true"><ClockOutline /></span>
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-analise-md-rotulo">Situação</span>
                            {rotuloSituacao(historico.enquete.situacao)}
                        </span>
                    </li>
                {/if}
                {#if resultado.arquivo}
                    <li class="gs-md-vinculo">
                        <span class="gs-md-vinculo-icone" aria-hidden="true"><PaperClipOutline /></span>
                        <span class="gs-md-vinculo-nome">
                            <span class="gs-analise-md-rotulo">Anexo</span>
                            <a href={resultado.arquivo.url}>{resultado.arquivo.nome}</a>
                        </span>
                    </li>
                {/if}
            </ul>

            {#if resultado.somenterespostas}
                <p class="gs-md-vazio">Só as suas respostas aparecem aqui: a análise do formulário é de quem tem a etapa.</p>
            {:else}
            <h3 class="gs-md-secao" id="gs-analise-md-pareceres-lateral">Último parecer</h3>
            {#if resultado.pareceres.length === 0}
                <p class="gs-md-vazio">Nenhum parecer registrado.</p>
            {:else}
                {@const ultimo = resultado.pareceres[resultado.pareceres.length - 1]}
                <div class="gs-md-usado">
                    <span class="gs-analise-md-rotulo">{ultimo.usuario} · {dataHora(ultimo.timemodified)}</span>
                    <p class="gs-analise-md-parecer">{ultimo.parecer}</p>
                </div>
            {/if}
            {/if}
        </aside>

        <section class="gs-md-conteudo" aria-labelledby="gs-analise-md-conteudo">
            <h3 class="gs-md-secao" id="gs-analise-md-conteudo">{tituloConteudo}</h3>
            {#if resultado.conteudorestrito}
                <AvisoConteudoRestrito />
            {/if}
            <div class="gs-md-abas" role="tablist" aria-labelledby="gs-analise-md-conteudo">
                {#each abas as item, indice (item.valor)}
                    <button type="button" role="tab" id={`gs-analise-md-aba-${item.valor}`}
                        aria-controls={`gs-analise-md-painel-${item.valor}`} aria-selected={aba === item.valor}
                        tabindex={aba === item.valor ? 0 : -1} class="gs-md-aba"
                        bind:this={botoesAba[indice]}
                        onclick={() => (abaEscolhida = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
                        {#if item.valor === 'checklist'}<ClipboardCheckOutline />
                        {:else if item.valor === 'campos' || item.valor === 'dados'}<FileLinesOutline />
                        {:else if item.valor === 'reenvios'}<RefreshOutline />
                        {:else if item.valor === 'eventos'}<CalendarMonthOutline />
                        {:else if item.valor === 'presencas'}<UsersOutline />
                        {:else if item.valor === 'registros'}<ListOutline />
                        {:else}<MessagesOutline />{/if}
                        {item.rotulo}
                    </button>
                {/each}
            </div>

            <div class="gs-md-painel" role="tabpanel" id={`gs-analise-md-painel-${aba}`}
                aria-labelledby={`gs-analise-md-aba-${aba}`}>
                {#if !ehFormulario && abaDef?.secoes}
                    <!-- Conteúdo da modalidade: as mesmas seções do modal único, recortadas
                         pela aba (o número da seção não aparece dentro da aba). -->
                    <div class="gs-analise-md-secoes">
                        <ConteudoModalFluxo {config} {resultado} {historico} somente={abaDef.secoes}
                            aoErro={(mensagem) => aoErro(mensagem)}
                            aoChecklist={(itens) => aoChecklist?.(itens)} />
                    </div>
                {:else if aba === 'checklist'}
                    {#if checklist.length === 0}
                        <p class="gs-md-vazio">Este formulário foi encaminhado sem check-list.</p>
                    {:else}
                        <ChecklistInforme {config} enqueteid={resultado.enquete.id}
                            itens={checklist} podeMarcar={resultado.podechecklist ?? false}
                            vistoAnterior={resultado.vistoanterior} tabela mostrarPapel={false}
                            aoErro={(mensagem) => aoErro(mensagem)}
                            aoAtualizar={(itens) => aoChecklist?.(itens)} />
                    {/if}
                {:else if aba === 'campos'}
                    {#if ehEnquete}
                        {#if respostas.length === 0}
                            <p class="gs-md-vazio">Nenhum destinatário respondeu ainda.</p>
                        {:else}
                            {#each respostas as resposta (resposta.id)}
                                <details class="gs-resposta">
                                    <summary>
                                        <span class="gs-relatorio-meta">{rotuloResposta(resposta)} · {dataHora(resposta.timecreated)}</span>
                                    </summary>
                                    <dl class="gs-relatorio-respostas">
                                        {#each resposta.itens as item (item.ordem)}
                                            <dt>{enunciadoComAvaliados(item)}</dt>
                                            <dd>{item.resposta || SEM_DATA}</dd>
                                        {/each}
                                    </dl>
                                </details>
                            {/each}
                        {/if}
                    {:else if colunas.length === 0}
                        <p class="gs-md-vazio">Este formulário não tem campos.</p>
                    {:else}
                        <div class="gs-analise-md-colunas">
                            {#each colunas as coluna, indice (coluna.chave)}
                                <section class="gs-analise-md-coluna" aria-labelledby={`gs-analise-md-coluna-${indice}`}>
                                    <h4 class="gs-md-secao" id={`gs-analise-md-coluna-${indice}`}>
                                        {coluna.titulo}{#if coluna.acompanhante} · do acompanhante{/if}
                                    </h4>
                                    <ul class="gs-md-usados">
                                        {#each coluna.campos as campo (campo.ordem)}
                                            {#if campo.tipo === 'rotulo'}
                                                <!-- Rótulo: texto de apoio, sem valor. -->
                                                <li class="gs-md-usado gs-analise-md-campo">
                                                    <span class="sys-muted gs-campo-valor">{campo.nome}</span>
                                                </li>
                                            {:else}
                                            <li class="gs-md-usado gs-analise-md-campo">
                                                <span class="gs-analise-md-rotulo">
                                                    {campo.nome}{#if campo.preenchidopor} · preenchido por {campo.preenchidopor}{/if}
                                                    {#if ehNovo(campo, resultado.vistoanterior)} <SeloNovo />{/if}
                                                </span>
                                                {#if campo.tipo === 'arquivo'}
                                                    {#if campo.arquivo}
                                                        <a class="sys-botao sys-botao-contorno sys-botao-sm" href={campo.arquivo.url}>Abrir {campo.arquivo.nome}</a>
                                                    {:else}
                                                        <span class="sys-muted">Nenhum arquivo enviado.</span>
                                                    {/if}
                                                {:else}
                                                    <span class="gs-campo-valor">{valorCampo(campo)}</span>
                                                {/if}
                                            </li>
                                            {/if}
                                        {/each}
                                    </ul>
                                </section>
                            {/each}
                        </div>
                    {/if}
                {:else if aba === 'reenvios'}
                    {#if informacoes}
                        {@render informacoes()}
                    {:else}
                        <ul class="gs-md-usados">
                            {#each reenvios as campo (campo.ordem)}
                                <li class="gs-md-usado gs-analise-md-campo">
                                    <span class="gs-analise-md-rotulo">
                                        {campo.nome}{#if campo.preenchidopor} · {campo.preenchidopor}{/if}
                                        {#if ehNovo(campo, resultado.vistoanterior)} <SeloNovo />{/if}
                                    </span>
                                    <span class="gs-campo-valor">{valorCampo(campo)}</span>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                {:else}
                    {#if resultado.pareceres.length === 0}
                        <p class="gs-md-vazio">Nenhum parecer registrado.</p>
                    {:else}
                        <ul class="gs-md-usados">
                            {#each resultado.pareceres as parecer, indice (indice)}
                                <li class="gs-md-usado gs-analise-md-campo">
                                    <span class="gs-analise-md-rotulo">{parecer.usuario} · {dataHora(parecer.timemodified)}</span>
                                    <p class="gs-analise-md-parecer">{parecer.parecer}</p>
                                </li>
                            {/each}
                        </ul>
                    {/if}
                {/if}
            </div>

            <dl class="gs-md-indicadores">
                {#if ehFormulario && resultado.somenterespostas}
                    <div class="gs-md-indicador">
                        <dt><FileLinesOutline /> Suas respostas</dt>
                        <dd>{respostas.length}</dd>
                    </div>
                {:else if ehFormulario}
                    <div class="gs-md-indicador">
                        <dt><FileLinesOutline /> {ehEnquete ? 'Respostas' : 'Campos preenchidos'}</dt>
                        <dd>{ehEnquete ? respostas.length : `${preenchidos}/${camposComValor.length}`}</dd>
                    </div>
                    <div class="gs-md-indicador">
                        <dt><RefreshOutline /> Reenvios</dt>
                        <dd>{reenvios.length}</dd>
                    </div>
                {:else if modalidade === 'rotina'}
                    <div class="gs-md-indicador">
                        <dt><ListOutline /> Registros</dt>
                        <dd>{registrosRotina.length}</dd>
                    </div>
                    <div class="gs-md-indicador">
                        <dt><CalendarMonthOutline /> Dias</dt>
                        <dd>{(resultado.rotina?.dias ?? []).length}</dd>
                    </div>
                {:else if ehLista}
                    <div class="gs-md-indicador">
                        <dt><CalendarMonthOutline /> Eventos</dt>
                        <dd>{eventos.length}</dd>
                    </div>
                    <div class="gs-md-indicador">
                        <dt><UsersOutline /> Discentes</dt>
                        <dd>{alunos.length}</dd>
                    </div>
                    {#if ehLista}
                        <div class="gs-md-indicador">
                            <dt><UserOutline /> Presentes / ausentes</dt>
                            <dd>{presentes}/{alunos.length - presentes}</dd>
                        </div>
                    {/if}
                {/if}
                {#if !resultado.somenterespostas}
                    <div class="gs-md-indicador">
                        <dt><MessagesOutline /> Pareceres</dt>
                        <dd>{resultado.pareceres.length}</dd>
                    </div>
                {/if}
                {#if percentualChecklist !== null}
                    <div class="gs-md-indicador gs-md-indicador-largo">
                        <dt><ChartPieOutline /> Check-list cumprida</dt>
                        <dd>
                            <span class="gs-md-progresso" aria-hidden="true">
                                <span class="gs-md-progresso-barra" style:width={`${percentualChecklist}%`}></span>
                            </span>
                            <span class="gs-md-progresso-texto">{cumpridos}/{checklist.length}</span>
                        </dd>
                    </div>
                {/if}
            </dl>
        </section>
    </div>

    {#if rodape}
        <footer class="gs-md-rodape">{@render rodape()}</footer>
    {/if}
</div>

<style>
    /* O painel ocupa o diálogo inteiro: cabeçalho e rodapé fixos, só o corpo rola. */
    .gs-analise-md {
        flex: 1 1 auto;
        min-height: 0;
        border: 0;
        box-shadow: none;
    }
    .gs-analise-md-corpo {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }
    .gs-analise-md-titulo {
        margin: 0.15rem 0 0;
        font-size: 1.125rem;
        font-weight: 700;
        line-height: 1.25;
        color: #fff;
        overflow-wrap: anywhere;
    }
    .gs-analise-md-rotulo {
        display: block;
        font-size: 0.7rem;
        font-weight: 600;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-analise-md-nota {
        display: block;
        font-size: 0.8rem;
        font-weight: 400;
        color: var(--sys-muted);
    }
    .gs-analise-md-parecer {
        margin: 0.2rem 0 0;
        white-space: pre-line;
        overflow-wrap: anywhere;
    }
    /* Dentro da aba o número da seção do modal único não faz sentido. */
    .gs-analise-md-secoes {
        display: grid;
        gap: 0.75rem;
    }
    .gs-analise-md-secoes :global(.gs-fm-numero) {
        display: none;
    }
    .gs-analise-md-colunas {
        display: grid;
        gap: 0.75rem;
    }
    .gs-analise-md-coluna > .gs-md-secao {
        padding: 0 0 0.35rem;
    }
    .gs-analise-md-campo {
        display: grid;
        gap: 0.2rem;
        justify-items: start;
    }
</style>
