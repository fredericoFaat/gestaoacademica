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
 * Exclusão em lote das listas de Cadastrados (AGENTS.md §10 e §16).
 *
 * A ação `excluir_lote` do `ajax/api.php` é a **única** porta do lote: cada id passa
 * pela exclusão individual do próprio serviço (com as cascatas já testadas), tudo em
 * uma transação, e a API grava **uma** linha de auditoria com a contagem — o mesmo
 * desenho da importação de CSV. Sem este roteador, cada lista precisaria de uma ação
 * de lote própria e a trilha ganharia uma linha por registro.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class exclusao {
    /**
     * Entidades que a exclusão em lote aceita.
     *
     * É a lista das listas de Cadastrados (embutidas ou em seção): quem não está
     * aqui é recusado, em vez de cair em uma tabela por adivinhação.
     */
    public const ENTIDADES = [
        gestor::TIPO_GRUPO, gestor::TIPO_TURMA, gestor::TIPO_SUBTURMA,
        estrutura::SETOR, estrutura::OCUPACAO, estrutura::ACAO, estrutura::CONTEXTO, estrutura::VINCULO,
        'quadro', 'especialidade', 'certificacao',
        competencias::COMPETENCIA, competencias::PERFIL, competencias::FUNCAO_COGNITIVA,
        'fluxo_tipo', 'informe_modalidade', 'informe_modalidade_texto', 'informe',
        'legenda', 'metodologia', 'competencia_modalidade', 'docencia',
        'agenda', 'horario_modalidade', 'programacao',
        'publicacao_modalidade', 'publicacao',
        'lista_presenca', 'diario', 'rotina', 'rotina_modalidade', 'diario_modalidade', 'lista_modalidade',
        unidades::UNIDADE, unidades::EMENTA, unidades::ELEMENTO, unidades::TIPO,
        curriculos::MODULO, curriculos::PERIODO, curriculos::CURRICULO,
        curriculos::VINCULO, curriculos::AVALIACAO_TIPO, curriculos::AVALIACAO,
        // O pré-requisito não tem tabela própria: a linha da lista é o vínculo do
        // currículo e o lote esvazia a lista de pré-requisitos de cada um.
        'prerequisito',
        cursos::TIPO, cursos::CURSO, cursos::VINCULO,
        projetos::PROJETO,
        'enquete', 'modalidade',
        neuro_atividades::ENTIDADE,
    ];

    /**
     * Exclui os registros marcados em uma transação.
     *
     * @param string $entidade uma das de `ENTIDADES`
     * @param array $ids ids marcados na lista
     * @param int $userid quem está excluindo (para as cascatas que o registram)
     * @return int quantos registros foram excluídos
     */
    public static function lote(string $entidade, array $ids, int $userid): int {
        global $DB;
        if (!in_array($entidade, self::ENTIDADES, true)) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        $ids = comum::ids_array($ids);
        if (!$ids) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($ids as $id) {
                self::excluir($entidade, $id, $userid);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return count($ids);
    }

    /**
     * Exclusão individual pelo serviço dono da entidade.
     *
     * @param string $entidade
     * @param int $id
     * @param int $userid
     */
    private static function excluir(string $entidade, int $id, int $userid): void {
        switch ($entidade) {
            case gestor::TIPO_GRUPO:
            case gestor::TIPO_TURMA:
            case gestor::TIPO_SUBTURMA:
                gestor::excluir($entidade, $id);
                return;
            case estrutura::SETOR:
            case estrutura::OCUPACAO:
            case estrutura::ACAO:
            case estrutura::CONTEXTO:
            case estrutura::VINCULO:
                estrutura::excluir($entidade, $id, $userid);
                return;
            case 'quadro':
            case 'especialidade':
            case 'certificacao':
                especialidades::excluir($entidade, $id, $userid);
                return;
            case competencias::COMPETENCIA:
            case competencias::PERFIL:
            case competencias::FUNCAO_COGNITIVA:
                competencias::excluir($entidade, $id, $userid);
                return;
            case 'fluxo_tipo':
                informes::excluir_tipo($id);
                return;
            case 'informe_modalidade':
                informes::excluir_modalidade($id);
                return;
            case 'informe_modalidade_texto':
                informes::excluir_modalidade_texto($id);
                return;
            case 'informe':
                informes::excluir($id);
                return;
            case 'rotina_modalidade':
                rotinas::excluir_modalidade($id);
                return;
            case 'diario_modalidade':
                diario_modalidades::excluir_modalidade($id);
                return;
            case 'lista_modalidade':
                lista_modalidades::excluir_modalidade($id);
                return;
            case 'legenda':
                legendas::excluir($id, $userid);
                return;
            case 'metodologia':
                metodologias::excluir($id, $userid);
                return;
            case 'competencia_modalidade':
                competencia_modalidades::excluir($id, $userid);
                return;
            case 'docencia':
                docencias::excluir($id);
                return;
            case 'agenda':
                programacao::excluir(programacao::AGENDA, $id, $userid);
                return;
            case 'horario_modalidade':
                programacao::excluir(programacao::MODALIDADE, $id, $userid);
                return;
            case 'programacao':
                programacao::excluir(programacao::PROGRAMACAO, $id, $userid);
                return;
            case 'publicacao_modalidade':
                publicacoes::excluir_modalidade($id);
                return;
            case 'publicacao':
                publicacoes::excluir($id);
                return;
            case 'lista_presenca':
                listas_presenca::excluir_lista($id);
                return;
            case 'diario':
                diarios::excluir($id);
                return;
            case 'rotina':
                rotinas::excluir($id);
                return;
            case unidades::UNIDADE:
            case unidades::EMENTA:
            case unidades::ELEMENTO:
            case unidades::TIPO:
                unidades::excluir($entidade, $id, $userid);
                return;
            case curriculos::MODULO:
            case curriculos::PERIODO:
            case curriculos::CURRICULO:
            case curriculos::VINCULO:
            case curriculos::AVALIACAO_TIPO:
            case curriculos::AVALIACAO:
                curriculos::excluir($entidade, $id, $userid);
                return;
            case 'prerequisito':
                // A mesma gravação da etapa: a lista vazia limpa os pré-requisitos do vínculo.
                curriculos::salvar_prerequisitos($id, [], $userid);
                return;
            case cursos::TIPO:
            case cursos::CURSO:
                cursos::excluir($entidade, $id, $userid);
                return;
            case cursos::VINCULO:
                cursos::excluir_vinculo($id, $userid);
                return;
            case projetos::PROJETO:
                projetos::excluir($id, $userid);
                return;
            case 'enquete':
            case 'modalidade':
                enquetes::excluir($entidade, $id);
                return;
            case neuro_atividades::ENTIDADE:
                neuro_atividades::excluir($id);
                return;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }
}
