<?php
declare(strict_types=1);

// Organizações, acima dos espaços, e auditoria encadeada. Nada é apagado: os espaços que já existem vão para a
// organização "Principal", que quem administra o sistema passa a administrar e pode renomear. Cada passo pode ser repetido.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
return [
    // A organização excluída continua aqui, sem conteúdo, para a auditoria dela não perder o nome.
    "CREATE TABLE IF NOT EXISTS gf_orgs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        seal_mail TINYINT(1) NOT NULL DEFAULT 1,
        seal_at DATETIME NULL,
        suspended_at DATETIME NULL,
        deleted_at DATETIME NULL,
        backup_file VARCHAR(120) NULL,
        backup_bytes BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_org_members (
        org_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        admin TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (org_id, user_id),
        FOREIGN KEY (org_id) REFERENCES gf_orgs (id),
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) $t",
    // Em uma instalação nova ainda não há ninguém, e quem cria a primeira organização é o instalador.
    "INSERT INTO gf_orgs (name, created_at) SELECT 'Principal', UTC_TIMESTAMP() FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM gf_orgs) AND EXISTS (SELECT 1 FROM gf_users)",

    'ALTER TABLE gf_workspaces ADD COLUMN IF NOT EXISTS org_id INT UNSIGNED NULL AFTER id',
    'UPDATE gf_workspaces SET org_id = (SELECT MIN(id) FROM gf_orgs) WHERE org_id IS NULL',
    'ALTER TABLE gf_workspaces MODIFY org_id INT UNSIGNED NOT NULL,
        ADD CONSTRAINT gf_workspaces_org FOREIGN KEY IF NOT EXISTS gf_workspaces_org (org_id) REFERENCES gf_orgs (id)',
    'INSERT IGNORE INTO gf_org_members (org_id, user_id, admin, created_at)
        SELECT o.id, u.id, 1, UTC_TIMESTAMP() FROM gf_users u JOIN gf_orgs o ON o.id = (SELECT MIN(id) FROM gf_orgs) WHERE u.admin = 1',
    'INSERT IGNORE INTO gf_org_members (org_id, user_id, admin, created_at)
        SELECT w.org_id, m.user_id, 0, MIN(m.created_at) FROM gf_members m JOIN gf_workspaces w ON w.id = m.workspace_id GROUP BY w.org_id, m.user_id',

    // Convite sem espaço é para a organização.
    "ALTER TABLE gf_invites ADD COLUMN IF NOT EXISTS org_id INT UNSIGNED NULL AFTER id,
        MODIFY workspace_id INT UNSIGNED NULL,
        MODIFY role ENUM('admin','editor','leitor','membro') NOT NULL",
    'UPDATE gf_invites i JOIN gf_workspaces w ON w.id = i.workspace_id SET i.org_id = w.org_id WHERE i.org_id IS NULL',
    'ALTER TABLE gf_invites MODIFY org_id INT UNSIGNED NOT NULL,
        ADD CONSTRAINT gf_invites_org FOREIGN KEY IF NOT EXISTS gf_invites_org (org_id) REFERENCES gf_orgs (id)',

    'ALTER TABLE gf_deleted_workspaces ADD COLUMN IF NOT EXISTS org_id INT UNSIGNED NULL AFTER id',
    'UPDATE gf_deleted_workspaces SET org_id = (SELECT MIN(id) FROM gf_orgs) WHERE org_id IS NULL',
    'ALTER TABLE gf_deleted_workspaces MODIFY org_id INT UNSIGNED NOT NULL,
        ADD CONSTRAINT gf_deleted_workspaces_org FOREIGN KEY IF NOT EXISTS gf_deleted_workspaces_org (org_id) REFERENCES gf_orgs (id)',

    // Auditoria: org_id 0 é a do sistema. details NULL é um detalhe financeiro apagado junto com o espaço.
    'ALTER TABLE gf_audit ADD COLUMN IF NOT EXISTS org_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER id,
        ADD COLUMN IF NOT EXISTS seq BIGINT UNSIGNED NULL AFTER org_id,
        ADD COLUMN IF NOT EXISTS salt CHAR(32) NULL,
        ADD COLUMN IF NOT EXISTS details_hash CHAR(64) NULL,
        ADD COLUMN IF NOT EXISTS hash CHAR(64) NULL,
        MODIFY details TEXT NULL,
        ADD UNIQUE KEY IF NOT EXISTS org_seq (org_id, seq)',
    "CREATE TABLE IF NOT EXISTS gf_audit_heads (
        org_id INT UNSIGNED PRIMARY KEY,
        seq BIGINT UNSIGNED NOT NULL,
        hash CHAR(64) NOT NULL
    ) $t",
    'UPDATE gf_audit a JOIN gf_workspaces w ON w.id = a.workspace_id SET a.org_id = w.org_id WHERE a.seq IS NULL',
    Gf\Audit::adopt(...),
];
