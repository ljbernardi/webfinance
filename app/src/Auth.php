<?php
declare(strict_types=1);

namespace Gf;

final class Auth
{
    /** @var array<string,mixed>|null */
    private static ?array $user = null;

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        if (!Config::installed() || Session::userId() === null) {
            return null;
        }
        if ((self::$user['id'] ?? null) !== Session::userId()) {
            self::$user = self::find(Session::userId());
        }
        return self::$user;
    }

    /** @return array<string,mixed>|null */
    public static function find(int $id): ?array
    {
        return Db::one('SELECT * FROM gf_users WHERE id = ?', [$id]);
    }

    /** @return array<string,mixed>|null */
    public static function byEmail(string $email): ?array
    {
        $u = Db::one('SELECT * FROM gf_users WHERE email = ?', [$email]);
        // O banco pode tratar "é" e "e" como iguais. Aqui só vale o endereço idêntico, que é o que a pessoa provou ser dela.
        return $u && $u['email'] === $email ? $u : null;
    }

    public static function checkNewPassword(#[\SensitiveParameter] string $pw, string $email, string $name): void
    {
        $len = mb_strlen($pw);
        if ($len < 12 || $len > 200) {
            throw new UserError('A senha precisa ter de 12 a 200 caracteres.');
        }
        $low = mb_strtolower($pw);
        foreach ([$email, strstr($email, '@', true) ?: '', ...explode(' ', mb_strtolower($name))] as $part) {
            if (mb_strlen($part) >= 4 && str_contains($low, $part)) {
                throw new UserError('A senha não pode conter seu nome ou e-mail.');
            }
        }
        // Trechos muito comuns e repetições não bastam para formar uma senha longa.
        $rest = preg_replace('/senha|password|qwerty|asdfgh|mudar|admin|financeiro|abc|1234567890|123456789|12345678|1234567|123456|12345|1234|123/u', '', $low);
        if (count(array_unique(mb_str_split($low))) < 6 || mb_strlen((string) $rest) < 6) {
            throw new UserError('Esta senha é fácil de adivinhar. Tente uma frase com quatro palavras sem relação entre si.');
        }
    }

    public static function create(string $name, string $email, #[\SensitiveParameter] string $pw): int
    {
        self::checkNewPassword($pw, $email, $name);
        try {
            Db::run('INSERT INTO gf_users (name, email, password_hash, lang, currency, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())',
                [$name, $email, Crypto::hashPassword($pw), Lang::now(), Currency::BY_LANG[Lang::now()]]);
        } catch (\PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                throw new UserError('Já existe uma conta com este e-mail. Entre com ela.');
            }
            throw $e;
        }
        return Db::id();
    }

    /** Aceita cada código uma única vez, mesmo com pedidos simultâneos. */
    public static function useTotp(int $userId, string $code): bool
    {
        $u = self::find($userId);
        if (!$u || !$u['totp_enabled']) {
            return false;
        }
        $step = Totp::verify(Crypto::decrypt($u['totp_secret'], "totp:$userId"), $code);
        return $step !== null
            && Db::run('UPDATE gf_users SET totp_last_step = ? WHERE id = ? AND totp_last_step < ?', [$step, $userId, $step])->rowCount() === 1;
    }

    public static function useRecovery(int $userId, string $code): bool
    {
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
        return strlen($code) === 12 && Db::run(
            'UPDATE gf_recovery_codes SET used_at = UTC_TIMESTAMP() WHERE user_id = ? AND code_hash = ? AND used_at IS NULL',
            [$userId, Crypto::mac("$userId:$code", 'recovery')]
        )->rowCount() === 1;
    }

    /** @return list<string> */
    public static function newRecoveryCodes(int $userId): array
    {
        $codes = [];
        Db::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$userId]);
        for ($i = 0; $i < 10; $i++) {
            $c = substr(Totp::base32(random_bytes(10)), 0, 12);
            Db::run('INSERT INTO gf_recovery_codes (user_id, code_hash) VALUES (?, ?)', [$userId, Crypto::mac("$userId:$c", 'recovery')]);
            $codes[] = implode('-', str_split($c, 4));
        }
        return $codes;
    }

    /**
     * Socorro para quem perdeu o celular e os códigos: quem tem acesso aos arquivos da hospedagem cria
     * app/storage/redefinir-2fa.txt com o e-mail da conta. A senha continua obrigatória.
     */
    public static function applyRescueFile(array $user): bool
    {
        $f = dirname(__DIR__) . '/storage/redefinir-2fa.txt';
        if (!is_file($f) || mb_strtolower(trim((string) file_get_contents($f))) !== $user['email'] || !@unlink($f)) {
            return false;
        }
        Db::tx(static function () use ($user): void {
            Db::run('UPDATE gf_users SET totp_enabled = 0, totp_secret = NULL WHERE id = ?', [$user['id']]);
            Db::run('DELETE FROM gf_recovery_codes WHERE user_id = ?', [$user['id']]);
            Session::endAll($user['id']);
            Audit::log('2fa.redefinida_por_arquivo', $user);
        });
        self::warn($user, 'A verificação em duas etapas foi desligada', 'A verificação em duas etapas da sua conta foi desligada em {data} por um arquivo criado na hospedagem. Quem entrar com a sua senha vai cadastrar um aplicativo novo.');
        return true;
    }

    /**
     * Exclui a conta de uma pessoa. Os lançamentos dela ficam, sem responsável, e a auditoria não muda, porque é
     * encadeada. Quem administra o sistema não pode ser excluído, e nenhuma organização fica sem administrador.
     */
    public static function remove(int $id): void
    {
        Db::tx(static function () use ($id): void {
            $orgs = Db::all('SELECT g.org_id AS id, o.name FROM gf_org_members g JOIN gf_orgs o ON o.id = g.org_id WHERE g.user_id = ? ORDER BY g.org_id', [$id]);
            foreach ($orgs as $o) {
                Orgs::lock($o['id']);
            }
            $p = Db::one('SELECT * FROM gf_users WHERE id = ? FOR UPDATE', [$id]) ?? throw HttpError::notFound();
            if ($p['admin']) {
                throw new UserError('Quem administra o sistema não pode ser excluído.');
            }
            foreach ($orgs as $o) {
                if (Db::value('SELECT admin FROM gf_org_members WHERE org_id = ? AND user_id = ?', [$o['id'], $id])
                    && !Db::value('SELECT 1 FROM gf_org_members WHERE org_id = ? AND admin = 1 AND user_id <> ? LIMIT 1', [$o['id'], $id])) {
                    throw new UserError('{pessoa} é a única pessoa que administra a organização {nome}. Promova outra antes, ou exclua a organização.', ['pessoa' => $p['name'], 'nome' => $o['name']]);
                }
                Orgs::dismiss($o['id'], $p, 'organizacao.removeu');
            }
            Db::run('DELETE FROM gf_invites WHERE email = ?', [$p['email']]);
            Db::run('DELETE FROM gf_users WHERE id = ?', [$id]);
            Audit::log('sistema.usuario_excluido', self::user(), null, $p['name']);
        });
    }

    /**
     * Avisa por e-mail, no idioma da pessoa, que algo que protege a conta mudou. Sem e-mail configurado, não faz nada.
     *
     * @param string $subject e $text em português, como em app/textos.php
     */
    public static function warn(array $user, string $subject, string $text): void
    {
        require_once dirname(__DIR__) . '/views/helpers.php';
        $lang = Lang::now();
        Lang::use($user['lang']);
        Mailer::send($user['email'], t($subject), implode("\n\n", [t('Olá, {nome}.', ['nome' => $user['name']]), t($text, ['data' => when(gmdate('Y-m-d H:i:s'))]), t('Endereço IP do pedido: {ip}.', ['ip' => Request::ip()]),
            t('Se não foi você, use "Esqueci minha senha" na tela de entrada para criar outra e fale com quem administra o sistema.')]));
        Lang::use($lang);
    }

    /** Para ações sem volta: exige a frase, já no idioma da tela, e a senha de quem está conectado. */
    public static function confirm(string $phrase): void
    {
        $plain = static fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
        if ($plain(Request::text('phrase')) !== $plain($phrase)) {
            throw new UserError('Para confirmar, escreva "{frase}" no campo de confirmação.', ['frase' => $phrase]);
        }
        self::password();
    }

    /** Confere a senha de quem está conectado, enviada no campo "current". */
    public static function password(): void
    {
        $u = self::user();
        RateLimit::hit('confirmar:' . $u['id'], 8, 900);
        if (!Crypto::verifyPassword(Request::raw('current'), $u['password_hash'])) {
            throw new UserError('Sua senha de acesso está incorreta.');
        }
        RateLimit::clear('confirmar:' . $u['id']);
    }
}
