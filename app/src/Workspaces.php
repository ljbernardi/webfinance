<?php
declare(strict_types=1);

namespace Gf;

final class Workspaces
{
    public const array ROLES = ['leitor' => 1, 'editor' => 2, 'admin' => 3];

    /**
     * Única porta de entrada para os dados de um espaço. Quem não é membro recebe "não encontrado",
     * para não descobrir quais espaços existem.
     *
     * @return array<string,mixed>
     */
    public static function access(int $id, string $minRole): array
    {
        $w = Db::one(
            'SELECT w.*, m.role FROM gf_workspaces w JOIN gf_members m ON m.workspace_id = w.id WHERE w.id = ? AND m.user_id = ?',
            [$id, Session::userId()]
        ) ?? throw HttpError::notFound();
        if (self::ROLES[$w['role']] < self::ROLES[$minRole]) {
            throw new HttpError(403, 'Seu papel neste espaço não permite esta ação.');
        }
        return $w;
    }

    /** Trava o espaço e só então confere o papel. Chame dentro de Db::tx antes de mudar membros. */
    public static function lockAccess(int $id, string $minRole): array
    {
        Db::run('SELECT id FROM gf_workspaces WHERE id = ? FOR UPDATE', [$id])->fetchAll();
        Db::run('SELECT user_id FROM gf_members WHERE workspace_id = ? FOR UPDATE', [$id])->fetchAll();
        return self::access($id, $minRole);
    }

    public static function create(string $name, string $kind, array $user): int
    {
        if (!in_array($kind, ['casa', 'negocio'], true)) {
            throw new UserError('Escolha o tipo do espaço.');
        }
        Db::run('INSERT INTO gf_workspaces (name, kind, created_at) VALUES (?, ?, UTC_TIMESTAMP())', [$name, $kind]);
        $id = Db::id();
        Db::run("INSERT INTO gf_members VALUES (?, ?, 'admin', UTC_TIMESTAMP())", [$id, $user['id']]);
        Ledger::seedCategories($id, $kind);
        Audit::log('espaco.criado', $user, $id, $name);
        return $id;
    }

    public static function role(string $role): string
    {
        return isset(self::ROLES[$role]) ? $role : throw new UserError('Escolha um papel válido.');
    }

    public static function ensureOtherAdmin(int $id, int $userId): void
    {
        if (!(int) Db::value("SELECT COUNT(*) FROM gf_members WHERE workspace_id = ? AND role = 'admin' AND user_id <> ?", [$id, $userId])) {
            throw new UserError('O espaço precisa de pelo menos um administrador. Promova outra pessoa antes.');
        }
    }
}
