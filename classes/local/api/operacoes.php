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

namespace local_gestaoacademica\local\api;

use local_gestaoacademica\local\capabilities;

/**
 * Mapa canônico de ações da API e da capability exigida por cada uma (§14).
 *
 * A entrada `null` indica operação sem capability global; REGISTRO marca as
 * operações cuja autorização depende do alvo e é validada pelo serviço. O
 * roteador não aceita ação fora deste mapa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class operacoes {
    /** Autorização depende do registro e é aplicada pelo serviço da operação. */
    public const REGISTRO = '__autorizacao_por_registro__';

    /**
     * Devolve o mapa ação => capability.
     *
     * @return array<string, string|null>
     */
    public static function mapa(): array {
        return [
        // Acesso: qualquer usuário logado pode preencher e enviar os cinco fluxos
        // pelo formulário alternativo da seção Acesso (§15). As leituras abaixo são
        // as listas que esses formulários precisam (tipos, modalidades, grupos, pessoas,
        // estrutura, unidades e programação); o `switch` reforça que, sem manage, só
        // o registro novo é gravado — cadastrar ou editar as etapas continua exigindo
        // a capability de escrita.
        'listar' => null,
        'detalhar' => capabilities::VIEW,
        'usuarios_buscar' => null,
        'coortes' => capabilities::VIEW,
        'proximo_codigo' => capabilities::VIEW,
        'usuarios_grupos' => capabilities::VIEW,
        'usuarios_turmas' => capabilities::VIEW,
        'usuarios_subturmas' => capabilities::VIEW,
        'salvar' => capabilities::MANAGE,
        'excluir' => capabilities::MANAGE,
        // Exclusão em lote da lista de Cadastrados (subturma): os ids marcados vão
        // na mesma transação, com uma linha de auditoria para o lote.
        'excluir_lote' => capabilities::MANAGE,
        'previa' => capabilities::MANAGE,
        'exportar' => capabilities::VIEW,
        'modalidade' => capabilities::MANAGE,
        'importar' => capabilities::MANAGE,
        'fluxo_tipo_listar' => null,
        'fluxo_tipo_salvar' => capabilities::MANAGE,
        'fluxo_tipo_excluir' => capabilities::MANAGE,
        'informe_modalidade_listar' => null,
        'informe_modalidade_salvar' => capabilities::MANAGE,
        'informe_modalidade_excluir' => capabilities::MANAGE,
        // Turmas para escolher os avaliados do formulário do tipo Enquete: o serviço
        // recorta pelo alcance (com view todas; sem ela, as turmas do usuário).
        'informe_avaliados_turmas' => null,
        'informe_modalidade_texto_listar' => null,
        // O detalhe é do card de Cadastrados da gestão, como o da modalidade de
        // enquete e o da modalidade de aviso.
        'informe_modalidade_texto_detalhar' => capabilities::MANAGE,
        'informe_modalidade_texto_salvar' => capabilities::MANAGE,
        'informe_modalidade_texto_excluir' => capabilities::MANAGE,
        'informe_proximo_codigo' => null,
        // Os informes cadastrados são da gestão (§11): o card da lista só aparece com manage.
        'informe_listar' => capabilities::MANAGE,
        'informe_detalhar' => capabilities::VIEW,
        'informe_salvar' => null,
        // Um informe por usuário da subturma (fora do fluxo): só cria registros
        // novos, como o informe_salvar sem manage; a guarda é o serviço.
        'informe_salvar_lote' => null,
        'informe_excluir' => capabilities::MANAGE,
        // Troca de informações do informe durante a análise: quem autoriza é a etapa
        // atual do fluxo e o criador do informe, checados no serviço (§11).
        'informe_reenvio_listar' => null,
        'informe_reenviar' => null,
        'informe_campos_acompanhante' => null,
        'informe_campos_acompanhante_salvar' => null,
        // Marcar a check-list não tem capability própria: quem autoriza é a etapa atual
        // do fluxo, como na Análise, no Arquivo e na Caixa (§15).
        // Check-list do informe e do aviso: a autorização é a etapa atual do
        // fluxo (responsável pela análise), checada no serviço.
        'checklist_atualizar' => null,
        // Leitura da check-list do informe no modal da Caixa: a guarda é o registro
        // (`informes::pode_ver`), como o anexo.
        'checklist_obter' => null,
        // Classificador de itens avaliativos (Corpo docente): ler os bancos e as
        // questões com view, gravar as relações com manage.
        'classificador_categorias' => capabilities::VIEW,
        'classificador_questoes' => capabilities::VIEW,
        'classificador_questao' => capabilities::VIEW,
        'classificador_funcoes' => capabilities::VIEW,
        'classificador_relacoes' => capabilities::VIEW,
        'classificador_exportar' => capabilities::VIEW,
        'classificador_modelo' => capabilities::VIEW,
        'classificador_previa' => capabilities::MANAGE,
        'classificador_importar' => capabilities::MANAGE,
        'classificador_relacionar' => capabilities::MANAGE,
        // Detalhe da modalidade de fluxo e do registro do fluxo (Cadastrados da gestão).
        'enquete_detalhar' => capabilities::VIEW,
        // Painel executivo: lê os mesmos resumos do Relatório.
        'dashboard_resumo' => capabilities::VIEW,
        // Alertas de frequência com nome, curso, turma e subturma (card Alertas da Caixa).
        'alertas_frequencia_listar' => capabilities::VIEW,
        // Unidades didáticas nos 5 últimos eventos (card Alertas da Caixa): sem
        // capability — o serviço recorta pelo perfil (docente só as unidades dele).
        'alertas_unidades_listar' => null,
        'relatorio_listar' => capabilities::VIEW,
        // Relatórios por estudante: leitura com view, parecer com manage.
        // Relatórios por estudante: a leitura abre também para quem tem designação em
        // vigor, que é o perfil do docente no Relatório (§15).
        'neuro_usuarios' => capabilities::RELATORIOS_DISCENTE,
        'neuro_relatorio' => capabilities::RELATORIOS_DISCENTE,
        'neuro_evidencias' => capabilities::RELATORIOS_DISCENTE,
        'neuro_item' => capabilities::RELATORIOS_DISCENTE,
        'neuro_parecer_salvar' => capabilities::MANAGE,
        // Parecer cognitivo orientado por evidência: leitura das evidências e da
        // lista com a mesma leitura do relatório; a gravação é de escrita (`manage`)
        // e o texto é sempre do professor (§9 e §10).
        'cognitivo_parecer_evidencias' => capabilities::RELATORIOS_DISCENTE,
        'cognitivo_parecer_listar' => capabilities::RELATORIOS_DISCENTE,
        'cognitivo_parecer_salvar' => capabilities::MANAGE,
        'cognitivo_parecer_status' => capabilities::MANAGE,
        'cognitivo_parecer_excluir' => capabilities::MANAGE,
        'questionarios_relatorio' => capabilities::RELATORIOS_DISCENTE,
        'relatorio_registro' => capabilities::VIEW,
        // Relatório por discente das listas de presença (card Relatório em PDF).
        'relatorio_lista_discentes' => capabilities::VIEW,
        'relatorio_lista_discente' => capabilities::VIEW,
        'relatorio_lista_unidade' => capabilities::VIEW,
        'relatorio_lista_docentes' => capabilities::VIEW,
        'relatorio_lista_docente' => capabilities::VIEW,
        // Retificação da presença do discente (Relatório por discente): escrita.
        'lista_presenca_retificar' => capabilities::MANAGE,
        // Programação: detalhe somente leitura dos dias, eventos e unidades.
        'relatorio_programacao' => capabilities::VIEW,
        // Curso acadêmico: vínculo, PPC, currículo, unidades, avaliações e perfil.
        'relatorio_curso' => capabilities::VIEW,
        // Lista de cursos do Relatório de curso (atalho da Gestão curricular), sem o resto do relatório.
        'relatorio_cursos' => capabilities::VIEW,
        // Currículo embutido na página do curso: o serviço valida matrícula e escopo Moodle.
        'relatorio_curriculo_embutido' => null,
        // Explorador de competências: só leitura do grafo curricular (§1).
        'explorador_iniciar' => capabilities::RELATORIOS_COMUM,
        'explorador_expandir' => capabilities::RELATORIOS_COMUM,
        'explorador_buscar' => capabilities::RELATORIOS_COMUM,
        'explorador_tudo' => capabilities::RELATORIOS_COMUM,
        // Autorizações: matriz de visibilidade dos botões por perfil (§15).
        'autorizacao_listar' => capabilities::VIEW,
        'autorizacao_salvar' => capabilities::MANAGE,
        'estrutura_listar' => null,
        'estrutura_detalhar' => capabilities::VIEW,
        'estrutura_salvar' => capabilities::MANAGE,
        'estrutura_excluir' => capabilities::MANAGE,
        'estrutura_proximo_codigo' => capabilities::VIEW,
        'especialidade_listar' => capabilities::VIEW,
        'especialidade_detalhar' => capabilities::VIEW,
        'especialidade_proximo_codigo' => capabilities::VIEW,
        'especialidade_salvar' => capabilities::MANAGE,
        'especialidade_excluir' => capabilities::MANAGE,
        // Legenda é leitura do Acesso ao diário de instrução e à lista de presença
        // (fatos observados e motivos de ausência), aberto a qualquer usuário
        // logado como os demais formulários de Acesso (§12).
        'legenda_listar' => null,
        'legenda_categoria_listar' => capabilities::VIEW,
        'legenda_categoria_proximo_codigo' => capabilities::VIEW,
        'legenda_categoria_salvar' => capabilities::MANAGE,
        'legenda_categoria_excluir' => capabilities::MANAGE,
        'legenda_proximo_codigo' => capabilities::VIEW,
        'legenda_salvar' => capabilities::MANAGE,
        'legenda_excluir' => capabilities::MANAGE,
        // Metodologia didática: cadastro simples com o passo a passo em HTML.
        'metodologia_listar' => capabilities::VIEW,
        'metodologia_detalhar' => capabilities::VIEW,
        'metodologia_proximo_codigo' => capabilities::VIEW,
        'metodologia_salvar' => capabilities::MANAGE,
        'metodologia_excluir' => capabilities::MANAGE,
        // Modalidade de competência: cadastro de apoio das competências.
        'competencia_modalidade_listar' => capabilities::VIEW,
        'competencia_modalidade_detalhar' => capabilities::VIEW,
        'competencia_modalidade_proximo_codigo' => capabilities::VIEW,
        'competencia_modalidade_salvar' => capabilities::MANAGE,
        'competencia_modalidade_excluir' => capabilities::MANAGE,
        'configuracao_cognitiva_listar' => capabilities::VIEW,
        'configuracao_cognitiva_detalhar' => capabilities::VIEW,
        'configuracao_cognitiva_proximo_codigo' => capabilities::VIEW,
        'configuracao_cognitiva_salvar' => capabilities::MANAGE,
        'configuracao_cognitiva_excluir' => capabilities::MANAGE,
        'caracteristica_social_listar' => capabilities::VIEW,
        'caracteristica_social_detalhar' => capabilities::VIEW,
        'caracteristica_social_proximo_codigo' => capabilities::VIEW,
        'caracteristica_social_salvar' => capabilities::MANAGE,
        'caracteristica_social_excluir' => capabilities::MANAGE,
        'perfil_social_listar' => capabilities::VIEW,
        'perfil_social_detalhar' => capabilities::VIEW,
        'perfil_social_proximo_codigo' => capabilities::VIEW,
        'perfil_social_salvar' => capabilities::MANAGE,
        'perfil_social_excluir' => capabilities::MANAGE,
        // Designação: usuário docente, unidades didáticas e período de vigência.
        'docencia_listar' => capabilities::VIEW,
        'docencia_detalhar' => capabilities::VIEW,
        'docencia_proximo_codigo' => capabilities::VIEW,
        'docencia_salvar' => capabilities::MANAGE,
        'docencia_excluir' => capabilities::MANAGE,
        'competencia_listar' => capabilities::VIEW,
        'competencia_detalhar' => capabilities::VIEW,
        'competencia_proximo_codigo' => capabilities::VIEW,
        'competencia_salvar' => capabilities::MANAGE,
        'competencia_excluir' => capabilities::MANAGE,
        'perfil_proximo_codigo' => capabilities::VIEW,
        'perfil_salvar' => capabilities::MANAGE,
        'perfil_excluir' => capabilities::MANAGE,
        'programacao_projetos' => null,
        // Docentes designados para as unidades do evento (leitura do modal da programação).
        'programacao_docentes' => capabilities::VIEW,
        'programacao_listar' => null,
        'programacao_detalhar' => capabilities::VIEW,
        'programacao_proximo_codigo' => capabilities::VIEW,
        'programacao_salvar' => self::REGISTRO,
        // Card da matriz: grava um evento só, na agenda dele (a guarda de agenda é
        // a mesma do Salvar da programação, no serviço).
        'programacao_evento_salvar' => self::REGISTRO,
        // Modal do dia: exclui um evento pontual, sem regravar a programação.
        'programacao_evento_excluir' => self::REGISTRO,
        'programacao_excluir' => capabilities::MANAGE,
        'publicacao_listar' => capabilities::VIEW,
        // Catálogo de formulário (modalidades de fluxo e modalidades de aviso): o
        // Acesso precisa dele sem view e não recebe nenhum post (GA-04, §15).
        'publicacao_catalogo' => null,
        'publicacao_detalhar' => capabilities::VIEW,
        // Leitura do Acesso: sugere o Título (Aviso_) e o código da modalidade sem view.
        'publicacao_proximo_codigo' => null,
        'publicacao_salvar' => null,
        'publicacao_excluir' => capabilities::MANAGE,
        'lista_presenca_listar' => null,
        'lista_presenca_detalhar' => capabilities::VIEW,
        'lista_presenca_proximo_codigo' => null,
        'lista_presenca_salvar' => null,
        'lista_presenca_excluir' => capabilities::MANAGE,
        'lista_presenca_eventos' => null,
        'lista_presenca_estudantes' => null,
        // Docentes com designação de docente em vigor nas unidades dos eventos: o
        // formulário da lista escolhe quem assina (sem manage: quem monta a lista).
        'lista_presenca_docentes' => null,
        'lista_presenca_unidades_projeto' => null,
        // A 3.ª etapa carrega a programação da agenda escolhida.
        'programacao_por_agenda' => null,
        // Matriz agenda × evento da modalidade de horário: só leitura, recortada
        // pelas agendas que o usuário pode abrir (§15).
        'programacao_matriz' => null,
        // Exportação do .ics da programação gravada da agenda: só leitura.
        // Lista de presença na Caixa: a autorização é a linha da caixa/primeira etapa.
        'lista_presenca_obter' => null,
        'lista_presenca_motivos_salvar' => null,
        // Diário de aprendizagem: o formulário consulta cursos, eventos,
        // discentes presentes e o plano; não há registro próprio nem fluxo.
        'diario_cursos' => null,
        'diario_estudantes' => null,
        'diario_ementas' => null,
        'diario_conteudos' => null,
        'diario_metodologias' => null,
        // O que o cronograma de aprendizagem prevê para os eventos escolhidos: leitura
        // curricular do formulário do diário, sem dado de pessoa.
        'diario_plano' => null,
        // Situação de cada discente do curso no plano: guarda dos inscritos (GA-03).
        'diario_plano_situacoes' => null,
        // Diário de aprendizagem: dados (presentes + plano) e gravação; a
        // guarda é o serviço (designação, papel de docente e lista de presença).
        'diario_dados' => null,
        'diario_salvar' => null,
        // Diários cadastrados (um por evento) e a exclusão: só a gestão.
        'diario_listar' => capabilities::MANAGE,
        'diario_excluir' => capabilities::MANAGE,
        // Diário de rotina: o formulário lê cursos/turmas e envia o registro novo
        // (a guarda da turma é o serviço); a lista, o detalhe e excluir são da gestão.
        'rotina_dados' => null,
        'rotina_modalidade_listar' => capabilities::VIEW,
        'rotina_modalidade_detalhar' => capabilities::VIEW,
        'rotina_modalidade_proximo_codigo' => capabilities::VIEW,
        'rotina_modalidade_salvar' => capabilities::MANAGE,
        'rotina_modalidade_excluir' => capabilities::MANAGE,
        'lista_modalidade_listar' => capabilities::VIEW,
        'lista_modalidade_detalhar' => capabilities::VIEW,
        'lista_modalidade_proximo_codigo' => capabilities::VIEW,
        'lista_modalidade_salvar' => capabilities::MANAGE,
        'lista_modalidade_excluir' => capabilities::MANAGE,
        'rotina_opcoes_turma' => null,
        'rotina_proximo_codigo' => null,
        'rotina_listar' => capabilities::MANAGE,
        'rotina_detalhar' => capabilities::MANAGE,
        'rotina_salvar' => null,
        'rotina_excluir' => capabilities::MANAGE,
        'unidade_listar' => null,
        'unidade_detalhar' => capabilities::VIEW,
        'unidade_proximo_codigo' => capabilities::VIEW,
        'unidade_salvar' => capabilities::MANAGE,
        'unidade_excluir' => capabilities::MANAGE,
        // Exclusão em massa dos conteúdos curriculares (lista da etapa, com confirmação).
        'unidade_excluir_elementos' => capabilities::MANAGE,
        // Unidade didática com as ementas e os conteúdos curriculares que são só dela.
        'unidade_excluir_cascata' => capabilities::MANAGE,
        // Importação do documento de unidade didática (tela Arquivo da Gestão curricular).
        'unidade_arquivo_importar' => capabilities::MANAGE,
        'livro_listar' => capabilities::VIEW,
        'livro_detalhar' => capabilities::VIEW,
        'livro_conteudos' => capabilities::VIEW,
        'livro_importar' => capabilities::MANAGE,
        'livro_salvar' => capabilities::MANAGE,
        'livro_relacoes_salvar' => capabilities::MANAGE,
        'livro_selecao_salvar' => capabilities::MANAGE,
        'livro_selecao_relacoes_salvar' => capabilities::MANAGE,
        'livro_selecao_excluir' => capabilities::MANAGE,
        'livro_excluir' => capabilities::MANAGE,
        'curriculo_listar' => capabilities::VIEW,
        'curriculo_proximo_codigo' => capabilities::VIEW,
        'curriculo_quizzes' => capabilities::VIEW,
        'curriculo_avaliacao_projetos' => capabilities::VIEW,
        'curriculo_ementas_unidades' => capabilities::VIEW,
        'curriculo_salvar' => capabilities::MANAGE,
        'curriculo_excluir' => capabilities::MANAGE,
        'curriculo_vinculos_salvar' => capabilities::MANAGE,
        'curriculo_prerequisitos_salvar' => capabilities::MANAGE,
        'projeto_listar' => capabilities::VIEW,
        'projeto_proximo_codigo' => capabilities::VIEW,
        'projeto_salvar' => capabilities::MANAGE,
        'projeto_excluir' => capabilities::MANAGE,
        'curso_listar' => capabilities::VIEW,
        'curso_grade' => capabilities::VIEW,
        'curso_proximo_codigo' => capabilities::VIEW,
        'curso_salvar' => capabilities::MANAGE,
        'curso_excluir' => capabilities::MANAGE,
        'curso_vinculo_salvar' => capabilities::MANAGE,
        'curso_vinculo_excluir' => capabilities::MANAGE,
        // Avaliação da aprendizagem (Gestão curricular): as seleções da tela são
        // leitura e o lançamento/replicação das notas é escrita.
        'avaliacao_aprendizagem_cursos' => capabilities::VIEW,
        // Livros de notas já cadastrados (unidades com campos de nota criados).
        'avaliacao_aprendizagem_livros' => capabilities::VIEW,
        'avaliacao_aprendizagem_projetos' => capabilities::VIEW,
        'avaliacao_aprendizagem_curriculos' => capabilities::VIEW,
        'avaliacao_aprendizagem_unidades' => capabilities::VIEW,
        'avaliacao_aprendizagem_ementas' => capabilities::VIEW,
        'avaliacao_aprendizagem_cursos_moodle' => capabilities::VIEW,
        'avaliacao_aprendizagem_estudantes' => capabilities::VIEW,
        'avaliacao_aprendizagem_avaliacoes' => capabilities::VIEW,
        'avaliacao_aprendizagem_avaliacoes_curso' => capabilities::VIEW,
        'avaliacao_aprendizagem_quizzes' => capabilities::VIEW,
        'avaliacao_aprendizagem_notas' => capabilities::VIEW,
        'avaliacao_aprendizagem_campos_criar' => capabilities::MANAGE,
        'avaliacao_aprendizagem_nota_salvar' => capabilities::MANAGE,
        'avaliacao_aprendizagem_replicar' => capabilities::MANAGE,
        'avaliacao_aprendizagem_livro' => capabilities::VIEW,
        'avaliacao_aprendizagem_livro_salvar' => capabilities::MANAGE,
        'avaliacao_aprendizagem_livro_excluir' => capabilities::MANAGE,
        // Teoria de Resposta ao Item: ler a matriz, os parâmetros e as habilidades com
        // view; calibrar (que grava) com manage. A calibração não tem capability de
        // análise/arquivo: é leitura psicométrica, não etapa de fluxo.
        'tri_questionarios' => capabilities::VIEW,
        'tri_matriz' => capabilities::VIEW,
        'tri_parametros' => capabilities::VIEW,
        'tri_medidas' => capabilities::VIEW,
        'tri_calibrar' => capabilities::MANAGE,
        // Relatório discente: o relatório por estudante (membro de
        // subturma) é leitura; alterar a situação acadêmica é escrita da gestão.
        'historico_usuarios' => capabilities::RELATORIOS_COMUM,
        'historico_relatorio' => capabilities::RELATORIOS_COMUM,
        // Acompanhamento do discente: informes ligados a ele (criador, acompanhante,
        // etapa ou troca de informações), com a mesma guarda por aluno do histórico.
        'historico_informes' => capabilities::RELATORIOS_COMUM,
        // Cronograma de aprendizagem: o discente lê só os próprios planos (os vínculos
        // de curso das turmas dele). Sem capability: o alvo é sempre o usuário da
        // sessão, e quem não tem perfil já é barrado pelo roteador (§15).
        'plano_aprendizagem_listar' => null,
        // Assinatura das situações: a consulta leve que deixa o plano reativo.
        'plano_aprendizagem_assinatura' => null,
        // Plano editável (curso acadêmico × unidade didática): a guarda é do serviço —
        // gestão e docente designado editam e executam; o discente lê o próprio plano.
        'plano_aprendizagem_cursos' => null,
        'plano_aprendizagem_unidades' => null,
        'plano_aprendizagem_plano' => null,
        // Versão do plano (consulta leve da tela reativa; a guarda é do serviço).
        'plano_aprendizagem_versao' => null,
        'plano_aprendizagem_topico_salvar' => null,
        // Bloqueio da Edição do cronograma pelo docente (curso × unidade): só a gestão.
        'plano_aprendizagem_bloqueio_salvar' => capabilities::MANAGE,
        // Observações e fatos observados do discente num evento, editados pelo Plano
        // (gestão e docente designado; a guarda é do serviço).
        'plano_aprendizagem_observacao_salvar' => null,
        'plano_aprendizagem_avaliacoes_salvar' => null,
        // Relatório docente: leitura do docente com designação (unidades,
        // eventos, participação nos fluxos e avisos em que é citado).
        'historico_docente_usuarios' => capabilities::RELATORIOS_COMUM,
        'historico_docente_relatorio' => capabilities::RELATORIOS_COMUM,
        // Acompanhamento do docente: os mesmos informes ligados à pessoa, com a
        // guarda por docente do histórico.
        'historico_docente_informes' => capabilities::RELATORIOS_COMUM,
        // Indicação do docente: certificações da designação e as unidades
        // didáticas do mesmo registro, com a guarda por docente do histórico.
        'historico_docente_indicacao' => capabilities::RELATORIOS_COMUM,
        // Diagnóstico discente: leitura do cruzamento por estudante (cursos,
        // projetos, unidades, eventos, presenças, diários e avaliações).
        'diagnostico_usuarios' => capabilities::RELATORIOS_DISCENTE,
        'diagnostico_relatorio' => capabilities::RELATORIOS_DISCENTE,
        // Painel cognitivo: leitura do cruzamento entre neuro, TRI e contexto do
        // estudante (sem gravação, sem tabela nova — AGENTS.md §16).
        'cognitivo_usuarios' => capabilities::RELATORIOS_DISCENTE,
        'cognitivo_painel' => capabilities::RELATORIOS_DISCENTE,
        // Caixa: qualquer usuário logado; o login já é exigido acima e cada operação usa só a própria caixa.
        'caixa_listar' => null,
        'caixa_obter' => null,
        'caixa_responder' => null,
        'caixa_historico' => null,
        // Disposição dos cards da Caixa (quantidade e filtros): preferência do
        // próprio usuário, gravada pelo botão Salvar disposição.
        'caixa_disposicao_salvar' => null,
        // Conclui a etapa atual (análise ou arquivamento): o fluxo é definido pelas tarefas do tipo.
        'etapa_concluir' => null,
        'arquivo_listar' => null,
        'arquivo_resultado' => null,
        'analise_listar' => null,
        'analise_resultado' => null,
        'parecer_salvar' => null,
        // Avisos de avisos arquivados: leitura liberada como a Caixa, para qualquer usuário logado.
        'boletim_listar' => null,
        'boletim_exportar' => null,
        // Marca de aviso novo do Avisos: só o próprio usuário, sem capability (§11).
        'boletim_marcar_vistos' => null,
        'auditoria_listar' => capabilities::VIEW,
        ];
    }
}
