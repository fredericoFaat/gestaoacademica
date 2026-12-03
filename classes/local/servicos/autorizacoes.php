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
 * Autorizações: quais botões do plugin cada perfil vê (AGENTS.md §15).
 *
 * A matriz é uma linha por perfil em `local_gestaoacademica_autorizacao`, com as
 * chaves dos botões liberados em JSON. Perfil sem linha gravada vê **todos** os
 * botões — é o padrão de quem nunca abriu o atalho, e mantém o plugin como está
 * antes da primeira configuração. Desligar tudo exige gravar a linha com a lista
 * vazia, o que é diferente de não ter linha.
 *
 * O catálogo de botões é a fonte única das chaves: as mesmas que o App da Gestão
 * usa em `abrir(elemento, '<chave>')`. Botão novo no plugin entra aqui e no
 * `podeFluxo()` da tela.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class autorizacoes {
    /** Tabela da matriz por perfil. */
    public const TABELA = 'local_gestaoacademica_autorizacao';

    /**
     * Gestor **do Moodle**: administrador do site ou quem tem
     * `local/gestaoacademica:manage`. Vem do Moodle, não de cadastro do plugin,
     * e fica fora da matriz. Não confundir com o Gestor acadêmico
     * ({@see self::PERFIL_GESTOR_ACADEMICO}), que é perfil do plugin.
     */
    public const PERFIL_GESTOR = 'gestor';
    /** Perfil de quem tem designação em vigor em alguma unidade didática. */
    public const PERFIL_DOCENTE = 'docente';
    /** Perfil de quem tem a leitura do plugin, sem gestão nem designação. */
    public const PERFIL_TECNICO = 'tecnico';
    /** Perfil de quem tem designação em vigor com a ocupação Pedagogo. */
    public const PERFIL_PEDAGOGO = 'pedagogo';
    /** Perfil de quem tem designação em vigor com a ocupação Psicopedagogo. */
    public const PERFIL_PSICOPEDAGOGO = 'psicopedagogo';
    /**
     * Gestor acadêmico: **perfil dentro do plugin Gestão acadêmica**, de quem tem
     * designação em vigor com a ocupação Gestor acadêmico. Entra na matriz e não
     * recebe `manage`. Não confundir com o **gestor** ({@see self::PERFIL_GESTOR}),
     * que é o gestor do Moodle (admin/`manage`) e fica fora da matriz.
     */
    public const PERFIL_GESTOR_ACADEMICO = 'gestor_academico';
    /**
     * Perfil de quem é discente: usuário de **turma cadastrada e vinculada a um
     * curso** (o vínculo acadêmico base). Só isso torna alguém discente: o
     * usuário sem nenhum perfil **não** é discente e não mexe no plugin
     * ({@see \local_gestaoacademica\local\capabilities::tem_perfil()}).
     */
    public const PERFIL_DISCENTE = 'discente';


    /**
     * Perfis da matriz, na ordem da tela.
     *
     * O **gestor** fica de fora: administrador do site e quem tem a escrita do
     * plugin sempre veem todo o plugin, e esconder botão dele seria uma forma de
     * se trancar fora do próprio cadastro. A matriz governa os outros quatro.
     */
    public const PERFIS = [self::PERFIL_DOCENTE, self::PERFIL_TECNICO, self::PERFIL_PEDAGOGO,
        self::PERFIL_PSICOPEDAGOGO, self::PERFIL_GESTOR_ACADEMICO, self::PERFIL_DISCENTE];

    /**
     * Botões que cada perfil vê **sem nenhuma configuração gravada**.
     *
     * O padrão reproduz o que o plugin mostrava antes da matriz: o docente com
     * designação em vigor vê os envios do Acesso e os relatórios por estudante, o
     * usuário comum vê o Relatório discente e o Explorador de competências,
     * e quem tem a leitura do plugin (técnico acadêmico) vê tudo — junto do
     * gestor, que nunca entra na matriz. O pedagogo também não tem entrada aqui:
     * sem linha gravada ele vê **todos** os botões (tudo marcado por padrão).
     *
     * @var array<string, string[]>
     */
    public const PADRAO = [
        self::PERFIL_DOCENTE => [
            // Serviços do Acesso liberados pela designação em vigor. O plano de
            // aprendizagem: o docente edita e executa o das unidades da designação.
            'informe', 'listapresenca', 'diario', 'rotina', 'plano',
            // Caixa: os botões das linhas e o CSV dos avisos.
            'cx_responder', 'cx_motivos', 'cx_analisar', 'cx_arquivar', 'cx_detalhes', 'cx_aviso_csv',
            // Relatórios por estudante, sem Dashboard, modalidades nem TRI.
            // O Painel cognitivo entra junto do de neuroaprendizagem: é a mesma
            // leitura por designação em vigor, e a tela manda o docente para as
            // evidências do relatório.
            'rel_geral', 'rel_docente', 'rel_explorador', 'rel_neuro',
        ],
        self::PERFIL_DISCENTE => [
            // Sem view: o envio do informe e da lista de presença (pelo Novo) e a
            // própria Caixa. O diário de rotina também: o discente o monta com as
            // turmas de que faz parte.
            'informe', 'listapresenca', 'rotina',
            // O cronograma de aprendizagem é do próprio discente (um por curso).
            'plano',
            'cx_responder', 'cx_motivos', 'cx_analisar', 'cx_arquivar', 'cx_detalhes', 'cx_aviso_csv',
            // Sem relatórios: o discente não acessa a seção Relatórios (o grupo
            // está travado em GRUPOS_BLOQUEADOS); o acompanhamento dele é o
            // Cronograma de aprendizagem.
        ],
    ];

    /**
     * Grupos do catálogo que um perfil **nunca** recebe, mesmo marcando na matriz.
     *
     * O discente e o docente não fazem cadastro nem mexem no currículo: os botões
     * de **Cadastros** e de **Currículo** ficam travados para os dois. Travado =
     * fora do padrão, recusado na gravação e
     * desabilitado na tela. Os serviços de envio não são cadastro e continuam na
     * matriz.
     *
     * @var array<string, string[]>
     */
    public const GRUPOS_BLOQUEADOS = [
        self::PERFIL_DOCENTE => ['Cadastros', 'Currículo'],
        // O discente também não vê relatórios: a seção inteira fica fechada para
        // quem só tem esse perfil ({@see self::somente_discente()}).
        self::PERFIL_DISCENTE => ['Cadastros', 'Currículo', 'Relatórios'],
    ];

    /**
     * Chaves que o perfil nunca recebe ({@see self::GRUPOS_BLOQUEADOS}).
     *
     * @param string $perfil
     * @return string[]
     */
    public static function bloqueadas(string $perfil): array {
        $grupos = self::GRUPOS_BLOQUEADOS[$perfil] ?? [];
        if (!$grupos) {
            return [];
        }
        $chaves = [];
        foreach (self::catalogo() as $botao) {
            if (in_array($botao['grupo'], $grupos, true)) {
                $chaves[] = (string) $botao['chave'];
            }
        }
        return $chaves;
    }

    /** Rótulos dos perfis. */
    public const ROTULOS = [
        self::PERFIL_GESTOR => 'Gestor',
        self::PERFIL_DOCENTE => 'Docente',
        self::PERFIL_TECNICO => 'Técnico acadêmico',
        self::PERFIL_PEDAGOGO => 'Pedagogo',
        self::PERFIL_PSICOPEDAGOGO => 'Psicopedagogo',
        self::PERFIL_GESTOR_ACADEMICO => 'Gestor acadêmico',
        self::PERFIL_DISCENTE => 'Discente',
    ];

    /**
     * Catálogo dos botões do plugin: chave (a mesma do `abrir()` da Gestão),
     * rótulo da tela e grupo onde ele aparece na home.
     *
     * @return array[] cada item tem chave, rotulo e grupo
     */
    public static function catalogo(): array {
        return [
            // Serviços: os envios que geram registros para análise e arquivamento.
            ['chave' => 'informe', 'rotulo' => 'Formulário', 'grupo' => 'Serviços'],
            ['chave' => 'publicacao', 'rotulo' => 'Aviso', 'grupo' => 'Serviços'],
            ['chave' => 'programacao', 'rotulo' => 'Programação', 'grupo' => 'Serviços'],
            ['chave' => 'listapresenca', 'rotulo' => 'Lista de presença', 'grupo' => 'Serviços'],
            ['chave' => 'diario', 'rotulo' => 'Diário de aprendizagem', 'grupo' => 'Serviços'],
            ['chave' => 'rotina', 'rotulo' => 'Diário de rotina', 'grupo' => 'Serviços'],
            ['chave' => 'plano', 'rotulo' => 'Cronograma de aprendizagem', 'grupo' => 'Serviços'],

            // Cadastros: pessoas, estrutura, catálogos e as modalidades.
            ['chave' => 'grupo', 'rotulo' => 'Grupo', 'grupo' => 'Cadastros'],
            ['chave' => 'turma', 'rotulo' => 'Turma', 'grupo' => 'Cadastros'],
            ['chave' => 'subturma', 'rotulo' => 'Subturma', 'grupo' => 'Cadastros'],
            ['chave' => 'setor', 'rotulo' => 'Setor', 'grupo' => 'Cadastros'],
            ['chave' => 'ocupacao', 'rotulo' => 'Ocupação', 'grupo' => 'Cadastros'],
            ['chave' => 'contexto', 'rotulo' => 'Contexto ocupacional', 'grupo' => 'Cadastros'],
            ['chave' => 'quadro', 'rotulo' => 'Quadro', 'grupo' => 'Cadastros'],
            ['chave' => 'especialidade', 'rotulo' => 'Especialidade', 'grupo' => 'Cadastros'],
            ['chave' => 'certificacao', 'rotulo' => 'Certificação', 'grupo' => 'Cadastros'],
            ['chave' => 'competencia', 'rotulo' => 'Competência', 'grupo' => 'Cadastros'],
            ['chave' => 'perfil', 'rotulo' => 'Perfil por competências', 'grupo' => 'Cadastros'],
            ['chave' => 'funcao_cognitiva', 'rotulo' => 'Função cognitiva', 'grupo' => 'Cadastros'],
            ['chave' => 'checklist', 'rotulo' => 'Check-list', 'grupo' => 'Cadastros'],
            ['chave' => 'legenda', 'rotulo' => 'Legenda', 'grupo' => 'Cadastros'],
            ['chave' => 'agenda', 'rotulo' => 'Agenda', 'grupo' => 'Cadastros'],
            ['chave' => 'horariomodalidade', 'rotulo' => 'Modalidade de horário', 'grupo' => 'Cadastros'],
            ['chave' => 'docencia', 'rotulo' => 'Designação', 'grupo' => 'Cadastros'],
            ['chave' => 'metodologia', 'rotulo' => 'Metodologia didática', 'grupo' => 'Cadastros'],
            ['chave' => 'competencia_modalidade', 'rotulo' => 'Modalidade de competência', 'grupo' => 'Cadastros'],
            ['chave' => 'configuracao_cognitiva', 'rotulo' => 'Perfil cognitivo', 'grupo' => 'Cadastros'],
            ['chave' => 'caracteristica_social', 'rotulo' => 'Característica social', 'grupo' => 'Cadastros'],
            ['chave' => 'perfil_social', 'rotulo' => 'Perfil social', 'grupo' => 'Cadastros'],
            ['chave' => 'tipo', 'rotulo' => 'Modalidade de fluxo', 'grupo' => 'Cadastros'],
            ['chave' => 'informemodalidade', 'rotulo' => 'Modalidade de formulário', 'grupo' => 'Cadastros'],
            ['chave' => 'publicacaomodalidade', 'rotulo' => 'Modalidade de aviso', 'grupo' => 'Cadastros'],
            ['chave' => 'rotinamodalidade', 'rotulo' => 'Modalidade de diário de rotina', 'grupo' => 'Cadastros'],
            ['chave' => 'listamodalidade', 'rotulo' => 'Modalidade de lista de presença', 'grupo' => 'Cadastros'],
            ['chave' => 'autorizacoes', 'rotulo' => 'Autorizações', 'grupo' => 'Cadastros'],

            // Currículo: as unidades, o currículo, os cursos e os itens avaliativos.
            ['chave' => 'curr_modulo', 'rotulo' => 'Módulo', 'grupo' => 'Currículo'],
            ['chave' => 'curr_periodo', 'rotulo' => 'Período', 'grupo' => 'Currículo'],
            ['chave' => 'curr_campo', 'rotulo' => 'Campo curricular', 'grupo' => 'Currículo'],
            ['chave' => 'unidades', 'rotulo' => 'Unidade didática', 'grupo' => 'Currículo'],
            ['chave' => 'livro', 'rotulo' => 'Gestão de conteúdo', 'grupo' => 'Currículo'],
            ['chave' => 'curr_curriculo', 'rotulo' => 'Currículo', 'grupo' => 'Currículo'],
            ['chave' => 'curr_avaliacao_tipo', 'rotulo' => 'Modalidade de avaliação', 'grupo' => 'Currículo'],
            ['chave' => 'classificador', 'rotulo' => 'Itens avaliativos', 'grupo' => 'Currículo'],
            ['chave' => 'avaliacao', 'rotulo' => 'Livro de notas', 'grupo' => 'Currículo'],
            ['chave' => 'curso_tipo', 'rotulo' => 'Modalidade de curso', 'grupo' => 'Currículo'],
            ['chave' => 'curso', 'rotulo' => 'Curso', 'grupo' => 'Currículo'],
            ['chave' => 'projeto', 'rotulo' => 'Projeto pedagógico de curso', 'grupo' => 'Currículo'],

            // Relatórios: os itens da sidebar do Relatório, incluindo o Dashboard.
            ['chave' => 'rel_dashboard', 'rotulo' => 'Dashboard', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_informe', 'rotulo' => 'Relatório de formulários', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_publicacao', 'rotulo' => 'Relatório de avisos', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_lista_presenca', 'rotulo' => 'Relatório de listas de presença', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_diario', 'rotulo' => 'Relatório de diário de aprendizagem', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_rotina', 'rotulo' => 'Relatório de diários de rotina', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_programacao', 'rotulo' => 'Relatório de programação', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_curso', 'rotulo' => 'Relatório de cursos', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_geral', 'rotulo' => 'Relatório geral', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_docente', 'rotulo' => 'Relatório docente', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_explorador', 'rotulo' => 'Explorador de competências', 'grupo' => 'Relatórios'],
            ['chave' => 'rel_neuro', 'rotulo' => 'Perfil discente', 'grupo' => 'Relatórios'],

            // Caixa: os botões da linha e o card Avisos.
            ['chave' => 'cx_responder', 'rotulo' => 'Responder', 'grupo' => 'Caixa'],
            ['chave' => 'cx_motivos', 'rotulo' => 'Registrar ciência', 'grupo' => 'Caixa'],
            ['chave' => 'cx_analisar', 'rotulo' => 'Analisar', 'grupo' => 'Caixa'],
            ['chave' => 'cx_arquivar', 'rotulo' => 'Arquivar', 'grupo' => 'Caixa'],
            ['chave' => 'cx_detalhes', 'rotulo' => 'Detalhes (histórico do fluxo)', 'grupo' => 'Caixa'],
            ['chave' => 'cx_aviso_csv', 'rotulo' => 'Exportar CSV dos avisos', 'grupo' => 'Caixa'],
        ];
    }

    /**
     * Todas as chaves do catálogo.
     *
     * @return string[]
     */
    public static function chaves(): array {
        return array_map(static fn(array $botao): string => (string) $botao['chave'], self::catalogo());
    }

    /**
     * Seleção gravada por perfil.
     *
     * @return array<string, string[]> perfil => chaves liberadas
     */
    public static function selecao(): array {
        global $DB;

        $todas = self::chaves();
        $selecao = [];
        foreach (self::PERFIS as $perfil) {
            // Sem linha gravada vale o padrão do perfil (o técnico acadêmico e o
            // gestor veem tudo; docente e comum, o que o plugin já mostrava).
            $selecao[$perfil] = array_values(array_intersect(
                self::PADRAO[$perfil] ?? $todas,
                $todas
            ));
        }
        $registros = $DB->get_records(self::TABELA, null, 'perfil ASC', 'id, perfil, botoes');
        foreach ($registros as $registro) {
            $perfil = (string) $registro->perfil;
            if (!in_array($perfil, self::PERFIS, true)) {
                continue;
            }
            $lista = json_decode((string) $registro->botoes, true);
            $gravadas = is_array($lista) ? array_map('strval', $lista) : [];
            // Compatibilidade com matriz gravada antes da unificação do Relatório discente em Relatório geral.
            if (in_array('rel_historico', $gravadas, true) && !in_array('rel_geral', $gravadas, true)) {
                $gravadas[] = 'rel_geral';
            }
            // Só chave que ainda existe no catálogo: botão removido não volta.
            $selecao[$perfil] = array_values(array_intersect($gravadas, $todas));
        }
        // Grupos travados (o discente não faz cadastro) saem mesmo de uma linha
        // gravada antes da trava.
        foreach ($selecao as $perfil => $chaves) {
            $selecao[$perfil] = array_values(array_diff($chaves, self::bloqueadas($perfil)));
        }
        return $selecao;
    }

    /**
     * Matriz completa para a tela: catálogo e seleção de cada perfil.
     *
     * @return array
     */
    public static function matriz(): array {
        $selecao = self::selecao();
        $perfis = [];
        foreach (self::PERFIS as $perfil) {
            $perfis[] = [
                'valor' => $perfil,
                'rotulo' => self::ROTULOS[$perfil] ?? $perfil,
                'botoes' => $selecao[$perfil],
                // Botões que a tela mostra desabilitados para o perfil.
                'bloqueados' => self::bloqueadas($perfil),
            ];
        }
        return ['perfis' => $perfis, 'botoes' => self::catalogo(),
            // Ocupações que atribuem os perfis Docente e Técnico acadêmico e ainda
            // não foram cadastradas: a tela avisa, porque sem elas o perfil não existe.
            'ocupacoesausentes' => docencias::ocupacoes_de_perfil_ausentes()];
    }

    /**
     * Grava a matriz dos perfis (docente, técnico acadêmico, pedagogo e discente).
     *
     * A tela envia a lista completa; o que não vier (ou vier desconhecido) fica
     * desmarcado — é assim que se desliga um botão.
     *
     * @param array $selecao perfil => chaves liberadas
     * @param int $userid
     * @return void
     */
    public static function salvar(array $selecao, int $userid): void {
        global $DB;

        $todas = self::chaves();
        $agora = time();
        $transacao = $DB->start_delegated_transaction();
        // Linha do gestor de uma configuração anterior sai: ele não participa da
        // matriz e sempre vê tudo.
        $DB->delete_records(self::TABELA, ['perfil' => self::PERFIL_GESTOR]);
        foreach (self::PERFIS as $perfil) {
            $recebidas = is_array($selecao[$perfil] ?? null) ? $selecao[$perfil] : [];
            $liberadas = array_values(array_diff(
                array_intersect(array_map('strval', $recebidas), $todas),
                self::bloqueadas($perfil)
            ));
            $registro = $DB->get_record(self::TABELA, ['perfil' => $perfil], 'id');
            $dados = (object) [
                'perfil' => $perfil,
                'botoes' => json_encode($liberadas, JSON_UNESCAPED_UNICODE),
                'timemodified' => $agora,
                'usermodified' => $userid,
            ];
            if ($registro) {
                $dados->id = (int) $registro->id;
                $DB->update_record(self::TABELA, $dados);
            } else {
                $dados->timecreated = $agora;
                $DB->insert_record(self::TABELA, $dados);
            }
        }
        $transacao->allow_commit();
    }

    /**
     * Perfis do usuário na matriz, em ordem de privilégio.
     *
     * Um usuário pode acumular perfis: gestor (administrador ou manage),
     * docente (designação vigente para a ocupação **Docente**), técnico
     * acadêmico (designação vigente para a ocupação **Técnico acadêmico**),
     * pedagogo e **discente** — quem está em **turma cadastrada e vinculada a um
     * curso** (`_curso_vinculo.turmaids`) —, somados aos demais. As autorizações
     * dos perfis são somadas em `do_usuario()`. Sem nenhum deles a lista sai
     * **vazia**: o usuário não é discente por exclusão.
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return string[]
     */
    public static function perfis_do_usuario(int $userid = 0): array {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return [];
        }
        $perfis = [];
        if (is_siteadmin($userid) || capabilities::can_for(capabilities::MANAGE, $userid)) {
            $perfis[] = self::PERFIL_GESTOR;
        }
        if (capabilities::has_docencia($userid)) {
            $perfis[] = self::PERFIL_DOCENTE;
        }
        if (docencias::tem_ocupacao($userid, docencias::OCUPACAO_TECNICO)) {
            $perfis[] = self::PERFIL_TECNICO;
        }
        if (docencias::tem_ocupacao($userid, docencias::OCUPACAO_PEDAGOGO)) {
            $perfis[] = self::PERFIL_PEDAGOGO;
        }
        if (docencias::tem_ocupacao($userid, docencias::OCUPACAO_PSICOPEDAGOGO)) {
            $perfis[] = self::PERFIL_PSICOPEDAGOGO;
        }
        if (docencias::tem_ocupacao($userid, docencias::OCUPACAO_GESTOR_ACADEMICO)) {
            $perfis[] = self::PERFIL_GESTOR_ACADEMICO;
        }
        if (gestor::em_turma_vinculada($userid)) {
            $perfis[] = self::PERFIL_DISCENTE;
        }
        // Sem nenhum perfil (nem gestor, nem designação, nem turma vinculada) a
        // lista fica vazia: o usuário não é discente por exclusão e não mexe no
        // plugin (menu, páginas, API e arquivos recusam, `capabilities::tem_perfil()`).
        return $perfis;
    }

    /**
     * O usuário tem **só** o perfil discente?
     *
     * É quem fica fora da seção Relatórios: a página, o item do menu de seções
     * e as operações de leitura de relatório recusam. Quem acumula o discente
     * com outro perfil (docente, técnico, gestor…) continua com os relatórios
     * pelo outro perfil.
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function somente_discente(int $userid = 0): bool {
        return self::perfis_do_usuario($userid) === [self::PERFIL_DISCENTE];
    }

    /**
     * Perfil principal do usuário (o de maior privilégio).
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return string '' quando o usuário não tem perfil
     */
    public static function perfil_do_usuario(int $userid = 0): string {
        return self::perfis_do_usuario($userid)[0] ?? '';
    }

    /**
     * Chaves liberadas para um perfil.
     *
     * @param string $perfil
     * @return string[]
     */
    public static function permitidos(string $perfil): array {
        if ($perfil === self::PERFIL_GESTOR) {
            // Fora da matriz: gestor vê todo o catálogo, sempre.
            return self::chaves();
        }
        $selecao = self::selecao();
        return $selecao[$perfil] ?? self::chaves();
    }

    /**
     * Chaves liberadas para o usuário, pelo perfil dele.
     *
     * @param int $userid 0 usa o usuário da sessão
     * @return string[]
     */
    public static function do_usuario(int $userid = 0): array {
        $liberadas = [];
        foreach (self::perfis_do_usuario($userid) as $perfil) {
            foreach (self::permitidos($perfil) as $chave) {
                $liberadas[$chave] = $chave;
            }
        }
        // A união sai na ordem do catálogo, não na ordem em que os perfis
        // entraram, para a tela não depender da ordem de acumulação.
        return array_values(array_intersect(self::chaves(), array_values($liberadas)));
    }

    /**
     * Operações de **leitura** da API que a matriz libera, por chave do catálogo.
     *
     * A matriz é a decisão da gestão sobre o que cada perfil vê; sem esta ponte,
     * liberar um relatório para o docente mostraria o item na sidebar e a leitura
     * responderia 403, porque as operações continuam guardadas por capability. A
     * ponte vale só para leitura: as gravações continuam exigindo `manage`.
     *
     * @var array<string, string[]>
     */
    public const OPERACOES = [
        'dashboard_resumo' => ['rel_dashboard'],
        'alertas_frequencia_listar' => ['rel_dashboard', 'rel_lista_presenca'],
        'relatorio_listar' => ['rel_informe', 'rel_publicacao', 'rel_lista_presenca',
            'rel_diario', 'rel_rotina', 'rel_programacao', 'rel_curso', 'rel_geral'],
        // Detalhe e exportação são de **uma** modalidade: a chave é a dela, não a
        // união de todas (GA-06). O `relatorio_registro` confere a modalidade do
        // registro no `switch`; as chaves aqui são só as que ele pode atender.
        'relatorio_registro' => ['rel_informe', 'rel_publicacao', 'rel_lista_presenca',
            'rel_diario', 'rel_rotina', 'rel_geral'],
        'relatorio_lista_discentes' => ['rel_lista_presenca', 'rel_geral'],
        'relatorio_lista_discente' => ['rel_lista_presenca', 'rel_geral'],
        'relatorio_lista_unidade' => ['rel_lista_presenca', 'rel_geral'],
        'relatorio_lista_docentes' => ['rel_lista_presenca', 'rel_geral'],
        'relatorio_lista_docente' => ['rel_lista_presenca', 'rel_geral'],
        'relatorio_programacao' => ['rel_programacao'],
        'relatorio_curso' => ['rel_curso'],
        'relatorio_cursos' => ['rel_curso'],
        'neuro_usuarios' => ['rel_neuro'],
        'neuro_relatorio' => ['rel_neuro'],
        // O Relatório de questionários virou o bloco Questionários do Diagnóstico
        // discente, que foi mesclado ao Perfil cognitivo: a leitura
        // segue a chave do relatório que a mostra (§15/§16).
        'questionarios_relatorio' => ['rel_neuro'],
        'historico_usuarios' => ['rel_geral'],
        'historico_relatorio' => ['rel_geral'],
        'historico_docente_usuarios' => ['rel_docente'],
        'historico_docente_relatorio' => ['rel_docente'],
        // O Diagnóstico discente e o Painel cognitivo são blocos do Relatório de
        // neuroaprendizagem: as três leituras seguem a chave dele.
        'diagnostico_usuarios' => ['rel_neuro'],
        'diagnostico_relatorio' => ['rel_neuro'],
        'cognitivo_usuarios' => ['rel_neuro'],
        'cognitivo_painel' => ['rel_neuro'],
        // O parecer cognitivo é lido dentro do painel; a gravação continua em
        // `manage` e não passa pela ponte.
        'cognitivo_parecer_evidencias' => ['rel_neuro'],
        'cognitivo_parecer_listar' => ['rel_neuro'],
        'explorador_iniciar' => ['rel_explorador'],
        'explorador_expandir' => ['rel_explorador'],
        'explorador_buscar' => ['rel_explorador'],
        'explorador_tudo' => ['rel_explorador'],
        // A Análise de itens (TRI) vive dentro do Perfil cognitivo:
        // a leitura segue a chave do próprio relatório.
        'tri_questionarios' => ['rel_neuro'],
        'tri_matriz' => ['rel_neuro'],
        'tri_parametros' => ['rel_neuro'],
        'tri_medidas' => ['rel_neuro'],
    ];

    /**
     * Indica se a matriz libera a operação de leitura para o usuário.
     *
     * @param string $operacao ação da API
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    /**
     * Chave da matriz que cada modalidade do Relatório detalhado exige.
     *
     * Cada bloco (lista, detalhe, exportação e impressão) é liberado pela chave
     * da **sua** modalidade: uma permissão não abre as demais (GA-06).
     *
     * @var array<string, string>
     */
    public const CHAVES_MODALIDADE = [
        'informe' => 'rel_informe',
        'publicacao' => 'rel_publicacao',
        'lista_presenca' => 'rel_lista_presenca',
        'rotina' => 'rel_rotina',
    ];

    /**
     * Chave da matriz de uma modalidade do Relatório (`_enquete.modalidade`).
     *
     * Modalidade sem relatório (a enquete, que saiu do plugin) devolve vazio, e
     * `pode('')` é falso: o registro não abre por chave nenhuma.
     *
     * @param string $modalidade informe, publicacao, lista_presenca, diario ou rotina
     * @return string
     */
    public static function chave_modalidade(string $modalidade): string {
        return self::CHAVES_MODALIDADE[$modalidade] ?? '';
    }

    /**
     * Indica se a matriz de autorizações libera a leitura da operação ao usuário.
     *
     * @param string $operacao ação da API
     * @param int $userid usuário (0 = usuário da sessão)
     * @return bool
     */
    public static function permite_operacao(string $operacao, int $userid = 0): bool {
        $chaves = self::OPERACOES[$operacao] ?? [];
        if (!$chaves) {
            return false;
        }
        return (bool) array_intersect($chaves, self::do_usuario($userid));
    }

    /**
     * Gestão de leitura de um serviço: gestor (`manage`) ou técnico acadêmico
     * com designação em vigor e o botão do serviço liberado na matriz.
     *
     * Abre a lista de cadastrados e o CSV (exportação e upload em massa) do
     * serviço — hoje informe (`informe`) e aviso (`publicacao`) —, sem conceder
     * editar nem excluir registros já gravados, que continuam com `manage`.
     *
     * @param string $chave chave do catálogo
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function gere_servico(string $chave, int $userid = 0): bool {
        global $USER;

        $userid = $userid ?: (int) $USER->id;
        if ($userid <= 0) {
            return false;
        }
        if (capabilities::can_for(capabilities::MANAGE, $userid)) {
            return true;
        }
        return docencias::tem_ocupacao($userid, docencias::OCUPACAO_TECNICO)
            && self::pode($chave, $userid);
    }

    /**
     * Indica se o botão está liberado para o usuário.
     *
     * @param string $chave chave do catálogo
     * @param int $userid 0 usa o usuário da sessão
     * @return bool
     */
    public static function pode(string $chave, int $userid = 0): bool {
        return in_array($chave, self::do_usuario($userid), true);
    }

    /**
     * Contagem de botões liberados por perfil, para a trilha de auditoria.
     *
     * @param array $selecao perfil => chaves
     * @return array<string, int>
     */
    public static function contagem(array $selecao): array {
        $todas = self::chaves();
        $contagem = [];
        foreach (self::PERFIS as $perfil) {
            $recebidas = is_array($selecao[$perfil] ?? null) ? $selecao[$perfil] : [];
            $contagem[$perfil] = count(array_intersect(array_map('strval', $recebidas), $todas));
        }
        return $contagem;
    }
}
