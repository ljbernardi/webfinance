<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Confirm, Crypto, Db, HttpError, Mailer, RateLimit, Request, Session, UserError, View, Workspaces};

final class WorkspaceController
{
    /** Executa a ação e volta à página, mostrando a mensagem de sucesso ou o motivo da recusa. */
    private function act(callable $fn, string $ok, string $route, array $q = []): void
    {
        try {
            $r = $fn();
            Session::flash('ok', $ok);
            if (is_int($r)) {
                [$route, $q] = ['espaco', ['id' => $r]];
            }
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect($route, $q);
    }

    public function index(): void
    {
        $list = Db::all(
            'SELECT w.id, w.name, w.kind, m.role, (SELECT COUNT(*) FROM gf_members x WHERE x.workspace_id = w.id) AS people
             FROM gf_workspaces w JOIN gf_members m ON m.workspace_id = w.id WHERE m.user_id = ? ORDER BY w.name',
            [Session::userId()]
        );
        View::show('home', t('Meus espaços'), ['list' => $list, 'invites' => InviteController::forEmail(Auth::user()['email'])]);
    }

    public function create(): void
    {
        RateLimit::hit('espaco:' . Session::userId(), 20, 3600);
        $this->act(fn (): int => Db::tx(fn (): int => Workspaces::create(
            Request::name('name', 'o nome do espaço', 80), Request::text('kind'), Auth::user()
        )), t('Espaço criado.'), 'inicio');
    }

    public function show(): void
    {
        $w = Workspaces::access(Request::int('id'), 'leitor');
        $admin = $w['role'] === 'admin';
        View::show('workspace', $w['name'], [
            'w' => $w,
            'admin' => $admin,
            'me' => Session::userId(),
            'members' => Db::all('SELECT u.id, u.name, u.email, m.role FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? ORDER BY u.name', [$w['id']]),
            'invites' => $admin ? Db::all('SELECT id, email, role, expires_at FROM gf_invites WHERE workspace_id = ? AND expires_at > UTC_TIMESTAMP() ORDER BY email', [$w['id']]) : [],
            'link' => $admin ? $this->takeLink($w['id']) : null,
        ]);
    }

    private function takeLink(int $id): ?string
    {
        $l = Session::get('invite_link');
        if (!is_array($l) || $l[0] !== $id) {
            return null;
        }
        Session::set('invite_link', null);
        return $l[1];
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
            $t = Crypto::token();
            Db::tx(static function () use ($id, $email, $role, $t): void {
                Workspaces::lockAccess($id, 'admin');
                if (Db::value('SELECT 1 FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? AND u.email = ?', [$id, $email])) {
                    throw new UserError('Esta pessoa já faz parte do espaço.');
                }
                Db::run('DELETE FROM gf_invites WHERE workspace_id = ? AND email = ?', [$id, $email]);
                Db::run('INSERT INTO gf_invites (workspace_id, email, role, token_hash, invited_by, delivered, created_at, expires_at)
                         VALUES (?, ?, ?, ?, ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 7 DAY)',
                    [$id, $email, $role, Crypto::mac($t, 'invite'), Session::userId()]);
                Audit::log('convite.enviado', Auth::user(), $id, "$email, $role");
            });
            $url = App::fullUrl('convite', ['t' => $t]);
            $sent = Mailer::send($email, t('Convite para um espaço financeiro'), implode("\n\n", [t('{pessoa} convidou você para o espaço "{espaco}".', ['pessoa' => Auth::user()['name'], 'espaco' => $w['name']]),
                t('Para aceitar, abra em até 7 dias:'), $url, t('Se não conhece esta pessoa, ignore a mensagem.')]));
            // Receber o link prova que o e-mail é da pessoa. Por isso ele não aparece para quem convida: sem envio de
            // e-mail, quem administra o sistema responde pela entrega.
            if ($sent) {
                Db::run('UPDATE gf_invites SET delivered = 1 WHERE token_hash = ?', [Crypto::mac($t, 'invite')]);
                Session::flash('ok', t('Convite enviado para {email}.', ['email' => $email]));
            } elseif (Auth::user()['admin']) {
                Session::set('invite_link', [$id, $url]);
                Session::flash('ok', t('Convite criado. Copie o link abaixo e envie para a pessoa.'));
            } else {
                Session::flash('ok', t('Convite criado, mas o e-mail não foi enviado. Quem já tem conta aceita em "Meus espaços". Para os demais, peça o link a quem administra o sistema.'));
            }
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
        }
        App::redirect('espaco', ['id' => $id]);
    }

    public function cancelInvite(): void
    {
        $id = Request::int('id');
        Workspaces::access($id, 'admin');
        $this->act(static function () use ($id): void {
            $inv = Db::one('SELECT id, email FROM gf_invites WHERE id = ? AND workspace_id = ?', [Request::int('invite'), $id]) ?? throw HttpError::notFound();
            Db::run('DELETE FROM gf_invites WHERE id = ?', [$inv['id']]);
            Audit::log('convite.cancelado', Auth::user(), $id, $inv['email']);
        }, t('Convite cancelado.'), 'espaco', ['id' => $id]);
    }

    /** @return array<string,mixed> */
    private function member(int $workspaceId, int $userId): array
    {
        return Db::one('SELECT u.id, u.name, m.role FROM gf_members m JOIN gf_users u ON u.id = m.user_id WHERE m.workspace_id = ? AND m.user_id = ?', [$workspaceId, $userId])
            ?? throw HttpError::notFound();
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
            $m = $this->member($id, Request::int('user'));
            if ($m['role'] !== 'admin' && !Confirm::password(t('Tornar administrador'), t('{pessoa} vai poder ver tudo, convidar e remover pessoas e baixar backups. Para confirmar, digite a sua senha.', ['pessoa' => $m['name']]),
                t('Tornar administrador'), 'espaco.papel', ['id' => $id, 'user' => $m['id'], 'role' => 'admin'], App::url('espaco', ['id' => $id]))) {
                return;
            }
        }
        $this->act(fn () => Db::tx(function () use ($id): void {
            Workspaces::lockAccess($id, 'admin');
            $role = Workspaces::role(Request::text('role'));
            $m = $this->member($id, Request::int('user'));
            if ($role !== 'admin') {
                Workspaces::ensureOtherAdmin($id, $m['id']);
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
            Workspaces::ensureOtherAdmin($id, $target);
            Db::run('DELETE FROM gf_members WHERE workspace_id = ? AND user_id = ?', [$id, $target]);
            self::dropInvites($id, $target);
            Audit::log($self ? 'membro.saiu' : 'membro.removido', Auth::user(), $id, $m['name']);
        }), $self ? t('Você saiu do espaço.') : t('Pessoa removida.'), $self ? 'inicio' : 'espaco', $self ? [] : ['id' => $id]);
    }

    public function audit(): void
    {
        $w = Workspaces::access(Request::int('id'), 'admin');
        $before = Request::int('antes') ?: PHP_INT_MAX;
        $rows = Db::all('SELECT id, user_name, action, details, ip, created_at FROM gf_audit WHERE workspace_id = ? AND id < ? ORDER BY id DESC LIMIT 51', [$w['id'], $before]);
        View::show('audit', t('Registro de alterações'), ['w' => $w, 'rows' => array_slice($rows, 0, 50), 'more' => count($rows) > 50 ? $rows[49]['id'] : null]);
    }
}
