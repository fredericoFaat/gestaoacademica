<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from './MultiSelect.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaCadastrados from './ListaCadastrados.svelte';
    import type {
        Coorte,
        DadosDetalhe,
        DetalheRegistro,
        Opcao,
        Registro,
        TipoCadastro,
        Usuario,
    } from './types';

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
        codigo = d.code;
        sigla = d.sigla ?? '';
        descricao = d.description;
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
        grupo: 'GRPO',
        turma: 'TRMA',
        subturma: 'STMA',
    };
    // Título da lista embutida de cada tipo.
    const LISTA: Record<TipoCadastro, string> = {
        grupo: 'Grupos cadastrados',
        turma: 'Turmas cadastradas',
        subturma: 'Subturmas cadastradas',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do cadastro, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');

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
            operationApi<{ registros: { id: number; name: string }[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'grupo' }),
            operationApi<{ registros: { id: number; name: string }[] }>(config.apiUrl, config.sesskey, 'listar', { tipo: 'turma' }),
        ]);
        if (g.ok) grupos = g.registros.map((r) => ({ id: r.id, nome: r.name }));
        if (t.ok) turmas = t.registros.map((r) => ({ id: r.id, nome: r.name }));
    }

    onMount(async () => {
        const [u, c] = await Promise.all([
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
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

        const base = { name: nome, code: codigo, sigla, description: descricao, tipo: tipoAtivo, id: idEditando };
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
        sigla = '';
        descricao = '';
        userids = [];
        cohortids = [];
        groupids = [];
        turmaids = [];
        void atualizarCodigo();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {#if registro}
            Editando: {registro.name}
        {:else}
            Novo: {rotulosTipo[tipoAtivo]}
        {/if}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    <form class="gs-campos" onsubmit={pedirConfirmacao}>
        <label class="sys-label" for="gs-nome">Nome</label>
        <input id="gs-nome" class="sys-input" type="text" required bind:value={nome} />

        <label class="sys-label" for="gs-codigo">Código</label>
        <input id="gs-codigo" class="sys-input" type="text" required readonly bind:value={codigo}
            placeholder={prefixoCodigo[tipoAtivo] + '0001'} />

        <label class="sys-label" for="gs-sigla">Sigla</label>
        <input id="gs-sigla" class="sys-input" type="text" maxlength="8"
            bind:value={sigla} placeholder="Até 8 caracteres" />

        <label class="sys-label" for="gs-descricao">Descrição</label>
        <textarea id="gs-descricao" class="sys-textarea" rows="3" bind:value={descricao}></textarea>

        {#if tipoAtivo === 'grupo'}
            <MultiSelect rotulo="Usuários" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
            <MultiSelect rotulo="Coortes" opcoes={coortes.map((c) => ({ id: c.id, nome: c.nome }))}
                bind:selecionados={cohortids} />
        {:else if tipoAtivo === 'turma'}
            <MultiSelect rotulo="Grupos" opcoes={grupos} bind:selecionados={groupids}
                textoVazio="Nenhum grupo cadastrado." />
            <MultiSelect rotulo="Usuários dos grupos" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
            <p class="sys-muted">Os usuários são carregados ao escolher os grupos; ajuste a seleção se precisar.</p>
        {:else}
            <MultiSelect rotulo="Turmas" opcoes={turmas} bind:selecionados={turmaids}
                textoVazio="Nenhuma turma cadastrada." />
            <MultiSelect rotulo="Usuários das turmas" opcoes={usuarios.map((u) => ({ id: u.id, nome: u.nome }))}
                bind:selecionados={userids} />
            <p class="sys-muted">Os usuários são carregados ao escolher as turmas; ajuste a seleção se precisar.</p>
        {/if}

        <div class="gs-rodape">
            <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                Salvar
            </button>
            <div class="gs-rodape-direita">
                {#if registro}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={() => aoCancelar?.()}>Cancelar</button>
                {/if}
            </div>
        </div>
    </form>

    <!-- Cadastrados da etapa: a tabela da antiga seção Cadastrados fica no fim
         do próprio formulário, com exportação, edição, detalhe e exclusão. -->
    <section class="gs-cadastrados-embutidos" aria-label={LISTA[tipoAtivo]}>
        <hr class="gs-divisor" />
        <h4 class="gs-passo-subtitulo">{LISTA[tipoAtivo]}</h4>
        <ListaCadastrados {config} tipo={tipoAtivo} versao={versaoListas}
            {aoEditar} {aoErro} aoSucesso={excluiu} {aoDetalhar} />
    </section>
</div>

<DialogoConfirmacao
    aberto={confirmacaoAberta}
    titulo={registro ? 'Salvar alterações' : 'Salvar cadastro'}
    mensagem={registro
        ? `Confirmar as alterações em "${registro.name}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${rotulosTipo[tipoAtivo].toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

<style>
    .gs-form {
        display: grid;
        gap: 1rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.6rem;
    }
    .gs-rodape-direita {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-left: auto;
    }
</style>
