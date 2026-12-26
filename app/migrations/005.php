<?php
declare(strict_types=1);

// Aparência escolhida por cada pessoa.
return [
    "ALTER TABLE gf_users
        ADD COLUMN IF NOT EXISTS theme VARCHAR(20) NOT NULL DEFAULT 'tinta',
        ADD COLUMN IF NOT EXISTS theme_mode VARCHAR(10) NOT NULL DEFAULT 'auto'",
];
