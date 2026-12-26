<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Backup, Db, HttpError, Ledger, Money, Month, RateLimit, Request, Session, UserError, View, Workspaces};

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
        $end = Month::last($m);
        $all = Ledger::invoices($w['id'], '2000-01-01', $m);
        $open = array_sum(array_map(static fn (array $i): int => max(0, $i['open']), $all));
        $accounts = Ledger::items('conta', $w['id']);
        $f = ['conta' => Request::int('conta'), 'categoria' => Request::int('categoria'), 'pessoa' => Request::int('pessoa')];
        // Com uma conta escolhida, os saldos são só dela. As faturas em aberto ainda não têm conta, então ficam fora.
        $sum = static fn (string $until, bool $paid): int => array_sum($f['conta'] ? [Ledger::balances($w['id'], $until, $paid)[$f['conta']] ?? 0] : Ledger::balances($w['id'], $until, $paid));
        $before = array_sum(array_map(static fn (array $i): int => $i['month'] < $m ? max(0, $i['open']) : 0, $all));
        $undo = Session::get('undo');
        if ($undo) {
            Session::set('undo', null);
        }
        View::show('month', $w['name'], [
            'w' => $w, 'tab' => 'mes', 'm' => $m, 'canEdit' => $w['role'] !== 'leitor',
            'totals' => Ledger::totals($w['id'], $m, $f['conta'], $f['categoria'], $f['pessoa']),
            'today' => $sum(Month::today(), true), 'open' => $open,
            'start' => $sum(Month::last(Month::add($m, -1)), $m <= $now) - ($m > $now && !$f['conta'] ? $before : 0),
            'end' => $m < $now ? $sum($end, true) : $sum($end, false) - ($f['conta'] ? 0 : $open),
            'past' => $m < $now,
            'balances' => Ledger::balances($w['id'], Month::today(), true),
            'invoices' => array_filter($all, static fn (array $i): bool => $i['month'] === $m),
            'lateInvoices' => $m === $now ? array_filter($all, static fn (array $i): bool => $i['month'] < $m && $i['open'] > 0) : [],
            'late' => $m === $now ? Ledger::overdue($w['id']) : [],
            'rows' => Ledger::month($w['id'], $m, $f['conta'], $f['categoria'], $f['pessoa']),
            'accounts' => $accounts, 'categories' => Ledger::items('categoria', $w['id']), 'people' => $this->people($w['id']), 'f' => $f,
            'undo' => is_array($undo) && $undo[0] === $w['id'] ? $undo[1] : null,
            'oldBackup' => $w['role'] === 'admin' && $m === $now && Backup::overdue($w['id']),
            'empty' => !array_filter($accounts, static fn (array $a): bool => !$a['archived']),
        ]);
    }

    /** @return list<array<string,mixed>> */
    private function people(int $ws): array
    {
        return Db::all('SELECT u.id, u.name FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? ORDER BY u.name', [$ws]);
    }

    /** @param array<string,mixed> $v @param array<string,mixed> $x */
    private function form(array $w, string $type, array $v, array $x = [], int $status = 200): void
    {
        $keep = static fn (array $list, ?int $id): array => array_values(array_filter($list, static fn (array $i): bool => !$i['archived'] || $i['id'] === $id));
        $old = $x['old'] ?? null;
        View::show('entry', t($old ? 'Editar lançamento' : 'Novo lançamento'), $x + [
            'w' => $w, 'tab' => 'mes', 'type' => $type, 'v' => $v, 'old' => null, 'error' => null, 'conflict' => null,
            'accounts' => array_values(array_filter(Ledger::items('conta', $w['id']), static fn (array $i): bool => !$i['archived'] || ($old && in_array($i['id'], [$old['account_id'], $old['to_account_id']], true)))),
            'cards' => $keep(Ledger::items('cartao', $w['id']), $old['card_id'] ?? null),
            'categories' => array_values(array_filter($keep(Ledger::items('categoria', $w['id']), $old['category_id'] ?? null), static fn (array $c): bool => $c['type'] === $type)),
            'people' => $this->people($w['id']),
            'suggestions' => $type === 'transferencia' ? [] : Ledger::suggestions($w['id'], $type),
        ], $status);
    }

    /** Valores digitados, para o formulário não voltar vazio depois de um erro. */
    private function typed(): array
    {
        $v = [];
        foreach (['date', 'description', 'amount', 'where', 'from', 'to', 'category', 'person', 'invoice', 'parts', 'first', 'amount_is', 'paid', 'scope'] as $k) {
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
        Session::flash('ok', $n === 1 ? t('Lançamento salvo.') : t('{n} parcelas criadas.', ['n' => $n]));
        if (Request::raw('again') === '1') {
            App::redirect('lancamento.novo', ['e' => $w['id'], 'tipo' => $type, 'data' => Request::text('date'), 'onde' => Request::text('where')]);
            return;
        }
        $last = Db::one('SELECT card_id, invoice_month, date FROM gf_entries WHERE workspace_id = ? AND updated_by = ? ORDER BY id DESC LIMIT 1', [$w['id'], Session::userId()]);
        if ($last['card_id'] !== null && $n > 1) {
            $last['invoice_month'] = Month::add($last['invoice_month'], 1 - $n);
        }
        $this->goTo($w['id'], $last);
    }

    public function edit(): void
    {
        $w = $this->space('editor');
        $e = $this->editable($w['id']);
        $this->form($w, $e['type'], $this->values($e), ['old' => $e, 'version' => $e['version']]);
    }

    private function editable(int $ws): array
    {
        $e = Ledger::entry($ws, Request::int('id'));
        return in_array($e['type'], ['receita', 'despesa', 'transferencia'], true) ? $e : throw HttpError::notFound();
    }

    private function values(array $e): array
    {
        return [
            'date' => $e['date'], 'description' => $e['description'], 'amount' => Money::plain($e['amount_cents']),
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
            if (Ledger::update($w['id'], $old, $version)) {
                Session::flash('ok', t('Lançamento salvo.'));
                $this->goTo($w['id'], Ledger::entry($w['id'], $old['id']));
                return;
            }
        } catch (UserError $e) {
            $this->form($w, $old['type'], $this->typed(), ['old' => $old, 'version' => $version, 'error' => $e->getMessage()], 422);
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
            Ledger::delete($w['id'], $e, Request::int('version'));
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            !$simple ? $this->goTo($w['id'], $e) : App::redirect('lancamento', ['e' => $w['id'], 'id' => $e['id']]);
            return;
        }
        Session::flash('ok', t($e['type'] === 'fatura' ? 'Pagamento excluído.' : ($simple ? 'Lançamento excluído.' : 'Movimento excluído.')));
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
            Session::flash('ok', t('Lançamento restaurado.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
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
        $inv = Ledger::invoices($w['id'], $m, $m, $card['id'])[0] ?? ['total' => 0, 'paid' => 0, 'open' => 0, 'due' => Month::day($m, $card['due_day'])];
        View::show('invoice', $card['name'], [
            'w' => $w, 'tab' => 'cartoes', 'card' => $card, 'm' => $m, 'inv' => $inv, 'rows' => Ledger::invoiceEntries($w['id'], $card['id'], $m),
            'accounts' => Ledger::items('conta', $w['id'], false), 'canEdit' => $w['role'] !== 'leitor',
        ]);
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
