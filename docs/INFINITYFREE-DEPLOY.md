# Deploy Bella Vista on InfinityFree

This archive includes the complete website under `htdocs/`, a private configuration template and instructions, fresh-install SQL and separate numbered database upgrades. The website needs PHP 8.1+, PDO MySQL, mbstring and sessions. Automated recovery also requires PHP cURL and outbound HTTPS to Resend.

## Select the database path

- **Existing database**. Export it privately in phpMyAdmin and retain a private copy of your hosted `config/local.php` before upgrading. In the selected database, review `SELECT version FROM schema_migrations ORDER BY version`. If you already have migration 009 and lack 010, import only `database/upgrades/010_recovery_email.sql`. The upgrade adds delivery metadata and permits an automated token to have no administrator issuer. Existing tokens keep their prior values and get the default `manual` status. Older installations should apply only confirmed missing migrations in order. After a partial DDL import, inspect the schema before retrying.
- **Fresh database**. Create an empty database in the hosting panel and select it in phpMyAdmin. Import `database/import-fresh.sql` once. It includes every migration through 010 and no private account records. The provided `database/promote-first-admin.sql` is for a fresh installation. Register the intended administrator, sign out, substitute their exact email in the script and run it once. Existing administrators can sign in using their current credentials.

These SQL files use the database selected in phpMyAdmin. Keep the outer `database/` folder and exports on your computer.

## Configure and upload

1. If this is a fresh installation, copy the extracted `htdocs/config/local.example.php` to `htdocs/config/local.php`. If upgrading, keep your existing private `local.php` and add the settings you need from the template. Retain any other private overrides already in use.
2. Set `hosting_profile` to `infinityfree`. Enter the exact MySQL host, port 3306, full database name, database username and hosting account password shown in the hosting account. The InfinityFree client-area password is separate. PHP must connect from the hosting account.
3. Extract the archive locally. Upload the **contents** of its `htdocs/` into the domain's existing `htdocs/` with FileZilla or another client. Include hidden `.htaccess` files and upload in binary mode for exact checksums. Upload the private `local.php` only to `htdocs/config/` when creating or updating it. Keep the archive, SQL, deployment notes and backups outside the hosted web root.
4. Enable HTTPS on the domain. Check that `/config/local.php` and `/app/bootstrap.php` return 403 or 404 when opened directly. Keep PHP Display Errors off in the control panel.

## Configure automated password recovery

Use an address on a Resend-verified sending domain you control. Configure its DNS according to Resend, disable click tracking for reset links and create a sending API key for that domain. The hosting site's address used in reset links is a separate setting and can use your InfinityFree website hostname.

Add these private settings to `htdocs/config/local.php` and turn the feature on after filling them in.

```php
'recovery_mail_enabled' => true,
'recovery_public_url' => 'https://YOUR-SITE.example/public',
'recovery_mail_from' => 'accounts@YOUR-VERIFIED-SENDER.example',
'recovery_resend_key' => getenv('BELLA_VISTA_RESEND_KEY') ?: '',
```

If your host does not expose an environment variable configuration, set the key string only in the private hosted `local.php`. Keep it out of the upload archive, browser code, logs and screenshots. Use the exact HTTPS application base including `/public` in this upload layout. Leaving `recovery_mail_enabled` false keeps administrator-assisted recovery available.

With a controlled customer test account, request recovery and confirm the provider records the submission. Resend's documented test recipients can exercise event outcomes in its dashboard. An inbox you control is needed to verify actual receipt and the full link round trip. Complete a reset and verify OLD password failure, NEW password success and invalidation of another signed-in session. A provider acceptance status does not establish inbox delivery. Failed or unconfirmed submissions appear in the administrator recovery queue. The application does not automatically retry ambiguous network results.

## Diagnose database and authentication problems

Set `installation_key` to a newly generated private random value of at least 32 characters. To generate one locally with PHP, run `php -r "echo bin2hex(random_bytes(32));"` and paste the output into your private config. Visit `https://YOUR-SITE.example/public/installation.php` over HTTPS and enter the key in the form. The checker verifies prerequisites, uploaded file hashes, connectivity, required database schema and mail configuration. Set `installation_key` back to an empty string once finished.

| Public reference | Private check |
| --- | --- |
| BV-DB-CONFIG | Fill the required hosting settings with their exact values. |
| BV-DB-1044 / 1045 | Check username, hosting account password and database assignment. |
| BV-DB-1049 | Check the full database name. |
| BV-DB-2002 / 2003 / 2005 | Check hostname and hosting database status. |
| BV-DB-1054 / 1146 | Confirm which migration is missing using the schema checker. |
| BV-MAIL-FAILED / UNCERTAIN | In the private PHP log, check transport outcome and correlate with the private Resend dashboard. |

If login or registration is slow, enable `auth_timing_log` temporarily and inspect the numeric timing stages in the private PHP log. The logs contain operation names and milliseconds. Toggle it back off after diagnosis.

After uploading, verify registration redirects to sign-in with its success message, the customer name appears after login, a pending booking resumes and dashboard access ends on logout. The package's verification report lists local tests and hosted checks that still need to be performed.

- [InfinityFree MySQL configuration](https://forum.infinityfree.com/t/how-to-connect-with-mysql/49340)
- [InfinityFree MySQL error guide](https://forum.infinityfree.com/t/common-mysql-connection-errors/49338)
- [InfinityFree upload guide](https://forum.infinityfree.com/t/how-to-migrate-your-website-to-infinityfree/49315)
- [InfinityFree outbound connections and HTTPS](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348)
- [Resend Send Email API](https://resend.com/docs/api-reference/emails/send-email)
- [Resend verified sender domains](https://resend.com/docs/dashboard/domains/introduction)
- [Resend test email addresses](https://resend.com/docs/dashboard/emails/send-test-emails)
