<?php
declare(strict_types=1);

// Último backup de cada espaço apagado. Fica fora de gf_backups, que some junto com o espaço e tem limite de quantidade.
return [
    "CREATE TABLE IF NOT EXISTS gf_deleted_workspaces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        file VARCHAR(120) NOT NULL,
        bytes INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
