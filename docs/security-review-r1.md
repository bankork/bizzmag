# Security review: Release 1

**Version:** 1.0
**Date:** 2026-12-02
**Scope:** the API, the web app and the deployment of Release 1 (phases P0 to P6), against SRS v1.2 §10 (SEC-001 to SEC-024) and the OWASP ASVS 4.0 level 1 checklist (P6 plan H5).
**Status:** ready for the owner's sign-off (§6).

Each requirement has its evidence: a test that runs in CI on every change, a setting checked by `app:preflight` on the server, or a reason. "CI" means the GitHub workflows `ci.yml` (backend, frontend, browser tests, audits) and `verify-deploy.yml` (a real install in cPanel-like and VPS containers, then the smoke test).

## 1. Summary

| | Count |
|---|---|
| SEC requirements met | 20 of 24 |
| Met except a part that belongs to a later phase | 3 (SEC-017, 018, 019: the shared-device PIN parts, P8) |
| Not in Release 1 by plan | 1 (SEC-024 audit hash chain, a "Should", P8) |
| Open findings before go-live | 0 |
| Accepted findings | 2 moderate advisories in a build-time tool (§4) |

Found and fixed during this review: the nightly backup would have failed on a hosting database user without the PROCESS privilege (fixed with `--no-tablespaces`); `/up` did not report a lost database to the uptime monitor (fixed); signed-in API responses could be kept in the browser's disk cache (now `no-store`); preflight blocked a production install until the off-site bucket existed (now a warning, and go-live waits for it on the checklist); no automated check that a cookie request without the CSRF header is refused (added to the deployment smoke test); production log settings were not checked (added to preflight).

## 2. SRS §10, requirement by requirement

| ID | Requirement | Status | Evidence |
|---|---|---|---|
| SEC-001 | Every protected function needs a sign-in | Met | `PermissionMatrixTest`: every endpoint in `EndpointCatalogue` (121 endpoints) is called without a session and must answer 401. A new route that is not in the catalogue fails the test. |
| SEC-002 | Permissions enforced on the server | Met | `PermissionMatrixTest`: each of the 4 default roles calls every endpoint and must be allowed or refused (403) exactly as the catalogue says; `test_an_employee_refused_an_admin_action_changes_nothing`. Screens only hide buttons; the server decides. Owner-only actions also need the Owner role (`owner` middleware), tested for each. |
| SEC-003 | Data limited to the user's salon | Met | `BusinessIsolationTest` (13 tests): staff, roles, settings, catalogue, customers, visits, bills, payments, receipts, links, history and notifications of another salon cannot be seen or changed; business-owned models return nothing and refuse to be created without a current business. P6 adds closings, the day's POS total, the dashboard, reports and imports (`test_closings_figures_reports_and_imports_of_another_salon_cannot_be_seen_or_changed`) and the audit search (`AuditSearchTest`). |
| SEC-004 | Responses carry only what the user may see (BR-041) | Met | Employees get no prices, bills, phone numbers or payments: the fields are left out of the response, not blanked (Phase 3 to 5 tests, [permissions.md](permissions.md#prices-and-contact-details)). Contact details need `customer.view_contact`. Notifications carry no amounts (FR-NOT-004). |
| SEC-005 | Passwords stored with an adaptive hash | Met | bcrypt through Laravel's `hashed` cast, cost 12 (`BCRYPT_ROUNDS`). `PasswordTest`, `InstallCommandTest`. PINs arrive in P8 with the same rule. |
| SEC-006 | HTTPS in production, HSTS on | Met | Preflight fails in production when `APP_URL` is not https. `SecurityHeaders` sends `Strict-Transport-Security: max-age=31536000` on every API response when the API is https (`SecurityHeadersTest`); the VPS Nginx config sends it on both sites; the web app's own headers already did. cPanel: AutoSSL and Force HTTPS Redirect in the runbook. One year, not the six months in the plan, to match the web app. |
| SEC-007 | Untrusted input validated | Met | A Form Request on every write endpoint, with field errors in the standard envelope (`ApiExceptionRendererTest`). Money is integers in kobo with database CHECK constraints against negative values (preflight confirms the database enforces them). Imports check every row before anything is saved (`ImportTest`). |
| SEC-008 | OWASP Top 10, CSRF for cookie sign-in | Met | CSRF: Sanctum's stateful API with the `XSRF-TOKEN` cookie echoed as `X-XSRF-TOKEN`; the deployment smoke test signs in that way and now also checks that a request without the header gets 419. Injection: Eloquent and bound parameters only, no raw input in SQL. XSS: React escapes output; a Content Security Policy on every page (smoke test). Clickjacking: `X-Frame-Options: DENY` on the API and the web app. Errors: production 500s show a reference, never details (`test_an_unexpected_error_returns_500_without_internal_details_in_production`). See §3 for the full list. |
| SEC-009 | Sensitive financial actions audited | Met | Every action in PRD §9-2 writes an audit event in the same transaction (`DatabaseAuditRecorderTest`: the event disappears if the change rolls back). Each phase's tests assert the event. P6 adds closings, imports and the audit search screen (`AuditSearchTest`). |
| SEC-010 | Confirmed records never silently changed | Met | Payments, reversals, refunds, receipts, transfer checks, staff credit, closing lines and closing events use `AppendOnly`: update and delete throw. Audit events cannot be changed through the application (`test_events_cannot_be_changed_through_the_application`). A final invoice changes only by a new revision with a reason (FR-INV-012); no route edits an issued invoice. A submitted closing's figures are frozen per submission. |
| SEC-011 | Production and development separated | Met | `app:demo` and `app:pilot` refuse to run in production (`DemoCommandTest`, `PilotCommandTest`). Secrets live only in `shared/.env` on the server, never in the repository (`.env` is ignored; `.env.example` has no values). The restore drill uses a separate database and is wiped after ([restore.md](runbooks/restore.md)). |
| SEC-012 | Automatic off-site backups, restore tested quarterly | Met | Nightly encrypted backups to the server and an S3-compatible bucket, failure emails, 09:00 check ([backups.md](runbooks/backups.md)). Preflight fails in production when backups are off or unencrypted. Restore drills recorded in [restore.md](runbooks/restore.md#drill-record); CI backs up to MinIO, empties the database, restores from the bucket and compares counts on every push (its first run is with the Phase 6 push). **Before go-live: drill no. 1 on your host (checklist T−10).** |
| SEC-013 | No API data in the browser cache | Met | The service worker (`scripts/sw-template.js`) precaches only the files of the static build, listed at build time from `out/`, and leaves every request to another origin (the API) and any `/api/` or `/sanctum/` path to the network; `check-export.mjs` checks it in CI. Every API response is sent with `Cache-Control: no-store` unless it sets its own (documents and reports already did), added in this review (`SecurityHeadersTest`). |
| SEC-014 | Cookies Secure, HttpOnly, SameSite | Met | Preflight fails in production without `SESSION_SECURE_COOKIE=true`, SameSite `lax` and the shared parent domain. The session cookie is HttpOnly; `XSRF-TOKEN` is readable by design (it is not a credential on its own). |
| SEC-015 | Privileged actions protected against unauthorised and duplicate execution | Met | Permissions (SEC-002), segregation of duties (no approving, reversing, refunding or voiding your own work; owner exempt and flagged), row locks and version checks (`STALE`), and `Idempotency-Key` on every money and approval action (`IdempotencyConcurrencyTest`, `PaymentConcurrencyTest`, including a submit raced against a payment). |
| SEC-016 | Denied attempts audited | Met | `PermissionMatrixTest` asserts an `access.denied` audit event with the actor, the action and the target for refused calls; `AnonymiseCustomerTest` and `ExecutionLifecycleTest` for rule-based refusals. |
| SEC-017 | Lockout after 5 failed sign-ins in 15 minutes | Met for passwords. PIN part: P8 | `SignInTest`: the fifth failure locks that account from that address for 15 minutes; a lock does not block the same account elsewhere; 20 failures from one address across accounts lock the address; success clears failures; a wrong password and an unknown account get the same answer. The PIN lock comes with shared-device PIN mode in P8. |
| SEC-018 | Idle time-outs by role | Met for personal devices. Shared-device switch: P8 | `IdleTimeoutTest`: 30 minutes for anyone with a financial permission, 7 days for employee-only users, changes in Settings take effect, sign-outs are recorded. Enforced by server middleware (SEC-023). The 2-minute identity switch arrives with PIN mode in P8. |
| SEC-019 | Passwords at least 8 characters | Met for passwords. PINs: P8 | `PasswordTest::test_weak_passwords_are_refused`: under 8 characters and commonly guessed passwords are refused; a reset forces a new password first. |
| SEC-020 | Audit and financial records kept 7 years | Met | Nothing deletes them: no delete route, foreign keys `restrictOnDelete`, append-only models, and the only scheduled pruning is of idempotency keys (7 days) and read notifications. Backups keep one a year for a year; the live database holds the 7 years (a few MB a year). |
| SEC-021 | Customer data (NDPA 2023) | Met | Contact details only with `customer.view_contact` (SEC-004). The owner can remove a customer's name, phone, email and notes for good with a typed confirmation; financial records stay without them (`AnonymiseCustomerTest`). Demo data uses `.test` emails and never goes to production. |
| SEC-022 | Share links: 128-bit tokens, expiry, revocable, one document | Met | `CreateShareLink`: 16 random bytes (128 bits), expiry from `share_link_days` (7). `DocumentTest::test_a_share_link_opens_one_document_without_signing_in_until_it_expires_or_is_revoked` and `test_the_public_link_is_rate_limited` (20 a minute per address). |
| SEC-023 | Sanctum SPA cookies, same parent domain, no tokens in browser storage | Met | Cookie sign-in only (`statefulApi`); the web app stores no token (`client.ts`). Preflight checks the stateful domain, the session cookie domain and that the web app is not on a `vercel.app` address. The smoke test signs in exactly as the browser does on both stacks. |
| SEC-024 | Audit hash chain (Should) | P8 by plan | Audit events cannot be changed through the application (SEC-010). The hash chain and its nightly check are in P8 (Stage 4 roadmap). |

## 3. OWASP ASVS 4.0, level 1

| Chapter | What was checked | Result |
|---|---|---|
| V1 Architecture | Server-side enforcement only; one API, versioned; modules with dependency rules checked in CI (`ModuleDependencyTest`) | Pass |
| V2 Authentication | 8-character minimum and common-password list (V2.1.1, 2.1.7); no composition rules (2.1.9); lockout and throttling (2.2.1); same answer for unknown accounts (2.2); temporary passwords must be changed (2.5); bcrypt (2.4) | Pass |
| V3 Sessions | New session ID at sign-in and destroyed at sign-out (`SignInTest`); Secure, HttpOnly, SameSite (3.4); idle time-outs (3.3); disabling a person ends their sessions (database sessions) | Pass |
| V4 Access control | Deny by default; every route in the permission matrix; business isolation; segregation of duties; owner-only actions double-checked | Pass |
| V5 Validation and encoding | Form Requests; parameterised queries; output escaped by React; CSV exports guard against formula injection (`'` before `=`, `+`, `-`, `@`, tab, CR, tested in `DashboardTest`) | Pass |
| V7 Errors and logging | One error envelope; no stack traces in production (tested); daily logs kept 14 days, level warning (preflight warns otherwise); no passwords or tokens written to the audit or logs | Pass |
| V8 Data protection | Contact details by permission; `Cache-Control: no-store` on the API; the service worker caches static files only; customer data removal | Pass |
| V9 Communications | HTTPS required (preflight), HSTS on API and web app | Pass |
| V10 Malicious code | `composer audit` and `pnpm audit` in CI on every change; lockfiles committed; exact versions in the browser bundle | Pass, with §4 |
| V12 Files | Logo: PNG or JPEG by content, 1 MB, 2000×2000 px. Imports: CSV or XLSX by extension and detected type, then refused unless they read as the template; 5 MB, 5,000 rows, stored outside the web root, deleted after use, never executed, cells read as text; 10 uploads a minute | Pass |
| V13 API | JSON only, CORS limited to the web app's address (smoke test: a foreign origin is refused), rate limits on sign-in, share links and imports | Pass |
| V14 Configuration | Debug off and APP_KEY set (preflight fails otherwise); security headers on the API and the web app (header scan below); dependencies audited | Pass |

### Header scan

Checked by the deployment smoke test on both stacks on every push, and on the API by `SecurityHeadersTest`:

| Header | API | Web app |
|---|---|---|
| Strict-Transport-Security | `max-age=31536000` when https | `max-age=31536000` (Nginx, Vercel config, cPanel `.htaccess`) |
| Content-Security-Policy | (JSON only) | Yes, on every page |
| X-Content-Type-Options | `nosniff` | `nosniff` |
| X-Frame-Options | `DENY` | `DENY` |
| Cache-Control | `no-store, private` | (static files) |
| Referrer-Policy | `strict-origin-when-cross-origin` | `strict-origin-when-cross-origin` |

## 4. Dependency audits (2026-12-02)

| Audit | Result |
|---|---|
| `composer audit` | No advisories |
| `pnpm audit` | 2 moderate, both `minimatch` inside `shadcn > ts-morph > @ts-morph/common` |

**Accepted:** `shadcn` is the command-line tool that copies UI components into the source; `ts-morph` and `minimatch` run only on the developer's machine when a component is added. None of it is in the static files the browser downloads, and the advisories need attacker-controlled glob patterns. CI fails only on high or critical advisories. Revisit when `@ts-morph/common` moves to `minimatch` 11.

## 5. Decisions for the owner

These were open from earlier phases. The defaults stay unless you say otherwise:

1. **20 failed sign-ins from one address lock that address for 15 minutes.** All salon devices share one internet address, so someone guessing at the desk could lock the salon out for 15 minutes. The account-level lock (5 tries) is unaffected. Default: keep.
2. **Trusted proxies** stay unset. If you put the API behind Cloudflare or another proxy, tell your developer: without the setting, every visitor looks like the proxy's address to the lockout rules.
3. **HSTS for one year, without preload.** Once a browser has seen it, it refuses plain HTTP to your domain for a year. Do not move the API to a host without SSL after go-live.

## 6. Sign-off

Before go-live (checklist T−10): restore drill no. 1 on your host recorded in [restore.md](runbooks/restore.md#drill-record), and `app:preflight` with no FAIL on the production server.

| | Name | Date | Signature |
|---|---|---|---|
| Reviewed by (developer) | | 2026-12-02 | |
| Accepted by (owner) | | | |
