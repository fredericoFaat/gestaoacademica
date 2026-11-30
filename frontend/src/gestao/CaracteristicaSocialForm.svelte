<script lang="ts">
    /**
     * Característica social: cadastro de etapa única com **Título**
     * (`Característica_social_` + 4 números, editável no próprio formulário),
     * **sigla** e **descrição** opcionais e arquivado. A característica é avaliada
     * pelas perguntas de escala dos formulários do tipo Enquete (o "Relacionar com"
     * da pergunta); o "Usado por" mostra quantas perguntas a avaliam.
     */
    import { onMount } from 'svelte';
    import { UserHeadsetOutline } from 'flowbite-svelte-icons';
    import { operationApi } from '../lib/api';
    import { estaArquivado } from '../lib/arquivado';
    import { MAX_SIGLA, validarSigla } from '../lib/sigla';
    import type { ConfigApp } from '../lib/mount';
    import type { CaracteristicaSocial } from '../lib/types';
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import CadastroModerno from './CadastroModerno.svelte';

    let { config, aoSalvo, aoErro, registro = null, aoCancelar }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        aoErro: (mensagem: string) => void;
        registro?: CaracteristicaSocial | null;
        aoCancelar?: () => void;
    } = $props();

    let codigo = $state('');
    let sigla = $state('');
    let descricao = $state('');
    let arquivado = $state(false);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    let camposPreenchidos = $derived([sigla.trim() !== '', descricao.trim() !== ''].filter(Boolean).length);

    async function proximoCodigo(): Promise<void> {
        const r = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey, 'caracteristica_social_proximo_codigo');
        codigo = r.ok ? r.codigo : '';
    }

    onMount(async () => {
        if (registro) {
            codigo = registro.title;
            sigla = registro.sigla ?? '';
            descricao = registro.description ?? '';
            arquivado = estaArquivado(registro.arquivado);
        } else {
            await proximoCodigo();
        }
        carregando = false;
    });

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = validarSigla(sigla) ?? '';
        if (!erro) {
            confirmar = true;
        }
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi<{ id: number }>(config.apiUrl, config.sesskey, 'caracteristica_social_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            sigla: sigla.trim(),
            description: descricao.trim(),
            arquivado,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            aoErro(r.error);
            return;
        }
        aoSalvo('Característica social salva.');
        if (!registro) {
            await limpar();
        }
    }

    async function limpar(): Promise<void> {
        sigla = '';
        descricao = '';
        arquivado = false;
        erro = '';
        await proximoCodigo();
    }
</script>

{#snippet icone()}<UserHeadsetOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <CadastroModerno idTitulo="gs-cs-titulo"
            titulo={registro ? `Editar característica social: ${codigo}` : 'Nova característica social'}
            raiz="Característica social" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: sigla.trim() ? `Sigla ${sigla.trim()}` : 'Sem sigla', tom: 'neutro' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={2}
            usadoPor={registro ? {
                titulo: 'Perguntas de formulário que a avaliam',
                itens: (registro.perguntas ?? 0) > 0 ? [`${registro.perguntas} pergunta(s) de escala`] : [],
                vazio: 'Nenhuma pergunta relaciona esta característica ainda.',
            } : null}
            indicadores={[
                { rotulo: 'Perguntas', texto: String(registro?.perguntas ?? 0) },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 2`, percentual: Math.round((camposPreenchidos * 100) / 2) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <CampoTitulo id="gs-cs-titulo-campo" bind:valor={codigo} prefixo="Característica_social_" ajuda={false} />
                <label class="sys-label" for="gs-cs-sigla">Sigla</label>
                <input id="gs-cs-sigla" class="sys-campo" type="text" maxlength={MAX_SIGLA}
                    bind:value={sigla} placeholder="Até 8 caracteres" />
                <label class="sys-label" for="gs-cs-descricao">Descrição</label>
                <textarea id="gs-cs-descricao" class="sys-area-texto" rows="4" bind:value={descricao}
                    placeholder="Ex.: capacidade de influenciar e coordenar pessoas"></textarea>
                <CampoArquivado id="gs-cs-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}
</div>

{#snippet topo()}
    {#if erro}
        <Alerta tom="erro" papel="alert">{erro}</Alerta>
    {/if}
    {#if registro}
        <AvisoEdicao {registro} />
    {/if}
{/snippet}

{#snippet acoes()}
    {#if registro && aoCancelar}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={aoCancelar}>Cancelar</button>
    {:else}
        <button type="button" class="sys-botao sys-botao-contorno" onclick={limpar}>Limpar</button>
    {/if}
    <button type="submit" class="sys-botao sys-botao-primario" disabled={salvando} aria-busy={salvando}>Salvar</button>
{/snippet}

<DialogoConfirmacao
    aberto={confirmar}
    titulo="Salvar característica social"
    mensagem={`Salvar "${codigo.trim() || 'Característica_social_ (próximo número)'}"? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
