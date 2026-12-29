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

-- The kind of the withholding withheld on a payment. Not every withholding is the 20% on a
-- professional's invoice, and the “Ritenute fiscali” section groups them by nature:
--   professionista  ritenuta d’acconto 20% (prestazioni occasionali, autonomi, P.IVA)
--   dipendenti      IRPEF e addizionali su stipendi e co.co.co.
--   contributi      contributi INPS/INAIL (collaboratori oltre i 5.000 € annui)
--   premi           ritenuta su premi e vincite (concorsi, lotterie)
--   altro           ogni altra ritenuta trattenuta su un pagamento
-- Movements saved before this migration take the kind their rate points to: the 4% of the
-- social security contribution is `contributi`, everything else the usual professional rate.
SET @c := (SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'treasury_movements' AND column_name = 'withholding_kind');
SET @s := IF(@c = 0,
    'ALTER TABLE treasury_movements ADD COLUMN withholding_kind VARCHAR(20) NULL DEFAULT NULL AFTER withholding_base',
    'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

UPDATE treasury_movements
   SET withholding_kind = CASE WHEN withholding_rate <= 10 THEN 'contributi' ELSE 'professionista' END
 WHERE withholding = 1 AND withholding_kind IS NULL;
