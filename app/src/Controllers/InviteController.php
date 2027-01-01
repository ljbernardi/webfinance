<?php
declare(strict_types=1);

namespace Gf\Controllers;

use Gf\{App, Audit, Auth, Crypto, Db, HttpError, Mailer, Orgs, RateLimit, Request, Session, UserError, View};

final class InviteController
{
    /**
     * Só vale enquanto quem convidou administra a organização ou o espaço. O convite sem espaço é para a organização, e
     * quem administra o sistema também o faz.
     */
    private const string VALID = "FROM gf_invites i JOIN gf_orgs o ON o.id = i.org_id AND o.deleted_at IS NULL AND o.suspended_at IS NULL
        LEFT JOIN gf_workspaces w ON w.id = i.workspace_id JOIN gf_users u ON u.id = i.invited_by
        LEFT JOIN gf_org_members g ON g.org_id = i.org_id AND g.user_id = u.id LEFT JOIN gf_members a ON a.workspace_id = i.workspace_id AND a.user_id = u.id
        WHERE i.expires_at > UTC_TIMESTAMP() AND (g.admin = 1 OR (g.user_id IS NOT NULL AND a.role = 'admin') OR (i.workspace_id IS NULL AND u.admin = 1))";

    /** Convites para o e-mail de quem está conectado. Aqui o link não é necessário. @return list<array<string,mixed>> */
    public static function forEmail(string $email): array
    {
        return Db::all('SELECT i.id, i.role, i.workspace_id, w.name AS workspace, o.name AS org, u.name AS person ' . self::VALID . ' AND i.email = ? ORDER BY o.name, w.name', [$email]);
    }

    /** Convites que o sistema não conseguiu entregar por e-mail. @return list<array<string,mixed>> */
    public static function undelivered(): array
    {
        return Db::all('SELECT i.id, i.email, i.role, i.org_id, i.workspace_id, w.name AS workspace, o.name AS org, u.name AS person ' . self::VALID . ' AND i.delivered = 0 ORDER BY o.name, w.name, i.email');
    }

    /** Grava o convite no lugar de um anterior para o mesmo e-mail. Chame dentro de Db::tx, com o acesso já conferido. @return string código do link */
    public static function issue(int $orgId, ?int $workspaceId, string $email, string $role): string
    {
        $t = Crypto::token();
        Db::run('DELETE FROM gf_invites WHERE org_id = ? AND workspace_id <=> ? AND email = ?', [$orgId, $workspaceId, $email]);
        Db::run('INSERT INTO gf_invites (org_id, workspace_id, email, role, token_hash, invited_by, delivered, created_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP() + INTERVAL 7 DAY)', [$orgId, $workspaceId, $email, $role, Crypto::mac($t, 'invite'), Session::userId()]);
        Audit::log('convite.enviado', Auth::user(), $workspaceId, "$email, $role", $orgId);
        return $t;
    }

    /**
     * Manda o link por e-mail e avisa na tela. Receber o link prova que o e-mail é da pessoa. Por isso ele não aparece
     * para quem convida: sem envio de e-mail, quem administra o sistema responde pela entrega.
     *
     * @return string|null o link, só quando ele precisa ser entregue por quem administra o sistema
     */
    public static function deliver(string $t, string $email, string $subject, string $text): ?string
    {
        $url = App::fullUrl('convite', ['t' => $t]);
        if (Mailer::send($email, $subject, implode("\n\n", [$text, t('Para aceitar, abra em até 7 dias:'), $url, t('Se não conhece esta pessoa, ignore a mensagem.')]))) {
            Db::run('UPDATE gf_invites SET delivered = 1 WHERE token_hash = ?', [Crypto::mac($t, 'invite')]);
            Session::flash('ok', t('Convite enviado para {email}.', ['email' => $email]));
            return null;
        }
        if (Auth::user()['admin']) {
            Session::flash('ok', t('Convite criado. Copie o link abaixo e envie para a pessoa.'));
            return $url;
        }
        Session::flash('ok', t('Convite criado, mas o e-mail não foi enviado. Quem já tem conta aceita em "Meus espaços". Para os demais, peça o link a quem administra o sistema.'));
        return null;
    }

    private function find(string $value, bool $lock = false, string $column = 'token_hash'): array
    {
        return Db::one(
            'SELECT i.*, w.name AS workspace, o.name AS org ' . self::VALID . " AND i.$column = ?" . ($lock ? ' FOR UPDATE' : ''),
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
        RateLimit::hit('cadastro-ip:' . Request::network(), 20, 3600);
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
        [$org, $id] = Db::tx(function (): array {
            $inv = Request::int('id') ? $this->find((string) Request::int('id'), true, 'id') : $this->find(Request::raw('t'), true);
            $user = Auth::user();
            if ($inv['email'] !== $user['email']) {
                throw new HttpError(403, 'Este convite é de outro e-mail.');
            }
            $this->join($inv, $user);
            return [$inv['org_id'], $inv['workspace_id']];
        });
        Session::flash('ok', t('Convite aceito.'));
        $id === null ? App::redirect('inicio', ['o' => $org]) : App::redirect('espaco', ['id' => $id]);
    }

    private function join(array $inv, array $user): void
    {
        Orgs::join($inv['org_id'], $user['id'], $inv['workspace_id'] === null && $inv['role'] === 'admin');
        if ($inv['workspace_id'] !== null) {
            Db::run('INSERT IGNORE INTO gf_members VALUES (?, ?, ?, UTC_TIMESTAMP())', [$inv['workspace_id'], $user['id'], $inv['role']]);
        }
        Db::run('DELETE FROM gf_invites WHERE id = ?', [$inv['id']]);
        Audit::log($inv['workspace_id'] === null ? 'organizacao.entrou' : 'membro.entrou', $user, $inv['workspace_id'], $inv['role'], $inv['org_id']);
    }
}
