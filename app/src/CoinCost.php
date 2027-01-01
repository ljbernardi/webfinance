<?php
declare(strict_types=1);

namespace Gf;

/**
 * Custo de aquisição das criptomoedas em reais, para a ficha Bens e Direitos do IRPF.
 *
 * O custo é o médio ponderado de cada criptomoeda, juntando todas as carteiras do espaço. Entrada soma o custo dela;
 * saída (venda, troca, gasto, taxa) leva a parte proporcional e não muda a média. Passar entre carteiras da mesma
 * criptomoeda não muda nada, e o que foi emprestado a alguém continua sendo da pessoa.
 *
 * Só conta o que já aconteceu. Entrada sem custo informado vale zero e fica apontada.
 */
final class CoinCost
{
    /** Grupo 08 da ficha Bens e Direitos: 01 é o Bitcoin, 03 são as moedas estáveis e 02 são as demais. */
    private const array STABLE = ['USDT', 'USDC'];

    /** Vendas de até este valor no mês, somando todas as criptomoedas, têm o ganho isento (Cosit 214/2021). */
    public const int EXEMPT = 3_500_000;

    public static function code(string $currency): string
    {
        return '08-' . ($currency === 'BTC' ? '01' : (in_array($currency, self::STABLE, true) ? '03' : '02'));
    }

    /** O lançamento traz criptomoeda de fora, e por isso pode ter custo. @param array<string,mixed> $e no formato de Ledger::entry() */
    public static function accepts(array $e): bool
    {
        return match ($e['type']) {
            'receita' => ($e['account_id'] ?? null) !== null && Currency::isCrypto($e['currency']),
            'transferencia' => $e['to_currency'] !== $e['currency'] && Currency::isCrypto($e['to_currency']),
            // De um empréstimo fornecido, a volta do principal não é compra; só os juros são.
            'emp_entra' => $e['account_id'] !== null && Currency::isCrypto($e['currency']) && ($e['loan_direction'] === 'tomado' || $e['interest_cents'] > 0),
            // Empréstimo fornecido sem conta: a criptomoeda emprestada não saiu de nenhuma carteira daqui.
            'emp_sai' => $e['account_id'] === null && Currency::isCrypto($e['currency']) && $e['loan_direction'] === 'fornecido',
            default => false,
        };
    }

    /**
     * Saída que conta como venda e tem valor próprio a informar: para conta em moeda oficial ou como pagamento.
     * Na troca por outra criptomoeda, o valor é o custo da que entrou.
     *
     * @param array<string,mixed> $e no formato de Ledger::entry()
     */
    public static function sells(array $e): bool
    {
        return ($e['account_id'] ?? null) !== null && Currency::isCrypto($e['currency'])
            && ($e['type'] === 'despesa' || ($e['type'] === 'transferencia' && !Currency::isCrypto($e['to_currency'])));
    }

    /** Coluna em reais que o lançamento tem, se tiver. Nunca são as duas. */
    public static function column(array $e): ?string
    {
        return self::accepts($e) ? 'cost_cents' : (self::sells($e) ? 'sale_cents' : null);
    }

    /** Valor da venda em reais, ou null se falta informar. */
    private static function saleValue(array $e): ?int
    {
        return $e['sale_cents'] ?? $e['cost_cents'] ?? ($e['to_currency'] === 'BRL' ? $e['to_amount_cents'] : null);
    }

    /** Vendas, trocas e pagamentos já feitos, dos mais novos para os mais antigos, com a chave value. @return list<array<string,mixed>> */
    public static function sales(int $ws, string $from, string $until): array
    {
        $out = [];
        foreach (Ledger::cryptoOut($ws, $from, $until) as $e) {
            if ($e['type'] === 'despesa' || $e['to_currency'] !== $e['currency']) {
                $out[] = ['value' => self::saleValue($e)] + $e;
            }
        }
        return $out;
    }

    /** Total de cada mês com vendas. @param list<array<string,mixed>> $sales @return array<string,array{cents:int,missing:int}> primeiro dia do mês => total */
    public static function monthly(array $sales): array
    {
        $out = [];
        foreach ($sales as $s) {
            $m = substr($s['date'], 0, 8) . '01';
            $out[$m] ??= ['cents' => 0, 'missing' => 0];
            $out[$m]['cents'] += $s['value'] ?? 0;
            $out[$m]['missing'] += (int) ($s['value'] === null);
        }
        return $out;
    }

    /** Custo do lançamento, ou null se falta informar. Compra paga em reais custa o que saiu, salvo se houver outro valor. */
    private static function cost(array $e): ?int
    {
        return $e['cost_cents'] ?? ($e['type'] === 'transferencia' && $e['currency'] === 'BRL' ? $e['amount_cents'] : null);
    }

    /** Arredonda $total × $part ÷ $whole sem passar do inteiro de 64 bits. Exige 0 <= $part <= $whole e $whole > 0. */
    public static function share(int $total, int $part, int $whole): int
    {
        if ($whole >= 1 << 61) {
            return (int) round($total * ($part / $whole));
        }
        // Multiplica bit a bit, dividindo a cada passo.
        [$q, $rest] = [0, 0];
        for ($bit = 62; $bit >= 0; $bit--) {
            $rest = $rest * 2 + (($total >> $bit) & 1 ? $part : 0);
            $q = $q * 2 + intdiv($rest, $whole);
            $rest %= $whole;
        }
        return $q + ($rest * 2 >= $whole ? 1 : 0);
    }

    /** Custo médio de uma unidade inteira, em centavos, ou null se não há saldo ou o número não faz sentido. */
    public static function average(int $cost, int $qty): ?int
    {
        $v = $qty > 0 ? round($cost / $qty * 10 ** 8) : 0;
        return $qty > 0 && $v < 1e15 ? (int) $v : null;
    }

    /**
     * Refaz a história de uma criptomoeda até a data.
     *
     * @return array{qty:int,cost:int,missing:int,moves:list<array<string,mixed>>,held:array<string,array{qty:int,cost:int}>}
     *         held usa c<id> para carteira e l<id> para empréstimo fornecido
     */
    public static function history(int $ws, string $currency, string $until): array
    {
        $held = $events = [];
        foreach (Db::all('SELECT id, name, opening_cents, opening_cost_cents, opening_date FROM gf_accounts WHERE workspace_id = ? AND currency = ? AND opening_date <= ? ORDER BY opening_date, id', [$ws, $currency, $until]) as $a) {
            $held['c' . $a['id']] = $a['opening_cents'];
            $events[] = ['date' => $a['opening_date'], 'description' => t('Saldo inicial de {nome}', ['nome' => $a['name']]), 'delta' => $a['opening_cents'], 'cost' => $a['opening_cost_cents'], 'account' => $a['id'], 'entry' => 0, 'sale' => false];
        }
        foreach (Ledger::ofCurrency($ws, $currency, $until) as $e) {
            $delta = 0;
            $move = static function (string $key, int $v) use (&$held, &$delta): void {
                $held[$key] = ($held[$key] ?? 0) + $v;
                $delta += $v;
            };
            if ($e['account_id'] !== null && $e['currency'] === $currency) {
                $move('c' . $e['account_id'], in_array($e['type'], ['receita', 'emp_entra'], true) ? $e['amount_cents'] : -$e['amount_cents']);
            }
            if ($e['to_account_id'] !== null && $e['to_currency'] === $currency) {
                $move('c' . $e['to_account_id'], $e['to_amount_cents'] ?? $e['amount_cents']);
            }
            if ($e['loan_direction'] === 'fornecido') {
                $move('l' . $e['loan_id'], $e['type'] === 'emp_sai' ? $e['amount_cents'] : $e['interest_cents'] - $e['amount_cents']);
            }
            if ($delta !== 0) {
                $events[] = ['date' => $e['date'], 'description' => $e['description'], 'delta' => $delta, 'cost' => self::cost($e), 'account' => 0, 'entry' => $e['id'], 'sale' => self::sells($e)];
            }
        }
        // A ordem é estável: no mesmo dia, primeiro os saldos iniciais e depois os lançamentos na ordem em que foram feitos.
        usort($events, static fn (array $a, array $b): int => $a['date'] <=> $b['date']);
        $qty = $cost = $missing = 0;
        $moves = [];
        foreach ($events as $e) {
            if ($e['delta'] === 0) {
                continue;
            }
            $before = $qty;
            $qty += $e['delta'];
            $lacks = $e['delta'] > 0 && $e['cost'] === null;
            if ($e['delta'] > 0) {
                $change = $e['cost'] ?? 0;
                if ($before < 0) {
                    // Parte do que entrou só cobre uma saída lançada antes.
                    $change = $qty <= 0 ? 0 : self::share($change, $qty, $e['delta']);
                }
            } else {
                $change = $before <= 0 ? 0 : -($qty <= 0 ? $cost : self::share($cost, -$e['delta'], $before));
            }
            $cost += $change;
            // Zerado o saldo, o que faltava antes não pesa mais.
            $missing = $qty <= 0 ? 0 : $missing + (int) $lacks;
            $moves[] = ['change' => $change, 'lacks' => $lacks, 'qty' => $qty, 'total' => $cost] + $e;
        }
        return ['qty' => $qty, 'cost' => $cost, 'missing' => $missing, 'moves' => $moves, 'held' => self::spread($held, $cost)];
    }

    /** Divide o custo entre as carteiras pelo saldo de cada uma. A soma sempre fecha. @param array<string,int> $held */
    private static function spread(array $held, int $cost): array
    {
        $left = array_sum(array_map(static fn (int $q): int => max(0, $q), $held));
        $out = [];
        foreach ($held as $k => $q) {
            $part = $q > 0 ? self::share($cost, $q, $left) : 0;
            $out[$k] = ['qty' => $q, 'cost' => $part];
            $cost -= $part;
            $left -= max(0, $q);
        }
        return $out;
    }

    /** Criptomoedas do espaço, na ordem da lista. @return list<string> */
    public static function inSpace(int $ws): array
    {
        return array_values(array_filter(Currency::inSpace($ws), Currency::isCrypto(...)));
    }

    /** Grava o custo ou o valor de venda de um lançamento que já existe, inclusive de empréstimo, que não tem tela de edição. */
    public static function setCost(int $ws, array $e, int $version): void
    {
        $column = self::column($e) ?? throw HttpError::notFound();
        $cost = self::read('cost');
        Db::tx(static function () use ($ws, $e, $version, $column, $cost): void {
            if (Db::run("UPDATE gf_entries SET $column = ?, updated_by = ?, updated_at = UTC_TIMESTAMP(), version = version + 1 WHERE id = ? AND workspace_id = ? AND version = ? AND deleted_at IS NULL",
                [$cost, Session::userId(), $e['id'], $ws, $version])->rowCount() !== 1) {
                throw new UserError('Outra pessoa já alterou este lançamento. Confira a situação atual.');
            }
            Audit::log($column === 'cost_cents' ? 'custo.informado' : 'venda.informada', Auth::user(), $ws, Ledger::describe([$column => $cost] + $e));
        });
    }

    /** Lê um campo de custo. Vazio é diferente de zero: quer dizer que não foi informado. */
    public static function read(string $field): ?int
    {
        return Request::text($field) === '' ? null : Money::parse(Request::text($field), 'BRL', false, true);
    }
}
