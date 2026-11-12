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
 * O fluxo é tipo → modalidade de check-list → informe. A modalidade é reutilizável e,
 * no encaminhamento, os itens são copiados para o informe (snapshot, como a
 * fila de tarefas do tipo): editar a modalidade depois não muda os informes já
 * enviados. A modalidade é opcional — o informe pode ser encaminhado sem
 * check-list.
 *
 * A **modalidade de informe** (MINF) é outro cadastro: define a **modalidade de fluxo**
 * (a fila de tarefas) e os **campos do informe**, cada um como textarea (`texto`)
 * ou linha única (`input`). O informe copia os campos com o valor preenchido
 * (snapshot em `campos`, com o tipo), então editar a modalidade não altera os
 * informes já encaminhados. Como o tipo vem da modalidade escolhida, a etapa
 * Informe e o Acesso não oferecem o tipo (§11).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class informes {
    /** Modalidade gravada no tipo e no registro. */
    public const MODALIDADE = 'informe';
    /** Prefixo do código do tipo: legível, como o da modalidade de informe. */
    public const PREFIXO_TIPO = 'Modalidade_de_fluxo_';
    /** Prefixo do código do informe. */
    public const PREFIXO_INFORME = 'Informe_';
    /** Prefixo do código da modalidade de check-list. */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_check-list_';
    /** Tabela da modalidade de check-list. */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_informe_modalidade';
    /** Prefixo do código da modalidade de informe (áreas de texto). */
    /**
     * A modalidade de informe é identificado pelo próprio código (não há campo Nome):
     * o prefixo é o rótulo legível mostrado nas listas e nos seletores.
     */
    public const PREFIXO_MODALIDADE_TEXTO = 'Modalidade_de_informe_';
    /** Tabela da modalidade de informe (áreas de texto). */
    public const TABELA_MODALIDADE_TEXTO = 'local_gestaoacademica_informe_modalidade_texto';
    /** Tabela das informações acrescentadas ao informe durante a análise. */
    public const TABELA_REENVIO = 'local_gestaoacademica_informe_reenvio';
    /** Tabela do que cada usuário já leu das informações acrescentadas. */
    public const TABELA_REENVIO_VISTO = 'local_gestaoacademica_informe_reenvio_visto';
    /** Limite de caracteres do texto de um item da check-list. */
    public const MAX_ITEM = 500;
    /** Limite de caracteres da descrição da modalidade de informe. */
    public const MAX_DESCRICAO_MODALIDADE = 1000;
    /** Limite de caracteres do nome de um campo do informe. */
    public const MAX_AREA = 100;
    /**
     * Tipos de campo do informe, como na modalidade de enquete: `texto` é a textarea e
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
     * Próximo código da etapa: modalidade de fluxo para tipo, Modalidade_de_check-list_ para modalidade, Informe_ para informe.
     *
     * @param string $campo tipo|modalidade|informe
     * @return string
     */
    public static function proximo_codigo(string $campo): string {
        return match ($campo) {
            'tipo' => comum::proximo_codigo(enquetes::TABELA_TIPO, self::PREFIXO_TIPO),
            'modalidade' => comum::proximo_codigo(self::TABELA_MODALIDADE, self::PREFIXO_MODALIDADE),
            'modalidadetexto' => comum::proximo_codigo(self::TABELA_MODALIDADE_TEXTO, self::PREFIXO_MODALIDADE_TEXTO),
            'informe' => comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_INFORME),
            default => throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica'),
        };
    }

    /**
     * Modalidades de check-list cadastrados, com os itens na ordem.
     *
     * @return array
     */
    public static function listar_modalidades(): array {
        global $DB;
        $modalidades = $DB->get_records(self::TABELA_MODALIDADE, null, 'title ASC, id ASC');
        return array_values(array_map(static fn($modalidade): array => [
            'id' => (int) $modalidade->id,
            'name' => (string) $modalidade->title,
            'title' => (string) $modalidade->title,
            'description' => (string) ($modalidade->description ?? ''),
            'itens' => self::decodificar_itens($modalidade->itens ?? ''),
            'timecreated' => (int) $modalidade->timecreated,
            'timemodified' => (int) $modalidade->timemodified,
            'arquivado' => !empty($modalidade->arquivado),
        ], $modalidades));
    }

    /**
     * Grava a modalidade de check-list (cadastro novo ou edição).
     *
     * O código é gerado no servidor como Modalidade_de_check-list_ + 4 números e, na edição, o código
     * já gravado é preservado: a numeração não avança ao editar (§6).
     *
     * @param array $dados id (0 cria), name, title, description, itens
     * @param int $userid
     * @return int id da modalidade
     */
    public static function salvar_modalidade(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $itens = self::normalizar_itens($dados['itens'] ?? []);
        $agora = time();

        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $id], '*', MUST_EXIST);
            // O Título é editável (§6): o código digitado vale também na edição.
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($codigo === '') {
                $codigo = (string) $atual->title;
            }
            comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $codigo, $id);
            $DB->update_record(self::TABELA_MODALIDADE, comum::com_arquivado([
                'id' => $id,
                'title' => \core_text::substr($codigo, 0, 80),
                'description' => trim((string) ($dados['description'] ?? '')),
                'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
                'timemodified' => $agora,
                'usermodified' => $userid,
            ], $dados));
            return $id;
        }

        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo('modalidade');
        }
        comum::garantir_codigo_unico(self::TABELA_MODALIDADE, $codigo);
        return (int) $DB->insert_record(self::TABELA_MODALIDADE, comum::com_arquivado([
            'title' => \core_text::substr($codigo, 0, 80),
            'description' => trim((string) ($dados['description'] ?? '')),
            'itens' => json_encode($itens, JSON_UNESCAPED_UNICODE),
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ], $dados));
    }

    /**
     * Exclui uma modalidade de check-list que ainda não foi usada por nenhum registro.
     *
     * O vínculo é por `informemodalidadeid`, que o aviso compartilha com o
     * informe: apagar uma modalidade em uso deixaria o registro de qualquer das duas
     * modalidades apontando para um cadastro inexistente.
     *
     * @param int $id
     */
    public static function excluir_modalidade(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['informemodalidadeid' => $id])) {
            throw new \moodle_exception('erro_modalidade_checklist_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODALIDADE, ['id' => $id]);
    }

    /**
     * Nome da modalidade de check-list, para as listagens e os detalhes.
     *
     * @param int $modalidadeid
     * @return string
     */
    public static function nome_modalidade(int $modalidadeid): string {
        global $DB;
        if ($modalidadeid <= 0) {
            return '';
        }
        return (string) ($DB->get_field(self::TABELA_MODALIDADE, 'title', ['id' => $modalidadeid]) ?: '');
    }

    /**
     * Modalidades de informe (áreas de texto) cadastrados, com as áreas na ordem.
     *
     * @return array
     */
    public static function listar_modalidades_texto(): array {
        global $DB;
        $modalidades = $DB->get_records(self::TABELA_MODALIDADE_TEXTO, null, 'title ASC, id ASC');
        // A modalidade de fluxo da modalidade define o fluxo do informe: a lista leva o nome
        // **e a fila** dele (tarefas + responsáveis) para as telas que herdam o tipo
        // (Informe e Acesso), que mostram a prévia do fluxo, e para Cadastrados.
        // Todos os tipos entram: o tipo escolhido por uma modalidade antigo pode não
        // estar marcado para a modalidade informe e a prévia continua correta.
        $tipos = [];
        foreach (enquetes::listar_tipos() as $tipo) {
            $tipos[(int) $tipo->id] = [
                'nome' => (string) $tipo->title,
                'tarefas' => $tipo->tarefas ?? [],
            ];
        }
        return array_values(array_map(static fn($modalidade): array => [
            'id' => (int) $modalidade->id,
            'name' => (string) $modalidade->title,
            'title' => (string) $modalidade->title,
            'areas' => self::decodificar_areas($modalidade->areas ?? ''),
            'tipoid' => (int) ($modalidade->tipoid ?? 0),
            'tiponome' => (string) ($tipos[(int) ($modalidade->tipoid ?? 0)]['nome'] ?? ''),
            // Fila herdada, com o nome do responsável de cada tarefa.
            'tarefas' => $tipos[(int) ($modalidade->tipoid ?? 0)]['tarefas'] ?? [],
            'timecreated' => (int) $modalidade->timecreated,
            'timemodified' => (int) $modalidade->timemodified,
            'arquivado' => !empty($modalidade->arquivado),
        ], $modalidades));
    }

    /**
     * Grava a modalidade de informe (cadastro novo ou edição).
     *
     * O código é gerado no servidor como MINF + 4 números e, na edição, o código
     * já gravado é preservado: a numeração não avança ao editar (§6).
     *
     * A **modalidade de fluxo** é obrigatória: é ela que define a fila do informe. A
     * troca do tipo na edição vale só para os próximos informes — os já
     * encaminhados mantêm o snapshot do fluxo.
     *
     * @param array $dados id (0 cria), name, title, areas, tipoid
     * @param int $userid
     * @return int id da modalidade
     */
    public static function salvar_modalidade_texto(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        // A modalidade de informe não pede nome na tela: o código MINF é o rótulo,
        // como na lista de presença. Na edição o nome gravado é preservado.
        $tipoid = (int) ($dados['tipoid'] ?? 0);
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_modalidade_informe_tipo_obrigatorio', 'local_gestaoacademica');
        }
        // O tipo precisa ser uma modalidade de fluxo da modalidade informe: id de enquete,
        // de aviso, de lista de presença ou de registro excluído não entra.
        if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_modalidade_informe_tipo_invalido', 'local_gestaoacademica');
        }
        // A sigla saiu do cadastro: a modalidade é identificado pelo nome e tem uma
        // descrição livre, como os demais cadastros de nome, código e descrição.
        $areas = self::normalizar_areas($dados['areas'] ?? []);
        // Modalidade sem campo nenhum não tem o que reproduzir no informe: a mesma regra
        // da tela e da importação CSV.
        if (!$areas) {
            throw new \moodle_exception('erro_modalidade_informe_campos', 'local_gestaoacademica');
        }
        $agora = time();

        if ($id > 0) {
            $atual = $DB->get_record(self::TABELA_MODALIDADE_TEXTO, ['id' => $id], '*', MUST_EXIST);
            // O Título é editável (§6): o código digitado vale também na edição.
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($codigo === '') {
                $codigo = (string) $atual->title;
            }
            comum::garantir_codigo_unico(self::TABELA_MODALIDADE_TEXTO, $codigo, $id);
            $DB->update_record(self::TABELA_MODALIDADE_TEXTO, comum::com_arquivado([
                'id' => $id,
                'title' => \core_text::substr($codigo, 0, 80),
                'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
                'tipoid' => $tipoid,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ], $dados));
            return $id;
        }

        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo('modalidadetexto');
        }
        comum::garantir_codigo_unico(self::TABELA_MODALIDADE_TEXTO, $codigo);
        return (int) $DB->insert_record(self::TABELA_MODALIDADE_TEXTO, comum::com_arquivado([
            'title' => \core_text::substr($codigo, 0, 80),
            'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
            'tipoid' => $tipoid,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ], $dados));
    }

    /**
     * Exclui uma modalidade de informe que ainda não foi usada por nenhum registro.
     *
     * @param int $id
     */
    public static function excluir_modalidade_texto(int $id): void {
        global $DB;
        if ($DB->record_exists(enquetes::TABELA_ENQUETE, ['informemodalidadetextoid' => $id])) {
            throw new \moodle_exception('erro_modalidade_informe_em_uso', 'local_gestaoacademica');
        }
        $DB->delete_records(self::TABELA_MODALIDADE_TEXTO, ['id' => $id]);
    }

    /**
     * Nome da modalidade de informe, para listagens e detalhes.
     *
     * @param int $modalidadeid
     * @return string
     */
    public static function nome_modalidade_texto(int $modalidadeid): string {
        global $DB;
        if ($modalidadeid <= 0) {
            return '';
        }
        return (string) ($DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'title', ['id' => $modalidadeid]) ?: '');
    }

    /**
     * Nomes das modalidades de informe em **uma** consulta, por id.
     *
     * A Caixa, os arquivamentos pendentes e a listagem de informes mostram o nome
     * da modalidade de cada registro; chamar `nome_modalidade_texto()` por item fazia uma
     * consulta por linha (§12).
     *
     * @param int[] $ids
     * @return array<int, string> id da modalidade => nome (os ids inexistentes ficam de fora)
     */
    public static function nomes_modalidades_texto(array $ids): array {
        global $DB;
        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        $saida = [];
        foreach ($DB->get_records_list(self::TABELA_MODALIDADE_TEXTO, 'id', $ids, '', 'id, title') as $modalidade) {
            $saida[(int) $modalidade->id] = (string) $modalidade->title;
        }
        return $saida;
    }

    /**
     * Áreas de texto de uma modalidade de informe, na ordem.
     *
     * @param int $modalidadeid
     * @return array<int, array{ordem: int, nome: string}>
     */
    public static function areas_da_modalidade_texto(int $modalidadeid): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODALIDADE_TEXTO, ['id' => $modalidadeid], 'id, areas', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_modalidade_informe_invalido', 'local_gestaoacademica');
        }
        return self::decodificar_areas($registro->areas ?? '');
    }

    /**
     * Normaliza as áreas (campos do informe) recebidas no cadastro da modalidade.
     *
     * Aceita a lista de nomes (importação legada), a de objetos {nome} e a de
     * objetos {nome, tipo}. O tipo desconhecido cai em `texto`, que é o campo de
     * várias linhas — o mesmo comportamento das modalidades cadastradas antes do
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
     * Lê a coluna `areas` de uma modalidade, devolvendo só o que é válido.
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
     * Snapshot das áreas da modalidade com o valor enviado em cada uma.
     *
     * Aceita a lista de objetos {nome, valor} do formulário e a lista simples de
     * textos (importação) alinhada à ordem das áreas. Área sem valor entra vazia.
     *
     * @param mixed $campos
     * @param array $areas campos da modalidade
     * @return array<int, array{ordem: int, nome: string, tipo: string, valor: string}>
     */
    private static function normalizar_campos($campos, array $areas): array {
        if (!$areas) {
            return [];
        }
        $lista = is_array($campos) ? array_values($campos) : [];
        $pornome = [];
        foreach ($lista as $indice => $item) {
            if (is_array($item)) {
                $nome = trim((string) ($item['nome'] ?? ''));
                if ($nome === '' && isset($areas[$indice])) {
                    $nome = $areas[$indice]['nome'];
                }
                if ($nome !== '') {
                    $pornome[$nome] = (string) ($item['valor'] ?? '');
                }
                continue;
            }
            if (isset($areas[$indice])) {
                $pornome[$areas[$indice]['nome']] = (string) $item;
            }
        }
        $saida = [];
        foreach ($areas as $area) {
            $saida[] = [
                'ordem' => $area['ordem'],
                'nome' => $area['nome'],
                // O tipo vem da modalidade e fica no snapshot: o informe gravado continua
                // mostrando input/textarea mesmo que a modalidade mude depois.
                'tipo' => $area['tipo'] ?? 'texto',
                'valor' => $pornome[$area['nome']] ?? '',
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
     * Itens de uma modalidade, no formato do snapshot do informe.
     *
     * @param int $modalidadeid
     * @return array<int, array{ordem: int, texto: string}>
     */
    public static function itens_da_modalidade(int $modalidadeid): array {
        global $DB;
        $registro = $DB->get_record(self::TABELA_MODALIDADE, ['id' => $modalidadeid], 'id, itens', IGNORE_MISSING);
        if (!$registro) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }
        return self::decodificar_itens($registro->itens ?? '');
    }

    /**
     * Normaliza os itens recebidos no cadastro da modalidade.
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
     * Lê a coluna `itens` de uma modalidade, devolvendo só o que é válido.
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
     * Salva uma modalidade de fluxo (a fila é validada por tarefas::normalizar).
     *
     * @param array $dados name, title, tarefas, id
     * @param int $userid
     * @return int
     */
    public static function salvar_tipo(array $dados, int $userid): int {
        // As modalidades do tipo vêm das caixas de seleção do próprio cadastro.
        return enquetes::salvar_tipo($dados, $userid);
    }

    /**
     * Exclui uma modalidade de fluxo que ainda não foi usada.
     *
     * @param int $id
     */
    public static function excluir_tipo(int $id): void {
        // A exclusão é do cadastro do tipo, que agora atende várias modalidades:
        // o próprio `enquetes::excluir()` recusa o tipo já usado por uma enquete.
        enquetes::excluir('tipo', $id);
    }

    /**
     * Informes encaminhados, com tipo, modalidade de check-list, situação e etapa atual.
     *
     * `informacoes` diz que o informe foi reenviado durante a análise;
     * `recebidas` conta o que foi endereçado ao usuário que está vendo a lista
     * (recebido por reenvio).
     *
     * @param int $userid quem está vendo a lista (0 = ninguém; nenhuma recebida)
     * @return array
     */
    public static function listar(int $userid = 0): array {
        global $DB;
        $informes = array_values($DB->get_records(
            enquetes::TABELA_ENQUETE,
            ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC'
        ));
        if (!$informes) {
            return [];
        }
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $fluxos = tarefas::fluxo_por_enquetes(array_map(static fn($item): int => (int) $item->id, $informes));
        // Reenvios por informe: o total (o informe foi reenviado) e o que foi
        // endereçado a quem está vendo a lista (recebido por reenvio), em uma
        // consulta para a lista inteira (§11).
        $reenvios = self::resumo_reenvios(array_map(static fn($item): int => (int) $item->id, $informes), $userid);
        // Nome da modalidade de informe de todas as linhas em uma consulta (nunca uma por item).
        $modalidadestextos = self::nomes_modalidades_texto(array_map(
            static fn($item): int => (int) ($item->informemodalidadetextoid ?? 0),
            $informes
        ));
        $saida = [];
        foreach ($informes as $informe) {
            $id = (int) $informe->id;
            $etapa = $fluxos[$id]['atual'] ?? null;
            $saida[] = [
                'id' => $id,
                'title' => (string) $informe->title,
                'name' => (string) $informe->title,
                'tipoid' => (int) $informe->tipoid,
                'tipo' => (string) ($tipos[(int) $informe->tipoid] ?? ''),
                'informemodalidadeid' => (int) ($informe->informemodalidadeid ?? 0),
                'modalidadenome' => self::nome_modalidade((int) ($informe->informemodalidadeid ?? 0)),
                'informemodalidadetextoid' => (int) ($informe->informemodalidadetextoid ?? 0),
                'modalidadetextonome' => $modalidadestextos[(int) ($informe->informemodalidadetextoid ?? 0)] ?? '',
                'campos' => self::campos_com_reenvios($id, $informe->campos ?? ''),
                'checklist' => tarefas::checklist($id),
                'arquivado' => (int) $informe->arquivadaem > 0,
                // Reenvio: o informe foi reenviado e o que chegou para este usuário.
                'informacoes' => (int) ($reenvios[$id]['total'] ?? 0),
                'informacoesnovas' => (int) ($reenvios[$id]['novas'] ?? 0),
                'recebidas' => (int) ($reenvios[$id]['recebidas'] ?? 0),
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
     * @param int $userid quem abriu o detalhe (0 = nenhuma recebida)
     * @return array
     */
    public static function detalhar(int $id, int $userid = 0): array {
        global $DB;
        $informe = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $id, 'modalidade' => self::MODALIDADE]);
        if (!$informe) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $criador = usuarios::por_ids([(int) $informe->usermodified]);
        // Quem arquivou: o card "Arquivada por" do detalhe de fluxo compartilhado (§12).
        $nomearquivador = '';
        if ((int) $informe->arquivadapor > 0) {
            $nomesarquivadores = usuarios::nomes_por_ids([(int) $informe->arquivadapor]);
            $nomearquivador = $nomesarquivadores[(int) $informe->arquivadapor] ?? '';
        }
        return [
            'id' => (int) $informe->id,
            'title' => (string) $informe->title,
            'name' => (string) $informe->title,
            'tipoid' => (int) $informe->tipoid,
            'tipo' => (string) $DB->get_field(enquetes::TABELA_TIPO, 'title', ['id' => (int) $informe->tipoid]),
            'informemodalidadeid' => (int) ($informe->informemodalidadeid ?? 0),
            'modalidadenome' => self::nome_modalidade((int) ($informe->informemodalidadeid ?? 0)),
            'informemodalidadetextoid' => (int) ($informe->informemodalidadetextoid ?? 0),
            'modalidadetextonome' => self::nome_modalidade_texto((int) ($informe->informemodalidadetextoid ?? 0)),
            'campos' => self::campos_com_reenvios($id, $informe->campos ?? ''),
            // Reenvios durante a análise (§11): o total (o informe foi reenviado)
            // e o que foi endereçado a quem abriu o detalhe (recebido por reenvio).
            'informacoes' => count(self::reenvios($id)),
            'recebidas' => (int) (self::resumo_reenvios([$id], $userid)[$id]['recebidas'] ?? 0),
            'checklist' => tarefas::checklist($id),
            'arquivado' => (int) $informe->arquivadaem > 0,
            'timecreated' => (int) $informe->timecreated,
            // Data do arquivamento: fecha o tempo total do fluxo no detalhe.
            'arquivadaem' => (int) $informe->arquivadaem,
            'arquivadapor' => $nomearquivador,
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
        // As informações trocadas durante a análise morrem com o informe (§16),
        // junto das marcas de leitura delas.
        $DB->delete_records(self::TABELA_REENVIO, ['informeid' => $id]);
        $DB->delete_records(self::TABELA_REENVIO_VISTO, ['informeid' => $id]);
        get_file_storage()->delete_area_files(
            \context_system::instance()->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $id
        );
        enquetes::excluir('enquete', $id);
    }

    /**
     * Encaminha um informe: grava, copia o fluxo do tipo, salva o anexo (quando
     * houver) e entrega a primeira análise ao responsável.
     *
     * Com `id`, atualiza o informe já encaminhado (ver `atualizar()`).
     *
     * @param array $dados id (0 cria), title, informemodalidadetextoid (0 sem áreas),
     *                    tipoid (ignorado quando há modalidade de informe), informemodalidadeid
     *                    (0 sem check-list), campos,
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
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            throw new \moodle_exception('erro_codigo_obrigatorio', 'local_gestaoacademica');
        }
        // Modalidade de informe (áreas de texto): opcional no serviço, mas com modalidade as
        // áreas são copiadas agora (snapshot) e o formulário as reproduz na tela.
        $informemodalidadetextoid = (int) ($dados['informemodalidadetextoid'] ?? 0);
        // O tipo do informe vem da **modalidade de informe escolhida** (§11): a etapa
        // Informe e o Acesso não pedem o tipo, e a modalidade é quem define a fila. Sem
        // modalidade de informe — o caso da importação CSV, que traz só o tipo — o tipo
        // vem do próprio payload.
        if ($informemodalidadetextoid > 0) {
            $tipoid = (int) $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'tipoid', ['id' => $informemodalidadetextoid]);
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_modalidade_informe_tipo_invalido', 'local_gestaoacademica');
            }
        } else {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
        }
        comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
        // A descrição deixou de ser obrigatória: o conteúdo do informe são as
        // áreas de texto da modalidade. Sem descrição o registro é identificado pelo código.
                $areas = $informemodalidadetextoid > 0 ? self::areas_da_modalidade_texto($informemodalidadetextoid) : [];
        $campos = self::normalizar_campos($dados['campos'] ?? [], $areas);
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        // O anexo é opcional: só valida quando um rascunho foi enviado.
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        // A modalidade de check-list também é opcional; com modalidade, os itens são
        // copiados agora (snapshot): editar a modalidade depois não muda o informe.
        // O formato do snapshot é o mesmo para o informe e o aviso (§11).
        $informemodalidadeid = (int) ($dados['informemodalidadeid'] ?? 0);
        $checklist = $informemodalidadeid > 0
            ? tarefas::normalizar_checklist(self::itens_da_modalidade($informemodalidadeid))
            : [];
        // A importação manda o snapshot já pronto (com o `cumprido` de cada item);
        // ele tem precedência sobre a cópia da modalidade.
        $checklistinformada = tarefas::normalizar_checklist($dados['checklist'] ?? []);
        if ($checklistinformada) {
            $checklist = $checklistinformada;
        }

        $registro = (object) [
            'title' => \core_text::substr($codigo, 0, 80),
            'tipoid' => $tipoid,
            'modalidadeid' => 0,
            'informemodalidadeid' => $informemodalidadeid,
            'informemodalidadetextoid' => $informemodalidadetextoid,
            'campos' => json_encode($campos, JSON_UNESCAPED_UNICODE),
            'checklist' => json_encode($checklist, JSON_UNESCAPED_UNICODE),
            'groupids' => '[]',
            'datainicio' => 0,
            'datafim' => 0,
            'anonima' => 0,
            'modalidade' => self::MODALIDADE,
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
                file_save_draft_area_files(
                    $draftitemid,
                    $context->id,
                    'local_gestaoacademica',
                    self::FILEAREA,
                    $informeid,
                    ['subdirs' => 0, 'maxbytes' => self::MAXBYTES, 'maxfiles' => 1,
                    'accepted_types' => ['.pdf',
                    '.doc',
                    '.docx',
                    '.odt',
                    '.jpg',
                    '.jpeg',
                    '.png']]
                );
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
     * divergente do tipo exibido. A modalidade de check-list também não muda, pelo
     * mesmo motivo: o snapshot dos itens já foi copiado. Sem rascunho o anexo
     * atual é mantido; com rascunho ele substitui o anterior.
     *
     * `usermodified` é preservado de propósito: o detalhe e o mapa do fluxo
     * mostram o criador a partir dessa coluna. Quem editou fica na trilha de
     * auditoria (§10).
     *
     * @param int $id
     * @param array $dados draftitemid (0 mantém o anexo)
     * @param int $userid
     * @return int
     */
    private static function atualizar(int $id, array $dados, int $userid): int {
        global $DB;
        if (!$DB->record_exists(enquetes::TABELA_ENQUETE, ['id' => $id, 'modalidade' => self::MODALIDADE])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $atual = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $id],
            'id, title, informemodalidadetextoid, informemodalidadeid',
            MUST_EXIST
        );
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        $registro = (object) [
            'id' => $id,
            'timemodified' => time(),
        ];
        // Título (código) editável também na edição (§6): vazio preserva o gravado.
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo !== '' && $codigo !== (string) $atual->title) {
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo, $id);
            $registro->title = \core_text::substr($codigo, 0, 80);
        }
        // Os campos do formulário Novo podem ser corrigidos na edição: a modalidade de
        // informe escolhida é recopiada (áreas e tipo) e o fluxo já copiado não muda
        // (snapshot, §11).
        $modalidadetextoid = (int) ($dados['informemodalidadetextoid'] ?? $atual->informemodalidadetextoid ?? 0);
        if (
            $modalidadetextoid > 0
                && !$DB->record_exists(self::TABELA_MODALIDADE_TEXTO, ['id' => $modalidadetextoid])
        ) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $areaes = $modalidadetextoid > 0 ? self::areas_da_modalidade_texto($modalidadetextoid) : [];
        if ($modalidadetextoid > 0) {
            $registro->informemodalidadetextoid = $modalidadetextoid;
            $registro->tipoid = (int) $DB->get_field(
                self::TABELA_MODALIDADE_TEXTO,
                'tipoid',
                ['id' => $modalidadetextoid]
            );
        }
        if ($areaes || array_key_exists('campos', $dados)) {
            $registro->campos = json_encode(
                self::normalizar_campos($dados['campos'] ?? [], $areaes),
                JSON_UNESCAPED_UNICODE
            );
        }
        // Modalidade de check-list: só recopia os itens quando ela muda; sem mudança o
        // snapshot mantém o que já foi marcado na análise.
        $informemodalidadeid = (int) ($dados['informemodalidadeid'] ?? $atual->informemodalidadeid ?? 0);
        if (
            $informemodalidadeid > 0
                && !$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $informemodalidadeid])
        ) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
        }
        if ($informemodalidadeid !== (int) ($atual->informemodalidadeid ?? 0)) {
            $checklist = $informemodalidadeid > 0
                ? tarefas::normalizar_checklist(self::itens_da_modalidade($informemodalidadeid))
                : [];
            $registro->informemodalidadeid = $informemodalidadeid;
            $registro->checklist = json_encode($checklist, JSON_UNESCAPED_UNICODE);
        }
        $DB->update_record(enquetes::TABELA_ENQUETE, $registro);
        if ($draftitemid > 0) {
            $context = \context_system::instance();
            get_file_storage()->delete_area_files($context->id, 'local_gestaoacademica', self::FILEAREA, $id);
            file_save_draft_area_files(
                $draftitemid,
                $context->id,
                'local_gestaoacademica',
                self::FILEAREA,
                $id,
                ['subdirs' => 0, 'maxbytes' => self::MAXBYTES, 'maxfiles' => 1,
                'accepted_types' => ['.pdf',
                '.doc',
                '.docx',
                '.odt',
                '.jpg',
                '.jpeg',
                '.png']]
            );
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
        $files = get_file_storage()->get_area_files(
            $context->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $informeid,
            'filename',
            false
        );
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            return [
                'nome' => $file->get_filename(),
                'tamanho' => (int) $file->get_filesize(),
                'url' => \moodle_url::make_pluginfile_url(
                    $context->id,
                    'local_gestaoacademica',
                    self::FILEAREA,
                    $informeid,
                    $file->get_filepath(),
                    $file->get_filename()
                )->out(false),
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
        // O técnico acadêmico com o Informe liberado na matriz vê os cadastrados
        // (e o anexo de cada um), como a gestão (§15).
        if (capabilities::can_view() || autorizacoes::gere_servico('informe', $userid)) {
            return true;
        }
        if ((int) $DB->get_field(enquetes::TABELA_ENQUETE, 'usermodified', ['id' => $informeid]) === $userid) {
            return true;
        }
        return $DB->record_exists(tarefas::TABELA_ETAPA, ['enqueteid' => $informeid, 'userid' => $userid]);
    }

    /**
     * Resumo das informações acrescentadas, por informe, para a lista da Caixa.
     *
     * A linha da Caixa acusa sempre que uma informação nova foi acrescentada
     * durante a análise (§11). O resumo sai em uma consulta para toda a caixa,
     * nunca uma por item da lista.
     *
     * @param int[] $informeids
     * @param int $userid quem está vendo a lista
     * @return array<int, array{total: int, novas: int, recebidas: int, recebidasnovas: int,
     *               autor: string, title: string, timecreated: int}>
     */
    public static function resumo_reenvios(array $informeids, int $userid): array {
        global $DB;
        $ids = comum::ids_array($informeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ir');
        // Cada informe tem poucas informações: uma consulta traz as da lista inteira
        // e a contagem de novas sai da marca de leitura do usuário (§11).
        $registros = $DB->get_records_select(
            self::TABELA_REENVIO,
            "informeid $insql",
            $params,
            'id',
            'id, informeid, userid, destinatarioid, title, timecreated'
        );
        if (!$registros) {
            return [];
        }
        [$insqlvisto, $paramsvisto] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'vi');
        $vistos = $DB->get_records_select(
            self::TABELA_REENVIO_VISTO,
            "informeid $insqlvisto AND userid = :userid",
            $paramsvisto + ['userid' => $userid],
            '',
            'id, informeid, ultimoreenvioid'
        );
        $lidos = [];
        foreach ($vistos as $visto) {
            $lidos[(int) $visto->informeid] = (int) $visto->ultimoreenvioid;
        }
        $porinforme = [];
        foreach ($registros as $registro) {
            $porinforme[(int) $registro->informeid][] = $registro;
        }
        $nomes = usuarios::nomes_por_ids(array_map(
            static fn($registro): int => (int) $registro->userid,
            array_values($registros)
        ));
        $saida = [];
        foreach ($porinforme as $informeid => $lista) {
            // A consulta vem ordenada por id: a última é a informação mais recente.
            $ultima = $lista[count($lista) - 1];
            $limite = $lidos[$informeid] ?? 0;
            // Recebidas: só o que foi endereçado a este usuário conta como
            // "recebido por reenvio" — as informações trocadas entre as outras
            // pontas do fluxo não são dele.
            $recebidas = array_values(array_filter(
                $lista,
                static fn($registro): bool => (int) $registro->destinatarioid === $userid
            ));
            $saida[$informeid] = [
                'total' => count($lista),
                // Só as ainda não lidas acendem o selo da Caixa: abrir o diálogo ou
                // os detalhes marca a leitura (§11).
                'novas' => count(array_filter(
                    $lista,
                    static fn($registro): bool => (int) $registro->id > $limite
                )),
                'recebidas' => count($recebidas),
                'recebidasnovas' => count(array_filter(
                    $recebidas,
                    static fn($registro): bool => (int) $registro->id > $limite
                )),
                'autor' => $nomes[(int) $ultima->userid] ?? '',
                'title' => (string) $ultima->title,
                'timecreated' => (int) $ultima->timecreated,
            ];
        }
        return $saida;
    }

    /**
     * Marca as informações do informe como lidas para o usuário.
     *
     * Abrir o diálogo de nova informação ou os detalhes do informe conta como
     * leitura: o selo "Nova informação" da Caixa some depois disso. A marca é o
     * último id existente no momento da leitura.
     *
     * @param int $informeid
     * @param int $userid
     * @return void
     */
    public static function marcar_reenvios_vistos(int $informeid, int $userid): void {
        global $DB;
        if ($informeid <= 0 || $userid <= 0) {
            return;
        }
        $ultimo = (int) $DB->get_field_sql(
            "SELECT MAX(id) FROM {" . self::TABELA_REENVIO . "} WHERE informeid = :informeid",
            ['informeid' => $informeid]
        );
        if ($ultimo <= 0) {
            return;
        }
        $existente = $DB->get_record(
            self::TABELA_REENVIO_VISTO,
            ['informeid' => $informeid, 'userid' => $userid],
            'id, ultimoreenvioid'
        );
        $agora = time();
        if ($existente) {
            if ((int) $existente->ultimoreenvioid >= $ultimo) {
                return;
            }
            $DB->update_record(self::TABELA_REENVIO_VISTO, (object) [
                'id' => (int) $existente->id,
                'ultimoreenvioid' => $ultimo,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            return;
        }
        $DB->insert_record(self::TABELA_REENVIO_VISTO, (object) [
            'informeid' => $informeid,
            'userid' => $userid,
            'ultimoreenvioid' => $ultimo,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Informações acrescentadas ao informe durante a análise.
     *
     * O responsável pela análise e quem encaminhou o informe trocam informações
     * enquanto a análise corre: cada um acrescenta uma informação (input) e
     * reenvia o informe ao outro. O informe não sai da caixa de entrada do
     * analista e, concluída a análise, o fluxo segue normalmente (§11).
     *
     * @param int $informeid
     * @return array<int, array>
     */
    public static function reenvios(int $informeid): array {
        global $DB;
        if ($informeid <= 0) {
            return [];
        }
        return self::montar_reenvios($DB->get_records(self::TABELA_REENVIO, ['informeid' => $informeid], 'id'));
    }

    /**
     * Quantas informações cada informe recebeu durante a análise.
     *
     * Uma consulta para a lista inteira (Relatório de informes), nunca uma por linha.
     *
     * @param int[] $informeids
     * @return array<int, int> informeid => quantidade
     */
    public static function contagens(array $informeids): array {
        global $DB;
        $ids = comum::ids_array($informeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ct');
        return $DB->get_records_sql_menu(
            "SELECT informeid, COUNT(id) FROM {" . self::TABELA_REENVIO . "} WHERE informeid $insql GROUP BY informeid",
            $params
        );
    }

    /**
     * Formata as linhas das informações acrescentadas, resolvendo os nomes em uma consulta.
     *
     * @param array $registros registros da tabela
     * @return array<int, array>
     */
    private static function montar_reenvios(array $registros): array {
        if (!$registros) {
            return [];
        }
        $ids = [];
        foreach ($registros as $registro) {
            $ids[] = (int) $registro->userid;
            $ids[] = (int) $registro->destinatarioid;
        }
        $nomes = usuarios::nomes_por_ids($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $saida[] = [
                'id' => (int) $registro->id,
                'info' => (int) $registro->informeid,
                'title' => (string) $registro->title,
                'texto' => (string) $registro->texto,
                'userid' => (int) $registro->userid,
                'usuario' => $nomes[(int) $registro->userid] ?? '',
                'destinatarioid' => (int) $registro->destinatarioid,
                'destinatario' => $nomes[(int) $registro->destinatarioid] ?? '',
                'timecreated' => (int) $registro->timecreated,
            ];
        }
        return $saida;
    }

    /**
     * Registro do informe, com o que autoriza a troca de informações.
     *
     * @param int $informeid
     * @return \stdClass|null
     */
    private static function registro_reenvio(int $informeid): ?\stdClass {
        global $DB;
        if ($informeid <= 0) {
            return null;
        }
        $registro = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $informeid, 'modalidade' => self::MODALIDADE],
            'id, usermodified, arquivadaem',
            IGNORE_MISSING
        );
        return $registro ?: null;
    }

    /**
     * Indica se o usuário pode acrescentar uma informação e reenviar o informe.
     *
     * Quem participa são as duas pontas do fluxo: quem encaminhou o informe e o
     * responsável pela etapa de análise atual. Arquivado, o informe não recebe mais
     * informações.
     *
     * @param int $informeid
     * @param int $userid
     * @return bool
     */
    public static function pode_reenviar(int $informeid, int $userid): bool {
        $informe = self::registro_reenvio($informeid);
        // Sem análise pendente o informe já está analisado: a troca de informações
        // termina aí, antes do arquivamento.
        if (!$informe || (int) $informe->arquivadaem > 0 || self::analise_concluida($informeid)) {
            return false;
        }
        if ((int) $informe->usermodified === $userid) {
            return true;
        }
        return tarefas::pode_concluir($informeid, $userid, tarefas::ANALISE);
    }

    /**
     * Destinatário do reenvio: sempre a outra ponta do fluxo.
     *
     * O analista devolve o informe a quem o encaminhou; quem encaminhou reenvia ao
     * responsável pela análise atual.
     *
     * @param int $informeid
     * @param int $userid
     * @return int id do destinatário; 0 quando não há para quem reenviar
     */
    /**
     * Indica se a análise do informe já foi concluída.
     *
     * Sem nenhuma etapa de análise pendente, todas as análises foram concluídas:
     * o informe está analisado e não recebe mais informações, mesmo antes do
     * arquivamento (§11).
     *
     * @param int $informeid
     * @return bool
     */
    public static function analise_concluida(int $informeid): bool {
        global $DB;
        if ($informeid <= 0) {
            return false;
        }
        $analises = $DB->count_records(tarefas::TABELA_ETAPA, [
            'enqueteid' => $informeid,
            'tipo' => tarefas::ANALISE,
        ]);
        if ($analises === 0) {
            return false;
        }
        return !$DB->record_exists(tarefas::TABELA_ETAPA, [
            'enqueteid' => $informeid,
            'tipo' => tarefas::ANALISE,
            'situacao' => tarefas::PENDENTE,
        ]);
    }

    /**
     * Destinatário do reenvio de informação: o criador ou o analista da etapa atual.
     *
     * @param int $informeid id do informe
     * @param int $userid quem reenvia
     * @return int id do destinatário (0 quando não há)
     */
    public static function destinatario_reenvio(int $informeid, int $userid): int {
        $informe = self::registro_reenvio($informeid);
        if (!$informe) {
            return 0;
        }
        $criador = (int) $informe->usermodified;
        if ($userid !== $criador) {
            return $criador;
        }
        $etapa = tarefas::etapa_atual($informeid);
        $analista = $etapa && $etapa->tipo === tarefas::ANALISE ? (int) $etapa->userid : 0;
        return $analista === $userid ? 0 : $analista;
    }

    /**
     * Acrescenta uma informação ao informe e o reenvia para a outra ponta do fluxo.
     *
     * Nada muda nas caixas: o informe continua na entrada do analista (§11), só o
     * conteúdo dele ganha a nova informação. A trilha de auditoria é da API.
     *
     * @param int $informeid
     * @param int $userid quem acrescentou
     * @param string $titulo rótulo da informação (vazio gera "Informação N")
     * @param string $texto a informação
     * @return array id, destinatarioid, reenvios
     */
    public static function reenviar(int $informeid, int $userid, string $titulo, string $texto): array {
        global $DB;
        $informe = self::registro_reenvio($informeid);
        if (!$informe) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        if ((int) $informe->arquivadaem > 0) {
            throw new \moodle_exception('erro_informe_reenvio_arquivado', 'local_gestaoacademica');
        }
        // Análise concluída: o informe já está analisado e segue para o
        // arquivamento, sem novas informações (§11).
        if (self::analise_concluida($informeid)) {
            throw new \moodle_exception('erro_informe_reenvio_analisada', 'local_gestaoacademica');
        }
        if (!self::pode_reenviar($informeid, $userid)) {
            throw new \moodle_exception('erro_informe_reenvio_permissao', 'local_gestaoacademica');
        }
        $texto = trim($texto);
        if ($texto === '') {
            throw new \moodle_exception('erro_informe_reenvio_texto', 'local_gestaoacademica');
        }
        $destinatario = self::destinatario_reenvio($informeid, $userid);
        if ($destinatario <= 0) {
            throw new \moodle_exception('erro_informe_reenvio_destinatario', 'local_gestaoacademica');
        }
        $titulo = trim($titulo);
        if ($titulo === '') {
            $titulo = 'Informação ' . (count(self::reenvios($informeid)) + 1);
        }
        $agora = time();
        $id = (int) $DB->insert_record(self::TABELA_REENVIO, (object) [
            'informeid' => $informeid,
            'userid' => $userid,
            'destinatarioid' => $destinatario,
            'title' => \core_text::substr($titulo, 0, 80),
            'texto' => $texto,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
        // Quem acrescentou já leu a própria informação: sem isso o selo da Caixa
        // acenderia também para o autor.
        self::marcar_reenvios_vistos($informeid, $userid);
        return [
            'id' => $id,
            'destinatarioid' => $destinatario,
            'reenvios' => self::reenvios($informeid),
        ];
    }

    /**
     * Campos do informe com as informações acrescentadas durante a análise.
     *
     * As informações trocadas fazem parte do conteúdo do informe: entram depois
     * dos campos da modalidade, como linha única (`input`), em todas as telas que
     * já desenham `informecampos` (§12).
     *
     * @param int $informeid
     * @param mixed $campos JSON do snapshot da modalidade
     * @return array<int, array{ordem: int, nome: string, tipo: string, valor: string}>
     */
    public static function campos_com_reenvios(int $informeid, $campos): array {
        $saida = self::decodificar_campos($campos);
        foreach (self::reenvios($informeid) as $reenvio) {
            $saida[] = [
                'ordem' => count($saida) + 1,
                'nome' => (string) $reenvio['title'],
                'tipo' => 'input',
                'valor' => (string) $reenvio['texto'],
            ];
        }
        return $saida;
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
            throw new \moodle_exception(
                'erro_arquivo_tipo',
                'local_gestaoacademica',
                '',
                implode(', ', self::EXTENSOES)
            );
        }
    }
}
