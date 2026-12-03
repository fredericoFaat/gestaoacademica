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
 * Importação da unidade didática a partir do documento padrão (.odt).
 *
 * A leitura do arquivo segue o documento padrão da unidade didática
 * (unidadeDidatica.odt):
 *
 *   A. IDENTIFICAÇÃO
 *     TÍTULO DA UNIDADE CURRICULAR | TÍTULO DAS EMENTA(S)
 *   B. DESDOBRAMENTO DA(S) EMENTA(S)
 *     <título da ementa>
 *     TÍTULO DOS CONTEÚDOS CURRICULARES | Abordagem | Tipo | ID da competência
 *     <conteúdo>                    | Te - Pr   | C    | 44
 *
 * Os títulos do documento são os nomes gravados: o da unidade vira o Título da
 * unidade, o do bloco B vira o Título da ementa e o texto do conteúdo vira o
 * Título do conteúdo curricular (§6).
 *
 * O parser não conhece o Moodle: `ler()` devolve a estrutura do documento e
 * `resolver()` traduz as referências em ids, apontando cada pendência. `importar()`
 * grava a unidade, as ementas e os conteúdos na ordem do currículo, com a mesma
 * porta de escrita das telas (`unidades`), numa única transação.
 *
 * Regras da importação:
 * - **Abordagem** é a natureza do conteúdo (Te, Pr ou Te - Pr) e **Tipo** é a
 *   categoria curricular, pela letra (C = Conceitual, P = Procedimental,
 *   A = Atitudinal); o nome da categoria e o código Tipo_de_conteúdo_0001
 *   também são aceitos;
 * - a competência entra pelo **ID** (coluna ID da competência); o código
 *   Competência_0001 de documentos antigos continua aceito. Competência
 *   inexistente vira pendência de erro e bloqueia a gravação;
 * - o documento não traz o tipo de unidade: a unidade já cadastrada mantém o
 *   tipo dela e a unidade nova entra como **Disciplina** (a primeira categoria
 *   fixa), com aviso na prévia. A linha CÓDIGO/TIPO DE UNIDADE CURRICULAR de
 *   documentos antigos continua sendo lida;
 * - a unidade, a ementa e o conteúdo já cadastrados (mesmo nome e mesmo pai) são
 *   **reaproveitados**, para que reimportar o mesmo documento não duplique nada;
 * - o título do bloco B identifica a ementa da seção A; se não houver
 *   correspondência, a ementa é criada com o título do bloco;
 * - as competências são opcionais no conteúdo curricular, como no documento.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class unidade_arquivo {
    /** Extensões aceitas: ODT (zip) e FODT (XML plano). */
    public const EXTENSOES = ['odt', 'fodt'];

    /** Tamanho máximo do documento, em bytes. */
    public const MAXBYTES = 10485760;

    /** Tamanho máximo do XML descompactado (`content.xml`), em bytes (GA-10). */
    public const MAXXMLBYTES = 8388608;

    /** Máximo de tabelas lidas do documento (GA-10). */
    public const MAXTABELAS = 200;
    /** Máximo de linhas lidas do documento (GA-10). */
    public const MAXLINHAS = 2000;
    /** Máximo de células lidas do documento (GA-10). */
    public const MAXCELULAS = 20000;

    /** Profundidade máxima da árvore XML. */
    public const MAXPROFUNDIDADE = 64;

    /** Máximo de nós XML por documento. */
    public const MAXNOS = 250000;
    /** Máximo de atributos XML por documento. */
    public const MAXATRIBUTOS = 100000;

    /** Máximo de caracteres de texto extraídos do XML. */
    public const MAXTEXTO = 4194304;

    /** Máximo de entradas ZIP aceitas em um ODT. */
    public const MAXENTRADASZIP = 5000;

    /** Razão máxima entre conteúdo descompactado e compactado de content.xml. */
    public const MAXRAZAOZIP = 200;

    /** Tempo máximo, em segundos, de leitura de um documento (GA-10). */
    public const MAXSEGUNDOS = 10;

    /** Namespace OpenDocument das tabelas. */
    private const NS_TABLE = 'urn:oasis:names:tc:opendocument:xmlns:table:1.0';
    /** Namespace OpenDocument do texto. */
    private const NS_TEXT = 'urn:oasis:names:tc:opendocument:xmlns:text:1.0';
    /** Namespace OpenDocument do documento (office). */
    private const NS_OFFICE = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';

    /**
     * Prazo (microtime) da leitura em curso, ou null quando não há leitura.
     *
     * @var float|null
     */
    private static ?float $prazo = null;

    /**
     * Lê o documento e devolve os planos encontrados (sem tocar no banco).
     *
     * @param string $caminho caminho absoluto do .odt/.fodt
     * @return array ['arquivo' => string, 'planos' => array]
     * @throws \moodle_exception quando o arquivo não é legível ou não tem o padrão
     */
    public static function ler(string $caminho): array {
        // O XML é materializado em arquivo temporário com limite efetivo. Assim,
        // XMLReader lê em fluxo e não mantém o conteúdo completo em memória.
        self::$prazo = microtime(true) + self::MAXSEGUNDOS;
        $fabrica = \core\lock\lock_config::get_lock_factory('local_gestaoacademica');
        $lock = $fabrica->get_lock('unidade_arquivo_parser', 0);
        if (!$lock) {
            self::$prazo = null;
            throw new \moodle_exception('arquivo_erro_ocupado', 'local_gestaoacademica');
        }
        $temporario = null;
        try {
            $temporario = self::materializar_xml($caminho);
            self::validar_xml_em_fluxo($temporario);
            // O nome do arquivo original identifica o projeto didático, que não
            // traz o nome da unidade no documento.
            $planos = self::extrair_planos_em_fluxo($temporario, basename($caminho));
            if (!$planos) {
                throw new \moodle_exception('arquivo_erro_vazio', 'local_gestaoacademica');
            }
            return ['arquivo' => basename($caminho), 'planos' => $planos];
        } finally {
            if ($temporario !== null) {
                @unlink($temporario);
            }
            self::$prazo = null;
            $lock->release();
        }
    }

    /**
     * Traduz os códigos do documento em ids e aponta as pendências.
     *
     * Nada é gravado aqui: a prévia da tela usa exatamente este resultado, e a
     * importação chama de novo para não confiar no que veio do cliente.
     *
     * @param array $planos saída de ler()['planos']
     * @param array $mapeamentos escolhas da prévia: unidades, ementas, tipounidade,
     *                            tipoconteudo e contexto
     * @return array ['planos' => array, 'pendencias' => array, 'bloqueado' => bool, 'estrutural' => bool]
     */
    public static function resolver(array $planos, array $mapeamentos = []): array {
        global $DB;

        $pendencias = [];
        $resolvidos = [];
        // Erro que não é uma referência não identificada (Te/Pr ausente, unidade
        // sem nome, documento sem ementa) não pode ser resolvido por seleção.
        $estrutural = false;
        foreach ($planos as $indiceplano => $plano) {
            // O plano do projeto didático tem a ficha na própria unidade (sem
            // identificação de disciplina, sem ementas): o tipo é sempre o fixo.
            $ehprojeto = (($plano['tipo'] ?? '') === 'projeto');
            // Tipo de unidade: código (documentos antigos), nome do tipo numa linha
            // própria, ou nenhum — o padrão atual não repete o tipo no documento.
            $tipocodigo = (string) ($plano['tipocodigo'] ?? '');
            $tiponomeinformado = trim((string) ($plano['tiponome'] ?? ''));
            $tiporef = $tipocodigo !== '' ? $tipocodigo : $tiponomeinformado;
            $tipo = false;
            if ($ehprojeto) {
                $tipo = $DB->get_record(
                    unidades::TABELA_TIPO,
                    ['name' => unidades::TIPO_PROJETO_DIDATICO],
                    'id, name, title',
                    IGNORE_MULTIPLE
                );
            } else if ($tipocodigo !== '') {
                $tipo = $DB->get_record(unidades::TABELA_TIPO, ['title' => $tipocodigo], 'id, name, title', IGNORE_MULTIPLE);
            } else if ($tiponomeinformado !== '') {
                $tipo = $DB->get_record(unidades::TABELA_TIPO, ['name' => $tiponomeinformado], 'id, name, title', IGNORE_MULTIPLE);
            }
            // A prévia permite relacionar uma referência de tipo não encontrada
            // com um tipo já cadastrado; o id é revalidado aqui e na gravação.
            if (!$tipo && $tiporef !== '') {
                $tipoidmapeado = self::mapa_id($mapeamentos, 'tipounidade', $tiporef);
                if ($tipoidmapeado > 0) {
                    $tipo = $DB->get_record(
                        unidades::TABELA_TIPO,
                        ['id' => $tipoidmapeado],
                        'id, name, title',
                        IGNORE_MULTIPLE
                    );
                }
            }

            $nomeunidade = trim((string) ($plano['unidade'] ?? ''));
            // Sem o tipo no documento a unidade é procurada só pelo nome: a já
            // cadastrada mantém o tipo dela.
            $unidadeexistente = $nomeunidade !== ''
                ? self::unidade_existente($tipo ? (int) $tipo->id : 0, $nomeunidade)
                : null;

            // Relaciona a unidade lida do documento com uma unidade já cadastrada.
            // A escolha vale para todas as ementas e conteúdos do plano.
            $unidadeidmapeada = self::mapa_id($mapeamentos, 'unidades', $indiceplano);
            if ($unidadeidmapeada > 0) {
                $selecionada = $DB->get_record(
                    unidades::TABELA_UNIDADE,
                    ['id' => $unidadeidmapeada],
                    'id, title, tipoid',
                    IGNORE_MULTIPLE
                );
                if ($selecionada) {
                    $unidadeexistente = $selecionada;
                    $nomeunidade = (string) $selecionada->title;
                }
            }

            // A unidade escolhida traz o próprio tipo quando o documento não o
            // identifica; isso resolve o tipo sem exigir uma segunda seleção.
            if ($unidadeexistente && !$tipo && (int) $unidadeexistente->tipoid > 0) {
                $tipo = $DB->get_record(
                    unidades::TABELA_TIPO,
                    ['id' => (int) $unidadeexistente->tipoid],
                    'id, name, title',
                    IGNORE_MULTIPLE
                );
            }

            $tiporesolvido = $tiporef === '' ? true : (bool) $tipo;
            if (!$tiporesolvido) {
                $pendencias[] = self::pendencia('erro', 'arquivo_erro_tipo_uc_inexistente', $tiporef);
            }
            if ($nomeunidade === '') {
                $pendencias[] = self::pendencia('erro', 'arquivo_erro_unidade_sem_nome');
                $estrutural = true;
            }

            $tipopadrao = false;
            if (!$ehprojeto && !$tipo && $tiporef === '') {
                // A unidade nova assume a primeira categoria fixa: o documento
                // padrão não traz o tipo e a gravação precisa de um.
                $padrao = unidades::TIPOS_UNIDADE[0];
                $tipo = $DB->get_record(unidades::TABELA_TIPO, ['name' => $padrao], 'id, name, title', IGNORE_MULTIPLE);
                $tipopadrao = true;
                $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_tipo_uc_padrao', $padrao);
            }
            $tiponome = $ehprojeto
                ? unidades::TIPO_PROJETO_DIDATICO
                : ($tipo ? (string) $tipo->name : ($tiporef !== '' ? $tiporef : unidades::TIPOS_UNIDADE[0]));

            // Projeto didático: a ficha (caracterização e atividades) vive na
            // própria unidade — não há ementa nem conteúdo para resolver.
            if ($ehprojeto) {
                $campos = (array) ($plano['projetocampos'] ?? []);
                $atividadesprojeto = (array) ($plano['projetoatividades'] ?? []);
                // Informa por que o documento virou projeto didático, e não
                // disciplina: ele tem a ficha (caracterização/atividades) e não
                // a identificação com ementas.
                $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_projeto_didatico');
                $fichaatualizavel = false;
                if ($unidadeexistente) {
                    $tipoexistente = (string) $DB->get_field(
                        unidades::TABELA_TIPO,
                        'name',
                        ['id' => (int) ($unidadeexistente->tipoid ?? 0)]
                    );
                    $fichaatualizavel = $tipoexistente === unidades::TIPO_PROJETO_DIDATICO;
                    $pendencias[] = self::pendencia(
                        'aviso',
                        $fichaatualizavel ? 'arquivo_aviso_projeto_atualiza' : 'arquivo_aviso_projeto_outra_categoria',
                        (string) ($unidadeexistente->title ?? $nomeunidade)
                    );
                }
                if (!$campos && !$atividadesprojeto) {
                    $pendencias[] = self::pendencia('erro', 'arquivo_erro_projeto_vazio');
                    $estrutural = true;
                }
                $resolvidos[] = [
                    'indice' => $indiceplano,
                    'tipo' => 'projeto',
                    'tipocodigo' => '',
                    'tiporef' => '',
                    'tipochave' => '',
                    'tiporesolvido' => true,
                    'tipoid' => $tipo ? (int) $tipo->id : 0,
                    'tiponome' => $tiponome,
                    'tipopadrao' => false,
                    'unidade' => $nomeunidade,
                    'unidadeid' => $unidadeexistente ? (int) $unidadeexistente->id : 0,
                    'unidadecode' => $unidadeexistente ? (string) $unidadeexistente->title : '',
                    'unidadeexistente' => (bool) $unidadeexistente,
                    'ementas' => [],
                    'projetocampos' => $campos,
                    'projetoatividades' => $atividadesprojeto,
                    // Relacionado a um projeto já cadastrado, a importação
                    // regrava a ficha dele; a uma unidade de outra categoria, não.
                    'fichaatualizavel' => $fichaatualizavel,
                ];
                continue;
            }

            // A seção A manda na lista de ementas; um bloco B sem correspondência
            // acrescenta a ementa pelo próprio título.
            $nomesementas = [];
            foreach ((array) ($plano['ementas'] ?? []) as $nome) {
                $nome = trim((string) $nome);
                if ($nome !== '' && !in_array(self::chave($nome), array_map([self::class, 'chave'], $nomesementas), true)) {
                    $nomesementas[] = $nome;
                }
            }
            foreach ($plano['blocos'] ?? [] as $bloco) {
                $titulo = trim((string) ($bloco['ementa'] ?? ''));
                if ($titulo === '') {
                    $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_bloco_sem_titulo');
                    continue;
                }
                if (!in_array(self::chave($titulo), array_map([self::class, 'chave'], $nomesementas), true)) {
                    $nomesementas[] = $titulo;
                    $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_ementa_do_bloco', $titulo);
                }
            }
            if (!$nomesementas) {
                $pendencias[] = self::pendencia('erro', 'arquivo_erro_sem_ementas');
                $estrutural = true;
            }

            // Ementas já gravadas na unidade (reaproveitadas na reimportação).
            $ementasexistentes = [];
            if ($unidadeexistente) {
                foreach (self::ementas_da_unidade((int) $unidadeexistente->id) as $ementa) {
                    $ementasexistentes[self::chave((string) $ementa->title)] = $ementa;
                }
            }

            $ementas = [];
            foreach ($nomesementas as $indiceementa => $nomedocumento) {
                $existente = $ementasexistentes[self::chave($nomedocumento)] ?? null;
                // Relaciona a ementa do documento com uma ementa da unidade
                // escolhida. A ementa precisa pertencer à unidade, senão o
                // vínculo criaria um conteúdo numa unidade diferente da lida.
                $ementaidmapeada = self::mapa_id($mapeamentos, 'ementas', $indiceplano, $indiceementa);
                if ($ementaidmapeada > 0) {
                    $selecionada = $DB->get_record(
                        unidades::TABELA_EMENTA,
                        ['id' => $ementaidmapeada],
                        'id, title, unidadecurricularids',
                        IGNORE_MULTIPLE
                    );
                    $unidadeidatual = $unidadeexistente ? (int) $unidadeexistente->id : 0;
                    if (
                        $selecionada && $unidadeidatual > 0
                            && in_array($unidadeidatual, comum::ids_array($selecionada->unidadecurricularids), true)
                    ) {
                        $existente = $selecionada;
                    } else {
                        $pendencias[] = self::pendencia('erro', 'arquivo_erro_selecao_invalida');
                        $estrutural = true;
                    }
                }
                $elementos = $existente ? self::conteudos_da_ementa((int) $existente->id) : [];
                $conteudos = [];
                $vistos = [];
                foreach ($plano['blocos'] ?? [] as $bloco) {
                    if (self::chave((string) ($bloco['ementa'] ?? '')) !== self::chave($nomedocumento)) {
                        continue;
                    }
                    // O bloco sem a coluna Te/Pr não tem como classificar os
                    // conteúdos: um erro no bloco já bloqueia (não repete a
                    // pendência em cada linha do documento).
                    $temmarcacao = !empty($bloco['tem_marcacao']);
                    if (!$temmarcacao) {
                        $pendencias[] = self::pendencia('erro', 'arquivo_erro_tabela_sem_te_pr');
                        $estrutural = true;
                    }
                    // Documento antigo com a coluna "ID da competência": o conteúdo
                    // curricular não se relaciona mais com competências, e a coluna
                    // é ignorada (aviso, não bloqueia).
                    if (!empty($bloco['coluna_competencia'])) {
                        $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_coluna_competencia');
                    }
                    foreach ($bloco['conteudos'] ?? [] as $linha) {
                        $texto = trim((string) ($linha['texto'] ?? ''));
                        if ($texto === '') {
                            continue;
                        }
                        $codigotipo = (string) ($linha['tipocodigo'] ?? '');
                        // A chave da seleção é a referência bruta do documento; sem
                        // código, o próprio texto do conteúdo identifica a linha.
                        $tipochave = $codigotipo !== '' ? $codigotipo : 'sem-tipo:' . self::titulo($texto);
                        $tipoconteudo = self::tipo_conteudo($codigotipo);
                        if (!$tipoconteudo) {
                            $tipoidmapeado = self::mapa_id($mapeamentos, 'tipoconteudo', $tipochave);
                            if ($tipoidmapeado > 0) {
                                $selecionado = $DB->get_record(
                                    unidades::TABELA_TIPO_CONTEUDO,
                                    ['id' => $tipoidmapeado],
                                    'id, name, title',
                                    IGNORE_MULTIPLE
                                );
                                if ($selecionado) {
                                    $tipoconteudo = [
                                        'id' => (int) $selecionado->id,
                                        'name' => (string) ($selecionado->name ?: $selecionado->title),
                                    ];
                                }
                            }
                        }
                        $tiporesolvido = $tipoconteudo !== null;
                        if (!$tiporesolvido) {
                            $pendencias[] = self::pendencia(
                                'erro',
                                'arquivo_erro_tipo_conteudo_inexistente',
                                $codigotipo !== '' ? $codigotipo : $texto
                            );
                        }
                        $contextos = [];
                        $contextosnaoidentificados = [];
                        foreach (array_unique((array) ($linha['contextoscodigos'] ?? [])) as $referenciacontexto) {
                            $referenciacontexto = (string) $referenciacontexto;
                            $contexto = self::contexto($referenciacontexto);
                            if (!$contexto) {
                                $contextoidmapeado = self::mapa_id(
                                    $mapeamentos,
                                    'contexto',
                                    $referenciacontexto
                                );
                                if ($contextoidmapeado > 0) {
                                    $contexto = $DB->get_record(
                                        estrutura::TABELA_CONTEXTO,
                                        ['id' => $contextoidmapeado],
                                        'id, title',
                                        IGNORE_MULTIPLE
                                    ) ?: null;
                                }
                            }
                            if (!$contexto) {
                                $contextosnaoidentificados[] = $referenciacontexto;
                                $pendencias[] = self::pendencia(
                                    'erro',
                                    'arquivo_erro_contexto_inexistente',
                                    $referenciacontexto
                                );
                                continue;
                            }
                            $contextos[] = $contexto;
                        }
                        // O Título gravado é o texto do conteúdo cortado em 80
                        // caracteres (limite da coluna): a comparação usa o mesmo
                        // recorte para reimportar o documento sem duplicar nada.
                        $titulo = self::titulo($texto);
                        $chave = self::chave($titulo);
                        if (isset($vistos[$chave])) {
                            // O mesmo conteúdo repetido no bloco entra uma vez só.
                            $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_conteudo_repetido', $texto);
                            continue;
                        }
                        $vistos[$chave] = true;
                        $teoria = !empty($linha['teoria']);
                        $pratica = !empty($linha['pratica']);
                        if ($temmarcacao && !$teoria && !$pratica) {
                            $pendencias[] = self::pendencia(
                                'erro',
                                'arquivo_erro_conteudo_sem_te_pr',
                                $texto
                            );
                            $estrutural = true;
                        }
                        $conteudos[] = [
                            'texto' => $texto,
                            'title' => $titulo,
                            'tipocodigo' => $codigotipo,
                            'tipochave' => $tipochave,
                            'tiporesolvido' => $tiporesolvido,
                            'tipoid' => $tipoconteudo ? (int) $tipoconteudo['id'] : 0,
                            'tiponome' => $tipoconteudo ? (string) $tipoconteudo['name'] : '',
                            'contextoscodigos' => array_values((array) ($linha['contextoscodigos'] ?? [])),
                            'contextosnaoidentificados' => array_values($contextosnaoidentificados),
                            'contextoids' => array_map(static fn($c): int => (int) $c->id, $contextos),
                            // O Título do cadastro é o código (Contexto_ocupacional_0001);
                            // é ele que a prévia mostra, como no restante do plugin (§6).
                            'contextos' => array_map(static fn($c): string => (string) $c->title, $contextos),
                            'teoria' => $teoria,
                            'pratica' => $pratica,
                            'existente' => isset($elementos[$chave]),
                        ];
                    }
                }
                if (!$conteudos) {
                    $pendencias[] = self::pendencia('aviso', 'arquivo_aviso_ementa_sem_conteudo', $nome);
                }
                $ementas[] = [
                    'indice' => $indiceementa,
                    'nome' => $existente ? (string) $existente->title : $nomedocumento,
                    'nomedocumento' => $nomedocumento,
                    'id' => $existente ? (int) $existente->id : 0,
                    'title' => $existente ? (string) $existente->title : '',
                    'existente' => (bool) $existente,
                    'conteudos' => $conteudos,
                ];
            }

            $resolvidos[] = [
                'indice' => $indiceplano,
                'tipo' => 'unidade',
                'tipocodigo' => $tipocodigo,
                'tiporef' => $tiporef,
                'tipochave' => $tiporef,
                'tiporesolvido' => $tiporesolvido,
                'tipoid' => $tipo ? (int) $tipo->id : 0,
                'tiponome' => $tiponome,
                'tipopadrao' => $tipopadrao,
                'unidade' => $nomeunidade,
                'unidadeid' => $unidadeexistente ? (int) $unidadeexistente->id : 0,
                'unidadecode' => $unidadeexistente ? (string) $unidadeexistente->title : '',
                'unidadeexistente' => (bool) $unidadeexistente,
                'ementas' => $ementas,
            ];
        }

        // O mesmo código ausente aparece em várias linhas: a prévia mostra a
        // mensagem uma vez só, em vez de repetir por conteúdo.
        $unicas = [];
        foreach ($pendencias as $pendencia) {
            $unicas[$pendencia['tipo'] . '|' . $pendencia['mensagem']] = $pendencia;
        }
        $pendencias = array_values($unicas);

        return [
            'planos' => $resolvidos,
            'pendencias' => $pendencias,
            'bloqueado' => self::tem_erro($pendencias),
            // A tela usa isto para saber se, depois das seleções, ainda resta
            // algum erro que não é de referência (Te/Pr, unidade sem nome...).
            'estrutural' => $estrutural,
        ];
    }

    /**
     * Indica se alguma pendência impede a gravação.
     *
     * @param array $pendencias
     * @return bool
     */
    public static function tem_erro(array $pendencias): bool {
        foreach ($pendencias as $pendencia) {
            if (($pendencia['tipo'] ?? '') === 'erro') {
                return true;
            }
        }
        return false;
    }

    /**
     * Importa o documento guardado no rascunho do usuário (prévia → importação).
     *
     * A tela analisa o arquivo em `ajax/arquivo.php`, que deixa o documento na
     * área de rascunho; a gravação relê **do rascunho** e apaga a cópia no fim,
     * para o arquivo não ficar pendurado no perfil do usuário.
     *
     * @param int $draftitemid rascunho devolvido pela análise
     * @param int $userid
     * @param callable|null $auditar roda dentro da transação, antes do commit (GA-09)
     * @param array $mapeamentos relações escolhidas na prévia
     * @return array ['arquivo' => string, 'unidades' => array, 'ementas' => int, 'conteudos' => int, 'ignorados' => int]
     * @throws \moodle_exception quando o rascunho não existe mais
     */
    public static function importar_rascunho(
        int $draftitemid,
        int $userid,
        ?callable $auditar = null,
        array $mapeamentos = []
    ): array {
        $contexto = \context_user::instance($userid);
        $fs = get_file_storage();
        $arquivos = $draftitemid > 0
            ? $fs->get_area_files($contexto->id, 'user', 'draft', $draftitemid, 'id', false)
            : [];
        if (!$arquivos) {
            throw new \moodle_exception('arquivo_erro_arquivo', 'local_gestaoacademica');
        }
        $documento = reset($arquivos);
        $nomearquivo = $documento->get_filename();
        $caminho = make_request_directory() . '/' . $nomearquivo;
        $documento->copy_content_to($caminho);
        // A trilha da importação roda dentro da transação de `importar()`; o nome
        // do arquivo é acrescentado ao resultado para a linha da auditoria.
        $auditarcomnome = $auditar === null ? null : static function (array $resultado) use (
            $auditar,
            $nomearquivo
        ): void {
            $auditar(['arquivo' => $nomearquivo] + $resultado);
        };
        $criados = self::importar($caminho, $userid, $auditarcomnome, $mapeamentos);
        $fs->delete_area_files($contexto->id, 'user', 'draft', $draftitemid);
        return ['arquivo' => $nomearquivo] + $criados;
    }

    /**
     * Lê o documento de novo e grava unidade, ementas e conteúdos.
     *
     * A releitura garante que a gravação não dependa do que a tela devolveu na
     * prévia. Tudo roda em uma transação: uma pendência de erro aborta antes de
     * qualquer gravação, e uma falha no meio desfaz o conjunto.
     *
     * O callback `$auditar` (quando informado) roda na mesma transação, antes do
     * commit: a importação e o registro da trilha ficam juntos (GA-09).
     *
     * @param string $caminho caminho absoluto do .odt/.fodt
     * @param int $userid
     * @param callable|null $auditar recebe o resumo do que foi importado
     * @param array $mapeamentos relações escolhidas na prévia
     * @return array ['unidades' => array, 'ementas' => int, 'conteudos' => int, 'ignorados' => int]
     * @throws \moodle_exception quando o documento tem pendências de erro
     */
    public static function importar(
        string $caminho,
        int $userid,
        ?callable $auditar = null,
        array $mapeamentos = []
    ): array {
        global $DB;

        $resolvido = self::resolver(self::ler($caminho)['planos'], $mapeamentos);
        if ($resolvido['bloqueado']) {
            throw new \moodle_exception('arquivo_erro_pendencias', 'local_gestaoacademica');
        }

        $criados = ['unidades' => [], 'ementas' => 0, 'conteudos' => 0, 'ignorados' => 0];
        $transacao = $DB->start_delegated_transaction();
        try {
            foreach ($resolvido['planos'] as $plano) {
                $unidadeid = (int) $plano['unidadeid'];
                if ($unidadeid <= 0) {
                    $dadosunidade = [
                        'tipoid' => (int) $plano['tipoid'],
                        // O nome do documento é o Título da unidade (§6): sem ele a
                        // unidade ficaria só com o código automático.
                        'title' => (string) $plano['unidade'],
                    ];
                    if ((int) $plano['tipoid'] <= 0) {
                        // Tipo fixo (Disciplina/Projeto didático) ainda sem cadastro:
                        // salvar_unidade cria a categoria pelo nome.
                        $dadosunidade['tiponome'] = (string) $plano['tiponome'];
                    }
                    if (($plano['tipo'] ?? '') === 'projeto') {
                        // A ficha do projeto didático é da própria unidade: a
                        // caracterização, as atividades e os recursos entram na gravação.
                        $dadosunidade['projetocampos'] = (array) ($plano['projetocampos'] ?? []);
                        $dadosunidade['projetoatividades'] = (array) ($plano['projetoatividades'] ?? []);
                    }
                    $unidadeid = unidades::salvar_unidade($dadosunidade, $userid);
                    $titulo = (string) $DB->get_field(unidades::TABELA_UNIDADE, 'title', ['id' => $unidadeid]);
                    $criados['unidades'][] = [
                        'id' => $unidadeid,
                        'name' => $titulo,
                        'title' => $titulo,
                        'novo' => true,
                    ];
                } else {
                    if (($plano['tipo'] ?? '') === 'projeto' && !empty($plano['fichaatualizavel'])) {
                        // Projeto já cadastrado: o documento atualiza a ficha dele
                        // (caracterização, atividades e recursos), sem mexer no
                        // Título nem no tipo.
                        unidades::salvar_ficha_projeto(
                            $unidadeid,
                            (array) ($plano['projetocampos'] ?? []),
                            (array) ($plano['projetoatividades'] ?? []),
                            $userid
                        );
                    }
                    $criados['unidades'][] = [
                        'id' => $unidadeid,
                        'name' => (string) $plano['unidade'],
                        'title' => (string) $plano['unidadecode'],
                        'novo' => false,
                    ];
                }

                foreach ($plano['ementas'] as $ementa) {
                    $ementaid = (int) $ementa['id'];
                    if ($ementaid <= 0) {
                        $ementaid = unidades::salvar_ementa([
                            'unidadecurricularids' => [$unidadeid],
                            // O título do bloco B identifica a ementa (§6).
                            'title' => (string) $ementa['nome'],
                        ], $userid);
                        $criados['ementas']++;
                    }

                    foreach ($ementa['conteudos'] as $conteudo) {
                        if ($conteudo['existente']) {
                            $criados['ignorados']++;
                            continue;
                        }
                        unidades::salvar_elemento([
                            'title' => (string) $conteudo['title'],
                            'ementaids' => [$ementaid],
                            'tipoconteudoids' => $conteudo['tipoid'] > 0 ? [$conteudo['tipoid']] : [],
                            'tipoconteudonome' => $conteudo['tipoid'] > 0 ? '' : $conteudo['tiponome'],
                            'contextoids' => $conteudo['contextoids'],
                            'teoria' => !empty($conteudo['teoria']),
                            'pratica' => !empty($conteudo['pratica']),
                        ], $userid);
                        $criados['conteudos']++;
                    }
                }
            }
            // A trilha entra na transação da importação: erro na auditoria desfaz
            // a gravação em vez de deixar a unidade sem histórico (GA-09).
            if ($auditar !== null) {
                $auditar($criados);
            }
            $transacao->allow_commit();
        } catch (\Throwable $e) {
            $transacao->rollback($e);
            throw $e;
        }

        return $criados;
    }

    /**
     * Materializa XML em arquivo temporário, extraindo content.xml por stream.
     */
    private static function materializar_xml(string $caminho): string {
        if (!is_readable($caminho)) {
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
        $extensao = \core_text::strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
        if (!in_array($extensao, self::EXTENSOES, true)) {
            throw new \moodle_exception('erro_arquivo_tipo', 'local_gestaoacademica', '', implode(', ', self::EXTENSOES));
        }
        $temporario = tempnam(make_request_directory(), 'ga-odt-');
        if ($temporario === false || ($destino = fopen($temporario, 'wb')) === false) {
            if (is_string($temporario)) {
                @unlink($temporario);
            }
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
        try {
            if ($extensao === 'fodt') {
                if ((int) @filesize($caminho) > self::MAXXMLBYTES || ($origem = fopen($caminho, 'rb')) === false) {
                    throw new \moodle_exception('arquivo_erro_grande', 'local_gestaoacademica');
                }
                try {
                    self::copiar_limitado($origem, $destino);
                } finally {
                    fclose($origem);
                }
            } else {
                if (!class_exists('\\ZipArchive')) {
                    throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
                }
                if ((int) @filesize($caminho) > self::MAXBYTES) {
                    throw new \moodle_exception('erro_arquivo_tamanho', 'local_gestaoacademica', '', (int) (self::MAXBYTES / 1048576));
                }
                $zip = new \ZipArchive();
                if ($zip->open($caminho) !== true) {
                    throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
                }
                try {
                    self::copiar_content_zip($zip, $destino);
                } finally {
                    $zip->close();
                }
            }
            fflush($destino);
            if ((int) filesize($temporario) <= 0) {
                throw new \moodle_exception('arquivo_erro_vazio', 'local_gestaoacademica');
            }
            return $temporario;
        } catch (\Throwable $e) {
            @unlink($temporario);
            throw $e;
        } finally {
            fclose($destino);
        }
    }

    /**
     * Copia em blocos, contando o conteúdo descompactado efetivamente lido.
     */
    private static function copiar_limitado($origem, $destino): void {
        $total = 0;
        while (!feof($origem)) {
            self::checar_prazo();
            $bloco = fread($origem, 65536);
            if ($bloco === false) {
                throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
            }
            if ($bloco === '') {
                continue;
            }
            $total += strlen($bloco);
            if ($total > self::MAXXMLBYTES || fwrite($destino, $bloco) !== strlen($bloco)) {
                throw new \moodle_exception('arquivo_erro_grande', 'local_gestaoacademica');
            }
        }
    }

    /**
     * Verifica diretório central e limites ZIP antes de extrair content.xml.
     */
    private static function copiar_content_zip(\ZipArchive $zip, $destino): void {
        if ($zip->numFiles > self::MAXENTRADASZIP) {
            throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
        }
        $quantidade = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat !== false && ($stat['name'] ?? '') === 'content.xml') {
                $quantidade++;
            }
        }
        $entrada = $zip->statName('content.xml');
        $tamanho = (int) ($entrada['size'] ?? 0);
        $compactado = (int) ($entrada['comp_size'] ?? 0);
        // Cada limite tem o seu erro: a mensagem de estrutura fala de tabelas e
        // linhas, e o usuário que mandou um documento grande demais precisa
        // saber que o problema é o tamanho (GA-10).
        if ($quantidade !== 1 || $entrada === false || $tamanho <= 0 || $compactado <= 0) {
            throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
        }
        if ($tamanho > self::MAXXMLBYTES) {
            throw new \moodle_exception('arquivo_erro_grande', 'local_gestaoacademica');
        }
        if ($tamanho / $compactado > self::MAXRAZAOZIP) {
            throw new \moodle_exception('arquivo_erro_compressao', 'local_gestaoacademica');
        }
        $origem = $zip->getStream('content.xml');
        if ($origem === false) {
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
        try {
            self::copiar_limitado($origem, $destino);
        } finally {
            fclose($origem);
        }
        if ((int) ftell($destino) !== $tamanho) {
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
    }

    /**
     * Varre o XMLReader sem DOM para aplicar limites antes de expandir tabelas.
     */
    private static function validar_xml_em_fluxo(string $caminho): void {
        $anterior = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = self::abrir_xmlreader($caminho);
        $nos = $atributos = $texto = $tabelas = $linhas = $celulas = 0;
        try {
            while ($reader->read()) {
                self::checar_prazo();
                if (
                    ++$nos > self::MAXNOS || $reader->depth > self::MAXPROFUNDIDADE
                        || $reader->nodeType === \XMLReader::DOC_TYPE || $reader->nodeType === \XMLReader::ENTITY_REF
                ) {
                    throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
                }
                if ($reader->hasAttributes && ($atributos += $reader->attributeCount) > self::MAXATRIBUTOS) {
                    throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
                }
                if (
                    in_array($reader->nodeType, [\XMLReader::TEXT, \XMLReader::CDATA, \XMLReader::SIGNIFICANT_WHITESPACE], true)
                        && ($texto += strlen($reader->value)) > self::MAXTEXTO
                ) {
                    throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
                }
                if ($reader->namespaceURI === self::NS_TABLE && $reader->nodeType === \XMLReader::ELEMENT) {
                    if ($reader->localName === 'table') {
                        $tabelas++;
                    } else if ($reader->localName === 'table-row') {
                        $linhas++;
                    } else if (in_array($reader->localName, ['table-cell', 'covered-table-cell'], true)) {
                        $celulas++;
                    }
                }
                if ($tabelas > self::MAXTABELAS || $linhas > self::MAXLINHAS || $celulas > self::MAXCELULAS) {
                    throw new \moodle_exception('arquivo_erro_estrutura', 'local_gestaoacademica');
                }
            }
            self::checar_erros_xml();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
    }

    /**
     * Segunda passagem: mantém apenas uma tabela limitada no DOM de cada vez.
     *
     * A leitura é em fluxo: as tabelas são expandidas uma a uma e os parágrafos
     * de topo (filhos diretos de `office:text`) são lidos no lugar, sem montar o
     * documento inteiro em memória (GA-10). Os parágrafos e as tabelas que não
     * são a identificação nem um bloco de ementa alimentam a ficha do **projeto
     * didático** quando o documento não tem o padrão da disciplina.
     *
     * @param string $caminho XML materializado
     * @param string $nomearquivo nome do documento original (origem do Título)
     * @return array
     */
    private static function extrair_planos_em_fluxo(string $caminho, string $nomearquivo = ''): array {
        $anterior = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $reader = self::abrir_xmlreader($caminho);
        $ancestrais = [];
        $planos = [];
        $atual = null;
        $paragrafos = [];
        $tabelasprojeto = [];
        try {
            while ($reader->read()) {
                self::checar_prazo();
                $profundidade = $reader->depth;
                while ($ancestrais && end($ancestrais)['depth'] >= $profundidade) {
                    array_pop($ancestrais);
                }
                if (
                    $reader->nodeType === \XMLReader::ELEMENT && $reader->namespaceURI === self::NS_TEXT
                        && in_array($reader->localName, ['p', 'h'], true) && !$reader->isEmptyElement
                ) {
                    // Parágrafo de topo do corpo: título, seção ou texto da ficha
                    // do projeto. O texto de dentro das tabelas é lido pela
                    // própria tabela, então só o filho direto de `office:text`
                    // interessa.
                    $pai = end($ancestrais);
                    $avo = count($ancestrais) > 1 ? $ancestrais[count($ancestrais) - 2] : null;
                    if (
                        $pai && $avo && $pai['ns'] === self::NS_OFFICE && $pai['name'] === 'text'
                            && $avo['ns'] === self::NS_OFFICE && $avo['name'] === 'body'
                    ) {
                        $doc = new \DOMDocument();
                        $nodo = $reader->expand($doc);
                        $texto = $nodo ? self::normalizar($nodo->textContent) : '';
                        if ($texto !== '') {
                            $paragrafos[] = $texto;
                        }
                    }
                }
                if (
                    $reader->nodeType === \XMLReader::ELEMENT && $reader->namespaceURI === self::NS_TABLE
                        && $reader->localName === 'table'
                ) {
                    $pai = end($ancestrais);
                    $avo = count($ancestrais) > 1 ? $ancestrais[count($ancestrais) - 2] : null;
                    if (
                        $pai && $avo && $pai['ns'] === self::NS_OFFICE && $pai['name'] === 'text'
                            && $avo['ns'] === self::NS_OFFICE && $avo['name'] === 'body'
                    ) {
                        $doc = new \DOMDocument();
                        $nodo = $reader->expand($doc);
                        if (!$nodo) {
                            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
                        }
                        $xpath = new \DOMXPath($doc);
                        $xpath->registerNamespace('table', self::NS_TABLE);
                        $xpath->registerNamespace('text', self::NS_TEXT);
                        $xpath->registerNamespace('office', self::NS_OFFICE);
                        $linhas = self::linhas_da_tabela($nodo, $xpath);
                        if (self::tem_texto($linhas)) {
                            if (self::e_identificacao($linhas)) {
                                if ($atual !== null) {
                                    $planos[] = $atual;
                                }
                                $atual = self::extrair_identificacao($linhas);
                                // Documento no padrão da disciplina: o que veio
                                // antes da identificação é capa, não ficha.
                                $paragrafos = [];
                                $tabelasprojeto = [];
                            } else if (self::e_bloco_ementa($linhas) && $atual !== null) {
                                $atual['blocos'][] = self::extrair_bloco($linhas);
                            } else {
                                $tabelasprojeto[] = $linhas;
                            }
                        }
                    }
                }
                if ($reader->nodeType === \XMLReader::ELEMENT && !$reader->isEmptyElement) {
                    $ancestrais[] = ['depth' => $profundidade, 'ns' => $reader->namespaceURI, 'name' => $reader->localName];
                }
            }
            if ($atual !== null) {
                $planos[] = $atual;
            }
            if (!$planos) {
                // Sem identificação nem ementas, o documento pode ser a ficha do
                // projeto didático (Caracterização + Atividades + Recursos).
                $projeto = self::extrair_projeto($paragrafos, $tabelasprojeto, $nomearquivo);
                if ($projeto !== null) {
                    $planos[] = $projeto;
                }
            }
            self::checar_erros_xml();
        } finally {
            $reader->close();
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        return $planos;
    }

    /**
     * Lê a ficha do projeto didático quando o documento não tem o padrão da
     * disciplina.
     *
     * O documento do projeto traz a seção **Caracterização** (Contextualização,
     * Relevância da atividade e Problema identificado), a seção **Atividades**
     * (uma tabela com uma atividade por linha, ou uma lista de parágrafos) e a
     * seção **Recursos** (os itens em parágrafos) — os mesmos campos da ficha
     * da unidade didática de categoria *Projeto didático*. O layout anterior,
     * com **Planejamento** e a tabela Etapa × Atividades × Recursos, continua
     * lido: as atividades das etapas entram na ordem e os recursos se juntam no
     * campo único. O documento não repete o nome da unidade: o Título sai do
     * nome do arquivo.
     *
     * @param string[] $paragrafos parágrafos de topo do corpo
     * @param array $tabelas tabelas de topo que não são identificação nem ementa
     * @param string $nomearquivo nome do documento original
     * @return array|null null quando o documento não é um projeto didático
     */
    private static function extrair_projeto(array $paragrafos, array $tabelas, string $nomearquivo): ?array {
        $rotulos = array_map(static fn(string $texto): string => self::rotulo([$texto]), $paragrafos);
        $ehprojeto = in_array('projetodidatico', $rotulos, true)
            || (in_array('caracterizacao', $rotulos, true)
                && (in_array('atividades', $rotulos, true) || in_array('planejamento', $rotulos, true)));
        if (!$ehprojeto) {
            return null;
        }

        // Rótulo do documento → campo de texto da ficha (`unidades::PROJETO_CAMPOS`).
        $mapa = [
            'contextualizacao' => 'contextualizacao',
            'relevanciadaatividade' => 'relevancia',
            'relevanciadoprojeto' => 'relevancia',
            'relevancia' => 'relevancia',
            'problemaidentificado' => 'problema',
            'problema' => 'problema',
        ];
        // Seções que encerram o campo em leitura. `atividades` e `recursos` abrem
        // as listas da segunda etapa da ficha.
        $secoes = ['projetodidatico', 'caracterizacao', 'planejamento', 'etapaseatividades', 'atividades',
            'recursos', 'recursosnecessarios'];
        $campos = [];
        $atividadesemparagrafo = [];
        $recursos = [];
        $atual = null;
        foreach ($paragrafos as $indice => $paragrafo) {
            $chave = $rotulos[$indice];
            if (isset($mapa[$chave])) {
                $atual = $mapa[$chave];
                $campos[$atual] = '';
                continue;
            }
            if (in_array($chave, $secoes, true)) {
                $atual = in_array($chave, ['atividades', 'recursos', 'recursosnecessarios'], true)
                    ? ($chave === 'atividades' ? '#atividades' : '#recursos')
                    : null;
                continue;
            }
            if ($atual === null) {
                continue;
            }
            if ($atual === '#atividades') {
                // Atividades escritas em parágrafos (sem tabela): uma por linha.
                $item = self::item_de_lista($paragrafo);
                if ($item !== '') {
                    $atividadesemparagrafo[] = $item;
                }
            } else if ($atual === '#recursos') {
                $item = self::item_de_lista($paragrafo);
                if ($item !== '') {
                    $recursos[] = $item;
                }
            } else {
                $campos[$atual] = self::normalizar($campos[$atual] . ' ' . $paragrafo);
            }
        }

        // Atividades: a tabela do documento (uma por linha) ou, no layout
        // antigo, a coluna Atividades da tabela de etapas.
        $atividades = [];
        foreach ($tabelas as $linhas) {
            $lidas = self::atividades_da_tabela($linhas);
            if ($lidas['atividades']) {
                $atividades = $lidas['atividades'];
                array_push($recursos, ...$lidas['recursos']);
                break;
            }
        }
        if (!$atividades) {
            $atividades = $atividadesemparagrafo;
        }
        // O mesmo recurso repetido em várias etapas do layout antigo entra uma vez.
        $vistos = [];
        $unicos = [];
        foreach ($recursos as $recurso) {
            $chaverecurso = self::chave($recurso);
            if (!isset($vistos[$chaverecurso])) {
                $vistos[$chaverecurso] = true;
                $unicos[] = $recurso;
            }
        }
        if ($unicos) {
            $campos['recursos'] = implode('; ', $unicos);
        }
        $campos = array_map('trim', $campos);
        $campos = array_filter($campos, static fn($valor): bool => $valor !== '');

        if (!$campos && !$atividades) {
            return null;
        }

        return [
            'tipo' => 'projeto',
            'tipocodigo' => '',
            'tiponome' => '',
            'unidade' => self::titulo(self::titulo_do_arquivo($nomearquivo)),
            'ementas' => [],
            'blocos' => [],
            'projetocampos' => $campos,
            'projetoatividades' => array_map(
                static fn(string $titulo): array => ['titulo' => \core_text::substr($titulo, 0, 255)],
                $atividades
            ),
        ];
    }

    /**
     * Atividades (e recursos) de uma tabela do documento do projeto.
     *
     * No layout atual a tabela tem uma atividade por linha (cada parágrafo da
     * célula também conta como uma). No layout antigo, com o cabeçalho
     * Etapa × Atividades × Recursos, valem a coluna Atividades e a de Recursos;
     * o título da etapa sai, porque o projeto não tem mais etapas.
     *
     * @param array $linhas
     * @return array{atividades: string[], recursos: string[]}
     */
    private static function atividades_da_tabela(array $linhas): array {
        $atividades = [];
        $recursos = [];
        $colunas = null;
        foreach ($linhas as $posicao => $linha) {
            $rotulos = array_map(static fn($celula): string => self::rotulo((array) $celula), $linha);
            if ($posicao === 0 && $colunas === null) {
                $coluna = array_search('atividades', $rotulos, true);
                if ($coluna !== false && count(array_filter($rotulos)) > 1) {
                    $colunas = [
                        'atividades' => (int) $coluna,
                        'recursos' => array_search('recursos', $rotulos, true),
                    ];
                    continue;
                }
            }
            $celulasatividade = $colunas === null
                ? $linha
                : [$linha[$colunas['atividades']] ?? []];
            foreach ($celulasatividade as $celula) {
                foreach ((array) $celula as $paragrafo) {
                    // Cabeçalho de uma coluna só ("Atividades") não é atividade.
                    if (self::rotulo([$paragrafo]) === 'atividades') {
                        continue;
                    }
                    $item = self::item_de_lista(self::sem_numeracao($paragrafo));
                    if ($item !== '') {
                        $atividades[] = $item;
                    }
                }
            }
            if ($colunas !== null && $colunas['recursos'] !== false) {
                foreach ((array) ($linha[$colunas['recursos']] ?? []) as $paragrafo) {
                    $item = self::item_de_lista($paragrafo);
                    if ($item !== '') {
                        $recursos[] = $item;
                    }
                }
            }
        }
        return ['atividades' => $atividades, 'recursos' => $recursos];
    }

    /**
     * Primeira letra em maiúscula, preservando o UTF-8 (o `core_text` não tem
     * `ucfirst`).
     *
     * @param string $texto
     * @return string
     */
    private static function primeira_maiuscula(string $texto): string {
        if ($texto === '') {
            return '';
        }
        return \core_text::strtoupper(\core_text::substr($texto, 0, 1)) . \core_text::substr($texto, 1);
    }

    /**
     * Item de uma lista escrita na célula: sem o ";", "," ou "." do fim.
     *
     * @param string $texto
     * @return string
     */
    private static function item_de_lista(string $texto): string {
        return self::normalizar((string) preg_replace('/[;,.]+\s*$/u', '', $texto));
    }

    /**
     * Título da unidade a partir do nome do arquivo.
     *
     * `projeto_didatico_horta_escolar.odt` → "Projeto didático Horta escolar".
     * O documento do projeto não repete o nome da unidade e o título que ele
     * traz ("PROJETO DIDÁTICO") é o nome do padrão, não o do projeto.
     *
     * @param string $nomearquivo
     * @return string
     */
    private static function titulo_do_arquivo(string $nomearquivo): string {
        $base = pathinfo($nomearquivo, PATHINFO_FILENAME);
        $base = self::normalizar((string) preg_replace('/[_\-.]+/u', ' ', $base));
        if ($base === '') {
            return '';
        }
        $minusculas = self::minusculas($base);
        $prefixo = 'projeto didatico';
        $restante = $base;
        if (str_starts_with($minusculas, $prefixo)) {
            $restante = trim(\core_text::substr($base, \core_text::strlen($prefixo)));
            if ($restante === '') {
                return 'Projeto didático';
            }
            return 'Projeto didático ' . self::primeira_maiuscula($restante);
        }
        return self::primeira_maiuscula($restante);
    }

    /**
     * Recusa parser que terminou com qualquer erro de estrutura XML.
     */
    private static function checar_erros_xml(): void {
        foreach (libxml_get_errors() as $erro) {
            if ($erro->level >= LIBXML_ERR_ERROR) {
                throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
            }
        }
    }

    /**
     * Configura parser incremental sem rede, DTD ou substituição de entidades.
     */
    private static function abrir_xmlreader(string $caminho): \XMLReader {
        if (!class_exists('\\XMLReader')) {
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
        $reader = new \XMLReader();
        $anterior = libxml_use_internal_errors(true);
        $aberto = $reader->open($caminho, null, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        if (!$aberto) {
            throw new \moodle_exception('arquivo_erro_leitura', 'local_gestaoacademica');
        }
        $reader->setParserProperty(\XMLReader::LOADDTD, false);
        $reader->setParserProperty(\XMLReader::SUBST_ENTITIES, false);
        $reader->setParserProperty(\XMLReader::VALIDATE, false);
        return $reader;
    }

    /**
     * Interrompe a leitura quando o prazo do documento acabou (GA-10).
     */
    private static function checar_prazo(): void {
        if (self::$prazo !== null && microtime(true) > self::$prazo) {
            throw new \moodle_exception('arquivo_erro_tempo', 'local_gestaoacademica');
        }
    }

    /**
     * Linhas da tabela, com cada célula como a lista dos seus parágrafos.
     *
     * Células mescladas contam como vazias (`covered-table-cell`), para as
     * colunas continuarem alinhadas; células repetidas (`number-columns-repeated`)
     * entram repetidas.
     *
     * @param \DOMNode $tabela
     * @param \DOMXPath $xpath
     * @return array
     */
    private static function linhas_da_tabela(\DOMNode $tabela, \DOMXPath $xpath): array {
        $linhas = [];
        $seletorlinha = './table:table-row'
            . ' | ./table:table-header-rows/table:table-row'
            . ' | ./table:table-rows/table:table-row'
            . ' | ./table:table-row-group/table:table-row';
        foreach ($xpath->query($seletorlinha, $tabela) as $linha) {
            self::checar_prazo();
            $celulas = [];
            foreach ($xpath->query('./table:table-cell | ./table:covered-table-cell', $linha) as $celula) {
                $paragrafos = self::paragrafos($celula, $xpath);
                $repeticao = (int) $celula->getAttributeNS(self::NS_TABLE, 'number-columns-repeated');
                $repeticao = $repeticao > 0 ? min($repeticao, 20) : 1;
                for ($i = 0; $i < $repeticao; $i++) {
                    if ($i > 0 && !$paragrafos) {
                        break;
                    }
                    $celulas[] = $paragrafos;
                }
            }
            $linhas[] = $celulas;
        }
        return $linhas;
    }

    /**
     * Parágrafos (e títulos) de uma célula, incluindo o texto das listas.
     *
     * O documento do plano escreve os conteúdos dentro de listas aninhadas, então
     * é o texto de cada `text:p` que interessa — a numeração vem do estilo.
     *
     * @param \DOMNode $celula
     * @param \DOMXPath $xpath
     * @return string[]
     */
    private static function paragrafos(\DOMNode $celula, \DOMXPath $xpath): array {
        $saida = [];
        foreach ($xpath->query('.//text:p | .//text:h', $celula) as $paragrafo) {
            $texto = self::normalizar($paragrafo->textContent);
            if ($texto !== '') {
                $saida[] = $texto;
            }
        }
        return $saida;
    }

    /**
     * A tabela é a seção A (identificação) do plano?
     *
     * @param array $linhas
     * @return bool
     */
    private static function e_identificacao(array $linhas): bool {
        foreach ($linhas as $linha) {
            $rotulo = self::rotulo($linha[0] ?? []);
            if ($rotulo === '') {
                continue;
            }
            // O documento padrão rotula as linhas com TÍTULO DA UNIDADE
            // CURRICULAR e TÍTULO DAS EMENTA(S): a comparação é por conteúdo para
            // aceitar também os rótulos antigos (UNIDADE CURRICULAR, EMENTA).
            if (str_contains($rotulo, 'unidadecurricular') || str_contains($rotulo, 'ementa')) {
                return true;
            }
        }
        return false;
    }

    /**
     * A tabela é um bloco B (desdobramento de uma ementa)?
     *
     * @param array $linhas
     * @return bool
     */
    private static function e_bloco_ementa(array $linhas): bool {
        foreach ($linhas as $linha) {
            foreach ($linha as $celula) {
                if (self::e_cabecalho_conteudos($celula)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * A célula é o cabeçalho da tabela de conteúdos do bloco B?
     *
     * O documento padrão usa **CONTEÚDOS CURRICULARES** desde a troca do nome da
     * entidade; documentos antigos continuam com o rótulo anterior, então os dois
     * são aceitos na leitura.
     *
     * @param array $celula
     * @return bool
     */
    private static function e_cabecalho_conteudos(array $celula): bool {
        $rotulo = self::rotulo($celula);
        return str_contains($rotulo, 'conteudoscurriculares')
            || str_contains($rotulo, 'conteudosdeaprendizagem');
    }

    /**
     * Seção A: código do tipo, nome da unidade e ementas.
     *
     * @param array $linhas
     * @return array ['tipocodigo' => string, 'unidade' => string, 'ementas' => string[], 'blocos' => array]
     */
    private static function extrair_identificacao(array $linhas): array {
        $plano = ['tipocodigo' => '', 'tiponome' => '', 'unidade' => '', 'ementas' => [], 'blocos' => []];
        foreach ($linhas as $linha) {
            $rotulo = self::rotulo($linha[0] ?? []);
            $valor = $linha[1] ?? [];
            if ($rotulo === '') {
                continue;
            }
            // CÓDIGO DO TIPO DE UNIDADE CURRICULAR (documentos antigos) ou TIPO DE
            // UNIDADE CURRICULAR pelo nome; o documento padrão atual não traz o tipo.
            if (str_contains($rotulo, 'tipodeunidadecurricular') || str_contains($rotulo, 'tipounidadecurricular')) {
                if (str_contains($rotulo, 'codigo')) {
                    $plano['tipocodigo'] = self::codigo(implode(' ', $valor));
                } else {
                    $plano['tiponome'] = self::normalizar(implode(' ', $valor));
                }
                continue;
            }
            // TÍTULO DAS EMENTA(S): uma ementa por parágrafo, às vezes com a
            // numeração digitada à mão ("1.1 Ética...").
            if (str_contains($rotulo, 'ementa')) {
                foreach ($valor as $linhaementa) {
                    $texto = self::sem_numeracao($linhaementa);
                    if ($texto !== '') {
                        $plano['ementas'][] = $texto;
                    }
                }
                continue;
            }
            // TÍTULO DA UNIDADE CURRICULAR: é o nome com que a unidade é gravada.
            if (str_contains($rotulo, 'unidadecurricular')) {
                $plano['unidade'] = self::normalizar(implode(' ', $valor));
            }
        }
        return $plano;
    }

    /**
     * Bloco B: título da ementa e a lista de conteúdos com tipo e contexto ocupacional.
     *
     * @param array $linhas
     * @return array ['ementa' => string, 'conteudos' => array]
     */
    private static function extrair_bloco(array $linhas): array {
        $titulo = '';
        $cabecalho = -1;
        $colunas = ['texto' => 0, 'tipo' => 1, 'contexto' => -1, 'competencia' => -1, 'marcacao' => -1];
        foreach ($linhas as $indice => $linha) {
            $ehcabecalho = false;
            foreach ($linha as $celula) {
                if (self::e_cabecalho_conteudos($celula)) {
                    $ehcabecalho = true;
                    break;
                }
            }
            if ($ehcabecalho) {
                $cabecalho = $indice;
                $colunas = self::colunas_do_bloco($linha);
                break;
            }
            if ($titulo === '') {
                foreach ($linha as $celula) {
                    $texto = self::normalizar(implode(' ', $celula));
                    if ($texto !== '') {
                        $titulo = $texto;
                        break;
                    }
                }
            }
        }
        if ($cabecalho < 0) {
            return ['ementa' => self::sem_numeracao($titulo), 'conteudos' => [], 'tem_marcacao' => false,
                'coluna_competencia' => false];
        }

        $conteudos = [];
        foreach ($linhas as $indice => $linha) {
            if ($indice <= $cabecalho) {
                continue;
            }
            $texto = self::normalizar(implode(' ', $linha[$colunas['texto']] ?? []));
            if ($texto === '') {
                continue;
            }
            // Te/Pr: a coluna do documento diz se o conteúdo é teórico, prático
            // ou os dois. Sem a coluna (ou sem marcação) a linha fica sem
            // natureza e o resolver aponta a pendência de erro.
            $marcacao = $colunas['marcacao'] >= 0
                ? self::marcacao_te_pr(implode(' ', $linha[$colunas['marcacao']] ?? []))
                : ['teoria' => false, 'pratica' => false];
            $conteudos[] = [
                'texto' => $texto,
                'tipocodigo' => self::codigo(implode(' ', $linha[$colunas['tipo']] ?? [])),
                'contextoscodigos' => $colunas['contexto'] >= 0
                    ? self::codigos(implode(' ', $linha[$colunas['contexto']] ?? []))
                    : [],
                'teoria' => $marcacao['teoria'],
                'pratica' => $marcacao['pratica'],
            ];
        }
        return [
            'ementa' => self::sem_numeracao($titulo),
            'conteudos' => $conteudos,
            'tem_marcacao' => $colunas['marcacao'] >= 0,
            'coluna_competencia' => $colunas['competencia'] >= 0 && $colunas['contexto'] < 0,
        ];
    }

    /**
     * Índice de cada coluna no cabeçalho do bloco B.
     *
     * O documento do plano tem quatro colunas — conteúdo, **Abordagem** (Te/Pr),
     * **Tipo** (C/P/A) e **Contexto ocupacional** (id ou Título). O cabeçalho é
     * lido por nome para a tela aceitar as colunas em qualquer posição; sem os
     * rótulos usuais, vale a ordem (0, 1) e nenhuma coluna de marcação nem de
     * contexto. A coluna antiga **ID da competência** é reconhecida só para avisar
     * que foi ignorada.
     *
     * @param array $linha células da linha de cabeçalho
     * @return array{texto: int, tipo: int, contexto: int, competencia: int, marcacao: int}
     */
    private static function colunas_do_bloco(array $linha): array {
        $colunas = ['texto' => 0, 'tipo' => 1, 'contexto' => -1, 'competencia' => -1, 'marcacao' => -1];
        $conteudo = -1;
        foreach ($linha as $indice => $celula) {
            $rotulo = self::rotulo($celula);
            if (str_contains($rotulo, 'contexto')) {
                $colunas['contexto'] = $indice;
            } else if (str_contains($rotulo, 'competencia')) {
                $colunas['competencia'] = $indice;
            } else if (str_contains($rotulo, 'tipodeconteudo') || $rotulo === 'tipo') {
                $colunas['tipo'] = $indice;
            } else if (
                str_contains($rotulo, 'abordagem') || str_contains($rotulo, 'tepr')
                || str_contains($rotulo, 'teoria') || str_contains($rotulo, 'pratica')
            ) {
                // O documento padrão chama a coluna Te/Pr de **Abordagem**.
                $colunas['marcacao'] = $indice;
            } else if (str_contains($rotulo, 'conteudo')) {
                $conteudo = $indice;
            }
        }
        if ($conteudo >= 0) {
            $colunas['texto'] = $conteudo;
        }
        return $colunas;
    }

    /**
     * Lê a marcação Te/Pr da célula: Te, Pr ou os dois (Te/Pr, "Te e Pr"...).
     *
     * @param string $texto
     * @return array{teoria: bool, pratica: bool}
     */
    private static function marcacao_te_pr(string $texto): array {
        $texto = self::minusculas(self::normalizar($texto));
        $texto = strtr($texto, [
            'á' => 'a', 'ã' => 'a', 'â' => 'a', 'à' => 'a',
            'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ç' => 'c',
        ]);
        $partes = preg_split('/[^a-z]+/', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $marcacao = ['teoria' => false, 'pratica' => false];
        foreach ($partes as $parte) {
            if (in_array($parte, ['te', 'teoria', 'teorica', 'teoricas', 'teorico', 'teoricos'], true)) {
                $marcacao['teoria'] = true;
            }
            if (in_array($parte, ['pr', 'pratica', 'praticas', 'pratico', 'praticos'], true)) {
                $marcacao['pratica'] = true;
            }
        }
        return $marcacao;
    }

    /**
     * Unidade com o mesmo nome e o mesmo tipo (reaproveitada na importação).
     *
     * Sem tipo (`$tipoid = 0`) a busca é só pelo nome: o documento padrão não
     * traz o tipo e a unidade já cadastrada mantém o dela.
     *
     * @param int $tipoid
     * @param string $nome
     * @return \stdClass|null
     */
    private static function unidade_existente(int $tipoid, string $nome): ?\stdClass {
        global $DB;
        $chave = self::chave($nome);
        $condicao = $tipoid > 0 ? ['tipoid' => $tipoid] : null;
        foreach ($DB->get_records(unidades::TABELA_UNIDADE, $condicao, 'id', 'id, title, tipoid') as $unidade) {
            if (self::chave((string) $unidade->title) === $chave) {
                return $unidade;
            }
        }
        return null;
    }

    /**
     * Tipo de conteúdo curricular a partir da referência do documento.
     *
     * A coluna **Tipo** do documento traz a letra da categoria (**C**, **P** ou
     * **A**); o nome da categoria e o código Tipo_de_conteúdo_0001 de documentos
     * antigos também são aceitos. O cadastro da categoria fixa só é criado na
     * gravação, então a prévia devolve `id = 0` com o nome certo.
     *
     * @param string $referencia letra, nome ou código
     * @return array{id: int, name: string}|null
     */
    private static function tipo_conteudo(string $referencia): ?array {
        global $DB;

        $referencia = self::normalizar($referencia);
        if ($referencia === '') {
            return null;
        }
        $letras = ['C' => 'Conceitual', 'P' => 'Procedimental', 'A' => 'Atitudinal'];
        $maiusculas = strtoupper($referencia);
        if (isset($letras[$maiusculas])) {
            return self::categoria_conteudo($letras[$maiusculas]);
        }
        foreach (unidades::TIPOS_CONTEUDO as $categoria) {
            if (self::chave($categoria) === self::chave($referencia)) {
                return self::categoria_conteudo($categoria);
            }
        }
        $registro = $DB->get_record(
            unidades::TABELA_TIPO_CONTEUDO,
            ['title' => $maiusculas],
            'id, name, title',
            IGNORE_MULTIPLE
        );
        return $registro ? ['id' => (int) $registro->id, 'name' => (string) $registro->title] : null;
    }

    /**
     * Categoria fixa do conteúdo: id já gravado (0 quando ainda não existe) e nome.
     *
     * @param string $nome um dos `unidades::TIPOS_CONTEUDO`
     * @return array{id: int, name: string}
     */
    private static function categoria_conteudo(string $nome): array {
        global $DB;
        $id = $DB->get_field(unidades::TABELA_TIPO_CONTEUDO, 'id', ['name' => $nome], IGNORE_MULTIPLE);
        return ['id' => $id ? (int) $id : 0, 'name' => $nome];
    }

    /**
     * Id escolhido na prévia para uma referência não identificada.
     *
     * O mapa é enviado pela tela, mas nunca é confiado: cada serviço confere o
     * id na tabela correspondente e o vínculo (a ementa precisa ser da unidade).
     *
     * @param array $mapeamentos
     * @param string $campo unidades|ementas|tipounidade|tipoconteudo|contexto
     * @param int|string ...$chaves
     * @return int
     */
    private static function mapa_id(array $mapeamentos, string $campo, ...$chaves): int {
        $atual = $mapeamentos[$campo] ?? null;
        foreach ($chaves as $chave) {
            if (!is_array($atual) || !array_key_exists($chave, $atual)) {
                return 0;
            }
            $atual = $atual[$chave];
        }
        return is_numeric($atual) ? max(0, (int) $atual) : 0;
    }

    /**
     * Contexto ocupacional referenciado pelo documento: **ID** numérico ou Título
     * (Contexto_ocupacional_0001). A comparação do Título não diferencia
     * maiúsculas (o documento passa pelo mesmo normalizador dos demais códigos).
     *
     * @param string $referencia id ou Título
     * @return \stdClass|null
     */
    private static function contexto(string $referencia): ?\stdClass {
        global $DB;
        $referencia = trim($referencia);
        if ($referencia === '') {
            return null;
        }
        if (ctype_digit($referencia)) {
            return $DB->get_record(
                estrutura::TABELA_CONTEXTO,
                ['id' => (int) $referencia],
                'id, title',
                IGNORE_MULTIPLE
            ) ?: null;
        }
        $registros = $DB->get_records_select(
            estrutura::TABELA_CONTEXTO,
            $DB->sql_equal('title', ':title', false),
            ['title' => $referencia],
            'id ASC',
            'id, title',
            0,
            1
        );
        return $registros ? reset($registros) : null;
    }

    /**
     * Ementas vinculadas a uma unidade didática.
     *
     * @param int $unidadeid
     * @return \stdClass[]
     */
    private static function ementas_da_unidade(int $unidadeid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(unidades::TABELA_EMENTA, null, 'id', 'id, title, unidadecurricularids') as $ementa) {
            if (in_array($unidadeid, comum::ids_array($ementa->unidadecurricularids), true)) {
                $saida[] = $ementa;
            }
        }
        return $saida;
    }

    /**
     * Conteúdos curriculares de uma ementa, indexados pela chave do nome.
     *
     * @param int $ementaid
     * @return array chave => \stdClass
     */
    private static function conteudos_da_ementa(int $ementaid): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(unidades::TABELA_ELEMENTO, null, 'id', 'id, title, ementaids') as $elemento) {
            if (in_array($ementaid, comum::ids_array($elemento->ementaids), true)) {
                $saida[self::chave((string) $elemento->title)] = $elemento;
            }
        }
        return $saida;
    }

    /**
     * Monta uma pendência com a mensagem traduzida.
     *
     * @param string $tipo erro|aviso
     * @param string $string chave da string de idioma
     * @param string $a valor interpolado (código ou nome)
     * @return array ['tipo' => string, 'codigo' => string, 'mensagem' => string]
     */
    private static function pendencia(string $tipo, string $string, string $a = ''): array {
        return [
            'tipo' => $tipo,
            // A tela separa o erro de referência (resolvido pela seleção) do
            // erro do próprio documento sem depender do texto traduzido.
            'codigo' => $string,
            'mensagem' => $a === ''
                ? get_string($string, 'local_gestaoacademica')
                : get_string($string, 'local_gestaoacademica', $a),
        ];
    }

    /**
     * Há alguma célula com texto?
     *
     * @param array $linhas
     * @return bool
     */
    private static function tem_texto(array $linhas): bool {
        foreach ($linhas as $linha) {
            foreach ($linha as $celula) {
                if ($celula) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Texto do rótulo normalizado: sem acento, minúsculo e sem pontuação.
     *
     * @param array $paragrafos
     * @return string
     */
    private static function rotulo(array $paragrafos): string {
        $texto = self::minusculas(self::normalizar(implode(' ', $paragrafos)));
        $texto = strtr($texto, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);
        return preg_replace('/[^a-z0-9]+/', '', $texto);
    }

    /**
     * Chave de comparação de nomes (sem acento, minúsculo, espaço único).
     *
     * @param string $texto
     * @return string
     */
    private static function chave(string $texto): string {
        return self::minusculas(self::normalizar($texto));
    }

    /**
     * Minúsculas preservando o UTF-8.
     *
     * @param string $texto
     * @return string
     */
    private static function minusculas(string $texto): string {
        return \core_text::strtolower($texto);
    }

    /**
     * Espaços colapsados e pontas removidas.
     *
     * @param string $texto
     * @return string
     */
    private static function normalizar(string $texto): string {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * Título do registro: o texto normalizado cortado no limite da coluna (80).
     *
     * A coluna `title` dos cadastros guarda 80 caracteres e o serviço de gravação
     * corta o excedente. O conteúdo curricular usa o próprio texto como Título, e
     * o recorte aqui mantém a prévia, a gravação e a reimportação com o mesmo valor.
     *
     * @param string $texto
     * @return string
     */
    private static function titulo(string $texto): string {
        return \core_text::substr(self::normalizar($texto), 0, 80);
    }

    /**
     * Remove a numeração do item ("1.1 ", "2. ", "3) ") do começo do texto.
     *
     * A numeração das ementas e dos conteúdos vem do estilo de lista do
     * documento, então ela só aparece quando alguém digita à mão.
     *
     * @param string $texto
     * @return string
     */
    private static function sem_numeracao(string $texto): string {
        return self::normalizar((string) preg_replace('/^\s*\d+(?:[.)]\d+)*[.)]?\s+/u', '', $texto));
    }

    /**
     * Código do documento (ex.: Tipo_de_conteúdo_0001) em maiúsculas, sem espaços.
     *
     * @param string $texto
     * @return string
     */
    private static function codigo(string $texto): string {
        $texto = self::normalizar($texto);
        if ($texto === '') {
            return '';
        }
        $partes = preg_split('/\s+/u', $texto);
        return strtoupper($partes[0] ?? '');
    }

    /**
     * Lista de códigos de uma célula (separados por vírgula, ponto e vírgula ou barra).
     *
     * @param string $texto
     * @return string[]
     */
    private static function codigos(string $texto): array {
        $texto = self::normalizar($texto);
        if ($texto === '') {
            return [];
        }
        $partes = preg_split('/[,;|\s]+/u', $texto);
        $saida = [];
        foreach ($partes as $parte) {
            $codigo = strtoupper(trim((string) $parte));
            if ($codigo !== '' && !in_array($codigo, $saida, true)) {
                $saida[] = $codigo;
            }
        }
        return $saida;
    }
}
