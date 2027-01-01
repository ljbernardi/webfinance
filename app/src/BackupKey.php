<?php
declare(strict_types=1);

namespace Gf;

/**
 * Senha dos backups automáticos. Ninguém a digita na hora em que o backup é feito, então ela não pode ficar no
 * servidor: ao escolher a senha, o sistema cria um par de chaves. A pública, que só fecha, fica no banco. A
 * privada, que abre, é guardada cifrada pela senha e vai também dentro de cada arquivo.
 */
final class BackupKey
{
    private const int ROUNDS = 600_000;
    private const string PRIVATE = 'gf-chave-de-backup';

    /** @return array{string,string} chave pública e chave privada cifrada */
    public static function create(#[\SensitiveParameter] string $secret): array
    {
        $k = openssl_pkey_new(['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $pem = '';
        if ($k === false || !openssl_pkey_export($k, $pem)) {
            throw new \RuntimeException('O OpenSSL da hospedagem não criou a chave de backup.');
        }
        return [openssl_pkey_get_details($k)['key'], base64_encode(self::encrypt($pem, $secret, self::PRIVATE))];
    }

    /** Cifra com uma senha. */
    public static function encrypt(string $plain, #[\SensitiveParameter] string $secret, string $context): string
    {
        [$salt, $iv, $tag] = [random_bytes(16), random_bytes(12), ''];
        $ct = openssl_encrypt($plain, 'aes-256-gcm', hash_pbkdf2('sha256', $secret, $salt, self::ROUNDS, 32, true), OPENSSL_RAW_DATA, $iv, $tag, $context);
        return $salt . $iv . $tag . $ct;
    }

    public static function decrypt(string $b, #[\SensitiveParameter] string $secret, string $context): ?string
    {
        $pt = strlen($b) < 45 ? false : openssl_decrypt(substr($b, 44), 'aes-256-gcm', hash_pbkdf2('sha256', $secret, substr($b, 0, 16), self::ROUNDS, 32, true), OPENSSL_RAW_DATA, substr($b, 16, 12), substr($b, 28, 16), $context);
        return $pt === false ? null : $pt;
    }

    /** Fecha o conteúdo sem precisar da senha. */
    public static function seal(string $plain, string $public, string $private): string
    {
        [$key, $iv, $tag, $wrapped] = [random_bytes(32), random_bytes(12), '', ''];
        if (!openssl_public_encrypt($key, $wrapped, $public, OPENSSL_PKCS1_OAEP_PADDING)) {
            throw new \RuntimeException('Falha ao cifrar o backup.');
        }
        $head = base64_encode($wrapped) . "\n$private\n";
        $ct = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $head);
        return $head . $iv . $tag . $ct;
    }

    /**
     * O par de chaves de um arquivo fechado com seal(), para o espaço restaurado continuar com a mesma senha.
     *
     * @return array{string,string}|null chave pública e chave privada cifrada, como em create()
     */
    public static function pair(string $b, #[\SensitiveParameter] string $secret): ?array
    {
        $private = explode("\n", $b, 3)[1] ?? '';
        $pem = self::openPrivate($private, $secret);
        $k = $pem === null ? false : openssl_pkey_get_private($pem);
        $d = $k === false ? false : openssl_pkey_get_details($k);
        // A chave vem do arquivo, que pode ter sido montado por alguém. Uma fraca não serve para fechar os próximos.
        return $d !== false && $d['type'] === OPENSSL_KEYTYPE_RSA && $d['bits'] >= 2048 ? [$d['key'], $private] : null;
    }

    /** A chave privada em texto. O OpenSSL também aceita "file://...", e o arquivo não pode escolher um arquivo do servidor. */
    private static function openPrivate(string $packed, #[\SensitiveParameter] string $secret): ?string
    {
        $pem = strlen($packed) > 20_000 ? null : self::decrypt((string) base64_decode($packed, true), $secret, self::PRIVATE);
        return $pem !== null && str_starts_with($pem, '-----BEGIN ') ? $pem : null;
    }

    /** Devolve null se a senha não abre ou se o arquivo mudou. */
    public static function unseal(string $b, #[\SensitiveParameter] string $secret): ?string
    {
        $p = explode("\n", $b, 3);
        if (count($p) !== 3 || strlen($p[2]) < 29) {
            return null;
        }
        $pem = self::openPrivate($p[1], $secret);
        $key = '';
        if ($pem === null || !@openssl_private_decrypt((string) base64_decode($p[0], true), $key, $pem, OPENSSL_PKCS1_OAEP_PADDING)) {
            return null;
        }
        $pt = openssl_decrypt(substr($p[2], 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($p[2], 0, 12), substr($p[2], 12, 16), "$p[0]\n$p[1]\n");
        return $pt === false ? null : $pt;
    }
}
