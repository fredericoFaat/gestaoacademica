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

namespace local_gestaoacademica\local;

/**
 * Publica checkpoints assinados em um destino externo append-only (GA-09).
 *
 * O destino implementa GET /v1/head e POST /v1/events conforme auditoria.md.
 * O cursor é mantido no destino, não no banco Moodle: apagar ou truncar a tabela
 * local não pode apagar a última âncora já recebida.
 *
 * @package    local_gestaoacademica
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class auditoria_destino {
    /** Hash do elo inicial da cadeia. */
    private const HASH_INICIAL = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Confere a âncora remota e publica os próximos registros, em ordem.
     *
     * @param int $limite máximo de eventos por execução
     * @return array{configurado: bool, publicados: int, auditid: int, hash: string}
     */
    public static function publicar_pendentes(int $limite = 100): array {
        global $DB;

        [$endpoint, $token] = self::configuracao();
        $segredo = auditoria::chave_checkpoint();

        $cabeca = self::solicitar($endpoint . '/v1/head', $token);
        self::validar_cabeca($cabeca, $segredo);
        $auditid = (int) $cabeca['auditid'];
        $hash = (string) $cabeca['hash'];

        if ($auditid === 0) {
            if ($hash !== self::HASH_INICIAL || (int) $cabeca['timecreated'] !== 0) {
                throw new \moodle_exception('erro_auditoria_destino_divergente', 'local_gestaoacademica');
            }
        } else {
            $localancora = $DB->get_record(auditoria::TABELA, ['id' => $auditid], 'id, hash, timecreated');
            if (
                !$localancora || !hash_equals((string) $localancora->hash, $hash)
                    || (int) $localancora->timecreated !== (int) $cabeca['timecreated']
            ) {
                throw new \moodle_exception('erro_auditoria_destino_divergente', 'local_gestaoacademica');
            }
        }

        $ultimolocal = $DB->get_record_sql('SELECT id, hash FROM {' . auditoria::TABELA . '} ORDER BY id DESC', null);
        if (!$ultimolocal) {
            $ultimolocal = (object) ['id' => 0, 'hash' => self::HASH_INICIAL];
        }
        if ((int) $ultimolocal->id < $auditid) {
            throw new \moodle_exception('erro_auditoria_destino_divergente', 'local_gestaoacademica');
        }

        $registros = $DB->get_records_select(
            auditoria::TABELA,
            'id > :auditid',
            ['auditid' => $auditid],
            'id ASC',
            '*',
            0,
            max(1, min(1000, $limite))
        );
        $publicados = 0;
        foreach ($registros as $registro) {
            if (!auditoria::validar_registro($registro, $hash)) {
                throw new \moodle_exception('erro_auditoria_destino_divergente', 'local_gestaoacademica');
            }
            $evento = [
                'plugin' => 'local_gestaoacademica',
                'auditid' => (int) $registro->id,
                'version' => (int) $registro->versao,
                'hashprevious' => (string) $registro->hashanterior,
                'hash' => (string) $registro->hash,
                'timecreated' => (int) $registro->timecreated,
            ];
            $evento['signature'] = hash_hmac('sha256', self::json_canonico($evento), $segredo);
            $resposta = self::solicitar($endpoint . '/v1/events', $token, $evento);
            self::validar_cabeca($resposta, $segredo);
            if (
                (int) $resposta['auditid'] !== (int) $registro->id
                    || !hash_equals((string) $registro->hash, (string) $resposta['hash'])
                    || (int) $resposta['timecreated'] !== (int) $registro->timecreated
            ) {
                throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
            }
            $auditid = (int) $registro->id;
            $hash = (string) $registro->hash;
            $publicados++;
        }

        return [
            'configurado' => true,
            'publicados' => $publicados,
            'auditid' => $auditid,
            'hash' => $hash,
        ];
    }

    /**
     * Lê e valida a configuração de transporte externa.
     *
     * @return array{0: string, 1: string}
     */
    private static function configuracao(): array {
        global $CFG;

        $endpoint = rtrim((string) ($CFG->local_gestaoacademica_auditoria_endpoint ?? ''), '/');
        $token = (string) ($CFG->local_gestaoacademica_auditoria_token ?? '');
        if (
            $endpoint === '' || $token === '' || preg_match('/[\r\n]/', $token)
                || !preg_match('/\Ahttps:\/\//i', $endpoint)
        ) {
            throw new \moodle_exception('erro_auditoria_destino_config', 'local_gestaoacademica');
        }
        return [$endpoint, $token];
    }

    /**
     * Faz uma chamada HTTPS com verificação de certificado e sem redirecionamentos.
     *
     * @param string $url
     * @param string $token
     * @param array|null $payload null para GET, array para POST
     * @return array
     */
    private static function solicitar(string $url, string $token, ?array $payload = null): array {
        $handle = curl_init($url);
        if ($handle === false) {
            throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
        }
        $opcoes = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Authorization: Bearer ' . $token,
                'Content-Type: application/json',
            ],
        ];
        if ($payload !== null) {
            $opcoes[CURLOPT_POST] = true;
            $opcoes[CURLOPT_POSTFIELDS] = self::json_canonico($payload);
        }
        curl_setopt_array($handle, $opcoes);
        $conteudo = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);
        if (!is_string($conteudo) || $status < 200 || $status >= 300) {
            throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
        }
        $resultado = json_decode($conteudo, true);
        if (!is_array($resultado)) {
            throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
        }
        return $resultado;
    }

    /**
     * Valida a assinatura HMAC do cursor devolvido pelo destino.
     */
    private static function validar_cabeca(array $cabeca, string $segredo): void {
        foreach (['auditid', 'hash', 'timecreated', 'signature'] as $campo) {
            if (!array_key_exists($campo, $cabeca)) {
                throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
            }
        }
        $campos = [
            'auditid' => (int) $cabeca['auditid'],
            'hash' => (string) $cabeca['hash'],
            'timecreated' => (int) $cabeca['timecreated'],
        ];
        $esperada = hash_hmac('sha256', self::json_canonico($campos), $segredo);
        if (!hash_equals($esperada, (string) $cabeca['signature'])) {
            throw new \moodle_exception('erro_auditoria_destino_resposta', 'local_gestaoacademica');
        }
    }

    /**
     * JSON canônico: chaves de objetos ordenadas recursivamente, listas preservadas.
     */
    private static function json_canonico(array $dados): string {
        $dados = self::ordenar_chaves($dados);
        return (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Ordena recursivamente as chaves dos objetos (listas mantêm a ordem).
     *
     * @param mixed $valor valor a canonizar
     * @return mixed
     */
    private static function ordenar_chaves($valor) {
        if (!is_array($valor)) {
            return $valor;
        }
        if (!array_is_list($valor)) {
            ksort($valor, SORT_STRING);
        }
        foreach ($valor as $chave => $item) {
            $valor[$chave] = self::ordenar_chaves($item);
        }
        return $valor;
    }
}
