# Lessons learned (from legacy rewrite)

This document captures mistakes and costly fixes from the previous membership codebase (`_baseProject`). **Socly must not repeat them.** When in doubt, prefer the practice in the right column.

## Security

| Anti-pattern (legacy) | Socly practice |
|----------------------|----------------|
| Auth commented out / deferred; deletes without permission checks | Every mutating route has `mw.auth` + explicit permission; fail closed |
| CSRF documented but applied only on login | Global `mw.csrf` on all POST/PUT/PATCH/DELETE; accept body `_token` **and** `X-CSRF-Token` |
| “Auth” via Referer / query flags (e.g. signage) | Never trust Referer; device/API tokens only when we add those plugins |
| Emergency restore / import DB without auth | No unauthenticated destructive endpoints in core |
| Secrets (tokens) pasted in markdown | Env / secrets only; never commit credentials |
| `user_id == 1` always allowed | Only `is_system_admin` flag / explicit permissions — no magic IDs |
| Login rate limit stored in session (clear cookie = reset) | Server-side rate limit by IP + email in `storage/` |
| Session cookie without `Secure` on HTTPS | `httponly`, `SameSite=Lax`, `secure` when request is HTTPS |
| Logging full `$_POST` / `$_SESSION` (PII) | Structured logs with IDs; never dump passwords, CF, full payloads |
| “Fixing” a security concern by shipping a disabled stub of a credential-verifying class | Keep one signed implementation in every edition and protect the upgrade path: an instance updating itself must never install a build that revokes its own SuperAdmin (`UpdateService::masterLockoutGuard()`), and a revoked session is closed with an explicit notice |
| Destroying a session and reusing the id for the flash notice | Destroy + `session_id('')` + `session_start()` + `session_regenerate_id(true)`: the notice must live in the session the browser actually owns, and a successful login clears stale notices |
| Retrying a shared credential hardcoded in the product sources | Two Argon2id master hashes were once committed and had to be removed (git history keeps them forever). Signed per-install credentials by default; a fixed credential only in the hosted/private build, stored as a masked hash in a file excluded from the public export, with a regression check that no `$argon2id$` hash is committed |

## Data integrity

| Anti-pattern (legacy) | Socly practice |
|----------------------|----------------|
| Duplicate members caught only in PHP, index added late | App-level duplicate check (name+surname+DOB) + DB unique on `member_number` |
| Create vs update validation drifted | Same `Validator` rules / field definitions for create and update |
| Fiscal code: format-only, silent default birth place | Real CF check digit; no invented defaults that forge identity |
| Gender / QR enums inconsistent across layers | One enum end-to-end (DB + validator + UI) |
| Renumbering member PKs breaking FKs | Stable surrogate IDs; never renumber; use `member_number` as business id |
| Permission keys renamed repeatedly | Stable catalogue in `Socly\Support\Permission` |
| User-facing SuperAdmin creation | Single built-in maintenance account; `is_system_admin` is never settable from the UI |
| Uniqueness on email with empty string vs NULL confusion | Normalize empty optional fields to `null` before store/unique checks |
| One column carrying both the meaning and the sign of a row | Keep `budget_items.kind` (nature: expense, investment, project, income, grant) next to `direction` (accounting sign): a capital expense stays an expense, a restricted grant stays income, and every total keeps summing `direction` only |
| Offering “create another” for a yearly document | One document per fiscal year: list only the free years and link the open draft until it is approved or deleted, instead of accepting a second document that the service then rejects |

## Document extraction (OCR)

| Anti-pattern | Socly practice |
|--------------|----------------|
| Assuming `pdftoppm` writes `<prefix>-1.png` for every page | With `-f/-l` poppler names files after the real page number (`p3-3.png`); resolve with `glob($prefix . '-*.png')` |
| Silent page/time caps on legal-document OCR | The background worker reads every page (no cap, 30-minute budget); caps exist only as documented guards |
| Injecting “text truncated…” notes into extracted text | Return `text` + `complete` + `truncated` separately; show a UI warning and never mutate the official document |
| Copying OCR output into every locale | Store Italian only (`{it, de:"", en:""}`) and translate later |
| Byte caps that silently rewrite settings | Legal texts are `LONGTEXT`: keep caps generous and never persist shortened copies with markers |
| Probing absolute paths (`/usr/bin/pdftotext`, `/usr/bin/php8.4`) with a bare `is_file()` | Plesk sets `open_basedir`: the probe raises a warning, our error handler throws and OCR/worker discovery dies with a misleading message. Probe with `@`, add `PHP_BINDIR`, then fall back to `command -v` (exec is not bound by `open_basedir`) and trust its absolute answer |
| One `try/catch` around download **and** OCR in the setup import | Keep them separate: `runts_docs_fail` only when attachments could not be downloaded; OCR failures get their own key (`runts_docs_ocr_fail`) and a logged `setup.runts_docs_ocr_failed` |

## Frontend (UI/JS)

| Anti-pattern | Socly practice |
|--------------|----------------|
| Calling `form.requestSubmit()` while a modal `<dialog>` is open | The rest of the page is inert, so constraint validation shows no bubble and cannot focus the field: the click looks like it does nothing. Close the dialog first, then submit and fall back to `reportValidity()` if the submit was blocked |
| Styling a toggleable container with `display: grid` / `flex` and hiding it with the `hidden` attribute | The class rule wins over the user-agent `[hidden] { display: none }`, so the box stays on screen (only its fields looked disabled): always add the explicit `.block[hidden] { display: none !important; }` override when JS toggles it |
| Letting a chart legend grow with the data | Above three entries the legend takes more room than the plot: hide it (`chartLegendOptions()`) and keep the tooltip, which already names every series |
| Building a “jump to the colleague” link from client input | Presence returns a server-built URL, behind the same component flag and permission as the page: the client only navigates, it never composes a path (no link for the own badge or idle sessions) |
| Submitting a form programmatically without its save button | `requestSubmit()` without a submitter drops the button's name/value (`action=save`, `data-tpl-submit`) and skips its click handlers: pick the first non-destructive submit button and `.click()` it |

## Money, numbers and autosave

| Anti-pattern | Socly practice |
|--------------|----------------|
| Formatting money with `Intl.NumberFormat` | A reduced ICU build returns `9000,00` (no grouping) and the euro sign silently drops to the next line. Format amounts from an explicit separator map (it/de `.` + `,`, en `,` + `.`), keep the currency as a suffix and set `white-space: nowrap` on money cells and totals |
| Autosaving a grid whose rows are created server-side | The debounced POST must return the ids of the new sections and lines and the page must apply them; otherwise the next autosave posts `item_id=0` again and duplicates every row |
| Running a public geocoder inside the request | A slow provider hangs the page. Queue the lookups after the response (`fastcgi_finish_request()`) and retry missed places later, instead of asking the administrator to run a CLI script |
| Background work after `fastcgi_finish_request()` | The PHP session file stays locked for the whole request, so the user's next click (save, navigation) waits for the background job — minutes with a slow geocoder. Call `session_write_close()` and `ignore_user_abort(true)` before starting the pass |
| Hiding the grid while moving cards | Users cannot see where a card will land: show the slots while dragging/resizing (and while the manage panel is open) and preview the new order live before the drop |
| Reading a cost from the amount that left the bank and adding the F24 payment on top | A withheld invoice is one cost, not two: read costs **gross** of the withholding (`TreasuryService::BUDGET_AMOUNT_SQL`) and skip the F24 rows (`BUDGET_ROW_SQL`) in the budget, the comparison and the RUNTS Model D, while balances, opening positions and the cash statement keep reading the plain `amount` (F24 included). Two readings, never mixed: the cash balances, the report does not double count |
| Letting a notional figure (volunteer quota, in-kind share) flow through the cash book | Keep it on the document that defines it (the award decree on the `budgets` row): it is subtracted only from the target the year's cash is compared with, never becomes a movement and never reaches the Model D |

## Geocoding (addresses)

| Anti-pattern | Socly practice |
|--------------|----------------|
| Asking Photon for `osm_tag=highway` only | Squares and parks are `place`/`leisure` features: “Piazza Matteotti” came back empty. Skip the filter for square-ish names (piazza/largo/parco/platz…) and retry unfiltered when the filtered pass has nothing usable |
| Comparing the typed street with plain equality against the OSM name | OSM names are often bilingual (“Piazza Giacomo Matteotti - Giacomo-Matteotti-Platz”): split on ` - `/` / `, normalize, and accept a typed name when every one of its words appears in the canonical one (“Piazza Matteotti” ⊂ “Piazza Giacomo Matteotti”) |
| Expecting the street field to hold only the street | Users paste the whole address (“Piazza Matteotti a Bolzano 39100”): strip a trailing “, city [CAP]”, “a/in city [CAP]” or “city CAP” before searching, but only with an explicit separator so “Via Roma” in Rome is never truncated |

## Setup & settings

| Anti-pattern | Socly practice |
|--------------|----------------|
| Re-requiring every wizard field when the user edits settings | Validate only what belongs to the section being saved: a step deferred in the wizard (“do it later”) must stay empty without blocking an unrelated edit (logo, colours, one field). Formats are still checked whenever a value is typed; only the association name is mandatory |
| Letting an automatic source (website scrape) win over an explicit user choice | Record who chose: `branding.logo_source = user` on a manual upload/pick, `scraped` when the scraper fills an empty slot. Scrapers may only fill gaps — never replace, and never resurrect a logo the user removed |
| Skipping a step because a guess filled it | Show the value and label its origin (“suggested by your site”), so the user can replace it before finishing |
| Adding a wizard step to the catalogue without updating the hosted sample seeder | The hosted sample (the “try it” button on the login page) then fails with a generic error because `isComplete()` still has that step: seed it in the sample seeder or let it defer optional steps; required ones must be surfaced with their title |

## Architecture & ops

| Anti-pattern (legacy) | Socly practice |
|----------------------|----------------|
| God controllers with inline SQL and debug `error_log` | Thin controllers → services → parameterized PDO |
| N+1 loops on dashboards | Aggregate queries / joins for list stats |
| Cache without invalidation; user input in cache keys | If caching is added: invalidate on write; never key by raw user search |
| Ad-hoc maintenance PHP mutating prod | Prefer migrations; reversible, documented jobs only |
| Thin RISKS.md ignoring real incidents | Keep `docs/RISKS.md` and this file updated when we find issues |
| Telemetry counters on guessed table/column names wrapped in `catch` → silent zeros | Check names against migrations; never hide “empty stats” behind a catch-all |
| JS `console.log` and duplicate asset files in prod | No debug console in shipped assets; no `-old` / `-backup` copies |
| Rewriting an official XLSX with `preg_replace('<c … ${attrs}>')` | PHP does **not** expand `${name}` in the replacement: the placeholder lands in the sheet, the XML is malformed and Excel shows an **empty file**. Inject the attributes with `preg_replace_callback`, handle self-closing `<c …/>`, drop `t="s"` when writing a number (otherwise it is read as a shared-string index) and keep the `<f>` formula next to the new cached `<v>` |
| Putting `url('/members?…')` in a hidden `redirect` field | `redirect()` prefixes the base, so the browser got `https://host/https://host/members?q=…` after a bulk action. Put the **path** in the form; `local_url_path()` (used by `redirect()`) reduces an absolute URL to its path, strips the app sub-directory and refuses anything that is not local, which also keeps open redirects out |

## Plugin boundary

- Domain extras (QR, events, signage, OAuth) stay **plugins**, never leak into core.
- Disabling a plugin must not delete data (already required).
- Plugin code is trusted — only install from known sources (`docs/PLUGIN_API.md`).

## Checklist before merging features

1. Auth + permission on every mutation?
2. CSRF covered (including AJAX headers if any)?
3. Validation shared create/update + DB constraint where uniqueness matters?
4. No PII in logs / flash of secrets?
5. No magic user IDs / Referer auth / unauthenticated restore?
6. i18n keys in IT/DE/EN?
7. Audit log for sensitive mutations?
8. OCR output that feeds official documents verified on a **multi-page** scanned PDF (page coverage,
   `complete` flag), not only on the first page?
