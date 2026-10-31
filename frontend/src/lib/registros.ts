/**
 * Rótulos secundários dos registros do fluxo (Caixa, Análise, Arquivo e Relatório).
 *
 * A lista de presença não tem campo Nome: o Título (`Lista_de_presença_` + 4
 * números) é o rótulo e também o `name` gravado em `_enquete` (§11). Como o
 * título do registro já é esse valor, a linha secundária não repete o código —
 * sem isso a lista aparecia com o mesmo valor duas vezes.
 */

/**
 * Linha secundária do registro: `<código> · <complemento>`; quando o código já é
 * o título (lista de presença), fica só o complemento.
 *
 * @param name título do registro
 * @param title título do registro
 * @param complemento período, modalidade ou outra referência
 */
export function linhaSecundaria(name: string, title: string, complemento = ''): string {
    if (name === title) {
        return complemento;
    }
    return [title, complemento].filter((parte) => parte !== '').join(' · ');
}
