/**
 * Tooltip de clique dos botões (AGENTS.md §12).
 *
 * Sem texto (`use:dica`), o balão é o `::after` de `data-dica` que o tema já
 * desenha no hover e no foco visível — é o caso da sidebar só de ícones.
 *
 * Com texto (`use:dica={'...'}`), o balão é criado no `<body>` e posicionado
 * abaixo do botão: atalhos ficam dentro de contêiner que rola na horizontal, e
 * o `::after` seria recortado por ele.
 *
 * Com ação (`use:dica={{ texto, aoAbrir }}`), o primeiro clique só mostra o
 * balão; a ação do botão (abrir o drawer) roda no **segundo** clique, quando o
 * balão já está aberto. O clique por teclado (Enter/Espaço, `detail === 0`) não
 * tem ponteiro para pairar: executa a ação direto, para o atalho continuar
 * alcançável em um toque no teclado (§17).
 *
 * Em ambos os casos o balão abre no **clique**, fecha o de outro, sai no segundo
 * clique, no clique fora, na rolagem, no Esc e sozinho depois de alguns
 * segundos. O Esc é capturado antes das camadas: não fecha o drawer (§17).
 */

const ATIVA = 'gs-dica-aberta';
const DURACAO_MS = 4000;

export interface OpcoesDica {
    /** Texto do balão flutuante. */
    texto?: string;
    /** Ação do botão, chamada só no segundo clique (com o balão já aberto). */
    aoAbrir?: (elemento: HTMLElement) => void;
}

let aberto: HTMLElement | null = null;
let temporizador: ReturnType<typeof setTimeout> | null = null;
/** Balão flutuante do tooltip com texto (fora do contêiner que rola). */
let flutuante: HTMLElement | null = null;

/** Fecha o balão aberto, se houver. */
export function fecharDica(): void {
    if (temporizador !== null) {
        clearTimeout(temporizador);
        temporizador = null;
    }
    flutuante?.remove();
    flutuante = null;
    aberto?.classList.remove(ATIVA);
    aberto = null;
}

/** Botão dono do alvo (o clique pode cair no ícone ou no rótulo). */
function donoDoAlvo(alvo: Node | null): HTMLElement | null {
    return alvo instanceof Element ? alvo.closest<HTMLElement>('.gs-atalho, .gs-menu-item') : null;
}

function aoApontar(evento: PointerEvent): void {
    if (aberto === null) {
        return;
    }
    const alvo = evento.target as Node | null;
    const dentro = alvo !== null && (aberto.contains(alvo) || donoDoAlvo(alvo) === aberto);
    if (!dentro) {
        fecharDica();
    }
}

function aoRolar(): void {
    if (flutuante !== null) {
        fecharDica();
    }
}

function aoTeclar(evento: KeyboardEvent): void {
    if (evento.key !== 'Escape' || aberto === null) {
        return;
    }
    // O balão sai antes das camadas: o mesmo Esc não fecha o drawer (§17).
    evento.preventDefault();
    evento.stopPropagation();
    fecharDica();
}

/** Posiciona o balão abaixo do botão, centralizado e preso à janela. */
function posicionar(balao: HTMLElement, elemento: HTMLElement): void {
    const caixa = elemento.getBoundingClientRect();
    const largura = balao.offsetWidth;
    const esquerda = Math.max(
        8,
        Math.min(caixa.left + caixa.width / 2 - largura / 2, window.innerWidth - largura - 8),
    );
    balao.style.left = `${Math.round(esquerda)}px`;
    balao.style.top = `${Math.round(caixa.bottom + 8)}px`;
}

function mostrarTexto(elemento: HTMLElement, texto: string): void {
    fecharDica();
    const balao = document.createElement('div');
    balao.className = 'gs-dica-flutuante';
    balao.setAttribute('role', 'tooltip');
    balao.textContent = texto;
    document.body.appendChild(balao);
    posicionar(balao, elemento);
    flutuante = balao;
    aberto = elemento;
    elemento.classList.add(ATIVA);
    temporizador = setTimeout(fecharDica, DURACAO_MS);
}

/** Fecha o balão e executa a ação do botão (segundo clique). */
function acionar(elemento: HTMLElement, opcoes: OpcoesDica): void {
    const acao = opcoes.aoAbrir;
    fecharDica();
    acao?.(elemento);
}

export function dica(elemento: HTMLElement, parametro?: string | OpcoesDica) {
    const opcoes: OpcoesDica = typeof parametro === 'string' ? { texto: parametro } : parametro ?? {};

    function aoClicar(evento: MouseEvent): void {
        // Teclado: sem ponteiro, o balão não tem como ser lido antes da ação.
        if (opcoes.aoAbrir && evento.detail === 0) {
            acionar(elemento, opcoes);
            return;
        }
        // Segundo clique no mesmo botão: fecha o balão e executa a ação.
        if (aberto === elemento) {
            acionar(elemento, opcoes);
            return;
        }
        if (opcoes.texto) {
            mostrarTexto(elemento, opcoes.texto);
            return;
        }
        fecharDica();
        elemento.classList.add(ATIVA);
        aberto = elemento;
        temporizador = setTimeout(fecharDica, DURACAO_MS);
    }

    elemento.addEventListener('click', aoClicar);
    document.addEventListener('pointerdown', aoApontar, true);
    window.addEventListener('keydown', aoTeclar, true);
    window.addEventListener('scroll', aoRolar, true);
    window.addEventListener('resize', aoRolar);

    return {
        destroy(): void {
            elemento.removeEventListener('click', aoClicar);
            document.removeEventListener('pointerdown', aoApontar, true);
            window.removeEventListener('keydown', aoTeclar, true);
            window.removeEventListener('scroll', aoRolar, true);
            window.removeEventListener('resize', aoRolar);
            if (aberto === elemento) {
                fecharDica();
            }
        },
    };
}
