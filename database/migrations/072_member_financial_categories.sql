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

-- “Gestione prestiti” no longer reads a flag of the movement: the fixed categories of the group
-- “Rapporti finanziari con i soci” say what a financing is (money received, loans given, their
-- settlements, offset, reversal and interest) and the group is a system group, so it can neither be
-- renamed nor removed. The rows recorded with the flag become the opening category of their own
-- direction — what the flag used to say — and the old `member_loan` rows are split by direction and
-- by the flag, exactly as the register matched them: the flagged ones opened a loan, the unflagged
-- income rows settled a loan given, the unflagged expense rows refunded a financing received.
-- The Model D line (runts_line) stored on each row is left untouched: it stays the choice the
-- operator made.

-- 1) Flagged movements: money received (to give back) and money given (to get back).
UPDATE treasury_movements
SET category = CASE WHEN direction = 'income' THEN 'member_financing_received' ELSE 'member_loan_granted' END,
    is_loan = 0
WHERE is_loan = 1
  AND direction IN ('income', 'expense');

-- 2) What is left of the old `member_loan` category are the settlements of the register.
UPDATE treasury_movements
SET category = CASE WHEN direction = 'income' THEN 'member_loan_repayment' ELSE 'member_financing_refund' END
WHERE category = 'member_loan'
  AND direction IN ('income', 'expense');

-- 3) Budget lines (preventivo) classified with the old category: the opening category of their
--    direction, the one a forecast of a financing is usually built on.
UPDATE budget_items
SET category = CASE WHEN direction = 'income' THEN 'member_financing_received' ELSE 'member_loan_granted' END
WHERE category = 'member_loan';

-- The `is_loan` column stays in the table, nobody reads or writes it any more: no DDL here, so a
-- database where migration 070 never ran replays this file without complaining.
