<script lang="ts">
    /**
     * Etapa Modalidade de informe do fluxo de informes (§11).
     *
     * A modalidade define a **modalidade de fluxo** (a fila de tarefas do informe) e os
     * **campos do informe** que o formulário reproduz. Cada campo escolhe o tipo,
     * como na modalidade de enquete: `texto` (textarea) ou `input` (linha única). Os
     * campos são copiados para o informe no encaminhamento (snapshot), então
     * editar a modalidade depois não muda os informes já enviados.
     *
     * As modalidades já cadastradas ficam na seção **Cadastrados** do drawer, com
     * exportação, edição e exclusão.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeInforme, TarefaEnquete, TipoCampoInforme } from '../lib/types';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import { ChevronDownOutline, FilePenOutline } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';

    type TipoInforme = { id: number; name: string; title: string; tarefas: TarefaEnquete[] };
    type CampoNovo = { nome: string; tipo: TipoCampoInforme };

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Modalidade em edição carregado pela lista; nulo cria um novo. */
        registro?: ModalidadeInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição vindos da lista embutida de modalidades cadastradas. */
        aoErro: (mensagem: string) => void;
        aoEditar: (modalidade: ModalidadeInforme) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir uma modalidade.
    let versaoModalidades = $state(0);

    /** Tipos de campo oferecidos na linha, na ordem do seletor. */
    const TIPOS: { valor: TipoCampoInforme; rotulo: string }[] = [
        { valor: 'texto', rotulo: 'Texto (textarea)' },
        { valor: 'input', rotulo: 'Linha (input)' },
    ];

    let nome = $state('');
    let codigo = $state('');
    // Modalidade de fluxo da modalidade: define a fila de tarefas do informe que
    // usar a modalidade. Vazio ('' ) = nada escolhido: a escolha é obrigatória.
    let tipoid = $state<number | ''>('');
    let tipos = $state<TipoInforme[]>([]);
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Uma linha por campo do informe; a ordem da lista é a ordem do formulário.
    let campos = $state<CampoNovo[]>([{ nome: '', tipo: 'texto' }]);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    let tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);

    /** Carrega as modalidades de fluxo e, na criação, o próximo código MINF. */
    onMount(async () => {
        // A modalidade de informe só escolhe modalidade de fluxo da modalidade informe.
        const t = await operationApi<{ tipos: TipoInforme[] }>(config.apiUrl, config.sesskey,
            'fluxo_tipo_listar', { modalidade: 'informe' });
        if (t.ok) {
            tipos = t.tipos;
        } else {
            erro = t.error;
        }
        if (registro) {
            nome = registro.name;
            codigo = registro.title;
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            // Registro antigo sem modalidade de fluxo abre com o seletor vazio, e não
            // com um valor 0 que passaria pelo `required` do formulário.
            tipoid = (registro.tipoid ?? 0) > 0 ? Number(registro.tipoid) : '';
            campos = registro.areas.length
                ? registro.areas.map((area) => ({ nome: area.nome, tipo: area.tipo ?? 'texto' }))
                : [{ nome: '', tipo: 'texto' }];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = erro || c.error;
        }
    });

    function adicionarCampo(): void {
        campos = [...campos, { nome: '', tipo: 'texto' }];
    }

    function removerCampo(indice: number): void {
        campos = campos.filter((_, atual) => atual !== indice);
    }

    /** Valida código, modalidade de fluxo e campos antes da confirmação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!codigo.trim()) {
            erro = 'O título da modalidade de informe ainda não foi gerada. Atualize a página e tente de novo.';
            return;
        }
        if (!tipoid) {
            erro = 'Escolha a modalidade de fluxo.';
            return;
        }
        if (campos.some((campo) => campo.nome.trim() === '')) {
            erro = 'Preencha o nome de todos os campos do informe ou remova a linha em branco.';
            return;
        }
        confirmar = true;
    }

    /** Limpa os campos, mantendo a modalidade de fluxo escolhida. */
    async function limpar(): Promise<void> {
        nome = '';
        campos = [{ nome: '', tipo: 'texto' }];
        erro = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclusão na lista embutida: recarrega as modalidades e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoModalidades++;
        aoSalvo(mensagem);
    }

    /** Grava a modalidade; a API revalida a modalidade de fluxo e os campos. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = campos
            .map((campo) => ({ nome: campo.nome.trim(), tipo: campo.tipo }))
            .filter((campo) => campo.nome !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_texto_salvar', {
            id: registro?.id ?? 0,
            name: nome.trim(),
            // O formulário não pede descrição: ao editar, a já gravada é mantida.
            
            title: codigo.trim(),
            tipoid: tipoid === '' ? 0 : Number(tipoid),
            areas: lista,
            arquivado,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        versaoModalidades++;
        aoSalvo('Modalidade de informe salva.');
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo MINF para não tentar gravar o mesmo código de novo. A modalidade de fluxo
        // fica escolhida, porque é comum cadastrar várias modalidades para o mesmo fluxo.
        nome = '';
        arquivado = false;
        campos = [{ nome: '', tipo: 'texto' }];
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidadetexto' });
        codigo = c.ok ? c.codigo : '';
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><FilePenOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-im-titulo">{registro ? 'Editar modalidade de informe' : 'Nova modalidade de informe'}</h3>
            <p class="sys-muted">
                {registro ? 'Ajuste a modalidade de fluxo e os campos do informe.' : 'Defina o fluxo e os campos que o formulário do informe vai reproduzir.'}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>Editando:</strong> as alterações substituem o registro atual.
        </Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-acesso-form" aria-labelledby="gs-im-titulo" onsubmit={pedirConfirmacao}>
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade de fluxo
                </legend>
                <p class="sys-muted">
                    A modalidade de fluxo define quem analisa e arquiva: o informe que usar esta modalidade entra na fila dele.
                    No informe encaminhado o fluxo não muda — editar a modalidade depois vale só para os próximos.
                </p>
                <label class="sys-label" for="gs-im-tipo">
                    Modalidade de fluxo <span class="sys-muted">(obrigatória)</span>
                </label>
                <select id="gs-im-tipo" class="sys-selecao" required aria-required="true" bind:value={tipoid}>
                    <option value="" disabled>Selecione a modalidade…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.title}</option>
                    {/each}
                </select>
                {#if tipos.length === 0}
                    <p class="sys-muted">
                        Nenhuma modalidade de fluxo cadastrada. Cadastre uma em
                        <strong>Modalidade de fluxo, check-list, legenda e ações</strong> para poder salvar a modalidade.
                    </p>
                {:else if !tipoid}
                    <p class="sys-muted">Escolha a modalidade de fluxo para habilitar o salvamento.</p>
                {/if}
                {#if tipoSelecionado && tipoSelecionado.tarefas.length}
                    <FluxoTipo tarefas={tipoSelecionado.tarefas}
                        rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.title}”`} />
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Campos do informe
                </legend>
                <p class="sys-muted">
                    Cada campo vira uma pergunta do formulário do informe, na ordem abaixo. O tipo escolhe como ele
                    aparece: <strong>Texto</strong> abre uma caixa de várias linhas (textarea) e <strong>Linha</strong>
                    abre um campo de uma linha (input).
                </p>
                {#each campos as campo, indice (indice)}
                    <div class="gs-item-linha">
                        <span class="sys-muted gs-item-numero">{indice + 1}.</span>
                        <input class="sys-campo gs-item-campo" type="text" required maxlength="100"
                            placeholder="Nome do campo do informe"
                            aria-label={`Nome do campo do informe ${indice + 1}`} bind:value={campos[indice].nome} />
                        <select class="sys-selecao gs-item-tipo"
                            aria-label={`Tipo do campo ${indice + 1}`} bind:value={campos[indice].tipo}>
                            {#each TIPOS as tipo (tipo.valor)}
                                <option value={tipo.valor}>{tipo.rotulo}</option>
                            {/each}
                        </select>
                        <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                            disabled={campos.length <= 1} onclick={() => removerCampo(indice)}>
                            Remover<span class="sr-only"> o campo {indice + 1}</span>
                        </button>
                    </div>
                {/each}
                <div class="gs-acesso-acoes">
                    <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionarCampo}>
                        Acrescentar campo do informe
                    </button>
                </div>
            </fieldset>

            <CampoArquivado id="gs-im-arquivado" bind:arquivado={arquivado} />

            <div class="gs-acesso-acoes">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
                {:else}
                    <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
                {/if}
                <button type="submit" class="sys-botao sys-botao-primario"
                    disabled={salvando || !tipoid} aria-busy={salvando}>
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
    titulo="Salvar modalidade de informe"
    mensagem={`Salvar a modalidade "${nome.trim()}" com ${campos.filter((campo) => campo.nome.trim() !== '').length} campo(s) do informe? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-im-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Modalidade_de_informe_ + 4 números." />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-item-linha {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        align-items: center;
    }
    .gs-item-numero {
        min-width: 1.5rem;
        text-align: right;
    }
    .gs-item-campo {
        flex: 1 1 12rem;
    }
    .gs-item-tipo {
        flex: 0 0 auto;
        width: auto;
    }
</style>
