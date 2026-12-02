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
 * Listas de presença (AGENTS.md §16).
 *
 * O fluxo tem a configuração da etapa Motivo de ausência (legendas marcadas e
 * tempo limite) e a lista (`Lista_de_presença_`). O motivo de cada ausente é a legenda escolhida,
 * não um cadastro de motivo. A lista reusa as tabelas de
 * enquete, etapas, caixas e pareceres com `modalidade = lista_presenca`, como
 * informes e avisos: o fluxo não é duplicado.
 *
 * Os eventos vêm da programação; a lista só aceita eventos de unidades em que
 * o usuário tem designação em vigor no cadastro de designação (usuário + unidades
 * didáticas + período). As presenças são gravadas no ato do cadastro e o estudante
 * escolhido na lista ganha uma tarefa **nova**, a primeira do fluxo, para
 * registrar o motivo dos ausentes — a fila do tipo não é alterada.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class listas_presenca {
    /** Modalidade gravada em `_fluxo_tipo` e `_enquete`. */
    public const MODALIDADE = 'lista_presenca';

    /** Prefixo do código automático do tipo de lista. */
    public const PREFIXO_TIPO = 'TLPR';
    /** Prefixo do código automático da lista de presença. */
    public const PREFIXO_LISTA = 'Lista_de_presença_';

    /**
     * Etapas do fluxo. A etapa Motivo de ausência não tem cadastro próprio: ela
     * mostra as legendas marcadas e o tempo limite fixo (20 minutos).
     */
    public const TIPO = 'tipo';
    /** Etapa Motivo de ausência. */
    public const MOTIVO = 'motivo';
    /** Etapa Lista de presença. */
    public const LISTA = 'lista';

    /** Tabela local_gestaoacademica_lista_presenca_tipo. */
    public const TABELA_TIPO = 'local_gestaoacademica_lista_presenca_tipo';
    /** Tabela local_gestaoacademica_lista_presenca. */
    public const TABELA_LISTA = 'local_gestaoacademica_lista_presenca';
    /** Tabela local_gestaoacademica_lista_presenca_evento. */
    public const TABELA_EVENTO = 'local_gestaoacademica_lista_presenca_evento';
    /** Tabela local_gestaoacademica_lista_presenca_aluno. */
    public const TABELA_ALUNO = 'local_gestaoacademica_lista_presenca_aluno';
    /**
     * Inverte (ou desfaz a inversão de) a presença de um discente numa lista.
     *
     * Marcar grava a marcação de origem em `presencaoriginal`, liga `retificada`
     * e troca `presenca` pelo oposto (P ↔ A); desmarcar devolve o original. Como
     * `presenca` guarda sempre a marcação efetiva, as contagens do plugin
     * (frequência, alertas, diagnóstico, históricos, relatórios e fichas)
     * seguem a retificação sem mudar as consultas. Quem retificou e quando ficam
     * em `usermodified`/`timemodified`; a auditoria é da API (§10).
     *
     * Ao retificar, a **justificativa** é obrigatória e entra na observação do
     * discente (linha "Retificação para …: texto", depois do que já havia); a
     * retificação para **ausente** exige o motivo (legenda marcada como motivo
     * de ausência). Desfazer devolve a marcação e o motivo de origem; a
     * observação fica como histórico, com a linha do desfazer quando há texto.
     *
     * @param int $enqueteid lista de presença (id da `_enquete`)
     * @param int $userid discente
     * @param bool $retificar true inverte, false volta ao original
     * @param int $autor usuário da sessão
     * @param string $justificativa texto registrado na observação do discente
     * @param int $motivolegendaid motivo da ausência (retificação para ausente)
     * @return array {presenca, presencaoriginal, retificada, observacao, motivolegendaid}
     */
    public static function retificar_presenca(int $enqueteid, int $userid, bool $retificar, int $autor,
            string $justificativa = '', int $motivolegendaid = 0): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid], 'id', MUST_EXIST);
        $aluno = $DB->get_record(self::TABELA_ALUNO, ['listaid' => (int) $lista->id, 'userid' => $userid]);
        if (!$aluno) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $original = (int) ($aluno->retificada ?? 0) === 1
            ? (string) $aluno->presencaoriginal
            : (string) $aluno->presenca;
        if (!in_array($original, [self::PRESENTE, self::AUSENTE], true)) {
            throw new \moodle_exception('erro_lista_presenca_presenca_invalida', 'local_gestaoacademica');
        }
        $efetiva = $retificar ? ($original === self::PRESENTE ? self::AUSENTE : self::PRESENTE) : $original;
        $justificativa = trim(clean_param($justificativa, PARAM_TEXT));
        if ($retificar && $justificativa === '') {
            throw new \moodle_exception('erro_lista_presenca_retificar_justificativa', 'local_gestaoacademica');
        }
        // Motivo: o original fica quando a origem é ausente; a retificação para
        // ausente (origem presente) exige um motivo válido, e desfazer a limpa.
        $motivo = (int) $aluno->motivolegendaid;
        if ($retificar && $efetiva === self::AUSENTE) {
            if (!in_array($motivolegendaid, array_column(self::legendas_motivo(), 'id'), true)) {
                throw new \moodle_exception('erro_lista_presenca_retificar_motivo', 'local_gestaoacademica');
            }
            $motivo = $motivolegendaid;
        } else if (!$retificar && $original === self::PRESENTE) {
            $motivo = 0;
        }
        $observacao = trim((string) ($aluno->observacao ?? ''));
        if ($justificativa !== '') {
            $prefixo = $retificar
                ? 'Retificação para ' . ($efetiva === self::PRESENTE ? 'presente' : 'ausente')
                : 'Retificação desfeita';
            $observacao = trim($observacao . "\n" . $prefixo . ': ' . $justificativa);
        }
        if (\core_text::strlen($observacao) > self::MAX_OBSERVACAO_ALUNO * 4) {
            throw new \moodle_exception('erro_lista_presenca_observacao_aluno', 'local_gestaoacademica');
        }
        $DB->update_record(self::TABELA_ALUNO, (object) [
            'id' => (int) $aluno->id,
            'presenca' => $efetiva,
            'retificada' => $retificar ? 1 : 0,
            'presencaoriginal' => $retificar ? $original : null,
            'motivolegendaid' => $motivo,
            'observacao' => $observacao === '' ? null : $observacao,
            'timemodified' => time(),
            'usermodified' => $autor,
        ]);
        return ['presenca' => $efetiva, 'presencaoriginal' => $retificar ? $original : '', 'retificada' => $retificar,
            'observacao' => $observacao, 'motivolegendaid' => $motivo];
    }

    /**
     * Duração em horas de um evento `HH:MM`–`HH:MM` (0 quando inválido).
     *
     * É a hora-aula da frequência: a presença é medida contra a carga horária da
     * unidade didática, então cada lista vale a duração do encontro.
     */
    public static function duracao_horas(string $inicio, string $fim): float {
        $minutos = static function (string $hora): ?int {
            return preg_match('/^(\d{1,2}):(\d{2})$/', trim($hora), $m) ? ((int) $m[1]) * 60 + (int) $m[2] : null;
        };
        $a = $minutos($inicio);
        $b = $minutos($fim);
        return $a !== null && $b !== null && $b > $a ? round(($b - $a) / 60, 2) : 0.0;
    }

    /**
     * Carga horária de cada unidade didática (`_curriculo_vinculo.cargahoraria`).
     *
     * A mesma unidade pode estar em mais de um currículo: vale a maior carga.
     *
     * @param int[] $unidadeids
     * @return array<int, int> unidadeid => horas (só as que têm carga)
     */
    public static function cargas_das_unidades(array $unidadeids): array {
        global $DB;
        $unidadeids = comum::ids_array($unidadeids);
        if (!$unidadeids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'uni');
        $saida = [];
        foreach ($DB->get_records_select(curriculos::TABELA_VINCULO, "unidadecurricularid $insql", $params, '',
                'id, unidadecurricularid, cargahoraria') as $vinculo) {
            $id = (int) $vinculo->unidadecurricularid;
            if ((int) $vinculo->cargahoraria > 0) {
                $saida[$id] = max($saida[$id] ?? 0, (int) $vinculo->cargahoraria);
            }
        }
        return $saida;
    }

    /**
     * Percentual de presença da unidade **em relação à carga horária**.
     *
     * Regra única do plugin: (carga horária − horas de ausência) ÷ carga horária,
     * a leitura da frequência mínima do projeto pedagógico (75% da carga = no
     * máximo 25% de faltas). Sem carga horária cadastrada, cai na proporção de
     * listas (presenças ÷ listas), e `base` diz qual das duas foi usada.
     *
     * @return array{percentual: ?float, base: string}
     */
    public static function percentual_presenca(float $horasausentes, int $carga, int $presencas, int $listas): array {
        if ($carga > 0) {
            return [
                'percentual' => round(max(0.0, ($carga - $horasausentes) * 100 / $carga), 1),
                'base' => 'carga',
            ];
        }
        return ['percentual' => $listas > 0 ? round($presencas * 100 / $listas, 1) : null, 'base' => 'listas'];
    }

    /** Tamanho máximo da observação de cada discente na lista. */
    public const MAX_OBSERVACAO_ALUNO = 500;

    /** Marcação de presença. */
    public const PRESENTE = 'P';
    /** Marcação de ausência. */
    public const AUSENTE = 'A';

    /**
     * Tempo limite padrão, em minutos, para montar a lista depois do início do
     * primeiro evento dela. O valor de verdade é o da **agenda** do evento
     * (`_agenda.tempolimite`); este é o padrão do schema e a reserva quando a
     * agenda não tem valor.
     */
    public const TEMPO_LIMITE = 20;

    /**
     * Próximo código da lista (`Lista_de_presença_` + 4 números).
     *
     * A lista de presença não tem tipo próprio — o tipo é uma modalidade de fluxo —
     * e a etapa Motivo de ausência não gera código: os motivos são as legendas.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(enquetes::TABELA_ENQUETE, self::PREFIXO_LISTA);
    }

    /**
     * Próximo Título da lista: `<sigla do projeto>_<unidade didática>_<data do
     * evento>_<evento>_` + 4 números crescentes, começando em 0000.
     *
     * O Título é o rótulo do registro (`_enquete.title`, NOT NULL) e o valor que
     * a tela sugere no modal de confirmação da gravação (continua editável, §6).
     * A data e o evento saem do **primeiro evento em ordem cronológica** e a
     * unidade é a primeira unidade didática dele; sem projeto ou evento (tela
     * recém-aberta), cai no prefixo interno `Lista_de_presença_`.
     *
     * @param int $projetoid projeto pedagógico herdado dos eventos
     * @param int[] $eventoids eventos escolhidos
     * @param int $unidadeid unidade didática da reprogramação (0 = a do evento)
     * @return string
     */
    public static function proximo_titulo(int $projetoid = 0, array $eventoids = [], int $unidadeid = 0): string {
        $base = self::base_titulo($projetoid, $eventoids, $unidadeid);
        if ($base === '') {
            return self::proximo_codigo();
        }
        return $base . self::proximo_sufixo($base);
    }

    /**
     * Base do Título automático (sem o sufixo numérico).
     *
     * @param int $projetoid
     * @param int[] $eventoids
     * @param int $unidadeid unidade didática da reprogramação: substitui a do
     *     evento no Título, porque é para ela que a presença é registrada
     * @return string base terminada em `_`, ou vazia quando falta contexto
     */
    private static function base_titulo(int $projetoid, array $eventoids, int $unidadeid = 0): string {
        global $DB;

        if ($projetoid <= 0) {
            return '';
        }
        $projeto = $DB->get_record(
            'local_gestaoacademica_projeto_pedagogico',
            ['id' => $projetoid],
            'id, title, sigla'
        );
        if (!$projeto) {
            return '';
        }

        $eventoids = comum::ids_array($eventoids);
        if (!$eventoids) {
            return '';
        }
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'evt');
        $evento = $DB->get_record_sql(
            "SELECT ev.id, ev.name, ev.unidadeids, d.data
                                        FROM {" . programacao::TABELA_EVENTO . "} ev
                                        JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                                       WHERE ev.id $insql
                                    ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC",
            $params,
            IGNORE_MULTIPLE
        );
        if (!$evento) {
            return '';
        }

        // Unidade didática: a da reprogramação, quando houver; senão a primeira do
        // evento que ainda existe no cadastro. Entra a **sigla** da unidade (o
        // Título só quando ela não tem sigla): com o nome inteiro, a base passava
        // dos 76 caracteres e o nome do evento saía cortado.
        $unidade = '';
        $candidatas = $unidadeid > 0 ? [$unidadeid] : comum::ids_array($evento->unidadeids);
        foreach ($candidatas as $candidata) {
            $registro = $DB->get_record('local_gestaoacademica_unidade_curricular', ['id' => $candidata], 'id, title, sigla');
            if (!$registro) {
                continue;
            }
            $rotulo = trim((string) ($registro->sigla ?? '')) ?: trim((string) $registro->title);
            if ($rotulo !== '') {
                $unidade = $rotulo;
                break;
            }
        }

        $sigla = trim((string) ($projeto->sigla ?? ''));
        if ($sigla === '') {
            // Projeto sem sigla: o Título do cadastro é o rótulo.
            $sigla = (string) $projeto->title;
        }

        $partes = [
            self::limpar_parte($sigla),
            self::limpar_parte($unidade),
            comum::data_titulo((int) $evento->data),
            self::limpar_parte((string) $evento->name),
        ];
        $base = implode('_', array_filter($partes, static fn(string $parte): bool => $parte !== '')) . '_';
        // `_enquete.title` é char(80): reserva os 4 dígitos do sufixo.
        return \core_text::substr($base, 0, 76);
    }

    /**
     * Próximo sufixo de 4 dígitos para a base do Título, começando em 0000.
     *
     * A contagem é feita em PHP sobre os Títulos da modalidade: o `_` da base é
     * curinga de LIKE no SQL e escapá-lo em cada banco não vale para uma lista
     * curta. Só entra o sufixo exatamente numérico com 4 dígitos.
     *
     * @param string $base
     * @return string
     */
    private static function proximo_sufixo(string $base, string $modalidade = self::MODALIDADE): string {
        global $DB;

        // O Título é único na `_enquete` para todos os fluxos, e a lista de
        // presença e o diário de instrução compartilham a mesma base
        // (`<sigla>_<unidade>_<data>_<evento>_`). Contar só os Títulos da
        // mesma modalidade devolvia `_0000` de novo e a gravação colidia com o
        // diário já criado para o mesmo evento; o sufixo conta a base inteira.
        $titulos = $DB->get_fieldset_select(
            enquetes::TABELA_ENQUETE,
            'title',
            $DB->sql_like('title', ':base', false),
            ['base' => $base . '%']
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
     * Lista tudo o que as telas de gestão precisam.
     *
     * `tipos` são as **modalidades de fluxo** que a etapa Lista oferece no dropdown,
     * junto do tempo limite fixo da lista.
     *
     * @return array
     */
    public static function listar(): array {
        return [
            'tipos' => enquetes::listar_tipos(self::MODALIDADE),
            'legendas' => self::legendas_motivo(),
            // O formulário avisa quando a categoria de motivos de ausência não
            // existe (as legendas de motivo saem da categoria, não da marcação).
            'categorias' => legendas::categorias(),
            'listas' => self::listar_listas(),
            'tempolimite' => self::tempo_limite(),
        ];
    }

    /**
     * Modalidade de fluxo de uma lista (nome e código), para as telas de leitura.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar_fluxo(int $id): array {
        global $DB;
        $registro = $DB->get_record(enquetes::TABELA_TIPO, ['id' => $id], 'id, title', MUST_EXIST);
        return ['id' => (int) $registro->id, 'name' => (string) $registro->title, 'title' => (string) $registro->title];
    }

    /**
     * Tempo limite padrão (minutos) da lista de presença.
     *
     * O tempo de cada lista vem da agenda do primeiro evento
     * (`tempo_limite_da_agenda()`); este padrão só aparece na configuração da
     * etapa Motivo de ausência e como reserva.
     *
     * @return int minutos
     */
    public static function tempo_limite(): int {
        return self::TEMPO_LIMITE;
    }

    /**
     * Tempo limite (minutos) cadastrado na agenda; sem valor, o padrão.
     *
     * @param mixed $valor `_agenda.tempolimite`
     * @return int
     */
    private static function tempo_limite_da_agenda($valor): int {
        $minutos = (int) $valor;
        return $minutos > 0 ? $minutos : self::TEMPO_LIMITE;
    }

    /**
     * O evento está no prazo da lista: **já começou** e ainda não passou do
     * tempo limite da agenda (início ≤ agora < início + tempo limite). Evento que
     * ainda não começou também está fora do prazo.
     *
     * @param \stdClass $evento com `data`, `starttime` e `tempolimite`
     * @param int $agora
     * @return bool
     */
    private static function dentro_do_prazo(\stdClass $evento, int $agora): bool {
        $inicio = (int) $evento->data + self::segundos_do_horario((string) $evento->starttime);
        $fim = $inicio + self::tempo_limite_da_agenda($evento->tempolimite ?? 0) * MINSECS;
        return $agora >= $inicio && $agora < $fim;
    }


    /**
     * Legendas da categoria **Motivos de ausência**.
     *
     * São elas que a etapa Motivo de ausência mostra e que o responsável pela
     * primeira tarefa escolhe para cada ausente: a lista usa a legenda direto,
     * sem copiar nome, sigla e código para um cadastro de motivo. A categoria é
     * a fonte de verdade — a marcação de serviço é derivada dela.
     *
     * @return array
     */
    public static function legendas_motivo(): array {
        return legendas::listar(legendas::SERVICO_LISTA_PRESENCA);
    }
    /**
     * Listas já encaminhadas.
     *
     * @return array
     */
    public static function listar_listas(): array {
        global $DB;
        $registros = $DB->get_records(
            enquetes::TABELA_ENQUETE,
            ['modalidade' => self::MODALIDADE],
            'timecreated DESC, id DESC'
        );
        if (!$registros) {
            return [];
        }
        $ids = array_map(static fn($registro): int => (int) $registro->id, $registros);
        $listas = [];
        foreach ($DB->get_records_list(self::TABELA_LISTA, 'enqueteid', $ids, '', '*') as $lista) {
            $listas[(int) $lista->enqueteid] = $lista;
        }
        $projetos = $DB->get_records_menu('local_gestaoacademica_projeto_pedagogico', null, '', 'id, title');
        $cursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        $tipos = $DB->get_records_menu(enquetes::TABELA_TIPO, null, '', 'id, title');
        $contagens = [];
        foreach ($DB->get_records_list(self::TABELA_ALUNO, 'listaid', array_keys($listas), '', 'id, listaid') as $aluno) {
            $contagens[(int) $aluno->listaid] = ($contagens[(int) $aluno->listaid] ?? 0) + 1;
        }
        $fluxos = tarefas::fluxo_por_enquetes($ids);
        $saida = [];
        foreach ($registros as $registro) {
            $id = (int) $registro->id;
            if (!isset($listas[$id])) {
                continue;
            }
            $lista = $listas[$id];
            $saida[] = [
                'id' => $id,
                'enqueteid' => $id,
                'entidade' => self::LISTA,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
                'tipoid' => (int) $registro->tipoid,
                'tiponome' => (string) ($tipos[(int) $registro->tipoid] ?? ''),
                'projetoid' => (int) ($lista->projetoid ?? 0),
                'projetonome' => (string) ($projetos[(int) ($lista->projetoid ?? 0)] ?? ''),
                'cursoid' => (int) ($lista->cursoid ?? 0),
                'cursonome' => (string) ($cursos[(int) ($lista->cursoid ?? 0)] ?? ''),
                'estudantes' => (int) ($contagens[(int) ($lista->id ?? 0)] ?? 0),
                'observacoes' => (string) ($lista->observacoes ?? ''),
                'arquivado' => (int) $registro->arquivadaem > 0,
                'timecreated' => (int) $registro->timecreated,
                'etapaatual' => $fluxos[$id]['atual'] ?? null,
            ];
        }
        return $saida;
    }

    /**
     * Lista completa para as telas de consulta e de caixa.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function detalhar_lista(int $enqueteid): array {
        global $DB;
        $enquete = $DB->get_record(
            enquetes::TABELA_ENQUETE,
            ['id' => $enqueteid, 'modalidade' => self::MODALIDADE],
            '*',
            MUST_EXIST
        );
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $projeto = $DB->get_record(
            'local_gestaoacademica_projeto_pedagogico',
            ['id' => (int) $lista->projetoid],
            'id, title'
        );
        $curso = $DB->get_record('course', ['id' => (int) $lista->cursoid], 'id, fullname, shortname');
        $tipo = self::detalhar_fluxo((int) $lista->tipoid);
        $legendas = self::mapa_legendas();
        $alunos = [];
        foreach ($DB->get_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id], 'id ASC') as $aluno) {
            $usuario = $DB->get_record(
                'user',
                ['id' => (int) $aluno->userid],
                'id, firstname, lastname, email, username'
            );
            $alunos[] = [
                'id' => (int) $aluno->id,
                'userid' => (int) $aluno->userid,
                // Mesmo marcador dos demais serviços (não é texto fixo em pt).
                'nome' => $usuario ? fullname($usuario) : get_string('usuario_removido', 'local_gestaoacademica'),
                'email' => $usuario ? (string) $usuario->email : '',
                // Nome de usuário do Moodle: o "Nº" da ficha de presença em PDF.
                'username' => $usuario ? (string) $usuario->username : '',
                // `presenca` é a marcação efetiva; retificada, a de origem fica em
                // `presencaoriginal` (Relatório por discente).
                'presenca' => (string) $aluno->presenca,
                'retificada' => (int) ($aluno->retificada ?? 0) === 1,
                'presencaoriginal' => (string) ($aluno->presencaoriginal ?? ''),
                // Motivo da ausência: a legenda marcada como motivo de ausência.
                'motivolegendaid' => (int) ($aluno->motivolegendaid ?? 0),
                'motivo' => (string) ($legendas[(int) ($aluno->motivolegendaid ?? 0)]['nome'] ?? ''),
                'motivosigla' => (string) ($legendas[(int) ($aluno->motivolegendaid ?? 0)]['sigla'] ?? ''),
                // Observação opcional do discente, registrada na criação da lista.
                'observacao' => (string) ($aluno->observacao ?? ''),
            ];
        }
        // Turmas e subturmas dos discentes da lista: é o "esquadrão/esquadrilha"
        // da ficha de faltas impressa. As duas listas são JSON, então a interseção
        // com os alunos é feita em PHP (não há FK de estudante para subturma).
        $alunosids = array_map(static fn(array $aluno): int => (int) $aluno['userid'], $alunos);
        $subturmas = [];
        $turmaids = [];
        foreach (
            $DB->get_records(
                'local_gestaoacademica_subturma',
                null,
                'title ASC',
                'id, title, turmaids, userids'
            ) as $subturma
        ) {
            $membros = comum::ids_array(json_decode((string) $subturma->userids, true));
            if (!array_intersect($membros, $alunosids)) {
                continue;
            }
            $subturmas[] = (string) $subturma->title;
            $turmaids = array_merge(
                $turmaids,
                comum::ids_array(json_decode((string) $subturma->turmaids, true))
            );
        }
        $turmas = [];
        $turmaids = array_values(array_unique($turmaids));
        if ($turmaids) {
            foreach (
                $DB->get_records_list(
                    'local_gestaoacademica_turma',
                    'id',
                    $turmaids,
                    'title ASC',
                    'id, title'
                ) as $turma
            ) {
                $turmas[] = (string) $turma->title;
            }
        }

        // Estudante responsável pelos motivos de ausência: é quem recebe a tarefa
        // de ordem 1 aberta pela própria lista (`abrir_tarefa_motivos()`).
        $responsavelid = 0;
        $responsavelnome = '';
        $primeiraetapa = $DB->get_record(
            tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1],
            'userid'
        );
        if ($primeiraetapa && (int) $primeiraetapa->userid > 0) {
            $responsavelid = (int) $primeiraetapa->userid;
            $responsavelusuario = $DB->get_record('user', ['id' => $responsavelid], 'id, firstname, lastname');
            $responsavelnome = $responsavelusuario
                ? fullname($responsavelusuario)
                : get_string('usuario_removido', 'local_gestaoacademica');
        }

        // Nomes dos usuários citados pela lista: docente designado e quem primeiro
        // a encaminhou (a assinatura que o relatório mostra).
        $nomeusuario = static function (int $id): string {
            global $DB;
            if ($id <= 0) {
                return '';
            }
            $usuario = $DB->get_record('user', ['id' => $id], 'id, firstname, lastname');
            return $usuario
                ? fullname($usuario)
                : get_string('usuario_removido', 'local_gestaoacademica');
        };
        $docenteid = (int) ($lista->docenteid ?? 0);
        $encaminhadorid = (int) ($lista->encaminhadorid ?? 0);

        return [
            'id' => (int) $lista->id,
            'enqueteid' => (int) $enquete->id,
            'entidade' => self::LISTA,
            'responsavelid' => $responsavelid,
            'responsavelnome' => $responsavelnome,
            // Marcação de acesso irregular: a lista foi montada fora da janela de
            // 20 minutos e isso fica registrado no próprio registro.
            'acessoirregular' => (int) ($lista->acessoirregular ?? 0),
            // Presença de turma: a lista foi criada por quem não é da subturma.
            'presencadeturma' => (int) ($lista->presencadeturma ?? 0),
            // Reprogramação: a presença foi registrada para outra unidade didática
            // do currículo do projeto, e isso fica gravado na lista.
            'reprogramacao' => (int) ($lista->reprogramacao ?? 0),
            'unidadereprogramadaid' => (int) ($lista->unidadereprogramadaid ?? 0),
            'unidadereprogramadanome' => (int) ($lista->unidadereprogramadaid ?? 0) > 0
                ? (string) ($DB->get_field(
                    'local_gestaoacademica_unidade_curricular',
                    'title',
                    ['id' => (int) $lista->unidadereprogramadaid]
                ) ?: '')
                : '',
            'docenteid' => $docenteid,
            'docentenome' => $nomeusuario($docenteid),
            'docenteausente' => (int) ($lista->docenteausente ?? 0),
            'encaminhadorid' => $encaminhadorid,
            'encaminhadornome' => $nomeusuario($encaminhadorid),
            'name' => (string) $enquete->title,
            'title' => (string) $enquete->title,
            'arquivado' => (int) $enquete->arquivadaem > 0,
            'arquivadaem' => (int) $enquete->arquivadaem,
            // Modalidade de lista de presença escolhida na criação (0 = lista antiga).
            'modalidadeid' => (int) ($enquete->modalidadeid ?? 0),
            'modalidadenome' => (int) ($enquete->modalidadeid ?? 0) > 0
                ? (string) ($DB->get_field(lista_modalidades::TABELA_MODALIDADE, 'title',
                    ['id' => (int) $enquete->modalidadeid]) ?: '')
                : '',
            'tipoid' => (int) $lista->tipoid,
            'tiponome' => $tipo['name'],
            'tempolimite' => (int) $lista->tempolimite,
            'projetoid' => (int) $lista->projetoid,
            'projetonome' => $projeto ? $projeto->title : '',
            'projetocode' => $projeto ? $projeto->title : '',
            'cursoid' => (int) $lista->cursoid,
            'cursonome' => $curso ? $curso->fullname : '',
            'observacoes' => (string) ($lista->observacoes ?? ''),
            'timecreated' => (int) $enquete->timecreated,
            'eventos' => self::eventos_da_lista((int) $lista->id),
            'alunos' => $alunos,
            // Turmas e subturmas dos discentes, para a ficha de faltas do PDF.
            'turmas' => $turmas,
            'subturmas' => $subturmas,
            'etapas' => tarefas::listar_etapas($enqueteid),
            'etapaatual' => tarefas::etapa_atual_detalhada($enqueteid),
        ];
    }

    /**
     * Legendas de motivo de ausência indexadas por id (nome e sigla).
     *
     * @return array<int, array{nome: string, sigla: string}>
     */
    private static function mapa_legendas(): array {
        $mapa = [];
        foreach (self::legendas_motivo() as $legenda) {
            $mapa[(int) $legenda['id']] = [
                'nome' => (string) $legenda['name'],
                'sigla' => (string) ($legenda['sigla'] ?? ''),
            ];
        }
        return $mapa;
    }

    /**
     * Eventos de uma lista, com os dados que a tela mostra.
     *
     * Público também para o diário de instrução, que grava os eventos escolhidos
     * na mesma tabela (o diário é uma linha de lista com `diario = 1`).
     *
     * @param int $listaid
     * @return array
     */
    public static function eventos_da_lista(int $listaid): array {
        global $DB;
        $saida = [];
        // A agenda do evento da programação (0 = o evento saiu dela): a edição da
        // lista reabre a matriz nas agendas dos eventos gravados.
        $sql = "SELECT le.*, COALESCE(p.agendaid, 0) AS agendaid
                  FROM {" . self::TABELA_EVENTO . "} le
             LEFT JOIN {" . programacao::TABELA_EVENTO . "} ev ON ev.id = le.eventoid
             LEFT JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
             LEFT JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                 WHERE le.listaid = :listaid
              ORDER BY le.data ASC, le.starttime ASC, le.id ASC";
        foreach ($DB->get_records_sql($sql, ['listaid' => $listaid]) as $evento) {
            $saida[] = self::formatar_evento_lista($evento);
        }
        return $saida;
    }

    /**
     * Formata o evento gravado na lista.
     *
     * @param \stdClass $evento
     * @return array
     */
    private static function formatar_evento_lista(\stdClass $evento): array {
        return [
            'id' => (int) $evento->id,
            'eventoid' => (int) $evento->eventoid,
            'data' => (int) $evento->data,
            // Data do calendário no fuso do site (o dia é a meia-noite do site).
            'datacalendario' => date('Y-m-d', (int) $evento->data),
            'nome' => (string) $evento->name,
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            'unidadeids' => comum::ids_array(json_decode((string) $evento->unidadeids, true)),
            'courseids' => comum::ids_array(json_decode((string) $evento->courseids, true)),
            'agendaid' => (int) ($evento->agendaid ?? 0),
        ];
    }

    /**
     * Eventos da programação no mês: todos os da agenda escolhida aparecem no
     * calendário e `selecionavel` marca os que têm unidade didática com designação
     * do usuário em vigor (a tela só deixa escolher esses).
     *
     * Cada evento traz os **projetos pedagógicos** das suas unidades (currículo →
     * vínculo do curso): é deles que a lista herda o projeto, sem dropdown.
     *
     * `$exigepapeldocente` é a regra do **diário de instrução**: além da
     * designação na unidade didática, o usuário precisa ter o papel de docente
     * no curso do Moodle vinculado a ela (§11).
     *
     * @param int $agendaid 0 para todas as agendas
     * @param int $inicio timestamp do primeiro dia do mês
     * @param int $fim timestamp do último dia do mês
     * @param int $userid
     * @param bool $exigepapeldocente exige também o papel de docente no curso do Moodle
     * @param string $iniciodata primeiro dia do mês local (`aaaa-mm-dd`)
     * @param string $fimdata último dia do mês local (`aaaa-mm-dd`)
     * @return array
     */
    public static function eventos_do_mes(
        $agendaid,
        int $inicio,
        int $fim,
        int $userid,
        bool $exigepapeldocente = false,
        string $iniciodata = '',
        string $fimdata = ''
    ): array {
        global $DB;
        // A designação de docente só é critério no **diário de instrução**: na
        // lista de presença o evento é liberado pela subturma do usuário ou pela
        // turma com "Presença de turma" — a designação não abre a seleção.
        // No diário, a designação sozinha não caracteriza quem leciona no curso
        // do Moodle: o evento só entra com o papel de docente no curso vinculado
        // à unidade didática dele.
        $unidadesdocente = [];
        // Unidades só com a designação em vigor (antes do papel no curso): separa o
        // motivo do bloqueio no selo do evento — sem designação vigente ou sem papel.
        $unidadesdesignadas = [];
        if ($exigepapeldocente) {
            $unidadesdesignadas = docencias::unidades_em_vigor($userid);
            if ($unidadesdesignadas) {
                $unidadesdocente = self::unidades_com_papel_docente($unidadesdesignadas, $userid);
            }
        }
        // Uma ou mais agendas: a lista de presença monta o encontro a partir de
        // eventos de agendas diferentes (§16).
        $agendas = is_array($agendaid) ? comum::ids_array($agendaid) : comum::ids_array([$agendaid]);
        // O dia da programação é uma data de calendário, não um instante: a
        // meia-noite do site (Europe/London) pode cair antes da meia-noite do
        // navegador e o timestamp bruto sumir do BETWEEN. Com as datas ISO, a
        // consulta abre a janela e o recorte é feito pelo dia do calendário,
        // como em dias_da_programacao().
        $iniciodata = trim($iniciodata);
        $fimdata = trim($fimdata);
        $filtrocalendario = preg_match('/^\d{4}-\d{2}-\d{2}$/', $iniciodata) === 1
            && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fimdata) === 1
            && $iniciodata <= $fimdata;
        $params = [
            'inicio' => $filtrocalendario ? $inicio - 2 * DAYSECS : $inicio,
            'fim' => $filtrocalendario ? $fim + 2 * DAYSECS : $fim,
        ];
        $filtroagenda = '';
        if ($agendas) {
            [$insqlagenda, $paramsagenda] = $DB->get_in_or_equal($agendas, SQL_PARAMS_NAMED, 'agd');
            $filtroagenda = " AND p.agendaid $insqlagenda";
            $params += $paramsagenda;
        }
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids,
                       ev.projetoid, ev.subturmaids,
                       d.data, p.agendaid, a.title AS agendanome, a.tempolimite
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                 WHERE d.data BETWEEN :inicio AND :fim$filtroagenda
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $nomescursos = $DB->get_records_menu('course', null, '', 'id, fullname');
        // A tela mostra a unidade didática da designação, não o curso do Moodle.
        $nomesunidades = $DB->get_records_menu('local_gestaoacademica_unidade_curricular', null, '', 'id, title');
        // Subturmas herdadas pelo evento (programação): a lista herda delas os discentes.
        $nomessubturmas = $DB->get_records_menu('local_gestaoacademica_subturma', null, 'title ASC', 'id, title');
        $registros = $DB->get_records_sql($sql, $params);
        if ($filtrocalendario) {
            $registros = array_filter(
                $registros,
                static function (\stdClass $evento) use ($iniciodata, $fimdata): bool {
                    $datacalendario = date('Y-m-d', (int) $evento->data);
                    return $datacalendario >= $iniciodata && $datacalendario <= $fimdata;
                }
            );
        }
        // Discente da subturma do evento também monta a lista (§11): resolve as
        // subturmas do usuário uma vez, não uma consulta por evento.
        $minhassubturmas = self::subturmas_do_usuario($userid);
        // Quantas listas de presença já registram cada evento do mês (uma linha por
        // lista e evento em TABELA_EVENTO).
        $idsdoseventos = array_map(static fn(\stdClass $evento): int => (int) $evento->id, $registros);
        $listasporevento = self::listas_por_evento($idsdoseventos);
        // Diário de aprendizagem: quantos discentes já têm o plano gravado
        // em cada evento (a matriz do diário mostra a contagem no card).
        $diariosporevento = $exigepapeldocente && $idsdoseventos
            ? diarios::contagem_por_eventos(array_values($idsdoseventos))
            : [];
        // Quem registrou o diário de cada evento: um diário por evento, então a matriz
        // bloqueia o evento com diário de outra pessoa.
        $autoresporevento = $exigepapeldocente && $idsdoseventos
            ? diarios::autores_por_eventos(array_values($idsdoseventos))
            : [];
        // Diário de aprendizagem: quais eventos têm plano montado no serviço
        // Cronograma de aprendizagem (ao menos um tópico cita o evento). A matriz mostra o
        // selo e a tela só habilita o Abrir diário com todos os eventos planejados.
        // Na lista de presença o plano não é exigido, mas a mesma leitura alimenta o
        // aviso/atalho "Montar plano" quando a unidade do evento ainda não tem plano.
        $planejadosporevento = $idsdoseventos
            ? planos_aprendizagem::eventos_planejados(array_values($idsdoseventos))
            : [];
        // Quais unidades dos eventos têm alguma linha no plano: separa "a unidade
        // ainda não tem plano" de "o plano da unidade não cita este evento".
        $unidadesdoseventos = [];
        foreach ($registros as $evento) {
            foreach (comum::ids_array(json_decode((string) $evento->unidadeids, true)) as $unidadeid) {
                $unidadesdoseventos[$unidadeid] = $unidadeid;
            }
        }
        $unidadescomplano = $unidadesdoseventos
            ? planos_aprendizagem::unidades_com_plano(array_values($unidadesdoseventos))
            : [];
        // Reprogramações registradas por listas de presença em cada evento.
        $reprogramacoesporevento = self::reprogramacoes_por_eventos($idsdoseventos);
        // As unidades permitidas de cada evento decidem o curso e o projeto herdado:
        // resolve as duas relações em lote, não uma consulta por evento.
        $permitidasporevento = [];
        $docenciaporevento = [];
        // Diário "Sem designação vigente": unidades do evento em que o usuário tem o
        // papel de docente no curso do Moodle, com ou sem designação (lote único).
        $papelporevento = [];
        $unidadescompapel = [];
        if ($exigepapeldocente && $unidadesdoseventos) {
            $todasdiario = $unidadesdoseventos;
            foreach ($reprogramacoesporevento as $reprogramacoes) {
                foreach (comum::ids_array(array_column($reprogramacoes, 'unidadeid')) as $unidadeid) {
                    $todasdiario[$unidadeid] = $unidadeid;
                }
            }
            $unidadescompapel = self::unidades_com_papel_docente(array_values($todasdiario), $userid);
        }
        $bloqueioporevento = [];
        $estudanteporevento = [];
        $unidadespermitidas = [];
        foreach ($registros as $evento) {
            $unidadesdoevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            if ($exigepapeldocente) {
                // Diário: com reprogramação na lista de presença, a designação e o
                // diário são da unidade reprogramada (`diarios::reprogramadas()`).
                $reprogramadas = comum::ids_array(array_column($reprogramacoesporevento[(int) $evento->id] ?? [], 'unidadeid'));
                if ($reprogramadas) {
                    $unidadesdoevento = $reprogramadas;
                }
            }
            $docencia = array_values(array_intersect($unidadesdoevento, $unidadesdocente));
            $subturmasevento = comum::ids_array(json_decode((string) ($evento->subturmaids ?? ''), true));
            $souestudante = (bool) array_intersect($subturmasevento, $minhassubturmas);

            // Estudante da subturma do evento usa a unidade didática do próprio
            // evento; no diário vale a unidade da designação.
            // Lista: qualquer usuário com acesso ao serviço pode chegar ao evento
            // (fora da subturma, com "Presença de turma"), então as unidades do
            // evento definem curso e projeto. Diário: só a unidade da designação.
            $papel = $exigepapeldocente ? array_values(array_intersect($unidadesdoevento, $unidadescompapel)) : [];
            // Sem designação, o curso e o projeto saem das unidades com papel de docente
            // (o diário "Sem designação vigente" usa essas unidades).
            $permitidas = $exigepapeldocente ? ($docencia ?: $papel) : $unidadesdoevento;
            $docenciaporevento[(int) $evento->id] = $docencia;
            $papelporevento[(int) $evento->id] = $papel;
            // Diário sem unidade habilitada: 'designacao' quando nenhuma unidade do
            // evento tem designação vigente do usuário; 'papel' quando tem, mas sem o
            // papel de docente no curso do Moodle vinculado a ela.
            $bloqueioporevento[(int) $evento->id] = (!$exigepapeldocente || $docencia)
                ? ''
                : (array_intersect($unidadesdoevento, $unidadesdesignadas) ? 'papel' : 'designacao');
            $estudanteporevento[(int) $evento->id] = $souestudante;
            $permitidasporevento[(int) $evento->id] = $permitidas;
            $unidadespermitidas = array_merge($unidadespermitidas, $permitidas);
        }
        $projetosporunidade = self::projetos_por_unidade(array_values(array_unique($unidadespermitidas)));
        $nomesprojetos = $DB->get_records_menu('local_gestaoacademica_projeto_pedagogico', null, '', 'id, title');
        $saida = [];
        foreach ($registros as $evento) {
            $unidades = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $subturmas = comum::ids_array(json_decode((string) ($evento->subturmaids ?? ''), true));
            $permitidas = $permitidasporevento[(int) $evento->id];
            $souestudante = $estudanteporevento[(int) $evento->id];
            $dentro = self::dentro_do_prazo($evento, time());
            // O evento de outra unidade continua visível; só não é selecionável.
            $cursos = self::cursos_das_unidades($permitidas);
            $projetoids = [];
            foreach ($permitidas as $unidadeid) {
                foreach ($projetosporunidade[$unidadeid] ?? [] as $projetoid) {
                    $projetoids[$projetoid] = $projetoid;
                }
            }
            $projetoids = array_values($projetoids);
            $saida[] = [
                'id' => (int) $evento->id,
                'name' => (string) $evento->name,
                'data' => (int) $evento->data,
                // Data do calendário no fuso do site: a tela usa esta chave para
                // casar o evento com a grade (a meia-noite local pode ser outro
                // instante), como em dias_da_programacao().
                'datacalendario' => date('Y-m-d', (int) $evento->data),
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'agendaid' => (int) $evento->agendaid,
                'agendanome' => (string) $evento->agendanome,
                // Minutos da agenda para a lista selecionar o evento (a janela
                // começa no horário de início dele).
                'tempolimite' => self::tempo_limite_da_agenda($evento->tempolimite ?? 0),
                'unidadeids' => $unidades,
                'unidadesdocente' => $docenciaporevento[(int) $evento->id],
                // Diário: unidades com papel de docente no curso do Moodle, sem exigir
                // a designação (opção "Sem designação vigente").
                'unidadespapel' => $papelporevento[(int) $evento->id] ?? [],
                // Diário: por que o evento não é selecionável ('' quando é).
                'bloqueiodocencia' => $bloqueioporevento[(int) $evento->id],
                // Discente da subturma do evento: é quem monta a lista (§11).
                'souestudante' => $souestudante,
                // Quantidade de listas de presença que já registram este evento.
                'listas' => $listasporevento[(int) $evento->id] ?? 0,
                // Quantidade de diários de instrução que já registram este evento
                // (só na leitura do diário; na lista vai 0).
                'diarios' => $diariosporevento[(int) $evento->id] ?? 0,
                'diarioautores' => $autoresporevento[(int) $evento->id] ?? [],
                // O evento está no cronograma de aprendizagem (o diário exige; a lista só
                // avisa).
                'planejado' => isset($planejadosporevento[(int) $evento->id]),
                // Por que o evento não está no plano ('' quando está): a unidade
                // didática não tem plano nenhum ('unidade') ou o plano dela não
                // cita o evento ('evento'). O diário mostra o motivo e o atalho; a
                // lista mostra o atalho quando a unidade não tem plano.
                'planomotivo' => isset($planejadosporevento[(int) $evento->id]) ? ''
                    : (array_intersect($unidades, array_keys($unidadescomplano)) ? 'evento' : 'unidade'),
                // Reprogramações (unidade didática escolhida) já registradas no evento.
                'reprogramacoes' => $reprogramacoesporevento[(int) $evento->id] ?? [],
                'unidades' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomesunidades[$id] ?? ('#' . $id)),
                    $unidades
                )),
                'courseids' => $cursos,
                // Subturmas herdadas do evento: a regra do prazo e a lista de
                // discentes saem delas. O docente as mantém ou remove na programação.
                'subturmaids' => $subturmas,
                'subturmas' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomessubturmas[$id] ?? ('#' . $id)),
                    $subturmas
                )),
                // A janela começa no horário de início do evento e dura o tempo
                // limite cadastrado na agenda dele.
                'dentro_do_prazo' => $dentro,
                // Lista: discente da subturma do evento, dentro da janela da agenda
                // (sem as opções; com elas a tela libera fora do prazo e fora da
                // subturma). Diário: designação com papel de docente no curso.
                'selecionavel' => $exigepapeldocente
                    ? $docenciaporevento[(int) $evento->id] !== []
                    : ($souestudante && $dentro),
                'cursos' => array_values(array_map(
                    static fn(int $id): string => (string) ($nomescursos[$id] ?? ('#' . $id)),
                    $cursos
                )),
                // Projeto pedagógico herdado das unidades do evento (a lista usa
                // o projeto comum a todos os eventos escolhidos).
                'projetos' => array_values(array_map(
                    static fn(int $id): array => [
                        'id' => $id,
                        'name' => (string) ($nomesprojetos[$id] ?? ('#' . $id)),
                        'title' => (string) ($nomesprojetos[$id] ?? ('#' . $id)),
                    ],
                    $projetoids
                )),
            ];
        }
        return $saida;
    }

    /**
     * Projetos pedagógicos de cada unidade didática.
     *
     * A unidade chega ao currículo pelo vínculo do currículo e o projeto chega ao
     * currículo pelo vínculo do curso (`_curso_vinculo`). Uma unidade em mais de
     * um currículo pode ter mais de um projeto; a tela só herda quando há um.
     *
     * @param int[] $unidadeids
     * @return array<int, int[]> projeto(s) por id de unidade
     */
    private static function projetos_por_unidade(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uni');
        $curriculosporunidade = [];
        $vinculos = $DB->get_records_select(
            'local_gestaoacademica_curriculo_vinculo',
            "unidadecurricularid $insql",
            $params,
            'id ASC',
            'id, unidadecurricularid, curriculoid'
        );
        foreach ($vinculos as $vinculo) {
            $curriculosporunidade[(int) $vinculo->unidadecurricularid][] = (int) $vinculo->curriculoid;
        }
        if (!$curriculosporunidade) {
            return [];
        }
        $curriculoids = array_values(array_unique(array_merge(...array_values($curriculosporunidade))));
        [$insqlc, $paramsc] = $DB->get_in_or_equal($curriculoids, SQL_PARAMS_NAMED, 'cur');
        $projetosporcurriculo = [];
        foreach (
            $DB->get_records_select(
                'local_gestaoacademica_curso_vinculo',
                "curriculoid $insqlc",
                $paramsc,
                'id ASC',
                'id, curriculoid, projetoid'
            ) as $vinculo
        ) {
            if ((int) $vinculo->projetoid > 0) {
                $projetosporcurriculo[(int) $vinculo->curriculoid][(int) $vinculo->projetoid] = (int) $vinculo->projetoid;
            }
        }
        $saida = [];
        foreach ($curriculosporunidade as $unidadeid => $curriculos) {
            $projetoids = [];
            foreach ($curriculos as $curriculoid) {
                foreach ($projetosporcurriculo[$curriculoid] ?? [] as $projetoid) {
                    $projetoids[$projetoid] = $projetoid;
                }
            }
            $saida[$unidadeid] = array_values($projetoids);
        }
        return $saida;
    }

    /**
     * Cursos do Moodle vinculados às unidades didáticas.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    public static function cursos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uni');
        $cursos = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curriculo_vinculo',
                'courseids',
                "unidadecurricularid $insql",
                $params
            ) as $json
        ) {
            $cursos = array_merge($cursos, comum::ids_array(json_decode((string) $json, true)));
        }
        return array_values(array_unique($cursos));
    }

    /**
     * Unidades didáticas em que o usuário tem papel de docente no curso do Moodle.
     *
     * A unidade chega ao curso pelo vínculo do currículo (`courseids`) e o papel
     * é conferido no contexto do curso (arquétipos `teacher` e `editingteacher`).
     * A designação diz quem é o docente da unidade no plugin; este teste diz quem
     * leciona no curso vinculado a ela — o diário de instrução exige os dois
     * (§11). Resolvido em lote, sem consulta por evento.
     *
     * @param int[] $unidadeids
     * @param int $userid
     * @return int[] ids das unidades em que o usuário é docente no curso
     */
    public static function unidades_com_papel_docente(array $unidadeids, int $userid): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids || $userid <= 0) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'uni');
        $cursosporunidade = [];
        $cursos = [];
        foreach (
            $DB->get_records_select(
                'local_gestaoacademica_curriculo_vinculo',
                "unidadecurricularid $insql",
                $params,
                'id ASC',
                'id, unidadecurricularid, courseids'
            ) as $vinculo
        ) {
            $unidadeid = (int) $vinculo->unidadecurricularid;
            foreach (comum::ids_array(json_decode((string) $vinculo->courseids, true)) as $cursoid) {
                $cursosporunidade[$unidadeid][$cursoid] = $cursoid;
                $cursos[$cursoid] = $cursoid;
            }
        }
        if (!$cursos) {
            return [];
        }
        // Os dois papéis de docente, pelo arquétipo: o nome do papel pode mudar na
        // instalação, o arquétipo não.
        $docenteids = [];
        foreach (['teacher', 'editingteacher'] as $arquetipo) {
            foreach (
                $DB->get_fieldset_select(
                    'role',
                    'id',
                    'archetype = :arquetipo',
                    ['arquetipo' => $arquetipo]
                ) as $roleid
            ) {
                $docenteids[(int) $roleid] = (int) $roleid;
            }
        }
        if (!$docenteids) {
            return [];
        }
        $cursosdocente = [];
        foreach (array_keys($cursos) as $cursoid) {
            $contexto = \context_course::instance((int) $cursoid, IGNORE_MISSING);
            if (!$contexto) {
                continue;
            }
            foreach ($docenteids as $roleid) {
                if (\user_has_role_assignment($userid, $roleid, $contexto->id)) {
                    $cursosdocente[$cursoid] = true;
                    break;
                }
            }
        }
        $saida = [];
        foreach ($cursosporunidade as $unidadeid => $unidadescursos) {
            if (array_intersect_key($unidadescursos, $cursosdocente)) {
                $saida[] = (int) $unidadeid;
            }
        }
        return $saida;
    }

    /**
     * Ids das turmas em que o usuário está (snapshot `_turma.userids`).
     *
     * @param int $userid
     * @return int[]
     */
    public static function turmas_do_usuario(int $userid): array {
        // Índice de participação (GA-11): antes esta leitura decodificava o
        // `userids` de todas as turmas a cada evento da tela.
        return \local_gestaoacademica\local\servicos\gestor::turmas_do_usuario($userid);
    }

    /**
     * Quantas listas de presença registram cada evento.
     *
     * @param int[] $eventoids
     * @return array<int, int> total de listas por evento
     */
    public static function listas_por_evento(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'evl');
        $sql = "SELECT eventoid, COUNT(DISTINCT listaid) AS total
                  FROM {" . self::TABELA_EVENTO . "}
                 WHERE eventoid $insql
              GROUP BY eventoid";
        $saida = [];
        foreach ($DB->get_records_sql($sql, $params) as $linha) {
            $saida[(int) $linha->eventoid] = (int) $linha->total;
        }
        return $saida;
    }

    /**
     * Projetos pedagógicos relacionados às unidades.
     *
     * @param int[] $unidadeids
     * @return array
     */
    public static function projetos_das_unidades(array $unidadeids): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        $curriculos = self::curriculos_das_unidades($ids);
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $projetoids = array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curso_vinculo',
            'projetoid',
            "curriculoid $insql",
            $params
        ));
        $projetoids = array_values(array_unique(array_filter($projetoids)));
        if (!$projetoids) {
            return [];
        }
        $projetos = $DB->get_records_list('local_gestaoacademica_projeto_pedagogico', 'id', $projetoids, 'title ASC', 'id, title');
        return array_values(array_map(static fn($projeto): array => [
            'id' => (int) $projeto->id,
            'name' => (string) $projeto->title,
            'title' => (string) $projeto->title,
        ], $projetos));
    }

    /**
     * Currículos em que as unidades aparecem.
     *
     * @param int[] $unidadeids
     * @return int[]
     */
    private static function curriculos_das_unidades(array $unidadeids): array {
        global $DB;
        if (!$unidadeids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($unidadeids, SQL_PARAMS_NAMED, 'uni');
        return array_values(array_unique(array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo',
            'curriculoid',
            "unidadecurricularid $insql",
            $params
        ))));
    }

    /**
     * Unidades didáticas do currículo do projeto pedagógico (reprogramação).
     *
     * O currículo é o do próprio projeto (`curriculoid`) e o dos vínculos de
     * curso que usam o projeto; as unidades são as vinculadas a esses
     * currículos. É a lista que a opção **Reprogramação** oferece e a mesma que
     * `salvar_lista()` usa para validar a unidade escolhida.
     *
     * @param int $projetoid
     * @return array<int, array{id: int, nome: string}>
     */
    public static function unidades_do_projeto(int $projetoid): array {
        global $DB;
        if ($projetoid <= 0) {
            return [];
        }
        $curriculos = array_map('intval', $DB->get_fieldset_select(
            'local_gestaoacademica_curso_vinculo',
            'curriculoid',
            'projetoid = :projetoid',
            ['projetoid' => $projetoid]
        ));
        $curriculos[] = (int) $DB->get_field(
            'local_gestaoacademica_projeto_pedagogico',
            'curriculoid',
            ['id' => $projetoid]
        );
        $curriculos = comum::ids_array($curriculos);
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $unidadeids = comum::ids_array($DB->get_fieldset_select(
            'local_gestaoacademica_curriculo_vinculo',
            'unidadecurricularid',
            "curriculoid $insql",
            $params
        ));
        if (!$unidadeids) {
            return [];
        }
        $unidades = $DB->get_records_list(
            'local_gestaoacademica_unidade_curricular',
            'id',
            $unidadeids,
            'title ASC',
            'id, title'
        );
        return array_values(array_map(static fn(\stdClass $unidade): array => [
            'id' => (int) $unidade->id,
            'nome' => (string) $unidade->title,
        ], $unidades));
    }

    /**
     * Estudantes inscritos no curso e na turma do projeto selecionado.
     *
     * @param int $cursoid curso do Moodle
     * @param int $projetoid
     * @param int[] $unidadeids
     * @return array
     */
    public static function estudantes_do_projeto(int $cursoid, int $projetoid, array $unidadeids): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $curriculos = self::curriculos_das_unidades(comum::ids_array($unidadeids));
        if (!$curriculos) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($curriculos, SQL_PARAMS_NAMED, 'cur');
        $params['projetoid'] = $projetoid;
        $turmaids = [];
        foreach (
            $DB->get_fieldset_select(
                'local_gestaoacademica_curso_vinculo',
                'turmaids',
                "projetoid = :projetoid AND curriculoid $insql",
                $params
            ) as $json
        ) {
            $turmaids = array_merge($turmaids, comum::ids_array(json_decode((string) $json, true)));
        }
        $turmaids = array_values(array_unique($turmaids));
        if (!$turmaids) {
            return [];
        }
        // Índice de participação (GA-11): a união das turmas do projeto sai de
        // uma consulta indexada, sem decodificar o JSON de cada turma.
        $permitidos = array_flip(
            \local_gestaoacademica\local\servicos\gestor::participantes_das_turmas($turmaids)
        );
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users(
            $contexto,
            '',
            0,
            'u.id, u.firstname, u.lastname, u.email, u.username',
            'u.lastname ASC, u.firstname ASC'
        );
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!isset($permitidos[(int) $usuario->id]) || !self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Docentes com designação de **docente** em vigor nas unidades didáticas.
     *
     * É a lista do dropdown do formulário: a lista de presença é assinada pelo
     * docente designado da unidade, não pelo discente. A vigência é a da
     * designação (início até o fim do dia do término) e a ocupação precisa ser
     * `Docente` — a mesma regra de `docencias::tem_ocupacao()`.
     *
     * @param int[] $unidadeids unidades didáticas dos eventos escolhidos
     * @param bool $somentevigentes só a designação em vigor (a lista da tela);
     *        falso aceita qualquer designação da unidade, para um evento antigo
     *        continuar válido depois do fim da vigência
     * @return array [{id, nome, username}]
     */
    public static function docentes_das_unidades(array $unidadeids, bool $somentevigentes = true): array {
        global $DB;
        $ids = comum::ids_array($unidadeids);
        if (!$ids) {
            return [];
        }
        $agora = time();
        $userids = [];
        foreach ($DB->get_records(docencias::TABELA, null, 'id ASC', 'id, userid, unidadeids, datainicio, datafim') as $registro) {
            if ($somentevigentes && !self::dentro_da_vigencia($registro, $agora)) {
                continue;
            }
            $unidades = comum::ids_array(json_decode((string) ($registro->unidadeids ?? ''), true));
            if (!array_intersect($unidades, $ids)) {
                continue;
            }
            $userid = (int) $registro->userid;
            if ($userid > 0 && docencias::tem_ocupacao($userid, docencias::OCUPACAO_DOCENTE, $agora)) {
                $userids[$userid] = $userid;
            }
        }
        if (!$userids) {
            return [];
        }
        $usuarios = $DB->get_records_list(
            'user',
            'id',
            array_values($userids),
            'lastname ASC, firstname ASC',
            'id, firstname, lastname, username, deleted'
        );
        $saida = [];
        foreach ($usuarios as $usuario) {
            if ((int) $usuario->deleted === 1) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Vigência da designação: início inclusivo e término até o fim do dia.
     *
     * Espelha `docencias::dentro_da_vigencia()` (privado lá); data de início
     * zerada conta como vigente desde sempre.
     *
     * @param \stdClass $registro
     * @param int $agora
     * @return bool
     */
    private static function dentro_da_vigencia(\stdClass $registro, int $agora): bool {
        $inicio = (int) ($registro->datainicio ?? 0);
        $fim = (int) ($registro->datafim ?? 0);
        if ($inicio > 0 && $agora < $inicio) {
            return false;
        }
        if ($fim > 0 && $agora >= $fim + DAYSECS) {
            return false;
        }
        return true;
    }

    /**
     * O usuário está em alguma das subturmas informadas?
     *
     * É a regra do estudante da subturma do evento: quem está nela monta a lista
     * de presença mesmo sem designação de docente (§11). `userids` é JSON.
     *
     * @param int $userid
     * @param int[] $subturmaids
     * @return bool
     */
    private static function usuario_em_subturmas(int $userid, array $subturmaids): bool {
        global $DB;
        $ids = comum::ids_array($subturmaids);
        if (!$ids) {
            return false;
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'subu');
        $registros = $DB->get_records_select(
            'local_gestaoacademica_subturma',
            "id $insql",
            $params,
            '',
            'id, userids'
        );
        foreach ($registros as $registro) {
            if (in_array($userid, comum::ids_array(json_decode((string) $registro->userids, true)), true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ids das subturmas em que o usuário é estudante, em lote.
     *
     * Também é o recorte do Cronograma de aprendizagem do discente
     * (`planos_aprendizagem::plano()`).
     *
     * @param int $userid
     * @return int[]
     */
    public static function subturmas_do_usuario(int $userid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records('local_gestaoacademica_subturma', null, '', 'id, userids') as $subturma) {
            if (in_array($userid, comum::ids_array(json_decode((string) $subturma->userids, true)), true)) {
                $saida[(int) $subturma->id] = (int) $subturma->id;
            }
        }
        return array_values($saida);
    }

    /**
     * Estudantes das subturmas herdadas pelos eventos e inscritos no curso.
     *
     * A subturma é a do **evento** (`_programacao_evento.subturmaids`), que o
     * docente mantém ou remove na programação; o curso é o do Moodle herdado
     * pela unidade didática. Só entra quem é inscrito com papel de estudante.
     *
     * @param int $cursoid curso do Moodle
     * @param int[] $subturmaids subturmas dos eventos
     * @return array
     */
    public static function estudantes_das_subturmas(int $cursoid, array $subturmaids): array {
        global $DB;
        $ids = comum::ids_array($subturmaids);
        if (!$ids) {
            return [];
        }
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'sub');
        $permitidos = [];
        foreach ($DB->get_records_select('local_gestaoacademica_subturma', "id $insql", $params, '', 'id, userids') as $subturma) {
            foreach (comum::ids_array(json_decode((string) $subturma->userids, true)) as $userid) {
                $permitidos[$userid] = $userid;
            }
        }
        if (!$permitidos) {
            return [];
        }
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users(
            $contexto,
            '',
            0,
            'u.id, u.firstname, u.lastname, u.email, u.username',
            'u.lastname ASC, u.firstname ASC'
        );
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!isset($permitidos[(int) $usuario->id]) || !self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Estudantes inscritos no curso (para escolher o primeiro responsável).
     *
     * @param int $cursoid
     * @return array
     */
    public static function pode_ver_estudantes(int $userid): bool {
        if (\local_gestaoacademica\local\capabilities::can_view()) {
            return true;
        }
        if ($userid <= 0) {
            return false;
        }
        // A lista carrega nome, e-mail e username dos inscritos: o id do curso
        // sozinho não autoriza (GA-03). Só pede quem participa do meio acadêmico
        // da unidade — docente designado, discente de turma ou de subturma.
        return (bool) docencias::unidades_em_vigor($userid)
            || (bool) self::turmas_do_usuario($userid)
            || (bool) self::subturmas_do_usuario($userid);
    }

    /**
     * Estudantes inscritos no curso do Moodle.
     *
     * @param int $cursoid id do curso
     * @return array
     */
    public static function estudantes_do_curso(int $cursoid): array {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $cursoid], 'id', MUST_EXIST);
        $contexto = \context_course::instance((int) $curso->id);
        $inscritos = \get_enrolled_users(
            $contexto,
            '',
            0,
            'u.id, u.firstname, u.lastname, u.email, u.username',
            'u.lastname ASC, u.firstname ASC'
        );
        $saida = [];
        foreach ($inscritos as $usuario) {
            if (!self::eh_estudante((int) $usuario->id, $contexto)) {
                continue;
            }
            $saida[] = [
                'id' => (int) $usuario->id,
                'nome' => fullname($usuario),
                'email' => (string) $usuario->email,
                'username' => (string) $usuario->username,
            ];
        }
        return $saida;
    }

    /**
     * Confere se o usuário tem o papel de estudante no curso.
     *
     * @param int $userid
     * @param \context_course $contexto
     * @return bool
     */
    private static function eh_estudante(int $userid, \context_course $contexto): bool {
        global $DB;
        $roleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        return $roleid > 0 && user_has_role_assignment($userid, $roleid, $contexto->id);
    }

    /**
     * Salva a lista, as presenças, os eventos e encaminha o fluxo.
     *
     * A lista de presença **não tem nome**: o Título (`Lista_de_presença_` + 4
     * números) é o rótulo do registro. Como `_enquete.name` é NOT NULL e compartilhada com a
     * enquete, o informe e o aviso, a lista grava o próprio código nela.
     *
     * @param array $dados tipoid, projetoid, responsavelid,
     *                     observacoes, eventos (ids), alunos ({userid, presenca})
     * @param int $userid docente que está criando
     * @return int id do registro em `_enquete`
     */
    /**
     * Trava os eventos da lista até o fim da requisição (uma lista por evento).
     *
     * @param int[] $eventoids
     */
    private static function travar_eventos(array $eventoids): void {
        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $ids = $eventoids;
        sort($ids);
        foreach ($ids as $id) {
            $trava = $fabrica->get_lock('lista_evento_' . (int) $id, 10);
            if (!$trava) {
                throw new \moodle_exception('erro_lista_presenca_evento_ocupado', 'local_gestaoacademica');
            }
            \core_shutdown_manager::register_function(static function () use ($trava): void {
                $trava->release();
            });
        }
    }

    public static function salvar_lista(array $dados, int $userid): int {
        global $DB;
        // Edição (só a gestão, conferido na API): regrava o snapshot — Título,
        // eventos, presenças, motivos, observações e as declarações — sem recopiar
        // o fluxo. Modalidade, fluxo, check-list e docente designado ficam como na
        // criação (o docente é dono de uma etapa); a subturma e o prazo, conferidos
        // na criação, não são exigidos de quem corrige.
        $enqueteid = (int) ($dados['id'] ?? 0);
        $editando = $enqueteid > 0;
        $listaexistente = null;
        if ($editando) {
            $listaexistente = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
            if (!$listaexistente || !$DB->record_exists(enquetes::TABELA_ENQUETE,
                    ['id' => $enqueteid, 'modalidade' => self::MODALIDADE])) {
                throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
            }
        }
        // A **modalidade de lista de presença** escolhida define a modalidade de fluxo
        // e a check-list (como o diário de rotina, §11): o tipo do cliente é ignorado.
        // Sem modalidade — o CSV, que traz `tipocodigo` — o tipo vem do payload, sem
        // check-list.
        $modalidadeid = $editando ? 0 : (int) ($dados['modalidadeid'] ?? 0);
        $checklistid = 0;
        if ($editando) {
            $tipoid = (int) $listaexistente->tipoid;
        } else if ($modalidadeid > 0) {
            $modalidade = $DB->get_record(lista_modalidades::TABELA_MODALIDADE, ['id' => $modalidadeid]);
            if (!$modalidade || !empty($modalidade->arquivado)) {
                throw new \moodle_exception('erro_modalidade_lista_invalida', 'local_gestaoacademica');
            }
            // A lista recortada na tela não protege o payload: revalida o perfil.
            if (!comum::perfil_alcanca(comum::perfis_gravados($modalidade->perfis ?? ''), $userid)) {
                throw new \moodle_exception('erro_modalidade_lista_fora_do_perfil', 'local_gestaoacademica');
            }
            $tipoid = (int) $modalidade->tipoid;
            $checklistid = lista_modalidades::checklist_da_modalidade($modalidadeid);
        } else {
            $tipoid = (int) ($dados['tipoid'] ?? 0);
        }
        if ($tipoid <= 0) {
            throw new \moodle_exception('erro_lista_presenca_tipo_obrigatorio', 'local_gestaoacademica');
        }
        // Na edição o fluxo já foi copiado: a modalidade de fluxo não é revalidada.
        if (!$editando && !enquetes::tipo_atende($tipoid, self::MODALIDADE)) {
            throw new \moodle_exception('erro_lista_presenca_tipo_invalido', 'local_gestaoacademica');
        }
        // "Fora do fluxo" (§11) é só do formulário: aqui o fluxo é sempre o normal.
        $acompanhamento = $editando ? null : tarefas::acompanhamento($tipoid, self::MODALIDADE, $dados, $userid);
        // O tempo limite vem da agenda do primeiro evento (abaixo) e a lista grava
        // o snapshot na gravação.
        $tempolimite = self::TEMPO_LIMITE;
        // Quem monta a lista é o **discente da subturma** de cada evento, dentro do
        // tempo limite da agenda do evento. Duas declarações ampliam a regra e
        // podem vir juntas:
        // - `Acesso irregular`: o evento entra **fora do prazo** — fica gravado na
        // lista, para o relatório mostrar que a janela foi ampliada;
        // - `Presença de turma`: quem cria a lista **não é da subturma** do evento
        // (qualquer usuário com acesso ao serviço) — também fica gravado.
        // Fora da subturma e fora do prazo exige as duas.
        $acessoirregular = (int) ($dados['acessoirregular'] ?? 0) ? 1 : 0;
        $presencadeturma = (int) ($dados['presencadeturma'] ?? 0) ? 1 : 0;
        // `Reprogramação`: o evento escolhido continua sendo o da programação (e a
        // permissão de montar a lista é conferida nele), mas a presença, os
        // docentes designados e o docente escolhido passam a ser da unidade
        // didática escolhida no currículo do projeto herdado.
        $reprogramacao = (int) ($dados['reprogramacao'] ?? 0) ? 1 : 0;
        $unidadereprogramadaid = $reprogramacao ? (int) ($dados['unidadereprogramadaid'] ?? 0) : 0;
        $eventoids = comum::ids_array($dados['eventos'] ?? []);
        if (!$eventoids) {
            throw new \moodle_exception('erro_lista_presenca_eventos', 'local_gestaoacademica');
        }
        $eventos = self::carregar_eventos($eventoids);
        if (count($eventos) !== count($eventoids)) {
            throw new \moodle_exception('erro_lista_presenca_evento_invalido', 'local_gestaoacademica');
        }
        // **Uma lista de presença por evento**: outro registro que já cite algum dos
        // eventos recusa a gravação (na edição, a própria lista não conta). A trava por
        // evento fica até o fim da requisição (o commit vem depois), para duas listas
        // simultâneas do mesmo evento não passarem juntas pela conferência.
        self::travar_eventos($eventoids);
        [$insqlunica, $paramsunica] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'unico');
        $paramsunica['propria'] = $editando ? (int) $listaexistente->id : 0;
        if ($DB->record_exists_sql("SELECT 1
                                      FROM {" . self::TABELA_EVENTO . "} le
                                      JOIN {" . self::TABELA_LISTA . "} l ON l.id = le.listaid
                                     WHERE le.eventoid $insqlunica AND l.id <> :propria", $paramsunica)) {
            throw new \moodle_exception('erro_lista_presenca_evento_com_lista', 'local_gestaoacademica');
        }
        // Vários eventos (de agendas diferentes) formam **um** encontro: mesmo dia,
        // mesmo início e término e ao menos uma unidade didática em comum. A
        // lista recebe os discentes das subturmas de todos eles.
        $encontro = null;
        $unidadescomuns = null;
        foreach ($eventos as $evento) {
            $chaveencontro = date('Y-m-d', (int) $evento->data) . '|' . $evento->starttime . '|' . $evento->endtime;
            $unidadesdoevento = comum::ids_array(json_decode((string) $evento->unidadeids, true));
            $unidadescomuns = $unidadescomuns === null
                ? $unidadesdoevento
                : array_values(array_intersect($unidadescomuns, $unidadesdoevento));
            if (($encontro !== null && $encontro !== $chaveencontro) || !$unidadescomuns) {
                throw new \moodle_exception('erro_lista_presenca_eventos_incompativeis', 'local_gestaoacademica');
            }
            $encontro = $chaveencontro;
        }
        $unidades = [];
        $cursoscomuns = null;
        $primeiro = null;
        $permitidasporevento = [];
        foreach ($eventos as $evento) {
            // A presença é da unidade didática comum aos eventos do encontro.
            $unidadesevento = $unidadescomuns;
            // Discente da subturma do evento (§11) ou, fora dela, com "Presença de
            // turma" declarada. A designação de docente não é critério — o
            // docente designado é quem **recebe** a lista.
            if (
                !$editando && !$presencadeturma
                    && !self::usuario_em_subturmas($userid, comum::ids_array($evento->subturmaids ?? []))
            ) {
                throw new \moodle_exception('erro_lista_presenca_sem_docencia', 'local_gestaoacademica');
            }
            // Cada evento entra dentro da janela da sua agenda — do início dele até
            // o tempo limite; antes de começar também é fora do prazo. Fora dela,
            // só com "Acesso irregular" declarado.
            $inicioevento = (int) $evento->data + self::segundos_do_horario((string) $evento->starttime);
            if (!$editando && !$acessoirregular && !self::dentro_do_prazo($evento, time())) {
                throw new \moodle_exception('erro_lista_presenca_fora_do_prazo', 'local_gestaoacademica');
            }
            $permitidas = $unidadesevento;
            $permitidasporevento[(int) $evento->id] = $permitidas;
            $unidades = array_merge($unidades, $permitidas);
            $cursos = self::cursos_das_unidades($permitidas);
            if (!$cursos) {
                throw new \moodle_exception('erro_lista_presenca_sem_curso', 'local_gestaoacademica');
            }
            $cursoscomuns = $cursoscomuns === null ? $cursos : array_values(array_intersect($cursoscomuns, $cursos));
            if ($primeiro === null || $inicioevento < $primeiro) {
                $primeiro = $inicioevento;
                // O snapshot da lista guarda o tempo da agenda do primeiro evento.
                $tempolimite = self::tempo_limite_da_agenda($evento->tempolimite ?? 0);
            }
        }
        $unidades = array_values(array_unique($unidades));
        if (!$cursoscomuns) {
            throw new \moodle_exception('erro_lista_presenca_cursos_diferentes', 'local_gestaoacademica');
        }
        $cursoid = (int) reset($cursoscomuns);
        $projetoid = (int) ($dados['projetoid'] ?? 0);
        $projetos = array_column(self::projetos_das_unidades($unidades), 'id');
        if ($projetoid <= 0 || !in_array($projetoid, $projetos, true)) {
            throw new \moodle_exception('erro_lista_presenca_projeto_invalido', 'local_gestaoacademica');
        }
        // Unidade da reprogramação: precisa ser do currículo do projeto herdado.
        // Daqui em diante ela é a unidade da lista (docentes e snapshot dos eventos).
        $unidadesregistro = $unidades;
        if ($reprogramacao) {
            $doprojeto = array_column(self::unidades_do_projeto($projetoid), 'id');
            if ($unidadereprogramadaid <= 0 || !in_array($unidadereprogramadaid, $doprojeto, true)) {
                throw new \moodle_exception('erro_lista_presenca_reprogramacao_unidade', 'local_gestaoacademica');
            }
            $unidadesregistro = [$unidadereprogramadaid];
        }
        // Discentes: as **subturmas herdadas pelos eventos**, filtradas pelos
        // inscritos no curso do Moodle da unidade didática. Evento sem subturma
        // cai na turma do projeto, para a lista não ficar vazia.
        $subturmaids = [];
        foreach ($eventos as $evento) {
            foreach (comum::ids_array($evento->subturmaids ?? []) as $subturmaid) {
                $subturmaids[$subturmaid] = $subturmaid;
            }
        }
        $subturmaids = array_values($subturmaids);
        $estudantes = $subturmaids
            ? self::estudantes_das_subturmas($cursoid, $subturmaids)
            : self::estudantes_do_projeto($cursoid, $projetoid, $unidades);
        if (!$estudantes) {
            throw new \moodle_exception('erro_lista_presenca_sem_estudantes', 'local_gestaoacademica');
        }
        $porid = [];
        foreach ($estudantes as $estudante) {
            $porid[$estudante['id']] = $estudante;
        }
        $alunos = is_array($dados['alunos'] ?? null) ? $dados['alunos'] : [];
        $presencas = [];
        $motivos = [];
        $observacoesalunos = [];
        $legendasvalidas = array_column(self::legendas_motivo(), 'id');
        foreach ($alunos as $aluno) {
            $alunoid = (int) ($aluno['userid'] ?? 0);
            $presenca = strtoupper((string) ($aluno['presenca'] ?? ''));
            if (!isset($porid[$alunoid]) || !in_array($presenca, [self::PRESENTE, self::AUSENTE], true)) {
                throw new \moodle_exception('erro_lista_presenca_presenca_invalida', 'local_gestaoacademica');
            }
            $presencas[$alunoid] = $presenca;
            // Motivo da ausência: escolhido já na criação e gravado aqui. O
            // docente que recebe a lista não altera a marcação nem o motivo.
            $motivo = (int) ($aluno['motivolegendaid'] ?? 0);
            if ($motivo > 0) {
                if (!in_array($motivo, $legendasvalidas, true)) {
                    throw new \moodle_exception('erro_lista_presenca_motivo_invalido', 'local_gestaoacademica');
                }
                $motivos[$alunoid] = $motivo;
            }
            // Observação do discente: opcional, texto livre de uma linha.
            $observacao = trim(clean_param((string) ($aluno['observacao'] ?? ''), PARAM_TEXT));
            if (\core_text::strlen($observacao) > self::MAX_OBSERVACAO_ALUNO) {
                throw new \moodle_exception('erro_lista_presenca_observacao_aluno', 'local_gestaoacademica');
            }
            if ($observacao !== '') {
                $observacoesalunos[$alunoid] = $observacao;
            }
        }
        foreach (array_keys($porid) as $alunoid) {
            if (!isset($presencas[$alunoid])) {
                throw new \moodle_exception('erro_lista_presenca_presenca_incompleta', 'local_gestaoacademica');
            }
        }
        // Docente designado para a unidade didática: é ele que recebe a lista,
        // registra o parecer (ou não) e encaminha para a primeira tarefa do fluxo.
        $docenteid = $editando ? (int) $listaexistente->docenteid : (int) ($dados['docenteid'] ?? 0);
        $docenteausente = $editando
            ? (int) $listaexistente->docenteausente
            : ((int) ($dados['docenteausente'] ?? 0) ? 1 : 0);
        if ($editando) {
            // O docente designado é dono da etapa 1 do fluxo: a edição o preserva.
            $docenteid = (int) $listaexistente->docenteid;
        } else if ($docenteid > 0) {
            $docentes = array_column(self::docentes_das_unidades($unidadesregistro), 'id');
            if (!in_array($docenteid, $docentes, true)) {
                throw new \moodle_exception('erro_lista_presenca_docente', 'local_gestaoacademica');
            }
        } else if ($docenteausente === 0) {
            throw new \moodle_exception('erro_lista_presenca_docente', 'local_gestaoacademica');
        }

        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        try {
            // O Título é o rótulo da lista e continua editável no modal de
            // confirmação (§6). Vazio, o servidor monta o automático:
            // `<sigla do projeto>_<sigla da unidade>_<data do evento>_<evento>_` + 4 números.
            $codigo = trim((string) ($dados['title'] ?? ''));
            if ($codigo === '' && $editando) {
                // Edição sem Título: preserva o gravado (§6).
                $codigo = (string) $DB->get_field(enquetes::TABELA_ENQUETE, 'title', ['id' => $enqueteid], MUST_EXIST);
            }
            if ($codigo === '') {
                $codigo = self::proximo_titulo(
                    $projetoid,
                    array_map(static fn($evento): int => (int) $evento->id, $eventos),
                    $unidadereprogramadaid
                );
            }
            if ($editando) {
                comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo, $enqueteid);
                $DB->update_record(enquetes::TABELA_ENQUETE, (object) [
                    'id' => $enqueteid,
                    'title' => $codigo,
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
                $listaid = (int) $listaexistente->id;
                $DB->update_record(self::TABELA_LISTA, (object) [
                    'id' => $listaid,
                    'tempolimite' => $tempolimite,
                    'projetoid' => $projetoid,
                    'cursoid' => $cursoid,
                    'acessoirregular' => $acessoirregular,
                    'presencadeturma' => $presencadeturma,
                    'reprogramacao' => $reprogramacao,
                    'unidadereprogramadaid' => $unidadereprogramadaid,
                    'observacoes' => (string) ($dados['observacoes'] ?? ''),
                    'timemodified' => $agora,
                    'usermodified' => $userid,
                ]);
                // A retificação de presença (Relatório por discente) fica com o
                // discente quando a marcação não muda na edição.
                $retificacoes = [];
                foreach ($DB->get_records(self::TABELA_ALUNO, ['listaid' => $listaid], '',
                        'id, userid, presenca, retificada, presencaoriginal, timecreated') as $antigo) {
                    $retificacoes[(int) $antigo->userid] = $antigo;
                }
                $DB->delete_records(self::TABELA_EVENTO, ['listaid' => $listaid]);
                $DB->delete_records(self::TABELA_ALUNO, ['listaid' => $listaid]);
                self::gravar_snapshot($listaid, $eventos, $reprogramacao, $unidadesregistro,
                    $permitidasporevento, $presencas, $motivos, $observacoesalunos, $userid, $agora, $retificacoes);
                $transacao->allow_commit();
                return $enqueteid;
            }
            comum::garantir_codigo_unico(enquetes::TABELA_ENQUETE, $codigo);
            // Check-list da modalidade: snapshot com `cumprido: false`, marcado pelo
            // analista na Análise (o mesmo das demais modalidades, §11).
            $itenschecklist = $checklistid > 0
                ? tarefas::normalizar_checklist(informes::itens_da_modalidade($checklistid))
                : [];
            $enquete = (object) [
                'title' => $codigo,
                'tipoid' => $tipoid,
                'modalidadeid' => $modalidadeid,
                'informemodalidadeid' => $checklistid,
                'checklist' => json_encode($itenschecklist, JSON_UNESCAPED_UNICODE),
                'groupids' => '[]',
                'datainicio' => 0,
                'datafim' => 0,
                'anonima' => 0,
                'modalidade' => self::MODALIDADE,
                'arquivadaem' => 0,
                'arquivadapor' => 0,
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            $enqueteid = (int) $DB->insert_record(enquetes::TABELA_ENQUETE, $enquete);

            $listaid = (int) $DB->insert_record(self::TABELA_LISTA, (object) [
                'enqueteid' => $enqueteid,
                'tipoid' => $tipoid,
                'tempolimite' => $tempolimite,
                'projetoid' => $projetoid,
                'cursoid' => $cursoid,
                'acessoirregular' => $acessoirregular,
                'presencadeturma' => $presencadeturma,
                'reprogramacao' => $reprogramacao,
                'unidadereprogramadaid' => $unidadereprogramadaid,
                'docenteid' => $docenteid,
                'docenteausente' => $docenteausente,
                'encaminhadorid' => $userid,
                'observacoes' => (string) ($dados['observacoes'] ?? ''),
                'timecreated' => $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);

            self::gravar_snapshot($listaid, $eventos, $reprogramacao, $unidadesregistro,
                $permitidasporevento, $presencas, $motivos, $observacoesalunos, $userid, $agora);

            tarefas::copiar_para_enquete($tipoid, $enqueteid, $userid);
            // O docente escolhido ganha uma tarefa **nova**, a primeira do fluxo
            // (registrar o parecer e encaminhar). Com `docente ausente` a lista
            // vai direto para a primeira tarefa da fila do tipo.
            if ($docenteausente === 0) {
                self::abrir_tarefa_docente($enqueteid, $docenteid, $userid, $agora);
            }
            caixas::entregar_etapa_inicial($enqueteid, $userid);
            tarefas::aplicar_acompanhamento($enqueteid, $acompanhamento, $userid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
        return $enqueteid;
    }

    /**
     * Grava os eventos e as presenças da lista (criação e edição).
     *
     * @param int $listaid
     * @param array $eventos eventos da programação carregados
     * @param int $reprogramacao 1 = o snapshot leva a unidade da reprogramação
     * @param int[] $unidadesregistro unidade(s) da lista
     * @param array $permitidasporevento evento => unidades do encontro
     * @param array $presencas userid => P/A
     * @param array $motivos userid => legenda do motivo
     * @param array $observacoesalunos userid => observação
     * @param int $userid
     * @param int $agora
     * @param array $retificacoes userid => linha anterior (edição): preserva a retificação
     */
    private static function gravar_snapshot(int $listaid, array $eventos, int $reprogramacao, array $unidadesregistro,
            array $permitidasporevento, array $presencas, array $motivos, array $observacoesalunos, int $userid,
            int $agora, array $retificacoes = []): void {
        global $DB;
        $ordem = 0;
        foreach ($eventos as $evento) {
            // Com reprogramação, o snapshot do evento leva a unidade escolhida:
            // é dele que frequência, diagnóstico e histórico leem a presença.
            $permitidas = $reprogramacao
                ? $unidadesregistro
                : ($permitidasporevento[(int) $evento->id] ?? []);
            $DB->insert_record(self::TABELA_EVENTO, (object) [
                'listaid' => $listaid,
                'eventoid' => (int) $evento->id,
                'data' => (int) $evento->data,
                'name' => (string) $evento->name,
                'starttime' => (string) $evento->starttime,
                'endtime' => (string) $evento->endtime,
                'unidadeids' => json_encode($permitidas),
                'courseids' => json_encode(self::cursos_das_unidades($permitidas)),
                'sortorder' => $ordem++,
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
        }
        foreach ($presencas as $alunoid => $presenca) {
            $antigo = $retificacoes[$alunoid] ?? null;
            $mantem = $antigo && (string) $antigo->presenca === $presenca;
            $DB->insert_record(self::TABELA_ALUNO, (object) [
                'listaid' => $listaid,
                'userid' => $alunoid,
                'presenca' => $presenca,
                'motivolegendaid' => (int) ($motivos[$alunoid] ?? 0),
                'observacao' => $observacoesalunos[$alunoid] ?? null,
                'retificada' => $mantem ? (int) ($antigo->retificada ?? 0) : 0,
                'presencaoriginal' => $mantem ? ($antigo->presencaoriginal ?? null) : null,
                'timecreated' => $antigo ? (int) $antigo->timecreated : $agora,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        }
    }

    /**
     * Abre a tarefa do docente designado como a primeira do fluxo.
     *
     * A tarefa é nova e independente da fila do tipo: as etapas copiadas do
     * tipo descem uma posição e a ordem 1 passa a ser do docente escolhido, que
     * registra o parecer (opcional) e encaminha em `concluir_docente()`. O tipo
     * não é alterado — cada lista nova recebe a sua própria primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $docenteid docente designado escolhido na lista
     * @param int $userid usuário que montou a lista
     * @param int $agora
     */
    private static function abrir_tarefa_docente(int $enqueteid, int $docenteid, int $userid, int $agora): void {
        global $DB;
        // O índice `enquete_ordem` é único: desloca de baixo para cima, senão a
        // etapa de ordem N+1 ainda ocuparia a posição da ordem N.
        $etapas = $DB->get_records(tarefas::TABELA_ETAPA, ['enqueteid' => $enqueteid], 'ordem DESC');
        foreach ($etapas as $etapa) {
            $DB->update_record(tarefas::TABELA_ETAPA, (object) [
                'id' => (int) $etapa->id,
                'ordem' => (int) $etapa->ordem + 1,
                'timemodified' => $agora,
                'usermodified' => $userid,
            ]);
        }
        $DB->insert_record(tarefas::TABELA_ETAPA, (object) [
            'enqueteid' => $enqueteid,
            'ordem' => 1,
            'tipo' => tarefas::ANALISE,
            'userid' => $docenteid,
            'situacao' => tarefas::PENDENTE,
            'timecreated' => $agora,
            'timeconcluida' => 0,
            'timemodified' => $agora,
            'usermodified' => $userid,
        ]);
    }

    /**
     * Carrega os eventos da programação pelos ids, com o dia e a agenda.
     *
     * @param int[] $eventoids
     * @return array
     */
    private static function carregar_eventos(array $eventoids): array {
        global $DB;
        if (!$eventoids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($eventoids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT ev.id, ev.name, ev.starttime, ev.endtime, ev.unidadeids, ev.projetoid,
                       ev.subturmaids, d.data, p.agendaid, a.tempolimite
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                  JOIN {" . programacao::TABELA_PROGRAMACAO . "} p ON p.id = d.programacaoid
                  JOIN {" . programacao::TABELA_AGENDA . "} a ON a.id = p.agendaid
                 WHERE ev.id $insql";
        // O evento já tem `name`; `com_nomes()` derivaria de `title`, que não existe
        // aqui e apagaria o nome no snapshot da lista.
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Segundos de um horário HH:MM.
     *
     * @param string $horario
     * @return int
     */
    private static function segundos_do_horario(string $horario): int {
        $partes = explode(':', $horario);
        return (int) ($partes[0] ?? 0) * HOURSECS + (int) ($partes[1] ?? 0) * MINSECS;
    }

    /**
     * Dados da lista para o responsável pela primeira tarefa.
     *
     * @param int $enqueteid
     * @param int $userid
     * @return array
     */
    public static function obter_para_caixa(int $enqueteid, int $userid): array {
        global $DB;
        $lista = self::detalhar_lista($enqueteid);
        if (!$DB->record_exists(caixas::TABELA_CAIXA, ['enqueteid' => $enqueteid, 'userid' => $userid])) {
            throw new \moodle_exception('erro_enquete_nao_disponivel', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(
            tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1],
            '*',
            MUST_EXIST
        );
        $atual = tarefas::etapa_atual($enqueteid);
        $pode = (int) $primeira->userid === $userid
            && $atual && (int) $atual->ordem === 1
            && (string) $primeira->situacao === tarefas::PENDENTE;
        // O docente dono da etapa 1 só **assina**: a marcação P/A e os motivos
        // já vieram prontos da criação e não são alterados por ele.
        $lista['pode_parecer'] = $pode;
        // Parecer salvo antes de encaminhar (`parecer_salvar`): o modal de ciência o
        // traz de volta para reedição; ao encaminhar, `concluir_etapa()` o usa.
        $salvo = $pode ? $DB->get_record('local_gestaoacademica_parecer', [
            'enqueteid' => $enqueteid,
            'userid' => $userid,
            'etapaid' => (int) $primeira->id,
        ], 'parecer, timemodified') : null;
        $lista['parecer_atual'] = $salvo
            ? ['parecer' => (string) $salvo->parecer, 'timemodified' => (int) $salvo->timemodified]
            : null;
        $lista['pode_motivos'] = false;
        $lista['primeiro_responsavel'] = (int) $primeira->userid;
        $lista['legendas'] = self::legendas_motivo();
        return $lista;
    }

    /**
     * Docente designado registra o parecer (opcional) e encaminha a lista.
     *
     * O docente **não altera** a marcação P/A nem os motivos de ausência: eles
     * foram definidos na criação. Aqui ele só assina — o parecer, quando escrito,
     * fica na etapa dele (`_parecer.etapaid`) e a conclusão entrega a lista ao
     * responsável pela primeira tarefa da fila do tipo.
     *
     * @param int $enqueteid
     * @param int $userid docente dono da etapa 1
     * @param string $parecer parecer opcional
     * @return array resultado de caixas::concluir_etapa
     */
    public static function concluir_docente(int $enqueteid, int $userid, string $parecer = ''): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $primeira = $DB->get_record(
            tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1],
            '*',
            MUST_EXIST
        );
        $atual = tarefas::etapa_atual($enqueteid);
        if (
            (int) $primeira->userid !== $userid || !$atual || (int) $atual->ordem !== 1
                || (string) $primeira->situacao !== tarefas::PENDENTE
        ) {
            throw new \moodle_exception('erro_lista_presenca_motivos_etapa', 'local_gestaoacademica');
        }
        // `concluir_etapa` já grava o parecer da etapa (quando houver) e devolve o
        // mapa do fluxo com a assinatura de quem encaminhou.
        return caixas::concluir_etapa($enqueteid, $userid, trim($parecer));
    }

    /**
     * Resultado da lista para Análise, Arquivo e detalhe somente leitura.
     *
     * @param int $enqueteid
     * @return array
     */
    public static function resultado(int $enqueteid): array {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            return ['lista' => null, 'eventos' => [], 'alunos' => []];
        }
        $detalhe = self::detalhar_lista($enqueteid);
        return [
            'lista' => [
                'tempo_limite' => (int) $detalhe['tempolimite'],
                'projetonome' => $detalhe['projetonome'],
                'projetocode' => $detalhe['projetocode'],
                'cursonome' => $detalhe['cursonome'],
                'observacoes' => $detalhe['observacoes'],
                // Docente que assina a lista e quem a encaminhou primeiro.
                'responsavelid' => (int) ($detalhe['responsavelid'] ?? 0),
                'responsavelnome' => (string) ($detalhe['responsavelnome'] ?? ''),
                'docenteid' => (int) ($detalhe['docenteid'] ?? 0),
                'docentenome' => (string) ($detalhe['docentenome'] ?? ''),
                'docenteausente' => (int) ($detalhe['docenteausente'] ?? 0),
                'acessoirregular' => (int) ($detalhe['acessoirregular'] ?? 0),
                'presencadeturma' => (int) ($detalhe['presencadeturma'] ?? 0),
                'reprogramacao' => (int) ($detalhe['reprogramacao'] ?? 0),
                'unidadereprogramadanome' => (string) ($detalhe['unidadereprogramadanome'] ?? ''),
                'encaminhadorid' => (int) ($detalhe['encaminhadorid'] ?? 0),
                'encaminhadornome' => (string) ($detalhe['encaminhadornome'] ?? ''),
                'turmas' => $detalhe['turmas'] ?? [],
                'subturmas' => $detalhe['subturmas'] ?? [],
                // Assinatura da lista: docente, parecer e data, para o relatório e
                // a impressão/PDF mostrarem quem assinou.
                'assinatura' => self::assinatura($enqueteid, $detalhe),
            ],
            'eventos' => $detalhe['eventos'],
            'alunos' => $detalhe['alunos'],
        ];
    }

    /**
     * Assinatura da lista: o docente designado, o parecer da etapa 1 e a data da
     * conclusão dessa etapa (AGENTS.md §11).
     *
     * Sem a etapa do docente (lista com `docenteausente` ou anterior a ela), o
     * parecer e a data saem vazios — o relatório mostra o que existe gravado, sem
     * inventar assinatura.
     *
     * @param int $enqueteid
     * @param array $detalhe retorno de `detalhar_lista()`
     * @return array
     */
    private static function assinatura(int $enqueteid, array $detalhe): array {
        global $DB;
        $etapa = $DB->get_record(
            tarefas::TABELA_ETAPA,
            ['enqueteid' => $enqueteid, 'ordem' => 1],
            'id, userid, situacao, timeconcluida'
        );
        $parecer = $etapa ? $DB->get_record(
            'local_gestaoacademica_parecer',
            ['enqueteid' => $enqueteid, 'etapaid' => (int) $etapa->id],
            'parecer, timemodified'
        ) : null;
        return [
            'docenteid' => (int) ($detalhe['docenteid'] ?? 0),
            'docentenome' => (string) ($detalhe['docentenome'] ?? ''),
            'docenteausente' => (int) ($detalhe['docenteausente'] ?? 0),
            'acessoirregular' => (int) ($detalhe['acessoirregular'] ?? 0),
            'encaminhadorid' => (int) ($detalhe['encaminhadorid'] ?? 0),
            'encaminhadornome' => (string) ($detalhe['encaminhadornome'] ?? ''),
            'parecer' => $parecer ? (string) $parecer->parecer : '',
            // A assinatura é a conclusão da etapa do docente: pendente, não há data.
            'data' => $etapa && (string) $etapa->situacao === 'concluida'
                ? (int) $etapa->timeconcluida : 0,
        ];
    }

    /**
     * Exclui a lista com eventos, alunos e o rastro do fluxo.
     *
     * @param int $enqueteid
     */
    public static function excluir_lista(int $enqueteid): void {
        global $DB;
        $lista = $DB->get_record(self::TABELA_LISTA, ['enqueteid' => $enqueteid]);
        if (!$lista) {
            throw new \moodle_exception('erro_lista_presenca_invalida', 'local_gestaoacademica');
        }
        $transacao = $DB->start_delegated_transaction();
        try {
            $DB->delete_records(self::TABELA_ALUNO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_EVENTO, ['listaid' => (int) $lista->id]);
            $DB->delete_records(self::TABELA_LISTA, ['id' => (int) $lista->id]);
            enquetes::excluir('enquete', $enqueteid);
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }
    }

    /**
     * Reprogramações registradas em eventos da programação, em lote.
     *
     * Para cada evento, as listas de presença com **Reprogramação** que o
     * incluem e a unidade didática escolhida nelas. A programação, o diário e os
     * relatórios mostram essa informação no evento (§16).
     *
     * @param int[] $eventoids
     * @return array eventoid => [{unidadeid, unidade, listaid, lista}]
     */
    public static function reprogramacoes_por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        // Fonte única: a lista que registrou a reprogramação. A informação não é
        // copiada para o evento da programação — excluir a lista a retira daqui.
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'evr');
        $sql = "SELECT le.id, le.eventoid, l.enqueteid, l.unidadereprogramadaid, e.title, u.title AS unidade
                  FROM {" . self::TABELA_EVENTO . "} le
                  JOIN {" . self::TABELA_LISTA . "} l ON l.id = le.listaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
             LEFT JOIN {local_gestaoacademica_unidade_curricular} u ON u.id = l.unidadereprogramadaid
                 WHERE le.eventoid $insql AND l.reprogramacao = 1
              ORDER BY e.title ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'unidadeid' => (int) $registro->unidadereprogramadaid,
                'unidade' => (string) ($registro->unidade ?? ''),
                'listaid' => (int) $registro->enqueteid,
                'lista' => (string) $registro->title,
            ];
        }
        $registros->close();
        return $saida;
    }

    /**
     * Listas vinculadas a eventos, para sinalizar o vínculo na programação.
     *
     * @param int[] $eventoids
     * @return array eventoid => [{id, name, title}]
     */
    public static function por_eventos(array $eventoids): array {
        global $DB;
        $ids = comum::ids_array($eventoids);
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ev');
        $sql = "SELECT le.eventoid, l.enqueteid, e.title
                  FROM {" . self::TABELA_EVENTO . "} le
                  JOIN {" . self::TABELA_LISTA . "} l ON l.id = le.listaid
                  JOIN {" . enquetes::TABELA_ENQUETE . "} e ON e.id = l.enqueteid
                 WHERE le.eventoid $insql
              ORDER BY e.title ASC";
        $saida = [];
        $registros = $DB->get_recordset_sql($sql, $params);
        foreach ($registros as $registro) {
            $saida[(int) $registro->eventoid][] = [
                'id' => (int) $registro->enqueteid,
                'name' => (string) $registro->title,
                'title' => (string) $registro->title,
            ];
        }
        $registros->close();
        return $saida;
    }
}
