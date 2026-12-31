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
 * Small print under a file: the other elements of the app that reference the same document
 * (`FileRepositoryService::referenceTargetsFor()`), each one a link to its own page.
 *
 * @var list<array{section:string,section_label:string,label:string,url:string}> $references
 * @var string|null $references_title
 */
$docReferences = is_array($references ?? null) ? $references : [];
if ($docReferences === []) {
    return;
}
$docReferencesTitle = trim((string) ($references_title ?? '')) ?: (string) __('documents.references_title');
?>
<p class="doc-references">
    <span class="doc-references-label"><?= e($docReferencesTitle) ?></span>
    <?php foreach ($docReferences as $position => $docReference): ?>
        <?php if ($position > 0): ?><span class="doc-references-sep" aria-hidden="true">·</span><?php endif; ?>
        <?php $docReferenceUrl = trim((string) ($docReference['url'] ?? '')); ?>
        <?php if ($docReferenceUrl !== ''): ?>
            <a class="doc-references-link" href="<?= e($docReferenceUrl) ?>"><?= e((string) ($docReference['label'] ?? '')) ?></a>
        <?php else: ?>
            <span class="doc-references-item"><?= e((string) ($docReference['label'] ?? '')) ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</p>
