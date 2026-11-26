<script lang="ts">
    import CampoArquivado from '../lib/CampoArquivado.svelte';
    import { estaArquivado } from '../lib/arquivado';
    /**
     * Etapa Modalidade de check-list do fluxo de informes (§11).
     *
     * O cadastro é reutilizável: os itens são copiados para cada informe no
     * encaminhamento, então editar a modalidade depois não muda o que já foi enviada.
     */
    import { onMount } from 'svelte';
    import { operationApi } from '../lib/api';
    import type { ConfigApp } from '../lib/mount';
    import type { ModalidadeChecklistInforme } from '../lib/types';
    import CampoTitulo from '../lib/CampoTitulo.svelte';
    import CadastroModerno from './CadastroModerno.svelte';
    import DialogoConfirmacao from '../lib/DialogoConfirmacao.svelte';
    import ListaModalidadesChecklistInforme from './ListaModalidadesChecklistInforme.svelte';
    import Alerta from '../lib/ui/Alerta.svelte';
    import AvisoEdicao from '../lib/AvisoEdicao.svelte';
    import { moverItem, focarMover } from '../lib/ordenavel';
    import {
        ArrowDownOutline,
        ArrowUpOutline,
        ChevronDownOutline,
        ClipboardListOutline,
        DotsVerticalOutline,
    } from 'flowbite-svelte-icons';

    let {
        config,
        aoSalvo,
        registro = null,
        aoCancelar,
        aoErro,
        aoEditar,
    }: {
        config: ConfigApp;
        aoSalvo: (mensagem: string) => void;
        /** Modalidade em edição carregado pela lista; nulo cria um novo. */
        registro?: ModalidadeChecklistInforme | null;
        aoCancelar?: () => void;
        /** Erro e edição da lista embutida de modalidades cadastradas. */
        aoErro: (mensagem: string) => void;
        aoEditar: (modalidade: ModalidadeChecklistInforme) => void;
    } = $props();

    // Recarrega a lista embutida depois de salvar ou excluir uma modalidade.
    let versaoListas = $state(0);

    let codigo = $state('');
    let descricao = $state('');
    // Booleano do cadastro, padrão Não (false).
    let arquivado = $state(false);
    // Uma linha por item; a ordem da lista é a ordem da check-list.
    let itens = $state<string[]>(['']);
    let carregando = $state(true);
    let salvando = $state(false);
    let erro = $state('');
    let confirmar = $state(false);
    // Arraste dos itens (o mesmo desenho dos campos da modalidade de formulário).
    let arrastando = $state<number | null>(null);
    let alvo = $state<number | null>(null);
    let anuncio = $state('');

    // Padrão do formato de curso Moderno (CadastroModerno): os itens ficam no quadro
    // da direita e os números alimentam a barra e os indicadores.
    let itensPreenchidos = $derived(itens.filter((texto) => texto.trim() !== '').length);
    let camposPreenchidos = $derived([descricao.trim() !== '', itensPreenchidos > 0].filter(Boolean).length);

    /** Carrega o próximo código Modalidade_de_check-list_ na criação; na edição o código vem do registro. */
    onMount(async () => {
        if (registro) {
            codigo = registro.title;
            descricao = registro.description ?? '';
            arquivado = estaArquivado((registro as { arquivado?: unknown }).arquivado);
            itens = registro.itens.length ? registro.itens.map((item) => item.texto) : [''];
            carregando = false;
            return;
        }
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidade' });
        carregando = false;
        if (c.ok) {
            codigo = c.codigo;
        } else {
            erro = c.error;
        }
    });

    /** Acrescenta uma linha vazia no fim da lista de itens. */
    function adicionarItem(): void {
        itens = [...itens, ''];
    }

    /** Remove a linha do item; a numeração é recalculada pela própria lista. */
    function removerItem(indice: number): void {
        itens = itens.filter((_, atual) => atual !== indice);
    }

    /** Muda o item de posição (arraste e Subir/Descer); a ordem é a da check-list. */
    async function moverParaPosicao(de: number, para: number, botao?: 'cima' | 'baixo'): Promise<void> {
        const nova = moverItem(itens, de, para);
        if (nova === itens) return;
        itens = nova;
        anuncio = `Item na posição ${para + 1} de ${itens.length}.`;
        if (botao) await focarMover(`gs-mc-item-${para}`, botao);
    }

    function iniciarArraste(evento: DragEvent, indice: number): void {
        arrastando = indice;
        evento.dataTransfer?.setData('text/plain', `item:${indice}`);
        if (evento.dataTransfer) evento.dataTransfer.effectAllowed = 'move';
    }

    function sobreItem(evento: DragEvent, indice: number): void {
        if (arrastando === null) return;
        evento.preventDefault();
        alvo = indice;
    }

    function soltarItem(evento: DragEvent, indice: number): void {
        if (arrastando === null) return;
        evento.preventDefault();
        void moverParaPosicao(arrastando, indice);
        encerrarArraste();
    }

    function encerrarArraste(): void {
        arrastando = null;
        alvo = null;
    }

    /** Valida código e itens antes de abrir a confirmação de gravação. */
    function pedirConfirmacao(evento: SubmitEvent): void {
        evento.preventDefault();
        erro = '';
        // O Título fica no formulário e vazio é aceito: o serviço gera o próximo (§6).
        if (!itens.some((texto) => texto.trim() !== '')) {
            erro = 'Cadastre ao menos um item na check-list.';
            return;
        }
        if (itens.some((texto) => texto.trim() === '')) {
            erro = 'Preencha o texto de todos os itens ou remova a linha em branco.';
            return;
        }
        confirmar = true;
    }

    /** Grava a modalidade; a API revalida os itens e o código. */
    async function salvar(): Promise<void> {
        confirmar = false;
        salvando = true;
        erro = '';
        const lista = itens.map((texto) => texto.trim()).filter((texto) => texto !== '');
        const r = await operationApi(config.apiUrl, config.sesskey, 'informe_modalidade_salvar', {
            id: registro?.id ?? 0,
            title: codigo.trim(),
            description: descricao.trim(),
            arquivado,
            itens: lista.map((texto) => ({ texto })),
        });
        salvando = false;
        if (!r.ok) {
            erro = r.error;
            return;
        }
        aoSalvo('Modalidade de check-list salva.');
        versaoListas++;
        if (registro) {
            return;
        }
        // Na criação o componente continua montado: limpa os campos e busca o
        // próximo Modalidade_de_check-list_ para não tentar gravar o mesmo código de novo.
        itens = [''];
        descricao = '';
        arquivado = false;
        const c = await operationApi<{ codigo: string }>(config.apiUrl, config.sesskey,
            'informe_proximo_codigo', { campo: 'modalidade' });
        codigo = c.ok ? c.codigo : '';
    }

    /** Limpa o preenchimento mantendo o código já sugerido. */
    function limpar(): void {
        descricao = '';
        arquivado = false;
        itens = [''];
        erro = '';
    }

    /** Exclusão na lista embutida: recarrega os cadastros e avisa pelo toast. */
    function excluiu(mensagem: string): void {
        versaoListas++;
        aoSalvo(mensagem);
    }
</script>

{#snippet icone()}<ClipboardListOutline />{/snippet}

<div class="gs-acesso">
    {#if carregando}
        <p class="sys-muted" role="status" aria-busy="true">Carregando…</p>
    {:else}
        <!-- Padrão do formato de curso Moderno: casca CadastroModerno (gs-md-*). -->
        <CadastroModerno idTitulo="gs-mc-titulo"
            titulo={registro ? `Editar modalidade de check-list: ${codigo}` : 'Nova modalidade de check-list'}
            raiz="Modalidade de check-list" {icone}
            selos={[
                { texto: registro ? 'Em edição' : 'Novo cadastro', tom: registro ? 'aviso' : 'info' },
                { texto: `${itensPreenchidos} ${itensPreenchidos === 1 ? 'item' : 'itens'}`, tom: itensPreenchidos > 0 ? 'neutro' : 'aviso' },
                { texto: arquivado ? 'Arquivado' : 'Ativo', tom: arquivado ? 'neutro' : 'sucesso' },
            ]}
            nota={descricao.trim()}
            preenchidos={camposPreenchidos} campos={2}
            seletor={editorItens} tituloSeletor="Itens da check-list"
            indicadores={[
                { rotulo: 'Itens', texto: `${itensPreenchidos} / ${itens.length}`,
                    percentual: itens.length > 0 ? Math.round((itensPreenchidos * 100) / itens.length) : null },
                { rotulo: 'Campos', texto: `${camposPreenchidos} / 2`, percentual: Math.round((camposPreenchidos * 100) / 2) },
            ]}
            {topo} {acoes} aoEnviar={pedirConfirmacao}>
            {#snippet dados()}
                <!-- Título no próprio formulário (exceção ao §6). -->
                <CampoTitulo id="gs-mc-titulo-campo" bind:valor={codigo} prefixo="Modalidade_de_check-list_" ajuda={false} />
                <label class="sys-label" for="gs-mc-descricao">Descrição</label>
                <textarea id="gs-mc-descricao" class="sys-area-texto" rows="3"
                    bind:value={descricao}></textarea>
                <CampoArquivado id="gs-mc-arquivado" bind:arquivado />
            {/snippet}
        </CadastroModerno>
    {/if}

    {#if !carregando}
        <!-- Modalidades cadastradas: a tabela da antiga seção Cadastrados, no fim da
             etapa, com exportação, edição e exclusão. -->
        <details class="sys-cartao gs-novo-card">
            <summary class="gs-novo-resumo gs-lista-resumo">
                <h4 class="gs-passo-subtitulo">Modalidades de check-list cadastrados</h4>
                <span class="gs-novo-seta" aria-hidden="true"><ChevronDownOutline /></span>
            </summary>
            <div class="sys-cartao-corpo gs-lista-corpo">
                <ListaModalidadesChecklistInforme {config} versao={versaoListas} {aoEditar} {aoErro}
                    aoSucesso={excluiu} />
            </div>
        </details>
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

{#snippet editorItens()}
    <ul class="gs-ordenavel-lista" aria-label="Itens da check-list">
    {#each itens as _texto, indice (indice)}
        <li class="gs-ordenavel-item"
            class:gs-ordenavel-arrastando={arrastando === indice}
            class:gs-ordenavel-alvo={alvo === indice && arrastando !== indice}
            draggable="true"
            ondragstart={(evento) => iniciarArraste(evento, indice)}
            ondragover={(evento) => sobreItem(evento, indice)}
            ondrop={(evento) => soltarItem(evento, indice)}
            ondragend={encerrarArraste}>
            <span class="gs-ordenavel-alca" aria-hidden="true"><DotsVerticalOutline /></span>
            <span class="gs-ordenavel-posicao" aria-hidden="true">{indice + 1}</span>
            <div class="gs-ordenavel-campo">
                <label class="sys-label" for={`gs-mc-item-${indice}`}>Texto do item {indice + 1}</label>
                <input id={`gs-mc-item-${indice}`} class="sys-campo" type="text" required maxlength="500"
                    bind:value={itens[indice]} />
            </div>
            <div class="gs-ordenavel-mover">
                <button type="button" id={`gs-mc-item-${indice}-cima`}
                    class="sys-botao sys-botao-contorno sys-botao-xs"
                    aria-label={`Subir o item ${indice + 1}`}
                    disabled={indice === 0}
                    onclick={() => void moverParaPosicao(indice, indice - 1, 'cima')}>
                    <ArrowUpOutline />
                </button>
                <button type="button" id={`gs-mc-item-${indice}-baixo`}
                    class="sys-botao sys-botao-contorno sys-botao-xs"
                    aria-label={`Descer o item ${indice + 1}`}
                    disabled={indice === itens.length - 1}
                    onclick={() => void moverParaPosicao(indice, indice + 1, 'baixo')}>
                    <ArrowDownOutline />
                </button>
            </div>
            <button type="button" class="sys-botao sys-botao-contorno sys-botao-perigo sys-botao-sm"
                disabled={itens.length <= 1} onclick={() => removerItem(indice)}>
                Remover<span class="sr-only"> o item {indice + 1}</span>
            </button>
        </li>
    {/each}
    </ul>
    <p class="sr-only" role="status" aria-live="polite">{anuncio}</p>
    <div class="gs-acesso-acoes">
        <button type="button" class="sys-botao sys-botao-contorno sys-botao-sm" onclick={adicionarItem}>
            Acrescentar item
        </button>
    </div>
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
    titulo="Salvar modalidade de check-list"
    mensagem={`Salvar a modalidade de check-list "${codigo.trim() || 'Modalidade_de_check-list_ (próximo número)'}" com ${itens.filter((texto) => texto.trim() !== '').length} item(ns)? A ação será registrada no histórico de auditoria.`}
    textoConfirmar="Salvar"
    aoConfirmar={salvar}
    aoCancelar={() => (confirmar = false)}
/>
