<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { Usuario } from './types';
    import MultiSelect from './MultiSelect.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    // A etapa fica no App (bindable) para a sidebar Cadastrados saber qual lista mostrar.
    type Entidade = 'tipo' | 'modelo' | 'enquete';
    let { config, aoSalvo, entidade = $bindable('tipo') }: { config: ConfigApp; aoSalvo: (mensagem: string) => void; entidade?: Entidade } = $props();
    const etapas: { valor: Entidade; rotulo: string }[] = [
        { valor: 'tipo', rotulo: 'Tipo' },
        { valor: 'modelo', rotulo: 'Modelo' },
        { valor: 'enquete', rotulo: 'Enquete' },
    ];
    let indiceEtapa = $derived(etapas.findIndex((e) => e.valor === entidade));

    /** Próximo e Voltar só trocam a etapa: não validam nem salvam (AGENTS.md §13). */
    function proximo(): void {
        if (indiceEtapa < etapas.length - 1) entidade = etapas[indiceEtapa + 1].valor;
    }

    function voltar(): void {
        if (indiceEtapa > 0) entidade = etapas[indiceEtapa - 1].valor;
    }

    // Modelo: nome, código TMEQ e perguntas. Perguntas têm tipo e enunciado; alternativas só nos tipos que pedem.
    type TipoPergunta = 'curta' | 'longa' | 'alternativas5' | 'numerica' | 'escala10' | 'likert5';
    const rotulosPergunta: Record<TipoPergunta, string> = {
        curta: 'Resposta curta',
        longa: 'Resposta longa',
        alternativas5: '5 alternativas',
        numerica: 'Entrada numérica',
        escala10: 'Pontuação de 1 a 10',
        likert5: 'Likert 5',
    };
    let nomeModelo = $state('');
    let codigoModelo = $state('');
    let descricaoModelo = $state('');
    let perguntas = $state<{ tipo: TipoPergunta; enunciado: string; alternativas: string[] }[]>([]);
    let tipoNova = $state<TipoPergunta>('curta');

    // Enquete: tipo e modelo (dropdowns, 1 seleção), título, grupos (multiseleção) e datas.
    let tiposLista = $state<{ id: number; name: string }[]>([]);
    let modelosLista = $state<{ id: number; name: string }[]>([]);
    let gruposLista = $state<{ id: number; nome: string }[]>([]);
    let tipoEnqueteId = $state(0);
    let modeloId = $state(0);
    let tituloEnquete = $state('');
    let gruposSelecionados = $state<number[]>([]);
    let dataInicio = $state('');
    let dataFim = $state('');
    let anonima = $state(false);
    let assinaturaAberta = $state(false);

    // Tipo de enquete
    let nomeTipo = $state('');
    let codigoTipo = $state('');
    let descricaoTipo = $state('');
    // Cargos e vínculos vêm da estrutura organizacional: o filtro usa só o que foi cadastrado lá.
    let cargos = $state<{ id: number; name: string }[]>([]);
    let vinculos = $state<{ userid: number; usuario: string; cargoids: number[] }[]>([]);
    let cargoFiltro = $state(0);
    let usuarios = $state<Usuario[]>([]);
    let analistaids = $state<number[]>([]);
    let arquivistaids = $state<number[]>([]);

    let erro = $state('');
    let salvando = $state(false);

    onMount(async () => {
        const e = await operationApi<{ cargos: { id: number; name: string }[]; vinculos: { userid: number; usuario: string; cargoids: number[] }[] }>(
            config.apiUrl, config.sesskey, 'estrutura_listar',
        );
        if (e.ok) {
            cargos = e.cargos;
            vinculos = e.vinculos;
        }
        await atualizarCodigo();
        await atualizarCodigoModelo();
        await carregarDropdownsEnquete();
    });

    /** Tipos, modelos e grupos para os dropdowns da enquete. */
    async function carregarDropdownsEnquete(): Promise<void> {
        const [en, gr] = await Promise.all([
            operationApi<{ tipos: { id: number; name: string }[]; modelos: { id: number; name: string }[] }>(
                config.apiUrl, config.sesskey, 'enquete_listar',
            ),
            operationApi<{ registros: { id: number; name: string }[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'grupo' }),
        ]);
        if (en.ok) {
            tiposLista = en.tipos;
            modelosLista = en.modelos;
        }
        if (gr.ok) gruposLista = gr.registros.map((g) => ({ id: g.id, nome: g.name }));
    }

    /** Usuários com vínculo no cargo escolhido. Sem cargo escolhido, a tabela fica vazia. */
    let usuariosFiltrados = $derived(
        cargoFiltro > 0
            ? vinculos
                  .filter((v) => v.cargoids.includes(cargoFiltro))
                  .map((v) => ({ id: v.userid, nome: v.usuario }))
            : [],
    );

    /** Código automático TENQ, editável pelo usuário. */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'enquete_proximo_codigo', { entidade: 'tipo' });
        if (r.ok) codigoTipo = r.codigo;
    }

    /** Adiciona uma pergunta do tipo escolhido. Alternativas fixas vêm do backend; as de 5 alternativas começam vazias. */
    function adicionarPergunta(): void {
        const alternativas = tipoNova === 'alternativas5' ? ['', '', '', '', ''] : [];
        perguntas = [...perguntas, { tipo: tipoNova, enunciado: '', alternativas }];
    }

    function removerPergunta(indice: number): void {
        perguntas = perguntas.filter((_, i) => i !== indice);
    }

    async function salvarModelo(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        erro = '';
        salvando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'modelo',
            name: nomeModelo,
            code: codigoModelo,
            description: descricaoModelo,
            perguntas,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modelo de enquete salvo.');
        nomeModelo = '';
        descricaoModelo = '';
        perguntas = [];
        await atualizarCodigoModelo();
    }

    /** Pede confirmação antes de encaminhar a enquete (assinatura, §9 do pedido). */
    function pedirAssinatura(evento: SubmitEvent): void {
        evento.preventDefault();
        assinaturaAberta = true;
    }

    /** Grava a enquete depois da confirmação. Na criação, o código é gerado pelo backend (ENQU). */
    async function confirmarEnquete(): Promise<void> {
        assinaturaAberta = false;
        erro = '';
        salvando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'enquete',
            name: tituloEnquete,
            tipoid: tipoEnqueteId,
            modeloid: modeloId,
            groupids: gruposSelecionados,
            datainicio: dataInicio,
            datafim: dataFim,
            anonima,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Enquete encaminhada.');
        tituloEnquete = '';
        gruposSelecionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
    }

    /** Código automático TMEQ, editável pelo usuário. */
    async function atualizarCodigoModelo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'enquete_proximo_codigo', { entidade: 'modelo' });
        if (r.ok) codigoModelo = r.codigo;
    }

    /** Alterna um id numa lista de checkbox. */
    function alternar(lista: number[], id: number): number[] {
        return lista.includes(id) ? lista.filter((x) => x !== id) : [...lista, id];
    }

    async function salvarTipo(evento: SubmitEvent): Promise<void> {
        evento.preventDefault();
        erro = '';
        salvando = true;
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'tipo',
            name: nomeTipo,
            code: codigoTipo,
            description: descricaoTipo,
            cargoid: cargoFiltro,
            analistaids,
            arquivistaids,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Tipo de enquete salvo.');
        nomeTipo = '';
        descricaoTipo = '';
        analistaids = [];
        arquivistaids = [];
        await atualizarCodigo();
    }

</script>

<div class="gs-form">
    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <ul class="sys-steps gs-steps gs-tipos" aria-label="Etapas da enquete">
        {#each etapas as e (e.valor)}
            <li class="sys-step" class:sys-step-primary={etapas.indexOf(e) <= etapas.findIndex((x) => x.valor === entidade)}>
                <button type="button" class="gs-step-btn" aria-current={entidade === e.valor ? 'step' : undefined}
                    onclick={() => (entidade = e.valor)}>
                    {e.rotulo}
                </button>
            </li>
        {/each}
    </ul>

    {#if entidade === 'enquete'}
        <form class="gs-campos" onsubmit={pedirAssinatura}>
            <label class="sys-label" for="enq-tipo-sel">Tipo</label>
            <select id="enq-tipo-sel" class="sys-select" required value={tipoEnqueteId}
                onchange={(e) => (tipoEnqueteId = Number((e.currentTarget as HTMLSelectElement).value))}>
                <option value={0} disabled>Escolha um tipo</option>
                {#each tiposLista as t (t.id)}
                    <option value={t.id}>{t.name}</option>
                {/each}
            </select>

            <label class="sys-label" for="enq-modelo-sel">Modelo</label>
            <select id="enq-modelo-sel" class="sys-select" required value={modeloId}
                onchange={(e) => (modeloId = Number((e.currentTarget as HTMLSelectElement).value))}>
                <option value={0} disabled>Escolha um modelo</option>
                {#each modelosLista as m (m.id)}
                    <option value={m.id}>{m.name}</option>
                {/each}
            </select>

            <label class="sys-label" for="enq-titulo">Título</label>
            <input id="enq-titulo" class="sys-input" type="text" required bind:value={tituloEnquete} />

            <MultiSelect rotulo="Grupos" opcoes={gruposLista} bind:selecionados={gruposSelecionados} textoVazio="Nenhum grupo cadastrado." />

            <label class="sys-label" for="enq-inicio">Data de abertura</label>
            <input id="enq-inicio" class="sys-input" type="date" required bind:value={dataInicio} />

            <label class="sys-label" for="enq-fim">Data de encerramento</label>
            <input id="enq-fim" class="sys-input" type="date" required bind:value={dataFim} />

            <label class="sys-label"><input type="checkbox" bind:checked={anonima} /> Anônima</label>

            <div class="gs-rodape gs-navegacao">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Encaminhar</button>
                <div class="gs-rodape-direita">
                    {#if indiceEtapa > 0}
                        <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                    {/if}
                </div>
            </div>
        </form>
    {/if}

    {#if entidade === 'modelo'}
        <form class="gs-campos" onsubmit={salvarModelo}>
            <label class="sys-label" for="enq-modelo-nome">Nome</label>
            <input id="enq-modelo-nome" class="sys-input" type="text" required bind:value={nomeModelo} />

            <label class="sys-label" for="enq-modelo-codigo">Código</label>
            <input id="enq-modelo-codigo" class="sys-input" type="text" required bind:value={codigoModelo} placeholder="TMEQ0001" />

            <label class="sys-label" for="enq-modelo-descricao">Descrição</label>
            <textarea id="enq-modelo-descricao" class="sys-textarea" rows="3" bind:value={descricaoModelo}></textarea>

            <div class="gs-perguntas">
                {#each perguntas as p, i (i)}
                    <fieldset class="gs-pergunta">
                        <legend>Pergunta {i + 1}: {rotulosPergunta[p.tipo]}</legend>
                        <label class="sys-label" for={`enq-p-${i}`}>Enunciado</label>
                        <input id={`enq-p-${i}`} class="sys-input" type="text" required bind:value={p.enunciado} />
                        {#if p.tipo === 'alternativas5'}
                            {#each p.alternativas as _, j}
                                <label class="sys-label" for={`enq-p-${i}-${j}`}>Alternativa {j + 1}</label>
                                <input id={`enq-p-${i}-${j}`} class="sys-input" type="text" required bind:value={p.alternativas[j]} />
                            {/each}
                        {:else if p.tipo === 'escala10'}
                            <p class="sys-muted">Alternativas: 1, 2, 3, 4, 5, 6, 7, 8, 9, 10 (escolha única).</p>
                        {:else if p.tipo === 'likert5'}
                            <p class="sys-muted">Alternativas: Discordo totalmente · Discordo parcialmente · Nem concordo nem discordo · Concordo parcialmente · Concordo totalmente (escolha única).</p>
                        {/if}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-error sys-btn-sm" onclick={() => removerPergunta(i)}>Remover pergunta</button>
                    </fieldset>
                {/each}

                <div class="gs-rodape">
                    <select class="sys-select" aria-label="Tipo da nova pergunta" bind:value={tipoNova}>
                        {#each Object.entries(rotulosPergunta) as [valor, rotulo] (valor)}
                            <option value={valor}>{rotulo}</option>
                        {/each}
                    </select>
                    <button type="button" class="sys-btn sys-btn-outline" onclick={adicionarPergunta}>Adicionar pergunta</button>
                </div>
            </div>

            <div class="gs-rodape gs-navegacao">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || perguntas.length === 0} aria-busy={salvando}>Salvar</button>
                <div class="gs-rodape-direita">
                    {#if indiceEtapa > 0}
                        <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                    {/if}
                    {#if indiceEtapa < etapas.length - 1}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                    {/if}
                </div>
            </div>
        </form>
    {/if}

    {#if entidade === 'tipo'}
        <form class="gs-campos" onsubmit={salvarTipo}>
            <label class="sys-label" for="enq-tipo-nome">Nome</label>
            <input id="enq-tipo-nome" class="sys-input" type="text" required bind:value={nomeTipo} />

            <label class="sys-label" for="enq-tipo-codigo">Código</label>
            <input id="enq-tipo-codigo" class="sys-input" type="text" required bind:value={codigoTipo} placeholder="TENQ0001" />

            <label class="sys-label" for="enq-tipo-descricao">Descrição</label>
            <textarea id="enq-tipo-descricao" class="sys-textarea" rows="3" bind:value={descricaoTipo}></textarea>

            <label class="sys-label" for="enq-tipo-cargo">Cargo</label>
            <select id="enq-tipo-cargo" class="sys-select" value={cargoFiltro}
                onchange={(e) => (cargoFiltro = Number((e.currentTarget as HTMLSelectElement).value))}>
                <option value={0} disabled>Escolha um cargo</option>
                {#each cargos as c (c.id)}
                    <option value={c.id}>{c.name}</option>
                {/each}
            </select>

            <div class="overflow-x-auto">
                <table class="sys-table" aria-label="Responsáveis pelo tipo de enquete">
                    <thead>
                        <tr>
                            <th scope="col">Usuário</th>
                            <th scope="col">Cargo</th>
                            <th scope="col">Análise</th>
                            <th scope="col">Arquivamento</th>
                        </tr>
                    </thead>
                    <tbody>
                        {#each usuariosFiltrados as u (u.id)}
                            <tr>
                                <td>{u.nome}</td>
                                <td>{cargos.find((c) => c.id === cargoFiltro)?.name ?? '—'}</td>
                                <td>
                                    <input type="checkbox" aria-label={`Análise: ${u.nome}`}
                                        checked={analistaids.includes(u.id)}
                                        onchange={() => (analistaids = alternar(analistaids, u.id))} />
                                </td>
                                <td>
                                    <input type="checkbox" aria-label={`Arquivamento: ${u.nome}`}
                                        checked={arquivistaids.includes(u.id)}
                                        onchange={() => (arquivistaids = alternar(arquivistaids, u.id))} />
                                </td>
                            </tr>
                        {/each}
                    </tbody>
                </table>
            </div>

            <div class="gs-rodape gs-navegacao">
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>Salvar</button>
                <div class="gs-rodape-direita">
                    {#if indiceEtapa > 0}
                        <button type="button" class="sys-btn sys-btn-outline" onclick={voltar}>Voltar</button>
                    {/if}
                    {#if indiceEtapa < etapas.length - 1}
                        <button type="button" class="sys-btn sys-btn-outline sys-btn-primary" onclick={proximo}>Próximo</button>
                    {/if}
                </div>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={assinaturaAberta}
    titulo="Encaminhar enquete"
    mensagem="Confirmar o encaminhamento desta enquete aos grupos escolhidos?"
    textoConfirmar="Encaminhar"
    aoConfirmar={confirmarEnquete}
    aoCancelar={() => (assinaturaAberta = false)}
/>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        justify-content: flex-end;
    }
    .gs-navegacao {
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.6rem;
    }
    .gs-rodape-direita {
        display: flex;
        gap: 0.6rem;
    }
</style>
