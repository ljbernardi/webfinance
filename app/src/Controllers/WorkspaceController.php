<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, AutoBackup, Confirm, Db, HttpError, Lang, Log, Once, Orgs, RateLimit, Reminders, Request, Session, Sheet, UserError, View, Workspaces};

final class WorkspaceController
{
    use Acts;

    /** Os espaços de uma organização. Quem participa de mais de uma escolhe antes. */
    public function index(): void
    {
        $org = Orgs::pick(Request::int('o'));
        $list = $org ? Workspaces::mine($org['id']) : [];
        View::show('home', $org ? t('Meus espaços') : t('Organizações'), ['org' => $org, 'orgs' => $org ? [] : Orgs::mine(), 'list' => $list, 'invites' => InviteController::forEmail(Auth::user()['email']), 'alerts' => Reminders::alerts()]);
    }

    public function create(): void
    {
        $org = Orgs::access(Orgs::pick(Request::int('o'))['id'] ?? 0)['id'];
        RateLimit::hit('espaco:' . Session::userId(), 20, 3600);
        $this->act(static fn (): int => Db::tx(static function () use ($org): int {
            Once::take('inicio', ['o' => $org]);
            Orgs::lock($org);
            Orgs::access($org);
            return Workspaces::create($org, Request::name('name', 'o nome do espaço', 80), Request::text('kind'), Auth::user());
        }), t('Espaço criado.'), 'inicio', ['o' => $org]);
    }

    public function show(): void
    {
        $w = Workspaces::access(Request::int('id'), 'leitor');
        $admin = $w['role'] === 'admin';
        View::show('workspace', $w['name'], [
            'w' => $w,
            'admin' => $admin,
            'me' => Session::userId(),
            'members' => $members = Workspaces::people($w['id']),
            // Quem administra a organização escolhe entre as pessoas dela, sem precisar de convite.
            'others' => $w['org_admin'] ? array_filter(Orgs::people($w['org_id']), static fn (array $p): bool => !in_array($p['id'], array_column($members, 'id'), true)) : [],
            'invites' => $admin ? Db::all('SELECT id, email, role, expires_at FROM gf_invites WHERE workspace_id = ? AND expires_at > UTC_TIMESTAMP() ORDER BY email', [$w['id']]) : [],
            'link' => $admin ? $this->takeLink('invite_link', $w['id']) : null,
        ]);
    }

    public function save(): void
    {
        $id = Request::int('id');
        $w = Workspaces::access($id, 'admin');
        $this->act(function () use ($id, $w): void {
            $name = Request::name('name', 'o nome do espaço', 80);
            Db::tx(function () use ($id, $w, $name): void {
                Workspaces::lockAccess($id, 'admin');
                if (Db::run('UPDATE gf_workspaces SET name = ?, version = version + 1 WHERE id = ? AND version = ?', [$name, $id, Request::int('version')])->rowCount() !== 1) {
                    throw new UserError('Outra pessoa alterou este espaço enquanto você editava. Confira o nome atual e salve de novo.');
                }
                Audit::log('espaco.renomeado', Auth::user(), $id, "{$w['name']} → $name");
            });
        }, t('Nome salvo.'), 'espaco', ['id' => $id]);
    }

    public function invite(): void
    {
        $id = Request::int('id');
        $w = Workspaces::access($id, 'admin');
        RateLimit::hit('convite:' . Session::userId(), 20, 3600);
        try {
            $email = Request::email('email');
            $role = Workspaces::role(Request::text('role'));
            if ($role === 'admin' && !Confirm::password(t('Convidar administrador'), t('{email} vai poder ver tudo, convidar e remover pessoas e baixar backups. Para confirmar, digite a sua senha.', ['email' => $email]),
                t('Convidar'), 'espaco.convidar', ['id' => $id, 'email' => $email, 'role' => $role], App::url('espaco', ['id' => $id]))) {
                return;
            }
            $t = Db::tx(static function () use ($id, $w, $email, $role): string {
                Workspaces::lockAccess($id, 'admin');
                if (in_array($email, array_column(Workspaces::people($id), 'email'), true)) {
                    throw new UserError('Esta pessoa já faz parte do espaço.');
                }
                return InviteController::issue($w['org_id'], $id, $email, $role);
            });
            $link = InviteController::deliver($t, $email, t('Convite para um espaço financeiro'), t('{pessoa} convidou você para o espaço "{espaco}".', ['pessoa' => Auth::user()['name'], 'espaco' => $w['name']]));
            if ($link !== null) {
                Session::set('invite_link', [$id, $link]);
            }
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('espaco', ['id' => $id]);
    }

    /** Dá acesso a quem já está na organização. */
    public function add(): void
    {
        $id = Request::int('id');
        $org = Workspaces::owned($id)['org_id'];
        $role = Request::text('role');
        $p = array_find(Orgs::people($org), static fn (array $p): bool => $p['id'] === Request::int('user')) ?? throw HttpError::notFound();
        if ($role === 'admin' && !$this->confirmAdmin($id, $p['name'], t('Dar acesso'), 'espaco.incluir', ['id' => $id, 'user' => $p['id'], 'role' => $role])) {
            return;
        }
        $this->act(static fn () => Db::tx(static function () use ($id, $org, $role, $p): void {
            Workspaces::lockAccess($id, 'admin');
            Workspaces::owned($id);
            $role = Workspaces::role($role);
            if (!Db::value('SELECT 1 FROM gf_org_members WHERE org_id = ? AND user_id = ?', [$org, $p['id']])) {
                throw HttpError::notFound();
            }
            if (in_array($p['id'], array_column(Workspaces::people($id), 'id'), true)) {
                throw new UserError('Esta pessoa já faz parte do espaço.');
            }
            Db::run('INSERT INTO gf_members VALUES (?, ?, ?, UTC_TIMESTAMP())', [$id, $p['id'], $role]);
            Audit::log('membro.incluido', Auth::user(), $id, "{$p['name']}: $role");
        }), t('Acesso liberado.'), 'espaco', ['id' => $id]);
    }

    private function confirmAdmin(int $id, string $name, string $title, string $route, array $fields): bool
    {
        return Confirm::password($title, t('{pessoa} vai poder ver tudo, convidar e remover pessoas e baixar backups. Para confirmar, digite a sua senha.', ['pessoa' => $name]),
            $title, $route, $fields, App::url('espaco', ['id' => $id]));
    }

    public function cancelInvite(): void
    {
        $id = Request::int('id');
        Workspaces::access($id, 'admin');
        $this->act(static fn () => Db::tx(static function () use ($id): void {
            $inv = Db::one('SELECT id, email FROM gf_invites WHERE id = ? AND workspace_id = ? FOR UPDATE', [Request::int('invite'), $id]) ?? throw HttpError::notFound();
            Db::run('DELETE FROM gf_invites WHERE id = ?', [$inv['id']]);
            Audit::log('convite.cancelado', Auth::user(), $id, $inv['email']);
        }), t('Convite cancelado.'), 'espaco', ['id' => $id]);
    }

    /** Papel dado no próprio espaço. O de quem administra a organização só muda nela. @return array<string,mixed> */
    private function member(int $workspaceId, int $userId): array
    {
        $m = array_find(Workspaces::people($workspaceId), static fn (array $m): bool => $m['id'] === $userId) ?? throw HttpError::notFound();
        return $m['org_admin'] ? throw new UserError('Esta pessoa administra a organização e entra em todos os espaços. Mude o papel dela na página da organização.') : $m;
    }

    /** Os convites de quem deixa de administrar o espaço perdem o valor. */
    private static function dropInvites(int $id, int $userId): void
    {
        foreach (Db::all('SELECT id, email FROM gf_invites WHERE workspace_id = ? AND invited_by = ?', [$id, $userId]) as $i) {
            Db::run('DELETE FROM gf_invites WHERE id = ?', [$i['id']]);
            Audit::log('convite.cancelado', Auth::user(), $id, $i['email']);
        }
    }

    public function role(): void
    {
        $id = Request::int('id');
        Workspaces::access($id, 'admin');
        if (Request::text('role') === 'admin') {
            $m = array_find(Workspaces::people($id), static fn (array $m): bool => $m['id'] === Request::int('user')) ?? throw HttpError::notFound();
            if ($m['role'] !== 'admin' && !$this->confirmAdmin($id, $m['name'], t('Tornar administrador'), 'espaco.papel', ['id' => $id, 'user' => $m['id'], 'role' => 'admin'])) {
                return;
            }
        }
        $this->act(fn () => Db::tx(function () use ($id): void {
            Workspaces::lockAccess($id, 'admin');
            $role = Workspaces::role(Request::text('role'));
            $m = $this->member($id, Request::int('user'));
            if ($role !== 'admin') {
                self::dropInvites($id, $m['id']);
            }
            Db::run('UPDATE gf_members SET role = ? WHERE workspace_id = ? AND user_id = ?', [$role, $id, $m['id']]);
            Audit::log('membro.papel', Auth::user(), $id, "{$m['name']}: {$m['role']} → $role");
        }), t('Papel alterado.'), 'espaco', ['id' => $id]);
    }

    /** O administrador remove qualquer pessoa; os demais só podem sair do espaço. */
    public function remove(): void
    {
        $id = Request::int('id');
        $target = Request::int('user');
        $self = $target === Session::userId();
        Workspaces::access($id, $self ? 'leitor' : 'admin');
        $this->act(fn () => Db::tx(function () use ($id, $target, $self): void {
            Workspaces::lockAccess($id, $self ? 'leitor' : 'admin');
            $m = $this->member($id, $target);
            Db::run('DELETE FROM gf_members WHERE workspace_id = ? AND user_id = ?', [$id, $target]);
            self::dropInvites($id, $target);
            Audit::log($self ? 'membro.saiu' : 'membro.removido', Auth::user(), $id, $m['name']);
        }), $self ? t('Você saiu do espaço.') : t('Pessoa removida.'), $self ? 'inicio' : 'espaco', $self ? [] : ['id' => $id]);
    }

    public function audit(): void
    {
        $w = Workspaces::access(Request::int('id'), 'admin');
        $before = Request::int('antes') ?: PHP_INT_MAX;
        // O PDF leva todos os registros, e a tela, 50 por vez.
        $pdf = Request::query('formato') === 'pdf';
        $size = $pdf ? Sheet::MAX : 50;
        $rows = Db::all('SELECT id, user_name, action, details, ip, created_at FROM gf_audit WHERE org_id = ? AND workspace_id = ? AND id < ? ORDER BY id DESC LIMIT ' . ($size + 1), [$w['org_id'], $w['id'], $pdf ? PHP_INT_MAX : $before]);
        if ($pdf && count($rows) > $size) {
            Session::flash('erro', t('São mais de {n} registros. Escolha um período menor.', ['n' => Lang::number($size)]));
            App::redirect('espaco.registro', ['id' => $w['id']]);
            return;
        }
        Sheet::show('audit', t('Registro de alterações'), ['w' => $w, 'rows' => array_slice($rows, 0, $size), 'more' => count($rows) > $size ? $rows[$size - 1]['id'] : null]);
    }

    private static function deletePhrase(array $w): string
    {
        return t('confirmo que quero apagar o espaço {nome}', ['nome' => $w['name']]);
    }

    /** Confirmação para apagar o espaço. Só para quem administra a organização. */
    public function deleteForm(): void
    {
        $w = Workspaces::owned(Request::int('id'));
        View::show('apagar', t('Apagar espaço'), ['w' => $w, 'me' => Session::userId(), 'phrase' => self::deletePhrase($w),
            'entries' => (int) Db::value('SELECT COUNT(*) FROM gf_entries WHERE workspace_id = ? AND deleted_at IS NULL', [$w['id']]), 'people' => Workspaces::people($w['id'])]);
    }

    public function delete(): void
    {
        $w = Workspaces::owned(Request::int('id'));
        self::moreTime();
        try {
            Auth::confirm(self::deletePhrase($w));
            AutoBackup::deleteWorkspace($w['id'], Auth::user());
            Session::flash('ok', t('Espaço {nome} apagado. O último backup está em Espaços > "Restaurar um backup".', ['nome' => $w['name']]));
            App::redirect('inicio', ['o' => $w['org_id']]);
        } catch (UserError | \RuntimeException $e) {
            if ($e instanceof HttpError) {
                throw $e;
            }
            if (!$e instanceof UserError) {
                Log::error($e);
            }
            Session::flash('erro', $e instanceof UserError ? $e->getMessage() : t('Não foi possível fazer o último backup, então nada foi apagado. Veja se há espaço livre na hospedagem e o motivo em app/storage/logs.'));
            App::redirect('espaco.apagar', ['id' => $w['id']]);
        }
    }
}
