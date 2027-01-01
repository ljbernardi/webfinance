<?php
declare(strict_types=1);

// Troca de e-mail à espera da confirmação no endereço novo. Nada do que já existe muda.
return [
    "CREATE TABLE IF NOT EXISTS gf_email_changes (
        user_id INT UNSIGNED PRIMARY KEY,
        email VARCHAR(190) NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
