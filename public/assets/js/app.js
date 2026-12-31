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

/*
 * The in-app confirmation dialog lives in js/confirm.js: the public add-on layouts do not load
 * this file, and they must show the very same popup. Every layout includes confirm.js first.
 */

function initConfirmForms(scope = document) {
  scope.querySelectorAll('form[data-confirm]').forEach((form) => {
    if (form.dataset.confirmBound === '1') return;
    form.dataset.confirmBound = '1';
    form.addEventListener('submit', async (event) => {
      if (form.dataset.confirmed === '1') return;
      event.preventDefault();
      const danger = form.dataset.confirmDanger === '1';
      // Destructive confirmations are never snoozed: a 30-minute bypass could delete data silently.
      const ok = await appConfirm(form.dataset.confirm || '', { danger, snooze: !danger });
      if (!ok) return;
      // Optional second confirmation for irreversible actions (`data-confirm-second`).
      const second = (form.dataset.confirmSecond || '').trim();
      if (second !== '' && !(await appConfirm(second, { danger, snooze: false }))) return;
      form.dataset.confirmed = '1';
      HTMLFormElement.prototype.submit.call(form);
    });
  });
}

function initConfirmLinks(scope = document) {
  scope.querySelectorAll('a[data-confirm]').forEach((link) => {
    if (!(link instanceof HTMLAnchorElement) || link.dataset.confirmBound === '1') return;
    link.dataset.confirmBound = '1';
    link.addEventListener('click', async (event) => {
      if (link.dataset.confirmed === '1') return;
      if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
      }
      event.preventDefault();
      const danger = link.dataset.confirmDanger === '1';
      // Destructive confirmations are never snoozed: a 30-minute bypass could delete data silently.
      const ok = await appConfirm(link.dataset.confirm || '', { danger, snooze: !danger });
      if (!ok) return;
      // Optional second confirmation for irreversible actions (`data-confirm-second`).
      const second = (link.dataset.confirmSecond || '').trim();
      if (second !== '' && !(await appConfirm(second, { danger, snooze: false }))) return;
      link.dataset.confirmed = '1';
      if (link.target && link.target !== '_self') {
        window.open(link.href, link.target, 'noopener');
        link.dataset.confirmed = '0';
        return;
      }
      if (typeof showAppBusyOverlay === 'function' && !linkHasOwnProgress(link)) {
        showAppBusyOverlay(
          typeof resolveBusyCopy === 'function' ? resolveBusyCopy(link) : undefined
        );
      }
      window.location.href = link.href;
    });
  });
}

function escapeHtml(value) {
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');
}

document.addEventListener('DOMContentLoaded', () => {
  const paymentInputs = [...document.querySelectorAll('[name="payment_status"]')];
  const partial = document.querySelector('[data-partial-wrap]');
  const methodWrap = document.querySelector('[data-payment-method-wrap]');
  if (paymentInputs.length && (partial || methodWrap)) {
    const sync = () => {
      const checked = document.querySelector('[name="payment_status"]:checked');
      const status = checked?.value || 'unpaid';
      const isPartial = status === 'partial';
      const needsMethod = status === 'paid' || status === 'partial';
      if (partial) {
        partial.hidden = !isPartial;
        const amount = partial.querySelector('[data-partial-amount], [name="partial_amount"]');
        if (amount instanceof HTMLInputElement) {
          amount.required = isPartial;
          if (!isPartial) {
            amount.classList.remove('input-invalid');
          }
        }
      }
      if (methodWrap) {
        methodWrap.hidden = !needsMethod;
        methodWrap.querySelectorAll('[name="payment_method"]').forEach((input) => {
          if (input instanceof HTMLInputElement) {
            input.required = needsMethod;
            if (!needsMethod) {
              input.classList.remove('input-invalid');
            }
          }
        });
      }
      // Tablet kiosk: the summary must react as soon as the status or the partial amount
      // changes, instead of waiting for a server round-trip.
      const summary = document.querySelector('[data-kiosk-summary]');
      if (summary) {
        const price = Number.parseFloat(String(summary.dataset.price || '0').replace(',', '.')) || 0;
        const amountInput = document.querySelector('[name="partial_amount"]');
        const parseAmount = (raw) => {
          const normalised = String(raw || '')
            .replace(/[^\d,.-]/g, '')
            .replace(/\.(?=\d{3}\b)/g, '')
            .replace(',', '.');
          const value = Number.parseFloat(normalised);
          return Number.isFinite(value) ? value : 0;
        };
        let paid = 0;
        if (status === 'paid') {
          paid = price;
        } else if (status === 'partial') {
          paid = Math.min(price, Math.max(0, parseAmount(amountInput?.value)));
        }
        const due = Math.max(0, price - paid);
        const money = (value) =>
          `€ ${Number(value).toLocaleString('it-IT', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        const paidTarget = summary.querySelector('[data-kiosk-paid]');
        const dueTarget = summary.querySelector('[data-kiosk-due]');
        if (paidTarget) paidTarget.textContent = money(paid);
        if (dueTarget) dueTarget.textContent = money(due);
      }
    };
    paymentInputs.forEach((input) => input.addEventListener('change', sync));
    document.querySelector('[name="partial_amount"]')?.addEventListener('input', sync);
    sync();
  }

  initPageEnter();
  initDemoBannerCountdown();
  initMembersFilterMobile();
  initMobileNav();
  initSidebarRail();
  initTopbarScroll();
  initFlashDismiss();
  initAddonPanels();
  initSidebarUpdate();
  initOrgHideVacant();
  initSidebarDeadlines();
  initConfigAccordions();
  initSettingsNav();
  initPersonNameCase(document);
  initMemberForm();
  initKioskProfileForm();
  initStandaloneEnrollmentPads();
  initMemberWizard();
  initMembersList();
  initEndlessLists();
  initTreasuryHighlights();
  initTreasuryBulk();
  initLegalDocs();
  initSetupSmtp(document);
  initSetupWizard();
  initSettingsAssociationForms();
  initSettingsAutosave();
  initSettingsSearch();
  initSettingsRail();
  initLegalDocEditors(document);
  initSetupGdprOptions(document);
  initLogoFilePickers(document);
  initPlaceSuggest(document);
  initDashboardTabs();
  initDashboardMoreToggles();
  initDashboardCharts();
  initWidgetLayouts();
  initStatisticsTabs();
  initStatisticsCharts();
  initUpdateProgress();
  initRepairExcerpts();
  initTreasuryCharts();
  initTreasuryBudgetImpute(document);
  initTreasuryWithholding(document);
  initAuthLoginI18nLive();
  syncBrandReadableColors();
  initBrokenImageGuards();
  initSessionHeartbeat();
  initActionBusyGuard();
  initLoginBusyGreeting();
  initPresence();
  initResourceBusyWatch();
  initFreshnessGuard();
  initTreasuryRecurring();
  initTreasurySimilar();
  initTreasuryPatternHints();
  initTreasuryStatementCropZoom();
  initTreasuryRuntsWizard();
  initTreasuryAdvancedFilters();
  initTreasuryLoanLinks();
  initTreasuryLoanSettle();
  initBudgetSectionSort();
  initBudgetCategoryRename();
  restoreFilterFocus();
  initPlatformConsents(document);
  initResetUserData();
  initReportProblem();
  initPasswordToggles(document);
  initPasswordGenerators(document);
  initPermissionTemplates(document);
  initBudgetGrid(document);
  initBudgetCreateForm(document);
  initBudgetTabs();
  initBudgetAnnualYearSwitch();
  initBudgetAnnualCharts();
  initEmailTemplateEditor(document);
  initFieldsSortable(document);
  initComponentCards(document);
  initDemoLoginNotice();
  initDemoBannerCompact();
  initAuthNewsWidget();
  initAuthUpdateCheck();
  initTermsDialogs();
  initBirthDateFields(document);
  initGeoSubmitValidation(document);
  initDocumentUpload(document);
  initDocumentFilters(document);
  initDocumentRowLinks(document);
  initDocumentsArchiveMore(document);
  initMinutesWizard(document);
  initUserMemberLink(document);
  document.querySelectorAll('[data-org-person-form]').forEach((form) => {
    initPlaceSuggest(form);
    initFiscalCodeAuto(form);
    initOrgPersonForm(form);
  });
  initDeadlineCategory(document);
  initDeadlineFilters(document);
  initDeadlineTemplates(document);
  initLiveFilters(document);
  initTreasuryCategory(document);
  initTreasuryEmbedSaved();
  initMovementsDialog();
  initDocumentPreviewDialog();
  initLeaveGuards(document);
  initConfirmForms(document);
  initConfirmLinks(document);
  initOpenCreatePanels(document);
});

function initOpenCreatePanels(root = document) {
  root.querySelectorAll('[data-open-create-panel]').forEach((btn) => {
    if (!(btn instanceof HTMLElement) || btn.dataset.openCreateBound === '1') return;
    btn.dataset.openCreateBound = '1';
    btn.addEventListener('click', () => {
      const sel = btn.getAttribute('data-open-create-panel') || '';
      const panel = sel ? document.querySelector(sel) : null;
      if (panel instanceof HTMLDialogElement) {
        openPanelDialog(panel);
        return;
      }
      if (!(panel instanceof HTMLDetailsElement)) return;
      panel.open = true;
      panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
      focusFirstField(panel);
    });
  });

  // Form dialogs that must open on load (e.g. after a validation error).
  root.querySelectorAll('dialog[data-auto-open-panel="1"]').forEach((dialog) => {
    if (dialog instanceof HTMLDialogElement) openPanelDialog(dialog);
  });
}

/** Opens a form dialog, wiring its close buttons / backdrop once. */
function openPanelDialog(dialog) {
  if (dialog.dataset.panelBound !== '1') {
    dialog.dataset.panelBound = '1';
    dialog.querySelectorAll('[data-close-panel]').forEach((btn) => {
      btn.addEventListener('click', () => dialog.close());
    });
    dialog.addEventListener('click', (event) => {
      // Clicks on the backdrop target the dialog element itself.
      if (event.target === dialog) dialog.close();
    });
  }
  if (typeof dialog.showModal === 'function') {
    dialog.showModal();
  } else {
    dialog.setAttribute('open', 'open');
  }
  focusFirstField(dialog);
}

function focusFirstField(panel) {
  const first = panel.querySelector('input:not([type="hidden"]), select, textarea');
  if (first instanceof HTMLElement) {
    window.setTimeout(() => first.focus(), 250);
  }
}

/** Compact members search placeholder + live filter submit. */
function initMembersFilterMobile() {
  const form = document.querySelector('[data-members-filter]');
  const input = form?.querySelector('[name="q"]') || document.querySelector('.members-filter [name="q"]');
  if (input instanceof HTMLInputElement) {
    const desktop = input.dataset.placeholderDesktop || input.placeholder;
    const mobile = input.dataset.placeholderMobile || desktop;
    const sync = () => {
      input.placeholder = window.matchMedia('(max-width: 640px)').matches ? mobile : desktop;
    };
    sync();
    window.matchMedia('(max-width: 640px)').addEventListener('change', sync);
  }
  if (!(form instanceof HTMLFormElement)) return;
  initLiveFilterForm(form);
}

/**
 * Live filter form: selects/checkboxes apply on change, text inputs only after the operator has
 * stopped typing for 3 seconds. A value typed letter by letter must not reload the list at every
 * keystroke (and paint the “Aggiorno l'elenco” overlay): the wait card appears once, when the
 * filter is actually applied. Shared by every list filter (members, treasury, documents, …).
 */
function initLiveFilterForm(form) {
  if (!(form instanceof HTMLFormElement) || form.dataset.liveFilterBound === '1') return;
  form.dataset.liveFilterBound = '1';

  // Wait for the end of the typing burst: 3 s of silence, then the list reloads once.
  const typingDelay = 3000;

  const submitNow = () => {
    rememberFilterFocus(form);
    if (typeof form.requestSubmit === 'function') form.requestSubmit();
    else form.submit();
  };
  const submitLive = debounce(() => {
    submitNow();
  }, typingDelay);

  form.querySelectorAll('select, input[type="checkbox"], input[type="radio"]').forEach((el) => {
    el.addEventListener('change', () => {
      submitLive.cancel?.();
      submitNow();
    });
  });
  form.querySelectorAll('input[type="search"], input[type="text"]').forEach((el) => {
    el.addEventListener('input', submitLive);
  });
}

/**
 * Freshness of the open record: if another operator saves in the meantime, a warning appears with
 * “Reload” (the entered data is not touched: the user decides).
 */
function initFreshnessGuard() {
  const form = document.querySelector('form[data-freshness-entity][data-freshness-id][data-freshness-url]');
  if (!form) return;
  const url = form.getAttribute('data-freshness-url') || '';
  const entity = form.getAttribute('data-freshness-entity') || '';
  const id = form.getAttribute('data-freshness-id') || '';
  const banner = form.querySelector('[data-freshness-banner]');
  const versionInput = form.querySelector('input[name="row_version"]');
  const activityBox = form.querySelector('[data-recent-activity]');
  const activityText = form.querySelector('[data-recent-activity-text]');
  if (!url || !entity || !id || !banner) return;

  // “Just created/modified by …”: the box comes from the server and this poll keeps it honest
  // (a record touched a moment ago shows up at once, and the box disappears after 15 minutes).
  const renderActivity = (data) => {
    if (!(activityBox instanceof HTMLElement) || !(activityText instanceof HTMLElement)) return;
    const activity = data && data.activity && typeof data.activity === 'object' ? data.activity : null;
    if (!activity) {
      activityBox.hidden = true;
      activityBox.dataset.activityKind = '';
      activityText.textContent = '';
      return;
    }
    const template = String(
      activity.kind === 'created'
        ? (data.messages?.activity_created || '')
        : (data.messages?.activity_updated || '')
    );
    if (template === '') {
      activityBox.hidden = true;
      return;
    }
    activityText.textContent = template
      .replace(':user', String(activity.user || ''))
      .replace(':at', String(activity.at_relative || activity.at || ''));
    activityBox.dataset.activityKind = String(activity.kind || '');
    activityBox.hidden = false;
  };

  let known = Number(form.getAttribute('data-freshness-version') || (versionInput ? versionInput.value : 0) || 0);
  let busy = false;
  let shown = false;

  // Values the form currently shows: compared with the fresh record they tell the operator *what*
  // the other person saved (field-by-field), without touching the typed data.
  const currentValues = () => {
    const values = {};
    form.querySelectorAll('[name]').forEach((el) => {
      const name = String(el.name || '');
      if (name === '') return;
      if (el instanceof HTMLInputElement) {
        if (el.type === 'checkbox') {
          values[name] = el.checked ? '1' : '';
          return;
        }
        if (el.type === 'radio') {
          if (el.checked) values[name] = el.value;
          else if (!(name in values)) values[name] = '';
          return;
        }
        values[name] = el.value;
        return;
      }
      values[name] = el.value;
    });
    return values;
  };
  const normalizeValue = (name, value) => {
    let out = String(value ?? '').trim();
    if (name === 'amount' || name === 'amount_entered') {
      out = out.replace(/\./g, ',').replace(/\s+/g, '');
    }
    return out;
  };
  const changesList = (data) => {
    const fields = data.fields && typeof data.fields === 'object' ? data.fields : null;
    if (!fields) return null;
    const values = fields.values && typeof fields.values === 'object' ? fields.values : {};
    const display = fields.display && typeof fields.display === 'object' ? fields.display : {};
    const labels = fields.labels && typeof fields.labels === 'object' ? fields.labels : {};
    const mine = currentValues();
    const items = [];
    Object.keys(values).forEach((name) => {
      if (!(name in mine)) return;
      const theirs = normalizeValue(name, values[name]);
      const ours = normalizeValue(name, mine[name]);
      if (theirs === ours) return;
      const shown = Object.prototype.hasOwnProperty.call(display, name) ? String(display[name] ?? '') : String(values[name] ?? '');
      items.push({
        label: String(labels[name] || name),
        from: String(mine[name] ?? '').trim(),
        to: shown,
      });
    });
    if (items.length === 0) return [];
    return items.slice(0, 12);
  };

  const showBanner = (data) => {
    if (shown) return;
    shown = true;
    const editor = String(data.editor?.name || '');
    const text = String(data.messages?.stale_text || '').replace(':user', editor).replace(':at', String(data.editor?.at || ''));
    banner.textContent = '';
    const title = document.createElement('strong');
    title.textContent = String(data.messages?.stale_title || '');
    const body = document.createElement('p');
    body.textContent = text;
    const actions = document.createElement('div');
    actions.className = 'record-stale-actions';
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm';
    reload.textContent = String(data.messages?.reload || '');
    reload.addEventListener('click', () => window.location.reload());
    actions.appendChild(reload);
    banner.append(title, body);
    const changes = changesList(data);
    if (Array.isArray(changes)) {
      const lead = document.createElement('p');
      lead.className = 'record-stale-changes-title';
      if (changes.length === 0) {
        lead.textContent = String(data.messages?.stale_changes_none || '');
        banner.append(lead);
      } else {
        lead.textContent = String(data.messages?.stale_changes_title || ':user').replace(':user', editor);
        const ul = document.createElement('ul');
        ul.className = 'record-stale-changes';
        changes.forEach((item) => {
          const li = document.createElement('li');
          li.textContent = item.from !== ''
            ? `${item.label}: ${item.from} → ${item.to}`
            : `${item.label}: ${item.to}`;
          ul.appendChild(li);
        });
        banner.append(lead, ul);
      }
    }
    banner.append(actions);
    banner.hidden = false;
  };

  const check = async () => {
    if (busy || document.visibilityState === 'hidden') return;
    busy = true;
    try {
      const target = new URL(url, window.location.origin);
      target.searchParams.set('entity', entity);
      target.searchParams.set('id', id);
      target.searchParams.set('version', String(known));
      const res = await fetch(target.toString(), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      });
      if (!res.ok) return;
      const data = await res.json();
      renderActivity(data);
      if (!data.ok) return;
      if (data.deleted) {
        banner.textContent = String(data.messages?.deleted || '');
        banner.hidden = false;
        return;
      }
      if (!data.changed) return;
      known = Number(data.version || known);
      showBanner(data);
    } catch (err) {
      // network unavailable: retry on the next round
    } finally {
      busy = false;
    }
  };

  window.setInterval(check, 15000);
  // First check right away: the “just created/modified” box must not wait for the first round.
  window.setTimeout(check, 800);
  window.addEventListener('pageshow', () => { check(); });
  window.addEventListener('focus', () => { check(); });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') check();
  });
}

/**
 * The live filter sends the form (GET) at every typing pause: before reloading it remembers which
 * field had the focus, the cursor position and the scroll offset, so the list does not jump to the top.
 */
const FILTER_FOCUS_KEY = 'socly.filter.focus';

function rememberFilterFocus(form) {
  const payload = {
    path: window.location.pathname,
    scrollY: window.scrollY || window.pageYOffset || 0,
    name: '',
    pos: null,
  };
  const el = document.activeElement;
  if (el instanceof HTMLElement && (!(form instanceof HTMLElement) || form.contains(el))) {
    payload.name = el.getAttribute('name') || '';
    if (typeof el.selectionStart === 'number') payload.pos = el.selectionStart;
  }
  try {
    sessionStorage.setItem(FILTER_FOCUS_KEY, JSON.stringify(payload));
  } catch (err) {
    // storage not available: you just lose focus/scroll
  }
}

function restoreFilterFocus() {
  let saved = null;
  try {
    saved = JSON.parse(sessionStorage.getItem(FILTER_FOCUS_KEY) || 'null');
    sessionStorage.removeItem(FILTER_FOCUS_KEY);
  } catch (err) {
    return;
  }
  if (!saved || typeof saved !== 'object') return;
  if (saved.path && saved.path !== window.location.pathname) return;

  // Avoid fighting the browser's own scroll restoration on filter reloads.
  if ('scrollRestoration' in window.history) {
    try { window.history.scrollRestoration = 'manual'; } catch (err) { /* ignore */ }
  }

  const scrollY = Number(saved.scrollY);
  if (Number.isFinite(scrollY) && scrollY > 0 && !new URLSearchParams(window.location.search).get('highlight')) {
    const applyScroll = () => window.scrollTo(0, scrollY);
    applyScroll();
    window.requestAnimationFrame(applyScroll);
    window.setTimeout(applyScroll, 50);
    window.setTimeout(applyScroll, 200);
  }

  if (!saved.name) return;
  // Several live-filter forms may share a page (the year selector of “Prima cassa” sits above the
  // ledger filters): look for the one that actually owns the field that had the focus.
  const forms = document.querySelectorAll('[data-members-filter], [data-treasury-filter], [data-live-filter], [data-documents-filter]');
  let el = null;
  forms.forEach((candidate) => {
    if (el) return;
    const found = candidate.querySelector(`[name="${saved.name}"]`);
    if (found instanceof HTMLElement) el = found;
  });
  if (!(el instanceof HTMLElement)) return;
  el.focus({ preventScroll: true });
  if (saved.pos !== null && typeof el.setSelectionRange === 'function') {
    try {
      el.setSelectionRange(saved.pos, saved.pos);
    } catch (err) {
      // input without selection (e.g. select): nothing to restore
    }
  }
}

/**
 * Soft staggered entrance for page blocks (and as they scroll into view).
 * Content stays visible without JS / with reduced motion.
 */
function initPageEnter() {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  const roots = [
    ...document.querySelectorAll('.main'),
    ...document.querySelectorAll('.auth-shell'),
    ...document.querySelectorAll('.auth-layout, .auth-wrap, .install-wrap, .setup-layout, .setup-shell'),
  ];
  if (!roots.length) return;

  document.documentElement.classList.add('enter-anim');
  roots.forEach((root) => enterScope(root));
}

/** @type {IntersectionObserver | null} */
let pageEnterObserver = null;
let pageEnterSeq = 0;

function getPageEnterObserver() {
  if (pageEnterObserver) return pageEnterObserver;
  if (!('IntersectionObserver' in window)) return null;
  pageEnterObserver = new IntersectionObserver(
    (entries) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-entered');
        pageEnterObserver?.unobserve(entry.target);
      });
    },
    { root: null, rootMargin: '0px 0px -6% 0px', threshold: 0.06 }
  );
  return pageEnterObserver;
}

function isEnterableVisible(el) {
  if (!(el instanceof HTMLElement)) return false;
  if (el.closest('[hidden]')) return false;
  if (el.getAttribute('aria-hidden') === 'true') return false;
  const style = window.getComputedStyle(el);
  if (style.display === 'none' || style.visibility === 'hidden') return false;
  return true;
}

/**
 * Mark and reveal enterable blocks inside a scope (page load, tab change, wizard step).
 * @param {ParentNode} scope
 * @param {{ reset?: boolean }} [opts]
 */
function enterScope(scope, opts = {}) {
  if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (!document.documentElement.classList.contains('enter-anim')) {
    document.documentElement.classList.add('enter-anim');
  }

  const selector = [
    '.page-header',
    '.alert',
    '.dashboard-tabs-wrap',
    '.dashboard-tablist',
    '.stats > .stat',
    '.charts > .panel',
    '.panel',
    '.form-card',
    '.table-wrap',
    '.filter-bar',
    '.empty-state',
    '.config-accordion',
    '.wizard-steps',
    '.wizard-panel.is-active',
    '.wizard-panel.is-active .field-block',
    '.member-profile-grid > *',
    '.tessera-step-layout > *',
    '.setup-fields-step',
    '.setup-membership-card',
    '.auth-mark',
    '.auth-assoc-logo',
    '.auth-logo',
    '.auth-product',
    '.auth-motto',
    '.auth-desc',
    '.auth-news-slot',
    '.auth-news-card',
    '.auth-news-banner',
    '.auth-lede',
    '.auth-panel',
    '.auth-card',
    '.auth-lang',
    '.auth-form > *',
    '.auth-card > *',
  ].join(',');

  const seen = new Set();
  const items = [];
  scope.querySelectorAll(selector).forEach((el) => {
    if (seen.has(el)) return;
    if (!isEnterableVisible(el)) return;
    seen.add(el);
    items.push(el);
  });
  if (!items.length) return;

  if (opts.reset) {
    items.forEach((el) => {
      el.classList.remove('is-entered');
      el.classList.remove('will-enter');
    });
    // Force reflow so re-adding classes retriggers animation.
    void (scope instanceof HTMLElement ? scope.offsetWidth : document.body.offsetWidth);
  }

  const base = opts.reset ? 0 : pageEnterSeq;
  if (!opts.reset) {
    pageEnterSeq += items.length;
  }

  const io = getPageEnterObserver();
  items.forEach((el, i) => {
    el.classList.add('will-enter');
    el.style.setProperty('--enter-delay', `${Math.min((base + i) * 40, 480)}ms`);
    if (!io) {
      el.classList.add('is-entered');
      return;
    }
    // Re-observe after reset
    io.unobserve(el);
    io.observe(el);
  });

  // Safety net: a block glued to the viewport's bottom edge never satisfies the
  // observer's bottom rootMargin, so it would stay at opacity 0 forever. Once
  // the stagger is over, reveal anything that already starts inside the viewport.
  window.setTimeout(() => {
    items.forEach((el) => {
      if (el.classList.contains('is-entered')) return;
      if (el.getBoundingClientRect().top >= window.innerHeight) return;
      el.classList.add('is-entered');
      if (io) io.unobserve(el);
    });
  }, 1600);
}
const PASSWORD_TOGGLE_ICON_SHOW =
  '<svg class="password-toggle-icon password-toggle-icon--show" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 4.5C7 4.5 2.73 7.61 1 12c1.73 4.39 6 7.5 11 7.5s9.27-3.11 11-7.5c-1.73-4.39-6-7.5-11-7.5zM12 17c-2.76 0-5-2.24-5-5s2.24-5 5-5 5 2.24 5 5-2.24 5-5 5zm0-8c-1.66 0-3 1.34-3 3s1.34 3 3 3 3-1.34 3-3-1.34-3-3-3z"/></svg>';
const PASSWORD_TOGGLE_ICON_HIDE =
  '<svg class="password-toggle-icon password-toggle-icon--hide" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3 2 4.27zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78l3.15 3.15"/></svg>';

function passwordToggleLabels() {
  return {
    show: document.querySelector('meta[name="password-show-label"]')?.content || 'Show password',
    hide: document.querySelector('meta[name="password-hide-label"]')?.content || 'Hide password',
  };
}

function bindPasswordToggle(btn, input) {
  if (!btn || !input || btn.dataset.passwordToggleBound === '1') return;
  btn.dataset.passwordToggleBound = '1';
  const labels = {
    show: btn.dataset.showLabel || passwordToggleLabels().show,
    hide: btn.dataset.hideLabel || passwordToggleLabels().hide,
  };
  btn.addEventListener('click', () => {
    const visible = input.type === 'text';
    input.type = visible ? 'password' : 'text';
    btn.classList.toggle('is-visible', !visible);
    btn.setAttribute('aria-pressed', visible ? 'false' : 'true');
    btn.setAttribute('aria-label', visible ? labels.show : labels.hide);
  });
}

function initPasswordToggles(scope = document) {
  scope.querySelectorAll('[data-password-toggle]').forEach((btn) => {
    const field = btn.closest('[data-password-field]');
    const input = field?.querySelector('input') || btn.parentElement?.querySelector('input');
    if (input) bindPasswordToggle(btn, input);
  });

  const labels = passwordToggleLabels();
  scope.querySelectorAll('input[type="password"]').forEach((input) => {
    if (input.closest('.password-input-wrap')) return;

    const wrap = document.createElement('span');
    wrap.className = 'password-input-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'password-toggle';
    btn.setAttribute('data-password-toggle', '');
    btn.setAttribute('aria-label', labels.show);
    btn.setAttribute('aria-pressed', 'false');
    btn.dataset.showLabel = labels.show;
    btn.dataset.hideLabel = labels.hide;
    btn.innerHTML = PASSWORD_TOGGLE_ICON_SHOW + PASSWORD_TOGGLE_ICON_HIDE;
    wrap.appendChild(btn);
    bindPasswordToggle(btn, input);
  });
}

function initPasswordGenerators(scope = document) {
  scope.querySelectorAll('[data-password-complexity]').forEach((meter) => {
    const wrap = meter.closest('.setup-admin-account, .setup-password-strength, form, [data-setup-form]') || meter.parentElement;
    const input = wrap?.querySelector('input[name="password"], input[type="password"][name="password"]')
      || meter.closest('form')?.querySelector('[name="password"]');
    if (!input || meter.dataset.passwordComplexityBound === '1') return;
    meter.dataset.passwordComplexityBound = '1';
    const sync = () => {
      const value = input.value;
      const score = [
        value.length >= 8,
        /[a-z]/.test(value) && /[A-Z]/.test(value),
        /\d/.test(value),
        /[^A-Za-z0-9]/.test(value),
      ].filter(Boolean).length;
      meter.dataset.score = String(score);
      meter.querySelectorAll('span').forEach((bar, index) => {
        bar.classList.toggle('is-active', index < score);
      });
    };
    input.addEventListener('input', sync);
    input.addEventListener('keyup', sync);
    input.addEventListener('change', sync);
    sync();
  });

  scope.querySelectorAll('[data-password-generate]').forEach((button) => {
    if (button.dataset.passwordGenerateBound === '1') return;
    button.dataset.passwordGenerateBound = '1';
    button.addEventListener('click', () => {
      const form = button.closest('form');
      const tools = button.closest('.setup-password-tools') || button.parentElement;
      const password = form?.querySelector('[name="password"]');
      const confirmation = form?.querySelector('[name="password_confirmation"]');
      const copyBtn = tools?.querySelector('[data-password-copy]');
      const copyStatus = tools?.querySelector('[data-password-copy-status]');
      if (!password) return;
      const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
      const lower = 'abcdefghijkmnopqrstuvwxyz';
      const digits = '23456789';
      const symbols = '!@#$%*-_';
      const all = upper + lower + digits + symbols;
      const pick = (chars) => chars[crypto.getRandomValues(new Uint32Array(1))[0] % chars.length];
      const chars = [pick(upper), pick(lower), pick(digits), pick(symbols)];
      while (chars.length < 16) chars.push(pick(all));
      for (let i = chars.length - 1; i > 0; i -= 1) {
        const j = crypto.getRandomValues(new Uint32Array(1))[0] % (i + 1);
        [chars[i], chars[j]] = [chars[j], chars[i]];
      }
      password.value = chars.join('');
      if (confirmation) confirmation.value = password.value;
      password.type = 'text';
      password.dispatchEvent(new Event('input', { bubbles: true }));
      confirmation?.dispatchEvent(new Event('input', { bubbles: true }));
      if (copyBtn instanceof HTMLButtonElement) {
        copyBtn.hidden = false;
        copyBtn.textContent = copyBtn.dataset.label || copyBtn.textContent;
        copyBtn.classList.remove('is-copied');
      }
      if (copyStatus instanceof HTMLElement) {
        copyStatus.hidden = true;
        copyStatus.textContent = '';
        copyStatus.classList.remove('setup-password-copy-ok');
      }
      password.focus();
      password.select();
    });
  });

  scope.querySelectorAll('[data-password-copy]').forEach((button) => {
    if (button.dataset.passwordCopyBound === '1') return;
    button.dataset.passwordCopyBound = '1';
    button.addEventListener('click', async () => {
      const form = button.closest('form');
      const tools = button.closest('.setup-password-tools') || button.parentElement;
      const password = form?.querySelector('[name="password"]');
      const status = tools?.querySelector('[data-password-copy-status]');
      const value = String(password?.value || '');
      if (!value) return;
      let ok = false;
      try {
        if (navigator.clipboard?.writeText) {
          await navigator.clipboard.writeText(value);
          ok = true;
        }
      } catch {
        ok = false;
      }
      if (!ok && password) {
        try {
          password.focus();
          password.select();
          ok = document.execCommand('copy');
        } catch {
          ok = false;
        }
      }
      if (ok) {
        button.classList.add('is-copied');
        if (status instanceof HTMLElement) {
          status.hidden = false;
          status.textContent = button.dataset.copied || 'Password copiata negli appunti!';
          status.classList.add('setup-password-copy-ok');
        }
      }
    });
  });
}

function initPermissionTemplates(scope = document) {
  scope.querySelectorAll('[data-user-permissions-editor]').forEach((editor) => {
    if (editor.dataset.permissionTemplatesBound === '1') return;
    editor.dataset.permissionTemplatesBound = '1';
    editor.querySelectorAll('[data-permission-template]').forEach((button) => {
      button.addEventListener('click', () => {
        let keys = [];
        try {
          keys = JSON.parse(button.dataset.permissionKeys || '[]');
        } catch {
          keys = [];
        }
        if (!Array.isArray(keys)) keys = [];
        const keySet = new Set(keys.map(String));
        editor.querySelectorAll('[data-permission-key]').forEach((input) => {
          if (input instanceof HTMLInputElement && input.type === 'checkbox' && !input.disabled) {
            input.checked = keySet.has(input.value);
          }
        });
        editor.querySelectorAll('[data-permission-template]').forEach((btn) => {
          btn.classList.toggle('is-active', btn === button);
        });
      });
    });
    const form = editor.closest('form');
    const roleSelect = form ? form.querySelector('[data-user-role]') : null;
    const roleDescription = form ? form.querySelector('[data-user-role-description]') : null;
    const syncRoleDescription = () => {
      if (!roleSelect || !roleDescription) return;
      const opt = roleSelect.options[roleSelect.selectedIndex];
      const description = (opt && opt.dataset.roleDescription) || '';
      roleDescription.textContent = description;
      roleDescription.hidden = description === '';
    };
    const applyRolePermissions = () => {
      if (!roleSelect) return;
      const opt = roleSelect.options[roleSelect.selectedIndex];
      const role = roleSelect.value || '';
      let keys = [];
      try {
        keys = JSON.parse((opt && opt.dataset.rolePermissions) || '[]');
      } catch {
        keys = [];
      }
      if (!Array.isArray(keys)) keys = [];
      // "Personalizzato" leaves the current selection untouched.
      if (keys.length === 0 && role === '') return;
      const keySet = new Set(keys.map(String));
      editor.querySelectorAll('[data-permission-key]').forEach((input) => {
        if (input instanceof HTMLInputElement && input.type === 'checkbox' && !input.disabled) {
          input.checked = keySet.has(input.value);
        }
      });
    };
    if (roleSelect) {
      syncRoleDescription();
      roleSelect.addEventListener('change', () => {
        syncRoleDescription();
        applyRolePermissions();
      });
    }
  });
}

function initEmailTemplateEditor(scope = document) {
  const form = scope.querySelector('[data-email-template-form]');
  const previewRoot = scope.querySelector('[data-email-template-preview]');
  if (!form || !previewRoot || form.dataset.emailTemplateBound === '1') return;
  form.dataset.emailTemplateBound = '1';
  let samples = {};
  try {
    samples = JSON.parse(previewRoot.dataset.samples || '{}');
  } catch {
    samples = {};
  }
  const langs = ['it', 'en', 'de'];
  let activeLang = 'it';
  const formatSelect = form.querySelector('[data-tpl-body-format]');
  const actionField = form.querySelector('[data-tpl-action-field]');
  const htmlViewMode = { it: 'source', en: 'source', de: 'source' };

  const field = (lang, kind) => form.querySelector(`[data-tpl-${kind}="${lang}"]`);
  const sourceField = (lang) => form.querySelector(`[data-tpl-body-source="${lang}"]`);

  const truthy = (v) => {
    if (v === true || v === 1) return true;
    const s = String(v ?? '').trim().toLowerCase();
    if (!s || s === '0') return false;
    return !['no', 'nein', 'false', 'off', 'n'].includes(s);
  };

  const renderConditionals = (tpl, vars) => {
    let out = String(tpl || '');
    const positive = /\{\{#\s*([a-z0-9_]+)\s*\}\}([\s\S]*?)\{\{\/\s*\1\s*\}\}/gi;
    const negative = /\{\{\^\s*([a-z0-9_]+)\s*\}\}([\s\S]*?)\{\{\/\s*\1\s*\}\}/gi;
    for (let pass = 0; pass < 12; pass += 1) {
      const prev = out;
      out = out.replace(positive, (_, key, inner) => (truthy(vars[String(key).toLowerCase()]) ? inner : ''));
      out = out.replace(negative, (_, key, inner) => (truthy(vars[String(key).toLowerCase()]) ? '' : inner));
      if (out === prev) break;
    }
    return out;
  };

  const render = (tpl, vars) => renderConditionals(tpl, vars).replace(/\{\{\s*([a-z0-9_]+)\s*\}\}/gi, (_, key) => {
    const k = String(key).toLowerCase();
    return Object.prototype.hasOwnProperty.call(vars, k) ? String(vars[k]) : '';
  });

  const isHtmlMode = () => formatSelect?.value === 'html';

  const syncSourceToHidden = (lang) => {
    const ta = field(lang, 'body');
    const source = sourceField(lang);
    if (ta && source && isHtmlMode()) ta.value = source.value;
  };

  const loadSourceFromHidden = (lang) => {
    const ta = field(lang, 'body');
    const source = sourceField(lang);
    if (ta && source) source.value = ta.value;
  };

  const bodyValue = (lang) => {
    if (isHtmlMode()) syncSourceToHidden(lang);
    return field(lang, 'body')?.value || '';
  };

  const updatePreview = () => {
    const vars = samples[activeLang] || samples.it || {};
    const subject = field(activeLang, 'subject')?.value || '';
    const body = bodyValue(activeLang);
    previewRoot.querySelector('[data-preview-lang]')?.replaceChildren(document.createTextNode(activeLang.toUpperCase()));
    previewRoot.querySelector('[data-preview-format]')?.replaceChildren(document.createTextNode(isHtmlMode() ? 'HTML' : 'TESTO'));
    previewRoot.querySelector('[data-preview-subject]')?.replaceChildren(document.createTextNode(render(subject, vars) || '—'));
    const rendered = render(body, vars) || '—';
    const textEl = previewRoot.querySelector('[data-preview-body-text]');
    const htmlEl = previewRoot.querySelector('[data-preview-body-html]');
    if (isHtmlMode()) {
      if (textEl) textEl.hidden = true;
      if (htmlEl) {
        htmlEl.hidden = false;
        htmlEl.innerHTML = rendered === '—' ? '<span class="muted">—</span>' : rendered;
      }
    } else if (textEl) {
      textEl.hidden = false;
      textEl.textContent = rendered;
      if (htmlEl) htmlEl.hidden = true;
    }
  };

  const setHtmlViewMode = (lang, mode) => {
    htmlViewMode[lang] = mode;
    const sourceWrap = form.querySelector(`[data-tpl-html-wrap="${lang}"] [data-tpl-body-source="${lang}"]`)?.parentElement;
    const preview = form.querySelector(`[data-tpl-inline-preview="${lang}"]`);
    form.querySelectorAll(`[data-html-mode][data-lang="${lang}"]`).forEach((btn) => {
      btn.classList.toggle('is-active', btn.getAttribute('data-html-mode') === mode);
    });
    if (mode === 'preview') {
      syncSourceToHidden(lang);
      if (preview) {
        const vars = samples[lang] || samples.it || {};
        preview.innerHTML = render(sourceField(lang)?.value || '', vars) || '<span class="muted">—</span>';
        preview.hidden = false;
      }
      if (sourceField(lang)) sourceField(lang).hidden = true;
    } else {
      loadSourceFromHidden(lang);
      if (sourceField(lang)) sourceField(lang).hidden = false;
      if (preview) preview.hidden = true;
    }
    updatePreview();
  };

  const applyFormatMode = () => {
    langs.forEach((lang) => {
      const ta = field(lang, 'body');
      const wrap = form.querySelector(`[data-tpl-html-wrap="${lang}"]`);
      if (!ta || !wrap) return;
      if (isHtmlMode()) {
        wrap.hidden = false;
        ta.hidden = true;
        ta.required = false;
        setHtmlViewMode(lang, htmlViewMode[lang] || 'source');
      } else {
        syncSourceToHidden(lang);
        wrap.hidden = true;
        ta.hidden = false;
        if (lang === 'it') ta.required = true;
      }
    });
    updatePreview();
  };

  form.querySelectorAll('[data-lang-tab]').forEach((tab) => {
    tab.addEventListener('click', () => {
      activeLang = tab.getAttribute('data-lang-tab') || 'it';
      form.querySelectorAll('[data-lang-tab]').forEach((t) => t.classList.toggle('is-active', t === tab));
      form.querySelectorAll('[data-lang-pane]').forEach((pane) => {
        pane.classList.toggle('is-active', pane.getAttribute('data-lang-pane') === activeLang);
      });
      updatePreview();
    });
  });

  form.querySelectorAll('[data-html-mode]').forEach((btn) => {
    btn.addEventListener('click', () => setHtmlViewMode(btn.getAttribute('data-lang') || 'it', btn.getAttribute('data-html-mode') || 'source'));
  });

  formatSelect?.addEventListener('change', applyFormatMode);
  form.querySelectorAll('[data-tpl-subject], [data-tpl-body], [data-tpl-body-source]').forEach((el) => {
    el.addEventListener('input', updatePreview);
  });

  form.querySelectorAll('[data-insert-ph]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.getAttribute('data-insert-ph') || '';
      const token = `{{${key}}}`;
      const target = isHtmlMode() && htmlViewMode[activeLang] === 'source'
        ? sourceField(activeLang)
        : field(activeLang, 'body');
      if (!target) return;
      const start = target.selectionStart ?? target.value.length;
      const end = target.selectionEnd ?? target.value.length;
      target.value = target.value.slice(0, start) + token + target.value.slice(end);
      target.dispatchEvent(new Event('input', { bubbles: true }));
      target.focus();
    });
  });

  form.querySelectorAll('[data-tpl-submit]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (actionField) actionField.value = btn.getAttribute('data-tpl-submit') || 'save';
      if (isHtmlMode()) langs.forEach(syncSourceToHidden);
    });
  });

  applyFormatMode();
}

/** Collect recent pages + JS errors for “Segnala un problema”. */
const SoclyReportTrail = (() => {
  const PAGES_KEY = 'socly_report_pages';
  const ERRORS_KEY = 'socly_report_errors';
  const maxPages = 12;
  const maxErrors = 8;

  const read = (key) => {
    try {
      const raw = sessionStorage.getItem(key);
      const data = raw ? JSON.parse(raw) : [];
      return Array.isArray(data) ? data : [];
    } catch {
      return [];
    }
  };
  const write = (key, value) => {
    try {
      sessionStorage.setItem(key, JSON.stringify(value));
    } catch {
      // ignore quota / private mode
    }
  };

  const pushPage = (url) => {
    const href = String(url || window.location.href || '').trim();
    if (!href) return;
    const pages = read(PAGES_KEY).filter((p) => p !== href);
    pages.push(href);
    write(PAGES_KEY, pages.slice(-maxPages));
  };

  const pushError = (message, source = '') => {
    const msg = String(message || '').trim();
    if (!msg) return;
    const entry = {
      message: msg.slice(0, 400),
      source: String(source || '').slice(0, 160),
      at: new Date().toISOString(),
    };
    const errors = read(ERRORS_KEY);
    errors.push(entry);
    write(ERRORS_KEY, errors.slice(-maxErrors));
  };

  pushPage(window.location.href);
  window.addEventListener('error', (event) => {
    const msg = event?.message || event?.error?.message || 'Script error';
    const src = event?.filename
      ? `${event.filename}:${event.lineno || 0}:${event.colno || 0}`
      : '';
    pushError(msg, src);
  });
  window.addEventListener('unhandledrejection', (event) => {
    const reason = event?.reason;
    const msg = reason instanceof Error ? reason.message : String(reason || 'Unhandled rejection');
    pushError(msg, 'unhandledrejection');
  });

  return {
    snapshot() {
      return {
        recent_pages: read(PAGES_KEY),
        recent_errors: read(ERRORS_KEY),
        viewport: `${window.innerWidth || 0}x${window.innerHeight || 0}`,
        referrer: document.referrer || '',
      };
    },
  };
})();

function initReportProblem() {
  const buttons = [...document.querySelectorAll('[data-report-problem]')];
  if (!buttons.length) return;

  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  buttons.forEach((btn) => {
    if (!(btn instanceof HTMLElement) || btn.dataset.reportBound === '1') return;
    btn.dataset.reportBound = '1';
    const dialog = btn.parentElement?.querySelector('[data-report-problem-dialog]')
      || document.querySelector('[data-report-problem-dialog]');
    if (!(dialog instanceof HTMLDialogElement)) return;
    const form = dialog.querySelector('[data-report-problem-form]');
    const textarea = dialog.querySelector('[data-report-problem-description]');
    const status = dialog.querySelector('[data-report-problem-status]');
    const cancel = dialog.querySelector('[data-report-problem-cancel]');
    const submit = dialog.querySelector('[data-report-problem-submit]');
    const url = btn.dataset.reportUrl || '/api/report-problem';
    if (!(form instanceof HTMLFormElement) || !(textarea instanceof HTMLTextAreaElement)) return;

    const setStatus = (msg, isError = false) => {
      if (!(status instanceof HTMLElement)) return;
      const text = String(msg || '').trim();
      status.hidden = text === '';
      status.textContent = text;
      status.classList.toggle('is-error', !!isError);
    };

    const close = () => {
      if (typeof dialog.close === 'function') dialog.close();
    };

    btn.addEventListener('click', () => {
      setStatus('');
      textarea.value = '';
      if (submit instanceof HTMLButtonElement) submit.disabled = false;
      if (typeof dialog.showModal === 'function') dialog.showModal();
      textarea.focus();
    });

    cancel?.addEventListener('click', (e) => {
      e.preventDefault();
      close();
    });

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const description = textarea.value.trim();
      if (!description) {
        setStatus(document.body?.dataset?.msgReportRequired || 'Required', true);
        return;
      }
      if (submit instanceof HTMLButtonElement) submit.disabled = true;
      setStatus(document.body?.dataset?.msgReportSending || '…');
      try {
        const res = await fetch(url, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrf(),
            'X-Requested-With': 'XMLHttpRequest',
          },
          body: JSON.stringify({
            description,
            page_url: window.location.href,
            ...(typeof SoclyReportTrail !== 'undefined' ? SoclyReportTrail.snapshot() : {}),
          }),
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data?.ok) {
          setStatus(data?.message || document.body?.dataset?.msgReportError || 'Error', true);
          if (submit instanceof HTMLButtonElement) submit.disabled = false;
          return;
        }
        setStatus(data?.message || 'OK');
        setTimeout(close, 1200);
      } catch (err) {
        setStatus(document.body?.dataset?.msgReportError || 'Error', true);
        if (submit instanceof HTMLButtonElement) submit.disabled = false;
      }
    });
  });
}

function initResetUserData() {
  const root = document.querySelector('[data-reset-user-data]');
  if (!root) return;

  const form = root.querySelector('[data-reset-user-form]');
  const openBtn = root.querySelector('[data-reset-user-open]');
  const confirm1 = form?.querySelector('[data-reset-confirm-1]');
  const confirm2 = form?.querySelector('[data-reset-confirm-2]');
  const dialog1 = document.querySelector('[data-reset-dialog-1]');
  const dialog2 = document.querySelector('[data-reset-dialog-2]');
  if (!form || !openBtn || !confirm1 || !confirm2 || !dialog1 || !dialog2) return;

  const closeAll = () => {
    dialog1.close();
    dialog2.close();
  };

  const resetFlags = () => {
    confirm1.value = '0';
    confirm2.value = '0';
  };

  openBtn.addEventListener('click', async () => {
    resetFlags();
    if (typeof dialog1.showModal === 'function') {
      dialog1.showModal();
      return;
    }
    const text1 = dialog1.querySelector('.config-reset-text')?.textContent?.trim() || '';
    if (!(await appConfirm(text1, { danger: true }))) {
      resetFlags();
      return;
    }
    confirm1.value = '1';
    const text2 = dialog2.querySelector('.config-reset-text')?.textContent?.trim() || '';
    if (await appConfirm(text2, { danger: true })) {
      confirm2.value = '1';
      form.submit();
    } else {
      resetFlags();
    }
  });

  dialog1.querySelectorAll('[data-reset-cancel]').forEach((btn) => {
    btn.addEventListener('click', () => {
      resetFlags();
      closeAll();
    });
  });
  dialog2.querySelectorAll('[data-reset-cancel]').forEach((btn) => {
    btn.addEventListener('click', () => {
      resetFlags();
      closeAll();
    });
  });

  dialog1.querySelector('[data-reset-next]')?.addEventListener('click', () => {
    confirm1.value = '1';
    dialog1.close();
    dialog2.showModal();
  });

  dialog2.querySelector('[data-reset-final]')?.addEventListener('click', () => {
    confirm1.value = '1';
    confirm2.value = '1';
    dialog2.close();
    form.submit();
  });

  dialog1.addEventListener('cancel', (e) => {
    e.preventDefault();
    resetFlags();
    dialog1.close();
  });
  dialog2.addEventListener('cancel', (e) => {
    e.preventDefault();
    resetFlags();
    dialog2.close();
  });
}

function initPlatformConsents(scope) {
  const roots = [...(scope.querySelectorAll ? scope.querySelectorAll('[data-platform-consents]') : [])];
  if (scope.matches?.('[data-platform-consents]')) {
    roots.push(scope);
  }
  const normalizePersonName = (value) => {
    let s = String(value || '').trim().replace(/\s+/g, ' ');
    if (s === '') return '';
    try {
      if (typeof s.normalize === 'function') {
        s = s.normalize('NFD').replace(/\p{M}/gu, '');
      }
    } catch {
      /* ignore */
    }
    // Case-insensitive and tolerant to apostrophes, hyphens and spacing:
    // "D'Angelo", "D’Angelo" and "D Angelo" compare equal.
    return s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');
  };

  roots.forEach((root) => {
    if (root.dataset.platformBound === '1') return;
    root.dataset.platformBound = '1';
    const form = root.closest('form');
    const opts = [...root.querySelectorAll('[data-platform-opt]')];
    const confirm = root.querySelector('[data-platform-confirm]');
    const inputs = [...root.querySelectorAll('[data-platform-confirm-input]')];
    const firstInput = inputs.find((el) => el.name === 'confirm_first_name');
    const lastInput = inputs.find((el) => el.name === 'confirm_last_name');
    const expectedFirst = normalizePersonName(root.dataset.presidentFirst || '');
    const expectedLast = normalizePersonName(root.dataset.presidentLast || '');
    const msgRequired = root.dataset.msgRequired || 'Required';
    const msgMismatch = root.dataset.msgMismatch || 'Mismatch';

    const refreshCta = () => {
      form?.dispatchEvent(new Event('setup:cta-refresh'));
    };

    const sync = () => {
      const any = opts.some((el) => el.checked);
      if (confirm) confirm.hidden = !any;
      if (!any) {
        inputs.forEach((el) => {
          el.required = false;
          el.value = '';
          el.setCustomValidity('');
        });
        refreshCta();
        return;
      }
      inputs.forEach((el) => {
        el.required = true;
      });
      if (firstInput instanceof HTMLInputElement) {
        const got = normalizePersonName(firstInput.value);
        if (got === '') {
          firstInput.setCustomValidity(msgRequired);
        } else if (expectedFirst !== '' && got !== expectedFirst) {
          firstInput.setCustomValidity(msgMismatch);
        } else {
          firstInput.setCustomValidity('');
        }
      }
      if (lastInput instanceof HTMLInputElement) {
        const got = normalizePersonName(lastInput.value);
        if (got === '') {
          lastInput.setCustomValidity(msgRequired);
        } else if (expectedLast !== '' && got !== expectedLast) {
          lastInput.setCustomValidity(msgMismatch);
        } else {
          lastInput.setCustomValidity('');
        }
      }
      refreshCta();
    };
    opts.forEach((el) => el.addEventListener('change', sync));
    inputs.forEach((el) => {
      el.addEventListener('input', sync);
      el.addEventListener('change', sync);
    });
    sync();
  });
}

/**
 * Soft busy overlay for other browser tabs (localStorage) and other sessions (server lock).
 * The tab that started the heavy job keeps working; everyone else sees a pause message.
 */
function initResourceBusyWatch() {
  const root = document.querySelector('[data-presence-root]');
  const statusUrl = root?.getAttribute('data-resource-busy-url') || '';
  const startedByTpl = root?.getAttribute('data-resource-busy-started-by') || 'Avviata da :name alle :time';
  const messageTpl = root?.getAttribute('data-resource-busy-message') || '';
  const someone = root?.getAttribute('data-resource-busy-someone') || '';
  let overlay = null;
  let localActive = false;
  let serverActive = false;

  const ensureOverlay = () => {
    if (overlay) return overlay;
    overlay = document.createElement('div');
    overlay.className = 'update-overlay resource-busy-overlay';
    overlay.hidden = true;
    overlay.dataset.resourceBusyOverlay = '1';
    overlay.innerHTML = [
      '<div class="pause-scene" aria-hidden="true">',
      '<span class="pause-grid"></span>',
      '<span class="pause-orb pause-orb--1"></span>',
      '<span class="pause-orb pause-orb--2"></span>',
      '<span class="pause-orb pause-orb--3"></span>',
      '<span class="pause-orb pause-orb--4"></span>',
      '</div>',
      '<div class="update-overlay-card pause-card" role="status" aria-live="polite">',
      '<img class="pause-logo" data-resource-busy-logo alt="Socly" hidden>',
      '<p class="pause-kicker" data-resource-busy-kicker></p>',
      '<div class="pause-pulse" aria-hidden="true"><span></span><span></span><span></span></div>',
      '<h2 class="update-overlay-title" data-resource-busy-title></h2>',
      '<p class="update-overlay-who" data-resource-busy-operation></p>',
      '<p class="update-overlay-started" data-resource-busy-started></p>',
      '<p class="update-overlay-text" data-resource-busy-text></p>',
      '<p class="pause-eta" data-resource-busy-eta hidden></p>',
      '<p class="pause-text" data-resource-busy-pause-text></p>',
      '<p class="update-overlay-hint" data-resource-busy-hint></p>',
      '<div class="pause-game" data-pause-game></div>',
      '<p class="pause-actions"><button type="button" class="btn" data-resource-busy-retry></button></p>',
      '</div>',
    ].join('');
    document.body.appendChild(overlay);
    // The Socly mark is served by the layout: the overlay never invents an asset path.
    const logoUrl = String(root?.getAttribute('data-resource-busy-logo') || '');
    const logo = overlay.querySelector('[data-resource-busy-logo]');
    if (logo instanceof HTMLImageElement && logoUrl !== '') {
      logo.src = logoUrl;
      logo.hidden = false;
    }
    overlay.querySelector('[data-resource-busy-retry]')?.addEventListener('click', () => {
      window.location.reload();
    });
    return overlay;
  };

  const attr = (name, fallback = '') => String(root?.getAttribute(name) || fallback);

  const labels = (() => {
    const lang = (document.documentElement.lang || 'it').slice(0, 2);
    const map = {
      it: {
        title: 'Procedura lunga in corso',
        hint: 'Puoi lasciare questa schermata aperta: si sbloccherà da sola al termine (entro 30 minuti).',
        retry: 'Aggiorna ora',
        someone: 'Un collega',
        operation: 'Operazione impegnativa',
        fallback: 'Questa operazione richiede tutta la potenza del sistema: per non interferire con l’analisi dei dati, l’app è momentaneamente in pausa.',
        startedBy: 'Avviata da :name alle :time',
        kicker: 'Goditi una pausa',
        pauseText: 'Nel frattempo ti avviseremo appena la procedura sarà terminata.',
        gameTitle: 'Scoppia le bolle',
        gameHint: 'Scoppia le bolle: più ne scoppi, più diventano veloci.',
        gameScoreLabel: 'Punteggio',
        gameRecordLabel: 'Record',
        gameRecordNone: 'Nessun record',
        gameRecordYou: 'Tu',
        gamePersonalLabel: 'Il tuo record',
        gameRecordNew: 'Nuovo record!',
        gamePlayers: ':count giocatori',
        gameAria: 'Minigioco: scoppia le bolle',
        gameBubble: 'Scoppia la bolla',
      },
      en: {
        title: 'Long procedure in progress',
        hint: 'You can leave this screen open: it will unlock by itself when the work is done (within 30 minutes).',
        retry: 'Refresh now',
        someone: 'A colleague',
        operation: 'Demanding operation',
        fallback: 'This operation needs the full power of the system: so the data analysis is not disturbed, the app is paused for a moment.',
        startedBy: 'Started by :name at :time',
        kicker: 'Enjoy a break',
        pauseText: 'We will let you know as soon as the procedure is finished.',
        gameTitle: 'Pop the bubbles',
        gameHint: 'Pop the bubbles: the more you pop, the faster they get.',
        gameScoreLabel: 'Score',
        gameRecordLabel: 'Record',
        gameRecordNone: 'No record yet',
        gameRecordYou: 'You',
        gamePersonalLabel: 'Your best',
        gameRecordNew: 'New record!',
        gamePlayers: ':count players',
        gameAria: 'Mini-game: pop the bubbles',
        gameBubble: 'Pop the bubble',
      },
      de: {
        title: 'Längere Prozedur läuft',
        hint: 'Du kannst diese Seite geöffnet lassen: sie entsperrt sich am Ende von selbst (innerhalb von 30 Minuten).',
        retry: 'Jetzt aktualisieren',
        someone: 'Eine Kollegin / ein Kollege',
        operation: 'Anspruchsvoller Vorgang',
        fallback: 'Dieser Vorgang braucht die volle Rechenleistung: damit die Datenanalyse nicht gestört wird, ist die App vorübergehend pausiert.',
        startedBy: 'Gestartet von :name um :time',
        kicker: 'Gönn dir eine Pause',
        pauseText: 'Wir melden uns, sobald der Vorgang abgeschlossen ist.',
        gameTitle: 'Blasen platzen lassen',
        gameHint: 'Lass die Blasen platzen: je mehr du platzen lässt, desto schneller werden sie.',
        gameScoreLabel: 'Punkte',
        gameRecordLabel: 'Rekord',
        gameRecordNone: 'Noch kein Rekord',
        gameRecordYou: 'Du',
        gamePersonalLabel: 'Dein Rekord',
        gameRecordNew: 'Neuer Rekord!',
        gamePlayers: ':count Spieler',
        gameAria: 'Minispiel: Blasen platzen lassen',
        gameBubble: 'Blase platzen lassen',
      },
    };
    const base = map[lang] || map.it;
    return {
      title: attr('data-resource-busy-heading', base.title),
      hint: attr('data-resource-busy-hint', base.hint),
      retry: attr('data-resource-busy-retry', base.retry),
      someone: attr('data-resource-busy-someone', base.someone),
      operation: base.operation,
      fallback: attr('data-resource-busy-message', base.fallback),
      startedBy: attr('data-resource-busy-started-by', base.startedBy),
      kicker: attr('data-resource-busy-kicker', base.kicker),
      pauseText: attr('data-resource-busy-pause-text', base.pauseText),
      game: {
        url: attr('data-resource-busy-game-url', ''),
        title: attr('data-resource-busy-game-title', base.gameTitle),
        hint: attr('data-resource-busy-game-hint', base.gameHint),
        scoreLabel: attr('data-resource-busy-game-score-label', base.gameScoreLabel),
        recordLabel: attr('data-resource-busy-game-record-label', base.gameRecordLabel),
        recordNone: attr('data-resource-busy-game-record-none', base.gameRecordNone),
        recordYou: attr('data-resource-busy-game-record-you', base.gameRecordYou),
        personalLabel: attr('data-resource-busy-game-personal-label', base.gamePersonalLabel),
        recordNew: attr('data-resource-busy-game-record-new', base.gameRecordNew),
        players: attr('data-resource-busy-game-players', base.gamePlayers),
        aria: attr('data-resource-busy-game-aria', base.gameAria),
        bubble: attr('data-resource-busy-game-bubble', base.gameBubble),
      },
    };
  })();

  const fillTpl = (tpl, vars) => {
    let out = String(tpl || '');
    Object.keys(vars).forEach((key) => {
      out = out.split(`:${key}`).join(String(vars[key] ?? ''));
    });
    return out;
  };

  const formatStartedTime = (isoOrMs) => {
    if (isoOrMs == null || isoOrMs === '') return '';
    try {
      const date = typeof isoOrMs === 'number' ? new Date(isoOrMs) : new Date(String(isoOrMs));
      if (Number.isNaN(date.getTime())) return '';
      return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
    } catch (error) {
      return '';
    }
  };

  const paintPayload = (card, data) => {
    const name = String(data?.user_name || '').trim() || someone || labels.someone;
    const operation = String(data?.operation_label || data?.label || '').trim() || labels.operation;
    const startedTime = String(data?.started_time || '').trim()
      || formatStartedTime(data?.started_at)
      || formatStartedTime(data?.at)
      || '—';
    const startedBy = String(data?.started_by || '').trim()
      || fillTpl(startedByTpl || labels.startedBy, { name, time: startedTime });
    const message = String(data?.message || '').trim() || messageTpl || labels.fallback;
    const etaLabel = String(data?.eta_label || '').trim();
    card.dataset.operation = operation;
    card.dataset.startedBy = startedBy;
    card.dataset.message = message;
    card.dataset.userName = name;
    card.dataset.eta = etaLabel;
  };

  const sync = () => {
    const active = localActive || serverActive;
    const card = ensureOverlay();
    if (!active) {
      card.hidden = true;
      if (!document.querySelector('.update-overlay:not([hidden])')) {
        document.documentElement.classList.remove('is-busy');
      }
      return;
    }
    const titleEl = card.querySelector('[data-resource-busy-title]');
    const opEl = card.querySelector('[data-resource-busy-operation]');
    const startedEl = card.querySelector('[data-resource-busy-started]');
    const textEl = card.querySelector('[data-resource-busy-text]');
    const hintEl = card.querySelector('[data-resource-busy-hint]');
    const retryEl = card.querySelector('[data-resource-busy-retry]');
    const kickerEl = card.querySelector('[data-resource-busy-kicker]');
    const pauseTextEl = card.querySelector('[data-resource-busy-pause-text]');
    const etaEl = card.querySelector('[data-resource-busy-eta]');
    const gameEl = card.querySelector('[data-pause-game]');
    if (kickerEl) kickerEl.textContent = labels.kicker;
    if (titleEl) titleEl.textContent = labels.title;
    if (opEl) {
      opEl.textContent = card.dataset.operation || labels.operation;
      opEl.hidden = !opEl.textContent;
    }
    if (startedEl) {
      startedEl.textContent = card.dataset.startedBy || '';
      startedEl.hidden = !startedEl.textContent;
    }
    if (textEl) textEl.textContent = card.dataset.message || labels.fallback;
    if (etaEl) {
      etaEl.textContent = card.dataset.eta || '';
      etaEl.hidden = !etaEl.textContent;
    }
    if (pauseTextEl) pauseTextEl.textContent = labels.pauseText;
    if (hintEl) hintEl.textContent = labels.hint;
    if (retryEl) retryEl.textContent = labels.retry;
    if (gameEl instanceof HTMLElement && gameEl.dataset.pauseGameBound !== '1') {
      gameEl.dataset.gameUrl = labels.game.url;
      gameEl.dataset.gameTitle = labels.game.title;
      gameEl.dataset.gameHint = labels.game.hint;
      gameEl.dataset.gameScoreLabel = labels.game.scoreLabel;
      gameEl.dataset.gameRecordLabel = labels.game.recordLabel;
      gameEl.dataset.gameRecordNone = labels.game.recordNone;
      gameEl.dataset.gameRecordYou = labels.game.recordYou;
      gameEl.dataset.gamePersonalLabel = labels.game.personalLabel;
      gameEl.dataset.gameRecordNew = labels.game.recordNew;
      gameEl.dataset.gamePlayers = labels.game.players;
      gameEl.dataset.gameAria = labels.game.aria;
      gameEl.dataset.gameBubble = labels.game.bubble;
      if (window.SoclyPauseGame && typeof window.SoclyPauseGame.init === 'function') {
        window.SoclyPauseGame.init(card);
      }
    }
    card.hidden = false;
    document.documentElement.classList.add('is-busy');
  };

  const readLocal = () => {
    try {
      const raw = window.localStorage.getItem('socly_resource_busy');
      if (!raw) return null;
      const data = JSON.parse(raw);
      if (!data || !data.active) return null;
      // Soft tab signal: hard-expire after 30 minutes even if the holder tab crashed.
      if (Date.now() - Number(data.at || 0) > 30 * 60 * 1000) {
        window.localStorage.removeItem('socly_resource_busy');
        return null;
      }
      return data;
    } catch (error) {
      return null;
    }
  };

  const applyLocal = () => {
    const data = readLocal();
    localActive = !!data;
    const card = ensureOverlay();
    if (data) {
      paintPayload(card, data);
    }
    sync();
  };

  window.addEventListener('storage', (event) => {
    if (event.key === 'socly_resource_busy') applyLocal();
  });
  applyLocal();

  if (!statusUrl) return;

  const poll = async () => {
    try {
      const response = await fetch(statusUrl, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        cache: 'no-store',
      });
      if (!response.ok) return;
      const data = await response.json();
      // Holder session must keep working (own progress UI). Other sessions pause.
      const busy = !!(data && data.busy && !data.holder);
      serverActive = busy;
      const card = ensureOverlay();
      if (busy) {
        paintPayload(card, {
          user_name: data.user_name,
          operation: data.operation,
          operation_label: data.operation_label || data.label || '',
          started_at: data.started_at,
          started_time: data.started_time,
          started_by: data.started_by,
          message: data.message,
          eta_label: data.eta_label,
        });
      } else if (data && data.busy === false && localActive) {
        // Drop the soft tab signal only when the SERVER lock is gone — never when
        // this session is the holder (other tabs of the same login still need it).
        try { window.localStorage.removeItem('socly_resource_busy'); } catch (error) { /* ignore */ }
        localActive = false;
      }
      sync();
    } catch (error) {
      /* ignore */
    }
  };
  void poll();
  window.setInterval(() => { void poll(); }, 4000);
  // Back/forward or manual refresh restore: re-check the shared lock immediately.
  window.addEventListener('pageshow', () => { void poll(); });
}

/**
 * Presence: dots with the initials of the people connected and notification when someone enters.
 * Visible only when there are at least two operators online; inactive for more than 5 minutes →
 * dull.
 */
function initPresence() {
  const root = document.querySelector('[data-presence-root]');
  if (!root) return;
  const url = root.getAttribute('data-presence-url') || '';
  const avatars = root.querySelector('[data-presence-avatars]');
  const toasts = root.querySelector('[data-presence-toasts]');
  if (!url || !avatars) return;
  // Installation prefix ('' when the app lives at the web root): the page path travels relative to it,
  // so the server can rebuild the URL with url() regardless of the sub-folder. url() returns an
  // absolute URL (scheme + host), so only its pathname may be compared with location.pathname.
  const presenceBase = (() => {
    try {
      const pathname = new URL(url, window.location.origin).pathname;
      const idx = pathname.indexOf('/presence/state');
      return idx > 0 ? pathname.slice(0, idx) : '';
    } catch (error) {
      return '';
    }
  })();

  let since = 0;
  let timer = null;
  const editingForm = document.querySelector('form[data-freshness-entity][data-freshness-id]');
  const editingChip = editingForm ? `${editingForm.getAttribute('data-freshness-entity')}:${editingForm.getAttribute('data-freshness-id')}` : '';
  const editingNotice = editingForm ? editingForm.querySelector('[data-editing-notice]') : null;
  // An open record is polled more often: the field-level presence (who is working in which field)
  // has to feel immediate, and the endpoint is a couple of light queries.
  const POLL_MS = editingForm ? 4000 : 12000;

  const renderEditors = (data) => {
    if (!editingNotice) return;
    const names = Array.isArray(data.editors) ? data.editors.map((u) => String(u.name || '')).filter((n) => n !== '') : [];
    if (names.length === 0) {
      editingNotice.hidden = true;
      editingNotice.textContent = '';
      return;
    }
    const template = String(data.messages?.editing || ':name');
    editingNotice.hidden = false;
    editingNotice.textContent = template.replace(':name', names.join(', '));
  };

  // ── Field-level presence ────────────────────────────────────────────────────────────────
  // The field being worked in (and the draft being typed) travels with the heartbeat: the other
  // operators see that field outlined in the person's colour, locked — they cannot type in it until
  // it is released — and with the live text underneath.
  let currentField = '';
  let currentValue = '';
  let lastSentValue = null;
  let fieldBlurTimer = null;
  let immediatePollTimer = null;
  let valuePollTimer = null;
  const scheduleImmediatePoll = (delayMs = 300) => {
    window.clearTimeout(immediatePollTimer);
    immediatePollTimer = window.setTimeout(() => {
      void poll();
    }, delayMs);
  };
  const scheduleValuePoll = () => {
    window.clearTimeout(valuePollTimer);
    valuePollTimer = window.setTimeout(() => {
      void poll();
    }, 900);
  };
  const fieldInputs = (name) => (editingForm
    ? Array.from(editingForm.querySelectorAll('[name]')).filter((el) => el.name === name)
    : []);
  // Draft shown to the others: text-like controls and the label of the chosen option. A <select> is
  // published as its visible label (not the raw value) so the other operator reads something
  // meaningful; passwords, checkboxes and files never travel.
  const editableValueOf = (el) => {
    if (el instanceof HTMLSelectElement) {
      const option = el.selectedOptions && el.selectedOptions.length > 0 ? el.selectedOptions[0] : null;
      if (option) return String(option.textContent || '').trim();
      return el.options && el.selectedIndex >= 0 && el.options[el.selectedIndex]
        ? String(el.options[el.selectedIndex].textContent || '').trim()
        : '';
    }
    if (el instanceof HTMLTextAreaElement) return el.value;
    if (el instanceof HTMLInputElement) {
      const type = String(el.type || 'text').toLowerCase();
      if (['password', 'file', 'checkbox', 'radio', 'hidden', 'button', 'submit'].includes(type)) return '';
      return el.value;
    }
    return '';
  };
  const applyRemoteLock = (control, locked) => {
    if (!(control instanceof Element)) return;
    control.classList.toggle('is-remote-locked', locked);
    if (locked) control.setAttribute('aria-disabled', 'true');
    else control.removeAttribute('aria-disabled');
    const textual = control instanceof HTMLTextAreaElement
      || (control instanceof HTMLInputElement
        && !['checkbox', 'radio', 'file', 'button', 'submit', 'hidden'].includes(String(control.type || '').toLowerCase()));
    if (!textual) return; // select / checkbox: blocked by CSS + the keydown guard below
    if (locked) {
      if (control.dataset.remoteReadonly === undefined) {
        control.dataset.remoteReadonly = control.readOnly ? '1' : '0';
      }
      control.readOnly = true;
      return;
    }
    if (control.dataset.remoteReadonly !== undefined) {
      control.readOnly = control.dataset.remoteReadonly === '1';
      delete control.dataset.remoteReadonly;
    }
  };
  const remoteControls = (wrap) => (wrap.matches('input, select, textarea')
    ? [wrap]
    : Array.from(wrap.querySelectorAll('input, select, textarea')));
  // A <select> has no draft to preview: the other operator's choice is actually selected (so the
  // change is visible live) and the previous one is remembered to be restored on release.
  const previewRemoteChoice = (select, label) => {
    const wantedText = label.trim().toLowerCase();
    if (wantedText === '') return;
    const option = Array.from(select.options)
      .find((opt) => String(opt.textContent || '').trim().toLowerCase() === wantedText);
    if (!option) return;
    if (select.dataset.remoteChoice === undefined) {
      select.dataset.remoteChoice = select.value;
    }
    if (select.value === option.value) return;
    select.value = option.value;
    select.classList.remove('is-remote-choice');
    void select.offsetWidth; // restart the flash animation on every new choice
    select.classList.add('is-remote-choice');
  };
  const restoreRemoteChoice = (select) => {
    if (select.dataset.remoteChoice !== undefined) {
      select.value = select.dataset.remoteChoice;
      delete select.dataset.remoteChoice;
    }
    select.classList.remove('is-remote-choice');
  };
  const clearRemoteField = (wrap) => {
    remoteControls(wrap).forEach((control) => {
      if (control instanceof HTMLSelectElement) restoreRemoteChoice(control);
      applyRemoteLock(control, false);
    });
    wrap.querySelectorAll('[data-remote-value]').forEach((note) => note.remove());
    wrap.classList.remove('is-remote-edit');
    wrap.removeAttribute('data-remote-field');
    wrap.removeAttribute('data-remote-editor');
    wrap.style.removeProperty('--remote-hue');
    if (!wrap.matches('input, select, textarea')) wrap.removeAttribute('title');
  };
  const paintRemoteFields = (data) => {
    if (!editingForm) return;
    const editors = Array.isArray(data.editors) ? data.editors : [];
    const templates = {
      locked: String(data.messages?.field_locked || ':name'),
      value: String(data.messages?.field_value || ':name: :value'),
    };
    const wanted = new Map();
    editors.forEach((editor) => {
      const field = String(editor.field || '');
      if (field === '') return;
      wanted.set(field, {
        hue: String(editor.hue ?? 210),
        name: String(editor.name || ''),
        value: String(editor.value || ''),
      });
    });
    editingForm.querySelectorAll('[data-remote-field]').forEach((wrap) => {
      if (!wanted.has(String(wrap.getAttribute('data-remote-field')))) clearRemoteField(wrap);
    });
    wanted.forEach((info, field) => {
      fieldInputs(field).forEach((input) => {
        const wrap = input.closest('.sf-field') || input;
        const bare = wrap.matches('input, select, textarea');
        wrap.classList.add('is-remote-edit');
        wrap.setAttribute('data-remote-field', field);
        wrap.setAttribute('data-remote-editor', info.name);
        wrap.style.setProperty('--remote-hue', info.hue);
        if (!bare) wrap.setAttribute('title', templates.locked.replace(':name', info.name));
        applyRemoteLock(input, true);
        if (input instanceof HTMLSelectElement) previewRemoteChoice(input, info.value);
        if (bare) return;
        let note = wrap.querySelector('[data-remote-value]');
        if (info.value === '') {
          if (note) note.remove();
          return;
        }
        if (!note) {
          note = document.createElement('div');
          note.className = 'field-remote-value';
          note.setAttribute('data-remote-value', '1');
          wrap.appendChild(note);
        }
        note.textContent = templates.value.replace(':name', info.name).replace(':value', info.value);
      });
    });
  };
  if (editingForm) {
    editingForm.addEventListener('focusin', (event) => {
      const target = event.target;
      const name = target instanceof HTMLElement && target.name ? String(target.name) : '';
      if (name === currentField) return;
      currentField = name;
      currentValue = target instanceof Element ? editableValueOf(target) : '';
      window.clearTimeout(fieldBlurTimer);
      scheduleImmediatePoll(300);
    });
    editingForm.addEventListener('input', (event) => {
      const target = event.target;
      if (!(target instanceof HTMLElement) || String(target.name || '') !== currentField) return;
      if (target instanceof HTMLSelectElement) return; // a choice is published by 'change'
      currentValue = editableValueOf(target);
      if (currentValue === lastSentValue) return;
      scheduleValuePoll();
    });
    // A <select> is a discrete choice: publish it right away (no typing to debounce) and take it as
    // the current field even when the browser did not report a focus event first.
    editingForm.addEventListener('change', (event) => {
      const target = event.target;
      if (!(target instanceof HTMLSelectElement)) return;
      const name = String(target.name || '');
      if (name === '') return;
      currentField = name;
      currentValue = editableValueOf(target);
      if (currentValue === lastSentValue) return;
      scheduleImmediatePoll(200);
    });
    editingForm.addEventListener('focusout', () => {
      // Keep the last field for a moment: jumping between fields must not make the outline blink.
      window.clearTimeout(fieldBlurTimer);
      window.clearTimeout(valuePollTimer);
      fieldBlurTimer = window.setTimeout(() => {
        currentField = '';
        currentValue = '';
        scheduleImmediatePoll(300);
      }, 2500);
    });
    // A choice that is only being previewed must never be saved by the operator who is watching it:
    // the local selection is restored right before the form is submitted.
    editingForm.addEventListener('submit', () => {
      editingForm.querySelectorAll('select[data-remote-choice]').forEach((select) => {
        if (select instanceof HTMLSelectElement) restoreRemoteChoice(select);
      });
    }, true);
    // The lock is advisory (the server still refuses stale saves): block the keyboard on the controls
    // that cannot be made read-only.
    editingForm.addEventListener('keydown', (event) => {
      const target = event.target;
      if (!(target instanceof Element) || !target.classList.contains('is-remote-locked')) return;
      const isSelect = target instanceof HTMLSelectElement;
      const isChoice = target instanceof HTMLInputElement && (target.type === 'checkbox' || target.type === 'radio');
      if (isSelect || isChoice) event.preventDefault();
    }, true);
  }

  const toast = (name, template) => {
    if (!toasts || name === '') return;
    const el = document.createElement('div');
    el.className = 'presence-toast';
    el.textContent = String(template || ':name').replace(':name', name);
    toasts.appendChild(el);
    window.setTimeout(() => el.classList.add('is-leaving'), 4200);
    window.setTimeout(() => el.remove(), 4800);
  };

  const render = (data) => {
    const users = Array.isArray(data.users) ? data.users : [];
    const seen = new Set();
    users.forEach((user) => {
      const id = String(user.id ?? '');
      if (id === '') return;
      seen.add(id);
      let dot = avatars.querySelector(`[data-presence-user="${id}"]`);
      if (!dot) {
        dot = document.createElement('span');
        dot.className = 'presence-dot is-enter';
        dot.setAttribute('data-presence-user', id);
        const initials = document.createElement('span');
        initials.className = 'presence-initials';
        dot.appendChild(initials);
        avatars.appendChild(dot);
        window.setTimeout(() => dot.classList.remove('is-enter'), 420);
      }
      const initials = dot.querySelector('.presence-initials');
      if (initials) initials.textContent = String(user.initials || '?');
      const name = String(user.name || '');
      const jump = String(user.url || '');
      const jumpTemplate = String(data.messages?.jump || ':name');
      dot.style.setProperty('--presence-hue', String(user.hue ?? 210));
      dot.title = jump !== '' ? jumpTemplate.replace(':name', name) : name;
      dot.setAttribute('aria-label', dot.title);
      dot.classList.toggle('is-self', !!user.self);
      dot.classList.toggle('is-idle', !!user.idle);
      dot.classList.toggle('has-location', jump !== '');
      if (jump !== '') {
        dot.setAttribute('data-presence-url', jump);
        dot.setAttribute('role', 'link');
        dot.setAttribute('tabindex', '0');
      } else {
        dot.removeAttribute('data-presence-url');
        dot.removeAttribute('role');
        dot.removeAttribute('tabindex');
      }
    });
    avatars.querySelectorAll('[data-presence-user]').forEach((dot) => {
      if (seen.has(String(dot.getAttribute('data-presence-user')))) return;
      if (dot.classList.contains('is-leaving')) return;
      dot.classList.add('is-leaving');
      window.setTimeout(() => dot.remove(), 420);
    });
    // Show when at least one other operator is online (not only "users.length > 1":
    // Platform master is filtered out server-side, so alone+Platform looked empty).
    root.classList.toggle('is-visible', users.some((u) => !u.self));
  };

  // Clicking the badge of another operator opens exactly the record they are working in, or the
  // screen they are on when no record is open: the link is built server-side (behind the same
  // permission) and travels with the heartbeat.
  const jumpTo = (dot) => {
    const target = dot?.getAttribute('data-presence-url') || '';
    if (target !== '') window.location.assign(target);
  };
  avatars.addEventListener('click', (event) => {
    const dot = event.target instanceof Element ? event.target.closest('[data-presence-url]') : null;
    if (dot) jumpTo(dot);
  });
  avatars.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    const dot = event.target instanceof Element ? event.target.closest('[data-presence-url]') : null;
    if (!dot) return;
    event.preventDefault();
    jumpTo(dot);
  });
  // Switching tab/section inside a page changes only the hash: publish the new screen right away.
  window.addEventListener('hashchange', () => {
    scheduleImmediatePoll(200);
  });

  const poll = async () => {
    try {
      const target = new URL(url, window.location.origin);
      if (since > 0) target.searchParams.set('since', String(since));
      if (editingChip !== '') target.searchParams.set('editing', editingChip);
      // Where this operator is right now (path + hash, never the query): the badge of a colleague
      // opens the same screen even when no versioned record is being edited.
      let pagePath = `${window.location.pathname}${window.location.hash}`;
      if (presenceBase !== '') {
        pagePath = pagePath.startsWith(presenceBase + '/') || pagePath === presenceBase
          ? (pagePath.slice(presenceBase.length) || '/')
          : '';
      }
      if (pagePath !== '') target.searchParams.set('page', pagePath);
      if (editingChip !== '' && currentField !== '') {
        target.searchParams.set('field', currentField);
        // The draft value travels too: the others see it live and the field stays locked meanwhile.
        target.searchParams.set('value', currentValue);
        lastSentValue = currentValue;
      }
      const res = await fetch(target.toString(), {
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        cache: 'no-store',
      });
      if (!res.ok) return;
      const data = await res.json();
      render(data);
      renderEditors(data);
      paintRemoteFields(data);
      if (Array.isArray(data.new) && since > 0) {
        data.new.forEach((user) => toast(String(user.name || ''), data.messages?.connected));
      }
      if (Number(data.now) > 0) since = Number(data.now);
    } catch (err) {
      // network unavailable: retry on the next round
    }
  };

  const start = () => {
    if (timer) return;
    poll();
    timer = window.setInterval(poll, POLL_MS);
  };
  const stop = () => {
    window.clearTimeout(immediatePollTimer);
    window.clearTimeout(fieldBlurTimer);
    window.clearTimeout(valuePollTimer);
    if (!timer) return;
    window.clearInterval(timer);
    timer = null;
  };

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') stop();
    else start();
  });
  window.addEventListener('beforeunload', stop);
  start();
}

function initTreasuryRecurring() {
  const card = document.querySelector('[data-treasury-recurring-card]');
  if (!card) return;
  const toggle = card.querySelector('[data-treasury-recurring-toggle]');
  const fields = card.querySelector('[data-treasury-recurring-fields]');
  if (!(toggle instanceof HTMLInputElement) || !(fields instanceof HTMLElement)) return;
  const sync = () => {
    fields.hidden = !toggle.checked;
  };
  toggle.addEventListener('change', sync);
  sync();
}

/**
 * Budget items: sections reorderable with drag&drop. The numbers are a CSS counter, so they update
 * themselves; the new order is saved by the autosave already present in the grid.
 */
function initBudgetSectionSort() {
  const grid = document.querySelector('.budget-grid');
  if (!grid) return;
  const form = grid.closest('form');
  let dragged = null;

  const clearMarks = () => {
    grid.querySelectorAll('[data-budget-section]').forEach((section) => {
      section.classList.remove('is-dragging', 'is-drop-target');
    });
  };

  const bind = (section) => {
    if (section.dataset.sortBound === '1') return;
    section.dataset.sortBound = '1';
    section.addEventListener('dragstart', (event) => {
      dragged = section;
      section.classList.add('is-dragging');
      if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        try {
          event.dataTransfer.setData('text/plain', section.getAttribute('data-section-key') || '');
        } catch (err) {
          // some browsers only require the effect
        }
      }
    });
    section.addEventListener('dragend', () => {
      const moved = dragged !== null;
      dragged = null;
      clearMarks();
      if (moved && form instanceof HTMLFormElement) {
        form.dispatchEvent(new Event('input', { bubbles: true }));
      }
    });
    section.addEventListener('dragover', (event) => {
      if (!dragged || dragged === section) return;
      event.preventDefault();
      if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
      const rect = section.getBoundingClientRect();
      const after = event.clientY > rect.top + rect.height / 2;
      const reference = after ? section.nextElementSibling : section;
      section.classList.add('is-drop-target');
      if (dragged.parentElement === grid && reference !== dragged) {
        grid.insertBefore(dragged, reference);
      }
    });
    section.addEventListener('dragleave', () => section.classList.remove('is-drop-target'));
  };

  grid.querySelectorAll('[data-budget-section]').forEach(bind);
  // New sections added from the grid.
  new MutationObserver((records) => {
    records.forEach((record) => {
      record.addedNodes.forEach((node) => {
        if (node instanceof Element) {
          if (node.matches('[data-budget-section]')) bind(node);
          node.querySelectorAll('[data-budget-section]').forEach(bind);
        }
      });
    });
  }).observe(grid, { childList: true });
}

/**
 * Pencil next to the type: rename the shared category and update the dropdowns.
 */
function initBudgetCategoryRename() {
  const grid = document.querySelector('[data-budget-grid]');
  const url = grid?.getAttribute('data-category-rename-url') || '';
  if (!grid || url === '') return;
  const promptLabel = grid.getAttribute('data-msg-category-rename') || 'Name';
  const genericError = grid.getAttribute('data-msg-generic-error') || '';

  document.addEventListener('click', async (event) => {
    const button = event.target instanceof Element ? event.target.closest('[data-budget-category-rename]') : null;
    if (!button) return;
    event.preventDefault();
    event.stopPropagation();
    const slug = button.getAttribute('data-budget-category-rename') || '';
    if (slug === '') return;
    const row = button.closest('[data-budget-row]');
    const select = row ? row.querySelector('select[name="item_category[]"]') : null;
    const current = select && select.selectedIndex >= 0 ? String(select.options[select.selectedIndex].textContent || '').trim() : slug;
    const answer = window.prompt(promptLabel, current);
    if (answer === null) return;
    const label = answer.trim();
    if (label === '' || label === current) return;
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body: new URLSearchParams({ slug, label, _token: token }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        const errorText = String(data.error || genericError);
        if (typeof appConfirm === 'function') {
          await appConfirm(errorText, { alert: true, confirmLabel: 'OK' });
        } else {
          window.alert(errorText);
        }
        return;
      }
      document.querySelectorAll(`option[value="${slug}"]`).forEach((option) => {
        option.textContent = String(data.label || label);
      });
    } catch (err) {
      if (typeof appConfirm === 'function') {
        await appConfirm(genericError, { alert: true, confirmLabel: 'OK' });
      } else {
        window.alert(genericError);
      }
    }
  });
}

/**
 * Similar movements: when you classify a movement (type, Model D item, cost center) the system
 * searches for other movements with similar description and same sign, and proposes to apply the
 * same changes with a summary.
 */
function initTreasurySimilar() {
  const form = document.querySelector('form[data-treasury-form]');
  if (!form) return;
  const panel = form.querySelector('[data-similar-panel]');
  const url = form.getAttribute('data-similar-url') || '';
  const applyUrl = form.getAttribute('data-similar-apply-url') || '';
  if (!(panel instanceof HTMLElement) || url === '' || applyUrl === '') return;

  const description = form.querySelector('[name="description"]');
  const beneficiary = form.querySelector('[name="beneficiary"]');
  const memberIdField = form.querySelector('[name="member_id"]');
  const category = form.querySelector('[name="category"]');
  const runts = form.querySelector('[name="runts_line"]');
  const budgetItem = form.querySelector('[name="budget_item_id"]');
  const excludeInput = form.querySelector('[name="record_id"]');
  const token = form.querySelector('input[name="_token"]')?.value || '';
  const messages = {
    title: form.getAttribute('data-msg-similar-title') || ':count',
    hint: form.getAttribute('data-msg-similar-hint') || '',
    changes: form.getAttribute('data-msg-similar-changes') || '',
    apply: form.getAttribute('data-msg-similar-apply') || '',
    dismiss: form.getAttribute('data-msg-similar-dismiss') || '',
    done: form.getAttribute('data-msg-similar-done') || ':count',
    skipped: form.getAttribute('data-msg-similar-skipped') || ':count',
  };

  let timer = null;
  let lastPayload = null;
  let busy = false;

  const direction = () => {
    const checked = form.querySelector('[data-treasury-direction]:checked');
    return checked instanceof HTMLInputElement ? checked.value : '';
  };

  const payload = () => ({
    direction: direction(),
    description: description instanceof HTMLTextAreaElement ? description.value : '',
    beneficiary: beneficiary instanceof HTMLInputElement ? beneficiary.value : '',
    member_id: memberIdField instanceof HTMLSelectElement || memberIdField instanceof HTMLInputElement
      ? memberIdField.value
      : '',
    category: category instanceof HTMLSelectElement ? category.value : '',
    runts_line: runts instanceof HTMLSelectElement ? runts.value : '',
    budget_item_id: budgetItem instanceof HTMLSelectElement ? budgetItem.value : '',
    exclude_id: excludeInput instanceof HTMLInputElement ? excludeInput.value : '',
  });

  const hasClassification = (data) =>
    (data.category !== '' && data.category !== '__new__') || data.runts_line !== '' || data.budget_item_id !== '';

  // Fields that have actually been modified compared to the open record: those already completed and not
  // touched must not filter similar movements (otherwise "Membership fee collection" finds nothing).
  const original = {
    category: form.getAttribute('data-original-category') || '',
    runts_line: form.getAttribute('data-original-runts-line') || '',
    budget_item_id: form.getAttribute('data-original-budget-item') || '0',
  };
  const appliedFields = (data) => {
    const fields = [];
    if (data.category !== '' && data.category !== '__new__' && data.category !== original.category) fields.push('category');
    if (data.runts_line !== '' && data.runts_line !== original.runts_line) fields.push('runts_line');
    if (data.budget_item_id !== '' && Number(data.budget_item_id) > 0 && data.budget_item_id !== original.budget_item_id) {
      fields.push('budget_item_id');
    }
    return fields;
  };

  const hide = () => {
    panel.hidden = true;
    panel.textContent = '';
  };

  const refresh = async () => {
    const data = payload();
    // If you have not changed anything, the current classification of the record is still propagated towards
    // similar ones that have the same "automatic" values ​​or empty fields.
    let applying = appliedFields(data);
    if (applying.length === 0) {
      if (data.category !== '' && data.category !== '__new__') applying.push('category');
      if (data.runts_line !== '') applying.push('runts_line');
      if (Number(data.budget_item_id) > 0) applying.push('budget_item_id');
    }
    if (applying.length === 0 || data.description.trim().length < 3) {
      hide();
      return;
    }
    lastPayload = data;
    try {
      const body = new URLSearchParams({ ...data, _token: token });
      body.set('original_category', original.category);
      body.set('original_runts_line', original.runts_line);
      body.set('original_budget_item_id', original.budget_item_id);
      applying.forEach((field) => body.append('applying[]', field));
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body,
      });
      if (!res.ok) return;
      render(await res.json());
    } catch (err) {
      // network unavailable: no proposal
    }
  };

  const queue = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(refresh, 700);
  };

  [category, runts, budgetItem].forEach((el) => {
    if (el) el.addEventListener('change', queue);
  });
  if (description) description.addEventListener('input', queue);
  form.querySelectorAll('[data-treasury-direction]').forEach((el) => el.addEventListener('change', queue));
  // After saving, the form opens with ?similar=1: it immediately shows the proposal.
  if (new URLSearchParams(window.location.search).has('similar')) {
    window.setTimeout(() => { void refresh(); }, 250);
  }

  function render(data) {
    if (!data || !Array.isArray(data.matches) || data.matches.length === 0 || !Array.isArray(data.changes) || data.changes.length === 0) {
      hide();
      return;
    }
    panel.textContent = '';
    panel.hidden = false;

    const title = document.createElement('strong');
    title.className = 'tmf-similar-title';
    title.textContent = String(messages.title).replace(':count', String(data.total));
    panel.appendChild(title);

    if (messages.hint !== '') {
      const hint = document.createElement('p');
      hint.className = 'tmf-similar-hint';
      hint.textContent = messages.hint;
      panel.appendChild(hint);
    }

    const list = document.createElement('ul');
    list.className = 'tmf-similar-list';
    data.matches.forEach((match) => {
      const item = document.createElement('li');
      const when = document.createElement('span');
      when.className = 'tmf-similar-date';
      when.textContent = String(match.date_formatted || match.date || '');
      const text = document.createElement('span');
      text.className = 'tmf-similar-text';
      text.textContent = String(match.description || '');
      const amount = document.createElement('span');
      amount.className = 'tmf-similar-amount';
      amount.textContent = String(match.amount_formatted || '');
      item.append(when, text, amount);
      list.appendChild(item);
    });
    panel.appendChild(list);

    if (Number(data.skipped) > 0) {
      const skipped = document.createElement('p');
      skipped.className = 'tmf-similar-skipped';
      skipped.textContent = String(messages.skipped).replace(':count', String(data.skipped));
      panel.appendChild(skipped);
    }

    const summary = document.createElement('p');
    summary.className = 'tmf-similar-changes';
    summary.textContent = messages.changes + ': ' + data.changes
      .map((change) => `${change.label}: ${change.value}`)
      .join(' · ');
    panel.appendChild(summary);

    const actions = document.createElement('div');
    actions.className = 'tmf-similar-actions';
    const apply = document.createElement('button');
    apply.type = 'button';
    apply.className = 'btn btn-sm';
    apply.textContent = messages.apply.replace(':count', String(data.total));
    const dismiss = document.createElement('button');
    dismiss.type = 'button';
    dismiss.className = 'btn btn-ghost btn-sm';
    dismiss.textContent = messages.dismiss;
    dismiss.addEventListener('click', hide);
    apply.addEventListener('click', async () => {
      if (busy) return;
      busy = true;
      apply.disabled = true;
      const current = lastPayload || payload();
      const body = new URLSearchParams({
        _token: token,
        category: current.category === '__new__' ? '' : current.category,
        runts_line: current.runts_line,
        budget_item_id: current.budget_item_id,
      });
      (data.ids || []).forEach((id) => body.append('ids[]', String(id)));
      try {
        const res = await fetch(applyUrl, {
          method: 'POST',
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          body,
        });
        const result = await res.json().catch(() => ({}));
        if (!res.ok || !result.ok) {
          apply.disabled = false;
          return;
        }
        panel.textContent = '';
        const done = document.createElement('p');
        done.className = 'tmf-similar-done';
        done.textContent = String(messages.done).replace(':count', String(result.updated || 0));
        panel.appendChild(done);
      } catch (err) {
        apply.disabled = false;
      } finally {
        busy = false;
      }
    });
    actions.append(apply, dismiss);
    panel.appendChild(actions);
  }
}

/**
 * Statement excerpt on the movement edit form: open in a zoomable dialog (same UX as the
 * bank-statement verify screen). Ctrl/⌘ + wheel also zooms.
 */
function initTreasuryStatementCropZoom() {
  const cropDialog = document.querySelector('[data-treasury-crop-dialog]');
  if (!(cropDialog instanceof HTMLElement)) return;
  const cropImage = cropDialog.querySelector('[data-treasury-crop-image]');
  const cropBody = cropDialog.querySelector('[data-treasury-crop-body]');
  // The same dialog shows statement excerpts and product photos: the button may name the picture.
  const cropTitle = cropDialog.querySelector('strong');
  const cropDefaultTitle = cropTitle ? cropTitle.textContent : '';
  let cropZoom = 1;
  const applyCropZoom = (value) => {
    cropZoom = Math.min(8, Math.max(1, Math.round(value * 10) / 10));
    if (!(cropImage instanceof HTMLImageElement)) return;
    // At 100% the picture is sized by CSS (fits the box in both directions, no scrollbars); above
    // that it takes its zoomed pixel size and the body scrolls so the detail can be panned.
    if (cropZoom <= 1) {
      cropImage.style.removeProperty('width');
      cropImage.style.removeProperty('height');
      cropDialog.classList.remove('is-zoomed');
      return;
    }
    cropDialog.classList.add('is-zoomed');
    const naturalWidth = cropImage.naturalWidth || 0;
    if (naturalWidth > 0) {
      cropImage.style.width = Math.round(naturalWidth * cropZoom) + 'px';
      cropImage.style.height = 'auto';
    } else {
      cropImage.style.width = (cropZoom * 100) + '%';
    }
  };
  const closeCrop = () => {
    if (cropDialog instanceof HTMLDialogElement && typeof cropDialog.close === 'function') {
      cropDialog.close();
    } else {
      cropDialog.removeAttribute('open');
    }
    if (cropImage instanceof HTMLImageElement) cropImage.removeAttribute('src');
  };
  document.querySelectorAll('[data-treasury-crop-open]').forEach((button) => {
    button.addEventListener('click', () => {
      if (!(cropImage instanceof HTMLImageElement)) return;
      // Same guard as BSI verify: the empty dialog <img> is hidden by the broken-image helper
      // until we set src — re-enable it before loading the excerpt.
      cropImage.hidden = false;
      cropImage.classList.remove('is-broken');
      cropImage.src = button.getAttribute('data-src') || '';
      if (cropTitle) {
        cropTitle.textContent = button.getAttribute('data-treasury-crop-title') || cropDefaultTitle;
      }
      applyCropZoom(1);
      if (cropDialog instanceof HTMLDialogElement && typeof cropDialog.showModal === 'function') {
        cropDialog.showModal();
      } else {
        cropDialog.setAttribute('open', 'open');
      }
    });
  });
  cropDialog.querySelector('[data-treasury-crop-zoom-in]')?.addEventListener('click', () => applyCropZoom(cropZoom + 0.5));
  cropDialog.querySelector('[data-treasury-crop-zoom-out]')?.addEventListener('click', () => applyCropZoom(cropZoom - 0.5));
  cropDialog.querySelector('[data-treasury-crop-reset]')?.addEventListener('click', () => applyCropZoom(1));
  cropDialog.querySelector('[data-treasury-crop-close]')?.addEventListener('click', closeCrop);
  cropDialog.addEventListener('click', (event) => {
    if (event.target === cropDialog) closeCrop();
  });
  cropDialog.addEventListener('close', () => {
    if (cropImage instanceof HTMLImageElement) cropImage.removeAttribute('src');
  });
  cropBody?.addEventListener('wheel', (event) => {
    if (!event.ctrlKey && !event.metaKey) return;
    event.preventDefault();
    applyCropZoom(cropZoom + (event.deltaY < 0 ? 0.25 : -0.25));
  }, { passive: false });
}

/**
 * Document preview popup (`partials/doc_preview_dialog`): every element marked
 * `data-doc-preview-url` opens the file here instead of a new tab — pictures in a zoomable frame
 * (buttons and Ctrl/⌘ + wheel, like the statement excerpt), PDFs in the browser viewer. The click
 * is delegated: the treasury attachment row builds its trigger when a file is chosen.
 */
function initDocumentPreviewDialog() {
  const dialog = document.querySelector('[data-doc-preview-dialog]');
  if (!(dialog instanceof HTMLElement)) return;
  const image = dialog.querySelector('[data-doc-preview-image]');
  const frame = dialog.querySelector('[data-doc-preview-frame]');
  const body = dialog.querySelector('[data-doc-preview-body]');
  const titleEl = dialog.querySelector('[data-doc-preview-title]');
  const newTab = dialog.querySelector('[data-doc-preview-newtab]');
  const zoomIn = dialog.querySelector('[data-doc-preview-zoom-in]');
  const zoomOut = dialog.querySelector('[data-doc-preview-zoom-out]');
  const zoomReset = dialog.querySelector('[data-doc-preview-zoom-reset]');
  const defaultTitle = titleEl ? String(titleEl.textContent || '').trim() : '';
  const msgTitle = dialog.getAttribute('data-msg-title') || defaultTitle;
  const msgPdf = dialog.getAttribute('data-msg-pdf') || defaultTitle;
  let lastFocus = null;
  let zoom = 1;

  const applyZoom = (value) => {
    zoom = Math.min(8, Math.max(1, Math.round(value * 10) / 10));
    if (!(image instanceof HTMLImageElement)) return;
    // At 100% the picture is sized by CSS (fits the box in both directions, no scrollbars); above
    // that it takes its zoomed pixel size and the body scrolls so the detail can be panned.
    if (zoom <= 1) {
      image.style.removeProperty('width');
      image.style.removeProperty('height');
      dialog.classList.remove('is-zoomed');
      return;
    }
    dialog.classList.add('is-zoomed');
    const naturalWidth = image.naturalWidth || 0;
    if (naturalWidth > 0) {
      image.style.width = Math.round(naturalWidth * zoom) + 'px';
      image.style.height = 'auto';
    } else {
      image.style.width = (zoom * 100) + '%';
    }
  };

  const showZoomTools = (visible) => {
    dialog.classList.toggle('is-image', visible);
    [zoomIn, zoomOut, zoomReset].forEach((button) => {
      if (button instanceof HTMLElement) button.hidden = !visible;
    });
  };

  const closePreview = () => {
    if (dialog instanceof HTMLDialogElement && typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog.removeAttribute('open');
    }
    dialog.classList.remove('is-zoomed', 'is-image');
    if (lastFocus instanceof HTMLElement) lastFocus.focus();
    lastFocus = null;
  };

  const openPreview = (url, title, kind) => {
    const isImage = kind === 'image'
      || (kind === '' && /\.(?:jpe?g|png|webp|gif)(?:[?#]|$)/i.test(url));
    if (titleEl) titleEl.textContent = title !== '' ? title : msgTitle;
    if (newTab instanceof HTMLAnchorElement) {
      newTab.href = url;
      newTab.textContent = isImage ? String(title || msgTitle) : msgPdf;
      newTab.hidden = false;
    }
    if (isImage) {
      if (frame instanceof HTMLIFrameElement) {
        frame.hidden = true;
        frame.removeAttribute('src');
      }
      if (image instanceof HTMLImageElement) {
        image.hidden = false;
        image.classList.remove('is-broken');
        image.src = url;
      }
      applyZoom(1);
      showZoomTools(true);
    } else {
      if (image instanceof HTMLImageElement) {
        image.hidden = true;
        image.removeAttribute('src');
      }
      if (frame instanceof HTMLIFrameElement) {
        frame.hidden = false;
        frame.src = url;
      }
      showZoomTools(false);
    }
    if (dialog instanceof HTMLDialogElement && typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', 'open');
    }
    dialog.querySelector('[data-doc-preview-close]')?.focus();
  };

  // Delegated: clicking a document anywhere in the page (rows, thumbnails, generated triggers).
  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target.closest('[data-doc-preview-url]') : null;
    if (!target) return;
    // The operator asked for a new tab on purpose (middle click, Ctrl/⌘ click…): leave it alone.
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
    const url = target.getAttribute('data-doc-preview-url') || '';
    if (url === '') return;
    event.preventDefault();
    lastFocus = document.activeElement;
    openPreview(
      url,
      target.getAttribute('data-doc-preview-title') || '',
      (target.getAttribute('data-doc-preview-kind') || '').toLowerCase()
    );
  });

  zoomIn?.addEventListener('click', () => applyZoom(zoom + 0.5));
  zoomOut?.addEventListener('click', () => applyZoom(zoom - 0.5));
  zoomReset?.addEventListener('click', () => applyZoom(1));
  dialog.querySelector('[data-doc-preview-close]')?.addEventListener('click', closePreview);
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) closePreview();
  });
  dialog.addEventListener('close', () => {
    if (image instanceof HTMLImageElement) {
      image.hidden = true;
      image.removeAttribute('src');
    }
    if (frame instanceof HTMLIFrameElement) {
      frame.hidden = true;
      frame.removeAttribute('src');
    }
    dialog.classList.remove('is-zoomed', 'is-image');
  });
  body?.addEventListener('wheel', (event) => {
    if (!event.ctrlKey && !event.metaKey) return;
    if (!dialog.classList.contains('is-image')) return;
    event.preventDefault();
    applyZoom(zoom + (event.deltaY < 0 ? 0.25 : -0.25));
  }, { passive: false });
}

/**
 * Classification fingerprint: while the essential data (direction + description/beneficiary) are
 * filled, every field shows the value typically used by similar movements. On an existing movement
 * a different value becomes a warning; the operator can apply the typical value (with confirmation)
 * or acknowledge that the current value is correct.
 */
function initTreasuryPatternHints() {
  const form = document.querySelector('form[data-treasury-form]');
  if (!(form instanceof HTMLElement)) return;
  const url = form.getAttribute('data-pattern-url') || '';
  const ackUrl = form.getAttribute('data-pattern-ack-url') || '';
  const isEdit = form.getAttribute('data-is-edit') === '1';
  const token = form.querySelector('input[name="_token"]')?.value || '';
  const fields = {
    payment_method: form.querySelector('[name="payment_method"]'),
    category: form.querySelector('[name="category"]'),
    runts_line: form.querySelector('[name="runts_line"]'),
    budget_item_id: form.querySelector('[name="budget_item_id"]'),
  };
  const slots = new Map();
  form.querySelectorAll('[data-tmf-pattern-field]').forEach((slot) => {
    if (slot instanceof HTMLElement) {
      slots.set(slot.getAttribute('data-tmf-pattern-field') || '', slot);
    }
  });
  if (url === '' || slots.size === 0) return;

  const description = form.querySelector('[name="description"]');
  const beneficiary = form.querySelector('[name="beneficiary"]');
  const amountInput = form.querySelector('[name="amount"]');
  const recordInput = form.querySelector('[name="record_id"]');
  const baseCurrency = form.getAttribute('data-base-currency') || 'EUR';
  const messages = {
    typical: form.getAttribute('data-msg-pattern-typical') || 'Typically: :value',
    samples: form.getAttribute('data-msg-pattern-samples') || ':count similar movements',
    apply: form.getAttribute('data-msg-pattern-apply') || 'Apply the typical value',
    ack: form.getAttribute('data-msg-pattern-ack') || 'I confirm the current values are correct',
    acknowledged: form.getAttribute('data-msg-pattern-acknowledged') || 'Current values confirmed.',
    confirm: form.getAttribute('data-msg-pattern-confirm') || 'Change from :from to :to for :amount?',
    warning: form.getAttribute('data-msg-pattern-warning') || 'Value differs from the typical one',
  };
  let profile = null;
  let timer = null;
  const lastValues = {};

  const direction = () => {
    const checked = form.querySelector('[data-treasury-direction]:checked');
    return checked instanceof HTMLInputElement ? checked.value : '';
  };
  const valueOf = (el) => {
    if (el instanceof HTMLSelectElement || el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) {
      return String(el.value || '');
    }
    return '';
  };
  const payload = () => ({
    _token: token,
    movement_id: valueOf(recordInput) || '0',
    direction: direction(),
    description: valueOf(description),
    beneficiary: valueOf(beneficiary),
    payment_method: valueOf(fields.payment_method),
    category: valueOf(fields.category),
    runts_line: valueOf(fields.runts_line),
    budget_item_id: valueOf(fields.budget_item_id),
    amount: valueOf(amountInput),
  });
  const amountLabel = () => {
    const value = Number(valueOf(amountInput).replace(',', '.')) || 0;
    try {
      return new Intl.NumberFormat(document.documentElement.lang || 'it', {
        style: 'currency',
        currency: baseCurrency,
      }).format(value);
    } catch (err) {
      return value.toFixed(2);
    }
  };
  const titleFor = (data) => {
    let title = String(messages.typical).replace(':value', data.typical_label || data.typical);
    if (Number(data.samples) > 0) {
      title += ' · ' + String(messages.samples).replace(':count', String(data.samples));
    }
    return title;
  };
  const confirmChange = async (from, to) => {
    const text = String(messages.confirm)
      .replace(':from', from || '—')
      .replace(':to', to || '—')
      .replace(':amount', amountLabel());
    if (typeof appConfirm === 'function') {
      return appConfirm(text);
    }
    return window.confirm(text);
  };
  const applyValue = async (field, data, ask) => {
    const el = fields[field];
    if (!el || !data || !data.typical) return;
    if (el instanceof HTMLSelectElement && !Array.from(el.options).some((option) => option.value === data.typical)) {
      return;
    }
    const from = data.current_label || valueOf(el) || '—';
    if (ask && !(await confirmChange(from, data.typical_label || data.typical))) return;
    el.value = data.typical;
    lastValues[field] = el.value;
    if (profile && profile.fields && profile.fields[field]) {
      profile.fields[field].current = data.typical;
      profile.fields[field].current_label = data.typical_label || data.typical;
      profile.fields[field].is_match = true;
      profile.fields[field].anomaly = false;
      renderSlot(field, profile.fields[field]);
    }
    queue();
  };

  const acknowledge = async (field, data) => {
    if (!data || !data.typical) return;
    const body = new URLSearchParams({
      _token: token,
      movement_id: valueOf(recordInput) || '0',
      field,
      current: data.current,
      typical: data.typical,
    });
    try {
      const res = await fetch(ackUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body,
      });
      const result = await res.json().catch(() => ({}));
      if (!res.ok || !result.ok) return;
      data.acknowledged = true;
      data.anomaly = false;
      renderSlot(field, data);
    } catch (err) {
      // network unavailable: the warning stays visible
    }
  };
  const iconSvg = (kind) => {
    if (kind === 'warning') {
      return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.8 3h15.6a2 2 0 0 0 1.8-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>';
    }
    if (kind === 'check') {
      return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m20 6-11 11-5-5"/></svg>';
    }
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3.5 20.5 14 10" stroke-width="2.4"/><path d="M18.5 3v3.5M16.75 4.75h3.5"/><path d="M21 10.5v2.5M19.75 11.75h2.5"/><path d="M9 3.5v2.5M7.75 4.75h2.5"/></svg>';
  };
  const makePatternButton = (kind, title, onClick) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'tmf-pattern-btn tmf-pattern-btn--' + kind;
    button.title = title;
    button.setAttribute('aria-label', title);
    button.innerHTML = iconSvg(kind);
    if (typeof onClick === 'function') {
      button.addEventListener('click', onClick);
    }
    return button;
  };
  const makePatternIcon = (kind, title) => {
    const icon = document.createElement('span');
    icon.className = 'tmf-pattern-btn tmf-pattern-btn--' + kind + ' is-static';
    icon.title = title;
    icon.setAttribute('aria-label', title);
    icon.innerHTML = iconSvg(kind);
    return icon;
  };
  const renderSlot = (field, data) => {
    const slot = slots.get(field);
    if (!slot) return;
    slot.textContent = '';
    if (!data || !data.typical) return;
    const title = titleFor(data);
    if (isEdit && data.anomaly) {
      const actions = document.createElement('span');
      actions.className = 'tmf-pattern-actions';
      actions.append(
        makePatternButton('warning', title + ' · ' + messages.warning, () => applyValue(field, data, true)),
        makePatternButton('check', messages.ack, () => acknowledge(field, data))
      );
      slot.append(actions);
      return;
    }
    if (isEdit) {
      if (data.acknowledged || data.is_match) {
        slot.append(makePatternIcon('check', data.acknowledged ? title + ' · ' + messages.acknowledged : title));
        return;
      }
      // Too few examples for a reliable anomaly: keep the suggestion visible without an alert.
      slot.append(makePatternButton('wand', title, () => applyValue(field, data, true)));
      return;
    }
    slot.append(makePatternButton('wand', title, () => applyValue(field, data, false)));
  };
  const render = (data) => {
    profile = data && typeof data === 'object' ? data : null;
    const values = profile && profile.fields && typeof profile.fields === 'object' ? profile.fields : {};
    Object.keys(fields).forEach((field) => {
      renderSlot(field, values[field] || null);
      if (values[field]) {
        lastValues[field] = valueOf(fields[field]);
      }
    });
  };
  let inFlight = false;
  const refresh = async () => {
    if (inFlight) return;
    const data = payload();
    if (!['income', 'expense'].includes(data.direction)
      || (data.description.trim().length < 3 && data.beneficiary.trim().length < 3)) {
      render(null);
      return;
    }
    inFlight = true;
    try {
      const body = new URLSearchParams(data);
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-Requested-With': 'XMLHttpRequest',
        },
        body,
      });
      if (!res.ok) return;
      const result = await res.json().catch(() => null);
      if (result && result.ok) render(result);
    } catch (err) {
      // network unavailable: no suggestion
    } finally {
      inFlight = false;
    }
  };
  const queue = () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(refresh, 650);
  };

  [description, beneficiary].forEach((el) => {
    if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) {
      el.addEventListener('input', queue);
    }
  });
  form.querySelectorAll('[data-treasury-direction]').forEach((el) => {
    el.addEventListener('change', queue);
  });
  Object.entries(fields).forEach(([field, el]) => {
    if (!el) return;
    el.addEventListener('focus', () => {
      lastValues[field] = valueOf(el);
    });
    el.addEventListener('change', () => {
      // A manual edit is already the operator's decision: the "change from … to …" confirmation
      // belongs only to the suggestion buttons (the alert/wand icons), which replace the value
      // on the operator's behalf. Asking here made every hand edit need an extra click.
      lastValues[field] = valueOf(el);
      queue();
    });
  });

  try {
    const initial = JSON.parse(form.getAttribute('data-pattern-profile') || '{}');
    render(initial);
  } catch (err) {
    render(null);
  }

  // The suggestions come from the whole cash book: they must never stay frozen on the
  // snapshot embedded in the page. Refresh right away, when the tab is shown again (another
  // operator, an import or a bulk edit may have changed the typical values) and while the
  // form stays open. `refresh()` ignores the short "no description" case by itself.
  const refreshIfVisible = () => {
    if (document.visibilityState === 'visible') refresh();
  };
  document.addEventListener('visibilitychange', refreshIfVisible);
  window.addEventListener('focus', refreshIfVisible);
  window.addEventListener('pageshow', (event) => {
    // Restored from the back/forward cache: the embedded profile can be older than the data.
    if (event.persisted) refresh();
  });
  window.setInterval(refreshIfVisible, 60000);
  window.setTimeout(refresh, 250);
  if (isEdit && (!profile || !profile.fields || Object.keys(profile.fields).length === 0)) {
    window.setTimeout(refresh, 200);
  }
}

/**
 * Model D help wizard: at most two questions (area → line) and the chosen line is written straight
 * on the movement form. The form already knows the sign, so it is never asked again; the dialog
 * markup already carries every translated option and this only moves between the steps.
 */
function initTreasuryRuntsWizard() {
  const form = document.querySelector('form[data-treasury-form]');
  const dialog = document.querySelector('[data-runts-wizard]');
  if (!(form instanceof HTMLFormElement) || !(dialog instanceof HTMLDialogElement)) return;
  const select = form.querySelector('select[name="runts_line"]');
  if (!(select instanceof HTMLSelectElement) || dialog.dataset.wizardBound === '1') return;
  dialog.dataset.wizardBound = '1';

  const steps = [...dialog.querySelectorAll('[data-runts-step]')];
  const dots = [...dialog.querySelectorAll('[data-runts-step-dot]')];
  const stepLabel = dialog.querySelector('[data-runts-step-label]');
  const signText = dialog.querySelector('[data-runts-sign-text]');
  const backBtn = dialog.querySelector('[data-runts-wizard-back]');
  const stepTemplate = dialog.getAttribute('data-msg-step') || 'Step :current / :total';
  const signIncome = dialog.getAttribute('data-msg-sign-income') || '';
  const signExpense = dialog.getAttribute('data-msg-sign-expense') || '';
  const order = ['area', 'item'];
  let step = 'area';
  let direction = 'income';
  let area = 'A';

  const setStep = (next) => {
    step = order.includes(next) ? next : 'area';
    steps.forEach((section) => {
      section.hidden = section.getAttribute('data-runts-step') !== step;
    });
    const index = order.indexOf(step);
    dots.forEach((dot, dotIndex) => {
      dot.classList.toggle('is-active', dotIndex === index);
      dot.classList.toggle('is-done', dotIndex < index);
    });
    if (stepLabel) {
      stepLabel.textContent = stepTemplate
        .replace(':current', String(index + 1))
        .replace(':total', String(order.length));
    }
    if (backBtn instanceof HTMLButtonElement) {
      backBtn.hidden = step === 'area';
    }
    const panel = dialog.querySelector(`[data-runts-step="${step}"]`);
    panel?.querySelector('button[data-runts-choice]')?.focus?.();
  };

  // Only the blocks of the chosen sign stay in play (the same line letters exist on both sides).
  const syncDirectionBlocks = () => {
    dialog.querySelectorAll('[data-runts-items]').forEach((block) => {
      block.hidden = block.getAttribute('data-runts-items') !== direction;
    });
  };

  const applyLine = (line) => {
    if (line === '') return;
    select.value = line;
    select.dispatchEvent(new Event('change', { bubbles: true }));
    select.classList.remove('is-runts-applied');
    void select.offsetWidth;
    select.classList.add('is-runts-applied');
    window.setTimeout(() => select.classList.remove('is-runts-applied'), 1400);
    dialog.close();
  };

  const pickArea = (nextArea) => {
    area = ['A', 'B', 'C', 'D', 'E', 'INV'].includes(nextArea) ? nextArea : 'A';
    syncDirectionBlocks();
    dialog.querySelectorAll('[data-runts-group]').forEach((group) => {
      group.hidden = group.getAttribute('data-runts-group') !== area;
    });
    const areaButton = dialog.querySelector(`[data-runts-step="area"] [data-runts-area="${area}"]`);
    const areaLabel = areaButton?.querySelector('.runts-wizard-option-label')?.textContent?.trim() || '';
    dialog.querySelectorAll('[data-runts-area-label]').forEach((el) => {
      el.textContent = areaLabel;
    });
    // Areas with a single line (B and E on the income side) need no second question.
    const group = dialog.querySelector(`[data-runts-items="${direction}"] [data-runts-group="${area}"]`);
    const lines = group ? [...group.querySelectorAll('[data-runts-line]')] : [];
    if (lines.length === 1) {
      applyLine(lines[0].getAttribute('data-runts-line') || '');
      return;
    }
    setStep('item');
  };

  const open = () => {
    const checked = form.querySelector('[data-treasury-direction]:checked');
    const sign = checked instanceof HTMLInputElement ? checked.value : 'income';
    // Internal transfers have no Model D line: the whole field is hidden for them anyway.
    if (sign === 'transfer') return;
    direction = sign === 'expense' ? 'expense' : 'income';
    if (signText) {
      signText.textContent = direction === 'expense' ? signExpense : signIncome;
    }
    dialog.querySelectorAll('[data-runts-items],[data-runts-group]').forEach((block) => {
      block.hidden = true;
    });
    dialog.querySelectorAll('[data-runts-area-label]').forEach((el) => {
      el.textContent = '';
    });
    syncDirectionBlocks();
    setStep('area');
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', 'open');
    }
  };

  dialog.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) return;
    if (target.closest('[data-runts-wizard-close]')) {
      dialog.close();
      return;
    }
    const choice = target.closest('[data-runts-choice]');
    if (!(choice instanceof HTMLButtonElement)) return;
    if (choice.hasAttribute('data-runts-area')) {
      pickArea(choice.getAttribute('data-runts-area') || 'A');
      return;
    }
    const line = choice.getAttribute('data-runts-line') || '';
    if (line !== '') applyLine(line);
  });

  backBtn?.addEventListener('click', () => {
    if (step === 'item') setStep('area');
  });

  form.querySelectorAll('[data-runts-wizard-open]').forEach((btn) => {
    btn.addEventListener('click', (event) => {
      event.preventDefault();
      open();
    });
  });
}

/**
 * Advanced first note filters: pop-up panel behind the “Filters” button.
 */
function initTreasuryAdvancedFilters() {
  const form = document.querySelector('form[data-treasury-filter]');
  if (!form) return;
  const toggle = form.querySelector('[data-treasury-advanced-toggle]');
  const panel = form.querySelector('[data-treasury-advanced]');
  if (!(toggle instanceof HTMLButtonElement) || !(panel instanceof HTMLElement)) return;
  const sync = () => {
    const open = !panel.hidden;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    panel.classList.toggle('is-open', open);
  };
  toggle.addEventListener('click', () => {
    panel.hidden = !panel.hidden;
    sync();
  });
  sync();

  const beneficiary = form.querySelector('[data-treasury-beneficiary-filter]');
  const noCounterparty = form.querySelector('[data-treasury-no-counterparty-filter]');
  if (beneficiary instanceof HTMLInputElement && noCounterparty instanceof HTMLInputElement) {
    beneficiary.addEventListener('input', () => {
      if (beneficiary.value.trim() !== '' && noCounterparty.checked) {
        noCounterparty.checked = false;
      }
    });
    noCounterparty.addEventListener('change', () => {
      if (noCounterparty.checked) {
        beneficiary.value = '';
      }
    });
  }
}

/**
 * Full-page “please wait” lock: stops double-clicks on slow operations (large ledgers,
 * saves, deletes) without requiring every screen to opt in.
 *
 * Never covers screens that already show their own progress UI (imports, ritagli,
 * in-app updates, bank-statement analysis). Opt out with data-no-busy / data-own-progress.
 */
const OWN_PROGRESS_SELECTOR = [
  '.update-overlay:not([hidden])',
  '[data-import-progress]:not([hidden])',
  '[data-bsi-busy]:not([hidden])',
  '[data-bsi-bulk-overlay]:not([hidden])',
].join(', ');

const OWN_PROGRESS_FORM_SELECTOR = [
  '[data-no-busy]',
  '[data-own-progress]',
  '[data-import-commit]',
  '[data-update-form]',
  '[data-bsi-analyze-form]',
  '[data-addons-json]',
  '[data-import-file-field]',
].join(', ');

function pageHasOwnProgress() {
  return document.documentElement.classList.contains('is-importing')
    || document.documentElement.classList.contains('is-busy')
    || !!document.querySelector(OWN_PROGRESS_SELECTOR);
}

function formHasOwnProgress(form) {
  if (!(form instanceof HTMLFormElement)) return false;
  if (form.matches(OWN_PROGRESS_FORM_SELECTOR)) return true;
  if (form.querySelector('[data-bsi-busy], [data-import-progress], [data-bsi-bulk-overlay], [data-import-status]')) {
    return true;
  }
  return false;
}

function linkHasOwnProgress(el) {
  if (!(el instanceof Element)) return false;
  if (el.hasAttribute('data-no-busy') || el.dataset.noBusy === '1' || el.hasAttribute('data-own-progress')) {
    return true;
  }
  if (el.closest('[data-no-busy], [data-own-progress]')) return true;
  if (el.hasAttribute('data-repair-excerpts')) return true;
  const form = el.closest('form');
  return formHasOwnProgress(form);
}

/** Same-origin link that leaves the current page (menu, sections, lists, filters). */
function isAppPageNavigation(anchor) {
  if (!(anchor instanceof HTMLAnchorElement)) return false;
  if (linkHasOwnProgress(anchor)) return false;
  const raw = (anchor.getAttribute('href') || '').trim();
  if (raw === '' || raw === '#' || raw.startsWith('#')) return false;
  if (/^(javascript:|mailto:|tel:)/i.test(raw)) return false;
  if (anchor.hasAttribute('download')) return false;
  if (anchor.target && anchor.target !== '_self') return false;
  // Confirm links navigate only after the dialog.
  if (anchor.hasAttribute('data-confirm') && anchor.dataset.confirmed !== '1') return false;

  let url;
  try {
    url = new URL(anchor.href, window.location.href);
  } catch (err) {
    return false;
  }
  if (url.origin !== window.location.origin) return false;
  // A file download keeps the current page open: there is no section change to announce
  // (otherwise “Cambio sezione / Sto aprendo «Scarica file»…” stays until the 30s safety cap).
  if (url.searchParams.get('download') === '1' || /\/download\/?$/.test(url.pathname)) return false;

  const here = window.location;
  const samePath = url.pathname === here.pathname && url.search === here.search;
  // In-page hash jump (tabs / anchors): keep the current view, no wait card.
  if (samePath && url.hash !== '' && url.hash !== here.hash) return false;
  // Already on this exact URL (active menu item).
  if (samePath && url.hash === here.hash) return false;

  return true;
}

/** Safety cap: never leave the generic wait card stuck forever. */
const APP_BUSY_MAX_MS = 30000;
/**
 * “Cambio sezione / Sto aprendo «…»” is only an announcement of a navigation that is about to
 * replace the page: if the click did not actually navigate (a dialog opened, a handler cancelled
 * it late, a slow request) it must never stay on screen. Five seconds, then the old page is usable
 * again — the operator can simply click once more.
 */
const APP_BUSY_OPEN_MAX_MS = 5000;
let appBusyHideTimer = 0;

function clearAppBusyHideTimer() {
  if (appBusyHideTimer) {
    window.clearTimeout(appBusyHideTimer);
    appBusyHideTimer = 0;
  }
}

function unlockBusyForms() {
  document.querySelectorAll('form[data-busy-submitted="1"]').forEach((form) => {
    delete form.dataset.busySubmitted;
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
      btn.disabled = false;
    });
  });
}

function busyMessageCatalog() {
  if (busyMessageCatalog._cache) return busyMessageCatalog._cache;
  try {
    busyMessageCatalog._cache = JSON.parse(
      document.querySelector('meta[name="busy-messages"]')?.content || '{}'
    ) || {};
  } catch (err) {
    busyMessageCatalog._cache = {};
  }
  return busyMessageCatalog._cache;
}

/**
 * Label compared ignoring case, quotes/arrows and repeated spaces. The “generic navigation”
 * labels (back, close, cancel, pager) arrive localised from the layout meta, so the comparison
 * stays language-neutral.
 */
function normalizeBusyLabel(value) {
  return String(value || '')
    .toLowerCase()
    .replace(/[«»‹›←→\u2190-\u21ff]/g, ' ')
    .replace(/[.,;:!?]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

function resolveBusyCopy(source) {
  const msgs = busyMessageCatalog();
  const fallback = {
    title: msgs.default_title
      || document.querySelector('meta[name="busy-wait-title"]')?.content
      || 'Operazione in corso',
    text: msgs.default_text
      || document.querySelector('meta[name="busy-wait-text"]')?.content
      || 'Attendere prego…',
  };

  if (source instanceof Element) {
    const titled = source.closest('[data-busy-title]');
    const texted = source.closest('[data-busy-text]');
    const customTitle = source.getAttribute('data-busy-title') || titled?.getAttribute('data-busy-title');
    const customText = source.getAttribute('data-busy-text') || texted?.getAttribute('data-busy-text');
    if (customTitle || customText) {
      // A link carrying its own copy is still an “opening …” announcement: keep the short cap so a
      // click that never navigates cannot leave the card on screen.
      const copy = {
        title: customTitle || fallback.title,
        text: customText || fallback.text,
      };
      if (source instanceof HTMLAnchorElement || source.closest('a[href]') !== null) {
        copy.maxMs = APP_BUSY_OPEN_MAX_MS;
      }
      return copy;
    }
  }

  if (source instanceof HTMLFormElement) {
    if (source.matches('[data-treasury-filter], [data-members-filter], [data-live-filter], [data-documents-filter], .filter-bar')) {
      return {
        title: msgs.filter_title || fallback.title,
        text: msgs.filter_text || fallback.text,
      };
    }
    const action = `${source.getAttribute('action') || ''} ${source.className || ''}`.toLowerCase();
    const method = String(source.method || 'get').toLowerCase();
    if (
      action.includes('delete')
      || source.hasAttribute('data-confirm-danger')
      || !!source.querySelector('input[name="_method"][value="DELETE"], input[name="_method"][value="delete"]')
    ) {
      return {
        title: msgs.delete_title || fallback.title,
        text: msgs.delete_text || fallback.text,
      };
    }
    if (action.includes('export')) {
      return {
        title: msgs.export_title || fallback.title,
        text: msgs.export_text || fallback.text,
      };
    }
    // Login / password forms are POST but must never say “Sto salvando…”.
    if (
      action.includes('/login')
      || action.includes('/password')
      || action.includes('/auth/')
      || /\blogin\b/.test(action)
    ) {
      return {
        title: msgs.login_title || msgs.default_title || fallback.title,
        text: msgs.login_text || msgs.default_text || fallback.text,
      };
    }
    if (method === 'post') {
      return {
        title: msgs.save_title || fallback.title,
        text: msgs.save_text || fallback.text,
      };
    }
    if (method === 'get') {
      return {
        title: msgs.search_title || msgs.filter_title || fallback.title,
        text: msgs.search_text || msgs.filter_text || fallback.text,
      };
    }
  }

  if (source instanceof HTMLAnchorElement) {
    const href = `${source.getAttribute('href') || ''} ${source.className || ''}`.toLowerCase();
    if (href.includes('export')) {
      return {
        title: msgs.export_title || fallback.title,
        text: msgs.export_text || fallback.text,
      };
    }
    const label = String(
      source.getAttribute('aria-label')
      || source.getAttribute('title')
      || source.textContent
      || ''
    ).replace(/\s+/g, ' ').trim();
    if (label !== '' && msgs.open_text) {
      // Generic navigation (back, close, cancel, pager, page numbers): quoting the label would
      // read “Sto aprendo «Indietro»…”. A plain “loading the page” line is enough.
      const plainLabel = normalizeBusyLabel(label);
      const genericLabels = Array.isArray(msgs.generic_labels)
        ? msgs.generic_labels.map(normalizeBusyLabel)
        : [];
      const rel = String(source.rel || '').toLowerCase();
      const isGenericNavigation = rel === 'prev' || rel === 'next'
        || genericLabels.includes(plainLabel)
        || /^[0-9]+$/.test(plainLabel);
      if (isGenericNavigation && msgs.open_text_plain) {
        return {
          title: msgs.open_title || fallback.title,
          text: String(msgs.open_text_plain),
          maxMs: APP_BUSY_OPEN_MAX_MS,
        };
      }
      const short = label.length > 42 ? `${label.slice(0, 39)}…` : label;
      return {
        title: msgs.open_title || fallback.title,
        text: String(msgs.open_text).replace(':name', short),
        // “Sto aprendo…” announces a navigation: if it does not happen, the card goes away fast.
        maxMs: APP_BUSY_OPEN_MAX_MS,
      };
    }
  }

  return fallback;
}

function showAppBusyOverlay(messageOrOpts) {
  // Prefer dedicated progress UIs over the generic wait card.
  if (pageHasOwnProgress()) return;
  let root = document.getElementById('app-busy-overlay');
  let title = '';
  let text = '';
  let maxMs = APP_BUSY_MAX_MS;
  if (messageOrOpts && typeof messageOrOpts === 'object') {
    title = String(messageOrOpts.title || '');
    text = String(messageOrOpts.text || messageOrOpts.message || '');
    const customMax = Number(messageOrOpts.maxMs || 0);
    if (Number.isFinite(customMax) && customMax > 0) {
      maxMs = customMax;
    }
  } else if (typeof messageOrOpts === 'string' && messageOrOpts !== '') {
    text = messageOrOpts;
  }
  const fallback = resolveBusyCopy(null);
  title = title || fallback.title;
  text = text || fallback.text;
  if (!root) {
    root = document.createElement('div');
    root.id = 'app-busy-overlay';
    root.className = 'app-busy-overlay';
    root.setAttribute('role', 'alert');
    root.setAttribute('aria-live', 'assertive');
    root.innerHTML = '<div class="app-busy-card">'
      + '<div class="app-busy-spinner" aria-hidden="true"></div>'
      + '<p class="app-busy-title"></p>'
      + '<p class="app-busy-text"></p>'
      + '</div>';
    document.body.appendChild(root);
  }
  const titleEl = root.querySelector('.app-busy-title');
  const textEl = root.querySelector('.app-busy-text');
  if (titleEl) titleEl.textContent = title;
  if (textEl) textEl.textContent = text;
  root.hidden = false;
  document.documentElement.classList.add('is-app-busy');
  clearAppBusyHideTimer();
  appBusyHideTimer = window.setTimeout(() => {
    appBusyHideTimer = 0;
    hideAppBusyOverlay();
    unlockBusyForms();
  }, maxMs);
}

function hideAppBusyOverlay() {
  clearAppBusyHideTimer();
  const root = document.getElementById('app-busy-overlay');
  if (root) root.hidden = true;
  document.documentElement.classList.remove('is-app-busy');
}

/**
 * Login POST: replace the generic “Accesso / Sto entrando…” card with a proper
 * “Buongiorno Mario” + “Bentornato/a”, using the operator profile for the typed
 * email. The greeting strings are hidden [data-i18n] nodes in the login view, so
 * the language switch keeps translating them. Never blocks the login: if the
 * profile lookup fails or is slow, the form is submitted anyway.
 */
function initLoginBusyGreeting() {
  const form = document.querySelector('form[data-login-busy]');
  if (!form) return;
  const endpoint = String(form.dataset.loginGreetingUrl || '');
  const labels = form.querySelector('[data-login-greeting-labels]');
  const emailInput = form.querySelector('input[name="email"]');
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  if (!labels || !emailInput || endpoint === '' || csrf === '') return;

  const labelText = (selector) => {
    const el = labels.querySelector(selector);
    return el ? String(el.textContent || '').trim() : '';
  };

  const greetingLabel = () => {
    const hour = new Date().getHours();
    const slot = hour >= 5 && hour < 13 ? 'morning' : (hour >= 13 && hour < 18 ? 'afternoon' : 'evening');
    return labelText(`[data-login-greeting="${slot}"]`) || labelText('[data-login-greeting]');
  };

  const welcomeLabel = (gender) => {
    const code = String(gender || '').toUpperCase();
    const specific = code === 'M' || code === 'F' ? labelText(`[data-login-welcome="${code}"]`) : '';
    return specific || labelText('[data-login-welcome=""]') || labelText('[data-login-welcome]');
  };

  const copyFor = (profile) => {
    // The maintenance account gets a technical heading instead of “Buongiorno <nome>”.
    if (profile && profile.master) {
      return { title: profile.title, text: profile.text };
    }
    return {
      title: [greetingLabel(), String(profile?.first_name || '').trim()].filter(Boolean).join(' '),
      text: welcomeLabel(profile?.gender),
    };
  };

  const showGreeting = (profile) => {
    const copy = copyFor(profile);
    showAppBusyOverlay({ title: copy.title || undefined, text: copy.text || undefined });
  };

  const normalizeEmail = (value) => String(value || '').trim().toLowerCase();
  let cachedEmail = '';
  let cachedProfile = null;
  let pending = null;

  const loadProfile = (email) => {
    const normalized = normalizeEmail(email);
    if (normalized === '' || !normalized.includes('@')) return Promise.resolve(null);
    if (normalized === cachedEmail) return Promise.resolve(cachedProfile);
    if (pending && pending.email === normalized) return pending.promise;
    const request = fetch(endpoint, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-TOKEN': csrf,
      },
      body: new URLSearchParams({ email: normalized }).toString(),
    })
      .then((res) => (res.ok ? res.json() : null))
      .then((data) => {
        if (!data || !data.ok) return null;
        if (data.master) {
          return {
            master: true,
            title: String(data.title || '').trim(),
            text: String(data.text || '').trim(),
          };
        }
        return { first_name: String(data.first_name || ''), gender: String(data.gender || '') };
      })
      .catch(() => null);
    pending = { email: normalized, promise: request };
    request.then((profile) => {
      cachedEmail = normalized;
      cachedProfile = profile;
      if (pending && pending.promise === request) pending = null;
    });
    return request;
  };

  // Warm the profile while the operator moves from email to password.
  const prefetch = () => {
    const email = normalizeEmail(emailInput.value);
    if (email !== '' && email !== cachedEmail) loadProfile(email);
  };
  emailInput.addEventListener('blur', prefetch);
  emailInput.addEventListener('change', prefetch);

  document.addEventListener('submit', (event) => {
    if (event.target !== form || event.defaultPrevented) return;
    // Never replace the login card before the browser accepts the form: an invalid
    // email/password must show its own field message without any wait card.
    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
      hideAppBusyOverlay();
      unlockBusyForms();
      form.reportValidity();
      return;
    }
    event.preventDefault();
    event.stopPropagation();
    if (form.dataset.busySubmitted === '1') {
      showGreeting(cachedProfile);
      return;
    }
    form.dataset.busySubmitted = '1';
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
      btn.disabled = true;
    });
    showGreeting(null);
    const timeout = new Promise((resolve) => window.setTimeout(() => resolve(null), 900));
    Promise.race([loadProfile(emailInput.value), timeout]).then((profile) => {
      showGreeting(profile);
      // Let the browser paint the personalised card, then submit for real.
      window.requestAnimationFrame(() => {
        HTMLFormElement.prototype.submit.call(form);
      });
    }).catch(() => {
      HTMLFormElement.prototype.submit.call(form);
    });
  }, true);
}

function initActionBusyGuard() {
  const shouldSkipForm = (form) => {
    if (!(form instanceof HTMLFormElement)) return true;
    if (formHasOwnProgress(form)) return true;
    if (form.target && form.target !== '_self') return true;
    // Autocomplete / live search forms that never leave the page.
    if (form.hasAttribute('data-live-search') || form.hasAttribute('data-no-navigate')) return true;
    return false;
  };

  const lockButtons = (form) => {
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
      btn.disabled = true;
    });
  };

  const unlockForm = (form) => {
    delete form.dataset.busySubmitted;
    form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
      btn.disabled = false;
    });
  };

  const isFilterForm = (form) => form instanceof HTMLFormElement && form.matches(
    '[data-treasury-filter], [data-members-filter], [data-live-filter], [data-documents-filter], .filter-bar'
  );

  const lockAndShow = (form) => {
    if (form instanceof HTMLFormElement) {
      if (form.dataset.busySubmitted === '1') return false;
      form.dataset.busySubmitted = '1';
      lockButtons(form);
      if (isFilterForm(form)) rememberFilterFocus(form);
    }
    if (!formHasOwnProgress(form) && !pageHasOwnProgress()) {
      showAppBusyOverlay(resolveBusyCopy(form));
    }
    return true;
  };

  document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || shouldSkipForm(form)) return;
    if (event.defaultPrevented) return;
    // A form the browser refuses to submit must never get a wait card: the card
    // would hide the field-level validation message and leave the page locked.
    if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
      hideAppBusyOverlay();
      unlockBusyForms();
      form.reportValidity();
      return;
    }
    if (isFilterForm(form)) rememberFilterFocus(form);
    if (form.dataset.busySubmitted === '1') {
      event.preventDefault();
      if (!pageHasOwnProgress()) showAppBusyOverlay(resolveBusyCopy(form));
      return;
    }
    // Lock immediately to block double-clicks; defer the overlay so AJAX handlers
    // (addons, uploads) can preventDefault and keep their own feedback visible.
    form.dataset.busySubmitted = '1';
    lockButtons(form);
    queueMicrotask(() => {
      if (event.defaultPrevented || formHasOwnProgress(form) || pageHasOwnProgress()) {
        unlockForm(form);
        hideAppBusyOverlay();
        return;
      }
      showAppBusyOverlay(resolveBusyCopy(form));
    });
  }, false);

  // Programmatic submit() after a confirm dialog bypasses the submit event in some browsers.
  const nativeSubmit = HTMLFormElement.prototype.submit;
  HTMLFormElement.prototype.submit = function busyAwareSubmit() {
    // Novalidate forms opt out of native validation on purpose; everyone else must
    // pass it before a wait card is painted (see the submit listener above).
    if (!this.noValidate && typeof this.checkValidity === 'function' && !this.checkValidity()) {
      hideAppBusyOverlay();
      unlockBusyForms();
      this.reportValidity();
      return undefined;
    }
    if (!shouldSkipForm(this) && this.dataset.busySubmitted !== '1') {
      lockAndShow(this);
    } else if (formHasOwnProgress(this) || pageHasOwnProgress()) {
      hideAppBusyOverlay();
    }
    return nativeSubmit.call(this);
  };

  // Safety net: any native validation failure (even one triggered after a link
  // click or a leave-guard dialog) clears the wait card immediately.
  document.addEventListener('invalid', () => {
    hideAppBusyOverlay();
    unlockBusyForms();
  }, true);

  document.addEventListener('click', (event) => {
    if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
      return;
    }
    const el = event.target instanceof Element
      ? event.target.closest('a[href], button[data-busy], [data-busy-click]')
      : null;
    if (!el) return;
    // Sidebar close / pure UI controls are buttons, not navigations.
    if (el.closest('[data-sidebar-close], [data-sidebar-update-dismiss]')) return;
    if (el instanceof HTMLAnchorElement) {
      if (!isAppPageNavigation(el)) return;
      // Defer so client-side handlers can cancel (tabs, wizards) without a stuck overlay.
      queueMicrotask(() => {
        if (event.defaultPrevented || pageHasOwnProgress()) return;
        showAppBusyOverlay(resolveBusyCopy(el));
      });
      return;
    }
    if (linkHasOwnProgress(el)) return;
    if (el instanceof HTMLButtonElement && el.type === 'submit') return; // form submit handles it
    if (el.hasAttribute('data-busy') || el.hasAttribute('data-busy-click')) {
      showAppBusyOverlay(resolveBusyCopy(el));
    }
  }, true);

  // Back/forward cache: if the user returns, clear a stuck overlay.
  window.addEventListener('pageshow', () => {
    hideAppBusyOverlay();
    unlockBusyForms();
  });

  // A modal dialog means “we stay on this page”: a “Cambio sezione / Sto aprendo…” card opened by
  // the very click that launched the dialog (a late-cancelled navigation, a slow handler) must go
  // away immediately instead of sitting on top of the dialog until its cap.
  if (typeof HTMLDialogElement !== 'undefined'
    && typeof HTMLDialogElement.prototype.showModal === 'function'
    && HTMLDialogElement.prototype.showModal.__soclyBusyAware !== true) {
    const nativeShowModal = HTMLDialogElement.prototype.showModal;
    const busyAwareShowModal = function (...args) {
      hideAppBusyOverlay();
      return nativeShowModal.apply(this, args);
    };
    busyAwareShowModal.__soclyBusyAware = true;
    HTMLDialogElement.prototype.showModal = busyAwareShowModal;
  }
}

function initSessionHeartbeat() {
  const pingUrl = document.querySelector('meta[name="session-ping-url"]')?.content;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
  const loginUrl = document.querySelector('meta[name="login-url"]')?.content || '/login';
  // Server-side idle window (SESSION_IDLE_MINUTES, never below 15 minutes).
  const idleMeta = Number(document.querySelector('meta[name="session-idle-seconds"]')?.content || 0);
  const IDLE_MS = Math.max(15 * 60 * 1000, (idleMeta > 0 ? idleMeta : 900) * 1000);
  // Warn (card + chime + countdown) this long before the session dies.
  const WARN_MS = 30 * 1000;
  const BUMP_THROTTLE_MS = 20000;
  if (!pingUrl || !csrf) return;

  const warningLabels = (() => {
    try {
      const raw = document.querySelector('meta[name="session-warning-i18n"]')?.content || '';
      return JSON.parse(raw) || {};
    } catch {
      return {};
    }
  })();

  let lastActivity = Date.now();
  let lastBump = 0;
  let redirecting = false;
  let verifying = false;
  let forcedKeepAlive = 0;
  let warning = null;
  let warningSeconds = 0;
  let audio = null;

  const goExpired = () => {
    if (redirecting) return;
    redirecting = true;
    const sep = loginUrl.includes('?') ? '&' : '?';
    window.location.href = `${loginUrl}${sep}expired=1`;
  };

  const idleFor = () => Date.now() - lastActivity;

  // Long jobs (statement audit, excerpt repair, in-app update, busy overlay) must never
  // look like “idle”: the operator is waiting on the machine, not abandoning the desk.
  const isHeavyJob = () => (
    forcedKeepAlive > 0
    || document.documentElement.classList.contains('is-busy')
    || document.documentElement.classList.contains('is-app-busy')
    || document.documentElement.classList.contains('is-importing')
    || !!document.querySelector('.update-overlay:not([hidden]), [data-import-progress]:not([hidden]), [data-bsi-busy]:not([hidden]), [data-bsi-bulk-overlay]:not([hidden])')
  );

  // --- “Your session is about to expire”: card + countdown ring + soft chime -----
  // Web Audio (no asset, no dependency). The context is created/resumed on the
  // first user gesture, which is how the operator got here in the first place.
  const ensureAudio = () => {
    if (audio !== null) return audio;
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) {
      audio = false;
      return false;
    }
    try {
      audio = new Ctx();
    } catch {
      audio = false;
    }
    return audio;
  };

  const tone = (ctx, freq, start, duration, volume) => {
    const osc = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.type = 'sine';
    osc.frequency.value = freq;
    gain.gain.setValueAtTime(0.0001, start);
    gain.gain.linearRampToValueAtTime(volume, start + 0.02);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
    osc.connect(gain);
    gain.connect(ctx.destination);
    osc.start(start);
    osc.stop(start + duration + 0.03);
  };

  const chime = (urgent) => {
    const ctx = ensureAudio();
    if (!ctx || !ctx.createOscillator) return;
    if (ctx.state === 'suspended') ctx.resume().catch(() => {});
    try {
      const at = ctx.currentTime + 0.01;
      if (urgent) {
        // Two descending notes: unmistakable, not harsh.
        tone(ctx, 880, at, 0.22, 0.05);
        tone(ctx, 660, at + 0.24, 0.34, 0.045);
      } else {
        tone(ctx, 1040, at, 0.09, 0.03);
      }
    } catch {
      // Audio is a nicety: never break the countdown.
    }
  };

  const staySignedIn = () => {
    lastActivity = Date.now();
    hideWarning();
    bump({ force: true });
  };

  const buildWarning = () => {
    if (warning) return warning;
    warning = document.createElement('div');
    warning.className = 'session-warning';
    warning.hidden = true;
    warning.setAttribute('role', 'alertdialog');
    warning.setAttribute('aria-labelledby', 'session-warning-title');
    warning.innerHTML = [
      '<div class="session-warning-ring" aria-hidden="true">',
      '<svg viewBox="0 0 44 44" focusable="false">',
      '<circle class="session-warning-track" cx="22" cy="22" r="18"></circle>',
      '<circle class="session-warning-progress" cx="22" cy="22" r="18"></circle>',
      '</svg>',
      '<span class="session-warning-count">30</span>',
      '</div>',
      '<div class="session-warning-copy">',
      '<strong id="session-warning-title"></strong>',
      '<p class="session-warning-text"></p>',
      '</div>',
      '<button type="button" class="btn btn-sm session-warning-stay"></button>',
    ].join('');
    warning.querySelector('.session-warning-copy strong').textContent = String(warningLabels.title || '');
    warning.querySelector('.session-warning-text').textContent = String(warningLabels.text || '');
    warning.querySelector('.session-warning-stay').textContent = String(warningLabels.stay || '');
    const progress = warning.querySelector('.session-warning-progress');
    progress.style.strokeDasharray = String(2 * Math.PI * 18);
    progress.style.strokeDashoffset = '0';
    warning.querySelector('.session-warning-stay').addEventListener('click', staySignedIn);
    document.body.appendChild(warning);
    return warning;
  };

  const hideWarning = () => {
    if (!warning || warning.hidden) return;
    warning.hidden = true;
    warningSeconds = 0;
    document.documentElement.classList.remove('is-session-warning');
  };

  const showWarning = (seconds) => {
    const card = buildWarning();
    if (card.hidden) {
      card.hidden = false;
      document.documentElement.classList.add('is-session-warning');
      chime(true);
    }
    if (seconds === warningSeconds) return;
    warningSeconds = seconds;
    const total = Math.max(1, Math.round(WARN_MS / 1000));
    const clamped = Math.max(0, Math.min(total, seconds));
    card.querySelector('.session-warning-count').textContent = String(clamped);
    card.querySelector('.session-warning-text').textContent = String(warningLabels.text || '')
      .replace(':seconds', String(clamped));
    const progress = card.querySelector('.session-warning-progress');
    progress.style.strokeDashoffset = String((2 * Math.PI * 18) * (1 - clamped / total));
    // Soft tick in the last seconds, once per second.
    if (clamped <= 5 && clamped > 0) chime(false);
  };

  /**
   * The client timer says “idle”, but the session is shared: confirm with the server before the
   * redirect. 200 → the session is alive (another tab or a heavy job kept it), so treat it as
   * activity; 401 → really expired. A network error never logs the operator out.
   */
  const confirmSessionAlive = () => {
    if (redirecting || verifying) return;
    verifying = true;
    fetch(pingUrl, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-TOKEN': csrf,
      },
      body: '_token=' + encodeURIComponent(csrf),
      credentials: 'same-origin',
    })
      .then((res) => {
        verifying = false;
        if (res.status === 401) {
          goExpired();
          return;
        }
        lastActivity = Date.now();
        lastBump = Date.now();
        hideWarning();
      })
      .catch(() => {
        // Offline or a proxy hiccup: keep the page, the next request will tell the truth.
        verifying = false;
      });
  };

  const bump = (opts = {}) => {
    const force = !!opts.force || isHeavyJob();
    if (!force && document.visibilityState === 'hidden') return;
    if (!force && idleFor() >= IDLE_MS) {
      // Never sign the operator out on a client-side timer alone: the session is shared, so a
      // second tab (or a heavy job holding the lock) may have kept it alive while this tab was in
      // the background. Ask the server and redirect only when it answers 401.
      confirmSessionAlive();
      return;
    }
    const now = Date.now();
    if (!force && now - lastBump < BUMP_THROTTLE_MS) return;
    if (force && now - lastBump < Math.min(BUMP_THROTTLE_MS, 10000)) return;
    lastBump = now;
    fetch(pingUrl, {
      method: 'POST',
      headers: {
        Accept: 'application/json',
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-TOKEN': csrf,
      },
      body: '_token=' + encodeURIComponent(csrf),
      credentials: 'same-origin',
    })
      .then((res) => {
        // During a heavy job a transient 401 must not yank the operator mid-flight; the
        // next tick/ping will recover. Idle expiry still applies when not busy.
        if (res.status === 401 && !isHeavyJob()) goExpired();
      })
      .catch(() => {});
  };

  const onActivity = () => {
    if (document.visibilityState === 'hidden' && !isHeavyJob()) return;
    ensureAudio(); // unlock Web Audio on the first real gesture
    lastActivity = Date.now();
    hideWarning();
    bump();
  };

  // Long-running procedures can call hold(true) while work runs and hold(false) when done.
  window.__soclySessionKeepAlive = {
    hold(active) {
      forcedKeepAlive = Math.max(0, forcedKeepAlive + (active ? 1 : -1));
      if (forcedKeepAlive > 0) {
        lastActivity = Date.now();
        bump({ force: true });
      }
    },
    touch() {
      lastActivity = Date.now();
      bump({ force: true });
    },
  };

  // Only real user activity renews the session — except while a heavy job is running.
  ['pointerdown', 'keydown', 'scroll', 'touchstart', 'click'].forEach((evt) => {
    document.addEventListener(evt, onActivity, { passive: true });
  });
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') {
      if (isHeavyJob()) bump({ force: true });
      return;
    }
    // Coming back to the tab is activity: let the ping decide whether the session is still alive
    // (a client-side idle timer must never sign the operator out while another tab kept it open).
    onActivity();
  });
  // bfcache restore (Back/Forward or a tab woken after sleep): same rule.
  window.addEventListener('pageshow', (event) => {
    if (event.persisted) onActivity();
  });

  // Client-side idle watch, 1 s tick so the countdown is smooth: in the last
  // 30 seconds show the card + chime; when the window is over ask the server
  // (401 → login page). Heavy jobs never expire.
  setInterval(() => {
    if (redirecting) return;
    if (isHeavyJob()) {
      lastActivity = Date.now();
      hideWarning();
      bump({ force: true });
      return;
    }
    const remaining = IDLE_MS - idleFor();
    if (remaining <= 0) {
      hideWarning();
      // Confirm with the server (throttled): only a real 401 sends the operator to the login page.
      bump();
      return;
    }
    if (remaining <= WARN_MS && document.visibilityState !== 'hidden') {
      showWarning(Math.ceil(remaining / 1000));
    } else {
      hideWarning();
    }
  }, 1000);
}

function brandNormalizeHex(value, fallback = '') {
  const raw = String(value || '').trim();
  if (/^#[0-9A-Fa-f]{6}$/.test(raw)) return raw.toUpperCase();
  if (/^#[0-9A-Fa-f]{3}$/.test(raw)) {
    return `#${raw[1]}${raw[1]}${raw[2]}${raw[2]}${raw[3]}${raw[3]}`.toUpperCase();
  }
  const rgb = String(value || '').match(/^rgba?\(\s*([0-9.]+)\s*,\s*([0-9.]+)\s*,\s*([0-9.]+)/i);
  if (rgb) {
    const toHex = (n) => Math.max(0, Math.min(255, Math.round(Number(n)))).toString(16).padStart(2, '0');
    return `#${toHex(rgb[1])}${toHex(rgb[2])}${toHex(rgb[3])}`.toUpperCase();
  }
  return fallback;
}

function brandMixHex(from, to, amount) {
  const a = brandNormalizeHex(from, '#000000');
  const b = brandNormalizeHex(to, '#000000');
  const t = Math.max(0, Math.min(1, Number(amount) || 0));
  const parse = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
  const [r1, g1, b1] = parse(a);
  const [r2, g2, b2] = parse(b);
  const ch = (x, y) => Math.round(x + (y - x) * t).toString(16).padStart(2, '0');
  return `#${ch(r1, r2)}${ch(g1, g2)}${ch(b1, b2)}`.toUpperCase();
}

function brandRelativeLuminance(hex) {
  const channel = (value) => {
    const c = value / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  };
  const normalized = brandNormalizeHex(hex, '#000000');
  const r = parseInt(normalized.slice(1, 3), 16);
  const g = parseInt(normalized.slice(3, 5), 16);
  const b = parseInt(normalized.slice(5, 7), 16);
  return 0.2126 * channel(r) + 0.7152 * channel(g) + 0.0722 * channel(b);
}

function brandContrastRatio(a, b) {
  const l1 = brandRelativeLuminance(a);
  const l2 = brandRelativeLuminance(b);
  const hi = Math.max(l1, l2);
  const lo = Math.min(l1, l2);
  return (hi + 0.05) / (lo + 0.05);
}

function brandReadableHex(fg, bg = '#FFFFFF', minRatio = 4.5) {
  let color = brandNormalizeHex(fg, '#000000');
  const surface = brandNormalizeHex(bg, '#FFFFFF');
  if (brandContrastRatio(color, surface) >= minRatio) return color;
  const toward = brandRelativeLuminance(surface) > 0.45 ? '#000000' : '#FFFFFF';
  let best = color;
  let bestRatio = brandContrastRatio(color, surface);
  for (let i = 1; i <= 48; i += 1) {
    const candidate = brandMixHex(color, toward, i / 48);
    const ratio = brandContrastRatio(candidate, surface);
    if (ratio > bestRatio) {
      best = candidate;
      bestRatio = ratio;
    }
    if (ratio >= minRatio) return candidate;
  }
  return best;
}

function brandOnColor(bg) {
  const surface = brandNormalizeHex(bg, '#0D6E66');
  const white = '#FFFFFF';
  const dark = '#121212';
  return brandContrastRatio(white, surface) >= brandContrastRatio(dark, surface) ? white : dark;
}

function applyReadableBrandVars(primary, accent, target = document.documentElement) {
  const p = brandNormalizeHex(primary, '#0D6E66');
  const a = brandNormalizeHex(accent, '#B84A1B');
  const paper = '#FFFFFF';
  const deep = brandMixHex(p, '#000000', 0.72);
  const accentInk = brandReadableHex(a, paper, 4.5);
  const primaryInk = brandReadableHex(p, paper, 4.5);
  target.style.setProperty('--brand-primary-ink', primaryInk);
  target.style.setProperty('--brand-accent-ink', accentInk);
  target.style.setProperty(
    '--brand-accent-muted',
    brandReadableHex(brandMixHex(accentInk, paper, 0.28), paper, 3.0)
  );
  // Dark panels start from --brand-primary (lightest gradient shade): check
  // the contrast there so association names stay readable (WCAG AA).
  target.style.setProperty('--brand-accent-on-dark', brandReadableHex(a, p, 4.5));
  target.style.setProperty('--brand-on-primary', brandOnColor(p));
  target.style.setProperty('--brand-on-primary-deep', brandOnColor(deep));
  target.style.setProperty('--brand-on-accent', brandOnColor(a));
  target.style.setProperty('--line', `color-mix(in srgb, ${primaryInk} 22%, #c5cdca)`);
}

function brandColorsTooClose(a, b) {
  const left = brandNormalizeHex(a, '');
  const right = brandNormalizeHex(b, '');
  if (!left || !right) return false;
  if (left === right) return true;
  const parse = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
  const [r1, g1, b1] = parse(left);
  const [r2, g2, b2] = parse(right);
  const dr = r1 - r2;
  const dg = g1 - g2;
  const db = b1 - b2;
  return (dr * dr + dg * dg + db * db) < (55 * 55);
}

function brandEnsureDistinctColors(primary, accent) {
  let p = brandNormalizeHex(primary, '#0D6E66');
  let a = brandNormalizeHex(accent, '#B84A1B');
  if (!brandColorsTooClose(p, a)) return [p, a];
  const candidates = ['#B84A1B', '#0D6E66', '#C45C26', '#1F6F8B', '#8B3A16', '#2A8F85'];
  for (const candidate of candidates) {
    if (!brandColorsTooClose(p, candidate)) return [p, candidate];
  }
  const parse = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
  const [r, g, b] = parse(p);
  const fallback = `#${[((r + 140) % 256), ((g + 90) % 256), ((b + 40) % 256)]
    .map((n) => n.toString(16).padStart(2, '0'))
    .join('')}`.toUpperCase();
  return [p, brandColorsTooClose(p, fallback) ? (p === '#0D6E66' ? '#B84A1B' : '#0D6E66') : fallback];
}

function applyBrandColors(primary, accent, target = document.documentElement) {
  const styles = getComputedStyle(target);
  let nextPrimary = brandNormalizeHex(primary, '')
    || brandNormalizeHex(styles.getPropertyValue('--brand-primary'), '#0D6E66');
  let nextAccent = brandNormalizeHex(accent, '')
    || brandNormalizeHex(styles.getPropertyValue('--brand-accent'), '#B84A1B');
  [nextPrimary, nextAccent] = brandEnsureDistinctColors(nextPrimary, nextAccent);
  target.style.setProperty('--brand-primary', nextPrimary);
  target.style.setProperty('--brand-primary-deep', `color-mix(in srgb, ${nextPrimary} 72%, black)`);
  target.style.setProperty('--brand-accent', nextAccent);
  applyReadableBrandVars(nextPrimary, nextAccent, target);
}

function syncBrandReadableColors(target = document.documentElement) {
  const styles = getComputedStyle(target);
  applyReadableBrandVars(
    brandNormalizeHex(styles.getPropertyValue('--brand-primary'), '#0D6E66'),
    brandNormalizeHex(styles.getPropertyValue('--brand-accent'), '#B84A1B'),
    target
  );
}

function initAuthLoginI18nLive() {
  const authLang = document.querySelector('.auth-lang[data-i18n-endpoint]');
  const group = document.querySelector('[data-lang-group]');
  const radios = group ? [...group.querySelectorAll('[data-lang-radio]')] : [];
  const legacySelect = document.querySelector('[data-lang-select]');
  if (!authLang) return;
  if (radios.length === 0 && (!legacySelect || legacySelect.tagName !== 'SELECT')) return;

  const endpointBase = String(authLang.dataset.i18nEndpoint || '');
  if (!endpointBase) return;

  const loginLang = document.querySelector('[data-login-lang]');
  const setupLink = document.querySelector('[data-setup-lang-link]');

  const currentLang = () => {
    const checked = radios.find((r) => r.checked);
    if (checked) return checked.value;
    if (legacySelect) return legacySelect.value;
    return 'it';
  };

  // Language selector rotation (fade).
  const rotator = document.querySelector('.auth-lang-rotate');
  const rotateItems = rotator ? [...rotator.querySelectorAll('[data-rotate-lang]')] : [];
  let rotateIndex = rotateItems.findIndex((x) => x.classList.contains('is-active'));
  if (rotateIndex < 0) rotateIndex = 0;
  const showRotate = (idx) => {
    if (rotateItems.length === 0) return;
    rotateIndex = ((idx % rotateItems.length) + rotateItems.length) % rotateItems.length;
    rotateItems.forEach((el, n) => el.classList.toggle('is-active', n === rotateIndex));
  };
  if (rotateItems.length > 0) {
    const selectedIdx = rotateItems.findIndex((el) => el.dataset.rotateLang === currentLang());
    showRotate(selectedIdx >= 0 ? selectedIdx : rotateIndex);
    setInterval(() => showRotate(rotateIndex + 1), 2600);
  }

  const getByPath = (obj, path) => path.split('.').reduce(
    (acc, key) => (acc && acc[key] !== undefined) ? acc[key] : undefined,
    obj
  );

  const escapeHtml = (s) => String(s)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

  const applyMessages = (messages, lang) => {
    document.querySelectorAll('[data-i18n]').forEach((el) => {
      if (el.closest('[data-lang-select], [data-lang-group]')) return;
      const key = el.dataset.i18n;
      const v = getByPath(messages, key);
      if (typeof v !== 'string') return;
      el.textContent = v;
    });

    document.querySelectorAll('[data-i18n-html]').forEach((el) => {
      const key = el.dataset.i18nHtml;
      const v = getByPath(messages, key);
      if (typeof v !== 'string') return;

      if (key === 'auth.product_description' || key === 'auth.motto' || key === 'auth.license_note') {
        let html = escapeHtml(v).replace(/\*/g, '<span class="auth-asterisk" aria-hidden="true">*</span>');
        if (key === 'auth.product_description') {
          html = html.replace(/Socly/gi, '<span class="socly-word">SOCLY</span>');
        }
        el.innerHTML = html;
        return;
      }
      if (key === 'auth.footer_tagline') {
        el.innerHTML = escapeHtml(v).replace(':heart', '<span class="heart" aria-hidden="true">❤</span>');
        return;
      }
      el.innerHTML = escapeHtml(v);
    });

    document.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
      const key = el.dataset.i18nPlaceholder;
      const v = getByPath(messages, key);
      if (typeof v === 'string') el.setAttribute('placeholder', v);
    });

    const chooseLabel = getByPath(messages, 'auth.choose_language');
    if (typeof chooseLabel === 'string') {
      if (group) group.setAttribute('aria-label', chooseLabel);
      if (legacySelect) legacySelect.setAttribute('aria-label', chooseLabel);
    }

    const labels = {
      it: getByPath(messages, 'members.lang_it') || 'Italiano',
      de: getByPath(messages, 'members.lang_de') || 'Deutsch',
      en: getByPath(messages, 'members.lang_en') || 'English',
    };
    document.querySelectorAll('[data-lang-label]').forEach((el) => {
      const code = el.dataset.langLabel;
      if (labels[code]) el.textContent = labels[code];
    });
    if (legacySelect) {
      const flags = { it: '🇮🇹', de: '🇩🇪', en: '🇬🇧' };
      [...legacySelect.options].forEach((opt) => {
        const code = opt.value;
        if (labels[code]) {
          opt.textContent = `${flags[code] || ''} ${labels[code]}`.trim();
        }
      });
    }

    document.documentElement.setAttribute('lang', lang);
  };

  const syncLinks = (lang) => {
    if (loginLang) loginLang.value = lang;
    if (setupLink) {
      try {
        const u = new URL(setupLink.getAttribute('href') || '/setup', window.location.origin);
        u.searchParams.set('lang', lang);
        setupLink.setAttribute('href', u.pathname + u.search);
      } catch (e) {
        // ignore
      }
    }
  };
  syncLinks(currentLang());

  const load = async (lang) => {
    syncLinks(lang);
    try {
      const res = await fetch(`${endpointBase}?lang=${encodeURIComponent(lang)}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) return;
      const data = await res.json();
      if (!data?.ok) return;
      applyMessages(data.messages || {}, lang);
      if (rotateItems.length > 0) {
        const idx = rotateItems.findIndex((el) => el.dataset.rotateLang === lang);
        if (idx >= 0) showRotate(idx);
      }
    } catch (err) {
      // ignore network/json errors on login language preview
    }
  };

  radios.forEach((radio) => {
    radio.addEventListener('change', () => {
      if (radio.checked) load(radio.value);
    });
  });
  legacySelect?.addEventListener('change', () => load(legacySelect.value));
}

function initSetupWizard() {
  const root = document.querySelector('[data-setup-wizard]');
  if (!root) return;
  const panel = root.querySelector('[data-setup-panel]');
  if (!panel) return;

  const lines = [...panel.querySelectorAll('[data-setup-line]')];
  const setupForm = root.querySelector('[data-setup-form]');
  const logoutForm = root.querySelector('[data-setup-logout]');
  const discardForm = root.querySelector('[data-setup-discard]');
  const exitBtn = root.querySelector('[data-setup-exit]');
  const exitDialog = root.querySelector('[data-setup-exit-dialog]');
  const exitFlag = setupForm?.querySelector('[data-setup-exit-flag]');
  const progressFill = panel.querySelector('.setup-progress span');
  const hasProgress = root.dataset.hasProgress === '1';
  const isIncremental = root.dataset.setupIncremental === '1';

  // Every deliberate wizard navigation (step CTA, deferred step, exit, discard) submits with
  // form.submit(), so the `data-leave-guard` forms never see a `submit` event: their own
  // `data-leaving` marker is the only signal that keeps the browser's "leave site?" prompt away.
  // Mark every form of the wizard, not just the one being posted: the guard watches the step form.
  const markLeaving = () => {
    root.querySelectorAll('form').forEach((form) => { form.dataset.leaving = '1'; });
  };

  // Back/forward cache: a restored page keeps its fields, so it must guard the form again.
  window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    root.querySelectorAll('form[data-leaving]').forEach((form) => {
      delete form.dataset.leaving;
    });
  });

  if (setupForm) {
    initPlaceSuggest(setupForm);
    initFiscalCodeAuto(setupForm);
    initBirthDateFields(setupForm);
    initGeoSubmitValidation(setupForm);
  }
  initSetupLocaleLive(root);
  initSetupPeopleList(root);
  initSetupMemberTypes(root);
  initSetupMembershipPeriods(root);
  initSetupEnrollment(root);
  initSetupWebsiteScrape(root);
  initSetupRuntsLookup(root);
  initSetupBrandingPalettes(root);
  initLogoFilePickers(root);
  initSetupNamePairPreview(root);
  initSetupManualFields(root);
  initPlatformConsents(root);
  // SMTP before CTA gate: pre-checked "skip mail" must clear required fields first.
  initSetupSmtp(root);
  initSetupCtaGate(root);
  initSetupFieldFeedback(root);
  initSetupGeoGate(root);
  initSetupFitAssocNames(root);
  initSetupTaxIds(root);
  initSetupContacts(root);
  initSetupPresidentSections(root);
  initSetupAccounts(root);
  initSetupFormScrollHint(root);
  initLegalDocEditors(root);
  initSetupLegalPdf(root);
  initSetupGdprOptions(root);
  initSetupFieldsAddNow(root);
  initPasswordGenerators(root);
  initPasswordToggles(root);
  if (setupForm) initPhoneInputs(setupForm);

  setupForm?.querySelectorAll('[data-setup-defer-step]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const flag = setupForm?.querySelector('[data-setup-defer-flag]');
      if (flag) flag.value = '1';
      if (!setupForm) return;
      setupForm.dataset.geoResolved = '1';
      setupForm.noValidate = true;
      markLeaving();
      HTMLFormElement.prototype.submit.call(setupForm);
    });
  });

  const fadeInKeyframes = [
    { opacity: 0, transform: 'translateY(28px)' },
    { opacity: 1, transform: 'translateY(0px)' },
  ];
  const fadeOutKeyframes = [
    { opacity: 1, transform: 'translateY(0px)' },
    { opacity: 0, transform: 'translateY(-14px)' },
  ];

  // Already hidden via critical CSS in <head>; keep inline lock until WAAPI takes over
  panel.style.opacity = '0';
  panel.style.transform = 'translateY(28px)';
  lines.forEach((el) => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(28px)';
  });
  if (progressFill) {
    progressFill.style.transform = 'scaleX(0)';
    progressFill.style.transformOrigin = 'left center';
  }

  const playEnter = () => {
    root.classList.add('is-animating');
    panel.classList.add('is-enter');

    if (typeof panel.animate === 'function') {
      const cardAnim = panel.animate(fadeInKeyframes, {
        duration: 1000,
        easing: 'ease',
        fill: 'forwards',
      });
      cardAnim.finished.then(() => {
        panel.style.opacity = '1';
        panel.style.transform = 'translateY(0)';
        root.dispatchEvent(new CustomEvent('setup:fit-assoc-names'));
      }).catch(() => {});

      lines.forEach((el, i) => {
        const lineAnim = el.animate(fadeInKeyframes, {
          duration: 1100,
          delay: 180 + i * 260,
          easing: 'ease',
          fill: 'forwards',
        });
        lineAnim.finished.then(() => {
          el.style.opacity = '1';
          el.style.transform = 'translateY(0)';
        }).catch(() => {});
      });
      if (progressFill) {
        const barAnim = progressFill.animate(
          [{ transform: 'scaleX(0)' }, { transform: 'scaleX(1)' }],
          {
            duration: 1100,
            delay: 320,
            easing: 'ease',
            fill: 'forwards',
          }
        );
        barAnim.finished.then(() => {
          progressFill.style.transform = 'scaleX(1)';
        }).catch(() => {});
      }
      return;
    }

    // Fallback without WAAPI
    panel.style.transition = 'opacity 1s ease, transform 1s ease';
    panel.style.opacity = '1';
    panel.style.transform = 'translateY(0)';
    lines.forEach((el, i) => {
      el.style.transition = 'opacity 1.1s ease, transform 1.1s ease';
      el.style.transitionDelay = `${180 + i * 260}ms`;
      el.style.opacity = '1';
      el.style.transform = 'translateY(0)';
    });
  };

  requestAnimationFrame(() => {
    requestAnimationFrame(playEnter);
  });

  const fieldSnapshot = (form) => {
    const state = {};
    form.querySelectorAll('input[name], select[name], textarea[name]').forEach((el) => {
      const name = el.name;
      if (!name || ['_token', 'setup_exit', 'step_index'].includes(name)) return;
      if (el.type === 'checkbox' || el.type === 'radio') {
        if (el.type === 'radio' && !el.checked) return;
        state[name] = el.type === 'checkbox' ? (el.checked ? '1' : '0') : el.value;
        return;
      }
      state[name] = el.value;
    });
    return JSON.stringify(state);
  };

  const initialSnapshot = setupForm ? fieldSnapshot(setupForm) : '';
  let dirty = false;
  const isDirty = () => {
    if (!setupForm) return false;
    return dirty || fieldSnapshot(setupForm) !== initialSnapshot;
  };
  const shouldConfirmExit = () => isDirty() || hasProgress;

  if (setupForm) {
    const markDirty = () => {
      dirty = fieldSnapshot(setupForm) !== initialSnapshot;
    };
    setupForm.addEventListener('input', markDirty);
    setupForm.addEventListener('change', markDirty);
    setupForm.addEventListener('keyup', markDirty);
  }

  const leaveThen = (submitForm) => {
    if (submitForm.dataset.leaving === '1') return;
    markLeaving();
    panel.classList.remove('is-enter');
    panel.classList.add('is-leave');

    let finished = false;
    const finish = () => {
      if (finished) return;
      finished = true;
      HTMLFormElement.prototype.submit.call(submitForm);
    };

    if (typeof panel.animate === 'function') {
      panel.animate(fadeOutKeyframes, {
        duration: 380,
        easing: 'ease',
        fill: 'forwards',
      });
      lines.forEach((el) => {
        el.animate(fadeOutKeyframes, {
          duration: 320,
          easing: 'ease',
          fill: 'forwards',
        });
      });
    }

    window.setTimeout(finish, 420);
  };

  const logoutNow = () => {
    if (!logoutForm) return;
    leaveThen(logoutForm);
  };

  const discardAndExit = () => {
    if (discardForm) {
      leaveThen(discardForm);
      return;
    }
    logoutNow();
  };

  const keepAndExit = () => {
    if (isDirty()) {
      if (!setupForm || !exitFlag) {
        logoutNow();
        return;
      }
      if (typeof setupForm.reportValidity === 'function' && !setupForm.reportValidity()) {
        return;
      }
      exitFlag.value = '1';
      leaveThen(setupForm);
      return;
    }
    logoutNow();
  };

  exitBtn?.addEventListener('click', async (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (!shouldConfirmExit()) {
      logoutNow();
      return;
    }
    if (exitDialog && typeof exitDialog.showModal === 'function') {
      exitDialog.showModal();
      return;
    }
    const text = exitDialog?.querySelector('.setup-exit-text')?.textContent?.trim() || '';
    if (await appConfirm(text, { snooze: false })) {
      keepAndExit();
    } else {
      logoutNow();
    }
  });

  exitDialog?.querySelector('[data-setup-exit-discard]')?.addEventListener('click', async () => {
    const confirmMsg =
      exitDialog.querySelector('[data-setup-exit-discard]')?.dataset.confirm ||
      '';
    if (confirmMsg && !(await appConfirm(confirmMsg, { danger: true, snooze: false }))) {
      return;
    }
    exitDialog.close();
    discardAndExit();
  });

  exitDialog?.querySelector('[data-setup-exit-keep]')?.addEventListener('click', () => {
    exitDialog.close();
    keepAndExit();
  });

  exitDialog?.querySelector('[data-setup-exit-cancel]')?.addEventListener('click', () => {
    exitDialog.close();
  });

  root.querySelectorAll('form').forEach((form) => {
    if (form.matches('[data-setup-logout], [data-setup-discard]')) return;
    form.addEventListener('submit', (event) => {
      if (form.dataset.leaving === '1') return;
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;

      const scrapeBox = form.querySelector('[data-setup-scrape]');
      const websiteInput = form.querySelector('[data-setup-website-input]');
      const askDialog = root.querySelector('[data-setup-scrape-ask-dialog]');
      if (
        scrapeBox
        && websiteInput
        && askDialog
        && form.dataset.scrapeSkipAsk !== '1'
        && scrapeBox.dataset.scrapeAttempted !== '1'
        && !scrapeBox.classList.contains('is-scraping')
      ) {
        const website = (typeof normalizeWebsiteInput === 'function'
          ? normalizeWebsiteInput(websiteInput.value)
          : websiteInput.value.trim()) || websiteInput.value.trim();
        if (website) {
          event.preventDefault();
          if (typeof normalizeWebsiteInput === 'function') {
            const normalized = normalizeWebsiteInput(websiteInput.value);
            if (normalized) websiteInput.value = normalized;
          }
          const askText = askDialog.querySelector('[data-setup-scrape-ask-text]');
          if (askText) {
            askText.textContent = scrapeBox.dataset.msgAsk || askText.textContent;
          }
          const yesBtn = askDialog.querySelector('[data-setup-scrape-ask-yes]');
          const noBtn = askDialog.querySelector('[data-setup-scrape-ask-no]');
          if (yesBtn && scrapeBox.dataset.msgAskYes) yesBtn.textContent = scrapeBox.dataset.msgAskYes;
          if (noBtn && scrapeBox.dataset.msgAskNo) noBtn.textContent = scrapeBox.dataset.msgAskNo;
          if (typeof askDialog.showModal === 'function') {
            askDialog.showModal();
          }
          return;
        }
      }

      event.preventDefault();
      leaveThen(form);
    });
  });

  const scrapeAskDialog = root.querySelector('[data-setup-scrape-ask-dialog]');
  scrapeAskDialog?.querySelector('[data-setup-scrape-ask-no]')?.addEventListener('click', () => {
    scrapeAskDialog.close();
    if (!setupForm) return;
    setupForm.dataset.scrapeSkipAsk = '1';
    if (typeof setupForm.requestSubmit === 'function') {
      setupForm.requestSubmit();
    } else {
      setupForm.submit();
    }
  });
  scrapeAskDialog?.querySelector('[data-setup-scrape-ask-yes]')?.addEventListener('click', () => {
    scrapeAskDialog.close();
    const scrapeBtn = root.querySelector('[data-setup-scrape-btn]');
    scrapeBtn?.click();
    // Focus results area so the action is visible.
    root.querySelector('[data-setup-scrape]')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
}

function initLegalDocs() {
  document.querySelectorAll('[data-ack-item]').forEach((item) => {
    const openBtn = item.querySelector('[data-doc-open]');
    const dialog = item.querySelector('[data-doc-dialog]');
    const checkbox = item.querySelector('[data-ack-checkbox]');
    if (!openBtn || !dialog) return;

    const close = () => dialog.close();
    openBtn.addEventListener('click', () => dialog.showModal());
    dialog.querySelectorAll('[data-doc-close]').forEach((btn) => btn.addEventListener('click', close));
    dialog.querySelector('[data-doc-accept]')?.addEventListener('click', () => {
      if (checkbox) {
        checkbox.checked = true;
        checkbox.removeAttribute('data-requires-read');
        checkbox.classList.remove('input-invalid');
      }
      close();
    });

    checkbox?.addEventListener('click', (e) => {
      if (checkbox.dataset.requiresRead === '1') {
        e.preventDefault();
        dialog.showModal();
      }
    });
  });
}

function initMemberWizard() {
  const form = document.querySelector('[data-wizard]');
  if (!form) {
    return;
  }

  const total = Number(form.dataset.totalSteps || 3);
  const isEdit = form.dataset.wizardEdit === '1';
  let step = 1;
  const panels = [...form.querySelectorAll('[data-wizard-panel]')];
  const indicators = [...form.querySelectorAll('[data-step-indicator]')];
  const progress = form.querySelector('[data-wizard-progress]');
  const prevBtn = form.querySelector('[data-wizard-prev]');
  const nextBtn = form.querySelector('[data-wizard-next]');
  const submitBtn = form.querySelector('[data-wizard-submit]');
  const errorBox = form.querySelector('[data-wizard-error]');
  const nameTarget = form.querySelector('[data-tessera-name]');
  const numberTarget = form.querySelector('[data-tessera-number]');
  const typeTarget = form.querySelector('[data-tessera-type]');
  const photoTarget = form.querySelector('[data-tessera-photo]');
  const photoPlaceholder = form.querySelector('[data-tessera-photo-placeholder]');
  const photoWrap = form.querySelector('[data-tessera-photo-wrap]');
  const numberInput = form.querySelector('[data-member-number]');
  const typeSelect = form.querySelector('[data-member-type]');
  const paymentFields = form.querySelector('[data-payment-fields]');
  const paymentTypeLabel = form.querySelector('[data-payment-type-label]');
  const paymentAmount = form.querySelector('[data-payment-amount]');
  const paymentPaid = form.querySelector('[data-payment-paid]');
  const paymentDue = form.querySelector('[data-payment-due]');
  const paymentDueWrap = form.querySelector('[data-payment-due-wrap]');
  const paymentStatusLabel = form.querySelector('[data-payment-status-label]');
  const paymentMethodLabel = form.querySelector('[data-payment-method-label]');
  const paymentMethodWrap = form.querySelector('[data-payment-method-wrap]');
  const paymentStatusInputs = [...form.querySelectorAll('[name="payment_status"]')];
  const paymentMethodInputs = [...form.querySelectorAll('[name="payment_method"]')];
  const partialAmountInput = form.querySelector('[name="partial_amount"]');
  const paymentStatusValue = () =>
    form.querySelector('[name="payment_status"]:checked')?.value || 'unpaid';
  const paymentMethodValue = () =>
    form.querySelector('[name="payment_method"]:checked')?.value || '';
  const money = (n) =>
    `${Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}\u00A0€`;
  const paymentStatusText = (status) => {
    const map = {
      paid: paymentFields?.dataset.paymentStatusPaidLabel,
      partial: paymentFields?.dataset.paymentStatusPartialLabel,
      unpaid: paymentFields?.dataset.paymentStatusUnpaidLabel,
    };
    return map[status] || status;
  };
  const paymentMethodText = (method) => {
    const map = {
      cash: paymentFields?.dataset.paymentMethodCashLabel,
      bank: paymentFields?.dataset.paymentMethodBankLabel,
      other: paymentFields?.dataset.paymentMethodOtherLabel,
    };
    return map[method] || method;
  };

  const syncTesseraPhoto = (src) => {
    if (!photoTarget) return;
    const url = (src || '').trim();
    const usable =
      url !== '' &&
      !url.endsWith('/') &&
      (url.startsWith('blob:') ||
        url.startsWith('data:') ||
        /^https?:\/\//i.test(url) ||
        url.includes('/photo'));
    if (usable) {
      photoTarget.src = url;
      photoTarget.hidden = false;
      if (photoPlaceholder) photoPlaceholder.hidden = true;
      photoWrap?.classList.remove('is-empty');
      return;
    }
    photoTarget.removeAttribute('src');
    photoTarget.hidden = true;
    if (photoPlaceholder) {
      photoPlaceholder.hidden = false;
      // Gender art is owned by initPhotoGenderPlaceholder (crossfade) — do not reseed here.
      if (!photoPlaceholder.querySelector('.photo-ph-layer')) {
        const genderSelect = form.querySelector('[data-gender-input]');
        const genderRaw =
          genderSelect instanceof HTMLSelectElement || genderSelect instanceof HTMLInputElement
            ? genderSelect.value
            : '';
        seedPhotoPlaceholder(photoPlaceholder, form, photoGenderFromValue(genderRaw));
      }
    }
    photoWrap?.classList.add('is-empty');
  };

  const syncCard = () => {
    const first = form.querySelector('[data-first-name]')?.value?.trim() || '';
    const last = form.querySelector('[data-last-name]')?.value?.trim() || '';
    if (nameTarget) {
      nameTarget.textContent = [first, last].filter(Boolean).join(' ') || nameTarget.dataset.fallback || '—';
    }
    const metaTarget = form.querySelector('[data-tessera-meta]');
    if (metaTarget) {
      const genderSelect = form.querySelector('[data-gender-input]');
      const genderValue = genderSelect instanceof HTMLSelectElement || genderSelect instanceof HTMLInputElement
        ? genderSelect.value.trim()
        : '';
      const birthInput = form.querySelector('input[name="fields[birth_date]"]');
      const birthValue = birthInput instanceof HTMLInputElement ? birthInput.value.trim() : '';
      let birthLabel = '';
      if (birthValue !== '') {
        const parts = birthValue.split('-');
        if (parts.length >= 2) {
          birthLabel = `${parts[1]}/${parts[0]}`;
        }
      }
      metaTarget.textContent = [genderValue, birthLabel].filter(Boolean).join(' · ');
    }
    if (numberTarget && numberInput) {
      numberTarget.textContent = `#${numberInput.value || '—'}`;
    }
    if (typeSelect) {
      const opt = typeSelect.selectedOptions[0];
      const typeLabel = (opt?.dataset.typeName || opt?.textContent.replace(/\s*\([^)]*€[^)]*\)\s*$/, '').replace(/\s*\(.+\)$/, '') || '').trim();
      if (typeTarget) {
        const role = typeTarget.dataset.role || 'Socio';
        typeTarget.replaceChildren();
        const strong = document.createElement('strong');
        strong.textContent = typeLabel ? `${role} ${typeLabel}` : role;
        typeTarget.appendChild(strong);
      }
      if (paymentTypeLabel) paymentTypeLabel.textContent = typeLabel || '—';
      const price = Number(opt?.dataset.price || 0);
      const status = paymentStatusValue();
      let paidAmt = 0;
      let due = price;
      if (status === 'paid') {
        paidAmt = price;
        due = 0;
      } else if (status === 'partial') {
        paidAmt = Math.max(0, Number(partialAmountInput?.value || 0));
        due = Math.max(0, price - paidAmt);
        if (partialAmountInput instanceof HTMLInputElement) {
          partialAmountInput.max = String(price > 0 ? price : '');
          if (price > 0 && paidAmt > price) {
            partialAmountInput.value = String(price);
            paidAmt = price;
            due = 0;
          }
        }
      }
      if (paymentAmount) {
        paymentAmount.textContent = money(price);
      }
      if (paymentPaid) {
        paymentPaid.textContent = money(paidAmt);
      }
      if (paymentDue) {
        paymentDue.textContent = money(due);
        paymentDue.classList.toggle('stat-negative', due > 0);
        paymentDue.classList.toggle('stat-positive', due <= 0);
      }
      paymentDueWrap?.classList.toggle('is-settled', due <= 0);
    }
    const status = paymentStatusValue();
    if (paymentStatusLabel) {
      paymentStatusLabel.hidden = false;
      paymentStatusLabel.textContent = paymentStatusText(status);
      paymentStatusLabel.classList.remove('is-paid', 'is-partial', 'is-unpaid');
      paymentStatusLabel.classList.add(`is-${status}`);
    }
    const needsMethod = status === 'paid' || status === 'partial';
    if (paymentMethodWrap) {
      paymentMethodWrap.hidden = !needsMethod;
      paymentMethodInputs.forEach((input) => {
        if (input instanceof HTMLInputElement) {
          input.required = needsMethod;
          if (!needsMethod) input.classList.remove('input-invalid');
        }
      });
    }
    if (paymentMethodLabel) {
      const method = paymentMethodValue();
      if (needsMethod && method) {
        const prefix = paymentFields?.dataset.paymentMethodPrefix || '';
        paymentMethodLabel.hidden = false;
        paymentMethodLabel.textContent = prefix
          ? `${prefix}: ${paymentMethodText(method)}`
          : paymentMethodText(method);
      } else {
        paymentMethodLabel.hidden = true;
        paymentMethodLabel.textContent = '';
      }
    }
    const livePhoto = form.querySelector('.photo-upload .photo-preview, .photo-field .photo-preview');
    const liveSrc = (livePhoto?.currentSrc || livePhoto?.src || '').trim();
    if (liveSrc) {
      syncTesseraPhoto(liveSrc);
    } else {
      const existing = (photoTarget?.getAttribute('src') || '').trim();
      const keepServerPhoto =
        existing !== '' &&
        !existing.startsWith('blob:') &&
        !existing.startsWith('data:') &&
        existing.includes('/photo');
      if (!keepServerPhoto) {
        syncTesseraPhoto('');
      }
    }
  };

  paymentStatusInputs.forEach((input) => input.addEventListener('change', syncCard));
  partialAmountInput?.addEventListener('input', syncCard);

  const guardianField = form.querySelector('[data-guardian-field]');
  const guardianSelect = form.querySelector('[data-guardian-select]');
  const guardianBadge = form.querySelector('[data-guardian-badge]');
  const guardianSearch = form.querySelector('[data-guardian-search]');
  const guardianQuickFirst = form.querySelector('[data-guardian-quick-first]');
  const guardianQuickLast = form.querySelector('[data-guardian-quick-last]');
  const treasuryNote = form.querySelector('[data-payment-treasury-note]');

  const ageFromBirthDate = (raw) => {
    const value = String(raw || '').trim();
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const birth = new Date(`${value}T12:00:00`);
    if (Number.isNaN(birth.getTime())) return null;
    const today = new Date();
    let age = today.getFullYear() - birth.getFullYear();
    const m = today.getMonth() - birth.getMonth();
    if (m < 0 || (m === 0 && today.getDate() < birth.getDate())) age -= 1;
    return age;
  };

  const guardianQuickFilled = () => {
    const first = String(guardianQuickFirst?.value || '').trim();
    const last = String(guardianQuickLast?.value || '').trim();
    return first !== '' && last !== '';
  };

  const syncGuardianRequirement = () => {
    if (!guardianField) return;
    const birthInput = form.querySelector('[data-birth-date]');
    const age = ageFromBirthDate(birthInput?.value || '');
    const isMinor = age !== null && age < 18;
    guardianField.hidden = !isMinor;
    guardianField.classList.toggle('is-guardian-required', isMinor);
    if (guardianBadge) guardianBadge.hidden = !isMinor;
    if (guardianSearch instanceof HTMLInputElement) {
      guardianSearch.hidden = !isMinor || !(guardianSelect instanceof HTMLSelectElement) || guardianSelect.options.length < 8;
    }
    if (guardianSelect instanceof HTMLSelectElement) {
      const hasQuick = guardianQuickFilled();
      guardianSelect.required = isMinor && !hasQuick;
      guardianSelect.setAttribute('aria-required', isMinor && !hasQuick ? 'true' : 'false');
      if (!isMinor) {
        guardianSelect.value = '';
        guardianSelect.classList.remove('input-invalid', 'is-invalid');
        if (guardianQuickFirst) guardianQuickFirst.value = '';
        if (guardianQuickLast) guardianQuickLast.value = '';
        form.querySelectorAll('[data-guardian-quick-phone], [data-guardian-quick-email]').forEach((el) => {
          if (el instanceof HTMLInputElement) el.value = '';
        });
      }
    }
  };

  if (guardianSearch instanceof HTMLInputElement && guardianSelect instanceof HTMLSelectElement) {
    guardianSearch.addEventListener('input', () => {
      const q = guardianSearch.value.trim().toLowerCase();
      [...guardianSelect.options].forEach((opt, idx) => {
        if (idx === 0) {
          opt.hidden = false;
          return;
        }
        opt.hidden = q !== '' && !String(opt.textContent || '').toLowerCase().includes(q);
      });
    });
  }
  [guardianQuickFirst, guardianQuickLast].forEach((el) => {
    el?.addEventListener('input', syncGuardianRequirement);
  });
  guardianSelect?.addEventListener('change', () => {
    if (guardianSelect instanceof HTMLSelectElement && guardianSelect.value !== '') {
      if (guardianQuickFirst) guardianQuickFirst.value = '';
      if (guardianQuickLast) guardianQuickLast.value = '';
      form.querySelectorAll('[data-guardian-quick-phone], [data-guardian-quick-email]').forEach((input) => {
        if (input instanceof HTMLInputElement) input.value = '';
      });
    }
    syncGuardianRequirement();
  });

  const syncTreasuryNote = () => {
    if (!treasuryNote) return;
    const status = paymentStatusValue();
    treasuryNote.hidden = !(status === 'paid' || status === 'partial');
  };

  const syncChoiceCards = (inputs) => {
    inputs.forEach((input) => {
      const card = input.closest('.tessera-choice-card');
      if (card) card.classList.toggle('is-selected', !!input.checked);
    });
  };

  form.querySelectorAll('[data-birth-date]').forEach((birthInput) => {
    birthInput.addEventListener('change', syncGuardianRequirement);
    birthInput.addEventListener('input', syncGuardianRequirement);
    birthInput.addEventListener('blur', syncGuardianRequirement);
  });
  form.addEventListener('wizard:step', syncGuardianRequirement);
  paymentStatusInputs.forEach((input) => {
    input.addEventListener('change', () => {
      syncChoiceCards(paymentStatusInputs);
      syncTreasuryNote();
      syncCard();
    });
  });
  paymentMethodInputs.forEach((input) => {
    input.addEventListener('change', () => {
      syncChoiceCards(paymentMethodInputs);
      syncCard();
    });
  });
  syncGuardianRequirement();
  syncTreasuryNote();
  syncChoiceCards(paymentStatusInputs);
  syncChoiceCards(paymentMethodInputs);

  const showStep = (n, { animateEnter = true } = {}) => {
    step = Math.min(Math.max(n, 1), total);
    panels.forEach((panel) => {
      const id = Number(panel.dataset.wizardPanel);
      const active = id === step;
      panel.hidden = !active;
      panel.classList.toggle('is-active', active);
    });
    indicators.forEach((item) => {
      const id = Number(item.dataset.stepIndicator);
      item.classList.toggle('is-active', id === step);
      item.classList.toggle('is-done', id < step);
    });
    if (progress) {
      progress.style.width = `${(step / total) * 100}%`;
    }
    // Edit mode: “Back” exits to the member page and “Save” is always available,
    // so a change never requires walking through every remaining step.
    if (prevBtn) prevBtn.hidden = step === 1 && !isEdit;
    if (nextBtn) {
      nextBtn.hidden = step === total;
      nextBtn.disabled = step === total;
    }
    if (submitBtn) {
      const last = step === total;
      const visible = last || isEdit;
      submitBtn.hidden = !visible;
      submitBtn.disabled = !visible;
    }
    if (errorBox) errorBox.hidden = true;
    syncCard();
    form.dispatchEvent(new CustomEvent('wizard:step', { detail: { step } }));
    window.scrollTo({ top: 0, behavior: 'smooth' });
    if (animateEnter) {
      const activePanel = panels.find((panel) => !panel.hidden);
      if (activePanel) {
        window.requestAnimationFrame(() => enterScope(activePanel, { reset: true }));
      }
    }
  };

  const validateStep = () => {
    const panel = form.querySelector(`.wizard-panel[data-wizard-panel="${step}"]`);
    if (!panel) return true;
    const fields = [...panel.querySelectorAll('input, select, textarea')].filter((el) => {
      if (el.disabled || el.type === 'hidden') return false;
      if (el.type === 'file' && !el.matches('[data-photo-input]')) return false;
      if (el.closest('[hidden]')) return false;
      return true;
    });
    let ok = true;
    let firstInvalid = null;
    fields.forEach((el) => {
      if (el.matches('[data-photo-input]')) {
        const file = el.files && el.files[0];
        if (file) {
          const maxBytes = Number(el.dataset.maxBytes || 3 * 1024 * 1024);
          const type = String(file.type || '').toLowerCase();
          const allowed = ['image/jpeg', 'image/png', 'image/webp'];
          const invalidMsg = el.dataset.invalid || 'Foto non valida';
          const badType = type ? !allowed.includes(type) : !/\.(jpe?g|png|webp)$/i.test(file.name || '');
          if (file.size > maxBytes || badType) {
            el.setCustomValidity(invalidMsg);
            ok = false;
            el.classList.add('input-invalid');
            firstInvalid ||= el;
            const err = panel.querySelector('[data-camera-error]');
            if (err) {
              err.textContent = invalidMsg;
              err.hidden = false;
              err.classList.add('is-error');
            }
            return;
          }
        }
        el.setCustomValidity('');
        el.classList.remove('input-invalid');
        return;
      }
      if (el.matches('[data-phone-input]')) {
        const field = el.closest('[data-phone-field]');
        const dial = field?.querySelector('[data-phone-dial]')?.value || el.dataset.defaultDial || '39';
        el.value = stripDialFromNational(el.value, dial);
        el.value = formatNationalPhone(dial, el.value);
        const value = el.value.trim();
        const phoneOk = value === '' || isValidPhone(dial, value);
        if (value !== '' && !phoneOk) {
          el.setCustomValidity(el.dataset.invalid || 'Invalid phone');
        } else if (!el.required || value !== '') {
          el.setCustomValidity('');
        }
        if (field && value !== '') {
          el.value = `+${dial} ${value}`;
        }
      }
      if (el.matches('[data-email-input]')) {
        const value = el.value.trim();
        const emailOk = value === '' || /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value);
        if (value !== '' && !emailOk) {
          el.setCustomValidity('Email non valida');
        } else {
          el.setCustomValidity('');
        }
      }
      const mustFill = el.required || el.getAttribute('aria-required') === 'true';
      if (el.type === 'checkbox') {
        if (el.dataset.requiresRead === '1' && !el.checked) {
          ok = false;
          el.classList.add('input-invalid');
          firstInvalid ||= el;
          const item = el.closest('[data-ack-item]');
          item?.querySelector('[data-doc-dialog]')?.showModal?.();
          return;
        }
        if (mustFill && !el.checked) {
          ok = false;
          el.classList.add('input-invalid');
          firstInvalid ||= el;
        } else {
          el.classList.remove('input-invalid');
        }
        return;
      }
      if (!mustFill && !(el.matches('[data-phone-input], [data-email-input]') && el.value.trim() !== '')) {
        el.classList.remove('input-invalid');
        return;
      }
      if (!el.checkValidity() || (mustFill && typeof el.value === 'string' && el.value.trim() === '')) {
        ok = false;
        el.classList.add('input-invalid');
        firstInvalid ||= el;
      } else {
        el.classList.remove('input-invalid');
      }
    });
    if (!ok) {
      firstInvalid?.reportValidity?.();
      if (errorBox) errorBox.hidden = false;
    }
    return ok;
  };

  nextBtn?.addEventListener('click', () => {
    if (!validateStep()) return;
    showStep(step + 1);
  });
  prevBtn?.addEventListener('click', () => {
    if (isEdit && step === 1) {
      // First step has no previous panel: leave the wizard and go back to the member page.
      window.location.href = form.dataset.wizardBack || '/members';
      return;
    }
    showStep(step - 1);
  });
  indicators.forEach((item) => {
    item.addEventListener('click', () => {
      const target = Number(item.dataset.stepIndicator);
      if (target < step) {
        showStep(target);
        return;
      }
      if (target === step) return;
      // advance only if every intermediate step validates
      let ok = true;
      const current = step;
      for (let s = current; s < target; s += 1) {
        step = s;
        if (!validateStep()) {
          ok = false;
          break;
        }
      }
      if (ok) showStep(target);
      else showStep(step);
    });
  });
  numberInput?.addEventListener('input', syncCard);
  typeSelect?.addEventListener('change', syncCard);
  form.querySelector('[data-first-name]')?.addEventListener('input', syncCard);
  form.querySelector('[data-last-name]')?.addEventListener('input', syncCard);

  form.addEventListener('submit', (e) => {
    // “Save” submits for real (also with Enter in edit mode); only “Next” steps forward.
    const directSave = e.submitter === submitBtn || (isEdit && !e.submitter);
    if (step !== total && !directSave) {
      e.preventDefault();
      if (validateStep()) showStep(step + 1);
      return;
    }
    // Re-validate all steps before final submit (hidden panels included via temporarily revealing).
    for (let s = 1; s <= total; s += 1) {
      step = s;
      if (!validateStep()) {
        e.preventDefault();
        showStep(s);
        return;
      }
    }
    step = total;

    if (form.dataset.memberLeaveGuard === 'create' && form.dataset.treasuryEnabled === '1' && !form.dataset.treasuryResolved) {
      const status = paymentStatusValue();
      const method = paymentMethodValue();
      const opt = typeSelect?.selectedOptions?.[0];
      const price = Number(opt?.dataset.price || 0);
      let paid = 0;
      if (status === 'paid') paid = price;
      else if (status === 'partial') paid = Math.max(0, Number(partialAmountInput?.value || 0));
      if (paid > 0) {
        // Cash payments go straight to Cash book (auto-register backend).
        if (method === 'cash') {
          form.dataset.treasuryResolved = '1';
          const skipInput = form.querySelector('[data-treasury-skip]');
          const registerInput = form.querySelector('[data-treasury-register]');
          if (skipInput) skipInput.value = '';
          if (registerInput) registerInput.value = '';
          return;
        }
        e.preventDefault();
        form.dataset.treasuryPendingAmount = String(paid);
        const askDialog = document.querySelector('[data-treasury-ask-dialog]');
        askDialog?.showModal?.();
        return;
      }
    }
  });

  const resolveTreasuryAndSubmit = (mode) => {
    const skipInput = form.querySelector('[data-treasury-skip]');
    const registerInput = form.querySelector('[data-treasury-register]');
    const dateInput = form.querySelector('[data-treasury-movement-date]');
    const descInput = form.querySelector('[data-treasury-description]');
    if (mode === 'skip') {
      if (skipInput) skipInput.value = '1';
      if (registerInput) registerInput.value = '';
    } else if (mode === 'register') {
      if (skipInput) skipInput.value = '';
      if (registerInput) registerInput.value = '1';
      const detailDate = document.querySelector('[data-treasury-detail-date]');
      const detailDesc = document.querySelector('[data-treasury-detail-description]');
      if (dateInput && detailDate) dateInput.value = detailDate.value || '';
      if (descInput && detailDesc) descInput.value = detailDesc.value || '';
    }
    form.dataset.treasuryResolved = '1';
    form.requestSubmit(submitBtn || undefined);
  };

  document.querySelector('[data-treasury-ask-no]')?.addEventListener('click', () => {
    document.querySelector('[data-treasury-ask-dialog]')?.close?.();
    resolveTreasuryAndSubmit('skip');
  });
  document.querySelector('[data-treasury-ask-yes]')?.addEventListener('click', () => {
    document.querySelector('[data-treasury-ask-dialog]')?.close?.();
    const paid = Number(form.dataset.treasuryPendingAmount || 0);
    const amountField = document.querySelector('[data-treasury-detail-amount]');
    const descField = document.querySelector('[data-treasury-detail-description]');
    const first = form.querySelector('[data-first-name]')?.value?.trim() || '';
    const last = form.querySelector('[data-last-name]')?.value?.trim() || '';
    const name = [first, last].filter(Boolean).join(' ');
    if (amountField) {
      amountField.value = `${paid.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} €`;
    }
    if (descField && !descField.value) {
      descField.placeholder = name ? `Quota socio ${name}` : '';
      descField.value = name ? `Quota socio ${name}` : '';
    }
    document.querySelector('[data-treasury-detail-dialog]')?.showModal?.();
  });
  document.querySelector('[data-treasury-detail-cancel]')?.addEventListener('click', () => {
    document.querySelector('[data-treasury-detail-dialog]')?.close?.();
    delete form.dataset.treasuryResolved;
  });
  document.querySelector('[data-treasury-detail-confirm]')?.addEventListener('click', () => {
    document.querySelector('[data-treasury-detail-dialog]')?.close?.();
    resolveTreasuryAndSubmit('register');
  });

  showStep(1, { animateEnter: false });
}

function initTreasuryBulk() {
  const root = document.querySelector('[data-treasury-list]');
  if (!root) return;
  const bar = root.querySelector('[data-treasury-bulk-bar]');
  if (!bar) return;
  const count = root.querySelector('[data-treasury-bulk-count]');
  const form = document.querySelector('[data-treasury-bulk-form]');
  const actionInput = form?.querySelector('[data-treasury-bulk-action-input]');
  const idHost = form?.querySelector('[data-treasury-bulk-id-host]');
  const checkboxes = () => [...root.querySelectorAll('[data-treasury-select]')];

  const selectedIds = () => checkboxes().filter((cb) => cb.checked).map((cb) => cb.value);

  // “Select all” when the endless feed has not painted every row yet: 0 = only the rows on screen,
  // > 0 = the whole filtered set (the count of the filtered ledger). In the second case the bulk
  // form posts the filters and the server resolves the ids, so the browser never posts thousands
  // of hidden fields (which would hit PHP's form limits anyway).
  let selectAllFiltered = 0;
  const selectionCount = () => (selectAllFiltered > 0 ? selectAllFiltered : selectedIds().length);
  const filteredTotal = () => Math.max(0, Number(root.getAttribute('data-endless-total') || '0'));
  const loadedRowCount = () => root.querySelectorAll('[data-treasury-row]').length;

  // Totals of the selected movements: incomes and expenses are summed separately, the balance is
  // their difference; internal transfers move liquidity and are shown on their own.
  const totalsEl = bar.querySelector('[data-treasury-bulk-total]');
  const currencyDisplay = bar.getAttribute('data-currency-display') || '';
  const moneyTemplate = (key) => bar.getAttribute(key) || '';
  const formatMoney = (value) => {
    const [integer, decimals] = Math.abs(value).toFixed(2).split('.');
    // \u00A0 = non-breaking space, so the symbol stays on the same line as the amount.
    return `${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${decimals}\u00A0${currencyDisplay}`.trim();
  };
  const withAmount = (template, amount) => template.replace(':amount', amount);
  const renderTotals = (ids) => {
    if (!(totalsEl instanceof HTMLElement)) return;
    let income = 0;
    let expense = 0;
    let transfers = 0;
    ids.forEach((id) => {
      const row = root.querySelector(`[data-treasury-row="${id}"]`);
      if (!row) return;
      const amount = Math.abs(Number(row.getAttribute('data-treasury-amount') || '0')) || 0;
      const direction = row.getAttribute('data-treasury-direction') || '';
      if (direction === 'income') income += amount;
      else if (direction === 'expense') expense += amount;
      else if (direction === 'transfer') transfers += amount;
    });
    const parts = [];
    if (income > 0) parts.push(withAmount(moneyTemplate('data-msg-total-income'), formatMoney(income)));
    if (expense > 0) parts.push(withAmount(moneyTemplate('data-msg-total-expense'), formatMoney(expense)));
    if (income > 0 && expense > 0) {
      const net = income - expense;
      const netAmount = net === 0 ? formatMoney(net) : `${net < 0 ? '−' : '+'}${formatMoney(net)}`;
      parts.push(withAmount(moneyTemplate('data-msg-total-net'), netAmount));
    }
    if (transfers > 0) parts.push(withAmount(moneyTemplate('data-msg-total-transfers'), formatMoney(transfers)));
    totalsEl.textContent = parts.length > 0 ? `(${parts.join(' · ')})` : '';
    totalsEl.hidden = parts.length === 0;
  };

  const approveBtn = bar.querySelector('[data-treasury-bulk-action="approve"]');
  const unapproveBtn = bar.querySelector('[data-treasury-bulk-action="unapprove"]');

  const sync = () => {
    const ids = selectedIds();
    const phantom = selectAllFiltered > 0;
    const open = phantom || ids.length > 0;
    if (approveBtn && unapproveBtn) {
      // With the whole filtered set selected the approval state of the rows still in flight is not
      // known client-side: both actions stay available and the server skips what does not apply.
      if (phantom) {
        approveBtn.hidden = false;
        unapproveBtn.hidden = false;
      } else {
        const states = ids.map((id) => root.querySelector(`[data-treasury-row="${id}"]`)?.getAttribute('data-treasury-approved') || '0');
        const allApproved = states.length > 0 && states.every((state) => state === '1');
        const allPending = states.length > 0 && states.every((state) => state === '0');
        approveBtn.hidden = allApproved;
        unapproveBtn.hidden = allPending;
      }
    }
    const transferBtn = bar.querySelector('[data-treasury-bulk-action="transfer"]');
    const transferPick = bar.querySelector('[data-treasury-transfer-target]');
    const transferHint = bar.querySelector('[data-treasury-transfer-hint]');
    if (transferBtn) {
      if (phantom) {
        // The account of the rows not on screen is unknown: the server refuses the transfer when
        // the filtered set mixes accounts, with its own message.
        transferBtn.disabled = false;
        transferBtn.title = '';
        if (transferPick) {
          [...transferPick.options].forEach((option) => {
            option.hidden = false;
          });
        }
        if (transferHint instanceof HTMLElement) {
          transferHint.hidden = true;
          transferHint.textContent = '';
        }
      } else {
        const accounts = ids.map((id) => root.querySelector(`[data-treasury-row="${id}"]`)?.getAttribute('data-treasury-account') || '');
        const uniform = accounts.length > 0 && accounts.every((account) => account !== '' && account === accounts[0]);
        transferBtn.disabled = !uniform;
        transferBtn.title = uniform ? '' : (form?.getAttribute('data-msg-transfer-mixed') || '');
        if (transferPick && uniform) {
          [...transferPick.options].forEach((option) => {
            option.hidden = option.value !== '' && option.value === accounts[0];
          });
        }
        if (transferHint instanceof HTMLElement) {
          const show = ids.length > 0 && !uniform;
          transferHint.hidden = !show;
          transferHint.textContent = show ? (form?.getAttribute('data-msg-transfer-mixed') || '') : '';
        }
      }
    }
    bar.classList.toggle('is-open', open);
    bar.setAttribute('aria-hidden', open ? 'false' : 'true');
    if (count) count.textContent = String(phantom ? selectAllFiltered : ids.length);
    // Amounts are only known for the rows on screen: the bar never shows a partial total as if it
    // were the total of the whole filtered set.
    renderTotals(phantom ? [] : ids);
  };

  // Endless ledger: rows appended while scrolling must join the bulk selection too, so the
  // checkbox/“select all” bindings are idempotent and re-run after every batch.
  const bindCheckboxes = () => {
    checkboxes().forEach((cb) => {
      if (cb.dataset.bulkBound === '1') return;
      cb.dataset.bulkBound = '1';
      cb.addEventListener('change', () => {
        // Unchecking one row after “all filtered” means “everything except this one”: the
        // server-side scope cannot express that, so the selection falls back to the visible ids.
        if (selectAllFiltered > 0 && !cb.checked) selectAllFiltered = 0;
        sync();
      });
    });
  };

  // “Select all” per ledger table (the first note can show several category groups). The checkbox
  // list is read at click time, so rows appended by the endless feed are included.
  const bindSelectAll = () => {
    root.querySelectorAll('[data-treasury-select-all]').forEach((master) => {
      if (master.dataset.bulkBound === '1') return;
      master.dataset.bulkBound = '1';
      master.addEventListener('change', async () => {
        const table = master.closest('table');
        const boxes = table ? [...table.querySelectorAll('[data-treasury-select]')] : [];
        if (!master.checked) {
          boxes.forEach((cb) => {
            cb.checked = false;
          });
          selectAllFiltered = 0;
          sync();
          return;
        }
        // The ledger is fed while scrolling: when part of the filtered rows is still in flight,
        // ask whether “all” means the whole filtered set or only what is on screen.
        const total = filteredTotal();
        let scope = 'visible';
        if (total > loadedRowCount() && boxes.length > 0) {
          const choice = await askBulkSelectAll(boxes.length, total);
          if (choice === '') {
            master.checked = false;
            sync();
            return;
          }
          scope = choice;
        }
        // “Select all” of the whole filtered set covers every group; “only the visible” stays on
        // the table of the clicked checkbox. Re-queried after the dialog: rows may have arrived.
        selectAllFiltered = scope === 'all' ? total : 0;
        const targets = selectAllFiltered > 0
          ? checkboxes()
          : (table ? [...table.querySelectorAll('[data-treasury-select]')] : []);
        targets.forEach((cb) => {
          cb.checked = true;
        });
        sync();
      });
      const table = master.closest('table');
      table?.addEventListener('change', (event) => {
        const target = event.target;
        if (!(target instanceof HTMLInputElement) || !target.matches('[data-treasury-select]')) return;
        const boxes = [...table.querySelectorAll('[data-treasury-select]')];
        const checked = boxes.filter((box) => box.checked).length;
        master.indeterminate = selectAllFiltered === 0 && checked > 0 && checked < boxes.length;
        master.checked = selectAllFiltered > 0 || (boxes.length > 0 && checked === boxes.length);
      });
    });
  };

  // Selection payload of a bulk action: explicit ids, or the ledger filters whenever the whole
  // filtered set was chosen (the server resolves the rows, so the number of hidden fields stays
  // small and PHP's form limits never truncate the selection). The filters travel as one opaque
  // `select_scope` value: the bulk editor posts the values to apply in the very same request, and
  // names such as `account`, `category`, `budget_item_id` or `beneficiary` are list filters too —
  // spreading them in the body would narrow the selection to the rows that already carry the new
  // value (usually none, so the action would find nothing to change).
  const selectionScope = () => new URLSearchParams(currentListFilterPairs()).toString();
  const appendSelectionToBody = (body) => {
    if (selectAllFiltered > 0) {
      body.set('select_all', '1');
      body.set('select_scope', selectionScope());
      return;
    }
    selectedIds().forEach((id) => body.append('movement_ids[]', id));
  };
  const fillSelectionInputs = () => {
    if (!idHost) return;
    idHost.replaceChildren();
    if (selectAllFiltered > 0) {
      const flag = document.createElement('input');
      flag.type = 'hidden';
      flag.name = 'select_all';
      flag.value = '1';
      idHost.appendChild(flag);
      const scope = document.createElement('input');
      scope.type = 'hidden';
      scope.name = 'select_scope';
      scope.value = selectionScope();
      idHost.appendChild(scope);
      return;
    }
    selectedIds().forEach((id) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'movement_ids[]';
      input.value = id;
      idHost.appendChild(input);
    });
  };

  bindCheckboxes();
  bindSelectAll();
  root.addEventListener('socly:rows-appended', () => {
    bindCheckboxes();
    bindSelectAll();
    // The whole filtered set was selected: rows that arrive later are part of it, so they show as
    // selected too instead of appearing unchecked under a “N selezionati” bar.
    if (selectAllFiltered > 0) {
      checkboxes().forEach((cb) => {
        cb.checked = true;
      });
      sync();
    }
  });

  const pendingBanner = root.querySelector('[data-treasury-pending-banner]');
  const pendingCountEl = root.querySelector('[data-treasury-pending-count]');
  const dropPending = (count = 1) => {
    if (!pendingBanner || !pendingCountEl) return;
    const left = Math.max(0, Number(pendingCountEl.textContent || '0') - count);
    pendingCountEl.textContent = String(left);
    if (left === 0) pendingBanner.remove();
  };
  const approveRow = (id) => {
    const row = root.querySelector(`[data-treasury-row="${id}"]`);
    if (!row) return;
    row.classList.remove('is-pending');
    row.querySelector('.treasury-pending-badge')?.remove();
    row.querySelector('[data-treasury-approve]')?.remove();
  };

  // After an approval the totals (balance, income, expenses) change: they update immediately.
  // The top band shows the flows of one fiscal year, so its pills are refreshed only while the page
  // is displaying the year the payload refers to (for another year the boxes keep their own numbers
  // until the next load, which is what the operator is looking at).
  const applyTotals = (totals) => {
    if (!totals || typeof totals !== 'object') return;
    const set = (key, text) => {
      const el = document.querySelector(`[data-treasury-kpi="${key}"]`);
      if (!el || typeof text !== 'string' || text === '') return;
      const icon = el.querySelector('span[aria-hidden="true"]');
      el.textContent = icon ? `${icon.outerHTML} ${text}` : text;
    };
    set('balance', totals.balance);
    const balanceEl = document.querySelector('[data-treasury-kpi="balance"]');
    if (balanceEl) balanceEl.classList.toggle('is-negative', !!totals.balance_negative);
    const scopeEl = document.querySelector('[data-treasury-kpi-scope]');
    const scope = scopeEl ? scopeEl.getAttribute('data-treasury-kpi-scope') || '' : '';
    if (scope === '' || String(totals.year || '') !== scope) return;
    set('income', totals.year_income);
    set('expense', totals.year_expense);
    set('result', totals.year_result);
    const resultEl = document.querySelector('[data-treasury-kpi="result"]');
    if (resultEl) resultEl.classList.toggle('is-negative', !!totals.year_result_negative);
  };

  // Approve one movement in place: no reload, filters and scroll position stay untouched.
  root.querySelectorAll('[data-treasury-approve]').forEach((approveForm) => {
    approveForm.addEventListener('submit', async (event) => {
      event.preventDefault();
      const id = approveForm.getAttribute('data-treasury-id') || '';
      const button = approveForm.querySelector('button[type="submit"]');
      if (button) button.disabled = true;
      const body = new FormData(approveForm);
      body.append('ajax', '1');
      try {
        const res = await fetch(approveForm.getAttribute('action') || '', {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (button) button.disabled = false;
          return;
        }
        approveRow(id);
        applyTotals(data.totals);
        dropPending(1);
      } catch (err) {
        if (button) button.disabled = false;
      }
    });
  });

  bar.querySelectorAll('[data-treasury-bulk-action]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const ids = selectedIds();
      const selected = selectionCount();
      if (selected === 0 || !form || !actionInput || !idHost) return;
      const action = btn.getAttribute('data-treasury-bulk-action') || '';
      if (action === 'edit') return; // handled by the classification dialog below
      let message = btn.dataset.confirm || '';
      if (action === 'transfer') {
        // Account transfer: mandatory account + explicit confirmation with account and number of
        // transactions.
        const pick = bar.querySelector('[data-treasury-transfer-target]');
        const target = pick && pick.value !== '' && pick.selectedIndex >= 0
          ? (pick.options[pick.selectedIndex].textContent || '').trim()
          : '';
        if (target === '') {
          const hint = form.getAttribute('data-msg-transfer-target') || '';
          if (hint !== '') {
            if (typeof appConfirm === 'function') {
              await appConfirm(hint, { alert: true });
            } else {
              window.alert(hint);
            }
          }
          if (pick) pick.focus();
          return;
        }
        const template = form.getAttribute('data-msg-transfer-confirm') || '';
        if (template !== '') {
          message = template.replace(':count', String(selected)).replace(':account', target);
        }
      }
      if (message !== '') {
        const danger = action === 'delete';
        // Deletions cannot be snoozed: the 30-minute bypass would delete without asking.
        const ok = typeof appConfirm === 'function'
          ? await appConfirm(message, { danger, snooze: !danger })
          : window.confirm(message);
        if (!ok) return;
      }
      if (action === 'transfer') {
        // Account transfer: classic submission of the form (no fetch), so the result is always shown in the
        // first note with the outcome message.
        const targetPick = bar.querySelector('[data-treasury-transfer-target]');
        const targetHidden = form.querySelector('[data-treasury-transfer-hidden]');
        if (targetPick instanceof HTMLSelectElement && targetHidden instanceof HTMLInputElement) {
          targetHidden.value = targetPick.value;
        }
        actionInput.value = 'transfer';
        fillSelectionInputs();
        form.hidden = false;
        form.requestSubmit();
        return;
      }
      const body = new FormData(form);
      body.set('action', action);
      body.append('ajax', '1');
      appendSelectionToBody(body);
      try {
        const res = await fetch(form.getAttribute('action') || '', {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          // Server-side error (e.g. different accounts): show it without reloading the page.
          const message = data && typeof data.message === 'string' ? data.message : '';
          if (message !== '') {
            if (typeof appConfirm === 'function') {
              await appConfirm(message, { alert: true });
            } else {
              window.alert(message);
            }
            return;
          }
          throw new Error('ajax failed');
        }
        if (action === 'approve') {
          ids.forEach((id) => {
            approveRow(id);
          });
          applyTotals(data.totals);
          dropPending(ids.length);
        } else if (action === 'delete') {
          ids.forEach((id) => {
            root.querySelector(`[data-treasury-row="${id}"]`)?.remove();
          });
        }
        selectAllFiltered = 0;
        checkboxes.forEach((cb) => {
          cb.checked = false;
        });
        sync();
      } catch (err) {
        // Fallback: classic form submit (full reload) when AJAX is not available.
        actionInput.value = action;
        fillSelectionInputs();
        form.hidden = false;
        form.requestSubmit();
      }
    });
  });

  // ── Bulk classification (“Modifica selezionati”) ────────────────────────────────────────────
  // The sheet mirrors the movement form for the fields that make sense in bulk. An empty value
  // means “keep”, `__none__` clears the field, and the overwrite is confirmed with a summary of
  // what is about to change and how many movements it touches.
  const editDialog = document.querySelector('[data-treasury-bulk-edit-dialog]');
  if (editDialog instanceof HTMLDialogElement && form instanceof HTMLFormElement) {
    const summary = editDialog.querySelector('[data-treasury-bulk-edit-summary]');
    const accountSelect = editDialog.querySelector('[data-treasury-bulk-edit-account]');
    const categorySelect = editDialog.querySelector('[data-treasury-bulk-edit-category]');
    const methodSelect = editDialog.querySelector('[data-treasury-bulk-edit-method]');
    const runtsSelect = editDialog.querySelector('[data-treasury-bulk-edit-runts]');
    const budgetSelect = editDialog.querySelector('[data-treasury-bulk-edit-budget]');
    const budgetHint = editDialog.querySelector('[data-treasury-bulk-edit-budget-hint]');
    const runtsHint = editDialog.querySelector('[data-treasury-bulk-edit-runts-hint]');
    let budgetSelectSourceHtml = budgetSelect instanceof HTMLSelectElement ? budgetSelect.innerHTML : '';
    const descriptionToggle = editDialog.querySelector('[data-treasury-bulk-edit-description-toggle]');
    const descriptionBlock = editDialog.querySelector('[data-treasury-bulk-edit-description-block]');
    const descriptionField = editDialog.querySelector('[data-treasury-bulk-edit-description]');
    const notesToggle = editDialog.querySelector('[data-treasury-bulk-edit-notes-toggle]');
    const notesBlock = editDialog.querySelector('[data-treasury-bulk-edit-notes-block]');
    const notesField = editDialog.querySelector('[data-treasury-bulk-edit-notes]');
    const counterpartyToggle = editDialog.querySelector('[data-treasury-bulk-edit-counterparty-toggle]');
    const counterpartyBlock = editDialog.querySelector('[data-treasury-bulk-edit-counterparty-block]');
    const memberSelect = editDialog.querySelector('[data-treasury-bulk-edit-member]');
    const beneficiaryField = editDialog.querySelector('[data-treasury-bulk-edit-beneficiary]');
    const beneficiaryClear = editDialog.querySelector('[data-treasury-bulk-edit-beneficiary-clear]');
    const applyBtn = editDialog.querySelector('[data-treasury-bulk-edit-apply]');
    const msg = (key) => editDialog.getAttribute(key) || '';
    const selectLabel = (select) => {
      if (!(select instanceof HTMLSelectElement) || select.value === '') return '';
      return (select.selectedOptions[0]?.textContent || '').trim();
    };
    const resetCounterparty = () => {
      if (memberSelect instanceof HTMLSelectElement) memberSelect.value = '';
      if (beneficiaryField instanceof HTMLInputElement) {
        beneficiaryField.value = '';
        beneficiaryField.disabled = false;
      }
      if (beneficiaryClear instanceof HTMLInputElement) {
        beneficiaryClear.checked = false;
        beneficiaryClear.disabled = false;
      }
    };
    // A linked member and a free-text supplier exclude each other (same rule as the movement
    // sheet): picking one clears the other, so the bulk edit can never store both.
    const syncCounterparty = () => {
      const memberPicked = memberSelect instanceof HTMLSelectElement && memberSelect.value !== '';
      if (beneficiaryField instanceof HTMLInputElement) {
        beneficiaryField.disabled = memberPicked;
        if (memberPicked) beneficiaryField.value = '';
      }
      if (beneficiaryClear instanceof HTMLInputElement) {
        beneficiaryClear.disabled = memberPicked;
        if (memberPicked) beneficiaryClear.checked = false;
      }
    };
    memberSelect?.addEventListener('change', syncCounterparty);
    beneficiaryField?.addEventListener('input', () => {
      if (!(beneficiaryField instanceof HTMLInputElement) || !(memberSelect instanceof HTMLSelectElement)) return;
      if (beneficiaryField.value.trim() !== '' && memberSelect.value !== '') {
        memberSelect.value = '';
      }
    });
    beneficiaryClear?.addEventListener('change', () => {
      if (!(beneficiaryClear instanceof HTMLInputElement) || !(memberSelect instanceof HTMLSelectElement)) return;
      if (beneficiaryClear.checked) memberSelect.value = '';
    });
    const reset = () => {
      [accountSelect, categorySelect, methodSelect, runtsSelect, budgetSelect].forEach((select) => {
        if (select instanceof HTMLSelectElement) {
          select.value = '';
          select.disabled = false;
        }
      });
      if (budgetHint instanceof HTMLElement) {
        budgetHint.hidden = true;
        budgetHint.textContent = '';
      }
      if (runtsHint instanceof HTMLElement) {
        runtsHint.hidden = true;
        runtsHint.textContent = '';
      }
      if (notesToggle instanceof HTMLInputElement) notesToggle.checked = false;
      if (descriptionToggle instanceof HTMLInputElement) descriptionToggle.checked = false;
      if (counterpartyToggle instanceof HTMLInputElement) counterpartyToggle.checked = false;
      if (descriptionBlock instanceof HTMLElement) descriptionBlock.hidden = true;
      if (notesBlock instanceof HTMLElement) notesBlock.hidden = true;
      if (counterpartyBlock instanceof HTMLElement) counterpartyBlock.hidden = true;
      resetCounterparty();
      if (descriptionField instanceof HTMLTextAreaElement) {
        descriptionField.value = '';
        descriptionField.disabled = true;
      }
      if (notesField instanceof HTMLTextAreaElement) {
        notesField.value = '';
        notesField.disabled = true;
      }
      if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = false;
    };
    // Years of the selection. The loaded rows carry their own year; with “all filtered” the rows
    // still in flight cannot, so the ledger filter is the only truthful source — and when it does
    // not narrow the list to a single exercise, the years are unknown and must be treated as mixed.
    const selectedYears = () => {
      const years = new Set();
      if (selectAllFiltered > 0) {
        const params = new URLSearchParams(window.location.search);
        const filterYear = (params.get('year') || '').trim();
        if (/^\d{4}$/.test(filterYear)) {
          years.add(filterYear);
          return years;
        }
        const from = (params.get('from') || '').trim();
        const to = (params.get('to') || '').trim();
        if (/^\d{4}-\d{2}-\d{2}$/.test(from) && /^\d{4}-\d{2}-\d{2}$/.test(to)
          && from.slice(0, 4) === to.slice(0, 4)) {
          years.add(from.slice(0, 4));
        }
        return years;
      }
      selectedIds().forEach((id) => {
        const row = root.querySelector(`[data-treasury-row="${id}"]`);
        const year = row instanceof HTMLElement ? String(row.getAttribute('data-movement-year') || '').trim() : '';
        if (/^\d{4}$/.test(year)) years.add(year);
      });
      return years;
    };
    const showYearHint = (el, key) => {
      if (!(el instanceof HTMLElement)) return;
      el.hidden = false;
      el.textContent = msg(key);
    };
    const hideYearHint = (el) => {
      if (!(el instanceof HTMLElement)) return;
      el.hidden = true;
      el.textContent = '';
    };
    // The cost centre belongs to the preventivo of one exercise and the Model D line to the
    // year-end report of one exercise: with movements of different years they cannot be applied,
    // so both fields are disabled and say why (the server would have to guess, or remap them).
    // A single exercise also narrows the cost-centre list to that year.
    const syncBulkYearScopedFields = () => {
      const years = selectedYears();
      const singleYear = years.size === 1;
      if (budgetSelect instanceof HTMLSelectElement) {
        // Rebuilt from the server markup every time the dialog opens: the previous selection may
        // have pruned whole years away.
        if (budgetSelectSourceHtml !== '') budgetSelect.innerHTML = budgetSelectSourceHtml;
        [...budgetSelect.querySelectorAll('optgroup')].forEach((group) => {
          const options = [...group.querySelectorAll('option')];
          // “Nessun centro di costo / progetto” (and every other year-less entry) is valid on any
          // exercise: it must survive both the single-year pruning and the multi-year reset below.
          const yearScoped = options.some((option) => String(option.dataset.year || '').trim() !== '');
          if (!yearScoped) {
            if (!singleYear) group.remove();
            return;
          }
          if (!singleYear) {
            group.remove();
            return;
          }
          const year = [...years][0];
          const keep = options.filter((option) => {
            const optionYear = String(option.dataset.year || '').trim();
            if (optionYear !== '') return optionYear === year;
            return group.label.trim().startsWith(`${year} `) || group.label.trim() === year;
          });
          if (keep.length === 0) {
            group.remove();
            return;
          }
          options.forEach((option) => {
            if (!keep.includes(option)) option.remove();
          });
        });
        budgetSelect.value = '';
        budgetSelect.disabled = !singleYear;
      }
      if (runtsSelect instanceof HTMLSelectElement) {
        if (!singleYear) runtsSelect.value = '';
        runtsSelect.disabled = !singleYear;
      }
      if (singleYear) {
        hideYearHint(budgetHint);
        hideYearHint(runtsHint);
        return;
      }
      showYearHint(budgetHint, 'data-msg-budget-mixed-years');
      showYearHint(runtsHint, 'data-msg-runts-mixed-years');
    };
    bar.querySelector('[data-treasury-bulk-action="edit"]')?.addEventListener('click', () => {
      if (selectionCount() === 0) return;
      reset();
      syncBulkYearScopedFields();
      if (summary instanceof HTMLElement) {
        summary.textContent = msg('data-msg-summary').replace(':count', String(selectionCount()));
      }
      editDialog.showModal();
    });
    editDialog.querySelector('[data-treasury-bulk-edit-cancel]')?.addEventListener('click', () => editDialog.close());
    counterpartyToggle?.addEventListener('change', () => {
      if (!(counterpartyToggle instanceof HTMLInputElement)) return;
      if (counterpartyBlock instanceof HTMLElement) counterpartyBlock.hidden = !counterpartyToggle.checked;
      if (!counterpartyToggle.checked) resetCounterparty();
      syncCounterparty();
      if (counterpartyToggle.checked && memberSelect instanceof HTMLElement) memberSelect.focus();
    });
    descriptionToggle?.addEventListener('change', () => {
      if (!(descriptionToggle instanceof HTMLInputElement)) return;
      if (descriptionBlock instanceof HTMLElement) descriptionBlock.hidden = !descriptionToggle.checked;
      if (descriptionField instanceof HTMLTextAreaElement) descriptionField.disabled = !descriptionToggle.checked;
      if (descriptionToggle.checked && descriptionField instanceof HTMLTextAreaElement) descriptionField.focus();
    });
    notesToggle?.addEventListener('change', () => {
      if (!(notesToggle instanceof HTMLInputElement)) return;
      if (notesBlock instanceof HTMLElement) notesBlock.hidden = !notesToggle.checked;
      if (notesField instanceof HTMLTextAreaElement) notesField.disabled = !notesToggle.checked;
      if (notesToggle.checked && notesField instanceof HTMLTextAreaElement) notesField.focus();
    });
    applyBtn?.addEventListener('click', async () => {
      if (selectionCount() === 0) {
        editDialog.close();
        return;
      }
      const chosen = [];
      const push = (label, value) => {
        if (label !== '' && value !== '') chosen.push(`${label}: ${value}`);
      };
      push(msg('data-msg-account'), selectLabel(accountSelect));
      push(msg('data-msg-category'), selectLabel(categorySelect));
      push(msg('data-msg-method'), selectLabel(methodSelect));
      push(msg('data-msg-runts'), selectLabel(runtsSelect));
      push(msg('data-msg-budget'), selectLabel(budgetSelect));
      const description = descriptionToggle instanceof HTMLInputElement && descriptionToggle.checked
        && descriptionField instanceof HTMLTextAreaElement
        ? descriptionField.value.trim()
        : '';
      if (descriptionToggle instanceof HTMLInputElement && descriptionToggle.checked) {
        push(msg('data-msg-description'), description !== '' ? description : '—');
      }
      const notes = notesToggle instanceof HTMLInputElement && notesToggle.checked
        && notesField instanceof HTMLTextAreaElement
        ? notesField.value.trim()
        : '';
      if (notesToggle instanceof HTMLInputElement && notesToggle.checked) {
        push(msg('data-msg-notes'), notes !== '' ? notes : '—');
      }
      // Counterparty: member and supplier are exclusive, so the summary shows the one in force.
      const counterpartyOn = counterpartyToggle instanceof HTMLInputElement && counterpartyToggle.checked;
      const memberPicked = memberSelect instanceof HTMLSelectElement && memberSelect.value !== '';
      const beneficiary = counterpartyOn && beneficiaryField instanceof HTMLInputElement
        ? beneficiaryField.value.trim()
        : '';
      const clearBeneficiary = counterpartyOn && beneficiaryClear instanceof HTMLInputElement
        && beneficiaryClear.checked
        && !memberPicked;
      if (memberPicked) {
        push(msg('data-msg-member'), selectLabel(memberSelect));
      } else if (beneficiary !== '') {
        push(msg('data-msg-beneficiary'), beneficiary);
      } else if (clearBeneficiary) {
        push(msg('data-msg-beneficiary'), '—');
      }
      if (chosen.length === 0) {
        const none = msg('data-msg-none');
        if (none !== '') {
          if (typeof appConfirm === 'function') await appConfirm(none, { alert: true });
          else window.alert(none);
        }
        return;
      }
      const message = msg('data-msg-confirm')
        .replace(':changes', chosen.join(' · '))
        .replace(':count', String(selectionCount()));
      const ok = typeof appConfirm === 'function' ? await appConfirm(message) : window.confirm(message);
      if (!ok) return;

      const body = new FormData(form);
      body.set('action', 'update');
      body.append('ajax', '1');
      appendSelectionToBody(body);
      const setValue = (key, select) => {
        body.set(key, select instanceof HTMLSelectElement ? select.value : '');
      };
      setValue('account', accountSelect);
      setValue('category', categorySelect);
      setValue('payment_method', methodSelect);
      setValue('runts_line', runtsSelect);
      setValue('budget_item_id', budgetSelect);
      body.set('description', description);
      body.set('description_action', descriptionToggle instanceof HTMLInputElement && descriptionToggle.checked ? 'replace' : 'keep');
      body.set('notes', notes);
      body.set('notes_action', notesToggle instanceof HTMLInputElement && notesToggle.checked ? 'replace' : 'keep');
      body.set('member_id', counterpartyOn && memberPicked && memberSelect instanceof HTMLSelectElement ? memberSelect.value : '');
      body.set('beneficiary', counterpartyOn && !memberPicked ? beneficiary : '');
      body.set('beneficiary_action', clearBeneficiary ? 'clear' : 'keep');
      if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = true;
      try {
        const res = await fetch(form.getAttribute('action') || '', {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          body,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = false;
          const error = data && typeof data.message === 'string' ? data.message : '';
          if (error !== '') {
            if (typeof appConfirm === 'function') await appConfirm(error, { alert: true });
            else window.alert(error);
            return;
          }
          throw new Error('bulk update failed');
        }
        if (Number(data.count || 0) === 0) {
          if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = false;
          const none = msg('data-msg-none');
          if (none !== '') {
            if (typeof appConfirm === 'function') await appConfirm(none, { alert: true });
            else window.alert(none);
          }
          return;
        }
        editDialog.close();
        // Many rows changed at once: a reload keeps the ledger, the totals and the badges honest.
        window.location.reload();
      } catch (err) {
        if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = false;
        const fallback = msg('data-msg-none');
        if (fallback !== '') {
          if (typeof appConfirm === 'function') await appConfirm(fallback, { alert: true });
          else window.alert(fallback);
        }
      }
    });
  }
}

/**
 * Copy of the “select all” question. The labels live in `messages.php` and reach the page through
 * a layout meta, so no language is hardcoded here.
 */
function bulkSelectAllCopy() {
  if (bulkSelectAllCopy._cache) return bulkSelectAllCopy._cache;
  let copy = {};
  try {
    copy = JSON.parse(document.querySelector('meta[name="bulk-select-messages"]')?.content || '{}') || {};
  } catch (err) {
    copy = {};
  }
  bulkSelectAllCopy._cache = copy;
  return copy;
}

/**
 * “Select all” when the list is still loading (infinite scroll): the browser only knows the rows
 * already painted. Ask whether the operator means every filtered row or just the visible ones.
 *
 * @param {number} visible rows currently on screen
 * @param {number} total rows matching the filters
 * @returns {Promise<'all'|'visible'|''>} the choice, '' when cancelled
 */
async function askBulkSelectAll(visible, total) {
  const copy = bulkSelectAllCopy();
  const fill = (template) => String(template || '')
    .replace(':visible', String(visible))
    .replace(':total', String(total));
  const text = fill(copy.text);
  if (typeof appChoose !== 'function') {
    // No in-app dialog available: keep the conservative behaviour (visible rows only), never
    // silently widen the selection to rows the operator cannot see.
    return 'visible';
  }
  const choice = await appChoose(text, [
    { id: 'visible', label: fill(copy.visible), kind: 'ghost' },
    { id: 'all', label: fill(copy.all), kind: 'primary' },
  ]);
  return choice === 'all' || choice === 'visible' ? choice : '';
}

/**
 * Current list state as query pairs, exactly the filters the server rendered (paging excluded):
 * the bulk endpoints resolve “all filtered” with the same conditions as the list.
 *
 * @returns {Array<[string,string]>}
 */
function currentListFilterPairs() {
  const pairs = [];
  new URLSearchParams(window.location.search).forEach((value, key) => {
    if (value === '' || key === 'page' || key === 'select_all') return;
    pairs.push([key, value]);
  });
  return pairs;
}

function initMembersList() {
  const root = document.querySelector('[data-members-list]');
  if (!root) return;

  const bulkBar = root.querySelector('[data-members-bulk-bar]');
  const bulkCount = root.querySelector('[data-members-bulk-count]');
  const bulkForm = document.querySelector('[data-members-bulk-form]');
  const bulkActionInput = bulkForm?.querySelector('[data-members-bulk-action-input]');
  const bulkIdHost = bulkForm?.querySelector('[data-members-bulk-id-host]');
  const selectAll = root.querySelector('[data-members-select-all]');
  const checkboxes = () => [...root.querySelectorAll('[data-member-select]')];
  const collectDialog = document.querySelector('[data-member-collect-dialog]');
  const collectForm = collectDialog?.querySelector('[data-member-collect-form]');
  const collectName = collectDialog?.querySelector('[data-member-collect-name]');
  const collectAmount = collectDialog?.querySelector('[data-member-collect-amount]');
  const emailDialog = document.querySelector('[data-members-bulk-email-dialog]');
  const emailSubject = emailDialog?.querySelector('[data-members-bulk-email-subject]');
  const emailBody = emailDialog?.querySelector('[data-members-bulk-email-body]');

  const selectedIds = () =>
    checkboxes().filter((cb) => cb.checked).map((cb) => cb.value);

  // “Select all” on a list that is still loading: 0 = only the rows on screen, > 0 = the whole
  // filtered set. In the second case the bulk form posts the filters, not the ids: the server
  // resolves them (a list of thousands of ids would not even fit the form limits).
  let selectAllFiltered = 0;
  const selectionCount = () => (selectAllFiltered > 0 ? selectAllFiltered : selectedIds().length);
  const filteredTotal = () => Math.max(0, Number(root.getAttribute('data-members-total') || '0'));

  const syncBulkBar = () => {
    const ids = selectedIds();
    const boxes = checkboxes();
    const phantom = selectAllFiltered > 0;
    const open = phantom || ids.length > 0;
    if (bulkBar) {
      bulkBar.classList.toggle('is-open', open);
      bulkBar.setAttribute('aria-hidden', open ? 'false' : 'true');
    }
    if (bulkCount) bulkCount.textContent = String(phantom ? selectAllFiltered : ids.length);
    if (selectAll) {
      selectAll.indeterminate = !phantom && ids.length > 0 && ids.length < boxes.length;
      selectAll.checked = phantom || (boxes.length > 0 && ids.length === boxes.length);
    }
  };

  root.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.matches('[data-member-select]')) {
      // Unchecking one row after “all filtered” means “everything except this one”: the server-side
      // scope can no longer express that, so the selection falls back to the visible ids.
      if (selectAllFiltered > 0 && !target.checked) selectAllFiltered = 0;
      syncBulkBar();
    }
  });
  selectAll?.addEventListener('change', async () => {
    if (!selectAll.checked) {
      selectAllFiltered = 0;
      checkboxes().forEach((cb) => {
        cb.checked = false;
      });
      syncBulkBar();
      return;
    }
    const total = filteredTotal();
    const visible = checkboxes().length;
    let scope = 'visible';
    if (total > visible && visible > 0) {
      const choice = await askBulkSelectAll(visible, total);
      if (choice === '') {
        selectAll.checked = false;
        syncBulkBar();
        return;
      }
      scope = choice;
    }
    checkboxes().forEach((cb) => {
      cb.checked = true;
    });
    selectAllFiltered = scope === 'all' ? total : 0;
    syncBulkBar();
  });

  const submitBulk = (action, extra = {}) => {
    if (!bulkForm || !bulkActionInput || !bulkIdHost) return;
    const ids = selectedIds();
    if (selectionCount() === 0) return;
    bulkActionInput.value = action;
    bulkIdHost.replaceChildren();
    if (selectAllFiltered > 0) {
      const flag = document.createElement('input');
      flag.type = 'hidden';
      flag.name = 'select_all';
      flag.value = '1';
      bulkIdHost.appendChild(flag);
      currentListFilterPairs().forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        bulkIdHost.appendChild(input);
      });
    } else {
      ids.forEach((id) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'member_ids[]';
        input.value = id;
        bulkIdHost.appendChild(input);
      });
    }
    if (extra.subject !== undefined && bulkForm.querySelector('[data-members-bulk-subject]')) {
      bulkForm.querySelector('[data-members-bulk-subject]').value = extra.subject;
    }
    if (extra.body !== undefined && bulkForm.querySelector('[data-members-bulk-body]')) {
      bulkForm.querySelector('[data-members-bulk-body]').value = extra.body;
    }
    bulkForm.hidden = false;
    bulkForm.requestSubmit();
  };

  root.querySelectorAll('[data-members-bulk-action]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const action = btn.getAttribute('data-members-bulk-action') || '';
      if (action === 'group_email') {
        emailDialog?.showModal?.();
        return;
      }
      if (action === 'mass_renewal' || action === 'delete') {
        const message = btn.dataset.confirm || '';
        if (message !== '') {
          const danger = action === 'delete';
          // Deletions cannot be snoozed: the 30-minute bypass would delete without asking.
          const ok = typeof appConfirm === 'function'
            ? await appConfirm(message, { danger, snooze: !danger })
            : window.confirm(message);
          if (!ok) return;
        }
      }
      submitBulk(action);
    });
  });

  emailDialog?.querySelector('[data-members-bulk-email-cancel]')?.addEventListener('click', () => emailDialog.close());
  emailDialog?.querySelector('[data-members-bulk-email-send]')?.addEventListener('click', () => {
    const subject = (emailSubject?.value || '').trim();
    const body = (emailBody?.value || '').trim();
    if (!subject || !body) return;
    emailDialog.close();
    submitBulk('group_email', { subject, body });
  });

  root.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const btn = target.closest('[data-member-collect]');
    if (!btn || !root.contains(btn)) return;
    const id = btn.getAttribute('data-member-id') || '';
    const name = btn.getAttribute('data-member-name') || '';
    const balance = btn.getAttribute('data-member-balance') || '0';
    const base = root.getAttribute('data-members-base') || '/members';
    if (!collectForm || !collectDialog) return;
    collectForm.action = `${base}/${id}/payments`;
    if (collectName) collectName.textContent = name;
    if (collectAmount) collectAmount.value = balance;
    collectDialog.showModal();
  });

  collectDialog?.querySelector('[data-member-collect-cancel]')?.addEventListener('click', () => collectDialog.close());

  // Members feed: five rows are already rendered; the next page starts loading as soon as the
  // footer gets near the viewport (and again after every batch while it stays near). The footer
  // shows a spinner, a loaded/total progress bar and the counting text.
  const infiniteSentinel = root.querySelector('[data-members-infinite-sentinel]');
  const infiniteStatus = root.querySelector('[data-members-infinite-status]');
  const infiniteProgress = root.querySelector('[data-endless-progress]');
  const membersTableBody = root.querySelector('.members-table tbody');
  const membersPager = root.querySelector('.list-pager');
  const infiniteTotal = Math.max(0, Number(root.getAttribute('data-members-total') || '0'));
  const infiniteMoreTemplate = root.getAttribute('data-msg-infinite-more') || '';
  const infiniteLoadingTemplate = root.getAttribute('data-msg-infinite-loading') || '';
  const infiniteDoneTemplate = root.getAttribute('data-msg-infinite-done') || '';
  let nextPage = Math.max(1, Number(root.getAttribute('data-members-page') || '1')) + 1;
  const totalPages = Math.max(1, Number(root.getAttribute('data-members-pages') || '1'));
  let infiniteLoading = false;
  let infiniteDone = nextPage > totalPages;
  const loadedRows = () => (membersTableBody ? membersTableBody.querySelectorAll('tr').length : 0);
  const remainingRows = () => Math.max(0, infiniteTotal - loadedRows());
  const fillCounts = (template) => template
    .replace(':loaded', String(loadedRows()))
    .replace(':total', String(infiniteTotal));
  const setInfiniteStatus = (text) => {
    if (!(infiniteStatus instanceof HTMLElement)) return;
    infiniteStatus.textContent = text || '';
    infiniteStatus.hidden = !text;
  };
  const setProgress = () => {
    if (!(infiniteProgress instanceof HTMLElement)) return;
    const pct = infiniteTotal > 0 ? Math.min(100, Math.round((loadedRows() / infiniteTotal) * 100)) : 0;
    infiniteProgress.style.width = pct + '%';
  };
  const setInfiniteState = (state) => {
    if (!(infiniteSentinel instanceof HTMLElement)) return;
    infiniteSentinel.classList.toggle('is-loading', state === 'loading');
    infiniteSentinel.classList.toggle('is-done', state === 'done');
    infiniteSentinel.classList.toggle('is-error', state === 'error');
  };
  const nearViewport = () => {
    if (!(infiniteSentinel instanceof HTMLElement)) return false;
    return infiniteSentinel.getBoundingClientRect().top <= window.innerHeight + 900;
  };
  const showRemainingMembers = () => {
    setProgress();
    if (remainingRows() <= 0) {
      setInfiniteStatus('');
      return;
    }
    setInfiniteStatus(fillCounts(infiniteMoreTemplate));
  };
  const showMembersDone = () => {
    infiniteDone = true;
    setProgress();
    if (membersPager) membersPager.classList.add('is-hidden');
    setInfiniteState('done');
    setInfiniteStatus(fillCounts(infiniteDoneTemplate));
  };
  const loadMoreMembers = async () => {
    if (infiniteLoading || infiniteDone || !membersTableBody || !infiniteSentinel) return;
    infiniteLoading = true;
    setInfiniteState('loading');
    setInfiniteStatus(fillCounts(infiniteLoadingTemplate));
    try {
      const target = new URL(root.getAttribute('data-members-infinite-url') || window.location.pathname, window.location.origin);
      target.search = new URLSearchParams(window.location.search).toString();
      target.searchParams.set('page', String(nextPage));
      const response = await fetch(target.toString(), {
        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
        credentials: 'same-origin'
      });
      if (!response.ok) throw new Error('feed');
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const feedBody = doc.querySelector('.members-table tbody');
      if (!feedBody) throw new Error('feed');
      const rows = [...feedBody.querySelectorAll('tr')];
      if (rows.length === 0) {
        showMembersDone();
      } else {
        rows.forEach((row) => membersTableBody.appendChild(document.importNode(row, true)));
        nextPage += 1;
        if (typeof initDocumentRowLinks === 'function') initDocumentRowLinks(membersTableBody);
        // Whole filtered set selected: rows arriving from the feed belong to it and are shown as
        // selected, like the ones already on screen.
        if (selectAllFiltered > 0) {
          checkboxes().forEach((cb) => {
            cb.checked = true;
          });
        }
        syncBulkBar();
        if (nextPage > totalPages || remainingRows() <= 0) {
          showMembersDone();
        } else {
          setInfiniteState('');
          showRemainingMembers();
          // The footer can still sit inside the preload zone after the append: the observer
          // would not fire again (no state change), so keep the feed going until it moves away.
          if (nearViewport()) setTimeout(() => loadMoreMembers(), 120);
        }
      }
    } catch (error) {
      infiniteDone = true;
      root.classList.remove('is-infinite');
      if (membersPager) membersPager.classList.remove('is-hidden');
      setInfiniteState('error');
      setInfiniteStatus(root.getAttribute('data-msg-infinite-error') || '');
    } finally {
      infiniteLoading = false;
    }
  };

  if (infiniteSentinel && membersTableBody && membersPager) {
    root.classList.add('is-infinite');
    if (infiniteDone) {
      showMembersDone();
    } else {
      setInfiniteState('');
      showRemainingMembers();
      if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver((entries) => {
          if (entries.some((entry) => entry.isIntersecting)) loadMoreMembers();
        }, { rootMargin: '900px 0px' });
        observer.observe(infiniteSentinel);
      } else {
        infiniteSentinel.addEventListener('click', loadMoreMembers);
        infiniteSentinel.setAttribute('role', 'button');
        infiniteSentinel.tabIndex = 0;
      }
      // Scroll fallback: the observer only fires on state changes, the feed must keep loading
      // while the footer is close to the viewport.
      window.addEventListener('scroll', () => {
        if (nearViewport()) loadMoreMembers();
      }, { passive: true });
      if (nearViewport()) loadMoreMembers();
    }
  }

  root.querySelectorAll('[data-enrollment-dropzone]').forEach((form) => {
    if (!(form instanceof HTMLFormElement) || form.dataset.dropBound === '1') return;
    form.dataset.dropBound = '1';
    const ui = form.querySelector('.member-enrollment-dropzone-ui');
    const input = form.querySelector('[data-enrollment-file]');
    const nameEl = form.querySelector('[data-enrollment-file-name]');
    const syncName = () => {
      if (!(input instanceof HTMLInputElement) || !(nameEl instanceof HTMLElement)) return;
      const file = input.files && input.files[0];
      if (!file) {
        nameEl.hidden = true;
        nameEl.textContent = '';
        return;
      }
      nameEl.hidden = false;
      nameEl.textContent = file.name;
    };
    input?.addEventListener('change', syncName);
    if (!(ui instanceof HTMLElement)) return;
    ['dragenter', 'dragover'].forEach((evt) => {
      ui.addEventListener(evt, (e) => {
        e.preventDefault();
        e.stopPropagation();
        ui.classList.add('is-dragover');
      });
    });
    ['dragleave', 'drop'].forEach((evt) => {
      ui.addEventListener(evt, (e) => {
        e.preventDefault();
        e.stopPropagation();
        ui.classList.remove('is-dragover');
      });
    });
    ui.addEventListener('drop', (e) => {
      if (!(e instanceof DragEvent) || !(input instanceof HTMLInputElement)) return;
      const file = e.dataTransfer?.files?.[0];
      if (!file) return;
      const dt = new DataTransfer();
      dt.items.add(file);
      input.files = dt.files;
      syncName();
    });
  });

  syncBulkBar();
}

/**
 * Endless lists: append the next batch while scrolling, like a social feed.
 * A container opts in with `data-endless-list` + `data-endless-url|page|pages|target`;
 * grouped lists (the treasury ledger) also pass `data-endless-groups` and
 * `data-endless-groups-container`, so a new page can add rows to an existing group or
 * introduce a new one. The classic pager stays in the HTML as a no-JS fallback and is
 * hidden by CSS while the feed is active.
 */
function initEndlessLists() {
  document.querySelectorAll('[data-endless-list]').forEach((root) => {
    if (root.dataset.endlessBound === '1') return;
    root.dataset.endlessBound = '1';

    const sentinel = root.querySelector('[data-endless-sentinel]');
    const status = root.querySelector('[data-endless-status]');
    const pager = root.querySelector('.list-pager');
    if (!sentinel) return;

    const targetSelector = root.getAttribute('data-endless-target') || 'tbody';
    const groupSelector = root.getAttribute('data-endless-groups') || '';
    const groupsContainerSelector = root.getAttribute('data-endless-groups-container') || '';
    const groupsContainer = groupsContainerSelector !== ''
      ? root.querySelector(groupsContainerSelector)
      : (groupSelector !== '' ? (root.querySelector(groupSelector)?.parentElement || null) : null);
    let nextPage = Math.max(1, Number(root.getAttribute('data-endless-page') || '1')) + 1;
    const totalPages = Math.max(1, Number(root.getAttribute('data-endless-pages') || '1'));
    let done = nextPage > totalPages;
    let loading = false;
    const total = Math.max(0, Number(root.getAttribute('data-endless-total') || '0'));
    const progress = root.querySelector('[data-endless-progress]');
    const moreTemplate = root.getAttribute('data-msg-endless-more') || '';
    const loadingTemplate = root.getAttribute('data-msg-endless-loading') || '';
    const doneTemplate = root.getAttribute('data-msg-endless-done') || '';
    const countRows = () => [...root.querySelectorAll(targetSelector)]
      .reduce((sum, el) => sum + el.querySelectorAll('tr').length, 0);
    const remainingRows = () => Math.max(0, total - countRows());

    const setStatus = (text) => {
      if (!(status instanceof HTMLElement)) return;
      status.textContent = text || '';
      status.hidden = !text;
    };
    const setProgress = () => {
      if (!(progress instanceof HTMLElement)) return;
      const pct = total > 0 ? Math.min(100, Math.round((countRows() / total) * 100)) : 0;
      progress.style.width = pct + '%';
    };
    const fillCounts = (template) => template
      .replace(':loaded', String(countRows()))
      .replace(':total', String(total));
    const setState = (state) => {
      if (!(sentinel instanceof HTMLElement)) return;
      sentinel.classList.toggle('is-loading', state === 'loading');
      sentinel.classList.toggle('is-done', state === 'done');
      sentinel.classList.toggle('is-error', state === 'error');
    };
    const nearViewport = () => {
      if (!(sentinel instanceof HTMLElement)) return false;
      return sentinel.getBoundingClientRect().top <= window.innerHeight + 900;
    };
    const showRemaining = () => {
      setProgress();
      if (remainingRows() <= 0) {
        setStatus('');
        return;
      }
      setStatus(fillCounts(moreTemplate));
    };
    const showDone = () => {
      done = true;
      setProgress();
      if (pager) pager.classList.add('is-hidden');
      setState('done');
      setStatus(fillCounts(doneTemplate));
    };
    if (done) {
      showDone();
      return;
    }

    const appendRows = (from, to) => {
      [...from.querySelectorAll('tr')].forEach((row) => {
        to.appendChild(document.importNode(row, true));
      });
    };

    const loadMore = async () => {
      if (loading || done) return;
      loading = true;
      setState('loading');
      setStatus(fillCounts(loadingTemplate));
      try {
        const url = new URL(root.getAttribute('data-endless-url') || window.location.pathname, window.location.origin);
        url.search = new URLSearchParams(window.location.search).toString();
        url.searchParams.set('page', String(nextPage));
        const response = await fetch(url.toString(), {
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
          credentials: 'same-origin'
        });
        if (!response.ok) throw new Error('endless');
        const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
        let appended = false;

        if (groupSelector !== '') {
          const fetchedGroups = [...doc.querySelectorAll(groupSelector)];
          if (fetchedGroups.length > 0 && groupsContainer) {
            fetchedGroups.forEach((group) => {
              const key = group.getAttribute('data-endless-group') || '';
              const current = [...root.querySelectorAll(groupSelector)]
                .find((el) => (el.getAttribute('data-endless-group') || '') === key);
              if (current) {
                const currentBody = current.querySelector(targetSelector);
                const nextBody = group.querySelector(targetSelector);
                if (currentBody && nextBody && nextBody.querySelectorAll('tr').length > 0) {
                  appendRows(nextBody, currentBody);
                  appended = true;
                }
              } else {
                // A category seen for the first time on this page: add its whole group.
                groupsContainer.appendChild(document.importNode(group, true));
                appended = true;
              }
            });
          }
        } else {
          const currentTarget = root.querySelector(targetSelector);
          const nextTarget = doc.querySelector(targetSelector);
          if (currentTarget && nextTarget && nextTarget.querySelectorAll('tr').length > 0) {
            appendRows(nextTarget, currentTarget);
            appended = true;
          }
        }

        if (!appended) {
          showDone();
        } else {
          nextPage += 1;
          if (nextPage > totalPages || remainingRows() <= 0) {
            showDone();
          } else {
            setState('');
            showRemaining();
            if (nearViewport()) setTimeout(() => loadMore(), 120);
          }
          if (typeof initDocumentRowLinks === 'function') initDocumentRowLinks(root);
          root.dispatchEvent(new CustomEvent('socly:rows-appended', { bubbles: true }));
        }
      } catch (error) {
        done = true;
        root.classList.remove('is-infinite');
        if (pager) pager.classList.remove('is-hidden');
        setState('error');
        setStatus(root.getAttribute('data-msg-endless-error') || '');
      } finally {
        loading = false;
      }
    };

    // The post-save highlight can ask for the next batch even before the sentinel enters the
    // viewport (the row may be further down the current sort).
    root.addEventListener('socly:endless-load-more', () => loadMore());

    root.classList.add('is-infinite');
    if (done) {
      showDone();
      return;
    }
    setState('');
    showRemaining();
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver((entries) => {
        if (entries.some((entry) => entry.isIntersecting)) loadMore();
      }, { rootMargin: '900px 0px' });
      observer.observe(sentinel);
    } else {
      sentinel.addEventListener('click', loadMore);
      sentinel.setAttribute('role', 'button');
      sentinel.tabIndex = 0;
    }
    window.addEventListener('scroll', () => {
      if (nearViewport()) loadMore();
    }, { passive: true });
    if (nearViewport()) loadMore();
  });
}

/**
 * After a save the ledger comes back with `?highlight=<id>`: scroll to that movement and let it
 * blink. When the row is not in the loaded batch yet (endless feed), the next pages are requested
 * one at a time; the attempt cap stops an unrelated filter from walking the whole archive.
 */
function initTreasuryHighlights() {
  const params = new URLSearchParams(window.location.search);
  const raw = params.get('highlight') || '';
  const id = Number(raw);
  if (raw === '' || !Number.isFinite(id) || id < 1) return;
  const selector = `tr[data-treasury-row="${id}"]`;
  const list = document.querySelector('[data-treasury-list]');
  let attempts = 0;
  let done = false;

  const forgetParam = () => {
    params.delete('highlight');
    const query = params.toString();
    window.history.replaceState(
      null,
      '',
      window.location.pathname + (query !== '' ? `?${query}` : '') + window.location.hash
    );
  };

  const flash = (row) => {
    if (done) return;
    done = true;
    row.classList.add('is-flashing');
    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
    window.setTimeout(() => row.classList.remove('is-flashing'), 5200);
    forgetParam();
  };

  const seek = () => {
    if (done) return;
    const row = document.querySelector(selector);
    if (row instanceof HTMLElement) {
      flash(row);
      return;
    }
    if (!(list instanceof HTMLElement) || attempts >= 40) return;
    attempts += 1;
    list.dispatchEvent(new CustomEvent('socly:endless-load-more'));
  };

  seek();
  list?.addEventListener('socly:rows-appended', seek);
}

function personNameCase(raw) {
  const name = String(raw || '').trim().replace(/\s+/g, ' ');
  if (!name) return '';
  const lower = name.toLocaleLowerCase('it-IT');
  return lower.replace(/(^|[\s\-'])(\p{L})/gu, (_, sep, ch) => sep + ch.toLocaleUpperCase('it-IT'));
}

function initPersonNameCase(root = document) {
  const scope = root && root.querySelectorAll ? root : document;
  const selector = [
    '[data-first-name]',
    '[data-last-name]',
    '[data-people-first]',
    '[data-people-last]',
    '[data-cf-dialog-first]',
    '[data-cf-dialog-last]',
  ].join(', ');

  const apply = (input) => {
    if (!(input instanceof HTMLInputElement) || input.disabled || input.readOnly) return;
    const next = personNameCase(input.value);
    if (next === input.value) return;
    input.value = next;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
  };

  scope.querySelectorAll(selector).forEach((input) => {
    if (!(input instanceof HTMLInputElement) || input.dataset.personNameCaseBound === '1') return;
    input.dataset.personNameCaseBound = '1';
    input.addEventListener('blur', () => apply(input));
    input.closest('form')?.addEventListener('submit', () => apply(input), { capture: true });
  });
}

/**
 * Add-on tablet kiosk: the profile step reuses the member-form behaviours (name casing,
 * phone/email hints, place lookup and the fiscal-code autocompute) without pulling in the
 * member wizard, photo capture or leave guard.
 */
function initKioskProfileForm() {
  document.querySelectorAll('[data-cf-form]').forEach((form) => {
    if (form.dataset.kioskCfBound === '1') return;
    form.dataset.kioskCfBound = '1';
    initPersonNameCase(form);
    initPhoneInputs(form);
    initEmailValidation(form);
    initPlaceSuggest(form);
    initFiscalCodeAuto(form);
  });
}

function initMemberForm() {
  const form = document.querySelector('[data-member-form]');
  if (!form) {
    return;
  }
  initPersonNameCase(form);
  initPhoneInputs(form);
  initEmailValidation(form);
  initPhotoCapture(form);
  initPhotoGenderPlaceholder(form);
  initPlaceSuggest(form);
  initFiscalCodeAuto(form);
  initMemberLeaveGuard(form);
  initEnrollmentPad(form);
  initEnrollmentOtp(form);
}

function photoGenderFromValue(raw) {
  const gender = String(raw || '').trim().toUpperCase();
  if (gender === 'F') return 'f';
  return 'm';
}

function photoPlaceholderUrl(form, gender) {
  const base = (form?.dataset?.photoAvatarBase || '/assets/img/avatars').replace(/\/$/, '');
  const file = gender === 'f' ? 'placeholder-female.svg' : 'placeholder-male.svg';
  // Versioned URL: after an update the browser must not keep the previous silhouette.
  const version = String(form?.dataset?.photoAvatarVersion || '').trim();
  const suffix = version === '' ? '' : `?v=${encodeURIComponent(version)}`;
  return `${base}/${file}${suffix}`;
}

function ensurePhotoPlaceholderLayer(el, form, gender, active = true) {
  const layer = document.createElement('span');
  layer.className = active ? 'photo-ph-layer is-active' : 'photo-ph-layer';
  layer.setAttribute('aria-hidden', 'true');
  layer.style.backgroundImage = `url("${photoPlaceholderUrl(form, gender)}")`;
  el.appendChild(layer);
  return layer;
}

function seedPhotoPlaceholder(el, form, gender) {
  if (!(el instanceof HTMLElement)) return;
  el.querySelectorAll('.photo-ph-layer').forEach((node) => node.remove());
  ensurePhotoPlaceholderLayer(el, form, gender, true);
  el.dataset.photoGender = gender;
}

function crossfadePhotoPlaceholder(el, form, gender) {
  if (!(el instanceof HTMLElement)) return;
  const prev = el.dataset.photoGender || 'm';
  if (prev === gender) {
    if (!el.querySelector('.photo-ph-layer')) {
      seedPhotoPlaceholder(el, form, gender);
    }
    return;
  }

  let current = el.querySelector('.photo-ph-layer.is-active');
  if (!(current instanceof HTMLElement)) {
    seedPhotoPlaceholder(el, form, prev);
    current = el.querySelector('.photo-ph-layer.is-active');
  }
  if (!(current instanceof HTMLElement)) return;

  if (el._photoGenderTimer) {
    window.clearTimeout(el._photoGenderTimer);
    el._photoGenderTimer = null;
  }
  // Drop any unfinished incoming layers.
  el.querySelectorAll('.photo-ph-layer:not(.is-active)').forEach((node) => node.remove());

  const next = ensurePhotoPlaceholderLayer(el, form, gender, false);
  // Double rAF so the browser registers opacity:0 before transitioning to 1.
  window.requestAnimationFrame(() => {
    window.requestAnimationFrame(() => {
      next.classList.add('is-active');
      current.classList.remove('is-active');
      const cleanup = () => {
        if (current.isConnected) current.remove();
        el.dataset.photoGender = gender;
        el._photoGenderTimer = null;
      };
      current.addEventListener('transitionend', cleanup, { once: true });
      el._photoGenderTimer = window.setTimeout(cleanup, 650);
    });
  });
}

function applyPhotoGenderPlaceholder(form, genderRaw, { animate = true } = {}) {
  if (!(form instanceof HTMLElement)) return;
  const gender = photoGenderFromValue(genderRaw);
  const reduceMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
  const targets = [...form.querySelectorAll('[data-photo-placeholder].photo-placeholder, .photo-placeholder[data-photo-placeholder]')];
  // Tessera placeholder (may lack data-photo-placeholder in older markup).
  form.querySelectorAll('[data-tessera-photo-placeholder]').forEach((el) => {
    if (el instanceof HTMLElement && !targets.includes(el)) targets.push(el);
  });

  targets.forEach((el) => {
    if (!(el instanceof HTMLElement)) return;
    if (!animate || reduceMotion) {
      seedPhotoPlaceholder(el, form, gender);
      return;
    }
    crossfadePhotoPlaceholder(el, form, gender);
  });
}

function preloadPhotoPlaceholders(form) {
  ['m', 'f'].forEach((gender) => {
    const img = new Image();
    img.src = photoPlaceholderUrl(form, gender);
  });
}

function initPhotoGenderPlaceholder(form) {
  if (!(form instanceof HTMLElement) || form.dataset.photoGenderBound === '1') return;
  form.dataset.photoGenderBound = '1';
  preloadPhotoPlaceholders(form);
  const genderSelect = form.querySelector('[data-gender-input]');
  const sync = (animate = true) => {
    const value = genderSelect instanceof HTMLSelectElement || genderSelect instanceof HTMLInputElement
      ? genderSelect.value
      : '';
    applyPhotoGenderPlaceholder(form, value, { animate });
  };
  // `change` only — `input` would fire twice and cancel the fade.
  genderSelect?.addEventListener('change', () => sync(true));
  sync(false);
}

/**
 * Signature pad outside the member form (add-on kiosk pages). The pad is a
 * reusable component: bind every remaining [data-enrollment-pad] exactly once.
 */
function initStandaloneEnrollmentPads() {
  document.querySelectorAll('[data-enrollment-pad]').forEach((pad) => {
    if (pad.dataset.padBound === '1') return;
    const form = pad.closest('form') || pad.parentElement;
    if (form) initEnrollmentPad(form);
  });
}

function initEnrollmentPad(form) {
  const pad = form.querySelector('[data-enrollment-pad]');
  if (!pad) return;
  if (pad.dataset.padBound === '1') return;
  pad.dataset.padBound = '1';
  const canvas = pad.querySelector('[data-sign-canvas]');
  const input = pad.querySelector('[data-sign-input]');
  const clearBtn = pad.querySelector('[data-sign-clear]');
  if (!canvas || !input) return;

  const ctx = canvas.getContext('2d');
  let drawing = false;
  let dirty = false;
  let lastCssW = 0;
  let lastCssH = 0;

  const paintBlank = (cssW, cssH) => {
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    const ratio = window.devicePixelRatio || 1;
    ctx.setTransform(ratio, 0, 0, ratio, 0, 0);
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#1a1a1a';
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, cssW, cssH);
  };

  const resize = ({ force = false } = {}) => {
    const rect = canvas.getBoundingClientRect();
    const cssW = Math.floor(rect.width);
    const cssH = Math.floor(rect.height);
    // Panel still hidden / not laid out — wait until visible.
    if (cssW < 20 || cssH < 20) {
      return false;
    }
    if (!force && cssW === lastCssW && cssH === lastCssH && canvas.width > 0) {
      return true;
    }
    const ratio = window.devicePixelRatio || 1;
    const snapshot = dirty ? canvas.toDataURL('image/png') : '';
    canvas.width = Math.max(1, Math.floor(cssW * ratio));
    canvas.height = Math.max(1, Math.floor(cssH * ratio));
    lastCssW = cssW;
    lastCssH = cssH;
    paintBlank(cssW, cssH);
    if (snapshot) {
      const img = new Image();
      img.onload = () => {
        ctx.drawImage(img, 0, 0, cssW, cssH);
        input.value = canvas.toDataURL('image/png');
      };
      img.src = snapshot;
    } else {
      input.value = '';
      dirty = false;
    }
    return true;
  };

  resize();
  window.addEventListener('resize', () => resize());
  if (typeof ResizeObserver !== 'undefined') {
    const ro = new ResizeObserver(() => resize());
    ro.observe(pad);
  }
  form.addEventListener('wizard:step', () => {
    requestAnimationFrame(() => {
      requestAnimationFrame(() => resize({ force: true }));
    });
  });

  const pos = (e) => {
    const r = canvas.getBoundingClientRect();
    const t = e.touches ? e.touches[0] : e;
    const scaleX = r.width ? (lastCssW || r.width) / r.width : 1;
    const scaleY = r.height ? (lastCssH || r.height) / r.height : 1;
    return {
      x: (t.clientX - r.left) * scaleX,
      y: (t.clientY - r.top) * scaleY,
    };
  };
  const start = (e) => {
    if (!resize()) return;
    drawing = true;
    const p = pos(e);
    ctx.beginPath();
    ctx.moveTo(p.x, p.y);
    e.preventDefault();
  };
  const move = (e) => {
    if (!drawing) return;
    const p = pos(e);
    ctx.lineTo(p.x, p.y);
    ctx.stroke();
    dirty = true;
    e.preventDefault();
  };
  const end = () => {
    if (!drawing) return;
    drawing = false;
    if (dirty) {
      input.value = canvas.toDataURL('image/png');
      input.setCustomValidity('');
    }
  };

  canvas.addEventListener('mousedown', start);
  canvas.addEventListener('mousemove', move);
  window.addEventListener('mouseup', end);
  canvas.addEventListener('touchstart', start, { passive: false });
  canvas.addEventListener('touchmove', move, { passive: false });
  canvas.addEventListener('touchend', end);
  clearBtn?.addEventListener('click', () => {
    dirty = false;
    input.value = '';
    resize({ force: true });
  });

  form.addEventListener('submit', () => {
    if (!dirty || !input.value) {
      input.setCustomValidity(input.validationMessage || 'required');
    }
  });
}

function initEnrollmentOtp(form) {
  const wrap = form.querySelector('[data-enrollment-otp]');
  if (!wrap) return;
  const sendBtn = wrap.querySelector('[data-otp-send]');
  const status = wrap.querySelector('[data-otp-status]');
  const url = form.dataset.otpUrl;
  const csrf = form.dataset.csrf;
  sendBtn?.addEventListener('click', async () => {
    const email = form.querySelector('[name="fields[email]"]')?.value?.trim()
      || form.querySelector('input[type="email"]')?.value?.trim()
      || '';
    if (!url || !csrf) return;
    sendBtn.disabled = true;
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-TOKEN': csrf,
        },
        body: new URLSearchParams({ _token: csrf, email }),
        credentials: 'same-origin',
      });
      const data = await res.json();
      if (status) {
        status.hidden = false;
        status.textContent = data.message || data.error || '';
      }
    } catch (e) {
      if (status) {
        status.hidden = false;
        status.textContent = 'Error';
      }
    } finally {
      sendBtn.disabled = false;
    }
  });
}

function initMemberLeaveGuard(form) {
  const dialog = document.querySelector('[data-member-leave-dialog]');
  const yesBtn = dialog?.querySelector('[data-member-leave-yes]');
  const noBtn = dialog?.querySelector('[data-member-leave-no]');
  let dirty = false;
  let ready = false;
  let allowLeave = false;
  let pendingHref = '';

  window.setTimeout(() => { ready = true; }, 400);

  const markDirty = () => {
    if (ready) dirty = true;
  };

  form.addEventListener('input', markDirty, true);
  form.addEventListener('change', markDirty, true);
  form.querySelector('[data-photo-input]')?.addEventListener('change', markDirty);

  form.addEventListener('submit', () => {
    allowLeave = true;
    dirty = false;
  });

  // Browser back / tab close / reload: the native prompt protects the same state.
  window.addEventListener('beforeunload', (event) => {
    if (allowLeave || !dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });

  const askLeave = async (href) => {
    pendingHref = href || '';
    if (dialog && typeof dialog.showModal === 'function') {
      dialog.showModal();
      return;
    }
    const shared = document.querySelector('[data-leave-dialog]');
    const text = dialog?.querySelector('.member-leave-text')?.textContent?.trim()
      || shared?.getAttribute('data-msg-leave-text')
      || '';
    if (await appConfirm(text, { snooze: false })) {
      allowLeave = true;
      if (pendingHref) window.location.href = pendingHref;
    }
  };

  document.querySelectorAll('[data-member-leave]').forEach((link) => {
    link.addEventListener('click', (e) => {
      if (allowLeave || !dirty) return;
      e.preventDefault();
      askLeave(link.getAttribute('href') || '');
    });
  });

  // Also catch sidebar / other in-app links while the form is open.
  document.addEventListener('click', (e) => {
    if (allowLeave || !dirty) return;
    const link = e.target.closest?.('a[href]');
    if (!link) return;
    if (link.matches('[data-member-leave]')) return; // handled above
    if (link.hasAttribute('download') || link.getAttribute('target') === '_blank') return;
    if (link.closest('dialog')) return;
    const href = link.getAttribute('href') || '';
    if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
    // Same-page anchors / wizard internals: ignore
    try {
      const url = new URL(href, window.location.origin);
      if (url.pathname === window.location.pathname && url.search === window.location.search) {
        return;
      }
    } catch (_) {
      return;
    }
    e.preventDefault();
    askLeave(href);
  });

  yesBtn?.addEventListener('click', () => {
    allowLeave = true;
    dirty = false;
    dialog?.close();
    if (pendingHref) {
      window.location.href = pendingHref;
    }
  });

  noBtn?.addEventListener('click', () => {
    pendingHref = '';
    dialog?.close();
  });

  dialog?.addEventListener('cancel', (e) => {
    e.preventDefault();
    pendingHref = '';
    dialog.close();
  });
}

function initLeaveGuards(scope = document) {
  // Shared server-rendered dialog (partials/leave_guard_dialog): the JS carries no UI strings.
  const dialog = document.querySelector('[data-leave-dialog]');
  const fallbackText = dialog?.getAttribute('data-msg-leave-text') || '';
  const fallbackSave = dialog?.getAttribute('data-msg-leave-save') || '';
  const fallbackStay = dialog?.getAttribute('data-msg-leave-stay') || '';

  const openDialog = (guard, href) => {
    guard.pendingHref = href || '';
    if (!dialog || typeof dialog.showModal !== 'function') return false;
    // Several guarded forms can live on one page (settings): never stack or re-open the dialog.
    if (dialog.open) return true;
    dialog.__leaveGuard = guard;
    dialog.showModal();
    return true;
  };

  if (dialog && dialog.dataset.leaveBound !== '1') {
    dialog.dataset.leaveBound = '1';
    dialog.querySelector('[data-leave-save]')?.addEventListener('click', () => {
      const guard = dialog.__leaveGuard;
      dialog.__leaveGuard = null;
      guard?.submitAndLeave();
    });
    dialog.querySelector('[data-leave-discard]')?.addEventListener('click', () => {
      const guard = dialog.__leaveGuard;
      dialog.__leaveGuard = null;
      if (!guard) return;
      dialog.close();
      guard.allowLeaveTo(guard.pendingHref);
    });
    dialog.querySelector('[data-leave-stay]')?.addEventListener('click', () => {
      dialog.__leaveGuard = null;
      dialog.close();
    });
    dialog.addEventListener('cancel', (event) => {
      event.preventDefault();
      dialog.__leaveGuard = null;
      dialog.close();
    });
  }

  scope.querySelectorAll('form[data-leave-guard]').forEach((form) => {
    if (form.dataset.leaveGuardBound === '1' || form.hasAttribute('data-member-leave-guard') || form.hasAttribute('data-settings-autosave')) return;
    form.dataset.leaveGuardBound = '1';

    const state = {
      dirty: false,
      ready: false,
      allowLeave: false,
      pendingHref: '',
      submitAndLeave: () => {},
      allowLeaveTo: (href) => {
        state.allowLeave = true;
        state.dirty = false;
        if (href) window.location.href = href;
      },
    };
    window.setTimeout(() => { state.ready = true; }, 400);
    const markDirty = () => {
      if (state.ready) state.dirty = true;
    };
    form.addEventListener('input', markDirty, true);
    form.addEventListener('change', markDirty, true);
    const isDirty = () => state.dirty;

    const askLeave = (href) => {
      state.pendingHref = href || '';
      if (openDialog(state, href)) return;
      appConfirm(fallbackText, { confirmLabel: fallbackSave, cancelLabel: fallbackStay, snooze: false }).then((ok) => {
        if (ok) state.submitAndLeave();
      });
    };

    // "Salva" must behave like the form's own default submit: pick the first
    // non-destructive submit button so its name/value (action, send_test, …)
    // reaches the server, and never trigger a delete-style button by accident.
    const pickSubmitter = () => {
      const buttons = Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'))
        .filter((el) => !el.disabled);
      if (buttons.length === 0) return null;
      const haystack = (el) => [
        el.getAttribute('name') || '',
        el.getAttribute('value') || '',
        el.getAttribute('data-tpl-submit') || '',
        el.getAttribute('class') || '',
      ].join(' ').toLowerCase();
      const isDanger = (el) => /delete|remove|destroy|elimina|cancella|danger/.test(haystack(el));
      const saveish = buttons.find((el) => /^(save|salva|store)$/.test(
        (el.getAttribute('data-tpl-submit') || el.getAttribute('value') || '').toLowerCase()
      ));
      return saveish || buttons.find((el) => !isDanger(el)) || null;
    };

    // Close the guard before submitting: while a modal <dialog> is open the
    // form is inert, so a blocked submission (invalid required fields, or a
    // page handler cancelling it) would show no bubble and no focus — the
    // "Save" click would look like it does nothing.
    const submitAndLeave = () => {
      state.allowLeave = true;
      if (dialog?.open) dialog.close();
      const submitter = pickSubmitter();
      if (submitter) {
        // Faithful "press the form's own save button": it runs the button's
        // click handlers (e.g. data-tpl-submit fills the hidden action field)
        // and sends its name/value with the request.
        submitter.click();
      } else if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
      } else {
        form.submit();
      }
      // Still on the page => the browser blocked the submit or a handler
      // cancelled it: surface the native messages and re-arm the guard.
      window.setTimeout(() => {
        if (!form.isConnected) return;
        state.allowLeave = false;
        if (typeof form.reportValidity === 'function' && !form.checkValidity()) {
          form.reportValidity();
        }
      }, 180);
    };
    state.submitAndLeave = submitAndLeave;

    form.addEventListener('submit', (event) => {
      // confirm_summary / other handlers may preventDefault and await a dialog: do not disarm the
      // guard on that cancelled submit, or a later navigation can prompt a second “conferma”.
      if (event.defaultPrevented) return;
      state.allowLeave = true;
      state.dirty = false;
    });
    document.addEventListener('click', (event) => {
      if (state.allowLeave || !isDirty()) return;
      const link = event.target.closest?.('a[href]');
      if (!link || link.closest('dialog') || link.target === '_blank' || link.hasAttribute('download')) return;
      const href = link.getAttribute('href') || '';
      if (!href || href.startsWith('#') || href.startsWith('javascript:')) return;
      try {
        const url = new URL(href, window.location.href);
        if (url.href === window.location.href) return;
      } catch (_) {
        return;
      }
      event.preventDefault();
      askLeave(href);
    });
    // Browser back / tab close / reload: the native prompt protects the same state.
    // The setup wizard posts its steps with form.submit() after preventDefault(), so no `submit`
    // event reaches us: its own `data-leaving` marker is what keeps this prompt away from a step
    // the wizard is deliberately saving (otherwise every step asked "Vuoi uscire dal sito?").
    window.addEventListener('beforeunload', (event) => {
      if (state.allowLeave || form.dataset.leaving === '1' || !isDirty()) return;
      event.preventDefault();
      event.returnValue = '';
    });
  });
}

function initPhoneInputs(scope = document) {
  scope.querySelectorAll('[data-phone-field]').forEach((field) => {
    if (field.dataset.phoneBound === '1') return;
    field.dataset.phoneBound = '1';

    const dialSelect = field.querySelector('[data-phone-dial]');
    const input = field.querySelector('[data-phone-input]');
    if (!input) return;

    // Unwrap legacy validity wrappers that break the dial + number flex row.
    const staleWrap = input.closest('.setup-input-validity');
    if (staleWrap && field.contains(staleWrap) && staleWrap.parentNode === field) {
      staleWrap.querySelectorAll('.setup-input-validity-mark').forEach((mark) => mark.remove());
      while (staleWrap.firstChild) {
        field.insertBefore(staleWrap.firstChild, staleWrap);
      }
      staleWrap.remove();
    }

    const invalidMsg = input.dataset.invalid || '';
    const defaultDial = (input.dataset.defaultDial || '39').replace(/\D/g, '') || '39';

    const decorateDial = () => {
      if (!dialSelect) return;
      const opt = dialSelect.options[dialSelect.selectedIndex];
      const flag = opt?.dataset?.flag || '';
      dialSelect.style.backgroundImage = flag ? `url("${flag}")` : '';
    };

    dialSelect?.addEventListener('change', () => {
      decorateDial();
      validate();
    });
    decorateDial();

    const nationalDigits = (dial, raw) => stripDialFromNational(raw, dial).replace(/\D/g, '');

    const validate = () => {
      const dial = dialSelect?.value || defaultDial;
      let national = stripDialFromNational(input.value, dial);
      national = formatNationalPhone(dial, national);
      input.value = national;
      const ok = national === '' || isValidPhone(dial, national);
      input.classList.toggle('input-valid', national !== '' && ok);
      input.classList.toggle('input-invalid', national !== '' && !ok);
      // Do not wrap with setup-input-validity: reparenting breaks focus and the dial flex row.
      if (national !== '' && !ok) {
        input.setCustomValidity(invalidMsg || 'Invalid phone');
      } else {
        input.setCustomValidity('');
      }
    };

    const syncCombined = () => {
      const dial = dialSelect?.value || defaultDial;
      const digits = nationalDigits(dial, input.value);
      if (digits === '') {
        input.dataset.combinedPhone = '';
        return;
      }
      // Compact E.164 for storage / SMS (no spaces or punctuation).
      input.dataset.combinedPhone = `+${String(dial).replace(/\D/g, '')}${digits}`;
    };

    input.addEventListener('blur', () => {
      validate();
      syncCombined();
    });
    input.addEventListener('change', () => {
      validate();
      syncCombined();
    });
    input.addEventListener('input', () => {
      input.setCustomValidity('');
      input.classList.remove('input-valid', 'input-invalid');
    });

    field.closest('form')?.addEventListener('submit', () => {
      validate();
      syncCombined();
      const dial = String(dialSelect?.value || defaultDial).replace(/\D/g, '');
      const digits = nationalDigits(dial, input.value);
      input.value = digits === '' ? '' : (input.dataset.combinedPhone || `+${dial}${digits}`);
    }, { capture: true });

    if (input.value.trim() !== '') {
      validate();
      syncCombined();
    }
  });

  // Legacy bare inputs (no dial wrapper)
  scope.querySelectorAll('[data-phone-input]').forEach((input) => {
    if (input.closest('[data-phone-field]')) return;
    if (input.dataset.phoneLegacyBound === '1') return;
    input.dataset.phoneLegacyBound = '1';
    const invalidMsg = input.dataset.invalid || '';
    const validate = () => {
      input.value = formatNationalPhone('39', stripDialFromNational(input.value, '39'));
      const value = input.value.trim();
      const ok = value === '' || isValidPhone('39', value);
      input.classList.toggle('input-valid', value !== '' && ok);
      input.classList.toggle('input-invalid', value !== '' && !ok);
      input.setCustomValidity(value !== '' && !ok ? (invalidMsg || 'Invalid phone') : '');
      if (value !== '' && ok) paintSetupValidity(input, 'ok');
      else if (value !== '') paintSetupValidity(input, 'err', invalidMsg || 'Invalid phone');
      else paintSetupValidity(input, '');
    };
    input.addEventListener('blur', validate);
    input.addEventListener('change', validate);
    if (input.value.trim() !== '') validate();
  });
}

const PHONE_DIAL_CODES = [
  '351', '353', '358', '359', '370', '371', '372', '373', '375', '380', '385', '386', '387', '389', '420', '421',
  '49', '43', '41', '33', '34', '44', '39', '32', '31', '48', '36', '40', '30', '381', '382', '355', '46', '47',
  '45', '354', '90', '7', '1', '52', '55', '54', '56', '57', '51', '61', '64', '81', '86', '82', '91', '65', '852',
  '886', '971', '966', '972', '20', '27', '212', '216',
];

function stripDialFromNational(raw, dial) {
  let value = String(raw || '').trim();
  if (!value) return '';
  const code = String(dial || '39').replace(/\D/g, '');
  value = value.replace(/[^\d+\s]/g, '');
  if (value.startsWith('+')) {
    const digits = value.replace(/\D/g, '');
    for (const prefix of PHONE_DIAL_CODES) {
      if (digits.startsWith(prefix) && digits.length > prefix.length + 3) {
        return digits.slice(prefix.length).replace(/(\d{3,4})(?=\d)/g, '$1 ').trim();
      }
    }
  }
  if (value.startsWith('00')) {
    const digits = value.replace(/\D/g, '').slice(2);
    for (const prefix of PHONE_DIAL_CODES) {
      if (digits.startsWith(prefix) && digits.length > prefix.length + 3) {
        return digits.slice(prefix.length).replace(/(\d{3,4})(?=\d)/g, '$1 ').trim();
      }
    }
  }
  const digits = value.replace(/\D/g, '');
  if (code && digits.startsWith(code) && digits.length > code.length + 3) {
    return digits.slice(code.length).replace(/(\d{3,4})(?=\d)/g, '$1 ').trim();
  }
  return value.replace(/\D/g, '').replace(/(\d{3,4})(?=\d)/g, '$1 ').trim();
}

function formatNationalPhone(dial, raw) {
  const code = String(dial || '39').replace(/\D/g, '') || '39';
  let digits = stripDialFromNational(raw, code).replace(/\D/g, '');
  if (!digits) return '';
  if (code === '39') {
    if (digits.startsWith('3') && digits.length >= 9) {
      return digits.replace(/^(\d{3})(\d{3})(\d+)$/, '$1 $2 $3');
    }
    if (digits.length >= 6) {
      return digits.replace(/^(\d{2,4})(\d{0,3})(\d*)$/, (_, a, b, c) => [a, b, c].filter(Boolean).join(' '));
    }
  }
  return digits.replace(/(\d{3,4})(?=\d)/g, '$1 ').trim();
}

function isValidPhone(dial, raw) {
  const code = String(dial || '39').replace(/\D/g, '') || '39';
  const digits = stripDialFromNational(raw, code).replace(/\D/g, '');
  if (!digits || digits.length < 4 || digits.length > 14) return false;
  if (code === '39') {
    return /^(?:3\d{8,9}|0\d{5,10})$/.test(digits);
  }
  return /^\d{4,14}$/.test(digits);
}

function isValidItalianPhone(raw) {
  return isValidPhone('39', raw);
}

function formatItalianPhone(raw) {
  const national = stripDialFromNational(raw, '39');
  return national === '' ? '' : `+39 ${formatNationalPhone('39', national)}`;
}

function uploadLogoWithProgress(url, formData, csrf, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', url);
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
    xhr.upload.onprogress = (event) => {
      if (event.lengthComputable && typeof onProgress === 'function') {
        onProgress(event.loaded / event.total);
      }
    };
    xhr.onload = () => {
      let data = {};
      try {
        data = JSON.parse(xhr.responseText || '{}');
      } catch (err) {
        reject(err);
        return;
      }
      if (xhr.status >= 200 && xhr.status < 300 && data.ok) {
        resolve(data);
        return;
      }
      reject(new Error(typeof data.error === 'string' ? data.error : 'upload failed'));
    };
    xhr.onerror = () => reject(new Error('upload failed'));
    xhr.send(formData);
  });
}

function initEmailValidation(scope) {
  scope.querySelectorAll('[data-email-input]').forEach((input) => {
    const hint = scope.querySelector('[data-email-hint]');
    const validate = () => {
      const value = input.value.trim();
      const ok = value === '' || /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value);
      input.classList.toggle('input-valid', value !== '' && ok);
      input.classList.toggle('input-invalid', value !== '' && !ok);
      if (hint) {
        hint.textContent = value && !ok ? 'Email non valida' : '';
      }
    };
    input.addEventListener('blur', validate);
    input.addEventListener('input', () => input.classList.remove('input-valid', 'input-invalid'));
  });
}

function initPhotoLightbox(form) {
  if (!(form instanceof HTMLElement) || form.dataset.photoLightboxBound === '1') return;
  form.dataset.photoLightboxBound = '1';

  let dialog = document.querySelector('[data-photo-lightbox]');
  if (!(dialog instanceof HTMLDialogElement)) {
    dialog = document.createElement('dialog');
    dialog.className = 'photo-lightbox';
    dialog.setAttribute('data-photo-lightbox', '');
    dialog.innerHTML = `
      <div class="photo-lightbox-shell">
        <button type="button" class="photo-lightbox-close" data-photo-lightbox-close aria-label="">×</button>
        <img class="photo-lightbox-img" data-photo-lightbox-img alt="">
      </div>
    `;
    document.body.appendChild(dialog);
  }

  const imgEl = dialog.querySelector('[data-photo-lightbox-img]');
  const closeBtn = dialog.querySelector('[data-photo-lightbox-close]');
  const closeLabel = form.dataset.photoPreviewClose
    || document.body?.dataset?.msgPhotoPreviewClose
    || 'Chiudi anteprima';
  if (closeBtn instanceof HTMLButtonElement) {
    closeBtn.setAttribute('aria-label', closeLabel);
  }

  const close = () => {
    if (typeof dialog.close === 'function' && dialog.open) {
      dialog.close();
    }
  };

  const open = (src) => {
    if (!(imgEl instanceof HTMLImageElement) || !src) return;
    imgEl.src = src;
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    }
  };

  form.addEventListener('click', (event) => {
    const trigger = event.target instanceof Element
      ? event.target.closest('[data-photo-lightbox-open]')
      : null;
    if (!trigger || !form.contains(trigger)) return;
    event.preventDefault();
    const preview = trigger.querySelector('.photo-preview') || (trigger.matches('img.photo-preview') ? trigger : null);
    const src = preview instanceof HTMLImageElement ? (preview.currentSrc || preview.src) : '';
    if (src) open(src);
  });

  closeBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    close();
  });
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) close();
  });
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    close();
  });
}

function initPhotoCapture(form) {
  const input = form.querySelector('[data-photo-input]');
  const captureInput = form.querySelector('[data-camera-capture]');
  const dialog = document.querySelector('[data-camera-dialog]');
  const openBtn = form.querySelector('[data-camera-open]');
  const closeBtn = document.querySelector('[data-camera-close]');
  const shotBtn = document.querySelector('[data-camera-shot]');
  const video = document.querySelector('[data-camera-video]');
  const canvas = document.querySelector('[data-camera-canvas]');
  const errorBox = form.querySelector('[data-camera-error]');
  const hint = form.querySelector('[data-photo-hint]');
  const invalidMsg = (input?.dataset.invalid || hint?.dataset.invalid || '').trim()
    || 'Foto non valida (JPG, PNG o WEBP, max 3 MB).';
  const maxBytes = Number(input?.dataset.maxBytes || 3 * 1024 * 1024);
  const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  let stream = null;

  const isMobileLike = () => {
    const ua = navigator.userAgent || '';
    return /Android|iPhone|iPad|iPod|Mobile/i.test(ua)
      || ((navigator.maxTouchPoints || 0) > 1 && /Macintosh/i.test(ua));
  };

  const canUseLiveCamera = () => !!(
    window.isSecureContext
    && navigator.mediaDevices?.getUserMedia
    && dialog
    && video
  );

  const canUseNativeCapture = () => !!(captureInput && isMobileLike());

  const cameraAvailable = canUseLiveCamera() || canUseNativeCapture();
  if (openBtn instanceof HTMLButtonElement) {
    openBtn.hidden = !cameraAvailable;
    openBtn.setAttribute('aria-hidden', cameraAvailable ? 'false' : 'true');
  }
  if (!cameraAvailable) {
    if (hint && hint.dataset.uploadOnly) {
      hint.textContent = hint.dataset.uploadOnly;
    }
  }

  const showError = (msg) => {
    if (!errorBox) return;
    errorBox.textContent = msg || '';
    errorBox.hidden = !msg;
    errorBox.classList.toggle('is-error', !!msg);
  };

  const photoField = form.querySelector('[data-photo-field]');
  const uploadBtn = form.querySelector('[data-photo-upload-btn]');
  const removeBtn = form.querySelector('[data-photo-remove]');
  const removeFlag = form.querySelector('[data-photo-remove-flag]');

  const syncPhotoActions = (hasPhoto) => {
    if (photoField instanceof HTMLElement) {
      photoField.dataset.hasPhoto = hasPhoto ? '1' : '0';
    }
    if (uploadBtn instanceof HTMLElement) uploadBtn.hidden = !!hasPhoto;
    if (removeBtn instanceof HTMLElement) removeBtn.hidden = !hasPhoto;
    if (openBtn instanceof HTMLButtonElement) {
      const cameraOk = cameraAvailable && !hasPhoto;
      openBtn.hidden = !cameraOk;
      openBtn.setAttribute('aria-hidden', cameraOk ? 'false' : 'true');
    }
    if (input instanceof HTMLInputElement) {
      if (hasPhoto) input.removeAttribute('required');
      else if (photoField?.dataset.fieldRequired === '1') input.setAttribute('required', '');
    }
  };

  const clearPhotoPreview = () => {
    const img = form.querySelector('.photo-upload .photo-preview, .photo-field .photo-preview');
    if (img) {
      const ph = document.createElement('div');
      ph.className = 'photo-placeholder';
      ph.setAttribute('data-photo-placeholder', '');
      ph.setAttribute('aria-hidden', 'true');
      const genderSelect = form.querySelector('[data-gender-input]');
      const gender = photoGenderFromValue(
        genderSelect instanceof HTMLSelectElement || genderSelect instanceof HTMLInputElement
          ? genderSelect.value
          : ''
      );
      seedPhotoPlaceholder(ph, form, gender);
      const host = img.closest('[data-photo-lightbox-open]') || img;
      host.replaceWith(ph);
    }
    const tesseraPhoto = form.querySelector('[data-tessera-photo]');
    const tesseraPh = form.querySelector('[data-tessera-photo-placeholder]');
    const tesseraWrap = form.querySelector('[data-tessera-photo-wrap]');
    if (tesseraPhoto) {
      tesseraPhoto.removeAttribute('src');
      tesseraPhoto.hidden = true;
    }
    if (tesseraPh instanceof HTMLElement) {
      tesseraPh.hidden = false;
      const genderSelect = form.querySelector('[data-gender-input]');
      const gender = photoGenderFromValue(
        genderSelect instanceof HTMLSelectElement || genderSelect instanceof HTMLInputElement
          ? genderSelect.value
          : ''
      );
      seedPhotoPlaceholder(tesseraPh, form, gender);
    }
    tesseraWrap?.classList.add('is-empty');
    syncPhotoActions(false);
  };

  const validatePhotoFile = (file) => {
    if (!file) return '';
    if ((file.size || 0) > maxBytes) {
      return invalidMsg;
    }
    const type = String(file.type || '').toLowerCase();
    if (type && !allowedTypes.includes(type)) {
      return invalidMsg;
    }
    if (!type) {
      const name = String(file.name || '').toLowerCase();
      if (!/\.(jpe?g|png|webp)$/.test(name)) {
        return invalidMsg;
      }
    }
    return '';
  };

  const acceptPhotoFile = (file) => {
    if (!input || !file) return false;
    const err = validatePhotoFile(file);
    if (err) {
      input.value = '';
      try {
        const dt = new DataTransfer();
        input.files = dt.files;
      } catch (_) {}
      clearPhotoPreview();
      showError(err);
      input.setCustomValidity(err);
      input.classList.add('input-invalid');
      return false;
    }
    input.setCustomValidity('');
    input.classList.remove('input-invalid');
    showError('');
    return true;
  };

  const assignFile = (file) => {
    if (!input || !file) return;
    if (!acceptPhotoFile(file)) return;
    const dt = new DataTransfer();
    dt.items.add(file);
    input.files = dt.files;
    showPreview(file);
  };

  const ensurePreviewButton = (img) => {
    if (!(img instanceof HTMLImageElement)) return null;
    let btn = img.closest('[data-photo-lightbox-open]');
    if (btn) return btn;
    btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'photo-preview-btn';
    btn.setAttribute('data-photo-lightbox-open', '');
    btn.setAttribute('aria-label', form.dataset.photoPreviewOpen
      || document.body?.dataset?.msgPhotoPreviewOpen
      || 'Ingrandisci foto');
    img.replaceWith(btn);
    btn.appendChild(img);
    return btn;
  };

  const showPreview = (file) => {
    if (!file) return;
    const url = URL.createObjectURL(file);
    let img = form.querySelector('.photo-preview');
    const placeholder = form.querySelector('.photo-placeholder');
    if (!img) {
      img = document.createElement('img');
      img.className = 'photo-preview';
      img.alt = '';
      if (placeholder) placeholder.replaceWith(img);
      else form.querySelector('.photo-upload')?.prepend(img);
    }
    img.src = url;
    ensurePreviewButton(img);
    const tesseraPhoto = form.querySelector('[data-tessera-photo]');
    const tesseraPh = form.querySelector('[data-tessera-photo-placeholder]');
    const tesseraWrap = form.querySelector('[data-tessera-photo-wrap]');
    if (tesseraPhoto) {
      tesseraPhoto.src = url;
      tesseraPhoto.hidden = false;
      if (tesseraPh) tesseraPh.hidden = true;
      tesseraWrap?.classList.remove('is-empty');
    }
    if (removeFlag instanceof HTMLInputElement) removeFlag.value = '';
    syncPhotoActions(true);
  };

  initPhotoLightbox(form);
  syncPhotoActions(photoField?.dataset.hasPhoto === '1' || !!form.querySelector('.photo-preview'));

  removeBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    if (input instanceof HTMLInputElement) {
      input.value = '';
      try {
        const dt = new DataTransfer();
        input.files = dt.files;
      } catch (_) {}
      input.setCustomValidity('');
      input.classList.remove('input-invalid');
    }
    if (removeFlag instanceof HTMLInputElement) removeFlag.value = '1';
    showError('');
    clearPhotoPreview();
  });

  input?.addEventListener('change', () => {
    const file = input.files && input.files[0];
    if (!file) {
      showError('');
      input.setCustomValidity('');
      return;
    }
    if (!acceptPhotoFile(file)) return;
    showPreview(file);
  });

  captureInput?.addEventListener('change', () => {
    const file = captureInput.files && captureInput.files[0];
    if (!file) return;
    assignFile(file);
    captureInput.value = '';
  });

  const stopCamera = () => {
    if (stream) {
      stream.getTracks().forEach((t) => t.stop());
      stream = null;
    }
    if (video) video.srcObject = null;
  };

  const openNativeCamera = () => {
    if (!captureInput) return false;
    captureInput.click();
    return true;
  };

  const startLiveCamera = async () => {
    if (!canUseLiveCamera()) {
      return false;
    }
    const attempts = [
      { video: { facingMode: { ideal: 'user' } }, audio: false },
      { video: { facingMode: 'environment' }, audio: false },
      { video: true, audio: false },
    ];
    for (const constraints of attempts) {
      try {
        stream = await navigator.mediaDevices.getUserMedia(constraints);
        video.srcObject = stream;
        await video.play().catch(() => {});
        dialog.showModal();
        showError('');
        return true;
      } catch (err) {
        stopCamera();
      }
    }
    return false;
  };

  if (!cameraAvailable) {
    return;
  }

  openBtn?.addEventListener('click', async (e) => {
    e.preventDefault();
    e.stopPropagation();
    showError('');
    const live = await startLiveCamera();
    if (live) return;
    if (canUseNativeCapture()) {
      openNativeCamera();
      return;
    }
    // API present but device without camera: hide the button
    if (openBtn) openBtn.hidden = true;
    captureInput?.remove();
  });

  closeBtn?.addEventListener('click', () => {
    stopCamera();
    dialog?.close();
  });

  dialog?.addEventListener('close', stopCamera);

  shotBtn?.addEventListener('click', async () => {
    if (!video || !canvas || !input) return;
    const w = video.videoWidth || 1280;
    const h = video.videoHeight || 720;
    if (!w || !h) {
      showError(errorBox?.dataset?.notReady || '');
      return;
    }
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, w, h);
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
    if (!blob) return;
    assignFile(new File([blob], 'camera-photo.jpg', { type: 'image/jpeg' }));
    stopCamera();
    dialog.close();
  });
}

function debounce(fn, wait = 280) {
  let t;
  const wrapped = (...args) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...args), wait);
  };
  wrapped.cancel = () => clearTimeout(t);
  return wrapped;
}

function initLogoFilePickers(scope = document) {
  scope.querySelectorAll('[data-setup-logo]').forEach((root) => {
    const input = root.querySelector('[data-setup-logo-input]');
    if (!input || input.dataset.logoPickerBound === '1') return;
    input.dataset.logoPickerBound = '1';

    const uploadUrl = root.dataset.logoUploadUrl || '';
    const csrf = root.dataset.csrf || '';
    const msgFail = root.dataset.msgFail || '';
    const msgUploading = root.dataset.msgUploading || '';
    const preview = root.querySelector('[data-setup-logo-preview]');
    const img = root.querySelector('[data-setup-logo-img]');
    const removeBtn = root.querySelector('[data-setup-logo-remove]');
    const statusEl = root.querySelector('[data-setup-logo-status]');
    const progressWrap = root.querySelector('[data-setup-logo-progress]');
    const progressBar = root.querySelector('[data-setup-logo-progress-bar]');
    let uploading = false;

    const setProgress = (ratio) => {
      if (!progressWrap || !progressBar) return;
      if (ratio == null || ratio < 0) {
        progressWrap.hidden = true;
        progressBar.style.setProperty('--progress', '0%');
        return;
      }
      progressWrap.hidden = false;
      progressBar.style.setProperty('--progress', `${Math.max(0, Math.min(100, Math.round(ratio * 100)))}%`);
    };

    const setStatus = (text, isError = false) => {
      if (!statusEl) return;
      if (!text) {
        statusEl.hidden = true;
        statusEl.textContent = '';
        statusEl.classList.remove('is-error');
        return;
      }
      statusEl.hidden = false;
      statusEl.textContent = text;
      statusEl.classList.toggle('is-error', isError);
    };

    const hidePreview = () => {
      if (preview) preview.hidden = true;
      if (img) {
        img.hidden = true;
        img.removeAttribute('src');
      }
      removeBtn?.setAttribute('hidden', '');
      root.querySelector('[data-logo-remove-row]')?.setAttribute('hidden', '');
    };

    const showPreview = (url) => {
      if (!img || !preview || !url) return;
      preview.classList.add('is-loading');
      preview.hidden = false;
      img.hidden = true;
      img.onload = () => {
        img.hidden = false;
        preview.hidden = false;
        preview.classList.remove('is-loading');
        removeBtn?.removeAttribute('hidden');
        root.querySelector('[data-logo-remove-row]')?.removeAttribute('hidden');
      };
      img.onerror = () => {
        preview.classList.remove('is-loading');
        hidePreview();
      };
      img.src = url;
    };

    const applyLogoResponse = (data) => {
      const url = data.logo_url ? `${data.logo_url}?v=${Date.now()}` : '';
      if (url) {
        showPreview(url);
      } else {
        hidePreview();
      }
      // The logo changes everywhere on the page (sidebar, guest layout, organization chart): no manual
      // refresh after saving.
      syncPageLogos(data.logo_url ? String(data.logo_url) : '');
      // A manual upload is the user's own choice: it can no longer be replaced
      // by the website scan, so the badge switches to “uploaded by you”.
      paintLogoSource(url !== '');
      if (data.primary || data.accent) {
        applyBrandColors(data.primary, data.accent);
      }
    };

    const syncPageLogos = (url) => {
      const busted = url !== '' ? `${url}${url.includes('?') ? '&' : '?'}v=${Date.now()}` : '';
      document.querySelectorAll('img[data-assoc-logo]').forEach((img) => {
        if (!(img instanceof HTMLImageElement)) return;
        if (busted !== '') {
          img.src = busted;
          img.hidden = false;
        } else {
          img.removeAttribute('src');
          img.hidden = true;
        }
      });
      document.querySelectorAll('.sidebar-brand').forEach((brand) => {
        brand.classList.toggle('has-assoc-logo', busted !== '');
      });
    };

    const paintLogoSource = (isUser) => {
      if (!(root instanceof HTMLElement)) return;
      let sourceEl = root.querySelector('[data-setup-logo-source]');
      if (!isUser) {
        sourceEl?.remove();
        return;
      }
      const badgeText = root.dataset.msgLogoUserBadge || '';
      const hintText = root.dataset.msgLogoUserHint || '';
      if (!(sourceEl instanceof HTMLElement)) {
        sourceEl = document.createElement('p');
        sourceEl.className = 'setup-logo-source setup-hint';
        sourceEl.setAttribute('data-setup-logo-source', '');
        sourceEl.innerHTML = '<span class="setup-logo-source-badge"></span><span data-setup-logo-source-hint></span>';
        root.querySelector('[data-setup-logo-preview]')?.insertAdjacentElement('afterend', sourceEl);
      }
      sourceEl.classList.add('is-user');
      const badge = sourceEl.querySelector('.setup-logo-source-badge');
      if (badge && badgeText !== '') badge.textContent = badgeText;
      const hint = sourceEl.querySelector('[data-setup-logo-source-hint]');
      if (hint && hintText !== '') hint.textContent = hintText;
    };

    input.addEventListener('change', async () => {
      const file = input.files && input.files[0] ? input.files[0] : null;
      if (!file) {
        hidePreview();
        return;
      }
      if (!file.type.startsWith('image/') && !/\.svg$/i.test(file.name)) {
        setStatus(msgFail, true);
        hidePreview();
        input.value = '';
        return;
      }

      setStatus('');
      const localUrl = URL.createObjectURL(file);
      showPreview(localUrl);

      if (!uploadUrl) {
        return;
      }

      uploading = true;
      preview?.classList.add('is-uploading');
      setStatus(msgUploading);
      setProgress(0);
      try {
        const body = new FormData();
        body.set('_token', csrf);
        body.set('logo', file);
        const data = await uploadLogoWithProgress(uploadUrl, body, csrf, setProgress);
        URL.revokeObjectURL(localUrl);
        setProgress(null);
        applyLogoResponse(data);
        const savedMsg = root.dataset.msgLogoSaved || '';
        if (savedMsg !== '') {
          setStatus(savedMsg, false);
          window.setTimeout(() => setStatus(''), 2600);
        } else {
          setStatus('');
        }
      } catch (err) {
        URL.revokeObjectURL(localUrl);
        setProgress(null);
        setStatus(typeof err?.message === 'string' && err.message !== 'upload failed' ? err.message : msgFail, true);
        hidePreview();
      } finally {
        uploading = false;
        preview?.classList.remove('is-uploading');
        input.value = '';
      }
    });

    removeBtn?.addEventListener('click', async () => {
      if (uploading || !uploadUrl) return;
      uploading = true;
      removeBtn.disabled = true;
      setStatus(msgUploading);
      try {
        const body = new URLSearchParams();
        body.set('_token', csrf);
        body.set('remove', '1');
        const res = await fetch(uploadUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': csrf,
          },
          body,
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          setStatus(typeof data.error === 'string' ? data.error : msgFail, true);
          return;
        }
        if (filename) filename.textContent = noFileText;
        input.value = '';
        setStatus('');
        applyLogoResponse(data);
      } catch (err) {
        setStatus(msgFail, true);
      } finally {
        uploading = false;
        removeBtn.disabled = false;
      }
    });
  });
}

function initSettingsAssociationForms() {
  document.querySelectorAll('[data-settings-geo]').forEach((form) => {
    initPlaceSuggest(form);
    initSetupNamePairPreview(form);
  });
  document.querySelectorAll('[data-settings-brand]').forEach((scope) => {
    initSetupBrandingPalettes(scope.closest('form') || scope);
  });
  document.querySelectorAll('form[data-settings-autosave]').forEach((form) => {
    initSetupBrandingPalettes(form);
  });
  document.querySelectorAll('[data-people-list]').forEach((list) => {
    initPeopleList(list);
  });
  initSetupMemberTypes(document);
  initSetupMembershipPeriods(document);
  initSetupEnrollment(document);
}

function initLegalDocEditors(scope = document) {
  scope.querySelectorAll('[data-legal-doc-editor]').forEach((root) => {
    if (root.dataset.legalDocBound === '1') {
      return;
    }
    root.dataset.legalDocBound = '1';

    const tabs = Array.from(root.querySelectorAll('[data-legal-tab]'));
    const panels = Array.from(root.querySelectorAll('[data-legal-panel]'));
    const activate = (code) => {
      tabs.forEach((tab) => {
        const active = tab.dataset.legalTab === code;
        tab.setAttribute('aria-selected', active ? 'true' : 'false');
        tab.tabIndex = active ? 0 : -1;
      });
      panels.forEach((panel) => {
        panel.hidden = panel.dataset.legalPanel !== code;
      });
    };
    tabs.forEach((tab) => {
      tab.addEventListener('click', () => activate(tab.dataset.legalTab || 'it'));
    });

    const expandBtn = root.querySelector('[data-legal-expand]');
    const expandOpen = expandBtn?.dataset.msgExpand || 'Espandi a schermo intero';
    const expandClose = expandBtn?.dataset.msgCollapse || 'Chiudi';
    let expandAnchor = null;

    const bindFieldsToForm = (formEl) => {
      if (!(formEl instanceof HTMLFormElement)) return;
      if (!formEl.id) formEl.id = 'setup-legal-host-form';
      root.querySelectorAll('[name]').forEach((el) => {
        if (el instanceof HTMLElement) {
          el.setAttribute('form', formEl.id);
        }
      });
    };
    const unbindFieldsFromForm = () => {
      root.querySelectorAll('[name][form]').forEach((el) => {
        if (el instanceof HTMLElement) {
          el.removeAttribute('form');
        }
      });
    };

    const setExpanded = (open) => {
      if (!(expandBtn instanceof HTMLElement)) return;
      if (open) {
        const hostForm = root.closest('form');
        if (!expandAnchor) {
          expandAnchor = document.createComment('legal-doc-expand-anchor');
          root.parentNode?.insertBefore(expandAnchor, root);
        }
        bindFieldsToForm(hostForm);
        document.body.appendChild(root);
        root.classList.add('is-expanded');
        document.body.classList.add('legal-doc-expanded');
        expandBtn.setAttribute('aria-expanded', 'true');
        expandBtn.setAttribute('aria-label', expandClose);
        expandBtn.setAttribute('title', expandClose);
        const activePanel = root.querySelector('.legal-doc-panel:not([hidden]) [data-legal-textarea]');
        if (activePanel instanceof HTMLElement) activePanel.focus();
      } else {
        root.classList.remove('is-expanded');
        document.body.classList.remove('legal-doc-expanded');
        if (expandAnchor?.parentNode) {
          expandAnchor.parentNode.insertBefore(root, expandAnchor);
          expandAnchor.remove();
          expandAnchor = null;
        }
        unbindFieldsFromForm();
        expandBtn.setAttribute('aria-expanded', 'false');
        expandBtn.setAttribute('aria-label', expandOpen);
        expandBtn.setAttribute('title', expandOpen);
      }
    };

    if (expandBtn instanceof HTMLElement) {
      expandBtn.addEventListener('click', () => {
        setExpanded(!root.classList.contains('is-expanded'));
      });
      document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && root.classList.contains('is-expanded')) {
          setExpanded(false);
        }
      });
    }

    const setTabCheck = (code, on) => {
      const mark = root.querySelector(`[data-legal-tab-check="${code}"]`);
      if (mark instanceof HTMLElement) {
        mark.hidden = !on;
      }
      const tab = root.querySelector(`[data-legal-tab="${code}"]`);
      if (tab instanceof HTMLElement) {
        tab.classList.toggle('is-translated', !!on);
      }
    };

    const translateBtn = root.querySelector('[data-legal-translate]');
    const source = root.querySelector('[data-legal-textarea="it"]');
    const targetDe = root.querySelector('[data-legal-textarea="de"]');
    const targetEn = root.querySelector('[data-legal-textarea="en"]');
    if (!translateBtn || !source || !targetDe || !targetEn) {
      return;
    }

    const url = translateBtn.dataset.translateUrl || '';
    const busyMsg = translateBtn.dataset.msgBusy || '…';
    const emptyMsg = translateBtn.dataset.msgEmpty || '';
    const failMsg = translateBtn.dataset.msgFail || '';
    const timeoutMsg = translateBtn.dataset.msgTimeout || failMsg;
    // Long statutes need many chunked requests: give up after two minutes
    // instead of leaving the button spinning forever.
    const translateTimeoutMs = 120000;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
      || document.querySelector('[data-setup-form]')?.dataset?.csrf
      || '';

    translateBtn.addEventListener('click', async () => {
      const text = String(source.value || '').trim();
      if (!text) {
        if (typeof appConfirm === 'function') {
          await appConfirm(emptyMsg || failMsg, { alert: true, confirmLabel: 'OK' });
        } else {
          window.alert(emptyMsg || failMsg);
        }
        return;
      }
      const original = translateBtn.textContent;
      const controller = new AbortController();
      const timer = window.setTimeout(() => controller.abort(), translateTimeoutMs);
      translateBtn.disabled = true;
      translateBtn.classList.add('is-busy');
      translateBtn.textContent = busyMsg;
      setTabCheck('de', false);
      setTabCheck('en', false);
      try {
        for (const [target, el] of [['de', targetDe], ['en', targetEn]]) {
          const res = await fetch(url, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-Requested-With': 'XMLHttpRequest',
              'X-CSRF-Token': csrf,
            },
            credentials: 'same-origin',
            body: JSON.stringify({ text, target }),
            signal: controller.signal,
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok || !data.ok || !data.text) {
            throw new Error(data.message || failMsg);
          }
          el.value = data.text;
          el.dispatchEvent(new Event('input', { bubbles: true }));
          setTabCheck(target, true);
        }
      } catch {
        // Aborted by our own timer => the document is too long to translate.
        const failure = controller.signal.aborted ? timeoutMsg : failMsg;
        if (typeof appConfirm === 'function') {
          await appConfirm(failure, { alert: true, confirmLabel: 'OK' });
        } else {
          window.alert(failure);
        }
      } finally {
        window.clearTimeout(timer);
        translateBtn.disabled = false;
        translateBtn.classList.remove('is-busy');
        translateBtn.textContent = original;
      }
    });
  });
}

function initSettingsAutosave(scope = document) {
  const root = scope.querySelector('[data-config-accordions]');
  const busyMsg = root?.dataset.autosaveBusy || 'Saving…';
  const okMsg = root?.dataset.autosaveOk || 'Saved';
  const failMsg = root?.dataset.autosaveFail || 'Could not save';
  const agoTemplate = root?.dataset.autosaveAgo || 'Saved :time ago';
  const saveLabel = root?.dataset.saveLabel || 'Save';
  const badgeLabel = root?.dataset.autosaveBadge || 'Autosave';
  const hintLabel = root?.dataset.autosaveHint || '';

  const formatAgo = (seconds) => {
    if (seconds < 60) {
      return `${seconds}s`;
    }
    const mins = Math.floor(seconds / 60);
    return `${mins} min`;
  };

  scope.querySelectorAll('form[data-settings-autosave]').forEach((form) => {
    if (form.dataset.settingsAutosaveBound === '1') {
      return;
    }
    form.dataset.settingsAutosaveBound = '1';

    const statusEl = form.querySelector('[data-settings-autosave-status]');
    let timer = null;
    let agoTimer = null;
    let lastSavedAt = 0;

    const setStatus = (kind, text) => {
      if (!statusEl) {
        return;
      }
      statusEl.textContent = text;
      statusEl.classList.remove('is-ok', 'is-error', 'is-busy');
      if (kind) {
        statusEl.classList.add(`is-${kind}`);
      }
    };

    const updateAgo = () => {
      if (!lastSavedAt || !statusEl) {
        return;
      }
      const secs = Math.max(1, Math.floor((Date.now() - lastSavedAt) / 1000));
      setStatus('ok', agoTemplate.replace(':time', formatAgo(secs)));
    };

    const saveNow = async () => {
      window.clearTimeout(timer);
      setStatus('busy', busyMsg);
      const fd = new FormData(form);
      // The logo has its own uploader (progress + preview + inline errors): keep
      // it out of the autosave payload so the file is not sent twice.
      if (form.querySelector('[data-setup-logo][data-logo-upload-url]')) {
        fd.delete('logo');
      }
      try {
        const res = await fetch(form.action, {
          method: 'POST',
          body: fd,
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          let detail = '';
          if (data.errors && typeof data.errors === 'object') {
            const first = Object.values(data.errors).find((v) => typeof v === 'string' && v.trim() !== '');
            if (typeof first === 'string') {
              detail = first.trim();
            }
          }
          setStatus('error', detail || data.message || failMsg);
          return;
        }
        lastSavedAt = Date.now();
        setStatus('ok', okMsg);
        window.clearInterval(agoTimer);
        agoTimer = window.setInterval(updateAgo, 5000);
        updateAgo();
      } catch {
        setStatus('error', failMsg);
      }
    };

    const scheduleSave = () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(saveNow, 800);
    };

    form.addEventListener('input', scheduleSave, true);
    form.addEventListener('change', scheduleSave, true);

    // Explicit save row: autosave already runs 800ms after a change, but the
    // button makes it obvious (and lets the user save immediately).
    if (form.querySelector('[data-settings-save-row]') === null) {
      const row = document.createElement('div');
      row.className = 'settings-save-row';
      row.setAttribute('data-settings-save-row', '');
      const badge = document.createElement('span');
      badge.className = 'settings-save-badge';
      badge.textContent = badgeLabel;
      const hint = document.createElement('span');
      hint.className = 'settings-save-hint muted';
      hint.textContent = hintLabel;
      const saveBtn = document.createElement('button');
      saveBtn.type = 'button';
      saveBtn.className = 'btn btn-sm settings-save-btn';
      saveBtn.textContent = saveLabel;
      saveBtn.addEventListener('click', () => {
        saveNow();
      });
      row.append(badge, hint, saveBtn);
      form.append(row);
    }
  });
}

/**
 * Settings search: filters the sections by their visible text and shows every
 * match (across macro-areas), highlighting the matching sub-items. Clearing the
 * query restores the normal one-section view.
 */
function initSettingsSearch(scope = document) {
  const nav = scope.querySelector('[data-settings-nav]');
  const input = nav?.querySelector('[data-settings-search]');
  const emptyNote = nav?.querySelector('[data-settings-search-empty]');
  const root = nav?.querySelector('[data-config-accordions]');
  if (!(nav instanceof HTMLElement) || !(input instanceof HTMLInputElement) || !(root instanceof HTMLElement)) {
    return;
  }
  if (input.dataset.settingsSearchBound === '1') return;
  input.dataset.settingsSearchBound = '1';

  const panels = Array.from(root.querySelectorAll('[data-config-accordion]'));
  const groups = Array.from(nav.querySelectorAll('[data-settings-nav-item]'));
  const links = Array.from(nav.querySelectorAll('[data-settings-nav-link]'));
  const groupOf = (panel) => String(panel.getAttribute('data-settings-group') || '');
  const normalize = (value) => String(value || '')
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '');

  const setGroupExpanded = (group) => {
    groups.forEach((item) => {
      const key = String(item.getAttribute('data-settings-nav-item') || '');
      const on = key === group;
      item.classList.toggle('is-search-active', on);
      const controls = String(item.getAttribute('aria-controls') || '');
      const sub = controls !== '' ? document.getElementById(controls) : null;
      if (sub instanceof HTMLElement && on) sub.hidden = false;
    });
  };

  const clear = () => {
    links.forEach((link) => {
      link.hidden = false;
      link.classList.remove('is-dim');
    });
    groups.forEach((item) => item.classList.remove('is-dim', 'is-search-active'));
    if (emptyNote instanceof HTMLElement) emptyNote.hidden = true;
    document.dispatchEvent(new Event('settings:restore-view'));
  };

  const apply = () => {
    const query = normalize(input.value).trim();
    if (query === '') {
      clear();
      return;
    }
    const terms = query.split(/\s+/).filter(Boolean);
    const hits = [];
    panels.forEach((panel) => {
      // Search the visible text plus field names/ids/placeholders, so typing
      // “pec” or “smtp_host” finds the right section.
      const fields = Array.from(panel.querySelectorAll('input, select, textarea'))
        .map((field) => [field.name, field.id, field.placeholder, field.getAttribute('aria-label')].filter(Boolean).join(' '))
        .join(' ');
      const haystack = normalize(`${panel.textContent || ''} ${fields}`);
      if (terms.every((term) => haystack.includes(term))) hits.push(panel);
    });
    const hitIds = new Set(hits.map((panel) => panel.id));
    const hitGroups = new Set(hits.map(groupOf));

    // Sub-items: keep the ones with a match, dim the others.
    links.forEach((link) => {
      const id = String(link.getAttribute('data-settings-nav-link') || '');
      const on = hitIds.has(id);
      link.hidden = false;
      link.classList.toggle('is-dim', !on);
    });
    groups.forEach((item) => {
      const key = String(item.getAttribute('data-settings-nav-item') || '');
      item.classList.toggle('is-dim', !hitGroups.has(key));
    });

    if (hits.length === 0) {
      panels.forEach((panel) => { panel.hidden = true; });
      if (emptyNote instanceof HTMLElement) emptyNote.hidden = false;
      return;
    }
    if (emptyNote instanceof HTMLElement) emptyNote.hidden = true;
    // Show every matching section, grouped by macro-area, so nothing is missed.
    panels.forEach((panel) => {
      const on = hitIds.has(panel.id);
      panel.hidden = !on;
      if (on && panel instanceof HTMLDetailsElement) panel.open = true;
    });
    // Expand the sub-list of the first macro-area with hits.
    const firstGroup = groupOf(hits[0]);
    setGroupExpanded(firstGroup);
    links.forEach((link) => {
      const id = String(link.getAttribute('data-settings-nav-link') || '');
      const on = hitIds.has(id);
      link.classList.toggle('is-active', on);
      if (on) {
        link.setAttribute('aria-current', 'true');
      } else {
        link.removeAttribute('aria-current');
      }
    });
    hits[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  let timer = null;
  input.addEventListener('input', () => {
    window.clearTimeout(timer);
    timer = window.setTimeout(apply, 140);
  });
  input.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && input.value !== '') {
      input.value = '';
      clear();
    }
  });
}

function initSetupNamePairPreview(scope = document) {
  scope.querySelectorAll('[data-setup-name-pair]').forEach((root) => {
    if (root.dataset.namePairBound === '1') return;
    root.dataset.namePairBound = '1';

    const nameInput = root.querySelector('[data-setup-assoc-name]');
    const nameDeInput = root.querySelector('[data-setup-assoc-name-de]');
    const legalSelect = root.querySelector('[data-setup-legal-name]');
    const preview = root.querySelector('[data-setup-full-name-preview]');
    const legalMeaning = root.querySelector('[data-setup-legal-meaning]');
    const template = root.dataset.previewTemplate || '';
    if (!nameInput || !legalSelect || !preview || !template) return;

    const capitalizeName = (raw) => {
      const name = String(raw || '').trim();
      if (!name) return '';
      return name.charAt(0).toLocaleUpperCase('it-IT') + name.slice(1);
    };

    const syncLegalMeaning = () => {
      if (!legalMeaning) return;
      const opt = legalSelect.selectedOptions[0];
      const meaning = opt
        ? String(opt.getAttribute('data-meaning') || '').trim()
        : '';
      if (!legalSelect.value || meaning === '') {
        legalMeaning.hidden = true;
        legalMeaning.textContent = '';
        return;
      }
      legalMeaning.textContent = meaning;
      legalMeaning.hidden = false;
    };

    const sync = () => {
      const name = capitalizeName(nameInput.value);
      const nameDe = capitalizeName(nameDeInput?.value || '');
      const legal = String(legalSelect.value || '').trim().toUpperCase();
      if (!name || !legal) {
        preview.hidden = true;
        preview.textContent = '';
        return;
      }
      let display = name;
      if (nameDe && nameDe.toLocaleLowerCase('it-IT') !== name.toLocaleLowerCase('it-IT')) {
        display = `${name} / ${nameDe}`;
      }
      const hasLegal = nameContainsLegal(name, legal) || nameContainsLegal(nameDe, legal);
      const full = hasLegal ? display : `${display} ${legal}`;
      const safeName = full
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
      preview.innerHTML = template.replaceAll(
        ':name',
        `<strong class="setup-full-name-value">${safeName}</strong>`
      );
      preview.hidden = false;
    };

    nameInput.addEventListener('input', sync);
    nameInput.addEventListener('change', sync);
    nameDeInput?.addEventListener('input', sync);
    nameDeInput?.addEventListener('change', sync);
    legalSelect.addEventListener('change', () => {
      sync();
      syncLegalMeaning();
    });
    sync();
    syncLegalMeaning();
  });
}

function initSetupBrandingPalettes(root) {
  const preview = root.querySelector('[data-brand-preview]');
  const primaryInput = root.querySelector('[data-brand-color="primary"]');
  const accentInput = root.querySelector('[data-brand-color="accent"]');
  const syncPreview = () => {
    if (!primaryInput?.value && !accentInput?.value) return;
    let primary = primaryInput?.value || '';
    let accent = accentInput?.value || '';
    [primary, accent] = brandEnsureDistinctColors(primary, accent);
    if (primaryInput && primaryInput.value.toUpperCase() !== primary) {
      primaryInput.value = primary;
    }
    if (accentInput && accentInput.value.toUpperCase() !== accent) {
      accentInput.value = accent;
    }
    primaryInput?.closest('.setup-color-picker-control')?.querySelector('code')?.replaceChildren(primary);
    accentInput?.closest('.setup-color-picker-control')?.querySelector('code')?.replaceChildren(accent);
    applyBrandColors(primary, accent);
    if (preview) {
      preview.style.setProperty('--brand-primary', primary);
      preview.style.setProperty('--brand-accent', accent);
      applyReadableBrandVars(primary, accent, preview);
    }
  };
  const markSelected = () => {
    const primary = (primaryInput?.value || '').toUpperCase();
    const accent = (accentInput?.value || '').toUpperCase();
    root.querySelectorAll('[data-palette-pick]').forEach((el) => {
      const match = (el.dataset.primary || '').toUpperCase() === primary
        && (el.dataset.accent || '').toUpperCase() === accent;
      el.classList.toggle('is-selected', match);
    });
  };
  primaryInput?.addEventListener('input', () => {
    syncPreview();
    markSelected();
  });
  accentInput?.addEventListener('input', () => {
    syncPreview();
    markSelected();
  });
  root.querySelectorAll('[data-palette-pick]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const primary = btn.dataset.primary || '';
      const accent = btn.dataset.accent || '';
      if (primaryInput && primary) primaryInput.value = primary;
      if (accentInput && accent) accentInput.value = accent;
      syncPreview();
      markSelected();
    });
  });
  syncPreview();
  markSelected();
}

function nameContainsAps(name) {
  const raw = String(name || '').trim();
  if (!raw) return false;
  const upper = raw.toLocaleUpperCase('it-IT');
  if (/(?:^|[\s\-–,.;:\/(])APS(?:$|[\s\-–,.;:\/)])/.test(upper)) return true;
  if (/(?:^|[\s\-–,.;:\/(])VBO(?:$|[\s\-–,.;:\/)])/.test(upper)) return true;
  if (/associazione\s+di\s+promozione\s+sociale/i.test(raw)) return true;
  return /verein\s+zur\s+sozialen\s+f[öo]rderung/i.test(raw);
}

function nameContainsLegal(name, legal) {
  const raw = String(name || '').trim();
  const code = String(legal || '').trim().toUpperCase();
  if (!raw || !code) return false;
  if (code === 'APS') return nameContainsAps(raw);
  const upper = raw.toLocaleUpperCase('it-IT');
  const escaped = code.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  return new RegExp(`(?:^|[\\s\\-–,.;:\\/(])${escaped}(?:$|[\\s\\-–,.;:\\/)])`).test(upper);
}

function normalizeWebsiteInput(value) {
  let raw = String(value || '').trim();
  if (/\s/.test(raw)) return '';
  raw = raw.replace(/\s+/g, '').replace(/[.,;]+$/, '');
  if (!raw) return '';
  raw = raw.replace(/^(?:URL|Sito|Website)\s*[:=]\s*/i, '');
  if (!/^https?:\/\//i.test(raw)) {
    raw = raw.replace(/^\/\//, '');
    raw = `https://${raw}`;
  }
  try {
    const u = new URL(raw);
    if (!u.hostname || !u.hostname.includes('.')) return '';
    const host = u.hostname.replace(/^www\./i, '').toLowerCase();
    if (host.length > 253) return '';
    let out = `${u.protocol}//${u.hostname.toLowerCase()}`;
    if (u.pathname && u.pathname !== '/') out += u.pathname;
    if (u.search) out += u.search;
    return out;
  } catch (_) {
    return '';
  }
}

function isWebsiteScrapeAllowed(value) {
  const raw = String(value || '').trim();
  if (raw === '' || /\s/.test(raw)) return false;
  const normalized = normalizeWebsiteInput(raw);
  if (!normalized) return false;
  try {
    const host = new URL(normalized).hostname.replace(/^www\./i, '');
    if (host.length > 80) return false;
    const label = host.split('.')[0] || '';
    if (label.length > 63) return false;
    return true;
  } catch {
    return false;
  }
}

function initSetupSmtp(root) {
  const box = root.querySelector('[data-setup-smtp]');
  if (!box || box.dataset.smtpReady === '1') return;
  box.dataset.smtpReady = '1';

  const form = box.closest('form') || root.querySelector('[data-setup-form]');
  const skip = box.querySelector('[data-smtp-skip]');
  const skipHint = box.querySelector('[data-smtp-skip-hint]');
  const fields = box.querySelector('[data-smtp-fields]');
  const discoverRow = box.querySelector('[data-smtp-discover-row]');
  const smtpLive = box.querySelector('[data-smtp-live]');
  const discoverBtn = box.querySelector('[data-smtp-discover-btn]');
  const verifyBtn = box.querySelector('[data-smtp-verify-btn]');
  const testBtn = box.querySelector('[data-smtp-test-btn]');
  const testSection = box.querySelector('[data-smtp-test-section]');
  const discoverStatus = box.querySelector('[data-smtp-discover-status]');
  const verifyStatus = box.querySelector('[data-smtp-verify-status]');
  const testStatus = box.querySelector('[data-smtp-test-status]');
  const manual = box.querySelector('[data-smtp-manual]');
  const fromInput = box.querySelector('[data-smtp-from]');
  const passwordInput = box.querySelector('[data-smtp-password]');
  const fromHint = box.querySelector('[data-smtp-from-hint]');
  const passwordHint = box.querySelector('[data-smtp-password-hint]');
  const testToInput = box.querySelector('[data-smtp-test-to]');
  const hostInput = box.querySelector('[data-smtp-host]');
  const portInput = box.querySelector('[data-smtp-port]');
  const encryptionInput = box.querySelector('[data-smtp-encryption]');
  const usernameInput = box.querySelector('[data-smtp-username]');
  const fromNameInput = box.querySelector('[data-smtp-from-name]');
  let connectionOk = !!(testSection && !testSection.hasAttribute('hidden'));
  const discoverUrl = box.dataset.discoverUrl || '';
  const testUrl = box.dataset.testUrl || '';
  const discoverOkTpl = box.dataset.discoverOk || '';
  const verifyOkTpl = box.dataset.verifyOk || discoverOkTpl;
  const discoverFail = box.dataset.discoverFail || '';
  const discoverBusy = box.dataset.discoverBusy || '';
  const testBusy = box.dataset.testBusy || '';
  const testOkMsg = box.dataset.testOk || '';
  const testOkToTpl = box.dataset.testOkTo || testOkMsg;
  const verifyFailMsg = box.dataset.verifyFail || discoverFail;
  const verifyBusy = box.dataset.verifyBusy || discoverBusy;
  const csrf =
    box.dataset.csrf ||
    form?.dataset.csrf ||
    document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ||
    form?.querySelector('input[name="_token"]')?.value ||
    '';

  const requiredInputs = fields ? [...fields.querySelectorAll('[required]')] : [];
  let savedConnectionOk = connectionOk;
  const initialManual = box.dataset.smtpInitialManual === '1';
  let manualRevealedByFailure = false;
  let allowSmtpSubmit = false;
  let smtpPipelineBusy = false;
  const wizardRoot = root.matches?.('[data-setup-wizard]') ? root : root.querySelector?.('[data-setup-wizard]');
  const ctaBtn = form?.querySelector('button.setup-cta[type="submit"]');
  // Automatic search rested after the previous attempt (6 hours): the operator works with the
  // pre-filled/manual configuration and the provider is not hammered again.
  let cooldownUntil = Date.parse(box.dataset.discoveryCooldownUntil || '') || 0;
  const cooldownMsg = box.dataset.msgDiscoveryCooldown || '';
  const cooldownLeft = () => Math.max(0, cooldownUntil - Date.now());

  const scrollSmtpReveal = (el) => {
    if (!(el instanceof HTMLElement) || el.hidden) return;
    window.requestAnimationFrame(() => {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  };

  const setSmtpBusy = (busy) => {
    box.classList.toggle('is-smtp-busy', !!busy);
    wizardRoot?.classList.toggle('is-smtp-busy', !!busy);
    if (smtpLive) smtpLive.hidden = !busy;
    if (ctaBtn && busy) {
      ctaBtn.disabled = true;
    }
    box.querySelectorAll('input, select, textarea, button').forEach((el) => {
      if (el === skip) return;
      if (busy) {
        el.dataset.smtpBusyWasDisabled = el.disabled ? '1' : '';
        el.disabled = true;
      } else if (el.dataset.smtpBusyWasDisabled !== undefined) {
        el.disabled = el.dataset.smtpBusyWasDisabled === '1';
        delete el.dataset.smtpBusyWasDisabled;
      }
    });
    if (!busy && discoverBtn) {
      discoverBtn.disabled = !!skip?.checked || !manual?.hidden || cooldownLeft() > 0;
    }
    if (!busy && verifyBtn && !skip?.checked) {
      verifyBtn.disabled = false;
    }
    if (!busy && testBtn) {
      testBtn.disabled = !connectionOk || !!skip?.checked;
    }
    if (!busy && ctaBtn) {
      form?.dispatchEvent(new Event('setup:cta-refresh'));
    }
  };

  const setManualMode = (visible, { scroll = true } = {}) => {
    const wasHidden = !!manual?.hidden;
    if (manual) manual.hidden = !visible;
    if (discoverRow) discoverRow.hidden = visible;
    if (visible && scroll && wasHidden) {
      scrollSmtpReveal(manual);
    }
  };

  // Never show the test block until SMTP was validated in this session / previously.
  setManualMode(initialManual);
  if (!connectionOk) {
    if (testSection) testSection.hidden = true;
    if (testToInput) {
      testToInput.disabled = true;
      testToInput.required = false;
    }
    if (testBtn) testBtn.disabled = true;
  }

  const showStatus = (el, message, isError = false, { pending = false } = {}) => {
    if (!el) return;
    let text = message || '';
    // Avoid doubling symbols already provided by CSS ::before.
    if (text) {
      text = text.replace(/^[✓❌]\s*/, '');
    }
    el.textContent = text;
    el.hidden = !text;
    el.classList.toggle('setup-hint-warn', !!isError && !!text);
    el.classList.toggle('setup-smtp-status-ok', !isError && !pending && !!text);
    el.classList.toggle('setup-smtp-status-pending', pending && !!text);
    el.classList.toggle('is-error', !!isError && !!text);
    if (smtpLive && el === discoverStatus) {
      smtpLive.hidden = !text && !box.classList.contains('is-smtp-busy');
    }
  };

  const paintCooldown = () => {
    const left = cooldownLeft();
    if (left <= 0) return false;
    if (cooldownMsg !== '') {
      const minutes = Math.max(1, Math.ceil(left / 60000));
      const at = new Date(cooldownUntil);
      const time = `${String(at.getHours()).padStart(2, '0')}:${String(at.getMinutes()).padStart(2, '0')}`;
      showStatus(discoverStatus, cooldownMsg.replace(':minutes', String(minutes)).replace(':time', time), true);
    }
    if (discoverBtn) {
      discoverBtn.disabled = true;
      discoverBtn.setAttribute('aria-disabled', 'true');
    }
    return true;
  };
  if (cooldownLeft() > 0) {
    // Start on the manual/pre-filled block and hand the search button back when the rest ends.
    setManualMode(true, { scroll: false });
    paintCooldown();
    window.setTimeout(() => {
      if (discoverBtn) {
        discoverBtn.disabled = !!skip?.checked || !manual?.hidden;
        discoverBtn.removeAttribute('aria-disabled');
      }
      showStatus(discoverStatus, '', false);
    }, cooldownLeft() + 1000);
  }

  const testSuccessMessage = (email) => {
    const addr = (email || testToInput?.value || fromInput?.value || '').trim();
    if (testOkToTpl && addr) {
      return testOkToTpl.replace(':email', addr);
    }
    return testOkMsg;
  };

  const clearFieldHints = () => {
    showStatus(fromHint, '', false);
    showStatus(passwordHint, '', false);
  };

  const showFieldHint = (el, message) => {
    showStatus(el, message, !!message);
  };

  const applyFieldErrors = (data) => {
    const fromErr = data.errors?.from_address ? String(data.errors.from_address) : '';
    const passErr = data.errors?.password ? String(data.errors.password) : '';
    showFieldHint(fromHint, fromErr);
    showFieldHint(passwordHint, passErr);
    return fromErr || passErr;
  };

  const validateSimpleFields = () => {
    clearFieldHints();
    const from = (fromInput?.value || '').trim();
    const password = passwordInput?.value || '';
    const hasStoredPassword = box.dataset.hasPassword === '1';
    let ok = true;

    if (!from || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(from)) {
      showFieldHint(fromHint, box.dataset.emailInvalid || '');
      ok = false;
    }
    if (!password && !hasStoredPassword) {
      showFieldHint(passwordHint, box.dataset.passwordRequired || '');
      ok = false;
    }
    return ok;
  };

  const setConnectionOk = (ok, { scroll = false } = {}) => {
    const wasHidden = !!testSection?.hidden;
    connectionOk = !!ok;
    if (!testSection) return;
    testSection.hidden = !connectionOk;
    if (testToInput) {
      testToInput.disabled = !connectionOk;
      testToInput.required = connectionOk;
    }
    if (testBtn) testBtn.disabled = !connectionOk || !!skip?.checked;
    if (connectionOk && scroll && wasHidden) {
      scrollSmtpReveal(testSection);
    }
  };

  const invalidateConnection = () => {
    if (!connectionOk) return;
    savedConnectionOk = false;
    setConnectionOk(false);
    showStatus(discoverStatus, '', false);
    // A resting automatic search keeps its message even after editing the credentials.
    paintCooldown();
  };

  const setSkipped = (skipped) => {
    if (skipHint) {
      skipHint.textContent = skipped
        ? (skipHint.dataset.hintSkip || '')
        : (skipHint.dataset.hintEnable || '');
    }
    if (fields) {
      fields.hidden = skipped;
      requiredInputs.forEach((input) => {
        if (skipped) {
          input.dataset.smtpWasRequired = input.required ? '1' : '';
          input.required = false;
          input.disabled = true;
        } else {
          input.required = input.dataset.smtpWasRequired === '1';
          input.disabled = false;
        }
      });
      if (discoverBtn) discoverBtn.disabled = skipped || cooldownLeft() > 0;
      if (verifyBtn) verifyBtn.disabled = skipped;
      if (skipped) {
        savedConnectionOk = connectionOk;
        setConnectionOk(false);
      } else {
        setConnectionOk(savedConnectionOk);
      }
    }
    // Skip may be pre-checked in HTML; refresh Continua after clearing required fields.
    form?.dispatchEvent(new Event('setup:cta-refresh'));
  };

  skip?.addEventListener('change', () => {
    setSkipped(!!skip.checked);
  });
  setSkipped(!!skip?.checked);

  fromInput?.addEventListener('input', () => {
    showFieldHint(fromHint, '');
    // Editing the sender or the password must never throw the operator back to the automatic
    // search: they are working in the manual/pre-filled block.
    invalidateConnection();
    if (testToInput && !testToInput.dataset.touched) {
      testToInput.value = fromInput.value;
    }
  });
  passwordInput?.addEventListener('input', () => {
    showFieldHint(passwordHint, '');
    invalidateConnection();
  });
  const syncEncryptionWithPort = () => {
    if (!portInput || !encryptionInput) return;
    const port = parseInt(portInput.value || '0', 10);
    if (port === 465 && encryptionInput.value !== 'ssl') {
      encryptionInput.value = 'ssl';
    } else if ((port === 587 || port === 2525) && encryptionInput.value === 'ssl') {
      encryptionInput.value = 'tls';
    }
  };

  hostInput?.addEventListener('input', invalidateConnection);
  portInput?.addEventListener('input', () => {
    syncEncryptionWithPort();
    invalidateConnection();
  });
  portInput?.addEventListener('change', syncEncryptionWithPort);
  encryptionInput?.addEventListener('change', invalidateConnection);
  usernameInput?.addEventListener('input', invalidateConnection);
  syncEncryptionWithPort();
  testToInput?.addEventListener('input', () => {
    testToInput.dataset.touched = '1';
  });

  const payloadFromForm = (options = {}) => {
    const includeHost = options.includeHost !== false;
    const body = new FormData();
    body.append('_token', csrf);
    body.append('from_address', (fromInput?.value || '').trim());
    body.append('password', passwordInput?.value || '');
    body.append('test_to', (testToInput?.value || fromInput?.value || '').trim());
    body.append('host', includeHost ? (hostInput?.value || '').trim() : '');
    body.append('port', (portInput?.value || '587').trim());
    body.append('encryption', encryptionInput?.value || 'tls');
    body.append('username', (usernameInput?.value || '').trim());
    body.append('from_name', (fromNameInput?.value || '').trim());
    return body;
  };

  const applySmtpFields = (data) => {
    if (hostInput && data.host) hostInput.value = data.host;
    if (portInput && (data.port || data.port === 0)) portInput.value = String(data.port || '587');
    if (encryptionInput && data.encryption) encryptionInput.value = data.encryption;
    if (usernameInput && data.username) usernameInput.value = data.username;
    if (fromNameInput && data.from_name) fromNameInput.value = data.from_name;
    syncEncryptionWithPort();
  };

  const connectionSuccessMessage = (data, { verified = false } = {}) => {
    const encLabel = encryptionInput?.selectedOptions?.[0]?.textContent?.trim() || data.encryption || '';
    const tpl = verified ? verifyOkTpl : discoverOkTpl;
    return tpl
      .replace(':host', data.host || hostInput?.value || '')
      .replace(':port', String(data.port || portInput?.value || ''))
      .replace(':encryption', encLabel);
  };

  const showConnectionSuccess = (data, { verified = false, keepManual = false } = {}) => {
    clearFieldHints();
    applySmtpFields(data);
    setConnectionOk(true, { scroll: !keepManual });
    savedConnectionOk = true;
    manualRevealedByFailure = false;
    if (!keepManual) {
      setManualMode(false, { scroll: false });
    }
    // Always clear stale auto-discovery errors and show success in the simple section.
    showStatus(discoverStatus, connectionSuccessMessage(data, { verified }), false);
    if (!keepManual) {
      showStatus(verifyStatus, '', false);
    }
  };

  const handleDiscoverResult = (data, statusEl, { revealManualOnFail = true } = {}) => {
    if (!data.ok) {
      if (data.cooldown && typeof data.cooldown_until === 'string' && data.cooldown_until !== '') {
        cooldownUntil = Date.parse(data.cooldown_until) || cooldownUntil;
      }
      setConnectionOk(false);
      savedConnectionOk = false;
      const fieldError = applyFieldErrors(data);
      if (data.host || data.suggestion?.host) {
        applySmtpFields({
          host: data.host || data.suggestion?.host || '',
          port: data.port || data.suggestion?.port || 587,
          encryption: data.encryption || data.suggestion?.encryption || 'tls',
          username: data.username || data.suggestion?.username || fromInput?.value || '',
        });
      }
      if (revealManualOnFail && (data.needs_manual || data.host || data.suggestion?.host)) {
        manualRevealedByFailure = true;
        setManualMode(true);
      } else if (revealManualOnFail && fieldError) {
        setManualMode(false, { scroll: false });
      } else if (revealManualOnFail) {
        manualRevealedByFailure = true;
        setManualMode(true);
      }
      const err =
        fieldError ||
        data.error ||
        data.errors?.host ||
        verifyFailMsg ||
        discoverFail.replace(':tried', String(data.tried || 0));
      if (fieldError) {
        showStatus(statusEl, '', false);
      } else {
        showStatus(statusEl, err, true);
      }
      return false;
    }

    const verified = statusEl === verifyStatus;
    // Successful auto-discovery: reveal technical params + Verify (smooth scroll).
    if (!verified && data.host) {
      applySmtpFields(data);
      setManualMode(true);
      showStatus(discoverStatus, connectionSuccessMessage(data, { verified: false }), false);
      showStatus(verifyStatus, '', false);
      return true;
    }
    showConnectionSuccess(data, { verified, keepManual: verified });
    return true;
  };

  const fetchDiscover = async ({ includeHost = false } = {}) => {
    const response = await fetch(discoverUrl, {
      method: 'POST',
      body: payloadFromForm({ includeHost }),
      headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
      credentials: 'same-origin',
    });
    return response.json().catch(() => ({}));
  };

  const sendTestEmail = async (statusEl) => {
    if (!testUrl) return false;
    showStatus(statusEl, testBusy, false, { pending: true });
    try {
      const response = await fetch(testUrl, {
        method: 'POST',
        body: payloadFromForm(),
        headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
        credentials: 'same-origin',
      });
      const data = await response.json().catch(() => ({}));
      if (!response.ok || !data.ok) {
        applyFieldErrors(data);
        if (data.needs_manual) {
          manualRevealedByFailure = true;
          setManualMode(true);
        }
        const fieldError = data.errors?.password || data.errors?.from_address;
        showStatus(
          statusEl,
          fieldError ? String(fieldError) : (data.error || data.errors?.test || verifyFailMsg || discoverFail),
          true
        );
        return false;
      }
      clearFieldHints();
      applySmtpFields(data);
      const to = (testToInput?.value || fromInput?.value || '').trim();
      showStatus(statusEl, data.message || testSuccessMessage(to), false);
      return true;
    } catch {
      showStatus(statusEl, verifyFailMsg || discoverFail, true);
      return false;
    }
  };

  let discovering = false;

  discoverBtn?.addEventListener('click', async (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (discovering || smtpPipelineBusy || !discoverUrl || !fromInput || !passwordInput) return;
    if (cooldownLeft() > 0) {
      paintCooldown();
      setManualMode(true);
      return;
    }
    if (!validateSimpleFields()) return;

    discovering = true;
    setSmtpBusy(true);
    discoverBtn.disabled = true;
    discoverBtn.setAttribute('aria-busy', 'true');
    discoverBtn.setAttribute('aria-disabled', 'true');
    showStatus(discoverStatus, discoverBusy, false, { pending: true });

    try {
      // Force full auto-search: do not reuse a previously suggested host.
      const data = await fetchDiscover({ includeHost: false });
      handleDiscoverResult(data, discoverStatus, { revealManualOnFail: true });
    } catch {
      setConnectionOk(false);
      savedConnectionOk = false;
      manualRevealedByFailure = true;
      setManualMode(true);
      showStatus(discoverStatus, verifyFailMsg || discoverFail.replace(':tried', '0'), true);
    } finally {
      discovering = false;
      setSmtpBusy(false);
      setSkipped(!!skip?.checked);
      discoverBtn.removeAttribute('aria-busy');
      discoverBtn.removeAttribute('aria-disabled');
      if (!manual?.hidden || !!skip?.checked || cooldownLeft() > 0) {
        discoverBtn.disabled = true;
      } else {
        discoverBtn.disabled = false;
      }
    }
  });

  let verifying = false;

  verifyBtn?.addEventListener('click', async (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (verifying || smtpPipelineBusy || !discoverUrl || !fromInput || !passwordInput) return;
    if (!validateSimpleFields()) return;
    if (!(hostInput?.value || '').trim()) {
      manualRevealedByFailure = true;
      setManualMode(true);
      showStatus(verifyStatus, verifyFailMsg || discoverFail.replace(':tried', '0'), true);
      return;
    }

    verifying = true;
    setSmtpBusy(true);
    verifyBtn.disabled = true;
    verifyBtn.setAttribute('aria-busy', 'true');
    verifyBtn.setAttribute('aria-disabled', 'true');
    showStatus(discoverStatus, '', false);
    showStatus(verifyStatus, verifyBusy, false, { pending: true });

    try {
      const data = await fetchDiscover({ includeHost: true });
      const ok = handleDiscoverResult(data, verifyStatus, { revealManualOnFail: true });
      if (ok) {
        await sendTestEmail(verifyStatus);
        scrollSmtpReveal(verifyStatus);
      }
    } catch {
      setConnectionOk(false);
      savedConnectionOk = false;
      manualRevealedByFailure = true;
      setManualMode(true);
      showStatus(verifyStatus, verifyFailMsg || discoverFail.replace(':tried', '0'), true);
    } finally {
      verifying = false;
      setSmtpBusy(false);
      setSkipped(!!skip?.checked);
      verifyBtn.removeAttribute('aria-busy');
      verifyBtn.removeAttribute('aria-disabled');
      verifyBtn.disabled = !!skip?.checked;
    }
  });

  testBtn?.addEventListener('click', async (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (!testUrl || !fromInput || !connectionOk || smtpPipelineBusy) return;

    testBtn.disabled = true;
    testBtn.setAttribute('aria-busy', 'true');
    try {
      await sendTestEmail(testStatus);
      if (discoverStatus && connectionOk) {
        showStatus(discoverStatus, connectionSuccessMessage({}, { verified: true }), false);
      }
    } finally {
      testBtn.disabled = !!skip?.checked || !connectionOk;
      testBtn.removeAttribute('aria-busy');
    }
  });

  // Continua: run autodiscovery (+ connection check) before advancing when credentials are filled.
  form?.addEventListener('submit', async (event) => {
    if (allowSmtpSubmit || skip?.checked || smtpPipelineBusy) return;
    if (!box.isConnected || !form.contains(box)) return;
    if (fields?.hidden) return;

    // Already verified in this session / previously: let the server save + re-test.
    if (connectionOk && (hostInput?.value || '').trim()) return;

    const from = (fromInput?.value || '').trim();
    const password = passwordInput?.value || '';
    const hasStoredPassword = box.dataset.hasPassword === '1';
    if (!from && !password && !hasStoredPassword) return;
    if (!validateSimpleFields()) {
      event.preventDefault();
      event.stopPropagation();
      return;
    }

    event.preventDefault();
    event.stopPropagation();
    smtpPipelineBusy = true;
    setSmtpBusy(true);
    showStatus(discoverStatus, discoverBusy, false, { pending: true });
    showStatus(verifyStatus, '', false);

    try {
      const includeHost = !!(hostInput?.value || '').trim() && !manual?.hidden;
      const data = await fetchDiscover({ includeHost });
      const statusEl = includeHost || !manual?.hidden ? verifyStatus : discoverStatus;
      const ok = handleDiscoverResult(data, includeHost ? verifyStatus : discoverStatus, {
        revealManualOnFail: true,
      });
      if (!ok) {
        scrollSmtpReveal(manual?.hidden ? discoverStatus : (manual || verifyStatus));
        return;
      }
      // Send test email now for clear green feedback; server skips a redundant re-test.
      const feedbackEl = !manual?.hidden ? verifyStatus : (statusEl || discoverStatus);
      const tested = await sendTestEmail(feedbackEl);
      if (!tested) {
        scrollSmtpReveal(feedbackEl || manual || testSection);
        return;
      }
      allowSmtpSubmit = true;
      if (typeof form.requestSubmit === 'function') {
        form.requestSubmit(ctaBtn || undefined);
      } else {
        HTMLFormElement.prototype.submit.call(form);
      }
    } catch {
      manualRevealedByFailure = true;
      setManualMode(true);
      showStatus(discoverStatus, verifyFailMsg || discoverFail.replace(':tried', '0'), true);
    } finally {
      smtpPipelineBusy = false;
      if (!allowSmtpSubmit) {
        setSmtpBusy(false);
        setSkipped(!!skip?.checked);
      }
    }
  });
}

function initSetupRuntsLookup(root) {
  const box = root.querySelector('[data-setup-runts]');
  const input = root.querySelector('[data-setup-runts-input]');
  const btn = box?.querySelector('[data-setup-runts-btn]');
  const labelEl = btn?.querySelector('[data-setup-runts-label]') || btn;
  const live = box?.querySelector('[data-setup-runts-live]');
  const status = box?.querySelector('[data-setup-runts-status]');
  const elapsedEl = box?.querySelector('[data-setup-runts-elapsed]');
  const progress = box?.querySelector('[data-setup-runts-progress]');
  const progressBar = box?.querySelector('[data-setup-runts-progress-bar]');
  if (!box || !input || !btn || !labelEl) return;

  const pair = root.querySelector('[data-setup-name-pair]') || input.closest('[data-setup-name-pair]');
  const nameInput = pair?.querySelector('[data-setup-assoc-name]');
  const legalSelect = pair?.querySelector('[data-setup-legal-name]');
  const lockHint = root.querySelector('[data-setup-runts-lock-hint]');
  const currencySelect = pair?.querySelector('select[name="currency"]');
  const form = root.querySelector('[data-setup-form]');
  const backLink = form?.querySelector('.setup-back');
  const nextBtn = form?.querySelector('.setup-cta');
  const exitBtn = root.querySelector('[data-setup-exit]');

  const digits = () => String(input.value || '').replace(/\D+/g, '');
  let lookingUp = false;
  let autofillLocked = false;
  let baseReady = false;
  let streamFollowUp = false;
  let cooldownTimer = 0;
  const TIMEOUT_MS = 240000;
  const COOLDOWN_SECONDS = Math.max(1, Number(box.dataset.runtsCooldown || 8) || 8);
  const MAX_ATTEMPTS = Math.max(1, Number(box.dataset.runtsMax || 3) || 3);
  const storageKey = (() => {
    try {
      return `socly_runts_exhausted:${location.pathname}`;
    } catch {
      return 'socly_runts_exhausted';
    }
  })();

  const readStoredExhausted = () => {
    try {
      return sessionStorage.getItem(storageKey) === '1';
    } catch {
      return false;
    }
  };
  const writeStoredExhausted = () => {
    try {
      sessionStorage.setItem(storageKey, '1');
    } catch {
      /* ignore */
    }
  };

  const attemptsMsg = box.querySelector('[data-setup-runts-attempts-msg]');
  const runtsPanel = box.querySelector('[data-setup-runts-panel]');
  const runtsUnavailable = box.querySelector('[data-setup-runts-unavailable]');

  let attemptsLeft = Number(box.dataset.runtsLeft);
  if (!Number.isFinite(attemptsLeft)) attemptsLeft = MAX_ATTEMPTS;
  attemptsLeft = Math.max(0, Math.min(MAX_ATTEMPTS, attemptsLeft));
  // Server quota wins: if the host still has attempts, clear a stale browser “exhausted” flag.
  if (attemptsLeft > 0) {
    try { sessionStorage.removeItem(storageKey); } catch { /* ignore */ }
    delete box.dataset.runtsExhausted;
    box.classList.remove('is-exhausted');
  } else if (box.dataset.runtsExhausted === '1' || readStoredExhausted()) {
    box.dataset.runtsExhausted = '1';
    attemptsLeft = 0;
    writeStoredExhausted();
  }

  const refreshCta = () => {
    form?.dispatchEvent(new CustomEvent('setup:cta-refresh'));
  };

  const syncQuotaUi = () => {
    const exhausted = box.dataset.runtsExhausted === '1' || attemptsLeft <= 0;
    box.classList.toggle('is-exhausted', exhausted);
    if (runtsPanel) runtsPanel.hidden = exhausted;
    if (runtsUnavailable) runtsUnavailable.hidden = !exhausted;
    if (attemptsMsg) {
      if (!exhausted && attemptsLeft < MAX_ATTEMPTS && !box.classList.contains('is-found')) {
        attemptsMsg.hidden = false;
        attemptsMsg.textContent = attemptsLeftMessage();
      } else {
        attemptsMsg.hidden = true;
        attemptsMsg.textContent = '';
      }
    }
  };

  const syncAttention = () => {
    const hot = !btn.hidden && !btn.disabled
      && digits() !== ''
      && !lookingUp
      && !box.classList.contains('is-found')
      && box.dataset.runtsExhausted !== '1'
      && box.dataset.runtsCooldowning !== '1';
    btn.classList.toggle('is-attention', hot);
  };

  const setFieldsLocked = (locked) => {
    autofillLocked = !!locked;
    if (nameInput) {
      // readOnly (not disabled) keeps the value submitted and validated.
      nameInput.readOnly = autofillLocked || lookingUp;
      nameInput.disabled = lookingUp;
    }
    if (legalSelect) {
      // A select cannot be readOnly: keep it enabled for form validation but
      // non-interactive while locked.
      legalSelect.disabled = lookingUp;
      if (autofillLocked) {
        legalSelect.setAttribute('aria-disabled', 'true');
        legalSelect.setAttribute('tabindex', '-1');
      } else {
        legalSelect.removeAttribute('aria-disabled');
        legalSelect.removeAttribute('tabindex');
      }
    }
    [nameInput, legalSelect].filter(Boolean).forEach((field) => {
      const wrap = field.closest('.sf-field');
      if (wrap) wrap.classList.toggle('is-runts-locked', autofillLocked);
    });
    if (lockHint) lockHint.hidden = !autofillLocked;
    box.classList.toggle('is-autofill-locked', autofillLocked);
  };

  const hideBtn = () => {
    btn.hidden = true;
    btn.disabled = true;
    btn.setAttribute('aria-hidden', 'true');
    syncQuotaUi();
    syncAttention();
  };
  const showBtn = () => {
    if (box.dataset.runtsExhausted === '1' || box.classList.contains('is-found')) {
      hideBtn();
      return;
    }
    btn.hidden = false;
    btn.removeAttribute('aria-hidden');
    btn.disabled = lookingUp || digits() === '' || box.dataset.runtsCooldowning === '1';
    syncQuotaUi();
    syncAttention();
  };

  const markExhausted = () => {
    box.dataset.runtsExhausted = '1';
    box.dataset.runtsCooldowning = '0';
    attemptsLeft = 0;
    writeStoredExhausted();
    if (cooldownTimer) {
      window.clearTimeout(cooldownTimer);
      cooldownTimer = 0;
    }
    lookingUp = false;
    root.classList.remove('is-runts-busy');
    form?.classList.remove('is-runts-busy');
    box.classList.remove('is-looking');
    hideBtn();
    refreshCta();
  };

  const attemptsLeftMessage = () => {
    const tpl = box.dataset.msgAttemptsLeft || 'Tentativi RUNTS rimasti: :left su :max.';
    return tpl.replaceAll(':left', String(attemptsLeft)).replaceAll(':max', String(MAX_ATTEMPTS));
  };

  const setAttemptsLeft = (left) => {
    if (!Number.isFinite(left)) return;
    attemptsLeft = Math.max(0, Math.min(MAX_ATTEMPTS, Math.floor(left)));
    box.dataset.runtsLeft = String(attemptsLeft);
    if (attemptsLeft <= 0) markExhausted();
    else syncQuotaUi();
  };

  const logOcrDebug = (payload, where) => {
    const debug = payload && typeof payload === 'object' ? payload.ocr_debug || payload : null;
    if (!debug || typeof debug !== 'object') return;
    try {
      console.info(`[Socly OCR] ${where || 'debug'}`, debug);
    } catch {
      /* ignore */
    }
  };

  const armCooldown = (seconds) => {
    const wait = Math.max(1, Number(seconds) || COOLDOWN_SECONDS);
    if (cooldownTimer) {
      window.clearTimeout(cooldownTimer);
      cooldownTimer = 0;
    }
    box.dataset.runtsCooldowning = '1';
    btn.disabled = true;
    syncAttention();
    cooldownTimer = window.setTimeout(() => {
      cooldownTimer = 0;
      box.dataset.runtsCooldowning = '0';
      if (!lookingUp) sync();
    }, wait * 1000);
  };

  const startCooldownCountdown = (seconds) => {
    const wait = Math.max(1, Number(seconds) || COOLDOWN_SECONDS);
    armCooldown(wait);
    let left = wait;
    const tick = () => {
      if (box.dataset.runtsCooldowning !== '1' || left <= 0) {
        showStatus('', '');
        if (!lookingUp) sync();
        return;
      }
      const tpl = box.dataset.msgLimitWait || 'Ci puoi riprovare tra :seconds secondi.';
      showStatus(tpl.replaceAll(':seconds', String(left)), 'warn');
      left -= 1;
      window.setTimeout(tick, 1000);
    };
    tick();
  };

  const syncLabel = () => {
    const tpl = box.dataset.labelTemplate || '';
    const name = (nameInput?.value || '').trim() || 'associazione';
    labelEl.textContent = tpl.includes(':name') ? tpl.replaceAll(':name', name) : (tpl || labelEl.textContent);
  };

  const escapeHtml = (s) => String(s)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

  const showStatus = (text, kind, html) => {
    if (!status) return;
    const msg = String(text || '').trim();
    const isError = kind === 'error';
    const isWarn = kind === 'warn';
    status.hidden = msg === '' && !html;
    if (html) status.innerHTML = html;
    else status.textContent = msg;
    status.classList.toggle('is-error', isError);
    status.classList.toggle('is-warn', isWarn);
    status.classList.toggle('muted', !isError && !isWarn);
    status.classList.toggle('alert', isError || isWarn);
    status.classList.toggle('alert-error', isError);
  };

  const foundLabel = (fields) => {
    const name = String(fields?.name || '').trim();
    const legal = String(fields?.legal_name || '').trim();
    if (name === '') return legal;
    if (legal === '') return name;
    if (name.toUpperCase().includes(legal.toUpperCase())) return name;
    return `${name} ${legal}`;
  };

  const formatDocTitle = (raw) => {
    const title = String(raw || '').trim();
    if (title === '') return 'Documento';
    const letters = title.replace(/[^A-Za-zÀ-ÖØ-öø-ÿ]/g, '');
    if (letters.length >= 4 && letters === letters.toUpperCase()) {
      return title
        .toLowerCase()
        .replace(/(^|[\s/_(.-])([\p{L}])/gu, (_, sep, ch) => sep + ch.toUpperCase());
    }
    return title;
  };

  const legalPrefillBlock = (legalPrefill) => {
    const prefilled = Array.isArray(legalPrefill?.prefilled) ? legalPrefill.prefilled : [];
    const partial = Array.isArray(legalPrefill?.partial) ? legalPrefill.partial : [];
    const status = String(legalPrefill?.status || '').trim();
    const pending = !!legalPrefill?.pending_ocr || status === 'pending';
    const labels = {
      statute: box.dataset.msgLegalStatute || 'Statuto',
      privacy: box.dataset.msgLegalPrivacy || 'Informativa privacy',
    };
    const parts = [];

    if (prefilled.length > 0) {
      const usedOcr = status === 'ok'
        || Object.values(legalPrefill?.methods || {}).some((m) => String(m) === 'ocr');
      const heading = escapeHtml(
        usedOcr
          ? (box.dataset.msgLegalOcrOk || box.dataset.msgLegalPrefilled || '')
          : (box.dataset.msgLegalPrefilled || '')
      );
      const chips = prefilled.map((key) => {
        const label = escapeHtml(labels[key] || String(key));
        return `<span class="setup-runts-chip">${label}</span>`;
      }).join('');
      parts.push(`<div class="setup-runts-legal" data-setup-runts-legal>
        <p class="setup-runts-docs-heading">${heading}</p>
        <div class="setup-runts-chips">${chips}</div>
      </div>`);
    }

    // OCR stopped before the last page (long PDF / time limit): tell the user to review it.
    if (partial.length > 0) {
      const names = partial.map((key) => labels[key] || String(key)).join(', ');
      const tpl = box.dataset.msgLegalOcrPartial || '';
      parts.push(`<p class="setup-runts-note is-warn" data-setup-runts-legal-partial>${escapeHtml(tpl.replaceAll(':items', names))}</p>`);
    }

    if (pending) {
      parts.push(`<p class="setup-runts-note" data-setup-runts-legal-pending>${escapeHtml(box.dataset.msgLegalOcrPending || '')}</p>`);
    } else if (prefilled.length === 0 && status === 'unavailable') {
      logOcrDebug(legalPrefill, 'unavailable');
      parts.push(`<p class="setup-runts-note is-fail" data-setup-runts-legal>${escapeHtml(box.dataset.msgLegalOcrUnavailable || '')}</p>`);
    } else if (prefilled.length === 0 && status === 'failed') {
      logOcrDebug(legalPrefill, 'failed');
      parts.push(`<p class="setup-runts-note is-fail" data-setup-runts-legal>${escapeHtml(box.dataset.msgLegalOcrFail || '')}</p>`);
    }

    return parts.join('');
  };

  const accordion = (section, title, bodyHtml, open = false) => {
    if (!bodyHtml) return '';
    return `<details class="setup-runts-acc" data-runts-acc="${escapeHtml(section)}"${open ? ' open' : ''}>
      <summary class="setup-runts-acc-summary">
        <span class="setup-runts-acc-mark" aria-hidden="true"></span>
        <span class="setup-runts-acc-title">${escapeHtml(title)}</span>
      </summary>
      <div class="setup-runts-acc-body">${bodyHtml}</div>
    </details>`;
  };

  const foundHtml = (fields, documents, legalPrefill, people, opts = {}) => {
    const display = foundLabel(fields);
    const tpl = box.dataset.msgOk || 'Ho trovato :name';
    const parts = [];
    parts.push(
      `<p class="setup-runts-found">${escapeHtml(tpl).replaceAll(':name', `<strong>${escapeHtml(display)}</strong>`)}</p>`
    );
    if (opts.followUp) {
      parts.push(`<p class="setup-runts-followup muted" data-setup-runts-followup>${escapeHtml(box.dataset.msgDocsBackground || '')}</p>`);
    }

    const fieldDefs = [
      ['fiscal_code', box.dataset.msgFieldFiscalCode || 'Codice fiscale'],
      ['pec', box.dataset.msgFieldPec || 'PEC'],
      ['website', box.dataset.msgFieldWebsite || 'Sito web'],
      ['address', box.dataset.msgFieldAddress || 'Sede'],
      ['postal_code', box.dataset.msgFieldPostalCode || 'CAP'],
      ['city', box.dataset.msgFieldCity || 'Città'],
      ['province', box.dataset.msgFieldProvince || 'Provincia'],
      ['president_name', box.dataset.msgFieldPresidentName || 'Rappresentante legale'],
      ['section', box.dataset.msgFieldSection || 'Sezione RUNTS'],
      ['forma_giuridica', box.dataset.msgFieldFormaGiuridica || 'Forma giuridica'],
      ['founded_on', box.dataset.msgFieldFoundedOn || 'Atto costitutivo'],
      ['statute_updated_on', box.dataset.msgFieldStatuteUpdatedOn || 'Ultimo aggiornamento statutario'],
      ['members_count', box.dataset.msgFieldMembersCount || 'Soci'],
      ['volunteers_count', box.dataset.msgFieldVolunteersCount || 'Volontari'],
      ['activities', box.dataset.msgFieldActivities || 'Attività'],
    ];
    const fieldRows = [];
    const address = String(fields?.address || '').trim();
    const house = String(fields?.house_number || '').trim();
    const seat = [address, house].filter(Boolean).join(' ').trim();
    for (const [key, label] of fieldDefs) {
      let value = String(fields?.[key] || '').trim();
      if (key === 'address') value = seat;
      if (!value || !label) continue;
      fieldRows.push(`<li class="setup-runts-field-row">
        <span class="setup-runts-field-label">${escapeHtml(label)}</span>
        <span class="setup-runts-field-value">${escapeHtml(value)}</span>
      </li>`);
    }
    if (fieldRows.length > 0) {
      const heading = box.dataset.msgFieldsHeading || 'Dati recuperati';
      parts.push(accordion(
        'fields',
        heading,
        `<ul class="setup-runts-fields-list">${fieldRows.join('')}</ul>`,
        true
      ));
    }

    const peopleRows = Array.isArray(people) ? people : [];
    if (peopleRows.length > 0) {
      const base = box.dataset.msgPeopleHeadingShort || box.dataset.msgPeopleHeading || 'Persone';
      const heading = `${base} (${peopleRows.length})`;
      const items = peopleRows.map((person) => {
        const name = escapeHtml([person?.first_name, person?.last_name].filter(Boolean).join(' ').trim());
        const role = escapeHtml(String(person?.role || '').trim());
        const badge = person?.is_legal_rep
          ? `<span class="setup-runts-chip">${escapeHtml(box.dataset.msgFieldPresidentName || 'Rappresentante legale')}</span>`
          : (role ? `<span class="setup-runts-chip is-muted">${role}</span>` : '');
        return `<li class="setup-runts-person-row">
          <span class="setup-runts-person-name">${name}</span>
          ${badge}
        </li>`;
      }).join('');
      parts.push(accordion(
        'people',
        heading,
        `<ul class="setup-runts-people-list">${items}</ul>`,
        false
      ));
    }

    const docs = Array.isArray(documents) ? documents : [];
    const viewBase = String(box.dataset.docViewBase || '').replace(/\/$/, '');
    const viewLabel = box.dataset.msgDocView || 'Vedi';
    if (docs.length > 0) {
      const base = box.dataset.msgDocsHeadingShort || box.dataset.msgDocsSaved || 'Documenti';
      const heading = `${base} (${docs.length})`;
      const items = docs.map((doc) => {
        const title = escapeHtml(formatDocTitle(doc?.title));
        const file = escapeHtml(String(doc?.filename || '').trim());
        const id = Number(doc?.id) || 0;
        const openBtn = id > 0 && viewBase
          ? `<button type="button" class="setup-runts-doc-open" data-runts-doc-id="${id}" data-runts-doc-title="${title}">${escapeHtml(viewLabel)}</button>`
          : '';
        return `<li class="setup-runts-doc-row">
          <div class="setup-runts-doc-meta">
            <span class="setup-runts-doc-name">${title}</span>
            ${file ? `<span class="setup-runts-doc-file muted">${file}</span>` : ''}
          </div>
          ${openBtn}
        </li>`;
      }).join('');
      parts.push(accordion(
        'docs',
        heading,
        `<ul class="setup-runts-docs-list">${items}</ul>`,
        false
      ));
    } else if (opts.docsPending) {
      parts.push(accordion(
        'docs',
        box.dataset.msgDocsPending || 'Documenti in corso…',
        `<p class="setup-runts-note">${escapeHtml(box.dataset.msgDocsBackground || '')}</p>`,
        false
      ));
    }

    const legalHtml = legalPrefillBlock(legalPrefill);
    if (legalHtml) {
      parts.push(accordion(
        'legal',
        box.dataset.msgLegalHeading || 'Testi legali',
        legalHtml,
        false
      ));
    }

    return `<div class="setup-runts-result">${parts.join('')}</div>`;
  };

  let ocrPollTimer = 0;
  const stopOcrPoll = () => {
    if (ocrPollTimer) {
      clearInterval(ocrPollTimer);
      ocrPollTimer = 0;
    }
  };

  const replaceLegalPrefillUi = (legalPrefill) => {
    const result = status?.querySelector('.setup-runts-result');
    if (!(result instanceof HTMLElement)) return;
    const next = legalPrefillBlock(legalPrefill);
    result.querySelectorAll('[data-setup-runts-legal], [data-setup-runts-legal-pending], [data-setup-runts-legal-partial]').forEach((el) => el.remove());
    if (!next) return;
    const wrap = document.createElement('div');
    wrap.innerHTML = next;
    [...wrap.children].forEach((node) => {
      if (node instanceof HTMLElement) result.appendChild(node);
    });
  };

  const startOcrPoll = () => {
    stopOcrPoll();
    const url = String(box.dataset.legalStatusUrl || '').trim();
    if (!url) return;
    let tries = 0;
    const maxTries = 90; // ~7.5 min at 5s
    ocrPollTimer = window.setInterval(async () => {
      tries += 1;
      if (tries > maxTries) {
        stopOcrPoll();
        replaceLegalPrefillUi({ status: 'failed', pending_ocr: false, prefilled: [] });
        return;
      }
      try {
        const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data || data.ok === false) return;
        if (data.pending) return;
        stopOcrPoll();
        replaceLegalPrefillUi({
          status: data.status || (Array.isArray(data.prefilled) && data.prefilled.length ? 'ok' : 'failed'),
          pending_ocr: false,
          prefilled: data.prefilled || [],
          methods: data.methods || {},
          partial: Array.isArray(data.partial) ? data.partial : [],
        });
      } catch {
        /* keep polling */
      }
    }, 5000);
  };

  const docDialog = root.querySelector('[data-setup-runts-doc-dialog]');
  const docFrame = docDialog?.querySelector('[data-setup-runts-doc-frame]');
  const docTitleEl = docDialog?.querySelector('[data-setup-runts-doc-title]');
  const docCloseBtn = docDialog?.querySelector('[data-setup-runts-doc-close]');

  const closeDocDialog = () => {
    if (docFrame instanceof HTMLIFrameElement) {
      docFrame.src = 'about:blank';
    }
    if (docDialog instanceof HTMLDialogElement && docDialog.open) {
      docDialog.close();
    }
  };

  const openDocDialog = (id, title) => {
    if (!(docDialog instanceof HTMLDialogElement) || !(docFrame instanceof HTMLIFrameElement)) return;
    const viewBase = String(box.dataset.docViewBase || '').replace(/\/$/, '');
    if (!viewBase || !id) return;
    if (docTitleEl) docTitleEl.textContent = title || (box.dataset.msgDocView || 'Documento');
    docFrame.src = `${viewBase}/${id}`;
    if (typeof docDialog.showModal === 'function') docDialog.showModal();
    else docDialog.setAttribute('open', 'open');
  };

  status?.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const btn = target.closest('[data-runts-doc-id]');
    if (!(btn instanceof HTMLElement)) return;
    event.preventDefault();
    const id = Number(btn.dataset.runtsDocId) || 0;
    const title = btn.dataset.runtsDocTitle || '';
    openDocDialog(id, title);
  });
  docCloseBtn?.addEventListener('click', () => closeDocDialog());
  docDialog?.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeDocDialog();
  });
  docDialog?.addEventListener('click', (event) => {
    if (event.target === docDialog) closeDocDialog();
  });

  const setElapsed = (sec) => {
    if (!elapsedEl) return;
    elapsedEl.hidden = false;
    elapsedEl.textContent = (box.dataset.msgElapsed || ':sec s').replaceAll(':sec', String(sec));
  };

  const setProgress = (percent) => {
    if (!progress || !progressBar) return;
    progress.hidden = false;
    const n = Number(percent);
    if (!Number.isFinite(n) || n <= 0) {
      progress.classList.add('is-indeterminate');
      progressBar.style.width = '';
      return;
    }
    progress.classList.remove('is-indeterminate');
    progressBar.style.width = `${Math.max(4, Math.min(100, n))}%`;
  };

  const phaseText = (phase, number) => {
    const n = String(number || digits() || '');
    const map = {
      connect: box.dataset.msgPhaseConnect,
      download_active: box.dataset.msgPhaseDownloadActive,
      download_cancelled: box.dataset.msgPhaseDownloadCancelled,
      lists_ready: box.dataset.msgPhaseSearchActive,
      search_active: box.dataset.msgPhaseSearchActive,
      search_cancelled: box.dataset.msgPhaseSearchCancelled,
      detail: box.dataset.msgPhaseDetail,
      docs: box.dataset.msgPhaseDocs,
      docs_save: box.dataset.msgPhaseDocsSave,
      docs_ocr: box.dataset.msgPhaseDocsOcr,
      apply: box.dataset.msgPhaseApply,
    };
    const tpl = map[phase] || box.dataset.msgLoading || '…';
    return String(tpl).replaceAll(':number', n);
  };

  const setLookupBusy = (busy) => {
    lookingUp = !!busy;
    box.classList.toggle('is-looking', lookingUp);
    root.classList.toggle('is-runts-busy', lookingUp);
    form?.classList.toggle('is-runts-busy', lookingUp);
    if (backLink) {
      backLink.setAttribute('aria-disabled', lookingUp ? 'true' : 'false');
      if (lookingUp) backLink.setAttribute('tabindex', '-1');
      else backLink.removeAttribute('tabindex');
    }
    if (lookingUp && nextBtn) nextBtn.disabled = true;
    if (exitBtn) exitBtn.disabled = lookingUp;
    input.readOnly = lookingUp;
    if (nameInput) {
      nameInput.readOnly = lookingUp || autofillLocked;
      nameInput.disabled = lookingUp;
    }
    if (legalSelect) legalSelect.disabled = lookingUp;
    if (currencySelect) currencySelect.disabled = lookingUp;
    if (lookingUp) {
      btn.disabled = true;
      btn.setAttribute('aria-busy', 'true');
      if (live) live.hidden = false;
      syncAttention();
    } else {
      btn.removeAttribute('aria-busy');
      sync();
      refreshCta();
    }
  };

  const markBaseReady = (payload) => {
    applyFields(payload.fields || {});
    setFieldsLocked(true);
    box.classList.add('is-found');
    hideBtn();
    baseReady = true;
    streamFollowUp = !!payload.docs_pending;
    if (progress) progress.hidden = true;
    if (elapsedEl) elapsedEl.hidden = true;
    const spinner = live?.querySelector('.setup-scrape-spinner');
    if (spinner instanceof HTMLElement) spinner.hidden = true;
    const warning = String(payload.warning || '').trim();
    let html = foundHtml(
      payload.fields || {},
      payload.documents || [],
      payload.legal_prefill || {},
      payload.people || [],
      { followUp: streamFollowUp, docsPending: !!payload.docs_pending }
    );
    if (warning) {
      html = `<p class="setup-runts-warn">${escapeHtml(warning)}</p>${html}`;
      showStatus('', 'warn', html);
    } else {
      showStatus('', '', html);
    }
    // Unlock Continua immediately — docs/OCR keep streaming in the background.
    setLookupBusy(false);
  };

  const refreshFoundUi = (payload) => {
    const warning = String(payload.warning || '').trim();
    let html = foundHtml(
      payload.fields || {},
      payload.documents || [],
      payload.legal_prefill || {},
      payload.people || [],
      { followUp: false, docsPending: false }
    );
    if (warning) {
      html = `<p class="setup-runts-warn">${escapeHtml(warning)}</p>${html}`;
      showStatus('', 'warn', html);
    } else {
      showStatus('', '', html);
    }
    streamFollowUp = false;
    const legalPrefill = payload.legal_prefill || {};
    if (legalPrefill.pending_ocr || legalPrefill.status === 'pending') {
      startOcrPoll();
    }
  };

  const blockNavWhileLooking = (event) => {
    if (!lookingUp) return;
    const target = event.target;
    if (!(target instanceof Element)) return;
    if (target.closest('.setup-back, .setup-cta, [data-setup-exit]')) {
      event.preventDefault();
      event.stopPropagation();
    }
  };
  root.addEventListener('click', blockNavWhileLooking, true);
  form?.addEventListener('submit', (event) => {
    if (!lookingUp) return;
    event.preventDefault();
    event.stopPropagation();
  }, true);

  form?.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    // Disabled fields are not submitted: unlock right before the browser
    // serializes the form so the auto-filled name/legal form are sent.
    setFieldsLocked(false);
  }, true);

  const applyFields = (fields) => {
    if (fields.runts && input) {
      input.value = fields.runts;
    }
    if (fields.name && nameInput) {
      nameInput.value = fields.name;
      nameInput.dispatchEvent(new Event('input', { bubbles: true }));
      nameInput.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (fields.legal_name && legalSelect) {
      const opt = [...legalSelect.options].find((o) => o.value === fields.legal_name);
      if (opt) {
        legalSelect.value = fields.legal_name;
        legalSelect.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    // The German denomination is only relevant for South Tyrol associations.
    revealNameDe(fields);
    syncLabel();
  };

  // Show the optional German name only when RUNTS reports a South Tyrol seat.
  const revealNameDe = (fields) => {
    const wrap = root.querySelector('[data-setup-name-de-wrap]');
    if (!wrap) return;
    const province = String(fields?.province || '').trim().toUpperCase();
    const hay = [fields?.city, fields?.address, fields?.section, fields?.province]
      .map((v) => String(v || '').toLowerCase())
      .join(' ');
    const southTyrol = province === 'BZ'
      || /bolzano|bozen|südtirol|sudtirol|alto adige/.test(hay);
    if (southTyrol) {
      wrap.hidden = false;
    }
  };

  const sync = () => {
    syncLabel();
    if (lookingUp || box.classList.contains('is-found')) {
      hideBtn();
      return;
    }
    // Keep the fetch button visible (disabled) on the RUNTS-only step.
    showBtn();
  };

  input.addEventListener('input', () => {
    if (box.classList.contains('is-found')) {
      box.classList.remove('is-found');
      baseReady = false;
      streamFollowUp = false;
      stopOcrPoll();
    }
    // Never lock name/legal form just because a number was typed: the user must still
    // be able to fill required fields if the lookup is not run or returns nothing.
    // They are locked again only after a successful lookup (markBaseReady).
    setFieldsLocked(false);
    sync();
  });
  input.addEventListener('change', sync);
  // Keep the legal form non-interactive while RUNTS autofill is locked.
  legalSelect?.addEventListener('mousedown', (event) => {
    if (autofillLocked) event.preventDefault();
  }, true);
  legalSelect?.addEventListener('keydown', (event) => {
    if (autofillLocked) event.preventDefault();
  }, true);
  legalSelect?.addEventListener('focus', () => {
    if (autofillLocked) legalSelect.blur();
  });
  nameInput?.addEventListener('input', syncLabel);
  sync();
  syncQuotaUi();

  btn.addEventListener('click', async () => {
    if (lookingUp) return;
    const number = digits();
    if (!number) {
      if (live) live.hidden = false;
      showStatus(box.dataset.msgNeed || '', 'error');
      setFieldsLocked(false);
      return;
    }
    if (box.dataset.runtsExhausted === '1' || box.dataset.runtsCooldowning === '1') return;
    stopOcrPoll();
    baseReady = false;
    streamFollowUp = false;
    setFieldsLocked(true);
    setLookupBusy(true);
    hideBtn();
    setProgress(4);
    showStatus(phaseText('connect', number), '');
    setElapsed(0);
    const spinnerStart = live?.querySelector('.setup-scrape-spinner');
    if (spinnerStart instanceof HTMLElement) spinnerStart.hidden = false;

    const startedAt = Date.now();
    const tick = setInterval(() => {
      if (!baseReady) {
        setElapsed(Math.floor((Date.now() - startedAt) / 1000));
      }
    }, 250);

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);
    let donePayload = null;
    let readyPayload = null;
    let streamError = null;
    let streamErrorCode = '';
    let streamRetryAfter = 0;
    let limitHandled = false;
    let attemptConsumed = false;

    try {
      const body = new URLSearchParams();
      body.set('_token', box.dataset.csrf || '');
      body.set('runts', number);
      const res = await fetch(box.dataset.runtsUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          Accept: 'application/x-ndjson, application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': box.dataset.csrf || '',
        },
        body,
        credentials: 'same-origin',
        signal: controller.signal,
      });
      if (!res.ok) {
        throw new Error('fail');
      }

      const contentType = res.headers.get('content-type') || '';
      if (contentType.includes('ndjson') && res.body && res.body.getReader) {
        const reader = res.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        while (true) {
          const { value, done } = await reader.read();
          if (done) break;
          buffer += decoder.decode(value, { stream: true });
          const lines = buffer.split('\n');
          buffer = lines.pop() || '';
          for (const line of lines) {
            const trimmed = line.trim();
            if (!trimmed) continue;
            let event;
            try {
              event = JSON.parse(trimmed);
            } catch {
              continue;
            }
            if (event.type === 'progress') {
              attemptConsumed = true;
              if (!baseReady) {
                if (event.percent != null) setProgress(event.percent);
                showStatus(phaseText(String(event.phase || ''), event.number || number), '');
              } else {
                const follow = status?.querySelector('[data-setup-runts-followup]');
                if (follow) {
                  follow.textContent = phaseText(String(event.phase || ''), event.number || number);
                }
              }
              if (event.ocr_debug) logOcrDebug(event, `progress:${event.phase || ''}`);
              if (event.attempts_left != null) setAttemptsLeft(Number(event.attempts_left));
            } else if (event.type === 'start') {
              attemptConsumed = true;
              if (!baseReady) showStatus(phaseText('connect', number), '');
            } else if (event.type === 'ready') {
              attemptConsumed = true;
              readyPayload = event;
              if (event.attempts_left != null) setAttemptsLeft(Number(event.attempts_left));
              markBaseReady(event);
            } else if (event.type === 'error') {
              streamError = String(event.error || box.dataset.msgFail || '');
              streamErrorCode = String(event.code || '');
              streamRetryAfter = Number(event.retry_after) || 0;
              if (event.attempts_left != null) setAttemptsLeft(Number(event.attempts_left));
            } else if (event.type === 'done') {
              attemptConsumed = true;
              donePayload = event;
              if (event.attempts_left != null) setAttemptsLeft(Number(event.attempts_left));
            }
          }
        }
      } else {
        donePayload = await res.json();
        attemptConsumed = true;
      }

      if (donePayload?.ok) {
        if (!baseReady) {
          markBaseReady({ ...donePayload, docs_pending: false });
        }
        logOcrDebug(donePayload.legal_prefill || {}, 'done');
        refreshFoundUi(donePayload);
      } else if (!baseReady && !readyPayload?.ok) {
        const code = streamErrorCode || String(donePayload?.code || '');
        const leftFromPayload = donePayload?.attempts_left;
        if (leftFromPayload != null) setAttemptsLeft(Number(leftFromPayload));
        if (code === 'rate_limit_exhausted' || attemptsLeft <= 0) {
          limitHandled = true;
          markExhausted();
          showStatus(
            streamError || donePayload?.error || box.dataset.msgLimitExhausted || '',
            'error'
          );
        } else if (code === 'rate_limit_wait') {
          limitHandled = true;
          const wait = streamRetryAfter || Number(donePayload?.retry_after) || COOLDOWN_SECONDS;
          startCooldownCountdown(wait);
        } else {
          const base = streamError || donePayload?.error || box.dataset.msgFail || '';
          const withLeft = attemptsLeft > 0
            ? `${base} ${attemptsLeftMessage()}`.trim()
            : base;
          showStatus(withLeft, 'error');
          if (attemptsLeft <= 0) {
            limitHandled = true;
            markExhausted();
          }
        }
      }
    } catch (err) {
      const timedOut = err && (err.name === 'AbortError' || controller.signal.aborted);
      showStatus(
        timedOut ? (box.dataset.msgTimeout || box.dataset.msgFail || '') : (box.dataset.msgFail || ''),
        'error'
      );
    } finally {
      clearInterval(tick);
      clearTimeout(timer);
      if (!box.classList.contains('is-found')) {
        setElapsed(Math.max(1, Math.floor((Date.now() - startedAt) / 1000)));
      }
      if (progress && (status?.classList.contains('is-error') || status?.classList.contains('is-warn'))) {
        progress.hidden = true;
      }
      if (box.dataset.runtsExhausted === '1') {
        hideBtn();
      } else if (!limitHandled && attemptConsumed && !box.classList.contains('is-found')) {
        // Short pause between the 3 attempts — keep the error visible, then re-enable.
        armCooldown(COOLDOWN_SECONDS);
      }
      if (!box.classList.contains('is-found')) {
        // Lookup failed/timed out: let the user type the fields manually.
        setFieldsLocked(false);
        root.dispatchEvent(new CustomEvent('setup:runts-failed'));
      }
      setLookupBusy(false);
    }
  });
}

function initSetupManualFields(root) {
  const pair = root.querySelector('[data-setup-name-pair]');
  const wrap = pair?.querySelector('[data-setup-manual-fields]');
  const toggle = pair?.querySelector('[data-setup-manual-toggle]');
  if (!wrap) return;
  const form = root.querySelector('[data-setup-form]');
  const fields = [...wrap.querySelectorAll('input, select, textarea')];
  const syncRequired = (visible) => {
    fields.forEach((el) => {
      el.required = visible && el.dataset.setupRequired === '1';
    });
  };
  const refreshCta = () => form?.dispatchEvent(new CustomEvent('setup:cta-refresh'));
  const show = (focus) => {
    wrap.hidden = false;
    if (toggle) toggle.hidden = true;
    syncRequired(true);
    refreshCta();
    if (focus) {
      const name = wrap.querySelector('[data-setup-assoc-name]');
      if (name instanceof HTMLElement) name.focus();
    }
  };

  if (wrap.hidden) {
    syncRequired(false);
    if (toggle) toggle.hidden = false;
  } else {
    syncRequired(true);
    if (toggle) toggle.hidden = true;
  }

  toggle?.addEventListener('click', () => show(true));
  // A failed RUNTS lookup must expose the manual fields immediately.
  root.addEventListener('setup:runts-failed', () => show(false));
}

function initSetupCtaGate(root) {
  const form = root.querySelector('[data-setup-form]');
  const cta = form?.querySelector('button.setup-cta[type="submit"]');
  if (!form || !cta) return;

  const refresh = () => {
    if (
      root.classList.contains('is-runts-busy')
      || form.classList.contains('is-runts-busy')
      || root.classList.contains('is-scrape-busy')
      || form.classList.contains('is-scrape-busy')
    ) {
      cta.disabled = true;
      return;
    }
    refreshGeoFormValidity(form);
    let ok = true;
    try {
      ok = typeof form.checkValidity === 'function' ? form.checkValidity() : true;
    } catch {
      ok = true;
    }
    // RUNTS-first step: manual fields hidden → require a fetched name + legal form.
    const manual = form.querySelector('[data-setup-manual-fields]');
    if (ok && manual instanceof HTMLElement && manual.hidden) {
      const name = form.querySelector('[data-setup-assoc-name]');
      const legal = form.querySelector('[data-setup-legal-name]');
      if (!name || !legal || String(name.value || '').trim() === '' || String(legal.value || '') === '') {
        ok = false;
      }
    }
    cta.disabled = !ok;
  };

  form.addEventListener('input', refresh);
  form.addEventListener('change', refresh);
  form.addEventListener('setup:cta-refresh', refresh);
  refresh();
}

/** Ensure ✓ / ✕ / spinner wrap exists inside the field. */
function ensureSetupValidityWrap(el) {
  if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement || el instanceof HTMLSelectElement)) {
    return null;
  }
  if (el.type === 'radio' || el.type === 'checkbox' || el.type === 'hidden' || el.type === 'file') {
    return null;
  }
  // Native date/time controls own their segmented UI: reparenting them makes the
  // caret jump and can scroll the card while the visitor is still typing the year.
  if (el.type === 'date' || el.type === 'time' || el.type === 'datetime-local'
    || el.type === 'month' || el.type === 'week') {
    return null;
  }
  // Phone dial + national row must stay a flat flex; wrapping steals focus and shifts layout.
  if (el.closest('[data-phone-field]')) {
    return el.closest('.setup-input-validity');
  }
  let wrap = el.closest('.setup-input-validity');
  if (wrap) return wrap;
  if (!el.parentNode) return null;
  // Reparenting a focused input blurs it — restore caret after wrap.
  const hadFocus = document.activeElement === el;
  let selectionStart = null;
  let selectionEnd = null;
  if (hadFocus && typeof el.selectionStart === 'number' && typeof el.selectionEnd === 'number') {
    selectionStart = el.selectionStart;
    selectionEnd = el.selectionEnd;
  }
  wrap = document.createElement('div');
  wrap.className = 'setup-input-validity';
  el.parentNode.insertBefore(wrap, el);
  wrap.appendChild(el);
  const mark = document.createElement('span');
  mark.className = 'setup-input-validity-mark';
  mark.setAttribute('aria-hidden', 'true');
  wrap.appendChild(mark);
  if (hadFocus) {
    try {
      el.focus({ preventScroll: true });
    } catch (_) {
      el.focus();
    }
    if (selectionStart !== null && selectionEnd !== null) {
      try {
        el.setSelectionRange(selectionStart, selectionEnd);
      } catch (_) { /* select/number inputs */ }
    }
  }
  return wrap;
}

/**
 * Paint field validity: ok | err | pending | '' (clear).
 * pending = spinner while geo/address validation is in flight.
 */
function paintSetupValidity(el, state, message = '') {
  if (!(el instanceof HTMLElement)) return;
  const wrap = ensureSetupValidityWrap(el);
  el.classList.toggle('is-valid', state === 'ok');
  el.classList.toggle('is-invalid', state === 'err');
  el.classList.toggle('is-pending', state === 'pending');
  if (wrap) {
    wrap.classList.toggle('is-valid', state === 'ok');
    wrap.classList.toggle('is-invalid', state === 'err');
    wrap.classList.toggle('is-pending', state === 'pending');
    const mark = wrap.querySelector('.setup-input-validity-mark');
    if (mark) {
      mark.textContent = state === 'ok' ? '✓' : (state === 'err' ? '✕' : '');
      mark.setAttribute('aria-hidden', 'true');
    }
  }
  const field = el.closest('.setup-field') || el.closest('.setup-locale-grid')?.parentElement;
  if (!field) return;
  let hint = field.querySelector(':scope > .setup-field-feedback');
  if (!hint && state === 'err') {
    hint = document.createElement('p');
    hint.className = 'setup-field-hint setup-field-feedback';
    field.appendChild(hint);
  }
  if (!hint) return;
  if (state === 'err') {
    const msg = String(message || '').trim();
    hint.hidden = msg === '';
    hint.textContent = msg;
    hint.classList.add('is-error');
    hint.classList.remove('is-ok');
  } else {
    hint.hidden = true;
    hint.textContent = '';
    hint.classList.remove('is-error', 'is-ok');
  }
}

/** Show/hide the in-field spinner while address/city validation runs. */
function setSetupFieldValidating(el, on) {
  if (!(el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement)) return;
  if (on) {
    el.dataset.geoValidating = '1';
    el.setAttribute('aria-busy', 'true');
    paintSetupValidity(el, 'pending');
  } else {
    delete el.dataset.geoValidating;
    el.removeAttribute('aria-busy');
  }
}

/** Live validity icons inside inputs (✓ / ✕ / spinner) — no "Correct" text under fields. */
function initSetupFieldFeedback(root) {
  const form = root.querySelector('[data-setup-form]');
  if (!form) return;
  const msgRequired = form.dataset.msgFieldRequired || 'Required';

  const ensureWrap = ensureSetupValidityWrap;

  const ensureErrHint = (field) => {
    let hint = field.querySelector(':scope > .setup-field-feedback');
    if (hint) return hint;
    hint = document.createElement('p');
    hint.className = 'setup-field-hint setup-field-feedback';
    hint.hidden = true;
    field.appendChild(hint);
    return hint;
  };

  const paint = (el, state, message) => {
    paintSetupValidity(el, state, message);
    if (state === 'err') {
      const field = el.closest('.setup-field') || el.closest('.setup-locale-grid')?.parentElement;
      if (field) ensureErrHint(field);
    }
  };

  const evaluate = (el) => {
    if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) {
      return;
    }
    if (el.disabled || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;
    if (el.name === '_token' || el.name === 'step_index' || el.name === 'step_key') return;
    if (el.name === 'setup_exit' || el.name === 'setup_defer') return;

    if (el.type === 'radio') {
      const group = form.querySelectorAll(`input[type="radio"][name="${CSS.escape(el.name)}"]`);
      const anyChecked = [...group].some((r) => r instanceof HTMLInputElement && r.checked);
      const required = [...group].some((r) => r instanceof HTMLInputElement && r.required);
      const grid = el.closest('.setup-locale-grid') || el.closest('.setup-field');
      if (required && !anyChecked) {
        if (grid) {
          grid.classList.add('is-invalid');
          grid.classList.remove('is-valid');
          const hint = ensureErrHint(grid.parentElement || grid);
          hint.hidden = false;
          hint.textContent = msgRequired;
          hint.classList.add('is-error');
        }
      } else if (anyChecked) {
        if (grid) {
          grid.classList.add('is-valid');
          grid.classList.remove('is-invalid');
          const hint = ensureErrHint(grid.parentElement || grid);
          hint.hidden = true;
          hint.textContent = '';
        }
      }
      return;
    }

    ensureWrap(el);
    if (el.dataset.geoValidating === '1') {
      paint(el, 'pending');
      return;
    }
    const empty = String(el.value || '').trim() === '';
    if (el.required && empty) {
      paint(el, 'err', msgRequired);
      return;
    }
    if (empty && !el.required) {
      paint(el, '', '');
      return;
    }
    // Geo fields: never show a false ✓ before pick/resolve; spinner only while busy.
    if (
      el.matches?.('[data-address-input], [data-city-input], [data-province-input], [data-birth-place-input]')
      && el.dataset.geoPicked !== '1'
      && el.dataset.geoForced !== '1'
    ) {
      if (el.dataset.geoValidating === '1' || el.dataset.geoResolveBusy === '1') {
        paint(el, 'pending');
        return;
      }
      // Still focused (typing / choosing from list): keep mark empty.
      if (document.activeElement === el) {
        paint(el, '', '');
        return;
      }
      // Left the field — resolve is about to run / just finished with error.
      let ok = true;
      try {
        ok = typeof el.checkValidity === 'function' ? el.checkValidity() : true;
      } catch {
        ok = true;
      }
      if (!ok) {
        paint(el, 'err', el.validationMessage || msgRequired);
        return;
      }
      paint(el, 'pending');
      return;
    }
    let ok = true;
    try {
      ok = typeof el.checkValidity === 'function' ? el.checkValidity() : true;
    } catch {
      ok = true;
    }
    if (!ok) {
      paint(el, 'err', el.validationMessage || msgRequired);
      return;
    }
    paint(el, 'ok', '');
  };

  form.addEventListener('focusout', (event) => {
    const t = event.target;
    if (t instanceof HTMLElement) evaluate(t);
  });
  form.addEventListener('change', (event) => {
    const t = event.target;
    if (t instanceof HTMLElement) evaluate(t);
  });
  // Keep ✓/✕ in sync when geo/tax customValidity changes the CTA gate — never paint untouched empties.
  form.addEventListener('setup:cta-refresh', () => {
    const seen = new Set();
    const sync = (el) => {
      if (!(el instanceof HTMLElement) || seen.has(el)) return;
      seen.add(el);
      evaluate(el);
    };
    form.querySelectorAll('input.is-valid, input.is-invalid, select.is-valid, select.is-invalid, textarea.is-valid, textarea.is-invalid').forEach(sync);
    form.querySelectorAll([
      '[data-city-input]',
      '[data-address-input]',
      '[data-province-input]',
      '[data-birth-place-input]',
      '[data-setup-fiscal-code]',
      '[data-setup-vat-number]',
      '[data-setup-pec]',
      '[data-setup-email]',
      '[data-phone-input]',
    ].join(', ')).forEach((el) => {
      if (el instanceof HTMLInputElement && el.value.trim()) sync(el);
    });
  });

  // Prefill (RUNTS / scrape) should show ✓ immediately on step load.
  form.querySelectorAll([
    '[data-setup-fiscal-code]',
    '[data-setup-vat-number]',
    '[data-setup-pec]',
    '[data-setup-email]',
    '[data-phone-input]',
  ].join(', ')).forEach((el) => {
    if (el instanceof HTMLInputElement && el.value.trim()) evaluate(el);
  });
}

function initSetupGeoGate(root) {
  const form = root.querySelector('[data-setup-form]');
  if (!form || !form.querySelector('[data-city-input], [data-address-input]')) return;
  const urls = resolveGeoUrls(form);
  if (!urls) return;

  const silentResolve = async () => {
    await resolvePendingGeoFields(form, { silent: true });
    refreshGeoFormValidity(form);
    form.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
  };
  silentResolve().catch(() => {});
}

function initSetupTaxIds(root) {
  const box = root.querySelector('[data-setup-tax-ids]');
  if (!box) return;
  const fiscalInput = box.querySelector('[data-setup-fiscal-code]');
  const vatInput = box.querySelector('[data-setup-vat-number]');
  const fiscalHint = box.querySelector('[data-setup-fiscal-hint]');
  const vatHint = box.querySelector('[data-setup-vat-hint]');
  const form = root.querySelector('[data-setup-form]');
  if (!(fiscalInput instanceof HTMLInputElement)) return;

  const oddMap = {
    0: 1, 1: 0, 2: 5, 3: 7, 4: 9, 5: 13, 6: 15, 7: 17, 8: 19, 9: 21,
    A: 1, B: 0, C: 5, D: 7, E: 9, F: 13, G: 15, H: 17, I: 19, J: 21,
    K: 2, L: 4, M: 18, N: 20, O: 11, P: 3, Q: 6, R: 8, S: 12, T: 14,
    U: 16, V: 10, W: 22, X: 25, Y: 24, Z: 23,
  };

  const normalize = (raw) => String(raw || '').replace(/[\s.\-]/g, '').toUpperCase();
  const stripCountry = (raw) => {
    let v = normalize(raw);
    if (/^[A-Z]{2}/.test(v)) v = v.slice(2);
    return v;
  };

  const isValidVat = (raw) => {
    const full = normalize(raw);
    const country = /^[A-Z]{2}/.test(full) ? full.slice(0, 2) : '';
    const vat = stripCountry(raw);
    if (country === 'DE') return /^\d{9}$/.test(vat);
    if (country && country !== 'IT') return /^[A-Z0-9]{8,12}$/.test(vat);
    // Italian optional VAT number: 11 digits (check digit not enforced — optional field).
    return /^\d{11}$/.test(vat);
  };

  const isValidPersonCf = (raw) => {
    const code = normalize(raw);
    if (!/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/.test(code)) {
      return false;
    }
    let sum = 0;
    for (let i = 0; i < 15; i += 1) {
      const ch = code[i];
      if (i % 2 === 0) sum += oddMap[ch] ?? 0;
      else if (ch >= '0' && ch <= '9') sum += Number(ch);
      else sum += ch.charCodeAt(0) - 65;
    }
    const check = String.fromCharCode((sum % 26) + 65);
    return check === code[15];
  };

  // Entity CF: 11 numeric digits (ente) or 16-char personal CF (checksum).
  const isValidEntityCf = (raw) => {
    const code = normalize(raw);
    if (/^\d{11}$/.test(code)) return true;
    return isValidPersonCf(code);
  };

  const setHint = (el, message, isError) => {
    if (!(el instanceof HTMLElement)) return;
    const msg = String(message || '').trim();
    el.hidden = msg === '';
    el.textContent = msg;
    el.classList.toggle('is-error', !!isError && msg !== '');
  };

  const paintField = (el, state) => {
    if (!(el instanceof HTMLInputElement)) return;
    el.classList.toggle('is-valid', state === 'ok');
    el.classList.toggle('is-invalid', state === 'err');
    const wrap = ensureSetupValidityWrap(el);
    if (!wrap) return;
    wrap.classList.toggle('is-valid', state === 'ok');
    wrap.classList.toggle('is-invalid', state === 'err');
    const mark = wrap.querySelector('.setup-input-validity-mark');
    if (mark) mark.textContent = state === 'ok' ? '✓' : (state === 'err' ? '✕' : '');
  };

  const refresh = () => {
    const fiscal = normalize(fiscalInput.value);
    fiscalInput.value = fiscal;
    let fiscalOk = fiscal === '' || isValidEntityCf(fiscal);
    if (fiscal !== '' && !fiscalOk) {
      fiscalInput.setCustomValidity(box.dataset.msgFiscalInvalid || 'Invalid');
      setHint(fiscalHint, box.dataset.msgFiscalInvalid || '', true);
      paintField(fiscalInput, 'err');
    } else if (fiscal !== '' && fiscalOk) {
      fiscalInput.setCustomValidity('');
      setHint(fiscalHint, '', false);
      paintField(fiscalInput, 'ok');
    } else {
      fiscalInput.setCustomValidity('');
      setHint(fiscalHint, '', false);
      paintField(fiscalInput, '');
    }

    if (vatInput instanceof HTMLInputElement) {
      const rawVat = normalize(vatInput.value);
      const country = /^[A-Z]{2}/.test(rawVat) ? rawVat.slice(0, 2) : '';
      let vat = stripCountry(rawVat);
      // Keep non-IT country prefix in the field; strip only IT.
      vatInput.value = country && country !== 'IT' ? (country + vat) : vat;
      let vatOk = true;
      let hint = '';
      let err = false;
      if (vatInput.value !== '') {
        if (isValidVat(vatInput.value)) {
          if (fiscal !== '' && vat === fiscal) {
            hint = box.dataset.msgVatMatches || '';
          }
        } else if (fiscal !== '' && vat === fiscal && isValidEntityCf(fiscal)) {
          hint = box.dataset.msgVatMatches || '';
        } else {
          vatOk = false;
          err = true;
          hint = box.dataset.msgVatInvalid || '';
        }
      }
      vatInput.setCustomValidity(vatOk ? '' : (box.dataset.msgVatInvalid || 'Invalid'));
      setHint(vatHint, hint, err);
      if (vatInput.value === '') paintField(vatInput, '');
      else paintField(vatInput, vatOk ? 'ok' : 'err');
    }

    form?.dispatchEvent(new CustomEvent('setup:cta-refresh'));
  };

  fiscalInput.addEventListener('input', refresh);
  fiscalInput.addEventListener('blur', refresh);
  vatInput?.addEventListener('input', refresh);
  vatInput?.addEventListener('blur', refresh);
  refresh();
}

/** Soft “more below” fade on the setup scroll pane. */
function initSetupFormScrollHint(root) {
  const scroller = root.querySelector('.setup-form-scroll');
  if (!(scroller instanceof HTMLElement)) return;
  const sync = () => {
    const max = scroller.scrollHeight - scroller.clientHeight;
    const scrollable = max > 8;
    scroller.classList.toggle('is-scrollable', scrollable);
    // Clear fade a bit early so the why-note stays fully readable near the bottom.
    const atBottom = !scrollable || scroller.scrollTop >= max - 24;
    scroller.classList.toggle('is-at-bottom', atBottom);
  };
  let syncFrame = 0;
  const scheduleSync = () => {
    if (syncFrame) return;
    syncFrame = requestAnimationFrame(() => {
      syncFrame = 0;
      sync();
    });
  };
  scroller.addEventListener('scroll', sync, { passive: true });
  window.addEventListener('resize', scheduleSync);
  scroller.addEventListener('transitionend', scheduleSync, { passive: true });
  const setupFormEl = root.querySelector('[data-setup-form]');
  setupFormEl?.addEventListener('setup:cta-refresh', scheduleSync);
  root.addEventListener('setup:runts-failed', scheduleSync);
  root.addEventListener('setup:fit-assoc-names', scheduleSync);
  // Re-measure after accordion open/close and late layout.
  root.querySelectorAll('details.setup-section').forEach((el) => {
    el.addEventListener('toggle', scheduleSync);
  });
  if (typeof ResizeObserver === 'function') {
    const resizeObserver = new ResizeObserver(scheduleSync);
    resizeObserver.observe(scroller);
    [...scroller.children].forEach((child) => resizeObserver.observe(child));
  }
  if (typeof MutationObserver === 'function') {
    const mutationObserver = new MutationObserver(scheduleSync);
    mutationObserver.observe(scroller, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['hidden', 'open'],
    });
  }
  requestAnimationFrame(sync);
  setTimeout(sync, 320);
}

/**
 * President step accordion: open closed sections that still need required values
 * when Continua is pressed, so “false bottom” never hides validation.
 */
/**
 * “Cash Accounts” step: add/remove extra wallets before saving the step.
 * Each new row is a clone of the server-rendered <template> whose __INDEX__ placeholder becomes a
 * unique index, so the POST arrives as accounts_new[0][label], accounts_new[1][label], …
 */
function initSetupAccounts(root = document) {
  root.querySelectorAll('[data-setup-accounts-new]').forEach((wrap) => {
    if (!(wrap instanceof HTMLElement) || wrap.dataset.accountsNewBound === '1') return;
    wrap.dataset.accountsNewBound = '1';
    const template = wrap.querySelector('[data-accounts-new-template]');
    const list = wrap.querySelector('[data-accounts-new-list]');
    const addBtn = wrap.querySelector('[data-accounts-new-add]');
    if (!(template instanceof HTMLTemplateElement) || !(list instanceof HTMLElement) || !(addBtn instanceof HTMLElement)) {
      return;
    }
    let nextIndex = Number(wrap.dataset.nextIndex || 0) || 0;
    const refresh = () => wrap.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    addBtn.addEventListener('click', () => {
      const html = String(template.innerHTML || '').replaceAll('__INDEX__', String(nextIndex++));
      const holder = document.createElement('div');
      holder.innerHTML = html.trim();
      const row = holder.firstElementChild;
      if (!(row instanceof HTMLElement)) return;
      list.appendChild(row);
      const input = row.querySelector('input[type="text"]');
      if (input instanceof HTMLInputElement) input.focus();
      refresh();
    });
    list.addEventListener('click', (event) => {
      const target = event.target instanceof Element ? event.target : null;
      const btn = target ? target.closest('[data-accounts-new-remove]') : null;
      if (!btn) return;
      const row = btn.closest('.setup-account-row');
      if (row) row.remove();
      refresh();
    });
  });
}

function initSetupPresidentSections(root) {
  const host = root.querySelector('[data-setup-president-sections]');
  const form = root.querySelector('[data-setup-form]');
  if (!(host instanceof HTMLElement) || !(form instanceof HTMLFormElement)) return;

  const sections = () => [...host.querySelectorAll('details.setup-section')];

  const markNeedsAttention = () => {
    sections().forEach((section) => {
      if (!(section instanceof HTMLDetailsElement)) return;
      const incomplete = [...section.querySelectorAll('input, select, textarea')].some((el) => {
        if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) {
          return false;
        }
        if (el.disabled || el.type === 'hidden' || !el.required) return false;
        return String(el.value || '').trim() === '' || !el.checkValidity();
      });
      section.classList.toggle('is-needs-attention', incomplete && !section.open);
    });
  };

  const openSectionsWithInvalid = () => {
    let firstInvalid = null;
    sections().forEach((section) => {
      if (!(section instanceof HTMLDetailsElement)) return;
      const invalids = [...section.querySelectorAll('input, select, textarea')].filter((el) => {
        if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) {
          return false;
        }
        if (el.disabled || el.type === 'hidden') return false;
        return !el.checkValidity();
      });
      if (invalids.length === 0) {
        section.classList.remove('is-needs-attention');
        return;
      }
      section.open = true;
      section.classList.remove('is-needs-attention');
      if (!firstInvalid) firstInvalid = invalids[0];
    });
    if (firstInvalid instanceof HTMLElement) {
      try {
        firstInvalid.focus({ preventScroll: false });
        firstInvalid.reportValidity?.();
      } catch {
        /* ignore */
      }
    }
    return firstInvalid;
  };

  sections().forEach((section) => {
    section.addEventListener('toggle', markNeedsAttention);
  });
  host.addEventListener('input', markNeedsAttention);
  host.addEventListener('change', markNeedsAttention);
  markNeedsAttention();

  form.addEventListener('click', (event) => {
    const btn = event.target instanceof Element
      ? event.target.closest('.setup-cta[type="submit"]')
      : null;
    if (!btn || form.querySelector('[data-setup-defer-flag]')?.value === '1') return;
    // Open closed panels before native validation runs.
    markNeedsAttention();
    const needsOpen = sections().some((section) => (
      section instanceof HTMLDetailsElement
      && !section.open
      && section.classList.contains('is-needs-attention')
    ));
    if (needsOpen) {
      event.preventDefault();
      openSectionsWithInvalid();
      // Second pass: let the browser show the first native message after open.
      requestAnimationFrame(() => {
        if (!form.checkValidity()) {
          form.reportValidity();
        } else {
          form.requestSubmit?.(btn instanceof HTMLButtonElement ? btn : undefined);
        }
      });
    }
  }, true);

  form.addEventListener('invalid', (event) => {
    const t = event.target;
    if (!(t instanceof HTMLElement) || !host.contains(t)) return;
    const section = t.closest('details.setup-section');
    if (section instanceof HTMLDetailsElement && !section.open) {
      section.open = true;
    }
  }, true);
}

function initSetupContacts(root) {
  const box = root.querySelector('[data-setup-contacts]');
  if (!box) return;
  const pecInput = box.querySelector('[data-setup-pec]');
  const emailInput = box.querySelector('[data-setup-email]');
  const form = root.querySelector('[data-setup-form]');
  if (!(pecInput instanceof HTMLInputElement)) return;

  const consumerDomains = new Set([
    'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.it', 'hotmail.com', 'hotmail.it',
    'outlook.com', 'outlook.it', 'live.com', 'live.it', 'icloud.com', 'me.com',
    'libero.it', 'virgilio.it', 'alice.it', 'tin.it', 'fastwebnet.it', 'email.it',
    'proton.me', 'protonmail.com', 'msn.com', 'aol.com', 'mail.com', 'ymail.com',
  ]);

  const isValidEmail = (raw) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(raw || '').trim());

  const isValidPec = (raw) => {
    const value = String(raw || '').trim().toLowerCase();
    if (!isValidEmail(value)) return false;
    const domain = value.split('@')[1] || '';
    if (!domain || consumerDomains.has(domain)) return false;
    return domain.includes('pec')
      || domain.includes('legalmail')
      || domain.includes('postacert')
      || domain.includes('cert.')
      || domain.endsWith('.gov.it')
      || domain.endsWith('.edu.it');
  };

  const refresh = () => {
    const pec = pecInput.value.trim().toLowerCase();
    pecInput.value = pec;
    if (pec === '') {
      pecInput.setCustomValidity('');
    } else if (!isValidPec(pec)) {
      pecInput.setCustomValidity(box.dataset.msgPecInvalid || 'Invalid');
    } else {
      pecInput.setCustomValidity('');
    }

    if (emailInput instanceof HTMLInputElement) {
      const email = emailInput.value.trim().toLowerCase();
      emailInput.value = email;
      emailInput.setCustomValidity(email !== '' && !isValidEmail(email) ? (box.dataset.msgEmailInvalid || 'Invalid') : '');
    }

    // Paint ✓ immediately for prefilled / just-validated contacts (same as tax step).
    if (pec !== '' && pecInput.checkValidity()) {
      paintSetupValidity(pecInput, 'ok');
    } else if (pec !== '') {
      paintSetupValidity(pecInput, 'err', pecInput.validationMessage);
    } else {
      paintSetupValidity(pecInput, '');
    }
    if (emailInput instanceof HTMLInputElement) {
      const email = emailInput.value.trim();
      if (email !== '' && emailInput.checkValidity()) {
        paintSetupValidity(emailInput, 'ok');
      } else if (email !== '') {
        paintSetupValidity(emailInput, 'err', emailInput.validationMessage);
      } else {
        paintSetupValidity(emailInput, '');
      }
    }

    form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
  };

  pecInput.addEventListener('input', refresh);
  pecInput.addEventListener('change', refresh);
  pecInput.addEventListener('blur', refresh);
  emailInput?.addEventListener('input', refresh);
  emailInput?.addEventListener('change', refresh);
  emailInput?.addEventListener('blur', refresh);
  refresh();
}

function initSetupFitAssocNames(root) {
  const fitOne = (nameEl) => {
    if (!(nameEl instanceof HTMLElement)) return;
    nameEl.style.fontSize = '';
    nameEl.style.maxWidth = '';
    const full = (nameEl.textContent || '').trim();
    if (full !== '') {
      nameEl.setAttribute('title', full);
    }
    const parent = nameEl.parentElement;
    if (!parent) return;
    // Shrink until it fits the parent width (min ~0.75rem).
    let size = parseFloat(getComputedStyle(nameEl).fontSize || '24') || 24;
    const min = 12;
    let guard = 40;
    while (guard-- > 0 && nameEl.scrollWidth > parent.clientWidth && size > min) {
      size -= 1;
      nameEl.style.fontSize = `${size}px`;
    }
  };
  const refreshTitles = () => {
    root.querySelectorAll(
      '.assoc-lockup-setup-title .assoc-name, .assoc-lockup .assoc-name, [data-setup-assoc-fit]'
    ).forEach(fitOne);
    // Thanks step: never truncate — only keep the full name in the title tooltip.
    root.querySelectorAll('.assoc-lockup-thanks .assoc-name').forEach((nameEl) => {
      if (!(nameEl instanceof HTMLElement)) return;
      nameEl.style.fontSize = '';
      nameEl.style.maxWidth = '';
      const full = (nameEl.textContent || '').trim();
      if (full !== '') nameEl.setAttribute('title', full);
    });
  };
  refreshTitles();
  window.addEventListener('resize', () => window.requestAnimationFrame(refreshTitles));
  root.addEventListener('setup:fit-assoc-names', refreshTitles);
}

function initSetupWebsiteScrape(root) {
  const box = root.querySelector('[data-setup-scrape]');
  if (!box) return;
  const input = root.querySelector('[data-setup-website-input]');
  const btn = box.querySelector('[data-setup-scrape-btn]');
  const labelEl = btn?.querySelector('[data-setup-scrape-label]') || btn;
  const live = box.querySelector('[data-setup-scrape-live]');
  const status = box.querySelector('[data-setup-scrape-status]');
  const elapsedEl = box.querySelector('[data-setup-scrape-elapsed]');
  const results = box.querySelector('[data-setup-scrape-results]');
  const resultsTitle = box.querySelector('[data-setup-scrape-results-title]');
  const resultsStatus = box.querySelector('[data-setup-scrape-results-status]');
  const brandPanel = box.querySelector('[data-setup-scrape-brand]');
  const logoCard = box.querySelector('[data-setup-scrape-logo]');
  const logoImg = box.querySelector('[data-setup-scrape-logo-img]');
  const logoPickBtn = box.querySelector('[data-setup-scrape-logo-pick]');
  const logoFileInput = box.querySelector('[data-setup-scrape-logo-input]');
  const logoPicks = box.querySelector('[data-setup-scrape-logo-picks]');
  const logoPickGrid = box.querySelector('[data-setup-scrape-logo-pick-grid]');
  const logoNoneBtn = box.querySelector('[data-setup-scrape-logo-none]');
  const retryBtn = box.querySelector('[data-setup-scrape-retry]');
  const form = root.querySelector('[data-setup-form]');
  if (!input || !btn || !labelEl) return;

  const backLink = form?.querySelector('.setup-back');
  const nextBtn = form?.querySelector('.setup-cta');
  const exitBtn = root.querySelector('[data-setup-exit]');

  const hideScrapeButton = () => {
    btn.hidden = true;
    btn.setAttribute('aria-hidden', 'true');
    btn.disabled = true;
    btn.classList.remove('is-attention');
  };

  const showScrapeButton = () => {
    btn.hidden = false;
    btn.removeAttribute('aria-hidden');
  };

  const hasValidWebsite = () => isWebsiteScrapeAllowed(input.value);

  const syncScrapeAttention = () => {
    const scraping = box.classList.contains('is-scraping');
    const attempted = box.dataset.scrapeAttempted === '1';
    const failed = box.dataset.scrapeFailed === '1';
    const valid = hasValidWebsite();
    const mainHot = !btn.hidden && !btn.disabled && valid && !scraping && !attempted && !failed;
    btn.classList.toggle('is-attention', mainHot);
    if (retryBtn) {
      const retryHot = !retryBtn.hidden && !scraping && failed;
      retryBtn.classList.toggle('is-attention', retryHot);
    }
  };

  const setScrapeNavLocked = (locked) => {
    root.classList.toggle('is-scrape-busy', locked);
    form?.classList.toggle('is-scrape-busy', locked);
    box.classList.toggle('is-scraping', locked);
    if (backLink) {
      backLink.setAttribute('aria-disabled', locked ? 'true' : 'false');
      if (locked) backLink.setAttribute('tabindex', '-1');
      else backLink.removeAttribute('tabindex');
    }
    if (locked && nextBtn) nextBtn.disabled = true;
    if (exitBtn) exitBtn.disabled = locked;
    input.readOnly = locked;
    // While scraping, hide the CTA entirely — status bar replaces it (no faded disabled green).
    if (locked) {
      hideScrapeButton();
    } else if (!btn.hidden) {
      btn.disabled = !hasValidWebsite();
    }
    if (!locked) {
      form?.dispatchEvent(new CustomEvent('setup:cta-refresh'));
    }
    syncScrapeAttention();
  };

  const blockNavWhileScraping = (event) => {
    if (!box.classList.contains('is-scraping')) return;
    const target = event.target;
    if (!(target instanceof Element)) return;
    if (target.closest('.setup-back, .setup-cta, [data-setup-exit]')) {
      event.preventDefault();
      event.stopPropagation();
    }
  };
  root.addEventListener('click', blockNavWhileScraping, true);
  form?.addEventListener('submit', (event) => {
    if (!box.classList.contains('is-scraping')) return;
    event.preventDefault();
    event.stopPropagation();
  }, true);

  const labelTpl = box.dataset.labelTemplate || '';
  const name = (box.dataset.assocName || '').trim();
  const legal = (box.dataset.assocLegal || '').trim();
  const displayName = (() => {
    if (!name && !legal) return 'associazione';
    if (!name) return legal;
    if (!legal || nameContainsLegal(name, legal)) return name;
    return `${name} ${legal}`;
  })();
  const seatParts = { address: '', house_number: '', postal_code: '', city: '' };
  const escapeHtml = (value) => String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#39;');

  const groupForKey = (key) => {
    if (['email', 'pec', 'phone'].includes(key)) return 'contact';
    if (['address', 'house_number', 'postal_code', 'city'].includes(key)) return 'seat';
    if (['fiscal_code', 'vat_number', 'runts'].includes(key)) return 'ids';
    if (['president_name', 'vice_president_name', 'secretary_name', 'treasurer_name', 'board_names'].includes(key)) {
      return 'people';
    }
    return 'other';
  };

  const clearFoundGroups = () => {
    box.querySelectorAll('[data-scrape-group-list]').forEach((list) => {
      list.innerHTML = '';
    });
    box.querySelectorAll('[data-scrape-group]').forEach((group) => {
      group.hidden = true;
    });
    seatParts.address = '';
    seatParts.house_number = '';
    seatParts.postal_code = '';
    seatParts.city = '';
    hideLogoPicks();
  };

  const showBrandPanel = () => {
    if (!results || !brandPanel) return;
    results.hidden = false;
    brandPanel.hidden = false;
  };

  const showLogoPreview = (url) => {
    if (!logoCard || !logoImg || !url) return;
    hideLogoPicks();
    showBrandPanel();
    logoCard.hidden = false;
    logoImg.src = url;
    logoImg.onload = () => {
      logoImg.style.opacity = '1';
    };
    logoImg.style.opacity = '0.35';
    logoImg.style.transition = 'opacity 0.45s ease';
  };

  const hideLogoPicks = () => {
    if (logoPicks) logoPicks.hidden = true;
    if (logoPickGrid) logoPickGrid.innerHTML = '';
  };

  const showLogoPicks = (urls) => {
    const list = Array.isArray(urls) ? urls.map((u) => String(u || '').trim()).filter(Boolean).slice(0, 3) : [];
    if (!logoPicks || !logoPickGrid || list.length === 0) return;
    if (logoCard) logoCard.hidden = true;
    showBrandPanel();
    logoPicks.hidden = false;
    logoPickGrid.innerHTML = '';
    list.forEach((url, index) => {
      const btnEl = document.createElement('button');
      btnEl.type = 'button';
      btnEl.className = 'setup-scrape-logo-pick';
      btnEl.dataset.logoUrl = url;
      btnEl.setAttribute('aria-label', `${box.dataset.msgLogoGuess || ''} ${index + 1}`);
      const img = document.createElement('img');
      img.alt = '';
      img.loading = 'lazy';
      img.referrerPolicy = 'no-referrer';
      img.src = url;
      img.onerror = () => {
        btnEl.hidden = true;
      };
      btnEl.appendChild(img);
      btnEl.addEventListener('click', () => pickScrapedLogo(url, btnEl));
      logoPickGrid.appendChild(btnEl);
    });
  };

  const clearLogoPickSelection = () => {
    logoPickGrid?.querySelectorAll('.setup-scrape-logo-pick').forEach((el) => {
      el.classList.remove('is-selected');
      el.removeAttribute('aria-pressed');
    });
    if (logoNoneBtn) {
      logoNoneBtn.classList.remove('is-selected');
      logoNoneBtn.removeAttribute('aria-pressed');
    }
  };

  const pickScrapedLogo = async (url, btnEl) => {
    const uploadUrl = box.dataset.logoUploadUrl || '';
    if (!uploadUrl || !url) {
      showLogoReplaceError();
      return;
    }
    clearLogoPickSelection();
    if (btnEl) {
      btnEl.classList.add('is-selected');
      btnEl.setAttribute('aria-pressed', 'true');
    }
    logoPickGrid?.querySelectorAll('.setup-scrape-logo-pick').forEach((el) => el.classList.add('is-busy'));
    if (btnEl) btnEl.classList.add('is-busy');
    try {
      const body = new URLSearchParams();
      body.set('_token', box.dataset.csrf || '');
      body.set('logo_url', url);
      const res = await fetch(uploadUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': box.dataset.csrf || '',
        },
        body,
        credentials: 'same-origin',
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok) {
        showLogoReplaceError(typeof data.error === 'string' ? data.error : '');
        logoPickGrid?.querySelectorAll('.setup-scrape-logo-pick').forEach((el) => el.classList.remove('is-busy'));
        return;
      }
      hideLogoPicks();
      applyReplacedLogo(data);
      if (results) results.hidden = false;
    } catch (err) {
      showLogoReplaceError();
      logoPickGrid?.querySelectorAll('.setup-scrape-logo-pick').forEach((el) => el.classList.remove('is-busy'));
    }
  };

  logoNoneBtn?.addEventListener('click', () => {
    clearLogoPickSelection();
    logoNoneBtn.classList.add('is-selected');
    logoNoneBtn.setAttribute('aria-pressed', 'true');
    logoPickGrid?.querySelectorAll('.setup-scrape-logo-pick').forEach((el) => {
      el.classList.add('is-busy');
      el.setAttribute('aria-disabled', 'true');
    });
    window.setTimeout(() => {
      hideLogoPicks();
      logoNoneBtn.classList.remove('is-selected');
      logoNoneBtn.removeAttribute('aria-pressed');
      if (brandPanel && logoCard?.hidden) {
        brandPanel.hidden = true;
      }
    }, 750);
  });

  const applyReplacedLogo = (data) => {
    const url = data.logo_url ? `${data.logo_url}?v=${Date.now()}` : '';
    if (url) showLogoPreview(url);
    if (data.primary || data.accent) {
      applyBrandColors(data.primary, data.accent);
    }
  };

  const showLogoReplaceError = (message) => {
    const text = message || box.dataset.msgLogoFail || box.dataset.msgFail || '';
    if (live) live.hidden = false;
    setPhase(text);
    if (resultsStatus) {
      resultsStatus.hidden = false;
      resultsStatus.textContent = text;
    }
  };

  logoPickBtn?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    if (box.classList.contains('is-scraping') || logoCard?.classList.contains('is-uploading')) return;
    if (!logoFileInput) return;
    logoFileInput.click();
  });

  logoFileInput?.addEventListener('change', async () => {
    const file = logoFileInput.files && logoFileInput.files[0] ? logoFileInput.files[0] : null;
    if (!file) return;
    const uploadUrl = box.dataset.logoUploadUrl || '';
    if (!uploadUrl) {
      showLogoReplaceError();
      logoFileInput.value = '';
      return;
    }

    // Instant local preview while uploading.
    const localUrl = URL.createObjectURL(file);
    showLogoPreview(localUrl);

    logoCard?.classList.add('is-uploading');
    try {
      const body = new FormData();
      body.set('_token', box.dataset.csrf || '');
      body.set('logo', file);
      const res = await fetch(uploadUrl, {
        method: 'POST',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': box.dataset.csrf || '',
        },
        body,
      });
      const data = await res.json().catch(() => ({}));
      URL.revokeObjectURL(localUrl);
      if (!res.ok || !data.ok) {
        showLogoReplaceError(typeof data.error === 'string' ? data.error : '');
        return;
      }
      applyReplacedLogo(data);
      if (results) results.hidden = false;
    } catch (err) {
      URL.revokeObjectURL(localUrl);
      showLogoReplaceError();
    } finally {
      logoCard?.classList.remove('is-uploading');
      logoFileInput.value = '';
    }
  });

  const applyNormalized = () => {
    const normalized = normalizeWebsiteInput(input.value);
    if (normalized) input.value = normalized;
    return normalized;
  };

  const truncateMiddle = (value, max) => {
    const text = String(value || '').trim();
    if (text === '' || text.length <= max) return text;
    if (max <= 1) return '…';
    return `${text.slice(0, Math.max(1, max - 1)).trimEnd()}…`;
  };

  const syncLabel = () => {
    const scraping = box.classList.contains('is-scraping');
    const attempted = box.dataset.scrapeAttempted === '1';
    const failed = box.dataset.scrapeFailed === '1';
    const valid = hasValidWebsite();
    const liveOpen = !!(live && !live.hidden);
    const resultsOpen = !!(results && !results.hidden);
    const retryOpen = failed && !scraping;

    if (scraping || failed || attempted || !valid) {
      hideScrapeButton();
    } else {
      showScrapeButton();
      const siteFull = (normalizeWebsiteInput(input.value) || input.value.trim() || '…');
      const nameShown = truncateMiddle(displayName, 42);
      const siteShown = truncateMiddle(siteFull, 48);
      const html = labelTpl
        .replaceAll(':name', `<span class="scrape-name" title="${escapeHtml(displayName)}">${escapeHtml(nameShown)}</span>`)
        .replaceAll(':site', `<span class="scrape-site" title="${escapeHtml(siteFull)}">${escapeHtml(siteShown)}</span>`);
      labelEl.innerHTML = html || escapeHtml(box.dataset.msgNeedUrl || '');
      btn.disabled = !valid;
    }

    const showShell = !btn.hidden || scraping || liveOpen || resultsOpen || retryOpen;
    box.hidden = !showShell;
    if (showShell) box.removeAttribute('aria-hidden');
    else box.setAttribute('aria-hidden', 'true');
    syncScrapeAttention();
  };
  input.addEventListener('input', () => {
    if (box.dataset.scrapeFailed === '1') {
      clearScrapeRetry();
      box.dataset.scrapeAttempted = '0';
      if (live) live.hidden = true;
      setPhase('');
      setElapsed('');
    } else if (box.dataset.scrapeAttempted === '1') {
      // A different URL is being typed: allow the scrape button again (and pulse it).
      box.dataset.scrapeAttempted = '0';
      if (live) live.hidden = true;
      setPhase('');
      setElapsed('');
    }
    syncLabel();
  });
  input.addEventListener('blur', () => {
    applyNormalized();
    syncLabel();
  });
  syncLabel();

  if (form) {
    form.addEventListener('submit', () => {
      applyNormalized();
    });
  }

  const setPhase = (text) => {
    if (status) status.textContent = text || '';
  };

  const setElapsed = (sec) => {
    if (!elapsedEl) return;
    if (sec === '' || sec === null || sec === undefined) {
      elapsedEl.textContent = '';
      return;
    }
    elapsedEl.textContent = (box.dataset.msgElapsed || ':sec s').replaceAll(':sec', String(sec));
  };

  const showScrapeRetry = () => {
    box.dataset.scrapeFailed = '1';
    if (retryBtn) retryBtn.hidden = false;
    if (elapsedEl) elapsedEl.hidden = true;
    hideScrapeButton();
    syncScrapeAttention();
  };

  const clearScrapeRetry = () => {
    delete box.dataset.scrapeFailed;
    if (retryBtn) retryBtn.hidden = true;
    if (elapsedEl) elapsedEl.hidden = false;
    syncScrapeAttention();
  };

  const upsertRow = (list, key, label, value) => {
    let row = list.querySelector(`[data-found-key="${String(key).replace(/\\/g, '\\\\').replace(/"/g, '\\"')}"]`);
    if (!row) {
      row = document.createElement('li');
      row.className = 'setup-scrape-found-item';
      row.dataset.foundKey = key;
      row.innerHTML = `<span class="setup-scrape-found-label"></span><span class="setup-scrape-found-value"></span>`;
      list.appendChild(row);
      requestAnimationFrame(() => row.classList.add('is-in'));
    }
    const labelNode = row.querySelector('.setup-scrape-found-label');
    const valueNode = row.querySelector('.setup-scrape-found-value');
    if (labelNode) labelNode.textContent = label || key;
    if (valueNode) valueNode.textContent = value;
  };

  const renderSeatSummary = () => {
    const group = box.querySelector('[data-scrape-group="seat"]');
    const list = box.querySelector('[data-scrape-group-list="seat"]');
    if (!group || !list) return;
    const addr = String(seatParts.address || '').trim();
    const city = String(seatParts.city || '').trim();
    const cap = String(seatParts.postal_code || '').trim();
    if (addr && /^\d{5}$/.test(addr)) {
      seatParts.address = '';
    }
    if (cap && !/^\d{5}$/.test(cap)) {
      seatParts.postal_code = '';
    }
    const validAddr = String(seatParts.address || '').trim();
    if (validAddr.length > 0 && validAddr.length < 4) {
      seatParts.address = '';
    }
    const line = [
      [seatParts.address, seatParts.house_number].filter(Boolean).join(' '),
      [seatParts.postal_code, seatParts.city].filter(Boolean).join(' '),
    ].filter(Boolean).join(', ');
    if (!line || (!validAddr && !city)) {
      group.hidden = true;
      list.innerHTML = '';
      return;
    }
    group.hidden = false;
    list.innerHTML = '';
    upsertRow(list, 'seat_line', list.dataset.seatLabel || 'Indirizzo', line);
  };

  const showFoundItem = (key, label, value) => {
    if (!results) return;
    results.hidden = false;
    if (resultsTitle) {
      resultsTitle.textContent = box.dataset.msgFoundTitle || '';
    }

    if (key === 'logo_url') {
      showLogoPreview(value);
      return;
    }
    if (key === 'theme_primary' || key === 'theme_accent') {
      return;
    }
    if (key === 'website') {
      // Already shown in the URL field.
      return;
    }

    if (Object.prototype.hasOwnProperty.call(seatParts, key)) {
      seatParts[key] = value;
      renderSeatSummary();
      return;
    }

    const groupName = groupForKey(key);
    const group = box.querySelector(`[data-scrape-group="${groupName}"]`);
    const list = box.querySelector(`[data-scrape-group-list="${groupName}"]`);
    if (!group || !list) return;
    group.hidden = false;
    upsertRow(list, key, label, value);
  };

  const handleEvent = (event) => {
    if (!event || typeof event !== 'object') return null;
    if (event.type === 'start') {
      setPhase(box.dataset.msgPhaseConnect || box.dataset.msgLoading || '…');
      return null;
    }
    if (event.type === 'progress') {
      const phase = event.phase || '';
      if (phase === 'fetch') {
        setPhase(box.dataset.msgPhaseFetch || box.dataset.msgLoading || '…');
      } else if (phase === 'pages') {
        setPhase((box.dataset.msgPhasePages || '').replaceAll(':pages', String(event.pages || 0)));
      } else if (phase === 'extract') {
        setPhase(box.dataset.msgPhaseExtract || '…');
      } else if (phase === 'apply') {
        setPhase(box.dataset.msgPhaseApply || '…');
      }
      return null;
    }
    if (event.type === 'found') {
      showFoundItem(String(event.key || ''), String(event.label || event.key || ''), String(event.value || ''));
      return event;
    }
    if (event.type === 'error') {
      // Do not throw: keep streaming / UI findings; finalize() decides the message.
      return event;
    }
    if (event.type === 'done') {
      return event;
    }
    return null;
  };

  const hasVisibleFindings = () => {
    const hasRows = !!box.querySelector('[data-scrape-group-list] [data-found-key]');
    const hasLogo = !!(logoCard && !logoCard.hidden);
    const hasLogoGuess = !!(logoPicks && !logoPicks.hidden);
    return hasRows || hasLogo || hasLogoGuess;
  };

  const finishSuccess = (data, foundCountHint = 0, startedAtMs = Date.now()) => {
    if (data.website) {
      input.value = data.website;
      syncLabel();
    }
    if (data.logo_url) {
      showLogoPreview(`${data.logo_url}?v=${Date.now()}`);
    } else if (Array.isArray(data.logo_candidates) && data.logo_candidates.length) {
      showLogoPicks(data.logo_candidates);
    }
    const foundKeys = Object.keys(data.found || {}).filter(
      (key) => !['logo_url', 'theme_primary', 'theme_accent', 'website'].includes(key)
    );
    const visualCount = (logoCard && !logoCard.hidden ? 1 : 0)
      + (logoPicks && !logoPicks.hidden ? 1 : 0)
      + foundKeys.length;
    const liveCount = box.querySelectorAll('[data-scrape-group-list] [data-found-key]').length;
    const sec = Math.max(1, Math.round((data.elapsed_ms || (Date.now() - startedAtMs)) / 1000));
    const count = Number(data.applied_count || foundKeys.length || foundCountHint || liveCount || visualCount);
    if (count === 0 && !hasVisibleFindings()) {
      setPhase(box.dataset.msgEmpty || '');
      if (results) results.hidden = true;
      showScrapeRetry();
      return false;
    }
    clearScrapeRetry();
    if (live) live.hidden = true;
    if (resultsTitle) {
      resultsTitle.textContent = box.dataset.msgFoundTitle || '';
    }
    if (resultsStatus) {
      resultsStatus.hidden = true;
      resultsStatus.textContent = '';
    }
    if (results) results.hidden = false;
    return true;
  };

  const runScrape = async () => {
    const website = applyNormalized() || input.value.trim();
    if (!website) {
      if (live) live.hidden = false;
      setPhase(box.dataset.msgNeedUrl || '');
      return;
    }
    syncLabel();
    box.dataset.scrapeAttempted = '1';
    clearScrapeRetry();
    setScrapeNavLocked(true);
    btn.disabled = true;
    if (retryBtn) retryBtn.disabled = true;
    if (live) live.hidden = false;
    if (results) results.hidden = true;
    if (resultsStatus) {
      resultsStatus.hidden = true;
      resultsStatus.textContent = '';
    }
    clearFoundGroups();
    if (brandPanel) brandPanel.hidden = true;
    if (logoCard) logoCard.hidden = true;
    if (logoImg) logoImg.removeAttribute('src');
    setPhase(box.dataset.msgPhaseConnect || box.dataset.msgLoading || '…');
    setElapsed(0);
    if (elapsedEl) elapsedEl.hidden = false;
    syncLabel();

    const startedAt = Date.now();
    const tick = setInterval(() => {
      setElapsed(Math.floor((Date.now() - startedAt) / 1000));
    }, 250);

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 65000);
    let donePayload = null;
    let foundCount = 0;
    let streamError = null;
    let succeeded = false;
    try {
      const body = new URLSearchParams();
      body.set('_token', box.dataset.csrf || '');
      body.set('website', website);
      body.set('name', name);
      const res = await fetch(box.dataset.scrapeUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
          Accept: 'application/x-ndjson, application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-TOKEN': box.dataset.csrf || '',
        },
        body,
        signal: controller.signal,
      });
      if (!res.ok) {
        throw new Error('fail');
      }

      const contentType = res.headers.get('content-type') || '';
      if (contentType.includes('ndjson') && res.body && res.body.getReader) {
        const reader = res.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';
        while (true) {
          const { value, done } = await reader.read();
          if (done) break;
          buffer += decoder.decode(value, { stream: true });
          const lines = buffer.split('\n');
          buffer = lines.pop() || '';
          for (const line of lines) {
            const trimmed = line.trim();
            if (!trimmed) continue;
            let event;
            try {
              event = JSON.parse(trimmed);
            } catch (_) {
              continue;
            }
            const handled = handleEvent(event);
            if (handled?.type === 'found') {
              foundCount += 1;
            } else if (handled?.type === 'error') {
              streamError = handled.error || 'fail';
            } else if (handled?.type === 'done') {
              donePayload = handled;
            }
          }
        }
        const tail = buffer.trim();
        if (tail) {
          try {
            const event = JSON.parse(tail);
            const handled = handleEvent(event);
            if (handled?.type === 'found') {
              foundCount += 1;
            } else if (handled?.type === 'error') {
              streamError = handled.error || 'fail';
            } else if (handled?.type === 'done') {
              donePayload = handled;
            }
          } catch (_) {
            /* ignore */
          }
        }
      } else {
        const data = await res.json();
        if (!data.ok) throw new Error(data.error || 'fail');
        donePayload = { type: 'done', ...data };
        const found = data.found || {};
        const labels = data.labels || {};
        Object.keys(found).forEach((key) => {
          showFoundItem(key, labels[key] || key, found[key]);
          foundCount += 1;
        });
      }

      if (donePayload && donePayload.ok) {
        succeeded = finishSuccess(donePayload, foundCount, startedAt);
      } else if (foundCount > 0 || hasVisibleFindings()) {
        succeeded = finishSuccess({
          ok: true,
          found: donePayload?.found || {},
          applied_count: foundCount,
          elapsed_ms: donePayload?.elapsed_ms || (Date.now() - startedAt),
          website: donePayload?.website || website,
          logo_url: donePayload?.logo_url,
          logo_candidates: donePayload?.logo_candidates || [],
        }, foundCount, startedAt);
      } else {
        throw new Error(streamError || (donePayload && donePayload.error) || 'fail');
      }
    } catch (err) {
      if (foundCount > 0 || hasVisibleFindings()) {
        succeeded = finishSuccess({
          ok: true,
          found: {},
          applied_count: foundCount,
          elapsed_ms: Date.now() - startedAt,
          website,
        }, foundCount, startedAt);
      } else {
        setPhase(box.dataset.msgFail || '');
        if (results && !hasVisibleFindings()) {
          results.hidden = true;
        }
        showScrapeRetry();
      }
    } finally {
      clearTimeout(timer);
      clearInterval(tick);
      setScrapeNavLocked(false);
      if (retryBtn) retryBtn.disabled = false;
      if (succeeded) {
        hideScrapeButton();
      } else {
        showScrapeButton();
        btn.disabled = !hasValidWebsite();
      }
      syncLabel();
    }
  };

  btn.addEventListener('click', () => {
    runScrape();
  });
  retryBtn?.addEventListener('click', () => {
    runScrape();
  });
};

function initSetupGdprOptions(scope = document) {
  scope.querySelectorAll('[data-setup-gdpr-options]').forEach((root) => {
    if (root.dataset.gdprOptionsBound === '1') return;
    root.dataset.gdprOptionsBound = '1';
    const master = root.querySelector('[data-gdpr-master]');
    if (!(master instanceof HTMLInputElement)) return;

    const sync = () => {
      const on = master.checked;
      root.querySelectorAll('[data-gdpr-extras]').forEach((block) => {
        if (block instanceof HTMLElement) {
          block.classList.toggle('is-disabled', !on);
          block.hidden = false;
        }
      });
      root.querySelectorAll('[data-gdpr-extra]').forEach((input) => {
        if (input instanceof HTMLInputElement) {
          input.disabled = !on;
        }
      });
    };

    master.addEventListener('change', sync);
    sync();
  });
}

function initSetupLegalPdf(root) {
  root.querySelectorAll('[data-setup-legal-pdf]').forEach((block) => {
    if (block.dataset.legalPdfBound === '1') return;
    block.dataset.legalPdfBound = '1';
    const input = block.querySelector('[data-setup-legal-pdf-input]');
    const status = block.querySelector('[data-setup-legal-pdf-status]');
    if (!input) return;
    const uploadUrl = block.dataset.uploadUrl || '';
    const csrf = block.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
    const prefix = block.dataset.targetPrefix || 'statute';
    const msgReading = block.dataset.msgReading || '…';
    const msgFail = block.dataset.msgFail || '';
    const msgOk = block.dataset.msgOk || '';

    input.addEventListener('change', async () => {
      const file = input.files && input.files[0];
      input.value = '';
      if (!file || !uploadUrl) return;
      if (status) {
        status.hidden = false;
        status.textContent = msgReading;
      }
      const body = new FormData();
      body.append('pdf', file);
      body.append('_token', csrf);
      try {
        const res = await fetch(uploadUrl, {
          method: 'POST',
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
          credentials: 'same-origin',
          body,
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok || !data.text) {
          throw new Error(data.error || msgFail);
        }
        const target = root.querySelector(`[data-legal-textarea="it"][name="${prefix}_it"]`)
          || root.querySelector('[data-legal-textarea="it"]');
        if (target) {
          target.value = String(data.text);
          target.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (status) status.textContent = msgOk;
      } catch (err) {
        if (status) status.textContent = (err && err.message) ? err.message : msgFail;
      }
    });
  });
}

function initSetupLocaleLive(root) {
  const picker = root.querySelector('[data-setup-locale-picker]');
  if (!picker) return;
  const radios = [...picker.querySelectorAll('[data-setup-locale-radio]')];
  if (radios.length === 0) return;
  const endpointBase = String(root.dataset.i18nEndpoint || '');
  if (!endpointBase) return;

  const getByPath = (obj, path) => path.split('.').reduce(
    (acc, key) => (acc && acc[key] !== undefined) ? acc[key] : undefined,
    obj
  );

  const applyMessages = (messages, lang) => {
    const scopes = [root, document];
    const seen = new Set();
    const visit = (selector, fn) => {
      scopes.forEach((scope) => {
        if (!scope || !scope.querySelectorAll) return;
        scope.querySelectorAll(selector).forEach((el) => {
          if (seen.has(el)) return;
          seen.add(el);
          fn(el);
        });
      });
    };
    visit('[data-i18n]', (el) => {
      const key = el.dataset.i18n;
      if (!key) return;
      let v = getByPath(messages, key);
      if (typeof v !== 'string') return;
      if (key === 'setup.step_of') {
        v = v
          .replaceAll(':current', el.dataset.i18nCurrent || '')
          .replaceAll(':total', el.dataset.i18nTotal || '');
      }
      el.textContent = v;
    });
    visit('[data-i18n-html]', (el) => {
      const key = el.dataset.i18nHtml;
      if (!key) return;
      let v = getByPath(messages, key);
      if (typeof v !== 'string') return;
      if (key === 'auth.footer_tagline') {
        v = v.replaceAll(':heart', '<span class="heart" aria-hidden="true">❤</span>');
      }
      el.innerHTML = v;
    });
    visit('[data-i18n-placeholder]', (el) => {
      const key = el.dataset.i18nPlaceholder;
      const v = key ? getByPath(messages, key) : null;
      if (typeof v === 'string') el.setAttribute('placeholder', v);
    });
    visit('[data-i18n-aria-label]', (el) => {
      const key = el.dataset.i18nAriaLabel;
      const v = key ? getByPath(messages, key) : null;
      if (typeof v === 'string') el.setAttribute('aria-label', v);
    });
    document.documentElement.setAttribute('lang', lang);
    picker.querySelectorAll('.setup-locale-card').forEach((card) => {
      const radio = card.querySelector('[data-setup-locale-radio]');
      card.classList.toggle('is-selected', !!(radio && radio.checked));
    });
  };

  let loadSeq = 0;
  const load = async (lang) => {
    const seq = ++loadSeq;
    try {
      const res = await fetch(`${endpointBase}?lang=${encodeURIComponent(lang)}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
      });
      if (!res.ok || seq !== loadSeq) return;
      const data = await res.json();
      if (!data?.ok || seq !== loadSeq) return;
      applyMessages(data.messages || {}, lang);
    } catch {
      // ignore network/json errors
    }
  };

  const activate = (radio) => {
    if (!radio) return;
    if (!radio.checked) radio.checked = true;
    // Programmatic checked does not fire input/change — refresh CTA gate.
    radio.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    load(radio.value);
  };

  radios.forEach((radio) => {
    radio.addEventListener('change', () => {
      if (radio.checked) load(radio.value);
    });
  });
  picker.querySelectorAll('.setup-locale-card').forEach((card) => {
    card.addEventListener('click', (event) => {
      const radio = card.querySelector('[data-setup-locale-radio]');
      if (!radio) return;
      // Force reload even if radio was already checked (e.g. user re-taps).
      if (event.target === radio && radio.checked) {
        load(radio.value);
        return;
      }
      activate(radio);
    });
  });

  picker.querySelectorAll('img').forEach((img) => {
    img.addEventListener('error', () => {
      if (img.dataset.flagFallback === '1') return;
      img.dataset.flagFallback = '1';
      const card = img.closest('.setup-locale-card');
      const code = card?.querySelector('[data-setup-locale-radio]')?.value || '';
      const emoji = { it: '🇮🇹', de: '🇩🇪', en: '🇬🇧' }[code] || '🏳️';
      const span = document.createElement('span');
      span.className = 'setup-locale-flag-emoji';
      span.textContent = emoji;
      span.setAttribute('aria-hidden', 'true');
      img.replaceWith(span);
    });
  });

  const checked = radios.find((r) => r.checked);
  if (checked) {
    activate(checked);
  } else {
    const italian = radios.find((r) => r.value === 'it') || radios[0];
    if (italian) activate(italian);
  }
}

function initSetupPeopleList(root) {
  root.querySelectorAll('[data-people-list]').forEach((list) => initPeopleList(list));
}

const MEMBER_TYPE_I18N = {
  ordinaria: { de: 'Ordentlich', en: 'Ordinary' },
  ordinario: { de: 'Ordentlich', en: 'Ordinary' },
  sostenitore: { de: 'Fördernd', en: 'Supporting' },
  sostenitrice: { de: 'Fördernd', en: 'Supporting' },
  onorario: { de: 'Ehrenmitglied', en: 'Honorary' },
  onoraria: { de: 'Ehrenmitglied', en: 'Honorary' },
  fondatore: { de: 'Gründungsmitglied', en: 'Founding member' },
  fondatrice: { de: 'Gründungsmitglied', en: 'Founding member' },
  junior: { de: 'Junior', en: 'Junior' },
  familiare: { de: 'Familienmitglied', en: 'Family member' },
};

function suggestMemberTypeTranslations(nameIt) {
  const key = String(nameIt || '').trim().toLowerCase();
  if (!key) return null;
  if (MEMBER_TYPE_I18N[key]) return MEMBER_TYPE_I18N[key];
  const normalized = key.normalize('NFD').replace(/\p{M}/gu, '');
  if (MEMBER_TYPE_I18N[normalized]) return MEMBER_TYPE_I18N[normalized];
  return { de: nameIt.trim(), en: nameIt.trim() };
}

function initSetupMemberTypes(root = document) {
  root.querySelectorAll('[data-setup-member-types]').forEach((block) => {
    if (block.dataset.memberTypesBound === '1') return;
    block.dataset.memberTypesBound = '1';

    const translateUrl = block.dataset.translateUrl || '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const freeTpl = block.dataset.msgFreeTitle || 'Confermi che il tesseramento «:name» è gratuito?';
    const freeOk = block.dataset.msgFreeConfirm || 'Conferma';
    const freeCancel = block.dataset.msgFreeCancel || 'Annulla';
    const hasExisting = block.dataset.hasExisting === '1';
    const newList = block.querySelector('[data-member-types-new]');
    const template = block.querySelector('template[data-member-type-template]');
    const addBtn = block.querySelector('[data-member-type-add]');

    const fetchTranslation = async (text, target) => {
      if (!translateUrl || !text) return null;
      try {
        const res = await fetch(translateUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-Token': csrf,
          },
          credentials: 'same-origin',
          body: JSON.stringify({ text, target, source: 'it' }),
        });
        const data = await res.json().catch(() => ({}));
        return res.ok && data.ok && data.text ? String(data.text) : null;
      } catch {
        return null;
      }
    };

    const translateCard = async (card, force = false) => {
      const itInput = card.querySelector('[data-type-name-it]');
      const deInput = card.querySelector('[data-type-name-de]');
      const enInput = card.querySelector('[data-type-name-en]');
      if (!itInput || !deInput || !enInput) return;
      const value = itInput.value.trim();
      if (!value) return;
      const touched = !force && (
        (deInput.dataset.userTouched === '1' && deInput.value.trim() !== '')
        || (enInput.dataset.userTouched === '1' && enInput.value.trim() !== '')
      );
      if (touched) return;

      const tr = suggestMemberTypeTranslations(value);
      const dictHit = tr && (tr.de !== value || tr.en !== value);
      if (dictHit && !force) {
        if (deInput.value.trim() === '') deInput.value = tr.de;
        if (enInput.value.trim() === '') enInput.value = tr.en;
        deInput.dispatchEvent(new Event('input', { bubbles: true }));
        enInput.dispatchEvent(new Event('input', { bubbles: true }));
        return;
      }

      for (const [target, el] of [['de', deInput], ['en', enInput]]) {
        if (!force && el.value.trim() !== '') continue;
        const translated = await fetchTranslation(value, target);
        if (translated) {
          el.value = translated;
          el.dispatchEvent(new Event('input', { bubbles: true }));
        } else if (tr) {
          el.value = target === 'de' ? tr.de : tr.en;
          el.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }
    };

    const bindCardI18n = (card) => {
      const itInput = card.querySelector('[data-type-name-it]');
      const deInput = card.querySelector('[data-type-name-de]');
      const enInput = card.querySelector('[data-type-name-en]');
      if (!itInput || !deInput || !enInput || itInput.dataset.typeI18nBound === '1') return;
      itInput.dataset.typeI18nBound = '1';
      itInput.addEventListener('blur', () => { translateCard(card, false); });
      deInput.addEventListener('input', () => { deInput.dataset.userTouched = '1'; });
      enInput.addEventListener('input', () => { enInput.dataset.userTouched = '1'; });
      card.querySelector('[data-type-translate-now]')?.addEventListener('click', async (event) => {
        const btn = event.currentTarget;
        if (!(btn instanceof HTMLButtonElement)) return;
        btn.disabled = true;
        try {
          await translateCard(card, true);
        } finally {
          btn.disabled = false;
        }
      });
    };

    const reindexNewTypes = () => {
      if (!newList) return;
      const rows = [...newList.querySelectorAll('[data-member-type-new-row]')];
      rows.forEach((row, i) => {
        row.querySelectorAll('input[name]').forEach((input) => {
          input.name = input.name.replace(/new_types\[(?:\d+|__i__)\]/, `new_types[${i}]`);
        });
        const price = row.querySelector('[data-type-price]');
        if (price instanceof HTMLInputElement) {
          price.dataset.typeNameRef = `new_types[${i}][name_it]`;
        }
        const removeBtn = row.querySelector('[data-member-type-remove]');
        if (removeBtn instanceof HTMLElement) {
          const keepOne = !hasExisting && rows.length <= 1;
          removeBtn.hidden = keepOne;
        }
      });
    };

    block.querySelectorAll('.setup-membership-card').forEach((card) => bindCardI18n(card));

    addBtn?.addEventListener('click', () => {
      if (!newList || !(template instanceof HTMLTemplateElement)) return;
      const node = template.content.firstElementChild?.cloneNode(true);
      if (!(node instanceof HTMLElement)) return;
      newList.appendChild(node);
      reindexNewTypes();
      bindCardI18n(node);
      node.querySelector('[data-type-name-it]')?.focus?.();
      block.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    });

    newList?.addEventListener('click', (event) => {
      const btn = event.target instanceof Element
        ? event.target.closest('[data-member-type-remove]')
        : null;
      if (!btn) return;
      const row = btn.closest('[data-member-type-new-row]');
      if (!(row instanceof HTMLElement) || !newList) return;
      const rows = newList.querySelectorAll('[data-member-type-new-row]');
      if (!hasExisting && rows.length <= 1) return;
      row.remove();
      reindexNewTypes();
      block.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    });

    reindexNewTypes();

    const form = block.closest('form');
    if (form && form.dataset.memberTypesFreeGate !== '1') {
      form.dataset.memberTypesFreeGate = '1';
      form.addEventListener('submit', async (event) => {
        if (form.dataset.memberTypesFreeConfirmed === '1') return;
        if (form.querySelector('[data-setup-defer-flag]')?.value === '1') return;
        if (!form.querySelector('[data-setup-member-types]')) return;

        const freeNames = [];
        form.querySelectorAll('[data-type-price]').forEach((priceInput) => {
          const raw = String(priceInput.value || '').trim().replace(',', '.');
          if (raw === '') return;
          const amount = Number(raw);
          if (!Number.isFinite(amount) || amount > 0) return;
          const refName = priceInput.dataset.typeNameRef || '';
          const nameInput = refName
            ? form.querySelector(`[name="${CSS.escape(refName)}"]`)
            : priceInput.closest('.setup-membership-card')?.querySelector('[data-type-name-it]');
          const name = (nameInput?.value || '').trim() || '—';
          freeNames.push(name);
        });
        if (freeNames.length === 0) return;

        event.preventDefault();
        event.stopPropagation();
        const msg = freeNames
          .map((name) => String(freeTpl).replaceAll(':name', name))
          .join('\n\n');
        const ok = await appConfirm(msg, {
          confirmLabel: freeOk,
          cancelLabel: freeCancel,
        });
        if (!ok) return;
        form.dataset.memberTypesFreeConfirmed = '1';
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else HTMLFormElement.prototype.submit.call(form);
      }, true);
    }
  });
}

function initSetupEnrollment(root = document) {
  root.querySelectorAll('[data-setup-enrollment]').forEach((box) => {
    if (box.dataset.enrollmentReady === '1') return;
    box.dataset.enrollmentReady = '1';

    const radios = [...box.querySelectorAll('[data-enrollment-radio]')];
    const select = box.querySelector('[data-enrollment-select]');
    const detail = box.querySelector('[data-enrollment-detail]');

    const currentValue = () => {
      const checked = box.querySelector('[data-enrollment-radio]:checked');
      if (checked) return checked.value || 'none';
      return select?.value || 'none';
    };

    const sync = () => {
      const val = currentValue();
      box.querySelectorAll('[data-enrollment-card]').forEach((card) => {
        const input = card.querySelector('[data-enrollment-radio]');
        const on = !!(input && input.checked && !input.disabled);
        card.classList.toggle('is-selected', on);
      });
      const tpl = box.querySelector(`[data-enrollment-detail-for="${val}"]`);
      if (detail) {
        detail.textContent = tpl?.textContent?.trim() || '';
        detail.hidden = detail.textContent === '';
      }
    };

    radios.forEach((radio) => {
      radio.addEventListener('change', sync);
      // Disabled OTP card: show mail hint if user tries to activate it.
      radio.addEventListener('click', (event) => {
        if (!radio.disabled) return;
        event.preventDefault();
        const hint = box.querySelector('[data-enrollment-otp-hint]');
        if (hint) {
          hint.classList.add('is-emphasised');
          hint.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      });
    });
    // Clicking the disabled card label should also emphasise the hint.
    box.querySelectorAll('.setup-enrollment-card.is-disabled').forEach((card) => {
      card.addEventListener('click', (event) => {
        event.preventDefault();
        const hint = box.querySelector('[data-enrollment-otp-hint]');
        if (hint) {
          hint.classList.add('is-emphasised');
          hint.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
      });
    });
    select?.addEventListener('change', sync);
    sync();
  });
}

function initSetupMembershipPeriods(root = document) {
  const msg = document.body?.dataset?.msgPeriodEndBeforeStart
    || 'La data di fine deve essere uguale o successiva alla data di inizio.';
  const nextTpl = root.querySelector('[data-setup-membership-periods]')?.dataset?.msgNextPeriod
    || document.body?.dataset?.msgNextPeriod
    || 'Prossimo periodo automatico: :from → :to';

  const shiftYear = (iso) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const [y, m, d] = iso.split('-').map((n) => Number(n));
    const dt = new Date(Date.UTC(y + 1, m - 1, d));
    if (Number.isNaN(dt.getTime())) return '';
    // Keep calendar day when possible (handles leap-day edge by Date UTC rollover).
    const yy = dt.getUTCFullYear();
    const mm = String(dt.getUTCMonth() + 1).padStart(2, '0');
    const dd = String(dt.getUTCDate()).padStart(2, '0');
    return `${yy}-${mm}-${dd}`;
  };

  const formatIt = (iso) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const [y, m, d] = iso.split('-');
    return `${d}/${m}/${y}`;
  };

  root.querySelectorAll('[data-setup-membership-periods]').forEach((block) => {
    if (block.dataset.periodsBound === '1') return;
    block.dataset.periodsBound = '1';
    const previewTpl = block.dataset.msgNextPeriod || nextTpl;

    const bindPair = (startInput, endInput, previewEl = null) => {
      if (!startInput || !endInput) return;
      const validate = () => {
        const start = startInput.value;
        const end = endInput.value;
        endInput.setCustomValidity('');
        if (start && end && end < start) {
          endInput.setCustomValidity(msg);
        }
        if (previewEl instanceof HTMLElement) {
          const nextStart = shiftYear(start);
          const nextEnd = shiftYear(end);
          if (nextStart && nextEnd && (!end || end >= start)) {
            previewEl.hidden = false;
            previewEl.textContent = String(previewTpl)
              .replaceAll(':from', formatIt(nextStart))
              .replaceAll(':to', formatIt(nextEnd));
          } else {
            previewEl.hidden = true;
            previewEl.textContent = '';
          }
        }
      };
      startInput.addEventListener('change', validate);
      endInput.addEventListener('change', validate);
      startInput.addEventListener('input', validate);
      endInput.addEventListener('input', validate);
      // Native date pickers open on the current value when set; keep focus path clean.
      [startInput, endInput].forEach((input) => {
        input.addEventListener('focus', () => {
          if (!input.value) return;
          try {
            input.showPicker?.();
          } catch {
            // Some browsers only allow showPicker from a direct user gesture on click.
          }
        });
        input.addEventListener('click', () => {
          if (!input.value) return;
          try {
            input.showPicker?.();
          } catch {
            /* ignore */
          }
        });
      });
      validate();
    };

    block.querySelectorAll('.setup-membership-card').forEach((card) => {
      const preview = card.querySelector('[data-setup-next-period-preview]');
      bindPair(
        card.querySelector('[data-period-start]'),
        card.querySelector('[data-period-end]'),
        preview
      );
    });
  });
}

function isValidItalianFiscalCode(code) {
  const cf = String(code || '').toUpperCase().replace(/\s+/g, '');
  if (!/^[A-Z]{6}[0-9LMNPQRSTUV]{2}[ABCDEHLMPRST][0-9LMNPQRSTUV]{2}[A-Z][0-9LMNPQRSTUV]{3}[A-Z]$/.test(cf)) {
    return false;
  }
  const oddMap = {
    0: 1, 1: 0, 2: 5, 3: 7, 4: 9, 5: 13, 6: 15, 7: 17, 8: 19, 9: 21,
    A: 1, B: 0, C: 5, D: 7, E: 9, F: 13, G: 15, H: 17, I: 19, J: 21,
    K: 2, L: 4, M: 18, N: 20, O: 11, P: 3, Q: 6, R: 8, S: 12, T: 14,
    U: 16, V: 10, W: 22, X: 25, Y: 24, Z: 23,
  };
  const evenMap = {};
  for (let i = 0; i <= 9; i += 1) evenMap[String(i)] = i;
  for (let i = 0; i < 26; i += 1) evenMap[String.fromCharCode(65 + i)] = i;
  let sum = 0;
  for (let i = 0; i < 15; i += 1) {
    const ch = cf[i];
    sum += (i % 2 === 0) ? (oddMap[ch] || 0) : (evenMap[ch] || 0);
  }
  return String.fromCharCode((sum % 26) + 65) === cf[15];
}

function initPeopleList(list) {
  if (list.dataset.peopleListBound === '1') return;
  list.dataset.peopleListBound = '1';

  const rows = list.querySelector('[data-people-rows]');
  const template = list.querySelector('[data-people-template]');
  const addBtn = list.querySelector('[data-people-add]');
  if (!rows || !template || !addBtn) return;

  const form = list.closest('form');
  const root = list.closest('[data-setup-wizard]') || document;
  const dialog = root.querySelector('[data-setup-people-cf-dialog]');
  const dialogForm = dialog?.querySelector('[data-setup-people-cf-form]');
  const dialogStatus = dialog?.querySelector('[data-setup-people-cf-status]');
  const dialogFirst = dialog?.querySelector('[data-cf-dialog-first]');
  const dialogLast = dialog?.querySelector('[data-cf-dialog-last]');
  const dialogBirth = dialog?.querySelector('[data-cf-dialog-birth]');
  const dialogGender = dialog?.querySelector('[data-cf-dialog-gender]');
  const dialogBirthPlace = dialog?.querySelector('[data-birth-place-input]');
  const dialogCancel = dialog?.querySelector('[data-setup-people-cf-cancel]');
  let calcTargetRow = null;

  const msgMismatch = list.dataset.msgCfMismatch || 'Il codice fiscale potrebbe non essere coerente con nome e cognome. Continuare?';
  const msgUnderage = list.dataset.msgCfUnderage || 'Dal codice fiscale risulta un’età inferiore a 18 anni. Continuare?';
  const msgContinue = list.dataset.msgCfContinue || 'Continua comunque';
  const msgFix = list.dataset.msgCfFix || 'Correggi';
  const msgCfRequired = list.dataset.msgCfRequired
    || form?.dataset.msgFieldRequired
    || 'Campo obbligatorio.';
  const msgCfInvalid = list.dataset.msgCfInvalid || 'Codice fiscale non valido.';
  const msgCfIncomplete = list.dataset.msgCfIncomplete || 'Compila nome, cognome, sesso, data e luogo di nascita.';

  const setCfValidity = (cfInput, filled) => {
    if (!(cfInput instanceof HTMLInputElement)) return;
    cfInput.required = filled;
    const raw = cfInput.value.trim().toUpperCase();
    if (!filled && raw === '') {
      cfInput.setCustomValidity('');
      cfInput.classList.remove('is-invalid', 'is-valid');
      return;
    }
    if (raw === '') {
      cfInput.setCustomValidity(msgCfRequired);
      cfInput.classList.add('is-invalid');
      cfInput.classList.remove('is-valid');
      return;
    }
    if (!isValidItalianFiscalCode(raw)) {
      cfInput.setCustomValidity(msgCfInvalid);
      cfInput.classList.add('is-invalid');
      cfInput.classList.remove('is-valid');
      return;
    }
    cfInput.setCustomValidity('');
    cfInput.classList.remove('is-invalid');
    cfInput.classList.add('is-valid');
  };

  const syncPeopleCfRequired = () => {
    rows.querySelectorAll('[data-people-row]').forEach((row) => {
      const first = row.querySelector('input[name*="[first_name]"]')?.value?.trim() || '';
      const last = row.querySelector('input[name*="[last_name]"]')?.value?.trim() || '';
      const cfInput = row.querySelector('input[data-people-cf], input[name*="[fiscal_code]"]');
      const nameFilled = !!(first || last);
      const visible = !row.hidden;
      const star = row.querySelector('[data-people-cf-star]');
      if (star instanceof HTMLElement) {
        star.hidden = !nameFilled;
      }
      // Hidden pager rows must not block the CTA with "not focusable" errors.
      setCfValidity(cfInput, nameFilled && visible);
    });
    form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
  };

  // One person at a time: the pager keeps long boards readable on small screens.
  const pager = list.querySelector('[data-people-pager]');
  const pagerPrev = list.querySelector('[data-people-prev]');
  const pagerNext = list.querySelector('[data-people-next]');
  const pagerCounter = list.querySelector('[data-people-counter]');
  let activePerson = 0;

  const personRows = () => [...rows.querySelectorAll('[data-people-row]')];

  const showPerson = (index) => {
    const items = personRows();
    if (!items.length) {
      return;
    }
    activePerson = Math.min(Math.max(index, 0), items.length - 1);
    items.forEach((row, i) => {
      row.hidden = i !== activePerson;
    });
    if (pager instanceof HTMLElement) {
      pager.hidden = items.length < 2;
    }
    if (pagerCounter instanceof HTMLElement) {
      const tpl = pagerCounter.dataset.template || 'Persona :current di :total';
      pagerCounter.textContent = tpl
        .replaceAll(':current', String(activePerson + 1))
        .replaceAll(':total', String(items.length));
    }
    if (pagerPrev instanceof HTMLButtonElement) pagerPrev.disabled = activePerson === 0;
    if (pagerNext instanceof HTMLButtonElement) pagerNext.disabled = activePerson === items.length - 1;
    syncPeopleCfRequired();
  };

  const currentPersonRow = () => personRows()[activePerson] || null;

  const personRowHasData = (row) => ['[data-people-first]', '[data-people-last]', '[data-people-cf]']
    .some((sel) => (row.querySelector(sel)?.value?.trim() || '') !== '');

  const canLeaveCurrentPerson = () => {
    const row = currentPersonRow();
    if (!(row instanceof HTMLElement) || !personRowHasData(row)) {
      return true;
    }
    const invalid = [...row.querySelectorAll('input, select')].find((el) => !el.checkValidity());
    if (invalid instanceof HTMLElement) {
      invalid.reportValidity();
      return false;
    }
    return true;
  };

  const revealPersonRow = (row) => {
    const index = personRows().indexOf(row);
    if (index >= 0) {
      showPerson(index);
    }
  };

  pagerPrev?.addEventListener('click', () => {
    if (canLeaveCurrentPerson()) showPerson(activePerson - 1);
  });
  pagerNext?.addEventListener('click', () => {
    if (canLeaveCurrentPerson()) showPerson(activePerson + 1);
  });

  rows.addEventListener('input', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.matches('[data-people-cf]')) {
      target.value = target.value.toUpperCase();
    }
    syncPeopleCfRequired();
  });
  rows.addEventListener('change', syncPeopleCfRequired);
  showPerson(0);

  const reindex = () => {
    [...rows.querySelectorAll('[data-people-row]')].forEach((row, i) => {
      row.querySelectorAll('input[name], select[name], textarea[name]').forEach((input) => {
        input.name = input.name.replace(/\[(?:\d+|__i__)\]/, `[${i}]`);
      });
    });
  };

  const normalizeName = (value) => String(value || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
    .replace(/[^A-Z]/g, '');

  const consonants = (value) => value.replace(/[AEIOU]/g, '');
  const vowels = (value) => value.replace(/[^AEIOU]/g, '');

  const surnameCode = (surname) => (consonants(surname) + vowels(surname) + 'XXX').slice(0, 3);
  const nameCode = (name) => {
    const cons = consonants(name);
    if (cons.length >= 4) return cons[0] + cons[2] + cons[3];
    return (cons + vowels(name) + 'XXX').slice(0, 3);
  };

  const cfMatchesName = (cf, firstName, lastName) => {
    const code = String(cf || '').toUpperCase().replace(/\s+/g, '');
    if (!isValidItalianFiscalCode(code)) return false;
    const first = normalizeName(firstName);
    const last = normalizeName(lastName);
    if (!first || !last) return true;
    return code.slice(0, 3) === surnameCode(last) && code.slice(3, 6) === nameCode(first);
  };

  const cfIsAdult = (cf) => {
    const code = String(cf || '').toUpperCase().replace(/\s+/g, '');
    if (!isValidItalianFiscalCode(code)) return true;
    const months = { A: 1, B: 2, C: 3, D: 4, E: 5, H: 6, L: 7, M: 8, P: 9, R: 10, S: 11, T: 12 };
    const yy = Number(code.slice(6, 8));
    const month = months[code[8]];
    let day = Number(code.slice(9, 11));
    if (!month || !Number.isFinite(yy) || !Number.isFinite(day)) return true;
    if (day >= 41) day -= 40;
    if (day < 1 || day > 31) return true;
    const nowYear = new Date().getFullYear();
    const candidates = [1900 + yy, 2000 + yy]
      .filter((y) => y >= nowYear - 120 && y <= nowYear)
      .map((y) => new Date(y, month - 1, day))
      .filter((d) => d.getMonth() === month - 1 && d.getDate() === day);
    if (candidates.length === 0) return true;
    const birth = candidates[candidates.length - 1];
    const adult = new Date(birth);
    adult.setFullYear(adult.getFullYear() + 18);
    return adult <= new Date();
  };

  const personLabel = (row) => {
    const first = row.querySelector('input[name*="[first_name]"]')?.value?.trim() || '';
    const last = row.querySelector('input[name*="[last_name]"]')?.value?.trim() || '';
    return `${first} ${last}`.trim() || 'questa persona';
  };

  const fillTpl = (tpl, name) => String(tpl || '').replaceAll(':name', name);

  const setDialogStatus = (msg) => {
    if (!(dialogStatus instanceof HTMLElement)) return;
    const text = String(msg || '').trim();
    dialogStatus.textContent = text;
    dialogStatus.hidden = text === '';
    dialogStatus.classList.toggle('is-error', text !== '');
  };

  const openCfDialog = (row) => {
    if (!(dialog instanceof HTMLDialogElement) || !dialogForm) return;
    calcTargetRow = row;
    const first = row.querySelector('[data-people-first], input[name*="[first_name]"]')?.value?.trim() || '';
    const last = row.querySelector('[data-people-last], input[name*="[last_name]"]')?.value?.trim() || '';
    if (dialogFirst instanceof HTMLInputElement) dialogFirst.value = first;
    if (dialogLast instanceof HTMLInputElement) dialogLast.value = last;
    if (dialogBirth instanceof HTMLInputElement) dialogBirth.value = '';
    if (dialogGender instanceof HTMLSelectElement) dialogGender.value = '';
    if (dialogBirthPlace instanceof HTMLInputElement) {
      dialogBirthPlace.value = '';
      dialogBirthPlace.dataset.geoPicked = '0';
    }
    setDialogStatus('');
    initPlaceSuggest(dialog);
    initBirthDateFields(dialog);
    if (typeof dialog.showModal === 'function') dialog.showModal();
    else dialog.setAttribute('open', 'open');
    (dialogFirst instanceof HTMLInputElement ? dialogFirst : dialogBirth)?.focus();
  };

  const closeCfDialog = () => {
    if (dialog instanceof HTMLDialogElement && dialog.open) dialog.close();
    calcTargetRow = null;
  };

  addBtn.addEventListener('click', () => {
    const html = template.innerHTML.replaceAll('__i__', String(rows.children.length));
    rows.insertAdjacentHTML('beforeend', html);
    reindex();
    const scope = list.closest('form') || list || document;
    initPlaceSuggest(scope);
    initPersonNameCase(scope);
    showPerson(personRows().length - 1);
  });

  const importBox = list.closest('.setup-people')?.querySelector('[data-setup-runts-board-import]')
    || root.querySelector('[data-setup-runts-board-import]');
  const importBtn = importBox?.querySelector('[data-setup-runts-board-import-btn]');
  importBtn?.addEventListener('click', () => {
    let people = [];
    try {
      people = JSON.parse(importBox?.dataset?.runtsPeople || '[]');
    } catch {
      people = [];
    }
    if (!Array.isArray(people) || people.length === 0) return;

    const isRowEmpty = (row) => {
      const first = row.querySelector('[data-people-first]')?.value?.trim() || '';
      const last = row.querySelector('[data-people-last]')?.value?.trim() || '';
      const cf = row.querySelector('[data-people-cf]')?.value?.trim() || '';
      return !first && !last && !cf;
    };

    // Drop a single blank starter row before importing.
    const current = [...rows.querySelectorAll('[data-people-row]')];
    if (current.length === 1 && isRowEmpty(current[0])) {
      current[0].remove();
    }

    people.forEach((person) => {
      const first = String(person?.first_name || '').trim();
      const last = String(person?.last_name || '').trim();
      if (!first || !last) return;
      const already = [...rows.querySelectorAll('[data-people-row]')].some((row) => {
        const f = row.querySelector('[data-people-first]')?.value?.trim().toLowerCase() || '';
        const l = row.querySelector('[data-people-last]')?.value?.trim().toLowerCase() || '';
        return f === first.toLowerCase() && l === last.toLowerCase();
      });
      if (already) return;
      const html = template.innerHTML.replaceAll('__i__', String(rows.children.length));
      rows.insertAdjacentHTML('beforeend', html);
      const row = rows.lastElementChild;
      if (!(row instanceof HTMLElement)) return;
      const firstInput = row.querySelector('[data-people-first]');
      const lastInput = row.querySelector('[data-people-last]');
      const officeSelect = row.querySelector('[data-people-office]');
      if (firstInput instanceof HTMLInputElement) firstInput.value = personNameCase(first);
      if (lastInput instanceof HTMLInputElement) lastInput.value = personNameCase(last);
      if (officeSelect instanceof HTMLSelectElement && person.office_role) {
        officeSelect.value = String(person.office_role);
      }
    });
    reindex();
    initPersonNameCase(list.closest('form') || list || document);
    showPerson(0);
    if (importBox instanceof HTMLElement) importBox.hidden = true;
  });

  rows.addEventListener('click', (event) => {
    const calcBtn = event.target.closest('[data-people-cf-calc]');
    if (calcBtn) {
      const row = calcBtn.closest('[data-people-row]');
      if (row) openCfDialog(row);
      return;
    }
    const btn = event.target.closest('[data-people-remove]');
    if (!btn) return;
    const row = btn.closest('[data-people-row]');
    if (!row) return;
    if (rows.children.length <= 1) {
      row.querySelectorAll('input').forEach((input) => { input.value = ''; });
      row.querySelectorAll('select').forEach((select) => { select.value = ''; });
      showPerson(0);
      return;
    }
    row.remove();
    reindex();
    showPerson(Math.min(activePerson, personRows().length - 1));
  });

  dialogCancel?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    closeCfDialog();
  });

  const applyCfFromDialog = async () => {
    if (!(calcTargetRow instanceof HTMLElement)) {
      closeCfDialog();
      return;
    }
    const first = (dialogFirst instanceof HTMLInputElement ? dialogFirst.value : '').trim();
    const last = (dialogLast instanceof HTMLInputElement ? dialogLast.value : '').trim();
    const birth = (dialogBirth instanceof HTMLInputElement ? dialogBirth.value : '').trim();
    const gender = (dialogGender instanceof HTMLSelectElement ? dialogGender.value : '').trim();
    const place = (dialogBirthPlace instanceof HTMLInputElement ? dialogBirthPlace.value : '').trim();
    const requiredInputs = [dialogFirst, dialogLast, dialogBirth, dialogGender, dialogBirthPlace];
    for (const el of requiredInputs) {
      if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement) {
        if (!el.checkValidity()) {
          setDialogStatus(msgCfIncomplete);
          el.reportValidity();
          return;
        }
      }
    }
    if (!first || !last || !birth || !gender || !place) {
      setDialogStatus(msgCfIncomplete);
      return;
    }
    const applyBtn = dialog?.querySelector('[data-setup-people-cf-apply]');
    if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = true;
    setDialogStatus('');
    try {
      const body = new URLSearchParams({
        first_name: first,
        last_name: last,
        birth_date: birth,
        gender,
        birth_place: place,
      });
      body.set('_token', form?.dataset.csrf || '');
      const res = await fetch(form?.dataset.cfUrl || '/api/fiscal-code', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-Token': form?.dataset.csrf || '',
          'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
        body,
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.ok || !data.fiscal_code) {
        setDialogStatus(data.error || msgCfIncomplete);
        return;
      }
      const firstInput = calcTargetRow.querySelector('[data-people-first], input[name*="[first_name]"]');
      const lastInput = calcTargetRow.querySelector('[data-people-last], input[name*="[last_name]"]');
      const cfInput = calcTargetRow.querySelector('[data-people-cf], input[name*="[fiscal_code]"]');
      if (firstInput instanceof HTMLInputElement && !firstInput.value.trim()) firstInput.value = personNameCase(first);
      if (lastInput instanceof HTMLInputElement && !lastInput.value.trim()) lastInput.value = personNameCase(last);
      if (cfInput instanceof HTMLInputElement) {
        cfInput.value = String(data.fiscal_code).toUpperCase();
        cfInput.dispatchEvent(new Event('input', { bubbles: true }));
      }
      syncPeopleCfRequired();
      closeCfDialog();
    } catch {
      setDialogStatus(msgCfIncomplete);
    } finally {
      if (applyBtn instanceof HTMLButtonElement) applyBtn.disabled = false;
    }
  };

  dialog?.querySelector('[data-setup-people-cf-apply]')?.addEventListener('click', (event) => {
    event.preventDefault();
    event.stopPropagation();
    applyCfFromDialog().catch(() => {});
  });

  dialog?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' && event.target instanceof HTMLElement
      && !event.target.matches('button, textarea')) {
      event.preventDefault();
      applyCfFromDialog().catch(() => {});
    }
  });

  if (form && form.dataset.peopleCfGate !== '1') {
    form.dataset.peopleCfGate = '1';
    form.addEventListener('submit', async (event) => {
      if (form.dataset.peopleCfConfirmed === '1') return;
      if (form.querySelector('[data-setup-defer-flag]')?.value === '1') return;
      if (!form.querySelector('[data-people-list]')) return;

      syncPeopleCfRequired();
      const warnings = [];
      let blocked = false;
      form.querySelectorAll('[data-people-row]').forEach((row) => {
        const first = row.querySelector('input[name*="[first_name]"]')?.value?.trim() || '';
        const last = row.querySelector('input[name*="[last_name]"]')?.value?.trim() || '';
        const cf = row.querySelector('input[name*="[fiscal_code]"]')?.value?.trim() || '';
        const organ = row.querySelector('select[name*="[organ_type]"]')?.value?.trim() || '';
        if (!first && !last && !cf && !organ) return;
        const cfInput = row.querySelector('input[name*="[fiscal_code]"]');
        if ((first || last) && !cf) {
          blocked = true;
          if (cfInput instanceof HTMLInputElement) {
            revealPersonRow(row);
            cfInput.setCustomValidity(msgCfRequired);
            cfInput.reportValidity();
          }
          return;
        }
        if (cf && !isValidItalianFiscalCode(cf)) {
          blocked = true;
          if (cfInput instanceof HTMLInputElement) {
            revealPersonRow(row);
            cfInput.setCustomValidity(msgCfInvalid);
            cfInput.reportValidity();
          }
          return;
        }
        if (cfInput instanceof HTMLInputElement) cfInput.setCustomValidity('');
        const label = personLabel(row);
        if (cf && first && last && !cfMatchesName(cf, first, last)) {
          warnings.push(fillTpl(msgMismatch, label));
        }
        if (cf && !cfIsAdult(cf)) {
          warnings.push(fillTpl(msgUnderage, label));
        }
      });
      if (blocked) {
        event.preventDefault();
        event.stopPropagation();
        return;
      }
      if (warnings.length === 0) return;

      event.preventDefault();
      event.stopPropagation();
      const ok = await appConfirm(warnings.join('\n\n'), {
        confirmLabel: msgContinue,
        cancelLabel: msgFix,
      });
      if (!ok) return;
      form.dataset.peopleCfConfirmed = '1';
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else HTMLFormElement.prototype.submit.call(form);
    }, true);
  }
}

function resolveGeoUrls(root) {
  const from = (el) => {
    if (!el || !el.dataset) return null;
    const citiesUrl = el.dataset.citiesUrl || '';
    const addressesUrl = el.dataset.addressesUrl || '';
    const capUrl = el.dataset.capUrl || '';
    const provincesUrl = el.dataset.provincesUrl || '';
    if (citiesUrl && addressesUrl) {
      return { citiesUrl, addressesUrl, capUrl, provincesUrl };
    }
    return null;
  };

  return from(root)
    || from(root?.closest?.('[data-cities-url][data-addresses-url]'))
    || from(document.querySelector('[data-cities-url][data-addresses-url]'))
    || from(document.body)
    || null;
}

function geoScopeFor(cityInput) {
  return cityInput.closest('[data-geo-scope], [data-people-row], .setup-address, .setup-president, [data-member-form], form')
    || cityInput.parentElement
    || document;
}

function geoConfirmMessage(template, suggestion) {
  const label = String(suggestion || '').trim();
  const tpl = String(template || 'Intendevi :suggestion?');
  return tpl.replaceAll(':suggestion', label);
}

function geoConfirmLabelsFromBody() {
  return {
    yes: document.body?.dataset?.msgGeoConfirmYes || 'Sì, usa questo',
    no: document.body?.dataset?.msgGeoConfirmNo || 'No, lascio così',
  };
}

async function resolveGeoQuery(url, params) {
  const qs = new URLSearchParams({ resolve: '1', ...params });
  const res = await fetch(`${url}?${qs.toString()}`);
  if (!res.ok) return null;
  return res.json().catch(() => null);
}

function geoCityNotFoundMessage(template, city) {
  const label = String(city || '').trim();
  const tpl = String(template || 'La città ":city" non è stata trovata.');
  return tpl.replaceAll(':city', label);
}

function geoFieldNotFoundMessage(template, value) {
  const label = String(value || '').trim();
  const tpl = String(template || 'Valore non trovato.');
  return tpl.replaceAll(':value', label).replaceAll(':city', label);
}

function clearGeoCityError(input) {
  if (!input) return;
  input.classList.remove('input-invalid');
  input.setCustomValidity('');
}

function clearGeoFieldError(input) {
  clearGeoCityError(input);
  if (input instanceof HTMLInputElement) {
    input.classList.remove('is-geo-forced', 'is-invalid', 'input-invalid');
  }
}

function geoAddressForcePanel(input) {
  if (!(input instanceof HTMLInputElement)) return null;
  return input.closest('.suggest-field, .setup-field, label')?.querySelector('[data-geo-address-force-panel]')
    || null;
}

function hideGeoAddressForcePanel(input) {
  const panel = geoAddressForcePanel(input);
  if (!(panel instanceof HTMLElement)) return;
  panel.hidden = true;
  panel.classList.remove('is-forced');
  const warn = panel.querySelector('[data-geo-address-warn]');
  if (warn) warn.textContent = '';
  const suggestBtn = panel.querySelector('[data-geo-address-suggest-use]');
  if (suggestBtn instanceof HTMLButtonElement) {
    suggestBtn.hidden = true;
    suggestBtn.onclick = null;
  }
}

function showGeoAddressForcePanel(input, options = {}) {
  if (!(input instanceof HTMLInputElement)) return;
  const panel = geoAddressForcePanel(input);
  if (!(panel instanceof HTMLElement)) return;
  const typed = input.value.trim();
  const hintTpl = document.body?.dataset?.msgGeoAddressNotFoundHint
    || '⚠️ Non troviamo questa via sulle mappe. Se sei sicuro, conferma l’indirizzo inserito.';
  const forceTpl = document.body?.dataset?.msgGeoAddressForceNamed
    || document.body?.dataset?.msgGeoAddressForce
    || 'Conferma indirizzo inserito';
  const useTpl = document.body?.dataset?.msgGeoAddressUseSuggestion || 'Usa «:suggestion»';
  const warn = panel.querySelector('[data-geo-address-warn]');
  const forceBtn = panel.querySelector('[data-geo-address-force]');
  const suggestBtn = panel.querySelector('[data-geo-address-suggest-use]');
  if (warn) {
    warn.textContent = String(options.message || hintTpl).replaceAll(':value', typed);
  }
  if (forceBtn instanceof HTMLButtonElement) {
    forceBtn.textContent = forceTpl.replaceAll(':value', typed || '…');
    forceBtn.hidden = false;
    forceBtn.onclick = () => applyGeoAddressForce(input);
  }
  if (suggestBtn instanceof HTMLButtonElement) {
    const suggestion = String(options.suggestionLabel || '').trim();
    const applySuggestion = options.applySuggestion;
    if (suggestion && typeof applySuggestion === 'function') {
      suggestBtn.hidden = false;
      suggestBtn.textContent = useTpl.replaceAll(':suggestion', suggestion);
      suggestBtn.onclick = () => {
        applySuggestion();
        input.dataset.geoPicked = '1';
        delete input.dataset.geoForced;
        input.classList.remove('is-geo-forced');
        clearGeoFieldError(input);
        hideGeoAddressForcePanel(input);
        refreshGeoScopeValidity(geoScopeFor(input));
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
      };
    } else {
      suggestBtn.hidden = true;
      suggestBtn.onclick = null;
    }
  }
  panel.hidden = false;
  panel.classList.toggle('is-forced', input.dataset.geoForced === '1');
  input.dataset.geoPicked = '0';
  delete input.dataset.geoForced;
  input.classList.remove('is-geo-forced');
  input.classList.add('input-invalid');
  const msg = document.body?.dataset?.msgGeoAddressRequired
    || 'Seleziona una via dall’elenco oppure conferma l’indirizzo inserito.';
  input.setCustomValidity(msg);
  refreshGeoScopeValidity(geoScopeFor(input));
  input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
}

function applyGeoAddressForce(input) {
  if (!(input instanceof HTMLInputElement) || !input.value.trim()) return;
  input.dataset.geoForced = '1';
  input.dataset.geoPicked = '1';
  input.classList.remove('input-invalid', 'is-invalid');
  input.classList.add('is-geo-forced');
  input.setCustomValidity('');
  const panel = geoAddressForcePanel(input);
  if (panel instanceof HTMLElement) {
    panel.hidden = false;
    panel.classList.add('is-forced');
    const warn = panel.querySelector('[data-geo-address-warn]');
    if (warn) {
      warn.textContent = document.body?.dataset?.msgGeoAddressForcedOk
        || 'Indirizzo confermato così com’è (non trovato sulle mappe).';
    }
    const suggestBtn = panel.querySelector('[data-geo-address-suggest-use]');
    if (suggestBtn instanceof HTMLButtonElement) suggestBtn.hidden = true;
    const forceBtn = panel.querySelector('[data-geo-address-force]');
    if (forceBtn instanceof HTMLButtonElement) forceBtn.hidden = true;
  }
  refreshGeoScopeValidity(geoScopeFor(input));
  input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
}

async function showGeoFieldNotFound(input, template, options = {}) {
  if (!input) return;
  // Streets: inline warn + force — never a blocking modal.
  if (input.matches('[data-address-input]')) {
    showGeoAddressForcePanel(input, {
      message: document.body?.dataset?.msgGeoAddressNotFoundHint
        || geoFieldNotFoundMessage(template, input.value.trim()),
    });
    return;
  }
  const message = geoFieldNotFoundMessage(template, input.value.trim());
  input.dataset.geoPicked = '0';
  input.classList.add('input-invalid');
  input.setCustomValidity(message);
  const okLabel = document.body?.dataset?.msgGeoCityNotFoundOk || 'Ok, la correggo';
  await appConfirm(message, { alert: true, confirmLabel: okLabel });
  if (!options.keepValue) {
    input.value = '';
  }
  clearGeoFieldError(input);
  if (input.matches('[data-birth-place-input]')) {
    input.closest('form')?.dispatchEvent(new Event('cf:refresh'));
  }
  input.focus();
  input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
}

async function showGeoCityNotFound(input, template) {
  await showGeoFieldNotFound(input, template);
}

function fillGeoCapFromCityItem(scope, item) {
  if (!scope || !item || scope.dataset.geoForeign === '1') return;
  const postalInput = scope.querySelector('[data-postal-code]');
  if (!(postalInput instanceof HTMLInputElement)) return;
  // Prefer an explicit 5-digit CAP; if the registry has a range/list, take the first valid one.
  const raw = String(item.cap || item.postal_code || '');
  const match = raw.match(/\d{5}/);
  const cap = match ? match[0] : raw.replace(/\D+/g, '');
  if (cap.length !== 5) return;
  const current = postalInput.value.replace(/\D+/g, '');
  // Always sync CAP from the validated city when empty or still matching the previous expected CAP.
  const expected = String(scope.dataset.geoExpectedCap || '').replace(/\D+/g, '');
  if (current !== '' && current !== cap && current !== expected) return;
  postalInput.value = cap;
  postalInput.dataset.geoPicked = '1';
  postalInput.setCustomValidity('');
  scope.dataset.geoExpectedCap = cap;
  if (item.provincia) scope.dataset.geoProvinceSigla = String(item.provincia);
  if (item.provincia_name) scope.dataset.geoProvinceName = String(item.provincia_name);
}

function applyGeoComuneToScope(scope, item) {
  if (!scope || !item) return;
  const cityInput = scope.querySelector('[data-city-input]');
  const postalInput = scope.querySelector('[data-postal-code]');
  const provinceInput = scope.querySelector('[data-province-input]');
  if (cityInput instanceof HTMLInputElement && item.city) {
    cityInput.value = item.city;
    cityInput.dataset.geoPicked = '1';
    clearGeoFieldError(cityInput);
  }
  if (postalInput instanceof HTMLInputElement && item.cap) {
    postalInput.value = item.cap;
    postalInput.dataset.geoPicked = '1';
  }
  if (provinceInput instanceof HTMLInputElement) {
    const provinceName = String(item.provincia_name || item.name || '').trim();
    if (provinceName) {
      // Always sync province from the selected municipality — never keep a stale manual value.
      provinceInput.value = provinceName;
      provinceInput.dataset.geoPicked = '1';
      clearGeoFieldError(provinceInput);
    }
  }
  if (item.provincia) scope.dataset.geoProvinceSigla = String(item.provincia);
  if (item.provincia_name) scope.dataset.geoProvinceName = String(item.provincia_name);
  if (item.cap) scope.dataset.geoExpectedCap = String(item.cap);
}

function refreshGeoScopeValidity(scope) {
  if (!scope) return;
  if (scope.dataset.geoForeign === '1') {
    scope.querySelectorAll('[data-city-input], [data-address-input], [data-province-input], [data-postal-code], [data-birth-place-input]').forEach((el) => {
      if (el instanceof HTMLInputElement) {
        el.setCustomValidity('');
        el.dataset.geoPicked = '1';
      }
    });
    return;
  }
  const cityInput = scope.querySelector('[data-city-input]');
  const addressInput = scope.querySelector('[data-address-input]');
  const provinceInput = scope.querySelector('[data-province-input]');
  const msgCity = document.body?.dataset?.msgGeoCityRequired || '';
  const msgAddress = document.body?.dataset?.msgGeoAddressRequired || '';

  if (cityInput instanceof HTMLInputElement) {
    const value = cityInput.value.trim();
    if (cityInput.required && value && cityInput.dataset.geoPicked !== '1') {
      cityInput.setCustomValidity(msgCity);
    } else if (cityInput.validationMessage === msgCity) {
      cityInput.setCustomValidity('');
    }
  }
  if (addressInput instanceof HTMLInputElement) {
    const value = addressInput.value.trim();
    if (addressInput.dataset.geoForced === '1' && value) {
      addressInput.dataset.geoPicked = '1';
      addressInput.setCustomValidity('');
      addressInput.classList.add('is-geo-forced');
    } else if (addressInput.required && value && addressInput.dataset.geoPicked !== '1') {
      addressInput.setCustomValidity(msgAddress);
    } else if (addressInput.validationMessage === msgAddress) {
      addressInput.setCustomValidity('');
    }
  }
  if (provinceInput instanceof HTMLInputElement) {
    const value = provinceInput.value.trim();
    const expectedProv = String(scope.dataset.geoProvinceName || '').trim();
    const expectedSigla = String(scope.dataset.geoProvinceSigla || '').trim().toUpperCase();
    const provinceMismatchTpl = document.body?.dataset?.msgGeoProvinceCityMismatch
      || 'La provincia «:province» non corrisponde a «:city» (attesa: :expected).';
    const cityLabel = cityInput instanceof HTMLInputElement ? cityInput.value.trim() : '';
    if (value && expectedProv && cityLabel) {
      const siglaOk = expectedSigla && value.replace(/[^a-z]/gi, '').toUpperCase() === expectedSigla;
      if (value.toLowerCase() !== expectedProv.toLowerCase() && !siglaOk) {
        provinceInput.setCustomValidity(
          provinceMismatchTpl
            .replaceAll(':province', value)
            .replaceAll(':city', cityLabel)
            .replaceAll(':expected', expectedProv)
        );
      } else {
        provinceInput.setCustomValidity('');
      }
    } else if (provinceInput.required && value && provinceInput.dataset.geoPicked !== '1') {
      provinceInput.setCustomValidity(document.body?.dataset?.msgGeoProvinceNotFound || msgCity);
    } else if (provinceInput.validationMessage) {
      provinceInput.setCustomValidity('');
    }
  }

  // Drop stale CAP↔city mismatch messages when the pair is now coherent
  // (e.g. city corrected from Rotondella → Policoro while CAP stayed 75025).
  const postalInput = scope.querySelector('[data-postal-code]');
  if (postalInput instanceof HTMLInputElement && postalInput.validationMessage) {
    const cap = postalInput.value.replace(/\D+/g, '');
    const expectedCap = String(scope.dataset.geoExpectedCap || '').replace(/\D+/g, '');
    if (cap.length === 5 && expectedCap && cap === expectedCap) {
      postalInput.setCustomValidity('');
    }
  }
}

function refreshGeoFormValidity(form) {
  if (!(form instanceof HTMLFormElement)) return;
  const scopes = new Set();
  form.querySelectorAll('[data-geo-scope], .geo-address, .setup-address').forEach((el) => scopes.add(el));
  if (scopes.size === 0) {
    form.querySelectorAll('[data-city-input], [data-address-input]').forEach((input) => {
      const scope = geoScopeFor(input);
      if (scope) scopes.add(scope);
    });
  }
  scopes.forEach((scope) => refreshGeoScopeValidity(scope));
}

async function handleGeoResolveResult(data, input, applyItem, confirmTemplate, options = {}) {
  if (!data || !input || typeof applyItem !== 'function') return false;
  const notFoundTemplate = options.notFoundTemplate
    || document.body?.dataset?.msgGeoCityNotFound
    || 'Valore non trovato.';
  const isAddress = input.matches?.('[data-address-input]');
  if (data.action === 'none') {
    input.dataset.geoPicked = '1';
    clearGeoFieldError(input);
    if (input.matches?.('[data-city-input]') && data.item) {
      fillGeoCapFromCityItem(geoScopeFor(input), data.item);
    }
    if (isAddress) hideGeoAddressForcePanel(input);
    input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    return true;
  }
  if (data.action === 'not_found') {
    // The blur resolve of the same field may have picked a valid value while this request was
    // still in flight: asking again (and clearing the input on “No”) is what made the first
    // Save click look ignored.
    if (input.dataset.geoPicked === '1') {
      return true;
    }
    if (isAddress) {
      showGeoAddressForcePanel(input, {
        message: document.body?.dataset?.msgGeoAddressNotFoundHint
          || geoFieldNotFoundMessage(notFoundTemplate, input.value.trim()),
      });
      return false;
    }
    if (options.silent) {
      input.dataset.geoPicked = '0';
      input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
      return false;
    }
    await showGeoFieldNotFound(input, notFoundTemplate, options);
    return false;
  }
  if (data.action === 'apply' && data.item) {
    applyItem(data.item);
    input.dataset.geoPicked = '1';
    delete input.dataset.geoForced;
    clearGeoFieldError(input);
    if (isAddress) hideGeoAddressForcePanel(input);
    input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    return true;
  }
  if (data.action !== 'confirm' || !data.item) return false;
  // Already resolved by the blur handler while this request was running: keep that value.
  if (input.dataset.geoPicked === '1') return true;
  // Address: never block with a modal — offer suggestion + force inline.
  if (isAddress) {
    const suggestion = data.label || data.item.label || data.item.address || data.item.name || '';
    showGeoAddressForcePanel(input, {
      message: document.body?.dataset?.msgGeoAddressNotFoundHint
        || geoFieldNotFoundMessage(notFoundTemplate, input.value.trim()),
      suggestionLabel: suggestion,
      applySuggestion: () => applyItem(data.item),
    });
    return false;
  }
  if (options.silent) {
    applyItem(data.item);
    input.dataset.geoPicked = '1';
    clearGeoFieldError(input);
    input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    return true;
  }
  const suggestion = data.label || data.item.label || data.item.city || data.item.address || data.item.name || '';
  const labels = geoConfirmLabelsFromBody();
  const confirmed = await appConfirm(
    geoConfirmMessage(confirmTemplate, suggestion),
    { confirmLabel: labels.yes, cancelLabel: labels.no }
  );
  if (confirmed) {
    applyItem(data.item);
    input.dataset.geoPicked = '1';
    clearGeoFieldError(input);
    input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    return true;
  }
  await showGeoFieldNotFound(input, notFoundTemplate, options);
  return false;
}

function initPlaceSuggest(root = document) {
  const urls = resolveGeoUrls(root);
  if (!urls) return;
  const { citiesUrl, addressesUrl, capUrl, provincesUrl } = urls;
  const scopeRoot = root && root.querySelectorAll ? root : document;
  const confirmCityTpl = document.body?.dataset?.msgGeoConfirmCity || 'Intendevi :suggestion?';
  const confirmAddressTpl = document.body?.dataset?.msgGeoConfirmAddress || 'Intendevi :suggestion?';
  const confirmBirthTpl = document.body?.dataset?.msgGeoConfirmBirth || confirmCityTpl;
  const confirmProvinceTpl = document.body?.dataset?.msgGeoConfirmProvince || confirmCityTpl;
  const cityNotFoundTpl = document.body?.dataset?.msgGeoCityNotFound || 'La città ":city" non è stata trovata.';
  const addressNotFoundTpl = document.body?.dataset?.msgGeoAddressNotFound || 'Via non valida.';
  const provinceNotFoundTpl = document.body?.dataset?.msgGeoProvinceNotFound || 'Provincia non trovata.';
  const capNotFoundTpl = document.body?.dataset?.msgGeoCapNotFound || 'CAP non valido.';

  scopeRoot.querySelectorAll('[data-geo-scope]').forEach((scope) => {
    const toggle = scope.querySelector('[data-geo-foreign-toggle]');
    const flag = scope.querySelector('[data-geo-foreign-flag]');
    const hint = scope.querySelector('[data-geo-foreign-hint]');
    const inlineLabel = toggle?.closest('.geo-foreign-inline')?.querySelector('[data-geo-foreign-label]');
    if (!toggle || toggle.dataset.foreignBound === '1') return;
    toggle.dataset.foreignBound = '1';
    const applyForeign = (on) => {
      scope.dataset.geoForeign = on ? '1' : '0';
      if (toggle instanceof HTMLButtonElement) {
        toggle.setAttribute('aria-pressed', on ? 'true' : 'false');
        toggle.classList.toggle('is-active', on);
        toggle.textContent = on
          ? (toggle.dataset.labelOn || toggle.textContent)
          : (toggle.dataset.labelOff || toggle.textContent);
      } else if (toggle instanceof HTMLInputElement && toggle.type === 'checkbox') {
        toggle.checked = on;
      }
      if (inlineLabel instanceof HTMLElement) {
        inlineLabel.textContent = on
          ? (toggle.dataset.labelOn || inlineLabel.textContent)
          : (toggle.dataset.labelOff || inlineLabel.textContent);
      }
      if (flag instanceof HTMLInputElement) flag.value = on ? '1' : '0';
      if (hint instanceof HTMLElement) hint.hidden = !on;
      scope.classList.toggle('is-geo-foreign', on);
      // Soften Italian CAP/province: optional when foreign.
      const postal = scope.querySelector('[data-postal-code]');
      if (postal instanceof HTMLInputElement) {
        if (postal.dataset.wasRequired === undefined) {
          postal.dataset.wasRequired = postal.required ? '1' : '0';
        }
        postal.required = !on && postal.dataset.wasRequired === '1';
      }
      const province = scope.querySelector('[data-province-input]');
      if (province instanceof HTMLInputElement) {
        if (province.dataset.wasRequired === undefined) {
          province.dataset.wasRequired = province.required ? '1' : '0';
        }
        province.required = !on && province.dataset.wasRequired === '1';
      }
      scope.querySelectorAll('[data-city-input], [data-address-input], [data-province-input], [data-postal-code], [data-birth-place-input]').forEach((el) => {
        if (!(el instanceof HTMLInputElement)) return;
        if (on) {
          el.dataset.geoPicked = '1';
          el.setCustomValidity('');
        } else if (!el.value.trim()) {
          el.dataset.geoPicked = '0';
        }
      });
      refreshGeoScopeValidity(scope);
      scope.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    };
    if (flag instanceof HTMLInputElement && flag.value === '1') applyForeign(true);
    if (toggle instanceof HTMLInputElement && toggle.type === 'checkbox') {
      toggle.addEventListener('change', () => {
        applyForeign(toggle.checked);
      });
    } else if (toggle instanceof HTMLButtonElement) {
      toggle.addEventListener('click', () => {
        applyForeign(scope.dataset.geoForeign !== '1');
      });
    }
  });

  scopeRoot.querySelectorAll('[data-birth-place-input]').forEach((birthInput) => {
    if (birthInput.dataset.suggestBound === '1') return;
    birthInput.dataset.suggestBound = '1';
    const birthList = birthInput.closest('.suggest-wrap, .suggest-field, label, .field-block, .geo-birth-place')
      ?.querySelector('[data-birth-place-suggest]')
      || birthInput.closest('form')?.querySelector('[data-birth-place-suggest]');
    const birthScope = () => birthInput.closest('[data-geo-scope]') || geoScopeFor(birthInput);
    bindSuggest({
      input: birthInput,
      list: birthList,
      fetchItems: async (q) => {
        if (birthScope()?.dataset?.geoForeign === '1') return [];
        const res = await fetch(`${citiesUrl}?q=${encodeURIComponent(q)}`);
        const data = await res.json();
        return (data.items || []).map((item) => ({
          label: item.label,
          apply: () => { birthInput.value = item.city; },
        }));
      },
      onPick: () => birthInput.closest('form')?.dispatchEvent(new Event('cf:refresh')),
      resolve: {
        minChars: 2,
        run: async (raw) => {
          if (birthScope()?.dataset?.geoForeign === '1') {
            birthInput.dataset.geoPicked = '1';
            clearGeoFieldError(birthInput);
            return;
          }
          const data = await resolveGeoQuery(citiesUrl, { q: raw, foreign: '1' });
          await handleGeoResolveResult(data, birthInput, (item) => {
            birthInput.value = item.city || item.label || raw;
            birthInput.closest('form')?.dispatchEvent(new Event('cf:refresh'));
          }, confirmBirthTpl, { notFoundTemplate: cityNotFoundTpl });
        },
      },
    });
  });

  const scopes = [];
  scopeRoot.querySelectorAll('[data-city-input]').forEach((cityInput) => {
    const scope = geoScopeFor(cityInput);
    if (!scopes.includes(scope)) scopes.push(scope);
  });

  // Address fields without a city sibling still need binding when city exists elsewhere in form
  scopeRoot.querySelectorAll('[data-address-input]').forEach((addressInput) => {
    if (addressInput.dataset.suggestBound === '1') return;
    const scope = addressInput.closest('[data-geo-scope], [data-people-row], .setup-address, .setup-president, [data-member-form], form')
      || addressInput.parentElement;
    if (scope && !scopes.includes(scope)) scopes.push(scope);
  });

  scopes.forEach((scope) => {
    const cityInput = scope.querySelector('[data-city-input]');
    const addressInput = scope.querySelector('[data-address-input]');
    const houseNumberInput = scope.querySelector('[data-house-number]');
    const postalInput = scope.querySelector('[data-postal-code]');
    const provinceInput = scope.querySelector('[data-province-input]');
    const form = (cityInput || addressInput)?.closest('form') || scope;

    const applyProvince = (item) => {
      if (!(provinceInput instanceof HTMLInputElement) || !item) return;
      const provinceName = String(item.provincia_name || item.name || '').trim();
      if (!provinceName) return;
      // City/CAP always win over a previously typed province.
      provinceInput.value = provinceName;
      provinceInput.dataset.geoPicked = '1';
      clearGeoFieldError(provinceInput);
      if (item.provincia) scope.dataset.geoProvinceSigla = String(item.provincia);
      if (item.provincia_name) scope.dataset.geoProvinceName = String(item.provincia_name);
      if (item.cap) scope.dataset.geoExpectedCap = String(item.cap);
    };

    const markCityPicked = () => {
      if (cityInput instanceof HTMLInputElement && cityInput.value.trim()) {
        cityInput.dataset.geoPicked = '1';
        clearGeoFieldError(cityInput);
      }
    };

    const markAddressPicked = () => {
      if (addressInput instanceof HTMLInputElement && addressInput.value.trim()) {
        addressInput.dataset.geoPicked = '1';
        clearGeoFieldError(addressInput);
      }
    };

    if (postalInput instanceof HTMLInputElement && postalInput.dataset.capBound !== '1' && capUrl) {
      postalInput.dataset.capBound = '1';
      const resolveCap = async () => {
        if (scope.dataset.geoForeign === '1') return;
        const cap = postalInput.value.replace(/\D+/g, '');
        if (cap.length !== 5) return;
        const data = await resolveGeoQuery(capUrl, {
          q: cap,
          city: cityInput instanceof HTMLInputElement ? cityInput.value.trim() : '',
        });
        await handleGeoResolveResult(data, postalInput, (item) => {
          applyGeoComuneToScope(scope, item);
          if (addressInput instanceof HTMLInputElement) {
            addressInput.dispatchEvent(new Event('input', { bubbles: true }));
          }
        }, confirmCityTpl, { notFoundTemplate: capNotFoundTpl, keepValue: false });
        refreshGeoScopeValidity(scope);
        form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
      };
      postalInput.addEventListener('blur', () => { resolveCap().catch(() => {}); });
      postalInput.addEventListener('change', () => { resolveCap().catch(() => {}); });
    }

    if (provinceInput instanceof HTMLInputElement && provincesUrl) {
      if (/^[A-Za-z]{2}$/.test(provinceInput.value.trim()) && provinceInput.dataset.geoPicked !== '1') {
        resolveGeoQuery(provincesUrl, { q: provinceInput.value.trim() }).then((data) => {
          if (data?.action === 'apply' && data.item?.name) {
            provinceInput.value = data.item.name;
            provinceInput.dataset.geoPicked = '1';
            clearGeoFieldError(provinceInput);
          }
        }).catch(() => {});
      }
      if (provinceInput.dataset.suggestBound !== '1') {
        provinceInput.dataset.suggestBound = '1';
        const provinceList = provinceInput.closest('.suggest-wrap, .suggest-field, label, .field-block')?.querySelector('[data-province-suggest]')
          || scope.querySelector('[data-province-suggest]');
        bindSuggest({
          input: provinceInput,
          list: provinceList,
          fetchItems: async (q) => {
            const res = await fetch(`${provincesUrl}?q=${encodeURIComponent(q)}`);
            const data = await res.json();
            return (data.items || []).map((item) => ({
              label: item.label,
              apply: () => {
                const prev = provinceInput.value.trim();
                const next = item.name || item.label;
                provinceInput.value = next;
                provinceInput.dataset.geoPicked = '1';
                clearGeoFieldError(provinceInput);
                // Province change invalidates CAP/city unless they already match.
                if (prev && next && prev.toLowerCase() !== String(next).toLowerCase()) {
                  if (postalInput instanceof HTMLInputElement) {
                    postalInput.value = '';
                    postalInput.dataset.geoPicked = '';
                  }
                  if (cityInput instanceof HTMLInputElement) {
                    cityInput.value = '';
                    cityInput.dataset.geoPicked = '';
                  }
                }
                form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
              },
            }));
          },
          resolve: {
            minChars: 2,
            run: async (raw) => {
              const data = await resolveGeoQuery(provincesUrl, { q: raw });
              await handleGeoResolveResult(data, provinceInput, (item) => {
                const prev = provinceInput.value.trim();
                const next = item.name || item.label || raw;
                provinceInput.value = next;
                if (prev && next && prev.toLowerCase() !== String(next).toLowerCase()) {
                  if (postalInput instanceof HTMLInputElement) {
                    postalInput.value = '';
                    postalInput.dataset.geoPicked = '';
                  }
                  if (cityInput instanceof HTMLInputElement) {
                    cityInput.value = '';
                    cityInput.dataset.geoPicked = '';
                  }
                }
              }, confirmProvinceTpl, { notFoundTemplate: provinceNotFoundTpl });
              form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
            },
          },
        });
      }
      if (provinceInput.dataset.coherenceBound !== '1') {
        provinceInput.dataset.coherenceBound = '1';
        provinceInput.addEventListener('input', () => refreshGeoScopeValidity(scope));
        provinceInput.addEventListener('change', () => refreshGeoScopeValidity(scope));
        provinceInput.addEventListener('blur', () => refreshGeoScopeValidity(scope));
      }
    }

    if (cityInput && cityInput.dataset.suggestBound !== '1') {
      cityInput.dataset.suggestBound = '1';
      const cityList = cityInput.closest('.suggest-wrap, .suggest-field, label, .field-block')?.querySelector('[data-city-suggest]')
        || scope.querySelector('[data-city-suggest]');
      bindSuggest({
        input: cityInput,
        list: cityList,
        fetchItems: async (q) => {
          const res = await fetch(`${citiesUrl}?q=${encodeURIComponent(q)}`);
          const data = await res.json();
          return (data.items || []).map((item) => ({
            label: item.label,
            apply: () => {
              cityInput.value = item.city;
              cityInput.dataset.geoPicked = '1';
              clearGeoFieldError(cityInput);
              if (postalInput instanceof HTMLInputElement) {
                postalInput.setCustomValidity('');
              }
              fillGeoCapFromCityItem(scope, item);
              applyProvince(item);
              addressInput?.focus();
              form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
            },
          }));
        },
        onPick: () => {
          markCityPicked();
          if (addressInput) {
            addressInput.dispatchEvent(new Event('input', { bubbles: true }));
          }
          refreshGeoScopeValidity(scope);
          form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        },
        resolve: {
          minChars: 2,
          run: async (raw) => {
            const data = await resolveGeoQuery(citiesUrl, { q: raw });
            await handleGeoResolveResult(data, cityInput, (item) => {
              cityInput.value = item.city || item.label || raw;
              fillGeoCapFromCityItem(scope, item);
              applyProvince(item);
              if (addressInput) {
                addressInput.dispatchEvent(new Event('input', { bubbles: true }));
              }
            }, confirmCityTpl, { notFoundTemplate: cityNotFoundTpl });
            refreshGeoScopeValidity(scope);
            form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
          },
        },
      });
      const clearStaleCapCityError = () => {
        if (postalInput instanceof HTMLInputElement) {
          postalInput.setCustomValidity('');
        }
        // City changed: previous expected CAP may belong to another municipality.
        delete scope.dataset.geoExpectedCap;
      };
      cityInput.addEventListener('input', clearStaleCapCityError);
      cityInput.addEventListener('change', () => {
        clearStaleCapCityError();
        if (addressInput?.dataset.suggestBound === '1') {
          addressInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        refreshGeoScopeValidity(scope);
      });
    }

    if (postalInput instanceof HTMLInputElement && postalInput.dataset.capClearBound !== '1') {
      postalInput.dataset.capClearBound = '1';
      postalInput.addEventListener('input', () => {
        postalInput.setCustomValidity('');
      });
    }

    if (addressInput && addressInput.dataset.suggestBound !== '1') {
      addressInput.dataset.suggestBound = '1';
      const addressList = addressInput.closest('.suggest-wrap, .suggest-field, label, .field-block')?.querySelector('[data-address-suggest]')
        || scope.querySelector('[data-address-suggest]');
      const pairedCity = cityInput || form.querySelector?.('[data-city-input]') || null;
      const cityFirstMsg = document.body?.dataset?.msgCityFirst
        || 'Seleziona prima la città';
      bindSuggest({
        input: addressInput,
        list: addressList,
        minChars: 2,
        debounceMs: 280,
        liveFeedback: true,
        loadingLabel: () => {
          const city = pairedCity?.value?.trim() || '';
          const tpl = document.body?.dataset?.msgGeoAddressSearching || 'Cerco vie a :city…';
          return tpl.replaceAll(':city', city || '…');
        },
        emptyLabel: (q) => {
          const tpl = document.body?.dataset?.msgGeoAddressNone
            || 'Nessuna via trovata per «:query».';
          return tpl.replaceAll(':query', q);
        },
        fetchItems: async (q) => {
          const city = pairedCity?.value?.trim() || '';
          if (!city) {
            return [{ label: cityFirstMsg, apply: () => pairedCity?.focus(), disabled: true }];
          }
          const house = houseNumberInput instanceof HTMLInputElement ? houseNumberInput.value.trim() : '';
          const qs = new URLSearchParams({ q, city });
          if (house) qs.set('house_number', house);
          const res = await fetch(`${addressesUrl}?${qs.toString()}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          });
          if (!res.ok) return [];
          const data = await res.json().catch(() => ({}));
          const seen = new Set();
          return (data.items || []).flatMap((item) => {
            const key = [
              String(item.address || '').trim().toLowerCase(),
              String(item.house_number || '').trim().toLowerCase(),
              String(item.city || city).trim().toLowerCase(),
              String(item.postal_code || '').trim().toLowerCase(),
            ].join('|');
            if (seen.has(key)) return [];
            seen.add(key);
            return [{
              label: item.label,
              apply: () => {
                addressInput.value = item.address || item.label;
                addressInput.dataset.geoPicked = '1';
                clearGeoFieldError(addressInput);
                if (houseNumberInput && item.house_number) {
                  houseNumberInput.value = item.house_number;
                }
                if (postalInput && item.postal_code) postalInput.value = item.postal_code;
                if (houseNumberInput && !item.house_number) {
                  houseNumberInput.focus();
                }
              },
            }];
          });
        },
        onPick: () => {
          markAddressPicked();
          refreshGeoScopeValidity(scope);
          form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        },
        resolve: {
          minChars: 2,
          skipIf: () => !(pairedCity?.value?.trim() || ''),
          run: async (raw) => {
            const city = pairedCity?.value?.trim() || '';
            if (!city) return;
            const data = await resolveGeoQuery(addressesUrl, {
              q: raw,
              city,
              house_number: houseNumberInput?.value?.trim() || '',
            });
            await handleGeoResolveResult(data, addressInput, (item) => {
              addressInput.value = item.address || item.label || raw;
              if (houseNumberInput && item.house_number) {
                houseNumberInput.value = item.house_number;
              }
              if (postalInput && item.postal_code) {
                postalInput.value = item.postal_code;
              }
            }, confirmAddressTpl, { notFoundTemplate: addressNotFoundTpl });
            refreshGeoScopeValidity(scope);
            form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
          },
        },
      });
    }

    refreshGeoScopeValidity(scope);
  });
}

function bindSuggest({
  input,
  list,
  fetchItems,
  minChars = 2,
  debounceMs = 220,
  onPick,
  resolve = null,
  liveFeedback = false,
  loadingLabel = null,
  emptyLabel = null,
  onEmpty = null,
}) {
  if (!input || !list) return;
  let active = -1;
  let items = [];
  let pickedFromList = false;
  let fetchSeq = 0;
  const field = input.closest('.suggest-field');
  const wrap = input.closest('.suggest-wrap');
  input.dataset.geoPicked = input.dataset.geoPicked || '0';
  // Pre-wrap before typing so the first suggest fetch does not reparent the focused input.
  ensureSetupValidityWrap(input);

  let spinner = wrap?.querySelector('.suggest-spinner');
  if (!spinner && wrap) {
    spinner = document.createElement('span');
    spinner.className = 'suggest-spinner';
    spinner.setAttribute('aria-hidden', 'true');
    wrap.appendChild(spinner);
  }

  const setLoading = (on) => {
    wrap?.classList.toggle('is-loading', !!on);
    if (on) {
      setSetupFieldValidating(input, true);
      return;
    }
    // Blur resolve still in flight: keep the spinner.
    if (input.dataset.geoResolveBusy === '1') return;
    setSetupFieldValidating(input, false);
    if (document.activeElement === input) {
      paintSetupValidity(input, '');
    } else {
      input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    }
  };

  const positionList = () => {
    if (list.hidden) return;
    const rect = input.getBoundingClientRect();
    const maxH = Math.min(280, Math.max(140, window.innerHeight - rect.bottom - 12));
    list.style.position = 'fixed';
    list.style.left = `${Math.max(8, rect.left)}px`;
    list.style.width = `${Math.max(180, rect.width)}px`;
    list.style.top = `${rect.bottom + 4}px`;
    list.style.right = 'auto';
    list.style.maxHeight = `${maxH}px`;
    list.style.zIndex = '5000';
  };

  const hide = () => {
    list.hidden = true;
    list.innerHTML = '';
    active = -1;
    items = [];
    field?.classList.remove('is-open');
    setLoading(false);
    list.style.position = '';
    list.style.left = '';
    list.style.width = '';
    list.style.top = '';
    list.style.right = '';
    list.style.maxHeight = '';
    list.style.zIndex = '';
  };

  const showStatusRow = (text, kind = 'loading') => {
    list.innerHTML = '';
    const row = document.createElement('div');
    row.className = `suggest-status is-${kind}`;
    row.textContent = text;
    list.appendChild(row);
    list.hidden = false;
    field?.classList.add('is-open');
    positionList();
  };

  const render = () => {
    list.innerHTML = '';
    items.forEach((item, idx) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.textContent = item.label;
      if (item.disabled) {
        btn.disabled = true;
        btn.classList.add('is-disabled');
      }
      if (idx === active) btn.classList.add('active');
      btn.addEventListener('mousedown', (e) => {
        e.preventDefault();
        if (item.disabled || typeof item.apply !== 'function') return;
        item.apply();
        pickedFromList = true;
        input.dataset.geoPicked = '1';
        delete input.dataset.geoForced;
        clearGeoCityError(input);
        if (input.matches('[data-address-input]')) hideGeoAddressForcePanel(input);
        hide();
        onPick?.();
      });
      list.appendChild(btn);
    });
    list.hidden = items.length === 0;
    field?.classList.toggle('is-open', !list.hidden);
    if (!list.hidden) positionList();
  };

  const run = debounce(async () => {
    const q = input.value.trim();
    if (q.length < minChars) {
      hide();
      return;
    }
    const seq = ++fetchSeq;
    setLoading(true);
    if (liveFeedback) {
      const label = typeof loadingLabel === 'function'
        ? loadingLabel(q)
        : (loadingLabel || '…');
      showStatusRow(label, 'loading');
    }
    try {
      const next = await fetchItems(q);
      if (seq !== fetchSeq) return;
      items = Array.isArray(next) ? next : [];
      active = -1;
      if (items.length === 0 && liveFeedback) {
        const label = typeof emptyLabel === 'function'
          ? emptyLabel(q)
          : (emptyLabel || '');
        if (label) showStatusRow(label, 'empty');
        else hide();
        onEmpty?.(q);
      } else {
        render();
      }
    } catch (err) {
      if (seq === fetchSeq) hide();
    } finally {
      if (seq === fetchSeq) setLoading(false);
    }
  }, debounceMs);

  const onReposition = () => {
    if (!list.hidden) positionList();
  };
  window.addEventListener('resize', onReposition);
  window.addEventListener('scroll', onReposition, true);

  input.addEventListener('input', () => {
    pickedFromList = false;
    input.dataset.geoPicked = '0';
    delete input.dataset.geoForced;
    input.classList.remove('is-geo-forced');
    clearGeoFieldError(input);
    if (input.matches('[data-address-input]')) hideGeoAddressForcePanel(input);
    input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    const q = input.value.trim();
    if (q.length >= minChars) {
      // Immediate visual feedback before the debounced fetch returns.
      setLoading(true);
      if (liveFeedback) {
        const label = typeof loadingLabel === 'function'
          ? loadingLabel(q)
          : (loadingLabel || '…');
        showStatusRow(label, 'loading');
      }
    } else {
      hide();
    }
    run();
  });
  input.addEventListener('keydown', (e) => {
    if (list.hidden) return;
    const buttons = [...list.querySelectorAll('button:not(:disabled)')];
    if (e.key === 'ArrowDown') {
      e.preventDefault();
      active = Math.min(active + 1, Math.max(0, items.filter((it) => !it.disabled).length - 1));
      render();
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      active = Math.max(active - 1, 0);
      render();
    } else if (e.key === 'Enter' && active >= 0 && items[active] && !items[active].disabled) {
      e.preventDefault();
      items[active].apply();
      pickedFromList = true;
      input.dataset.geoPicked = '1';
      delete input.dataset.geoForced;
      clearGeoCityError(input);
      if (input.matches('[data-address-input]')) hideGeoAddressForcePanel(input);
      hide();
      onPick?.();
    } else if (e.key === 'Escape') {
      hide();
    }
  });
  input.addEventListener('blur', () => {
    setTimeout(async () => {
      hide();
      if (pickedFromList || input.dataset.geoPicked === '1' || input.dataset.geoForced === '1' || !resolve) return;
      const raw = input.value.trim();
      const resolveMin = resolve.minChars ?? minChars;
      if (raw.length < resolveMin) return;
      if (typeof resolve.skipIf === 'function' && resolve.skipIf(raw)) return;
      input.dataset.geoResolveBusy = '1';
      setSetupFieldValidating(input, true);
      try {
        await resolve.run(raw);
      } catch (err) {
        /* ignore resolve errors on blur */
      } finally {
        delete input.dataset.geoResolveBusy;
        setSetupFieldValidating(input, false);
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
      }
    }, 180);
  });
}

function initFiscalCodeAuto(form) {
  const cfInput = form.querySelector('[data-fiscal-code]');
  const button = form.querySelector('[data-cf-generate]');
  if (!cfInput) return;

  const fields = () => ({
    first_name: form.querySelector('[data-first-name]')?.value || '',
    last_name: form.querySelector('[data-last-name]')?.value || '',
    birth_date: form.querySelector('[data-birth-date]')?.value || '',
    gender: form.querySelector('[data-gender-input]')?.value || '',
    birth_place: form.querySelector('[data-birth-place-input]')?.value || '',
  });

  const isCfFormatOk = (raw) => /^[A-Z0-9]{16}$/.test(String(raw || '').trim());

  const paintCf = (state, message = '') => {
    if (state === 'ok') {
      cfInput.setCustomValidity('');
      cfInput.classList.add('input-valid');
      cfInput.classList.remove('input-invalid');
    } else if (state === 'err') {
      cfInput.setCustomValidity(String(message || ' ').trim() || ' ');
      cfInput.classList.remove('input-valid');
      cfInput.classList.add('input-invalid');
    } else {
      cfInput.setCustomValidity('');
      cfInput.classList.remove('input-valid', 'input-invalid');
    }
    paintSetupValidity(cfInput, state, message);
  };

  const syncManualValidity = () => {
    const value = cfInput.value.trim();
    if (value === '') {
      paintCf('');
      return;
    }
    if (isCfFormatOk(value)) {
      paintCf('ok');
      return;
    }
    paintCf('err');
  };

  const generate = async (force = false) => {
    const payload = fields();
    if (!payload.first_name || !payload.last_name || !payload.birth_date || !payload.gender || !payload.birth_place) {
      if (force) paintCf('err', cfInput.dataset.incomplete || '');
      return;
    }
    if (payload.gender === 'X') {
      if (force) paintCf('err', cfInput.dataset.genderOther || '');
      return;
    }
    if (!force && cfInput.dataset.manual === '1' && cfInput.value.trim() !== '') {
      syncManualValidity();
      return;
    }
    paintCf('pending');
    try {
      const body = new URLSearchParams(payload);
      body.set('_token', form.dataset.csrf || '');
      const res = await fetch(form.dataset.cfUrl, {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
          'X-CSRF-Token': form.dataset.csrf || '',
        },
        body,
      });
      const data = await res.json();
      if (data.ok && data.fiscal_code) {
        cfInput.value = data.fiscal_code;
        cfInput.dataset.manual = '0';
        paintCf('ok');
      } else if (force) {
        paintCf('err', data.error || cfInput.dataset.incomplete || '');
      } else {
        paintCf('');
      }
    } catch (err) {
      if (force) paintCf('err');
      else paintCf('');
    }
  };

  ['data-first-name', 'data-last-name', 'data-birth-date', 'data-gender-input', 'data-birth-place-input']
    .forEach((sel) => {
      form.querySelector(`[${sel}]`)?.addEventListener('change', () => generate(false));
      form.querySelector(`[${sel}]`)?.addEventListener('blur', () => generate(false));
    });
  form.addEventListener('cf:refresh', () => generate(false));
  button?.addEventListener('click', () => generate(true));
  cfInput.addEventListener('input', () => {
    cfInput.dataset.manual = '1';
    cfInput.value = cfInput.value.toUpperCase();
    syncManualValidity();
  });
  cfInput.addEventListener('blur', syncManualValidity);
  if (cfInput.value.trim() !== '') {
    syncManualValidity();
  }
}

function initOrgHideVacant() {
  const toggle = document.querySelector('[data-org-hide-vacant]');
  const chart = document.querySelector('[data-org-chart]');
  if (!toggle || !chart) {
    return;
  }
  const apply = () => {
    chart.classList.toggle('hide-vacant', !!toggle.checked);
  };
  toggle.addEventListener('change', apply);
  apply();
}

function initSidebarDeadlines() {
  const box = document.querySelector('[data-sidebar-deadlines]');
  if (!box) {
    return;
  }

  const list = box.querySelector('[data-sidebar-deadlines-list]');
  const more = box.querySelector('[data-sidebar-deadlines-more]');
  const items = Array.from(box.querySelectorAll('[data-sidebar-deadline-item]'));
  if (!list || items.length === 0) {
    return;
  }

  const moreTemplate = box.getAttribute('data-more-template') || '+:count';
  let current = 0;
  const show = (index) => {
    items.forEach((item, i) => {
      item.hidden = i !== index;
      item.classList.toggle('is-active', i === index);
    });
  };

  show(current);
  if (more && items.length > 1) {
    more.hidden = false;
    more.textContent = moreTemplate.replace(':count', String(items.length - 1));
    more.addEventListener('click', (event) => {
      event.preventDefault();
      const expanded = box.classList.toggle('is-expanded');
      if (expanded) {
        items.forEach((item) => {
          item.hidden = false;
          item.classList.add('is-active');
        });
        more.textContent = more.getAttribute('data-collapse-label') || '−';
      } else {
        show(current);
        more.textContent = moreTemplate.replace(':count', String(items.length - 1));
      }
    });
  }
  if (items.length > 1 && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    window.setInterval(() => {
      if (box.classList.contains('is-expanded')) {
        return;
      }
      const active = items[current];
      active.classList.add('is-fading');
      window.setTimeout(() => {
        if (box.classList.contains('is-expanded')) {
          active.classList.remove('is-fading');
          return;
        }
        current = (current + 1) % items.length;
        show(current);
        active.classList.remove('is-fading');
      }, 220);
    }, 5000);
  }
}

function initMobileNav() {
  const shell = document.querySelector('[data-app-shell]');
  if (!shell) {
    return;
  }

  const openBtn = shell.querySelector('[data-sidebar-open]');
  const closeTargets = shell.querySelectorAll('[data-sidebar-close]');
  const navLinks = shell.querySelectorAll('.nav a');

  const setOpen = (open) => {
    shell.classList.toggle('is-nav-open', open);
    document.body.classList.toggle('nav-open', open);
    if (openBtn) {
      openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
  };

  openBtn?.addEventListener('click', () => setOpen(true));
  closeTargets.forEach((el) => {
    el.addEventListener('click', () => setOpen(false));
  });
  navLinks.forEach((link) => {
    link.addEventListener('click', () => setOpen(false));
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      setOpen(false);
    }
  });

  window.addEventListener('resize', () => {
    if (window.matchMedia('(min-width: 961px)').matches) {
      setOpen(false);
    }
  });
}

function initSidebarRail() {
  const shell = document.querySelector('[data-app-shell]');
  const toggle = shell?.querySelector('[data-sidebar-rail-toggle]');
  if (!shell || !toggle) {
    return;
  }
  const storageKey = 'socly_sidebar_rail';
  const desktop = window.matchMedia('(min-width: 961px)');
  const labelCollapse = toggle.getAttribute('data-label-collapse') || '';
  const labelExpand = toggle.getAttribute('data-label-expand') || '';

  const readStored = () => {
    try {
      return window.localStorage.getItem(storageKey) === '1';
    } catch (err) {
      return false;
    }
  };

  let rail = readStored();

  const paint = () => {
    const active = rail && desktop.matches;
    shell.classList.toggle('is-sidebar-rail', active);
    toggle.setAttribute('aria-expanded', active ? 'false' : 'true');
    toggle.setAttribute('aria-label', active ? labelExpand : labelCollapse);
    if (active && labelExpand !== '') {
      toggle.title = labelExpand;
    } else if (labelCollapse !== '') {
      toggle.title = labelCollapse;
    }
  };

  toggle.addEventListener('click', () => {
    rail = !shell.classList.contains('is-sidebar-rail');
    try {
      window.localStorage.setItem(storageKey, rail ? '1' : '0');
    } catch (err) {
      // Private mode / storage disabled: the rail still works for this page.
    }
    paint();
  });

  // Below 961px the sidebar is a drawer: never keep it as a rail.
  if (typeof desktop.addEventListener === 'function') {
    desktop.addEventListener('change', paint);
  } else if (typeof desktop.addListener === 'function') {
    desktop.addListener(paint);
  }

  paint();
}

function initTopbarScroll() {
  /* Topbar is mobile-only; desktop gear was removed in favour of sidebar Settings. */
}

function dismissFlashAlert(alertEl) {
  if (!alertEl || alertEl.hidden) {
    return;
  }
  alertEl.classList.add('is-leaving');
  window.setTimeout(() => {
    alertEl.remove();
  }, 280);
}

function initFlashDismiss() {
  document.querySelectorAll('[data-flash-success], [data-flash-error]').forEach((alertEl) => {
    // After a save we redirect to a section anchor (e.g. /settings#general): the
    // browser jumps past the banner, so keep it pinned while the user scrolls.
    if (window.location.hash !== '') {
      alertEl.classList.add('alert--pinned');
    }
    const dismissBtn = alertEl.querySelector('.alert-dismiss');
    dismissBtn?.addEventListener('click', () => dismissFlashAlert(alertEl));
    const ms = Number.parseInt(String(alertEl.getAttribute('data-auto-dismiss-ms') || ''), 10);
    if (Number.isFinite(ms) && ms > 0) {
      window.setTimeout(() => dismissFlashAlert(alertEl), ms);
    }
  });
}

/**
 * Add-ons page: “Controlla aggiornamenti” and “Installa tutto” post through fetch and the
 * server answers JSON with the re-rendered panels. The page never reloads; the outcome is
 * written under the buttons and the sidebar badge is refreshed.
 */
function initAddonPanels() {
  const statusElement = () => document.querySelector('[data-addons-status]');
  const setStatus = (text, level) => {
    const element = statusElement();
    if (!element) return;
    element.textContent = text;
    element.hidden = text === '';
    element.classList.remove('is-ok', 'is-err', 'is-busy');
    if (text !== '') {
      element.classList.add(level === 'error' ? 'is-err' : level === 'busy' ? 'is-busy' : 'is-ok');
    }
  };
  const syncBadge = (updates) => {
    const link = document.querySelector('[data-addons-badge]');
    if (!link) return;
    const count = Number(updates && updates.count ? updates.count : 0);
    if (count <= 0) {
      link.hidden = true;
      return;
    }
    link.hidden = false;
    const template = link.getAttribute('data-addons-badge') || '';
    const pill = link.querySelector('.sidebar-update-pill');
    if (pill) pill.textContent = template.replace(':count', String(count));
    const list = link.querySelector('.sidebar-update-list');
    const items = updates && Array.isArray(updates.items) ? updates.items : [];
    if (list) {
      list.textContent = items
        .map((item) => `${item.name || item.id} ${item.from} → ${item.to}`)
        .join(' · ');
    }
  };

  document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-addons-json]')) return;
    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = true;
    setStatus(String(form.dataset.busy || ''), 'busy');
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        credentials: 'same-origin',
      });
      const data = await response.json().catch(() => null);
      if (!response.ok || !data) {
        setStatus(String(form.dataset.error || ''), 'error');
        return;
      }
      const container = document.querySelector('[data-addons-panels]');
      if (container && typeof data.html === 'string') {
        container.innerHTML = data.html;
      }
      setStatus(String(data.message || ''), String(data.level || 'ok'));
      syncBadge(data.updates);
    } catch (error) {
      setStatus(String(form.dataset.error || ''), 'error');
    } finally {
      if (button) button.disabled = false;
    }
  });
}

function initSidebarUpdate() {
  document.querySelectorAll('[data-sidebar-update]').forEach((block) => {
    const remote = String(block.getAttribute('data-update-remote') || '').trim();
    if (remote === '') {
      return;
    }
    const storageKey = `socly_update_dismiss_${remote}`;
    try {
      if (window.localStorage.getItem(storageKey) === '1') {
        block.hidden = true;
        return;
      }
    } catch {
      /* ignore */
    }

    const dismissBtn = block.querySelector('[data-sidebar-update-dismiss]');
    dismissBtn?.addEventListener('click', (event) => {
      event.preventDefault();
      event.stopPropagation();
      block.hidden = true;
      try {
        window.localStorage.setItem(storageKey, '1');
      } catch {
        /* ignore */
      }
    });
  });
}

function initDeadlineFilters(root = document) {
  // Deadlines filters (search + category + status) apply live, like the members list.
  root.querySelectorAll('[data-deadlines-filter]').forEach((form) => {
    if (form instanceof HTMLFormElement) {
      initLiveFilterForm(form);
    }
  });
}

/**
 * Generic opt-in for list filters: any GET form with data-live-filter applies on change
 * (selects/checkboxes immediately, text inputs after the shared debounce), exactly like the
 * members archive and the treasury ledger.
 */
function initLiveFilters(root = document) {
  root.querySelectorAll('[data-live-filter]').forEach((form) => {
    if (form instanceof HTMLFormElement) {
      initLiveFilterForm(form);
    }
  });
}

function initDocumentFilters(root = document) {
  // Document archive: search, category, status and "expiring" filter live.
  root.querySelectorAll('[data-documents-filter]').forEach((form) => {
    if (form instanceof HTMLFormElement) {
      initLiveFilterForm(form);
    }
  });
}

function initDeadlineTemplates(root = document) {
  // Typical ETS deadlines: one click pre-fills the creation form.
  root.querySelectorAll('[data-deadline-templates]').forEach((box) => {
    const form = box.closest('form');
    if (!(form instanceof HTMLFormElement)) return;
    box.querySelectorAll('[data-deadline-template]').forEach((btn) => {
      if (!(btn instanceof HTMLElement)) return;
      btn.addEventListener('click', () => {
        let data = {};
        try {
          data = JSON.parse(btn.getAttribute('data-deadline-template') || '{}');
        } catch (error) {
          data = {};
        }
        const setValue = (name, value) => {
          const el = form.querySelector('[name="' + name + '"]');
          if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
            el.value = String(value);
          }
        };
        if (data.title) setValue('title', data.title);
        if (data.category) setValue('category', data.category);
        if (data.due_date) setValue('due_date', data.due_date);
        if (data.recurrence) setValue('recurrence', data.recurrence);
        if (data.assignee_role) setValue('assignee_role', data.assignee_role);
        if (data.notes) setValue('notes', data.notes);
        if (Array.isArray(data.notify)) {
          form.querySelectorAll('input[name="notify_days[]"]').forEach((cb) => {
            if (cb instanceof HTMLInputElement) {
              cb.checked = data.notify.map(String).includes(cb.value);
            }
          });
        }
        // The category may require the "new category" field - keep it aligned.
        form.querySelector('[data-deadline-category]')?.dispatchEvent(new Event('change', { bubbles: true }));
        const title = form.querySelector('[name="title"]');
        if (title instanceof HTMLElement) title.focus();
      });
    });
  });
}

function initDeadlineCategory(root = document) {
  root.querySelectorAll('[data-deadline-form]').forEach((form) => {
    const categorySelect = form.querySelector('[data-deadline-category]');
    const newCategoryWrap = form.querySelector('[data-deadline-new-category]');
    const newCategoryInput = form.querySelector('[data-deadline-new-category-input]');
    if (!categorySelect) {
      return;
    }
    const sync = () => {
      const isNew = categorySelect.value === '__new__';
      categorySelect.hidden = isNew;
      if (categorySelect.previousElementSibling?.tagName === 'LABEL') {
        categorySelect.previousElementSibling.hidden = isNew;
      }
      if (newCategoryWrap) {
        newCategoryWrap.hidden = !isNew;
      }
      if (newCategoryInput) {
        newCategoryInput.required = !!isNew;
        if (!isNew) {
          newCategoryInput.value = '';
        }
      }
      if (isNew) {
        newCategoryInput?.classList.remove('category-attention');
        requestAnimationFrame(() => {
          newCategoryInput?.classList.add('category-attention');
          newCategoryInput?.focus();
        });
      }
    };
    categorySelect.addEventListener('change', sync);
    sync();

    const memberToggle = form.querySelector('[data-deadline-member-toggle]');
    const memberFields = form.querySelector('[data-deadline-member-fields]');
    const memberSelect = form.querySelector('[data-deadline-member-select]');
    const syncMember = () => {
      const involved = !!memberToggle?.checked;
      if (memberFields) memberFields.hidden = !involved;
      if (memberSelect) {
        memberSelect.disabled = !involved;
        if (!involved) memberSelect.value = '';
      }
    };
    memberToggle?.addEventListener('change', syncMember);
    syncMember();

    form.addEventListener('submit', async (event) => {
      const template = form.getAttribute('data-confirm-template') || '';
      if (!template) {
        return;
      }
      if (form.dataset.confirmed === '1') {
        return;
      }
      event.preventDefault();
      const title = form.querySelector('[name="title"]')?.value?.trim() || '—';
      const dueRaw = form.querySelector('[name="due_date"]')?.value || '';
      let due = dueRaw || '—';
      if (/^\d{4}-\d{2}-\d{2}$/.test(dueRaw)) {
        const [y, m, d] = dueRaw.split('-');
        due = `${d}/${m}/${y}`;
      }
      const category = categorySelect.value === '__new__'
        ? (newCategoryInput?.value?.trim() || '—')
        : (categorySelect.options[categorySelect.selectedIndex]?.text || '—');
      const summary = template
        .replaceAll(':title', title)
        .replaceAll(':date', due)
        .replaceAll(':category', category);
      if (!(await appConfirm(summary))) {
        return;
      }
      form.dataset.confirmed = '1';
      form.requestSubmit();
    });
  });
}

function formatFileSize(bytes) {
  if (!Number.isFinite(bytes) || bytes <= 0) {
    return '';
  }
  if (bytes < 1024) {
    return `${bytes} B`;
  }
  if (bytes < 1024 * 1024) {
    return `${Math.round(bytes / 1024)} KB`;
  }
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function initTreasuryFileField(form) {
  const field = form.querySelector('[data-treasury-doc-field]');
  const input = form.querySelector('[data-treasury-doc-input]');
  if (!field || !input) {
    return;
  }

  const nameEl = form.querySelector('[data-treasury-doc-name]');
  const statusEl = form.querySelector('[data-treasury-doc-status]');
  const preview = form.querySelector('[data-treasury-doc-preview]');
  const pickLabel = form.querySelector('[data-treasury-doc-pick-label]');
  const detachBtn = form.querySelector('[data-treasury-doc-detach]');
  const detachInput = form.querySelector('[data-treasury-doc-detach-input]');
  const msgLoaded = form.dataset.msgDocLoaded || 'Documento caricato (:size)';
  const msgIdle = form.dataset.msgDocIdle || '';
  const msgChange = form.dataset.msgDocChange || '';
  const msgPreview = form.dataset.msgDocPreview || '';
  const chooseLabel = pickLabel?.textContent?.trim() || '';

  let objectUrl = '';

  const clearObjectUrl = () => {
    if (objectUrl) {
      URL.revokeObjectURL(objectUrl);
      objectUrl = '';
    }
  };

  const setPreview = (url, isImage = false, label = '') => {
    if (!preview) {
      return;
    }
    if (!url) {
      preview.hidden = true;
      preview.innerHTML = '';
      preview.classList.remove('is-image');
      return;
    }
    preview.hidden = false;
    preview.classList.toggle('is-image', isImage);
    // A small thumbnail, not a live preview: the click opens the shared document popup, where a
    // picture zooms and a PDF is read by the browser viewer.
    preview.innerHTML = '';
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'doc-file-thumb' + (isImage ? ' is-image' : ' is-pdf');
    trigger.setAttribute('data-doc-preview-url', url);
    trigger.setAttribute('data-doc-preview-kind', isImage ? 'image' : 'pdf');
    if (label !== '') {
      trigger.setAttribute('data-doc-preview-title', label);
    }
    if (msgPreview !== '') {
      trigger.setAttribute('title', msgPreview);
      trigger.setAttribute('aria-label', msgPreview);
    }
    if (isImage) {
      const thumb = document.createElement('img');
      thumb.src = url;
      thumb.alt = '';
      thumb.loading = 'lazy';
      trigger.appendChild(thumb);
    } else {
      const badge = document.createElement('span');
      badge.className = 'doc-file-thumb-badge';
      badge.textContent = 'PDF';
      trigger.appendChild(badge);
    }
    preview.appendChild(trigger);
  };

  const setUploaded = (name, size, previewUrl, isImage = false) => {
    field.classList.add('is-uploaded');
    field.classList.remove('is-error');
    if (nameEl) {
      nameEl.textContent = name;
      nameEl.hidden = name === '';
    }
    if (statusEl) {
      const sizeLabel = formatFileSize(size);
      statusEl.textContent = sizeLabel !== ''
        ? msgLoaded.replace(':size', sizeLabel)
        : msgLoaded.replace(/\s*\(:size\)/, '').replace(':size', '');
    }
    if (pickLabel && msgChange) {
      pickLabel.textContent = msgChange;
    }
    if (detachInput) {
      detachInput.value = '';
    }
    setPreview(previewUrl, isImage, name);
  };

  const setIdle = () => {
    field.classList.remove('is-uploaded', 'is-error');
    if (nameEl) {
      nameEl.textContent = '';
      nameEl.hidden = true;
    }
    if (statusEl && msgIdle) {
      statusEl.textContent = msgIdle;
    }
    if (pickLabel) {
      pickLabel.textContent = chooseLabel;
    }
    clearObjectUrl();
    setPreview('');
    input.value = '';
  };

  input.addEventListener('change', () => {
    const file = input.files?.[0];
    if (!file) {
      return;
    }
    clearObjectUrl();
    objectUrl = URL.createObjectURL(file);
    setUploaded(file.name, file.size, objectUrl, (file.type || '').startsWith('image/'));
  });

  detachBtn?.addEventListener('click', () => {
    if (detachInput) {
      detachInput.value = '1';
    }
    setIdle();
    field.classList.remove('is-uploaded');
  });
}

function formatTreasuryConfirmMessage(form, template) {
  const directionInput = form.querySelector('[data-treasury-direction]:checked')
    || form.querySelector('[data-treasury-direction]');
  const categorySelect = form.querySelector('[data-treasury-category]');
  const newCategoryInput = form.querySelector('[data-treasury-new-category-input]');
  const amountRaw = String(form.querySelector('[name="amount"]')?.value || '').trim();
  const dateRaw = String(form.querySelector('[name="movement_date"]')?.value || '').trim();

  const directionValue = directionInput?.value || 'income';
  const directionLabel = directionInput?.closest('.tessera-choice-card')?.querySelector('.tessera-choice-card-title')?.textContent?.trim()
    || (directionValue === 'expense' ? 'Uscita' : (directionValue === 'transfer' ? 'Giroconto' : 'Entrata'));
  let categoryLabel = '—';
  if (directionValue === 'transfer') {
    // A internal transfer is described by its two wallets, not by a category.
    const fromLabel = form.querySelector('[data-treasury-account]')?.selectedOptions?.[0]?.textContent?.trim() || '';
    const toLabel = form.querySelector('[data-treasury-transfer-account]')?.selectedOptions?.[0]?.textContent?.trim() || '';
    categoryLabel = fromLabel !== '' && toLabel !== '' ? `${fromLabel} → ${toLabel}` : (toLabel || fromLabel || '—');
  } else if (categorySelect?.value === '__new__') {
    categoryLabel = String(newCategoryInput?.value || '').trim() || '—';
  } else {
    categoryLabel = categorySelect?.selectedOptions?.[0]?.textContent?.trim() || '—';
  }

  let amountLabel = amountRaw;
  const amountNum = Number(amountRaw.replace(',', '.'));
  if (Number.isFinite(amountNum)) {
    amountLabel = amountNum.toLocaleString(document.documentElement.lang || 'it-IT', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
  }

  const currencySelect = form.querySelector('[name="amount_currency"]');
  const currencyCode = String(currencySelect?.value || form.dataset.baseCurrency || 'EUR').toUpperCase();
  const currencySymbols = { EUR: '€', USD: '$', GBP: '£', CHF: 'CHF' };
  const currencySym = currencySymbols[currencyCode] || currencyCode;
  const amountDisplay = `${currencySym} ${amountLabel}`;

  let dateLabel = dateRaw;
  if (/^\d{4}-\d{2}-\d{2}$/.test(dateRaw)) {
    const [y, m, d] = dateRaw.split('-');
    dateLabel = `${d}/${m}/${y}`;
  }

  const tpl = String(template || '').trim();
  if (!tpl) {
    return `Confermi l'inserimento di un movimento di tipo ${directionLabel} di ${amountDisplay} per ${categoryLabel} con valuta il ${dateLabel}?`;
  }

  return tpl
    .replace(':type', directionLabel)
    .replace(':kind', '')
    .replace(':amount', amountDisplay)
    .replace(':date', dateLabel)
    .replace(':category', categoryLabel);
}

function initOrgPersonForm(form) {
  const roleSelect = form.querySelector('[data-org-role-select]');
  const memberSelect = form.querySelector('[data-org-member-select]');
  const memberSearch = form.querySelector('[data-org-member-search]');
  const memberOptions = memberSelect instanceof HTMLSelectElement
    ? Array.from(memberSelect.options).map((option) => ({
        value: option.value,
        label: option.textContent || '',
      }))
    : [];
  const filterMemberOptions = () => {
    if (!(memberSelect instanceof HTMLSelectElement) || !(memberSearch instanceof HTMLInputElement)) {
      return;
    }
    const query = memberSearch.value.trim().toLowerCase();
    const selected = memberSelect.value;
    memberSelect.innerHTML = '';
    memberOptions.forEach((item) => {
      if (query !== '' && item.value !== selected && !item.label.toLowerCase().includes(query)) {
        return;
      }
      const option = document.createElement('option');
      option.value = item.value;
      option.textContent = item.label;
      option.selected = item.value === selected;
      memberSelect.add(option);
    });
  };
  memberSearch?.addEventListener('input', filterMemberOptions);
  memberSearch?.addEventListener('keydown', (event) => {
    if (event.key === 'Enter') {
      event.preventDefault();
      filterMemberOptions();
    }
  });
  const residenceWrap = form.querySelector('[data-org-residence-fields]');
  const replaceInput = form.querySelector('[data-org-replace-unique]');
  const profileUrlTemplate = form.dataset.orgMemberProfileUrl || '';
  const birthPlaceInput = form.querySelector('[data-birth-place-input]');

  /**
   * A person linked to a member stays fully editable: on save the server mirrors the
   * identity data on the member record. The hint only explains that link.
   */
  const setMemberLinkedHint = (linked) => {
    const copyFields = form.querySelector('[data-org-copy-fields]');
    copyFields?.classList.toggle('is-linked', linked);
    const hint = form.querySelector('[data-org-locked-hint]');
    if (hint instanceof HTMLElement) {
      hint.hidden = !linked;
    }
  };

  const applyMemberProfile = (profile) => {
    if (!profile || typeof profile !== 'object') {
      return;
    }
    const setValue = (name, value) => {
      const el = form.querySelector(`[name="${name}"]`);
      if (el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement) {
        el.value = value ?? '';
      }
    };
    setValue('first_name', profile.first_name || '');
    setValue('last_name', profile.last_name || '');
    setValue('fiscal_code', profile.fiscal_code || '');
    setValue('gender', profile.gender || '');
    setValue('birth_date', profile.birth_date || '');
    setValue('email', profile.email || '');
    setValue('phone', profile.phone || '');
    if (birthPlaceInput instanceof HTMLInputElement) {
      birthPlaceInput.value = profile.birth_place || '';
    }
    setValue('city', profile.city || '');
    setValue('postal_code', profile.postal_code || '');
    setValue('address', profile.address || '');
    setValue('house_number', profile.house_number || '');
  };

  const loadMemberProfile = async (memberId, applyProfile = true) => {
    if (!memberId || !profileUrlTemplate) {
      setMemberLinkedHint(false);
      return;
    }
    const params = new URLSearchParams();
    const roleKey = roleSelect?.value || '';
    if (roleKey) {
      params.set('role', roleKey);
    }
    const personId = form.dataset.orgPersonId || '';
    if (personId) {
      params.set('exclude_person_id', personId);
    }
    const query = params.toString();
    const url = profileUrlTemplate.replace('__ID__', encodeURIComponent(String(memberId)))
      + (query ? `?${query}` : '');
    try {
      const res = await fetch(url, { credentials: 'same-origin' });
      const data = await res.json();
      if (!data?.ok || !data.profile) {
        setMemberLinkedHint(false);
        return;
      }
      if (applyProfile) {
        applyMemberProfile(data.profile);
      }
      setMemberLinkedHint(true);
      if (Array.isArray(data.incompatible_roles) && data.incompatible_roles.length > 0) {
        const tpl = form.dataset.msgRoleIncompatible || '';
        const existing = data.incompatible_roles.map((item) => item.role_label || item.role_key).join(', ');
        const message = tpl.replace(':existing', existing || '—');
        if (message) {
          appConfirm(message, { alert: true, confirmLabel: 'OK' });
        }
      }
    } catch {
      setMemberLinkedHint(false);
    }
  };

  /** Empty value or the sentinel option = person not in the member archive (external). */
  const externalMemberValue = form.dataset.memberExternal || 'external';
  const isExternalMember = () => {
    const value = memberSelect?.value || '';
    return value === '' || value === externalMemberValue;
  };

  memberSelect?.addEventListener('change', () => {
    if (isExternalMember()) {
      setMemberLinkedHint(false);
      return;
    }
    // Picking another member prefills the identity fields from that member.
    loadMemberProfile(memberSelect.value, true);
  });

  roleSelect?.addEventListener('change', () => {
    if (memberSelect?.value && !isExternalMember()) {
      // Only refresh the compatibility warning: never overwrite what the user typed.
      loadMemberProfile(memberSelect.value, false);
    }
  });

  if (memberSelect?.value && !isExternalMember()) {
    loadMemberProfile(memberSelect.value, false);
  }

  const syncResidence = () => {
    const option = roleSelect?.selectedOptions?.[0];
    const needs = option?.dataset?.requiresResidence === '1';
    if (residenceWrap) {
      residenceWrap.hidden = !needs;
      residenceWrap.querySelectorAll('input, select, textarea').forEach((el) => {
        if (needs) {
          el.removeAttribute('disabled');
        } else {
          el.setAttribute('disabled', 'disabled');
        }
      });
    }
  };
  roleSelect?.addEventListener('change', syncResidence);
  syncResidence();

  let conflictRaw = form.dataset.roleConflict || '';
  if (conflictRaw) {
    try {
      const conflict = JSON.parse(conflictRaw);
      const tpl = form.dataset.msgRoleConflict || '';
      const message = tpl
        .replace(':existing', conflict.existing_name || '—')
        .replace(':new', conflict.new_name || '—')
        .replace(':role', conflict.role_label || conflict.role_key || '—');
      window.setTimeout(async () => {
        if (await appConfirm(message, { confirmLabel: form.dataset.msgRoleReplace || 'Sostituisci' })) {
          if (replaceInput) {
            replaceInput.value = '1';
          }
          form.requestSubmit();
        }
      }, 80);
    } catch {
      /* ignore malformed conflict payload */
    }
    delete form.dataset.roleConflict;
  }

  form.addEventListener('submit', (event) => {
    // One submit at a time: with a slow response a second click used to send a duplicate POST.
    if (form.dataset.submitting === '1') {
      event.preventDefault();
      return;
    }
    form.dataset.submitting = '1';
    const submitter = event.submitter instanceof HTMLButtonElement
      ? event.submitter
      : form.querySelector('button[type="submit"]:not(.btn-danger)');
    if (submitter instanceof HTMLButtonElement) {
      // .btn[aria-busy="true"] already dims the button and ignores further clicks.
      submitter.textContent = form.dataset.msgSaving || 'Saving…';
      submitter.setAttribute('aria-busy', 'true');
    }
    if (replaceInput?.value === '1') {
      return;
    }
    const option = roleSelect?.selectedOptions?.[0];
    if (option?.dataset?.requiresResidence !== '1' && residenceWrap) {
      residenceWrap.querySelectorAll('input, select, textarea').forEach((el) => {
        el.removeAttribute('disabled');
      });
    }
  });
}

function initDemoBannerCountdown() {
  const root = document.querySelector('[data-demo-banner][data-demo-expires]');
  const target = root?.querySelector('[data-demo-countdown]');
  if (!(root instanceof HTMLElement) || !(target instanceof HTMLElement)) {
    return;
  }
  const raw = String(root.getAttribute('data-demo-expires') || '').trim();
  // Support both ISO-8601 and "YYYY-MM-DD HH:MM:SS" style values.
  let ends = Date.parse(raw);
  if (!Number.isFinite(ends)) {
    ends = Date.parse(raw.replace(' ', 'T'));
  }
  if (!Number.isFinite(ends)) {
    return;
  }
  const tpl = (attr, fallback) => root.getAttribute(attr) || fallback;
  const fill = (template, map) => String(template).replace(/:([a-z_]+)/g, (_, k) => String(map[k] ?? ''));
  const tick = () => {
    const ms = ends - Date.now();
    if (ms <= 0) {
      target.textContent = tpl('data-demo-tpl-expired', 'expired');
      return false;
    }
    const days = Math.floor(ms / 86400000);
    let hours = Math.floor((ms % 86400000) / 3600000);
    if (days === 0 && hours === 0) {
      hours = 1;
    }
    if (days > 0) {
      target.textContent = fill(
        tpl('data-demo-tpl-days-hours', 'active for :days days and :hours hours'),
        { days, hours }
      );
    } else {
      target.textContent = fill(
        tpl('data-demo-tpl-hours', 'active for :hours hours'),
        { hours }
      );
    }
    return true;
  };
  if (!tick()) {
    return;
  }
  window.setInterval(() => {
    tick();
  }, 60000);
}

function initDemoLoginNotice() {
  const body = document.body;
  if (!body || body.dataset.demoLoginShown === '1' || body.dataset.demoLoginNotice !== '1') {
    return;
  }
  body.dataset.demoLoginShown = '1';
  const tpl = body.dataset.demoLoginNoticeText || '';
  const expires = body.dataset.demoExpires || '';
  const message = tpl.replaceAll(':expires', expires).trim();
  const okLabel = body.dataset.demoLoginNoticeOk || 'Ho capito';
  window.setTimeout(() => {
    appConfirm(message, { alert: true, confirmLabel: okLabel });
  }, 120);
}

function formatNewsDate(iso) {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  try {
    return d.toLocaleDateString(document.documentElement.lang || 'it-IT', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
    });
  } catch {
    return iso;
  }
}

function initBrokenImageGuards() {
  // Broken or unavailable images must never be shown (no broken icon, no alt
  // text box). Branding helpers rely on the [hidden] attribute — see the
  // img[hidden] rule in app.css — and this listener covers 404/network errors.
  const hide = (img) => {
    if (!(img instanceof HTMLImageElement)) return;
    img.hidden = true;
    img.classList.add('is-broken');
  };
  document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement) hide(event.target);
  }, true);
  document.querySelectorAll('img').forEach((img) => {
    if (img.complete && img.naturalWidth === 0) hide(img);
  });
}

function initAuthNewsWidget() {
  // Two slots share the same feed: the sidebar card (desktop) and the compact
  // dismissible banner rendered below the login form (mobile).
  const slots = [...document.querySelectorAll('[data-auth-news]')].filter((el) => el instanceof HTMLElement);
  if (slots.length === 0) return;
  const primary = slots[0];
  const api = primary.dataset.newsApi || '';
  const errorPrefix = primary.dataset.newsErrorPrefix || 'Errore';
  const readMore = primary.dataset.newsReadMore || 'Leggi tutta →';
  const dismissKey = 'socly.newsDismissed';

  const isCompact = (slot) => slot.dataset.authNewsCompact === '1';

  const hideSlot = (slot) => {
    slot.hidden = true;
    slot.innerHTML = '';
  };

  const dismissed = () => {
    try {
      return window.sessionStorage.getItem(dismissKey) === '1';
    } catch {
      return false;
    }
  };

  const showUnavailable = (errorDetail = '') => {
    // Product news are optional: a network/HTTP error (e.g. the instance has no
    // public endpoint) must never clutter the login screen.
    slots.forEach((slot) => {
      slot.classList.add('is-empty');
      hideSlot(slot);
    });
    if (errorDetail) console.warn(`[socly] ${errorPrefix}: ${errorDetail}`);
  };

  const newsToken = (item) => String(item.id ?? item.slug ?? item.url ?? item.title ?? '');

  const renderCompact = (slot, item, url, initial = false) => {
    const label = slot.dataset.newsCompactLabel || 'Novità';
    const dismissLabel = slot.dataset.newsDismiss || 'Chiudi avviso';
    slot.innerHTML = `
      <div class="auth-news-banner${initial ? ' will-enter' : ''}" data-news-id="${escapeHtml(newsToken(item))}">
        <span class="auth-news-banner-label">${escapeHtml(label)}</span>
        <a class="auth-news-banner-link" href="${escapeHtml(String(url))}" target="_blank" rel="noopener noreferrer" title="${escapeHtml(String(item.title))}">${escapeHtml(String(item.title))}</a>
        <button type="button" class="auth-news-banner-close" data-news-dismiss aria-label="${escapeHtml(dismissLabel)}"><span aria-hidden="true">×</span></button>
      </div>`;
    slot.querySelector('[data-news-dismiss]')?.addEventListener('click', () => {
      try {
        window.sessionStorage.setItem(dismissKey, '1');
      } catch {
        // Private mode / storage disabled: dismissing still works for this page.
      }
      hideSlot(slot);
    });
    slot.hidden = dismissed();
  };

  const renderCard = (slot, item, url, initial = false) => {
    const excerpt = item.excerpt || item.body || '';
    slot.innerHTML = `
      <article class="auth-news-card${initial ? ' will-enter' : ''}" data-news-id="${escapeHtml(newsToken(item))}">
        <div class="auth-news-body">
          ${item.published_at ? `<div class="auth-news-date">${formatNewsDate(item.published_at)}</div>` : ''}
          <h2 class="auth-news-title">${escapeHtml(String(item.title))}</h2>
          ${excerpt ? `<p class="auth-news-excerpt">${escapeHtml(String(excerpt))}</p>` : ''}
          <a class="auth-news-link" href="${escapeHtml(String(url))}" target="_blank" rel="noopener noreferrer">${escapeHtml(readMore)}</a>
        </div>
      </article>`;
    slot.hidden = false;
  };

  // Broken/tiny images are never shown: only real covers (>= 480px) become the
  // <img> hero, and only when the full image fits the available column height.
  /** @type {Map<string, Promise<{ok:boolean, width:number, height:number}>>} */
  const heroCache = new Map();
  const heroAvailable = (url) => {
    if (!url) return Promise.resolve({ ok: false, width: 0, height: 0 });
    const key = String(url);
    if (heroCache.has(key)) return heroCache.get(key);
    const pending = new Promise((resolve) => {
      const probe = new Image();
      probe.onload = () => resolve({
        ok: probe.naturalWidth >= 480,
        width: probe.naturalWidth,
        height: probe.naturalHeight,
      });
      probe.onerror = () => resolve({ ok: false, width: 0, height: 0 });
      probe.src = key;
    });
    heroCache.set(key, pending);
    return pending;
  };

  const heroFits = (slot, card, meta) => {
    const brand = slot.closest('.auth-brand');
    if (!brand || !meta.ok || meta.width <= 0 || meta.height <= 0) return false;
    const inner = brand.querySelector('.auth-brand-inner');
    const cs = getComputedStyle(brand);
    const padTop = Number.parseFloat(cs.paddingTop) || 0;
    const padBottom = Number.parseFloat(cs.paddingBottom) || 0;
    const gap = Number.parseFloat(cs.rowGap || cs.gap) || 0;
    const available = brand.clientHeight - padTop - padBottom - (inner ? inner.offsetHeight : 0) - gap;
    const existing = card.querySelector('.auth-news-hero');
    const base = card.offsetHeight - (existing ? existing.offsetHeight : 0);
    const heroHeight = card.clientWidth * meta.height / meta.width;
    return base + heroHeight + 2 <= available;
  };

  const applyHero = (item) => {
    if (!item.image) return;
    const token = newsToken(item);
    void heroAvailable(item.image).then((meta) => {
      slots.forEach((slot) => {
        if (isCompact(slot) || slot.hidden || slot.getClientRects().length === 0) return;
        const card = slot.querySelector('.auth-news-card');
        if (!card || card.dataset.newsId !== token) return;
        const existing = card.querySelector('.auth-news-hero');
        // No room for the real image: show the text-only card (never a crop or
        // a letterboxed thumbnail).
        if (!heroFits(slot, card, meta)) {
          existing?.remove();
          return;
        }
        if (existing) return;
        const hero = document.createElement('img');
        hero.className = 'auth-news-hero';
        hero.src = String(item.image);
        hero.alt = '';
        hero.decoding = 'async';
        hero.addEventListener('error', () => hero.remove(), { once: true });
        card.insertBefore(hero, card.firstChild);
      });
    });
  };

  const ROTATE_MS = 5000;
  const SLIDE_MS = 420;
  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
  let newsItems = [];
  let currentIndex = 0;
  let switching = false;
  let focusPaused = false;
  let rotateTimer = null;

  const renderItem = (item, initial = false) => {
    const url = item.url || '#';
    slots.forEach((slot) => {
      slot.classList.remove('is-empty');
      if (isCompact(slot)) {
        renderCompact(slot, item, url, initial);
      } else {
        renderCard(slot, item, url, initial);
      }
      if (initial && !slot.hidden) enterScope(slot, { reset: true });
    });
    applyHero(item);
  };

  const rotateNews = () => {
    if (switching || newsItems.length < 2 || focusPaused || document.hidden) return;
    switching = true;
    const nextIndex = (currentIndex + 1) % newsItems.length;
    const next = newsItems[nextIndex];

    const slideIn = () => {
      currentIndex = nextIndex;
      renderItem(next);
      // Warm just the following cover, keeping the rotation smooth without
      // downloading the whole feed on the login page.
      const upcoming = newsItems[(currentIndex + 1) % newsItems.length];
      if (upcoming && upcoming !== newsItems[currentIndex]) void heroAvailable(upcoming.image);
      // Park the fresh card off-screen right without a transition, then slide in.
      slots.forEach((slot) => {
        slot.classList.add('is-sliding-prep');
        slot.classList.remove('is-sliding-out');
      });
      slots.forEach((slot) => { void slot.offsetWidth; });
      window.requestAnimationFrame(() => {
        slots.forEach((slot) => slot.classList.remove('is-sliding-prep'));
      });
      window.setTimeout(() => {
        slots.forEach((slot) => slot.classList.remove('is-animating'));
        switching = false;
      }, SLIDE_MS);
    };

    if (reducedMotion.matches) {
      currentIndex = nextIndex;
      renderItem(next);
      switching = false;
      return;
    }

    slots.forEach((slot) => slot.classList.add('is-animating', 'is-sliding-out'));
    window.setTimeout(slideIn, SLIDE_MS);
  };

  const startRotation = () => {
    // Keep cycling also when the OS asks for reduced motion: the swap is simply
    // instant (no slide) instead of stopping the carousel.
    if (newsItems.length < 2) return;
    const restartTimer = () => {
      window.clearInterval(rotateTimer);
      rotateTimer = window.setInterval(rotateNews, ROTATE_MS);
    };
    restartTimer();
    slots.forEach((slot) => {
      // Pause only while keyboard focus is inside the news block (accessibility).
      // Mouse hover does not stop the 5s slide anymore.
      slot.addEventListener('focusin', () => { focusPaused = true; });
      slot.addEventListener('focusout', () => { focusPaused = false; restartTimer(); });
    });
  };

  if (!api) {
    showUnavailable('API non configurata');
    return;
  }

  fetch(api + (api.includes('?') ? '&' : '?') + 'limit=5', { credentials: 'omit' })
    .then(async (res) => {
      if (!res.ok) {
        const err = new Error('HTTP ' + res.status);
        err.code = 'http';
        throw err;
      }
      let data;
      try {
        data = await res.json();
      } catch {
        const err = new Error('Risposta non valida');
        err.code = 'parse';
        throw err;
      }
      const raw = Array.isArray(data?.items) ? data.items : [];
      // Newest first, oldest last; id desc is the fallback when dates are equal.
      newsItems = raw
        .filter((item) => item && item.title)
        .sort((a, b) => {
          const left = Date.parse(String(a.published_at || '')) || 0;
          const right = Date.parse(String(b.published_at || '')) || 0;
          if (right !== left) return right - left;
          return (Number(b.id) || 0) - (Number(a.id) || 0);
        });
      if (newsItems.length === 0) {
        // No published news at all: keep the brand column tidy.
        slots.forEach(hideSlot);
        return;
      }
      // Warm the current cover and the next one only (no eager download of the
      // whole feed on the login page).
      void heroAvailable(newsItems[0].image);
      if (newsItems[1]) void heroAvailable(newsItems[1].image);
      currentIndex = 0;
      renderItem(newsItems[0], true);
      startRotation();
      // Re-evaluate the cover when the window is resized (fit / no-fit).
      let resizeTimer = null;
      window.addEventListener('resize', () => {
        window.clearTimeout(resizeTimer);
        resizeTimer = window.setTimeout(() => {
          const item = newsItems[currentIndex];
          if (item) applyHero(item);
        }, 140);
      }, { passive: true });
    })
    .catch((err) => {
      const detail = err && typeof err.message === 'string' && err.message
        ? err.message
        : 'Collegamento non riuscito';
      showUnavailable(detail);
    });
}

function localIsoDate(date) {
  const y = date.getFullYear();
  const m = String(date.getMonth() + 1).padStart(2, '0');
  const d = String(date.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

function initBirthDateFields(root = document) {
  const scope = root && root.querySelectorAll ? root : document;
  const today = new Date();
  const maxAdult = new Date(today.getFullYear() - 18, today.getMonth(), today.getDate());
  const oldest = new Date(today.getFullYear() - 100, today.getMonth(), today.getDate());
  const adultMaxStr = localIsoDate(maxAdult);
  const minStr = localIsoDate(oldest);
  const todayStr = localIsoDate(today);
  const msgFuture = document.body?.dataset?.msgBirthFuture || 'La data di nascita non può essere nel futuro.';
  const msgMinor = document.body?.dataset?.msgBirthMinor || 'La persona deve avere almeno 18 anni.';
  const msgTooOld = document.body?.dataset?.msgBirthTooOld
    || 'La data di nascita deve rientrare negli ultimi 100 anni.';

  const ageFromIso = (iso) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(iso)) return null;
    const year = Number.parseInt(iso.slice(0, 4), 10);
    const month = Number.parseInt(iso.slice(5, 7), 10);
    const day = Number.parseInt(iso.slice(8, 10), 10);
    if (!Number.isFinite(year) || year < 1000) return null;
    const born = new Date(year, month - 1, day);
    if (Number.isNaN(born.getTime())) return null;
    const now = new Date();
    const todayLocal = new Date(now.getFullYear(), now.getMonth(), now.getDate());
    if (born > todayLocal) return null;
    let age = todayLocal.getFullYear() - born.getFullYear();
    const m = todayLocal.getMonth() - born.getMonth();
    if (m < 0 || (m === 0 && todayLocal.getDate() < born.getDate())) age -= 1;
    if (age < 0 || age > 150) return null;
    return age;
  };

  const syncBirthAge = (input) => {
    const ageEl = input.closest('.birth-date-row, .field-block')?.querySelector('[data-birth-age]');
    if (!(ageEl instanceof HTMLElement)) return;
    const age = ageFromIso(input.value.trim());
    if (age === null) {
      ageEl.textContent = '';
      ageEl.hidden = true;
      return;
    }
    const tpl = ageEl.dataset.template || ':age anni';
    ageEl.textContent = tpl.replaceAll(':age', String(age));
    ageEl.hidden = false;
  };

  scope.querySelectorAll('[data-birth-date]').forEach((input) => {
    if (!(input instanceof HTMLInputElement) || input.dataset.birthBound === '1') return;
    input.dataset.birthBound = '1';
    const allowMinor = input.dataset.birthAllowMinor === '1';
    const maxStr = allowMinor ? todayStr : adultMaxStr;
    input.max = maxStr;
    input.min = minStr;
    const validate = () => {
      const v = input.value;
      syncBirthAge(input);
      if (!v) {
        input.setCustomValidity('');
        input.classList.remove('input-invalid');
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        return true;
      }
      // Reject absurd years (e.g. 0001) even if the browser accepts them.
      const year = Number.parseInt(v.slice(0, 4), 10);
      if (!Number.isFinite(year) || year < 1000 || v < minStr) {
        input.setCustomValidity(msgTooOld);
        input.classList.add('input-invalid');
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        return false;
      }
      if (v > todayStr) {
        input.setCustomValidity(msgFuture);
        input.classList.add('input-invalid');
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        return false;
      }
      if (!allowMinor && v > adultMaxStr) {
        input.setCustomValidity(msgMinor);
        input.classList.add('input-invalid');
        input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
        return false;
      }
      input.setCustomValidity('');
      input.classList.remove('input-invalid');
      input.closest('form')?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
      return true;
    };
    input.addEventListener('change', validate);
    input.addEventListener('blur', () => {
      if (!validate() && typeof input.reportValidity === 'function') {
        input.reportValidity();
      }
    });
    validate();
  });

  const msgAppointedFuture = document.body?.dataset?.msgAppointedFuture || 'La data di nomina non può essere nel futuro.';
  const msgAppointedTooOld = document.body?.dataset?.msgAppointedTooOld || 'La data di nomina deve rientrare negli ultimi 50 anni.';
  const msgMandatePast = document.body?.dataset?.msgMandatePast || 'La scadenza del mandato deve essere una data futura.';
  const msgMandateTooFar = document.body?.dataset?.msgMandateTooFar || 'La scadenza del mandato deve rientrare nei prossimi 50 anni.';
  const msgMandateOrder = document.body?.dataset?.msgMandateOrder || 'La scadenza del mandato deve essere successiva alla data di nomina.';

  scope.querySelectorAll('[data-appointed-date]').forEach((appointedInput) => {
    if (!(appointedInput instanceof HTMLInputElement) || appointedInput.dataset.mandateBound === '1') return;
    appointedInput.dataset.mandateBound = '1';
    const form = appointedInput.closest('form');
    const mandateInput = form?.querySelector('[data-mandate-ends-date]');
    if (!(mandateInput instanceof HTMLInputElement)) return;

    const validateMandate = () => {
      const appointed = appointedInput.value;
      const mandate = mandateInput.value;
      const minAppointed = new Date();
      minAppointed.setFullYear(minAppointed.getFullYear() - 50);
      const maxMandate = new Date();
      maxMandate.setFullYear(maxMandate.getFullYear() + 50);
      const minAppointedStr = localIsoDate(minAppointed);
      const maxMandateStr = localIsoDate(maxMandate);
      appointedInput.setCustomValidity('');
      mandateInput.setCustomValidity('');
      if (appointed && appointed > todayStr) {
        appointedInput.setCustomValidity(msgAppointedFuture);
      } else if (appointed && appointed < minAppointedStr) {
        appointedInput.setCustomValidity(msgAppointedTooOld);
      }
      if (mandate && mandate <= todayStr) {
        mandateInput.setCustomValidity(msgMandatePast);
      } else if (mandate && mandate > maxMandateStr) {
        mandateInput.setCustomValidity(msgMandateTooFar);
      }
      if (appointed && mandate && appointed >= mandate) {
        mandateInput.setCustomValidity(msgMandateOrder);
      }
      form?.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
    };

    appointedInput.addEventListener('change', validateMandate);
    appointedInput.addEventListener('input', validateMandate);
    mandateInput.addEventListener('change', validateMandate);
    mandateInput.addEventListener('input', validateMandate);
  });
}

async function resolvePendingGeoFields(form, options = {}) {
  const urls = resolveGeoUrls(form);
  if (!urls) return true;
  const { citiesUrl, addressesUrl, provincesUrl } = urls;
  const confirmCityTpl = document.body?.dataset?.msgGeoConfirmCity || '';
  const confirmAddressTpl = document.body?.dataset?.msgGeoConfirmAddress || '';
  const confirmProvinceTpl = document.body?.dataset?.msgGeoConfirmProvince || confirmCityTpl;
  const cityNotFoundTpl = document.body?.dataset?.msgGeoCityNotFound || '';
  const addressNotFoundTpl = document.body?.dataset?.msgGeoAddressNotFound || '';
  const provinceNotFoundTpl = document.body?.dataset?.msgGeoProvinceNotFound || '';
  const silent = !!options.silent;
  let ok = true;

  for (const cityInput of form.querySelectorAll('[data-city-input]')) {
    if (!(cityInput instanceof HTMLInputElement) || cityInput.dataset.geoPicked === '1') continue;
    const scope = geoScopeFor(cityInput);
    if (scope?.dataset?.geoForeign === '1') continue;
    const raw = cityInput.value.trim();
    if (raw.length < 2) continue;
    setSetupFieldValidating(cityInput, true);
    try {
      const data = await resolveGeoQuery(citiesUrl, { q: raw });
      const postalInput = scope.querySelector('[data-postal-code]');
      const provinceInput = scope.querySelector('[data-province-input]');
      const existingProvince = provinceInput instanceof HTMLInputElement ? provinceInput.value.trim() : '';
      const resolved = await handleGeoResolveResult(data, cityInput, (item) => {
        cityInput.value = item.city || item.label || raw;
        cityInput.dataset.geoPicked = '1';
        clearGeoFieldError(cityInput);
        if (postalInput instanceof HTMLInputElement && item.cap && !postalInput.value.trim()) {
          postalInput.value = item.cap;
          postalInput.dataset.geoPicked = '1';
        }
        if (item.provincia) scope.dataset.geoProvinceSigla = String(item.provincia);
        if (item.provincia_name) scope.dataset.geoProvinceName = String(item.provincia_name);
        if (item.cap) scope.dataset.geoExpectedCap = String(item.cap);
        // If province was empty, fill it; if already set, leave it for the coherence pass.
        if (provinceInput instanceof HTMLInputElement && !existingProvince) {
          const provinceName = String(item.provincia_name || '').trim();
          if (provinceName) {
            provinceInput.value = provinceName;
            provinceInput.dataset.geoPicked = '1';
            clearGeoFieldError(provinceInput);
          }
        }
        const addressInput = scope.querySelector('[data-address-input]');
        if (addressInput instanceof HTMLInputElement) {
          addressInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
      }, confirmCityTpl, { notFoundTemplate: cityNotFoundTpl, silent });
      if (!resolved) ok = false;
    } finally {
      setSetupFieldValidating(cityInput, false);
    }
  }

  for (const provinceInput of form.querySelectorAll('[data-province-input]')) {
    if (!(provinceInput instanceof HTMLInputElement) || provinceInput.dataset.geoPicked === '1') continue;
    const scope = geoScopeFor(provinceInput);
    if (scope?.dataset?.geoForeign === '1') continue;
    const raw = provinceInput.value.trim();
    if (raw.length < 2 || !provincesUrl) continue;
    const data = await resolveGeoQuery(provincesUrl, { q: raw });
    const resolved = await handleGeoResolveResult(data, provinceInput, (item) => {
      provinceInput.value = item.name || item.label || raw;
    }, confirmProvinceTpl, { notFoundTemplate: provinceNotFoundTpl, silent });
    if (!resolved) ok = false;
  }

  for (const addressInput of form.querySelectorAll('[data-address-input]')) {
    if (!(addressInput instanceof HTMLInputElement) || addressInput.dataset.geoPicked === '1') continue;
    const raw = addressInput.value.trim();
    if (raw.length < 2) continue;
    const scope = addressInput.closest('[data-geo-scope], [data-people-row], .setup-address, .setup-president, [data-member-form], form') || form;
    if (scope?.dataset?.geoForeign === '1') continue;
    const city = scope.querySelector('[data-city-input]')?.value?.trim() || '';
    if (!city) continue;
    const houseNumberInput = scope.querySelector('[data-house-number]');
    const postalInput = scope.querySelector('[data-postal-code]');
    setSetupFieldValidating(addressInput, true);
    try {
      const data = await resolveGeoQuery(addressesUrl, {
        q: raw,
        city,
        house_number: houseNumberInput instanceof HTMLInputElement ? houseNumberInput.value.trim() : '',
      });
      const resolved = await handleGeoResolveResult(data, addressInput, (item) => {
        addressInput.value = item.address || item.label || raw;
        if (houseNumberInput instanceof HTMLInputElement && item.house_number) {
          houseNumberInput.value = item.house_number;
        }
        if (postalInput instanceof HTMLInputElement && item.postal_code) {
          postalInput.value = item.postal_code;
        }
      }, confirmAddressTpl, { notFoundTemplate: addressNotFoundTpl, silent });
      if (!resolved) ok = false;
    } finally {
      setSetupFieldValidating(addressInput, false);
    }
  }

  // Final coherence: city / postcode / province must belong together.
  const provinceMismatchTpl = document.body?.dataset?.msgGeoProvinceCityMismatch
    || 'La provincia «:province» non corrisponde a «:city» (attesa: :expected).';
  const capMismatchTpl = document.body?.dataset?.msgGeoCapCityMismatch
    || 'Il CAP «:cap» non corrisponde alla città «:city».';
  const scopesDone = new Set();
  for (const cityInput of form.querySelectorAll('[data-city-input]')) {
    if (!(cityInput instanceof HTMLInputElement)) continue;
    const scope = geoScopeFor(cityInput);
    if (!scope || scopesDone.has(scope) || scope.dataset.geoForeign === '1') continue;
    scopesDone.add(scope);
    const city = cityInput.value.trim();
    if (city.length < 2) continue;
    const postalInput = scope.querySelector('[data-postal-code]');
    const provinceInput = scope.querySelector('[data-province-input]');
    const cap = postalInput instanceof HTMLInputElement ? postalInput.value.replace(/\D+/g, '') : '';
    const province = provinceInput instanceof HTMLInputElement ? provinceInput.value.trim() : '';
    const data = await resolveGeoQuery(citiesUrl, { q: city });
    let expectedProv = '';
    let expectedSigla = '';
    let expectedCap = '';
    let meta = data?.item || null;
    if ((data?.action === 'apply' || data?.action === 'confirm') && meta) {
      expectedProv = String(meta.provincia_name || '').trim();
      expectedSigla = String(meta.provincia || '').trim().toUpperCase();
      expectedCap = String(meta.cap || '').replace(/\D+/g, '');
    } else if (data?.action === 'none' || !meta) {
      // Exact match / missing item — re-fetch search list for metadata.
      try {
        const res = await fetch(`${citiesUrl}?q=${encodeURIComponent(city)}`);
        const payload = await res.json();
        const hit = (payload.items || []).find((row) => String(row.city || '').toLowerCase() === city.toLowerCase())
          || (payload.items || [])[0];
        if (hit) {
          meta = hit;
          expectedProv = String(hit.provincia_name || '').trim();
          expectedSigla = String(hit.provincia || '').trim().toUpperCase();
          expectedCap = String(hit.cap || '').replace(/\D+/g, '');
        }
      } catch {
        /* ignore */
      }
    }
    if (expectedSigla) scope.dataset.geoProvinceSigla = expectedSigla;
    if (expectedProv) scope.dataset.geoProvinceName = expectedProv;
    if (expectedCap) scope.dataset.geoExpectedCap = expectedCap;

    if (provinceInput instanceof HTMLInputElement && province && expectedProv) {
      const provNorm = province.toLowerCase();
      const expNorm = expectedProv.toLowerCase();
      const siglaOk = expectedSigla && province.replace(/[^a-z]/gi, '').toUpperCase() === expectedSigla;
      if (provNorm !== expNorm && !siglaOk) {
        const msg = provinceMismatchTpl
          .replaceAll(':province', province)
          .replaceAll(':city', city)
          .replaceAll(':expected', expectedProv);
        provinceInput.setCustomValidity(msg);
        if (!silent) provinceInput.reportValidity();
        ok = false;
      } else {
        provinceInput.setCustomValidity('');
        provinceInput.value = expectedProv;
        provinceInput.dataset.geoPicked = '1';
      }
    }
    if (postalInput instanceof HTMLInputElement && cap.length === 5) {
      // Confirm CAP via CAP endpoint (cities can have multiple CAP).
      let capOk = !expectedCap || cap === expectedCap;
      if (!capOk && urls.capUrl) {
        const capData = await resolveGeoQuery(urls.capUrl, { q: cap, city });
        if (capData?.action === 'none') {
          // CAP belongs to the typed city (exact match on server).
          capOk = true;
        } else if (capData?.action === 'apply' || capData?.action === 'confirm') {
          const capCity = String(capData.item?.city || '').toLowerCase();
          // Only accept if the CAP result names the same city — never keep a
          // mismatch message that still quotes a previous city value.
          capOk = !!capCity && capCity === city.toLowerCase();
        }
      }
      if (!capOk) {
        const msg = capMismatchTpl.replaceAll(':cap', cap).replaceAll(':city', city);
        postalInput.setCustomValidity(msg);
        if (!silent) postalInput.reportValidity();
        ok = false;
      } else {
        postalInput.setCustomValidity('');
      }
    }
  }

  refreshGeoFormValidity(form);
  return ok;
}

function initGeoSubmitValidation(root = document) {
  const scope = root && root.querySelectorAll ? root : document;
  scope.querySelectorAll('form').forEach((form) => {
    if (!(form instanceof HTMLFormElement) || form.dataset.geoSubmitBound === '1') return;
    if (!form.querySelector('[data-address-input], [data-city-input]')) return;
    form.dataset.geoSubmitBound = '1';
    form.addEventListener('submit', async (event) => {
      if (form.querySelector('[data-setup-defer-flag]')?.value === '1') {
        return;
      }
      if (form.dataset.geoResolved === '1') {
        delete form.dataset.geoResolved;
        return;
      }
      event.preventDefault();
      event.stopPropagation();
      try {
        const ok = await resolvePendingGeoFields(form);
        refreshGeoFormValidity(form);
        if (!ok || (typeof form.checkValidity === 'function' && !form.checkValidity())) {
          form.reportValidity?.();
          delete form.dataset.geoResolved;
          form.dispatchEvent(new Event('setup:cta-refresh', { bubbles: true }));
          return;
        }
        form.dataset.geoResolved = '1';
        // Re-submit with the button that was actually pressed: forms with more than one submit
        // action (Settings/mail “Save” vs “Send test”) must keep its name/value.
        const submitter = event.submitter instanceof HTMLButtonElement
          && event.submitter.type === 'submit'
          && !event.submitter.disabled
          ? event.submitter
          : undefined;
        if (typeof form.requestSubmit === 'function') {
          form.requestSubmit(submitter);
        } else {
          HTMLFormElement.prototype.submit.call(form);
        }
      } catch {
        delete form.dataset.geoResolved;
      }
    }, { capture: true });
  });
}

function initTermsDialogs() {
  const dialogs = Array.from(document.querySelectorAll('[data-terms-dialog]'))
    .filter((el) => el instanceof HTMLDialogElement);
  if (dialogs.length === 0) return;

  const dialogFor = (trigger) => {
    const target = String(trigger.getAttribute('data-terms-open') || '').trim();
    if (target) {
      const byId = document.getElementById(target);
      if (byId instanceof HTMLDialogElement) return byId;
    }
    return dialogs[0];
  };

  const close = (dialog) => {
    if (typeof dialog.close === 'function') dialog.close();
  };

  document.addEventListener('click', (event) => {
    const node = event.target instanceof Element ? event.target : null;
    if (!node) return;

    const trigger = node.closest('[data-terms-open]');
    if (trigger) {
      event.preventDefault();
      const dialog = dialogFor(trigger);
      if (dialog && !dialog.open && typeof dialog.showModal === 'function') {
        dialog.showModal();
      }
      return;
    }

    const closer = node.closest('[data-terms-close]');
    if (closer) {
      const dialog = closer.closest('[data-terms-dialog]');
      if (dialog instanceof HTMLDialogElement) {
        event.preventDefault();
        close(dialog);
      }
    }
  });

  dialogs.forEach((dialog) => {
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) close(dialog);
    });
  });
}

function initAuthUpdateCheck() {
  const btn = document.querySelector('[data-auth-check-updates]');
  const dialog = document.querySelector('[data-auth-updates-dialog]');
  if (!(btn instanceof HTMLButtonElement) || !(dialog instanceof HTMLDialogElement)) return;

  const titleEl = dialog.querySelector('[data-auth-updates-title]');
  const textEl = dialog.querySelector('[data-auth-updates-text]');
  const metaEl = dialog.querySelector('[data-auth-updates-meta]');
  const actionsEl = dialog.querySelector('[data-auth-updates-actions]');
  const closeBtn = dialog.querySelector('[data-auth-updates-close]');
  const labelEl = btn.querySelector('[data-auth-update-label]');
  const dotEl = btn.querySelector('[data-auth-update-dot]');

  const tpl = (key, fallback = '') => dialog.dataset[key] || fallback;

  const availableTpl = btn.dataset.msgAvailable || '';

  /** Footer badge: “Update v… available” + accent dot. */
  const markAvailable = (remoteVersion) => {
    if (dotEl instanceof HTMLElement) dotEl.hidden = false;
    btn.classList.add('is-available');
    if (labelEl instanceof HTMLElement && availableTpl !== '') {
      // Server-rendered (already localised): drop the i18n hook so a locale
      // switch does not overwrite the “available” wording with the default one.
      labelEl.removeAttribute('data-i18n');
      labelEl.textContent = availableTpl.replace(':version', String(remoteVersion || ''));
    }
  };

  // Gentle background check (once per browser session) so the footer can
  // advertise a pending update without the visitor clicking anything.
  const AUTOCHECK_TTL = 6 * 60 * 60 * 1000;
  const autoCheck = async () => {
    if (btn.dataset.authUpdatesAutocheck !== '1') return;
    try {
      const last = Number(window.sessionStorage.getItem('socly.updatesChecked') || 0);
      if (last && Date.now() - last < AUTOCHECK_TTL) return;
      window.sessionStorage.setItem('socly.updatesChecked', String(Date.now()));
    } catch {
      // Private mode / storage disabled: stay silent.
    }
    try {
      const endpoint = btn.dataset.updatesEndpoint || '/api/updates/check';
      const res = await fetch(endpoint, {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      });
      const data = await res.json();
      if (data?.ok && data.available) markAvailable(String(data.remote || ''));
    } catch {
      // Offline or endpoint unavailable: the manual button still works.
    }
  };

  const formatReleaseDate = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return String(iso);
    try {
      return d.toLocaleString(document.documentElement.lang || 'it-IT', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
    } catch {
      return String(iso);
    }
  };

  const renderChangelog = (items, notesUrl = '') => {
    if (!(metaEl instanceof HTMLElement)) return '';
    if (!Array.isArray(items) || items.length === 0) return '';
    const cleaned = items
      .map((item) => String(item || '').trim())
      .filter((item) => item !== '');
    if (cleaned.length === 0) return '';
    const previewLimit = 3;
    const preview = cleaned.slice(0, previewLimit);
    const rest = cleaned.length - preview.length;
    const lis = preview.map((item) => `<li>${escapeHtml(item)}</li>`).join('');
    let more = '';
    if (rest > 0) {
      const moreLabel = tpl('i18nChangelogMore', 'e altre :count — scopri su changelog')
        .replace(':count', String(rest));
      more = notesUrl
        ? `<p class="auth-updates-changelog-more"><a href="${escapeHtml(notesUrl)}" target="_blank" rel="noopener noreferrer">${escapeHtml(moreLabel)}</a></p>`
        : `<p class="auth-updates-changelog-more">${escapeHtml(moreLabel)}</p>`;
    }
    return `<div class="auth-updates-changelog"><dt>${escapeHtml(tpl('i18nChangelogLabel', 'Novità di questa versione'))}</dt><dd><ul>${lis}</ul>${more}</dd></div>`;
  };

  const renderMeta = (data) => {
    if (!(metaEl instanceof HTMLElement)) return;
    const rows = [];
    const current = data?.current || '';
    const develop = data?.develop_version || '';
    const published = data?.public_version || '';
    const remote = data?.remote || '';
    if (current) {
      rows.push(`<div><dt>${escapeHtml(tpl('i18nCurrentLabel', 'Versione attuale'))}</dt><dd>v${escapeHtml(current)}</dd></div>`);
    }
    if (develop) {
      rows.push(`<div><dt>${escapeHtml(tpl('i18nDevelopLabel', 'Versione develop'))}</dt><dd>v${escapeHtml(develop)}</dd></div>`);
    } else if (remote && !published) {
      rows.push(`<div><dt>${escapeHtml(tpl('i18nRemoteLabel', 'Versione disponibile'))}</dt><dd>v${escapeHtml(remote)}</dd></div>`);
    }
    if (published) {
      rows.push(`<div><dt>${escapeHtml(tpl('i18nPublicLabel', 'Versione pubblicata'))}</dt><dd>v${escapeHtml(published)}</dd></div>`);
    }
    if (data?.released_at) {
      rows.push(`<div><dt>${escapeHtml(tpl('i18nReleasedLabel', 'Pubblicata il'))}</dt><dd>${escapeHtml(formatReleaseDate(data.released_at))}</dd></div>`);
    }
    const commit = data?.last_commit;
    if (commit && (commit.sha || commit.message)) {
      const commitKey = data?.source === 'git' ? 'i18nCommitDevelopLabel' : 'i18nCommitLabel';
      const label = tpl(commitKey, tpl('i18nCommitLabel', 'Ultimo commit'));
      const sha = commit.sha ? `<code>${escapeHtml(commit.sha)}</code>` : '';
      const msg = commit.message ? escapeHtml(commit.message) : '';
      const body = commit.url
        ? `<a href="${escapeHtml(commit.url)}" target="_blank" rel="noopener noreferrer">${sha}${sha && msg ? ' — ' : ''}${msg}</a>`
        : `${sha}${sha && msg ? ' — ' : ''}${msg}`;
      rows.push(`<div><dt>${escapeHtml(label)}</dt><dd>${body}</dd></div>`);
    }
    const changelogHtml = renderChangelog(data?.changelog, String(data?.notes_url || ''));
    if (changelogHtml !== '') {
      rows.push(changelogHtml);
    }
    if (rows.length === 0) {
      metaEl.innerHTML = '';
      metaEl.hidden = true;
      return;
    }
    metaEl.innerHTML = rows.join('');
    metaEl.hidden = false;
  };

  const openDialog = () => {
    if (typeof dialog.showModal === 'function') dialog.showModal();
  };

  const closeDialog = () => {
    if (dialog.open) dialog.close();
  };

  closeBtn?.addEventListener('click', closeDialog);
  dialog.addEventListener('cancel', (e) => {
    e.preventDefault();
    closeDialog();
  });

  btn.addEventListener('click', async () => {
    const endpoint = btn.dataset.updatesEndpoint || '/api/updates/check';
    if (titleEl) titleEl.textContent = tpl('i18nChecking', 'Verifica in corso…');
    if (textEl) textEl.textContent = '';
    if (metaEl) {
      metaEl.innerHTML = '';
      metaEl.hidden = true;
    }
    if (actionsEl) {
      actionsEl.innerHTML = '';
      actionsEl.hidden = true;
    }
    openDialog();
    btn.disabled = true;

    try {
      const res = await fetch(endpoint + '?force=1', { credentials: 'same-origin' });
      const data = await res.json();
      if (!data?.ok) throw new Error(data?.error || 'check failed');

      renderMeta(data);

      if (data.available) {
        markAvailable(String(data.remote || ''));
        if (titleEl) titleEl.textContent = tpl('i18nAvailableTitle', 'Aggiornamento disponibile');
        const textTemplate = tpl('i18nAvailableText', 'Versione attuale v:current · nuova v:remote');
        if (textEl) {
          textEl.textContent = textTemplate
            .replace(':current', data.current || '')
            .replace(':remote', data.remote || '');
        }
        if (data.error) {
          const autoHint = tpl('i18nAutoUnavailable', '');
          if (textEl && autoHint) textEl.textContent += '\n\n' + autoHint;
        }
        if (actionsEl) {
          const links = [];
          if (data.notes_url) {
            links.push(`<a class="btn btn-sm btn-ghost" href="${escapeHtml(data.notes_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(tpl('i18nNotes', 'Novità'))}</a>`);
          }
          if (data.download_url) {
            links.push(`<a class="btn btn-sm btn-ghost" href="${escapeHtml(data.download_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(tpl('i18nDownload', 'Scarica'))}</a>`);
          }
          if (data.install_guide_url) {
            links.push(`<a class="btn btn-sm btn-ghost" href="${escapeHtml(data.install_guide_url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(tpl('i18nGuide', 'Come aggiornare'))}</a>`);
          }
          actionsEl.innerHTML = links.join('');

          // A guest cannot run the update (the install endpoint needs an admin
          // session): point at the sidebar button / CLI instead of a dead end.
          if (data.install_available) {
            const hint = tpl('i18nLoginHint', '');
            if (textEl && hint) textEl.textContent += '\n\n' + hint;
          } else if (links.length === 0) {
            if (textEl) {
              textEl.textContent += '\n\n' + tpl('i18nManualHint', '');
            }
          }
          actionsEl.hidden = links.length === 0;
        }
      } else {
        if (titleEl) titleEl.textContent = tpl('i18nNoneTitle', 'Nessun aggiornamento');
        const noneText = tpl('i18nNoneText', 'Stai usando l’ultima versione (v:version).').replace(':version', data.current || '');
        if (textEl) textEl.textContent = noneText;
        if (data.error) {
          const autoHint = tpl('i18nAutoUnavailable', '');
          if (textEl && autoHint) textEl.textContent += '\n\n' + autoHint;
        }
      }
    } catch {
      if (titleEl) titleEl.textContent = tpl('i18nErrorTitle', 'Verifica non riuscita');
      if (textEl) textEl.textContent = tpl('i18nErrorText', 'Riprova tra poco.');
      if (metaEl) {
        metaEl.innerHTML = '';
        metaEl.hidden = true;
      }
    } finally {
      btn.disabled = false;
    }
  });

  void autoCheck();
}

/**
 * Embedded pages (add-on dialogs) tell their parent that the quick edit was saved. The signal
 * lives here, in the external app.js, because the CSP allows `script-src 'self'` only: an inline
 * <script> in the embed layout would be blocked and the dialog would never close.
 */
function initTreasuryEmbedSaved() {
  const body = document.body;
  if (!(body instanceof HTMLElement) || body.dataset.embedSaved !== '1') return;
  if (!window.parent || window.parent === window) return;
  window.setTimeout(() => {
    try {
      // Include the movement id when the embed landed on /treasury/{id}/edit after create/save.
      let movementId = 0;
      const match = String(window.location.pathname || '').match(/^\/treasury\/(\d+)\/edit\/?$/);
      if (match) {
        movementId = parseInt(match[1], 10) || 0;
      }
      // The parent validates the message source (its own iframe), so `*` is safe here.
      window.parent.postMessage({
        type: 'socly:treasury-embed-saved',
        movementId,
      }, '*');
    } catch (error) {
      // Cross-window messaging is best effort: the popup still shows the updated card.
    }
  }, 0);
}

/**
 * Movements drill-down: every row or link marked `data-movements-popup` (counterparties, budgets,
 * reports, statistics) opens the movements behind a figure in a dialog with the bare ledger list
 * inside an iframe (the same pattern as the add-on movement editor), so the page with the figures
 * stays behind the popup. The heading comes from the trigger (`data-movements-title`). The
 * movement card opens in the same iframe with `embed=1`; a “back” button in the dialog head
 * returns to the list, and the figures behind are refreshed when the popup closes after an edit.
 * Without JS the triggers keep working as normal links/rows.
 */
function initMovementsDialog() {
  const dialog = document.querySelector('[data-movements-dialog]');
  if (!(dialog instanceof HTMLDialogElement)) return;
  const frame = dialog.querySelector('[data-movements-frame]');
  const title = dialog.querySelector('[data-movements-title]');
  const closeButton = dialog.querySelector('[data-movements-close]');
  const backButton = dialog.querySelector('[data-movements-back]');
  const defaultTitle = (title?.textContent || '').trim() || dialog.getAttribute('data-msg-default-title') || '';
  const defaultFrameTitle = frame instanceof HTMLIFrameElement ? frame.getAttribute('title') || '' : '';
  let listUrl = '';
  let dirty = false;
  const showBack = (visible) => {
    if (backButton instanceof HTMLElement) backButton.hidden = !visible;
  };
  const openDialog = (url, label) => {
    if (!(frame instanceof HTMLIFrameElement) || url === '') return;
    listUrl = url;
    dirty = false;
    showBack(false);
    if (title instanceof HTMLElement) title.textContent = label !== '' ? label : defaultTitle;
    frame.title = label !== '' ? label : defaultFrameTitle;
    frame.src = url;
    if (typeof dialog.showModal === 'function') {
      dialog.showModal();
    } else {
      dialog.setAttribute('open', 'open');
    }
  };
  const closeDialog = () => {
    if (frame instanceof HTMLIFrameElement) frame.src = 'about:blank';
    showBack(false);
    if (typeof dialog.close === 'function') {
      dialog.close();
    } else {
      dialog.removeAttribute('open');
    }
    // A movement was edited inside the popup: the figures behind it are stale.
    if (dirty) {
      dirty = false;
      window.location.reload();
    }
  };
  document.querySelectorAll('[data-movements-popup]').forEach((trigger) => {
    if (!(trigger instanceof HTMLElement) || trigger.dataset.movementsBound === '1') return;
    trigger.dataset.movementsBound = '1';
    const url = () => trigger.getAttribute('data-movements-url') || trigger.getAttribute('data-href') || '';
    const label = () => trigger.getAttribute('data-movements-title') || '';
    trigger.addEventListener('click', (event) => {
      if (!(event instanceof MouseEvent) || event.button !== 0) return;
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const target = event.target;
      if (target instanceof Element) {
        // Controls inside the row keep their own behaviour (links, buttons, checkboxes, menus).
        const control = target.closest('a, button, input, label, select, textarea, form, [data-stop-row-nav]');
        if (control && control !== trigger) return;
      }
      if (url() === '' || !(frame instanceof HTMLIFrameElement)) return;
      event.preventDefault();
      openDialog(url(), label());
    });
    if (trigger.tagName === 'TR') {
      trigger.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        if (event.target !== trigger) return;
        if (url() === '' || !(frame instanceof HTMLIFrameElement)) return;
        event.preventDefault();
        openDialog(url(), label());
      });
    }
  });
  backButton?.addEventListener('click', () => {
    if (!(frame instanceof HTMLIFrameElement) || listUrl === '') return;
    showBack(false);
    frame.src = listUrl;
  });
  // Same-origin iframe: the edit card keeps the popup, and the head offers the way back to the list.
  frame?.addEventListener('load', () => {
    if (!(frame instanceof HTMLIFrameElement)) return;
    try {
      const path = frame.contentWindow?.location?.pathname || '';
      showBack(/^\/treasury\/\d+\/edit$/.test(path));
    } catch (error) {
      showBack(false);
    }
  });
  // The embedded card announces its save from app.js: keep the popup open, refresh on close.
  window.addEventListener('message', (event) => {
    if (!(frame instanceof HTMLIFrameElement) || event.source !== frame.contentWindow) return;
    const data = event.data;
    if (!data || data.type !== 'socly:treasury-embed-saved') return;
    dirty = true;
  });
  closeButton?.addEventListener('click', closeDialog);
  dialog.addEventListener('cancel', (event) => {
    event.preventDefault();
    closeDialog();
  });
  dialog.addEventListener('click', (event) => {
    if (event.target === dialog) closeDialog();
  });
  dialog.addEventListener('close', () => {
    if (frame instanceof HTMLIFrameElement) frame.src = 'about:blank';
  });
}

function initTreasuryCategory(root = document) {
  // Ledger filters (search + period/type/category/sort + grouping) apply live.
  const filterForm = root.querySelector('[data-treasury-filter]');
  if (filterForm instanceof HTMLFormElement) {
    initLiveFilterForm(filterForm);
  }

  // The cost-centre filter lists one optgroup per budget/section; a line can still be wider than the
  // control, so the full selected text stays reachable as a tooltip (like the movement form select).
  const budgetFilter = document.getElementById('treasury-budget-filter');
  if (budgetFilter instanceof HTMLSelectElement) {
    const syncBudgetFilterTitle = () => {
      const label = budgetFilter.selectedOptions[0]?.textContent?.trim() || '';
      if (label === '') budgetFilter.removeAttribute('title');
      else budgetFilter.setAttribute('title', label);
    };
    budgetFilter.addEventListener('change', syncBudgetFilterTitle);
    syncBudgetFilterTitle();
  }

  root.querySelectorAll('[data-treasury-form]').forEach((form) => {
    const categorySelect = form.querySelector('[data-treasury-category]');
    const docsRows = [...form.querySelectorAll('[data-treasury-docs-row]')];
    const newCategoryWrap = form.querySelector('[data-treasury-new-category]');
    const newCategoryInput = form.querySelector('[data-treasury-new-category-input]');
    const directionRadios = [...form.querySelectorAll('[data-treasury-direction]')];
    const accountWrap = form.querySelector('[data-treasury-account-wrap]');
    const accountSelect = form.querySelector('[data-treasury-account]');
    const methodWrap = form.querySelector('[data-treasury-method-wrap]');
    const methodSelect = form.querySelector('[data-treasury-method]');
    const transferWrap = form.querySelector('[data-treasury-transfer-fields]');
    const transferSelect = form.querySelector('[data-treasury-transfer-account]');
    const beneficiaryWrap = form.querySelector('[data-treasury-beneficiary-wrap]');
    const invoiceToggle = form.querySelector('[data-treasury-invoice-toggle]');
    // “This movement has a document”: the whole document box stays hidden (and is not submitted)
    // until the operator asks for it. On an existing record the flag starts on when data is there.
    const documentToggle = form.querySelector('[data-treasury-document-toggle]');
    const documentFields = form.querySelector('[data-treasury-document-fields]');
    const memberToggle = form.querySelector('[data-treasury-member-toggle]');
    const memberFields = form.querySelector('[data-treasury-member-fields]');
    const memberSelect = form.querySelector('[data-treasury-member-select]');
    const beneficiaryInput = form.querySelector('[data-treasury-beneficiary-input]');
    const beneficiaryList = document.getElementById('treasury-beneficiaries');
    const msgBeneficiarySuggest = beneficiaryWrap?.dataset?.msgSuggest || 'Did you type “:typed”? Did you mean “:name”?';
    const msgBeneficiaryYes = beneficiaryWrap?.dataset?.msgYes || 'Yes, fix it';
    const msgBeneficiaryNo = beneficiaryWrap?.dataset?.msgNo || 'No, keep “:typed”';
    const beneficiarySuggest = beneficiaryWrap?.querySelector('[data-treasury-beneficiary-suggest]');
    const beneficiarySuggestText = beneficiarySuggest?.querySelector('[data-treasury-beneficiary-suggest-text]');
    const beneficiarySuggestYes = beneficiarySuggest?.querySelector('[data-treasury-beneficiary-accept]');
    const beneficiarySuggestNo = beneficiarySuggest?.querySelector('[data-treasury-beneficiary-keep]');
    let beneficiaryPending = '';

    // Free-text counterparty: normalise spacing/case/punctuation and offer the existing
    // spelling when a near-duplicate (including abbreviations like “B.ca” → “Banca”) is typed.
    const normalizeName = (value) => String(value || '')
      .normalize('NFD')
      .replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/\s+/g, ' ')
      .trim();
    const compactName = (value) => normalizeName(value).replace(/[^a-z0-9]+/g, '');
    const distance = (a, b) => {
      const prev = Array.from({ length: b.length + 1 }, (_, i) => i);
      for (let i = 1; i <= a.length; i += 1) {
        let last = prev[0];
        prev[0] = i;
        for (let j = 1; j <= b.length; j += 1) {
          const tmp = prev[j];
          prev[j] = Math.min(prev[j] + 1, prev[j - 1] + 1, last + (a[i - 1] === b[j - 1] ? 0 : 1));
          last = tmp;
        }
      }
      return prev[b.length];
    };
    const isAbbreviation = (short, long) => {
      if (short.length < 3 || short.length >= long.length) return false;
      // Only a real abbreviation: same first letter and at least ~55% of the length, otherwise
      // unrelated short words would match long names.
      if (short[0] !== long[0] || short.length < long.length * 0.55) return false;
      let index = 0;
      for (const char of long) {
        if (index < short.length && short[index] === char) index += 1;
      }
      return index === short.length;
    };
    // “Banc Intesa” must complete to “Banca Intesa San Paolo”: every typed word
    // is a prefix of the candidate word in the same position. Starting from the
    // first word only, so typing “Paolo” alone never suggests a bank name.
    const isWordPrefix = (typed, candidate) => {
      const typedWords = normalizeName(typed).split(' ').filter(Boolean);
      const candidateWords = normalizeName(candidate).split(' ').filter(Boolean);
      if (typedWords.length === 0 || typedWords.length > candidateWords.length) return false;
      return typedWords.every((word, index) => candidateWords[index].startsWith(word));
    };
    const hideBeneficiarySuggest = () => {
      beneficiaryPending = '';
      if (beneficiarySuggest instanceof HTMLElement) beneficiarySuggest.hidden = true;
    };
    const showBeneficiarySuggest = (typed, suggested) => {
      if (!(beneficiarySuggest instanceof HTMLElement)) return;
      beneficiaryPending = suggested;
      if (beneficiarySuggestText) {
        beneficiarySuggestText.textContent = msgBeneficiarySuggest
          .replace(':typed', typed)
          .replace(':name', suggested);
      }
      if (beneficiarySuggestYes) beneficiarySuggestYes.textContent = msgBeneficiaryYes;
      if (beneficiarySuggestNo) beneficiarySuggestNo.textContent = msgBeneficiaryNo.replace(':typed', typed);
      beneficiarySuggest.hidden = false;
    };
    beneficiarySuggestYes?.addEventListener('click', () => {
      if (beneficiaryInput instanceof HTMLInputElement && beneficiaryPending !== '') {
        beneficiaryInput.value = beneficiaryPending;
        beneficiaryInput.dispatchEvent(new Event('change', { bubbles: true }));
      }
      hideBeneficiarySuggest();
    });
    beneficiarySuggestNo?.addEventListener('click', hideBeneficiarySuggest);
    let beneficiaryTimer = 0;
    const evaluateBeneficiarySuggestion = () => {
      if (!(beneficiaryInput instanceof HTMLInputElement) || !(beneficiaryList instanceof HTMLDataListElement)) return;
      const typed = beneficiaryInput.value.trim();
      const value = normalizeName(typed);
      if (!value) return;
      const known = [...beneficiaryList.options].some((option) => normalizeName(option.value) === value);
      if (known) {
        hideBeneficiarySuggest();
        return;
      }
      const compactTyped = compactName(typed);
      const candidates = [...beneficiaryList.options]
        .filter((option) => option.value.trim() !== '')
        .map((option) => ({
          value: option.value,
          key: normalizeName(option.value),
          compact: compactName(option.value),
        }))
        .filter((entry) => entry.key !== '' && entry.key !== value && entry.compact !== '');
      let best = '';
      let bestScore = 0;
      candidates.forEach((entry) => {
        let score = 1 - distance(compactTyped, entry.compact) / Math.max(compactTyped.length, entry.compact.length);
        if (isAbbreviation(compactTyped, entry.compact)) score = Math.max(score, 0.86);
        if (score > bestScore) {
          bestScore = score;
          best = entry.value;
        }
      });
      // Prefix completion: "Banc" must point to an existing "Banca Intesa San
      // Paolo", not only to a name one typo away. Kept conservative: the
      // suggestion appears only when exactly one known counterparty starts
      // with the typed text, so an ambiguous prefix never guesses.
      const prefixMatches = compactTyped.length >= 3
        ? candidates.filter((entry) => (entry.compact.length > compactTyped.length && entry.compact.startsWith(compactTyped))
          || isWordPrefix(typed, entry.value))
        : [];
      if (prefixMatches.length === 1) {
        best = prefixMatches[0].value;
        bestScore = Math.max(bestScore, 0.9);
      }
      if (best !== '' && bestScore >= 0.78) {
        showBeneficiarySuggest(typed, best);
      }
    };
    // Live feedback, like the import rows: typing pauses → the suggestion appears without
    // leaving the field. `change`/`blur` keep the immediate check (datalist pick, tab away).
    beneficiaryInput?.addEventListener('input', () => {
      hideBeneficiarySuggest();
      window.clearTimeout(beneficiaryTimer);
      beneficiaryTimer = window.setTimeout(evaluateBeneficiarySuggestion, 450);
    });
    beneficiaryInput?.addEventListener('change', () => {
      window.clearTimeout(beneficiaryTimer);
      evaluateBeneficiarySuggestion();
    });
    beneficiaryInput?.addEventListener('blur', () => {
      window.clearTimeout(beneficiaryTimer);
      evaluateBeneficiarySuggestion();
    });

    // Shared show/hide: a hidden block must never submit its (stale) values.
    const setFieldsLocked = (container, locked) => {
      if (!container) return;
      container.hidden = locked;
      container.querySelectorAll('input, select, textarea').forEach((input) => {
        input.disabled = locked;
      });
    };

    const currentDirection = () => directionRadios.find((radio) => radio.checked)?.value || 'income';
    // The cards' look follows the real radio state, so the highlighted card can
    // never drift away from the value that is actually submitted.
    const paintDirectionCards = () => {
      directionRadios.forEach((radio) => {
        radio.closest('.tessera-choice-card')?.classList.toggle('is-selected', radio.checked);
      });
    };
    // The wallet decides whether a payment method still makes sense: a cash desk
    // implies "cash", while a internal transfer has no method at all.
    const syncAccount = () => {
      const isTransfer = currentDirection() === 'transfer';
      const isCash = accountSelect?.value === 'cash';
      setFieldsLocked(methodWrap, isTransfer || isCash);
    };

    // "To account" can never be the same wallet as "From account": the matching option is removed from the
    // list and, if it was selected, the choice is cleared with a short inline notice (the server still
    // validates it).
    const transferNotice = form.querySelector('[data-treasury-transfer-notice]');
    const syncTransferOptions = () => {
      if (!transferSelect || !accountSelect) return;
      const from = accountSelect.value;
      [...transferSelect.options].forEach((opt) => {
        const same = opt.value !== '' && opt.value === from;
        opt.hidden = same;
        opt.disabled = same;
      });
      if (transferSelect.value !== '' && transferSelect.value === from) {
        transferSelect.value = '';
        if (transferNotice) transferNotice.hidden = false;
        return;
      }
      if (transferNotice) transferNotice.hidden = true;
    };
    transferSelect?.addEventListener('change', syncTransferOptions);

    // Wallet balances live inside the option labels ("Bank: 1.234,56 €"): the page
    // renders them server-side and this refresh keeps the numbers up to date.
    const balancesUrl = form.dataset.accountBalancesUrl || '';
    const optionTemplate = form.dataset.msgAccountOption || '';
    const applyBalances = (accounts) => {
      if (!accounts || !optionTemplate) return;
      [accountSelect, transferSelect].forEach((select) => {
        if (!select) return;
        [...select.options].forEach((opt) => {
          if (opt.value === '') return;
          const info = accounts[opt.value];
          if (!info || !info.formatted) return;
          const base = opt.dataset.label || info.label || opt.textContent;
          opt.textContent = optionTemplate.replace(':label', base).replace(':amount', String(info.formatted));
        });
      });
    };
    const loadBalances = async () => {
      if (!balancesUrl) return;
      try {
        const res = await fetch(balancesUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (res.ok) {
          const data = await res.json();
          if (data && typeof data === 'object' && data.accounts) {
            applyBalances(data.accounts);
          }
        }
      } catch (error) {
        /* offline: the labels keep the server-rendered balances */
      }
    };
    accountSelect?.addEventListener('change', () => {
      syncAccount();
      syncTransferOptions();
    });
    if (!categorySelect) {
      return;
    }

    // "Search among members" and the free-text counterparty are mutually exclusive.
    const syncMember = () => {
      const involved = !!memberToggle?.checked;
      setFieldsLocked(memberFields, !involved);
      setFieldsLocked(beneficiaryWrap, involved);
      if (memberSelect && !involved) {
        memberSelect.value = '';
      }
      if (involved && beneficiaryInput instanceof HTMLInputElement) {
        // The member replaces whatever counterparty was typed before: clear it, do not keep a
        // stale value hidden in the form (the server enforces the same rule).
        beneficiaryInput.value = '';
        hideBeneficiarySuggest();
      }
    };
    memberToggle?.addEventListener('change', syncMember);
    syncMember();

    // The document flag drives the whole “Documento” box: off = hidden and not submitted.
    const syncDocument = () => {
      setFieldsLocked(documentFields, !documentToggle?.checked);
    };
    documentToggle?.addEventListener('change', syncDocument);
    syncDocument();

    initTreasuryFileField(form);

    const sync = () => {
      const isNew = categorySelect.value === '__new__';
      categorySelect.hidden = isNew;
      if (categorySelect.previousElementSibling?.tagName === 'LABEL') {
        categorySelect.previousElementSibling.hidden = isNew;
      }
      if (newCategoryWrap) {
        newCategoryWrap.hidden = !isNew;
      }
      if (newCategoryInput) {
        newCategoryInput.required = !!isNew;
        if (!isNew) {
          newCategoryInput.value = '';
        }
      }
      if (isNew) {
        newCategoryInput?.classList.remove('category-attention');
        requestAnimationFrame(() => {
          newCategoryInput?.classList.add('category-attention');
          newCategoryInput?.focus();
        });
      }
    };
    categorySelect.addEventListener('change', sync);
    sync();

    // (no loan flag: “Gestione prestiti” reads the fixed categories of “Rapporti finanziari con i soci”)

    const syncDirection = () => {
      paintDirectionCards();
      const direction = currentDirection();
      const isExpense = direction === 'expense';
      const isTransfer = direction === 'transfer';
      // Income cannot be settled with expense-only methods (SEPA direct debit,
      // internal transfer, offset/refund): hide them from the select.
      const incomeExcluded = new Set(['sepa_direct_debit', 'internal_transfer', 'offset_compensation']);
      if (methodSelect instanceof HTMLSelectElement) {
        [...methodSelect.options].forEach((option) => {
          const hide = !isExpense && !isTransfer && incomeExcluded.has(option.value);
          option.hidden = hide;
          option.disabled = hide;
        });
        if (methodSelect.selectedOptions[0]?.hidden) {
          methodSelect.value = '';
        }
        [...methodSelect.querySelectorAll('optgroup')].forEach((group) => {
          group.hidden = [...group.querySelectorAll('option')].every((option) => option.hidden);
        });
      }
      form.querySelectorAll('[data-treasury-expense-fields]').forEach((block) => {
        setFieldsLocked(block, !isExpense);
      });
      const isInvoice = isExpense && !!invoiceToggle?.checked;
      form.querySelectorAll('[data-treasury-invoice-fields]').forEach((block) => {
        setFieldsLocked(block, !isInvoice);
      });
      // Internal transfer: only liquidity between two own wallets — no category, no document row, no payment method;
      // the account select becomes "From account" and a second "To account" wallet shows up.
      docsRows.forEach((row) => setFieldsLocked(row, isTransfer));
      if (isTransfer && categorySelect.value !== 'internal_transfer') {
        categorySelect.value = 'internal_transfer';
        sync();
      }
      setFieldsLocked(transferWrap, !isTransfer);
      if (transferSelect) {
        transferSelect.required = isTransfer;
      }
      syncAccount();
      syncTransferOptions();
      const accountLabel = accountWrap?.querySelector('.field-label');
      if (accountLabel && accountSelect) {
        accountLabel.textContent = isTransfer
          ? (accountSelect.dataset.labelTransfer || accountLabel.textContent)
          : (accountSelect.dataset.labelDefault || accountLabel.textContent);
      }
    };
    directionRadios.forEach((radio) => radio.addEventListener('change', syncDirection));
    invoiceToggle?.addEventListener('change', syncDirection);
    syncDirection();
    loadBalances();

    form.addEventListener('submit', async (event) => {
      if (form.dataset.confirmed === '1') {
        return;
      }
      const template = form.dataset.confirmTemplate || '';
      if (!template) {
        return;
      }
      event.preventDefault();

      const pdfInput = form.querySelector('input[name="invoice_pdf"]');
      const pdfFile = pdfInput?.files?.[0];
      const maxBytes = Number(form.dataset.maxUploadBytes || bodyMaxUploadBytes() || 0);
      const tooLargeMsg = form.dataset.msgUploadTooLarge || 'File troppo grande.';
      if (pdfFile && maxBytes > 0 && pdfFile.size > maxBytes) {
        await appConfirm(tooLargeMsg.replace(':max', String(Math.ceil(maxBytes / (1024 * 1024)))), { alert: true });
        return;
      }

      const message = formatTreasuryConfirmMessage(form, template);
      if (!(await appConfirm(message))) {
        return;
      }
      form.dataset.confirmed = '1';
      form.requestSubmit();
    });
  });
}

function bodyMaxUploadBytes() {
  const raw = document.body?.dataset?.maxUploadBytes || '';
  const n = Number(raw);
  return Number.isFinite(n) && n > 0 ? n : 0;
}

function initDocumentRowLinks(root = document) {
  root.querySelectorAll('tr.doc-row-editable[data-href], tr.clickable-row[data-href]').forEach((row) => {
    if (row.dataset.rowLinkBound === '1') return;
    // Drill-down rows are handled by initMovementsDialog(): they open the popup, not a new page.
    if (row.hasAttribute('data-movements-popup')) return;
    row.dataset.rowLinkBound = '1';
    const go = () => {
      const href = row.getAttribute('data-href') || '';
      if (href) window.location.href = href;
    };
    row.addEventListener('click', (event) => {
      if (!(event instanceof MouseEvent) || event.button !== 0) return;
      if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const target = event.target;
      if (target instanceof Element
        && target.closest('a, button, input, label, select, textarea, form, [data-stop-row-nav]')) {
        return;
      }
      go();
    });
    row.addEventListener('keydown', (event) => {
      if (event.key !== 'Enter' && event.key !== ' ') return;
      if (event.target !== row) return;
      event.preventDefault();
      go();
    });
  });
}

function initDocumentUpload(root = document) {
  const form = root.querySelector('[data-document-form]');
  if (!form) {
    return;
  }

  const input = form.querySelector('[data-doc-file-input]');
  const pathInput = form.querySelector('[data-doc-uploaded-path]');
  const mimeInput = form.querySelector('[data-doc-uploaded-mime]');
  const nameEl = form.querySelector('[data-doc-file-name]');
  const statusEl = form.querySelector('[data-doc-file-status]');
  const progressWrap = form.querySelector('[data-doc-file-progress]');
  const progressBar = form.querySelector('[data-doc-file-progress-bar]');
  const progressPct = form.querySelector('[data-doc-file-progress-pct]');
  const pickLabel = form.querySelector('[data-doc-pick-label]');
  const field = form.querySelector('[data-doc-file-field]');
  const uploadUrl = form.getAttribute('data-upload-url') || '';
  const msgIdle = form.getAttribute('data-msg-idle') || '';
  const msgBusy = form.getAttribute('data-msg-uploading') || '';
  const msgOk = form.getAttribute('data-msg-ok') || '';
  const msgFail = form.getAttribute('data-msg-fail') || '';
  const msgChange = form.getAttribute('data-msg-change') || '';
  const chooseLabel = pickLabel?.textContent || '';
  const csrf = form.querySelector('input[name="_token"]')?.value || '';

  if (!input || !uploadUrl) {
    return;
  }

  const categorySelect = form.querySelector('[data-doc-category]');
  const newCategoryWrap = form.querySelector('[data-doc-new-category]');
  const newCategoryInput = form.querySelector('[data-doc-new-category-input]');
  const syncCategory = () => {
    const isNew = categorySelect?.value === '__new__';
    if (categorySelect) categorySelect.hidden = isNew;
    if (categorySelect?.previousElementSibling?.tagName === 'LABEL') {
      categorySelect.previousElementSibling.hidden = isNew;
    }
    if (newCategoryWrap) {
      newCategoryWrap.hidden = !isNew;
    }
    if (newCategoryInput) {
      newCategoryInput.required = !!isNew;
      if (!isNew) {
        newCategoryInput.value = '';
      }
    }
    if (isNew) {
      newCategoryInput?.classList.remove('category-attention');
      requestAnimationFrame(() => {
        newCategoryInput?.classList.add('category-attention');
        newCategoryInput?.focus();
      });
    }
  };
  categorySelect?.addEventListener('change', syncCategory);
  syncCategory();

  // Dotted Dropzone: Drag the file (same input as "Click to Select").
  const dropzone = form.querySelector('[data-doc-dropzone]');
  if (dropzone) {
    const setDragging = (on) => dropzone.classList.toggle('is-dragging', on);
    ['dragenter', 'dragover'].forEach((evt) => {
      dropzone.addEventListener(evt, (event) => {
        event.preventDefault();
        setDragging(true);
      });
    });
    ['dragleave', 'dragend'].forEach((evt) => {
      dropzone.addEventListener(evt, () => setDragging(false));
    });
    dropzone.addEventListener('drop', (event) => {
      event.preventDefault();
      setDragging(false);
      const dropped = event.dataTransfer?.files;
      if (!dropped || dropped.length === 0) return;
      try {
        input.files = dropped;
      } catch (_err) {
        return;
      }
      input.dispatchEvent(new Event('change', { bubbles: true }));
    });
    dropzone.addEventListener('click', (event) => {
      if (event.target.closest('.doc-dropzone-pick')) return;
      input.click();
    });
  }

  // Automatic minutes numbering: "Minutes No. 01/2026".
  const numberInput = form.querySelector('[data-doc-number]');
  const numberWrap = form.querySelector('[data-doc-category-wrap]');
  const numberPattern = numberWrap?.getAttribute('data-doc-number-pattern') || '';
  let numberMap = {};
  try {
    numberMap = JSON.parse(numberWrap?.getAttribute('data-doc-number-map') || '{}') || {};
  } catch (_err) {
    numberMap = {};
  }
  const buildNumber = (category) => {
    const seq = Number(numberMap[category] || 0);
    if (!seq || !numberPattern) return '';
    return numberPattern
      .replace('%02d', String(seq).padStart(2, '0'))
      .replace('%s', String(new Date().getFullYear()));
  };
  const isSuggestedNumber = (value) => Object.keys(numberMap).some((key) => value === buildNumber(key));
  const syncNumber = () => {
    if (!numberInput || !numberPattern) return;
    const suggestion = buildNumber(categorySelect?.value || '');
    if (suggestion === '') return;
    const current = (numberInput.value || '').trim();
    if (current === '' || isSuggestedNumber(current)) {
      numberInput.value = suggestion;
    }
  };
  if (numberInput) {
    categorySelect?.addEventListener('change', syncNumber);
    syncNumber();
  }

  const setProgress = (pct, visible) => {
    if (progressWrap) {
      progressWrap.hidden = !visible;
    }
    const clamped = Math.max(0, Math.min(100, Math.round(pct)));
    if (progressBar) {
      progressBar.style.width = `${clamped}%`;
    }
    if (progressPct) {
      progressPct.textContent = `${clamped}%`;
    }
  };

  const setState = (state, name = '', statusOverride = '') => {
    field?.classList.remove('is-idle', 'is-uploading', 'is-uploaded', 'is-error');
    field?.classList.add(`is-${state}`);
    if (nameEl) {
      nameEl.textContent = name;
      nameEl.hidden = name === '';
    }
    if (statusEl) {
      if (statusOverride) statusEl.textContent = statusOverride;
      else if (state === 'uploading') statusEl.textContent = msgBusy;
      else if (state === 'uploaded') statusEl.textContent = msgOk;
      else if (state === 'error') statusEl.textContent = msgFail;
      else statusEl.textContent = msgIdle;
    }
    if (pickLabel) {
      pickLabel.textContent = state === 'uploaded' && msgChange ? msgChange : chooseLabel;
    }
    if (state !== 'uploading') {
      setProgress(state === 'uploaded' ? 100 : 0, false);
    }
  };

  const uploadWithProgress = (body) => new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open('POST', uploadUrl, true);
    xhr.withCredentials = true;
    xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
    xhr.setRequestHeader('Accept', 'application/json');
    xhr.upload.addEventListener('progress', (event) => {
      if (!event.lengthComputable) {
        return;
      }
      const pct = (event.loaded / event.total) * 100;
      setProgress(pct, true);
      if (statusEl) {
        statusEl.textContent = `${msgBusy} ${Math.round(pct)}%`;
      }
    });
    xhr.addEventListener('load', () => {
      let data = {};
      try {
        data = JSON.parse(xhr.responseText || '{}');
      } catch (_err) {
        data = {};
      }
      resolve({ ok: xhr.status >= 200 && xhr.status < 300, status: xhr.status, data });
    });
    xhr.addEventListener('error', () => reject(new Error('network')));
    xhr.addEventListener('abort', () => reject(new Error('abort')));
    xhr.send(body);
  });

  input.addEventListener('change', async () => {
    const file = input.files && input.files[0];
    if (!file) {
      if (pathInput) pathInput.value = '';
      if (mimeInput) mimeInput.value = '';
      setState('idle');
      return;
    }

    setState('uploading', file.name);
    setProgress(0, true);
    const body = new FormData();
    body.append('document_file', file);
    if (csrf) {
      body.append('_token', csrf);
    }

    try {
      const res = await uploadWithProgress(body);
      if (!res.ok || !res.data.ok) {
        if (pathInput) pathInput.value = '';
        if (mimeInput) mimeInput.value = '';
        let errMsg = res.data && res.data.error ? String(res.data.error) : msgFail;
        if (res.status === 413) {
          errMsg = form.getAttribute('data-msg-too-large') || errMsg;
        }
        setState('error', file.name, errMsg);
        return;
      }
      if (pathInput) pathInput.value = String(res.data.path || '');
      if (mimeInput) mimeInput.value = String(res.data.mime || '');
      setProgress(100, true);
      setState('uploaded', String(res.data.name || file.name));
      // Clear native input so a re-submit does not re-upload; path is already stored.
      input.value = '';
    } catch (_err) {
      if (pathInput) pathInput.value = '';
      if (mimeInput) mimeInput.value = '';
      setState('error', file.name);
    }
  });
}

function initComponentCards(root = document) {
  const rows = Array.from(root.querySelectorAll('.setup-component-row'));
  if (rows.length === 0) {
    return;
  }

  const sync = (row) => {
    const input = row.querySelector('input[type="checkbox"]');
    if (!input) {
      return;
    }
    row.classList.toggle('is-selected', !!input.checked);
  };

  rows.forEach((row) => {
    const input = row.querySelector('input[type="checkbox"]');
    if (!input) {
      return;
    }
    sync(row);
    input.addEventListener('change', () => sync(row));
    row.addEventListener('click', () => {
      window.setTimeout(() => sync(row), 0);
    });
  });
}

function initConfigAccordions() {
  const root = document.querySelector('[data-config-accordions]');
  if (!root) {
    return;
  }

  // Grouped macro-area navigation (settings) owns switching and hash logic.
  if (document.querySelector('[data-settings-nav]')) {
    return;
  }

  const panels = Array.from(root.querySelectorAll('[data-config-accordion]'));
  if (panels.length === 0) {
    return;
  }

  const openFromHash = () => {
    let hash = (location.hash || '').replace(/^#/, '');
    if (!hash) {
      panels.forEach((el) => {
        el.open = false;
      });
      return;
    }
    if (hash === 'plugins') {
      hash = 'components';
      if (location.hash !== '#components') {
        history.replaceState(null, '', '#components');
      }
    }
    const target = panels.find((el) => el.id === hash);
    panels.forEach((el) => {
      el.open = el === target;
    });
    if (target) {
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  };

  openFromHash();
  window.addEventListener('hashchange', openFromHash);

  panels.forEach((panel) => {
    panel.addEventListener('toggle', () => {
      if (!panel.open) {
        return;
      }
      panels.forEach((other) => {
        if (other !== panel) {
          other.open = false;
        }
      });
      if (panel.id && location.hash !== `#${panel.id}`) {
        history.replaceState(null, '', `#${panel.id}`);
      }
    });
  });
}

function initSettingsNav() {
  const nav = document.querySelector('[data-settings-nav]');
  const root = document.querySelector('[data-config-accordions]');
  if (!nav || !root) return;

  const groups = Array.from(nav.querySelectorAll('[data-settings-nav-item]'));
  const links = Array.from(nav.querySelectorAll('[data-settings-nav-link]'));
  const panels = Array.from(root.querySelectorAll('[data-config-accordion]'));
  if (groups.length === 0 || panels.length === 0) return;

  const groupOf = (panel) => String(panel.getAttribute('data-settings-group') || '');
  const panelById = (id) => panels.find((panel) => panel.id === id) || null;
  const subListOf = (group) => {
    const item = groups.find((entry) => String(entry.getAttribute('data-settings-nav-item') || '') === group);
    const controls = item ? String(item.getAttribute('aria-controls') || '') : '';
    return controls !== '' ? document.getElementById(controls) : null;
  };

  // Items: only one macro-area is open at a time (its sub-list is expanded).
  const setActiveGroup = (group) => {
    groups.forEach((item) => {
      const on = String(item.getAttribute('data-settings-nav-item') || '') === group;
      item.setAttribute('aria-selected', on ? 'true' : 'false');
      item.setAttribute('aria-expanded', on ? 'true' : 'false');
      item.setAttribute('tabindex', on ? '0' : '-1');
    });
    groups.forEach((item) => {
      const key = String(item.getAttribute('data-settings-nav-item') || '');
      const sub = subListOf(key);
      if (sub instanceof HTMLElement) sub.hidden = key !== group;
    });
  };

  const markActiveLink = (panelId) => {
    links.forEach((link) => {
      const on = String(link.getAttribute('data-settings-nav-link') || '') === panelId;
      link.classList.toggle('is-active', on);
      if (on) {
        link.setAttribute('aria-current', 'true');
      } else {
        link.removeAttribute('aria-current');
      }
    });
  };

  // Sottovoci: exactly one section is visible, so the right pane stays readable.
  const showPanel = (panel, scroll = true) => {
    if (!(panel instanceof HTMLElement)) return;
    setActiveGroup(groupOf(panel));
    panels.forEach((entry) => {
      entry.hidden = entry !== panel;
    });
    if (panel instanceof HTMLDetailsElement) panel.open = true;
    markActiveLink(panel.id);
    if (panel.id && location.hash !== `#${panel.id}`) {
      history.replaceState(null, '', `#${panel.id}`);
    }
    if (scroll) {
      // Keep the page header in sight: scroll only when the section is out of view.
      panel.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
    }
  };

  const showGroup = (group, scroll = true) => {
    const first = panels.find((panel) => groupOf(panel) === group);
    if (first) {
      showPanel(first, scroll);
    } else {
      setActiveGroup(group);
    }
  };

  groups.forEach((item) => {
    item.addEventListener('click', () => {
      showGroup(String(item.getAttribute('data-settings-nav-item') || ''), true);
    });
  });
  links.forEach((link) => {
    link.addEventListener('click', () => {
      const panel = panelById(String(link.getAttribute('data-settings-nav-link') || ''));
      if (panel) showPanel(panel, true);
    });
  });

  panels.forEach((panel) => {
    panel.addEventListener('toggle', () => {
      if (!panel.open || !panel.id) return;
      if (location.hash !== `#${panel.id}`) {
        history.replaceState(null, '', `#${panel.id}`);
      }
    });
  });

  const syncFromHash = (initial = false) => {
    const hash = (location.hash || '').replace(/^#/, '');
    const target = hash !== '' ? panelById(hash) : null;
    if (target) {
      showPanel(target, !initial);
      return;
    }
    const firstGroup = String(groups[0].getAttribute('data-settings-nav-item') || '');
    showGroup(firstGroup, false);
  };

  // Search mode hides/shows panels on its own: restore the single-section view
  // when the query is cleared.
  document.addEventListener('settings:restore-view', () => syncFromHash(false));

  syncFromHash(true);
  window.addEventListener('hashchange', () => syncFromHash(false));
}

function initSettingsRail() {
  const layout = document.querySelector('.config-layout[data-settings-nav]');
  const toggle = layout?.querySelector('[data-config-rail-toggle]');
  if (!(layout instanceof HTMLElement) || !(toggle instanceof HTMLElement)) {
    return;
  }
  const storageKey = 'socly_settings_rail';
  const desktop = window.matchMedia('(min-width: 901px)');
  const labelCollapse = toggle.getAttribute('data-label-collapse') || '';
  const labelExpand = toggle.getAttribute('data-label-expand') || '';

  const readStored = () => {
    try {
      return window.localStorage.getItem(storageKey) === '1';
    } catch (err) {
      return false;
    }
  };

  let rail = readStored();

  const paint = () => {
    const active = rail && desktop.matches;
    layout.classList.toggle('is-config-rail', active);
    toggle.setAttribute('aria-expanded', active ? 'false' : 'true');
    toggle.setAttribute('aria-label', active ? labelExpand : labelCollapse);
    if (active && labelExpand !== '') {
      toggle.title = labelExpand;
    } else if (labelCollapse !== '') {
      toggle.title = labelCollapse;
    }
    // The rail hides the search field: drop a leftover query so the sections are not stuck
    // in “search” mode (the search module restores the normal view on input).
    if (active) {
      const input = layout.querySelector('[data-settings-search]');
      if (input instanceof HTMLInputElement && input.value !== '') {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
      }
    }
  };

  toggle.addEventListener('click', () => {
    rail = !layout.classList.contains('is-config-rail');
    try {
      window.localStorage.setItem(storageKey, rail ? '1' : '0');
    } catch (err) {
      // Private mode / storage disabled: the rail still works for this page.
    }
    paint();
  });

  // Below 901px the index is a horizontal strip: never keep it as a rail.
  if (typeof desktop.addEventListener === 'function') {
    desktop.addEventListener('change', paint);
  } else if (typeof desktop.addListener === 'function') {
    desktop.addListener(paint);
  }

  paint();
}

function initDemoBannerCompact() {
  const banner = document.querySelector('[data-demo-banner]');
  if (!(banner instanceof HTMLElement)) return;
  const sync = () => {
    banner.classList.toggle('is-compact', window.scrollY > 24);
  };
  sync();
  window.addEventListener('scroll', sync, { passive: true });
}

/* Copy a chart card as a PNG image: clipboard first, download as fallback (HTTP / old browsers). */
async function copyChartToPng(panel, name) {
  const canvas = panel.querySelector('.chart-frame canvas') || panel.querySelector('canvas');
  if (!(canvas instanceof HTMLCanvasElement) || canvas.width === 0 || canvas.height === 0) {
    return 'failed';
  }
  // Export at the canvas backing-store resolution (device pixel ratio included) on a solid
  // background, with the card title on top so the image is self-explanatory once pasted.
  const scale = canvas.clientWidth > 0 ? canvas.width / canvas.clientWidth : (window.devicePixelRatio || 1);
  const padding = Math.round(14 * scale);
  const titleEl = panel.querySelector('.section-title');
  const title = titleEl instanceof HTMLElement ? (titleEl.textContent || '').trim() : '';
  const titleStyle = titleEl instanceof HTMLElement ? window.getComputedStyle(titleEl) : null;
  const titleSize = titleStyle ? Math.max(12, Math.round((Number.parseFloat(titleStyle.fontSize) || 16) * scale)) : 0;
  const titleSpace = title !== '' ? titleSize + Math.round(10 * scale) : 0;

  const image = document.createElement('canvas');
  image.width = canvas.width + padding * 2;
  image.height = canvas.height + padding * 2 + titleSpace;
  const ctx = image.getContext('2d');
  if (!ctx) return 'failed';

  const panelStyle = window.getComputedStyle(panel);
  const background = panelStyle.backgroundColor && panelStyle.backgroundColor !== 'rgba(0, 0, 0, 0)'
    ? panelStyle.backgroundColor
    : '#ffffff';
  ctx.fillStyle = background;
  ctx.fillRect(0, 0, image.width, image.height);
  if (title !== '' && titleStyle) {
    ctx.fillStyle = titleStyle.color || '#142a28';
    ctx.font = `${titleStyle.fontWeight || 700} ${titleSize}px ${titleStyle.fontFamily || 'Manrope, sans-serif'}`;
    ctx.textBaseline = 'top';
    ctx.fillText(title, padding, padding, image.width - padding * 2);
  }
  ctx.drawImage(canvas, padding, padding + titleSpace);

  let blob = null;
  try {
    blob = await new Promise((resolve) => image.toBlob(resolve, 'image/png'));
  } catch {
    // Tainted canvas (cross-origin pixels): nothing we can safely export.
    blob = null;
  }
  if (!blob) return 'failed';

  const clipboard = navigator.clipboard;
  if (clipboard && typeof window.ClipboardItem === 'function' && typeof clipboard.write === 'function') {
    try {
      await clipboard.write([new ClipboardItem({ 'image/png': blob })]);
      return 'copied';
    } catch {
      // Clipboard blocked or page not on HTTPS: fall back to a file download.
    }
  }
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = `${String(name || 'chart').replace(/[^a-z0-9]+/gi, '-').replace(/^-+|-+$/g, '').toLowerCase() || 'chart'}.png`;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 2000);
  return 'downloaded';
}

function initWidgetLayouts() {
  const groups = [...document.querySelectorAll('[data-widget-context]')];
  if (groups.length === 0) return;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const managers = new Map([...document.querySelectorAll('[data-widget-manager]')]
    .map((el) => [el.getAttribute('data-widget-manager'), el]));

  groups.forEach((group) => {
    if (!(group instanceof HTMLElement)) return;
    const context = group.getAttribute('data-widget-context') || '';
    const manager = managers.get(context);
    if (context === '' || !(manager instanceof HTMLElement)) return;
    const list = manager.querySelector('[data-widget-list]');
    const items = list ? [...list.querySelectorAll('[data-widget-item]')] : [];
    if (!list || items.length === 0) return;
    const panels = new Map([...group.querySelectorAll('[data-chart-widget]')]
      .map((el) => [el.getAttribute('data-chart-widget'), el]));
    let layout = {};
    try {
      layout = JSON.parse(group.getAttribute('data-widget-layout') || '{}') || {};
    } catch {
      layout = {};
    }
    const ids = items.map((li) => li.getAttribute('data-widget-item') || '');
    const itemsById = new Map(items.map((li) => [li.getAttribute('data-widget-item') || '', li]));
    const savedOrder = Array.isArray(layout.order) ? layout.order : [];
    let order = savedOrder.filter((id) => ids.includes(id) && panels.has(id));
    ids.forEach((id) => {
      if (!order.includes(id)) order.push(id);
    });
    const hidden = new Set((Array.isArray(layout.hidden) ? layout.hidden : []).filter((id) => panels.has(id)));
    // Saved grid width per widget: 1, 2 or 3 columns of the charts grid.
    const sizes = {};
    const savedSizes = layout && typeof layout.sizes === 'object' && layout.sizes !== null ? layout.sizes : {};
    Object.keys(savedSizes).forEach((id) => {
      const value = Number.parseInt(String(savedSizes[id]), 10);
      if (panels.has(id) && Number.isFinite(value) && value >= 1 && value <= 3) {
        sizes[id] = value;
      }
    });

    const defaultSize = (id) => {
      const panel = panels.get(id);
      return panel instanceof HTMLElement && panel.classList.contains('chart-panel-wide') ? 3 : 1;
    };
    const sizeOf = (id) => sizes[id] || defaultSize(id);

    const apply = () => {
      order.forEach((id, index) => {
        const panel = panels.get(id);
        if (panel) {
          panel.style.order = String(index);
          panel.hidden = hidden.has(id);
          const size = sizeOf(id);
          panel.dataset.chartSize = String(size);
          const widthBtn = panel.querySelector('[data-chart-width]');
          if (widthBtn instanceof HTMLElement) widthBtn.textContent = `${size}/3`;
        }
        const li = itemsById.get(id);
        if (li) {
          list.appendChild(li);
          const cb = li.querySelector('[data-widget-visible]');
          if (cb instanceof HTMLInputElement) cb.checked = !hidden.has(id);
          const widthBtn = li.querySelector('[data-widget-width]');
          if (widthBtn instanceof HTMLElement) widthBtn.textContent = `${sizeOf(id)}/3`;
        }
      });
      // Non-widget panels (e.g. the “top months” table) stay after the charts.
      const tail = order.length + 1;
      [...group.children].forEach((child, index) => {
        if (child instanceof HTMLElement
          && child.classList.contains('chart-panel')
          && !child.hasAttribute('data-chart-widget')) {
          child.style.order = String(tail + index);
        }
      });
    };
    // apply() is called after the in-card controls are mounted.

    const setSize = (id, size) => {
      const next = Math.max(1, Math.min(3, size));
      if (next === defaultSize(id)) {
        delete sizes[id];
      } else {
        sizes[id] = next;
      }
      apply();
      // Chart.js re-measures the canvas once the card has its new width.
      window.setTimeout(() => window.dispatchEvent(new Event('resize')), 60);
    };

    const save = () => {
      const body = new URLSearchParams();
      body.set('context', context);
      order.forEach((id) => body.append('order[]', id));
      [...hidden].forEach((id) => body.append('hidden[]', id));
      Object.keys(sizes).forEach((id) => body.set(`sizes[${id}]`, String(sizes[id])));
      fetch(group.getAttribute('data-widget-save-url') || '/api/widgets/layout', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': csrf,
        },
        body: body.toString(),
      }).catch(() => {
        // Offline/expired session: the layout already applied in this page.
      });
    };

    let saveTimer = null;
    const queueSave = () => {
      window.clearTimeout(saveTimer);
      saveTimer = window.setTimeout(save, 350);
    };

    const move = (id, direction) => {
      const index = order.indexOf(id);
      const target = index + direction;
      if (index < 0 || target < 0 || target >= order.length) return;
      [order[index], order[target]] = [order[target], order[index]];
      apply();
      queueSave();
    };

    const setHidden = (id, visible) => {
      if (visible) {
        hidden.delete(id);
      } else {
        hidden.add(id);
      }
      apply();
      queueSave();
      if (visible) {
        window.setTimeout(() => window.dispatchEvent(new Event('resize')), 60);
      }
    };

    const labels = {
      drag: manager.dataset.msgDrag || 'Drag to move',
      hide: manager.dataset.msgHide || 'Hide chart',
      up: manager.dataset.msgUp || 'Move up',
      down: manager.dataset.msgDown || 'Move down',
      width: manager.dataset.msgWidth || 'Chart width',
      copy: manager.dataset.msgCopy || 'Copy chart as PNG',
      copied: manager.dataset.msgCopied || 'Chart copied',
      downloaded: manager.dataset.msgDownloaded || 'PNG downloaded',
      copyFailed: manager.dataset.msgCopyFailed || 'Copy failed',
    };
    const iconDrag = '<svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><circle cx="7" cy="4" r="1.4"/><circle cx="13" cy="4" r="1.4"/><circle cx="7" cy="10" r="1.4"/><circle cx="13" cy="10" r="1.4"/><circle cx="7" cy="16" r="1.4"/><circle cx="13" cy="16" r="1.4"/></svg>';
    const iconUp = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5-5 5 5"/></svg>';
    const iconDown = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 8l5 5 5-5"/></svg>';
    const iconCopy = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V6a2 2 0 0 1 2-2h9"/></svg>';
    const iconCheck = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 10.5l4 4 8-8"/></svg>';
    const iconAlert = '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 5.5v6"/><circle cx="10" cy="15" r="1"/></svg>';
    const iconHide = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18"/><path d="M10.6 5.1A11 11 0 0 1 12 5c5 0 9 4.5 9 7 0 .8-.5 1.9-1.4 3"/><path d="M6.2 6.2C3.8 7.8 2 10.2 2 12c0 2.5 4 7 10 7 1.5 0 2.9-.4 4.1-1"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
    const controlsHtml = `
      <button type="button" class="chart-widget-btn chart-widget-drag" draggable="true" data-chart-drag aria-label="${escapeHtml(labels.drag)}" title="${escapeHtml(labels.drag)}">${iconDrag}</button>
      <button type="button" class="chart-widget-btn" data-chart-up aria-label="${escapeHtml(labels.up)}" title="${escapeHtml(labels.up)}">${iconUp}</button>
      <button type="button" class="chart-widget-btn" data-chart-down aria-label="${escapeHtml(labels.down)}" title="${escapeHtml(labels.down)}">${iconDown}</button>
      <button type="button" class="chart-widget-btn" data-chart-hide aria-label="${escapeHtml(labels.hide)}" title="${escapeHtml(labels.hide)}">${iconHide}</button>`;

    // Number of columns the charts grid currently shows (3 desktop, 2 medium, 1 mobile).
    const gridColumnCount = () => {
      const columns = (window.getComputedStyle(group).gridTemplateColumns || '').trim();
      if (columns === '' || columns === 'none') return 1;
      return Math.max(1, Math.min(3, columns.split(/\s+/).length));
    };

    let draggingId = '';
    let dragChanged = false;
    // The grid stays visible while the “manage charts” panel is open (edit mode).
    const clearDragState = () => {
      if (!manager.open) group.classList.remove('is-grid-active');
      group.querySelectorAll('.chart-panel').forEach((panel) => {
        panel.classList.remove('is-dragging', 'is-drop-target');
      });
    };
    manager.addEventListener('toggle', () => {
      group.classList.toggle('is-grid-active', manager.open);
    });
    // Live reorder while dragging: the grid shows the result before the drop.
    const moveTo = (dragged, target, after) => {
      const from = order.indexOf(dragged);
      if (from < 0 || dragged === target) return;
      const [current] = order.splice(from, 1);
      const targetIndex = order.indexOf(target);
      if (targetIndex < 0) {
        order.splice(from, 0, current);
        return;
      }
      const to = after ? targetIndex + 1 : targetIndex;
      if (to === from) {
        order.splice(from, 0, current);
        return;
      }
      order.splice(to, 0, current);
      dragChanged = true;
      apply();
    };

    panels.forEach((panel, id) => {
      if (!(panel instanceof HTMLElement) || panel.dataset.chartControls === '1') return;
      panel.dataset.chartControls = '1';
      const controls = document.createElement('div');
      controls.className = 'chart-widget-controls';
      controls.innerHTML = controlsHtml;
      panel.appendChild(controls);
      // Bottom-right tools: grid width (1/3 - 2/3 - 3/3) and the drag-to-resize handle.
      const resizeTools = document.createElement('div');
      resizeTools.className = 'chart-widget-resize-tools';
      const hasChartCanvas = panel.querySelector('canvas') instanceof HTMLCanvasElement;
      resizeTools.innerHTML = `
        ${hasChartCanvas ? `<button type="button" class="chart-widget-btn" data-chart-copy aria-label="${escapeHtml(labels.copy)}" title="${escapeHtml(labels.copy)}">${iconCopy}</button>` : ''}
        <button type="button" class="chart-widget-btn chart-widget-width" data-chart-width aria-label="${escapeHtml(labels.width)}" title="${escapeHtml(labels.width)}">1/3</button>
        <span class="chart-widget-resize" data-chart-resize aria-hidden="true"></span>`;
      panel.appendChild(resizeTools);
      controls.querySelector('[data-chart-hide]')?.addEventListener('click', () => setHidden(id, false));
      controls.querySelector('[data-chart-up]')?.addEventListener('click', () => move(id, -1));
      controls.querySelector('[data-chart-down]')?.addEventListener('click', () => move(id, 1));
      resizeTools.querySelector('[data-chart-width]')?.addEventListener('click', () => {
        setSize(id, sizeOf(id) >= 3 ? 1 : sizeOf(id) + 1);
        queueSave();
      });

      // Copy the chart as PNG: the button flashes a check (copied/downloaded) or an alert.
      const copyButton = resizeTools.querySelector('[data-chart-copy]');
      copyButton?.addEventListener('click', async () => {
        if (!(copyButton instanceof HTMLButtonElement) || copyButton.dataset.busy === '1') return;
        copyButton.dataset.busy = '1';
        const result = await copyChartToPng(panel, `${context}-${id}`);
        const ok = result !== 'failed';
        const label = result === 'copied' ? labels.copied : (result === 'downloaded' ? labels.downloaded : labels.copyFailed);
        copyButton.classList.toggle('is-copied', ok);
        copyButton.classList.toggle('is-failed', !ok);
        copyButton.innerHTML = ok ? iconCheck : iconAlert;
        copyButton.setAttribute('title', label);
        copyButton.setAttribute('aria-label', label);
        window.setTimeout(() => {
          delete copyButton.dataset.busy;
          copyButton.classList.remove('is-copied', 'is-failed');
          copyButton.innerHTML = iconCopy;
          copyButton.setAttribute('title', labels.copy);
          copyButton.setAttribute('aria-label', labels.copy);
        }, 1800);
      });

      const resizeHandle = resizeTools.querySelector('[data-chart-resize]');
      resizeHandle?.addEventListener('pointerdown', (event) => {
        if (!(event instanceof PointerEvent) || event.button !== 0) return;
        event.preventDefault();
        const columns = gridColumnCount();
        const styles = window.getComputedStyle(group);
        const gap = Number.parseFloat(styles.columnGap || styles.gap || '0') || 0;
        const groupWidth = group.getBoundingClientRect().width;
        const columnStep = (groupWidth - gap * (columns - 1)) / columns + gap;
        const startX = event.clientX;
        const startSize = sizeOf(id);
        panel.classList.add('is-resizing');
        group.classList.add('is-grid-active');
        if (resizeHandle instanceof HTMLElement) resizeHandle.setPointerCapture(event.pointerId);
        const onMove = (moveEvent) => {
          const steps = Math.round((moveEvent.clientX - startX) / Math.max(1, columnStep));
          const next = Math.max(1, Math.min(3, startSize + steps));
          if (next !== sizeOf(id)) setSize(id, next);
        };
        const onEnd = () => {
          resizeHandle.removeEventListener('pointermove', onMove);
          resizeHandle.removeEventListener('pointerup', onEnd);
          resizeHandle.removeEventListener('pointercancel', onEnd);
          panel.classList.remove('is-resizing');
          if (!manager.open) group.classList.remove('is-grid-active');
          queueSave();
        };
        resizeHandle.addEventListener('pointermove', onMove);
        resizeHandle.addEventListener('pointerup', onEnd);
        resizeHandle.addEventListener('pointercancel', onEnd);
      });
      const handle = controls.querySelector('[data-chart-drag]');
      handle?.addEventListener('dragstart', (event) => {
        if (!(event instanceof DragEvent) || !event.dataTransfer) return;
        draggingId = id;
        dragChanged = false;
        panel.classList.add('is-dragging');
        group.classList.add('is-grid-active');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', id);
        try {
          event.dataTransfer.setDragImage(panel, 24, 24);
        } catch {
          // Some browsers refuse custom drag images: the default is fine.
        }
      });
      handle?.addEventListener('dragend', () => {
        clearDragState();
        draggingId = '';
        if (dragChanged) {
          dragChanged = false;
          queueSave();
        }
      });
      panel.addEventListener('dragover', (event) => {
        event.preventDefault();
        if (!draggingId || draggingId === id) return;
        panel.classList.add('is-drop-target');
        const rect = panel.getBoundingClientRect();
        moveTo(draggingId, id, event.clientX > rect.left + rect.width / 2);
      });
      panel.addEventListener('dragleave', () => panel.classList.remove('is-drop-target'));
      panel.addEventListener('drop', (event) => {
        if (!(event instanceof DragEvent) || !event.dataTransfer) return;
        event.preventDefault();
        panel.classList.remove('is-drop-target');
        if (dragChanged) {
          dragChanged = false;
          queueSave();
        }
      });
    });

    apply();


    items.forEach((li) => {
      const id = li.getAttribute('data-widget-item') || '';
      const cb = li.querySelector('[data-widget-visible]');
      if (cb instanceof HTMLInputElement) {
        cb.addEventListener('change', () => setHidden(id, cb.checked));
      }
      li.querySelector('[data-widget-up]')?.addEventListener('click', () => move(id, -1));
      li.querySelector('[data-widget-down]')?.addEventListener('click', () => move(id, 1));
      li.querySelector('[data-widget-width]')?.addEventListener('click', () => {
        setSize(id, sizeOf(id) >= 3 ? 1 : sizeOf(id) + 1);
        queueSave();
      });
      li.addEventListener('dragstart', (event) => {
        if (!(event instanceof DragEvent) || !event.dataTransfer) return;
        li.classList.add('is-dragging');
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', id);
      });
      li.addEventListener('dragend', () => li.classList.remove('is-dragging'));
      li.addEventListener('dragover', (event) => {
        event.preventDefault();
        li.classList.add('is-drop-target');
      });
      li.addEventListener('dragleave', () => li.classList.remove('is-drop-target'));
      li.addEventListener('drop', (event) => {
        if (!(event instanceof DragEvent) || !event.dataTransfer) return;
        event.preventDefault();
        li.classList.remove('is-drop-target');
        const dragged = event.dataTransfer.getData('text/plain') || '';
        const from = order.indexOf(dragged);
        const to = order.indexOf(id);
        if (!dragged || dragged === id || from < 0 || to < 0) return;
        order.splice(from, 1);
        order.splice(to, 0, dragged);
        apply();
        queueSave();
      });
    });

    document.addEventListener('click', (event) => {
      if (manager.open && event.target instanceof Node && !manager.contains(event.target)) {
        manager.open = false;
      }
    });
  });
}

function initDashboardMoreToggles() {
  const container = document.querySelector('.dashboard-tabs');
  if (!(container instanceof HTMLElement)) return;
  const labels = {
    statsShow: container.dataset.msgStatsShow || 'Show all statistics',
    statsLess: container.dataset.msgStatsLess || 'Show fewer statistics',
    chartsShow: container.dataset.msgChartsShow || 'Show all charts',
    chartsLess: container.dataset.msgChartsLess || 'Show fewer charts',
  };
  const bind = (group, showLabel, lessLabel, hiddenSelector) => {
    if (!(group instanceof HTMLElement) || group.dataset.moreToggleBound === '1') return;
    if (!group.querySelector(hiddenSelector)) return;
    group.dataset.moreToggleBound = '1';
    group.classList.add('is-collapsible');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'dashboard-more-toggle';
    btn.setAttribute('aria-expanded', 'false');
    btn.textContent = showLabel;
    btn.addEventListener('click', () => {
      const expanded = group.classList.toggle('is-expanded');
      btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      btn.textContent = expanded ? lessLabel : showLabel;
      // Charts hidden with display:none need a resize once revealed.
      if (expanded) {
        window.setTimeout(() => window.dispatchEvent(new Event('resize')), 80);
      }
    });
    group.insertAdjacentElement('afterend', btn);
  };
  container.querySelectorAll('.stats').forEach((group) => {
    bind(group, labels.statsShow, labels.statsLess, '.stat:nth-child(n + 4)');
  });
  container.querySelectorAll('.charts').forEach((group) => {
    bind(group, labels.chartsShow, labels.chartsLess, '.chart-panel:not(.chart-panel-primary)');
  });
}

function initDashboardTabs() {
  const root = document.querySelector('[data-dashboard-tabs]');
  if (!root) {
    return;
  }
  const tabs = Array.from(root.querySelectorAll('[data-dashboard-tab]'));
  const panels = Array.from(root.querySelectorAll('[data-dashboard-panel]'));
  if (tabs.length === 0 || panels.length === 0) {
    return;
  }

  const validIds = new Set(tabs.map((tab) => tab.getAttribute('data-dashboard-tab')));
  const defaultTab = root.getAttribute('data-default-tab') || tabs[0].getAttribute('data-dashboard-tab');
  const tablist = root.querySelector('[data-dashboard-tablist]') || root.querySelector('.dashboard-tablist');
  const tablistWrap = root.querySelector('[data-dashboard-tablist-wrap]');
  const prevBtn = root.querySelector('[data-dashboard-tablist-prev]');
  const nextBtn = root.querySelector('[data-dashboard-tablist-next]');

  const syncTablistOverflow = () => {
    if (!tablist || !tablistWrap) {
      return;
    }
    const maxScroll = Math.max(0, tablist.scrollWidth - tablist.clientWidth);
    const canScroll = maxScroll > 4;
    const atStart = tablist.scrollLeft <= 10;
    const atEnd = tablist.scrollLeft >= maxScroll - 10;
    tablistWrap.classList.toggle('is-scrollable', canScroll);
    tablistWrap.classList.toggle('is-fade-start', canScroll && !atStart);
    tablistWrap.classList.toggle('is-fade-end', canScroll && !atEnd);
    if (prevBtn) {
      prevBtn.hidden = !(canScroll && !atStart);
    }
    if (nextBtn) {
      nextBtn.hidden = !(canScroll && !atEnd);
    }
  };

  const scrollTablistBy = (direction) => {
    if (!tablist) {
      return;
    }
    const amount = Math.max(120, Math.round(tablist.clientWidth * 0.55)) * direction;
    tablist.scrollBy({ left: amount, behavior: 'smooth' });
  };

  if (tablist) {
    tablist.addEventListener('scroll', () => {
      window.requestAnimationFrame(syncTablistOverflow);
    }, { passive: true });
  }
  prevBtn?.addEventListener('click', () => scrollTablistBy(-1));
  nextBtn?.addEventListener('click', () => scrollTablistBy(1));
  window.addEventListener('resize', () => {
    window.requestAnimationFrame(syncTablistOverflow);
  }, { passive: true });

  const activate = (id, { updateHash = true, animateEnter = true } = {}) => {
    if (!validIds.has(id)) {
      id = defaultTab;
    }
    tabs.forEach((tab) => {
      const selected = tab.getAttribute('data-dashboard-tab') === id;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      if (selected) {
        // Scroll only when the tab is actually cut off: this keeps the first
        // item (“Members”) fully visible at scrollLeft 0 on mobile.
        const pad = 18;
        const tabRect = tab.getBoundingClientRect();
        const listRect = tablist ? tablist.getBoundingClientRect() : null;
        if (listRect) {
          if (tabRect.left < listRect.left + pad) {
            tablist.scrollBy({ left: tabRect.left - listRect.left - pad, behavior: 'smooth' });
          } else if (tabRect.right > listRect.right - pad) {
            tablist.scrollBy({ left: tabRect.right - listRect.right + pad, behavior: 'smooth' });
          }
        }
      }
    });
    panels.forEach((panel) => {
      const match = panel.getAttribute('data-dashboard-panel') === id;
      panel.hidden = !match;
    });
    if (updateHash) {
      const nextHash = `#tab-${id}`;
      if (location.hash !== nextHash) {
        history.replaceState(null, '', nextHash);
      }
    }
    window.requestAnimationFrame(syncTablistOverflow);
    if (id === 'members') {
      window.requestAnimationFrame(() => initDashboardCharts());
    }
    if (id === 'treasury') {
      window.requestAnimationFrame(() => initTreasuryCharts());
    }
    if (animateEnter) {
      const activePanel = panels.find((panel) => !panel.hidden);
      if (activePanel) {
        window.requestAnimationFrame(() => enterScope(activePanel, { reset: true }));
      }
    }
  };

  const idFromHash = () => {
    const hash = (location.hash || '').replace(/^#/, '');
    if (hash.startsWith('tab-')) {
      return hash.slice(4);
    }
    return '';
  };

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => {
      activate(tab.getAttribute('data-dashboard-tab') || defaultTab);
    });
    tab.addEventListener('keydown', (event) => {
      const keys = ['ArrowLeft', 'ArrowRight', 'Home', 'End'];
      if (!keys.includes(event.key)) {
        return;
      }
      event.preventDefault();
      const idx = tabs.indexOf(tab);
      let next = idx;
      if (event.key === 'ArrowRight') {
        next = (idx + 1) % tabs.length;
      } else if (event.key === 'ArrowLeft') {
        next = (idx - 1 + tabs.length) % tabs.length;
      } else if (event.key === 'Home') {
        next = 0;
      } else if (event.key === 'End') {
        next = tabs.length - 1;
      }
      tabs[next].focus();
      activate(tabs[next].getAttribute('data-dashboard-tab') || defaultTab);
    });
  });

  window.addEventListener('hashchange', () => {
    const fromHash = idFromHash();
    if (fromHash && validIds.has(fromHash)) {
      activate(fromHash, { updateHash: false });
    }
  });

  const initial = idFromHash();
  activate(initial && validIds.has(initial) ? initial : defaultTab, {
    updateHash: !initial,
    animateEnter: false,
  });
  window.requestAnimationFrame(syncTablistOverflow);
}

function initDashboardCharts() {
  const root = document.querySelector('[data-dashboard-charts]');
  if (!root || typeof Chart === 'undefined') {
    return;
  }
  registerSoclyPiePercentPlugin();
  const panel = root.closest('[data-dashboard-panel]');
  if (panel && panel.hidden) {
    return;
  }
  if (root.dataset.chartsReady === '1') {
    root.querySelectorAll('canvas').forEach((canvas) => {
      const chart = Chart.getChart(canvas);
      if (chart) {
        chart.resize();
      }
    });
    return;
  }

  // A previous pass may have stopped halfway (an error): never mount a second chart on a canvas that
  // still owns one, or Chart.js throws “Canvas is already in use”.
  root.querySelectorAll('canvas').forEach((canvas) => {
    const mounted = Chart.getChart(canvas);
    if (mounted) mounted.destroy();
  });

  let data;
  let i18n;
  try {
    data = JSON.parse(root.getAttribute('data-dashboard-charts') || '{}');
    i18n = JSON.parse(root.getAttribute('data-chart-i18n') || '{}');
  } catch (err) {
    return;
  }

  const brand = '#0D6E66';
  const brandDeep = '#084B46';
  const accent = '#B84A1B';
  const mist = '#D7E8E4';
  const ink = '#0B1F1C';
  const muted = 'rgba(11, 31, 28, 0.55)';
  const palette = [brand, accent, '#2A8F85', '#C56A3A', '#4A6B66', '#8B3A16', '#6FA8A1', '#E08A5C'];

  Chart.defaults.font.family = '"Manrope", "Avenir Next", "Segoe UI", sans-serif';
  Chart.defaults.color = muted;
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  Chart.defaults.plugins.legend.labels.boxWidth = 8;
  Chart.defaults.plugins.legend.labels.padding = 16;

  // Collections: one stacked segment per payment account (cash, bank, other).
  const methodLabels = data.collections_by_method?.labels || {};
  const methodSeries = data.collections_by_method?.series || {};
  const methodStyles = {
    cash: { bg: 'rgba(13, 110, 102, 0.85)', hover: brandDeep },
    bank: { bg: 'rgba(184, 74, 27, 0.8)', hover: '#8B3A16' },
    other: { bg: 'rgba(74, 107, 102, 0.7)', hover: '#2F4A46' },
  };
  const collectionDatasets = Object.keys(methodSeries)
    .filter((key) => Array.isArray(methodSeries[key]))
    .map((key) => {
      const style = methodStyles[key] || methodStyles.other;
      return {
        type: 'bar',
        label: methodLabels[key] || key,
        data: methodSeries[key],
        backgroundColor: style.bg,
        hoverBackgroundColor: style.hover,
        borderRadius: 6,
        borderSkipped: false,
        maxBarThickness: 28,
        yAxisID: 'y',
        stack: 'collections',
        order: 2,
      };
    });
  if (collectionDatasets.length === 0) {
    collectionDatasets.push({
      type: 'bar',
      label: i18n.collected || 'Collected',
      data: data.collections?.values || [],
      backgroundColor: 'rgba(13, 110, 102, 0.78)',
      hoverBackgroundColor: brandDeep,
      borderRadius: 8,
      borderSkipped: false,
      maxBarThickness: 28,
      yAxisID: 'y',
      order: 2,
    });
  }

  const collectionsEl = document.getElementById('chart-collections');
  if (collectionsEl) {
    const pendingSeries = data.collections_pending?.values || [];
    const pendingDataset = pendingSeries.some((value) => Number(value) > 0)
      ? [{
        type: 'bar',
        label: i18n.pending || 'Awaiting approval',
        data: pendingSeries,
        backgroundColor: 'rgba(107, 114, 128, 0.28)',
        hoverBackgroundColor: 'rgba(107, 114, 128, 0.45)',
        borderRadius: 6,
        borderSkipped: false,
        maxBarThickness: 28,
        yAxisID: 'y',
        stack: 'collections',
        order: 3,
      }]
      : [];
    new Chart(collectionsEl, {
      type: 'bar',
      data: {
        labels: data.collections?.labels || [],
        datasets: [
          ...collectionDatasets,
          ...pendingDataset,
          {
            type: 'line',
            label: i18n.newMembers || 'New members',
            data: data.new_members?.values || [],
            borderColor: accent,
            backgroundColor: 'rgba(184, 74, 27, 0.12)',
            pointBackgroundColor: accent,
            pointBorderColor: '#fff',
            pointRadius: 4,
            pointHoverRadius: 6,
            tension: 0.35,
            fill: false,
            yAxisID: 'y1',
            order: 1,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { ...chartLegendOptions(collectionDatasets.length + pendingDataset.length + 1, 'top'), align: 'end' },
          tooltip: {
            backgroundColor: brandDeep,
            titleColor: '#F4FBF9',
            bodyColor: mist,
            padding: 12,
            cornerRadius: 10,
            callbacks: {
              label(ctx) {
                const label = ctx.dataset.label || '';
                const value = ctx.parsed.y ?? 0;
                if (ctx.dataset.yAxisID === 'y') {
                  return `${label}: ${formatMoney(value, i18n.currency || '€')}`;
                }
                return `${label}: ${value}`;
              },
              footer(items) {
                const total = items.reduce((sum, item) => {
                  if (item.dataset.yAxisID !== 'y') {
                    return sum;
                  }
                  return sum + (Number(item.parsed.y) || 0);
                }, 0);
                return total > 0
                  ? `${i18n.collected || 'Collected'}: ${formatMoney(total, i18n.currency || '€')}`
                  : '';
              },
            },
          },
        },
        scales: {
          x: {
            stacked: true,
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            stacked: true,
            position: 'left',
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, i18n.currency || '€', true);
              },
            },
          },
          y1: {
            position: 'right',
            beginAtZero: true,
            grid: { drawOnChartArea: false },
            border: { display: false },
            ticks: { precision: 0 },
          },
        },
      },
    });
  }

  const typesEl = document.getElementById('chart-types');
  if (typesEl) {
    const values = data.by_type?.values || [];
    new Chart(typesEl, {
      type: 'doughnut',
      data: {
        labels: data.by_type?.labels || [],
        datasets: [{
          data: values,
          backgroundColor: values.map((_, i) => palette[i % palette.length]),
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: donutOptions(values.length),
    });
  }

  const standingEl = document.getElementById('chart-standing');
  if (standingEl) {
    new Chart(standingEl, {
      type: 'doughnut',
      data: {
        labels: data.payment_standing?.labels || [],
        datasets: [{
          data: data.payment_standing?.values || [],
          backgroundColor: [brand, accent],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: donutOptions((data.payment_standing?.values || []).length),
    });
  }

  const cardsEl = document.getElementById('chart-cards');
  if (cardsEl) {
    new Chart(cardsEl, {
      type: 'doughnut',
      data: {
        labels: data.cards_distribution?.labels || [],
        datasets: [{
          data: data.cards_distribution?.values || [],
          backgroundColor: [brand, accent, '#9AA5A2'],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: donutOptions((data.cards_distribution?.values || []).length),
    });
  }

  const methodEl = document.getElementById('chart-method');
  if (methodEl) {
    const series = data.collections_by_method?.series || {};
    const labels = data.collections_by_method?.labels || {};
    const methodKeys = ['cash', 'bank', 'other'];
    const methodValues = methodKeys.map((key) => (Array.isArray(series[key]) ? series[key] : [])
      .reduce((sum, value) => sum + (Number(value) || 0), 0));
    new Chart(methodEl, {
      type: 'doughnut',
      data: {
        labels: methodKeys.map((key) => labels[key] || key),
        datasets: [{
          data: methodValues,
          backgroundColor: [brand, accent, '#4A6B66'],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: donutOptions(methodValues.length),
    });
  }

  const compactBarOptions = (money = false) => ({
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: {
        grid: { display: false },
        ticks: { maxRotation: 0, autoSkipPadding: 8 },
        border: { display: false },
      },
      y: {
        beginAtZero: true,
        grid: { color: 'rgba(13, 110, 102, 0.08)' },
        border: { display: false },
        ticks: money
          ? { callback(value) { return formatMoney(value, i18n.currency || '€', true); } }
          : { precision: 0 },
      },
    },
  });

  const newMembersEl = document.getElementById('chart-new-members');
  if (newMembersEl) {
    new Chart(newMembersEl, {
      type: 'bar',
      data: {
        labels: data.new_members?.labels || [],
        datasets: [{
          label: i18n.newMembers || 'New members',
          data: data.new_members?.values || [],
          backgroundColor: 'rgba(184, 74, 27, 0.78)',
          hoverBackgroundColor: accent,
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 28,
        }],
      },
      options: compactBarOptions(false),
    });
  }

  const pendingEl = document.getElementById('chart-pending');
  if (pendingEl) {
    new Chart(pendingEl, {
      type: 'bar',
      data: {
        labels: data.collections_pending?.labels || [],
        datasets: [{
          label: i18n.pending || 'Awaiting approval',
          data: data.collections_pending?.values || [],
          backgroundColor: 'rgba(107, 114, 128, 0.32)',
          hoverBackgroundColor: 'rgba(107, 114, 128, 0.5)',
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 28,
        }],
      },
      options: {
        ...compactBarOptions(true),
        plugins: {
          legend: { display: false },
          tooltip: {
            backgroundColor: brandDeep,
            titleColor: '#F4FBF9',
            bodyColor: mist,
            padding: 12,
            cornerRadius: 10,
            callbacks: {
              label(ctx) {
                return `${ctx.dataset.label}: ${formatMoney(ctx.parsed.y || 0, i18n.currency || '€')}`;
              },
            },
          },
        },
      },
    });
  }

  root.dataset.chartsReady = '1';
}

function initStatisticsTabs() {
  const root = document.querySelector('[data-statistics-tabs]');
  if (!root) {
    return;
  }
  const tabs = [...root.querySelectorAll('[data-statistics-tab]')];
  const panels = [...root.querySelectorAll('[data-statistics-panel]')];
  if (tabs.length === 0 || panels.length === 0) {
    return;
  }

  const activate = (id, { updateHash = true } = {}) => {
    const valid = tabs.some((tab) => tab.getAttribute('data-statistics-tab') === id);
    const target = valid ? id : tabs[0].getAttribute('data-statistics-tab');
    tabs.forEach((tab) => {
      const selected = tab.getAttribute('data-statistics-tab') === target;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
    });
    panels.forEach((panel) => {
      panel.hidden = panel.getAttribute('data-statistics-panel') !== target;
    });
    if (updateHash) {
      const nextHash = `#stats-${target}`;
      if (location.hash !== nextHash) {
        history.replaceState(null, '', nextHash);
      }
    }
    window.requestAnimationFrame(() => initStatisticsCharts());
  };

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => activate(tab.getAttribute('data-statistics-tab')));
  });

  const hash = (location.hash || '').replace(/^#/, '');
  activate(
    hash.startsWith('stats-') ? hash.slice(6) : (root.getAttribute('data-default-tab') || tabs[0].getAttribute('data-statistics-tab')),
    { updateHash: false }
  );
}

/** Overlay with live progress while an update runs (server writes storage/cache/update_progress.json). */
function createSoclyBusyOverlay() {
  const overlay = document.createElement('div');
  overlay.className = 'update-overlay';
  overlay.hidden = true;
  overlay.innerHTML = [
    '<div class="update-overlay-card" role="status" aria-live="polite">',
    '<div class="update-spinner" aria-hidden="true"></div>',
    '<h2 class="update-overlay-title" data-update-title></h2>',
    '<p class="update-overlay-text" data-update-text></p>',
    '<div class="update-overlay-bar"><span data-update-bar></span></div>',
    '<p class="update-overlay-hint" data-update-hint></p>',
    '</div>',
  ].join('');
  document.body.appendChild(overlay);
  return overlay;
}

function csrfTokenFromPage() {
  const input = document.querySelector('input[name="_token"]');
  if (input && input.value) {
    return input.value;
  }
  const meta = document.querySelector('meta[name="csrf-token"]');
  return meta ? (meta.getAttribute('content') || '') : '';
}

function initRepairExcerpts() {
  const button = document.querySelector('[data-repair-excerpts]');
  if (!button) {
    return;
  }
  const startUrl = button.getAttribute('data-repair-start') || '';
  const tickUrl = button.getAttribute('data-repair-tick') || '';
  if (!startUrl || !tickUrl) {
    return;
  }
  const overlay = createSoclyBusyOverlay();
  const setText = (selector, value) => {
    const el = overlay.querySelector(selector);
    if (el) {
      el.textContent = value || '';
    }
  };
  let lockedTotal = 0;
  const paint = (current, total, eta, workingTpl, etaTpl) => {
    // Keep a stable ceiling: the total may rise when more crops are discovered, but must never
    // crawl as “12 di 12 → 13 di 13” just because current advanced.
    const reported = Math.max(0, Number(total) || 0);
    if (reported > lockedTotal) {
      lockedTotal = reported;
    }
    const safeTotal = Math.max(1, lockedTotal || reported || 1);
    const safeCurrent = Math.max(0, Math.min(safeTotal, Number(current) || 0));
    setText('[data-update-text]', (workingTpl || '')
      .replace(':current', String(safeCurrent))
      .replace(':total', String(safeTotal)));
    setText('[data-update-hint]', (etaTpl || '').replace(':seconds', String(Math.max(1, eta || 1))));
    const bar = overlay.querySelector('[data-update-bar]');
    if (bar) {
      bar.style.width = `${Math.round((safeCurrent / safeTotal) * 100)}%`;
    }
  };
  const networkMsg = () => button.getAttribute('data-repair-retry')
    || button.getAttribute('data-repair-unavailable')
    || 'Error';
  const readJson = async (response) => {
    const raw = await response.text();
    const trimmed = (raw || '').trim();
    if (trimmed === '') {
      throw new Error(networkMsg());
    }
    if (trimmed.charAt(0) === '<') {
      // Proxy/login/error HTML instead of the expected JSON payload.
      throw new Error(networkMsg());
    }
    try {
      return JSON.parse(trimmed);
    } catch (err) {
      throw new Error(networkMsg());
    }
  };
  const postJson = async (url, body, attempts = 3) => {
    let lastError = null;
    for (let attempt = 1; attempt <= attempts; attempt += 1) {
      try {
        const response = await fetch(url, {
          method: 'POST',
          credentials: 'same-origin',
          redirect: 'manual',
          headers: {
            Accept: 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest',
          },
          body,
        });
        if (response.type === 'opaqueredirect' || (response.status >= 300 && response.status < 400)) {
          throw new Error(networkMsg());
        }
        const data = await readJson(response);
        if (data && data.retryable && attempt < attempts) {
          await new Promise((resolve) => window.setTimeout(resolve, 400 * attempt));
          continue;
        }
        return data;
      } catch (err) {
        lastError = err;
        if (attempt >= attempts) {
          break;
        }
        await new Promise((resolve) => window.setTimeout(resolve, 400 * attempt));
      }
    }
    throw lastError || new Error(networkMsg());
  };

  button.addEventListener('click', async () => {
    if (button.disabled) {
      return;
    }
    if (button.getAttribute('data-repair-addon') !== '1') {
      window.alert(button.getAttribute('data-repair-unavailable') || '');
      return;
    }
    const missing = Number(button.getAttribute('data-repair-missing') || 0);
    if (missing < 1) {
      window.alert(button.getAttribute('data-repair-synced') || '');
      return;
    }
    button.disabled = true;
    if (typeof hideAppBusyOverlay === 'function') hideAppBusyOverlay();
    setText('[data-update-title]', button.getAttribute('data-repair-title') || '');
    setText('[data-update-text]', button.getAttribute('data-repair-starting') || '');
    setText('[data-update-hint]', '');
    const bar = overlay.querySelector('[data-update-bar]');
    if (bar) {
      bar.style.width = '4%';
    }
    overlay.hidden = false;
    document.documentElement.classList.add('is-busy');

    const token = csrfTokenFromPage();
    let finished = false;
    let last = { stored: 0, failed: 0, total: missing };
    lockedTotal = Math.max(0, missing);
    try {
      const startData = await postJson(startUrl, new URLSearchParams({ _token: token }), 2);
      if (!startData?.ok || !startData.job) {
        // The server explains the scoped failure (“movimento non trovato”, “ritaglio già
        // presente”, …): that message wins over the generic “already in place”.
        const emptyMsg = startData?.error
          || button.getAttribute('data-repair-synced')
          || button.getAttribute('data-repair-unavailable')
          || 'start failed';
        throw new Error(emptyMsg);
      }
      const job = String(startData.job);
      const workingTpl = button.getAttribute('data-repair-working') || '';
      const etaTpl = button.getAttribute('data-repair-eta') || '';
      lockedTotal = Math.max(lockedTotal, Number(startData.total || last.total || 1));
      paint(0, lockedTotal, lockedTotal * 2, workingTpl, etaTpl);

      while (!finished) {
        const tickData = await postJson(tickUrl, new URLSearchParams({ _token: token, job }), 4);
        if (tickData?.ok === false && tickData?.finished) {
          throw new Error(tickData.error || networkMsg());
        }
        if (tickData && (tickData.current != null || tickData.stored != null)) {
          const tickTotal = Number(tickData.total || last.total || 1);
          last = {
            ...last,
            ...tickData,
            total: Math.max(last.total || 1, tickTotal),
            stored: Number(tickData.stored != null ? tickData.stored : last.stored || 0),
            failed: Number(tickData.failed != null ? tickData.failed : last.failed || 0),
          };
        }
        paint(
          Number(tickData?.current || last.current || 0),
          Number(tickData?.total || last.total || 1),
          Number(tickData?.eta_seconds || 0),
          workingTpl,
          etaTpl
        );
        finished = !!tickData?.finished;
        if (!finished) {
          await new Promise((resolve) => window.setTimeout(resolve, 80));
        }
      }

      const doneTpl = button.getAttribute('data-repair-done') || '';
      const failedTpl = button.getAttribute('data-repair-failed') || '';
      setText('[data-update-text]', doneTpl.replace(':stored', String(last.stored || 0)));
      setText(
        '[data-update-hint]',
        Number(last.failed || 0) > 0
          ? failedTpl.replace(':failed', String(last.failed || 0))
          : ''
      );
      if (bar) {
        bar.style.width = '100%';
      }
      window.setTimeout(() => {
        window.location.reload();
      }, 900);
    } catch (err) {
      overlay.hidden = true;
      document.documentElement.classList.remove('is-busy');
      button.disabled = false;
      window.alert(err?.message || networkMsg());
    }
  });
}

function initUpdateProgress() {
  const forms = [...document.querySelectorAll('form[data-update-form]')];
  if (forms.length === 0) {
    return;
  }

  const order = ['starting', 'backup', 'fetch', 'merge', 'migrate', 'verify', 'done'];
  let overlay = null;

  const ensureOverlay = () => {
    if (overlay) {
      return overlay;
    }
    overlay = createSoclyBusyOverlay();
    return overlay;
  };

  forms.forEach((form) => {
    form.addEventListener('submit', () => {
      let steps = {};
      try {
        steps = JSON.parse(form.getAttribute('data-update-steps') || '{}');
      } catch (err) {
        steps = {};
      }
      const endpoint = form.getAttribute('data-update-progress-url') || '/api/updates/progress';
      const box = ensureOverlay();
      const setText = (selector, value) => {
        const el = box.querySelector(selector);
        if (el && value) {
          el.textContent = value;
        }
      };

      setText('[data-update-title]', steps.title);
      setText('[data-update-hint]', steps.hint);
      if (typeof hideAppBusyOverlay === 'function') hideAppBusyOverlay();
      box.hidden = false;
      document.documentElement.classList.add('is-busy');

      const button = form.querySelector('button[type="submit"]');
      if (button) {
        button.disabled = true;
      }

      let alive = true;
      window.addEventListener('pagehide', () => {
        alive = false;
      });

      const paint = (step) => {
        setText('[data-update-text]', steps[step] || '');
        const bar = box.querySelector('[data-update-bar]');
        const index = order.indexOf(step);
        if (bar && index >= 0) {
          bar.style.width = `${Math.round(((index + 1) / order.length) * 100)}%`;
        }
      };

      const poll = async () => {
        if (!alive) {
          return;
        }
        try {
          const res = await fetch(endpoint, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
          });
          const data = await res.json();
          const step = data?.progress?.step || '';
          if (step) {
            paint(step);
          }
        } catch (err) {
          // Keep the last known step; the page will reload when the request finishes.
        }
        if (alive) {
          window.setTimeout(poll, 1500);
        }
      };

      paint('starting');
      poll();
    }, { capture: true });
  });
}

/** Feed every visible statistics canvas from the JSON payload baked into the view. */
function initStatisticsCharts() {
  if (typeof Chart === 'undefined') {
    return;
  }
  registerSoclyPiePercentPlugin();
  const palette = ['#0D6E66', '#B84A1B', '#2A8F85', '#C56A3A', '#4A6B66', '#8B3A16', '#6FA8A1', '#E08A5C', '#9AA5A2', '#084B46'];
  const money = (value) =>
    `${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}\u00A0€`;

  Chart.defaults.font.family = '"Manrope", "Avenir Next", "Segoe UI", sans-serif';
  Chart.defaults.color = 'rgba(11, 31, 28, 0.55)';
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  Chart.defaults.plugins.legend.labels.boxWidth = 8;
  Chart.defaults.plugins.legend.labels.padding = 16;

  // Share of the total drawn on top of each bar (age bands, seasons), same as the reference report.
  if (!Chart.registry.plugins.get('soclyValueLabels')) {
    Chart.register({
      id: 'soclyValueLabels',
      afterDatasetsDraw(chart) {
        const opts = chart.options.plugins?.soclyValueLabels;
        if (!opts || !opts.enabled) {
          return;
        }
        const ctx = chart.ctx;
        chart.data.datasets.forEach((dataset, index) => {
          const meta = chart.getDatasetMeta(index);
          if (!meta || meta.hidden) {
            return;
          }
          const total = dataset.data.reduce((acc, value) => acc + Number(value || 0), 0);
          if (total <= 0) {
            return;
          }
          meta.data.forEach((element, i) => {
            const value = Number(dataset.data[i] || 0);
            if (!value) {
              return;
            }
            const percent = ((value * 100) / total).toFixed(1);
            const props = element.getProps(['x', 'y', 'base'], true);
            const horizontal = chart.options.indexAxis === 'y';
            ctx.save();
            ctx.fillStyle = 'rgba(11, 31, 28, 0.72)';
            ctx.font = '600 11px "Manrope", "Segoe UI", sans-serif';
            ctx.textBaseline = 'bottom';
            ctx.textAlign = horizontal ? 'left' : 'center';
            if (horizontal) {
              ctx.fillText(`${percent}%`, props.base + 6, props.y + 4);
            } else {
              ctx.fillText(`${percent}%`, props.x, Math.min(props.base, props.y) - 4);
            }
            ctx.restore();
          });
        });
      },
    });
  }

  document.querySelectorAll('[data-statistics-charts]').forEach((root) => {
    const panel = root.closest('[data-statistics-panel]');
    if (panel && panel.hidden) {
      return;
    }
    let payload;
    try {
      payload = JSON.parse(root.getAttribute('data-statistics-charts') || '{}');
    } catch (err) {
      return;
    }
    const charts = payload.charts || {};
    Object.entries(charts).forEach(([key, spec]) => {
      const canvas = document.getElementById(`stat-chart-${key}`);
      if (!canvas || Chart.getChart(canvas)) {
        return;
      }
      const values = Array.isArray(spec.values) ? spec.values : [];
      if (values.length === 0) {
        return;
      }
      const isPie = spec.type === 'doughnut' || spec.type === 'pie';
      const horizontal = Boolean(spec.horizontal);
      const isMoney = Boolean(spec.money);
      new Chart(canvas, {
        type: spec.type || 'bar',
        data: {
          labels: Array.isArray(spec.labels) ? spec.labels : [],
          datasets: [{
            data: values,
            backgroundColor: isPie ? palette : 'rgba(13, 110, 102, 0.78)',
            hoverBackgroundColor: isPie ? palette : '#084B46',
            borderWidth: isPie ? 2 : 0,
            borderColor: isPie ? '#ffffff' : 'transparent',
            borderRadius: isPie ? 0 : 6,
            borderSkipped: false,
            maxBarThickness: 34,
          }],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          indexAxis: horizontal ? 'y' : 'x',
          plugins: {
            legend: isPie ? pieLegendOptions((spec.labels || []).length, 'bottom') : { display: false },
            soclyValueLabels: { enabled: Boolean(spec.percent_labels) },
            tooltip: {
              callbacks: {
                label: (ctx) => {
                  const value = ctx.parsed.y ?? ctx.parsed.x ?? ctx.parsed;
                  return `${ctx.label}: ${isMoney ? money(value) : value}${soclyShareSuffix(ctx)}`;
                },
              },
            },
          },
          scales: isPie
            ? {}
            : {
              x: { grid: { display: false } },
              y: {
                beginAtZero: true,
                grid: { color: 'rgba(11, 31, 28, 0.08)' },
                ticks: {
                  precision: 0,
                  callback: (value) => (isMoney ? money(value) : value),
                },
              },
            },
        },
      });
    });
  });
}


function initTreasuryCharts() {
  const root = document.querySelector('[data-treasury-charts]');
  if (!root || typeof Chart === 'undefined') {
    return;
  }
  registerSoclyPiePercentPlugin();
  const panel = root.closest('[data-dashboard-panel]');
  if (panel && panel.hidden) {
    return;
  }
  if (root.dataset.chartsReady === '1') {
    root.querySelectorAll('canvas').forEach((canvas) => {
      const chart = Chart.getChart(canvas);
      if (chart) {
        chart.resize();
      }
    });
    return;
  }

  // A previous pass may have stopped halfway (an error): never mount a second chart on a canvas that
  // still owns one, or Chart.js throws “Canvas is already in use”.
  root.querySelectorAll('canvas').forEach((canvas) => {
    const mounted = Chart.getChart(canvas);
    if (mounted) mounted.destroy();
  });

  let data;
  let i18n;
  try {
    data = JSON.parse(root.getAttribute('data-treasury-charts') || '{}');
    i18n = JSON.parse(root.getAttribute('data-treasury-chart-i18n') || '{}');
  } catch (err) {
    return;
  }

  const brand = '#0D6E66';
  const accent = '#B84A1B';
  const palette = [brand, accent, '#2A8F85', '#C56A3A', '#4A6B66', '#8B3A16', '#6FA8A1', '#E08A5C'];
  const currency = i18n.currency || '€';

  const moneyTooltip = {
    backgroundColor: '#084B46',
    titleColor: '#F4FBF9',
    bodyColor: '#D7E8E4',
    padding: 12,
    cornerRadius: 10,
    callbacks: {
      label(ctx) {
        const label = ctx.label || '';
        const value = ctx.parsed || 0;
        return `${label}: ${formatMoney(value, currency)}${soclyShareSuffix(ctx)}`;
      },
    },
  };

  // Bars and lines carry the value in parsed.y (vertical) or parsed.x (horizontal).
  const barMoneyTooltip = {
    ...moneyTooltip,
    callbacks: {
      label(ctx) {
        const value = ctx.parsed?.y ?? ctx.parsed?.x ?? ctx.parsed ?? 0;
        const name = ctx.dataset.label || ctx.label || '';
        return `${name}: ${formatMoney(value, currency)}`;
      },
    },
  };

  const flowEl = document.getElementById('chart-treasury-flow');
  if (flowEl) {
    const values = data.flow?.values || [];
    new Chart(flowEl, {
      type: 'doughnut',
      data: {
        labels: data.flow?.labels || [i18n.income || 'Income', i18n.expense || 'Expense'],
        datasets: [{
          data: values,
          backgroundColor: [brand, accent],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(values.length),
        plugins: {
          ...donutOptions(values.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  const expenseEl = document.getElementById('chart-treasury-expense');
  if (expenseEl) {
    const values = data.expense_by_category?.values || [];
    new Chart(expenseEl, {
      type: 'doughnut',
      data: {
        labels: data.expense_by_category?.labels || [],
        datasets: [{
          data: values,
          backgroundColor: values.map((_, i) => palette[i % palette.length]),
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(values.length),
        plugins: {
          ...donutOptions(values.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  const incomeEl = document.getElementById('chart-treasury-income');
  if (incomeEl) {
    const values = data.income_by_category?.values || [];
    new Chart(incomeEl, {
      type: 'doughnut',
      data: {
        labels: data.income_by_category?.labels || [],
        datasets: [{
          data: values,
          backgroundColor: values.map((_, i) => palette[(i + 2) % palette.length]),
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(values.length),
        plugins: {
          ...donutOptions(values.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  // Month-by-month income and expense of the current exercise: the trend of the association.
  const monthlyEl = document.getElementById('chart-treasury-monthly');
  if (monthlyEl) {
    const monthly = data.monthly_flow || {};
    new Chart(monthlyEl, {
      type: 'bar',
      data: {
        labels: monthly.labels || [],
        datasets: [
          {
            label: i18n.income || 'Income',
            data: monthly.income || [],
            backgroundColor: 'rgba(13, 110, 102, 0.82)',
            hoverBackgroundColor: '#084B46',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
          {
            label: i18n.expense || 'Expense',
            data: monthly.expense || [],
            backgroundColor: 'rgba(184, 74, 27, 0.78)',
            hoverBackgroundColor: '#8B3A16',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: chartLegendOptions(2, 'top'),
          tooltip: barMoneyTooltip,
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 6 },
            border: { display: false },
          },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: { callback(value) { return formatMoney(value, currency, true); } },
          },
        },
      },
    });
  }

  // Running balance at the end of each month: how the liquidity moved, not just the single months.
  const balanceEl = document.getElementById('chart-treasury-balance');
  if (balanceEl) {
    const trend = data.balance_trend || {};
    new Chart(balanceEl, {
      type: 'line',
      data: {
        labels: trend.labels || [],
        datasets: [{
          label: i18n.balance || 'Balance',
          data: trend.values || [],
          borderColor: brand,
          backgroundColor: 'rgba(13, 110, 102, 0.14)',
          pointBackgroundColor: brand,
          pointBorderColor: '#fff',
          pointRadius: 4,
          pointHoverRadius: 6,
          tension: 0.35,
          fill: true,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            ...barMoneyTooltip,
            callbacks: {
              label(ctx) {
                return `${ctx.dataset.label || ''}: ${formatMoney(ctx.parsed.y || 0, currency)}`;
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 6 },
            border: { display: false },
          },
          y: {
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: { callback(value) { return formatMoney(value, currency, true); } },
          },
        },
      },
    });
  }

  // Where the money is: the balance of every wallet (cash desk, bank, …), red when negative.
  const accountsEl = document.getElementById('chart-treasury-accounts');
  if (accountsEl) {
    const values = data.by_account?.values || [];
    new Chart(accountsEl, {
      type: 'bar',
      data: {
        labels: data.by_account?.labels || [],
        datasets: [{
          data: values,
          backgroundColor: values.map((value) => (Number(value) < 0 ? 'rgba(184, 74, 27, 0.8)' : 'rgba(13, 110, 102, 0.82)')),
          hoverBackgroundColor: values.map((value) => (Number(value) < 0 ? '#8B3A16' : '#084B46')),
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 26,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: { legend: { display: false }, tooltip: barMoneyTooltip },
        scales: {
          x: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: { callback(value) { return formatMoney(value, currency, true); } },
          },
          y: { grid: { display: false }, border: { display: false } },
        },
      },
    });
  }

  // Who is paid the most: the counterparties behind the biggest expenses.
  const beneficiariesEl = document.getElementById('chart-treasury-beneficiaries');
  if (beneficiariesEl) {
    new Chart(beneficiariesEl, {
      type: 'bar',
      data: {
        labels: data.top_beneficiaries?.labels || [],
        datasets: [{
          data: data.top_beneficiaries?.values || [],
          backgroundColor: 'rgba(184, 74, 27, 0.78)',
          hoverBackgroundColor: '#8B3A16',
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 26,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        indexAxis: 'y',
        plugins: { legend: { display: false }, tooltip: barMoneyTooltip },
        scales: {
          x: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: { callback(value) { return formatMoney(value, currency, true); } },
          },
          y: { grid: { display: false }, border: { display: false } },
        },
      },
    });
  }

  // Movement status: the approval queue next to what is already booked.
  const statusEl = document.getElementById('chart-treasury-status');
  if (statusEl) {
    const values = data.status?.values || [];
    new Chart(statusEl, {
      type: 'doughnut',
      data: {
        labels: data.status?.labels || [],
        datasets: [{
          data: values,
          backgroundColor: [brand, accent],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(values.length),
        plugins: {
          ...donutOptions(values.length).plugins,
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              label(ctx) {
                return `${ctx.label}: ${Number(ctx.parsed || 0)}${soclyShareSuffix(ctx)}`;
              },
            },
          },
        },
      },
    });
  }

  root.dataset.chartsReady = '1';
}

/**
 * Legend of a chart: with more than three entries it takes more room than the chart itself and turns
 * into a wall of colours (the tooltip already carries the same information), so it is dropped.
 */
function chartLegendOptions(count, position = 'top') {
  return Number(count) > 3 ? { display: false } : { display: true, position };
}

function donutOptions(labelCount = 0) {
  return {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '62%',
    plugins: {
      legend: pieLegendOptions(labelCount, 'bottom'),
      tooltip: {
        backgroundColor: '#084B46',
        titleColor: '#F4FBF9',
        bodyColor: '#D7E8E4',
        padding: 12,
        cornerRadius: 10,
        callbacks: {
          label(ctx) {
            const value = Number(ctx.parsed || 0);
            return `${ctx.label}: ${value}${soclyShareSuffix(ctx)}`;
          },
        },
      },
    },
  };
}

/*
 * ── Pie / doughnut percentages ───────────────────────────────────────────────────────────────
 * A pie that only shows shapes forces the reader to guess: every slice now carries its share
 * (drawn inside the arc, contrast-aware), and the same percentage is repeated in the tooltip and
 * in the legend. Bars are untouched.
 */
function soclyFormatPercent(percent) {
  const value = Number(percent) || 0;
  return `${value.toLocaleString(undefined, {
    minimumFractionDigits: 1,
    maximumFractionDigits: 1,
  })} %`;
}

function pieDatasetValues(chart, datasetIndex) {
  const dataset = chart?.data?.datasets?.[datasetIndex] || {};
  return (Array.isArray(dataset.data) ? dataset.data : []).map((value) => Math.abs(Number(value) || 0));
}

function pieDatasetTotal(values) {
  return (Array.isArray(values) ? values : []).reduce((sum, value) => sum + (Number(value) || 0), 0);
}

/** “ (45,2 %)” for pie slices, empty string for every other chart type. */
function soclyShareSuffix(ctx) {
  const type = ctx?.chart?.config?.type;
  if (type !== 'pie' && type !== 'doughnut') {
    return '';
  }
  const values = pieDatasetValues(ctx.chart, ctx.datasetIndex || 0);
  const total = pieDatasetTotal(values);
  if (total <= 0) {
    return '';
  }
  return ` (${soclyFormatPercent(((values[ctx.dataIndex] || 0) * 100) / total)})`;
}

/**
 * Legend labels with the share appended: “Quote associative · 45,2 %”. It mirrors the Chart.js
 * doughnut/pie generator (one entry per label, with the slice style) instead of relying on the
 * generic one, which is dataset-based and would print “undefined”.
 */
function soclyPieLegendLabels(chart) {
  const labels = Array.isArray(chart?.data?.labels) ? chart.data.labels : [];
  const meta = typeof chart?.getDatasetMeta === 'function' ? chart.getDatasetMeta(0) : null;
  if (labels.length === 0 || !meta || !meta.controller) {
    return [];
  }
  const values = pieDatasetValues(chart, 0);
  const total = pieDatasetTotal(values);
  const legendLabels = chart.options?.plugins?.legend?.labels || {};
  const pointStyle = legendLabels.usePointStyle ? 'circle' : 'rectRounded';
  return labels.map((label, index) => {
    const style = meta.controller.getStyle(index);
    const share = total > 0 ? soclyFormatPercent(((values[index] || 0) * 100) / total) : '';
    return {
      text: share !== '' ? `${label} · ${share}` : String(label),
      fillStyle: style.backgroundColor,
      strokeStyle: style.borderColor,
      fontColor: legendLabels.color || chart.options?.color,
      lineWidth: style.borderWidth,
      pointStyle,
      hidden: !chart.getDataVisibility(index),
      index,
      datasetIndex: 0,
    };
  });
}

/** Legend options: visible only for a handful of slices (as before) and with percentages. */
function pieLegendOptions(count, position = 'bottom') {
  const base = chartLegendOptions(count, position);
  if (base.display === false) {
    return base;
  }
  return { ...base, labels: { ...(base.labels || {}), generateLabels: soclyPieLegendLabels } };
}

/** White on dark slices, ink on light ones, so the percentage stays readable on any colour. */
function soclyContrastText(color) {
  const raw = String(color || '');
  let rgb = null;
  if (raw.startsWith('#')) {
    let hex = raw.slice(1);
    if (hex.length === 3 || hex.length === 4) {
      hex = hex.split('').map((char) => char + char).join('');
    }
    if (hex.length >= 6) {
      rgb = [0, 2, 4].map((offset) => parseInt(hex.slice(offset, offset + 2), 16));
    }
  } else {
    const parts = raw.match(/\d+/g);
    if (parts && parts.length >= 3) {
      rgb = [Number(parts[0]), Number(parts[1]), Number(parts[2])];
    }
  }
  if (!rgb || rgb.some((value) => Number.isNaN(value))) {
    return '#ffffff';
  }
  const luminance = (0.299 * rgb[0] + 0.587 * rgb[1] + 0.114 * rgb[2]) / 255;
  return luminance > 0.62 ? '#142a28' : '#ffffff';
}

/**
 * Draws the share inside every pie/doughnut slice. Slices thinner than 4% are skipped (the label
 * would not fit: the tooltip still carries the exact percentage).
 */
function registerSoclyPiePercentPlugin() {
  if (typeof Chart === 'undefined' || Chart.registry.plugins.get('soclyPiePercent')) {
    return;
  }
  Chart.register({
    id: 'soclyPiePercent',
    afterDatasetsDraw(chart) {
      const type = chart.config?.type;
      if (type !== 'pie' && type !== 'doughnut') {
        return;
      }
      if (chart.options?.plugins?.soclyPiePercent?.enabled === false) {
        return;
      }
      const ctx = chart.ctx;
      chart.data.datasets.forEach((dataset, datasetIndex) => {
        const meta = chart.getDatasetMeta(datasetIndex);
        if (!meta || meta.hidden) {
          return;
        }
        const values = pieDatasetValues(chart, datasetIndex);
        const total = pieDatasetTotal(values);
        if (total <= 0) {
          return;
        }
        meta.data.forEach((element, index) => {
          const value = values[index] || 0;
          if (value <= 0) {
            return;
          }
          const percent = (value * 100) / total;
          if (percent < 4) {
            return;
          }
          const center = typeof element.tooltipPosition === 'function'
            ? element.tooltipPosition()
            : (typeof element.getCenterPoint === 'function' ? element.getCenterPoint() : null);
          if (!center) {
            return;
          }
          const background = Array.isArray(dataset.backgroundColor)
            ? dataset.backgroundColor[index]
            : dataset.backgroundColor;
          ctx.save();
          ctx.fillStyle = soclyContrastText(background);
          ctx.font = '700 12px "Manrope", "Segoe UI", sans-serif';
          ctx.textAlign = 'center';
          ctx.textBaseline = 'middle';
          ctx.fillText(soclyFormatPercent(percent), center.x, center.y);
          ctx.restore();
        });
      });
    },
  });
}

function formatMoney(value, currency, compact = false) {
  const n = Number(value) || 0;
  if (compact && Math.abs(n) >= 1000) {
    return `${currency}${Math.round(n / 100) / 10}k`;
  }
  return `${currency}${n.toLocaleString(undefined, {
    minimumFractionDigits: compact ? 0 : 2,
    maximumFractionDigits: compact ? 0 : 2,
  })}`;
}

function syncFieldOrderInputs(scope = document) {
  const editor = scope.closest?.('[data-fields-editor]') || scope.querySelector?.('[data-fields-editor]') || scope;
  const root = editor?.matches?.('[data-fields-editor]') ? editor : document;
  root.querySelectorAll('[data-fields-step-body]').forEach((tbody) => {
    const step = tbody.closest('[data-fields-step]');
    const stepKey = step?.dataset.stepKey || '';
    tbody.querySelectorAll('tr[data-field-key]').forEach((row) => {
      const key = row.dataset.fieldKey || '';
      const orderInput = row.querySelector('input[name="field_order[]"]');
      const stepInput = row.querySelector('[data-field-step-input]');
      if (orderInput && key) orderInput.value = key;
      if (stepInput && stepKey) {
        stepInput.value = stepKey;
        row.dataset.fieldStep = stepKey;
      }
    });
    const empty = tbody.querySelector('[data-fields-empty-row]');
    const hasFields = tbody.querySelector('tr[data-field-key]');
    if (empty) empty.hidden = !!hasFields;
    if (!hasFields && !tbody.querySelector('.setup-fields-system-row') && !empty) {
      const tr = document.createElement('tr');
      tr.className = 'setup-fields-empty-row';
      tr.setAttribute('data-fields-empty-row', '');
      const td = document.createElement('td');
      td.colSpan = root.dataset.fieldsSetupMode === '1' ? 4 : 5;
      td.className = 'muted';
      td.textContent = root.dataset.stepEmpty || '';
      tr.appendChild(td);
      tbody.appendChild(tr);
    }
  });
}

function reindexFieldSteps(editor) {
  const steps = [...editor.querySelectorAll('[data-fields-step]')];
  const customSteps = steps.filter((step) => !step.hasAttribute('data-fields-step-system'));
  steps.forEach((step, index) => {
    const badge = step.querySelector('[data-step-index]');
    if (badge) badge.textContent = String(index + 1);
    const removeBtn = step.querySelector('[data-fields-step-remove]');
    if (removeBtn) {
      removeBtn.hidden = customSteps.length <= 1 || step.hasAttribute('data-fields-step-system');
    }
  });
}

function bindFieldStepTitleSync(step) {
  const it = step.querySelector('[data-step-title="it"]');
  const display = step.querySelector('[data-step-display-name]');
  if (!it || !display || it.dataset.titleSyncBound === '1') return;
  it.dataset.titleSyncBound = '1';
  const sync = () => {
    display.textContent = it.value.trim() || step.dataset.stepKey || '';
  };
  it.addEventListener('input', sync);
  sync();
}

function setFieldsAutosaveStatus(editor, state, message) {
  const el = editor.querySelector('[data-fields-autosave-status]');
  if (!el) return;
  el.textContent = message || '';
  el.dataset.state = state || '';
  el.classList.toggle('is-busy', state === 'busy');
  el.classList.toggle('is-ok', state === 'ok');
  el.classList.toggle('is-error', state === 'error');
}

function queueFieldsAutosave(editor, { immediate = false } = {}) {
  // Onboarding: persist only on Continua (no live autosave / spinners).
  if (editor?.dataset?.fieldsSetupMode === '1') return;
  const url = (editor.dataset.autosaveUrl || '').trim();
  if (!url) return;
  const form = editor.closest('form');
  if (!form) return;

  const run = async () => {
    syncFieldOrderInputs(editor);
    if (editor._fieldsAutosaveAbort) {
      try {
        editor._fieldsAutosaveAbort.abort();
      } catch (_) {}
    }
    const controller = new AbortController();
    editor._fieldsAutosaveAbort = controller;
    editor._fieldsAutosaveSeq = (editor._fieldsAutosaveSeq || 0) + 1;
    const seq = editor._fieldsAutosaveSeq;

    setFieldsAutosaveStatus(editor, 'busy', editor.dataset.autosaveBusy || '');

    const fd = new FormData(form);
    ['new_label', 'new_key', 'new_type', 'new_step', 'new_enabled', 'new_required', 'create_new'].forEach((name) => {
      fd.delete(name);
    });
    if (!fd.get('_token') && editor.dataset.csrf) {
      fd.set('_token', editor.dataset.csrf);
    }

    try {
      const res = await fetch(url, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
        },
        signal: controller.signal,
      });
      const data = await res.json().catch(() => ({}));
      if (seq !== editor._fieldsAutosaveSeq) return;
      if (res.ok && data.ok) {
        setFieldsAutosaveStatus(editor, 'ok', data.message || editor.dataset.autosaveOk || '');
      } else {
        setFieldsAutosaveStatus(
          editor,
          'error',
          data.message || editor.dataset.autosaveFail || ''
        );
      }
    } catch (err) {
      if (err?.name === 'AbortError') return;
      if (seq !== editor._fieldsAutosaveSeq) return;
      setFieldsAutosaveStatus(editor, 'error', editor.dataset.autosaveFail || '');
    }
  };

  clearTimeout(editor._fieldsAutosaveTimer);
  if (immediate) {
    run();
    return;
  }
  editor._fieldsAutosaveTimer = setTimeout(run, 550);
}

function bindAddressBundleToggles(scope = document) {
  scope.querySelectorAll('[data-address-bundle]').forEach((row) => {
    if (row.dataset.addressBundleBound === '1') return;
    row.dataset.addressBundleBound = '1';
    const enabledMaster = row.querySelector('[data-address-bundle-enabled]');
    const requiredMaster = row.querySelector('[data-address-bundle-required]');
    const enabledFields = [...row.querySelectorAll('[data-address-bundle-field="enabled"]')];
    const requiredFields = [...row.querySelectorAll('[data-address-bundle-field="required"]')];
    if (!(enabledMaster instanceof HTMLInputElement) || !(requiredMaster instanceof HTMLInputElement)) {
      return;
    }

    const sync = () => {
      const on = enabledMaster.checked;
      enabledFields.forEach((input) => {
        if (input instanceof HTMLInputElement) {
          input.checked = on;
          input.disabled = false;
        }
      });
      if (!on) {
        requiredMaster.checked = false;
      }
      requiredMaster.disabled = !on;
      requiredFields.forEach((input) => {
        if (input instanceof HTMLInputElement) {
          input.checked = on && requiredMaster.checked;
          input.disabled = !on;
        }
      });
    };

    enabledMaster.addEventListener('change', sync);
    requiredMaster.addEventListener('change', sync);
    sync();
  });
}

function initSetupFieldsAddNow(root = document) {
  bindAddressBundleToggles(root);
  root.querySelectorAll('[data-fields-add-now]').forEach((btn) => {
    if (btn.dataset.addNowBound === '1') return;
    btn.dataset.addNowBound = '1';
    btn.addEventListener('click', async () => {
      const form = btn.closest('form');
      const editor = form?.querySelector('[data-fields-editor]');
      const labelInput = form?.querySelector('[data-new-field-label], input[name="new_label"]');
      if (!form || !editor) return;
      const label = String(labelInput?.value || '').trim();
      if (!label) {
        await appConfirm(btn.dataset.msgNeedLabel || 'Inserisci un’etichetta.', { alert: true });
        labelInput?.focus();
        return;
      }
      const url = (editor.dataset.autosaveUrl || '').trim();
      if (!url) return;
      const original = btn.textContent;
      btn.disabled = true;
      btn.textContent = btn.dataset.msgAdding || '…';
      syncFieldOrderInputs(editor);
      const fd = new FormData(form);
      fd.set('create_new', '1');
      if (!fd.get('_token') && editor.dataset.csrf) {
        fd.set('_token', editor.dataset.csrf);
      }
      try {
        const res = await fetch(url, {
          method: 'POST',
          body: fd,
          credentials: 'same-origin',
          headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
          },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.ok) {
          throw new Error(data.message || editor.dataset.autosaveFail || '');
        }
        window.location.reload();
      } catch (err) {
        setFieldsAutosaveStatus(editor, 'error', err?.message || editor.dataset.autosaveFail || '');
        btn.disabled = false;
        btn.textContent = original;
      }
    });
  });
}

function initFieldsSortable(scope = document) {
  bindAddressBundleToggles(scope);
  scope.querySelectorAll('[data-fields-editor]').forEach((editor) => {
    if (editor.dataset.fieldsEditorBound === '1') return;
    editor.dataset.fieldsEditorBound = '1';

    editor.querySelectorAll('[data-fields-step]').forEach(bindFieldStepTitleSync);
    reindexFieldSteps(editor);

    let dragRow = null;

    editor.addEventListener('pointerdown', (event) => {
      const handle = event.target.closest('[data-field-drag-handle]');
      if (!handle || !editor.contains(handle)) return;
      const row = handle.closest('tr[data-field-key]');
      if (row && !row.hasAttribute('data-field-locked')) {
        row.draggable = true;
      }
    });

    editor.addEventListener('click', (event) => {
      if (event.target.closest('[data-field-drag-handle]')) {
        event.preventDefault();
      }
    });

    editor.addEventListener('dragstart', (event) => {
      const row = event.target.closest('tr[data-field-key]');
      if (!row || !editor.contains(row) || !row.draggable) {
        event.preventDefault();
        return;
      }
      dragRow = row;
      row.classList.add('is-dragging');
      if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', row.dataset.fieldKey || '');
      }
    });

    editor.addEventListener('dragend', () => {
      if (dragRow) {
        dragRow.classList.remove('is-dragging');
        dragRow.draggable = false;
      }
      editor.querySelectorAll('tr.is-drag-over, [data-fields-step].is-drag-over').forEach((el) => {
        el.classList.remove('is-drag-over');
      });
      dragRow = null;
      syncFieldOrderInputs(editor);
      queueFieldsAutosave(editor, { immediate: true });
    });

    editor.addEventListener('dragover', (event) => {
      if (!dragRow) return;
      event.preventDefault();
      if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';

      const step = event.target.closest('[data-fields-step]');
      const tbody = step?.querySelector('[data-fields-step-body]');
      if (!tbody) return;

      editor.querySelectorAll('[data-fields-step].is-drag-over').forEach((el) => {
        if (el !== step) el.classList.remove('is-drag-over');
      });
      step.classList.add('is-drag-over');

      const target = event.target.closest('tr[data-field-key], tr.setup-fields-system-row');
      tbody.querySelectorAll('tr.is-drag-over').forEach((row) => {
        if (row !== target) row.classList.remove('is-drag-over');
      });

      const empty = tbody.querySelector('[data-fields-empty-row]');
      if (empty) empty.remove();

      const lastSystem = [...tbody.querySelectorAll('.setup-fields-system-row')].pop() || null;
      if (target && target.classList.contains('setup-fields-system-row')) {
        tbody.insertBefore(dragRow, lastSystem ? lastSystem.nextSibling : tbody.firstChild);
      } else if (target && target !== dragRow && tbody.contains(target) && target.hasAttribute('data-field-key')) {
        target.classList.add('is-drag-over');
        const rect = target.getBoundingClientRect();
        const before = event.clientY < rect.top + rect.height / 2;
        tbody.insertBefore(dragRow, before ? target : target.nextSibling);
      } else if (!tbody.contains(dragRow)) {
        tbody.appendChild(dragRow);
      }
    });

    editor.addEventListener('drop', (event) => {
      if (!dragRow) return;
      event.preventDefault();
      editor.querySelectorAll('tr.is-drag-over, [data-fields-step].is-drag-over').forEach((el) => {
        el.classList.remove('is-drag-over');
      });
      syncFieldOrderInputs(editor);
      queueFieldsAutosave(editor, { immediate: true });
    });

    editor.addEventListener('change', (event) => {
      const t = event.target;
      if (!(t instanceof HTMLElement) || !editor.contains(t)) return;
      if (t instanceof HTMLInputElement && t.type === 'checkbox') {
        const row = t.closest('tr[data-field-key]');
        const enabled = row?.querySelector('input[name="fields[]"]');
        const required = row?.querySelector('input[name="required[]"]');
        if (enabled && required) {
          if (t === required && required.checked) enabled.checked = true;
          if (t === enabled && !enabled.checked) required.checked = false;
          required.disabled = !enabled.checked;
        }
      }
      if (t.matches('input[type="checkbox"], select[name^="field_types"]')) {
        queueFieldsAutosave(editor, { immediate: true });
      }
    });

    editor.querySelectorAll('tr[data-field-key]').forEach((row) => {
      const enabled = row.querySelector('input[name="fields[]"]');
      const required = row.querySelector('input[name="required[]"]');
      if (enabled && required) required.disabled = !enabled.checked;
    });

    editor.addEventListener('input', (event) => {
      const t = event.target;
      if (!(t instanceof HTMLElement) || !editor.contains(t)) return;
      if (t.matches('[data-step-title]')) {
        queueFieldsAutosave(editor);
      }
    });

    editor.querySelector('[data-fields-step-add]')?.addEventListener('click', () => {
      const tpl = editor.querySelector('[data-fields-step-template]');
      const host = editor.querySelector('[data-fields-steps]');
      if (!tpl || !host) return;
      const key = `${editor.dataset.stepPrefix || 'step_'}${Date.now().toString(36)}`;
      const html = tpl.innerHTML.replaceAll('__KEY__', key);
      const wrap = document.createElement('div');
      wrap.innerHTML = html.trim();
      const section = wrap.firstElementChild;
      if (!section) return;
      section.dataset.stepKey = key;
      const defaultName = editor.dataset.addStepLabel || 'Step';
      const it = section.querySelector('[data-step-title="it"]');
      if (it) it.value = defaultName;
      const firstSystem = host.querySelector('[data-fields-step-system]');
      const actions = host.querySelector('.setup-fields-step-actions');
      if (firstSystem) {
        host.insertBefore(section, firstSystem);
      } else if (actions) {
        host.insertBefore(section, actions);
      } else {
        host.appendChild(section);
      }
      // Keep "add step" button just before system steps.
      if (actions && firstSystem) {
        host.insertBefore(actions, firstSystem);
      }
      bindFieldStepTitleSync(section);
      reindexFieldSteps(editor);
      it?.focus();
      queueFieldsAutosave(editor, { immediate: true });
    });

    editor.addEventListener('click', (event) => {
      const btn = event.target.closest('[data-fields-step-remove]');
      if (!btn || !editor.contains(btn)) return;
      const step = btn.closest('[data-fields-step]');
      if (!step || step.hasAttribute('data-fields-step-system')) return;
      const customSteps = [...editor.querySelectorAll('[data-fields-step]:not([data-fields-step-system])')];
      if (customSteps.length <= 1) return;
      const fallback = customSteps.find((s) => s !== step);
      const body = fallback?.querySelector('[data-fields-step-body]');
      if (body) {
        step.querySelectorAll('tr[data-field-key]').forEach((row) => body.appendChild(row));
        body.querySelector('[data-fields-empty-row]')?.remove();
      }
      step.remove();
      reindexFieldSteps(editor);
      syncFieldOrderInputs(editor);
      queueFieldsAutosave(editor, { immediate: true });
    });
  });

  scope.querySelectorAll('form').forEach((form) => {
    const enabled = form.querySelector('[data-new-field-enabled]');
    const required = form.querySelector('[data-new-field-required]');
    if (!enabled || !required || enabled.dataset.requiredSyncBound === '1') return;
    enabled.dataset.requiredSyncBound = '1';
    const sync = () => {
      if (!enabled.checked) required.checked = false;
      required.disabled = !enabled.checked;
    };
    enabled.addEventListener('change', sync);
    required.addEventListener('change', () => {
      if (required.checked) enabled.checked = true;
      sync();
    });
    sync();
  });

  // Legacy single-table sortable (if any remain outside editor)
  scope.querySelectorAll('[data-fields-sortable]').forEach((table) => {
    if (table.closest('[data-fields-editor]') || table.dataset.fieldsSortableBound === '1') return;
    table.dataset.fieldsSortableBound = '1';
    const tbody = table.tBodies[0];
    if (!tbody) return;
    let dragRow = null;
    tbody.querySelectorAll('[data-field-drag-handle]').forEach((handle) => {
      handle.addEventListener('pointerdown', () => {
        const row = handle.closest('tr');
        if (row) row.draggable = true;
      });
    });
    tbody.addEventListener('dragstart', (event) => {
      const row = event.target.closest('tr');
      if (!row || !row.draggable) {
        event.preventDefault();
        return;
      }
      dragRow = row;
      row.classList.add('is-dragging');
    });
    tbody.addEventListener('dragend', () => {
      if (dragRow) {
        dragRow.classList.remove('is-dragging');
        dragRow.draggable = false;
      }
      dragRow = null;
      syncFieldOrderInputs(tbody);
    });
    tbody.addEventListener('dragover', (event) => {
      if (!dragRow) return;
      event.preventDefault();
      const target = event.target.closest('tr');
      if (!target || target === dragRow) return;
      const rect = target.getBoundingClientRect();
      const before = event.clientY < rect.top + rect.height / 2;
      tbody.insertBefore(dragRow, before ? target : target.nextSibling);
    });
  });
}

/* ── Financial statements: Budget / Actuals / Statistics tabs ── */
function initBudgetAnnualCharts() {
  const root = document.querySelector('[data-budget-annual-charts]');
  if (!root || typeof Chart === 'undefined') {
    return;
  }
  registerSoclyPiePercentPlugin();
  const panel = root.closest('[data-budget-panel]');
  if (panel && panel.hidden) {
    return;
  }
  if (root.dataset.chartsReady === '1') {
    root.querySelectorAll('canvas').forEach((canvas) => {
      const chart = Chart.getChart(canvas);
      if (chart) {
        chart.resize();
      }
    });
    return;
  }

  root.querySelectorAll('canvas').forEach((canvas) => {
    const mounted = Chart.getChart(canvas);
    if (mounted) mounted.destroy();
  });

  let data;
  let i18n;
  try {
    data = JSON.parse(root.getAttribute('data-budget-annual-charts') || '{}');
    i18n = JSON.parse(root.getAttribute('data-budget-annual-chart-i18n') || '{}');
  } catch (err) {
    return;
  }

  const brand = '#0D6E66';
  const accent = '#B84A1B';
  const palette = [brand, accent, '#2A8F85', '#C56A3A', '#4A6B66', '#8B3A16', '#6FA8A1', '#E08A5C'];
  const currency = i18n.currency || '€';
  const moneyTooltip = {
    backgroundColor: '#084B46',
    titleColor: '#F4FBF9',
    bodyColor: '#D7E8E4',
    padding: 12,
    cornerRadius: 10,
    callbacks: {
      label(ctx) {
        const label = ctx.label || ctx.dataset.label || '';
        const value = ctx.parsed?.y ?? ctx.parsed ?? 0;
        return `${label}: ${formatMoney(value, currency)}${soclyShareSuffix(ctx)}`;
      },
    },
  };

  const flowValues = data.flow?.values || [];
  const flowLabels = data.flow?.labels || [];
  const flowEl = document.getElementById('chart-budget-annual-flow');
  if (flowEl) {
    new Chart(flowEl, {
      type: 'doughnut',
      data: {
        labels: flowLabels,
        datasets: [{
          data: flowValues,
          backgroundColor: [brand, accent],
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(flowValues.length),
        plugins: {
          ...donutOptions(flowValues.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  const expenseValues = data.expense_by_category?.values || [];
  const expenseEl = document.getElementById('chart-budget-annual-expense');
  if (expenseEl) {
    new Chart(expenseEl, {
      type: 'doughnut',
      data: {
        labels: data.expense_by_category?.labels || [],
        datasets: [{
          data: expenseValues,
          backgroundColor: expenseValues.map((_, i) => palette[i % palette.length]),
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(expenseValues.length),
        plugins: {
          ...donutOptions(expenseValues.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  const incomeValues = data.income_by_category?.values || [];
  const incomeEl = document.getElementById('chart-budget-annual-income');
  if (incomeEl) {
    new Chart(incomeEl, {
      type: 'doughnut',
      data: {
        labels: data.income_by_category?.labels || [],
        datasets: [{
          data: incomeValues,
          backgroundColor: incomeValues.map((_, i) => palette[(i + 2) % palette.length]),
          borderColor: '#fff',
          borderWidth: 3,
          hoverOffset: 6,
        }],
      },
      options: {
        ...donutOptions(incomeValues.length),
        plugins: {
          ...donutOptions(incomeValues.length).plugins,
          tooltip: moneyTooltip,
        },
      },
    });
  }

  const monthly = data.monthly || {};
  const monthlyEl = document.getElementById('chart-budget-annual-monthly');
  if (monthlyEl) {
    new Chart(monthlyEl, {
      type: 'bar',
      data: {
        labels: monthly.labels || [],
        datasets: [
          {
            label: i18n.income || 'Income',
            data: monthly.income || [],
            backgroundColor: 'rgba(13, 110, 102, 0.82)',
            hoverBackgroundColor: '#084B46',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
          {
            label: i18n.expense || 'Expense',
            data: monthly.expense || [],
            backgroundColor: 'rgba(184, 74, 27, 0.78)',
            hoverBackgroundColor: '#8B3A16',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: chartLegendOptions(2, 'top'),
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              label(ctx) {
                const label = ctx.dataset.label || '';
                return `${label}: ${formatMoney(ctx.parsed?.y ?? 0, currency)}`;
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
        },
      },
    });
  }

  const plannedFlow = data.planned_vs_actual || {};
  const plannedEl = document.getElementById('chart-budget-annual-planned');
  if (plannedEl) {
    const plannedValues = plannedFlow.planned || [];
    const actualValues = plannedFlow.actual || [];
    new Chart(plannedEl, {
      type: 'bar',
      data: {
        labels: [
          i18n.planned_income || 'Planned income',
          i18n.actual_income || 'Actual income',
          i18n.planned_expense || 'Planned expense',
          i18n.actual_expense || 'Actual expense',
        ],
        datasets: [{
          data: [
            Number(plannedValues[0] ?? 0),
            Number(actualValues[0] ?? 0),
            Number(plannedValues[1] ?? 0),
            Number(actualValues[1] ?? 0),
          ],
          // Light = budget, solid = actual, teal = income, accent = expense.
          backgroundColor: ['rgba(13, 110, 102, 0.38)', brand, 'rgba(184, 74, 27, 0.38)', accent],
          hoverBackgroundColor: ['rgba(13, 110, 102, 0.55)', '#084B46', 'rgba(184, 74, 27, 0.55)', '#8B3A16'],
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 34,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              // The bar label is already the tooltip title: the body carries the amount only.
              label(ctx) {
                return formatMoney(ctx.parsed?.y ?? 0, currency);
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
        },
      },
    });
  }

  const balanceTrend = data.balance_trend || {};
  const balanceEl = document.getElementById('chart-budget-annual-balance');
  if (balanceEl) {
    new Chart(balanceEl, {
      type: 'line',
      data: {
        labels: balanceTrend.labels || [],
        datasets: [{
          label: i18n.balance || 'Balance',
          data: balanceTrend.values || [],
          borderColor: brand,
          backgroundColor: 'rgba(13, 110, 102, 0.14)',
          fill: true,
          tension: 0.35,
          pointRadius: 3,
          pointHoverRadius: 5,
          pointBackgroundColor: brand,
          pointBorderColor: '#fff',
          pointBorderWidth: 2,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: { display: false },
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              label(ctx) {
                const label = ctx.dataset.label || '';
                return `${label}: ${formatMoney(ctx.parsed?.y ?? 0, currency)}`;
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
        },
      },
    });
  }

  const history = data.history || {};
  const historyEl = document.getElementById('chart-budget-annual-history');
  if (historyEl) {
    new Chart(historyEl, {
      type: 'bar',
      data: {
        labels: history.labels || [],
        datasets: [
          {
            label: i18n.income || 'Income',
            data: history.income || [],
            backgroundColor: 'rgba(13, 110, 102, 0.82)',
            hoverBackgroundColor: '#084B46',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
          {
            label: i18n.expense || 'Expense',
            data: history.expense || [],
            backgroundColor: 'rgba(184, 74, 27, 0.78)',
            hoverBackgroundColor: '#8B3A16',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 26,
          },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: chartLegendOptions(2, 'top'),
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              label(ctx) {
                const label = ctx.dataset.label || '';
                return `${label}: ${formatMoney(ctx.parsed?.y ?? 0, currency)}`;
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
        },
      },
    });
  }

  const runtsChart = data.runts_sections || {};
  const runtsEl = document.getElementById('chart-budget-annual-runts');
  if (runtsEl) {
    const runtsLabels = runtsChart.labels || [];
    new Chart(runtsEl, {
      type: 'bar',
      data: {
        labels: runtsLabels,
        datasets: [
          {
            label: i18n.expense || 'Expense',
            data: runtsChart.expense || [],
            backgroundColor: 'rgba(184, 74, 27, 0.78)',
            hoverBackgroundColor: '#8B3A16',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 18,
          },
          {
            label: i18n.income || 'Income',
            data: runtsChart.income || [],
            backgroundColor: 'rgba(13, 110, 102, 0.82)',
            hoverBackgroundColor: '#084B46',
            borderRadius: 6,
            borderSkipped: false,
            maxBarThickness: 18,
          },
        ],
      },
      options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
          legend: chartLegendOptions(2, 'top'),
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              label(ctx) {
                const label = ctx.dataset.label || '';
                return `${label}: ${formatMoney(ctx.parsed?.x ?? 0, currency)}`;
              },
            },
          },
        },
        scales: {
          x: {
            beginAtZero: true,
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
          y: {
            grid: { display: false },
            border: { display: false },
            ticks: {
              autoSkip: false,
              callback(value) {
                const label = String(runtsLabels[Number(value)] || '');
                return label.length > 28 ? `${label.slice(0, 27)}…` : label;
              },
            },
          },
        },
      },
    });
  }

  const accountsChart = data.accounts || {};
  const accountsEl = document.getElementById('chart-budget-annual-accounts');
  if (accountsEl) {
    const balances = accountsChart.balance || [];
    new Chart(accountsEl, {
      type: 'bar',
      data: {
        labels: accountsChart.labels || [],
        datasets: [{
          data: balances,
          // Negative positions (overdrawn wallets) stand out in the accent colour.
          backgroundColor: balances.map((value) => (Number(value) < 0 ? 'rgba(184, 74, 27, 0.78)' : 'rgba(13, 110, 102, 0.82)')),
          hoverBackgroundColor: balances.map((value) => (Number(value) < 0 ? '#8B3A16' : '#084B46')),
          borderRadius: 6,
          borderSkipped: false,
          maxBarThickness: 34,
        }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
          legend: { display: false },
          tooltip: {
            ...moneyTooltip,
            callbacks: {
              // The account name is already the tooltip title: the body carries the balance only.
              label(ctx) {
                return formatMoney(ctx.parsed?.y ?? 0, currency);
              },
            },
          },
        },
        scales: {
          x: {
            grid: { display: false },
            ticks: { maxRotation: 0, autoSkipPadding: 8 },
            border: { display: false },
          },
          y: {
            grid: { color: 'rgba(13, 110, 102, 0.08)' },
            border: { display: false },
            ticks: {
              callback(value) {
                return formatMoney(value, currency, true);
              },
            },
          },
        },
      },
    });
  }

  root.dataset.chartsReady = '1';
}

function initBudgetTabs() {
  const root = document.querySelector('[data-budget-tabs]');
  if (!root) return;
  const tabs = [...root.querySelectorAll('[data-budget-tab]')];
  const panels = [...root.querySelectorAll('[data-budget-panel]')];
  if (tabs.length === 0 || panels.length === 0) return;

  const isValidTab = (id) => tabs.some((tab) => tab.getAttribute('data-budget-tab') === id);

  const activate = (id, { updateHash = true } = {}) => {
    const target = isValidTab(id) ? id : tabs[0].getAttribute('data-budget-tab');
    tabs.forEach((tab) => {
      const selected = tab.getAttribute('data-budget-tab') === target;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
    });
    panels.forEach((panel) => {
      panel.hidden = panel.getAttribute('data-budget-panel') !== target;
    });
    if (target === 'bilancio') {
      initBudgetAnnualCharts();
    }
    if (updateHash) {
      const nextHash = `#bil-${target}`;
      if (location.hash !== nextHash) {
        history.replaceState(null, '', `${location.pathname}${location.search}${nextHash}`);
      }
    }
  };

  tabs.forEach((tab) => {
    tab.addEventListener('click', () => activate(tab.getAttribute('data-budget-tab')));
  });

  // Year change submits ?tab=bilancio&year=YYYY: the query must win over a stale #bil-preventivo hash,
  // otherwise the panel stays on Preventivo and it looks like the year did nothing.
  const params = new URLSearchParams(location.search);
  const fromQuery = (params.get('tab') || '').toLowerCase() === 'statistiche'
    ? 'bilancio'
    : (params.get('tab') || '');
  const hash = (location.hash || '').replace(/^#/, '');
  const fromHash = hash.startsWith('bil-') ? hash.slice(4) : '';
  const fromAttr = root.getAttribute('data-default-tab') || '';
  const initial = [fromQuery, fromAttr, fromHash, tabs[0].getAttribute('data-budget-tab')]
    .find((id) => id && isValidTab(id));
  activate(initial, { updateHash: true });
}

function initBudgetAnnualYearSwitch() {
  const select = document.querySelector('[data-budget-annual-year]');
  if (!select || select.dataset.bound === '1') return;
  select.dataset.bound = '1';
  select.addEventListener('change', () => {
    const year = String(select.value || '').trim();
    if (!/^\d{4}$/.test(year)) return;
    const url = new URL(select.getAttribute('data-budget-annual-url') || location.pathname, location.origin);
    url.searchParams.set('tab', 'bilancio');
    url.searchParams.set('year', year);
    url.hash = 'bil-bilancio';
    location.assign(url.toString());
  });
}

/*
 * ── Balance sheet: dropzone CSV like other uploads + activate "Import" template ──
 */
function initBudgetCreateForm(scope = document) {
  const form = scope.querySelector('[data-budget-create]');
  if (!form || form.dataset.budgetCreateBound === '1') return;
  form.dataset.budgetCreateBound = '1';
  const input = form.querySelector('[data-budget-csv-input]');
  if (!(input instanceof HTMLInputElement)) return;
  const dropzone = form.querySelector('[data-budget-dropzone]');
  const nameEl = form.querySelector('[data-budget-file-name]');
  const emptyLabel = nameEl instanceof HTMLElement ? nameEl.textContent || '' : '';

  const selectImportTemplate = () => {
    const radio = form.querySelector('input[name="template"][value="csv_import"]');
    if (radio instanceof HTMLInputElement) radio.checked = true;
  };
  const showFileName = () => {
    if (!(nameEl instanceof HTMLElement)) return;
    const file = input.files && input.files.length > 0 ? input.files[0] : null;
    nameEl.textContent = file ? file.name : emptyLabel;
  };

  input.addEventListener('change', () => {
    if (input.files && input.files.length > 0) selectImportTemplate();
    showFileName();
  });

  if (!(dropzone instanceof HTMLElement)) return;
  dropzone.addEventListener('click', (event) => {
    if (event.target === input) return;
    input.click();
  });
  dropzone.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    input.click();
  });
  ['dragenter', 'dragover'].forEach((name) => {
    dropzone.addEventListener(name, (event) => {
      event.preventDefault();
      dropzone.classList.add('is-dragging');
    });
  });
  ['dragleave', 'dragend'].forEach((name) => {
    dropzone.addEventListener(name, () => dropzone.classList.remove('is-dragging'));
  });
  dropzone.addEventListener('drop', (event) => {
    event.preventDefault();
    dropzone.classList.remove('is-dragging');
    if (!(event instanceof DragEvent) || !event.dataTransfer) return;
    const files = event.dataTransfer.files;
    if (!files || files.length === 0) return;
    try {
      const transfer = new DataTransfer();
      transfer.items.add(files[0]);
      input.files = transfer.files;
    } catch {
      // Browser without DataTransfer: the file selector remains available.
      return;
    }
    input.dispatchEvent(new Event('change', { bubbles: true }));
  });
}

/*
 * ── First checkout: proposes the cost center based on the chosen category ──
 */
function initTreasuryBudgetImpute(scope = document) {
  const form = scope.querySelector('[data-treasury-form]');
  if (!form || form.dataset.budgetImputeBound === '1') return;
  form.dataset.budgetImputeBound = '1';
  const select = form.querySelector('[data-treasury-budget-item]');
  const prevSelect = form.querySelector('[data-treasury-budget-item-prev]');
  const prevToggle = form.querySelector('[data-treasury-budget-prev-toggle]');
  const currentWrap = form.querySelector('[data-treasury-budget-current]');
  const prevWrap = form.querySelector('[data-treasury-budget-prev-wrap]');
  const category = form.querySelector('[data-treasury-category]');
  const dateInput = form.querySelector('[name="movement_date"]');
  const directionRadios = [...form.querySelectorAll('[data-treasury-direction]')];
  const explicitInput = form.querySelector('[data-treasury-budget-explicit]');
  if (!select || !category) return;
  // “Riferito all’anno precedente”: the checkbox swaps the select to last year’s preventivo. Both
  // selects post the same name, so the inactive one is disabled (a disabled select is not sent).
  // Last year may have no preventivo at all: then there is no select to fill and the checkbox only
  // flags the movement, which keeps no cost centre of this year.
  const prevActive = () => prevToggle instanceof HTMLInputElement && prevToggle.checked;
  const active = () => (prevActive() && prevSelect instanceof HTMLSelectElement ? prevSelect : select);
  const emptyLabelOf = (element) => {
    const first = element.options[0];
    return first && first.value === '' ? String(first.textContent || '').trim() : '';
  };
  let loadedYear = '';
  // The empty option means “Nessun progetto specifico — gestione ordinaria”: picking it is a
  // deliberate choice, so the server is told so (reason “Escluso dal preventivo per scelta”).
  let manualNone = String(select.value || '') === ''
    && explicitInput instanceof HTMLInputElement
    && explicitInput.value === '1';
  const markExplicit = () => {
    if (explicitInput instanceof HTMLInputElement) explicitInput.value = '1';
  };
  // The option label carries “section · line”, which can be wider than the control: keep the full
  // text reachable as a tooltip instead of losing it to the clipping.
  const syncTitle = () => {
    const target = active();
    const option = target.options[target.selectedIndex];
    const label = option ? String(option.textContent || '').trim() : '';
    if (label === '') target.removeAttribute('title');
    else target.setAttribute('title', label);
  };
  const yearOf = (raw) => {
    const match = String(raw || '').trim().match(/^(\d{4})-/);
    return match ? match[1] : '';
  };
  const currentDirection = () => {
    const checked = directionRadios.find((radio) => radio instanceof HTMLInputElement && radio.checked);
    return checked instanceof HTMLInputElement ? checked.value : '';
  };
  // A cost centre is only ever what the operator picks: changing the category never fills the
  // select by itself, the movement stays in “Movimenti :year fuori dal preventivo” until then.
  const proposeFromCategory = () => {
    syncTitle();
  };
  const rebuildOptions = (options, selected) => {
    const target = active();
    const emptyLabel = emptyLabelOf(target);
    const keep = selected || target.value || '';
    target.innerHTML = '';
    const blank = document.createElement('option');
    blank.value = '';
    blank.textContent = emptyLabel;
    target.appendChild(blank);
    (Array.isArray(options) ? options : []).forEach((row) => {
      const option = document.createElement('option');
      option.value = String(row.value || '');
      option.textContent = String(row.label || '');
      if (row.category) option.dataset.category = String(row.category);
      if (row.direction) option.dataset.direction = String(row.direction);
      if (row.year) option.dataset.year = String(row.year);
      target.appendChild(option);
    });
    if (keep && Array.from(target.options).some((option) => option.value === keep)) {
      target.value = keep;
    } else if (!manualNone) {
      target.value = '';
      proposeFromCategory();
      return;
    }
    syncTitle();
  };
  const refreshForDate = async (force = false) => {
    const endpoint = form.getAttribute('data-budget-items-url') || '';
    if (endpoint === '' || !(dateInput instanceof HTMLInputElement)) return;
    const year = yearOf(dateInput.value);
    if (year === '') return;
    const usePrev = prevActive();
    // No select for last year’s preventivo: nothing to load, this year’s options stay untouched.
    if (usePrev && !(prevSelect instanceof HTMLSelectElement)) return;
    const key = `${year}|${usePrev ? '1' : '0'}`;
    if (!force && key === loadedYear) return;
    loadedYear = key;
    const params = new URLSearchParams({
      date: dateInput.value,
      assigned: active().value || '0',
      category: category.value || '',
      direction: currentDirection(),
      prev: usePrev ? '1' : '0',
    });
    try {
      const response = await fetch(`${endpoint}?${params.toString()}`, { credentials: 'same-origin' });
      const data = await response.json();
      if (!data?.ok || !Array.isArray(data.options)) return;
      rebuildOptions(data.options, data.selected || '');
    } catch {
      // Keep the options already rendered with the page.
    }
  };
  // The checkbox swaps the two selects: only the active one is enabled, so only its value is posted.
  const syncPrevToggle = () => {
    const usePrev = prevActive();
    if (currentWrap instanceof HTMLElement) currentWrap.hidden = usePrev;
    if (prevWrap instanceof HTMLElement) prevWrap.hidden = !usePrev;
    select.disabled = usePrev;
    if (prevSelect instanceof HTMLSelectElement) prevSelect.disabled = !usePrev;
    manualNone = false;
    loadedYear = '';
    syncTitle();
  };
  const onSelectChange = (event) => {
    // Any manual pick — line or “Nessun progetto” — is the operator's decision: the server keeps it.
    const target = event?.currentTarget instanceof HTMLSelectElement ? event.currentTarget : active();
    manualNone = String(target.value || '') === '';
    markExplicit();
    syncTitle();
  };
  select.addEventListener('change', onSelectChange);
  prevSelect?.addEventListener('change', onSelectChange);
  prevToggle?.addEventListener('change', () => {
    syncPrevToggle();
    refreshForDate(true);
  });
  syncTitle();
  if (prevToggle instanceof HTMLInputElement) syncPrevToggle();
  loadedYear = dateInput instanceof HTMLInputElement
    ? `${yearOf(dateInput.value)}|${prevActive() ? '1' : '0'}`
    : '';
  category.addEventListener('change', proposeFromCategory);
  dateInput?.addEventListener('change', () => {
    refreshForDate();
  });
  dateInput?.addEventListener('blur', () => {
    refreshForDate();
  });
}

/*
 * ── Withholding tax (ritenuta d’acconto): live net / tax / gross on outgoing movements ──
 * The server does the same maths on save (TreasuryService::parseInput); this only shows the
 * figures while the operator types. The labels come from the card's data attributes, translated
 * server-side, so no UI string lives here.
 */
function initTreasuryWithholding(scope = document) {
  const form = scope.querySelector('[data-treasury-form]');
  if (!form) return;
  const card = form.querySelector('[data-treasury-withholding-card]');
  if (!(card instanceof HTMLElement) || card.dataset.withholdingBound === '1') return;
  card.dataset.withholdingBound = '1';
  const toggle = card.querySelector('[data-treasury-withholding-toggle]');
  const fields = card.querySelector('[data-treasury-withholding-fields]');
  const amountInput = form.querySelector('[data-treasury-amount]');
  const rateInput = card.querySelector('[data-treasury-withholding-rate]');
  const baseRadios = [...card.querySelectorAll('[data-treasury-withholding-base]')];
  const netEl = card.querySelector('[data-treasury-withholding-net]');
  const taxEl = card.querySelector('[data-treasury-withholding-tax]');
  const grossEl = card.querySelector('[data-treasury-withholding-gross]');
  const taxLabel = card.querySelector('[data-treasury-withholding-tax-label]');
  const formulaEl = card.querySelector('[data-treasury-withholding-formula]');
  // Big “counts in the budget” figure inside the withholding card…
  const budgetBlock = card.querySelector('[data-treasury-withholding-budget-block]');
  const budgetEl = card.querySelector('[data-treasury-withholding-budget]');
  // …and the same comparison right under “Importo e data”: movement amount (grey) → budget figure.
  const previewBlock = form.querySelector('[data-treasury-amount-preview]');
  const previewNetEl = form.querySelector('[data-treasury-preview-net]');
  const previewGrossEl = form.querySelector('[data-treasury-preview-gross]');
  const directionRadios = [...form.querySelectorAll('[data-treasury-direction]')];
  const isExpenseSelected = () => (directionRadios.length > 0
    ? directionRadios.some((radio) => radio instanceof HTMLInputElement && radio.checked && radio.value === 'expense')
    : !card.hidden);
  const symbol = form.dataset.currencySymbol || '';
  const locale = (document.documentElement.lang || 'it').slice(0, 2);
  // Same formatting as the server (CurrencyService::format): €1,000.00. We don't use Intl: in some
  // environments ICU doesn't group thousands.
  const separators = locale === 'en' ? { group: ',', decimal: '.' } : { group: '.', decimal: ',' };
  const round2 = (value) => Math.round((Number(value) || 0) * 100) / 100;
  const formatMoney = (value) => {
    const rounded = round2(value);
    const [whole, decimals] = Math.abs(rounded).toFixed(2).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, separators.group);
    const text = `${rounded < 0 ? '-' : ''}${grouped}${separators.decimal}${decimals}`;
    return symbol ? `${text}\u00A0${symbol}` : text;
  };
  const parseAmount = (raw) => {
    let value = String(raw || '').replace(/[^\d.,-]/g, '').trim();
    if (value === '') return 0;
    if (value.includes(',')) value = value.replace(/\./g, '').replace(',', '.');
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : 0;
  };
  const baseValue = () => {
    const checked = baseRadios.find((radio) => radio instanceof HTMLInputElement && radio.checked);
    return checked instanceof HTMLInputElement && checked.value === 'gross' ? 'gross' : 'net';
  };
  const clearSummary = () => {
    [netEl, taxEl, grossEl].forEach((element) => {
      if (element) element.textContent = '—';
    });
    if (formulaEl) formulaEl.textContent = '';
    if (budgetEl) budgetEl.textContent = '—';
    if (budgetBlock instanceof HTMLElement) budgetBlock.hidden = true;
    if (previewBlock instanceof HTMLElement) previewBlock.hidden = true;
    if (previewNetEl) previewNetEl.textContent = '—';
    if (previewGrossEl) previewGrossEl.textContent = '—';
  };
  const recalc = () => {
    if (!(toggle instanceof HTMLInputElement) || !toggle.checked || !isExpenseSelected()) {
      clearSummary();
      return;
    }
    const amount = parseAmount(amountInput instanceof HTMLInputElement ? amountInput.value : '');
    const rate = parseAmount(rateInput instanceof HTMLInputElement ? rateInput.value : '');
    if (!(amount > 0) || !(rate > 0) || rate >= 100) {
      clearSummary();
      return;
    }
    let net = 0;
    let tax = 0;
    let gross = 0;
    if (baseValue() === 'gross') {
      gross = round2(amount);
      tax = round2(gross * rate / 100);
      net = round2(gross - tax);
    } else {
      net = round2(amount);
      tax = round2(net * rate / (100 - rate));
      gross = round2(net + tax);
    }
    if (netEl) netEl.textContent = formatMoney(net);
    if (taxEl) taxEl.textContent = formatMoney(tax);
    if (grossEl) grossEl.textContent = formatMoney(gross);
    const rateText = String(rate).replace('.', separators.decimal);
    if (taxLabel) {
      taxLabel.textContent = (card.dataset.msgWithholdingTaxLabel || '').replace(':rate', rateText);
    }
    if (formulaEl) {
      formulaEl.textContent = (card.dataset.msgWithholdingFormula || '')
        .replace(':net', formatMoney(net))
        .replace(':tax', formatMoney(tax))
        .replace(':gross', formatMoney(gross));
    }
    if (budgetEl) budgetEl.textContent = formatMoney(gross);
    if (budgetBlock instanceof HTMLElement) budgetBlock.hidden = false;
    if (previewBlock instanceof HTMLElement) previewBlock.hidden = false;
    if (previewNetEl) previewNetEl.textContent = formatMoney(net);
    if (previewGrossEl) previewGrossEl.textContent = formatMoney(gross);
  };
  // Kind of withholding: switching it proposes its usual rate (20% professional, 4% INPS/INAIL)
  // only while the operator has not typed a rate of their own.
  const kindSelect = card.querySelector('[data-treasury-withholding-kind]');
  const kindSuggestedRate = () => {
    if (!(kindSelect instanceof HTMLSelectElement)) return '';
    const option = kindSelect.options[kindSelect.selectedIndex];
    return option instanceof HTMLOptionElement ? (option.dataset.rate || '') : '';
  };
  let lastSuggestedRate = kindSuggestedRate();
  kindSelect?.addEventListener('change', () => {
    const next = kindSuggestedRate();
    const current = rateInput instanceof HTMLInputElement ? rateInput.value.trim() : '';
    if (next !== '' && (current === '' || current === lastSuggestedRate) && rateInput instanceof HTMLInputElement) {
      rateInput.value = next;
    }
    lastSuggestedRate = next;
    recalc();
  });
  toggle?.addEventListener('change', () => {
    if (fields instanceof HTMLElement) fields.hidden = !(toggle instanceof HTMLInputElement && toggle.checked);
    recalc();
  });
  amountInput?.addEventListener('input', recalc);
  amountInput?.addEventListener('change', recalc);
  rateInput?.addEventListener('input', recalc);
  rateInput?.addEventListener('change', recalc);
  baseRadios.forEach((radio) => radio.addEventListener('change', recalc));
  directionRadios.forEach((radio) => radio.addEventListener('change', recalc));
  recalc();
}

/* ── Financial statements: block/section grid with live totals ── */
function initBudgetGrid(scope = document) {
  const form = scope.querySelector('[data-budget-grid]');
  if (!form || form.dataset.budgetGridBound === '1') return;
  form.dataset.budgetGridBound = '1';

  const grid = form.querySelector('.budget-grid');
  const sectionTemplate = form.querySelector('[data-budget-section-template]');
  const addSectionButton = form.querySelector('[data-budget-add-section]');
  if (!grid) return;

  const symbol = form.dataset.currencySymbol || '';
  const locale = (document.documentElement.lang || 'it').slice(0, 2);
  // Same formatting as the server (CurrencyService::format): €9,000.00. We don't use Intl: in some
  // environments ICU doesn't group thousands.
  const separators = locale === 'en' ? { group: ',', decimal: '.' } : { group: '.', decimal: ',' };
  const formatNumber = (value) => {
    const rounded = Math.round((Number(value) || 0) * 100) / 100;
    const [whole, decimals] = Math.abs(rounded).toFixed(2).split('.');
    const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, separators.group);
    return `${rounded < 0 ? '-' : ''}${grouped}${separators.decimal}${decimals}`;
  };
  let sectionCounter = 0;

  const parseAmount = (raw) => {
    let value = String(raw || '').replace(/[^\d.,-]/g, '').trim();
    if (value === '') return 0;
    if (value.includes(',')) {
      value = value.replace(/\./g, '').replace(',', '.');
    }
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : 0;
  };
  const format = (value) => `${formatNumber(value)} ${symbol}`.trim();

  const recalc = () => {
    let grandExpense = 0;
    let grandIncome = 0;
    grid.querySelectorAll('[data-budget-section]').forEach((section) => {
      let sectionExpense = 0;
      let sectionIncome = 0;
      section.querySelectorAll('[data-budget-row]').forEach((row) => {
        const amountInput = row.querySelector('[data-budget-amount]');
        const kindSelect = row.querySelector('[data-budget-kind]');
        const amount = parseAmount(amountInput ? amountInput.value : '');
        // The sign comes from the selected kind (e.g. investment → expense, grant → income).
        const sign = kindSelect?.selectedOptions?.[0]?.dataset?.sign || 'expense';
        if (sign === 'income') {
          sectionIncome += amount;
        } else {
          sectionExpense += amount;
        }
      });
      grandExpense += sectionExpense;
      grandIncome += sectionIncome;
      const expenseTarget = section.querySelector('[data-budget-section-total="expense"]');
      const incomeTarget = section.querySelector('[data-budget-section-total="income"]');
      if (expenseTarget) expenseTarget.textContent = format(sectionExpense);
      if (incomeTarget) incomeTarget.textContent = format(sectionIncome);
    });
    const grandExpenseTarget = form.querySelector('[data-budget-grand="expense"]');
    const grandIncomeTarget = form.querySelector('[data-budget-grand="income"]');
    const grandNeedTarget = form.querySelector('[data-budget-grand="need"]');
    if (grandExpenseTarget) grandExpenseTarget.textContent = format(grandExpense);
    if (grandIncomeTarget) grandIncomeTarget.textContent = format(grandIncome);
    if (grandNeedTarget) grandNeedTarget.textContent = format(grandExpense - grandIncome);
  };

  const nextKey = () => {
    sectionCounter += 1;
    return `n${Date.now().toString(36)}${sectionCounter}`;
  };

  const addRow = (section) => {
    if (!section) return;
    const template = section.querySelector('[data-budget-row-template]');
    const tbody = section.querySelector('[data-budget-rows]');
    if (!template || !tbody) return;
    const key = section.dataset.sectionKey || '';
    tbody.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__KEY__', key));
    const lastRow = tbody.lastElementChild;
    const labelInput = lastRow ? lastRow.querySelector('input[name="item_label[]"]') : null;
    if (labelInput) labelInput.focus();
  };

  form.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const addRowButton = target.closest('[data-budget-add-row]');
    if (addRowButton) {
      event.preventDefault();
      addRow(addRowButton.closest('[data-budget-section]'));
      recalc();
      return;
    }
    const removeRowButton = target.closest('[data-budget-row-remove]');
    if (removeRowButton) {
      event.preventDefault();
      const row = removeRowButton.closest('[data-budget-row]');
      if (row) row.remove();
      recalc();
      return;
    }
    const removeSectionButton = target.closest('[data-budget-section-remove]');
    if (removeSectionButton) {
      event.preventDefault();
      const section = removeSectionButton.closest('[data-budget-section]');
      if (!section) return;
      const message = form.dataset.msgRemoveSection || '';
      if (message) {
        const removeSection = () => {
          section.remove();
          recalc();
        };
        if (typeof appConfirm === 'function') {
          appConfirm(message, { danger: true, snooze: false }).then((ok) => {
            if (ok) removeSection();
          });
        } else if (window.confirm(message)) {
          removeSection();
        }
        return;
      }
      section.remove();
      recalc();
    }
  });

  if (addSectionButton && sectionTemplate) {
    addSectionButton.addEventListener('click', () => {
      const key = nextKey();
      grid.insertAdjacentHTML('beforeend', sectionTemplate.innerHTML.replaceAll('__KEY__', key));
      const newSection = grid.lastElementChild;
      addRow(newSection);
      recalc();
      if (newSection) newSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  }

  form.addEventListener('input', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.matches('[data-budget-amount]')) {
      recalc();
    }
  });

  // “+ New category…”: shows the name field and makes it mandatory (saved as a custom category).
  const syncNewCategory = (select, focus = false) => {
    const row = select.closest('[data-budget-row]');
    const input = row ? row.querySelector('[data-budget-new-category]') : null;
    if (!(input instanceof HTMLInputElement)) return;
    const isNew = select.value === '__new__';
    input.hidden = !isNew;
    input.required = isNew;
    if (isNew) {
      if (focus) input.focus();
      return;
    }
    input.value = '';
  };
  form.querySelectorAll('[data-budget-category]').forEach((select) => {
    if (select instanceof HTMLSelectElement) syncNewCategory(select);
  });

  // “Importo da previsioni”: the figure is derived from the forecasts of the line, so the amount
  // field becomes read-only (the server recomputes it anyway).
  const syncAmountSource = (select) => {
    const row = select.closest('[data-budget-row]');
    const input = row ? row.querySelector('[data-budget-amount]') : null;
    if (!(input instanceof HTMLInputElement)) return;
    const derived = select.value === 'forecasts';
    input.readOnly = derived;
    input.classList.toggle('is-derived', derived);
    input.title = derived ? form.dataset.msgAmountDerived || '' : '';
  };
  form.querySelectorAll('[data-budget-amount-source]').forEach((select) => {
    if (select instanceof HTMLSelectElement) syncAmountSource(select);
  });

  form.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    if (target instanceof HTMLSelectElement && target.matches('[data-budget-kind]')) {
      recalc();
      return;
    }
    if (target instanceof HTMLSelectElement && target.matches('[data-budget-category]')) {
      syncNewCategory(target, true);
    }
    if (target instanceof HTMLSelectElement && target.matches('[data-budget-amount-source]')) {
      syncAmountSource(target);
    }
  });

  // Autosave: 5 seconds of inactivity after last change, then save in background.
  const autosaveStatus = form.querySelector('[data-budget-autosave]');
  const autosaveLabels = {
    pending: form.dataset.msgAutosavePending || 'Unsaved changes',
    saving: form.dataset.msgAutosaveSaving || 'Saving…',
    saved: form.dataset.msgAutosaveSaved || 'Saved at :time',
    error: form.dataset.msgAutosaveError || 'Save failed',
  };
  const autosaveDelay = 5000;
  const autosaveToken = () => form.querySelector('input[name="_token"]')?.value || '';
  let autosaveTimer = null;
  let autosaveBusy = false;
  let autosaveQueued = false;
  let autosaveDirty = false;

  const setAutosaveStatus = (state, text) => {
    if (!(autosaveStatus instanceof HTMLElement)) return;
    autosaveStatus.dataset.state = state;
    autosaveStatus.textContent = text;
  };

  // The server returns the ids of the rows/sections it created, so the next save updates them
  // instead of inserting them again.
  const applySavedIds = (payload) => {
    // The version of the document advances with each save (even autosave): without this update the next save
    // would conflict with itself.
    const nextVersion = payload && payload.row_version !== undefined ? String(payload.row_version) : '';
    if (nextVersion !== '') {
      const versionInput = form.querySelector('input[name="row_version"]');
      if (versionInput instanceof HTMLInputElement) versionInput.value = nextVersion;
      form.setAttribute('data-freshness-version', nextVersion);
    }
    const items = payload && typeof payload.items === 'object' && payload.items !== null ? payload.items : {};
    const rows = [...grid.querySelectorAll('[data-budget-row]')];
    Object.keys(items).forEach((index) => {
      const row = rows[Number(index)];
      const input = row ? row.querySelector('input[name="item_id[]"]') : null;
      if (input instanceof HTMLInputElement) {
        input.value = String(items[index]);
      }
    });
    const sections = payload && typeof payload.sections === 'object' && payload.sections !== null ? payload.sections : {};
    grid.querySelectorAll('[data-budget-section]').forEach((section) => {
      const key = section.dataset.sectionKey || '';
      const input = section.querySelector('input[name="section_id[]"]');
      if (input instanceof HTMLInputElement && sections[key] !== undefined) {
        input.value = String(sections[key]);
      }
    });
  };

  const showStale = (payload) => {
    const banner = form.querySelector('[data-freshness-banner]');
    if (!(banner instanceof HTMLElement)) return;
    banner.textContent = String(payload && payload.message ? payload.message : autosaveLabels.error);
    const actions = document.createElement('div');
    actions.className = 'record-stale-actions';
    const reload = document.createElement('button');
    reload.type = 'button';
    reload.className = 'btn btn-sm';
    reload.textContent = String(payload && payload.messages && payload.messages.reload ? payload.messages.reload : '');
    reload.addEventListener('click', () => window.location.reload());
    actions.appendChild(reload);
    banner.appendChild(actions);
    banner.hidden = false;
  };

  const autosave = async () => {
    window.clearTimeout(autosaveTimer);
    if (!autosaveDirty) return;
    if (autosaveBusy) {
      autosaveQueued = true;
      return;
    }
    autosaveBusy = true;
    autosaveDirty = false;
    setAutosaveStatus('saving', autosaveLabels.saving);
    try {
      const response = await fetch(form.action, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'X-Requested-With': 'XMLHttpRequest',
          'X-CSRF-Token': autosaveToken(),
        },
        body: new FormData(form),
      });
      const payload = await response.json().catch(() => null);
      if (response.status === 409 && payload && payload.conflict) {
        // Another operator saved the same grid: autosave stops.
        autosaveDirty = false;
        autosaveQueued = false;
        showStale(payload);
        setAutosaveStatus('error', String(payload.message || autosaveLabels.error));
        return;
      }
      if (!response.ok || !payload || payload.ok !== true) {
        throw new Error(payload && payload.message ? String(payload.message) : autosaveLabels.error);
      }
      applySavedIds(payload);
      form.dispatchEvent(new CustomEvent('socly:form-saved', { bubbles: true }));
      const now = new Date();
      const time = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
      setAutosaveStatus('saved', autosaveLabels.saved.replace(':time', time));
    } catch (error) {
      autosaveDirty = true;
      setAutosaveStatus('error', error instanceof Error && error.message ? error.message : autosaveLabels.error);
    } finally {
      autosaveBusy = false;
      if (autosaveQueued) {
        autosaveQueued = false;
        autosaveDirty = true;
        autosaveTimer = window.setTimeout(() => { void autosave(); }, autosaveDelay);
      }
    }
  };

  const queueAutosave = () => {
    // The status element only exists for users who can manage the treasury: read-only views
    // never fire background saves.
    if (!(autosaveStatus instanceof HTMLElement)) return;
    autosaveDirty = true;
    setAutosaveStatus('pending', autosaveLabels.pending);
    window.clearTimeout(autosaveTimer);
    autosaveTimer = window.setTimeout(() => { void autosave(); }, autosaveDelay);
  };

  form.addEventListener('input', queueAutosave);
  form.addEventListener('change', queueAutosave);
  form.addEventListener('click', (event) => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    if (target.closest('[data-budget-add-row], [data-budget-add-section], [data-budget-row-remove], [data-budget-section-remove]')) {
      queueAutosave();
    }
  });
  form.addEventListener('submit', () => {
    window.clearTimeout(autosaveTimer);
    autosaveDirty = false;
  });
  // Leaving before the debounce fires: flush the pending save in background.
  window.addEventListener('pagehide', () => {
    if (!autosaveDirty || autosaveBusy) return;
    void fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      keepalive: true,
      headers: {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-Token': autosaveToken(),
      },
    }).catch(() => {});
  });

  recalc();
}

/*
 * Import members: the dropzone is the only command (click or drag) and starts the analysis.
 */
(() => {
  const importField = document.querySelector('[data-import-file-field]');
  if (!(importField instanceof HTMLElement)) return;
  const fileInput = importField.querySelector('[data-import-file-input]');
  const dropzone = importField.querySelector('[data-import-dropzone]');
  const nameEl = importField.querySelector('[data-import-file-name]');
  const statusEl = importField.querySelector('[data-import-status]');
  const submitButton = importField.querySelector('[data-import-submit]');
  const form = importField instanceof HTMLFormElement ? importField : importField.closest('form');
  if (!(fileInput instanceof HTMLInputElement) || !(dropzone instanceof HTMLElement)) return;

  const emptyLabel = nameEl instanceof HTMLElement ? nameEl.textContent || '' : '';
  let submitted = false;

  const openPicker = () => fileInput.click();

  const submitForm = () => {
    if (submitted || !(form instanceof HTMLFormElement)) return;
    submitted = true;
    if (submitButton instanceof HTMLButtonElement) submitButton.disabled = true;
    if (statusEl instanceof HTMLElement) statusEl.hidden = false;
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      form.submit();
    }
  };

  const showSelection = () => {
    const file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
    if (nameEl instanceof HTMLElement) {
      if (file) {
        const kilobytes = Math.max(1, Math.round(file.size / 1024));
        nameEl.textContent = `${file.name} · ${kilobytes} KB`;
      } else {
        nameEl.textContent = emptyLabel;
      }
    }
    if (!file) {
      submitted = false;
      if (statusEl instanceof HTMLElement) statusEl.hidden = true;
      if (submitButton instanceof HTMLButtonElement) submitButton.disabled = false;
      return;
    }
    // Automatic analysis: the user does not have to press anything else.
    window.setTimeout(submitForm, 120);
  };

  fileInput.addEventListener('change', showSelection);

  dropzone.addEventListener('click', (event) => {
    if (event.target === fileInput) return;
    event.preventDefault();
    openPicker();
  });
  dropzone.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter' && event.key !== ' ') return;
    event.preventDefault();
    openPicker();
  });

  ['dragenter', 'dragover'].forEach((eventName) => {
    dropzone.addEventListener(eventName, (event) => {
      event.preventDefault();
      dropzone.classList.add('is-dragging');
    });
  });
  ['dragleave', 'dragend', 'drop'].forEach((eventName) => {
    dropzone.addEventListener(eventName, () => dropzone.classList.remove('is-dragging'));
  });
  dropzone.addEventListener('drop', (event) => {
    const transfer = event.dataTransfer;
    if (!transfer || !transfer.files || !transfer.files.length) return;
    event.preventDefault();
    try {
      fileInput.files = transfer.files;
    } catch (error) {
      return; // Browser without support: manual selection remains.
    }
    showSelection();
  });
})();

/*
 * Import members: each field of the program can be chosen only once.
 */
(() => {
  const form = document.querySelector('[data-import-map-form]');
  if (!(form instanceof HTMLFormElement)) return;
  const selects = Array.from(form.querySelectorAll('[data-import-map-select]'))
    .filter((element) => element instanceof HTMLSelectElement);
  if (selects.length === 0) return;

  const warning = form.querySelector('[data-import-map-warning]');
  const submitButton = form.querySelector('[data-import-map-submit]');
  const ignored = new Set(['', '__ignore']);

  const refresh = () => {
    const owners = new Map();
    selects.forEach((select) => {
      if (ignored.has(select.value)) return;
      if (!owners.has(select.value)) owners.set(select.value, []);
      owners.get(select.value).push(select);
    });

    let duplicateLabel = '';
    selects.forEach((select) => {
      Array.from(select.options).forEach((option) => {
        const usedBy = owners.get(option.value) || [];
        option.disabled = !ignored.has(option.value) && usedBy.length > 0 && !usedBy.includes(select);
      });
      const usedBy = owners.get(select.value) || [];
      const isDuplicate = usedBy.length > 1;
      select.classList.toggle('is-duplicate', isDuplicate);
      if (isDuplicate && duplicateLabel === '') {
        const option = select.options[select.selectedIndex];
        duplicateLabel = option ? option.textContent.trim() : select.value;
      }
    });

    if (warning instanceof HTMLElement) {
      warning.hidden = duplicateLabel === '';
      if (duplicateLabel !== '') {
        const template = warning.dataset.template || ':field';
        warning.textContent = template.replace(':field', duplicateLabel);
      }
    }
    if (submitButton instanceof HTMLButtonElement) {
      submitButton.disabled = duplicateLabel !== '';
    }
  };

  selects.forEach((select) => select.addEventListener('change', refresh));
  refresh();
})();

/*
 * Treasury import: optional regular expression per column with a live preview on the sample rows.
 * The rule is authoritative on the server; here we only mirror it to show what the import will use.
 */
(() => {
  const boxes = Array.from(document.querySelectorAll('[data-import-map-rx]'));
  if (boxes.length === 0) return;

  const delimiters = ['/', '#', '~', '%', '!', '@'];

  const parsePattern = (raw) => {
    const value = typeof raw === 'string' ? raw.trim() : '';
    if (value === '') return null;
    for (const delimiter of delimiters) {
      if (!value.startsWith(delimiter)) continue;
      const end = value.lastIndexOf(delimiter);
      if (end <= 0) break;
      const flags = value.slice(end + 1);
      if (flags !== '' && !/^[a-z]+$/.test(flags)) break;
      return { body: value.slice(1, end), flags };
    }
    return { body: value, flags: '' };
  };

  const buildFlags = (flags, extra) => {
    const set = new Set((flags.replace(/[^imsxud]/g, '') + extra).split(''));
    set.add('u');
    return Array.from(set).join('');
  };

  /*
   * Same segmentation as the PHP preview: keep=true is imported (first group, or the whole match
   * when the pattern has no groups), keep=false is dropped.
   */
  const segmentsFor = (sample, pattern) => {
    if (sample === '') return [];
    let match;
    try {
      match = new RegExp(pattern.body, buildFlags(pattern.flags, 'd')).exec(sample);
    } catch (error) {
      match = new RegExp(pattern.body, buildFlags(pattern.flags, '')).exec(sample);
    }
    if (!match) return [{ text: sample, keep: true }];
    const grouped = match[1] !== undefined && match[1] !== '';
    const kept = grouped ? match[1] : match[0];
    let keptAt = match.index;
    if (grouped) {
      if (match.indices && match.indices[1]) {
        keptAt = match.indices[1][0];
      } else {
        const found = match[0].indexOf(kept);
        keptAt = found >= 0 ? match.index + found : match.index;
      }
    }
    const out = [];
    if (keptAt > 0) out.push({ text: sample.slice(0, keptAt), keep: false });
    out.push({ text: kept, keep: true });
    const after = keptAt + kept.length;
    if (after < sample.length) out.push({ text: sample.slice(after), keep: false });
    return out;
  };

  const appendSegments = (output, sample, pattern) => {
    const row = document.createElement('li');
    row.className = 'import-rule-preview-row';
    segmentsFor(sample, pattern).forEach((segment) => {
      const text = document.createTextNode(segment.text);
      if (segment.keep) {
        const mark = document.createElement('mark');
        mark.className = 'import-rule-keep';
        const strong = document.createElement('strong');
        strong.appendChild(text);
        mark.appendChild(strong);
        row.appendChild(mark);
        return;
      }
      const dropped = document.createElement('del');
      dropped.className = 'import-rule-drop';
      dropped.appendChild(text);
      row.appendChild(dropped);
    });
    output.appendChild(row);
  };

  const item = (className, text) => {
    const element = document.createElement('li');
    element.className = className;
    element.textContent = text;
    return element;
  };

  const render = (box) => {
    const output = box.querySelector('[data-import-map-rx-preview]');
    const patternInput = box.querySelector('[data-import-map-rx-pattern]');
    if (!(output instanceof HTMLElement) || !(patternInput instanceof HTMLInputElement)) return;

    let samples = [];
    try {
      samples = JSON.parse(box.dataset.samples || '[]');
    } catch (error) {
      samples = [];
    }
    if (!Array.isArray(samples)) samples = [];
    samples = samples
      .map((sample) => String(sample))
      .filter((sample) => sample.trim() !== '');

    output.textContent = '';
    const pattern = parsePattern(patternInput.value);
    if (pattern === null || samples.length === 0) {
      output.hidden = true;
      return;
    }
    output.hidden = false;

    try {
      samples.forEach((sample) => appendSegments(output, sample, pattern));
    } catch (error) {
      const label = box.dataset.invalid || 'Invalid regular expression';
      output.appendChild(item('import-rule-invalid', label));
    }
  };

  boxes.forEach((box) => {
    if (!(box instanceof HTMLElement)) return;
    box.querySelectorAll('[data-import-map-rx-pattern]')
      .forEach((input) => input.addEventListener('input', () => render(box)));
    render(box);
  });
})();

/*
 * Treasury import: the “Intuisci” checkbox takes over the matching default select, which is
 * disabled (and therefore not submitted) while the guess is on.
 */
(() => {
  const toggles = Array.from(document.querySelectorAll('[data-import-guess]'));
  if (toggles.length === 0) return;
  toggles.forEach((toggle) => {
    const name = toggle.getAttribute('data-import-guess') || '';
    const select = document.querySelector('[data-import-guess-select="' + name + '"]');
    if (!(select instanceof HTMLSelectElement) || !(toggle instanceof HTMLInputElement)) return;
    const sync = () => {
      select.disabled = toggle.checked;
    };
    toggle.addEventListener('change', sync);
    sync();
  });
})();

/*
 * Import members: names in other languages ​​are compiled from the Italian name.
 */
(() => {
  const boxes = document.querySelectorAll('[data-import-translations]');
  if (boxes.length === 0) return;

  boxes.forEach((box) => {
    const card = box.closest('.import-ref-card') || box.parentElement;
    if (!(card instanceof Element)) return;
    const source = card.querySelector('[data-import-name-source]');
    const targets = Array.from(box.querySelectorAll('[data-import-translation]'))
      .filter((element) => element instanceof HTMLInputElement);
    if (!(source instanceof HTMLInputElement) || targets.length === 0) return;

    const sync = () => {
      targets.forEach((target) => {
        if (target.dataset.touched === '1') return;
        target.value = source.value;
      });
    };

    targets.forEach((target) => {
      target.addEventListener('input', () => {
        target.dataset.touched = target.value !== source.value ? '1' : '';
      });
    });
    source.addEventListener('input', sync);
    sync();
  });
})();

/*
 * Import members: picking an existing member type fills the annual fee from that type
 * and locks it (the fee belongs to the type). The name/translation fields are only used
 * when a new type is created, so they are disabled otherwise.
 */
(() => {
  const form = document.querySelector('[data-import-commit]');
  if (!(form instanceof HTMLFormElement)) return;

  form.querySelectorAll('.import-ref-card').forEach((card) => {
    const select = card.querySelector('[data-import-type-action]');
    const price = card.querySelector('[data-import-type-price]');
    if (!(select instanceof HTMLSelectElement) || !(price instanceof HTMLInputElement)) return;
    const hint = card.querySelector('[data-import-type-hint]');
    const translations = card.querySelector('[data-import-translations]');
    const names = Array.from(card.querySelectorAll('[data-import-name-source], [data-import-translation]'))
      .filter((field) => field instanceof HTMLInputElement);
    let customPrice = price.value;
    let mode = 'create';

    const apply = () => {
      const value = select.value || 'create';
      const isCreate = value === 'create';
      const isMap = value.startsWith('map:');
      if (mode === 'create' && !isCreate) {
        customPrice = price.value;
      }
      price.disabled = !isCreate;
      price.readOnly = !isCreate;
      price.setAttribute('aria-disabled', isCreate ? 'false' : 'true');
      if (isCreate) {
        price.value = customPrice;
      } else if (isMap) {
        const option = select.options[select.selectedIndex] || null;
        price.value = option ? String(option.dataset.price || '') : '';
      } else {
        price.value = '';
      }
      names.forEach((field) => {
        field.disabled = !isCreate;
      });
      if (hint instanceof HTMLElement) hint.hidden = isCreate;
      if (translations instanceof HTMLElement) translations.hidden = !isCreate;
      mode = isCreate ? 'create' : (isMap ? 'map' : 'skip');
    };

    select.addEventListener('change', apply);
    price.addEventListener('input', () => {
      if (mode === 'create') customPrice = price.value;
    });
    apply();
  });
})();

/*
 * Import members: confirmation, button disabled and "import in progress" warning.
 */
(() => {
  const form = document.querySelector('[data-import-commit]');
  if (!(form instanceof HTMLFormElement)) return;
  const button = form.querySelector('[data-import-commit-submit]');
  const overlay = document.querySelector('[data-import-progress]');
  let busy = false;

  const startProgress = () => {
    busy = true;
    if (typeof hideAppBusyOverlay === 'function') hideAppBusyOverlay();
    if (button instanceof HTMLButtonElement) {
      button.disabled = true;
      const running = button.dataset.runningLabel || '';
      if (running !== '') button.textContent = running;
    }
    if (overlay instanceof HTMLElement) overlay.hidden = false;
    document.documentElement.classList.add('is-importing');
  };

  form.addEventListener('submit', async (event) => {
    if (busy) {
      event.preventDefault();
      return;
    }
    const message = form.dataset.importConfirm || '';
    if (form.dataset.confirmed !== '1' && message !== '') {
      event.preventDefault();
      const ok = typeof appConfirm === 'function' ? await appConfirm(message) : true;
      if (!ok) return;
      form.dataset.confirmed = '1';
      startProgress();
      HTMLFormElement.prototype.submit.call(form);
      return;
    }
    startProgress();
  });
})();

/*
 * Copy a textual value (e.g. QR code of the card) to the clipboard.
 */
(() => {
  document.querySelectorAll('[data-copy-text]').forEach((button) => {
    button.addEventListener('click', async () => {
      const value = String(button.getAttribute('data-copy-text') || '');
      if (value === '') return;
      let ok = false;
      try {
        if (navigator.clipboard?.writeText) {
          await navigator.clipboard.writeText(value);
          ok = true;
        }
      } catch {
        ok = false;
      }
      if (!ok) {
        const field = document.createElement('textarea');
        field.value = value;
        document.body.appendChild(field);
        field.select();
        try { ok = document.execCommand('copy'); } catch { ok = false; }
        field.remove();
      }
      if (!ok) return;
      const done = String(button.dataset.copied || '');
      const original = button.textContent;
      button.classList.add('is-copied');
      if (done !== '') {
        button.textContent = done;
        window.setTimeout(() => { button.textContent = original; button.classList.remove('is-copied'); }, 1800);
      }
    });
  });
})();

/**
 * Archive groups: show the newest 5 rows, then a “e altri X” toggle that reveals
 * the rest of the section without leaving the page.
 */
function initDocumentsArchiveMore(root = document) {
  root.querySelectorAll('[data-documents-more]').forEach((btn) => {
    if (!(btn instanceof HTMLElement) || btn.dataset.moreBound === '1') return;
    btn.dataset.moreBound = '1';
    btn.addEventListener('click', () => {
      const group = btn.closest('.doc-archive-group');
      if (!group) return;
      const extraRows = [...group.querySelectorAll('[data-documents-extra]')];
      const expanded = btn.getAttribute('aria-expanded') === 'true';
      extraRows.forEach((row) => {
        if (row instanceof HTMLElement) row.hidden = expanded;
      });
      btn.setAttribute('aria-expanded', expanded ? 'false' : 'true');
      const moreLabel = btn.dataset.labelMore || '';
      const lessLabel = btn.dataset.labelLess || '';
      if (!expanded) {
        if (lessLabel !== '') btn.textContent = lessLabel;
      } else if (moreLabel !== '') {
        btn.textContent = moreLabel;
      }
    });
  });
}

/**
 * Operator ↔ member link: an operator connected to a member inherits the member's
 * registry data (name, gender, birth date). Those fields become read-only here and
 * are edited only from the member panel.
 */
function initUserMemberLink(root = document) {
  root.querySelectorAll('form[data-user-form]').forEach((form) => {
    const select = form.querySelector('[data-member-link]');
    if (!(select instanceof HTMLSelectElement) || select.dataset.memberLinkBound === '1') return;
    select.dataset.memberLinkBound = '1';

    let profiles = {};
    const dataEl = form.querySelector('[data-member-profiles]') || document.querySelector('[data-member-profiles]');
    if (dataEl instanceof HTMLScriptElement) {
      try {
        profiles = JSON.parse(dataEl.textContent || '{}') || {};
      } catch (err) {
        profiles = {};
      }
    }

    const field = (name) => form.querySelector(`[data-user-field="${name}"]`);
    const first = field('first_name');
    const last = field('last_name');
    const gender = field('gender');
    const birth = field('birth_date');
    const summary = form.querySelector('[data-member-profile]');
    const summaryLink = form.querySelector('[data-member-profile-link]');
    const note = form.querySelector('[data-member-lock-note]');
    const endpoint = String(form.getAttribute('data-member-profile-url') || '');
    const cache = { ...profiles };

    const applyProfile = (profile) => {
      if (!profile) return;
      const id = String(select.value || '');
      if (id !== '') cache[id] = profile;

      if (first instanceof HTMLInputElement) first.value = profile.first_name || '';
      if (last instanceof HTMLInputElement) last.value = profile.last_name || '';
      if (birth instanceof HTMLInputElement) birth.value = profile.birth_date || '';
      if (gender instanceof HTMLSelectElement) {
        if (profile.gender === 'M' || profile.gender === 'F') gender.value = profile.gender;
        gender.disabled = true;
      }
      if (summary instanceof HTMLElement) {
        const set = (sel, value) => {
          const el = summary.querySelector(sel);
          if (el instanceof HTMLElement) el.textContent = value || '—';
        };
        set('[data-member-profile-name]', [profile.last_name, profile.first_name].filter(Boolean).join(' '));
        set('[data-member-profile-birth]', profile.birth_date_display || profile.birth_date || '');
        set('[data-member-profile-cf]', profile.fiscal_code || '');
        set('[data-member-profile-number]', profile.member_number || '');
        if (summaryLink instanceof HTMLAnchorElement) {
          summaryLink.hidden = !profile.url;
          if (profile.url) summaryLink.href = profile.url;
        }
      }
    };

    const apply = () => {
      const key = String(select.value || '');
      const profile = cache[key] || null;
      const linked = key !== '' && profile !== null;
      form.classList.toggle('is-member-linked', linked);
      if (note instanceof HTMLElement) note.hidden = !linked;
      if (summary instanceof HTMLElement) summary.hidden = !linked;
      if (first instanceof HTMLInputElement) first.readOnly = linked;
      if (last instanceof HTMLInputElement) last.readOnly = linked;
      if (birth instanceof HTMLInputElement) birth.readOnly = linked;
      if (gender instanceof HTMLSelectElement) gender.disabled = linked;
      if (profile !== null) {
        applyProfile(profile);
        return;
      }
      // The create form lists every member: fetch the registry data on demand.
      if (key !== '' && endpoint !== '' && !form.dataset.memberProfilePending) {
        form.dataset.memberProfilePending = '1';
        fetch(`${endpoint}${endpoint.includes('?') ? '&' : '?'}id=${encodeURIComponent(key)}`, {
          credentials: 'same-origin',
          headers: { 'Accept': 'application/json' },
        })
          .then((response) => (response.ok ? response.json() : null))
          .then((payload) => {
            if (payload && payload.ok && payload.profile) {
              applyProfile(payload.profile);
              apply();
            }
          })
          .catch(() => null)
          .finally(() => {
            delete form.dataset.memberProfilePending;
          });
      }
    };

    select.addEventListener('change', apply);
    apply();
  });
}


/**
 * “Crea nuovo verbale” wizard: template → formal data → people/quorum → agenda →
 * closure. Progressive enhancement only: without JS every panel is visible and the
 * server validates the whole form.
 */
function initMinutesWizard(root = document) {
  root.querySelectorAll('[data-minutes-wizard]').forEach((form) => {
    if (!(form instanceof HTMLFormElement) || form.dataset.minutesWizardBound === '1') return;
    form.dataset.minutesWizardBound = '1';

    const panels = [...form.querySelectorAll('[data-minutes-panel]')];
    if (panels.length === 0) return;
    const stepButtons = [...form.querySelectorAll('[data-minutes-step]')];
    const prevBtn = form.querySelector('[data-minutes-prev]');
    const nextBtn = form.querySelector('[data-minutes-next]');
    const submitBtn = form.querySelector('[data-minutes-submit]');
    const progress = form.querySelector('[data-minutes-progress]');
    const errorBox = form.querySelector('[data-minutes-error]');
    // A failed server-side save reopens the step that holds the failing field and keeps the
    // reasons visible until the operator acts on them.
    const serverErrorStep = Number(form.dataset.minutesErrorStep || 0);
    // A server rejection describes the previous submission. Once the operator edits a field the
    // banner is stale — a corrected date kept showing the old notice error — while the inline
    // messages already describe the current values, so the banner goes away at the first edit.
    const serverErrors = form.querySelector('[data-minutes-server-errors]');
    const dismissServerErrors = () => {
      if (serverErrors instanceof HTMLElement) serverErrors.hidden = true;
    };
    if (serverErrors instanceof HTMLElement) {
      form.addEventListener('input', dismissServerErrors);
      form.addEventListener('change', dismissServerErrors);
    }
    const total = panels.length;
    let step = 1;

    // Chair and minute-taker: the server accepts the role OR a typed substitute, so the control
    // cannot be natively required (that would block the substitute-only path). The rule is enforced
    // on the step that holds them, with the same wording the server would otherwise print only
    // after the final save on step 5.
    const templateModes = (() => {
      const el = form.querySelector('[data-minutes-template-modes]');
      if (!(el instanceof HTMLScriptElement)) return {};
      try {
        return JSON.parse(el.textContent || '{}') || {};
      } catch (err) {
        return {};
      }
    })();
    const leaderPairs = [
      {
        select: 'president_id',
        substitute: 'president_substitute',
        messageKey: 'msgPresidentRequired',
        needsIt: (mode) => mode !== '' && mode !== 'free',
      },
      {
        select: 'secretary_id',
        substitute: 'secretary_substitute',
        messageKey: 'msgSecretaryRequired',
        // An avviso di convocazione is signed by the chair only.
        needsIt: (mode, key) => mode !== '' && mode !== 'free' && key !== 'convocation',
      },
    ];
    const syncLeaderRequirements = (forceVisible = false) => {
      const checked = form.querySelector('input[name="minutes_type"]:checked');
      const key = checked instanceof HTMLInputElement ? checked.value : '';
      const mode = String(templateModes[key] || '');
      leaderPairs.forEach((pair) => {
        const select = form.querySelector(`[name="${pair.select}"]`);
        if (!(select instanceof HTMLSelectElement)) return;
        const substitute = form.querySelector(`[name="${pair.substitute}"]`);
        const typed = substitute instanceof HTMLInputElement ? substitute.value.trim() : '';
        const message = String(form.dataset[pair.messageKey] || '');
        // A control inside a hidden step would let the browser block the submit with no visible
        // message (“An invalid form control is not focusable”): the requirement lives only while its
        // panel is on screen — reaching the later steps already proves it was satisfied. The submit
        // check passes `forceVisible` because it inspects every step before saving.
        const panel = select.closest('[data-minutes-panel]');
        const visible = forceVisible || !(panel instanceof HTMLElement) || !panel.hidden;
        const missing = visible && pair.needsIt(mode, key) && select.value === '' && typed === '';
        select.setCustomValidity(missing ? message : '');
      });
    };

    // Closing time: the step proposes “now” (the minute is being closed as we write it) until
    // the operator types a time of their own or a submitted value comes back from the server.
    const closeTimeInput = form.querySelector('[name="minutes_time_close"]');
    const refreshCloseTime = () => {
      if (!(closeTimeInput instanceof HTMLInputElement) || closeTimeInput.dataset.touched === '1') return;
      const initial = String(closeTimeInput.dataset.minutesTimeDefault || '');
      const current = closeTimeInput.value.trim();
      if (current !== '' && current !== initial) return; // the operator chose this time
      const now = new Date();
      const time = `${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')}`;
      if (closeTimeInput.value !== time) closeTimeInput.value = time;
    };
    if (closeTimeInput instanceof HTMLInputElement) {
      const markTouched = () => {
        closeTimeInput.dataset.touched = '1';
      };
      closeTimeInput.addEventListener('input', markTouched);
      closeTimeInput.addEventListener('change', markTouched);
    }

    const panelFor = (num) => panels.find((p) => Number(p.dataset.minutesPanel || 0) === num);

    const showStep = (num) => {
      step = Math.max(1, Math.min(total, num));
      panels.forEach((panel) => {
        const active = Number(panel.dataset.minutesPanel || 0) === step;
        panel.hidden = !active;
        panel.classList.toggle('is-active', active);
      });
      // The chair/minute-taker requirement follows the visible step (see syncLeaderRequirements).
      syncLeaderRequirements();
      stepButtons.forEach((btn) => {
        const n = Number(btn.dataset.minutesStep || 0);
        btn.classList.toggle('is-active', n === step);
        btn.classList.toggle('is-done', n < step);
        btn.setAttribute('aria-current', n === step ? 'step' : 'false');
      });
      if (progress) progress.style.width = `${Math.round((step / total) * 100)}%`;
      if (prevBtn instanceof HTMLElement) prevBtn.hidden = step === 1;
      if (nextBtn instanceof HTMLElement) nextBtn.hidden = step === total;
      if (submitBtn instanceof HTMLElement) {
        submitBtn.hidden = step !== total;
        submitBtn.disabled = step !== total;
      }
      if (errorBox instanceof HTMLElement) errorBox.hidden = true;
      if (step === total) refreshCloseTime();
      // Values already present (including corrections returned by the server) are checked as soon
      // as the step opens: the constraint must be visible before the operator presses “Next”.
      panelFor(step)?.querySelectorAll('input, select, textarea').forEach((el) => {
        if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) return;
        if (el.type === 'radio' || el.type === 'checkbox' || el.type === 'hidden') return;
        if (typeof el.value === 'string' && el.value !== '') liveValidate(el);
      });
      const head = panelFor(step)?.querySelector('h2, h3');
      if (head instanceof HTMLElement) head.focus({ preventScroll: true });
    };

    // The generic “complete the required fields” line left the operator hunting through a long step
    // for an invisible constraint (a date range, a duplicate number, the statute notice). Keep the
    // sentence but append the field that blocks the step and the browser's own reason.
    const errorDefault = errorBox instanceof HTMLElement ? (errorBox.textContent || '').trim() : '';
    const fieldLabel = (el) => {
      const field = el.closest('[data-sf-field]');
      const label = field ? field.querySelector('.sf-field__label') : null;
      const text = String(label?.textContent || '')
        .replace(/\s+/g, ' ')
        .trim()
        .replace(/\s*\*$/, '')
        .trim();
      return text !== '' ? text : (el.getAttribute('aria-label') || el.name || '');
    };
    const clearInvalidMarks = (panel) => {
      panel.querySelectorAll('.is-invalid, [aria-invalid="true"]').forEach((node) => {
        node.classList.remove('is-invalid');
        node.removeAttribute('aria-invalid');
      });
      panel.querySelectorAll('[data-minutes-field-error]').forEach((node) => {
        node.hidden = true;
        node.textContent = '';
      });
    };
    const markInvalid = (el) => {
      if (el.type === 'radio') {
        const group = el.closest('[role="radiogroup"]');
        (group instanceof HTMLElement ? group : el).classList.add('is-invalid');
        el.setAttribute('aria-invalid', 'true');
        return;
      }
      el.classList.add('is-invalid');
      el.setAttribute('aria-invalid', 'true');
    };
    // Inline message under the field: the operator must see the constraint while filling the step,
    // not only after pressing “Next” (the statutory convocation notice is the classic surprise).
    const fieldErrorBox = (el) => {
      const field = el.closest('[data-sf-field]');
      if (!(field instanceof HTMLElement)) return null;
      let box = field.querySelector('[data-minutes-field-error]');
      if (!(box instanceof HTMLElement)) {
        box = document.createElement('p');
        box.className = 'sf-field__error';
        box.setAttribute('data-minutes-field-error', '');
        box.setAttribute('role', 'alert');
        const anchor = el.type === 'radio'
          ? (field.querySelector('[role="radiogroup"]') || el)
          : el;
        anchor.insertAdjacentElement('afterend', box);
      }
      return box;
    };
    const setFieldError = (el, message) => {
      if (message === '') {
        const field = el.closest('[data-sf-field]');
        const existing = field ? field.querySelector('[data-minutes-field-error]') : null;
        if (existing instanceof HTMLElement) {
          existing.hidden = true;
          existing.textContent = '';
        }
        return;
      }
      const box = fieldErrorBox(el);
      if (!(box instanceof HTMLElement)) return;
      box.textContent = message;
      box.hidden = false;
    };
    const controlMessage = (el) => {
      if (el.disabled || el.hidden || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return '';
      if (el.closest('[hidden]')) return '';
      if (el.type === 'radio') {
        if (!el.required) return '';
        const group = el.form ? el.form.querySelectorAll(`input[type="radio"][name="${el.name}"]`) : [];
        return [...group].some((radio) => radio.checked) ? '' : (el.validationMessage || '');
      }
      if (el.offsetParent === null) return '';
      if (el.checkValidity() && !(el.required && typeof el.value === 'string' && el.value.trim() === '')) return '';
      return el.validationMessage || '';
    };
    const liveValidate = (el) => {
      if (!(el instanceof HTMLElement)) return;
      const message = controlMessage(el);
      if (message === '') {
        setFieldError(el, '');
        if (el.type === 'radio') {
          const group = el.form ? el.form.querySelectorAll(`input[type="radio"][name="${el.name}"]`) : [];
          group.forEach((radio) => {
            radio.classList.remove('is-invalid');
            radio.removeAttribute('aria-invalid');
          });
          const box = el.closest('[role="radiogroup"]');
          if (box instanceof HTMLElement) box.classList.remove('is-invalid');
        } else {
          el.classList.remove('is-invalid');
          el.removeAttribute('aria-invalid');
        }
        return;
      }
      markInvalid(el);
      setFieldError(el, `${fieldLabel(el)}: ${message}`.trim());
    };

    /**
     * Validates the step on screen. `includeHidden` also checks controls inside the panels that are
     * not shown: a field that went invalid after its step was left used to block the final submit
     * with no message at all (the browser refuses to focus a hidden invalid control).
     */
    const validateStep = (options = {}) => {
      const includeHidden = options.includeHidden === true;
      const focusFirst = options.focus === undefined ? !includeHidden : options.focus === true;
      // Chair / minute-taker depend on the template just chosen: re-evaluate before checking the
      // step, so “Next” can never move past an unsigned minute.
      syncLeaderRequirements(includeHidden);
      const panel = panelFor(step);
      if (!panel) return true;
      clearInvalidMarks(panel);
      let ok = true;
      let firstInvalid = null;
      const problems = [];
      const seenRadios = new Set();
      panel.querySelectorAll('input, select, textarea').forEach((el) => {
        if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) return;
        if (el.disabled || el.hidden || el.type === 'hidden' || el.type === 'submit' || el.type === 'button') return;
        if (!includeHidden && (el.closest('[hidden]') || el.offsetParent === null)) return;
        if (el.type === 'radio') {
          if (seenRadios.has(el.name)) return;
          seenRadios.add(el.name);
          const group = panel.querySelectorAll(`input[type="radio"][name="${el.name}"]`);
          const checked = [...group].some((r) => r.checked);
          if (el.required && !checked) {
            ok = false;
            problems.push({ el, label: fieldLabel(el), message: el.validationMessage || '' });
            group.forEach((radio) => markInvalid(radio));
            firstInvalid ||= el;
          }
          return;
        }
        if (!el.checkValidity() || (el.required && typeof el.value === 'string' && el.value.trim() === '')) {
          ok = false;
          problems.push({ el, label: fieldLabel(el), message: el.validationMessage || '' });
          markInvalid(el);
          firstInvalid ||= el;
        }
      });
      if (!ok) {
        problems.forEach((problem) => {
          setFieldError(problem.el, `${problem.label}: ${problem.message}`.trim());
        });
        if (errorBox instanceof HTMLElement) {
          const details = problems
            .map((problem) => (problem.message !== '' ? `${problem.label}: ${problem.message}` : problem.label))
            .filter((line) => line !== '');
          errorBox.textContent = details.length > 0
            ? `${errorDefault} ${details.join(' · ')}`.trim()
            : errorDefault;
          errorBox.hidden = false;
        }
        if (focusFirst && firstInvalid instanceof HTMLElement) {
          firstInvalid.reportValidity?.();
          firstInvalid.focus?.({ preventScroll: false });
        }
      } else if (errorBox instanceof HTMLElement) {
        errorBox.textContent = errorDefault;
        errorBox.hidden = true;
      }
      return ok;
    };

    // The chair/minute-taker rule is declared above so showStep() can refresh it on every change.
    syncLeaderRequirements();
    leaderPairs.forEach((pair) => {
      const roleEl = form.querySelector(`[name="${pair.select}"]`);
      const substituteEl = form.querySelector(`[name="${pair.substitute}"]`);
      const sync = () => {
        syncLeaderRequirements();
        // Either control satisfies the rule: clear the message on both.
        liveValidate(roleEl);
        liveValidate(substituteEl);
      };
      [roleEl, substituteEl].forEach((el) => {
        if (!(el instanceof HTMLElement)) return;
        el.addEventListener('change', sync);
        el.addEventListener('blur', sync);
        if (el instanceof HTMLInputElement) el.addEventListener('input', sync);
      });
    });
    form.querySelectorAll('input[name="minutes_type"]').forEach((input) => {
      input.addEventListener('change', syncLeaderRequirements);
    });

    // Validate while typing: an impossible date or a wrong time range must say so immediately,
    // before the operator tries to move to the next step.
    form.querySelectorAll('input, select, textarea').forEach((el) => {
      if (!(el instanceof HTMLInputElement || el instanceof HTMLSelectElement || el instanceof HTMLTextAreaElement)) return;
      el.addEventListener('change', () => liveValidate(el));
      el.addEventListener('blur', () => liveValidate(el));
      if (el.type === 'date' || el.type === 'time') {
        el.addEventListener('input', () => {
          if (el.value !== '') liveValidate(el);
        });
      }
    });

    // Closing time after opening time: the server refuses the couple, so show it at once.
    const openTimeInput = form.querySelector('[name="minutes_time_open"]');
    const closeTimeField = form.querySelector('[name="minutes_time_close"]');
    const syncTimeOrder = () => {
      if (!(openTimeInput instanceof HTMLInputElement) || !(closeTimeField instanceof HTMLInputElement)) return;
      const invalid = openTimeInput.value !== ''
        && closeTimeField.value !== ''
        && closeTimeField.value < openTimeInput.value;
      closeTimeField.setCustomValidity(invalid ? (form.dataset.msgTimeOrder || '') : '');
      if (openTimeInput.value !== '' || closeTimeField.value !== '') {
        liveValidate(closeTimeField);
        liveValidate(openTimeInput);
      }
    };
    [openTimeInput, closeTimeField].forEach((input) => {
      input?.addEventListener('change', syncTimeOrder);
      input?.addEventListener('blur', syncTimeOrder);
    });

    nextBtn?.addEventListener('click', () => {
      if (!validateStep()) return;
      showStep(step + 1);
      if (step === total) syncTimeOrder();
    });
    prevBtn?.addEventListener('click', () => showStep(step - 1));
    stepButtons.forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = Number(btn.dataset.minutesStep || 0);
        if (target <= step) showStep(target);
      });
    });


    // Agenda: repeatable cards cloned from a <template>.
    const agendaList = form.querySelector('[data-minutes-agenda-list]');
    const agendaTemplate = form.querySelector('template[data-minutes-agenda-template]');
    const renumber = () => {
      if (!(agendaList instanceof HTMLElement)) return;
      [...agendaList.querySelectorAll('[data-minutes-agenda-item]')].forEach((item, index) => {
        const badge = item.querySelector('[data-minutes-agenda-index]');
        if (badge instanceof HTMLElement) badge.textContent = String(index + 1);
      });
    };
    form.querySelectorAll('[data-minutes-agenda-add]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (!(agendaList instanceof HTMLElement) || !(agendaTemplate instanceof HTMLTemplateElement)) return;
        const node = agendaTemplate.content.firstElementChild?.cloneNode(true);
        if (!(node instanceof HTMLElement)) return;
        agendaList.appendChild(node);
        renumber();
        syncAgendaVotes();
        node.querySelector('input, textarea')?.focus?.();
      });
    });
    agendaList?.addEventListener('click', (event) => {
      const btn = event.target instanceof Element ? event.target.closest('[data-minutes-agenda-remove]') : null;
      if (!(btn instanceof HTMLElement) || !(agendaList instanceof HTMLElement)) return;
      const item = btn.closest('[data-minutes-agenda-item]');
      if (!item) return;
      if (agendaList.querySelectorAll('[data-minutes-agenda-item]').length <= 1) {
        item.querySelectorAll('input, textarea').forEach((el) => {
          if (el instanceof HTMLInputElement || el instanceof HTMLTextAreaElement) el.value = '';
        });
        item.querySelectorAll('select').forEach((el) => {
          if (el instanceof HTMLSelectElement) el.selectedIndex = 0;
        });
        renumber();
        return;
      }
      item.remove();
      renumber();
    });
    renumber();

    // “Inserisci da SOCLY”: quick data imports into the last agenda point.
    const insertText = (text) => {
      const clean = String(text || '').trim();
      if (clean === '' || !(agendaList instanceof HTMLElement)) return;
      if (agendaList.querySelectorAll('[data-minutes-agenda-item]').length === 0) {
        const addBtn = form.querySelector('[data-minutes-agenda-add]');
        if (addBtn instanceof HTMLElement) addBtn.click();
      }
      const cards = [...agendaList.querySelectorAll('[data-minutes-agenda-item]')];
      const target = cards[cards.length - 1]?.querySelector('textarea[name="agenda_text[]"]') || null;
      if (!(target instanceof HTMLTextAreaElement)) return;
      const existing = target.value.trim();
      // Never paste the same line twice: a duplicated paragraph is what makes a minute unreadable.
      if (existing.split('\n').some((line) => line.trim() === clean)) {
        target.focus();
        return;
      }
      target.value = existing === '' ? clean : `${existing}\n${clean}`;
      target.focus();
      target.dispatchEvent(new Event('input', { bubbles: true }));
    };
    // ── “Inserisci dati Bilancio / Modello D” ─────────────────────────────────────────────
    // The operator picks the budget line (voice) and which figure goes into the minute:
    // planned (forecast), accounted (actual) or the variance. Nothing is inserted blindly.
    const budgetDialog = document.querySelector('[data-minutes-budget-dialog]');
    const budgetSource = form.querySelector('[data-minutes-budget-data]');
    const budgetData = (() => {
      if (!(budgetSource instanceof HTMLScriptElement)) return { years: [], budgets: [] };
      try {
        return JSON.parse(budgetSource.textContent || '{}') || { years: [], budgets: [] };
      } catch (err) {
        return { years: [], budgets: [] };
      }
    })();
    const budgetYear = budgetDialog?.querySelector('[data-minutes-budget-year]');
    const budgetVoice = budgetDialog?.querySelector('[data-minutes-budget-voice]');
    const budgetDatum = budgetDialog?.querySelector('[data-minutes-budget-datum]');
    const budgetPreview = budgetDialog?.querySelector('[data-minutes-budget-preview]');
    const budgetInsertBtn = budgetDialog?.querySelector('[data-minutes-budget-insert]');
    const budgetMoney = (value) => {
      const amount = Number(value) || 0;
      try {
        return new Intl.NumberFormat(document.documentElement.lang || 'it', {
          style: 'currency',
          currency: 'EUR',
        }).format(amount);
      } catch (err) {
        return amount.toFixed(2) + ' €';
      }
    };
    const budgetSelected = (select) => (select instanceof HTMLSelectElement && select.selectedOptions.length > 0
      ? select.selectedOptions[0]
      : null);
    const budgetFillYears = () => {
      if (!(budgetYear instanceof HTMLSelectElement)) return;
      const years = Array.isArray(budgetData.years) ? budgetData.years : [];
      const dateInput = form.querySelector('[name="minutes_date"]');
      const meetingYear = Number(String(dateInput?.value || '').slice(0, 4));
      budgetYear.innerHTML = '';
      years.forEach((year) => {
        const option = document.createElement('option');
        option.value = String(year);
        option.textContent = String(year);
        budgetYear.add(option);
      });
      const wanted = years.includes(meetingYear) ? meetingYear : Number(years[0] || 0);
      if (wanted > 0) budgetYear.value = String(wanted);
    };
    const budgetFillVoices = () => {
      if (!(budgetVoice instanceof HTMLSelectElement) || !(budgetYear instanceof HTMLSelectElement)) return;
      const year = Number(budgetYear.value || 0);
      const budget = (Array.isArray(budgetData.budgets) ? budgetData.budgets : [])
        .find((entry) => Number(entry?.year || 0) === year);
      budgetVoice.innerHTML = '';
      if (!budget) return;
      const addGroup = (label, items) => {
        if (!Array.isArray(items) || items.length === 0) return;
        const group = document.createElement('optgroup');
        group.label = label;
        items.forEach((item) => {
          const option = document.createElement('option');
          option.value = String(item.value);
          option.textContent = String(item.label);
          option.dataset.planned = String(item.planned ?? 0);
          option.dataset.actual = String(item.actual ?? 0);
          group.appendChild(option);
        });
        budgetVoice.appendChild(group);
      };
      const totals = budget.totals || {};
      addGroup(budgetDialog?.dataset.labelTotals || '', [
        {
          value: 'total:income',
          label: budgetDialog?.dataset.labelTotalIncome || '',
          planned: totals.planned_income ?? 0,
          actual: totals.actual_income ?? 0,
        },
        {
          value: 'total:expense',
          label: budgetDialog?.dataset.labelTotalExpense || '',
          planned: totals.planned_expense ?? 0,
          actual: totals.actual_expense ?? 0,
        },
      ]);
      (Array.isArray(budget.sections) ? budget.sections : []).forEach((section) => {
        addGroup(String(section?.title || ''), (Array.isArray(section?.items) ? section.items : []).map((item) => ({
          value: 'item:' + String(item.id),
          label: String(item.label || ''),
          planned: item.planned ?? 0,
          actual: item.actual ?? 0,
        })));
      });
    };
    const budgetCompose = () => {
      const option = budgetSelected(budgetVoice);
      if (!option || !(budgetYear instanceof HTMLSelectElement) || !(budgetDatum instanceof HTMLSelectElement)) {
        return '';
      }
      const datum = budgetDatum.value;
      const template = datum === 'actual'
        ? (budgetDialog?.dataset.tplActual || '')
        : (datum === 'delta' ? (budgetDialog?.dataset.tplDelta || '') : (budgetDialog?.dataset.tplPlanned || ''));
      if (template === '') return '';
      const planned = Number(option.dataset.planned || 0);
      const actual = Number(option.dataset.actual || 0);
      const value = datum === 'actual' ? actual : (datum === 'delta' ? actual - planned : planned);

      return template
        .replace(':voice', String(option.textContent || '').trim())
        .replace(':year', budgetYear.value)
        .replace(':amount', budgetMoney(value));
    };
    const budgetRefresh = () => {
      if (!(budgetPreview instanceof HTMLElement)) return;
      const text = budgetCompose();
      budgetPreview.textContent = text !== '' ? text : String(budgetDialog?.dataset.msgNothing || '');
    };
    const budgetOpen = () => {
      if (!(budgetDialog instanceof HTMLDialogElement)) return false;
      budgetFillYears();
      budgetFillVoices();
      budgetRefresh();
      if (typeof budgetDialog.showModal === 'function') budgetDialog.showModal();
      return true;
    };
    budgetYear?.addEventListener('change', () => {
      budgetFillVoices();
      budgetRefresh();
    });
    budgetVoice?.addEventListener('change', budgetRefresh);
    budgetDatum?.addEventListener('change', budgetRefresh);
    budgetDialog?.querySelector('[data-minutes-budget-cancel]')?.addEventListener('click', () => {
      budgetDialog.close();
    });
    budgetDialog?.addEventListener('cancel', (event) => {
      event.preventDefault();
      budgetDialog.close();
    });
    budgetInsertBtn?.addEventListener('click', () => {
      const text = budgetCompose();
      if (text === '' || !(budgetDialog instanceof HTMLDialogElement)) return;
      insertText(text);
      budgetDialog.close();
    });

    form.querySelectorAll('[data-minutes-insert]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const pending = btn.getAttribute('data-minutes-pending-text') || '';
        if (btn.getAttribute('data-minutes-insert') !== 'budget') {
          insertText(pending);
          return;
        }
        if (budgetData.years?.length > 0 && budgetOpen()) return;
        // No budget data on this instance: keep the previous behaviour (pre-computed summary).
        insertText(btn.getAttribute('data-minutes-budget-text') || '');
      });
    });


    // ── Votes are bound to the people entitled to vote ────────────────────────────────────
    // Present directors (board) or members present + proxies (assembly) are the maximum number
    // of votes per agenda point. The abstentions are the remainder and the outcome is derived
    // from the numbers; “Rejected” and “Not voted” stay a manual override.
    const votingParticipants = () => {
      const scope = [...form.querySelectorAll('[data-minutes-attendance-scope]')]
        .find((el) => el instanceof HTMLElement && !el.hidden);
      if (!(scope instanceof HTMLElement)) return 0;
      const mode = scope.getAttribute('data-minutes-attendance-scope') || '';
      const root = scope.querySelector('[data-minutes-attendance]');
      if (!(root instanceof HTMLElement)) return 0;
      let count = 0;
      root.querySelectorAll('[data-minutes-attendee]').forEach((row) => {
        const control = row.querySelector('select');
        if (!(control instanceof HTMLSelectElement)) return;
        const value = control.value;
        if (value === 'present') {
          count += 1;
        } else if (mode === 'assembly' && value === 'delegate') {
          // A proxy carries the vote of the member who delegated it.
          count += 1;
        }
      });
      return count;
    };
    const agendaVoteValue = (input) => {
      const value = Number(input instanceof HTMLInputElement ? input.value : 0);
      return Number.isFinite(value) && value > 0 ? Math.floor(value) : 0;
    };
    const syncAgendaItem = (item) => {
      const total = votingParticipants();
      const cap = item.querySelector('[data-minutes-agenda-cap]');
      if (cap instanceof HTMLElement) {
        const template = form.dataset.msgVoteCap || '';
        cap.textContent = total > 0 && template !== '' ? template.replace(':count', String(total)) : '';
        cap.hidden = cap.textContent === '';
      }
      const yesInput = item.querySelector('[data-minutes-agenda-vote="yes"]');
      const noInput = item.querySelector('[data-minutes-agenda-vote="no"]');
      const abstainInput = item.querySelector('[data-minutes-agenda-vote="abstain"]');
      const outcomeSelect = item.querySelector('[data-minutes-agenda-outcome]');
      if (!(yesInput instanceof HTMLInputElement) || !(noInput instanceof HTMLInputElement)) return;
      if (total <= 0) return; // free document: nothing to bind the votes to
      yesInput.max = String(total);
      noInput.max = String(total);
      const yes = Math.min(agendaVoteValue(yesInput), total);
      const no = Math.min(agendaVoteValue(noInput), total - yes);
      if (yesInput.value !== '' && String(yes) !== yesInput.value) yesInput.value = String(yes);
      if (noInput.value !== '' && String(no) !== noInput.value) noInput.value = String(no);
      const abstain = total - yes - no;
      if (abstainInput instanceof HTMLInputElement) abstainInput.value = String(abstain);
      // A manual “Rejected” / “Not voted” is remembered on the card: any other outcome is derived.
      if (outcomeSelect instanceof HTMLSelectElement && item.dataset.outcomeLocked !== '1') {
        let auto = 'not_voted';
        if (yes > 0 || no > 0) {
          auto = (no === 0 && abstain === 0 && yes === total)
            ? 'unanimous'
            : (yes > no ? 'majority' : 'rejected');
        }
        if (auto !== outcomeSelect.value) outcomeSelect.value = auto;
      }
    };
    const syncAgendaVotes = () => {
      if (!(agendaList instanceof HTMLElement)) return;
      agendaList.querySelectorAll('[data-minutes-agenda-item]').forEach((item) => {
        if (item instanceof HTMLElement) syncAgendaItem(item);
      });
    };
    if (agendaList instanceof HTMLElement) {
      const agendaItemOf = (target) => (target instanceof Element
        ? target.closest('[data-minutes-agenda-item]')
        : null);
      agendaList.addEventListener('input', (event) => {
        const item = agendaItemOf(event.target);
        if (item instanceof HTMLElement) syncAgendaItem(item);
      });
      agendaList.addEventListener('change', (event) => {
        const item = agendaItemOf(event.target);
        if (!(item instanceof HTMLElement)) return;
        // Picking “Rejected” or “Not voted” by hand freezes the outcome for this agenda point;
        // going back to a computed outcome releases the lock.
        const target = event.target;
        if (target instanceof HTMLSelectElement && target.hasAttribute('data-minutes-agenda-outcome')) {
          if (target.value === 'rejected' || target.value === 'not_voted') {
            item.dataset.outcomeLocked = '1';
          } else {
            delete item.dataset.outcomeLocked;
          }
        }
        syncAgendaItem(item);
      });
    }

    // Quorum / attendance counters (board and assembly both update live).
    const attendanceRoots = [...form.querySelectorAll('[data-minutes-attendance]')];
    const updateQuorum = () => {
      attendanceRoots.forEach((attendanceRoot) => {
        const mode = attendanceRoot.getAttribute('data-minutes-attendance') || 'board';
        const rows = [...attendanceRoot.querySelectorAll('[data-minutes-attendee]')];
        let present = 0;
        let delegations = 0;
        rows.forEach((row) => {
          const control = row.querySelector('select, input[type="radio"]:checked');
          const value = control instanceof HTMLSelectElement
            ? control.value
            : (control instanceof HTMLInputElement ? control.value : '');
          if (value === 'present') present += 1;
          if (value === 'delegate') delegations += 1;
        });
        const total = rows.length;
        const set = (sel, value) => {
          const el = attendanceRoot.querySelector(sel);
          if (el instanceof HTMLElement) el.textContent = String(value);
        };
        set('[data-minutes-present-count]', present);
        set('[data-minutes-total-count]', total);
        set('[data-minutes-delegation-count]', delegations);
        const valid = total > 0 && present + delegations >= Math.floor(total / 2) + 1;
        const badge = attendanceRoot.querySelector('[data-minutes-quorum-state]');
        if (badge instanceof HTMLElement) {
          badge.textContent = valid ? (badge.dataset.labelOk || '') : (badge.dataset.labelMissing || '');
          badge.classList.toggle('is-ok', valid);
          badge.classList.toggle('is-missing', !valid);
        }
        if (mode === 'assembly') {
          // Statutory delegation cap: warn when one delegate holds more proxies than allowed.
          const limitInput = form.querySelector('[name="delegation_limit"]');
          const limit = limitInput instanceof HTMLInputElement ? Math.max(0, Number(limitInput.value || 0)) : 0;
          const counts = {};
          attendanceRoot.querySelectorAll('[name^="member_delegate_to"]').forEach((input) => {
            if (!(input instanceof HTMLInputElement)) return;
            const name = String(input.value || '').trim().toLowerCase();
            if (name === '') return;
            counts[name] = (counts[name] || 0) + 1;
          });
          const over = limit > 0 && Object.values(counts).some((c) => c > limit);
          const warn = attendanceRoot.querySelector('[data-minutes-delegation-warning]');
          if (warn instanceof HTMLElement) warn.hidden = !over;
        }
      });
      // Attendance changed: the votes available per agenda point change with it.
      syncAgendaVotes();
    };
    attendanceRoots.forEach((rootEl) => rootEl.addEventListener('change', updateQuorum));
    form.querySelectorAll('[name^="member_delegate_to"]').forEach((input) => {
      input.addEventListener('input', updateQuorum);
    });
    form.querySelector('[name="delegation_limit"]')?.addEventListener('input', updateQuorum);
    updateQuorum();

    // Presence mode: in-person place vs video-conference link.
    const syncPlace = () => {
      const value = form.querySelector('input[name="minutes_place_mode"]:checked')?.value || 'in_person';
      const video = value === 'video';
      form.querySelectorAll('[data-minutes-place-block]').forEach((block) => {
        if (!(block instanceof HTMLElement)) return;
        const wanted = block.getAttribute('data-minutes-place-block');
        block.hidden = wanted === 'video' ? value !== 'video' : value !== 'in_person';
      });
      // The platform belongs to the minute: mandatory only while the video block is in use
      // (a hidden required field would block the save with an error nobody can see).
      form.querySelectorAll('input[name="minutes_video_platform"]').forEach((input) => {
        if (input instanceof HTMLInputElement) input.required = video;
      });
    };
    form.querySelectorAll('input[name="minutes_place_mode"]').forEach((input) => {
      input.addEventListener('change', syncPlace);
    });
    syncPlace();

    // Formal data: a convocation cannot be dated after the meeting, and its date becomes
    // mandatory as soon as the operator declares the meeting duly convened.
    const minutesDateInput = form.querySelector('[name="minutes_date"]');
    const convocationInput = form.querySelector('[name="minutes_convocation_date"]');
    const convokedInput = form.querySelector('[name="minutes_convoked"]');
    const syncConvocation = () => {
      if (!(convocationInput instanceof HTMLInputElement)) return;
      const meetingDate = minutesDateInput instanceof HTMLInputElement ? minutesDateInput.value : '';
      const noticeDays = Number(form.dataset.convocationNoticeDays || 0);
      const convoked = convokedInput instanceof HTMLInputElement && convokedInput.checked;
      const value = convocationInput.value;
      let message = '';
      if (meetingDate !== '' && value !== '') {
        const shifted = (days) => {
          const date = new Date(`${meetingDate}T00:00:00`);
          date.setDate(date.getDate() + days);
          const pad = (part) => String(part).padStart(2, '0');
          return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
        };
        // Same window as the server (MinutesService::save): on or before the sitting, at least the
        // statutory notice before it when the convocation is declared regular, never more than a
        // year older.
        const oldest = shifted(-365);
        if (value > meetingDate) {
          message = form.dataset.msgConvocationAfter || '';
        } else if (convoked && noticeDays > 0 && value > shifted(-noticeDays)) {
          message = (form.dataset.msgConvocationNotice || '').replace(':days', String(noticeDays));
        } else if (value < oldest) {
          message = form.dataset.msgConvocationTooOld || '';
        }
      }
      // Only the custom validity message carries the rule. Assigning `min`/`max` on a date input
      // while the operator is typing makes the browser sanitise the control and erase the digits
      // just entered, so the field is never rewritten: the inline message explains the statutory
      // notice instead, and it is refreshed as soon as the meeting date or the “duly convened”
      // box changes.
      convocationInput.setCustomValidity(message);
      if (convokedInput instanceof HTMLInputElement) {
        convocationInput.required = convokedInput.checked;
      }
      liveValidate(convocationInput);
    };
    minutesDateInput?.addEventListener('change', syncConvocation);
    minutesDateInput?.addEventListener('input', syncConvocation);
    convokedInput?.addEventListener('change', syncConvocation);
    convocationInput?.addEventListener('change', syncConvocation);
    convocationInput?.addEventListener('blur', syncConvocation);
    syncConvocation();

    // Meeting platform: the link placeholder follows the chosen provider (no URL is invented).
    const videoLinkInput = form.querySelector('[name="minutes_video_link"]');
    const platformPlaceholders = {
      socly: 'https://socly.it/…',
      teams: 'https://teams.microsoft.com/l/meetup-join/…',
      google_meet: 'https://meet.google.com/…',
      zoom: 'https://zoom.us/j/…',
      whatsapp: 'https://call.whatsapp.com/video/…',
      jitsi: 'https://meet.jit.si/…',
      other: 'https://…',
    };
    // “Socly” is this very installation: the link is the current origin (scheme + host, no
    // path or query) and the field is locked — nothing is invented and nothing can be mistyped.
    const soclyOrigin = window.location.origin
      || `${window.location.protocol}//${window.location.host}`;
    let soclyAutoValue = '';
    const syncVideoPlatform = () => {
      const platform = form.querySelector('input[name="minutes_video_platform"]:checked')?.value || '';
      const mode = form.querySelector('input[name="minutes_place_mode"]:checked')?.value || 'in_person';
      if (!(videoLinkInput instanceof HTMLInputElement)) return;
      videoLinkInput.placeholder = platformPlaceholders[platform] || 'https://…';
      if (platform === 'socly') {
        videoLinkInput.value = soclyOrigin;
        soclyAutoValue = soclyOrigin;
      } else if (soclyAutoValue !== '' && videoLinkInput.value === soclyAutoValue) {
        // Leaving Socly: drop the auto-filled domain instead of sending it as a Teams/Zoom link.
        videoLinkInput.value = '';
        soclyAutoValue = '';
      }
      const locked = platform === 'socly';
      videoLinkInput.readOnly = locked;
      if (locked) {
        videoLinkInput.setAttribute('aria-disabled', 'true');
      } else {
        videoLinkInput.removeAttribute('aria-disabled');
      }
      // “Other / link” only exists to carry a URL: without it the record is incomplete.
      videoLinkInput.required = mode === 'video' && platform === 'other';
    };
    form.querySelectorAll('input[name="minutes_video_platform"]').forEach((input) => {
      input.addEventListener('change', syncVideoPlatform);
    });
    form.querySelectorAll('input[name="minutes_place_mode"]').forEach((input) => {
      input.addEventListener('change', syncVideoPlatform);
    });
    syncVideoPlatform();

    form.addEventListener('submit', (event) => {
      if (event.defaultPrevented) return;
      const current = step;
      // The form is `novalidate`: otherwise the browser refuses to submit — with no message at all —
      // as soon as one control inside a hidden step is invalid (“Crea nuovo verbale” looked dead).
      // Every step is checked here and the first failing one is revealed with its banner.
      for (let s = 1; s <= total; s += 1) {
        step = s;
        if (validateStep({ includeHidden: true, focus: false })) continue;
        event.preventDefault();
        showStep(s);
        validateStep({ includeHidden: true, focus: true });
        return;
      }
      step = current;
    });

    // Template switch: archive category/number, attendance scope and agenda defaults.
    const readJson = (selector) => {
      const el = form.querySelector(selector);
      if (!(el instanceof HTMLScriptElement)) return {};
      try {
        return JSON.parse(el.textContent || '{}') || {};
      } catch (err) {
        return {};
      }
    };
    const numbersMap = readJson('[data-minutes-numbers]');
    const modesMap = readJson('[data-minutes-template-modes]');
    const defaultsMap = readJson('[data-minutes-template-defaults]');
    const numberInput = form.querySelector('[data-minutes-number]');
    let numberTouched = false;
    numberInput?.addEventListener('input', () => {
      numberTouched = true;
    });
    let templateReady = false;

    const fillDefaultAgenda = (items) => {
      if (!(agendaList instanceof HTMLElement) || !(agendaTemplate instanceof HTMLTemplateElement) || !Array.isArray(items)) return;
      if (items.length === 0) return;
      agendaList.innerHTML = '';
      items.forEach((title) => {
        const node = agendaTemplate.content.firstElementChild?.cloneNode(true);
        if (!(node instanceof HTMLElement)) return;
        const input = node.querySelector('input[name="agenda_title[]"]');
        if (input instanceof HTMLInputElement) input.value = String(title || '');
        agendaList.appendChild(node);
      });
      renumber();
    };

    const syncTemplate = (prefill = false) => {
      const type = form.querySelector('input[name="minutes_type"]:checked')?.value || '';
      const mode = String(modesMap[type] || 'free');
      form.querySelectorAll('[data-minutes-attendance-scope]').forEach((scope) => {
        if (!(scope instanceof HTMLElement)) return;
        scope.hidden = scope.getAttribute('data-minutes-attendance-scope') !== mode;
      });
      const category = mode === 'board' ? 'board_minutes' : 'minutes';
      if (numberInput instanceof HTMLInputElement && !numberTouched && numbersMap[category]) {
        numberInput.value = String(numbersMap[category]);
      }
      if (prefill && agendaList instanceof HTMLElement && agendaTemplate instanceof HTMLTemplateElement) {
        const titles = [...agendaList.querySelectorAll('input[name="agenda_title[]"]')];
        if (titles.every((el) => el instanceof HTMLInputElement && el.value.trim() === '')) {
          fillDefaultAgenda(defaultsMap[type] || []);
        }
      }
    };
    form.querySelectorAll('input[name="minutes_type"]').forEach((input) => {
      input.addEventListener('change', () => {
        syncTemplate(templateReady);
        templateReady = true;
        updateQuorum();
      });
    });
    syncTemplate(false);

    // The cards are painted server-side with `is-selected` on the initial value. A radio change
    // must repaint the whole group, otherwise the first card keeps its highlighted border and two
    // options look selected at the same time (tipo di verbale, sede, stato del verbale).
    const paintMinutesChoiceCards = () => {
      form.querySelectorAll('.tessera-choice-card > input[type="radio"]').forEach((input) => {
        const card = input.closest('.tessera-choice-card');
        if (card) card.classList.toggle('is-selected', !!input.checked);
      });
    };
    form.querySelectorAll('.tessera-choice-card > input[type="radio"]').forEach((input) => {
      input.addEventListener('change', paintMinutesChoiceCards);
    });
    paintMinutesChoiceCards();

    // Quick search inside the assembly attendance list.
    const memberSearch = form.querySelector('[data-minutes-member-search]');
    if (memberSearch instanceof HTMLInputElement) {
      memberSearch.addEventListener('input', () => {
        const term = memberSearch.value.trim().toLowerCase();
        form.querySelectorAll('[data-minutes-member-row]').forEach((row) => {
          if (!(row instanceof HTMLElement)) return;
          row.hidden = term !== '' && !String(row.dataset.search || '').includes(term);
        });
      });
    }

    showStep(serverErrorStep > 0 ? serverErrorStep : 1);
  });
}

/**
 * “Gestione prestiti” — “Collega a prestito”: every loan section carries its own dialog with the
 * open loans of that side, so the picker is already filtered when it opens. The click only stores
 * the movement that is being linked (id for the hidden field, sentence for the dialog header).
 */
function initTreasuryLoanLinks() {
  document.querySelectorAll('[data-loan-section]').forEach((section) => {
    if (!(section instanceof HTMLElement)) return;
    const dialog = section.querySelector('[data-loan-link-dialog]');
    if (!(dialog instanceof HTMLDialogElement)) return;
    const form = dialog.querySelector('[data-loan-link-form]');
    const movementInput = dialog.querySelector('[data-loan-link-movement]');
    const context = dialog.querySelector('[data-loan-link-context]');
    const select = dialog.querySelector('select[name="loan_id"]');
    const closeDialog = () => {
      if (typeof dialog.close === 'function') {
        dialog.close();
      } else {
        dialog.removeAttribute('open');
      }
    };
    dialog.querySelectorAll('[data-loan-link-close]').forEach((btn) => {
      btn.addEventListener('click', closeDialog);
    });
    dialog.addEventListener('click', (event) => {
      // Clicks on the backdrop target the dialog element itself.
      if (event.target === dialog) closeDialog();
    });
    section.addEventListener('click', (event) => {
      const target = event.target;
      if (!(target instanceof Element)) return;
      const trigger = target.closest('[data-loan-link-open]');
      if (!(trigger instanceof HTMLElement)) return;
      if (form instanceof HTMLFormElement) form.reset();
      if (movementInput instanceof HTMLInputElement) movementInput.value = trigger.dataset.movementId || '';
      if (context instanceof HTMLElement) context.textContent = trigger.dataset.movementContext || '';
      if (select instanceof HTMLSelectElement) select.value = '';
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', 'open');
      }
      if (select instanceof HTMLSelectElement) select.focus();
    });
  });
}

/**
 * “Gestione prestiti” — “Registra restituzione / rimborso”: the settlement may already sit in the
 * cash book, so the button asks first — associate an existing movement (searched live among the
 * settlements of that side, `GET /treasury/loans/settlements`) or record a new one (the plain link
 * on the movement form, which stays the no-JS fallback). Picking a row fills the movement of the
 * form that links it to the chosen open loan, and preselects the loan of the same counterparty.
 */
function initTreasuryLoanSettle() {
  document.querySelectorAll('[data-loan-section]').forEach((section) => {
    if (!(section instanceof HTMLElement)) return;
    const dialog = section.querySelector('[data-loan-settle-dialog]');
    if (!(dialog instanceof HTMLElement)) return;
    const trigger = section.querySelector('[data-loan-settle-open]');
    if (!(trigger instanceof HTMLElement)) return;
    const side = dialog.getAttribute('data-side') || 'received';
    const endpoint = dialog.getAttribute('data-search-url') || '';
    const emptyText = dialog.getAttribute('data-empty-text') || '';
    const errorText = dialog.getAttribute('data-error-text') || '';
    const linkedText = dialog.getAttribute('data-linked-text') || '';
    const choice = dialog.querySelector('[data-loan-settle-choice]');
    const existingButton = dialog.querySelector('[data-loan-settle-existing]');
    const form = dialog.querySelector('[data-loan-settle-form]');
    const queryInput = dialog.querySelector('[data-loan-settle-query]');
    const results = dialog.querySelector('[data-loan-settle-results]');
    const status = dialog.querySelector('[data-loan-settle-status]');
    const picked = dialog.querySelector('[data-loan-settle-context]');
    const movementInput = dialog.querySelector('[data-loan-settle-movement]');
    const select = dialog.querySelector('select[name="loan_id"]');
    const submit = dialog.querySelector('[data-loan-settle-submit]');
    let timer = null;
    let request = 0;

    const normalize = (value) => String(value || '').trim().toLowerCase().replace(/\s+/g, ' ');

    const closeDialog = () => {
      if (typeof dialog.close === 'function') {
        dialog.close();
      } else {
        dialog.removeAttribute('open');
      }
    };

    const clearPick = () => {
      if (movementInput instanceof HTMLInputElement) movementInput.value = '';
      if (picked instanceof HTMLElement) {
        picked.textContent = '';
        picked.hidden = true;
      }
      if (submit instanceof HTMLButtonElement) submit.disabled = true;
      if (select instanceof HTMLSelectElement) select.value = '';
    };
    const pick = (row) => {
      if (results instanceof HTMLElement) {
        results.querySelectorAll('[data-loan-settle-pick]').forEach((item) => {
          if (item instanceof HTMLElement) item.setAttribute('aria-pressed', item === row ? 'true' : 'false');
        });
      }
      if (movementInput instanceof HTMLInputElement) movementInput.value = row.dataset.id || '';
      if (picked instanceof HTMLElement) {
        picked.textContent = row.dataset.context || '';
        picked.hidden = (row.dataset.context || '') === '';
      }
      // The loan of the same counterparty is the likely target: preselect it when the option
      // carries that name, otherwise the operator picks the loan by hand.
      if (select instanceof HTMLSelectElement) {
        const party = normalize(row.dataset.party || '');
        let match = '';
        if (party !== '') {
          Array.from(select.options).forEach((option) => {
            if (match !== '' || option.value === '') return;
            if (normalize(option.textContent).includes(party)) match = option.value;
          });
        }
        select.value = match;
      }
      if (submit instanceof HTMLButtonElement) submit.disabled = false;
    };

    const render = (movements) => {
      if (!(results instanceof HTMLElement)) return;
      results.textContent = '';
      if (movements.length === 0) {
        if (status instanceof HTMLElement) status.textContent = emptyText;
        return;
      }
      if (status instanceof HTMLElement) status.textContent = '';
      movements.forEach((movement) => {
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'loan-settle-result';
        button.setAttribute('data-loan-settle-pick', '');
        button.setAttribute('aria-pressed', 'false');
        button.dataset.id = String(movement.id || '');
        button.dataset.party = String(movement.party || '');
        button.dataset.context = String(movement.context || '');
        const date = document.createElement('span');
        date.className = 'loan-settle-result-date';
        date.textContent = String(movement.date_formatted || '');
        const label = document.createElement('span');
        label.className = 'loan-settle-result-label';
        const text = String(movement.label || '');
        const party = String(movement.party || '');
        label.textContent = party !== '' && normalize(party) !== normalize(text) ? text + ' · ' + party : text;
        const category = document.createElement('span');
        category.className = 'loan-settle-result-category';
        category.textContent = String(movement.category_label || '');
        const amount = document.createElement('span');
        amount.className = 'loan-settle-result-amount';
        amount.textContent = String(movement.amount_formatted || '');
        button.append(date, label, category, amount);
        if (movement.linked && linkedText !== '') {
          const tag = document.createElement('span');
          tag.className = 'loan-tag';
          tag.textContent = linkedText;
          button.append(tag);
        }
        button.addEventListener('click', () => pick(button));
        item.append(button);
        results.append(item);
      });
    };
    const search = () => {
      if (endpoint === '') return;
      const query = queryInput instanceof HTMLInputElement ? queryInput.value.trim() : '';
      const current = ++request;
      clearPick();
      if (status instanceof HTMLElement) status.textContent = '';
      fetch(endpoint + '?side=' + encodeURIComponent(side) + '&q=' + encodeURIComponent(query), {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      })
        .then((response) => (response.ok ? response.json() : Promise.reject(new Error('http'))))
        .then((payload) => {
          if (current !== request) return;
          render(Array.isArray(payload && payload.movements) ? payload.movements : []);
        })
        .catch(() => {
          if (current !== request) return;
          if (status instanceof HTMLElement) status.textContent = errorText;
        });
    };

    const openDialog = () => {
      if (form instanceof HTMLFormElement) form.reset();
      if (choice instanceof HTMLElement) choice.hidden = false;
      if (form instanceof HTMLElement) form.hidden = true;
      if (status instanceof HTMLElement) status.textContent = '';
      if (results instanceof HTMLElement) results.textContent = '';
      clearPick();
      if (typeof dialog.showModal === 'function') {
        dialog.showModal();
      } else {
        dialog.setAttribute('open', 'open');
      }
      if (existingButton instanceof HTMLElement) existingButton.focus();
    };

    trigger.addEventListener('click', (event) => {
      event.preventDefault();
      openDialog();
    });

    if (existingButton instanceof HTMLElement) {
      existingButton.addEventListener('click', () => {
        if (choice instanceof HTMLElement) choice.hidden = true;
        if (form instanceof HTMLElement) form.hidden = false;
        if (queryInput instanceof HTMLInputElement) queryInput.focus();
        search();
      });
    }

    if (queryInput instanceof HTMLInputElement) {
      queryInput.addEventListener('input', () => {
        if (timer !== null) window.clearTimeout(timer);
        timer = window.setTimeout(search, 250);
      });
      // Enter inside the search must search again, not send the form with no movement picked.
      queryInput.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        search();
      });
    }

    dialog.querySelectorAll('[data-loan-settle-close]').forEach((button) => {
      button.addEventListener('click', closeDialog);
    });
    dialog.addEventListener('click', (event) => {
      if (event.target === dialog) closeDialog();
    });
  });
}
