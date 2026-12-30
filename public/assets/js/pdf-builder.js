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
 * PDF builder page: “select all” / “select none” on the section checkboxes, the per-group
 * toggles of the extra checkbox groups (table columns, which plan lines to print…) and the
 * back button. The page is standalone (print views have no app bundle) and the CSP allows
 * scripts from 'self' only, so the behaviour lives here, bound by delegation.
 */
(() => {
  const form = document.querySelector('[data-pdf-builder]');
  if (!form) {
    return;
  }
  const CHECKBOXES = 'input[name="pdf_sections[]"], input[data-pdf-option]';
  form.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    // One option group only: the buttons sit inside the fieldset they drive.
    const groupTrigger = target.closest('[data-pdf-option-all], [data-pdf-option-none]');
    if (groupTrigger) {
      event.preventDefault();
      const fieldset = groupTrigger.closest('fieldset') || form;
      const groupChecked = groupTrigger.hasAttribute('data-pdf-option-all');
      fieldset.querySelectorAll('input[data-pdf-option]').forEach((box) => {
        box.checked = groupChecked;
      });
      return;
    }
    const trigger = target.closest('[data-pdf-select-all], [data-pdf-select-none], [data-pdf-builder-back]');
    if (!trigger) {
      return;
    }
    event.preventDefault();
    if (trigger.hasAttribute('data-pdf-builder-back')) {
      window.history.back();
      return;
    }
    const checked = trigger.hasAttribute('data-pdf-select-all');
    form.querySelectorAll(CHECKBOXES).forEach((box) => {
      box.checked = checked;
    });
  });
})();
