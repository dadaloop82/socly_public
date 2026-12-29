# Risks and mitigations

Living risk register for Socly. Update when incidents or near-misses happen. See also [LESSONS_LEARNED.md](LESSONS_LEARNED.md).

| Risk | Impact | Likelihood | Mitigation |
|------|--------|------------|------------|
| Unauthorized member delete / settings change | High | Med | Route permissions + CSRF; system admin not deletable; audit log |
| Credential stuffing / brute-force login | High | Med | Server-side rate limit (IP+email); strong passwords at install |
| Session fixation / theft | High | Low | Regenerate ID on login; httponly; Secure on HTTPS; SameSite |
| CSRF on state-changing forms | High | Med | Global CSRF middleware; token in forms + optional header |
| PII leakage via logs or error pages | High | Med | No POST/session dumps; generic errors when `APP_DEBUG=false` |
| Duplicate / conflicting member records | Med | Med | Duplicate check on identity fields; unique `member_number` |
| Invalid fiscal codes stored as truth | Med | Med | Algorithm validation; no silent birthplace defaults |
| Plugin with malicious code | High | Low | Trusted sources only; disable without data loss |
| Misconfigured document root exposing `.env` / storage | High | Med | `public/` only; `.htaccess` deny for sensitive patterns |
| Encrypted settings unreadable after key loss | High | Low | Backup `.env` `APP_KEY` with disaster recovery procedure |
| GDPR / retention mishandling | Med | Med | GDPR toggle; export; future retention tools on roadmap |
| Incomplete OCR of statute/privacy PDFs (legal document truncated) | High | Med | Read every page, track `complete`/`partial`, warn in the wizard, never inject truncation notes |
| Association contact data sent to the vendor without clear control | High | Low | Explicit consent (default on, revocable), demo instances excluded, hashed token, data minimisation |
| Hardcoded maintenance SuperAdmin credentials | High | Low | Only digests in code, password reset/UI changes blocked, legacy system admins demoted, rotate by release if compromised |
| Public geocoder (Photon/Nominatim) slow or unavailable | Med | Low | Lookups run **after** the response, stop after repeated misses, coordinates cached on disk; failed places are retried later, and the map degrades without blocking any page |
| Presence exposes another operator's draft (possibly personal data) to connected operators | Med | Low | Only authenticated operators, behind the record permission; allowlisted field name + 300-character draft, never password/file/checkbox values, released after 45 s; “open where they are working” links are built server-side |
| Treasury dashboard slower on very large cash books | Low | Med | Aggregate SQL (`GROUP BY` month / account / beneficiary), 12-month window and top-5 limits; no per-row loop and no extra query per card |
| Two money readings mixed (cost gross of the withholding vs cash with the F24 included) | Med | Med | Budget, comparison and RUNTS Model D read the cost gross (`BUDGET_AMOUNT_SQL`) and skip the F24 rows (`BUDGET_ROW_SQL`); cash statement, balances and opening positions keep the plain `amount`. Known gap: the `BudgetService::statistics()` aggregates are still cash-based, and the volunteer quota of the award decree stays outside both the cash book and the Model D |

## Explicitly rejected patterns

- Magic `user_id === 1` bypass
- Referer / query-string “authentication”
- Unauthenticated emergency DB import in core
- Secrets in documentation files
- CSRF only on the login form
