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
 * Shared document preview popup (see `initDocumentPreviewDialog()`): any element marked
 * `data-doc-preview-url` (with optional `data-doc-preview-title` / `data-doc-preview-kind` =
 * `image|pdf`) opens the file here instead of a new tab — pictures in a zoomable frame, PDFs in
 * the browser viewer. The labels live here, translated server-side, so the JavaScript carries no
 * UI strings.
 */
?>
<dialog class="doc-preview-dialog" data-doc-preview-dialog
        data-msg-title="<?= e(__('documents.file_preview_title')) ?>"
        data-msg-pdf="<?= e(__('documents.file_preview_open')) ?>">
    <div class="doc-preview-shell">
        <header class="doc-preview-head">
            <h2 class="doc-preview-title" data-doc-preview-title><?= e(__('documents.file_preview_title')) ?></h2>
            <div class="doc-preview-tools">
                <button type="button" class="btn btn-sm btn-ghost" data-doc-preview-zoom-out
                    aria-label="<?= e(__('documents.file_preview_zoom_out')) ?>"
                    title="<?= e(__('documents.file_preview_zoom_out')) ?>">−</button>
                <button type="button" class="btn btn-sm btn-ghost" data-doc-preview-zoom-reset
                    title="<?= e(__('documents.file_preview_zoom_reset')) ?>">100%</button>
                <button type="button" class="btn btn-sm btn-ghost" data-doc-preview-zoom-in
                    aria-label="<?= e(__('documents.file_preview_zoom_in')) ?>"
                    title="<?= e(__('documents.file_preview_zoom_in')) ?>">+</button>
                <a class="btn btn-sm btn-ghost doc-preview-newtab" data-doc-preview-newtab
                    target="_blank" rel="noopener" hidden><?= e(__('documents.file_preview_new_tab')) ?></a>
                <button type="button" class="btn btn-sm btn-ghost" data-doc-preview-close><?= e(__('documents.file_preview_close')) ?></button>
            </div>
        </header>
        <div class="doc-preview-body" data-doc-preview-body>
            <img class="doc-preview-image" data-doc-preview-image alt="" hidden>
            <iframe class="doc-preview-frame" data-doc-preview-frame
                title="<?= e(__('documents.file_preview_open')) ?>" hidden></iframe>
        </div>
    </div>
</dialog>
