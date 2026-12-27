<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Auth, Currency, Db, Lang, RateLimit, Request, Session, Theme, UserError, View};

final class ThemeController
{
    public function show(): void
    {
        View::show('aparencia', t('Idioma, moeda e aparência'), ['now' => Theme::current(Auth::user())]);
    }

    public function saveLanguage(): void
    {
        RateLimit::hit('aparencia:' . Session::userId(), 120, 3600);
        try {
            $old = Auth::user();
            $lang = Request::text('idioma');
            $code = Request::text('moeda');
            // O app.js já troca a moeda na tela, junto com o idioma, e avisa em "visto". Sem ele, a troca é feita aqui.
            if ($lang !== $old['lang'] && Request::raw('visto') !== '1') {
                $code = Currency::BY_LANG[$lang] ?? '';
            } elseif ($code === '' && $lang === $old['lang']) {
                throw new UserError('Escolha uma das moedas da lista.');
            }
            Db::tx(static function () use ($lang, $code): void {
                Lang::save(Session::userId(), $lang);
                Currency::save(Session::userId(), $code);
            });
            Session::flash('ok', $code === '' ? t('Idioma salvo.') . ' ' . t('Agora escolha a sua moeda na lista.') : t('Idioma e moeda salvos.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('aparencia');
    }

    public function save(): void
    {
        RateLimit::hit('aparencia:' . Session::userId(), 120, 3600);
        try {
            Theme::save(Session::userId(), Request::text('tema'), Request::text('modo'));
            Session::flash('ok', t('Aparência salva.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('aparencia');
    }
}
