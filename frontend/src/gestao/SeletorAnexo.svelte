<script lang="ts">
    import Selo from '../lib/ui/Selo.svelte';
    import type { ConfigApp } from '../lib/mount';

    // Seletor de arquivo padrão do plugin (AGENTS.md §6): input nativo escondido,
    // área desenhada pelo label, envio para o rascunho e devolução do draftitemid.
    let {
        config,
        rotulo = 'Anexo',
        dica = 'PDF, DOC, DOCX, ODT, JPG ou PNG.',
        extensoes = ['pdf', 'doc', 'docx', 'odt', 'jpg', 'jpeg', 'png'],
        tamanhoMaximo = 10 * 1024 * 1024,
        draftitemid = $bindable(0),
        enviando = $bindable(false),
        desabilitado = false,
        aoErro,
        aoEscolher,
    }: {
        config: ConfigApp;
        /** Rótulo visível acima da área. */
        rotulo?: string;
        /** Dica abaixo do nome do arquivo: formatos, limite e se é opcional. */
        dica?: string;
        /** Extensões aceitas, sem o ponto. */
        extensoes?: string[];
        /** Limite em bytes (padrão: 10 MB). */
        tamanhoMaximo?: number;
        /** Id do rascunho no Moodle; 0 quando não há anexo. */
        draftitemid?: number;
        /** Upload em andamento: o formulário desabilita o envio enquanto for true. */
        enviando?: boolean;
        desabilitado?: boolean;
        aoErro?: (mensagem: string) => void;
        /** Chamado ao escolher um arquivo, antes da validação: limpa o aviso anterior. */
        aoEscolher?: () => void;
    } = $props();

    let arquivo = $state<File | null>(null);
    let nomeArquivo = $state('');
    let entradaArquivo: HTMLInputElement | undefined = $state();
    // Arquivo sendo arrastado sobre a área: realce do alvo de soltura.
    let arrastando = $state(false);
    // Último arquivo já recebido: evita tratar o mesmo drop duas vezes (o input
    // nativo pode receber o arquivo do drop e disparar o change antes do drop).
    let processado: File | null = null;
    const uploadUrl = $derived(config.apiUrl.replace(/api\.php$/, 'upload.php'));
    const uid = $props.id();

    /** Limpa a seleção e o rascunho ainda não gravado; o formulário chama ao salvar. */
    export function limpar(): void {
        arquivo = null;
        nomeArquivo = '';
        draftitemid = 0;
        if (entradaArquivo) entradaArquivo.value = '';
    }

    /** Escolha pelo diálogo do navegador: o arquivo vem do input nativo. */
    function enviarArquivo(evento: Event): void {
        const campo = evento.currentTarget as HTMLInputElement;
        const escolhido = campo.files?.[0] ?? null;
        void processarArquivo(escolhido);
    }

    /**
     * Arrastar e soltar: O drop fica no wrapper `.gs-anexo`, nunca no
     * `<label for>` — o label já tem comportamento nativo de input de arquivo
     * e, com o drop nele, o navegador disparava um segundo caminho (input
     * preenchido + change) e o envio ia duas vezes, uma delas falhando.
     */
    function sobreArrasto(evento: DragEvent): void {
        if (desabilitado || enviando) return;
        evento.preventDefault();
        if (evento.dataTransfer) evento.dataTransfer.dropEffect = 'copy';
        arrastando = true;
    }

    function sairArrasto(evento: DragEvent): void {
        // dragleave também dispara ao passar por elementos filhos: só encerra
        // o realce quando o ponteiro realmente saiu da área.
        const area = evento.currentTarget as HTMLElement;
        if (evento.relatedTarget && area.contains(evento.relatedTarget as Node)) return;
        arrastando = false;
    }

    function soltarArrasto(evento: DragEvent): void {
        evento.preventDefault();
        evento.stopPropagation();
        arrastando = false;
        if (desabilitado || enviando) return;
        const solto = evento.dataTransfer?.files?.[0] ?? null;
        // Soltar outra coisa (texto, link) não pode apagar o anexo já enviado.
        if (!solto || solto === processado) return;
        // O arquivo passa para o input nativo e segue o mesmo handler do change:
        // um envio só, e o input fica dono do File depois que o drop termina.
        if (entradaArquivo && entregarAoInput(solto)) return;
        void processarArquivo(solto);
    }

    /**
     * Copia o arquivo solto para o input nativo e dispara o change.
     *
     * @returns true quando o input assumiu o arquivo; false quando o navegador
     *     não permite montar a lista (aí o arquivo vai direto para o envio).
     */
    function entregarAoInput(solto: File): boolean {
        try {
            const transferencia = new DataTransfer();
            transferencia.items.add(solto);
            entradaArquivo!.files = transferencia.files;
        } catch {
            return false;
        }
        entradaArquivo!.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }

    /** Envia o anexo para a área de rascunho e guarda o itemid para a gravação. */
    async function processarArquivo(escolhido: File | null): Promise<void> {
        processado = escolhido;
        arquivo = escolhido;
        nomeArquivo = escolhido?.name ?? '';
        draftitemid = 0;
        if (!escolhido) return;
        aoEscolher?.();

        if (escolhido.size > tamanhoMaximo) {
            aoErro?.(`O anexo deve ter no máximo ${Math.round(tamanhoMaximo / 1048576)} MB.`);
            limpar();
            return;
        }
        const extensao = escolhido.name.split('.').pop()?.toLowerCase() ?? '';
        if (!extensoes.includes(extensao)) {
            aoErro?.(`Anexe um arquivo ${extensoes.map((e) => e.toUpperCase()).join(', ')}.`);
            limpar();
            return;
        }

        const corpo = new FormData();
        corpo.append('sesskey', config.sesskey);
        corpo.append('arquivo', escolhido);
        enviando = true;
        try {
            const resposta = await fetch(uploadUrl, { method: 'POST', credentials: 'same-origin', body: corpo });
            // Resposta fora do contrato (HTML de erro, redirecionamento) precisa
            // aparecer com o status: o erro genérico escondia a causa.
            let dados: { ok: boolean; draftitemid?: number; error?: string } | null = null;
            try {
                dados = await resposta.json();
            } catch {
                dados = null;
            }
            if (!dados) {
                aoErro?.(`Não foi possível enviar o anexo (HTTP ${resposta.status}).`);
                limpar();
                return;
            }
            if (!dados.ok || !dados.draftitemid) {
                aoErro?.(dados.error ?? 'Não foi possível enviar o anexo.');
                limpar();
                return;
            }
            draftitemid = dados.draftitemid;
        } catch {
            aoErro?.('Não foi possível enviar o anexo.');
            limpar();
        } finally {
            enviando = false;
        }
    }

    function tamanho(bytes: number): string {
        return bytes >= 1048576
            ? `${(bytes / 1048576).toFixed(1)} MB`
            : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }
</script>

<div class="gs-anexo" class:gs-anexo-arrastando={arrastando} role="group"
    ondragover={sobreArrasto} ondragleave={sairArrasto} ondrop={soltarArrasto}>
    <span class="sys-label" id={`gs-anexo-${uid}-rotulo`}>{rotulo}</span>
    <input id={`gs-anexo-${uid}-campo`} class="gs-anexo-campo" type="file" bind:this={entradaArquivo}
        accept={extensoes.map((e) => `.${e}`).join(',')} onchange={enviarArquivo} disabled={desabilitado}
        aria-labelledby={`gs-anexo-${uid}-rotulo`} aria-describedby={`gs-anexo-${uid}-dica`} />
    <label class="gs-anexo-area" for={`gs-anexo-${uid}-campo`}>
        <span class="gs-anexo-icone" aria-hidden="true">
            <svg viewBox="0 0 24 24" focusable="false">
                <path d="M12 3v12" />
                <path d="m17 8-5-5-5 5" />
                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
            </svg>
        </span>
        <span class="gs-anexo-texto">
            <strong class="gs-anexo-nome">{nomeArquivo || 'Selecionar arquivo'}</strong>
            <span class="sys-muted" id={`gs-anexo-${uid}-dica`}>{dica}</span>
        </span>
        <span class="sys-botao sys-botao-contorno sys-botao-sm gs-anexo-botao">
            {nomeArquivo ? 'Trocar' : 'Escolher'}
        </span>
    </label>
    {#if enviando}
        <p class="sys-muted" role="status" aria-busy="true">Enviando o anexo…</p>
    {:else if nomeArquivo && draftitemid}
        <p class="gs-arquivo-ok">
            <Selo tom="sucesso">Anexado</Selo>
            <span class="gs-anexo-nome">{nomeArquivo}{#if arquivo} · {tamanho(arquivo.size)}{/if}</span>
            <button type="button" class="sys-botao sys-botao-fantasma sys-botao-xs" disabled={desabilitado}
                onclick={limpar}>Remover</button>
        </p>
    {/if}
</div>

<style>
    .gs-anexo {
        display: grid;
        gap: 0.4rem;
    }
    /* O input nativo fica acessível pelo teclado, mas quem desenha a área é o label. */
    .gs-anexo-campo {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: -1px;
        padding: 0;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    .gs-anexo-area {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.75rem 0.9rem;
        border: 1px dashed var(--color-base-300);
        border-radius: var(--sys-raio);
        background: var(--sys-superficie);
        cursor: pointer;
        transition: border-color 0.15s ease, background-color 0.15s ease;
    }
    .gs-anexo-area:hover {
        border-color: var(--sys-dark);
    }
    .gs-anexo.gs-anexo-arrastando .gs-anexo-area {
        border-style: solid;
        border-color: var(--sys-dark);
        background: var(--color-base-200, var(--sys-fundo-subtil));
    }
    .gs-anexo-campo:focus-visible + .gs-anexo-area {
        outline: 2px solid var(--sys-dark);
        outline-offset: 2px;
    }
    .gs-anexo-icone {
        display: inline-flex;
        flex: 0 0 auto;
        align-items: center;
        justify-content: center;
        width: 2.25rem;
        height: 2.25rem;
        border-radius: 999px;
        background: var(--color-base-100, transparent);
        color: var(--sys-dark);
    }
    .gs-anexo-icone svg {
        width: 1.15rem;
        height: 1.15rem;
        fill: none;
        stroke: currentColor;
        stroke-width: 2;
        stroke-linecap: round;
        stroke-linejoin: round;
    }
    .gs-anexo-texto {
        display: grid;
        flex: 1 1 auto;
        gap: 0.15rem;
        min-width: 0;
        font-size: 0.875rem;
    }
    .gs-anexo-nome {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .gs-anexo-botao {
        flex: 0 0 auto;
    }
    .gs-arquivo-ok {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
        margin: 0;
        font-size: 0.875rem;
    }
</style>
