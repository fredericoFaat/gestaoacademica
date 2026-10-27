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
                <select id="gs-acesso-tipo" class="sys-select" required aria-label="Tipo de informe"
                    bind:value={tipoid}>
                    <option value={0}>Selecione o tipo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.name} · {tipo.code}</option>
                    {/each}
                </select>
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

