/**
 * Regras compartilhadas do preenchimento de aviso.
 *
 * O formulário de envio do aviso (`PublicacaoForm`) monta o contrato de
 * `publicacao_salvar`: um valor
 * por token da modalidade, com as listas (usuários, ocupações, ações e unidades) pareadas
 * por linha. A prévia precisa renderizar exatamente como o servidor
 * (`publicacoes::renderizar()`), por isso a regra vive aqui e não é copiada em
 * cada tela.
 */
import type { ModalidadePublicacao, Opcao, SlotPublicacao } from './types';

/** Uma linha do aviso: um id por slot de lista. */
export type LinhaPublicacao = Record<string, number>;

/**
 * Ações fixas do slot `acoes` (mesma lista de `publicacoes::ACOES_FIXAS`).
 *
 * A ação não é cadastro da estrutura organizacional: o template da modalidade
 * (por exemplo `{{ações}}`) escolhe uma destas ações por linha.
 */
export const ACOES_PUBLICACAO = [
    'designado', 'atuar', 'exercer', 'compor', 'presidir', 'receber', 'concluiu', 'obteve',
] as const;

/**
 * Perfis que podem ver o aviso no painel Avisos da Caixa.
 *
 * Os perfis do plugin, a mesma lista de `publicacoes::PERFIS` (=
 * `autorizacoes::ROTULOS`): a lista vai no envio e a leitura do boletim mostra o
 * aviso a quem tem **algum** dos perfis marcados (os perfis acumulam). Nenhum
 * perfil marcado = todos.
 */
export const PERFIS_PUBLICACAO = [
    { valor: 'gestor', rotulo: 'Gestor' },
    { valor: 'docente', rotulo: 'Docente' },
    { valor: 'tecnico', rotulo: 'Técnico acadêmico' },
    { valor: 'pedagogo', rotulo: 'Pedagogo' },
    { valor: 'psicopedagogo', rotulo: 'Psicopedagogo' },
    { valor: 'gestor_academico', rotulo: 'Gestor acadêmico' },
    { valor: 'discente', rotulo: 'Discente' },
] as const;

/** Rótulo da seleção de perfis; nenhum marcado significa todos os perfis. */
/**
 * A modalidade de fluxo está marcada "Fora do fluxo" (§11)? O registro chega
 * cru do banco ("0"/"1"), e "0" é verdadeiro em JS.
 */
export function foraDoFluxo(tipo: { forafluxo?: boolean | string | number } | null | undefined): boolean {
    return !!tipo && (tipo.forafluxo === true || Number(tipo.forafluxo ?? 0) === 1);
}

export function rotuloPerfis(perfis: string[] | undefined): string {
    const rotulos = PERFIS_PUBLICACAO
        .filter((perfil) => (perfis ?? []).includes(perfil.valor))
        .map((perfil) => perfil.rotulo);
    return rotulos.length > 0 ? rotulos.join(', ') : 'Todos os perfis';
}

/** Opções do slot de ações: o id é a posição na lista, enviada como rótulo. */
export function opcoesAcoes(): Opcao[] {
    return ACOES_PUBLICACAO.map((acao, indice) => ({ id: indice + 1, nome: acao }));
}

/** Valor gravado de um slot de lista convertido para o id da opção na tela. */
export function idDoValor(slot: SlotPublicacao, valor: unknown): number {
    if (slot.tipo === 'acoes') {
        // Registro antigo guardava o id da estrutura, que não tem correspondência
        // na lista fixa: a linha nasce vazia para não exibir a ação errada.
        if (typeof valor !== 'string') {
            return 0;
        }
        const indice = ACOES_PUBLICACAO.indexOf(valor as (typeof ACOES_PUBLICACAO)[number]);
        return indice >= 0 ? indice + 1 : 0;
    }
    const id = Number(valor ?? 0);
    return Number.isFinite(id) ? id : 0;
}

/**
 * Rótulo de um cadastro da estrutura (ocupação, ação) usado nos slots do aviso.
 *
 * O Título (coluna `code`) é o rótulo desses cadastros, e o `name` é preservado na
 * edição (§6) — por isso usar `name` deixava o select com o título antigo depois de
 * corrigir o Título da ação. O `name` fica só como fallback de registro antigo.
 */
export function rotuloEstrutura(registro: { name: string; title: string }): string {
    return registro.title || registro.name;
}

/** Data por token (vazio quando o token é de lista). */
export type TextosPublicacao = Record<string, string>;

/** Opções carregadas do Moodle, por tipo de slot de lista. */
export interface OpcoesPublicacao {
    usuarios: Opcao[];
    ocupacoes: Opcao[];
    acoes: Opcao[];
    unidades: Opcao[];
}

/** Slot cujo preenchimento é uma lista pareada por linha (não data). */
export function ehSlotLista(slot: SlotPublicacao): boolean {
    return slot.tipo === 'usuarios' || slot.tipo === 'ocupacoes' || slot.tipo === 'acoes'
        || slot.tipo === 'unidades';
}

/** Opções do select conforme o tipo do slot. */
export function opcoesDaLista(slot: SlotPublicacao, opcoes: OpcoesPublicacao): Opcao[] {
    if (slot.tipo === 'usuarios') return opcoes.usuarios;
    if (slot.tipo === 'ocupacoes') return opcoes.ocupacoes;
    if (slot.tipo === 'acoes') return opcoes.acoes;
    return opcoes.unidades;
}

/** Uma linha vazia: um id por slot de lista, ainda sem escolha (0). */
export function linhaVazia(slots: SlotPublicacao[]): LinhaPublicacao {
    const linha: LinhaPublicacao = {};
    for (const slot of slots) {
        linha[slot.token] = 0;
    }
    return linha;
}

/**
 * Preenchimento inicial da modalidade escolhida: uma chave para cada token (o
 * template nunca recebe `undefined`) e uma linha em branco quando há listas.
 */
export function preenchimentoInicial(modalidade: ModalidadePublicacao | null): {
    textos: TextosPublicacao;
    linhas: LinhaPublicacao[];
} {
    const slots = modalidade?.slots ?? [];
    const textos: TextosPublicacao = {};
    for (const slot of slots) {
        textos[slot.token] = '';
    }
    const listas = slots.filter((slot) => ehSlotLista(slot));
    return { textos, linhas: listas.length > 0 ? [linhaVazia(listas)] : [] };
}

/** Nome exibido de um usuário, ocupação, ação ou unidade escolhido na linha. */
export function nomeDaOpcao(slot: SlotPublicacao, id: number, opcoes: OpcoesPublicacao): string {
    const opcao = opcoesDaLista(slot, opcoes).find((item) => item.id === id);
    return opcao ? opcao.nome.split(' · ')[0] : '';
}

/** Converte a data do input (aaaa-mm-dd) para dd/mm/aaaa, como no servidor. */
export function dataCurtaDoInput(valor: string): string {
    const partes = valor.split('-');
    return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : valor;
}

/** Mensagem do primeiro problema do preenchimento; vazio quando está completo. */
export function validarPreenchimento(
    modalidade: ModalidadePublicacao | null,
    textos: TextosPublicacao,
    linhas: LinhaPublicacao[],
): string {
    if (!modalidade) {
        return 'Selecione a modalidade do aviso.';
    }
    const slots = modalidade.slots;
    const listas = slots.filter((slot) => ehSlotLista(slot));
    if (listas.length > 0 && linhas.length === 0) {
        return 'Adicione ao menos uma linha para publicar.';
    }
    if (listas.some((slot) => linhas.some((linha) => !linha[slot.token]))) {
        return 'Escolha uma opção em todos os campos de cada linha.';
    }
    for (const slot of slots.filter((item) => !ehSlotLista(item))) {
        if (!(textos[slot.token] ?? '').trim()) {
            return `Preencha o campo “${slot.token}”.`;
        }
    }
    return '';
}

/**
 * Prévia do texto, com a mesma regra do servidor: uma frase por linha, com os
 * valores daquela linha, e data repetida em todas as frases.
 */
export function previaDoTexto(
    modalidade: ModalidadePublicacao | null,
    textos: TextosPublicacao,
    linhas: LinhaPublicacao[],
    opcoes: OpcoesPublicacao,
): { texto: string; erro: string } {
    if (!modalidade || modalidade.slots.length === 0) {
        return { texto: '', erro: '' };
    }
    const listas = modalidade.slots.filter((slot) => ehSlotLista(slot));
    if (listas.length > 0 && linhas.length === 0) {
        return { texto: '', erro: 'Adicione ao menos uma linha para ver a prévia.' };
    }
    if (listas.some((slot) => linhas.some((linha) => !linha[slot.token]))) {
        // Linha incompleta: sem prévia e sem aviso (a tela só mostra a prévia pronta).
        return { texto: '', erro: '' };
    }
    const nomes: Record<string, string[]> = {};
    for (const slot of listas) {
        nomes[slot.token] = linhas.map((linha) => nomeDaOpcao(slot, linha[slot.token] ?? 0, opcoes));
    }
    const datas = new Set(modalidade.slots.filter((slot) => slot.tipo === 'data').map((slot) => slot.token));
    for (const slot of modalidade.slots.filter((item) => !ehSlotLista(item))) {
        if (!(textos[slot.token] ?? '').trim()) {
            return { texto: '', erro: `Preencha “${slot.token}” para ver a prévia.` };
        }
    }
    const total = linhas.length > 0 ? linhas.length : 1;
    const frases: string[] = [];
    for (let indice = 0; indice < total; indice++) {
        frases.push(modalidade.template.replace(/\{\{\s*([\p{L}\p{N}_-]+)\s*\}\}/gu, (_achado, token: string) => {
            if (nomes[token]) {
                return nomes[token][indice] ?? '';
            }
            const bruto = (textos[token] ?? '').trim();
            return datas.has(token) ? dataCurtaDoInput(bruto) : bruto;
        }));
    }
    return { texto: frases.join(', ').trim(), erro: '' };
}

/** Valores por token, no formato que o servidor normaliza e renderiza. */
export function valoresDoPayload(
    slots: SlotPublicacao[],
    textos: TextosPublicacao,
    linhas: LinhaPublicacao[],
): Record<string, string | number[] | string[]> {
    const valores: Record<string, string | number[] | string[]> = {};
    for (const slot of slots) {
        if (!ehSlotLista(slot)) {
            valores[slot.token] = (textos[slot.token] ?? '').trim();
            continue;
        }
        // A ação vai como rótulo fixo; os demais slots guardam os ids escolhidos.
        valores[slot.token] = slot.tipo === 'acoes'
            ? linhas.map((linha) => ACOES_PUBLICACAO[(linha[slot.token] ?? 0) - 1] ?? '')
            : linhas.map((linha) => linha[slot.token] ?? 0);
    }
    return valores;
}
