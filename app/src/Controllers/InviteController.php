<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Crypto, Db, HttpError, RateLimit, Request, Session, UserError, View};

final class InviteController
{
    private function find(string $token, bool $lock = false): array
    {
        return Db::one(
            'SELECT i.*, w.name AS workspace FROM gf_invites i JOIN gf_workspaces w ON w.id = i.workspace_id
             WHERE i.token_hash = ? AND i.expires_at > UTC_TIMESTAMP()' . ($lock ? ' FOR UPDATE' : ''),
            [Crypto::mac($token, 'invite')]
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
            $inv = $this->find(Request::raw('t'), true);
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
