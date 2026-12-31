<?php
declare(strict_types=1);

// Veículos: cadastro, odômetro, abastecimentos e manutenções. Nada do que já existe muda.
// O gasto que mexe nas contas continua em gf_entries, que passa a apontar para o registro do veículo.
$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
$who = 'version INT UNSIGNED NOT NULL DEFAULT 1, updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL,
        FOREIGN KEY (updated_by) REFERENCES gf_users (id) ON DELETE SET NULL';

return [
    "CREATE TABLE IF NOT EXISTS gf_vehicles (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        maker VARCHAR(60) NOT NULL DEFAULT '',
        model VARCHAR(60) NOT NULL DEFAULT '',
        plate VARCHAR(12) NOT NULL DEFAULT '',
        tank_ml INT UNSIGNED NOT NULL,
        currency VARCHAR(8) NOT NULL,
        archived TINYINT(1) NOT NULL DEFAULT 0,
        $who,
        UNIQUE KEY (workspace_id, name),
        UNIQUE KEY (workspace_id, id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        CHECK (tank_ml BETWEEN 1000 AND 2000000)
    ) $t",
    // Tipos de serviço do sistema inteiro, cuidados por quem o administra. std guarda o nome padrão em português, como em gf_categories.
    "CREATE TABLE IF NOT EXISTS gf_vehicle_services (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL UNIQUE,
        std VARCHAR(60) NULL,
        archived TINYINT(1) NOT NULL DEFAULT 0,
        version INT UNSIGNED NOT NULL DEFAULT 1
    ) $t",
    'INSERT IGNORE INTO gf_vehicle_services (name, std) VALUES ' . implode(', ', array_map(static fn (string $n): string => "('$n', '$n')", Gf\Vehicles::SERVICES)),
    "CREATE TABLE IF NOT EXISTS gf_vehicle_logs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        vehicle_id INT UNSIGNED NOT NULL,
        kind ENUM('abastecimento','manutencao','despesa','odometro') NOT NULL,
        date DATE NOT NULL,
        odometer INT UNSIGNED NULL,
        amount_cents BIGINT NOT NULL DEFAULT 0,
        full_tank TINYINT(1) NOT NULL DEFAULT 0,
        missed TINYINT(1) NOT NULL DEFAULT 0,
        place VARCHAR(60) NOT NULL DEFAULT '',
        note VARCHAR(200) NOT NULL DEFAULT '',
        deleted_at DATETIME NULL,
        $who,
        UNIQUE KEY (workspace_id, id),
        KEY (vehicle_id, date),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (workspace_id, vehicle_id) REFERENCES gf_vehicles (workspace_id, id),
        CHECK (amount_cents BETWEEN 0 AND 9999999999999 AND odometer <= 9999999 AND CASE kind
            WHEN 'abastecimento' THEN odometer IS NOT NULL AND amount_cents > 0
            WHEN 'odometro' THEN odometer IS NOT NULL AND amount_cents = 0
            ELSE TRUE
        END)
    ) $t",
    "CREATE TABLE IF NOT EXISTS gf_vehicle_fuels (
        log_id INT UNSIGNED NOT NULL,
        fuel ENUM('gasolina','gasolina_aditivada','gasolina_premium','etanol','diesel','diesel_s10') NOT NULL,
        volume_ml INT UNSIGNED NOT NULL,
        amount_cents BIGINT NOT NULL,
        PRIMARY KEY (log_id, fuel),
        FOREIGN KEY (log_id) REFERENCES gf_vehicle_logs (id) ON DELETE CASCADE,
        CHECK (volume_ml BETWEEN 1 AND 9999999 AND amount_cents > 0)
    ) $t",
    // Serviços ou despesas da nota. O nome fica escrito aqui, então mudar a lista de tipos não mexe no histórico.
    "CREATE TABLE IF NOT EXISTS gf_vehicle_items (
        log_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        std VARCHAR(60) NULL,
        amount_cents BIGINT NULL,
        PRIMARY KEY (log_id, name),
        FOREIGN KEY (log_id) REFERENCES gf_vehicle_logs (id) ON DELETE CASCADE,
        CHECK (amount_cents IS NULL OR amount_cents BETWEEN 0 AND 9999999999999)
    ) $t",
    // mailed: 0, nenhum aviso; 1, avisou que está chegando; 2, avisou que atrasou. Se o envio falha, tenta de novo uma hora depois. As colunas last_* desfazem a baixa se o registro for excluído.
    "CREATE TABLE IF NOT EXISTS gf_vehicle_reminders (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        vehicle_id INT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        std VARCHAR(60) NULL,
        due_date DATE NULL,
        due_km INT UNSIGNED NULL,
        every_months SMALLINT UNSIGNED NULL,
        every_km INT UNSIGNED NULL,
        mail TINYINT(1) NOT NULL DEFAULT 1,
        mailed TINYINT UNSIGNED NOT NULL DEFAULT 0,
        mail_failed_at DATETIME NULL,
        done TINYINT(1) NOT NULL DEFAULT 0,
        created_on DATE NOT NULL,
        last_log_id INT UNSIGNED NULL,
        last_date DATE NULL,
        last_km INT UNSIGNED NULL,
        $who,
        KEY (workspace_id, done),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (workspace_id, vehicle_id) REFERENCES gf_vehicles (workspace_id, id),
        CHECK (due_date IS NOT NULL OR due_km IS NOT NULL),
        CHECK (every_months BETWEEN 1 AND 240 AND every_km BETWEEN 1 AND 1000000 AND due_km <= 9999999)
    ) $t",
    "ALTER TABLE gf_entries
        ADD COLUMN IF NOT EXISTS vehicle_log_id INT UNSIGNED NULL,
        ADD CONSTRAINT gf_entries_vehicle FOREIGN KEY IF NOT EXISTS gf_entries_vehicle (workspace_id, vehicle_log_id) REFERENCES gf_vehicle_logs (workspace_id, id),
        DROP CONSTRAINT IF EXISTS gf_entries_vehicle_type,
        ADD CONSTRAINT gf_entries_vehicle_type CHECK (vehicle_log_id IS NULL OR type = 'despesa')",
];
