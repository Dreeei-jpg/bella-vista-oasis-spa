# InfinityFree authentication and deployment repair — 17 November 2026

The hosted login/registration messages establish that a database exception was
caught. The actual hosted MySQL error number, password and server status have
not been observed. Do not describe this delivery as a verified hosted fix.

## Changes

- Successful registration redirects to sign-in with a success notice. It does
  not authenticate until the password is entered at sign-in. Existing account
  records, roles, password hashes and booking intent are retained.
- Database connection attempts use a configurable 5-second connection timeout
  (clamped to 2–15 seconds). This is a connection setting, not a guarantee of
  total page duration; DNS, queries and shared hosting can add latency.
- Hosted profile rejects placeholder/local development credentials and the
  wrong MySQL port before attempting a connection. Password bytes are preserved.
- Public authentication errors contain only a safe diagnostic reference.
  Authentication logging no longer includes raw SQL exception text or user input.
- A failed initial connection setup cannot leave a partially initialized cached
  connection behind. The timezone is configured before the connection is cached.
- The exception handler is registered before dependencies and uses independent
  fallback HTML, so a missing header cannot obscure the original failure.
- Root access rules use `[.]` instead of backslash-dot patterns. Protected app
  and config folders also have their own deny rules. No `php_value` directives
  are needed for application operation.
- A key-protected installation page checks PHP extensions, the exact deployed
  file inventory, database connectivity timing, and all required schema columns.
  It executes no application INSERT/UPDATE/DELETE or migration commands. It is
  disabled by default and disabled again by clearing the packaged setup key.
- Existing installation checks share the schema requirements; they now include
  registration's phone/terms_version columns and login's throttle table.
- The package includes all application/assets, credential placeholders, an
  upload checklist, fresh-only SQL and separately labelled versioned upgrades.
  It never includes workspace local.php, runtime data, backups or user records.

## Verification completed

- PHP 8.2.12 syntax checks: 102 project PHP files passed at the time of the run.
  All 74 PHP files in the final upload package also passed syntax checks.
- Archive integrity and all 99 file-inventory checksums passed. The local secret
  configuration, runtime database files and QA fixtures are excluded.
- The local Apache test configuration passed `httpd -t`. This checks configuration
  syntax only; it does not confirm request-time `.htaccess` rules on InfinityFree.
- 29 configuration/authentication helper checks passed: hosted configuration
  validation, local compatibility, safe error references, password validation
  and verification, and customer/admin/pending-booking destinations.
- 28 isolated PHP CGI request checks passed against a separate package copy:
  public information/auth pages, nested `/public/` asset paths, anonymous role
  protection, CSRF, POST-only logout, prompt placeholder failures, redaction,
  installation key access, complete/missing/modified uploads, dependency failure
  fallback, and disabling installation access.
- The updated request suites explicitly sign in after registration. They have
  not been rerun against a connected database in this environment.

## Limits

This environment rejects MySQL TCP connections and named-pipe creation. No live
database authentication, recovery, booking, payment, administrator or migration
success is claimed. SQL import execution and hosted Apache access behavior are
also pending. The package's private installation check and real account/booking
smoke test must pass on InfinityFree before accepting the deployment as working.

Do not reimport the fresh schema into the existing hosted database. Export a
backup first and apply only a confirmed missing migration. A partial DDL migration
requires inspection before retrying. Do not bypass credential validation, CSRF,
login throttling or account status checks to make a failing deployment appear ready.

Official InfinityFree references checked:

- https://forum.infinityfree.com/t/how-to-connect-with-mysql/49340
- https://forum.infinityfree.com/t/common-mysql-connection-errors/49338
- https://forum.infinityfree.com/t/http-error-500-fixing-php-errors-on-your-website/49352
