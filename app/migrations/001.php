<?php
declare(strict_types=1);

$t = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

return [
    "CREATE TABLE gf_users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(100) NOT NULL,
        email VARCHAR(190) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        totp_secret VARCHAR(255) NULL,
        totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
        totp_last_step BIGINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL
    ) $t",
    "CREATE TABLE gf_recovery_codes (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        code_hash CHAR(64) NOT NULL,
        used_at DATETIME NULL,
        UNIQUE KEY (user_id, code_hash),
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE gf_sessions (
        id_hash CHAR(64) PRIMARY KEY,
        user_id INT UNSIGNED NULL,
        pending_user_id INT UNSIGNED NULL,
        data TEXT NOT NULL,
        ip VARCHAR(45) NOT NULL,
        agent VARCHAR(200) NOT NULL,
        created_at DATETIME NOT NULL,
        seen_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        KEY (expires_at),
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE,
        FOREIGN KEY (pending_user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE gf_rate_limits (
        k CHAR(64) PRIMARY KEY,
        hits INT UNSIGNED NOT NULL,
        reset_at DATETIME NOT NULL,
        KEY (reset_at)
    ) $t",
    "CREATE TABLE gf_password_resets (
        token_hash CHAR(64) PRIMARY KEY,
        user_id INT UNSIGNED NOT NULL,
        expires_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE gf_workspaces (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(80) NOT NULL,
        kind ENUM('casa','negocio') NOT NULL,
        version INT UNSIGNED NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL
    ) $t",
    "CREATE TABLE gf_members (
        workspace_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        role ENUM('admin','editor','leitor') NOT NULL,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (workspace_id, user_id),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES gf_users (id) ON DELETE CASCADE
    ) $t",
    "CREATE TABLE gf_invites (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        email VARCHAR(190) NOT NULL,
        role ENUM('admin','editor','leitor') NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        invited_by INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL,
        UNIQUE KEY (workspace_id, email),
        FOREIGN KEY (workspace_id) REFERENCES gf_workspaces (id) ON DELETE CASCADE,
        FOREIGN KEY (invited_by) REFERENCES gf_users (id) ON DELETE SET NULL
    ) $t",
    "CREATE TABLE gf_audit (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        workspace_id INT UNSIGNED NULL,
        user_id INT UNSIGNED NULL,
        user_name VARCHAR(100) NOT NULL,
        action VARCHAR(60) NOT NULL,
        details TEXT NOT NULL,
        ip VARCHAR(45) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY (workspace_id, id),
        KEY (user_id, id)
    ) $t",
];
