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

-- “Decreti ente pubblico”: the funding body's decrees, one row each. They used to live on the
-- budget row (one per year, migration 077) even though they arrive AFTER the estimate is
-- approved and a year can receive several of them (one per funding body or per project).
-- Each decree may be linked to the estimate line it refers to (`budget_item_id`): the comparison
-- then reads the decree amount for that line instead of the bank statement movements.
CREATE TABLE IF NOT EXISTS budget_decrees (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    budget_id INT UNSIGNED NOT NULL,
    budget_item_id INT UNSIGNED NULL DEFAULT NULL,
    decree_reference VARCHAR(190) NULL DEFAULT NULL,
    decree_date DATE NULL DEFAULT NULL,
    admitted_expense DECIMAL(12,2) NULL DEFAULT NULL,
    grant_awarded DECIMAL(12,2) NULL DEFAULT NULL,
    volunteer_quota_enabled TINYINT(1) NOT NULL DEFAULT 0,
    volunteer_quota_rate DECIMAL(5,2) NULL DEFAULT NULL,
    volunteer_quota_base ENUM('admitted','planned') NOT NULL DEFAULT 'admitted',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_budget_decrees_budget (budget_id),
    INDEX idx_budget_decrees_item (budget_item_id),
    CONSTRAINT fk_budget_decrees_budget FOREIGN KEY (budget_id) REFERENCES budgets(id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_decrees_item FOREIGN KEY (budget_item_id) REFERENCES budget_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill: a budget that already carries a decree on its own row becomes one decree row, so
-- nothing registered so far is lost when the old section leaves the estimate page.
INSERT INTO budget_decrees
    (budget_id, decree_reference, decree_date, admitted_expense, grant_awarded,
     volunteer_quota_enabled, volunteer_quota_rate, volunteer_quota_base)
SELECT b.id, b.decree_reference, b.decree_date, b.admitted_expense, b.grant_awarded,
       b.volunteer_quota_enabled, b.volunteer_quota_rate, b.volunteer_quota_base
FROM budgets b
WHERE (b.admitted_expense IS NOT NULL OR b.grant_awarded IS NOT NULL OR b.decree_reference IS NOT NULL)
  AND NOT EXISTS (SELECT 1 FROM budget_decrees d WHERE d.budget_id = b.id);
