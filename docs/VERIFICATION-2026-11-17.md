# Verification — 17 November 2026

This report records the earlier payment-provenance extension. The subsequent supplied authentication document, password-recovery implementation and fresh test results are recorded in [AUTH-VALIDATION.md](AUTH-VALIDATION.md).

Environment: Windows, XAMPP PHP 8.2.12, MariaDB 10.4.32, Node.js for JavaScript checks. The running installation uses `bella_vista_spa` on port 3307 and website port 8088. All fixture-based tests ran in an isolated source copy under `var/feature-extension`, with its own private configuration and PHP server on port 8099. No fixture suite was pointed at port 8088 or the existing database.

## Tests actually performed

| Suite | Passed assertions | Evidence / limits |
|---|---:|---|
| `tests/payment-migration.php` | 30 | Version 007 → 008, comparison of all original fixture columns, unknown historical provenance, migration rerun. Financial fixtures were pending, not provider success. |
| `tests/availability.php` | 28 | Availability reasons, rooms/staff, capacity, hours, cleaning boundaries and expired holds. |
| `tests/booking.php` | 50 | Pricing/capacity, health ownership, schedule validation, duplicate requests and independent-process booking races. |
| `tests/management.php` | 44 | Six-hour boundaries, revisions, cancellation/rescheduling, historical-ledger arithmetic, review records and unavailable provider denial. Historical ledger fixtures are not provider tests. |
| `tests/phase5.php` | 59 | Simulated full/down/balance checkout, idempotency, expiry, stale amounts/resources, therapist preferences, concurrency and administrative transitions. |
| `tests/extension.php http://127.0.0.1:8099` | 28 | Fractional pricing/persisted checkout, existing family prices, 30% arithmetic, password rules, provenance uniqueness, pending synthetic observations, refusal of unknown/mismatched environments, disabled checkout, labels and customer rendering. No gateway request was made. |
| `node tests/password-validation.js` | 8 | Executes the actual shared JavaScript in a Node VM with form controls; administrator/customer byte limits, UTF-8 and confirmation mismatch. This is not a visual browser test. |
| `tests/admin-security-http.php` | 63 | Authentication, role checks, account changes, invitations, revocation, session invalidation and security audits. |
| `tests/integration.php` | 143 | Public pages/assets, registration/login/logout, role protections, sessions, throttles and security controls. |
| `tests/booking-http.php` | 51 | Booking, health, availability, staff forms and customer privacy over HTTP. |
| `tests/management-http.php` | 30 | Owner/CSRF checks, changes, retained provider-disabled pages and history. |
| `tests/phase5-http.php` | 111 + final preservation assertion | Full customer → simulated checkout → customer/admin journey, current copy, receipts/history, administrator functions, settings restoration and denied payment bypass. Its printed summary precedes one final preservation assertion. |

PHP syntax checks passed for 92 files under `app`, `config`, `public`, `tools` and `tests` in the isolated copy. JavaScript syntax checks passed for the five application scripts and the new password test.

Fresh schema installation was tested separately: all four provenance fields and version 008 were present. A real backup of the existing database was restored into a separate test database, migrated, and compared against all 27 original table snapshots; original columns and rows matched.

## Isolation and setup details

- `bella_vista_spa_extension_20261117_test`: fresh version-007 schema imported first, then migration test and service suites, then account/booking/management HTTP suites.
- Before the simulated-checkout HTTP suite, explicitly enable simulated checkout and seed three labelled fictional therapists with 90 shifts **only in this test database**. Earlier suites intentionally disable simulated checkout and remove their own staff. The checkout suite needs these prerequisites. Its wording now accurately says scheduled test staff for a `_test` database.
- `bella_vista_spa_extension_20261117_fresh_test`: newly imported version-008 schema, used for the final extension checks including customer HTTP provenance rendering. The isolated server's private configuration was switched for that test and restored afterward.
- `bella_vista_spa_extension_20261117_restore_test`: restoration of the existing database backup, followed by migration and original-record comparisons. This copy was not exposed by the production server.
- The isolated server used an absolute session directory. An initial HTTP run with a relative session path failed CSRF because PHP resolved the directory differently; this harness configuration was corrected before the passing executions.
- Early extension test runs exposed a wrong fixture service slug and a missing test import; both were corrected. Earlier checkout HTTP attempts lacked enabled checkout/published staff. These failed attempts are not counted as passes.
- Detailed HTTP/service logs remain privately under `var/feature-extension/var/*-results.txt`. Database dumps, sessions, fixture configuration and record fingerprints remain under ignored `var/`; none belongs in distribution.

## Existing installation

The pre-upgrade backup is `var/pre-extension-20261117.sql`. The original source files are retained privately under `var/pre-extension-source/`.

Migration 008 was applied to the existing installation after isolated migration, fresh-install and backup-restore checks passed. Post-upgrade installation inspection reported healthy with no missing columns. All original columns and records across 27 tables matched their pre-upgrade fingerprints; only the expected new migration entry was excluded from that comparison. Counts remained 6 users, 3 appointments, 6 health declarations, 3 therapists and 2 simulated receipts. The original scheduling, catalog and policy rows also matched.

Final read-only checks on port 8088 returned HTTP 200 for home, services, about, gallery, terms, login, registration and the two changed application scripts. Private configuration and the backup path returned 404. Runtime checks confirmed an empty provider registry, disabled real checkout, and unchanged 30% / 15-minute simulated policies. A migration rerun reported every version already applied. The temporary HTTP test server was stopped; the original website remains running.

## Pending verification and deferred scope

- No external provider was selected; no official gateway documentation was used or claimed reviewed. There is no provider adapter. Configured real checkout remains disabled. No authentic sandbox/live payment, signature, gateway cancellation, timeout recovery or provider refund was performed.
- New environment guards and storage are local infrastructure, not proof of gateway completion. An adapter must set provenance from authenticated evidence. Cross-environment credential routing is deferred.
- This delivery did not rerun visual desktop/mobile browser review, an accessibility audit, Apache/subdirectory deployment, Oracle MySQL or public HTTPS deployment.
- No future shifts were published into the existing database. It still requires approved staff schedules before new times become bookable.
- Future refunds, reconciliation decisions, verification/recovery email, notifications, amendments, controlled health review and retention are requirements in [IMPLEMENTATION-PHASES.md](IMPLEMENTATION-PHASES.md), not delivered features. Optional enhancements remain separate.
- Historical counts such as 482/522 and historical screenshots describe earlier deliveries; they are not current evidence.

No separate feature-gap report was available. [FEATURE-VERIFICATION.md](FEATURE-VERIFICATION.md) therefore traces the user message and local code/checklists, not an unseen attachment.
