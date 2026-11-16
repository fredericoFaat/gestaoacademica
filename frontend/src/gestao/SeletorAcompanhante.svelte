<script lang="ts">
    /**
     * Usuário que acompanha o fluxo (§11, "Fora do fluxo").
     *
     * A marcação é da **modalidade de fluxo**: quando a modalidade escolhida no
     * informe, no aviso, na enquete, na lista de presença ou no diário de
     * instrução está marcada "Fora do fluxo", o formulário mostra este dropdown.
     * A fila continua a da modalidade — análise e arquivamento seguem para os
     * responsáveis —; o que muda é o acompanhamento: quem encaminha fica como a
     * origem e o escolhido acompanha o registro pela caixa de saída.
     *
     * Os participantes dos grupos (`usuarios_buscar` com `emgrupo`) só são lidos
     * na primeira vez que o seletor aparece. O servidor revalida a escolha
     * (`tarefas::acompanhamento()`).
     */
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import SeletorUnico from './SeletorUnico.svelte';

    type Usuario = { id: number; nome: string };

    let {
        config,
        ativo,
        acompanhanteid = $bindable(0),
        desabilitado = false,
        nomeAtual = '',
        mostrarExplicacao = true,
    }: {
        config: ConfigApp;
        /** A modalidade de fluxo escolhida está marcada "Fora do fluxo". */
        ativo: boolean;
        acompanhanteid?: number;
        desabilitado?: boolean;
        /** Nome do acompanhante já gravado (edição), quando não estiver na lista. */
        nomeAtual?: string;
        /** Texto de apoio sob o dropdown; o informe o dispensa. */
        mostrarExplicacao?: boolean;
    } = $props();

    let usuarios = $state<Usuario[]>([]);
    let carregado = $state(false);
    let erro = $state('');

    // Lê a lista só quando o seletor aparece; trocar para uma modalidade normal
    // zera a escolha, para o payload não levar um acompanhante que não vale.
    $effect(() => {
        if (!ativo) {
            if (!desabilitado && acompanhanteid !== 0) acompanhanteid = 0;
            return;
        }
        if (!carregado) {
            carregado = true;
            void carregar();
        }
    });

    async function carregar(): Promise<void> {
        const r = await operationApi<{ usuarios: Usuario[] }>(
            config.apiUrl, config.sesskey, 'usuarios_buscar', { emgrupo: true });
        if (!r.ok) {
            erro = r.error;
            return;
        }
        let lista = r.usuarios;
        if (acompanhanteid > 0 && !lista.some((usuario) => usuario.id === acompanhanteid)) {
            lista = [...lista, { id: acompanhanteid, nome: nomeAtual || `#${acompanhanteid}` }];
        }
        usuarios = lista;
    }
</script>

{#if ativo}
    <div class="gs-acompanhante">
        <SeletorUnico rotulo="Usuário que acompanhará o fluxo" opcoes={usuarios}
            bind:selecionado={acompanhanteid} {desabilitado}
            textoVazio={erro || 'Nenhum participante de grupo cadastrado.'}
            placeholder="Selecione o usuário…" />
        {#if mostrarExplicacao}
            <p class="sys-muted">
                A modalidade de fluxo escolhida está marcada <strong>Fora do fluxo</strong>: você fica
                registrado como a origem e deixa de acompanhar o registro — ele só chega à sua caixa
                se você tiver uma tarefa do fluxo (análise ou arquivamento). O usuário escolhido passa
                a acompanhá-lo e o recebe na caixa de saída.
            </p>
        {/if}
    </div>
{/if}

<style>
    .gs-acompanhante {
        display: grid;
        gap: 0.35rem;
    }
</style>
