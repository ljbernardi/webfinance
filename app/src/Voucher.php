<?php
declare(strict_types=1);

namespace Gf;

/**
 * Vale-alimentação. É uma conta pré-paga (kind = 'vale') que aparece em Cartões: o depósito mensal soma ao saldo e
 * cada compra desconta no dia dela. O depósito é a única receita fixa do vale e fica em gf_recurring.
 */
final class Voucher
{
    public const string KIND = 'vale';
    private const string CATEGORY = 'Vale-alimentação';

    /** @param array<string,mixed> $account */
    public static function is(array $account): bool
    {
        return $account['kind'] === self::KIND;
    }

    /** Vales com o valor e o dia do depósito e a data do próximo. @return list<array<string,mixed>> */
    public static function all(int $ws): array
    {
        return array_map(static function (array $a) use ($ws): array {
            $r = self::deposit($ws, $a['id']);
            return $a + ['amount_cents' => $r['amount_cents'] ?? 0, 'day' => $r['day'] ?? 1,
                'next' => $r ? Db::value('SELECT MIN(date) FROM gf_entries WHERE recurring_id = ? AND paid = 0 AND deleted_at IS NULL AND date > ?', [$r['id'], Month::today()]) : null];
        }, array_values(array_filter(Ledger::items('conta', $ws), self::is(...))));
    }

    /** @return array<string,mixed>|null */
    private static function deposit(int $ws, int $account, bool $lock = false): ?array
    {
        return Db::one("SELECT * FROM gf_recurring WHERE workspace_id = ? AND account_id = ? AND type = 'receita' ORDER BY id LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$ws, $account]);
    }

    /** Verdadeiro se a conta fixa é o depósito de um vale, que só muda em Cartões. */
    public static function isDeposit(int $ws, int $recurring): bool
    {
        return (bool) Db::value("SELECT 1 FROM gf_recurring r JOIN gf_accounts a ON a.id = r.account_id WHERE r.id = ? AND r.workspace_id = ? AND r.type = 'receita' AND a.kind = ?", [$recurring, $ws, self::KIND]);
    }

    /**
     * Marca como recebidos os depósitos cuja data chegou, sem depender do Cron. Os que alguém editou (version acima
     * de 1) ficam como a pessoa deixou.
     */
    public static function receive(int $ws): void
    {
        $where = "e.workspace_id = ? AND e.paid = 0 AND e.version = 1 AND e.deleted_at IS NULL AND e.type = 'receita' AND e.date <= ? AND a.kind = ?";
        $args = [$ws, Month::today(), self::KIND];
        if (Db::value("SELECT 1 FROM gf_entries e JOIN gf_recurring r ON r.id = e.recurring_id JOIN gf_accounts a ON a.id = e.account_id WHERE $where LIMIT 1", $args)) {
            Db::run("UPDATE gf_entries e JOIN gf_recurring r ON r.id = e.recurring_id JOIN gf_accounts a ON a.id = e.account_id SET e.paid = 1, e.version = e.version + 1 WHERE $where", $args);
        }
    }

    public static function save(int $ws, int $id): void
    {
        $old = $id ? Ledger::item('conta', $ws, $id) : null;
        if ($old && !self::is($old)) {
            throw HttpError::notFound();
        }
        $currency = $old['currency'] ?? Currency::needed();
        $d = ['name' => Request::name('name', 'o nome', 60), 'kind' => self::KIND, 'currency' => $currency,
            'opening_cents' => Money::parse(Request::text('opening') ?: '0', $currency, true, true), 'opening_date' => Month::date(Request::text('opening_date'))];
        $amount = Money::parse(Request::text('amount'), $currency);
        $day = Request::int('day');
        if ($day < 1 || $day > 31) {
            throw new UserError('O dia precisa ser de 1 a 31.');
        }
        $from = '';
        if ($old) {
            $from = Month::date(Request::text('from_date'));
            if ($from > Month::last(Month::add(Month::current(), 12))) {
                throw new UserError('A mudança pode começar em até 1 ano.');
            }
            // Os meses antes da data ainda precisam nascer com o valor antigo.
            Ledger::generate($ws, Month::of($from));
        } elseif ($d['opening_date'] < Month::add(Month::current(), -24) || $d['opening_date'] > Month::last(Month::add(Month::current(), 12))) {
            throw new UserError('O início pode ser de até 2 anos atrás ou 1 ano à frente.');
        }
        Db::tx(static function () use ($ws, $id, $old, $d, $amount, $day, $from, $currency): void {
            if ($id && Db::value('SELECT 1 FROM gf_entries WHERE workspace_id = ? AND account_id = ? AND date < ? AND deleted_at IS NULL LIMIT 1', [$ws, $id, $d['opening_date']])) {
                throw new UserError('Já há lançamentos antes desta data. Escolha uma data de início anterior a eles.');
            }
            // A versão da conta protege também o depósito de duas edições ao mesmo tempo.
            $account = Ledger::saveItem('conta', $ws, $id, Request::int('version'), $d);
            $deposit = $id ? self::deposit($ws, $id, true) : null;
            if (!$deposit) {
                Ledger::saveItem('fixa', $ws, 0, 0, ['type' => 'receita', 'description' => t('Depósito do vale'), 'amount_cents' => $amount, 'account_id' => $account,
                    'category_id' => self::category($ws), 'day' => $day, 'generated_until' => Month::add(Month::of($id ? $from : $d['opening_date']), -1), 'active' => $old['archived'] ?? 0 ? 0 : 1]);
            } elseif ($deposit['amount_cents'] !== $amount || $deposit['day'] !== $day) {
                Ledger::saveItem('fixa', $ws, $deposit['id'], $deposit['version'], ['amount_cents' => $amount, 'day' => $day]);
                Ledger::reapply($ws, $deposit['id'], $from);
            }
            $text = t('{nome}, {valor} no dia {dia}', ['nome' => $d['name'], 'valor' => Money::format($amount, $currency), 'dia' => $day]);
            Audit::log($id ? 'vale.alterado' : 'vale.criado', Auth::user(), $ws, $deposit ? t('{novo}, a partir de {data} (antes: {valor}, dia {dia})', ['novo' => $text, 'data' => Lang::date($from), 'valor' => Money::format($deposit['amount_cents'], $currency), 'dia' => $deposit['day']]) : $text);
        });
    }

    /** Categoria dos depósitos, criada junto com o primeiro vale do espaço. */
    private static function category(int $ws): int
    {
        $c = Db::one("SELECT id, std FROM gf_categories WHERE workspace_id = ? AND type = 'receita' AND (std = ? OR name = ?) ORDER BY std IS NULL LIMIT 1", [$ws, self::CATEGORY, self::CATEGORY]);
        return $c['id'] ?? Ledger::saveItem('categoria', $ws, 0, 0, ['type' => 'receita', 'name' => self::CATEGORY, 'std' => self::CATEGORY]);
    }

    /** Para os depósitos e descarta os que ainda não caíram e ninguém editou. Chame dentro de Db::tx. */
    public static function stop(int $ws, int $account): void
    {
        if ($r = self::deposit($ws, $account, true)) {
            Db::run('DELETE FROM gf_entries WHERE recurring_id = ? AND paid = 0 AND version = 1 AND deleted_at IS NULL AND date > ?', [$r['id'], Month::today()]);
            Db::run('UPDATE gf_recurring SET active = 0, generated_until = LEAST(generated_until, ?), version = version + 1 WHERE id = ?', [Month::add(Month::current(), -1), $r['id']]);
        }
    }

    /** Volta a depositar, sem criar os meses em que ficou parado. Chame dentro de Db::tx. */
    public static function resume(int $ws, int $account): void
    {
        if ($r = self::deposit($ws, $account, true)) {
            Db::run('UPDATE gf_recurring SET active = 1, generated_until = GREATEST(generated_until, ?), version = version + 1 WHERE id = ?', [Month::add(Month::current(), -1), $r['id']]);
        }
    }
}
