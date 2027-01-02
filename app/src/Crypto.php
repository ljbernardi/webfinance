<?php
declare(strict_types=1);

namespace Gf;

final class Crypto
{
    /** @var array<string,string> chaves já calculadas neste pedido. A auditoria usa as mesmas milhares de vezes. */
    private static array $keys = [];

    private static function key(string $purpose): string
    {
        $app = (string) Config::get('app_key');
        return self::$keys["$purpose:$app"] ??= self::derive($app, $purpose);
    }

    private static function derive(#[\SensitiveParameter] string $app, string $purpose): string
    {
        $k = base64_decode($app, true);
        if ($k === false || strlen($k) !== 32) {
            throw new \RuntimeException('app_key inválida em config.php.');
        }
        return hash_hkdf('sha256', $k, 32, $purpose);
    }

    public static function encrypt(string $plain, string $context): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key('encrypt'), OPENSSL_RAW_DATA, $iv, $tag, $context);
        if ($ct === false) {
            throw new \RuntimeException('Falha ao cifrar.');
        }
        return base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $packed, string $context): string
    {
        $raw = (string) base64_decode($packed, true);
        $pt = strlen($raw) < 29 ? false : openssl_decrypt(
            substr($raw, 28), 'aes-256-gcm', self::key('encrypt'), OPENSSL_RAW_DATA,
            substr($raw, 0, 12), substr($raw, 12, 16), $context
        );
        if ($pt === false) {
            throw new \RuntimeException('Falha ao decifrar.');
        }
        return $pt;
    }

    /** Resumo com chave, para guardar tokens e códigos sem poder recuperá-los do banco. */
    public static function mac(string $value, string $purpose): string
    {
        return hash_hmac('sha256', $value, self::key($purpose));
    }

    public static function token(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    // O bcrypt ignora o que passa de 72 bytes, por isso a senha é resumida antes.
    public static function hashPassword(#[\SensitiveParameter] string $pw): string
    {
        return password_hash(base64_encode(hash('sha384', $pw, true)), PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function verifyPassword(#[\SensitiveParameter] string $pw, ?string $hash): bool
    {
        // Sem usuário, compara com um resumo qualquer para gastar o mesmo tempo.
        static $dummy = '$2y$12$abcdefghijklmnopqrstuuW9o1vHq7Vf2Jw0eYc5r8pXkq3bSg1yK';
        $ok = password_verify(base64_encode(hash('sha384', $pw, true)), $hash ?? $dummy);
        return $ok && $hash !== null;
    }
}
