<?php
declare(strict_types=1);

// Senha dos backups automáticos, pessoas de cada espaço apagado e entrega dos convites.
return [
    'ALTER TABLE gf_workspaces ADD COLUMN IF NOT EXISTS backup_public TEXT NULL, ADD COLUMN IF NOT EXISTS backup_private TEXT NULL',
    'ALTER TABLE gf_backups ADD COLUMN IF NOT EXISTS locked TINYINT(1) NOT NULL DEFAULT 0',
    'ALTER TABLE gf_deleted_workspaces ADD COLUMN IF NOT EXISTS locked TINYINT(1) NOT NULL DEFAULT 0, ADD COLUMN IF NOT EXISTS members TEXT NULL',
    // Os convites que já existem foram entregues antes desta versão.
    'ALTER TABLE gf_invites ADD COLUMN IF NOT EXISTS delivered TINYINT(1) NOT NULL DEFAULT 1',
    // Convite só vale enquanto quem convidou administra o espaço.
    "DELETE i FROM gf_invites i LEFT JOIN gf_members m ON m.workspace_id = i.workspace_id AND m.user_id = i.invited_by AND m.role = 'admin' WHERE m.user_id IS NULL",
];
