# Release checklist

The user has authorized release 0.5.5, commit, push and hosted update. Operational email remains disabled until an administrator configures intended recipients.

## Local source checks

- Run `tests/verify.ps1 -PhpPath runtime/php.exe` in the development checkout, or supply configured PHP. Tests use synthetic storage. Requires Node for JavaScript checks.
- On configured PHP, run `php bin/preflight.php`, each `tests/*.php` separately, and both JavaScript tests with Node. Check syntax for app/bin/public/tests PHP and public JavaScript.
- Verify upgrade preservation, CSRF, all roles, agency isolation and disabled-by-default email.
- Browser-check rules, history filters/paging, acknowledgement, email settings, viewer navigation and a narrow viewport.
- Generate a SITREP PDF through the authenticated endpoint and inspect every rendered page, including charts and branding/images.

## Packaging

- Assign a release version/cache key for matching app/public assets. The existing 0.5.4 ZIP does not contain current source.
- Bundle required Dompdf/PHPMailer files, THIRD-PARTY.md, configuration example, root redirect and directory protections.
- Exclude private configuration, operational storage, attachments/logos, Git, development runtimes, scratch results and secrets.
- Validate archive integrity, extracted tests/prerequisites, root redirect and upgrade instructions. Record SHA-256.

## Hosted acceptance

- Preserve consistent private-data/configuration backups; upload all matching files.
- Verify Apache denies app/bin/data/tests/lib and private configuration.
- Verify all four roles and two-agency isolation. Viewers have no alerts, audit, history export, account or dashboard controls.
- Save/autosave/reopen a draft; check conflicts, revisions, finalize/withdraw and delete/restore.
- Download and inspect a PDF with graphs, agency logo and retained image.
- Install ten-minute cron; observe multiple runs with browsers closed.
- Verify account invitation/recovery mail. Enable operational mail only with intended recipients, then verify a test transition and delivery history without automatically acknowledging the inbox.
- Validate provider coverage/reference changes separately. Significant-weather automation stays unverified until an official working response is demonstrated.

Local fixtures do not complete hosted acceptance. Record evidence and dates in VALIDATION.md before calling the project deployed and accepted.
