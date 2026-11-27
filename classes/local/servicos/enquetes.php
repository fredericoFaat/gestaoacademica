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
 * Porta de escrita de tipos, modalidades e enquetes (AGENTS.md §16).
 *
 * Encaminhar uma enquete grava a entrega nas caixas (classes/local/servicos/caixas.php).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enquetes {
    /**
     * Destinatários acrescentados e retirados na última edição de uma enquete.
     *
     * `salvar_enquete()` devolve o id (contrato das duas telas de envio), então os
     * totais ficam aqui para a API registrar na trilha de auditoria (§10) sem
     * duplicar a regra de comparação das listas.
     *
     * @var array
     */
    private static array $ultimoajuste = ['adicionados' => 0, 'retirados' => 0];

    /**
     * Totais da última edição: quantos destinatários entraram e saíram.
     *
     * @return array{adicionados: int, retirados: int}
     */
    public static function ultimo_ajuste(): array {
        return self::$ultimoajuste;
    }

    /** Tabela de tipos. */
    public const TABELA_TIPO = 'local_gestaoacademica_fluxo_tipo';
    /** Tabela de modalidades. */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_enquete_modalidade';

    /**
     * Metadados curriculares da modalidade de enquete (opcionais): coluna JSON →
     * [tabela referenciada, erro de id inexistente]. Só descrevem a modalidade;
     * não mudam destinatários nem o fluxo da enquete.
     */
    public const METADADOS_MODALIDADE = [
        'cursoids' => ['local_gestaoacademica_curso', 'erro_modalidade_enquete_curso_invalido'],
        'unidadeids' => ['local_gestaoacademica_unidade_curricular', 'erro_modalidade_enquete_unidade_invalida'],
        'ementaids' => ['local_gestaoacademica_unidade_curricular_ementa', 'erro_modalidade_enquete_ementa_invalida'],
        'conteudoids' => ['local_gestaoacademica_unidade_curricular_elemento', 'erro_modalidade_enquete_conteudo_invalido'],
    ];

    /** Nome de cada lista de metadados no JSON da tela (ids → títulos). */
    public const NOMES_METADADOS = [
        'cursoids' => 'cursos',
        'unidadeids' => 'unidades',
        'ementaids' => 'ementas',
        'conteudoids' => 'conteudos',
    ];
    /** Tabela de enquetes. */
    public const TABELA_ENQUETE = 'local_gestaoacademica_enquete';
    /** Tabela de respostas (usada ao sincronizar as caixas de análise). */
    public const TABELA_RESPOSTA = 'local_gestaoacademica_resposta';

    /**
     * Modalidades que uma modalidade de fluxo pode atender, na ordem da tela.
     *
     * A modalidade de fluxo é cadastrada uma vez e marcado para os fluxos em que pode
     * ser escolhido; o dropdown de cada fluxo recebe só os tipos da sua modalidade.
     */
    public const MODALIDADES = ['enquete', 'informe', 'publicacao', 'lista_presenca', 'diario', 'rotina'];

    /** Prefixo do código automático da modalidade. */
    /**
     * A modalidade de enquete é identificado pelo próprio código (não há campo Nome),
     * então o prefixo é o rótulo legível que as listas e os seletores mostram.
     */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_enquete_';

    /**
     * Tipos de pergunta aceitos e o número de alternativas fixas de cada um.
     *
     * `rotulo` é o texto de apoio do questionário: aparece para o respondente e
     * não pede resposta (por isso não tem alternativas).
     */
    public const TIPOS_PERGUNTA = [
        'curta' => 0,
        'longa' => 0,
        'alternativas5' => 5,
        'numerica' => 0,
        'escala10' => 10,
        'likert5' => 5,
        'rotulo' => 0,
    ];

    /** Alternativas fixas da escala de 1 a 10 e do Likert, conforme o pedido. */
    public const ESCALA_10 = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10'];
    /**
     * Pesos do Likert de 5 pontos, na ordem da tela: concordo totalmente vale 5
     * e a escala desce até discordo totalmente, com 1 (§1). O discordo parcial
     * fica acima do discordo totalmente, como na escala de concordância.
     */
    public const PESOS_LIKERT = [
        'Concordo totalmente' => 5,
        'Concordo parcialmente' => 4,
        'Nem concordo nem discordo' => 3,
        'Discordo parcialmente' => 2,
        'Discordo totalmente' => 1,
    ];

    /** Alternativas fixas do Likert de 5 pontos, na ordem da escala (concordo → discordo). */
    public const LIKERT_5 = [
        'Concordo totalmente',
        'Concordo parcialmente',
        'Nem concordo nem discordo',
        'Discordo parcialmente',
        'Discordo totalmente',
    ];

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela
     * @param string $prefixo
     * @return string
     */
    public static function proximo_codigo(string $tabela, string $prefixo): string {
        return comum::proximo_codigo($tabela, $prefixo);
    }

    /**
     * Título automático da enquete nova (§6).
     *
     * Formato: `<data de abertura>_<título da subturma>_` + 4 números crescentes,
     * começando em 0000. A data sai em `dd/mm/aaaa`, como na lista de presença.
     * Com mais de uma subturma a base usa a primeira em ordem de Título: juntar
     * todas estouraria os 80 caracteres de `_enquete.title`, e o rótulo da enquete
     * é curto. Sem data ou sem subturma (tela recém-aberta, importação CSV), cai
     * no `Enquete_` + número de sempre.
     *
     * @param string $datainicio data de abertura (`aaaa-mm-dd` ou `dd/mm/aaaa`)
     * @param mixed $subturmaids subturmas escolhidas na tela
     * @return string
     */
    public static function proximo_titulo(string $datainicio = '', $subturmaids = []): string {
        $inicio = 0;
        if (trim($datainicio) !== '') {
            try {
                $inicio = self::data_timestamp($datainicio, false);
            } catch (\moodle_exception $e) {
                // Data inválida é recusada na gravação; aqui a sugestão cai no fallback.
                $inicio = 0;
            }
        }
        $base = self::base_titulo($inicio, $subturmaids);
        if ($base === '') {
            return self::proximo_codigo(self::TABELA_ENQUETE, 'Enquete_');
        }
        return $base . self::proximo_sufixo($base);
    }

    /**
     * Base do Título automático (sem o sufixo numérico).
     *
     * @param int $inicio timestamp da data de abertura
     * @param mixed $subturmaids
     * @return string base terminada em `_`, ou vazia quando falta contexto
     */
    private static function base_titulo(int $inicio, $subturmaids): string {
        global $DB;

        if ($inicio <= 0) {
            return '';
        }
        $subturmas = comum::ids_array($subturmaids);
        if (!$subturmas) {
            return '';
        }
        [$insql, $params] = $DB->get_in_or_equal($subturmas, SQL_PARAMS_NAMED, 'sub');
        $titulo = $DB->get_field_sql("SELECT title
                                         FROM {local_gestaoacademica_subturma}
                                        WHERE id $insql
                                     ORDER BY title ASC, id ASC", $params, IGNORE_MULTIPLE);
        if ($titulo === false || trim((string) $titulo) === '') {
            return '';
        }

        $partes = [
            comum::data_titulo($inicio),
            self::limpar_parte((string) $titulo),
        ];
        $base = implode('_', array_filter($partes, static fn(string $parte): bool => $parte !== '')) . '_';
        // `_enquete.title` é char(80): reserva os 4 dígitos do sufixo.
        return \core_text::substr($base, 0, 76);
    }

    /**
     * Próximo sufixo de 4 dígitos para a base do Título, começando em 0000.
     *
     * A contagem é feita em PHP sobre os Títulos das **enquetes**: o `_` da base é
     * curinga de LIKE no SQL e a tabela é compartilhada com informes, avisos,
     * listas e diários, que não entram na conta.
     *
     * @param string $base
     * @return string
     */
    private static function proximo_sufixo(string $base): string {
        global $DB;

        $titulos = $DB->get_fieldset_select(
            self::TABELA_ENQUETE,
            'title',
            'modalidade = :modalidade',
            ['modalidade' => 'enquete']
        );
        $maior = -1;
        foreach ($titulos as $titulo) {
            $titulo = (string) $titulo;
            if (!str_starts_with($titulo, $base)) {
                continue;
            }
            $sufixo = substr($titulo, strlen($base));
            if (preg_match('/^\d{4}$/', $sufixo)) {
                $maior = max($maior, (int) $sufixo);
            }
        }
        return str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Parte do Título automático sem quebras de linha e sem o separador `_`.
     *
     * @param string $texto
     * @return string
     */
    private static function limpar_parte(string $texto): string {
        $limpo = trim((string) preg_replace('/\s+/u', ' ', $texto));
        // O `_` é o separador do formato: dentro de um nome ele vira hífen.
        return str_replace('_', '-', $limpo);
    }

    /**
     * Tipos da modalidade, para a lista e o dropdown.
     *
     * @param string $modalidade enquete ou informe
     * @return array
     */
    public static function listar_tipos(string $modalidade = ''): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA_TIPO, null, 'title ASC, id ASC') as $tipo) {
            $tipo->modalidades = self::modalidades_do_tipo($tipo->modalidades ?? '');
            // Sem modalidade a lista é a de Cadastrados: todos os tipos.
            if ($modalidade !== '' && !in_array($modalidade, $tipo->modalidades, true)) {
                continue;
            }
            // O fluxo vai junto: a tela da nova enquete mostra a fila do tipo escolhido.
            $tipo->tarefas = tarefas::listar_tarefas((int) $tipo->id);
            // A coluna `name` saiu do cadastro de modalidade de fluxo: o rótulo é o
            // Título (§6) e as telas continuam lendo `name`.
            comum::com_nome($tipo);
            $saida[] = $tipo;
        }
        return $saida;
    }

    /**
     * Modalidades gravadas na modalidade de fluxo.
     *
     * Tipo anterior às caixas de seleção (sem `modalidades`) atende todos os
     * fluxos: era assim que os dropdowns o ofereciam.
     *
     * @param mixed $conteudo JSON gravado
     * @return string[]
     */
    public static function modalidades_do_tipo($conteudo): array {
        $lista = json_decode((string) $conteudo, true);
        if (!is_array($lista)) {
            return self::MODALIDADES;
        }
        $saida = [];
        foreach ($lista as $modalidade) {
            $valor = (string) $modalidade;
            if (in_array($valor, self::MODALIDADES, true) && !in_array($valor, $saida, true)) {
                $saida[] = $valor;
            }
        }
        return $saida;
    }

    /**
     * Normaliza a lista de modalidades recebida do cliente (lista ou JSON).
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizar_modalidades($valor): array {
        if (is_array($valor)) {
            $valor = json_encode(array_values($valor));
        }
        return self::modalidades_do_tipo($valor ?? '');
    }

    /**
     * A modalidade de fluxo atende a modalidade?
     *
     * @param int $tipoid
     * @param string $modalidade
     * @return bool
     */
    public static function tipo_atende(int $tipoid, string $modalidade): bool {
        global $DB;
        $gravadas = $DB->get_field(self::TABELA_TIPO, 'modalidades', ['id' => $tipoid]);
        if ($gravadas === false) {
            return false;
        }
        return in_array($modalidade, self::modalidades_do_tipo($gravadas), true);
    }

    /**
     * Modalidades de enquete, para a lista e o dropdown. As perguntas vêm decodificadas.
     *
     * A modalidade carrega a **modalidade de fluxo**: é ela que define a fila de tarefas da
     * enquete encaminhada, e o nome do tipo vem junto para a lista de Cadastrados.
     *
     * @return array
     */
    public static function listar_modalidades(bool $paraescolha = false, int $userid = 0): array {
        global $DB;
        $tipos = $DB->get_records_menu(self::TABELA_TIPO, null, '', 'id, title');
        $saida = [];
        $registros = $DB->get_records(self::TABELA_MODALIDADE, null, 'title', '*');
        // Itens das check-lists herdadas, numa consulta: a nova enquete os mostra.
        $idschecklist = array_values(array_unique(array_filter(array_map(
            static fn($m): int => (int) ($m->informemodalidadeid ?? 0),
            $registros
        ))));
        $itenschecklist = [];
        if ($idschecklist) {
            foreach ($DB->get_records_list(informes::TABELA_MODALIDADE, 'id', $idschecklist, '', 'id, itens') as $item) {
                $itenschecklist[(int) $item->id] = tarefas::normalizar_checklist(
                    json_decode((string) ($item->itens ?? ''), true) ?: []);
            }
        }
        $titulos = self::titulos_metadados($registros);
        foreach ($registros as $m) {
            $m->perguntas = json_decode((string) $m->perguntas, true) ?: [];
            $m->tipoid = (int) ($m->tipoid ?? 0);
            $m->tiponome = (string) ($tipos[$m->tipoid] ?? '');
            // Check-list herdada pela enquete (0 = sem), com o Título para a lista.
            $m->informemodalidadeid = (int) ($m->informemodalidadeid ?? 0);
            $m->checklistnome = informes::nome_modalidade($m->informemodalidadeid);
            $m->checklistitens = $itenschecklist[$m->informemodalidadeid] ?? [];
            // Perfis que veem a modalidade na escolha da enquete (vazio = todos).
            $m->perfis = comum::perfis_gravados($m->perfis ?? '');
            self::com_metadados($m, $titulos);
            $saida[] = comum::com_nome($m);
        }
        if (!$paraescolha) {
            return $saida;
        }
        return array_values(array_filter(
            $saida,
            static fn($m): bool => comum::perfil_alcanca((array) ($m->perfis ?? []), $userid)
        ));
    }

    /**
     * Registros encaminhados da modalidade, para a lista de Cadastrados.
     *
     * @param string $modalidade enquete ou informe
     * @return array
     */
    public static function listar_enquetes(string $modalidade = 'enquete'): array {
        global $DB;
        $registros = comum::com_nomes($DB->get_records(self::TABELA_ENQUETE, ['modalidade' => $modalidade], 'title', '*'));
        // A unidade didática é da enquete (opcional): o Título vai junto para a
        // lista, o detalhe e o CSV, sem uma consulta por linha.
        $unidades = $DB->get_records_menu(unidades::TABELA_UNIDADE, null, '', 'id, title');
        foreach ($registros as $registro) {
            $unidadeid = (int) ($registro->unidadeid ?? 0);
            $registro->unidadenome = (string) ($unidades[$unidadeid] ?? '');
        }
        return $registros;
    }

    /**
     * Projeção mínima da lista gerencial de enquetes encaminhadas.
     *
     * @return array
     */
    public static function listar_enquetes_gerenciais(): array {
        global $DB;
        $registros = $DB->get_records(
            self::TABELA_ENQUETE,
            ['modalidade' => 'enquete'],
            'title',
            'id, title, datainicio, datafim, anonima'
        );
        foreach ($registros as $registro) {
            $registro->name = (string) $registro->title;
        }
        return array_values($registros);
    }

    /**
     * Catálogo público da enquete, para os formulários de envio (§14, GA-08).
     *
     * Devolve só o que os seletores e a prévia do fluxo precisam: as modalidades
     * de fluxo de **Enquete** (com a fila de tarefas), as modalidades e o **tipo**
     * de cada pergunta — sem destinatários ou qualquer registro encaminhado. É a
     * leitura que o Acesso usa, sem `view`.
     *
     * Com `$paraescolha` (a nova enquete), cada modalidade que o perfil do usuário
     * alcança traz também a **página**, o **enunciado** e as **alternativas** de
     * cada pergunta: quem encaminha vê, somente leitura, o questionário que vai
     * enviar. Sem a escolha (contagem), segue só o tipo.
     *
     * @return array{tipos: array, modalidades: array}
     */
    public static function catalogo(bool $paraescolha = false, int $userid = 0): array {
        $tipos = [];
        foreach (self::listar_tipos('enquete') as $tipo) {
            $tipos[] = [
                'id' => (int) $tipo->id,
                'name' => (string) ($tipo->name ?? $tipo->title ?? ''),
                'title' => (string) ($tipo->title ?? ''),
                // "Fora do fluxo" (§11): o formulário pede o acompanhante.
                'forafluxo' => !empty($tipo->forafluxo),
                'tarefas' => array_map(static function ($tarefa): array {
                    // `listar_tarefas()` devolve arrays; o acesso por objeto
                    // deixava a prévia do Acesso com a fila vazia.
                    return [
                        'tipo' => (string) ($tarefa['tipo'] ?? ''),
                        // A tela pública informa que há um responsável designado, sem
                        // divulgar o identificador ou a identidade dessa pessoa.
                        'userid' => 0,
                        'usuario' => 'Responsável designado',
                    ];
                }, array_values((array) ($tipo->tarefas ?? []))),
            ];
        }

        $modalidades = [];
        foreach (self::listar_modalidades($paraescolha, $userid) as $modalidade) {
            $perguntas = array_values(array_filter((array) ($modalidade->perguntas ?? []), 'is_array'));
            $modalidades[] = [
                'id' => (int) $modalidade->id,
                'name' => (string) ($modalidade->name ?? $modalidade->title ?? ''),
                'title' => (string) ($modalidade->title ?? ''),
                'tipoid' => (int) ($modalidade->tipoid ?? 0),
                // Na escolha vão as páginas e os textos do questionário (a lista já
                // está recortada pelos perfis da modalidade); fora dela, só o tipo.
                'perguntas' => array_map(static function (array $pergunta) use ($paraescolha): array {
                    $item = ['tipo' => (string) ($pergunta['tipo'] ?? '')];
                    if ($paraescolha) {
                        $item['pagina'] = max(1, (int) ($pergunta['pagina'] ?? 1));
                        $item['enunciado'] = (string) ($pergunta['enunciado'] ?? '');
                        $item['alternativas'] = array_values(array_map('strval',
                            array_filter((array) ($pergunta['alternativas'] ?? []), 'is_scalar')));
                    }
                    return $item;
                }, $perguntas),
                // Na escolha, a check-list herdada pela enquete (nome e itens): o modal
                // da nova enquete a mostra como o Novo formulário.
                'checklistnome' => $paraescolha ? (string) ($modalidade->checklistnome ?? '') : '',
                'checklistitens' => $paraescolha ? ($modalidade->checklistitens ?? []) : [],
                // Metadados curriculares herdados (títulos), mostrados somente leitura
                // no modal da nova enquete.
                'cursos' => $paraescolha ? array_values((array) ($modalidade->cursos ?? [])) : [],
                'unidades' => $paraescolha ? array_values((array) ($modalidade->unidades ?? [])) : [],
                'ementas' => $paraescolha ? array_values((array) ($modalidade->ementas ?? [])) : [],
                'conteudos' => $paraescolha ? array_values((array) ($modalidade->conteudos ?? [])) : [],
            ];
        }

        return ['tipos' => $tipos, 'modalidades' => $modalidades];
    }

    /**
     * Enquetes encaminhadas que o usuário vê na lista de Cadastrados (§14, GA-08).
     *
     * Devolve só as enquetes em que a pessoa toma parte — destinatário do snapshot,
     * respondente, responsável por alguma etapa do fluxo ou quem encaminhou. O
     * retorno é a projeção da lista: identificação e janela, sem destinatários,
     * modalidade ou etapa. A listagem gerencial usa uma operação separada.
     *
     * @param int $userid usuário da sessão
     * @return array
     */
    public static function listar_enquetes_visiveis(int $userid): array {
        global $DB;

        $registros = $DB->get_records(
            self::TABELA_ENQUETE,
            ['modalidade' => 'enquete'],
            'title',
            'id, title, datainicio, datafim, anonima, userids, usermodified'
        );
        if (!$registros) {
            return [];
        }

        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            if (!self::usuario_participa_registro($registro, $userid)) {
                continue;
            }
            $saida[] = [
                'id' => $id,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'datainicio' => (int) $registro->datainicio,
                'datafim' => (int) $registro->datafim,
                'anonima' => (int) $registro->anonima,
            ];
        }
        return $saida;
    }

    /**
     * Confirma participação do usuário em uma enquete antes de expor detalhe por ID.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return bool
     */
    public static function usuario_participa_enquete(int $enqueteid, int $userid): bool {
        global $DB;
        if ($enqueteid <= 0 || $userid <= 0) {
            return false;
        }
        $registro = $DB->get_record(
            self::TABELA_ENQUETE,
            ['id' => $enqueteid, 'modalidade' => 'enquete'],
            'id, userids, usermodified'
        );
        return $registro && self::usuario_participa_registro($registro, $userid);
    }

    /**
     * Regra comum de vínculo: destinatário, criador, respondente ou responsável por etapa.
     *
     * @param object $registro
     * @param int $userid
     * @return bool
     */
    private static function usuario_participa_registro(object $registro, int $userid): bool {
        global $DB;
        if ($userid <= 0) {
            return false;
        }
        if (
            (int) ($registro->usermodified ?? 0) === $userid
                || in_array($userid, comum::ids_array($registro->userids ?? ''), true)
        ) {
            return true;
        }
        $enqueteid = (int) ($registro->id ?? 0);
        if ($enqueteid <= 0) {
            return false;
        }
        return $DB->record_exists(self::TABELA_RESPOSTA, ['enqueteid' => $enqueteid, 'userid' => $userid])
            || $DB->record_exists(tarefas::TABELA_ETAPA, [
                'enqueteid' => $enqueteid,
                'userid' => $userid,
            ]);
    }

    /**
     * Detalhe de tipo, modalidade ou enquete para o drawer somente leitura (§12).
     *
     * @param string $entidade tipo, modalidade ou enquete
     * @param int $id
     * @return array
     */
    public static function detalhar(string $entidade, int $id): array {
        global $DB;
        $tabela = self::tabela_da_entidade($entidade);
        $registro = $DB->get_record($tabela, ['id' => $id]);
        if (!$registro) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        // O rótulo do registro é o Título; `name` continua no JSON da tela (§6).
        $saida = (array) $registro;
        $saida['name'] = (string) ($saida['title'] ?? '');
        $saida['entidade'] = $entidade;
        if ($entidade === 'tipo') {
            // A fila do tipo, na ordem em que as enquetes vão percorrê-la.
            $saida['tarefas'] = tarefas::listar_tarefas((int) $registro->id);
            // As modalidades do tipo, para o detalhe somente leitura.
            $saida['modalidades'] = self::modalidades_do_tipo($registro->modalidades ?? '');
            // A tela avisa que mudar a fila não altera as enquetes já encaminhadas.
            $saida['enquetes'] = $DB->count_records(self::TABELA_ENQUETE, ['tipoid' => (int) $registro->id]);
        } else if ($entidade === 'modalidade') {
            $saida['perguntas'] = json_decode((string) $registro->perguntas, true) ?: [];
            // Perfis que veem a modalidade na escolha do envio (vazio = todos), no
            // detalhe somente leitura: a coluna guarda JSON, a tela espera a lista.
            $saida['perfis'] = comum::perfis_gravados($registro->perfis ?? '');
            // Modalidade de fluxo da modalidade: a fila que a enquete encaminhada vai percorrer.
            $saida['tipoid'] = (int) ($registro->tipoid ?? 0);
            // Check-list herdada pela enquete (0 = sem), com o Título.
            $saida['informemodalidadeid'] = (int) ($registro->informemodalidadeid ?? 0);
            $saida['checklistnome'] = informes::nome_modalidade($saida['informemodalidadeid']);
            // Metadados curriculares (ids + títulos), no detalhe somente leitura.
            $metadados = (object) array_intersect_key((array) $registro, self::METADADOS_MODALIDADE);
            self::com_metadados($metadados, self::titulos_metadados([$registro]));
            $saida = array_merge($saida, (array) $metadados);
            $saida['tiponome'] = (string) ($DB->get_field(
                self::TABELA_TIPO,
                'title',
                ['id' => (int) ($registro->tipoid ?? 0)]
            ) ?: '');
        } else {
            $saida['subturmaids'] = json_decode((string) $registro->subturmaids, true) ?: [];
            $saida['subturmas'] = self::nomes_subturmas($saida['subturmaids']);
            // Destinatários: a lista final gravada no encaminhamento, já com as
            // remoções e adições feitas na tela.
            $saida['userids'] = json_decode((string) ($registro->userids ?? ''), true) ?: [];
            $saida['usuarios'] = usuarios::por_ids($saida['userids']);
            $saida['anonima'] = (int) $registro->anonima;
            // Unidade didática da enquete (opcional), no detalhe somente leitura.
            $saida['unidadeid'] = (int) ($registro->unidadeid ?? 0);
            $saida['unidadenome'] = $saida['unidadeid'] > 0
                ? (string) ($DB->get_field(unidades::TABELA_UNIDADE, 'title', ['id' => $saida['unidadeid']]) ?: '')
                : '';
            // Mapa do fluxo do detalhe: o snapshot das etapas, a etapa atual e quem criou
            // a enquete. Só a enquete tem fluxo; tipo e modalidade mostram a fila de tarefas.
            $saida['etapas'] = tarefas::listar_etapas((int) $registro->id);
            $saida['etapaatual'] = tarefas::etapa_atual_detalhada((int) $registro->id);
            $criador = usuarios::por_ids([(int) $registro->usermodified]);
            $saida['criadopor'] = $criador[0]['nome'] ?? '';
            // Informe: quantas informações foram acrescentadas durante a análise (§11).
            if ((string) ($registro->modalidade ?? '') === informes::MODALIDADE) {
                $saida['informacoes'] = count(informes::reenvios((int) $registro->id));
            }
        }
        return $saida;
    }

    /**
     * Exclui tipo, modalidade ou enquete. Enquete leva junto caixas, movimentos e respostas.
     *
     * Tipo e modalidade em uso não são excluídos: a enquete encaminhada ficaria órfã.
     *
     * @param string $entidade tipo, modalidade ou enquete
     * @param int $id
     */
    public static function excluir(string $entidade, int $id): void {
        global $DB;
        $tabela = self::tabela_da_entidade($entidade);
        if (!$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ($entidade === 'tipo' && $DB->record_exists(self::TABELA_ENQUETE, ['tipoid' => $id])) {
            throw new \moodle_exception('erro_tipo_em_uso', 'local_gestaoacademica');
        }
        // `modalidadeid` é compartilhada por registros de modalidades diferentes
        // (o aviso guarda ali o id da modalidade de aviso). Só a enquete cita a
        // modalidade de enquete; sem o filtro, um aviso com o mesmo id numérico
        // bloqueava a exclusão da modalidade.
        if (
            $entidade === 'modalidade' && $DB->record_exists_select(
                self::TABELA_ENQUETE,
                'modalidadeid = ? AND modalidade = ?',
                [$id, 'enquete']
            )
        ) {
            throw new \moodle_exception('erro_modalidade_em_uso', 'local_gestaoacademica');
        }

        $transacao = $DB->start_delegated_transaction();
        if ($entidade === 'enquete') {
            // Sem isto restariam caixas, etapas e respostas apontando para uma enquete inexistente.
            $DB->delete_records('local_gestaoacademica_caixa', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_movimento', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_resposta', ['enqueteid' => $id]);
            $DB->delete_records('local_gestaoacademica_parecer', ['enqueteid' => $id]);
            $DB->delete_records(tarefas::TABELA_ETAPA, ['enqueteid' => $id]);
            // Aviso e lista de presença guardam o conteúdo em tabela própria, além
            // do fluxo: a exclusão genérica precisa limpar a satélite da modalidade,
            // senão o post/lista fica órfão (§16).
            self::excluir_satelite(
                (string) $DB->get_field(self::TABELA_ENQUETE, 'modalidade', ['id' => $id]),
                $id
            );
        }
        if ($entidade === 'tipo') {
            $DB->delete_records(tarefas::TABELA_TAREFA, ['tipoid' => $id]);
        }
        $DB->delete_records($tabela, ['id' => $id]);
        $transacao->allow_commit();
    }

    /**
     * Exclui a tabela satélite da modalidade do registro.
     *
     * Cada modalidade guarda o conteúdo em tabela própria: o aviso no post
     * (`_publicacao_post`), a lista de presença na lista, nos eventos e nos alunos
     * e o diário nas tabelas dele (`_diario`, `_diario_evento`, `_diario_aluno`);
     * o informe guarda reenvios e arquivos (`informes::remover_conteudo()`).
     * A rotina é idempotente, então as exclusões por modalidade
     * (`publicacoes::excluir()` e `listas_presenca::excluir_lista()`) podem limpar
     * antes sem conflito.
     *
     * @param string $modalidade modalidade gravada em `_enquete.modalidade`
     * @param int $id id do registro em `_enquete`
     */
    private static function excluir_satelite(string $modalidade, int $id): void {
        global $DB;
        if ($modalidade === publicacoes::MODALIDADE) {
            publicacoes::remover_post($id);
            return;
        }
        if ($modalidade === informes::MODALIDADE) {
            // Reenvios, marcas de leitura, anexo e uploads dos campos.
            informes::remover_conteudo($id);
            return;
        }
        if ($modalidade === diarios::MODALIDADE) {
            // O diário tem tabelas próprias: eventos, estudantes, fatos e a linha
            // do próprio diário saem junto com a enquete (§16).
            $diarioids = $DB->get_fieldset_select(diarios::TABELA, 'id', 'enqueteid = ?', [$id]);
            foreach ($diarioids as $diarioid) {
                $DB->delete_records(diarios::TABELA_FATO, ['diarioid' => (int) $diarioid]);
                $DB->delete_records(diarios::TABELA_EVENTO, ['diarioid' => (int) $diarioid]);
                $DB->delete_records(diarios::TABELA_ALUNO, ['diarioid' => (int) $diarioid]);
            }
            $DB->delete_records(diarios::TABELA, ['enqueteid' => $id]);
            return;
        }
        if ($modalidade === rotinas::MODALIDADE) {
            // Diário de rotina: os registros e a linha do diário saem junto.
            rotinas::remover_conteudo($id);
            return;
        }
        if ($modalidade !== listas_presenca::MODALIDADE) {
            return;
        }
        $listas = $DB->get_fieldset_select(listas_presenca::TABELA_LISTA, 'id', 'enqueteid = ?', [$id]);
        foreach ($listas as $listaid) {
            $DB->delete_records(listas_presenca::TABELA_ALUNO, ['listaid' => (int) $listaid]);
            $DB->delete_records(listas_presenca::TABELA_EVENTO, ['listaid' => (int) $listaid]);
        }
        $DB->delete_records(listas_presenca::TABELA_LISTA, ['enqueteid' => $id]);
    }

    /**
     * Tabela da entidade, validando o nome recebido da API.
     *
     * @param string $entidade
     * @return string
     */
    private static function tabela_da_entidade(string $entidade): string {
        return match ($entidade) {
            'tipo' => self::TABELA_TIPO,
            'modalidade' => self::TABELA_MODALIDADE,
            'enquete' => self::TABELA_ENQUETE,
            default => throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica'),
        };
    }

    /**
     * Nomes das subturmas do snapshot da enquete, na ordem dos ids.
     *
     * @param int[] $ids
     * @return string[]
     */
    private static function nomes_subturmas(array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $subturmas = $DB->get_records_list('local_gestaoacademica_subturma', 'id', $ids, '', 'id, title');
        $nomes = [];
        foreach ($ids as $id) {
            if (isset($subturmas[$id])) {
                $nomes[] = $subturmas[$id]->title;
            }
        }
        return $nomes;
    }

    /**
     * Valida e grava um tipo de enquete com a fila de tarefas do fluxo.
     *
     * A fila é validada antes de gravar o tipo: erro de tarefa não deixa o
     * cadastro pela metade (AGENTS.md §11).
     *
     * @param array $dados name, title, tarefas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        global $DB;
        // Nome, código (preservado na edição) e unicidade vêm da rotina comum.
        // O cadastro não tem campo Nome na tela: o código é o rótulo (como no
        // modalidade de informe) e o nome já gravado é preservado na edição.
        // Com o prefixo, o Título vazio gera o próximo Modalidade_de_fluxo_ (§6):
        // o campo fica no formulário e pode ser deixado em branco.
        [$registro, $id] = comum::registro_cadastro(
            self::TABELA_TIPO,
            $dados,
            $userid,
            informes::PREFIXO_TIPO,
            ['nome_do_codigo' => true]
        );
        // Um tipo sem modalidade não apareceria em dropdown nenhum.
        $modalidades = self::normalizar_modalidades($dados['modalidades'] ?? []);
        if (!$modalidades) {
            throw new \moodle_exception('erro_tipo_fluxo_sem_modalidade', 'local_gestaoacademica');
        }
        $registro->modalidades = json_encode($modalidades);
        // "Fora do fluxo" (§11): o registro encaminhado com esta modalidade pede o
        // usuário que acompanha o fluxo. A opção é só da modalidade de fluxo que
        // atende **somente** formulários (modalidade `informe`): com qualquer
        // outra modalidade marcada, grava sempre 0. Sem a chave (payload
        // antigo), a edição preserva o gravado e o cadastro novo nasce com o
        // fluxo normal.
        if ($modalidades !== [informes::MODALIDADE]) {
            $registro->forafluxo = 0;
        } else if (array_key_exists('forafluxo', $dados)) {
            $registro->forafluxo = !empty($dados['forafluxo']) ? 1 : 0;
        } else if ($id <= 0) {
            $registro->forafluxo = 0;
        }
        $fila = tarefas::normalizar($dados['tarefas'] ?? []);

        $transacao = $DB->start_delegated_transaction();
        try {
            $id = self::gravar(self::TABELA_TIPO, $registro, $id);
            tarefas::salvar_tarefas($id, $fila, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return $id;
    }

    /**
     * Títulos dos metadados citados pelas modalidades, uma consulta por tabela.
     *
     * @param array $registros modalidades (com as colunas JSON cruas)
     * @return array coluna => [id => título]
     */
    public static function titulos_metadados(array $registros): array {
        global $DB;
        $titulos = [];
        foreach (self::METADADOS_MODALIDADE as $coluna => [$tabela]) {
            $ids = [];
            foreach ($registros as $registro) {
                $ids = array_merge($ids, comum::ids_array($registro->{$coluna} ?? ''));
            }
            $ids = array_values(array_unique($ids));
            $titulos[$coluna] = $ids ? $DB->get_records_list($tabela, 'id', $ids, '', 'id, title') : [];
            $titulos[$coluna] = array_map(static fn($r): string => (string) $r->title, $titulos[$coluna]);
        }
        return $titulos;
    }

    /**
     * Decodifica os metadados da modalidade: cada coluna vira a lista de ids e
     * ganha a lista de títulos (`cursos`, `unidades`, `ementas`, `conteudos`).
     *
     * @param \stdClass $modalidade
     * @param array $titulos de `titulos_metadados()`
     */
    public static function com_metadados(\stdClass $modalidade, array $titulos): void {
        foreach (self::NOMES_METADADOS as $coluna => $nome) {
            $ids = comum::ids_array($modalidade->{$coluna} ?? '');
            // Id que sumiu do cadastro fica de fora da leitura.
            $ids = array_values(array_filter($ids, static fn(int $i): bool => isset($titulos[$coluna][$i])));
            $modalidade->{$coluna} = $ids;
            $modalidade->{$nome} = array_map(static fn(int $i): string => $titulos[$coluna][$i], $ids);
        }
    }

    /**
     * Cascata da exclusão de um curso, unidade, ementa ou conteúdo curricular:
     * retira o id dos metadados das modalidades de enquete (§16).
     *
     * @param string $coluna cursoids, unidadeids, ementaids ou conteudoids
     * @param int $id registro excluído
     * @param int $userid quem exclui
     */
    public static function remover_metadado(string $coluna, int $id, int $userid = 0): void {
        if (isset(self::METADADOS_MODALIDADE[$coluna])) {
            comum::remover_id_json(self::TABELA_MODALIDADE, $coluna, $id, $userid);
            // A modalidade de formulário do tipo Enquete tem os mesmos metadados.
            comum::remover_id_json(informes::TABELA_MODALIDADE_TEXTO, $coluna, $id, $userid);
        }
    }

    /**
     * Valida e grava uma modalidade com a modalidade de fluxo e as perguntas.
     *
     * A modalidade escolhe uma **modalidade de fluxo** (o mesmo dos informes): é dele a fila
     * de análise e arquivamento da enquete encaminhada (§11).
     *
     * @param array $dados name, title, tipoid, perguntas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_modalidade(array $dados, int $userid): int {
        global $DB;
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_modalidade_enquete_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!self::tipo_atende($tipoid, 'enquete')) {
            throw new \moodle_exception('erro_modalidade_enquete_tipo_invalido', 'local_gestaoacademica');
        }
        // "Fora do fluxo" (§11) é só do formulário: a enquete aceita qualquer
        // modalidade de fluxo da modalidade e segue sempre o fluxo normal.
        // Nome, código (preservado na edição) e unicidade vêm da rotina comum;
        // a modalidade não tem campo Nome na tela, então o código é o rótulo.
        [$registro, $id] = comum::registro_cadastro(
            self::TABELA_MODALIDADE,
            $dados,
            $userid,
            // Com o prefixo, o Título vazio gera o próximo Modalidade_de_enquete_ (§6).
            self::PREFIXO_MODALIDADE,
            ['nome_do_codigo' => true]
        );
        $registro->tipoid = $tipoid;
        // Modalidade de check-list herdada pela enquete (§11): opcional (0 = sem).
        // Sem a chave (CSV, que não tem a coluna) a edição preserva a gravada.
        $checklistid = (int) ($dados['informemodalidadeid'] ?? 0);
        if ($checklistid > 0 && !$DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }
        if ($id === 0 || array_key_exists('informemodalidadeid', $dados)) {
            $registro->informemodalidadeid = $checklistid;
        }
        // Perfis que veem a modalidade na escolha (vazio = todos). A edição só
        // regrava quando a tela manda a chave: o CSV antigo e os fixtures
        // preservam a marcação gravada (§11).
        if ($id === 0 || array_key_exists('perfis', $dados)) {
            $registro->perfis = json_encode(
                comum::normalizar_perfis($dados['perfis'] ?? []),
                JSON_UNESCAPED_UNICODE
            );
        }
        // Metadados curriculares (opcionais): só regravados quando a chave vem — o
        // CSV antigo e as outras telas preservam o que está gravado.
        foreach (self::METADADOS_MODALIDADE as $coluna => [$tabela, $erro]) {
            if ($id === 0 || array_key_exists($coluna, $dados)) {
                $ids = comum::ids_array($dados[$coluna] ?? []);
                comum::validar_ids($ids, $tabela, $erro);
                $registro->{$coluna} = json_encode($ids);
            }
        }
        $registro->perguntas = json_encode(self::validar_perguntas($dados['perguntas'] ?? []));
        return self::gravar(self::TABELA_MODALIDADE, $registro, $id);
    }

    /**
     * Modalidade de check-list herdada pela modalidade de enquete (0 = sem).
     *
     * @param int $modalidadeid modalidade de enquete
     * @return int
     */
    public static function checklist_da_modalidade(int $modalidadeid): int {
        global $DB;
        if ($modalidadeid <= 0) {
            return 0;
        }
        $checklistid = (int) $DB->get_field(self::TABELA_MODALIDADE, 'informemodalidadeid', ['id' => $modalidadeid]);
        // Check-list excluída depois de gravada: a enquete segue sem check-list.
        return $checklistid > 0 && $DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])
            ? $checklistid : 0;
    }

    /**
     * Itens da check-list para o snapshot da enquete, com `cumprido: false`.
     *
     * @param int $checklistid modalidade de check-list (0 = sem)
     * @return array
     */
    private static function itens_checklist(int $checklistid): array {
        return $checklistid > 0
            ? tarefas::normalizar_checklist(informes::itens_da_modalidade($checklistid))
            : [];
    }

    /**
     * Valida as perguntas de uma modalidade: tipo conhecido, enunciado obrigatório e
     * alternativas fixas quando o tipo as exige.
     *
     * @param mixed $perguntas
     * @return array lista normalizada
     */
    public static function validar_perguntas($perguntas): array {
        if (!is_array($perguntas) || !$perguntas) {
            throw new \moodle_exception('erro_modalidade_sem_perguntas', 'local_gestaoacademica');
        }
        $saida = [];
        foreach (array_values($perguntas) as $i => $p) {
            $tipo = (string) ($p['tipo'] ?? '');
            $enunciado = trim((string) ($p['enunciado'] ?? ''));
            if (!array_key_exists($tipo, self::TIPOS_PERGUNTA)) {
                throw new \moodle_exception('erro_tipo_pergunta', 'local_gestaoacademica');
            }
            if ($enunciado === '') {
                throw new \moodle_exception('erro_enunciado_obrigatorio', 'local_gestaoacademica');
            }
            $alternativas = match ($tipo) {
                'escala10' => self::ESCALA_10,
                'likert5' => self::LIKERT_5,
                'alternativas5' => self::alternativas_do_usuario($p['alternativas'] ?? []),
                default => [],
            };
            // A página é a posição da pergunta no questionário: a modalidade é criada
            // com as páginas e as perguntas de cada uma (§11).
            $pagina = max(1, (int) ($p['pagina'] ?? 1));
            $saida[] = [
                'pagina' => $pagina,
                'ordem' => $i + 1,
                'tipo' => $tipo,
                'enunciado' => $enunciado,
                'alternativas' => $alternativas,
            ];
            // O peso viaja junto da modalidade, para o relatório exportar a nota de cada
            // rótulo mesmo se a escala fixa mudar depois.
            if ($tipo === 'likert5') {
                $saida[count($saida) - 1]['pesos'] = self::PESOS_LIKERT;
            }
        }
        return $saida;
    }

    /**
     * As 5 alternativas digitadas pelo usuário, todas preenchidas.
     *
     * @param mixed $alternativas
     * @return string[]
     */
    private static function alternativas_do_usuario($alternativas): array {
        $lista = is_array($alternativas) ? array_map(static fn($a): string => trim((string) $a), $alternativas) : [];
        if (count($lista) !== 5 || in_array('', $lista, true)) {
            throw new \moodle_exception('erro_alternativas_obrigatorias', 'local_gestaoacademica');
        }
        return $lista;
    }

    /**
     * Insere ou atualiza um registro e devolve o id.
     *
     * @param string $tabela
     * @param \stdClass $registro
     * @param int $id
     * @return int
     */
    private static function gravar(string $tabela, \stdClass $registro, $id): int {
        global $DB;
        if (!empty($id)) {
            $registro->id = (int) $id;
            $DB->update_record($tabela, $registro);
            return (int) $registro->id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Valida e grava uma enquete. Na edição só as datas mudam (a enquete já foi encaminhada).
     *
     * @param array $dados name, modalidadeid, subturmaids, removidos, adicionados,
     *                    datainicio, datafim, anonima, id
     * @param int $userid
     * @return int
     */
    public static function salvar_enquete(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $inicio = self::data_timestamp($dados['datainicio'] ?? '', false);
        $fim = self::data_timestamp($dados['datafim'] ?? '', true);
        if ($fim < $inicio) {
            throw new \moodle_exception('erro_datas_invalidas', 'local_gestaoacademica');
        }

        if ($id > 0) {
            // Edição: os mesmos campos do formulário (Título, modalidade, destinatários,
            // datas e anonimato) podem ser corrigidos. O fluxo NÃO é recopiado: as etapas
            // já foram copiadas do tipo no encaminhamento (snapshot, §11) e editar o tipo
            // depois não muda as enquetes já enviadas.
            $atual = $DB->get_record(self::TABELA_ENQUETE, ['id' => $id, 'modalidade' => 'enquete'], '*', MUST_EXIST);
            $registro = (object) [
                'id' => $id,
                'datainicio' => $inicio,
                'datafim' => $fim,
                'anonima' => !empty($dados['anonima']) ? 1 : 0,
                'timemodified' => time(),
                'usermodified' => $userid,
            ];
            // O Título é editável (§6); vazio preserva o gravado.
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($codigo !== '' && $codigo !== (string) $atual->title) {
                comum::garantir_codigo_unico(self::TABELA_ENQUETE, $codigo, $id);
                $registro->title = \core_text::substr($codigo, 0, 80);
            }
            // Modalidade escolhida: o tipo da modalidade acompanha o registro, mas a
            // fila das etapas continua sendo a copiada no encaminhamento.
            $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
            if ($modalidadeid > 0) {
                self::garantir_existe(self::TABELA_MODALIDADE, $modalidadeid);
                $registro->modalidadeid = $modalidadeid;
                $registro->tipoid = (int) $DB->get_field(self::TABELA_MODALIDADE, 'tipoid', ['id' => $modalidadeid]);
                // Check-list: só a troca da modalidade recopia os itens; mantida a
                // modalidade, o snapshot (com o que já foi marcado) fica.
                if ($modalidadeid !== (int) $atual->modalidadeid) {
                    $registro->informemodalidadeid = self::checklist_da_modalidade($modalidadeid);
                    $registro->checklist = json_encode(
                        self::itens_checklist($registro->informemodalidadeid),
                        JSON_UNESCAPED_UNICODE
                    );
                }
            }
            // Unidade didática da enquete (opcional): a edição pode trocar ou limpar.
            // A tela não escolhe mais a unidade: os metadados curriculares vêm da
            // modalidade. Sem a chave (formulário atual) a edição preserva a gravada;
            // o CSV ainda pode mandá-la.
            if (array_key_exists('unidadeid', $dados)) {
                $registro->unidadeid = self::validar_unidade($dados['unidadeid']);
            }
            self::$ultimoajuste = ['adicionados' => 0, 'retirados' => 0];
            $novos = [];
            $retirados = [];
            $entregar = false;
            // Destinatários: mesma regra do encaminhamento (subturmas + ajustes da tela).
            $subturmas = comum::ids_array($dados['subturmaids'] ?? []);
            if ($subturmas) {
                $base = gestor::usuarios_de_subturmas($subturmas);
                $removidos = comum::ids_array($dados['removidos'] ?? []);
                $adicionados = comum::ids_array($dados['adicionados'] ?? []);
                $destinatarios = array_values(array_unique(array_merge(
                    array_values(array_diff($base, $removidos)),
                    $adicionados
                )));
                $existentes = array_map(
                    static fn(array $usuario): int => (int) $usuario['id'],
                    usuarios::por_ids($destinatarios)
                );
                $destinatarios = array_values(array_filter(
                    $destinatarios,
                    static fn(int $uid): bool => in_array($uid, $existentes, true)
                ));
                if (!$destinatarios) {
                    throw new \moodle_exception('erro_destinatario_obrigatorio', 'local_gestaoacademica');
                }
                $registro->subturmaids = comum::ids_json($subturmas);
                $registro->userids = json_encode($destinatarios);
                // Quem foi acrescentado na edição recebe a enquete na caixa de entrada:
                // a entrega do encaminhamento é um snapshot e só acontecia no cadastro
                // (§11). Quem já tem qualquer linha na caixa da enquete (respondeu,
                // concluiu etapa ou já foi entregue) não recebe outra; enquete
                // arquivada ou encerrada não é entregue.
                $anteriores = comum::ids_array($atual->userids);
                $novos = array_values(array_diff($destinatarios, $anteriores));
                $novos = array_values(array_filter($novos, static fn(int $uid): bool
                    => !$DB->record_exists(caixas::TABELA_CAIXA, ['enqueteid' => $id, 'userid' => $uid])));
                $entregar = (int) $atual->arquivadaem === 0 && $fim >= time();
                // Quem saiu da lista perde o convite: só as linhas de entrada, e ficam
                // as de quem continua destinatário ou é o responsável pela etapa atual.
                $retirados = array_values(array_diff($anteriores, $destinatarios));
                self::$ultimoajuste = [
                    'adicionados' => count($novos),
                    'retirados' => count($retirados),
                ];
            }
            // A gravação e a entrega andam juntas: ou a lista nova é gravada com as
            // caixas dos acrescentados, ou nada muda.
            $transacao = $DB->start_delegated_transaction();
            try {
                $DB->update_record(self::TABELA_ENQUETE, $registro);
                if ($entregar && $novos) {
                    caixas::entregar_aos_usuarios($id, $novos, $userid);
                }
                if ($retirados) {
                    caixas::retirar_destinatarios($id, $retirados, $destinatarios);
                }
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
            }
            return $id;
        }

        // O Título chega do campo editável do modal de confirmação (§6) e é
        // validado depois das subturmas: vazio, ele nasce do formato automático
        // `<data de abertura>_<título da subturma>_` + 4 números. O nome recebido
        // continua valendo na importação CSV, que traz o código pronto.
        $codigo = trim((string) ($dados['title'] ?? ''));
        // A modalidade de fluxo vem da **modalidade**, nunca do cliente: a etapa Tipo de
        // enquete saiu da UI e a modalidade é quem define a fila das tarefas (§11).
        $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
        self::garantir_existe(self::TABELA_MODALIDADE, $modalidadeid);
        // Perfis que veem a modalidade na escolha (§15): a lista recortada na tela
        // não protege o payload. A edição já saiu acima e é da gestão, que sempre
        // alcança todas as modalidades.
        $perfismodalidade = comum::perfis_gravados($DB->get_field(
            self::TABELA_MODALIDADE,
            'perfis',
            ['id' => $modalidadeid]
        ));
        if (!comum::perfil_alcanca($perfismodalidade, $userid)) {
            throw new \moodle_exception('erro_modalidade_enquete_fora_do_perfil', 'local_gestaoacademica');
        }
        $tipoid = (int) $DB->get_field(self::TABELA_MODALIDADE, 'tipoid', ['id' => $modalidadeid]);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_modalidade_sem_tipo_fluxo', 'local_gestaoacademica');
        }
        self::garantir_existe(self::TABELA_TIPO, $tipoid);

        // Destinatários: a tela escolhe subturmas e ajusta a lista final
        // (retirando quem veio da subturma e acrescentando outras pessoas, §11).
        $subturmas = comum::ids_array($dados['subturmaids'] ?? []);
        if (!$subturmas) {
            throw new \moodle_exception('erro_subturma_obrigatoria', 'local_gestaoacademica');
        }
        $base = gestor::usuarios_de_subturmas($subturmas);
        $removidos = comum::ids_array($dados['removidos'] ?? []);
        $adicionados = comum::ids_array($dados['adicionados'] ?? []);
        $destinatarios = array_values(array_unique(array_merge(
            array_values(array_diff($base, $removidos)),
            $adicionados
        )));
        // Só usuários ativos do Moodle: o cliente não define destinatário sozinho.
        $existentes = array_map(
            static fn(array $usuario): int => (int) $usuario['id'],
            usuarios::por_ids($destinatarios)
        );
        $destinatarios = array_values(array_filter(
            $destinatarios,
            static fn(int $uid): bool => in_array($uid, $existentes, true)
        ));
        if (!$destinatarios) {
            throw new \moodle_exception('erro_destinatario_obrigatorio', 'local_gestaoacademica');
        }

        // Título automático só depois das subturmas: a base usa a data de abertura e
        // o Título da subturma escolhida.
        if ($codigo === '') {
            $codigo = self::proximo_titulo((string) ($dados['datainicio'] ?? ''), $subturmas);
        }
        comum::garantir_codigo_unico(self::TABELA_ENQUETE, $codigo);
        // "Fora do fluxo" (§11) é só do formulário: aqui o fluxo é sempre o normal.
        $acompanhamento = tarefas::acompanhamento($tipoid, 'enquete', $dados, $userid);
        $checklistid = self::checklist_da_modalidade($modalidadeid);

        $registro = (object) [
            'title' => \core_text::substr($codigo, 0, 80),
            'tipoid' => $tipoid,
            'modalidadeid' => $modalidadeid,
            'groupids' => '[]',
            'subturmaids' => comum::ids_json($subturmas),
            // Lista final de quem recebe, já com as remoções e adições da tela.
            'userids' => json_encode($destinatarios),
            'datainicio' => $inicio,
            'datafim' => $fim,
            // Unidade didática opcional: 0 = enquete sem unidade.
            'unidadeid' => self::validar_unidade($dados['unidadeid'] ?? 0),
            'anonima' => !empty($dados['anonima']) ? 1 : 0,
            'modalidade' => 'enquete',
            // Check-list herdada da modalidade de enquete (§11): os itens são
            // copiados agora (snapshot); editar a modalidade depois não muda a enquete.
            'informemodalidadeid' => $checklistid,
            'checklist' => json_encode(self::itens_checklist($checklistid), JSON_UNESCAPED_UNICODE),
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        // O snapshot do fluxo é copiado junto com a entrega: ou a enquete nasce
        // com as etapas, ou nada é gravado (tipo sem tarefas recusa o encaminhamento).
        $transacao = $DB->start_delegated_transaction();
        try {
            $enqueteid = (int) $DB->insert_record(self::TABELA_ENQUETE, $registro);
            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // Encaminhar entrega a enquete à caixa de entrada dos destinatários (§11).
            caixas::entregar_aos_usuarios($enqueteid, $destinatarios, $userid);
            tarefas::aplicar_acompanhamento($enqueteid, $acompanhamento, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return $enqueteid;
    }

    /**
     * Unidade didática opcional da enquete: 0 quando não escolhida, id validado contra o cadastro.
     *
     * @param mixed $valor
     * @return int
     */
    private static function validar_unidade($valor): int {
        $unidadeid = (int) $valor;
        if ($unidadeid <= 0) {
            return 0;
        }
        comum::validar_ids([$unidadeid], unidades::TABELA_UNIDADE, 'erro_enquete_unidade_invalida');
        return $unidadeid;
    }

    /**
     * Converte uma data dd/mm/aaaa ou aaaa-mm-dd em timestamp. O encerramento vai até o fim do dia.
     *
     * A conversão é a de `comum::data_timestamp()` (§16): um só formato aceito.
     *
     * @param mixed $data
     * @param bool $fimdodia
     * @return int
     */
    private static function data_timestamp($data, bool $fimdodia): int {
        return comum::data_timestamp((string) $data, $fimdodia);
    }

    /**
     * Garante que o registro referenciado existe.
     *
     * @param string $tabela
     * @param int $id
     */
    private static function garantir_existe(string $tabela, int $id): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
    }
}
