<?php
declare(strict_types=1);

// Carimbos de tempo: a assinatura de um serviço externo de que a corrente da auditoria existia, daquele jeito, naquele dia.
return [
    'CREATE TABLE IF NOT EXISTS gf_audit_stamps (
        org_id INT UNSIGNED NOT NULL,
        seq BIGINT UNSIGNED NOT NULL,
        at DATETIME NOT NULL,
        token MEDIUMBLOB NOT NULL,
        PRIMARY KEY (org_id, seq)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    'ALTER TABLE gf_audit_heads ADD COLUMN IF NOT EXISTS stamp_tried_at DATETIME NULL',
];
