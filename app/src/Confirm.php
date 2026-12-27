<?php
declare(strict_types=1);

namespace Gf;

/** Pede a senha de acesso antes de uma ação sensível, para que uma sessão esquecida aberta não baste. */
final class Confirm
{
    /**
     * Devolve verdadeiro se a senha veio certa. Se não, mostra a página que a pede e repete o envio.
     *
     * @param array<string,scalar> $fields campos do formulário original
     */
    public static function password(string $title, string $text, string $button, string $route, array $fields, string $back): bool
    {
        $error = null;
        if (Request::raw('current') !== '') {
            try {
                Auth::password();
                return true;
            } catch (UserError $e) {
                $error = $e->getMessage();
            }
        }
        View::show('confirmar', $title, compact('title', 'text', 'button', 'route', 'fields', 'back', 'error'), $error === null ? 200 : 422);
        return false;
    }
}
