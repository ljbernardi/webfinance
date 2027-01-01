<?php
declare(strict_types=1);

namespace Gf;

/** Sessão guardada no banco: o cookie leva um token aleatório, e o banco só conhece o resumo dele. */
final class Session
{
    /**
     * O administrador do sistema tem 8 horas a partir do login, com ou sem uso, e sai ao fechar a última aba.
     * Os usuários têm o prazo definido no painel e continuam conectados depois de fechar. Perto do fim, cada
     * renovação soma 2 horas, até 24 horas além do prazo. Assim um cookie roubado não vale para sempre.
     */
    private const int TTL = 28800;
    private const int RENEWAL = 7200;
    private const int MAX_RENEWAL = 86400;
    /** O aviso aparece faltando 10 minutos. O servidor aceita renovar um pouco antes, por causa de relógios diferentes. */
    public const int WARNING = 600;
    private const int RENEW_WINDOW = 660;
    private const int PENDING = 900;

    /**
     * Condição SQL de sessão válida: dentro do prazo e, para quem sai ao fechar, com alguma página aberta. A folga de 30 segundos
     * cobre a troca de página, em que a antiga fecha antes de a nova avisar que abriu. Sem JavaScript não
     * há registro de páginas, e vale só o prazo.
     */
    public const string LIVE = 'expires_at > UTC_TIMESTAMP() AND (stays = 1 OR COALESCE((SELECT MAX(COALESCE(p.closed_at, UTC_TIMESTAMP()))
        FROM gf_session_pages p WHERE p.session_id = gf_sessions.id_hash), UTC_TIMESTAMP()) >= UTC_TIMESTAMP() - INTERVAL 30 SECOND)';

    /** @var array<string,mixed>|null */
    private static ?array $row = null;
    /** @var array<string,mixed> */
    private static array $data = [];
    /** Cookie de quem ainda não entrou. Com ele, abrir a tela de entrada não grava nada no banco. */
    private const string VISITOR = 'gf_visita';
    private static ?string $visitor = null;

    private static function cookie(): string
    {
        return 'gf_sessao';
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function start(): void
    {
        $token = $_COOKIE[self::cookie()] ?? '';
        if (is_string($token) && strlen($token) === 43) {
            self::$row = Db::one('SELECT *, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), expires_at) AS seconds_left FROM gf_sessions WHERE id_hash = ? AND ' . self::LIVE, [self::hash($token)]);
        }
        if (self::$row !== null) {
            self::$data = json_decode(self::$row['data'], true) ?: [];
            if (self::$row['user_id'] !== null && strtotime(self::$row['seen_at'] . ' UTC') < time() - 60) {
                Db::run(
                    'UPDATE gf_sessions SET seen_at = UTC_TIMESTAMP(), ip = ? WHERE id_hash = ?',
                    [Request::ip(), self::$row['id_hash']]
                );
            }
        }
        if (random_int(1, 100) === 1) {
            Db::run('DELETE FROM gf_sessions WHERE NOT (' . self::LIVE . ')');
            Db::run('DELETE FROM gf_rate_limits WHERE reset_at < UTC_TIMESTAMP()');
            Db::run('DELETE FROM gf_password_resets WHERE expires_at < UTC_TIMESTAMP()');
            Db::run('DELETE FROM gf_email_changes WHERE expires_at < UTC_TIMESTAMP()');
        }
    }

    /** Troca o identificador sempre que o nível de acesso muda, para impedir a fixação de sessão. */
    public static function renew(?int $userId, ?int $pendingId = null): void
    {
        $flash = self::$data['flash'] ?? [];
        $next = self::$data['next'] ?? null;
        self::destroy();
        self::create($userId, $pendingId);
        self::$data = array_filter(['csrf' => Crypto::token(), 'flash' => $flash, 'next' => $next]);
        self::save();
    }

    private static function create(?int $userId, ?int $pendingId): void
    {
        $token = Crypto::token();
        $stays = $userId !== null && !Auth::find($userId)['admin'];
        $ttl = $stays ? Settings::sessionHours() * 3600 : ($userId !== null ? self::TTL : self::PENDING);
        self::$row = ['id_hash' => self::hash($token), 'user_id' => $userId, 'pending_user_id' => $pendingId, 'seconds_left' => $ttl, 'stays' => (int) $stays];
        Db::run(
            'INSERT INTO gf_sessions (id_hash, user_id, pending_user_id, data, ip, agent, stays, created_at, seen_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ? SECOND)',
            [self::$row['id_hash'], $userId, $pendingId, '{}', Request::ip(),
                mb_substr(mb_scrub($_SERVER['HTTP_USER_AGENT'] ?? '', 'UTF-8'), 0, 200), (int) $stays, $ttl]
        );
        self::sendCookie($token);
    }

    private static function sendCookie(string $token): void
    {
        setcookie(self::cookie(), $token, [
            // Sem data, o navegador apaga o cookie ao fechar.
            'expires' => $token === '' ? 1 : (self::stays() ? time() + self::secondsLeft() : 0),
            'path' => Request::basePath(),
            'secure' => str_starts_with((string) Config::get('base_url'), 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function destroy(): void
    {
        if (self::$row !== null) {
            Db::run('DELETE FROM gf_sessions WHERE id_hash = ?', [self::$row['id_hash']]);
            self::sendCookie('');
        }
        self::$row = null;
        self::$data = [];
    }

    public static function userId(): ?int
    {
        return self::$row['user_id'] ?? null;
    }

    public static function pendingId(): ?int
    {
        return self::$row['pending_user_id'] ?? null;
    }

    public static function idHash(): string
    {
        return self::$row['id_hash'] ?? '';
    }

    public static function get(string $k): mixed
    {
        return self::$data[$k] ?? null;
    }

    public static function set(string $k, mixed $v): void
    {
        if (self::$row === null) {
            self::create(null, null);
        }
        if ($v === null) {
            unset(self::$data[$k]);
        } else {
            self::$data[$k] = $v;
        }
        self::save();
    }

    private static function save(): void
    {
        Db::run('UPDATE gf_sessions SET data = ? WHERE id_hash = ?', [json_encode((object) self::$data, JSON_THROW_ON_ERROR), self::$row['id_hash']]);
    }

    /** Já passou pela senha? Antes disso, o código do formulário vem do cookie de visita. */
    private static function known(): bool
    {
        return self::userId() !== null || self::pendingId() !== null;
    }

    private static function visitor(): ?string
    {
        $c = $_COOKIE[self::VISITOR] ?? '';
        return self::$visitor ??= is_string($c) && preg_match('/^[\w\-]{43}$/D', $c) ? $c : null;
    }

    public static function csrf(): string
    {
        if (!self::known()) {
            if (self::visitor() === null) {
                self::$visitor = Crypto::token();
                setcookie(self::VISITOR, self::$visitor, ['path' => Request::basePath(), 'secure' => str_starts_with((string) Config::get('base_url'), 'https://'),
                    'httponly' => true, 'samesite' => 'Lax']);
            }
            return Crypto::mac(self::$visitor, 'visita');
        }
        if (!isset(self::$data['csrf'])) {
            self::set('csrf', Crypto::token());
        }
        return self::$data['csrf'];
    }

    /** Código do formulário de quem está conectado, sem tocar no banco. Vazio para os demais. */
    public static function tabToken(): string
    {
        return self::userId() !== null ? (self::$data['csrf'] ?? '') : '';
    }

    /** Continua conectado depois de fechar a última aba? */
    public static function stays(): bool
    {
        return (bool) (self::$row['stays'] ?? false);
    }

    /** Um prazo menor vale também para quem já está conectado. */
    public static function shorten(int $hours): void
    {
        Db::run('UPDATE gf_sessions SET expires_at = LEAST(expires_at, created_at + INTERVAL ? HOUR) WHERE stays = 1', [$hours]);
    }

    public static function secondsLeft(): int
    {
        return (int) (self::$row['seconds_left'] ?? 0);
    }

    /** Duração máxima desta sessão, contada do login e já com as renovações. */
    private static function limit(): int
    {
        return (self::stays() ? Settings::sessionHours() * 3600 : self::TTL) + self::MAX_RENEWAL;
    }

    /** Ainda dá para renovar? */
    public static function renewable(): bool
    {
        $r = self::$row;
        return !isset($r['created_at'], $r['expires_at']) || strtotime($r['expires_at'] . ' UTC') - strtotime($r['created_at'] . ' UTC') < self::limit();
    }

    /** Soma 2 horas ao fim atual, sem passar do limite. A condição no próprio UPDATE impede que duas abas renovem em dobro. */
    public static function extend(): void
    {
        Db::run(
            'UPDATE gf_sessions SET expires_at = GREATEST(expires_at, LEAST(expires_at + INTERVAL ? SECOND, created_at + INTERVAL ? SECOND))
             WHERE id_hash = ? AND expires_at > UTC_TIMESTAMP() AND expires_at <= UTC_TIMESTAMP() + INTERVAL ? SECOND',
            [self::RENEWAL, self::limit(), self::idHash(), self::RENEW_WINDOW]
        );
        self::$row = (Db::one('SELECT expires_at, TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), expires_at) AS seconds_left FROM gf_sessions WHERE id_hash = ?', [self::idHash()]) ?? ['seconds_left' => 0]) + self::$row;
        if (self::stays()) {
            self::sendCookie($_COOKIE[self::cookie()]);
        }
    }

    /** Os avisos podem chegar fora de ordem: uma página que já fechou não volta a abrir. */
    public static function pageOpened(string $page): void
    {
        Db::run('INSERT IGNORE INTO gf_session_pages VALUES (?, ?, NULL)', [self::idHash(), $page]);
        Db::run('DELETE FROM gf_session_pages WHERE session_id = ? AND closed_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR', [self::idHash()]);
    }

    public static function pageClosed(string $page): void
    {
        Db::run('INSERT INTO gf_session_pages VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE closed_at = UTC_TIMESTAMP()', [self::idHash(), $page]);
    }

    public static function checkCsrf(): void
    {
        $have = self::known() ? self::$data['csrf'] ?? '' : (self::visitor() !== null ? Crypto::mac(self::$visitor, 'visita') : '');
        if ($have === '' || !hash_equals($have, Request::raw('_csrf'))) {
            throw new HttpError(403, 'O formulário expirou. Volte, atualize a página e tente de novo.');
        }
    }

    public static function flash(string $type, string $msg): void
    {
        self::set('flash', [...(self::$data['flash'] ?? []), [$type, $msg]]);
    }

    /** @return list<array{string,string}> */
    public static function takeFlash(): array
    {
        $f = self::$data['flash'] ?? [];
        if ($f) {
            self::set('flash', null);
        }
        return $f;
    }

    public static function endAll(int $userId, string $exceptHash = ''): void
    {
        Db::run('DELETE FROM gf_sessions WHERE (user_id = ? OR pending_user_id = ?) AND id_hash <> ?', [$userId, $userId, $exceptHash]);
    }
}
