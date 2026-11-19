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
 * Leitura, validação, importação e exportação de CSV dos cadastros (AGENTS.md §16).
 *
 * Cada etapa tem o seu próprio arquivo: grupos, turmas, subturmas, tipos, modalidades,
 * enquetes, ocupações, setores, vínculos, o currículo (tipos de unidade didática,
 * unidades, ementas e elementos), o currículo da gestão curricular (módulo,
 * período, currículo, vínculo, pré-requisito, avaliação), os cursos e projetos
 * pedagógicos e a lista de presença. Upload é por entidade: linhas de outra
 * entidade viram erro de prévia, nunca importação silenciosa.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class csv {
    use csv_exportadores;
    use csv_preparadores;

    /** Entidades aceitas no CSV, na ordem em que aparecem nas telas. */
    public const ENTIDADES = [
        'grupo', 'turma', 'subturma', 'modalidade', 'enquete', 'ocupacao', 'setor', 'acao', 'vinculo',
        'tipo_uc', 'unidade', 'ementa', 'elemento',
        'fluxo_tipo', 'informe_modalidade', 'informe_modalidade_texto', 'informe', 'quadro', 'especialidade',
        'certificacao', 'competencia',
        'perfil', 'funcao_cognitiva',
        // Estrutura organizacional: a ocupação (com certificações e perfis por
        // competências) e o contexto ocupacional (ocupações + competências).
        'contexto',
        'agenda', 'horario_modalidade', 'programacao',
        'publicacao_modalidade', 'publicacao',
        // Currículo da gestão curricular: as etapas do fluxo. O pré-requisito
        // não tem tabela própria (vive no JSON do vínculo), então a linha dele é
        // currículo + unidade vinculada + as unidades exigidas antes.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo', 'curriculo',
        'curriculo_vinculo', 'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        // Cursos acadêmicos e projetos pedagógicos.
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        // Lista de presença: a lista entregue às caixas. O tipo é uma modalidade de
        // fluxo e o motivo de ausente é a legenda, então nenhum dos dois tem entidade.
        'lista_presenca',
        // Diário de instrução: o registro entregue ao fluxo, e a legenda (marcada
        // como fato observado no atalho da modalidade de fluxo, check-list, legenda
        // e ações).
        'legenda', 'diario',
        // Diário de rotina: o curso acadêmico e os registros (data, descrição,
        // legenda de "Registros de rotina", turma, subturmas e unidades didáticas).
        'rotina',
        // Modalidade de diário de rotina: modalidade de fluxo, check-list e perfis.
        'rotina_modalidade',
        // Modalidade de diário de instrução: o mesmo cadastro da de rotina.
        'diario_modalidade',
        // Modalidade de lista de presença: o mesmo cadastro da de rotina.
        'lista_modalidade',
        // Metodologia didática: cadastro único (nome, sigla, código, descrição e o
        // passo a passo em HTML).
        'metodologia',
        // Modalidade de competência: cadastro de apoio das competências.
        'competencia_modalidade',
        // Designação: a designação do docente por unidade didática, com a vigência.
        'docencia',
        // Atividades especializadas: o par unidade didática + curso do Moodle e as
        // atividades (quizzes e lessons) escolhidas nele.
        'neuro_atividade',
        // Livro de notas: uma linha por nota (contexto, discente, avaliação e nota),
        // o mesmo arquivo da lista de livros cadastrados e do upload em massa.
        'livro_notas',
        // Nível de complexidade: formato longo, uma linha por unidade, ementa ou
        // conteúdo; as linhas do mesmo Título formam um cadastro, na ordem do arquivo.
        'nivel_complexidade',
    ];

    /** Cabeçalho de cada entidade (nomes normalizados: sem acento, espaço ou sublinhado). */
    private const CABECALHOS = [
        'grupo' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'coortes'],
        'turma' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'grupos'],
        'subturma' => ['tipo', 'id', 'codigo', 'descricao', 'usuarios', 'turmas'],
        // Enquete: a **modalidade** escolhe a modalidade de fluxo (`tipocodigo`) e a enquete
        // tem o tipo derivado dele — a etapa Tipo de enquete saiu e não há entidade.
        // Modalidade de enquete: a modalidade de fluxo e as perguntas. A unidade
        // didática não é da modalidade — ela é da enquete (`unidadecodigo`).
        'modalidade' => ['tipo', 'id', 'codigo', 'tipocodigo', 'perguntas', 'perfis'],
        'enquete' => ['tipo', 'id', 'modalidadecodigo', 'subturmas', 'usuarios', 'unidadecodigo', 'datainicio', 'datafim', 'anonima'],
        // Ocupação: além do código, as certificações e os perfis por competências dela
        // (campos do cadastro, como os quadros da especialidade).
        'ocupacao' => ['tipo', 'id', 'codigo', 'descricao', 'certificacoes', 'perfis'],
        // Setor, quadro e especialidade pedem a Sigla na tela: a coluna entra no
        // arquivo como as demais etapas que têm o campo.
        'setor' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        // Ação tem a sigla no CSV: é um campo do cadastro, como nos demais itens.
        'acao' => ['tipo', 'id', 'codigo', 'sigla'],
        'vinculo' => ['tipo', 'id', 'usuario', 'ocupacoes', 'setores'],
        // Currículo: o código das cinco etapas é automático e serve só de referência.
        // Tipos identificados pelo código: sem coluna `nome` no arquivo.
        'tipo_uc' => ['tipo', 'id', 'codigo'],
        // A unidade didática tem descrição e sigla opcionais (§6), exportadas e importadas.
        'unidade' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'cor', 'perfis', 'certificacoes', 'tipocodigo'],
        'ementa' => ['tipo', 'id', 'codigo', 'descricao', 'unidades'],
        // Conteúdo curricular: além das relações, leva a natureza da aula
        // (**Te** e/ou **Pr**), obrigatória como no formulário.
        // Conteúdo curricular: o Título é o rótulo e a descrição é opcional; o
        // arquivo traz as mesmas colunas da lista, com a natureza numa única
        // coluna Te/Pr.
        'elemento' => ['tipo', 'id', 'codigo', 'descricao', 'ementas', 'tepr', 'competencias', 'tiposconteudo'],
        // Informes: o informe não tem nome próprio; a descrição é obrigatória. O
        // modalidade de check-list é opcional e o snapshot dos itens vai em `checklist`.
        'fluxo_tipo' => ['tipo', 'id', 'codigo', 'modalidades', 'forafluxo', 'tarefas'],
        'informe_modalidade' => ['tipo', 'id', 'codigo', 'descricao', 'itens'],
        // Modalidade de informe (MINF): a modalidade de fluxo vem em `tipocodigo` e os campos
        // do formulário vão em `campos`, um JSON de lista com `nome` e `tipo`
        // (`texto` = textarea, `input` = linha única).
        // `perfis` lista os perfis que veem a modalidade na escolha (vazio = todos).
        'informe_modalidade_texto' => ['tipo', 'id', 'codigo', 'tipocodigo', 'campos', 'perfis'],
        'informe' => ['tipo', 'id', 'codigo', 'tipocodigo', 'modalidadecodigo', 'checklist', 'legendas'],
        // Especialidades, competências, funções e programação.
        'quadro' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        'especialidade' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'quadros'],
        // Certificação leva a sigla, como a ação: é campo do cadastro.
        'certificacao' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'perfis'],
        // A competência não tem mais tipo: o próprio código a identifica.
        'competencia' => ['tipo', 'id', 'codigo', 'descricao'],
        'perfil' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'competencias'],
        // A função cognitiva também não tem mais tipo: o próprio código a identifica.
        'funcao_cognitiva' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        'contexto' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'ocupacoes', 'competencias'],
        // Agenda e modalidade de horário são identificados pelo código: o arquivo não
        // tem coluna de nome (a gravação usa o código como rótulo).
        'agenda' => ['tipo', 'id', 'codigo', 'modalidadecodigo', 'descricao', 'curso', 'subturmas'],
        'horario_modalidade' => ['tipo', 'id', 'codigo', 'eventos'],
        // A modalidade de horário é da agenda: a programação herda dela e o
        // arquivo não tem coluna de modalidade. Cada evento de `dias` leva os ids
        // que a importação grava (unidadeids, cursoid, subturmaids, docenteids e,
        // nos eventos antigos, courseid) e, só para leitura, os nomes, o projeto,
        // as reprogramações e os registros (listas e diários) do evento.
        'programacao' => ['tipo', 'id', 'agendacodigo', 'dias'],
        // Avisos: a modalidade escolhe a modalidade de fluxo e tem os campos; o aviso
        // tem os valores preenchidos na ordem dos campos da modalidade. Não há etapa de
        // tipo de aviso: o `tipocodigo` é o código de uma modalidade de fluxo (`fluxo_tipo`).
        'publicacao_modalidade' => ['tipo', 'id', 'codigo', 'tipocodigo', 'template', 'slots', 'perfis'],
        'publicacao' => ['tipo', 'id', 'modalidadecodigo', 'perfis', 'valores'],
        // Currículo: o código de cada etapa é automático (Módulo_/Período_/Currículo_/Modalidade_de_avaliação_/Avaliação_)
        // e serve só de referência; o vínculo e o pré-requisito apontam para os
        // códigos do currículo e da unidade didática. A avaliação lista as
        // unidades, as modalidades de avaliação e os quizzes.
        'curriculo_modulo_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_periodo_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_campo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo' => ['tipo', 'id', 'codigo', 'descricao', 'datainicio'],
        'curriculo_vinculo' => ['tipo', 'id', 'curriculocodigo', 'unidadecodigo', 'cargahoraria',
            'campo', 'modulocodigo', 'periodocodigo', 'cursos'],
        'curriculo_prerequisito' => ['tipo', 'id', 'curriculocodigo', 'unidadecodigo', 'prerequisitos'],
        'curriculo_avaliacao_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curriculo_avaliacao' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'ementas', 'unidades',
            'tiposavaliacao', 'quizzes'],
        // Cursos e projetos pedagógicos: o tipo do curso é opcional (célula vazia
        // grava sem tipo) e o vínculo precisa das quatro referências e das listas.
        'curso_tipo' => ['tipo', 'id', 'codigo', 'descricao'],
        'curso' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'tipocodigo', 'datainicio', 'datafim'],
        // O projeto pedagógico tem sigla opcional, como a certificação, e a regra
        // de frequência em instruções (percentual de referência, 0 = sem regra).
        'projeto' => ['tipo', 'id', 'codigo', 'descricao', 'sigla', 'frequencia', 'regranota'],
        'curso_vinculo' => ['tipo', 'id', 'cursocodigo', 'projetocodigo', 'curriculocodigo',
            'perfilcodigo', 'turmas', 'especialidades'],
        // Lista de presença: aponta os eventos da programação e a presença de cada
        // estudante. O `tipocodigo` é o código de uma **modalidade de fluxo**.
        // A lista não traz título no arquivo: o serviço gera Lista_de_presença_ + 4
        // números e o código da coluna é só referência.
        'lista_presenca' => ['tipo', 'id', 'codigo', 'tipocodigo', 'projetocodigo', 'responsavel',
            'acessoirregular', 'docenteausente', 'observacoes', 'eventos', 'presencas'],
        // Legenda: a categoria define onde ela aparece (motivos de ausência na
        // lista de presença e fatos observados no diário); informe e os dois
        // acompanhamentos continuam pelas marcações de serviço.
        // A legenda não pede Nome: o código Legenda_ é o rótulo, com descrição
        // opcional e os campos da etapa.
        'legenda' => ['tipo', 'id', 'codigo', 'categoria', 'descricao', 'sigla', 'lista_presenca',
            'diario', 'informe', 'acompanhamento_discente', 'acompanhamento_docente'],
        // Diário de instrução: também não tem nome (o código Diário_de_instrução_ é o rótulo).
        // `eventos` é o JSON dos eventos da programação escolhidos no calendário e
        // `alunos` um JSON com `usuario`, `observacao` e `fatos` (códigos das
        // legendas marcadas no estudante), como as presenças da lista.
        'diario' => ['tipo', 'id', 'codigo', 'tipocodigo', 'curso',
            'eventos', 'ementas', 'conteudos', 'metodologias', 'alunos'],
        // Diário de rotina: o código Diário_de_rotina_ é o rótulo; `curso` é o
        // Título do curso acadêmico e `registros` um JSON de lista com `data`
        // (aaaa-mm-dd), `descricao`, `legenda` (Título), `turma` (Título),
        // `subturmas` e `unidades` (listas de Títulos).
        'rotina' => ['tipo', 'id', 'codigo', 'tipocodigo', 'curso', 'registros'],
        // Modalidade de diário de rotina: a modalidade de fluxo (`fluxo_tipo` da
        // modalidade rotina) e a check-list pelo Título; perfis vazio = todos.
        'rotina_modalidade' => ['tipo', 'id', 'codigo', 'descricao', 'tipocodigo', 'checklist', 'perfis'],
        'diario_modalidade' => ['tipo', 'id', 'codigo', 'descricao', 'tipocodigo', 'checklist', 'perfis'],
        'lista_modalidade' => ['tipo', 'id', 'codigo', 'descricao', 'tipocodigo', 'checklist', 'perfis'],
        // Metodologia didática: a imagem do passo a passo é arquivo, não vai no CSV;
        // o código é editável no cadastro, então a coluna carrega o código do registro.
        'metodologia' => ['tipo', 'id', 'codigo', 'descricao', 'sigla'],
        // Modalidade de competência: o Título (editável) é o rótulo, com sigla e
        // descrição opcionais.
        'competencia_modalidade' => ['tipo', 'id', 'codigo', 'sigla', 'descricao'],
        // Atividade especializada: o par unidade + curso do Moodle e as atividades
        // do curso, pelos nomes que a tela mostra (a área é o rótulo do seletor).
        'neuro_atividade' => ['tipo', 'id', 'unidade', 'curso', 'area', 'quizzes', 'lessons'],
        // Designação: o docente entra pelo username, as unidades pelo Título e a
        // vigência em dd/mm/aaaa; a coluna do código é só referência.
        'docencia' => ['tipo', 'id', 'codigo', 'descricao', 'docente', 'unidades', 'unidadesemvigor',
            'ocupacoes', 'setores', 'certificacoes', 'datainicio', 'datafim', 'perfis'],
        // Livro de notas: a nota da unidade vai com `avaliacao` vazia; as demais
        // linhas apontam a avaliação da unidade. O `id` é só referência.
        'livro_notas' => ['tipo', 'id', 'curso', 'projeto', 'curriculo', 'unidade', 'discente',
            'avaliacao', 'nota'],
        // Nível de complexidade: a linha da unidade deixa ementa e conteúdo vazios e
        // a da ementa deixa o conteúdo vazio. O `id` é só referência.
        'nivel_complexidade' => ['tipo', 'id', 'codigo', 'curso', 'unidade', 'ementa', 'conteudo', 'nivel'],
    ];

    /**
     * Entidades com o booleano "Arquivado" (padrão Não) → tabela do cadastro.
     *
     * A coluna `arquivado` entra no fim do cabeçalho delas (`cabecalho()`), sai
     * na exportação por id e volta na importação pela chave do payload. Livro de
     * notas e pré-requisito não têm registro próprio e ficam de fora.
     */
    private const ARQUIVAVEIS = [
        'grupo' => 'local_gestaoacademica_grupo',
        'turma' => 'local_gestaoacademica_turma',
        'subturma' => 'local_gestaoacademica_subturma',
        'setor' => 'local_gestaoacademica_setor',
        'ocupacao' => 'local_gestaoacademica_ocupacao',
        'contexto' => 'local_gestaoacademica_contexto_emprego',
        'quadro' => 'local_gestaoacademica_quadro',
        'especialidade' => 'local_gestaoacademica_especialidade',
        'certificacao' => 'local_gestaoacademica_certificacao',
        'competencia' => 'local_gestaoacademica_competencia',
        'perfil' => 'local_gestaoacademica_perfil',
        'funcao_cognitiva' => 'local_gestaoacademica_funcao_cognitiva',
        'competencia_modalidade' => 'local_gestaoacademica_competencia_modalidade',
        'informe_modalidade' => 'local_gestaoacademica_informe_modalidade',
        'legenda' => 'local_gestaoacademica_legenda',
        'agenda' => 'local_gestaoacademica_agenda',
        'docencia' => 'local_gestaoacademica_docencia',
        'metodologia' => 'local_gestaoacademica_metodologia_didatica',
        'neuro_atividade' => 'local_gestaoacademica_neuro_atividade',
        'fluxo_tipo' => 'local_gestaoacademica_fluxo_tipo',
        'modalidade' => 'local_gestaoacademica_enquete_modalidade',
        'publicacao_modalidade' => 'local_gestaoacademica_publicacao_modalidade',
        'rotina_modalidade' => 'local_gestaoacademica_rotina_modalidade',
        'diario_modalidade' => 'local_gestaoacademica_diario_modalidade',
        'lista_modalidade' => 'local_gestaoacademica_lista_modalidade',
        'informe_modalidade_texto' => 'local_gestaoacademica_informe_modalidade_texto',
        'horario_modalidade' => 'local_gestaoacademica_horario_modalidade',
        'curriculo_modulo_tipo' => 'local_gestaoacademica_curriculo_modulo_tipo',
        'curriculo_periodo_tipo' => 'local_gestaoacademica_curriculo_periodo_tipo',
        'curriculo_campo' => 'local_gestaoacademica_curriculo_campo',
        'unidade' => 'local_gestaoacademica_unidade_curricular',
        'ementa' => 'local_gestaoacademica_unidade_curricular_ementa',
        'elemento' => 'local_gestaoacademica_unidade_curricular_elemento',
        'curriculo_avaliacao_tipo' => 'local_gestaoacademica_curriculo_avaliacao_tipo',
        'curriculo' => 'local_gestaoacademica_curriculo',
        'projeto' => 'local_gestaoacademica_projeto_pedagogico',
        'curso_tipo' => 'local_gestaoacademica_curso_tipo',
        'curso' => 'local_gestaoacademica_curso',
    ];

    /** Prefixo do código de exemplo por entidade com código próprio. */
    private const PREFIXO_CODIGO = [
        'grupo' => 'Grupo',
        'turma' => 'Turma',
        'subturma' => 'Subturma',
        // A modalidade de enquete é identificado pelo código, que já é o rótulo legível.
        'modalidade' => 'Modalidade_de_enquete_',
        'ocupacao' => 'Ocupação_',
        'setor' => 'Setor_',
        'acao' => 'Ação_',
        'tipo_uc' => 'Tipo_de_unidade_',
        'unidade' => 'Unidade_didática_',
        'ementa' => 'Ementa_',
        'elemento' => 'Conteúdo_curricular_',
        'fluxo_tipo' => 'Modalidade_de_fluxo_',
        'informe_modalidade' => 'Modalidade_de_check-list_',
        'informe_modalidade_texto' => 'MINF',
        'informe' => 'Formulário_',
        'quadro' => 'Quadro_',
        'especialidade' => 'Especialidade_',
        'certificacao' => 'Certificação_',
        'competencia' => 'Competência_',
        'perfil' => 'Perfil_de_egresso_',
        'funcao_cognitiva' => 'Função_cognitiva__',
        'contexto' => 'Contexto_ocupacional_',
        'agenda' => 'Agenda_',
        'horario_modalidade' => 'Modalidade_de_horário_',
        'publicacao_modalidade' => 'Modalidade_de_aviso_',
        'curriculo_modulo_tipo' => 'Módulo_',
        'curriculo_periodo_tipo' => 'Período_',
        'curriculo_campo' => 'Campo_curricular_',
        'curriculo' => 'Currículo_',
        'curriculo_avaliacao_tipo' => 'Modalidade_de_avaliação_',
        'curriculo_avaliacao' => 'Avaliação_',
        'curso_tipo' => 'Modalidade_de_curso_',
        'curso' => 'Curso_',
        'projeto' => 'Projeto_',
        'lista_presenca' => listas_presenca::PREFIXO_LISTA,
        'legenda' => 'Legenda_',
        'diario' => diarios::PREFIXO,
        'rotina' => rotinas::PREFIXO,
        'rotina_modalidade' => rotinas::PREFIXO_MODALIDADE,
        'diario_modalidade' => diario_modalidades::PREFIXO_MODALIDADE,
        'lista_modalidade' => lista_modalidades::PREFIXO_MODALIDADE,
        'metodologia' => 'Metodologia_',
        'competencia_modalidade' => competencia_modalidades::PREFIXO,
        'docencia' => docencias::PREFIXO,
    ];

    /**
     * Entidades cuja importação audita uma linha por registro criado (§10), e não
     * só a linha-resumo: o histórico de cada informe precisa mostrar a criação.
     */
    public const AUDITORIA_POR_REGISTRO = ['informe'];

    /** Entidades cujo código é gerado pelo sistema: a coluna é só referência. */
    private const CODIGO_AUTOMATICO = [
        'vinculo', 'enquete', 'tipo_uc', 'unidade', 'ementa', 'elemento',
        'fluxo_tipo', 'informe_modalidade', 'informe_modalidade_texto', 'quadro', 'especialidade',
        'certificacao', 'competencia',
        'perfil', 'funcao_cognitiva', 'contexto',
        'agenda', 'horario_modalidade', 'publicacao_modalidade', 'competencia_modalidade',
        'rotina_modalidade', 'diario_modalidade', 'lista_modalidade', 'publicacao',
        // As etapas novas: quando a célula do código vem vazia, quem gera é o
        // serviço (prefixo + 4 dígitos), então a coluna é só referência.
        'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo', 'curriculo',
        'curriculo_vinculo', 'curriculo_prerequisito', 'curriculo_avaliacao_tipo', 'curriculo_avaliacao',
        'curso_tipo', 'curso', 'projeto', 'curso_vinculo',
        'lista_presenca',
        // Legenda (Legenda_) e diário (Diário_de_instrução_): o código é gerado pelo serviço e a
        // coluna do arquivo é só referência.
        'legenda', 'diario', 'rotina',
        // Designação: o Título é editável na tela, mas o arquivo o traz como
        // referência — vazio, o serviço gera o próximo Designação_.
        'docencia',
    ];

    /**
     * Delimitador da exportação e da modalidade: ponto e vírgula é o padrão do Excel
     * em português do Brasil. A leitura aceita tanto ; quanto , (ver ler()).
     */
    private const DELIMITADOR_SAIDA = ';';

    /** Mapa entidade => exportador (método do trait csv_exportadores). */
    private const EXPORTADORES = [
        'acao' => 'exportar_setor_acao',
        'agenda' => 'exportar_agenda',
        'certificacao' => 'exportar_certificacao',
        'competencia' => 'exportar_competencia',
        'competencia_modalidade' => 'exportar_competencia_modalidade',
        'contexto' => 'exportar_contexto',
        'curriculo' => 'exportar_curriculo',
        'curriculo_avaliacao' => 'exportar_curriculo_avaliacao',
        'curriculo_avaliacao_tipo' => 'exportar_curriculo_tipo',
        'curriculo_campo' => 'exportar_curriculo_campo',
        'curriculo_modulo_tipo' => 'exportar_curriculo_tipo',
        'curriculo_periodo_tipo' => 'exportar_curriculo_tipo',
        'curriculo_prerequisito' => 'exportar_curriculo_prerequisito',
        'curriculo_vinculo' => 'exportar_curriculo_vinculo',
        'curso' => 'exportar_curso',
        'curso_tipo' => 'exportar_curso_tipo',
        'curso_vinculo' => 'exportar_curso_vinculo',
        'diario' => 'exportar_diario',
        'rotina' => 'exportar_rotina',
        'rotina_modalidade' => 'exportar_rotina_modalidade',
        'diario_modalidade' => 'exportar_diario_modalidade',
        'lista_modalidade' => 'exportar_lista_modalidade',
        'docencia' => 'exportar_docencia',
        'elemento' => 'exportar_elemento',
        'ementa' => 'exportar_ementa',
        'enquete' => 'exportar_enquete',
        'especialidade' => 'exportar_especialidade',
        'fluxo_tipo' => 'exportar_fluxo_tipo',
        'funcao_cognitiva' => 'exportar_funcao_cognitiva',
        'grupo' => 'exportar_cadastro_vinculo',
        'horario_modalidade' => 'exportar_horario_modalidade',
        'informe' => 'exportar_informe',
        'informe_modalidade' => 'exportar_informe_modalidade',
        'informe_modalidade_texto' => 'exportar_informe_modalidade_texto',
        'legenda' => 'exportar_legenda',
        'lista_presenca' => 'exportar_lista_presenca',
        'livro_notas' => 'exportar_livro_notas',
        'metodologia' => 'exportar_metodologia',
        'modalidade' => 'exportar_modalidade',
        'neuro_atividade' => 'exportar_neuro_atividade',
        'nivel_complexidade' => 'exportar_nivel_complexidade',
        'ocupacao' => 'exportar_ocupacao',
        'perfil' => 'exportar_perfil',
        'programacao' => 'exportar_programacao',
        'projeto' => 'exportar_projeto',
        'publicacao' => 'exportar_publicacao',
        'publicacao_modalidade' => 'exportar_publicacao_modalidade',
        'quadro' => 'exportar_quadro',
        'setor' => 'exportar_setor_acao',
        'subturma' => 'exportar_cadastro_vinculo',
        'tipo_uc' => 'exportar_tipo_uc',
        'turma' => 'exportar_cadastro_vinculo',
        'unidade' => 'exportar_unidade',
        'vinculo' => 'exportar_vinculo',
    ];

    /**
     * Analisa o CSV e devolve as linhas válidas e os erros, sem gravar nada.
     *
     * @param string $conteudo conteúdo do arquivo
     * @param string $entidade entidade esperada em todas as linhas
     * @param array $mapeamentos escolhas da prévia (programação: agendas e unidades didáticas)
     * @return array ['validas' => array, 'erros' => array]
     */
    public static function analisar(string $conteudo, string $entidade, array $mapeamentos = []): array {
        self::validar_entidade($entidade);
        if ($entidade === 'programacao') {
            // Agenda e unidades do arquivo são relacionadas aos cadastros (ou à
            // escolha feita na prévia); o mapa coletado vai para a tela.
            programacao_upload::iniciar($mapeamentos);
        }
        $arquivo = self::ler($conteudo);
        $colunas = self::mapear_cabecalho($arquivo['cabecalho']);
        $esperado = self::cabecalho($entidade);
        $faltando = array_diff($esperado, array_keys($colunas));
        $extras = array_diff(array_keys($colunas), $esperado);
        if ($faltando || $extras) {
            $problemas = [];
            if ($faltando) {
                $problemas[] = 'falta ' . implode(', ', $faltando);
            }
            if ($extras) {
                $problemas[] = 'coluna não prevista: ' . implode(', ', $extras);
            }
            return [
                'validas' => [],
                'erros' => [[
                    'linha' => 1,
                    'erro' => 'Cabeçalho inválido para ' . $entidade . ': ' . implode('; ', $problemas) . '.',
                ]],
            ];
        }

        $validas = [];
        $erros = [];
        foreach ($arquivo['linhas'] as $numero => $campos) {
            $linha = self::linha($campos, $colunas);
            // Nem toda etapa pede Nome, Descrição ou Sigla no formulário: a coluna
            // ausente do arquivo não pode virar aviso de chave indefinida.
            $linha += ['codigo' => '', 'nome' => '', 'descricao' => '', 'sigla' => ''];
            $preparada = self::preparar($linha, $entidade);
            if ($preparada['erros']) {
                foreach ($preparada['erros'] as $mensagem) {
                    $erros[] = ['linha' => $numero, 'erro' => $mensagem];
                }
                continue;
            }
            // O `id` é só referência na exportação: importar sempre cria (§16).
            unset($preparada['dados']['id']);
            // Guarda o número da linha para que erros posteriores (ex.: código duplicado) apontem o arquivo.
            $preparada['dados']['linha'] = $numero;
            $validas[] = $preparada['dados'];
        }
        return ['validas' => $validas, 'erros' => $erros];
    }

    /**
     * Primeiras linhas de dados do arquivo, como estão escritas, para a prévia na tela.
     *
     * @param string $conteudo
     * @param int $limite quantidade máxima de linhas
     * @return array ['colunas' => string[], 'linhas' => array]
     */
    public static function amostra(string $conteudo, int $limite = 5): array {
        $arquivo = self::ler($conteudo);
        // Cabeçalho como está no arquivo: a prévia mostra o que a pessoa enviou.
        $colunas = array_values(array_filter($arquivo['cabecalho'], 'strlen'));
        $linhas = array_slice(array_values($arquivo['linhas']), 0, $limite);
        return [
            'colunas' => $colunas,
            'linhas' => array_map(static fn(array $campos): array => array_pad($campos, count($colunas), ''), $linhas),
        ];
    }

    /**
     * Importa as linhas válidas da entidade. Devolve o total gravado.
     *
     * @param string $conteudo
     * @param string $entidade
     * @param int $userid
     * @param array $mapeamentos escolhas da prévia (programação: agendas e unidades didáticas)
     * @return array ['importados' => int, 'erros' => array, 'criados' => [{id, title}]]
     *               (`criados` só nas entidades de AUDITORIA_POR_REGISTRO)
     */
    public static function importar(string $conteudo, string $entidade, int $userid, array $mapeamentos = []): array {
        $analise = self::analisar($conteudo, $entidade, $mapeamentos);
        if ($entidade === 'nivel_complexidade') {
            niveis_complexidade::iniciar_importacao();
        }
        $importados = 0;
        $criados = [];
        $erros = $analise['erros'];
        foreach ($analise['validas'] as $linha) {
            try {
                // Código automático gerado na hora da gravação: gerar na prévia daria
                // o mesmo número para todas as linhas novas do arquivo.
                if (
                    in_array($entidade, self::CODIGO_AUTOMATICO, true)
                        && trim((string) ($linha['title'] ?? '')) === ''
                ) {
                    $linha['title'] = self::codigo_automatico($entidade);
                }
                $gravado = match ($entidade) {
                    'grupo', 'turma', 'subturma' => gestor::salvar($entidade, $linha, $userid),
                    'modalidade' => enquetes::salvar_modalidade($linha, $userid),
                    'enquete' => enquetes::salvar_enquete($linha, $userid),
                    'ocupacao' => estrutura::salvar_item(estrutura::TABELA_OCUPACAO, $linha, $userid),
                    'setor' => estrutura::salvar_item(estrutura::TABELA_SETOR, $linha, $userid),
                    'acao' => estrutura::salvar_item(estrutura::TABELA_ACAO, $linha, $userid),
                    'vinculo' => estrutura::salvar_vinculo($linha, $userid),
                    'tipo_uc' => unidades::salvar_tipo($linha, $userid),
                    'unidade' => unidades::salvar_unidade($linha, $userid),
                    'ementa' => unidades::salvar_ementa($linha, $userid),
                    'elemento' => unidades::salvar_elemento($linha, $userid),
                    'fluxo_tipo' => informes::salvar_tipo($linha, $userid),
                    'informe_modalidade' => informes::salvar_modalidade($linha, $userid),
                    'informe_modalidade_texto' => informes::salvar_modalidade_texto($linha, $userid),
                    'informe' => informes::salvar($linha, $userid),
                    'quadro' => especialidades::salvar_quadro($linha, $userid),
                    'especialidade' => especialidades::salvar_especialidade($linha, $userid),
                    'certificacao' => especialidades::salvar_certificacao($linha, $userid),
                    'competencia' => competencias::salvar_competencia($linha, $userid),
                    'perfil' => competencias::salvar_perfil($linha, $userid),
                    'funcao_cognitiva' => competencias::salvar_funcao_cognitiva($linha, $userid),
                    'contexto' => estrutura::salvar_contexto($linha, $userid),
                    'agenda' => programacao::salvar_agenda($linha, $userid),
                    'horario_modalidade' => programacao::salvar_modalidade($linha, $userid),
                    'programacao' => programacao::salvar_programacao($linha, $userid),
                    'publicacao_modalidade' => publicacoes::salvar_modalidade($linha, $userid),
                    'publicacao' => publicacoes::salvar($linha, $userid),
                    'curriculo_modulo_tipo' => curriculos::salvar_modulo($linha, $userid),
                    'curriculo_periodo_tipo' => curriculos::salvar_periodo($linha, $userid),
                    'curriculo_campo' => curriculos::salvar_campo_curricular($linha, $userid),
                    'curriculo' => curriculos::salvar_curriculo($linha, $userid),
                    'curriculo_vinculo' => self::importar_curriculo_vinculo($linha, $userid),
                    'curriculo_prerequisito' => curriculos::salvar_prerequisitos(
                        (int) $linha['vinculoid'],
                        $linha['prerequisitoids'], $userid
                    ),
                    'curriculo_avaliacao_tipo' => curriculos::salvar_avaliacao_tipo($linha, $userid),
                    'curriculo_avaliacao' => curriculos::salvar_avaliacao($linha, $userid),
                    'curso_tipo' => cursos::salvar_tipo($linha, $userid),
                    'curso' => cursos::salvar_curso($linha, $userid),
                    'projeto' => projetos::salvar_projeto($linha, $userid),
                    'curso_vinculo' => cursos::salvar_vinculo($linha, $userid),
                    'lista_presenca' => listas_presenca::salvar_lista($linha, $userid),
                    'legenda' => legendas::salvar($linha, $userid),
                    'diario' => diarios::salvar($linha, $userid),
                    'rotina' => rotinas::salvar($linha, $userid),
                    'rotina_modalidade' => rotinas::salvar_modalidade($linha, $userid),
                    'diario_modalidade' => diario_modalidades::salvar_modalidade($linha, $userid),
                    'lista_modalidade' => lista_modalidades::salvar_modalidade($linha, $userid),
                    'metodologia' => metodologias::salvar($linha, $userid),
                    'competencia_modalidade' => competencia_modalidades::salvar($linha, $userid),
                    'docencia' => docencias::salvar($linha, $userid),
                    'neuro_atividade' => neuro_atividades::salvar($linha, $userid),
                    'livro_notas' => avaliacao_aprendizagem::salvar_linha_csv($linha, $userid),
                    'nivel_complexidade' => niveis_complexidade::salvar_linha_csv($linha, $userid),
                };
                // Informe: a API audita uma linha por informe criado (§10), para o
                // histórico de cada registro mostrar a criação pela importação.
                if (in_array($entidade, self::AUDITORIA_POR_REGISTRO, true) && is_int($gravado) && $gravado > 0) {
                    $criados[] = ['id' => $gravado, 'title' => (string) ($linha['title'] ?? '')];
                }
                $importados++;
            } catch (\moodle_exception $e) {
                // Sem número de linha na análise, o erro ainda precisa apontar a linha do arquivo.
                $erros[] = ['linha' => (int) ($linha['linha'] ?? 0), 'erro' => $e->getMessage()];
            }
        }
        return ['importados' => $importados, 'erros' => $erros, 'criados' => $criados];
    }

    /**
     * Monta um arquivo CSV (BOM e ponto e vírgula) a partir do cabeçalho e das linhas.
     *
     * É a serialização única das exportações do plugin: as entidades de
     * `ENTIDADES` passam por aqui em `exportar()`/`modalidade()` e as exportações que
     * não são de cadastro, como o Avisos de Caixas, usam o mesmo formato (§16).
     *
     * @param array $cabecalho nomes das colunas
     * @param array $linhas linhas já convertidas em texto
     * @return string CSV com BOM
     */
    public static function montar(array $cabecalho, array $linhas): string {
        $saida = fopen('php://memory', 'r+');
        fputcsv($saida, $cabecalho, self::DELIMITADOR_SAIDA);
        foreach ($linhas as $linha) {
            fputcsv($saida, $linha, self::DELIMITADOR_SAIDA);
        }
        rewind($saida);
        $conteudo = stream_get_contents($saida);
        fclose($saida);
        return "\xEF\xBB\xBF" . $conteudo;
    }

    /**
     * Exporta os cadastros de uma entidade no mesmo formato da importação (§16).
     *
     * Os vínculos saem por usuário, código ou nome e, quando o nome se repete,
     * no formato Nome#id, para que o arquivo exportado possa ser reimportado sem ambiguidade.
     *
     * @param string $entidade
     * @param array $filtros recortes da exportação: `legendas` (lista de siglas —
     *                       informe, lista de presença e diário) e `servico`
     *                       (coluna de uso da legenda)
     * @return string CSV com BOM
     */
    public static function exportar(string $entidade, array $filtros = []): string {
        self::validar_entidade($entidade);
        $linhas = self::linhas_exportacao($entidade);
        $siglas = self::filtro_legendas($filtros);
        if ($siglas) {
            if ($entidade === 'informe') {
                $linhas = self::filtrar_por_sigla_coluna($linhas, 'informe', 'legendas', $siglas);
            } else if ($entidade === 'lista_presenca') {
                $linhas = self::filtrar_por_sigla_json($linhas, 'lista_presenca', 'presencas', 'motivosigla', $siglas);
            } else if ($entidade === 'diario') {
                $linhas = self::filtrar_por_sigla_json($linhas, 'diario', 'alunos', 'fatossiglas', $siglas);
            }
        }
        $servico = trim((string) ($filtros['servico'] ?? ''));
        if ($entidade === 'legenda' && $servico !== '') {
            $linhas = self::filtrar_legendas_por_servico($linhas, $servico);
        }
        return self::montar(
            self::cabecalho($entidade),
            self::com_coluna_arquivado($entidade, $linhas)
        );
    }

    /**
     * Siglas escolhidas no filtro da exportação.
     *
     * A tela manda `legendas` (lista das escolhas do filtro múltiplo) e as
     * telas antigas mandavam `legenda` (uma sigla); o arquivo exportado traz a
     * sigla ou, na legenda sem sigla, o título da mesma forma.
     *
     * @param array $filtros
     * @return string[] siglas em minúsculas, sem repetição
     */
    private static function filtro_legendas(array $filtros): array {
        $valor = $filtros['legendas'] ?? $filtros['legenda'] ?? '';
        if (is_string($valor)) {
            $valor = preg_split('/\|/', $valor) ?: [];
        }
        $siglas = [];
        foreach ((array) $valor as $item) {
            $sigla = trim((string) $item);
            if ($sigla !== '') {
                $siglas[\core_text::strtolower($sigla)] = true;
            }
        }
        return array_keys($siglas);
    }

    /**
     * Posição da coluna no cabeçalho da entidade (0 é posição válida).
     *
     * @param string $entidade
     * @param string $coluna
     * @return int|null
     */
    private static function posicao_coluna(string $entidade, string $coluna): ?int {
        $posicao = array_search($coluna, self::CABECALHOS[$entidade] ?? [], true);
        return $posicao === false ? null : (int) $posicao;
    }

    /**
     * Linhas cuja coluna lista as siglas separadas por `|` (o informe).
     *
     * Sem nenhuma sigla marcada a linha fica fora do arquivo.
     *
     * @param array $linhas
     * @param string $entidade
     * @param string $coluna
     * @param string[] $siglas
     * @return array
     */
    private static function filtrar_por_sigla_coluna(array $linhas, string $entidade, string $coluna, array $siglas): array {
        $posicao = self::posicao_coluna($entidade, $coluna);
        if ($posicao === null) {
            return $linhas;
        }
        return array_values(array_filter($linhas, static function(array $linha) use ($posicao, $siglas): bool {
            $celula = (string) ($linha[$posicao] ?? '');
            foreach (explode('|', $celula) as $sigla) {
                if (in_array(\core_text::strtolower(trim($sigla)), $siglas, true)) {
                    return true;
                }
            }
            return false;
        }));
    }

    /**
     * Linhas cujo JSON de presenças (lista) ou de estudantes (diário) traz uma
     * das siglas escolhidas — `motivosigla` e `fatossiglas` (string ou lista).
     *
     * @param array $linhas
     * @param string $entidade
     * @param string $coluna coluna JSON do cabeçalho
     * @param string $chave chave da sigla em cada item
     * @param string[] $siglas
     * @return array
     */
    private static function filtrar_por_sigla_json(array $linhas, string $entidade, string $coluna, string $chave, array $siglas): array {
        $posicao = self::posicao_coluna($entidade, $coluna);
        if ($posicao === null) {
            return $linhas;
        }
        return array_values(array_filter($linhas, static function(array $linha) use ($posicao, $chave, $siglas): bool {
            $itens = json_decode((string) ($linha[$posicao] ?? ''), true);
            foreach (is_array($itens) ? $itens : [] as $item) {
                $valor = is_array($item) ? ($item[$chave] ?? '') : '';
                foreach (is_array($valor) ? $valor : [$valor] as $sigla) {
                    if (in_array(\core_text::strtolower(trim((string) $sigla)), $siglas, true)) {
                        return true;
                    }
                }
            }
            return false;
        }));
    }

    /**
     * Legendas marcadas para o serviço escolhido (lista de presença, diário,
     * informe ou acompanhamento): a coluna leva `Sim`/`Não`.
     *
     * @param array $linhas
     * @param string $servico
     * @return array
     */
    private static function filtrar_legendas_por_servico(array $linhas, string $servico): array {
        $posicao = self::posicao_coluna('legenda', $servico);
        if ($posicao === null) {
            return $linhas;
        }
        return array_values(array_filter($linhas, static function(array $linha) use ($posicao): bool {
            return \core_text::strtolower(trim((string) ($linha[$posicao] ?? ''))) === 'sim';
        }));
    }

    /**
     * Linha de exemplo da programação para um site ainda sem programação gravada.
     *
     * Usa a primeira agenda com modalidade de horário: um evento por tempo da
     * modalidade, com o curso acadêmico e as subturmas da agenda (os mesmos que o
     * modal do evento herda). Unidades e docentes ficam vazios para preencher.
     *
     * @return array
     */
    private static function exemplo_programacao(): array {
        global $DB;
        $agenda = $DB->get_record_select(
            programacao::TABELA_AGENDA,
            'modalidadeid > 0',
            [],
            'id, title, modalidadeid, cursoid, subturmaids',
            IGNORE_MULTIPLE
        );
        $tempos = $agenda
            ? $DB->get_records(
                programacao::TABELA_MODALIDADE_EVENTO,
                ['modalidadeid' => $agenda->modalidadeid],
                'sortorder ASC, starttime ASC',
                'id, name, starttime, endtime'
            )
            : [];
        $eventos = [];
        foreach ($tempos as $tempo) {
            $eventos[] = [
                'name' => (string) $tempo->name,
                'starttime' => (string) $tempo->starttime,
                'endtime' => (string) $tempo->endtime,
                'unidadeids' => [],
                'cursoid' => (int) ($agenda->cursoid ?? 0),
                'subturmaids' => comum::ids_array($agenda->subturmaids ?? '[]'),
                'docenteids' => [],
            ];
        }
        if (!$eventos) {
            $eventos[] = ['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00',
                'unidadeids' => [], 'cursoid' => 0, 'subturmaids' => [], 'docenteids' => []];
        }
        return [
            'programacao',
            '0',
            (string) ($agenda->title ?? 'Agenda_9001'),
            json_encode([['data' => date('Y-m-d'), 'eventos' => $eventos]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }

    /**
     * Cabeçalho da entidade, com a coluna `arquivado` no fim quando ela tem o campo.
     *
     * @param string $entidade
     * @return array
     */
    private static function cabecalho(string $entidade): array {
        $cabecalho = self::CABECALHOS[$entidade];
        if (isset(self::ARQUIVAVEIS[$entidade])) {
            $cabecalho[] = 'arquivado';
        }
        return $cabecalho;
    }

    /**
     * Acrescenta o "Arquivado" (Sim/Não) às linhas exportadas.
     *
     * Toda linha de exportação traz o `id` do registro na segunda coluna (o
     * cabeçalho sempre começa por `tipo,id`), então o valor sai de uma leitura só
     * da tabela, sem mexer em cada exportador.
     *
     * @param string $entidade
     * @param array $linhas
     * @return array
     */
    private static function com_coluna_arquivado(string $entidade, array $linhas): array {
        global $DB;
        $tabela = self::ARQUIVAVEIS[$entidade] ?? null;
        if ($tabela === null || !$linhas) {
            return $linhas;
        }
        $arquivados = $DB->get_records_menu($tabela, null, '', 'id, arquivado');
        $colunas = count(self::CABECALHOS[$entidade]);
        foreach ($linhas as $indice => $linha) {
            $linha = array_pad(array_values($linha), $colunas, '');
            $linha[] = !empty($arquivados[(int) ($linha[1] ?? 0)]) ? 'Sim' : 'Não';
            $linhas[$indice] = $linha;
        }
        return $linhas;
    }

    /**
     * Gera a modalidade com o cabeçalho e uma linha de exemplo da entidade.
     *
     * @param string $entidade
     * @param int $userid usuário da sessão, usado no exemplo de fluxo e de vínculo
     * @return string
     */
    public static function modalidade(string $entidade, int $userid = 0): string {
        self::validar_entidade($entidade);
        // Programação: o arquivo do Upload em massa é a **programação atual** de cada
        // agenda, no formato completo da exportação (dias, tempos, unidades, curso,
        // subturmas, docentes...). Importar uma linha substitui os dias da agenda, e
        // um exemplo genérico apagaria a programação real de quem o reimportasse;
        // com a atual, o arquivo serve de base para editar e reimporta igual.
        if ($entidade === 'programacao') {
            $atuais = self::linhas_exportacao($entidade);
            if ($atuais) {
                return self::montar(self::cabecalho($entidade), $atuais);
            }
        }
        // Nível de complexidade: o exemplo precisa de uma linha por nível (unidade,
        // ementa e conteúdo) para mostrar o formato longo.
        if ($entidade === 'nivel_complexidade') {
            return self::montar(self::cabecalho($entidade), array_map(
                static fn(array $linha): array => array_merge([$entidade, '0'], $linha),
                niveis_complexidade::exemplo_csv()
            ));
        }
        $exemplo = array_values(self::linha_exemplo($entidade, $userid));
        if (isset(self::ARQUIVAVEIS[$entidade])) {
            // Completa as colunas da entidade antes, para o Arquivado não cair numa
            // coluna anterior quando o exemplo vem mais curto que o cabeçalho.
            $exemplo = array_pad($exemplo, count(self::CABECALHOS[$entidade]), '');
            // O exemplo nasce ativo, o padrão do campo.
            $exemplo[] = 'Não';
        }
        return self::montar(self::cabecalho($entidade), [$exemplo]);
    }

    /**
     * Converte ids de vínculo de grupo, turma ou subturma nos tokens da importação.
     *
     * @param \stdClass $registro registro com os campos JSON de vínculo
     * @param string $tipo
     * @return array colunas usuarios, grupos, coortes e turmas
     */
    private static function vinculos_exportados(\stdClass $registro, string $tipo): array {
        global $DB;
        $decodificar = static fn(string $campo): array => comum::ids_array($registro->{$campo} ?? '');

        $usuarios = [];
        foreach ($decodificar('userids') as $uid) {
            $username = $DB->get_field('user', 'username', ['id' => $uid]);
            if ($username) {
                $usuarios[] = $username;
            }
        }

        $grupos = [];
        foreach ($decodificar('groupids') as $gid) {
            $grupos[] = self::token_registro('local_gestaoacademica_grupo', $gid);
        }
        $turmas = [];
        foreach ($decodificar('turmaids') as $tid) {
            $turmas[] = self::token_registro('local_gestaoacademica_turma', $tid);
        }
        $coortes = [];
        foreach ($decodificar('cohortids') as $cid) {
            $c = $DB->get_record('cohort', ['id' => $cid], 'id, idnumber', IGNORE_MISSING);
            if ($c && $c->idnumber !== '') {
                $coortes[] = $c->idnumber;
            } else if ($c) {
                $coortes[] = (string) $cid;
            }
        }

        return [
            'usuarios' => implode('|', array_filter($usuarios, 'strlen')),
            'grupos' => implode('|', array_filter($grupos, 'strlen')),
            'coortes' => implode('|', array_filter($coortes, 'strlen')),
            'turmas' => implode('|', array_filter($turmas, 'strlen')),
        ];
    }

    /**
     * Linhas de exportação de cada entidade, na ordem do cabeçalho.
     *
     * O mapa abaixo é a única porta para os exportadores: cada entidade aponta
     * para o método que monta as linhas dela (os ramos que antes viviam aqui).
     *
     * @param string $entidade
     * @return array
     */
    private static function linhas_exportacao(string $entidade): array {
        $exportador = self::EXPORTADORES[$entidade] ?? null;
        if ($exportador === null) {
            return [];
        }
        return self::{$exportador}($entidade);
    }

    /**
     * Valor de um slot do aviso no formato aceito pela importação.
     *
     * As listas saem na ordem das linhas e mantêm as repetições: a posição é o
     * pareamento (pessoa + ocupação + unidade), então deduplicar aqui perderia
     * linhas na reimportação (`comum::ids_lista()`).
     *
     * @param string $tipo tipo do slot (texto, usuarios, ocupacoes ou data)
     * @param mixed $valor valor normalizado gravado (ids, data ou texto)
     * @return string
     */
    private static function valor_publicacao_exportado(string $tipo, $valor): string {
        global $DB;
        if ($tipo === publicacoes::USUARIOS) {
            $usuarios = [];
            foreach (comum::ids_lista($valor) as $uid) {
                $username = $DB->get_field('user', 'username', ['id' => $uid]);
                if ($username) {
                    $usuarios[] = (string) $username;
                }
            }
            return implode('|', $usuarios);
        }
        if ($tipo === publicacoes::OCUPACOES) {
            $ocupacoes = array_map(
                static fn(int $id): string => self::token_registro(estrutura::TABELA_OCUPACAO, $id),
                comum::ids_lista($valor)
            );
            return implode('|', array_filter($ocupacoes, 'strlen'));
        }
        if ($tipo === publicacoes::ACOES) {
            return implode('|', publicacoes::rotulos_acoes($valor));
        }
        if ($tipo === publicacoes::UNIDADES) {
            $unidades = array_map(
                static fn(int $id): string => self::token_registro(unidades::TABELA_UNIDADE, $id),
                comum::ids_lista($valor)
            );
            return implode('|', array_filter($unidades, 'strlen'));
        }
        if ($tipo === publicacoes::DATA) {
            $texto = trim((string) $valor);
            if ($texto === '') {
                return '';
            }
            $data = \DateTime::createFromFormat('Y-m-d', $texto);
            return $data ? $data->format('d/m/Y') : $texto;
        }
        return (string) $valor;
    }

    /**
     * Valores de exemplo do aviso, um por slot do primeira modalidade cadastrada.
     *
     * @param int $userid usuário usado nos slots de lista
     * @return array token => valor
     */
    private static function valores_exemplo_publicacao(int $userid): array {
        global $DB;
        $slots = $DB->get_field_select(publicacoes::TABELA_MODALIDADE, 'slots', '1 = 1', [], IGNORE_MULTIPLE);
        $slots = json_decode((string) $slots, true);
        if (!is_array($slots) || !$slots) {
            return ['texto' => 'Texto de exemplo'];
        }
        $usuario = $userid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $userid]) : '';
        $ocupacao = (string) $DB->get_field_select(estrutura::TABELA_OCUPACAO, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        $unidade = (string) $DB->get_field_select(unidades::TABELA_UNIDADE, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        $valores = [];
        foreach ($slots as $slot) {
            $token = (string) ($slot['token'] ?? 'texto');
            $tipo = (string) ($slot['tipo'] ?? publicacoes::TEXTO);
            $valores[$token] = match ($tipo) {
                publicacoes::USUARIOS => $usuario,
                publicacoes::OCUPACOES => $ocupacao,
                publicacoes::ACOES => publicacoes::ACOES_FIXAS[0],
                publicacoes::UNIDADES => $unidade,
                publicacoes::DATA => date('d/m/Y'),
                default => 'Texto de exemplo',
            };
        }
        return $valores;
    }

    /**
     * Linha de exemplo da modalidade, com valores que a importação aceita.
     *
     * @param string $entidade
     * @param int $userid
     * @return array
     */
    private static function linha_exemplo(string $entidade, int $userid): array {
        global $DB;
        $codigo = (self::PREFIXO_CODIGO[$entidade] ?? 'EXEM') . '9001';
        $eu = $userid > 0 ? (string) $DB->get_field('user', 'username', ['id' => $userid]) : '';
        $eu = $eu !== '' ? $eu : 'usuario';
        // Subturma por token (Nome#id quando o nome se repete): o exemplo precisa ser reimportável.
        $subturmaid = (int) $DB->get_field_select('local_gestaoacademica_subturma', 'id', '1 = 1', [], IGNORE_MULTIPLE);
        $subturmatoken = $subturmaid > 0
            ? self::token_registro('local_gestaoacademica_subturma', $subturmaid)
            : 'Subturma9001';

        // Grupo, turma e subturma: o exemplo traz as colunas atuais do cadastro —
        // usuários e a relação do tipo (coortes/grupos/turmas) — com um token que a
        // importação consegue resolver, para o arquivo baixado ser reimportável.
        $coorteexemplo = '';
        $coorteid = (int) $DB->get_field_select('cohort', 'id', '1 = 1', [], IGNORE_MULTIPLE);
        if ($coorteid > 0) {
            $coorte = $DB->get_record('cohort', ['id' => $coorteid], 'id, idnumber', IGNORE_MISSING);
            $coorteexemplo = $coorte && (string) $coorte->idnumber !== ''
                ? (string) $coorte->idnumber : (string) $coorteid;
        }

        return match ($entidade) {
            'grupo' => [$entidade, '0', $codigo, 'Grupo de exemplo', $eu, $coorteexemplo],
            'turma' => [$entidade, '0', $codigo, 'Turma de exemplo', $eu,
                self::token_ou_exemplo('local_gestaoacademica_grupo', 'Grupo9001')],
            'subturma' => [$entidade, '0', $codigo, 'Subturma de exemplo', $eu,
                self::token_ou_exemplo('local_gestaoacademica_turma', 'Turma9001')],
            'modalidade' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'enquete'),
                json_encode([['tipo' => 'escala10', 'enunciado' => 'Como você avalia o atendimento?']], JSON_UNESCAPED_UNICODE),
                // Perfis que veem a modalidade na escolha: vazio = todos.
                '',
            ],
            'enquete' => [
                $entidade,
                '0',
                (string) ($DB->get_field_select(enquetes::TABELA_MODALIDADE, 'title', '1 = 1', [], IGNORE_MULTIPLE) ?: 'Modalidade_de_enquete_9001'),
                $subturmatoken,
                $eu,
                // Unidade didática da enquete: opcional, então o exemplo mostra vazio.
                '',
                date('d/m/Y'),
                date('d/m/Y', time() + 30 * DAYSECS),
                'Não',
            ],
            'ocupacao' => [$entidade, '0', $codigo, 'Ocupação de exemplo',
                self::codigo_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação_9001'),
                self::codigo_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001')],
            'setor' => [$entidade, '0', $codigo, 'Setor de exemplo', 'SET'],
            'acao' => [$entidade, '0', $codigo, 'Ação_'],
            'publicacao_modalidade' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'publicacao'),
                '{{usuarios}} foi designado para {{ocupacoes}}',
                json_encode([
                    ['token' => 'usuarios', 'tipo' => publicacoes::USUARIOS],
                    ['token' => 'ocupacoes', 'tipo' => publicacoes::OCUPACOES],
                ], JSON_UNESCAPED_UNICODE),
                // Perfis que veem a modalidade na escolha: vazio = todos.
                '',
            ],
            'publicacao' => [
                $entidade,
                '0',
                (string) ($DB->get_field_select(publicacoes::TABELA_MODALIDADE, 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Modalidade_de_aviso_9001'),
                'comum|docente',
                json_encode(self::valores_exemplo_publicacao($userid), JSON_UNESCAPED_UNICODE),
            ],
            'curriculo_modulo_tipo' => [$entidade, '0', $codigo, 'Módulo de exemplo'],
            'curriculo_periodo_tipo' => [$entidade, '0', $codigo, 'Período de exemplo'],
            'curriculo_campo' => [$entidade, '0', $codigo, 'Campo de exemplo'],
            'curriculo' => [$entidade, '0', $codigo, 'Currículo de exemplo', date('d/m/Y')],
            'curriculo_vinculo' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                '80',
                self::codigo_ou_exemplo(curriculos::TABELA_CAMPO, 'Campo_curricular_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_MODULO, 'Módulo_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_PERIODO, 'Período_9001'),
                '',
            ],
            'curriculo_prerequisito' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                self::token_outra_unidade(),
            ],
            'curriculo_avaliacao_tipo' => [$entidade, '0', $codigo, 'Modalidade de avaliação de exemplo'],
            'curriculo_avaliacao' => [
                $entidade,
                '0',
                $codigo,
                'Avaliação da aprendizagem de exemplo',
                'AVA',
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'Ementa_9001'),
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
                self::token_ou_exemplo(curriculos::TABELA_AVALIACAO_TIPO, 'Modalidade_de_avaliação_9001'),
                '',
            ],
            'curso_tipo' => [$entidade, '0', $codigo, 'Modalidade de curso de exemplo'],
            'curso' => [
                $entidade,
                '0',
                $codigo,
                'Curso de exemplo',
                'CURSO',
                self::codigo_ou_exemplo(cursos::TABELA_TIPO, 'Modalidade_de_curso_9001'),
                date('d/m/Y'),
                date('d/m/Y', strtotime('+1 year')),
            ],
            'projeto' => [$entidade, '0', $codigo, 'Projeto de exemplo', 'PPC', '75',
                '[{"tipocodigo": "Modalidade_de_avaliação_9001", "peso": 2}, '
                . '{"tipocodigo": "Modalidade_de_avaliação_9002", "peso": 3}]',
                '[{"unidade": "'
                . self::codigo_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001')
                . '", "certificacoes": ["'
                . self::codigo_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação_9001')
                . '"]}]'],
            'curso_vinculo' => [
                $entidade,
                '0',
                self::codigo_ou_exemplo(cursos::TABELA_CURSO, 'Curso_9001'),
                self::codigo_ou_exemplo(projetos::TABELA, 'Projeto_9001'),
                self::codigo_ou_exemplo(curriculos::TABELA_CURRICULO, 'Currículo_9001'),
                self::codigo_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001'),
                self::token_ou_exemplo('local_gestaoacademica_turma', 'Turma9001'),
                self::token_ou_exemplo(especialidades::TABELA_ESPECIALIDADE, 'Especialidade_9001'),
            ],
            'legenda' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo(legendas::TABELA_CATEGORIA, 'Fatos observados'),
                'Legenda de exemplo',
                'FAT',
                'Não',
                'Sim',
                'Não',
            ],
            'diario' => [
                $entidade,
                '0',
                'Diário_de_instrução_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'diario'),
                (string) ($DB->get_field_select('course', 'fullname', 'id > 1', [], IGNORE_MULTIPLE)
                    ?: 'Curso exemplo'),
                json_encode(self::eventos_exemplo_lista(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                '',
                '',
                '',
                json_encode([['usuario' => $eu, 'observacao' => '', 'fatos' => []]],
                    JSON_UNESCAPED_UNICODE),
            ],
            'rotina' => self::exemplo_rotina($entidade),
            'rotina_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'Modalidade de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade_de_fluxo_9001',
                    rotinas::MODALIDADE),
                // Check-list opcional: vazio = sem check-list.
                '',
                // Perfis que veem a modalidade na escolha: vazio = todos.
                '',
            ],
            'diario_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'Modalidade de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade_de_fluxo_9001',
                    diarios::MODALIDADE),
                '',
                '',
            ],
            'lista_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'Modalidade de exemplo',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade_de_fluxo_9001',
                    listas_presenca::MODALIDADE),
                '',
                '',
            ],
            'metodologia' => [
                $entidade,
                '0',
                $codigo,
                'Metodologia de exemplo',
                'MTD',
            ],
            'competencia_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'MDC',
                'Competência comportamental',
            ],
            'docencia' => [
                $entidade,
                '0',
                $codigo,
                'Designação de exemplo',
                $eu,
                (string) ($DB->get_field_select('local_gestaoacademica_unidade_curricular', 'title',
                    '1 = 1', [], IGNORE_MULTIPLE) ?: 'Unidade_didática_9001'),
                '1',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'Ocupação9001'),
                self::token_ou_exemplo(estrutura::TABELA_SETOR, 'Setor9001'),
                self::token_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação9001'),
                date('d/m/Y'),
                date('d/m/Y', time() + 365 * DAYSECS),
                '',
            ],
            'lista_presenca' => [
                $entidade,
                '0',
                'Lista_de_presença_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'lista_presenca'),
                self::codigo_ou_exemplo(projetos::TABELA, 'Projeto_9001'),
                $eu,
                'Não',
                'Não',
                '',
                json_encode(self::eventos_exemplo_lista(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                json_encode([['usuario' => $eu, 'presenca' => 'P', 'motivo' => '']], JSON_UNESCAPED_UNICODE),
            ],
            'vinculo' => [$entidade, '0', $eu, '', ''],
            'tipo_uc' => [$entidade, '0', $codigo],
            'unidade' => [
                $entidade,
                '0',
                $codigo,
                'Unidade de exemplo',
                // Sigla opcional, como no formulário.
                'UD',
                // Cor e relações opcionais: vazio grava sem elas.
                '',
                self::token_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001'),
                self::token_ou_exemplo(especialidades::TABELA_CERTIFICACAO, 'Certificação_9001'),
                // Categoria fixa: o tipo é criado na importação, sem depender de cadastro prévio.
                unidades::TIPOS_UNIDADE[0],
            ],
            'ementa' => [
                $entidade,
                '0',
                $codigo,
                'Ementa de exemplo',
                self::token_ou_exemplo(unidades::TABELA_UNIDADE, 'Unidade_didática_9001'),
            ],
            'elemento' => [
                $entidade,
                '0',
                $codigo,
                'Conteúdo de exemplo',
                self::token_ou_exemplo(unidades::TABELA_EMENTA, 'Ementa_9001'),
                'Te/Pr',
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
                self::token_ou_exemplo(unidades::TABELA_TIPO_CONTEUDO, 'Conceitual'),
            ],
            'fluxo_tipo' => [$entidade, '0', $codigo,
                implode('|', enquetes::MODALIDADES), 'Não', 'analise:' . $eu . '|arquivamento:' . $eu],
            'informe_modalidade' => [
                $entidade,
                '0',
                $codigo,
                'Modalidade de check-list de exemplo',
                '[{"ordem": 1, "texto": "Documentação anexada"}]',
            ],
            'informe_modalidade_texto' => [
                $entidade,
                '0',
                $codigo,
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'informe'),
                '[{"nome": "Relato", "tipo": "texto"}, {"nome": "Responsável", "tipo": "input"}]',
                // Vazio = a modalidade aparece para todos os perfis.
                '',
            ],
            'informe' => [
                $entidade,
                '0',
                'Formulário_9001',
                self::codigo_ou_exemplo_modalidade(enquetes::TABELA_TIPO, 'Modalidade de fluxo 9001', 'informe'),
                '',
                '',
                // `legendas` é só leitura na exportação: a importação de informe não
                // carrega os campos da modalidade (§16).
                '',
            ],
            'quadro' => [$entidade, '0', $codigo, 'Quadro de exemplo', 'QDR'],
            'certificacao' => [$entidade, '0', $codigo, 'Certificação de exemplo', 'Certificação_',
                self::token_ou_exemplo(competencias::TABELA_PERFIL, 'Perfil_de_egresso_9001')],
            'especialidade' => [
                $entidade,
                '0',
                $codigo,
                'Especialidade de exemplo',
                'ESP',
                self::token_ou_exemplo(especialidades::TABELA_QUADRO, 'Quadro_9001'),
            ],
            'competencia' => [
                $entidade,
                '0',
                $codigo,
                'Competência de exemplo',
            ],
            'perfil' => [
                $entidade,
                '0',
                $codigo,
                'Perfil de exemplo',
                'PER',
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'funcao_cognitiva' => [
                $entidade,
                '0',
                $codigo,
                'Função cognitiva de exemplo',
                'FCOG',
            ],
            'contexto' => [
                $entidade,
                '0',
                $codigo,
                'Contexto ocupacional de exemplo',
                'CTX',
                self::token_ou_exemplo(estrutura::TABELA_OCUPACAO, 'Ocupação_9001'),
                self::token_ou_exemplo(competencias::TABELA_COMPETENCIA, 'COMP9001'),
            ],
            'agenda' => [
                $entidade,
                '0',
                $codigo,
                self::token_ou_exemplo(programacao::TABELA_MODALIDADE, 'Modalidade_de_horário_9001'),
                'Agenda de exemplo',
                self::token_ou_exemplo(cursos::TABELA_CURSO, 'Curso_9001'),
                self::token_ou_exemplo('local_gestaoacademica_subturma', 'Subturma_9001'),
            ],
            'horario_modalidade' => [
                $entidade,
                '0',
                $codigo,
                json_encode([
                    ['name' => 'Aula', 'starttime' => '08:00', 'endtime' => '10:00'],
                ], JSON_UNESCAPED_UNICODE),
            ],
            // Só sem nenhuma programação gravada (com programação, o arquivo é a atual,
            // em `modalidade()`): um dia com os tempos da modalidade de horário da
            // agenda e o curso e as subturmas herdados dela; unidades e docentes, a
            // preencher.
            'programacao' => self::exemplo_programacao(),
            'neuro_atividade' => [
                $entidade,
                '0',
                self::token_ou_exemplo('local_gestaoacademica_unidade_curricular', 'Unidade_didática_9001'),
                (string) ($DB->get_field_select('course', 'fullname', 'id > 1', [], IGNORE_MULTIPLE)
                    ?: 'Curso exemplo'),
                neuro_atividades::AREAS[neuro_atividades::AREA_PADRAO],
                '',
                '',
            ],
            'livro_notas' => array_merge([$entidade, '0'], avaliacao_aprendizagem::exemplo_csv()),
        };
    }

    /**
     * Valida a entidade do CSV. Entidade desconhecida não chega às telas nem ao banco.
     *
     * @param string $entidade
     * @return void
     */
    private static function validar_entidade(string $entidade): void {
        if (!in_array($entidade, self::ENTIDADES, true)) {
            throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
        }
    }

    /**
     * Resolve todos os vínculos de uma linha conforme o tipo. Usa uma busca por campo,
     * sem consulta por coorte. Devolve os ids e os tokens que não existem.
     *
     * @param array $linha
     * @param string $tipo
     * @return array ['vinculos' => array, 'nao_encontrados' => string[]]
     */
    public static function resolver_vinculos(array $linha, string $tipo): array {
        $mapa = match ($tipo) {
            'grupo' => [
                'userids' => ['usuarios', 'user', 'username'],
                'cohortids' => ['coortes', 'cohort', 'idnumber'],
            ],
            'turma' => [
                'userids' => ['usuarios', 'user', 'username'],
                'groupids' => ['grupos', 'local_gestaoacademica_grupo', 'title'],
            ],
            default => [
                'userids' => ['usuarios', 'user', 'username'],
                'turmaids' => ['turmas', 'local_gestaoacademica_turma', 'title'],
            ],
        };
        $vinculos = [];
        $naoencontrados = [];
        foreach ($mapa as $destino => [$coluna, $tabela, $campo]) {
            $resultado = self::resolver_ids((string) ($linha[$coluna] ?? ''), $tabela, $campo);
            $vinculos[$destino] = $resultado['ids'];
            foreach ($resultado['nao_encontrados'] as $token) {
                $naoencontrados[] = $coluna . ':' . $token;
            }
        }
        return ['vinculos' => $vinculos, 'nao_encontrados' => $naoencontrados];
    }

    /**
     * Resolve uma lista de tokens separados por | em ids. Cada token é um id numérico
     * ou um nome. Token não encontrado vira erro, nunca é descartado em silêncio.
     *
     * @param string $valor tokens separados por |
     * @param string $tabela tabela ou 'user' / 'cohort'
     * @param string $campo campo de busca por nome
     * @param bool $deduplicar remove ids repetidos (falso só no aviso, onde a posição é a linha)
     * @return array ['ids' => int[], 'nao_encontrados' => string[]]
     */
    public static function resolver_ids(string $valor, string $tabela, string $campo, bool $deduplicar = true): array {
        global $DB;
        $ids = [];
        $naoencontrados = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            if (ctype_digit($token)) {
                // Id numérico: confirma que o registro existe.
                if ($DB->record_exists($tabela, ['id' => (int) $token])) {
                    $ids[] = (int) $token;
                } else {
                    $naoencontrados[] = $token;
                }
                continue;
            }
            // Nome#id: o id desambigua nomes repetidos sem renomear o registro. O nome
            // precisa bater com o registro de id informado, senão é erro.
            if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
                if ($DB->record_exists($tabela, ['id' => (int) $partes[2], $campo => $partes[1]])) {
                    $ids[] = (int) $partes[2];
                } else {
                    $naoencontrados[] = $token;
                }
                continue;
            }
            // Nome: exige correspondência única. Zero ou mais de um registro vira erro,
            // para não vincular ao registro errado.
            $registros = $DB->get_records($tabela, [$campo => $token], '', 'id');
            if (count($registros) === 1) {
                $ids[] = (int) reset($registros)->id;
            } else if (count($registros) > 1) {
                $naoencontrados[] = $token . ' (ambíguo: ' . count($registros) . ' registros)';
            } else {
                $naoencontrados[] = $token;
            }
        }
        // Aviso: as listas são pareadas por linha, então a repetição é
        // significativa e `$deduplicar` fica falso; nas demais entidades a lista
        // é um conjunto de escolhas do multiselect.
        return ['ids' => $deduplicar ? array_values(array_unique($ids)) : $ids,
            'nao_encontrados' => $naoencontrados];
    }

    /**
     * Token de um registro existente ou o código de exemplo, quando a tabela está vazia.
     *
     * @param string $tabela
     * @param string $exemplo
     * @return string
     */
    private static function token_ou_exemplo(string $tabela, string $exemplo): string {
        global $DB;
        $id = (int) $DB->get_field_select($tabela, 'id', '1 = 1', [], IGNORE_MULTIPLE);
        return $id > 0 ? self::token_registro($tabela, $id) : $exemplo;
    }

    /**
     * Token de um registro: Nome#id quando o nome se repete, senão só o nome.
     *
     * @param string $tabela
     * @param int $id
     * @return string
     */
    private static function token_registro(string $tabela, int $id): string {
        global $DB;
        $registro = $DB->get_record($tabela, ['id' => $id], 'id, title', IGNORE_MISSING);
        if (!$registro) {
            return '';
        }
        $repetido = $DB->count_records($tabela, ['title' => $registro->title]) > 1;
        return $repetido ? $registro->title . '#' . $registro->id : $registro->title;
    }

    /**
     * Valida e converte uma linha para os dados que o serviço da entidade espera.
     *
     * @param array $linha linha já mapeada pelo cabeçalho
     * @param string $entidade
     * @return array ['dados' => array, 'erros' => string[]]
     */
    private static function preparar(array $linha, string $entidade): array {
        if ($linha['tipo'] !== $entidade) {
            return ['dados' => [], 'erros' => ['Tipo "' . $linha['tipo'] . '" não corresponde a "' . $entidade . '".']];
        }
        // Só exige Nome/Dispersão de quem tem a coluna no cabeçalho da entidade: o
        // Título (`codigo`) é o rótulo das etapas que deixaram de pedir Nome (§6). A
        // lista fixa de isenções esquecia entidades (enquete, modalidade, cadastros
        // de base) e recusava com “Informe o nome.” todo arquivo delas — inclusive o
        // do botão **Baixar arquivo de exemplo**. A regra agora sai do próprio
        // cabeçalho, que já é a fonte do arquivo.
        if (in_array('nome', self::CABECALHOS[$entidade], true) && $linha['nome'] === '') {
            return ['dados' => [], 'erros' => ['Informe o nome.']];
        }
        // Enquete tem código automático: a coluna é informativa e não é exigida na importação.
        // A metodologia didática também não exige: vazia, o serviço gera o próximo Metodologia_
        // (preenchida, o código digitado é o que fica — o campo é editável na tela).
        if (
            $entidade !== 'metodologia' && !in_array($entidade, self::CODIGO_AUTOMATICO, true)
                && !in_array($entidade, ['programacao', 'neuro_atividade', 'livro_notas'], true)
                && $linha['codigo'] === ''
        ) {
            return ['dados' => [], 'erros' => ['Informe o código.']];
        }

        $preparada = match ($entidade) {
            'grupo', 'turma', 'subturma' => self::preparar_cadastro($linha, $entidade),
            'modalidade' => self::preparar_modalidade($linha),
            'enquete' => self::preparar_enquete($linha),
            'setor' => ['dados' => [
                'title' => $linha['codigo'],
                'description' => (string) ($linha['descricao'] ?? ''),
                'sigla' => (string) ($linha['sigla'] ?? ''),
            ], 'erros' => []],
            'ocupacao' => self::preparar_ocupacao($linha),
            // A ação tem sigla própria no cadastro (o cabeçalho dela traz a coluna),
            // como a certificação. Sem esta rota a linha caía
            // no `default` (vínculo) e a prévia cobrava um usuário que a etapa não tem.
            'acao' => ['dados' => [
                'title' => $linha['codigo'],
                'sigla' => (string) ($linha['sigla'] ?? ''),
            ], 'erros' => []],
            'tipo_uc' => self::preparar_simples($linha, true),
            'unidade' => self::preparar_unidade($linha),
            'ementa' => self::preparar_ementa($linha),
            'elemento' => self::preparar_elemento($linha),
            'fluxo_tipo' => self::preparar_tipo($linha),
            'informe_modalidade' => self::preparar_simples_itens($linha),
            'informe_modalidade_texto' => self::preparar_modalidade_informe_texto($linha),
            'informe' => self::preparar_informe($linha),
            'quadro' => self::preparar_simples($linha),
            'certificacao' => self::preparar_certificacao($linha),
            'especialidade' => self::preparar_especialidade($linha),
            'competencia' => self::preparar_competencia($linha),
            'perfil' => self::preparar_perfil($linha),
            'funcao_cognitiva' => self::preparar_funcao_cognitiva($linha),
            'contexto' => self::preparar_contexto($linha),
            // Agenda não tem coluna de nome no arquivo, mas leva a descrição.
            'agenda' => self::preparar_agenda($linha),
            'horario_modalidade' => self::preparar_horario_modalidade($linha),
            'publicacao_modalidade' => self::preparar_publicacao_modalidade($linha),
            'publicacao' => self::preparar_publicacao($linha),
            'curriculo_modulo_tipo', 'curriculo_periodo_tipo', 'curriculo_campo',
                'curriculo_avaliacao_tipo', 'curso_tipo' => self::preparar_simples($linha, true),
            'projeto' => self::preparar_simples($linha),
            'curriculo' => self::preparar_curriculo($linha),
            'curriculo_vinculo' => self::preparar_curriculo_vinculo($linha),
            'curriculo_prerequisito' => self::preparar_curriculo_prerequisito($linha),
            'curriculo_avaliacao' => self::preparar_curriculo_avaliacao($linha),
            'curso' => self::preparar_curso($linha),
            'curso_vinculo' => self::preparar_curso_vinculo($linha),
            'lista_presenca' => self::preparar_lista_presenca($linha),
            'legenda' => self::preparar_legenda($linha),
            'diario' => self::preparar_diario($linha),
            'rotina' => self::preparar_rotina($linha),
            'rotina_modalidade' => self::preparar_rotina_modalidade($linha),
            'diario_modalidade' => self::preparar_rotina_modalidade($linha, diarios::MODALIDADE),
            'lista_modalidade' => self::preparar_rotina_modalidade($linha, listas_presenca::MODALIDADE),
            'metodologia' => self::preparar_metodologia($linha),
            'competencia_modalidade' => self::preparar_competencia_modalidade($linha),
            'docencia' => self::preparar_docencia($linha),
            'neuro_atividade' => self::preparar_neuro_atividade($linha),
            'livro_notas' => self::preparar_livro_notas($linha),
            'nivel_complexidade' => niveis_complexidade::preparar_csv($linha),
            default => $entidade === 'programacao'
                ? self::preparar_programacao($linha)
                : self::preparar_vinculo($linha),
        };
        // "Arquivado" é a mesma coluna em todas as entidades que têm o campo:
        // vazio ou "Não" = ativo (padrão); o serviço grava pela chave do payload.
        if (isset(self::ARQUIVAVEIS[$entidade]) && empty($preparada['erros'])) {
            $preparada['dados']['arquivado'] = self::sim_nao((string) ($linha['arquivado'] ?? ''));
        }
        return $preparada;
    }



    /**
     * Modalidades da modalidade de fluxo, separadas por `|` e escritas por nome ou código.
     *
     * A importação sempre cria o tipo: sem ao menos uma modalidade ela não
     * apareceria em dropdown nenhum, então a linha é recusada (§11).
     *
     * @param string $valor
     * @return array ['modalidades' => string[], 'erros' => string[]]
     */
    private static function modalidades_do_csv(string $valor): array {
        $mapa = [
            'enquete' => 'enquete',
            'informe' => 'informe',
            'publicacao' => 'publicacao',
            'aviso' => 'publicacao',
            'lista_presenca' => 'lista_presenca',
            'lista de presenca' => 'lista_presenca',
            'lista de presença' => 'lista_presenca',
            'diario' => 'diario',
            'diário' => 'diario',
            'diario de instrucao' => 'diario',
            'diário de instrução' => 'diario',
            'rotina' => 'rotina',
            'diario de rotina' => 'rotina',
            'diário de rotina' => 'rotina',
        ];
        $modalidades = [];
        $erros = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            $codigo = $mapa[\core_text::strtolower($token)] ?? '';
            if ($codigo === '') {
                $erros[] = 'Modalidade inválida: ' . $token
                    . ' (use enquete, informe, publicacao, lista_presenca ou diario).';
                continue;
            }
            if (!in_array($codigo, $modalidades, true)) {
                $modalidades[] = $codigo;
            }
        }
        if (!$modalidades && !$erros) {
            $erros[] = 'Informe ao menos uma modalidade da modalidade de fluxo.';
        }
        return ['modalidades' => $modalidades, 'erros' => $erros];
    }

    /**
     * Fila de tarefas do tipo, no formato `analise:usuario|arquivamento:usuario`.
     *
     * A validação da ordem (1+ análises e exatamente 1 arquivamento no fim) não
     * fica aqui: é a de `tarefas::normalizar()`, a mesma do formulário.
     *
     * @param string $valor
     * @return array ['tarefas' => array, 'erros' => string[]]
     */
    private static function tarefas_do_csv(string $valor): array {
        $tarefas = [];
        $erros = [];
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            $partes = explode(':', $token, 2);
            if (count($partes) !== 2) {
                $erros[] = 'Tarefa inválida: ' . $token . ' (use analise:usuario ou arquivamento:usuario).';
                continue;
            }
            $papel = strtolower(trim($partes[0]));
            $userid = self::usuario_por_token(trim($partes[1]));
            if (!$userid) {
                $erros[] = 'Usuário não encontrado: ' . trim($partes[1]);
                continue;
            }
            $tarefas[] = ['tipo' => $papel, 'userid' => $userid];
        }
        if (!$erros) {
            try {
                $tarefas = tarefas::normalizar($tarefas);
            } catch (\moodle_exception $e) {
                $erros[] = $e->getMessage();
            }
        }
        return ['tarefas' => $tarefas, 'erros' => $erros];
    }






    /**
     * Conteúdo curricular: ementas e competências por nome/id.
     *
     * @param array $linha
     * @return array
     */
    /**
     * Booleano do CSV: Sim/Não (também aceita 1/0, true/false e s/n).
     *
     * O campo vazio é falso: a natureza (Te/Pr) é opcional no conteúdo de
     * aprendizagem, então as duas células vazias gravam o conteúdo sem marcação.
     *
     * @param string $valor
     * @return int 1 ou 0
     */
    private static function sim_nao(string $valor): int {
        return in_array(trim(\core_text::strtolower($valor)), ['sim', '1', 'true', 's'], true) ? 1 : 0;
    }

    /**
     * Texto da coluna Te/Pr do conteúdo curricular, como a lista e o formulário
     * mostram: Te, Pr ou as duas.
     *
     * @param bool $teoria
     * @param bool $pratica
     * @return string
     */
    private static function tepr(bool $teoria, bool $pratica): string {
        if ($teoria && $pratica) {
            return 'Te/Pr';
        }
        if ($teoria) {
            return 'Te';
        }
        return $pratica ? 'Pr' : '';
    }

    /**
     * Natureza do conteúdo curricular lida da célula Te/Pr.
     *
     * Aceita Te, Pr e as duas marcações juntas ("Te/Pr", "Te - Pr", "Te e Pr").
     * A célula vazia grava o conteúdo sem natureza, como o campo opcional do
     * formulário.
     *
     * @param string $valor
     * @return array{teoria: int, pratica: int}
     */
    private static function natureza(string $valor): array {
        $texto = \core_text::strtolower(trim($valor));
        $texto = strtr($texto, [
            'á' => 'a', 'ã' => 'a', 'â' => 'a', 'à' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ç' => 'c',
        ]);
        $partes = preg_split('/[^a-z]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $natureza = ['teoria' => 0, 'pratica' => 0];
        foreach ($partes as $parte) {
            if (in_array($parte, ['te', 'teoria', 'teorica', 'teoricas', 'teorico', 'teoricos'], true)) {
                $natureza['teoria'] = 1;
            }
            if (in_array($parte, ['pr', 'pratica', 'praticas', 'pratico', 'praticos'], true)) {
                $natureza['pratica'] = 1;
            }
        }
        return $natureza;
    }


    /**
     * Próximo código de uma entidade cujo código é gerado pelo sistema.
     *
     * As entidades do currículo e a enquete não aparecem aqui: os próprios
     * serviços geram o código e ignoram o valor recebido.
     *
     * @param string $entidade
     * @return string código, ou string vazia quando o serviço gera sozinho
     */
    private static function codigo_automatico(string $entidade): string {
        return match ($entidade) {
            'fluxo_tipo' => informes::proximo_codigo('tipo'),
            'informe_modalidade' => informes::proximo_codigo('modalidade'),
            'informe_modalidade_texto' => informes::proximo_codigo('modalidadetexto'),
            'quadro' => especialidades::proximo_codigo('quadro'),
            'especialidade' => especialidades::proximo_codigo('especialidade'),
            'certificacao' => especialidades::proximo_codigo('certificacao'),
            'competencia' => competencias::proximo_codigo(competencias::COMPETENCIA),
            'perfil' => competencias::proximo_codigo(competencias::PERFIL),
            'funcao_cognitiva' => competencias::proximo_codigo(competencias::FUNCAO_COGNITIVA),
            'contexto' => estrutura::proximo_codigo(estrutura::CONTEXTO),
            'agenda' => programacao::proximo_codigo(programacao::AGENDA),
            'horario_modalidade' => programacao::proximo_codigo(programacao::MODALIDADE),
            'publicacao_modalidade' => publicacoes::proximo_codigo(),
            'legenda' => legendas::proximo_codigo(),
            'diario' => diarios::proximo_codigo(),
            'rotina' => rotinas::proximo_codigo(),
            'rotina_modalidade' => rotinas::proximo_codigo_modalidade(),
            'diario_modalidade' => diario_modalidades::proximo_codigo_modalidade(),
            'lista_modalidade' => lista_modalidades::proximo_codigo_modalidade(),
            'docencia' => docencias::proximo_codigo(),
            default => '',
        };
    }






    /**
     * Normaliza a lista de itens da check-list vinda do CSV.
     *
     * Aceita o texto solto e o objeto {texto, cumprido} da exportação.
     *
     * @param array $itens
     * @return array lista de {texto, cumprido}
     */
    private static function itens_checklist(array $itens): array {
        $saida = [];
        foreach ($itens as $item) {
            $texto = trim((string) (is_array($item) ? ($item['texto'] ?? '') : $item));
            if ($texto === '') {
                continue;
            }
            $saida[] = [
                'texto' => $texto,
                'cumprido' => is_array($item) && !empty($item['cumprido']),
            ];
        }
        return $saida;
    }

























    /**
     * Id de um evento da programação pelo dia, horário e nome.
     *
     * Duas ocorrências iguais (duas agendas no mesmo dia e horário, com o mesmo
     * nome) são ambíguas e não são resolvidas: o erro aponta a linha.
     *
     * @param array $evento chaves data, name, starttime e endtime
     * @return int 0 quando não existe ou é ambíguo
     */
    private static function id_evento_programacao(array $evento): int {
        global $DB;
        $data = self::timestamp_data((string) ($evento['data'] ?? ''));
        $starttime = trim((string) ($evento['starttime'] ?? ''));
        $name = trim((string) ($evento['name'] ?? ''));
        if ($data === null || $starttime === '' || $name === '') {
            return 0;
        }
        $params = ['data' => $data, 'starttime' => $starttime, 'nomeev' => $name];
        $filtro = '';
        $endtime = trim((string) ($evento['endtime'] ?? ''));
        if ($endtime !== '') {
            $filtro = ' AND ev.endtime = :endtime';
            $params['endtime'] = $endtime;
        }
        $sql = "SELECT ev.id
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
                 WHERE d.data = :data AND ev.starttime = :starttime AND ev.name = :nomeev" . $filtro;
        $registros = $DB->get_records_sql($sql, $params, 0, 2);
        return count($registros) === 1 ? (int) reset($registros)->id : 0;
    }

    /**
     * Id de um registro por id, código ou nome (único).
     *
     * Os vínculos novos apontam para dois registros ao mesmo tempo (currículo e
     * unidade, curso e projeto...): aceitar o código (como na exportação), o nome
     * e o `Nome#id` deixa o arquivo escrito à mão funcionar sem consultar ids.
     *
     * @param string $tabela tabela com colunas id, code e name
     * @param string $token
     * @return int 0 quando não existe ou o nome é ambíguo
     */
    private static function id_por_token(string $tabela, string $token): int {
        global $DB;
        $token = trim($token);
        if ($token === '') {
            return 0;
        }
        if (ctype_digit($token)) {
            return $DB->record_exists($tabela, ['id' => (int) $token]) ? (int) $token : 0;
        }
        if (preg_match('/^(.+)#(\d+)$/', $token, $partes)) {
            return $DB->record_exists($tabela, ['id' => (int) $partes[2], 'title' => $partes[1]])
                ? (int) $partes[2] : 0;
        }
        $porcodigo = (int) $DB->get_field($tabela, 'id', ['title' => $token]);
        if ($porcodigo) {
            return $porcodigo;
        }
        $registros = $DB->get_records($tabela, ['title' => $token], '', 'id');
        return count($registros) === 1 ? (int) reset($registros)->id : 0;
    }

    /**
     * Id de um registro por id, código ou nome, restrito a uma modalidade.
     *
     * O tipo de lista de presença divide a tabela dos tipos com enquetes,
     * informes e avisos: sem o filtro, um código de outro fluxo seria aceito.
     *
     * @param string $tabela
     * @param string $token
     * @param string $modalidade
     * @return int
     */
    private static function id_por_token_modalidade(string $tabela, string $token, string $modalidade): int {
        $id = self::id_por_token($tabela, $token);
        if ($id <= 0 || $tabela !== enquetes::TABELA_TIPO) {
            return $id;
        }
        // A modalidade de fluxo atende várias modalidades: o token vale quando a lista dele
        // inclui o fluxo que está importando.
        return enquetes::tipo_atende($id, $modalidade) ? $id : 0;
    }



    /**
     * Área da atividade especializada: chave gravada, rótulo da tela ou vazio.
     *
     * @param string $valor
     * @return string chave de `neuro_atividades::AREAS`, vazio quando desconhecido
     */
    private static function area_neuro_atividade(string $valor): string {
        $valor = \core_text::strtolower(trim($valor));
        if ($valor === '') {
            return neuro_atividades::AREA_PADRAO;
        }
        $mapa = [];
        foreach (neuro_atividades::AREAS as $chave => $rotulo) {
            $mapa[$chave] = $chave;
            $mapa[\core_text::strtolower($rotulo)] = $chave;
        }
        return $mapa[$valor] ?? '';
    }

    /**
     * Resolve quizzes ou lessons do curso escolhido: id numérico, nome ou Nome#id.
     *
     * Nome repetido no mesmo curso é ambíguo e recusa a linha (use o id);
     * atividade de outro curso também é recusada, como no serviço.
     *
     * @param int $courseid
     * @param string $valor tokens separados por |
     * @param array $validos id e name das atividades do curso
     * @return array ['ids' => int[], 'erros' => string[]]
     */
    private static function resolver_atividades_neuro(int $courseid, string $valor, array $validos): array {
        $ids = [];
        $erros = [];
        $pornome = [];
        foreach ($validos as $item) {
            $pornome[\core_text::strtolower(trim((string) $item['name']))][] = (int) $item['id'];
        }
        $permitidos = array_column($validos, 'id');
        foreach (array_filter(array_map('trim', explode('|', $valor)), 'strlen') as $token) {
            if (str_contains($token, '#')) {
                $token = trim(substr($token, strrpos($token, '#') + 1));
            }
            if (ctype_digit($token)) {
                if (in_array((int) $token, $permitidos, true)) {
                    $ids[] = (int) $token;
                } else {
                    $erros[] = 'Atividade fora do curso: ' . $token . '.';
                }
                continue;
            }
            $encontrados = $pornome[\core_text::strtolower($token)] ?? [];
            if (count($encontrados) === 1) {
                $ids[] = $encontrados[0];
            } else if (count($encontrados) > 1) {
                $erros[] = 'Atividade ambígua no curso: ' . $token . ' (use o id).';
            } else {
                $erros[] = 'Atividade não encontrada no curso: ' . $token . '.';
            }
        }
        return ['ids' => array_values(array_unique($ids)), 'erros' => $erros];
    }

    /**
     * Título (código) de um registro para a coluna de referência do CSV.
     *
     * @param string $tabela tabela do registro
     * @param int $id id do registro
     * @return string vazio quando o id é 0
     */
    private static function codigo_registro(string $tabela, int $id): string {
        global $DB;
        return $id > 0 ? (string) $DB->get_field($tabela, 'title', ['id' => $id]) : '';
    }

    /**
     * Código do primeiro registro da tabela, ou o código de exemplo quando ela
     * está vazia: a linha de exemplo precisa ser reimportável.
     *
     * @param string $tabela
     * @param string $exemplo
     * @return string
     */
    private static function codigo_ou_exemplo(string $tabela, string $exemplo): string {
        global $DB;
        $codigo = (string) $DB->get_field_select($tabela, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        return $codigo !== '' ? $codigo : $exemplo;
    }

    /**
     * Código do primeiro registro da modalidade, ou o código de exemplo.
     *
     * @param string $tabela
     * @param string $exemplo
     * @param string $modalidade
     * @return string
     */
    private static function codigo_ou_exemplo_modalidade(string $tabela, string $exemplo, string $modalidade): string {
        global $DB;
        if ($tabela === enquetes::TABELA_TIPO) {
            // Primeiro tipo que atende a modalidade: o exemplo precisa ser reimportável.
            $tipos = enquetes::listar_tipos($modalidade);
            return $tipos ? (string) reset($tipos)->title : $exemplo;
        }
        $codigo = (string) $DB->get_field_select($tabela, 'title', '1 = 1', [], IGNORE_MULTIPLE);
        return $codigo !== '' ? $codigo : $exemplo;
    }

    /**
     * Token de um curso do Moodle: nome completo e, quando se repete, Nome#id.
     *
     * A tabela do curso não tem coluna `name` (é `fullname`), então o token não
     * pode usar o `token_registro()` das demais tabelas.
     *
     * @param int $courseid
     * @return string
     */
    private static function token_curso(int $courseid): string {
        global $DB;
        $curso = $DB->get_record('course', ['id' => $courseid], 'id, fullname', IGNORE_MISSING);
        if (!$curso) {
            return '';
        }
        $repetido = $DB->count_records('course', ['fullname' => $curso->fullname]) > 1;
        return $repetido ? $curso->fullname . '#' . $curso->id : $curso->fullname;
    }

    /**
     * Unidade didática diferente da primeira, para o exemplo do pré-requisito.
     *
     * A própria unidade não pode ser pré-requisito de si e o serviço descarta o id
     * repetido: um exemplo que apontasse para a mesma unidade limparia os
     * pré-requisitos do vínculo em vez de acrescentar um.
     *
     * @return string token da segunda unidade, ou o código de exemplo
     */
    private static function token_outra_unidade(): string {
        global $DB;
        $unidades = $DB->get_records(unidades::TABELA_UNIDADE, null, 'id ASC', 'id', 0, 2);
        $segunda = array_values($unidades)[1] ?? null;
        return $segunda
            ? self::token_registro(unidades::TABELA_UNIDADE, (int) $segunda->id)
            : 'Unidade_didática_9002';
    }

    /**
     * Eventos de exemplo da lista de presença: um evento real da programação,
     * quando existe (a modalidade precisa de um evento que a importação resolva).
     *
     * @return array
     */
    private static function eventos_exemplo_lista(): array {
        global $DB;
        $sql = "SELECT ev.name, ev.starttime, ev.endtime, d.data
                  FROM {" . programacao::TABELA_EVENTO . "} ev
                  JOIN {" . programacao::TABELA_DIA . "} d ON d.id = ev.diaid
              ORDER BY d.data ASC, ev.starttime ASC, ev.id ASC";
        $registros = $DB->get_records_sql($sql, [], 0, 1);
        if (!$registros) {
            return [];
        }
        $evento = reset($registros);
        return [[
            'data' => date('Y-m-d', (int) $evento->data),
            'starttime' => (string) $evento->starttime,
            'endtime' => (string) $evento->endtime,
            'name' => (string) $evento->name,
        ]];
    }

    /**
     * Usuário por username ou id numérico. Username é único no Moodle.
     *
     * @param string $token
     * @return int 0 quando não existe
     */
    private static function usuario_por_token(string $token): int {
        global $DB;
        $token = trim($token);
        if ($token === '') {
            return 0;
        }
        $campo = ctype_digit($token) ? 'id' : 'username';
        return (int) $DB->get_field('user', 'id', [$campo => $token, 'deleted' => 0]);
    }

    /**
     * Id de tipo ou modalidade pelo código único.
     *
     * @param string $tabela
     * @param string $codigo
     * @return int 0 quando não existe
     */
    private static function id_por_codigo(string $tabela, string $codigo): int {
        global $DB;
        $codigo = trim($codigo);
        return $codigo === '' ? 0 : (int) $DB->get_field($tabela, 'id', ['title' => $codigo]);
    }

    /**
     * Converte dd/mm/aaaa ou aaaa-mm-dd em timestamp. O encerramento vai até o fim do dia.
     *
     * @param string $data
     * @param bool $fimdodia
     * @return int|null null quando a data é inválida
     */
    private static function timestamp_data(string $data, bool $fimdodia = false): ?int {
        $texto = trim($data);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texto, $m)) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $texto, $m)) {
            [$ano, $mes, $dia] = [(int) $m[3], (int) $m[2], (int) $m[1]];
        } else {
            return null;
        }
        if (!checkdate($mes, $dia, $ano)) {
            return null;
        }
        return $fimdodia
            ? make_timestamp($ano, $mes, $dia, 23, 59, 59)
            : make_timestamp($ano, $mes, $dia, 0, 0, 0);
    }

    /**
     * Lê o cabeçalho e as linhas (ignora linhas vazias). Chaves das linhas = número no arquivo.
     *
     * @param string $conteudo
     * @return array ['cabecalho' => array, 'linhas' => array]
     */
    private static function ler(string $conteudo): array {
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo);
        $delimitador = self::detectar_delimitador($conteudo);
        $cabecalho = [];
        $linhas = [];
        $numero = 0;
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $conteudo);
        rewind($handle);
        while (($campos = fgetcsv($handle, 0, $delimitador)) !== false) {
            $numero++;
            if ($campos === [null]) {
                continue;
            }
            if ($numero === 1) {
                $cabecalho = array_map(static fn($campo): string => trim((string) $campo), $campos);
                continue;
            }
            $limpos = array_map(static fn($campo): string => trim((string) $campo), $campos);
            if (implode('', $limpos) === '') {
                continue;
            }
            $linhas[$numero] = $limpos;
        }
        fclose($handle);
        return ['cabecalho' => $cabecalho, 'linhas' => $linhas];
    }

    /**
     * Mapeia o cabeçalho do arquivo por nome normalizado, em qualquer ordem.
     *
     * @param array $cabecalho
     * @return array nome normalizado => índice
     */
    private static function mapear_cabecalho(array $cabecalho): array {
        $mapa = [];
        foreach ($cabecalho as $indice => $coluna) {
            $nome = self::normalizar_coluna($coluna);
            if ($nome !== '' && !array_key_exists($nome, $mapa)) {
                $mapa[$nome] = $indice;
            }
        }
        return $mapa;
    }

    /**
     * Nome de coluna sem acento, espaço, sublinhado ou hífen, em minúsculas.
     *
     * @param string $coluna
     * @return string
     */
    private static function normalizar_coluna(string $coluna): string {
        $coluna = \core_text::strtolower(trim($coluna));
        $coluna = strtr($coluna, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ]);
        return preg_replace('/[^a-z0-9]/', '', $coluna) ?? '';
    }

    /**
     * Converte uma linha bruta em um array pelo cabeçalho do arquivo, com todas as
     * colunas conhecidas preenchidas (mesmo as ausentes no arquivo).
     *
     * @param array $campos
     * @param array $mapa nome normalizado => índice
     * @return array
     */
    private static function linha(array $campos, array $mapa): array {
        $dados = [];
        // `arquivado` não está em CABECALHOS: entra por `cabecalho()` nas entidades que têm o campo.
        foreach (array_unique(array_merge(['arquivado'], ...array_values(self::CABECALHOS))) as $coluna) {
            $dados[$coluna] = isset($mapa[$coluna]) ? trim((string) ($campos[$mapa[$coluna]] ?? '')) : '';
        }
        $dados['tipo'] = strtolower($dados['tipo']);
        return $dados;
    }

    /**
     * Descobre o delimitador pelo cabeçalho: ponto e vírgula (Excel pt-BR) ou
     * vírgula (formato anterior). Delimitadores dentro de aspas não contam.
     *
     * @param string $conteudo arquivo sem BOM
     * @return string ',' ou ';'
     */
    private static function detectar_delimitador(string $conteudo): string {
        $linhas = preg_split('/\r\n|\n|\r/', $conteudo);
        $cabecalho = $linhas[0] ?? '';
        $virgulas = 0;
        $pontoevirgulas = 0;
        $entreaspas = false;
        $total = strlen($cabecalho);
        for ($i = 0; $i < $total; $i++) {
            $caractere = $cabecalho[$i];
            if ($caractere === '"') {
                $entreaspas = !$entreaspas;
                continue;
            }
            if ($entreaspas) {
                continue;
            }
            if ($caractere === ',') {
                $virgulas++;
            } else if ($caractere === ';') {
                $pontoevirgulas++;
            }
        }
        return $pontoevirgulas > $virgulas ? ';' : ',';
    }
}
