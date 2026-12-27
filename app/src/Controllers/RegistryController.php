<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Categories, CoinCost, Currency, Db, HttpError, Ledger, Money, Month, Quotes, RateLimit, Request, Session, UserError, View, Voucher, Workspaces};

/** Contas, carteiras, cartões, vale-alimentação, contas fixas e categorias. */
final class RegistryController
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

    /** @param array<string,mixed> $back endereço da volta depois de um erro; vazio, o do formulário de edição */
    private function act(callable $fn, int $ws, string $route, string $ok, array $back = []): void
    {
        $q = ['e' => $ws];
        try {
            $text = $fn();
            Session::flash('ok', is_string($text) ? $text : $ok);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            if ($back) {
                $q += $back;
            } elseif (Request::int('id') && Request::raw('toggle') === '') {
                $q['editar'] = Request::int('id');
            }
        }
        App::redirect($route, $q);
    }

    private function page(string $what, string $tpl, string $title, array $x = []): void
    {
        $w = $this->space('leitor');
        $id = Request::int('editar');
        $canEdit = $w['role'] !== 'leitor';
        View::show($tpl, $title, $x + [
            'w' => $w, 'tab' => $tpl, 'canEdit' => $canEdit,
            'list' => Ledger::items($what, $w['id']), 'edit' => $canEdit && $id ? Ledger::item($what, $w['id'], $id) : null,
        ]);
    }

    public function accounts(): void
    {
        $this->accountPage(false);
    }

    public function wallets(): void
    {
        $this->accountPage(true);
    }

    /** Contas, carteiras e vales ficam na mesma tabela, e cada página mostra só os seus. */
    private function accountPage(bool $wallets): void
    {
        $w = $this->space('leitor');
        $of = static fn (array $a): bool => !Voucher::is($a) && in_array($a['kind'], Ledger::WALLETS, true) === $wallets;
        $id = Request::int('editar');
        if ($id && !$of(Ledger::item('conta', $w['id'], $id))) {
            throw HttpError::notFound();
        }
        $costs = [];
        $coins = $wallets ? CoinCost::inSpace($w['id']) : [];
        if ($coins) {
            Quotes::refresh();
        }
        foreach ($coins as $c) {
            $h = CoinCost::history($w['id'], $c, Month::today());
            foreach ($h['held'] as $k => $x) {
                $costs[$k] = ['cents' => $x['cost'], 'missing' => $h['missing'] > 0 && $x['qty'] > 0];
            }
        }
        $this->page('conta', $wallets ? 'carteiras' : 'contas', t($wallets ? 'Carteiras' : 'Contas'), [
            'quotes' => $coins ? Quotes::of($coins) : null, 'sold' => CoinCost::monthly($coins ? CoinCost::sales($w['id'], Month::current(), Month::today()) : [])[Month::current()] ?? ['cents' => 0, 'missing' => 0],
            'costs' => $costs, 'balances' => Ledger::balances($w['id'], Month::today(), true), 'list' => array_values(array_filter(Ledger::items('conta', $w['id']), $of)),
        ]);
    }

    /** Custo de aquisição de uma criptomoeda: a situação de hoje e cada movimento. */
    public function crypto(): void
    {
        $w = $this->space('leitor');
        $coins = CoinCost::inSpace($w['id']);
        $cur = Request::query('moeda');
        if (!in_array($cur, $coins, true)) {
            throw HttpError::notFound();
        }
        $id = $w['role'] !== 'leitor' ? Request::int('custo') : 0;
        $form = $id ? Ledger::entry($w['id'], $id) : null;
        if ($form && CoinCost::column($form) === null) {
            throw HttpError::notFound();
        }
        Quotes::refresh();
        $names = [];
        foreach (Ledger::items('conta', $w['id']) as $a) {
            $names['c' . $a['id']] = $a['name'];
        }
        foreach (Ledger::items('emprestimo', $w['id']) as $l) {
            $names['l' . $l['id']] = t('Empréstimo para {nome}', ['nome' => $l['name']]);
        }
        View::show('cripto', t('Custo de {cripto}', ['cripto' => Currency::label($cur)]), [
            'w' => $w, 'tab' => 'carteiras', 'canEdit' => $w['role'] !== 'leitor', 'coins' => $coins, 'all' => count($coins), 'cur' => $cur, 'quotes' => Quotes::of([$cur]),
            'h' => CoinCost::history($w['id'], $cur, Month::today()), 'names' => $names, 'form' => $form,
        ]);
    }

    /** Total vendido em cada mês, para o limite de isenção. */
    public function sales(): void
    {
        $w = $this->space('leitor');
        if (!CoinCost::inSpace($w['id'])) {
            throw HttpError::notFound();
        }
        $all = CoinCost::sales($w['id'], '2000-01-01', Month::today());
        $now = (int) date('Y');
        $years = range($now, $all ? (int) substr($all[array_key_last($all)]['date'], 0, 4) : $now);
        $y = in_array(Request::int('ano'), $years, true) ? Request::int('ano') : $now;
        $rows = array_values(array_filter($all, static fn (array $s): bool => str_starts_with($s['date'], "$y-")));
        View::show('vendas', t('Vendas de criptomoedas em {ano}', ['ano' => $y]), [
            'w' => $w, 'tab' => 'carteiras', 'canEdit' => $w['role'] !== 'leitor', 'y' => $y, 'years' => $years, 'rows' => $rows, 'months' => CoinCost::monthly($rows),
        ]);
    }

    public function saveCost(): void
    {
        $w = $this->space('editor');
        $e = Ledger::entry($w['id'], Request::int('id'));
        $q = ['e' => $w['id'], 'moeda' => CoinCost::column($e) === 'cost_cents' ? $e['to_currency'] ?? $e['currency'] : $e['currency']];
        try {
            CoinCost::setCost($w['id'], $e, Request::int('version'));
            Session::flash('ok', t('Valor salvo.'));
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            $q['custo'] = $e['id'];
        }
        App::redirect('cripto', $q);
    }

    /** Tipo e moeda de uma carteira nova. @return array{kind:string,currency:string} */
    private static function newWallet(): array
    {
        if (Request::raw('cripto') !== '1') {
            return ['kind' => 'carteira', 'currency' => Currency::needed()];
        }
        $code = Request::text('moeda');
        return ['kind' => 'cripto', 'currency' => Currency::isCrypto($code) ? $code : throw new UserError('Escolha uma das criptomoedas da lista.')];
    }

    public function saveAccount(): void
    {
        $this->storeAccount(false);
    }

    public function saveWallet(): void
    {
        $this->storeAccount(true);
    }

    private function storeAccount(bool $wallet): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w, $wallet): void {
            $id = Request::int('id');
            $old = $id ? Ledger::item('conta', $w['id'], $id) : null;
            if ($old && (Voucher::is($old) || in_array($old['kind'], Ledger::WALLETS, true) !== $wallet)) {
                throw HttpError::notFound();
            }
            // A moeda é a do momento da criação. O que vier no formulário para uma conta que já existe é ignorado, e o tipo da carteira também.
            $kind = $wallet ? ($old ? ['kind' => $old['kind'], 'currency' => $old['currency']] : self::newWallet())
                : ['kind' => Request::text('kind'), 'currency' => $old['currency'] ?? Currency::needed()];
            $d = ['name' => Request::name('name', 'o nome', 60), ...$kind, 'opening_cents' => Money::parse(Request::text('opening') ?: '0', $kind['currency'], true, true), 'opening_date' => Month::date(Request::text('opening_date'))];
            $d['opening_cost_cents'] = $d['kind'] === 'cripto' && $wallet ? CoinCost::read('opening_cost') : null;
            if (!$wallet && !in_array($d['kind'], ['corrente', 'poupanca', 'dinheiro', 'outra'], true)) {
                throw new UserError('Escolha o tipo da conta.');
            }
            Db::tx(static function () use ($w, $id, $d, $wallet): void {
                if ($id && Db::value('SELECT 1 FROM gf_entries WHERE workspace_id = ? AND (account_id = ? OR to_account_id = ?) AND date < ? AND deleted_at IS NULL LIMIT 1', [$w['id'], $id, $id, $d['opening_date']])) {
                    throw new UserError('Já há lançamentos antes desta data. Escolha uma data de início anterior a eles.');
                }
                Ledger::saveItem('conta', $w['id'], $id, Request::int('version'), $d);
                Audit::log(($wallet ? 'carteira.' : 'conta.') . ($id ? 'alterada' : 'criada'), Auth::user(), $w['id'], t('{nome}, saldo inicial {valor}', ['nome' => $d['name'], 'valor' => Money::format($d['opening_cents'], $d['currency'])])
                    . ($d['opening_cost_cents'] === null ? '' : ', ' . t('custo de {valor}', ['valor' => Money::format($d['opening_cost_cents'], 'BRL')])));
            });
        }, $w['id'], $wallet ? 'carteiras' : 'contas', t($wallet ? 'Carteira salva.' : 'Conta salva.'));
    }

    public function cards(): void
    {
        $w = $this->space('leitor');
        Ledger::generate($w['id'], Month::add(Month::current(), 1));
        $current = [];
        $used = [];
        $all = Ledger::invoices($w['id'], '2000-01-01', '2099-12-01');
        foreach (Ledger::items('cartao', $w['id']) as $c) {
            $m = Month::invoice(Month::today(), $c['closing_day'], $c['due_day']);
            $mine = array_filter($all, static fn (array $i): bool => $i['card_id'] === $c['id']);
            $now = array_filter($mine, static fn (array $i): bool => $i['month'] === $m);
            $current[$c['id']] = ['month' => $m, 'total' => array_sum(array_column($now, 'total'))];
            $used[$c['id']] = array_sum(array_map(static fn (array $i): int => max(0, $i['open']), $mine));
        }
        $vouchers = Voucher::all($w['id']);
        $id = $w['role'] !== 'leitor' ? Request::int('vale') : 0;
        $voucher = $id ? (array_column($vouchers, null, 'id')[$id] ?? throw HttpError::notFound()) : null;
        $this->page('cartao', 'cartoes', t('Cartões'), compact('current', 'used', 'vouchers', 'voucher') + [
            'balances' => Ledger::balances($w['id'], Month::today(), true), 'isVoucher' => $voucher || Request::query('tipo') === 'vale',
        ]);
    }

    public function saveVoucher(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        $this->act(static fn () => Voucher::save($w['id'], $id), $w['id'], 'cartoes', t('Vale-alimentação salvo.'), $id ? ['vale' => $id] : ['tipo' => 'vale']);
    }

    public function saveCard(): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w): void {
            $id = Request::int('id');
            $limit = Request::text('limit');
            $currency = $id ? Ledger::item('cartao', $w['id'], $id)['currency'] : Currency::needed();
            $d = ['name' => Request::name('name', 'o nome', 60), 'closing_day' => Request::int('closing_day'), 'due_day' => Request::int('due_day'), 'limit_cents' => $limit === '' ? null : Money::parse($limit, $currency), 'currency' => $currency];
            if ($d['closing_day'] < 1 || $d['closing_day'] > 31 || $d['due_day'] < 1 || $d['due_day'] > 31) {
                throw new UserError('Os dias de fechamento e vencimento precisam ser de 1 a 31.');
            }
            Db::tx(static function () use ($w, $id, $d): void {
                Ledger::saveItem('cartao', $w['id'], $id, Request::int('version'), $d);
                Audit::log($id ? 'cartao.alterado' : 'cartao.criado', Auth::user(), $w['id'], t('{nome}, fecha dia {fecha}, vence dia {vence}', ['nome' => $d['name'], 'fecha' => $d['closing_day'], 'vence' => $d['due_day']]));
            });
        }, $w['id'], 'cartoes', t('Cartão salvo.'));
    }

    public function recurring(): void
    {
        $w = $this->space('leitor');
        // O depósito do vale-alimentação é tratado em Cartões.
        $list = array_values(array_filter(Ledger::items('fixa', $w['id']), static fn (array $r): bool => !Voucher::isDeposit($w['id'], $r['id'])));
        if (Voucher::isDeposit($w['id'], Request::int('editar'))) {
            throw HttpError::notFound();
        }
        $type = Request::query('tipo') === 'receita' ? 'receita' : 'despesa';
        $used = array_column($list, 'type', 'id')[Request::int('editar')] ?? $type;
        $names = $currencies = [];
        foreach (['conta' => 'c', 'cartao' => 'k', 'categoria' => 'g'] as $what => $p) {
            foreach (Ledger::items($what, $w['id']) as $i) {
                $names[$p . $i['id']] = $i['name'];
                $currencies[$p . $i['id']] = $i['currency'] ?? '';
            }
        }
        $this->page('fixa', 'fixas', t('Contas fixas'), [
            'list' => $list, 'names' => $names, 'currencies' => $currencies,
            'accounts' => $used === 'receita' ? Ledger::accountsIn($w['id']) : Ledger::items('conta', $w['id'], false), 'cards' => Ledger::items('cartao', $w['id'], false), 'categories' => Ledger::items('categoria', $w['id'], false),
            'people' => Db::all('SELECT u.id, u.name FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? ORDER BY u.name', [$w['id']]),
            'type' => $type,
        ]);
    }

    /** Id da conta fixa do formulário. O depósito de um vale não é alterado por aqui. */
    private function fixed(int $ws): int
    {
        $id = Request::int('id');
        return Voucher::isDeposit($ws, $id) ? throw HttpError::notFound() : $id;
    }

    public function saveRecurring(): void
    {
        $w = $this->space('editor');
        $id = $this->fixed($w['id']);
        $this->act(static fn (): string => Ledger::saveRecurring($w['id'], $id), $w['id'], 'fixas', '');
    }

    public function toggleRecurring(): void
    {
        $w = $this->space('editor');
        $id = $this->fixed($w['id']);
        $this->act(static fn () => Ledger::toggleRecurring($w['id'], $id), $w['id'], 'fixas', t('Situação alterada.'));
    }

    public function categories(): void
    {
        $this->page('categoria', 'categorias', t('Categorias'));
    }

    public function saveCategory(): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w): void {
            $id = Request::int('id');
            $name = Request::name('name', 'o nome', 60);
            $type = $id ? Ledger::item('categoria', $w['id'], $id)['type'] : (Request::text('type') === 'receita' ? 'receita' : 'despesa');
            $d = ['type' => $type] + Categories::columns($type, $name);
            Db::tx(static function () use ($w, $id, $d, $name): void {
                Ledger::saveItem('categoria', $w['id'], $id, Request::int('version'), $d);
                Audit::log($id ? 'categoria.alterada' : 'categoria.criada', Auth::user(), $w['id'], $name);
            });
        }, $w['id'], 'categorias', t('Categoria salva.'));
    }

    /** Arquiva ou reativa. O cadastro some das opções, mas os lançamentos antigos ficam. */
    public function archive(): void
    {
        $w = $this->space('editor');
        $what = Request::text('what');
        $route = ['conta' => 'contas', 'cartao' => 'cartoes', 'categoria' => 'categorias', 'emprestimo' => 'emprestimos', 'investimento' => 'investimentos'][$what] ?? throw HttpError::notFound();
        $kind = $what === 'conta' ? Ledger::item('conta', $w['id'], Request::int('id'))['kind'] : '';
        $vale = $kind === Voucher::KIND;
        $route = $vale ? 'cartoes' : (in_array($kind, Ledger::WALLETS, true) ? 'carteiras' : $route);
        $this->act(static fn () => Db::tx(static function () use ($w, $what, $vale): void {
            $i = Ledger::item($what, $w['id'], Request::int('id'), true);
            $on = !$i['archived'];
            if ($vale) {
                $on ? Voucher::stop($w['id'], $i['id']) : Voucher::resume($w['id'], $i['id']);
            }
            if ($on) {
                $col = ['conta' => 'account_id', 'cartao' => 'card_id', 'categoria' => 'category_id'][$what] ?? null;
                if ($col && Db::value("SELECT 1 FROM gf_recurring WHERE workspace_id = ? AND $col = ? AND active = 1 LIMIT 1", [$w['id'], $i['id']])) {
                    throw new UserError('Há contas fixas ativas que usam este cadastro. Encerre ou altere essas contas antes.');
                }
                if ($what === 'conta' && (Ledger::balances($w['id'], '2099-12-31', false)[$i['id']] ?? 0) !== 0) {
                    throw new UserError($vale ? 'O saldo deste vale não está zerado. Lance a diferença como despesa ou receita antes de arquivar.' : 'O saldo desta conta não está zerado. Transfira o valor para outra conta antes de arquivar.');
                }
            }
            Ledger::saveItem($what, $w['id'], $i['id'], Request::int('version'), ['archived' => (int) $on]);
            Audit::log($on ? 'cadastro.arquivado' : 'cadastro.reativado', Auth::user(), $w['id'], $i['name']);
        }), $w['id'], $route, t('Situação alterada.'));
    }
}
