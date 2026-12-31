<?php
declare(strict_types=1);

namespace Gf;

/**
 * Carimbo de tempo (RFC 3161) da auditoria. Uma vez por dia, o resumo do selo de cada corrente que mudou vai para um
 * serviço externo, que devolve a data assinada. Quem refizer a corrente não consegue um carimbo com data antiga.
 *
 * O serviço recebe só o resumo SHA-256 do selo e um número sorteado: nada sobre pessoas, espaços ou lançamentos.
 */
final class Stamp
{
    /** Endereço e raiz trocáveis em config.php: 'carimbo' => ['url' => ..., 'raiz' => caminho do certificado]. */
    private const string URL = 'http://timestamp.digicert.com';
    private const string ROOT = '/certs/digicert-trusted-root-g4.pem';
    private const int MAX_BYTES = 100_000;
    private const string OID_SHA256 = "\x60\x86\x48\x01\x65\x03\x04\x02\x01";
    private const string OID_SIGNED = "\x2a\x86\x48\x86\xf7\x0d\x01\x07\x02";
    private const string OID_TST = "\x2a\x86\x48\x86\xf7\x0d\x01\x09\x10\x01\x04";
    private const string DUE = 'h.seq > COALESCE((SELECT MAX(s.seq) FROM gf_audit_stamps s WHERE s.org_id = h.org_id), 0)
        AND NOT EXISTS (SELECT 1 FROM gf_audit_stamps s WHERE s.org_id = h.org_id AND s.at > UTC_TIMESTAMP() - INTERVAL 1 DAY)
        AND (h.stamp_tried_at IS NULL OR h.stamp_tried_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR)';

    public static function enabled(): bool
    {
        return Settings::get('carimbo') !== '0';
    }

    /** Corrente que mudou e está sem carimbo há mais de um dia. */
    public static function due(): ?int
    {
        return self::enabled() ? Db::value('SELECT h.org_id FROM gf_audit_heads h WHERE ' . self::DUE . ' ORDER BY h.org_id LIMIT 1') : null;
    }

    /** Nunca lança erro: sem resposta, tenta de novo depois de uma hora e o painel mostra o motivo. */
    public static function run(int $max): void
    {
        for ($n = 0; $n < $max && ($org = self::due()) !== null; $n++) {
            // Dois pedidos ao mesmo tempo não carimbam em dobro.
            if (Db::run('UPDATE gf_audit_heads h SET h.stamp_tried_at = UTC_TIMESTAMP() WHERE h.org_id = ? AND ' . self::DUE, [$org])->rowCount() !== 1) {
                continue;
            }
            try {
                $head = Db::one('SELECT seq, hash FROM gf_audit_heads WHERE org_id = ?', [$org]);
                [$token, $at] = self::ask(self::imprint($org, $head['seq'], $head['hash']));
                Db::run('INSERT IGNORE INTO gf_audit_stamps VALUES (?, ?, ?, ?)', [$org, $head['seq'], $at, $token]);
                Settings::set('carimbo_falha', '');
            } catch (\RuntimeException $e) {
                Settings::set('carimbo_falha', $e->getMessage());
                // O serviço é o mesmo para as outras correntes, então todas esperam.
                Db::run('UPDATE gf_audit_heads SET stamp_tried_at = UTC_TIMESTAMP()');
                return;
            }
        }
    }

    private static function imprint(int $org, int $seq, string $hash): string
    {
        return hash('sha256', "$org.$seq.$hash", true);
    }

    /** @return array{string,string} carimbo e data assinada, em UTC */
    private static function ask(string $imprint): array
    {
        // O primeiro bit fica zerado e o primeiro byte nunca é zero, como o formato pede em um número positivo.
        $nonce = chr(random_int(1, 127)) . random_bytes(15);
        $body = self::der(0x30, self::der(0x02, "\x01") . self::der(0x30, self::der(0x30, self::der(0x06, self::OID_SHA256) . self::der(0x05, '')) . self::der(0x04, $imprint))
            . self::der(0x02, $nonce) . self::der(0x01, "\xff"));
        $answer = self::send($body);
        if ($answer === '') {
            throw new \RuntimeException('O serviço não respondeu.');
        }
        $parts = self::children(self::one($answer, 0x30)[1]);
        $status = $parts[0] ?? null;
        $code = $status ? self::children($status[1])[0][1] ?? '' : '';
        // 0 é aceito e 1 é aceito com mudanças.
        if (!in_array($code, ["\x00", "\x01"], true) || !isset($parts[1])) {
            throw new \RuntimeException('O serviço recusou o pedido.');
        }
        $token = $parts[1][2];
        $info = self::info($token);
        if (!hash_equals($imprint, $info['imprint']) || $info['nonce'] !== $nonce || self::signed($token) !== 'ok') {
            throw new \RuntimeException('A resposta do serviço não é válida.');
        }
        return [$token, $info['at']];
    }

    private static function send(string $body): string
    {
        $url = (string) (Config::get('carimbo')['url'] ?? self::URL);
        $head = ['Content-Type: application/timestamp-query', 'Accept: application/timestamp-reply'];
        if (!function_exists('curl_init')) {
            return (string) @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $head), 'content' => $body,
                'timeout' => 8, 'follow_location' => 0, 'user_agent' => 'gerenciador-financeiro']]), 0, self::MAX_BYTES);
        }
        $c = curl_init($url);
        $out = '';
        curl_setopt_array($c, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $head, CURLOPT_USERAGENT => 'gerenciador-financeiro',
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => 8, CURLOPT_FOLLOWLOCATION => false, CURLOPT_FAILONERROR => true, CURLOPT_PROTOCOLS_STR => 'https,http',
            CURLOPT_WRITEFUNCTION => static function ($c, string $part) use (&$out): int {
                $out .= $part;
                return strlen($out) > self::MAX_BYTES ? 0 : strlen($part);
            },
        ]);
        return curl_exec($c) === true ? $out : '';
    }

    /**
     * Primeiro carimbo que não combina com a corrente, ou nulo. A data e o resumo saem do próprio carimbo. A assinatura
     * é conferida aqui no mais antigo e no mais novo, e nos demais na página de carimbos.
     */
    public static function mismatch(int $org): ?int
    {
        $ends = Db::one('SELECT MIN(seq) AS a, MAX(seq) AS b FROM gf_audit_stamps WHERE org_id = ?', [$org]);
        $last = 0;
        do {
            $rows = self::rows($org, 's.seq > ?', $last, 'ASC', 100);
            foreach ($rows as $r) {
                if (self::state($org, $r, in_array($r['seq'], [$ends['a'], $ends['b']], true)) === 'errado') {
                    return $r['seq'];
                }
                $last = $r['seq'];
            }
        } while (count($rows) === 100);
        return null;
    }

    /** @return list<array<string,mixed>> */
    private static function rows(int $org, string $where, int $seq, string $order, int $limit): array
    {
        return Db::all("SELECT s.seq, s.at, s.token, a.hash FROM gf_audit_stamps s LEFT JOIN gf_audit a ON a.org_id = s.org_id AND a.seq = s.seq
            WHERE s.org_id = ? AND $where ORDER BY s.seq $order LIMIT $limit", [$org, $seq]);
    }

    /** ok, vencido (a assinatura confere, mas o certificado do serviço já passou do prazo) ou errado. */
    private static function state(int $org, array $r, bool $signature): string
    {
        try {
            $info = self::info($r['token']);
            if ($r['hash'] === null || $info['at'] !== $r['at'] || !hash_equals(self::imprint($org, $r['seq'], $r['hash']), $info['imprint'])) {
                return 'errado';
            }
            return $signature ? self::signed($r['token']) : 'ok';
        } catch (\RuntimeException) {
            return 'errado';
        }
    }

    /** Do mais novo para o mais antigo, com a assinatura de cada um conferida. @return list<array{seq:int,at:string,state:string,seal:?string}> */
    public static function page(int $org, int $before, int $limit): array
    {
        return array_map(static fn (array $r): array => ['seq' => $r['seq'], 'at' => $r['at'], 'state' => self::state($org, $r, true), 'seal' => $r['hash'] === null ? null : "$org.{$r['seq']}.{$r['hash']}"],
            self::rows($org, 's.seq < ?', $before, 'DESC', $limit));
    }

    /** @return array{first:array{seq:int,at:string},last:array{seq:int,at:string}}|null */
    public static function ends(int $org): ?array
    {
        $one = static fn (string $o): ?array => Db::one("SELECT seq, at FROM gf_audit_stamps WHERE org_id = ? ORDER BY seq $o LIMIT 1", [$org]);
        $first = $one('ASC');
        return $first ? ['first' => $first, 'last' => $one('DESC')] : null;
    }

    /** O carimbo mais novo, com o selo que ele assinou. @return array{seq:int,at:string,token:string,seal:string}|null */
    public static function last(int $org): ?array
    {
        $r = self::rows($org, 's.seq < ?', PHP_INT_MAX, 'DESC', 1)[0] ?? null;
        return $r && $r['hash'] !== null ? ['seq' => $r['seq'], 'at' => $r['at'], 'token' => $r['token'], 'seal' => "$org.{$r['seq']}.{$r['hash']}"] : null;
    }

    /** @return array{name:string,type:string,body:string} */
    public static function file(int $org, int $seq, string $token): array
    {
        return ['name' => "carimbo-$org-$seq.tst", 'type' => 'application/timestamp-reply', 'body' => $token];
    }

    public static function token(int $org, int $seq): ?string
    {
        return Db::value('SELECT token FROM gf_audit_stamps WHERE org_id = ? AND seq = ?', [$org, $seq]);
    }

    /** Confere a assinatura e se o certificado de quem assinou vem da raiz conhecida e serve para carimbo de tempo. */
    private static function signed(string $token): string
    {
        $files = [];
        $file = static function (string $body = '') use (&$files): string {
            $files[] = $f = @tempnam(sys_get_temp_dir(), 'gfc') ?: throw new \RuntimeException('Não foi possível criar um arquivo temporário.');
            file_put_contents($f, $body);
            return $f;
        };
        try {
            $signer = $file();
            if (@openssl_cms_verify($file($token), OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_BINARY, $signer, [], null, $file(), null, null, OPENSSL_ENCODING_DER) !== true
                || !@openssl_cms_read("-----BEGIN CMS-----\n" . chunk_split(base64_encode($token), 64, "\n") . "-----END CMS-----\n", $all)) {
                return 'errado';
            }
            $pem = (string) file_get_contents($signer);
            $x = substr_count($pem, 'BEGIN CERTIFICATE') === 1 ? openssl_x509_read($pem) : false;
            if (!$x) {
                return 'errado';
            }
            $root = (string) (Config::get('carimbo')['raiz'] ?? dirname(__DIR__) . self::ROOT);
            // Sem uma pasta na lista, o PHP aceitaria também as raízes do servidor. A do certificado não tem outras.
            if (@openssl_x509_checkpurpose($x, X509_PURPOSE_TIMESTAMP_SIGN, [$root, dirname($root)], $file(implode("\n", $all))) === true) {
                return 'ok';
            }
            return (openssl_x509_parse($x)['validTo_time_t'] ?? PHP_INT_MAX) < time() ? 'vencido' : 'errado';
        } finally {
            array_map(unlink(...), $files);
            while (openssl_error_string() !== false) {
            }
        }
    }

    /** O que o serviço assinou: o resumo, a data e o número sorteado. @return array{imprint:string,at:string,nonce:?string} */
    private static function info(string $token): array
    {
        $bad = new \RuntimeException('A resposta do serviço não é válida.');
        [$oid, $wrap] = self::children(self::one($token, 0x30)[1]) + [null, null];
        $signed = $oid && $wrap && $oid[1] === self::OID_SIGNED ? self::children(self::one($wrap[1], 0x30)[1]) : throw $bad;
        $content = isset($signed[2]) ? self::children($signed[2][1]) : [];
        if (($content[0][1] ?? '') !== self::OID_TST || !isset($content[1])) {
            throw $bad;
        }
        $t = self::children(self::one(self::one($content[1][1], 0x04)[1], 0x30)[1]);
        $hash = isset($t[2]) ? self::children($t[2][1]) : [];
        $time = $t[4] ?? null;
        if (($hash[1][0] ?? 0) !== 0x04 || (self::children($hash[0][1])[0][1] ?? '') !== self::OID_SHA256 || ($time[0] ?? 0) !== 0x18 || !preg_match('/^(\d{4})(\d\d)(\d\d)(\d\d)(\d\d)(\d\d)(\.\d+)?Z$/D', $time[1], $m)) {
            throw $bad;
        }
        $nonce = array_find(array_slice($t, 5), static fn (array $x): bool => $x[0] === 0x02);
        return ['imprint' => $hash[1][1], 'at' => "$m[1]-$m[2]-$m[3] $m[4]:$m[5]:$m[6]", 'nonce' => $nonce[1] ?? null];
    }

    private static function der(int $tag, string $body): string
    {
        $n = strlen($body);
        return chr($tag) . ($n < 128 ? chr($n) : "\x81" . chr($n)) . $body;
    }

    /** O único elemento de $s, com a marca esperada. @return array{int,string,string} */
    private static function one(string $s, int $tag): array
    {
        $x = self::children($s);
        return count($x) === 1 && $x[0][0] === $tag ? $x[0] : throw new \RuntimeException('A resposta do serviço não é válida.');
    }

    /** Elementos em sequência. @return list<array{int,string,string}> marca, conteúdo e o elemento inteiro */
    private static function children(string $s): array
    {
        $bad = new \RuntimeException('A resposta do serviço não é válida.');
        $out = [];
        for ($i = 0, $end = strlen($s); $i < $end;) {
            $start = $i;
            $tag = ord($s[$i++]);
            $n = $i < $end ? ord($s[$i++]) : throw $bad;
            if ($n > 127) {
                $k = $n & 127;
                if ($k < 1 || $k > 4 || $i + $k > $end) {
                    throw $bad;
                }
                $n = (int) hexdec(bin2hex(substr($s, $i, $k)));
                $i += $k;
            }
            if ($i + $n > $end) {
                throw $bad;
            }
            $out[] = [$tag, substr($s, $i, $n), substr($s, $start, $i + $n - $start)];
            $i += $n;
        }
        return $out;
    }
}
