/**
 * Rótulos secundários dos registros do fluxo (Caixa, Análise, Arquivo e Relatório).
 *
 * A lista de presença não tem campo Nome: o código (`LTPR` + 4 números) é o
 * rótulo e também o `name` gravado em `_enquete` (§11). Como o título do
 * registro já é esse valor, a linha secundária não repete o código — sem isso a
 * lista aparecia como “LTPR0001” seguida de “LTPR0001 · …”.
 */

/**
 * Linha secundária do registro: `<código> · <complemento>`; quando o código já é
 * o título (lista de presença), fica só o complemento.
 *
 * @param name título do registro
 * @param code código do registro
 * @param complemento descrição, período ou modalidade
 */
export function linhaSecundaria(name: string, code: string, complemento = ''): string {
    if (name === code) {
        return complemento;
    }
    return [code, complemento].filter((parte) => parte !== '').join(' · ');
}
