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
 * PDF builder page: “select all” / “select none” on the section checkboxes and the
 * back button. The page is standalone (print views have no app bundle) and the CSP
 * allows scripts from 'self' only, so the behaviour lives here, bound by delegation.
 */
(() => {
  const form = document.querySelector('[data-pdf-builder]');
  if (!form) {
    return;
  }
  form.addEventListener('click', (event) => {
    const trigger = event.target instanceof Element
      ? event.target.closest('[data-pdf-select-all], [data-pdf-select-none], [data-pdf-builder-back]')
      : null;
    if (!trigger) {
      return;
    }
    event.preventDefault();
    if (trigger.hasAttribute('data-pdf-builder-back')) {
      window.history.back();
      return;
    }
    const checked = trigger.hasAttribute('data-pdf-select-all');
    form.querySelectorAll('input[name="pdf_sections[]"]').forEach((box) => {
      box.checked = checked;
    });
  });
})();
