<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DestinatariosEnquete from './DestinatariosEnquete.svelte';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import type { SubturmaOpcao, Usuario } from './types';

    /** Tarefa da fila do tipo: análise (em ordem) ou arquivamento (sempre a última). */
    type Tarefa = { tipo: string; userid: number };
    type TipoEnquete = { id: number; name: string; tarefas: Tarefa[] };
    type ModeloEnquete = { id: number; name: string; perguntas: { tipo: string; enunciado: string }[] };


    let { config, aoSalvo }: {
        config: ConfigApp;
        /** Avisa o App: mostra o toast do encaminhamento. */
        aoSalvo: (mensagem: string) => void;
    } = $props();

    let tipos = $state<TipoEnquete[]>([]);
    let modelos = $state<ModeloEnquete[]>([]);
    let subturmas = $state<SubturmaOpcao[]>([]);
    let usuarios = $state<Usuario[]>([]);

    let tipoid = $state(0);
    let modeloid = $state(0);
    let nome = $state('');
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
    const modeloSelecionado = $derived(modelos.find((modelo) => modelo.id === modeloid) ?? null);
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

    /** Tipos, modelos, subturmas e responsáveis para os dropdowns e a prévia do fluxo. */
    onMount(async () => {
        const [en, sub, us] = await Promise.all([
            operationApi<{ tipos: TipoEnquete[]; modelos: ModeloEnquete[] }>(
                config.apiUrl,
                config.sesskey,
                'enquete_listar',
            ),
            operationApi<{ registros: { id: number; name: string; userids?: string }[] }>(
                config.apiUrl,
                config.sesskey,
                'listar',
                { tipo: 'subturma' },
            ),
            operationApi<{ usuarios: Usuario[] }>(config.apiUrl, config.sesskey, 'usuarios'),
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
            })),
        }));
        modelos = en.modelos.map((modelo) => ({
            id: Number(modelo.id),
            name: modelo.name,
            perguntas: modelo.perguntas ?? [],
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
        if (!tipoid) {
            erro = 'Escolha o tipo da enquete.';
            return;
        }
        if (!modeloid) {
            erro = 'Escolha o modelo da enquete.';
            return;
        }
        if (!nome.trim()) {
            erro = 'Dê um título à enquete.';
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
            name: nome.trim(),
            tipoid,
            modeloid,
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
    }

    /** Limpar: zera o preenchimento e volta a escolher tipo e modelo. */
    function limpar(): void {
        erro = '';
        tipoid = 0;
        modeloid = 0;
        nome = '';
        subturmaids = [];
        removidos = [];
        adicionados = [];
        dataInicio = '';
        dataFim = '';
        anonima = false;
    }
</script>

<!-- Formulário alternativo de envio da enquete: escolhe tipo e modelo, informa os
     dados e encaminha pelo mesmo contrato de enquete_salvar (AGENTS.md §8, §11 e §12). -->
<div class="gs-acesso">
    <header class="gs-acesso-hero">
        <span class="gs-acesso-icone" aria-hidden="true">
            <!-- Lucide `clipboard-list`: a mesma enquete dos atalhos da seção. -->
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <rect width="8" height="4" x="8" y="2" rx="1" ry="1" />
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                <path d="M12 11h4" /><path d="M12 16h4" />
                <path d="M8 11h.01" /><path d="M8 16h.01" />
            </svg>
        </span>
        <div class="gs-acesso-chamada">
            <h3 id="gs-acesso-titulo">Enviar enquete</h3>
            <p class="sys-muted">Encaminhe uma enquete às subturmas de forma rápida e simples.</p>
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
    {:else if tipos.length === 0 || modelos.length === 0}
        <p class="sys-vazio">
            Para encaminhar uma enquete é preciso ter um <strong>tipo</strong> e um <strong>modelo</strong> cadastrados
            nas etapas Tipo e Modelo deste fluxo.
        </p>
    {:else}
        <form class="gs-acesso-form" onsubmit={pedirConfirmacao} aria-labelledby="gs-acesso-titulo">
            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">1</span> Tipo e modelo
                </legend>
                <p class="sys-muted">O tipo define quem analisa e arquiva; o modelo define as perguntas.</p>

                <label class="sys-label" for="gs-acesso-tipo">Tipo de enquete</label>
                <select id="gs-acesso-tipo" class="sys-select" required bind:value={tipoid}>
                    <option value={0}>Selecione o tipo…</option>
                    {#each tipos as tipo (tipo.id)}
                        <option value={tipo.id}>{tipo.name}</option>
                    {/each}
                </select>

                {#if fluxo.length > 0}
                    <div class="gs-acesso-fluxo">
                        <p class="gs-acesso-fluxo-titulo">Fluxo do tipo “{tipoSelecionado?.name ?? ''}”</p>
                        <ol class="gs-acesso-fluxo-lista">
                            {#each fluxo as tarefa, indice (indice)}
                                <li>
                                    {tarefa.tipo === 'analise' ? 'Análise' : 'Arquivamento'}
                                    — {nomeUsuario(tarefa.userid)}
                                </li>
                            {/each}
                        </ol>
                        <p class="sys-muted">
                            Depois da resposta, a enquete segue a ordem das tarefas até o arquivamento.
                        </p>
                    </div>
                {/if}

                <label class="sys-label" for="gs-acesso-modelo">Modelo</label>
                <select id="gs-acesso-modelo" class="sys-select" required bind:value={modeloid}>
                    <option value={0}>Selecione o modelo…</option>
                    {#each modelos as modelo (modelo.id)}
                        <option value={modelo.id}>{modelo.name}</option>
                    {/each}
                </select>
                {#if modeloSelecionado}
                    <p class="sys-muted">
                        {modeloSelecionado.perguntas.length}
                        {modeloSelecionado.perguntas.length === 1 ? 'pergunta' : 'perguntas'} no modelo escolhido.
                    </p>
                {/if}
            </fieldset>

            <fieldset class="gs-acesso-bloco">
                <legend class="gs-acesso-legenda">
                    <span class="gs-acesso-numero" aria-hidden="true">2</span> Dados da enquete
                </legend>

                <label class="sys-label" for="gs-acesso-nome">Título</label>
                <input id="gs-acesso-nome" class="sys-input" type="text" required maxlength="254"
                    placeholder="Ex.: Avaliação do semestre 2027.1" bind:value={nome} />

                <DestinatariosEnquete {subturmas} {usuarios}
                    bind:subturmaids bind:removidos bind:adicionados />

                <div class="gs-acesso-datas">
                    <div>
                        <label class="sys-label" for="gs-acesso-inicio">Data de abertura</label>
                        <input id="gs-acesso-inicio" class="sys-input" type="date" required bind:value={dataInicio} />
                    </div>
                    <div>
                        <label class="sys-label" for="gs-acesso-fim">Data de encerramento</label>
                        <input id="gs-acesso-fim" class="sys-input" type="date" required bind:value={dataFim} />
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

            <p class="gs-acesso-codigo">
                Código da enquete: <strong>gerado no envio</strong>
                <span class="sys-muted">(ENQU + 4 números)</span>
            </p>

            <div class="gs-acesso-acoes">
                <button type="button" class="sys-btn sys-btn-outline" onclick={limpar}>
                    Limpar
                </button>
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Encaminhar enquete
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Encaminhar enquete"
    mensagem={`Confirmar o envio da enquete "${nome.trim()}" à(s) ${subturmaids.length} subturma(s) escolhida(s)? O fluxo do tipo "${tipoSelecionado?.name ?? ''}" será copiado e a primeira análise receberá a enquete. A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Encaminhar"
    aoConfirmar={enviar}
    aoCancelar={() => (confirmar = false)}
/>
