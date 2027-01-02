<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Crypto, Db, HttpError, Mailer, RateLimit, Request, Session, UserError, View};

final class AccountController
{
    public function show(): void
    {
        $id = Session::userId();
        View::show('security', t('Segurança da conta'), [
            'left' => (int) Db::value('SELECT COUNT(*) FROM gf_recovery_codes WHERE user_id = ? AND used_at IS NULL', [$id]),
            'sessions' => Db::all('SELECT id_hash, ip, agent, created_at, seen_at FROM gf_sessions WHERE user_id = ? AND ' . Session::LIVE . ' ORDER BY seen_at DESC', [$id]),
            'current' => Session::idHash(), 'email' => Auth::user()['email'], 'mail' => Mailer::enabled(),
            'events' => Db::all('SELECT action, details, ip, created_at FROM gf_audit WHERE user_id = ? AND org_id = 0 ORDER BY id DESC LIMIT 20', [$id]),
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
            Auth::warn($u, 'A senha da sua conta mudou', 'A senha da sua conta foi trocada em {data}.');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('seguranca');
    }

    /**
     * Pede a troca do e-mail. Ele só muda depois de confirmado no endereço novo, porque o e-mail prova de quem são os
     * convites e a recuperação de senha.
     */
    public function email(): void
    {
        $u = Auth::user();
        RateLimit::hit('trocar-email:' . $u['id'], 5, 3600);
        try {
            if (!Mailer::enabled()) {
                throw new UserError('O envio de e-mail não está configurado neste sistema, e sem ele não dá para confirmar o endereço novo.');
            }
            $email = Request::email('email');
            if ($email === $u['email']) {
                throw new UserError('Este já é o e-mail da sua conta.');
            }
            $this->confirm();
            // A resposta é a mesma quando o e-mail já tem conta, para não revelar quem usa o sistema.
            if (Auth::byEmail($email)) {
                $text = [t('Alguém pediu para usar este e-mail em outra conta do sistema, mas ele já tem uma. Nada mudou. Se não foi você, ignore esta mensagem.')];
            } else {
                $t = Crypto::token();
                Db::tx(static function () use ($u, $email, $t): void {
                    Db::run('REPLACE INTO gf_email_changes VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 1 HOUR)', [$u['id'], $email, Crypto::mac($t, 'email')]);
                    Audit::log('login.email_pedido', $u);
                });
                $text = [t('Olá, {nome}.', ['nome' => $u['name']]), t('Para usar este e-mail na sua conta, entre no sistema e abra o link abaixo no mesmo navegador, em até 1 hora:'), App::fullUrl('seguranca.email-confirmar', ['t' => $t]),
                    t('Se não foi você, ignore esta mensagem. Nada muda.')];
            }
            if (!Mailer::send($email, t('Confirmar o novo e-mail'), implode("\n\n", $text))) {
                throw new UserError('O e-mail não foi enviado. Confira os dados de SMTP e o registro de erros do sistema.');
            }
            Session::flash('ok', t('Mandamos um link para {email}. O e-mail da conta só muda depois que você abrir o link e confirmar.', ['email' => $email]));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('seguranca');
    }

    /** O pedido de troca deste link, só se ele for de quem está conectado. */
    private static function pendingEmail(string $token): string
    {
        return Db::value('SELECT email FROM gf_email_changes WHERE user_id = ? AND token_hash = ? AND expires_at > UTC_TIMESTAMP()', [Session::userId(), Crypto::mac($token, 'email')])
            ?? throw new HttpError(404, 'Este link venceu, já foi usado ou é de outra conta. Peça outro em Segurança.');
    }

    public function emailForm(): void
    {
        $t = Request::query('t');
        View::show('email', t('Confirmar o novo e-mail'), ['new' => self::pendingEmail($t), 'old' => Auth::user()['email'], 'token' => $t]);
    }

    public function changeEmail(): void
    {
        $u = Auth::user();
        $t = Request::raw('t');
        $new = self::pendingEmail($t);
        try {
            Db::tx(static function () use ($u, $t, $new): void {
                if (Db::run('DELETE FROM gf_email_changes WHERE user_id = ? AND token_hash = ?', [$u['id'], Crypto::mac($t, 'email')])->rowCount() !== 1) {
                    throw new UserError('Este link já foi usado.');
                }
                try {
                    Db::run('UPDATE gf_users SET email = ? WHERE id = ?', [$new, $u['id']]);
                } catch (\PDOException $e) {
                    throw ($e->errorInfo[1] ?? 0) === 1062 ? new UserError('Não foi possível usar este e-mail. Escolha outro.') : $e;
                }
                // Um link de senha mandado para o endereço antigo deixa de valer.
                Db::run('DELETE FROM gf_password_resets WHERE user_id = ?', [$u['id']]);
                Session::endAll($u['id'], Session::idHash());
                Audit::log('login.email_trocado', $u);
            });
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('seguranca');
            return;
        }
        Mailer::send($u['email'], t('O e-mail da sua conta mudou'), implode("\n\n", [t('Olá, {nome}.', ['nome' => $u['name']]), t('O e-mail da sua conta agora é {email}. Se não foi você, fale com quem administra o sistema.', ['email' => $new])]));
        Session::flash('ok', t('E-mail trocado. Use {email} no próximo login.', ['email' => $new]));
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
        Db::tx(static function (): void {
            Session::endAll(Session::userId(), Session::idHash());
            Audit::log('login.outros_encerrados', Auth::user());
        });
        Session::flash('ok', t('Os outros acessos foram encerrados.'));
        App::redirect('seguranca');
    }
}
