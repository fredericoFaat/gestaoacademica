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
 * Rotinas comuns dos serviços do plugin (AGENTS.md §16).
 *
 * Código automático, listas de ids em JSON e validação de referências eram
 * copiados em cada serviço. A implementação única fica aqui: os serviços
 * delegam e nenhuma regra (numeração, normalização, unicidade) é duplicada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class comum {
    /** Peso máximo de uma relação nos cadastros de pesos (configuração cognitiva e perfil social). */
    public const PESO_MAXIMO = 100.0;

    /**
     * Próximo código automático: prefixo + 4 dígitos crescentes.
     *
     * @param string $tabela tabela com a coluna `code`
     * @param string $prefixo prefixo do código (Modalidade_de_curso_, Curso_, Currículo_...)
     * @return string
     */
    public static function proximo_codigo(string $tabela, string $prefixo): string {
        global $DB;
        $codigos = $DB->get_fieldset_select($tabela, 'title', $DB->sql_like('title', ':p'), ['p' => $prefixo . '%']);
        $maior = 0;
        foreach ($codigos as $codigo) {
            $maior = max($maior, (int) substr((string) $codigo, strlen($prefixo)));
        }
        return $prefixo . str_pad((string) ($maior + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Data curta `dd/mm/aaaa` dos Títulos automáticos (enquete e lista de presença).
     *
     * `userdate('%d/%m/%Y')` não preenche o zero à esquerda do dia no Moodle (sai
     * `2/11/2026`), e o Título automático é um rótulo que precisa do formato
     * `dd/mm/aaaa`. A data continua no fuso do site, porque o timestamp vem de
     * `make_timestamp()`/`data_timestamp()`.
     *
     * @param int $timestamp
     * @return string
     */
    public static function data_titulo(int $timestamp): string {
        $dia = str_pad(trim(userdate($timestamp, '%d')), 2, '0', STR_PAD_LEFT);
        $mes = str_pad(trim(userdate($timestamp, '%m')), 2, '0', STR_PAD_LEFT);
        return $dia . '/' . $mes . '/' . userdate($timestamp, '%Y');
    }

    /**
     * Decodifica uma lista de ids vinda de JSON ou array.
     *
     * Remove valores inválidos (0, negativos, texto) e duplicatas, mantendo a
     * ordem escolhida na tela.
     *
     * @param mixed $valor
     * @return int[]
     */
    public static function ids_array($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        return array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));
    }

    /**
     * Decodifica uma lista de ids **sem** remover repetições, na ordem recebida.
     *
     * `ids_array()` deduplica porque a maioria das colunas JSON é um conjunto de
     * escolhas do multiselect. No aviso, porém, a lista é pareada por índice
     * com as demais listas (uma linha da frase por posição): duas linhas podem
     * citar a mesma ocupação ou a mesma unidade, então a posição — não o valor — é a
     * chave. Usar `ids_array()` ali apagaria a segunda linha ou desalinharia o
     * pareamento.
     *
     * @param mixed $valor array ou JSON de ids
     * @return int[] ids válidos, na ordem original, com repetições
     */
    public static function ids_lista($valor): array {
        $ids = is_array($valor) ? $valor : (json_decode((string) $valor, true) ?: []);
        $ids = array_map('intval', is_array($ids) ? $ids : []);
        return array_values(array_filter($ids, static fn(int $id): bool => $id > 0));
    }

    /**
     * Normaliza uma lista de ids para JSON, no mesmo critério de `ids_array()`.
     *
     * @param mixed $lista
     * @return string
     */
    public static function ids_json($lista): string {
        return (string) json_encode(self::ids_array($lista));
    }

    /**
     * Valida e normaliza uma lista de relações com peso (`[{campo, peso}]`).
     *
     * Regra única dos cadastros que medem relações por peso — a configuração
     * cognitiva (`funcoes`) e o perfil social (`caracteristicas`) tinham o
     * mesmo laço copiado. Peso vazio vale 1, aceita vírgula decimal, exige o
     * mínimo de itens, recusa repetição, peso fora da faixa (mais de duas
     * casas) e registro inexistente. O registro **arquivado** só fica quando já
     * estava na lista (`$anteriores`).
     *
     * @param mixed $lista itens `[campo => id, peso => valor]`
     * @param int[] $anteriores ids já gravados (o arquivado pode ficar)
     * @param string $campo chave do id dentro de cada item
     * @param string $tabela tabela em que o id precisa existir
     * @param int $minimo quantidade minima de itens
     * @param array $erros chaves `lista`, `invalida`, `repetida`, `peso` e `arquivada`
     * @return array<int, array<string, int|float>>
     */
    public static function normalizar_pesos(
        $lista,
        array $anteriores,
        string $campo,
        string $tabela,
        int $minimo,
        array $erros
    ): array {
        global $DB;
        if (!is_array($lista)) {
            throw new \moodle_exception($erros['lista'], 'local_gestaoacademica');
        }
        $saida = [];
        foreach ($lista as $item) {
            $item = (array) $item;
            $id = (int) ($item[$campo] ?? 0);
            $texto = str_replace(',', '.', trim((string) ($item['peso'] ?? '')));
            $peso = $texto === '' ? 1.0 : (is_numeric($texto) ? (float) $texto : -1.0);
            if ($id <= 0) {
                throw new \moodle_exception($erros['invalida'], 'local_gestaoacademica');
            }
            if ($peso <= 0 || $peso > self::PESO_MAXIMO || abs(round($peso, 2) - $peso) > 1e-9) {
                throw new \moodle_exception($erros['peso'], 'local_gestaoacademica');
            }
            if (isset($saida[$id])) {
                throw new \moodle_exception($erros['repetida'], 'local_gestaoacademica');
            }
            $saida[$id] = [$campo => $id, 'peso' => round($peso, 2)];
        }
        if (count($saida) < $minimo) {
            throw new \moodle_exception($erros['lista'], 'local_gestaoacademica');
        }
        $existentes = $DB->get_records_list($tabela, 'id', array_keys($saida), '', 'id, arquivado');
        $anteriores = array_map('intval', $anteriores);
        foreach (array_keys($saida) as $id) {
            if (!isset($existentes[$id])) {
                throw new \moodle_exception($erros['invalida'], 'local_gestaoacademica');
            }
            if (!empty($existentes[$id]->arquivado) && !in_array($id, $anteriores, true)) {
                throw new \moodle_exception($erros['arquivada'], 'local_gestaoacademica');
            }
        }
        return array_values($saida);
    }

    /**
     * Lê o JSON gravado de uma lista de relações com peso.
     *
     * @param string $json
     * @param string $campo chave do id dentro de cada item
     * @return array<int, array<string, int|float>>
     */
    public static function decodificar_pesos(string $json, string $campo): array {
        $saida = [];
        foreach (json_decode($json, true) ?: [] as $item) {
            if (is_array($item) && (int) ($item[$campo] ?? 0) > 0) {
                $saida[] = [$campo => (int) $item[$campo], 'peso' => (float) ($item['peso'] ?? 1)];
            }
        }
        return $saida;
    }

    /**
     * Retira um id excluído de todas as listas de peso de uma coluna.
     *
     * @param string $tabela
     * @param string $coluna coluna JSON com a lista
     * @param string $campo chave do id dentro de cada item
     * @param int $id
     */
    public static function remover_da_lista_pesos(string $tabela, string $coluna, string $campo, int $id): void {
        global $DB;
        if ($id <= 0) {
            return;
        }
        $registros = $DB->get_records($tabela, null, '', 'id, ' . $coluna);
        foreach ($registros as $registro) {
            $lista = self::decodificar_pesos((string) ($registro->{$coluna} ?? ''), $campo);
            $restantes = array_values(array_filter($lista, static fn(array $item): bool => (int) $item[$campo] !== $id));
            if (count($restantes) !== count($lista)) {
                $DB->set_field($tabela, $coluna, json_encode($restantes), ['id' => $registro->id]);
            }
        }
    }

    /**
     * Nomes na ordem dos ids gravados, sem os ids removidos.
     *
     * Era o mesmo `nomes()` copiado em cinco serviços: o mapa de opções pode
     * guardar o nome direto (id => nome) ou o registro (id => ['name' => ...]).
     *
     * @param int[] $ids
     * @param array $mapa id => nome ou id => registro
     * @param string $chave '' quando o mapa guarda o nome; 'name' quando guarda o registro
     * @return string[]
     */
    public static function nomes(array $ids, array $mapa, string $chave = ''): array {
        return array_values(array_filter(array_map(
            static function (int $id) use ($mapa, $chave): ?string {
                $valor = $mapa[$id] ?? null;
                if ($valor === null) {
                    return null;
                }
                if ($chave === '') {
                    return (string) $valor;
                }
                return isset($valor[$chave]) ? (string) $valor[$chave] : null;
            },
            $ids
        )));
    }

    /**
     * Converte uma data `dd/mm/aaaa` ou `aaaa-mm-dd` em timestamp.
     *
     * Era o mesmo bloco copiado na enquete e no currículo. A data inválida é
     * recusada com `erro_data_invalida`; quem tem mensagem própria para a data
     * vazia (o currículo exige a data de início) testa o vazio antes de chamar.
     *
     * @param string $data
     * @param bool $fimdodia encerramento até 23:59:59, como na janela da enquete
     * @return int
     */
    public static function data_timestamp(string $data, bool $fimdodia = false): int {
        $timestamp = self::data_timestamp_ou_nulo($data, $fimdodia);
        if ($timestamp === null) {
            throw new \moodle_exception('erro_data_invalida', 'local_gestaoacademica');
        }
        return $timestamp;
    }

    /**
     * Converte uma data `dd/mm/aaaa` ou `aaaa-mm-dd` em timestamp, ou `null`.
     *
     * É a conversão de `data_timestamp()` para quem trata a data inválida em vez
     * de recusar a gravação: o calendário da programação ignora o dia inválido e
     * o slot de data do aviso aceita as duas formas (§16).
     *
     * @param string $data
     * @param bool $fimdodia encerramento até 23:59:59, como na janela da enquete
     * @return int|null
     */
    public static function data_timestamp_ou_nulo(string $data, bool $fimdodia = false): ?int {
        $texto = trim($data);
        if (
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)
                && !preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $m)
        ) {
            return null;
        }
        [$ano, $mes, $dia] = strlen($m[1]) === 4
            ? [(int) $m[1], (int) $m[2], (int) $m[3]]
            : [(int) $m[3], (int) $m[2], (int) $m[1]];
        if (!checkdate($mes, $dia, $ano)) {
            return null;
        }
        return $fimdodia ? make_timestamp($ano, $mes, $dia, 23, 59, 59) : make_timestamp($ano, $mes, $dia);
    }

    /**
     * Remove um id das listas JSON de uma coluna, preservando os demais.
     *
     * Era o mesmo laço copiado em cada serviço que faz cascata: decodifica a
     * lista, filtra o id excluído, reencoda e só grava quando algo mudou. A
     * implementação única evita que uma cascata esqueça a ordenação/timemodified
     * ou grave a coluna sem necessidade.
     *
     * @param string $tabela tabela dona da coluna
     * @param string $campo coluna com a lista JSON de ids
     * @param int $id id a remover (<= 0 não altera nada)
     * @param int $userid quem executa a cascata; > 0 grava timemodified/usermodified
     * @return int total de registros alterados
     */
    public static function remover_id_json(string $tabela, string $campo, int $id, int $userid = 0): int {
        return $id > 0 ? self::remover_ids_json($tabela, $campo, [$id], $userid) : 0;
    }

    /**
     * Remove vários ids das listas JSON de uma coluna, em uma consulta.
     *
     * É a mesma rotina de `remover_id_json()`, usada quando a exclusão alcança
     * mais de um id de uma vez (as unidades que saíram do currículo, por
     * exemplo) e com o filtro opcional das linhas alcançadas.
     *
     * @param string $tabela tabela dona da coluna
     * @param string $campo coluna com a lista JSON de ids
     * @param int[] $ids ids a remover
     * @param int $userid quem executa a cascata; > 0 grava timemodified/usermodified
     * @param array|null $condicoes filtro das linhas alcançadas (null = todas)
     * @return int total de registros alterados
     */
    public static function remover_ids_json(
        string $tabela,
        string $campo,
        array $ids,
        int $userid = 0,
        ?array $condicoes = null
    ): int {
        global $DB;
        $ids = self::ids_array($ids);
        if (!$ids) {
            return 0;
        }
        $alterados = 0;
        foreach ($DB->get_records($tabela, $condicoes, 'id', 'id, ' . $campo) as $registro) {
            $atuais = self::ids_array($registro->{$campo});
            $novos = array_values(array_filter($atuais, static fn(int $valor): bool => !in_array($valor, $ids, true)));
            if (count($novos) === count($atuais)) {
                continue;
            }
            if ($userid > 0) {
                $DB->update_record($tabela, (object) [
                    'id' => (int) $registro->id,
                    $campo => json_encode($novos),
                    'timemodified' => time(),
                    'usermodified' => $userid,
                ]);
            } else {
                $DB->set_field($tabela, $campo, json_encode($novos), ['id' => $registro->id]);
            }
            $alterados++;
        }
        return $alterados;
    }

    /**
     * Garante que o código não pertence a outro registro da tabela.
     *
     * @param string $tabela
     * @param string $codigo
     * @param int $id id do próprio registro (0 no cadastro novo)
     */
    public static function garantir_codigo_unico(string $tabela, string $codigo, int $id = 0): void {
        global $DB;
        $duplicado = $DB->get_record($tabela, ['title' => $codigo], 'id');
        if ($duplicado && (int) $duplicado->id !== $id) {
            throw new \moodle_exception('erro_codigo_duplicado', 'local_gestaoacademica');
        }
    }

    /**
     * Tabela da etapa de um serviço, a partir do mapa declarado por ele.
     *
     * Cada serviço declara `MAPA` (campo => [tabela, prefixo]) e delega a
     * validação para cá: a mesma cadeia de `if` (e a mesma mensagem de erro)
     * estava copiada em sete serviços (AGENTS.md §16).
     *
     * @param array<string, array{0: string, 1: ?string}> $mapa campo => [tabela, prefixo]
     * @param string $campo
     * @return string
     */
    public static function tabela_do_campo(array $mapa, string $campo): string {
        if (!isset($mapa[$campo])) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        return $mapa[$campo][0];
    }

    /**
     * Prefixo do código automático da etapa de um serviço.
     *
     * O prefixo é `null` na etapa sem código automático (o vínculo, por
     * exemplo): pedir o código dela é erro, não string vazia.
     *
     * @param array<string, array{0: string, 1: ?string}> $mapa campo => [tabela, prefixo]
     * @param string $campo
     * @return string
     */
    public static function prefixo_do_campo(array $mapa, string $campo): string {
        if (!isset($mapa[$campo]) || $mapa[$campo][1] === null) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
        return $mapa[$campo][1];
    }

    /**
     * Prepara o registro de um cadastro simples: valida nome, confere o id na
     * edição, resolve o código e aplica os campos comuns.
     *
     * Era o mesmo `salvar_registro()` copiado em vários serviços. A regra fica
     * aqui em um só lugar: na edição o código já gravado é preservado e a
     * numeração não avança (§6); no cadastro novo o código vem do servidor
     * quando há prefixo e do cliente quando a entidade é importável por CSV (a
     * importação precisa dele). Quem grava de forma própria (grupos, tipos do
     * fluxo) usa este método e acrescenta os campos extras antes de escrever.
     *
     * @param string $tabela
     * @param array $dados name, title, id
     * @param int $userid
     * @param string $prefixo prefixo do código automático; '' aceita o código do cliente
     * @param array $opcoes 'codigo_do_cliente_na_edicao' => bool (aceita o código do
     *                      payload também na edição), 'validar_codigo' => bool
     *                      (false deixa o teste de código duplicado para o chamador)
     * @return array{0: \stdClass, 1: int} registro sem id e o id da edição (0 no cadastro novo)
     */
    public static function registro_cadastro(
        string $tabela,
        array $dados,
        int $userid,
        string $prefixo = '',
        array $opcoes = []
    ): array {
        global $DB;

        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0 && !$DB->record_exists($tabela, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        // O campo Título é editável em todos os cadastros (§6): o código digitado
        // vale na criação e na edição. Sem ele, vale a regra antiga — gera no
        // cadastro novo e preserva o gravado na edição.
        $codigodocliente = trim((string) ($dados['title'] ?? ''));
        if ($codigodocliente !== '') {
            $codigo = $codigodocliente;
        } else if ($id > 0 && empty($opcoes['codigo_do_cliente_na_edicao'])) {
            $codigo = (string) $DB->get_field($tabela, 'title', ['id' => $id], MUST_EXIST);
        } else if ($id <= 0 && $prefixo !== '') {
            $codigo = self::proximo_codigo($tabela, $prefixo);
        } else {
            $codigo = '';
        }
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        // A coluna guarda 80 caracteres: truncar ANTES de testar a unicidade evita
        // a colisão silenciosa entre títulos que só diferem depois do 80º caractere
        // (a checagem passaria e a gravação alteraria o valor).
        $codigo = \core_text::substr($codigo, 0, 80);
        if (!isset($opcoes['validar_codigo']) || $opcoes['validar_codigo']) {
            self::garantir_codigo_unico($tabela, $codigo, $id);
        }
        $registro = (object) [
            'title' => $codigo,
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        // Descrição é opcional e só entra quando a etapa a envia: os fluxos que
        // não têm o campo mantêm o valor gravado na edição (e nascem vazios).
        if (array_key_exists('description', $dados)) {
            $registro->description = trim((string) $dados['description']);
        }
        self::aplicar_arquivado($registro, $dados);
        return [$registro, $id];
    }

    /**
     * Copia o booleano "Arquivado" do payload para o registro.
     *
     * Só entra quando a tela (ou o CSV) envia a chave: o cadastro novo sem ela
     * nasce com o padrão da coluna (0 = Não) e a edição sem ela mantém o valor
     * gravado. Tabela sem a coluna ignora o campo (o DML descarta o que não é
     * coluna), então o helper vale para todos os cadastros.
     *
     * @param \stdClass $registro
     * @param array $dados
     */
    public static function aplicar_arquivado(\stdClass $registro, array $dados): void {
        if (array_key_exists('arquivado', $dados)) {
            $registro->arquivado = filter_var($dados['arquivado'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
    }

    /**
     * Registro montado de uma lista de campos, com o "Arquivado" do payload.
     *
     * Para os serviços que gravam fora de `registro_cadastro()`.
     *
     * @param array $campos
     * @param array $dados payload da tela ou linha do CSV
     * @return \stdClass
     */
    public static function com_arquivado(array $campos, array $dados): \stdClass {
        $registro = (object) $campos;
        self::aplicar_arquivado($registro, $dados);
        return $registro;
    }

    /**
     * Grava um cadastro simples: nome, código, sigla (opcional) e descrição.
     *
     * A preparação (nome, código e unicidade) vem de `registro_cadastro()`; aqui
     * ficam a sigla, os campos extras de cada serviço e a escrita.
     *
     * @param string $tabela
     * @param array $dados name, title, sigla, description, id
     * @param int $userid
     * @param string $prefixo prefixo do código automático; '' aceita o código do cliente
     * @param array $opcoes 'sigla' => bool (normaliza a sigla do payload),
     *                      'extras' => array campo => valor gravado junto,
     *                      além das opções de `registro_cadastro()`
     * @return int
     */
    public static function salvar_cadastro(
        string $tabela,
        array $dados,
        int $userid,
        string $prefixo = '',
        array $opcoes = []
    ): int {
        global $DB;
        [$registro, $id] = self::registro_cadastro($tabela, $dados, $userid, $prefixo, $opcoes);

        if (!empty($opcoes['sigla'])) {
            $registro->sigla = self::sigla($dados['sigla'] ?? '');
        }
        foreach ($opcoes['extras'] ?? [] as $campo => $valor) {
            $registro->{$campo} = $valor;
        }
        if ($id > 0) {
            $registro->id = $id;
            $DB->update_record($tabela, $registro);
            return $id;
        }
        $registro->timecreated = time();
        return (int) $DB->insert_record($tabela, $registro);
    }

    /**
     * Registro de cadastro com `name` derivado do Título.
     *
     * A coluna `name` saiu das tabelas de cadastro: o rótulo do registro é o
     * `title`. A UI continua lendo `name`, então os serviços que devolvem o
     * registro cru (sem mapear campo a campo) passam por aqui (§6).
     *
     * @param \stdClass $registro
     * @return \stdClass
     */
    public static function com_nome(\stdClass $registro): \stdClass {
        $registro->name = (string) ($registro->title ?? '');
        return $registro;
    }

    /**
     * Lista de registros com `name` = `title`.
     *
     * @param array $registros
     * @return array
     */
    public static function com_nomes(array $registros): array {
        return array_values(array_map([self::class, 'com_nome'], $registros));
    }

    /**
     * Normaliza a sigla de um cadastro: opcional, no máximo 8 caracteres.
     *
     * @param mixed $valor
     * @return string
     */
    public static function sigla($valor): string {
        $sigla = trim((string) $valor);
        if (\core_text::strlen($sigla) > 8) {
            throw new \moodle_exception('erro_sigla', 'local_gestaoacademica');
        }
        return $sigla;
    }

    /**
     * Valida uma lista de ids contra uma tabela existente.
     *
     * @param int[] $ids
     * @param string $tabela
     * @param string $erro chave da string de erro para id inexistente
     */
    public static function validar_ids(array $ids, string $tabela, string $erro): void {
        $ids = self::ids_array($ids);
        if (!$ids) {
            return;
        }
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ref');
        $validos = array_map('intval', $DB->get_fieldset_select($tabela, 'id', "id $insql", $params));
        if (count($validos) !== count($ids)) {
            throw new \moodle_exception($erro, 'local_gestaoacademica');
        }
    }

    /**
     * Chave do perfil a partir de um token (chave ou rótulo), sem diferenciar caixa.
     *
     * Os perfis marcáveis são os de `autorizacoes::PERFIS`: o gestor fica de fora
     * porque vê todas as modalidades (§11).
     *
     * @param string $token
     * @return string chave do perfil; '' quando o token não é um perfil marcável
     */
    public static function perfil_por_token(string $token): string {
        $token = \core_text::strtolower(trim($token));
        foreach (autorizacoes::PERFIS as $perfil) {
            $rotulo = \core_text::strtolower(autorizacoes::ROTULOS[$perfil] ?? $perfil);
            if ($token === $perfil || $token === $rotulo) {
                return $perfil;
            }
        }
        return '';
    }

    /**
     * Normaliza a lista de perfis de uma modalidade (array ou texto com | , ;).
     *
     * Sem perfis marcados a modalidade aparece para todos os perfis (§11).
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizar_perfis($valor): array {
        $tokens = is_array($valor) ? $valor : preg_split('/[|,;]+/', (string) $valor);
        $saida = [];
        foreach ($tokens ?: [] as $token) {
            // O perfil `comum` passou a se chamar `discente` (valor antigo gravado
            // nas modalidades continua valendo como discente).
            if (mb_strtolower(trim((string) $token)) === 'comum') {
                $token = 'discente';
            }
            $perfil = self::perfil_por_token((string) $token);
            if ($perfil !== '') {
                $saida[$perfil] = $perfil;
            }
        }
        return array_values($saida);
    }

    /**
     * Ao menos um perfil em "Perfis que podem selecionar a modalidade" (§11).
     *
     * Vale no cadastro novo (tela e CSV) e na edição que manda a chave `perfis`;
     * a edição sem a chave (Design, fixtures, CSV antigo) preserva o gravado.
     *
     * @param array $dados payload da gravação
     * @param int $id 0 = cadastro novo
     * @throws \moodle_exception erro_modalidade_perfis_obrigatorio
     */
    public static function exigir_perfis(array $dados, int $id): void {
        if ($id > 0 && !array_key_exists('perfis', $dados)) {
            return;
        }
        if (!self::normalizar_perfis($dados['perfis'] ?? [])) {
            throw new \moodle_exception('erro_modalidade_perfis_obrigatorio', 'local_gestaoacademica');
        }
    }

    /**
     * Perfis gravados na modalidade (JSON em coluna de texto).
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function perfis_gravados($valor): array {
        if (is_array($valor)) {
            return self::normalizar_perfis($valor);
        }
        $decodificado = json_decode((string) $valor, true);
        return self::normalizar_perfis(is_array($decodificado) ? $decodificado : []);
    }

    /**
     * A modalidade aparece para o usuário na escolha?
     *
     * O gestor vê todas; sem perfis marcados a modalidade é de todos; com perfis,
     * é de quem tem ao menos um deles.
     *
     * @param string[] $perfis
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function perfil_alcanca(array $perfis, int $userid = 0): bool {
        if (!$perfis) {
            return true;
        }
        $doUsuario = autorizacoes::perfis_do_usuario($userid);
        if (in_array(autorizacoes::PERFIL_GESTOR, $doUsuario, true)) {
            return true;
        }
        return (bool) array_intersect($perfis, $doUsuario);
    }
}
