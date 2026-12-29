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

-- “Decreto ente pubblico”: the funding body's award decree. It is a fact that normally arrives
-- AFTER the estimate is approved, so it lives on the budget of the year without touching the
-- estimate lines: `admitted_expense` is the expense the body recognises, `grant_awarded` the
-- grant it awards on that expense, and the volunteer quota is the share of the admitted expense
-- covered by volunteering (a figurative cost: no money leaves the bank, so it stays out of the
-- cash book and only lowers the expense still to be covered with real money).
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'decree_reference');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN decree_reference VARCHAR(190) NULL DEFAULT NULL AFTER notes',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'decree_date');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN decree_date DATE NULL DEFAULT NULL AFTER decree_reference',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'admitted_expense');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN admitted_expense DECIMAL(12,2) NULL DEFAULT NULL AFTER decree_date',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'grant_awarded');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN grant_awarded DECIMAL(12,2) NULL DEFAULT NULL AFTER admitted_expense',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'volunteer_quota_enabled');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN volunteer_quota_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER grant_awarded',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'volunteer_quota_rate');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN volunteer_quota_rate DECIMAL(5,2) NULL DEFAULT NULL AFTER volunteer_quota_enabled',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'budgets' AND column_name = 'volunteer_quota_base');
SET @s := IF(@c = 0,
    'ALTER TABLE budgets ADD COLUMN volunteer_quota_base ENUM(''admitted'',''planned'') NOT NULL DEFAULT ''admitted'' AFTER volunteer_quota_rate',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
