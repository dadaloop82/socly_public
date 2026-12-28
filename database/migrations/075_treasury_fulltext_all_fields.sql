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

-- Treasury search: the full-text index only covered the description, so a word typed in the
-- search box was found only when it fell in `description` (the ledger matches the other fields
-- with a LIKE scan). The index now spans every free-text column of a movement: the ledger can ask
-- MySQL for the matching rows (and rank them) instead of scanning the table nine times.
-- The LIKE scan stays: it is what makes short tokens (below innodb_ft_min_token_size = 3) and
-- mid-word fragments still findable.
SET @c := (SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND index_name = 'ft_treasury_search');
SET @s := IF(@c > 0, 'ALTER TABLE treasury_movements DROP INDEX ft_treasury_search', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

ALTER TABLE treasury_movements
    ADD FULLTEXT INDEX ft_treasury_search (
        description, notes, category, payment_method, account, transfer_account,
        beneficiary, invoice_title, invoice_number, document_type, justification_code,
        runts_line, superseded_note, superseded_account
    );
