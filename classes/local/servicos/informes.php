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

use local_gestaoacademica\local\capabilities;

/**
 * Informe: cadastro com anexo opcional que percorre a mesma fila de tarefas da enquete.
 *
 * Tipo e informe usam as tabelas de enquete com `modalidade = informe`; assim
 * caixas, etapas, pareceres e as telas de Análise/Arquivo são as mesmas.
 *
 * O fluxo é tipo → modelo de check-list → informe. O modelo é reutilizável e,
 * no encaminhamento, os itens são copiados para o informe (snapshot, como a
 * fila de tarefas do tipo): editar o modelo depois não muda os informes já
 * enviados. O modelo é opcional — o informe pode ser encaminhado sem
 * check-list.
 *
 * O **modelo de informe** (MINF) é outro cadastro: define o **modelo de fluxo**
 * (a fila de tarefas) e os **campos do informe**, cada um como textarea (`texto`)
 * ou linha única (`input`). O informe copia os campos com o valor preenchido
 * (snapshot em `campos`, com o tipo), então editar o modelo não altera os
 * informes já encaminhados. Como o tipo vem do modelo escolhido, a etapa
 * Informe e o Acesso não oferecem o tipo (§11).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class informes {
    /** Modalidade gravada no tipo e no registro. */
    public const MODALIDADE = 'informe';
    /** Prefixo do código do tipo: legível, como o do modelo de informe. */
    public const PREFIXO_TIPO = 'Modelo_de_fluxo_';
    /** Prefixo do código do informe. */
    public const PREFIXO_INFORME = 'Informe_';
    /** Prefixo do código do modelo de check-list. */
    public const PREFIXO_MODELO = 'Modelo_de_check-list_';
    /** Tabela do modelo de check-list. */
    public const TABELA_MODELO = 'local_gestaoacademica_informe_modelo';
    /** Prefixo do código do modelo de informe (áreas de texto). */
    // O modelo de informe é identificado pelo próprio código (não há campo Nome):
    // o prefixo é o rótulo legível mostrado nas listas e nos seletores.
    public const PREFIXO_MODELO_TEXTO = 'Modelo_de_informe_';
    /** Tabela do modelo de informe (áreas de texto). */
    public const TABELA_MODELO_TEXTO = 'local_gestaoacademica_informe_modelo_texto';
    /** Limite de caracteres do texto de um item da check-list. */
    public const MAX_ITEM = 500;
    /** Limite de caracteres da descrição do modelo de informe. */
    public const MAX_DESCRICAO_MODELO = 1000;
    /** Limite de caracteres do nome de um campo do informe. */
    public const MAX_AREA = 100;
    /**
     * Tipos de campo do informe, como no modelo de enquete: `texto` é a textarea e
     * `input` é a linha única. O tipo é do **campo**, não do valor preenchido.
     */
    public const TIPOS_CAMPO = ['texto', 'input'];
    /** Área de arquivos do anexo. */
    public const FILEAREA = 'informe';
    /** Tamanho máximo do anexo (10 MB). */
    public const MAXBYTES = 10485760;
    /** Extensões aceitas no anexo. */
    public const EXTENSOES = ['pdf', 'doc', 'docx', 'odt', 'jpg', 'jpeg', 'png'];

    /**
     * Próximo código da etapa: modelo de fluxo para tipo, Modelo_de_check-list_ para modelo, Informe_ para informe.
     *
     * @param string $campo tipo|modelo|informe
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return match ($campo) {
            'tipo' => comum::proximo_codigo(enquetes::TABELA_TIPO, self::PREFIXO_TIPO),
            'modelo' => comum::proximo_codigo(self::TABELA_MODELO, self::PREFIXO_MODELO),
            'modelotexto' => comum::proximo_codigo(self::TABELA_MODELO_TEXTO, self::PREFIXO_MODELO_TEXTO),
            'informe' => comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_INFORME),
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }

    /**
     * Modelos de check-list cadastrados, com os itens na ordem.
     *
     * @return array
     */
    public static function listar_modelos(): array {
        global $DB;
        $modelos = $DB->get_records(self::TABELA_MODELO, null, 'name ASC, id ASC');
        return array_values(array_map(static fn($modelo): array => [
            'id' => (int) $modelo->id,
            'name' => (string) $modelo->name,
            'code' => (string) $modelo->code,
            'description' => (string) ($modelo->description ?? ''),
            'itens' => self::decodificar_itens($modelo->itens ?? ''),
            'timecreated' => (int) $modelo->timecreated,
            'timemodified' => (int) $modelo->timemodified,
        ], $modelos));
    }

    /**
     * Grava o modelo de check-list (cadastro novo ou edição).
     *
     * O código é gerado no servidor como Modelo_de_check-list_ + 4 números e, na edição, o código
     * já gravado é preservado: a numeração não avança ao editar (§6).
     *
     * @param array $dados id (0 cria), name, code, description, itens
     * @param int $userid
     * @return int id do modelo
     */
    public static function salvar_modelo(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        // O cadastro não tem campo Nome na tela: o código é o rótulo (como no
        // modelo de informe). Na edição o nome já gravado é preservado.
        $nome = trim((string) ($dados['name'] ?? ''));
        $itens = self::normalizar_itens($dados['itens'] ?? []);
        $agora = time();

        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODELO, ['id' => $id], '*', MUST_EXIST);
            if ($nome === '') {
                $nome = (string) $atual->name;
            }
            // O Título é editável (§6): o código digitado vale também na edição.
            $codigo = trim((string) ($dados['code'] ?? ''));
            if ($codigo === '') {
                $codigo = (string) $atual->code;
            }
            comum::garantir_codigo_unico(self::TABELA_MODELO, $codigo, $id);
            $DB->update_record(self::TABELA_MODELO, (object) [
                'id' => $id,
                'name' => \core_text::substr($nome, 0, 255),
                'code' => \core_text::substr($codigo, 0, 80),
                'description' => (string) ($dados['description'] ?? ''),
                'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            return $id;
        }

        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo('modelo');
        }
        comum::garantir_codigo_unico(self::TABELA_MODELO, $codigo);
        if ($nome === '') {
            $nome = $codigo;
        }
        return (int) $DB->insert_record(self::TABELA_MODELO, (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'code' => \core_text::substr($codigo, 0, 80),
            'description' => (string) ($dados['description'] ?? ''),
            'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Exclui um modelo de check-list que ainda não foi usado por nenhum registro.
     *
     * O vínculo é por `informemodeloid`, que a publicação compartilha com o
     * informe: apagar um modelo em uso deixaria o registro de qualquer das duas
     * modalidades apontando para um cadastro inexistente.
     *
     * @param int $id
     */
    public static function excluir_modelo(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['informemodeloid' => $id])) {
            throw new \moodle_exception('erro_modelo_checklist_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODELO, ['id' => $id]);
    }

    /**
     * Nome do modelo de check-list, para as listagens e os detalhes.
     *
     * @param int $modeloid
     * @return string
     */
    public static function nome_modelo(int $modeloid): string {
        global $DB;
        if ($modeloid <= 0) {
            return '';
        }
        return (string) ($DB->get_field(self::TABELA_MODELO, 'name', ['id' => $modeloid]) ?: '');
    }

    /**
     * Modelos de informe (áreas de texto) cadastrados, com as áreas na ordem.
     *
     * @return array
     */
    public static function listar_modelos_texto(): array {
        global $DB;
        $modelos = $DB->get_records(self::TABELA_MODELO_TEXTO, null, 'name ASC, id ASC');
        // O modelo de fluxo do modelo define o fluxo do informe: a lista leva o nome
        // **e a fila** dele (tarefas + responsáveis) para as telas que herdam o tipo
        // (Informe e Acesso), que mostram a prévia do fluxo, e para Cadastrados.
        // Todos os tipos entram: o tipo escolhido por um modelo antigo pode não
        // estar marcado para a modalidade informe e a prévia continua correta.
        $tipos = [];
        foreach (enquetes::listar_tipos() as $tipo) {
            $tipos[(int) $tipo->id] = [
                'nome' => (string) $tipo->name,
                'tarefas' => $tipo->tarefas ?? [],
            ];
        }
        return array_values(array_map(static fn($modelo): array => [
            'id' => (int) $modelo->id,
            'name' => (string) $modelo->name,
            'description' => (string) ($modelo->description ?? ''),
            'code' => (string) $modelo->code,
            'areas' => self::decodificar_areas($modelo->areas ?? ''),
            'tipoid' => (int) ($modelo->tipoid ?? 0),
            'tiponome' => (string) ($tipos[(int) ($modelo->tipoid ?? 0)]['nome'] ?? ''),
            // Fila herdada, com o nome do responsável de cada tarefa.
            'tarefas' => $tipos[(int) ($modelo->tipoid ?? 0)]['tarefas'] ?? [],
            'timecreated' => (int) $modelo->timecreated,
            'timemodified' => (int) $modelo->timemodified,
        ], $modelos));
    }

    /**
     * Grava o modelo de informe (cadastro novo ou edição).
     *
     * O código é gerado no servidor como MINF + 4 números e, na edição, o código
     * já gravado é preservado: a numeração não avança ao editar (§6).
     *
     * O **modelo de fluxo** é obrigatório: é ele que define a fila do informe. A
     * troca do tipo na edição vale só para os próximos informes — os já
     * encaminhados mantêm o snapshot do fluxo.
     *
     * @param array $dados id (0 cria), name, description, code, areas, tipoid
     * @param int $userid
     * @return int id do modelo
     */
    public static function salvar_modelo_texto(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        // O modelo de informe não pede nome na tela: o código MINF é o rótulo,
        // como na lista de presença. Na edição o nome gravado é preservado.
        $nome = trim((string) ($dados['name'] ?? ''));
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_modelo_informe_tipo_obrigatorio', 'local_gestaoacademica');
        }
        // O tipo precisa ser um modelo de fluxo da modalidade informe: id de enquete,
        // de publicação, de lista de presença ou de registro excluído não entra.
        if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_modelo_informe_tipo_invalido', 'local_gestaoacademica');
        }
        // A sigla saiu do cadastro: o modelo é identificado pelo nome e tem uma
        // descrição livre, como os demais cadastros de nome, código e descrição.
        $descricao = \core_text::substr(trim((string) ($dados['description'] ?? '')), 0,
            self::MAX_DESCRICAO_MODELO);
        $areas = self::normalizar_areas($dados['areas'] ?? []);
        // Modelo sem campo nenhum não tem o que reproduzir no informe: a mesma regra
        // da tela e da importação CSV.
        if (!$areas) {
            throw new \moodle_exception('erro_modelo_informe_campos', 'local_gestaoacademica');
        }
        $agora = time();

        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODELO_TEXTO, ['id' => $id], '*', MUST_EXIST);
            if ($nome === '') {
                $nome = (string) $atual->name;
            }
            // O Título é editável (§6): o código digitado vale também na edição.
            $codigo = trim((string) ($dados['code'] ?? ''));
            if ($codigo === '') {
                $codigo = (string) $atual->code;
            }
            comum::garantir_codigo_unico(self::TABELA_MODELO_TEXTO, $codigo, $id);
            $DB->update_record(self::TABELA_MODELO_TEXTO, (object) [
                'id' => $id,
                'name' => \core_text::substr($nome, 0, 255),
                'description' => $descricao === '' ? null : $descricao,
                'code' => \core_text::substr($codigo, 0, 80),
                'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
                'tipoid' => $tipoid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            return $id;
        }

        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo('modelotexto');
        }
        comum::garantir_codigo_unico(self::TABELA_MODELO_TEXTO, $codigo);
        // Sem nome digitado, o código é o rótulo do modelo.
        $nome = $nome !== '' ? $nome : $codigo;
        return (int) $DB->insert_record(self::TABELA_MODELO_TEXTO, (object) [
            'name' => \core_text::substr($nome, 0, 255),
            'description' => $descricao === '' ? null : $descricao,
            'code' => \core_text::substr($codigo, 0, 80),
            'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
            'tipoid' => $tipoid,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Exclui um modelo de informe que ainda não foi usado por nenhum registro.
     *
     * @param int $id
     */
    public static function excluir_modelo_texto(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['informemodelotextoid' => $id])) {
            throw new \moodle_exception('erro_modelo_informe_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODELO_TEXTO, ['id' => $id]);
    }

    /**
     * Nome do modelo de informe, para listagens e detalhes.
     *
     * @param int $modeloid
     * @return string
     */
    public static function nome_modelo_texto(int $modeloid): string {
        global $DB;
        if ($modeloid <= 0) {
            return '';
        }
        return (string) ($DB->get_field(self::TABELA_MODELO_TEXTO, 'name', ['id' => $modeloid]) ?: '');
    }

    /**
     * Nomes dos modelos de informe em **uma** consulta, por id.
     *
     * A Caixa, os arquivamentos pendentes e a listagem de informes mostram o nome
     * do modelo de cada registro; chamar `nome_modelo_texto()` por item fazia uma
     * consulta por linha (§12).
     *
     * @param int[] $ids
     * @return array<int, string> id do modelo => nome (os ids inexistentes ficam de fora)
     */
    public static function nomes_modelos_texto(array $ids): array {
        global $DB;
        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(self::TABELA_MODELO_TEXTO, 'id', $ids, '', 'id, name') as $modelo) {
            $saida[(int) $modelo->id] = (string) $modelo->name;
        }
        return $saida;
    }

    /**
     * Áreas de texto de um modelo de informe, na ordem.
     *
     * @param int $modeloid
     * @return array<int, array{ordem: int, nome: string}>
     */
    public static function areas_do_modelo_texto(int $modeloid): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODELO_TEXTO, ['id' => $modeloid], 'id, areas', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_modelo_informe_invalido', 'local_gestaoacademica');
        }
        return self::decodificar_areas($registro->areas ?? '');
    }

    /**
     * Normaliza as áreas (campos do informe) recebidas no cadastro do modelo.
     *
     * Aceita a lista de nomes (importação legada), a de objetos {nome} e a de
     * objetos {nome, tipo}. O tipo desconhecido cai em `texto`, que é o campo de
     * várias linhas — o mesmo comportamento dos modelos cadastrados antes do
     * tipo existir. Linha sem nome é ignorada.
     *
     * @param mixed $areas
     * @return array<int, array{ordem: int, nome: string, tipo: string}>
     */
    private static function normalizar_areas($areas): array {
        $saida = [];
        foreach (is_array($areas) ? $areas : [] as $area) {
            $nome = trim((string) (is_array($area) ? ($area['nome'] ?? '') : $area));
            if ($nome === '') {
                continue;
            }
            if (in_array($nome, array_column($saida, 'nome'), true)) {
                continue;
            }
            $tipo = is_array($area) ? strtolower(trim((string) ($area['tipo'] ?? ''))) : '';
            $saida[] = [
                'ordem' => count($saida) + 1,
                'nome' => \core_text::substr($nome, 0, self::MAX_AREA),
                'tipo' => in_array($tipo, self::TIPOS_CAMPO, true) ? $tipo : 'texto',
            ];
        }
        return $saida;
    }

    /**
     * Lê a coluna `areas` de um modelo, devolvendo só o que é válido.
     *
     * @param mixed $conteudo JSON gravado
     * @return array<int, array{ordem: int, nome: string, tipo: string}>
     */
    private static function decodificar_areas($conteudo): array {
        $areas = json_decode((string) $conteudo, true);
        if (!is_array($areas)) {
            return [];
        }
        return self::normalizar_areas($areas);
    }

    /**
     * Snapshot das áreas do modelo com o valor enviado em cada uma.
     *
     * Aceita a lista de objetos {nome, valor} do formulário e a lista simples de
     * textos (importação) alinhada à ordem das áreas. Área sem valor entra vazia.
     *
     * @param mixed $campos
     * @param array $areas campos do modelo
     * @return array<int, array{ordem: int, nome: string, tipo: string, valor: string}>
     */
    private static function normalizar_campos($campos, array $areas): array {
        if (!$areas) {
            return [];
        }
        $lista = is_array($campos) ? array_values($campos) : [];
        $porNome = [];
        foreach ($lista as $indice => $item) {
            if (is_array($item)) {
                $nome = trim((string) ($item['nome'] ?? ''));
                if ($nome === '' && isset($areas[$indice])) {
                    $nome = $areas[$indice]['nome'];
                }
                if ($nome !== '') {
                    $porNome[$nome] = (string) ($item['valor'] ?? '');
                }
                continue;
            }
            if (isset($areas[$indice])) {
                $porNome[$areas[$indice]['nome']] = (string) $item;
            }
        }
        $saida = [];
        foreach ($areas as $area) {
            $saida[] = [
                'ordem' => $area['ordem'],
                'nome' => $area['nome'],
                // O tipo vem do modelo e fica no snapshot: o informe gravado continua
                // mostrando input/textarea mesmo que o modelo mude depois.
                'tipo' => $area['tipo'] ?? 'texto',
                'valor' => $porNome[$area['nome']] ?? '',
            ];
        }
        return $saida;
    }

    /**
     * Lê a coluna `campos` do informe, no formato do snapshot.
     *
     * @param mixed $conteudo JSON gravado
     * @return array<int, array{ordem: int, nome: string, tipo: string, valor: string}>
     */
    public static function decodificar_campos($conteudo): array {
        $campos = json_decode((string) $conteudo, true);
        if (!is_array($campos)) {
            return [];
        }
        $saida = [];
        foreach ($campos as $campo) {
            if (!is_array($campo)) {
                continue;
            }
            $nome = trim((string) ($campo['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $tipo = strtolower(trim((string) ($campo['tipo'] ?? '')));
            $saida[] = [
                'ordem' => count($saida) + 1,
                'nome' => $nome,
                'tipo' => in_array($tipo, self::TIPOS_CAMPO, true) ? $tipo : 'texto',
                'valor' => (string) ($campo['valor'] ?? ''),
            ];
        }
        return $saida;
    }

    /**
     * Itens de um modelo, no formato do snapshot do informe.
     *
     * @param int $modeloid
     * @return array<int, array{ordem: int, texto: string}>
     */
    public static function itens_do_modelo(int $modeloid): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODELO, ['id' => $modeloid], 'id, itens', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_modelo_checklist_invalido', 'local_gestaoacademica');
        }
        return self::decodificar_itens($registro->itens ?? '');
    }

    /**
     * Normaliza os itens recebidos no cadastro do modelo.
     *
     * Aceita a lista de textos do formulário e a de objetos {texto} da
     * importação, sempre com pelo menos um item e sem texto vazio.
     *
     * @param mixed $itens
     * @return array<int, array{ordem: int, texto: string}>
     */
    private static function normalizar_itens($itens): array {
        $saida = [];
        foreach (is_array($itens) ? $itens : [] as $item) {
            $texto = trim((string) (is_array($item) ? ($item['texto'] ?? '') : $item));
            if ($texto === '') {
                continue;
            }
            $saida[] = [
                'ordem' => count($saida) + 1,
                'texto' => \core_text::substr($texto, 0, self::MAX_ITEM),
            ];
        }
        if (!$saida) {
            throw new \moodle_exception('erro_checklist_itens_obrigatorios', 'local_gestaoacademica');
        }
        return $saida;
    }

    /**
     * Lê a coluna `itens` de um modelo, devolvendo só o que é válido.
     *
     * @param mixed $conteudo JSON gravado
     * @return array<int, array{ordem: int, texto: string}>
     */
    private static function decodificar_itens($conteudo): array {
        $itens = json_decode((string) $conteudo, true);
        if (!is_array($itens)) {
            return [];
        }
        $saida = [];
        foreach ($itens as $item) {
            $texto = trim((string) (is_array($item) ? ($item['texto'] ?? '') : $item));
            if ($texto === '') {
                continue;
            }
            $saida[] = ['ordem' => count($saida) + 1, 'texto' => $texto];
        }
        return $saida;
    }

    /**
     * Tipos de informe, com a fila de tarefas.
     *
     * @return array
     */
    public static function listar_tipos(): array {
        return enquetes::listar_tipos(self::MODALIDADE);
    }

    /**
     * Salva um modelo de fluxo (a fila é validada por tarefas::normalizar).
     *
     * @param array $dados name, code, description, tarefas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        // As modalidades do tipo vêm das caixas de seleção do próprio cadastro.
        return enquetes::salvar_tipo($dados, $userid);
    }

    /**
     * Exclui um modelo de fluxo que ainda não foi usado.
     *
     * @param int $id
     */
    public static function excluir_tipo(int $id): void {
        // A exclusão é do cadastro do tipo, que agora atende várias modalidades:
        // o próprio `enquetes::excluir()` recusa o tipo já usado por uma enquete.
        enquetes::excluir('tipo', $id);
    }

    /**
     * Informes encaminhados, com tipo, modelo de check-list, situação e etapa atual.
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $informes = array_values($DB->get_records(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC'));
        if (!$informes) {
            return [];
        }
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, name');
        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($item): int => (int) $item->id, $informes));
        // Nome do modelo de informe de todas as linhas em uma consulta (nunca uma por item).
        $modelostextos = self::nomes_modelos_texto(array_map(
            static fn($item): int => (int) ($item->informemodelotextoid ?? 0),
            $informes
        ));
        $saida = [];
        foreach ($informes as $informe) {
            $id = (int) $informe->id;
            $etapa = $fluxos[$id]['atual'] ?? null;
            $saida[] = [
                'id' => $id,
                'code' => (string) $informe->code,
                'name' => (string) $informe->name,
                'description' => (string) ($informe->description ?? ''),
                'tipoid' => (int) $informe->tipoid,
                'tipo' => (string) ($tipos[(int) $informe->tipoid] ?? ''),
                'informemodeloid' => (int) ($informe->informemodeloid ?? 0),
                'modelonome' => self::nome_modelo((int) ($informe->informemodeloid ?? 0)),
                'informemodelotextoid' => (int) ($informe->informemodelotextoid ?? 0),
                'modelotextonome' => $modelostextos[(int) ($informe->informemodelotextoid ?? 0)] ?? '',
                'campos' => self::decodificar_campos($informe->campos ?? ''),
                'checklist' => tarefas::checklist($id),
                'arquivado' => (int) $informe->arquivadaem > 0,
                'timecreated' => (int) $informe->timecreated,
                'etapaatual' => $etapa,
                'arquivo' => self::arquivo_info($id),
            ];
        }
        return $saida;
    }

    /**
     * Detalhe do informe: campos, tipo, fluxo, pareceres e anexo.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        $informe = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $id, 'modalidade' => self::MODALIDADE]);
        if (!$informe) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $criador = usuarios::por_ids([(int) $informe->usermodified]);
        return [
            'id' => (int) $informe->id,
            'code' => (string) $informe->code,
            'name' => (string) $informe->name,
            'description' => (string) ($informe->description ?? ''),
            'tipoid' => (int) $informe->tipoid,
            'tipo' => (string) $DB->get_field(enquetes::TABELA_TIPO, 'name', ['id' => (int) $informe->tipoid]),
            'informemodeloid' => (int) ($informe->informemodeloid ?? 0),
            'modelonome' => self::nome_modelo((int) ($informe->informemodeloid ?? 0)),
            'informemodelotextoid' => (int) ($informe->informemodelotextoid ?? 0),
            'modelotextonome' => self::nome_modelo_texto((int) ($informe->informemodelotextoid ?? 0)),
            'campos' => self::decodificar_campos($informe->campos ?? ''),
            'checklist' => tarefas::checklist($id),
            'arquivado' => (int) $informe->arquivadaem > 0,
            'timecreated' => (int) $informe->timecreated,
            // Data do arquivamento: fecha o tempo total do fluxo no detalhe.
            'arquivadaem' => (int) $informe->arquivadaem,
            'criadopor' => $criador[0]['nome'] ?? '',
            'etapas' => tarefas::listar_etapas($id),
            'etapaatual' => tarefas::etapa_atual_detalhada($id),
            'pareceres' => relatorios::pareceres_da_enquete($id),
            'arquivo' => self::arquivo_info($id),
        ];
    }

    /**
     * Exclui um informe com o fluxo e o anexo.
     *
     * O informe usa as tabelas da enquete, então a limpeza de caixas, movimentos,
     * pareceres e etapas é a de `enquetes::excluir()`; o anexo vive na área de
     * arquivos e precisa sair junto, senão o arquivo fica órfão.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if ($DB->get_field(enquetes::TABELA_ENQUETE, 'modalidade', ['id' => $id]) !== self::MODALIDADE) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        get_file_storage()->delete_area_files(\context_system::instance()->id, 'local_gestaoacademica',
            self::FILEAREA, $id);
        enquetes::excluir('enquete', $id);
    }

    /**
     * Encaminha um informe: grava, copia o fluxo do tipo, salva o anexo (quando
     * houver) e entrega a primeira análise ao responsável.
     *
     * Com `id`, atualiza o informe já encaminhado (ver `atualizar()`).
     *
     * @param array $dados id (0 cria), code, informemodelotextoid (0 sem áreas),
     *                    tipoid (ignorado quando há modelo de informe), informemodeloid
     *                    (0 sem check-list), campos, description (opcional),
     *                    draftitemid (0 sem anexo)
     * @param int $userid
     * @return int id do informe
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0) {
            return self::atualizar($id, $dados, $userid);
        }
        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        // Modelo de informe (áreas de texto): opcional no serviço, mas com modelo as
        // áreas são copiadas agora (snapshot) e o formulário as reproduz na tela.
        $informemodelotextoid = (int) ($dados['informemodelotextoid'] ?? 0);
        // O tipo do informe vem do **modelo de informe escolhido** (§11): a etapa
        // Informe e o Acesso não pedem o tipo, e o modelo é quem define a fila. Sem
        // modelo de informe — o caso da importação CSV, que traz só o tipo — o tipo
        // vem do próprio payload.
        if ($informemodelotextoid > 0) {
            $tipoid = (int) $DB->get_field(self::TABELA_MODELO_TEXTO, 'tipoid', ['id' => $informemodelotextoid]);
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_modelo_informe_tipo_invalido', 'local_gestaoacademica');
            }
        } else {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
        }
        comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
        // A descrição deixou de ser obrigatória: o conteúdo do informe são as
        // áreas de texto do modelo. Sem descrição o registro é identificado pelo código.
        $descricao = trim((string) ($dados['description'] ?? ''));
        $areas = $informemodelotextoid > 0 ? self::areas_do_modelo_texto($informemodelotextoid) : [];
        $campos = self::normalizar_campos($dados['campos'] ?? [], $areas);
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        // O anexo é opcional: só valida quando um rascunho foi enviado.
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        // O modelo de check-list também é opcional; com modelo, os itens são
        // copiados agora (snapshot): editar o modelo depois não muda o informe.
        // O formato do snapshot é o mesmo para o informe e a publicação (§11).
        $informemodeloid = (int) ($dados['informemodeloid'] ?? 0);
        $checklist = $informemodeloid > 0
            ? tarefas::normalizar_checklist(self::itens_do_modelo($informemodeloid))
            : [];
        // A importação manda o snapshot já pronto (com o `cumprido` de cada item);
        // ele tem precedência sobre a cópia do modelo.
        $checklistInformada = tarefas::normalizar_checklist($dados['checklist'] ?? []);
        if ($checklistInformada) {
            $checklist = $checklistInformada;
        }

        $registro = (object) [
            'name' => \core_text::substr($descricao !== '' ? $descricao : $codigo, 0, 255),
            'code' => \core_text::substr($codigo, 0, 80),
            'tipoid' => $tipoid,
            'modeloid' => 0,
            'informemodeloid' => $informemodeloid,
            'informemodelotextoid' => $informemodelotextoid,
            'campos' => json_encode($campos, JSON_UNESCAPED_UNICODE),
            'checklist' => json_encode($checklist, JSON_UNESCAPED_UNICODE),
            'groupids' => '[]',
            'datainicio' => 0,
            'datafim' => 0,
            'anonima' => 0,
            'modalidade' => self::MODALIDADE,
            'description' => $descricao,
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];

        $context = \context_system::instance();
        $transacao = $DB->start_delegated_transaction();
        $informeid = 0;
        try {
            $informeid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, $registro);
            // A cópia valida a fila: tipo sem análise/arquivamento não encaminha.
            tarefas::copiar_para_enquete($tipoid, $informeid, $userid);
            if ($draftitemid > 0) {
                file_save_draft_area_files($draftitemid, $context->id, 'local_gestaoacademica', self::FILEAREA, $informeid,
                    ['subdirs' => 0, 'maxbytes' => self::MAXBYTES, 'maxfiles' => 1,
                     'accepted_types' => ['.pdf', '.doc', '.docx', '.odt', '.jpg', '.jpeg', '.png']]);
            }
            caixas::entregar_etapa_inicial($informeid, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            if ($informeid > 0) {
                get_file_storage()->delete_area_files($context->id, 'local_gestaoacademica', self::FILEAREA, $informeid);
            }
            $transacao->rollback($e);
        }
        return $informeid;
    }

    /**
     * Atualiza descrição e anexo de um informe já encaminhado.
     *
     * O tipo e o fluxo não mudam: as etapas foram copiadas do tipo no
     * encaminhamento (§11) e trocar o tipo depois deixaria o fluxo da enquete
     * divergente do tipo exibido. O modelo de check-list também não muda, pelo
     * mesmo motivo: o snapshot dos itens já foi copiado. Sem rascunho o anexo
     * atual é mantido; com rascunho ele substitui o anterior.
     *
     * `usermodified` é preservado de propósito: o detalhe e o mapa do fluxo
     * mostram o criador a partir dessa coluna. Quem editou fica na trilha de
     * auditoria (§10).
     *
     * @param int $id
     * @param array $dados description (obrigatória), draftitemid (0 mantém o anexo)
     * @param int $userid
     * @return int
     */
    private static function atualizar(int $id, array $dados, int $userid): int {
        global $DB;
        if (!$DB->record_exists(enquetes::TABELA_ENQUETE, ['id' => $id, 'modalidade' => self::MODALIDADE])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $atual = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $id], 'id, name, informemodelotextoid', MUST_EXIST);
        $descricao = trim((string) ($dados['description'] ?? ''));
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        // O modelo não muda depois do encaminhamento (o snapshot já foi copiado), mas
        // os valores das áreas podem ser corrigidos na edição.
        $modelotextoid = (int) ($atual->informemodelotextoid ?? 0);
        $areas = $modelotextoid > 0 ? self::areas_do_modelo_texto($modelotextoid) : [];
        $registro = (object) [
            'id' => $id,
            'name' => \core_text::substr($descricao !== '' ? $descricao : (string) $atual->name, 0, 255),
            'description' => $descricao,
            'timemodified' => time(),
        ];
        if ($areas) {
            $registro->campos = json_encode(self::normalizar_campos($dados['campos'] ?? [], $areas),
                JSON_UNESCAPED_UNICODE);
        }
        $DB->update_record(enquetes::TABELA_ENQUETE, $registro);
        if ($draftitemid > 0) {
            $context = \context_system::instance();
            get_file_storage()->delete_area_files($context->id, 'local_gestaoacademica', self::FILEAREA, $id);
            file_save_draft_area_files($draftitemid, $context->id, 'local_gestaoacademica', self::FILEAREA, $id,
                ['subdirs' => 0, 'maxbytes' => self::MAXBYTES, 'maxfiles' => 1,
                 'accepted_types' => ['.pdf', '.doc', '.docx', '.odt', '.jpg', '.jpeg', '.png']]);
        }
        return $id;
    }

    /**
     * Dados do anexo para a tela.
     *
     * @param int $informeid
     * @return array|null
     */
    public static function arquivo_info(int $informeid): ?array {
        $context = \context_system::instance();
        $files = get_file_storage()->get_area_files($context->id, 'local_gestaoacademica', self::FILEAREA, $informeid,
            'filename', false);
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            return [
                'nome' => $file->get_filename(),
                'tamanho' => (int) $file->get_filesize(),
                'url' => \moodle_url::make_pluginfile_url($context->id, 'local_gestaoacademica', self::FILEAREA,
                    $informeid, $file->get_filepath(), $file->get_filename())->out(false),
            ];
        }
        return null;
    }

    /**
     * Autorização de leitura do informe e do anexo: gestão, criador ou participante do fluxo.
     *
     * @param int $informeid
     * @param int $userid
     * @return bool
     */
    public static function pode_ver(int $informeid, int $userid): bool {
        global $DB;
        if (capabilities::can_view()) {
            return true;
        }
        if ((int) $DB->get_field(enquetes::TABELA_ENQUETE, 'usermodified', ['id' => $informeid]) === $userid) {
            return true;
        }
        return $DB->record_exists(tarefas::TABELA_ETAPA, ['enqueteid' => $informeid, 'userid' => $userid]);
    }

    /**
     * Valida o rascunho enviado: exatamente um arquivo, extensão e tamanho permitidos.
     *
     * Sem rascunho não há o que validar, pois o anexo é opcional.
     *
     * @param int $draftitemid
     * @param int $userid
     * @return void
     */
    private static function validar_arquivo(int $draftitemid, int $userid): void {
        if ($draftitemid <= 0) {
            return;
        }
        $context = \context_user::instance($userid);
        $files = array_values(array_filter(
            get_file_storage()->get_area_files($context->id, 'user', 'draft', $draftitemid, 'filename', false),
            static fn($file): bool => !$file->is_directory(),
        ));
        if (count($files) !== 1) {
            throw new \moodle_exception('erro_arquivo_obrigatorio', 'local_gestaoacademica');
        }
        $file = $files[0];
        if ($file->get_filesize() > self::MAXBYTES) {
            throw new \moodle_exception('erro_arquivo_tamanho', 'local_gestaoacademica', '', self::MAXBYTES / 1048576);
        }
        if (!in_array(\core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION)), self::EXTENSOES, true)) {
            throw new \moodle_exception('erro_arquivo_tipo', 'local_gestaoacademica',
                '', implode(', ', self::EXTENSOES));
        }
    }
}
