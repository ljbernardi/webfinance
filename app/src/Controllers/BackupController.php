<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Backup, Confirm, Db, Download, HttpError, Orgs, RateLimit, Request, Session, UserError, View, Workspaces};

final class BackupController
{
    use Acts;

    public function show(): void
    {
        $w = Workspaces::access(Request::int('e'), 'admin');
        View::show('backup', t('Backup'), ['w' => $w, 'last' => Backup::last($w['id']), 'stored' => AutoBackup::list($w['id'])]);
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
            Db::tx(static function () use ($w, $secret, $off): void {
                AutoBackup::setSecret($w['id'], $secret);
                Audit::log($off ? 'backup.senha_retirada' : 'backup.senha', Auth::user(), $w['id']);
            });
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
            self::moreTime();
            $file = Backup::make($w, $secret);
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            App::redirect('backup', ['e' => $w['id']]);
            return;
        }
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

    /** Um dos que a pessoa pode restaurar. Backup de espaço apagado vem sem o número do espaço. @return array<string,mixed>|null */
    private static function chosen(array $list): ?array
    {
        $id = Request::int('id');
        return $id ? array_find($list, static fn (array $b): bool => $b['id'] === $id && (int) $b['workspace_id'] === Request::int('e')) ?? throw HttpError::notFound() : null;
    }

    /** Organizações que podem receber um espaço restaurado de um arquivo. @return list<array<string,mixed>> */
    private static function targets(): array
    {
        return array_values(array_filter(Orgs::mine(), static fn (array $o): bool => $o['admin'] && $o['suspended_at'] === null));
    }

    /** Lista dos guardados no servidor ou, já com um escolhido, a confirmação. */
    public function choose(): void
    {
        $list = AutoBackup::forAdmin(Auth::user());
        $orgs = self::targets();
        if (!$orgs && !Auth::user()['admin']) {
            throw HttpError::notFound();
        }
        $chosen = self::chosen($list);
        View::show('restaurar', t('Restaurar um backup'), ['list' => $list, 'chosen' => $chosen, 'file' => Request::query('arquivo') === '1' && $orgs, 'orgs' => $orgs, 'system' => (bool) Auth::user()['admin'],
            'returns' => $chosen && !$chosen['workspace_id'] && AutoBackup::deletedMembers($chosen['id'])]);
    }

    /** Um backup do servidor, quando vem o número dele, ou um arquivo enviado. O espaço novo fica na mesma organização. */
    public function restore(): void
    {
        $user = Auth::user();
        $b = self::chosen(AutoBackup::forAdmin($user));
        $org = $b ? $b['org_id'] : Orgs::access(Request::int('o') ?: (self::targets()[0]['id'] ?? 0))['id'];
        try {
            Auth::confirm(t('restaurar backup'));
            RateLimit::hit('restaurar:' . $user['id'], 10, 3600);
            self::moreTime();
            $raw = match (true) {
                $b === null => $this->upload(),
                $b['workspace_id'] === null => AutoBackup::readDeleted($b['id']),
                default => AutoBackup::read($b['workspace_id'], $b['id']),
            };
            $new = Backup::restore($raw, Request::raw('secret'), $user, $org, $b && $b['workspace_id'] === null ? AutoBackup::deletedMembers($b['id']) : [], $b !== null, (int) ($b['workspace_id'] ?? 0));
            Session::flash('ok', t('Backup restaurado e conferido em um espaço novo.') . (AutoBackup::locked($new) ? ' ' . t('Os backups automáticos dele continuam com senha.') : ''));
            if (!Workspaces::visible($new)) {
                Session::flash('ok', t('Ele voltou para a organização {nome}. Como você não participa dele, ele não aparece nos seus espaços.', ['nome' => $b['org']]));
                App::redirect('restaurar');
                return;
            }
            App::redirect('mes', ['e' => $new]);
        } catch (UserError $x) {
            Session::flash('erro', $x->getMessage());
            App::redirect('restaurar', $b ? ['e' => (int) $b['workspace_id'], 'id' => $b['id']] : ['arquivo' => 1]);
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
