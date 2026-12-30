<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Session, UserError};

trait Acts
{
    /** Executa a ação e volta à página, mostrando a mensagem de sucesso ou o motivo da recusa. */
    private function act(callable $fn, string $ok, string $route, array $q = []): void
    {
        try {
            $r = $fn();
            Session::flash('ok', $ok);
            if (is_int($r)) {
                [$route, $q] = ['espaco', ['id' => $r]];
            }
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect($route, $q);
    }

    /** Link de convite guardado para aparecer uma vez só. */
    private function takeLink(string $key, int $id): ?string
    {
        $l = Session::get($key);
        if (!is_array($l) || $l[0] !== $id) {
            return null;
        }
        Session::set($key, null);
        return $l[1];
    }

    private static function moreTime(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
    }
}
