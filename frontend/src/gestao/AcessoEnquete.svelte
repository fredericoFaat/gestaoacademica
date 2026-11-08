<script lang="ts">
    import { ClipboardListOutline } from 'flowbite-svelte-icons';
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { contarPerguntas } from '../lib/enquetes';
    import type { ConfigApp } from '../lib/mount';
    import DestinatariosEnquete from './DestinatariosEnquete.svelte';
    import CodigoConfirmacao from '../lib/CodigoConfirmacao.svelte';
    import FluxoTipo from './FluxoTipo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import type { SubturmaOpcao, Usuario } from '../lib/types';
    import Alerta from '../lib/ui/Alerta.svelte';

    /** Tarefa da fila do tipo: análise (em ordem) ou arquivamento (sempre a última). */
    type Tarefa = { tipo: 'analise' | 'arquivamento'; userid: number; usuario?: string };
    type TipoEnquete = { id: number; name: string; tarefas: Tarefa[] };
    type ModalidadeEnquete = { id: number; name: string; tipoid: number; perguntas: { tipo: string; enunciado: string }[] };


    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: mostra o toast do encaminhamento. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let tipos = $state<TipoEnquete[]>([]);
    let modalidades = $state<ModalidadeEnquete[]>([]);
    let subturmas = $state<SubturmaOpcao[]>([]);
    let usuarios = $state<Usuario[]>([]);

    let tipoid = $state(0);
    let modalidadeid = $state(0);
    /** Código Enquete_ da enquete, gerado pelo servidor e somente leitura na tela. */
    let codigo = $state('');
    let subturmaids = $state<number[]>([]);
    /** Usuários da subturma retirados e usuários acrescentados na tela. */
    let removidos = $state<number[]>([]);
    let adicionados = $state<number[]>([]);
    let dataInicio = $state('');
    let dataFim = $state('');
    let anonima = $state(false);

    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    const tipoSelecionado = $derived(tipos.find((tipo) => tipo.id === tipoid) ?? null);
    const modalidadeSelecionado = $derived(modalidades.find((modalidade) => modalidade.id === modalidadeid) ?? null);
    const fluxo = $derived(tipoSelecionado?.tarefas ?? []);

    /** Converte o JSON de ids gravado na subturma em lista de números. */
    function idsDoJson(valor?: string): number[] {
        try {
            const lista = JSON.parse(valor ?? '[]');
            return Array.isArray(lista) ? lista.map(Number).filter((n) => n > 0) : [];
        } catch {
            return [];
        }
    }

    /** Nome do usuário usando a lista já carregada (prévia do fluxo do tipo). */
    function nomeUsuario(id: number): string {
        return usuarios.find((usuario) => usuario.id === id)?.nome ?? `Usuário #${id}`;
    }

    /** Descarta a resposta atrasada do próximo código (a sugestão depende de data e subturmas). */
    let geracaoCodigo = 0;

    /**
     * Título automático da enquete: a **mesma** regra do formulário da etapa
     * (`<data de abertura>_<Título da subturma>_` + 4 números, §6). O formato é
     * montado no servidor, que recebe a data e as subturmas escolhidas.
     */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'enquete_proximo_codigo', { entidade: 'enquete', datainicio: dataInicio, subturmaids });
        if (minha !== geracaoCodigo) return;
        if (r.ok) {
            codigo = r.codigo;
        }
    }

    /** Última chave (data + subturmas) usada para sugerir o Título. */
    let chaveSugestao = '';

    // O Título nasce da data de abertura e da subturma: refaz quando elas mudam,
    // como no formulário da etapa Enquete.
    $effect(() => {
        const chave = `${dataInicio}|${subturmaids.join(',')}`;
        if (chave === chaveSugestao) return;
        chaveSugestao = chave;
        void atualizarCodigo();
    });

    /** Tipos, modalidades, subturmas e responsáveis para os dropdowns e a prévia do fluxo. */
    onMount(async () => {
        const [en, sub, us] = await Promise.all([
            operationApi<{ tipos: TipoEnquete[]; modalidades: ModalidadeEnquete[] }>(
                config.apiUrl,
                config.sesskey,
                'enquete_catalogo',
            ),
            operationApi<{ registros: { id: number; name: string; userids?: string }[] }>(
                config.apiUrl,
                config.sesskey,
                'listar',
                { tipo: 'subturma' },
            ),
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios_buscar'),
        ]);
        carregando = false;
        if (!en.ok) {
            erro = en.error;
            return;
        }
        tipos = en.tipos.map((tipo) => ({
            id: Number(tipo.id),
            name: tipo.name,
            tarefas: (tipo.tarefas ?? []).map((tarefa) => ({
                tipo: tarefa.tipo === 'arquivamento' ? 'arquivamento' : 'analise',
                userid: Number(tarefa.userid),
                usuario: tarefa.usuario,
            })),
        }));
        modalidades = en.modalidades.map((modalidade) => ({
            id: Number(modalidade.id),
            name: modalidade.name,
            tipoid: Number(modalidade.tipoid ?? 0),
            perguntas: modalidade.perguntas ?? [],
        }));
        if (sub.ok) {
            subturmas = sub.registros.map((subturma) => ({
                id: Number(subturma.id),
                nome: subturma.name,
                userids: idsDoJson(subturma.userids),
            }));
        }
        if (us.ok) {
            usuarios = us.usuarios.map((usuario) => ({ ...usuario, id: Number(usuario.id) }));
        }
    });

    /** Valida o essencial e abre a confirmação de gravação (§8/§9). */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!modalidadeid) {
            erro = 'Escolha a modalidade da enquete.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'O título da enquete ainda não foi gerado. Atualize a página e tente de novo.';
            return;
        }
        if (subturmaids.length === 0) {
            erro = 'Escolha ao menos uma subturma que vai receber a enquete.';
            return;
        }
        if (!dataInicio || !dataFim) {
            erro = 'Informe a data de abertura e a de encerramento.';
            return;
        }
        if (dataFim < dataInicio) {
            erro = 'A data de encerramento não pode ser anterior à de abertura.';
            return;
        }
        confirmar = true;
    }

    /** Encaminha a enquete: o backend copia o fluxo do tipo, entrega nas caixas e audita. */
    async function enviar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'enquete_salvar', {
            entidade: 'enquete',
            title: codigo.trim(),
            tipoid,
            modalidadeid,
            subturmaids,
            removidos,
            adicionados,
            datainicio: dataInicio,
            datafim: dataFim,
            anonima,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Enquete encaminhada aos destinatários escolhidos.');
        limpar();
        // A chave volta a vazio no `limpar()`: o efeito já pede o próximo Título.
    }

    /** Limpar: zera o preenchimento e volta a escolher tipo e modalidade. */
    function limpar(): void {
        erro = '';
        modalidadeid = 0;
        subturmaids = [];
        removidos = [];
        adicionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
    }
</script>

<!-- Formulário alternativo de envio da enquete: escolhe tipo e modalidade, informa os
     dados e encaminha pelo mesmo contrato de enquete_salvar (AGENTS.md §8, §11 e §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true">
            <!-- Lucide `clipboard-list`: a mesma enquete dos atalhos da seção. -->
            <ClipboardListOutline />
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar enquete</h3>
            <p class="sys-muted">Encaminhe uma enquete às subturmas de forma rápida e simples.</p>
        </div>
    </header>

    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if tipos.length === 0 || modalidades.length === 0}
        <p class="sys-vazio">
            Para encaminhar uma enquete é preciso ter um <strong>modalidade de enquete</strong> cadastrado na etapa Modalidade
            e um <strong>modalidade de fluxo</strong> de enquete disponível para ele.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Modalidade
                </legend>
                <p class="sys-muted">
                    A modalidade define as perguntas; a modalidade de fluxo dele define quem analisa e arquiva.
                </p>

                <label class="sys-label" for="gs-acesso-modalidade">Modalidade</label>
                <select id="gs-acesso-modalidade" class="sys-selecao" required bind:value={modalidadeid}>
                    <option value={0}>Selecione a modalidade…</option>
                    {#each modalidades as modalidade (modalidade.id)}
                        <option value={modalidade.id}>{modalidade.name}</option>
                    {/each}
                </select>
                {#if modalidadeSelecionado}
                    <p class="sys-muted">
                        {contarPerguntas(modalidadeSelecionado.perguntas)}
                        {contarPerguntas(modalidadeSelecionado.perguntas) === 1 ? 'pergunta' : 'perguntas'} na modalidade escolhida.
                    </p>
                    {#if tipoSelecionado && fluxo.length > 0}
                        <FluxoTipo tarefas={fluxo}
                            rotulo={`Fluxo da modalidade de fluxo “${tipoSelecionado.name}”`}
                            nomeUsuario={nomeUsuario}
                            nota="A enquete entra na caixa de entrada do responsável pela primeira análise e segue a ordem das tarefas até o arquivamento." />
                    {/if}
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Dados da enquete
                </legend>

                <DestinatariosEnquete {subturmas} {usuarios}
                    bind:subturmaids bind:removidos bind:adicionados />

                <div class="gs-acesso-datas">
                    <div>
                        <label class="sys-label" for="gs-acesso-inicio">Data de abertura</label>
                        <input id="gs-acesso-inicio" class="sys-campo" type="date" required bind:value={dataInicio} />
                    </div>
                    <div>
                        <label class="sys-label" for="gs-acesso-fim">Data de encerramento</label>
                        <input id="gs-acesso-fim" class="sys-campo" type="date" required bind:value={dataFim} />
                    </div>
                </div>

                <label class="gs-acesso-marcador">
                    <input type="checkbox" bind:checked={anonima} />
                    <span>
                        Enquete anônima
                        <span class="sys-muted">— a resposta não é vinculada ao usuário.</span>
                    </span>
                </label>
            </fieldset>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
                    Encaminhar enquete
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar enquete"
    mensagem={`Confirmar o envio da enquete "${codigo.trim()}" à(s) ${subturmaids.length} subturma(s) escolhida(s)? O fluxo da modalidade de fluxo "${tipoSelecionado?.name ?? ''}" será copiado e a primeira análise receberá a enquete. A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
>
    {#snippet detalhe()}
        <CodigoConfirmacao id="gs-acesso-codigo-confirmacao" bind:valor={codigo}
            ajuda="Gerado automaticamente como Enquete_ + 4 números" />
    {/snippet}
</DialogoConfirmacao>
