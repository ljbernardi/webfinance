<?php
declare(strict_types=1);

// Custo de aquisição das criptomoedas, sempre em centavos de real. NULL quer dizer que não foi informado.
return [
    "ALTER TABLE gf_accounts
        ADD COLUMN IF NOT EXISTS opening_cost_cents BIGINT NULL,
        DROP CONSTRAINT IF EXISTS gf_accounts_opening_cost,
        ADD CONSTRAINT gf_accounts_opening_cost CHECK (opening_cost_cents IS NULL OR (kind = 'cripto' AND opening_cost_cents BETWEEN 0 AND 9999999999999))",
    "ALTER TABLE gf_entries
        ADD COLUMN IF NOT EXISTS cost_cents BIGINT NULL,
        DROP CONSTRAINT IF EXISTS gf_entries_cost,
        ADD CONSTRAINT gf_entries_cost CHECK (cost_cents IS NULL OR (type IN ('receita', 'transferencia', 'emp_entra', 'emp_sai') AND cost_cents BETWEEN 0 AND 9999999999999))",
];
