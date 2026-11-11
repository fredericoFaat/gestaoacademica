<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { buscadorUsuarios } from '../lib/usuarios';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCadastrados from './ListaCadastrados.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import { ChevronDownOutline, UsersOutline } from 'flowbite-svelte-icons';
    import type {
        Coorte,
        DadosDetalhe,
        DetalheRegistro,
        Opcao,
        Registro,
        TipoCadastro,
        Usuario,
    } from '../lib/types';

    let {
        config,
        aoSalvo,
        aoCancelar = undefined,
        tipoAtivo = $bindable('grupo'),
        registro = null,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem?: string) => void;
        aoCancelar?: () => void;
        tipoAtivo?: TipoCadastro;
        registro?: Registro | null;
        /** Erro, edição e detalhe da lista embutida de cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: Registro) => void;
        aoDetalhar: (dados: DadosDetalhe, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um registro.
    let versaoListas = $state(0);

    // Busca remota de pessoas (§14): o seletor pede uma página por termo, em vez
    // de receber a base inteira. A URL/sessão são lidas na chamada (o `config`
    // chega como prop reativa).
    const buscarUsuarios = (termo: string): Promise<Opcao[]> =>
        buscadorUsuarios(config.apiUrl, config.sesskey)(termo);

    // Ao receber um registro para edição, busca o detalhe completo (com vínculos)
    // e preenche todos os campos, para salvar sem perder usuários, coortes, grupos ou turmas.
    $effect(() => {
        if (registro) {
            void carregarEdicao(registro);
        }
    });

    async function carregarEdicao(alvo: Registro): Promise<void> {
        const resposta = await operationApi<{ registro: DetalheRegistro }>(config.apiUrl, config.sesskey, 'detalhar', {
            tipo: tipoAtivo,
            id: alvo.id,
        });
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        const d = resposta.registro;
        idEditando = d.id;
        nome = d.name;
        // O código do registro em edição não pode ser trocado pelo próximo da etapa.
        geracaoCodigo++;
        codigo = d.title;
        descricao = d.description ?? '';
        arquivado = estaArquivado((d as { arquivado?: unknown }).arquivado);
        userids = d.userids ?? [];
        cohortids = d.cohortids ?? [];
        groupids = d.groupids ?? [];
        turmaids = d.turmaids ?? [];
        // Os usuários gravados são a verdade na edição: a carga reativa dos
        // vínculos não sobrescreve o que veio do registro.
        vinculosProcessados = chaveDosVinculos(d.groupids ?? [], d.turmaids ?? []);
    }

    /** Chave dos vínculos para não recarregar usuários quando nada mudou. */
    function chaveDosVinculos(grupos: number[], turmas: number[]): string {
        return `g:${grupos.join('-')}|t:${turmas.join('-')}`;
    }

    // As etapas ficam no shell do drawer (App); aqui só o rótulo do passo ativo.
    const rotulosTipo: Record<TipoCadastro, string> = {
        grupo: 'Grupo',
        turma: 'Turma',
        subturma: 'Subturma',
    };
    const prefixoCodigo: Record<TipoCadastro, string> = {
        grupo: 'Grupo',
        turma: 'Turma',
        subturma: 'Subturma',
    };
    // Título da lista embutida de cada tipo.
    const LISTA: Record<TipoCadastro, string> = {
        grupo: 'Grupos cadastrados',
        turma: 'Turmas cadastradas',
        subturma: 'Subturmas cadastradas',
    };
    // O Novo segue o desenho do Acesso de informe (§12): hero, blocos numerados
    // e ações no fim. Os rótulos variam com a etapa aberta no drawer.
    const TITULO: Record<TipoCadastro, string> = {
        grupo: 'Novo grupo',
        turma: 'Nova turma',
        subturma: 'Nova subturma',
    };
    const TITULO_EDICAO: Record<TipoCadastro, string> = {
        grupo: 'Editar grupo',
        turma: 'Editar turma',
        subturma: 'Editar subturma',
    };
    const AJUDA: Record<TipoCadastro, string> = {
        grupo: 'Organize as pessoas e as coortes que fazem parte do grupo.',
        turma: 'Cadastre a turma e vincule os grupos e as pessoas dela.',
        subturma: 'Cadastre a subturma e vincule as turmas e as pessoas dela.',
    };
    const BLOCO_DADOS: Record<TipoCadastro, string> = {
        grupo: 'Dados do grupo',
        turma: 'Dados da turma',
        subturma: 'Dados da subturma',
    };
    const BLOCO_PESSOAS: Record<TipoCadastro, string> = {
        grupo: 'Pessoas e coortes',
        turma: 'Grupos e pessoas',
        subturma: 'Turmas e pessoas',
    };
    const AJUDA_PESSOAS: Record<TipoCadastro, string> = {
        grupo: 'Escolha os usuários e as coortes do grupo.',
        turma: 'Escolha os grupos; os usuários deles são carregados e podem ser ajustados.',
        subturma: 'Escolha as turmas; os usuários delas são carregados e podem ser ajustados.',
    };

    let nome = $state('');
    let codigo = $state('');
    // Descrição opcional: fica no topo do formulário, como na modalidade de
    // competência. Grupo, turma e subturma não têm mais o campo Sigla (§16).
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);

    let usuarios = $state<Usuario[]>([]);
    let coortes = $state<Coorte[]>([]);
    let grupos = $state<Opcao[]>([]);
    let turmas = $state<Opcao[]>([]);

    let userids = $state<number[]>([]);
    let cohortids = $state<number[]>([]);
    let groupids = $state<number[]>([]);
    let turmaids = $state<number[]>([]);

    let erro = $state('');
    let salvando = $state(false);
    // Confirmação do Salvar (§8): o formulário não grava antes do aceite.
    let confirmacaoAberta = $state(false);
    // Id do registro em edição (0 = cadastro novo), preenchido pelo App via prop.
    let idEditando = $state(0);
    // A etapa é alterada no shell; aqui só reagimos à troca para atualizar o código.
    let tipoAnterior = $state(tipoAtivo);
    $effect(() => {
        if (tipoAtivo === tipoAnterior) return;
        tipoAnterior = tipoAtivo;
        erro = '';
        descricao = '';
        arquivado = false;
        void atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Recarrega o código automático do tipo ativo, somente leitura na tela. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const resposta = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'proximo_codigo', {
            tipo: tipoAtivo,
        });
        if (minha !== geracaoCodigo) return;
        if (resposta.ok) {
            codigo = resposta.codigo;
        } else {
            // Sem o número sugerido, o campo fica vazio e o erro impede salvar com código inválido.
            codigo = '';
            erro = resposta.error;
        }
    }

    /**
     * Recarrega os grupos e as turmas oferecidos nos vínculos.
     *
     * O formulário troca de etapa sem desmontar: sem esta recarga o grupo criado
     * agora não aparecia na seleção de grupos da turma (e a turma criada não
     * aparecia na subturma) até fechar e reabrir o drawer.
     */
    async function carregarVinculos(): Promise<void> {
        // O gestor devolve as linhas do banco (colunas name/code), então convertemos
        // para Opcao (id/nome) antes de entregar ao MultiSelect.
        const [g, t] = await Promise.all([
            operationApi<{ registros: { id: number; name: string; title: string }[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'grupo' }),
            operationApi<{ registros: { id: number; name: string; title: string }[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'turma' }),
        ]);
        // O rótulo do vínculo é o **Título** do cadastro: o id só aparece no CSV.
        // O id vira número porque o PHP o devolve como string e o vínculo guarda números.
        if (g.ok) grupos = g.registros.map((r) => ({ id: Number(r.id), nome: r.title || r.name }));
        if (t.ok) turmas = t.registros.map((r) => ({ id: Number(r.id), nome: r.title || r.name }));
    }

    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar'),
            operationApi<{ coortes: Coorte[] }>(config.apiUrl, config.sesskey, 'coortes'),
            carregarVinculos(),
        ]);
        if (u.ok) usuarios = u.usuarios;
        if (c.ok) coortes = c.coortes;
        await atualizarCodigo();
    });

    /**
     * Usuários da turma vêm dos grupos escolhidos; da subturma, das turmas.
     * A carga é reativa (sem botão): escolher o vínculo já traz os usuários.
     */
    async function carregarUsuariosDeVinculos(ids: number[], origem: 'grupo' | 'turma'): Promise<void> {
        if (ids.length === 0) {
            userids = [];
            return;
        }
        const r = await operationApi<{ userids: number[] }>(
            config.apiUrl,
            config.sesskey,
            origem === 'grupo' ? 'usuarios_grupos' : 'usuarios_turmas',
            { ids },
        );
        if (r.ok) {
            userids = r.userids;
        } else {
            erro = r.error;
        }
    }

    // Últimos vínculos já processados: evita recarregar ao abrir a edição e
    // quando o efeito roda de novo sem mudança real.
    let vinculosProcessados = $state('');

    // Formulário reativo: mudar os grupos (turma) ou as turmas (subturma)
    // recarrega os usuários da própria seleção.
    $effect(() => {
        if (tipoAtivo === 'grupo') return;
        const chave = chaveDosVinculos(groupids, turmaids);
        if (chave === vinculosProcessados) return;
        vinculosProcessados = chave;
        if (tipoAtivo === 'turma') {
            void carregarUsuariosDeVinculos(groupids, 'grupo');
        } else {
            void carregarUsuariosDeVinculos(turmaids, 'turma');
        }
    });

    /** O Salvar abre a confirmação; a gravação só acontece depois do aceite (§8). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        confirmacaoAberta = true;
    }

    async function salvar(): Promise<void> {
        erro = '';
        salvando = true;

        const base = { name: nome, title: codigo, description: descricao.trim(), arquivado, tipo: tipoAtivo, id: idEditando };
        let payload: Record<string, unknown>;
        if (tipoAtivo === 'grupo') {
            payload = { ...base, userids, cohortids };
        } else if (tipoAtivo === 'turma') {
            payload = { ...base, groupids, userids };
        } else {
            payload = { ...base, turmaids, userids };
        }

        const resposta = await operationApi(config.apiUrl, config.sesskey, 'salvar', payload);
        salvando = false;
        if (!resposta.ok) {
            erro = resposta.error;
            return;
        }
        aoSalvo();
        versaoListas++;
        // O cadastro recém-criado precisa entrar na seleção da próxima etapa.
        await carregarVinculos();
        limpar();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }

    function limpar(): void {
        idEditando = 0;
        nome = '';
        descricao = '';
        arquivado = false;
        userids = [];
        cohortids = [];
        groupids = [];
        turmaids = [];
        void atualizarCodigo();
    }
</script>

<div class="gs-acesso">
    <details class="sys-cartao gs-novo-card" open>
    <summary class="gs-acesso-hero gs-novo-resumo">
        <span class="gs-acesso-icone" aria-hidden="true"><UsersOutline /></span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-cad-titulo">
                {registro ? TITULO_EDICAO[tipoAtivo] : TITULO[tipoAtivo]}
            </h3>
            <p class="sys-muted">
                {#if registro}
                    Ajuste os dados de “{registro.name || registro.title}”.
                {:else}
                    {AJUDA[tipoAtivo]}
                {/if}
            </p>
        </div>
        <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
    </summary>

    <div class="sys-cartao-corpo gs-novo-corpo">
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo, e o Salvar substitui
             o cadastro: a sinalização em vermelho avisa que o registro está em edição. -->
        <Alerta tom="erro" papel="status">
            <strong>{TITULO_EDICAO[tipoAtivo]}:</strong>
            {registro.title || registro.name}. As alterações substituem o cadastro atual.
        </Alerta>
    {/if}

    <form class="gs-acesso-form" aria-labelledby="gs-cad-titulo" onsubmit={pedirConfirmacao}>
        <fieldset class="gs-acesso-bloco">
            <legend class="gs-acesso-legenda">
                <span class="gs-acesso-numero" aria-hidden="true">1</span> {BLOCO_DADOS[tipoAtivo]}
            </legend>
            <p class="sys-muted">A descrição é opcional e ajuda a identificar o cadastro.</p>
            <label class="sys-label" for="gs-cad-descricao">Descrição</label>
            <textarea id="gs-cad-descricao" class="sys-area-texto" rows="4"
                bind:value={descricao}></textarea>

            <CampoArquivado id="gs-cad-arquivado" bind:arquivado />
        </fieldset>

        <fieldset class="gs-acesso-bloco">
            <legend class="gs-acesso-legenda">
                <span class="gs-acesso-numero" aria-hidden="true">2</span> {BLOCO_PESSOAS[tipoAtivo]}
            </legend>
            <p class="sys-muted">{AJUDA_PESSOAS[tipoAtivo]}</p>

            {#if tipoAtivo === 'grupo'}
                <MultiSelect rotulo="Usuários" opcoes={usuarios.map((u) => ({ id: Number(u.id), nome: u.nome }))}
                    aoBuscar={buscarUsuarios} bind:selecionados={userids} />
                <MultiSelect rotulo="Coortes" opcoes={coortes.map((c) => ({ id: c.id, nome: c.nome }))}
                    bind:selecionados={cohortids} />
            {:else if tipoAtivo === 'turma'}
                <MultiSelect rotulo="Grupos" opcoes={grupos} bind:selecionados={groupids}
                    textoVazio="Nenhum grupo cadastrado." />
                <MultiSelect rotulo="Usuários dos grupos" opcoes={usuarios.map((u) => ({ id: Number(u.id), nome: u.nome }))}
                    aoBuscar={buscarUsuarios} bind:selecionados={userids} />
            {:else}
                <MultiSelect rotulo="Turmas" opcoes={turmas} bind:selecionados={turmaids}
                    textoVazio="Nenhuma turma cadastrada." />
                <MultiSelect rotulo="Usuários das turmas" opcoes={usuarios.map((u) => ({ id: Number(u.id), nome: u.nome }))}
                    aoBuscar={buscarUsuarios} bind:selecionados={userids} />
            {/if}
        </fieldset>

        <!-- Ações do kit (§13): secundário e depois primário, alinhados à direita. -->
        <div class="gs-acesso-acoes">
            {#if registro}
                <button type="button" class="sys-botao sys-botao-contorno" onclick={() => aoCancelar?.()}>Cancelar</button>
            {:else}
                <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
            {/if}
            <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                Salvar
            </button>
        </div>
    </form>
    </div>
    </details>

    <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica em um
         card próprio, fora do card do Novo, com exportação, edição, detalhe e
         exclusão. -->
    <details class="sys-cartao gs-novo-card">
        <summary class="gs-novo-resumo gs-lista-resumo">
            <h4 class="gs-passo-subtitulo">{LISTA[tipoAtivo]}</h4>
            <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
        </summary>
        <div class="sys-cartao-corpo gs-lista-corpo">
            <ListaCadastrados {config} tipo={tipoAtivo} versao={versaoListas}
                {aoEditar} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
        </div>
    </details>
</div>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo={registro ? 'Salvar alterações' : 'Salvar cadastro'}
    mensagem={registro
        ? `Confirmar as alterações em "${registro.name || registro.title}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${rotulosTipo[tipoAtivo].toLowerCase()} "${nome || codigo}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-codigo-confirmacao" bind:valor={codigo}
            ajuda={`Gerado automaticamente como ${prefixoCodigo[tipoAtivo]} + 4 números.`} />
    {/snippet}</DialogoConfirmacao>

<style>
    .gs-novo-card {
        overflow: clip;
    }
    .gs-novo-resumo {
        list-style: none;
        cursor: pointer;
        border: 0;
        border-radius: 0;
        background: var(--sys-fundo-subtil);
    }
    .gs-novo-resumo::-webkit-details-marker {
        display: none;
    }
    .gs-novo-resumo::marker {
        content: '';
    }
    .gs-novo-resumo .gs-acesso-chamada {
        flex: 1;
        min-width: 0;
    }
    .gs-novo-seta {
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        color: var(--sys-muted);
    }
    .gs-novo-seta :global(svg) {
        width: 1.15rem;
        height: 1.15rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
        transition: transform 0.18s ease;
    }
    .gs-novo-card[open] .gs-novo-seta :global(svg) {
        transform: rotate(180deg);
    }
    .gs-novo-corpo {
        padding-top: 1rem;
    }
    .gs-lista-resumo {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1rem 1.25rem;
    }
    .gs-lista-resumo .gs-passo-subtitulo {
        margin: 0;
    }
    .gs-lista-corpo {
        padding-top: 1rem;
    }
    @media (prefers-reduced-motion: reduce) {
        .gs-novo-seta :global(svg) {
            transition: none;
        }
    }
</style>
