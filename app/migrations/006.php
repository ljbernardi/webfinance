<?php
declare(strict_types=1);

// Idioma da interface de cada pessoa. Quem já usa o sistema continua em português.
return [
    "ALTER TABLE gf_users ADD COLUMN IF NOT EXISTS lang VARCHAR(5) NOT NULL DEFAULT 'pt'",
];
