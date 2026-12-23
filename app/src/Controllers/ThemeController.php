<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Auth, RateLimit, Request, Session, Theme, UserError, View};

final class ThemeController
{
    public function show(): void
    {
        View::show('aparencia', 'Aparência', ['now' => Theme::current(Auth::user())]);
    }

    public function save(): void
    {
        RateLimit::hit('aparencia:' . Session::userId(), 120, 3600);
        try {
            Theme::save(Session::userId(), Request::text('tema'), Request::text('modo'));
            Session::flash('ok', 'Aparência salva.');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('aparencia');
    }
}
