<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import Alerta from '../lib/ui/Alerta.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';

    /**
     * Autorizações: matriz de visibilidade dos botões do plugin por perfil.
     *
     * Quatro perfis em colunas (gestor, docente, técnico acadêmico e comum) e um
     * checkbox por botão do catálogo, agrupado como na home da Gestão. A gravação
     * envia a matriz inteira: desmarcar é o que esconde o botão do perfil.
     */

    interface BotaoCatalogo {
        chave: string;
        rotulo: string;
        grupo: string;
    }

    interface PerfilMatriz {
        valor: string;
        rotulo: string;
        botoes: string[];
    }

    interface Props {
        config: { apiUrl: string; sesskey: string; podeGerir?: boolean };
        aoSalvo?: (texto: string) => void;
        aoErro?: (texto: string) => void;
    }

    let { config, aoSalvo, aoErro }: Props = $props();

    let botoes = $state<BotaoCatalogo[]>([]);
    let perfis = $state<PerfilMatriz[]>([]);
    // perfil → chaves marcadas; é o estado da tela até o Salvar.
    let marcados = $state<Record<string, string[]>>({});
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmacaoAberta = $state(false);

    /** Grupos do catálogo na ordem da home, cada um com os seus botões. */
    const grupos = $derived.by(() => {
        const saida: { nome: string; botoes: BotaoCatalogo[] }[] = [];
        for (const botao of botoes) {
            const atual = saida[saida.length - 1];
            if (atual && atual.nome === botao.grupo) {
                atual.botoes.push(botao);
            } else {
                saida.push({ nome: botao.grupo, botoes: [botao] });
            }
        }
        return saida;
    });

    onMount(async () => {
        await carregar();
    });

    async function carregar(): Promise<void> {
        carregando = true;
        const r = await operationApi<{ botoes: BotaoCatalogo[]; perfis: PerfilMatriz[] }>(
            config.apiUrl, config.sesskey, 'autorizacao_listar', {});
        carregando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        botoes = r.botoes ?? [];
        perfis = r.perfis ?? [];
        marcados = Object.fromEntries((r.perfis ?? []).map((p) => [p.valor, [...(p.botoes ?? [])]]));
    }

    /** Marca/desmarca um botão para um perfil. */
    function alternar(perfil: string, chave: string, marcado: boolean): void {
        const atuais = marcados[perfil] ?? [];
        marcados = {
            ...marcados,
            [perfil]: marcado ? [...atuais, chave] : atuais.filter((item) => item !== chave),
        };
    }

    /** Todos os botões do catálogo num perfil. */
    function todos(perfil: string): void {
        marcados = { ...marcados, [perfil]: botoes.map((botao) => botao.chave) };
    }

    /** Nenhum botão num perfil: a home fica só com o que não é atalho. */
    function nenhum(perfil: string): void {
        marcados = { ...marcados, [perfil]: [] };
    }

    function contar(perfil: string): number {
        return (marcados[perfil] ?? []).length;
    }

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        confirmacaoAberta = true;
    }

    async function salvar(): Promise<void> {
        confirmacaoAberta = false;
        salvando = true;
        const r = await operationApi<{ botoes: BotaoCatalogo[]; perfis: PerfilMatriz[] }>(
            config.apiUrl, config.sesskey, 'autorizacao_salvar', { selecao: marcados });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro?.(r.error);
            return;
        }
        perfis = r.perfis ?? perfis;
        marcados = Object.fromEntries((r.perfis ?? []).map((p) => [p.valor, [...(p.botoes ?? [])]]));
        aoSalvo?.('Autorizações atualizadas.');
    }
</script>

<form class="gs-form gs-autorizacoes" onsubmit={pedirConfirmacao}>
    <h3 class="gs-passo-titulo">Autorizações</h3>
    <p class="sys-muted">
        Marque, para cada perfil, os botões do plugin que ele vê. A matriz vale para a home da
        Gestão, para os itens da sidebar do Relatório e para os botões da Caixa: o item
        desmarcado não aparece para o perfil, que continua com o restante do acesso definido
        pelas permissões. O perfil <strong>Gestor</strong> não entra na matriz — administrador
        e gerente sempre veem todo o plugin.
    </p>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando a matriz…</p>
    {:else}
        <div class="gs-autorizacoes-tabela overflow-x-auto">
            <table class="sys-tabela">
                <thead>
                    <tr>
                        <th scope="col">Botão</th>
                        {#each perfis as perfil (perfil.valor)}
                            <th scope="col">
                                <span class="gs-autorizacoes-perfil">{perfil.rotulo}</span>
                                <span class="gs-autorizacoes-contagem">{contar(perfil.valor)} de {botoes.length}</span>
                                {#if config.podeGerir}
                                    <span class="gs-autorizacoes-acoes">
                                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                            onclick={() => todos(perfil.valor)}>
                                            Todos
                                        </button>
                                        <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                                            onclick={() => nenhum(perfil.valor)}>
                                            Nenhum
                                        </button>
                                    </span>
                                {/if}
                            </th>
                        {/each}
                    </tr>
                </thead>
                <tbody>
                    {#each grupos as grupo (grupo.nome)}
                        <tr class="gs-autorizacoes-grupo">
                            <th scope="colgroup" colspan={perfis.length + 1}>{grupo.nome}</th>
                        </tr>
                        {#each grupo.botoes as botao (botao.chave)}
                            <tr>
                                <th scope="row">{botao.rotulo}</th>
                                {#each perfis as perfil (perfil.valor)}
                                    <td>
                                        <input type="checkbox" class="sys-caixa-selecao"
                                            id={`gs-aut-${perfil.valor}-${botao.chave}`}
                                            checked={(marcados[perfil.valor] ?? []).includes(botao.chave)}
                                            disabled={!config.podeGerir}
                                            aria-label={`${botao.rotulo} para ${perfil.rotulo}`}
                                            onchange={(e) => alternar(perfil.valor, botao.chave,
                                                e.currentTarget.checked)} />
                                    </td>
                                {/each}
                            </tr>
                        {/each}
                    {/each}
                </tbody>
            </table>
        </div>
    {/if}

    {#if config.podeGerir}
        <div class="gs-rodape">
            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando || carregando}>
                {salvando ? 'Salvando…' : 'Salvar autorizações'}
            </button>
        </div>
    {:else}
        <p class="sys-muted">Somente a gestão altera a matriz. A leitura fica disponível para conferência.</p>
    {/if}
</form>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo="Salvar autorizações"
    mensagem="Confirmar a matriz de botões por perfil? A alteração vale para todos os usuários de cada perfil e será registrada na auditoria."
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

<style>
    /* Grade da matriz: o título da coluna empilha nome, contagem e ações. */
    .gs-autorizacoes-tabela {
        margin: 0.25rem 0 0.5rem;
    }
    .gs-autorizacoes-perfil {
        display: block;
        font-weight: 650;
    }
    .gs-autorizacoes-contagem {
        display: block;
        font-size: 0.75rem;
        font-weight: 400;
        color: var(--sys-muted);
    }
    .gs-autorizacoes-acoes {
        display: flex;
        justify-content: center;
        gap: 0.25rem;
        margin-top: 0.15rem;
    }
    .gs-autorizacoes-grupo th {
        background: var(--sys-fundo-subtil);
        text-align: left;
        font-size: 0.8rem;
        letter-spacing: 0.02em;
        text-transform: uppercase;
        color: var(--sys-muted);
    }
    .gs-autorizacoes td {
        text-align: center;
    }
</style>
