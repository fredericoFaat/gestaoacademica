<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModeloPublicacao, Opcao, SlotPublicacao, TipoPublicacao } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let { config, aoSalvo }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let modelos = $state<ModeloPublicacao[]>([]);
    let tipos = $state<TipoPublicacao[]>([]);
    let usuarios = $state<Opcao[]>([]);
    let cargos = $state<Opcao[]>([]);
    let unidades = $state<Opcao[]>([]);
    let modeloid = $state(0);
    // Texto e data guardam um valor por token. As listas (usuários, cargos e
    // unidades) formam linhas: cada linha tem um id de cada slot de lista e a
    // frase é renderizada uma vez por linha, do mesmo jeito no servidor.
    // As chaves são criadas antes do primeiro render (ver prepararPreenchimento).
    let textos = $state<Record<string, string>>({});
    let linhas = $state<Record<string, number>[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let modelo = $derived(modelos.find((item) => item.id === modeloid) ?? null);
    let slots = $derived(modelo?.slots ?? []);
    let slotsLista = $derived(slots.filter((slot) => ehLista(slot)));
    let tipoDoModelo = $derived(
        modelo ? (tipos.find((tipo) => tipo.id === modelo?.tipoid) ?? null) : null,
    );

    /** Slot cujo preenchimento é uma lista pareada por linha. */
    function ehLista(slot: SlotPublicacao): boolean {
        return slot.tipo === 'usuarios' || slot.tipo === 'cargos' || slot.tipo === 'unidades';
    }

    /** Opções do select conforme o tipo do slot. */
    function opcoesDoSlot(slot: SlotPublicacao): Opcao[] {
        if (slot.tipo === 'usuarios') return usuarios;
        if (slot.tipo === 'cargos') return cargos;
        return unidades;
    }

    /** Indica se o token é um slot de data (o valor vai como `aaaa-mm-dd`). */
    function ehData(token: string): boolean {
        return slots.some((slot) => slot.token === token && slot.tipo === 'data');
    }

    /** Uma linha vazia: um id por slot de lista, ainda sem escolha (0). */
    function linhaVazia(alvo: SlotPublicacao[]): Record<string, number> {
        const linha: Record<string, number> = {};
        for (const slot of alvo) {
            linha[slot.token] = 0;
        }
        return linha;
    }

    /**
     * Zera o preenchimento do modelo escolhido, mantendo uma chave para cada
     * token: o texto/data e as linhas nunca chegam `undefined` ao template.
     */
    function prepararPreenchimento(alvo: ModeloPublicacao | null = null): void {
        const escolhido = alvo ?? modelos.find((item) => item.id === modeloid) ?? null;
        const itens = escolhido?.slots ?? [];
        const proximosTextos: Record<string, string> = {};
        for (const slot of itens) {
            proximosTextos[slot.token] = '';
        }
        const listas = itens.filter((slot) => ehLista(slot));
        textos = proximosTextos;
        linhas = listas.length > 0 ? [linhaVazia(listas)] : [];
        erro = '';
    }

    /** Troca de modelo zero o preenchimento antes da primeira renderização dele. */
    function selecionarModelo(evento: Event): void {
        modeloid = Number((evento.currentTarget as HTMLSelectElement).value);
        prepararPreenchimento(modelos.find((item) => item.id === modeloid) ?? null);
    }

    /** Carrega modelos, tipos (prévia do fluxo), usuários, cargos e unidades. */
    onMount(async () => {
        const [p, u, e, n] = await Promise.all([
            operationApi<{ modelos: ModeloPublicacao[]; tipos: TipoPublicacao[] }>(
                config.apiUrl, config.sesskey, 'publicacao_listar'),
            operationApi<{ usuarios: { id: number; nome: string; email: string }[] }>(
                config.apiUrl, config.sesskey, 'usuarios'),
            operationApi<{ cargos: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar'),
            operationApi<{ unidades: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'unidade_listar'),
        ]);
        carregando = false;
        if (!p.ok) {
            erro = p.error;
            return;
        }
        modelos = p.modelos;
        tipos = p.tipos;
        prepararPreenchimento();
        if (u.ok) {
            usuarios = u.usuarios.map((usuario) => ({ id: usuario.id, nome: `${usuario.nome} · ${usuario.email}` }));
        }
        if (e.ok) {
            cargos = e.cargos.map((cargo) => ({ id: cargo.id, nome: cargo.name }));
        }
        if (n.ok) {
            unidades = n.unidades.map((unidade) => ({ id: unidade.id, nome: unidade.name }));
        }
    });

    /** Nome exibido de um usuário, cargo ou unidade escolhido na linha. */
    function nomeDaOpcao(slot: SlotPublicacao, id: number): string {
        const opcao = opcoesDoSlot(slot).find((item) => item.id === id);
        return opcao ? opcao.nome.split(' · ')[0] : '';
    }

    /** Converte a data do input (aaaa-mm-dd) para dd/mm/aaaa. */
    function dataCurtaDoInput(valor: string): string {
        const partes = valor.split('-');
        return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : valor;
    }

    /** Acrescenta uma linha em branco (uma por frase a publicar). */
    function adicionarLinha(): void {
        linhas = [...linhas, linhaVazia(slotsLista)];
    }

    /** Remove a linha; sem linhas a validação pede ao menos uma. */
    function removerLinha(indice: number): void {
        linhas = linhas.filter((_, posicao) => posicao !== indice);
    }

    /**
     * Prévia do texto, com a mesma regra do servidor: uma frase por linha, com
     * os valores daquela linha, e texto/data repetidos em todas as frases.
     */
    let previa = $derived.by((): { texto: string; erro: string } => {
        if (!modelo || slots.length === 0) {
            return { texto: '', erro: '' };
        }
        if (slotsLista.length > 0 && linhas.length === 0) {
            return { texto: '', erro: 'Adicione ao menos uma linha para ver a prévia.' };
        }
        if (slotsLista.some((slot) => linhas.some((linha) => !linha[slot.token]))) {
            return { texto: '', erro: 'Escolha as opções de todas as linhas para ver a prévia.' };
        }
        const nomes: Record<string, string[]> = {};
        for (const slot of slotsLista) {
            nomes[slot.token] = linhas.map((linha) => nomeDaOpcao(slot, linha[slot.token] ?? 0));
        }
        for (const slot of slots.filter((item) => !ehLista(item))) {
            if (!(textos[slot.token] ?? '').trim()) {
                return { texto: '', erro: `Preencha “${slot.token}” para ver a prévia.` };
            }
        }
        const total = linhas.length > 0 ? linhas.length : 1;
        const frases: string[] = [];
        for (let indice = 0; indice < total; indice++) {
            frases.push(modelo.template.replace(/\{\{\s*([A-Za-z0-9_-]+)\s*\}\}/g, (_achado, token: string) => {
                if (nomes[token]) {
                    return nomes[token][indice] ?? '';
                }
                const bruto = (textos[token] ?? '').trim();
                return ehData(token) ? dataCurtaDoInput(bruto) : bruto;
            }));
        }
        return { texto: frases.join(', ').trim(), erro: '' };
    });

    /**
     * Valida as linhas e os campos antes de abrir a confirmação.
     *
     * Cada linha precisa de uma opção em todos os slots de lista; texto e data
     * são obrigatórios. A repetição de pessoa, cargo ou unidade entre linhas é
     * permitida.
     */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!modelo) {
            erro = 'Selecione o modelo da publicação.';
            return;
        }
        if (slotsLista.length > 0 && linhas.length === 0) {
            erro = 'Adicione ao menos uma linha para publicar.';
            return;
        }
        if (slotsLista.some((slot) => linhas.some((linha) => !linha[slot.token]))) {
            erro = 'Escolha uma opção em todos os campos de cada linha.';
            return;
        }
        for (const slot of slots.filter((item) => !ehLista(item))) {
            if (!(textos[slot.token] ?? '').trim()) {
                erro = `Preencha o campo “${slot.token}”.`;
                return;
            }
        }
        confirmar = true;
    }

    /** Valores por token, no formato que o servidor normaliza e renderiza. */
    function valoresDoPayload(): Record<string, string | number[]> {
        const valores: Record<string, string | number[]> = {};
        for (const slot of slots) {
            valores[slot.token] = ehLista(slot)
                ? linhas.map((linha) => linha[slot.token] ?? 0)
                : (textos[slot.token] ?? '').trim();
        }
        return valores;
    }

    /** Encaminha a publicação à primeira tarefa; o post só entra no boletim após arquivar. */
    async function salvar(): Promise<void> {
        confirmar = false;
        if (!modelo) return;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'publicacao_salvar', {
            entidade: 'publicacao',
            modeloid: modelo.id,
            valores: valoresDoPayload(),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Publicação encaminhada para a primeira tarefa do fluxo.');
        // O componente continua montado: limpa o preenchimento para a próxima publicação.
        prepararPreenchimento();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">Nova: Publicação</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if modelos.length === 0}
        <p class="sys-vazio">
            Nenhum modelo de publicação cadastrado. Cadastre o modelo na etapa <strong>Modelo</strong>
            para poder publicar.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-pub-modelo">Modelo</label>
            <select id="gs-pub-modelo" class="sys-select" required value={modeloid}
                onchange={selecionarModelo}>
                <option value={0}>Selecione o modelo…</option>
                {#each modelos as item (item.id)}
                    <option value={item.id}>{item.name} · {item.code}</option>
                {/each}
            </select>

            {#if modelo}
                <p class="sys-muted">
                    {modelo.description || 'Modelo sem descrição.'}
                    {#if modelo.tiponome}· Tipo: {modelo.tiponome}{/if}
                </p>
                <p class="gs-pub-template"><code>{modelo.template}</code></p>

                {#if slots.some((slot) => !ehLista(slot))}
                    <div class="gs-pub-campos">
                        {#each slots.filter((slot) => !ehLista(slot)) as slot (slot.token)}
                            <div class="gs-pub-campo">
                                {#if slot.tipo === 'data'}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <input id={`gs-pub-campo-${slot.token}`} class="sys-input" type="date"
                                        required bind:value={textos[slot.token]} />
                                {:else}
                                    <label class="sys-label" for={`gs-pub-campo-${slot.token}`}>
                                        {slot.token} *
                                    </label>
                                    <textarea id={`gs-pub-campo-${slot.token}`} class="sys-textarea" rows="3"
                                        required bind:value={textos[slot.token]}></textarea>
                                {/if}
                            </div>
                        {/each}
                    </div>
                {/if}

                {#if slotsLista.length > 0}
                    <div class="gs-pub-linhas">
                        <p class="sys-label" id="gs-pub-linhas-rotulo">Linhas da publicação *</p>
                        <p class="sys-muted">
                            Cada linha vira uma frase com o nome, o cargo e a unidade escolhidos nela.
                            A mesma pessoa, o mesmo cargo ou a mesma unidade podem aparecer em mais de
                            uma linha.
                        </p>
                        <div class="overflow-x-auto">
                            <table class="sys-table" aria-labelledby="gs-pub-linhas-rotulo">
                                <thead>
                                    <tr>
                                        <th scope="col">Linha</th>
                                        {#each slotsLista as slot (slot.token)}
                                            <th scope="col">{slot.token}</th>
                                        {/each}
                                        <th scope="col">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {#each linhas as linha, indice (indice)}
                                        <tr>
                                            <th scope="row">{indice + 1}</th>
                                            {#each slotsLista as slot (slot.token)}
                                                <td>
                                                    <select class="sys-select gs-pub-select"
                                                        aria-label={`${slot.token} da linha ${indice + 1}`}
                                                        bind:value={linha[slot.token]}>
                                                        <option value={0}>Selecione…</option>
                                                        {#each opcoesDoSlot(slot) as opcao (opcao.id)}
                                                            <option value={opcao.id}>{opcao.nome}</option>
                                                        {/each}
                                                    </select>
                                                </td>
                                            {/each}
                                            <td>
                                                <button type="button" class="sys-btn sys-btn-outline sys-btn-xs"
                                                    aria-label={`Remover linha ${indice + 1}`}
                                                    onclick={() => removerLinha(indice)}>
                                                    Remover
                                                </button>
                                            </td>
                                        </tr>
                                    {/each}
                                </tbody>
                            </table>
                        </div>
                        {#if linhas.length === 0}
                            <p class="sys-vazio">Nenhuma linha. Adicione ao menos uma para publicar.</p>
                        {/if}
                        <div>
                            <button type="button" class="sys-btn sys-btn-outline sys-btn-sm" onclick={adicionarLinha}>
                                Adicionar linha
                            </button>
                        </div>
                    </div>
                {/if}

                <div class="gs-pub-previa" aria-live="polite">
                    <p class="sys-label">Prévia do texto</p>
                    {#if previa.erro}
                        <p class="sys-muted">{previa.erro}</p>
                    {:else}
                        <p class="gs-pub-template">{previa.texto}</p>
                    {/if}
                </div>

                {#if tipoDoModelo}
                    <fieldset class="gs-fluxo">
                        <legend>Fluxo do tipo “{tipoDoModelo.name}”</legend>
                        <ol class="gs-fluxo-lista">
                            {#each tipoDoModelo.tarefas ?? [] as tarefa, indice (indice)}
                                <li>
                                    {indice + 1}. {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    — {tarefa.usuario ?? 'responsável não informado'}
                                </li>
                            {/each}
                        </ol>
                        <p class="sys-muted">
                            A publicação entra na caixa de entrada do responsável pela primeira tarefa
                            e, depois do arquivamento, o post aparece no boletim de Caixas para todos os
                            usuários.
                        </p>
                    </fieldset>
                {/if}
            {/if}

            <div class="gs-rodape">
                <button type="submit" class="sys-btn sys-btn-primary"
                    disabled={salvando || !modelo} aria-busy={salvando}>
                    Encaminhar publicação
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar publicação"
    mensagem={`Registrar a publicação do modelo "${modelo?.name ?? ''}" e encaminhá-la à caixa de entrada do responsável pela primeira tarefa? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
    .gs-pub-template {
        margin: 0;
        padding: 0.6rem 0.75rem;
        background: var(--sys-fundo-subtil);
        border-left: 3px solid var(--sys-acento);
        border-radius: var(--sys-raio);
        white-space: pre-wrap;
        overflow-wrap: anywhere;
    }
    /* Campos de texto e data lado a lado; no mobile (e em drawer estreito) vira
       uma coluna. 18rem comporta o textarea sem espremer. */
    .gs-pub-campos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr));
        gap: 0.75rem;
        align-items: start;
    }
    .gs-pub-campo,
    .gs-pub-linhas {
        display: grid;
        gap: 0.35rem;
    }
    .gs-pub-linhas p {
        margin: 0;
    }
    /* O select dentro da tabela não pode encolher até ficar ilegível. */
    .gs-pub-select {
        min-width: 11rem;
    }
    .gs-pub-previa {
        display: grid;
        gap: 0.35rem;
        margin-top: 0.25rem;
    }
    .gs-fluxo {
        display: grid;
        gap: 0.35rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        padding: 0.75rem;
    }
    .gs-fluxo legend {
        font-weight: 650;
        padding: 0 0.35rem;
    }
    .gs-fluxo-lista {
        margin: 0;
        padding-left: 1.2rem;
        font-size: 0.875rem;
    }
</style>
