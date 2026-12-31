<?php
declare(strict_types=1);

namespace Gf;

final class Workspaces
{
    public const array ROLES = ['leitor' => 1, 'editor' => 2, 'admin' => 3];

    /** Quem administra a organização administra todos os espaços dela. Os demais têm o papel dado em cada espaço. */
    private const string PEOPLE = "FROM gf_workspaces w JOIN gf_orgs o ON o.id = w.org_id JOIN gf_org_members g ON g.org_id = w.org_id
        LEFT JOIN gf_members m ON m.workspace_id = w.id AND m.user_id = g.user_id WHERE (g.admin = 1 OR m.user_id IS NOT NULL)";
    private const string ROLE = "IF(g.admin = 1, 'admin', m.role) AS role";

    /** @return array<string,mixed>|null */
    private static function find(int $id): ?array
    {
        return Db::one('SELECT w.*, ' . self::ROLE . ', g.admin AS org_admin, o.name AS org_name, o.suspended_at ' . self::PEOPLE . ' AND w.id = ? AND g.user_id = ?', [$id, Session::userId()]);
    }

    /**
     * Única porta de entrada para os dados de um espaço. Quem não participa recebe "não encontrado",
     * para não descobrir quais espaços existem.
     *
     * @return array<string,mixed>
     */
    public static function access(int $id, string $minRole): array
    {
        $w = self::find($id) ?? throw HttpError::notFound();
        if ($w['suspended_at'] !== null) {
            throw Orgs::suspended();
        }
        if (self::ROLES[$w['role']] < self::ROLES[$minRole]) {
            throw new HttpError(403, 'Seu papel neste espaço não permite esta ação.');
        }
        return $w;
    }

    /** Só para quem administra a organização do espaço. */
    public static function owned(int $id): array
    {
        $w = self::access($id, 'admin');
        return $w['org_admin'] ? $w : throw new HttpError(403, 'Só quem administra a organização pode fazer isso.');
    }

    /** A pessoa conectada entra neste espaço? */
    public static function visible(int $id): bool
    {
        $w = self::find($id);
        return $w !== null && $w['suspended_at'] === null;
    }

    /** Trava o espaço e só então confere o papel. Chame dentro de Db::tx antes de mudar membros. */
    public static function lockAccess(int $id, string $minRole): array
    {
        Db::run('SELECT id FROM gf_workspaces WHERE id = ? FOR UPDATE', [$id])->fetchAll();
        Db::run('SELECT g.user_id FROM gf_org_members g JOIN gf_workspaces w ON w.org_id = g.org_id WHERE w.id = ? FOR UPDATE', [$id])->fetchAll();
        Db::run('SELECT user_id FROM gf_members WHERE workspace_id = ? FOR UPDATE', [$id])->fetchAll();
        return self::access($id, $minRole);
    }

    /** Os espaços da organização em que a pessoa conectada entra. @return list<array<string,mixed>> */
    public static function mine(int $orgId): array
    {
        return Db::all('SELECT w.id, w.name, w.kind, ' . self::ROLE . ', (SELECT COUNT(*) FROM gf_org_members x WHERE x.org_id = w.org_id
                AND (x.admin = 1 OR EXISTS (SELECT 1 FROM gf_members y WHERE y.workspace_id = w.id AND y.user_id = x.user_id))) AS people
            ' . self::PEOPLE . ' AND w.org_id = ? AND g.user_id = ? ORDER BY w.name, w.id', [$orgId, Session::userId()]);
    }

    /** Todos os que entram no espaço. @return list<array{id:int,name:string,email:string,lang:string,role:string,org_admin:int}> */
    public static function people(int $id): array
    {
        return Db::all('SELECT u.id, u.name, u.email, u.lang, x.role, x.org_admin FROM (SELECT g.user_id, g.admin AS org_admin, ' . self::ROLE . ' ' . self::PEOPLE . ' AND w.id = ?) x
            JOIN gf_users u ON u.id = x.user_id ORDER BY u.name, u.id', [$id]);
    }

    public static function create(int $orgId, string $name, string $kind, array $user): int
    {
        if (!in_array($kind, ['casa', 'negocio'], true)) {
            throw new UserError('Escolha o tipo do espaço.');
        }
        Db::run('INSERT INTO gf_workspaces (org_id, name, kind, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())', [$orgId, $name, $kind]);
        $id = Db::id();
        Ledger::seedCategories($id, $kind);
        Audit::log('espaco.criado', $user, $id, $name);
        return $id;
    }

    public static function role(string $role): string
    {
        return isset(self::ROLES[$role]) ? $role : throw new UserError('Escolha um papel válido.');
    }
}
