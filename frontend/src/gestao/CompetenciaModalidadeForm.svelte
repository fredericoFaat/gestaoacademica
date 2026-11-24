<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Modalidade de competência (§6/§16): cadastro de etapa única com **sigla**
     * opcional, **descrição** opcional e **Título** — o código
     * `Modalidade_de_competência_` + 4 números, editável no modal de
     * confirmação. A etapa não pede Nome: o Título é o rótulo do registro.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CompetenciaModalidade } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import { ShapesOutline } from 'flowbite-svelte-icons';
    import CadastroPlano from './CadastroPlano.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: CompetenciaModalidade | null;
        aoCancelar?: () => void;
    } = $props();

    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Competências com as modalidades delas: o "Usado por" da modalidade em edição.
    let competenciasCadastradas = $state<{ title: string; modalidadeids: number[] }[]>([]);
    let usadoPor = $derived(
        registro
            ? competenciasCadastradas
                .filter((c) => c.modalidadeids.includes(Number(registro.id)))
                .map((c) => c.title)
            : [],
    );
    let camposPreenchidos = $derived([sigla.trim() !== '', descricao.trim() !== ''].filter(Boolean).length);

    /** Lê as competências para o quadro "Usado por" (falha não bloqueia o cadastro). */
    async function carregarCompetencias(): Promise<void> {
        const r = await operationApi<{ competencias: { title: string; modalidadeids?: number[] }[] }>(
            config.apiUrl, config.sesskey, 'competencia_listar');
        if (r.ok) {
            competenciasCadastradas = (r.competencias ?? []).map((c) => ({
                title: c.title,
                modalidadeids: (c.modalidadeids ?? []).map(Number),
            }));
        }
    }

    /** Carrega o próximo código quando o cadastro é novo. */
    onMount(async () => {
        void carregarCompetencias();
        if (registro) {
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            carregando = false;
            return;
        }
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_proximo_codigo');
        carregando = false;
        if (r.ok) {
            codigo = r.codigo;
        } else {
            erro = r.error;
        }
    });

    /** Valida os campos e abre a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        const erroSigla = validarSigla(sigla);
        if (erroSigla) {
            erro = erroSigla;
            return;
        }
        confirmar = true;
    }

    /** Grava a modalidade; o código pode ter sido editado na tela. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_salvar', {
                id: registro?.id ?? 0,
                title: codigo.trim(),
                sigla: sigla.trim(),
                description: descricao.trim(),
                arquivado,
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de competência salva.');
        if (registro) {
            // Ao editar, o formulário continua aberto com o que ficou gravado.
            return;
        }
        // Na criação o componente continua montado: limpa e busca o próximo código.
        sigla = '';
        descricao = '';
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Limpa o preenchimento e busca o próximo Título. */
    async function limpar(): Promise<void> {
        sigla = '';
        descricao = '';
        arquivado = false;
        erro = '';
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'competencia_modalidade_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Erros do formulário também chegam pela prop do App (toast do topo). */
    function mostrarErro(mensagem: string): void {
        erro = mensagem;
        aoErro(mensagem);
    }
</script>

{#snippet icone()}<ShapesOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-cm-titulo"
            titulo={registro ? `Editar modalidade de competência: ${codigo}` : 'Nova modalidade de competência'}
            raiz="Modalidade de competência" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: sigla.trim() ? `Sigla ${sigla.trim()}` : 'Sem sigla', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={2}
            usadoPor={{
                titulo: 'Competências que usam a modalidade',
                itens: usadoPor,
                vazio: registro ? 'Nenhuma competência usa esta modalidade.' : 'A modalidade ainda não foi salva.',
            }}
            indicadores={[
                { rotulo: 'Competências', texto: String(usadoPor.length) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 2`, percentual: Math.round((camposPreenchidos * 100) / 2) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-cm-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_competência_" />
                <label class="sys-label" for="gs-cm-sigla">Sigla</label>
                <input id="gs-cm-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-cm-descricao">Descrição</label>
                <textarea id="gs-cm-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-cm-arquivado" bind:arquivado />
            {/snippet}
        </CadastroPlano>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <!-- O formulário do Novo e o de edição são o mesmo: a faixa vermelha
             avisa que o Salvar substitui o cadastro em edição. -->
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar modalidade de competência"
    mensagem={`Salvar "${codigo.trim() || 'Modalidade_de_competência_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
