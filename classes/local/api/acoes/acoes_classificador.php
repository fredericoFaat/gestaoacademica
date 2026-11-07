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

namespace local_gestaoacademica\local\api\acoes;

defined('MOODLE_INTERNAL') || die();

use local_gestaoacademica\local\auditoria;
use local_gestaoacademica\local\capabilities;
use local_gestaoacademica\local\servicos\avaliacao_aprendizagem;
use local_gestaoacademica\local\servicos\caixas;
use local_gestaoacademica\local\servicos\classificador;
use local_gestaoacademica\local\servicos\cognitivo;
use local_gestaoacademica\local\servicos\tentativas;
use local_gestaoacademica\local\servicos\competencias;
use local_gestaoacademica\local\servicos\csv;
use local_gestaoacademica\local\servicos\cursos;
use local_gestaoacademica\local\servicos\dashboard;
use local_gestaoacademica\local\servicos\diagnostico;
use local_gestaoacademica\local\servicos\curriculos;
use local_gestaoacademica\local\servicos\diarios;
use local_gestaoacademica\local\servicos\docencias;
use local_gestaoacademica\local\servicos\enquetes;
use local_gestaoacademica\local\servicos\especialidades;
use local_gestaoacademica\local\servicos\estrutura;
use local_gestaoacademica\local\servicos\explorador;
use local_gestaoacademica\local\servicos\gestor;
use local_gestaoacademica\local\servicos\historico_discente;
use local_gestaoacademica\local\servicos\historico_docente;
use local_gestaoacademica\local\servicos\informes;
use local_gestaoacademica\local\servicos\legendas;
use local_gestaoacademica\local\servicos\listas_presenca;
use local_gestaoacademica\local\servicos\metodologias;
use local_gestaoacademica\local\servicos\neuro;
use local_gestaoacademica\local\servicos\neuro_atividades;
use local_gestaoacademica\local\servicos\programacao;
use local_gestaoacademica\local\servicos\projetos;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\questionarios;
use local_gestaoacademica\local\servicos\relatorios;
use local_gestaoacademica\local\servicos\tarefas;
use local_gestaoacademica\local\servicos\tri;
use local_gestaoacademica\local\servicos\autorizacoes;
use local_gestaoacademica\local\servicos\unidade_arquivo;
use local_gestaoacademica\local\servicos\unidades;
use local_gestaoacademica\local\servicos\usuarios;
use local_gestaoacademica\local\api\resposta;
use local_gestaoacademica\local\servicos\exclusao;

/**
 * Ações de API do domínio classificador.
 *
 * A classe recebe o envelope já validado pelo roteador e só executa a ação.
 * Cada case encerra a resposta por `resposta::enviar()`; o `return true` final
 * documenta que a ação foi tratada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class acoes_classificador {
    /**
     * Executa uma ação do domínio.
     *
     * @param string $action ação da API
     * @param array $payload payload já validado
     * @return bool verdadeiro quando a ação pertence a este domínio
     */
    public static function executar(string $action, array $payload): bool {
        global $DB, $USER, $CFG;
        $tipo = (string) ($payload['tipo'] ?? '');
        $entidadeCsv = (string) ($payload['entidade'] ?? '');

        switch ($action) {
        case 'classificador_categorias':
            resposta::enviar(['ok' => true, 'categorias' => classificador::categorias(
                (int) $USER->id
            )]);
            return true;

        case 'classificador_questoes':
            resposta::enviar(['ok' => true, 'questoes' => classificador::questoes(
                (int) ($payload['categoriaid'] ?? 0),
                true,
                (int) $USER->id
            )]);
            return true;

        case 'classificador_questao':
            resposta::enviar(['ok' => true, 'questao' => classificador::questao(
                (int) ($payload['questionid'] ?? 0),
                (int) $USER->id
            )]);
            return true;

        case 'classificador_funcoes':
            resposta::enviar(['ok' => true, 'funcoes' => classificador::funcoes(),
                'max' => classificador::MAX_FUNCOES]);
            return true;

        case 'classificador_relacoes':
            resposta::enviar(['ok' => true] + classificador::relacoes(
                (int) ($payload['questionid'] ?? 0),
                (int) $USER->id
            ));
            return true;

        case 'classificador_exportar':
            // Exportação de leitura: questões da categoria com as funções cognitivas
            // relacionadas. Não é entidade de `csv::ENTIDADES`.
            resposta::enviar(['ok' => true, 'csv' => classificador::csv(
                (int) ($payload['categoriaid'] ?? 0),
                (int) $USER->id
            )]);
            return true;

        case 'classificador_modelo':
            resposta::enviar(['ok' => true, 'csv' => classificador::modelo_csv(
                (int) ($payload['categoriaid'] ?? 0),
                (int) $USER->id
            )]);
            return true;

        case 'classificador_previa':
            resposta::enviar(['ok' => true] + classificador::previa_csv(
                (int) ($payload['categoriaid'] ?? 0),
                (string) ($payload['csv'] ?? ''),
                (int) $USER->id
            ));
            return true;

        case 'classificador_importar':
            $categoriaImportada = (int) ($payload['categoriaid'] ?? 0);
            $importacaoRelacoes = classificador::importar_csv(
                $categoriaImportada,
                (string) ($payload['csv'] ?? ''),
                (int) $USER->id
            );
            resposta::auditar('classificador_importar', 'classificador_relacao', $categoriaImportada,
                'Importação de relações da categoria #' . $categoriaImportada
                    . ': ' . $importacaoRelacoes['importados'] . ' questão(ões) classificada(s).', [
                    'categoriaid' => $categoriaImportada,
                    'importados' => $importacaoRelacoes['importados'],
                    'erros' => count($importacaoRelacoes['erros']),
                ]);
            resposta::enviar(['ok' => true] + $importacaoRelacoes);
            return true;

        case 'classificador_relacionar':
            $questaoClassificada = (int) ($payload['questionid'] ?? 0);
            $relacoesClassificadas = classificador::salvar_relacoes(
                $questaoClassificada,
                is_array($payload['funcaoids'] ?? null) ? $payload['funcaoids'] : [],
                (int) $USER->id
            );
            resposta::auditar('classificador_relacionar', 'classificador_relacao', $questaoClassificada,
                'Classificação da questão #' . $questaoClassificada . ' atualizada.', [
                    'questionid' => $questaoClassificada,
                    'funcaoids' => $relacoesClassificadas['funcaoids'],
                ]);
            resposta::enviar(['ok' => true] + $relacoesClassificadas);
            return true;

        }

        return false;
    }
}
