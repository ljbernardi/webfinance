<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Crypto, Db, HttpError, RateLimit, Request, Session, UserError, View};

final class InviteController
{
    /** Só vale enquanto quem convidou administra o espaço. */
    private const string VALID = "FROM gf_invites i JOIN gf_workspaces w ON w.id = i.workspace_id
        JOIN gf_members a ON a.workspace_id = i.workspace_id AND a.user_id = i.invited_by AND a.role = 'admin'
        JOIN gf_users u ON u.id = i.invited_by WHERE i.expires_at > UTC_TIMESTAMP()";

    /** Convites para o e-mail de quem está conectado. Aqui o link não é necessário. @return list<array<string,mixed>> */
    public static function forEmail(string $email): array
    {
        return Db::all('SELECT i.id, i.role, w.name AS workspace, u.name AS person ' . self::VALID . ' AND i.email = ? ORDER BY w.name', [$email]);
    }

    /** Convites que o sistema não conseguiu entregar por e-mail. @return list<array<string,mixed>> */
    public static function undelivered(): array
    {
        return Db::all('SELECT i.id, i.email, i.role, i.workspace_id, w.name AS workspace, u.name AS person ' . self::VALID . ' AND i.delivered = 0 ORDER BY w.name, i.email');
    }

    private function find(string $value, bool $lock = false, string $column = 'token_hash'): array
    {
        return Db::one(
            'SELECT i.*, w.name AS workspace ' . self::VALID . " AND i.$column = ?" . ($lock ? ' FOR UPDATE' : ''),
            [$column === 'id' ? $value : Crypto::mac($value, 'invite')]
        ) ?? throw new HttpError(404, 'Este convite venceu, foi cancelado ou já foi usado. Peça outro a quem convidou você.');
    }

    public function show(): void
    {
        $t = Request::query('t');
        $inv = $this->find($t);
        $exists = Auth::byEmail($inv['email']) !== null;
        $user = Auth::user();
        if (!$user && $exists) {
            Session::set('next', $t);
        }
        View::show('invite', t('Convite'), ['inv' => $inv, 'token' => $t, 'exists' => $exists, 'match' => $user && $user['email'] === $inv['email'], 'logged' => $user !== null]);
    }

    public function register(): void
    {
        RateLimit::hit('cadastro-ip:' . Request::ip(), 20, 3600);
        $t = Request::raw('t');
        $inv = $this->find($t);
        try {
            if (Request::raw('password') !== Request::raw('password2')) {
                throw new UserError('As duas senhas não são iguais.');
            }
            $id = Db::tx(function () use ($t): int {
                $inv = $this->find($t, true);
                $id = Auth::create(Request::name('name', 'seu nome', 100), $inv['email'], Request::raw('password'));
                $this->join($inv, Auth::find($id));
                return $id;
            });
        } catch (UserError $e) {
            Session::flash('erro', $e->getMessage());
            App::redirect('convite', ['t' => $t]);
            return;
        }
        Session::set('next', null);
        Session::renew(null, $id);
        App::redirect('ativar');
    }

    public function accept(): void
    {
        $id = Db::tx(function (): int {
            $inv = Request::int('id') ? $this->find((string) Request::int('id'), true, 'id') : $this->find(Request::raw('t'), true);
            $user = Auth::user();
            if ($inv['email'] !== $user['email']) {
                throw new HttpError(403, 'Este convite é de outro e-mail.');
            }
            $this->join($inv, $user);
            return $inv['workspace_id'];
        });
        Session::flash('ok', t('Convite aceito.'));
        App::redirect('espaco', ['id' => $id]);
    }

    private function join(array $inv, array $user): void
    {
        Db::run('INSERT IGNORE INTO gf_members VALUES (?, ?, ?, UTC_TIMESTAMP())', [$inv['workspace_id'], $user['id'], $inv['role']]);
        Db::run('DELETE FROM gf_invites WHERE id = ?', [$inv['id']]);
        Audit::log('membro.entrou', $user, $inv['workspace_id'], $inv['role']);
    }
}
