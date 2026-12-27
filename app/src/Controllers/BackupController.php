<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Backup, Confirm, Db, Download, HttpError, RateLimit, Request, Session, UserError, View, Workspaces};

final class BackupController
{
    public function show(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        View::show('backup', t('Backup'), ['w' => $w, 'last' => Backup::last($w['id']), 'stored' => AutoBackup::list($w['id']), 'admin' => (bool) Auth::user()['admin']]);
    }

    /** Senha nova para um backup, digitada duas vezes. Vazia, se a pessoa não quer uma. */
    private static function newSecret(): string
    {
        $secret = Request::raw('secret');
        if ($secret !== Request::raw('secret2')) {
            throw new UserError('As duas senhas não são iguais.');
        }
        if ($secret !== '' && mb_strlen($secret) < 10) {
            throw new UserError('A senha do backup precisa de pelo menos 10 caracteres.');
        }
        return $secret;
    }

    /** Senha dos backups automáticos deste espaço. */
    public function secret(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        try {
            $off = Request::raw('tirar') === '1';
            $secret = $off ? '' : self::newSecret();
            if (!$off && $secret === '') {
                throw new UserError('Escolha a senha dos backups automáticos.');
            }
            Auth::password();
            AutoBackup::setSecret($w['id'], $secret);
            Audit::log($off ? 'backup.senha_retirada' : 'backup.senha', Auth::user(), $w['id']);
            $n = !$off && Request::raw('antigos') === '1' ? AutoBackup::lockStored($w['id']) : 0;
            Session::flash('ok', $off ? t('Os próximos backups automáticos ficam sem senha. Os que já têm continuam com ela.')
                : t('Senha dos backups automáticos salva.') . ($n ? ' ' . t('Backups já guardados que passaram a ter senha: {n}.', ['n' => $n]) : ''));
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
        }
        App::redirect('backup', ['e' => $w['id']]);
    }

    public function download(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        RateLimit::hit('backup:' . Session::userId(), 20, 3600);
        try {
            $secret = self::newSecret();
            Auth::password();
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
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
        if (!Confirm::password(t('Baixar backup'), t('O arquivo traz todos os lançamentos do espaço {nome}. Para baixar, digite a sua senha.', ['nome' => $w['name']]),
            t('Baixar backup'), 'backup.guardado', ['e' => $w['id'], 'id' => Request::int('id')], App::url('backup', ['e' => $w['id']]))) {
            return;
        }
        Audit::log('backup.baixado', Auth::user(), $w['id'], t('automático'));
        Download::send('backup-' . $w['id'] . '-' . date('Y-m-d-Hi') . '.gfbackup', 'application/octet-stream', $file);
    }

    /** Lista dos guardados no servidor ou, já com um escolhido, a confirmação. */
    public function choose(): void
    {
        $list = AutoBackup::forAdmin(Auth::user());
        $id = Request::int('id');
        // Backup de espaço apagado vem sem o número do espaço.
        $chosen = $id ? array_find($list, static fn (array $b): bool => $b['id'] === $id && (int) $b['workspace_id'] === Request::int('e')) ?? throw HttpError::notFound() : null;
        View::show('restaurar', t('Restaurar um backup'), ['list' => $list, 'chosen' => $chosen, 'file' => Request::query('arquivo') === '1',
            'returns' => $chosen && !$chosen['workspace_id'] && AutoBackup::deletedMembers($id)]);
    }

    /** Um backup do servidor, quando vem o número dele, ou um arquivo enviado. */
    public function restore(): void
    {
        $id = Request::int('id');
        $e = Request::int('e');
        if ($id && !$e && !Auth::user()['admin']) {
            throw HttpError::notFound();
        }
        $w = $id && $e ? Workspaces::access($e, 'admin') : null;
        try {
            Auth::confirm(t('restaurar backup'));
            RateLimit::hit('restaurar:' . Session::userId(), 10, 3600);
            if (function_exists('set_time_limit')) {
                @set_time_limit(180);
            }
            $new = Backup::restore($w ? AutoBackup::read($w['id'], $id) : ($id ? AutoBackup::readDeleted($id) : $this->upload()), Request::raw('secret'), Auth::user(), $id && !$w ? AutoBackup::deletedMembers($id) : []);
            Session::flash('ok', t('Backup restaurado e conferido em um espaço novo.'));
            if (!Db::value('SELECT 1 FROM gf_members WHERE workspace_id = ? AND user_id = ?', [$new, Session::userId()])) {
                Session::flash('ok', t('Ele voltou para as pessoas que participavam. Como você não era uma delas, ele não aparece nos seus espaços.'));
                App::redirect('restaurar');
                return;
            }
            App::redirect('mes', ['e' => $new]);
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            App::redirect('restaurar', $id ? ['e' => $e, 'id' => $id] : ['arquivo' => 1]);
        }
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
