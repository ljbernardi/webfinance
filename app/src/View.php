<?php
declare(strict_types=1);

namespace Gf;

final class View
{
    /** Espaço e seção da página atual, para o menu lateral. @var array{array<string,mixed>,string}|null */
    public static ?array $place = null;

    /** @param array<string,mixed> $vars */
    public static function show(string $tpl, string $title, array $vars = [], int $status = 200): void
    {
        $user = Auth::user();
        $flash = Config::installed() ? Session::takeFlash() : [];
        $content = self::part($tpl, $vars);
        http_response_code($status);
        $tab = Config::installed() ? Session::tabToken() : null;
        echo self::part('layout', compact('title', 'content', 'user', 'flash', 'tab'));
    }

    /** @param array<string,mixed> $__vars */
    private static function part(string $__tpl, array $__vars): string
    {
        require_once dirname(__DIR__) . '/views/helpers.php';
        extract($__vars, EXTR_SKIP);
        ob_start();
        try {
            require dirname(__DIR__) . "/views/$__tpl.php";
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** Não consulta o banco, porque pode ser chamada quando ele falhou. */
    public static function error(int $status, string $message): void
    {
        http_response_code($status);
        echo self::part('layout', ['title' => t('Aviso'), 'content' => self::part('error', compact('message')), 'user' => null, 'flash' => [],
            'tab' => Session::tabToken() ?: null]);
    }
}
