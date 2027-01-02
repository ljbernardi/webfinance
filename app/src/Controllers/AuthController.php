<?php
declare(strict_types=1);

namespace Gf\Controllers;

use chillerlan\QRCode\{QRCode, QROptions};
use Gf\{App, Audit, Auth, Config, Crypto, Db, Device, HttpError, Lang, Mailer, RateLimit, Request, Session, Totp, UserError, View};

final class AuthController
{
    public function loginForm(): void
    {
        if (Session::userId() !== null) {
            App::redirect('inicio');
            return;
        }
        View::show('login', t('Entrar'), ['mail' => Mailer::enabled()]);
    }

    public function login(): void
    {
        $email = mb_strtolower(Request::text('email'));
        $pw = Request::raw('password');
        // Em IPv6, quem ataca costuma ter uma faixa /48 inteira, e por ela esgotaria sozinho o limite geral da conta.
        $pair = 'login:' . Request::network(48) . ':' . $email;
        $u = strlen($pw) <= 1000 ? Auth::byEmail($email) : null;
        $device = Device::known($u);
        if ($device !== null) {
            // Aparelho em que a pessoa já entrou tem limite próprio, que as tentativas de fora não gastam.
            $pair = "login-aparelho:$device";
            RateLimit::hit($pair, 10, 900);
        } else {
            // O limite geral da conta vem por último, para um único endereço não o esgotar.
            RateLimit::hit('login-ip:' . Request::network(), 50, 900);
            RateLimit::hit($pair, 5, 900);
            RateLimit::hit('login-conta:' . $email, 100, 3600);
        }
        if (!Crypto::verifyPassword($pw, $u['password_hash'] ?? null)) {
            if ($u) {
                Audit::log('login.senha_errada', $u);
            }
            Session::flash('erro', t('E-mail ou senha incorretos.'));
            App::redirect('entrar');
            return;
        }
        RateLimit::clear($pair);
        if (Auth::applyRescueFile($u)) {
            $u['totp_enabled'] = 0;
        }
        Session::renew(null, $u['id']);
        App::redirect($u['totp_enabled'] ? 'codigo' : 'ativar');
    }

    public function codeForm(): void
    {
        if (!Auth::find(Session::pendingId())['totp_enabled']) {
            App::redirect('ativar');
            return;
        }
        View::show('code', t('Verificação em duas etapas'));
    }

    public function code(): void
    {
        $id = Session::pendingId();
        RateLimit::hit("codigo:$id", 8, 900);
        $u = Auth::find($id);
        $code = (string) preg_replace('/\s+/', '', Request::text('code'));
        $recovery = false;
        if (!preg_match('/^\d{6}$/', $code)) {
            $recovery = Auth::useRecovery($id, $code);
        }
        if (!$recovery && !Auth::useTotp($id, $code)) {
            Audit::log('login.codigo_errado', $u);
            Session::flash('erro', t('Código incorreto ou já usado. Espere o próximo código do aplicativo.'));
            App::redirect('codigo');
            return;
        }
        RateLimit::clear("codigo:$id");
        $this->finish($u, $recovery ? 'login.codigo_de_recuperacao' : 'login.ok');
    }

    private function finish(array $u, string $action): void
    {
        $next = Session::get('next');
        Session::renew($u['id']);
        Audit::log($action, $u);
        if (is_string($next)) {
            Session::set('next', null);
            App::redirect('convite', ['t' => $next]);
            return;
        }
        App::redirect('inicio');
    }

    public function enrollForm(): void
    {
        $u = Auth::find(Session::pendingId());
        if ($u['totp_enabled']) {
            App::redirect('codigo');
            return;
        }
        $packed = Session::get('enroll');
        $secret = $packed ? Crypto::decrypt($packed, 'enroll:' . $u['id']) : Totp::newSecret();
        if (!$packed) {
            Session::set('enroll', Crypto::encrypt($secret, 'enroll:' . $u['id']));
        }
        $qr = (new QRCode(new QROptions(['outputBase64' => true, 'svgUseFillAttributes' => true])))->render(Totp::uri($secret, $u['email']));
        View::show('enroll', t('Ativar verificação em duas etapas'), ['qr' => $qr, 'secret' => implode(' ', str_split($secret, 4))]);
    }

    public function enroll(): void
    {
        $id = Session::pendingId();
        RateLimit::hit("ativar:$id", 15, 900);
        $u = Auth::find($id);
        $packed = Session::get('enroll');
        if ($u['totp_enabled'] || !$packed) {
            App::redirect('codigo');
            return;
        }
        $secret = Crypto::decrypt($packed, "enroll:$id");
        $step = Totp::verify($secret, (string) preg_replace('/\s+/', '', Request::text('code')));
        if ($step === null) {
            Session::flash('erro', t('Código incorreto. Confira se o relógio do celular está no horário automático.'));
            App::redirect('ativar');
            return;
        }
        $codes = Db::tx(static function () use ($u, $id, $secret, $step): ?array {
            $ok = Db::run('UPDATE gf_users SET totp_secret = ?, totp_enabled = 1, totp_last_step = ? WHERE id = ? AND totp_enabled = 0',
                [Crypto::encrypt($secret, "totp:$id"), $step, $id])->rowCount();
            if ($ok !== 1) {
                return null;
            }
            Audit::log('2fa.ativada', $u);
            return Auth::newRecoveryCodes($id);
        });
        if ($codes === null) {
            App::redirect('codigo');
            return;
        }
        Session::renew($id);
        $next = Session::get('next');
        Session::set('next', null);
        View::show('codes', t('Guarde seus códigos de recuperação'), [
            'codes' => $codes,
            'to' => is_string($next) ? App::url('convite', ['t' => $next]) : App::url('inicio'),
        ]);
    }

    public function logout(): void
    {
        if ($u = Auth::user()) {
            Audit::log('login.saiu', $u);
        }
        Session::destroy();
        App::redirect('entrar');
    }

    public function forgotForm(): void
    {
        View::show('forgot', t('Recuperar senha'), ['mail' => Mailer::enabled()]);
    }

    public function forgot(): void
    {
        RateLimit::hit('esqueci-ip:' . Request::network(), 10, 3600);
        try {
            $email = Request::email('email');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('esqueci');
            return;
        }
        RateLimit::hit('esqueci:' . $email, 3, 3600);
        Session::flash('ok', t('Se houver uma conta com este e-mail, o link chega em alguns minutos e vale por 1 hora.'));
        App::redirect('entrar');

        // Responde antes de enviar, para o tempo de resposta não revelar se a conta existe.
        $start = microtime(true);
        $async = true;
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        } else {
            $async = false;
        }
        $u = Auth::byEmail($email);
        if ($u && Mailer::enabled()) {
            $t = Crypto::token();
            // Os links anteriores continuam valendo: senão, qualquer um cancelaria o de outra pessoa só pedindo um novo.
            Db::run('INSERT INTO gf_password_resets VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL 1 HOUR)', [Crypto::mac($t, 'reset'), $u['id']]);
            Audit::log('senha.recuperacao_pedida', $u);
            Lang::use($u['lang']);
            Mailer::send($u['email'], t('Recuperação de senha'), implode("\n\n", [t('Olá, {nome}.', ['nome' => $u['name']]), t('Para criar uma nova senha, abra o link abaixo em até 1 hora:'),
                App::fullUrl('redefinir', ['t' => $t]), t('Se não foi você, ignore esta mensagem. Sua senha atual continua valendo.')]));
        }
        if (!$async) {
            usleep((int) max(0, (3 - (microtime(true) - $start)) * 1_000_000));
        }
    }

    private function resetUser(string $token): array
    {
        return Db::one(
            'SELECT u.* FROM gf_password_resets r JOIN gf_users u ON u.id = r.user_id WHERE r.token_hash = ? AND r.expires_at > UTC_TIMESTAMP()',
            [Crypto::mac($token, 'reset')]
        ) ?? throw new HttpError(404, 'Este link venceu ou já foi usado. Peça outro em "Esqueci minha senha".');
    }

    public function resetForm(): void
    {
        $this->resetUser(Request::query('t'));
        View::show('reset', t('Criar nova senha'), ['token' => Request::query('t')]);
    }

    public function reset(): void
    {
        RateLimit::hit('redefinir-ip:' . Request::network(), 30, 3600);
        $t = Request::raw('t');
        $u = $this->resetUser($t);
        try {
            if (Request::raw('password') !== Request::raw('password2')) {
                throw new UserError('As duas senhas não são iguais.');
            }
            Auth::checkNewPassword(Request::raw('password'), $u['email'], $u['name']);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('redefinir', ['t' => $t]);
            return;
        }
        Db::tx(static function () use ($t, $u): void {
            if (Db::run('DELETE FROM gf_password_resets WHERE token_hash = ?', [Crypto::mac($t, 'reset')])->rowCount() !== 1) {
                throw new HttpError(404, 'Este link já foi usado.');
            }
            Db::run('DELETE FROM gf_password_resets WHERE user_id = ?', [$u['id']]);
            Db::run('UPDATE gf_users SET password_hash = ? WHERE id = ?', [Crypto::hashPassword(Request::raw('password')), $u['id']]);
            Session::endAll($u['id']);
            Audit::log('senha.redefinida', $u);
        });
        Session::renew(null);
        // O link do e-mail prova quem é, então este aparelho entra mesmo com o limite geral esgotado.
        Device::remember(Auth::find($u['id']));
        Session::flash('ok', t('Senha alterada. Entre com a nova senha.'));
        Auth::warn($u, 'A senha da sua conta mudou', 'A senha da sua conta foi redefinida em {data} pelo link de recuperação.');
        App::redirect('entrar');
    }
}
