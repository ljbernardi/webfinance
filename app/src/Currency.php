<?php
declare(strict_types=1);

namespace Gf;

/**
 * Moedas. Cada pessoa escolhe a sua, que vale para o que ela criar. Contas, carteiras, cartões, empréstimos e
 * investimentos guardam a moeda em que nasceram, e ela não muda. Os lançamentos seguem a da conta ou do cartão.
 *
 * Não há conversão: valores de moedas diferentes nunca são somados.
 */
final class Currency
{
    /**
     * As 10 maiores criptomoedas por valor de mercado (CoinGecko, 27/12/2026), com as stablecoins e sem os títulos
     * de crédito em forma de token. Ao trocar uma, mantenha a antiga em exists(), porque pode haver carteiras nela.
     */
    public const array CRYPTO = ['BTC' => 'Bitcoin', 'ETH' => 'Ethereum', 'USDT' => 'Tether', 'USDC' => 'USD Coin', 'BNB' => 'BNB',
        'XRP' => 'XRP', 'SOL' => 'Solana', 'TRX' => 'TRON', 'HYPE' => 'Hyperliquid', 'ZEC' => 'Zcash'];
    /** Casas guardadas em toda criptomoeda. Com mais que isso, os valores não caberiam nos inteiros do banco. */
    private const int CRYPTO_DIGITS = 8;
    /** As demais aparecem pelo código, porque muitas dividem o mesmo símbolo. */
    private const array SYMBOLS = ['BRL' => 'R$', 'USD' => 'US$', 'EUR' => '€', 'GBP' => '£'];
    /** Moeda que acompanha cada idioma. Em espanhol são muitos países, então a pessoa escolhe. */
    public const array BY_LANG = ['pt' => 'BRL', 'en' => 'USD', 'es' => ''];

    /** @var array<string,array{int,string,string,string}>|null */
    private static ?array $official = null;

    /** @return array<string,array{int,string,string,string}> */
    private static function official(): array
    {
        return self::$official ??= require dirname(__DIR__) . '/moedas.php';
    }

    public static function isOfficial(string $code): bool
    {
        return isset(self::official()[$code]);
    }

    public static function isCrypto(string $code): bool
    {
        return isset(self::CRYPTO[$code]);
    }

    public static function exists(string $code): bool
    {
        return self::isOfficial($code) || self::isCrypto($code);
    }

    public static function digits(string $code): int
    {
        return self::official()[$code][0] ?? self::CRYPTO_DIGITS;
    }

    public static function symbol(string $code): string
    {
        return self::SYMBOLS[$code] ?? $code;
    }

    /** Nome no idioma da pessoa, com o código. */
    public static function label(string $code): string
    {
        $name = self::CRYPTO[$code] ?? self::official()[$code][['pt' => 1, 'en' => 2, 'es' => 3][Lang::now()]] ?? '';
        return $name === '' || $name === $code ? $code : "$name ($code)";
    }

    /** Moedas oficiais em ordem alfabética no idioma da pessoa. @return array<string,string> código => nome */
    public static function options(): array
    {
        $out = [];
        foreach (array_keys(self::official()) as $c) {
            $out[$c] = self::label($c);
        }
        uasort($out, static fn (string $a, string $b): int => Categories::fold($a) <=> Categories::fold($b));
        return $out;
    }

    /** @return array<string,string> */
    public static function cryptoOptions(): array
    {
        $codes = array_keys(self::CRYPTO);
        return array_combine($codes, array_map(self::label(...), $codes));
    }

    /** Moeda escolhida pela pessoa, ou vazio se ela ainda não escolheu. */
    public static function mine(): string
    {
        return (string) (Auth::user()['currency'] ?? '');
    }

    /** Moeda para um cadastro novo. */
    public static function needed(): string
    {
        return self::mine() ?: throw new UserError('Escolha antes a sua moeda, em Idioma, moeda e aparência.');
    }

    public static function save(int $userId, string $code): void
    {
        if ($code !== '' && !self::isOfficial($code)) {
            throw new UserError('Escolha uma das moedas da lista.');
        }
        Db::run('UPDATE gf_users SET currency = ? WHERE id = ?', [$code, $userId]);
    }

    /** Sem repetir, com a moeda da pessoa primeiro, depois o real, as outras oficiais e as criptomoedas. @param list<string> $codes @return list<string> */
    public static function sorted(array $codes): array
    {
        $codes = array_values(array_unique($codes));
        $mine = self::mine();
        $key = static fn (string $c): array => [$c !== $mine, $c !== 'BRL', self::isCrypto($c), $c];
        usort($codes, static fn (string $a, string $b): int => $key($a) <=> $key($b));
        return $codes;
    }

    /** Moedas das contas e dos cartões do espaço. Nunca vem vazia. @return list<string> */
    public static function inSpace(int $ws): array
    {
        $codes = array_column(Db::all('SELECT currency FROM gf_accounts WHERE workspace_id = ? UNION SELECT currency FROM gf_cards WHERE workspace_id = ?', [$ws, $ws]), 'currency');
        return self::sorted($codes) ?: [self::mine() ?: 'BRL'];
    }

    /** Soma os valores de cada moeda em separado. @param list<array<string,mixed>> $rows linhas com a coluna currency @return array<string,int> */
    public static function sums(array $rows, string $column): array
    {
        $out = [];
        foreach (self::sorted(array_column($rows, 'currency')) as $c) {
            $out[$c] = array_sum(array_column(array_filter($rows, static fn (array $r): bool => $r['currency'] === $c), $column));
        }
        return $out;
    }
}
