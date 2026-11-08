<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import type { OpcaoVinculo, RegistroProjeto } from './types';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, FileDocOutline } from 'flowbite-svelte-icons';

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
    let descricao = $state('');
    let sigla = $state('');
    /** Regra de frequência em instruções: referência em % (0 = sem regra). */
    let frequencia = $state('');
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);
    let curriculos = $state<OpcaoVinculo[]>([]);
    let perfis = $state<OpcaoVinculo[]>([]);
    let curriculoid = $state(0);
    let perfilid = $state(0);

    let editando = $derived(registro !== null);

    onMount(async () => {
        // O currículo e o perfil são as opções que o vínculo do curso herda.
        const lista = await operationApi<{
            projetos: RegistroProjeto[];
            curriculos: OpcaoVinculo[];
            perfis: OpcaoVinculo[];
        }>(config.apiUrl, config.sesskey, 'projeto_listar');
        if (!lista.ok) {
            erro = lista.error;
            carregando = false;
            return;
        }
        curriculos = lista.curriculos ?? [];
        perfis = lista.perfis ?? [];
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            sigla = registro.sigla ?? '';
            frequencia = registro.frequencia > 0 ? String(registro.frequencia) : '';
            curriculoid = registro.curriculoid ?? 0;
            perfilid = registro.perfilid ?? 0;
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
        if (!curriculoid) {
            erro = 'Selecione o currículo do projeto pedagógico.';
            return;
        }
        if (!perfilid) {
            erro = 'Selecione o perfil por competências do projeto pedagógico.';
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
            description: descricao.trim(),
            sigla: sigla.trim(),
            frequencia: textoFrequencia === '' ? 0 : Number(textoFrequencia),
            curriculoid,
            perfilid,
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
            descricao = '';
            sigla = '';
            frequencia = '';
            curriculoid = 0;
            perfilid = 0;
            await atualizarCodigo();
        }
    }

    /** Limpa a etapa e volta ao cadastro novo. */
    function limpar(): void {
        codigo = '';
        descricao = '';
        sigla = '';
        frequencia = '';
        curriculoid = 0;
        perfilid = 0;
        erro = '';
        void atualizarCodigo();
    }

    /** Cancela a edição: limpa a etapa e devolve o controle ao App. */
    function cancelar(): void {
        limpar();
        aoCancelar?.();
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><FileDocOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="ppr-titulo">
                {editando ? `Editar ${ROTULO.toLowerCase()}` : `Novo ${ROTULO.toLowerCase()}`}
            </h3>
            <p class="sys-muted">
                Identifique o projeto pedagógico, escolha o currículo e o perfil por competências
                que o curso herda e, se quiser, defina a regra de frequência usada nos alertas da Caixa.
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="ppr-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Identificação
                </legend>
                <p class="sys-muted">O Título é gerado automaticamente e pode ser ajustado na confirmação.</p>

                <label class="sys-label" for="ppr-sigla">Sigla</label>
                <input id="ppr-sigla" class="sys-campo" type="text" maxlength="8" bind:value={sigla} />
                <p class="sys-muted">Opcional, até 8 caracteres.</p>

                <label class="sys-label" for="ppr-descricao">Descrição</label>
                <textarea id="ppr-descricao" class="sys-area-texto" rows="4"
                    bind:value={descricao}></textarea>
                <p class="sys-muted">Opcional: informações complementares do projeto pedagógico.</p>
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Currículo e perfil por competências
                </legend>
                <p class="sys-muted">
                    O vínculo do curso herda estas escolhas: o currículo e o perfil por competências
                    não são escolhidos de novo no curso.
                </p>

                <label class="sys-label" for="ppr-curriculo">Currículo</label>
                <select id="ppr-curriculo" class="sys-selecao" required bind:value={curriculoid}>
                    <option value={0}>Selecione o currículo…</option>
                    {#each curriculos as curriculo (curriculo.id)}
                        <option value={curriculo.id}>{curriculo.title}</option>
                    {/each}
                </select>

                <label class="sys-label" for="ppr-perfil">Perfil por competências</label>
                <select id="ppr-perfil" class="sys-selecao" required bind:value={perfilid}>
                    <option value={0}>Selecione o perfil por competências…</option>
                    {#each perfis as perfil (perfil.id)}
                        <option value={perfil.id}>{perfil.title}</option>
                    {/each}
                </select>
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">3</span> Frequência em instruções
                </legend>
                <label class="sys-label" for="ppr-frequencia">Regra de frequência</label>
                <input id="ppr-frequencia" class="sys-campo" type="number" min="0" max="100"
                    step="1" inputmode="numeric" bind:value={frequencia} />
                <p class="sys-muted">
                    Percentual de presença de referência das unidades didáticas deste projeto.
                    O card Alertas da Caixa avisa os discentes que ficarem até 5 pontos acima
                    desse percentual. Vazio ou 0 desliga o alerta.
                </p>
            </fieldset>

            <div class="gs-acesso-acoes">
                {#if editando}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
    </div>
    </details>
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

