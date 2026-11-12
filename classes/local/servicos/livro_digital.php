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
 * Gestão de conteúdo: importação de ODT (texto + imagens), visualização HTML e
 * relacionamento dos capítulos com conteúdos curriculares, unidades didáticas,
 * ementas e avaliações cadastradas.
 *
 * O arquivo original fica na área de arquivos do plugin (filearea `livro`).
 * A visualização usa o HTML convertido via LibreOffice (quando disponível)
 * ou um fallback de texto extraído do content.xml do ODT.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class livro_digital {
    /** Tabela local_gestaoacademica_livro_digital. */
    public const TABELA = 'local_gestaoacademica_livro_digital';
    /** Tabela local_gestaoacademica_livro_capitulo. */
    public const TABELA_CAPITULO = 'local_gestaoacademica_livro_capitulo';
    /** Tabela local_gestaoacademica_livro_capitulo_conteudo. */
    public const TABELA_RELACAO = 'local_gestaoacademica_livro_capitulo_conteudo';
    /** Tabela local_gestaoacademica_livro_selecao. */
    public const TABELA_SELECAO = 'local_gestaoacademica_livro_selecao';
    /** Tabela local_gestaoacademica_livro_selecao_relacao. */
    public const TABELA_SELECAO_RELACAO = 'local_gestaoacademica_livro_selecao_relacao';
    /** Tabela local_gestaoacademica_unidade_curricular_elemento. */
    public const TABELA_CONTEUDO = 'local_gestaoacademica_unidade_curricular_elemento';

    /** Relação do capítulo com conteúdo curricular. */
    public const RELACAO_CONTEUDO = 'conteudo';
    /** Relação do capítulo com unidade didática. */
    public const RELACAO_UNIDADE = 'unidade';
    /** Relação do capítulo com ementa. */
    public const RELACAO_EMENTA = 'ementa';
    /** Relação do capítulo com avaliação. */
    public const RELACAO_AVALIACAO = 'avaliacao';
    /** Prefixo do código automático do livro digital. */
    public const PREFIXO = 'Livro_digital_';
    /** Filearea do ODT original do livro. */
    public const FILEAREA = 'livro';
    /** Extensões aceitas na importação. */
    public const EXTENSOES = ['odt'];
    /** Tamanho máximo do ODT enviado. */
    public const MAXBYTES = 52_428_800; // 50 MiB
    /** Limite de caracteres de um trecho selecionado (a coluna é text). */
    public const MAX_TEXTO = 20_000;
    /**
     * O content.xml do ODT é lido com limite explícito, como no Arquivo da
     * unidade didática: um ZIP pequeno pode se descompactar em centenas de MB.
     */
    public const MAXXMLBYTES = 8_388_608; // 8 MiB

    /**
     * Próximo código automático.
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Lista de conteúdos (sem o HTML completo).
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $saida = [];
        $registros = $DB->get_records(self::TABELA, null, 'timemodified DESC, id DESC');
        foreach ($registros as $reg) {
            $saida[] = self::formatar_resumo($reg);
        }
        return $saida;
    }

    /**
     * Detalhe completo: livro + capítulos + relações + HTML.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $reg = $DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST);
        $livro = self::formatar_resumo($reg);
        $livro['htmlcontent'] = (string) ($reg->htmlcontent ?? '');
        $livro['descricao'] = (string) ($reg->descricao ?? '');
        $livro['capitulos'] = self::capitulos_do_livro($id);
        $livro['selecoes'] = self::selecoes_do_livro($id);
        $livro['fileurl'] = self::url_arquivo($id, (string) $reg->filename);
        return $livro;
    }

    /**
     * Capítulos de um livro, com os conteúdos relacionados.
     *
     * @param int $livroid
     * @return array
     */
    public static function capitulos_do_livro(int $livroid): array {
        global $DB;
        $capitulos = [];
        $regs = $DB->get_records(self::TABELA_CAPITULO, ['livroid' => $livroid], 'ordem ASC, id ASC');
        if (!$regs) {
            return [];
        }
        $ids = array_map(static fn($r) => (int) $r->id, array_values($regs));
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'cap');
        $rels = $DB->get_records_select(self::TABELA_RELACAO, "capituloid $insql", $params, 'id ASC');
        $porcap = [];
        $portipo = [];
        foreach ($rels as $rel) {
            $cid = (int) $rel->capituloid;
            $tipo = self::normalizar_tipo_relacao((string) ($rel->tiporelacao ?? ''));
            $oid = self::id_da_relacao($rel);
            if ($oid <= 0) {
                continue;
            }
            $porcap[$cid][$tipo][] = $oid;
            $portipo[$tipo][$oid] = $oid;
        }
        $mapas = [];
        foreach ($portipo as $tipo => $idstipo) {
            $mapas[$tipo] = self::titulos_das_relacoes($tipo, array_values($idstipo));
        }
        foreach ($regs as $reg) {
            $cid = (int) $reg->id;
            $item = [
                'id' => $cid,
                'livroid' => (int) $reg->livroid,
                'titulo' => (string) $reg->titulo,
                'ordem' => (int) $reg->ordem,
                'ancora' => (string) $reg->ancora,
            ];
            foreach (self::tipos_relacao() as $tipo => $chave) {
                $item[$chave] = [];
                foreach ($porcap[$cid][$tipo] ?? [] as $oid) {
                    if (isset($mapas[$tipo][$oid])) {
                        $item[$chave][] = $mapas[$tipo][$oid];
                    }
                }
            }
            $capitulos[] = $item;
        }
        return $capitulos;
    }

    /**
     * Seleções de texto do livro, com as relações curriculares de cada uma.
     *
     * @param int $livroid
     * @return array
     */
    public static function selecoes_do_livro(int $livroid): array {
        global $DB;
        $regs = $DB->get_records(self::TABELA_SELECAO, ['livroid' => $livroid], 'inicio ASC, id ASC');
        if (!$regs) {
            return [];
        }
        $ids = array_map(static fn($r) => (int) $r->id, array_values($regs));
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'sel');
        $rels = $DB->get_records_select(self::TABELA_SELECAO_RELACAO, "selecaoid $insql", $params, 'id ASC');

        $porselecao = [];
        $portipo = [];
        foreach ($rels as $rel) {
            $sid = (int) $rel->selecaoid;
            $tipo = self::normalizar_tipo_relacao((string) ($rel->tiporelacao ?? ''));
            $oid = (int) ($rel->relacaoid ?? 0);
            if ($oid <= 0) {
                continue;
            }
            $porselecao[$sid][$tipo][] = $oid;
            $portipo[$tipo][$oid] = $oid;
        }
        $mapas = [];
        foreach ($portipo as $tipo => $idstipo) {
            $mapas[$tipo] = self::titulos_das_relacoes($tipo, array_values($idstipo));
        }

        $selecoes = [];
        foreach ($regs as $reg) {
            $sid = (int) $reg->id;
            $item = [
                'id' => $sid,
                'livroid' => (int) $reg->livroid,
                'titulo' => (string) $reg->titulo,
                'texto' => (string) $reg->texto,
                'inicio' => (int) $reg->inicio,
                'fim' => (int) $reg->fim,
                'timecreated' => (int) $reg->timecreated,
                'timemodified' => (int) $reg->timemodified,
            ];
            foreach (self::tipos_relacao() as $tipo => $chave) {
                $item[$chave] = [];
                foreach ($porselecao[$sid][$tipo] ?? [] as $oid) {
                    if (isset($mapas[$tipo][$oid])) {
                        $item[$chave][] = $mapas[$tipo][$oid];
                    }
                }
            }
            $selecoes[] = $item;
        }
        return $selecoes;
    }

    /**
     * Cria uma seleção de texto do livro.
     *
     * Os offsets são os da representação textual do HTML já renderizado na tela
     * (o mesmo `textContent` que o navegador percorre para destacar os trechos).
     *
     * @param array $dados livroid, titulo, texto, inicio e fim
     * @param int $userid
     * @return array{id:int,selecoes:array}
     */
    public static function salvar_selecao(array $dados, int $userid): array {
        global $DB;
        $livroid = (int) ($dados['livroid'] ?? 0);
        if ($livroid <= 0 || !$DB->record_exists(self::TABELA, ['id' => $livroid])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }

        $titulo = \core_text::substr(trim((string) ($dados['titulo'] ?? '')), 0, 255);
        if ($titulo === '') {
            throw new \moodle_exception('erro_selecao_titulo_obrigatorio', 'local_gestaoacademica');
        }
        $texto = (string) ($dados['texto'] ?? '');
        if (trim($texto) === '') {
            throw new \moodle_exception('erro_selecao_texto_obrigatorio', 'local_gestaoacademica');
        }
        if (\core_text::strlen($texto) > self::MAX_TEXTO) {
            throw new \moodle_exception(
                'erro_selecao_texto_grande',
                'local_gestaoacademica',
                '',
                self::MAX_TEXTO
            );
        }

        $inicio = max(0, (int) ($dados['inicio'] ?? 0));
        $fim = max(0, (int) ($dados['fim'] ?? 0));
        if ($fim <= $inicio || ($fim - $inicio) > self::MAX_TEXTO) {
            throw new \moodle_exception('erro_selecao_intervalo', 'local_gestaoacademica');
        }

        $agora = time();
        $trans = $DB->start_delegated_transaction();
        $id = (int) $DB->insert_record(self::TABELA_SELECAO, (object) [
            'livroid' => $livroid,
            'titulo' => $titulo,
            'texto' => $texto,
            'inicio' => $inicio,
            'fim' => $fim,
            'userid' => $userid,
            'usermodified' => $userid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ]);
        $DB->set_field(self::TABELA, 'timemodified', $agora, ['id' => $livroid]);
        $DB->set_field(self::TABELA, 'usermodified', $userid, ['id' => $livroid]);
        $trans->allow_commit();

        return ['id' => $id, 'selecoes' => self::selecoes_do_livro($livroid)];
    }

    /**
     * Substitui as relações curriculares de uma seleção de texto.
     *
     * @param int $selecaoid
     * @param array $relacoes listas por tipo (`conteudos`, `unidades`, `ementas`, `avaliacoes`)
     * @param int $userid
     * @return array seleções atualizadas do livro
     */
    public static function salvar_relacoes_selecao(int $selecaoid, array $relacoes, int $userid): array {
        global $DB;
        if ($selecaoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $sel = $DB->get_record(self::TABELA_SELECAO, ['id' => $selecaoid], '*', MUST_EXIST);
        $livroid = (int) $sel->livroid;

        $normalizadas = self::normalizar_relacoes($relacoes);
        foreach ($normalizadas as $tipo => $ids) {
            comum::validar_ids($ids, self::tabela_relacao($tipo), 'erro_referencia_invalida');
        }

        $trans = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA_SELECAO_RELACAO, ['selecaoid' => $selecaoid]);
        $agora = time();
        foreach ($normalizadas as $tipo => $ids) {
            foreach ($ids as $oid) {
                $DB->insert_record(self::TABELA_SELECAO_RELACAO, (object) [
                    'selecaoid' => $selecaoid,
                    'tiporelacao' => $tipo,
                    'relacaoid' => $oid,
                    'timecreated' => $agora,
                    'usermodified' => $userid,
                ]);
            }
        }
        $DB->set_field(self::TABELA_SELECAO, 'timemodified', $agora, ['id' => $selecaoid]);
        $DB->set_field(self::TABELA_SELECAO, 'usermodified', $userid, ['id' => $selecaoid]);
        $DB->set_field(self::TABELA, 'timemodified', $agora, ['id' => $livroid]);
        $DB->set_field(self::TABELA, 'usermodified', $userid, ['id' => $livroid]);
        $trans->allow_commit();

        return self::selecoes_do_livro($livroid);
    }

    /**
     * Exclui uma seleção de texto e as suas relações.
     *
     * @param int $selecaoid
     * @param int $userid
     * @return int livro da seleção excluída
     */
    public static function excluir_selecao(int $selecaoid, int $userid): int {
        global $DB;
        if ($selecaoid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $sel = $DB->get_record(self::TABELA_SELECAO, ['id' => $selecaoid], '*', MUST_EXIST);
        $livroid = (int) $sel->livroid;
        $trans = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA_SELECAO_RELACAO, ['selecaoid' => $selecaoid]);
        $DB->delete_records(self::TABELA_SELECAO, ['id' => $selecaoid]);
        $agora = time();
        $DB->set_field(self::TABELA, 'timemodified', $agora, ['id' => $livroid]);
        $DB->set_field(self::TABELA, 'usermodified', $userid, ['id' => $livroid]);
        $trans->allow_commit();
        return $livroid;
    }


    /**
     * Itens disponíveis para relacionar, com os pais da cascata.
     *
     * A tela mostra primeiro o curso acadêmico, depois os projetos pedagógicos
     * dos cursos, as unidades didáticas dos currículos herdados pelos projetos,
     * as ementas das unidades, os conteúdos das ementas e as avaliações das
     * unidades. Cada item leva os ids dos pais para a tela filtrar sem novas
     * consultas.
     *
     * @return array
     */
    public static function relacoes_disponiveis(): array {
        global $DB;
        $saida = [
            'cursos' => [],
            'projetos' => [],
            'conteudos' => [],
            'unidades' => [],
            'ementas' => [],
            'avaliacoes' => [],
        ];

        foreach ($DB->get_records(cursos::TABELA_CURSO, null, 'title ASC, id ASC', 'id, title, sigla') as $reg) {
            $item = ['id' => (int) $reg->id, 'title' => (string) $reg->title];
            if ((string) ($reg->sigla ?? '') !== '') {
                $item['sigla'] = (string) $reg->sigla;
            }
            $saida['cursos'][] = $item;
        }

        $projetocursos = [];
        $projetocurriculos = [];
        // O `id` entra nos campos para o `get_records()` não usar `cursoid`
        // como chave e descartar os demais vínculos do mesmo curso.
        foreach ($DB->get_records(cursos::TABELA_VINCULO, null, '', 'id, cursoid, projetoid, curriculoid') as $vinculo) {
            $projetoid = (int) $vinculo->projetoid;
            $cursoid = (int) $vinculo->cursoid;
            $curriculoid = (int) $vinculo->curriculoid;
            if ($projetoid <= 0) {
                continue;
            }
            if ($cursoid > 0) {
                $projetocursos[$projetoid][$cursoid] = $cursoid;
            }
            if ($curriculoid > 0) {
                $projetocurriculos[$projetoid][$curriculoid] = $curriculoid;
            }
        }

        $curriculounidades = [];
        foreach ($DB->get_records(curriculos::TABELA_VINCULO, null, '', 'id, curriculoid, unidadecurricularid') as $vinculo) {
            $curriculoid = (int) $vinculo->curriculoid;
            $unidadeid = (int) $vinculo->unidadecurricularid;
            if ($curriculoid > 0 && $unidadeid > 0) {
                $curriculounidades[$curriculoid][$unidadeid] = $unidadeid;
            }
        }

        $unidadesporprojeto = [];
        foreach ($DB->get_records(projetos::TABELA, null, 'title ASC, id ASC', 'id, title, sigla') as $reg) {
            $projetoid = (int) $reg->id;
            $item = [
                'id' => $projetoid,
                'title' => (string) $reg->title,
                'cursoids' => [],
                'unidadeids' => [],
            ];
            if ((string) ($reg->sigla ?? '') !== '') {
                $item['sigla'] = (string) $reg->sigla;
            }
            foreach (array_keys($projetocursos[$projetoid] ?? []) as $cursoid) {
                $item['cursoids'][] = (int) $cursoid;
            }
            foreach (array_keys($projetocurriculos[$projetoid] ?? []) as $curriculoid) {
                foreach (array_keys($curriculounidades[(int) $curriculoid] ?? []) as $unidadeid) {
                    $unidadesporprojeto[(int) $unidadeid][$projetoid] = $projetoid;
                }
            }
            $saida['projetos'][] = $item;
        }

        foreach ($DB->get_records(unidades::TABELA_UNIDADE, null, 'title ASC, id ASC', 'id, title, sigla') as $reg) {
            $unidadeid = (int) $reg->id;
            $item = [
                'id' => $unidadeid,
                'title' => (string) $reg->title,
                'projetoids' => array_values($unidadesporprojeto[$unidadeid] ?? []),
            ];
            if ((string) ($reg->sigla ?? '') !== '') {
                $item['sigla'] = (string) $reg->sigla;
            }
            $saida['unidades'][] = $item;
        }

        foreach (
            $DB->get_records(
                unidades::TABELA_EMENTA,
                null,
                'title ASC, id ASC',
                'id, title, unidadecurricularids'
            ) as $reg
        ) {
            $saida['ementas'][] = [
                'id' => (int) $reg->id,
                'title' => (string) $reg->title,
                'unidadeids' => comum::ids_array($reg->unidadecurricularids),
            ];
        }

        foreach (
            $DB->get_records(
                unidades::TABELA_ELEMENTO,
                null,
                'title ASC, id ASC',
                'id, title, ementaids'
            ) as $reg
        ) {
            $saida['conteudos'][] = [
                'id' => (int) $reg->id,
                'title' => (string) $reg->title,
                'ementaids' => comum::ids_array($reg->ementaids),
            ];
        }

        foreach (
            $DB->get_records(
                curriculos::TABELA_AVALIACAO,
                null,
                'title ASC, id ASC',
                'id, title, sigla, unidadecurricularids'
            ) as $reg
        ) {
            $item = [
                'id' => (int) $reg->id,
                'title' => (string) $reg->title,
                'unidadeids' => comum::ids_array($reg->unidadecurricularids),
            ];
            if ((string) ($reg->sigla ?? '') !== '') {
                $item['sigla'] = (string) $reg->sigla;
            }
            $saida['avaliacoes'][] = $item;
        }

        return $saida;
    }

    /**
     * Importa ODT a partir de rascunho do usuário, grava livro + capítulos + arquivo.
     *
     * @param int $draftitemid
     * @param int $userid
     * @param string $nome
     * @param string $descricao
     * @param string|null $codigo
     * @return array livro formatado (resumo)
     */
    public static function importar_rascunho(
        int $draftitemid,
        int $userid,
        string $nome,
        string $descricao = '',
        ?string $codigo = null
    ): array {
        global $DB;

        $nome = \core_text::substr(trim($nome), 0, 255);
        if ($nome === '') {
            throw new \moodle_exception('erro_titulo_obrigatorio', 'local_gestaoacademica');
        }

        $contexto = \context_user::instance($userid);
        $fs = get_file_storage();
        $arquivos = $draftitemid > 0
            ? $fs->get_area_files($contexto->id, 'user', 'draft', $draftitemid, 'id', false)
            : [];
        if (!$arquivos) {
            throw new \moodle_exception('arquivo_erro_arquivo', 'local_gestaoacademica');
        }
        /** @var \stored_file $arquivo */
        $arquivo = reset($arquivos);
        $filename = $arquivo->get_filename();
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSOES, true)) {
            throw new \moodle_exception('arquivo_erro_arquivo', 'local_gestaoacademica');
        }
        if ($arquivo->get_filesize() > self::MAXBYTES) {
            throw new \moodle_exception(
                'erro_arquivo_tamanho',
                'local_gestaoacademica',
                '',
                (int) (self::MAXBYTES / 1048576)
            );
        }

        $tmpdir = make_request_directory();
        $localpath = $tmpdir . '/' . $filename;
        $arquivo->copy_content_to($localpath);

        // Converter / extrair (âncoras dos capítulos são injetadas no HTML).
        $html = self::converter_odt_para_html($localpath, $tmpdir);
        [$html, $capitulos] = self::extrair_capitulos_com_ancoras($html);

        $agora = time();
        $codigo = \core_text::substr(trim((string) $codigo), 0, 80);
        if ($codigo === '') {
            $codigo = self::proximo_codigo();
        }
        comum::garantir_codigo_unico(self::TABELA, $codigo);

        $trans = $DB->start_delegated_transaction();

        $reg = (object) [
            'title' => $codigo,
            'nome' => $nome,
            'descricao' => $descricao,
            'htmlcontent' => $html,
            'filename' => $filename,
            'filesize' => (int) $arquivo->get_filesize(),
            'userid' => $userid,
            'usermodified' => $userid,
            'timecreated' => $agora,
            'timemodified' => $agora,
        ];
        $livroid = (int) $DB->insert_record(self::TABELA, $reg);

        // Arquivo permanente na área do plugin.
        $sysctx = \context_system::instance();
        $fs->create_file_from_pathname([
            'contextid' => $sysctx->id,
            'component' => 'local_gestaoacademica',
            'filearea' => self::FILEAREA,
            'itemid' => $livroid,
            'filepath' => '/',
            'filename' => $filename,
        ], $localpath);

        $ordem = 0;
        foreach ($capitulos as $cap) {
            $ordem++;
            $DB->insert_record(self::TABELA_CAPITULO, (object) [
                'livroid' => $livroid,
                'titulo' => $cap['titulo'],
                'ordem' => $ordem,
                'ancora' => $cap['ancora'],
                'timecreated' => $agora,
                'timemodified' => $agora,
            ]);
        }

        // Limpa rascunho.
        $fs->delete_area_files($contexto->id, 'user', 'draft', $draftitemid);

        $trans->allow_commit();

        return self::formatar_resumo($DB->get_record(self::TABELA, ['id' => $livroid], '*', MUST_EXIST));
    }

    /**
     * Atualiza nome/descrição/código de um livro (sem reimportar o arquivo).
     *
     * @param array $dados id, nome, descricao?, title?
     * @param int $userid
     * @return int
     */
    public static function salvar_metadados(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $atual = $DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST);
        $nome = \core_text::substr(trim((string) ($dados['nome'] ?? $atual->nome)), 0, 255);
        if ($nome === '') {
            throw new \moodle_exception('erro_titulo_obrigatorio', 'local_gestaoacademica');
        }
        $codigo = \core_text::substr(trim((string) ($dados['title'] ?? $atual->title)), 0, 80);
        if ($codigo === '') {
            $codigo = (string) $atual->title;
        }
        comum::garantir_codigo_unico(self::TABELA, $codigo, $id);
        $upd = (object) [
            'id' => $id,
            'title' => $codigo,
            'nome' => $nome,
            'descricao' => (string) ($dados['descricao'] ?? $atual->descricao ?? ''),
            'usermodified' => $userid,
            'timemodified' => time(),
        ];
        $DB->update_record(self::TABELA, $upd);
        return $id;
    }

    /**
     * Substitui as relações de um capítulo com os itens curriculares.
     *
     * A tela envia as listas por tipo (`conteudos`, `unidades`, `ementas` e
     * `avaliacoes`). O formato antigo, uma lista direta de `conteudoids`, continua
     * aceito para não quebrar chamadas existentes.
     *
     * @param int $capituloid
     * @param array $relacoes listas por tipo ou lista direta de conteúdos
     * @param int $userid
     * @return array capítulos atualizados do livro
     */
    public static function salvar_relacoes(int $capituloid, array $relacoes, int $userid): array {
        global $DB;
        if ($capituloid <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $cap = $DB->get_record(self::TABELA_CAPITULO, ['id' => $capituloid], '*', MUST_EXIST);
        $livroid = (int) $cap->livroid;

        $normalizadas = self::normalizar_relacoes($relacoes);
        // Referência inexistente não é descartada em silêncio: o capítulo ficaria
        // com menos relações do que a tela mostrou.
        foreach ($normalizadas as $tipo => $ids) {
            comum::validar_ids($ids, self::tabela_relacao($tipo), 'erro_referencia_invalida');
        }

        $trans = $DB->start_delegated_transaction();
        $DB->delete_records(self::TABELA_RELACAO, ['capituloid' => $capituloid]);
        $agora = time();
        foreach ($normalizadas as $tipo => $ids) {
            foreach ($ids as $oid) {
                $DB->insert_record(self::TABELA_RELACAO, (object) [
                    'capituloid' => $capituloid,
                    'tiporelacao' => $tipo,
                    'relacaoid' => $oid,
                    // A coluna antiga continua preenchida para os conteúdos; nos
                    // demais tipos fica 0 e a leitura usa `tiporelacao` + `relacaoid`.
                    'conteudoid' => $tipo === self::RELACAO_CONTEUDO ? $oid : 0,
                    'timecreated' => $agora,
                    'usermodified' => $userid,
                ]);
            }
        }
        $DB->set_field(self::TABELA, 'timemodified', $agora, ['id' => $livroid]);
        $DB->set_field(self::TABELA, 'usermodified', $userid, ['id' => $livroid]);
        $trans->allow_commit();

        return self::capitulos_do_livro($livroid);
    }

    /**
     * Remove as relações de qualquer capítulo com um item curricular.
     *
     * @param string $tipo conteudo|unidade|ementa|avaliacao
     * @param int $id
     */
    public static function remover_relacao(string $tipo, int $id): void {
        global $DB;
        if ($id <= 0) {
            return;
        }
        $DB->delete_records(self::TABELA_RELACAO, [
            'tiporelacao' => $tipo,
            'relacaoid' => $id,
        ]);
        $DB->delete_records(self::TABELA_SELECAO_RELACAO, [
            'tiporelacao' => $tipo,
            'relacaoid' => $id,
        ]);
    }

    /**
     * Remove as relações com um conteúdo curricular excluído.
     *
     * @param int $conteudoid
     */
    public static function remover_conteudo(int $conteudoid): void {
        self::remover_relacao(self::RELACAO_CONTEUDO, $conteudoid);
    }

    /**
     * Remove as relações com uma unidade didática excluída.
     *
     * @param int $unidadeid
     */
    public static function remover_unidade(int $unidadeid): void {
        self::remover_relacao(self::RELACAO_UNIDADE, $unidadeid);
    }

    /**
     * Remove as relações com uma ementa excluída.
     *
     * @param int $ementaid
     */
    public static function remover_ementa(int $ementaid): void {
        self::remover_relacao(self::RELACAO_EMENTA, $ementaid);
    }

    /**
     * Remove as relações com uma avaliação excluída.
     *
     * @param int $avaliacaoid
     */
    public static function remover_avaliacao(int $avaliacaoid): void {
        self::remover_relacao(self::RELACAO_AVALIACAO, $avaliacaoid);
    }

    /**
     * Exclui o livro, capítulos, relações e o arquivo.
     *
     * @param int $id
     * @param int $userid
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        $reg = $DB->get_record(self::TABELA, ['id' => $id], 'id', MUST_EXIST);
        $trans = $DB->start_delegated_transaction();
        $selecoes = $DB->get_records(self::TABELA_SELECAO, ['livroid' => $id], '', 'id');
        if ($selecoes) {
            [$sinsql, $sparams] = $DB->get_in_or_equal(array_keys($selecoes), SQL_PARAMS_NAMED, 'sel');
            $DB->delete_records_select(self::TABELA_SELECAO_RELACAO, "selecaoid $sinsql", $sparams);
            $DB->delete_records_select(self::TABELA_SELECAO, "id $sinsql", $sparams);
        }
        $caps = $DB->get_records(self::TABELA_CAPITULO, ['livroid' => $id], '', 'id');
        if ($caps) {
            [$insql, $params] = $DB->get_in_or_equal(array_keys($caps), SQL_PARAMS_NAMED, 'x');
            $DB->delete_records_select(self::TABELA_RELACAO, "capituloid $insql", $params);
        }
        $DB->delete_records(self::TABELA_CAPITULO, ['livroid' => $id]);
        $DB->delete_records(self::TABELA, ['id' => $id]);
        $fs = get_file_storage();
        $fs->delete_area_files(\context_system::instance()->id, 'local_gestaoacademica', self::FILEAREA, $id);
        $trans->allow_commit();
    }

    /**
     * Converte ODT para HTML (LibreOffice) ou fallback de texto.
     *
     * @param string $caminhoodt
     * @param string $tmpdir
     * @return string
     */
    public static function converter_odt_para_html(string $caminhoodt, string $tmpdir): string {
        $outdir = $tmpdir . '/html';
        if (!is_dir($outdir)) {
            mkdir($outdir, 0770, true);
        }
        $soffice = trim((string) shell_exec('command -v soffice 2>/dev/null || command -v libreoffice 2>/dev/null'));
        if ($soffice !== '') {
            $cmd = escapeshellcmd($soffice)
                . ' --headless --nologo --nofirststartwizard --norestore'
                . ' --convert-to html:HTML:EmbedImages'
                . ' --outdir ' . escapeshellarg($outdir)
                . ' ' . escapeshellarg($caminhoodt)
                . ' 2>/dev/null';
            // phpcs:ignore
            exec($cmd, $out, $code);
            $base = pathinfo($caminhoodt, PATHINFO_FILENAME);
            $htmlfile = $outdir . '/' . $base . '.html';
            if (is_readable($htmlfile)) {
                $html = (string) file_get_contents($htmlfile);
                return self::sanitizar_html_visualizacao($html);
            }
        }
        // Fallback: extrai texto do content.xml.
        return self::html_fallback_do_odt($caminhoodt);
    }

    /**
     * Extrai capítulos a partir de headings no HTML e injeta âncoras.
     *
     * @param string $html
     * @return array{0:string,1:array{titulo:string,ancora:string}[]}
     */
    public static function extrair_capitulos_com_ancoras(string $html): array {
        $capitulos = [];
        if ($html === '') {
            return ['', [['titulo' => 'Documento', 'ancora' => 'cap-1']]];
        }
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        // Wrapper para HTML fragmentado do LibreOffice.
        $wrapped = '<div id="gs-livro-root">' . $html . '</div>';
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $wrapped);
        libxml_clear_errors();
        $xpath = new \DOMXPath($dom);
        $nos = $xpath->query('//h1|//h2|//h3');
        $i = 0;
        if ($nos) {
            foreach ($nos as $no) {
                $titulo = trim(preg_replace('/\s+/u', ' ', $no->textContent ?? ''));
                if ($titulo === '' || mb_strlen($titulo) > 240) {
                    continue;
                }
                $i++;
                $ancora = 'cap-' . $i;
                if ($no instanceof \DOMElement) {
                    $no->setAttribute('id', $ancora);
                }
                $capitulos[] = [
                    'titulo' => $titulo,
                    'ancora' => $ancora,
                ];
            }
        }
        if (!$capitulos) {
            $capitulos[] = [
                'titulo' => 'Documento',
                'ancora' => 'cap-1',
            ];
        }
        $root = $dom->getElementById('gs-livro-root');
        $novo = '';
        if ($root) {
            foreach ($root->childNodes as $filho) {
                $novo .= $dom->saveHTML($filho);
            }
        } else {
            $novo = $html;
        }
        return [$novo, $capitulos];
    }

    /** Namespaces do ODF usados pelo leitor de content.xml. */
    private const ODT_NS = [
        'office' => 'urn:oasis:names:tc:opendocument:xmlns:office:1.0',
        'text' => 'urn:oasis:names:tc:opendocument:xmlns:text:1.0',
        'style' => 'urn:oasis:names:tc:opendocument:xmlns:style:1.0',
        'fo' => 'urn:oasis:names:tc:opendocument:xmlns:xsl-fo-compatible:1.0',
        'draw' => 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0',
        'xlink' => 'http://www.w3.org/1999/xlink',
        'svg' => 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0',
        'table' => 'urn:oasis:names:tc:opendocument:xmlns:table:1.0',
    ];

    /**
     * Fallback: lê content.xml do ODT e monta HTML preservando a formatação.
     *
     * O LibreOffice não está disponível em todas as instalações; sem ele o texto
     * puro perderia alinhamento, fontes, listas e numeração. Este leitor cobre os
     * estilos mais usados do Writer (parágrafo, texto e listas) e mantém a
     * visualização fiel ao documento importado.
     *
     * @param string $caminhoodt
     * @return string
     */
    private static function html_fallback_do_odt(string $caminhoodt): string {
        $zip = new \ZipArchive();
        if ($zip->open($caminhoodt) !== true) {
            return '<p>(Não foi possível ler o documento.)</p>';
        }
        $stream = $zip->getStream('content.xml');
        if (!$stream) {
            $zip->close();
            return '<p>(Documento sem conteúdo legível.)</p>';
        }
        $xml = stream_get_contents($stream, self::MAXXMLBYTES + 1);
        fclose($stream);
        if ($xml === false || $xml === '') {
            $zip->close();
            return '<p>(Documento sem conteúdo legível.)</p>';
        }
        if (strlen($xml) > self::MAXXMLBYTES) {
            $zip->close();
            return '<p>(Documento grande demais para visualização.)</p>';
        }
        $dom = new \DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadXML($xml);
        libxml_clear_errors();
        $xpath = self::odt_xpath($dom);

        $ctx = [
            'fontes' => self::odt_fontes($xpath),
            'listas' => self::odt_listas($xpath),
            'estilos' => [],
            'cache' => [],
            'zip' => $zip,
            'limiteimagem' => 4 * 1024 * 1024,
            'limitetotal' => 20 * 1024 * 1024,
            'totalimagens' => 0,
        ];
        $ctx['estilos'] = self::odt_estilos($xpath, $ctx['fontes']);

        $corpo = $xpath->query('//office:body/office:text')->item(0);
        if (!$corpo) {
            $corpo = $xpath->query('//office:text')->item(0);
        }
        $html = $corpo ? self::odt_renderizar_filhos($corpo, $ctx) : '';
        $zip->close();

        if (trim(strip_tags($html)) === '' && !str_contains($html, '<img')) {
            return '<p>(Documento sem parágrafos legíveis.)</p>';
        }
        return '<div class="gs-livro-html">' . $html . '</div>';
    }

    /**
     * Cria o XPath com os namespaces do ODF registrados.
     *
     * @param \DOMDocument $dom
     * @return \DOMXPath
     */
    private static function odt_xpath(\DOMDocument $dom): \DOMXPath {
        $xpath = new \DOMXPath($dom);
        foreach (self::ODT_NS as $prefixo => $uri) {
            $xpath->registerNamespace($prefixo, $uri);
        }
        return $xpath;
    }

    /**
     * Lê um atributo namespaced de um elemento ODT.
     *
     * @param \DOMElement $no
     * @param string $prefixo
     * @param string $nome
     * @return string
     */
    private static function odt_atributo(\DOMElement $no, string $prefixo, string $nome): string {
        $uri = self::ODT_NS[$prefixo] ?? '';
        return $uri === '' ? '' : trim((string) $no->getAttributeNS($uri, $nome));
    }

    /**
     * Lê os nomes de fonte declarados no documento.
     *
     * @param \DOMXPath $xpath
     * @return array<string,string>
     */
    private static function odt_fontes(\DOMXPath $xpath): array {
        $fontes = [];
        $nos = $xpath->query('//style:font-face');
        if (!$nos) {
            return $fontes;
        }
        foreach ($nos as $no) {
            if (!($no instanceof \DOMElement)) {
                continue;
            }
            $nome = self::odt_atributo($no, 'style', 'name');
            if ($nome === '') {
                continue;
            }
            $familia = self::odt_atributo($no, 'svg', 'font-family');
            $fontes[$nome] = $familia !== '' ? $familia : $nome;
        }
        return $fontes;
    }

    /**
     * Lê os estilos de parágrafo e de texto, incluindo a herança de pai.
     *
     * @param \DOMXPath $xpath
     * @param array<string,string> $fontes
     * @return array<string,array{parent:string,props:array<string,string>}>
     */
    private static function odt_estilos(\DOMXPath $xpath, array $fontes): array {
        $estilos = [];
        $nos = $xpath->query('//style:style');
        if (!$nos) {
            return $estilos;
        }
        foreach ($nos as $no) {
            if (!($no instanceof \DOMElement)) {
                continue;
            }
            $nome = self::odt_atributo($no, 'style', 'name');
            if ($nome === '') {
                continue;
            }
            $estilos[$nome] = [
                'parent' => self::odt_atributo($no, 'style', 'parent-style-name'),
                'props' => self::odt_propriedades_do_estilo($no, $fontes),
            ];
        }
        return $estilos;
    }

    /**
     * Extrai as propriedades visuais de um style:style.
     *
     * @param \DOMElement $no
     * @param array<string,string> $fontes
     * @return array<string,string>
     */
    private static function odt_propriedades_do_estilo(\DOMElement $no, array $fontes): array {
        $props = [];
        $xpath = self::odt_xpath($no->ownerDocument);

        $texto = $xpath->query('.//style:text-properties', $no)->item(0);
        if ($texto instanceof \DOMElement) {
            $fontname = self::odt_atributo($texto, 'style', 'font-name');
            if ($fontname !== '') {
                $props['font-family'] = $fontes[$fontname] ?? $fontname;
            }
            $fontfamily = self::odt_atributo($texto, 'fo', 'font-family');
            if ($fontfamily !== '') {
                $props['font-family'] = $fontfamily;
            }
            $props['font-size'] = self::odt_atributo($texto, 'fo', 'font-size');
            $props['font-weight'] = self::odt_atributo($texto, 'fo', 'font-weight');
            $props['font-style'] = self::odt_atributo($texto, 'fo', 'font-style');
            $props['color'] = self::odt_atributo($texto, 'fo', 'color');
            $props['background-color'] = self::odt_atributo($texto, 'fo', 'background-color');
            $props['text-transform'] = self::odt_atributo($texto, 'fo', 'text-transform');
            $props['font-variant'] = self::odt_atributo($texto, 'style', 'font-variant');
            $underline = self::odt_atributo($texto, 'style', 'text-underline-style');
            if ($underline !== '' && $underline !== 'none') {
                $props['underline'] = '1';
            }
            $strike = self::odt_atributo($texto, 'style', 'text-line-through-style');
            if ($strike !== '' && $strike !== 'none') {
                $props['line-through'] = '1';
            }
        }

        $paragrafo = $xpath->query('.//style:paragraph-properties', $no)->item(0);
        if ($paragrafo instanceof \DOMElement) {
            $props['text-align'] = self::odt_atributo($paragrafo, 'fo', 'text-align');
            $props['margin-left'] = self::odt_atributo($paragrafo, 'fo', 'margin-left');
            $props['text-indent'] = self::odt_atributo($paragrafo, 'fo', 'text-indent');
            $props['line-height'] = self::odt_atributo($paragrafo, 'fo', 'line-height');
            $props['margin-top'] = self::odt_atributo($paragrafo, 'fo', 'margin-top');
            $props['margin-bottom'] = self::odt_atributo($paragrafo, 'fo', 'margin-bottom');
        }

        return array_filter($props, static fn(string $valor): bool => $valor !== '');
    }

    /**
     * Lê os estilos de lista e os níveis de numeração/marcador.
     *
     * @param \DOMXPath $xpath
     * @return array<string,array<int,array<string,mixed>>>
     */
    private static function odt_listas(\DOMXPath $xpath): array {
        $listas = [];
        $nos = $xpath->query('//text:list-style');
        if (!$nos) {
            return $listas;
        }
        foreach ($nos as $no) {
            if (!($no instanceof \DOMElement)) {
                continue;
            }
            $nome = self::odt_atributo($no, 'style', 'name');
            if ($nome === '') {
                continue;
            }
            $niveis = [];
            foreach ($no->childNodes as $filho) {
                if (!($filho instanceof \DOMElement)) {
                    continue;
                }
                if (!in_array($filho->localName, ['list-level-style-number', 'list-level-style-bullet'], true)) {
                    continue;
                }
                $nivel = (int) self::odt_atributo($filho, 'text', 'level');
                if ($nivel < 1) {
                    $nivel = 1;
                }
                $niveis[$nivel] = [
                    'tipo' => $filho->localName === 'list-level-style-number' ? 'number' : 'bullet',
                    'format' => self::odt_atributo($filho, 'style', 'num-format'),
                    'suffix' => self::odt_atributo($filho, 'style', 'num-suffix'),
                    'prefix' => self::odt_atributo($filho, 'style', 'num-prefix'),
                    'start' => (int) self::odt_atributo($filho, 'text', 'start-value'),
                    'bullet' => self::odt_atributo($filho, 'text', 'bullet-char'),
                ];
            }
            $listas[$nome] = $niveis;
        }
        return $listas;
    }

    /**
     * Renderiza os filhos de um nó do ODT.
     *
     * @param \DOMNode $no
     * @param array<string,mixed> $ctx
     * @param int $nivellista
     * @return string
     */
    private static function odt_renderizar_filhos(\DOMNode $no, array &$ctx, int $nivellista = 0): string {
        $html = '';
        foreach ($no->childNodes as $filho) {
            $html .= self::odt_renderizar_no($filho, $ctx, $nivellista);
        }
        return $html;
    }

    /**
     * Renderiza um nó do ODT.
     *
     * @param \DOMNode $no
     * @param array<string,mixed> $ctx
     * @param int $nivellista
     * @return string
     */
    private static function odt_renderizar_no(\DOMNode $no, array &$ctx, int $nivellista = 0): string {
        if ($no instanceof \DOMText) {
            $texto = preg_replace('/\s+/u', ' ', (string) $no->nodeValue) ?? (string) $no->nodeValue;
            return s($texto);
        }
        if (!($no instanceof \DOMElement)) {
            return '';
        }

        switch ($no->localName) {
            case 'p':
            case 'h':
                return self::odt_renderizar_paragrafo($no, $ctx);
            case 'span':
                $props = self::odt_propriedades_do_no($no, $ctx);
                $css = self::odt_css($props, true);
                $conteudo = self::odt_renderizar_filhos($no, $ctx, $nivellista);
                return $css === '' ? $conteudo : '<span' . $css . '>' . $conteudo . '</span>';
            case 'a':
                $href = self::odt_url(self::odt_atributo($no, 'xlink', 'href'));
                $conteudo = self::odt_renderizar_filhos($no, $ctx, $nivellista);
                if ($href === '') {
                    return $conteudo;
                }
                $css = self::odt_css(self::odt_propriedades_do_no($no, $ctx), true);
                return '<a href="' . s($href) . '"' . $css . ' target="_blank" rel="noopener">'
                    . $conteudo . '</a>';
            case 's':
                $quantidade = (int) self::odt_atributo($no, 'text', 'c');
                if ($quantidade < 1) {
                    $quantidade = 1;
                }
                return str_repeat('&#160;', min($quantidade, 100));
            case 'tab':
                return '<span class="gs-odt-tab">&#9;</span>';
            case 'line-break':
                return '<br>';
            case 'soft-page-break':
                return '<br>';
            case 'image':
                return self::odt_imagem($no, $ctx);
            case 'list':
                return self::odt_renderizar_lista($no, $ctx, $nivellista + 1);
            case 'bookmark':
            case 'bookmark-start':
                $nome = preg_replace('/[^A-Za-z0-9_-]/', '', self::odt_atributo($no, 'text', 'name')) ?? '';
                return $nome === '' ? '' : '<a id="odt-' . s($nome) . '"></a>';
            case 'note':
            case 'annotation':
            case 'tracked-changes':
            case 'table-of-content':
                return '';
            default:
                return self::odt_renderizar_filhos($no, $ctx, $nivellista);
        }
    }

    /**
     * Renderiza um parágrafo ou título com o estilo do ODT.
     *
     * @param \DOMElement $no
     * @param array<string,mixed> $ctx
     * @return string
     */
    private static function odt_renderizar_paragrafo(\DOMElement $no, array &$ctx): string {
        $tag = 'p';
        if ($no->localName === 'h') {
            $nivel = (int) self::odt_atributo($no, 'text', 'outline-level');
            $nivel = max(1, min(6, $nivel > 0 ? $nivel : 1));
            $tag = 'h' . $nivel;
        }

        $estilo = self::odt_atributo($no, 'text', 'style-name');
        if ($estilo === '' && isset($ctx['estilos']['Standard'])) {
            $estilo = 'Standard';
        }
        $props = $estilo === '' ? [] : self::odt_propriedades_resolvidas($estilo, $ctx);
        $css = self::odt_css($props);
        $conteudo = self::odt_renderizar_filhos($no, $ctx);
        if (
            trim(strip_tags($conteudo)) === '' && !str_contains($conteudo, '<img')
                && !str_contains($conteudo, '<br')
        ) {
            return '';
        }
        return '<' . $tag . $css . '>' . $conteudo . '</' . $tag . '>';
    }

    /**
     * Renderiza uma lista preservando o tipo e o nível de numeração.
     *
     * @param \DOMElement $lista
     * @param array<string,mixed> $ctx
     * @param int $nivelpedido
     * @return string
     */
    private static function odt_renderizar_lista(\DOMElement $lista, array &$ctx, int $nivelpedido): string {
        $estilo = self::odt_atributo($lista, 'text', 'style-name');
        $nivelattr = (int) self::odt_atributo($lista, 'text', 'level');
        $nivel = $nivelattr > 0 ? $nivelattr : max(1, $nivelpedido);
        $def = $ctx['listas'][$estilo][$nivel] ?? null;
        if ($def === null) {
            // Estilo com só o primeiro nível declarado continua legível no nível 1.
            $def = $ctx['listas'][$estilo][1] ?? null;
        }
        $ordenada = ($def['tipo'] ?? '') === 'number';
        $tag = $ordenada ? 'ol' : 'ul';
        $attrs = '';
        if ($ordenada) {
            $tipo = self::odt_tipo_lista_ordenada((string) ($def['format'] ?? '1'));
            $attrs .= ' style="list-style-type:' . $tipo . ';"';
            $inicio = (int) ($def['start'] ?? 0);
            if ($inicio > 1) {
                $attrs .= ' start="' . $inicio . '"';
            }
        } else {
            $attrs .= ' style="list-style-type:' . self::odt_tipo_lista_marcador((string) ($def['bullet'] ?? '')) . ';"';
        }

        $html = '<' . $tag . $attrs . '>';
        foreach ($lista->childNodes as $item) {
            if (
                !($item instanceof \DOMElement)
                    || !in_array($item->localName, ['list-item', 'list-header'], true)
            ) {
                continue;
            }
            $valor = (int) self::odt_atributo($item, 'text', 'start-value');
            $html .= '<li' . ($valor > 0 ? ' value="' . $valor . '"' : '') . '>';
            $html .= self::odt_renderizar_filhos($item, $ctx, $nivel);
            $html .= '</li>';
        }
        return $html . '</' . $tag . '>';
    }

    /**
     * Renderiza uma imagem embutida como data URI, respeitando os limites.
     *
     * @param \DOMElement $imagem
     * @param array<string,mixed> $ctx
     * @return string
     */
    private static function odt_imagem(\DOMElement $imagem, array &$ctx): string {
        $mimes = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
        ];
        $href = ltrim(self::odt_atributo($imagem, 'xlink', 'href'), './');
        if ($href === '') {
            return '';
        }
        $ext = strtolower(pathinfo($href, PATHINFO_EXTENSION));
        if (!isset($mimes[$ext])) {
            return '';
        }
        $bytes = $ctx['zip']->getFromName($href);
        if ($bytes === false || $bytes === '') {
            return '';
        }
        $tamanho = strlen($bytes);
        if ($tamanho > $ctx['limiteimagem'] || $ctx['totalimagens'] + $tamanho > $ctx['limitetotal']) {
            return '';
        }
        $ctx['totalimagens'] += $tamanho;
        return '<img class="gs-odt-imagem" src="data:' . $mimes[$ext] . ';base64,'
            . base64_encode($bytes) . '" alt="Imagem do documento">';
    }

    /**
     * Resolve um estilo e seus pais.
     *
     * @param string $nome
     * @param array<string,mixed> $ctx
     * @return array<string,string>
     */
    private static function odt_propriedades_resolvidas(string $nome, array &$ctx): array {
        if ($nome === '') {
            return [];
        }
        if (array_key_exists($nome, $ctx['cache'])) {
            return $ctx['cache'][$nome];
        }
        if (!isset($ctx['estilos'][$nome])) {
            $ctx['cache'][$nome] = [];
            return [];
        }
        // Sentinel para não entrar em laço se o documento declarar um ciclo.
        $ctx['cache'][$nome] = [];
        $estilo = $ctx['estilos'][$nome];
        $pai = self::odt_propriedades_resolvidas((string) $estilo['parent'], $ctx);
        $ctx['cache'][$nome] = array_merge($pai, $estilo['props']);
        return $ctx['cache'][$nome];
    }

    /**
     * Propriedades de texto do nó (span/link).
     *
     * @param \DOMElement $no
     * @param array<string,mixed> $ctx
     * @return array<string,string>
     */
    private static function odt_propriedades_do_no(\DOMElement $no, array &$ctx): array {
        $estilo = self::odt_atributo($no, 'text', 'style-name');
        return $estilo === '' ? [] : self::odt_propriedades_resolvidas($estilo, $ctx);
    }

    /**
     * Converte propriedades em um atributo style seguro.
     *
     * @param array<string,string> $props
     * @param bool $somentetexto
     * @return string
     */
    private static function odt_css(array $props, bool $somentetexto = false): string {
        $ordem = $somentetexto
            ? ['font-family', 'font-size', 'font-weight', 'font-style', 'color', 'background-color', 'text-transform', 'font-variant']
            : ['font-family', 'font-size', 'font-weight', 'font-style', 'color', 'background-color', 'text-align',
                'text-transform', 'font-variant', 'margin-left', 'text-indent', 'line-height', 'margin-top', 'margin-bottom'];
        $partes = [];
        foreach ($ordem as $propriedade) {
            if (!isset($props[$propriedade])) {
                continue;
            }
            $css = self::odt_css_propriedade($propriedade, (string) $props[$propriedade]);
            if ($css !== '') {
                $partes[] = $css;
            }
        }
        $decoracao = [];
        if (!empty($props['underline'])) {
            $decoracao[] = 'underline';
        }
        if (!empty($props['line-through'])) {
            $decoracao[] = 'line-through';
        }
        if ($decoracao) {
            $partes[] = 'text-decoration:' . implode(' ', $decoracao);
        }
        return $partes ? ' style="' . s(implode(';', $partes)) . '"' : '';
    }

    /**
     * Valida uma propriedade CSS antes de gravá-la no HTML.
     *
     * @param string $propriedade
     * @param string $valor
     * @return string
     */
    private static function odt_css_propriedade(string $propriedade, string $valor): string {
        $valor = trim($valor);
        if ($valor === '') {
            return '';
        }
        switch ($propriedade) {
            case 'font-family':
                $valor = preg_replace('/[^\p{L}\p{N}\s,\-]/u', '', $valor) ?? '';
                $valor = trim(preg_replace('/\s+/u', ' ', $valor) ?? $valor);
                return $valor === '' ? '' : 'font-family:' . $valor;
            case 'color':
            case 'background-color':
                if (
                    preg_match('/^#[0-9a-f]{3,8}$/i', $valor)
                        || preg_match('/^rgba?\([0-9.,%\s]+\)$/i', $valor)
                        || preg_match('/^[a-z]+$/i', $valor)
                ) {
                    return $propriedade . ':' . $valor;
                }
                return '';
            case 'font-weight':
                return preg_match('/^(normal|bold|bolder|lighter|[1-9]00)$/i', $valor)
                    ? 'font-weight:' . $valor : '';
            case 'font-style':
                return preg_match('/^(normal|italic|oblique)$/i', $valor) ? 'font-style:' . $valor : '';
            case 'text-align':
                $mapa = ['start' => 'left', 'end' => 'right'];
                $valor = $mapa[strtolower($valor)] ?? strtolower($valor);
                return in_array($valor, ['left', 'right', 'center', 'justify'], true)
                    ? 'text-align:' . $valor : '';
            case 'text-transform':
                return in_array(strtolower($valor), ['uppercase', 'lowercase', 'capitalize', 'none'], true)
                    ? 'text-transform:' . strtolower($valor) : '';
            case 'font-variant':
                return in_array(strtolower($valor), ['small-caps', 'normal'], true)
                    ? 'font-variant:' . strtolower($valor) : '';
            case 'font-size':
            case 'margin-left':
            case 'text-indent':
            case 'margin-top':
            case 'margin-bottom':
                return preg_match('/^-?\d+(?:\.\d+)?(?:pt|px|em|rem|%|cm|mm|in|pc|ex|ch|vw|vh)?$/i', $valor)
                    ? $propriedade . ':' . $valor : '';
            case 'line-height':
                return preg_match('/^(normal|-?\d+(?:\.\d+)?(?:pt|px|em|rem|%|cm|mm|in|pc|ex|ch|vw|vh)?)$/i', $valor)
                    ? 'line-height:' . $valor : '';
        }
        return '';
    }

    /**
     * Formato CSS de uma lista numerada do ODT.
     *
     * @param string $formato
     * @return string
     */
    private static function odt_tipo_lista_ordenada(string $formato): string {
        return match ($formato) {
            'a' => 'lower-alpha',
            'A' => 'upper-alpha',
            'i' => 'lower-roman',
            'I' => 'upper-roman',
            '01' => 'decimal-leading-zero',
            default => 'decimal',
        };
    }

    /**
     * Formato CSS de uma lista com marcador do ODT.
     *
     * @param string $marcador
     * @return string
     */
    private static function odt_tipo_lista_marcador(string $marcador): string {
        return match ($marcador) {
            '◦', '○' => 'circle',
            '▪', '■' => 'square',
            default => 'disc',
        };
    }

    /**
     * Aceita apenas URLs seguras nos links do documento.
     *
     * @param string $url
     * @return string
     */
    private static function odt_url(string $url): string {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/^(https?:|mailto:|tel:|#|\.{0,2}\/)/i', $url)) {
            return $url;
        }
        return '';
    }

    /**
     * Sanitiza HTML de visualização (remove scripts e eventos).
     *
     * @param string $html
     * @return string
     */
    private static function sanitizar_html_visualizacao(string $html): string {
        // O HTML do LibreOffice embute as imagens como data URI. O HTMLPurifier do
        // Moodle remove `data:` por segurança, então as imagens são trocadas por
        // placeholders https durante a purificação e restauradas depois. O resto
        // do documento (scripts, handlers, links perigosos) passa pelo purificador.
        $imagens = [];
        $html = preg_replace_callback(
            '/\bsrc\s*=\s*(["\'])(data:image\/[a-z0-9.+-]+;base64,[^"\']+)\1/iu',
            static function (array $m) use (&$imagens): string {
                $chave = 'https://gs-livro.invalid/imagem-' . count($imagens) . '.png';
                $imagens[$chave] = $m[2];
                return 'src="' . $chave . '"';
            },
            $html
        ) ?? $html;

        if (function_exists('purify_html')) {
            $html = purify_html($html, ['allowid' => true]);
        } else {
            // Reserva para ambientes sem a função do Moodle (testes isolados).
            $html = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html) ?? $html;
            $html = preg_replace('#<iframe\b[^>]*>.*?</iframe>#is', '', $html) ?? $html;
            $html = preg_replace('/\son\w+\s*=\s*(["\']).*?\1/iu', '', $html) ?? $html;
            $html = preg_replace('/\son\w+\s*=\s*[^\s>]+/iu', '', $html) ?? $html;
        }

        foreach ($imagens as $chave => $dados) {
            $html = str_replace($chave, $dados, $html);
        }
        return $html;
    }

    /**
     * URL pluginfile do ODT original (quando existir).
     *
     * @param int $livroid
     * @param string $filename
     * @return string
     */
    private static function url_arquivo(int $livroid, string $filename): string {
        if ($filename === '') {
            return '';
        }
        $sysctx = \context_system::instance();
        $url = \moodle_url::make_pluginfile_url(
            $sysctx->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $livroid,
            '/',
            $filename
        );
        return $url->out(false);
    }

    /**
     * Tipos de relação: chave interna => chave usada pela tela/API.
     *
     * @return array<string, string>
     */
    public static function tipos_relacao(): array {
        return [
            self::RELACAO_CONTEUDO => 'conteudos',
            self::RELACAO_UNIDADE => 'unidades',
            self::RELACAO_EMENTA => 'ementas',
            self::RELACAO_AVALIACAO => 'avaliacoes',
        ];
    }

    /**
     * Tabela de destino de cada tipo de relação.
     *
     * @param string $tipo
     * @return string
     */
    private static function tabela_relacao(string $tipo): string {
        switch ($tipo) {
            case self::RELACAO_CONTEUDO:
                return self::TABELA_CONTEUDO;
            case self::RELACAO_UNIDADE:
                return unidades::TABELA_UNIDADE;
            case self::RELACAO_EMENTA:
                return unidades::TABELA_EMENTA;
            case self::RELACAO_AVALIACAO:
                return curriculos::TABELA_AVALIACAO;
        }
        throw new \moodle_exception('erro_tipo_invalido', 'local_gestaoacademica');
    }

    /**
     * Normaliza o tipo gravado; linhas antigas sem o campo são de conteúdo.
     *
     * @param string $tipo
     * @return string
     */
    private static function normalizar_tipo_relacao(string $tipo): string {
        return isset(self::tipos_relacao()[$tipo]) ? $tipo : self::RELACAO_CONTEUDO;
    }

    /**
     * Id da relação, lendo a coluna antiga quando a nova ainda está zerada.
     *
     * @param \stdClass $relacao
     * @return int
     */
    private static function id_da_relacao(\stdClass $relacao): int {
        $id = (int) ($relacao->relacaoid ?? 0);
        if ($id <= 0) {
            $id = (int) ($relacao->conteudoid ?? 0);
        }
        return $id;
    }

    /**
     * Títulos dos itens relacionados, por id.
     *
     * @param string $tipo
     * @param int[] $ids
     * @return array<int, array{id:int,title:string,sigla?:string}>
     */
    private static function titulos_das_relacoes(string $tipo, array $ids): array {
        global $DB;
        if (!$ids) {
            return [];
        }
        $campos = 'id, title';
        if ($tipo === self::RELACAO_UNIDADE || $tipo === self::RELACAO_AVALIACAO) {
            $campos .= ', sigla';
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'rel');
        $saida = [];
        foreach ($DB->get_records_select(self::tabela_relacao($tipo), "id $insql", $params, 'title ASC, id ASC', $campos) as $reg) {
            $item = [
                'id' => (int) $reg->id,
                'title' => (string) $reg->title,
            ];
            if (isset($reg->sigla) && (string) $reg->sigla !== '') {
                $item['sigla'] = (string) $reg->sigla;
            }
            $saida[(int) $reg->id] = $item;
        }
        return $saida;
    }

    /**
     * Normaliza as listas recebidas da tela/API.
     *
     * @param array $relacoes
     * @return array<string, int[]>
     */
    private static function normalizar_relacoes(array $relacoes): array {
        if (array_is_list($relacoes)) {
            $relacoes = ['conteudos' => $relacoes];
        }
        $saida = [];
        foreach (self::tipos_relacao() as $tipo => $chave) {
            $ids = $relacoes[$chave] ?? $relacoes[$tipo . 'ids'] ?? [];
            $saida[$tipo] = comum::ids_array($ids);
        }
        return $saida;
    }

    /**
     * Formata resumo (sem HTML).
     *
     * @param \stdClass $reg
     * @return array
     */
    private static function formatar_resumo(\stdClass $reg): array {
        global $DB;
        $livroid = (int) $reg->id;
        $qtdcap = (int) $DB->count_records(self::TABELA_CAPITULO, ['livroid' => $livroid]);
        return [
            'id' => $livroid,
            'title' => (string) $reg->title,
            'nome' => (string) $reg->nome,
            'filename' => (string) ($reg->filename ?? ''),
            'filesize' => (int) ($reg->filesize ?? 0),
            'userid' => (int) $reg->userid,
            'usermodified' => (int) $reg->usermodified,
            'timecreated' => (int) $reg->timecreated,
            'timemodified' => (int) $reg->timemodified,
            'capitulos' => $qtdcap,
        ];
    }
}
