<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_gestaoacademica\local;

/**
 * Arquivo histórico das migrações que descartam estruturas legadas (AGENTS.md §16).
 *
 * O upgrade do plugin não descarta dado sem antes gravar o que sai em um arquivo
 * legível, dentro de moodledata. O arquivo é a prova do que existia e a fonte para
 * recriar o registro (pela tela, pelo CSV ou por um vínculo novo) caso a gestão
 * precise dele depois da atualização — o banco não guarda mais a coluna antiga.
 *
 * A gravação é conferida na volta: se o arquivo não puder ser lido com a mesma
 * quantidade de registros, a chamada lança exceção e o upgrade **não** remove a
 * origem.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class arquivo_migracao {
    /** Componente dono da pasta do arquivo. */
    public const COMPONENTE = 'local_gestaoacademica';

    /** Pasta, dentro de moodledata, que guarda os arquivos das migrações. */
    public const PASTA = 'migracao';

    /**
     * Arquiva todos os conjuntos e só então executa a operação destrutiva.
     *
     * Se qualquer arquivo falhar, a exceção sobe e `$descartar` não roda. O
     * chamador deve deixar a exceção abortar o upgrade antes do savepoint para
     * que a correção do moodledata permita repetir a migração.
     *
     * Cada item de `$arquivos` tem `passo`, `tabela`, `registros` e `meta`.
     *
     * @param array $arquivos conjuntos a preservar
     * @param callable $descartar executado somente após todos os arquivos conferidos
     * @return string[] caminhos absolutos dos arquivos gravados
     */
    public static function arquivar_antes_de_descartar(array $arquivos, callable $descartar): array {
        $caminhos = [];
        foreach ($arquivos as $arquivo) {
            $caminhos[] = self::arquivar(
                (string) $arquivo['passo'],
                (string) $arquivo['tabela'],
                (array) $arquivo['registros'],
                (array) ($arquivo['meta'] ?? [])
            );
        }
        $descartar();
        return $caminhos;
    }

    /**
     * Pasta absoluta do arquivo histórico, dentro de moodledata.
     *
     * @return string
     */
    public static function pasta(): string {
        global $CFG;

        return rtrim($CFG->dataroot, '/\\') . '/' . self::COMPONENTE . '/' . self::PASTA;
    }

    /**
     * Grava um conjunto de registros que a migração vai descartar.
     *
     * @param string $passo savepoint do upgrade que descarta os registros
     * @param string $tabela tabela (ou coluna legada) de origem, para o nome do arquivo
     * @param array $registros registros completos, como lidos do banco
     * @param array $meta contexto da migração (motivo, colunas removidas, contagens)
     * @return string caminho absoluto do arquivo gravado
     */
    public static function arquivar(string $passo, string $tabela, array $registros, array $meta = []): string {
        global $CFG;

        $pasta = self::pasta();
        if (!is_dir($pasta)) {
            // moodledata é gravável em qualquer instalação em funcionamento; sem a
            // pasta o upgrade para antes de apagar qualquer coisa.
            $permissoes = isset($CFG->directorypermissions) ? (int) $CFG->directorypermissions : 0777;
            @mkdir($pasta, $permissoes, true);
        }
        if (!is_dir($pasta) || !is_writable($pasta)) {
            throw new \moodle_exception('erro_migracao_arquivo', self::COMPONENTE, '', $pasta);
        }

        $base = clean_param($passo . '_' . $tabela, PARAM_FILE) ?: 'migracao';
        $sufixo = date('Ymd-His');
        $arquivo = $pasta . '/' . $base . '_' . $sufixo . '.json';
        $contador = 1;
        while (file_exists($arquivo)) {
            // Dois upgrades no mesmo segundo não podem sobrescrever o arquivo um do outro.
            $arquivo = $pasta . '/' . $base . '_' . $sufixo . '_' . $contador . '.json';
            $contador++;
        }

        $conteudo = [
            'plugin' => self::COMPONENTE,
            'passo' => $passo,
            'tabela' => $tabela,
            'site' => (string) ($CFG->wwwroot ?? ''),
            'horario' => time(),
            'horariolegivel' => date('c'),
            'quantidade' => count($registros),
            'meta' => $meta,
            'registros' => array_values(array_map(static function ($registro): array {
                return (array) $registro;
            }, $registros)),
        ];
        $json = json_encode($conteudo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || file_put_contents($arquivo, $json, LOCK_EX) === false) {
            throw new \moodle_exception('erro_migracao_arquivo', self::COMPONENTE, '', $arquivo);
        }

        // Lê o arquivo de volta: só depois desta conferência o upgrade pode apagar
        // a origem, e uma falha aqui mantém os dados no banco.
        $conferencia = json_decode((string) file_get_contents($arquivo), true);
        if (!is_array($conferencia) || (int) ($conferencia['quantidade'] ?? -1) !== count($registros)) {
            throw new \moodle_exception('erro_migracao_arquivo', self::COMPONENTE, '', $arquivo);
        }

        return $arquivo;
    }

    /**
     * Caminho do arquivo relativo a moodledata, para as mensagens do upgrade.
     *
     * @param string $arquivo caminho absoluto devolvido por arquivar()
     * @return string
     */
    public static function caminho_relativo(string $arquivo): string {
        global $CFG;

        return str_replace(rtrim($CFG->dataroot, '/\\'), '', $arquivo);
    }
}
