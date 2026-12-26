<?php
declare(strict_types=1);

// Painel de administração: duração da sessão dos usuários e backup automático por espaço.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
return [
    "CREATE TABLE IF NOT EXISTS gf_settings (k VARCHAR(40) PRIMARY KEY, v VARCHAR(200) NOT NULL) $t",
    'ALTER TABLE gf_users ADD COLUMN IF NOT EXISTS admin TINYINT(1) NOT NULL DEFAULT 0',
    // Quem instalou administra o sistema. É sempre a primeira conta.
    'UPDATE gf_users SET admin = 1 ORDER BY id LIMIT 1',
    // Sessão que continua depois de fechar a última aba.
    'ALTER TABLE gf_sessions ADD COLUMN IF NOT EXISTS stays TINYINT(1) NOT NULL DEFAULT 0',
    "ALTER TABLE gf_workspaces
        ADD COLUMN IF NOT EXISTS backup_every VARCHAR(10) NOT NULL DEFAULT 'semana',
        ADD COLUMN IF NOT EXISTS backup_at DATETIME NULL,
        ADD COLUMN IF NOT EXISTS backup_tried_at DATETIME NULL,
        ADD COLUMN IF NOT EXISTS backup_failed TINYINT(1) NOT NULL DEFAULT 0",
    "CREATE TABLE IF NOT EXISTS gf_backups (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        file VARCHAR(120) NOT NULL,
        bytes INT UNSIGNED NOT NULL,
        created_at DATETIME NOT NULL,
        KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE
    ) $t",
];
