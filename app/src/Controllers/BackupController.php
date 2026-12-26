<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Backup, Download, RateLimit, Request, Session, UserError, View, Workspaces};

final class BackupController
{
    public function show(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        View::show('backup', t('Backup'), ['w' => $w, 'last' => Backup::last($w['id']), 'stored' => AutoBackup::list($w['id']), 'admin' => (bool) Auth::user()['admin']]);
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

    /** Backup automático que está na hospedagem. */
    public function downloadStored(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        RateLimit::hit('backup:' . Session::userId(), 20, 3600);
        $file = AutoBackup::read($w['id'], Request::int('id'));
        Audit::log('backup.baixado', Auth::user(), $w['id'], t('automático'));
        Download::send('backup-' . $w['id'] . '-' . date('Y-m-d-Hi') . '.gfbackup', 'application/octet-stream', $file);
    }

    public function restoreStored(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        $this->create(static fn (): string => AutoBackup::read($w['id'], Request::int('id')), '', 'backup', ['e' => $w['id']]);
    }

    public function restore(): void
    {
        $this->create(static function (): string {
            $f = $_FILES['file'] ?? null;
            if (!is_array($f) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                throw new UserError('Escolha o arquivo do backup. Se já escolheu, ele passa do tamanho que a hospedagem aceita.');
            }
            return (string) file_get_contents($f['tmp_name'], false, null, 0, 20_000_001);
        }, Request::raw('secret'), 'inicio');
    }

    /** @param callable():string $read @param array<string,scalar> $q volta para esta página se falhar */
    private function create(callable $read, #[\SensitiveParameter] string $secret, string $route, array $q = []): void
    {
        RateLimit::hit('restaurar:' . Session::userId(), 10, 3600);
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        try {
            $id = Backup::restore($read(), $secret, Auth::user());
            Session::flash('ok', t('Backup restaurado e conferido em um espaço novo.'));
            App::redirect('mes', ['e' => $id]);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect($route, $q);
        }
    }
}
