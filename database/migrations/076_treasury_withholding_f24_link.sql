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

-- Withholding tax, second half of the story: when the F24 is paid the bank statement shows a
-- second outgoing movement (the tax). That movement is real cash (it must stay in the cash book,
-- or the balances stop matching the bank), but it is NOT a cost of its own: the cost is already
-- the gross of the movement that generated the withholding. `f24_for_movement_id` is that link:
-- a movement carrying it is the F24 payment of the movement it points to.
--  - cash book and account balances: counted (it moves money);
--  - budget, comparisons and reports: skipped (the gross of the parent already counts the tax).
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'f24_for_movement_id');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN f24_for_movement_id INT NULL DEFAULT NULL AFTER gross_amount',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND index_name = 'idx_treasury_f24_for');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD INDEX idx_treasury_f24_for (f24_for_movement_id)',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
