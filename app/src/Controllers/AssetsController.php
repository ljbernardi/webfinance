<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Assets, Audit, Auth, Currency, Db, HttpError, Ledger, RateLimit, Request, Session, Sheet, UserError, Workspaces};

final class AssetsController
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

    /** Volta à página do item, ou à lista quando ele não chegou a ser criado. */
    private function act(callable $fn, int $ws, string $route, string $list, string $ok): void
    {
        $id = Request::int('id');
        try {
            $new = $fn();
            $id = is_int($new) ? $new : $id;
            Session::flash('ok', $ok);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect($id ? $route : $list, ['e' => $ws] + ($id ? ['id' => $id] : []));
    }

    public function loans(): void
    {
        $w = $this->space('leitor');
        Sheet::show('emprestimos', t('Empréstimos'), ['w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'list' => Assets::loans($w['id']), 'accounts' => Ledger::accountsIn($w['id'])]);
    }

    public function loan(): void
    {
        $w = $this->space('leitor');
        $l = Assets::loans($w['id'], Request::int('id') ?: -1)[0] ?? throw HttpError::notFound();
        Sheet::show('emprestimo', $l['name'], ['w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'l' => $l, 'moves' => Assets::moves($w['id'], 'loan_id', $l['id']), 'accounts' => Ledger::accountsIn($w['id'], $l['currency'])]);
    }

    public function createLoan(): void
    {
        $w = $this->space('editor');
        $this->act(static fn (): int => Assets::createLoan($w['id']), $w['id'], 'emprestimo', 'emprestimos', t('Empréstimo salvo.'));
    }

    public function saveLoan(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => Db::tx(static function () use ($w): void {
            $id = Ledger::item('emprestimo', $w['id'], Request::int('id'))['id'];
            $name = Request::name('name', 'o nome da pessoa ou do banco', 60);
            Ledger::saveItem('emprestimo', $w['id'], $id, Request::int('version'), ['name' => $name, 'note' => mb_substr(Request::text('note'), 0, 200)]);
            Audit::log('emprestimo.alterado', Auth::user(), $w['id'], $name);
        }), $w['id'], 'emprestimo', 'emprestimos', t('Empréstimo salvo.'));
    }

    public function moveLoan(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => Assets::moveLoan($w['id'], Request::int('id')), $w['id'], 'emprestimo', 'emprestimos', t('Movimento registrado.'));
    }

    public function investments(): void
    {
        $w = $this->space('leitor');
        Sheet::show('investimentos', t('Investimentos'), ['w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'list' => Assets::investments($w['id'])]);
    }

    public function investment(): void
    {
        $w = $this->space('leitor');
        $i = Assets::investments($w['id'], Request::int('id') ?: -1)[0] ?? throw HttpError::notFound();
        Sheet::show('investimento', $i['name'], ['w' => $w, 'canEdit' => $w['role'] !== 'leitor', 'i' => $i, 'moves' => Assets::moves($w['id'], 'investment_id', $i['id']),
            'values' => Db::all('SELECT date, value_cents FROM gf_investment_values WHERE investment_id = ? ORDER BY date DESC LIMIT 24', [$i['id']]), 'accounts' => Ledger::accountsIn($w['id'], $i['currency'])]);
    }

    public function saveInvestment(): void
    {
        $w = $this->space('editor');
        $this->act(static fn (): int => Db::tx(static function () use ($w): int {
            $id = Request::int('id');
            $d = ['name' => Request::name('name', 'o nome', 60), 'kind' => Request::text('kind'), 'owner' => mb_substr(Request::text('owner'), 0, 60)];
            if (!in_array($d['kind'], ['renda_fixa', 'acoes', 'fundo', 'previdencia', 'consorcio', 'outro'], true)) {
                throw new UserError('Escolha o tipo do investimento.');
            }
            if (!$id) {
                $d['currency'] = Currency::needed();
            }
            $new = Ledger::saveItem('investimento', $w['id'], $id, Request::int('version'), $d);
            Audit::log($id ? 'investimento.alterado' : 'investimento.criado', Auth::user(), $w['id'], $d['name']);
            return $new;
        }), $w['id'], 'investimento', 'investimentos', t('Investimento salvo.'));
    }

    public function moveInvestment(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => Assets::moveInvestment($w['id'], Request::int('id')), $w['id'], 'investimento', 'investimentos', t('Movimento registrado.'));
    }

    public function setValue(): void
    {
        $w = $this->space('editor');
        $this->act(static fn () => Assets::setValue($w['id'], Request::int('id')), $w['id'], 'investimento', 'investimentos', t('Valor atualizado.'));
    }
}
