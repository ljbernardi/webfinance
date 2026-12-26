<?php
declare(strict_types=1);

$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
$who = 'version INT UNSIGNED NOT NULL DEFAULT 1, updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL,
        FOREIGN KEY (updated_by) REFERENCES gf_users (id) ON DELETE SET NULL';

// As chaves estrangeiras levam o espaço junto, para o próprio banco recusar a mistura de dados entre espaços.
$sql = [
    "CREATE TABLE IF NOT EXISTS gf_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        type ENUM('receita','despesa') NOT NULL,
        name VARCHAR(60) NOT NULL,
        archived TINYINT(1) NOT NULL DEFAULT 0,
        $who,
        UNIQUE KEY (workspace_id, type, name),
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_accounts (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        kind ENUM('corrente','poupanca','dinheiro','outra') NOT NULL,
        opening_cents BIGINT NOT NULL,
        opening_date DATE NOT NULL,
        archived TINYINT(1) NOT NULL DEFAULT 0,
        $who,
        UNIQUE KEY (workspace_id, name),
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_cards (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        closing_day TINYINT UNSIGNED NOT NULL,
        due_day TINYINT UNSIGNED NOT NULL,
        limit_cents BIGINT NULL,
        archived TINYINT(1) NOT NULL DEFAULT 0,
        $who,
        UNIQUE KEY (workspace_id, name),
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        CHECK (closing_day BETWEEN 1 AND 31 AND due_day BETWEEN 1 AND 31)
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_recurring (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        type ENUM('receita','despesa') NOT NULL,
        description VARCHAR(120) NOT NULL,
        amount_cents BIGINT NOT NULL,
        account_id INT UNSIGNED NULL,
        card_id INT UNSIGNED NULL,
        category_id INT UNSIGNED NOT NULL,
        person_id INT UNSIGNED NULL,
        day TINYINT UNSIGNED NOT NULL,
        generated_until DATE NOT NULL,
        active TINYINT(1) NOT NULL DEFAULT 1,
        $who,
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (workspace_id, account_id) REFERENCES gf_accounts (workspace_id, id),
        FOREIGN KEY (workspace_id, card_id) REFERENCES gf_cards (workspace_id, id),
        FOREIGN KEY (workspace_id, category_id) REFERENCES gf_categories (workspace_id, id),
        FOREIGN KEY (person_id) REFERENCES gf_users (id) ON DELETE SET NULL,
        CHECK (amount_cents > 0 AND day BETWEEN 1 AND 31 AND (account_id IS NULL) <> (card_id IS NULL))
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_entries (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        type ENUM('receita','despesa','transferencia','fatura') NOT NULL,
        date DATE NOT NULL,
        description VARCHAR(120) NOT NULL,
        amount_cents BIGINT NOT NULL,
        account_id INT UNSIGNED NULL,
        to_account_id INT UNSIGNED NULL,
        card_id INT UNSIGNED NULL,
        invoice_month DATE NULL,
        category_id INT UNSIGNED NULL,
        person_id INT UNSIGNED NULL,
        paid TINYINT(1) NOT NULL,
        group_key CHAR(16) NULL,
        part SMALLINT UNSIGNED NULL,
        parts SMALLINT UNSIGNED NULL,
        recurring_id INT UNSIGNED NULL,
        recurring_month DATE NULL,
        deleted_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        $who,
        UNIQUE KEY (recurring_id, recurring_month),
        KEY (workspace_id, date),
        KEY (card_id, invoice_month),
        KEY (group_key),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (workspace_id, account_id) REFERENCES gf_accounts (workspace_id, id),
        FOREIGN KEY (workspace_id, to_account_id) REFERENCES gf_accounts (workspace_id, id),
        FOREIGN KEY (workspace_id, card_id) REFERENCES gf_cards (workspace_id, id),
        FOREIGN KEY (workspace_id, category_id) REFERENCES gf_categories (workspace_id, id),
        FOREIGN KEY (workspace_id, recurring_id) REFERENCES gf_recurring (workspace_id, id),
        FOREIGN KEY (person_id) REFERENCES gf_users (id) ON DELETE SET NULL,
        CHECK (amount_cents > 0),
        CHECK (CASE type
            WHEN 'transferencia' THEN account_id IS NOT NULL AND to_account_id IS NOT NULL AND account_id <> to_account_id AND card_id IS NULL
            WHEN 'fatura' THEN account_id IS NOT NULL AND card_id IS NOT NULL AND invoice_month IS NOT NULL AND to_account_id IS NULL
            ELSE (account_id IS NULL) <> (card_id IS NULL) AND (card_id IS NULL) = (invoice_month IS NULL) AND to_account_id IS NULL AND category_id IS NOT NULL
        END)
    ) $t",
];
foreach (Gf\Ledger::DEFAULT_CATEGORIES as $kind => $types) {
    foreach ($types as $type => $names) {
        foreach ($names as $name) {
            $sql[] = "INSERT IGNORE INTO gf_categories (workspace_id, type, name, updated_at)
                      SELECT id, '$type', '$name', UTC_TIMESTAMP() FROM gf_workspaces WHERE kind = '$kind'";
        }
    }
}

return $sql;
