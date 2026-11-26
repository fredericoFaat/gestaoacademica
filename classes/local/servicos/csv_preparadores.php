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
 * Validadores da importação do CSV, um método por entidade.
 *
 * Extraído de `csv` sem alterar o corpo dos métodos: a fachada (`csv`) continua
 * sendo a porta única (`exportar()`, `analisar()`, `importar()` e `modalidade()`).
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait csv_preparadores {
    /**
     * Grupo, turma e subturma: nome, código, descrição e vínculos resolvidos.
     *
     * @param array $linha
     * @param string $entidade
     * @return array
     */
    private static function preparar_cadastro(array $linha, string $entidade): array {
        $resolucao = self::resolver_vinculos($linha, $entidade);
        $erros = [];
        foreach ($resolucao['nao_encontrados'] as $token) {
            $erros[] = 'Vínculo não encontrado: ' . $token;
        }
        // A tela carrega os usuários do vínculo assim que ele é escolhido: a turma
        // traz os usuários dos grupos e a subturma os das turmas. O arquivo pode
        // deixar `usuarios` vazio (a coluna é o snapshot do multiselect), então a
        // importação aplica a mesma regra — sem isso a turma importada nasceria sem
        // usuários enquanto o mesmo cadastro feito na tela viria preenchido.
        if (
            in_array($entidade, ['turma', 'subturma'], true)
                && empty($resolucao['vinculos']['userids'])
        ) {
            $resolucao['vinculos']['userids'] = $entidade === 'turma'
                ? gestor::usuarios_de_grupos($resolucao['vinculos']['groupids'] ?? [])
                : gestor::usuarios_de_turmas($resolucao['vinculos']['turmaids'] ?? []);
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ] + $resolucao['vinculos'], 'erros' => $erros];
    }

    /**
     * Tipo de enquete: fluxo no formato analise:usuario|arquivamento:usuario.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_tipo(array $linha): array {
        $fila = self::tarefas_do_csv((string) $linha['tarefas']);
        $modalidades = self::modalidades_do_csv((string) $linha['modalidades']);
        return ['dados' => [
            'title' => $linha['codigo'],
            'modalidades' => $modalidades['modalidades'],
            'forafluxo' => self::sim_nao((string) ($linha['forafluxo'] ?? '')),
            'tarefas' => $fila['tarefas'],
        ], 'erros' => array_merge($fila['erros'], $modalidades['erros'])];
    }

    /**
     * Modalidade: perguntas em JSON, como na exportação.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modalidade(array $linha): array {
        // A modalidade carrega a modalidade de fluxo: é ela que define a fila da enquete.
        $tipoid = self::id_por_token_modalidade(
            enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'],
            informes::MODALIDADE
        );
        if (!$tipoid) {
            return ['dados' => [], 'erros' => [
                'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)'),
            ]];
        }
        $perguntas = json_decode((string) $linha['perguntas'], true);
        if (!is_array($perguntas)) {
            return ['dados' => [], 'erros' => [
                'Perguntas inválidas: informe um JSON com tipo e enunciado, como '
                . '[{"tipo":"escala10","enunciado":"Pergunta"}].',
            ]];
        }
        try {
            $perguntas = enquetes::validar_perguntas($perguntas);
        } catch (\moodle_exception $e) {
            return ['dados' => [], 'erros' => [$e->getMessage()]];
        }
        // Perfis que veem a modalidade na escolha: vazio = todos (§11).
        $perfis = comum::normalizar_perfis($linha['perfis'] ?? '');
        $erros = [];
        foreach (preg_split('/[|,;]+/', trim((string) ($linha['perfis'] ?? ''))) ?: [] as $token) {
            $token = trim($token);
            if ($token !== '' && comum::perfil_por_token($token) === '') {
                $erros[] = 'Perfil desconhecido em perfis: ' . $token
                    . ' (use docente, tecnico, pedagogo, psicopedagogo, gestor_academico ou discente).';
            }
        }
        // Metadados curriculares (opcionais): Título, `Título#id` ou id, por `|`.
        $dados = [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'perguntas' => $perguntas,
            'perfis' => $perfis,
        ];
        $rotulos = ['cursoids' => 'Curso acadêmico', 'unidadeids' => 'Unidade didática', 'ementaids' => 'Ementa',
            'conteudoids' => 'Conteúdo curricular'];
        foreach (enquetes::METADADOS_MODALIDADE as $coluna => [$tabela]) {
            $resolvidos = self::resolver_ids((string) ($linha[enquetes::NOMES_METADADOS[$coluna]] ?? ''), $tabela, 'title');
            foreach ($resolvidos['nao_encontrados'] as $token) {
                $erros[] = $rotulos[$coluna] . ' não encontrado(a): ' . $token;
            }
            $dados[$coluna] = $resolvidos['ids'];
        }
        return ['dados' => $dados, 'erros' => $erros];
    }

    /**
     * Modalidade de informe (MINF): modalidade de fluxo por código e campos em JSON.
     *
     * Cada campo do informe tem `nome`, `tipo` (`texto`, `input`, `numero`,
     * `arquivo` ou `data`) e, opcionalmente, `coluna`. O tipo ausente vira `texto`,
     * o mesmo padrão das modalidades cadastradas antes de o tipo existir; os campos
     * sem coluna caem na coluna padrão.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_modalidade_informe_texto(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(
            enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'],
            informes::MODALIDADE
        );
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $areas = [];
        $bruto = trim((string) $linha['campos']);
        if ($bruto === '') {
            $erros[] = 'Informe ao menos um campo do formulário.';
        } else {
            $campos = json_decode($bruto, true);
            if (!is_array($campos)) {
                $erros[] = 'Campos inválidos: informe um JSON de lista com nome e tipo, como '
                    . '[{"nome":"Relato","tipo":"texto"}].';
            } else {
                foreach ($campos as $campo) {
                    $nome = trim((string) (is_array($campo) ? ($campo['nome'] ?? '') : $campo));
                    if ($nome === '') {
                        continue;
                    }
                    $tipo = \core_text::strtolower(trim((string) (is_array($campo) ? ($campo['tipo'] ?? '') : '')));
                    if ($tipo === '') {
                        $tipo = 'texto';
                    }
                    if (!in_array($tipo, informes::TIPOS_CAMPO, true)) {
                        $erros[] = 'Tipo de campo inválido em "' . $nome
                            . '": use texto, input, numero, arquivo ou data.';
                        continue;
                    }
                    $responsavel = \core_text::strtolower(trim((string) (is_array($campo) ? ($campo['responsavel'] ?? '') : '')));
                    $areas[] = [
                        'nome' => $nome,
                        'tipo' => $tipo,
                        'coluna' => trim((string) (is_array($campo) ? ($campo['coluna'] ?? '') : '')),
                        // O servidor zera a marcação quando a modalidade de fluxo não é "Fora do fluxo".
                        'responsavel' => in_array($responsavel, informes::RESPONSAVEIS_CAMPO, true)
                            ? $responsavel
                            : 'encaminhador',
                    ];
                }
                if (!$areas && !$erros) {
                    $erros[] = 'Informe ao menos um campo do formulário.';
                }
            }
        }
        // Perfis que veem a modalidade na escolha: vazio = todos (§11). Um token
        // desconhecido recusa a linha, em vez de virar "todos" em silêncio.
        $perfis = [];
        foreach (preg_split('/[|,;]+/', trim((string) ($linha['perfis'] ?? ''))) ?: [] as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }
            $perfil = informes::perfil_por_token($token);
            if ($perfil === '') {
                $erros[] = 'Perfil desconhecido em perfis: ' . $token
                    . ' (use docente, tecnico, pedagogo, psicopedagogo, gestor_academico ou discente).';
                continue;
            }
            $perfis[$perfil] = $perfil;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'areas' => $areas,
            'perfis' => array_values($perfis),
        ], 'erros' => $erros];
    }

    /**
     * Enquete: tipo e modalidade por código, subturmas por nome/id, usuários extras
     * acrescentados, datas e anonimato.
     *
     * O código da enquete é gerado pelo sistema; a coluna existe só como referência.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_enquete(array $linha): array {
        $erros = [];
        // O tipo da enquete vem da modalidade (a etapa Tipo de enquete saiu da UI).
        $modalidadeid = self::id_por_codigo(enquetes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if (!$modalidadeid) {
            $erros[] = 'Modalidade de enquete não encontrado: ' . ($linha['modalidadecodigo'] ?: '(vazio)');
        }
        $subturmas = self::resolver_ids(
            (string) ($linha['subturmas'] ?? ''),
            'local_gestaoacademica_subturma',
            'title'
        );
        foreach ($subturmas['nao_encontrados'] as $token) {
            $erros[] = 'Subturma não encontrada: ' . $token;
        }
        if (!$subturmas['ids']) {
            $erros[] = 'Informe ao menos uma subturma.';
        }
        // Usuários da coluna `usuarios` são acrescentados à lista das subturmas.
        $usuarios = self::resolver_ids((string) ($linha['usuarios'] ?? ''), 'user', 'username');
        foreach ($usuarios['nao_encontrados'] as $token) {
            $erros[] = 'Usuário não encontrado: ' . $token;
        }
        // Unidade didática da enquete: opcional, por Título (ou `Título#id`).
        $unidade = self::resolver_ids((string) ($linha['unidadecodigo'] ?? ''), unidades::TABELA_UNIDADE, 'title');
        foreach ($unidade['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        $inicio = self::timestamp_data($linha['datainicio']);
        $fim = self::timestamp_data($linha['datafim'], true);
        if ($inicio === null) {
            $erros[] = 'Data de abertura inválida (use dd/mm/aaaa).';
        }
        if ($fim === null) {
            $erros[] = 'Data de encerramento inválida (use dd/mm/aaaa).';
        }
        if ($inicio !== null && $fim !== null && $fim < $inicio) {
            $erros[] = 'A data de encerramento deve ser igual ou posterior à de abertura.';
        }
        return ['dados' => [
            'modalidadeid' => (int) $modalidadeid,
            'subturmaids' => $subturmas['ids'],
            'adicionados' => $usuarios['ids'],
            'removidos' => [],
            'unidadeid' => (int) ($unidade['ids'][0] ?? 0),
            'datainicio' => $linha['datainicio'],
            'datafim' => $linha['datafim'],
            'anonima' => in_array(strtolower($linha['anonima']), ['sim', '1', 'true', 's'], true) ? 1 : 0,
        ], 'erros' => $erros];
    }

    /**
     * Unidade didática: tipo pelo código (Tipo_de_unidade_0001) cadastrado antes.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_unidade(array $linha): array {
        $erros = [];
        $tipocodigo = trim((string) $linha['tipocodigo']);
        // O arquivo não tem coluna `nome`: o Título (código) é o rótulo (§6).
        $codigo = trim((string) ($linha['codigo'] ?? ''));
        // Sigla opcional da unidade, validada pelo serviço (até 8 caracteres).
        $sigla = trim((string) ($linha['sigla'] ?? ''));
        // Cor da matriz: chave da paleta, validada pelo serviço.
        $cor = trim((string) ($linha['cor'] ?? ''));
        $comuns = [
            'title' => $codigo,
            'name' => $codigo,
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $sigla,
            'cor' => $cor,
        ];
        // As quatro categorias fixas criam o tipo na importação, como no formulário;
        // o código de um tipo já cadastrado continua aceito (é o que a exportação traz).
        if (in_array($tipocodigo, unidades::TIPOS_UNIDADE, true)) {
            return ['dados' => $comuns + ['tiponome' => $tipocodigo], 'erros' => $erros];
        }
        $tipoid = self::id_por_codigo(unidades::TABELA_TIPO, $tipocodigo);
        if (!$tipoid) {
            $erros[] = 'Tipo de unidade didática não encontrado: ' . ($tipocodigo ?: '(vazio)');
        }
        return ['dados' => $comuns + ['tipoid' => (int) $tipoid], 'erros' => $erros];
    }

    /**
     * Ementa: unidades didáticas por nome/id, como as listas do gestor.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_ementa(array $linha): array {
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'title');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        return ['dados' => [
            'description' => (string) ($linha['descricao'] ?? ''),
            'unidadecurricularids' => $unidades['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Prepara a linha CSV de um conteúdo curricular.
     *
     * @param array $linha linha do CSV, por coluna
     * @return array dados normalizados e erros
     */
    private static function preparar_elemento(array $linha): array {
        $erros = [];
        $ementas = self::resolver_ids((string) $linha['ementas'], unidades::TABELA_EMENTA, 'title');
        foreach ($ementas['nao_encontrados'] as $token) {
            $erros[] = 'Ementa não encontrada: ' . $token;
        }
        if (!$ementas['ids']) {
            $erros[] = 'Informe ao menos uma ementa.';
        }
        $competencias = self::resolver_ids((string) $linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        // As competências são opcionais no conteúdo curricular (§16).
        $tiposconteudo = self::resolver_ids((string) $linha['tiposconteudo'], unidades::TABELA_TIPO_CONTEUDO, 'name');
        foreach ($tiposconteudo['nao_encontrados'] as $token) {
            $erros[] = 'Tipo de conteúdo curricular não encontrado: ' . $token;
        }
        // Tipo de conteúdo e natureza (Te/Pr) são opcionais, como no formulário: as
        // células podem vir vazias, e o que vier precisa existir/marcar. A natureza
        // vem numa coluna só, igual à lista.
        $natureza = self::natureza((string) ($linha['tepr'] ?? ''));
        return ['dados' => [
            'description' => (string) ($linha['descricao'] ?? ''),
            'ementaids' => $ementas['ids'],
            'competenciaids' => $competencias['ids'],
            'tipoconteudoids' => $tiposconteudo['ids'],
            'teoria' => $natureza['teoria'],
            'pratica' => $natureza['pratica'],
        ], 'erros' => $erros];
    }

    /**
     * Cadastros de nome, código e descrição (quadro, agenda e modalidade de horário).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_simples(array $linha, bool $semnome = false): array {
        $dados = [
            'title' => $linha['codigo'],
        ];
        // Cadastro identificado pelo código: a coluna `nome` não existe no
        // arquivo e a gravação usa o próprio código como rótulo.
        if (!$semnome) {
            $dados['name'] = $linha['nome'];
        }
        // Só as etapas com coluna `sigla` no cabeçalho levam o valor (§16).
        if (array_key_exists('sigla', $linha)) {
            $dados['sigla'] = (string) $linha['sigla'];
        }
        // Descrição só entra nas etapas que a têm no cabeçalho.
        if (array_key_exists('descricao', $linha)) {
            $dados['description'] = (string) $linha['descricao'];
        }
        // Regra de frequência do projeto pedagógico (0 = sem regra): só números,
        // de 0 a 100, como no formulário. O serviço revalida na gravação.
        $erros = [];
        if (array_key_exists('frequencia', $linha)) {
            $texto = trim((string) $linha['frequencia']);
            if ($texto !== '' && (!ctype_digit($texto) || (int) $texto > 100)) {
                $erros[] = 'Regra de frequência inválida: informe um número inteiro entre 0 e 100.';
            }
            $dados['frequencia'] = $texto;
        }
        // Regra da nota da unidade: modalidades de avaliação e pesos, em JSON.
        if (array_key_exists('regranota', $linha)) {
            $texto = trim((string) $linha['regranota']);
            $dados['regranota'] = [];
            if ($texto !== '') {
                $lista = json_decode($texto, true);
                if (!is_array($lista)) {
                    $erros[] = 'Regra da nota inválida: envie uma lista JSON de modalidade e peso.';
                } else {
                    foreach ($lista as $item) {
                        $tipoid = self::id_por_token(
                            curriculos::TABELA_AVALIACAO_TIPO,
                            (string) ($item['tipocodigo'] ?? '')
                        );
                        if ($tipoid <= 0) {
                            $erros[] = 'Modalidade de avaliação não encontrada: '
                                . ($item['tipocodigo'] ?? '(vazio)');
                            continue;
                        }
                        $dados['regranota'][] = [
                            'tipoid' => $tipoid,
                            'peso' => $item['peso'] ?? '',
                        ];
                    }
                }
            }
        }
        return ['dados' => $dados, 'erros' => $erros];
    }

    /**
     * Certificação: nome, código, sigla e descrição, como no formulário.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_certificacao(array $linha): array {
        $perfis = self::resolver_ids((string) ($linha['perfis'] ?? ''),
            competencias::TABELA_PERFIL, 'title');
        $erros = [];
        foreach ($perfis['nao_encontrados'] as $token) {
            $erros[] = 'Perfil por competências não encontrado: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'perfilids' => $perfis['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Agenda: o código é o rótulo e não há coluna de nome no arquivo.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_agenda(array $linha): array {
        $erros = [];
        $modalidadeid = self::id_por_codigo(programacao::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if ($modalidadeid <= 0) {
            $erros[] = 'Modalidade de horário não encontrada: '
                . ($linha['modalidadecodigo'] ?: '(vazio)');
        }
        // Curso acadêmico e subturmas da agenda: o curso entra pelo Título e as
        // subturmas (separadas por |) precisam ser herdadas por ele — o serviço
        // recusa subturma de outra turma ao gravar.
        $cursoid = 0;
        $curso = trim((string) ($linha['curso'] ?? ''));
        if ($curso !== '') {
            $cursoid = self::id_por_codigo(cursos::TABELA_CURSO, $curso);
            if ($cursoid <= 0) {
                $erros[] = 'Curso acadêmico não encontrado: ' . $curso;
            }
        }
        $subturmaids = [];
        foreach (explode('|', (string) ($linha['subturmas'] ?? '')) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }
            $subturmaid = self::id_por_codigo('local_gestaoacademica_subturma', $token);
            if ($subturmaid <= 0) {
                $erros[] = 'Subturma não encontrada: ' . $token;
                continue;
            }
            $subturmaids[] = $subturmaid;
        }
        if ($subturmaids && $cursoid <= 0) {
            $erros[] = 'Informe o curso da agenda para relacionar as subturmas.';
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'modalidadeid' => $modalidadeid,
            'cursoid' => $cursoid,
            'subturmaids' => $subturmaids,
        ], 'erros' => $erros];
    }

    /**
     * Informe: tipo por código, código próprio e descrição obrigatória.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_informe(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if ($tipoid <= 0) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        // A modalidade de check-list é opcional: sem código, o informe entra sem itens.
        $informemodalidadeid = 0;
        if (trim((string) $linha['modalidadecodigo']) !== '') {
            $informemodalidadeid = self::id_por_codigo(informes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
            if ($informemodalidadeid <= 0) {
                $erros[] = 'Modalidade de check-list não encontrado: ' . $linha['modalidadecodigo'];
            }
        }
        // A coluna `checklist` é o snapshot exportado: o `cumprido` de cada item é
        // preservado na reimportação. Sem ela, os itens vêm da modalidade escolhida.
        $checklist = [];
        if (trim((string) $linha['checklist']) !== '') {
            $itens = json_decode((string) $linha['checklist'], true);
            if (!is_array($itens)) {
                $erros[] = 'Check-list inválida: informe um JSON de lista com os itens.';
            } else {
                $checklist = self::itens_checklist($itens);
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'informemodalidadeid' => $informemodalidadeid,
            'checklist' => $checklist,
        ], 'erros' => $erros];
    }

    /**
     * Modalidade de check-list: nome, código automático e a lista de itens.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_simples_itens(array $linha): array {
        $erros = [];
        $itens = json_decode((string) $linha['itens'], true);
        if (!is_array($itens)) {
            $erros[] = 'Itens inválidos: informe um JSON de lista com os itens da check-list.';
        }
        $lista = is_array($itens) ? self::itens_checklist($itens) : [];
        if (!$lista) {
            $erros[] = 'Cadastre ao menos um item na check-list.';
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'itens' => $lista,
        ], 'erros' => $erros];
    }

    /**
     * Modalidade de aviso: tipo por código, template e slots em JSON.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_publicacao_modalidade(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $linha['tipocodigo']);
        if ($tipoid <= 0) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $slots = json_decode((string) $linha['slots'], true);
        if (!is_array($slots)) {
            $erros[] = 'Slots inválidos: informe um JSON como '
                . '[{"token":"usuarios","tipo":"usuarios"}].';
            $slots = [];
        }
        try {
            $slots = publicacoes::validar_template((string) $linha['template'], $slots);
        } catch (\moodle_exception $e) {
            $erros[] = $e->getMessage();
        }
        // Perfis que veem a modalidade na escolha do aviso: vazio = todos (§11).
        $perfis = comum::normalizar_perfis($linha['perfis'] ?? '');
        foreach (preg_split('/[|,;]+/', trim((string) ($linha['perfis'] ?? ''))) ?: [] as $token) {
            $token = trim($token);
            if ($token !== '' && comum::perfil_por_token($token) === '') {
                $erros[] = 'Perfil desconhecido em perfis: ' . $token
                    . ' (use docente, tecnico, pedagogo, psicopedagogo, gestor_academico ou discente).';
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'template' => $linha['template'],
            'slots' => $slots,
            'perfis' => $perfis,
        ], 'erros' => $erros];
    }

    /**
     * Aviso: modalidade por código e valores por token do template.
     *
     * `valores` é um JSON de objeto (token => valor): texto livre, data em
     * dd/mm/aaaa, usuários por username e ocupações por nome, com as listas
     * separadas por `|`.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_publicacao(array $linha): array {
        $erros = [];
        $modalidadeid = self::id_por_codigo(publicacoes::TABELA_MODALIDADE, $linha['modalidadecodigo']);
        if ($modalidadeid <= 0) {
            return ['dados' => [], 'erros' => [
                'Modalidade de aviso não encontrado: ' . ($linha['modalidadecodigo'] ?: '(vazio)'),
            ]];
        }
        $modalidade = publicacoes::detalhar_modalidade($modalidadeid);
        $valores = json_decode((string) $linha['valores'], true);
        if (!is_array($valores)) {
            return ['dados' => [], 'erros' => [
                'Valores inválidos: informe um JSON de objeto com um valor por token da modalidade.',
            ]];
        }

        // Perfis que veem o aviso no Avisos: célula vazia (todos) ou valores
        // separados por `|`. Perfil desconhecido é erro de prévia, como as demais
        // referências por nome (§16).
        $perfis = [];
        $tokensperfis = is_array($linha['perfis'] ?? null)
            ? $linha['perfis'] : explode('|', (string) ($linha['perfis'] ?? ''));
        foreach (array_filter(array_map('trim', array_map('strval', $tokensperfis)), 'strlen') as $tokenperfil) {
            $perfil = publicacoes::perfil_valido($tokenperfil);
            if ($perfil === '') {
                $erros[] = 'Perfil de visibilidade desconhecido: ' . $tokenperfil;
                continue;
            }
            $perfis[] = $perfil;
        }

        $preparados = [];
        foreach ($modalidade['slots'] as $slot) {
            $token = $slot['token'];
            $bruto = $valores[$token] ?? '';
            if ($slot['tipo'] === publicacoes::USUARIOS) {
                $ids = [];
                $tokens = is_array($bruto) ? $bruto : explode('|', (string) $bruto);
                foreach (array_filter(array_map('trim', array_map('strval', $tokens)), 'strlen') as $item) {
                    $uid = self::usuario_por_token($item);
                    if ($uid <= 0) {
                        $erros[] = 'Usuário não encontrado: ' . $item;
                        continue;
                    }
                    $ids[] = $uid;
                }
                $preparados[$token] = $ids;
            } else if ($slot['tipo'] === publicacoes::OCUPACOES) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada ocupação é a linha do aviso.
                $ocupacoes = self::resolver_ids($lista, estrutura::TABELA_OCUPACAO, 'title', false);
                foreach ($ocupacoes['nao_encontrados'] as $item) {
                    $erros[] = 'Ocupação não encontrada: ' . $item;
                }
                $preparados[$token] = $ocupacoes['ids'];
            } else if ($slot['tipo'] === publicacoes::UNIDADES) {
                $lista = is_array($bruto) ? implode('|', array_map('strval', $bruto)) : (string) $bruto;
                // Sem deduplicar: a posição de cada unidade é a linha do aviso.
                $unidades = self::resolver_ids($lista, unidades::TABELA_UNIDADE, 'title', false);
                foreach ($unidades['nao_encontrados'] as $item) {
                    $erros[] = 'Unidade didática não encontrada: ' . $item;
                }
                $preparados[$token] = $unidades['ids'];
            } else {
                $preparados[$token] = (string) $bruto;
            }
        }

        return ['dados' => ['modalidadeid' => $modalidadeid, 'perfis' => $perfis, 'valores' => $preparados],
            'erros' => $erros];
    }

    /**
     * Ocupação: as certificações e os perfis por competências dela, por nome, id ou
     * token Nome#id.
     *
     * As duas listas são opcionais na tela; token desconhecido é erro de prévia, como
     * nas demais relações (§16).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_ocupacao(array $linha): array {
        $erros = [];
        $certificacoes = self::resolver_ids($linha['certificacoes'], especialidades::TABELA_CERTIFICACAO, 'title');
        foreach ($certificacoes['nao_encontrados'] as $token) {
            $erros[] = 'Certificação não encontrada: ' . $token;
        }
        $perfis = self::resolver_ids($linha['perfis'], competencias::TABELA_PERFIL, 'title');
        foreach ($perfis['nao_encontrados'] as $token) {
            $erros[] = 'Perfil por competências não encontrado: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'certificacaoids' => $certificacoes['ids'],
            'perfilids' => $perfis['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Especialidade: quadros e ocupações (opcionais) por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_especialidade(array $linha): array {
        $quadros = self::resolver_ids($linha['quadros'], especialidades::TABELA_QUADRO, 'title');
        $erros = [];
        foreach ($quadros['nao_encontrados'] as $token) {
            $erros[] = 'Quadro não encontrado: ' . $token;
        }
        $ocupacoes = self::resolver_ids((string) ($linha['ocupacoes'] ?? ''), especialidades::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'quadroids' => $quadros['ids'],
            'ocupacaoids' => $ocupacoes['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Competência: sem tipo, o próprio código a identifica.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_competencia(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Perfil: competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_perfil(array $linha): array {
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        $erros = [];
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Função cognitiva: sem tipo, o próprio código a identifica.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_funcao_cognitiva(array $linha): array {
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Contexto ocupacional: ocupações e competências por nome, id ou token Nome#id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_contexto(array $linha): array {
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'title');
        $competencias = self::resolver_ids($linha['competencias'], competencias::TABELA_COMPETENCIA, 'title');
        $erros = [];
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        if (!$ocupacoes['ids'] && trim((string) $linha['ocupacoes']) === '') {
            $erros[] = 'Informe ao menos uma ocupação.';
        }
        foreach ($competencias['nao_encontrados'] as $token) {
            $erros[] = 'Competência não encontrada: ' . $token;
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'ocupacaoids' => $ocupacoes['ids'],
            'competenciaids' => $competencias['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Modalidade de horário: eventos em JSON com nome, início e término.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_horario_modalidade(array $linha): array {
        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos)) {
            return ['dados' => [], 'erros' => ['Eventos inválidos: informe um JSON de lista.']];
        }
        // A modalidade de horário é identificado pelo código: sem coluna de nome.
        return ['dados' => [
            'title' => $linha['codigo'],
            'eventos' => $eventos,
        ], 'erros' => []];
    }

    /**
     * Programação: agenda por código (a modalidade vem dela), dias e eventos em JSON.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_programacao(array $linha): array {
        // Agenda e unidades didáticas resolvidas sem dúvida (ou pela escolha da prévia).
        return programacao_upload::preparar($linha);
    }

    /**
     * Vínculo: usuário por username (ou id), ocupações e setores por nome/id.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_vinculo(array $linha): array {
        $erros = [];
        $userid = self::usuario_por_token($linha['usuario']);
        if (!$userid) {
            $erros[] = 'Usuário não encontrado: ' . ($linha['usuario'] ?: '(vazio)');
        }
        $ocupacoes = self::resolver_ids($linha['ocupacoes'], estrutura::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        $setores = self::resolver_ids($linha['setores'], estrutura::TABELA_SETOR, 'title');
        foreach ($setores['nao_encontrados'] as $token) {
            $erros[] = 'Setor não encontrado: ' . $token;
        }
        return ['dados' => [
            'userid' => (int) $userid,
            'ocupacaoids' => $ocupacoes['ids'],
            'setorids' => $setores['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Currículo: nome, código automático e a data de início obrigatória.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo(array $linha): array {
        $erros = [];
        if (trim((string) $linha['datainicio']) === '') {
            $erros[] = 'Informe a data de início.';
        } else if (self::timestamp_data((string) $linha['datainicio']) === null) {
            $erros[] = 'Data de início inválida (use dd/mm/aaaa).';
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'datainicio' => (string) $linha['datainicio'],
        ], 'erros' => $erros];
    }

    /**
     * Vínculo do currículo: uma linha por unidade didática vinculada.
     *
     * O currículo, a unidade, o módulo e o tipo de período entram por
     * código, nome ou `Nome#id`; os cursos do Moodle são opcionais.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_vinculo(array $linha): array {
        $erros = [];
        $curriculoid = self::id_por_token(curriculos::TABELA_CURRICULO, (string) $linha['curriculocodigo']);
        if (!$curriculoid) {
            $erros[] = 'Currículo não encontrado: ' . ($linha['curriculocodigo'] ?: '(vazio)');
        }
        $unidadeid = self::id_por_token(unidades::TABELA_UNIDADE, (string) $linha['unidadecodigo']);
        if (!$unidadeid) {
            $erros[] = 'Unidade didática não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $cargahoraria = trim((string) $linha['cargahoraria']);
        if ($cargahoraria === '' || !ctype_digit($cargahoraria)) {
            $erros[] = 'Informe a carga horária, somente com números.';
        }
        $campoid = self::id_por_token(curriculos::TABELA_CAMPO, (string) ($linha['campo'] ?? ''));
        if (!$campoid) {
            $erros[] = 'Campo curricular não encontrado: ' . ($linha['campo'] ?: '(vazio)');
        }
        $modulotipoid = self::id_por_token(curriculos::TABELA_MODULO, (string) $linha['modulocodigo']);
        if (!$modulotipoid) {
            $erros[] = 'Módulo não encontrado: ' . ($linha['modulocodigo'] ?: '(vazio)');
        }
        $periodotipoid = self::id_por_token(curriculos::TABELA_PERIODO, (string) $linha['periodocodigo']);
        if (!$periodotipoid) {
            $erros[] = 'Período não encontrado: ' . ($linha['periodocodigo'] ?: '(vazio)');
        }
        $cursos = self::resolver_ids((string) $linha['cursos'], 'course', 'fullname');
        foreach ($cursos['nao_encontrados'] as $token) {
            $erros[] = 'Curso do Moodle não encontrado: ' . $token;
        }
        // Ocupações da unidade no currículo: opcionais, por Título (ou `Título#id`);
        // perfis e certificações são herdados delas no serviço.
        $ocupacoes = self::resolver_ids((string) ($linha['ocupacoes'] ?? ''),
            estrutura::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'curriculoid' => $curriculoid,
            'novo' => [
                'id' => 0,
                'unidadecurricularid' => $unidadeid,
                'cargahoraria' => (int) $cargahoraria,
                'campoid' => $campoid,
                'modulotipoid' => $modulotipoid,
                'periodotipoid' => $periodotipoid,
                'courseids' => $cursos['ids'],
                'ocupacaoids' => $ocupacoes['ids'],
            ],
        ], 'erros' => []];
    }

    /**
     * Importa uma linha de vínculo do currículo.
     *
     * `salvar_vinculos()` reconcilia a lista **completa** do currículo: enviar só
     * a linha nova apagaria os vínculos que não estão no arquivo. Por isso as
     * linhas já gravadas entram junto, com os seus ids, e o import só acrescenta.
     *
     * @param array $linha dados já preparados
     * @param int $userid
     * @return int id do currículo
     */
    private static function importar_curriculo_vinculo(array $linha, int $userid): int {
        global $DB;
        $curriculoid = (int) $linha['curriculoid'];
        $linhas = [];
        foreach ($DB->get_records(curriculos::TABELA_VINCULO, ['curriculoid' => $curriculoid], 'id ASC') as $registro) {
            $linhas[] = [
                'id' => (int) $registro->id,
                'unidadecurricularid' => (int) $registro->unidadecurricularid,
                'cargahoraria' => (int) $registro->cargahoraria,
                'campoid' => (int) ($registro->campoid ?? 0),
                'modulotipoid' => (int) $registro->modulotipoid,
                'periodotipoid' => (int) $registro->periodotipoid,
                'courseids' => comum::ids_array($registro->courseids),
            ];
        }
        $linhas[] = $linha['novo'];
        curriculos::salvar_vinculos($curriculoid, $linhas, $userid);
        return $curriculoid;
    }

    /**
     * Pré-requisitos de uma unidade vinculada ao currículo.
     *
     * A linha identifica o vínculo pelo currículo e pela unidade didática e
     * substitui a lista de pré-requisitos dele, como a etapa do drawer.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_prerequisito(array $linha): array {
        global $DB;
        $erros = [];
        $curriculoid = self::id_por_token(curriculos::TABELA_CURRICULO, (string) $linha['curriculocodigo']);
        if (!$curriculoid) {
            $erros[] = 'Currículo não encontrado: ' . ($linha['curriculocodigo'] ?: '(vazio)');
        }
        $unidadeid = self::id_por_token(unidades::TABELA_UNIDADE, (string) $linha['unidadecodigo']);
        if (!$unidadeid) {
            $erros[] = 'Unidade didática não encontrada: ' . ($linha['unidadecodigo'] ?: '(vazio)');
        }
        $prerequisitos = self::resolver_ids((string) $linha['prerequisitos'], unidades::TABELA_UNIDADE, 'title');
        foreach ($prerequisitos['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$prerequisitos['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática pré-requisito.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        $vinculo = $DB->get_record(
            curriculos::TABELA_VINCULO,
            ['curriculoid' => $curriculoid, 'unidadecurricularid' => $unidadeid],
            'id',
            IGNORE_MISSING
        );
        if (!$vinculo) {
            return ['dados' => [], 'erros' => [
                'A unidade didática não está vinculada a este currículo.',
            ]];
        }
        return ['dados' => [
            'vinculoid' => (int) $vinculo->id,
            'prerequisitoids' => $prerequisitos['ids'],
        ], 'erros' => []];
    }

    /**
     * Avaliação do currículo: ementas, unidades, modalidades de avaliação e
     * quizzes opcionais. A nota é por unidade didática e por ementa.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curriculo_avaliacao(array $linha): array {
        global $DB;
        $erros = [];
        $unidades = self::resolver_ids((string) $linha['unidades'], unidades::TABELA_UNIDADE, 'title');
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática.';
        }
        // As ementas são opcionais, mas precisam citar uma das unidades escolhidas.
        $ementas = ['ids' => [], 'nao_encontrados' => []];
        if (trim((string) ($linha['ementas'] ?? '')) !== '') {
            $ementas = self::resolver_ids((string) $linha['ementas'], unidades::TABELA_EMENTA, 'title');
            foreach ($ementas['nao_encontrados'] as $token) {
                $erros[] = 'Ementa não encontrada: ' . $token;
            }
            if ($ementas['ids']) {
                $ementasunidades = $DB->get_records_list(
                    unidades::TABELA_EMENTA,
                    'id',
                    $ementas['ids'],
                    '',
                    'id, unidadecurricularids'
                );
                foreach ($ementas['ids'] as $ementaid) {
                    $registro = $ementasunidades[$ementaid] ?? null;
                    if (
                        !$registro || !array_intersect(
                            $unidades['ids'],
                            comum::ids_array($registro->unidadecurricularids)
                        )
                    ) {
                        $erros[] = 'A ementa ' . $ementaid . ' não pertence às unidades didáticas da avaliação.';
                    }
                }
            }
        }
        $tipos = self::resolver_ids((string) $linha['tiposavaliacao'], curriculos::TABELA_AVALIACAO_TIPO, 'title');
        foreach ($tipos['nao_encontrados'] as $token) {
            $erros[] = 'Modalidade de avaliação não encontrada: ' . $token;
        }
        if (!$tipos['ids']) {
            $erros[] = 'Informe ao menos uma modalidade de avaliação.';
        }
        $quizzes = ['ids' => [], 'nao_encontrados' => []];
        if (trim((string) $linha['quizzes']) !== '') {
            if (!$DB->get_manager()->table_exists('quiz')) {
                $erros[] = 'Quiz não encontrado: ' . $linha['quizzes'];
            } else {
                $quizzes = self::resolver_ids((string) $linha['quizzes'], 'quiz', 'name');
                foreach ($quizzes['nao_encontrados'] as $token) {
                    $erros[] = 'Quiz não encontrado: ' . $token;
                }
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $linha['sigla'],
            'ementaids' => $ementas['ids'],
            'unidadecurricularids' => $unidades['ids'],
            'avaliacaotipoids' => $tipos['ids'],
            'quizids' => $quizzes['ids'],
        ], 'erros' => $erros];
    }

    /**
     * Curso acadêmico: o tipo de curso é opcional (célula vazia = sem tipo).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curso(array $linha): array {
        $erros = [];
        // As duas datas são opcionais; quando informadas, precisam ser válidas e
        // o término não pode ser anterior ao início (inclusivo no fim do dia).
        $datainicio = trim((string) ($linha['datainicio'] ?? ''));
        $datafim = trim((string) ($linha['datafim'] ?? ''));
        // O timestamp_data do CSV recusa célula vazia (as outras entidades exigem
        // a data); aqui vazio é "sem data" (0), como no formulário e no serviço.
        $inicio = $datainicio === '' ? 0 : self::timestamp_data($datainicio);
        $fim = $datafim === '' ? 0 : self::timestamp_data($datafim, true);
        if ($inicio === null || $fim === null) {
            $erros[] = 'Data inválida: informe início e término em dd/mm/aaaa ou aaaa-mm-dd.';
        } else if ($inicio > 0 && $fim > 0 && $fim < $inicio) {
            $erros[] = 'A data de término do curso não pode ser anterior à data de início.';
        }
        $tipoid = 0;
        if (trim((string) $linha['tipocodigo']) !== '') {
            $tipoid = self::id_por_token(cursos::TABELA_TIPO, (string) $linha['tipocodigo']);
            if (!$tipoid) {
                $erros[] = 'Modalidade de curso não encontrado: ' . $linha['tipocodigo'];
            }
        }
        return ['dados' => [
            'title' => $linha['codigo'],
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $linha['sigla'],
            'tipoid' => $tipoid,
            'datainicio' => $datainicio,
            'datafim' => $datafim,
        ], 'erros' => $erros];
    }

    /**
     * Vínculo do curso acadêmico: curso, projeto, currículo e perfil por código,
     * nome ou `Nome#id`, com turmas e especialidades nos multiselects.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_curso_vinculo(array $linha): array {
        $erros = [];
        $referencias = [
            'cursoid' => [cursos::TABELA_CURSO, 'Curso acadêmico', (string) $linha['cursocodigo']],
            'projetoid' => [projetos::TABELA, 'Projeto pedagógico', (string) $linha['projetocodigo']],
            'curriculoid' => [curriculos::TABELA_CURRICULO, 'Currículo', (string) $linha['curriculocodigo']],
            'perfilid' => [competencias::TABELA_PERFIL, 'Perfil por competências', (string) $linha['perfilcodigo']],
        ];
        $dados = [];
        foreach ($referencias as $campo => [$tabela, $rotulo, $token]) {
            $id = self::id_por_token($tabela, $token);
            if (!$id) {
                $erros[] = $rotulo . ' não encontrado: ' . ($token ?: '(vazio)');
                continue;
            }
            $dados[$campo] = $id;
        }
        $turmas = self::resolver_ids((string) $linha['turmas'], 'local_gestaoacademica_turma', 'title');
        foreach ($turmas['nao_encontrados'] as $token) {
            $erros[] = 'Turma não encontrada: ' . $token;
        }
        if (!$turmas['ids']) {
            $erros[] = 'Informe ao menos uma turma.';
        }
        $especialidades = self::resolver_ids(
            (string) $linha['especialidades'],
            especialidades::TABELA_ESPECIALIDADE,
            'name'
        );
        foreach ($especialidades['nao_encontrados'] as $token) {
            $erros[] = 'Especialidade não encontrada: ' . $token;
        }
        if (!$especialidades['ids']) {
            $erros[] = 'Informe ao menos uma especialidade.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => $dados + [
            'turmaids' => $turmas['ids'],
            'especialidadeids' => $especialidades['ids'],
        ], 'erros' => []];
    }

    /**
     * Lista de presença: eventos da programação e presença de cada estudante.
     *
     * `eventos` é um JSON de lista com `data`, `name`, `starttime` e `endtime`
     * (o evento é localizado na programação por esses quatro campos) e
     * `presencas` um JSON com `usuario`, `presenca` (P ou A) e `motivo` (código da
     * legenda de ausência, opcional) por estudante. `responsavel` é o **docente
     * designado** que assina a lista, `acessoirregular` e `docenteausente` aceitam
     * Sim/Não. As regras do fluxo — designação em vigor, prazo do tempo limite e
     * todos os estudantes do projeto marcados — continuam sendo as do serviço.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_lista_presenca(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(
            enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'],
            informes::MODALIDADE
        );
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $projetoid = self::id_por_token(projetos::TABELA, (string) $linha['projetocodigo']);
        if (!$projetoid) {
            $erros[] = 'Projeto pedagógico não encontrado: ' . ($linha['projetocodigo'] ?: '(vazio)');
        }
        // `responsavel` é o docente designado que assina a lista. Sem ele, a lista só
        // entra com `docenteausente = Sim` (vai direto para a primeira tarefa do fluxo).
        $docenteausente = self::sim_nao((string) ($linha['docenteausente'] ?? ''));
        $acessoirregular = self::sim_nao((string) ($linha['acessoirregular'] ?? ''));
        $docenteid = self::usuario_por_token((string) $linha['responsavel']);
        if (!$docenteid && $docenteausente === 0) {
            $erros[] = 'Docente designado não encontrado: ' . ($linha['responsavel'] ?: '(vazio)');
        }

        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos) || !$eventos) {
            $erros[] = 'Eventos inválidos: informe um JSON de lista com data, name, starttime e endtime.';
            $eventos = [];
        }
        $eventoids = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                $erros[] = 'Evento inválido: cada item precisa de data, name, starttime e endtime.';
                continue;
            }
            $eventoid = self::id_evento_programacao($evento);
            if ($eventoid <= 0) {
                $erros[] = 'Evento não encontrado na programação: '
                    . trim((string) ($evento['data'] ?? '') . ' ' . (string) ($evento['name'] ?? ''));
                continue;
            }
            $eventoids[] = $eventoid;
        }

        $presencas = json_decode((string) $linha['presencas'], true);
        if (!is_array($presencas) || !$presencas) {
            $erros[] = 'Presenças inválidas: informe um JSON de lista com usuario e presenca (P ou A).';
            $presencas = [];
        }
        $alunos = [];
        foreach ($presencas as $presenca) {
            if (!is_array($presenca)) {
                $erros[] = 'Presença inválida: cada item precisa de usuario e presenca.';
                continue;
            }
            $username = trim((string) ($presenca['usuario'] ?? ''));
            $userid = self::usuario_por_token($username);
            if (!$userid) {
                $erros[] = 'Estudante não encontrado: ' . ($username ?: '(vazio)');
                continue;
            }
            $marcacao = strtoupper(trim((string) ($presenca['presenca'] ?? '')));
            if (!in_array($marcacao, [listas_presenca::PRESENTE, listas_presenca::AUSENTE], true)) {
                $erros[] = 'Presença inválida para ' . $username . ': use P ou A.';
                continue;
            }
            // Motivo de ausência: o código da legenda marcada como motivo. A célula
            // vazia mantém o ausente sem motivo, como o CSV anterior à coluna.
            $motivocodigo = trim((string) ($presenca['motivo'] ?? ''));
            $motivolegendaid = 0;
            if ($motivocodigo !== '') {
                $motivolegendaid = self::id_por_token('local_gestaoacademica_legenda', $motivocodigo);
                if (!$motivolegendaid) {
                    $erros[] = 'Motivo de ausência não encontrado: ' . $motivocodigo;
                    continue;
                }
            }
            // Observação do discente: chave opcional do JSON (vazia = sem observação).
            $alunos[] = ['userid' => $userid, 'presenca' => $marcacao,
                'motivolegendaid' => $motivolegendaid,
                'observacao' => trim((string) ($presenca['observacao'] ?? ''))];
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo Lista_de_presença_.
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'projetoid' => $projetoid,
            'docenteid' => (int) $docenteid,
            'docenteausente' => $docenteausente,
            'acessoirregular' => $acessoirregular,
            'observacoes' => (string) ($linha['observacoes'] ?? ''),
            'eventos' => $eventoids,
            'alunos' => $alunos,
        ], 'erros' => []];
    }

    /**
     * Legenda: as duas marcações de uso e a sigla opcional.
     *
     * A legenda escolhe quais serviços a usam — lista de presença, diário de
     * instrução, informe, acompanhamento discente e acompanhamento docente; as
     * colunas de serviço aceitam Sim/Não e a sigla é opcional, de até 8
     * caracteres, como no formulário (§6).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_legenda(array $linha): array {
        $erros = [];
        $sigla = trim((string) ($linha['sigla'] ?? ''));
        if ($sigla !== '' && \core_text::strlen($sigla) > 8) {
            $erros[] = 'A sigla deve ter no máximo 8 caracteres.';
        }
        $categoriaid = self::id_por_token(
            legendas::TABELA_CATEGORIA,
            (string) ($linha['categoria'] ?? '')
        );
        if ($categoriaid <= 0) {
            $erros[] = 'Modalidade de legenda não encontrada: '
                . (string) ($linha['categoria'] ?? '(vazio)');
        }
        $servicos = [];
        foreach (array_keys(legendas::SERVICOS) as $servico) {
            if (self::sim_nao((string) ($linha[$servico] ?? ''))) {
                $servicos[] = $servico;
            }
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'entidade' => 'legenda',
            // O serviço grava o código como nome; a descrição é opcional (§6).
            'title' => $linha['codigo'],
            'categoriaid' => $categoriaid,
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => $sigla,
            'servicos' => $servicos,
        ], 'erros' => []];
    }

    /**
     * Diário de instrução: modalidade de fluxo, curso e estudantes.
     *
     * `alunos` é um JSON de lista com `usuario`, `observacao` e `fatos` — os
     * códigos das legendas marcadas no estudante (ou a lista separada por `|`).
     * Como no formulário, todos os estudantes do curso precisam estar no arquivo:
     * a falta de um deles é recusada pelo próprio serviço do diário.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_diario(array $linha): array {
        $erros = [];
        $tipoid = self::id_por_token_modalidade(
            enquetes::TABELA_TIPO,
            (string) $linha['tipocodigo'],
            'diario'
        );
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrado: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        $cursos = self::resolver_ids((string) $linha['curso'], 'course', 'fullname', false);
        foreach ($cursos['nao_encontrados'] as $token) {
            $erros[] = 'Curso não encontrado: ' . $token;
        }
        $cursoid = (int) ($cursos['ids'][0] ?? 0);
        if (!$cursoid && !$cursos['nao_encontrados']) {
            $erros[] = 'Informe o curso do Moodle.';
        }

        // Os fatos observados são as legendas marcadas como fato observado: o código
        // da legenda vale como código do fato.
        $porcodigo = [];
        $legendaids = [];
        foreach (legendas::listar(legendas::SERVICO_DIARIO) as $legenda) {
            $porcodigo[(string) $legenda['title']] = (int) $legenda['id'];
            $legendaids[] = (int) $legenda['id'];
        }
        if (!$legendaids) {
            $erros[] = 'Nenhuma legenda marcada como fato observado.';
        }

        // Eventos da programação: localizados pelo dia, horário e nome, como na lista.
        $eventos = json_decode((string) $linha['eventos'], true);
        if (!is_array($eventos) || !$eventos) {
            $erros[] = 'Eventos inválidos: informe um JSON de lista com data, name, starttime e endtime.';
            $eventos = [];
        }
        $eventoids = [];
        foreach ($eventos as $evento) {
            if (!is_array($evento)) {
                $erros[] = 'Evento inválido: cada item precisa de data, name, starttime e endtime.';
                continue;
            }
            $eventoid = self::id_evento_programacao($evento);
            if ($eventoid <= 0) {
                $erros[] = 'Evento não encontrado na programação: '
                    . trim((string) ($evento['data'] ?? '') . ' ' . (string) ($evento['name'] ?? ''));
                continue;
            }
            $eventoids[] = $eventoid;
        }

        $lista = json_decode((string) $linha['alunos'], true);
        if (!is_array($lista) || !$lista) {
            $erros[] = 'Estudantes inválidos: informe um JSON de lista com usuario, observacao e fatos.';
            $lista = [];
        }
        $alunos = [];
        foreach ($lista as $aluno) {
            if (!is_array($aluno)) {
                $erros[] = 'Estudante inválido: cada item precisa de usuario, observacao e fatos.';
                continue;
            }
            $username = trim((string) ($aluno['usuario'] ?? ''));
            $userid = self::usuario_por_token($username);
            if (!$userid) {
                $erros[] = 'Estudante não encontrado: ' . ($username ?: '(vazio)');
                continue;
            }
            $fatos = $aluno['fatos'] ?? [];
            if (is_string($fatos)) {
                $fatos = array_filter(array_map('trim', explode('|', $fatos)), 'strlen');
            }
            $fatosids = [];
            foreach ((array) $fatos as $codigo) {
                $codigo = trim((string) $codigo);
                if ($codigo === '') {
                    continue;
                }
                if (!isset($porcodigo[$codigo])) {
                    $erros[] = 'Fato observado não encontrado nas legendas: ' . $codigo;
                    continue;
                }
                $fatosids[] = $porcodigo[$codigo];
            }
            $alunos[] = [
                'userid' => $userid,
                'observacao' => (string) ($aluno['observacao'] ?? ''),
                'fatolegendaids' => $fatosids,
            ];
        }

        // Ementas: opcionais, as das unidades didáticas dos eventos, por título
        // (ou `Título#id`), separadas por `|`.
        $ementaids = [];
        $porementa = [];
        $porementaid = [];
        foreach (diarios::ementas($eventoids) as $ementa) {
            $porementa[(string) $ementa['codigo']] = (int) $ementa['id'];
            $porementaid[(int) $ementa['id']] = (int) $ementa['id'];
        }
        $tokensementa = array_filter(
            array_map('trim', explode('|', (string) ($linha['ementas'] ?? ''))),
            'strlen'
        );
        foreach ($tokensementa as $token) {
            $ementaid = 0;
            if (
                preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($porementaid[(int) $coincidencia[1]])
            ) {
                $ementaid = (int) $coincidencia[1];
            } else if (isset($porementa[$token])) {
                $ementaid = $porementa[$token];
            }
            if (!$ementaid) {
                $erros[] = 'Ementa não encontrada nas unidades dos eventos: ' . $token;
                continue;
            }
            $ementaids[] = $ementaid;
        }
        // Conteúdos curriculares: os das ementas escolhidas, por título (ou
        // `Título#id`), separados por `|`. Sem ementa, nenhum conteúdo é aceito
        // (a lista vazia de ementas não filtra e traria todos os das unidades).
        $conteudoids = [];
        $porcodigoconteudo = [];
        $poridconteudo = [];
        foreach ($ementaids ? diarios::conteudos($eventoids, 0, $ementaids) : [] as $conteudo) {
            $porcodigoconteudo[(string) $conteudo['codigo']] = (int) $conteudo['id'];
            $poridconteudo[(int) $conteudo['id']] = (int) $conteudo['id'];
        }
        $tokensconteudo = array_filter(
            array_map('trim', explode('|', (string) ($linha['conteudos'] ?? ''))),
            'strlen'
        );
        foreach ($tokensconteudo as $token) {
            $conteudoid = 0;
            if (
                preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($poridconteudo[(int) $coincidencia[1]])
            ) {
                $conteudoid = (int) $coincidencia[1];
            } else if (isset($porcodigoconteudo[$token])) {
                $conteudoid = $porcodigoconteudo[$token];
            }
            if (!$conteudoid) {
                $erros[] = 'Conteúdo curricular não encontrado nas unidades dos eventos: ' . $token;
                continue;
            }
            $conteudoids[] = $conteudoid;
        }

        // Metodologias didáticas do diário, pelo título (ou `Título#id`).
        $metodologiaids = [];
        $pormetodologia = [];
        $pormetodologiaid = [];
        foreach (metodologias::listar() as $metodologia) {
            $pormetodologia[(string) $metodologia['title']] = (int) $metodologia['id'];
            $pormetodologiaid[(int) $metodologia['id']] = (int) $metodologia['id'];
        }
        $tokensmetodologia = array_filter(
            array_map('trim', explode('|', (string) ($linha['metodologias'] ?? ''))),
            'strlen'
        );
        foreach ($tokensmetodologia as $token) {
            $metodologiaid = 0;
            if (
                preg_match('/#(\d+)$/', $token, $coincidencia)
                    && isset($pormetodologiaid[(int) $coincidencia[1]])
            ) {
                $metodologiaid = (int) $coincidencia[1];
            } else if (isset($pormetodologia[$token])) {
                $metodologiaid = $pormetodologia[$token];
            }
            if (!$metodologiaid) {
                $erros[] = 'Metodologia didática não encontrada: ' . $token;
                continue;
            }
            $metodologiaids[] = $metodologiaid;
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo Diário_de_instrução_.
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'legendaids' => $legendaids,
            'cursoid' => $cursoid,
            'eventos' => $eventoids,
            'ementaids' => $ementaids,
            'conteudoids' => $conteudoids,
            'metodologiaids' => $metodologiaids,
            'alunos' => $alunos,
        ], 'erros' => []];
    }

    /**
     * Diário de rotina: modalidade de fluxo, curso acadêmico e registros.
     *
     * Cada registro resolve a legenda (Título ou sigla, só da modalidade
     * "Registros de rotina"), a turma do curso, as subturmas dela e as unidades
     * didáticas do currículo dela pelo Título. As regras de turma (o discente só
     * as próprias) são revalidadas pelo serviço na gravação.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_rotina(array $linha): array {
        global $USER;
        $erros = [];
        $tipoid = self::id_por_token_modalidade(enquetes::TABELA_TIPO, (string) $linha['tipocodigo'], rotinas::MODALIDADE);
        if (!$tipoid) {
            $erros[] = 'Modalidade de fluxo não encontrada: ' . ($linha['tipocodigo'] ?: '(vazio)');
        }
        if (!rotinas::categoria()) {
            $erros[] = 'A modalidade de legenda "' . rotinas::CATEGORIA_LEGENDA . '" não existe.';
        }
        $tokencurso = trim((string) $linha['curso']);
        $curso = null;
        foreach (rotinas::cursos((int) ($USER->id ?? 0)) as $item) {
            if (self::casa_titulo($tokencurso, (int) $item['id'], (string) $item['nome'])) {
                $curso = $item;
                break;
            }
        }
        if (!$curso) {
            $erros[] = 'Curso acadêmico não encontrado (ou sem turma disponível): ' . ($tokencurso ?: '(vazio)');
        }

        $lista = json_decode((string) $linha['registros'], true);
        if (!is_array($lista) || !$lista) {
            $erros[] = 'Registros inválidos: informe um JSON de lista com data, descricao, legenda, turma, subturmas e unidades.';
            $lista = [];
        }
        $legendas = rotinas::legendas();
        $registros = [];
        foreach ($lista as $indice => $item) {
            $numero = $indice + 1;
            if (!is_array($item)) {
                $erros[] = 'Registro ' . $numero . ' inválido.';
                continue;
            }
            // Uma ou mais legendas: `legendas` (lista ou separada por `|`) ou a `legenda` única.
            $tokenslegenda = $item['legendas'] ?? [];
            if (is_string($tokenslegenda)) {
                $tokenslegenda = explode('|', $tokenslegenda);
            }
            $tokenslegenda = array_values(array_filter(array_map(
                static fn($token): string => trim((string) $token),
                (array) $tokenslegenda
            ), static fn(string $token): bool => $token !== ''));
            if (!$tokenslegenda) {
                $tokenslegenda = [trim((string) ($item['legenda'] ?? ''))];
            }
            $legendaids = [];
            foreach ($tokenslegenda as $tokenlegenda) {
                $legendaid = 0;
                foreach ($legendas as $legenda) {
                    if (self::casa_titulo($tokenlegenda, (int) $legenda['id'], (string) $legenda['title'])
                            || ($tokenlegenda !== '' && $tokenlegenda === (string) $legenda['sigla'])) {
                        $legendaid = (int) $legenda['id'];
                        break;
                    }
                }
                if (!$legendaid) {
                    $erros[] = 'Registro ' . $numero . ': legenda não encontrada em "' . rotinas::CATEGORIA_LEGENDA . '": '
                        . ($tokenlegenda ?: '(vazio)');
                } else {
                    $legendaids[] = $legendaid;
                }
            }
            $turmaid = 0;
            $subturmaids = [];
            $unidadeids = [];
            $tokenturma = trim((string) ($item['turma'] ?? ''));
            if ($tokenturma !== '' && $curso) {
                foreach ($curso['turmas'] as $turma) {
                    if (self::casa_titulo($tokenturma, (int) $turma['id'], (string) $turma['nome'])) {
                        $turmaid = (int) $turma['id'];
                        break;
                    }
                }
                if (!$turmaid) {
                    $erros[] = 'Registro ' . $numero . ': turma não encontrada no curso: ' . $tokenturma;
                } else {
                    $opcoes = rotinas::opcoes_da_turma((int) $curso['id'], $turmaid);
                    foreach (['subturmas' => 'subturma', 'unidades' => 'unidade didática'] as $chave => $rotulo) {
                        $tokens = $item[$chave] ?? [];
                        if (is_string($tokens)) {
                            $tokens = explode('|', $tokens);
                        }
                        foreach ((array) $tokens as $token) {
                            $token = trim((string) $token);
                            if ($token === '') {
                                continue;
                            }
                            $achado = 0;
                            foreach ($opcoes[$chave] as $opcao) {
                                if (self::casa_titulo($token, (int) $opcao['id'], (string) $opcao['nome'])) {
                                    $achado = (int) $opcao['id'];
                                    break;
                                }
                            }
                            if (!$achado) {
                                $erros[] = 'Registro ' . $numero . ': ' . $rotulo . ' não encontrada para a turma: ' . $token;
                            } else if ($chave === 'subturmas') {
                                $subturmaids[] = $achado;
                            } else {
                                $unidadeids[] = $achado;
                            }
                        }
                    }
                }
            }
            $registros[] = [
                'data' => (string) ($item['data'] ?? ''),
                'descricao' => (string) ($item['descricao'] ?? ''),
                'legendaids' => $legendaids,
                'turmaid' => $turmaid,
                'subturmaids' => $subturmaids,
                'unidadeids' => $unidadeids,
            ];
        }

        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            // O código enviado é só referência: a gravação gera o próximo Diário_de_rotina_.
            'title' => $linha['codigo'],
            'tipoid' => $tipoid,
            'cursoid' => (int) $curso['id'],
            'registros' => $registros,
        ], 'erros' => []];
    }

    /**
     * O token do arquivo aponta para o cadastro? Aceita o Título (sem diferença
     * de maiúsculas), `Título#id` e o id.
     *
     * @param string $token
     * @param int $id
     * @param string $titulo
     * @return bool
     */
    private static function casa_titulo(string $token, int $id, string $titulo): bool {
        $token = trim($token);
        if ($token === '') {
            return false;
        }
        if (preg_match('/#(\d+)$/', $token, $m)) {
            return (int) $m[1] === $id;
        }
        if (ctype_digit($token)) {
            return (int) $token === $id;
        }
        return \core_text::strtolower($token) === \core_text::strtolower(trim($titulo));
    }

    /**
     * Metodologia didática: nome, sigla, código (pode vir vazio), descrição e o
     * passo a passo em HTML, que são os campos do formulário da Gestão.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_metodologia(array $linha): array {
        return ['dados' => [
            'title' => (string) ($linha['codigo'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Modalidade de competência: código (Título) editável, sigla e descrição.
     *
     * A coluna do código é só referência: vazia, o serviço gera o próximo
     * `Modalidade_de_competência_`; preenchida, é o valor gravado.
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_competencia_modalidade(array $linha): array {
        return ['dados' => [
            'title' => (string) ($linha['codigo'] ?? ''),
            'sigla' => (string) ($linha['sigla'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
        ], 'erros' => []];
    }

    /**
     * Modalidade de diário (rotina ou instrução): modalidade de fluxo e check-list pelo Título.
     *
     * A modalidade de fluxo precisa atender a modalidade do diário; a check-list é
     * opcional (vazio = sem). Os perfis seguem a regra das demais modalidades.
     *
     * @param array $linha
     * @param string $modalidadefluxo `rotina`, `diario` ou `lista_presenca`
     * @return array
     */
    private static function preparar_rotina_modalidade(array $linha, string $modalidadefluxo = rotinas::MODALIDADE): array {
        $erros = [];
        $tipocodigo = trim((string) ($linha['tipocodigo'] ?? ''));
        $tipoid = self::id_por_codigo(enquetes::TABELA_TIPO, $tipocodigo);
        if ($tipoid <= 0) {
            $erros[] = 'Modalidade de fluxo não encontrada: ' . ($tipocodigo !== '' ? $tipocodigo : '(vazio)');
        } else if (!enquetes::tipo_atende($tipoid, $modalidadefluxo)) {
            $rotulos = [rotinas::MODALIDADE => 'o diário de rotina', diarios::MODALIDADE => 'o diário de instrução',
                listas_presenca::MODALIDADE => 'a lista de presença'];
            $erros[] = 'A modalidade de fluxo ' . $tipocodigo . ' não atende '
                . ($rotulos[$modalidadefluxo] ?? $modalidadefluxo) . '.';
        }
        $checklist = trim((string) ($linha['checklist'] ?? ''));
        $checklistid = $checklist === '' ? 0 : self::id_por_codigo(informes::TABELA_MODALIDADE, $checklist);
        if ($checklist !== '' && $checklistid <= 0) {
            $erros[] = 'Modalidade de check-list não encontrada: ' . $checklist;
        }
        $perfis = comum::normalizar_perfis($linha['perfis'] ?? '');
        foreach (preg_split('/[|,;]+/', trim((string) ($linha['perfis'] ?? ''))) ?: [] as $token) {
            $token = trim($token);
            if ($token !== '' && comum::perfil_por_token($token) === '') {
                $erros[] = 'Perfil desconhecido em perfis: ' . $token
                    . ' (use docente, tecnico, pedagogo, psicopedagogo, gestor_academico ou discente).';
            }
        }
        return ['dados' => [
            'title' => (string) ($linha['codigo'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'tipoid' => $tipoid,
            'informemodalidadeid' => $checklistid,
            'perfis' => $perfis,
        ], 'erros' => $erros];
    }

    /**
     * Designação: docente pela username, unidades pelo Título e vigência em dd/mm/aaaa.
     *
     * As datas seguem como texto porque o serviço as converte com a mesma regra
     * do formulário (início à meia-noite, término no fim do dia).
     *
     * @param array $linha
     * @return array
     */
    private static function preparar_docencia(array $linha): array {
        $erros = [];
        $docente = trim((string) ($linha['docente'] ?? ''));
        $userid = $docente === '' ? 0 : self::usuario_por_token($docente);
        if (!$userid) {
            $erros[] = 'Docente não encontrado: ' . ($docente !== '' ? $docente : '(vazio)');
        }
        $unidades = self::resolver_ids(
            (string) ($linha['unidades'] ?? ''),
            'local_gestaoacademica_unidade_curricular',
            'title'
        );
        foreach ($unidades['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        if (!$unidades['ids']) {
            $erros[] = 'Informe ao menos uma unidade didática.';
        }
        // Ocupações e setores são opcionais no cadastro: vazios, a designação
        // continua valendo só pela unidade didática.
        $ocupacoes = self::resolver_ids((string) ($linha['ocupacoes'] ?? ''), estrutura::TABELA_OCUPACAO, 'title');
        foreach ($ocupacoes['nao_encontrados'] as $token) {
            $erros[] = 'Ocupação não encontrada: ' . $token;
        }
        $setores = self::resolver_ids((string) ($linha['setores'] ?? ''), estrutura::TABELA_SETOR, 'title');
        foreach ($setores['nao_encontrados'] as $token) {
            $erros[] = 'Setor não encontrado: ' . $token;
        }
        // Certificações do docente: opcionais, como as ocupações e os setores.
        $certificacoes = self::resolver_ids(
            (string) ($linha['certificacoes'] ?? ''),
            especialidades::TABELA_CERTIFICACAO,
            'title'
        );
        foreach ($certificacoes['nao_encontrados'] as $token) {
            $erros[] = 'Certificação não encontrada: ' . $token;
        }
        // Perfis por competências do docente: opcionais, como as certificações.
        $perfis = self::resolver_ids(
            (string) ($linha['perfis'] ?? ''),
            'local_gestaoacademica_perfil',
            'title'
        );
        foreach ($perfis['nao_encontrados'] as $token) {
            $erros[] = 'Perfil por competências não encontrado: ' . $token;
        }
        $inicio = trim((string) ($linha['datainicio'] ?? ''));
        $fim = trim((string) ($linha['datafim'] ?? ''));
        if (self::timestamp_data($inicio) === null || self::timestamp_data($fim) === null) {
            $erros[] = 'Informe as datas de início e de término (dd/mm/aaaa).';
        } else if (self::timestamp_data($fim) < self::timestamp_data($inicio)) {
            $erros[] = 'A data de término precisa ser depois da data de início.';
        }
        if ($erros) {
            return ['dados' => [], 'erros' => $erros];
        }
        return ['dados' => [
            'id' => 0,
            'title' => (string) ($linha['codigo'] ?? ''),
            'description' => (string) ($linha['descricao'] ?? ''),
            'userid' => $userid,
            'unidadeids' => $unidades['ids'],
            'ocupacaoids' => $ocupacoes['ids'],
            'setorids' => $setores['ids'],
            'certificacaoids' => $certificacoes['ids'],
            'perfilids' => $perfis['ids'],
            'datainicio' => $inicio,
            'datafim' => $fim,
        ], 'erros' => []];
    }

    /**
     * Código de um registro, ou string vazia quando ele não existe mais.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function preparar_livro_notas(array $linha): array {
        $erros = [];
        $obrigatorios = [
            'curso' => 'Informe o curso.',
            'projeto' => 'Informe o projeto pedagógico.',
            'curriculo' => 'Informe o currículo.',
            'unidade' => 'Informe a unidade didática.',
            'discente' => 'Informe o discente.',
        ];
        foreach ($obrigatorios as $campo => $mensagem) {
            if (trim((string) ($linha[$campo] ?? '')) === '') {
                $erros[] = $mensagem;
            }
        }
        return ['dados' => [
            'curso' => trim((string) ($linha['curso'] ?? '')),
            'projeto' => trim((string) ($linha['projeto'] ?? '')),
            'curriculo' => trim((string) ($linha['curriculo'] ?? '')),
            'unidade' => trim((string) ($linha['unidade'] ?? '')),
            'discente' => trim((string) ($linha['discente'] ?? '')),
            'avaliacao' => trim((string) ($linha['avaliacao'] ?? '')),
            'nota' => (string) ($linha['nota'] ?? ''),
        ], 'erros' => $erros];
    }

    /**
     * Prepara a linha CSV de uma atividade especializada.
     *
     * @param array $linha linha do CSV, por coluna
     * @return array dados normalizados e erros
     */
    private static function preparar_neuro_atividade(array $linha): array {
        $erros = [];
        $unidade = self::resolver_ids(
            (string) ($linha['unidade'] ?? ''),
            'local_gestaoacademica_unidade_curricular',
            'title'
        );
        foreach ($unidade['nao_encontrados'] as $token) {
            $erros[] = 'Unidade didática não encontrada: ' . $token;
        }
        $curso = self::resolver_ids((string) ($linha['curso'] ?? ''), 'course', 'fullname');
        foreach ($curso['nao_encontrados'] as $token) {
            $erros[] = 'Curso do Moodle não encontrado: ' . $token;
        }
        $unidadeid = (int) ($unidade['ids'][0] ?? 0);
        $courseid = (int) ($curso['ids'][0] ?? 0);
        if ($unidadeid <= 0 && !$erros) {
            $erros[] = 'Informe a unidade didática.';
        }
        if ($courseid <= 0 && !$erros) {
            $erros[] = 'Informe o curso do Moodle.';
        }
        // A área aceita a chave gravada ou o rótulo da tela; vazia cai na padrão.
        $area = self::area_neuro_atividade((string) ($linha['area'] ?? ''));
        if ($area === '') {
            $erros[] = 'Área inválida: use neuroaprendizagem, psicopedagogia ou coordenação pedagógica.';
        }
        // Quizzes e lessons só valem dentro do curso escolhido, como no serviço.
        $quizzes = self::resolver_atividades_neuro(
            $courseid,
            (string) ($linha['quizzes'] ?? ''),
            $courseid > 0 ? neuro_atividades::quizzes($courseid) : []
        );
        $lessons = self::resolver_atividades_neuro(
            $courseid,
            (string) ($linha['lessons'] ?? ''),
            $courseid > 0 ? neuro_atividades::lessons($courseid) : []
        );
        $erros = array_merge($erros, $quizzes['erros'], $lessons['erros']);
        return ['dados' => [
            'unidadecurricularid' => $unidadeid,
            'courseid' => $courseid,
            'area' => $area,
            'quizids' => $quizzes['ids'],
            'lessonids' => $lessons['ids'],
        ], 'erros' => $erros];
    }
}
