<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Backup, Download, RateLimit, Request, Session, UserError, View, Workspaces};

final class BackupController
{
    public function show(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        View::show('backup', t('Backup'), ['w' => $w, 'last' => Backup::last($w['id'])]);
    }

    public function download(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        RateLimit::hit('backup:' . Session::userId(), 20, 3600);
        $secret = Request::raw('secret');
        if ($secret !== '' && (mb_strlen($secret) < 10 || $secret !== Request::raw('secret2'))) {
            Session::flash('erro', t(mb_strlen($secret) < 10 ? 'A senha do backup precisa de pelo menos 10 caracteres.' : 'As duas senhas não são iguais.'));
            App::redirect('backup', ['e' => $w['id']]);
            return;
        }
        $file = Backup::make($w, $secret);
        Audit::log('backup.baixado', Auth::user(), $w['id'], t($secret === '' ? 'sem senha' : 'com senha'));
        Download::send('backup-' . $w['id'] . '-' . date('Y-m-d-Hi') . '.gfbackup', 'application/octet-stream', $file);
    }

    public function restore(): void
    {
        RateLimit::hit('restaurar:' . Session::userId(), 10, 3600);
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        try {
            $f = $_FILES['file'] ?? null;
            if (!is_array($f) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new UserError('Escolha o arquivo do backup. Se já escolheu, ele passa do tamanho que a hospedagem aceita.');
            }
            $id = Backup::restore((string) file_get_contents($f['tmp_name'], false, null, 0, 20_000_001), Request::raw('secret'), Auth::user());
            Session::flash('ok', t('Backup restaurado e conferido em um espaço novo.'));
            App::redirect('mes', ['e' => $id]);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('inicio');
        }
    }
}
