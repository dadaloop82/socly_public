<?php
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

/**
 * Shared drill-down dialog (see `initMovementsDialog()`): every row or link marked
 * `data-movements-popup` opens the movements behind a figure here, with the bare ledger list
 * inside an iframe, so the page with the figures stays behind the popup.
 * The heading comes from the trigger (`data-movements-title`); the labels live here, translated
 * server-side, so the JavaScript carries no UI strings.
 */
?>
<dialog class="supplier-movements-dialog" data-movements-dialog
        data-msg-default-title="<?= e(__('treasury.movements_popup_title')) ?>">
    <div class="supplier-movements-shell">
        <div class="supplier-movements-dialog-head">
            <div class="supplier-movements-dialog-lead">
                <button type="button" class="btn btn-ghost btn-sm" data-movements-back hidden>‹ <?= e(__('treasury.supplier_movements_back')) ?></button>
                <h2 class="supplier-movements-dialog-title" data-movements-title><?= e(__('treasury.movements_popup_title')) ?></h2>
            </div>
            <button type="button" class="btn btn-ghost btn-sm" data-movements-close><?= e(__('common.close')) ?></button>
        </div>
        <iframe class="supplier-movements-frame" data-movements-frame
            title="<?= e(__('treasury.movements_popup_title')) ?>" loading="lazy"></iframe>
    </div>
</dialog>
