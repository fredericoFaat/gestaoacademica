<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Metodologia didática (§16): sigla, Título (código Metodologia_, editável
     * no modal de confirmação), a **descrição** opcional e a **imagem do passo a
     * passo**. A etapa não pede Nome.
     *
     * A imagem substituiu o HTML: ela é enviada pelo `SeletorAnexo` para o
     * rascunho do usuário, conferida no servidor (formato, 2 MB e dimensões
     * mínimas de 1200 × 675 px) e só entra na área do plugin na gravação.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { Metodologia } from '../lib/types';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroPlano from './CadastroPlano.svelte';
    import SeletorAnexo from './SeletorAnexo.svelte';
    import { LightbulbOutline } from 'flowbite-svelte-icons';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';

    let {
        config,
        aoSalvo,
        aoErro,
        registro = null,
        aoCancelar,
        aoEditar,
        aoDetalhar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        /** Registro em edição carregado pela lista; nulo cria um novo. */
        registro?: Metodologia | null;
        aoCancelar?: () => void;
        /** Edição aberta pela lista de cadastradas. */
        aoEditar: (registro: Metodologia) => void;
        /** Detalhe somente leitura aberto pela lista (elevado ao App em §12). */
        aoDetalhar: (registro: Metodologia, gatilho: HTMLElement) => void;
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
    // Recarrega a lista de cadastrados depois de salvar ou excluir um registro.
    let versaoListas = $state(0);
    // Imagem: rascunho enviado pelo seletor e URL do que já está gravado.
    let draftitemid = $state(0);
    let enviandoImagem = $state(false);
    let imagemUrl = $state('');
    let seletor: { limpar: () => void } | null = $state(null);
    // Padrão do plano de aprendizagem (CadastroPlano): números da barra e dos indicadores.
    let temImagem = $derived(draftitemid > 0 || imagemUrl !== '');
    let camposPreenchidos = $derived([sigla.trim() !== '', descricao.trim() !== '', temImagem].filter(Boolean).length);

    /** Carrega o próximo código quando o cadastro é novo. */
    onMount(async () => {
        if (registro) {
            // Edição: o código vem do registro e o backend aceita o valor editado.
            sigla = registro.sigla ?? '';
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            imagemUrl = registro.imagemurl ?? '';
            carregando = false;
            return;
        }
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'metodologia_proximo_codigo');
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
        // A imagem é o conteúdo do passo a passo: sem rascunho e sem imagem
        // gravada o servidor também recusa, mas avisar aqui evita a ida à API.
        if (!draftitemid && !imagemUrl) {
            erro = 'Envie a imagem do passo a passo da metodologia.';
            return;
        }
        confirmar = true;
    }

    /** Grava a metodologia; o código pode ter sido editado na tela. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number; registro: Metodologia }>(config.apiUrl, config.sesskey,
            'metodologia_salvar', {
                id: registro?.id ?? 0,
                title: codigo.trim(),
                description: descricao.trim(),
                arquivado,
                sigla: sigla.trim(),
                draftitemid,
            });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Metodologia didática salva.');
        versaoListas++;
        // A resposta traz o registro já com a URL da imagem gravada.
        imagemUrl = r.registro?.imagemurl ?? '';
        draftitemid = 0;
        seletor?.limpar();
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo código para não tentar gravar o mesmo de novo.
        await limpar();
    }

    /** Limpa o preenchimento e busca o próximo Título. */
    async function limpar(): Promise<void> {
        sigla = '';
        descricao = '';
        arquivado = false;
        imagemUrl = '';
        draftitemid = 0;
        erro = '';
        seletor?.limpar();
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'metodologia_proximo_codigo');
        codigo = c.ok ? c.codigo : '';
    }

    /** Exclusão na lista: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

{#snippet icone()}<LightbulbOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do plano de aprendizagem: casca CadastroPlano (gs-pa-*). -->
        <CadastroPlano idTitulo="gs-md-titulo"
            titulo={registro ? `Editar metodologia didática: ${codigo}` : 'Nova metodologia didática'}
            raiz="Metodologia didática" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: sigla.trim() ? `Sigla ${sigla.trim()}` : 'Sem sigla', tom: 'neutro' },
                draftitemid ? { texto: 'Imagem nova enviada', tom: 'info' }
                    : imagemUrl ? { texto: 'Com imagem', tom: 'sucesso' }
                        : { texto: 'Sem imagem', tom: 'aviso' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={3}
            seletor={passoAPasso} tituloSeletor="Passo a passo"
            indicadores={[
                { rotulo: 'Imagem', texto: temImagem ? 'Enviada' : 'Pendente' },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 3`, percentual: Math.round((camposPreenchidos * 100) / 3) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-md-titulo-campo" bind:valor={codigo} prefixo="Metodologia_" />
                <label class="sys-label" for="gs-md-sigla">Sigla</label>
                <input id="gs-md-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-md-descricao">Descrição</label>
                <textarea id="gs-md-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-md-arquivado" bind:arquivado />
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

{#snippet passoAPasso()}
    <SeletorAnexo bind:this={seletor} {config} finalidade="metodologia"
        rotulo="Imagem do passo a passo"
        dica="PNG, JPG ou WEBP · até 2 MB · mínimo 1200 × 675 px"
        extensoes={['png', 'jpg', 'jpeg', 'webp']} tamanhoMaximo={2 * 1024 * 1024}
        bind:draftitemid bind:enviando={enviandoImagem}
        aoErro={(mensagem) => (erro = mensagem)} aoEscolher={() => (erro = '')} />

    {#if imagemUrl}
        <h4 class="gs-passo-subtitulo">
            {draftitemid ? 'Imagem atual (será substituída)' : 'Imagem atual'}
        </h4>
        <figure class="gs-metodologia-imagem">
            <img src={imagemUrl} alt="Passo a passo da metodologia" />
        </figure>
    {:else}
        <p class="sys-vazio">Sem imagem: envie o passo a passo acima para ver a prévia.</p>
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario"
        disabled={salvando || enviandoImagem} aria-busy={salvando}>
        Salvar
    </button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar metodologia didática"
    mensagem={`Salvar "${codigo.trim() || 'Metodologia_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>

<style>
    .gs-metodologia-imagem {
        margin: 0;
        border: 1px solid var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        padding: 0.5rem;
        overflow-x: auto;
    }

    /* A imagem ocupa a largura útil do formulário e deixa o texto legível. */
    .gs-metodologia-imagem :global(img) {
        display: block;
        width: 100%;
        height: auto;
        border-radius: calc(var(--sys-raio) - 0.25rem);
    }
</style>
