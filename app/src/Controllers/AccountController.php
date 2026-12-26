<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Crypto, Db, RateLimit, Request, Session, UserError, View};

final class AccountController
{
    public function show(): void
    {
        $id = Session::userId();
        View::show('security', t('Segurança da conta'), [
            'left' => (int) Db::value('SELECT COUNT(*) FROM gf_recovery_codes WHERE user_id = ? AND used_at IS NULL', [$id]),
            'sessions' => Db::all('SELECT id_hash, ip, agent, created_at, seen_at FROM gf_sessions WHERE user_id = ? AND ' . Session::LIVE . ' ORDER BY seen_at DESC', [$id]),
            'current' => Session::idHash(),
            'events' => Db::all('SELECT action, details, ip, created_at FROM gf_audit WHERE user_id = ? AND workspace_id IS NULL ORDER BY id DESC LIMIT 20', [$id]),
        ]);
    }

    /** Confere a senha atual e um código novo antes de mudar algo que protege a conta. */
    private function confirm(): array
    {
        $u = Auth::user();
        RateLimit::hit('confirmar:' . $u['id'], 8, 900);
        if (!Crypto::verifyPassword(Request::raw('current'), $u['password_hash'])) {
            throw new UserError('A senha atual está incorreta.');
        }
        if (!Auth::useTotp($u['id'], (string) preg_replace('/\s+/', '', Request::text('code')))) {
            throw new UserError('Código incorreto ou já usado. Espere o próximo código do aplicativo.');
        }
        RateLimit::clear('confirmar:' . $u['id']);
        return $u;
    }

    public function password(): void
    {
        try {
            if (Request::raw('password') !== Request::raw('password2')) {
                throw new UserError('As duas senhas novas não são iguais.');
            }
            Auth::checkNewPassword(Request::raw('password'), Auth::user()['email'], Auth::user()['name']);
            $u = $this->confirm();
            Db::tx(static function () use ($u): void {
                Db::run('UPDATE gf_users SET password_hash = ? WHERE id = ?', [Crypto::hashPassword(Request::raw('password')), $u['id']]);
                Db::run('DELETE FROM gf_password_resets WHERE user_id = ?', [$u['id']]);
                Session::endAll($u['id'], Session::idHash());
                Audit::log('senha.alterada', $u);
            });
            Session::renew($u['id']);
            Session::flash('ok', t('Senha alterada. Os outros acessos foram encerrados.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('seguranca');
    }

    public function codes(): void
    {
        try {
            $u = $this->confirm();
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('seguranca');
            return;
        }
        $codes = Db::tx(static function () use ($u): array {
            Audit::log('2fa.novos_codigos', $u);
            return Auth::newRecoveryCodes($u['id']);
        });
        View::show('codes', t('Guarde seus códigos de recuperação'), ['codes' => $codes, 'to' => App::url('seguranca')]);
    }

    public function endSessions(): void
    {
        Session::endAll(Session::userId(), Session::idHash());
        Audit::log('login.outros_encerrados', Auth::user());
        Session::flash('ok', t('Os outros acessos foram encerrados.'));
        App::redirect('seguranca');
    }
}
