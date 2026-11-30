<script lang="ts">
    /**
     * Configuração cognitiva (fase 2 do modelo de perfis por função cognitiva):
     * cadastro de etapa única com **Título** (`Configuração_cognitiva_` + 4
     * números, editável no próprio formulário), **sigla** e **descrição**
     * opcionais e as **funções cognitivas** do arquétipo, cada uma com um
     * **peso**. A parte de cada peso no total aparece ao lado, porque é ela que
     * vai pesar na compatibilidade (fase 3).
     *
     * Só as funções ativas entram; uma arquivada aparece apenas na configuração
     * que já a tinha (o servidor recusa a nova, como no classificador de itens).
     */
    import { onMount } from 'svelte';
    import { AtomOutline, TrashBinOutline } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { ConfiguracaoCognitiva } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';

    /** Mínimo de funções e peso máximo: os mesmos de `configuracoes_cognitivas`. */
    const MIN_FUNCOES = 2;
    const MAX_PESO = 100;

    interface FuncaoCadastro {
        id: number;
        title: string;
        sigla: string;
        arquivado: boolean;
    }

    interface LinhaFuncao {
        funcaoid: number;
        /** Texto do campo: aceita vírgula decimal. */
        peso: string;
    }

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: ConfiguracaoCognitiva | null;
        aoCancelar?: () => void;
    } = $props();

    let codigo = $state('');
    let sigla = $state('');
    let descricao = $state('');
    let arquivado = $state(false);
    let linhas = $state<LinhaFuncao[]>([]);
    let funcaoNova = $state(0);
    let catalogo = $state<FuncaoCadastro[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Funções já gravadas no registro: a arquivada só fica se estiver aqui. */
    let gravadas = $derived(new Set((registro?.funcoes ?? []).map((f) => Number(f.funcaoid))));
    let porId = $derived(new Map(catalogo.map((f) => [f.id, f])));
    let escolhidas = $derived(new Set(linhas.map((linha) => linha.funcaoid)));
    /** Funções que ainda podem entrar: as ativas que não estão na lista. */
    let disponiveis = $derived(catalogo.filter((f) => !f.arquivado && !escolhidas.has(f.id)));

    function numeroPeso(texto: string): number {
        const valor = Number(texto.trim().replace(',', '.'));
        return texto.trim() === '' ? 1 : valor;
    }

    let totalPesos = $derived(linhas.reduce((soma, linha) => {
        const valor = numeroPeso(linha.peso);
        return soma + (Number.isFinite(valor) && valor > 0 ? valor : 0);
    }, 0));

    function parte(linha: LinhaFuncao): string {
        const valor = numeroPeso(linha.peso);
        if (!Number.isFinite(valor) || valor <= 0 || totalPesos <= 0) {
            return '—';
        }
        return `${((100 * valor) / totalPesos).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
    }

    function rotulo(id: number): string {
        const funcao = porId.get(id);
        if (!funcao) {
            return `Função #${id}`;
        }
        return funcao.sigla ? `${funcao.sigla} — ${funcao.title}` : funcao.title;
    }

    let camposPreenchidos = $derived(
        [sigla.trim() !== '', descricao.trim() !== '', linhas.length >= MIN_FUNCOES].filter(Boolean).length,
    );

    async function proximoCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'configuracao_cognitiva_proximo_codigo');
        codigo = r.ok ? r.codigo : '';
    }

    onMount(async () => {
        const r = await operationApi<{ funcoescognitivas: { id: number; title: string; sigla?: string; arquivado?: unknown }[] }>(
            config.apiUrl, config.sesskey, 'competencia_listar');
        if (r.ok) {
            catalogo = (r.funcoescognitivas ?? []).map((f) => ({
                id: Number(f.id),
                title: f.title,
                sigla: f.sigla ?? '',
                arquivado: estaArquivado(f.arquivado),
            }));
        } else {
            erro = r.error;
        }
        if (registro) {
            codigo = registro.title;
            sigla = registro.sigla ?? '';
            descricao = registro.description ?? '';
            arquivado = estaArquivado(registro.arquivado);
            linhas = (registro.funcoes ?? []).map((f) => ({ funcaoid: Number(f.funcaoid), peso: String(f.peso) }));
        } else {
            await proximoCodigo();
        }
        carregando = false;
    });

    function acrescentar(): void {
        if (funcaoNova <= 0 || escolhidas.has(funcaoNova)) {
            return;
        }
        linhas = [...linhas, { funcaoid: funcaoNova, peso: '1' }];
        funcaoNova = 0;
    }

    function remover(funcaoid: number): void {
        linhas = linhas.filter((linha) => linha.funcaoid !== funcaoid);
    }

    /** Mesma regra do servidor: a tela avisa antes, o servidor confere de novo. */
    function validar(): string {
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            return erroSigla;
        }
        if (linhas.length < MIN_FUNCOES) {
            return `Escolha ao menos ${MIN_FUNCOES} funções cognitivas.`;
        }
        for (const linha of linhas) {
            const valor = numeroPeso(linha.peso);
            const casas = (linha.peso.trim().replace(',', '.').split('.')[1] ?? '').length;
            if (!Number.isFinite(valor) || valor <= 0 || valor > MAX_PESO || casas > 2) {
                return `Peso inválido em ${rotulo(linha.funcaoid)}: use um número maior que zero e até ${MAX_PESO}, com até duas casas.`;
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
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'configuracao_cognitiva_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao.trim(),
            arquivado,
            funcoes: linhas.map((linha) => ({ funcaoid: linha.funcaoid, peso: linha.peso.trim() })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro(r.error);
            return;
        }
        aoSalvo('Configuração cognitiva salva.');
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
        funcaoNova = 0;
        erro = '';
        await proximoCodigo();
    }
</script>

{#snippet icone()}<AtomOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <CadastroModerno idTitulo="gs-cc-titulo"
            titulo={registro ? `Editar configuração cognitiva: ${codigo}` : 'Nova configuração cognitiva'}
            raiz="Configuração cognitiva" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: `${linhas.length} função(ões)`, tom: linhas.length >= MIN_FUNCOES ? 'sucesso' : 'aviso' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            quadros={[{ titulo: 'Funções cognitivas e pesos', conteudo: quadroFuncoes }]}
            indicadores={[
                { rotulo: 'Funções', texto: String(linhas.length) },
                { rotulo: 'Soma dos pesos', texto: totalPesos.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <CampoTitulo id="gs-cc-titulo-campo" bind:valor={codigo} prefixo="Configuração_cognitiva_" ajuda={false} />
                <label class="sys-label" for="gs-cc-sigla">Sigla</label>
                <input id="gs-cc-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-cc-descricao">Descrição</label>
                <textarea id="gs-cc-descricao" class="sys-area-texto" rows="4" bind:value={descricao}
                    placeholder="Ex.: predominância de raciocínio lógico, comparação e pensamento sistemático"></textarea>
                <CampoArquivado id="gs-cc-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

{#snippet quadroFuncoes()}
    <p class="sys-muted gs-cc-nota">
        O núcleo de funções que caracteriza o arquétipo. O peso diz quanto cada função conta; a parte é o peso sobre a
        soma. Arquétipos hipotéticos, a validar: o cadastro não atribui perfil a ninguém.
    </p>
    {#if linhas.length === 0}
        <p class="sys-vazio">Nenhuma função escolhida. Acrescente ao menos {MIN_FUNCOES}.</p>
    {:else}
        <ul class="gs-cc-lista" aria-label="Funções cognitivas da configuração">
            {#each linhas as linha (linha.funcaoid)}
                {@const funcao = porId.get(linha.funcaoid)}
                <li class="gs-cc-item">
                    <span class="gs-cc-nome">
                        {rotulo(linha.funcaoid)}
                        {#if funcao?.arquivado}
                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                        {/if}
                    </span>
                    <label class="gs-cc-peso">
                        <span class="sr-only">Peso de {rotulo(linha.funcaoid)}</span>
                        <input class="sys-campo" type="text" inputmode="decimal" bind:value={linha.peso}
                            aria-label={`Peso de ${rotulo(linha.funcaoid)}`} />
                    </label>
                    <span class="gs-cc-parte" aria-label="Parte no total">{parte(linha)}</span>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                        aria-label={`Remover ${rotulo(linha.funcaoid)}`} onclick={() => remover(linha.funcaoid)}>
                        <TrashBinOutline />
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
    <div class="gs-cc-acrescentar">
        <label class="sys-label" for="gs-cc-funcao-nova">Acrescentar função</label>
        <div class="gs-cc-acrescentar-linha">
            <select id="gs-cc-funcao-nova" class="sys-selecao" bind:value={funcaoNova}>
                <option value={0}>Escolha uma função cognitiva ativa…</option>
                {#each disponiveis as funcao (funcao.id)}
                    <option value={funcao.id}>{funcao.sigla ? `${funcao.sigla} — ${funcao.title}` : funcao.title}</option>
                {/each}
            </select>
            <button type="button" class="sys-botao sys-botao-contorno" disabled={funcaoNova <= 0} onclick={acrescentar}>
                Acrescentar
            </button>
        </div>
        {#if gravadas.size > 0 && linhas.some((linha) => porId.get(linha.funcaoid)?.arquivado)}
            <p class="sys-muted gs-cc-nota">Funções arquivadas ficam enquanto estiverem na lista; removidas, não voltam.</p>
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
    titulo="Salvar configuração cognitiva"
    mensagem={`Salvar "${codigo.trim() || 'Configuração_cognitiva_ (próximo número)'}" com ${linhas.length} função(ões)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-cc-nota {
        margin: 0 0 0.6rem;
        font-size: 0.85rem;
    }
    .gs-cc-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0 0 0.9rem;
        padding: 0;
        list-style: none;
    }
    .gs-cc-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 6rem 4rem auto;
        gap: 0.5rem;
        align-items: center;
        padding: 0.4rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-brand);
        background: var(--sys-superficie);
    }
    .gs-cc-nome {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
        min-width: 0;
    }
    .gs-cc-parte {
        text-align: right;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-cc-acrescentar-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-cc-acrescentar-linha select {
        flex: 1 1 16rem;
        min-width: 0;
    }
    @media (max-width: 600px) {
        .gs-cc-item {
            grid-template-columns: minmax(0, 1fr) 5rem auto;
        }
        .gs-cc-parte {
            display: none;
        }
    }
</style>
