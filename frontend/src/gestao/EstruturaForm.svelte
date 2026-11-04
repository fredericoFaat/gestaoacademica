<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaAcoes from './ListaAcoes.svelte';
    import ListaOcupacoes from './ListaOcupacoes.svelte';
    import ListaSetores from './ListaSetores.svelte';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import type { DadosDetalhe, ItemEstrutura, RegistroEstrutura } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    // O passo fica no App (bindable) e define a etapa do formulário e a lista.
    let {
        config,
        aoSalvo,
        passo = $bindable('setor'),
        registro = null,
        aoCancelar = undefined,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        passo?: Passo;
        registro?: RegistroEstrutura | null;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida da etapa. */
        aoErro: (mensagem: string) => void;
        aoEditar: (item: ItemEstrutura) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    // Setor, ocupação e ação têm a mesma forma: título e descrição; a sigla é
    // opcional só no setor (ocupação e ação não pedem sigla). O contexto
    // ocupacional tem tela própria, mas continua sendo passo do mesmo fluxo.
    type Item = 'setor' | 'ocupacao' | 'acao';
    // Passo ativo da estrutura. As etapas e a navegação ficam no App.
    export type Passo = Item | 'contexto';

    // Este formulário só é montado nos passos com a forma simples.
    let item = $derived<Item>(passo as Item);
    const prefixo: Record<Item, string> = { setor: 'Setor_', ocupacao: 'Ocupação_', acao: 'Ação_' };
    const rotulo: Record<Item, string> = { setor: 'Setor', ocupacao: 'Ocupação', acao: 'Ação' };
    // Ação é feminino: a mensagem é escrita por item para não sair "Ação salvo".
    const mensagemSalvo: Record<Item, string> = {
        setor: 'Setor salvo.',
        ocupacao: 'Ocupação salva.',
        acao: 'Ação salva.',
    };
    // Título e nome acessível da lista embutida de cada etapa.
    const tituloLista: Record<Item, string> = {
        setor: 'Setores cadastrados',
        ocupacao: 'Ocupações cadastradas',
        acao: 'Ações cadastradas',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do setor, com até 8 caracteres.
    let sigla = $state('');
    // Ocupação: certificações e perfis por competências (multiselect, opcionais).
    let certificacaoids = $state<number[]>([]);
    let perfilids = $state<number[]>([]);
    let certificacoes = $state<{ id: number; title: string }[]>([]);
    let perfis = $state<{ id: number; title: string }[]>([]);
    let opcoesCertificacoes = $derived(certificacoes.map((c) => ({ id: c.id, nome: c.title })));
    let opcoesPerfis = $derived(perfis.map((p) => ({ id: p.id, nome: p.title })));
    let erro = $state('');
    let salvando = $state(false);
    // Confirmação do Salvar (§8): o item só grava depois do aceite.
    let confirmacaoItem = $state(false);

    // A ação é o único item com código editável: nasce automático (Ação_ + 4
    // números), mas o cadastro pode trocá-lo depois. Setor e ocupação continuam
    // com o código automático somente leitura.
    // Setor, ocupação e ação são identificados pelo código: nenhuma etapa pede
    // nome nem descrição.

    /**
     * Abre a confirmação do item antes de gravar.
     *
     * O Título é editado **dentro** do diálogo (`CodigoConfirmacao`), então a tela
     * não pode barrar o envio com o código vazio: isso fecharia o único lugar onde
     * o campo aparece. Sem código o serviço gera o próximo da etapa (§6), e o que
     * o usuário digitar no diálogo vale na gravação.
     */
    function pedirConfirmacaoItem(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        confirmacaoItem = true;
    }

    /** Cancelar volta ao cadastro novo sem manter os campos do registro editado. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        certificacaoids = [];
        perfilids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    onMount(() => {
        void atualizarCodigo();
        void carregarRelacoes();
    });

    /**
     * Opções das relações da ocupação (certificações e perfis por competências).
     *
     * As listas são carregadas uma vez: as outras etapas não as usam, mas a troca de
     * etapa no drawer não precisa de nova consulta.
     */
    async function carregarRelacoes(): Promise<void> {
        const [listaEspecialidades, listaCompetencias] = await Promise.all([
            operationApi<{ certificacoes: { id: number; title: string }[] }>(
                config.apiUrl, config.sesskey, 'especialidade_listar',
            ),
            operationApi<{ perfis: { id: number; title: string }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            ),
        ]);
        if (listaEspecialidades.ok) {
            certificacoes = listaEspecialidades.certificacoes;
        }
        if (listaCompetencias.ok) {
            perfis = listaCompetencias.perfis;
        }
    }

    // O mesmo efeito trata entrada/saída de edição e troca de passo. Sem o
    // 'passoAnterior', limpar o registro depois de salvar apagaria o formulário
    // antes de o usuário ver a confirmação.
    let passoAnterior = $state<Passo | null>(null);
    $effect(() => {
        const atual = passo;
        const r = registro;
        if (r && r.entidade === atual) {
            nome = r.item.name;
            // O código do registro em edição não pode ser trocado pelo próximo da etapa.
            geracaoCodigo++;
            codigo = r.item.title;
            sigla = r.item.sigla ?? '';
            certificacaoids = [...(r.item.certificacaoids ?? [])];
            perfilids = [...(r.item.perfilids ?? [])];
            erro = '';
        } else if (passoAnterior !== atual) {
            nome = '';
            sigla = '';
            certificacaoids = [];
            perfilids = [];
            erro = '';
            void atualizarCodigo();
        }
        passoAnterior = atual;
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do item ativo, gerado no servidor. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'estrutura_proximo_codigo', { entidade: item });
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    async function salvar(): Promise<void> {
        erro = '';
        salvando = true;
        const dados: Record<string, unknown> = {
            entidade: item,
            name: nome,
            title: codigo,
            sigla,
        };
        if (item === 'ocupacao') {
            dados.certificacaoids = certificacaoids;
            dados.perfilids = perfilids;
        }
        if (registro?.entidade === item) {
            dados.id = registro.item.id;
        }
        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(mensagemSalvo[item]);
        versaoListas++;
        nome = '';
        sigla = '';
        certificacaoids = [];
        perfilids = [];
        void atualizarCodigo();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro?.entidade === item ? `Editar: ${rotulo[item]}` : `${rotulo[item]}`}</h3>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacaoItem}>
        {#if item === 'setor'}
            <label class="sys-label" for="est-sigla">Sigla</label>
            <input id="est-sigla" class="sys-campo" type="text" maxlength="8"
                bind:value={sigla} placeholder="Até 8 caracteres" />
        {/if}

        {#if item === 'ocupacao'}
            <MultiSelect rotulo="Certificações (opcional)" opcoes={opcoesCertificacoes}
                bind:selecionados={certificacaoids} textoVazio="Nenhuma certificação cadastrada." />
            <MultiSelect rotulo="Perfis por competências (opcional)" opcoes={opcoesPerfis}
                bind:selecionados={perfilids} textoVazio="Nenhum perfil por competências cadastrado." />
        {/if}

        <div class="gs-rodape">
            {#if registro?.entidade === item}
                <button type="button" class="sys-botao sys-botao-contorno" onclick={cancelar}>Cancelar</button>
            {/if}
            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>Salvar</button>
        </div>
    </form>

    <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
         do próprio formulário, com exportação, edição, detalhe e exclusão. -->
    <section class="gs-cadastrados-embutidos" aria-label={tituloLista[item]}>
        <hr class="gs-divisor" />
        <h4 class="gs-passo-subtitulo">{tituloLista[item]}</h4>
        {#if item === 'setor'}
            <ListaSetores {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        {:else if item === 'ocupacao'}
            <ListaOcupacoes {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        {:else}
            <ListaAcoes {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        {/if}
    </section>
</div>

<DialogoConfirmacao
    aberto={confirmacaoItem}
    titulo={registro?.entidade === item ? 'Salvar alterações' : 'Salvar cadastro'}
    mensagem={registro?.entidade === item
        ? `Confirmar as alterações em "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoItem = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoItem = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="est-codigo-confirmacao" bind:valor={codigo}
            ajuda={codigo.trim() === ''
                ? `Preencha o Título ou deixe em branco para gerar ${prefixo[item]} + 4 números.`
                : `Gerado automaticamente como ${prefixo[item]} + 4 números; pode ser editado.`} />
    {/snippet}
</DialogoConfirmacao>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
    }
</style>
