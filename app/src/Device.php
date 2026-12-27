<?php
declare(strict_types=1);

namespace Gf;

/**
 * Aparelhos em que a pessoa já entrou. O cookie não abre a conta: ele só dá ao aparelho um limite próprio de
 * tentativas de senha, separado do limite geral. Trocar a senha invalida todos.
 */
final class Device
{
    private const string COOKIE = 'gf_aparelho';
    private const int DAYS = 180;
    /** Pessoas que podem dividir o mesmo navegador. */
    private const int MAX = 4;

    private static function mac(array $user, string $nonce): string
    {
        return Crypto::mac("{$user['id']}:$nonce:{$user['password_hash']}", 'aparelho');
    }

    /** @return list<string> */
    private static function entries(): array
    {
        $c = $_COOKIE[self::COOKIE] ?? '';
        return is_string($c) && strlen($c) < 1000 ? array_values(array_filter(explode('~', $c), static fn (string $e): bool => preg_match('/^\d{1,10}\.[\w\-]{43}\.[0-9a-f]{64}$/D', $e) === 1)) : [];
    }

    /** Código do aparelho, se esta pessoa já entrou nele. */
    public static function known(?array $user): ?string
    {
        foreach ($user ? self::entries() : [] as $e) {
            [$id, $nonce, $mac] = explode('.', $e);
            if ((int) $id === $user['id'] && hash_equals(self::mac($user, $nonce), $mac)) {
                return $nonce;
            }
        }
        return null;
    }

    public static function remember(array $user): void
    {
        if (self::known($user) !== null) {
            return;
        }
        $nonce = Crypto::token();
        $others = array_filter(self::entries(), static fn (string $e): bool => !str_starts_with($e, $user['id'] . '.'));
        $value = implode('~', array_slice([$user['id'] . ".$nonce." . self::mac($user, $nonce), ...$others], 0, self::MAX));
        setcookie(self::COOKIE, $value, ['expires' => time() + self::DAYS * 86400, 'path' => Request::basePath(),
            'secure' => str_starts_with((string) Config::get('base_url'), 'https://'), 'httponly' => true, 'samesite' => 'Lax']);
    }
}
