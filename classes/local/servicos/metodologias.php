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
 * Porta de escrita da nova metodologia didática (Metodologia_) (AGENTS.md §16).
 *
 * É um cadastro simples — Título (o código), sigla, descrição e a **imagem do
 * passo a passo** — usado pela Gestão. A imagem vive na filearea
 * `local_gestaoacademica/metodologia`, itemid = id do registro, e é servida por
 * `lib.php` com a leitura do plugin.
 *
 * O limite de 2 MB e as dimensões (mínimo 1200 × 675, máximo 3000 × 3000) são
 * o que garante leitura com clareza no drawer de detalhes, que abre com
 * `min(760px, 100vw)` por cima do drawer esquerdo: abaixo de 1200 px de largura
 * o texto do passo a passo fica borrado na largura útil do painel.
 *
 * A coluna `passos` (HTML) ficou no schema como **legado**: os registros
 * anteriores à troca continuam no banco (AGENTS.md §16, nada é descartado sem
 * arquivo histórico), mas o cadastro novo não a lê nem a grava.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @author     Frederico Augusto Almeida Tavares (fred.faat@gmail.com)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class metodologias {
    /** Tabela da metodologia didática. */
    public const TABELA = 'local_gestaoacademica_metodologia_didatica';
    /** Prefixo do código automático (Metodologia_ + 4 números crescentes). */
    public const PREFIXO = 'Metodologia_';

    /** Área de arquivos da imagem do passo a passo. */
    public const FILEAREA = 'metodologia';
    /** Limite do arquivo: 2 MB é o suficiente para uma imagem nítida em 1200–3000 px. */
    public const MAXBYTES = 2 * 1024 * 1024;
    /** Formatos aceitos (sem o ponto). */
    public const EXTENSOES = ['png', 'jpg', 'jpeg', 'webp'];
    /** Largura mínima: abaixo disso o texto do passo a passo fica ilegível no drawer. */
    public const MIN_LARGURA = 1200;
    /** Altura mínima correspondente a 16:9 na largura mínima. */
    public const MIN_ALTURA = 675;
    /** Largura máxima aceita (acima disso a imagem é reduzida pelo navegador e só pesa). */
    public const MAX_LARGURA = 3000;
    /** Altura máxima aceita. */
    public const MAX_ALTURA = 3000;

    /**
     * Próximo código automático: Metodologia_ + 4 dígitos crescentes.
     *
     * @return string
     */
    public static function proximo_codigo(): string {
        return comum::proximo_codigo(self::TABELA, self::PREFIXO);
    }

    /**
     * Metodologias cadastradas, na ordem do nome.
     *
     * A imagem (url) vai na listagem porque o Editar abre o formulário com o
     * registro completo (a lista é a única origem da edição).
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'title ASC, id ASC') as $registro) {
            $saida[] = self::formatar($registro);
        }
        return $saida;
    }

    /**
     * Detalhe somente leitura da metodologia.
     *
     * @param int $id
     * @return array
     */
    public static function detalhar(int $id): array {
        global $DB;
        if ($id <= 0) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        return self::formatar($DB->get_record(self::TABELA, ['id' => $id], '*', MUST_EXIST));
    }

    /**
     * Grava a metodologia (cadastro novo ou edição).
     *
     * O código é preenchido automaticamente com Metodologia_ + 4 números, mas o campo é
     * **editável**: o código informado é o que fica gravado, inclusive na
     * edição. Código em branco no cadastro novo cai no próximo número e, na
     * edição, mantém o já gravado.
     *
     * A etapa não pede **Nome** (§6): o Título é o rótulo, o nome nasce com o
     * código e a descrição é opcional. A **imagem** é obrigatória: no cadastro
     * novo precisa vir o rascunho (`draftitemid`) e, na edição sem rascunho, o
     * registro precisa já ter uma.
     *
     * @param array $dados id, title, sigla, description, draftitemid
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        global $CFG;

        $id = (int) ($dados['id'] ?? 0);
        $draftitemid = (int) ($dados['draftitemid'] ?? 0);
        $codigo = trim((string) ($dados['title'] ?? ''));
        if ($codigo === '') {
            $codigo = $id > 0
                ? (string) $DB->get_field(self::TABELA, 'title', ['id' => $id], MUST_EXIST)
                : self::proximo_codigo();
        }
        $dados['title'] = $codigo;

        // A imagem é o conteúdo do passo a passo: sem rascunho e sem imagem
        // gravada não há o que cadastrar. A conferência vem antes da gravação
        // para não deixar registro criado pela metade.
        if ($draftitemid <= 0 && ($id <= 0 || !self::tem_imagem($id))) {
            throw new \moodle_exception('erro_metodologia_imagem_obrigatoria', 'local_gestaoacademica');
        }
        if ($draftitemid > 0) {
            self::validar_rascunho($draftitemid, $userid);
        }

        // O código do cliente vale também na edição (é o único cadastro com o
        // campo editável, a pedido da gestão); o prefixo vazio diz ao comum para
        // não sobrescrever o código informado.
        $id = comum::salvar_cadastro(self::TABELA, $dados, $userid, '', [
            'sigla' => true,
            'nome_do_codigo' => true,
            'codigo_do_cliente_na_edicao' => true,
        ]);

        if ($draftitemid > 0) {
            require_once($CFG->libdir . '/filelib.php');
            file_save_draft_area_files(
                $draftitemid,
                \context_system::instance()->id,
                'local_gestaoacademica',
                self::FILEAREA,
                $id,
                [
                    'subdirs' => false,
                    'maxbytes' => self::MAXBYTES,
                    'maxfiles' => 1,
                ],
                '/'
            );
            // O rascunho não é reaproveitado depois da gravação: limpar aqui
            // garante que ele não fique ocupando a área do usuário.
            get_file_storage()->delete_area_files(
                \context_user::instance($userid)->id,
                'user',
                'draft',
                $draftitemid
            );
        }

        return $id;
    }

    /**
     * Confere formato, tamanho e dimensões de uma imagem do passo a passo.
     *
     * Usado no servidor de upload (feedback imediato) e de novo na gravação,
     * porque o rascunho pode ter sido criado por outro caminho.
     *
     * @param string $caminho arquivo temporário
     * @param string $nome nome original (a extensão é conferida, quando houver)
     * @return array{0:int,1:int} largura e altura
     */
    public static function validar_imagem(string $caminho, string $nome = ''): array {
        $extensao = \core_text::strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if ($nome !== '' && !in_array($extensao, self::EXTENSOES, true)) {
            throw new \moodle_exception(
                'erro_metodologia_imagem_tipo',
                'local_gestaoacademica',
                '',
                implode(', ', array_map('strtoupper', self::EXTENSOES))
            );
        }
        if (!is_readable($caminho) || filesize($caminho) > self::MAXBYTES) {
            throw new \moodle_exception(
                'erro_metodologia_imagem_tamanho',
                'local_gestaoacademica',
                '',
                self::MAXBYTES / 1048576
            );
        }
        $medidas = @getimagesize($caminho);
        if (!$medidas || empty($medidas[0]) || empty($medidas[1])) {
            throw new \moodle_exception(
                'erro_metodologia_imagem_tipo',
                'local_gestaoacademica',
                '',
                implode(', ', array_map('strtoupper', self::EXTENSOES))
            );
        }
        [$largura, $altura] = [(int) $medidas[0], (int) $medidas[1]];
        if (
            $largura < self::MIN_LARGURA || $altura < self::MIN_ALTURA
                || $largura > self::MAX_LARGURA || $altura > self::MAX_ALTURA
        ) {
            throw new \moodle_exception(
                'erro_metodologia_imagem_dimensao',
                'local_gestaoacademica',
                '',
                (object) [
                    'minl' => self::MIN_LARGURA,
                    'mina' => self::MIN_ALTURA,
                    'maxl' => self::MAX_LARGURA,
                    'maxa' => self::MAX_ALTURA,
                ]
            );
        }
        return [$largura, $altura];
    }

    /**
     * Diz se o registro já tem imagem gravada.
     *
     * @param int $id
     * @return bool
     */
    public static function tem_imagem(int $id): bool {
        if ($id <= 0) {
            return false;
        }
        $arquivos = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $id,
            'id',
            false
        );
        return count($arquivos) > 0;
    }

    /**
     * URL da imagem do passo a passo (vazia quando não há).
     *
     * @param int $id
     * @return string
     */
    public static function imagem_url(int $id): string {
        if ($id <= 0) {
            return '';
        }
        $arquivos = get_file_storage()->get_area_files(
            \context_system::instance()->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $id,
            'id DESC',
            false
        );
        $arquivo = reset($arquivos);
        if (!$arquivo) {
            return '';
        }
        return \moodle_url::make_pluginfile_url(
            \context_system::instance()->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $id,
            '/',
            $arquivo->get_filename()
        )->out(false);
    }

    /**
     * Valida a imagem do rascunho antes de qualquer gravação.
     *
     * @param int $draftitemid
     * @param int $userid
     */
    private static function validar_rascunho(int $draftitemid, int $userid): void {
        $contexto = \context_user::instance($userid);
        $arquivos = get_file_storage()->get_area_files(
            $contexto->id,
            'user',
            'draft',
            $draftitemid,
            'id DESC',
            false
        );
        $arquivo = reset($arquivos);
        if (!$arquivo) {
            throw new \moodle_exception('erro_metodologia_imagem_obrigatoria', 'local_gestaoacademica');
        }
        $temporario = $arquivo->copy_content_to_temp();
        try {
            self::validar_imagem($temporario, $arquivo->get_filename());
        } finally {
            @unlink($temporario);
        }
    }

    /**
     * Exclui a metodologia e a imagem do passo a passo.
     *
     * A metodologia não é citada por outro cadastro: excluir não tem cascata.
     *
     * @param int $id
     * @param int $userid quem excluiu
     */
    public static function excluir(int $id, int $userid): void {
        global $DB;
        if ($id <= 0 || !$DB->record_exists(self::TABELA, ['id' => $id])) {
            throw new \moodle_exception('erro_referencia_invalida', 'local_gestaoacademica');
        }
        get_file_storage()->delete_area_files(
            \context_system::instance()->id,
            'local_gestaoacademica',
            self::FILEAREA,
            $id
        );
        // A função cognitiva indica metodologias (orientação pedagógica): sem a
        // limpeza ela guardaria um id órfão.
        competencias::remover_metodologia($id);
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Registro no formato que a tela consome.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        $id = (int) $registro->id;
        $imagemurl = self::imagem_url($id);
        return [
            'id' => $id,
            'name' => (string) $registro->title,
            'title' => (string) $registro->title,
            'description' => (string) ($registro->description ?? ''),
            'sigla' => (string) ($registro->sigla ?? ''),
            'imagemurl' => $imagemurl,
            'temimagem' => $imagemurl !== '',
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
            'arquivado' => !empty($registro->arquivado),
        ];
    }
}
