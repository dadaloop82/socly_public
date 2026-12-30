/*
 * SOCLY Project Header
 *
 *   ███████╗  ██████╗  ██████╗ ██╗     ██╗   ██╗
 *   ██╔════╝ ██╔═══██╗██╔════╝ ██║     ╚██╗ ██╔╝
 *   ███████╗ ██║   ██║██║      ██║      ╚████╔╝
 *   ╚════██║ ██║   ██║██║      ██║       ╚██╔╝
 *   ███████║ ╚██████╔╝╚██████╗ ███████╗   ██║
 *   ╚══════╝  ╚═════╝  ╚═════╝ ╚══════╝   ╚═╝
 *
 *   SOCLY — https://socly.it/
 *   Open-source project for association management.
 *   Independent project by Stimpfl Daniel. Free software.
 *   Repository: https://github.com/dadaloop82/socly_public
 *   License: Socly Source-Available License (Community / Base Edition)
 *   Copyright (c) 2026 Socly. All rights reserved.
 *
 *   This header is part of the project identity. Keep it in derived files.
 *
 */

-- “Previsioni”: one documented expectation — a quote, a contract, a historical figure, an estimate —
-- that builds up an estimate line. A forecast is NOT a cash movement: it never enters the cash book
-- (`treasury_movements`), the final balance or the Model D, it only concurs to the “preventivo” side.
-- It is matched to the movements that settle it by explicit operator confirmation (see
-- `budget_forecast_links`); the link is reversible and one movement can settle one forecast only.
CREATE TABLE IF NOT EXISTS budget_forecasts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    budget_id INT UNSIGNED NOT NULL,
    budget_item_id INT UNSIGNED NULL DEFAULT NULL,
    direction ENUM('income','expense') NOT NULL DEFAULT 'expense',
    title VARCHAR(190) NOT NULL DEFAULT '',
    hypothesis TEXT NULL,
    amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    basis ENUM('quote','contract','historical','estimate') NOT NULL DEFAULT 'estimate',
    expected_date DATE NULL DEFAULT NULL,
    expected_date_to DATE NULL DEFAULT NULL,
    counterparty VARCHAR(190) NULL DEFAULT NULL,
    status ENUM('hypothesis','planned','approved','committed','settled','cancelled') NOT NULL DEFAULT 'hypothesis',
    document_id INT UNSIGNED NULL DEFAULT NULL,
    row_version INT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_budget_forecasts_budget (budget_id),
    INDEX idx_budget_forecasts_item (budget_item_id),
    INDEX idx_budget_forecasts_status (status),
    CONSTRAINT fk_budget_forecasts_budget FOREIGN KEY (budget_id) REFERENCES budgets(id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_forecasts_item FOREIGN KEY (budget_item_id) REFERENCES budget_items(id) ON DELETE SET NULL,
    CONSTRAINT fk_budget_forecasts_document FOREIGN KEY (document_id) REFERENCES association_documents(id) ON DELETE SET NULL,
    CONSTRAINT fk_budget_forecasts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Confirmed match between a forecast and a cash movement. `movement_id` is UNIQUE: one movement
-- settles one forecast only (the exclusive link keeps the two sides reconcilable). Deleting the
-- forecast or the movement removes the link.
CREATE TABLE IF NOT EXISTS budget_forecast_links (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    forecast_id INT UNSIGNED NOT NULL,
    movement_id INT UNSIGNED NOT NULL,
    amount_applied DECIMAL(12,2) NOT NULL DEFAULT 0,
    match_score DECIMAL(5,3) NULL DEFAULT NULL,
    match_reason VARCHAR(190) NULL DEFAULT NULL,
    matched_by INT UNSIGNED NULL DEFAULT NULL,
    matched_at DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_budget_forecast_link_movement (movement_id),
    INDEX idx_budget_forecast_links_forecast (forecast_id),
    CONSTRAINT fk_budget_forecast_links_forecast FOREIGN KEY (forecast_id) REFERENCES budget_forecasts(id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_forecast_links_movement FOREIGN KEY (movement_id) REFERENCES treasury_movements(id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_forecast_links_user FOREIGN KEY (matched_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Where the amount of an estimate line comes from: typed by hand (`manual`, default) or derived
-- from its forecasts (`forecasts`) — then the amount is the sum of the active forecasts, so totals,
-- comparison, PDF and decrees keep reading one number.
SET @amount_source_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budget_items' AND column_name = 'amount_source'
);

SET @amount_source_sql := IF(
    @amount_source_exists = 0,
    'ALTER TABLE budget_items ADD COLUMN amount_source VARCHAR(16) NOT NULL DEFAULT ''manual'' AFTER amount',
    'SELECT 1'
);

PREPARE amount_source_stmt FROM @amount_source_sql;
EXECUTE amount_source_stmt;
DEALLOCATE PREPARE amount_source_stmt;

-- Reopening an approved estimate is allowed but must be justified: the reason (and when) stay on
-- the estimate so the last change after approval is readable from the document itself.
SET @reopen_reason_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'reopen_reason'
);

SET @reopen_reason_sql := IF(
    @reopen_reason_exists = 0,
    'ALTER TABLE budgets ADD COLUMN reopen_reason VARCHAR(500) NULL DEFAULT NULL AFTER approved_by',
    'SELECT 1'
);

PREPARE reopen_reason_stmt FROM @reopen_reason_sql;
EXECUTE reopen_reason_stmt;
DEALLOCATE PREPARE reopen_reason_stmt;

SET @reopened_at_exists := (
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'reopened_at'
);

SET @reopened_at_sql := IF(
    @reopened_at_exists = 0,
    'ALTER TABLE budgets ADD COLUMN reopened_at DATETIME NULL DEFAULT NULL AFTER reopen_reason',
    'SELECT 1'
);

PREPARE reopened_at_stmt FROM @reopened_at_sql;
EXECUTE reopened_at_stmt;
DEALLOCATE PREPARE reopened_at_stmt;
