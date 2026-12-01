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
 * Núcleo comum do fluxo (AGENTS.md §11 e §16): a modalidade de fluxo (`_fluxo_tipo`,
 * com a fila de tarefas), a tabela `_enquete` — onde vivem os registros de todas as
 * modalidades (formulário, aviso, lista de presença e diários) —, as respostas e o
 * construtor/validador de perguntas usado pelo formulário do tipo Enquete. O serviço
 * de enquete e a modalidade de enquete saíram do plugin (versão 2026111727); o nome
 * da classe e da tabela ficou por compatibilidade.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enquetes {
    /** Tabela de tipos. */
    public const TABELA_TIPO = 'local_gestaoacademica_fluxo_tipo';

    /**
     * Metadados curriculares da modalidade de formulário do tipo Enquete (opcionais): coluna JSON →
     * [tabela referenciada, erro de id inexistente]. Só descrevem a modalidade;
     * não mudam destinatários nem o fluxo da enquete.
     */
    public const METADADOS_MODALIDADE = [
        'cursoids' => ['local_gestaoacademica_curso', 'erro_modalidade_enquete_curso_invalido'],
        'unidadeids' => ['local_gestaoacademica_unidade_curricular', 'erro_modalidade_enquete_unidade_invalida'],
        'ementaids' => ['local_gestaoacademica_unidade_curricular_ementa', 'erro_modalidade_enquete_ementa_invalida'],
        'conteudoids' => ['local_gestaoacademica_unidade_curricular_elemento', 'erro_modalidade_enquete_conteudo_invalido'],
    ];

    /**
     * Listas que uma **pergunta** relaciona pelo "Relacionar com" do envio (§11): os
     * metadados curriculares da modalidade mais as competências. Não são colunas da
     * modalidade — moram no JSON da pergunta (`curriculares`).
     */
    public const METADADOS_PERGUNTA = self::METADADOS_MODALIDADE + [
        'competenciaids' => ['local_gestaoacademica_competencia', 'erro_pergunta_curricular_invalido'],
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
    public const MODALIDADES = ['informe', 'publicacao', 'lista_presenca', 'rotina'];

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
     * Tipos de pergunta **sem** "Relacionar com" e avaliados: só o rótulo (texto de
     * apoio, sem resposta). Todos os demais aceitam os dois metadados.
     */
    public const TIPOS_SEM_RELACAO = ['rotulo'];

    /**
     * Perguntas de escala, as únicas cuja resposta vira nota 0–100 do item
     * relacionado em `avaliacoes_formulario`; nas outras a relação e os avaliados
     * ficam como metadado da pergunta (leitura e CSV).
     */
    public const TIPOS_COM_NOTA = ['likert5', 'escala10'];

    /** O que uma pergunta de escala pode avaliar: tipo da relação => tabela. */
    public const RELACOES_PERGUNTA = [
        'caracteristica' => 'local_gestaoacademica_caracteristica_social',
        'funcao' => 'local_gestaoacademica_funcao_cognitiva',
        'legenda' => 'local_gestaoacademica_legenda',
    ];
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
     * Detalhe da modalidade de fluxo (`tipo`) ou de um registro do fluxo
     * (`enquete`, a linha de `_enquete` de qualquer modalidade) para o drawer
     * somente leitura (§12).
     *
     * @param string $entidade tipo ou enquete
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
     * Exclui a modalidade de fluxo (`tipo`) ou um registro do fluxo (`enquete`, de
     * qualquer modalidade), que leva junto caixas, movimentos, respostas e etapas.
     *
     * Tipo em uso não é excluído: o registro encaminhado ficaria órfão.
     *
     * @param string $entidade tipo ou enquete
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
        if ($coluna === 'competenciaids') {
            // A competência só é relacionada pela pergunta, não pela modalidade.
            informes::remover_curricular($coluna, $id);
            return;
        }
        if (isset(self::METADADOS_MODALIDADE[$coluna])) {
            // Os metadados curriculares moram na modalidade de formulário do tipo Enquete.
            comum::remover_id_json(informes::TABELA_MODALIDADE_TEXTO, $coluna, $id, $userid);
            // E das perguntas que o relacionam (senão a modalidade não regrava).
            informes::remover_curricular($coluna, $id);
        }
    }

    /**
     * Valida as perguntas de uma modalidade: tipo conhecido, enunciado obrigatório e
     * alternativas fixas quando o tipo as exige.
     *
     * @param mixed $perguntas
     * @param int $userid usuário que está salvando (não pode se escolher como avaliado)
     * @return array lista normalizada
     */
    public static function validar_perguntas($perguntas, int $userid = 0): array {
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
            // Relação opcional da pergunta com o que ela avalia (característica
            // social, função cognitiva ou legenda); todos os tipos menos o rótulo.
            $relacao = self::relacao_da_pergunta($p, $tipo);
            if ($relacao !== null) {
                $saida[count($saida) - 1]['relacao'] = $relacao;
            }
            // Metadados curriculares da pergunta (curso, unidade, ementa e conteúdo),
            // relacionamentos do "Relacionar com" como os usuários (menos no rótulo).
            $curriculares = self::curriculares_da_pergunta($p, $tipo);
            if ($curriculares) {
                $saida[count($saida) - 1]['curriculares'] = $curriculares;
            }
            // Avaliados opcionais da pergunta: usuários sobre quem ela é (menos no rótulo).
            $avaliadoids = self::avaliados_da_pergunta($p, $tipo, $userid);
            if ($avaliadoids) {
                $saida[count($saida) - 1]['avaliadoids'] = $avaliadoids;
            }
            // O peso viaja junto da modalidade, para o relatório exportar a nota de cada
            // rótulo mesmo se a escala fixa mudar depois.
            if ($tipo === 'likert5') {
                $saida[count($saida) - 1]['pesos'] = self::PESOS_LIKERT;
            }
        }
        return $saida;
    }

    /**
     * Avaliados escolhidos na pergunta, validados.
     *
     * Todos os tipos guardam avaliados, menos o rótulo (`TIPOS_SEM_RELACAO`), que
     * descarta o campo.
     * Quem está cadastrando não pode escolher a si mesmo como avaliado.
     *
     * @param array $pergunta pergunta vinda do cliente
     * @param string $tipo tipo já validado
     * @param int $userid usuário que está salvando (0 dispensa a checagem de si mesmo)
     * @return int[]
     */
    public static function avaliados_da_pergunta(array $pergunta, string $tipo, int $userid = 0): array {
        if (in_array($tipo, self::TIPOS_SEM_RELACAO, true)) {
            return [];
        }
        $avaliadoids = comum::ids_array($pergunta['avaliadoids'] ?? []);
        if (!$avaliadoids) {
            return [];
        }
        if ($userid > 0 && in_array($userid, $avaliadoids, true)) {
            throw new \moodle_exception('erro_pergunta_avaliado_proprio_usuario', 'local_gestaoacademica');
        }
        if (count($avaliadoids) > informes::MAX_AVALIADOS) {
            throw new \moodle_exception('erro_avaliados_limite', 'local_gestaoacademica', '', informes::MAX_AVALIADOS);
        }
        $existentes = array_map(static fn(array $u): int => (int) $u['id'], usuarios::por_ids($avaliadoids));
        foreach ($avaliadoids as $uid) {
            if ($uid <= 1 || !in_array($uid, $existentes, true)) {
                throw new \moodle_exception('erro_pergunta_avaliado_invalido', 'local_gestaoacademica');
            }
        }
        return $avaliadoids;
    }

    /**
     * Metadados curriculares da pergunta (`curriculares`: cursoids, unidadeids,
     * ementaids e conteudoids), validados contra os cadastros. Só as listas com ids
     * ficam; o rótulo descarta o campo. Id inexistente é recusado.
     *
     * @param array $pergunta pergunta vinda do cliente
     * @param string $tipo tipo já validado
     * @return array<string, int[]> vazio sem metadado
     */
    public static function curriculares_da_pergunta(array $pergunta, string $tipo): array {
        global $DB;
        $dados = $pergunta['curriculares'] ?? null;
        if (!is_array($dados) || in_array($tipo, self::TIPOS_SEM_RELACAO, true)) {
            return [];
        }
        $saida = [];
        foreach (self::METADADOS_PERGUNTA as $coluna => [$tabela]) {
            $ids = comum::ids_array($dados[$coluna] ?? []);
            if (!$ids) {
                continue;
            }
            [$in, $params] = $DB->get_in_or_equal($ids);
            if ($DB->count_records_select($tabela, "id $in", $params) !== count($ids)) {
                throw new \moodle_exception('erro_pergunta_curricular_invalido', 'local_gestaoacademica');
            }
            $saida[$coluna] = $ids;
        }
        return $saida;
    }

    /**
     * Relação da pergunta com o item que ela avalia, validada.
     *
     * Todos os tipos se relacionam, menos o rótulo (`TIPOS_SEM_RELACAO`), que
     * descarta a relação. Só as de escala (`TIPOS_COM_NOTA`) geram nota; nas demais a
     * relação é metadado. Tipo de relação desconhecido ou id inexistente é recusado.
     *
     * @param array $pergunta pergunta como veio do cliente
     * @param string $tipo tipo da pergunta, já validado
     * @return array|null ['tipo' => string, 'id' => int] ou null sem relação
     */
    public static function relacao_da_pergunta(array $pergunta, string $tipo): ?array {
        global $DB;
        $relacao = $pergunta['relacao'] ?? null;
        if (!is_array($relacao) || in_array($tipo, self::TIPOS_SEM_RELACAO, true)) {
            return null;
        }
        $tiporelacao = (string) ($relacao['tipo'] ?? '');
        $id = (int) ($relacao['id'] ?? 0);
        if ($tiporelacao === '' && $id === 0) {
            return null;
        }
        if (!isset(self::RELACOES_PERGUNTA[$tiporelacao]) || $id <= 0
                || !$DB->record_exists(self::RELACOES_PERGUNTA[$tiporelacao], ['id' => $id])) {
            throw new \moodle_exception('erro_pergunta_relacao_invalida', 'local_gestaoacademica');
        }
        return ['tipo' => $tiporelacao, 'id' => $id];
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

}
