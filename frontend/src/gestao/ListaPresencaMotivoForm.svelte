<script lang="ts">
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { MotivoListaPresenca } from './types';
    import DialogoConfirmacao from './DialogoConfirmacao.svelte';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        registro?: MotivoListaPresenca | null;
        aoCancelar?: () => void;
    } = $props();

    let nome = $state('');
    let sigla = $state('');
    let codigo = $state('');
    let descricao = $state('');
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);

    /** Na criação, busca o próximo MTLP; na edição, usa o código já gravado. */
    onMount(async () => {
        if (registro) {
            nome = registro.name;
            sigla = registro.sigla;
            codigo = registro.code;
            descricao = registro.description ?? '';
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'lista_presenca_proximo_codigo', { campo: 'motivo' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = c.error;
        }
    });

    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        if (!nome.trim()) {
            erro = 'Informe o nome do motivo de ausência.';
            return;
        }
        if (!sigla.trim()) {
            erro = 'Informe a sigla do motivo de ausência.';
            return;
        }
        if (!codigo.trim()) {
            erro = 'Aguarde a geração do código do motivo.';
            return;
        }
        confirmar = true;
    }

    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const r = await operationApi(config.apiUrl, config.sesskey, 'lista_presenca_salvar', {
            entidade: 'motivo',
            id: registro?.id,
            name: nome.trim(),
            sigla: sigla.trim(),
            code: codigo.trim(),
            description: descricao,
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Motivo de ausência salvo.');
        if (!registro) {
            nome = '';
            sigla = '';
            descricao = '';
            const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
                'lista_presenca_proximo_codigo', { campo: 'motivo' });
            codigo = c.ok ? c.codigo : '';
        }
    }
</script>

<div class="gs-form">
    <h3 class="gs-passo-titulo">{registro ? 'Editar: Motivo de ausência' : 'Novo: Motivo de ausência'}</h3>

    {#if erro}
        <div class="sys-alert sys-alert-error" role="alert">{erro}</div>
    {/if}

    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <form class="gs-campos" onsubmit={pedirConfirmacao}>
            <label class="sys-label" for="gs-lpm-nome">Nome</label>
            <input id="gs-lpm-nome" class="sys-input" type="text" required maxlength="255"
                bind:value={nome} />

            <label class="sys-label" for="gs-lpm-sigla">Sigla</label>
            <input id="gs-lpm-sigla" class="sys-input" type="text" required maxlength="32"
                bind:value={sigla} />

            <label class="sys-label" for="gs-lpm-codigo">Código</label>
            <input id="gs-lpm-codigo" class="sys-input" type="text" required maxlength="32" readonly
                bind:value={codigo} />
            <p class="sys-muted">Gerado automaticamente como MTLP + 4 números.</p>

            <label class="sys-label" for="gs-lpm-descricao">Descrição</label>
            <textarea id="gs-lpm-descricao" class="sys-textarea" rows="4" bind:value={descricao}></textarea>

            <div class="gs-rodape">
                {#if registro && aoCancelar}
                    <button type="button" class="sys-btn sys-btn-outline" onclick={aoCancelar}>Cancelar</button>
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
    titulo="Salvar motivo de ausência"
    mensagem={`Salvar o motivo "${nome.trim()}" (${sigla.trim()})? A ação será registrada no histórico de auditoria.`}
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
