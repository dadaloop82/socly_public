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

-- Withholding tax (ritenuta d’acconto) on outgoing movements: the cash book keeps the net paid
-- (amount), while the gross and the withheld tax make the cost that counts in the budget
-- (gross_amount). `withholding_base` remembers whether the operator typed the net or the gross.
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'withholding');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN withholding TINYINT(1) NOT NULL DEFAULT 0 AFTER budget_item_none',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'withholding_rate');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN withholding_rate DECIMAL(5,2) NULL DEFAULT NULL AFTER withholding',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'withholding_base');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN withholding_base VARCHAR(5) NULL DEFAULT NULL AFTER withholding_rate',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'withholding_amount');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN withholding_amount DECIMAL(12,2) NULL DEFAULT NULL AFTER withholding_base',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'gross_amount');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN gross_amount DECIMAL(12,2) NULL DEFAULT NULL AFTER withholding_amount',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- “Riferito all’anno precedente”: the cost centre / project chosen on a movement can belong to the
-- previous year’s preventivo (a January invoice that closes the year before). The flag tells the
-- server to keep that line instead of remapping it onto the movement’s own year, and the budget
-- comparison of that year counts the movement even though its date falls in the next exercise.
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'budget_item_prev_year');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN budget_item_prev_year TINYINT(1) NOT NULL DEFAULT 0 AFTER gross_amount',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
