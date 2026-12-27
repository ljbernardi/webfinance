<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Crypto, Db, HttpError, Log, Quotes, RateLimit, Request, Session, Settings, UserError, View};

/** Painel de quem instalou o sistema. Ele não dá acesso ao conteúdo dos espaços dos outros. */
final class AdminController
{
    private static function admin(): array
    {
        $u = Auth::user();
        return $u['admin'] ? $u : throw HttpError::notFound();
    }

    public function show(): void
    {
        self::admin();
        $link = Session::get('admin_link');
        if ($link) {
            Session::set('admin_link', null);
        }
        View::show('admin', t('Administração'), [
            'invites' => InviteController::undelivered(), 'link' => is_array($link) ? $link : null,
            'hours' => Settings::sessionHours(), 'keep' => Settings::keep(),
            'spaces' => Db::all('SELECT id, name, backup_every, backup_at, backup_failed, backup_public IS NOT NULL AS locked, (SELECT COUNT(*) FROM gf_backups b WHERE b.workspace_id = w.id) AS n,
                (SELECT COALESCE(SUM(bytes), 0) FROM gf_backups b WHERE b.workspace_id = w.id) AS bytes,
                (SELECT COUNT(*) FROM gf_members m WHERE m.workspace_id = w.id) AS people FROM gf_workspaces w ORDER BY name, id'),
            'users' => Db::all('SELECT id, name, email, admin, (SELECT COUNT(*) FROM gf_sessions WHERE user_id = u.id AND ' . Session::LIVE . ') AS sessions FROM gf_users u ORDER BY name, id'),
            'cron' => 'curl -fsS "' . App::fullUrl('tarefas', ['chave' => AutoBackup::key()]) . '"', 'cronAt' => Settings::get('agendamento_em'),
        ]);
    }

    /** @param callable():string $fn devolve a mensagem de sucesso */
    private function act(callable $fn): void
    {
        try {
            Session::flash('ok', $fn());
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('administracao');
    }

    public function session(): void
    {
        $u = self::admin();
        $this->act(static function () use ($u): string {
            $unit = Request::text('unidade') === 'dias' ? 24 : 1;
            $hours = Request::int('tempo') * $unit;
            if ($hours < 1 || $hours > Settings::SESSION_MAX) {
                throw new UserError('A duração da sessão precisa ser de 1 hora a 42 dias.');
            }
            Settings::set('sessao_horas', (string) $hours);
            Session::shorten($hours);
            Audit::log('sistema.sessao', $u, null, $unit === 24 ? t('{n} dias', ['n' => $hours / 24]) : t('{n} horas', ['n' => $hours]));
            return t('Duração da sessão salva.');
        });
    }

    public function backups(): void
    {
        $u = self::admin();
        $this->act(static function () use ($u): string {
            $keep = Request::int('guardar');
            if ($keep < 1 || $keep > Settings::KEEP_MAX) {
                throw new UserError('Guarde de 1 a 60 backups por espaço.');
            }
            $want = is_array($_POST['cada'] ?? null) ? $_POST['cada'] : [];
            Db::tx(static function () use ($u, $want, $keep): void {
                Settings::set('backups_guardados', (string) $keep);
                foreach (Db::all('SELECT id, backup_every FROM gf_workspaces') as $w) {
                    $new = $want[$w['id']] ?? $w['backup_every'];
                    if (!is_string($new) || !isset(AutoBackup::EVERY[$new])) {
                        throw new UserError('Escolha uma das frequências da lista.');
                    }
                    if ($new !== $w['backup_every']) {
                        // Zera a espera, para a nova frequência valer logo.
                        Db::run('UPDATE gf_workspaces SET backup_every = ?, backup_tried_at = NULL WHERE id = ?', [$new, $w['id']]);
                        Audit::log('backup.frequencia', $u, $w['id'], t(AutoBackup::EVERY[$new]));
                    }
                }
            });
            foreach (Db::all('SELECT DISTINCT workspace_id FROM gf_backups') as $b) {
                AutoBackup::trim($b['workspace_id']);
            }
            return t('Backup automático salvo.');
        });
    }

    public function backupNow(): void
    {
        $u = self::admin();
        RateLimit::hit('backup-todos:' . $u['id'], 10, 3600);
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        $this->act(static function (): string {
            [$ok, $failed] = AutoBackup::runAll();
            if ($failed) {
                throw new UserError('{n} backups falharam. Veja se há espaço livre na hospedagem e o motivo em app/storage/logs.', ['n' => $failed]);
            }
            return $ok ? t('Backups feitos: {n}.', ['n' => $ok]) : t('Nenhum espaço tem lançamentos para copiar.');
        });
    }

    /** @return array<string,mixed> */
    private static function target(): array
    {
        return Db::one('SELECT id, name FROM gf_workspaces WHERE id = ?', [Request::int('id')]) ?? throw HttpError::notFound();
    }

    private static function deletePhrase(array $w): string
    {
        return t('confirmo que quero apagar o espaço {nome}', ['nome' => $w['name']]);
    }

    /** Confirmação para apagar um espaço, que pode ser de outras pessoas. */
    public function space(): void
    {
        $u = self::admin();
        $w = self::target();
        View::show('apagar', t('Apagar espaço'), ['w' => $w, 'me' => $u['id'], 'phrase' => self::deletePhrase($w),
            'entries' => (int) Db::value('SELECT COUNT(*) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$w['id']]),
            'people' => Db::all('SELECT u.id, u.name, (SELECT COUNT(*) FROM gf_members x WHERE x.user_id = u.id AND x.workspace_id <> m.workspace_id) AS others
                FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? ORDER BY u.name', [$w['id']])]);
    }

    public function deleteSpace(): void
    {
        $u = self::admin();
        $w = self::target();
        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }
        try {
            Auth::confirm(self::deletePhrase($w));
            AutoBackup::deleteWorkspace($w['id'], $u);
            Session::flash('ok', t('Espaço {nome} apagado. O último backup está em Espaços > "Restaurar um backup".', ['nome' => $w['name']]));
            App::redirect('administracao');
        } catch (UserError | \RuntimeException $e) {
            if ($e instanceof HttpError) {
                throw $e;
            }
            if (!$e instanceof UserError) {
                Log::error($e);
            }
            Session::flash('erro', $e instanceof UserError ? $e->getMessage() : t('Não foi possível fazer o último backup, então nada foi apagado. Veja se há espaço livre na hospedagem e o motivo em app/storage/logs.'));
            App::redirect('administracao.espaco', ['id' => $w['id']]);
        }
    }

    /** @return array<string,mixed> */
    private static function targetBackup(): array
    {
        return Db::one('SELECT id, name, bytes, created_at FROM gf_deleted_workspaces WHERE id = ?', [Request::int('id')]) ?? throw HttpError::notFound();
    }

    private static function dropPhrase(array $b): string
    {
        return t('confirmo que quero excluir o backup do espaço {nome}', ['nome' => $b['name']]);
    }

    /** Confirmação para excluir o último backup de um espaço apagado. */
    public function deletedBackup(): void
    {
        self::admin();
        $b = self::targetBackup();
        View::show('apagar-backup', t('Excluir backup'), ['b' => $b, 'phrase' => self::dropPhrase($b)]);
    }

    public function dropBackup(): void
    {
        $u = self::admin();
        $b = self::targetBackup();
        try {
            Auth::confirm(self::dropPhrase($b));
            AutoBackup::dropDeleted($b['id'], $u);
            Session::flash('ok', t('Backup do espaço {nome} excluído do servidor.', ['nome' => $b['name']]));
            App::redirect('restaurar');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('administracao.backup', ['id' => $b['id']]);
        }
    }

    /** Link novo de um convite que não saiu por e-mail. O anterior deixa de valer, e o espaço fica sabendo. */
    public function inviteLink(): void
    {
        $u = self::admin();
        $i = array_find(InviteController::undelivered(), static fn (array $i): bool => $i['id'] === Request::int('id')) ?? throw HttpError::notFound();
        $t = Crypto::token();
        Db::run('UPDATE gf_invites SET token_hash = ? WHERE id = ?', [Crypto::mac($t, 'invite'), $i['id']]);
        Audit::log('convite.link', $u, $i['workspace_id'], $i['email']);
        Session::set('admin_link', [$i['email'], App::fullUrl('convite', ['t' => $t])]);
        App::redirect('administracao');
    }

    /** Para aparelho perdido: a pessoa precisa entrar de novo em todos. */
    public function endSessions(): void
    {
        $u = self::admin();
        $this->act(static function () use ($u): string {
            $p = Auth::find(Request::int('user')) ?? throw HttpError::notFound();
            Session::endAll($p['id'], Session::idHash());
            Audit::log('login.encerrados_por_admin', $u, null, $p['name']);
            return t('Os acessos de {pessoa} foram encerrados.', ['pessoa' => $p['name']]);
        });
    }

    /** Endereço chamado pelo agendamento do cPanel. */
    public function cron(): void
    {
        RateLimit::hit('tarefas:' . Request::ip(), 60, 3600);
        if (!hash_equals(AutoBackup::key(), Request::query('chave'))) {
            throw HttpError::notFound();
        }
        header('Content-Type: text/plain; charset=utf-8');
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        Settings::set('agendamento_em', gmdate('Y-m-d H:i:s'));
        AutoBackup::runDue(100);
        if (Db::value("SELECT 1 FROM gf_accounts WHERE kind = 'cripto' LIMIT 1")) {
            Quotes::refresh();
        }
    }
}
