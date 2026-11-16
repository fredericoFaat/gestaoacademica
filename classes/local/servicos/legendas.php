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
 * Porta de escrita da modalidade de legenda e da legenda (AGENTS.md §11).
 *
 * Cada legenda pertence a **uma categoria** (Modalidade_de_legenda_). As duas
 * categorias de sistema — **Motivos de ausência** e **Fatos observados** —
 * definem onde a legenda aparece: a lista de presença usa as legendas da
 * categoria de motivos de ausência e o diário de instrução as de fatos
 * observados. As demais categorias não alimentam esses dois fluxos; a legenda
 * delas é usada pelo informe. As colunas dos acompanhamentos continuam no
 * schema e no CSV por compatibilidade, mas não são mais escolhidas na tela.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class legendas {
    /** Tabela da legenda. */
    public const TABELA_LEGENDA = 'local_gestaoacademica_legenda';

    /** Tabela da modalidade de legenda. */
    public const TABELA_CATEGORIA = 'local_gestaoacademica_legenda_categoria';

    /** Prefixo do código da legenda. */
    public const PREFIXO_LEGENDA = 'Legenda_';

    /** Prefixo do código da modalidade de legenda. */
    public const PREFIXO_CATEGORIA = 'Modalidade_de_legenda_';

    /** Categoria de sistema: motivos de ausência da lista de presença. */
    public const TIPO_MOTIVO_AUSENCIA = 'motivoausencia';

    /** Categoria de sistema: fatos observados do diário de instrução. */
    public const TIPO_FATO_OBSERVADO = 'fatoobservado';

    /**
     * Categorias de sistema e o título com que nascem.
     *
     * O `tipo` é a chave fixa da categoria: renomear o título não muda o fluxo
     * que a usa. Categoria criada pela gestão nasce sem tipo.
     */
    public const TIPOS_CATEGORIA = [
        self::TIPO_MOTIVO_AUSENCIA => 'Motivos de ausência',
        self::TIPO_FATO_OBSERVADO => 'Fatos observados',
        self::TIPO_ACONTECIMENTOS_PESSOAIS => 'Acontecimentos pessoais',
        self::TIPO_ACONTECIMENTOS_PROFISSIONAIS => 'Acontecimentos profissionais',
    ];

    /** Categoria fixa e restrita: acontecimentos pessoais (formulário). */
    public const TIPO_ACONTECIMENTOS_PESSOAIS = 'acpessoais';

    /** Categoria fixa e restrita: acontecimentos profissionais (formulário). */
    public const TIPO_ACONTECIMENTOS_PROFISSIONAIS = 'acprofissionais';

    /**
     * Categorias **restritas**: fixas no código (não são excluídas e o tipo não
     * muda), usadas pelo formulário, mas só num campo de legenda que as escolha
     * explicitamente (o "todas as categorias" não as inclui) e numa modalidade de
     * formulário cujos **perfis** e cuja **modalidade de fluxo** (todos os
     * responsáveis das tarefas) são só de `PERFIS_RESTRITOS` — são dados
     * sensíveis da vida do discente.
     */
    public const TIPOS_RESTRITOS = [self::TIPO_ACONTECIMENTOS_PESSOAIS, self::TIPO_ACONTECIMENTOS_PROFISSIONAIS];

    /** Perfis que podem ver e tratar as categorias restritas. */
    public const PERFIS_RESTRITOS = [
        autorizacoes::PERFIL_PEDAGOGO,
        autorizacoes::PERFIL_PSICOPEDAGOGO,
        autorizacoes::PERFIL_GESTOR_ACADEMICO,
    ];

    /**
     * A categoria é restrita?
     *
     * @param int $categoriaid
     * @return bool
     */
    public static function categoria_restrita(int $categoriaid): bool {
        $categoria = self::categoria_por_id($categoriaid);
        return $categoria !== null && in_array((string) $categoria['tipo'], self::TIPOS_RESTRITOS, true);
    }

    /**
     * Confere a regra das categorias restritas numa modalidade de formulário.
     *
     * Perfis vazios (= todos) ou com perfil fora de `PERFIS_RESTRITOS` são
     * recusados, e cada responsável das tarefas da modalidade de fluxo precisa ter
     * ao menos um desses perfis.
     *
     * @param string[] $perfis perfis gravados na modalidade de formulário
     * @param int $tipoid modalidade de fluxo
     */
    public static function validar_uso_restrito(array $perfis, int $tipoid): void {
        if (!$perfis || array_diff($perfis, self::PERFIS_RESTRITOS)) {
            throw new \moodle_exception('erro_legenda_restrita_perfis', 'local_gestaoacademica');
        }
        foreach (tarefas::listar_tarefas($tipoid) as $tarefa) {
            $perfisdele = autorizacoes::perfis_do_usuario((int) $tarefa['userid']);
            if (!array_intersect($perfisdele, self::PERFIS_RESTRITOS)) {
                throw new \moodle_exception('erro_legenda_restrita_fluxo', 'local_gestaoacademica', '',
                    (string) ($tarefa['usuario'] ?: '#' . $tarefa['userid']));
            }
        }
    }

    /** Serviço que usa a legenda: lista de presença (motivo da ausência). */
    public const SERVICO_LISTA_PRESENCA = 'lista_presenca';

    /** Serviço que usa a legenda: diário de instrução (fato observado). */
    public const SERVICO_DIARIO = 'diario';

    /** Serviço que usa a legenda: campo de legenda da modalidade de informe. */
    public const SERVICO_INFORME = 'informe';

    /** Serviço que usa a legenda: acompanhamento discente. */
    public const SERVICO_ACOMPANHAMENTO_DISCENTE = 'acompanhamento_discente';

    /** Serviço que usa a legenda: acompanhamento docente. */
    public const SERVICO_ACOMPANHAMENTO_DOCENTE = 'acompanhamento_docente';

    /**
     * Serviços da legenda e a coluna que guarda cada marcação.
     *
     * A chave é o serviço (a mesma que a API e o CSV usam) e o valor é a coluna
     * `int(1)` da tabela. `motivoausencia` e `fatoobservado` são derivados da
     * categoria no salvamento; `informe` também é derivado (categoria não
     * sistêmica) e os acompanhamentos ficam zerados. As colunas permanecem no
     * schema e no CSV por compatibilidade.
     */
    public const SERVICOS = [
        self::SERVICO_LISTA_PRESENCA => 'motivoausencia',
        self::SERVICO_DIARIO => 'fatoobservado',
        self::SERVICO_INFORME => 'informe',
        self::SERVICO_ACOMPANHAMENTO_DISCENTE => 'acompanhamentodiscente',
        self::SERVICO_ACOMPANHAMENTO_DOCENTE => 'acompanhamentodocente',
    ];

    /**
     * Próximo código automático: Legenda_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA_LEGENDA, self::PREFIXO_LEGENDA);
    }

    /**
     * Próximo código automático: Modalidade_de_legenda_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo_categoria(): string {
        return comum::proximo_codigo(self::TABELA_CATEGORIA, self::PREFIXO_CATEGORIA);
    }

    /**
     * Legendas cadastradas, na ordem do título.
     *
     * A lista de presença e o diário de instrução filtram pela **categoria**
     * (motivos de ausência e fatos observados); os demais serviços seguem a
     * marcação própria da legenda.
     *
     * @param string|null $servico quando informado, devolve só as legendas do serviço
     * @return array
     */
    public static function listar(?string $servico = null): array {
        global $DB;
        if ($servico !== null) {
            self::coluna($servico);
        }
        $categorias = self::mapa_categorias();
        $saida = [];
        foreach ($DB->get_records(self::TABELA_LEGENDA, null, 'title ASC, id ASC') as $registro) {
            $item = self::formatar($registro, $categorias);
            if ($servico !== null) {
                // Lista de presença e diário leem a **categoria** (a chave do
                // serviço não é o tipo da categoria).
                $portipo = [
                    self::SERVICO_LISTA_PRESENCA => self::TIPO_MOTIVO_AUSENCIA,
                    self::SERVICO_DIARIO => self::TIPO_FATO_OBSERVADO,
                ];
                if (isset($portipo[$servico])) {
                    if ((string) $item['categoriatipo'] !== $portipo[$servico]) {
                        continue;
                    }
                } else if (!in_array($servico, $item['servicos'], true)) {
                    continue;
                }
            }
            $saida[] = $item;
        }
        return $saida;
    }

    /**
     * Modalidades de legenda cadastradas, na ordem do título.
     *
     * @return array
     */
    public static function categorias(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_CATEGORIA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar_categoria($registro);
        }
        return $saida;
    }

    /**
     * Categoria pelo id, no formato público; `null` quando não existe.
     *
     * @param int $id
     * @return array|null
     */
    public static function categoria_por_id(int $id): ?array {
        global $DB;
        if ($id <= 0) {
            return null;
        }
        $registro = $DB->get_record(self::TABELA_CATEGORIA, ['id' => $id], '*', IGNORE_MISSING);
        return $registro ? self::formatar_categoria($registro) : null;
    }

    /**
     * Categoria de sistema pelo tipo (`motivoausencia`/`fatoobservado`).
     *
     * @param string $tipo
     * @return array|null
     */
    public static function categoria_por_tipo(string $tipo): ?array {
        global $DB;
        if (!isset(self::TIPOS_CATEGORIA[$tipo])) {
            return null;
        }
        $registros = $DB->get_records(self::TABELA_CATEGORIA, ['tipo' => $tipo], 'id ASC', '*', 0, 1);
        $registro = $registros ? reset($registros) : false;
        return $registro ? self::formatar_categoria($registro) : null;
    }

    /**
     * Garante as duas categorias de sistema (instalação e upgrade).
     *
     * O título é o nome amigável; se já existir um cadastro com o mesmo título,
     * a categoria nasce com o próximo código para não colidir com o índice
     * único de `title`.
     */
    public static function garantir_categorias_padrao(): void {
        global $DB;
        foreach (self::TIPOS_CATEGORIA as $tipo => $titulo) {
            if ($DB->record_exists(self::TABELA_CATEGORIA, ['tipo' => $tipo])) {
                continue;
            }
            $agora = time();
            // Categoria restrita já cadastrada à mão com o mesmo título (sem tipo):
            // ela é adotada — recebe o tipo e mantém as legendas.
            if (in_array($tipo, self::TIPOS_RESTRITOS, true)) {
                $alvo = self::normalizar_titulo($titulo);
                foreach ($DB->get_records(self::TABELA_CATEGORIA, ['tipo' => ''], 'id ASC', 'id, title') as $existente) {
                    if (self::normalizar_titulo((string) $existente->title) === $alvo) {
                        $DB->update_record(self::TABELA_CATEGORIA, (object) [
                            'id' => $existente->id, 'tipo' => $tipo, 'timemodified' => $agora,
                        ]);
                        continue 2;
                    }
                }
            }
            $DB->insert_record(self::TABELA_CATEGORIA, (object) [
                'title' => self::titulo_livre($titulo),
                'sigla' => '',
                'description' => '',
                'tipo' => $tipo,
                'arquivado' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => 0,
            ]);
        }
    }

    /**
     * Grava a legenda (cadastro novo ou edição).
     *
     * A categoria é obrigatória. As marcações de lista de presença, diário de
     * instrução e informe são derivadas dela; os acompanhamentos ficam zerados.
     * A legenda sempre aparece em um destino.
     *
     * @param array $dados id, title, sigla, description, categoriaid
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        $categoriaid = (int) ($dados['categoriaid'] ?? 0);
        if ($categoriaid <= 0) {
            throw new \moodle_exception('erro_legenda_categoria_obrigatoria', 'local_gestaoacademica');
        }
        $categoria = self::categoria_por_id($categoriaid);
        if (!$categoria) {
            throw new \moodle_exception('erro_legenda_categoria_invalida', 'local_gestaoacademica');
        }

        $tipocategoria = (string) ($categoria['tipo'] ?? '');
        $sistema = in_array($tipocategoria, [self::TIPO_MOTIVO_AUSENCIA, self::TIPO_FATO_OBSERVADO], true);
        // O serviço é derivado da categoria, não escolhido na legenda: as duas
        // categorias de sistema alimentam a lista de presença e o diário, e as
        // demais (inclusive as antigas sem categoria) são usadas pelo informe.
        $extras = [
            'categoriaid' => $categoriaid,
            'motivoausencia' => $tipocategoria === self::TIPO_MOTIVO_AUSENCIA ? 1 : 0,
            'fatoobservado' => $tipocategoria === self::TIPO_FATO_OBSERVADO ? 1 : 0,
            'informe' => $sistema ? 0 : 1,
            'acompanhamentodiscente' => 0,
            'acompanhamentodocente' => 0,
        ];
        // A legenda não pede Nome na tela: o código Legenda_ é o rótulo e o nome já
        // gravado é preservado na edição (§6).
        return comum::salvar_cadastro(self::TABELA_LEGENDA, $dados, $userid, self::PREFIXO_LEGENDA, [
            'sigla' => true,
            'nome_do_codigo' => true,
            'extras' => $extras,
        ]);
    }

    /**
     * Grava a modalidade de legenda (cadastro novo ou edição).
     *
     * O `tipo` das categorias de sistema não é editável pela tela: a edição
     * preserva o gravado.
     *
     * @param array $dados id, title, sigla, description, arquivado
     * @param int $userid
     * @return int
     */
    public static function salvar_categoria(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $existente = null;
        if ($id > 0) {
            $existente = $DB->get_record(self::TABELA_CATEGORIA, ['id' => $id], '*', MUST_EXIST);
        }
        $titulo = trim((string) ($dados['title'] ?? ''));
        if ($titulo === '') {
            $titulo = $existente ? (string) $existente->title : self::proximo_codigo_categoria();
        }
        comum::garantir_codigo_unico(self::TABELA_CATEGORIA, $titulo, $id);

        $registro = (object) [
            'title' => $titulo,
            'sigla' => comum::sigla($dados['sigla'] ?? ''),
            'description' => trim((string) ($dados['description'] ?? '')),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        comum::aplicar_arquivado($registro, $dados);
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record(self::TABELA_CATEGORIA, $registro);
            return $id;
        }
        $registro->tipo = '';
        $registro->timecreated = time();
        return (int) $DB->insert_record(self::TABELA_CATEGORIA, $registro);
    }

    /**
     * Exclui a legenda.
     *
     * A legenda não é citada por outro cadastro: os fatos do diário e os motivos
     * de ausência guardam cópia do nome, da sigla e do código, então excluir não
     * deixa referência órfã.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA_LEGENDA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_LEGENDA, ['id' => $id]);
    }

    /**
     * Exclui a modalidade de legenda.
     *
     * Categoria em uso por alguma legenda é recusada: a legenda precisa ser
     * movida para outra categoria antes.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir_categoria(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA_CATEGORIA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // As categorias de sistema alimentam a lista de presença e o diário:
        // excluí-las deixaria o serviço sem a categoria, sem como recriá-la pela
        // tela (a categoria criada à mão nasce sem tipo).
        $categoria = $DB->get_record(self::TABELA_CATEGORIA, ['id' => $id], 'tipo', MUST_EXIST);
        if ((string) $categoria->tipo !== '') {
            throw new \moodle_exception('erro_categoria_legenda_sistema', 'local_gestaoacademica');
        }
        if ($DB->record_exists(self::TABELA_LEGENDA, ['categoriaid' => $id])) {
            throw new \moodle_exception('erro_categoria_legenda_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_CATEGORIA, ['id' => $id]);
    }

    /**
     * Coluna que guarda a marcação de um serviço.
     *
     * @param string $servico
     * @return string
     */
    public static function coluna(string $servico): string {
        if (!isset(self::SERVICOS[$servico])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return self::SERVICOS[$servico];
    }

    /**
     * O título (código Legenda_) é de uma legenda marcada para o serviço?
     *
     * O campo de legenda da modalidade de informe guarda o **título** da legenda
     * escolhida: a gravação confere se ela é de uma categoria que não é de
     * sistema (as dessas categorias são usadas pelo informe) e recusa um texto
     * que não seja de legenda.
     *
     * @param string $titulo código Legenda_ escolhido
     * @param string $servico
     * @return bool
     */
    public static function titulo_marcado(string $titulo, string $servico): bool {
        global $DB;
        $titulo = trim($titulo);
        if ($titulo === '') {
            return false;
        }
        $registro = $DB->get_record(self::TABELA_LEGENDA, ['title' => $titulo], '*', IGNORE_MISSING);
        if (!$registro) {
            return false;
        }
        // O campo de legenda do informe usa as legendas cuja categoria não é de
        // sistema (inclusive as antigas sem categoria).
        if ($servico === self::SERVICO_INFORME) {
            $categoria = self::categoria_por_id((int) ($registro->categoriaid ?? 0));
            $tipo = (string) ($categoria['tipo'] ?? '');
            return $tipo !== self::TIPO_MOTIVO_AUSENCIA && $tipo !== self::TIPO_FATO_OBSERVADO;
        }
        $coluna = self::coluna($servico);
        return !empty($registro->{$coluna});
    }

    /**
     * O título é de uma legenda da categoria escolhida (campo de legenda do informe)?
     *
     * `categoriaid` 0 aceita qualquer legenda de informe (categoria que não é de
     * sistema). A categoria escolhida precisa existir e não ser de sistema; o
     * registro da legenda precisa apontar para ela.
     *
     * @param string $titulo código Legenda_
     * @param int $categoriaid categoria herdada pelo campo (0 = todas)
     * @return bool
     */
    public static function titulo_na_categoria(string $titulo, int $categoriaid): bool {
        global $DB;
        $titulo = trim($titulo);
        if ($titulo === '') {
            return false;
        }
        if ($categoriaid <= 0) {
            // "Todas as categorias" não inclui as restritas: só o campo que as escolhe.
            if (!self::titulo_marcado($titulo, self::SERVICO_INFORME)) {
                return false;
            }
            $categoriadela = (int) $DB->get_field(self::TABELA_LEGENDA, 'categoriaid', ['title' => $titulo]);
            return !self::categoria_restrita($categoriadela);
        }
        $categoria = self::categoria_por_id($categoriaid);
        if (!$categoria || in_array((string) ($categoria['tipo'] ?? ''), [
            self::TIPO_MOTIVO_AUSENCIA,
            self::TIPO_FATO_OBSERVADO,
        ], true)) {
            return false;
        }
        $registro = $DB->get_record(self::TABELA_LEGENDA, ['title' => $titulo], 'id, categoriaid', IGNORE_MISSING);
        return $registro && (int) $registro->categoriaid === $categoriaid;
    }

    /**
     * Sigla gravada de uma legenda, pelo título (código Legenda_).
     *
     * O campo de legenda da modalidade de informe grava o título **e** a sigla no
     * snapshot; a leitura resolve a sigla por aqui quando o registro é anterior a
     * esse snapshot (ou quando a sigla não foi gravada). Título inexistente
     * devolve vazio.
     *
     * @param string $titulo
     * @return string
     */
    public static function sigla_do_titulo(string $titulo): string {
        global $DB;
        $titulo = trim($titulo);
        if ($titulo === '') {
            return '';
        }
        return (string) $DB->get_field(self::TABELA_LEGENDA, 'sigla', ['title' => $titulo], IGNORE_MISSING);
    }

    /**
     * Normaliza a lista de serviços marcados: só as chaves conhecidas, sem
     * repetição e na ordem do catálogo. Chave desconhecida é recusada.
     *
     * @param mixed $valor lista de serviços (ou texto separado por , ou |)
     * @return string[]
     */
    public static function normalizar_servicos($valor): array {
        if (is_string($valor)) {
            $valor = preg_split('/[,|;]+/', $valor) ?: [];
        }
        if (!is_array($valor)) {
            return [];
        }
        $escolhidos = [];
        foreach ($valor as $servico) {
            $chave = trim((string) $servico);
            if ($chave === '') {
                continue;
            }
            if (!isset(self::SERVICOS[$chave])) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
            $escolhidos[$chave] = true;
        }
        return array_values(array_filter(
            array_keys(self::SERVICOS),
            static fn(string $servico): bool => isset($escolhidos[$servico])
        ));
    }

    /**
     * Serviços marcados no registro, na ordem do catálogo.
     *
     * @param \stdClass $registro
     * @return string[]
     */
    private static function servicos_do_registro(\stdClass $registro): array {
        $servicos = [];
        foreach (self::SERVICOS as $servico => $coluna) {
            if (!empty($registro->{$coluna})) {
                $servicos[] = $servico;
            }
        }
        return $servicos;
    }

    /**
     * Categorias indexadas pelo id, para formatar a lista sem uma consulta por linha.
     *
     * @return array<int, array>
     */
    private static function mapa_categorias(): array {
        $mapa = [];
        foreach (self::categorias() as $categoria) {
            $mapa[(int) $categoria['id']] = $categoria;
        }
        return $mapa;
    }

    /**
     * Formato público da legenda.
     *
     * @param \stdClass $registro
     * @param array<int, array> $categorias
     * @return array
     */
    private static function formatar(\stdClass $registro, array $categorias): array {
        $categoriaid = (int) ($registro->categoriaid ?? 0);
        $categoria = $categorias[$categoriaid] ?? null;
        $tipocategoria = (string) ($categoria['tipo'] ?? '');
        // Um serviço só por legenda, derivado da categoria: lista de presença e
        // diário nas categorias de sistema, informe nas demais.
        if ($tipocategoria === self::TIPO_MOTIVO_AUSENCIA) {
            $servicos = [self::SERVICO_LISTA_PRESENCA];
        } else if ($tipocategoria === self::TIPO_FATO_OBSERVADO) {
            $servicos = [self::SERVICO_DIARIO];
        } else {
            $servicos = [self::SERVICO_INFORME];
        }
        return [
            'id' => (int) $registro->id,
            'entidade' => 'legenda',
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'categoriaid' => $categoriaid,
            'categoria' => (string) ($categoria['title'] ?? ''),
            'categoriatipo' => $tipocategoria,
            // Legenda de categoria restrita: fora do "todas as categorias" do formulário.
            'categoriarestrita' => in_array($tipocategoria, self::TIPOS_RESTRITOS, true),
            'servicos' => $servicos,
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

    /**
     * Formato público da modalidade de legenda.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar_categoria(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'entidade' => 'legenda_categoria',
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'codigo' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'tipo' => (string) ($registro->tipo ?? ''),
            'restrita' => in_array((string) ($registro->tipo ?? ''), self::TIPOS_RESTRITOS, true),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

    /**
     * Título em caixa baixa, sem acento, sem `_` e com espaços simples (para
     * adotar a categoria restrita cadastrada à mão).
     *
     * @param string $texto
     * @return string
     */
    private static function normalizar_titulo(string $texto): string {
        $texto = \core_text::strtolower(str_replace('_', ' ', trim($texto)));
        return preg_replace('/\s+/', ' ', \core_text::specialtoascii($texto));
    }

    /**
     * Título livre para a categoria de sistema: sem colisão com o índice único.
     *
     * @param string $titulo
     * @return string
     */
    private static function titulo_livre(string $titulo): string {
        global $DB;
        if (!$DB->record_exists(self::TABELA_CATEGORIA, ['title' => $titulo])) {
            return $titulo;
        }
        do {
            $titulo = self::proximo_codigo_categoria();
        } while ($DB->record_exists(self::TABELA_CATEGORIA, ['title' => $titulo]));
        return $titulo;
    }
}
