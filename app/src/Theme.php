<?php
declare(strict_types=1);

namespace Gf;

/** Aparência de cada pessoa. As cores de cada tema ficam em assets/temas.css e assets/escuro.css. */
final class Theme
{
    public const array NAMES = ['tinta' => 'Azul-tinta', 'grafite' => 'Grafite', 'petroleo' => 'Petróleo', 'mata' => 'Mata',
        'vinho' => 'Vinho', 'terra' => 'Terra', 'girassol' => 'Girassol', 'papel' => 'Papel|cor'];
    public const array MODES = ['auto' => 'Igual ao aparelho', 'claro' => 'Claro', 'escuro' => 'Escuro'];
    private const string COOKIE = 'gf_tema';

    /**
     * Um cookie repete a escolha para a tela de entrada e as páginas de erro, que não sabem quem é a pessoa.
     *
     * @param array<string,mixed>|null $user
     * @return array{string,string} tema e modo
     */
    public static function current(?array $user): array
    {
        $cookie = $_COOKIE[self::COOKIE] ?? '';
        $cookie = is_string($cookie) ? $cookie : '';
        [$theme, $mode] = $user ? [$user['theme'], $user['theme_mode']] : explode('.', $cookie, 2) + ['', ''];
        $theme = isset(self::NAMES[$theme]) ? $theme : 'tinta';
        $mode = isset(self::MODES[$mode]) ? $mode : 'auto';
        if ($user && $cookie !== "$theme.$mode") {
            setcookie(self::COOKIE, "$theme.$mode", ['expires' => time() + 31_536_000, 'path' => Request::basePath(),
                'secure' => str_starts_with((string) Config::get('base_url'), 'https://'), 'httponly' => true, 'samesite' => 'Lax']);
        }
        return [$theme, $mode];
    }

    public static function save(int $userId, string $theme, string $mode): void
    {
        if (!isset(self::NAMES[$theme], self::MODES[$mode])) {
            throw new UserError('Escolha um dos temas da lista.');
        }
        Db::run('UPDATE gf_users SET theme = ?, theme_mode = ? WHERE id = ?', [$theme, $mode, $userId]);
    }
}
