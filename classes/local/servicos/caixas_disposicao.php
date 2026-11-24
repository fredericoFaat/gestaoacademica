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
 * Disposição salva dos cards da Caixa: quantas caixas de entrada e de saída o
 * usuário abre e os filtros de cada uma, mais o filtro do card Avisos.
 *
 * É preferência de tela do próprio usuário, não dado de domínio: fica na
 * preferência do Moodle (`user_preferences`), sem tabela própria, e é lida pela
 * página `caixas.php` para a primeira renderização já sair na disposição salva.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class caixas_disposicao {
    /** Nome da preferência do usuário. */
    public const PREFERENCIA = 'local_gestaoacademica_caixas_disposicao';

    /** Limite de caixas salvas: a tela é uma vista, não precisa de mais. */
    public const MAX_PAINEIS = 12;

    /** Filtros de tipo aceitos (os mesmos do seletor da tela). */
    private const FILTROS = ['todas', 'enquete', 'informe', 'publicacao', 'lista_presenca', 'diario', 'rotina'];

    /** Filtros de status aceitos em cada caixa (os mesmos selos da lista). */
    private const STATUS = [
        'entrada' => ['todos', 'aberta', 'aguardando', 'encerrada', 'analise', 'arquivo', 'acompanhamento'],
        'saida' => ['todos', 'respondida', 'concluida', 'analise', 'analisada', 'arquivada', 'acompanhamento'],
    ];

    /**
     * Disposição salva do usuário, ou `null` quando ele nunca salvou.
     *
     * @param int $userid usuário
     * @return array|null `['paineis' => [...], 'avisos' => string]`
     */
    public static function ler(int $userid): ?array {
        $bruto = get_user_preferences(self::PREFERENCIA, null, $userid);
        if ($bruto === null || $bruto === '') {
            return null;
        }
        $dados = json_decode((string) $bruto, true);
        if (!is_array($dados)) {
            return null;
        }
        $normalizado = self::normalizar($dados);
        return $normalizado['paineis'] ? $normalizado : null;
    }

    /**
     * Grava a disposição do usuário e devolve o que ficou gravado.
     *
     * @param int $userid usuário (sempre o da sessão)
     * @param array $dados payload da tela
     * @return array disposição normalizada
     */
    public static function salvar(int $userid, array $dados): array {
        $normalizado = self::normalizar($dados);
        if (!$normalizado['paineis']) {
            throw new \moodle_exception('erro_caixas_disposicao_vazia', 'local_gestaoacademica');
        }
        set_user_preference(self::PREFERENCIA, json_encode($normalizado, JSON_UNESCAPED_UNICODE), $userid);
        return $normalizado;
    }

    /**
     * Descarta o que não for válido e garante ao menos um card em cada coluna,
     * como a tela (cada card escolhe se mostra a entrada ou a saída).
     *
     * @param array $dados disposição recebida
     * @return array disposição limpa
     */
    private static function normalizar(array $dados): array {
        $paineis = [];
        foreach (array_slice(is_array($dados['paineis'] ?? null) ? $dados['paineis'] : [], 0, self::MAX_PAINEIS) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $cx = (string) ($p['cx'] ?? '');
            if (!isset(self::STATUS[$cx])) {
                continue;
            }
            $filtro = (string) ($p['filtro'] ?? '');
            $status = (string) ($p['status'] ?? '');
            // Coluna do card na tela; o que ele mostra (`cx`) é escolha do usuário.
            // Disposição antiga, sem coluna, fica na coluna da caixa mostrada.
            $coluna = (string) ($p['coluna'] ?? $cx);
            $paineis[] = [
                'coluna' => isset(self::STATUS[$coluna]) ? $coluna : $cx,
                'cx' => $cx,
                'filtro' => in_array($filtro, self::FILTROS, true) ? $filtro : 'todas',
                'status' => in_array($status, self::STATUS[$cx], true) ? $status : 'todos',
            ];
        }
        if ($paineis) {
            foreach (array_keys(self::STATUS) as $cx) {
                if (!in_array($cx, array_column($paineis, 'coluna'), true)) {
                    $paineis[] = ['coluna' => $cx, 'cx' => $cx, 'filtro' => 'todas', 'status' => 'todos'];
                }
            }
        }
        // O filtro do Avisos é o nome de uma modalidade de aviso (texto livre do
        // cadastro): só é limitado no tamanho; a tela volta a "todos" quando a
        // modalidade não existe mais no boletim.
        $avisos = trim(clean_param((string) ($dados['avisos'] ?? 'todos'), PARAM_TEXT));
        return [
            'paineis' => $paineis,
            'avisos' => $avisos === '' ? 'todos' : \core_text::substr($avisos, 0, 255),
        ];
    }
}
