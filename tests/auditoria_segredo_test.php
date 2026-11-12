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

namespace local_gestaoacademica;

use local_gestaoacademica\local\auditoria;

/**
 * Testes da resolução e da geração da chave HMAC da auditoria (AGENTS.md §10).
 *
 * A chave é resolvida nesta ordem: `config.php` → `config_plugins` → geração
 * automática, e só gera sem histórico HMAC. A geração roda sob lock; aqui ela é
 * exercitada pela chave resultante, porque o lock em si é do Moodle.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_gestaoacademica\local\auditoria
 */
final class auditoria_segredo_test extends \advanced_testcase {
    /**
     * O segredo fica em cache na requisição; o teste precisa limpar entre cenários.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetar_cache();
    }

    /**
     * Isola o cenário: desfaz as alterações no fim e parte de instalação sem chave.
     *
     * A limpeza é explícita porque outra suíte pode ter gravado a chave sem
     * restaurar o estado, e o teste não pode depender da ordem de execução.
     */
    private function preparar(): void {
        global $CFG;

        $this->resetAfterTest();
        unset($CFG->local_gestaoacademica_auditoria_secret);
        unset_config('auditoria_secret', 'local_gestaoacademica');
        $this->resetar_cache();
    }

    /**
     * Limpa o cache estático da chave resolvida.
     */
    private function resetar_cache(): void {
        $propriedade = new \ReflectionProperty(auditoria::class, 'segredo');
        $propriedade->setAccessible(true);
        $propriedade->setValue(null, null);
    }

    /**
     * Resolve a chave pela rotina privada do serviço.
     *
     * @return string
     */
    private function resolver_chave(): string {
        $this->resetar_cache();
        $metodo = new \ReflectionMethod(auditoria::class, 'segredo');
        $metodo->setAccessible(true);
        return $metodo->invoke(null);
    }

    /**
     * Sem chave configurada, a primeira resolução gera 256 bits e persiste.
     */
    public function test_instalacao_nova_gera_e_persiste_chave(): void {
        $this->preparar();

        $this->assertFalse(get_config('local_gestaoacademica', 'auditoria_secret'));

        $chave = $this->resolver_chave();

        $this->assertSame(64, strlen($chave));
        $this->assertSame(1, preg_match('/^[0-9a-f]{64}$/', $chave), 'A chave precisa ser hexadecimal');
        $this->assertSame($chave, get_config('local_gestaoacademica', 'auditoria_secret'));
    }

    /**
     * A chave gravada é reutilizada: não há geração em cima do histórico.
     */
    public function test_chave_persistida_e_reutilizada(): void {
        $this->preparar();

        $primeira = $this->resolver_chave();
        $segunda = $this->resolver_chave();

        $this->assertSame($primeira, $segunda);
        $this->assertSame(1, $this->contar_chaves_gravadas());
    }

    /**
     * A chave do `config.php` continua tendo precedência sobre a persistida.
     */
    public function test_config_php_tem_precedencia(): void {
        global $CFG;
        $this->preparar();

        $persistida = $this->resolver_chave();
        $externa = str_repeat('a', 64);
        $CFG->local_gestaoacademica_auditoria_secret = $externa;

        try {
            $this->assertSame($externa, $this->resolver_chave());
            $this->assertSame(
                $persistida,
                get_config('local_gestaoacademica', 'auditoria_secret'),
                'A chave persistida não deve ser trocada por causa da chave externa'
            );
        } finally {
            unset($CFG->local_gestaoacademica_auditoria_secret);
        }
    }

    /**
     * Chave externa com menos de 256 bits é ignorada, como antes.
     */
    public function test_chave_curta_do_config_php_e_ignorada(): void {
        global $CFG;
        $this->preparar();

        $persistida = $this->resolver_chave();
        $CFG->local_gestaoacademica_auditoria_secret = str_repeat('b', 63);

        try {
            $this->assertSame($persistida, $this->resolver_chave());
        } finally {
            unset($CFG->local_gestaoacademica_auditoria_secret);
        }
    }

    /**
     * Com histórico HMAC e sem chave, não gera outra: o histórico ficaria
     * inconferível e a resposta é falhar em vez de gravar com outro segredo.
     */
    public function test_sem_chave_com_historico_hmac_nao_gera(): void {
        $this->preparar();

        $this->inserir_registro_hmac();

        $this->assertSame('', $this->resolver_chave());
        $this->assertFalse(get_config('local_gestaoacademica', 'auditoria_secret'));
        $this->assertSame(0, $this->contar_chaves_gravadas());

        $this->expectException(\moodle_exception::class);
        auditoria::chave_checkpoint();
    }

    /**
     * A assinatura dos checkpoints usa a mesma chave gerada.
     */
    public function test_chave_checkpoint_usa_a_chave_persistida(): void {
        $this->preparar();

        $chave = $this->resolver_chave();

        $this->assertSame($chave, auditoria::chave_checkpoint());
    }

    /**
     * O hash da versão 4 é um HMAC da chave persistida sobre o envelope canônico.
     */
    public function test_hash_autentica_com_a_chave_persistida(): void {
        $this->preparar();

        $chave = $this->resolver_chave();

        $campos = [
            'hashanterior' => str_repeat('0', 64),
            'userid' => '2',
            'action' => 'salvar',
            'entity' => 'grupo',
            'itemid' => '7',
            'timecreated' => '1760000000',
            'description' => 'Cadastro gravado',
            'dados' => '{"id":7}',
        ];

        $envelope = ['versao' => auditoria::VERSAO_HMAC_ATUAL] + $campos;

        $canonico = new \ReflectionMethod(auditoria::class, 'json_canonico');
        $canonico->setAccessible(true);
        $hash = new \ReflectionMethod(auditoria::class, 'hash');
        $hash->setAccessible(true);

        $esperado = hash_hmac('sha256', $canonico->invoke(null, $envelope), $chave);
        $this->assertSame($esperado, $hash->invoke(null, $campos, auditoria::VERSAO_HMAC_ATUAL));
    }

    /**
     * Quantas linhas de `auditoria_secret` existem em `config_plugins`.
     *
     * `set_config()` atualiza a mesma linha; mais de uma indicaria gravação
     * concorrente fora do lock.
     *
     * @return int
     */
    private function contar_chaves_gravadas(): int {
        global $DB;

        return $DB->count_records('config_plugins', [
            'plugin' => 'local_gestaoacademica',
            'name' => 'auditoria_secret',
        ]);
    }

    /**
     * Cria uma linha no formato HMAC antigo, sem a chave correspondente.
     */
    private function inserir_registro_hmac(): void {
        global $DB;

        $DB->insert_record(auditoria::TABELA, (object) [
            'action' => 'salvar',
            'entity' => 'grupo',
            'itemid' => 1,
            'description' => 'Registro anterior sem chave disponível',
            'dados' => '{}',
            'userid' => 0,
            'timecreated' => time(),
            'versao' => auditoria::VERSAO_HMAC,
            'hash' => str_repeat('c', 64),
            'hashanterior' => str_repeat('0', 64),
        ]);
    }
}
