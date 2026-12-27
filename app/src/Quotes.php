<?php
declare(strict_types=1);

namespace Gf;

/**
 * Cotação das criptomoedas, só para mostrar quanto valem agora. Nunca entra em lançamento nem em custo.
 *
 * O preço em dólar vem da Kraken, e o câmbio do dólar para as moedas oficiais, da Coinbase, que também cobre a falta
 * da Kraken. As duas consultas são públicas, sem chave, sempre iguais e sem nenhum dado de quem usa o sistema.
 */
final class Quotes
{
    /** Endereços trocáveis em config.php (chave "cotacao"), por exemplo para passar por um intermediário. */
    private const array URLS = [
        'kraken' => 'https://api.kraken.com/0/public/Ticker?pair=XBTUSD,ETHUSD,USDTUSD,USDCUSD,BNBUSD,XRPUSD,SOLUSD,TRXUSD,HYPEUSD,ZECUSD',
        'coinbase' => 'https://api.coinbase.com/v2/exchange-rates?currency=USD',
    ];
    /** A Kraken devolve alguns pares com o nome antigo. */
    private const array PAIRS = ['XXBTZUSD' => 'BTC', 'XBTUSD' => 'BTC', 'XETHZUSD' => 'ETH', 'ETHUSD' => 'ETH', 'USDTZUSD' => 'USDT', 'USDTUSD' => 'USDT', 'USDCUSD' => 'USDC',
        'BNBUSD' => 'BNB', 'XXRPZUSD' => 'XRP', 'XRPUSD' => 'XRP', 'SOLUSD' => 'SOL', 'TRXUSD' => 'TRX', 'HYPEUSD' => 'HYPE', 'XZECZUSD' => 'ZEC', 'ZECUSD' => 'ZEC'];
    private const int MAX_AGE = 3600;
    /** Depois de uma tentativa, com ou sem sucesso, espera isto para a próxima. */
    private const int RETRY = 600;
    private const int MAX_BYTES = 2_000_000;

    /**
     * Busca as cotações se as guardadas têm mais de uma hora. Nunca lança erro: sem resposta, ficam as últimas.
     */
    public static function refresh(): void
    {
        try {
            $codes = [...array_keys(Currency::CRYPTO), 'BRL'];
            $fresh = (int) Db::value('SELECT COUNT(*) FROM gf_quotes WHERE updated_at > UTC_TIMESTAMP() - INTERVAL ? SECOND AND code IN (' . implode(', ', array_fill(0, count($codes), '?')) . ')', [self::MAX_AGE, ...$codes]);
            if ($fresh === count($codes) || !self::claim()) {
                return;
            }
            $crypto = self::kraken(self::fetch('kraken'));
            $rates = self::fetch('coinbase')['data']['rates'] ?? [];
            $new = [];
            foreach (is_array($rates) ? $rates : [] as $code => $v) {
                $v = self::number($v);
                if ($v !== null && Currency::isOfficial((string) $code)) {
                    $new[$code] = $v;
                } elseif ($v !== null && Currency::isCrypto((string) $code)) {
                    $new[$code] = 1 / $v;
                }
            }
            // A Kraken vale mais que a Coinbase. O dólar é a base, então não muda.
            Db::tx(static function () use ($crypto, $new): void {
                foreach (array_diff_key($crypto + $new, ['USD' => 0]) as $code => $v) {
                    Db::run('INSERT INTO gf_quotes VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE rate = VALUES(rate), updated_at = VALUES(updated_at)', [$code, $v]);
                }
            });
        } catch (\Throwable $e) {
            Log::error($e);
        }
    }

    /** Só um acesso por vez busca, e uma falha não faz todos os seguintes esperarem. */
    private static function claim(): bool
    {
        Db::run("INSERT IGNORE INTO gf_settings VALUES ('cotacao_tentada_em', '2000-01-01 00:00:00')");
        return Db::run("UPDATE gf_settings SET v = ? WHERE k = 'cotacao_tentada_em' AND v < ?",
            [gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s', time() - self::RETRY)])->rowCount() === 1;
    }

    /** @param array<mixed> $d @return array<string,float> */
    private static function kraken(array $d): array
    {
        $out = [];
        foreach (is_array($d['result'] ?? null) ? $d['result'] : [] as $pair => $x) {
            $v = self::number(is_array($x) && is_array($x['c'] ?? null) ? $x['c'][0] ?? null : null);
            if ($v !== null && isset(self::PAIRS[$pair])) {
                $out[self::PAIRS[$pair]] = $v;
            }
        }
        return $out;
    }

    /** Recusa o que não é um número positivo de tamanho razoável. */
    private static function number(mixed $v): ?float
    {
        $f = is_string($v) && is_numeric($v) || is_int($v) || is_float($v) ? (float) $v : 0.0;
        return $f > 1e-12 && $f < 1e12 ? $f : null;
    }

    /** Resposta do serviço, ou vazia se ele falhou. @return array<mixed> */
    private static function fetch(string $name): array
    {
        try {
            $url = (string) (Config::get('cotacao')[$name] ?? self::URLS[$name]);
            $raw = function_exists('curl_init') ? self::curl($url) : (string) @file_get_contents($url, false, stream_context_create([
                'http' => ['timeout' => 4, 'follow_location' => 0, 'user_agent' => 'gerenciador-financeiro'],
            ]), 0, self::MAX_BYTES);
            $d = json_decode($raw, true, 8);
            return is_array($d) ? $d : [];
        } catch (\Throwable) {
            return [];
        }
    }

    private static function curl(string $url): string
    {
        $c = curl_init($url);
        $body = '';
        curl_setopt_array($c, [
            CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 4, CURLOPT_FOLLOWLOCATION => false, CURLOPT_FAILONERROR => true,
            CURLOPT_PROTOCOLS_STR => 'https,http', CURLOPT_USERAGENT => 'gerenciador-financeiro', CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($c, string $part) use (&$body): int {
                $body .= $part;
                // Devolver outro número interrompe a transferência.
                return strlen($body) > self::MAX_BYTES ? 0 : strlen($part);
            },
        ]);
        return curl_exec($c) === true ? $body : '';
    }

    /**
     * Cotações das criptomoedas pedidas, na moeda da pessoa. Se ela não tem câmbio, em dólar.
     *
     * @param list<string> $codes
     * @return array{currency:string,wanted:string,at:?string,old:bool,prices:array<string,float>} at é a mais antiga das usadas, em UTC
     */
    public static function of(array $codes): array
    {
        $wanted = Currency::mine() ?: 'BRL';
        $rows = array_column(Db::all('SELECT code, rate, updated_at, updated_at < UTC_TIMESTAMP() - INTERVAL ? SECOND AS old FROM gf_quotes', [self::MAX_AGE + self::RETRY]), null, 'code');
        $cur = $wanted === 'USD' || isset($rows[$wanted]) ? $wanted : 'USD';
        $used = array_intersect_key($rows, array_flip($codes));
        $prices = array_map(static fn (array $r): float => $r['rate'] * ($cur === 'USD' ? 1 : $rows[$cur]['rate']), $used);
        if ($prices && $cur !== 'USD') {
            $used[$cur] = $rows[$cur];
        }
        return ['currency' => $cur, 'wanted' => $wanted, 'at' => $used ? min(array_column($used, 'updated_at')) : null,
            'old' => (bool) array_filter(array_column($used, 'old')), 'prices' => $prices];
    }

    /** Valor de uma quantidade, na menor parte da moeda, ou null se não há cotação. @param array<string,mixed> $q de of() */
    public static function value(array $q, string $code, int $qty): ?int
    {
        $v = isset($q['prices'][$code]) ? round($qty / 10 ** Currency::digits($code) * $q['prices'][$code] * 10 ** Currency::digits($q['currency'])) : null;
        return $v !== null && abs($v) < 9e15 ? (int) $v : null;
    }
}
