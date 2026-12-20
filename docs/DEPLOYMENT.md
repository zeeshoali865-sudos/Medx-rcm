# MEDX Enterprise 4.5 — Contabo / Apache hosted demonstration

## Scope and release gate
This is a stabilization build for an academic **synthetic-data demonstration**.
It is not certified or independently security/clinical validated. Real patient
data, live claims, real e-prescribing, payer/clearinghouse connections and video
are not supported by this release. Keep a separate production-readiness project.
Staging may be access-restricted at the server/firewall level. Do not publicly
expose seeded administrator or test provider passwords; change/reset and disable
unused accounts before any hosted demonstration.

## Before upload
1. Export your working synthetic medx_rcm database (schema + data) privately, and
   back up private document storage. Never put SQL dumps or old ZIP archives in
   the public webroot. Test database restore on a disposable copy.
2. Set up a supported PHP 8.x release with PDO MySQL, mbstring, fileinfo, OpenSSL,
   Apache 2.4 and MySQL/MariaDB. Use direct HTTPS; no forwarded host or scheme is
   trusted by the application. Configure a DNS hostname and TLS certificate.
3. Create a database with a dedicated application account (data reads/writes
   needed, no schema-changing privileges remotely), and a separate temporary
   schema administrator/migration account. Restrict database network access.
4. Extract the source to the chosen document root. Example layout:
   /var/www/medx/public/medx-rcm/index.php
   /srv/medx-private/patient-documents  (outside document root, writable only by
   the PHP service user/group; never use 777).
5. Import your synthetic baseline database through your protected DB client.
   The upgrader detects a missing/incompatible base and will stop; do not
   apply migrations to an empty or unrelated database.

## Environment settings
Configure these in the Apache virtual host or PHP-FPM pool, as appropriate.
Do not commit credentials or place runtime config in the application folder.
                  MEDX_PUBLIC_HOST   = medx.example.com (your actual DNS host)
                  MEDX_BASE_URL      = /medx-rcm/ (or / if app is document root)
                  MEDX_DB_HOST       = localhost
                  MEDX_DB_NAME       = medx_rcm (or chosen database identifier)
                  MEDX_DB_USER       = dedicated application DB username
                  MEDX_DB_PASSWORD   = strong unique database password
                  MEDX_DOCUMENT_PATH = /srv/medx-private/patient-documents
                  MEDX_PORTAL_REMOTE = 0
For direct TLS staging after testing, set MEDX_PORTAL_REMOTE=1 to enable remote
patient portal access. The application rejects non-loopback HTTP connections,
unexpected Host values and non-HTTPS portal access. Localhost remains available.
Use the same configured base path in URLs. Do not trust arbitrary forwarded
HTTPS or Host headers; terminate TLS directly at the web server in this example.
Set PHP display_errors=Off, log_errors=On and secure error logs. Keep system and
PHP patched. Avoid real healthcare data.

Example Apache configuration: docs/contabo-apache.example.conf (filled-in DNS,
certificate, directories and protected runtime environment required). The
protected environment example is only a template; create the actual file
outside the document root. If using Nginx, configure equivalent explicit deny
rules for config/includes/database/docs/setup/tests, hidden and backup files;
.htaccess works only on Apache. Never expose setup or test routes.

## Automatic hosted database upgrades
The web upgrade page is read-only for remote requests. On the VPS as an
authorized deployment operator, make MEDX_DB_HOST / MEDX_DB_NAME and temporary
MEDX_MIGRATION_DB_USER / MEDX_MIGRATION_DB_PASSWORD available to CLI environment
from a protected config or secret input. Do not type passwords into command
arguments or keep them in shell history. Use a separate schema account, not the
application's runtime credentials. From the private server shell, the source
directory:
    php setup/migrate.php
    php setup/migrate.php --apply
The first command is read-only status. After a verified backup the second
applies the fixed stages. Existing complete schema/grants are recognized; missing
stages add their standard permissions and role grants. The runner locks concurrent
upgrades with a DB advisory lock, checks required columns, records stages and
can resume after ordinary partial additive imports. MySQL DDL is not rolled back
as one transaction: if an upgrade fails, review the log and restore or repair as
appropriate. Do not force repair against incompatible existing tables. Remove
migration credentials from the environment when finished. Do not import all old
SQL files again. The manifest uses the selected database, even with a new name.

## Launch
Sign in with the existing changed admin credentials, verify System Health and
Database Upgrade Center. Test file storage, doctor scope, provider account setup,
patient registration/recovery workflow, appointment overlap/working hour checks,
chart access and simulated RCM flows on a disposable synthetic copy. Only after
those pass, enable the remote synthetic patient portal and smoke-test with HTTPS
from a separate device:
    https://YOUR-HOST/medx-rcm/auth/login.php
    https://YOUR-HOST/medx-rcm/portal/index.php
Use clinician, patient, staff and administrator test accounts. No live integration
or actual care workflows are authorized by this release.

## Further release requirements
Independent access-control and security tests including malicious requests,
production authentication/consent/clinical assignment policy, records amendment
and signature workflows, real coding/license validation, real payer and
clearinghouse interfaces and certification, monitoring, backup/restore and
incident response. The demo's care relationship policy uses assigned appointment
or encounter; a formal reassignment/expiration/consent policy is not implemented.
