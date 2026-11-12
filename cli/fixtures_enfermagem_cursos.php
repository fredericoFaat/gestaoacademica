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

/**
 * Fixtures dos cursos de enfermagem (AGENTS.md §20).
 *
 * Cria um curso do Moodle para cada unidade didática de enfermagem
 * (Fundamentos, Anatomia e Fisiologia, Saúde Coletiva e Saúde da Mulher e da
 * Criança), cada um com **dois quizzes** de **dez questões de múltipla escolha**
 * — 4 cursos, 8 quizzes e 80 questões.
 *
 * Os cursos levam o idnumber `GFEC-<sigla>`, que é o marcador usado por
 * `--limpar`: rodar de novo apaga e recria apenas o que este script criou, sem
 * tocar nos demais cursos do site. A categoria "Enfermagem" (idnumber
 * `GFEC-CAT`) é reaproveitada.
 *
 * A gravação usa as APIs do Moodle (`create_course`, `create_module` e
 * `question_bank::get_qtype('multichoice')->save_question()`), então os quizzes
 * abrem no Moodle como qualquer quiz criado pela interface e as questões ficam
 * no banco de questões do curso.
 *
 * **Não usar em site com dados reais de estudantes**: o fixture grava no banco
 * do site.
 *
 * Uso:
 *
 *     php local/gestaoacademica/cli/fixtures_enfermagem_cursos.php
 *     php local/gestaoacademica/cli/fixtures_enfermagem_cursos.php --limpar
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require_once(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/course/lib.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/quiz/locallib.php');
require_once($CFG->dirroot . '/question/type/multichoice/questiontype.php');

global $DB, $USER;

/** Idnumber dos cursos criados pelo fixture. */
const GFEC_MARCADOR = 'GFEC-';

/** Idnumber da categoria dos cursos. */
const GFEC_CATEGORIA = 'GFEC-CAT';

/**
 * Uma questão de múltipla escolha do fixture.
 *
 * @param string $enunciado
 * @param string[] $alternativas quatro alternativas
 * @param int $correta índice (0–3) da alternativa correta
 * @return array
 */
function gfeq(string $enunciado, array $alternativas, int $correta): array {
    if (count($alternativas) !== 4) {
        cli_error('Cada questão precisa de exatamente quatro alternativas: ' . $enunciado);
    }
    if ($correta < 0 || $correta > 3) {
        cli_error('Índice de alternativa correta inválido: ' . $enunciado);
    }
    return ['q' => $enunciado, 'a' => $alternativas, 'c' => $correta];
}

/**
 * Plano dos quatro cursos, com dois quizzes de dez questões cada.
 *
 * @return array
 */
function gfe_plano(): array {
    return [
        'FUNENF' => [
            'unidade' => 'Fundamentos de Enfermagem',
            'descricao' => 'Bases do cuidado de enfermagem: processo, semiotécnica, '
                . 'biossegurança, ética e comunicação.',
            'quizzes' => [
                [
                    'nome' => 'Quiz 1 — Fundamentos do cuidado',
                    'questoes' => [
                        gfeq('Qual é a primeira etapa do processo de enfermagem?', [
                            'Investigação (coleta de dados)', 'Diagnóstico de enfermagem',
                            'Planejamento da assistência', 'Avaliação dos resultados',
                        ], 0),
                        gfeq('O que é semiotécnica em enfermagem?', [
                            'Conjunto de técnicas e procedimentos do exame físico e da coleta de dados',
                            'Estudo das causas das doenças infecciosas',
                            'Prescrição de medicamentos pela equipe de enfermagem',
                            'Registro contábil dos materiais utilizados',
                        ], 0),
                        gfeq('Qual medida é a mais eficaz para prevenir infecções relacionadas à assistência?', [
                            'Higienização das mãos', 'Uso de luvas em todos os pacientes',
                            'Antibioticoterapia profilática', 'Isolamento de todos os pacientes',
                        ], 0),
                        gfeq('Qual via de administração proporciona efeito sistêmico mais rápido?', [
                            'Intravenosa', 'Oral', 'Subcutânea', 'Intramuscular',
                        ], 0),
                        gfeq('Quais elementos compõem os "cinco certos" da administração de medicamentos?', [
                            'Paciente, medicamento, dose, via e horário',
                            'Paciente, prescrição, farmácia, lote e validade',
                            'Nome, prontuário, leito, turno e equipe',
                            'Dose, diluente, agulha, seringa e acesso',
                        ], 0),
                        gfeq('Antes de administrar um antitérmico, o profissional deve confirmar qual sinal vital?', [
                            'Temperatura corporal', 'Glicemia capilar', 'Pressão arterial', 'Saturação de oxigênio',
                        ], 0),
                        gfeq('Qual posição é indicada para o exame do abdome?', [
                            'Decúbito dorsal', 'Trendelenburg', 'Decúbito ventral (prona)', 'Litotômica',
                        ], 0),
                        gfeq('As precauções padrão devem ser aplicadas:', [
                            'A todos os pacientes, independentemente do diagnóstico',
                            'Somente a pacientes com doenças infectocontagiosas confirmadas',
                            'Apenas durante procedimentos cirúrgicos',
                            'Somente em unidades de terapia intensiva',
                        ], 0),
                        gfeq('Como devem ser descartadas agulhas e materiais perfurocortantes?', [
                            'Em caixa rígida própria para perfurocortantes',
                            'Em saco plástico de resíduos comuns',
                            'Em recipiente de papelão reutilizado',
                            'Junto ao lixo reciclável',
                        ], 0),
                        gfeq('O que é a anamnese?', [
                            'Entrevista para coletar histórico, queixas e dados do paciente',
                            'Exame de imagem para diagnóstico',
                            'Procedimento cirúrgico de pequeno porte',
                            'Aplicação de medicação intramuscular',
                        ], 0),
                    ],
                ],
                [
                    'nome' => 'Quiz 2 — Ética, comunicação e segurança',
                    'questoes' => [
                        gfeq('O sigilo profissional em enfermagem implica:', [
                            'Manter em sigilo as informações do paciente, salvo risco à vida ou obrigação legal',
                            'Divulgar dados clínicos em redes sociais para ensino',
                            'Compartilhar prontuários com qualquer colega da instituição',
                            'Comentar casos identificando o paciente em reuniões informais',
                        ], 0),
                        gfeq('A escuta ativa é uma técnica de:', [
                            'Comunicação terapêutica', 'Contenção mecânica', 'Assepsia cirúrgica', 'Triagem administrativa',
                        ], 0),
                        gfeq('Um registro de enfermagem adequado deve ser:', [
                            'Claro, completo, cronológico e assinado pelo profissional',
                            'Resumido a ponto de omitir intercorrências',
                            'Feito apenas ao final do plantão, de memória',
                            'Substituído por mensagens em aplicativos da equipe',
                        ], 0),
                        gfeq('O consentimento informado significa:', [
                            'Autorização esclarecida do paciente após receber as informações necessárias',
                            'Assinatura de um termo sem explicação do procedimento',
                            'Decisão exclusiva da equipe médica',
                            'Dispensa de informação em situações de urgência',
                        ], 0),
                        gfeq('Qual é uma forma segura de identificar o paciente antes do cuidado?', [
                            'Conferir dois identificadores, como nome completo e data de nascimento',
                            'Perguntar apenas o número do leito',
                            'Usar somente a cor da pulseira',
                            'Confiar na lista de plantão sem conferir',
                        ], 0),
                        gfeq('A negligência profissional caracteriza-se por:', [
                            'Omissão de cuidados devidos ao paciente',
                            'Execução de procedimento sem habilitação, com imperícia técnica',
                            'Ação intencional de causar dano',
                            'Recusa de atendimento por falta de material',
                        ], 0),
                        gfeq('Diante de um erro de medicação, a conduta correta é:', [
                            'Comunicar imediatamente a equipe, avaliar o paciente e notificar o evento',
                            'Ocultar o ocorrido para evitar punições',
                            'Registrar apenas se o paciente apresentar sintomas',
                            'Aguardar o próximo plantão para informar',
                        ], 0),
                        gfeq('A passagem de plantão eficaz deve:', [
                            'Usar comunicação estruturada, completa e centrada no paciente',
                            'Ser feita apenas por escrito, sem discussão dos casos',
                            'Priorizar comentários pessoais sobre a equipe',
                            'Omitir pendências para agilizar a troca',
                        ], 0),
                        gfeq('Na alta hospitalar, a equipe de enfermagem deve:', [
                            'Orientar o paciente e a família sobre cuidados e registros',
                            'Entregar apenas a receita médica',
                            'Encerrar o prontuário sem orientações',
                            'Agendar retorno sem avaliar a compreensão das orientações',
                        ], 0),
                        gfeq('É direito do usuário do sistema de saúde:', [
                            'Acessar o prontuário e receber informações sobre o seu cuidado',
                            'Exigir atendimento fora dos critérios clínicos',
                            'Escolher qualquer medicamento sem prescrição',
                            'Permanecer internado independentemente da indicação clínica',
                        ], 0),
                    ],
                ],
            ],
        ],
        'ANAFIS' => [
            'unidade' => 'Anatomia e Fisiologia Humana',
            'descricao' => 'Estrutura e função dos sistemas corporais que sustentam o '
                . 'raciocínio clínico do cuidado.',
            'quizzes' => [
                [
                    'nome' => 'Quiz 1 — Sistemas corporais I',
                    'questoes' => [
                        gfeq('Qual câmara cardíaca bombeia sangue para a aorta?', [
                            'Ventrículo esquerdo', 'Ventrículo direito', 'Átrio esquerdo', 'Átrio direito',
                        ], 0),
                        gfeq('Onde ocorrem as trocas gasosas no sistema respiratório?', [
                            'Nos alvéolos', 'Nos brônquios', 'Na traqueia', 'Na laringe',
                        ], 0),
                        gfeq('Qual segmento do tubo digestório é responsável pela maior parte da absorção de nutrientes?', [
                            'Intestino delgado', 'Estômago', 'Esôfago', 'Intestino grosso',
                        ], 0),
                        gfeq('Qual é a unidade funcional do rim?', [
                            'Néfron', 'Alvéolo', 'Hepatócito', 'Neurônio',
                        ], 0),
                        gfeq('A artéria pulmonar conduz:', [
                            'Sangue venoso do ventrículo direito aos pulmões',
                            'Sangue arterial do ventrículo esquerdo aos pulmões',
                            'Sangue arterial dos pulmões ao átrio esquerdo',
                            'Sangue venoso dos pulmões ao átrio direito',
                        ], 0),
                        gfeq('Qual valva separa o átrio esquerdo do ventrículo esquerdo?', [
                            'Valva mitral', 'Valva tricúspide', 'Valva pulmonar', 'Valva aórtica',
                        ], 0),
                        gfeq('Qual é o principal músculo da respiração?', [
                            'Diafragma', 'Músculo peitoral maior', 'Músculo reto abdominal', 'Músculo esternocleidomastoideo',
                        ], 0),
                        gfeq('Qual é a faixa de pH normal do sangue arterial?', [
                            '7,35 a 7,45', '7,00 a 7,10', '7,50 a 7,60', '6,80 a 7,00',
                        ], 0),
                        gfeq('A bile é produzida por qual órgão?', [
                            'Fígado', 'Pâncreas', 'Estômago', 'Vesícula biliar',
                        ], 0),
                        gfeq('Qual órgão armazena a urina até a micção?', [
                            'Bexiga', 'Ureter', 'Uretra', 'Rim',
                        ], 0),
                    ],
                ],
                [
                    'nome' => 'Quiz 2 — Sistemas corporais II',
                    'questoes' => [
                        gfeq('Qual neurotransmissor atua na junção neuromuscular?', [
                            'Acetilcolina', 'Dopamina', 'Serotonina', 'Noradrenalina',
                        ], 0),
                        gfeq('Qual estrutura controla a hipófise?', [
                            'Hipotálamo', 'Cerebelo', 'Bulbo raquidiano', 'Tálamo',
                        ], 0),
                        gfeq('A insulina é produzida:', [
                            'Pelas ilhotas de Langerhans, no pâncreas',
                            'Pelo córtex da suprarrenal',
                            'Pela tireoide',
                            'Pela hipófise anterior',
                        ], 0),
                        gfeq('Qual hormônio tireoidiano aumenta o metabolismo basal?', [
                            'Tiroxina (T4)', 'Insulina', 'Cortisol', 'Aldosterona',
                        ], 0),
                        gfeq('Qual é o maior osso do corpo humano?', [
                            'Fêmur', 'Tíbia', 'Úmero', 'Vértebra lombar',
                        ], 0),
                        gfeq('Qual músculo é o principal responsável pela flexão do antebraço?', [
                            'Bíceps braquial', 'Tríceps braquial', 'Deltoide', 'Latíssimo do dorso',
                        ], 0),
                        gfeq('A testosterona é produzida principalmente:', [
                            'Nos testículos, pelas células de Leydig',
                            'Nos ovários, pelas células foliculares',
                            'Na próstata',
                            'Nas glândulas bulbouretrais',
                        ], 0),
                        gfeq('Onde ocorre normalmente a fecundação?', [
                            'Na tuba uterina', 'No útero', 'No ovário', 'Na vagina',
                        ], 0),
                        gfeq('Qual lobo cerebral é responsável pela motricidade voluntária?', [
                            'Lobo frontal', 'Lobo occipital', 'Lobo temporal', 'Lobo parietal',
                        ], 0),
                        gfeq('Qual estrutura regula a temperatura corporal?', [
                            'Hipotálamo', 'Cerebelo', 'Hipófise', 'Medula espinal',
                        ], 0),
                    ],
                ],
            ],
        ],
        'SAUCOL' => [
            'unidade' => 'Saúde Coletiva e Epidemiologia',
            'descricao' => 'Sistema Único de Saúde, atenção primária, epidemiologia e '
                . 'vigilância em saúde.',
            'quizzes' => [
                [
                    'nome' => 'Quiz 1 — SUS, atenção primária e vigilância',
                    'questoes' => [
                        gfeq('Qual princípio do SUS garante atendimento que contemple prevenção, promoção e assistência?', [
                            'Integralidade', 'Universalidade', 'Hierarquização', 'Regionalização',
                        ], 0),
                        gfeq('O princípio da universalidade assegura:', [
                            'Acesso de todas as pessoas aos serviços de saúde',
                            'Atendimento apenas a trabalhadores formais',
                            'Prioridade exclusiva para casos de urgência',
                            'Cobertura restrita a municípios com consórcio',
                        ], 0),
                        gfeq('O controle social no SUS é exercido por:', [
                            'Participação da comunidade em conselhos e conferências de saúde',
                            'Auditoria exclusiva do Ministério Público',
                            'Decisão técnica restrita aos gestores',
                            'Avaliação feita apenas pelas operadoras privadas',
                        ], 0),
                        gfeq('Qual é o papel da Atenção Primária à Saúde no SUS?', [
                            'Ser a porta de entrada preferencial e coordenar o cuidado',
                            'Concentrar os atendimentos de alta complexidade',
                            'Realizar apenas campanhas de vacinação',
                            'Substituir a atenção hospitalar',
                        ], 0),
                        gfeq('A Estratégia Saúde da Família caracteriza-se por:', [
                            'Equipe multiprofissional com território adscrito',
                            'Atendimento exclusivamente hospitalar',
                            'Consultas apenas por telemedicina',
                            'Equipe composta somente por médicos',
                        ], 0),
                        gfeq('São exemplos de determinantes sociais da saúde:', [
                            'Condições de vida, trabalho, renda e escolaridade',
                            'Apenas fatores genéticos',
                            'Somente a disponibilidade de leitos hospitalares',
                            'Exclusivamente o acesso a exames de imagem',
                        ], 0),
                        gfeq('Qual é a finalidade da notificação compulsória?', [
                            'Alimentar a vigilância epidemiológica e orientar ações de saúde pública',
                            'Punir profissionais que atendem os casos',
                            'Cobrar taxas adicionais do paciente',
                            'Substituir o prontuário clínico',
                        ], 0),
                        gfeq('Qual lei organiza o SUS e estabelece suas atribuições?', [
                            'Lei nº 8.080/1990', 'Lei nº 8.742/1993', 'Lei nº 9.394/1996', 'Lei nº 10.216/2001',
                        ], 0),
                        gfeq('O princípio da equidade significa:', [
                            'Tratar de forma diferente quem tem necessidades diferentes',
                            'Oferecer o mesmo atendimento a todos, sem avaliar necessidades',
                            'Priorizar atendimento por ordem de chegada',
                            'Restringir o acesso conforme a renda',
                        ], 0),
                        gfeq('Referência e contrarreferência no SUS garantem:', [
                            'Fluxo do usuário entre níveis de complexidade com continuidade do cuidado',
                            'Atendimento sem encaminhamento entre serviços',
                            'Transferência definitiva do usuário para outro município',
                            'Substituição do prontuário por relatório verbal',
                        ], 0),
                    ],
                ],
                [
                    'nome' => 'Quiz 2 — Epidemiologia e indicadores',
                    'questoes' => [
                        gfeq('A incidência mede:', [
                            'Novos casos de uma doença em um período',
                            'Casos existentes em um momento',
                            'Óbitos por todas as causas',
                            'Internações por especialidade',
                        ], 0),
                        gfeq('A prevalência corresponde a:', [
                            'Todos os casos existentes em determinado momento',
                            'Apenas os casos novos do período',
                            'Óbitos infantis do ano',
                            'Casos notificados em surtos',
                        ], 0),
                        gfeq('A taxa de mortalidade infantil considera óbitos de crianças:', [
                            'Menores de 1 ano por 1.000 nascidos vivos',
                            'Menores de 5 anos por 1.000 habitantes',
                            'Menores de 1 ano por 1.000 habitantes',
                            'De 1 a 4 anos por 1.000 nascidos vivos',
                        ], 0),
                        gfeq('Qual medida de associação é típica do estudo de coorte?', [
                            'Risco relativo', 'Odds ratio', 'Prevalência pontual', 'Letalidade',
                        ], 0),
                        gfeq('Qual medida de associação é típica do estudo caso-controle?', [
                            'Odds ratio', 'Risco relativo', 'Incidência acumulada', 'Densidade de incidência',
                        ], 0),
                        gfeq('A sensibilidade de um teste diagnóstico indica:', [
                            'A capacidade de identificar os verdadeiros positivos',
                            'A capacidade de identificar os verdadeiros negativos',
                            'A proporção de resultados inconclusivos',
                            'A concordância entre observadores',
                        ], 0),
                        gfeq('A especificidade de um teste diagnóstico indica:', [
                            'A capacidade de identificar os verdadeiros negativos',
                            'A capacidade de identificar os verdadeiros positivos',
                            'O valor preditivo positivo',
                            'A prevalência da doença na população',
                        ], 0),
                        gfeq('Um surto é caracterizado por:', [
                            'Aumento de casos acima do esperado em uma área e período',
                            'Um único caso importado de doença',
                            'Aumento de óbitos por qualquer causa',
                            'Casos crônicos distribuídos ao longo de anos',
                        ], 0),
                        gfeq('A taxa de mortalidade geral é calculada por:', [
                            'Óbitos totais divididos pela população, por 1.000 habitantes',
                            'Óbitos infantis divididos pelos nascidos vivos',
                            'Óbitos por doença divididos pelos casos confirmados',
                            'Internações divididas pela população',
                        ], 0),
                        gfeq('A vigilância epidemiológica compreende:', [
                            'Coleta, análise e disseminação de dados para ações de saúde pública',
                            'Atendimento clínico individualizado',
                            'Fiscalização de estabelecimentos comerciais',
                            'Gestão financeira dos hospitais',
                        ], 0),
                    ],
                ],
            ],
        ],
        'SAUMUC' => [
            'unidade' => 'Enfermagem em Saúde da Mulher e da Criança',
            'descricao' => 'Cuidado de enfermagem à mulher, à criança e ao adolescente '
                . 'na atenção primária e hospitalar.',
            'quizzes' => [
                [
                    'nome' => 'Quiz 1 — Saúde da mulher',
                    'questoes' => [
                        gfeq('Qual é o número mínimo de consultas de pré-natal recomendado para gestação de risco habitual?', [
                            'Seis consultas', 'Duas consultas', 'Quatro consultas', 'Dez consultas',
                        ], 0),
                        gfeq('O uso de ácido fólico no pré-natal contribui para prevenir:', [
                            'Defeitos do tubo neural', 'Diabetes gestacional', 'Pré-eclâmpsia', 'Anemia ferropriva',
                        ], 0),
                        gfeq('O puerpério corresponde ao período:', [
                            'Após o parto, de involução uterina e adaptação materna',
                            'Que antecede a gestação',
                            'Da gestação até o nascimento',
                            'Da menarca até a menopausa',
                        ], 0),
                        gfeq('O aleitamento materno exclusivo é recomendado até:', [
                            'Seis meses de idade', 'Três meses de idade', 'Um ano de idade', 'Dois anos de idade',
                        ], 0),
                        gfeq('Qual método oferece dupla proteção no planejamento reprodutivo?', [
                            'Preservativo masculino ou feminino', 'Pílula combinada', 'Injeção trimestral', 'DIU de cobre',
                        ], 0),
                        gfeq('Na identificação de gestação de alto risco, a conduta da atenção primária é:', [
                            'Referenciar ao serviço especializado mantendo o acompanhamento',
                            'Suspender o pré-natal até o parto',
                            'Encaminhar apenas após o nascimento',
                            'Manter o acompanhamento sem comunicação com a referência',
                        ], 0),
                        gfeq('Qual sinal indica o início do trabalho de parto?', [
                            'Contrações uterinas regulares com dilatação cervical',
                            'Movimentos fetais isolados',
                            'Aumento do apetite',
                            'Corrimento vaginal sem contrações',
                        ], 0),
                        gfeq('Qual exame é utilizado no rastreamento do câncer de colo do útero?', [
                            'Citologia oncótica (Papanicolau)', 'Mamografia', 'Ultrassonografia pélvica', 'Biópsia de mama',
                        ], 0),
                        gfeq('A mamografia de rastreamento é indicada conforme:', [
                            'Faixa etária e periodicidade definidas nas diretrizes',
                            'Solicitação anual para todas as mulheres a partir dos 20 anos',
                            'Presença obrigatória de sintomas',
                            'Resultado prévio de Papanicolau alterado',
                        ], 0),
                        gfeq('A pré-eclâmpsia caracteriza-se por:', [
                            'Hipertensão arterial e proteinúria após 20 semanas de gestação',
                            'Hipotensão e anemia no primeiro trimestre',
                            'Hipertensão isolada antes da gestação',
                            'Proteinúria sem alteração pressórica no pós-parto',
                        ], 0),
                    ],
                ],
                [
                    'nome' => 'Quiz 2 — Saúde da criança e do adolescente',
                    'questoes' => [
                        gfeq('A puericultura tem como objetivo:', [
                            'Acompanhar crescimento e desenvolvimento infantil',
                            'Tratar exclusivamente doenças agudas',
                            'Realizar cirurgias pediátricas',
                            'Substituir a consulta de urgência',
                        ], 0),
                        gfeq('Qual vacina é aplicada ao nascer, preferencialmente ainda na maternidade?', [
                            'BCG', 'Tríplice viral', 'Hepatite A', 'HPV',
                        ], 0),
                        gfeq('O colostro é:', [
                            'O primeiro leite materno, rico em imunoglobulinas',
                            'Leite produzido após os seis meses',
                            'Fórmula infantil industrializada',
                            'Leite de vaca adaptado',
                        ], 0),
                        gfeq('O índice de Apgar é avaliado:', [
                            'No primeiro e no quinto minuto após o nascimento',
                            'Apenas após 24 horas de vida',
                            'Antes do nascimento, durante o pré-natal',
                            'Somente na alta hospitalar',
                        ], 0),
                        gfeq('O acompanhamento do crescimento infantil utiliza:', [
                            'Curvas de crescimento e desenvolvimento da OMS',
                            'Apenas o peso isolado ao nascer',
                            'Somente a estatura dos pais',
                            'Exames de imagem de rotina',
                        ], 0),
                        gfeq('Qual sinal sugere desidratação em uma criança?', [
                            'Olhos fundos e diminuição da elasticidade da pele',
                            'Aumento do apetite e da diurese',
                            'Pele quente e úmida',
                            'Ganho de peso rápido',
                        ], 0),
                        gfeq('A vacina tríplice viral protege contra:', [
                            'Sarampo, caxumba e rubéola', 'Difteria, tétano e coqueluche',
                            'Hepatite B, difteria e tétano', 'Poliomielite, sarampo e rubéola',
                        ], 0),
                        gfeq('A alimentação complementar deve ser iniciada:', [
                            'Aos seis meses, mantendo o aleitamento materno',
                            'Aos três meses, substituindo o leite materno',
                            'Apenas após um ano de idade',
                            'Ao nascer, junto com o colostro',
                        ], 0),
                        gfeq('Segundo a OMS, a adolescência compreende a faixa de:', [
                            '10 a 19 anos', '5 a 14 anos', '12 a 21 anos', '15 a 24 anos',
                        ], 0),
                        gfeq('O alojamento conjunto consiste em:', [
                            'Manter o recém-nascido com a mãe durante a internação',
                            'Separar o recém-nascido em berçário por 24 horas',
                            'Encaminhar a mãe e o bebê para unidades distintas',
                            'Restringir visitas e o contato materno',
                        ], 0),
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Remove os cursos criados pelo fixture.
 *
 * O marcador é o idnumber `GFEC-<sigla>`; nada fora dele é apagado.
 */
function gfe_limpar(): void {
    global $DB;

    $cursos = $DB->get_records_select(
        'course',
        $DB->sql_like('idnumber', ':p'),
        ['p' => GFEC_MARCADOR . '%'],
        'id ASC',
        'id, fullname'
    );
    foreach ($cursos as $curso) {
        delete_course((int) $curso->id, false);
        cli_writeln('  removido: ' . $curso->fullname);
    }
    cli_writeln('Cursos removidos: ' . count($cursos));
}

/**
 * Categoria dos cursos de enfermagem, criada na primeira execução.
 *
 * @return core_course_category
 */
function gfe_categoria(): \core_course_category {
    global $DB;

    $existente = $DB->get_record('course_categories', ['idnumber' => GFEC_CATEGORIA], '*', IGNORE_MISSING);
    if ($existente) {
        return \core_course_category::get((int) $existente->id);
    }
    return \core_course_category::create([
        'name' => 'Enfermagem',
        'idnumber' => GFEC_CATEGORIA,
        'parent' => 0,
        'visible' => 1,
    ]);
}

/**
 * Cria o curso do Moodle da unidade didática.
 *
 * @param string $sigla
 * @param array $plano
 * @param \core_course_category $categoria
 * @return stdClass
 */
function gfe_curso(string $sigla, array $plano, \core_course_category $categoria): stdClass {
    global $DB;

    $shortname = 'ENF-' . $sigla;
    if ($DB->record_exists('course', ['shortname' => $shortname])) {
        $shortname .= '-' . substr((string) time(), -4);
    }
    return create_course((object) [
        'fullname' => $plano['unidade'],
        'shortname' => $shortname,
        'idnumber' => GFEC_MARCADOR . $sigla,
        'category' => $categoria->id,
        'summary' => $plano['descricao'],
        'summaryformat' => FORMAT_HTML,
        'format' => 'topics',
        'numsections' => 5,
        'visible' => 1,
    ]);
}

/**
 * Cria um quiz do curso na seção 1.
 *
 * @param stdClass $curso
 * @param string $nome
 * @param string $intro
 * @return stdClass registro da tabela quiz
 */
function gfe_quiz(stdClass $curso, string $nome, string $intro): stdClass {
    global $CFG, $DB;

    [, , , , $moduleinfo] = prepare_new_moduleinfo_data($curso, 'quiz', 1);
    $moduleinfo->name = $nome;
    $moduleinfo->introeditor = ['text' => $intro, 'format' => FORMAT_HTML, 'itemid' => 0];
    $moduleinfo->visible = 1;
    $moduleinfo->grade = 10;
    $moduleinfo->attempts = 1;
    $moduleinfo->grademethod = 1;
    $moduleinfo->decimalpoints = 2;
    $moduleinfo->questiondecimalpoints = -1;
    $moduleinfo->sumgrades = 0;
    $moduleinfo->questionsperpage = 0;
    $moduleinfo->shuffleanswers = 1;
    $moduleinfo->navmethod = 'free';
    $moduleinfo->preferredbehaviour = 'deferredfeedback';
    $moduleinfo->timeopen = 0;
    $moduleinfo->timeclose = 0;
    $moduleinfo->timelimit = 0;
    $moduleinfo->overduehandling = 'autosubmit';
    $moduleinfo->graceperiod = 0;
    $moduleinfo->delay1 = 0;
    $moduleinfo->delay2 = 0;
    // A interface grava a senha em `quizpassword`; `add_moduleinfo` copia o
    // campo para `password` e, sem a origem, o insert recebe NULL.
    $moduleinfo->password = '';
    $moduleinfo->quizpassword = '';
    $moduleinfo->subnet = '';
    $moduleinfo->browsersecurity = '-';
    $moduleinfo->showuserpicture = 0;
    $moduleinfo->showblocks = 0;
    $moduleinfo->allowofflineattempts = 0;
    $moduleinfo->reviewattempt = 0;
    $moduleinfo->reviewcorrectness = 0;
    $moduleinfo->reviewmaxmarks = 0;
    $moduleinfo->reviewmarks = 0;
    $moduleinfo->reviewspecificfeedback = 0;
    $moduleinfo->reviewgeneralfeedback = 0;
    $moduleinfo->reviewrightanswer = 0;
    $moduleinfo->reviewoverallfeedback = 0;
    $moduleinfo->completionattemptsexhausted = 0;
    $moduleinfo->completionpass = 0;

    $moduleinfo = create_module($moduleinfo);
    return $DB->get_record('quiz', ['id' => (int) $moduleinfo->instance], '*', MUST_EXIST);
}

/**
 * Cria a questão de múltipla escolha no banco de questões do curso.
 *
 * @param stdClass $curso
 * @param stdClass $categoria categoria do banco de questões
 * @param array $dados q, a (4 alternativas), c (índice correto)
 * @param string $nome nome da questão
 * @return stdClass questão criada
 */
function gfe_questao(stdClass $curso, stdClass $categoria, array $dados, string $nome): stdClass {
    $context = context_course::instance($curso->id);

    $form = (object) [
        // O núcleo espera "categoryid,contextid" para achar o contexto da questão.
        'category' => $categoria->id . ',' . $context->id,
        'name' => $nome,
        'questiontext' => ['text' => $dados['q'], 'format' => FORMAT_HTML],
        'generalfeedback' => ['text' => '', 'format' => FORMAT_HTML],
        'defaultmark' => 1,
        'penalty' => 0.3333333,
        'single' => 1,
        'shuffleanswers' => 1,
        'answernumbering' => 'abc',
        'showstandardinstruction' => 0,
        'correctfeedback' => ['text' => '', 'format' => FORMAT_HTML],
        'partiallycorrectfeedback' => ['text' => '', 'format' => FORMAT_HTML],
        'incorrectfeedback' => ['text' => '', 'format' => FORMAT_HTML],
        'answer' => [],
        'fraction' => [],
        'feedback' => [],
    ];
    foreach ($dados['a'] as $indice => $alternativa) {
        $form->answer[] = ['text' => $alternativa, 'format' => FORMAT_HTML];
        $form->fraction[] = $indice === $dados['c'] ? 1 : 0;
        $form->feedback[] = ['text' => '', 'format' => FORMAT_HTML];
    }

    $question = (object) ['id' => 0, 'qtype' => 'multichoice'];
    return \question_bank::get_qtype('multichoice')->save_question($question, $form);
}

// Opções da linha de comando.
[$opcoes, $resto] = cli_get_params(['help' => false, 'limpar' => false], ['h' => 'help']);

if ($resto) {
    cli_error('Argumentos desconhecidos: ' . implode(' ', $resto));
}

if (!empty($opcoes['help'])) {
    echo <<<TEXTO
Cria (ou recria) os cursos de enfermagem no Moodle.

  --limpar      só apaga os cursos criados pelo fixture
  -h, --help    esta ajuda

TEXTO;
    exit(0);
}

$admins = array_values(get_admins());
if (!$admins) {
    cli_error('Nenhum administrador encontrado: o fixture precisa de um autor.');
}
$USER = $DB->get_record('user', ['id' => (int) $admins[0]->id], '*', MUST_EXIST);

cli_writeln('Limpando os cursos anteriores do fixture...');
gfe_limpar();

if (!empty($opcoes['limpar'])) {
    cli_writeln('Cursos do fixture apagados.');
    exit(0);
}

$categoria = gfe_categoria();
$totalcursos = 0;
$totalquizzes = 0;
$totalquestoes = 0;

foreach (gfe_plano() as $sigla => $plano) {
    cli_writeln('Criando o curso ' . $plano['unidade'] . '...');
    $curso = gfe_curso($sigla, $plano, $categoria);
    $context = context_course::instance($curso->id);
    $categoriaquestoes = question_make_default_categories([$context]);
    $totalcursos++;

    foreach ($plano['quizzes'] as $indicequiz => $quizplano) {
        $quiz = gfe_quiz(
            $curso,
            $quizplano['nome'],
            'Avaliação da unidade ' . $plano['unidade'] . '.'
        );
        $totalquizzes++;

        foreach ($quizplano['questoes'] as $indicequestao => $questaoplano) {
            $numero = ($indicequiz + 1) . '.' . ($indicequestao + 1);
            $questao = gfe_questao(
                $curso,
                $categoriaquestoes,
                $questaoplano,
                'Questão ' . $numero . ' — ' . $sigla
            );
            if (empty($questao->id)) {
                cli_error('A questão ' . $numero . ' de ' . $sigla . ' não foi gravada.');
            }
            // No Moodle 4.5 a função não devolve valor: ela cria o slot e a
            // referência no banco de questões e dispara o evento.
            quiz_add_quiz_question((int) $questao->id, $quiz);
            $totalquestoes++;
        }

        // No Moodle 4.5 a soma das notas é recalculada pelo grade_calculator
        // (quiz_update_sumgrades() está depreciada).
        $quizobj = \mod_quiz\quiz_settings::create((int) $quiz->id);
        $quizobj->get_grade_calculator()->recompute_quiz_sumgrades();
        quiz_update_grades($quiz);
        cli_writeln('  ' . $quizplano['nome'] . ': ' . count($quizplano['questoes']) . ' questões');
    }
}

cli_writeln('');
cli_writeln('Cursos de enfermagem criados:');
cli_writeln('  cursos: ' . $totalcursos);
cli_writeln('  quizzes: ' . $totalquizzes . ' (2 por curso)');
cli_writeln('  questões: ' . $totalquestoes . ' (10 por quiz, múltipla escolha com 4 alternativas)');
cli_writeln('');
cli_writeln('Para apagar depois: php local/gestaoacademica/cli/fixtures_enfermagem_cursos.php --limpar');
