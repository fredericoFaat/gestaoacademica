<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import type { EntidadeFuncao, FuncaoOperacional, Opcao, RegistroFuncao } from './types';

    let {
        config,
        entidade,
        registro = null,
        aoSalvo,
        aoCancelar,
    }: {
        config: ConfigApp;
        entidade: EntidadeFuncao;
        /** Função ou contexto em edição; nulo cria um novo. */
        registro?: RegistroFuncao | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
    } = $props();

    const PREFIXO: Record<EntidadeFuncao, string> = {
        funcao: 'FOOP',
        contexto: 'CXEP',
    };
    const ROTULO: Record<EntidadeFuncao, string> = {
        funcao: 'Função operacional',
        contexto: 'Contexto de emprego',
    };

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional da função/contexto, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    let especialidadeids = $state<number[]>([]);
    let funcaoids = $state<number[]>([]);
    let competenciaids = $state<number[]>([]);
    let especialidades = $state<{ id: number; name: string; code: string }[]>([]);
    let competencias = $state<{ id: number; name: string; code: string }[]>([]);
    let funcoes = $state<FuncaoOperacional[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro?.entidade === entidade);
    let ehContexto = $derived(entidade === 'contexto');
    let opcoesEspecialidades = $derived<Opcao[]>(
        especialidades.map((especialidade) => ({ id: especialidade.id, nome: `${especialidade.name} · ${especialidade.code}` })),
    );
    let opcoesFuncoes = $derived<Opcao[]>(
        funcoes.map((funcao) => ({ id: funcao.id, nome: `${funcao.name} · ${funcao.code}` })),
    );
    let opcoesCompetencias = $derived<Opcao[]>(
        competencias.map((competencia) => ({ id: competencia.id, nome: `${competencia.name} · ${competencia.code}` })),
    );
    // Sem a base da etapa não há como cadastrar: função exige especialidade, contexto exige função.
    let semBase = $derived(ehContexto ? funcoes.length === 0 : especialidades.length === 0);

    /** Carrega funções, especialidades e competências para os multiselects e prepara o código. */
    onMount(async () => {
        const [listaFuncoes, listaEspecialidades, listaCompetencias] = await Promise.all([
            operationApi<{ funcoes: FuncaoOperacional[] }>(config.apiUrl, config.sesskey, 'funcao_listar'),
            operationApi<{ especialidades: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'especialidade_listar',
            ),
            operationApi<{ competencias: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            ),
        ]);
        carregando = false;
        if (!listaFuncoes.ok) {
            erro = listaFuncoes.error;
            return;
        }
        if (!listaEspecialidades.ok) {
            erro = listaEspecialidades.error;
            return;
        }
        if (!listaCompetencias.ok) {
            erro = listaCompetencias.error;
            return;
        }
        funcoes = listaFuncoes.funcoes;
        especialidades = listaEspecialidades.especialidades;
        competencias = listaCompetencias.competencias;

        if (registro && registro.entidade === entidade) {
            nome = registro.name;
            codigo = registro.code;
            sigla = registro.sigla;
            descricao = registro.description;
            if (registro.entidade === 'funcao') {
                especialidadeids = [...registro.especialidadeids];
            }
            if (registro.entidade === 'contexto') {
                funcaoids = [...registro.funcaoids];
                competenciaids = [...registro.competenciaids];
            }
            return;
        }
        await atualizarCodigo();
    });

    /** Código automático da etapa ativa (FOOP/CXEP + 4 números), somente leitura. */
    async function atualizarCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'funcao_proximo_codigo', { campo: entidade },
        );
        if (r.ok) {
            codigo = r.codigo;
        } else {
            codigo = '';
            erro = r.error;
        }
    }

    /** Valida os campos e abre a confirmação de gravação/auditoria. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        if (salvando) return;
        erro = '';
        if (!nome.trim()) {
            erro = 'Preencha o nome.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Preencha o código.';
            return;
        }
        if (ehContexto && funcaoids.length === 0) {
            erro = 'Selecione ao menos uma função operacional.';
            return;
        }
        if (!ehContexto && especialidadeids.length === 0) {
            erro = 'Selecione ao menos uma especialidade.';
            return;
        }
        if (sigla.trim().length > 8) {
            erro = 'A sigla deve ter no máximo 8 caracteres.';
            return;
        }
        confirmar = true;
    }

    /** Grava a etapa depois do aceite; a API escolhe função ou contexto. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            name: nome.trim(),
            code: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao,
        };
        if (ehContexto) {
            dados.funcaoids = funcaoids;
            dados.competenciaids = competenciaids;
        } else {
            dados.especialidadeids = especialidadeids;
        }
        if (registro?.entidade === entidade) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'funcao_salvar', { ...dados, entidade });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO[entidade]} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        if (!eraEdicao) {
            nome = '';
            sigla = '';
            descricao = '';
            especialidadeids = [];
            funcaoids = [];
            competenciaids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a etapa e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        especialidadeids = [];
        funcaoids = [];
        competenciaids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {editando ? `Editar: ${ROTULO[entidade]}` : `Novo: ${ROTULO[entidade]}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            {#if ehContexto}
                Nenhuma função operacional cadastrada. Cadastre uma função na etapa
                <strong>Função operacional</strong> para poder criar um contexto de emprego.
            {:else}
                Nenhuma especialidade cadastrada. Cadastre uma especialidade na
                <strong>Gestão de serviços</strong> para poder criar uma função operacional.
            {/if}
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            {#if ehContexto}
                <MultiSelect rotulo="Funções operacionais" opcoes={opcoesFuncoes}
                    bind:selecionados={funcaoids} textoVazio="Nenhuma função operacional cadastrada." />
                <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                    bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />
            {/if}

            <label class="sys-label" for="fun-nome">Nome</label>
            <input id="fun-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

            <label class="sys-label" for="fun-codigo">Código</label>
            <input id="fun-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} placeholder={`${PREFIXO[entidade]}0001`} />
            <p class="sys-muted">Gerado automaticamente como {PREFIXO[entidade]} + 4 números.</p>

            <label class="sys-label" for="fun-sigla">Sigla</label>
            <input id="fun-sigla" class="sys-input" type="text" maxlength="8"
                bind:value={sigla} placeholder="Até 8 caracteres" />

            <label class="sys-label" for="fun-descricao">Descrição</label>
            <textarea id="fun-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            {#if !ehContexto}
                <MultiSelect rotulo="Especialidades" opcoes={opcoesEspecialidades}
                    bind:selecionados={especialidadeids} textoVazio="Nenhuma especialidade cadastrada." />
            {/if}

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO[entidade].toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO[entidade].toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-form,
    .gs-campos {
        display: grid;
        gap: 0.6rem;
    }
    .gs-rodape {
        display: flex;
        flex-wrap: wrap;
        justify-content: flex-end;
        gap: 0.6rem;
        margin-top: 0.5rem;
    }
</style>
