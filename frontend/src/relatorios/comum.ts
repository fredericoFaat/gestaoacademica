/**
 * Helpers puros do Relatório detalhado (AGENTS.md §1).
 *
 * Saíram do `RelatoriosPainel.svelte` quando os painéis por modalidade viraram
 * componentes próprios: as contas de período, de tempo decorrido e os rótulos
 * do vínculo do curso são os mesmos na lista e no detalhe, então ficam aqui
 * uma vez só.
 */

import { rotuloEtapa } from '../lib/fluxo';
import type { EtapaInforme, SituacaoVinculo } from './tipos';

/** Um dia em segundos, usado nas contas de período. */
export const DIA_SEGUNDOS = 86400;

/** Meses abreviados, na ordem, para os rótulos dos gráficos. */
export const MESES_CURTOS = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];

/** Dias inteiros entre dois timestamps; 0 quando o intervalo não fecha. */
export function diasEntre(inicio: number, fim: number): number {
    if (!inicio || !fim || fim <= inicio) {
        return 0;
    }
    return Math.floor((fim - inicio) / DIA_SEGUNDOS);
}

/** Rótulo curto do tempo decorrido, no mesmo tom das listas do plugin. */
export function rotuloDias(dias: number): string {
    if (dias <= 0) {
        return 'Menos de 1 dia';
    }
    return dias === 1 ? '1 dia' : `${dias} dias`;
}

/** Média dos valores; `null` quando a lista está vazia. */
export function media(valores: number[]): number | null {
    if (!valores.length) {
        return null;
    }
    return valores.reduce((soma, valor) => soma + valor, 0) / valores.length;
}

/** Início do dia (aaaa-mm-dd do input) no fuso do navegador. */
export function inicioDoDia(valor: string): number | null {
    const partes = valor.split('-').map(Number);
    if (partes.length !== 3 || partes.some((parte) => !Number.isFinite(parte))) {
        return null;
    }
    return Math.floor(new Date(partes[0], partes[1] - 1, partes[2], 0, 0, 0).getTime() / 1000);
}

/** Fim do dia do input, para o período incluir a data final. */
export function fimDoDia(valor: string): number | null {
    const inicio = inicioDoDia(valor);
    return inicio === null ? null : inicio + DIA_SEGUNDOS - 1;
}

/**
 * Classe da taxa de resposta: alta, média ou baixa, na mesma escala da tela.
 *
 * Usada na tabela de enquetes e nos KPIs — a cor nunca diverge do número.
 */
export function classeTaxa(taxa: number): string {
    if (taxa >= 70) {
        return 'gs-taxa-alta';
    }
    return taxa >= 40 ? 'gs-taxa-media' : 'gs-taxa-baixa';
}

/** Nome legível da etapa do fluxo ("Etapa 2 · Análise"). */
export function nomeEtapa(etapa: EtapaInforme | null): string {
    return etapa ? rotuloEtapa(etapa.ordem, etapa.tipo) : 'Fluxo concluído';
}

/** Percentual de etapas concluídas no fluxo do registro. */
export function percentualConcluido(item: { etapastotal: number; etapasconcluidas: number }): number {
    if (!item.etapastotal) {
        return 0;
    }
    return Math.min(100, Math.round((item.etapasconcluidas / item.etapastotal) * 100));
}

/**
 * Texto do registro sem marcação, para a prévia de uma linha da tabela.
 *
 * O texto gravado é o template renderizado (texto puro, sem HTML), mas a
 * normalização evita linhas gigantes na tabela quando houver quebras.
 */
export function textoSemTags(texto: string): string {
    return texto.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
}

/** Rótulo da situação do vínculo do curso, usado na tabela e no detalhe. */
export function rotuloVinculo(situacao: SituacaoVinculo): string {
    return situacao === 'completo' ? 'Completo' : situacao === 'parcial' ? 'Parcial' : 'Sem vínculo';
}

/**
 * Tom do selo da situação do vínculo, na mesma escala do rótulo.
 *
 * A tela usa o `Selo` do kit (§6) com este tom: quem desenha a pílula é o
 * componente, não uma classe `sys-etiqueta*` escrita no markup.
 */
export function tomVinculo(situacao: SituacaoVinculo): 'sucesso' | 'aviso' | 'neutro' {
    return situacao === 'completo' ? 'sucesso' : situacao === 'parcial' ? 'aviso' : 'neutro';
}
