<?php
declare(strict_types=1);

$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
$who = 'version INT UNSIGNED NOT NULL DEFAULT 1, updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL,
        FOREIGN KEY (updated_by) REFERENCES gf_users (id) ON DELETE SET NULL';

// O ALTER fica por último e é uma instrução só: se algo falhar antes, a atualização pode ser repetida.
return [
    "CREATE TABLE IF NOT EXISTS gf_loans (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        direction ENUM('fornecido','tomado') NOT NULL,
        name VARCHAR(60) NOT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        archived TINYINT(1) NOT NULL DEFAULT 0,
        import_id INT UNSIGNED NULL,
        $who,
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_investments (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        kind ENUM('renda_fixa','acoes','fundo','previdencia','consorcio','outro') NOT NULL,
        owner VARCHAR(60) NOT NULL DEFAULT '',
        archived TINYINT(1) NOT NULL DEFAULT 0,
        import_id INT UNSIGNED NULL,
        $who,
        UNIQUE KEY (workspace_id, name),
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_investment_values (
        investment_id INT UNSIGNED NOT NULL,
        date DATE NOT NULL,
        value_cents BIGINT NOT NULL,
        PRIMARY KEY (investment_id, date),
        FOREIGN KEY (investment_id) REFERENCES gf_investments (id) ON DELETE CASCADE,
        CHECK (value_cents >= 0)
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_imports (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        status ENUM('previa','feita','desfeita') NOT NULL,
        data MEDIUMTEXT NOT NULL,
        created_at DATETIME NOT NULL,
        KEY (workspace_id, status),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE SET NULL
    ) $t",
    'ALTER TABLE gf_accounts ADD COLUMN IF NOT EXISTS import_id INT UNSIGNED NULL',
    'ALTER TABLE gf_cards ADD COLUMN IF NOT EXISTS import_id INT UNSIGNED NULL',
    'ALTER TABLE gf_categories ADD COLUMN IF NOT EXISTS import_id INT UNSIGNED NULL',
    "ALTER TABLE gf_entries
        MODIFY type ENUM('receita','despesa','transferencia','fatura','emp_sai','emp_entra','aplicacao','resgate','ajuste_sai','ajuste_entra') NOT NULL,
        ADD COLUMN IF NOT EXISTS loan_id INT UNSIGNED NULL,
        ADD COLUMN IF NOT EXISTS investment_id INT UNSIGNED NULL,
        ADD COLUMN IF NOT EXISTS interest_cents BIGINT NOT NULL DEFAULT 0,
        ADD COLUMN IF NOT EXISTS import_id INT UNSIGNED NULL,
        ADD KEY IF NOT EXISTS import_id (import_id),
        ADD CONSTRAINT gf_entries_loan FOREIGN KEY IF NOT EXISTS gf_entries_loan (workspace_id, loan_id) REFERENCES gf_loans (workspace_id, id),
        ADD CONSTRAINT gf_entries_inv FOREIGN KEY IF NOT EXISTS gf_entries_inv (workspace_id, investment_id) REFERENCES gf_investments (workspace_id, id),
        DROP CONSTRAINT IF EXISTS CONSTRAINT_2,
        DROP CONSTRAINT IF EXISTS gf_entries_shape,
        ADD CONSTRAINT gf_entries_shape CHECK (interest_cents BETWEEN 0 AND amount_cents AND CASE
            WHEN type = 'transferencia' THEN account_id IS NOT NULL AND to_account_id IS NOT NULL AND account_id <> to_account_id AND card_id IS NULL
            WHEN type = 'fatura' THEN account_id IS NOT NULL AND card_id IS NOT NULL AND invoice_month IS NOT NULL AND to_account_id IS NULL
            WHEN type IN ('emp_sai', 'emp_entra') THEN loan_id IS NOT NULL AND card_id IS NULL AND to_account_id IS NULL
            WHEN type IN ('aplicacao', 'resgate') THEN investment_id IS NOT NULL AND card_id IS NULL AND to_account_id IS NULL
            WHEN type IN ('ajuste_sai', 'ajuste_entra') THEN account_id IS NOT NULL AND card_id IS NULL AND to_account_id IS NULL
            ELSE (account_id IS NULL) <> (card_id IS NULL) AND (card_id IS NULL) = (invoice_month IS NULL) AND to_account_id IS NULL AND category_id IS NOT NULL
        END)",
];
