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
 * É um cadastro simples — Título (o código), sigla e o **passo a passo** em
 * HTML — usado pela Gestão; a etapa não pede Nome nem Descrição. O passo a passo passa por uma **allow-list** de
 * tags e atributos antes de ser gravado (`sanitizar_passos()`), e a mesma lista
 * é aplicada na prévia da tela (`frontend/src/gestao/htmlSeguro.ts`): o que se vê
 * é o que fica gravado, e conteúdo executável nunca chega ao banco.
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

    /** Tags aceitas no passo a passo: formatação de texto, listas e links. */
    private const TAGS_PERMITIDAS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ol', 'ul', 'li',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'a', 'hr', 'span',
    ];

    /** Tags descartadas com o conteúdo: não há nada delas para manter com segurança. */
    private const TAGS_DESCARTADAS = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet',
        'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'option', 'link',
        'meta', 'base', 'template', 'audio', 'video', 'source', 'canvas', 'noscript',
    ];

    /** Atributos aceitos por tag (as demais ficam de fora, inclusive eventos `on*`). */
    private const ATRIBUTOS_PERMITIDOS = ['a' => ['href', 'title']];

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
     * O passo a passo vai na listagem porque o Editar abre o formulário com o
     * registro completo (a lista é a única origem da edição).
     *
     * @return array
     */
    public static function listar(): array {
        global $DB;
        $saida = [];
        foreach ($DB->get_records(self::TABELA, null, 'name ASC, id ASC') as $registro) {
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
     * A etapa não pede **Nome** nem **Descrição** (§6): o Título é o rótulo, o
     * nome nasce com o código e o que já estava gravado é preservado na edição.
     *
     * @param array $dados id, code, sigla, description, passos
     * @param int $userid
     * @return int
     */
    public static function salvar(array $dados, int $userid): int {
        global $DB;
        $id = (int) ($dados['id'] ?? 0);
        $codigo = trim((string) ($dados['code'] ?? ''));
        if ($codigo === '') {
            $codigo = $id > 0
                ? (string) $DB->get_field(self::TABELA, 'code', ['id' => $id], MUST_EXIST)
                : self::proximo_codigo();
        }
        $dados['code'] = $codigo;
        // A descrição saiu do formulário: na edição, o envio sem o campo preserva o
        // texto gravado (a importação CSV continua podendo trazê-lo).
        if (trim((string) ($dados['description'] ?? '')) === '' && $id > 0) {
            $dados['description'] = (string) $DB->get_field(self::TABELA, 'description', ['id' => $id], IGNORE_MISSING);
        }
        // O código do cliente vale também na edição (é o único cadastro com o
        // campo editável, a pedido da gestão); o prefixo vazio diz ao comum para
        // não sobrescrever o código informado.
        return comum::salvar_cadastro(self::TABELA, $dados, $userid, '', [
            'sigla' => true,
            'nome_do_codigo' => true,
            'codigo_do_cliente_na_edicao' => true,
            'extras' => ['passos' => self::sanitizar_passos((string) ($dados['passos'] ?? ''))],
        ]);
    }

    /**
     * Filtra o passo a passo em HTML pela lista de tags e atributos aceitos.
     *
     * O texto é de autoria da gestão e aparece renderizado na prévia e no
     * detalhe; a filtragem é o que garante que ele não carregue script, evento ou
     * link `javascript:`. Tags desconhecidas são desembrulhadas (o conteúdo fica);
     * as perigosas saem inteiras. A mesma lista é aplicada na tela.
     *
     * @param string $html
     * @return string HTML já filtrado (string vazia quando não sobra nada)
     */
    public static function sanitizar_passos(string $html): string {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        if (!class_exists('\\DOMDocument')) {
            // Sem a extensão DOM, nenhum markup pode ser validado: o passo a passo
            // fica só com o texto, em vez de guardar HTML sem conferência.
            return trim(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }
        $documento = new \DOMDocument('1.0', 'UTF-8');
        $anterior = libxml_use_internal_errors(true);
        // O `meta` fixa o UTF-8 (sem ele o loadHTML assume ISO-8859-1 e quebra os
        // acentos) e o `div` dá um nó único para percorrer e serializar.
        $carregou = $documento->loadHTML(
            '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">'
            . '<div id="gs-metodologia-passos">' . $html . '</div>'
        );
        libxml_clear_errors();
        libxml_use_internal_errors($anterior);
        $raiz = $carregou ? $documento->getElementsByTagName('div')->item(0) : null;
        if (!$raiz) {
            return trim(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
        }
        self::limpar_passos($raiz);
        $saida = '';
        foreach ($raiz->childNodes as $filho) {
            $saida .= $documento->saveHTML($filho);
        }
        return trim($saida);
    }

    /**
     * Percorre o fragmento removendo o que não está na allow-list.
     *
     * @param \DOMNode $pai
     */
    private static function limpar_passos(\DOMNode $pai): void {
        // Cópia da lista: os nós são movidos/removidos durante o laço.
        foreach (iterator_to_array($pai->childNodes) as $filho) {
            if ($filho instanceof \DOMComment) {
                $pai->removeChild($filho);
                continue;
            }
            if (!$filho instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($filho->nodeName);
            if (in_array($tag, self::TAGS_DESCARTADAS, true)) {
                $pai->removeChild($filho);
                continue;
            }
            self::limpar_passos($filho);
            if (!in_array($tag, self::TAGS_PERMITIDAS, true)) {
                // Tag desconhecida: mantém o conteúdo e tira só a marcação.
                while ($filho->firstChild) {
                    $pai->insertBefore($filho->firstChild, $filho);
                }
                $pai->removeChild($filho);
                continue;
            }
            $permitidos = self::ATRIBUTOS_PERMITIDOS[$tag] ?? [];
            foreach (iterator_to_array($filho->attributes) as $atributo) {
                $nome = strtolower($atributo->nodeName);
                $manter = in_array($nome, $permitidos, true)
                    && ($nome !== 'href' || self::url_segura($atributo->nodeValue));
                if (!$manter) {
                    $filho->removeAttribute($atributo->nodeName);
                }
            }
        }
    }

    /**
     * Diz se o endereço de um link pode ser mantido.
     *
     * Só http, https, mailto e caminhos internos. `javascript:`, `data:` e
     * `vbscript:` saem — inclusive disfarçados com espaços/controle no meio, que
     * o navegador ignora ao navegar.
     *
     * @param string $url
     * @return bool
     */
    private static function url_segura(string $url): bool {
        $url = trim((string) preg_replace('/[\x00-\x20]+/', '', $url));
        if ($url === '') {
            return false;
        }
        if (str_starts_with($url, '#')) {
            return true;
        }
        if (str_starts_with($url, '//')) {
            // Protocolo relativo: aponta para fora e não é âncora nem caminho.
            return false;
        }
        if (str_starts_with($url, '/')) {
            return true;
        }
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $achado)) {
            return in_array(strtolower($achado[1]), ['http', 'https', 'mailto'], true);
        }
        // Caminho relativo (pagina.html): aceito.
        return true;
    }

    /**
     * Exclui a metodologia.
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
        $DB->delete_records(self::TABELA, ['id' => $id]);
    }

    /**
     * Registro no formato que a tela consome.
     *
     * @param \stdClass $registro
     * @return array
     */
    private static function formatar(\stdClass $registro): array {
        return [
            'id' => (int) $registro->id,
            'name' => (string) $registro->name,
            'code' => (string) $registro->code,
            'sigla' => (string) ($registro->sigla ?? ''),
            'description' => (string) ($registro->description ?? ''),
            'passos' => (string) ($registro->passos ?? ''),
            'timecreated' => (int) $registro->timecreated,
            'timemodified' => (int) $registro->timemodified,
        ];
    }
}
