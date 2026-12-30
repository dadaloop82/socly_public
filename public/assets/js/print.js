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
 * Toolbar helper for the standalone printable sheets (balance sheet, Model D, member registry,
 * enrolment form, org chart/PDF export).
 *
 * The Content-Security-Policy allows scripts from 'self' only, so the old
 * `onclick="window.print()"` handlers were blocked by the browser and the “Print / Save as PDF”
 * button did nothing. Buttons now declare `data-print` (or `data-close-window`) and this file
 * binds them with event delegation.
 */
(() => {
  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-print], [data-close-window]') : null;
    if (!target) {
      return;
    }
    if (target.hasAttribute('data-print')) {
      event.preventDefault();
      window.print();
      return;
    }
    event.preventDefault();
    // Works only for windows opened by script; a regular tab simply stays open.
    window.close();
  });

  // PDF builder confirmed (`?pdf_build=1`): the operator already pressed “Genera PDF”,
  // open the print dialog (→ “Save as PDF”) without asking for a second click.
  const params = new URLSearchParams(window.location.search);
  if (params.get('pdf_build') === '1') {
    window.addEventListener('load', () => {
      window.setTimeout(() => window.print(), 300);
    });
  }
})();
