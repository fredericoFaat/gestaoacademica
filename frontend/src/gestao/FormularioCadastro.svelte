<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import { estaArquivado } from '../lib/arquivado';
    import { onMount, tick } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import MultiSelect from '../lib/MultiSelect.svelte';
    import { buscadorUsuarios } from '../lib/usuarios';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaCadastrados from './ListaCadastrados.svelte';
    import { registrarTitulo, usarCabecalhoFluxo } from './cabecalhoFluxo';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import {
        ArrowLeftOutline,
        ChevronDownOutline,
        CloseOutline,
        LayersOutline,
        UserAddOutline,
        UserOutline,
        UsersGroupOutline,
        UsersOutline,
    } from 'flowbite-svelte-icons';
    import { SEM_DATA } from '../lib/datas';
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

    // Na página, o título e o Voltar ficam no cabeçalho deste formulário e o App
    // não imprime o cabeçalho do fluxo (cabecalhoFluxo.ts).
    const cabecalhoFluxo = usarCabecalhoFluxo();
    $effect(() => registrarTitulo(cabecalhoFluxo, 'gs-cad-titulo'));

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
        // A origem dos usuários alimenta o indicador "mantidos" sem trocar os
        // usuários gravados (só a leitura, sem sobrescrever `userids`).
        if (tipoAtivo === 'turma') {
            void carregarUsuariosDeVinculos(groupids, 'grupo', false);
        } else if (tipoAtivo === 'subturma') {
            void carregarUsuariosDeVinculos(turmaids, 'turma', false);
        }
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
        // Grupo, turma e subturma não têm texto de apoio no topo do card.
        grupo: '',
        turma: '',
        subturma: '',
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

    // Layout no padrão do cronograma de aprendizagem (gs-pa-*, gestao/app.css):
    // à esquerda o cadastro e os vínculos escolhidos; à direita as pessoas, em
    // abas, com os indicadores.
    type Aba = 'usuarios' | 'vinculos';
    /** Usuários que vieram dos grupos (turma) ou das turmas (subturma) escolhidos. */
    let usuariosDaOrigem = $state<number[]>([]);
    let aba = $state<Aba>('usuarios');
    let botoesAba: HTMLButtonElement[] = $state([]);

    const VINCULO: Record<TipoCadastro, string> = {
        grupo: 'Coortes',
        turma: 'Grupos',
        subturma: 'Turmas',
    };

    const VINCULO_VAZIO: Record<TipoCadastro, string> = {
        grupo: 'Nenhuma coorte escolhida.',
        turma: 'Nenhum grupo escolhido.',
        subturma: 'Nenhuma turma escolhida.',
    };

    /** Opções do vínculo da etapa: coortes (grupo), grupos (turma) ou turmas (subturma). */
    let opcoesVinculo = $derived<Opcao[]>(
        tipoAtivo === 'grupo' ? coortes.map((c) => ({ id: c.id, nome: c.nome }))
            : tipoAtivo === 'turma' ? grupos : turmas,
    );
    let idsVinculo = $derived(tipoAtivo === 'grupo' ? cohortids : tipoAtivo === 'turma' ? groupids : turmaids);
    let vinculosEscolhidos = $derived(opcoesVinculo.filter((opcao) => idsVinculo.includes(opcao.id)));
    let opcoesUsuarios = $derived<Opcao[]>(usuarios.map((u) => ({ id: Number(u.id), nome: u.nome })));
    let origem = $derived(new Set(usuariosDaOrigem));
    let mantidos = $derived(userids.filter((id) => origem.has(Number(id))).length);
    let acrescentados = $derived(userids.length - mantidos);
    let percentualMantidos = $derived(
        usuariosDaOrigem.length > 0 ? Math.round((mantidos * 100) / usuariosDaOrigem.length) : null,
    );
    const ABAS: { valor: Aba; rotulo: () => string }[] = [
        { valor: 'usuarios', rotulo: () => `Usuários (${userids.length})` },
        { valor: 'vinculos', rotulo: () => `${VINCULO[tipoAtivo]} (${idsVinculo.length})` },
    ];

    function removerVinculo(id: number): void {
        if (tipoAtivo === 'grupo') cohortids = cohortids.filter((item) => item !== id);
        else if (tipoAtivo === 'turma') groupids = groupids.filter((item) => item !== id);
        else turmaids = turmaids.filter((item) => item !== id);
    }

    function textoPercentual(valor: number | null): string {
        return valor === null ? SEM_DATA : `${valor}%`;
    }

    /** Abas com setas, Home e End (padrão WAI-ARIA de tabs, como no plano). */
    async function teclarAba(evento: KeyboardEvent, indice: number): Promise<void> {
        const total = ABAS.length;
        const destino = evento.key === 'ArrowRight' ? (indice + 1) % total
            : evento.key === 'ArrowLeft' ? (indice - 1 + total) % total
                : evento.key === 'Home' ? 0
                    : evento.key === 'End' ? total - 1 : -1;
        if (destino < 0) return;
        evento.preventDefault();
        aba = ABAS[destino].valor;
        await tick();
        botoesAba[destino]?.focus();
    }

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
        usuariosDaOrigem = [];
        aba = 'usuarios';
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
    async function carregarUsuariosDeVinculos(
        ids: number[],
        origem: 'grupo' | 'turma',
        aplicar = true,
    ): Promise<void> {
        if (ids.length === 0) {
            usuariosDaOrigem = [];
            if (aplicar) userids = [];
            return;
        }
        const r = await operationApi<{ userids: number[] }>(
            config.apiUrl,
            config.sesskey,
            origem === 'grupo' ? 'usuarios_grupos' : 'usuarios_turmas',
            { ids },
        );
        if (r.ok) {
            usuariosDaOrigem = r.userids.map(Number);
            if (aplicar) userids = r.userids;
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
        usuariosDaOrigem = [];
        void atualizarCodigo();
    }
</script>

{#snippet iconeVinculo()}
    {#if tipoAtivo === 'grupo'}<UsersGroupOutline />{:else if tipoAtivo === 'turma'}<UsersOutline />{:else}<LayersOutline />{/if}
{/snippet}

<div class="gs-acesso">
    <!-- Grupo, turma e subturma no padrão de UI do formato de curso Moderno
         (course/format/modern): painel de cantos retos com cabeçalho azul-marinho
         (rótulo em caixa alta + título), coluna lateral cinza com o cadastro e os
         vínculos escolhidos, conteúdo à direita com as pessoas e rodapé de ações. -->
    <form class="gs-md" aria-labelledby="gs-cad-titulo" onsubmit={pedirConfirmacao}>
        <header class="gs-md-cabecalho">
            <span class="gs-md-cabecalho-icone" aria-hidden="true"><UsersOutline /></span>
            <div class="gs-md-cabecalho-texto">
                <span class="gs-md-sobrelinha">Grupos, turmas e subturmas · {rotulosTipo[tipoAtivo]}</span>
                <h3 id="gs-cad-titulo">
                    {registro ? `${TITULO_EDICAO[tipoAtivo]}: ${codigo}` : TITULO[tipoAtivo]}
                </h3>
            </div>
            <span class="gs-md-contagens">
                <span class="gs-md-contagem">{userids.length} usuários</span>
                <span class="gs-md-contagem">{idsVinculo.length} {VINCULO[tipoAtivo].toLowerCase()}</span>
                {#if tipoAtivo !== 'grupo' && acrescentados > 0}
                    <span class="gs-md-contagem gs-md-contagem-aviso">
                        {acrescentados} fora d{tipoAtivo === 'turma' ? 'os grupos' : 'as turmas'}
                    </span>
                {/if}
            </span>
            {#if cabecalhoFluxo?.voltar}
                <button type="button" class="gs-md-voltar" onclick={() => cabecalhoFluxo?.voltar?.()}>
                    <ArrowLeftOutline /> Voltar
                </button>
            {/if}
        </header>

        {#if erro || registro}
            <div class="gs-md-avisos">
                {#if erro}
                    <Alerta tom="erro" papel="alert">{erro}</Alerta>
                {/if}
                {#if registro}
                    <!-- O formulário do Novo e o de edição são o mesmo, e o Salvar substitui
                         o cadastro: a sinalização em vermelho avisa que o registro está em edição. -->
                    <AvisoEdicao {registro} rotulo={TITULO_EDICAO[tipoAtivo]}
                        texto="As alterações substituem o cadastro atual." />
                {/if}
            </div>
        {/if}

        <div class="gs-md-corpo">
            <aside class="gs-md-lateral" aria-label={BLOCO_DADOS[tipoAtivo]}>
                <h4 class="gs-md-secao">{BLOCO_DADOS[tipoAtivo]}</h4>
                <div class="gs-md-campos">
                    <!-- Grupo, turma e subturma têm o Título no próprio formulário
                         (pedido da gestão), não no modal de confirmação: exceção ao §6. -->
                    <CampoTitulo id="gs-cad-titulo-campo" bind:valor={codigo} prefixo={`${prefixoCodigo[tipoAtivo]}_`} ajuda={false} />
                    <label class="sys-label" for="gs-cad-descricao">Descrição</label>
                    <textarea id="gs-cad-descricao" class="sys-area-texto" rows="3"
                        bind:value={descricao}></textarea>
                    <CampoArquivado id="gs-cad-arquivado" bind:arquivado />
                </div>

                <h4 class="gs-md-secao" id="gs-cad-vinculos-titulo">
                    {VINCULO[tipoAtivo]} ({vinculosEscolhidos.length})
                </h4>
                {#if vinculosEscolhidos.length > 0}
                    <ul class="gs-md-vinculos" aria-labelledby="gs-cad-vinculos-titulo">
                        {#each vinculosEscolhidos as item (item.id)}
                            <li class="gs-md-vinculo">
                                <span class="gs-md-vinculo-icone" aria-hidden="true">{@render iconeVinculo()}</span>
                                <span class="gs-md-vinculo-nome">{item.nome}</span>
                                <button type="button" class="gs-md-remover"
                                    aria-label={`Remover ${item.nome}`} title="Remover"
                                    onclick={() => removerVinculo(item.id)}>
                                    <CloseOutline />
                                </button>
                            </li>
                        {/each}
                    </ul>
                {:else}
                    <p class="gs-md-vazio">{VINCULO_VAZIO[tipoAtivo]}</p>
                {/if}
            </aside>

            <section class="gs-md-conteudo" aria-labelledby="gs-cad-pessoas-titulo">
                <h4 class="gs-md-secao" id="gs-cad-pessoas-titulo">{BLOCO_PESSOAS[tipoAtivo]}</h4>
                <div class="gs-md-abas" role="tablist" aria-labelledby="gs-cad-pessoas-titulo">
                    {#each ABAS as item, indice (item.valor)}
                        <button type="button" role="tab" id={`gs-cad-aba-${item.valor}`}
                            aria-controls={`gs-cad-painel-${item.valor}`} aria-selected={aba === item.valor}
                            tabindex={aba === item.valor ? 0 : -1} class="gs-md-aba"
                            bind:this={botoesAba[indice]}
                            onclick={() => (aba = item.valor)} onkeydown={(evento) => teclarAba(evento, indice)}>
                            {#if item.valor === 'usuarios'}<UserAddOutline />{:else}{@render iconeVinculo()}{/if}
                            {item.rotulo()}
                        </button>
                    {/each}
                </div>
                <div class="gs-md-painel" role="tabpanel" id={`gs-cad-painel-${aba}`} aria-labelledby={`gs-cad-aba-${aba}`}>
                    {#if aba === 'usuarios'}
                        <MultiSelect rotulo={tipoAtivo === 'grupo' ? 'Usuários' : tipoAtivo === 'turma' ? 'Usuários dos grupos' : 'Usuários das turmas'}
                            opcoes={opcoesUsuarios} aoBuscar={buscarUsuarios} bind:selecionados={userids} />
                    {:else if tipoAtivo === 'grupo'}
                        <MultiSelect rotulo="Coortes" opcoes={opcoesVinculo} bind:selecionados={cohortids} />
                    {:else if tipoAtivo === 'turma'}
                        <MultiSelect rotulo="Grupos" opcoes={grupos} bind:selecionados={groupids}
                            textoVazio="Nenhum grupo cadastrado." />
                    {:else}
                        <MultiSelect rotulo="Turmas" opcoes={turmas} bind:selecionados={turmaids}
                            textoVazio="Nenhuma turma cadastrada." />
                    {/if}
                </div>

                <dl class="gs-md-indicadores">
                    <div class="gs-md-indicador">
                        <dt><UserOutline /> Usuários</dt>
                        <dd>{userids.length}</dd>
                    </div>
                    <div class="gs-md-indicador">
                        <dt>{@render iconeVinculo()} {VINCULO[tipoAtivo]}</dt>
                        <dd>{idsVinculo.length}</dd>
                    </div>
                    {#if tipoAtivo !== 'grupo'}
                        <div class="gs-md-indicador gs-md-indicador-largo">
                            <dt><UsersOutline /> Mantidos d{tipoAtivo === 'turma' ? 'os grupos' : 'as turmas'}</dt>
                            <dd>
                                <span class="gs-md-progresso" role="progressbar" aria-valuemin={0} aria-valuemax={100}
                                    aria-valuenow={percentualMantidos ?? 0}
                                    aria-label={`Usuários mantidos: ${textoPercentual(percentualMantidos)}`}>
                                    <span class="gs-md-progresso-barra" style:width={`${percentualMantidos ?? 0}%`}></span>
                                </span>
                                <span class="gs-md-progresso-texto">{mantidos}/{usuariosDaOrigem.length}</span>
                            </dd>
                        </div>
                    {/if}
                </dl>
            </section>
        </div>

        <!-- Rodapé de ações (§13): secundário e depois primário, alinhados à direita. -->
        <footer class="gs-md-rodape">
            {#if registro}
                <button type="button" class="gs-md-botao gs-md-botao-contorno" onclick={() => aoCancelar?.()}>Cancelar</button>
            {:else}
                <button type="button" class="gs-md-botao gs-md-botao-contorno" onclick={limpar}>Limpar</button>
            {/if}
            <button type="submit" class="gs-md-botao gs-md-botao-primario" disabled={salvando} aria-busy={salvando}>
                Salvar
            </button>
        </footer>
    </form>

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
        : `Confirmar o cadastro de ${rotulosTipo[tipoAtivo].toLowerCase()} "${nome || codigo.trim() || `${prefixoCodigo[tipoAtivo]}_ (próximo número)`}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={() => {
        confirmacaoAberta = false;
        void salvar();
    }}
    aoCancelar={() => (confirmacaoAberta = false)}
/>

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
