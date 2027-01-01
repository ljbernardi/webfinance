<?php
declare(strict_types=1);

namespace Gf;

/**
 * Organizações: o nível acima dos espaços. Cada uma funciona como um sistema à parte, com suas pessoas e auditoria.
 * As pessoas são as mesmas no sistema inteiro, mas só alcançam as organizações e os espaços em que foram colocadas.
 */
final class Orgs
{
    /** As da pessoa conectada, inclusive as suspensas. @return list<array<string,mixed>> */
    public static function mine(): array
    {
        return Db::all('SELECT o.id, o.name, o.suspended_at, g.admin, (SELECT COUNT(*) FROM gf_workspaces w WHERE w.org_id = o.id
                AND (g.admin = 1 OR EXISTS (SELECT 1 FROM gf_members m WHERE m.workspace_id = w.id AND m.user_id = g.user_id))) AS spaces
            FROM gf_org_members g JOIN gf_orgs o ON o.id = g.org_id WHERE g.user_id = ? AND o.deleted_at IS NULL ORDER BY o.name, o.id', [Session::userId()]);
    }

    /** A pedida ou, sem pedido, a única da pessoa. Nulo quando ela precisa escolher. @return array<string,mixed>|null */
    public static function pick(int $id): ?array
    {
        $list = self::mine();
        if ($id === 0) {
            return count($list) === 1 ? $list[0] : null;
        }
        return array_find($list, static fn (array $o): bool => $o['id'] === $id) ?? throw HttpError::notFound();
    }

    /** Só para quem administra a organização. Os demais recebem "não encontrado". @return array<string,mixed> */
    public static function access(int $id): array
    {
        $o = Db::one('SELECT o.*, 1 AS admin FROM gf_orgs o JOIN gf_org_members g ON g.org_id = o.id AND g.user_id = ? AND g.admin = 1 WHERE o.id = ? AND o.deleted_at IS NULL', [Session::userId(), $id])
            ?? throw HttpError::notFound();
        return $o['suspended_at'] === null ? $o : throw self::suspended();
    }

    /**
     * Pessoas, nome e auditoria: quem administra a organização ou quem administra o sistema. Este segundo não ganha
     * acesso aos espaços; admin diz se a pessoa administra a organização.
     *
     * @return array<string,mixed>
     */
    public static function manage(int $id): array
    {
        if (!Auth::user()['admin']) {
            return self::access($id);
        }
        return Db::one('SELECT o.*, COALESCE(g.admin, 0) AS admin FROM gf_orgs o LEFT JOIN gf_org_members g ON g.org_id = o.id AND g.user_id = ? WHERE o.id = ? AND o.deleted_at IS NULL', [Session::userId(), $id])
            ?? throw HttpError::notFound();
    }

    public static function suspended(): HttpError
    {
        return new HttpError(403, 'Esta organização está suspensa. Os dados continuam guardados. Fale com quem administra o sistema.');
    }

    /** Trava a organização e só então confere o acesso. Chame dentro de Db::tx antes de mudar pessoas. */
    public static function lockManage(int $id): array
    {
        self::lock($id);
        return self::manage($id);
    }

    public static function lock(int $id): void
    {
        Db::run('SELECT id FROM gf_orgs WHERE id = ? FOR UPDATE', [$id])->fetchAll();
        Db::run('SELECT user_id FROM gf_org_members WHERE org_id = ? FOR UPDATE', [$id])->fetchAll();
    }

    public static function create(string $name, array $user): int
    {
        Db::run('INSERT INTO gf_orgs (name, created_at) VALUES (?, UTC_TIMESTAMP())', [$name]);
        $id = Db::id();
        Audit::log('organizacao.criada', $user, null, $name, $id);
        return $id;
    }

    /** Quem já está continua, e nunca perde a administração por aqui. */
    public static function join(int $id, int $userId, bool $admin): void
    {
        Db::run('INSERT INTO gf_org_members (org_id, user_id, admin, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE admin = GREATEST(admin, VALUES(admin))', [$id, $userId, (int) $admin]);
    }

    /** Os convites que a pessoa deixou de poder fazer perdem o valor. */
    public static function dropInvites(int $org, int $user): void
    {
        foreach (Db::all("SELECT i.id, i.email, i.workspace_id FROM gf_invites i LEFT JOIN gf_members m ON m.workspace_id = i.workspace_id AND m.user_id = i.invited_by AND m.role = 'admin'
            WHERE i.org_id = ? AND i.invited_by = ? AND m.user_id IS NULL", [$org, $user]) as $i) {
            Db::run('DELETE FROM gf_invites WHERE id = ?', [$i['id']]);
            Audit::log('convite.cancelado', Auth::user(), $i['workspace_id'], $i['email'], $org);
        }
    }

    /** Tira a pessoa da organização e de todos os espaços dela. Chame dentro de Db::tx, com a organização travada. @param array<string,mixed> $p */
    public static function dismiss(int $id, array $p, string $action): void
    {
        Db::run('DELETE m FROM gf_members m JOIN gf_workspaces w ON w.id = m.workspace_id WHERE w.org_id = ? AND m.user_id = ?', [$id, $p['id']]);
        Db::run('DELETE FROM gf_org_members WHERE org_id = ? AND user_id = ?', [$id, $p['id']]);
        self::dropInvites($id, $p['id']);
        // Um convite antigo não pode trazer a pessoa de volta.
        Db::run('DELETE FROM gf_invites WHERE org_id = ? AND email = ?', [$id, $p['email']]);
        Audit::log($action, Auth::user(), null, $p['name'], $id);
    }

    public static function ensureOtherAdmin(int $id, int $userId): void
    {
        if (!Db::value('SELECT 1 FROM gf_org_members WHERE org_id = ? AND admin = 1 AND user_id <> ? LIMIT 1', [$id, $userId])) {
            throw new UserError('A organização precisa de pelo menos um administrador. Promova outra pessoa antes.');
        }
    }

    /** @return list<array<string,mixed>> */
    public static function people(int $id): array
    {
        return Db::all('SELECT u.id, u.name, u.email, g.admin, (SELECT COUNT(*) FROM gf_members m JOIN gf_workspaces w ON w.id = m.workspace_id WHERE w.org_id = g.org_id AND m.user_id = u.id) AS spaces
            FROM gf_org_members g JOIN gf_users u ON u.id = g.user_id WHERE g.org_id = ? ORDER BY u.name, u.id', [$id]);
    }
}
