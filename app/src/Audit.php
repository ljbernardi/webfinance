<?php
declare(strict_types=1);

namespace Gf;

final class Audit
{
    /** @param array{id:int,name:string}|null $user */
    public static function log(string $action, ?array $user, ?int $workspaceId = null, string $details = ''): void
    {
        Db::run(
            'INSERT INTO gf_audit (workspace_id, user_id, user_name, action, details, ip, created_at)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())',
            [$workspaceId, $user['id'] ?? null, $user['name'] ?? '', $action, mb_substr($details, 0, 2000), Request::ip()]
        );
    }
}
