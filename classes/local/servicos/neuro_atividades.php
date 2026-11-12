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
 * Porta de leitura e escrita das atividades especializadas.
 *
 * A tela (seção de neuroaprendizagem do fluxo "Itens avaliativos e
 * neuroaprendizagem") escolhe a unidade didática, o curso do Moodle vinculado
 * a ela e, dentro desse curso, os quizzes e as lessons que alimentam o relatório
 * de neuroaprendizagem. A seleção fica em
 * `local_gestaoacademica_neuro_atividade`, uma linha por par unidade + curso: o
 * índice único do schema é o que garante o par, e `salvar()` reaproveita a linha
 * existente em vez de criar outra (a mesma unidade pode ter mais de um curso do
 * Moodle vinculado).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class neuro_atividades {
    /** Tabela das atividades escolhidas. */
    public const TABELA = 'local_gestaoacademica_neuro_atividade';

    /** Entidade da trilha de auditoria. */
    public const ENTIDADE = 'neuro_atividade';

    /**
     * Áreas que a seleção de atividades atende, na ordem da tela.
     *
     * A chave é o valor gravado em `area` e o valor é o rótulo exibido; a tela usa a
     * mesma lista e o serviço recusa chave desconhecida (`erro_neuro_area`).
     */
    public const AREAS = [
        'neuroaprendizagem' => 'Neuroaprendizagem',
        'psicopedagogia' => 'Psicopedagogia',
        'coordenacao' => 'Coordenação pedagógica',
    ];

    /** Área padrão: a da tela e das seleções gravadas antes da coluna. */
    public const AREA_PADRAO = 'neuroaprendizagem';

    /**
     * Unidades didáticas cadastradas (primeiro dropdown).
     *
     * @return array id, name e code, em ordem de nome
     */
    public static function unidades(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records('local_gestaoacademica_unidade_curricular', null, 'title ASC, id ASC', 'id, title') as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados à unidade didática (segundo dropdown).
     *
     * O vínculo da unidade com o currículo guarda `courseids`; a mesma unidade
     * pode aparecer em mais de um currículo, então a lista reúne todos.
     *
     * @param int $unidadeid
     * @return array id, fullname e shortname
     */
    public static function cursos(int $unidadeid): array {
        global $DB;
        if ($unidadeid <= 0) {
            return [];
        }
        $courseids = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curriculo_vinculo',
                'courseids',
                'unidadecurricularid = ?',
                [$unidadeid]
            ) as $json
        ) {
            $courseids = array_merge($courseids, comum::ids_array($json));
        }
        $courseids = array_values(array_unique($courseids));
        if (!$courseids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list('course', 'id', $courseids, 'fullname ASC', 'id, fullname, shortname') as $curso) {
            if ((int) $curso->id === SITEID) {
                continue;
            }
            $saida[] = [
                'id' => (int) $curso->id,
                'fullname' => (string) $curso->fullname,
                'shortname' => (string) $curso->shortname,
            ];
        }
        return $saida;
    }

    /**
     * Quizzes do curso do Moodle (multiseleção).
     *
     * @param int $courseid
     * @return array id e name
     */
    public static function quizzes(int $courseid): array {
        global $DB;
        if ($courseid <= 0) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records('quiz', ['course' => $courseid], 'name ASC, id ASC', 'id, name') as $registro) {
            $saida[] = ['id' => (int) $registro->id, 'name' => (string) $registro->name];
        }
        return $saida;
    }

    /**
     * Lessons do curso do Moodle (multiseleção).
     *
     * @param int $courseid
     * @return array id e name
     */
    public static function lessons(int $courseid): array {
        global $DB;
        if ($courseid <= 0) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records('lesson', ['course' => $courseid], 'name ASC, id ASC', 'id, name') as $registro) {
            $saida[] = ['id' => (int) $registro->id, 'name' => (string) $registro->name];
        }
        return $saida;
    }

    /**
     * Atividades cadastradas, com os nomes resolvidos para a lista.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA, null, 'timemodified DESC, id DESC');
        if (!$registros) {
            return [];
        }
        return array_values(array_map([self::class, 'montar'], $registros));
    }

    /**
     * Detalhe de uma atividade cadastrada.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST);
        return self::montar($registro);
    }

    /**
     * Área das atividades especializadas de cada questionário.
     *
     * O perfil cognitivo mostra a área da atividade especializada
     * em que o questionário foi escolhido. O mesmo questionário pode estar em
     * mais de uma seleção; vale a primeira gravada (ordem do id).
     *
     * @return array quizid => ['area' => chave, 'areanome' => rótulo]
     */
    public static function areas_por_quiz(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'id ASC', 'id, area, quizids') as $registro) {
            $area = (string) ($registro->area ?? self::AREA_PADRAO);
            foreach (comum::ids_array($registro->quizids) as $quizid) {
                if (!isset($saida[$quizid])) {
                    $saida[$quizid] = [
                        'area' => $area,
                        'areanome' => self::AREAS[$area] ?? '',
                    ];
                }
            }
        }
        return $saida;
    }

    /**
     * Grava a seleção da unidade e do curso; a linha do par é reaproveitada.
     *
     * @param array $dados id, unidadecurricularid, courseid, quizids, lessonids
     * @param int $autor
     * @return array id e registro salvo
     */
    public static function salvar(array $dados, int $autor): array {
        global $DB;
        $unidadeid = (int) ($dados['unidadecurricularid'] ?? 0);
        $courseid = (int) ($dados['courseid'] ?? 0);
        self::validar_par($unidadeid, $courseid);
        // Área da seleção: ausente/vazia cai na padrão, chave desconhecida é recusada.
        $area = self::area((string) ($dados['area'] ?? ''));

        // Cada lista só aceita id que existe no curso escolhido: a seleção vem da
        // tela, mas a API reforça a propriedade (§14).
        $quizids = self::validar_ids((array) ($dados['quizids'] ?? []), self::quizzes($courseid));
        $lessonids = self::validar_ids((array) ($dados['lessonids'] ?? []), self::lessons($courseid));

        $agora = time();
        $existente = $DB->get_record(self::TABELA, [
            'unidadecurricularid' => $unidadeid,
            'courseid' => $courseid,
        ], 'id');
        $id = (int) ($dados['id'] ?? 0);
        if ($existente && (int) $existente->id !== $id) {
            throw new \moodle_exception('erro_neuro_atividade_duplicada', 'local_gestaoacademica');
        }
        $registro = (object) [
            'unidadecurricularid' => $unidadeid,
            'courseid' => $courseid,
            'area' => $area,
            'quizids' => comum::ids_json($quizids),
            'lessonids' => comum::ids_json($lessonids),
            'usermodified' => $autor,
            'timemodified' => $agora,
        ];
        comum::aplicar_arquivado($registro, $dados);
        if ($id > 0) {
            if (!$DB->record_exists(self::TABELA, ['id' => $id])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $registro->id = $id;
            $DB->update_record(self::TABELA, $registro);
        } else {
            $registro->timecreated = $agora;
            $id = (int) $DB->insert_record(self::TABELA, $registro);
        }
        return ['id' => $id, 'registro' => self::detalhar($id)];
    }

    /**
     * Exclui uma atividade cadastrada.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if (!$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Normaliza a área escolhida contra `AREAS`.
     *
     * @param string $area neuroaprendizagem, psicopedagogia ou coordenacao
     * @return string
     */
    private static function area(string $area): string {
        $area = trim($area);
        if ($area === '') {
            return self::AREA_PADRAO;
        }
        if (!isset(self::AREAS[$area])) {
            throw new \moodle_exception('erro_neuro_area', 'local_gestaoacademica');
        }
        return $area;
    }

    /**
     * Confere a unidade didática e o curso do Moodle vinculado a ela.
     *
     * @param int $unidadeid
     * @param int $courseid
     */
    private static function validar_par(int $unidadeid, int $courseid): void {
        global $DB;
        if ($unidadeid <= 0 || !$DB->record_exists('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid])) {
            throw new \moodle_exception('erro_neuro_unidade', 'local_gestaoacademica');
        }
        if ($courseid <= 0) {
            throw new \moodle_exception('erro_neuro_curso', 'local_gestaoacademica');
        }
        $vinculados = array_column(self::cursos($unidadeid), 'id');
        if (!in_array($courseid, $vinculados, true)) {
            throw new \moodle_exception('erro_neuro_curso', 'local_gestaoacademica');
        }
    }

    /**
     * Normaliza a lista escolhida contra as opções válidas do curso.
     *
     * @param array $escolhidos
     * @param array $validos id e name das atividades do curso
     * @param string $erro chave de erro quando algum id não pertence ao curso
     * @return int[]
     */
    private static function validar_ids(array $escolhidos, array $validos, string $erro = 'erro_neuro_atividade_invalida'): array {
        $ids = comum::ids_array($escolhidos);
        if (!$ids) {
            return [];
        }
        $permitidos = array_column($validos, 'id');
        foreach ($ids as $id) {
            if (!in_array($id, $permitidos, true)) {
                throw new \moodle_exception($erro, 'local_gestaoacademica');
            }
        }
        return $ids;
    }

    /**
     * Registro pronto para a tela: ids, nomes e datas.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function montar(\stdClass $registro): array {
        global $DB;
        $unidadeid = (int) $registro->unidadecurricularid;
        $courseid = (int) $registro->courseid;
        $unidade = $DB->get_record('local_gestaoacademica_unidade_curricular', ['id' => $unidadeid], 'id, title');
        $curso = $DB->get_record('course', ['id' => $courseid], 'id, fullname, shortname');
        $quizids = comum::ids_array($registro->quizids);
        $lessonids = comum::ids_array($registro->lessonids);
        return [
            'id' => (int) $registro->id,
            'unidadecurricularid' => $unidadeid,
            'unidadenome' => $unidade ? (string) $unidade->title : '',
            'unidadecodigo' => $unidade ? (string) $unidade->title : '',
            'courseid' => $courseid,
            'area' => (string) ($registro->area ?? self::AREA_PADRAO),
            'areanome' => self::AREAS[(string) ($registro->area ?? self::AREA_PADRAO)] ?? '',
            'cursonome' => $curso ? (string) $curso->fullname : '',
            'cursoshortname' => $curso ? (string) $curso->shortname : '',
            'quizids' => $quizids,
            'lessonids' => $lessonids,
            'quizzes' => self::nomes('quiz', $quizids),
            'lessons' => self::nomes('lesson', $lessonids),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

    /**
     * Nomes das atividades escolhidas, para exibir na lista e na edição.
     *
     * @param string $tabela quiz ou lesson
     * @param int[] $ids
     * @return array
     */
    private static function nomes(string $tabela, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $saida = [];
        // Quiz e lesson usam `name` (não `title`) como rótulo da atividade.
        foreach ($DB->get_records_list($tabela, 'id', $ids, '', 'id, name') as $registro) {
            $saida[] = ['id' => (int) $registro->id, 'nome' => (string) $registro->name];
        }
        return $saida;
    }
}
