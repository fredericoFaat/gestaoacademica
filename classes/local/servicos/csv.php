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

namespace local_gestaoacademica\local\servicos;

/**
 * Leitura e validação de CSV de serviços (AGENTS.md §16).
 *
 * Upload é por tipo: linhas de outro tipo viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    /** Prefixo do código de exemplo por tipo. */
    private const PREFIXO_CODIGO = ['grupo' => 'GRPO', 'turma' => 'TRMA', 'subturma' => 'STMA'];

    /** Cabeçalho do modelo. */
    public const CABECALHO = ['tipo', 'nome', 'codigo', 'descricao', 'usuarios', 'grupos', 'coortes', 'turmas'];

    /**
     * Delimitador da exportação e do modelo: ponto e vírgula é o padrão do Excel
     * em português do Brasil. A leitura aceita tanto ; quanto , (ver ler()).
     */
    private const DELIMITADOR_SAIDA = ';';

    /**
     * Analisa o CSV e devolve as linhas válidas e os erros, sem gravar nada.
     *
     * @param string $conteudo conteúdo do arquivo
     * @param string $tipo tipo esperado em todas as linhas
     * @return array ['validas' => array, 'erros' => array]
     */
    public static function analisar(string $conteudo, string $tipo): array {
        $linhas = self::ler($conteudo);
        $validas = [];
        $erros = [];
        foreach ($linhas as $numero => $campos) {
            $linha = self::linha($campos);
            if ($linha['tipo'] !== $tipo) {
                $erros[] = ['linha' => $numero, 'erro' => 'Tipo "' . $linha['tipo'] . '" não corresponde a "' . $tipo . '".'];
                continue;
            }
            if ($linha['nome'] === '' || $linha['codigo'] === '') {
                $erros[] = ['linha' => $numero, 'erro' => 'Nome e código são obrigatórios.'];
                continue;
            }
            // Vínculos não encontrados invalidam a linha inteira: nada é gravado parcialmente.
            $resolucao = self::resolver_vinculos($linha, $tipo);
            if ($resolucao['nao_encontrados']) {
                $erros[] = ['linha' => $numero, 'erro' => 'Vínculo não encontrado: ' . implode(', ', $resolucao['nao_encontrados'])];
                continue;
            }
            $linha['vinculos'] = $resolucao['vinculos'];
            // Guarda o número da linha para que erros posteriores (ex.: código duplicado) apontem o arquivo.
            $linha['linha'] = $numero;
            $validas[] = $linha;
        }
        return ['validas' => $validas, 'erros' => $erros];
    }

    /**
     * Primeiras linhas de dados do arquivo, como estão escritas, para a prévia na tela.
     *
     * @param string $conteudo
     * @param int $limite quantidade máxima de linhas
     * @return array lista de linhas, cada uma com as colunas do cabeçalho
     */
    public static function amostra(string $conteudo, int $limite = 5): array {
        $linhas = array_slice(array_values(self::ler($conteudo)), 0, $limite);
        return array_map(static fn(array $campos): array => array_pad($campos, count(self::CABECALHO), ''), $linhas);
    }

    /**
     * Importa as linhas válidas do tipo, pelo gestor. Devolve o total gravado.
     *
     * @param string $conteudo
     * @param string $tipo
     * @param int $userid
     * @return array ['importados' => int, 'erros' => array]
     */
    public static function importar(string $conteudo, string $tipo, int $userid): array {
        $analise = self::analisar($conteudo, $tipo);
        $importados = 0;
        $erros = $analise['erros'];
        foreach ($analise['validas'] as $linha) {
            try {
                gestor::salvar($tipo, self::dados_para_gestor($linha), $userid);
                $importados++;
            } catch (\moodle_exception $e) {
                // Sem número de linha na análise, o erro ainda precisa apontar a linha do arquivo.
                $erros[] = ['linha' => $linha['linha'], 'erro' => $e->getMessage()];
            }
        }
        return ['importados' => $importados, 'erros' => $erros];
    }

    /**
     * Exporta os cadastros de um tipo no mesmo formato da importação (§16).
     *
     * Os vínculos saem como ids separados por | e no formato Nome#id quando o nome se repete,
     * para que o arquivo exportado possa ser reimportado sem ambiguidade.
     *
     * @param string $tipo
     * @return string CSV com BOM
     */
    public static function exportar(string $tipo): string {
        global $DB;
        $saida = fopen('php://memory', 'r+');
        fputcsv($saida, self::CABECALHO, self::DELIMITADOR_SAIDA);
        foreach (gestor::listar($tipo) as $registro) {
            $vinculos = self::vinculos_exportados($registro, $tipo);
            fputcsv($saida, [
                $tipo,
                $registro->name,
                $registro->code,
                $registro->description,
                $vinculos['usuarios'],
                $vinculos['grupos'],
                $vinculos['coortes'],
                $vinculos['turmas'],
            ], self::DELIMITADOR_SAIDA);
        }
        rewind($saida);
        $conteudo = stream_get_contents($saida);
        fclose($saida);
        return "\xEF\xBB\xBF" . $conteudo;
    }

    /**
     * Converte os ids de vínculo de um registro nos tokens aceitos pela importação.
     *
     * @param \stdClass $registro registro com os campos JSON de vínculo
     * @param string $tipo
     * @return array colunas usuarios, grupos, coortes e turmas
     */
    private static function vinculos_exportados(\stdClass $registro, string $tipo): array {
        global $DB;
        $decodificar = static fn(string $campo): array => array_map('intval', json_decode((string) ($registro->{$campo} ?? ''), true) ?: []);

        $usuarios = [];
        foreach ($decodificar('userids') as $uid) {
            $u = $DB->get_record('user', ['id' => $uid], 'id, username', IGNORE_MISSING);
            if ($u) {
                $usuarios[] = $u->username;
            }
        }

        $grupos = [];
        foreach ($decodificar('groupids') as $gid) {
            $grupos[] = self::token_registro('local_gestaoacademica_grupo', $gid);
        }
        $turmas = [];
        foreach ($decodificar('turmaids') as $tid) {
            $turmas[] = self::token_registro('local_gestaoacademica_turma', $tid);
        }
        $coortes = [];
        foreach ($decodificar('cohortids') as $cid) {
            $c = $DB->get_record('cohort', ['id' => $cid], 'id, idnumber', IGNORE_MISSING);
            if ($c && $c->idnumber !== '') {
                $coortes[] = $c->idnumber;
            } elseif ($c) {
                $coortes[] = (string) $cid;
            }
        }

        return [
            'usuarios' => implode('|', array_filter($usuarios, 'strlen')),
            'grupos' => implode('|', array_filter($grupos, 'strlen')),
            'coortes' => implode('|', array_filter($coortes, 'strlen')),
            'turmas' => implode('|', array_filter($turmas, 'strlen')),
        ];
    }

    /**
     * Token de um registro: Nome#id quando o nome se repete, senão só o nome.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function token_registro(string $tabela, int $id): string {
        global $DB;
        $registro = $DB->get_record($tabela, ['id' => $id], 'id, name', IGNORE_MISSING);
        if (!$registro) {
            return '';
        }
        $repetido = $DB->count_records($tabela, ['name' => $registro->name]) > 1;
        return $repetido ? $registro->name . '#' . $registro->id : $registro->name;
    }

    /**
     * Gera o modelo com o cabeçalho e uma linha de exemplo do tipo.
     *
     * @param string $tipo
     * @return string
     */
    public static function modelo(string $tipo): string {
        // O exemplo traz nome e código preenchidos, para ser válido se importado sem edição.
        $codigo = self::PREFIXO_CODIGO[$tipo] ?? 'GRPO';
        return "\xEF\xBB\xBF" . implode(self::DELIMITADOR_SAIDA, self::CABECALHO) . "\n"
            . $tipo . self::DELIMITADOR_SAIDA . 'Exemplo ' . $tipo . self::DELIMITADOR_SAIDA
            . $codigo . '0001' . self::DELIMITADOR_SAIDA . 'Descrição de exemplo'
            . str_repeat(self::DELIMITADOR_SAIDA, 4) . "\n";
    }

    /**
     * Resolve todos os vínculos de uma linha conforme o tipo. Usa uma busca por campo,
     * sem consulta por coorte. Devolve os ids e os tokens que não existem.
     *
     * @param array $linha
     * @param string $tipo
     * @return array ['vinculos' => array, 'nao_encontrados' => string[]]
     */
    public static function resolver_vinculos(array $linha, string $tipo): array {
        $mapa = match ($tipo) {
            'grupo' => [
                'userids' => ['usuarios', 'user', 'username'],
                'cohortids' => ['coortes', 'cohort', 'idnumber'],
            ],
            'turma' => [
                'userids' => ['usuarios', 'user', 'username'],
                'groupids' => ['grupos', 'local_gestaoacademica_grupo', 'name'],
            ],
            default => [
                'userids' => ['usuarios', 'user', 'username'],
                'turmaids' => ['turmas', 'local_gestaoacademica_turma', 'name'],
            ],
        };
        $vinculos = [];
        $naoEncontrados = [];
        foreach ($mapa as $destino => [$coluna, $tabela, $campo]) {
            $resultado = self::resolver_ids((string) ($linha[$coluna] ?? ''), $tabela, $campo);
            $vinculos[$destino] = $resultado['ids'];
            foreach ($resultado['nao_encontrados'] as $token) {
                $naoEncontrados[] = $coluna . ':' . $token;
            }
        }
        return ['vinculos' => $vinculos, 'nao_encontrados' => $naoEncontrados];
    }

    /**
     * Resolve uma lista de tokens separados por | em ids. Cada token é um id numérico
     * ou um nome. Token não encontrado vira erro, nunca é descartado em silêncio.
     *
     * @param string $valor tokens separados por |
     * @param string $tabela tabela ou 'user' / 'cohort'
     * @param string $campo campo de busca por nome
     * @return array ['ids' => int[], 'nao_encontrados' => string[]]
     */
    public static function resolver_ids(string $valor, string $tabela, string $campo): array {
        global $DB;
        $ids = [];
        $naoEncontrados = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            if (ctype_digit($token)) {
                // Id numérico: confirma que o registro existe.
                if ($DB->record_exists($tabela, ['id' => (int) $token])) {
                    $ids[] = (int) $token;
                } else {
                    $naoEncontrados[] = $token;
                }
                continue;
            }
            // Nome#id: o id desambigua nomes repetidos sem renomear o registro. O nome
            // precisa bater com o registro de id informado, senão é erro.
            if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
                if ($DB->record_exists($tabela, ['id' => (int) $partes[2], $campo => $partes[1]])) {
                    $ids[] = (int) $partes[2];
                } else {
                    $naoEncontrados[] = $token;
                }
                continue;
            }
            // Nome: exige correspondência única. Zero ou mais de um registro vira erro,
            // para não vincular ao registro errado.
            $registros = $DB->get_records($tabela, [$campo => $token], '', 'id');
            if (count($registros) === 1) {
                $ids[] = (int) reset($registros)->id;
            } elseif (count($registros) > 1) {
                $naoEncontrados[] = $token . ' (ambíguo: ' . count($registros) . ' registros)';
            } else {
                $naoEncontrados[] = $token;
            }
        }
        return ['ids' => array_values(array_unique($ids)), 'nao_encontrados' => $naoEncontrados];
    }

    /**
     * Lê as linhas (ignora o cabeçalho e linhas vazias). Chaves = número da linha no arquivo.
     *
     * @param string $conteudo
     * @return array
     */
    private static function ler(string $conteudo): array {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        $delimitador = self::detectar_delimitador($conteudo);
        $saida = [];
        $numero = 0;
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $conteudo);
        rewind($handle);
        while (($campos = fgetcsv($handle, 0, $delimitador)) !== false) {
            $numero++;
            if ($numero === 1 || $campos === [null] || $campos === []) {
                continue;
            }
            $saida[$numero] = $campos;
        }
        fclose($handle);
        return $saida;
    }

    /**
     * Descobre o delimitador pelo cabeçalho: ponto e vírgula (Excel pt-BR) ou
     * vírgula (formato anterior). Delimitadores dentro de aspas não contam.
     *
     * @param string $conteudo arquivo sem BOM
     * @return string ',' ou ';'
     */
    private static function detectar_delimitador(string $conteudo): string {
        $linhas = preg_split('/\r\n|\n|\r/', $conteudo);
        $cabecalho = $linhas[0] ?? '';
        $virgulas = 0;
        $pontoEVirgulas = 0;
        $entreAspas = false;
        $total = strlen($cabecalho);
        for ($i = 0; $i < $total; $i++) {
            $caractere = $cabecalho[$i];
            if ($caractere === '"') {
                $entreAspas = !$entreAspas;
                continue;
            }
            if ($entreAspas) {
                continue;
            }
            if ($caractere === ',') {
                $virgulas++;
            } elseif ($caractere === ';') {
                $pontoEVirgulas++;
            }
        }
        return $pontoEVirgulas > $virgulas ? ';' : ',';
    }

    /**
     * Converte uma linha bruta no formato interno.
     *
     * @param array $campos
     * @return array
     */
    private static function linha(array $campos): array {
        $campos = array_pad($campos, count(self::CABECALHO), '');
        $dados = array_combine(self::CABECALHO, array_map('trim', array_slice($campos, 0, count(self::CABECALHO))));
        $dados['tipo'] = strtolower($dados['tipo']);
        return $dados;
    }

    /**
     * Converte a linha para o formato que o gestor espera (ids resolvidos pelos nomes).
     *
     * @param array $linha
     * @return array
     */
    private static function dados_para_gestor(array $linha): array {
        return [
            'name' => $linha['nome'],
            'code' => $linha['codigo'],
            'description' => $linha['descricao'],
        ] + ($linha['vinculos'] ?? []);
    }
}
