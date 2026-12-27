<?php
declare(strict_types=1);

namespace Gf;

/**
 * Idioma da interface, escolhido por cada pessoa. O que as pessoas digitam nunca é traduzido.
 *
 * Datas, valores e arquivos exportados acompanham o idioma. A moeda é outra escolha, em Currency.
 */
final class Lang
{
    public const array NAMES = ['pt' => 'Português', 'en' => 'English', 'es' => 'Español'];
    public const array TAGS = ['pt' => 'pt-BR', 'en' => 'en', 'es' => 'es'];
    private const string COOKIE = 'gf_idioma';
    private const array MONTHS = [
        'pt' => ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
        'es' => ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'],
    ];

    private static string $now = 'pt';
    /** @var array<string,array{string,string}>|null texto em português => [inglês, espanhol] */
    private static ?array $texts = null;

    public static function now(): string
    {
        return self::$now;
    }

    public static function use(string $lang): void
    {
        self::$now = isset(self::NAMES[$lang]) ? $lang : 'pt';
    }

    /**
     * Antes de saber quem é a pessoa, vale o que foi escolhido neste navegador: no endereço (&idioma=en) ou no cookie.
     */
    public static function fromBrowser(): void
    {
        $asked = Request::query('idioma');
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        self::use(isset(self::NAMES[$asked]) ? $asked : (is_string($cookie) ? $cookie : ''));
        if (isset(self::NAMES[$asked]) && $asked !== $cookie) {
            self::remember();
        }
    }

    /** @param array<string,mixed>|null $user */
    public static function fromUser(?array $user): void
    {
        if ($user) {
            self::use($user['lang']);
            if (($_COOKIE[self::COOKIE] ?? '') !== self::$now) {
                self::remember();
            }
        }
    }

    public static function save(int $userId, string $lang): void
    {
        if (!isset(self::NAMES[$lang])) {
            throw new UserError('Escolha um dos idiomas da lista.');
        }
        Db::run('UPDATE gf_users SET lang = ? WHERE id = ?', [$lang, $userId]);
        self::use($lang);
    }

    private static function remember(): void
    {
        setcookie(self::COOKIE, self::$now, ['expires' => time() + 31_536_000, 'path' => Request::basePath(),
            'secure' => Request::https(), 'httponly' => true, 'samesite' => 'Lax']);
    }

    /**
     * Um texto com dois sentidos leva o contexto depois da barra, como "Papel|cor". Ele não aparece na tela.
     *
     * @param array<string,scalar|null> $args valores que entram no lugar de {nome}
     */
    public static function text(string $s, array $args = []): string
    {
        $out = explode('|', $s, 2)[0];
        if (self::$now !== 'pt') {
            self::$texts ??= require dirname(__DIR__) . '/textos.php';
            $out = self::$texts[$s][self::$now === 'en' ? 0 : 1] ?? $out;
        }
        $map = [];
        foreach ($args as $k => $v) {
            $map['{' . $k . '}'] = (string) $v;
        }
        return $map ? strtr($out, $map) : $out;
    }

    /** O texto em um idioma que não é, necessariamente, o da pessoa. */
    public static function in(string $lang, string $s): string
    {
        [$now, self::$now] = [self::$now, $lang];
        try {
            return self::text($s);
        } finally {
            self::$now = $now;
        }
    }

    /** Em inglês, o mês vai por extenso, porque 03/04 muda de sentido entre os países. */
    public static function date(string $ymd): string
    {
        [$y, $m, $d] = explode('-', substr($ymd, 0, 10));
        return self::$now === 'en' ? (int) $d . ' ' . self::short((int) $m) . " $y" : "$d/$m/$y";
    }

    public static function dayMonth(string $ymd): string
    {
        [, $m, $d] = explode('-', $ymd);
        return self::$now === 'en' ? (int) $d . ' ' . self::short((int) $m) : "$d/$m";
    }

    public static function short(int $month): string
    {
        return mb_substr(self::MONTHS[self::$now][$month - 1], 0, 3);
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[self::$now][$month - 1];
    }

    public static function month(string $ymd): string
    {
        $n = self::monthName((int) substr($ymd, 5, 2));
        return $n . (self::$now === 'en' ? ' ' : ' de ') . substr($ymd, 0, 4);
    }

    public static function number(int|float $n, int $decimals = 0): string
    {
        return self::$now === 'en' ? number_format($n, $decimals, '.', ',') : number_format($n, $decimals, ',', '.');
    }

    /** Separador de centavos. */
    public static function point(): string
    {
        return self::$now === 'en' ? '.' : ',';
    }
}
