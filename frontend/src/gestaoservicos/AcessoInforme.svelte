<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { TarefaEnquete } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import IconeInforme from '../lib/IconeInforme.svelte';

    type TipoInforme = { id: number; name: string; code: string; tarefas: TarefaEnquete[] };

    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: recarrega as listas e mostra o toast. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let tipos = $state<TipoInforme[]>([]);
    let codigo = $state('');
    let tipoid = $state(0);
    let descricao = $state('');
    // Anexo: o SeletorAnexo (§6) guarda o arquivo e devolve o rascunho para a gravação.
    let seletorAnexo: ReturnType<typeof SeletorAnexo> | undefined = $state();
    let draftitemid = $state(0);
    let enviandoAnexo = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Tipos disponíveis e, para o novo registro, o código IFME gerado pelo servidor. */
    onMount(async () => {
        const [t, c] = await Promise.all([
            operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey, 'informe_tipo_listar'),
            operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' }),
        ]);
        carregando = false;
        if (!t.ok) {
            erro = t.error;
        } else {
            tipos = t.tipos;
        }
        if (c.ok) codigo = c.codigo;
    });

    /** Valida o essencial (tipo e descrição) e abre a confirmação de gravação (§8/§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!tipoid) {
            erro = 'Escolha o tipo do informe.';
            return;
        }
        if (!descricao.trim()) {
            erro = 'Descreva o informe antes de enviar.';
            return;
        }
        confirmar = true;
    }

    /** Grava o informe: o backend copia o fluxo do tipo e entrega a primeira análise (§11). */
    async function enviar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_salvar', {
            id: 0,
            code: codigo.trim(),
            tipoid,
            description: descricao,
            draftitemid,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Informe encaminhado para a primeira análise do tipo.');
        await reiniciar();
    }

    /** Deixa o formulário pronto para o próximo envio, com o código novo. */
    async function reiniciar(): Promise<void> {
        descricao = '';
        seletorAnexo?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'informe_proximo_codigo', { campo: 'informe' });
        if (c.ok) codigo = c.codigo;
    }

    /** Limpar: zera o preenchimento e volta a escolher o tipo. */
    function limpar(): void {
        erro = '';
        tipoid = 0;
        descricao = '';
        seletorAnexo?.limpar();
    }
</script>

<!-- Formulário alternativo de envio: escolhe o tipo, descreve, anexa e encaminha
     ao fluxo do tipo com o mesmo contrato de informe_salvar (AGENTS.md §8, §11 e §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true"><IconeInforme /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar informe</h3>
            <p class="sys-muted">Solicite um serviço ou encaminhe um informe de forma rápida e simples.</p>
        </div>
        <ul class="gs-acesso-selos" aria-label="Vantagens do envio">
            <li>Rápido</li>
            <li>Fácil</li>
            <li>Seguro</li>
        </ul>
    </header>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0}
        <p class="sys-vazio">
            Nenhum tipo de informe cadastrado. Cadastre um tipo na etapa <strong>Tipo de informe</strong> para poder
            encaminhar um informe.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Tipo de informe
                </legend>
                <p class="sys-muted">Escolha o tipo que descreve o seu pedido: ele define quem analisa e arquiva.</p>
                <div class="gs-acesso-tipos" role="radiogroup" aria-label="Tipo de informe">
                    {#each tipos as tipo (tipo.id)}
                        <button type="button" class="gs-acesso-tipo" role="radio"
                            aria-checked={tipoid === tipo.id}
                            class:gs-acesso-tipo-ativo={tipoid === tipo.id}
                            onclick={() => (tipoid = tipo.id)}>
                            <span class="gs-acesso-tipo-nome">{tipo.name}</span>
                            <span class="gs-acesso-tipo-codigo">{tipo.code}</span>
                            {#if tipoid === tipo.id}
                                <span class="gs-acesso-selo">Selecionado</span>
                            {/if}
                        </button>
                    {/each}
                </div>
                {#if tipoSelecionado}
                    <div class="gs-acesso-fluxo">
                        <p class="gs-acesso-fluxo-titulo">Fluxo do tipo “{tipoSelecionado.name}”</p>
                        <ol class="gs-acesso-fluxo-lista">
                            {#each tipoSelecionado.tarefas as tarefa, indice (indice)}
                                <li>
                                    {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    — {tarefa.usuario ?? 'responsável não informado'}
                                </li>
                            {/each}
                        </ol>
                        <p class="sys-muted">
                            O informe entra na caixa de entrada do responsável pela primeira análise e segue a ordem
                            das tarefas até o arquivamento.
                        </p>
                    </div>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Informações do informe
                </legend>
                <label class="sys-label" for="gs-acesso-descricao">Descrição</label>
                <textarea id="gs-acesso-descricao" class="sys-textarea" rows="5" required
                    placeholder="Descreva o motivo, os detalhes e, se precisar, os prazos e as observações."
                    bind:value={descricao}></textarea>
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Arquivos (opcional)
                </legend>
                <SeletorAnexo {config} bind:this={seletorAnexo} bind:draftitemid bind:enviando={enviandoAnexo}
                    rotulo="Anexo (opcional, até 10 MB)"
                    dica="PDF, DOC, DOCX, ODT, JPG ou PNG. O informe pode ser encaminhado sem anexo."
                    aoErro={(mensagem) => (erro = mensagem)} aoEscolher={() => (erro = '')} />
            </fieldset>

            <p class="gs-acesso-codigo">
                Código do registro: <strong>{codigo || '—'}</strong>
                <span class="sys-muted">gerado automaticamente (IFME + 4 números)</span>
            </p>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-btn sys-btn-outline" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando || enviandoAnexo}
                    aria-busy={salvando}>
                    Enviar informe
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Enviar informe"
    mensagem={`Registrar o informe "${codigo.trim()}" do tipo "${tipoSelecionado?.name ?? ''}" e encaminhá-lo à primeira análise? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Enviar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-acesso {
        display: grid;
        gap: 1rem;
    }
    .gs-acesso-hero {
        display: flex;
        align-items: center;
        gap: 1rem;
        padding: 1.25rem;
        background: var(--sys-fundo-subtil);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
    }
    .gs-acesso-icone {
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        width: 3.5rem;
        height: 3.5rem;
        border-radius: 50%;
        background: var(--sys-dark);
        color: var(--color-primary-content);
    }
    .gs-acesso-icone :global(svg) {
        width: 1.6rem;
        height: 1.6rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .gs-acesso-chamada h3 {
        margin: 0;
        font-size: 1.25rem;
        font-weight: 700;
        color: var(--sys-texto);
    }
    .gs-acesso-chamada p {
        margin: 0.2rem 0 0;
    }
    .gs-acesso-selos {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem;
        margin: 0 0 0 auto;
        padding: 0;
        list-style: none;
    }
    .gs-acesso-selos li {
        padding: 0.2rem 0.65rem;
        border-radius: 999px;
        background: var(--color-base-200);
        color: var(--sys-brand-darker);
        font-size: 0.75rem;
        font-weight: 650;
    }
    .gs-acesso-form {
        display: grid;
        gap: 1rem;
    }
    .gs-acesso-bloco {
        display: grid;
        gap: 0.5rem;
        margin: 0;
        padding: 1rem;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio-card);
        background: var(--sys-superficie);
    }
    .gs-acesso-legenda {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        padding: 0 0.35rem;
        font-weight: 650;
        color: var(--sys-texto);
    }
    .gs-acesso-numero {
        display: grid;
        place-items: center;
        width: 1.75rem;
        height: 1.75rem;
        border-radius: 50%;
        background: var(--sys-dark);
        color: var(--color-primary-content);
        font-size: 0.8125rem;
        font-weight: 700;
    }
    .gs-acesso-tipos {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
        gap: 0.6rem;
    }
    .gs-acesso-tipo {
        display: grid;
        justify-items: start;
        gap: 0.2rem;
        padding: 0.75rem 0.9rem;
        text-align: left;
        background: var(--sys-superficie);
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        cursor: pointer;
        transition: border-color 0.15s ease;
    }
    .gs-acesso-tipo:hover,
    .gs-acesso-tipo:focus-visible {
        border-color: var(--sys-acento);
    }
    .gs-acesso-tipo-ativo {
        border-color: var(--sys-brand);
        background: var(--color-base-200);
    }
    .gs-acesso-tipo-nome {
        font-weight: 650;
        color: var(--sys-texto);
    }
    .gs-acesso-tipo-codigo {
        font-size: 0.8125rem;
        color: var(--sys-muted);
    }
    .gs-acesso-selo {
        margin-top: 0.2rem;
        padding: 0.1rem 0.55rem;
        border-radius: 999px;
        background: var(--sys-dark);
        color: var(--color-primary-content);
        font-size: 0.7rem;
        font-weight: 650;
    }
    .gs-acesso-fluxo {
        display: grid;
        gap: 0.3rem;
        margin-top: 0.25rem;
        padding: 0.75rem;
        background: var(--sys-fundo-subtil);
        border-radius: var(--sys-raio);
    }
    .gs-acesso-fluxo-titulo {
        margin: 0;
        font-weight: 650;
        color: var(--sys-texto);
    }
    .gs-acesso-fluxo-lista {
        margin: 0;
        padding-left: 1.2rem;
        font-size: 0.875rem;
    }
    .gs-acesso-codigo {
        margin: 0;
        font-size: 0.875rem;
    }
    .gs-acesso-acoes {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
    @media (max-width: 600px) {
        .gs-acesso-hero {
            flex-wrap: wrap;
        }
        .gs-acesso-selos {
            margin-left: 0;
        }
    }
</style>
