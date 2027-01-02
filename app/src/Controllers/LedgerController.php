<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, AskFirst, Backup, Currency, Db, HttpError, Ledger, Money, Month, RateLimit, Reminders, Request, Session, Sheet, UserError, View, Voucher, Workspaces};

final class LedgerController
{
    /** @return array<string,mixed> */
    private function space(string $role): array
    {
        $w = Workspaces::access(Request::int('e'), $role);
        if (Request::method() === 'POST') {
            RateLimit::hit('gravar:' . Session::userId(), 1200, 3600);
        }
        return $w;
    }

    private function monthParam(): string
    {
        return min(Month::parse(Request::query('mes')) ?? Month::current(), Month::add(Month::current(), 12));
    }

    /** Volta para onde o lançamento aparece: a fatura, se for do cartão, ou o mês. */
    private function goTo(int $ws, array $e): void
    {
        if ($e['loan_id'] ?? $e['investment_id'] ?? null) {
            App::redirect($e['loan_id'] ? 'emprestimo' : 'investimento', ['e' => $ws, 'id' => $e['loan_id'] ?? $e['investment_id']]);
            return;
        }
        if ($e['card_id'] !== null) {
            App::redirect('fatura', ['e' => $ws, 'cartao' => $e['card_id'], 'mes' => substr($e['invoice_month'], 0, 7)]);
            return;
        }
        App::redirect('mes', ['e' => $ws, 'mes' => substr($e['date'], 0, 7)]);
    }

    public function month(): void
    {
        $w = $this->space('leitor');
        $m = $this->monthParam();
        Ledger::generate($w['id'], $m);
        $now = Month::current();
        $all = Ledger::invoices($w['id'], '2000-01-01', $m);
        $accounts = Ledger::items('conta', $w['id']);
        $f = ['conta' => Request::int('conta'), 'categoria' => Request::int('categoria'), 'pessoa' => Request::int('pessoa')];
        $of = array_column($accounts, 'currency', 'id');
        $list = isset($of[$f['conta']]) ? [$of[$f['conta']]] : Currency::inSpace($w['id']);
        // Cada moeda tem os próprios totais. Com uma conta escolhida, os saldos são só dela.
        // O vale-alimentação só paga comida, então fica fora do total e aparece em uma tabela própria.
        $vouchers = array_column(array_filter($accounts, Voucher::is(...)), null, 'id');
        $sum = static function (array $balances) use ($f, $of, $vouchers): array {
            $out = [];
            foreach ($balances as $id => $v) {
                if ($f['conta'] ? $id === $f['conta'] : !isset($vouchers[$id])) {
                    $out[$of[$id]] = ($out[$of[$id]] ?? 0) + $v;
                }
            }
            return $out;
        };
        $by = Ledger::balancesAt($w['id'], [[Month::last(Month::add($m, -1)), $m <= $now], [Month::last($m), $m < $now], [Month::today(), true]]);
        [$start, $end, $today] = array_map($sum, $by);
        foreach ($f['conta'] ? [] : $vouchers as $id => $a) {
            $x = (Ledger::totals($w['id'], $m, $id, $f['categoria'], $f['pessoa'])[$a['currency']] ?? ['in' => 0, 'out' => 0]) + ['start' => $by[0][$id] ?? 0, 'end' => $by[1][$id] ?? 0, 'today' => $by[2][$id] ?? 0];
            if (!$a['archived'] || array_filter($x)) {
                $vales[] = $x + $a;
            }
        }
        $totals = Ledger::totals($w['id'], $m, $f['conta'], $f['categoria'], $f['pessoa']);
        $figures = [];
        foreach ($list as $c) {
            $due = array_filter($all, static fn (array $i): bool => $i['currency'] === $c && $i['open'] > 0);
            $open = array_sum(array_column($due, 'open'));
            $before = array_sum(array_column(array_filter($due, static fn (array $i): bool => $i['month'] < $m), 'open'));
            // As faturas em aberto ainda não têm conta, então ficam fora quando há uma escolhida.
            $figures[$c] = ($totals[$c] ?? ['in' => 0, 'out' => 0]) + ['open' => $open, 'today' => $today[$c] ?? 0,
                'start' => ($start[$c] ?? 0) - ($m > $now && !$f['conta'] ? $before : 0),
                'end' => ($end[$c] ?? 0) - ($m < $now || $f['conta'] ? 0 : $open)];
        }
        $main = array_key_first($figures);
        $undo = Session::get('undo');
        if ($undo) {
            Session::set('undo', null);
        }
        Sheet::show('month', $w['name'], [
            'w' => $w, 'tab' => 'mes', 'm' => $m, 'canEdit' => $w['role'] !== 'leitor',
            'cur' => $main, 'sum' => $figures[$main], 'past' => $m < $now,
            'more' => array_filter($figures, static fn (array $x, string $c): bool => $c !== $main && (array_filter($x) || in_array($c, array_diff_key($of, $vouchers), true)), ARRAY_FILTER_USE_BOTH),
            'balances' => $by[2], 'vouchers' => $vales ?? [], 'onVoucher' => isset($vouchers[$f['conta']]),
            'invoices' => array_filter($all, static fn (array $i): bool => $i['month'] === $m),
            'lateInvoices' => $m === $now ? array_filter($all, static fn (array $i): bool => $i['month'] < $m && $i['open'] > 0) : [],
            'late' => $m === $now ? Ledger::overdue($w['id']) : [],
            'rows' => Ledger::month($w['id'], $m, $f['conta'], $f['categoria'], $f['pessoa']),
            'accounts' => $accounts, 'categories' => Ledger::items('categoria', $w['id']), 'people' => Workspaces::people($w['id']), 'f' => $f,
            'alerts' => Reminders::alerts($w['id']),
            'undo' => is_array($undo) && $undo[0] === $w['id'] ? $undo[1] : null,
            'oldBackup' => $w['role'] === 'admin' && $m === $now && Backup::overdue($w['id']),
            'empty' => !array_filter($accounts, static fn (array $a): bool => !$a['archived']),
        ], ucfirst(Month::label($m)));
    }

    /** @param array<string,mixed> $v @param array<string,mixed> $x */
    private function form(array $w, string $type, array $v, array $x = [], int $status = 200): void
    {
        $keep = static fn (array $list, ?int $id): array => array_values(array_filter($list, static fn (array $i): bool => !$i['archived'] || $i['id'] === $id));
        $old = $x['old'] ?? null;
        View::show('entry', t($old ? 'Editar lançamento' : 'Novo lançamento'), $x + [
            'w' => $w, 'tab' => 'mes', 'type' => $type, 'v' => $v, 'old' => null, 'error' => null, 'conflict' => null, 'ask' => false,
            'accounts' => array_values(array_filter(Ledger::items('conta', $w['id']), static fn (array $i): bool => ($type !== 'transferencia' || !Voucher::is($i)) && (!$i['archived'] || $old && in_array($i['id'], [$old['account_id'], $old['to_account_id']], true)))),
            'cards' => $keep(Ledger::items('cartao', $w['id']), $old['card_id'] ?? null),
            'categories' => array_values(array_filter($keep(Ledger::items('categoria', $w['id']), $old['category_id'] ?? null), static fn (array $c): bool => $c['type'] === $type)),
            'people' => Workspaces::people($w['id']),
            'suggestions' => $type === 'transferencia' ? [] : Ledger::suggestions($w['id'], $type),
        ], $status);
    }

    /** Valores digitados, para o formulário não voltar vazio depois de um erro. */
    private function typed(): array
    {
        $v = [];
        foreach (['date', 'description', 'amount', 'amount_to', 'cost', 'sale', 'where', 'from', 'to', 'category', 'person', 'invoice', 'parts', 'first', 'amount_is', 'paid', 'scope'] as $k) {
            $v[$k] = Request::text($k);
        }
        return $v;
    }

    private function type(string $t): string
    {
        return in_array($t, ['receita', 'despesa', 'transferencia'], true) ? $t : 'despesa';
    }

    public function newForm(): void
    {
        $w = $this->space('editor');
        $m = $this->monthParam();
        $date = Request::query('data') ?: ($m === Month::current() ? Month::today() : $m);
        $this->form($w, $this->type(Request::query('tipo')), ['date' => $date, 'where' => Request::query('onde'), 'person' => (string) Session::userId(), 'paid' => '1', 'parts' => '1', 'first' => '1']);
    }

    public function create(): void
    {
        $w = $this->space('editor');
        $type = $this->type(Request::text('type'));
        try {
            $n = Db::tx(static fn (): int => Ledger::create($w['id'], $type));
        } catch (UserError $e) {
            $this->form($w, $type, $this->typed(), ['error' => $e->getMessage()], 422);
            return;
        }
        $made = Db::all('SELECT card_id, invoice_month, date FROM gf_entries WHERE workspace_id = ? AND updated_by = ? ORDER BY id DESC LIMIT ' . $n, [$w['id'], Session::userId()]);
        Session::flash('ok', ($n === 1 ? t('Lançamento salvo.') : t('{n} parcelas criadas.', ['n' => $n])) . Ledger::paidNote($w['id'], $made));
        if (Request::raw('again') === '1') {
            App::redirect('lancamento.novo', ['e' => $w['id'], 'tipo' => $type, 'data' => Request::text('date'), 'onde' => Request::text('where')]);
            return;
        }
        $last = $made[0];
        if ($last['card_id'] !== null && $n > 1) {
            $last['invoice_month'] = Month::add($last['invoice_month'], 1 - $n);
        }
        $this->goTo($w['id'], $last);
    }

    public function edit(): void
    {
        $w = $this->space('editor');
        $e = $this->editable($w['id']);
        if ($e['vehicle_log_id'] !== null) {
            App::redirect('veiculo.registro', ['e' => $w['id'], 'id' => $e['vehicle_log_id']]);
            return;
        }
        $this->form($w, $e['type'], $this->values($e), ['old' => $e, 'version' => $e['version']]);
    }

    /** Aviso sobre as próximas parcelas que não mudaram. */
    private static function keptNote(int $n): string
    {
        return $n ? ' ' . t($n === 1 ? '1 parcela ficou como estava, porque a fatura dela já tem pagamento.' : '{n} parcelas ficaram como estavam, porque a fatura delas já tem pagamento.', ['n' => $n]) : '';
    }

    private function editable(int $ws): array
    {
        $e = Ledger::entry($ws, Request::int('id'));
        return in_array($e['type'], ['receita', 'despesa', 'transferencia'], true) ? $e : throw HttpError::notFound();
    }

    private function values(array $e): array
    {
        return [
            'date' => $e['date'], 'description' => $e['description'], 'amount' => Money::plain($e['amount_cents'], $e['currency']),
            'amount_to' => $e['to_amount_cents'] === null ? '' : Money::plain($e['to_amount_cents'], $e['to_currency']),
            'sale' => $e['sale_cents'] === null ? '' : Money::plain($e['sale_cents'], 'BRL'),
            'cost' => $e['cost_cents'] === null ? '' : Money::plain($e['cost_cents'], 'BRL'),
            'where' => $e['card_id'] !== null ? "k{$e['card_id']}" : "c{$e['account_id']}", 'from' => (string) $e['account_id'], 'to' => (string) $e['to_account_id'],
            'category' => (string) $e['category_id'], 'person' => (string) $e['person_id'], 'paid' => (string) $e['paid'],
            'invoice' => $e['invoice_month'] ? substr($e['invoice_month'], 0, 7) : '', 'scope' => 'uma',
        ];
    }

    public function save(): void
    {
        $w = $this->space('editor');
        $old = $this->editable($w['id']);
        $version = Request::int('version');
        try {
            $kept = Ledger::update($w['id'], $old, $version);
            if ($kept !== null) {
                Session::flash('ok', t('Lançamento salvo.') . self::keptNote($kept));
                $this->goTo($w['id'], Ledger::entry($w['id'], $old['id']));
                return;
            }
        } catch (UserError $e) {
            $this->form($w, $old['type'], $this->typed(), ['old' => $old, 'version' => $version, 'error' => $e->getMessage()], 422);
            return;
        } catch (AskFirst $e) {
            $this->form($w, $old['type'], $this->typed(), ['old' => $old, 'version' => $version, 'error' => $e->getMessage(), 'ask' => true], 422);
            return;
        }
        // Mantém o que foi digitado e mostra o que está salvo. Salvar de novo é uma escolha consciente.
        $now = $this->editable($w['id']);
        $this->form($w, $now['type'], $this->typed(), ['old' => $now, 'version' => $now['version'], 'conflict' => $now], 409);
    }

    public function delete(): void
    {
        $w = $this->space('editor');
        $e = Ledger::entry($w['id'], Request::int('id'));
        $simple = in_array($e['type'], ['receita', 'despesa', 'transferencia'], true);
        try {
            $kept = Ledger::delete($w['id'], $e, Request::int('version'));
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            !$simple ? $this->goTo($w['id'], $e) : App::redirect('lancamento', ['e' => $w['id'], 'id' => $e['id']]);
            return;
        } catch (AskFirst $x) {
            View::show('excluir-fatura', t('Excluir lançamento'), ['w' => $w, 'tab' => 'mes', 'title' => t('Excluir lançamento'), 'what' => Ledger::describe($e), 'list' => $x->list, 'route' => 'lancamento.excluir',
                'fields' => ['e' => $w['id'], 'id' => $e['id'], 'version' => Request::int('version'), 'scope' => Request::text('scope')], 'back' => App::url('lancamento', ['e' => $w['id'], 'id' => $e['id']])], 422);
            return;
        }
        Session::flash('ok', t($e['type'] === 'fatura' ? 'Pagamento excluído.' : ($simple ? 'Lançamento excluído.' : 'Movimento excluído.')) . self::keptNote($kept));
        if ($simple && Request::text('scope') !== 'proximas') {
            Session::set('undo', [$w['id'], $e['id']]);
        }
        if (!$simple) {
            $this->goTo($w['id'], $e);
            return;
        }
        App::redirect('mes', ['e' => $w['id'], 'mes' => substr($e['invoice_month'] ?? $e['date'], 0, 7)]);
    }

    public function restore(): void
    {
        $w = $this->space('editor');
        try {
            Ledger::restore($w['id'], Request::int('id'));
            Session::flash('ok', t('Lançamento restaurado.') . Ledger::paidNote($w['id'], [Ledger::entry($w['id'], Request::int('id'))]));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('mes', ['e' => $w['id']]);
            return;
        }
        $this->goTo($w['id'], Ledger::entry($w['id'], Request::int('id')));
    }

    public function settle(): void
    {
        $w = $this->space('editor');
        $e = Ledger::entry($w['id'], Request::int('id'));
        try {
            Ledger::settle($w['id'], $e, Request::int('version'));
            Session::flash('ok', t($e['type'] === 'receita' ? 'Marcado como recebido.' : 'Marcado como pago.'));
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
        }
        // Volta ao mês, de onde o botão foi usado, também quando é um investimento ou empréstimo.
        $this->goTo($w['id'], ['loan_id' => null, 'investment_id' => null] + Ledger::entry($w['id'], $e['id']));
    }

    public function invoice(): void
    {
        $w = $this->space('leitor');
        $card = Ledger::item('cartao', $w['id'], Request::int('cartao'));
        $m = Month::parse(Request::query('mes')) ?? Month::invoice(Month::today(), $card['closing_day'], $card['due_day']);
        Ledger::generate($w['id'], $m);
        $inv = Ledger::invoice($w['id'], $card, $m);
        Sheet::show('invoice', $card['name'], [
            'w' => $w, 'tab' => 'cartoes', 'card' => $card, 'm' => $m, 'inv' => $inv, 'rows' => Ledger::invoiceEntries($w['id'], $card['id'], $m),
            'accounts' => Ledger::accountsIn($w['id'], $card['currency']), 'canEdit' => $w['role'] !== 'leitor',
        ], t('Fatura {cartao}, {mes}', ['cartao' => $card['name'], 'mes' => Month::label($m)]));
    }

    public function pay(): void
    {
        $w = $this->space('editor');
        $m = Month::parse(Request::text('mes')) ?? throw HttpError::notFound();
        $card = Request::int('cartao');
        try {
            Ledger::payInvoice($w['id'], $card, $m);
            Session::flash('ok', t('Pagamento registrado.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('fatura', ['e' => $w['id'], 'cartao' => $card, 'mes' => substr($m, 0, 7)]);
    }
}
