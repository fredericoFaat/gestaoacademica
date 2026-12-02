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

namespace local_gestaoacademica\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_gestaoacademica\local\servicos\caixas_disposicao;
use local_gestaoacademica\local\servicos\comum;
use local_gestaoacademica\local\servicos\publicacoes;
use local_gestaoacademica\local\servicos\tarefas;

/**
 * Provider de privacidade do plugin.
 *
 * O plugin guarda ids de usuários em colunas JSON (snapshots de vínculo), em
 * colunas userid/usermodified, nas respostas das enquetes e nas linhas das
 * avisos (o JSON `valores` do post pareia pessoa, ocupação e unidade). Este
 * provider declara essas tabelas e atende aos pedidos de exportação e
 * eliminação de dados pessoais no contexto de sistema, que é o único contexto do
 * plugin.
 *
 * As linhas dos avisos não são uma lista simples como `userids`: cada
 * posição das listas é uma linha da frase, então a limpeza passa por
 * `publicacoes::remover_usuario()` (que também rerrenderiza o texto) e não por
 * `remover_usuario_do_json()`.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** Tabelas com a coluna usermodified (quem criou ou alterou o registro). */
    private const TABELAS_COM_USUARIO_MODIFICADOR = [
    'local_gestaoacademica_autorizacao',
        'local_gestaoacademica_grupo',
        'local_gestaoacademica_turma',
        'local_gestaoacademica_subturma',
        'local_gestaoacademica_fluxo_tipo',
        'local_gestaoacademica_publicacao_modalidade',
        'local_gestaoacademica_plano_evento',
        'local_gestaoacademica_plano_bloqueio',
        'local_gestaoacademica_rotina_modalidade',
        'local_gestaoacademica_lista_modalidade',
        'local_gestaoacademica_informe_modalidade',
        'local_gestaoacademica_informe_modalidade_texto',
        'local_gestaoacademica_legenda',
        'local_gestaoacademica_legenda_categoria',
        'local_gestaoacademica_metodologia_didatica',
        'local_gestaoacademica_competencia_modalidade',
        'local_gestaoacademica_configuracao_cognitiva',
        'local_gestaoacademica_caracteristica_social',
        'local_gestaoacademica_perfil_social',
        'local_gestaoacademica_docencia',
        'local_gestaoacademica_livro_digital',
        'local_gestaoacademica_livro_capitulo_conteudo',
        'local_gestaoacademica_livro_selecao',
        'local_gestaoacademica_livro_selecao_relacao',
        'local_gestaoacademica_publicacao_post',
        'local_gestaoacademica_enquete',
        'local_gestaoacademica_setor',
        'local_gestaoacademica_ocupacao',
        'local_gestaoacademica_acao',
        'local_gestaoacademica_vinculo',
        'local_gestaoacademica_quadro',
        'local_gestaoacademica_especialidade',
        'local_gestaoacademica_certificacao',
        'local_gestaoacademica_competencia',
        'local_gestaoacademica_perfil',
        'local_gestaoacademica_funcao_cognitiva',
        'local_gestaoacademica_contexto_emprego',
        'local_gestaoacademica_unidade_curricular_tipo',
        'local_gestaoacademica_conteudo_aprendizagem_tipo',
        'local_gestaoacademica_unidade_curricular',
        'local_gestaoacademica_unidade_curricular_ementa',
        'local_gestaoacademica_unidade_curricular_elemento',
        'local_gestaoacademica_curriculo_modulo_tipo',
        'local_gestaoacademica_curriculo_periodo_tipo',
        'local_gestaoacademica_curriculo_campo',
        'local_gestaoacademica_curriculo',
        'local_gestaoacademica_curriculo_vinculo',
        'local_gestaoacademica_curriculo_avaliacao_tipo',
        'local_gestaoacademica_curriculo_avaliacao',
        'local_gestaoacademica_projeto_pedagogico',
        'local_gestaoacademica_curso_tipo',
        'local_gestaoacademica_curso',
        'local_gestaoacademica_curso_vinculo',
        'local_gestaoacademica_avaliacao_nota',
        'local_gestaoacademica_movimento',
        'local_gestaoacademica_enquete_tarefa',
        'local_gestaoacademica_enquete_etapa',
        'local_gestaoacademica_agenda',
        'local_gestaoacademica_horario_modalidade',
        'local_gestaoacademica_programacao',
        'local_gestaoacademica_lista_presenca_tipo',
        'local_gestaoacademica_lista_presenca',
        'local_gestaoacademica_lista_presenca_aluno',
        'local_gestaoacademica_plano_discente_evento',
        'local_gestaoacademica_rotina',
        'local_gestaoacademica_rotina_registro',
        'local_gestaoacademica_classificador_relacao',
        'local_gestaoacademica_neuro_parecer',
        'local_gestaoacademica_cognitivo_parecer',
        'local_gestaoacademica_cognitivo_parecer_rev',
        'local_gestaoacademica_tri_pessoa',
        'local_gestaoacademica_tri_item',
        'local_gestaoacademica_tri_medida',
        'local_gestaoacademica_historico_status',
        'local_gestaoacademica_informe_reenvio',
        'local_gestaoacademica_informe_reenvio_visto',
    ];

    /**
     * Tabelas com a coluna userid (o usuário dono do registro).
     *
     * A trilha de auditoria entra aqui porque guarda quem executou cada gravação.
     * Manter a lista em um só lugar evita que uma rotina de exclusão esqueça uma
     * tabela — foi assim que o parecer ficou de fora da exclusão em massa.
     */
    private const TABELAS_COM_USERID = [
        'local_gestaoacademica_caixa',
        'local_gestaoacademica_movimento',
        'local_gestaoacademica_resposta',
        'local_gestaoacademica_vinculo',
        'local_gestaoacademica_parecer',
        'local_gestaoacademica_neuro_parecer',
        'local_gestaoacademica_cognitivo_parecer',
        'local_gestaoacademica_cognitivo_parecer_rev',
        'local_gestaoacademica_auditoria',
        'local_gestaoacademica_lista_presenca_aluno',
        'local_gestaoacademica_plano_discente_evento',
        'local_gestaoacademica_avaliacao_nota',
        'local_gestaoacademica_tri_pessoa',
        'local_gestaoacademica_tri_medida',
        'local_gestaoacademica_historico_status',
        'local_gestaoacademica_docencia',
        'local_gestaoacademica_livro_digital',
        'local_gestaoacademica_livro_selecao',
        'local_gestaoacademica_informe_reenvio',
        'local_gestaoacademica_informe_reenvio_visto',
        'local_gestaoacademica_aviso_visto',
        'local_gestaoacademica_turma_usuario',
    ];

    /**
     * Tabelas do fluxo em que o `userid` é **responsável por uma etapa**, não dono
     * do registro.
     *
     * A linha de `_enquete_tarefa` é a fila do tipo (configuração) e a de
     * `_enquete_etapa` é o snapshot daquela enquete: apagar as duas destruiria a
     * configuração de todos os tipos e deixaria os fluxos sem etapa, quebrando o
     * encaminhamento de novas enquetes (`erro_tipo_sem_tarefas`) e o andamento das
     * existentes. Por isso elas não entram na lista de exclusão por `userid`: a
     * referência pessoal sai por anonimização (`userid = 0`) e, no caso de um
     * usuário só, a etapa ainda pendente dele é apagada para o fluxo seguir.
     */
    private const TABELAS_FLUXO_ANONIMIZAR = [
        'local_gestaoacademica_enquete_tarefa',
        'local_gestaoacademica_enquete_etapa',
    ];

    /** Tabelas com listas JSON de ids de usuários. */
    private const CAMPOS_JSON_USUARIOS = [
        'local_gestaoacademica_grupo' => ['userids'],
        'local_gestaoacademica_turma' => ['userids'],
        'local_gestaoacademica_subturma' => ['userids'],
        // Destinatários da enquete: a lista final montada a partir das subturmas.
        'local_gestaoacademica_enquete' => ['userids'],
        // Docentes designados vinculados ao evento da programação.
        'local_gestaoacademica_programacao_evento' => ['docenteids'],
    ];

    /**
     * Declara as tabelas do plugin que contêm referências a usuários.
     *
     * @param collection $collection coleção de metadados do componente
     * @return collection a mesma coleção, com as tabelas adicionadas
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table(
            'local_gestaoacademica_grupo',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'cohortids' => 'privacy:metadata:local_gestaoacademica:cohortids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_grupo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_turma',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'groupids' => 'privacy:metadata:local_gestaoacademica:groupids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_turma'
        );

        // Índice participante → turma (GA-11): a mesma referência do snapshot
        // `_turma.userids`, guardada em linha para a checagem de perfil ser
        // indexada. A exportação sai do próprio snapshot, que é a fonte.
        $collection->add_database_table(
            'local_gestaoacademica_turma_usuario',
            [
                'turmaid' => 'privacy:metadata:local_gestaoacademica:turmaid',
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
            ],
            'privacy:metadata:local_gestaoacademica_turma_usuario'
        );

        $collection->add_database_table(
            'local_gestaoacademica_subturma',
            [
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'turmaids' => 'privacy:metadata:local_gestaoacademica:turmaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_subturma'
        );

        $collection->add_database_table(
            'local_gestaoacademica_fluxo_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_fluxo_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_tarefa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'tipo' => 'privacy:metadata:local_gestaoacademica:tipotarefa',
                'ordem' => 'privacy:metadata:local_gestaoacademica:ordem',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_tarefa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete_etapa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'tipo' => 'privacy:metadata:local_gestaoacademica:tipotarefa',
                'ordem' => 'privacy:metadata:local_gestaoacademica:ordem',
                'situacao' => 'privacy:metadata:local_gestaoacademica:situacao',
                'timeconcluida' => 'privacy:metadata:local_gestaoacademica:timeconcluida',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete_etapa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_plano_evento',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_plano_evento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_plano_bloqueio',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_plano_bloqueio'
        );

        $collection->add_database_table(
            'local_gestaoacademica_publicacao_modalidade',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_publicacao_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_rotina_modalidade',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_rotina_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_lista_modalidade',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_lista_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_informe_modalidade',
            [
                'itens' => 'privacy:metadata:local_gestaoacademica_informe_modalidade:itens',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_informe_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_legenda',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_legenda',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_legenda'
        );

        $collection->add_database_table(
            'local_gestaoacademica_legenda_categoria',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_legenda_categoria',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_legenda_categoria'
        );

        $collection->add_database_table(
            'local_gestaoacademica_metodologia_didatica',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_metodologia_didatica',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_metodologia_didatica'
        );

        $collection->add_database_table(
            'local_gestaoacademica_competencia_modalidade',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_competencia_modalidade',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_competencia_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_configuracao_cognitiva',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_configuracao_cognitiva',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_configuracao_cognitiva'
        );

        $collection->add_database_table(
            'local_gestaoacademica_caracteristica_social',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_caracteristica_social',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_caracteristica_social'
        );

        $collection->add_database_table(
            'local_gestaoacademica_perfil_social',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_perfil_social',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_perfil_social'
        );

        $collection->add_database_table(
            'local_gestaoacademica_docencia',
            [
                'title' => 'privacy:metadata:local_gestaoacademica_docencia',
                'unidadeids' => 'privacy:metadata:local_gestaoacademica_docencia:unidades',
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_docencia'
        );

        $collection->add_database_table(
            'local_gestaoacademica_livro_digital',
            [
                'title' => 'privacy:metadata:local_gestaoacademica:code',
                'nome' => 'privacy:metadata:local_gestaoacademica_livro_digital',
                'descricao' => 'privacy:metadata:local_gestaoacademica_livro_digital',
                'filename' => 'privacy:metadata:local_gestaoacademica_livro_digital',
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_livro_digital'
        );

        $collection->add_database_table(
            'local_gestaoacademica_livro_capitulo',
            [
                'titulo' => 'privacy:metadata:local_gestaoacademica_livro_capitulo',
                'ordem' => 'privacy:metadata:local_gestaoacademica:ordem',
                'ancora' => 'privacy:metadata:local_gestaoacademica_livro_capitulo',
            ],
            'privacy:metadata:local_gestaoacademica_livro_capitulo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_livro_capitulo_conteudo',
            [
                'tiporelacao' => 'privacy:metadata:local_gestaoacademica_livro_capitulo_conteudo',
                'relacaoid' => 'privacy:metadata:local_gestaoacademica_livro_capitulo_conteudo',
                'conteudoid' => 'privacy:metadata:local_gestaoacademica_livro_capitulo_conteudo',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_livro_capitulo_conteudo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_livro_selecao',
            [
                'titulo' => 'privacy:metadata:local_gestaoacademica_livro_selecao',
                'texto' => 'privacy:metadata:local_gestaoacademica_livro_selecao',
                'inicio' => 'privacy:metadata:local_gestaoacademica_livro_selecao',
                'fim' => 'privacy:metadata:local_gestaoacademica_livro_selecao',
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_livro_selecao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_livro_selecao_relacao',
            [
                'tiporelacao' => 'privacy:metadata:local_gestaoacademica_livro_selecao_relacao',
                'relacaoid' => 'privacy:metadata:local_gestaoacademica_livro_selecao_relacao',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_livro_selecao_relacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_informe_modalidade_texto',
            [
                'name' => 'privacy:metadata:local_gestaoacademica_informe_modalidade_texto',
                'areas' => 'privacy:metadata:local_gestaoacademica_informe_modalidade_texto:areas',
                'perguntas' => 'privacy:metadata:local_gestaoacademica_informe_modalidade_texto:perguntas',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_informe_modalidade_texto'
        );

        $collection->add_database_table(
            'local_gestaoacademica_publicacao_post',
            [
                'texto' => 'privacy:metadata:local_gestaoacademica_publicacao_post',
                'valores' => 'privacy:metadata:local_gestaoacademica_publicacao_post:usuarios',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_publicacao_post'
        );

        $collection->add_database_table(
            'local_gestaoacademica_classificador_relacao',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_classificador_relacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_neuro_parecer',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'parecer' => 'privacy:metadata:local_gestaoacademica:neuro_parecer',
                'data' => 'privacy:metadata:local_gestaoacademica:data',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_neuro_parecer'
        );
        $collection->add_database_table(
            'local_gestaoacademica_cognitivo_parecer',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'interpretacao' => 'privacy:metadata:local_gestaoacademica:cognitivo_parecer',
                'encaminhamentooutro' => 'privacy:metadata:local_gestaoacademica:cognitivo_parecer',
                'evidencias' => 'privacy:metadata:local_gestaoacademica:cognitivo_evidencias',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_cognitivo_parecer'
        );
        $collection->add_database_table(
            'local_gestaoacademica_cognitivo_parecer_rev',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'interpretacao' => 'privacy:metadata:local_gestaoacademica:cognitivo_parecer',
                'encaminhamentooutro' => 'privacy:metadata:local_gestaoacademica:cognitivo_parecer',
                'evidencias' => 'privacy:metadata:local_gestaoacademica:cognitivo_evidencias',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_cognitivo_parecer_rev'
        );
        $collection->add_database_table(
            'local_gestaoacademica_historico_status',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica_historico_status:userid',
                'status' => 'privacy:metadata:local_gestaoacademica_historico_status:status',
                'observacao' => 'privacy:metadata:local_gestaoacademica_historico_status:observacao',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_historico_status'
        );

        $collection->add_database_table(
            'local_gestaoacademica_tri_pessoa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'theta' => 'privacy:metadata:local_gestaoacademica:tri_theta',
                'erropadrao' => 'privacy:metadata:local_gestaoacademica:tri_theta',
                'nitens' => 'privacy:metadata:local_gestaoacademica:tri_itens',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_tri_pessoa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_tri_item',
            [
                'questionid' => 'privacy:metadata:local_gestaoacademica:tri_questao',
                'b' => 'privacy:metadata:local_gestaoacademica:tri_parametros',
                'respostas' => 'privacy:metadata:local_gestaoacademica:tri_itens',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_tri_item'
        );

        $collection->add_database_table(
            'local_gestaoacademica_tri_medida',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'attemptid' => 'privacy:metadata:local_gestaoacademica:tri_tentativa',
                'theta' => 'privacy:metadata:local_gestaoacademica:tri_theta',
                'erropadrao' => 'privacy:metadata:local_gestaoacademica:tri_theta',
                'nitens' => 'privacy:metadata:local_gestaoacademica:tri_itens',
                'timeconcluida' => 'privacy:metadata:local_gestaoacademica:tri_ocasiao',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_tri_medida'
        );

        $collection->add_database_table(
            'local_gestaoacademica_avaliacao_nota',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'avaliacaoid' => 'privacy:metadata:local_gestaoacademica:avaliacaoid',
                'nota' => 'privacy:metadata:local_gestaoacademica:nota',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_avaliacao_nota'
        );

        $collection->add_database_table(
            'local_gestaoacademica_enquete',
            [
                'groupids' => 'privacy:metadata:local_gestaoacademica:groupids',
                'subturmaids' => 'privacy:metadata:local_gestaoacademica:subturmaids',
                'userids' => 'privacy:metadata:local_gestaoacademica:userids',
                'acompanhanteid' => 'privacy:metadata:local_gestaoacademica:acompanhanteid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_enquete'
        );

        $collection->add_database_table(
            'local_gestaoacademica_setor',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_setor'
        );

        $collection->add_database_table(
            'local_gestaoacademica_ocupacao',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_ocupacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_acao',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_acao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_vinculo',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'ocupacaoids' => 'privacy:metadata:local_gestaoacademica:ocupacaoids',
                'setorids' => 'privacy:metadata:local_gestaoacademica:setorids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_vinculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_quadro',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_quadro'
        );

        $collection->add_database_table(
            'local_gestaoacademica_especialidade',
            [
                'quadroids' => 'privacy:metadata:local_gestaoacademica:quadroids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_especialidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_certificacao',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_certificacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_competencia',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_competencia'
        );

        $collection->add_database_table(
            'local_gestaoacademica_perfil',
            [
                'competenciaids' => 'privacy:metadata:local_gestaoacademica:competenciaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_perfil'
        );

        $collection->add_database_table(
            'local_gestaoacademica_funcao_cognitiva',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_funcao_cognitiva'
        );

        $collection->add_database_table(
            'local_gestaoacademica_contexto_emprego',
            [
                'ocupacaoids' => 'privacy:metadata:local_gestaoacademica:ocupacaoids',
                'competenciaids' => 'privacy:metadata:local_gestaoacademica:competenciaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_contexto_emprego'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_conteudo_aprendizagem_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_conteudo_aprendizagem_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_ementa',
            [
                'unidadecurricularids' => 'privacy:metadata:local_gestaoacademica:unidadecurricularids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_ementa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_unidade_curricular_elemento',
            [
                'ementaids' => 'privacy:metadata:local_gestaoacademica:ementaids',
                'competenciaids' => 'privacy:metadata:local_gestaoacademica:competenciaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_unidade_curricular_elemento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_modulo_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_modulo_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_periodo_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_periodo_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_campo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_campo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_vinculo',
            [
                'courseids' => 'privacy:metadata:local_gestaoacademica:courseids_unidade',
                'prerequisitoids' => 'privacy:metadata:local_gestaoacademica:prerequisitoids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_vinculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_avaliacao_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_avaliacao_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curriculo_avaliacao',
            [
                'unidadecurricularids' => 'privacy:metadata:local_gestaoacademica:unidadecurricularids',
                'avaliacaotipoids' => 'privacy:metadata:local_gestaoacademica:avaliacaotipoids',
                'quizids' => 'privacy:metadata:local_gestaoacademica:quizids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curriculo_avaliacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_projeto_pedagogico',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_projeto_pedagogico'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curso_tipo',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curso_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curso',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curso'
        );

        $collection->add_database_table(
            'local_gestaoacademica_curso_vinculo',
            [
                'turmaids' => 'privacy:metadata:local_gestaoacademica:turmaids',
                'especialidadeids' => 'privacy:metadata:local_gestaoacademica:especialidadeids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_curso_vinculo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_caixa',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'caixa' => 'privacy:metadata:local_gestaoacademica:caixa',
            ],
            'privacy:metadata:local_gestaoacademica_caixa'
        );

        $collection->add_database_table(
            'local_gestaoacademica_parecer',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'parecer' => 'privacy:metadata:local_gestaoacademica:parecer',
            ],
            'privacy:metadata:local_gestaoacademica_parecer'
        );

        $collection->add_database_table(
            'local_gestaoacademica_movimento',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'origem' => 'privacy:metadata:local_gestaoacademica:origem',
                'destino' => 'privacy:metadata:local_gestaoacademica:destino',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_movimento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_resposta',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'respostas' => 'privacy:metadata:local_gestaoacademica:respostas',
            ],
            'privacy:metadata:local_gestaoacademica_resposta'
        );

        $collection->add_database_table(
            'local_gestaoacademica_auditoria',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'action' => 'privacy:metadata:local_gestaoacademica:action',
                'entity' => 'privacy:metadata:local_gestaoacademica:entity',
                'itemid' => 'privacy:metadata:local_gestaoacademica:itemid',
                'timecreated' => 'privacy:metadata:local_gestaoacademica:timecreated',
            ],
            'privacy:metadata:local_gestaoacademica_auditoria'
        );

        $collection->add_database_table(
            'local_gestaoacademica_agenda',
            [
                'title' => 'privacy:metadata:local_gestaoacademica:code',
                'modalidadeid' => 'privacy:metadata:local_gestaoacademica:modalidadeid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_agenda'
        );

        $collection->add_database_table(
            'local_gestaoacademica_horario_modalidade',
            [
                'title' => 'privacy:metadata:local_gestaoacademica:code',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_horario_modalidade'
        );

        $collection->add_database_table(
            'local_gestaoacademica_horario_modalidade_evento',
            [
                'modalidadeid' => 'privacy:metadata:local_gestaoacademica:modalidadeid',
                'starttime' => 'privacy:metadata:local_gestaoacademica:starttime',
                'endtime' => 'privacy:metadata:local_gestaoacademica:endtime',
                'sortorder' => 'privacy:metadata:local_gestaoacademica:sortorder',
            ],
            'privacy:metadata:local_gestaoacademica_horario_modalidade_evento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_programacao',
            [
                'agendaid' => 'privacy:metadata:local_gestaoacademica:agendaid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_programacao'
        );

        $collection->add_database_table(
            'local_gestaoacademica_programacao_dia',
            [
                'programacaoid' => 'privacy:metadata:local_gestaoacademica:programacaoid',
                'data' => 'privacy:metadata:local_gestaoacademica:data',
            ],
            'privacy:metadata:local_gestaoacademica_programacao_dia'
        );

        $collection->add_database_table(
            'local_gestaoacademica_programacao_evento',
            [
                'diaid' => 'privacy:metadata:local_gestaoacademica:diaid',
                'starttime' => 'privacy:metadata:local_gestaoacademica:starttime',
                'endtime' => 'privacy:metadata:local_gestaoacademica:endtime',
                'unidadeids' => 'privacy:metadata:local_gestaoacademica:unidadeids',
                'docenteids' => 'privacy:metadata:local_gestaoacademica:docenteids',
                'sortorder' => 'privacy:metadata:local_gestaoacademica:sortorder',
            ],
            'privacy:metadata:local_gestaoacademica_programacao_evento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_lista_presenca_tipo',
            [
                'tempolimite' => 'privacy:metadata:local_gestaoacademica:tempolimite',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_lista_presenca_tipo'
        );

        $collection->add_database_table(
            'local_gestaoacademica_lista_presenca',
            [
                'observacoes' => 'privacy:metadata:local_gestaoacademica:observacoes',
                // Docente designado que assina a lista e quem a encaminhou primeiro.
                'docenteid' => 'privacy:metadata:local_gestaoacademica:docenteid',
                'encaminhadorid' => 'privacy:metadata:local_gestaoacademica:encaminhadorid',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_lista_presenca'
        );

        $collection->add_database_table(
            'local_gestaoacademica_lista_presenca_evento',
            [
                'starttime' => 'privacy:metadata:local_gestaoacademica:starttime',
                'endtime' => 'privacy:metadata:local_gestaoacademica:endtime',
                'unidadeids' => 'privacy:metadata:local_gestaoacademica:unidadeids',
                'courseids' => 'privacy:metadata:local_gestaoacademica:courseids_evento',
            ],
            'privacy:metadata:local_gestaoacademica_lista_presenca_evento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_lista_presenca_aluno',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'presenca' => 'privacy:metadata:local_gestaoacademica:presenca',
                'motivolegendaid' => 'privacy:metadata:local_gestaoacademica:motivolegendaid',
                'observacao' => 'privacy:metadata:local_gestaoacademica:observacao',
                'fatolegendaids' => 'privacy:metadata:local_gestaoacademica:fatolegendaids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_lista_presenca_aluno'
        );

        $collection->add_database_table(
            'local_gestaoacademica_plano_discente_evento',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'observacao' => 'privacy:metadata:local_gestaoacademica:observacao',
                'fatolegendaids' => 'privacy:metadata:local_gestaoacademica:fatolegendaids',
                'metodologiaids' => 'privacy:metadata:local_gestaoacademica:diario_metodologiaids',
                'ementaids' => 'privacy:metadata:local_gestaoacademica:diario_ementaids',
                'conteudoids' => 'privacy:metadata:local_gestaoacademica:diario_conteudoids',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_plano_discente_evento'
        );

        $collection->add_database_table(
            'local_gestaoacademica_rotina',
            [
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_rotina'
        );

        $collection->add_database_table(
            'local_gestaoacademica_rotina_registro',
            [
                'descricao' => 'privacy:metadata:local_gestaoacademica:descricao_rotina',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_rotina_registro'
        );

        $collection->add_database_table(
            'local_gestaoacademica_aviso_visto',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'postid' => 'privacy:metadata:local_gestaoacademica_aviso_visto',
            ],
            'privacy:metadata:local_gestaoacademica_aviso_visto'
        );

        $collection->add_database_table(
            'local_gestaoacademica_informe_reenvio_visto',
            [
                'userid' => 'privacy:metadata:local_gestaoacademica:userid',
                'ultimoreenvioid' => 'privacy:metadata:local_gestaoacademica_informe_reenvio_visto',
                'usermodified' => 'privacy:metadata:local_gestaoacademica:usermodified',
            ],
            'privacy:metadata:local_gestaoacademica_informe_reenvio_visto'
        );

        // Disposição dos cards da Caixa: preferência de tela do próprio usuário.
        $collection->add_user_preference(
            caixas_disposicao::PREFERENCIA,
            'privacy:metadata:preference:caixas_disposicao'
        );

        return $collection;
    }

    /**
     * Exporta as preferências do plugin do usuário (disposição da Caixa).
     *
     * @param int $userid usuário
     */
    public static function export_user_preferences(int $userid): void {
        $valor = get_user_preferences(caixas_disposicao::PREFERENCIA, null, $userid);
        if ($valor !== null && $valor !== '') {
            writer::export_user_preference(
                'local_gestaoacademica',
                caixas_disposicao::PREFERENCIA,
                (string) $valor,
                get_string('privacy:metadata:preference:caixas_disposicao', 'local_gestaoacademica')
            );
        }
    }

    /**
     * Contextos com dados do usuário. Todo o domínio do plugin vive no sistema.
     *
     * @param int $userid usuário consultado
     * @return contextlist contextos que contêm dados do usuário
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        if (self::usuario_tem_dados($userid)) {
            $contextlist->add_system_context();
        }
        return $contextlist;
    }

    /**
     * Usuários com dados no contexto. O plugin só tem dados no sistema.
     *
     * @param userlist $userlist lista a preencher
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;

        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        foreach (self::TABELAS_COM_USERID as $tabela) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabela}}", []);
        }

        foreach (self::TABELAS_FLUXO_ANONIMIZAR as $tabela) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {{$tabela}}", []);
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $userlist->add_from_sql('usermodified', "SELECT usermodified FROM {{$tabela}}", []);
        }
        // Acompanhante do informe fora do fluxo (§11).
        $userlist->add_from_sql('acompanhanteid',
            'SELECT acompanhanteid FROM {local_gestaoacademica_enquete} WHERE acompanhanteid > 0', []);

        $ids = array_merge(publicacoes::usuarios_citados(), informes::avaliados_citados());
        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
                    $ids = array_merge($ids, self::ids_json($registro->{$campo}));
                }
            }
        }
        $userlist->add_users(array_values(array_unique($ids)));
    }

    /**
     * Exporta os dados do usuário no contexto de sistema.
     *
     * @param approved_contextlist $contextlist contextos aprovados
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        if (!self::tem_contexto_sistema($contextlist)) {
            return;
        }

        $userid = (int) $contextlist->get_user()->id;
        $plugin = get_string('pluginname', 'local_gestaoacademica');
        $escritor = writer::with_context(\context_system::instance());

        // Caixas do usuário.
        $caixas = $DB->get_records('local_gestaoacademica_caixa', ['userid' => $userid], 'id');
        if ($caixas) {
            $enquetes = self::enquetes_por_ids(array_column($caixas, 'enqueteid'));
            $dados = [];
            foreach ($caixas as $caixa) {
                $enquete = $enquetes[$caixa->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->title : '',
                    'codigo' => $enquete ? $enquete->title : '',
                    'caixa' => $caixa->caixa,
                    'criado_em' => transform::datetime($caixa->timecreated),
                    'modificado_em' => transform::datetime($caixa->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:caixas', 'local_gestaoacademica')],
                (object) ['caixas' => $dados]
            );
        }

        // Movimentos do próprio usuário (não expõe ids de terceiros).
        $movimentos = $DB->get_records('local_gestaoacademica_movimento', ['userid' => $userid], 'id');
        if ($movimentos) {
            $enquetes = self::enquetes_por_ids(array_column($movimentos, 'enqueteid'));
            $dados = [];
            foreach ($movimentos as $movimento) {
                $enquete = $enquetes[$movimento->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->title : '',
                    'codigo' => $enquete ? $enquete->title : '',
                    'origem' => $movimento->origem,
                    'destino' => $movimento->destino,
                    'criado_em' => transform::datetime($movimento->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:movimentos', 'local_gestaoacademica')],
                (object) ['movimentos' => $dados]
            );
        }

        // Respostas de enquete.
        $respostas = $DB->get_records('local_gestaoacademica_resposta', ['userid' => $userid], 'id');
        if ($respostas) {
            $enquetes = self::enquetes_por_ids(array_column($respostas, 'enqueteid'));
            $dados = [];
            foreach ($respostas as $resposta) {
                $enquete = $enquetes[$resposta->enqueteid] ?? null;
                $dados[] = (object) [
                    'enquete' => $enquete ? $enquete->title : '',
                    'codigo' => $enquete ? $enquete->title : '',
                    'respostas' => json_decode((string) $resposta->respostas, true) ?: [],
                    'criado_em' => transform::datetime($resposta->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:respostas', 'local_gestaoacademica')],
                (object) ['respostas' => $dados]
            );
        }

        // Respostas de outros usuários às perguntas sobre ele (avaliados da pergunta
        // Likert 5), só as perguntas que o citam e sem identificar quem respondeu.
        $dados = [];
        $likeavaliados = $DB->sql_like('e.campos', ':avaliadosjson');
        $sqlsobre = "SELECT r.id, r.enqueteid, r.respostas, r.timecreated, e.title, e.campos
                       FROM {local_gestaoacademica_resposta} r
                       JOIN {local_gestaoacademica_enquete} e ON e.id = r.enqueteid
                      WHERE r.userid <> :userid AND $likeavaliados
                   ORDER BY r.id";
        foreach ($DB->get_records_sql($sqlsobre, ['userid' => $userid, 'avaliadosjson' => '%"avaliadoids":[%']) as $resposta) {
            $perguntas = informes::perguntas_do_informe((object) ['campos' => $resposta->campos]);
            $valores = json_decode((string) $resposta->respostas, true) ?: [];
            $itenssobre = [];
            foreach ($perguntas as $indice => $pergunta) {
                if (in_array($userid, $pergunta['avaliadoids'] ?? [], true)) {
                    $itenssobre[] = [
                        'enunciado' => $pergunta['enunciado'],
                        'resposta' => $valores[$indice] ?? '',
                    ];
                }
            }
            if ($itenssobre) {
                $dados[] = (object) [
                    'enquete' => (string) $resposta->title,
                    'respostas' => $itenssobre,
                    'criado_em' => transform::datetime($resposta->timecreated),
                ];
            }
        }
        if ($dados) {
            $escritor->export_data(
                [$plugin, get_string('privacy:export:respostas_sobre', 'local_gestaoacademica')],
                (object) ['respostas' => $dados]
            );
        }

        // Listas de presença em que o usuário assina como docente ou encaminhou primeiro.
        $listasassinadas = $DB->get_records_select(
            'local_gestaoacademica_lista_presenca',
            'docenteid = :docenteid OR encaminhadorid = :encaminhadorid',
            ['docenteid' => $userid, 'encaminhadorid' => $userid],
            'id'
        );
        if ($listasassinadas) {
            $dados = [];
            foreach ($listasassinadas as $listaassinada) {
                $enquete = $DB->get_record(
                    'local_gestaoacademica_enquete',
                    ['id' => $listaassinada->enqueteid],
                    'title'
                );
                $dados[] = (object) [
                    'lista' => $enquete ? $enquete->title : '',
                    'papel' => (int) $listaassinada->docenteid === $userid ? 'docente' : 'encaminhador',
                    'acesso_irregular' => !empty($listaassinada->acessoirregular) ? 'Sim' : 'Não',
                    'docente_ausente' => !empty($listaassinada->docenteausente) ? 'Sim' : 'Não',
                    'criado_em' => transform::datetime($listaassinada->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:listas_presenca', 'local_gestaoacademica')],
                (object) ['listas' => $dados]
            );
        }

        // Notas da avaliação da aprendizagem lançadas sobre o próprio usuário.
        $notasavaliacao = $DB->get_records('local_gestaoacademica_avaliacao_nota', ['userid' => $userid], 'id');
        if ($notasavaliacao) {
            $dados = [];
            foreach ($notasavaliacao as $notaavaliacao) {
                $unidade = $DB->get_field(
                    'local_gestaoacademica_unidade_curricular',
                    'title',
                    ['id' => $notaavaliacao->unidadecurricularid]
                );
                $avaliacao = (int) $notaavaliacao->avaliacaoid > 0
                    ? $DB->get_field(
                        'local_gestaoacademica_curriculo_avaliacao',
                        'title',
                        ['id' => $notaavaliacao->avaliacaoid]
                    )
                    : null;
                $dados[] = (object) [
                    'unidade' => $unidade ?: '',
                    'avaliacao' => $avaliacao ?: '',
                    'nota' => $notaavaliacao->nota === null ? '' : (string) $notaavaliacao->nota,
                    'criado_em' => transform::datetime($notaavaliacao->timecreated),
                    'modificado_em' => transform::datetime($notaavaliacao->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:avaliacao_notas', 'local_gestaoacademica')],
                (object) ['notas' => $dados]
            );
        }

        // Habilidades estimadas pelo modelo de TRI para o próprio usuário.
        $thetas = $DB->get_records('local_gestaoacademica_tri_pessoa', ['userid' => $userid], 'id');
        if ($thetas) {
            $dados = [];
            foreach ($thetas as $theta) {
                $questionario = (int) $theta->quizid > 0
                    ? $DB->get_field('quiz', 'name', ['id' => $theta->quizid])
                    : null;
                $dados[] = (object) [
                    'questionario' => $questionario ?: '',
                    'modelo' => $theta->modelo,
                    'theta' => (string) $theta->theta,
                    'erro_padrao' => $theta->erropadrao === null ? '' : (string) $theta->erropadrao,
                    'itens' => (int) $theta->nitens,
                    'calibrado_em' => (int) $theta->calibradoem
                        ? transform::datetime($theta->calibradoem)
                        : null,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:tri_thetas', 'local_gestaoacademica')],
                (object) ['habilidades' => $dados]
            );
        }

        // Habilidades estimadas por tentativa (medidas repetidas da TRI).
        $medidastri = $DB->get_records(
            'local_gestaoacademica_tri_medida',
            ['userid' => $userid],
            'timeconcluida ASC, id ASC'
        );
        if ($medidastri) {
            $dados = [];
            foreach ($medidastri as $medidatri) {
                $questionario = (int) $medidatri->quizid > 0
                    ? $DB->get_field('quiz', 'name', ['id' => $medidatri->quizid])
                    : null;
                $dados[] = (object) [
                    'questionario' => $questionario ?: '',
                    'tentativa' => (int) $medidatri->attemptid,
                    'modelo' => $medidatri->modelo,
                    'theta' => (string) $medidatri->theta,
                    'erro_padrao' => $medidatri->erropadrao === null ? '' : (string) $medidatri->erropadrao,
                    'itens' => (int) $medidatri->nitens,
                    'acertos' => (int) $medidatri->acertos,
                    'concluida_em' => (int) $medidatri->timeconcluida
                        ? transform::datetime($medidatri->timeconcluida)
                        : null,
                    'calibrado_em' => (int) $medidatri->calibradoem
                        ? transform::datetime($medidatri->calibradoem)
                        : null,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:tri_medidas', 'local_gestaoacademica')],
                (object) ['habilidades_por_tentativa' => $dados]
            );
        }

        // Pareceres de neuroaprendizagem registrados sobre o próprio usuário.
        $pareceresneuro = $DB->get_records('local_gestaoacademica_neuro_parecer', ['userid' => $userid], 'id');
        if ($pareceresneuro) {
            $dados = [];
            foreach ($pareceresneuro as $parecerneuro) {
                $dados[] = (object) [
                    'parecer' => $parecerneuro->parecer,
                    'data' => (int) $parecerneuro->data > 0 ? transform::datetime($parecerneuro->data) : '',
                    'criado_em' => transform::datetime($parecerneuro->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:neuro_pareceres', 'local_gestaoacademica')],
                (object) ['pareceres' => $dados]
            );
        }
        // Pareceres cognitivos orientados por evidência, com as revisões.
        $parecerescognitivos = $DB->get_records(
            'local_gestaoacademica_cognitivo_parecer',
            ['userid' => $userid],
            'id'
        );
        if ($parecerescognitivos) {
            $dados = [];
            foreach ($parecerescognitivos as $parecercognitivo) {
                $evidencias = json_decode((string) $parecercognitivo->evidencias, true);
                $resumo = null;
                if (is_array($evidencias)) {
                    $resumo = (object) [
                        'funcao' => (string) ($evidencias['resumo_funcao']['nome'] ?? ''),
                        'percentual' => $evidencias['resumo_funcao']['percentual'] ?? null,
                        'respostas' => $evidencias['resumo_funcao']['respostas'] ?? null,
                        'indicio' => $evidencias['indicio']['tipo'] ?? '',
                    ];
                }
                $revisoes = $DB->get_records(
                    'local_gestaoacademica_cognitivo_parecer_rev',
                    ['parecerid' => $parecercognitivo->id],
                    'id'
                );
                $historico = [];
                foreach ($revisoes as $revisao) {
                    $historico[] = (object) [
                        'interpretacao' => $revisao->interpretacao,
                        'tipo_indicio' => $revisao->tipoindicio,
                        'substituida_em' => transform::datetime($revisao->timecreated),
                    ];
                }
                $dados[] = (object) [
                    'funcao' => (string) ($parecercognitivo->funcaoid > 0 ? $parecercognitivo->funcaoid : ''),
                    'tipo_indicio' => (string) $parecercognitivo->tipoindicio,
                    'interpretacao' => (string) $parecercognitivo->interpretacao,
                    'encaminhamentos' => (string) $parecercognitivo->encaminhamentos,
                    'encaminhamento_outro' => (string) $parecercognitivo->encaminhamentooutro,
                    'status' => (string) $parecercognitivo->status,
                    'evidencias' => $resumo,
                    'criado_em' => transform::datetime($parecercognitivo->timecreated),
                    'alterado_em' => transform::datetime($parecercognitivo->timemodified),
                    'revisoes' => $historico,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:cognitivo_pareceres', 'local_gestaoacademica')],
                (object) ['pareceres_cognitivos' => $dados]
            );
        }

        // Situação acadêmica atribuída pela gestão ao próprio usuário.
        $situacoeshistorico = $DB->get_records('local_gestaoacademica_historico_status', ['userid' => $userid], 'id');
        if ($situacoeshistorico) {
            $dados = [];
            foreach ($situacoeshistorico as $situacaohistorico) {
                $dados[] = (object) [
                    'tipo' => $situacaohistorico->tiporef,
                    'referencia' => (int) $situacaohistorico->refid,
                    'situacao' => $situacaohistorico->status,
                    'observacao' => (string) $situacaohistorico->observacao,
                    'modificado_em' => transform::datetime($situacaohistorico->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:historico_situacao', 'local_gestaoacademica')],
                (object) ['situacoes' => $dados]
            );
        }

        // Vínculos do usuário com ocupações e setores.
        $vinculos = $DB->get_records('local_gestaoacademica_vinculo', ['userid' => $userid], 'id');
        if ($vinculos) {
            $dados = [];
            foreach ($vinculos as $vinculo) {
                $dados[] = (object) [
                    'ocupacoes' => self::nomes_por_ids(
                        'local_gestaoacademica_ocupacao',
                        self::ids_json($vinculo->ocupacaoids)
                    ),
                    'setores' => self::nomes_por_ids(
                        'local_gestaoacademica_setor',
                        self::ids_json($vinculo->setorids)
                    ),
                    'criado_em' => transform::datetime($vinculo->timecreated),
                    'modificado_em' => transform::datetime($vinculo->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:vinculos', 'local_gestaoacademica')],
                (object) ['vinculos' => $dados]
            );
        }

        // Grupos, turmas e subturmas em que o usuário está vinculado (sem os demais ids).
        $participacoes = [
            'local_gestaoacademica_grupo' => 'userids',
            'local_gestaoacademica_turma' => 'userids',
            'local_gestaoacademica_subturma' => 'userids',
        ];
        foreach ($participacoes as $tabela => $campo) {
            $registros = self::registros_com_usuario_em_json($tabela, $campo, $userid);
            if (!$registros) {
                continue;
            }
            $rotulo = match ($tabela) {
                'local_gestaoacademica_grupo' => 'privacy:export:grupos',
                'local_gestaoacademica_turma' => 'privacy:export:turmas',
                default => 'privacy:export:subturmas',
            };
            $dados = [];
            foreach ($registros as $registro) {
                $dados[] = (object) [
                    'nome' => $registro->title,
                    'codigo' => $registro->title,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string($rotulo, 'local_gestaoacademica')],
                (object) ['registros' => $dados]
            );
        }

        // Avisos que citam o usuário nas linhas do post.
        $publicacoes = publicacoes::publicacoes_do_usuario($userid);
        if ($publicacoes) {
            $dados = [];
            foreach ($publicacoes as $publicacao) {
                $dados[] = (object) [
                    'codigo' => $publicacao['title'],
                    'texto' => $publicacao['texto'],
                    'criado_em' => transform::datetime($publicacao['timecreated']),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:publicacoes', 'local_gestaoacademica')],
                (object) ['publicacoes' => $dados]
            );
        }

        // Registros criados ou alterados pelo usuário (apenas tabela e id).
        $alterados = [];
        foreach ($DB->get_records('local_gestaoacademica_enquete', ['acompanhanteid' => $userid], 'id', 'id')
                as $registro) {
            // Informe sem fluxo que o usuário acompanha (§11).
            $alterados[] = (object) ['tabela' => 'local_gestaoacademica_enquete', 'id' => (int) $registro->id,
                'papel' => 'acompanhante'];
        }
        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            foreach ($DB->get_records($tabela, ['usermodified' => $userid], 'id', 'id') as $registro) {
                $alterados[] = (object) ['tabela' => $tabela, 'id' => (int) $registro->id];
            }
        }
        if ($alterados) {
            $escritor->export_data(
                [$plugin, get_string('privacy:export:registros_alterados', 'local_gestaoacademica')],
                (object) ['registros' => $alterados]
            );
        }

        // Tarefas do fluxo em que o usuário é responsável: no tipo (modalidade) e na
        // etapa da enquete (snapshot), com o andamento.
        $tarefas = $DB->get_records('local_gestaoacademica_enquete_tarefa', ['userid' => $userid], 'ordem ASC, id ASC');
        if ($tarefas) {
            $dados = [];
            foreach ($tarefas as $tarefa) {
                $dados[] = (object) [
                    'tipo' => $tarefa->tipo,
                    'ordem' => (int) $tarefa->ordem,
                    'local' => 'tipo de enquete #' . (int) $tarefa->tipoid,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:tarefas', 'local_gestaoacademica')],
                (object) ['tarefas' => $dados]
            );
        }
        $etapas = $DB->get_records('local_gestaoacademica_enquete_etapa', ['userid' => $userid], 'enqueteid, ordem');
        if ($etapas) {
            $dados = [];
            foreach ($etapas as $etapa) {
                $dados[] = (object) [
                    'enquete' => '#' . (int) $etapa->enqueteid,
                    'tipo' => $etapa->tipo,
                    'ordem' => (int) $etapa->ordem,
                    'situacao' => $etapa->situacao,
                    'concluida_em' => (int) $etapa->timeconcluida
                        ? transform::datetime($etapa->timeconcluida)
                        : null,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:etapas', 'local_gestaoacademica')],
                (object) ['etapas' => $dados]
            );
        }

        // Conteúdos importados pelo usuário, com os capítulos e os
        // conteúdos curriculares relacionados.
        $livros = $DB->get_records(
            'local_gestaoacademica_livro_digital',
            ['userid' => $userid],
            'timemodified DESC, id DESC'
        );
        if ($livros) {
            $dados = [];
            foreach ($livros as $livro) {
                $capitulos = $DB->get_records(
                    'local_gestaoacademica_livro_capitulo',
                    ['livroid' => $livro->id],
                    'ordem ASC, id ASC'
                );
                $capitulosdados = [];
                foreach ($capitulos as $capitulo) {
                    $relacoes = $DB->get_records(
                        'local_gestaoacademica_livro_capitulo_conteudo',
                        ['capituloid' => $capitulo->id],
                        'id ASC'
                    );
                    $relacionados = [
                        'conteudos' => [],
                        'unidades' => [],
                        'ementas' => [],
                        'avaliacoes' => [],
                    ];
                    $mapa = [
                        'conteudo' => ['conteudos', 'local_gestaoacademica_unidade_curricular_elemento'],
                        'unidade' => ['unidades', 'local_gestaoacademica_unidade_curricular'],
                        'ementa' => ['ementas', 'local_gestaoacademica_unidade_curricular_ementa'],
                        'avaliacao' => ['avaliacoes', 'local_gestaoacademica_curriculo_avaliacao'],
                    ];
                    foreach ($relacoes as $relacao) {
                        $tipo = (string) ($relacao->tiporelacao ?? 'conteudo');
                        if (!isset($mapa[$tipo])) {
                            continue;
                        }
                        $refid = (int) ($relacao->relacaoid ?? 0);
                        if ($refid <= 0) {
                            $refid = (int) ($relacao->conteudoid ?? 0);
                        }
                        [$chave, $tabela] = $mapa[$tipo];
                        $titulo = $DB->get_field($tabela, 'title', ['id' => $refid]);
                        if ($titulo !== false) {
                            $relacionados[$chave][] = $titulo;
                        }
                    }
                    $capitulosdados[] = (object) [
                        'titulo' => $capitulo->titulo,
                        'ordem' => (int) $capitulo->ordem,
                        'conteudos' => $relacionados['conteudos'],
                        'unidades' => $relacionados['unidades'],
                        'ementas' => $relacionados['ementas'],
                        'avaliacoes' => $relacionados['avaliacoes'],
                    ];
                }
                $dados[] = (object) [
                    'titulo' => $livro->title,
                    'nome' => $livro->nome,
                    'arquivo' => $livro->filename,
                    'criado_em' => transform::datetime($livro->timecreated),
                    'modificado_em' => transform::datetime($livro->timemodified),
                    'capitulos' => $capitulosdados,
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:livro_digital', 'local_gestaoacademica')],
                (object) ['livros' => $dados]
            );
        }

        // Seleções de texto criadas pelo usuário, com o livro de origem e os
        // itens curriculares relacionados.
        $selecoestexto = $DB->get_records(
            'local_gestaoacademica_livro_selecao',
            ['userid' => $userid],
            'timemodified DESC, id DESC'
        );
        if ($selecoestexto) {
            $mapaselecao = [
                'conteudo' => ['conteudos', 'local_gestaoacademica_unidade_curricular_elemento'],
                'unidade' => ['unidades', 'local_gestaoacademica_unidade_curricular'],
                'ementa' => ['ementas', 'local_gestaoacademica_unidade_curricular_ementa'],
                'avaliacao' => ['avaliacoes', 'local_gestaoacademica_curriculo_avaliacao'],
            ];
            $dados = [];
            foreach ($selecoestexto as $selecaotexto) {
                $relacionados = [
                    'conteudos' => [],
                    'unidades' => [],
                    'ementas' => [],
                    'avaliacoes' => [],
                ];
                $relacoesselecao = $DB->get_records(
                    'local_gestaoacademica_livro_selecao_relacao',
                    ['selecaoid' => $selecaotexto->id],
                    'id ASC'
                );
                foreach ($relacoesselecao as $relacaoselecao) {
                    $tiposelecao = (string) ($relacaoselecao->tiporelacao ?? 'conteudo');
                    if (!isset($mapaselecao[$tiposelecao])) {
                        continue;
                    }
                    [$chaveselecao, $tabelaselecao] = $mapaselecao[$tiposelecao];
                    $tituloselecao = $DB->get_field(
                        $tabelaselecao,
                        'title',
                        ['id' => (int) $relacaoselecao->relacaoid]
                    );
                    if ($tituloselecao !== false) {
                        $relacionados[$chaveselecao][] = $tituloselecao;
                    }
                }
                $livroselecao = $DB->get_record(
                    'local_gestaoacademica_livro_digital',
                    ['id' => $selecaotexto->livroid],
                    'id, title, nome'
                );
                $dados[] = (object) [
                    'livro' => $livroselecao ? $livroselecao->nome : '',
                    'codigo_livro' => $livroselecao ? $livroselecao->title : '',
                    'titulo' => $selecaotexto->titulo,
                    'texto' => $selecaotexto->texto,
                    'inicio' => (int) $selecaotexto->inicio,
                    'fim' => (int) $selecaotexto->fim,
                    'conteudos' => $relacionados['conteudos'],
                    'unidades' => $relacionados['unidades'],
                    'ementas' => $relacionados['ementas'],
                    'avaliacoes' => $relacionados['avaliacoes'],
                    'criada_em' => transform::datetime($selecaotexto->timecreated),
                    'modificada_em' => transform::datetime($selecaotexto->timemodified),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:livro_selecao', 'local_gestaoacademica')],
                (object) ['selecoes' => $dados]
            );
        }

        // Trilha de auditoria do próprio usuário. O payload gravado (dados) não é
        // exportado porque guarda ids de terceiros; a ação em si é o dado do usuário.
        $auditorias = $DB->get_records(
            'local_gestaoacademica_auditoria',
            ['userid' => $userid],
            'timecreated DESC, id DESC'
        );
        if ($auditorias) {
            $dados = [];
            foreach ($auditorias as $auditoria) {
                $dados[] = (object) [
                    'acao' => $auditoria->action,
                    'registro' => $auditoria->entity . ' #' . (int) $auditoria->itemid,
                    'descricao' => $auditoria->description,
                    'criado_em' => transform::datetime($auditoria->timecreated),
                ];
            }
            $escritor->export_data(
                [$plugin, get_string('privacy:export:auditoria', 'local_gestaoacademica')],
                (object) ['auditoria' => $dados]
            );
        }
    }

    /**
     * Elimina os dados pessoais de todos os usuários no contexto de sistema.
     *
     * Os cadastros de domínio (grupos, turmas, enquetes) permanecem; apenas as
     * referências a usuários, as caixas, os movimentos, as respostas e os
     * vínculos são removidos/anulados.
     *
     * @param \context $context contexto alvo
     */
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;

        if ($context->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }

        // A gestão de conteúdo tem capítulos e relações filhas; o arquivo ODT também
        // precisa sair antes de a linha do conteúdo ser apagada.
        self::apagar_dependencias_livros_digitais();

        // Inclui parecer e auditoria: as duas guardam userid e já eram apagadas
        // na exclusão por usuário — a exclusão em massa precisa fazer o mesmo.
        foreach (self::TABELAS_COM_USERID as $tabela) {
            $DB->delete_records($tabela);
        }

        // Fluxo: a fila do tipo e o snapshot das etapas são configuração do
        // cadastro. A referência pessoal sai por anonimização; apagar as linhas
        // deixaria todos os tipos sem fila e todos os fluxos sem etapa.
        foreach (self::TABELAS_FLUXO_ANONIMIZAR as $tabela) {
            $DB->set_field($tabela, 'userid', 0);
        }

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                $DB->set_field($tabela, $campo, '[]');
            }
        }

        // A lista de presença fica (é registro da unidade), a referência pessoal sai:
        // docente designado e primeiro encaminhador são colunas de usuário.
        foreach (['docenteid', 'encaminhadorid'] as $campolista) {
            $DB->set_field('local_gestaoacademica_lista_presenca', $campolista, 0);
        }

        // As linhas dos avisos guardam pessoa, ocupação e unidade pareados.
        publicacoes::remover_usuarios();
        // Avaliados gravados por pergunta Likert nas modalidades e snapshots.
        informes::remover_avaliado();

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $DB->set_field($tabela, 'usermodified', 0);
        }
        $DB->set_field('local_gestaoacademica_enquete', 'acompanhanteid', 0);
    }

    /**
     * Elimina os dados pessoais de um usuário no contexto de sistema.
     *
     * @param approved_contextlist $contextlist contextos aprovados
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        if (!self::tem_contexto_sistema($contextlist)) {
            return;
        }
        self::apagar_usuario((int) $contextlist->get_user()->id);
    }

    /**
     * Elimina os dados pessoais de uma lista de usuários no contexto de sistema.
     *
     * @param approved_userlist $userlist usuários aprovados
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        if ($userlist->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::apagar_usuario((int) $userid);
        }
    }

    /**
     * Remove as referências e os dados de um usuário.
     *
     * @param int $userid usuário
     */
    private static function apagar_usuario(int $userid): void {
        global $DB;

        self::apagar_dependencias_livros_digitais($userid);

        foreach (self::TABELAS_COM_USERID as $tabela) {
            $DB->delete_records($tabela, ['userid' => $userid]);
        }

        // Fluxo: a etapa ainda pendente do usuário sai, para a enquete não parar
        // na mão de quem não existe mais. As já concluídas e a fila do tipo ficam,
        // com o responsável anonimizado — a posição e a situação são do fluxo, não
        // do usuário, e apagá-las quebraria a configuração e as enquetes em curso.
        $DB->delete_records('local_gestaoacademica_enquete_etapa', [
            'userid' => $userid,
            'situacao' => tarefas::PENDENTE,
        ]);
        foreach (self::TABELAS_FLUXO_ANONIMIZAR as $tabela) {
            $DB->set_field($tabela, 'userid', 0, ['userid' => $userid]);
        }

        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            $DB->set_field($tabela, 'usermodified', 0, ['usermodified' => $userid]);
        }
        $DB->set_field('local_gestaoacademica_enquete', 'acompanhanteid', 0, ['acompanhanteid' => $userid]);

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                self::remover_usuario_do_json($tabela, $campo, $userid);
            }
        }
        informes::remover_avaliado($userid);

        // Lista de presença: a lista permanece como registro da unidade; só a
        // referência ao docente designado e a quem primeiro encaminhou é anulada.
        foreach (['docenteid', 'encaminhadorid'] as $campolista) {
            $DB->set_field(
                'local_gestaoacademica_lista_presenca',
                $campolista,
                0,
                [$campolista => $userid]
            );
        }

        // Avisos: tira as linhas do usuário e rerrenderiza o texto.
        publicacoes::remover_usuario($userid);
    }

    /**
     * Remove capítulos, relações e arquivos dos conteúdos.
     *
     * A linha do livro é apagada pela lista `TABELAS_COM_USERID`; as filhas e o
     * ODT ficam aqui, antes, para não deixar registros órfãos nem arquivo em
     * moodledata. Com `$userid = 0` alcança todos os livros.
     *
     * @param int $userid usuário ou 0 para todos
     */
    private static function apagar_dependencias_livros_digitais(int $userid = 0): void {
        global $DB;

        $condicoes = $userid > 0 ? ['userid' => $userid] : [];
        $livros = $DB->get_records('local_gestaoacademica_livro_digital', $condicoes, '', 'id');
        if (!$livros) {
            return;
        }

        $ids = array_map('intval', array_keys($livros));
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'livro');

        // Seleções dos livros alcançados e também as criadas pelo próprio
        // usuário em livro de outra pessoa (o registro pessoal sai junto).
        $condicaoselecao = "livroid $insql";
        $paramsselecao = $params;
        if ($userid > 0) {
            $condicaoselecao .= ' OR userid = :selecaouser';
            $paramsselecao['selecaouser'] = $userid;
        }
        $selecoes = $DB->get_records_select(
            'local_gestaoacademica_livro_selecao',
            $condicaoselecao,
            $paramsselecao,
            '',
            'id'
        );
        if ($selecoes) {
            $selecaoids = array_map('intval', array_keys($selecoes));
            [$sinsql, $sparams] = $DB->get_in_or_equal($selecaoids, SQL_PARAMS_NAMED, 'selecao');
            $DB->delete_records_select(
                'local_gestaoacademica_livro_selecao_relacao',
                "selecaoid $sinsql",
                $sparams
            );
            $DB->delete_records_select(
                'local_gestaoacademica_livro_selecao',
                "id $sinsql",
                $sparams
            );
        }

        $capitulos = $DB->get_records_select(
            'local_gestaoacademica_livro_capitulo',
            "livroid $insql",
            $params,
            '',
            'id'
        );
        if ($capitulos) {
            $capituloids = array_map('intval', array_keys($capitulos));
            [$cinsql, $cparams] = $DB->get_in_or_equal($capituloids, SQL_PARAMS_NAMED, 'capitulo');
            $DB->delete_records_select(
                'local_gestaoacademica_livro_capitulo_conteudo',
                "capituloid $cinsql",
                $cparams
            );
            $DB->delete_records_select('local_gestaoacademica_livro_capitulo', "id $cinsql", $cparams);
        }

        $fs = get_file_storage();
        $contextid = \context_system::instance()->id;
        foreach ($ids as $id) {
            $fs->delete_area_files($contextid, 'local_gestaoacademica', 'livro', $id);
        }
    }

    /**
     * Verifica se o usuário aparece em alguma tabela do plugin.
     *
     * @param int $userid usuário
     * @return bool
     */
    private static function usuario_tem_dados(int $userid): bool {
        global $DB;

        foreach (self::TABELAS_COM_USERID as $tabela) {
            if ($DB->record_exists($tabela, ['userid' => $userid])) {
                return true;
            }
        }

        foreach (self::TABELAS_FLUXO_ANONIMIZAR as $tabela) {
            if ($DB->record_exists($tabela, ['userid' => $userid])) {
                return true;
            }
        }

        if ($DB->record_exists('local_gestaoacademica_enquete', ['acompanhanteid' => $userid])) {
            return true;
        }
        foreach (self::TABELAS_COM_USUARIO_MODIFICADOR as $tabela) {
            if ($DB->record_exists($tabela, ['usermodified' => $userid])) {
                return true;
            }
        }

        foreach (self::CAMPOS_JSON_USUARIOS as $tabela => $campos) {
            foreach ($campos as $campo) {
                foreach ($DB->get_records($tabela, null, '', 'id, ' . $campo) as $registro) {
                    if (in_array($userid, self::ids_json($registro->{$campo}), true)) {
                        return true;
                    }
                }
            }
        }

        return publicacoes::usuario_citado($userid) || in_array($userid, informes::avaliados_citados(), true);
    }

    /**
     * Remove um id de uma lista JSON, preservando os demais.
     *
     * @param string $tabela tabela
     * @param string $campo coluna JSON
     * @param int $userid usuário a remover
     */
    private static function remover_usuario_do_json(string $tabela, string $campo, int $userid): void {
        // Sem `usermodified`: a exclusão por privacidade não é uma edição do
        // cadastro, então a cascata compartilhada grava só a coluna JSON.
        comum::remover_id_json($tabela, $campo, $userid);
    }

    /**
     * Registros de uma tabela em que o usuário aparece em uma coluna JSON.
     *
     * @param string $tabela tabela
     * @param string $campo coluna JSON
     * @param int $userid usuário
     * @return array registros com id, name e title
     */
    private static function registros_com_usuario_em_json(string $tabela, string $campo, int $userid): array {
        global $DB;

        $registros = [];
        foreach ($DB->get_records($tabela, null, 'title ASC', 'id, title, ' . $campo) as $registro) {
            if (in_array($userid, self::ids_json($registro->{$campo}), true)) {
                $registros[] = $registro;
            }
        }
        return $registros;
    }

    /**
     * Enquetes por id, com nome e código.
     *
     * @param array $ids ids de enquete
     * @return array id => registro
     */
    private static function enquetes_por_ids(array $ids): array {
        global $DB;

        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (!$ids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        return $DB->get_records_select('local_gestaoacademica_enquete', "id {$sql}", $params, '', 'id, title');
    }

    /**
     * Nomes de registros por id.
     *
     * @param string $tabela tabela
     * @param array $ids ids
     * @return string[] id => nome
     */
    private static function nomes_por_ids(string $tabela, array $ids): array {
        global $DB;

        $ids = array_values(array_unique($ids));
        if (!$ids) {
            return [];
        }
        [$sql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $nomes = $DB->get_records_select_menu($tabela, "id {$sql}", $params, '', 'id, title');
        return array_values($nomes);
    }

    /**
     * Converte uma coluna JSON em ids inteiros positivos.
     *
     * @param string|null $valor JSON
     * @return int[]
     */
    private static function ids_json(?string $valor): array {
        $ids = json_decode((string) $valor, true);
        if (!is_array($ids)) {
            return [];
        }
        return array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
    }

    /**
     * O contexto de sistema foi aprovado para a exportação/eliminação?
     *
     * @param approved_contextlist $contextlist contextos aprovados
     * @return bool
     */
    private static function tem_contexto_sistema(approved_contextlist $contextlist): bool {
        foreach ($contextlist->get_contexts() as $contexto) {
            if ($contexto->contextlevel === CONTEXT_SYSTEM) {
                return true;
            }
        }
        return false;
    }
}
