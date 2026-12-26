<?php
declare(strict_types=1);

// Páginas abertas em cada sessão. Quando todas fecham, a sessão acaba.
return [
    "CREATE TABLE IF NOT EXISTS gf_session_pages (
        session_id CHAR(64) NOT NULL,
        page CHAR(32) NOT NULL,
        closed_at DATETIME NULL,
        PRIMARY KEY (session_id, page),
        FOREIGN KEY (session_id) REFERENCES gf_sessions (id_hash) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
];
