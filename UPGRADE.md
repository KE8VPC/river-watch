# Upgrade to River Watch 0.5.4

1. Pause scheduled polling and back up the **complete private data directory**, including SQLite/WAL files, agency subdirectories, images and branding. Back up `config.private.php` securely.
2. Upload app, public, bin and the new **lib/** directory as one matching set. Preserve data and private configuration. Upload directory protections when using an Apache subfolder installation. Prefer a public-only document root.
3. PHP 8.2+ needs PDO SQLite, cURL, SimpleXML, mbstring, GD and OpenSSL. Check both web PHP and CLI PHP.
4. Open the application as an administrator. Additive schema setup preserves existing records in agency 1 and establishes shared identity tables. Existing account roles remain admin or viewer until explicitly changed.
5. Configure optional SMTP/base URL using config.example.php. Authenticator support is removed in 0.5.1. The one-time upgrade clears legacy enrollment and recovery codes and revokes enrolled accounts' existing sessions; they can sign in with their password. No application encryption key is required.
6. Install the ten-minute command described in CRON-DREAMHOST.md, then verify scheduler health, real provider updates and any enabled mail delivery. Reload browsers after all files are uploaded.

Back up before adding agencies or changing roles. A source-only downgrade is unsafe: older versions do not understand agency isolation, editor/reviewer roles. Roll back source, private configuration and the matching complete data backup together, with workers stopped. Retain post-upgrade records before any restore.

Earlier upgrade notes follow for reference.

# Upgrade to River Watch 0.4.4

1. Pause the host's existing River Watch scheduler and restrict operator access during the source replacement.
2. Back up the complete private data folder, including `river.sqlite`, any SQLite `-wal`/`-shm` files, and the attachments folder if already present. A stopped-write copy or SQLite backup is required for consistency.
3. Replace **app/**, **public/** and **bin/** as one matching set from this ZIP. Upload the root `index.php` and Apache `.htaccess` protections if using a served installation-root layout. `tests/` and the documentation are optional on the host.
4. **Do not replace or delete the existing data folder.** The ZIP's `data/` has protective dotfiles only; it contains no database. Keep your host environment variables and private credentials.
5. Confirm the private storage path is writable by web PHP and CLI PHP. If using `RIVER_DATA_DIR`, both environments must use the same absolute path.
6. Open the site. The first API request applies the additive migration in a transaction: archive flag, events, reports, attachments, local notifications/outbox, worker health settings and audit records. Current gauges/readings/dashboard layouts are retained. For 0.4.0, the password hash is retained in the migrated admin account; use username admin and the previous password.
7. Reload the browser. All CSS/JS assets now have `?v=0.4.4` URLs; if a host/CDN rewrites caching, clear its cache too. Verify the Delete dashboard button and History & export / Flood events & SITREPs / Alerts & scheduler tabs.
8. Run the CLI poller once with your host's PHP 8.2+ executable. Review its result and the worker-health page, then schedule every five minutes. Confirm updates continue with all dashboard pages closed.
9. Complete the hosted acceptance checklist in ROADMAP.md before relying on it operationally. Webhooks should stay disabled unless intentionally configured and tested with an approved destination.

The root redirect is optional when the server already serves `public/` as its document root. It routes visitors, while the private-directory protections provide separate access control. Non-Apache hosts must use their own equivalent restrictions.

## Rollback

Before creating flood reports or changing references/archive state, the simplest rollback is the stopped-write pre-upgrade backup plus the original source package. After new operational records have been created, restore in a separate protected installation first and reconcile those new records; do not overwrite live data blindly.

Older code cannot correctly represent new archived gauges or flood reports, and old dashboard code cannot render camera tiles. A source-only downgrade is therefore not a supported operational rollback. Keep the new database and attachments securely for recovery/reconciliation even if you restore an older backup.

0.2.1 adds gauge deletion and clearer sensor selection, with no additional schema migration. Preserve data and deploy the matching app/public/bin files. Existing duplicates remain until explicitly removed.


0.3.0 adds four independent rainfall tables (regions, stations, observations, revisions) transactionally on first database initialization. The existing operations schema remains version 2. Back up the private data directory, deploy matching app/public/bin source including app/rain.php and public/rain.js, preserve existing data, and enable SimpleXML in both web and CLI PHP. Existing reports default to no rainfall inclusion; previously finalized snapshots remain unchanged. Configure regions explicitly after upgrade.

0.3.1 adds rainfall tile types without another schema change. Deploy matching app/public/bin source. Older releases cannot render or save dashboards containing rainfall tiles; preserve the current source and data together for rollback.

0.3.2 fixes saved-event/report selection after reload and inline save feedback. No schema changes. Deploy the matching public files (especially index.php and operations.js), preserve data, and reload. Existing event/SITREP records are reused.

0.3.3 adds report personalization with app/branding.php, public/branding.js and authenticated public/logo.php. Deploy the full matching source and preserve data. No schema change. Include the private branding directory in future backups; old logo files must remain for issued reports. Existing finalized reports are not retroactively branded.

0.3.4 adds Event audit using the existing audit table, with app/event-audit.php and public/event-audit.js. Deploy the full matching source and preserve data. No schema migration or historical rewrite. Verify the tab and event/action/date filters after reload. Older entries display only their originally captured details.


## 0.4.0 authentication migration

- Pause writes/worker, take a consistent backup and deploy the complete matching app/public/bin source, including app/users.php and public/users.js. Preserve all private data. The users table is additive; the existing shared-password hash becomes username admin on first database initialization, including CLI initialization.
- Existing shared sessions are invalidated. Sign in as admin with the previous password. Open Account & users, verify admin access and create individual admin/view-only accounts. The first admin name can be edited. Fresh installations set their own first admin username.
- Verify a viewer can only see the primary dashboard and cannot access history, audits, alerts, reports, images or exports. Confirm worker configuration is still active: viewers refresh saved data rather than run provider polls.
- Test disabling/resetting a disposable account and verify its old session loses access on the next request. Do not use a real operational account as the test target.
- The old shared-password setting is removed. Source-only downgrade is unsafe; restore the matching pre-upgrade source/database backup for rollback. Never expose an old setup endpoint against the migrated database. Retain post-upgrade data for reconciliation before any restore.


## 0.4.2 viewer restrictions

Deploy the matching source and preserve private data. No new table/schema migration is required relative to 0.4.0. A one-time viewer_policy setting advances existing viewer session versions; viewers sign in again. Admin sessions stay valid. Hard-refresh to load the new assets. Confirm no navigation, dashboard selection or refresh controls are visible for a viewer and the main-page footer text is gone. The primary dashboard is the oldest remaining saved dashboard. Viewer data refresh is fixed at five minutes; provider updates still need the worker or an admin polling session. Report branding/custom report footers are unaffected.

## Event and SITREP workflow in 0.4.2

1. Sign in as an administrator and open Flood events & SITREPs. Find event searches all retained events by name, location or status, including Closed events. The former 200-event limit has been removed. The currently selected event remains visible while searching.
2. Choose New event, enter its details and Save event. Then choose New SITREP, enter the preparer, reporting period and narrative, and Save draft. Save event edits separately before issuing a report.
3. Add any images to the saved draft. Preview / Print / Save PDF shows the saved content. Choose Review & finalize, read the confirmation, and type the requested phrase. A situation summary is required. The screen reports success only after the server confirms finalization. Unsaved event/report edits must be saved first; a stale draft must be reloaded. Finalization is the administrator's approval/issue step; there is no separate approval queue or reviewer role.
4. Delete draft removes a mistaken draft from normal lists. Delete event does the same for an event that has no issued SITREPs, retaining its child drafts. Both require a reason and typed confirmation. Show deleted events / drafts exposes recovery controls. Restore the event before restoring or changing a child draft. Records, private attachments, IDs, numbering and audit entries are retained; deletion is recoverable, not a storage purge.
5. An event with issued SITREPs must be marked Closed instead of deleted. Withdraw issued report records a reason and marks future previews and JSON exports as withdrawn while preserving the original frozen content. Withdrawal cannot be undone; issue a new corrected SITREP. Already downloaded PDFs or delivered notices cannot be recalled. Pending finalized-report webhook notices are cancelled on withdrawal; a notice already being sent may still arrive.
6. Event audit includes deletion, restoration and withdrawal, with the account and reason. These controls and report history remain administrator-only. View-only accounts retain the primary dashboard only and saved-data refresh every five minutes.

Upgrade app/ and public/ together and preserve the complete existing private data folder. The first request creates an additive lifecycle metadata table; it does not remove existing events or reports. Older source versions do not understand deletion/withdrawal metadata, so source-only downgrade is unsafe. Use the full pre-upgrade backup if rollback is necessary.

## 0.4.3 layout update

Deploy the matching public/index.php and public/style.css, or the complete source package. Preserve the private data folder. This update groups and aligns dashboard controls with responsive wrapping; no database change is required.

## 0.4.4 event layout update

Deploy matching public/index.php and public/style.css, or the full package. Asset URLs use ?v=0.4.4. Preserve the private data folder. Includes the 0.4.3 dashboard toolbar improvements; no database changes are introduced by these layout updates.


### 0.5.2 update

Upload matching app/ and public/ files with the complete web package while preserving private data and config.private.php. The existing Dompdf distribution remains required. Rainfall region diagnostic columns are added automatically; readings and report snapshots are preserved. Source freshness diagnostics appear after the next successful region check, normally within the existing 30-minute feed gate. Cron remains every ten minutes. No hosted deployment or cron change is performed by building this ZIP.


### 0.5.3 update

Replace the matching PHP and JavaScript from the 0.5.3 web ZIP as a set. Preserve data/ and config.private.php. Webhook delivery and its API actions are removed; preserve private databases, including historical queue rows. Retired webhook configuration may be removed from private config but is ignored by this source. Account SMTP is separate and remains supported. No alert emails are sent by this change.


0.5.4: Admins can open **Alerts & scheduler → Alert settings** to jump to gauge thresholds or manage rainfall rules using a station picker. Existing alert rules and the local inbox are preserved. Email delivery for operational alerts remains future work.


## Held source completion - 2026-11-30

Optional operational email alerts are now implemented in source, disabled by default. Admins configure recipients under Alerts & scheduler > Alert settings > Email alerts. New gauge status changes, rainfall thresholds and reference changes are queued for the ten-minute worker; prior notices are not replayed. Agency queues retain delivery status, retry at most five times, expire pending mail after 24 hours, and cancel pending mail when disabled or recipients are removed. Delivery does not acknowledge inbox records. Actual hosted SMTP acceptance remains pending.

Provider-history job IDs now identify the job rather than its audit entry. Cancellation survives an in-flight response and queued jobs take turns. Unconfigured significant-weather automation is explicitly skipped without false worker errors; extended XML import uses a region picker.

Run bin/preflight.php for read-only prerequisite checks and tests/verify.ps1 for local verification. See OPERATIONS.md, RELEASE-CHECKLIST.md and ROADMAP.md. Automatic schema additions preserve existing operational records. This work is source-only: the existing 0.5.4 ZIP and hosted installation remain unchanged under the release hold.
