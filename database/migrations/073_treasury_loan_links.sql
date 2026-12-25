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

-- “Collega a prestito”: the register normally applies a settlement to the oldest open loan of the
-- same counterparty. When the operator knows which loan a movement closes — even the loan of
-- another counterparty (a member paying back on behalf of someone else, one transfer settling two
-- loans) — the choice is stored here. One row per movement: the settlement goes to that loan only
-- and the register stops matching it on the counterparty. Deleting either movement removes the
-- link, so nothing is left pointing at a row that no longer exists.
CREATE TABLE IF NOT EXISTS treasury_loan_links (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    movement_id INT UNSIGNED NOT NULL,
    loan_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tll_movement (movement_id),
    KEY idx_tll_loan (loan_id),
    KEY idx_tll_user (user_id),
    CONSTRAINT fk_tll_movement FOREIGN KEY (movement_id) REFERENCES treasury_movements (id) ON DELETE CASCADE,
    CONSTRAINT fk_tll_loan FOREIGN KEY (loan_id) REFERENCES treasury_movements (id) ON DELETE CASCADE,
    CONSTRAINT fk_tll_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
