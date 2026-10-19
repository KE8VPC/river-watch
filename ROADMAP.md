# River Watch 0.4.1 status

| Requested roadmap item | Implemented in this release | Remaining acceptance |
|---|---|---|
| Delete dashboards | Confirmation, exact-name check, last-dashboard guard; gauges/readings retained | Verify on upgraded host |
| Hosted acceptance tools | Versioned assets, root redirect/protections, runtime/worker health, this checklist | New package must be uploaded; hosted 0.2.0 was inspected in Chrome; 0.2.1 still requires upload |
| Unattended USGS updates | Locked CLI worker, rotating bounded polling, local alert evaluation, health/error status | Install host schedule; verify real updates with dashboards closed |
| History/archive export | Date/reference range, 100-row paging, peak-preserving graphs, full streamed CSV | Large hosted history/load check |
| Gauge administration | Rename, manual reference edit without history reassignment, archive/restore, permanent deletion with SITREP protection | Operator check with hosted records |
| Broader station discovery | Name/common-capitalization, full state name, geographic bounds, exact-ID discovery | Live name/state search verified; broader/large searches remain bounded and need narrower criteria |
| Notifications/integrations | Local inbox/acknowledgement, gated HTTPS webhook queue/retries, report JSON export | Approve/configure destination and verify delivery; no external messages sent during development |
| Flood SITREPs | Events; numbered versioned drafts; immutable final event/gauge/graph/camera/image snapshots; print/PDF-friendly report and JSON | Hosted report/images/printing acceptance |

## Hosted acceptance checklist after upload

- Sign in as admin with the existing password; current gauges, history and dashboards remain.
- Create a disposable dashboard, cancel deletion, then delete it. The last-dashboard guard should reject deleting the sole remaining dashboard.
- Check manual feet/inches entry and CSV mapping/validation using approved test data; confirm archived gauges reject new entries/imports and retained history remains.
- Discover an approved USGS station and selected measurement. Verify unit/reference, observed time and quality flags, then a later genuine update. Test provider failure retention without altering production readings.
- Install the scheduled CLI worker; close dashboards and verify worker completion and genuine data updates afterward. Monitor for at least one representative monitoring period.
- Confirm the actual camera feed in its chosen mode on desktop/mobile and fullscreen. Check HTTPS compatibility and any provider embedding restrictions.
- Create a clearly labeled exercise event/SITREP, select gauges, add a timed camera observation and image, save/preview/finalize, then confirm later reading/event changes do not alter the issued report. Print to PDF and check all pages/images.
- Confirm date-range CSV includes all expected rows and graph sampling retains peaks.
- Verify report/image access requires sign-in, private folders are denied web access, and backups include both SQLite and images.
- Keep webhook delivery disabled until an approved endpoint and worker permissions are configured. Use an approved test destination, verify signing/idempotency/retry handling and review delivered content.

## Explicit boundaries

This release does not include direct SMTP/SMS/Active911 connectors, automatic server-side camera capture/recording, automatic USGS datum revision reconciliation, long provider-history backfill, or a server-side PDF engine. Generic webhook integration, timed camera observations with manual image upload, retained local history and browser PDF printing are implemented. OPSHUB is not automatically changed, synchronized or contacted.



CoCoRaHS 0.3.0: date-coded daily XML import, saved regions/stations, selected-station rainfall cards, bounded history, full CSV, provider-revision retention, worker/visible-dashboard checks and frozen SITREP rainfall are implemented. Live OH-AZ import succeeded locally (16 reports, two stations). Hosted SimpleXML, imports, worker checks, printing and long-running behavior still require acceptance after upload. Multi-day/significant-weather feeds, automatic rainfall totals and rainfall-triggered notifications remain future scope.

0.3.1 integrates latest-rainfall and daily-history tiles into the existing river/camera dashboard system. Saved layout, reordering and resizing are locally browser-tested. Hosted acceptance requires uploading this matching release.

0.3.2 restores saved event/draft selection after reload and adds inline save feedback; create/edit/reload and validation-error recovery were locally browser-tested. Hosted acceptance follows upload.

0.3.3 adds installation-wide agency/logo/title/contact/footer personalization with private retained logo versions and frozen final branding. Local UI/HTTP/PHP checks pass; deployment and actual agency-logo print/mobile acceptance remain.

0.3.4 adds the Event audit tab, filters/pagination, legacy linking and richer new event/SITREP/image audit metadata. Local PHP/HTTP/browser checks pass; hosted and mobile acceptance follow upload. Individual verified actor identities and full historical narrative revisions remain outside this shared-login audit.

0.4.0 adds individual admin/view-only accounts, user management, current-password self-change, session revocation, login throttling and named account audit metadata. Local migration, role matrix and UI checks pass; hosted migration/role/device acceptance remains. Earlier shared-login audit limitations apply only to historical entries. Per-agency visibility, editor roles, MFA and email recovery remain outside this release.

0.4.1 restricts viewers to the oldest remaining (primary/default) dashboard with a fixed five-minute saved-data refresh and no navigation/selection/refresh controls. All other data routes are admin-only, including own-password changes for viewers. Viewer state is scoped to primary tile data. Old viewer sessions are revoked once. The main-page footer text is removed for all users.
