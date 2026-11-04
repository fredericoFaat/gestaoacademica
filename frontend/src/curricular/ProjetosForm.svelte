<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaProjetos from './ListaProjetos.svelte';
    import type { RegistroProjeto } from './types';
    import Alerta from '../lib/ui/Alerta.svelte';

    let {
        config,
        registro = null,
        versao = 0,
        aoSalvo,
        aoCancelar,
        aoEditar,
        aoDetalhar,
        aoErro,
    }: {
        config: ConfigApp;
        /** Registro em edição; nulo cria um novo. */
        registro?: RegistroProjeto | null;
        versao?: number;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        aoEditar: (registro: RegistroProjeto) => void;
        aoDetalhar: (registro: RegistroProjeto, gatilho: HTMLElement) => void;
        aoErro: (mensagem: string) => void;
    } = $props();

    const PREFIXO = 'Projeto_';
    const ROTULO = 'Projeto pedagógico de curso';

    let codigo = $state('');
    let sigla = $state('');
    /** Regra de frequência em instruções: referência em % (0 = sem regra). */
    let frequencia = $state('');
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro !== null);

    onMount(async () => {
        if (registro) {
            codigo = registro.title;
            sigla = registro.sigla ?? '';
            frequencia = registro.frequencia > 0 ? String(registro.frequencia) : '';
            carregando = false;
            return;
        }
        await atualizarCodigo();
        carregando = false;
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do projeto (Projeto_ + 4 números crescentes). */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'projeto_proximo_codigo',
        );
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /**
     * O `<input type="number">` entrega número ao estado depois da digitação,
     * então o valor é normalizado para texto antes de validar e montar o payload.
     */
    function frequenciaTexto(): string {
        return String(frequencia ?? '').trim();
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (!codigo.trim()) {
            erro = 'Preencha o título.';
            return;
        }
        const textoFrequencia = frequenciaTexto();
        // Só números: o campo é a referência percentual, sem sinal e sem vírgula.
        if (textoFrequencia !== '' && !/^\d{1,3}$/.test(textoFrequencia)) {
            erro = 'A regra de frequência deve ser um número inteiro entre 0 e 100.';
            return;
        }
        if (Number(textoFrequencia || 0) > 100) {
            erro = 'A regra de frequência deve ser um número inteiro entre 0 e 100.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe o código e valida os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const textoFrequencia = frequenciaTexto();
        const dados: Record<string, unknown> = {
            title: codigo.trim(),
            sigla: sigla.trim(),
            frequencia: textoFrequencia === '' ? 0 : Number(textoFrequencia),
        };
        if (registro) {
            dados.id = registro.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'projeto_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            sigla = '';
            frequencia = '';
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        codigo = '';
        sigla = '';
        frequencia = '';
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{editando ? `Editar: ${ROTULO}` : `${ROTULO}`}</h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="ppr-sigla">Sigla</label>
            <input id="ppr-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla} />
            <p class="sys-muted">Opcional, até 8 caracteres.</p>

            <label class="sys-label" for="ppr-frequencia">Regra de frequência em instruções</label>
            <input id="ppr-frequencia" class="sys-campo" type="number" min="0" max="100"
                step="1" inputmode="numeric" bind:value={frequencia} />
            <p class="sys-muted">
                Percentual de presença de referência das unidades didáticas deste projeto.
                O card Alertas da Caixa avisa os discentes que ficarem até 5 pontos acima
                desse percentual. Vazio ou 0 desliga o alerta.
            </p>

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}

    {#if !carregando}
        <section class="gs-cadastrados-embutidos" aria-label="Projetos pedagógicos cadastrados">
            <h4 class="gs-passo-subtitulo">Projetos pedagógicos cadastrados</h4>
            <ListaProjetos {config} {versao} aoEditar={aoEditar} aoErro={aoErro}
                aoSucesso={aoSalvo} aoDetalhar={aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? 'Confirmar as alterações? A gravação será registrada no histórico de auditoria.'
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()}? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="ppr-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${PREFIXO} + 4 números.`} />
    {/snippet}
</DialogoConfirmacao>

