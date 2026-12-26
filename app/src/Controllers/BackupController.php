<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Backup, Crypto, Download, HttpError, RateLimit, Request, Session, UserError, View, Workspaces};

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

    /** Lista dos guardados no servidor ou, já com um escolhido, a confirmação. */
    public function choose(): void
    {
        $list = AutoBackup::forAdmin(Session::userId());
        $id = Request::int('id');
        $chosen = $id ? array_find($list, static fn (array $b): bool => $b['id'] === $id && $b['workspace_id'] === Request::int('e')) ?? throw HttpError::notFound() : null;
        View::show('restaurar', t('Restaurar um backup'), ['list' => $list, 'chosen' => $chosen, 'file' => Request::query('arquivo') === '1']);
    }

    /** Um backup do servidor, quando vem o número dele, ou um arquivo enviado. */
    public function restore(): void
    {
        $id = Request::int('id');
        $w = $id ? Workspaces::access(Request::int('e'), 'admin') : null;
        try {
            $this->confirm();
            RateLimit::hit('restaurar:' . Session::userId(), 10, 3600);
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }
            $new = Backup::restore($w ? AutoBackup::read($w['id'], $id) : $this->upload(), $w ? '' : Request::raw('secret'), Auth::user());
            Session::flash('ok', t('Backup restaurado e conferido em um espaço novo.'));
            App::redirect('mes', ['e' => $new]);
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('restaurar', $w ? ['e' => $w['id'], 'id' => $id] : ['arquivo' => 1]);
        }
    }

    /** Exige a frase no idioma da tela e a senha de quem está restaurando. */
    private function confirm(): void
    {
        $typed = mb_strtolower((string) preg_replace('/\s+/u', ' ', Request::text('phrase')));
        if ($typed !== t('restaurar backup')) {
            throw new UserError('Para confirmar, escreva "restaurar backup" no campo de confirmação.');
        }
        $u = Auth::user();
        RateLimit::hit('confirmar:' . $u['id'], 8, 900);
        if (!Crypto::verifyPassword(Request::raw('current'), $u['password_hash'])) {
            throw new UserError('Sua senha de acesso está incorreta.');
        }
        RateLimit::clear('confirmar:' . $u['id']);
    }

    private function upload(): string
    {
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            throw new UserError('Escolha o arquivo do backup. Se já escolheu, ele passa do tamanho que a hospedagem aceita.');
        }
        return (string) file_get_contents($f['tmp_name'], false, null, 0, 20_000_001);
    }
}
