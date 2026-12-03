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
    public const PREFIXO_INFORME = 'Formulário_';
    /** Prefixo do código da modalidade de check-list. */
    public const PREFIXO_MODALIDADE = 'Modalidade_de_check-list_';
    /** Tabela da modalidade de check-list. */
    public const TABELA_MODALIDADE = 'local_gestaoacademica_informe_modalidade';
    /** Prefixo do código da modalidade de formulário (áreas de texto). */
    /**
     * A modalidade de informe é identificado pelo próprio código (não há campo Nome):
     * o prefixo é o rótulo legível mostrado nas listas e nos seletores.
     */
    public const PREFIXO_MODALIDADE_TEXTO = 'Modalidade_de_formulário_';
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
     * Tipos de campo do informe, como na modalidade de enquete: `texto` é a textarea,
     * `input` é a linha de texto livre, `numero` aceita só números, `arquivo` é o
     * upload, `data` é a data (aaaa-mm-dd) e `legenda` é a lista suspensa com as
     * legendas marcadas para o serviço **Informe** (§16) e `rotulo` é o texto de
     * apoio, sem valor (também nasce do rótulo da modalidade do tipo Enquete). O
     * tipo é do **campo**, não do valor.
     */
    public const TIPOS_CAMPO_FORMULARIO = ['texto', 'input', 'numero', 'arquivo', 'data', 'legenda', 'curricular', 'rotulo'];
    /**
     * Tipos que só nascem das perguntas da modalidade do tipo **Enquete**: escolha
     * entre as alternativas da pergunta (5 alternativas, escala de 1 a 10 e Likert).
     */
    public const TIPOS_CAMPO_PERGUNTA = ['alternativas5', 'escala10', 'likert5'];
    /** Todos os tipos lidos do snapshot e da modalidade. */
    public const TIPOS_CAMPO = [
        'texto', 'input', 'numero', 'arquivo', 'data', 'legenda', 'curricular',
        'alternativas5', 'escala10', 'likert5', 'rotulo',
    ];
    /**
     * Tipo da modalidade de formulário: **formulario** (colunas e campos montados
     * na grade) ou **enquete** (páginas e perguntas, como a modalidade de enquete,
     * respondidas pelo usuário que acompanha o fluxo).
     */
    public const NATUREZAS = ['formulario', 'enquete'];
    /** Pergunta da enquete → tipo do campo do formulário. */
    public const CAMPO_DA_PERGUNTA = [
        'curta' => 'input',
        'longa' => 'texto',
        'numerica' => 'numero',
        'alternativas5' => 'alternativas5',
        'escala10' => 'escala10',
        'likert5' => 'likert5',
        'rotulo' => 'rotulo',
    ];
    /** Limite do enunciado de uma pergunta copiado para o rótulo do campo. */
    public const MAX_ENUNCIADO = 1000;
    /**
     * Quem preenche o campo: quem encaminha o informe (padrão) ou o usuário que
     * acompanha o fluxo. A marcação só vale com a modalidade de fluxo "Fora do
     * fluxo" (§11).
     */
    public const RESPONSAVEIS_CAMPO = ['encaminhador', 'acompanhante'];
    /** Título da coluna única das modalidades antigas (e da importação sem coluna). */
    public const COLUNA_PADRAO = 'Formulário';
    /** Limite de caracteres do título de uma coluna. */
    public const MAX_TITULO_COLUNA = 80;
    /** Limite de colunas por modalidade (proteção do payload). */
    public const MAX_COLUNAS = 20;
    /** Limite de informes criados de uma vez pelo envio por subturma. */
    public const MAX_LOTE = 200;
    /** Avaliados no máximo por pergunta (metadado da pergunta). */
    public const MAX_AVALIADOS = 60;
    /** Limite de campos por coluna. */
    public const MAX_CAMPOS = 50;
    /** Área de arquivos do anexo. */
    public const FILEAREA = 'informe';
    /** Área de arquivos dos uploads dos campos, com um diretório por campo. */
    public const FILEAREA_CAMPOS = 'informecampo';
    /** Prefixo do diretório de cada campo de upload. */
    public const PASTA_CAMPO = 'campo-';
    /** Extensões aceitas nos campos de upload (as mesmas do anexo). */
    public const EXTENSOES_CAMPO = ['.pdf', '.doc', '.docx', '.odt', '.jpg', '.jpeg', '.png'];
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
        // A modalidade de formulário que herda a check-list também a usa (§11).
        if (
            $DB->record_exists(enquetes::TABELA_ENQUETE, ['informemodalidadeid' => $id])
                || $DB->record_exists(self::TABELA_MODALIDADE_TEXTO, ['informemodalidadeid' => $id])
                || $DB->record_exists(publicacoes::TABELA_MODALIDADE, ['informemodalidadeid' => $id])
        ) {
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
     * Perfil da modalidade de informe a partir de um token (chave ou rótulo).
     *
     * O gestor não é um perfil marcável: ele sempre vê todas as modalidades, como
     * vê todo o plugin (§15).
     *
     * @param string $token
     * @return string chave do perfil; '' quando o token não é um perfil marcável
     */
    public static function perfil_por_token(string $token): string {
        return comum::perfil_por_token($token);
    }

    /**
     * Normaliza a lista de perfis da modalidade (array ou texto com | , ;).
     *
     * Sem perfis marcados a modalidade aparece para todos (§11).
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizar_perfis($valor): array {
        return comum::normalizar_perfis($valor);
    }

    /**
     * Perfis gravados na modalidade (JSON em coluna de texto).
     *
     * @param mixed $valor
     * @return string[]
     */
    private static function perfis_da_modalidade($valor): array {
        return comum::perfis_gravados($valor);
    }

    /**
     * A modalidade aparece para o usuário na escolha do informe?
     *
     * O gestor vê todas; sem perfis marcados a modalidade é de todos; com perfis,
     * é de quem tem ao menos um deles.
     *
     * @param string[] $perfis
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function perfil_alcanca(array $perfis, int $userid = 0): bool {
        return comum::perfil_alcanca($perfis, $userid);
    }

    /**
     * Modalidades de informe (áreas de texto) cadastrados, com as áreas na ordem.
     *
     * @param bool $paraescolha recorta a lista pelos perfis que veem a modalidade
     * @param int $userid usuário da escolha (0 = sessão)
     * @return array
     */
    public static function listar_modalidades_texto(bool $paraescolha = false, int $userid = 0): array {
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
        // Modalidades de check-list herdadas pelas modalidades, em uma consulta:
        // o formulário mostra o nome e os itens da check-list herdada.
        $checklists = [];
        $idschecklist = array_values(array_unique(array_filter(array_map(
            static fn($modalidade): int => (int) ($modalidade->informemodalidadeid ?? 0),
            $modalidades
        ))));
        if ($idschecklist) {
            foreach ($DB->get_records_list(self::TABELA_MODALIDADE, 'id', $idschecklist, '', 'id, title, itens') as $item) {
                $checklists[(int) $item->id] = [
                    'nome' => (string) $item->title,
                    'itens' => tarefas::normalizar_checklist(json_decode((string) ($item->itens ?? ''), true) ?: []),
                ];
            }
        }
        $perguntaspor = [];
        $todosavaliados = [];
        foreach ($modalidades as $modalidade) {
            $perguntas = self::natureza($modalidade->natureza ?? '') === 'enquete'
                ? (json_decode((string) ($modalidade->perguntas ?? ''), true) ?: [])
                : [];
            $perguntaspor[(int) $modalidade->id] = $perguntas;
            foreach ($perguntas as $pergunta) {
                $todosavaliados = array_merge($todosavaliados, comum::ids_array($pergunta['avaliadoids'] ?? []));
            }
        }
        $nomesavaliados = usuarios::nomes_por_ids($todosavaliados);
        $removido = get_string('usuario_removido', 'local_gestaoacademica');
        $comavaliados = static function (array $perguntas) use ($nomesavaliados, $removido): array {
            return array_map(static function ($pergunta) use ($nomesavaliados, $removido) {
                if (!is_array($pergunta)) {
                    return $pergunta;
                }
                $ids = comum::ids_array($pergunta['avaliadoids'] ?? []);
                if ($ids) {
                    $pergunta['avaliadoids'] = $ids;
                    $pergunta['avaliados'] = array_map(static fn(int $uid): array => [
                        'id' => $uid,
                        'nome' => $nomesavaliados[$uid] ?? $removido,
                    ], $ids);
                }
                return $pergunta;
            }, $perguntas);
        };
        $lista = array_values(array_map(static fn($modalidade): array => [
            'id' => (int) $modalidade->id,
            'name' => (string) $modalidade->title,
            'title' => (string) $modalidade->title,
            // Check-list herdada pelo formulário (0 = sem check-list).
            'informemodalidadeid' => isset($checklists[(int) ($modalidade->informemodalidadeid ?? 0)])
                ? (int) $modalidade->informemodalidadeid : 0,
            'checklistnome' => (string) ($checklists[(int) ($modalidade->informemodalidadeid ?? 0)]['nome'] ?? ''),
            'checklistitens' => $checklists[(int) ($modalidade->informemodalidadeid ?? 0)]['itens'] ?? [],
            // Tipo da modalidade: formulário (grade de campos) ou enquete (perguntas).
            'natureza' => self::natureza($modalidade->natureza ?? ''),
            'perguntas' => $comavaliados($perguntaspor[(int) $modalidade->id] ?? []),
            // Peso da modalidade como instrumento de avaliação (consolidação das notas).
            'pesoinstrumento' => (float) ($modalidade->pesoinstrumento ?? 1),
            'colunas' => self::decodificar_colunas($modalidade->colunas ?? ''),
            'areas' => self::decodificar_areas($modalidade->areas ?? ''),
            'tipoid' => (int) ($modalidade->tipoid ?? 0),
            'tiponome' => (string) ($tipos[(int) ($modalidade->tipoid ?? 0)]['nome'] ?? ''),
            // Perfis que podem selecionar a modalidade na escolha (vazio = todos).
            'perfis' => self::perfis_da_modalidade($modalidade->perfis ?? ''),
            // Informações pessoais: o conteúdo dos formulários fica só com o
            // acompanhante e os perfis da modalidade (§11).
            'pessoal' => !empty($modalidade->pessoal),
            // Fila herdada, com o nome do responsável de cada tarefa.
            'tarefas' => $tipos[(int) ($modalidade->tipoid ?? 0)]['tarefas'] ?? [],
            'timecreated' => (int) $modalidade->timecreated,
            'timemodified' => (int) $modalidade->timemodified,
            'arquivado' => !empty($modalidade->arquivado),
        ], $modalidades));
        if (!$paraescolha) {
            return $lista;
        }
        return array_values(array_filter(
            $lista,
            static fn(array $modalidade): bool => self::perfil_alcanca($modalidade['perfis'], $userid)
        ));
    }

    /**
     * Uma modalidade de informe pelo id, no formato da lista (detalhe somente leitura).
     *
     * O detalhe é da gestão e mostra todos os perfis gravados, sem o recorte da
     * escolha: quem já está na lista de Cadastrados vê a modalidade inteira.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_modalidade_texto(int $id): array {
        foreach (self::listar_modalidades_texto() as $modalidade) {
            if ((int) $modalidade['id'] === $id) {
                return ['entidade' => 'modalidade'] + $modalidade;
            }
        }
        throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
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
        // As **colunas** são o modelo da tela (título + campos) e a lista plana `areas`
        // continua derivada delas, porque as telas e o CSV antigos a consomem.
        // "Fora do fluxo" permite marcar, campo a campo, quem preenche: o usuário
        // que acompanha o fluxo ou quem encaminha o informe (§11). Fora desse fluxo
        // a marcação não vale e todos os campos ficam com quem encaminha.
        $forafluxo = tarefas::fora_do_fluxo($tipoid);
        // Tipo da modalidade: sem a chave (CSV, telas antigas) a edição preserva o
        // gravado e o cadastro novo nasce Formulário.
        $natureza = array_key_exists('natureza', $dados)
            ? (string) $dados['natureza']
            : ($id > 0 ? (string) $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'natureza', ['id' => $id]) : 'formulario');
        if (!in_array($natureza, self::NATUREZAS, true)) {
            $natureza = 'formulario';
        }
        // Tipo Enquete: a modalidade de fluxo não pode ser "Fora do fluxo" (a enquete
        // não tem acompanhante); a tela já só oferece as demais (§11).
        if ($natureza === 'enquete' && $forafluxo) {
            throw new \moodle_exception('erro_modalidade_enquete_fora_do_fluxo', 'local_gestaoacademica');
        }
        // Peso da modalidade como instrumento de avaliação (só a Enquete): pesa as
        // notas dela contra as de outras modalidades na consolidação. Sem a chave a
        // edição preserva e o cadastro novo nasce 1.
        $pesoinstrumento = null;
        if (array_key_exists('pesoinstrumento', $dados)) {
            $texto = str_replace(',', '.', trim((string) $dados['pesoinstrumento']));
            $pesoinstrumento = $texto === '' ? 1.0 : (is_numeric($texto) ? (float) $texto : -1.0);
            if ($pesoinstrumento <= 0 || $pesoinstrumento > 100 || abs(round($pesoinstrumento, 2) - $pesoinstrumento) > 1e-9) {
                throw new \moodle_exception('erro_modalidade_peso_instrumento', 'local_gestaoacademica');
            }
        }
        $perguntas = [];
        if ($natureza === 'enquete') {
            // A Enquete aceita qualquer modalidade de fluxo do formulário: ela vai a
            // vários destinatários e não tem acompanhante, então "Fora do fluxo" não
            // muda nada nela (§11).
            // As perguntas são as da modalidade de enquete (mesma validação); sem a
            // chave (CSV) a edição preserva as gravadas.
            $perguntas = enquetes::validar_perguntas(
                array_key_exists('perguntas', $dados)
                    ? $dados['perguntas']
                    : (json_decode((string) ($id > 0
                        ? $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'perguntas', ['id' => $id]) : ''), true) ?: []),
                array_key_exists('perguntas', $dados) ? $userid : 0
            );
            $colunas = self::colunas_de_perguntas($perguntas);
        } else {
            $colunas = self::normalizar_colunas($dados['colunas'] ?? [], $dados['areas'] ?? [], $forafluxo);
        }
        $areas = self::areas_das_colunas($colunas);
        // Modalidade sem campo nenhum não tem o que reproduzir no informe: a mesma regra
        // da tela e da importação CSV.
        if (!$areas) {
            throw new \moodle_exception('erro_modalidade_informe_campos', 'local_gestaoacademica');
        }
        // O campo do tipo `legenda` só tem o que oferecer com ao menos uma legenda
        // marcada para o serviço Informe: bloquear aqui evita um formulário com a
        // lista suspensa vazia (§16).
        if (self::tem_campo_legenda($areas) && !legendas::listar(legendas::SERVICO_INFORME)) {
            throw new \moodle_exception('erro_modalidade_informe_sem_legendas', 'local_gestaoacademica');
        }
        comum::exigir_perfis($dados, $id);
        // Informações pessoais (só "Fora do fluxo" e tipo Formulário): sem a chave
        // (CSV) a edição preserva a marcação gravada e o cadastro novo nasce sem ela.
        $pessoal = array_key_exists('pessoal', $dados)
            ? !empty($dados['pessoal'])
            : ($id > 0 && !empty($DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'pessoal', ['id' => $id])));
        if ($pessoal) {
            $perfisfinais = array_key_exists('perfis', $dados)
                ? self::normalizar_perfis($dados['perfis'])
                : ($id > 0 ? comum::perfis_gravados(
                    $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'perfis', ['id' => $id])
                ) : []);
            self::validar_pessoal($perfisfinais, $tipoid, $natureza);
        }
        // Campo de legenda das categorias Acontecimentos pessoais ou profissionais:
        // a modalidade precisa ter as **informações pessoais** marcadas — é ela que
        // guarda esses dados com o acompanhante e os perfis da modalidade (§11).
        if (self::tem_campo_restrito($areas) && !$pessoal) {
            throw new \moodle_exception('erro_legenda_restrita_pessoal', 'local_gestaoacademica');
        }
        // Modalidade de check-list herdada pelo formulário: opcional (0 = sem
        // check-list). Sem a chave no payload (CSV, que não tem a coluna) a edição
        // preserva a gravada e o cadastro novo nasce sem check-list.
        $comchecklist = array_key_exists('informemodalidadeid', $dados);
        $checklistid = (int) ($dados['informemodalidadeid'] ?? 0);
        if ($checklistid > 0 && !$DB->record_exists(self::TABELA_MODALIDADE, ['id' => $checklistid])) {
            throw new \moodle_exception('erro_modalidade_checklist_invalido', 'local_gestaoacademica');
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
            $registro = comum::com_arquivado([
                'id' => $id,
                'title' => \core_text::substr($codigo, 0, 80),
                'colunas' => json_encode($colunas, JSON_UNESCAPED_UNICODE),
                'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
                'natureza' => $natureza,
                'perguntas' => $perguntas ? json_encode($perguntas, JSON_UNESCAPED_UNICODE) : null,
                'tipoid' => $tipoid,
                'pessoal' => $pessoal ? 1 : 0,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ], $dados);
            if ($comchecklist) {
                $registro->informemodalidadeid = $checklistid;
            }
            if ($pesoinstrumento !== null) {
                $registro->pesoinstrumento = $pesoinstrumento;
            }
            // Os perfis só mudam quando a tela os manda: o CSV antigo e os
            // fixtures preservam a marcação gravada (§11).
            if (array_key_exists('perfis', $dados)) {
                $registro->perfis = json_encode(
                    self::normalizar_perfis($dados['perfis']),
                    JSON_UNESCAPED_UNICODE
                );
            }
            $DB->update_record(self::TABELA_MODALIDADE_TEXTO, $registro);
            return $id;
        }

        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = self::proximo_codigo('modalidadetexto');
        }
        comum::garantir_codigo_unico(self::TABELA_MODALIDADE_TEXTO, $codigo);
        return (int) $DB->insert_record(self::TABELA_MODALIDADE_TEXTO, comum::com_arquivado([
            'title' => \core_text::substr($codigo, 0, 80),
            'colunas' => json_encode($colunas, JSON_UNESCAPED_UNICODE),
            'areas' => json_encode($areas, JSON_UNESCAPED_UNICODE),
            'natureza' => $natureza,
            'perguntas' => $perguntas ? json_encode($perguntas, JSON_UNESCAPED_UNICODE) : null,
            'tipoid' => $tipoid,
            'informemodalidadeid' => $checklistid,
            'pesoinstrumento' => $pesoinstrumento ?? 1.0,
            'perfis' => json_encode(self::normalizar_perfis($dados['perfis'] ?? []), JSON_UNESCAPED_UNICODE),
            'pessoal' => $pessoal ? 1 : 0,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ], $dados));
    }

    /**
     * Tipo gravado da modalidade de formulário; vazio ou desconhecido é Formulário.
     *
     * @param mixed $valor
     * @return string formulario|enquete
     */
    public static function natureza($valor): string {
        return in_array((string) $valor, self::NATUREZAS, true) ? (string) $valor : 'formulario';
    }

    /**
     * Perguntas do formulário do tipo Enquete, no formato da modalidade de enquete
     * (`{pagina, ordem, tipo, enunciado, alternativas}`), refeitas do **snapshot**
     * dos campos: editar a modalidade depois não muda o formulário já enviado. A
     * página é a linha da coluna "Página N".
     *
     * @param \stdClass $informe registro da `_enquete`
     * @param bool $comnomes resolve os nomes dos avaliados de cada pergunta Likert
     * @return array
     */
    public static function perguntas_do_informe(\stdClass $informe, bool $comnomes = false): array {
        $tipos = array_flip(self::CAMPO_DA_PERGUNTA);
        $perguntas = [];
        $todosavaliados = [];
        foreach (self::decodificar_campos($informe->campos ?? '') as $campo) {
            $tipo = (string) ($tipos[(string) $campo['tipo']] ?? 'curta');
            $pergunta = [
                'pagina' => max(1, (int) ($campo['linha'] ?? 1)),
                'ordem' => count($perguntas) + 1,
                'tipo' => $tipo,
                'enunciado' => (string) $campo['nome'],
                'alternativas' => $campo['alternativas'] ?? [],
            ];
            if ($tipo === 'likert5') {
                $pergunta['pesos'] = enquetes::PESOS_LIKERT;
            }
            // Metadados curriculares da pergunta (relacionamentos do "Relacionar com").
            if (is_array($campo['curriculares'] ?? null) && !in_array($tipo, enquetes::TIPOS_SEM_RELACAO, true)) {
                $pergunta['curriculares'] = $campo['curriculares'];
            }
            // Avaliados de qualquer pergunta respondível (o rótulo não tem).
            $avaliadoids = in_array($tipo, enquetes::TIPOS_SEM_RELACAO, true)
                ? [] : comum::ids_array($campo['avaliadoids'] ?? []);
            if ($avaliadoids) {
                $pergunta['avaliadoids'] = $avaliadoids;
                $todosavaliados = array_merge($todosavaliados, $avaliadoids);
            }
            if (is_array($campo['relacao'] ?? null)) {
                $pergunta['relacao'] = $campo['relacao'];
            }
            $perguntas[] = $pergunta;
        }
        if ($comnomes && $todosavaliados) {
            $nomes = usuarios::nomes_por_ids($todosavaliados);
            $removido = get_string('usuario_removido', 'local_gestaoacademica');
            foreach ($perguntas as &$pergunta) {
                if (!empty($pergunta['avaliadoids'])) {
                    $pergunta['avaliados'] = array_map(static fn(int $uid): array => [
                        'id' => $uid,
                        'nome' => $nomes[$uid] ?? $removido,
                    ], $pergunta['avaliadoids']);
                }
            }
            unset($pergunta);
        }
        return $perguntas;
    }

    /**
     * Respostas do formulário do tipo Enquete, uma por destinatário, no formato de
     * `relatorios::respostas()` (as telas de Análise e Arquivo desenham as duas
     * do mesmo jeito).
     *
     * @param \stdClass $informe registro da `_enquete`
     * @return array
     */
    public static function respostas_do_informe(\stdClass $informe, int $userid = 0): array {
        global $DB;
        $perguntas = self::perguntas_do_informe($informe);
        // Com `$userid`, só as respostas desse destinatário (ele lendo as próprias, §11).
        $filtro = ['enqueteid' => (int) $informe->id] + ($userid > 0 ? ['userid' => $userid] : []);
        $registros = $DB->get_records(enquetes::TABELA_RESPOSTA, $filtro, 'timecreated DESC, id DESC');
        $avaliadosperguntas = [];
        foreach ($perguntas as $pergunta) {
            if (!empty($pergunta['avaliadoids'])) {
                $avaliadosperguntas = array_merge($avaliadosperguntas, $pergunta['avaliadoids']);
            }
        }
        // Os avaliados de cada pergunta Likert são nomeados junto dos respondentes.
        $nomes = usuarios::nomes_por_ids(array_merge(
            array_map(static fn($r): int => (int) $r->userid, $registros),
            $avaliadosperguntas
        ));
        $removido = get_string('usuario_removido', 'local_gestaoacademica');
        $saida = [];
        foreach ($registros as $registro) {
            $respostas = json_decode((string) $registro->respostas, true) ?: [];
            $itens = [];
            foreach ($perguntas as $indice => $pergunta) {
                if ($pergunta['tipo'] === 'rotulo') {
                    continue;
                }
                $resposta = trim((string) (is_array($respostas[$indice] ?? null) ? '' : ($respostas[$indice] ?? '')));
                $item = ['ordem' => $pergunta['ordem'], 'tipo' => $pergunta['tipo'],
                    'enunciado' => $pergunta['enunciado'], 'resposta' => $resposta];
                if ($pergunta['tipo'] === 'likert5' && $resposta !== '') {
                    $item['peso'] = (int) (enquetes::PESOS_LIKERT[$resposta] ?? 0);
                }
                // Sobre quem a pergunta é (metadado da pergunta Likert 5).
                if (!empty($pergunta['avaliadoids'])) {
                    $item['avaliados'] = array_map(
                        static fn(int $uid): string => $nomes[$uid] ?? $removido,
                        $pergunta['avaliadoids']
                    );
                }
                $itens[] = $item;
            }
            $saida[] = [
                'id' => (int) $registro->id,
                'enquete' => ['id' => (int) $informe->id, 'name' => (string) $informe->title, 'title' => (string) $informe->title],
                'anonima' => false,
                'usuario' => $nomes[(int) $registro->userid] ?? $removido,
                'timecreated' => (int) $registro->timecreated,
                'itens' => $itens,
            ];
        }
        return $saida;
    }

    /**
     * Turmas (com os membros nomeados, sem e-mail) que filtram a escolha dos
     * **avaliados** de uma pergunta Likert 5 da modalidade de formulário do tipo
     * Enquete — o filtro é só da tela; a pergunta grava os usuários.
     *
     * Com a leitura do plugin (`view`), todas as turmas não arquivadas; sem ela,
     * só as turmas de que o usuário participa — o id da turma sozinho não abre os
     * membros de outra turma (GA-03).
     *
     * @param int $userid quem cadastra a modalidade
     * @return array<int, array{id: int, title: string, membros: array}>
     */
    public static function turmas_para_avaliacao(int $userid): array {
        global $DB;
        $turmas = capabilities::can_view()
            ? $DB->get_records('local_gestaoacademica_turma', ['arquivado' => 0], 'title ASC, id ASC', 'id, title')
            : ($DB->get_records_list('local_gestaoacademica_turma', 'id', gestor::turmas_do_usuario($userid) ?: [0],
                'title ASC, id ASC', 'id, title, arquivado'));
        $saida = [];
        foreach ($turmas as $turma) {
            if (!empty($turma->arquivado)) {
                continue;
            }
            $membros = gestor::participantes_das_turmas([(int) $turma->id]);
            $nomes = usuarios::nomes_por_ids($membros);
            $lista = [];
            foreach ($membros as $uid) {
                if (isset($nomes[$uid])) {
                    $lista[] = ['id' => $uid, 'nome' => $nomes[$uid]];
                }
            }
            usort($lista, static fn(array $a, array $b): int => strcmp($a['nome'], $b['nome']));
            $saida[] = ['id' => (int) $turma->id, 'title' => (string) $turma->title, 'membros' => $lista];
        }
        return $saida;
    }

    /**
     * Ids de usuários citados como avaliados nas perguntas Likert das modalidades
     * de formulário ou nos snapshots dos formulários enviados (privacidade).
     *
     * @return int[]
     */
    public static function avaliados_citados(): array {
        global $DB;
        $ids = [];
        foreach ($DB->get_records(self::TABELA_MODALIDADE_TEXTO, null, '', 'id, perguntas') as $m) {
            foreach (json_decode((string) ($m->perguntas ?? ''), true) ?: [] as $p) {
                if (is_array($p)) {
                    $ids = array_merge($ids, comum::ids_array($p['avaliadoids'] ?? []));
                }
            }
        }
        foreach ($DB->get_records(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE], '', 'id, campos') as $e) {
            foreach (json_decode((string) ($e->campos ?? ''), true) ?: [] as $c) {
                if (is_array($c)) {
                    $ids = array_merge($ids, comum::ids_array($c['avaliadoids'] ?? []));
                }
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Remove um usuário (ou todos, quando `$userid === 0`) dos avaliados por
     * pergunta Likert nas modalidades de formulário e nos snapshots enviados.
     *
     * @param int $userid usuário a remover; 0 limpa todos
     */
    /**
     * Cascata da exclusão de um curso, unidade, ementa ou conteúdo curricular: tira o
     * id dos metadados curriculares das perguntas das modalidades de formulário (as
     * listas que ficam vazias saem). Os snapshots dos formulários enviados ficam como
     * histórico; a leitura ignora o id que sumiu.
     *
     * @param string $coluna cursoids, unidadeids, ementaids ou conteudoids
     * @param int $id registro excluído
     */
    public static function remover_curricular(string $coluna, int $id): void {
        global $DB;
        if (!isset(enquetes::METADADOS_PERGUNTA[$coluna]) || $id <= 0) {
            return;
        }
        $limpar = static function (array $lista) use ($coluna, $id): array {
            $mudou = false;
            foreach ($lista as &$item) {
                if (!is_array($item) || !is_array($item['curriculares'] ?? null)) {
                    continue;
                }
                $ids = comum::ids_array($item['curriculares'][$coluna] ?? []);
                if (!in_array($id, $ids, true)) {
                    continue;
                }
                $mudou = true;
                $restantes = array_values(array_filter($ids, static fn(int $i): bool => $i !== $id));
                if ($restantes) {
                    $item['curriculares'][$coluna] = $restantes;
                } else {
                    unset($item['curriculares'][$coluna]);
                }
                if (!$item['curriculares']) {
                    unset($item['curriculares']);
                }
            }
            unset($item);
            return [$lista, $mudou];
        };
        foreach ($DB->get_records(self::TABELA_MODALIDADE_TEXTO, null, '', 'id, perguntas, colunas, areas') as $m) {
            $update = ['id' => (int) $m->id];
            foreach (['perguntas', 'areas'] as $col) {
                $lista = json_decode((string) ($m->{$col} ?? ''), true);
                if (is_array($lista)) {
                    [$novos, $mudou] = $limpar($lista);
                    if ($mudou) {
                        $update[$col] = json_encode($novos, JSON_UNESCAPED_UNICODE);
                    }
                }
            }
            $colunas = json_decode((string) ($m->colunas ?? ''), true);
            if (is_array($colunas)) {
                $mudoucol = false;
                foreach ($colunas as &$c) {
                    if (is_array($c) && is_array($c['campos'] ?? null)) {
                        [$c['campos'], $mudou] = $limpar($c['campos']);
                        $mudoucol = $mudoucol || $mudou;
                    }
                }
                unset($c);
                if ($mudoucol) {
                    $update['colunas'] = json_encode($colunas, JSON_UNESCAPED_UNICODE);
                }
            }
            if (count($update) > 1) {
                $DB->update_record(self::TABELA_MODALIDADE_TEXTO, (object) $update);
            }
        }
    }

    public static function remover_avaliado(int $userid = 0): void {
        global $DB;
        $limpar = static function (array $lista) use ($userid): array {
            $mudou = false;
            foreach ($lista as &$item) {
                if (!is_array($item) || empty($item['avaliadoids']) || !is_array($item['avaliadoids'])) {
                    continue;
                }
                $ids = comum::ids_array($item['avaliadoids']);
                $novos = $userid > 0
                    ? array_values(array_filter($ids, static fn(int $id): bool => $id !== $userid))
                    : [];
                if ($novos !== $ids) {
                    $mudou = true;
                    if ($novos) {
                        $item['avaliadoids'] = $novos;
                    } else {
                        unset($item['avaliadoids']);
                    }
                }
            }
            unset($item);
            return [$lista, $mudou];
        };
        foreach ($DB->get_records(self::TABELA_MODALIDADE_TEXTO, null, '', 'id, perguntas, colunas, areas') as $m) {
            $update = ['id' => (int) $m->id];
            $gravar = false;
            foreach (['perguntas', 'areas'] as $col) {
                $lista = json_decode((string) ($m->{$col} ?? ''), true);
                if (!is_array($lista)) {
                    continue;
                }
                [$novos, $mudou] = $limpar($lista);
                if ($mudou) {
                    $update[$col] = json_encode($novos, JSON_UNESCAPED_UNICODE);
                    $gravar = true;
                }
            }
            $colunas = json_decode((string) ($m->colunas ?? ''), true);
            if (is_array($colunas)) {
                $mudoucol = false;
                foreach ($colunas as &$col) {
                    if (!is_array($col) || empty($col['campos']) || !is_array($col['campos'])) {
                        continue;
                    }
                    [$novoscampos, $mcampo] = $limpar($col['campos']);
                    if ($mcampo) {
                        $col['campos'] = $novoscampos;
                        $mudoucol = true;
                    }
                }
                unset($col);
                if ($mudoucol) {
                    $update['colunas'] = json_encode($colunas, JSON_UNESCAPED_UNICODE);
                    $gravar = true;
                }
            }
            if ($gravar) {
                $DB->update_record(self::TABELA_MODALIDADE_TEXTO, (object) $update);
            }
        }
        foreach ($DB->get_records(enquetes::TABELA_ENQUETE, ['modalidade' => self::MODALIDADE], '', 'id, campos') as $e) {
            $campos = json_decode((string) ($e->campos ?? ''), true);
            if (!is_array($campos)) {
                continue;
            }
            [$novos, $mudou] = $limpar($campos);
            if ($mudou) {
                $DB->set_field(enquetes::TABELA_ENQUETE, 'campos', json_encode($novos, JSON_UNESCAPED_UNICODE), ['id' => $e->id]);
            }
        }
    }

    /**
     * Tipo do formulário enviado: o da modalidade de formulário escolhida
     * (formulário sem modalidade — CSV, registros antigos — é Formulário).
     *
     * @param \stdClass $informe registro da `_enquete`
     * @return string formulario|enquete
     */
    public static function natureza_do_informe(\stdClass $informe): string {
        global $DB;
        $modalidadeid = (int) ($informe->informemodalidadetextoid ?? 0);
        return $modalidadeid > 0
            ? self::natureza($DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'natureza', ['id' => $modalidadeid]))
            : 'formulario';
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
     * Modalidade de check-list herdada pela modalidade de formulário (0 = sem).
     *
     * @param int $modalidadeid modalidade de formulário
     * @return int
     */
    public static function checklist_da_modalidade_texto(int $modalidadeid): int {
        global $DB;
        if ($modalidadeid <= 0) {
            return 0;
        }
        $checklistid = (int) $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'informemodalidadeid', ['id' => $modalidadeid]);
        // Check-list excluída depois de gravada: o formulário segue sem check-list.
        return $checklistid > 0 && $DB->record_exists(self::TABELA_MODALIDADE, ['id' => $checklistid]) ? $checklistid : 0;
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
        $registro = $DB->get_record(
            self::TABELA_MODALIDADE_TEXTO,
            ['id' => $modalidadeid],
            'id, areas, colunas',
            IGNORE_MISSING
        );
        if (!$registro) {
            throw new \moodle_exception('erro_modalidade_informe_invalido', 'local_gestaoacademica');
        }
        // Com colunas, a lista plana sai delas (cada campo leva o título da coluna);
        // sem colunas vale o `areas` das modalidades anteriores, sem coluna.
        $colunas = self::decodificar_colunas($registro->colunas ?? '');
        if ($colunas) {
            return self::areas_das_colunas($colunas);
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
                'nome' => \core_text::substr($nome, 0, $tipo === 'rotulo' ? self::MAX_ENUNCIADO : self::MAX_AREA),
                'tipo' => in_array($tipo, self::TIPOS_CAMPO, true) ? $tipo : 'texto',
                // A coluna vem gravada junto do campo; nas modalidades antigas fica vazia.
                'coluna' => is_array($area) ? trim((string) ($area['coluna'] ?? '')) : '',
                // Linha da coluna (grade linha → colunas → campos); antes da linha, 1.
                'linha' => max(1, (int) (is_array($area) ? ($area['linha'] ?? 1) : 1)),
                // Modalidade anterior ao "fora do fluxo": quem encaminha preenche.
                'responsavel' => in_array(strtolower(trim((string) (is_array($area) ? ($area['responsavel'] ?? '') : ''))), self::RESPONSAVEIS_CAMPO, true)
                    ? strtolower(trim((string) ($area['responsavel'] ?? '')))
                    : 'encaminhador',
            ];
        }
        return $saida;
    }

    /**
     * Normaliza as colunas da modalidade: título, ordem e campos com rótulo e tipo.
     *
     * Sem `colunas` no payload (importação CSV antiga), a lista plana de `areas` é
     * embrulhada em colunas — cada `coluna` das áreas agrupa os campos dela e o
     * resto cai na coluna padrão.
     *
     * @param mixed $valor lista de colunas vinda da tela
     * @param mixed $areas lista plana de campos (áreas) vinda do CSV
     * @param bool $forafluxo a modalidade de fluxo está marcada "Fora do fluxo"
     * @return array lista ordenada {ordem, titulo, campos[{ordem, rotulo, tipo, responsavel}]}
     */
    public static function normalizar_colunas($valor, $areas = [], bool $forafluxo = false): array {
        $colunas = is_array($valor) ? $valor : [];
        if (!$colunas) {
            $colunas = self::colunas_de_areas(is_array($areas) ? $areas : [], $forafluxo);
        }
        $normalizadas = [];
        $ordem = 1;
        foreach ($colunas as $coluna) {
            if (!is_array($coluna)) {
                continue;
            }
            if (count($normalizadas) >= self::MAX_COLUNAS) {
                break;
            }
            $titulo = trim((string) ($coluna['titulo'] ?? ''));
            if ($titulo === '') {
                throw new \moodle_exception('erro_modalidade_informe_coluna_titulo', 'local_gestaoacademica');
            }
            $campos = [];
            $ordemcampo = 1;
            foreach ((is_array($coluna['campos'] ?? null) ? $coluna['campos'] : []) as $campo) {
                if (!is_array($campo)) {
                    continue;
                }
                if (count($campos) >= self::MAX_CAMPOS) {
                    break;
                }
                $rotulo = trim((string) ($campo['rotulo'] ?? ($campo['nome'] ?? '')));
                if ($rotulo === '') {
                    throw new \moodle_exception('erro_modalidade_informe_campo_rotulo', 'local_gestaoacademica');
                }
                $tipo = strtolower(trim((string) ($campo['tipo'] ?? '')));
                // Os tipos de pergunta só nascem das perguntas da modalidade Enquete.
                if (!in_array($tipo, self::TIPOS_CAMPO_FORMULARIO, true)) {
                    throw new \moodle_exception('erro_modalidade_informe_campo_tipo', 'local_gestaoacademica');
                }
                $responsavel = strtolower(trim((string) ($campo['responsavel'] ?? '')));
                // O rótulo é texto de apoio: ninguém o preenche.
                if (!in_array($responsavel, self::RESPONSAVEIS_CAMPO, true) || !$forafluxo || $tipo === 'rotulo') {
                    $responsavel = 'encaminhador';
                }
                // Categoria que o campo de legenda herda (0 = todas as categorias
                // de informe). Só vale no campo do tipo `legenda`.
                $categoriaid = $tipo === 'legenda' ? (int) ($campo['categoriaid'] ?? 0) : 0;
                if ($categoriaid > 0) {
                    $categoria = legendas::categoria_por_id($categoriaid);
                    if (!$categoria || in_array((string) ($categoria['tipo'] ?? ''), [
                        legendas::TIPO_MOTIVO_AUSENCIA,
                        legendas::TIPO_FATO_OBSERVADO,
                    ], true)) {
                        throw new \moodle_exception('erro_modalidade_informe_legenda_categoria', 'local_gestaoacademica');
                    }
                }
                $campos[] = [
                    'ordem' => $ordemcampo++,
                    'rotulo' => \core_text::substr($rotulo, 0, $tipo === 'rotulo' ? self::MAX_ENUNCIADO : self::MAX_AREA),
                    'tipo' => $tipo,
                    'responsavel' => $responsavel,
                    'categoriaid' => $categoriaid,
                    // Campo de legenda com seleção múltipla no Novo formulário.
                    'multipla' => $tipo === 'legenda' && !empty($campo['multipla']),
                ];
            }
            if (!$campos) {
                throw new \moodle_exception('erro_modalidade_informe_coluna_sem_campo', 'local_gestaoacademica');
            }
            $normalizadas[] = [
                'ordem' => $ordem++,
                'titulo' => \core_text::substr($titulo, 0, self::MAX_TITULO_COLUNA),
                // Linha da grade em que a coluna fica (renumerada abaixo).
                'linha' => max(1, (int) ($coluna['linha'] ?? 1)),
                'campos' => $campos,
            ];
        }
        if (!$normalizadas) {
            throw new \moodle_exception('erro_modalidade_informe_campos', 'local_gestaoacademica');
        }
        return self::ordenar_por_linha($normalizadas);
    }

    /**
     * Ordena as colunas pela linha (mantendo a ordem das colunas dentro dela) e
     * renumera as linhas de 1 em diante, sem buracos: a linha que ficou sem
     * coluna some, e a ordem das colunas passa a seguir a grade.
     *
     * @param array $colunas colunas com `linha`
     * @return array
     */
    private static function ordenar_por_linha(array $colunas): array {
        $linhas = array_values(array_unique(array_map(static fn(array $c): int => (int) ($c['linha'] ?? 1), $colunas)));
        sort($linhas);
        $numero = array_flip($linhas);
        $saida = [];
        foreach ($linhas as $linha) {
            foreach ($colunas as $coluna) {
                if ((int) ($coluna['linha'] ?? 1) === $linha) {
                    $coluna['linha'] = $numero[$linha] + 1;
                    $coluna['ordem'] = count($saida) + 1;
                    $saida[] = $coluna;
                }
            }
        }
        return $saida;
    }

    /**
     * Regra das **informações pessoais** da modalidade de formulário (§11).
     *
     * Só a modalidade de fluxo "Fora do fluxo" e o tipo Formulário (a Enquete não
     * tem acompanhante); os **perfis que veem a modalidade** são os profissionais que
     * leem o conteúdo, então precisam estar marcados (o Gestor do Moodle não conta)
     * e cada responsável das tarefas do fluxo precisa ter um deles — senão a
     * análise ficaria sem acesso ao que analisa.
     *
     * @param string[] $perfis perfis gravados na modalidade
     * @param int $tipoid modalidade de fluxo
     * @param string $natureza formulario|enquete
     */
    public static function validar_pessoal(array $perfis, int $tipoid, string $natureza): void {
        if (!tarefas::fora_do_fluxo($tipoid)) {
            throw new \moodle_exception('erro_modalidade_pessoal_fora_do_fluxo', 'local_gestaoacademica');
        }
        if ($natureza !== 'formulario') {
            throw new \moodle_exception('erro_modalidade_pessoal_natureza', 'local_gestaoacademica');
        }
        $profissionais = self::perfis_profissionais($perfis);
        if (!$profissionais) {
            throw new \moodle_exception('erro_modalidade_pessoal_perfis', 'local_gestaoacademica');
        }
        foreach (tarefas::listar_tarefas($tipoid) as $tarefa) {
            if (!array_intersect(autorizacoes::perfis_do_usuario((int) $tarefa['userid']), $profissionais)) {
                throw new \moodle_exception('erro_modalidade_pessoal_fluxo', 'local_gestaoacademica', '',
                    (string) ($tarefa['usuario'] ?: '#' . $tarefa['userid']));
            }
        }
    }

    /**
     * Perfis que leem o conteúdo do formulário pessoal: os da modalidade, sem o
     * Gestor do Moodle (ele só vê que o registro existe).
     *
     * @param string[] $perfis
     * @return string[]
     */
    private static function perfis_profissionais(array $perfis): array {
        return array_values(array_diff($perfis, [autorizacoes::PERFIL_GESTOR]));
    }

    /**
     * Snapshot das informações pessoais para o formulário enviado: a marcação e os
     * perfis da modalidade no momento do envio (editar a modalidade depois não
     * muda quem lê os formulários já enviados).
     *
     * @param int $modalidadetextoid
     * @return array{pessoal: int, pessoalperfis: string|null}
     */
    public static function snapshot_pessoal(int $modalidadetextoid): array {
        global $DB;
        $modalidade = $modalidadetextoid > 0
            ? $DB->get_record(self::TABELA_MODALIDADE_TEXTO, ['id' => $modalidadetextoid], 'id, pessoal, perfis')
            : null;
        if (!$modalidade || empty($modalidade->pessoal)) {
            return ['pessoal' => 0, 'pessoalperfis' => null];
        }
        return [
            'pessoal' => 1,
            'pessoalperfis' => json_encode(
                self::perfis_profissionais(comum::perfis_gravados($modalidade->perfis ?? '')),
                JSON_UNESCAPED_UNICODE
            ),
        ];
    }

    /**
     * O usuário lê o **conteúdo** do formulário? Fora das informações pessoais,
     * sim (vale a autorização de sempre do registro). No formulário pessoal, só o
     * acompanhante (a pessoa fora do fluxo) e quem tem um dos perfis gravados no
     * envio (`pessoalperfis`); o Gestor do Moodle vê que o registro existe, sem o
     * conteúdo (§11).
     *
     * @param \stdClass $informe linha de `_enquete` (com `pessoal`, `pessoalperfis` e `acompanhanteid`)
     * @param int $userid 0 = usuário da sessão
     * @return bool
     */
    public static function pode_ver_conteudo(\stdClass $informe, int $userid = 0): bool {
        global $USER;
        if (empty($informe->pessoal)) {
            return true;
        }
        $userid = $userid ?: (int) ($USER->id ?? 0);
        if ($userid <= 0) {
            return false;
        }
        if ((int) ($informe->acompanhanteid ?? 0) === $userid) {
            return true;
        }
        static $cache = [];
        if (!isset($cache[$userid])) {
            $cache[$userid] = self::perfis_profissionais(autorizacoes::perfis_do_usuario($userid));
        }
        return (bool) array_intersect(comum::perfis_gravados($informe->pessoalperfis ?? ''), $cache[$userid]);
    }

    /**
     * `pode_ver_conteudo()` pelo id (anexos, check-list, reenvios).
     *
     * @param int $informeid
     * @param int $userid 0 = usuário da sessão
     * @return bool
     */
    public static function pode_ver_conteudo_id(int $informeid, int $userid = 0): bool {
        global $DB;
        $informe = $DB->get_record(enquetes::TABELA_ENQUETE, ['id' => $informeid],
            'id, modalidade, pessoal, pessoalperfis, acompanhanteid');
        return !$informe || self::pode_ver_conteudo($informe, $userid);
    }

    /**
     * Formulários pessoais, entre os ids, cujo conteúdo o usuário **não** lê — em
     * uma consulta para a lista inteira (Caixa).
     *
     * @param int[] $ids
     * @param int $userid
     * @return array<int, true>
     */
    public static function restritos(array $ids, int $userid): array {
        global $DB;
        $ids = comum::ids_array($ids);
        if (!$ids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'pes');
        $saida = [];
        foreach ($DB->get_records_select(enquetes::TABELA_ENQUETE, "id $in AND pessoal = 1", $params, '',
                'id, modalidade, pessoal, pessoalperfis, acompanhanteid') as $registro) {
            if (!self::pode_ver_conteudo($registro, $userid)) {
                $saida[(int) $registro->id] = true;
            }
        }
        return $saida;
    }

    /**
     * Tira o conteúdo do formulário pessoal da resposta de quem não o lê.
     *
     * Ficam a identificação e o fluxo (título, situação, etapas); saem campos,
     * anexo, check-list, respostas, informações acrescentadas e pareceres, e a
     * resposta ganha `conteudorestrito = true` para a tela explicar (§11).
     *
     * @param array $resultado
     * @param \stdClass $informe
     * @param int $userid 0 = usuário da sessão
     * @return array
     */
    public static function restringir_resultado(array $resultado, \stdClass $informe, int $userid = 0): array {
        $restrito = !self::pode_ver_conteudo($informe, $userid);
        $resultado['pessoal'] = !empty($informe->pessoal);
        $resultado['conteudorestrito'] = $restrito;
        if (!$restrito) {
            return $resultado;
        }
        foreach (['campos', 'informecampos', 'checklist', 'respostas', 'reenvios', 'pareceres', 'legendasiglas'] as $chave) {
            if (array_key_exists($chave, $resultado)) {
                $resultado[$chave] = [];
            }
        }
        foreach (['informacoes', 'informacoesnovas', 'recebidas', 'recebidasnovas'] as $chave) {
            if (array_key_exists($chave, $resultado)) {
                $resultado[$chave] = 0;
            }
        }
        foreach (['podereenviar', 'podechecklist', 'podePreencherCampos'] as $chave) {
            if (array_key_exists($chave, $resultado)) {
                $resultado[$chave] = false;
            }
        }
        if (array_key_exists('arquivo', $resultado)) {
            $resultado['arquivo'] = null;
        }
        return $resultado;
    }

    /**
     * A modalidade tem campo de legenda de categoria restrita?
     *
     * @param array $areas campos da modalidade (lista plana)
     * @return bool
     */
    private static function tem_campo_restrito(array $areas): bool {
        foreach ($areas as $area) {
            if ((string) ($area['tipo'] ?? '') === 'legenda'
                    && legendas::categoria_restrita((int) ($area['categoriaid'] ?? 0))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Regra das categorias Acontecimentos pessoais/profissionais no envio do
     * formulário: a modalidade que as usa precisa ter as informações pessoais
     * marcadas (a gravada antes da regra é recusada até ser corrigida). Perfis e
     * fila do fluxo são conferidos pela regra das informações pessoais.
     *
     * @param int $modalidadetextoid
     */
    public static function validar_modalidade_restrita(int $modalidadetextoid): void {
        global $DB;
        $modalidade = $DB->get_record(self::TABELA_MODALIDADE_TEXTO, ['id' => $modalidadetextoid], 'id, areas, pessoal');
        if (!$modalidade) {
            return;
        }
        $areas = json_decode((string) $modalidade->areas, true);
        if (is_array($areas) && self::tem_campo_restrito($areas) && empty($modalidade->pessoal)) {
            throw new \moodle_exception('erro_legenda_restrita_pessoal', 'local_gestaoacademica');
        }
    }

    /**
     * A modalidade tem algum campo do tipo `legenda`?
     *
     * @param array $areas
     * @return bool
     */
    private static function tem_campo_legenda(array $areas): bool {
        foreach ($areas as $area) {
            if ((string) ($area['tipo'] ?? '') === 'legenda') {
                return true;
            }
        }
        return false;
    }

    /**
     * Siglas das legendas escolhidas nos campos do informe, na ordem dos campos.
     *
     * A linha da Caixa e o CSV do informe mostram a sigla sem abrir o detalhe; a
     * legenda sem sigla sai pelo próprio título. Aceita o snapshot em JSON ou já
     * decodificado.
     *
     * @param mixed $campos snapshot do informe
     * @return string[]
     */
    public static function siglas_legendas($campos): array {
        $lista = is_array($campos) ? $campos : self::decodificar_campos($campos);
        $siglas = [];
        foreach ($lista as $campo) {
            if (($campo['tipo'] ?? '') !== 'legenda' || (string) ($campo['valor'] ?? '') === '') {
                continue;
            }
            // Seleção múltipla: uma sigla (ou o título, sem sigla) por legenda escolhida.
            if (!empty($campo['valores']) && is_array($campo['valores'])) {
                foreach (array_values($campo['valores']) as $i => $titulo) {
                    $sigla = (string) (($campo['siglas'] ?? [])[$i] ?? '');
                    $siglas[] = $sigla !== '' ? $sigla : (string) $titulo;
                }
                continue;
            }
            $siglas[] = (string) ($campo['sigla'] ?? '') !== ''
                ? (string) $campo['sigla']
                : (string) $campo['valor'];
        }
        return array_values(array_unique($siglas));
    }

    /**
     * Agrupa a lista plana de campos em colunas, preservando a ordem.
     *
     * @param array $areas lista de {nome, tipo, coluna, responsavel}
     * @param bool $forafluxo a modalidade de fluxo aceita campo do acompanhante
     * @return array colunas {titulo, campos[{rotulo, tipo, responsavel}]}
     */
    private static function colunas_de_areas(array $areas, bool $forafluxo = false): array {
        $grupos = [];
        foreach ($areas as $area) {
            $nome = trim((string) (is_array($area) ? ($area['nome'] ?? '') : $area));
            if ($nome === '') {
                continue;
            }
            $tipo = strtolower(trim((string) (is_array($area) ? ($area['tipo'] ?? '') : '')));
            if (!in_array($tipo, self::TIPOS_CAMPO_FORMULARIO, true)) {
                $tipo = 'texto';
            }
            $titulo = trim((string) (is_array($area) ? ($area['coluna'] ?? '') : ''));
            if ($titulo === '') {
                $titulo = self::COLUNA_PADRAO;
            }
            $linha = max(1, (int) (is_array($area) ? ($area['linha'] ?? 1) : 1));
            $chave = $linha . '|' . $titulo;
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = ['titulo' => $titulo, 'linha' => $linha, 'campos' => []];
            }
            $responsavel = strtolower(trim((string) (is_array($area) ? ($area['responsavel'] ?? '') : '')));
            if (!in_array($responsavel, self::RESPONSAVEIS_CAMPO, true) || !$forafluxo) {
                $responsavel = 'encaminhador';
            }
            $categoriaid = $tipo === 'legenda' ? (int) (is_array($area) ? ($area['categoriaid'] ?? 0) : 0) : 0;
            $grupos[$chave]['campos'][] = [
                'rotulo' => $nome,
                'tipo' => $tipo,
                'responsavel' => $responsavel,
                'categoriaid' => $categoriaid,
                'multipla' => $tipo === 'legenda' && is_array($area) && !empty($area['multipla']),
            ];
        }
        return array_values($grupos);
    }

    /**
     * Lista plana dos campos (áreas) na ordem das colunas.
     *
     * @param array $colunas colunas normalizadas
     * @return array<int, array{ordem: int, nome: string, tipo: string, coluna: string}>
     */
    public static function areas_das_colunas(array $colunas): array {
        $saida = [];
        foreach ($colunas as $coluna) {
            foreach ($coluna['campos'] as $campo) {
                $tipo = (string) ($campo['tipo'] ?? 'texto');
                $saida[] = [
                    'ordem' => count($saida) + 1,
                    'nome' => (string) ($campo['rotulo'] ?? $campo['nome'] ?? ''),
                    'tipo' => $tipo,
                    'coluna' => (string) ($coluna['titulo'] ?? ''),
                    'linha' => max(1, (int) ($coluna['linha'] ?? 1)),
                    'responsavel' => (string) ($campo['responsavel'] ?? 'encaminhador'),
                    'categoriaid' => $tipo === 'legenda' ? (int) ($campo['categoriaid'] ?? 0) : 0,
                    'multipla' => $tipo === 'legenda' && !empty($campo['multipla']),
                ] + self::com_alternativas($tipo, $campo);
            }
        }
        return $saida;
    }

    /**
     * Alternativas do campo de escolha (os tipos de pergunta), para o snapshot: a
     * escala e o Likert são fixos; as 5 alternativas vêm da pergunta.
     *
     * @param string $tipo
     * @param array $campo campo da coluna, área ou snapshot
     * @return array{alternativas?: string[]}
     */
    private static function com_alternativas(string $tipo, array $campo): array {
        $saida = match ($tipo) {
            'escala10' => ['alternativas' => enquetes::ESCALA_10],
            'likert5' => ['alternativas' => enquetes::LIKERT_5],
            'alternativas5' => ['alternativas' => array_values(array_map(
                static fn($a): string => (string) $a,
                is_array($campo['alternativas'] ?? null) ? $campo['alternativas'] : []
            ))],
            default => [],
        };
        // A relação da pergunta com o item avaliado (característica social, função
        // cognitiva ou legenda) e os avaliados viajam pelo mesmo caminho das
        // alternativas: perguntas → colunas → áreas → snapshot do formulário enviado.
        // Editar a modalidade depois não muda o que um formulário já respondido
        // avaliou. Todos os tipos menos o rótulo; a grade do tipo Formulário monta os
        // campos sem essas chaves (`normalizar_colunas()`), então nada entra por ela.
        $semrelacao = in_array($tipo, enquetes::TIPOS_SEM_RELACAO, true);
        $relacao = $campo['relacao'] ?? null;
        if (!$semrelacao && is_array($relacao)
                && isset(enquetes::RELACOES_PERGUNTA[(string) ($relacao['tipo'] ?? '')]) && (int) ($relacao['id'] ?? 0) > 0) {
            $saida['relacao'] = ['tipo' => (string) $relacao['tipo'], 'id' => (int) $relacao['id']];
        }
        if (!$semrelacao) {
            $avaliadoids = comum::ids_array($campo['avaliadoids'] ?? []);
            if ($avaliadoids) {
                $saida['avaliadoids'] = $avaliadoids;
            }
            $curriculares = self::normalizar_curriculares($campo['curriculares'] ?? null);
            if ($curriculares) {
                $saida['curriculares'] = $curriculares;
            }
        }
        return $saida;
    }

    /**
     * Metadados curriculares de uma pergunta (curso, unidade, ementa e conteúdo),
     * só as listas com ids (validados antes por `enquetes::curriculares_da_pergunta()`).
     *
     * @param mixed $dados
     * @return array<string, int[]>
     */
    private static function normalizar_curriculares($dados): array {
        if (!is_array($dados)) {
            return [];
        }
        $saida = [];
        foreach (array_keys(enquetes::METADADOS_PERGUNTA) as $coluna) {
            $ids = comum::ids_array($dados[$coluna] ?? []);
            if ($ids) {
                $saida[$coluna] = $ids;
            }
        }
        return $saida;
    }

    /**
     * Colunas da modalidade do tipo **Enquete**: uma coluna por página, uma página
     * por linha, e cada pergunta vira um campo do usuário que acompanha o fluxo.
     *
     * @param array $perguntas perguntas já validadas por `enquetes::validar_perguntas()`
     * @return array colunas no formato de `normalizar_colunas()`
     */
    public static function colunas_de_perguntas(array $perguntas): array {
        $paginas = [];
        foreach ($perguntas as $pergunta) {
            $paginas[(int) $pergunta['pagina']][] = $pergunta;
        }
        ksort($paginas);
        $colunas = [];
        foreach (array_values($paginas) as $indice => $lista) {
            $campos = [];
            foreach ($lista as $pergunta) {
                $tipo = self::CAMPO_DA_PERGUNTA[(string) $pergunta['tipo']] ?? 'texto';
                $campos[] = [
                    'ordem' => count($campos) + 1,
                    'rotulo' => \core_text::substr((string) $pergunta['enunciado'], 0, self::MAX_ENUNCIADO),
                    'tipo' => $tipo,
                    // Quem encaminha não preenche as perguntas: cada destinatário as
                    // responde pela Caixa (`_resposta`), e o campo fica vazio no snapshot.
                    'responsavel' => 'acompanhante',
                    'categoriaid' => 0,
                ] + self::com_alternativas($tipo, $pergunta);
            }
            $colunas[] = [
                'ordem' => $indice + 1,
                'titulo' => 'Página ' . ($indice + 1),
                'linha' => $indice + 1,
                'campos' => $campos,
            ];
        }
        return $colunas;
    }

    /**
     * Lê a coluna `colunas` de uma modalidade, sem confiar no formato.
     *
     * @param mixed $conteudo JSON gravado
     * @return array
     */
    public static function decodificar_colunas($conteudo): array {
        $lista = json_decode((string) $conteudo, true);
        if (!is_array($lista)) {
            return [];
        }
        $colunas = [];
        foreach ($lista as $coluna) {
            if (!is_array($coluna)) {
                continue;
            }
            $campos = [];
            foreach ((is_array($coluna['campos'] ?? null) ? $coluna['campos'] : []) as $campo) {
                if (!is_array($campo)) {
                    continue;
                }
                $rotulo = trim((string) ($campo['rotulo'] ?? $campo['nome'] ?? ''));
                if ($rotulo === '') {
                    continue;
                }
                $tipo = strtolower(trim((string) ($campo['tipo'] ?? '')));
                $responsavel = strtolower(trim((string) ($campo['responsavel'] ?? '')));
                $tipo = in_array($tipo, self::TIPOS_CAMPO, true) ? $tipo : 'texto';
                $campos[] = [
                    'ordem' => (int) ($campo['ordem'] ?? (count($campos) + 1)),
                    'rotulo' => $rotulo,
                    'tipo' => $tipo,
                    'responsavel' => in_array($responsavel, self::RESPONSAVEIS_CAMPO, true)
                        ? $responsavel
                        : 'encaminhador',
                    'categoriaid' => $tipo === 'legenda' ? (int) ($campo['categoriaid'] ?? 0) : 0,
                    'multipla' => $tipo === 'legenda' && !empty($campo['multipla']),
                ] + self::com_alternativas($tipo, $campo);
            }
            if (!$campos) {
                continue;
            }
            $colunas[] = [
                'ordem' => (int) ($coluna['ordem'] ?? (count($colunas) + 1)),
                'titulo' => (string) ($coluna['titulo'] ?? ''),
                // Modalidade anterior às linhas: todas as colunas na linha 1.
                'linha' => max(1, (int) ($coluna['linha'] ?? 1)),
                'campos' => $campos,
            ];
        }
        return $colunas;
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
     * @param array $anteriores snapshot já gravado (edição): preserva o valor do campo do acompanhante
     * @return array<int, array{ordem: int, nome: string, tipo: string, responsavel: string, valor: string}>
     */
    private static function normalizar_campos($campos, array $areas, array $anteriores = []): array {
        if (!$areas) {
            return [];
        }
        $anterioresporordem = [];
        $anteriorescompletos = [];
        foreach ($anteriores as $antigo) {
            $anterioresporordem[(int) ($antigo['ordem'] ?? 0)] = (string) ($antigo['valor'] ?? '');
            $anteriorescompletos[(int) ($antigo['ordem'] ?? 0)] = $antigo;
        }
        $lista = is_array($campos) ? array_values($campos) : [];
        $porordem = [];
        $pornome = [];
        foreach ($lista as $indice => $item) {
            if (is_array($item)) {
                $nome = trim((string) ($item['nome'] ?? ''));
                $valor = (string) ($item['valor'] ?? '');
                if ($nome === '' && isset($areas[$indice])) {
                    $nome = $areas[$indice]['nome'];
                }
                if ($nome !== '') {
                    $pornome[$nome] = $valor;
                }
                if (isset($item['ordem'])) {
                    $porordem[(int) $item['ordem']] = $valor;
                }
                continue;
            }
            if (isset($areas[$indice])) {
                $pornome[$areas[$indice]['nome']] = (string) $item;
            }
        }
        $saida = [];
        foreach ($areas as $area) {
            $ordem = (int) ($area['ordem'] ?? (count($saida) + 1));
            $tipo = $area['tipo'] ?? 'texto';
            $responsavel = (string) ($area['responsavel'] ?? 'encaminhador');
            $categoriaid = $tipo === 'legenda' ? (int) ($area['categoriaid'] ?? 0) : 0;
            $multipla = $tipo === 'legenda' && !empty($area['multipla']);
            $legenda = null;
            if ($responsavel === 'acompanhante') {
                // Quem encaminha não preenche o campo do acompanhante: o valor já
                // gravado é preservado (edição) e o acompanhante grava o dele por
                // `salvar_campos_acompanhante()`. Na criação o campo nasce vazio.
                $valor = $anterioresporordem[$ordem] ?? '';
                if ($multipla) {
                    $legenda = self::legendas_do_valor($anteriorescompletos[$ordem]['valores'] ?? [],
                        (string) $area['nome'], $categoriaid);
                }
            } else if ($multipla) {
                // Seleção múltipla: a lista de títulos (JSON) vira `valores`/`siglas`.
                $legenda = self::legendas_do_valor($porordem[$ordem] ?? $pornome[$area['nome']] ?? '',
                    (string) $area['nome'], $categoriaid);
                $valor = $legenda['valor'];
            } else {
                $valor = $porordem[$ordem] ?? $pornome[$area['nome']] ?? '';
                $valor = self::validar_valor_campo($tipo, $valor, (string) $area['nome'], $categoriaid,
                    self::com_alternativas($tipo, $area)['alternativas'] ?? []);
            }
            $curricular = null;
            if ($tipo === 'curricular') {
                // O campo curricular chega como JSON de ids e é gravado como texto
                // legível (as telas de leitura mostram `valor`) + os ids, para a edição.
                $resolvido = self::curricular_do_valor($valor, (string) $area['nome']);
                $valor = $resolvido['texto'];
                $curricular = $resolvido['ids'];
            }
            $saida[] = [
                'ordem' => $ordem,
                // A coluna faz parte do snapshot: as telas de leitura agrupam os campos
                // pela coluna gravada, sem consultar a modalidade de novo.
                'coluna' => (string) ($area['coluna'] ?? ''),
                'linha' => max(1, (int) ($area['linha'] ?? 1)),
                'nome' => $area['nome'],
                'tipo' => $tipo,
                'responsavel' => $responsavel,
                'categoriaid' => $categoriaid,
                'valor' => $valor,
                // A sigla da legenda acompanha o snapshot: as telas de leitura
                // mostram "título — sigla" sem consultar a legenda de novo.
                'sigla' => $legenda !== null ? $legenda['sigla']
                    : ($tipo === 'legenda' ? legendas::sigla_do_titulo($valor) : ''),
            ] + self::com_alternativas($tipo, $area) + ($curricular !== null ? ['curricular' => $curricular] : [])
                + ($multipla ? [
                    'multipla' => true,
                    'valores' => $legenda['valores'] ?? [],
                    'siglas' => $legenda['siglas'] ?? [],
                ] : []);
        }
        return $saida;
    }

    /**
     * Campo `curricular`: unidades didáticas, ementas dessas unidades e conteúdos
     * curriculares dessas ementas, em cascata.
     *
     * Aceita o JSON `{"unidades": [ids], "ementas": [ids], "conteudos": [ids]}`
     * (ou o mesmo objeto já decodificado, o caso da edição que reenvia o
     * snapshot). Ementa fora das unidades ou conteúdo fora das ementas é recusado,
     * e o texto legível sai com os títulos, na ordem do cadastro.
     *
     * @param mixed $valor
     * @param string $nome rótulo do campo, usado na mensagem de erro
     * @return array{texto: string, ids: array{unidadeids: int[], ementaids: int[], conteudoids: int[]}}
     */
    public static function curricular_do_valor($valor, string $nome): array {
        global $DB;
        $dados = is_array($valor) ? $valor : json_decode((string) $valor, true);
        $vazio = ['texto' => '', 'ids' => ['unidadeids' => [], 'ementaids' => [], 'conteudoids' => []]];
        if (!is_array($dados)) {
            if (trim((string) (is_array($valor) ? '' : $valor)) === '') {
                return $vazio;
            }
            throw new \moodle_exception('erro_modalidade_informe_curricular', 'local_gestaoacademica', '', $nome);
        }
        $unidadeids = comum::ids_array($dados['unidades'] ?? $dados['unidadeids'] ?? []);
        $ementaids = comum::ids_array($dados['ementas'] ?? $dados['ementaids'] ?? []);
        $conteudoids = comum::ids_array($dados['conteudos'] ?? $dados['conteudoids'] ?? []);
        if (!$unidadeids && ($ementaids || $conteudoids)) {
            throw new \moodle_exception('erro_modalidade_informe_curricular', 'local_gestaoacademica', '', $nome);
        }
        $unidades = $unidadeids ? $DB->get_records_list(unidades::TABELA_UNIDADE, 'id', $unidadeids, 'title ASC, id ASC', 'id, title') : [];
        $ementas = $ementaids ? $DB->get_records_list(unidades::TABELA_EMENTA, 'id', $ementaids, 'title ASC, id ASC',
            'id, title, unidadecurricularids') : [];
        $conteudos = $conteudoids ? $DB->get_records_list(unidades::TABELA_ELEMENTO, 'id', $conteudoids, 'title ASC, id ASC',
            'id, title, ementaids') : [];
        if (count($unidades) !== count($unidadeids) || count($ementas) !== count($ementaids)
                || count($conteudos) !== count($conteudoids)) {
            throw new \moodle_exception('erro_modalidade_informe_curricular', 'local_gestaoacademica', '', $nome);
        }
        foreach ($ementas as $ementa) {
            if (!array_intersect(comum::ids_array($ementa->unidadecurricularids), $unidadeids)) {
                throw new \moodle_exception('erro_modalidade_informe_curricular', 'local_gestaoacademica', '', $nome);
            }
        }
        foreach ($conteudos as $conteudo) {
            if (!array_intersect(comum::ids_array($conteudo->ementaids), $ementaids)) {
                throw new \moodle_exception('erro_modalidade_informe_curricular', 'local_gestaoacademica', '', $nome);
            }
        }
        $partes = [];
        $titulos = static fn(array $registros): string => implode(', ', array_map(
            static fn($r) => (string) $r->title,
            array_values($registros)
        ));
        if ($unidades) {
            $partes[] = 'Unidades didáticas: ' . $titulos($unidades);
        }
        if ($ementas) {
            $partes[] = 'Ementas: ' . $titulos($ementas);
        }
        if ($conteudos) {
            $partes[] = 'Conteúdos curriculares: ' . $titulos($conteudos);
        }
        return [
            'texto' => implode(' · ', $partes),
            'ids' => [
                'unidadeids' => array_map('intval', array_keys($unidades)),
                'ementaids' => array_map('intval', array_keys($ementas)),
                'conteudoids' => array_map('intval', array_keys($conteudos)),
            ],
        ];
    }

    /**
     * Campo de legenda com **seleção múltipla**: valida cada título escolhido na
     * categoria herdada pelo campo e monta o snapshot — `valores` (títulos, na
     * ordem, sem repetir) e `siglas` (alinhadas) — mais `valor`/`sigla` em texto
     * ("A, B"), que as telas de leitura já mostram sem mudança.
     *
     * Aceita a lista (array), o JSON da lista (o que o formulário envia) ou um
     * título solto (snapshot de campo que era de escolha única).
     *
     * @param mixed $valor
     * @param string $nome rótulo do campo, usado na mensagem de erro
     * @param int $categoriaid categoria herdada (0 = todas as de formulário)
     * @return array{valor: string, sigla: string, valores: string[], siglas: string[]}
     */
    private static function legendas_do_valor($valor, string $nome, int $categoriaid): array {
        if (is_array($valor)) {
            $lista = $valor;
        } else {
            $texto = trim((string) $valor);
            $decodificado = $texto !== '' && $texto[0] === '[' ? json_decode($texto, true) : null;
            $lista = is_array($decodificado) ? $decodificado : ($texto === '' ? [] : [$texto]);
        }
        $valores = [];
        foreach ($lista as $titulo) {
            $titulo = trim((string) (is_scalar($titulo) ? $titulo : ''));
            if ($titulo === '' || in_array($titulo, $valores, true)) {
                continue;
            }
            if (!legendas::titulo_na_categoria($titulo, $categoriaid)) {
                throw new \moodle_exception('erro_modalidade_informe_legenda', 'local_gestaoacademica', '', $nome);
            }
            $valores[] = $titulo;
        }
        $siglas = array_map(static fn(string $titulo): string => legendas::sigla_do_titulo($titulo), $valores);
        return [
            'valor' => implode(', ', $valores),
            'sigla' => implode(', ', array_filter($siglas, static fn(string $sigla): bool => $sigla !== '')),
            'valores' => $valores,
            'siglas' => $siglas,
        ];
    }

    /**
     * Valida o valor de um campo pelo tipo da modalidade e devolve o valor gravado.
     *
     * O número só aceita número e a data só aceita data; o upload não tem valor de
     * texto (o arquivo fica na área de arquivos). O campo do tipo `legenda` guarda o
     * **título** (código Legenda_) escolhido e só aceita legenda marcada para o
     * serviço Informe — a lista suspensa da tela mostra a mesma lista.
     *
     * @param string $tipo
     * @param string $valor
     * @param string $nome rótulo do campo, usado na mensagem de erro
     * @return string
     */
    private static function validar_valor_campo(
        string $tipo,
        string $valor,
        string $nome,
        int $categoriaid = 0,
        array $alternativas = []
    ): string {
        // Pergunta de escolha (modalidade Enquete): só uma das alternativas dela.
        if (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true) && trim($valor) !== ''
                && !in_array(trim($valor), $alternativas, true)) {
            throw new \moodle_exception('erro_modalidade_informe_alternativa', 'local_gestaoacademica', '', $nome);
        }
        if ($tipo === 'rotulo') {
            // Texto de apoio: não tem resposta.
            return '';
        }
        if ($tipo === 'numero' && trim($valor) !== '' && !is_numeric(trim($valor))) {
            throw new \moodle_exception('erro_modalidade_informe_numero', 'local_gestaoacademica', '', $nome);
        }
        if ($tipo === 'data' && trim($valor) !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($valor))) {
            throw new \moodle_exception('erro_modalidade_informe_data', 'local_gestaoacademica', '', $nome);
        }
        if ($tipo === 'legenda' && trim($valor) !== ''
                && !legendas::titulo_na_categoria($valor, $categoriaid)) {
            throw new \moodle_exception('erro_modalidade_informe_legenda', 'local_gestaoacademica', '', $nome);
        }
        return $tipo === 'arquivo' ? '' : (in_array($tipo, ['alternativas5', 'escala10', 'likert5'], true) ? trim($valor) : $valor);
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
            $tipo = in_array($tipo, self::TIPOS_CAMPO, true) ? $tipo : 'texto';
            $valor = (string) ($campo['valor'] ?? '');
            $sigla = (string) ($campo['sigla'] ?? '');
            if ($sigla === '' && $tipo === 'legenda' && $valor !== '') {
                // Snapshot anterior à coluna `sigla`: resolve pela legenda gravada.
                $sigla = legendas::sigla_do_titulo($valor);
            }
            $saida[] = [
                'ordem' => count($saida) + 1,
                'coluna' => (string) ($campo['coluna'] ?? ''),
                'linha' => max(1, (int) ($campo['linha'] ?? 1)),
                'nome' => $nome,
                'tipo' => $tipo,
                'responsavel' => in_array(strtolower(trim((string) ($campo['responsavel'] ?? ''))), self::RESPONSAVEIS_CAMPO, true)
                    ? strtolower(trim((string) ($campo['responsavel'] ?? '')))
                    : 'encaminhador',
                'valor' => $valor,
                'sigla' => $sigla,
                'categoriaid' => $tipo === 'legenda' ? (int) ($campo['categoriaid'] ?? 0) : 0,
                // Legenda de seleção múltipla: os títulos e as siglas escolhidos.
                'multipla' => $tipo === 'legenda' && !empty($campo['multipla']),
                'valores' => $tipo === 'legenda' && is_array($campo['valores'] ?? null)
                    ? array_values(array_map('strval', $campo['valores'])) : [],
                'siglas' => $tipo === 'legenda' && is_array($campo['siglas'] ?? null)
                    ? array_values(array_map('strval', $campo['siglas'])) : [],
                // Quando o acompanhante mudou o campo pelo Verificar (0 = nunca): o
                // modal sinaliza o que mudou desde a última leitura de cada um (§11).
                'alteradoem' => (int) ($campo['alteradoem'] ?? 0),
            ] + self::com_alternativas($tipo, $campo) + ($tipo === 'curricular' ? ['curricular' => [
                'unidadeids' => comum::ids_array($campo['curricular']['unidadeids'] ?? []),
                'ementaids' => comum::ids_array($campo['curricular']['ementaids'] ?? []),
                'conteudoids' => comum::ids_array($campo['curricular']['conteudoids'] ?? []),
            ]] : []);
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
            // Formulário pessoal: quem não é acompanhante nem dos perfis da
            // modalidade vê a linha sem o conteúdo (§11).
            $saida[] = self::restringir_resultado([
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
                // Siglas das legendas escolhidas nos campos do tipo legenda: a
                // tabela de Cadastrados mostra a legenda de cada registro.
                'legendasiglas' => self::siglas_legendas($informe->campos ?? ''),
                'checklist' => tarefas::checklist($id),
                'arquivado' => (int) $informe->arquivadaem > 0,
                // Reenvio: o informe foi reenviado e o que chegou para este usuário.
                'informacoes' => (int) ($reenvios[$id]['total'] ?? 0),
                'informacoesnovas' => (int) ($reenvios[$id]['novas'] ?? 0),
                'recebidas' => (int) ($reenvios[$id]['recebidas'] ?? 0),
                'timecreated' => (int) $informe->timecreated,
                'etapaatual' => $etapa,
                'arquivo' => self::arquivo_info($id),
            ] + self::dados_sem_fluxo($informe), $informe);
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
        // O detalhe também alimenta o Acompanhamento dos relatórios discente e
        // docente, em que `$userid` é a pessoa do relatório: a restrição do
        // formulário pessoal é sempre de quem está lendo (a sessão) (§11).
        return self::restringir_resultado([
            'id' => (int) $informe->id,
            'title' => (string) $informe->title,
            'name' => (string) $informe->title,
            'tipoid' => (int) $informe->tipoid,
            'tipo' => (string) $DB->get_field(enquetes::TABELA_TIPO, 'title', ['id' => (int) $informe->tipoid]),
            'informemodalidadeid' => (int) ($informe->informemodalidadeid ?? 0),
            'modalidadenome' => self::nome_modalidade((int) ($informe->informemodalidadeid ?? 0)),
            'informemodalidadetextoid' => (int) ($informe->informemodalidadetextoid ?? 0),
            'modalidadetextonome' => self::nome_modalidade_texto((int) ($informe->informemodalidadetextoid ?? 0)),
            // Perfis que podem selecionar a modalidade de informe na escolha (vazio = todos):
            // o CSV do relatório leva a mesma coluna `perfis` do CSV da etapa.
            'modalidadeperfis' => self::perfis_da_modalidade($DB->get_field(
                self::TABELA_MODALIDADE_TEXTO,
                'perfis',
                ['id' => (int) ($informe->informemodalidadetextoid ?? 0)]
            ) ?: ''),
            'campos' => self::campos_com_reenvios($id, $informe->campos ?? ''),
            // Formulário do tipo Enquete: período, destinatários e as respostas de cada um.
            'natureza' => self::natureza_do_informe($informe),
            'datainicio' => (int) ($informe->datainicio ?? 0),
            'datafim' => (int) ($informe->datafim ?? 0),
            'destinatarios' => count(comum::ids_array($informe->userids ?? '')),
            'respostas' => self::natureza_do_informe($informe) === 'enquete' ? self::respostas_do_informe($informe) : [],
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
        ] + self::dados_sem_fluxo($informe), $informe);
    }

    /**
     * Exclui um informe com o fluxo e o anexo.
     *
     * O informe usa as tabelas da enquete, então a limpeza de caixas, movimentos,
     * pareceres e etapas é a de `enquetes::excluir()`, que também chama
     * `remover_conteudo()` pela satélite da modalidade.
     *
     * @param int $id
     */
    public static function excluir(int $id): void {
        global $DB;
        if ($DB->get_field(enquetes::TABELA_ENQUETE, 'modalidade', ['id' => $id]) !== self::MODALIDADE) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        enquetes::excluir('enquete', $id);
    }

    /**
     * Apaga o que o informe guarda fora da `_enquete`: as informações trocadas
     * durante a análise (e as marcas de leitura delas), o anexo e os uploads dos
     * campos.
     *
     * Rotina única dos dois caminhos de exclusão — `excluir()` e a satélite de
     * `enquetes::excluir()` —: sem ela, a exclusão genérica deixava reenvios e
     * arquivos órfãos. Idempotente.
     *
     * @param int $id id do informe em `_enquete`
     */
    public static function remover_conteudo(int $id): void {
        global $DB;
        $DB->delete_records(self::TABELA_REENVIO, ['informeid' => $id]);
        $DB->delete_records(self::TABELA_REENVIO_VISTO, ['informeid' => $id]);
        $fs = get_file_storage();
        $contexto = \context_system::instance()->id;
        $fs->delete_area_files($contexto, 'local_gestaoacademica', self::FILEAREA, $id);
        $fs->delete_area_files($contexto, 'local_gestaoacademica', self::FILEAREA_CAMPOS, $id);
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
     * @param array $opcoes uso interno de `salvar_lote()` (nunca do payload):
     *                      `manterrascunhos` (o mesmo upload vale para todos os
     *                      informes do lote) e `acompanhantesaceitos` (membros da
     *                      subturma, aceitos como acompanhante)
     * @return int id do informe
     */
    public static function salvar(array $dados, int $userid, array $opcoes = []): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        if ($id > 0) {
            return self::atualizar($id, $dados, $userid);
        }
        $manterrascunhos = !empty($opcoes['manterrascunhos']);
        $aceitos = comum::ids_array($opcoes['acompanhantesaceitos'] ?? []);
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
            // A modalidade escolhida precisa estar liberada para o perfil de quem
            // encaminha: a tela já recebe a lista recortada, mas o payload pode
            // trazer qualquer id (§11).
            $perfismodalidade = comum::perfis_gravados(
                $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'perfis', ['id' => $informemodalidadetextoid])
            );
            if (!comum::perfil_alcanca($perfismodalidade, $userid)) {
                throw new \moodle_exception('erro_modalidade_informe_fora_do_perfil', 'local_gestaoacademica');
            }
            // Acontecimentos pessoais/profissionais: só com informações pessoais.
            self::validar_modalidade_restrita($informemodalidadetextoid);
        } else {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
            if (!enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
                throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
            }
        }
        $ehenquete = $informemodalidadetextoid > 0 && self::natureza($DB->get_field(
            self::TABELA_MODALIDADE_TEXTO, 'natureza', ['id' => $informemodalidadetextoid]
        )) === 'enquete';
        // "Fora do fluxo" é da modalidade de fluxo (§11): com ela, o informe pede o
        // usuário que acompanha o fluxo no lugar de quem encaminhou. O formulário do
        // tipo Enquete não tem acompanhante: ele vai a vários destinatários, como a
        // enquete, e cada um responde com as próprias respostas.
        $acompanhamento = $ehenquete
            ? ['semfluxo' => 0, 'acompanhanteid' => 0]
            : tarefas::acompanhamento($tipoid, self::MODALIDADE, $dados, $userid, $aceitos);
        $destinatarios = [];
        $subturmasenquete = [];
        if ($ehenquete) {
            // Destinatários como na Nova enquete: subturmas, menos os retirados, mais
            // os acrescentados (usuários ativos); quem encaminha sai da lista.
            $subturmasenquete = comum::ids_array($dados['subturmaids'] ?? []);
            if (!$subturmasenquete) {
                throw new \moodle_exception('erro_subturma_obrigatoria', 'local_gestaoacademica');
            }
            comum::validar_ids($subturmasenquete, 'local_gestaoacademica_subturma', 'erro_referencia_invalida');
            $destinatarios = array_values(array_unique(array_merge(
                array_values(array_diff(gestor::usuarios_de_subturmas($subturmasenquete), comum::ids_array($dados['removidos'] ?? []))),
                comum::ids_array($dados['adicionados'] ?? [])
            )));
            $existentes = array_map(static fn(array $u): int => (int) $u['id'], usuarios::por_ids($destinatarios));
            $destinatarios = array_values(array_filter(
                $destinatarios,
                static fn(int $uid): bool => $uid !== $userid && in_array($uid, $existentes, true)
            ));
            if (!$destinatarios) {
                throw new \moodle_exception('erro_destinatario_obrigatorio', 'local_gestaoacademica');
            }
        }
        // Modalidade do tipo Enquete: o período de resposta do acompanhante é
        // obrigatório, como na Nova enquete (encerramento inclusivo até o fim do dia).
        $inicio = 0;
        $fim = 0;
        if ($informemodalidadetextoid > 0 && self::natureza($DB->get_field(
            self::TABELA_MODALIDADE_TEXTO, 'natureza', ['id' => $informemodalidadetextoid]
        )) === 'enquete') {
            $inicio = comum::data_timestamp((string) ($dados['datainicio'] ?? ''), false);
            $fim = comum::data_timestamp((string) ($dados['datafim'] ?? ''), true);
            if ($inicio <= 0 || $fim <= 0 || $fim < $inicio) {
                throw new \moodle_exception('erro_datas_invalidas', 'local_gestaoacademica');
            }
        }
        comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
        // A descrição deixou de ser obrigatória: o conteúdo do informe são as
        // áreas de texto da modalidade. Sem descrição o registro é identificado pelo código.
        $areas = $informemodalidadetextoid > 0 ? self::areas_da_modalidade_texto($informemodalidadetextoid) : [];
        $campos = self::normalizar_campos($dados['campos'] ?? [], $areas);
        if ($ehenquete && array_key_exists('relacionamentos', $dados)) {
            // "Relacionar com" do envio (§11): as relações de cada pergunta são
            // escolhidas no modal "Nova enquete" e substituem as da modalidade no
            // snapshot deste formulário.
            $campos = self::aplicar_relacionamentos($campos, $dados['relacionamentos'], $userid);
        }
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        // O anexo é opcional: só valida quando um rascunho foi enviado.
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        // Uploads dos campos (chave campo-N → rascunho): validados antes da transação.
        $arquivoscampos = self::filtrar_arquivos_campos(
            self::normalizar_arquivos_campos($dados['arquivoscampos'] ?? []),
            $campos
        );
        foreach ($arquivoscampos as $draftcampo) {
            self::validar_rascunho_campo($draftcampo, $userid);
        }
        // A modalidade de check-list é **herdada da modalidade de formulário** (§11):
        // o formulário não a escolhe, e o valor do cliente é ignorado. Sem modalidade
        // de formulário (importação CSV) ela vem do payload. Com check-list, os itens
        // são copiados agora (snapshot): editar a modalidade depois não muda o
        // registro. O formato do snapshot é o mesmo para o informe e o aviso.
        $informemodalidadeid = $informemodalidadetextoid > 0
            ? self::checklist_da_modalidade_texto($informemodalidadetextoid)
            : (int) ($dados['informemodalidadeid'] ?? 0);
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
            'subturmaids' => comum::ids_json($subturmasenquete),
            // Formulário do tipo Enquete: a lista final de quem responde.
            'userids' => json_encode($destinatarios),
            'datainicio' => $inicio,
            'datafim' => $fim,
            'anonima' => 0,
            'modalidade' => self::MODALIDADE,
            'semfluxo' => $acompanhamento['semfluxo'],
            'acompanhanteid' => $acompanhamento['acompanhanteid'],
            'timecreated' => time(),
            'timemodified' => time(),
            'usermodified' => $userid,
        ];
        // Informações pessoais (§11): a marcação e os perfis da modalidade vão no
        // snapshot do envio, e a regra é conferida de novo — a fila da modalidade de
        // fluxo pode ter mudado depois do cadastro da modalidade.
        if (!$ehenquete && !empty($acompanhamento['semfluxo'])) {
            $snapshot = self::snapshot_pessoal($informemodalidadetextoid);
            if ($snapshot['pessoal']) {
                self::validar_pessoal(
                    json_decode((string) $snapshot['pessoalperfis'], true) ?: [],
                    $tipoid,
                    'formulario'
                );
            }
            $registro->pessoal = $snapshot['pessoal'];
            $registro->pessoalperfis = $snapshot['pessoalperfis'];
        }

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
            self::gravar_anexos_campos($informeid, $arquivoscampos, [], $userid, $manterrascunhos);
            if ($ehenquete) {
                // Como a enquete: o formulário vai à entrada de cada destinatário e o
                // fluxo começa depois da resposta (`caixas::responder()`).
                caixas::entregar_aos_usuarios($informeid, $destinatarios, $userid);
            } else {
                // A primeira análise vai para a entrada do responsável — também quando ele
                // é quem encaminhou: a tarefa é dele, o acompanhamento é que não é.
                caixas::entregar_etapa_inicial($informeid, $userid);
            }
            if ($acompanhamento['semfluxo']) {
                // O movimento registra a entrega ao acompanhante (§11).
                caixas::registrar_acompanhamento($informeid, $acompanhamento['acompanhanteid'], $userid);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            if ($informeid > 0) {
                get_file_storage()->delete_area_files($context->id, 'local_gestaoacademica', self::FILEAREA, $informeid);
                get_file_storage()->delete_area_files($context->id, 'local_gestaoacademica', self::FILEAREA_CAMPOS, $informeid);
            }
            $transacao->rollback($e);
        }
        return $informeid;
    }

    /**
     * Relacionamentos das perguntas escolhidos no envio do formulário do tipo
     * Enquete: característica social, função cognitiva ou legenda (`relacao`),
     * usuários (`avaliadoids`) e as listas de `enquetes::METADADOS_PERGUNTA` (cursos,
     * unidades didáticas, ementas, conteúdos curriculares e competências).
     *
     * O payload é a lista completa `[{ordem, relacao, avaliadoids, curriculares}]`,
     * pela `ordem` do campo no snapshot: a pergunta que não vem fica sem
     * relacionamento. Os ids passam pelas mesmas validações da modalidade.
     *
     * @param array $campos snapshot já normalizado
     * @param mixed $relacionamentos payload do cliente
     * @param int $userid quem encaminha (não pode ser relacionado como usuário)
     * @return array snapshot com os relacionamentos
     */
    private static function aplicar_relacionamentos(array $campos, $relacionamentos, int $userid): array {
        $porordem = [];
        foreach (is_array($relacionamentos) ? $relacionamentos : [] as $item) {
            if (is_array($item) && (int) ($item['ordem'] ?? 0) > 0) {
                $porordem[(int) $item['ordem']] = $item;
            }
        }
        $tipos = array_flip(self::CAMPO_DA_PERGUNTA);
        foreach ($campos as &$campo) {
            unset($campo['relacao'], $campo['avaliadoids'], $campo['curriculares']);
            $tipo = (string) ($tipos[(string) $campo['tipo']] ?? $campo['tipo']);
            $item = $porordem[(int) $campo['ordem']] ?? null;
            if ($item === null || in_array($tipo, enquetes::TIPOS_SEM_RELACAO, true)) {
                continue;
            }
            $relacao = enquetes::relacao_da_pergunta($item, $tipo);
            if ($relacao !== null) {
                $campo['relacao'] = $relacao;
            }
            $avaliadoids = enquetes::avaliados_da_pergunta($item, $tipo, $userid);
            if ($avaliadoids) {
                $campo['avaliadoids'] = $avaliadoids;
            }
            $curriculares = enquetes::curriculares_da_pergunta($item, $tipo);
            if ($curriculares) {
                $campo['curriculares'] = $curriculares;
            }
        }
        unset($campo);
        return $campos;
    }

    /**
     * Encaminha um informe **por usuário** escolhido a partir de subturmas (§11).
     *
     * Só vale com a modalidade de fluxo marcada "Fora do fluxo": cada usuário
     * mantido na seleção vira o acompanhante do seu informe. Os campos, a
     * check-list e os uploads são os mesmos em todos; cada informe recebe o
     * próprio Título `Informe_` + 4 números, o próprio fluxo e a própria entrega
     * (`salvar()` faz tudo, uma vez por usuário). A gravação é atômica: um usuário
     * inválido recusa o lote inteiro.
     *
     * O usuário precisa ser membro de uma das subturmas escolhidas: a lista de
     * ids do cliente sozinha não autoriza ninguém como acompanhante.
     *
     * @param array $dados o payload de `salvar()` + `subturmaids` e `userids`
     * @param int $userid quem encaminha
     * @return array<int, array{id: int, title: string, acompanhanteid: int}> informes criados
     */
    public static function salvar_lote(array $dados, int $userid): array {
        global $DB;
        $subturmaids = comum::ids_array($dados['subturmaids'] ?? []);
        if (!$subturmaids) {
            throw new \moodle_exception('erro_informe_lote_subturma', 'local_gestaoacademica');
        }
        $userids = comum::ids_array($dados['userids'] ?? []);
        if (!$userids) {
            throw new \moodle_exception('erro_informe_lote_usuarios', 'local_gestaoacademica');
        }
        if (count($userids) > self::MAX_LOTE) {
            throw new \moodle_exception('erro_informe_lote_limite', 'local_gestaoacademica', '', self::MAX_LOTE);
        }
        // O lote é do "Fora do fluxo": sem ele não há acompanhante para variar.
        $modalidadeid = (int) ($dados['informemodalidadetextoid'] ?? 0);
        $tipoid = $modalidadeid > 0
            ? (int) $DB->get_field(self::TABELA_MODALIDADE_TEXTO, 'tipoid', ['id' => $modalidadeid])
            : 0;
        if ($tipoid <= 0 || !tarefas::fora_do_fluxo($tipoid)) {
            throw new \moodle_exception('erro_informe_lote_fora_do_fluxo', 'local_gestaoacademica');
        }
        $subturmas = $DB->get_records_list('local_gestaoacademica_subturma', 'id', $subturmaids, '', 'id, userids');
        if (count($subturmas) !== count($subturmaids)) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $membros = [];
        foreach ($subturmas as $subturma) {
            $membros = array_merge($membros, comum::ids_array($subturma->userids));
        }
        $membros = array_values(array_unique($membros));
        // Quem encaminha sai automaticamente dos destinatários do envio por subturma
        // (Formulário e Enquete): ele não acompanha o próprio formulário
        // (`erro_fluxo_acompanhante_proprio`), e estar na subturma escolhida não pode
        // recusar o envio inteiro.
        $userids = array_values(array_diff($userids, [$userid]));
        if (!$userids) {
            throw new \moodle_exception('erro_informe_lote_usuarios', 'local_gestaoacademica');
        }
        foreach ($userids as $uid) {
            if (!in_array($uid, $membros, true)) {
                throw new \moodle_exception('erro_informe_lote_usuario_fora', 'local_gestaoacademica');
            }
        }
        $opcoes = ['manterrascunhos' => true, 'acompanhantesaceitos' => $membros];
        $criados = [];
        $transacao = $DB->start_delegated_transaction();
        foreach ($userids as $uid) {
            // Título gerado a cada volta: o anterior já está gravado, então o
            // próximo número não se repete dentro do lote.
            $codigo = self::proximo_codigo('informe');
            $id = self::salvar(['id' => 0, 'title' => $codigo, 'acompanhanteid' => $uid] + $dados, $userid, $opcoes);
            $criados[] = ['id' => $id, 'title' => $codigo, 'acompanhanteid' => $uid];
        }
        $transacao->allow_commit();
        // Os uploads foram copiados para cada informe: o rascunho sai agora.
        $fs = get_file_storage();
        $draftcontext = \context_user::instance($userid);
        foreach (self::normalizar_arquivos_campos($dados['arquivoscampos'] ?? []) as $draftitemid) {
            $fs->delete_area_files($draftcontext->id, 'user', 'draft', (int) $draftitemid);
        }
        return $criados;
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
        // Formulário pessoal: quem não lê o conteúdo recebeu os campos vazios e,
        // editando, apagaria o que foi preenchido — a edição é recusada (§11).
        if (!self::pode_ver_conteudo_id($id, $userid)) {
            throw new \moodle_exception('erro_informe_nao_disponivel', 'local_gestaoacademica');
        }
        $atual = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $id],
            'id, title, campos, informemodalidadetextoid, informemodalidadeid',
            MUST_EXIST
        );
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        if ($draftitemid > 0) {
            self::validar_arquivo($draftitemid, $userid);
        }
        $arquivoscampos = self::normalizar_arquivos_campos($dados['arquivoscampos'] ?? []);
        foreach ($arquivoscampos as $draftcampo) {
            self::validar_rascunho_campo($draftcampo, $userid);
        }
        $removercampos = self::normalizar_chaves_campos($dados['removerarquivoscampos'] ?? []);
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
        $camposnovos = $areaes || array_key_exists('campos', $dados)
            ? self::normalizar_campos($dados['campos'] ?? [], $areaes, self::decodificar_campos($atual->campos ?? ''))
            : self::decodificar_campos($atual->campos ?? '');
        if ($areaes || array_key_exists('campos', $dados)) {
            $registro->campos = json_encode($camposnovos, JSON_UNESCAPED_UNICODE);
        }
        // O upload do campo é de quem preenche: os campos do acompanhante não
        // recebem arquivo do formulário de quem encaminha.
        $arquivoscampos = self::filtrar_arquivos_campos($arquivoscampos, $camposnovos);
        // Modalidade de check-list herdada da modalidade de formulário: só muda quando
        // a **modalidade de formulário** muda. Mantida a modalidade, o snapshot fica
        // como está (com o que já foi marcado), inclusive nos registros antigos que
        // escolheram a check-list no próprio formulário.
        $trocoumodalidade = $modalidadetextoid > 0
            && $modalidadetextoid !== (int) ($atual->informemodalidadetextoid ?? 0);
        $informemodalidadeid = $trocoumodalidade
            ? self::checklist_da_modalidade_texto($modalidadetextoid)
            : (int) ($atual->informemodalidadeid ?? 0);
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
                '.png']                ]
            );
        }
        self::gravar_anexos_campos($id, $arquivoscampos, $removercampos, $userid);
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
     * Campos do informe "Fora do fluxo" para as telas (§11).
     *
     * @param \stdClass $registro linha da `_enquete`
     * @return array{semfluxo: bool, acompanhanteid: int, acompanhante: string}
     */
    public static function dados_sem_fluxo(\stdClass $registro): array {
        $semfluxo = !empty($registro->semfluxo);
        $acompanhanteid = $semfluxo ? (int) ($registro->acompanhanteid ?? 0) : 0;
        $nome = '';
        if ($acompanhanteid > 0) {
            $usuario = usuarios::por_ids([$acompanhanteid]);
            $nome = (string) ($usuario[0]['nome'] ?? get_string('usuario_removido', 'local_gestaoacademica'));
        }
        return ['semfluxo' => $semfluxo, 'acompanhanteid' => $acompanhanteid, 'acompanhante' => $nome];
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
        // Formulário pessoal: anexo, uploads, check-list e reenvios são conteúdo, e
        // ficam só com o acompanhante e os perfis da modalidade — nem a gestão
        // nem o criador sem o perfil os leem (§11).
        if (!self::pode_ver_conteudo_id($informeid, $userid)) {
            return false;
        }
        // O técnico acadêmico com o Informe liberado na matriz vê os cadastrados
        // (e o anexo de cada um), como a gestão (§15).
        if (capabilities::can_view() || autorizacoes::gere_servico('informe', $userid)) {
            return true;
        }
        if ((int) $DB->get_field(enquetes::TABELA_ENQUETE, 'usermodified', ['id' => $informeid]) === $userid) {
            return true;
        }
        // Informe sem fluxo: o acompanhante vê o registro (e o anexo) como o criador.
        if ($userid > 0 && $DB->record_exists(enquetes::TABELA_ENQUETE,
                ['id' => $informeid, 'semfluxo' => 1, 'acompanhanteid' => $userid])) {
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
    /**
     * O que o usuário já tinha visto do formulário, antes de marcar a leitura.
     *
     * O modal (Análise e Verificar) sinaliza o que é novo desde a visita anterior:
     * as informações acrescentadas com id acima de `ultimoreenvioid` e os campos e
     * itens de check-list alterados depois de `vistoem`. Precisa ser lido **antes**
     * de `marcar_reenvios_vistos()`, que avança as duas marcas.
     *
     * @param int $informeid
     * @param int $userid
     * @return array{vistoem: int, ultimoreenvioid: int}
     */
    public static function visto_anterior(int $informeid, int $userid): array {
        global $DB;
        $visto = $DB->get_record(
            self::TABELA_REENVIO_VISTO,
            ['informeid' => $informeid, 'userid' => $userid],
            'id, ultimoreenvioid, vistoem'
        );
        return [
            'vistoem' => $visto ? (int) $visto->vistoem : 0,
            'ultimoreenvioid' => $visto ? (int) $visto->ultimoreenvioid : 0,
        ];
    }

    public static function marcar_reenvios_vistos(int $informeid, int $userid): void {
        global $DB;
        if ($informeid <= 0 || $userid <= 0) {
            return;
        }
        $ultimo = (int) $DB->get_field_sql(
            "SELECT MAX(id) FROM {" . self::TABELA_REENVIO . "} WHERE informeid = :informeid",
            ['informeid' => $informeid]
        );
        $existente = $DB->get_record(
            self::TABELA_REENVIO_VISTO,
            ['informeid' => $informeid, 'userid' => $userid],
            'id, ultimoreenvioid, vistoem'
        );
        // `vistoem` apaga o selo "Nova informação" (alteração no Verificar): a
        // leitura grava o horário mesmo quando não há informação acrescentada.
        $agora = time();
        if ($existente) {
            $DB->update_record(self::TABELA_REENVIO_VISTO, (object) [
                'id' => (int) $existente->id,
                'ultimoreenvioid' => max((int) $existente->ultimoreenvioid, $ultimo),
                'vistoem' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
            return;
        }
        $DB->insert_record(self::TABELA_REENVIO_VISTO, (object) [
            'informeid' => $informeid,
            'userid' => $userid,
            'ultimoreenvioid' => $ultimo,
            'vistoem' => $agora,
            'timecreated' => $agora,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Registra uma alteração feita no modal Verificar do formulário (§11).
     *
     * Os campos do acompanhante e a check-list mudam o que os demais
     * participantes veem: a linha deles na Caixa mostra o selo "Nova informação"
     * até abrirem o formulário. Quem alterou já viu: a marca dele vai junto.
     *
     * @param int $informeid
     * @param int $userid quem alterou
     * @return void
     */
    public static function registrar_alteracao(int $informeid, int $userid): void {
        global $DB;
        if ($informeid <= 0) {
            return;
        }
        $DB->set_field(enquetes::TABELA_ENQUETE, 'alteradoem', time(), ['id' => $informeid]);
        self::marcar_reenvios_vistos($informeid, $userid);
    }

    /**
     * Formulários da lista com alteração ainda não vista pelo usuário.
     *
     * Uma consulta para a lista inteira da Caixa: alteração no Verificar
     * (`alteradoem`) depois da última leitura do usuário (`vistoem`, 0 sem leitura).
     *
     * @param int[] $informeids
     * @param int $userid quem está vendo a lista
     * @return array<int, int> id do formulário => horário da alteração
     */
    public static function alteracoes_novas(array $informeids, int $userid): array {
        global $DB;
        $ids = comum::ids_array($informeids);
        if (!$ids || $userid <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'an');
        $sql = "SELECT e.id, e.alteradoem
                  FROM {" . enquetes::TABELA_ENQUETE . "} e
             LEFT JOIN {" . self::TABELA_REENVIO_VISTO . "} v
                    ON v.informeid = e.id AND v.userid = :userid
                 WHERE e.id $insql
                   AND e.modalidade = :modalidade
                   AND e.alteradoem > 0
                   AND e.alteradoem > COALESCE(v.vistoem, 0)";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params + ['userid' => $userid, 'modalidade' => self::MODALIDADE]) as $r) {
            $saida[(int) $r->id] = (int) $r->alteradoem;
        }
        return $saida;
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
            'id, usermodified, arquivadaem, semfluxo, acompanhanteid',
            IGNORE_MISSING
        );
        return $registro ?: null;
    }

    /**
     * Quem acompanha o informe: a ponta que troca informações com o analista.
     *
     * É quem encaminhou; no informe "Fora do fluxo" é o acompanhante
     * escolhido no encaminhamento (§11).
     *
     * @param \stdClass $informe linha com usermodified, semfluxo e acompanhanteid
     * @return int
     */
    public static function acompanhante_de(\stdClass $informe): int {
        return !empty($informe->semfluxo)
            ? (int) ($informe->acompanhanteid ?? 0)
            : (int) ($informe->usermodified ?? 0);
    }

    /**
     * Linha do informe com o que as regras do acompanhante leem.
     *
     * @param int $informeid
     * @return \stdClass|null
     */
    private static function registro_acompanhante(int $informeid): ?\stdClass {
        global $DB;
        if ($informeid <= 0) {
            return null;
        }
        $registro = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $informeid, 'modalidade' => self::MODALIDADE],
            'id, title, campos, semfluxo, acompanhanteid, arquivadaem, usermodified, datainicio, datafim',
            IGNORE_MISSING
        );
        return $registro ?: null;
    }

    /**
     * O usuário é o acompanhante do informe e ainda há campo para ele preencher.
     *
     * A responsabilidade é marcada na **modalidade de informe**, campo a campo,
     * quando a modalidade de fluxo está "Fora do fluxo" (§11). Quem acompanha só
     * preenche os campos dele, e só até o arquivamento.
     *
     * @param int $informeid
     * @param int $userid
     * @return bool
     */
    public static function pode_preencher_campos(int $informeid, int $userid): bool {
        $registro = self::registro_acompanhante($informeid);
        if (!$registro || $userid <= 0 || (int) $registro->arquivadaem > 0 || empty($registro->semfluxo)) {
            return false;
        }
        if ((int) $registro->acompanhanteid !== $userid) {
            return false;
        }
        // Formulário do tipo Enquete: só responde dentro do período de resposta
        // (o encerramento vale até o fim do dia, gravado como 23:59:59).
        $agora = time();
        if (((int) $registro->datainicio > 0 && $agora < (int) $registro->datainicio)
                || ((int) $registro->datafim > 0 && $agora > (int) $registro->datafim)) {
            return false;
        }
        foreach (self::decodificar_campos($registro->campos ?? '') as $campo) {
            if (($campo['responsavel'] ?? 'encaminhador') === 'acompanhante') {
                return true;
            }
        }
        return false;
    }

    /**
     * Campos que o acompanhante preenche, com o valor gravado e o arquivo do upload.
     *
     * @param int $informeid
     * @param int $userid
     * @return array
     */
    public static function campos_do_acompanhante(int $informeid, int $userid): array {
        $registro = self::registro_acompanhante($informeid);
        if (!$registro || (int) $registro->acompanhanteid !== $userid) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $saida = [];
        foreach (self::decodificar_campos($registro->campos ?? '') as $campo) {
            if (($campo['responsavel'] ?? 'encaminhador') !== 'acompanhante') {
                continue;
            }
            $campo['arquivo'] = $campo['tipo'] === 'arquivo'
                ? self::arquivo_campo_info($informeid, (int) $campo['ordem'])
                : null;
            $saida[] = $campo;
        }
        return $saida;
    }

    /**
     * Grava os campos do acompanhante (somente os marcados como dele).
     *
     * @param int $informeid
     * @param array $dados campos [{ordem|nome, valor}], arquivoscampos e removerarquivoscampos
     * @param int $userid
     * @return array{preenchidos: int, arquivos: int}
     */
    public static function salvar_campos_acompanhante(int $informeid, array $dados, int $userid): array {
        global $DB;
        if (!self::pode_preencher_campos($informeid, $userid)) {
            throw new \moodle_exception('erro_informe_campos_acompanhante', 'local_gestaoacademica');
        }
        $registro = self::registro_acompanhante($informeid);
        $campos = self::decodificar_campos($registro->campos ?? '');
        $porordem = [];
        $pornome = [];
        foreach (is_array($dados['campos'] ?? null) ? $dados['campos'] : [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            $nome = trim((string) ($item['nome'] ?? ''));
            $valor = (string) ($item['valor'] ?? '');
            if ($nome !== '') {
                $pornome[$nome] = $valor;
            }
            if (isset($item['ordem'])) {
                $porordem[(int) $item['ordem']] = $valor;
            }
        }
        $ordens = [];
        foreach ($campos as $indice => $campo) {
            if (($campo['responsavel'] ?? 'encaminhador') !== 'acompanhante') {
                continue;
            }
            $ordens[] = (int) $campo['ordem'];
            $valoranterior = (string) ($campo['valor'] ?? '');
            $valor = $porordem[(int) $campo['ordem']] ?? $pornome[$campo['nome']] ?? '';
            $tipo = (string) $campo['tipo'];
            $categoriaid = $tipo === 'legenda' ? (int) ($campo['categoriaid'] ?? 0) : 0;
            $multipla = $tipo === 'legenda' && !empty($campo['multipla']);
            $legenda = $multipla ? self::legendas_do_valor($valor, (string) $campo['nome'], $categoriaid) : null;
            $campos[$indice]['valor'] = $legenda !== null ? $legenda['valor'] : self::validar_valor_campo(
                $tipo,
                $valor,
                (string) $campo['nome'],
                $categoriaid,
                $campo['alternativas'] ?? []
            );
            if ($legenda !== null) {
                $campos[$indice]['valores'] = $legenda['valores'];
                $campos[$indice]['siglas'] = $legenda['siglas'];
            }
            if ($tipo === 'curricular') {
                $resolvido = self::curricular_do_valor($valor, (string) $campo['nome']);
                $campos[$indice]['valor'] = $resolvido['texto'];
                $campos[$indice]['curricular'] = $resolvido['ids'];
            }
            // A sigla é do snapshot: regravada junto com o valor escolhido.
            $campos[$indice]['sigla'] = $legenda !== null ? $legenda['sigla'] : ($tipo === 'legenda'
                ? legendas::sigla_do_titulo((string) $campos[$indice]['valor'])
                : '');
            // Valor diferente do gravado: o campo é "novo" para os demais (§11).
            if ((string) $campos[$indice]['valor'] !== $valoranterior) {
                $campos[$indice]['alteradoem'] = time();
            }
        }
        // Só os uploads dos campos dele entram (e só os dele saem).
        $pertence = static fn(string $chave): bool => in_array(
            (int) substr($chave, strlen(self::PASTA_CAMPO)),
            $ordens,
            true
        );
        $arquivos = array_filter(
            self::normalizar_arquivos_campos($dados['arquivoscampos'] ?? []),
            $pertence,
            ARRAY_FILTER_USE_KEY
        );
        foreach ($arquivos as $draftitemid) {
            self::validar_rascunho_campo($draftitemid, $userid);
        }
        $remover = array_values(array_filter(
            self::normalizar_chaves_campos($dados['removerarquivoscampos'] ?? []),
            $pertence
        ));
        // Upload trocado ou removido também conta como alteração do campo.
        foreach ($campos as $indice => $campo) {
            $chave = self::PASTA_CAMPO . (int) $campo['ordem'];
            if (isset($arquivos[$chave]) || in_array($chave, $remover, true)) {
                $campos[$indice]['alteradoem'] = time();
            }
        }
        $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
            'id' => $informeid,
            'campos' => json_encode($campos, JSON_UNESCAPED_UNICODE),
            'timemodified' => time(),
        ]);
        self::gravar_anexos_campos($informeid, $arquivos, $remover, $userid);
        // Os demais participantes veem o selo "Nova informação" na Caixa.
        self::registrar_alteracao($informeid, $userid);
        return ['preenchidos' => count($ordens), 'arquivos' => count($arquivos)];
    }

    /**
     * Remove dos rascunhos os uploads dos campos que são do acompanhante.
     *
     * @param array $arquivos chave campo-N → draftitemid
     * @param array $campos snapshot do informe
     * @return array
     */
    private static function filtrar_arquivos_campos(array $arquivos, array $campos): array {
        $acompanhante = [];
        foreach ($campos as $campo) {
            if (($campo['responsavel'] ?? 'encaminhador') === 'acompanhante') {
                $acompanhante[] = (int) ($campo['ordem'] ?? 0);
            }
        }
        foreach (array_keys($arquivos) as $chave) {
            if (in_array((int) substr((string) $chave, strlen(self::PASTA_CAMPO)), $acompanhante, true)) {
                unset($arquivos[$chave]);
            }
        }
        return $arquivos;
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
        if (!$informe || (int) $informe->arquivadaem > 0 || self::analise_concluida($informeid)
                // Formulário pessoal: só quem lê o conteúdo troca informações (§11).
                || !self::pode_ver_conteudo_id($informeid, $userid)) {
            return false;
        }
        // Quem acompanha (o criador ou, sem fluxo, o acompanhante) e o analista atual.
        if ($userid > 0 && self::acompanhante_de($informe) === $userid) {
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
        // O analista devolve a quem acompanha; quem acompanha reenvia ao analista.
        $acompanhante = self::acompanhante_de($informe);
        if ($userid !== $acompanhante) {
            return $acompanhante;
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
     * @return array<int, array{ordem: int, nome: string, tipo: string, valor: string, preenchidopor: string}>
     */
    public static function campos_com_reenvios(int $informeid, $campos): array {
        global $DB;
        $saida = self::decodificar_campos($campos);
        // Quem preencheu cada campo: quem encaminhou o informe ou, no campo marcado
        // na modalidade, o acompanhante do fluxo (§11). O nome é derivado do
        // registro (`usermodified`/`acompanhanteid`), não copiado no snapshot.
        $registro = $informeid > 0
            ? $DB->get_record(
                enquetes::TABELA_ENQUETE,
                ['id' => $informeid],
                'usermodified, semfluxo, acompanhanteid',
                IGNORE_MISSING
            )
            : null;
        $nomes = $registro ? usuarios::nomes_por_ids([
            (int) $registro->usermodified,
            !empty($registro->semfluxo) ? (int) $registro->acompanhanteid : 0,
        ]) : [];
        $preenchidopor = static function (string $responsavel) use ($registro, $nomes): string {
            if (!$registro) {
                return '';
            }
            $userid = $responsavel === 'acompanhante' && !empty($registro->semfluxo)
                ? (int) $registro->acompanhanteid
                : (int) $registro->usermodified;
            return (string) ($nomes[$userid] ?? '');
        };
        // Os campos de upload não têm valor de texto: o link do arquivo acompanha o
        // campo, para o detalhe/Análise/Relatório mostrarem o que foi anexado.
        foreach ($saida as $indice => $campo) {
            if ($campo['tipo'] === 'arquivo') {
                $saida[$indice]['arquivo'] = self::arquivo_campo_info($informeid, (int) $campo['ordem']);
            }
            $saida[$indice]['preenchidopor'] = $preenchidopor((string) ($campo['responsavel'] ?? 'encaminhador'));
        }
        foreach (self::reenvios($informeid) as $reenvio) {
            $saida[] = [
                'ordem' => count($saida) + 1,
                'coluna' => '',
                'nome' => (string) $reenvio['title'],
                'tipo' => 'input',
                'valor' => (string) $reenvio['texto'],
                // Id da informação: nova quando acima da última lida pelo usuário.
                'reenvioid' => (int) ($reenvio['id'] ?? 0),
                'arquivo' => null,
                // A informação é de quem a acrescentou, não de um campo da modalidade.
                'preenchidopor' => '',
            ];
        }
        return $saida;
    }

    /**
     * Informações do arquivo de um campo de upload, para o link da leitura.
     *
     * @param int $informeid
     * @param int $ordem ordem do campo no snapshot
     * @return array|null
     */
    public static function arquivo_campo_info(int $informeid, int $ordem): ?array {
        if ($informeid <= 0 || $ordem <= 0) {
            return null;
        }
        $context = \context_system::instance();
        $pasta = '/' . self::PASTA_CAMPO . $ordem . '/';
        $files = get_file_storage()->get_area_files(
            $context->id,
            'local_gestaoacademica',
            self::FILEAREA_CAMPOS,
            $informeid,
            'filename',
            false
        );
        foreach ($files as $file) {
            if ($file->is_directory() || $file->get_filepath() !== $pasta) {
                continue;
            }
            return [
                'nome' => $file->get_filename(),
                'tamanho' => (int) $file->get_filesize(),
                'url' => \moodle_url::make_pluginfile_url(
                    $context->id,
                    'local_gestaoacademica',
                    self::FILEAREA_CAMPOS,
                    $informeid,
                    $pasta,
                    $file->get_filename()
                )->out(false),
            ];
        }
        return null;
    }

    /**
     * Normaliza o mapa de rascunhos dos campos: chave campo-N → draftitemid > 0.
     *
     * @param mixed $valor
     * @return array<string, int>
     */
    private static function normalizar_arquivos_campos($valor): array {
        $saida = [];
        foreach (is_array($valor) ? $valor : [] as $chave => $draftitemid) {
            $chave = (string) $chave;
            $draftitemid = (int) $draftitemid;
            if (!preg_match('/^' . self::PASTA_CAMPO . '\d+$/', $chave) || $draftitemid <= 0) {
                continue;
            }
            $saida[$chave] = $draftitemid;
        }
        return $saida;
    }

    /**
     * Normaliza as chaves de campos cujo arquivo deve sair (edição).
     *
     * @param mixed $valor
     * @return string[]
     */
    private static function normalizar_chaves_campos($valor): array {
        $saida = [];
        foreach (is_array($valor) ? $valor : [] as $chave) {
            $chave = (string) $chave;
            if (preg_match('/^' . self::PASTA_CAMPO . '\d+$/', $chave)) {
                $saida[] = $chave;
            }
        }
        return $saida;
    }

    /**
     * Valida extensão e tamanho dos arquivos de um rascunho de campo.
     *
     * @param int $draftitemid
     * @param int $userid
     */
    private static function validar_rascunho_campo(int $draftitemid, int $userid): void {
        $context = \context_user::instance($userid);
        $files = get_file_storage()->get_area_files($context->id, 'user', 'draft', $draftitemid, 'id', false);
        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }
            self::validar_arquivo_campo($file);
        }
    }

    /**
     * Extensão e tamanho de um arquivo de campo.
     *
     * @param \stored_file $file
     */
    private static function validar_arquivo_campo(\stored_file $file): void {
        $extensao = '.' . \core_text::strtolower(pathinfo($file->get_filename(), PATHINFO_EXTENSION));
        if (!in_array($extensao, self::EXTENSOES_CAMPO, true)) {
            throw new \moodle_exception(
                'erro_modalidade_informe_arquivo_tipo',
                'local_gestaoacademica',
                '',
                implode(', ', self::EXTENSOES_CAMPO)
            );
        }
        if ($file->get_filesize() > self::MAXBYTES) {
            throw new \moodle_exception('erro_modalidade_informe_arquivo_tamanho', 'local_gestaoacademica', '', self::MAXBYTES / 1048576);
        }
    }

    /**
     * Move os rascunhos dos campos para a área de arquivos, um diretório por campo.
     *
     * @param int $informeid
     * @param array $arquivos chave campo-N → draftitemid
     * @param string[] $remover chaves cujo arquivo atual sai
     * @param int $userid
     * @param bool $manterrascunhos não apaga o rascunho depois da cópia (lote: o
     *                              mesmo arquivo vai para cada informe e o lote o
     *                              apaga no fim)
     */
    private static function gravar_anexos_campos(
        int $informeid,
        array $arquivos,
        array $remover,
        int $userid,
        bool $manterrascunhos = false
    ): void {
        $fs = get_file_storage();
        $context = \context_system::instance();
        $draftcontext = \context_user::instance($userid);
        foreach ($remover as $chave) {
            self::limpar_pasta_campo($informeid, $chave);
        }
        foreach ($arquivos as $chave => $draftitemid) {
            if (in_array($chave, $remover, true)) {
                continue;
            }
            $files = $fs->get_area_files($draftcontext->id, 'user', 'draft', $draftitemid, 'id', false);
            foreach ($files as $file) {
                if ($file->is_directory()) {
                    continue;
                }
                self::validar_arquivo_campo($file);
                // Um arquivo por campo: o novo substitui o atual.
                self::limpar_pasta_campo($informeid, $chave);
                $fs->create_file_from_storedfile((object) [
                    'contextid' => $context->id,
                    'component' => 'local_gestaoacademica',
                    'filearea' => self::FILEAREA_CAMPOS,
                    'itemid' => $informeid,
                    'filepath' => '/' . $chave . '/',
                    'filename' => $file->get_filename(),
                ], $file);
                break;
            }
            if (!$manterrascunhos) {
                $fs->delete_area_files($draftcontext->id, 'user', 'draft', $draftitemid);
            }
        }
    }

    /**
     * Apaga os arquivos de um campo (a pasta `campo-N` da área dos campos).
     *
     * @param int $informeid
     * @param string $chave
     */
    private static function limpar_pasta_campo(int $informeid, string $chave): void {
        $context = \context_system::instance();
        $files = get_file_storage()->get_area_files(
            $context->id,
            'local_gestaoacademica',
            self::FILEAREA_CAMPOS,
            $informeid,
            'id',
            false
        );
        $pasta = '/' . $chave . '/';
        foreach ($files as $file) {
            if ($file->is_directory() || $file->get_filepath() !== $pasta) {
                continue;
            }
            $file->delete();
        }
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
