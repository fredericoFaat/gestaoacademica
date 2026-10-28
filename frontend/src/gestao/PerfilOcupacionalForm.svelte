<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';
    import ListaPerfisOcupacionais from './ListaPerfisOcupacionais.svelte';
    import MultiSelect from './MultiSelect.svelte';
    import SeletorUnico from './SeletorUnico.svelte';
    import type {
        EntidadeEstrutura,
        PerfilOcupacional,
        RegistroPerfilOcupacional,
    } from './types';

    let {
        config,
        registro = null,
        aoSalvo,
        aoCancelar,
        aoErro,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        /** Perfil ocupacional em edição; nulo cria um novo. */
        registro?: RegistroPerfilOcupacional | null;
        aoSalvo: (mensagem: string) => void;
        aoCancelar?: () => void;
        /** Erro, edição e detalhe da lista embutida de perfis cadastrados. */
        aoErro: (mensagem: string) => void;
        aoEditar: (registro: RegistroPerfilOcupacional) => void;
        aoDetalhar: (entidade: EntidadeEstrutura, registro: PerfilOcupacional, gatilho: HTMLElement) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir um perfil.
    let versaoListas = $state(0);

    const PREFIXO = 'POCU';
    const ROTULO = 'Perfil ocupacional';

    let nome = $state('');
    let codigo = $state('');
    // Sigla opcional do perfil, com até 8 caracteres.
    let sigla = $state('');
    let descricao = $state('');
    // O perfil é de uma ocupação (escolha única) com as competências e as
    // certificações esperadas (multiselect).
    let ocupacaoid = $state(0);
    let competenciaids = $state<number[]>([]);
    let certificacaoids = $state<number[]>([]);
    let ocupacoes = $state<{ id: number; name: string; code: string }[]>([]);
    let competencias = $state<{ id: number; name: string; code: string }[]>([]);
    let certificacoes = $state<{ id: number; name: string; code: string }[]>([]);
    let carregando = $state(true);
    let erro = $state('');
    let salvando = $state(false);
    let confirmar = $state(false);

    let editando = $derived(registro !== null);
    let opcoesOcupacoes = $derived(ocupacoes.map((o) => ({ id: o.id, nome: `${o.name} · ${o.code}` })));
    let opcoesCompetencias = $derived(competencias.map((c) => ({ id: c.id, nome: `${c.name} · ${c.code}` })));
    let opcoesCertificacoes = $derived(certificacoes.map((c) => ({ id: c.id, nome: `${c.name} · ${c.code}` })));
    // Sem a base não há como cadastrar: o perfil exige uma ocupação.
    let semBase = $derived(ocupacoes.length === 0);

    /** Carrega ocupações, competências e certificações e prepara o código. */
    onMount(async () => {
        const [listaEstrutura, listaCompetencias, listaEspecialidades] = await Promise.all([
            operationApi<{ ocupacoes: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'estrutura_listar',
            ),
            operationApi<{ competencias: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'competencia_listar',
            ),
            operationApi<{ certificacoes: { id: number; name: string; code: string }[] }>(
                config.apiUrl, config.sesskey, 'especialidade_listar',
            ),
        ]);
        carregando = false;
        if (!listaEstrutura.ok) {
            erro = listaEstrutura.error;
            return;
        }
        if (!listaCompetencias.ok) {
            erro = listaCompetencias.error;
            return;
        }
        if (!listaEspecialidades.ok) {
            erro = listaEspecialidades.error;
            return;
        }
        ocupacoes = listaEstrutura.ocupacoes;
        competencias = listaCompetencias.competencias;
        certificacoes = listaEspecialidades.certificacoes;

        if (registro) {
            nome = registro.name;
            codigo = registro.code;
            sigla = registro.sigla;
            descricao = registro.description;
            ocupacaoid = registro.ocupacaoid;
            competenciaids = [...registro.competenciaids];
            certificacaoids = [...registro.certificacaoids];
            return;
        }
        await atualizarCodigo();
    });

    /** Evita que uma resposta atrasada sobrescreva o código do registro em edição. */
    let geracaoCodigo = 0;

    /** Código automático do perfil (POCU + 4 números), somente leitura. */
    async function atualizarCodigo(): Promise<void> {
        const minha = ++geracaoCodigo;
        const r = await operationApi<{ codigo: string }>(
            config.apiUrl, config.sesskey, 'estrutura_proximo_codigo', { entidade: 'perfil_ocupacional' },
        );
        if (minha !== geracaoCodigo) return;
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
        if (ocupacaoid <= 0) {
            erro = 'Selecione a ocupação do perfil.';
            return;
        }
        if (competenciaids.length === 0) {
            erro = 'Selecione ao menos uma competência.';
            return;
        }
        if (certificacaoids.length === 0) {
            erro = 'Selecione ao menos uma certificação.';
            return;
        }
        if (sigla.trim().length > 8) {
            erro = 'A sigla deve ter no máximo 8 caracteres.';
            return;
        }
        confirmar = true;
    }

    /** Grava o perfil ocupacional depois do aceite. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const eraEdicao = editando;
        const dados: Record<string, unknown> = {
            entidade: 'perfil_ocupacional',
            name: nome.trim(),
            code: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao,
            ocupacaoid,
            competenciaids,
            certificacaoids,
        };
        if (registro) {
            dados.id = registro.id;
        }

        const r = await operationApi(config.apiUrl, config.sesskey, 'estrutura_salvar', dados);
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo(`${ROTULO} ${eraEdicao ? 'atualizado' : 'salvo'}.`);
        versaoListas++;
        if (!eraEdicao) {
            nome = '';
            sigla = '';
            descricao = '';
            ocupacaoid = 0;
            competenciaids = [];
            certificacaoids = [];
            await atualizarCodigo();
        }
    }

    /** Cancela a edição: limpa a tela e volta ao cadastro novo. */
    function cancelar(): void {
        nome = '';
        codigo = '';
        sigla = '';
        descricao = '';
        ocupacaoid = 0;
        competenciaids = [];
        certificacaoids = [];
        erro = '';
        void atualizarCodigo();
        aoCancelar?.();
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">
        {editando ? `Editar: ${ROTULO}` : `Novo: ${ROTULO}`}
    </h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else if semBase}
        <p class="sys-vazio">
            Nenhuma ocupação cadastrada. Cadastre uma ocupação na etapa
            <strong>Ocupação</strong> para poder criar um perfil ocupacional.
        </p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <SeletorUnico rotulo="Ocupação" opcoes={opcoesOcupacoes} bind:selecionado={ocupacaoid}
                textoVazio="Nenhuma ocupação cadastrada." />

            <MultiSelect rotulo="Competências" opcoes={opcoesCompetencias}
                bind:selecionados={competenciaids} textoVazio="Nenhuma competência cadastrada." />

            <MultiSelect rotulo="Certificações" opcoes={opcoesCertificacoes}
                bind:selecionados={certificacaoids} textoVazio="Nenhuma certificação cadastrada." />

            <label class="sys-label" for="perf-nome">Nome</label>
            <input id="perf-nome" class="sys-input" type="text" required maxlength="255" bind:value={nome} />

            <label class="sys-label" for="perf-codigo">Código</label>
            <input id="perf-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} placeholder={`${PREFIXO}0001`} />
            <p class="sys-muted">Gerado automaticamente como {PREFIXO} + 4 números.</p>

            <label class="sys-label" for="perf-sigla">Sigla</label>
            <input id="perf-sigla" class="sys-input" type="text" maxlength="8"
                bind:value={sigla} placeholder="Até 8 caracteres" />

            <label class="sys-label" for="perf-descricao">Descrição</label>
            <textarea id="perf-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <div class="gs-rodape">
                {#if editando}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={cancelar}>Cancelar</button>
                {/if}
                <button type="submit" class="sys-btn sys-btn-primary" disabled={salvando} aria-busy={salvando}>
                    Salvar
                </button>
            </div>
        </form>

        <!-- Perfis cadastrados: a tabela da antiga seção Cadastrados, no fim do
             próprio formulário, com exportação, edição, detalhe e exclusão. -->
        <section class="gs-cadastrados-embutidos" aria-label="Perfis ocupacionais cadastrados">
            <hr class="gs-divisor" />
            <h4 class="gs-passo-subtitulo">Perfis ocupacionais cadastrados</h4>
            <ListaPerfisOcupacionais {config} versao={versaoListas} {aoEditar} {aoErro}
                aoSucesso={excluiu} {aoDetalhar} />
        </section>
    {/if}
</div>

<DialogoConfirmacao
    aberto={confirmar}
    titulo={editando ? 'Salvar alterações' : `Salvar ${ROTULO.toLowerCase()}`}
    mensagem={editando
        ? `Confirmar as alterações em "${nome}"? A gravação será registrada no histórico de auditoria.`
        : `Confirmar o cadastro de ${ROTULO.toLowerCase()} "${nome}"? A gravação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
