<?php
declare(strict_types=1);

// Cotações e valor de venda das criptomoedas. O valor de venda é sempre em centavos de real; NULL é não informado.
return [
    // Criptomoeda: quantos dólares vale uma unidade. Moeda oficial: quantas unidades vale um dólar.
    'CREATE TABLE IF NOT EXISTS gf_quotes (
        code VARCHAR(8) NOT NULL PRIMARY KEY,
        rate DOUBLE NOT NULL,
        updated_at DATETIME NOT NULL,
        CHECK (rate > 0)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    "ALTER TABLE gf_entries
        ADD COLUMN IF NOT EXISTS sale_cents BIGINT NULL,
        DROP CONSTRAINT IF EXISTS gf_entries_sale,
        ADD CONSTRAINT gf_entries_sale CHECK (sale_cents IS NULL OR (type IN ('despesa', 'transferencia') AND cost_cents IS NULL AND sale_cents BETWEEN 0 AND 9999999999999))",
];
