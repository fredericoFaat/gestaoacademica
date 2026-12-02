<script lang="ts">
    /**
     * Cadastro de perfil com pesos — formulário único da **configuração
     * cognitiva** (funções cognitivas com peso) e do **perfil social**
     * (características sociais com peso).
     *
     * Os dois cadastros são o mesmo fluxo: Título editável
     * (`prefixoCodigo` + 4 números), sigla e descrição opcionais, arquivado e as
     * relações com **peso**, cada uma com a **parte no total** ao lado. O que
     * muda vem em `definicao` (`gestao/perfilPesos.ts`); as duas telas são
     * cascas finas deste componente, sem markup nem regra repetidos.
     *
     * A validação repete a do servidor (`comum::normalizar_pesos()`): a tela
     * avisa antes, o serviço confere de novo.
     */
    import { onMount } from 'svelte';
    import { TrashBinOutline } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import type { DefinicaoPerfilPesos, ItemPeso, RegistroPesos } from './perfilPesos';

    /** Peso máximo: o mesmo de `comum::PESO_MAXIMO` (§16). */
    const MAX_PESO = 100;

    interface LinhaPeso {
        id: number;
        /** Texto do campo: aceita vírgula decimal. */
        peso: string;
    }

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
        definicao,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: RegistroPesos | null;
        aoCancelar?: () => void;
        definicao: DefinicaoPerfilPesos;
    } = $props();

    let codigo = $state('');
    let sigla = $state('');
    let descricao = $state('');
    let arquivado = $state(false);
    let linhas = $state<LinhaPeso[]>([]);
    let nova = $state(0);
    let catalogo = $state<ItemPeso[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Relações já gravadas no registro: a arquivada só fica se estiver aqui. */
    let gravadas = $derived(new Set((registro?.relacoes ?? []).map((r) => Number(r.id))));
    let porId = $derived(new Map(catalogo.map((item) => [item.id, item])));
    let escolhidas = $derived(new Set(linhas.map((linha) => linha.id)));
    /** Relações que ainda podem entrar: as ativas que não estão na lista. */
    let disponiveis = $derived(catalogo.filter((item) => !item.arquivado && !escolhidas.has(item.id)));

    function numeroPeso(texto: string): number {
        const valor = Number(texto.trim().replace(',', '.'));
        return texto.trim() === '' ? 1 : valor;
    }

    let totalPesos = $derived(linhas.reduce((soma, linha) => {
        const valor = numeroPeso(linha.peso);
        return soma + (Number.isFinite(valor) && valor > 0 ? valor : 0);
    }, 0));

    function parte(linha: LinhaPeso): string {
        const valor = numeroPeso(linha.peso);
        if (!Number.isFinite(valor) || valor <= 0 || totalPesos <= 0) {
            return '—';
        }
        return `${((100 * valor) / totalPesos).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
    }

    function rotulo(id: number): string {
        const item = porId.get(id);
        if (!item) {
            return `${definicao.rotuloItemCapitalizado} #${id}`;
        }
        return item.sigla ? `${item.sigla} — ${item.title}` : item.title;
    }

    let camposPreenchidos = $derived(
        [sigla.trim() !== '', descricao.trim() !== '', linhas.length >= definicao.minimo].filter(Boolean).length,
    );

    async function proximoCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            `${definicao.api}_proximo_codigo`);
        codigo = r.ok ? r.codigo : '';
    }

    onMount(async () => {
        const r = await operationApi<Record<string, unknown>>(config.apiUrl, config.sesskey, definicao.listaApi);
        if (r.ok) {
            const lista = (r[definicao.chaveLista] ?? []) as { id: number; title: string; sigla?: string; arquivado?: unknown }[];
            catalogo = lista.map((item) => ({
                id: Number(item.id),
                title: item.title,
                sigla: item.sigla ?? '',
                arquivado: estaArquivado(item.arquivado),
            }));
        } else {
            erro = r.error;
        }
        if (registro) {
            codigo = registro.title;
            sigla = registro.sigla ?? '';
            descricao = registro.description ?? '';
            arquivado = estaArquivado(registro.arquivado);
            linhas = registro.relacoes.map((relacao) => ({ id: Number(relacao.id), peso: String(relacao.peso) }));
        } else {
            await proximoCodigo();
        }
        carregando = false;
    });

    function acrescentar(): void {
        if (nova <= 0 || escolhidas.has(nova)) {
            return;
        }
        linhas = [...linhas, { id: nova, peso: '1' }];
        nova = 0;
    }

    function remover(id: number): void {
        linhas = linhas.filter((linha) => linha.id !== id);
    }

    function validar(): string {
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            return erroSigla;
        }
        if (linhas.length < definicao.minimo) {
            return `Escolha ao menos ${definicao.minimo} ${definicao.rotuloItens}.`;
        }
        for (const linha of linhas) {
            const valor = numeroPeso(linha.peso);
            const casas = (linha.peso.trim().replace(',', '.').split('.')[1] ?? '').length;
            if (!Number.isFinite(valor) || valor <= 0 || valor > MAX_PESO || casas > 2) {
                return `Peso inválido em ${rotulo(linha.id)}: use um número maior que zero e até ${MAX_PESO}, com até duas casas.`;
            }
        }
        return '';
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = validar();
        if (!erro) {
            confirmar = true;
        }
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, `${definicao.api}_salvar`, {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao.trim(),
            arquivado,
            [definicao.campo]: linhas.map((linha) => ({ [definicao.campo]: linha.id, peso: linha.peso.trim() })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro(r.error);
            return;
        }
        aoSalvo(definicao.mensagemSalva);
        if (registro) {
            return;
        }
        await limpar();
    }

    async function limpar(): Promise<void> {
        sigla = '';
        descricao = '';
        arquivado = false;
        linhas = [];
        nova = 0;
        erro = '';
        await proximoCodigo();
    }
</script>

{#snippet icone()}
    {@const Icone = definicao.icone}
    <Icone />
{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <CadastroModerno idTitulo="{definicao.prefixoId}-titulo"
            titulo={registro ? definicao.tituloEdicao(codigo) : definicao.tituloNovo}
            raiz={definicao.raiz} {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: `${linhas.length} ${definicao.rotuloItens}`, tom: linhas.length >= definicao.minimo ? 'sucesso' : 'aviso' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            quadros={[{ titulo: definicao.tituloQuadro, conteudo: quadro }]}
            indicadores={[
                { rotulo: 'Itens', texto: String(linhas.length) },
                { rotulo: 'Soma dos pesos', texto: totalPesos.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <CampoTitulo id="{definicao.prefixoId}-titulo-campo" bind:valor={codigo}
                    prefixo={definicao.prefixoCodigo} ajuda={false} />
                <label class="sys-label" for="{definicao.prefixoId}-sigla">Sigla</label>
                <input id="{definicao.prefixoId}-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="{definicao.prefixoId}-descricao">Descrição</label>
                <textarea id="{definicao.prefixoId}-descricao" class="sys-area-texto" rows="4" bind:value={descricao}
                    placeholder={definicao.placeholderDescricao}></textarea>
                <CampoArquivado id="{definicao.prefixoId}-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

{#snippet quadro()}
    <p class="sys-muted gs-pp-nota">{definicao.notaQuadro}</p>
    {#if linhas.length === 0}
        <p class="sys-vazio">Nenhuma {definicao.rotuloItem} escolhida. Acrescente ao menos {definicao.minimo}.</p>
    {:else}
        <ul class="gs-pp-lista" aria-label="Itens do perfil">
            {#each linhas as linha (linha.id)}
                {@const item = porId.get(linha.id)}
                <li class="gs-pp-item">
                    <span class="gs-pp-nome">
                        {rotulo(linha.id)}
                        {#if item?.arquivado}
                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                        {/if}
                    </span>
                    <label class="gs-pp-peso">
                        <span class="sr-only">Peso de {rotulo(linha.id)}</span>
                        <input class="sys-campo" type="text" inputmode="decimal" bind:value={linha.peso}
                            aria-label={`Peso de ${rotulo(linha.id)}`} />
                    </label>
                    <span class="gs-pp-parte" aria-label="Parte no total">{parte(linha)}</span>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                        aria-label={`Remover ${rotulo(linha.id)}`} onclick={() => remover(linha.id)}>
                        <TrashBinOutline />
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
    <div class="gs-pp-acrescentar">
        <label class="sys-label" for="{definicao.prefixoId}-nova">Acrescentar {definicao.rotuloItem}</label>
        <div class="gs-pp-acrescentar-linha">
            <select id="{definicao.prefixoId}-nova" class="sys-selecao" bind:value={nova}>
                <option value={0}>Escolha uma {definicao.rotuloItem} ativa…</option>
                {#each disponiveis as opcao (opcao.id)}
                    <option value={opcao.id}>{opcao.sigla ? `${opcao.sigla} — ${opcao.title}` : opcao.title}</option>
                {/each}
            </select>
            <button type="button" class="sys-botao sys-botao-contorno" disabled={nova <= 0} onclick={acrescentar}>
                Acrescentar
            </button>
        </div>
        {#if gravadas.size > 0 && linhas.some((linha) => porId.get(linha.id)?.arquivado)}
            <p class="sys-muted gs-pp-nota">{definicao.notaArquivadas}</p>
        {/if}
    </div>
{/snippet}

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo={definicao.tituloConfirmacao}
    mensagem={`Salvar "${codigo.trim() || `${definicao.prefixoCodigo} (próximo número)`}" com ${linhas.length} ${definicao.rotuloItens}? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-pp-nota {
        margin: 0 0 0.6rem;
        font-size: 0.85rem;
    }
    .gs-pp-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0 0 0.9rem;
        padding: 0;
        list-style: none;
    }
    .gs-pp-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 6rem 4rem auto;
        gap: 0.5rem;
        align-items: center;
        padding: 0.4rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-brand);
        background: var(--sys-superficie);
    }
    .gs-pp-nome {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
        min-width: 0;
    }
    .gs-pp-parte {
        text-align: right;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-pp-acrescentar-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-pp-acrescentar-linha select {
        flex: 1 1 16rem;
        min-width: 0;
    }
    @media (max-width: 600px) {
        .gs-pp-item {
            grid-template-columns: minmax(0, 1fr) 5rem auto;
        }
        .gs-pp-parte {
            display: none;
        }
    }
</style>
