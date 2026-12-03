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
 * Avisos: template com tokens, post renderizado e boletim.
 *
 * A modalidade guarda uma frase com tokens `{{...}}` e o tipo de cada slot. O autor
 * preenche os slots; os slots de lista (usuários, ocupações, ações e unidades
 * curriculares) formam **linhas**: cada linha tem um valor de cada slot de lista
 * e a frase é renderizada uma vez por linha. O sistema grava o texto e o JSON dos
 * valores no post e entrega o post nos Avisos de todos os usuários pela caixa
 * (`origem = publicacao`).
 *
 * O pareamento é por **posição explícita**: a tela monta as linhas (pessoa + ocupação
 * + unidade) e o servidor grava uma lista de ids por slot, na ordem das linhas,
 * sem deduplicar (`comum::ids_lista()`). Assim a mesma pessoa pode aparecer em
 * duas linhas, com ocupações ou unidades diferentes, e nenhuma linha troca de par
 * quando uma seleção muda de ordem.
 *
 * O fluxo de tarefas reusa as tabelas de enquete (`modalidade = publicacao`),
 * como os informes: não criar tabelas paralelas de tarefa, etapa ou parecer.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class publicacoes {
    /** Modalidade gravada em `_fluxo_tipo` e `_enquete`. */
    public const MODALIDADE = 'publicacao';

    /** Prefixo do código da modalidade de aviso. */
    /**
     * A modalidade de aviso é identificado pelo próprio código (não há campo
     * Nome): o prefixo segue o padrão dos demais modalidades — Nome_ + 4 números.
     */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_aviso_';

    /** Prefixo do código do aviso (a tabela exige código único). */
    public const PREFIXO_PUBLICACAO = 'Aviso_';

    /** Perfil do Avisos: discente (sem gestão e sem designação em vigor). */
    public const PERFIL_DISCENTE = 'discente';

    /** Perfil do Avisos: gestor (administrador ou com a capability de escrita). */
    public const PERFIL_GESTOR = 'gestor';

    /** Perfil do Avisos: quem tem designação em vigor em alguma unidade didática. */
    public const PERFIL_DOCENTE = 'docente';

    /**
     * Perfis aceitos na visibilidade do post no Avisos da Caixa.
     *
     * São os **perfis do plugin** (`autorizacoes::ROTULOS`: gestor, docente, técnico
     * acadêmico, pedagogo, psicopedagogo, gestor acadêmico e discente), para a
     * lista do aviso não divergir dos perfis de acesso. A seleção é uma lista
     * (mais de um perfil pode ver o aviso); lista vazia significa todos.
     */
    public const PERFIS = [
        autorizacoes::PERFIL_GESTOR,
        autorizacoes::PERFIL_DOCENTE,
        autorizacoes::PERFIL_TECNICO,
        autorizacoes::PERFIL_PEDAGOGO,
        autorizacoes::PERFIL_PSICOPEDAGOGO,
        autorizacoes::PERFIL_GESTOR_ACADEMICO,
        autorizacoes::PERFIL_DISCENTE,
    ];

    /** Tabela das modalidades de aviso (template e slots em JSON). */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_publicacao_modalidade';

    /** Tabela dos posts: texto renderizado e JSON dos valores. */
    public const TABELA_POST = 'local_gestaoacademica_publicacao_post';

    /** Marca de aviso novo: um post visto pelo usuário, no Avisos da Caixa. */
    public const TABELA_AVISO_VISTO = 'local_gestaoacademica_aviso_visto';

    /** Slot com a lista de ações fixas do plugin. */
    public const ACOES = 'acoes';

    /**
     * Ações do slot `acoes`: catálogo fixo no código, não um cadastro da estrutura.
     *
     * O template da modalidade (por exemplo `{{ações}}`) escolhe uma destas ações
     * por linha do aviso; a gravação recusa qualquer outro texto.
     */
    public const ACOES_FIXAS = ['designado', 'atuar', 'exercer', 'compor', 'presidir', 'receber', 'concluiu', 'obteve'];

    /** Slot com uma lista de usuários do Moodle. */
    public const USUARIOS = 'usuarios';

    /** Slot com uma lista de ocupações da estrutura organizacional. */
    public const OCUPACOES = 'ocupacoes';

    /** Slot com uma lista de unidades didáticas. */
    public const UNIDADES = 'unidades';

    /** Slot de data. */
    public const DATA = 'data';

    /** Tipos de slot aceitos na modalidade. */
    public const TIPOS_SLOT = [self::ACOES, self::USUARIOS, self::OCUPACOES, self::UNIDADES, self::DATA];

    /** Padrão dos tokens do template: {{nome}}, inclusive com acento ({{ações}}). */
    public const PADRAO_TOKEN = '/\{\{\s*([\p{L}\p{N}_-]+)\s*\}\}/u';

    /**
     * Próximo código da modalidade de aviso (Modalidade_de_aviso_ + 4 números).
     *
     * O aviso não tem tipo próprio: ela usa uma **modalidade de fluxo** (criada no
     * atalho "Modalidade de fluxo, check-list, legenda e ações") e a modalidade é quem o
     * escolhe — não há código de tipo na tela.
     *
     * @return string
     */
    public static function proximo_codigo(string $campo = 'modalidade'): string {
        // A modalidade tem código desde o cadastro; o aviso recebe o Aviso_ no
        // envio, e o formulário o sugere no modal de confirmação (§6).
        if ($campo === 'publicacao') {
            return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_PUBLICACAO);
        }
        return comum::proximo_codigo(self::TABELA_MODALIDADE, self::PREFIXO_MODALIDADE);
    }

    /**
     * Modalidades de fluxo que podem ser escolhidos por uma modalidade de aviso.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        return enquetes::listar_tipos('publicacao');
    }

    /**
     * Modalidades de aviso, com tipo, template e slots.
     *
     * @return array
     */
    public static function listar_modalidades(bool $paraescolha = false, int $userid = 0): array {
        global $DB;
        $registros = $DB->get_records(self::TABELA_MODALIDADE, null, 'title ASC, id ASC');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $checklists = self::checklists_das_modalidades($registros);
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = self::formatar_modalidade($registro, $tipos, $checklists);
        }
        if (!$paraescolha) {
            return $saida;
        }
        return array_values(array_filter(
            $saida,
            static fn(array $modalidade): bool => comum::perfil_alcanca($modalidade['perfis'], $userid)
        ));
    }

    /**
     * Uma modalidade completa (template e slots decodificados).
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_modalidade(int $id): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        return self::formatar_modalidade($registro, $tipos, self::checklists_das_modalidades([$registro]));
    }

    /**
     * Modalidades de check-list citadas pelas modalidades de aviso, em uma consulta.
     *
     * @param \stdClass[] $registros modalidades de aviso
     * @return array id => [nome, itens]
     */
    private static function checklists_das_modalidades(array $registros): array {
        global $DB;
        $ids = array_values(array_unique(array_filter(array_map(
            static fn($registro): int => (int) ($registro->informemodalidadeid ?? 0),
            $registros
        ))));
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(informes::TABELA_MODALIDADE, 'id', $ids, '', 'id, title, itens') as $item) {
            $saida[(int) $item->id] = [
                'nome' => (string) $item->title,
                'itens' => tarefas::normalizar_checklist(json_decode((string) ($item->itens ?? ''), true) ?: []),
            ];
        }
        return $saida;
    }

    /**
     * Modalidade de check-list herdada pela modalidade de aviso (0 = sem).
     *
     * @param int $modalidadeid modalidade de aviso
     * @return int
     */
    public static function checklist_da_modalidade(int $modalidadeid): int {
        global $DB;
        if ($modalidadeid <= 0) {
            return 0;
        }
        $checklistid = (int) $DB->get_field(self::TABELA_MODALIDADE, 'informemodalidadeid', ['id' => $modalidadeid]);
        // Check-list excluída depois de gravada: o aviso segue sem check-list.
        return $checklistid > 0 && $DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])
            ? $checklistid : 0;
    }

    /**
     * Converte o registro da modalidade para o formato da API.
     *
     * @param \stdClass $registro
     * @param array $tipos id => nome dos tipos
     * @param array $checklists id => [nome, itens] das modalidades de check-list
     * @return array
     */
    private static function formatar_modalidade(\stdClass $registro, array $tipos, array $checklists = []): array {
        $slots = json_decode((string) $registro->slots, true);
        $checklist = $checklists[(int) ($registro->informemodalidadeid ?? 0)] ?? null;
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'tipoid' => (int) $registro->tipoid,
            'tiponome' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
            // Check-list herdada pelo aviso (0 = sem check-list, §11).
            'informemodalidadeid' => $checklist ? (int) $registro->informemodalidadeid : 0,
            'checklistnome' => (string) ($checklist['nome'] ?? ''),
            'checklistitens' => $checklist['itens'] ?? [],
            'template' => (string) ($registro->template ?? ''),
            'slots' => self::normalizar_slots_salvos($slots),
            // Perfis que podem selecionar a modalidade na escolha do aviso (vazio = todos).
            'perfis' => comum::perfis_gravados($registro->perfis ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }

    /**
     * Normaliza os slots gravados, descartando o que não for um par válido.
     *
     * @param mixed $slots
     * @return array
     */
    private static function normalizar_slots_salvos($slots): array {
        if (!is_array($slots)) {
            return [];
        }
        $saida = [];
        foreach (array_values($slots) as $slot) {
            $token = trim((string) (is_array($slot) ? ($slot['token'] ?? '') : ''));
            $tipo = (string) (is_array($slot) ? ($slot['tipo'] ?? '') : '');
            if ($token === '' || !in_array($tipo, self::TIPOS_SLOT, true)) {
                continue;
            }
            $saida[] = ['token' => $token, 'tipo' => $tipo];
        }
        return $saida;
    }

    /**
     * Salva uma modalidade de aviso (template e slots validados).
     *
     * @param array $dados id, name, title, tipoid, template, slots
     * @param int $userid
     * @return int
     */
    public static function salvar_modalidade(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        // A modalidade escolhe uma **modalidade de fluxo** (a mesma dos informes): é ela que
        // define a fila de análise e arquivamento do aviso (§11).
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_modalidade_publicacao_tipo_obrigatorio', 'local_gestaoacademica');
        }
        if (!enquetes::tipo_atende($tipoid, 'publicacao')) {
            throw new \moodle_exception('erro_modalidade_publicacao_tipo_invalido', 'local_gestaoacademica');
        }
        $template = trim((string) ($dados['template'] ?? ''));
        $slots = self::validar_template($template, $dados['slots'] ?? []);
        // Modalidade de check-list herdada pelo aviso: opcional (0 = sem). Sem a
        // chave (CSV, que não tem a coluna) a edição preserva a gravada.
        $checklistid = (int) ($dados['informemodalidadeid'] ?? 0);
        if ($checklistid > 0 && !$DB->record_exists(informes::TABELA_MODALIDADE, ['id' => $checklistid])) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }

        $agora = time();
        $registro = new \stdClass();
        $registro->tipoid = $tipoid;
        $registro->template = $template;
        $registro->slots = json_encode($slots, JSON_UNESCAPED_UNICODE);
        $registro->timemodified = $agora;
        $registro->usermodified = $userid;
        comum::aplicar_arquivado($registro, $dados);
        if ($id === 0 || array_key_exists('informemodalidadeid', $dados)) {
            $registro->informemodalidadeid = $checklistid;
        }
        // Perfis que podem selecionar a modalidade na escolha (vazio = todos). A edição só
        // regrava quando a tela manda a chave: o CSV antigo e os fixtures
        // preservam a marcação gravada (§11).
        comum::exigir_perfis($dados, $id);
        if ($id === 0 || array_key_exists('perfis', $dados)) {
            $registro->perfis = json_encode(
                comum::normalizar_perfis($dados['perfis'] ?? []),
                JSON_UNESCAPED_UNICODE
            );
        }

        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
            $registro->id = $id;
            // O Título é editável (§6): o digitado vale na edição; vazio preserva o gravado.
            $codigo = trim((string) ($dados['title'] ?? ''));
            $registro->title = $codigo !== '' ? $codigo : $atual->title;
            comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $registro->title, $id);
            $DB->update_record(self::TABELA_MODALIDADE, $registro);
            return $id;
        }

        $registro->title = trim((string) ($dados['title'] ?? '')) !== ''
            ? trim((string) $dados['title']) : self::proximo_codigo();
        comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $registro->title);
        $registro->timecreated = $agora;
        return (int) $DB->insert_record(self::TABELA_MODALIDADE, $registro);
    }

    /**
     * Exclui uma modalidade que ainda não gerou aviso.
     *
     * @param int $id
     */
    public static function excluir_modalidade(int $id): void {
        global $DB;
        $id = (int) $id;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE, 'modalidadeid' => $id])) {
            throw new \moodle_exception('erro_modalidade_publicacao_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODALIDADE, ['id' => $id]);
    }

    /**
     * Extrai os tokens únicos do template, na ordem em que aparecem.
     *
     * @param string $template
     * @return string[]
     */
    public static function tokens_do_template(string $template): array {
        $tokens = [];
        if (preg_match_all(self::PADRAO_TOKEN, $template, $achados)) {
            foreach ($achados[1] as $token) {
                if (!in_array($token, $tokens, true)) {
                    $tokens[] = $token;
                }
            }
        }
        return $tokens;
    }

    /**
     * Valida o template e devolve os slots na ordem dos tokens.
     *
     * Cada token precisa existir na frase e ter um tipo conhecido. Chaves de
     * template que sobraram (por exemplo `{{ }}`) recusam a gravação, para o
     * texto renderizado não sair com o marcador cru.
     *
     * @param string $template
     * @param mixed $slots lista de {token, tipo}
     * @return array
     */
    public static function validar_template(string $template, $slots): array {
        $template = trim($template);
        if ($template === '') {
            throw new \moodle_exception('erro_modalidade_publicacao_template_obrigatorio', 'local_gestaoacademica');
        }
        $tokens = self::tokens_do_template($template);
        if (!$tokens) {
            throw new \moodle_exception('erro_modalidade_publicacao_template_obrigatorio', 'local_gestaoacademica');
        }
        $restante = preg_replace(self::PADRAO_TOKEN, '', $template);
        if (str_contains((string) $restante, '{{') || str_contains((string) $restante, '}}')) {
            throw new \moodle_exception('erro_modalidade_publicacao_template_invalido', 'local_gestaoacademica');
        }

        $portoken = [];
        if (is_array($slots)) {
            foreach ($slots as $slot) {
                $token = trim((string) (is_array($slot) ? ($slot['token'] ?? '') : ''));
                $tipo = (string) (is_array($slot) ? ($slot['tipo'] ?? '') : '');
                if ($token === '') {
                    continue;
                }
                if (!in_array($tipo, self::TIPOS_SLOT, true)) {
                    throw new \moodle_exception('erro_modalidade_publicacao_slot_tipo', 'local_gestaoacademica', '', $token);
                }
                $portoken[$token] = $tipo;
            }
        }

        $saida = [];
        foreach ($tokens as $token) {
            if (!isset($portoken[$token])) {
                throw new \moodle_exception('erro_modalidade_publicacao_slot_obrigatorio', 'local_gestaoacademica', '', $token);
            }
            $saida[] = ['token' => $token, 'tipo' => $portoken[$token]];
        }
        return $saida;
    }

    /**
     * Detalhe de modalidade de aviso ou de aviso no drawer (§12).
     *
     * @param string $entidade modalidade ou publicacao
     * @param int $id
     * @return array
     */
    public static function detalhar_entidade(string $entidade, int $id): array {
        global $DB;
        if ($entidade === 'modalidade') {
            return ['entidade' => 'modalidade'] + self::detalhar_modalidade($id);
        }
        if ($entidade !== 'publicacao') {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return ['entidade' => 'publicacao'] + self::detalhar($id);
    }

    /**
     * Post de umo aviso (texto e valores já gravados).
     *
     * @param int $publicacaoid
     * @return \stdClass|null
     */
    public static function post(int $publicacaoid): ?\stdClass {
        global $DB;
        $post = $DB->get_record(self::TABELA_POST, ['publicacaoid' => $publicacaoid], '*');
        return $post ?: null;
    }

    /**
     * Valores normalizados de umo aviso, por token.
     *
     * @param int $publicacaoid
     * @return array
     */
    public static function valores(int $publicacaoid): array {
        $post = self::post($publicacaoid);
        if (!$post) {
            return [];
        }
        $valores = json_decode((string) $post->valores, true);
        return is_array($valores) ? $valores : [];
    }

    /**
     * Texto renderizado de umo aviso.
     *
     * @param int $publicacaoid
     * @return string
     */
    public static function texto(int $publicacaoid): string {
        $post = self::post($publicacaoid);
        return $post ? (string) $post->texto : '';
    }

    /**
     * Slots preenchidos, formatados para as telas de detalhe.
     *
     * Mantém o formato `{indice, rotulo, tipo, valor}` usado pelo drawer de
     * detalhes e pelos detalhes de Análise e Arquivo.
     *
     * @param int $publicacaoid
     * @return array
     */
    public static function campos(int $publicacaoid): array {
        global $DB;
        $modalidadeid = (int) $DB->get_field(
            enquetes::TABELA_ENQUETE,
            'modalidadeid',
            ['id' => $publicacaoid, 'modalidade' => self::MODALIDADE],
            MUST_EXIST
        );
        $modalidade = self::detalhar_modalidade($modalidadeid);
        $valores = self::valores($publicacaoid);
        $saida = [];
        foreach ($modalidade['slots'] as $indice => $slot) {
            $saida[] = [
                'indice' => $indice,
                'rotulo' => $slot['token'],
                'tipo' => $slot['tipo'],
                'valor' => self::formatar_valor($slot['tipo'], $valores[$slot['token']] ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Cache em memória dos nomes citados nos slots: usuários, ocupações, ações e unidades.
     *
     * @var array
     */
    private static array $nomes = ['usuarios' => [], 'ocupacoes' => [], 'acoes' => [], 'unidades' => []];

    /**
     * Rótulos de usuários, ocupações, ações ou unidades didáticas, em lote.
     *
     * Ocupação e ação são identificadas pelo **Título** (coluna `code`): o `name`
     * desses cadastros é preservado na edição (§6) e ficaria com o título antigo
     * depois de corrigir o Título — o texto renderizado tem que bater com o select
     * do formulário, que mostra o Título. Unidades didáticas mantêm o Nome próprio.
     *
     * @param string $tipo publicacoes::USUARIOS, OCUPACOES, ACOES ou UNIDADES
     * @param int[] $ids
     * @return string[]
     */
    private static function nomes_de(string $tipo, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $faltando = array_values(array_diff($ids, array_keys(self::$nomes[$tipo])));
        if ($faltando) {
            [$insql, $params] = $DB->get_in_or_equal($faltando, SQL_PARAMS_NAMED, 'nome');
            $tabela = match ($tipo) {
                self::USUARIOS => 'user',
                self::OCUPACOES => estrutura::TABELA_OCUPACAO,
                self::ACOES => estrutura::TABELA_ACAO,
                default => unidades::TABELA_UNIDADE,
            };
            $campo = $tipo === self::USUARIOS
                ? 'id, ' . $DB->sql_fullname()
                : ('id, title');
            $menu = $DB->get_records_select_menu($tabela, "id $insql", $params, '', $campo);
            foreach ($menu as $id => $nome) {
                self::$nomes[$tipo][(int) $id] = (string) $nome;
            }
        }
        // Um item por id, na ordem das linhas: o pareamento depende da posição, e
        // um id removido depois do aviso não pode deslocar as linhas.
        $saida = [];
        foreach ($ids as $id) {
            $saida[] = self::$nomes[$tipo][$id] ?? '';
        }
        return $saida;
    }

    /**
     * Formata o valor gravado de um slot para exibição.
     *
     * Listas saem na ordem das linhas e mantêm as repetições, como foram
     * preenchidas.
     *
     * @param string $tipo
     * @param mixed $valor
     * @return string
     */
    private static function formatar_valor(string $tipo, $valor): string {
        if ($tipo === self::ACOES) {
            return implode(', ', self::rotulos_acoes($valor));
        }
        if (
            $tipo === self::USUARIOS || $tipo === self::OCUPACOES
                || $tipo === self::UNIDADES
        ) {
            $ids = comum::ids_lista($valor);
            if (!$ids) {
                return '';
            }
            $nomes = array_values(array_filter(self::nomes_de($tipo, $ids), 'strlen'));
            return implode(', ', $nomes);
        }
        if ($tipo === self::DATA) {
            return self::data_curta((string) $valor);
        }
        return (string) $valor;
    }

    /**
     * Normaliza a lista de ações do slot: rótulos fixos, na ordem das linhas.
     *
     * Aceita a lista do formulário e a célula do CSV separada por `|`. A repetição
     * é válida (a posição é o pareamento das linhas), por isso a lista não é
     * deduplicada. Rótulo fora de `ACOES_FIXAS` recusa a gravação.
     *
     * @param mixed $bruto
     * @return string[]
     */
    private static function normalizar_acoes($bruto): array {
        if (is_string($bruto)) {
            $bruto = array_map('trim', explode('|', $bruto));
        }
        if (!is_array($bruto)) {
            return [];
        }
        $saida = [];
        foreach ($bruto as $item) {
            $acao = mb_strtolower(trim((string) $item));
            if ($acao === '') {
                continue;
            }
            if (!in_array($acao, self::ACOES_FIXAS, true)) {
                throw new \moodle_exception('erro_publicacao_acao_invalida', 'local_gestaoacademica');
            }
            $saida[] = $acao;
        }
        return $saida;
    }

    /**
     * Rótulos das ações gravadas no slot, na ordem das linhas.
     *
     * Registros anteriores ao catálogo fixo guardavam ids da estrutura
     * organizacional: esses ids ainda são resolvidos pelo Título da ação, para
     * o texto publicado continuar legível.
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function rotulos_acoes($valor): array {
        if (is_string($valor)) {
            $texto = trim($valor);
            if ($texto === '') {
                return [];
            }
            if (ctype_digit($texto)) {
                $valor = [(int) $texto];
            } else if (str_starts_with($texto, '[')) {
                $valor = json_decode($texto, true);
            } else {
                return [$texto];
            }
        }
        if (!is_array($valor)) {
            return [];
        }
        $legados = [];
        foreach ($valor as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $legados[] = (int) $item;
            }
        }
        $nomes = $legados ? self::nomes_de(self::ACOES, $legados) : [];
        $saida = [];
        $posicao = 0;
        foreach ($valor as $item) {
            if (is_int($item) || (is_string($item) && ctype_digit($item))) {
                $saida[] = (string) ($nomes[$posicao++] ?? '');
            } else {
                $saida[] = trim((string) $item);
            }
        }
        return array_values(array_filter($saida, 'strlen'));
    }

    /**
     * Converte uma data `aaaa-mm-dd` para `dd/mm/aaaa`.
     *
     * @param string $valor
     * @return string
     */
    private static function data_curta(string $valor): string {
        $data = \DateTime::createFromFormat('Y-m-d', trim($valor));
        return $data ? $data->format('d/m/Y') : '';
    }

    /**
     * Converte o valor de um slot de data em timestamp Unix.
     *
     * Aceita o timestamp, `dd/mm/aaaa` (CSV) e `aaaa-mm-dd` (input type=date).
     *
     * @param string $valor
     * @return int|null
     */
    private static function timestamp_data(string $valor): ?int {
        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }
        if (ctype_digit($valor)) {
            return (int) $valor;
        }
        // As duas formas aceitas no plugin, pela conversão única de `comum` (§16).
        $ts = comum::data_timestamp_ou_nulo($valor);
        if ($ts !== null) {
            return $ts;
        }
        $ts = strtotime($valor);
        return $ts === false ? null : $ts;
    }

    /**
     * Normaliza e valida os valores preenchidos nos slots da modalidade.
     *
     * Os slots de lista chegam como uma lista de ids na ordem das linhas da tela
     * e todas precisam ter o mesmo tamanho (uma posição por linha). A repetição é
     * permitida: a mesma pessoa, a mesma ocupação ou a mesma unidade em linhas
     * diferentes são situações válidas, e `comum::ids_array()` não é usado aqui
     * porque apagaria a repetição e desalinharia as listas. A data fica em
     * `aaaa-mm-dd` e o texto, aparado. Todos os slots são obrigatórios.
     *
     * @param array $modalidade saída de detalhar_modalidade()
     * @param mixed $valores valores por token
     * @return array token => valor normalizado
     */
    public static function normalizar_valores(array $modalidade, $valores): array {
        if (!is_array($valores)) {
            throw new \moodle_exception('erro_publicacao_valores_invalidos', 'local_gestaoacademica');
        }
        $saida = [];
        $tamanhos = [];
        foreach ($modalidade['slots'] as $slot) {
            $token = $slot['token'];
            $bruto = $valores[$token] ?? null;
            if ($slot['tipo'] === self::USUARIOS) {
                $ids = comum::ids_lista($bruto);
                if (!$ids) {
                    throw new \moodle_exception(
                        'erro_publicacao_slot_obrigatorio',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                comum::validar_ids($ids, 'user', 'erro_publicacao_usuario_invalido');
                $saida[$token] = $ids;
                $tamanhos[$token] = count($ids);
            } else if ($slot['tipo'] === self::OCUPACOES) {
                $ids = comum::ids_lista($bruto);
                if (!$ids) {
                    throw new \moodle_exception(
                        'erro_publicacao_slot_obrigatorio',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                comum::validar_ids($ids, estrutura::TABELA_OCUPACAO, 'erro_publicacao_ocupacao_invalida');
                $saida[$token] = $ids;
                $tamanhos[$token] = count($ids);
            } else if ($slot['tipo'] === self::UNIDADES) {
                $ids = comum::ids_lista($bruto);
                if (!$ids) {
                    throw new \moodle_exception(
                        'erro_publicacao_slot_obrigatorio',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                comum::validar_ids($ids, unidades::TABELA_UNIDADE, 'erro_publicacao_unidade_invalida');
                $saida[$token] = $ids;
                $tamanhos[$token] = count($ids);
            } else if ($slot['tipo'] === self::ACOES) {
                $acoes = self::normalizar_acoes($bruto);
                if (!$acoes) {
                    throw new \moodle_exception(
                        'erro_publicacao_slot_obrigatorio',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                $saida[$token] = $acoes;
                $tamanhos[$token] = count($acoes);
            } else if ($slot['tipo'] === self::DATA) {
                $ts = self::timestamp_data((string) $bruto);
                if ($ts === null || $ts <= 0) {
                    throw new \moodle_exception(
                        'erro_publicacao_data_invalida',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                $saida[$token] = date('Y-m-d', $ts);
            } else {
                $texto = trim((string) $bruto);
                if ($texto === '') {
                    throw new \moodle_exception(
                        'erro_publicacao_slot_obrigatorio',
                        'local_gestaoacademica',
                        '',
                        $token
                    );
                }
                $saida[$token] = $texto;
            }
        }
        if (count(array_unique($tamanhos)) > 1) {
            throw new \moodle_exception('erro_publicacao_listas_tamanho', 'local_gestaoacademica');
        }
        return $saida;
    }

    /**
     * Renderiza o template com os valores normalizados.
     *
     * Cada linha tem um valor de cada slot de lista: a frase é repetida uma vez
     * por linha, com o usuário, a ocupação e a unidade daquela linha. Slots de texto
     * e data se repetem em todas as linhas.
     *
     * @param array $modalidade
     * @param array $valores normalizados
     * @return string
     */
    public static function renderizar(array $modalidade, array $valores): string {
        $formatados = [];
        $linhas = 1;
        foreach ($modalidade['slots'] as $slot) {
            $token = $slot['token'];
            $valor = $valores[$token] ?? '';
            if ($slot['tipo'] === self::ACOES) {
                $formatados[$token] = self::rotulos_acoes($valor);
                $linhas = max(1, count($formatados[$token]));
            } else if (
                $slot['tipo'] === self::USUARIOS || $slot['tipo'] === self::OCUPACOES
                    || $slot['tipo'] === self::UNIDADES
            ) {
                $nomes = self::nomes_de($slot['tipo'], comum::ids_lista($valor));
                $formatados[$token] = $nomes;
                $linhas = max(1, count($nomes));
            } else if ($slot['tipo'] === self::DATA) {
                $formatados[$token] = self::data_curta((string) $valor);
            } else {
                $formatados[$token] = (string) $valor;
            }
        }

        $frases = [];
        for ($indice = 0; $indice < $linhas; $indice++) {
            $frases[] = preg_replace_callback(self::PADRAO_TOKEN, static function (array $achado) use ($formatados, $indice): string {
                $valor = $formatados[$achado[1]] ?? '';
                return is_array($valor) ? (string) ($valor[$indice] ?? '') : (string) $valor;
            }, (string) $modalidade['template']);
        }
        return trim(implode(', ', $frases));
    }

    /**
     * Publica: valida a modalidade, renderiza o texto, grava o post e entrega a primeira tarefa.
     *
     * @param array $dados modalidadeid, valores (por token), informemodalidadeid (0 = sem check-list)
     * @param int $userid
     * @return int id do aviso
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $modalidadeid = (int) ($dados['modalidadeid'] ?? 0);
        if ($modalidadeid <= 0) {
            throw new \moodle_exception('erro_publicacao_modalidade_obrigatorio', 'local_gestaoacademica');
        }
        if (!$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $modalidadeid])) {
            throw new \moodle_exception('erro_publicacao_modalidade_invalido', 'local_gestaoacademica');
        }
        $modalidade = self::detalhar_modalidade($modalidadeid);
        // Perfis que podem selecionar a modalidade de aviso na escolha (§15): a lista recortada
        // na tela não protege o payload. A edição é da gestão, que sempre alcança
        // todas as modalidades.
        if (
            (int) ($dados['id'] ?? 0) <= 0
            && !comum::perfil_alcanca($modalidade['perfis'] ?? [], $userid)
        ) {
            throw new \moodle_exception('erro_modalidade_publicacao_fora_do_perfil', 'local_gestaoacademica');
        }
        $valores = self::normalizar_valores($modalidade, $dados['valores'] ?? []);
        $texto = self::renderizar($modalidade, $valores);
        // Modalidade de check-list **herdada da modalidade de aviso** (§11): o aviso
        // não a escolhe e o valor do cliente é ignorado. Os itens são copiados agora
        // (snapshot): editar a modalidade depois não muda o aviso. Na edição, só a
        // troca da modalidade de aviso troca a check-list (mantida a modalidade, o
        // snapshot com o que já foi marcado fica, inclusive nos avisos antigos).
        $id = (int) ($dados['id'] ?? 0);
        $atualchecklist = $id > 0
            ? $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $id], 'id, modalidadeid, informemodalidadeid')
            : null;
        $informemodalidadeid = $atualchecklist && (int) $atualchecklist->modalidadeid === $modalidadeid
            ? (int) $atualchecklist->informemodalidadeid
            : self::checklist_da_modalidade($modalidadeid);
        $checklist = $informemodalidadeid > 0
            ? tarefas::normalizar_checklist(informes::itens_da_modalidade($informemodalidadeid))
            : [];

        $agora = time();
        // Visibilidade no Avisos da Caixa: os perfis escolhidos na tela ficam no
        // post e são conferidos na leitura (`boletim()`), não na entrega — mudar a
        // seleção na edição passa a valer sem reentregar as caixas. Lista vazia =
        // todos os perfis.
        $perfis = self::normalizar_perfis($dados['perfis'] ?? null);
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0) {
            // Edição: os mesmos campos do formulário Novo (Título, modalidade, valores e
            // check-list) podem ser corrigidos. O fluxo já copiado não muda (snapshot, §11).
            $atual = $DB->get_record(
                enquetes::TABELA_ENQUETE,
                ['id' => $id, 'modalidade' => self::MODALIDADE],
                '*',
                MUST_EXIST
            );
            $registro = (object) [
                'id' => $id,
                'modalidadeid' => $modalidadeid,
                'tipoid' => (int) $modalidade['tipoid'],
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            $codigodigitado = trim((string) ($dados['title'] ?? ''));
            if ($codigodigitado !== '' && $codigodigitado !== (string) $atual->title) {
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigodigitado, $id);
                $registro->title = \core_text::substr($codigodigitado, 0, 80);
            }
            // Mesma modalidade de check-list: o snapshot (com o que já foi marcado) fica.
            if ($informemodalidadeid !== (int) $atual->informemodalidadeid) {
                $registro->informemodalidadeid = $informemodalidadeid;
                $registro->checklist = json_encode($checklist, JSON_UNESCAPED_UNICODE);
            }
            $transacao = $DB->start_delegated_transaction();
            try {
                $DB->update_record(enquetes::TABELA_ENQUETE, $registro);
                $post = $DB->get_record(self::TABELA_POST, ['publicacaoid' => $id], '*');
                if ($post) {
                    $post->modalidadeid = $modalidadeid;
                    $post->texto = $texto;
                    $post->valores = json_encode($valores, JSON_UNESCAPED_UNICODE);
                    $post->perfis = json_encode($perfis, JSON_UNESCAPED_UNICODE);
                    $post->timemodified = $agora;
                    $post->usermodified = $userid;
                    $DB->update_record(self::TABELA_POST, $post);
                } else {
                    $post = (object) [
                        'publicacaoid' => $id,
                        'modalidadeid' => $modalidadeid,
                        'texto' => $texto,
                        'valores' => json_encode($valores, JSON_UNESCAPED_UNICODE),
                        'timecreated' => $agora,
                        'timemodified' => $agora,
                        'usermodified' => $userid,
                    ];
                    $DB->insert_record(self::TABELA_POST, $post);
                }
                $transacao->allow_commit();
            } catch (\Throwable $e) {
                $transacao->rollback($e);
            }
            return $id;
        }
        $publicacao = new \stdClass();
        $publicacao->title = $modalidade['name'];
        $codigodigitado = trim((string) ($dados['title'] ?? ''));
        $publicacao->title = $codigodigitado !== ''
            ? $codigodigitado : comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_PUBLICACAO);
        comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $publicacao->title);
        // "Fora do fluxo" (§11) é só do formulário: aqui o fluxo é sempre o normal.
        $acompanhamento = tarefas::acompanhamento((int) $modalidade['tipoid'], self::MODALIDADE, $dados, $userid);
        $publicacao->tipoid = (int) $modalidade['tipoid'];
        $publicacao->modalidadeid = $modalidadeid;
        $publicacao->informemodalidadeid = $informemodalidadeid;
        $publicacao->checklist = json_encode($checklist, JSON_UNESCAPED_UNICODE);
        $publicacao->groupids = '[]';
        $publicacao->datainicio = 0;
        $publicacao->datafim = 0;
        $publicacao->anonima = 0;
        $publicacao->modalidade = self::MODALIDADE;
        $publicacao->arquivadaem = 0;
        $publicacao->arquivadapor = 0;
        $publicacao->timecreated = $agora;
        $publicacao->timemodified = $agora;
        $publicacao->usermodified = $userid;

        $transacao = $DB->start_delegated_transaction();
        try {
            $id = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, $publicacao);
            $post = new \stdClass();
            $post->publicacaoid = $id;
            $post->modalidadeid = $modalidadeid;
            $post->texto = $texto;
            $post->valores = json_encode($valores, JSON_UNESCAPED_UNICODE);
            $post->perfis = json_encode($perfis, JSON_UNESCAPED_UNICODE);
            $post->timecreated = $agora;
            $post->timemodified = $agora;
            $post->usermodified = $userid;
            $DB->insert_record(self::TABELA_POST, $post);

            tarefas::copiar_para_enquete((int) $modalidade['tipoid'], $id, $userid);
            caixas::entregar_etapa_inicial($id, $userid);
            tarefas::aplicar_acompanhamento($id, $acompanhamento, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
        return $id;
    }

    /**
     * Avisos do fluxo, com modalidade, tipo, texto e situação.
     *
     * A listagem é autorizada **registro a registro** (GA-04): a gestão vê todos;
     * os demais veem o que criaram, o que passou por uma etapa deles, o que está
     * na caixa deles e o aviso arquivado visível ao seu perfil — a mesma regra do
     * boletim. A capability de leitura sozinha não abre aviso de outro perfil.
     *
     * @param int $userid usuário da sessão (0 usa $USER)
     * @return array
     */
    public static function listar(int $userid = 0): array {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return [];
        }
        $registros = $DB->get_records(
            enquetes::TABELA_ENQUETE,
            ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC'
        );
        if (!$registros) {
            return [];
        }
        $modalidades = $DB->get_records_menu(self::TABELA_MODALIDADE, null, '', 'id, title');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $posts = $DB->get_records_list(
            self::TABELA_POST,
            'publicacaoid',
            array_keys($registros),
            '',
            'id, publicacaoid, texto, perfis'
        );
        $perfis = [];
        $textos = [];
        foreach ($posts as $post) {
            $textos[(int) $post->publicacaoid] = (string) $post->texto;
            $perfis[(int) $post->publicacaoid] = self::decode_perfis($post->perfis ?? null);
        }
        if (
            !\local_gestaoacademica\local\capabilities::can_for(
                \local_gestaoacademica\local\capabilities::MANAGE,
                $userid
            )
        ) {
            $registros = self::filtrar_visiveis($registros, $perfis, $userid);
            if (!$registros) {
                return [];
            }
        }
        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($item): int => (int) $item->id, $registros));
        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            $saida[] = [
                'id' => $id,
                'title' => (string) $registro->title,
                'name' => (string) $registro->title,
                'texto' => $textos[$id] ?? '',
                // Visibilidade escolhida no envio, para a lista de Cadastrados.
                'perfis' => $perfis[$id] ?? [],
                'modalidadeid' => (int) $registro->modalidadeid,
                'modalidadenome' => (string) ($modalidades[(int) $registro->modalidadeid] ?? ''),
                'tipoid' => (int) $registro->tipoid,
                'tipo' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
                // Check-list do snapshot: a lista de Cadastrados mostra o andamento
                // dos itens, como a lista de informes (§11).
                'informemodalidadeid' => (int) $registro->informemodalidadeid,
                'checklistmodalidadenome' => informes::nome_modalidade((int) $registro->informemodalidadeid),
                'checklist' => tarefas::checklist($id),
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Filtra os avisos que o usuário pode ver, sem consulta por linha.
     *
     * @param array $registros avisos de `_enquete`
     * @param array $perfisvisiveis publicacaoid => perfis do post
     * @param int $userid
     * @return array
     */
    private static function filtrar_visiveis(array $registros, array $perfisvisiveis, int $userid): array {
        global $DB;

        $permitidos = [];
        $etapas = $DB->get_fieldset_select(tarefas::TABELA_ETAPA, 'enqueteid', 'userid = ?', [$userid]);
        foreach ($etapas as $enqueteid) {
            $permitidos[(int) $enqueteid] = true;
        }
        // Só a caixa do **fluxo** autoriza: o Avisos entrega o post arquivado a
        // todos (`caixa = boletim`), e usar essa linha como permissão abria o
        // aviso de outro perfil na lista da gestão (GA-04).
        $sql = "SELECT p.publicacaoid
                  FROM {" . caixas::TABELA_CAIXA . "} c
                  JOIN {" . self::TABELA_POST . "} p ON p.id = c.origemid
                 WHERE c.userid = :userid AND c.origem = :origem AND c.caixa <> :boletim";
        foreach (
            $DB->get_fieldset_sql($sql, ['userid' => $userid,
                'origem' => caixas::ORIGEM_PUBLICACAO, 'boletim' => caixas::BOLETIM]) as $publicacaoid
        ) {
            $permitidos[(int) $publicacaoid] = true;
        }
        $perfisusuario = autorizacoes::perfis_do_usuario($userid);
        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            if ((int) $registro->usermodified === $userid || isset($permitidos[$id])) {
                $saida[$id] = $registro;
                continue;
            }
            // Aviso arquivado e visível ao perfil é acervo legítimo do usuário.
            $perfis = $perfisvisiveis[$id] ?? [];
            if ((int) $registro->arquivadaem > 0 && self::alcanca_perfis($perfis, $perfisusuario)) {
                $saida[$id] = $registro;
            }
        }
        return $saida;
    }

    /**
     * Indica se o usuário pode ver um aviso (lista, detalhe e CSV).
     *
     * @param int $publicacaoid
     * @param int $userid usuário da sessão (0 usa $USER)
     * @return bool
     */
    public static function pode_ver(int $publicacaoid, int $userid = 0): bool {
        global $DB, $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($publicacaoid <= 0 || $userid <= 0) {
            return false;
        }
        // Gestor e técnico acadêmico com o Aviso liberado na matriz veem todos.
        if (autorizacoes::gere_servico('publicacao', $userid)) {
            return true;
        }
        $registro = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $publicacaoid, 'modalidade' => self::MODALIDADE],
            'id, usermodified, arquivadaem',
            IGNORE_MISSING
        );
        if (!$registro) {
            return false;
        }
        if ((int) $registro->usermodified === $userid) {
            return true;
        }
        if ($DB->record_exists(tarefas::TABELA_ETAPA, ['enqueteid' => $publicacaoid, 'userid' => $userid])) {
            return true;
        }
        $post = self::post($publicacaoid);
        // O post do Avisos é entregue a todos (`boletim`): essa linha não é
        // permissão de leitura do aviso — a visibilidade dele é por perfil
        // (GA-04). Só a caixa do fluxo autoriza.
        if (
            $post && $DB->record_exists_select(
                caixas::TABELA_CAIXA,
                'userid = ? AND origem = ? AND origemid = ? AND caixa <> ?',
                [$userid, caixas::ORIGEM_PUBLICACAO, (int) $post->id, caixas::BOLETIM]
            )
        ) {
            return true;
        }
        if ((int) $registro->arquivadaem > 0) {
            $perfis = self::perfis_do_post($publicacaoid);
            return self::alcanca_perfis($perfis, autorizacoes::perfis_do_usuario($userid));
        }
        return false;
    }

    /**
     * Aviso completo, com modalidade, post, campos e valores.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        $registro = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $id, 'modalidade' => self::MODALIDADE],
            '*',
            MUST_EXIST
        );
        $modalidade = self::detalhar_modalidade((int) $registro->modalidadeid);
        return [
            'id' => (int) $registro->id,
            'title' => (string) $registro->title,
            'name' => (string) $registro->title,
            'modalidadeid' => (int) $registro->modalidadeid,
            'modalidadenome' => $modalidade['name'],
            'modalidadecode' => $modalidade['title'],
            'tipoid' => (int) $registro->tipoid,
            'arquivado' => (int) $registro->arquivadaem > 0,
            'arquivadaem' => (int) $registro->arquivadaem,
            'timecreated' => (int) $registro->timecreated,
            'texto' => self::texto($id),
            'valores' => self::valores($id),
            'campos' => self::campos($id),
            'perfis' => self::perfis_do_post($id),
            // Check-list do snapshot (modalidade do informe) e o nome da modalidade, para
            // o detalhe somente leitura e as telas do fluxo (§11).
            'informemodalidadeid' => (int) $registro->informemodalidadeid,
            'checklistmodalidadenome' => informes::nome_modalidade((int) $registro->informemodalidadeid),
            'checklist' => tarefas::checklist($id),
        ];
    }

    /**
     * Avisos do usuário: posts entregues na caixa dele depois do arquivamento.
     *
     * A entrega é feita por linhas em `_caixa` (`caixa = boletim`,
     * `origem = publicacao`, `origemid = post`), a mesma caixa do fluxo.
     *
     * @param int $userid
     * @param int $limite máximo de posts; 0 devolve todos, para a exportação
     * @return array
     */
    public static function boletim(int $userid, int $limite = 20): array {
        global $DB;
        // Visibilidade: o post escolhido para um ou mais perfis do plugin só aparece
        // no Avisos de quem tem ao menos um deles (perfis acumulam); vazio é todos.
        // A lista é JSON, então o filtro é em PHP (o projeto não usa funções de JSON
        // no SQL); o limite é aplicado depois, para a página nunca ficar incompleta.
        $perfisusuario = autorizacoes::perfis_do_usuario($userid);
        $sql = "SELECT p.id, p.publicacaoid, p.texto, p.valores, p.modalidadeid, p.perfis,
                       m.title AS modalidadenome, t.title AS tiponome, e.arquivadaem
                  FROM {" . caixas::TABELA_CAIXA . "} c
                  JOIN {" . self::TABELA_POST . "} p ON p.id = c.origemid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = p.publicacaoid
                  JOIN {" . enquetes::TABELA_TIPO . "} t ON t.id = e.tipoid
                  JOIN {" . self::TABELA_MODALIDADE . "} m ON m.id = p.modalidadeid
                 WHERE c.userid = :userid
                   AND c.caixa = :caixa
                   AND c.origem = :origem
                   AND e.arquivadaem > 0
              ORDER BY e.arquivadaem DESC, p.id DESC";
        $registros = [];
        foreach (
            $DB->get_records_sql($sql, [
            'userid' => $userid,
            'caixa' => caixas::BOLETIM,
            'origem' => caixas::ORIGEM_PUBLICACAO,
            ]) as $registro
        ) {
            $perfis = self::decode_perfis($registro->perfis ?? null);
            if (!self::alcanca_perfis($perfis, $perfisusuario)) {
                continue;
            }
            $registros[] = $registro;
        }
        if ($limite > 0) {
            $registros = array_slice($registros, 0, $limite);
        }

        // Aviso novo é o post do Avisos que ainda não tem marca de visto do usuário.
        $postids = array_map(static fn(\stdClass $registro): int => (int) $registro->id, $registros);
        $vistos = self::postids_vistos($postids, $userid);

        $saida = [];
        foreach ($registros as $registro) {
            $valores = json_decode((string) $registro->valores, true);
            $saida[] = [
                'id' => (int) $registro->id,
                'novo' => !isset($vistos[(int) $registro->id]),
                'publicacaoid' => (int) $registro->publicacaoid,
                'title' => (string) $registro->title,
                'name' => (string) $registro->modalidadenome,
                'modalidadenome' => (string) $registro->modalidadenome,
                'tiponome' => (string) $registro->tiponome,
                'texto' => (string) $registro->texto,
                'valores' => is_array($valores) ? $valores : [],
                'perfis' => self::decode_perfis($registro->perfis ?? null),
                'arquivadaem' => (int) $registro->arquivadaem,
            ];
        }
        return $saida;
    }

    /**
     * Perfil válido a partir do valor; vazio quando não é conhecido.
     *
     * O CSV aceita o valor dos perfis do plugin (`gestor`, `docente`, `tecnico`,
     * `pedagogo`, `psicopedagogo`, `gestor_academico`, `discente`), separado por `|`.
     * O valor antigo `comum` continua aceito e vale como discente, para a
     * visibilidade já gravada nos avisos não se perder na leitura.
     *
     * @param string $valor
     * @return string
     */
    public static function perfil_valido(string $valor): string {
        $valor = mb_strtolower(trim($valor));
        if ($valor === 'comum') {
            $valor = self::PERFIL_DISCENTE;
        }
        return in_array($valor, self::PERFIS, true) ? $valor : '';
    }

    /**
     * Normaliza a seleção de perfis do aviso.
     *
     * Aceita a lista da tela e a célula do CSV separada por `|`; descarta valor
     * desconhecido e repetição. Lista vazia significa todos os perfis.
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizar_perfis($valor): array {
        if (is_string($valor)) {
            $valor = explode('|', $valor);
        }
        if (!is_array($valor)) {
            return [];
        }
        $saida = [];
        foreach ($valor as $item) {
            $perfil = self::perfil_valido((string) $item);
            if ($perfil !== '' && !in_array($perfil, $saida, true)) {
                $saida[] = $perfil;
            }
        }
        return $saida;
    }

    /**
     * Lista de perfis gravada no post (JSON em coluna de texto).
     *
     * @param mixed $valor
     * @return string[]
     */
    private static function decode_perfis($valor): array {
        if (is_array($valor)) {
            return self::normalizar_perfis($valor);
        }
        $lista = json_decode((string) $valor, true);
        return self::normalizar_perfis(is_array($lista) ? $lista : []);
    }

    /**
     * O aviso marcado para estes perfis alcança o usuário?
     *
     * Os perfis do plugin **acumulam** (§15): basta o usuário ter um dos perfis
     * marcados. Lista vazia = todos os perfis.
     *
     * @param string[] $perfisaviso perfis marcados no aviso
     * @param string[] $perfisusuario perfis do usuário (`autorizacoes::perfis_do_usuario()`)
     * @return bool
     */
    public static function alcanca_perfis(array $perfisaviso, array $perfisusuario): bool {
        return !$perfisaviso || (bool) array_intersect($perfisaviso, $perfisusuario);
    }

    /**
     * Perfil do usuário no plugin, na mesma regra das telas (§15).
     *
     * Gestor = administrador ou capability de escrita; docente = designação em
     * vigor; discente = turma vinculada a um curso. É o critério do filtro do Avisos da Caixa.
     *
     * @param int $userid
     * @return string
     */
    public static function perfil_do_usuario(int $userid): string {
        // Uma regra só de perfil no plugin: a de `autorizacoes` (§15). O filtro
        // do Avisos usa todos os perfis do usuário (`alcanca_perfis()`).
        return autorizacoes::perfil_do_usuario($userid);
    }

    /**
     * Perfis de visibilidade gravados no post.
     *
     * @param int $publicacaoid
     * @return string[]
     */
    private static function perfis_do_post(int $publicacaoid): array {
        $post = self::post($publicacaoid);
        return self::decode_perfis($post->perfis ?? null);
    }

    /**
     * Posts (dentre os informados) que **este** usuário já marcou como vistos.
     *
     * A marca de visto é por usuário (índice único `postid, userid`): filtrar só
     * pelo post fazia a leitura de um usuário apagar o selo "Novo" de todos os
     * outros, e o `marcar_avisos_vistos()` deixava de gravar a marca deles.
     *
     * @param int[] $postids
     * @param int $userid
     * @return array postid => registro (só a chave importa)
     */
    private static function postids_vistos(array $postids, int $userid): array {
        global $DB;
        if (!$postids || $userid <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($postids, SQL_PARAMS_NAMED, 'pv');
        $params['userid'] = $userid;
        return $DB->get_records_select(self::TABELA_AVISO_VISTO, "userid = :userid AND postid $insql", $params, '', 'postid');
    }

    /**
     * Marca como vistos todos os avisos que o usuário tem hoje no Avisos.
     *
     * É chamado pela tela logo depois de exibir a lista: o selo "Novo" aparece
     * nesta exibição e some na próxima carga. Só grava o que ainda não tem marca,
     * então repetir a chamada não duplica linhas.
     *
     * @param int $userid usuário da sessão
     * @return int quantidade de avisos marcados agora
     */
    public static function marcar_avisos_vistos(int $userid): int {
        global $DB;
        if ($userid <= 0) {
            return 0;
        }
        $sql = "SELECT p.id
                  FROM {" . caixas::TABELA_CAIXA . "} c
                  JOIN {" . self::TABELA_POST . "} p ON p.id = c.origemid
                 WHERE c.userid = :userid
                   AND c.caixa = :caixa
                   AND c.origem = :origem";
        $postids = $DB->get_fieldset_sql($sql, [
            'userid' => $userid,
            'caixa' => caixas::BOLETIM,
            'origem' => caixas::ORIGEM_PUBLICACAO,
        ]);
        if (!$postids) {
            return 0;
        }
        $vistos = self::postids_vistos($postids, $userid);
        $agora = time();
        $novos = [];
        foreach ($postids as $postid) {
            if (isset($vistos[(int) $postid])) {
                continue;
            }
            $novos[] = (object) [
                'postid' => (int) $postid,
                'userid' => $userid,
                'timecreated' => $agora,
            ];
        }
        if ($novos) {
            $DB->insert_records(self::TABELA_AVISO_VISTO, $novos);
        }
        return count($novos);
    }

    /**
     * CSV do Avisos do usuário: todas os avisos arquivados que ele recebeu.
     *
     * O Avisos não é etapa de cadastro (não está em `csv::ENTIDADES`), mas a
     * exportação sai no mesmo formato das demais: cabeçalho, ponto e vírgula e
     * BOM, pela serialização única de `csv::montar()` (§16).
     *
     * @param int $userid
     * @return string CSV com BOM
     */
    public static function boletim_csv(int $userid): string {
        $linhas = [];
        foreach (self::boletim($userid, 0) as $post) {
            $linhas[] = [
                $post['title'],
                $post['modalidadenome'],
                $post['tiponome'],
                (int) $post['arquivadaem'] > 0 ? date('d/m/Y', (int) $post['arquivadaem']) : '',
                $post['texto'],
            ];
        }
        return csv::montar(['codigo', 'modalidade', 'tipo', 'publicadoem', 'texto'], $linhas);
    }

    /**
     * Entrega o post arquivado nos Avisos de todos os usuários, pela caixa.
     *
     * @param int $publicacaoid
     * @param int $feitopor
     * @return int total de caixas criadas
     */
    public static function entregar_boletim(int $publicacaoid, int $feitopor): int {
        global $DB, $CFG;
        $registro = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $publicacaoid],
            'id, modalidade, arquivadaem',
            MUST_EXIST
        );
        if ((string) $registro->modalidade !== self::MODALIDADE || (int) $registro->arquivadaem <= 0) {
            return 0;
        }
        $post = $DB->get_record(self::TABELA_POST, ['publicacaoid' => $publicacaoid], 'id', MUST_EXIST);
        // Arquivar é uma vez só; a checagem evita duplicar a entrega se o fluxo
        // for reprocessado e mantém a operação idempotente.
        if (
            $DB->record_exists(caixas::TABELA_CAIXA, [
            'enqueteid' => $publicacaoid,
            'caixa' => caixas::BOLETIM,
            ])
        ) {
            return 0;
        }

        $userids = $DB->get_fieldset_select(
            'user',
            'id',
            'deleted = 0 AND id <> :guest',
            ['guest' => (int) $CFG->siteguest]
        );
        $agora = time();
        $criadas = 0;
        // Em lotes: um INSERT por grupo de 500 evita estourar parâmetros em sites grandes.
        foreach (array_chunk($userids, 500) as $lote) {
            $registros = [];
            foreach ($lote as $uid) {
                $registros[] = (object) [
                    'enqueteid' => $publicacaoid,
                    'userid' => (int) $uid,
                    'caixa' => caixas::BOLETIM,
                    'origem' => caixas::ORIGEM_PUBLICACAO,
                    'origemid' => (int) $post->id,
                    'timecreated' => $agora,
                    'timemodified' => $agora,
                ];
            }
            $DB->insert_records(caixas::TABELA_CAIXA, $registros);
            $criadas += count($registros);
        }
        return $criadas;
    }

    /**
     * Posts com a modalidade e os valores já decodificados.
     *
     * As modalidades são buscados uma vez por post e memorizados: os posts de um
     * mesma modalidade compartilham os slots (e a consulta ao menu de tipos).
     *
     * @return array<int, array{post: \stdClass, modalidade: array, valores: array}>
     */
    private static function posts_com_valores(): array {
        global $DB;
        $posts = $DB->get_records(self::TABELA_POST, null, 'id ASC');
        if (!$posts) {
            return [];
        }
        $saida = [];
        $modalidades = [];
        foreach ($posts as $post) {
            $modalidadeid = (int) $post->modalidadeid;
            if (!array_key_exists($modalidadeid, $modalidades)) {
                try {
                    $modalidades[$modalidadeid] = self::detalhar_modalidade($modalidadeid);
                } catch (\moodle_exception $e) {
                    // Post órfão (modalidade removido): não há slots para interpretar.
                    $modalidades[$modalidadeid] = null;
                }
            }
            $valores = json_decode((string) $post->valores, true);
            if ($modalidades[$modalidadeid] === null || !is_array($valores)) {
                continue;
            }
            $saida[] = ['post' => $post, 'modalidade' => $modalidades[$modalidadeid], 'valores' => $valores];
        }
        return $saida;
    }

    /**
     * Remove as linhas em que o usuário aparece nos valores de um post.
     *
     * A linha é a **posição** nas listas do post: removê-la de todas as listas
     * mantém o pareamento de usuário, ocupação e unidade das linhas restantes. O
     * texto é renderizado de novo (e zerado quando não sobra linha), porque ele
     * carrega o nome da pessoa — deixar o texto antigo guardaria o dado pessoal
     * que a exclusão precisa apagar (§16).
     *
     * @param array{post: \stdClass, modalidade: array, valores: array} $item
     * @param int|null $userid usuário; null remove todas as linhas com usuário
     * @return bool se o post mudou
     */
    private static function limpar_post(array $item, ?int $userid): bool {
        global $DB;
        $modalidade = $item['modalidade'];
        $valores = $item['valores'];
        $tokens = [self::USUARIOS => [], self::OCUPACOES => [], self::ACOES => [], self::UNIDADES => []];
        foreach ($modalidade['slots'] as $slot) {
            if (isset($tokens[$slot['tipo']])) {
                $tokens[$slot['tipo']][] = $slot['token'];
            }
        }
        if (!$tokens[self::USUARIOS]) {
            return false;
        }

        $indices = [];
        foreach ($tokens[self::USUARIOS] as $token) {
            foreach (comum::ids_lista($valores[$token] ?? []) as $indice => $id) {
                if ($userid === null || $id === $userid) {
                    $indices[$indice] = true;
                }
            }
        }
        if (!$indices) {
            return false;
        }

        foreach (array_keys($tokens) as $tipo) {
            foreach ($tokens[$tipo] as $token) {
                $novos = [];
                foreach (comum::ids_lista($valores[$token] ?? []) as $indice => $id) {
                    if (!isset($indices[$indice])) {
                        $novos[] = $id;
                    }
                }
                $valores[$token] = $novos;
            }
        }

        $restantes = 0;
        foreach ($tokens[self::USUARIOS] as $token) {
            $restantes = max($restantes, count(comum::ids_lista($valores[$token] ?? [])));
        }
        $DB->update_record(self::TABELA_POST, (object) [
            'id' => (int) $item['post']->id,
            'texto' => $restantes > 0 ? self::renderizar($modalidade, $valores) : '',
            'valores' => json_encode($valores, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
        return true;
    }

    /**
     * Remove as linhas com o usuário de todas os avisos (§16).
     *
     * @param int $userid usuário excluído
     * @return int avisos alterados
     */
    public static function remover_usuario(int $userid): int {
        $alteradas = 0;
        foreach (self::posts_com_valores() as $item) {
            if (self::limpar_post($item, $userid)) {
                $alteradas++;
            }
        }
        return $alteradas;
    }

    /**
     * Remove todas as linhas com usuário — exclusão em massa de dados pessoais.
     *
     * @return int avisos alterados
     */
    public static function remover_usuarios(): int {
        $alteradas = 0;
        foreach (self::posts_com_valores() as $item) {
            if (self::limpar_post($item, null)) {
                $alteradas++;
            }
        }
        return $alteradas;
    }

    /**
     * O usuário é citado em algumo aviso?
     *
     * @param int $userid usuário
     * @return bool
     */
    public static function usuario_citado(int $userid): bool {
        return in_array($userid, self::usuarios_citados(), true);
    }

    /**
     * Ids de usuários citados nos avisos, para o provider de privacidade.
     *
     * @return int[]
     */
    public static function usuarios_citados(): array {
        $ids = [];
        foreach (self::posts_com_valores() as $item) {
            foreach ($item['modalidade']['slots'] as $slot) {
                if ($slot['tipo'] === self::USUARIOS) {
                    $ids = array_merge($ids, comum::ids_lista($item['valores'][$slot['token']] ?? []));
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Avisos que citam o usuário, para a exportação de privacidade.
     *
     * Só a identificação do aviso e o texto publicado: os ids de terceiros
     * citados nas mesmas linhas não são exportados.
     *
     * @param int $userid usuário
     * @return array<int, array{code: string, texto: string, timecreated: int}>
     */
    public static function publicacoes_do_usuario(int $userid): array {
        global $DB;
        $saida = [];
        foreach (self::posts_com_valores() as $item) {
            $cita = false;
            foreach ($item['modalidade']['slots'] as $slot) {
                if (
                    $slot['tipo'] === self::USUARIOS
                        && in_array($userid, comum::ids_lista($item['valores'][$slot['token']] ?? []), true)
                ) {
                    $cita = true;
                    break;
                }
            }
            if (!$cita) {
                continue;
            }
            $code = (string) $DB->get_field(
                enquetes::TABELA_ENQUETE,
                'title',
                ['id' => (int) $item['post']->publicacaoid]
            );
            $saida[] = [
                'title' => $code,
                'texto' => (string) $item['post']->texto,
                'timecreated' => (int) $item['post']->timecreated,
            ];
        }
        return $saida;
    }

    /**
     * Apaga o post do aviso e as marcas de "visto" do card Avisos.
     *
     * As marcas (`_aviso_visto`) apontam para o post, não para o aviso: sem esta
     * limpeza, excluir o aviso deixava as linhas órfãs. É a rotina única dos dois
     * caminhos de exclusão (`excluir()` e a satélite de `enquetes::excluir()`).
     *
     * @param int $publicacaoid
     */
    public static function remover_post(int $publicacaoid): void {
        global $DB;
        $postids = $DB->get_fieldset_select(self::TABELA_POST, 'id', 'publicacaoid = ?', [$publicacaoid]);
        if ($postids) {
            $DB->delete_records_list(self::TABELA_AVISO_VISTO, 'postid', $postids);
        }
        $DB->delete_records(self::TABELA_POST, ['publicacaoid' => $publicacaoid]);
    }

    /**
     * Exclui umo aviso com o post e o rastro do fluxo.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        $id = (int) $id;
        if (!$DB->record_exists(enquetes::TABELA_ENQUETE, ['id' => $id, 'modalidade' => self::MODALIDADE])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            self::remover_post($id);
            enquetes::excluir('enquete', $id);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
        }
    }
}
