<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Confirm, Crypto, Db, HttpError, Lang, Quotes, RateLimit, Reminders, Request, SealMail, Session, Settings, Stamp, UserError, Vehicles, View};

/** Painel de quem instalou o sistema. Ele não dá acesso aos espaços nem aos dados financeiros das organizações. */
final class AdminController
{
    public static function admin(): array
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
            'stamp' => Stamp::enabled(), 'stampError' => (string) Settings::get('carimbo_falha'), 'stampAt' => Db::value('SELECT MAX(at) FROM gf_audit_stamps'),
            'hours' => Settings::sessionHours(), 'keep' => Settings::keep(),
            'orgs' => Db::all('SELECT o.id, o.name, o.suspended_at, (SELECT COUNT(*) FROM gf_org_members g WHERE g.org_id = o.id) AS people, (SELECT COUNT(*) FROM gf_org_members g WHERE g.org_id = o.id AND g.admin = 1) AS admins,
                (SELECT COUNT(*) FROM gf_workspaces w WHERE w.org_id = o.id) AS spaces, (SELECT COUNT(*) FROM gf_workspaces w WHERE w.org_id = o.id AND w.backup_failed = 1) AS failed,
                (SELECT COUNT(*) FROM gf_backups b JOIN gf_workspaces w ON w.id = b.workspace_id WHERE w.org_id = o.id) AS n,
                (SELECT COALESCE(SUM(b.bytes), 0) FROM gf_backups b JOIN gf_workspaces w ON w.id = b.workspace_id WHERE w.org_id = o.id) AS bytes
                FROM gf_orgs o WHERE o.deleted_at IS NULL ORDER BY o.name, o.id'),
            'gone' => Db::all('SELECT id, name, deleted_at, backup_file IS NOT NULL AS kept, backup_bytes FROM gf_orgs WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC, id DESC'),
            'users' => Db::all('SELECT id, name, email, admin, (SELECT COUNT(*) FROM gf_sessions WHERE user_id = u.id AND ' . Session::LIVE . ') AS sessions FROM gf_users u ORDER BY name, id'),
            'cron' => 'curl -fsS -H "X-Chave: ' . AutoBackup::key() . '" "' . App::fullUrl('tarefas') . '"', 'cronAt' => Settings::get('agendamento_em'),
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
            Db::tx(static function () use ($u, $hours, $unit): void {
                Settings::set('sessao_horas', (string) $hours);
                Session::shorten($hours);
                Audit::log('sistema.sessao', $u, null, $unit === 24 ? t('{n} dias', ['n' => $hours / 24]) : t('{n} horas', ['n' => $hours]));
            });
            return t('Duração da sessão salva.');
        });
    }

    public function backups(): void
    {
        $u = self::admin();
        $keep = Request::int('guardar');
        $old = Settings::keep();
        // Um limite menor apaga backups de todas as organizações na hora, e isso não tem volta.
        if ($keep >= 1 && $keep < $old && !Confirm::password(t('Guardar menos backups'), t('Cada espaço vai ficar só com os {n} backups automáticos mais novos. Backups apagados agora: {apagados}, somando todas as organizações. Isso não tem volta. Para confirmar, digite a sua senha.', ['n' => $keep, 'apagados' => Lang::number(AutoBackup::excess($keep))]),
            t('Guardar menos backups'), 'administracao.backups', ['guardar' => $keep], App::url('administracao'))) {
            return;
        }
        $this->act(static function () use ($u, $keep, $old): string {
            if ($keep < 1 || $keep > Settings::KEEP_MAX) {
                throw new UserError('Guarde de 1 a 60 backups por espaço.');
            }
            if ($keep !== $old) {
                Db::tx(static function () use ($u, $keep, $old): void {
                    Settings::set('backups_guardados', (string) $keep);
                    Audit::log('sistema.backups_guardados', $u, null, "$old → $keep");
                });
            }
            foreach (Db::all('SELECT DISTINCT workspace_id FROM gf_backups') as $b) {
                AutoBackup::trim($b['workspace_id']);
            }
            return t('Backup automático salvo.');
        });
    }

    /** Tipos de serviço dos veículos, que valem para todas as organizações. */
    public function services(): void
    {
        self::admin();
        $list = Vehicles::types(true);
        $id = Request::int('editar');
        View::show('servicos', t('Tipos de serviço dos veículos'), ['list' => $list, 'edit' => $id ? array_find($list, static fn (array $s): bool => $s['id'] === $id) ?? throw HttpError::notFound() : null]);
    }

    public function saveService(): void
    {
        self::admin();
        try {
            Db::tx(static fn () => Vehicles::saveType(Request::int('id'), Request::int('version'), Request::raw('toggle') === '1' && Request::int('id') ? null : Request::name('name', 'o nome', 60)));
            Session::flash('ok', t('Tipo de serviço salvo.'));
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('administracao.servicos');
    }

    /** Liga ou desliga o carimbo de tempo da auditoria. */
    public function stamp(): void
    {
        $u = self::admin();
        $on = Request::raw('ligar') === '1';
        $this->act(static function () use ($u, $on): string {
            if (Stamp::enabled() !== $on) {
                Db::tx(static function () use ($u, $on): void {
                    Settings::set('carimbo', $on ? '1' : '0');
                    Settings::set('carimbo_falha', '');
                    Audit::log($on ? 'sistema.carimbo_ligado' : 'sistema.carimbo_desligado', $u);
                });
            }
            return $on ? t('Carimbo de tempo ligado.') : t('Carimbo de tempo desligado.');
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
        Db::tx(static function () use ($u, $i, $t): void {
            Db::run('UPDATE gf_invites SET token_hash = ? WHERE id = ?', [Crypto::mac($t, 'invite'), $i['id']]);
            Audit::log('convite.link', $u, $i['workspace_id'], $i['email'], $i['org_id']);
        });
        Session::set('admin_link', [$i['email'], App::fullUrl('convite', ['t' => $t])]);
        App::redirect('administracao');
    }

    /** Para aparelho perdido: a pessoa precisa entrar de novo em todos. */
    public function endSessions(): void
    {
        $u = self::admin();
        $this->act(static function () use ($u): string {
            $p = Auth::find(Request::int('user')) ?? throw HttpError::notFound();
            Db::tx(static function () use ($u, $p): void {
                Session::endAll($p['id'], Session::idHash());
                Audit::log('login.encerrados_por_admin', $u, null, $p['name']);
            });
            return t('Os acessos de {pessoa} foram encerrados.', ['pessoa' => $p['name']]);
        });
    }

    private static function target(): array
    {
        $p = Auth::find(Request::int('o')) ?? throw HttpError::notFound();
        return $p['admin'] ? throw HttpError::notFound() : $p;
    }

    private static function userPhrase(array $p): string
    {
        return t('confirmo que quero excluir o usuário {nome}', ['nome' => $p['name']]);
    }

    public function userForm(): void
    {
        self::admin();
        $p = self::target();
        View::show('frase', t('Excluir usuário'), ['title' => t('Excluir usuário'), 'text' => [
            t('Você vai excluir a conta de {nome} ({email}). A pessoa sai de todas as organizações e espaços na hora e não consegue mais entrar. Isso não tem volta.', ['nome' => $p['name'], 'email' => $p['email']]),
            t('Os lançamentos continuam, sem o nome dela como responsável. O nome na auditoria e o e-mail nos backups já feitos também ficam, porque esses registros não podem ser alterados.'),
        ], 'phrase' => self::userPhrase($p), 'route' => 'administracao.usuario-excluir', 'id' => $p['id'], 'back' => App::url('administracao'), 'danger' => true]);
    }

    public function deleteUser(): void
    {
        self::admin();
        $p = self::target();
        try {
            Auth::confirm(self::userPhrase($p));
            Auth::remove($p['id']);
            Session::flash('ok', t('Usuário {nome} excluído.', ['nome' => $p['name']]));
            App::redirect('administracao');
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('administracao.usuario', ['o' => $p['id']]);
        }
    }

    /** Chave nova para o agendamento, se a atual vazou. O comando do cPanel precisa ser trocado. */
    public function cronKey(): void
    {
        $u = self::admin();
        $this->act(static function () use ($u): string {
            Db::tx(static function () use ($u): void {
                AutoBackup::newKey();
                Audit::log('sistema.agendamento_chave', $u);
            });
            return t('Chave nova gerada. Copie o comando de novo e troque no cPanel, porque o anterior parou de funcionar.');
        });
    }

    /** Endereço chamado pelo agendamento do cPanel. */
    public function cron(): void
    {
        RateLimit::hit('tarefas:' . Request::ip(), 60, 3600);
        if (!AutoBackup::allowed(Request::header('X-Chave'), Request::query('chave'))) {
            throw HttpError::notFound();
        }
        header('Content-Type: text/plain; charset=utf-8');
        ignore_user_abort(true);
        if (function_exists('set_time_limit')) {
            @set_time_limit(300);
        }
        Settings::set('agendamento_em', gmdate('Y-m-d H:i:s'));
        Stamp::run(100);
        SealMail::run(100);
        Reminders::run(100);
        if (Db::value("SELECT 1 FROM gf_accounts WHERE kind = 'cripto' LIMIT 1")) {
            Quotes::refresh();
        }
        // Por último, porque é a parte mais demorada.
        AutoBackup::runDue(100);
    }
}
