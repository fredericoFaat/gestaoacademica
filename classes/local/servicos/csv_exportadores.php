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
 * Exportadores do CSV, um método por entidade.
 *
 * Extraído de `csv` sem alterar o corpo dos métodos: a fachada (`csv`) continua
 * sendo a porta única (`exportar()`, `analisar()`, `importar()` e `modalidade()`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait csv_exportadores {
    /**
     * Linhas de exportação de livro_notas.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_livro_notas(string $entidade): array {
        // Livro de notas: uma linha por nota, com o contexto pela mesma cadeia da tela.
        return avaliacao_aprendizagem::linhas_csv();
    }

    /**
     * Linhas de exportação de neuro_atividade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_neuro_atividade(string $entidade): array {
        global $DB;
        $linhas = [];
        // Atividades especializadas: a tela mostra unidade, curso, área e as
        // atividades pelo nome; o arquivo repete essas mesmas colunas.
        foreach (neuro_atividades::listar() as $registro) {
            $linhas[] = [
                $entidade,
                $registro['id'],
                $registro['unidadenome'],
                $registro['cursonome'],
                $registro['areanome'],
                implode('|', array_column($registro['quizzes'], 'nome')),
                implode('|', array_column($registro['lessons'], 'nome')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de grupo, turma e subturma.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_cadastro_vinculo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (gestor::listar($entidade) as $registro) {
            $vinculos = self::vinculos_exportados($registro, $entidade);
            $linhas[] = match ($entidade) {
                'grupo' => [$entidade, $registro->id, $registro->title,
                    (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['coortes']],
                'turma' => [$entidade, $registro->id, $registro->title,
                    (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['grupos']],
                default => [$entidade, $registro->id, $registro->title,
                    (string) ($registro->description ?? ''), $vinculos['usuarios'], $vinculos['turmas']],
            };
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de modalidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_modalidade(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (enquetes::listar_modalidades() as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade->id,
                $modalidade->title,
                self::codigo_registro(enquetes::TABELA_TIPO, (int) $modalidade->tipoid),
                json_encode($modalidade->perguntas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                implode('|', (array) ($modalidade->perfis ?? [])),
            ];
            // Metadados curriculares: Título (ou Título#id quando se repete), por `|`.
            foreach (enquetes::METADADOS_MODALIDADE as $coluna => [$tabela]) {
                $linhas[count($linhas) - 1][] = implode('|', array_filter(array_map(
                    static fn(int $id): string => self::token_registro($tabela, $id),
                    (array) ($modalidade->{$coluna} ?? [])
                )));
            }
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de enquete.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_enquete(string $entidade): array {
        global $DB;
        $linhas = [];
        $modalidades = $DB->get_records_menu(enquetes::TABELA_MODALIDADE, null, '', 'id, title');
        foreach (enquetes::listar_enquetes() as $enquete) {
            $subturmas = [];
            foreach (comum::ids_array($enquete->subturmaids ?? '') as $sid) {
                $subturmas[] = self::token_registro('local_gestaoacademica_subturma', $sid);
            }
            $usuarios = [];
            foreach (comum::ids_array($enquete->userids ?? '') as $uid) {
                $username = $DB->get_field('user', 'username', ['id' => $uid]);
                if ($username) {
                    $usuarios[] = $username;
                }
            }
            $linhas[] = [
                $entidade,
                $enquete->id,
                $modalidades[(int) $enquete->modalidadeid] ?? '',
                implode('|', array_filter($subturmas, 'strlen')),
                implode('|', array_filter($usuarios, 'strlen')),
                // Unidade didática da enquete (opcional): vazia quando não escolhida.
                (int) ($enquete->unidadeid ?? 0) > 0
                    ? self::token_registro(unidades::TABELA_UNIDADE, (int) $enquete->unidadeid)
                    : '',
                date('d/m/Y', (int) $enquete->datainicio),
                date('d/m/Y', (int) $enquete->datafim),
                !empty($enquete->anonima) ? 'Sim' : 'Não',
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de tipo_uc.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_tipo_uc(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (unidades::listar_tipos() as $tipo) {
            $linhas[] = [$entidade, $tipo['id'], $tipo['title']];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de unidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_unidade(string $entidade): array {
        global $DB;
        $linhas = [];
        // A tabela de tipos guarda o código em `title` (a coluna `code` não existe):
        // com `id, code` a exportação da etapa quebrava no banco.
        $tipos = $DB->get_records_menu(unidades::TABELA_TIPO, null, '', 'id, title');
        foreach (unidades::listar_unidades() as $unidade) {
            $linhas[] = [
                $entidade,
                $unidade['id'],
                $unidade['title'],
                (string) ($unidade['description'] ?? ''),
                (string) ($unidade['sigla'] ?? ''),
                // Cor como chave da paleta (vazia = sem cor).
                (string) ($unidade['cor'] ?? ''),
                (string) ($tipos[(int) $unidade['tipoid']] ?? ''),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de ementa.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_ementa(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (unidades::listar_ementas() as $ementa) {
            $unidades = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                $ementa['unidadecurricularids']
            );
            $linhas[] = [
                $entidade,
                $ementa['id'],
                $ementa['title'],
                (string) ($ementa['description'] ?? ''),
                implode('|', array_filter($unidades, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de elemento.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_elemento(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (unidades::listar_elementos() as $elemento) {
            $ementas = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_EMENTA, $id),
                $elemento['ementaids']
            );
            $competencias = array_map(
                static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                $elemento['competenciaids']
            );
            $tiposconteudo = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_TIPO_CONTEUDO, $id),
                $elemento['tipoconteudoids']
            );
            $linhas[] = [
                $entidade,
                $elemento['id'],
                $elemento['title'],
                (string) ($elemento['description'] ?? ''),
                implode('|', array_filter($ementas, 'strlen')),
                self::tepr(!empty($elemento['teoria']), !empty($elemento['pratica'])),
                implode('|', array_filter($competencias, 'strlen')),
                implode('|', array_filter($tiposconteudo, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de fluxo_tipo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_fluxo_tipo(string $entidade): array {
        global $DB;
        $linhas = [];
        // Todos os tipos, com as modalidades que cada um atende.
        foreach (enquetes::listar_tipos() as $tipo) {
            $tarefas = [];
            foreach ($tipo->tarefas as $tarefa) {
                $username = $DB->get_field('user', 'username', ['id' => (int) $tarefa['userid']]);
                $tarefas[] = $tarefa['tipo'] . ':' . $username;
            }
            $linhas[] = [$entidade, $tipo->id, $tipo->title,
                implode('|', $tipo->modalidades), !empty($tipo->forafluxo) ? 'Sim' : 'Não',
                implode('|', $tarefas)];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de informe_modalidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_informe_modalidade(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (informes::listar_modalidades() as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                (string) ($modalidade['description'] ?? ''),
                json_encode($modalidade['itens'], JSON_UNESCAPED_UNICODE),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de informe_modalidade_texto.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_informe_modalidade_texto(string $entidade): array {
        global $DB;
        $linhas = [];
        // O `tipocodigo` é o código da **modalidade de fluxo** da modalidade e `campos`
        // repete a lista do formulário, na ordem, com o tipo de cada campo.
        foreach (informes::listar_modalidades_texto() as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                self::codigo_registro(enquetes::TABELA_TIPO, (int) ($modalidade['tipoid'] ?? 0)),
                json_encode(array_map(static fn(array $area): array => [
                    'nome' => $area['nome'],
                    'tipo' => $area['tipo'] ?? 'texto',
                    'coluna' => (string) ($area['coluna'] ?? ''),
                    'linha' => (int) ($area['linha'] ?? 1),
                    'responsavel' => (string) ($area['responsavel'] ?? 'encaminhador'),
                    'categoriaid' => (int) ($area['categoriaid'] ?? 0),
                ], $modalidade['areas']), JSON_UNESCAPED_UNICODE),
                // Perfis que veem a modalidade na escolha (vazio = todos).
                implode('|', $modalidade['perfis'] ?? []),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de informe.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_informe(string $entidade): array {
        global $DB;
        $linhas = [];
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $modalidades = [];
        foreach (informes::listar_modalidades() as $modalidade) {
            $modalidades[(int) $modalidade['id']] = (string) $modalidade['title'];
        }
        foreach (informes::listar() as $informe) {
            $linhas[] = [
                $entidade,
                $informe['id'],
                $informe['title'],
                (string) ($tipos[(int) $informe['tipoid']] ?? ''),
                (string) ($modalidades[(int) $informe['informemodalidadeid']] ?? ''),
                // O arquivo mantém o formato `[{texto, cumprido}]` da importação: as
                // marcações por participante (com nomes) não vão para o CSV.
                $informe['checklist'] ? json_encode(array_map(
                    static fn(array $item): array => [
                        'ordem' => $item['ordem'],
                        'texto' => $item['texto'],
                        'cumprido' => $item['cumprido'],
                    ],
                    $informe['checklist']
                ), JSON_UNESCAPED_UNICODE) : '',
                // Siglas das legendas escolhidas nos campos: a importação não lê a
                // coluna (o informe importado entra sem campos), ela é a referência
                // da legenda para quem consulta o arquivo (§16).
                implode('|', informes::siglas_legendas((string) ($DB->get_field(
                    enquetes::TABELA_ENQUETE,
                    'campos',
                    ['id' => (int) $informe['id']]
                ) ?: ''))),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de quadro.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_quadro(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (especialidades::listar_quadros() as $quadro) {
            $linhas[] = [$entidade, $quadro['id'], $quadro['title'],
                (string) ($quadro['description'] ?? ''), (string) ($quadro['sigla'] ?? '')];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de certificacao.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_certificacao(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (especialidades::listar_certificacoes() as $certificacao) {
            $linhas[] = [$entidade, $certificacao['id'], $certificacao['title'],
                (string) ($certificacao['description'] ?? ''), $certificacao['sigla'],
                // Perfis por competências da certificação (opcional).
                implode('|', array_filter(array_map(
                    static fn(int $id): string => self::token_registro(competencias::TABELA_PERFIL, $id),
                    $certificacao['perfilids'] ?? []
                ), 'strlen'))];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de especialidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_especialidade(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (especialidades::listar_especialidades() as $especialidade) {
            $quadros = array_map(
                static fn(int $id): string => self::token_registro(especialidades::TABELA_QUADRO, $id),
                $especialidade['quadroids']
            );
            $ocupacoes = array_map(
                static fn(int $id): string => self::token_registro(especialidades::TABELA_OCUPACAO, $id),
                $especialidade['ocupacaoids']
            );
            $linhas[] = [
                $entidade,
                $especialidade['id'],
                $especialidade['title'],
                (string) ($especialidade['description'] ?? ''),
                (string) ($especialidade['sigla'] ?? ''),
                implode('|', array_filter($quadros, 'strlen')),
                implode('|', array_filter($ocupacoes, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de competencia.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_competencia(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (competencias::listar_competencias() as $competencia) {
            $linhas[] = [$entidade, $competencia['id'], $competencia['title'],
                (string) ($competencia['description'] ?? '')];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de perfil.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_perfil(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (competencias::listar_perfis() as $perfil) {
            $lista = array_map(
                static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                $perfil['competenciaids']
            );
            $linhas[] = [
                $entidade,
                $perfil['id'],
                $perfil['title'],
                (string) ($perfil['description'] ?? ''),
                (string) ($perfil['sigla'] ?? ''),
                implode('|', array_filter($lista, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de funcao_cognitiva.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_funcao_cognitiva(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (competencias::listar_funcoes_cognitivas() as $funcao) {
            $linhas[] = [
                $entidade,
                $funcao['id'],
                $funcao['title'],
                (string) ($funcao['description'] ?? ''),
                (string) ($funcao['sigla'] ?? ''),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de contexto.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_contexto(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (estrutura::listar_contextos() as $contexto) {
            $lista = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                $contexto['ocupacaoids']
            );
            $listacompetencias = array_map(
                static fn(int $id): string => self::token_registro(competencias::TABELA_COMPETENCIA, $id),
                $contexto['competenciaids']
            );
            $linhas[] = [
                $entidade,
                $contexto['id'],
                $contexto['title'],
                (string) ($contexto['description'] ?? ''),
                (string) ($contexto['sigla'] ?? ''),
                implode('|', array_filter($lista, 'strlen')),
                implode('|', array_filter($listacompetencias, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de agenda.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_agenda(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (programacao::listar()['agendas'] as $agenda) {
            // Curso e subturmas da agenda: o Título do curso (a importação resolve
            // por Título, código ou Título#id) e as subturmas relacionadas a ela.
            $cursoid = (int) ($agenda['cursoid'] ?? 0);
            $curso = $cursoid > 0
                ? (string) $DB->get_field(cursos::TABELA_CURSO, 'title', ['id' => $cursoid])
                : '';
            $linhas[] = [$entidade, $agenda['id'], $agenda['title'],
                (string) ($agenda['modalidadecode'] ?? ''),
                (string) ($agenda['description'] ?? ''),
                $curso,
                implode('|', array_map('strval', $agenda['subturmas'] ?? []))];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de horario_modalidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_horario_modalidade(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (programacao::listar()['modalidades'] as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                json_encode($modalidade['eventos'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de programacao.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_programacao(string $entidade): array {
        global $DB;
        $linhas = [];
        // Cursos acadêmicos do plugin: o nome acompanha o id do evento no arquivo.
        $cursos = $DB->get_records_menu(cursos::TABELA_CURSO, null, '', 'id, title');
        foreach (programacao::listar()['programacoes'] as $item) {
            // A agenda nasce com uma programação vazia; só entra no CSV a
            // que já tem modalidade de horário e dias configurados.
            if ((int) $item['totaldias'] === 0) {
                continue;
            }
            $detalhe = programacao::detalhar(programacao::PROGRAMACAO, (int) $item['id']);
            $dias = [];
            foreach ($detalhe['dias'] as $dia) {
                $eventos = [];
                foreach ($dia['eventos'] as $evento) {
                    // Tudo o que o evento grava sai com o id que a importação lê
                    // (`programacao::salvar_programacao()`): unidades, curso
                    // acadêmico (o projeto é herdado dele), subturmas e docentes.
                    // Ao lado de cada id vai o nome, só para leitura: a importação
                    // ignora as chaves de nome, as reprogramações e os registros.
                    $linha = [
                        // Id do evento: a importação edita este evento (mesmo que o
                        // nome ou o horário mudem no arquivo), sem recriá-lo.
                        'id' => (int) ($evento['id'] ?? 0),
                        'name' => $evento['name'],
                        'starttime' => $evento['starttime'],
                        'endtime' => $evento['endtime'],
                        'unidadeids' => $evento['unidadeids'],
                        'unidades' => $evento['unidades'],
                        'cursoid' => (int) $evento['cursoid'],
                        'curso' => (int) $evento['cursoid'] > 0
                            ? (string) ($cursos[(int) $evento['cursoid']] ?? '') : '',
                        'projetoid' => (int) $evento['projetoid'],
                        'projeto' => (string) ($evento['projetonome'] ?? ''),
                        'subturmaids' => $evento['subturmaids'],
                        'subturmas' => $evento['subturmas'],
                        'docenteids' => $evento['docenteids'],
                        'docentes' => $evento['docentes'],
                    ];
                    // Curso do Moodle: só nos eventos antigos (anteriores ao curso
                    // acadêmico do plugin), que a importação ainda aceita.
                    if ((int) $evento['courseid'] > 0) {
                        $linha['courseid'] = (int) $evento['courseid'];
                    }
                    // Unidade para a qual uma lista de presença reprogramou a presença.
                    $reprogramacoes = array_map(
                        static fn(array $r): array => ['unidade' => $r['unidade'], 'lista' => $r['lista']],
                        $evento['reprogramacoes'] ?? []
                    );
                    if ($reprogramacoes) {
                        $linha['reprogramacoes'] = $reprogramacoes;
                    }
                    // Listas de presença e diários de instrução que registram o evento.
                    $registros = array_values(array_map(
                        static fn(array $r): string => (string) $r['title'],
                        $evento['listas'] ?? []
                    ));
                    if ($registros) {
                        $linha['registros'] = $registros;
                    }
                    $eventos[] = $linha;
                }
                $dias[] = ['data' => (string) ($dia['datacalendario'] ?? date('Y-m-d', (int) $dia['data'])),
                    'eventos' => $eventos];
            }
            $linhas[] = [
                $entidade,
                $item['id'],
                $item['agendacode'],
                json_encode($dias, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de publicacao_modalidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_publicacao_modalidade(string $entidade): array {
        global $DB;
        $linhas = [];
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        foreach (publicacoes::listar_modalidades() as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                (string) ($tipos[(int) $modalidade['tipoid']] ?? ''),
                $modalidade['template'],
                json_encode($modalidade['slots'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                implode('|', (array) ($modalidade['perfis'] ?? [])),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de publicacao.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_publicacao(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (publicacoes::listar() as $item) {
            $modalidade = publicacoes::detalhar_modalidade((int) $item['modalidadeid']);
            $valores = publicacoes::valores((int) $item['id']);
            $exportados = [];
            foreach ($modalidade['slots'] as $slot) {
                $exportados[$slot['token']] = self::valor_publicacao_exportado(
                    $slot['tipo'],
                    $valores[$slot['token']] ?? ''
                );
            }
            $linhas[] = [
                $entidade,
                $item['id'],
                $modalidade['title'],
                // Perfis que veem o aviso no Avisos; vazio = todos os perfis.
                implode('|', $item['perfis'] ?? []),
                json_encode($exportados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de vinculo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_vinculo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (estrutura::listar_vinculos() as $vinculo) {
            $username = $DB->get_field('user', 'username', ['id' => (int) $vinculo['userid']]);
            $ocupacoes = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                $vinculo['ocupacaoids']
            );
            $setores = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_SETOR, $id),
                $vinculo['setorids']
            );
            $linhas[] = [
                $entidade,
                $vinculo['id'],
                (string) $username,
                implode('|', array_filter($ocupacoes, 'strlen')),
                implode('|', array_filter($setores, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de os tipos do currículo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo_tipo(string $entidade): array {
        global $DB;
        $linhas = [];
        $chave = match ($entidade) {
            'curriculo_modulo_tipo' => 'modulos',
            'curriculo_periodo_tipo' => 'periodos',
            default => 'avaliacaotipos',
        };
        foreach (curriculos::listar()[$chave] as $item) {
            $linhas[] = [$entidade, $item['id'], $item['title'],
                (string) ($item['description'] ?? '')];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curriculo_campo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo_campo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (curriculos::listar()['campos'] as $item) {
            $linhas[] = [$entidade, $item['id'], $item['title'],
                (string) ($item['description'] ?? '')];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curriculo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (curriculos::listar()['curriculos'] as $item) {
            $linhas[] = [$entidade, $item['id'], $item['title'],
                (string) ($item['description'] ?? ''),
                (int) $item['datainicio'] > 0 ? date('d/m/Y', (int) $item['datainicio']) : ''];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curriculo_vinculo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo_vinculo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (curriculos::listar()['vinculos'] as $vinculo) {
            $cursos = [];
            foreach ($vinculo['courseids'] as $courseid) {
                $token = self::token_curso((int) $courseid);
                if ($token !== '') {
                    $cursos[] = $token;
                }
            }
            $linhas[] = [
                $entidade,
                $vinculo['id'],
                self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                self::codigo_registro(unidades::TABELA_UNIDADE, (int) $vinculo['unidadecurricularid']),
                (string) $vinculo['cargahoraria'],
                (string) ($vinculo['camponome'] ?? ''),
                self::codigo_registro(curriculos::TABELA_MODULO, (int) $vinculo['modulotipoid']),
                self::codigo_registro(curriculos::TABELA_PERIODO, (int) $vinculo['periodotipoid']),
                implode('|', $cursos),
                // Ocupações da unidade no currículo; perfis e certificações são herdados delas.
                implode('|', array_filter(array_map(
                    static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                    $vinculo['ocupacaoids'] ?? []
                ), 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curriculo_prerequisito.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo_prerequisito(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (curriculos::listar()['vinculos'] as $vinculo) {
            $prerequisitos = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                $vinculo['prerequisitoids']
            );
            $prerequisitos = array_filter($prerequisitos, 'strlen');
            // Vínculo sem pré-requisito não gera linha: importar as mesmas
            // linhas de volta restaura exatamente o que foi exportado.
            if (!$prerequisitos) {
                continue;
            }
            $linhas[] = [
                $entidade,
                $vinculo['id'],
                self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                self::codigo_registro(unidades::TABELA_UNIDADE, (int) $vinculo['unidadecurricularid']),
                implode('|', $prerequisitos),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curriculo_avaliacao.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curriculo_avaliacao(string $entidade): array {
        global $DB;
        $linhas = [];
        $temquiz = $DB->get_manager()->table_exists('quiz');
        foreach (curriculos::listar()['avaliacoes'] as $avaliacao) {
            $unidades = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                $avaliacao['unidadecurricularids']
            );
            $ementas = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_EMENTA, $id),
                $avaliacao['ementaids']
            );
            $tipos = array_map(
                static fn(int $id): string => self::token_registro(curriculos::TABELA_AVALIACAO_TIPO, $id),
                $avaliacao['avaliacaotipoids']
            );
            // Sem a tabela do quiz no site não há o que exportar na coluna.
            $quizzes = $temquiz ? array_map(
                static fn(int $id): string => self::token_registro('quiz', $id),
                $avaliacao['quizids']
            ) : [];
            $linhas[] = [
                $entidade,
                $avaliacao['id'],
                $avaliacao['title'],
                (string) ($avaliacao['description'] ?? ''),
                $avaliacao['sigla'],
                implode('|', array_filter($ementas, 'strlen')),
                implode('|', array_filter($unidades, 'strlen')),
                implode('|', array_filter($tipos, 'strlen')),
                implode('|', array_filter($quizzes, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curso_tipo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curso_tipo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (cursos::listar()['tipos'] as $item) {
            $linhas[] = [$entidade, $item['id'], $item['title'],
                (string) ($item['description'] ?? '')];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curso.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curso(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (cursos::listar()['cursos'] as $curso) {
            $linhas[] = [
                $entidade,
                $curso['id'],
                $curso['title'],
                (string) ($curso['description'] ?? ''),
                $curso['sigla'],
                self::codigo_registro(cursos::TABELA_TIPO, (int) $curso['tipoid']),
                $curso['datainicio'] > 0 ? date('d/m/Y', (int) $curso['datainicio']) : '',
                $curso['datafim'] > 0 ? date('d/m/Y', (int) $curso['datafim']) : '',
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de projeto.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_projeto(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (projetos::listar()['projetos'] as $item) {
            // A regra é exportada com o código da modalidade, no mesmo
            // formato JSON da importação (o id fica só no `id` da linha).
            $regranota = [];
            foreach ($item['regranota'] as $linharegra) {
                $regranota[] = [
                    'tipocodigo' => self::codigo_registro(
                        curriculos::TABELA_AVALIACAO_TIPO,
                        (int) $linharegra['tipoid']
                    ),
                    'peso' => $linharegra['peso'],
                ];
            }
            $linhas[] = [$entidade, $item['id'], $item['title'],
                (string) ($item['description'] ?? ''), $item['sigla'], $item['frequencia'],
                json_encode($regranota, JSON_UNESCAPED_UNICODE)];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de curso_vinculo.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_curso_vinculo(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (cursos::listar()['vinculos'] as $vinculo) {
            $turmas = array_map(
                static fn(int $id): string => self::token_registro('local_gestaoacademica_turma', $id),
                $vinculo['turmaids']
            );
            $especialidades = array_map(
                static fn(int $id): string => self::token_registro(especialidades::TABELA_ESPECIALIDADE, $id),
                $vinculo['especialidadeids']
            );
            $linhas[] = [
                $entidade,
                $vinculo['id'],
                self::codigo_registro(cursos::TABELA_CURSO, (int) $vinculo['cursoid']),
                self::codigo_registro(projetos::TABELA, (int) $vinculo['projetoid']),
                self::codigo_registro(curriculos::TABELA_CURRICULO, (int) $vinculo['curriculoid']),
                self::codigo_registro(competencias::TABELA_PERFIL, (int) $vinculo['perfilid']),
                implode('|', array_filter($turmas, 'strlen')),
                implode('|', array_filter($especialidades, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de lista_presenca.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_lista_presenca(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (listas_presenca::listar_listas() as $resumo) {
            $enqueteid = (int) $resumo['enqueteid'];
            // Sem a linha satélite a lista não tem detalhe: fica fora do arquivo.
            if (!$DB->record_exists(listas_presenca::TABELA_LISTA, ['enqueteid' => $enqueteid])) {
                continue;
            }
            $detalhe = listas_presenca::detalhar_lista($enqueteid);
            $eventos = [];
            foreach ($detalhe['eventos'] as $evento) {
                $eventos[] = [
                    'data' => date('Y-m-d', (int) $evento['data']),
                    'starttime' => (string) $evento['starttime'],
                    'endtime' => (string) $evento['endtime'],
                    'name' => (string) $evento['nome'],
                ];
            }
            $presencas = [];
            foreach ($detalhe['alunos'] as $aluno) {
                $motivolegendaid = (int) ($aluno['motivolegendaid'] ?? 0);
                $presencas[] = [
                    'usuario' => (string) $DB->get_field('user', 'username', ['id' => (int) $aluno['userid']]),
                    'presenca' => (string) $aluno['presenca'],
                    // Motivo de ausência: o código da legenda, o mesmo token que a
                    // importação aceita. Ausente sem motivo sai com a célula vazia.
                    'motivo' => $motivolegendaid > 0
                        ? self::codigo_registro('local_gestaoacademica_legenda', $motivolegendaid) : '',
                    // A sigla da legenda acompanha a relação: é o rótulo curto que as
                    // telas usam (a importação ignora a chave).
                    'motivosigla' => $motivolegendaid > 0
                        ? (string) $DB->get_field(
                            legendas::TABELA_LEGENDA,
                            'sigla',
                            ['id' => $motivolegendaid]
                        ) : '',
                    'observacao' => (string) ($aluno['observacao'] ?? ''),
                ];
            }
            // A coluna `responsavel` é o **docente designado** que assina a lista;
            // o acesso irregular e o docente ausente voltam no arquivo para a
            // reimportação reproduzir a mesma lista.
            $docenteid = (int) ($detalhe['docenteid'] ?? 0);
            $linhas[] = [
                $entidade,
                $enqueteid,
                $detalhe['title'],
                self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                (string) $detalhe['projetocode'],
                $docenteid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $docenteid]) : '',
                !empty($detalhe['acessoirregular']) ? 'Sim' : 'Não',
                !empty($detalhe['docenteausente']) ? 'Sim' : 'Não',
                (string) $detalhe['observacoes'],
                json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode($presencas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de legenda.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_legenda(string $entidade): array {
        $linhas = [];
        foreach (legendas::listar() as $legenda) {
            $servicos = $legenda['servicos'] ?? [];
            $linhas[] = [
                $entidade,
                $legenda['id'],
                $legenda['title'],
                (string) ($legenda['categoria'] ?? ''),
                (string) ($legenda['description'] ?? ''),
                (string) ($legenda['sigla'] ?? ''),
                in_array(legendas::SERVICO_LISTA_PRESENCA, $servicos, true) ? 'Sim' : 'Não',
                in_array(legendas::SERVICO_DIARIO, $servicos, true) ? 'Sim' : 'Não',
                in_array(legendas::SERVICO_INFORME, $servicos, true) ? 'Sim' : 'Não',
                in_array(legendas::SERVICO_ACOMPANHAMENTO_DISCENTE, $servicos, true) ? 'Sim' : 'Não',
                in_array(legendas::SERVICO_ACOMPANHAMENTO_DOCENTE, $servicos, true) ? 'Sim' : 'Não',
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de diario.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_diario(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (diarios::listar() as $resumo) {
            $detalhe = diarios::detalhar((int) $resumo['id']);
            // Os fatos do diário são o snapshot das legendas: o código do fato
            // é o da legenda que o originou.
            $codigos = [];
            $siglas = [];
            foreach ($detalhe['fatos'] as $fato) {
                $codigos[(int) $fato['legendaid']] = (string) $fato['title'];
                // A sigla acompanha a relação: é o rótulo curto que as telas usam
                // (a importação ignora a chave).
                $siglas[(int) $fato['legendaid']] = (string) ($fato['sigla'] ?? '');
            }
            $alunos = [];
            foreach ($detalhe['alunos'] as $aluno) {
                $marcados = [];
                $marcadassiglas = [];
                foreach ($aluno['fatolegendaids'] as $legendaid) {
                    if (isset($codigos[$legendaid])) {
                        $marcados[] = $codigos[$legendaid];
                        $marcadassiglas[] = $siglas[$legendaid] ?? '';
                    }
                }
                $alunos[] = [
                    'usuario' => (string) $DB->get_field(
                        'user',
                        'username',
                        ['id' => (int) $aluno['userid']]
                    ),
                    'observacao' => (string) $aluno['observacao'],
                    'fatos' => $marcados,
                    'fatossiglas' => $marcadassiglas,
                ];
            }
            $eventos = [];
            foreach ($detalhe['eventos'] as $evento) {
                $eventos[] = [
                    'data' => date('Y-m-d', (int) $evento['data']),
                    'starttime' => (string) $evento['starttime'],
                    'endtime' => (string) $evento['endtime'],
                    'name' => (string) $evento['nome'],
                ];
            }
            // Conteúdos curriculares do diário: o código do conteúdo é o título.
            $conteudos = [];
            foreach ($detalhe['conteudos'] ?? [] as $conteudo) {
                $conteudos[] = (string) $conteudo['title'];
            }
            $metodologias = [];
            foreach ($detalhe['metodologias'] ?? [] as $metodologia) {
                $metodologias[] = (string) $metodologia['title'];
            }
            $ementas = [];
            foreach ($detalhe['ementas'] ?? [] as $ementa) {
                $ementas[] = (string) $ementa['title'];
            }
            $linhas[] = [
                $entidade,
                $resumo['id'],
                (string) $detalhe['title'],
                self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                self::token_curso((int) $detalhe['cursoid']),
                json_encode($eventos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                implode('|', $ementas),
                implode('|', $conteudos),
                implode('|', $metodologias),
                json_encode($alunos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação do diário de rotina: um JSON de registros por diário,
     * com a turma, as subturmas e as unidades pelo Título (o formato que a
     * importação lê).
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_rotina(string $entidade): array {
        $linhas = [];
        foreach (rotinas::listar() as $resumo) {
            $detalhe = rotinas::detalhar((int) $resumo['id']);
            $linhas[] = [
                $entidade,
                $resumo['id'],
                (string) $detalhe['title'],
                self::codigo_registro(enquetes::TABELA_TIPO, (int) $detalhe['tipoid']),
                (string) $detalhe['cursonome'],
                json_encode(self::registros_rotina_csv($detalhe['registros']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ];
        }
        return $linhas;
    }

    /**
     * Registros do diário de rotina no formato do CSV.
     *
     * @param array $registros saída de `rotinas::detalhar()`
     * @return array
     */
    private static function registros_rotina_csv(array $registros): array {
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'data' => (string) $registro['datacalendario'],
                'descricao' => (string) $registro['descricao'],
                'legenda' => (string) $registro['legenda'],
                // Todas as legendas do registro (a importação aceita a lista).
                'legendas' => array_column($registro['legendas'] ?? [], 'title'),
                // Sigla só para leitura (a importação localiza pela legenda).
                'legendasigla' => (string) $registro['legendasigla'],
                'turma' => (string) $registro['turma'],
                'subturmas' => array_column($registro['subturmas'], 'nome'),
                'unidades' => array_column($registro['unidades'], 'nome'),
            ];
        }
        return $saida;
    }

    /**
     * Linha de exemplo do diário de rotina, com o primeiro curso e a primeira
     * turma disponíveis e a primeira legenda de "Registros de rotina".
     *
     * @param string $entidade
     * @return array
     */
    private static function exemplo_rotina(string $entidade): array {
        global $USER;
        $cursos = rotinas::cursos((int) ($USER->id ?? 0));
        $curso = $cursos[0] ?? null;
        $turma = $curso['turmas'][0] ?? null;
        $legenda = rotinas::legendas()[0] ?? null;
        return [
            $entidade,
            '0',
            rotinas::PREFIXO . '9001',
            self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', rotinas::MODALIDADE),
            (string) ($curso['nome'] ?? 'Curso_0001'),
            json_encode([[
                'data' => date('Y-m-d'),
                'descricao' => 'Descrição do registro',
                'legenda' => (string) ($legenda['title'] ?? 'Legenda_0001'),
                'turma' => (string) ($turma['nome'] ?? ''),
                'subturmas' => [],
                'unidades' => [],
            ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * Linhas de exportação de metodologia.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_metodologia(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (metodologias::listar() as $metodologia) {
            $linhas[] = [
                $entidade,
                $metodologia['id'],
                $metodologia['title'],
                (string) ($metodologia['description'] ?? ''),
                (string) ($metodologia['sigla'] ?? ''),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de rotina_modalidade: a modalidade de fluxo e a
     * check-list pelo Título, como a importação as resolve.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_rotina_modalidade(string $entidade): array {
        return self::linhas_modalidade_diario($entidade, rotinas::listar_modalidades());
    }

    /**
     * Linhas de exportação de diario_modalidade (o mesmo formato da de rotina).
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_diario_modalidade(string $entidade): array {
        return self::linhas_modalidade_diario($entidade, diario_modalidades::listar_modalidades());
    }

    /**
     * Linhas de exportação de lista_modalidade (o mesmo formato da de rotina).
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_lista_modalidade(string $entidade): array {
        return self::linhas_modalidade_diario($entidade, lista_modalidades::listar_modalidades());
    }

    /**
     * Linhas das modalidades de diário (rotina e instrução): modalidade de fluxo e
     * check-list pelo Título, como a importação as resolve.
     *
     * @param string $entidade
     * @param array $modalidades
     * @return array
     */
    private static function linhas_modalidade_diario(string $entidade, array $modalidades): array {
        global $DB;
        $linhas = [];
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $checklists = $DB->get_records_menu(informes::TABELA_MODALIDADE, null, '', 'id, title');
        foreach ($modalidades as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                (string) ($modalidade['description'] ?? ''),
                (string) ($tipos[(int) $modalidade['tipoid']] ?? ''),
                (string) ($checklists[(int) ($modalidade['informemodalidadeid'] ?? 0)] ?? ''),
                implode('|', (array) ($modalidade['perfis'] ?? [])),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de competencia_modalidade.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_competencia_modalidade(string $entidade): array {
        global $DB;
        $linhas = [];
        foreach (competencia_modalidades::listar() as $modalidade) {
            $linhas[] = [
                $entidade,
                $modalidade['id'],
                $modalidade['title'],
                (string) ($modalidade['sigla'] ?? ''),
                (string) ($modalidade['description'] ?? ''),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de docencia.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_docencia(string $entidade): array {
        global $DB;
        $linhas = [];
        // O docente sai pelo username (o que a importação espera) e as
        // unidades pelo Título, com `Nome#id` quando o título se repete.
        foreach (docencias::listar() as $docencia) {
            $unidades = [];
            foreach ($docencia['unidadeids'] as $unidadeid) {
                $unidades[] = self::token_registro('local_gestaoacademica_unidade_curricular', $unidadeid);
            }
            // Ocupações e setores da designação, como tokens (Título ou Título#id).
            $ocupacoes = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                comum::ids_array($docencia['ocupacaoids'] ?? '')
            );
            $setores = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_SETOR, $id),
                comum::ids_array($docencia['setorids'] ?? '')
            );
            $certificacoes = array_map(
                static fn(int $id): string => self::token_registro(especialidades::TABELA_CERTIFICACAO, $id),
                comum::ids_array($docencia['certificacaoids'] ?? '')
            );
            $linhas[] = [
                $entidade,
                $docencia['id'],
                $docencia['title'],
                (string) ($docencia['description'] ?? ''),
                (string) $DB->get_field('user', 'username', ['id' => (int) $docencia['userid']]),
                implode('|', array_filter($unidades, 'strlen')),
                (string) (int) ($docencia['unidadesemvigor'] ?? 0),
                implode('|', array_filter($ocupacoes, 'strlen')),
                implode('|', array_filter($setores, 'strlen')),
                implode('|', array_filter($certificacoes, 'strlen')),
                date('d/m/Y', (int) $docencia['datainicio']),
                date('d/m/Y', (int) $docencia['datafim']),
                implode('|', (array) ($docencia['perfis'] ?? [])),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de ocupacao.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_ocupacao(string $entidade): array {
        global $DB;
        $linhas = [];
        // A ocupação leva as certificações e os perfis por competências dela como
        // tokens (código, nome ou `Nome#id`), os mesmos aceitos na importação.
        foreach (estrutura::listar_ocupacoes() as $ocupacao) {
            $certificacoes = array_map(
                static fn(int $id): string => self::token_registro(especialidades::TABELA_CERTIFICACAO, $id),
                $ocupacao['certificacaoids']
            );
            $perfis = array_map(
                static fn(int $id): string => self::token_registro(competencias::TABELA_PERFIL, $id),
                $ocupacao['perfilids']
            );
            $linhas[] = [
                $entidade,
                $ocupacao['id'],
                $ocupacao['title'],
                (string) ($ocupacao['description'] ?? ''),
                implode('|', array_filter($certificacoes, 'strlen')),
                implode('|', array_filter($perfis, 'strlen')),
            ];
        }
        return $linhas;
    }

    /**
     * Linhas de exportação de acao e setor.
     *
     * @param string $entidade
     * @return array
     */
    private static function exportar_setor_acao(string $entidade): array {
        global $DB;
        $linhas = [];
        // Ação é identificada por código e sigla; o setor leva também a descrição.
        foreach (estrutura::listar($entidade === 'acao' ? estrutura::TABELA_ACAO : estrutura::TABELA_SETOR) as $item) {
            $linha = [$entidade, $item->id, $item->title];
            if ($entidade === 'setor') {
                $linha[] = (string) ($item->description ?? '');
            }
            $linha[] = (string) ($item->sigla ?? '');
            $linhas[] = $linha;
        }
        return $linhas;
    }
}
