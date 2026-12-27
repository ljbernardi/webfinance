<?php
declare(strict_types=1);

// Moeda de cada pessoa e de cada cadastro, e carteiras. Tudo o que já existe continua em reais.
$currency = "ADD COLUMN IF NOT EXISTS currency VARCHAR(8) NOT NULL DEFAULT 'BRL'";
return [
    // Vazio: a pessoa ainda precisa escolher na lista.
    "ALTER TABLE gf_users $currency",
    "ALTER TABLE gf_accounts MODIFY kind ENUM('corrente','poupanca','dinheiro','outra','carteira','cripto') NOT NULL, $currency",
    "ALTER TABLE gf_cards $currency",
    "ALTER TABLE gf_loans $currency",
    "ALTER TABLE gf_investments $currency",
    // Valor que entra na outra conta, só em transferência entre moedas diferentes.
    "ALTER TABLE gf_entries
        ADD COLUMN IF NOT EXISTS to_amount_cents BIGINT NULL,
        DROP CONSTRAINT IF EXISTS gf_entries_to_amount,
        ADD CONSTRAINT gf_entries_to_amount CHECK (to_amount_cents IS NULL OR (type = 'transferencia' AND to_amount_cents > 0))",
];
