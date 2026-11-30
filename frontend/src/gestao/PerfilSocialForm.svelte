<script lang="ts">
    /**
     * Perfil social: arquétipo formado por características sociais com pesos
     * (Líder, Articulador…). Cadastro de etapa única com **Título**
     * (`Perfil_social_` + 4 números, editável no próprio formulário), **sigla** e
     * **descrição** opcionais e as **características** do perfil, cada uma com um
     * **peso**; a parte de cada peso no total aparece ao lado. A sugestão dos
     * perfis ao discente fica no Perfil cognitivo (mesmo motor de formato).
     *
     * Só as características ativas entram; uma arquivada aparece apenas no perfil
     * que já a tinha (o servidor recusa a nova).
     */
    import { onMount } from 'svelte';
    import { UserCircleOutline, TrashBinOutline } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { PerfilSocial } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import Selo from '../lib/ui/Selo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';

    /** Mínimo de características e peso máximo: os mesmos de `perfis_sociais`. */
    const MIN_CARACTERISTICAS = 2;
    const MAX_PESO = 100;

    interface CaracteristicaCadastro {
        id: number;
        title: string;
        sigla: string;
        arquivado: boolean;
    }

    interface LinhaCaracteristica {
        caracteristicaid: number;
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
        registro?: PerfilSocial | null;
        aoCancelar?: () => void;
    } = $props();

    let codigo = $state('');
    let sigla = $state('');
    let descricao = $state('');
    let arquivado = $state(false);
    let linhas = $state<LinhaCaracteristica[]>([]);
    let caracteristicaNova = $state(0);
    let catalogo = $state<CaracteristicaCadastro[]>([]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Funções já gravadas no registro: a arquivada só fica se estiver aqui. */
    let gravadas = $derived(new Set((registro?.caracteristicas ?? []).map((f) => Number(f.caracteristicaid))));
    let porId = $derived(new Map(catalogo.map((f) => [f.id, f])));
    let escolhidas = $derived(new Set(linhas.map((linha) => linha.caracteristicaid)));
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

    function parte(linha: LinhaCaracteristica): string {
        const valor = numeroPeso(linha.peso);
        if (!Number.isFinite(valor) || valor <= 0 || totalPesos <= 0) {
            return '—';
        }
        return `${((100 * valor) / totalPesos).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
    }

    function rotulo(id: number): string {
        const item = porId.get(id);
        if (!item) {
            return `Característica #${id}`;
        }
        return item.sigla ? `${item.sigla} — ${item.title}` : item.title;
    }

    let camposPreenchidos = $derived(
        [sigla.trim() !== '', descricao.trim() !== '', linhas.length >= MIN_CARACTERISTICAS].filter(Boolean).length,
    );

    async function proximoCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'perfil_social_proximo_codigo');
        codigo = r.ok ? r.codigo : '';
    }

    onMount(async () => {
        const r = await operationApi<{ registros: { id: number; title: string; sigla?: string; arquivado?: unknown }[] }>(
            config.apiUrl, config.sesskey, 'caracteristica_social_listar');
        if (r.ok) {
            catalogo = (r.registros ?? []).map((f) => ({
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
            linhas = (registro.caracteristicas ?? []).map((f) => ({ caracteristicaid: Number(f.caracteristicaid), peso: String(f.peso) }));
        } else {
            await proximoCodigo();
        }
        carregando = false;
    });

    function acrescentar(): void {
        if (caracteristicaNova <= 0 || escolhidas.has(caracteristicaNova)) {
            return;
        }
        linhas = [...linhas, { caracteristicaid: caracteristicaNova, peso: '1' }];
        caracteristicaNova = 0;
    }

    function remover(caracteristicaid: number): void {
        linhas = linhas.filter((linha) => linha.caracteristicaid !== caracteristicaid);
    }

    /** Mesma regra do servidor: a tela avisa antes, o servidor confere de novo. */
    function validar(): string {
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            return erroSigla;
        }
        if (linhas.length < MIN_CARACTERISTICAS) {
            return `Escolha ao menos ${MIN_CARACTERISTICAS} características sociais.`;
        }
        for (const linha of linhas) {
            const valor = numeroPeso(linha.peso);
            const casas = (linha.peso.trim().replace(',', '.').split('.')[1] ?? '').length;
            if (!Number.isFinite(valor) || valor <= 0 || valor > MAX_PESO || casas > 2) {
                return `Peso inválido em ${rotulo(linha.caracteristicaid)}: use um número maior que zero e até ${MAX_PESO}, com até duas casas.`;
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
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'perfil_social_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao.trim(),
            arquivado,
            caracteristicas: linhas.map((linha) => ({ caracteristicaid: linha.caracteristicaid, peso: linha.peso.trim() })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro(r.error);
            return;
        }
        aoSalvo('Perfil social salvo.');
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
        caracteristicaNova = 0;
        erro = '';
        await proximoCodigo();
    }
</script>

{#snippet icone()}<UserCircleOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <CadastroModerno idTitulo="gs-ps-titulo"
            titulo={registro ? `Editar perfil social: ${codigo}` : 'Novo perfil social'}
            raiz="Perfil social" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: `${linhas.length} característica(s)`, tom: linhas.length >= MIN_CARACTERISTICAS ? 'sucesso' : 'aviso' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            quadros={[{ titulo: 'Características sociais e pesos', conteudo: quadroCaracteristicas }]}
            indicadores={[
                { rotulo: 'Características', texto: String(linhas.length) },
                { rotulo: 'Soma dos pesos', texto: totalPesos.toLocaleString('pt-BR', { maximumFractionDigits: 2 }) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <CampoTitulo id="gs-ps-titulo-campo" bind:valor={codigo} prefixo="Perfil_social_" ajuda={false} />
                <label class="sys-label" for="gs-ps-sigla">Sigla</label>
                <input id="gs-ps-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-ps-descricao">Descrição</label>
                <textarea id="gs-ps-descricao" class="sys-area-texto" rows="4" bind:value={descricao}
                    placeholder="Ex.: predominância de liderança, iniciativa e comunicação"></textarea>
                <CampoArquivado id="gs-ps-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

{#snippet quadroCaracteristicas()}
    <p class="sys-muted gs-ps-nota">
        As características que definem o perfil. O peso diz quanto cada característica conta; a parte é o peso sobre a
        soma. Arquétipos hipotéticos, a validar: o cadastro não atribui perfil a ninguém.
    </p>
    {#if linhas.length === 0}
        <p class="sys-vazio">Nenhuma característica escolhida. Acrescente ao menos {MIN_CARACTERISTICAS}.</p>
    {:else}
        <ul class="gs-ps-lista" aria-label="Características sociais do perfil">
            {#each linhas as linha (linha.caracteristicaid)}
                {@const item = porId.get(linha.caracteristicaid)}
                <li class="gs-ps-item">
                    <span class="gs-ps-nome">
                        {rotulo(linha.caracteristicaid)}
                        {#if item?.arquivado}
                            <Selo tom="neutro" tamanho="sm">arquivada</Selo>
                        {/if}
                    </span>
                    <label class="gs-ps-peso">
                        <span class="sr-only">Peso de {rotulo(linha.caracteristicaid)}</span>
                        <input class="sys-campo" type="text" inputmode="decimal" bind:value={linha.peso}
                            aria-label={`Peso de ${rotulo(linha.caracteristicaid)}`} />
                    </label>
                    <span class="gs-ps-parte" aria-label="Parte no total">{parte(linha)}</span>
                    <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs"
                        aria-label={`Remover ${rotulo(linha.caracteristicaid)}`} onclick={() => remover(linha.caracteristicaid)}>
                        <TrashBinOutline />
                    </button>
                </li>
            {/each}
        </ul>
    {/if}
    <div class="gs-ps-acrescentar">
        <label class="sys-label" for="gs-ps-caracteristica-nova">Acrescentar característica</label>
        <div class="gs-ps-acrescentar-linha">
            <select id="gs-ps-caracteristica-nova" class="sys-selecao" bind:value={caracteristicaNova}>
                <option value={0}>Escolha uma característica social ativa…</option>
                {#each disponiveis as opcao (opcao.id)}
                    <option value={opcao.id}>{opcao.sigla ? `${opcao.sigla} — ${opcao.title}` : opcao.title}</option>
                {/each}
            </select>
            <button type="button" class="sys-botao sys-botao-contorno" disabled={caracteristicaNova <= 0} onclick={acrescentar}>
                Acrescentar
            </button>
        </div>
        {#if gravadas.size > 0 && linhas.some((linha) => porId.get(linha.caracteristicaid)?.arquivado)}
            <p class="sys-muted gs-ps-nota">Características arquivadas ficam enquanto estiverem na lista; removidas, não voltam.</p>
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
    titulo="Salvar perfil social"
    mensagem={`Salvar "${codigo.trim() || 'Perfil_social_ (próximo número)'}" com ${linhas.length} característica(s)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-ps-nota {
        margin: 0 0 0.6rem;
        font-size: 0.85rem;
    }
    .gs-ps-lista {
        display: grid;
        gap: 0.4rem;
        margin: 0 0 0.9rem;
        padding: 0;
        list-style: none;
    }
    .gs-ps-item {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 6rem 4rem auto;
        gap: 0.5rem;
        align-items: center;
        padding: 0.4rem 0.6rem;
        border: 1px solid var(--color-base-300);
        border-left: 3px solid var(--sys-brand);
        background: var(--sys-superficie);
    }
    .gs-ps-nome {
        display: inline-flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        align-items: center;
        min-width: 0;
    }
    .gs-ps-parte {
        text-align: right;
        font-variant-numeric: tabular-nums;
        color: var(--sys-muted);
    }
    .gs-ps-acrescentar-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
    }
    .gs-ps-acrescentar-linha select {
        flex: 1 1 16rem;
        min-width: 0;
    }
    @media (max-width: 600px) {
        .gs-ps-item {
            grid-template-columns: minmax(0, 1fr) 5rem auto;
        }
        .gs-ps-parte {
            display: none;
        }
    }
</style>
