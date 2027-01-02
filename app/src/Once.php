<?php
declare(strict_types=1);

namespace Gf;

/**
 * Impede que dois cliques, ou a repetição de um envio depois de uma falha de rede, gravem a mesma coisa duas vezes.
 *
 * Cada página traz um código sorteado nos formulários que criam algo. O que vale como repetido é o mesmo código com os
 * mesmos campos: quem volta à página, muda um valor e salva de novo está fazendo outro lançamento.
 */
final class Once
{
    public const string FIELD = '_envio';
    /** Por quanto tempo um envio é lembrado, em horas. */
    private const int HOURS = 24;

    private static ?string $token = null;
    private static ?string $key = null;

    public static function token(): string
    {
        return self::$token ??= Crypto::token();
    }

    /**
     * Chame dentro de Db::tx: se a gravação falhar, o envio pode ser repetido, e um segundo pedido ao mesmo tempo espera
     * o primeiro terminar. Sem o código, não há o que conferir.
     *
     * @param array<string,scalar> $q com $route, a página que mostra o que o primeiro envio gravou
     */
    public static function take(string $route, array $q): void
    {
        // Guardada na primeira vez, porque algumas gravações completam campos do pedido.
        self::$key ??= self::key();
        if (self::$key === '') {
            return;
        }
        try {
            Db::run('INSERT INTO gf_rate_limits (k, hits, reset_at) VALUES (?, 1, UTC_TIMESTAMP() + INTERVAL ? HOUR)', [self::$key, self::HOURS]);
        } catch (\PDOException $e) {
            throw ($e->errorInfo[1] ?? 0) === 1062 ? new Repeated($route, $q) : $e;
        }
    }

    private static function key(): string
    {
        $token = Request::raw(self::FIELD);
        if (!preg_match('/^[\w\-]{43}$/D', $token)) {
            return '';
        }
        $files = array_map(static fn (array $f): array => [$f['name'] ?? '', $f['size'] ?? 0], $_FILES);
        return Crypto::mac((string) json_encode([Session::userId(), Request::query('r'), array_diff_key($_POST, ['_csrf' => 1]), $files], JSON_INVALID_UTF8_SUBSTITUTE), 'envio');
    }
}
