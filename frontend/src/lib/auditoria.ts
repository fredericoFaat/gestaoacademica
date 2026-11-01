/**
 * Linha da trilha de auditoria (§10) — o mínimo que `AuditoriaLista` desenha.
 *
 * As quatro telas de detalhe recebem o payload de `auditoria_listar` por
 * caminhos diferentes (Análise, Arquivo, Caixa e Relatório); todas trazem
 * estes campos, então é este o tipo aceito pelo componente e pelo detalhe.
 */
export type AuditoriaLinha = {
    id: number;
    action: string;
    description: string;
    timecreated: number;
    hash: string;
    usuario: string;
};
