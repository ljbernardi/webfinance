<?php
declare(strict_types=1);

namespace Gf;

/** Sessão guardada no banco: o cookie leva um token aleatório, e o banco só conhece o resumo dele. */
final class Session
{
    private const int IDLE = 7200;
    private const int ABSOLUTE = 43200;
    private const int PENDING = 900;

    /** @var array<string,mixed>|null */
    private static ?array $row = null;
    /** @var array<string,mixed> */
    private static array $data = [];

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
            self::$row = Db::one('SELECT * FROM gf_sessions WHERE id_hash = ? AND expires_at > UTC_TIMESTAMP()', [self::hash($token)]);
        }
        if (self::$row !== null) {
            self::$data = json_decode(self::$row['data'], true) ?: [];
            if (self::$row['user_id'] !== null && strtotime(self::$row['seen_at'] . ' UTC') < time() - 60) {
                Db::run(
                    'UPDATE gf_sessions SET seen_at = UTC_TIMESTAMP(), ip = ?,
                        expires_at = LEAST(UTC_TIMESTAMP() + INTERVAL ? SECOND, created_at + INTERVAL ? SECOND) WHERE id_hash = ?',
                    [Request::ip(), self::IDLE, self::ABSOLUTE, self::$row['id_hash']]
                );
            }
        }
        if (random_int(1, 100) === 1) {
            Db::run('DELETE FROM gf_sessions WHERE expires_at < UTC_TIMESTAMP()');
            Db::run('DELETE FROM gf_rate_limits WHERE reset_at < UTC_TIMESTAMP()');
            Db::run('DELETE FROM gf_password_resets WHERE expires_at < UTC_TIMESTAMP()');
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
        $ttl = $userId !== null ? self::IDLE : self::PENDING;
        self::$row = ['id_hash' => self::hash($token), 'user_id' => $userId, 'pending_user_id' => $pendingId];
        Db::run(
            'INSERT INTO gf_sessions VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL ? SECOND)',
            [self::$row['id_hash'], $userId, $pendingId, '{}', Request::ip(),
                mb_substr(mb_scrub($_SERVER['HTTP_USER_AGENT'] ?? '', 'UTF-8'), 0, 200), $ttl]
        );
        self::sendCookie($token);
    }

    private static function sendCookie(string $token): void
    {
        setcookie(self::cookie(), $token, [
            'expires' => $token === '' ? 1 : 0,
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

    public static function csrf(): string
    {
        if (!isset(self::$data['csrf'])) {
            self::set('csrf', Crypto::token());
        }
        return self::$data['csrf'];
    }

    public static function checkCsrf(): void
    {
        $have = self::$data['csrf'] ?? '';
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
