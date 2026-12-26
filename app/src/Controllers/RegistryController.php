<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Categories, Db, Ledger, Money, Month, RateLimit, Request, Session, UserError, View, Workspaces};

/** Contas, cartões, contas fixas e categorias. */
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

    private function act(callable $fn, int $ws, string $route, string $ok): void
    {
        $q = ['e' => $ws];
        try {
            $text = $fn();
            Session::flash('ok', is_string($text) ? $text : $ok);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            if (Request::int('id') && Request::raw('toggle') === '') {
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
        $w = $this->space('leitor');
        $this->page('conta', 'contas', t('Contas'), ['balances' => Ledger::balances($w['id'], Month::today(), true)]);
    }

    public function saveAccount(): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w): void {
            $id = Request::int('id');
            $d = ['name' => Request::name('name', 'o nome', 60), 'kind' => Request::text('kind'), 'opening_cents' => Money::parse(Request::text('opening') ?: '0', true, true), 'opening_date' => Month::date(Request::text('opening_date'))];
            if (!in_array($d['kind'], ['corrente', 'poupanca', 'dinheiro', 'outra'], true)) {
                throw new UserError('Escolha o tipo da conta.');
            }
            Db::tx(static function () use ($w, $id, $d): void {
                if ($id && Db::value('SELECT 1 FROM gf_entries WHERE workspace_id = ? AND (account_id = ? OR to_account_id = ?) AND date < ? AND deleted_at IS NULL LIMIT 1', [$w['id'], $id, $id, $d['opening_date']])) {
                    throw new UserError('Já há lançamentos antes desta data. Escolha uma data de início anterior a eles.');
                }
                Ledger::saveItem('conta', $w['id'], $id, Request::int('version'), $d);
                Audit::log($id ? 'conta.alterada' : 'conta.criada', Auth::user(), $w['id'], t('{nome}, saldo inicial {valor}', ['nome' => $d['name'], 'valor' => 'R$ ' . Money::plain($d['opening_cents'])]));
            });
        }, $w['id'], 'contas', t('Conta salva.'));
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
        $this->page('cartao', 'cartoes', t('Cartões'), compact('current', 'used'));
    }

    public function saveCard(): void
    {
        $w = $this->space('editor');
        $this->act(static function () use ($w): void {
            $id = Request::int('id');
            $limit = Request::text('limit');
            $d = ['name' => Request::name('name', 'o nome', 60), 'closing_day' => Request::int('closing_day'), 'due_day' => Request::int('due_day'), 'limit_cents' => $limit === '' ? null : Money::parse($limit)];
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
        $names = [];
        foreach (['conta' => 'c', 'cartao' => 'k', 'categoria' => 'g'] as $what => $p) {
            foreach (Ledger::items($what, $w['id']) as $i) {
                $names[$p . $i['id']] = $i['name'];
            }
        }
        $this->page('fixa', 'fixas', t('Contas fixas'), [
            'names' => $names,
            'accounts' => Ledger::items('conta', $w['id'], false), 'cards' => Ledger::items('cartao', $w['id'], false), 'categories' => Ledger::items('categoria', $w['id'], false),
            'people' => Db::all('SELECT u.id, u.name FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? ORDER BY u.name', [$w['id']]),
            'type' => Request::query('tipo') === 'receita' ? 'receita' : 'despesa',
        ]);
    }

    public function saveRecurring(): void
    {
        $w = $this->space('editor');
        $id = Request::int('id');
        $this->act(static fn (): string => Ledger::saveRecurring($w['id'], $id), $w['id'], 'fixas', '');
    }

    public function toggleRecurring(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => Ledger::toggleRecurring($w['id'], Request::int('id')), $w['id'], 'fixas', t('Situação alterada.'));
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
        $route = ['conta' => 'contas', 'cartao' => 'cartoes', 'categoria' => 'categorias', 'emprestimo' => 'emprestimos', 'investimento' => 'investimentos'][$what] ?? throw \Gf\HttpError::notFound();
        $this->act(static fn () => Db::tx(static function () use ($w, $what): void {
            $i = Ledger::item($what, $w['id'], Request::int('id'), true);
            $on = !$i['archived'];
            if ($on) {
                $col = ['conta' => 'account_id', 'cartao' => 'card_id', 'categoria' => 'category_id'][$what] ?? null;
                if ($col && Db::value("SELECT 1 FROM gf_recurring WHERE workspace_id = ? AND $col = ? AND active = 1 LIMIT 1", [$w['id'], $i['id']])) {
                    throw new UserError('Há contas fixas ativas que usam este cadastro. Encerre ou altere essas contas antes.');
                }
                if ($what === 'conta' && (Ledger::balances($w['id'], '2099-12-31', false)[$i['id']] ?? 0) !== 0) {
                    throw new UserError('O saldo desta conta não está zerado. Transfira o valor para outra conta antes de arquivar.');
                }
            }
            Ledger::saveItem($what, $w['id'], $i['id'], Request::int('version'), ['archived' => (int) $on]);
            Audit::log($on ? 'cadastro.arquivado' : 'cadastro.reativado', Auth::user(), $w['id'], $i['name']);
        }), $w['id'], $route, t('Situação alterada.'));
    }
}
