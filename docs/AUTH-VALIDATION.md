# Authentication verification

Verified on November 25, 2026 using local PHP 8.2.12, MariaDB and a separate test server. Registration and administrator-assisted recovery were already present. This release adds automated recovery for active customers, accessible field feedback and opt-in authentication measurements.

| Scenario | Result |
| --- | --- |
| R1 · Register using Full name, email, password, confirmation and accepted terms | Redirects to Sign in and shows the success message. Sign-in is required before accessing the dashboard. |
| R2 · Confirm the stored account | MySQL stores the account in `users`. `password_hash` verifies against the test password and differs from plaintext. |
| R3 · Register with the same email, including different casing | The email field reports the duplicate. The account count stays the same. |
| R4–R5 · Submit empty or invalid registration fields | Native controls and server validation cover name, email, password, confirmation and terms. Server messages link to their fields. Non-password fields remain populated when the server returns an error. |
| L1 · Sign in successfully | The dashboard displays the customer's name. A pending booking resumes through its normal entry point. |
| L2–L5 · Wrong password, unknown email, empty fields, SQL-like input | Sign-in is denied. Known-email credential failures and unknown emails share the same message. Prepared SQL and persistent throttling remain in use. |
| S1 · Open a protected page while signed out | The browser is redirected to login. A signed-in customer cannot access administrative pages. |
| S2 · Sign out and use Back or open the protected URL | The browser returns to login and the dashboard is inaccessible. |
| S3 · Use an expired or reset-invalidated session | The protected page redirects to login. |
| F1 · Request and consume an emailed reset link | A local test mail sink captured the message. The link reset the password through the application and the login page showed its success message. Live delivery still requires configuration and verification. |
| F2 · Request recovery using an unknown email | Same public acknowledgment for known and unknown addresses. Unknown addresses receive no message and create no usable request. |
| F3 · OLD password must fail | Passed after both automated and administrator-assisted recovery. |
| F4 · NEW password must succeed | Passed. The same account is used and earlier sessions are invalidated. |
| F5 · Invalid, expired, replaced, revoked or reused links | Rejected. Concurrent submissions consumed a link once. |
| F6 · Mail rejection or ambiguous network failure | A definite rejection revoked the link and left the request available to staff. An unconfirmed submission retained its link until expiry. Repeated requests did not send a second link while the first was usable. |

## Recovery workflow

With a configured Resend sender, an active customer requests a link in **Forgot your password?** and opens the email while signed out. The link expires after 30 minutes. The browser passes the token in the reset POST. The database stores its SHA-256 digest, and the password update and session invalidation commit together.

If email is unavailable, an authenticated administrator can issue, replace or revoke a link under **Account & Security → Manage password recovery requests** after verifying the account owner's identity and re-entering their own password. Recovery for an administrator account uses the assisted workflow. The application uses the same public acknowledgment regardless of account existence. Hosted email submission is synchronous and can add up to four seconds of network time to an eligible request, so identical messages do not imply identical response times.

## Measured before changing authentication

15 samples against an isolated MariaDB instance with 10,000 synthetic login-attempt rows. These are timings for separate operations on the local machine.

| Operation | Median | p95 |
| --- | ---: | ---: |
| MySQL connection and UTC initialization | 12.06 ms | 19.96 ms |
| Existing login throttle query | 0.38 ms | 1.80 ms |
| Account lookup | 0.25 ms | 0.34 ms |
| Password verification | 46.33 ms | 46.64 ms |
| Registration password hashing | 46.13 ms | 47.43 ms |
| Registration INSERT | 0.34 ms | 0.49 ms |

The local measurements did not justify query changes or a lower hash cost. The private `auth_timing_log` flag records connection, query, hashing and verification durations separately in the PHP error log, without SQL, email addresses or secrets. Hosted database latency and the cause of any hosted connection failure are pending on-host measurement.

## Tests actually run

| Check | Passed assertions |
| --- | ---: |
| Account integration HTTP, including booking resume and accessible field errors | 152 |
| Authentication checklist and administrator-assisted recovery HTTP | 55, plus fixture preservation |
| Recovery concurrency and throttling | 10 |
| Administrator security HTTP | 63 |
| Automated recovery and session HTTP with a local test mail sink | 28 |
| Hosting configuration and safe error references | 29 |
| JavaScript password validation | 8 |
| Packaged PHP CGI routes and installation diagnostics | 28 |

The browser run checked required fields, invalid email, password confirmation, unchecked terms, successful login with the customer's name, anonymous dashboard access and Back after logout. Mail transport outcomes were exercised with deterministic local fixtures and the normal reset endpoint. A verified sender, private Resend key and an HTTPS hosted smoke test are needed to verify provider acceptance, inbox delivery and link round trips on InfinityFree. See the deployment instructions in the archive.

The packaged upgrade ran against a restored backup in a separate schema. All 31 original table snapshots matched after the upgrade. The packaged fresh SQL created a complete schema, recorded migration 010 and left the users table empty. A workspace backup was saved privately before applying migration 010 locally. All 31 original workspace table snapshots matched after installation and the local schema checker reported healthy.
