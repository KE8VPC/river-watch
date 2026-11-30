# River Watch operations

## Configure alerts

As an administrator, open **Alerts & scheduler → Alert settings**. **Open gauge thresholds** selects gauge management. Set warning, critical and stale thresholds separately for each sensor; flow and height have different units.

Rainfall rules use a station picker and retained coverage window. Edit existing rules rather than duplicating them. Paused, missing, stale or incomplete coverage does not create or clear rainfall threshold alerts. Windows end at the latest retained daily observation, not an invented current accumulation.

The inbox contains pending alerts, ten per page. **Acknowledged alerts** provides type filters and paging. New records include who acknowledged and when; legacy records retain unknown details.

## Optional email delivery (held source)

For a new configuration, copy config.example.php to config.private.php. Preserve an existing private file. Set the SMTP host, port, TLS mode, credentials, sender and HTTPS RIVER_BASE_URL there. Account invitations/recovery use the same transport.

Under **Alert settings → Email alerts**, save up to 20 recipients for the current agency and explicitly enable delivery. It defaults off, including after upgrade. Only new gauge status changes (including recovery), rainfall threshold events and reference changes are queued. Existing notices are not replayed.

The ten-minute worker attempts up to ten operational messages per agency per run. Each notification/recipient pair has one queue entry; there are no periodic reminders. Failed attempts back off and stop after five failures. Pending messages older than 24 hours expire without delivery. Removing a recipient or disabling delivery cancels pending jobs; a message already being sent may finish. SMTP acceptance followed by a process interruption can cause a retry duplicate. Email is supplementary; review the application for current conditions.

Delivery status shows aggregate counts and the latest 25 records. Email does not acknowledge the local alert. Verify actual SMTP delivery on the host before relying on it. Failed records remain visible and are not automatically replayed.

## Scheduled updates and providers

Install the command from **Alerts & scheduler → Background updates and data services**, using CRON-DREAMHOST.md. Use ten-minute intervals and locking. Check health after multiple runs with browsers closed. A five-minute viewer refresh reads saved data; it does not run providers.

History jobs process one bounded window at a time and take turns. Cancellation survives an in-flight provider response. Empty windows may have no observations; completion means windows were processed, not guaranteed provider coverage. Metadata checks separate references; they do not convert elevations.

Extended rainfall import uses the region picker. Enable automatic multi-day checks if wanted. Significant-weather automation additionally needs a verified official URL; an absent URL is shown as unconfigured. Daily XML cannot masquerade as significant weather. Raw revisions and unknown intervals remain retained.

## SITREP workflow

Save the event before drafting a report. Save manually or enable autosave; resolve stale-version conflicts without overwriting another operator's work. Review retained revisions. Reviewers/admins finalize the saved version. Finalization freezes event, branding, gauge/rain/camera data and attachments. Correct issued reports through withdrawal and a new report. Delete/restore mistakes through reversible lifecycle controls and review Event audit.

## Before and after an upgrade

Run `php bin/preflight.php` using the host's PHP CLI. It checks modules, bundled libraries and writable storage without initializing/migrating databases or making network requests. It does not prove Apache protections or live delivery.

Back up all agency databases consistently using SQLite online backup, or stop all writers and checkpoint before copying. Include private branding/attachments and config.private.php. Do not copy a live SQLite main file while ignoring its WAL. Keep backups private. Preserve data and configuration when replacing application files. A code rollback does not undo migrations; restore a matched backup for a full rollback.

Inspect dashboards, all roles, agency boundaries, event/report saving, finalization and PDF output after upgrading. Verify private paths cannot be fetched over HTTP. Retain provider and mail diagnostics until resolved.
